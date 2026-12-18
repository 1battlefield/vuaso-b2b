<?php
/**
 * File: supplier/surplus.php
 * UC-S04 Quản lý đợt dư thừa: tạo đợt trên nông sản đang bán, sửa khi chưa có đơn, kết thúc sớm,
 * xem trước thẻ ở chợ dư thừa và mức giảm = (giá niêm yết − giá ưu đãi) / giá niêm yết (mục 6.8).
 * Quy tắc BR09, BR11, BR12 kiểm tra ở includes/supplier.php. Đợt bị Admin ẩn vẫn hiện ở đây kèm lý do
 * và vẫn kết thúc sớm được. Ô thời gian hiểu theo giờ Việt Nam (+07:00).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_approved_supplier();
$pdo = db();
$uid = (int)$me['id'];
$sid = (int)$me['supplier_id'];

// Nông sản tạo được đợt: đang bán, không bị ẩn, chưa có đợt chưa kết thúc
$eligible = db_all($pdo, "SELECT p.id, p.name, p.unit, p.base_price, p.stock_quantity, p.reserved_quantity, p.quality_grade
                          FROM products p WHERE p.supplier_id = ? AND p.status = 'active' AND p.is_hidden = 0
                            AND NOT EXISTS (SELECT 1 FROM surplus_products sp WHERE sp.product_id = p.id AND sp.is_closed = 0
                                            AND sp.end_at > NOW() AND sp.remaining_quantity > 0)
                          ORDER BY p.name", [$sid]);
$eligibleById = array_column($eligible, null, 'id');

$editId = (int)query('edit');
$editing = null;
if ($editId > 0) {
    $editing = db_row($pdo, 'SELECT sp.*, p.name AS product_name, p.unit, p.base_price, p.stock_quantity, p.reserved_quantity, p.quality_grade
                             FROM surplus_products sp JOIN products p ON p.id = sp.product_id WHERE sp.id = ? AND p.supplier_id = ?', [$editId, $sid]);
    if ($editing === null) {
        abort(404, 'Không tìm thấy đợt dư thừa của bạn.');
    }
}
$productId = $editing ? (int)$editing['product_id'] : (int)query('product');
$errors = [];
$old = ['product_id' => $productId ?: '', 'quantity' => '', 'discount_price' => '', 'start_at' => '', 'end_at' => '', 'reason' => 'bumper_crop', 'note' => ''];
if ($editing) {
    $old = ['product_id' => (string)$editing['product_id'], 'quantity' => qty_raw((float)$editing['surplus_quantity']),
            'discount_price' => qty_raw((float)$editing['discount_price']), 'start_at' => supplier_datetime_input($editing['start_at']),
            'end_at' => supplier_datetime_input($editing['end_at']), 'reason' => $editing['reason'], 'note' => (string)$editing['note']];
}

if (is_post()) {
    csrf_verify();
    $action = input('action');
    try {
        if ($action === 'close') {
            supplier_surplus_close($pdo, $uid, (int)input('id'));
            flash('success', 'Đã kết thúc đợt dư thừa. Đơn đã đặt giữ giá ưu đãi; đơn chờ xác nhận vẫn giữ chỗ tới khi được xử lý.');
            redirect('supplier/surplus.php');
        }
        foreach (array_keys($old) as $f) {
            $old[$f] = input($f);
        }
        if ($action === 'update' && $editing) {
            [$d, $errors] = supplier_surplus_validate($_POST, (string)$editing['unit']);
            if ($errors === []) {
                supplier_surplus_update($pdo, $uid, $editId, $d);
                flash('success', 'Đã lưu đợt dư thừa.');
                redirect('supplier/surplus.php');
            }
        } elseif ($action === 'create') {
            $pid = (int)input('product_id');
            $unit = (string)($eligibleById[$pid]['unit'] ?? db_one($pdo, 'SELECT unit FROM products WHERE id = ? AND supplier_id = ?', [$pid, $sid]) ?: 'kg');
            [$d, $errors] = supplier_surplus_validate($_POST, $unit);
            if ($pid <= 0) {
                $errors['product_id'] = 'Vui lòng chọn nông sản.';
            }
            if ($errors === []) {
                supplier_surplus_create($pdo, $uid, $pid, $d);
                flash('success', 'Đã tạo đợt dư thừa. Từ thời điểm bắt đầu, nông sản hiện ở chợ dư thừa.');
                redirect('supplier/surplus.php');
            }
            $productId = $pid;
        } else {
            throw new BizError('Thao tác không hợp lệ.');
        }
    } catch (BizError $e) {
        $errors['form'] = $e->getMessage();
    }
}

$list = supplier_surplus_list($pdo, $sid);
$formProduct = $editing ?: ($eligibleById[$productId] ?? null);
$showForm = $editing !== null || $productId > 0 || $errors !== [];

$page_title  = 'Đợt dư thừa';
$page_layout = 'app';
$page_scripts = ['js/supplier.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Đợt dư thừa</h1>
    <p>Bán nhanh phần nông sản được mùa, vượt kế hoạch hoặc bị đối tác hủy đơn với giá ưu đãi trong một khoảng thời gian.
      Nhãn "Dư thừa" không phải phân loại chất lượng (BR12).</p>
  </div>

  <?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger" role="alert"><?= e($errors['form']) ?></div>
  <?php endif; ?>

  <?php if ($editing && !supplier_surplus_open($editing)): ?>
    <div class="status-callout mb-4">Đợt này đã kết thúc nên không sửa được.</div>
  <?php elseif ($showForm || $eligible): ?>
  <form class="panel mb-4" method="post" action="<?= e(url('supplier/surplus.php', $editing ? ['edit' => $editId] : [])) ?>" novalidate
        data-surplus-form>
    <?= csrf_field() ?><input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
    <h2 class="panel-title"><?= $editing ? 'Sửa đợt dư thừa: ' . e($editing['product_name']) : 'Đăng bán dư thừa' ?></h2>
    <div class="row g-4">
      <div class="col-lg-7">
        <div class="row g-3">
          <?php if (!$editing): ?>
            <div class="col-12">
              <label class="form-label" for="f_product_id">Nông sản đang bán<span class="required-mark" aria-hidden="true">*</span></label>
              <select class="form-select<?= is_invalid($errors, 'product_id') ?>" id="f_product_id" name="product_id" required data-surplus-product>
                <option value="">Chọn…</option>
                <?php foreach ($eligible as $p): ?>
                  <option value="<?= (int)$p['id'] ?>"<?= selected($old['product_id'], $p['id']) ?> data-base="<?= e(qty_raw((float)$p['base_price'])) ?>"
                          data-unit="<?= e(unit_label($p['unit'])) ?>" data-available="<?= e(qty_vn(product_available($p), $p['unit'])) ?>"
                          data-quality="<?= $p['quality_grade'] === 'uneven' ? e(QUALITY_LABELS['uneven']) : '' ?>"><?= e($p['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <?= field_error($errors, 'product_id') ?>
              <div class="form-text">Chỉ nông sản đang bán, không bị ẩn và chưa có đợt dư thừa chưa kết thúc (BR09).</div>
            </div>
          <?php endif; ?>
          <div class="col-md-6"><?= supplier_input('quantity', 'Số lượng dư', $old['quantity'], $errors, 'inputmode="decimal" maxlength="13"',
              $formProduct ? 'Tối đa ' . qty_vn(product_available($formProduct), $formProduct['unit']) . ' có thể đặt' : 'Không vượt số lượng có thể đặt', true) ?></div>
          <div class="col-md-6"><?= supplier_input('discount_price', 'Giá ưu đãi (đồng/đơn vị)', $old['discount_price'], $errors, 'inputmode="numeric" maxlength="13" data-surplus-price',
              $formProduct ? 'Thấp hơn giá niêm yết ' . money((float)$formProduct['base_price']) : 'Thấp hơn giá niêm yết', true) ?></div>
          <div class="col-md-6"><?= supplier_input('start_at', 'Bắt đầu (giờ Việt Nam)', $old['start_at'], $errors,
              'type="datetime-local"' . ($editing && (string)$editing['start_at'] <= supplier_now() ? ' disabled' : ''), 'Để trống là bắt đầu ngay') ?></div>
          <div class="col-md-6"><?= supplier_input('end_at', 'Kết thúc (giờ Việt Nam)', $old['end_at'], $errors, 'type="datetime-local"', 'Phải sau thời gian bắt đầu', true) ?></div>
          <div class="col-md-6"><?= supplier_select('reason', 'Lý do dư', SURPLUS_REASON_LABELS, $old['reason'], $errors, true, 'data-surplus-reason') ?></div>
          <div class="col-md-6"><?= supplier_input('note', 'Mô tả thêm cho người mua', $old['note'], $errors, 'maxlength="500"') ?></div>
        </div>
        <div class="d-flex gap-2 mt-4">
          <button class="btn btn-primary" type="submit"><?= $editing ? 'Lưu đợt dư thừa' : 'Tạo đợt dư thừa' ?></button>
          <?php if ($editing): ?><a class="btn btn-link" href="<?= e(url('supplier/surplus.php')) ?>">Hủy</a><?php endif; ?>
        </div>
      </div>
      <div class="col-lg-5">
        <h3 class="h6">Xem trước thẻ ở chợ dư thừa</h3>
        <article class="scard" data-surplus-preview data-base="<?= $formProduct ? e(qty_raw((float)$formProduct['base_price'])) : '' ?>"
                 data-unit="<?= $formProduct ? e(unit_label($formProduct['unit'])) : '' ?>">
          <div class="scard__body">
            <p class="pcard__cat"><span class="scard__reason" data-preview-reason><?= e(SURPLUS_REASON_LABELS[$old['reason']] ?? '') ?></span></p>
            <h4 class="pcard__name" data-preview-name><?= $formProduct ? e($formProduct['product_name'] ?? $formProduct['name']) : 'Chọn nông sản' ?></h4>
            <p class="pcard__price"><strong data-preview-price>–</strong><span class="pcard__unit" data-preview-unit></span>
              <s class="pcard__old" data-preview-old><?= $formProduct ? e(money((float)$formProduct['base_price'])) : '' ?></s>
              <span class="badge text-bg-danger ms-1" data-preview-off></span></p>
            <p class="pcard__tags"><span class="tag tag--uneven" data-preview-quality<?= ($formProduct['quality_grade'] ?? '') === 'uneven' ? '' : ' hidden' ?>><?= e(QUALITY_LABELS['uneven']) ?></span></p>
            <p class="small text-body-secondary mb-0" data-preview-msg aria-live="polite"></p>
          </div>
        </article>
      </div>
    </div>
  </form>
  <?php else: ?>
    <div class="status-callout mb-4">Chưa có nông sản nào tạo được đợt dư thừa (cần nông sản đang bán, không bị ẩn, chưa có đợt chưa kết thúc).
      <a href="<?= e(url('supplier/products.php')) ?>">Quản lý nông sản</a></div>
  <?php endif; ?>

  <section class="panel" aria-labelledby="listTitle">
    <h2 class="panel-title" id="listTitle">Các đợt đã tạo</h2>
    <?php if (!$list): ?>
      <p class="text-body-secondary mb-0">Chưa có đợt dư thừa nào.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th scope="col">Nông sản</th><th scope="col" class="text-end">Giá ưu đãi</th><th scope="col" class="text-end">Số dư còn lại</th>
              <th scope="col">Thời gian</th><th scope="col">Trạng thái</th><th scope="col"><span class="visually-hidden">Thao tác</span></th></tr></thead>
          <tbody>
          <?php foreach ($list as $s): $state = supplier_surplus_state($s); $u = (string)$s['unit']; ?>
            <tr>
              <td><span class="fw-semibold"><?= e($s['product_name']) ?></span>
                <div class="small text-body-secondary"><?= e(SURPLUS_REASON_LABELS[$s['reason']] ?? '') ?></div>
                <?php if ((int)$s['is_hidden'] === 1): ?><div class="small text-danger">Admin đã ẩn<?= $s['hidden_reason'] ? ': ' . e($s['hidden_reason']) : '' ?></div><?php endif; ?></td>
              <td class="text-end text-nowrap"><?= e(money((float)$s['discount_price'])) ?>
                <div class="small text-body-secondary">−<?= (int)round((1 - (float)$s['discount_price'] / (float)$s['base_price']) * 100) ?>% so với <?= e(money((float)$s['base_price'])) ?></div></td>
              <td class="text-end text-nowrap"><?= e(qty_vn((float)$s['remaining_quantity'], $u)) ?> / <?= e(qty_vn((float)$s['surplus_quantity'], $u)) ?>
                <?php if ((float)$s['reserved_quantity'] > 0): ?><div class="small text-body-secondary">giữ chỗ <?= e(qty_vn((float)$s['reserved_quantity'], $u)) ?></div><?php endif; ?></td>
              <td class="small"><?= e(date_vn($s['start_at'], true)) ?> → <?= e(date_vn($s['end_at'], true)) ?>
                <?php if ((int)$s['is_closed'] === 1): ?><div class="text-body-secondary">Kết thúc sớm <?= e(date_vn($s['closed_at'], true)) ?></div><?php endif; ?></td>
              <td><?= label_badge(SURPLUS_STATE_LABELS, $state) ?></td>
              <td class="text-end text-nowrap">
                <?php if ($state !== 'ended'): ?>
                  <?php if (!(int)$s['has_orders']): ?>
                    <a class="btn btn-sm btn-outline-primary" href="<?= e(url('supplier/surplus.php', ['edit' => (int)$s['id']])) ?>">Sửa</a>
                  <?php endif; ?>
                  <form class="d-inline" method="post" action="<?= e(url('supplier/surplus.php')) ?>" data-confirm="Kết thúc sớm đợt dư thừa này?">
                    <?= csrf_field() ?><input type="hidden" name="action" value="close"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger">Kết thúc sớm</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
