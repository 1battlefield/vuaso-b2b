<?php
/**
 * File: supplier/profile-edit.php
 * UC-S01 Cập nhật hồ sơ trang trại: loại nhà cung cấp, tên, mã số thuế, tỉnh, địa chỉ, diện tích, giới thiệu,
 * logo, ảnh bìa, người liên hệ, tài khoản nhận chuyển khoản. Hồ sơ bị từ chối có nút "Lưu và gửi duyệt lại".
 * Supplier chờ duyệt cũng vào được (BR02: vẫn đăng nhập để hoàn thiện hồ sơ).
 * Tài khoản demo dùng chung bị khóa sửa khi website chạy production (demo_account_locked()).
 * Hồ sơ sửa là hồ sơ của tài khoản trong phiên; form không gửi id nào (BR04).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_SUPPLIER);
$pdo = db();
$s = db_row($pdo, 'SELECT * FROM suppliers WHERE user_id = ?', [(int)$me['id']]);
if ($s === null) {
    abort(404, 'Không tìm thấy hồ sơ nhà cung cấp của tài khoản này.');
}
$locked = demo_account_locked($me);
$fields = ['supplier_type', 'business_name', 'tax_code', 'province_id', 'address_line', 'farm_area', 'description',
           'contact_name', 'contact_phone', 'contact_email', 'bank_name', 'bank_account_number', 'bank_account_holder'];
$old = [];
foreach ($fields as $f) {
    $old[$f] = $f === 'farm_area' && $s[$f] !== null ? qty_raw((float)$s[$f]) : (string)($s[$f] ?? '');
}
$errors = [];

if (is_post()) {
    csrf_verify();
    if ($locked) {
        flash('warning', DEMO_LOCK_MESSAGE);
        redirect('supplier/profile-edit.php');
    }
    foreach ($fields as $f) {
        $old[$f] = input($f);
    }
    $v = supplier_profile_validate($_POST);
    if ($v->fails()) {
        $errors = $v->errors();
    } else {
        $new = [];
        $images = ['logo' => false, 'cover_image' => false];
        try {
            foreach (['logo' => ['logos', SUPPLIER_LOGO_DIM, 'remove_logo'], 'cover_image' => ['covers', PRODUCT_IMAGE_DIM, 'remove_cover']] as $f => [$dir, $dim, $remove]) {
                if (($file = uploaded_file($f)) !== null) {
                    try {
                        $images[$f] = $new[] = upload_image($file, $dir, ['max_dim' => $dim]);
                    } catch (BizError $e) {
                        $errors[$f] = $e->getMessage();
                    }
                } elseif (input($remove) === '1') {
                    $images[$f] = null;
                }
            }
            if ($errors === []) {
                $resubmit = input('resubmit') === '1';
                $oldFiles = supplier_profile_save($pdo, (int)$me['id'], $v->data(), $images['logo'], $images['cover_image'], $resubmit);
                array_map('upload_delete', $oldFiles);       // ảnh cũ chỉ bị xóa sau khi đã lưu thành công
                flash('success', $resubmit && $s['approval_status'] === 'rejected'
                    ? 'Đã lưu và gửi hồ sơ cho Admin duyệt lại.' : 'Đã lưu hồ sơ trang trại.');
                redirect('supplier/profile.php');
            }
            array_map('upload_delete', $new);
        } catch (BizError $e) {
            array_map('upload_delete', $new);
            $errors['form'] = $e->getMessage();
        } catch (Throwable $e) {
            array_map('upload_delete', $new);
            throw $e;
        }
    }
}

$provinces = supplier_province_options($pdo);
$rejected = $s['approval_status'] === 'rejected';
$page_title  = 'Cập nhật hồ sơ trang trại';
$page_layout = 'app';
$page_scripts = ['js/supplier.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Cập nhật hồ sơ trang trại</h1>
    <p>Thông tin này hiện trên trang hồ sơ công khai (trừ điện thoại, email, mã số thuế, tài khoản ngân hàng và địa chỉ chi tiết).</p>
  </div>

  <?php if ($locked): ?>
    <div class="status-callout mb-4"><?= e(DEMO_LOCK_MESSAGE) ?></div>
  <?php elseif (isset($errors['form'])): ?>
    <div class="alert alert-danger" role="alert"><?= e($errors['form']) ?></div>
  <?php elseif ($errors): ?>
    <div class="alert alert-danger" role="alert">Vui lòng kiểm tra lại các ô được đánh dấu.</div>
  <?php endif; ?>
  <?php if ($rejected): ?>
    <div class="status-callout is-danger mb-4">
      <strong>Hồ sơ bị từ chối.</strong>
      <?php if (trim((string)$s['rejection_reason']) !== ''): ?>Lý do: <?= e($s['rejection_reason']) ?>.<?php endif; ?>
      Sửa các thông tin Admin nêu rồi bấm "Lưu và gửi duyệt lại".
    </div>
  <?php endif; ?>

  <form class="panel" method="post" action="<?= e(url('supplier/profile-edit.php')) ?>" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <fieldset<?= $locked ? ' disabled' : '' ?>>
    <h2 class="panel-title">Thông tin trang trại, doanh nghiệp</h2>
    <div class="row g-3">
      <div class="col-md-4"><?= supplier_select('supplier_type', 'Loại nhà cung cấp', SUPPLIER_TYPES, $old['supplier_type'], $errors) ?></div>
      <div class="col-md-8"><?= supplier_input('business_name', 'Tên trang trại, hợp tác xã, doanh nghiệp', $old['business_name'], $errors, 'maxlength="150"', '', true) ?></div>
      <div class="col-md-4"><?= supplier_input('tax_code', 'Mã số thuế', $old['tax_code'], $errors, 'maxlength="14" inputmode="numeric"', '10 chữ số, chi nhánh thêm -XXX') ?></div>
      <div class="col-md-4"><?= supplier_select('province_id', 'Tỉnh/thành', $provinces, $old['province_id'], $errors) ?></div>
      <div class="col-md-4"><?= supplier_input('farm_area', 'Diện tích canh tác (ha)', $old['farm_area'], $errors, 'maxlength="12" inputmode="decimal"', 'Ví dụ 12,5') ?></div>
      <div class="col-12"><?= supplier_input('address_line', 'Địa chỉ chi tiết', $old['address_line'], $errors, 'maxlength="255" autocomplete="street-address"', 'Số nhà, thôn/ấp, xã/phường', true) ?></div>
      <div class="col-12"><?= supplier_input('description', 'Giới thiệu', $old['description'], $errors, 'data-textarea rows="5" maxlength="5000"', 'Sản phẩm chính, quy mô, chứng nhận, kinh nghiệm cung ứng') ?></div>
    </div>

    <h2 class="panel-title mt-4">Logo và ảnh bìa</h2>
    <div class="row g-3">
      <?php foreach (['logo' => ['Logo', $s['logo'], 'remove_logo', SUPPLIER_LOGO_DIM], 'cover_image' => ['Ảnh bìa', $s['cover_image'], 'remove_cover', PRODUCT_IMAGE_DIM]] as $name => [$label, $current, $remove, $dim]): ?>
        <div class="col-md-6">
          <label class="form-label" for="f_<?= e($name) ?>"><?= e($label) ?></label>
          <div class="d-flex gap-3 align-items-start">
            <div class="img-preview flex-shrink-0" id="prev_<?= e($name) ?>"><img src="<?= e(image_src($current)) ?>" alt="" width="96" height="72"></div>
            <div class="flex-grow-1">
              <input class="form-control<?= is_invalid($errors, $name) ?>" type="file" id="f_<?= e($name) ?>" name="<?= e($name) ?>"
                     accept="image/jpeg,image/png,image/webp" data-avatar-input="prev_<?= e($name) ?>" data-max-bytes="<?= e((int)config('upload.max_bytes', 2097152)) ?>">
              <?= field_error($errors, $name) ?>
              <div class="form-text">JPG, PNG hoặc WEBP, tối đa 2 MB, thu về <?= e($dim) ?> px.</div>
              <?php if (!empty($current)): ?>
                <div class="form-check mt-1">
                  <input class="form-check-input" type="checkbox" id="<?= e($remove) ?>" name="<?= e($remove) ?>" value="1">
                  <label class="form-check-label" for="<?= e($remove) ?>">Xóa <?= e(mb_strtolower($label)) ?> hiện tại</label>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <h2 class="panel-title mt-4">Liên hệ (chỉ Admin và đối tác có đơn hàng thấy)</h2>
    <div class="row g-3">
      <div class="col-md-4"><?= supplier_input('contact_name', 'Người liên hệ', $old['contact_name'], $errors, 'maxlength="100" autocomplete="name"', '', true) ?></div>
      <div class="col-md-4"><?= supplier_input('contact_phone', 'Điện thoại', $old['contact_phone'], $errors, 'type="tel" maxlength="20" autocomplete="tel"', '', true) ?></div>
      <div class="col-md-4"><?= supplier_input('contact_email', 'Email liên hệ', $old['contact_email'], $errors, 'type="email" maxlength="191"', 'Để trống thì dùng email đăng nhập') ?></div>
    </div>

    <h2 class="panel-title mt-4">Tài khoản nhận chuyển khoản (mô phỏng)</h2>
    <div class="row g-3">
      <div class="col-md-4"><?= supplier_input('bank_name', 'Ngân hàng', $old['bank_name'], $errors, 'maxlength="100"') ?></div>
      <div class="col-md-4"><?= supplier_input('bank_account_number', 'Số tài khoản', $old['bank_account_number'], $errors, 'maxlength="30" inputmode="numeric"') ?></div>
      <div class="col-md-4"><?= supplier_input('bank_account_holder', 'Chủ tài khoản', $old['bank_account_holder'], $errors, 'maxlength="100"') ?></div>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-4">
      <?php if ($rejected): ?>
        <button class="btn btn-primary" type="submit" name="resubmit" value="1">Lưu và gửi duyệt lại</button>
        <button class="btn btn-outline-primary" type="submit">Chỉ lưu</button>
      <?php else: ?>
        <button class="btn btn-primary" type="submit">Lưu hồ sơ</button>
      <?php endif; ?>
      <a class="btn btn-link" href="<?= e(url('supplier/profile.php')) ?>">Quay lại</a>
    </div>
    </fieldset>
  </form>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
