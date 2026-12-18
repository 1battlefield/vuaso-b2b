<?php
/**
 * File: admin/payments.php
 * UC-A10 Theo dõi thanh toán: mọi lần thanh toán của sàn, lọc theo trạng thái và phương thức. Thao tác (xác nhận chuyển khoản thay
 * nhà cung cấp, hủy đơn đã thanh toán để hoàn tiền mô phỏng) làm ở trang chi tiết đơn admin/orders.php?id=…, cùng một hàm ghi.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_ADMIN);
$pdo = db();

$status = query('status');
$method = query('method');
$list = admin_payments($pdo, $status, $method, max(1, (int)query('page', '1')));
$filters = array_filter(['status' => $status, 'method' => $method], static fn($v): bool => $v !== '');
$pager = pager_links($list['page'], $list['pages'], static fn(int $p): string => url('admin/payments.php', $filters + ($p > 1 ? ['page' => $p] : [])));
$sum = db_all($pdo, 'SELECT status, COUNT(*) AS n, SUM(amount) AS total FROM payments GROUP BY status');

$page_title = 'Thanh toán';
$page_layout = 'app';
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Thanh toán</h1>
    <p>Thanh toán mô phỏng, không có giao dịch tiền thật. Giao dịch "Chờ đối soát" xác nhận ở trang chi tiết đơn; hủy đơn đã thanh toán thì hoàn tiền mô phỏng.</p>
  </div>
  <div class="row g-2 mb-3">
    <?php foreach ($sum as $s): ?>
      <div class="col-6 col-md-4 col-lg-2"><div class="panel h-100 small"><?= label_badge(PAYMENT_STATUS_LABELS, $s['status']) ?>
        <div class="fw-semibold mt-1"><?= (int)$s['n'] ?> giao dịch</div><div class="num"><?= e(money((float)$s['total'])) ?></div></div></div>
    <?php endforeach; ?>
  </div>
  <form class="row g-2 align-items-end mb-3" method="get">
    <div class="col-6 col-sm-4 col-lg-3"><label class="form-label" for="status">Trạng thái</label>
      <select class="form-select" id="status" name="status"><option value="">Tất cả</option>
        <?php foreach (PAYMENT_STATUS_LABELS as $k => $v): ?><option value="<?= e($k) ?>"<?= $k === $status ? ' selected' : '' ?>><?= e($v[0]) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-sm-4 col-lg-3"><label class="form-label" for="method">Phương thức</label>
      <select class="form-select" id="method" name="method"><option value="">Tất cả</option>
        <?php foreach (order_methods() as $k => $v): ?><option value="<?= e($k) ?>"<?= $k === $method ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="col-sm-4 col-lg-2"><button class="btn btn-primary w-100" type="submit">Lọc</button></div>
  </form>
  <?php if ($list['rows'] === []): ?>
    <?= render_empty('Không có giao dịch', 'Thử bỏ bớt điều kiện lọc.') ?>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Đơn</th><th>Buyer → Nhà cung cấp</th><th>Phương thức</th><th class="text-end">Số tiền</th><th>Trạng thái</th><th>Mã giao dịch</th><th>Cập nhật</th></tr></thead>
        <tbody>
          <?php foreach ($list['rows'] as $p): ?>
            <tr>
              <td><a class="fw-semibold" href="<?= e(url('admin/orders.php', ['id' => (int)$p['order_id']])) ?>"><?= e($p['order_code']) ?></a></td>
              <td class="text-break small"><?= e($p['buyer_name']) ?> → <?= e($p['supplier_name']) ?></td>
              <td><?= e(order_methods()[$p['method']] ?? $p['method']) ?></td>
              <td class="text-end num"><?= e(money((float)$p['amount'])) ?></td>
              <td><?= label_badge(PAYMENT_STATUS_LABELS, $p['status']) ?></td>
              <td class="text-break small"><?= e($p['transaction_code'] ?? $p['bank_reference'] ?? '—') ?></td>
              <td class="text-nowrap small"><?= e(date_vn((string)$p['updated_at'], true)) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= render_pager($pager) ?>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
