<?php
/**
 * Kiểm thử Giai đoạn 5 (chức năng Supplier) trên database thật, gọi thẳng các hàm trong includes/supplier.php.
 *
 * Dùng (sau khi import database.sql, init.sql, seed.sql):
 *   php tests/supplier_test.php <dsn> <user> <pass>
 *   XAMPP: C:\xampp\php\php.exe tests\supplier_test.php "mysql:host=127.0.0.1;port=3307;dbname=agri_b2b;charset=utf8mb4" root ""
 *
 * Các hàm nghiệp vụ tự mở transaction nên script không bọc tất cả trong một transaction như catalog_test:
 * script tạo 5 nhà cung cấp thử (email đuôi @kiemthu.vuaso.test) cùng nông sản, ảnh, đợt dư thừa, mùa vụ của họ,
 * và xóa toàn bộ khi chạy xong. Vài dòng order_details của dữ liệu demo được trỏ tạm sang nông sản thử để giả lập
 * "đã có đơn" rồi trả lại ngay. Không chạy trên database của website đã triển khai.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
if ($argc < 4) {
    fwrite(STDERR, "Cách dùng: php tests/supplier_test.php <dsn> <user> <pass>\n");
    exit(2);
}

require __DIR__ . '/../includes/bootstrap.php';

[, $dsn, $dbUser, $dbPass] = $argv;
$parts = [];
foreach (explode(';', substr($dsn, strpos($dsn, ':') + 1)) as $kv) {
    [$k, $v] = array_pad(explode('=', $kv, 2), 2, '');
    $parts[trim($k)] = trim($v);
}
$GLOBALS['APP_CONFIG']['db'] = [
    'host' => $parts['host'] ?? '127.0.0.1',
    'port' => (int)($parts['port'] ?? 3306),
    'name' => $parts['dbname'] ?? 'agri_b2b',
    'user' => $dbUser,
    'pass' => $dbPass,
];
$_SESSION = [];
$pdo = db();

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $name . ($ok || $detail === '' ? '' : "  ($detail)") . PHP_EOL;
}
function section(string $title): void
{
    echo PHP_EOL . $title . PHP_EOL;
}
/** Chạy $fn, mong BizError có chứa $text (nếu cho). Trả thông báo lỗi hoặc '' nếu không có lỗi. */
function biz(callable $fn): string
{
    try {
        $fn();
        return '';
    } catch (BizError $e) {
        return $e->getMessage() ?: '(BizError rỗng)';
    }
}
/** Dấu vân tay của các dòng dữ liệu để so trước/sau một lần tấn công */
function snap(PDO $pdo, string $sql, array $params = []): string
{
    return md5(json_encode(db_all($pdo, $sql, $params)));
}
function at(string $modify): string
{
    return (new DateTime($modify, new DateTimeZone('+07:00')))->format('Y-m-d H:i:s');
}

if ((int)db_one($pdo, 'SELECT COUNT(*) FROM products') === 0) {
    fwrite(STDERR, "Database chưa có dữ liệu demo (seed.sql).\n");
    exit(2);
}

// ------------------------------------------------------------------ dữ liệu thử và dọn dẹp
$tag = 'st' . bin2hex(random_bytes(3));
$users = [];
$files = [];
$restore = [];                 // câu lệnh trả lại dữ liệu demo đã trỏ tạm
$cleanup = static function () use (&$users, &$files, &$restore, $pdo): void {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    foreach ($restore as [$sql, $params]) {
        db_exec($pdo, $sql, $params);
    }
    $restore = [];
    if ($users) {
        $in = implode(',', array_map('intval', $users));
        $sids = implode(',', array_map('intval', array_column(db_all($pdo, "SELECT id FROM suppliers WHERE user_id IN ($in)"), 'id'))) ?: '0';
        foreach (db_all($pdo, "SELECT i.image_path FROM product_images i JOIN products p ON p.id = i.product_id WHERE p.supplier_id IN ($sids)") as $r) {
            $files[] = $r['image_path'];
        }
        foreach (db_all($pdo, "SELECT logo, cover_image FROM suppliers WHERE id IN ($sids)") as $r) {
            $files[] = $r['logo'];
            $files[] = $r['cover_image'];
        }
        foreach (db_all($pdo, "SELECT image FROM seasonal_supplies WHERE supplier_id IN ($sids)") as $r) {
            $files[] = $r['image'];
        }
        $pdo->exec("DELETE FROM favorites WHERE product_id IN (SELECT id FROM products WHERE supplier_id IN ($sids))");
        $pdo->exec("DELETE FROM seasonal_supplies WHERE supplier_id IN ($sids)");
        $pdo->exec("DELETE FROM products WHERE supplier_id IN ($sids)");
        $pdo->exec("DELETE FROM notifications WHERE user_id IN ($in) OR (type IN ('supplier_resubmit', 'supplier_bank_change') AND content LIKE '%Kiểm Thử%')");
        $pdo->exec("DELETE FROM activity_logs WHERE user_id IN ($in)");
        $pdo->exec("DELETE FROM suppliers WHERE id IN ($sids)");
        $pdo->exec("DELETE FROM users WHERE id IN ($in)");
        $users = [];
    }
    foreach (array_unique(array_filter($files)) as $f) {
        upload_delete((string)$f);
    }
    $files = [];
};
register_shutdown_function($cleanup);

$roleSupplier = (int)db_one($pdo, "SELECT id FROM roles WHERE code = 'supplier'");
$province = (int)db_one($pdo, 'SELECT id FROM provinces ORDER BY id LIMIT 1');
$cat = (int)db_one($pdo, 'SELECT c.id FROM categories c JOIN categories cp ON cp.id = c.parent_id WHERE c.is_active = 1 AND cp.is_active = 1 ORDER BY c.id LIMIT 1');
$catParent = (int)db_one($pdo, 'SELECT parent_id FROM categories WHERE id = ?', [$cat]);
$newSupplier = static function (string $name, string $status, string $password = 'KiemThu#2026') use ($pdo, $roleSupplier, $province, $tag, &$users): int {
    $uid = db_insert($pdo, 'INSERT INTO users (role_id, email, password_hash, full_name, phone) VALUES (?, ?, ?, ?, ?)',
        [$roleSupplier, "$name.$tag@kiemthu.vuaso.test", password_hash($password, PASSWORD_DEFAULT), 'Kiểm Thử ' . ucfirst($name), '0912345678']);
    $users[] = $uid;
    db_insert($pdo, "INSERT INTO suppliers (user_id, business_name, slug, province_id, address_line, contact_name, contact_phone, approval_status, rejection_reason)
                     VALUES (?, ?, ?, ?, 'Thôn Thử', 'Kiểm Thử', '0912345678', ?, ?)",
        [$uid, "Trang trại Kiểm Thử $name $tag", "kiem-thu-$name-$tag", $province, $status, $status === 'rejected' ? 'Thiếu mã số thuế' : null]);
    return $uid;
};
$A = $newSupplier('a', 'approved');
$B = $newSupplier('b', 'approved');
$P = $newSupplier('p', 'pending');
$R = $newSupplier('r', 'rejected');
$D = $newSupplier('d', 'approved', (string)config('security.demo_password', 'Vuaso@123'));
$sidOf = static fn(int $uid): int => (int)db_one($pdo, 'SELECT id FROM suppliers WHERE user_id = ?', [$uid]);

