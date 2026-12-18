<?php
/**
 * File: includes/views.php
 * Khối giao diện dùng lại ở trang chủ, Marketplace, chợ dư thừa, mùa vụ, hồ sơ nhà cung cấp.
 * Mọi chuỗi in ra đều qua e().
 *
 * Thẻ nông sản dùng cùng một hàm cho hai việc: PHP in thẻ của trang đầu, và in thẻ mẫu <template>
 * cho JavaScript. Mỗi ô dữ liệu có thuộc tính data-slot="tên"; JavaScript nhận JSON rồi gán bằng
 * textContent (không dùng innerHTML), ô nào null thì ẩn. Vì vậy thẻ do PHP và do AJAX vẽ giống hệt nhau.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

/** Thuộc tính của một ô: hidden khi không có giá trị */
function slot_attr(string $name, ?string $value): string
{
    return ' data-slot="' . e($name) . '"' . ($value === null || $value === '' ? ' hidden' : '');
}

/** Các khóa của thẻ nông sản (thẻ mẫu cho JavaScript dùng toàn giá trị rỗng) */
const PRODUCT_CARD_KEYS = ['id', 'url', 'image', 'name', 'category', 'price', 'unit', 'price_old', 'discount', 'surplus',
    'tier', 'moq', 'available', 'soldout', 'origin', 'supplier', 'supplier_url', 'rating', 'quality', 'standard', 'harvest'];

function render_product_card(?array $v = null): string
{
    $v = $v ?? array_fill_keys(PRODUCT_CARD_KEYS, null);
    $s = static function (string $k) use ($v): ?string {
        return isset($v[$k]) ? (string)$v[$k] : null;
    };
    $url = $s('url') ?? '#';
    ob_start(); ?>
<article class="pcard<?= $s('soldout') ? ' pcard--soldout' : '' ?>" data-card>
  <a class="pcard__media" href="<?= e($url) ?>" data-href="url" tabindex="-1" aria-hidden="true">
    <img src="<?= e($s('image') ?? asset('images/placeholder-product.svg')) ?>" data-src="image" alt="" width="400" height="300" loading="lazy">
    <span class="pcard__flag pcard__flag--surplus"<?= slot_attr('surplus', $s('surplus')) ?>><?= e($s('surplus') ?? '') ?></span>
    <span class="pcard__flag pcard__flag--soldout"<?= slot_attr('soldout', $s('soldout')) ?>><?= e($s('soldout') ?? '') ?></span>
  </a>
  <div class="pcard__body">
    <p class="pcard__cat"<?= slot_attr('category', $s('category')) ?>><?= e($s('category') ?? '') ?></p>
    <h3 class="pcard__name"><a href="<?= e($url) ?>" data-href="url"<?= slot_attr('name', $s('name') ?? '') ?>><?= e($s('name') ?? '') ?></a></h3>
    <p class="pcard__price">
      <strong<?= slot_attr('price', $s('price')) ?>><?= e($s('price') ?? '') ?></strong><span class="pcard__unit"<?= slot_attr('unit', $s('unit')) ?>><?= e($s('unit') ?? '') ?></span>
      <s class="pcard__old"<?= slot_attr('price_old', $s('price_old')) ?>><?= e($s('price_old') ?? '') ?></s>
      <span class="pcard__off"<?= slot_attr('discount', $s('discount')) ?>><?= e($s('discount') ?? '') ?></span>
    </p>
    <p class="pcard__tier"<?= slot_attr('tier', $s('tier')) ?>><?= e($s('tier') ?? '') ?></p>
    <p class="pcard__facts">
      <span<?= slot_attr('moq', $s('moq')) ?>><?= e($s('moq') ?? '') ?></span>
      <span<?= slot_attr('available', $s('available')) ?>><?= e($s('available') ?? '') ?></span>
    </p>
    <p class="pcard__tags">
      <span class="tag tag--std"<?= slot_attr('standard', $s('standard')) ?>><?= e($s('standard') ?? '') ?></span>
      <span class="tag tag--uneven"<?= slot_attr('quality', $s('quality')) ?>><?= e($s('quality') ?? '') ?></span>
      <span class="tag tag--plain"<?= slot_attr('harvest', $s('harvest')) ?>><?= e($s('harvest') ?? '') ?></span>
    </p>
    <p class="pcard__seller">
      <span class="pcard__origin"><i class="bi bi-geo-alt" aria-hidden="true"></i> <span<?= slot_attr('origin', $s('origin')) ?>><?= e($s('origin') ?? '') ?></span></span>
      <a href="<?= e($s('supplier_url') ?? '#') ?>" data-href="supplier_url"<?= slot_attr('supplier', $s('supplier')) ?>><?= e($s('supplier') ?? '') ?></a>
      <span class="pcard__rating"<?= slot_attr('rating', $s('rating')) ?>><span class="visually-hidden">Điểm đánh giá </span><?= e($s('rating') ?? '') ?></span>
    </p>
  </div>
</article>
<?php
    return (string)ob_get_clean();
}

