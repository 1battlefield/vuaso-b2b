<?php
/**
 * File: buyer/payment.php
 * Cổng thanh toán trực tuyến MÔ PHỎNG (UC-B07 luồng A). Không nhận thông tin thẻ; chỉ có hai nút Thành công / Thất bại.
 * ?id=<lần thanh toán>: phải thuộc đơn của Buyer đang đăng nhập (khác thì 404). Số tiền hiển thị là tổng đơn đọc ở server;
 * không tham số nào trên URL hay form quyết định số tiền. Kết quả chỉ được xử lý khi lần thanh toán còn "Đang xử lý" và đơn
 * đã xác nhận (BR29); bấm lại, bấm Back rồi gửi lại thì báo "Giao dịch đã được xử lý".
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_BUYER);
$pdo = db();
$uid = (int)$me['id'];

$pay = db_row($pdo, "SELECT p.*, o.code, o.total_amount, o.status AS order_status, o.id AS oid, s.business_name AS supplier_name
                     FROM payments p JOIN orders o ON o.id = p.order_id JOIN suppliers s ON s.id = o.supplier_id
                     WHERE p.id = ? AND o.buyer_id = ? AND p.method = 'online'", [(int)query('id'), (int)$me['buyer_id']]);
if ($pay === null) {
    abort(404, 'Không tìm thấy giao dịch của bạn.');
}

if (is_post()) {
    csrf_verify();
    $result = input('result');
    try {
        if (!in_array($result, ['success', 'fail'], true)) {
            throw new BizError('Kết quả không hợp lệ.');
        }
        $new = payment_online_result($pdo, $uid, (int)$pay['id'], $result === 'success');
        flash($new === 'paid' ? 'success' : 'warning', $new === 'paid'
            ? "Thanh toán đơn {$pay['code']} thành công. Hóa đơn đã được xuất."
            : "Thanh toán đơn {$pay['code']} thất bại. Bạn có thể thanh toán lại.");
    } catch (BizError $e) {
        flash('danger', $e->getMessage());
    }
    redirect('buyer/orders.php', ['id' => (int)$pay['oid']]);
}

$page_title  = 'Cổng thanh toán mô phỏng';
$page_layout = 'app';
$page_scripts = ['js/order.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Cổng thanh toán (mô phỏng)</h1>
    <p>Trang này chỉ dùng để thử luồng thanh toán của đồ án, không kết nối ngân hàng hay ví thật và không nhận thông tin thẻ.</p>
  </div>
  <section class="panel" aria-label="Giao dịch">
    <dl>
      <dt>Đơn hàng</dt><dd><?= e($pay['code']) ?> · <?= e($pay['supplier_name']) ?></dd>
      <dt>Số tiền</dt><dd class="fs-4 fw-semibold"><?= e(money((float)$pay['total_amount'])) ?></dd>
      <dt>Mã giao dịch</dt><dd><?= e((string)$pay['transaction_code']) ?></dd>
      <dt>Trạng thái</dt><dd><?= label_badge(PAYMENT_STATUS_LABELS, $pay['status']) ?></dd>
    </dl>
    <?php if ($pay['status'] === 'processing'): ?>
      <form method="post" class="d-flex flex-wrap gap-2">
        <?= csrf_field() ?>
        <button class="btn btn-success" type="submit" name="result" value="success" data-once>Thanh toán thành công</button>
        <button class="btn btn-outline-danger" type="submit" name="result" value="fail" data-once>Thanh toán thất bại</button>
      </form>
    <?php else: ?>
      <p class="mb-0">Giao dịch đã được xử lý. <a href="<?= e(url('buyer/orders.php', ['id' => (int)$pay['oid']])) ?>">Về đơn hàng</a></p>
    <?php endif; ?>
  </section>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
