<?php
/**
 * File: auth/register.php
 * Đăng ký tài khoản (UC-C01, QT1). Khách chọn vai trò ở hai thẻ đầu trang (đổi bằng ?role=):
 *   - Doanh nghiệp thu mua (Buyer): tài khoản hoạt động ngay.
 *   - Nhà cung cấp (Supplier): hồ sơ chờ Admin duyệt; vẫn đăng nhập được để xem trạng thái.
 * Kiểm tra dữ liệu và tạo tài khoản nằm trong includes/account.php.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me = auth_user();
if ($me !== null) {
    redirect(dashboard_path($me));
}

$role = is_post() ? input('role') : query('role', ROLE_BUYER);
if ($role !== ROLE_SUPPLIER) {
    $role = ROLE_BUYER;
}
$old    = ['role' => $role];
$errors = [];

if (is_post()) {
    csrf_verify();
    $old = array_map(static function ($v) {
        return is_string($v) ? $v : '';
    }, $_POST);
    unset($old['password'], $old['password_confirmation'], $old['_csrf']);
    $old['role'] = $role;

    if (input('website') !== '') {
        // Ô "website" bị ẩn với người thật; có giá trị nghĩa là bot tự điền form
        $errors['form'] = 'Không tạo được tài khoản. Vui lòng thử lại.';
    } else {
        $pdo = db();
        $v = account_validate_registration($pdo, array_merge($_POST, ['role' => $role]));
        if ($v->fails()) {
            $errors = $v->errors();
        } else {
            try {
                $userId = account_register($pdo, $v->data());
                $user = auth_load_user($pdo, $userId);
                auth_login($user);
                if ($role === ROLE_SUPPLIER) {
                    flash('success', 'Đăng ký thành công. Hồ sơ nhà cung cấp đang chờ Admin duyệt; bạn sẽ nhận thông báo khi có kết quả.');
                } else {
                    flash('success', 'Đăng ký thành công. Chào mừng ' . display_name($user) . ' đến với VựaSố.');
                }
                redirect(dashboard_path($user));
            } catch (BizError $e) {
                $errors['email'] = $e->getMessage();
            }
        }
    }
}

$provinces = provinces_grouped(db());
$isSupplier = $role === ROLE_SUPPLIER;
$val = static function (string $key) use ($old): string {
    return (string)($old[$key] ?? '');
};

$page_title  = 'Đăng ký tài khoản';
$page_layout = 'auth';
require APP_ROOT . '/includes/layout/header.php';
?>
<section class="auth-section">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-lg-8 col-xl-7">
        <div class="auth-card">
          <h1>Tạo tài khoản VựaSố</h1>
          <p class="text-body-secondary mb-0">Chọn vai trò trước, mỗi tài khoản mang đúng một vai trò.</p>

          <nav class="role-tabs" aria-label="Chọn loại tài khoản">
            <a class="role-tab" href="<?= e(url('auth/register.php', ['role' => ROLE_BUYER])) ?>"
               <?= !$isSupplier ? 'aria-current="page"' : '' ?>>
              <strong><i class="bi bi-basket me-2" aria-hidden="true"></i>Tôi cần mua nông sản</strong>
              <span>Nhà hàng, siêu thị, cửa hàng thực phẩm, cơ sở chế biến. Dùng được ngay sau khi đăng ký.</span>
            </a>
            <a class="role-tab" href="<?= e(url('auth/register.php', ['role' => ROLE_SUPPLIER])) ?>"
               <?= $isSupplier ? 'aria-current="page"' : '' ?>>
              <strong><i class="bi bi-flower1 me-2" aria-hidden="true"></i>Tôi muốn bán nông sản</strong>
              <span>Trang trại, hợp tác xã, nhà phân phối. Hồ sơ cần Admin duyệt trước khi đăng bán.</span>
            </a>
          </nav>

          <?php if (isset($errors['form'])): ?>
            <div class="alert alert-danger" role="alert"><?= e($errors['form']) ?></div>
          <?php elseif ($errors): ?>
            <div class="alert alert-danger" role="alert">Vui lòng kiểm tra lại <?= count($errors) ?> ô được đánh dấu bên dưới.</div>
          <?php endif; ?>

          <form method="post" action="<?= e(url('auth/register.php')) ?>" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="role" value="<?= e($role) ?>">
            <div class="d-none" aria-hidden="true">
              <label for="website">Website</label>
              <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
            </div>

            <h2 class="form-section-title mt-0 pt-0 border-0">Thông tin đăng nhập</h2>
            <div class="row g-3">
              <div class="col-12">
                <label class="form-label" for="email">Email<span class="required-mark" aria-hidden="true">*</span></label>
                <input class="form-control<?= is_invalid($errors, 'email') ?>" type="email" id="email" name="email"
                       value="<?= e($val('email')) ?>" maxlength="191" autocomplete="email" required>
                <?= field_error($errors, 'email') ?>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="password">Mật khẩu<span class="required-mark" aria-hidden="true">*</span></label>
                <div class="input-group has-validation">
                  <input class="form-control<?= is_invalid($errors, 'password') ?>" type="password" id="password" name="password"
                         minlength="<?= e((int)config('security.password_min', 8)) ?>" autocomplete="new-password"
                         aria-describedby="passwordHelp" required>
                  <button class="btn btn-reveal" type="button" data-reveal-password="password"
                          aria-label="Hiện mật khẩu" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
                  <?= field_error($errors, 'password') ?>
                </div>
                <div class="form-text" id="passwordHelp">Ít nhất <?= e((int)config('security.password_min', 8)) ?> ký tự.</div>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="password_confirmation">Nhập lại mật khẩu<span class="required-mark" aria-hidden="true">*</span></label>
                <input class="form-control<?= is_invalid($errors, 'password_confirmation') ?>" type="password"
                       id="password_confirmation" name="password_confirmation" autocomplete="new-password" required>
                <?= field_error($errors, 'password_confirmation') ?>
              </div>
            </div>

            <h2 class="form-section-title">Người liên hệ</h2>
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label" for="full_name">Họ tên<span class="required-mark" aria-hidden="true">*</span></label>
                <input class="form-control<?= is_invalid($errors, 'full_name') ?>" id="full_name" name="full_name"
                       value="<?= e($val('full_name')) ?>" maxlength="100" autocomplete="name" required>
                <?= field_error($errors, 'full_name') ?>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="phone">Số điện thoại<span class="required-mark" aria-hidden="true">*</span></label>
                <input class="form-control<?= is_invalid($errors, 'phone') ?>" type="tel" id="phone" name="phone"
                       value="<?= e($val('phone')) ?>" maxlength="20" autocomplete="tel" placeholder="0912345678" required>
                <?= field_error($errors, 'phone') ?>
              </div>
            </div>

            <h2 class="form-section-title"><?= $isSupplier ? 'Trang trại, hợp tác xã hoặc doanh nghiệp' : 'Doanh nghiệp' ?></h2>
            <div class="row g-3">
              <div class="col-12">
                <label class="form-label" for="business_name"><?= $isSupplier ? 'Tên trang trại, hợp tác xã hoặc doanh nghiệp' : 'Tên doanh nghiệp' ?><span class="required-mark" aria-hidden="true">*</span></label>
                <input class="form-control<?= is_invalid($errors, 'business_name') ?>" id="business_name" name="business_name"
                       value="<?= e($val('business_name')) ?>" maxlength="150" autocomplete="organization" required>
                <?= field_error($errors, 'business_name') ?>
              </div>
              <div class="col-md-6">
                <?php if ($isSupplier): ?>
                  <label class="form-label" for="supplier_type">Loại nhà cung cấp<span class="required-mark" aria-hidden="true">*</span></label>
                  <select class="form-select<?= is_invalid($errors, 'supplier_type') ?>" id="supplier_type" name="supplier_type" required>
                    <?php foreach (SUPPLIER_TYPES as $code => $label): ?>
                      <option value="<?= e($code) ?>"<?= selected($val('supplier_type') ?: 'producer', $code) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <?= field_error($errors, 'supplier_type') ?>
                <?php else: ?>
                  <label class="form-label" for="business_type">Loại hình<span class="required-mark" aria-hidden="true">*</span></label>
                  <select class="form-select<?= is_invalid($errors, 'business_type') ?>" id="business_type" name="business_type" required>
                    <?php foreach (BUYER_TYPES as $code => $label): ?>
                      <option value="<?= e($code) ?>"<?= selected($val('business_type') ?: 'restaurant', $code) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <?= field_error($errors, 'business_type') ?>
                <?php endif; ?>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="tax_code">Mã số thuế <span class="text-body-secondary fw-normal">(nếu có)</span></label>
                <input class="form-control<?= is_invalid($errors, 'tax_code') ?>" id="tax_code" name="tax_code"
                       value="<?= e($val('tax_code')) ?>" maxlength="14" inputmode="numeric" placeholder="0312345678">
                <?= field_error($errors, 'tax_code') ?>
              </div>
              <div class="col-md-5">
                <label class="form-label" for="province_id">Tỉnh/thành<span class="required-mark" aria-hidden="true">*</span></label>
                <select class="form-select<?= is_invalid($errors, 'province_id') ?>" id="province_id" name="province_id" required>
                  <option value="">Chọn tỉnh/thành</option>
                  <?php foreach ($provinces as $region => $items): ?>
                    <optgroup label="<?= e($region) ?>">
                      <?php foreach ($items as $p): ?>
                        <option value="<?= e($p['id']) ?>"<?= selected($val('province_id'), $p['id']) ?>><?= e($p['name']) ?></option>
                      <?php endforeach; ?>
                    </optgroup>
                  <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'province_id') ?>
              </div>
              <div class="col-md-7">
                <label class="form-label" for="address_line">Địa chỉ chi tiết<span class="required-mark" aria-hidden="true">*</span></label>
                <input class="form-control<?= is_invalid($errors, 'address_line') ?>" id="address_line" name="address_line"
                       value="<?= e($val('address_line')) ?>" maxlength="255" autocomplete="street-address"
                       placeholder="Số nhà, đường hoặc thôn, xã/phường" required>
                <?= field_error($errors, 'address_line') ?>
              </div>
            </div>

            <?php if ($isSupplier): ?>
              <p class="status-callout mt-4 mb-0">
                Sau khi đăng ký, Admin xem hồ sơ và duyệt hoặc từ chối kèm lý do. Trong lúc chờ, bạn vẫn đăng nhập được
                để xem trạng thái hồ sơ; chức năng đăng bán và báo giá mở khi hồ sơ được duyệt.
              </p>
            <?php endif; ?>

            <div class="d-flex flex-wrap align-items-center gap-3 mt-4">
              <button class="btn btn-primary btn-lg" type="submit">Tạo tài khoản</button>
              <span>Đã có tài khoản? <a href="<?= e(url('auth/login.php')) ?>">Đăng nhập</a></span>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
</section>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
