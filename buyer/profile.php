<?php
/**
 * File: buyer/profile.php
 * UC-B01 Cập nhật hồ sơ doanh nghiệp: loại hình, tên, mã số thuế, tỉnh, địa chỉ trụ sở, người liên hệ, điện thoại,
 * giới thiệu, logo. Lưu xong áp dụng ngay (Buyer không cần duyệt).
 * Tài khoản demo dùng chung bị khóa sửa khi website chạy production (demo_account_locked()), như hồ sơ trang trại.
 * Hồ sơ sửa là hồ sơ của tài khoản trong phiên; form không gửi id nào (BR04).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_BUYER);
$pdo = db();
$b = db_row($pdo, 'SELECT * FROM buyers WHERE user_id = ?', [(int)$me['id']]);
if ($b === null) {
    abort(404, 'Không tìm thấy hồ sơ doanh nghiệp của tài khoản này.');
}
$locked = demo_account_locked($me);
$fields = ['business_type', 'business_name', 'tax_code', 'province_id', 'address_line', 'contact_name', 'contact_phone', 'description'];
$old = [];
foreach ($fields as $f) {
    $old[$f] = (string)($b[$f] ?? '');
}
$errors = [];

if (is_post()) {
    csrf_verify();
    if ($locked) {
        flash('warning', DEMO_LOCK_MESSAGE);
        redirect('buyer/profile.php');
    }
    foreach ($fields as $f) {
        $old[$f] = input($f);
    }
    $v = buyer_profile_validate($_POST);
    $errors = $v->errors();
    $logo = false;
    $new = null;
    if ($errors === []) {
        if (($file = uploaded_file('logo')) !== null) {
            try {
                $logo = $new = upload_image($file, 'logos', ['max_dim' => SUPPLIER_LOGO_DIM]);
            } catch (BizError $e) {
                $errors['logo'] = $e->getMessage();
            }
        } elseif (input('remove_logo') === '1') {
            $logo = null;
        }
    }
    if ($errors === []) {
        try {
            $oldFiles = buyer_profile_save($pdo, (int)$me['id'], $v->data(), $logo);
            array_map('upload_delete', $oldFiles);           // logo cũ chỉ bị xóa sau khi đã lưu thành công
            flash('success', 'Đã lưu hồ sơ doanh nghiệp.');
            redirect('buyer/profile.php');
        } catch (Throwable $e) {
            if ($new !== null) {
                upload_delete($new);                          // lưu lỗi thì xóa logo vừa tải
            }
            if (!$e instanceof BizError) {
                throw $e;
            }
            $errors['form'] = $e->getMessage();
        }
    }
}

$provinces = supplier_province_options($pdo);
$page_title  = 'Hồ sơ doanh nghiệp';
$page_layout = 'app';
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Hồ sơ doanh nghiệp</h1>
    <p>Nhà cung cấp thấy tên, loại hình và tỉnh/thành của doanh nghiệp khi nhận đơn hàng hoặc yêu cầu báo giá.</p>
  </div>

  <?php if ($locked): ?>
    <div class="status-callout mb-4"><?= e(DEMO_LOCK_MESSAGE) ?></div>
  <?php elseif (isset($errors['form'])): ?>
    <div class="alert alert-danger" role="alert"><?= e($errors['form']) ?></div>
  <?php elseif ($errors): ?>
    <div class="alert alert-danger" role="alert">Vui lòng kiểm tra lại các ô được đánh dấu.</div>
  <?php endif; ?>

  <form class="panel" method="post" action="<?= e(url('buyer/profile.php')) ?>" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <fieldset<?= $locked ? ' disabled' : '' ?>>
    <h2 class="panel-title">Thông tin doanh nghiệp</h2>
    <div class="row g-3">
      <div class="col-md-4"><?= supplier_select('business_type', 'Loại hình', BUYER_TYPES, $old['business_type'], $errors) ?></div>
      <div class="col-md-8"><?= supplier_input('business_name', 'Tên doanh nghiệp', $old['business_name'], $errors, 'maxlength="150"', '', true) ?></div>
      <div class="col-md-4"><?= supplier_input('tax_code', 'Mã số thuế', $old['tax_code'], $errors, 'maxlength="14" inputmode="numeric"', '10 chữ số, chi nhánh thêm -XXX') ?></div>
      <div class="col-md-8"><?= supplier_select('province_id', 'Tỉnh/thành trụ sở', $provinces, $old['province_id'], $errors) ?></div>
      <div class="col-12"><?= supplier_input('address_line', 'Địa chỉ trụ sở', $old['address_line'], $errors, 'maxlength="255" autocomplete="street-address"', 'Số nhà, đường, xã/phường. Địa chỉ nhận hàng quản lý ở Sổ địa chỉ.', true) ?></div>
      <div class="col-12"><?= supplier_input('description', 'Giới thiệu', $old['description'], $errors, 'data-textarea rows="4" maxlength="5000"', 'Quy mô, mặt hàng thường mua, tần suất nhập hàng') ?></div>
    </div>

    <h2 class="panel-title mt-4">Logo</h2>
    <div class="d-flex gap-3 align-items-start">
      <div class="img-preview flex-shrink-0" id="prev_logo"><img src="<?= e(image_src($b['logo'])) ?>" alt="" width="96" height="72"></div>
      <div class="flex-grow-1">
        <label class="form-label" for="f_logo">Tải logo mới</label>
        <input class="form-control<?= is_invalid($errors, 'logo') ?>" type="file" id="f_logo" name="logo"
               accept="image/jpeg,image/png,image/webp" data-avatar-input="prev_logo" data-max-bytes="<?= e((int)config('upload.max_bytes', 2097152)) ?>">
        <?= field_error($errors, 'logo') ?>
        <div class="form-text">JPG, PNG hoặc WEBP, tối đa 2 MB, thu về <?= e(SUPPLIER_LOGO_DIM) ?> px.</div>
        <?php if (!empty($b['logo'])): ?>
          <div class="form-check mt-1">
            <input class="form-check-input" type="checkbox" id="remove_logo" name="remove_logo" value="1">
            <label class="form-check-label" for="remove_logo">Xóa logo hiện tại</label>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <h2 class="panel-title mt-4">Người liên hệ</h2>
    <div class="row g-3">
      <div class="col-md-6"><?= supplier_input('contact_name', 'Người liên hệ', $old['contact_name'], $errors, 'maxlength="100" autocomplete="name"', '', true) ?></div>
      <div class="col-md-6"><?= supplier_input('contact_phone', 'Điện thoại', $old['contact_phone'], $errors, 'type="tel" maxlength="20" autocomplete="tel"', '', true) ?></div>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-4">
      <button class="btn btn-primary" type="submit">Lưu hồ sơ</button>
      <a class="btn btn-link" href="<?= e(url('buyer/index.php')) ?>">Quay lại</a>
    </div>
    </fieldset>
  </form>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
