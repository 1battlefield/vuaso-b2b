<?php
/**
 * File: index.php
 * Trang chủ. Giai đoạn 3 dựng phần nền đọc từ database: khối giới thiệu và lợi ích, quy trình,
 * liên hệ (bảng site_contents do Admin quản lý) và bảng giá sỉ lấy giá niêm yết thật của các
 * nông sản đang bán. Giai đoạn 4 bổ sung danh mục, nông sản nổi bật, đợt dư thừa, nguồn cung mùa vụ,
 * nhà cung cấp nổi bật (UC-C04); mọi khối đọc dữ liệu thật qua includes/catalog.php, supply.php, directory.php.
 */
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

$pdo = db();
$me  = auth_user();

$banners  = site_contents('banner');
$hero     = $banners[0] ?? null;
$surplus  = $banners[1] ?? null;
$benefits = site_contents('benefit');
$steps    = site_contents('process_step');

// Nông sản hiển thị công khai: dùng chung quy tắc của Marketplace (includes/catalog.php), còn hàng
$visible = catalog_visible_sql() . ' AND ' . catalog_available_sql() . ' > 0';
$board = db_all(
    $pdo,
    'SELECT p.name, p.unit, p.base_price, p.min_order_qty, pr.name AS province' . catalog_from_sql()
    . " WHERE $visible ORDER BY p.updated_at DESC, p.id DESC LIMIT 6"
);
$facts = db_row(
    $pdo,
    'SELECT COUNT(*) AS products, COUNT(DISTINCT p.supplier_id) AS suppliers, COUNT(DISTINCT p.province_id) AS provinces'
    . catalog_from_sql() . " WHERE $visible"
);

// UC-C04: danh mục, nông sản nổi bật, đợt dư thừa, nguồn cung mùa vụ, nhà cung cấp nổi bật
$categories = catalog_categories($pdo);
$featured   = catalog_featured($pdo, 8);
$lots       = surplus_search($pdo, supply_filters([], SURPLUS_SORTS, 'ending'), 3)['items'];
$lots       = array_values(array_filter($lots, static function (array $r): bool { return (float)$r['available'] > 0; }));
$upcomingSeason = seasonal_search($pdo, supply_filters([], [], ''), 4)['items'];
$topSuppliers   = suppliers_featured($pdo, 4);

$heroLink = ($hero !== null && app_page_exists($hero['link_url'])) ? $hero : null;
$surplusLink = ($surplus !== null && app_page_exists($surplus['link_url'])) ? $surplus : null;

