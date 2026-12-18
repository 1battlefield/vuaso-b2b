<?php
/**
 * File: includes/layout/footer.php
 * Phần cuối chung: thông tin liên hệ lấy từ bảng site_contents (Admin sửa ở Giai đoạn 9), script.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

$aboutRows   = site_contents('about');
$contactRows = site_contents('contact');
$footerUser  = auth_user();
?>
</main>

<footer class="site-footer" id="lien-he">
  <div class="container">
    <div class="row g-4">
      <div class="col-lg-5">
        <a class="brand mb-2" href="<?= e(url('index.php')) ?>">
          <img src="<?= e(asset('images/logo.svg')) ?>" alt="" width="34" height="34">
          <span><?= e(config('app.name', 'VựaSố')) ?></span>
        </a>
        <?php foreach ($aboutRows as $row): ?>
          <p class="mb-0"><?= e($row['content']) ?></p>
        <?php endforeach; ?>
      </div>
      <div class="col-sm-6 col-lg-4">
        <h2>Liên hệ</h2>
        <ul class="contact-list">
          <?php foreach ($contactRows as $row): ?>
            <li>
              <i class="bi <?= e(icon_class($row['icon'], 'bi-info-circle')) ?>" aria-hidden="true"></i>
              <span><span class="visually-hidden"><?= e($row['title']) ?>: </span><?= e($row['content']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
      <div class="col-sm-6 col-lg-3">
        <h2>Tài khoản</h2>
        <ul class="list-unstyled mb-0">
          <?php if ($footerUser === null): ?>
            <li class="mb-2"><a href="<?= e(url('auth/register.php', ['role' => 'buyer'])) ?>">Đăng ký mua hàng</a></li>
            <li class="mb-2"><a href="<?= e(url('auth/register.php', ['role' => 'supplier'])) ?>">Đăng ký bán hàng</a></li>
            <li><a href="<?= e(url('auth/login.php')) ?>">Đăng nhập</a></li>
          <?php else: ?>
            <li class="mb-2"><a href="<?= e(url(dashboard_path($footerUser))) ?>">Bảng điều khiển</a></li>
            <li class="mb-2"><a href="<?= e(url('account/profile.php')) ?>">Thông tin cá nhân</a></li>
            <li><a href="<?= e(url('account/password.php')) ?>">Đổi mật khẩu</a></li>
          <?php endif; ?>
        </ul>
      </div>
    </div>
    <p class="copyright mb-0">© <?= e(date('Y')) ?> <?= e(config('app.name', 'VựaSố')) ?>. Đồ án môn Mã nguồn mở, các giao dịch trên website là mô phỏng.</p>
  </div>
</footer>

<script src="<?= e(asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php if ($me !== null): ?><script src="<?= e(asset('js/notify.js')) ?>"></script><?php endif; ?>
<?php foreach ((array)($page_scripts ?? []) as $script): ?>
  <?php if (is_string($script) && preg_match('#^(js/[a-z0-9\-]+|vendor/chartjs/chart\.umd\.min)\.js$#', $script)): ?>
<script src="<?= e(asset($script)) ?>"></script>
  <?php endif; ?>
<?php endforeach; ?>
</body>
</html>
