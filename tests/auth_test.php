<?php
/**
 * Kiểm thử Giai đoạn 3 trên database thật: gọi thẳng các hàm trong includes/ (không qua trình duyệt).
 *
 * Dùng (sau khi import database.sql, init.sql, seed.sql hoặc cài bằng install/):
 *   php tests/auth_test.php <dsn> <user> <pass>
 *   XAMPP: C:\xampp\php\php.exe tests\auth_test.php "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
 *
 * Script tạo vài tài khoản thử có email đuôi @kiemthu.vuaso.test rồi xóa khi chạy xong.
 * Không chạy trên database của website đã triển khai.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
if ($argc < 4) {
    fwrite(STDERR, "Cách dùng: php tests/auth_test.php <dsn> <user> <pass>\n");
    exit(2);
}

require __DIR__ . '/../includes/bootstrap.php';
require APP_ROOT . '/includes/sql-import.php';

// Lấy host, cổng, tên database từ DSN rồi dùng cho hàm db() của website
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
/** Chạy $fn, trả thông điệp của BizError (hoặc null nếu không lỗi). */
function biz_error(callable $fn): ?string
{
    try {
        $fn();
        return null;
    } catch (BizError $e) {
        return $e->getMessage();
    }
}

$suffix = bin2hex(random_bytes(3));
$mail = static function (string $name) use ($suffix): string {
    return "$name.$suffix@kiemthu.vuaso.test";
};
$created = [];
$uploaded = [];

register_shutdown_function(static function () use (&$created, &$uploaded, $pdo): void {
    // Dọn dữ liệu thử: hồ sơ trước, tài khoản sau (thông báo xóa theo CASCADE, nhật ký giữ lại với user_id NULL)
    foreach ($uploaded as $path) {
        upload_delete($path);
    }
    @rmdir(APP_ROOT . '/uploads/kiem-thu');
    if ($created) {
        $in = implode(',', array_map('intval', $created));
        $pdo->exec("DELETE FROM activity_logs WHERE user_id IN ($in)");
        $pdo->exec("DELETE FROM notifications WHERE type = 'supplier_registered' AND content LIKE '%Kiểm Thử Đông Dương%'");
        $pdo->exec("DELETE FROM activity_logs WHERE user_id IS NULL AND description LIKE '%@kiemthu.vuaso.test%'");
        $pdo->exec("DELETE FROM suppliers WHERE user_id IN ($in)");
        $pdo->exec("DELETE FROM buyers WHERE user_id IN ($in)");
        $pdo->exec("DELETE FROM users WHERE id IN ($in)");
    }
});

$server = db_version_check((string)$pdo->getAttribute(PDO::ATTR_SERVER_VERSION));
echo "Máy chủ: {$server['message']}, PHP " . PHP_VERSION . PHP_EOL;

// ======================================================================
section('1. Kết nối database và kiểm tra phiên bản');
check('Kết nối bằng db() đặt giờ +07:00', db_one($pdo, 'SELECT @@session.time_zone') === '+07:00');
check('Kết nối bật chế độ SQL nghiêm ngặt', str_contains((string)db_one($pdo, 'SELECT @@session.sql_mode'), 'STRICT_TRANS_TABLES'));
check('Tắt mô phỏng prepare (prepared statement thật)', !$pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES));
$versions = [
    ['10.4.32-MariaDB', true], ['5.5.5-10.4.34-MariaDB-log', true], ['10.3.39-MariaDB', false],
    ['11.4.2-MariaDB', true], ['8.0.16', true], ['8.0.15', false], ['5.7.44-log', false],
    ['8.0.36-28', true], ['9.1.0', true],
];
$wrong = [];
foreach ($versions as [$raw, $expect]) {
    if (db_version_check($raw)['ok'] !== $expect) {
        $wrong[] = $raw;
    }
}
check('Nhận đúng 9 chuỗi phiên bản (MariaDB < 10.4 và MySQL < 8.0.16 bị từ chối)', $wrong === [], implode(', ', $wrong));
check('Thông báo khi máy chủ quá cũ nêu rõ yêu cầu', str_contains(db_version_check('5.7.44')['message'], 'MySQL 8.0.16'));

// ======================================================================
section('2. Hàm tiện ích: chống XSS, chuyển hướng an toàn, slug, số điện thoại');
check('e() thoát thẻ và dấu nháy', e('<script>alert("x")</script>\'') === '&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;&#039;');
check('e() giữ nguyên tiếng Việt', e('Nông sản Đà Lạt') === 'Nông sản Đà Lạt');
$goodNext = ['buyer/index.php', 'account/profile.php?tab=1', 'index.php'];
$badNext = ['http://evil.example/x.php', '//evil.example/x.php', '../config/config.php', 'javascript:alert(1)', '/buyer/index.php', '\\\\evil\\x.php', 'buyer/index.php#x'];
check('safe_next() nhận đường dẫn nội bộ', array_filter($goodNext, static fn($n) => safe_next($n) === null) === []);
check('safe_next() chặn địa chỉ ngoài và đi ngược thư mục', array_filter($badNext, static fn($n) => safe_next($n) !== null) === []);
check('slugify() bỏ dấu tiếng Việt', slugify('Hợp tác xã Đông Dương') === 'hop-tac-xa-dong-duong');
check('slugify() xử lý chuỗi dạng NFD và ký tự lạ', slugify("Tra\u{0301}i ca\u{0302}y & Rau!!!") === 'trai-cay-rau');
check('normalize_phone(): +84 912.345.678 → 0912345678', normalize_phone('+84 912.345.678') === '0912345678');

// ======================================================================
section('3. Kiểm tra dữ liệu đầu vào (Validator)');
$v = (new Validator(['email' => ' Ab@Example.COM ', 'phone' => '0912 345 678', 'p' => 'Vuaso@123', 'p2' => 'Vuaso@123', 'role' => 'buyer', 'n' => '12']))
    ->field('email', 'email', 'required|email')->field('phone', 'số điện thoại', 'required|phone')
    ->field('p', 'mật khẩu', 'required|raw|password')->field('p2', 'nhập lại', 'required|raw|same:p')
    ->field('role', 'vai trò', 'required|in:buyer,supplier')->field('n', 'số', 'required|int|gte:1');
