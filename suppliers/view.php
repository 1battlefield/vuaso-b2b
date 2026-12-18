<?php
/**
 * File: suppliers/view.php
 * UC-C09 Xem hồ sơ nhà cung cấp: thông tin trang trại, nông sản đang bán, nguồn cung mùa vụ,
 * điểm trung bình và nhận xét. ?slug=<slug nhà cung cấp>[&rpage=<trang nhận xét>].
 * Hồ sơ chưa duyệt, bị từ chối hoặc bị khóa trả 404; chính nhà cung cấp và Admin xem trước được.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$pdo = db();
$viewer = auth_user();
$slug = is_string($_GET['slug'] ?? null) ? $_GET['slug'] : '';
$s = supplier_profile_for_viewer($pdo, $slug, $viewer);
if ($s === null) {
    abort(404, 'Nhà cung cấp không tồn tại hoặc chưa hiển thị công khai.');
}
$sid = (int)$s['id'];
$products = supplier_products($pdo, $sid);
$seasonal = seasonal_search($pdo, supply_filters([], [], ''), 6, $sid)['items'];
$breakdown = supplier_rating_breakdown($pdo, $sid);
$shown = array_sum($breakdown);
$reviews = supplier_reviews($pdo, $sid, (int)(get_int($_GET['rpage'] ?? null, 10000) ?? 1));
$reviewPager = pager_links($reviews['page'], $reviews['pages'], static function (int $n) use ($slug): string {
    return url('suppliers/view.php', ['slug' => $slug, 'rpage' => $n]) . '#danh-gia';
});
$cover = $s['cover_image'] && is_file(APP_ROOT . '/' . $s['cover_image']) ? file_url((string)$s['cover_image']) : null;

$page_title = (string)$s['business_name'];
$page_layout = 'site';
$page_scripts = ['js/catalog.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<section class="supplier-hero"<?= $cover ? ' style="--cover: url(\'' . e($cover) . '\')"' : '' ?>>
  <div class="container">
    <nav aria-label="Đường dẫn"><ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= e(url('index.php')) ?>">Trang chủ</a></li>
      <li class="breadcrumb-item"><a href="<?= e(url('suppliers/')) ?>">Nhà cung cấp</a></li>
    </ol></nav>
    <?php if (!$s['public']): ?>
      <div class="status-callout d-flex gap-3 mb-3" role="status"><i class="bi bi-eye-slash" aria-hidden="true"></i>
        <div><p class="fw-semibold mb-1">Bạn đang xem trước hồ sơ.</p><ul class="mb-0"><?php foreach ($s['reasons'] as $r): ?><li><?= e($r) ?></li><?php endforeach; ?></ul></div></div>
    <?php endif; ?>
    <div class="supplier-hero__head">
      <?= supplier_logo_html($s, 'supplier-logo supplier-logo--lg') ?>
      <div>
        <h1 class="supplier-hero__name"><?= e($s['business_name']) ?></h1>
        <p class="supplier-hero__meta"><?= e(label_text(SUPPLIER_TYPES, $s['supplier_type'])) ?></p>
      </div>
      <?php if ($s['public']): ?><div class="supplier-hero__fav"><?= favorite_button($pdo, $viewer, 'supplier', (int)$s['id']) ?>
        <?php if ($viewer !== null && $viewer['role'] === ROLE_BUYER): ?><a class="btn btn-outline-primary btn-sm" href="<?= e(url('account/messages.php', ['with' => (int)$s['user_id']])) ?>"><i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Nhắn tin</a><?php endif; ?></div><?php endif; ?>
    </div>
    <dl class="supplier-stats">
      <div><dt>Khu vực</dt><dd><?= e($s['province_name']) ?>, <?= e(REGION_LABELS[$s['region']] ?? '') ?></dd></div>
      <div><dt>Đánh giá</dt><dd><?= (int)$s['rating_count'] > 0 ? e(number_vn((float)$s['rating_avg'], 1)) . ' ★ <small>(' . (int)$s['rating_count'] . ')</small>' : 'Chưa có' ?></dd></div>
      <div><dt>Đơn đã hoàn thành</dt><dd><?= e(number_vn((float)$s['completed_orders'])) ?></dd></div>
      <div><dt>Đang bán</dt><dd><?= (int)$s['product_count'] ?> nông sản</dd></div>
      <?php if ($s['farm_area'] !== null): ?><div><dt>Diện tích canh tác</dt><dd><?= e(qty_vn((float)$s['farm_area'])) ?> ha</dd></div><?php endif; ?>
      <div><dt>Thành viên</dt><dd><?= e(member_since((string)$s['created_at'])) ?></dd></div>
    </dl>
  </div>
</section>

<div class="container pb-5">
  <?php if (trim((string)$s['description']) !== ''): ?>
    <section class="section-block" aria-labelledby="gioi-thieu">
      <h2 id="gioi-thieu">Giới thiệu</h2>
      <div class="prose"><?= nl2br(e((string)$s['description'])) ?></div>
    </section>
  <?php endif; ?>

  <section class="section-block" aria-labelledby="dang-ban">
    <div class="section-head">
      <h2 id="dang-ban">Nông sản đang bán <span class="count"><?= (int)$products['total'] ?></span></h2>
      <?php if ($products['total'] > count($products['items'])): ?><a href="<?= e(url('marketplace/', ['supplier' => $s['slug'], 'stock' => 'all'])) ?>">Xem tất cả</a><?php endif; ?>
    </div>
    <?php if ($products['items'] === []): ?>
      <p class="text-muted">Nhà cung cấp chưa có nông sản đang bán.</p>
    <?php else: ?>
      <div class="product-grid"><?php foreach ($products['items'] as $p): ?><?= render_product_card(catalog_card($p)) ?><?php endforeach; ?></div>
    <?php endif; ?>
  </section>

  <?php if ($seasonal !== []): ?>
    <section class="section-block" aria-labelledby="mua-vu">
      <div class="section-head"><h2 id="mua-vu">Nguồn cung mùa vụ</h2>
        <?php if (app_page_exists('seasonal/')): ?><a href="<?= e(url('seasonal/')) ?>">Lịch mùa vụ của sàn</a><?php endif; ?></div>
      <div class="product-grid product-grid--wide"><?php foreach ($seasonal as $row): ?><?= render_seasonal_card(seasonal_card($row), $viewer) ?><?php endforeach; ?></div>
    </section>
  <?php endif; ?>

  <section class="section-block" id="danh-gia" aria-labelledby="danh-gia-title">
    <h2 id="danh-gia-title">Đánh giá từ doanh nghiệp đã mua</h2>
    <?php if ($shown === 0): ?>
      <p class="text-muted">Chưa có đánh giá. Doanh nghiệp đánh giá được sau khi đơn hàng hoàn thành.</p>
    <?php else: ?>
      <div class="reviews">
        <div class="rating-summary">
          <p class="rating-summary__avg"><strong><?= e(number_vn((float)$s['rating_avg'], 1)) ?></strong><span>/5</span></p>
          <p class="text-muted"><?= (int)$shown ?> đánh giá</p>
          <ul class="rating-bars">
            <?php foreach ($breakdown as $star => $n): ?>
              <li><span><?= (int)$star ?> ★</span><span class="rating-bars__track"><span style="--w: <?= $shown > 0 ? (int)round($n / $shown * 100) : 0 ?>%"></span></span><span class="num"><?= (int)$n ?></span></li>
            <?php endforeach; ?>
          </ul>
        </div>
        <ol class="review-list">
          <?php foreach ($reviews['items'] as $r): ?>
            <li class="review">
              <p class="review__stars" aria-label="<?= (int)$r['rating'] ?> trên 5 sao"><?= str_repeat('★', (int)$r['rating']) ?><span class="review__stars-off"><?= str_repeat('★', 5 - (int)$r['rating']) ?></span></p>
              <?php if ($r['comment'] !== null && $r['comment'] !== ''): ?><p class="review__text"><?= nl2br(e($r['comment'])) ?></p><?php endif; ?>
              <p class="review__meta"><strong><?= e($r['buyer_name']) ?></strong> <span><?= e(label_text(BUYER_TYPES, $r['business_type'])) ?></span>
                <time datetime="<?= e(date('Y-m-d', strtotime($r['created_at']))) ?>"><?= e(date_vn($r['created_at'])) ?></time></p>
              <?php if ($r['products']): ?><p class="review__products">Đã mua: <?= e(implode(', ', array_slice($r['products'], 0, 3))) ?></p><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
      </div>
      <?= render_pager($reviewPager, 'Trang đánh giá') ?>
    <?php endif; ?>
  </section>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
