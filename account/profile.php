<?php
/**
 * File: account/profile.php
 * Cập nhật thông tin cá nhân (UC-C03) cho cả 3 vai trò: họ tên, số điện thoại, ảnh đại diện.
 * Mọi thay đổi áp dụng cho tài khoản lấy từ phiên đăng nhập, không nhận id từ form (BR04).
 * Ảnh đại diện kiểm tra theo mục 9.2 (includes/upload.php) rồi lưu ở uploads/avatars/.
 * Tài khoản demo dùng chung không sửa được khi website chạy production (demo_account_locked()).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me = require_login();
$errors = [];
$old = ['full_name' => (string)$me['full_name'], 'phone' => (string)($me['phone'] ?? '')];
$locked = demo_account_locked($me);              // tài khoản demo dùng chung trên bản công khai

if (is_post()) {
    csrf_verify();
    if ($locked) {
        flash('warning', DEMO_LOCK_MESSAGE);
        redirect('account/profile.php');
    }
    $old = ['full_name' => input('full_name'), 'phone' => input('phone')];
    $v = account_validate_profile($_POST);
    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        $newPath = null;
        try {
            $avatar = false;                                   // false: giữ nguyên ảnh cũ
            $file = uploaded_file('avatar');
            if ($file !== null) {
                $newPath = upload_image($file, 'avatars', ['max_dim' => (int)config('upload.avatar_size', 400)]);
                $avatar = $newPath;
            } elseif (input('remove_avatar') === '1') {
                $avatar = null;
            }
            $oldPath = account_update_profile(db(), (int)$me['id'], $v->data(), $avatar);
            if ($oldPath !== null && $oldPath !== $newPath) {
                upload_delete($oldPath);
            }
            flash('success', 'Đã lưu thông tin cá nhân.');
            redirect('account/profile.php');
        } catch (BizError $e) {
            upload_delete($newPath);                          // ảnh vừa lưu nhưng hồ sơ không cập nhật được
            $errors[$e->getCode() === 3 ? 'form' : 'avatar'] = $e->getMessage();
        } catch (Throwable $e) {
            upload_delete($newPath);                          // lỗi khi ghi database thì bỏ ảnh vừa lưu
            throw $e;
        }
    }
}

$maxBytes = (int)config('upload.max_bytes', 2097152);
$page_title  = 'Thông tin cá nhân';
$page_layout = 'app';
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container">
  <div class="page-head">
    <h1>Thông tin cá nhân</h1>
    <p>Thông tin của người dùng tài khoản này. Hồ sơ doanh nghiệp được cập nhật ở trang riêng của từng vai trò.</p>
  </div>

  <?php if ($locked): ?>
    <div class="status-callout mb-4"><?= e(DEMO_LOCK_MESSAGE) ?></div>
  <?php elseif (isset($errors['form'])): ?>
    <div class="alert alert-danger" role="alert"><?= e($errors['form']) ?></div>
  <?php endif; ?>

  <div class="row g-4 pb-5">
    <div class="col-lg-8">
      <form class="panel" method="post" action="<?= e(url('account/profile.php')) ?>" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <fieldset<?= $locked ? ' disabled' : '' ?>>
        <h2 class="panel-title">Ảnh đại diện và liên hệ</h2>

        <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
          <div id="avatarPreview"><?= avatar_html($me, 'avatar-lg') ?></div>
          <div class="flex-grow-1">
            <label class="form-label" for="avatar">Ảnh đại diện mới</label>
            <input class="form-control<?= is_invalid($errors, 'avatar') ?>" type="file" id="avatar" name="avatar"
                   accept="image/jpeg,image/png,image/webp" data-avatar-input="avatarPreview" data-max-bytes="<?= e($maxBytes) ?>"
                   aria-describedby="avatarHelp">
            <?= field_error($errors, 'avatar') ?>
            <div class="form-text" id="avatarHelp">JPG, PNG hoặc WEBP, tối đa 2 MB. Ảnh lớn được thu về <?= e((int)config('upload.avatar_size', 400)) ?> px.</div>
            <?php if (!empty($me['avatar'])): ?>
              <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" id="remove_avatar" name="remove_avatar" value="1">
                <label class="form-check-label" for="remove_avatar">Xóa ảnh hiện tại</label>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="row g-3">
          <div class="col-md-7">
            <label class="form-label" for="full_name">Họ tên<span class="required-mark" aria-hidden="true">*</span></label>
            <input class="form-control<?= is_invalid($errors, 'full_name') ?>" id="full_name" name="full_name"
                   value="<?= e($old['full_name']) ?>" maxlength="100" autocomplete="name" required>
            <?= field_error($errors, 'full_name') ?>
          </div>
          <div class="col-md-5">
            <label class="form-label" for="phone">Số điện thoại</label>
            <input class="form-control<?= is_invalid($errors, 'phone') ?>" type="tel" id="phone" name="phone"
                   value="<?= e($old['phone']) ?>" maxlength="20" autocomplete="tel" placeholder="0912345678">
            <?= field_error($errors, 'phone') ?>
          </div>
        </div>
        <button class="btn btn-primary mt-4" type="submit">Lưu thay đổi</button>
        </fieldset>
      </form>
    </div>

    <div class="col-lg-4">
      <div class="panel">
        <h2 class="panel-title">Tài khoản</h2>
        <dl class="info-list">
          <dt>Email</dt><dd class="text-break"><?= e($me['email']) ?></dd>
          <dt>Vai trò</dt><dd><?= e(ROLE_LABELS[$me['role']] ?? $me['role']) ?></dd>
          <?php if ($me['role'] === ROLE_SUPPLIER): ?>
            <dt>Hồ sơ</dt><dd><?= label_badge(APPROVAL_LABELS, $me['approval_status']) ?></dd>
          <?php endif; ?>
          <dt>Ngày tạo</dt><dd><?= e(date_vn($me['created_at'])) ?></dd>
          <dt>Đăng nhập</dt><dd><?= $me['last_login_at'] !== null ? e(date_vn($me['last_login_at'], true)) : '–' ?></dd>
        </dl>
        <a class="btn btn-outline-primary btn-sm mt-3" href="<?= e(url('account/password.php')) ?>">Đổi mật khẩu</a>
      </div>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