check('Dữ liệu hợp lệ qua kiểm tra và được chuẩn hóa', !$v->fails() && $v->data()['email'] === 'ab@example.com' && $v->data()['phone'] === '0912345678' && $v->data()['n'] === 12);
$v = (new Validator(['email' => 'khong-phai-email', 'phone' => '12345', 'p' => 'ngan', 'p2' => 'khac', 'role' => 'admin', 'name' => '<script>', 'tax' => '123']))
    ->field('email', 'email', 'required|email')->field('phone', 'số điện thoại', 'required|phone')
    ->field('p', 'mật khẩu', 'required|raw|password')->field('p2', 'nhập lại', 'required|raw|same:p')
    ->field('role', 'vai trò', 'required|in:buyer,supplier')->field('name', 'họ tên', 'required|person_name')
    ->field('tax', 'mã số thuế', 'nullable|tax_code')->field('missing', 'tỉnh', 'required|pick');
check('Bắt đủ 8 lỗi: email, điện thoại, mật khẩu ngắn, không khớp, vai trò admin, tên có thẻ, mã số thuế, thiếu tỉnh', count($v->errors()) === 8, implode(' | ', $v->errors()));
check('Thông báo lỗi bằng tiếng Việt, chọn đúng động từ', ($v->errors()['missing'] ?? '') === 'Vui lòng chọn tỉnh.');
$v = (new Validator(['email' => ['a@b.c'], 'p' => str_repeat('a', 73)]))->field('email', 'email', 'required|email')->field('p', 'mật khẩu', 'required|raw|password');
check('Trường gửi dạng mảng bị từ chối thay vì làm lỗi PHP', isset($v->errors()['email']));
check('Mật khẩu dài hơn 72 byte bị từ chối (bcrypt cắt phần sau)', isset($v->errors()['p']));
$v = (new Validator(['province_id' => '9999']))->field('province_id', 'tỉnh/thành', 'required|int|exists:provinces,id');
check('Quy tắc exists chặn tỉnh không có trong database', isset($v->errors()['province_id']));
$v = (new Validator(['s' => "Xin\xC3chào"]))->field('s', 'tên', 'required');
check('Chuỗi UTF-8 hỏng bị từ chối', isset($v->errors()['s']));

// ======================================================================
section('4. Đăng ký tài khoản (UC-C01, QT1, BR01)');
$provinceId = (int)db_one($pdo, 'SELECT id FROM provinces ORDER BY id LIMIT 1');
$buyerForm = [
    'role' => 'buyer', 'full_name' => 'Nguyễn Thị Kiểm Thử', 'email' => $mail('buyer'), 'phone' => '0912345678',
    'password' => 'MatKhau#2026', 'password_confirmation' => 'MatKhau#2026', 'business_name' => 'Nhà hàng Kiểm Thử',
    'business_type' => 'restaurant', 'province_id' => (string)$provinceId, 'address_line' => '12 Lê Lợi, phường Bến Thành', 'tax_code' => '',
];
$v = account_validate_registration($pdo, $buyerForm);
check('Form Buyer hợp lệ', !$v->fails(), implode(' | ', $v->errors()));
$buyerUserId = account_register($pdo, $v->data());
$created[] = $buyerUserId;
$u = auth_load_user($pdo, $buyerUserId);
check('Buyer có vai trò buyer, hoạt động ngay, có hồ sơ buyers', $u['role'] === 'buyer' && $u['status'] === 'active' && (int)$u['buyer_id'] > 0);
check('Mật khẩu lưu bằng password_hash, không lưu bản gốc', $u['password_hash'] !== 'MatKhau#2026' && password_verify('MatKhau#2026', $u['password_hash']) && password_get_info($u['password_hash'])['algo'] !== null);
check('Ghi nhật ký auth.register', (int)db_one($pdo, "SELECT COUNT(*) FROM activity_logs WHERE user_id = ? AND action = 'auth.register'", [$buyerUserId]) === 1);
check('Đăng ký xong được đăng nhập luôn nên last_login_at có giá trị', db_one($pdo, 'SELECT last_login_at IS NOT NULL FROM users WHERE id = ?', [$buyerUserId]) == 1);
check('Email trùng bị chặn ở bước kiểm tra', isset(account_validate_registration($pdo, $buyerForm)->errors()['email']));
check('Email trùng (khác hoa thường) cũng bị chặn', isset(account_validate_registration($pdo, ['email' => strtoupper($mail('buyer'))] + $buyerForm)->errors()['email']));
check('Bỏ qua bước kiểm tra vẫn bị database chặn email trùng', biz_error(static fn() => account_register($pdo, $v->data())) !== null);
check('Không thể tự đăng ký vai trò admin', biz_error(static fn() => account_register($pdo, ['role' => 'admin'] + $v->data())) !== null);

