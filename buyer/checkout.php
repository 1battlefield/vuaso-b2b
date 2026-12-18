<?php
/**
 * File: buyer/checkout.php
 * UC-B05 Đặt hàng: chọn địa chỉ trong sổ địa chỉ, phương thức thanh toán, ghi chú cho từng nhà cung cấp; xem tổng từng đơn.
 * Form gửi kèm "số lượng|thành tiền" của từng dòng đúng như trang đã hiện: server tính lại, khác thì không đặt (giá đổi, giỏ đổi
 * ở phiên khác). Mã form dùng một lần: gửi lại cùng mã (bấm hai lần, F5) thì không đặt thêm mà chuyển tới đơn đã đặt.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_BUYER);
$pdo = db();
$bid = (int)$me['buyer_id'];
$uid = (int)$me['id'];

$addresses = buyer_addresses($pdo, $bid);
$old = ['address_id' => (int)($addresses[0]['id'] ?? 0), 'payment_method' => 'cod', 'notes' => [], 'form_key' => bin2hex(random_bytes(8))];
$lineErrors = [];
$formError = null;

if (is_post()) {
    csrf_verify();
    $key = input('form_key');
    $done = $_SESSION['order_placed'][$key] ?? null;
    if ($key !== '' && is_array($done)) {
        flash('info', 'Đơn hàng của lần bấm này đã được đặt trước đó.');
        redirect('buyer/orders.php');
    }
    $old = ['address_id' => (int)input('address_id'), 'payment_method' => input('payment_method'),
            'notes' => is_array($_POST['notes'] ?? null) ? array_map(static fn($v): string => is_string($v) ? $v : '', $_POST['notes']) : [],
            'form_key' => preg_match('/^[0-9a-f]{16}$/', $key) ? $key : bin2hex(random_bytes(8))];
    $seen = is_array($_POST['seen'] ?? null) ? array_filter($_POST['seen'], 'is_string') : [];
    try {
        $ids = order_place($pdo, $uid, $seen, $old['address_id'], $old['payment_method'], $old['notes'], $lineErrors,
            $_SESSION['delivery_seen'][$key][$old['address_id']] ?? '');
        $_SESSION['order_placed'] = array_slice(($_SESSION['order_placed'] ?? []) + [$old['form_key'] => $ids], -20, null, true);
        $codes = db_all($pdo, 'SELECT code FROM orders WHERE id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY id');
        flash('success', 'Đã đặt ' . count($ids) . ' đơn: ' . implode(', ', array_column($codes, 'code'))
            . '. Đơn chờ nhà cung cấp xác nhận; số lượng đã được giữ chỗ.');
        redirect('buyer/orders.php');
    } catch (BizError $e) {
        $formError = $e->getMessage();
        $addresses = buyer_addresses($pdo, $bid);
        $old['form_key'] = bin2hex(random_bytes(8));   // lần bấm sau là một lần đặt mới, đã xem giá/giỏ mới
    }
}

// Mỗi trang đặt hàng giữ dấu vân tay của các địa chỉ đã hiển thị, kể cả khi mở nhiều tab.
$versions = [];
foreach ($addresses as $address) {
    $versions[(int)$address['id']] = delivery_fingerprint($address);
}
$_SESSION['delivery_seen'][$old['form_key']] = $versions;
$_SESSION['delivery_seen'] = array_slice($_SESSION['delivery_seen'], -20, null, true);

$groups = cart_view($pdo, $bid);
if ($groups === [] && $formError === null) {
    flash('info', 'Giỏ hàng đang trống.');
    redirect('buyer/cart.php');
}
$total = 0.0;
$blocked = false;
foreach ($groups as $g) {
    $total += $g['total'];
    foreach ($g['lines'] as $l) {
        $blocked = $blocked || !$l['ok'];
    }
}

$page_title  = 'Đặt hàng';
$page_layout = 'app';
$page_scripts = ['js/order.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Đặt hàng</h1>
    <p><a href="<?= e(url('buyer/cart.php')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Về giỏ hàng</a></p>
  </div>

  <?php if ($formError !== null): ?>
    <div class="alert alert-danger" role="alert">
      <?= e($formError) ?>
      <?php if ($lineErrors !== []): ?><ul class="mb-0"><?php foreach ($lineErrors as $le): ?><li><?= e($le) ?></li><?php endforeach; ?></ul><?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($groups === []): ?>
    <?= render_empty('Giỏ hàng đang trống', 'Có thể đơn đã được đặt ở một phiên khác.', ['Xem đơn hàng' => url('buyer/orders.php')]) ?>
  <?php elseif ($addresses === []): ?>
    <?= render_empty('Chưa có địa chỉ nhận hàng', 'Thêm địa chỉ vào sổ địa chỉ trước khi đặt hàng.', ['Mở sổ địa chỉ' => url('buyer/addresses.php')]) ?>
  <?php else: ?>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="form_key" value="<?= e($old['form_key']) ?>">

      <?php foreach ($groups as $g): ?>
        <section class="panel mb-3" aria-label="Đơn của <?= e($g['supplier_name']) ?>">
          <h2 class="panel-title">Đơn của <?= e($g['supplier_name']) ?></h2>
          <div class="table-responsive">
            <table class="table align-middle mb-2 purchase-lines">
              <thead><tr><th>Nông sản</th><th>Số lượng</th><th>Giá</th><th class="text-end">Thành tiền</th></tr></thead>
              <tbody>
                <?php foreach ($g['lines'] as $l): $p = $l['product']; $unit = (string)$p['unit']; ?>
                  <tr>
                    <td><?= e($p['name']) ?>
                      <?php if (isset($lineErrors[$l['item_id']])): ?><div class="small text-danger"><?= e($lineErrors[$l['item_id']]) ?></div><?php endif; ?>
                      <?php foreach ($l['quote']['issues'] ?? [] as $is): ?><div class="small text-danger"><?= e($is) ?></div><?php endforeach; ?>
                      <?php if (!$l['public']): ?><div class="small text-danger">Không còn được bán.</div><?php endif; ?>
                      <input type="hidden" name="seen[<?= (int)$l['item_id'] ?>]" value="<?= e(qty_raw($l['qty']) . '|' . (int)round($l['quote']['total'] ?? 0)) ?>">
                    </td>
                    <td><?= e(qty_vn($l['qty'], $unit)) ?></td>
                    <td class="small"><?php foreach ($l['quote']['lines'] ?? [] as $pl): ?>
                      <div><?= e(PRICE_TYPE_LABELS[$pl['type']] ?? $pl['type']) ?>: <?= e(qty_vn($pl['qty'], $unit)) ?> × <?= e(money($pl['price'])) ?></div><?php endforeach; ?></td>
                    <td class="text-end num"><?= e(money($l['quote']['total'] ?? 0)) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
              <tfoot><tr><th colspan="3" class="text-end">Tổng đơn</th><th class="text-end num"><?= e(money($g['total'])) ?></th></tr></tfoot>
            </table>
          </div>
          <label class="form-label" for="note-<?= (int)$g['supplier_id'] ?>">Ghi chú cho <?= e($g['supplier_name']) ?> (không bắt buộc)</label>
          <textarea class="form-control" id="note-<?= (int)$g['supplier_id'] ?>" name="notes[<?= (int)$g['supplier_id'] ?>]" rows="2" maxlength="1000"><?= e($old['notes'][$g['supplier_id']] ?? '') ?></textarea>
        </section>
      <?php endforeach; ?>

      <section class="panel mb-3" aria-labelledby="addrTitle">
        <h2 class="panel-title" id="addrTitle">Địa chỉ nhận hàng</h2>
        <?php foreach ($addresses as $a): ?>
          <div class="form-check">
            <input class="form-check-input" type="radio" name="address_id" id="addr-<?= (int)$a['id'] ?>" value="<?= (int)$a['id'] ?>"<?= (int)$a['id'] === $old['address_id'] ? ' checked' : '' ?>>
            <label class="form-check-label" for="addr-<?= (int)$a['id'] ?>"><?= e($a['receiver_name']) ?> · <?= e($a['receiver_phone']) ?> · <?= e($a['address_line']) ?>, <?= e($a['province_name']) ?>
              <?= (int)$a['is_default'] === 1 ? '<span class="badge text-bg-light">Mặc định</span>' : '' ?></label>
          </div>
        <?php endforeach; ?>
        <a class="small" href="<?= e(url('buyer/addresses.php')) ?>">Quản lý sổ địa chỉ</a>
      </section>

      <section class="panel mb-3" aria-labelledby="payTitle">
        <h2 class="panel-title" id="payTitle">Phương thức thanh toán</h2>
        <?php foreach (order_methods() as $k => $label): ?>
          <div class="form-check">
            <input class="form-check-input" type="radio" name="payment_method" id="pm-<?= e($k) ?>" value="<?= e($k) ?>"<?= $k === $old['payment_method'] ? ' checked' : '' ?>>
            <label class="form-check-label" for="pm-<?= e($k) ?>"><?= e($label) ?></label>
          </div>
        <?php endforeach; ?>
        <p class="form-text mb-0">Chuyển khoản và thanh toán trực tuyến thực hiện sau khi nhà cung cấp xác nhận đơn (BR29). Website không thu thập thông tin thẻ.</p>
      </section>

      <div class="panel d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <div><?= count($groups) ?> đơn · Tổng <strong><?= e(money($total)) ?></strong></div>
        <?php if ($blocked): ?>
          <a class="btn btn-outline-primary" href="<?= e(url('buyer/cart.php')) ?>">Về giỏ hàng sửa các dòng báo đỏ</a>
        <?php else: ?>
          <button class="btn btn-primary" type="submit" data-once>Đặt <?= count($groups) ?> đơn</button>
        <?php endif; ?>
      </div>
    </form>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
