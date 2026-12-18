<?php
/**
 * File: supplier/index.php
 * Bảng điều khiển Nhà cung cấp. Chỉ Supplier đã được duyệt vào được (BR02); Supplier chờ duyệt
 * hoặc bị từ chối được chuyển về supplier/profile.php. Mọi truy vấn lọc theo supplier_id lấy từ
 * phiên đăng nhập (BR04), nên không xem được số liệu của nhà cung cấp khác.
 * Giai đoạn 5 thêm lối tắt tới nông sản, đợt dư thừa, mùa vụ và số nông sản đang bị Admin ẩn.
 * Giai đoạn 11 (UC-S13): khối thống kê bán hàng includes/layout/stats-block.php (doanh thu = đơn hoàn thành theo ngày hoàn thành, BR34).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_approved_supplier();
$pdo = db();
$sid = (int)$me['supplier_id'];
rfq_expire_due($pdo);   // UC-X05

$supplier = db_row(
    $pdo,
    'SELECT s.business_name, s.supplier_type, s.rating_avg, s.rating_count, p.name AS province
     FROM suppliers s JOIN provinces p ON p.id = s.province_id WHERE s.id = ?',
    [$sid]
);
$products = db_row(
    $pdo,
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status = 'active' AND is_hidden = 0 AND stock_quantity - reserved_quantity > 0), 0) AS selling,
            COALESCE(SUM(status = 'active' AND stock_quantity - reserved_quantity <= 0), 0) AS sold_out
     FROM products WHERE supplier_id = ? AND status <> 'archived'",
    [$sid]
);
$surplusActive = (int)db_one(
    $pdo,
    'SELECT COUNT(*) FROM surplus_products sp JOIN products p ON p.id = sp.product_id
     WHERE p.supplier_id = ? AND sp.is_closed = 0 AND sp.remaining_quantity > 0 AND sp.start_at <= NOW() AND sp.end_at > NOW()',
    [$sid]
);
$hiddenCount = (int)db_one($pdo, "SELECT COUNT(*) FROM products WHERE supplier_id = ? AND is_hidden = 1 AND status <> 'archived'", [$sid]);
$seasonalOpen = (int)db_one($pdo, "SELECT COUNT(*) FROM seasonal_supplies WHERE supplier_id = ? AND status = 'open'", [$sid]);
$rfqInvites = (int)db_one(
    $pdo,
    "SELECT COUNT(*) FROM rfq_suppliers rs JOIN rfqs r ON r.id = rs.rfq_id
     WHERE rs.supplier_id = ? AND rs.status IN ('invited', 'viewed') AND r.status = 'open' AND r.expires_at > NOW()",
    [$sid]
);
$quotesMyTurn = (int)db_one($pdo, "SELECT COUNT(*) FROM quotations q JOIN rfqs r ON r.id = q.rfq_id
                                   WHERE q.supplier_id = ? AND q.status = 'waiting_supplier' AND r.status = 'open'", [$sid]);
$orderCounts = array_fill_keys(array_keys(ORDER_STATUS_LABELS), 0);
foreach (db_all($pdo, 'SELECT status, COUNT(*) AS n FROM orders WHERE supplier_id = ? GROUP BY status', [$sid]) as $row) {
    $orderCounts[$row['status']] = (int)$row['n'];
}
$recentOrders = db_all(
    $pdo,
    'SELECT o.id, o.code, o.status, o.total_amount, o.created_at, b.business_name AS buyer
     FROM orders o JOIN buyers b ON b.id = o.buyer_id
     WHERE o.supplier_id = ?
     ORDER BY o.created_at DESC, o.id DESC
     LIMIT 6',
    [$sid]
);

$page_title  = 'Bảng điều khiển nhà cung cấp';
$page_layout = 'app';
$page_scripts = ['vendor/chartjs/chart.umd.min.js', 'js/charts.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1><?= e($supplier['business_name']) ?></h1>
    <p><?= e(SUPPLIER_TYPES[$supplier['supplier_type']] ?? '') ?>, <?= e($supplier['province']) ?>.
      Đánh giá <?= e(number_vn((float)$supplier['rating_avg'], 1)) ?>/5 từ <?= e(number_vn((float)$supplier['rating_count'])) ?> nhận xét.</p>
  </div>

  <div class="stats mb-4">
    <div class="stat">
      <div class="stat__value"><?= e(number_vn((float)$products['selling'])) ?></div>
      <div class="stat__label">Nông sản đang bán</div>
      <div class="stat__detail"><?= e(number_vn((float)$products['total'])) ?> nông sản, <?= e(number_vn((float)$products['sold_out'])) ?> hết hàng</div>
    </div>
    <div class="stat">
      <div class="stat__value"><?= e(number_vn($surplusActive)) ?></div>
      <div class="stat__label">Đợt dư thừa đang mở</div>
    </div>
    <div class="stat">
      <div class="stat__value"><?= e(number_vn($rfqInvites)) ?></div>
      <div class="stat__label">RFQ đang chờ báo giá</div>
      <?php if (app_page_exists('supplier/rfqs.php')): ?>
        <div class="stat__detail"><a href="<?= e(url('supplier/rfqs.php')) ?>">Xem lời mời</a> · <a href="<?= e(url('supplier/quotations.php', ['status' => 'waiting_supplier'])) ?>"><?= e(number_vn($quotesMyTurn)) ?> báo giá chờ bạn</a></div>
      <?php endif; ?>
    </div>
    <div class="stat">
      <div class="stat__value"><?= e(number_vn($orderCounts['pending'])) ?></div>
      <div class="stat__label">Đơn chờ xác nhận</div>
      <div class="stat__detail"><?= e(number_vn($orderCounts['confirmed'] + $orderCounts['preparing'] + $orderCounts['shipping'])) ?> đơn đang xử lý</div>
    </div>
  </div>

  <div class="d-flex flex-wrap gap-2 mb-4">
    <a class="btn btn-primary" href="<?= e(url('supplier/product-edit.php')) ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm nông sản</a>
    <a class="btn btn-outline-primary" href="<?= e(url('supplier/products.php')) ?>">Nông sản của tôi</a>
    <a class="btn btn-outline-primary" href="<?= e(url('supplier/surplus.php')) ?>">Đăng bán dư thừa</a>
    <a class="btn btn-outline-primary" href="<?= e(url('supplier/seasonal.php')) ?>">Nguồn cung mùa vụ (<?= e(number_vn($seasonalOpen)) ?> đang đăng)</a>
    <a class="btn btn-outline-secondary" href="<?= e(url('supplier/profile-edit.php')) ?>">Cập nhật hồ sơ</a>
  </div>
  <?php if ($hiddenCount > 0): ?>
    <div class="status-callout is-danger mb-4"><?= e(number_vn($hiddenCount)) ?> nông sản đang bị Admin ẩn.
      <a href="<?= e(url('supplier/products.php')) ?>">Xem lý do</a></div>
  <?php endif; ?>

  <?php $statsRole = 'supplier'; $statsOwner = $sid; require APP_ROOT . '/includes/layout/stats-block.php'; ?>

  <section class="panel" aria-labelledby="ordersTitle">
    <h2 class="panel-title" id="ordersTitle">Đơn hàng gần đây</h2>
    <?php if (!$recentOrders): ?>
      <p class="text-body-secondary mb-0">Chưa có đơn hàng nào.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th scope="col">Mã đơn</th><th scope="col">Doanh nghiệp đặt</th><th scope="col">Ngày đặt</th><th scope="col" class="text-end">Tổng tiền</th><th scope="col">Trạng thái</th></tr></thead>
          <tbody>
            <?php foreach ($recentOrders as $o): ?>
              <tr>
                <td><a class="fw-semibold" href="<?= e(url('supplier/orders.php', ['id' => (int)$o['id']])) ?>"><?= e($o['code']) ?></a></td>
                <td><?= e($o['buyer']) ?></td>
                <td><?= e(date_vn($o['created_at'])) ?></td>
                <td class="text-end text-nowrap"><?= e(money((float)$o['total_amount'])) ?></td>
                <td><?= label_badge(ORDER_STATUS_LABELS, $o['status']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