$adminsActive = (int)db_one($pdo, "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'admin' AND u.status = 'active'");
$supplierForm = ['role' => 'supplier', 'email' => $mail('supplier'), 'business_name' => 'Hợp tác xã Kiểm Thử Đông Dương', 'supplier_type' => 'producer'] + $buyerForm;
unset($supplierForm['business_type']);
$v = account_validate_registration($pdo, $supplierForm);
check('Form Supplier hợp lệ', !$v->fails(), implode(' | ', $v->errors()));
$supplierUserId = account_register($pdo, $v->data());
$created[] = $supplierUserId;
$s = db_row($pdo, 'SELECT s.* FROM suppliers s WHERE s.user_id = ?', [$supplierUserId]);
check('Supplier mới ở trạng thái chờ duyệt (QT1)', $s['approval_status'] === 'pending');
check('Slug không dấu, đúng quy tắc URL', $s['slug'] === 'hop-tac-xa-kiem-thu-dong-duong');
$notes = (int)db_one($pdo, "SELECT COUNT(*) FROM notifications WHERE type = 'supplier_registered' AND link = 'admin/suppliers.php?status=pending' AND content LIKE ?", ['%Hợp tác xã Kiểm Thử Đông Dương%']);
check("Mọi Admin đang hoạt động nhận thông báo ($adminsActive)", $notes === $adminsActive && $adminsActive > 0, "$notes thông báo");
$v2 = account_validate_registration($pdo, ['email' => $mail('supplier2')] + $supplierForm);
$supplier2 = account_register($pdo, $v2->data());
$created[] = $supplier2;
check('Trùng tên thì slug thêm hậu tố -2', db_one($pdo, 'SELECT slug FROM suppliers WHERE user_id = ?', [$supplier2]) === 'hop-tac-xa-kiem-thu-dong-duong-2');

// ======================================================================
section('5. Đăng nhập, chặn dò mật khẩu theo IP và theo tài khoản (UC-C02, mục 9.2)');
// Dòng lệnh không có địa chỉ IP: gán REMOTE_ADDR để giả lập người dùng ở nhiều nơi (dải IP dành cho tài liệu)
$ipA = '203.0.113.10';     // máy của kẻ cố tình nhập sai
$ipB = '203.0.113.20';     // máy của chủ tài khoản
$_SERVER['REMOTE_ADDR'] = $ipA;
$r = auth_attempt($pdo, strtoupper($mail('buyer')), 'MatKhau#2026');
check('Đúng email (không phân biệt hoa thường) và mật khẩu thì đăng nhập được', $r['ok'] === true && (int)$r['user']['id'] === $buyerUserId);
check('Ghi last_login_at', db_one($pdo, 'SELECT last_login_at IS NOT NULL FROM users WHERE id = ?', [$buyerUserId]) == 1);
check('Nhật ký đăng nhập ghi địa chỉ IP', db_one($pdo, "SELECT ip_address FROM activity_logs WHERE user_id = ? AND action = 'auth.login' ORDER BY id DESC LIMIT 1", [$buyerUserId]) === $ipA);
$msgs = [];
for ($i = 1; $i <= 4; $i++) {
    $msgs[] = auth_attempt($pdo, $mail('buyer'), 'sai-mat-khau')['error'] ?? '';
}
check('4 lần sai: thông báo chung, không lộ email có tồn tại', count(array_unique($msgs)) === 1 && $msgs[0] === 'Email hoặc mật khẩu không đúng.');
check('users.failed_login_count đếm 4 lần sai trong 15 phút', (int)db_one($pdo, 'SELECT failed_login_count FROM users WHERE id = ?', [$buyerUserId]) === 4);
$r5 = auth_attempt($pdo, $mail('buyer'), 'sai-mat-khau');
check('Lần sai thứ 5 từ cùng IP: IP đó bị chặn 15 phút', $r5['ok'] === false && str_contains($r5['error'], 'địa chỉ mạng hiện tại') && str_contains($r5['error'], '15 phút'));
check('Chặn theo IP không khóa cả tài khoản (login_locked_until vẫn trống)', db_one($pdo, 'SELECT login_locked_until FROM users WHERE id = ?', [$buyerUserId]) === null);
$r6 = auth_attempt($pdo, $mail('buyer'), 'MatKhau#2026');
check('IP đang bị chặn thì mật khẩu đúng cũng bị từ chối', $r6['ok'] === false && str_contains($r6['error'], 'địa chỉ mạng hiện tại'));
preg_match('/sau (\d+) phút/', $r6['error'], $m);
check('Thông báo nêu số phút còn lại (14–15 phút)', isset($m[1]) && (int)$m[1] >= 14 && (int)$m[1] <= 15, $r6['error']);
$_SERVER['REMOTE_ADDR'] = $ipB;
$rB = auth_attempt($pdo, $mail('buyer'), 'MatKhau#2026');
check('Chủ tài khoản ở IP khác vẫn đăng nhập được: người nhập sai không khóa được tài khoản của người khác', $rB['ok'] === true);
check('Đăng nhập đúng đưa bộ đếm của tài khoản về 0', (int)db_one($pdo, 'SELECT failed_login_count FROM users WHERE id = ?', [$buyerUserId]) === 0);
$_SERVER['REMOTE_ADDR'] = $ipA;
check('Đăng nhập đúng từ IP khác không gỡ chặn cho IP đang bị chặn', auth_attempt($pdo, $mail('buyer'), 'MatKhau#2026')['ok'] === false);
db_exec($pdo, "UPDATE activity_logs SET created_at = created_at - INTERVAL 16 MINUTE WHERE user_id = ? AND ip_address = ? AND action = 'auth.login_locked'", [$buyerUserId, $ipA]);
check('Hết 15 phút thì IP đó đăng nhập lại được', auth_attempt($pdo, $mail('buyer'), 'MatKhau#2026')['ok'] === true);

// Lớp 2: sai 20 lần trong 15 phút từ 4 IP (mỗi IP 5 lần) thì khóa cả tài khoản
$last = null;
foreach (['198.51.100.1', '198.51.100.2', '198.51.100.3', '198.51.100.4'] as $ip) {
    $_SERVER['REMOTE_ADDR'] = $ip;
    for ($i = 1; $i <= 5; $i++) {
        $last = auth_attempt($pdo, $mail('buyer'), 'sai-mat-khau');
    }
}
check('20 lần sai trong 15 phút từ 4 IP: khóa cả tài khoản', $last['ok'] === false && str_contains($last['error'], 'từ nhiều nơi'));
$minutesLeft = (int)db_one($pdo, 'SELECT TIMESTAMPDIFF(MINUTE, NOW(), login_locked_until) FROM users WHERE id = ?', [$buyerUserId]);
check('login_locked_until cách hiện tại khoảng 15 phút', $minutesLeft >= 14 && $minutesLeft <= 15, (string)$minutesLeft);
$_SERVER['REMOTE_ADDR'] = $ipB;
$rLocked = auth_attempt($pdo, $mail('buyer'), 'MatKhau#2026');
check('Đang khóa cả tài khoản thì IP nào nhập đúng mật khẩu cũng bị từ chối', $rLocked['ok'] === false && str_contains($rLocked['error'], 'tạm khóa'));
db_exec($pdo, 'UPDATE users SET login_locked_until = NOW() - INTERVAL 1 MINUTE WHERE id = ?', [$buyerUserId]);
$r7 = auth_attempt($pdo, $mail('buyer'), 'MatKhau#2026');
check('Hết 15 phút thì đăng nhập lại được, bộ đếm về 0', $r7['ok'] === true
    && db_row($pdo, 'SELECT failed_login_count, login_locked_until FROM users WHERE id = ?', [$buyerUserId]) === ['failed_login_count' => 0, 'login_locked_until' => null]);

