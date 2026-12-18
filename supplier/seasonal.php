<?php
/**
 * File: supplier/seasonal.php
 * UC-S05 Nguồn cung mùa vụ: đăng, sửa, hủy nguồn cung sắp thu hoạch; khi thu hoạch thì chuyển thành
 * nông sản đang bán (tạo nông sản và đổi mùa vụ sang converted trong cùng một transaction).
 * BR13: chỉ dùng để Buyer tạo RFQ; sản lượng có thể cung cấp ≤ dự kiến; ngày kết thúc thu hoạch không ở quá khứ.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_approved_supplier();
$pdo = db();
$uid = (int)$me['id'];
$sid = (int)$me['supplier_id'];

$editId = (int)query('edit');
$convertId = (int)query('convert');
$target = null;
if ($editId > 0 || $convertId > 0) {
    $target = db_row($pdo, 'SELECT * FROM seasonal_supplies WHERE id = ? AND supplier_id = ?', [$editId ?: $convertId, $sid]);
    if ($target === null) {
        abort(404, 'Không tìm thấy nguồn cung mùa vụ của bạn.');
    }
}
$mode = $convertId > 0 ? 'convert' : 'save';
$errors = [];

$seasonFields = ['product_name', 'category_id', 'province_id', 'description', 'unit', 'harvest_start', 'harvest_end',
                 'expected_yield', 'available_quantity', 'expected_price', 'quality_grade', 'farming_standard'];
$productFields = ['name', 'category_id', 'province_id', 'description', 'unit', 'base_price', 'stock_quantity', 'min_order_qty',
                  'harvest_date', 'quality_grade', 'quality_note', 'farming_standard'];
if ($mode === 'convert') {
    $old = ['name' => $target['product_name'], 'category_id' => (string)$target['category_id'], 'province_id' => (string)$target['province_id'],
            'description' => (string)$target['description'], 'unit' => $target['unit'], 'base_price' => qty_raw((float)$target['expected_price']),
            'stock_quantity' => qty_raw((float)$target['available_quantity']), 'min_order_qty' => '1', 'harvest_date' => date('Y-m-d'),
            'quality_grade' => $target['quality_grade'], 'quality_note' => '', 'farming_standard' => $target['farming_standard']];
} elseif ($target) {
    $old = [];
    foreach ($seasonFields as $f) {
        $old[$f] = in_array($f, ['expected_yield', 'available_quantity', 'expected_price'], true) ? qty_raw((float)$target[$f]) : (string)$target[$f];
    }
} else {
    $supplierProvince = (string)db_one($pdo, 'SELECT province_id FROM suppliers WHERE id = ?', [$sid]);
    $old = array_merge(array_fill_keys($seasonFields, ''), ['province_id' => $supplierProvince, 'unit' => 'kg',
                       'quality_grade' => 'standard', 'farming_standard' => 'conventional']);
}

if (is_post()) {
    csrf_verify();
    $action = input('action');
    try {
        if ($action === 'cancel') {
            supplier_seasonal_cancel($pdo, $uid, (int)input('id'));
            flash('success', 'Đã hủy nguồn cung mùa vụ.');
            redirect('supplier/seasonal.php');
        } elseif ($action === 'convert' && $mode === 'convert') {
            foreach ($productFields as $f) {
                $old[$f] = input($f);
            }
            [$d, $errors] = supplier_product_validate($pdo, $_POST);
            if ($errors === []) {
                $pid = supplier_seasonal_convert($pdo, $uid, $convertId, $d);
                flash('success', 'Đã chuyển thành nông sản đang bán. Hãy thêm ảnh và bậc giá nếu cần.');
                redirect('supplier/product-edit.php', ['id' => $pid]);
            }
        } elseif ($action === 'save' && $mode === 'save') {
            foreach ($seasonFields as $f) {
                $old[$f] = input($f);
            }
            [$d, $errors] = supplier_seasonal_validate($pdo, $_POST, $target ? (int)$target['category_id'] : null);
            if ($errors === []) {
                $image = false;
                $new = null;
                if (($file = uploaded_file('image')) !== null) {
                    try {
                        $image = $new = upload_image($file, 'seasonal', ['max_dim' => PRODUCT_IMAGE_DIM]);
                    } catch (BizError $e) {
                        $errors['image'] = $e->getMessage();
                    }
                } elseif (input('remove_image') === '1') {
                    $image = null;
                }
                if ($errors === []) {
                    try {
                        [, $oldImage] = supplier_seasonal_save($pdo, $uid, $editId ?: null, $d, $image);
                    } catch (Throwable $e) {
                        upload_delete($new);
                        throw $e;
                    }
                    upload_delete($oldImage);
                    flash('success', $editId ? 'Đã lưu nguồn cung mùa vụ.' : 'Đã đăng nguồn cung mùa vụ. Buyer có thể tạo RFQ từ nguồn cung này.');
                    redirect('supplier/seasonal.php');
                }
            }
        } else {
            throw new BizError('Thao tác không hợp lệ.');
        }
    } catch (BizError $e) {
        $errors['form'] = $e->getMessage();
    }
}

$list = supplier_seasonal_list($pdo, $sid);
$categories = supplier_category_options($pdo, $mode === 'save' && $target ? (int)$target['category_id'] : null);   // chuyển thành nông sản: chỉ danh mục đang hiển thị
$provinces = supplier_province_options($pdo);
$closed = $target !== null && $target['status'] !== 'open';
$selfQuery = $editId ? ['edit' => $editId] : ($convertId ? ['convert' => $convertId] : []);

$page_title  = 'Nguồn cung mùa vụ';
$page_layout = 'app';
$page_scripts = ['js/supplier.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Nguồn cung mùa vụ</h1>
    <p>Đăng trước sản lượng sắp thu hoạch để doanh nghiệp gửi yêu cầu báo giá (RFQ). Nguồn cung mùa vụ không đặt mua trực tiếp được (BR13).</p>
  </div>

  <?php if (isset($errors['form'])): ?>
    <div class="alert alert-danger" role="alert"><?= e($errors['form']) ?></div>
  <?php elseif ($errors): ?>
    <div class="alert alert-danger" role="alert">Vui lòng kiểm tra lại các ô được đánh dấu.</div>
  <?php endif; ?>

  <?php if ($closed): ?>
    <div class="status-callout mb-4">Nguồn cung này <?= e(mb_strtolower(label_text(SEASONAL_STATUS_LABELS, $target['status']))) ?> nên không sửa hay chuyển được nữa.
      <a href="<?= e(url('supplier/seasonal.php')) ?>">Quay lại</a></div>
  <?php elseif ($mode === 'convert'): ?>
    <form class="panel mb-4" method="post" action="<?= e(url('supplier/seasonal.php', $selfQuery)) ?>" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="convert">
      <h2 class="panel-title">Chuyển "<?= e($target['product_name']) ?>" thành nông sản đang bán</h2>
      <p class="text-body-secondary">Điền giá niêm yết, tồn kho thực tế và số lượng đặt tối thiểu sau thu hoạch. Ảnh của nguồn cung được chép sang nông sản.</p>
      <div class="row g-3">
        <div class="col-md-8"><?= supplier_input('name', 'Tên nông sản', $old['name'], $errors, 'maxlength="150"', '', true) ?></div>
        <div class="col-md-4"><?= supplier_select('category_id', 'Danh mục', $categories, $old['category_id'], $errors) ?></div>
        <div class="col-md-3"><?= supplier_select('unit', 'Đơn vị tính', UNIT_LABELS, $old['unit'], $errors) ?></div>
        <div class="col-md-3"><?= supplier_input('base_price', 'Giá niêm yết (đồng/đơn vị)', $old['base_price'], $errors, 'inputmode="numeric" maxlength="13"', '', true) ?></div>
        <div class="col-md-3"><?= supplier_input('stock_quantity', 'Tồn kho', $old['stock_quantity'], $errors, 'inputmode="decimal" maxlength="13"', '', true) ?></div>
        <div class="col-md-3"><?= supplier_input('min_order_qty', 'Đặt tối thiểu (MOQ)', $old['min_order_qty'], $errors, 'inputmode="decimal" maxlength="13"', '', true) ?></div>
        <div class="col-md-4"><?= supplier_select('province_id', 'Khu vực cung cấp', $provinces, $old['province_id'], $errors) ?></div>
        <div class="col-md-4"><?= supplier_input('harvest_date', 'Ngày thu hoạch', $old['harvest_date'], $errors, 'type="date"') ?></div>
        <div class="col-md-4"><?= supplier_select('farming_standard', 'Tiêu chuẩn canh tác', FARMING_LABELS, $old['farming_standard'], $errors) ?></div>
        <div class="col-md-4"><?= supplier_select('quality_grade', 'Phân loại chất lượng', QUALITY_LABELS, $old['quality_grade'], $errors) ?></div>
        <div class="col-md-8"><?= supplier_input('quality_note', 'Ghi chú chất lượng', $old['quality_note'], $errors, 'maxlength="255"') ?></div>
        <div class="col-12"><?= supplier_input('description', 'Mô tả', $old['description'], $errors, 'data-textarea rows="4" maxlength="5000"') ?></div>
      </div>
      <div class="d-flex gap-2 mt-4">
        <button class="btn btn-primary" type="submit">Tạo nông sản đang bán</button>
        <a class="btn btn-link" href="<?= e(url('supplier/seasonal.php')) ?>">Hủy</a>
      </div>
    </form>
  <?php else: ?>
    <form class="panel mb-4" method="post" action="<?= e(url('supplier/seasonal.php', $selfQuery)) ?>" enctype="multipart/form-data" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <h2 class="panel-title"><?= $target ? 'Sửa nguồn cung: ' . e($target['product_name']) : 'Đăng nguồn cung mùa vụ' ?></h2>
      <div class="row g-3">
        <div class="col-md-8"><?= supplier_input('product_name', 'Tên nông sản sắp thu hoạch', $old['product_name'], $errors, 'maxlength="150"', '', true) ?></div>
        <div class="col-md-4"><?= supplier_select('category_id', 'Danh mục', $categories, $old['category_id'], $errors) ?></div>
        <div class="col-md-3"><?= supplier_input('harvest_start', 'Bắt đầu thu hoạch', $old['harvest_start'], $errors, 'type="date"', '', true) ?></div>
        <div class="col-md-3"><?= supplier_input('harvest_end', 'Kết thúc thu hoạch', $old['harvest_end'], $errors, 'type="date" min="' . e(date('Y-m-d')) . '"', 'Không ở quá khứ', true) ?></div>
        <div class="col-md-3"><?= supplier_select('unit', 'Đơn vị tính', UNIT_LABELS, $old['unit'], $errors) ?></div>
        <div class="col-md-3"><?= supplier_input('expected_price', 'Giá dự kiến (đồng/đơn vị)', $old['expected_price'], $errors, 'inputmode="numeric" maxlength="13"', '', true) ?></div>
        <div class="col-md-3"><?= supplier_input('expected_yield', 'Sản lượng dự kiến', $old['expected_yield'], $errors, 'inputmode="decimal" maxlength="13"', '', true) ?></div>
        <div class="col-md-3"><?= supplier_input('available_quantity', 'Có thể cung cấp qua sàn', $old['available_quantity'], $errors, 'inputmode="decimal" maxlength="13"', 'Không vượt sản lượng dự kiến', true) ?></div>
        <div class="col-md-3"><?= supplier_select('quality_grade', 'Phân loại chất lượng', QUALITY_LABELS, $old['quality_grade'], $errors) ?></div>
        <div class="col-md-3"><?= supplier_select('farming_standard', 'Tiêu chuẩn canh tác', FARMING_LABELS, $old['farming_standard'], $errors) ?></div>
        <div class="col-md-6"><?= supplier_select('province_id', 'Khu vực sản xuất', $provinces, $old['province_id'], $errors) ?></div>
        <div class="col-md-6">
          <label class="form-label" for="f_image">Ảnh minh họa</label>
          <input class="form-control<?= is_invalid($errors, 'image') ?>" type="file" id="f_image" name="image" accept="image/jpeg,image/png,image/webp"
                 data-avatar-input="" data-max-bytes="<?= e((int)config('upload.max_bytes', 2097152)) ?>">
          <?= field_error($errors, 'image') ?>
          <?php if ($target && !empty($target['image'])): ?>
            <div class="form-check mt-1"><input class="form-check-input" type="checkbox" id="remove_image" name="remove_image" value="1">
              <label class="form-check-label" for="remove_image">Xóa ảnh hiện tại</label></div>
          <?php endif; ?>
        </div>
        <div class="col-12"><?= supplier_input('description', 'Mô tả vụ mùa', $old['description'], $errors, 'data-textarea rows="4" maxlength="5000"') ?></div>
      </div>
      <div class="d-flex gap-2 mt-4">
        <button class="btn btn-primary" type="submit"><?= $target ? 'Lưu nguồn cung' : 'Đăng nguồn cung' ?></button>
        <?php if ($target): ?><a class="btn btn-link" href="<?= e(url('supplier/seasonal.php')) ?>">Hủy</a><?php endif; ?>
      </div>
    </form>
  <?php endif; ?>

  <section class="panel" aria-labelledby="listTitle">
    <h2 class="panel-title" id="listTitle">Nguồn cung đã đăng</h2>
    <?php if (!$list): ?>
      <p class="text-body-secondary mb-0">Chưa có nguồn cung mùa vụ nào.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th scope="col">Nông sản</th><th scope="col">Thu hoạch</th><th scope="col" class="text-end">Có thể cung cấp</th>
              <th scope="col" class="text-end">Giá dự kiến</th><th scope="col">Trạng thái</th><th scope="col"><span class="visually-hidden">Thao tác</span></th></tr></thead>
          <tbody>
          <?php foreach ($list as $s): $u = (string)$s['unit']; ?>
            <tr>
              <td><span class="fw-semibold"><?= e($s['product_name']) ?></span>
                <div class="small text-body-secondary"><?= e($s['category_name']) ?> · <?= e($s['province_name']) ?></div>
                <?php if ((int)$s['is_hidden'] === 1): ?><div class="small text-danger">Admin đã ẩn<?= $s['hidden_reason'] ? ': ' . e($s['hidden_reason']) : '' ?></div><?php endif; ?></td>
              <td class="small text-nowrap"><?= e(date_vn($s['harvest_start'])) ?> → <?= e(date_vn($s['harvest_end'])) ?></td>
              <td class="text-end text-nowrap"><?= e(qty_vn((float)$s['available_quantity'], $u)) ?>
                <div class="small text-body-secondary">dự kiến <?= e(qty_vn((float)$s['expected_yield'], $u)) ?></div></td>
              <td class="text-end text-nowrap"><?= e(money((float)$s['expected_price'])) ?>/<?= e(unit_label($u)) ?></td>
              <td><?= label_badge(SEASONAL_STATUS_LABELS, $s['status']) ?>
                <?php if ($s['status'] === 'converted' && $s['converted_product_id']): ?>
                  <div class="small"><a href="<?= e(url('supplier/product-edit.php', ['id' => (int)$s['converted_product_id']])) ?>">Xem nông sản</a></div>
                <?php endif; ?></td>
              <td class="text-end text-nowrap">
                <?php if ($s['status'] === 'open'): ?>
                  <a class="btn btn-sm btn-outline-primary" href="<?= e(url('supplier/seasonal.php', ['edit' => (int)$s['id']])) ?>">Sửa</a>
                  <a class="btn btn-sm btn-outline-success" href="<?= e(url('supplier/seasonal.php', ['convert' => (int)$s['id']])) ?>">Đã thu hoạch</a>
                  <form class="d-inline" method="post" action="<?= e(url('supplier/seasonal.php')) ?>" data-confirm="Hủy nguồn cung mùa vụ này?">
                    <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger">Hủy</button>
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