$pd = static function (array $over = []) use ($cat, $province): array {
    return array_merge(['name' => 'Cà chua Kiểm Thử', 'category_id' => $cat, 'province_id' => $province, 'description' => null, 'unit' => 'kg',
        'base_price' => 20000.0, 'stock_quantity' => 100.0, 'min_order_qty' => 10.0, 'harvest_date' => null, 'quality_grade' => 'standard',
        'quality_note' => null, 'farming_standard' => 'conventional'], $over);
};
$surplus = static fn(array $over = []): array => array_merge(['quantity' => 30.0, 'discount_price' => 15000.0, 'start_at' => null,
    'end_at' => at('+3 days'), 'reason' => 'bumper_crop', 'note' => null], $over);
$season = static fn(array $over = []): array => array_merge(['product_name' => 'Xoài Kiểm Thử', 'category_id' => $cat, 'province_id' => $province,
    'description' => null, 'unit' => 'kg', 'harvest_start' => date('Y-m-d', strtotime('+10 days')), 'harvest_end' => date('Y-m-d', strtotime('+40 days')),
    'expected_yield' => 5000.0, 'available_quantity' => 3000.0, 'expected_price' => 18000.0, 'quality_grade' => 'standard',
    'farming_standard' => 'vietgap'], $over);
$imgTmp = static function (string $type = 'jpg'): array {
    $path = tempnam(sys_get_temp_dir(), 'vsimg');
    $im = imagecreatetruecolor(320, 240);
    imagefill($im, 0, 0, imagecolorallocate($im, 40, 160, 80));
    $type === 'png' ? imagepng($im, $path) : imagejpeg($im, $path);
    imagedestroy($im);
    return ['name' => "anh.$type", 'type' => "image/$type", 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)];
};
$upload = static function () use ($imgTmp, &$files): string {
    $f = $imgTmp();
    $p = upload_image($f, 'products', ['check_uploaded' => false, 'max_dim' => PRODUCT_IMAGE_DIM]);
    @unlink($f['tmp_name']);
    $files[] = $p;
    return $p;
};

