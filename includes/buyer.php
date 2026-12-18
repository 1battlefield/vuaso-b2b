<?php
/**
 * File: includes/buyer.php
 * Nghiệp vụ Giai đoạn 6 của Doanh nghiệp thu mua (Buyer): UC-B01 hồ sơ doanh nghiệp, UC-B02 sổ địa chỉ nhận hàng,
 * UC-B03 lưu yêu thích.
 *
 * Mỗi hàm ghi tự kiểm tra tài khoản là Buyer đang hoạt động (BR03) và chỉ thao tác dữ liệu của buyer_id lấy từ
 * tài khoản đó (BR04), không dựa vào require_role() ở trang. Hàm địa chỉ chuyển từ bản mẫu tests/lib/nghiep_vu.php
 * (add_address, set_default_address, delete_address): mọi thao tác khóa dòng buyers trước, nên các request của
 * cùng một Buyer chạy lần lượt và Buyer có địa chỉ thì luôn có đúng một địa chỉ mặc định.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

/** Số địa chỉ nhận hàng tối đa của một Buyer */
const BUYER_MAX_ADDRESSES = 20;
/** Số mục mỗi trang của danh sách yêu thích */
const BUYER_FAVORITES_PER_PAGE = 20;

/**
 * Buyer của tài khoản: dòng buyers kèm trạng thái tài khoản. Không phải Buyer đang hoạt động thì BizError.
 * $lock: khóa dòng buyers (tuần tự hóa các thao tác địa chỉ của cùng Buyer).
 */
