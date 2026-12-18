<?php
/**
 * File: buyer/orders.php
 * UC-B06 Theo dõi, hủy đơn; UC-B07 Thanh toán (mô phỏng); lịch sử mua hàng.
 * - Không có ?id: danh sách đơn của Buyer, lọc trạng thái (tab "Lịch sử" = đơn đã kết thúc).
 * - ?id=<đơn>: chỉ đơn của Buyer (khác thì 404). Hủy theo bảng quyền hủy (mục 7.1); thanh toán trực tuyến mở cổng mô phỏng
 *   buyer/payment.php; chuyển khoản: xem tài khoản mô phỏng của sàn rồi báo đã chuyển kèm mã giao dịch. Số tiền luôn là tổng đơn ở server.
 * - Đơn hoàn thành: UC-B14 đánh giá nhà cung cấp (action=review, review_create() kiểm tra lại BR31); nút nhắn tin nhà cung cấp (UC-C12).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_BUYER);
$pdo = db();
$uid = (int)$me['id'];
$actor = ['role' => 'buyer', 'buyer_id' => (int)$me['buyer_id'], 'supplier_id' => 0];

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
        if ($action === 'cancel') {
            order_cancel($pdo, $uid, $id, 'cancel', input_raw('reason'));
            flash('success', "Đã hủy đơn {$order['code']}.");
        } elseif ($action === 'pay_online') {
            $payId = payment_online_start($pdo, $uid, $id);
            redirect('buyer/payment.php', ['id' => $payId]);
        } elseif ($action === 'review') {
            review_create($pdo, $uid, $id, input('rating'), input_raw('comment'));
            flash('success', 'Cảm ơn bạn đã đánh giá. Điểm của nhà cung cấp đã được cập nhật.');
        } elseif ($action === 'transfer') {
            payment_transfer_report($pdo, $uid, $id, input('bank_reference'));
            flash('success', 'Đã báo chuyển khoản. Đơn chờ nhà cung cấp đối soát.');
        } else {
            throw new BizError('Thao tác không hợp lệ.');
        }
    } catch (BizError $e) {
        flash('danger', $e->getMessage());
    }
    redirect('buyer/orders.php', ['id' => $id]);
}

if ($order !== null) {
    $orderLines = order_lines($pdo, $id);
    $orderTimeline = order_timeline($pdo, $id);
    $orderPayments = order_payments($pdo, $id);
    $orderInvoice = order_invoice($pdo, $id);
    $invoiceUrl = url('buyer/invoice.php', ['id' => $id]);
    $partyLabel = 'Nhà cung cấp';
    $partyName = (string)$order['supplier_name'];
    $cancelDenied = order_action_denied('buyer', 'cancel', $order);
    $lastPay = end($orderPayments);
    $payable = in_array($order['status'], ['confirmed', 'preparing'], true) && in_array($order['payment_status'], ['unpaid', 'failed'], true);
    $account = order_transfer_account();
    $review = db_row($pdo, 'SELECT rating, comment, is_hidden, created_at FROM reviews WHERE order_id = ?', [$id]);
    $page_title = 'Đơn ' . $order['code'];
} else {
    $status = query('status');
    $history = $status === 'history';
    $list = orders_list($pdo, $actor, $status, $history, max(1, (int)query('page', '1')));
    $pager = pager_links($list['page'], $list['pages'], static fn(int $p): string => url('buyer/orders.php', ($status !== '' ? ['status' => $status] : []) + ($p > 1 ? ['page' => $p] : [])));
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
    <p>Đơn đặt từ giỏ hàng và đơn tạo từ báo giá RFQ.</p>
  </div>
  <ul class="nav nav-tabs mb-3 flex-nowrap overflow-auto">
    <?php foreach (['' => 'Tất cả', 'pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'preparing' => 'Đang chuẩn bị', 'shipping' => 'Đang giao', 'history' => 'Lịch sử'] as $k => $label): ?>
      <li class="nav-item"><a class="nav-link text-nowrap<?= $k === $status ? ' active' : '' ?>" href="<?= e(url('buyer/orders.php', $k !== '' ? ['status' => $k] : [])) ?>"><?= e($label) ?></a></li>
    <?php endforeach; ?>
  </ul>
  <?php if ($list['rows'] === []): ?>
    <?= render_empty('Chưa có đơn hàng', 'Đặt hàng từ giỏ hàng hoặc chấp nhận một báo giá.', ['Xem Marketplace' => url('marketplace/')]) ?>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Mã đơn</th><th>Nhà cung cấp</th><th>Ngày đặt</th><th class="text-end">Tổng tiền</th><th>Trạng thái</th><th>Thanh toán</th></tr></thead>
        <tbody>
          <?php foreach ($list['rows'] as $r): ?>
            <tr>
              <td><a class="fw-semibold" href="<?= e(url('buyer/orders.php', ['id' => (int)$r['id']])) ?>"><?= e($r['code']) ?></a><?= $r['source'] === 'rfq' ? ' <span class="badge text-bg-light">RFQ</span>' : '' ?></td>
              <td><?= e($r['supplier_name']) ?></td>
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
    <p class="mb-1"><a href="<?= e(url('buyer/orders.php')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Đơn hàng</a></p>
    <h1>Đơn <?= e($order['code']) ?> <?= label_badge(ORDER_STATUS_LABELS, $order['status']) ?></h1>
    <p>Đặt lúc <?= e(date_vn((string)$order['created_at'], true)) ?></p>
  </div>
  <?php require APP_ROOT . '/includes/layout/order-detail.php'; ?>

    <section class="panel mb-3 order-actions" aria-labelledby="actTitle">
      <h2 class="panel-title" id="actTitle">Thao tác</h2>
      <?php if ($order['status'] === 'pending' && $order['payment_method'] !== 'cod'): ?>
        <p class="small mb-0">Bạn thanh toán sau khi nhà cung cấp xác nhận đơn.</p>
      <?php endif; ?>

      <?php if ($payable && $order['payment_method'] === 'online'): ?>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="pay_online">
          <button class="btn btn-primary" type="submit" data-once>Thanh toán trực tuyến <?= e(money((float)$order['total_amount'])) ?></button>
        </form>
      <?php elseif ($order['payment_status'] === 'processing' && $lastPay !== false): ?>
        <a class="btn btn-primary" href="<?= e(url('buyer/payment.php', ['id' => (int)$lastPay['id']])) ?>">Tiếp tục tới cổng thanh toán</a>
      <?php endif; ?>

      <?php if ($payable && $order['payment_method'] === 'bank_transfer'): ?>
        <div>
          <p class="mb-1">Chuyển <strong><?= e(money((float)$order['total_amount'])) ?></strong> tới tài khoản mô phỏng:</p>
          <p class="small mb-2"><?= e($account['bank']) ?> · STK <?= e($account['number']) ?> · <?= e($account['holder']) ?><br>Nội dung: <strong><?= e($order['code']) ?></strong></p>
          <form method="post">
            <?= csrf_field() ?><input type="hidden" name="action" value="transfer">
            <label class="form-label" for="bank-ref">Mã giao dịch ngân hàng</label>
            <div class="input-group">
              <input class="form-control" id="bank-ref" name="bank_reference" maxlength="30" pattern="[A-Za-z0-9\-]{6,30}" required autocomplete="off">
              <button class="btn btn-primary" type="submit" data-once>Báo đã chuyển</button>
            </div>
            <div class="form-text">6–30 ký tự: chữ không dấu, số, gạch ngang.</div>
          </form>
        </div>
      <?php elseif ($order['payment_status'] === 'pending_verification'): ?>
        <p class="small mb-0">Đã báo chuyển khoản, đang chờ nhà cung cấp đối soát.</p>
      <?php endif; ?>

      <?php if ($cancelDenied === null): ?>
        <form method="post" data-confirm="Hủy đơn <?= e($order['code']) ?>?">
          <?= csrf_field() ?><input type="hidden" name="action" value="cancel">
          <label class="form-label" for="cancel-reason">Lý do hủy<?= $order['status'] === 'pending' ? ' (không bắt buộc)' : '' ?></label>
          <textarea class="form-control mb-2" id="cancel-reason" name="reason" rows="2" maxlength="255"<?= $order['status'] === 'pending' ? '' : ' required' ?>></textarea>
          <button class="btn btn-outline-danger" type="submit" data-once>Hủy đơn</button>
        </form>
      <?php elseif (!in_array($order['status'], ORDER_FINAL, true)): ?>
        <p class="small text-body-secondary mb-0"><?= e($cancelDenied) ?></p>
      <?php endif; ?>
      <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('account/messages.php', ['with' => (int)$order['supplier_user_id']])) ?>"><i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Nhắn tin nhà cung cấp</a>
    </section>

    <?php if ($order['status'] === 'completed'): ?>
      <section class="panel mb-3" aria-labelledby="reviewTitle" id="danh-gia">
        <h2 class="panel-title" id="reviewTitle">Đánh giá nhà cung cấp</h2>
        <?php if ($review !== null): ?>
          <p class="mb-1"><span class="stars" aria-hidden="true"><?= str_repeat('★', (int)$review['rating']) . str_repeat('☆', 5 - (int)$review['rating']) ?></span>
            <span class="visually-hidden"><?= (int)$review['rating'] ?> trên 5 sao</span> · <?= e(date_vn((string)$review['created_at'], true)) ?></p>
          <?php if ($review['comment'] !== null): ?><p class="mb-1"><?= nl2br(e($review['comment'])) ?></p><?php endif; ?>
          <?php if ((int)$review['is_hidden'] === 1): ?><p class="small text-body-secondary mb-0">Đánh giá này đã bị quản trị viên ẩn.</p><?php endif; ?>
        <?php else: ?>
          <form method="post">
            <?= csrf_field() ?><input type="hidden" name="action" value="review">
            <fieldset class="star-input mb-2">
              <legend class="form-label fs-6">Số sao</legend>
              <?php for ($s = 5; $s >= 1; $s--): ?>
                <input type="radio" class="btn-check" name="rating" id="rate<?= (int)$s ?>" value="<?= (int)$s ?>" required>
                <label class="btn btn-outline-warning btn-sm" for="rate<?= (int)$s ?>"><?= (int)$s ?> ★</label>
              <?php endfor; ?>
            </fieldset>
            <label class="form-label" for="review-comment">Nhận xét (không bắt buộc)</label>
            <textarea class="form-control mb-2" id="review-comment" name="comment" rows="3" maxlength="<?= REVIEW_COMMENT_MAX ?>"></textarea>
            <button class="btn btn-primary" type="submit" data-once>Gửi đánh giá</button>
            <p class="form-text mb-0">Mỗi đơn đánh giá một lần, không sửa được sau khi gửi.</p>
          </form>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