// Một IP sai liên tục cả giờ (mỗi lần bị chặn thì chờ đủ 15 phút rồi sai tiếp) không khóa được cả tài khoản
$_SERVER['REMOTE_ADDR'] = '192.0.2.99';
for ($round = 1; $round <= 4; $round++) {
    for ($i = 1; $i <= 5; $i++) {
        auth_attempt($pdo, $mail('buyer'), 'sai-mat-khau');
    }
    // Giả lập 16 phút trôi qua: lùi thời gian mọi dòng nhật ký của tài khoản này
    db_exec($pdo, 'UPDATE activity_logs SET created_at = created_at - INTERVAL 16 MINUTE WHERE user_id = ?', [$buyerUserId]);
}
check('Một IP sai 20 lần trong 1 giờ (4 đợt, mỗi đợt 5 lần) không khóa được cả tài khoản',
    db_one($pdo, 'SELECT login_locked_until FROM users WHERE id = ?', [$buyerUserId]) === null
    && (int)db_one($pdo, "SELECT COUNT(*) FROM activity_logs WHERE user_id = ? AND ip_address = '192.0.2.99' AND action = 'auth.login_failed'", [$buyerUserId]) === 20);
check('Nhật ký có đủ auth.login_failed, auth.login_locked, auth.account_locked',
    (int)db_one($pdo, "SELECT COUNT(DISTINCT action) FROM activity_logs WHERE user_id = ? AND action IN ('auth.login_failed', 'auth.login_locked', 'auth.account_locked')", [$buyerUserId]) === 3);
$_SERVER['REMOTE_ADDR'] = $ipB;

db_exec($pdo, "UPDATE users SET status = 'locked', lock_reason = 'Kiểm thử khóa' WHERE id = ?", [$supplier2]);
$rl = auth_attempt($pdo, $mail('supplier2'), 'MatKhau#2026');
check('Tài khoản bị khóa: mật khẩu đúng vẫn bị từ chối, có lý do (BR03)', $rl['ok'] === false && str_contains($rl['error'], 'Kiểm thử khóa'));
$rw = auth_attempt($pdo, $mail('supplier2'), 'sai');
check('Tài khoản bị khóa + mật khẩu sai: chỉ báo lỗi chung, không lộ trạng thái khóa', $rw['error'] === 'Email hoặc mật khẩu không đúng.');
$rn = auth_attempt($pdo, $mail('khong-ton-tai'), 'MatKhau#2026');
check('Email không tồn tại: thông báo chung, nhật ký user_id NULL', $rn['error'] === 'Email hoặc mật khẩu không đúng.'
    && (int)db_one($pdo, "SELECT COUNT(*) FROM activity_logs WHERE user_id IS NULL AND action = 'auth.login_failed' AND description LIKE ?", ['%' . $mail('khong-ton-tai') . '%']) === 1);
check('Chuỗi SQL Injection trong email không đăng nhập được', auth_attempt($pdo, "' OR '1'='1' -- @kiemthu.vuaso.test", 'x')['ok'] === false);
db_exec($pdo, 'UPDATE users SET password_hash = ? WHERE id = ?', [password_hash('MatKhau#2026', PASSWORD_BCRYPT, ['cost' => 4]), $buyerUserId]);
auth_attempt($pdo, $mail('buyer'), 'MatKhau#2026');
$rehashed = (string)db_one($pdo, 'SELECT password_hash FROM users WHERE id = ?', [$buyerUserId]);
check('Hash cũ (cost 4) được băm lại theo chuẩn hiện tại khi đăng nhập', !password_needs_rehash($rehashed, PASSWORD_DEFAULT) && password_verify('MatKhau#2026', $rehashed));
unset($_SERVER['REMOTE_ADDR']);

