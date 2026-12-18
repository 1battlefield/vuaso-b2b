<?php
/**
 * File: marketplace/index.php
 * UC-C05 Tìm kiếm, lọc, sắp xếp nông sản. Ai cũng xem được.
 *
 * Một file trả hai dạng:
 *  - HTML: trang đầy đủ, bộ lọc là form GET bình thường (chạy cả khi tắt JavaScript).
 *  - JSON (?format=json): assets/js/catalog.js gọi bằng fetch khi đổi bộ lọc, nhận dữ liệu thẻ đã định dạng
 *    rồi gán bằng textContent; URL trên thanh địa chỉ đổi theo nên chia sẻ link hay bấm Back vẫn đúng.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$pdo = db();
$filters = catalog_filters($_GET);
$result = catalog_search($pdo, $filters);
$f = $result['filters'];
$cards = array_map('catalog_card', $result['items']);
$pager = pager_links($result['page'], $result['pages'], static function (int $n) use ($f): string {
    return catalog_url($f, ['page' => $n]);
});
$from = $result['total'] === 0 ? 0 : ($result['page'] - 1) * CATALOG_PER_PAGE + 1;
$to = ($result['page'] - 1) * CATALOG_PER_PAGE + count($cards);
$summary = $result['total'] === 0
    ? 'Không có nông sản nào khớp bộ lọc'
    : 'Hiện ' . $from . '–' . $to . ' trong ' . number_vn($result['total']) . ' nông sản';
if ($f['need_error'] !== null) {
    $summary .= '. Ô số lượng cần mua chưa đúng (' . rtrim($f['need_error'], '.') . '), điều kiện này chưa được áp dụng';
}
$heading = $result['category'] !== null ? (string)$result['category']['name']
    : ($result['supplier'] !== null ? 'Nông sản của ' . $result['supplier']['business_name'] : 'Tất cả nông sản');

if (($_GET['format'] ?? '') === 'json') {
    header('Cache-Control: no-store');
    json_response([
        'heading' => $heading,
        'summary' => $summary,
        'total'   => $result['total'],
        'page'    => $result['page'],
        'pages'   => $result['pages'],
        'items'   => $cards,
        'pager'   => $pager,
        'chips'   => $result['chips'],
        'clear'   => url('marketplace/'),
        'url'     => catalog_url($f),
    ]);
}

$tree = catalog_categories($pdo);
$provinces = provinces_by_region($pdo);
$activeCount = count($result['chips']);

$page_title = $heading === 'Tất cả nông sản' ? 'Marketplace' : $heading;
$page_layout = 'site';
$page_scripts = ['js/catalog.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<section class="catalog-head">
  <div class="container">
    <nav aria-label="Đường dẫn"><ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= e(url('index.php')) ?>">Trang chủ</a></li>
      <li class="breadcrumb-item"><a href="<?= e(url('marketplace/')) ?>">Marketplace</a></li>
      <?php if ($result['category'] !== null && $result['category']['parent_name']): ?>
        <li class="breadcrumb-item"><a href="<?= e(url('marketplace/', ['cat' => $result['category']['parent_slug']])) ?>"><?= e($result['category']['parent_name']) ?></a></li>
      <?php endif; ?>
    </ol></nav>
    <h1 class="catalog-head__title" id="catalogHeading"><?= e($heading) ?></h1>
    <div class="catalog-search" role="search">
      <label class="visually-hidden" for="f-q">Tìm nông sản theo tên</label>
      <i class="bi bi-search" aria-hidden="true"></i>
      <input class="form-control" type="search" id="f-q" name="q" value="<?= e($f['q']) ?>" maxlength="80"
             placeholder="Tìm theo tên, ví dụ: cà chua, xoài, gạo" form="catalogFilters" autocomplete="off">
      <button class="btn btn-primary" type="submit" form="catalogFilters">Tìm</button>
    </div>
  </div>
</section>

<div class="container catalog">
  <aside class="catalog__filters offcanvas-lg offcanvas-start" tabindex="-1" id="filterPanel" aria-labelledby="filterPanelLabel">
    <div class="offcanvas-header">
      <h2 class="offcanvas-title h5" id="filterPanelLabel">Bộ lọc</h2>
      <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#filterPanel" aria-label="Đóng"></button>
    </div>
    <div class="offcanvas-body">
      <form id="catalogFilters" class="filters" action="<?= e(url('marketplace/')) ?>" method="get"
            data-endpoint="<?= e(url('marketplace/')) ?>">
        <?php if ($f['supplier'] !== ''): ?><input type="hidden" name="supplier" value="<?= e($f['supplier']) ?>"><?php endif; ?>
        <div class="filters__group">
          <label class="form-label" for="f-cat">Danh mục</label>
          <?= render_category_select($tree, $f['cat']) ?>
        </div>
        <div class="filters__group">
          <label class="form-label" for="f-area">Tỉnh hoặc vùng</label>
          <?= render_area_select($provinces, $f['area']) ?>
        </div>
        <fieldset class="filters__group">
          <legend class="form-label">Giá (đ/đơn vị)</legend>
          <div class="filters__range">
            <label class="visually-hidden" for="f-pmin">Giá từ</label>
            <input class="form-control" type="number" id="f-pmin" name="price_min" min="0" step="1" inputmode="numeric"
                   placeholder="Từ" value="<?= e($f['price_min'] === null ? '' : (string)$f['price_min']) ?>">
            <span aria-hidden="true">–</span>
            <label class="visually-hidden" for="f-pmax">Giá đến</label>
            <input class="form-control" type="number" id="f-pmax" name="price_max" min="0" step="1" inputmode="numeric"
                   placeholder="Đến" value="<?= e($f['price_max'] === null ? '' : (string)$f['price_max']) ?>">
          </div>
          <p class="form-text">Giá đang áp dụng ở mức đặt tối thiểu, đã tính giá dư thừa.</p>
        </fieldset>
        <div class="filters__group">
          <label class="form-label" for="f-need">Số lượng cần mua</label>
          <input class="form-control" type="text" id="f-need" name="need" inputmode="decimal" maxlength="12" placeholder="Ví dụ: 300"
                 value="<?= e($f['need'] === null ? '' : qty_raw($f['need'])) ?>" aria-describedby="f-need-help">
          <p class="form-text" id="f-need-help">Chỉ hiện nông sản đặt được đủ số lượng này trong một đơn.</p>
        </div>
        <div class="filters__group">
          <label class="form-label" for="f-harvest">Thời gian thu hoạch</label>
          <select class="form-select" id="f-harvest" name="harvest">
            <option value="">Bất kỳ</option>
            <?php foreach (CATALOG_HARVEST as $k => $label): ?>
              <option value="<?= e($k) ?>"<?= selected($f['harvest'], $k) ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="filters__group">
          <label class="form-label" for="f-quality">Chất lượng</label>
          <select class="form-select" id="f-quality" name="quality">
            <option value="">Mọi phân loại</option>
            <?php foreach (QUALITY_LABELS as $k => $label): ?>
              <option value="<?= e($k) ?>"<?= selected($f['quality'], $k) ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <fieldset class="filters__group">
          <legend class="form-label">Tiêu chuẩn canh tác</legend>
          <?php foreach (FARMING_LABELS as $k => $label): ?>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="f-std-<?= e($k) ?>" name="std[]" value="<?= e($k) ?>"<?= checked(in_array($k, $f['std'], true)) ?>>
              <label class="form-check-label" for="f-std-<?= e($k) ?>"><?= e($label) ?></label>
            </div>
          <?php endforeach; ?>
        </fieldset>
        <fieldset class="filters__group">
          <legend class="form-label">Khác</legend>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="f-deal" name="deal" value="1"<?= checked($f['deal']) ?>>
            <label class="form-check-label" for="f-deal">Đang có giá dư thừa</label>
          </div>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="f-stock" name="stock" value="all"<?= checked($f['stock'] === 'all') ?>>
            <label class="form-check-label" for="f-stock">Hiện cả nông sản đã hết hàng</label>
          </div>
        </fieldset>
        <div class="filters__actions">
          <button class="btn btn-primary" type="submit">Áp dụng</button>
          <a class="btn btn-link" href="<?= e(url('marketplace/')) ?>">Xóa bộ lọc</a>
        </div>
      </form>
    </div>
  </aside>

  <section class="catalog__results" id="results" aria-labelledby="catalogHeading">
    <div class="results-bar">
      <p class="results-bar__summary" id="resultSummary" role="status" aria-live="polite"><?= e($summary) ?></p>
      <button class="btn btn-outline-primary btn-sm d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#filterPanel" aria-controls="filterPanel">
        <i class="bi bi-sliders" aria-hidden="true"></i> Bộ lọc<span data-filter-count><?= $activeCount > 0 ? ' (' . (int)$activeCount . ')' : '' ?></span>
      </button>
      <div class="results-bar__sort">
        <label class="form-label mb-0" for="f-sort">Sắp xếp</label>
        <select class="form-select form-select-sm" id="f-sort" name="sort" form="catalogFilters">
          <?php foreach (CATALOG_SORTS as $k => [$label]): ?>
            <option value="<?= e($k) ?>"<?= selected($f['sort'], $k) ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <ul class="chips" id="activeChips"<?= $result['chips'] === [] ? ' hidden' : '' ?>>
      <?php foreach ($result['chips'] as $chip): ?>
        <li><a class="chip" href="<?= e($chip['remove']) ?>" data-chip><span><?= e($chip['label']) ?></span><i class="bi bi-x" aria-hidden="true"></i><span class="visually-hidden">(bỏ điều kiện này)</span></a></li>
      <?php endforeach; ?>
      <li><a class="chip chip--clear" href="<?= e(url('marketplace/')) ?>" data-chip>Xóa tất cả</a></li>
    </ul>

    <div class="product-grid" id="productGrid">
      <?php foreach ($cards as $card): ?>
        <?= render_product_card($card) ?>
      <?php endforeach; ?>
    </div>
    <div id="emptyState"<?= $cards !== [] ? ' hidden' : '' ?>>
      <?= render_empty('Không có nông sản nào khớp bộ lọc', 'Thử bỏ bớt điều kiện, hoặc xem nguồn cung sắp thu hoạch để đặt trước.', array_filter([
          'Xóa bộ lọc' => url('marketplace/'),
          'Nguồn cung mùa vụ' => app_page_exists('seasonal/') ? url('seasonal/') : null,
      ])) ?>
    </div>
    <div id="pagerWrap"><?= render_pager($pager) ?></div>
    <p class="catalog__error alert alert-warning" id="catalogError" role="alert" hidden>Không tải được kết quả. Trang sẽ tải lại theo cách thường.</p>
  </section>
</div>

<template id="productCardTemplate"><?= render_product_card() ?></template>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
