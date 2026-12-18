<?php
/**
 * File: install/index.php
 *
 * Trình cài đặt chạy trên trình duyệt, để đưa website lên hosting mà không phải dùng phpMyAdmin
 * hay sửa file bằng tay:
 *   1. Kiểm tra máy chủ: PHP 8.0+, PDO MySQL, quyền ghi thư mục.
 *      Trang tạo một mã cài đặt ngẫu nhiên trong storage/install-code.txt (thư mục bị chặn truy cập
 *      qua web); chỉ người mở được file trên hosting mới biết mã, nên người lạ không cài được dù
 *      tìm ra trang này trước chủ website.
 *   2. Nhận thông tin database của hosting, kết nối thử, kiểm tra phiên bản
 *      (MariaDB 10.4+ hoặc MySQL 8.0.16+).
 *   3. Nạp database/database.sql, init.sql và (tùy chọn) seed.sql.
 *   4. Đặt email và mật khẩu mới cho tài khoản Admin. Mật khẩu demo không dùng được; trên hosting
 *      cũng không dùng được email admin@vuaso.vn đã công bố, để người khác không đoán được tài khoản Admin.
 *   5. Ghi config/config.local.php và storage/installed.lock rồi tự khóa.
 *
 * Đã có config.local.php hoặc installed.lock thì trang này từ chối chạy. Muốn cài lại: xóa hai
 * file đó. Sau khi cài xong nên xóa cả thư mục install/ trên hosting.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
require APP_ROOT . '/includes/sql-import.php';

const INSTALL_TABLES = [
    'roles', 'provinces', 'users', 'suppliers', 'buyers', 'buyer_addresses', 'categories', 'products',
    'product_images', 'bulk_prices', 'surplus_products', 'seasonal_supplies', 'rfqs', 'rfq_items',
    'rfq_suppliers', 'quotations', 'negotiation_histories', 'quotation_items', 'carts', 'cart_items',
    'orders', 'order_details', 'order_status_histories', 'payments', 'invoices', 'reviews', 'comments',
    'notifications', 'favorites', 'messages', 'activity_logs', 'site_contents',
];
const INSTALL_CHECKS = 34;

$lockFile   = APP_ROOT . '/storage/installed.lock';
$configFile = APP_ROOT . '/config/config.local.php';
$codeFile   = APP_ROOT . '/storage/install-code.txt';
$sqlFiles   = [
    'database' => APP_ROOT . '/database/database.sql',
    'init'     => APP_ROOT . '/database/init.sql',
    'seed'     => APP_ROOT . '/database/seed.sql',
];
$isLocal = in_array(strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''))), ['localhost', '127.0.0.1', '[::1]'], true);

/** Lời khuyên theo mã lỗi kết nối MySQL thường gặp. */
function install_connection_hint(PDOException $e, string $host, string $name): string
{
    $code = (int)($e->errorInfo[1] ?? 0);
    if ($code === 0 && preg_match('/\[(\d{4})\]/', $e->getMessage(), $m)) {
        $code = (int)$m[1];
    }
    switch ($code) {
        case 1045:
            return 'Sai tên đăng nhập hoặc mật khẩu database. Kiểm tra lại ở trang quản lý MySQL của hosting.';
        case 1044:
            return "Tài khoản database không có quyền trên database \"$name\".";
        case 1049:
            return "Database \"$name\" chưa tồn tại. Hãy tạo database trong bảng điều khiển hosting (XAMPP: phpMyAdmin > New) rồi thử lại.";
        case 2002:
        case 2003:
        case 2005:
        case 2006:
            return "Không kết nối được máy chủ database \"$host\". Trên InfinityFree, MySQL Hostname có dạng sqlXXX.infinityfree.com "
                . '(không phải localhost); trên XAMPP, hãy Start MySQL trong XAMPP Control Panel.';
    }
    return 'Không kết nối được database: ' . $e->getMessage();
}

/** Mã cài đặt chỉ so phần chữ và số, không phân biệt hoa thường: "k7qp 3mxd" khớp "K7QP-3MXD". */
function install_code_normalize(string $code): string
{
    return strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $code));
}

$locked = is_file($lockFile) || is_file($configFile);
$step = $locked ? 'locked' : 'form';