$page_title  = null;
$page_layout = 'site';
require APP_ROOT . '/includes/layout/header.php';
?>
<section class="hero">
  <div class="container">
    <div class="row align-items-center g-4 g-lg-5">
      <div class="col-lg-7">
        <h1><?= e($hero['title'] ?? 'Kết nối nông sản tận gốc cho doanh nghiệp') ?></h1>
        <?php if (!empty($hero['content'])): ?>
          <p class="hero-lead"><?= e($hero['content']) ?></p>
        <?php endif; ?>
        <div class="d-flex flex-wrap gap-2">
          <?php if ($me === null): ?>
            <a class="btn btn-primary btn-lg" href="<?= e(url('auth/register.php', ['role' => ROLE_BUYER])) ?>">Đăng ký mua hàng</a>
            <a class="btn btn-outline-primary btn-lg" href="<?= e(url('auth/register.php', ['role' => ROLE_SUPPLIER])) ?>">Đăng ký bán hàng</a>
          <?php else: ?>
            <a class="btn btn-primary btn-lg" href="<?= e(url(dashboard_path($me))) ?>">Vào bảng điều khiển</a>
          <?php endif; ?>
          <?php if ($heroLink !== null): ?>
            <a class="btn btn-outline-primary btn-lg" href="<?= e(url($heroLink['link_url'])) ?>"><?= e($heroLink['link_text'] ?? 'Xem thêm') ?></a>
          <?php endif; ?>
        </div>
        <p class="hero-facts">
          <?php if ((int)$facts['products'] > 0): ?>
            Đang có <strong><?= e(number_vn((float)$facts['products'])) ?></strong> nông sản từ
            <strong><?= e(number_vn((float)$facts['suppliers'])) ?></strong> nhà cung cấp đã được duyệt,
            ở <strong><?= e(number_vn((float)$facts['provinces'])) ?></strong> tỉnh, thành.
          <?php else: ?>
            Nông sản sẽ xuất hiện ở đây ngay khi nhà cung cấp đầu tiên được duyệt và đăng bán.
          <?php endif; ?>
        </p>
      </div>

      <div class="col-lg-5">
        <?php // Ảnh banner do Admin tải lên (UC-A13); ảnh minh họa mẫu trong assets/ không hiện để giữ bố cục Giai đoạn 4 ?>
        <?php if ($hero !== null && str_starts_with((string)$hero['image'], 'uploads/') && ($heroImg = file_url($hero['image'])) !== null): ?>
          <img class="hero-photo" src="<?= e($heroImg) ?>" alt="" width="800" height="420">
        <?php endif; ?>
        <section class="price-board" aria-labelledby="boardTitle">
          <div class="price-board__head">
            <h2 class="price-board__title" id="boardTitle">Bảng giá sỉ</h2>
            <span class="price-board__date">Đọc lúc <?= e(date('H:i')) ?> ngày <?= e(date('d/m/Y')) ?></span>
          </div>
          <?php if (!$board): ?>
            <p class="price-board__empty">Chưa có nông sản đang bán. Bảng giá cập nhật ngay khi nhà cung cấp đăng hàng.</p>
          <?php else: ?>
            <ul class="price-board__list">
              <?php foreach ($board as $item): ?>
                <?php $unit = UNIT_LABELS[$item['unit']] ?? $item['unit']; ?>
                <li class="price-board__row">
                  <span class="price-board__name"><?= e($item['name']) ?></span>
                  <span class="price-board__price"><?= e(money((float)$item['base_price'])) ?>/<?= e($unit) ?></span>
                  <span class="price-board__origin"><?= e($item['province']) ?></span>
                  <span class="price-board__moq">Đặt từ <?= e(rtrim(rtrim(number_vn((float)$item['min_order_qty'], 2), '0'), ',')) ?> <?= e($unit) ?></span>
                </li>
              <?php endforeach; ?>
            </ul>
            <p class="price-board__note">Giá niêm yết của nhà cung cấp; mua số lượng lớn được tính theo bậc giá.</p>
          <?php endif; ?>
        </section>
      </div>
    </div>
  </div>
</section>

<?php if ($categories): ?>
<section class="section section-white" aria-labelledby="catTitle">
  <div class="container">
    <div class="section-head">
      <h2 class="section-title mb-0" id="catTitle">Danh mục nông sản</h2>
      <a href="<?= e(url('marketplace/')) ?>">Xem tất cả nông sản</a>
    </div>
    <ul class="cat-strip">
      <?php foreach ($categories as $c): ?>
        <li><a class="cat-tile" href="<?= e(url('marketplace/', ['cat' => $c['slug']])) ?>">
          <i class="bi <?= e(icon_class($c['icon'], 'bi-basket')) ?>" aria-hidden="true"></i>
          <span class="cat-tile__name"><?= e($c['name']) ?></span>
          <span class="cat-tile__count"><?= (int)$c['count'] ?> nông sản</span>
        </a></li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>
<?php endif; ?>

<?php if ($featured): ?>
<section class="section" aria-labelledby="featTitle">
  <div class="container">
    <div class="section-head">
      <div>
        <h2 class="section-title" id="featTitle">Nông sản được quan tâm</h2>
        <p class="section-lead">Xếp theo lượt xem của doanh nghiệp trong thời gian gần đây.</p>
      </div>
      <a href="<?= e(url('marketplace/', ['sort' => 'popular'])) ?>">Xem thêm</a>
    </div>
    <div class="product-grid product-grid--home">
      <?php foreach ($featured as $row): ?><?= render_product_card(catalog_card($row)) ?><?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($surplus !== null): ?>
