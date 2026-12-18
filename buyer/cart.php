<?php
/**
 * File: buyer/cart.php
 * UC-B04 Quản lý giỏ hàng: thêm (từ trang chi tiết nông sản), đổi số lượng, bỏ dòng; nhóm theo nhà cung cấp.
 * Giá luôn tính lại ở server theo số lượng (BR07, BR10); đơn giá bình quân khác lúc thêm/sửa (làm tròn tới đồng) thì cảnh báo.
 * Dòng của nông sản không còn hiện công khai chỉ bỏ được. Cùng nông sản thêm lần nữa thì cộng vào dòng cũ.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_BUYER);
$pdo = db();
$bid = (int)$me['buyer_id'];
$uid = (int)$me['id'];

if (is_post()) {
    csrf_verify();
    $action = input('action');
    try {
        if ($action === 'add') {
            $pid = (int)input('product_id');
            $q = cart_add($pdo, $uid, $pid, input('quantity'));
            $p = db_row($pdo, 'SELECT name, unit FROM products WHERE id = ?', [$pid]);
            flash('success', 'Đã thêm vào giỏ. ' . $p['name'] . ' trong giỏ: ' . qty_vn($q, (string)$p['unit']) . '.');
        } elseif ($action === 'update') {
            cart_update($pdo, $uid, (int)input('item_id'), input('quantity'), isset($_POST['previous']) ? input('previous') : null);
            flash('success', 'Đã cập nhật số lượng, giá đã tính lại.');
        } elseif ($action === 'remove') {
            cart_remove($pdo, $uid, (int)input('item_id'), isset($_POST['previous']) ? input('previous') : null);
            flash('success', 'Đã bỏ khỏi giỏ.');
        } else {
            throw new BizError('Thao tác không hợp lệ.');
        }
    } catch (BizError $e) {
        flash('danger', $e->getMessage());
        if ($action === 'add') {
            redirect('marketplace/product.php', ['id' => (int)input('product_id'), 'qty' => input('quantity')]);
        }
    }
    redirect('buyer/cart.php');
}

$groups = cart_view($pdo, $bid);
$count = 0;
$total = 0.0;
$blocked = false;
foreach ($groups as $g) {
    foreach ($g['lines'] as $l) {
        $count++;
        $blocked = $blocked || !$l['ok'];
    }
    $total += $g['total'];
}

$page_title  = 'Giỏ hàng';
$page_layout = 'app';
$page_scripts = ['js/order.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Giỏ hàng</h1>
    <p>Mỗi nhà cung cấp sẽ thành một đơn riêng. Giá tính theo số lượng (bậc giá, dư thừa) và được tính lại khi đặt hàng.</p>
  </div>

  <?php if ($groups === []): ?>
    <?= render_empty('Giỏ hàng đang trống', 'Thêm nông sản từ trang chi tiết trên Marketplace.', ['Xem Marketplace' => url('marketplace/')]) ?>
  <?php else: ?>
    <?php foreach ($groups as $g): ?>
      <section class="panel mb-3" aria-label="<?= e($g['supplier_name']) ?>">
        <h2 class="panel-title"><i class="bi bi-shop" aria-hidden="true"></i> <?= e($g['supplier_name']) ?></h2>
        <div class="table-responsive">
          <table class="table align-middle mb-0 purchase-lines">
            <thead><tr><th>Nông sản</th><th>Số lượng</th><th>Giá</th><th class="text-end">Thành tiền</th><th><span class="visually-hidden">Bỏ</span></th></tr></thead>
            <tbody>
              <?php foreach ($g['lines'] as $l): $p = $l['product']; $unit = (string)$p['unit']; ?>
                <tr>
                  <td>
                    <?php if ($l['public']): ?>
                      <a class="fw-semibold" href="<?= e(url('marketplace/product.php', ['id' => (int)$p['id']])) ?>"><?= e($p['name']) ?></a>
                    <?php else: ?>
                      <span class="fw-semibold"><?= e($p['name']) ?></span>
                      <div class="small text-danger">Hiện không còn bán, hãy bỏ khỏi giỏ.</div>
                    <?php endif; ?>
                    <?php if ($l['changed']): ?>
                      <div class="small text-warning-emphasis"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                        Giá đã đổi: bình quân lúc thêm <?= e(money($l['added'])) ?>, hiện <?= e(money(round($l['quote']['average']))) ?>/<?= e(unit_label($unit)) ?>.</div>
                    <?php endif; ?>
                    <?php foreach ($l['quote']['issues'] ?? [] as $is): ?><div class="small text-danger"><?= e($is) ?></div><?php endforeach; ?>
                  </td>
                  <td class="cart-qty">
                    <?php if ($l['public']): ?>
                      <form method="post" class="input-group input-group-sm" data-cart-update>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update"><input type="hidden" name="item_id" value="<?= (int)$l['item_id'] ?>">
                      <input type="hidden" name="previous" value="<?= e(qty_raw($l['qty'])) ?>">
                        <input class="form-control" type="text" inputmode="decimal" name="quantity" value="<?= e(qty_raw($l['qty'])) ?>" maxlength="13"
                               aria-label="Số lượng <?= e($p['name']) ?> (<?= e(unit_label($unit)) ?>)" required>
                        <span class="input-group-text"><?= e(unit_label($unit)) ?></span>
                        <button class="btn btn-outline-secondary" type="submit" data-once>Cập nhật</button>
                      </form>
                    <?php else: ?>
                      <?= e(qty_vn($l['qty'], $unit)) ?>
                    <?php endif; ?>
                  </td>
                  <td class="small">
                    <?php foreach ($l['quote']['lines'] ?? [] as $pl): ?>
                      <div><?= e(PRICE_TYPE_LABELS[$pl['type']] ?? $pl['type']) ?>: <?= e(qty_vn($pl['qty'], $unit)) ?> × <?= e(money($pl['price'])) ?></div>
                    <?php endforeach; ?>
                  </td>
                  <td class="text-end num"><?= $l['quote'] !== null ? e(money($l['quote']['total'])) : '—' ?></td>
                  <td>
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="remove"><input type="hidden" name="item_id" value="<?= (int)$l['item_id'] ?>">
                      <input type="hidden" name="previous" value="<?= e(qty_raw($l['qty'])) ?>">
                      <button class="btn btn-sm btn-outline-danger" type="submit" data-once aria-label="Bỏ <?= e($p['name']) ?> khỏi giỏ"><i class="bi bi-trash" aria-hidden="true"></i></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th colspan="3" class="text-end">Tạm tính đơn của <?= e($g['supplier_name']) ?></th><th class="text-end num"><?= e(money($g['total'])) ?></th><th></th></tr></tfoot>
          </table>
        </div>
      </section>
    <?php endforeach; ?>

    <div class="panel d-flex flex-wrap gap-3 align-items-center justify-content-between">
      <div><?= (int)$count ?> dòng · <?= count($groups) ?> nhà cung cấp → <?= count($groups) ?> đơn · Tổng <strong><?= e(money($total)) ?></strong></div>
      <?php if ($blocked): ?>
        <div class="text-danger small">Sửa hoặc bỏ các dòng báo đỏ trước khi đặt hàng.</div>
      <?php else: ?>
        <p class="text-danger mb-0" role="alert" data-cart-warning hidden></p>
        <a class="btn btn-primary" data-checkout href="<?= e(url('buyer/checkout.php')) ?>">Tiến hành đặt hàng</a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
