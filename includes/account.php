<?php
/**
 * File: includes/account.php
 *
 * Nghiệp vụ tài khoản: đăng ký (UC-C01, QT1, BR01), cập nhật thông tin cá nhân và đổi
 * mật khẩu (UC-C03). Các trang auth/register.php, account/profile.php, account/password.php
 * chỉ đọc form, gọi các hàm ở đây rồi hiển thị kết quả; tests/auth_test.php gọi thẳng các
 * hàm này để kiểm thử trên database thật.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

/** Kiểm tra form đăng ký. Trả Validator để trang lấy lỗi hoặc dữ liệu đã chuẩn hóa. */
function account_validate_registration(PDO $pdo, array $input): Validator
{
    $role = is_string($input['role'] ?? null) ? $input['role'] : '';
    $v = new Validator($input);
    $v->field('role', 'loại tài khoản', 'required|pick|in:buyer,supplier')
      ->field('full_name', 'họ tên người liên hệ', 'required|person_name|between:2,100')
      ->field('email', 'email', 'required|email|max:191')
      ->field('phone', 'số điện thoại', 'required|phone')
      ->field('password', 'mật khẩu', 'required|raw|password')
      ->field('password_confirmation', 'mật khẩu nhập lại', 'required|raw|same:password')
      ->field('business_name', $role === ROLE_SUPPLIER ? 'tên trang trại, hợp tác xã hoặc doanh nghiệp' : 'tên doanh nghiệp', 'required|text|between:2,150')
      ->field('province_id', 'tỉnh/thành', 'required|pick|int|exists:provinces,id')
      ->field('address_line', 'địa chỉ chi tiết', 'required|text|between:5,255')
      ->field('tax_code', 'mã số thuế', 'nullable|tax_code');
    if ($role === ROLE_SUPPLIER) {
        $v->field('supplier_type', 'loại nhà cung cấp', 'required|pick|in:' . implode(',', array_keys(SUPPLIER_TYPES)));
    } else {
        $v->field('business_type', 'loại hình doanh nghiệp', 'required|pick|in:' . implode(',', array_keys(BUYER_TYPES)));
    }

    $data = $v->data();
    if (isset($data['email']) && db_one($pdo, 'SELECT 1 FROM users WHERE email = ?', [$data['email']]) !== false) {
        $v->addError('email', 'Email này đã được đăng ký. Hãy đăng nhập hoặc dùng email khác.');
    }
    return $v;
}

/**
 * Tạo tài khoản và hồ sơ trong một transaction (BR01: mỗi tài khoản đúng một vai trò).
 * Buyer hoạt động ngay; Supplier ở trạng thái chờ duyệt và mọi Admin nhận thông báo (QT1, mục 8.8).
 * Người đăng ký được đăng nhập luôn, nên last_login_at ghi ngay lúc tạo tài khoản.
 * $d là dữ liệu đã qua account_validate_registration(). Trả id tài khoản mới.
 */
function account_register(PDO $pdo, array $d): int
{
    if ($d['role'] !== ROLE_BUYER && $d['role'] !== ROLE_SUPPLIER) {
        throw new BizError('Chỉ đăng ký được tài khoản Nhà cung cấp hoặc Doanh nghiệp thu mua.');
    }
    return tx($pdo, static function () use ($pdo, $d): int {
        $roleId = (int)db_one($pdo, 'SELECT id FROM roles WHERE code = ?', [$d['role']]);
        if ($roleId <= 0) {
            throw new RuntimeException('Bảng roles thiếu dữ liệu, hãy import database/init.sql');
        }
        try {
            $userId = db_insert(
                $pdo,
                "INSERT INTO users (role_id, email, password_hash, full_name, phone, status, last_login_at)
                 VALUES (?, ?, ?, ?, ?, 'active', NOW())",
                [$roleId, $d['email'], password_hash($d['password'], PASSWORD_DEFAULT), $d['full_name'], $d['phone']]
            );
        } catch (PDOException $e) {
            if (db_is_duplicate($e, 'uq_users_email')) {
                throw new BizError('Email này đã được đăng ký. Hãy đăng nhập hoặc dùng email khác.');
            }
            throw $e;
        }

        if ($d['role'] === ROLE_SUPPLIER) {
            $supplierId = supplier_insert($pdo, $userId, $d);
            notify_admins(
                $pdo,
                'supplier_registered',
                'Nhà cung cấp mới chờ duyệt',
                $d['business_name'] . ' vừa đăng ký và đang chờ duyệt hồ sơ.',
                'admin/suppliers.php?status=pending'
            );
            activity_log($pdo, $userId, 'auth.register', 'supplier', $supplierId, 'Đăng ký Nhà cung cấp: ' . $d['business_name']);
        } else {
            $buyerId = db_insert(
                $pdo,
                'INSERT INTO buyers (user_id, business_type, business_name, tax_code, province_id, address_line, contact_name, contact_phone)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$userId, $d['business_type'], $d['business_name'], $d['tax_code'] ?? null, (int)$d['province_id'],
                 $d['address_line'], $d['full_name'], $d['phone']]
            );
            activity_log($pdo, $userId, 'auth.register', 'buyer', $buyerId, 'Đăng ký Doanh nghiệp thu mua: ' . $d['business_name']);
        }
        return $userId;
    });
}

