<?php
/**
 * File: supplier/product-edit.php
 * UC-S02 Thêm, sửa nông sản (danh mục, mô tả, giá niêm yết, tồn kho, đơn vị, MOQ, ngày thu hoạch, chất lượng,
 * tiêu chuẩn canh tác), quản lý nhiều ảnh (tối đa 8, chọn ảnh chính, xóa) và
 * UC-S03 bậc giá "từ X đơn vị, giá Y" kèm xem trước bảng giá Buyer thấy (assets/js/supplier.js).
 * ?id= chỉ dùng để chọn nông sản; includes/supplier.php kiểm tra nông sản thuộc Supplier trong phiên (BR04).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_approved_supplier();
$pdo = db();
$uid = (int)$me['id'];
$productId = (int)query('id') ?: null;
$product = $productId !== null ? supplier_product_for_edit($pdo, (int)$me['supplier_id'], $productId) : null;
if ($productId !== null && $product === null) {
    abort(404, 'Không tìm thấy nông sản của bạn.');
}
$supplier = db_row($pdo, 'SELECT province_id FROM suppliers WHERE id = ?', [(int)$me['supplier_id']]);

$fields = ['name', 'category_id', 'province_id', 'description', 'unit', 'base_price', 'stock_quantity', 'min_order_qty',
           'harvest_date', 'quality_grade', 'quality_note', 'farming_standard'];
$old = array_fill_keys($fields, '');
if ($product !== null) {
    foreach ($fields as $f) {
        $old[$f] = (string)($product[$f] ?? '');
    }
    $old['base_price'] = qty_raw((float)$product['base_price']);
    $old['stock_quantity'] = qty_raw((float)$product['stock_quantity']);
    $old['min_order_qty'] = qty_raw((float)$product['min_order_qty']);
    $old['stock_seen'] = $old['stock_quantity'];
} else {
    $old = array_merge($old, ['province_id' => (string)$supplier['province_id'], 'unit' => 'kg', 'min_order_qty' => '1',
                              'quality_grade' => 'standard', 'farming_standard' => 'conventional']);
}
$errors = [];
$tierError = null;
$tierRows = null;
$self = ['id' => $productId];

if (is_post()) {
    csrf_verify();
    $action = input('action');
    try {
        if ($action === 'save') {
            foreach ($fields as $f) {
                $old[$f] = input($f);
            }
            $old['stock_seen'] = input('stock_seen');   // lỗi kiểm tra đầu vào: giữ số đã thấy, không lặng lẽ lấy số mới
            [$d, $errors] = supplier_product_validate($pdo, $_POST, $product ? (int)$product['category_id'] : null);
            if ($errors === [] && $productId !== null) {
                // Form cũ không có stock_seen: coi như đã thấy đúng số gửi lên, nên đổi tồn kho khác số hiện tại sẽ bị chặn
                $seen = input('stock_seen');
                $d['stock_seen'] = is_numeric($seen) ? (float)$seen : $d['stock_quantity'];
                $d['stock_seen_missing'] = !is_numeric($seen);
            }
            if ($errors === []) {
                $id = supplier_product_save($pdo, $uid, $productId, $d);
                flash('success', $productId === null ? 'Đã thêm nông sản. Bạn có thể tải ảnh và đặt bậc giá ngay bên dưới.' : 'Đã lưu nông sản.');
                redirect('supplier/product-edit.php', ['id' => $id]);
            }
        } elseif ($productId === null) {
            throw new BizError('Hãy lưu nông sản trước.');
        } elseif ($action === 'images') {
            $files = uploaded_files('images');
            if ($files === []) {
                throw new BizError('Vui lòng chọn ít nhất một ảnh.');
            }
            if (count($files) > SUPPLIER_MAX_IMAGES) {
                throw new BizError('Mỗi lần tải tối đa ' . SUPPLIER_MAX_IMAGES . ' ảnh.');
            }
            $paths = supplier_upload_images($files);
            supplier_product_add_images($pdo, $uid, $productId, $paths);   // lỗi thì tự xóa các file vừa tải
            flash('success', 'Đã tải lên ' . count($paths) . ' ảnh.');
            redirect('supplier/product-edit.php', $self);
        } elseif ($action === 'image_primary' || $action === 'image_delete') {
            $action === 'image_primary'
                ? supplier_product_primary_image($pdo, $uid, (int)input('image_id'))
                : supplier_product_delete_image($pdo, $uid, (int)input('image_id'));
            flash('success', $action === 'image_primary' ? 'Đã đổi ảnh chính.' : 'Đã xóa ảnh.');
            redirect('supplier/product-edit.php', $self);
        } elseif ($action === 'tiers') {
            $mins = is_array($_POST['tier_min'] ?? null) ? $_POST['tier_min'] : [];
            $prices = is_array($_POST['tier_price'] ?? null) ? $_POST['tier_price'] : [];
            $tierRows = array_map(null, array_values($mins), array_values($prices));
            [$tiers, $tierError] = supplier_tiers_from_input(array_values($mins), array_values($prices), (string)$product['unit']);
            if ($tierError === null) {
                supplier_tiers_save($pdo, $uid, $productId, $tiers);
                flash('success', $tiers === [] ? 'Đã xóa mọi bậc giá; Buyer mua theo giá niêm yết.' : 'Đã lưu ' . count($tiers) . ' bậc giá.');
                redirect('supplier/product-edit.php', $self);
            }
        } else {
            throw new BizError('Thao tác không hợp lệ.');
        }
    } catch (BizError $e) {
        if ($action === 'save' && $productId !== null) {
            // Giữ các ô khác; tồn kho đã đổi thì hiện số mới để Supplier nhập lại
            $now = qty_raw((float)db_one($pdo, 'SELECT stock_quantity FROM products WHERE id = ?', [$productId]));
            if ($now !== input('stock_seen')) {
                $old['stock_quantity'] = $now;
            }
            $old['stock_seen'] = $now;
        }
        if ($action === 'tiers') {
            $tierError = $e->getMessage();
        } else {
            $errors['form'] = $e->getMessage();
        }
    }
}

$images = $product ? db_all($pdo, 'SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order, id', [$productId]) : [];
$tiers = $product ? supplier_tiers($pdo, $productId) : [];
if ($tierRows === null) {
    $tierRows = array_map(static fn($t) => [qty_raw($t['min']), qty_raw($t['price'])], $tiers);
}
while (count($tierRows) < max(3, count($tiers) + 1) && count($tierRows) < SUPPLIER_MAX_TIERS) {
    $tierRows[] = ['', ''];
}
$pool = $product ? supplier_surplus_pool_row($pdo, $productId) : null;
$archived = $product !== null && $product['status'] === 'archived';
$unitLabel = unit_label((string)($product['unit'] ?? 'kg'));

$page_title  = $product ? 'Sửa nông sản' : 'Thêm nông sản';
$page_layout = 'app';
$page_scripts = ['js/supplier.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-2">
    <div>
      <h1><?= $product ? e($product['name']) : 'Thêm nông sản' ?></h1>
      <p><a href="<?= e(url('supplier/products.php')) ?>">← Danh sách nông sản</a>
        <?php if ($product): ?> · <?= label_badge(PRODUCT_STATUS_LABELS, $product['status']) ?><?php endif; ?></p>
    </div>
    <?php if ($product): ?>
      <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary" href="<?= e(url('marketplace/product.php', ['id' => $productId])) ?>">Xem trên sàn</a>
        <?php if (!$archived && $product['status'] === 'active' && $pool === null): ?>
          <a class="btn btn-outline-success" href="<?= e(url('supplier/surplus.php', ['product' => $productId])) ?>">Đăng bán dư thừa</a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>

  <?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger" role="alert"><?= e($errors['form']) ?></div>
  <?php elseif ($errors): ?>
    <div class="alert alert-danger" role="alert">Vui lòng kiểm tra lại các ô được đánh dấu.</div>
  <?php endif; ?>
  <?php if ($product && (int)$product['is_hidden'] === 1): ?>
    <div class="status-callout is-danger mb-4">Admin đã ẩn nông sản này<?= $product['hidden_reason'] ? ': ' . e($product['hidden_reason']) : '' ?>. Liên hệ Admin để được xem xét lại.</div>
  <?php endif; ?>
  <?php if ($archived): ?>
    <div class="status-callout mb-4">Nông sản đã ngừng kinh doanh (đã có đơn hàng nên được giữ lại để tra cứu) và không sửa được nữa.</div>
  <?php endif; ?>
  <?php if ($pool !== null): ?>
    <div class="status-callout is-success mb-4">Đang có đợt dư thừa <?= e(qty_vn((float)$pool['remaining_quantity'], $product['unit'])) ?> giá
      <?= e(money((float)$pool['discount_price'])) ?> đến <?= e(date_vn($pool['end_at'], true)) ?>. Đơn vị tính không đổi được và
      tồn kho không giảm được dưới phần dành cho đợt. <a href="<?= e(url('supplier/surplus.php')) ?>">Quản lý đợt dư thừa</a></div>
  <?php endif; ?>

  <form class="panel mb-4" method="post" action="<?= e(url('supplier/product-edit.php', $productId ? $self : [])) ?>" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="save">
    <?php if ($product): ?><input type="hidden" name="stock_seen" value="<?= e($old['stock_seen']) ?>"><?php endif; ?>
    <fieldset<?= $archived ? ' disabled' : '' ?>>
    <h2 class="panel-title">Thông tin nông sản</h2>
    <div class="row g-3">
      <div class="col-md-8"><?= supplier_input('name', 'Tên nông sản', $old['name'], $errors, 'maxlength="150"', '', true) ?></div>
      <div class="col-md-4"><?= supplier_select('category_id', 'Danh mục', supplier_category_options($pdo, $product ? (int)$product['category_id'] : null), $old['category_id'], $errors) ?></div>
      <div class="col-md-3"><?= supplier_select('unit', 'Đơn vị tính', UNIT_LABELS, $old['unit'], $errors, true, 'data-unit-select') ?></div>
      <div class="col-md-3"><?= supplier_input('base_price', 'Giá niêm yết (đồng/đơn vị)', $old['base_price'], $errors, 'inputmode="numeric" maxlength="13"', 'Số nguyên, ví dụ 25000', true) ?></div>
      <div class="col-md-3"><?= supplier_input('stock_quantity', 'Tồn kho', $old['stock_quantity'], $errors, 'inputmode="decimal" maxlength="13"',
          $product ? 'Không dưới ' . qty_vn((float)$product['reserved_quantity'] + supplier_surplus_pool($pool), $product['unit']) . ' (giữ chỗ + dư thừa)' : 'kg, tấn: tối đa 2 chữ số thập phân', true) ?></div>
      <div class="col-md-3"><?= supplier_input('min_order_qty', 'Đặt tối thiểu (MOQ)', $old['min_order_qty'], $errors, 'inputmode="decimal" maxlength="13"', 'Thùng, bao, bó, trái: số nguyên', true) ?></div>
      <div class="col-md-4"><?= supplier_select('province_id', 'Khu vực cung cấp', supplier_province_options($pdo), $old['province_id'], $errors) ?></div>
      <div class="col-md-4"><?= supplier_input('harvest_date', 'Ngày thu hoạch của lô hàng', $old['harvest_date'], $errors, 'type="date"') ?></div>
      <div class="col-md-4"><?= supplier_select('farming_standard', 'Tiêu chuẩn canh tác', FARMING_LABELS, $old['farming_standard'], $errors) ?></div>
      <div class="col-md-4"><?= supplier_select('quality_grade', 'Phân loại chất lượng', QUALITY_LABELS, $old['quality_grade'], $errors) ?></div>
      <div class="col-md-8"><?= supplier_input('quality_note', 'Ghi chú chất lượng, ngoại hình', $old['quality_note'], $errors, 'maxlength="255"', 'Ví dụ: kích cỡ không đều, vẫn tươi và đảm bảo chất lượng sử dụng') ?></div>
      <div class="col-12"><?= supplier_input('description', 'Mô tả', $old['description'], $errors, 'data-textarea rows="5" maxlength="5000"') ?></div>
    </div>
    <button class="btn btn-primary mt-4" type="submit"><?= $product ? 'Lưu thay đổi' : 'Thêm nông sản' ?></button>
    </fieldset>
  </form>

  <?php if ($product && !$archived): ?>
  <section class="panel mb-4" aria-labelledby="imgTitle">
    <h2 class="panel-title" id="imgTitle">Ảnh (<?= count($images) ?>/<?= SUPPLIER_MAX_IMAGES ?>)</h2>
    <?php if ($images): ?>
      <div class="gallery-edit mb-3">
        <?php foreach ($images as $img): ?>
          <figure class="<?= (int)$img['is_primary'] === 1 ? 'is-primary' : '' ?>">
            <img src="<?= e(image_src($img['image_path'])) ?>" alt="Ảnh <?= e($product['name']) ?>" width="160" height="120" loading="lazy">
            <figcaption class="d-flex flex-wrap gap-1 mt-2">
              <?php if ((int)$img['is_primary'] === 1): ?>
                <span class="badge text-bg-success">Ảnh chính</span>
              <?php else: ?>
                <form method="post" action="<?= e(url('supplier/product-edit.php', $self)) ?>">
                  <?= csrf_field() ?><input type="hidden" name="action" value="image_primary"><input type="hidden" name="image_id" value="<?= (int)$img['id'] ?>">
                  <button class="btn btn-sm btn-outline-success">Đặt làm ảnh chính</button>
                </form>
              <?php endif; ?>
              <form method="post" action="<?= e(url('supplier/product-edit.php', $self)) ?>" data-confirm="Xóa ảnh này?">
                <?= csrf_field() ?><input type="hidden" name="action" value="image_delete"><input type="hidden" name="image_id" value="<?= (int)$img['id'] ?>">
                <button class="btn btn-sm btn-outline-danger">Xóa</button>
              </form>
            </figcaption>
          </figure>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if (count($images) < SUPPLIER_MAX_IMAGES): ?>
      <form method="post" action="<?= e(url('supplier/product-edit.php', $self)) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?><input type="hidden" name="action" value="images">
        <label class="form-label" for="images">Tải thêm ảnh</label>
        <div class="input-group">
          <input class="form-control" type="file" id="images" name="images[]" multiple accept="image/jpeg,image/png,image/webp"
                 data-multi-images data-max-count="<?= (int)(SUPPLIER_MAX_IMAGES - count($images)) ?>" data-max-bytes="<?= e((int)config('upload.max_bytes', 2097152)) ?>"
                 data-max-total="<?= e(post_max_bytes()) ?>" aria-describedby="imagesHelp">
          <button class="btn btn-outline-primary" type="submit">Tải lên</button>
        </div>
        <div class="form-text" id="imagesHelp">JPG, PNG hoặc WEBP, mỗi ảnh tối đa 2 MB, còn thêm được <?= (int)(SUPPLIER_MAX_IMAGES - count($images)) ?> ảnh.
          Ảnh lớn được thu về <?= PRODUCT_IMAGE_DIM ?> px và xóa thông tin vị trí GPS.</div>
      </form>
    <?php endif; ?>
  </section>

  <section class="panel" aria-labelledby="tierTitle" data-tier-editor data-base-price="<?= e(qty_raw((float)$product['base_price'])) ?>"
           data-moq="<?= e(qty_raw((float)$product['min_order_qty'])) ?>" data-unit="<?= e($unitLabel) ?>">
    <h2 class="panel-title" id="tierTitle">Bậc giá theo số lượng</h2>
    <p class="text-body-secondary">Mua từ ngưỡng nào trở lên thì hưởng đơn giá của bậc đó. Ngưỡng phải lớn hơn MOQ
      (<?= e(qty_vn((float)$product['min_order_qty'], $product['unit'])) ?>), không trùng nhau; ngưỡng cao hơn thì giá thấp hơn,
      và mọi bậc thấp hơn giá niêm yết <?= e(money((float)$product['base_price'])) ?> (BR06). Để trống cả dòng để xóa bậc.</p>
    <?php if ($tierError !== null): ?><div class="alert alert-danger" role="alert"><?= e($tierError) ?></div><?php endif; ?>
    <div class="row g-4">
      <div class="col-lg-6">
        <form method="post" action="<?= e(url('supplier/product-edit.php', $self)) ?>" novalidate>
          <?= csrf_field() ?><input type="hidden" name="action" value="tiers">
          <table class="table tier-table align-middle">
            <thead><tr><th scope="col">Từ (<?= e($unitLabel) ?>)</th><th scope="col">Đơn giá (đồng/<?= e($unitLabel) ?>)</th></tr></thead>
            <tbody data-tier-rows>
              <?php foreach ($tierRows as $i => [$min, $price]): ?>
                <tr>
                  <td><input class="form-control form-control-sm" name="tier_min[]" value="<?= e((string)$min) ?>" inputmode="decimal" maxlength="13" aria-label="Ngưỡng bậc <?= (int)$i + 1 ?>"></td>
                  <td><input class="form-control form-control-sm" name="tier_price[]" value="<?= e((string)$price) ?>" inputmode="numeric" maxlength="13" aria-label="Đơn giá bậc <?= (int)$i + 1 ?>"></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <div class="d-flex gap-2">
            <button class="btn btn-outline-secondary btn-sm" type="button" data-tier-add data-max="<?= SUPPLIER_MAX_TIERS ?>">Thêm dòng</button>
            <button class="btn btn-primary btn-sm" type="submit">Lưu bậc giá</button>
          </div>
        </form>
      </div>
      <div class="col-lg-6">
        <h3 class="h6">Bảng giá Buyer thấy</h3>
        <table class="table table-sm price-preview">
          <thead><tr><th scope="col">Số lượng</th><th scope="col" class="text-end">Đơn giá</th><th scope="col" class="text-end">Giảm</th></tr></thead>
          <tbody data-tier-preview>
            <?php
            $moq = (float)$product['min_order_qty'];
            $rows = array_merge([['min' => $moq, 'price' => (float)$product['base_price']]], $tiers);
            foreach ($rows as $i => $t):
                $next = $rows[$i + 1]['min'] ?? null; ?>
              <tr>
                <td><?= e('Từ ' . qty_vn($t['min'], $product['unit']) . ($next !== null ? ' đến dưới ' . qty_vn($next, $product['unit']) : ' trở lên')) ?></td>
                <td class="text-end"><?= e(money($t['price'])) ?></td>
                <td class="text-end"><?= $i === 0 ? '–' : e('−' . (int)round((1 - $t['price'] / (float)$product['base_price']) * 100) . '%') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <p class="small text-body-secondary mb-0" data-tier-message aria-live="polite"></p>
      </div>
    </div>
  </section>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
