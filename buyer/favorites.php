<?php
/**
 * File: buyer/favorites.php
 * UC-B03: danh sách nông sản và nhà cung cấp đã lưu (hai tab), 20 mục mỗi trang, mỗi trang một câu JOIN.
 * Mục không còn hiện công khai (tạm ngừng, bị ẩn, nhà cung cấp bị khóa…) vẫn ở trong danh sách để Buyer bỏ lưu,
 * nhưng không có link và không hiện giá. Bỏ lưu gửi POST tới buyer/favorite.php rồi quay lại đúng trang này.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_BUYER);
$pdo = db();
$bid = (int)$me['buyer_id'];

$type = query('type') === 'supplier' ? 'supplier' : 'product';
$list = buyer_favorites($pdo, $bid, $type, max(1, (int)query('page', '1')));
$counts = db_row($pdo, 'SELECT SUM(product_id IS NOT NULL) AS product, SUM(supplier_id IS NOT NULL) AS supplier FROM favorites WHERE buyer_id = ?', [$bid]);
$here = 'buyer/favorites.php?type=' . $type . ($list['page'] > 1 ? '&page=' . $list['page'] : '');
$pager = pager_links($list['page'], $list['pages'], static fn(int $p): string => url('buyer/favorites.php', ['type' => $type] + ($p > 1 ? ['page' => $p] : [])));

$removeForm = static function (int $id) use ($type, $here): string {
    return '<form method="post" action="' . e(url('buyer/favorite.php')) . '">' . csrf_field()
        . '<input type="hidden" name="action" value="remove"><input type="hidden" name="type" value="' . e($type) . '">'
        . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="return" value="' . e($here) . '">'
        . '<button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-heartbreak" aria-hidden="true"></i> Bỏ lưu</button></form>';
};

$page_title  = 'Yêu thích';
$page_layout = 'app';
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Yêu thích</h1>
    <p>Nông sản và nhà cung cấp bạn đã lưu. Bấm ♡ Lưu ở trang chi tiết nông sản hoặc trang hồ sơ nhà cung cấp để thêm.</p>
  </div>

  <ul class="nav nav-tabs mb-3">
    <?php foreach (['product' => 'Nông sản', 'supplier' => 'Nhà cung cấp'] as $k => $label): ?>
      <li class="nav-item">
        <a class="nav-link<?= $k === $type ? ' active' : '' ?>"<?= $k === $type ? ' aria-current="page"' : '' ?> href="<?= e(url('buyer/favorites.php', ['type' => $k])) ?>">
          <?= e($label) ?> <span class="badge text-bg-light"><?= (int)($counts[$k] ?? 0) ?></span></a>
      </li>
    <?php endforeach; ?>
  </ul>

  <?php if ($list['rows'] === []): ?>
    <?= render_empty($type === 'product' ? 'Chưa lưu nông sản nào' : 'Chưa lưu nhà cung cấp nào',
        'Danh sách yêu thích giúp bạn tìm lại nhanh nguồn hàng hay mua.',
        $type === 'product' ? ['Xem Marketplace' => url('marketplace/')] : ['Xem nhà cung cấp' => url('suppliers/')]) ?>
  <?php else: ?>
    <ul class="fav-list">
      <?php foreach ($list['rows'] as $r): $public = (int)$r['is_public'] === 1; ?>
        <li class="fav-item<?= $public ? '' : ' is-gone' ?>">
          <?php if ($type === 'product'): ?>
            <img class="thumb" src="<?= e(image_src($r['image_path'])) ?>" alt="" width="64" height="64" loading="lazy">
            <div class="fav-item__body">
              <?php if ($public): ?>
                <a class="fw-semibold" href="<?= e(url('marketplace/product.php', ['id' => (int)$r['id']])) ?>"><?= e($r['name']) ?></a>
                <div class="small text-body-secondary"><?= e($r['supplier_name']) ?></div>
                <div class="small"><?= e(money((float)$r['base_price'])) ?>/<?= e(UNIT_LABELS[$r['unit']] ?? $r['unit']) ?>
                  · <?= (float)$r['available'] > 0 ? 'Có thể đặt ' . e(qty_vn((float)$r['available'], $r['unit'])) : '<span class="text-danger">Tạm hết hàng</span>' ?></div>
              <?php else: ?>
                <span class="fw-semibold"><?= e($r['name']) ?></span>
                <div class="small text-body-secondary"><?= e($r['supplier_name']) ?> · Hiện không còn bán</div>
              <?php endif; ?>
            </div>
          <?php else: ?>
            <?= supplier_logo_html($r, 'supplier-logo thumb') ?>
            <div class="fav-item__body">
              <?php if ($public): ?>
                <a class="fw-semibold" href="<?= e(url('suppliers/view.php', ['slug' => $r['slug']])) ?>"><?= e($r['name']) ?></a>
                <div class="small text-body-secondary"><?= e($r['province_name']) ?> · <?= e(rating_text((float)$r['rating_avg'], (int)$r['rating_count'])) ?></div>
              <?php else: ?>
                <span class="fw-semibold"><?= e($r['name']) ?></span>
                <div class="small text-body-secondary">Hiện không còn hoạt động trên sàn</div>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          <div class="fav-item__actions"><?= $removeForm((int)$r['id']) ?></div>
        </li>
      <?php endforeach; ?>
    </ul>
    <?= render_pager($pager, 'Phân trang danh sách yêu thích') ?>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