try {
    // ==============================================================
    section('1. Đọc số, giá, thời gian');
    check('Giá "12.000" bị từ chối kèm lời nhắc nhập 12000', str_contains((string)supplier_money_parse('12.000')[1], 'nhập 12000'));
    check('Giá 25000 đọc đúng, giá 0 và chữ bị từ chối',
        supplier_money_parse('25000')[0] === 25000.0 && supplier_money_parse('0')[1] !== null && supplier_money_parse('2a')[1] !== null);
    check('Tồn kho nhận 0, MOQ không nhận 0', supplier_qty_parse('0', 'kg', true)[0] === 0.0 && supplier_qty_parse('0', 'kg')[1] !== null);
    check('Đơn vị thùng không nhận 1,5 (BR08); kg nhận 1,5', supplier_qty_parse('1,5', 'thung')[1] !== null && supplier_qty_parse('1,5', 'kg')[0] === 1.5);
    check('Ô datetime-local hiểu theo giờ Việt Nam', supplier_datetime_parse('2026-12-20T08:30') === '2026-12-20 08:30:00'
        && supplier_datetime_parse('2026-02-30T08:00') === null && supplier_datetime_parse('abc') === null);
    check('Giờ PHP và NOW() của database lệch nhau dưới 5 giây (cùng +07:00)',
        abs(strtotime(supplier_now()) - strtotime((string)db_one($pdo, 'SELECT NOW()'))) < 5);
    $savedServer = $_SERVER;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['CONTENT_LENGTH'] = (string)(post_max_bytes() + 1);
    check('POST vượt post_max_size bị nhận ra (báo dung lượng thay vì lỗi CSRF)', post_max_bytes() > 0 && request_too_large());
    $_SERVER = $savedServer;

    // ==============================================================
    section('2. Hồ sơ trang trại (UC-S01)');
    $form = ['supplier_type' => 'producer', 'business_name' => 'Trang trại Kiểm Thử Mới', 'tax_code' => '0312345678', 'province_id' => (string)$province,
             'address_line' => 'Thôn Mới, xã Thử', 'farm_area' => '12,5', 'description' => 'Giới thiệu', 'contact_name' => 'Kiểm Thử',
             'contact_phone' => '0912345678', 'contact_email' => '', 'bank_name' => 'Ngân hàng Thử', 'bank_account_number' => '0123456789',
             'bank_account_holder' => 'Kiem Thu'];
    $v = supplier_profile_validate($form);
    check('Form hồ sơ hợp lệ qua kiểm tra', !$v->fails(), json_encode($v->errors(), JSON_UNESCAPED_UNICODE));
    $bad = supplier_profile_validate(['tax_code' => '123', 'farm_area' => '-1', 'bank_name' => 'VCB'] + $form);
    check('Mã số thuế sai, diện tích âm, ngân hàng thiếu số tài khoản bị báo lỗi',
        isset($bad->errors()['tax_code']) && isset($bad->errors()['farm_area']));
    $bank = supplier_profile_validate(['bank_account_number' => '', 'bank_account_holder' => ''] + $form);
    check('Điền ngân hàng mà thiếu số tài khoản, chủ tài khoản thì báo lỗi', isset($bank->errors()['bank_account_number']));
    $d = $v->data();

    supplier_profile_save($pdo, $P, ['business_name' => 'Kiểm Thử P đã sửa'] + $d);
    check('Supplier chờ duyệt sửa được hồ sơ, lưu xong vẫn chờ duyệt (BR02)',
        db_one($pdo, 'SELECT approval_status FROM suppliers WHERE user_id = ?', [$P]) === 'pending');
    supplier_profile_save($pdo, $R, $d);
    check('Bị từ chối mà chỉ lưu thì vẫn là bị từ chối', db_one($pdo, 'SELECT approval_status FROM suppliers WHERE user_id = ?', [$R]) === 'rejected');
    $notifBefore = (int)db_one($pdo, "SELECT COUNT(*) FROM notifications WHERE type = 'supplier_resubmit'");
    supplier_profile_save($pdo, $R, ['business_name' => 'Kiểm Thử R gửi lại'] + $d, false, false, true);
    $r = db_row($pdo, 'SELECT approval_status, rejection_reason, reviewed_by FROM suppliers WHERE user_id = ?', [$R]);
    check('Gửi duyệt lại: về chờ duyệt, xóa lý do từ chối', $r['approval_status'] === 'pending' && $r['rejection_reason'] === null);
    check('Gửi duyệt lại: Admin nhận thông báo và có nhật ký supplier.resubmit',
        (int)db_one($pdo, "SELECT COUNT(*) FROM notifications WHERE type = 'supplier_resubmit'") > $notifBefore
        && db_one($pdo, "SELECT 1 FROM activity_logs WHERE user_id = ? AND action = 'supplier.resubmit'", [$R]) !== false);
    $slugA = db_one($pdo, 'SELECT slug FROM suppliers WHERE user_id = ?', [$A]);
    supplier_profile_save($pdo, $A, ['business_name' => 'Kiểm Thử A đổi tên', 'tax_code' => '0399999999'] + $d);
    $log = (string)db_one($pdo, "SELECT description FROM activity_logs WHERE user_id = ? AND action = 'supplier.update_profile' ORDER BY id DESC LIMIT 1", [$A]);
    check('Supplier đã duyệt sửa hồ sơ: nhật ký ghi tên cũ → mới và mã số thuế cũ → mới',
        str_contains($log, 'Trang trại Kiểm Thử a') && str_contains($log, 'Kiểm Thử A đổi tên') && str_contains($log, '0399999999'), $log);
    check('Đổi tên không đổi slug (link hồ sơ công khai giữ nguyên)', db_one($pdo, 'SELECT slug FROM suppliers WHERE user_id = ?', [$A]) === $slugA);
    $bankNotif = static fn() => (int)db_one($pdo, "SELECT COUNT(*) FROM notifications WHERE type = 'supplier_bank_change' AND content LIKE ?", ['%Kiểm Thử A đổi tên%']);
    $nb = $bankNotif();
    supplier_profile_save($pdo, $A, ['business_name' => 'Kiểm Thử A đổi tên', 'tax_code' => '0399999999'] + $d);
    check('[Góp ý 4] Lưu hồ sơ mà không đổi ngân hàng thì không báo Admin', $bankNotif() === $nb);
    supplier_profile_save($pdo, $A, ['business_name' => 'Kiểm Thử A đổi tên', 'tax_code' => '0399999999', 'bank_account_number' => '9876543210'] + $d);
    $blog = (string)db_one($pdo, "SELECT description FROM activity_logs WHERE user_id = ? AND action = 'supplier.update_bank' ORDER BY id DESC LIMIT 1", [$A]);
    $bnote = (string)db_one($pdo, "SELECT content FROM notifications WHERE type = 'supplier_bank_change' AND content LIKE ? ORDER BY id DESC LIMIT 1", ['%Kiểm Thử A đổi tên%']);
    check('[Góp ý 4] Supplier đã duyệt đổi số tài khoản: có nhật ký …6789 → …3210 và Admin được báo',
        str_contains($blog, '…6789') && str_contains($blog, '…3210') && $bankNotif() > $nb && str_contains($bnote, '…3210'), $blog);
    check('[Góp ý 4] Nhật ký và thông báo không chứa số tài khoản đầy đủ',
        !str_contains($blog . $bnote, '9876543210') && !str_contains($blog . $bnote, '0123456789'));
    check('[Góp ý 4] Đổi ngân hàng không đưa hồ sơ về chờ duyệt', db_one($pdo, 'SELECT approval_status FROM suppliers WHERE user_id = ?', [$A]) === 'approved');
    $logo = $upload();
    supplier_profile_save($pdo, $A, $d, $logo);
    check('Lưu logo mới vào hồ sơ', db_one($pdo, 'SELECT logo FROM suppliers WHERE user_id = ?', [$A]) === $logo);

    $GLOBALS['APP_CONFIG']['app']['env'] = 'production';
    $before = snap($pdo, 'SELECT * FROM suppliers WHERE user_id = ?', [$D]);
    $err = '';
    try {
        supplier_profile_save($pdo, $D, ['business_name' => 'Kẻ Phá Demo'] + $d);
    } catch (BizError $e) {
        $err = $e->getCode() === 3 ? 'locked' : $e->getMessage();
    }
    check('Production: tài khoản demo không sửa được hồ sơ trang trại (mã lỗi 3), dữ liệu giữ nguyên',
        $err === 'locked' && snap($pdo, 'SELECT * FROM suppliers WHERE user_id = ?', [$D]) === $before, $err);
    $GLOBALS['APP_CONFIG']['app']['env'] = 'development';
    check('Development: tài khoản demo sửa được (để thử trên XAMPP)', biz(fn() => supplier_profile_save($pdo, $D, $d)) === '');

    // ==============================================================
    section('3. Nông sản (UC-S02)');
    $pa = supplier_product_save($pdo, $A, null, $pd());
    $p = db_row($pdo, 'SELECT * FROM products WHERE id = ?', [$pa]);
    check('Thêm nông sản: đang bán, slug "tên-id", đúng chủ', $p['status'] === 'active' && $p['slug'] === "ca-chua-kiem-thu-$pa" && (int)$p['supplier_id'] === $sidOf($A));
    check('Nông sản mới hiện công khai trên Marketplace', (bool)(catalog_product($pdo, $pa)['public'] ?? false));
    check('Danh mục cấp 1 bị từ chối (chỉ chọn cấp 2)', biz(fn() => supplier_product_save($pdo, $A, null, $pd(['category_id' => $catParent]))) !== '');
    $hiddenParent = db_insert($pdo, "INSERT INTO categories (name, slug, is_active) VALUES ('Cha ẩn $tag', 'cha-an-$tag', 0)");
    $childOfHidden = db_insert($pdo, "INSERT INTO categories (parent_id, name, slug, is_active) VALUES (?, 'Con $tag', 'con-$tag', 1)", [$hiddenParent]);
    $hiddenChild = db_insert($pdo, "INSERT INTO categories (parent_id, name, slug, is_active) VALUES (?, 'Con ẩn $tag', 'con-an-$tag', 0)", [$catParent]);
    check('Danh mục cấp 2 đang ẩn, hoặc có danh mục cha đang ẩn, bị từ chối ở server (BR05)',
        biz(fn() => supplier_product_save($pdo, $A, null, $pd(['category_id' => $hiddenChild]))) !== ''
        && biz(fn() => supplier_product_save($pdo, $A, null, $pd(['category_id' => $childOfHidden]))) !== ''
        && !supplier_category_ok($pdo, $childOfHidden));
    $pdo->exec("DELETE FROM categories WHERE id IN ($childOfHidden, $hiddenChild)");
    $pdo->exec("DELETE FROM categories WHERE id = $hiddenParent");
    $myCat = db_insert($pdo, "INSERT INTO categories (parent_id, name, slug, is_active) VALUES (?, 'Danh mục thử $tag', 'dm-thu-$tag', 1)", [$catParent]);
    $otherHidden = db_insert($pdo, "INSERT INTO categories (parent_id, name, slug, is_active) VALUES (?, 'Danh mục ẩn khác $tag', 'dm-an-khac-$tag', 0)", [$catParent]);
    $pcat = supplier_product_save($pdo, $A, null, $pd(['name' => 'Nấm Kiểm Thử', 'category_id' => $myCat]));
    db_exec($pdo, 'UPDATE categories SET is_active = 0 WHERE id = ?', [$myCat]);      // Admin ẩn danh mục đang dùng
    $msg = biz(fn() => supplier_product_save($pdo, $A, $pcat, $pd(['name' => 'Nấm Kiểm Thử', 'category_id' => $myCat, 'stock_quantity' => 1234.0])));
    check('[Góp ý 3] Danh mục đang dùng bị ẩn: vẫn đổi được tồn kho', $msg === '' && (float)db_one($pdo, 'SELECT stock_quantity FROM products WHERE id = ?', [$pcat]) === 1234.0, $msg);
    check('[Góp ý 3] Form giữ danh mục đang dùng: kiểm tra đầu vào chấp nhận, ô chọn ghi "(đã ẩn)"',
        !isset(supplier_product_validate($pdo, ['category_id' => (string)$myCat], $myCat)[1]['category_id'])
        && str_contains(json_encode(supplier_category_options($pdo, $myCat), JSON_UNESCAPED_UNICODE), '(đã ẩn)'));
    check('[Góp ý 3] Đổi sang một danh mục đang ẩn khác vẫn bị chặn',
        biz(fn() => supplier_product_save($pdo, $A, $pcat, $pd(['name' => 'Nấm Kiểm Thử', 'category_id' => $otherHidden, 'stock_quantity' => 1234.0]))) !== ''
        && isset(supplier_product_validate($pdo, ['category_id' => (string)$otherHidden], $myCat)[1]['category_id']));
    check('[Góp ý 3] Thêm nông sản mới vào danh mục đang ẩn vẫn bị chặn', biz(fn() => supplier_product_save($pdo, $A, null, $pd(['category_id' => $myCat]))) !== '');
    db_exec($pdo, 'DELETE FROM products WHERE id = ?', [$pcat]);
    $pdo->exec("DELETE FROM categories WHERE id IN ($myCat, $otherHidden)");
    [$vd, $verr] = supplier_product_validate($pdo, ['name' => 'X', 'unit' => 'thung', 'stock_quantity' => '1,5', 'min_order_qty' => '0', 'base_price' => '12.000']);
    check('Form nông sản: tồn kho thùng 1,5 / MOQ 0 / giá "12.000" đều báo lỗi',
        isset($verr['stock_quantity'], $verr['min_order_qty'], $verr['base_price'], $verr['name']));

    supplier_set_stock($pdo, $A, $pa, 60);
    check('Đổi tồn kho', (float)db_one($pdo, 'SELECT stock_quantity FROM products WHERE id = ?', [$pa]) === 60.0);
    db_exec($pdo, 'UPDATE products SET reserved_quantity = 20 WHERE id = ?', [$pa]);     // giả lập đơn chờ xác nhận
    $sa = supplier_surplus_create($pdo, $A, $pa, $surplus(['quantity' => 25.0]));
    $msg = biz(fn() => supplier_set_stock($pdo, $A, $pa, 44));
    check('BR35: không giảm tồn kho xuống 44 < giữ chỗ 20 + số dư 25', str_contains($msg, 'BR35'), $msg);
    check('BR35: giảm đúng bằng 45 thì được', biz(fn() => supplier_set_stock($pdo, $A, $pa, 45)) === '');
    check('BR35 qua form sửa nông sản cũng bị chặn', str_contains(biz(fn() => supplier_product_save($pdo, $A, $pa, $pd(['stock_quantity' => 30.0]))), 'BR35'));
    check('Đổi đơn vị khi có giữ chỗ và đợt dư thừa bị chặn', str_contains(biz(fn() => supplier_product_save($pdo, $A, $pa, $pd(['unit' => 'tan', 'stock_quantity' => 45.0]))), 'đơn vị'));
    check('BR09: giá niêm yết mới không cao hơn giá ưu đãi 15.000 đ bị chặn',
        str_contains(biz(fn() => supplier_product_save($pdo, $A, $pa, $pd(['base_price' => 15000.0, 'stock_quantity' => 45.0]))), 'BR09'));
    db_exec($pdo, 'UPDATE products SET reserved_quantity = 0 WHERE id = ?', [$pa]);

    $pb2 = supplier_product_save($pdo, $A, null, $pd(['name' => 'Bắp cải Kiểm Thử']));
    check('Đổi đơn vị khi chưa có đơn, giữ chỗ, đợt dư thừa thì được',
        biz(fn() => supplier_product_save($pdo, $A, $pb2, $pd(['name' => 'Bắp cải Kiểm Thử', 'unit' => 'thung', 'stock_quantity' => 50.0, 'min_order_qty' => 2.0]))) === '');
    supplier_tiers_save($pdo, $A, $pb2, [['min' => 10.0, 'price' => 18000.0]]);
    check('Đổi sang đơn vị đếm mà ngưỡng bậc giá có số lẻ thì bị chặn',
        db_exec($pdo, 'UPDATE bulk_prices SET min_quantity = 10.5 WHERE product_id = ?', [$pb2]) === 1
        && supplier_tiers_check(supplier_tiers($pdo, $pb2), 20000, 2, 'thung') !== null
        && biz(fn() => supplier_product_save($pdo, $A, $pb2, $pd(['name' => 'Bắp cải Kiểm Thử', 'unit' => 'thung', 'stock_quantity' => 50.0, 'min_order_qty' => 2.0]))) !== '');
    db_exec($pdo, 'DELETE FROM bulk_prices WHERE product_id = ?', [$pb2]);

    // [Góp ý GĐ7, lỗi 1] Form mở lúc tồn kho 50, đơn trừ kho còn 30 rồi mới lưu: không được ghi đè thành số cũ trừ đi
    $cab = static fn(array $o): array => $pd(['name' => 'Bắp cải Kiểm Thử', 'unit' => 'thung', 'min_order_qty' => 2.0] + $o);
    db_exec($pdo, 'UPDATE products SET stock_quantity = 30 WHERE id = ?', [$pb2]);   // như quote_accept trừ 20 thùng
    $msg = biz(fn() => supplier_product_save($pdo, $A, $pb2, $cab(['stock_quantity' => 45.0, 'stock_seen' => 50.0])));
    check('Tồn kho đổi từ lúc mở form (50 → 30) thì lưu bị chặn, nêu số mới, tồn kho giữ 30',
        str_contains($msg, 'Tồn kho vừa thay đổi từ 50 thùng thành 30 thùng') && (float)db_one($pdo, 'SELECT stock_quantity FROM products WHERE id = ?', [$pb2]) === 30.0, $msg);
    check('Nhập lại theo số mới (đã thấy 30) thì lưu được',
        biz(fn() => supplier_product_save($pdo, $A, $pb2, $cab(['stock_quantity' => 45.0, 'stock_seen' => 30.0]))) === ''
        && (float)db_one($pdo, 'SELECT stock_quantity FROM products WHERE id = ?', [$pb2]) === 45.0);
    check('Tồn kho không đổi từ lúc mở form thì sửa ô khác vẫn lưu được',
        biz(fn() => supplier_product_save($pdo, $A, $pb2, $cab(['stock_quantity' => 45.0, 'stock_seen' => 45.0, 'description' => 'Mô tả mới']))) === '');
    $msg = biz(fn() => supplier_product_save($pdo, $A, $pb2, $cab(['stock_quantity' => 40.0, 'stock_seen' => 40.0, 'stock_seen_missing' => true])));
    check('[GĐ8, việc còn lại GĐ7] Request không có stock_seen: báo "Tồn kho hiện là 45 thùng, hãy mở lại form rồi lưu."',
        $msg === 'Tồn kho hiện là 45 thùng, hãy mở lại form rồi lưu.', $msg);

    supplier_product_set_status($pdo, $A, $pb2, 'paused');
    check('Tạm ngừng bán: ẩn khỏi Marketplace', db_one($pdo, 'SELECT status FROM products WHERE id = ?', [$pb2]) === 'paused' && !catalog_product($pdo, $pb2)['public']);
    supplier_product_set_status($pdo, $A, $pb2, 'active');
    check('Bật bán lại', db_one($pdo, 'SELECT status FROM products WHERE id = ?', [$pb2]) === 'active');
    check('Trạng thái lạ bị từ chối', biz(fn() => supplier_product_set_status($pdo, $A, $pb2, 'archived')) !== '');

    // ==============================================================
    section('4. Ảnh nông sản');
    $i1 = $upload();
    $i2 = $upload();
    supplier_product_add_images($pdo, $A, $pb2, [$i1, $i2]);
    $imgs = db_all($pdo, 'SELECT * FROM product_images WHERE product_id = ? ORDER BY id', [$pb2]);
    check('Thêm 2 ảnh, ảnh đầu là ảnh chính', count($imgs) === 2 && (int)$imgs[0]['is_primary'] === 1 && (int)$imgs[1]['is_primary'] === 0);
    [$w, $h] = getimagesize(APP_ROOT . '/' . $i1);
    check('Ảnh được vẽ lại và lưu trong uploads/products/', str_starts_with($i1, 'uploads/products/') && $w === 320 && $h === 240);
    $big = $imgTmp();
    $im = imagecreatetruecolor(2400, 1800);
    imagejpeg($im, $big['tmp_name']);
    $bigPath = upload_image(['size' => filesize($big['tmp_name'])] + $big, 'products', ['check_uploaded' => false, 'max_dim' => PRODUCT_IMAGE_DIM]);
    $files[] = $bigPath;
    @unlink($big['tmp_name']);
    check('Ảnh 2400 px được thu về cạnh dài 1600 px', getimagesize(APP_ROOT . '/' . $bigPath)[0] === 1600);
    $many = [];
    for ($k = 0; $k < 7; $k++) {
        $many[] = $upload();
    }
    $msg = biz(fn() => supplier_product_add_images($pdo, $A, $pb2, $many));
    $left = array_filter($many, static fn($f) => is_file(APP_ROOT . '/' . $f));
    check('Quá 8 ảnh bị từ chối và các file vừa tải bị xóa', str_contains($msg, 'tối đa 8') && $left === [], $msg);
    supplier_product_primary_image($pdo, $A, (int)$imgs[1]['id']);
    check('Đổi ảnh chính', (int)db_one($pdo, 'SELECT is_primary FROM product_images WHERE id = ?', [(int)$imgs[1]['id']]) === 1
        && (int)db_one($pdo, 'SELECT SUM(is_primary) FROM product_images WHERE product_id = ?', [$pb2]) === 1);
    supplier_product_delete_image($pdo, $A, (int)$imgs[1]['id']);
    check('Xóa ảnh chính: ảnh còn lại thành ảnh chính, file bị xóa',
        (int)db_one($pdo, 'SELECT is_primary FROM product_images WHERE id = ?', [(int)$imgs[0]['id']]) === 1 && !is_file(APP_ROOT . '/' . $i2));
    $good = $imgTmp();
    $beforeFiles = glob(APP_ROOT . '/uploads/products/*') ?: [];
    set_error_handler(static function (int $no, string $str): bool { throw new ErrorException($str, 0, $no); });
    $thrown = '';
    try {
        supplier_upload_images([$good, ['name' => 'hong.jpg', 'tmp_name' => [], 'error' => UPLOAD_ERR_OK]], ['check_uploaded' => false]);
    } catch (Throwable $e) {
        $thrown = get_class($e);
    } finally {
        restore_error_handler();
    }
    @unlink($good['tmp_name']);
    check('[Góp ý 7] Lỗi không phải BizError ở ảnh thứ hai: ném lại lỗi và xóa file ảnh thứ nhất đã ghi',
        $thrown !== '' && $thrown !== BizError::class && (glob(APP_ROOT . '/uploads/products/*') ?: []) == $beforeFiles, $thrown);
    $fake = tempnam(sys_get_temp_dir(), 'vsphp');
    file_put_contents($fake, "<?php system('id'); ?>");
    check('File PHP đổi đuôi .jpg bị từ chối', str_contains(biz(fn() => upload_image(['name' => 'x.jpg', 'tmp_name' => $fake, 'error' => 0, 'size' => filesize($fake)], 'products', ['check_uploaded' => false])), 'Chỉ nhận ảnh'));
    @unlink($fake);

    // ==============================================================
    section('5. Bậc giá (UC-S03, BR06)');
    $ok = [['min' => 50.0, 'price' => 18000.0], ['min' => 100.0, 'price' => 16000.0]];
    supplier_tiers_save($pdo, $A, $pb2, $ok);
    check('Lưu 2 bậc giá hợp lệ', count(supplier_tiers($pdo, $pb2)) === 2);
    $quote = pricing_quote(db_row($pdo, 'SELECT * FROM products WHERE id = ?', [$pb2]), supplier_tiers($pdo, $pb2), null, 120);
    check('Bậc giá mới được pricing_quote() dùng ngay (120 thùng giá 16.000 đ)', abs($quote['lines'][0]['price'] - 16000) < 0.01);
    $cases = [
        'ngưỡng trùng'               => [['min' => 50.0, 'price' => 18000.0], ['min' => 50.0, 'price' => 17000.0]],
        'ngưỡng ≤ MOQ'               => [['min' => 2.0, 'price' => 18000.0]],
        'ngưỡng cao mà giá không giảm' => [['min' => 50.0, 'price' => 16000.0], ['min' => 100.0, 'price' => 16000.0]],
        'giá ≥ giá niêm yết'         => [['min' => 50.0, 'price' => 20000.0]],
        'ngưỡng lẻ với đơn vị thùng' => [['min' => 50.5, 'price' => 18000.0]],
        'quá 10 bậc'                 => array_map(static fn($k) => ['min' => 10.0 + $k, 'price' => 19000.0 - $k], range(1, 11)),
    ];
    foreach ($cases as $name => $tiers) {
        $msg = biz(fn() => supplier_tiers_save($pdo, $A, $pb2, $tiers));
        check("BR06 chặn $name, bậc cũ giữ nguyên", $msg !== '' && count(supplier_tiers($pdo, $pb2)) === 2, $msg);
    }
    check('Form bậc giá: "1.000" bị từ chối kèm lời nhắc', str_contains((string)supplier_tiers_from_input(['1.000'], ['15000'], 'kg')[1], 'nhập 1000'));
    check('Form bậc giá: dòng trống bị bỏ qua', supplier_tiers_from_input(['', '60'], ['', '17000'], 'kg') === [[['min' => 60.0, 'price' => 17000.0]], null]);
    check('Đổi MOQ lên 60 làm bậc 50 sai BR06 thì sửa nông sản bị chặn',
        biz(fn() => supplier_product_save($pdo, $A, $pb2, $pd(['name' => 'Bắp cải Kiểm Thử', 'unit' => 'thung', 'stock_quantity' => 50.0, 'min_order_qty' => 60.0]))) !== '');
    supplier_tiers_save($pdo, $A, $pb2, []);
    check('Lưu danh sách rỗng xóa mọi bậc giá', supplier_tiers($pdo, $pb2) === []);

    // ==============================================================
    section('6. Đợt dư thừa (UC-S04, BR09, BR11)');
    check('Đợt vừa tạo bắt đầu ngay và đang hiệu lực', supplier_surplus_state(db_row($pdo, 'SELECT * FROM surplus_products WHERE id = ?', [$sa])) === 'active');
    check('Đợt hiện ở chợ dư thừa với giá ưu đãi', pricing_active_surplus($pdo, $pa) !== null);
    check('BR09: đợt thứ hai trên cùng nông sản bị chặn', str_contains(biz(fn() => supplier_surplus_create($pdo, $A, $pa, $surplus(['quantity' => 5.0]))), 'BR09'));
    $pc = supplier_product_save($pdo, $A, null, $pd(['name' => 'Dưa leo Kiểm Thử']));
    foreach (['giá ưu đãi ≥ giá niêm yết' => ['discount_price' => 20000.0], 'số lượng > có thể đặt' => ['quantity' => 101.0],
              'kết thúc không sau bắt đầu' => ['start_at' => at('+2 days'), 'end_at' => at('+1 day')], 'kết thúc ở quá khứ' => ['end_at' => at('-1 hour')]] as $name => $over) {
        $msg = biz(fn() => supplier_surplus_create($pdo, $A, $pc, $surplus($over)));
        check("Tạo đợt: $name bị báo lỗi, không lưu", $msg !== '' && supplier_surplus_pool_row($pdo, $pc) === null, $msg);
    }
    supplier_product_set_status($pdo, $A, $pc, 'paused');
    check('Nông sản tạm ngừng không tạo được đợt', biz(fn() => supplier_surplus_create($pdo, $A, $pc, $surplus())) !== '');
    supplier_product_set_status($pdo, $A, $pc, 'active');
    $sc = supplier_surplus_create($pdo, $A, $pc, $surplus(['start_at' => at('+1 day'), 'end_at' => at('+5 days')]));
    check('Đợt bắt đầu ngày mai là "Sắp diễn ra"', supplier_surplus_state(db_row($pdo, 'SELECT * FROM surplus_products WHERE id = ?', [$sc])) === 'upcoming');
    supplier_surplus_update($pdo, $A, $sc, $surplus(['quantity' => 40.0, 'discount_price' => 14000.0, 'start_at' => at('+2 days'), 'end_at' => at('+6 days')]));
    $row = db_row($pdo, 'SELECT * FROM surplus_products WHERE id = ?', [$sc]);
    check('Sửa đợt chưa có đơn: số lượng, giá, thời gian đổi', (float)$row['surplus_quantity'] === 40.0 && (float)$row['remaining_quantity'] === 40.0 && (float)$row['discount_price'] === 14000.0);
    check('Sửa đợt: số lượng vượt có thể đặt bị chặn', biz(fn() => supplier_surplus_update($pdo, $A, $sc, $surplus(['quantity' => 500.0]))) !== '');
    check('Sửa đợt: kết thúc ở quá khứ bị chặn', biz(fn() => supplier_surplus_update($pdo, $A, $sc, $surplus(['end_at' => at('-1 minute')]))) !== '');

    // Đợt có đơn: trỏ tạm một dòng order_details dư thừa của dữ liệu demo sang đợt thử
    $od = db_row($pdo, "SELECT id, surplus_id FROM order_details WHERE price_type = 'surplus' ORDER BY id LIMIT 1");
    if ($od !== null) {
        $restore[] = ['UPDATE order_details SET surplus_id = ? WHERE id = ?', [(int)$od['surplus_id'], (int)$od['id']]];
        db_exec($pdo, 'UPDATE order_details SET surplus_id = ? WHERE id = ?', [$sc, (int)$od['id']]);
        check('Đợt đã có đơn không sửa được', str_contains(biz(fn() => supplier_surplus_update($pdo, $A, $sc, $surplus())), 'đơn hàng'));
        db_exec($pdo, 'UPDATE order_details SET surplus_id = ? WHERE id = ?', [(int)$od['surplus_id'], (int)$od['id']]);
        array_pop($restore);
    }

    db_exec($pdo, "UPDATE surplus_products SET is_hidden = 1, hidden_reason = 'Kiểm thử ẩn' WHERE id = ?", [$sc]);
    check('Đợt bị Admin ẩn vẫn tính là chưa kết thúc (chặn đợt mới)', biz(fn() => supplier_surplus_create($pdo, $A, $pc, $surplus())) !== '');
    check('Đợt bị ẩn vẫn hiện trong danh sách của Supplier kèm lý do',
        (string)(array_column(supplier_surplus_list($pdo, $sidOf($A)), 'hidden_reason', 'id')[$sc] ?? '') === 'Kiểm thử ẩn');
    supplier_surplus_close($pdo, $A, $sc);
    check('Kết thúc sớm đợt bị ẩn', (int)db_one($pdo, 'SELECT is_closed FROM surplus_products WHERE id = ?', [$sc]) === 1);
    check('Kết thúc lần hai báo đã kết thúc', biz(fn() => supplier_surplus_close($pdo, $A, $sc)) !== '');
    $sc2 = supplier_surplus_create($pdo, $A, $pc, $surplus());
    check('Sau khi kết thúc sớm thì tạo được đợt mới', $sc2 > 0);
    db_exec($pdo, 'UPDATE surplus_products SET remaining_quantity = 0 WHERE id = ?', [$sc2]);     // giả lập bán hết số dư
    check('Đợt có số dư về 0 là đã kết thúc (BR11)', supplier_surplus_pool_row($pdo, $pc) === null
        && supplier_surplus_state(db_row($pdo, 'SELECT * FROM surplus_products WHERE id = ?', [$sc2])) === 'ended');
    $sc3 = supplier_surplus_create($pdo, $A, $pc, $surplus());
    check('Tạo đợt mới khi đợt cũ hết số dư: đợt cũ được đánh dấu kết thúc (lệch nghiep_vu.php, theo BR11)',
        $sc3 > 0 && (int)db_one($pdo, 'SELECT is_closed FROM surplus_products WHERE id = ?', [$sc2]) === 1);
    check('Sau đó chỉ còn đúng một đợt chưa kết thúc (BR09)', (int)db_one($pdo,
        'SELECT COUNT(*) FROM surplus_products WHERE product_id = ? AND is_closed = 0 AND end_at > NOW() AND remaining_quantity > 0', [$pc]) === 1);

    // ==============================================================
    section('7. Xóa nông sản (BR05)');
    $pd1 = supplier_product_save($pdo, $A, null, $pd(['name' => 'Cải Kiểm Thử']));
    $f1 = $upload();
    supplier_product_add_images($pdo, $A, $pd1, [$f1]);
    $buyer = (int)db_one($pdo, 'SELECT id FROM buyers ORDER BY id LIMIT 1');
    db_insert($pdo, 'INSERT INTO favorites (buyer_id, product_id) VALUES (?, ?)', [$buyer, $pd1]);
    db_exec($pdo, 'UPDATE products SET reserved_quantity = 5 WHERE id = ?', [$pd1]);
    check('Đang có giữ chỗ cho đơn chờ xác nhận thì không xóa được', str_contains(biz(fn() => supplier_product_delete($pdo, $A, $pd1)), 'giữ chỗ'));
    db_exec($pdo, 'UPDATE products SET reserved_quantity = 0 WHERE id = ?', [$pd1]);

    // Rollback: đợt dư thừa của nông sản bị một dòng đơn (RESTRICT) tham chiếu → DELETE thất bại, ảnh phải còn
    $sd = supplier_surplus_create($pdo, $A, $pd1, $surplus(['quantity' => 10.0]));
    if ($od !== null) {
        $restore[] = ['UPDATE order_details SET surplus_id = ? WHERE id = ?', [(int)$od['surplus_id'], (int)$od['id']]];
        db_exec($pdo, 'UPDATE order_details SET surplus_id = ? WHERE id = ?', [$sd, (int)$od['id']]);
        $threw = false;
        try {
            supplier_product_delete($pdo, $A, $pd1);
        } catch (PDOException $e) {
            $threw = true;
        }
        check('Xóa thất bại giữa transaction: rollback, nông sản và FILE ẢNH vẫn còn',
            $threw && db_one($pdo, 'SELECT 1 FROM products WHERE id = ?', [$pd1]) !== false && is_file(APP_ROOT . '/' . $f1));
        db_exec($pdo, 'UPDATE order_details SET surplus_id = ? WHERE id = ?', [(int)$od['surplus_id'], (int)$od['id']]);
        array_pop($restore);
    }
    check('Chưa có đơn: xóa hẳn', supplier_product_delete($pdo, $A, $pd1) === 'deleted' && db_one($pdo, 'SELECT 1 FROM products WHERE id = ?', [$pd1]) === false);
    check('Xóa hẳn: lượt yêu thích, ảnh và file ảnh cũng bị xóa (sau commit)',
        db_one($pdo, 'SELECT 1 FROM favorites WHERE product_id = ?', [$pd1]) === false && !is_file(APP_ROOT . '/' . $f1));

    $line = db_row($pdo, "SELECT id, product_id FROM order_details WHERE price_type IN ('base','bulk') AND product_id IS NOT NULL ORDER BY id LIMIT 1");
    $restore[] = ['UPDATE order_details SET product_id = ? WHERE id = ?', [(int)$line['product_id'], (int)$line['id']]];
    db_exec($pdo, 'UPDATE order_details SET product_id = ? WHERE id = ?', [$pc, (int)$line['id']]);
    check('Đã có đơn: chỉ chuyển "Ngừng kinh doanh" (archived)', supplier_product_delete($pdo, $A, $pc) === 'archived'
        && db_one($pdo, 'SELECT status FROM products WHERE id = ?', [$pc]) === 'archived');
    check('Ngừng kinh doanh thì đợt dư thừa đang mở được kết thúc', (int)db_one($pdo, 'SELECT is_closed FROM surplus_products WHERE id = ?', [$sc3]) === 1);
    $countImg = (int)db_one($pdo, 'SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$pc]);
    $fa = $upload();
    $msg = biz(fn() => supplier_product_add_images($pdo, $A, $pc, [$fa]));
    check('[Góp ý 5] Nông sản ngừng kinh doanh không thêm được ảnh, file vừa tải bị xóa',
        $msg !== '' && (int)db_one($pdo, 'SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$pc]) === $countImg && !is_file(APP_ROOT . '/' . $fa), $msg);
    check('Nông sản ngừng kinh doanh không bật bán, không sửa được',
        biz(fn() => supplier_product_set_status($pdo, $A, $pc, 'active')) !== '' && biz(fn() => supplier_product_save($pdo, $A, $pc, $pd())) !== '');
    db_exec($pdo, 'UPDATE order_details SET product_id = ? WHERE id = ?', [(int)$line['product_id'], (int)$line['id']]);
    array_pop($restore);

    // ==============================================================
    section('8. Nguồn cung mùa vụ (UC-S05, BR13)');
    [$ss] = supplier_seasonal_save($pdo, $A, null, $season());
    check('Đăng nguồn cung mùa vụ', db_one($pdo, 'SELECT status FROM seasonal_supplies WHERE id = ?', [$ss]) === 'open');
    check('Hiện ở lịch mùa vụ công khai', db_one($pdo, 'SELECT 1 FROM seasonal_supplies ss JOIN suppliers s ON s.id = ss.supplier_id JOIN users u ON u.id = s.user_id
        JOIN categories c ON c.id = ss.category_id LEFT JOIN categories cp ON cp.id = c.parent_id WHERE ss.id = ? AND ' . seasonal_visible_sql(), [$ss]) !== false);
    check('BR13: ngày kết thúc thu hoạch ở quá khứ bị chặn',
        str_contains(biz(fn() => supplier_seasonal_save($pdo, $A, null, $season(['harvest_start' => date('Y-m-d', strtotime('-20 days')), 'harvest_end' => date('Y-m-d', strtotime('-1 day'))]))), 'BR13'));
    check('BR13: có thể cung cấp > dự kiến bị chặn', str_contains(biz(fn() => supplier_seasonal_save($pdo, $A, null, $season(['available_quantity' => 6000.0]))), 'BR13'));
    check('Kết thúc trước bắt đầu bị chặn', biz(fn() => supplier_seasonal_save($pdo, $A, null, $season(['harvest_start' => date('Y-m-d', strtotime('+50 days'))]))) !== '');
    supplier_seasonal_save($pdo, $A, $ss, $season(['available_quantity' => 3500.0]));
    check('Sửa nguồn cung đang đăng', (float)db_one($pdo, 'SELECT available_quantity FROM seasonal_supplies WHERE id = ?', [$ss]) === 3500.0);
    $sCat = db_insert($pdo, "INSERT INTO categories (parent_id, name, slug, is_active) VALUES (?, 'Mùa vụ thử $tag', 'mv-thu-$tag', 1)", [$catParent]);
    $sHidden = db_insert($pdo, "INSERT INTO categories (parent_id, name, slug, is_active) VALUES (?, 'Mùa vụ ẩn khác $tag', 'mv-an-khac-$tag', 0)", [$catParent]);
    [$ssCat] = supplier_seasonal_save($pdo, $A, null, $season(['product_name' => 'Chôm chôm Kiểm Thử', 'category_id' => $sCat]));
    db_exec($pdo, 'UPDATE categories SET is_active = 0 WHERE id = ?', [$sCat]);      // Admin ẩn danh mục của mùa vụ đang mở
    $msg = biz(fn() => supplier_seasonal_save($pdo, $A, $ssCat, $season(['product_name' => 'Chôm chôm Kiểm Thử', 'category_id' => $sCat, 'available_quantity' => 2500.0])));
    check('[Hồi quy] Danh mục của mùa vụ bị ẩn: vẫn sửa được lượng có thể cung cấp; form giữ danh mục, ghi "(đã ẩn)"',
        $msg === '' && (float)db_one($pdo, 'SELECT available_quantity FROM seasonal_supplies WHERE id = ?', [$ssCat]) === 2500.0
        && !isset(supplier_seasonal_validate($pdo, ['category_id' => (string)$sCat], $sCat)[1]['category_id']), $msg);
    check('[Hồi quy] Sửa mùa vụ sang một danh mục đang ẩn khác vẫn bị chặn',
        biz(fn() => supplier_seasonal_save($pdo, $A, $ssCat, $season(['product_name' => 'Chôm chôm Kiểm Thử', 'category_id' => $sHidden]))) !== ''
        && isset(supplier_seasonal_validate($pdo, ['category_id' => (string)$sHidden], $sCat)[1]['category_id']));
    check('[Hồi quy] Chuyển mùa vụ đó thành nông sản với danh mục đang ẩn vẫn bị chặn (tạo nông sản mới)',
        biz(fn() => supplier_seasonal_convert($pdo, $A, $ssCat, $pd(['category_id' => $sCat]))) !== '');
    db_exec($pdo, 'DELETE FROM seasonal_supplies WHERE id = ?', [$ssCat]);
    $pdo->exec("DELETE FROM categories WHERE id IN ($sCat, $sHidden)");

    $simg = $upload();
    $newSimg = 'uploads/seasonal/' . basename($simg);
    @mkdir(APP_ROOT . '/uploads/seasonal', 0755, true);
    rename(APP_ROOT . '/' . $simg, APP_ROOT . '/' . $newSimg);
    $files[] = $newSimg;
    [$ss2] = supplier_seasonal_save($pdo, $A, null, $season(['product_name' => 'Bưởi Kiểm Thử']), $newSimg);
    $before = glob(APP_ROOT . '/uploads/products/*') ?: [];
    $msg = '';
    try {
        supplier_seasonal_convert($pdo, $A, $ss2, $pd(['name' => 'Bưởi Kiểm Thử', 'base_price' => 0.0]));   // CHECK base_price > 0 chặn ở database
    } catch (Throwable $e) {
        $msg = $e->getMessage();
    }
    check('Chuyển thất bại giữa transaction: không còn nửa vời (mùa vụ vẫn đang đăng, không có nông sản, file chép đã xóa)',
        $msg !== '' && db_one($pdo, 'SELECT status FROM seasonal_supplies WHERE id = ?', [$ss2]) === 'open'
        && db_one($pdo, "SELECT 1 FROM products WHERE name = 'Bưởi Kiểm Thử' AND supplier_id = ?", [$sidOf($A)]) === false
        && (glob(APP_ROOT . '/uploads/products/*') ?: []) == $before);
    $np = supplier_seasonal_convert($pdo, $A, $ss2, $pd(['name' => 'Bưởi Kiểm Thử']));
    $srow = db_row($pdo, 'SELECT status, converted_product_id FROM seasonal_supplies WHERE id = ?', [$ss2]);
    $nimg = (string)db_one($pdo, 'SELECT image_path FROM product_images WHERE product_id = ?', [$np]);
    check('Chuyển thành nông sản: status converted, converted_product_id trỏ đúng, nông sản đang bán',
        $srow['status'] === 'converted' && (int)$srow['converted_product_id'] === $np && db_one($pdo, 'SELECT status FROM products WHERE id = ?', [$np]) === 'active');
    check('Ảnh mùa vụ được chép thành file riêng cho nông sản', $nimg !== $newSimg && str_starts_with($nimg, 'uploads/products/') && is_file(APP_ROOT . '/' . $nimg) && is_file(APP_ROOT . '/' . $newSimg));
    check('Mùa vụ đã chuyển không sửa, hủy, chuyển lại được',
        biz(fn() => supplier_seasonal_save($pdo, $A, $ss2, $season())) !== '' && biz(fn() => supplier_seasonal_cancel($pdo, $A, $ss2)) !== ''
        && biz(fn() => supplier_seasonal_convert($pdo, $A, $ss2, $pd())) !== '');
    supplier_seasonal_cancel($pdo, $A, $ss);
    check('Hủy nguồn cung: không còn ở lịch mùa vụ công khai', db_one($pdo, 'SELECT status FROM seasonal_supplies WHERE id = ?', [$ss]) === 'cancelled');

    // ==============================================================
    section('9. Tấn công: Supplier A thao tác dữ liệu của Supplier B bằng id của B (BR04)');
    $pB = supplier_product_save($pdo, $B, null, $pd(['name' => 'Hàng của B']));
    $iB = $upload();
    supplier_product_add_images($pdo, $B, $pB, [$iB, $upload()]);
    supplier_tiers_save($pdo, $B, $pB, [['min' => 50.0, 'price' => 18000.0]]);
    $sB = supplier_surplus_create($pdo, $B, $pB, $surplus());
    [$ssB] = supplier_seasonal_save($pdo, $B, null, $season(['product_name' => 'Mùa vụ của B']));
    $imgB = (int)db_one($pdo, 'SELECT id FROM product_images WHERE product_id = ? AND is_primary = 0', [$pB]);
    $sidB = $sidOf($B);
    $snapB = static fn() => snap($pdo, 'SELECT * FROM products WHERE supplier_id = ?', [$sidB]) . snap($pdo, 'SELECT i.* FROM product_images i JOIN products p ON p.id = i.product_id WHERE p.supplier_id = ?', [$sidB])
        . snap($pdo, 'SELECT b.* FROM bulk_prices b JOIN products p ON p.id = b.product_id WHERE p.supplier_id = ?', [$sidB])
        . snap($pdo, 'SELECT s.* FROM surplus_products s JOIN products p ON p.id = s.product_id WHERE p.supplier_id = ?', [$sidB])
        . snap($pdo, 'SELECT * FROM seasonal_supplies WHERE supplier_id = ?', [$sidB]);
    $beforeB = $snapB();
    $attacks = [
        'sửa nông sản'          => fn() => supplier_product_save($pdo, $A, $pB, $pd(['name' => 'A sửa hàng B'])),
        'đổi tồn kho'           => fn() => supplier_set_stock($pdo, $A, $pB, 1),
        'xóa nông sản'          => fn() => supplier_product_delete($pdo, $A, $pB),
        'tạm ngừng bán'         => fn() => supplier_product_set_status($pdo, $A, $pB, 'paused'),
        'thêm ảnh'              => fn() => supplier_product_add_images($pdo, $A, $pB, [$upload()]),
        'xóa ảnh'               => fn() => supplier_product_delete_image($pdo, $A, $imgB),
        'đổi ảnh chính'         => fn() => supplier_product_primary_image($pdo, $A, $imgB),
        'sửa bậc giá'           => fn() => supplier_tiers_save($pdo, $A, $pB, [['min' => 20.0, 'price' => 1000.0]]),
        'tạo đợt dư thừa'       => fn() => supplier_surplus_create($pdo, $A, $pB, $surplus()),
        'sửa đợt dư thừa'       => fn() => supplier_surplus_update($pdo, $A, $sB, $surplus(['discount_price' => 1000.0])),
        'kết thúc đợt dư thừa'  => fn() => supplier_surplus_close($pdo, $A, $sB),
        'sửa mùa vụ'            => fn() => supplier_seasonal_save($pdo, $A, $ssB, $season()),
        'hủy mùa vụ'            => fn() => supplier_seasonal_cancel($pdo, $A, $ssB),
        'chuyển mùa vụ'         => fn() => supplier_seasonal_convert($pdo, $A, $ssB, $pd()),
    ];
    foreach ($attacks as $name => $fn) {
        $msg = biz($fn);
        check("A $name của B bị chặn", $msg !== '' && str_contains($msg, 'của bạn'), $msg);
    }
    check('Dữ liệu của B (nông sản, ảnh, bậc giá, đợt dư thừa, mùa vụ) không đổi sau 14 lần tấn công', $snapB() === $beforeB);
    check('File ảnh của B vẫn còn', is_file(APP_ROOT . '/' . $iB));
    check('Form sửa của A không mở được nông sản của B', supplier_product_for_edit($pdo, $sidOf($A), $pB) === null);

    // ==============================================================
    section('10. Supplier chưa duyệt, bị từ chối, bị khóa gọi các hàm bán hàng (BR02)');
    db_exec($pdo, "UPDATE suppliers SET approval_status = 'rejected' WHERE user_id = ?", [$R]);
    foreach (['chờ duyệt' => $P, 'bị từ chối' => $R] as $label => $uid) {
        $calls = [
            'thêm nông sản' => fn() => supplier_product_save($pdo, $uid, null, $pd()),
            'đổi tồn kho'   => fn() => supplier_set_stock($pdo, $uid, $pB, 1),
            'bậc giá'       => fn() => supplier_tiers_save($pdo, $uid, $pB, []),
            'đợt dư thừa'   => fn() => supplier_surplus_create($pdo, $uid, $pB, $surplus()),
            'mùa vụ'        => fn() => supplier_seasonal_save($pdo, $uid, null, $season()),
        ];
        $blocked = 0;
        foreach ($calls as $fn) {
            $blocked += str_contains(biz($fn), 'BR02') ? 1 : 0;
        }
        check("Supplier $label: 5 hàm bán hàng đều báo BR02", $blocked === 5, "$blocked/5");
    }
    db_exec($pdo, "UPDATE users SET status = 'locked' WHERE id = ?", [$A]);
    check('Tài khoản bị khóa không gọi được hàm nào', biz(fn() => supplier_product_save($pdo, $A, null, $pd())) !== ''
        && biz(fn() => supplier_profile_save($pdo, $A, $d)) !== '');
    db_exec($pdo, "UPDATE users SET status = 'active' WHERE id = ?", [$A]);
    $buyerUser = (int)db_one($pdo, 'SELECT user_id FROM buyers ORDER BY id LIMIT 1');
    check('Tài khoản Buyer gọi hàm của Supplier bị chặn', biz(fn() => supplier_product_save($pdo, $buyerUser, null, $pd())) !== '');
    check('Không có dòng nào của nông sản thử bị tạo cho Supplier chưa duyệt',
        (int)db_one($pdo, 'SELECT COUNT(*) FROM products WHERE supplier_id IN (?, ?)', [$sidOf($P), $sidOf($R)]) === 0);
} catch (Throwable $e) {
    check('Không có lỗi ngoài dự kiến', false, get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    $cleanup();
}

$left = (int)db_one($pdo, "SELECT COUNT(*) FROM users WHERE email LIKE ?", ["%.$tag@kiemthu.vuaso.test"]);
check('Đã dọn hết dữ liệu thử', $left === 0);

echo PHP_EOL . "Kết quả: $pass PASS, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
