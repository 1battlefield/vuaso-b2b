<?php
/**
 * File: includes/layout/error.php
 * Trang lỗi độc lập: không gọi database, không đọc phiên, để vẫn hiện được khi database hỏng
 * hoặc website chưa cài đặt. Biến $error do render_error_page() (includes/app.php) truyền vào.
 */
declare(strict_types=1);

if (!defined('APP_ROOT') || !isset($error)) {
    http_response_code(403);
    exit;
}
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title><?= e($error['title']) ?> – <?= e(config('app.name', 'VựaSố')) ?></title>
  <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<header class="site-header">
  <nav class="navbar" aria-label="Điều hướng chính">
    <div class="container">
      <a class="brand" href="<?= e(url('index.php')) ?>">
        <img src="<?= e(asset('images/logo.svg')) ?>" alt="" width="34" height="34">
        <span><?= e(config('app.name', 'VựaSố')) ?></span>
      </a>
    </div>
  </nav>
</header>
<main id="main">
  <div class="container error-page">
    <div class="row">
      <div class="col-lg-8">
        <p class="error-code mb-2">Mã lỗi <?= e($error['status']) ?></p>
        <h1 class="mb-3"><?= e($error['title']) ?></h1>
        <p class="lead"><?= e($error['message']) ?></p>
        <div class="d-flex flex-wrap gap-2 mt-4">
          <a class="btn btn-primary" href="<?= e(url('index.php')) ?>">Về trang chủ</a>
          <?php if (!empty($error['install'])): ?>
            <a class="btn btn-outline-primary" href="<?= e(url('install/index.php')) ?>">Mở trình cài đặt</a>
          <?php endif; ?>
        </div>
        <?php if (!empty($error['detail'])): ?>
          <p class="mt-4 mb-2 small text-body-secondary">Chi tiết (chỉ hiện ở chế độ development):</p>
          <pre class="error-detail"><?= e($error['detail']) ?></pre>
        <?php endif; ?>
      </div>
    </div>
  </div>
</main>
</body>
</html>
