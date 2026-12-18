<?php
/**
 * File: includes/supplier.php
 * Nghiệp vụ Giai đoạn 5 – chức năng Supplier (UC-S01 đến UC-S05).
 *
 *  - UC-S01 hồ sơ trang trại, gửi duyệt lại khi bị từ chối.
 *  - UC-S02 nông sản, nhiều ảnh, tồn kho (BR05, BR35).
 *  - UC-S03 bậc giá (BR06).
 *  - UC-S04 đợt dư thừa (BR09, BR11, BR12).
 *  - UC-S05 nguồn cung mùa vụ, chuyển thành nông sản (BR13).
 *
 * Mọi hàm ghi nhận $userId lấy từ phiên ($me['id']) và tự kiểm tra: tài khoản là Supplier đang hoạt động,
 * hồ sơ đã duyệt (BR02, trừ sửa hồ sơ) và là chủ của dữ liệu (BR04). Không dựa vào việc trang đã gọi
 * require_approved_supplier(). Thao tác ghi chạy trong transaction và khóa dòng bằng SELECT ... FOR UPDATE
 * theo thứ tự products → surplus_products (README, mục "Quy ước dùng chung").
 * Các hàm chuyển từ bản mẫu tests/lib/nghiep_vu.php mang tiền tố supplier_ để không trùng
 * product_available()/surplus_available() của includes/pricing.php.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

/** Số ảnh tối đa của một nông sản */
const SUPPLIER_MAX_IMAGES = 8;
/** Cạnh dài nhất của ảnh nông sản, logo, ảnh bìa sau khi thu nhỏ (px) */
const PRODUCT_IMAGE_DIM = 1600;
const SUPPLIER_LOGO_DIM = 600;
/** Số bậc giá tối đa của một nông sản */
const SUPPLIER_MAX_TIERS = 10;
/** Sai số khi so sánh số lượng DECIMAL(12,2) */
const SUPPLIER_QTY_EPS = 0.005;
/** Giá lớn nhất nhận vào (DECIMAL(15,2) chứa tối đa 13 chữ số phần nguyên) */
const SUPPLIER_PRICE_MAX = 999999999999;

// ===================================================================== kiểm tra quyền

/**
 * Hồ sơ Supplier của tài khoản đang đăng nhập (BR04: chỉ theo user id trong phiên).
 * $approved = true thì bắt buộc đã duyệt (BR02). Không phải Supplier hoặc tài khoản bị khóa thì BizError.
 */
function supplier_ctx(PDO $pdo, int $userId, bool $approved = true): array
{
    $s = db_row(
        $pdo,
        "SELECT s.*, u.status AS user_status, u.password_hash, r.code AS role
         FROM suppliers s JOIN users u ON u.id = s.user_id JOIN roles r ON r.id = u.role_id
         WHERE s.user_id = ?",
        [$userId]
    );
    if ($s === null || $s['role'] !== ROLE_SUPPLIER || $s['user_status'] !== 'active') {
        throw new BizError('Tài khoản này không phải nhà cung cấp đang hoạt động.');
    }
    if ($approved && $s['approval_status'] !== 'approved') {
        throw new BizError('Hồ sơ nhà cung cấp chưa được duyệt nên chưa dùng được chức năng bán hàng (BR02).');
    }
    return $s;
}

/** Khóa dòng nông sản của chính Supplier; không phải của mình thì báo như không tồn tại (không lộ dữ liệu người khác). */
function supplier_lock_product(PDO $pdo, array $ctx, int $productId): array
{
    $p = db_row($pdo, 'SELECT * FROM products WHERE id = ? AND supplier_id = ? FOR UPDATE', [$productId, (int)$ctx['id']]);
    if ($p === null) {
        throw new BizError('Không tìm thấy nông sản của bạn.');
    }
    return $p;
}

// ===================================================================== đọc số, giá, ngày

/** Số lượng nhập tay theo đơn vị (BR08). $allowZero cho tồn kho. Trả [số, lỗi]. */
function supplier_qty_parse(string $raw, string $unit, bool $allowZero = false): array
{
    $raw = trim($raw);
    if ($raw === '') {
        return [null, 'Vui lòng nhập số lượng.'];
    }
    if ($allowZero && preg_match('/^0+(?:[.,]0*)?$/', $raw)) {
        return [0.0, null];
    }
    [$q, $err] = qty_parse($raw, $unit);
    if ($err === null && $q > QTY_MAX) {
        return [null, 'Số lượng quá lớn.'];
    }
    return [$q, $err];
}

/** Giá tiền đồng nhập tay: chỉ chữ số, không dấu ngăn cách hàng nghìn ("12.000" bị từ chối kèm lời nhắc). */
function supplier_money_parse(string $raw): array
{
    $raw = trim($raw);
    if ($raw === '') {
        return [null, 'Vui lòng nhập giá.'];
    }
    if (preg_match('/^\d{1,3}(?:[.,]\d{3})+$/', $raw)) {
        return [null, 'Không dùng dấu ngăn cách hàng nghìn, nhập ' . preg_replace('/[.,]/', '', $raw) . '.'];
    }
    if (!preg_match('/^\d{1,13}$/', $raw)) {
        return [null, 'Giá là số đồng nguyên, chỉ gồm chữ số.'];
    }
    $v = (float)$raw;
    if ($v <= 0) {
        return [null, 'Giá phải lớn hơn 0.'];
    }
    if ($v > SUPPLIER_PRICE_MAX) {
        return [null, 'Giá quá lớn.'];
    }
    return [$v, null];
}

/** Ô type="date" → 'Y-m-d' hoặc null nếu sai */
function supplier_date_parse(string $raw): ?string
{
    $d = DateTime::createFromFormat('!Y-m-d', trim($raw));
    return $d !== false && $d->format('Y-m-d') === trim($raw) ? $raw : null;
}

/**
 * Ô datetime-local ("2026-12-20T08:00") hiểu theo giờ Việt Nam (+07:00), khớp time_zone của kết nối database.
 * Trả 'Y-m-d H:i:s' để ghi vào cột DATETIME, hoặc null nếu sai.
 */
