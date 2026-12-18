<?php
/**
 * File: buyer/index.php
 * Bảng điều khiển Doanh nghiệp thu mua. Mọi truy vấn lọc theo buyer_id lấy từ phiên đăng nhập
 * (BR04). Giai đoạn 6 thêm lối tắt tới yêu thích, sổ địa chỉ, hồ sơ; Giai đoạn 8 giỏ hàng;
 * Giai đoạn 11 (UC-B15): khối thống kê mua hàng includes/layout/stats-block.php (chi tiêu = đơn hoàn thành theo ngày hoàn thành, BR34).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_BUYER);
$pdo = db();
$bid = (int)$me['buyer_id'];
rfq_expire_due($pdo);   // UC-X05: số liệu RFQ không tính RFQ đã quá hạn

$buyer = db_row(
    $pdo,
    'SELECT b.business_name, b.business_type, p.name AS province
     FROM buyers b JOIN provinces p ON p.id = b.province_id WHERE b.id = ?',
    [$bid]
);
$orderCounts = array_fill_keys(array_keys(ORDER_STATUS_LABELS), 0);
foreach (db_all($pdo, 'SELECT status, COUNT(*) AS n FROM orders WHERE buyer_id = ? GROUP BY status', [$bid]) as $row) {
    $orderCounts[$row['status']] = (int)$row['n'];
}
$spent = (float)db_one($pdo, "SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE buyer_id = ? AND status = 'completed'", [$bid]);
$rfqOpen = (int)db_one($pdo, "SELECT COUNT(*) FROM rfqs WHERE buyer_id = ? AND status = 'open' AND expires_at > NOW()", [$bid]);
$quotesWaiting = (int)db_one(
    $pdo,
    "SELECT COUNT(*) FROM quotations q JOIN rfqs r ON r.id = q.rfq_id
     WHERE r.buyer_id = ? AND q.status = 'waiting_buyer' AND r.status = 'open'",
    [$bid]
);
$favorites = (int)db_one($pdo, 'SELECT COUNT(*) FROM favorites WHERE buyer_id = ?', [$bid]);
$addressCount = (int)db_one($pdo, 'SELECT COUNT(*) FROM buyer_addresses WHERE buyer_id = ?', [$bid]);
$recentOrders = db_all(
    $pdo,
    'SELECT o.id, o.code, o.status, o.total_amount, o.created_at, s.business_name AS supplier
     FROM orders o JOIN suppliers s ON s.id = o.supplier_id
     WHERE o.buyer_id = ?
     ORDER BY o.created_at DESC, o.id DESC
     LIMIT 6',
    [$bid]
);

$page_title  = 'Bảng điều khiển doanh nghiệp';
$page_layout = 'app';
$page_scripts = ['vendor/chartjs/chart.umd.min.js', 'js/charts.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1><?= e($buyer['business_name']) ?></h1>
    <p><?= e(BUYER_TYPES[$buyer['business_type']] ?? '') ?>, <?= e($buyer['province']) ?>.</p>
  </div>

  <div class="d-flex flex-wrap gap-2 mb-4">
    <?php foreach (['marketplace/' => ['bi-shop', 'Tìm nông sản'], 'buyer/rfq-create.php' => ['bi-send', 'Tạo RFQ'],
                    'buyer/quotations.php' => ['bi-chat-square-text', 'Báo giá nhận được'], 'buyer/favorites.php' => ['bi-heart', 'Yêu thích'],
                    'buyer/addresses.php' => ['bi-geo-alt', 'Sổ địa chỉ'], 'buyer/profile.php' => ['bi-building', 'Hồ sơ doanh nghiệp']] as $path => [$icon, $label]): ?>
      <?php if (app_page_exists($path)): ?>
        <a class="btn btn-outline-primary btn-sm" href="<?= e(url($path)) ?>"><i class="bi <?= e($icon) ?>" aria-hidden="true"></i> <?= e($label) ?></a>
      <?php endif; ?>
    <?php endforeach; ?>
    <?php if ($addressCount === 0): ?>
      <span class="small text-body-secondary align-self-center">Bạn chưa có địa chỉ nhận hàng: thêm ở Sổ địa chỉ để đặt hàng nhanh hơn.</span>
    <?php endif; ?>
  </div>

  <div class="stats mb-4">
    <div class="stat">
      <div class="stat__value"><?= e(number_vn($orderCounts['pending'] + $orderCounts['confirmed'] + $orderCounts['preparing'] + $orderCounts['shipping'])) ?></div>
      <div class="stat__label">Đơn đang xử lý</div>
      <div class="stat__detail"><?= e(number_vn($orderCounts['completed'])) ?> đơn đã hoàn thành</div>
    </div>
    <div class="stat">
      <div class="stat__value"><?= e(number_vn($rfqOpen)) ?></div>
      <div class="stat__label">Yêu cầu báo giá đang mở</div>
      <div class="stat__detail"><?= e(number_vn($quotesWaiting)) ?> báo giá chờ bạn phản hồi</div>
    </div>
    <div class="stat">
      <div class="stat__value stat__value--money"><?= e(money($spent)) ?></div>
      <div class="stat__label">Đã mua (đơn hoàn thành)</div>
    </div>
    <div class="stat">
      <div class="stat__value"><?= e(number_vn($favorites)) ?></div>
      <div class="stat__label">Mục yêu thích</div>
    </div>
  </div>

  <?php $statsRole = 'buyer'; $statsOwner = $bid; require APP_ROOT . '/includes/layout/stats-block.php'; ?>

  <section class="panel" aria-labelledby="ordersTitle">
    <h2 class="panel-title" id="ordersTitle">Đơn hàng gần đây</h2>
    <?php if (!$recentOrders): ?>
      <p class="text-body-secondary mb-0">Bạn chưa có đơn hàng nào.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th scope="col">Mã đơn</th><th scope="col">Nhà cung cấp</th><th scope="col">Ngày đặt</th><th scope="col" class="text-end">Tổng tiền</th><th scope="col">Trạng thái</th></tr></thead>
          <tbody>
            <?php foreach ($recentOrders as $o): ?>
              <tr>
                <td><a class="fw-semibold" href="<?= e(url('buyer/orders.php', ['id' => (int)$o['id']])) ?>"><?= e($o['code']) ?></a></td>
                <td><?= e($o['supplier']) ?></td>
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
