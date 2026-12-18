<?php
/**
 * File: supplier/products.php
 * UC-S02 Danh sách nông sản của nhà cung cấp: lọc theo trạng thái, bật bán / tạm ngừng, xóa
 * (đã có đơn hàng hoặc báo giá thì chỉ chuyển "Ngừng kinh doanh", BR05), xem trước trên sàn.
 * Chỉ Supplier đã duyệt vào được (BR02). Mọi thao tác kiểm tra chủ sở hữu theo phiên trong includes/supplier.php (BR04).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_approved_supplier();
$pdo = db();
$filter = query('status');

if (is_post()) {
    csrf_verify();
    $id = (int)input('id');
    try {
        switch (input('action')) {
            case 'activate':
            case 'pause':
                supplier_product_set_status($pdo, (int)$me['id'], $id, input('action') === 'activate' ? 'active' : 'paused');
                flash('success', input('action') === 'activate' ? 'Đã bật bán nông sản.' : 'Đã tạm ngừng bán nông sản.');
                break;
            case 'delete':
                $mode = supplier_product_delete($pdo, (int)$me['id'], $id);
                flash('success', $mode === 'deleted' ? 'Đã xóa nông sản.'
                    : 'Nông sản đã có đơn hàng hoặc báo giá nên được chuyển sang "Ngừng kinh doanh" thay vì xóa hẳn (BR05).');
                break;
            default:
                flash('danger', 'Thao tác không hợp lệ.');
        }
    } catch (BizError $e) {
        flash('danger', $e->getMessage());
    }
    redirect('supplier/products.php', $filter !== '' ? ['status' => $filter] : []);
}

$rows = supplier_own_products($pdo, (int)$me['supplier_id'], $filter);
$tabs = ['' => 'Đang quản lý', 'active' => 'Đang bán', 'paused' => 'Tạm ngừng', 'archived' => 'Ngừng kinh doanh'];

$page_title  = 'Nông sản của tôi';
$page_layout = 'app';
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-2">
    <div>
      <h1>Nông sản của tôi</h1>
      <p>Thêm nông sản, ảnh, bậc giá theo số lượng và tồn kho. Nông sản đang bán tự hiện trên Marketplace.</p>
    </div>
    <a class="btn btn-primary" href="<?= e(url('supplier/product-edit.php')) ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm nông sản</a>
  </div>

  <ul class="nav nav-pills mb-3">
    <?php foreach ($tabs as $code => $label): ?>
      <li class="nav-item">
        <a class="nav-link<?= $filter === $code ? ' active' : '' ?>"<?= $filter === $code ? ' aria-current="page"' : '' ?>
           href="<?= e(url('supplier/products.php', $code === '' ? [] : ['status' => $code])) ?>"><?= e($label) ?></a>
      </li>
    <?php endforeach; ?>
  </ul>

  <section class="panel">
    <?php if (!$rows): ?>
      <p class="text-body-secondary mb-0">Chưa có nông sản nào ở mục này.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead>
            <tr><th scope="col">Nông sản</th><th scope="col" class="text-end">Giá niêm yết</th><th scope="col" class="text-end">Tồn kho</th>
                <th scope="col" class="text-end">Có thể đặt</th><th scope="col">Trạng thái</th><th scope="col"><span class="visually-hidden">Thao tác</span></th></tr>
          </thead>
          <tbody>
          <?php foreach ($rows as $p): $unit = (string)$p['unit']; ?>
            <tr>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <img class="thumb" src="<?= e(image_src($p['image_path'])) ?>" alt="" width="56" height="42">
                  <div>
                    <a class="fw-semibold" href="<?= e(url('supplier/product-edit.php', ['id' => (int)$p['id']])) ?>"><?= e($p['name']) ?></a>
                    <div class="small text-body-secondary"><?= e($p['category_name']) ?> · <?= (int)$p['tier_count'] ?> bậc giá
                      <?php if ((int)$p['open_surplus'] > 0): ?> · <span class="text-success">có đợt dư thừa</span><?php endif; ?></div>
                    <?php if ((int)$p['is_hidden'] === 1): ?>
                      <div class="small text-danger">Admin đã ẩn<?= $p['hidden_reason'] ? ': ' . e($p['hidden_reason']) : '' ?></div>
                    <?php endif; ?>
                  </div>
                </div>
              </td>
              <td class="text-end text-nowrap"><?= e(money((float)$p['base_price'])) ?>/<?= e(unit_label($unit)) ?></td>
              <td class="text-end text-nowrap"><?= e(qty_vn((float)$p['stock_quantity'], $unit)) ?></td>
              <td class="text-end text-nowrap"><?= e(qty_vn(product_available($p), $unit)) ?>
                <?php if ((float)$p['reserved_quantity'] > 0): ?><div class="small text-body-secondary">giữ chỗ <?= e(qty_vn((float)$p['reserved_quantity'], $unit)) ?></div><?php endif; ?></td>
              <td><?= label_badge(PRODUCT_STATUS_LABELS, $p['status']) ?></td>
              <td class="text-end text-nowrap">
                <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('marketplace/product.php', ['id' => (int)$p['id']])) ?>">Xem trên sàn</a>
                <?php if ($p['status'] !== 'archived'): ?>
                  <a class="btn btn-sm btn-outline-primary" href="<?= e(url('supplier/product-edit.php', ['id' => (int)$p['id']])) ?>">Sửa</a>
                  <form class="d-inline" method="post" action="<?= e(url('supplier/products.php', $filter !== '' ? ['status' => $filter] : [])) ?>">
                    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                    <?php if ($p['status'] === 'active'): ?>
                      <button class="btn btn-sm btn-outline-warning" name="action" value="pause">Tạm ngừng</button>
                    <?php else: ?>
                      <button class="btn btn-sm btn-outline-success" name="action" value="activate">Bật bán</button>
                    <?php endif; ?>
                  </form>
                  <form class="d-inline" method="post" action="<?= e(url('supplier/products.php', $filter !== '' ? ['status' => $filter] : [])) ?>"
                        data-confirm="Xóa nông sản &quot;<?= e($p['name']) ?>&quot;? Nếu đã có đơn hàng, nông sản chỉ chuyển sang Ngừng kinh doanh.">
                    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger" name="action" value="delete">Xóa</button>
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