// ======================================================================
section('5b. Địa chỉ IP khi website đứng sau proxy (security.trusted_proxies)');
$secBefore = $GLOBALS['APP_CONFIG']['security'];
$setProxy = static function (array $trusted, string $header = 'X-Forwarded-For'): void {
    $GLOBALS['APP_CONFIG']['security']['trusted_proxies'] = $trusted;
    $GLOBALS['APP_CONFIG']['security']['proxy_header'] = $header;
};
$req = static function (string $remote, ?string $xff = null, ?string $cf = null): void {
    $_SERVER['REMOTE_ADDR'] = $remote;
    unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CF_CONNECTING_IP']);
    if ($xff !== null) {
        $_SERVER['HTTP_X_FORWARDED_FOR'] = $xff;
    }
    if ($cf !== null) {
        $_SERVER['HTTP_CF_CONNECTING_IP'] = $cf;
    }
};
$setProxy([]);
$req('203.0.113.10', '1.1.1.1', '2.2.2.2');
check('Mặc định không tin header: X-Forwarded-For, CF-Connecting-IP do người gửi tự điền bị bỏ qua', client_ip() === '203.0.113.10');
$setProxy(['127.0.0.1']);
$req('127.0.0.1', '198.51.100.7');
check('Kết nối từ proxy tin cậy: IP lấy từ X-Forwarded-For', client_ip() === '198.51.100.7');
$req('127.0.0.1', '6.6.6.6, 198.51.100.7');
check('Phần người dùng tự điền ở đầu X-Forwarded-For không được tin (đọc từ phải sang trái)', client_ip() === '198.51.100.7');
$setProxy(['cloudflare', '127.0.0.1']);
$req('127.0.0.1', '198.51.100.7, 172.70.1.1');
check('Hai lớp proxy (Cloudflare rồi proxy của hosting): bỏ qua cả hai, lấy đúng IP người dùng', client_ip() === '198.51.100.7');
$setProxy(['cloudflare']);
$req('162.158.10.20', '203.0.113.99');
$ok1 = client_ip() === '203.0.113.99';
$req('2606:4700::1', '2001:db8::77');
check("Giá trị 'cloudflare' tin đúng dải IPv4 và IPv6 của Cloudflare", $ok1 && client_ip() === '2001:db8::77');
$req('8.8.8.8', '1.1.1.1', '2.2.2.2');
check('Kết nối không đến từ Cloudflare thì header bị bỏ qua dù đã khai báo cloudflare', client_ip() === '8.8.8.8');
$setProxy(['cloudflare'], 'CF-Connecting-IP');
$req('162.158.10.20', '9.9.9.9', '2001:db8::5');
$ok1 = client_ip() === '2001:db8::5';
$req('162.158.10.20');
check('Chế độ CF-Connecting-IP: đọc header của Cloudflare; thiếu header thì dùng REMOTE_ADDR', $ok1 && client_ip() === '162.158.10.20');
$setProxy(['127.0.0.1']);
$req('127.0.0.1', 'khong-phai-ip');
$ok1 = client_ip() === '127.0.0.1';
$req('::ffff:127.0.0.1', '[2001:db8::9]:443');
check('Header hỏng thì dùng địa chỉ tin được gần nhất; IPv4 dạng ::ffff: và IP kèm cổng được chuẩn hóa', $ok1 && client_ip() === '2001:db8::9');
$setProxy([]);
$req('127.0.0.1', '198.51.100.7');
$warn = proxy_headers_untrusted();
$setProxy(['127.0.0.1']);
check('Có header proxy mà proxy chưa khai báo thì báo để trang quản trị cảnh báo; khai báo rồi thì thôi', $warn === ['X-Forwarded-For'] && proxy_headers_untrusted() === []);
$kinds = ['127.0.0.1' => 'internal', '10.2.3.4' => 'internal', '192.168.1.5' => 'internal', '172.20.0.9' => 'internal', '100.64.1.1' => 'internal',
          '::1' => 'internal', 'fd00::1' => 'internal', '162.158.1.1' => 'cloudflare', '2606:4700::1' => 'cloudflare',
          '8.8.8.8' => 'public', '203.0.113.50' => 'public', '2001:4860:4860::8888' => 'public'];
$wrongKinds = [];
foreach ($kinds as $ip => $kind) {
    $req($ip);
    if (connection_source() !== $kind) {
        $wrongKinds[] = "$ip → " . connection_source();
    }
}
check('Phân loại nguồn kết nối: địa chỉ nội bộ, dải Cloudflare, địa chỉ công khai (IPv4 và IPv6)', $wrongKinds === [], implode(', ', $wrongKinds));
$setProxy([]);
$req('127.0.0.1', '198.51.100.7');
$lvInternal = proxy_warning_level();
$req('162.158.10.20', '198.51.100.7');
$lvCloudflare = proxy_warning_level();
check('Header proxy kèm kết nối từ địa chỉ nội bộ hoặc Cloudflare: cảnh báo mạnh (website đứng sau proxy)', $lvInternal === 'strong' && $lvCloudflare === 'strong');
$req('8.8.8.8', '10.20.30.40');
$lvPublic = proxy_warning_level();
$req('8.8.8.8');
check('Header proxy kèm kết nối từ địa chỉ công khai: chỉ nhắc so IP (có thể mạng công ty, trường học tự thêm header); không header thì không báo',
    $lvPublic === 'check' && proxy_warning_level() === null);
$setProxy(['127.0.0.1']);
$req('127.0.0.1', '198.51.100.7');
check('Proxy đã khai báo thì không còn cảnh báo', proxy_warning_level() === null);
$ranges = ['1.2.3.4' => '1.2.3.0/24', '10.9.8.7' => '10.0.0.0/8', '104.23.255.255' => '104.16.0.0/13', '2a06:98c7::1' => '2a06:98c0::/29'];
$outside = ['1.2.4.4' => '1.2.3.0/24', '104.24.0.1' => '104.16.0.0/13', '2a06:98c8::1' => '2a06:98c0::/29', '127.0.0.1' => '::1'];
check('So khớp dải CIDR đúng cả IPv4, IPv6, biên của dải và khác họ địa chỉ',
    array_filter($ranges, static fn($r, $ip) => !ip_in_range($ip, $r), ARRAY_FILTER_USE_BOTH) === []
    && array_filter($outside, static fn($r, $ip) => ip_in_range($ip, $r), ARRAY_FILTER_USE_BOTH) === []);

