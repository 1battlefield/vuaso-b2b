<?php
/**
 * Kiểm thử Giai đoạn 6 (chức năng Buyer) trên database thật, gọi thẳng các hàm trong includes/buyer.php.
 *
 * Dùng (sau khi import database.sql, init.sql, seed.sql):
 *   php tests/buyer_test.php <dsn> <user> <pass>
 *   XAMPP: C:\xampp\php\php.exe tests\buyer_test.php "mysql:host=127.0.0.1;port=3307;dbname=agri_b2b;charset=utf8mb4" root ""
 *
 * Script tạo 4 Buyer thử, 1 Supplier thử (email đuôi @kiemthu.vuaso.test) cùng nông sản, địa chỉ, lượt yêu thích của họ,
 * và xóa toàn bộ khi chạy xong. Phần chạy song song gọi lại chính file này với tham số --child=...
 * Không chạy trên database của website đã triển khai.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
if ($argc < 4) {
    fwrite(STDERR, "Cách dùng: php tests/buyer_test.php <dsn> <user> <pass>\n");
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

// ------------------------------------------------------------------ tiến trình con: một request song song
if (isset($argv[4]) && str_starts_with($argv[4], '--child=')) {
    [$mode, $uid, $arg, $startAt] = [substr($argv[4], 8), (int)$argv[5], (int)$argv[6], (float)$argv[7]];
    while (microtime(true) < $startAt) {
        usleep(500);
    }
    try {
        if ($mode === 'add') {
            buyer_address_save($pdo, $uid, null, ['label' => 'Song song ' . $arg, 'receiver_name' => 'Kiểm Thử', 'receiver_phone' => '0912345678',
                'province_id' => (int)db_one($pdo, 'SELECT id FROM provinces ORDER BY id LIMIT 1'), 'address_line' => 'Số ' . $arg . ' đường Thử'], $arg % 2 === 0);
        } else {
            buyer_address_set_default($pdo, $uid, $arg);
        }
        echo 'ok';
    } catch (BizError $e) {
        echo 'biz';
    }
    exit(0);
}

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
function biz(callable $fn): string
{
    try {
        $fn();
        return '';
    } catch (BizError $e) {
        return $e->getMessage() ?: '(BizError rỗng)';
    }
}
function snap(PDO $pdo, string $sql, array $params = []): string
{
    return md5(json_encode(db_all($pdo, $sql, $params)));
}

if ((int)db_one($pdo, 'SELECT COUNT(*) FROM products') === 0) {
    fwrite(STDERR, "Database chưa có dữ liệu demo (seed.sql).\n");
    exit(2);
}

// ------------------------------------------------------------------ dữ liệu thử và dọn dẹp
$tag = 'bt' . bin2hex(random_bytes(3));
$users = [];
$files = [];
$cleanup = static function () use (&$users, &$files, $pdo): void {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($users) {
        $in = implode(',', array_map('intval', $users));
        $bids = implode(',', array_map('intval', array_column(db_all($pdo, "SELECT id FROM buyers WHERE user_id IN ($in)"), 'id'))) ?: '0';
        $sids = implode(',', array_map('intval', array_column(db_all($pdo, "SELECT id FROM suppliers WHERE user_id IN ($in)"), 'id'))) ?: '0';
        foreach (db_all($pdo, "SELECT logo FROM buyers WHERE id IN ($bids)") as $r) {
            $files[] = $r['logo'];
        }
        $pdo->exec("DELETE FROM favorites WHERE buyer_id IN ($bids) OR product_id IN (SELECT id FROM products WHERE supplier_id IN ($sids)) OR supplier_id IN ($sids)");
        $pdo->exec("DELETE FROM buyer_addresses WHERE buyer_id IN ($bids)");
        $pdo->exec("DELETE FROM products WHERE supplier_id IN ($sids)");
        $pdo->exec("DELETE FROM activity_logs WHERE user_id IN ($in)");
        $pdo->exec("DELETE FROM notifications WHERE user_id IN ($in)");
        $pdo->exec("DELETE FROM buyers WHERE id IN ($bids)");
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

$province = (int)db_one($pdo, 'SELECT id FROM provinces ORDER BY id LIMIT 1');
$province2 = (int)db_one($pdo, 'SELECT id FROM provinces ORDER BY id DESC LIMIT 1');
$cat = (int)db_one($pdo, 'SELECT c.id FROM categories c JOIN categories cp ON cp.id = c.parent_id WHERE c.is_active = 1 AND cp.is_active = 1 ORDER BY c.id LIMIT 1');
$roleId = static fn(string $code): int => (int)db_one($pdo, 'SELECT id FROM roles WHERE code = ?', [$code]);
$newBuyer = static function (string $name, string $password = 'KiemThu#2026') use ($pdo, $roleId, $province, $tag, &$users): int {
    $uid = db_insert($pdo, 'INSERT INTO users (role_id, email, password_hash, full_name, phone) VALUES (?, ?, ?, ?, ?)',
        [$roleId('buyer'), "$name.$tag@kiemthu.vuaso.test", password_hash($password, PASSWORD_DEFAULT), 'Kiểm Thử ' . ucfirst($name), '0912345678']);
    $users[] = $uid;
    db_insert($pdo, "INSERT INTO buyers (user_id, business_type, business_name, province_id, address_line, contact_name, contact_phone)
                     VALUES (?, 'restaurant', ?, ?, 'Số 1 đường Thử', 'Kiểm Thử', '0912345678')", [$uid, "Nhà hàng Kiểm Thử $name $tag", $province]);
    return $uid;
};
$A = $newBuyer('a');
$B = $newBuyer('b');
$C = $newBuyer('c');                                                           // dùng cho giới hạn 20 địa chỉ và chạy song song
$D = $newBuyer('d', (string)config('security.demo_password', 'Vuaso@123'));   // giả tài khoản demo
$bidOf = static fn(int $uid): int => (int)db_one($pdo, 'SELECT id FROM buyers WHERE user_id = ?', [$uid]);

$SU = db_insert($pdo, 'INSERT INTO users (role_id, email, password_hash, full_name, phone) VALUES (?, ?, ?, ?, ?)',
    [$roleId('supplier'), "s.$tag@kiemthu.vuaso.test", password_hash('KiemThu#2026', PASSWORD_DEFAULT), 'Kiểm Thử NCC', '0912345678']);
$users[] = $SU;
$SID = db_insert($pdo, "INSERT INTO suppliers (user_id, business_name, slug, province_id, address_line, contact_name, contact_phone, approval_status)
                        VALUES (?, ?, ?, ?, 'Thôn Thử', 'Kiểm Thử', '0912345678', 'approved')", [$SU, "Trang trại Kiểm Thử $tag", "kiem-thu-ncc-$tag", $province]);
$newProduct = static fn(string $name, array $over = []): int => supplier_product_save($pdo, $SU, null, array_merge(['name' => $name, 'category_id' => $cat,
    'province_id' => $province, 'description' => null, 'unit' => 'kg', 'base_price' => 20000.0, 'stock_quantity' => 100.0, 'min_order_qty' => 10.0,
    'harvest_date' => null, 'quality_grade' => 'standard', 'quality_note' => null, 'farming_standard' => 'conventional'], $over));
$addr = static fn(array $over = []): array => array_merge(['label' => 'Kho chính', 'receiver_name' => 'Nguyễn Văn Nhận', 'receiver_phone' => '0912345678',
    'province_id' => $province, 'address_line' => 'Số 10 đường Lê Lợi, phường Bến Thành'], $over);
$defaults = static fn(int $uid): array => array_map('intval', array_column(db_all($pdo, 'SELECT id FROM buyer_addresses WHERE buyer_id = ? AND is_default = 1', [$bidOf($uid)]), 'id'));
$spawn = static function (array $jobs) use ($dsn, $dbUser, $dbPass): array {
    $start = microtime(true) + 1.5;
    $procs = [];
    foreach ($jobs as [$mode, $uid, $arg]) {
        $procs[] = proc_open([PHP_BINARY, __FILE__, $dsn, $dbUser, $dbPass, "--child=$mode", (string)$uid, (string)$arg, sprintf('%.4f', $start)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes) ?: null;
        $procs[count($procs) - 1] = [$procs[count($procs) - 1], $pipes];
    }
    $out = [];
    foreach ($procs as [$p, $pipes]) {
        $out[] = trim(stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]));
        proc_close($p);
    }
    return $out;
};

try {
    // ==============================================================
    section('1. Hồ sơ doanh nghiệp (UC-B01)');
    $form = ['business_type' => 'supermarket', 'business_name' => 'Siêu thị Kiểm Thử', 'tax_code' => '0312345678', 'province_id' => (string)$province,
             'address_line' => 'Số 5 đường Thử, phường Một', 'contact_name' => 'Kiểm Thử', 'contact_phone' => '0912345678', 'description' => ''];
    $v = buyer_profile_validate($form);
    check('Form hồ sơ hợp lệ qua kiểm tra', !$v->fails(), json_encode($v->errors(), JSON_UNESCAPED_UNICODE));
    $bad = buyer_profile_validate(['business_type' => 'bank', 'province_id' => '999999', 'tax_code' => '123', 'contact_phone' => '12'] + $form);
    check('Loại hình ngoài 5 giá trị ENUM, tỉnh không có trong provinces, mã số thuế và điện thoại sai đều báo lỗi',
        isset($bad->errors()['business_type'], $bad->errors()['province_id'], $bad->errors()['tax_code'], $bad->errors()['contact_phone']));
    $supTax = supplier_profile_validate(['tax_code' => '123'] + $form)->errors()['tax_code'] ?? null;
    check('Mã số thuế dùng chung quy tắc với hồ sơ trang trại (cùng lời báo)', $supTax !== null && $supTax === ($bad->errors()['tax_code'] ?? ''));
    $d = $v->data();
    buyer_profile_save($pdo, $A, $d);
    $row = db_row($pdo, 'SELECT * FROM buyers WHERE user_id = ?', [$A]);
    check('Lưu hồ sơ: áp dụng ngay', $row['business_type'] === 'supermarket' && $row['business_name'] === 'Siêu thị Kiểm Thử' && $row['tax_code'] === '0312345678');
    $log = (string)db_one($pdo, "SELECT description FROM activity_logs WHERE user_id = ? AND action = 'buyer.update_profile' ORDER BY id DESC LIMIT 1", [$A]);
    check('Nhật ký ghi tên cũ → mới và mã số thuế cũ → mới', str_contains($log, "Nhà hàng Kiểm Thử a $tag") && str_contains($log, 'Siêu thị Kiểm Thử') && str_contains($log, '0312345678'), $log);
    $im = imagecreatetruecolor(200, 200);
    $tmp = tempnam(sys_get_temp_dir(), 'vslogo');
    imagepng($im, $tmp);
    $logo = upload_image(['name' => 'logo.png', 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize($tmp)], 'logos', ['check_uploaded' => false, 'max_dim' => SUPPLIER_LOGO_DIM]);
    $files[] = $logo;
    @unlink($tmp);
    $old = buyer_profile_save($pdo, $A, $d, $logo);
    $logo2 = 'uploads/logos/' . bin2hex(random_bytes(16)) . '.png';
    copy(APP_ROOT . '/' . $logo, APP_ROOT . '/' . $logo2);
    $files[] = $logo2;
    $old2 = buyer_profile_save($pdo, $A, $d, $logo2);
    check('Lưu logo; đổi logo thì trả logo cũ để trang xóa SAU khi lưu', $old === [] && $old2 === [$logo]
        && db_one($pdo, 'SELECT logo FROM buyers WHERE user_id = ?', [$A]) === $logo2 && is_file(APP_ROOT . '/' . $logo));
    buyer_profile_save($pdo, $A, ['business_name' => '<script>alert(1)</script> Kiểm Thử'] + $d);
    check('Tên chứa <script> được lưu nguyên văn (escape khi in, kiểm ở web_test)',
        db_one($pdo, 'SELECT business_name FROM buyers WHERE user_id = ?', [$A]) === '<script>alert(1)</script> Kiểm Thử');

    $GLOBALS['APP_CONFIG']['app']['env'] = 'production';
    $before = snap($pdo, 'SELECT * FROM buyers WHERE user_id = ?', [$D]);
    $code = 0;
    try {
        buyer_profile_save($pdo, $D, ['business_name' => 'Kẻ Phá Demo'] + $d);
    } catch (BizError $e) {
        $code = $e->getCode();
    }
    check('Production: tài khoản demo không sửa được hồ sơ doanh nghiệp (mã lỗi 3), dữ liệu giữ nguyên',
        $code === 3 && snap($pdo, 'SELECT * FROM buyers WHERE user_id = ?', [$D]) === $before);
    check('Production: tài khoản demo vẫn dùng được sổ địa chỉ và yêu thích (không khóa)',
        biz(fn() => buyer_address_save($pdo, $D, null, $addr())) === '');
    $GLOBALS['APP_CONFIG']['app']['env'] = 'development';
    check('Development: tài khoản demo sửa được hồ sơ', biz(fn() => buyer_profile_save($pdo, $D, $d)) === '');

    // ==============================================================
    section('2. Sổ địa chỉ (UC-B02)');
    $long = static fn(int $n): string => str_repeat('a', $n);
    $va = buyer_address_validate($addr(['label' => $long(51), 'receiver_phone' => '123', 'address_line' => '']));
    check('Nhãn 51 ký tự, điện thoại sai, địa chỉ trống đều báo lỗi', isset($va->errors()['label'], $va->errors()['receiver_phone'], $va->errors()['address_line']));
    check('Địa chỉ 256 ký tự báo lỗi; nhãn 50 ký tự hợp lệ', isset(buyer_address_validate($addr(['address_line' => $long(256)]))->errors()['address_line'])
        && !buyer_address_validate($addr(['label' => $long(50), 'province_id' => (string)$province]))->fails());
    $agree = 0;
    $phones = ['0912345678', '0283 812 3456', '02838123456', '+84912345678', '0123', '0612345678', '091234567x', '09123456789'];
    foreach ($phones as $ph) {
        $agree += (isset(account_validate_profile(['full_name' => 'Kiểm Thử', 'phone' => $ph])->errors()['phone'])
            === isset(buyer_address_validate($addr(['receiver_phone' => $ph, 'province_id' => (string)$province]))->errors()['receiver_phone'])) ? 1 : 0;
    }
    check('Điện thoại người nhận cùng quy tắc với điện thoại tài khoản (8 số mẫu cùng nhận hoặc cùng từ chối)', $agree === count($phones), "$agree/" . count($phones));
    $a1 = buyer_address_save($pdo, $A, null, $addr(['label' => 'Một']));
    $a2 = buyer_address_save($pdo, $A, null, $addr(['label' => 'Hai']));
    check('Địa chỉ đầu tiên tự thành mặc định, địa chỉ sau không', $defaults($A) === [$a1]);
    $a3 = buyer_address_save($pdo, $A, null, $addr(['label' => 'Ba']), true);
    check('Thêm kèm "Đặt làm mặc định": chỉ địa chỉ mới là mặc định', $defaults($A) === [$a3]);
    buyer_address_save($pdo, $A, $a1, $addr(['label' => 'Một đã sửa', 'province_id' => $province2]), true);
    $r1 = db_row($pdo, 'SELECT * FROM buyer_addresses WHERE id = ?', [$a1]);
    check('Sửa địa chỉ: đổi nội dung nhưng không đổi mặc định (kể cả khi gửi kèm make_default)',
        $r1['label'] === 'Một đã sửa' && (int)$r1['province_id'] === $province2 && $defaults($A) === [$a3]);
    buyer_address_save($pdo, $A, $a3, $addr(['label' => 'Ba đã sửa']));
    check('Sửa địa chỉ mặc định: vẫn là mặc định', $defaults($A) === [$a3]);
    buyer_address_set_default($pdo, $A, $a2);
    check('Đặt mặc định: đúng một địa chỉ mặc định', $defaults($A) === [$a2]);
    buyer_address_delete($pdo, $A, $a1);
    check('Xóa địa chỉ không mặc định: mặc định giữ nguyên', $defaults($A) === [$a2] && db_one($pdo, 'SELECT 1 FROM buyer_addresses WHERE id = ?', [$a1]) === false);
    buyer_address_delete($pdo, $A, $a2);
    check('Xóa địa chỉ mặc định: địa chỉ thêm gần nhất còn lại thành mặc định', $defaults($A) === [$a3]);
    $a4 = buyer_address_save($pdo, $A, null, $addr(['label' => 'Bốn']));
    $a5 = buyer_address_save($pdo, $A, null, $addr(['label' => 'Năm']));
    buyer_address_delete($pdo, $A, $a3);
    check('Xóa mặc định khi còn nhiều địa chỉ: chọn địa chỉ có id lớn nhất (ORDER BY id DESC)', $defaults($A) === [$a5]);
    buyer_address_delete($pdo, $A, $a5);
    buyer_address_delete($pdo, $A, $a4);
    check('Xóa hết: không còn địa chỉ, không lỗi', (int)db_one($pdo, 'SELECT COUNT(*) FROM buyer_addresses WHERE buyer_id = ?', [$bidOf($A)]) === 0);
    $a6 = buyer_address_save($pdo, $A, null, $addr(['label' => '<script>alert(2)</script>', 'receiver_name' => 'Nguyễn <b>Nhận</b>']));
    check('Nhãn, tên người nhận chứa thẻ HTML lưu nguyên văn (escape khi in, kiểm ở web_test)',
        db_one($pdo, 'SELECT label FROM buyer_addresses WHERE id = ?', [$a6]) === '<script>alert(2)</script>' && $defaults($A) === [$a6]);

    for ($i = 1; $i <= BUYER_MAX_ADDRESSES; $i++) {
        buyer_address_save($pdo, $C, null, $addr(['label' => "Kho $i"]));
    }
    $msg = biz(fn() => buyer_address_save($pdo, $C, null, $addr(['label' => 'Kho 21'])));
    check('Giới hạn 20 địa chỉ: địa chỉ thứ 21 bị từ chối', str_contains($msg, 'tối đa 20')
        && (int)db_one($pdo, 'SELECT COUNT(*) FROM buyer_addresses WHERE buyer_id = ?', [$bidOf($C)]) === 20, $msg);
    check('Sửa địa chỉ khi đã đủ 20 vẫn được', biz(fn() => buyer_address_save($pdo, $C, (int)db_one($pdo, 'SELECT MIN(id) FROM buyer_addresses WHERE buyer_id = ?', [$bidOf($C)]), $addr(['label' => 'Kho 1 sửa']))) === '');

    // Chạy song song: 6 request thêm địa chỉ cùng lúc khi còn 2 chỗ trống; rồi 6 request đặt mặc định cùng lúc
    db_exec($pdo, 'DELETE FROM buyer_addresses WHERE buyer_id = ? ORDER BY id DESC LIMIT 2', [$bidOf($C)]);
    $res = $spawn(array_map(static fn($k) => ['add', $C, $k], range(1, 6)));
    $cnt = (int)db_one($pdo, 'SELECT COUNT(*) FROM buyer_addresses WHERE buyer_id = ?', [$bidOf($C)]);
    check('Song song: 6 request thêm địa chỉ khi còn 2 chỗ → 2 thành công, 4 bị từ chối, tổng đúng 20',
        $cnt === 20 && count(array_keys($res, 'ok', true)) === 2 && count(array_keys($res, 'biz', true)) === 4, "$cnt địa chỉ; " . implode(',', $res));
    check('Song song: sau các lần thêm vẫn đúng một địa chỉ mặc định', count($defaults($C)) === 1);
    $ids = array_map('intval', array_column(db_all($pdo, 'SELECT id FROM buyer_addresses WHERE buyer_id = ? ORDER BY id LIMIT 6', [$bidOf($C)]), 'id'));
    $res = $spawn(array_map(static fn($id) => ['def', $C, $id], $ids));
    check('Song song: 6 request đặt mặc định cùng lúc → đều thành công, còn đúng một địa chỉ mặc định',
        count(array_keys($res, 'ok', true)) === 6 && count($defaults($C)) === 1 && in_array($defaults($C)[0], $ids, true), implode(',', $res));

    // ==============================================================
    section('3. Yêu thích (UC-B03)');
    $p1 = $newProduct('Rau Kiểm Thử 1');
    $p0 = $newProduct('Rau hết hàng Kiểm Thử', ['stock_quantity' => 0.0]);
    $pPaused = $newProduct('Rau tạm ngừng Kiểm Thử');
    supplier_product_set_status($pdo, $SU, $pPaused, 'paused');
    check('Lưu nông sản đang hiện công khai', buyer_favorite_save($pdo, $A, 'product', $p1) === true);
    check('Lưu lại mục đã lưu (trùng khóa 1062): coi như đã lưu, không lỗi, không tạo dòng mới',
        biz(fn() => buyer_favorite_save($pdo, $A, 'product', $p1)) === '' && buyer_favorite_save($pdo, $A, 'product', $p1) === false
        && (int)db_one($pdo, 'SELECT COUNT(*) FROM favorites WHERE buyer_id = ? AND product_id = ?', [$bidOf($A), $p1]) === 1);
    check('Hết hàng nhưng vẫn hiện công khai: vẫn lưu được', biz(fn() => buyer_favorite_save($pdo, $A, 'product', $p0)) === '');
    check('Nông sản tạm ngừng (không hiện công khai) không lưu được', biz(fn() => buyer_favorite_save($pdo, $A, 'product', $pPaused)) !== '');
    check('Id không tồn tại, loại lạ đều bị từ chối',
        biz(fn() => buyer_favorite_save($pdo, $A, 'product', 99999999)) !== '' && biz(fn() => buyer_favorite_save($pdo, $A, 'order', $p1)) !== ''
        && biz(fn() => buyer_favorite_remove($pdo, $A, 'order', $p1)) !== '');
    check('Lưu nhà cung cấp đang hoạt động', biz(fn() => buyer_favorite_save($pdo, $A, 'supplier', $SID)) === ''
        && buyer_favorite_has($pdo, $bidOf($A), 'supplier', $SID));
    $pendingSid = (int)db_one($pdo, "SELECT id FROM suppliers WHERE approval_status = 'pending' LIMIT 1");
    check('Nhà cung cấp chưa duyệt (không hiện công khai) không lưu được', $pendingSid > 0 && biz(fn() => buyer_favorite_save($pdo, $A, 'supplier', $pendingSid)) !== '');
    db_exec($pdo, "UPDATE users SET status = 'locked' WHERE id = ?", [$SU]);
    check('Nông sản của nhà cung cấp bị khóa không lưu được (BR03, catalog_visible_sql)',
        biz(fn() => buyer_favorite_save($pdo, $B, 'product', $p1)) !== '' && biz(fn() => buyer_favorite_save($pdo, $B, 'supplier', $SID)) !== '');
    $list = buyer_favorites($pdo, $bidOf($A), 'product');
    $pub = array_column($list['rows'], 'is_public', 'id');
    check('Danh sách: mục của nhà cung cấp bị khóa vẫn còn để bỏ lưu, đánh dấu không còn hiện công khai',
        isset($pub[$p1]) && (int)$pub[$p1] === 0 && (int)$pub[$p0] === 0);
    db_exec($pdo, "UPDATE users SET status = 'active' WHERE id = ?", [$SU]);
    $list = buyer_favorites($pdo, $bidOf($A), 'product');
    check('Danh sách: nhà cung cấp mở lại thì mục hiện công khai trở lại, có số lượng có thể đặt',
        (int)array_column($list['rows'], 'is_public', 'id')[$p1] === 1 && (float)array_column($list['rows'], 'available', 'id')[$p0] === 0.0);
    buyer_favorite_remove($pdo, $A, 'product', $p0);
    check('Bỏ lưu; bỏ lưu lần nữa không lỗi', !buyer_favorite_has($pdo, $bidOf($A), 'product', $p0) && biz(fn() => buyer_favorite_remove($pdo, $A, 'product', $p0)) === '');

    $many = [];
    for ($i = 1; $i <= 24; $i++) {
        $many[] = $newProduct("Rau phân trang $i");
        buyer_favorite_save($pdo, $B, 'product', $many[$i - 1]);
    }
    $pg1 = buyer_favorites($pdo, $bidOf($B), 'product', 1);
    $pg2 = buyer_favorites($pdo, $bidOf($B), 'product', 2);
    $pg9 = buyer_favorites($pdo, $bidOf($B), 'product', 9);
    check('Phân trang: 24 mục → trang 1 có 20, trang 2 có 4, mục mới lưu đứng đầu; trang quá số trang về trang cuối',
        count($pg1['rows']) === 20 && count($pg2['rows']) === 4 && $pg1['pages'] === 2 && (int)$pg1['rows'][0]['id'] === end($many) && $pg9['page'] === 2);

    $pDel = $newProduct('Rau sẽ bị xóa');
    buyer_favorite_save($pdo, $A, 'product', $pDel);
    buyer_favorite_save($pdo, $B, 'product', $pDel);
    check('Giai đoạn 5: Supplier xóa hẳn nông sản đang được 2 Buyer lưu → xóa được, lượt yêu thích bị xóa cùng',
        supplier_product_delete($pdo, $SU, $pDel) === 'deleted' && (int)db_one($pdo, 'SELECT COUNT(*) FROM favorites WHERE product_id = ?', [$pDel]) === 0);

    // ==============================================================
    section('4. Tấn công: Buyer A thao tác dữ liệu của Buyer B bằng id của B (BR04)');
    $b1 = buyer_address_save($pdo, $B, null, $addr(['label' => 'Của B 1']));
    $b2 = buyer_address_save($pdo, $B, null, $addr(['label' => 'Của B 2']));
    buyer_favorite_save($pdo, $B, 'supplier', $SID);
    $snapB = static fn() => snap($pdo, 'SELECT * FROM buyer_addresses WHERE buyer_id = ?', [$bidOf($B)]) . snap($pdo, 'SELECT * FROM favorites WHERE buyer_id = ?', [$bidOf($B)])
        . snap($pdo, 'SELECT * FROM buyers WHERE id = ?', [$bidOf($B)]);
    $beforeB = $snapB();
    $attacks = [
        'sửa địa chỉ'         => fn() => buyer_address_save($pdo, $A, $b1, $addr(['label' => 'A sửa'])),
        'xóa địa chỉ'         => fn() => buyer_address_delete($pdo, $A, $b1),
        'đặt mặc định địa chỉ' => fn() => buyer_address_set_default($pdo, $A, $b2),
    ];
    foreach ($attacks as $name => $fn) {
        $msg = biz($fn);
        check("A $name của B bị chặn", str_contains($msg, 'của bạn'), $msg);
    }
    buyer_favorite_remove($pdo, $A, 'supplier', $SID);
    buyer_favorite_remove($pdo, $A, 'product', $many[0]);
    check('A bỏ lưu bằng id nông sản, nhà cung cấp mà B đã lưu: chỉ xóa lượt lưu của A, của B còn nguyên',
        buyer_favorite_has($pdo, $bidOf($B), 'supplier', $SID) && buyer_favorite_has($pdo, $bidOf($B), 'product', $many[0]));
    check('Dữ liệu của B (địa chỉ, yêu thích, hồ sơ) không đổi sau các lần tấn công', $snapB() === $beforeB);
    check('Danh sách yêu thích và sổ địa chỉ của A không chứa mục của B',
        !in_array($b1, array_map('intval', array_column(buyer_addresses($pdo, $bidOf($A)), 'id')), true)
        && count(buyer_favorites($pdo, $bidOf($A), 'product', 1)['rows']) === 1);

    // ==============================================================
    section('5. Vai trò khác, tài khoản bị khóa (BR03), chuyển hướng an toàn');
    db_exec($pdo, "UPDATE users SET status = 'locked' WHERE id = ?", [$B]);
    $blocked = 0;
    foreach ([fn() => buyer_profile_save($pdo, $B, $d), fn() => buyer_address_save($pdo, $B, null, $addr()), fn() => buyer_address_set_default($pdo, $B, $b1),
              fn() => buyer_address_delete($pdo, $B, $b1), fn() => buyer_favorite_save($pdo, $B, 'product', $p1), fn() => buyer_favorite_remove($pdo, $B, 'supplier', $SID)] as $fn) {
        $blocked += str_contains(biz($fn), 'BR03') ? 1 : 0;
    }
    check('Buyer bị khóa: 6 hàm đều báo BR03, dữ liệu không đổi', $blocked === 6 && $snapB() === $beforeB, "$blocked/6");
    db_exec($pdo, "UPDATE users SET status = 'active' WHERE id = ?", [$B]);
    check('Tài khoản Supplier gọi hàm của Buyer bị chặn', biz(fn() => buyer_address_save($pdo, $SU, null, $addr())) !== ''
        && biz(fn() => buyer_favorite_save($pdo, $SU, 'product', $p1)) !== '');
    check('Tham số return chỉ nhận đường dẫn nội bộ: https://evil.test, //evil.test, \\\\evil.test, /buyer/x.php bị bỏ',
        safe_next('https://evil.test') === null && safe_next('//evil.test') === null && safe_next('\\\\evil.test') === null
        && safe_next('/buyer/favorites.php') === null && safe_next('marketplace/product.php?id=1') === 'marketplace/product.php?id=1');
} catch (Throwable $e) {
    check('Không có lỗi ngoài dự kiến', false, get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    $cleanup();
}

$left = (int)db_one($pdo, 'SELECT COUNT(*) FROM users WHERE email LIKE ?', ["%.$tag@kiemthu.vuaso.test"]);
check('Đã dọn hết dữ liệu thử', $left === 0);

echo PHP_EOL . "Kết quả: $pass PASS, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