function render_surplus_card(array $v): string
{
    ob_start(); ?>
<article class="scard<?= $v['reserved_all'] ? ' scard--held' : '' ?>">
  <a class="scard__media" href="<?= e($v['url']) ?>" tabindex="-1" aria-hidden="true">
    <img src="<?= e($v['image']) ?>" alt="" width="400" height="300" loading="lazy">
    <span class="scard__off"><?= e($v['discount']) ?></span>
  </a>
  <div class="scard__body">
    <p class="pcard__cat"><?= e($v['category']) ?><?php if ($v['reason'] !== ''): ?> <span class="scard__reason"><?= e($v['reason']) ?></span><?php endif; ?></p>
    <h3 class="pcard__name"><a href="<?= e($v['url']) ?>"><?= e($v['name']) ?></a></h3>
    <p class="pcard__price"><strong><?= e($v['price']) ?></strong><span class="pcard__unit"><?= e($v['unit']) ?></span> <s class="pcard__old"><?= e($v['price_old']) ?></s></p>
    <div class="scard__meter" role="img" aria-label="<?= e($v['progress_text']) ?>"><span style="--w: <?= (int)min(100, $v['progress']) ?>%"></span></div>
    <p class="scard__meter-text"><?= e($v['progress_text']) ?></p>
    <?php if ($v['available']): ?><p class="scard__left"><?= e($v['available']) ?></p><?php endif; ?>
    <?php if ($v['reserved_all']): ?><p class="scard__held"><?= e($v['reserved_all']) ?></p><?php endif; ?>
    <p class="scard__deadline"><i class="bi bi-clock" aria-hidden="true"></i> <?= e($v['deadline']) ?></p>
    <p class="pcard__tags">
      <?php if ($v['quality']): ?><span class="tag tag--uneven"><?= e($v['quality']) ?></span><?php endif; ?>
      <span class="tag tag--plain"><?= e($v['moq']) ?></span>
    </p>
    <p class="pcard__seller"><span class="pcard__origin"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e($v['origin']) ?></span>
      <a href="<?= e($v['supplier_url']) ?>"><?= e($v['supplier']) ?></a></p>
  </div>
</article>
<?php
    return (string)ob_get_clean();
}

/** Nút tạo yêu cầu báo giá: chỉ hiện khi Giai đoạn 7 đã có trang buyer/rfq-create.php */
function rfq_link(?array $user, array $query, string $label, string $class = 'btn btn-outline-primary btn-sm'): string
{
    if (!app_page_exists('buyer/rfq-create.php')) {
        return '';
    }
    if ($user === null) {
        return '<a class="' . e($class) . '" href="' . e(url('auth/login.php', ['next' => current_app_path()])) . '">Đăng nhập để ' . e(mb_strtolower($label, 'UTF-8')) . '</a>';
    }
    if ($user['role'] !== ROLE_BUYER) {
        return '';
    }
    return '<a class="' . e($class) . '" href="' . e(url('buyer/rfq-create.php', $query)) . '">' . e($label) . '</a>';
}

function render_seasonal_card(array $v, ?array $user): string
{
    ob_start(); ?>
<article class="ycard">
  <img class="ycard__img" src="<?= e($v['image']) ?>" alt="" width="400" height="300" loading="lazy">
  <div class="ycard__body">
    <p class="ycard__when"><?= e($v['when']) ?></p>
    <h3 class="ycard__name"><?= e($v['name']) ?></h3>
    <p class="ycard__window"><i class="bi bi-calendar3" aria-hidden="true"></i> <?= e($v['window']) ?></p>
    <p class="ycard__qty"><?= e($v['quantity']) ?></p>
    <p class="ycard__price">Giá dự kiến <strong><?= e($v['price']) ?></strong></p>
    <p class="pcard__tags">
      <?php if ($v['standard']): ?><span class="tag tag--std"><?= e($v['standard']) ?></span><?php endif; ?>
      <?php if ($v['quality']): ?><span class="tag tag--uneven"><?= e($v['quality']) ?></span><?php endif; ?>
      <span class="tag tag--plain"><?= e($v['category']) ?></span>
    </p>
    <p class="pcard__seller"><span class="pcard__origin"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e($v['origin']) ?></span>
      <a href="<?= e($v['supplier_url']) ?>"><?= e($v['supplier']) ?></a></p>
    <?= rfq_link($user, ['seasonal' => $v['id']], 'Tạo yêu cầu báo giá') ?>
  </div>
</article>
<?php
    return (string)ob_get_clean();
}

/** Điểm đánh giá: "4,7 ★ · 3 đánh giá" hoặc "Chưa có đánh giá" */
function rating_text(float $avg, int $count): string
{
    return $count > 0 ? number_vn($avg, 1) . ' ★ (' . $count . ' đánh giá)' : 'Chưa có đánh giá';
}