// Tái hiện góp ý: website sau proxy ở 127.0.0.1, mọi người dùng đến với REMOTE_ADDR = 127.0.0.1
$setProxy([]);
for ($i = 1; $i <= 5; $i++) {
    $req('127.0.0.1', '198.51.100.66');
    auth_attempt($pdo, $mail('buyer'), 'sai-mat-khau');
}
$req('127.0.0.1', '198.51.100.77');
check('Chưa khai báo proxy: chủ tài khoản bị chặn nhầm vì mọi người chung IP 127.0.0.1 (đúng lỗi góp ý)', auth_attempt($pdo, $mail('buyer'), 'MatKhau#2026')['ok'] === false);
$setProxy(['127.0.0.1']);
check('Khai báo trusted_proxies: chủ tài khoản (198.51.100.77) đăng nhập được', auth_attempt($pdo, $mail('buyer'), 'MatKhau#2026')['ok'] === true);
for ($i = 1; $i <= 5; $i++) {
    $req('127.0.0.1', '198.51.100.66');
    $last = auth_attempt($pdo, $mail('buyer'), 'sai-mat-khau');
}
$req('127.0.0.1', '198.51.100.77');
check('Sau proxy: kẻ nhập sai 5 lần chỉ chặn IP của chính mình, chủ tài khoản vẫn vào được',
    str_contains($last['error'] ?? '', 'địa chỉ mạng hiện tại') && auth_attempt($pdo, $mail('buyer'), 'MatKhau#2026')['ok'] === true
    && db_one($pdo, "SELECT ip_address FROM activity_logs WHERE user_id = ? AND action = 'auth.login_locked' ORDER BY id DESC LIMIT 1", [$buyerUserId]) === '198.51.100.66');
$GLOBALS['APP_CONFIG']['security'] = $secBefore;
unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CF_CONNECTING_IP']);

// ======================================================================
section('6. Phiên đăng nhập và phân quyền (BR02, BR03, BR04)');
$u = auth_load_user($pdo, $buyerUserId);
auth_login($u);
unset($GLOBALS['AUTH_USER']);
check('auth_login lưu id, vai trò, dấu vân tay mật khẩu vào phiên', $_SESSION['uid'] === $buyerUserId && $_SESSION['role'] === 'buyer' && strlen($_SESSION['pw_fp']) === 32);
check('auth_user() đọc lại tài khoản từ database', (int)(auth_user()['id'] ?? 0) === $buyerUserId);
db_exec($pdo, 'UPDATE users SET password_hash = ? WHERE id = ?', [password_hash('DoiNoiKhac#1', PASSWORD_DEFAULT), $buyerUserId]);
unset($GLOBALS['AUTH_USER']);
check('Mật khẩu đổi ở nơi khác: phiên hiện tại bị hủy', auth_user() === null && ($GLOBALS['AUTH_ENDED'] ?? '') === 'revoked' && !isset($_SESSION['uid']));
auth_login(auth_load_user($pdo, $buyerUserId));
db_exec($pdo, "UPDATE users SET status = 'locked' WHERE id = ?", [$buyerUserId]);
unset($GLOBALS['AUTH_USER']);
check('Admin khóa tài khoản: phiên bị hủy ở request kế tiếp (BR03)', auth_user() === null && $GLOBALS['AUTH_ENDED'] === 'locked');
db_exec($pdo, "UPDATE users SET status = 'active' WHERE id = ?", [$buyerUserId]);
auth_login(auth_load_user($pdo, $buyerUserId));
$_SESSION['last_activity'] = time() - 7201;
unset($GLOBALS['AUTH_USER']);
check('2 giờ không hoạt động: phiên hết hạn', auth_user() === null && $GLOBALS['AUTH_ENDED'] === 'expired');

$pending = auth_load_user($pdo, $supplierUserId);
$admin = auth_load_user($pdo, (int)db_one($pdo, "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'admin' ORDER BY u.id LIMIT 1"));
$approved = auth_load_user($pdo, (int)db_one($pdo, "SELECT user_id FROM suppliers WHERE approval_status = 'approved' ORDER BY id LIMIT 1"));
check('Trang sau đăng nhập: Admin, Buyer, Supplier đã duyệt, Supplier chờ duyệt',
    dashboard_path($admin) === 'admin/index.php' && dashboard_path(auth_load_user($pdo, $buyerUserId)) === 'buyer/index.php'
    && dashboard_path($approved) === 'supplier/index.php' && dashboard_path($pending) === 'supplier/profile.php');
check('Buyer không được chuyển tới trang admin/ hay supplier/', !role_can_open(auth_load_user($pdo, $buyerUserId), 'admin/index.php') && !role_can_open(auth_load_user($pdo, $buyerUserId), 'supplier/index.php'));
check('Supplier chờ duyệt chỉ vào trang hồ sơ (UC-C02)', !role_can_open($pending, 'supplier/index.php') && role_can_open($pending, 'supplier/profile.php'));
check('Mọi vai trò mở được trang tài khoản của mình', role_can_open($pending, 'account/profile.php') && role_can_open($admin, 'account/password.php'));

// ======================================================================
section('7. Thông tin cá nhân và đổi mật khẩu (UC-C03)');
$v = account_validate_profile(['full_name' => 'Nguyễn Thị Đã Sửa', 'phone' => '0287654321']);
check('Số bắt đầu 02 nhưng thiếu một chữ số (số cố định cần 11 số) bị từ chối', isset($v->errors()['phone']));
$v = account_validate_profile(['full_name' => 'Nguyễn Thị Đã Sửa', 'phone' => '0987 654 321']);
account_update_profile($pdo, $buyerUserId, $v->data());
$row = db_row($pdo, 'SELECT full_name, phone FROM users WHERE id = ?', [$buyerUserId]);
check('Cập nhật họ tên và số điện thoại', $row === ['full_name' => 'Nguyễn Thị Đã Sửa', 'phone' => '0987654321']);
db_exec($pdo, 'UPDATE users SET password_hash = ? WHERE id = ?', [password_hash('MatKhau#2026', PASSWORD_DEFAULT), $buyerUserId]);
$e1 = null;
try { account_change_password($pdo, $buyerUserId, 'sai-mat-khau', 'MatKhauMoi#1'); } catch (BizError $e) { $e1 = $e->getCode(); }
check('Sai mật khẩu hiện tại thì không đổi được (mã lỗi 1)', $e1 === 1);
$e2 = null;
try { account_change_password($pdo, $buyerUserId, 'MatKhau#2026', 'MatKhau#2026'); } catch (BizError $e) { $e2 = $e->getCode(); }
check('Mật khẩu mới trùng mật khẩu cũ bị từ chối (mã lỗi 2)', $e2 === 2);
$newHash = account_change_password($pdo, $buyerUserId, 'MatKhau#2026', 'MatKhauMoi#1');
check('Đổi mật khẩu thành công: mật khẩu mới đúng, mật khẩu cũ hết tác dụng',
    password_verify('MatKhauMoi#1', $newHash) && !password_verify('MatKhau#2026', (string)db_one($pdo, 'SELECT password_hash FROM users WHERE id = ?', [$buyerUserId])));

