<?php
/**
 * File: includes/layout/order-detail.php
 * Phần chi tiết đơn dùng chung cho buyer/orders.php và supplier/orders.php (Giai đoạn 8).
 * Cần: $order (order_find), $orderLines, $orderTimeline, $orderPayments, $orderInvoice, $invoiceUrl, $partyLabel, $partyName.
 * Mọi chữ do người dùng nhập (ghi chú, lý do, mã giao dịch) in qua e().
 * Phần này để mở cột phải: trang in khối thao tác của vai trò mình rồi đóng bằng </div></div>.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}
?>
<div class="row g-3">
  <div class="col-lg-8">
    <section class="panel mb-3" aria-labelledby="linesTitle">
      <h2 class="panel-title" id="linesTitle">Nông sản trong đơn</h2>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th>Nông sản</th><th>Loại giá</th><th class="text-end">Số lượng</th><th class="text-end">Đơn giá</th><th class="text-end">Thành tiền</th></tr></thead>
          <tbody>
            <?php foreach ($orderLines as $d): ?>
              <tr>
                <td><?= e($d['product_name']) ?></td>
                <td><?= e(PRICE_TYPE_LABELS[$d['price_type']] ?? $d['price_type']) ?></td>
                <td class="text-end num"><?= e(qty_vn((float)$d['quantity'], (string)$d['unit'])) ?></td>
                <td class="text-end num"><?= e(money((float)$d['unit_price'])) ?></td>
                <td class="text-end num"><?= e(money((float)$d['line_total'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot><tr><th colspan="4" class="text-end">Tổng tiền</th><th class="text-end num"><?= e(money((float)$order['total_amount'])) ?></th></tr></tfoot>
        </table>
      </div>
    </section>

    <section class="panel mb-3" aria-labelledby="timelineTitle">
      <h2 class="panel-title" id="timelineTitle">Lịch sử trạng thái</h2>
      <ol class="order-timeline">
        <?php foreach ($orderTimeline as $h): ?>
          <li><strong><?= e(label_text(ORDER_STATUS_LABELS, $h['to_status'])) ?></strong>
            · <span class="small"><?= e(date_vn((string)$h['created_at'], true)) ?> · <?= e($h['actor_name']) ?></span>
            <?php if ($h['note'] !== null && $h['note'] !== ''): ?><div class="small prewrap"><?= e($h['note']) ?></div><?php endif; ?></li>
        <?php endforeach; ?>
      </ol>
    </section>
  </div>

  <div class="col-lg-4">
    <section class="panel mb-3" aria-labelledby="infoTitle">
      <h2 class="panel-title" id="infoTitle">Thông tin đơn</h2>
      <dl class="mb-0">
        <dt><?= e($partyLabel) ?></dt><dd><?= e($partyName) ?></dd>
        <dt>Nguồn</dt><dd><?= $order['source'] === 'rfq' ? 'Từ báo giá RFQ' : 'Đặt từ giỏ hàng' ?></dd>
        <dt>Giao tới</dt><dd><?= e($order['receiver_name']) ?> · <?= e($order['receiver_phone']) ?><br><?= e($order['delivery_address_line']) ?>, <?= e($order['province_name']) ?></dd>
        <?php if ($order['buyer_note'] !== null && $order['buyer_note'] !== ''): ?>
          <dt>Ghi chú của Buyer</dt><dd class="prewrap"><?= e($order['buyer_note']) ?></dd>
        <?php endif; ?>
        <?php if ($order['cancel_reason'] !== null): ?>
          <dt><?= $order['status'] === 'rejected' ? 'Lý do từ chối' : 'Lý do hủy' ?></dt><dd class="prewrap"><?= e($order['cancel_reason']) ?></dd>
        <?php endif; ?>
      </dl>
    </section>

    <section class="panel mb-3" aria-labelledby="payInfoTitle">
      <h2 class="panel-title" id="payInfoTitle">Thanh toán</h2>
      <p class="mb-1"><?= e(order_methods()[$order['payment_method']] ?? $order['payment_method']) ?> · <?= label_badge(PAYMENT_STATUS_LABELS, $order['payment_status']) ?></p>
      <ul class="small mb-2 ps-3">
        <?php foreach ($orderPayments as $pm): ?>
          <li><?= e(money((float)$pm['amount'])) ?> · <?= e(label_text(PAYMENT_STATUS_LABELS, $pm['status'])) ?>
            <?= $pm['transaction_code'] !== null ? ' · Mã cổng ' . e($pm['transaction_code']) : '' ?>
            <?= $pm['bank_reference'] !== null ? ' · Mã chuyển khoản ' . e($pm['bank_reference']) : '' ?>
            <?= $pm['paid_at'] !== null ? ' · ' . e(date_vn((string)$pm['paid_at'], true)) : '' ?></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($orderInvoice !== null): ?>
        <p class="mb-0">Hóa đơn <a href="<?= e($invoiceUrl) ?>"><?= e($orderInvoice['invoice_no']) ?></a>
          <?= $orderInvoice['status'] === 'voided' ? '<span class="badge text-bg-secondary">Đã hủy</span>' : '' ?></p>
      <?php endif; ?>
    </section>
