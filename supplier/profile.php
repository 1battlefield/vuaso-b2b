<?php
/**
 * File: supplier/profile.php
 * Trang hồ sơ nhà cung cấp: trạng thái duyệt (chờ duyệt, đã duyệt, bị từ chối kèm lý do) và
 * thông tin đã khai báo. Đây là trang duy nhất Supplier chưa được duyệt vào được (UC-C02).
 * Giai đoạn 5 thêm form cập nhật hồ sơ trang trại và gửi duyệt lại khi bị từ chối (UC-S01).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_SUPPLIER);
$pdo = db();

$s = db_row(
    $pdo,
    'SELECT s.*, p.name AS province
     FROM suppliers s JOIN provinces p ON p.id = s.province_id
     WHERE s.user_id = ?',
    [(int)$me['id']]
);
if ($s === null) {
    abort(404, 'Không tìm thấy hồ sơ nhà cung cấp của tài khoản này.');
}
$canEdit = app_page_exists('supplier/profile-edit.php');

$page_title  = 'Hồ sơ nhà cung cấp';
$page_layout = 'app';
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Hồ sơ nhà cung cấp</h1>
    <p><?= e($s['business_name']) ?></p>
  </div>

  <?php if ($s['approval_status'] === 'pending'): ?>
    <div class="status-callout mb-4">
      <strong>Hồ sơ đang chờ Admin duyệt.</strong>
      Gửi lúc <?= e(date_vn($s['created_at'], true)) ?>. Bạn sẽ nhận thông báo khi có kết quả; sau khi được duyệt,
      các chức năng đăng bán nông sản, báo giá RFQ và xử lý đơn hàng sẽ mở.
    </div>
  <?php elseif ($s['approval_status'] === 'rejected'): ?>
    <div class="status-callout is-danger mb-4">
      <strong>Hồ sơ chưa được duyệt.</strong>
      <?php if (trim((string)$s['rejection_reason']) !== ''): ?>Lý do: <?= e($s['rejection_reason']) ?>.<?php endif; ?>
      <?= $canEdit ? 'Hãy cập nhật hồ sơ rồi gửi duyệt lại.' : 'Chức năng sửa hồ sơ và gửi duyệt lại có ở Giai đoạn 5.' ?>
    </div>
  <?php else: ?>
    <div class="status-callout is-success mb-4">
      <strong>Hồ sơ đã được duyệt</strong><?php if ($s['reviewed_at']): ?> ngày <?= e(date_vn($s['reviewed_at'])) ?><?php endif; ?>.
      <a href="<?= e(url('supplier/index.php')) ?>">Mở bảng điều khiển</a>
    </div>
  <?php endif; ?>

  <div class="row g-4">
    <div class="col-lg-8">
      <section class="panel" aria-labelledby="infoTitle">
        <h2 class="panel-title" id="infoTitle">Thông tin đã khai báo</h2>
        <dl class="info-list">
          <dt>Tên</dt><dd><?= e($s['business_name']) ?></dd>
          <dt>Loại nhà cung cấp</dt><dd><?= e(SUPPLIER_TYPES[$s['supplier_type']] ?? $s['supplier_type']) ?></dd>
          <dt>Mã số thuế</dt><dd><?= $s['tax_code'] !== null ? e($s['tax_code']) : '<span class="text-body-secondary">Chưa khai báo</span>' ?></dd>
          <dt>Địa chỉ</dt><dd><?= e($s['address_line']) ?>, <?= e($s['province']) ?></dd>
          <dt>Diện tích canh tác</dt><dd><?= $s['farm_area'] !== null ? e(number_vn((float)$s['farm_area'], 2)) . ' ha' : '<span class="text-body-secondary">Chưa khai báo</span>' ?></dd>
          <dt>Người liên hệ</dt><dd><?= e($s['contact_name']) ?>, <?= e($s['contact_phone']) ?></dd>
          <dt>Email liên hệ</dt><dd><?= e($s['contact_email'] ?? $me['email']) ?></dd>
          <dt>Trạng thái</dt><dd><?= label_badge(APPROVAL_LABELS, $s['approval_status']) ?></dd>
        </dl>
        <?php if ($s['description'] !== null && trim((string)$s['description']) !== ''): ?>
          <h3 class="h6 mt-4">Giới thiệu</h3>
          <p class="mb-0"><?= nl2br(e($s['description'])) ?></p>
        <?php endif; ?>
        <?php if ($canEdit): ?>
          <a class="btn btn-primary mt-4" href="<?= e(url('supplier/profile-edit.php')) ?>">Cập nhật hồ sơ</a>
        <?php endif; ?>
      </section>
    </div>
    <div class="col-lg-4">
      <section class="panel" aria-labelledby="nextTitle">
        <h2 class="panel-title" id="nextTitle">Quy trình duyệt</h2>
        <ol class="mb-0 ps-3 upcoming">
          <li>Bạn đăng ký và khai báo thông tin trang trại.</li>
          <li>Admin xem hồ sơ, duyệt hoặc từ chối kèm lý do.</li>
          <li>Bị từ chối thì sửa hồ sơ và gửi duyệt lại.</li>
          <li>Được duyệt thì bắt đầu đăng bán và nhận RFQ.</li>
        </ol>
      </section>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