// ======================================================================
section('7b. Tài khoản demo dùng chung trên website công khai (góp ý 10/12/2026)');
$demoPassword = (string)config('security.demo_password');
$envBefore = $GLOBALS['APP_CONFIG']['app']['env'] ?? 'production';
db_exec($pdo, 'UPDATE users SET password_hash = ?, full_name = ?, avatar = NULL WHERE id = ?', [password_hash($demoPassword, PASSWORD_DEFAULT), 'Tài Khoản Demo Thử', $buyerUserId]);
$demoUser = auth_load_user($pdo, $buyerUserId);
$GLOBALS['APP_CONFIG']['app']['env'] = 'production';
check('Production: tài khoản Buyer còn dùng mật khẩu demo bị khóa sửa', demo_account_locked($demoUser) === true);
$code = null;
try {
    account_update_profile($pdo, $buyerUserId, ['full_name' => 'Kẻ Phá Demo', 'phone' => '0911111111'], 'uploads/avatars/' . str_repeat('a', 32) . '.jpg');
} catch (BizError $e) {
    $code = $e->getCode();
}
check('Không sửa được họ tên, số điện thoại, ảnh đại diện (BizError mã 3), dữ liệu giữ nguyên',
    $code === 3 && db_row($pdo, 'SELECT full_name, avatar FROM users WHERE id = ?', [$buyerUserId]) === ['full_name' => 'Tài Khoản Demo Thử', 'avatar' => null]);
$code = null;
try {
    account_change_password($pdo, $buyerUserId, $demoPassword, 'PhaDemo#2026');
} catch (BizError $e) {
    $code = $e->getCode();
}
check('Không đổi được mật khẩu dù nhập đúng mật khẩu hiện tại (mã 3)', $code === 3 && password_verify($demoPassword, (string)db_one($pdo, 'SELECT password_hash FROM users WHERE id = ?', [$buyerUserId])));
check('Admin dùng mật khẩu demo không bị khóa (phải đổi được mật khẩu demo)', demo_account_locked(['role' => 'admin', 'password_hash' => password_hash($demoPassword, PASSWORD_DEFAULT)]) === false);
$GLOBALS['APP_CONFIG']['security']['lock_demo_accounts'] = false;
check('Tắt security.lock_demo_accounts thì không khóa', demo_account_locked($demoUser) === false);
$GLOBALS['APP_CONFIG']['security']['lock_demo_accounts'] = true;
$GLOBALS['APP_CONFIG']['app']['env'] = 'development';
check('Development (XAMPP): tài khoản demo sửa được để thử chức năng', demo_account_locked($demoUser) === false);
$GLOBALS['APP_CONFIG']['app']['env'] = 'production';
db_exec($pdo, 'UPDATE users SET password_hash = ? WHERE id = ?', [password_hash('MatKhauRieng#1', PASSWORD_DEFAULT), $buyerUserId]);
check('Tài khoản không dùng mật khẩu demo thì không bị khóa', demo_account_locked(auth_load_user($pdo, $buyerUserId)) === false);
$GLOBALS['APP_CONFIG']['app']['env'] = $envBefore;