// Mã cài đặt: tạo một lần, lưu trong storage/ (bị .htaccess chặn đọc qua web)
$installCode = null;
if (!$locked) {
    if (!is_file($codeFile)) {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';      // bỏ 0, O, 1, I cho dễ đọc
        $raw = '';
        for ($i = 0; $i < 8; $i++) {
            $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        if (@file_put_contents($codeFile, substr($raw, 0, 4) . '-' . substr($raw, 4) . PHP_EOL, LOCK_EX) !== false) {
            @chmod($codeFile, 0640);
        }
    }
    if (is_file($codeFile)) {
        $installCode = install_code_normalize((string)@file_get_contents($codeFile));
    }
}
$errors = [];
$result = null;
$manualConfig = null;

$checks = [
    ['PHP 8.0 trở lên', version_compare(PHP_VERSION, '8.0.0', '>='), 'Đang chạy PHP ' . PHP_VERSION, true],
    ['Tiện ích PDO MySQL', extension_loaded('pdo_mysql'), 'Dùng để kết nối database', true],
    ['Đủ 3 file trong thư mục database/', is_file($sqlFiles['database']) && is_file($sqlFiles['init']) && is_file($sqlFiles['seed']), 'database.sql, init.sql, seed.sql', true],
    ['Tiện ích fileinfo', extension_loaded('fileinfo'), 'Kiểm tra kiểu ảnh tải lên', false],
    ['Tiện ích GD', extension_loaded('gd'), 'Bắt buộc để nhận ảnh tải lên: ảnh luôn được vẽ lại để xóa dữ liệu ẩn như vị trí GPS', false],
    ['Tiện ích mbstring', extension_loaded('mbstring'), 'Xử lý chuỗi tiếng Việt (có cách dự phòng nếu thiếu)', false],
    ['Ghi được thư mục config/', is_writable(APP_ROOT . '/config'), 'Không ghi được thì trang sẽ hiện nội dung file để bạn tự tạo', false],
    ['Ghi được thư mục storage/', is_writable(APP_ROOT . '/storage'), 'Lưu mã cài đặt, nhật ký lỗi, phiên đăng nhập', false],
    ['Ghi được thư mục uploads/', is_writable(APP_ROOT . '/uploads'), 'Lưu ảnh đại diện, ảnh nông sản', false],
];
$blocking = array_filter($checks, static function (array $c): bool {
    return $c[3] && !$c[1];
});

$old = [
    'db_host'     => $isLocal ? '127.0.0.1' : '',
    'db_port'     => '3306',
    'db_name'     => $isLocal ? 'agri_b2b' : '',
    'db_user'     => $isLocal ? 'root' : '',
    'env'         => $isLocal ? 'development' : 'production',
    'force_https' => is_https() ? '1' : '',
    'seed'        => '1',
    'admin_email' => $isLocal ? 'admin@vuaso.vn' : '',
    'admin_name'  => 'Quản trị VựaSố',
    'overwrite'   => '',
];

if (!$locked && is_post()) {
    csrf_verify();
    foreach (array_keys($old) as $k) {
        $old[$k] = input($k);
    }
    $v = new Validator($_POST);
    $v->field('install_code', 'mã cài đặt', 'required|max:40')
      ->field('db_host', 'máy chủ database', 'required|max:255')
      ->field('db_port', 'cổng', 'required|int|gte:1|lte:65535')
      ->field('db_name', 'tên database', 'required|max:64')
      ->field('db_user', 'tên đăng nhập database', 'required|max:80')
      ->field('db_pass', 'mật khẩu database', 'raw|max:255')
      ->field('env', 'chế độ chạy', 'required|in:production,development')
      ->field('admin_email', 'email Admin', 'required|email|max:191')
      ->field('admin_name', 'họ tên Admin', 'required|person_name|between:2,100')
      ->field('admin_password', 'mật khẩu Admin', 'required|raw|password')
      ->field('admin_password_confirmation', 'mật khẩu Admin nhập lại', 'required|raw|same:admin_password');
    $d = $v->data();
    if ($installCode === null || strlen($installCode) < 8) {
        $v->addError('install_code', 'Chưa đọc được mã cài đặt. Tạo file storage/install-code.txt chứa một mã tự chọn (ít nhất 8 chữ và số) rồi nhập đúng mã đó.');
    } elseif (isset($d['install_code']) && !hash_equals($installCode, install_code_normalize($d['install_code']))) {
        $v->addError('install_code', 'Mã cài đặt không đúng. Mở file storage/install-code.txt trên hosting để xem mã.');
    }
    if (!$isLocal && isset($d['admin_email']) && $d['admin_email'] === 'admin@vuaso.vn') {
        $v->addError('admin_email', 'Email admin@vuaso.vn đã công bố trong tài liệu. Trên hosting hãy dùng email riêng để người khác không đoán được tài khoản Admin.');
    }
    if (isset($d['db_host']) && !preg_match('/^[A-Za-z0-9.\-_:\[\]]+$/', $d['db_host'])) {
        $v->addError('db_host', 'Máy chủ database chỉ gồm chữ, số, dấu chấm, gạch ngang, ví dụ sql123.infinityfree.com.');
    }
    if (isset($d['db_name']) && !preg_match('/^[A-Za-z0-9_$\-]+$/', $d['db_name'])) {
        $v->addError('db_name', 'Tên database chỉ gồm chữ, số, gạch dưới.');
    }
    if (isset($d['admin_password']) && hash_equals((string)config('security.demo_password', ''), $d['admin_password'])) {
        $v->addError('admin_password', 'Không dùng lại mật khẩu demo đã công bố trong tài liệu.');
    }
    if ($blocking) {
        $v->addError('form', 'Máy chủ chưa đáp ứng các yêu cầu bắt buộc ở bảng kiểm tra.');
    }

    $pdo = null;
    if (!$v->fails()) {                                // chỉ kết nối database khi mã cài đặt đã đúng
        $dbConfig = ['host' => $d['db_host'], 'port' => (int)$d['db_port'], 'name' => $d['db_name'], 'user' => $d['db_user'], 'pass' => (string)$d['db_pass']];
        try {
            $pdo = db_connect($dbConfig);
        } catch (DbUnavailable $e) {
            $v->addError('form', $e->getMessage());
        } catch (PDOException $e) {
            $v->addError('form', install_connection_hint($e, $d['db_host'], $d['db_name']));
        }
    }

    if ($pdo !== null && !$v->fails()) {
        $placeholders = implode(',', array_fill(0, count(INSTALL_TABLES), '?'));
        $existing = array_column(db_all(
            $pdo,
            "SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ($placeholders)",
            INSTALL_TABLES
        ), 't');
        if ($existing && $old['overwrite'] !== '1') {
            $v->addError('overwrite', 'Database đã có ' . count($existing) . ' bảng trùng tên với VựaSố (' . implode(', ', array_slice($existing, 0, 6))
                . (count($existing) > 6 ? '…' : '') . '). Đánh dấu ô xóa bảng cũ nếu muốn cài lại từ đầu, hoặc dùng database trống.');
        }
    }

    if ($pdo !== null && !$v->fails()) {
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
        try {
            $ran = 0;
            $ran += sql_import_file($pdo, $sqlFiles['database']);
            $ran += sql_import_file($pdo, $sqlFiles['init']);
            $withSeed = $old['seed'] === '1';
            if ($withSeed) {
                $ran += sql_import_file($pdo, $sqlFiles['seed']);
            }
            $pdo->exec("SET time_zone = '+07:00', sql_mode = '" . DB_SQL_MODE . "'");

            $adminId = (int)db_one($pdo, "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'admin' ORDER BY u.id LIMIT 1");
            try {
                db_exec(
                    $pdo,
                    'UPDATE users SET email = ?, full_name = ?, password_hash = ?, failed_login_count = 0, login_locked_until = NULL WHERE id = ?',
                    [$d['admin_email'], $d['admin_name'], password_hash($d['admin_password'], PASSWORD_DEFAULT), $adminId]
                );
            } catch (PDOException $e) {
                if (db_is_duplicate($e)) {
                    throw new RuntimeException('Email Admin trùng với một tài khoản demo. Chọn email khác, đánh dấu ô xóa bảng cũ rồi cài lại.');
                }
                throw $e;
            }
            activity_log($pdo, $adminId, 'system.install', null, null, 'Cài đặt website' . ($withSeed ? ', có dữ liệu demo' : ', không có dữ liệu demo'));

            $tables = (int)db_one($pdo, "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ($placeholders)", INSTALL_TABLES);
            $checksCount = (int)db_one($pdo, 'SELECT COUNT(*) FROM information_schema.check_constraints WHERE constraint_schema = DATABASE()');
            $server = db_version_check((string)$pdo->getAttribute(PDO::ATTR_SERVER_VERSION));

            $local = [
                'app' => ['env' => $d['env'], 'base_url' => '', 'force_https' => $old['force_https'] === '1'],
                'db'  => $dbConfig,
            ];
            // Dòng khai báo proxy để sẵn (đang tắt): trang quản trị sẽ báo khi cần bật. Chỉ điền địa chỉ phát hiện được
            // khi kết nối đến từ địa chỉ nội bộ hoặc Cloudflare; header kèm địa chỉ công khai có thể do mạng của người cài thêm
            $proxyDetected = proxy_warning_level() === 'strong';
            $proxyHintValue = $proxyDetected ? trusted_proxy_hint() : 'cloudflare';
            $export = var_export($local, true);
            $export = substr($export, 0, (int)strrpos($export, ')'))
                . "  // Chỉ bật dòng dưới khi dòng IP trên trang quản trị khác IP thật của bạn (website đứng sau proxy: Cloudflare,\n"
                . "  // proxy của hosting). IP đúng mà trang vẫn nhắc về header proxy thì header do mạng của bạn thêm: không bật.\n"
                . "  // Khi cần bật: bỏ hai dấu // ở đầu dòng dưới và điền giá trị trang quản trị gợi ý.\n"
                . "  // 'security' => ['trusted_proxies' => [" . var_export($proxyHintValue, true) . "]],\n)";
            $php = "<?php\n"
                . "/**\n * File: config/config.local.php\n * Tạo bởi trình cài đặt VựaSố lúc " . date('H:i d/m/Y') . ".\n"
                . " * Chứa mật khẩu database: không chia sẻ, không đưa lên GitHub. Xóa file này để chạy lại install/.\n */\n"
                . 'return ' . $export . ";\n";
            if (@file_put_contents($configFile, $php, LOCK_EX) === false) {
                $manualConfig = $php;
            } else {
                @chmod($configFile, 0640);
            }
            @file_put_contents($lockFile, 'Cài đặt lúc ' . date('c') . PHP_EOL, LOCK_EX);
            @unlink($codeFile);

            $result = [
                'server'  => $server['message'],
                'tables'  => $tables,
                'checks'  => $checksCount,
                'ran'     => $ran,
                'seed'    => $withSeed,
                'email'   => $d['admin_email'],
                'https'   => $old['force_https'] === '1',
                'proxy'   => $proxyDetected ? $proxyHintValue : null,
            ];
            $step = 'done';
        } catch (RuntimeException $e) {
            $v->addError('form', 'Cài đặt dừng lại: ' . $e->getMessage());
        }
    }
    $errors = $v->errors();
}

$detectedUrl = rtrim(absolute_url(''), '/');
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>Cài đặt VựaSố</title>
  <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<header class="site-header">
  <nav class="navbar" aria-label="Điều hướng chính">
    <div class="container">
      <span class="brand"><img src="<?= e(asset('images/logo.svg')) ?>" alt="" width="34" height="34"><span>VựaSố</span></span>
      <span class="text-body-secondary small">Trình cài đặt</span>
    </div>
  </nav>
</header>
<main id="main">
  <div class="container py-4 py-lg-5">
    <div class="row justify-content-center">
      <div class="col-lg-9 col-xl-8">

<?php if ($step === 'locked'): ?>
        <div class="auth-card">
          <h1 class="h2">Website đã được cài đặt</h1>
          <p>Trình cài đặt đã tự khóa để không ai cài đè lên dữ liệu đang có.</p>
          <ul class="text-body-secondary">
            <li>Nên xóa thư mục <code>install/</code> trên hosting.</li>
            <li>Muốn cài lại từ đầu: xóa <code>config/config.local.php</code> và <code>storage/installed.lock</code> rồi mở lại trang này.</li>
          </ul>
          <a class="btn btn-primary" href="<?= e(url('index.php')) ?>">Về trang chủ</a>
        </div>

<?php elseif ($step === 'done'): ?>
        <div class="auth-card">
          <h1 class="h2">Cài đặt xong</h1>
          <p class="lead">Website đã sẵn sàng tại <a href="<?= e(url('index.php')) ?>"><?= e($detectedUrl) ?></a>.</p>
          <dl class="info-list mb-4">
            <dt>Máy chủ database</dt><dd><?= e($result['server']) ?></dd>
            <dt>Bảng đã tạo</dt><dd><?= e($result['tables']) ?>/32, ràng buộc CHECK <?= e($result['checks']) ?>/<?= e(INSTALL_CHECKS) ?></dd>
            <dt>Câu lệnh SQL đã chạy</dt><dd><?= e(number_vn((float)$result['ran'])) ?></dd>
            <dt>Dữ liệu demo</dt><dd><?= $result['seed'] ? 'Đã nạp' : 'Không nạp' ?></dd>
            <dt>Tài khoản Admin</dt><dd><?= e($result['email']) ?> với mật khẩu bạn vừa đặt</dd>
          </dl>
          <?php if ($result['tables'] !== 32 || $result['checks'] !== INSTALL_CHECKS): ?>
            <div class="alert alert-warning">Số bảng hoặc ràng buộc CHECK chưa đủ. Hãy chạy lại trình cài đặt với ô xóa bảng cũ.</div>
          <?php endif; ?>
          <?php if ($result['proxy'] !== null): ?>
            <div class="alert alert-warning">Máy chủ nhận kết nối qua một proxy (<?= e($result['proxy'] === 'cloudflare' ? 'Cloudflare' : $result['proxy']) ?>).
              Mở <code>config/config.local.php</code>, bỏ hai dấu <code>//</code> ở dòng <code>'security' =&gt; ...</code> đã ghi sẵn cuối file,
              để website ghi đúng địa chỉ IP của từng người dùng và chặn đăng nhập theo IP không chặn nhầm người khác.
              Sau đó mở trang quản trị: dòng IP ở khung Hoạt động gần đây phải là IP thật của bạn.</div>
          <?php endif; ?>
          <?php if (is_file($codeFile)): ?>
            <div class="alert alert-warning">Không xóa được file <code>storage/install-code.txt</code> (thư mục storage/ không cho ghi).
              Trình cài đặt đã khóa nên mã không còn dùng được, nhưng nên xóa file này trong File Manager.</div>
          <?php endif; ?>
          <?php if ($manualConfig !== null): ?>
            <div class="alert alert-warning">
              Máy chủ không cho ghi thư mục <code>config/</code>. Hãy tạo file <code>config/config.local.php</code> bằng File Manager
              với đúng nội dung dưới đây, rồi mở trang chủ.
            </div>
            <textarea class="form-control font-monospace mb-4" rows="14" readonly aria-label="Nội dung config.local.php"><?= e($manualConfig) ?></textarea>
          <?php endif; ?>
          <?php if ($result['seed']): ?>
            <p class="mb-2">Tài khoản demo dùng chung mật khẩu <code><?= e((string)config('security.demo_password')) ?></code> (Admin đã đổi sang mật khẩu mới):</p>
            <ul class="small text-body-secondary">
              <li>Nhà cung cấp: dongduong@vuaso.vn, hamthuan@vuaso.vn; chờ duyệt: caphekrongpac@vuaso.vn</li>
              <li>Doanh nghiệp thu mua: bepviet@vuaso.vn, xanhmart@vuaso.vn; bị khóa: phoco@vuaso.vn</li>
            </ul>
          <?php endif; ?>
          <div class="status-callout is-danger my-4">
            Việc cuối cùng: xóa thư mục <code>install/</code> trong File Manager của hosting. Trang này đã tự khóa nên không cài đè được nữa.
          </div>
          <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-primary" href="<?= e(url('auth/login.php')) ?>">Đăng nhập Admin</a>
            <a class="btn btn-outline-primary" href="<?= e(url('index.php')) ?>">Mở trang chủ</a>
          </div>
        </div>

<?php else: ?>
        <div class="auth-card">
          <h1 class="h2">Cài đặt VựaSố</h1>
          <p class="text-body-secondary">Nạp cơ sở dữ liệu, đặt mật khẩu Admin và lưu cấu hình cho
            <strong><?= e($detectedUrl) ?></strong>. Chạy một lần, ngay sau khi tải mã nguồn lên hosting.</p>

          <h2 class="form-section-title mt-4">Kiểm tra máy chủ</h2>
          <ul class="list-unstyled mb-0">
            <?php foreach ($checks as [$label, $ok, $note, $required]): ?>
              <li class="d-flex gap-2 mb-2">
                <i class="bi <?= $ok ? 'bi-check-circle-fill text-success' : ($required ? 'bi-x-circle-fill text-danger' : 'bi-exclamation-circle-fill text-warning') ?>" aria-hidden="true"></i>
                <span><strong><?= e($label) ?>:</strong> <?= $ok ? 'đạt' : ($required ? 'chưa đạt (bắt buộc)' : 'chưa đạt') ?>. <span class="text-body-secondary"><?= e($note) ?></span></span>
              </li>
            <?php endforeach; ?>
          </ul>

          <?php if (isset($errors['form'])): ?>
            <div class="alert alert-danger mt-4" role="alert"><?= e($errors['form']) ?></div>
          <?php elseif ($errors): ?>
            <div class="alert alert-danger mt-4" role="alert">Vui lòng kiểm tra lại các ô được đánh dấu.</div>
          <?php endif; ?>

          <form method="post" action="<?= e(url('install/index.php')) ?>" novalidate>
            <?= csrf_field() ?>
            <h2 class="form-section-title">Mã cài đặt</h2>
            <p class="form-text mt-0 mb-3">Mã nằm trong file <code>storage/install-code.txt</code> của website: trên hosting mở bằng File Manager
              hoặc FileZilla, trên XAMPP mở trong thư mục <code>htdocs/agri-b2b/storage</code>. Mã giúp chắc chắn người cài là chủ website;
              file bị chặn đọc qua trình duyệt.
              <?php if ($installCode === null): ?>
                <strong>Chưa tạo được file này vì thư mục storage/ không cho ghi:</strong> hãy tự tạo file với một mã tự chọn (ít nhất 8 chữ và số).
              <?php endif; ?></p>
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label" for="install_code">Mã cài đặt</label>
                <input class="form-control<?= is_invalid($errors, 'install_code') ?>" id="install_code" name="install_code"
                       value="<?= e(input('install_code')) ?>" autocomplete="off" placeholder="XXXX-XXXX" required>
                <?= field_error($errors, 'install_code') ?>
              </div>
            </div>

            <h2 class="form-section-title">Database</h2>
            <p class="form-text mt-0 mb-3">Lấy ở trang quản lý MySQL của hosting. InfinityFree: MySQL Hostname dạng <code>sqlXXX.infinityfree.com</code>,
              tên database và user bắt đầu bằng <code>if0_</code>. XAMPP: 127.0.0.1, user root, mật khẩu trống, tạo trước database <code>agri_b2b</code>.</p>
            <div class="row g-3">
              <div class="col-md-8">
                <label class="form-label" for="db_host">Máy chủ (MySQL Hostname)</label>
                <input class="form-control<?= is_invalid($errors, 'db_host') ?>" id="db_host" name="db_host" value="<?= e($old['db_host']) ?>" placeholder="sql123.infinityfree.com" required>
                <?= field_error($errors, 'db_host') ?>
              </div>
              <div class="col-md-4">
                <label class="form-label" for="db_port">Cổng</label>
                <input class="form-control<?= is_invalid($errors, 'db_port') ?>" id="db_port" name="db_port" value="<?= e($old['db_port']) ?>" inputmode="numeric" required>
                <?= field_error($errors, 'db_port') ?>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="db_name">Tên database</label>
                <input class="form-control<?= is_invalid($errors, 'db_name') ?>" id="db_name" name="db_name" value="<?= e($old['db_name']) ?>" placeholder="if0_12345678_agri_b2b" required>
                <?= field_error($errors, 'db_name') ?>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="db_user">Tên đăng nhập database</label>
                <input class="form-control<?= is_invalid($errors, 'db_user') ?>" id="db_user" name="db_user" value="<?= e($old['db_user']) ?>" placeholder="if0_12345678" autocomplete="off" required>
                <?= field_error($errors, 'db_user') ?>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="db_pass">Mật khẩu database</label>
                <input class="form-control<?= is_invalid($errors, 'db_pass') ?>" type="password" id="db_pass" name="db_pass" autocomplete="off">
                <?= field_error($errors, 'db_pass') ?>
              </div>
              <div class="col-12">
                <div class="form-check">
                  <input class="form-check-input<?= is_invalid($errors, 'overwrite') ?>" type="checkbox" id="overwrite" name="overwrite" value="1"<?= checked($old['overwrite'] === '1') ?>>
                  <label class="form-check-label" for="overwrite">Xóa các bảng VựaSố đã có trong database này (chỉ khi cài lại)</label>
                  <?= field_error($errors, 'overwrite') ?>
                </div>
              </div>
            </div>

            <h2 class="form-section-title">Tài khoản Admin</h2>
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label" for="admin_email">Email đăng nhập</label>
                <input class="form-control<?= is_invalid($errors, 'admin_email') ?>" type="email" id="admin_email" name="admin_email" value="<?= e($old['admin_email']) ?>" required>
                <?= field_error($errors, 'admin_email') ?>
                <div class="form-text">Trên hosting dùng email riêng, không dùng admin@vuaso.vn đã công bố.</div>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="admin_name">Họ tên</label>
                <input class="form-control<?= is_invalid($errors, 'admin_name') ?>" id="admin_name" name="admin_name" value="<?= e($old['admin_name']) ?>" required>
                <?= field_error($errors, 'admin_name') ?>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="admin_password">Mật khẩu mới</label>
                <input class="form-control<?= is_invalid($errors, 'admin_password') ?>" type="password" id="admin_password" name="admin_password" minlength="8" autocomplete="new-password" required>
                <?= field_error($errors, 'admin_password') ?>
                <div class="form-text">Ít nhất 8 ký tự, khác mật khẩu demo.</div>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="admin_password_confirmation">Nhập lại mật khẩu</label>
                <input class="form-control<?= is_invalid($errors, 'admin_password_confirmation') ?>" type="password" id="admin_password_confirmation" name="admin_password_confirmation" autocomplete="new-password" required>
                <?= field_error($errors, 'admin_password_confirmation') ?>
              </div>
            </div>

            <h2 class="form-section-title">Tùy chọn</h2>
            <div class="form-check mb-2">
              <input class="form-check-input" type="checkbox" id="seed" name="seed" value="1"<?= checked($old['seed'] === '1') ?>>
              <label class="form-check-label" for="seed">Nạp dữ liệu demo (seed.sql): nhà cung cấp, doanh nghiệp, nông sản, đơn hàng, RFQ để chấm bài</label>
            </div>
            <div class="form-check mb-2">
              <input class="form-check-input" type="checkbox" id="force_https" name="force_https" value="1"<?= checked($old['force_https'] === '1') ?>>
              <label class="form-check-label" for="force_https">Luôn chuyển sang https (chỉ chọn khi địa chỉ https:// của website đã mở được)</label>
            </div>
            <fieldset class="mt-3">
              <legend class="form-label fs-6">Chế độ chạy</legend>
              <div class="form-check">
                <input class="form-check-input" type="radio" id="env_prod" name="env" value="production"<?= checked($old['env'] !== 'development') ?>>
                <label class="form-check-label" for="env_prod">Production: ẩn chi tiết lỗi với người xem (dùng trên hosting)</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="radio" id="env_dev" name="env" value="development"<?= checked($old['env'] === 'development') ?>>
                <label class="form-check-label" for="env_dev">Development: hiện lỗi chi tiết (chỉ dùng trên máy cá nhân)</label>
              </div>
            </fieldset>

            <button class="btn btn-primary btn-lg mt-4" type="submit"<?= $blocking ? ' disabled' : '' ?>>Cài đặt</button>
          </form>
        </div>
<?php endif; ?>

      </div>
    </div>
  </div>
</main>
</body>
</html>
