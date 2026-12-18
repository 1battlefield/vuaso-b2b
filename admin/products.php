<?php
/**
 * File: admin/products.php
 * UC-A06 kiểm duyệt nông sản và đợt dư thừa, UC-A07 kiểm duyệt nguồn cung mùa vụ: ẩn / hiện lại kèm lý do, thông báo Supplier.
 * ?tab=product|surplus|seasonal, ?hidden=1 chỉ mục đang bị ẩn, ?q= tìm theo tên nông sản hoặc nhà cung cấp.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_ADMIN);
$pdo = db();
$uid = (int)$me['id'];

$tabs = ['product' => 'Nông sản', 'surplus' => 'Đợt dư thừa', 'seasonal' => 'Mùa vụ'];
$tab = array_key_exists(query('tab'), $tabs) ? query('tab') : 'product';
$hidden = query('hidden') === '1';
$q = clean_text(query('q'));
$back = array_filter(['tab' => $tab !== 'product' ? $tab : '', 'hidden' => $hidden ? '1' : '', 'q' => $q], static fn($v): bool => $v !== '');

if (is_post()) {
    csrf_verify();
    $action = input('action');
    try {
        if (!in_array($action, ['hide', 'unhide'], true)) {
            throw new BizError('Thao tác không hợp lệ.');
        }
        admin_set_hidden($pdo, $uid, input('type'), (int)input('id'), $action === 'hide', input_raw('reason'));
        flash('success', $action === 'hide' ? 'Đã ẩn và thông báo cho nhà cung cấp.' : 'Đã hiện lại và thông báo cho nhà cung cấp.');
    } catch (BizError $e) {
        flash('danger', $e->getMessage());
    }
    redirect('admin/products.php', $back);
}

$where = ['1 = 1'];
$params = [];
if ($hidden) {
    $where[] = 't.is_hidden = 1';
}
$like = '%' . like_escape($q) . '%';
[$sql, $nameCol] = match ($tab) {
    'product'  => ["FROM products t JOIN suppliers s ON s.id = t.supplier_id JOIN categories c ON c.id = t.category_id", 't.name'],
    'surplus'  => ["FROM surplus_products t JOIN products p ON p.id = t.product_id JOIN suppliers s ON s.id = p.supplier_id", 'p.name'],
    default    => ["FROM seasonal_supplies t JOIN suppliers s ON s.id = t.supplier_id JOIN categories c ON c.id = t.category_id", 't.product_name'],
};
if ($q !== '') {
    $where[] = "($nameCol LIKE ? ESCAPE '!' OR s.business_name LIKE ? ESCAPE '!')";
    array_push($params, $like, $like);
}
$sql .= ' WHERE ' . implode(' AND ', $where);
$total = (int)db_one($pdo, "SELECT COUNT(*) $sql", $params);
$pages = max(1, (int)ceil($total / ADMIN_PER_PAGE));
$page = min(max(1, (int)query('page', '1')), $pages);
$cols = match ($tab) {
    'product'  => 't.id, t.name AS title, t.unit, t.base_price AS price, t.stock_quantity, t.status, c.name AS category',
    'surplus'  => 't.id, p.name AS title, p.unit, t.discount_price AS price, t.remaining_quantity, t.start_at, t.end_at, t.is_closed, t.product_id,
                   (t.is_closed = 0 AND t.end_at > NOW()) AS is_live',
    default    => 't.id, t.product_name AS title, t.unit, t.expected_price AS price, t.available_quantity, t.harvest_start, t.harvest_end, t.status, c.name AS category',
};
$rows = db_all($pdo, "SELECT $cols, t.is_hidden, t.hidden_reason, s.business_name AS supplier_name, s.id AS supplier_id $sql
                      ORDER BY t.is_hidden DESC, t.id DESC LIMIT " . ADMIN_PER_PAGE . ' OFFSET ' . (($page - 1) * ADMIN_PER_PAGE), $params);
$pager = pager_links($page, $pages, static fn(int $p): string => url('admin/products.php', $back + ($p > 1 ? ['page' => $p] : [])));

$page_title = 'Kiểm duyệt nông sản';
$page_layout = 'app';
$page_scripts = ['js/order.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Kiểm duyệt nông sản</h1>
    <p>Ẩn nội dung vi phạm kèm lý do; nhà cung cấp nhận thông báo. Nông sản bị ẩn rời Marketplace, không chốt được báo giá và đơn chờ chỉ có thể bị từ chối.</p>
  </div>
  <ul class="nav nav-tabs mb-3 flex-nowrap overflow-auto">
    <?php foreach ($tabs as $k => $label): ?>
      <li class="nav-item"><a class="nav-link text-nowrap<?= $k === $tab ? ' active' : '' ?>" href="<?= e(url('admin/products.php', $k !== 'product' ? ['tab' => $k] : [])) ?>"><?= e($label) ?></a></li>
    <?php endforeach; ?>
  </ul>
  <form class="row g-2 align-items-end mb-3" method="get">
    <?php if ($tab !== 'product'): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
    <div class="col-sm-6 col-lg-5"><label class="form-label" for="q">Tìm</label>
      <input class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Tên nông sản hoặc nhà cung cấp" maxlength="100"></div>
    <div class="col-sm-3 col-lg-3"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="hidden" name="hidden" value="1"<?= $hidden ? ' checked' : '' ?>>
      <label class="form-check-label" for="hidden">Chỉ mục đang bị ẩn</label></div></div>
    <div class="col-sm-3 col-lg-2"><button class="btn btn-primary w-100" type="submit">Lọc</button></div>
  </form>
  <p class="small text-body-secondary"><?= e(number_vn($total)) ?> mục.</p>
  <?php if ($rows === []): ?>
    <?= render_empty('Không có mục phù hợp', 'Thử bỏ bớt điều kiện lọc.') ?>
  <?php else: ?>
    <div class="admin-cards">
      <?php foreach ($rows as $r): $isHidden = (int)$r['is_hidden'] === 1; ?>
        <article class="panel mb-3">
          <div class="d-flex flex-wrap justify-content-between gap-2">
            <div class="text-break">
              <h2 class="h6 mb-1"><?= e($r['title']) ?> <?= $isHidden ? '<span class="badge text-bg-danger">Đang bị ẩn</span>' : '' ?></h2>
              <div class="small text-body-secondary">
                <a href="<?= e(url('admin/suppliers.php', ['id' => (int)$r['supplier_id']])) ?>"><?= e($r['supplier_name']) ?></a>
                <?php if ($tab === 'product'): ?>
                  · <?= e($r['category']) ?> · <?= e(money((float)$r['price'])) ?>/<?= e(unit_label($r['unit'])) ?> · tồn <?= e(qty_vn((float)$r['stock_quantity'])) ?> <?= e(unit_label($r['unit'])) ?> · <?= label_badge(PRODUCT_STATUS_LABELS, $r['status']) ?>
                <?php elseif ($tab === 'surplus'): ?>
                  · giá ưu đãi <?= e(money((float)$r['price'])) ?> · còn <?= e(qty_vn((float)$r['remaining_quantity'])) ?> <?= e(unit_label($r['unit'])) ?>
                  · <?= e(date_vn($r['start_at'], true)) ?> – <?= e(date_vn($r['end_at'], true)) ?> · <?= (int)$r['is_live'] === 1 ? 'chưa kết thúc' : 'đã kết thúc' ?>
                <?php else: ?>
                  · <?= e($r['category']) ?> · thu hoạch <?= e(date_vn($r['harvest_start'])) ?> – <?= e(date_vn($r['harvest_end'])) ?>
                  · có thể cung cấp <?= e(qty_vn((float)$r['available_quantity'])) ?> <?= e(unit_label($r['unit'])) ?> · <?= label_badge(SEASONAL_STATUS_LABELS, $r['status']) ?>
                <?php endif; ?>
              </div>
              <?php if ($isHidden && $r['hidden_reason']): ?><div class="small mt-1">Lý do ẩn: <?= e($r['hidden_reason']) ?></div><?php endif; ?>
            </div>
            <form class="admin-reason-form" method="post"<?= $isHidden ? '' : ' data-confirm="Ẩn ' . e($r['title']) . '?"' ?>><?= csrf_field() ?>
              <input type="hidden" name="type" value="<?= e($tab) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <input type="hidden" name="action" value="<?= $isHidden ? 'unhide' : 'hide' ?>">
              <label class="visually-hidden" for="reason<?= (int)$r['id'] ?>">Lý do</label>
              <div class="input-group input-group-sm">
                <input class="form-control" id="reason<?= (int)$r['id'] ?>" name="reason" maxlength="255" required placeholder="<?= $isHidden ? 'Lý do hiện lại' : 'Lý do ẩn' ?>">
                <button class="btn <?= $isHidden ? 'btn-outline-success' : 'btn-outline-danger' ?>" type="submit" data-once><?= $isHidden ? 'Hiện lại' : 'Ẩn' ?></button>
              </div>
            </form>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <?= render_pager($pager) ?>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