// ======================================================================
section('8. Kiểm tra ảnh tải lên (mục 9.2)');
$tmpDir = sys_get_temp_dir();
$makeImage = static function (string $type, int $w, int $h) use ($tmpDir): string {
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 30, 90, 58));
    $path = $tmpDir . '/vuaso-test-' . bin2hex(random_bytes(4)) . '.' . $type;
    $type === 'png' ? imagepng($img, $path) : ($type === 'webp' ? imagewebp($img, $path) : imagejpeg($img, $path));
    return $path;
};
$fileOf = static function (string $path, ?string $name = null): array {
    return ['name' => $name ?? basename($path), 'type' => 'image/jpeg', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)];
};
$opts = ['check_uploaded' => false, 'max_dim' => 400];
if (function_exists('imagecreatetruecolor')) {
    $okTypes = [];
    foreach (['jpg', 'png', 'webp'] as $t) {
        if ($t === 'webp' && !function_exists('imagewebp')) {
            continue;
        }
        $saved = upload_image($fileOf($makeImage($t, 900, 600)), 'kiem-thu', $opts);
        $uploaded[] = $saved;
        $size = getimagesize(APP_ROOT . '/' . $saved);
        $okTypes[] = preg_match('#^uploads/kiem-thu/[a-f0-9]{32}\.(jpg|png|webp)$#', $saved) && $size[0] === 400 && $size[1] === 267;
    }
    check('Nhận JPG, PNG, WEBP; tên file ngẫu nhiên; thu về cạnh dài 400 px', $okTypes !== [] && !in_array(false, $okTypes, true));

    // Ảnh JPG 600x300 có EXIF: hướng xoay 6 (xoay 90 độ) và vị trí GPS, như ảnh chụp điện thoại
    $exifJpeg = static function (string $path): void {
        $le = static fn(string $f, ...$v): string => pack($f, ...$v);
        $tiff = 'II' . $le('v', 42) . $le('V', 8);
        // IFD0: Orientation = 6, con trỏ tới GPS IFD (ở offset 38)
        $tiff .= $le('v', 2) . $le('vvVv', 0x0112, 3, 1, 6) . $le('v', 0) . $le('vvVV', 0x8825, 4, 1, 38) . $le('V', 0);
        // GPS IFD: GPSLatitudeRef = "N", GPSLatitude = 10/1, 46/1, 30/1 (số hữu tỉ ở offset 68)
        $tiff .= $le('v', 2) . $le('vvV', 0x0001, 2, 2) . "N\0\0\0" . $le('vvVV', 0x0002, 5, 3, 68) . $le('V', 0);
        $tiff .= $le('VVVVVV', 10, 1, 46, 1, 30, 1);
        $app1 = "Exif\0\0" . $tiff;
        $jpg = (string)file_get_contents($path);
        file_put_contents($path, substr($jpg, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpg, 2));
    };
    $src = $makeImage('jpg', 600, 300);
    $exifJpeg($src);
    $srcExif = function_exists('exif_read_data') ? @exif_read_data($src) : false;
    check('Ảnh thử có EXIF hướng xoay và GPS trước khi tải lên', !function_exists('exif_read_data') || (is_array($srcExif) && (int)($srcExif['Orientation'] ?? 0) === 6 && isset($srcExif['GPSLatitude'])));
    $saved = upload_image($fileOf($src), 'kiem-thu', $opts);
    $uploaded[] = $saved;
    $out = (string)file_get_contents(APP_ROOT . '/' . $saved);
    $outExif = function_exists('exif_read_data') ? @exif_read_data(APP_ROOT . '/' . $saved) : false;
    check('Ảnh lưu lại không còn khối EXIF, không còn vị trí GPS', !str_contains($out, "Exif\0\0") && !(is_array($outExif) && isset($outExif['GPSLatitude'])));
    $size = getimagesize(APP_ROOT . '/' . $saved);
    check('Ảnh được thu nhỏ rồi xoay đúng chiều theo EXIF (600x300 thành 200x400)', !function_exists('exif_read_data') || ($size[0] === 200 && $size[1] === 400), $size[0] . 'x' . $size[1]);
    @unlink($src);

    // Máy chủ ít bộ nhớ (memory_limit 24M): ảnh 3000x3000 bị từ chối, không lưu nguyên file gốc
    $huge = $makeImage('jpg', 3000, 3000);
    $before = glob(APP_ROOT . '/uploads/kiem-thu/*') ?: [];
    $oldLimit = (string)ini_get('memory_limit');
    ini_set('memory_limit', '24M');
    $err = biz_error(static fn() => upload_image($fileOf($huge), 'kiem-thu', $opts));
    ini_set('memory_limit', $oldLimit);
    $after = glob(APP_ROOT . '/uploads/kiem-thu/*') ?: [];
    check('Không đủ bộ nhớ để vẽ lại ảnh thì từ chối, không lưu file nào', str_contains((string)$err, 'độ phân giải quá lớn để máy chủ xử lý') && count($after) === count($before), (string)$err);
    @unlink($huge);
} else {
    check('Máy này thiếu GD nên bỏ qua phần tạo ảnh thử', true);
}
$php = $tmpDir . '/vuaso-test-' . bin2hex(random_bytes(4)) . '.jpg';
file_put_contents($php, "<?php echo 'hacked'; ?>");
check('File PHP đổi đuôi .jpg bị từ chối', biz_error(static fn() => upload_image($fileOf($php, 'anh.jpg'), 'kiem-thu', $opts)) === 'Chỉ nhận ảnh JPG, PNG hoặc WEBP.');
$gif = $tmpDir . '/vuaso-test-' . bin2hex(random_bytes(4)) . '.gif';
file_put_contents($gif, base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw=='));
check('Ảnh GIF (ngoài danh sách cho phép) bị từ chối', biz_error(static fn() => upload_image($fileOf($gif), 'kiem-thu', $opts)) !== null);
$big = $tmpDir . '/vuaso-test-' . bin2hex(random_bytes(4)) . '.jpg';
file_put_contents($big, str_repeat('x', 2 * 1024 * 1024 + 1));
check('File trên 2 MB bị từ chối', str_contains((string)biz_error(static fn() => upload_image($fileOf($big), 'kiem-thu', $opts)), '2 MB'));
check('Lỗi tải lên của PHP (UPLOAD_ERR_INI_SIZE) được báo rõ', str_contains((string)biz_error(static fn() => upload_image(['error' => UPLOAD_ERR_INI_SIZE], 'kiem-thu', $opts)), 'dung lượng'));
check('File không qua HTTP upload (is_uploaded_file) bị từ chối', biz_error(static fn() => upload_image($fileOf($php), 'kiem-thu')) === 'File tải lên không hợp lệ.');
$victim = APP_ROOT . '/config/config.php';
upload_delete('uploads/../config/config.php');
check('upload_delete() không xóa được file ngoài uploads', is_file($victim));
foreach ([$php, $gif, $big] as $f) {
    @unlink($f);
}

// ======================================================================
section('9. Bộ tách câu lệnh SQL của trình cài đặt');
$sample = "-- chú thích; có dấu chấm phẩy\nINSERT INTO t VALUES ('a;b', \"c;d\", 'it''s', 'x\\'y');\n/* khối; chú thích */ SELECT 1;\n# dòng chú thích;\nUPDATE `bảng;lạ` SET a = 1";
$split = sql_split($sample);
check('Tách đúng 3 câu, không cắt trong chuỗi hay chú thích', count($split) === 3 && str_contains($split[0], "'a;b'") && str_contains($split[0], "'x\\'y'") && $split[2] === 'UPDATE `bảng;lạ` SET a = 1');
$counts = array_map(static fn(string $f) => count(sql_split((string)file_get_contents(APP_ROOT . "/database/$f"))), ['database.sql', 'init.sql', 'seed.sql']);
$creates = count(array_filter(sql_split((string)file_get_contents(APP_ROOT . '/database/database.sql')), static fn(string $s) => str_starts_with($s, 'CREATE TABLE')));
check('database.sql tách ra đủ 32 câu CREATE TABLE', $creates === 32, (string)$creates);
echo '        Số câu lệnh: database.sql ' . $counts[0] . ', init.sql ' . $counts[1] . ', seed.sql ' . $counts[2] . PHP_EOL;

echo PHP_EOL . "Kết quả: $pass PASS, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
