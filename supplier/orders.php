<?php
/**
 * File: supplier/orders.php
 * UC-S10 Xử lý đơn (xác nhận, từ chối, chuẩn bị, giao, hoàn thành, hủy theo bảng quyền hủy), UC-S11 đối soát chuyển khoản,
 * UC-S12 lịch sử bán hàng (tab "Lịch sử"). Chỉ đơn của nhà cung cấp đang đăng nhập (khác thì 404); mọi thao tác kiểm tra lại
 * quyền và trạng thái trong transaction (order.php), nút trên trang chỉ để hiện.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_approved_supplier();
$pdo = db();
$uid = (int)$me['id'];
$actor = ['role' => 'supplier', 'buyer_id' => 0, 'supplier_id' => (int)$me['supplier_id']];

$id = (int)query('id');
$order = null;
if ($id > 0) {
    $order = order_find($pdo, $actor, $id);
    if ($order === null) {
        abort(404, 'Không tìm thấy đơn hàng của bạn.');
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
            case 'confirm':
                order_confirm($pdo, $uid, $id);
                flash('success', "Đã xác nhận đơn {$order['code']}, tồn kho đã được trừ.");
                break;
            case 'reject':
            case 'cancel':
                order_cancel($pdo, $uid, $id, $action, input_raw('reason'));
                flash('success', $action === 'reject' ? "Đã từ chối đơn {$order['code']}." : "Đã hủy đơn {$order['code']}.");
                break;
            case 'prepare':
            case 'ship':
            case 'complete':
                $to = order_advance($pdo, $uid, $id, $action, input('cash_collected') === '1');
                flash('success', "Đơn {$order['code']}: " . label_text(ORDER_STATUS_LABELS, $to) . '.');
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
    redirect('supplier/orders.php', ['id' => $id]);
}

if ($order !== null) {
    $orderLines = order_lines($pdo, $id);
    $orderTimeline = order_timeline($pdo, $id);
    $orderPayments = order_payments($pdo, $id);
    $orderInvoice = order_invoice($pdo, $id);
    $invoiceUrl = url('supplier/invoice.php', ['id' => $id]);
    $partyLabel = 'Buyer';
    $partyName = (string)$order['buyer_name'];
    $allowed = order_allowed('supplier', $order);
    $hidden = array_filter($orderLines, static fn(array $d): bool => (int)($d['product_hidden'] ?? 0) === 1);
    $page_title = 'Đơn ' . $order['code'];
} else {
    $status = query('status');
    $list = orders_list($pdo, $actor, $status, $status === 'history', max(1, (int)query('page', '1')));
    $pager = pager_links($list['page'], $list['pages'], static fn(int $p): string => url('supplier/orders.php', ($status !== '' ? ['status' => $status] : []) + ($p > 1 ? ['page' => $p] : [])));
    $page_title = 'Đơn hàng';
}
$page_layout = 'app';
$page_scripts = ['js/order.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
<?php if ($order === null): ?>
  <div class="page-head">
    <h1>Đơn hàng</h1>
    <p>Đơn chờ xác nhận đang giữ chỗ tồn kho của bạn; xác nhận thì trừ tồn kho, từ chối thì trả lại số lượng giữ chỗ.</p>
  </div>
  <ul class="nav nav-tabs mb-3 flex-nowrap overflow-auto">
    <?php foreach (['' => 'Tất cả', 'pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'preparing' => 'Đang chuẩn bị', 'shipping' => 'Đang giao', 'history' => 'Lịch sử bán hàng'] as $k => $label): ?>
      <li class="nav-item"><a class="nav-link text-nowrap<?= $k === $status ? ' active' : '' ?>" href="<?= e(url('supplier/orders.php', $k !== '' ? ['status' => $k] : [])) ?>"><?= e($label) ?></a></li>
    <?php endforeach; ?>
  </ul>
  <?php if ($list['rows'] === []): ?>
    <?= render_empty('Chưa có đơn hàng', 'Đơn từ giỏ hàng của Buyer và đơn từ báo giá được chấp nhận sẽ hiện ở đây.') ?>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Mã đơn</th><th>Buyer</th><th>Ngày đặt</th><th class="text-end">Tổng tiền</th><th>Trạng thái</th><th>Thanh toán</th></tr></thead>
        <tbody>
          <?php foreach ($list['rows'] as $r): ?>
            <tr>
              <td><a class="fw-semibold" href="<?= e(url('supplier/orders.php', ['id' => (int)$r['id']])) ?>"><?= e($r['code']) ?></a><?= $r['source'] === 'rfq' ? ' <span class="badge text-bg-light">RFQ</span>' : '' ?></td>
              <td><?= e($r['buyer_name']) ?></td>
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
    <p class="mb-1"><a href="<?= e(url('supplier/orders.php')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Đơn hàng</a></p>
    <h1>Đơn <?= e($order['code']) ?> <?= label_badge(ORDER_STATUS_LABELS, $order['status']) ?></h1>
    <p>Đặt lúc <?= e(date_vn((string)$order['created_at'], true)) ?></p>
  </div>
  <?php require APP_ROOT . '/includes/layout/order-detail.php'; ?>

    <section class="panel mb-3 order-actions" aria-labelledby="actTitle">
      <h2 class="panel-title" id="actTitle">Thao tác</h2>
      <?php if ($allowed['confirm'] === null): ?>
        <?php if ($hidden !== []): ?>
          <p class="small text-danger mb-0">Có nông sản đang bị quản trị viên ẩn nên chưa xác nhận được; bạn có thể từ chối đơn kèm lý do.</p>
        <?php else: ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="confirm">
            <button class="btn btn-primary" type="submit" data-once>Xác nhận đơn (trừ tồn kho)</button></form>
        <?php endif; ?>
      <?php endif; ?>
      <?php foreach (['prepare' => 'Chuyển sang Đang chuẩn bị', 'ship' => 'Chuyển sang Đang giao'] as $a => $label): ?>
        <?php if ($allowed[$a] === null): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="<?= e($a) ?>">
            <button class="btn btn-primary" type="submit" data-once><?= e($label) ?></button></form>
        <?php elseif ($a === 'ship' && $order['status'] === 'preparing'): ?>
          <p class="small text-body-secondary mb-0"><?= e($allowed[$a]) ?></p>
        <?php endif; ?>
      <?php endforeach; ?>
      <?php if ($allowed['complete'] === null): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="complete">
          <?php if ($order['payment_method'] === 'cod'): ?>
            <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="cash_collected" value="1" id="cash" required>
              <label class="form-check-label" for="cash">Đã giao hàng và thu đủ <?= e(money((float)$order['total_amount'])) ?></label></div>
          <?php endif; ?>
          <button class="btn btn-success" type="submit" data-once>Hoàn thành đơn</button></form>
      <?php endif; ?>
      <?php if ($order['payment_status'] === 'pending_verification'): ?>
        <form method="post" class="d-flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="verify">
          <button class="btn btn-success" type="submit" name="received" value="1" data-once>Đã nhận chuyển khoản</button>
          <button class="btn btn-outline-danger" type="submit" name="received" value="0" data-once>Chưa nhận được</button></form>
      <?php endif; ?>
      <?php foreach (['reject' => 'Từ chối đơn', 'cancel' => 'Hủy đơn'] as $a => $label): ?>
        <?php if ($allowed[$a] === null): ?>
          <form method="post" data-confirm="<?= e($label . ' ' . $order['code']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="<?= e($a) ?>">
            <label class="form-label" for="reason-<?= e($a) ?>">Lý do <?= $a === 'reject' ? 'từ chối' : 'hủy' ?></label>
            <textarea class="form-control mb-2" id="reason-<?= e($a) ?>" name="reason" rows="2" maxlength="255" required></textarea>
            <button class="btn btn-outline-danger" type="submit" data-once><?= e($label) ?></button></form>
        <?php endif; ?>
      <?php endforeach; ?>
      <?php if (in_array($order['status'], ['completed', 'rejected', 'cancelled'], true)): ?>
        <p class="small text-body-secondary mb-0">Đơn đã kết thúc.</p>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
