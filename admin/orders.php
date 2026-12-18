<?php
/**
 * File: admin/orders.php
 * UC-A09 Giám sát đơn hàng: xem mọi đơn, hủy đơn theo bảng quyền hủy mục 7.1 (dùng lại order_cancel() vai trò admin; đơn đã thanh
 * toán thì hoàn tiền mô phỏng), xác nhận chuyển khoản thay nhà cung cấp (UC-A10). Tab "Đơn bị treo": đơn chờ xác nhận của nhà cung
 * cấp bị khóa hoặc không còn được duyệt, đang giữ chỗ tồn kho mà nhà cung cấp không xử lý được.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_ADMIN);
$pdo = db();
$uid = (int)$me['id'];
$actor = ['role' => 'admin', 'buyer_id' => 0, 'supplier_id' => 0];

$id = (int)query('id');
$order = null;
if ($id > 0) {
    $order = order_find($pdo, $actor, $id);
    if ($order === null) {
        abort(404, 'Không tìm thấy đơn hàng.');
    }
}

if (is_post()) {
    csrf_verify();
    $action = input('action');
    try {
        if ($order === null) {
            throw new BizError('Thao tác không hợp lệ.');
        }
        switch ($action) {
            case 'cancel':
                order_cancel($pdo, $uid, $id, 'cancel', input_raw('reason'));
                flash('success', "Đã hủy đơn {$order['code']}" . ($order['payment_status'] === 'paid' ? ', tiền đã được hoàn (mô phỏng).' : '.'));
                break;
            case 'verify':
                $r = payment_transfer_verify($pdo, $uid, $id, input('received') === '1');
                flash('success', $r === 'paid' ? 'Đã xác nhận nhận tiền, hóa đơn đã được xuất.' : 'Đã báo Buyer chưa nhận được tiền.');
                break;
            default:
                throw new BizError('Thao tác không hợp lệ.');
        }
    } catch (BizError $e) {
        flash('danger', $e->getMessage());
    }
    redirect('admin/orders.php', ['id' => $id]);
}

$status = query('status');
if ($order !== null) {
    $orderLines = order_lines($pdo, $id);
    $orderTimeline = order_timeline($pdo, $id);
    $orderPayments = order_payments($pdo, $id);
    $orderInvoice = order_invoice($pdo, $id);
    $invoiceUrl = url('admin/invoice.php', ['id' => $id]);
    $partyLabel = 'Buyer';
    $partyName = (string)$order['buyer_name'];
    $allowed = order_allowed('admin', $order);
    $supplierState = db_row($pdo, 'SELECT u.status, s.approval_status FROM suppliers s JOIN users u ON u.id = s.user_id WHERE s.id = ?', [(int)$order['supplier_id']]);
    $page_title = 'Đơn ' . $order['code'];
} elseif ($status === 'stuck') {
    $stuck = admin_stuck_orders($pdo);
    $page_title = 'Đơn bị treo';
} else {
    $list = orders_list($pdo, $actor, $status, $status === 'history', max(1, (int)query('page', '1')));
    $pager = pager_links($list['page'], $list['pages'], static fn(int $p): string => url('admin/orders.php', ($status !== '' ? ['status' => $status] : []) + ($p > 1 ? ['page' => $p] : [])));
    $page_title = 'Đơn hàng';
}
$stuckCount = (int)db_one($pdo, "SELECT COUNT(*) FROM orders o JOIN suppliers s ON s.id = o.supplier_id JOIN users u ON u.id = s.user_id
                                 WHERE o.status = 'pending' AND (u.status <> 'active' OR s.approval_status <> 'approved')");
$page_layout = 'app';
$page_scripts = ['js/order.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
<?php if ($order === null): ?>
  <div class="page-head">
    <h1>Đơn hàng</h1>
    <p>Toàn bộ đơn của sàn. Quản trị viên hủy được đơn chưa giao (đơn đã thanh toán thì hoàn tiền mô phỏng) và xác nhận chuyển khoản thay nhà cung cấp.</p>
  </div>
  <ul class="nav nav-tabs mb-3 flex-nowrap overflow-auto">
    <?php foreach (['' => 'Tất cả', 'stuck' => 'Đơn bị treo (' . $stuckCount . ')', 'pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'preparing' => 'Đang chuẩn bị', 'shipping' => 'Đang giao', 'history' => 'Đã kết thúc'] as $k => $label): ?>
      <li class="nav-item"><a class="nav-link text-nowrap<?= $k === $status ? ' active' : '' ?>" href="<?= e(url('admin/orders.php', $k !== '' ? ['status' => $k] : [])) ?>"><?= e($label) ?></a></li>
    <?php endforeach; ?>
  </ul>
  <?php if ($status === 'stuck'): ?>
    <p class="small">Đơn chờ xác nhận của nhà cung cấp bị khóa hoặc không còn được duyệt: nhà cung cấp không đăng nhập hay xử lý được, đơn vẫn giữ chỗ tồn kho.
      Hủy đơn kèm lý do để trả lại số lượng giữ chỗ (Buyer được thông báo).</p>
    <?php if ($stuck === []): ?>
      <?= render_empty('Không có đơn bị treo', 'Mọi đơn chờ xác nhận đều thuộc nhà cung cấp đang hoạt động.') ?>
    <?php else: ?>
      <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Mã đơn</th><th>Nhà cung cấp</th><th>Buyer</th><th>Ngày đặt</th><th class="text-end">Tổng tiền</th></tr></thead>
        <tbody><?php foreach ($stuck as $r): ?>
          <tr><td><a class="fw-semibold" href="<?= e(url('admin/orders.php', ['id' => (int)$r['id']])) ?>"><?= e($r['code']) ?></a></td>
            <td class="text-break"><?= e($r['supplier_name']) ?> <?= $r['supplier_user_status'] !== 'active' ? label_badge(USER_STATUS_LABELS, $r['supplier_user_status']) : label_badge(APPROVAL_LABELS, $r['approval_status']) ?></td>
            <td class="text-break"><?= e($r['buyer_name']) ?></td><td class="text-nowrap"><?= e(date_vn((string)$r['created_at'])) ?></td>
            <td class="text-end num"><?= e(money((float)$r['total_amount'])) ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  <?php elseif ($list['rows'] === []): ?>
    <?= render_empty('Không có đơn', 'Chưa có đơn ở trạng thái này.') ?>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Mã đơn</th><th>Nhà cung cấp</th><th>Buyer</th><th>Ngày đặt</th><th class="text-end">Tổng tiền</th><th>Trạng thái</th><th>Thanh toán</th></tr></thead>
        <tbody>
          <?php foreach ($list['rows'] as $r): ?>
            <tr>
              <td><a class="fw-semibold" href="<?= e(url('admin/orders.php', ['id' => (int)$r['id']])) ?>"><?= e($r['code']) ?></a><?= $r['source'] === 'rfq' ? ' <span class="badge text-bg-light">RFQ</span>' : '' ?></td>
              <td class="text-break"><?= e($r['supplier_name']) ?></td>
              <td class="text-break"><?= e($r['buyer_name']) ?></td>
              <td class="text-nowrap"><?= e(date_vn((string)$r['created_at'])) ?></td>
              <td class="text-end num"><?= e(money((float)$r['total_amount'])) ?></td>
              <td><?= label_badge(ORDER_STATUS_LABELS, $r['status']) ?></td>
              <td><?= label_badge(PAYMENT_STATUS_LABELS, $r['payment_status']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= render_pager($pager) ?>
  <?php endif; ?>
<?php else: ?>
  <div class="page-head">
    <p class="mb-1"><a href="<?= e(url('admin/orders.php')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Đơn hàng</a></p>
    <h1>Đơn <?= e($order['code']) ?> <?= label_badge(ORDER_STATUS_LABELS, $order['status']) ?></h1>
    <p>Đặt lúc <?= e(date_vn((string)$order['created_at'], true)) ?> · nhà cung cấp <?= e($order['supplier_name']) ?></p>
  </div>
  <?php require APP_ROOT . '/includes/layout/order-detail.php'; ?>

    <section class="panel mb-3 order-actions" aria-labelledby="actTitle">
      <h2 class="panel-title" id="actTitle">Thao tác của quản trị viên</h2>
      <?php if ($supplierState['status'] !== 'active' || $supplierState['approval_status'] !== 'approved'): ?>
        <p class="small text-danger">Nhà cung cấp đang <?= $supplierState['status'] !== 'active' ? 'bị khóa' : 'không còn được duyệt' ?>, không tự xử lý được đơn này.</p>
      <?php endif; ?>
      <?php if ($order['payment_status'] === 'pending_verification'): ?>
        <form method="post" class="d-flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="verify">
          <button class="btn btn-success" type="submit" name="received" value="1" data-once>Đã nhận chuyển khoản</button>
          <button class="btn btn-outline-danger" type="submit" name="received" value="0" data-once>Chưa nhận được</button></form>
      <?php endif; ?>
      <?php if ($allowed['cancel'] === null): ?>
        <form method="post" data-confirm="Hủy đơn <?= e($order['code']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel">
          <label class="form-label" for="reason">Lý do hủy</label>
          <textarea class="form-control mb-2" id="reason" name="reason" rows="2" maxlength="255" required></textarea>
          <?php if ($order['payment_status'] === 'paid'): ?><p class="small mb-2">Đơn đã thanh toán: hủy thì hoàn tiền mô phỏng và hủy hóa đơn.</p><?php endif; ?>
          <button class="btn btn-outline-danger" type="submit" data-once>Hủy đơn</button></form>
      <?php elseif (!in_array($order['status'], ['completed', 'rejected', 'cancelled'], true)): ?>
        <p class="small text-body-secondary mb-0"><?= e($allowed['cancel']) ?></p>
      <?php else: ?>
        <p class="small text-body-secondary mb-0">Đơn đã kết thúc.</p>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
