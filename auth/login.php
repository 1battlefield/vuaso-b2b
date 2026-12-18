<?php
/**
 * File: auth/login.php
 * Đăng nhập (UC-C02). Đúng email và mật khẩu thì chuyển về trang theo vai trò:
 * Admin → admin/index.php, Buyer → buyer/index.php, Supplier đã duyệt → supplier/index.php,
 * Supplier chờ duyệt hoặc bị từ chối → supplier/profile.php. Tài khoản bị khóa không vào được.
 * Sai 5 lần liên tiếp thì tạm khóa đăng nhập 15 phút (xử lý trong includes/auth.php).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me = auth_user();
if ($me !== null) {
    redirect(dashboard_path($me));
}

$next  = safe_next(query('next'));
$email = '';
$error = null;

if (is_post()) {
    csrf_verify();
    $email    = input('email');
    $password = input_raw('password');
    $next     = safe_next(input('next'));

    if ($email === '' || $password === '') {
        $error = 'Vui lòng nhập email và mật khẩu.';
    } elseif (!is_utf8($email) || strlen($email) > 191 || strlen($password) > 1024) {
        $error = 'Email hoặc mật khẩu không đúng.';
    } else {
        $result = auth_attempt(db(), $email, $password);
        if ($result['ok']) {
            $user = $result['user'];
            auth_login($user);
            if ($user['role'] === ROLE_ADMIN && hash_equals((string)config('security.demo_password', ''), $password)) {
                $_SESSION['demo_password'] = true;
            }
            if ($user['role'] === ROLE_SUPPLIER && $user['approval_status'] === 'pending') {
                flash('info', 'Hồ sơ nhà cung cấp của bạn đang chờ Admin duyệt. Sau khi được duyệt, bạn mới đăng bán và báo giá được.');
            } elseif ($user['role'] === ROLE_SUPPLIER && $user['approval_status'] === 'rejected') {
                flash('warning', 'Hồ sơ nhà cung cấp của bạn chưa được duyệt. Xem lý do ở trang hồ sơ.');
            } else {
                flash('success', 'Xin chào ' . $user['full_name'] . '.');
            }
            redirect($next !== null && role_can_open($user, $next) ? $next : dashboard_path($user));
        }
        $error = $result['error'];
    }
}

$hours = max(1, (int)round((int)config('session.idle_timeout', 7200) / 3600));
$notice = null;
if (query('bye') !== '') {
    $notice = ['info', 'Bạn đã đăng xuất.'];
} elseif (query('expired') !== '') {
    $notice = ['warning', "Phiên làm việc đã hết hạn sau $hours giờ không hoạt động. Vui lòng đăng nhập lại."];
} elseif (query('locked') !== '') {
    $notice = ['danger', 'Tài khoản của bạn đã bị khóa nên phiên đăng nhập đã kết thúc. Vui lòng liên hệ quản trị viên.'];
} elseif (query('pwfail') !== '') {
    $notice = ['danger', 'Bạn nhập sai mật khẩu hiện tại quá nhiều lần khi đổi mật khẩu nên phiên đăng nhập đã kết thúc.'];
} elseif (query('revoked') !== '') {
    $notice = ['warning', 'Phiên đăng nhập không còn hiệu lực vì mật khẩu vừa được đổi. Vui lòng đăng nhập lại.'];
}

$page_title  = 'Đăng nhập';
$page_layout = 'auth';
require APP_ROOT . '/includes/layout/header.php';
?>
<section class="auth-section">
  <div class="container">
    <div class="row justify-content-center g-4 g-lg-5">
      <div class="col-md-8 col-lg-5">
        <div class="auth-card">
          <h1>Đăng nhập</h1>
          <p class="text-body-secondary mb-4">Dùng email đã đăng ký với VựaSố.</p>

          <?php if ($notice !== null): ?>
            <div class="alert alert-<?= e($notice[0]) ?>" role="status"><?= e($notice[1]) ?></div>
          <?php endif; ?>
          <?php if ($error !== null): ?>
            <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
          <?php endif; ?>

          <form method="post" action="<?= e(url('auth/login.php')) ?>" novalidate>
            <?= csrf_field() ?>
            <?php if ($next !== null): ?>
              <input type="hidden" name="next" value="<?= e($next) ?>">
            <?php endif; ?>
            <div class="mb-3">
              <label class="form-label" for="email">Email</label>
              <input class="form-control" type="email" id="email" name="email" value="<?= e($email) ?>"
                     autocomplete="username" maxlength="191" required autofocus>
            </div>
            <div class="mb-4">
              <label class="form-label" for="password">Mật khẩu</label>
              <div class="input-group">
                <input class="form-control" type="password" id="password" name="password"
                       autocomplete="current-password" required>
                <button class="btn btn-reveal" type="button" data-reveal-password="password"
                        aria-label="Hiện mật khẩu" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
              </div>
            </div>
            <button class="btn btn-primary w-100" type="submit">Đăng nhập</button>
          </form>

          <p class="mt-4 mb-0 text-center">
            Chưa có tài khoản? <a href="<?= e(url('auth/register.php')) ?>">Đăng ký</a>
          </p>
        </div>
      </div>

      <div class="col-md-8 col-lg-4">
        <div class="auth-aside">
          <h2>Một tài khoản, một vai trò</h2>
          <ul>
            <li>Doanh nghiệp thu mua đặt hàng, gửi yêu cầu báo giá và theo dõi đơn.</li>
            <li>Nhà cung cấp đăng nông sản, báo giá và xử lý đơn sau khi hồ sơ được duyệt.</li>
            <li>Nhập sai mật khẩu <?= e((int)config('security.max_login_attempts', 5)) ?> lần liên tiếp, tài khoản tạm khóa
              đăng nhập <?= e((int)config('security.lockout_minutes', 15)) ?> phút.</li>
          </ul>
        </div>
      </div>
    </div>
  </div>
</section>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