/** Thêm hồ sơ Supplier (chờ duyệt) với slug duy nhất; trùng slug do đăng ký đồng thời thì thử lại. */
function supplier_insert(PDO $pdo, int $userId, array $d): int
{
    $slug = supplier_unique_slug($pdo, (string)$d['business_name']);
    for ($attempt = 0; ; $attempt++) {
        try {
            return db_insert(
                $pdo,
                "INSERT INTO suppliers (user_id, supplier_type, business_name, slug, tax_code, province_id, address_line,
                                        contact_name, contact_phone, contact_email, approval_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')",
                [$userId, $d['supplier_type'], $d['business_name'], $slug, $d['tax_code'] ?? null, (int)$d['province_id'],
                 $d['address_line'], $d['full_name'], $d['phone'], $d['email']]
            );
        } catch (PDOException $e) {
            if ($attempt >= 3 || !db_is_duplicate($e, 'uq_suppliers_slug')) {
                throw $e;
            }
            $slug = substr(supplier_unique_slug($pdo, (string)$d['business_name']), 0, 160) . '-' . bin2hex(random_bytes(2));
        }
    }
}

/** "Hợp tác xã Đông Dương" → hop-tac-xa-dong-duong, đã có thì thêm -2, -3... */
function supplier_unique_slug(PDO $pdo, string $name): string
{
    $base = slugify($name, 150);
    if ($base === '') {
        $base = 'nha-cung-cap';
    }
    $taken = array_column(db_all($pdo, 'SELECT slug FROM suppliers WHERE slug = ? OR slug LIKE ?', [$base, $base . '-%']), 'slug');
    if (!in_array($base, $taken, true)) {
        return $base;
    }
    for ($i = 2; $i < 1000; $i++) {
        if (!in_array("$base-$i", $taken, true)) {
            return "$base-$i";
        }
    }
    return $base . '-' . bin2hex(random_bytes(3));
}

/** Thông báo khi tài khoản demo dùng chung bị khóa sửa ở bản chạy công khai. */
const DEMO_LOCK_MESSAGE = 'Đây là tài khoản demo dùng chung (mật khẩu đã công bố trong tài liệu), nên trên website công khai '
    . 'không đổi được thông tin cá nhân, ảnh đại diện và mật khẩu. Hãy đăng ký một tài khoản riêng để thử các chức năng này.';

/**
 * Tài khoản demo dùng chung bị khóa sửa? Đúng khi website chạy production, tài khoản không phải Admin
 * và vẫn dùng mật khẩu demo đã công bố. Nhờ vậy người xem bản công khai không đổi được mật khẩu hay ảnh
 * của bepviet, dongduong... làm hỏng kịch bản chấm bài. Admin không bị khóa vì phải đổi được mật khẩu demo.
 * Trên XAMPP (development) tài khoản demo vẫn sửa được để thử chức năng.
 * $user cần có role và password_hash (như kết quả của auth_load_user()).
 */
function demo_account_locked(array $user): bool
{
    if (app_env() !== 'production' || !config('security.lock_demo_accounts', true) || ($user['role'] ?? '') === ROLE_ADMIN) {
        return false;
    }
    $demo = (string)config('security.demo_password', '');
    return $demo !== '' && password_verify($demo, (string)($user['password_hash'] ?? ''));
}

