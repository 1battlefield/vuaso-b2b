<?php
/**
 * File: surplus/index.php
 * UC-C07 Xem chợ nông sản dư thừa: các đợt đang hiệu lực (nhãn Dư thừa, % giảm, số dư còn đặt được,
 * hạn ưu đãi), các đợt sắp mở; lọc theo danh mục và khu vực. Ai cũng xem được.
 * Hàng dư thừa là hàng đạt chất lượng bán bình thường (BR12), giao diện không dùng từ ngữ hàm ý kém chất lượng.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$pdo = db();
$filters = supply_filters($_GET, SURPLUS_SORTS, 'ending');
$result = surplus_search($pdo, $filters);
$f = $result['filters'];
$upcoming = $f['page'] === 1 ? surplus_upcoming($pdo, $f) : [];
$query = static function (array $override = []) use ($f): array {
    $q = array_merge(['cat' => $f['cat'], 'area' => $f['area'], 'sort' => $f['sort'] === 'ending' ? '' : $f['sort'], 'page' => ''], $override);
    return array_filter($q, static function ($v): bool { return $v !== '' && $v !== null && $v !== 1; });
};
$pager = pager_links($result['page'], $result['pages'], static function (int $n) use ($query): string {
    return url('surplus/', $query(['page' => $n > 1 ? (string)$n : '']));
});
$tree = catalog_categories($pdo);
$provinces = provinces_by_region($pdo);
$intro = site_contents('banner')[1] ?? null;

$page_title = 'Chợ nông sản dư thừa';
$page_layout = 'site';
$page_scripts = ['js/catalog.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<section class="catalog-head catalog-head--surplus">
  <div class="container">
    <nav aria-label="Đường dẫn"><ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= e(url('index.php')) ?>">Trang chủ</a></li>
      <li class="breadcrumb-item active" aria-current="page">Chợ dư thừa</li>
    </ol></nav>
    <h1 class="catalog-head__title">Chợ nông sản dư thừa</h1>
    <p class="catalog-head__lead"><?= e($intro['content'] ?? 'Hàng được mùa, đối tác hủy đơn hoặc thu hoạch vượt kế hoạch, chất lượng vẫn đạt chuẩn bán, giá thấp hơn niêm yết trong thời gian có hạn.') ?></p>
  </div>
</section>

<div class="container pb-5">
  <form class="toolbar" action="<?= e(url('surplus/')) ?>" method="get" data-autosubmit>
    <div><label class="form-label" for="f-cat">Danh mục</label><?= render_category_select($tree, $f['cat'], 'f-cat', false) ?></div>
    <div><label class="form-label" for="f-area">Khu vực</label><?= render_area_select($provinces, $f['area']) ?></div>
    <div><label class="form-label" for="f-sort">Sắp xếp</label>
      <select class="form-select" id="f-sort" name="sort">
        <?php foreach (SURPLUS_SORTS as $k => [$label]): ?><option value="<?= e($k) ?>"<?= selected($f['sort'], $k) ?>><?= e($label) ?></option><?php endforeach; ?>
      </select></div>
    <div class="toolbar__actions"><button class="btn btn-primary" type="submit">Lọc</button>
      <?php if ($f['cat'] !== '' || $f['area'] !== ''): ?><a class="btn btn-link" href="<?= e(url('surplus/')) ?>">Xóa bộ lọc</a><?php endif; ?></div>
  </form>

  <p class="results-bar__summary" role="status"><?= $result['total'] > 0 ? e(number_vn($result['total']) . ' đợt đang mở bán') : 'Không có đợt dư thừa nào đang mở bán' ?><?= $f['category'] ? ' trong ' . e($f['category']['name']) : '' ?><?= $f['area_label'] ? ' ở ' . e($f['area_label']) : '' ?></p>

  <?php if ($result['items'] === []): ?>
    <?= render_empty('Chưa có đợt dư thừa phù hợp', 'Đợt dư thừa thường mở khi được mùa. Xem Marketplace hoặc quay lại sau.', ['Xem Marketplace' => url('marketplace/')]) ?>
  <?php else: ?>
    <div class="product-grid product-grid--wide">
      <?php foreach ($result['items'] as $row): ?><?= render_surplus_card(surplus_card($row)) ?><?php endforeach; ?>
    </div>
    <?= render_pager($pager) ?>
  <?php endif; ?>

  <?php if ($upcoming !== []): ?>
    <section class="section-block" aria-labelledby="sap-mo">
      <div class="section-head"><h2 id="sap-mo">Sắp mở bán</h2></div>
      <div class="product-grid product-grid--wide">
        <?php foreach ($upcoming as $row): ?><?= render_surplus_card(surplus_card($row)) ?><?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
