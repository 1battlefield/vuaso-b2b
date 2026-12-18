<?php
/**
 * File: auth/logout.php
 * Đăng xuất (UC-C02). Chỉ nhận POST kèm token CSRF (nút trong menu tài khoản), để trang
 * khác không thể đăng xuất người dùng bằng một đường link hay thẻ ảnh. Mở bằng GET thì
 * hiện nút xác nhận. Đăng xuất hủy toàn bộ phiên và cookie phiên (mục 9.2).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me = auth_user();

if (is_post()) {
    csrf_verify();
    if ($me !== null) {
        activity_log(db(), (int)$me['id'], 'auth.logout', 'user', (int)$me['id'], 'Đăng xuất');
    }
    auth_logout();
    redirect('auth/login.php', ['bye' => 1]);
}

if ($me === null) {
    redirect('auth/login.php');
}

$page_title  = 'Đăng xuất';
$page_layout = 'auth';
require APP_ROOT . '/includes/layout/header.php';
?>
<section class="auth-section">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-md-7 col-lg-5">
        <div class="auth-card text-center">
          <h1>Đăng xuất khỏi VựaSố?</h1>
          <p class="text-body-secondary">Bạn đang đăng nhập bằng <?= e($me['email']) ?>.</p>
          <form method="post" action="<?= e(url('auth/logout.php')) ?>" class="d-flex justify-content-center gap-2 mt-4">
            <?= csrf_field() ?>
            <button class="btn btn-primary" type="submit">Đăng xuất</button>
            <a class="btn btn-outline-primary" href="<?= e(url(dashboard_path($me))) ?>">Ở lại</a>
          </form>
        </div>
      </div>
    </div>
  </div>
</section>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
