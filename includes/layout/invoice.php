<?php
/**
 * File: includes/layout/invoice.php
 * Trang in hóa đơn dùng chung cho buyer/invoice.php và supplier/invoice.php (Giai đoạn 8, BR30).
 * Trang gọi đã kiểm tra đơn thuộc người xem (BR04). Chỉ in dữ liệu của đúng đơn này: bản chụp bên bán/bên mua lưu
 * trong invoices lúc xuất, các dòng đơn, lần thanh toán tạo ra hóa đơn. Cần: $order, $inv, $invLines, $invPay, $backUrl.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}
$page_title  = 'Hóa đơn ' . $inv['invoice_no'];
$page_layout = 'app';
$page_scripts = ['js/order.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container py-3">
  <div class="no-print d-flex flex-wrap gap-2 mb-3">
    <a class="btn btn-outline-secondary" href="<?= e($backUrl) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Về đơn <?= e($order['code']) ?></a>
    <button class="btn btn-primary" type="button" data-print><i class="bi bi-printer" aria-hidden="true"></i> In hóa đơn</button>
  </div>
  <article class="invoice<?= $inv['status'] === 'voided' ? ' invoice--voided' : '' ?>" aria-labelledby="invTitle">
    <div class="d-flex flex-wrap justify-content-between gap-2">
      <div>
        <h1 class="h3 mb-1" id="invTitle">HÓA ĐƠN BÁN HÀNG</h1>
        <div class="small">Chứng từ mô phỏng của đồ án, không phải hóa đơn điện tử theo quy định thuế.</div>
      </div>
      <div class="text-end">
        <div>Số: <strong><?= e($inv['invoice_no']) ?></strong></div>
        <div>Ngày xuất: <?= e(date_vn((string)$inv['issued_at'], true)) ?></div>
        <div>Đơn hàng: <?= e($order['code']) ?></div>
        <?php if ($inv['status'] === 'voided'): ?>
          <div class="invoice__stamp mt-1">ĐÃ HỦY<?= $inv['voided_at'] !== null ? ' ' . e(date_vn((string)$inv['voided_at'], true)) : '' ?></div>
        <?php endif; ?>
      </div>
    </div>
    <div class="invoice__parties">
      <div><h2 class="h6 mb-1">Bên bán</h2><div class="fw-semibold"><?= e($inv['seller_name']) ?></div>
        <?= $inv['seller_tax_code'] !== null ? '<div>MST: ' . e($inv['seller_tax_code']) . '</div>' : '' ?><div><?= e($inv['seller_address']) ?></div></div>
      <div><h2 class="h6 mb-1">Bên mua</h2><div class="fw-semibold"><?= e($inv['buyer_name']) ?></div>
        <?= $inv['buyer_tax_code'] !== null ? '<div>MST: ' . e($inv['buyer_tax_code']) . '</div>' : '' ?><div><?= e($inv['buyer_address']) ?></div></div>
    </div>
    <div class="table-responsive">
      <table class="table table-sm align-middle">
        <thead><tr><th>#</th><th>Nông sản</th><th class="text-end">Số lượng</th><th class="text-end">Đơn giá</th><th class="text-end">Thành tiền</th></tr></thead>
        <tbody>
          <?php foreach ($invLines as $i => $d): ?>
            <tr><td><?= (int)$i + 1 ?></td><td><?= e($d['product_name']) ?> <span class="small">(<?= e(PRICE_TYPE_LABELS[$d['price_type']] ?? $d['price_type']) ?>)</span></td>
              <td class="text-end num"><?= e(qty_vn((float)$d['quantity'], (string)$d['unit'])) ?></td>
              <td class="text-end num"><?= e(money((float)$d['unit_price'])) ?></td><td class="text-end num"><?= e(money((float)$d['line_total'])) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th colspan="4" class="text-end">Tổng cộng</th><th class="text-end num"><?= e(money((float)$inv['amount'])) ?></th></tr></tfoot>
      </table>
    </div>
    <p class="mb-0 small">Thanh toán: <?= e(order_methods()[$invPay['method']] ?? $invPay['method']) ?>
      <?= $invPay['paid_at'] !== null ? ' · ngày ' . e(date_vn((string)$invPay['paid_at'], true)) : '' ?>
      <?= $invPay['transaction_code'] !== null ? ' · mã ' . e($invPay['transaction_code']) : '' ?>
      <?= $invPay['bank_reference'] !== null ? ' · mã chuyển khoản ' . e($invPay['bank_reference']) : '' ?></p>
  </article>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
