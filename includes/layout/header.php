<?php
/**
 * File: includes/layout/header.php
 *
 * Phần đầu chung của mọi trang. Trang gọi:
 *   $page_title  = 'Đăng nhập';            // tiêu đề trên tab trình duyệt
 *   $page_layout = 'site' | 'auth' | 'app'; // 'app' hiện thêm menu theo vai trò
 *   require APP_ROOT . '/includes/layout/header.php';
 * Mọi link, ảnh, CSS, JS đều tạo bằng url()/asset() nên đúng cả ở localhost lẫn tên miền.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

$layout   = $page_layout ?? 'site';
$appName  = (string)config('app.name', 'VựaSố');
$docTitle = isset($page_title) && $page_title !== '' ? $page_title . ' – ' . $appName : $appName . ' – ' . config('app.tagline', '');
$me       = auth_user();
$current  = current_script();
$flashes  = flash_messages();
// Tải trước trang khi rê chuột/chạm vào link (luật và danh sách link loại trừ ở speculationrules.json, đặt ở gốc
// website để mẫu đường dẫn tương đối đúng cả khi chạy trong thư mục con). Khai bằng header nên không cần script trong
// trang (giữ CSP); bản tải trước nằm trong bộ nhớ của trình duyệt, không ghi đĩa, nên trang động vẫn giữ no-store.
if (!headers_sent()) {
    $rulesFile = APP_ROOT . '/speculationrules.json';
    header('Speculation-Rules: "' . url('speculationrules.json') . '?v=' . (is_file($rulesFile) ? filemtime($rulesFile) : APP_VERSION) . '"');
}
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($docTitle) ?></title>
  <meta name="description" content="<?= e($page_description ?? 'VựaSố – sàn giao dịch nông sản B2B kết nối trang trại, hợp tác xã với doanh nghiệp thu mua.') ?>">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="layout-<?= e($layout) ?>">
<a class="skip-link visually-hidden-focusable" href="#main">Bỏ qua thanh điều hướng</a>

<header class="site-header">
  <nav class="navbar navbar-expand-lg" aria-label="Điều hướng chính">
    <div class="container">
      <a class="brand" href="<?= e(url('index.php')) ?>">
        <img src="<?= e(asset('images/logo.svg')) ?>" alt="" width="34" height="34">
        <span><?= e($appName) ?></span>
      </a>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
              aria-controls="mainNav" aria-expanded="false" aria-label="Mở menu">
        <span class="navbar-toggler-icon"></span>
      </button>

      <div class="collapse navbar-collapse" id="mainNav">
        <ul class="navbar-nav me-auto ms-lg-4">
          <?php foreach (public_nav() as $path => $label): ?>
            <li class="nav-item">
              <a class="nav-link<?= ($on = $current === $path || (str_ends_with($path, '/') && str_starts_with($current, $path))) ? ' active' : '' ?>" href="<?= e(url($path)) ?>"
                 <?= $on ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
            </li>
          <?php endforeach; ?>
          <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>#quy-trinh">Quy trình</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>#lien-he">Liên hệ</a></li>
        </ul>

        <div class="auth-actions d-flex flex-wrap align-items-lg-center gap-2">
          <?php if ($me === null): ?>
            <a class="btn btn-outline-primary btn-sm" href="<?= e(url('auth/login.php')) ?>">Đăng nhập</a>
            <a class="btn btn-primary btn-sm" href="<?= e(url('auth/register.php')) ?>">Đăng ký</a>
          <?php else: ?>
            <a class="btn btn-outline-primary btn-sm" href="<?= e(url(dashboard_path($me))) ?>">
              <?= $me['role'] === ROLE_ADMIN ? 'Trang quản trị' : 'Bảng điều khiển' ?>
            </a>
            <?php $notifUnread = notif_unread(db(), (int)$me['id']); ?>
            <?php if ($me['role'] !== ROLE_ADMIN): $msgUnread = message_unread(db(), (int)$me['id']); ?>
              <a class="icon-btn" href="<?= e(url('account/messages.php')) ?>" title="Tin nhắn">
                <i class="bi bi-chat-dots" aria-hidden="true"></i><span class="visually-hidden">Tin nhắn, chưa đọc:</span>
                <span class="icon-badge" data-message-count<?= $msgUnread > 0 ? '' : ' hidden' ?>><?= $msgUnread > 99 ? '99+' : (int)$msgUnread ?></span>
              </a>
            <?php endif; ?>
            <div class="dropdown notif-bell" data-notify="<?= e(url('account/notifications.php')) ?>">
              <a class="icon-btn" href="<?= e(url('account/notifications.php')) ?>" role="button" data-bs-toggle="dropdown" aria-expanded="false" title="Thông báo">
                <i class="bi bi-bell" aria-hidden="true"></i><span class="visually-hidden">Thông báo, chưa đọc:</span>
                <span class="icon-badge" data-notify-count<?= $notifUnread > 0 ? '' : ' hidden' ?>><?= $notifUnread > 99 ? '99+' : (int)$notifUnread ?></span>
              </a>
              <div class="dropdown-menu dropdown-menu-end notif-menu">
                <ul class="list-unstyled mb-0" data-notify-list aria-live="polite"><li class="px-3 py-2 small text-body-secondary">Đang tải…</li></ul>
                <div class="border-top px-3 pt-2"><a class="small" href="<?= e(url('account/notifications.php')) ?>">Xem tất cả thông báo</a></div>
              </div>
            </div>
            <div class="dropdown user-menu">
              <a class="dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                <?= avatar_html($me) ?>
                <span class="d-none d-xl-inline"><?= e($me['full_name']) ?></span>
                <span class="visually-hidden">Menu tài khoản</span>
              </a>
              <ul class="dropdown-menu dropdown-menu-end">
                <li class="px-3 py-2">
                  <div class="fw-semibold"><?= e($me['full_name']) ?></div>
                  <div class="small text-body-secondary"><?= e(ROLE_LABELS[$me['role']] ?? '') ?></div>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="<?= e(url('account/profile.php')) ?>"><i class="bi bi-person me-2" aria-hidden="true"></i>Thông tin cá nhân</a></li>
                <li><a class="dropdown-item" href="<?= e(url('account/notifications.php')) ?>"><i class="bi bi-bell me-2" aria-hidden="true"></i>Thông báo</a></li>
                <li><a class="dropdown-item" href="<?= e(url('account/password.php')) ?>"><i class="bi bi-key me-2" aria-hidden="true"></i>Đổi mật khẩu</a></li>
                <li><hr class="dropdown-divider"></li>
                <li>
                  <form method="post" action="<?= e(url('auth/logout.php')) ?>" class="px-2">
                    <?= csrf_field() ?>
                    <button type="submit" class="dropdown-item rounded"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Đăng xuất</button>
                  </form>
                </li>
              </ul>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </nav>

  <?php if ($layout === 'app' && $me !== null): ?>
    <nav class="subnav" aria-label="Chức năng của <?= e(ROLE_LABELS[$me['role']] ?? '') ?>">
      <div class="container">
        <ul class="nav">
          <?php foreach (role_nav($me) as $path => $label): ?>
            <li class="nav-item">
              <a class="nav-link<?= $current === $path ? ' active' : '' ?>" href="<?= e(url($path)) ?>"
                 <?= $current === $path ? 'aria-current="page"' : '' ?>><?= e($label) ?><?php if ($path === 'admin/suppliers.php' && ($navPending = admin_pending_count()) > 0): ?>
                <span class="badge rounded-pill text-bg-warning ms-1"><?= (int)$navPending ?><span class="visually-hidden"> hồ sơ chờ duyệt</span></span><?php endif; ?></a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </nav>
  <?php endif; ?>
</header>

<main id="main">
  <?php if ($flashes || ($me !== null && !empty($_SESSION['demo_password']))): ?>
    <div class="container pt-3">
      <?php if ($me !== null && !empty($_SESSION['demo_password'])): ?>
        <div class="alert alert-warning" role="alert">
          Tài khoản quản trị đang dùng mật khẩu demo đã công bố trong tài liệu.
          <a class="alert-link" href="<?= e(url('account/password.php')) ?>">Đổi mật khẩu ngay</a>.
        </div>
      <?php endif; ?>
      <?php foreach ($flashes as $flashItem): ?>
        <div class="alert alert-<?= e(in_array($flashItem['type'] ?? '', ['success', 'danger', 'warning', 'info'], true) ? $flashItem['type'] : 'info') ?> alert-dismissible fade show" role="alert">
          <?= e($flashItem['message'] ?? '') ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
