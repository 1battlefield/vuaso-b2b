<?php
/**
 * File: suppliers/index.php
 * Danh bạ nhà cung cấp đã duyệt (lối vào UC-C09): tìm theo tên, lọc khu vực và loại hình, sắp xếp.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$pdo = db();
$result = supplier_search($pdo, supplier_filters($_GET));
$f = $result['filters'];
$query = static function (array $override = []) use ($f): array {
    return array_filter(array_merge(['q' => $f['q'], 'area' => $f['area'], 'type' => $f['type'],
        'sort' => $f['sort'] === 'rating' ? '' : $f['sort'], 'page' => ''], $override),
        static function ($v): bool { return $v !== '' && $v !== null; });
};
$pager = pager_links($result['page'], $result['pages'], static function (int $n) use ($query): string {
    return url('suppliers/', $query(['page' => $n > 1 ? (string)$n : '']));
});
$provinces = provinces_by_region($pdo);

$page_title = 'Nhà cung cấp';
$page_layout = 'site';
$page_scripts = ['js/catalog.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<section class="catalog-head">
  <div class="container">
    <nav aria-label="Đường dẫn"><ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= e(url('index.php')) ?>">Trang chủ</a></li>
      <li class="breadcrumb-item active" aria-current="page">Nhà cung cấp</li>
    </ol></nav>
    <h1 class="catalog-head__title">Nhà cung cấp</h1>
    <p class="catalog-head__lead">Hợp tác xã, trang trại và nhà phân phối đã được VựaSố duyệt hồ sơ. Điểm đánh giá lấy từ các đơn hàng đã hoàn thành.</p>
  </div>
</section>

<div class="container pb-5">
  <form class="toolbar" action="<?= e(url('suppliers/')) ?>" method="get" data-autosubmit>
    <div><label class="form-label" for="f-q">Tên nhà cung cấp</label>
      <input class="form-control" type="search" id="f-q" name="q" value="<?= e($f['q']) ?>" maxlength="80" placeholder="Ví dụ: Đơn Dương"></div>
    <div><label class="form-label" for="f-area">Khu vực</label><?= render_area_select($provinces, $f['area']) ?></div>
    <div><label class="form-label" for="f-type">Loại hình</label>
      <select class="form-select" id="f-type" name="type"><option value="">Mọi loại hình</option>
        <?php foreach (SUPPLIER_TYPES as $k => $label): ?><option value="<?= e($k) ?>"<?= selected($f['type'], $k) ?>><?= e($label) ?></option><?php endforeach; ?>
      </select></div>
    <div><label class="form-label" for="f-sort">Sắp xếp</label>
      <select class="form-select" id="f-sort" name="sort">
        <?php foreach (SUPPLIER_SORTS as $k => [$label]): ?><option value="<?= e($k) ?>"<?= selected($f['sort'], $k) ?>><?= e($label) ?></option><?php endforeach; ?>
      </select></div>
    <div class="toolbar__actions"><button class="btn btn-primary" type="submit">Lọc</button>
      <?php if ($f['q'] !== '' || $f['area'] !== '' || $f['type'] !== ''): ?><a class="btn btn-link" href="<?= e(url('suppliers/')) ?>">Xóa bộ lọc</a><?php endif; ?></div>
  </form>

  <p class="results-bar__summary" role="status"><?= $result['total'] > 0 ? e(number_vn($result['total']) . ' nhà cung cấp') : 'Không có nhà cung cấp phù hợp' ?></p>
  <?php if ($result['items'] === []): ?>
    <?= render_empty('Không tìm thấy nhà cung cấp', 'Thử tên ngắn hơn hoặc bỏ bớt điều kiện lọc.', ['Xóa bộ lọc' => url('suppliers/')]) ?>
  <?php else: ?>
    <div class="supplier-grid">
      <?php foreach ($result['items'] as $s): ?><?= render_supplier_card($s) ?><?php endforeach; ?>
    </div>
    <?= render_pager($pager) ?>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