<section class="section surplus-band" aria-labelledby="surplusTitle">
  <div class="container">
    <div class="section-head">
      <div>
        <h2 class="section-title" id="surplusTitle"><?= e($surplus['title']) ?></h2>
        <p class="section-lead"><?= e($surplus['content']) ?></p>
      </div>
      <?php if ($surplusLink !== null): ?>
        <a class="btn btn-accent" href="<?= e(url($surplusLink['link_url'])) ?>"><?= e($surplusLink['link_text'] ?? 'Xem thêm') ?></a>
      <?php endif; ?>
    </div>
    <?php if ($lots): ?>
      <div class="product-grid product-grid--wide">
        <?php foreach ($lots as $row): ?><?= render_surplus_card(surplus_card($row)) ?><?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="mb-0">Hiện chưa có đợt dư thừa đang mở bán. Đợt mới sẽ hiện ở đây ngay khi nhà cung cấp đăng.</p>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($upcomingSeason): ?>
<section class="section section-white" aria-labelledby="seasonTitle">
  <div class="container">
    <div class="section-head">
      <div>
        <h2 class="section-title" id="seasonTitle">Sắp thu hoạch</h2>
        <p class="section-lead">Sản lượng dự kiến của các vụ tới, để doanh nghiệp lên kế hoạch mua trước.</p>
      </div>
      <a href="<?= e(url('seasonal/')) ?>">Xem lịch mùa vụ</a>
    </div>
    <div class="product-grid product-grid--home">
      <?php foreach ($upcomingSeason as $row): ?><?= render_seasonal_card(seasonal_card($row), $me) ?><?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($topSuppliers): ?>
<section class="section" aria-labelledby="supTitle">
  <div class="container">
    <div class="section-head">
      <div>
        <h2 class="section-title" id="supTitle">Nhà cung cấp được đánh giá cao</h2>
        <p class="section-lead">Điểm trung bình từ các doanh nghiệp đã nhận hàng.</p>
      </div>
      <a href="<?= e(url('suppliers/')) ?>">Tất cả nhà cung cấp</a>
    </div>
    <div class="supplier-grid">
      <?php foreach ($topSuppliers as $sup): ?><?= render_supplier_card($sup) ?><?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($benefits): ?>
<section class="section section-white" aria-labelledby="benefitTitle">
  <div class="container">
    <h2 class="section-title" id="benefitTitle">Vì sao doanh nghiệp mua qua VựaSố</h2>
    <p class="section-lead">Mua trực tiếp từ nơi trồng, giá rõ ràng theo số lượng, chứng từ đầy đủ cho từng đơn.</p>
    <div class="benefits">
      <?php foreach ($benefits as $b): ?>
        <div class="benefit">
          <span class="benefit__icon"><i class="bi <?= e(icon_class($b['icon'])) ?>" aria-hidden="true"></i></span>
          <div>
            <h3><?= e($b['title']) ?></h3>
            <p><?= e($b['content']) ?></p>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($steps): ?>
<section class="section" id="quy-trinh" aria-labelledby="stepTitle">
  <div class="container">
    <h2 class="section-title" id="stepTitle">Quy trình mua hàng</h2>
    <p class="section-lead">Từ lúc tìm nguồn hàng đến khi nhận hóa đơn đều diễn ra trên sàn.</p>
    <ol class="steps">
      <?php foreach ($steps as $st): ?>
        <li class="step">
          <h3><i class="bi <?= e(icon_class($st['icon'])) ?>" aria-hidden="true"></i><?= e($st['title']) ?></h3>
          <p><?= e($st['content']) ?></p>
        </li>
      <?php endforeach; ?>
    </ol>
  </div>
</section>
<?php endif; ?>

<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