/** Kiểm tra form thông tin cá nhân (UC-C03): họ tên, số điện thoại. */
function account_validate_profile(array $input): Validator
{
    $v = new Validator($input);
    $v->field('full_name', 'họ tên', 'required|person_name|between:2,100')
      ->field('phone', 'số điện thoại', 'nullable|phone');
    return $v;
}

/**
 * Cập nhật họ tên, số điện thoại và (tùy chọn) ảnh đại diện của chính người dùng (BR04:
 * id lấy từ phiên, không từ form). $avatar: false = giữ nguyên, null = xóa ảnh, chuỗi = ảnh mới.
 * Tài khoản demo bị khóa sửa thì ném BizError mã 3. Trả đường dẫn ảnh cũ để trang xóa file sau khi lưu.
 */
function account_update_profile(PDO $pdo, int $userId, array $d, $avatar = false): ?string
{
    $old = db_row($pdo, 'SELECT u.avatar, u.password_hash, r.code AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$userId]);
    if ($old === null) {
        throw new BizError('Tài khoản không tồn tại.');
    }
    if (demo_account_locked($old)) {
        throw new BizError(DEMO_LOCK_MESSAGE, 3);
    }
    if ($avatar === false) {
        db_exec($pdo, 'UPDATE users SET full_name = ?, phone = ? WHERE id = ?', [$d['full_name'], $d['phone'] ?? null, $userId]);
    } else {
        db_exec($pdo, 'UPDATE users SET full_name = ?, phone = ?, avatar = ? WHERE id = ?', [$d['full_name'], $d['phone'] ?? null, $avatar, $userId]);
    }
    activity_log($pdo, $userId, 'account.update_profile', 'user', $userId, 'Cập nhật thông tin cá nhân');
    return $avatar === false ? null : ($old['avatar'] !== null ? (string)$old['avatar'] : null);
}

/** Kiểm tra form đổi mật khẩu. */
function account_validate_password(array $input): Validator
{
    $v = new Validator($input);
    $v->field('current_password', 'mật khẩu hiện tại', 'required|raw')
      ->field('new_password', 'mật khẩu mới', 'required|raw|password')
      ->field('new_password_confirmation', 'mật khẩu mới nhập lại', 'required|raw|same:new_password');
    return $v;
}

/**
 * Đổi mật khẩu của chính người dùng. Sai mật khẩu hiện tại (BizError mã 1), mật khẩu mới trùng
 * mật khẩu cũ (mã 2) hoặc tài khoản demo bị khóa sửa (mã 3) thì ném BizError. Trả hash mới để trang cập nhật dấu vân tay trong phiên; các phiên khác của
 * tài khoản này tự hết hiệu lực ở request kế tiếp.
 */
function account_change_password(PDO $pdo, int $userId, string $current, string $new): string
{
    $row = db_row($pdo, 'SELECT u.password_hash, r.code AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$userId]);
    if ($row === null) {
        throw new BizError('Tài khoản không tồn tại.');
    }
    if (demo_account_locked($row)) {
        throw new BizError(DEMO_LOCK_MESSAGE, 3);
    }
    $hash = (string)$row['password_hash'];
    if (!password_verify($current, (string)$hash)) {
        throw new BizError('Mật khẩu hiện tại không đúng.', 1);
    }
    if (password_verify($new, (string)$hash)) {
        throw new BizError('Mật khẩu mới phải khác mật khẩu hiện tại.', 2);
    }
    $newHash = password_hash($new, PASSWORD_DEFAULT);
    db_exec($pdo, 'UPDATE users SET password_hash = ?, failed_login_count = 0, login_locked_until = NULL WHERE id = ?', [$newHash, $userId]);
    activity_log($pdo, $userId, 'account.change_password', 'user', $userId, 'Đổi mật khẩu');
    return $newHash;
}

/** Danh sách tỉnh/thành cho ô chọn, gom theo miền. */
function provinces_grouped(PDO $pdo): array
{
    $regions = ['north' => 'Miền Bắc', 'central' => 'Miền Trung', 'south' => 'Miền Nam'];
    $out = [];
    foreach (db_all($pdo, 'SELECT id, name, region FROM provinces ORDER BY sort_order, name') as $p) {
        $out[$regions[$p['region']] ?? 'Khác'][] = $p;
    }
    return $out;
}
