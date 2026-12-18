<?php
/**
 * File: account/password.php
 * Đổi mật khẩu (UC-C03). Phải nhập đúng mật khẩu hiện tại; mật khẩu mới lưu bằng password_hash().
 * Sau khi đổi: tạo mã phiên mới cho trình duyệt này, các phiên khác của tài khoản tự kết thúc
 * ở request kế tiếp. Nhập sai mật khẩu hiện tại 5 lần trong một phiên thì phiên bị đăng xuất,
 * để người lấy được phiên của người khác không dò được mật khẩu. Tài khoản demo dùng chung không
 * đổi được mật khẩu khi website chạy production (demo_account_locked()).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me = require_login();
$errors = [];
$maxFails = max(1, (int)config('security.max_login_attempts', 5));
$locked = demo_account_locked($me);              // tài khoản demo dùng chung trên bản công khai

if (is_post()) {
    csrf_verify();
    if ($locked) {
        flash('warning', DEMO_LOCK_MESSAGE);
        redirect('account/password.php');
    }
    $v = account_validate_password($_POST);
    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        $d = $v->data();
        try {
            $hash = account_change_password(db(), (int)$me['id'], $d['current_password'], $d['new_password']);
            session_regenerate_id(true);
            $_SESSION['pw_fp'] = password_fingerprint($hash);
            unset($_SESSION['demo_password'], $_SESSION['pw_change_fails']);
            flash('success', 'Đã đổi mật khẩu. Các phiên đăng nhập khác của tài khoản này đã kết thúc.');
            redirect('account/password.php');
        } catch (BizError $e) {
            if ($e->getCode() === 1) {
                $_SESSION['pw_change_fails'] = (int)($_SESSION['pw_change_fails'] ?? 0) + 1;
                if ($_SESSION['pw_change_fails'] >= $maxFails) {
                    activity_log(db(), (int)$me['id'], 'account.password_locked', 'user', (int)$me['id'], "Sai mật khẩu hiện tại $maxFails lần khi đổi mật khẩu, phiên bị đăng xuất");
                    auth_logout();
                    redirect('auth/login.php', ['pwfail' => 1]);
                }
                $errors['current_password'] = $e->getMessage();
            } elseif ($e->getCode() === 3) {
                $errors['form'] = $e->getMessage();
            } else {
                $errors['new_password'] = $e->getMessage();
            }
        }
    }
}

$min = (int)config('security.password_min', 8);
$page_title  = 'Đổi mật khẩu';
$page_layout = 'app';
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container">
  <div class="page-head">
    <h1>Đổi mật khẩu</h1>
    <p>Mật khẩu mới có ít nhất <?= e($min) ?> ký tự và khác mật khẩu đang dùng.</p>
  </div>
  <?php if ($locked): ?>
    <div class="status-callout mb-4"><?= e(DEMO_LOCK_MESSAGE) ?></div>
  <?php elseif (isset($errors['form'])): ?>
    <div class="alert alert-danger" role="alert"><?= e($errors['form']) ?></div>
  <?php endif; ?>
  <div class="row pb-5">
    <div class="col-lg-6">
      <form class="panel" method="post" action="<?= e(url('account/password.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <fieldset<?= $locked ? ' disabled' : '' ?>>
        <div class="mb-3">
          <label class="form-label" for="current_password">Mật khẩu hiện tại</label>
          <input class="form-control<?= is_invalid($errors, 'current_password') ?>" type="password" id="current_password"
                 name="current_password" autocomplete="current-password" required>
          <?= field_error($errors, 'current_password') ?>
        </div>
        <div class="mb-3">
          <label class="form-label" for="new_password">Mật khẩu mới</label>
          <div class="input-group has-validation">
            <input class="form-control<?= is_invalid($errors, 'new_password') ?>" type="password" id="new_password"
                   name="new_password" minlength="<?= e($min) ?>" autocomplete="new-password" required>
            <button class="btn btn-reveal" type="button" data-reveal-password="new_password"
                    aria-label="Hiện mật khẩu" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
            <?= field_error($errors, 'new_password') ?>
          </div>
        </div>
        <div class="mb-4">
          <label class="form-label" for="new_password_confirmation">Nhập lại mật khẩu mới</label>
          <input class="form-control<?= is_invalid($errors, 'new_password_confirmation') ?>" type="password"
                 id="new_password_confirmation" name="new_password_confirmation" autocomplete="new-password" required>
          <?= field_error($errors, 'new_password_confirmation') ?>
        </div>
        <button class="btn btn-primary" type="submit">Đổi mật khẩu</button>
        </fieldset>
      </form>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
