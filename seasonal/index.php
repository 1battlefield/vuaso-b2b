<?php
/**
 * File: seasonal/index.php
 * UC-C08 Xem nguồn cung mùa vụ: lịch thu hoạch 6 tháng tới và danh sách nguồn cung,
 * lọc theo tháng thu hoạch, danh mục, khu vực. Ai cũng xem được.
 * Nút "Tạo yêu cầu báo giá" (UC-B08) tự hiện cho Buyer khi Giai đoạn 7 có trang buyer/rfq-create.php.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$pdo = db();
$viewer = auth_user();
$filters = supply_filters($_GET, [], '');
$result = seasonal_search($pdo, $filters);
$f = $result['filters'];
$months = season_months();
$query = static function (array $override = []) use ($f): array {
    return array_filter(array_merge(['month' => $f['month'], 'cat' => $f['cat'], 'area' => $f['area'], 'page' => ''], $override),
        static function ($v): bool { return $v !== '' && $v !== null; });
};
$pager = pager_links($result['page'], $result['pages'], static function (int $n) use ($query): string {
    return url('seasonal/', $query(['page' => $n > 1 ? (string)$n : '']));
});

// Khung lịch: 6 tháng tính từ tháng đang lọc (hoặc tháng này)
$calStart = new DateTimeImmutable(($f['month'] !== '' ? $f['month'] : date('Y-m')) . '-01');
$calEnd = $calStart->modify('+6 month');
$calMonths = [];
for ($i = 0; $i < 6; $i++) {
    $calMonths[] = $calStart->modify("+$i month");
}
$todayPos = null;
$now = time();
if ($now >= $calStart->getTimestamp() && $now < $calEnd->getTimestamp()) {
    $todayPos = round(($now - $calStart->getTimestamp()) / ($calEnd->getTimestamp() - $calStart->getTimestamp()) * 100, 2);
}
$tree = catalog_categories($pdo);
$provinces = provinces_by_region($pdo);

$page_title = 'Nguồn cung mùa vụ';
$page_layout = 'site';
$page_scripts = ['js/catalog.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<section class="catalog-head">
  <div class="container">
    <nav aria-label="Đường dẫn"><ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= e(url('index.php')) ?>">Trang chủ</a></li>
      <li class="breadcrumb-item active" aria-current="page">Nguồn cung mùa vụ</li>
    </ol></nav>
    <h1 class="catalog-head__title">Nguồn cung mùa vụ</h1>
    <p class="catalog-head__lead">Sản lượng nhà cung cấp dự kiến thu hoạch trong những tháng tới. Doanh nghiệp xem trước để lên kế hoạch mua và đặt trước bằng yêu cầu báo giá.</p>
  </div>
</section>

<div class="container pb-5">
  <form class="toolbar" action="<?= e(url('seasonal/')) ?>" method="get" data-autosubmit>
    <div><label class="form-label" for="f-month">Tháng thu hoạch</label>
      <select class="form-select" id="f-month" name="month">
        <option value="">Mọi tháng</option>
        <?php foreach ($months as $k => $label): ?><option value="<?= e($k) ?>"<?= selected($f['month'], $k) ?>><?= e($label) ?></option><?php endforeach; ?>
      </select></div>
    <div><label class="form-label" for="f-cat">Danh mục</label><?= render_category_select($tree, $f['cat'], 'f-cat', false) ?></div>
    <div><label class="form-label" for="f-area">Khu vực</label><?= render_area_select($provinces, $f['area']) ?></div>
    <div class="toolbar__actions"><button class="btn btn-primary" type="submit">Lọc</button>
      <?php if ($f['month'] !== '' || $f['cat'] !== '' || $f['area'] !== ''): ?><a class="btn btn-link" href="<?= e(url('seasonal/')) ?>">Xóa bộ lọc</a><?php endif; ?></div>
  </form>

  <p class="results-bar__summary" role="status"><?= $result['total'] > 0 ? e(number_vn($result['total']) . ' nguồn cung sắp và đang thu hoạch') : 'Không có nguồn cung phù hợp' ?><?= $f['month'] !== '' ? ' trong ' . e(mb_strtolower($months[$f['month']], 'UTF-8')) : '' ?></p>

  <?php if ($result['items'] === []): ?>
    <?= render_empty('Chưa có nguồn cung mùa vụ phù hợp', 'Thử chọn tháng khác hoặc bỏ bớt điều kiện lọc.', ['Xóa bộ lọc' => url('seasonal/'), 'Xem Marketplace' => url('marketplace/')]) ?>
  <?php else: ?>
    <section class="season-cal" aria-labelledby="lich">
      <h2 class="h5" id="lich">Lịch thu hoạch</h2>
      <div class="season-cal__grid" role="table" aria-label="Lịch thu hoạch 6 tháng từ <?= e($calStart->format('m/Y')) ?>">
        <div class="season-cal__row season-cal__row--head" role="row">
          <span class="season-cal__label" role="columnheader">Nguồn cung</span>
          <span class="season-cal__track" role="columnheader">
            <?php foreach ($calMonths as $m): ?><span class="season-cal__month">Th<?= e($m->format('n')) ?><small>/<?= e($m->format('y')) ?></small></span><?php endforeach; ?>
          </span>
        </div>
        <?php foreach ($result['items'] as $row): $bar = season_bar($row['harvest_start'], $row['harvest_end'], $calStart, $calEnd); ?>
          <div class="season-cal__row" role="row">
            <span class="season-cal__label" role="rowheader"><strong><?= e($row['product_name']) ?></strong><small><?= e($row['supplier_name']) ?></small></span>
            <span class="season-cal__track" role="cell">
              <?php if ($todayPos !== null): ?><span class="season-cal__today" style="left: <?= e((string)$todayPos) ?>%" aria-hidden="true"></span><?php endif; ?>
              <?php if ($bar !== null): ?>
                <span class="season-cal__bar" style="left: <?= e((string)$bar['left']) ?>%; width: <?= e((string)$bar['width']) ?>%">
                  <span class="visually-hidden">Thu hoạch </span><?= e(date('d/m', strtotime($row['harvest_start']))) ?>–<?= e(date('d/m', strtotime($row['harvest_end']))) ?>
                </span>
              <?php else: ?>
                <span class="season-cal__out">Ngoài khung 6 tháng</span>
              <?php endif; ?>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if ($todayPos !== null): ?><p class="season-cal__legend"><span class="season-cal__legend-today" aria-hidden="true"></span> Hôm nay, <?= e(date('d/m/Y')) ?></p><?php endif; ?>
    </section>

    <div class="product-grid product-grid--wide">
      <?php foreach ($result['items'] as $row): ?><?= render_seasonal_card(seasonal_card($row), $viewer) ?><?php endforeach; ?>
    </div>
    <?= render_pager($pager) ?>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