function render_supplier_card(array $s): string
{
    $url = url('suppliers/view.php', ['slug' => (string)$s['slug']]);
    ob_start(); ?>
<article class="vcard">
  <div class="vcard__head">
    <?= supplier_logo_html($s) ?>
    <div>
      <h3 class="vcard__name"><a href="<?= e($url) ?>"><?= e($s['business_name']) ?></a></h3>
      <p class="vcard__type"><?= e(label_text(SUPPLIER_TYPES, $s['supplier_type'])) ?></p>
    </div>
  </div>
  <dl class="vcard__facts">
    <div><dt>Khu vực</dt><dd><?= e($s['province_name']) ?></dd></div>
    <div><dt>Đánh giá</dt><dd><?= e(rating_text((float)$s['rating_avg'], (int)$s['rating_count'])) ?></dd></div>
    <div><dt>Đang bán</dt><dd><?= (int)$s['product_count'] ?> nông sản</dd></div>
    <?php if ($s['farm_area'] !== null): ?><div><dt>Diện tích</dt><dd><?= e(qty_vn((float)$s['farm_area'])) ?> ha</dd></div><?php endif; ?>
  </dl>
  <?php if (!empty($s['categories'])): ?>
    <p class="pcard__tags"><?php foreach ($s['categories'] as $c): ?><span class="tag tag--plain"><?= e($c) ?></span> <?php endforeach; ?></p>
  <?php endif; ?>
</article>
<?php
    return (string)ob_get_clean();
}

/** Phân trang từ pager_links(); thẻ a có data-page để JavaScript bắt */
function render_pager(array $links, string $label = 'Phân trang'): string
{
    if ($links === []) {
        return '';
    }
    $html = '<nav class="pager" aria-label="' . e($label) . '"><ul>';
    foreach ($links as $l) {
        $text = $l['rel'] === 'prev' ? '<i class="bi bi-chevron-left" aria-hidden="true"></i><span class="visually-hidden">' . e($l['label']) . '</span>'
            : ($l['rel'] === 'next' ? '<span class="visually-hidden">' . e($l['label']) . '</span><i class="bi bi-chevron-right" aria-hidden="true"></i>' : e($l['label']));
        if ($l['rel'] === 'current') {
            $html .= '<li><span class="pager__item is-current" aria-current="page">' . $text . '</span></li>';
        } elseif ($l['url'] === null) {
            $html .= '<li><span class="pager__item is-disabled"' . ($l['rel'] === 'gap' ? '' : ' aria-disabled="true"') . '>' . $text . '</span></li>';
        } else {
            $html .= '<li><a class="pager__item" href="' . e($l['url']) . '" data-page="' . (int)$l['page'] . '">' . $text . '</a></li>';
        }
    }
    return $html . '</ul></nav>';
}

/** Ô chọn khu vực: miền và tỉnh/thành, gom theo miền */
function render_area_select(array $provincesByRegion, string $current, string $id = 'f-area'): string
{
    $html = '<select class="form-select" id="' . e($id) . '" name="area"><option value="">Mọi khu vực</option>';
    foreach (REGION_LABELS as $code => $name) {
        $html .= '<optgroup label="' . e($name) . '">';
        $html .= '<option value="' . e($code) . '"' . selected($current, $code) . '>' . e($name) . ' (tất cả)</option>';
        foreach ($provincesByRegion[$code] ?? [] as $p) {
            $html .= '<option value="' . (int)$p['id'] . '"' . selected($current, (string)$p['id']) . '>' . e($p['name']) . '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html . '</select>';
}

/** Ô chọn danh mục hai cấp */
function render_category_select(array $tree, string $current, string $id = 'f-cat', bool $counts = true): string
{
    $html = '<select class="form-select" id="' . e($id) . '" name="cat"><option value="">Mọi danh mục</option>';
    foreach ($tree as $c) {
        $html .= '<option value="' . e($c['slug']) . '"' . selected($current, $c['slug']) . '>' . e($c['name'])
            . ($counts ? ' (' . (int)$c['count'] . ')' : '') . '</option>';
        foreach ($c['children'] as $ch) {
            $html .= '<option value="' . e($ch['slug']) . '"' . selected($current, $ch['slug']) . '>&nbsp;&nbsp;&nbsp;' . e($ch['name'])
                . ($counts ? ' (' . (int)$ch['count'] . ')' : '') . '</option>';
        }
    }
    return $html . '</select>';
}

/** Trạng thái rỗng có hướng dẫn */
function render_empty(string $title, string $text, array $links = []): string
{
    $html = '<div class="empty-state"><i class="bi bi-basket" aria-hidden="true"></i><h3>' . e($title) . '</h3><p>' . e($text) . '</p>';
    if ($links) {
        $html .= '<p class="d-flex flex-wrap gap-2 justify-content-center mb-0">';
        foreach ($links as $label => $href) {
            $html .= '<a class="btn btn-outline-primary btn-sm" href="' . e($href) . '">' . e($label) . '</a>';
        }
        $html .= '</p>';
    }
    return $html . '</div>';
}