function supplier_datetime_parse(string $raw): ?string
{
    $raw = trim($raw);
    $tz = new DateTimeZone('+07:00');
    foreach (['!Y-m-d\TH:i', '!Y-m-d\TH:i:s'] as $fmt) {
        $d = DateTime::createFromFormat($fmt, $raw, $tz);
        $errors = DateTime::getLastErrors();
        if ($d !== false && (!is_array($errors) || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
            return $d->format('Y-m-d H:i:s');
        }
    }
    return null;
}

/** Thời điểm hiện tại theo giờ Việt Nam, cùng định dạng cột DATETIME */
function supplier_now(): string
{
    return (new DateTime('now', new DateTimeZone('+07:00')))->format('Y-m-d H:i:s');
}

/** 'Y-m-d H:i:s' → giá trị cho ô datetime-local */
function supplier_datetime_input(?string $v): string
{
    return $v === null || $v === '' ? '' : str_replace(' ', 'T', substr($v, 0, 16));
}

// ===================================================================== UC-S01 hồ sơ trang trại

/** Kiểm tra form hồ sơ trang trại. */
function supplier_profile_validate(array $input): Validator
{
    $v = new Validator($input);
    $v->field('supplier_type', 'loại nhà cung cấp', 'required|pick|in:' . implode(',', array_keys(SUPPLIER_TYPES)))
      ->field('business_name', 'tên trang trại, doanh nghiệp', 'required|text|between:2,150')
      ->field('tax_code', 'mã số thuế', 'nullable|tax_code')
      ->field('province_id', 'tỉnh/thành', 'required|pick|int|exists:provinces,id')
      ->field('address_line', 'địa chỉ', 'required|text|between:5,255')
      ->field('farm_area', 'diện tích canh tác', 'nullable|max:12')
      ->field('description', 'giới thiệu', 'nullable|multiline|max:5000')
      ->field('contact_name', 'người liên hệ', 'required|person_name|between:2,100')
      ->field('contact_phone', 'điện thoại liên hệ', 'required|phone')
      ->field('contact_email', 'email liên hệ', 'nullable|email|max:191')
      ->field('bank_name', 'ngân hàng', 'nullable|text|max:100')
      ->field('bank_account_number', 'số tài khoản', 'nullable|max:30')
      ->field('bank_account_holder', 'chủ tài khoản', 'nullable|person_name|max:100');

    $d = $v->data();
    if (($d['farm_area'] ?? null) !== null) {
        if (!preg_match('/^\d{1,8}(?:[.,]\d{1,2})?$/', (string)$d['farm_area']) || (float)str_replace(',', '.', (string)$d['farm_area']) <= 0) {
            $v->addError('farm_area', 'Diện tích là số héc-ta lớn hơn 0, tối đa 2 chữ số thập phân, ví dụ 12,5.');
        }
    }
    if (($d['bank_account_number'] ?? null) !== null && !preg_match('/^\d{6,30}$/', (string)$d['bank_account_number'])) {
        $v->addError('bank_account_number', 'Số tài khoản gồm 6 đến 30 chữ số.');
    }
    // Thông tin nhận chuyển khoản: điền đủ cả ba ô hoặc để trống cả ba
    $bank = array_filter([$d['bank_name'] ?? null, $d['bank_account_number'] ?? null, $d['bank_account_holder'] ?? null], static fn($x) => $x !== null);
    if ($bank !== [] && count($bank) < 3 && !$v->fails()) {
        foreach (['bank_name' => 'ngân hàng', 'bank_account_number' => 'số tài khoản', 'bank_account_holder' => 'chủ tài khoản'] as $k => $label) {
            if (($d[$k] ?? null) === null) {
                $v->addError($k, "Vui lòng nhập $label, hoặc để trống cả ba ô tài khoản ngân hàng.");
            }
        }
    }
    return $v;
}

/**
 * UC-S01: lưu hồ sơ trang trại. Supplier chờ duyệt, bị từ chối hoặc đã duyệt đều sửa được (BR02);
 * chờ duyệt lưu xong vẫn chờ duyệt. Bị từ chối và $resubmit thì chuyển về chờ duyệt, báo Admin.
 * Đã duyệt: ghi nhật ký tên cũ → mới, mã số thuế cũ → mới để Admin tra được. Slug giữ nguyên.
 * $logo, $cover: false giữ nguyên, null xóa, chuỗi là ảnh mới (trang đã tải lên trước).
 * Tài khoản demo bị khóa sửa ở production: BizError mã 3.
 * Trả danh sách ảnh cũ để trang xóa file sau khi lưu.
 *
 * @return string[]
 */
function supplier_profile_save(PDO $pdo, int $userId, array $d, $logo = false, $cover = false, bool $resubmit = false): array
{
    return tx($pdo, function () use ($pdo, $userId, $d, $logo, $cover, $resubmit): array {
        $s = supplier_ctx($pdo, $userId, false);
        if (demo_account_locked($s)) {
            throw new BizError(DEMO_LOCK_MESSAGE, 3);
        }
        $s = db_row($pdo, 'SELECT * FROM suppliers WHERE id = ? FOR UPDATE', [(int)$s['id']]) + ['password_hash' => $s['password_hash']];

        $sets = [
            'supplier_type' => $d['supplier_type'], 'business_name' => $d['business_name'], 'tax_code' => $d['tax_code'] ?? null,
            'province_id' => (int)$d['province_id'], 'address_line' => $d['address_line'],
            'farm_area' => ($d['farm_area'] ?? null) === null ? null : str_replace(',', '.', (string)$d['farm_area']),
            'description' => $d['description'] ?? null, 'contact_name' => $d['contact_name'], 'contact_phone' => $d['contact_phone'],
            'contact_email' => $d['contact_email'] ?? null, 'bank_name' => $d['bank_name'] ?? null,
            'bank_account_number' => $d['bank_account_number'] ?? null, 'bank_account_holder' => $d['bank_account_holder'] ?? null,
        ];
        $old = [];
        if ($logo !== false) {
            $sets['logo'] = $logo;
            $old[] = $s['logo'];
        }
        if ($cover !== false) {
            $sets['cover_image'] = $cover;
            $old[] = $s['cover_image'];
        }
        $resubmitted = false;
        if ($s['approval_status'] === 'rejected' && $resubmit) {
            $sets += ['approval_status' => 'pending', 'rejection_reason' => null, 'reviewed_by' => null, 'reviewed_at' => null];
            $resubmitted = true;
        }
        $cols = implode(', ', array_map(static fn($k) => "`$k` = ?", array_keys($sets)));
        db_exec($pdo, "UPDATE suppliers SET $cols WHERE id = ?", array_merge(array_values($sets), [(int)$s['id']]));

        $changes = [];
        if ($s['business_name'] !== $d['business_name']) {
            $changes[] = 'tên "' . $s['business_name'] . '" → "' . $d['business_name'] . '"';
        }
        if ((string)$s['tax_code'] !== (string)($d['tax_code'] ?? '')) {
            $changes[] = 'mã số thuế ' . ($s['tax_code'] ?? '(trống)') . ' → ' . ($d['tax_code'] ?? '(trống)');
        }
        activity_log($pdo, $userId, 'supplier.update_profile', 'supplier', (int)$s['id'],
            'Cập nhật hồ sơ trang trại' . ($changes ? ': ' . implode('; ', $changes) : ''));

        // Tài khoản nhận tiền đổi: để lại dấu vết, chỉ ghi 4 số cuối
        $bank = static fn(array $r): string => ($r['bank_name'] ?? '') === '' && ($r['bank_account_number'] ?? '') === '' ? '(trống)'
            : trim(($r['bank_name'] ?? '') . ' …' . substr((string)($r['bank_account_number'] ?? ''), -4) . ' (' . ($r['bank_account_holder'] ?? '') . ')');
        $bankChanged = false;
        foreach (['bank_name', 'bank_account_number', 'bank_account_holder'] as $k) {
            $bankChanged = $bankChanged || (string)$s[$k] !== (string)($d[$k] ?? '');
        }
        if ($bankChanged) {
            $desc = 'Đổi tài khoản ngân hàng: ' . $bank($s) . ' → ' . $bank($d);
            activity_log($pdo, $userId, 'supplier.update_bank', 'supplier', (int)$s['id'], $desc);
            if ($s['approval_status'] === 'approved') {
                notify_admins($pdo, 'supplier_bank_change', 'Nhà cung cấp đổi tài khoản ngân hàng',
                    $d['business_name'] . ': ' . $desc . '.', 'admin/suppliers.php?status=approved');
            }
        }

        if ($resubmitted) {
            activity_log($pdo, $userId, 'supplier.resubmit', 'supplier', (int)$s['id'], 'Gửi duyệt lại hồ sơ ' . $d['business_name']);
            notify_admins($pdo, 'supplier_resubmit', 'Hồ sơ nhà cung cấp gửi duyệt lại',
                $d['business_name'] . ' đã sửa hồ sơ bị từ chối và gửi duyệt lại.', 'admin/suppliers.php?status=pending');
        }
        return array_values(array_filter($old, static fn($p) => $p !== null && $p !== ''));
    });
}

// ===================================================================== UC-S02 nông sản

/** Danh mục Supplier được chọn: cấp 2 đang bật, danh mục cha cũng đang bật (BR05). */
function supplier_categories(PDO $pdo): array
{
    $rows = db_all($pdo, 'SELECT c.id, c.name, cp.id AS parent_id, cp.name AS parent_name
                          FROM categories c JOIN categories cp ON cp.id = c.parent_id
                          WHERE c.is_active = 1 AND cp.is_active = 1
                          ORDER BY cp.sort_order, cp.id, c.sort_order, c.id');
    $tree = [];
    foreach ($rows as $r) {
        $tree[(int)$r['parent_id']]['name'] = $r['parent_name'];
        $tree[(int)$r['parent_id']]['children'][] = ['id' => (int)$r['id'], 'name' => $r['name']];
    }
    return $tree;
}

function supplier_category_ok(PDO $pdo, int $categoryId, ?int $currentId = null): bool
{
    if ($currentId !== null && $categoryId === $currentId) {
        return true;    // sửa nông sản mà giữ danh mục cũ: Admin ẩn danh mục không làm Supplier kẹt (không cập nhật được tồn kho)
    }
    return db_one($pdo, 'SELECT 1 FROM categories c JOIN categories cp ON cp.id = c.parent_id
                         WHERE c.id = ? AND c.is_active = 1 AND cp.is_active = 1', [$categoryId]) !== false;
}

/**
 * Kiểm tra form nông sản. Trả [dữ liệu đã chuẩn hóa, lỗi theo ô].
 * Số lượng đọc theo đơn vị đang chọn (đơn vị đếm chỉ nhận số nguyên, BR08).
 */
function supplier_product_validate(PDO $pdo, array $input, ?int $currentCategory = null): array
{
    $v = new Validator($input);
    $v->field('name', 'tên nông sản', 'required|text|between:2,150')
      ->field('category_id', 'danh mục', 'required|pick|int')
      ->field('province_id', 'khu vực cung cấp', 'required|pick|int|exists:provinces,id')
      ->field('description', 'mô tả', 'nullable|multiline|max:5000')
      ->field('unit', 'đơn vị tính', 'required|pick|in:' . implode(',', array_keys(UNIT_LABELS)))
      ->field('harvest_date', 'ngày thu hoạch', 'nullable')
      ->field('quality_grade', 'phân loại chất lượng', 'required|pick|in:' . implode(',', array_keys(QUALITY_LABELS)))
      ->field('quality_note', 'ghi chú chất lượng', 'nullable|text|max:255')
      ->field('farming_standard', 'tiêu chuẩn canh tác', 'required|pick|in:' . implode(',', array_keys(FARMING_LABELS)));
    $d = $v->data();
    $errors = $v->errors();

    if (isset($d['category_id']) && !supplier_category_ok($pdo, (int)$d['category_id'], $currentCategory)) {
        $errors['category_id'] = 'Chỉ chọn được danh mục cấp 2 đang hiển thị.';
    }
    if (($d['harvest_date'] ?? null) !== null) {
        $hd = supplier_date_parse((string)$d['harvest_date']);
        if ($hd === null) {
            $errors['harvest_date'] = 'Ngày thu hoạch không hợp lệ.';
        } elseif ($hd > date('Y-m-d', strtotime('+1 year'))) {
            $errors['harvest_date'] = 'Ngày thu hoạch của lô hàng đang bán không quá 1 năm tới.';
        }
        $d['harvest_date'] = $hd;
    }
    [$d['base_price'], $err] = supplier_money_parse((string)($input['base_price'] ?? ''));
    if ($err !== null) {
        $errors['base_price'] = $err;
    }
    $unit = (string)($d['unit'] ?? 'kg');
    [$d['stock_quantity'], $err] = supplier_qty_parse((string)($input['stock_quantity'] ?? ''), $unit, true);
    if ($err !== null) {
        $errors['stock_quantity'] = $err;
    }
    [$d['min_order_qty'], $err] = supplier_qty_parse((string)($input['min_order_qty'] ?? ''), $unit);
    if ($err !== null) {
        $errors['min_order_qty'] = $err;
    }
    return [$d, $errors];
}

/** Nông sản đã có đơn hàng hoặc dòng báo giá liên kết (BR05: không xóa hẳn được). */
function supplier_product_has_orders(PDO $pdo, int $productId): bool
{
    return db_one($pdo, 'SELECT 1 FROM order_details WHERE product_id = ? LIMIT 1', [$productId]) !== false
        || db_one($pdo, 'SELECT 1 FROM quotation_items WHERE product_id = ? LIMIT 1', [$productId]) !== false;
}

/** Bậc giá hiện có, ngưỡng tăng dần: [['min' => .., 'price' => ..]] */
function supplier_tiers(PDO $pdo, int $productId): array
{
    return pricing_tiers($pdo, $productId);
}

/**
 * BR06: ngưỡng lớn hơn MOQ, không trùng; ngưỡng cao hơn thì đơn giá thấp hơn; mọi bậc thấp hơn giá niêm yết.
 * Đơn vị đếm: ngưỡng là số nguyên (BR08). Trả thông báo lỗi đầu tiên hoặc null.
 */
function supplier_tiers_check(array $tiers, float $basePrice, float $moq, string $unit): ?string
{
    if (count($tiers) > SUPPLIER_MAX_TIERS) {
        return 'Tối đa ' . SUPPLIER_MAX_TIERS . ' bậc giá.';
    }
    usort($tiers, static fn($a, $b) => $a['min'] <=> $b['min']);
    $prev = null;
    foreach ($tiers as $t) {
        $label = 'Bậc từ ' . qty_vn($t['min'], $unit);
        if ($t['min'] <= 0 || $t['price'] <= 0) {
            return 'Ngưỡng và đơn giá của bậc giá phải lớn hơn 0.';
        }
        if (unit_is_count($unit) && abs($t['min'] - round($t['min'])) > 1e-9) {
            return "$label: đơn vị " . unit_label($unit) . ' chỉ nhận số nguyên.';
        }
        if ($t['min'] <= $moq + 1e-9) {
            return "$label: ngưỡng phải lớn hơn số lượng đặt tối thiểu " . qty_vn($moq, $unit) . ' (BR06).';
        }
        if ($t['price'] >= $basePrice) {
            return "$label: đơn giá " . money($t['price']) . ' phải thấp hơn giá niêm yết ' . money($basePrice) . ' (BR06).';
        }
        if ($prev !== null) {
            if (abs($t['min'] - $prev['min']) < 1e-9) {
                return 'Hai bậc giá trùng ngưỡng ' . qty_vn($t['min'], $unit) . ' (BR06).';
            }
            if ($t['price'] >= $prev['price']) {
                return "$label: ngưỡng cao hơn thì đơn giá phải thấp hơn bậc trước (" . money($prev['price']) . ') (BR06).';
            }
        }
        $prev = $t;
    }
    return null;
}

/** Slug "ten-nong-san-<id>" như dữ liệu demo */
function supplier_product_slug(string $name, int $id): string
{
    $base = slugify($name, 170);
    return ($base === '' ? 'nong-san' : $base) . '-' . $id;
}

/** Thêm dòng nông sản (dùng chung cho UC-S02 và chuyển mùa vụ). Gọi trong transaction. */
function supplier_product_insert(PDO $pdo, array $ctx, array $d): int
{
    $id = db_insert(
        $pdo,
        "INSERT INTO products (supplier_id, category_id, province_id, name, slug, description, unit, base_price, stock_quantity,
                               min_order_qty, harvest_date, quality_grade, quality_note, farming_standard, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')",
        [(int)$ctx['id'], (int)$d['category_id'], (int)$d['province_id'], $d['name'], 'tam-' . bin2hex(random_bytes(8)),
         $d['description'] ?? null, $d['unit'], $d['base_price'], $d['stock_quantity'], $d['min_order_qty'],
         $d['harvest_date'] ?? null, $d['quality_grade'], $d['quality_note'] ?? null, $d['farming_standard']]
    );
    db_exec($pdo, 'UPDATE products SET slug = ? WHERE id = ?', [supplier_product_slug((string)$d['name'], $id), $id]);
    return $id;
}

/**
 * UC-S02: thêm ($productId null) hoặc sửa nông sản. $d từ supplier_product_validate().
 * Khi sửa: không sửa nông sản đã ngừng kinh doanh; tồn kho không dưới giữ chỗ + số dư đợt (BR35);
 * giá niêm yết, MOQ mới vẫn đúng BR06 với bậc giá hiện có và giá ưu đãi của đợt chưa kết thúc vẫn thấp hơn (BR09);
 * đổi đơn vị bị chặn khi đã có đơn, có giữ chỗ hoặc có đợt dư thừa chưa kết thúc.
 */
function supplier_product_save(PDO $pdo, int $userId, ?int $productId, array $d): int
{
    return tx($pdo, function () use ($pdo, $userId, $productId, $d): int {
        $ctx = supplier_ctx($pdo, $userId);
        if ($productId === null) {
            if (!supplier_category_ok($pdo, (int)$d['category_id'])) {
                throw new BizError('Chỉ chọn được danh mục cấp 2 đang hiển thị (BR05).');
            }
            $id = supplier_product_insert($pdo, $ctx, $d);
            activity_log($pdo, $userId, 'product.create', 'product', $id, 'Thêm nông sản ' . $d['name']);
            return $id;
        }

        $p = supplier_lock_product($pdo, $ctx, $productId);
        if ($p['status'] === 'archived') {
            throw new BizError('Nông sản đã ngừng kinh doanh, không sửa được nữa.');
        }
        // Tồn kho lúc mở form: đơn RFQ (và đơn Giai đoạn 8) có thể đã trừ kho từ lúc đó, ghi đè sẽ sinh hàng ảo
        if (isset($d['stock_seen']) && abs((float)$p['stock_quantity'] - (float)$d['stock_seen']) > SUPPLIER_QTY_EPS) {
            throw new BizError(!empty($d['stock_seen_missing'])
                ? 'Tồn kho hiện là ' . qty_vn((float)$p['stock_quantity'], $p['unit']) . ', hãy mở lại form rồi lưu.'
                : 'Tồn kho vừa thay đổi từ ' . qty_vn((float)$d['stock_seen'], $p['unit']) . ' thành '
                . qty_vn((float)$p['stock_quantity'], $p['unit']) . ', có thể do đơn vừa trừ kho. Ô tồn kho đã cập nhật theo số mới; hãy nhập lại rồi lưu.');
        }
        if (!supplier_category_ok($pdo, (int)$d['category_id'], (int)$p['category_id'])) {
            throw new BizError('Chỉ chọn được danh mục cấp 2 đang hiển thị (BR05).');
        }
        $pool = supplier_surplus_pool_row($pdo, $productId, true);
        if ($d['unit'] !== $p['unit']) {
            if ((float)$p['reserved_quantity'] > 0 || $pool !== null || supplier_product_has_orders($pdo, $productId)) {
                throw new BizError('Không đổi được đơn vị tính: nông sản đã có đơn hàng, báo giá, giữ chỗ hoặc đợt dư thừa chưa kết thúc.');
            }
        }
        $min = (float)$p['reserved_quantity'] + supplier_surplus_pool($pool);
        if ($d['stock_quantity'] < $min - SUPPLIER_QTY_EPS) {
            throw new BizError('Không thể giảm tồn kho xuống ' . qty_vn($d['stock_quantity'], $d['unit']) . ': đang có '
                . qty_vn((float)$p['reserved_quantity'], $d['unit']) . ' giữ chỗ cho đơn chờ xác nhận và '
                . qty_vn(supplier_surplus_pool($pool), $d['unit']) . ' dành cho đợt dư thừa (BR35). Hãy xử lý các đơn đó hoặc kết thúc đợt trước.');
        }
        $tierError = supplier_tiers_check(supplier_tiers($pdo, $productId), (float)$d['base_price'], (float)$d['min_order_qty'], (string)$d['unit']);
        if ($tierError !== null) {
            throw new BizError('Giá niêm yết, số lượng tối thiểu hoặc đơn vị mới không khớp bậc giá hiện có. ' . $tierError . ' Hãy sửa bậc giá trước.');
        }
        if ($pool !== null && (float)$pool['discount_price'] >= (float)$d['base_price']) {
            throw new BizError('Giá niêm yết mới phải cao hơn giá ưu đãi ' . money((float)$pool['discount_price'])
                . ' của đợt dư thừa chưa kết thúc (BR09).');
        }
        db_exec(
            $pdo,
            'UPDATE products SET category_id = ?, province_id = ?, name = ?, slug = ?, description = ?, unit = ?, base_price = ?,
                    stock_quantity = ?, min_order_qty = ?, harvest_date = ?, quality_grade = ?, quality_note = ?, farming_standard = ?
             WHERE id = ?',
            [(int)$d['category_id'], (int)$d['province_id'], $d['name'], supplier_product_slug((string)$d['name'], $productId),
             $d['description'] ?? null, $d['unit'], $d['base_price'], $d['stock_quantity'], $d['min_order_qty'], $d['harvest_date'] ?? null,
             $d['quality_grade'], $d['quality_note'] ?? null, $d['farming_standard'], $productId]
        );
        activity_log($pdo, $userId, 'product.update', 'product', $productId, 'Sửa nông sản ' . $d['name']);
        return $productId;
    });
}

/** UC-S02 + BR35: chỉ đổi tồn kho, không thấp hơn giữ chỗ + phần số dư của đợt chưa kết thúc. */
function supplier_set_stock(PDO $pdo, int $userId, int $productId, float $newStock): void
{
    tx($pdo, function () use ($pdo, $userId, $productId, $newStock): void {
        $p = supplier_lock_product($pdo, supplier_ctx($pdo, $userId), $productId);
        if ($p['status'] === 'archived') {
            throw new BizError('Nông sản đã ngừng kinh doanh.');
        }
        $pool = supplier_surplus_pool(supplier_surplus_pool_row($pdo, $productId, true));
        $min = (float)$p['reserved_quantity'] + $pool;
        if ($newStock < 0 || $newStock < $min - SUPPLIER_QTY_EPS) {
            throw new BizError('Không thể giảm tồn kho xuống ' . qty_vn(max(0.0, $newStock), $p['unit']) . ': đang có '
                . qty_vn((float)$p['reserved_quantity'], $p['unit']) . ' giữ chỗ cho đơn chờ xác nhận và '
                . qty_vn($pool, $p['unit']) . ' dành cho đợt dư thừa (BR35).');
        }
        db_exec($pdo, 'UPDATE products SET stock_quantity = ? WHERE id = ?', [$newStock, $productId]);
        activity_log($pdo, $userId, 'product.update', 'product', $productId, 'Đổi tồn kho thành ' . qty_vn($newStock, $p['unit']));
    });
}

/** Bật bán (active) hoặc tạm ngừng (paused). Nông sản đã ngừng kinh doanh không bật lại. */
function supplier_product_set_status(PDO $pdo, int $userId, int $productId, string $status): void
{
    if (!in_array($status, ['active', 'paused'], true)) {
        throw new BizError('Trạng thái không hợp lệ.');
    }
    tx($pdo, function () use ($pdo, $userId, $productId, $status): void {
        $p = supplier_lock_product($pdo, supplier_ctx($pdo, $userId), $productId);
        if ($p['status'] === 'archived') {
            throw new BizError('Nông sản đã ngừng kinh doanh, không bật bán lại được.');
        }
        db_exec($pdo, 'UPDATE products SET status = ? WHERE id = ?', [$status, $productId]);
        activity_log($pdo, $userId, $status === 'active' ? 'product.activate' : 'product.pause', 'product', $productId,
            ($status === 'active' ? 'Bật bán ' : 'Tạm ngừng bán ') . $p['name']);
    });
}

/**
 * UC-S02 xóa nông sản. Đang có đơn chờ xác nhận (giữ chỗ) thì không cho xóa.
 * Đã có đơn hàng hoặc báo giá: chỉ chuyển "Ngừng kinh doanh" (archived, BR05) và kết thúc đợt dư thừa đang mở.
 * Chưa có: xóa hẳn (xóa lượt yêu thích trước vì khóa ngoại RESTRICT); file ảnh chỉ bị xóa SAU KHI transaction commit.
 * Trả 'deleted' hoặc 'archived'.
 */
function supplier_product_delete(PDO $pdo, int $userId, int $productId): string
{
    $files = [];
    $mode = tx($pdo, function () use ($pdo, $userId, $productId, &$files): string {
        $files = [];   // tx() có thể chạy lại
        $p = supplier_lock_product($pdo, supplier_ctx($pdo, $userId), $productId);
        if ((float)$p['reserved_quantity'] > 0) {
            throw new BizError('Nông sản đang có ' . qty_vn((float)$p['reserved_quantity'], $p['unit'])
                . ' giữ chỗ cho đơn chờ xác nhận. Hãy xử lý các đơn đó trước khi xóa.');
        }
        if (supplier_product_has_orders($pdo, $productId)) {
            if ($p['status'] === 'archived') {
                throw new BizError('Nông sản đã ngừng kinh doanh.');
            }
            db_exec($pdo, "UPDATE products SET status = 'archived' WHERE id = ?", [$productId]);
            db_exec($pdo, 'UPDATE surplus_products SET is_closed = 1, closed_at = NOW()
                           WHERE product_id = ? AND is_closed = 0 AND end_at > NOW()', [$productId]);
            activity_log($pdo, $userId, 'product.archive', 'product', $productId, 'Ngừng kinh doanh ' . $p['name'] . ' (đã có đơn hàng nên không xóa hẳn)');
            return 'archived';
        }
        $files = array_column(db_all($pdo, 'SELECT image_path FROM product_images WHERE product_id = ?', [$productId]), 'image_path');
        db_exec($pdo, 'DELETE FROM favorites WHERE product_id = ?', [$productId]);
        db_exec($pdo, 'DELETE FROM products WHERE id = ?', [$productId]);
        activity_log($pdo, $userId, 'product.delete', 'product', $productId, 'Xóa nông sản ' . $p['name']);
        return 'deleted';
    });
    foreach ($files as $f) {
        upload_delete($f);       // sau commit: rollback thì ảnh vẫn còn
    }
    return $mode;
}

/**
 * Thêm ảnh đã tải lên (đường dẫn từ upload_image) vào nông sản, tối đa SUPPLIER_MAX_IMAGES ảnh.
 * Chưa có ảnh chính thì ảnh đầu tiên thành ảnh chính. Lỗi thì xóa các file vừa tải.
 *
 * @param string[] $paths
 */
function supplier_product_add_images(PDO $pdo, int $userId, int $productId, array $paths): void
{
    try {
        tx($pdo, function () use ($pdo, $userId, $productId, $paths): void {
            $p = supplier_lock_product($pdo, supplier_ctx($pdo, $userId), $productId);
            if ($p['status'] === 'archived') {
                throw new BizError('Nông sản đã ngừng kinh doanh, không thêm ảnh được nữa.');
            }
            $count = (int)db_one($pdo, 'SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$productId]);
            if ($count + count($paths) > SUPPLIER_MAX_IMAGES) {
                throw new BizError('Mỗi nông sản có tối đa ' . SUPPLIER_MAX_IMAGES . ' ảnh; đang có ' . $count . ' ảnh.');
            }
            $hasPrimary = db_one($pdo, 'SELECT 1 FROM product_images WHERE product_id = ? AND is_primary = 1', [$productId]) !== false;
            $order = (int)db_one($pdo, 'SELECT COALESCE(MAX(sort_order), 0) FROM product_images WHERE product_id = ?', [$productId]);
            foreach ($paths as $path) {
                db_insert($pdo, 'INSERT INTO product_images (product_id, image_path, is_primary, sort_order) VALUES (?, ?, ?, ?)',
                    [$productId, $path, $hasPrimary ? 0 : 1, ++$order]);
                $hasPrimary = true;
            }
        });
    } catch (Throwable $e) {
        foreach ($paths as $path) {
            upload_delete($path);
        }
        throw $e;
    }
}

/**
 * Lưu các ảnh tải lên vào uploads/products/. Lỗi bất kỳ (kể cả lỗi GD, ghi đĩa) thì xóa các file đã ghi rồi ném lại.
 *
 * @return string[]
 */
function supplier_upload_images(array $files, array $opts = []): array
{
    $paths = [];
    $file = [];
    try {
        foreach ($files as $file) {
            $paths[] = upload_image($file, 'products', $opts + ['max_dim' => PRODUCT_IMAGE_DIM]);
        }
        return $paths;
    } catch (Throwable $e) {
        array_map('upload_delete', $paths);
        if ($e instanceof BizError) {
            throw new BizError('Ảnh "' . str_limit((string)($file['name'] ?? ''), 60) . '": ' . $e->getMessage());
        }
        throw $e;
    }
}

/** Ảnh của nông sản thuộc Supplier này (khóa dòng nông sản trước, đúng thứ tự khóa) */
function supplier_lock_image(PDO $pdo, array $ctx, int $imageId): array
{
    $productId = db_one($pdo, 'SELECT i.product_id FROM product_images i JOIN products p ON p.id = i.product_id
                               WHERE i.id = ? AND p.supplier_id = ?', [$imageId, (int)$ctx['id']]);
    if ($productId === false) {
        throw new BizError('Không tìm thấy ảnh của bạn.');
    }
    supplier_lock_product($pdo, $ctx, (int)$productId);
    $img = db_row($pdo, 'SELECT * FROM product_images WHERE id = ? AND product_id = ? FOR UPDATE', [$imageId, (int)$productId]);
    if ($img === null) {
        throw new BizError('Không tìm thấy ảnh của bạn.');
    }
    return $img;
}

/** Xóa một ảnh; ảnh chính bị xóa thì ảnh kế tiếp thành ảnh chính. File bị xóa sau commit. */
function supplier_product_delete_image(PDO $pdo, int $userId, int $imageId): void
{
    $path = tx($pdo, function () use ($pdo, $userId, $imageId): string {
        $img = supplier_lock_image($pdo, supplier_ctx($pdo, $userId), $imageId);
        db_exec($pdo, 'DELETE FROM product_images WHERE id = ?', [$imageId]);
        if ((int)$img['is_primary'] === 1) {
            db_exec($pdo, 'UPDATE product_images SET is_primary = 1 WHERE product_id = ? ORDER BY sort_order, id LIMIT 1', [(int)$img['product_id']]);
        }
        return (string)$img['image_path'];
    });
    upload_delete($path);
}

function supplier_product_primary_image(PDO $pdo, int $userId, int $imageId): void
{
    tx($pdo, function () use ($pdo, $userId, $imageId): void {
        $img = supplier_lock_image($pdo, supplier_ctx($pdo, $userId), $imageId);
        db_exec($pdo, 'UPDATE product_images SET is_primary = (id = ?) WHERE product_id = ?', [$imageId, (int)$img['product_id']]);
    });
}

// ===================================================================== UC-S03 bậc giá

/**
 * Đọc các dòng bậc giá từ form (tier_min[], tier_price[]); dòng để trống cả hai ô bị bỏ qua.
 * Trả [danh sách bậc, lỗi hoặc null].
 */
function supplier_tiers_from_input(array $mins, array $prices, string $unit): array
{
    $tiers = [];
    foreach ($mins as $i => $rawMin) {
        $rawMin = is_string($rawMin) ? trim($rawMin) : '';
        $rawPrice = is_string($prices[$i] ?? null) ? trim($prices[$i]) : '';
        if ($rawMin === '' && $rawPrice === '') {
            continue;
        }
        [$min, $err] = supplier_qty_parse($rawMin, $unit);
        if ($err !== null) {
            return [[], 'Ngưỡng dòng ' . ($i + 1) . ': ' . $err];
        }
        [$price, $err] = supplier_money_parse($rawPrice);
        if ($err !== null) {
            return [[], 'Đơn giá dòng ' . ($i + 1) . ': ' . $err];
        }
        $tiers[] = ['min' => $min, 'price' => $price];
    }
    return [$tiers, null];
}

/** UC-S03: thay toàn bộ bậc giá của nông sản (thêm, sửa, xóa trong một lần lưu), kiểm tra BR06. */
function supplier_tiers_save(PDO $pdo, int $userId, int $productId, array $tiers): void
{
    tx($pdo, function () use ($pdo, $userId, $productId, $tiers): void {
        $p = supplier_lock_product($pdo, supplier_ctx($pdo, $userId), $productId);
        if ($p['status'] === 'archived') {
            throw new BizError('Nông sản đã ngừng kinh doanh.');
        }
        $err = supplier_tiers_check($tiers, (float)$p['base_price'], (float)$p['min_order_qty'], (string)$p['unit']);
        if ($err !== null) {
            throw new BizError($err);
        }
        db_exec($pdo, 'DELETE FROM bulk_prices WHERE product_id = ?', [$productId]);
        foreach ($tiers as $t) {
            db_insert($pdo, 'INSERT INTO bulk_prices (product_id, min_quantity, unit_price) VALUES (?, ?, ?)', [$productId, $t['min'], $t['price']]);
        }
        activity_log($pdo, $userId, 'product.update_prices', 'product', $productId, 'Cập nhật ' . count($tiers) . ' bậc giá của ' . $p['name']);
    });
}

// ===================================================================== UC-S04 đợt dư thừa

/** Kiểm tra form đợt dư thừa. $unit để đọc số lượng. Trả [dữ liệu, lỗi]. */
function supplier_surplus_validate(array $input, string $unit): array
{
    $v = new Validator($input);
    $v->field('reason', 'lý do dư', 'required|pick|in:' . implode(',', array_keys(SURPLUS_REASON_LABELS)))
      ->field('note', 'mô tả thêm', 'nullable|text|max:500');
    $d = $v->data();
    $errors = $v->errors();
    [$d['quantity'], $err] = supplier_qty_parse((string)($input['quantity'] ?? ''), $unit);
    if ($err !== null) {
        $errors['quantity'] = $err;
    }
    [$d['discount_price'], $err] = supplier_money_parse((string)($input['discount_price'] ?? ''));
    if ($err !== null) {
        $errors['discount_price'] = $err;
    }
    $rawStart = is_string($input['start_at'] ?? null) ? trim($input['start_at']) : '';
    $d['start_at'] = $rawStart === '' ? null : supplier_datetime_parse($rawStart);
    if ($rawStart !== '' && $d['start_at'] === null) {
        $errors['start_at'] = 'Thời gian bắt đầu không hợp lệ.';
    }
    $d['end_at'] = supplier_datetime_parse(is_string($input['end_at'] ?? null) ? $input['end_at'] : '');
    if ($d['end_at'] === null) {
        $errors['end_at'] = 'Vui lòng chọn thời gian kết thúc hợp lệ.';
    }
    return [$d, $errors];
}

/** Kiểm tra chung BR09 cho tạo và sửa đợt; $start đã chuẩn hóa. */
function supplier_surplus_rules(array $p, float $qty, float $price, string $start, string $end): void
{
    $available = product_available($p);
    if ($qty <= 0 || $qty > $available + SUPPLIER_QTY_EPS) {
        throw new BizError('Số lượng dư phải lớn hơn 0 và không vượt số lượng có thể đặt ' . qty_vn($available, $p['unit']) . ' (BR09).');
    }
    if ($price >= (float)$p['base_price']) {
        throw new BizError('Giá ưu đãi phải thấp hơn giá niêm yết ' . money((float)$p['base_price']) . ' (BR09).');
    }
    if ($end <= $start) {
        throw new BizError('Thời gian kết thúc phải sau thời gian bắt đầu (BR09).');
    }
    if ($end <= supplier_now()) {
        throw new BizError('Thời gian kết thúc phải ở tương lai.');
    }
}

/**
 * UC-S04: tạo đợt dư thừa trên nông sản đang bán của mình (BR09).
 * Đợt cũ đã bán hết số dư nhưng còn trong thời hạn được đánh dấu kết thúc trước (BR11: số dư về 0 là kết thúc),
 * để nếu sau này đơn bị hủy và hoàn số dư thì đợt cũ không "sống lại" song song với đợt mới.
 * Bỏ trống hoặc chọn thời gian bắt đầu đã qua thì bắt đầu ngay.
 */
function supplier_surplus_create(PDO $pdo, int $userId, int $productId, array $d): int
{
    return tx($pdo, function () use ($pdo, $userId, $productId, $d): int {
        $p = supplier_lock_product($pdo, supplier_ctx($pdo, $userId), $productId);
        if ($p['status'] !== 'active' || (int)$p['is_hidden'] === 1) {
            throw new BizError('Chỉ tạo đợt dư thừa cho nông sản đang bán.');
        }
        db_exec($pdo, 'UPDATE surplus_products SET is_closed = 1, closed_at = NOW()
                       WHERE product_id = ? AND is_closed = 0 AND end_at > NOW() AND remaining_quantity = 0', [$productId]);
        if (supplier_surplus_pool_row($pdo, $productId, true) !== null) {
            throw new BizError('Nông sản đã có một đợt dư thừa chưa kết thúc (BR09). Hãy kết thúc đợt đó trước.');
        }
        $now = supplier_now();
        $start = ($d['start_at'] ?? null) === null || $d['start_at'] < $now ? $now : (string)$d['start_at'];
        supplier_surplus_rules($p, (float)$d['quantity'], (float)$d['discount_price'], $start, (string)$d['end_at']);
        $id = db_insert(
            $pdo,
            'INSERT INTO surplus_products (product_id, surplus_quantity, remaining_quantity, discount_price, start_at, end_at, reason, note)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$productId, $d['quantity'], $d['quantity'], $d['discount_price'], $start, $d['end_at'], $d['reason'], $d['note'] ?? null]
        );
        activity_log($pdo, $userId, 'surplus.create', 'surplus', $id, 'Tạo đợt dư thừa ' . qty_vn((float)$d['quantity'], $p['unit']) . ' cho ' . $p['name']);
        return $id;
    });
}

/** Khóa nông sản rồi đợt dư thừa của Supplier (đúng thứ tự products → surplus_products). Trả [nông sản, đợt]. */
function supplier_lock_surplus(PDO $pdo, array $ctx, int $surplusId): array
{
    $productId = db_one($pdo, 'SELECT sp.product_id FROM surplus_products sp JOIN products p ON p.id = sp.product_id
                               WHERE sp.id = ? AND p.supplier_id = ?', [$surplusId, (int)$ctx['id']]);
    if ($productId === false) {
        throw new BizError('Không tìm thấy đợt dư thừa của bạn.');
    }
    $p = supplier_lock_product($pdo, $ctx, (int)$productId);
    $s = db_row($pdo, 'SELECT * FROM surplus_products WHERE id = ? FOR UPDATE', [$surplusId]);
    return [$p, $s];
}

/** Đợt còn chưa kết thúc (BR11)? */
function supplier_surplus_open(array $s): bool
{
    return (int)$s['is_closed'] === 0 && (string)$s['end_at'] > supplier_now() && (float)$s['remaining_quantity'] > 0;
}

/**
 * UC-S04: sửa đợt khi chưa có đơn nào đặt trên đợt (kể cả đơn đã hủy). Đợt đã bắt đầu giữ nguyên thời gian bắt đầu.
 * Số lượng mới không vượt số lượng có thể đặt của nông sản; kết thúc phải ở tương lai.
 */
function supplier_surplus_update(PDO $pdo, int $userId, int $surplusId, array $d): void
{
    tx($pdo, function () use ($pdo, $userId, $surplusId, $d): void {
        [$p, $s] = supplier_lock_surplus($pdo, supplier_ctx($pdo, $userId), $surplusId);
        if (!supplier_surplus_open($s)) {
            throw new BizError('Đợt dư thừa đã kết thúc, không sửa được.');
        }
        if (db_one($pdo, 'SELECT 1 FROM order_details WHERE surplus_id = ? LIMIT 1', [$surplusId]) !== false) {
            throw new BizError('Đợt đã có đơn hàng nên không sửa được; bạn có thể kết thúc sớm rồi tạo đợt mới.');
        }
        $now = supplier_now();
        $started = (string)$s['start_at'] <= $now;
        $start = $started ? (string)$s['start_at'] : (($d['start_at'] ?? null) === null || $d['start_at'] < $now ? $now : (string)$d['start_at']);
        supplier_surplus_rules($p, (float)$d['quantity'], (float)$d['discount_price'], $start, (string)$d['end_at']);
        db_exec($pdo, 'UPDATE surplus_products SET surplus_quantity = ?, remaining_quantity = ?, discount_price = ?, start_at = ?, end_at = ?,
                              reason = ?, note = ? WHERE id = ?',
            [$d['quantity'], $d['quantity'], $d['discount_price'], $start, $d['end_at'], $d['reason'], $d['note'] ?? null, $surplusId]);
        activity_log($pdo, $userId, 'surplus.update', 'surplus', $surplusId, 'Sửa đợt dư thừa của ' . $p['name']);
    });
}

/**
 * UC-S04: kết thúc đợt sớm, kể cả đợt đang bị Admin ẩn. Đơn đã đặt giữ giá ưu đãi đã ghi trong đơn;
 * đơn chờ xác nhận vẫn giữ chỗ trên số dư cho tới khi được xử lý (reserved_quantity không đổi).
 */
function supplier_surplus_close(PDO $pdo, int $userId, int $surplusId): void
{
    tx($pdo, function () use ($pdo, $userId, $surplusId): void {
        [$p, $s] = supplier_lock_surplus($pdo, supplier_ctx($pdo, $userId), $surplusId);
        if ((int)$s['is_closed'] === 1 || (string)$s['end_at'] <= supplier_now()) {
            throw new BizError('Đợt dư thừa đã kết thúc.');
        }
        db_exec($pdo, 'UPDATE surplus_products SET is_closed = 1, closed_at = NOW() WHERE id = ?', [$surplusId]);
        activity_log($pdo, $userId, 'surplus.close', 'surplus', $surplusId, 'Kết thúc sớm đợt dư thừa của ' . $p['name']);
    });
}

/** Trạng thái hiển thị của đợt (suy ra, không lưu cột – mục 7.5) */
function supplier_surplus_state(array $s): string
{
    if (!supplier_surplus_open($s)) {
        return 'ended';
    }
    return (string)$s['start_at'] > supplier_now() ? 'upcoming' : 'active';
}

/** Các đợt dư thừa của Supplier, mới nhất trước, kèm tên nông sản và có đơn hay chưa */
function supplier_surplus_list(PDO $pdo, int $supplierId): array
{
    return db_all($pdo, 'SELECT sp.*, p.name AS product_name, p.unit, p.base_price, p.status AS product_status,
                                EXISTS(SELECT 1 FROM order_details d WHERE d.surplus_id = sp.id) AS has_orders
                         FROM surplus_products sp JOIN products p ON p.id = sp.product_id
                         WHERE p.supplier_id = ? ORDER BY sp.id DESC', [$supplierId]);
}

// ===================================================================== UC-S05 mùa vụ

/** Kiểm tra form mùa vụ (BR13). Trả [dữ liệu, lỗi]. */
function supplier_seasonal_validate(PDO $pdo, array $input, ?int $currentCategory = null): array
{
    $v = new Validator($input);
    $v->field('product_name', 'tên nông sản', 'required|text|between:2,150')
      ->field('category_id', 'danh mục', 'required|pick|int')
      ->field('province_id', 'khu vực sản xuất', 'required|pick|int|exists:provinces,id')
      ->field('description', 'mô tả vụ mùa', 'nullable|multiline|max:5000')
      ->field('unit', 'đơn vị tính', 'required|pick|in:' . implode(',', array_keys(UNIT_LABELS)))
      ->field('quality_grade', 'phân loại chất lượng', 'required|pick|in:' . implode(',', array_keys(QUALITY_LABELS)))
      ->field('farming_standard', 'tiêu chuẩn canh tác', 'required|pick|in:' . implode(',', array_keys(FARMING_LABELS)));
    $d = $v->data();
    $errors = $v->errors();
    if (isset($d['category_id']) && !supplier_category_ok($pdo, (int)$d['category_id'], $currentCategory)) {
        $errors['category_id'] = 'Chỉ chọn được danh mục cấp 2 đang hiển thị.';
    }
    foreach (['harvest_start' => 'ngày bắt đầu thu hoạch', 'harvest_end' => 'ngày kết thúc thu hoạch'] as $k => $label) {
        $d[$k] = supplier_date_parse(is_string($input[$k] ?? null) ? $input[$k] : '');
        if ($d[$k] === null) {
            $errors[$k] = "Vui lòng chọn $label hợp lệ.";
        }
    }
    $unit = (string)($d['unit'] ?? 'kg');
    [$d['expected_yield'], $err] = supplier_qty_parse((string)($input['expected_yield'] ?? ''), $unit);
    if ($err !== null) {
        $errors['expected_yield'] = $err;
    }
    [$d['available_quantity'], $err] = supplier_qty_parse((string)($input['available_quantity'] ?? ''), $unit);
    if ($err !== null) {
        $errors['available_quantity'] = $err;
    }
    [$d['expected_price'], $err] = supplier_money_parse((string)($input['expected_price'] ?? ''));
    if ($err !== null) {
        $errors['expected_price'] = $err;
    }
    return [$d, $errors];
}

/** BR13: sản lượng có thể cung cấp ≤ dự kiến; kết thúc thu hoạch không trước bắt đầu và không ở quá khứ. */
function supplier_seasonal_rules(array $d): void
{
    if ($d['harvest_end'] < $d['harvest_start']) {
        throw new BizError('Ngày kết thúc thu hoạch không được trước ngày bắt đầu.');
    }
    if ($d['harvest_end'] < date('Y-m-d')) {
        throw new BizError('Ngày kết thúc thu hoạch dự kiến không được nằm trong quá khứ (BR13).');
    }
    if ((float)$d['available_quantity'] > (float)$d['expected_yield'] + SUPPLIER_QTY_EPS) {
        throw new BizError('Sản lượng có thể cung cấp không được vượt sản lượng dự kiến (BR13).');
    }
}

/** Khóa nguồn cung mùa vụ của Supplier */
function supplier_lock_seasonal(PDO $pdo, array $ctx, int $id): array
{
    $s = db_row($pdo, 'SELECT * FROM seasonal_supplies WHERE id = ? AND supplier_id = ? FOR UPDATE', [$id, (int)$ctx['id']]);
    if ($s === null) {
        throw new BizError('Không tìm thấy nguồn cung mùa vụ của bạn.');
    }
    return $s;
}

/**
 * UC-S05: đăng ($id null) hoặc sửa nguồn cung đang mở. $image: false giữ nguyên, null xóa, chuỗi là ảnh mới.
 * Trả [id, ảnh cũ cần xóa hoặc null].
 */
function supplier_seasonal_save(PDO $pdo, int $userId, ?int $id, array $d, $image = false): array
{
    return tx($pdo, function () use ($pdo, $userId, $id, $d, $image): array {
        $ctx = supplier_ctx($pdo, $userId);
        $s = $id === null ? null : supplier_lock_seasonal($pdo, $ctx, $id);
        // Sửa mà giữ danh mục cũ thì được dù Admin đã ẩn danh mục đó; đăng mới hoặc đổi danh mục phải là danh mục đang hiển thị
        if (!supplier_category_ok($pdo, (int)$d['category_id'], $s === null ? null : (int)$s['category_id'])) {
            throw new BizError('Chỉ chọn được danh mục cấp 2 đang hiển thị (BR05).');
        }
        supplier_seasonal_rules($d);
        $vals = [(int)$d['category_id'], (int)$d['province_id'], $d['product_name'], $d['description'] ?? null, $d['harvest_start'],
                 $d['harvest_end'], $d['expected_yield'], $d['available_quantity'], $d['unit'], $d['expected_price'],
                 $d['quality_grade'], $d['farming_standard']];
        if ($id === null) {
            $newId = db_insert($pdo, 'INSERT INTO seasonal_supplies (category_id, province_id, product_name, description, harvest_start, harvest_end,
                                       expected_yield, available_quantity, unit, expected_price, quality_grade, farming_standard, image, supplier_id)
                                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                array_merge($vals, [$image === false ? null : $image, (int)$ctx['id']]));
            activity_log($pdo, $userId, 'seasonal.create', 'seasonal_supply', $newId, 'Đăng nguồn cung mùa vụ ' . $d['product_name']);
            return [$newId, null];
        }
        if ($s['status'] !== 'open') {
            throw new BizError('Chỉ sửa được nguồn cung đang đăng.');
        }
        $sql = 'UPDATE seasonal_supplies SET category_id = ?, province_id = ?, product_name = ?, description = ?, harvest_start = ?, harvest_end = ?,
                       expected_yield = ?, available_quantity = ?, unit = ?, expected_price = ?, quality_grade = ?, farming_standard = ?';
        if ($image !== false) {
            $sql .= ', image = ?';
            $vals[] = $image;
        }
        $vals[] = $id;
        db_exec($pdo, $sql . ' WHERE id = ?', $vals);
        activity_log($pdo, $userId, 'seasonal.update', 'seasonal_supply', $id, 'Sửa nguồn cung mùa vụ ' . $d['product_name']);
        return [$id, $image === false ? null : $s['image']];
    });
}

/** UC-S05: hủy nguồn cung đang đăng */
function supplier_seasonal_cancel(PDO $pdo, int $userId, int $id): void
{
    tx($pdo, function () use ($pdo, $userId, $id): void {
        $s = supplier_lock_seasonal($pdo, supplier_ctx($pdo, $userId), $id);
        if ($s['status'] !== 'open') {
            throw new BizError('Nguồn cung này không còn ở trạng thái đang đăng.');
        }
        db_exec($pdo, "UPDATE seasonal_supplies SET status = 'cancelled' WHERE id = ?", [$id]);
        activity_log($pdo, $userId, 'seasonal.cancel', 'seasonal_supply', $id, 'Hủy nguồn cung mùa vụ ' . $s['product_name']);
    });
}

/**
 * UC-S05: chuyển nguồn cung đang đăng thành nông sản đang bán khi thu hoạch.
 * Tạo nông sản và đổi mùa vụ sang converted (gán converted_product_id) trong CÙNG một transaction.
 * Ảnh của mùa vụ trong uploads/ được chép thành file mới (hai bên không dùng chung file);
 * lỗi thì xóa file vừa chép. Ảnh mẫu trong assets/ dùng chung đường dẫn (không bao giờ bị xóa).
 * $d từ supplier_product_validate(). Trả id nông sản mới.
 */
function supplier_seasonal_convert(PDO $pdo, int $userId, int $id, array $d): int
{
    $copied = null;
    try {
        return tx($pdo, function () use ($pdo, $userId, $id, $d, &$copied): int {
            upload_delete($copied);   // tx() chạy lại: xóa ảnh đã chép ở lần trước
            $copied = null;
            $ctx = supplier_ctx($pdo, $userId);
            $s = supplier_lock_seasonal($pdo, $ctx, $id);
            if ($s['status'] !== 'open') {
                throw new BizError('Chỉ chuyển được nguồn cung đang đăng.');
            }
            if (!supplier_category_ok($pdo, (int)$d['category_id'])) {
                throw new BizError('Chỉ chọn được danh mục cấp 2 đang hiển thị (BR05).');
            }
            // Chép ảnh trước khi ghi: mọi lỗi phía sau (kể cả database) đều đi qua nhánh xóa file vừa chép
            $img = (string)($s['image'] ?? '');
            $path = $img;
            if ($img !== '' && preg_match('#^uploads/[a-z0-9-]+/[a-f0-9]{32}\.(jpg|png|webp)$#', $img, $m) && is_file(APP_ROOT . '/' . $img)) {
                $dir = APP_ROOT . '/uploads/products';
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                $path = 'uploads/products/' . bin2hex(random_bytes(16)) . '.' . $m[1];
                if (!@copy(APP_ROOT . '/' . $img, APP_ROOT . '/' . $path)) {
                    throw new BizError('Chưa chép được ảnh của nguồn cung, vui lòng thử lại.');
                }
                $copied = $path;
            }
            $productId = supplier_product_insert($pdo, $ctx, $d);
            if ($path !== '') {
                db_insert($pdo, 'INSERT INTO product_images (product_id, image_path, is_primary, sort_order) VALUES (?, ?, 1, 1)', [$productId, $path]);
            }
            db_exec($pdo, "UPDATE seasonal_supplies SET status = 'converted', converted_product_id = ? WHERE id = ?", [$productId, $id]);
            activity_log($pdo, $userId, 'seasonal.convert', 'seasonal_supply', $id, 'Chuyển mùa vụ ' . $s['product_name'] . ' thành nông sản #' . $productId);
            return $productId;
        });
    } catch (Throwable $e) {
        upload_delete($copied);
        throw $e;
    }
}

function supplier_seasonal_list(PDO $pdo, int $supplierId): array
{
    return db_all($pdo, 'SELECT ss.*, c.name AS category_name, pr.name AS province_name
                         FROM seasonal_supplies ss JOIN categories c ON c.id = ss.category_id JOIN provinces pr ON pr.id = ss.province_id
                         WHERE ss.supplier_id = ? ORDER BY ss.status = \'open\' DESC, ss.harvest_start DESC, ss.id DESC', [$supplierId]);
}

// ===================================================================== đọc cho các trang

/** Danh sách nông sản của Supplier kèm ảnh chính, số bậc giá, đợt dư thừa chưa kết thúc */
function supplier_own_products(PDO $pdo, int $supplierId, string $status = ''): array
{
    $where = 'p.supplier_id = ?';
    $params = [$supplierId];
    if (in_array($status, ['active', 'paused', 'archived'], true)) {
        $where .= ' AND p.status = ?';
        $params[] = $status;
    } else {
        $where .= " AND p.status <> 'archived'";
    }
    return db_all($pdo, "SELECT p.*, c.name AS category_name,
                                (SELECT i.image_path FROM product_images i WHERE i.product_id = p.id ORDER BY i.is_primary DESC, i.sort_order, i.id LIMIT 1) AS image_path,
                                (SELECT COUNT(*) FROM bulk_prices b WHERE b.product_id = p.id) AS tier_count,
                                (SELECT COUNT(*) FROM surplus_products sp WHERE sp.product_id = p.id AND sp.is_closed = 0
                                    AND sp.end_at > NOW() AND sp.remaining_quantity > 0) AS open_surplus
                         FROM products p JOIN categories c ON c.id = p.category_id
                         WHERE $where ORDER BY p.status = 'active' DESC, p.updated_at DESC, p.id DESC", $params);
}

/** Nông sản của chính Supplier để hiện form sửa; không phải của mình thì null */
function supplier_product_for_edit(PDO $pdo, int $supplierId, int $productId): ?array
{
    return db_row($pdo, 'SELECT * FROM products WHERE id = ? AND supplier_id = ?', [$productId, $supplierId]);
}

/** Ảnh tải lên từ một ô input multiple (name="images[]"), bỏ ô trống */
function uploaded_files(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!is_array($f) || !is_array($f['name'] ?? null)) {
        return [];
    }
    $out = [];
    foreach ($f['name'] as $i => $name) {
        if ((int)($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $out[] = ['name' => $name, 'type' => $f['type'][$i] ?? '', 'tmp_name' => $f['tmp_name'][$i] ?? '',
                  'error' => $f['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $f['size'][$i] ?? 0];
    }
    return $out;
}

// ===================================================================== ô nhập dùng chung cho các trang supplier/

/** Ô nhập có nhãn và thông báo lỗi. $attrs là thuộc tính HTML đã an toàn (do code viết, không từ người dùng). */
function supplier_input(string $name, string $label, string $value, array $errors, string $attrs = '', string $help = '', bool $required = false): string
{
    $id = 'f_' . $name;
    $html = '<label class="form-label" for="' . e($id) . '">' . e($label) . ($required ? '<span class="required-mark" aria-hidden="true">*</span>' : '') . '</label>';
    if (str_contains($attrs, 'data-textarea')) {
        $html .= '<textarea class="form-control' . is_invalid($errors, $name) . '" id="' . e($id) . '" name="' . e($name) . '" ' . $attrs
            . ($required ? ' required' : '') . ($help !== '' ? ' aria-describedby="' . e($id) . '_help"' : '') . '>' . e($value) . '</textarea>';
    } else {
        $html .= '<input class="form-control' . is_invalid($errors, $name) . '" id="' . e($id) . '" name="' . e($name) . '" value="' . e($value) . '" ' . $attrs
            . ($required ? ' required' : '') . ($help !== '' ? ' aria-describedby="' . e($id) . '_help"' : '') . '>';
    }
    $html .= field_error($errors, $name);
    if ($help !== '') {
        $html .= '<div class="form-text" id="' . e($id) . '_help">' . e($help) . '</div>';
    }
    return $html;
}

/**
 * Ô chọn. $options: [giá trị => nhãn] hoặc [nhóm => [giá trị => nhãn]] (optgroup).
 */
function supplier_select(string $name, string $label, array $options, string $current, array $errors, bool $required = true, string $attrs = ''): string
{
    $id = 'f_' . $name;
    $html = '<label class="form-label" for="' . e($id) . '">' . e($label) . ($required ? '<span class="required-mark" aria-hidden="true">*</span>' : '') . '</label>'
        . '<select class="form-select' . is_invalid($errors, $name) . '" id="' . e($id) . '" name="' . e($name) . '"' . ($required ? ' required' : '') . ($attrs !== '' ? ' ' . $attrs : '') . '>'
        . '<option value="">Chọn…</option>';
    foreach ($options as $k => $v) {
        if (is_array($v)) {
            $html .= '<optgroup label="' . e((string)$k) . '">';
            foreach ($v as $kk => $vv) {
                $html .= '<option value="' . e((string)$kk) . '"' . selected($current, $kk) . '>' . e((string)$vv) . '</option>';
            }
            $html .= '</optgroup>';
        } else {
            $html .= '<option value="' . e((string)$k) . '"' . selected($current, $k) . '>' . e((string)$v) . '</option>';
        }
    }
    return $html . '</select>' . field_error($errors, $name);
}

/** Tỉnh/thành theo miền cho supplier_select() */
function supplier_province_options(PDO $pdo): array
{
    $out = [];
    foreach (provinces_grouped($pdo) as $region => $items) {
        foreach ($items as $p) {
            $out[$region][(int)$p['id']] = $p['name'];
        }
    }
    return $out;
}

/** Danh mục cấp 2 được chọn, nhóm theo danh mục cha, cho supplier_select() */
function supplier_category_options(PDO $pdo, ?int $currentId = null): array
{
    $out = [];
    $found = false;
    foreach (supplier_categories($pdo) as $parent) {
        foreach ($parent['children'] as $c) {
            $out[$parent['name']][$c['id']] = $c['name'];
            $found = $found || $c['id'] === $currentId;
        }
    }
    if ($currentId !== null && !$found) {   // danh mục hiện tại đã bị Admin ẩn: vẫn giữ để lưu được các ô khác
        $name = db_one($pdo, 'SELECT name FROM categories WHERE id = ?', [$currentId]);
        if ($name !== false) {
            $out['Danh mục đang dùng'][$currentId] = $name . ' (đã ẩn)';
        }
    }
    return $out;
}
