<?php
/**
 * File: admin/categories.php
 * UC-A05 Quản lý danh mục hai cấp: thêm, sửa, ẩn/hiện, xóa danh mục chưa được dùng (BR05). Danh mục đang có nông sản chỉ ẩn được;
 * ẩn thì nông sản của danh mục đó rời Marketplace (category_visible_sql) nhưng Supplier vẫn sửa được nông sản (ô chọn ghi "(đã ẩn)").
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_ADMIN);
$pdo = db();
$uid = (int)$me['id'];

if (is_post()) {
    csrf_verify();
    $action = input('action');
    $id = (int)input('id');
    try {
        switch ($action) {
            case 'save':
                $saved = admin_category_save($pdo, $uid, $id > 0 ? $id : null, $_POST);
                flash('success', $id > 0 ? 'Đã lưu danh mục.' : 'Đã thêm danh mục.');
                redirect('admin/categories.php', ['edit' => $saved]);
            case 'hide':
            case 'show':
                admin_category_toggle($pdo, $uid, $id, $action === 'show');
                flash('success', $action === 'show' ? 'Đã hiện danh mục.' : 'Đã ẩn danh mục. Nông sản thuộc danh mục này không còn hiện trên Marketplace.');
                break;
            case 'delete':
                admin_category_delete($pdo, $uid, $id);
                flash('success', 'Đã xóa danh mục.');
                break;
            default:
                throw new BizError('Thao tác không hợp lệ.');
        }
    } catch (BizError $e) {
        flash('danger', $e->getMessage());
        if ($action === 'save') {
            $_SESSION['old_category'] = array_intersect_key($_POST, array_flip(['name', 'description', 'icon', 'parent_id', 'sort_order']));
            redirect('admin/categories.php', $id > 0 ? ['edit' => $id] : ['new' => 1]);
        }
    }
    redirect('admin/categories.php');
}

$rows = db_all($pdo, 'SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS products,
                             (SELECT COUNT(*) FROM seasonal_supplies s WHERE s.category_id = c.id) AS seasonal
                      FROM categories c ORDER BY COALESCE(c.parent_id, c.id), c.parent_id IS NOT NULL, c.sort_order, c.name');
$roots = array_values(array_filter($rows, static fn(array $c): bool => $c['parent_id'] === null));
$editId = (int)query('edit');
$edit = null;
if ($editId > 0) {
    foreach ($rows as $c) {
        if ((int)$c['id'] === $editId) {
            $edit = $c;
        }
    }
    if ($edit === null) {
        abort(404, 'Không tìm thấy danh mục.');
    }
}
$old = $_SESSION['old_category'] ?? null;
unset($_SESSION['old_category']);
$form = $old ?? ($edit ?? ['name' => '', 'description' => '', 'icon' => '', 'parent_id' => '', 'sort_order' => '0']);
$hasChildren = $edit !== null && array_filter($rows, static fn(array $c): bool => (int)$c['parent_id'] === (int)$edit['id']) !== [];

$page_title = 'Danh mục';
$page_layout = 'app';
$page_scripts = ['js/order.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Danh mục</h1>
    <p>Hai cấp: danh mục cấp 1 và danh mục con. Nhà cung cấp chỉ được chọn danh mục đang hiện (BR05). Danh mục đã được dùng chỉ ẩn được, không xóa được.</p>
  </div>
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="table-responsive">
        <table class="table align-middle">
          <thead><tr><th>Danh mục</th><th class="text-end">Nông sản</th><th class="text-end">Mùa vụ</th><th>Trạng thái</th><th><span class="visually-hidden">Thao tác</span></th></tr></thead>
          <tbody>
            <?php foreach ($rows as $c): $used = (int)$c['products'] + (int)$c['seasonal']; ?>
              <tr>
                <td class="text-break<?= $c['parent_id'] !== null ? ' ps-4' : ' fw-semibold' ?>">
                  <?php if ($c['icon']): ?><i class="bi <?= e($c['icon']) ?> me-1" aria-hidden="true"></i><?php endif; ?><?= e($c['name']) ?>
                  <div class="small text-body-secondary"><?= $c['parent_id'] !== null ? 'Danh mục con' : 'Cấp 1' ?> · thứ tự <?= (int)$c['sort_order'] ?></div>
                </td>
                <td class="text-end num"><?= (int)$c['products'] ?></td>
                <td class="text-end num"><?= (int)$c['seasonal'] ?></td>
                <td><?= (int)$c['is_active'] === 1 ? '<span class="badge text-bg-success">Đang hiện</span>' : '<span class="badge text-bg-secondary">Đã ẩn</span>' ?></td>
                <td class="text-nowrap">
                  <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('admin/categories.php', ['edit' => (int)$c['id']])) ?>">Sửa</a>
                  <form class="d-inline" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                    <input type="hidden" name="action" value="<?= (int)$c['is_active'] === 1 ? 'hide' : 'show' ?>">
                    <button class="btn btn-sm btn-outline-secondary" type="submit" data-once><?= (int)$c['is_active'] === 1 ? 'Ẩn' : 'Hiện' ?></button></form>
                  <?php if ($used === 0): ?>
                    <form class="d-inline" method="post" data-confirm="Xóa danh mục <?= e($c['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                      <input type="hidden" name="action" value="delete"><button class="btn btn-sm btn-outline-danger" type="submit" data-once>Xóa</button></form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <div class="col-lg-4">
      <section class="panel" aria-labelledby="fTitle">
        <h2 class="panel-title" id="fTitle"><?= $edit !== null ? 'Sửa ' . e($edit['name']) : 'Thêm danh mục' ?></h2>
        <form method="post" novalidate><?= csrf_field() ?>
          <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= $edit !== null ? (int)$edit['id'] : 0 ?>">
          <div class="mb-2"><label class="form-label" for="name">Tên</label>
            <input class="form-control" id="name" name="name" value="<?= e((string)$form['name']) ?>" maxlength="100" required></div>
          <div class="mb-2"><label class="form-label" for="parent_id">Danh mục cha</label>
            <select class="form-select" id="parent_id" name="parent_id"<?= $hasChildren ? ' disabled' : '' ?>>
              <option value="">(Cấp 1)</option>
              <?php foreach ($roots as $r): if ($edit !== null && (int)$r['id'] === (int)$edit['id']) { continue; } ?>
                <option value="<?= (int)$r['id'] ?>"<?= (string)$r['id'] === (string)$form['parent_id'] ? ' selected' : '' ?>><?= e($r['name']) ?><?= (int)$r['is_active'] === 0 ? ' (đã ẩn)' : '' ?></option>
              <?php endforeach; ?>
            </select>
            <?php if ($hasChildren): ?><div class="form-text">Danh mục đang có danh mục con nên giữ ở cấp 1.</div><?php endif; ?></div>
          <div class="mb-2"><label class="form-label" for="icon">Biểu tượng (Bootstrap Icons)</label>
            <input class="form-control" id="icon" name="icon" value="<?= e((string)$form['icon']) ?>" maxlength="44" placeholder="bi-basket2"></div>
          <div class="mb-2"><label class="form-label" for="sort_order">Thứ tự</label>
            <input class="form-control" id="sort_order" name="sort_order" value="<?= e((string)$form['sort_order']) ?>" inputmode="numeric" maxlength="3"></div>
          <div class="mb-3"><label class="form-label" for="description">Mô tả</label>
            <textarea class="form-control" id="description" name="description" rows="2" maxlength="500"><?= e((string)$form['description']) ?></textarea></div>
          <button class="btn btn-primary" type="submit" data-once><?= $edit !== null ? 'Lưu' : 'Thêm' ?></button>
          <?php if ($edit !== null): ?><a class="btn btn-link" href="<?= e(url('admin/categories.php')) ?>">Thêm mới</a><?php endif; ?>
        </form>
      </section>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