function buyer_ctx(PDO $pdo, int $userId, bool $lock = false): array
{
    if ($lock) {
        // Chỉ khóa dòng buyers (JOIN ... FOR UPDATE khóa X cả dòng users và dòng vai trò dùng chung). Gọi ở đầu transaction nên
        // câu đọc JOIN thường ngay sau đó lấy ảnh chụp mới (sau lúc có khóa).
        db_one($pdo, 'SELECT id FROM buyers WHERE user_id = ? FOR UPDATE', [$userId]);
    }
    $b = db_row($pdo, 'SELECT b.*, u.status AS user_status, u.password_hash, r.code AS role
                       FROM buyers b JOIN users u ON u.id = b.user_id JOIN roles r ON r.id = u.role_id
                       WHERE b.user_id = ?', [$userId]);
    if ($b === null || $b['role'] !== ROLE_BUYER) {
        throw new BizError('Chức năng này dành cho Doanh nghiệp thu mua.');
    }
    if ($b['user_status'] !== 'active') {
        throw new BizError('Tài khoản đã bị khóa hoặc ngừng hoạt động (BR03).');
    }
    return $b;
}

// ===================================================================== UC-B01 hồ sơ doanh nghiệp

/** Kiểm tra form hồ sơ doanh nghiệp. Mã số thuế, điện thoại dùng chung quy tắc của Validator với đăng ký và hồ sơ trang trại. */
function buyer_profile_validate(array $input): Validator
{
    $v = new Validator($input);
    $v->field('business_type', 'loại hình doanh nghiệp', 'required|pick|in:' . implode(',', array_keys(BUYER_TYPES)))
      ->field('business_name', 'tên doanh nghiệp', 'required|text|between:2,150')
      ->field('tax_code', 'mã số thuế', 'nullable|tax_code')
      ->field('province_id', 'tỉnh/thành', 'required|pick|int|exists:provinces,id')
      ->field('address_line', 'địa chỉ trụ sở', 'required|text|between:5,255')
      ->field('contact_name', 'người liên hệ', 'required|person_name|between:2,100')
      ->field('contact_phone', 'điện thoại liên hệ', 'required|phone')
      ->field('description', 'giới thiệu', 'nullable|multiline|max:5000');
    return $v;
}

/**
 * UC-B01: lưu hồ sơ doanh nghiệp, áp dụng ngay (Buyer không cần duyệt). Nhật ký ghi tên cũ → mới, mã số thuế cũ → mới.
 * $logo: false giữ nguyên, null xóa, chuỗi là ảnh mới (trang đã tải lên trước).
 * Tài khoản demo bị khóa sửa ở production: BizError mã 3. Trả logo cũ cần xóa (trang xóa file SAU khi hàm trả về).
 *
 * @return string[]
 */
function buyer_profile_save(PDO $pdo, int $userId, array $d, $logo = false): array
{
    return tx($pdo, function () use ($pdo, $userId, $d, $logo): array {
        $b = buyer_ctx($pdo, $userId, true);
        if (demo_account_locked(['role' => ROLE_BUYER, 'password_hash' => $b['password_hash']])) {
            throw new BizError(DEMO_LOCK_MESSAGE, 3);
        }
        $sets = [
            'business_type' => $d['business_type'], 'business_name' => $d['business_name'], 'tax_code' => $d['tax_code'] ?? null,
            'province_id' => (int)$d['province_id'], 'address_line' => $d['address_line'], 'contact_name' => $d['contact_name'],
            'contact_phone' => $d['contact_phone'], 'description' => $d['description'] ?? null,
        ];
        $old = [];
        if ($logo !== false) {
            $sets['logo'] = $logo;
            $old[] = $b['logo'];
        }
        $cols = implode(', ', array_map(static fn($k) => "`$k` = ?", array_keys($sets)));
        db_exec($pdo, "UPDATE buyers SET $cols WHERE id = ?", array_merge(array_values($sets), [(int)$b['id']]));

        $changes = [];
        if ($b['business_name'] !== $d['business_name']) {
            $changes[] = 'tên "' . $b['business_name'] . '" → "' . $d['business_name'] . '"';
        }
        if ((string)$b['tax_code'] !== (string)($d['tax_code'] ?? '')) {
            $changes[] = 'mã số thuế ' . ($b['tax_code'] ?? '(trống)') . ' → ' . ($d['tax_code'] ?? '(trống)');
        }
        activity_log($pdo, $userId, 'buyer.update_profile', 'buyer', (int)$b['id'],
            'Cập nhật hồ sơ doanh nghiệp' . ($changes ? ': ' . implode('; ', $changes) : ''));
        return array_values(array_filter($old, static fn($p) => $p !== null && $p !== ''));
    });
}

// ===================================================================== UC-B02 sổ địa chỉ

/** Kiểm tra form địa chỉ. Điện thoại người nhận cùng quy tắc với điện thoại tài khoản. */
function buyer_address_validate(array $input): Validator
{
    $v = new Validator($input);
    $v->field('label', 'tên gợi nhớ', 'nullable|text|max:50')
      ->field('receiver_name', 'người nhận', 'required|person_name|between:2,100')
      ->field('receiver_phone', 'điện thoại người nhận', 'required|phone')
      ->field('province_id', 'tỉnh/thành', 'required|pick|int|exists:provinces,id')
      ->field('address_line', 'địa chỉ chi tiết', 'required|text|between:5,255');
    return $v;
}

/** Địa chỉ của Buyer này, khóa dòng (gọi sau khi đã khóa dòng buyers) */
function buyer_lock_address(PDO $pdo, array $b, int $addressId): array
{
    $a = db_row($pdo, 'SELECT * FROM buyer_addresses WHERE id = ? AND buyer_id = ? FOR UPDATE', [$addressId, (int)$b['id']]);
    if ($a === null) {
        throw new BizError('Không tìm thấy địa chỉ của bạn.');
    }
    return $a;
}

/**
 * UC-B02: thêm ($addressId null) hoặc sửa địa chỉ. Khóa dòng buyers trước rồi mới đếm, nên hai request cùng lúc
 * không vượt được BUYER_MAX_ADDRESSES. Địa chỉ đầu tiên tự thành mặc định; $makeDefault chỉ dùng khi thêm.
 * Sửa không đổi is_default: đổi mặc định chỉ bằng buyer_address_set_default().
 */
function buyer_address_save(PDO $pdo, int $userId, ?int $addressId, array $d, bool $makeDefault = false): int
{
    return tx($pdo, function () use ($pdo, $userId, $addressId, $d, $makeDefault): int {
        $b = buyer_ctx($pdo, $userId, true);
        $vals = [$d['label'] ?? null, $d['receiver_name'], $d['receiver_phone'], (int)$d['province_id'], $d['address_line']];
        if ($addressId !== null) {
            buyer_lock_address($pdo, $b, $addressId);
            db_exec($pdo, 'UPDATE buyer_addresses SET label = ?, receiver_name = ?, receiver_phone = ?, province_id = ?, address_line = ?
                           WHERE id = ?', array_merge($vals, [$addressId]));
            activity_log($pdo, $userId, 'buyer.address_update', 'buyer_address', $addressId, 'Sửa địa chỉ nhận hàng');
            return $addressId;
        }
        $count = (int)db_one($pdo, 'SELECT COUNT(*) FROM buyer_addresses WHERE buyer_id = ?', [(int)$b['id']]);
        if ($count >= BUYER_MAX_ADDRESSES) {
            throw new BizError('Sổ địa chỉ có tối đa ' . BUYER_MAX_ADDRESSES . ' địa chỉ. Hãy xóa bớt địa chỉ không dùng.');
        }
        $isDefault = $makeDefault || $count === 0;
        if ($isDefault) {
            db_exec($pdo, 'UPDATE buyer_addresses SET is_default = 0 WHERE buyer_id = ?', [(int)$b['id']]);
        }
        $id = db_insert($pdo, 'INSERT INTO buyer_addresses (label, receiver_name, receiver_phone, province_id, address_line, buyer_id, is_default)
                               VALUES (?, ?, ?, ?, ?, ?, ?)', array_merge($vals, [(int)$b['id'], $isDefault ? 1 : 0]));
        activity_log($pdo, $userId, 'buyer.address_create', 'buyer_address', $id, 'Thêm địa chỉ nhận hàng');
        return $id;
    });
}

/** UC-B02: đặt địa chỉ mặc định. Hai câu lệnh trong một transaction, sau khi khóa dòng buyers. */
function buyer_address_set_default(PDO $pdo, int $userId, int $addressId): void
{
    tx($pdo, function () use ($pdo, $userId, $addressId): void {
        $b = buyer_ctx($pdo, $userId, true);
        buyer_lock_address($pdo, $b, $addressId);
        db_exec($pdo, 'UPDATE buyer_addresses SET is_default = 0 WHERE buyer_id = ? AND id <> ?', [(int)$b['id'], $addressId]);
        db_exec($pdo, 'UPDATE buyer_addresses SET is_default = 1 WHERE id = ?', [$addressId]);
    });
}

/**
 * UC-B02: xóa địa chỉ. Xóa địa chỉ mặc định thì địa chỉ thêm gần nhất còn lại (id lớn nhất) thành mặc định.
 * Đơn hàng, RFQ, hóa đơn lưu bản chụp địa chỉ nên xóa không ảnh hưởng đơn cũ.
 */
function buyer_address_delete(PDO $pdo, int $userId, int $addressId): void
{
    tx($pdo, function () use ($pdo, $userId, $addressId): void {
        $b = buyer_ctx($pdo, $userId, true);
        $a = buyer_lock_address($pdo, $b, $addressId);
        db_exec($pdo, 'DELETE FROM buyer_addresses WHERE id = ?', [$addressId]);
        if ((int)$a['is_default'] === 1) {
            db_exec($pdo, 'UPDATE buyer_addresses SET is_default = 1 WHERE buyer_id = ? ORDER BY id DESC LIMIT 1', [(int)$b['id']]);
        }
        activity_log($pdo, $userId, 'buyer.address_delete', 'buyer_address', $addressId, 'Xóa địa chỉ nhận hàng');
    });
}

/** Sổ địa chỉ của Buyer: mặc định trước, rồi địa chỉ mới thêm */
function buyer_addresses(PDO $pdo, int $buyerId): array
{
    return db_all($pdo, 'SELECT a.*, p.name AS province_name FROM buyer_addresses a JOIN provinces p ON p.id = a.province_id
                         WHERE a.buyer_id = ? ORDER BY a.is_default DESC, a.id DESC', [$buyerId]);
}

// ===================================================================== UC-B03 yêu thích

const FAVORITE_TYPES = ['product' => 'nông sản', 'supplier' => 'nhà cung cấp'];

/** Đối tượng có đang hiện công khai không: nông sản theo catalog_visible_sql(), nhà cung cấp theo supplier_visible_sql() */
function buyer_favorite_target_public(PDO $pdo, string $type, int $id): bool
{
    if ($type === 'product') {
        return db_one($pdo, 'SELECT 1 FROM products p JOIN suppliers s ON s.id = p.supplier_id JOIN users u ON u.id = s.user_id
                             JOIN categories c ON c.id = p.category_id LEFT JOIN categories cp ON cp.id = c.parent_id
                             WHERE p.id = ? AND ' . catalog_visible_sql(), [$id]) !== false;
    }
    return db_one($pdo, 'SELECT 1 FROM suppliers s JOIN users u ON u.id = s.user_id WHERE s.id = ? AND ' . supplier_visible_sql(), [$id]) !== false;
}

function buyer_favorite_type(string $type): string
{
    if (!isset(FAVORITE_TYPES[$type])) {
        throw new BizError('Loại mục yêu thích không hợp lệ.');
    }
    return $type;
}

/**
 * UC-B03: lưu một nông sản hoặc nhà cung cấp (mỗi lượt lưu đúng một đối tượng). Chỉ lưu được mục đang hiện công khai;
 * hết hàng nhưng vẫn hiện thì vẫn lưu được. Lưu lại mục đã lưu (trùng khóa UNIQUE, mã 1062) thì coi như đã lưu:
 * bấm hai lần hay gửi lặp vẫn đúng. Trả true khi tạo lượt lưu mới, false khi đã lưu từ trước.
 */
function buyer_favorite_save(PDO $pdo, int $userId, string $type, int $id): bool
{
    $b = buyer_ctx($pdo, $userId);
    $col = buyer_favorite_type($type) === 'product' ? 'product_id' : 'supplier_id';
    if (!buyer_favorite_target_public($pdo, $type, $id)) {
        throw new BizError('Không tìm thấy ' . FAVORITE_TYPES[$type] . ' này hoặc ' . FAVORITE_TYPES[$type] . ' đã ngừng hiển thị.');
    }
    try {
        db_insert($pdo, "INSERT INTO favorites (buyer_id, $col) VALUES (?, ?)", [(int)$b['id'], $id]);
        return true;
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) === 1062) {
            return false;
        }
        throw $e;
    }
}

/** UC-B03: bỏ lưu. Chỉ xóa lượt lưu của chính Buyer này (buyer_id từ tài khoản); chưa lưu thì không làm gì. */
function buyer_favorite_remove(PDO $pdo, int $userId, string $type, int $id): void
{
    $b = buyer_ctx($pdo, $userId);
    $col = buyer_favorite_type($type) === 'product' ? 'product_id' : 'supplier_id';
    db_exec($pdo, "DELETE FROM favorites WHERE buyer_id = ? AND $col = ?", [(int)$b['id'], $id]);
}

function buyer_favorite_has(PDO $pdo, int $buyerId, string $type, int $id): bool
{
    $col = $type === 'product' ? 'product_id' : 'supplier_id';
    return db_one($pdo, "SELECT 1 FROM favorites WHERE buyer_id = ? AND $col = ?", [$buyerId, $id]) !== false;
}

/**
 * Danh sách đã lưu, một câu JOIN mỗi trang. is_public = mục còn hiện công khai; mục không còn hiện vẫn trả về
 * để Buyer bỏ lưu được (trang không in link và giá của mục đó).
 */
function buyer_favorites(PDO $pdo, int $buyerId, string $type, int $page = 1): array
{
    $per = BUYER_FAVORITES_PER_PAGE;
    if ($type === 'product') {
        $total = (int)db_one($pdo, 'SELECT COUNT(*) FROM favorites WHERE buyer_id = ? AND product_id IS NOT NULL', [$buyerId]);
        $sql = 'SELECT f.id AS favorite_id, f.created_at AS saved_at, p.id, p.name, p.unit, p.base_price,
                       ' . catalog_available_sql() . ' AS available, s.business_name AS supplier_name,
                       (SELECT i.image_path FROM product_images i WHERE i.product_id = p.id ORDER BY i.is_primary DESC, i.sort_order, i.id LIMIT 1) AS image_path,
                       (' . catalog_visible_sql() . ') AS is_public
                FROM favorites f JOIN products p ON p.id = f.product_id JOIN suppliers s ON s.id = p.supplier_id JOIN users u ON u.id = s.user_id
                     JOIN categories c ON c.id = p.category_id LEFT JOIN categories cp ON cp.id = c.parent_id
                WHERE f.buyer_id = ? ORDER BY f.id DESC LIMIT ? OFFSET ?';
    } else {
        $total = (int)db_one($pdo, 'SELECT COUNT(*) FROM favorites WHERE buyer_id = ? AND supplier_id IS NOT NULL', [$buyerId]);
        $sql = 'SELECT f.id AS favorite_id, f.created_at AS saved_at, s.id, s.business_name AS name, s.business_name, s.slug, s.logo,
                       s.rating_avg, s.rating_count, pr.name AS province_name, (' . supplier_visible_sql() . ') AS is_public
                FROM favorites f JOIN suppliers s ON s.id = f.supplier_id JOIN users u ON u.id = s.user_id JOIN provinces pr ON pr.id = s.province_id
                WHERE f.buyer_id = ? ORDER BY f.id DESC LIMIT ? OFFSET ?';
    }
    $pages = max(1, (int)ceil($total / $per));
    $page = min(max(1, $page), $pages);
    return ['rows' => db_all($pdo, $sql, [$buyerId, $per, ($page - 1) * $per]), 'total' => $total, 'page' => $page, 'pages' => $pages];
}

/**
 * Nút ♡ Lưu ở trang chi tiết nông sản và hồ sơ nhà cung cấp. Form POST thường (chạy khi tắt JavaScript) kèm
 * data-favorite để assets/js/app.js gửi AJAX. Khách thấy link đăng nhập; Supplier, Admin không thấy nút.
 */
function favorite_button(PDO $pdo, ?array $viewer, string $type, int $id): string
{
    if ($viewer === null) {
        return '<a class="btn btn-outline-secondary" href="' . e(url('auth/login.php', ['next' => current_app_path()])) . '">'
            . '<i class="bi bi-heart" aria-hidden="true"></i> Đăng nhập để lưu</a>';
    }
    if ($viewer['role'] !== ROLE_BUYER || empty($viewer['buyer_id'])) {
        return '';
    }
    $saved = buyer_favorite_has($pdo, (int)$viewer['buyer_id'], $type, $id);
    return '<form class="d-inline" method="post" action="' . e(url('buyer/favorite.php')) . '" data-favorite>'
        . csrf_field()
        . '<input type="hidden" name="action" value="' . ($saved ? 'remove' : 'save') . '">'
        . '<input type="hidden" name="type" value="' . e($type) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<input type="hidden" name="return" value="' . e((string)current_app_path()) . '">'
        . '<button class="btn btn-outline-secondary btn-favorite" type="submit" aria-pressed="' . ($saved ? 'true' : 'false') . '">'
        . '<i class="bi ' . ($saved ? 'bi-heart-fill' : 'bi-heart') . '" aria-hidden="true"></i> <span>' . ($saved ? 'Đã lưu' : 'Lưu') . '</span></button>'
        . '<span class="visually-hidden" role="status" aria-live="polite"></span>'
        . '</form>';
}
