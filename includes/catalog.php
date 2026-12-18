<?php
/**
 * File: includes/catalog.php
 * Danh mục nông sản công khai: quy tắc hiển thị, tìm kiếm, lọc, sắp xếp, phân trang (UC-C05),
 * chi tiết nông sản (UC-C06), danh mục và nông sản nổi bật cho trang chủ (UC-C04).
 *
 * Quy tắc hiển thị nằm ở một chỗ (catalog_visible_sql) và mọi trang công khai dùng lại:
 *   nông sản đang bán, không bị Admin ẩn; nhà cung cấp đã duyệt, tài khoản không bị khóa (BR03);
 *   danh mục và danh mục cha đang bật.
 * Bộ lọc chỉ nhận giá trị trong danh sách cho phép; giá trị lạ bị bỏ qua. Mọi giá trị đi vào SQL qua
 * tham số của Prepared Statement; tên cột sắp xếp lấy từ bảng CATALOG_SORTS, không lấy từ người dùng.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

const CATALOG_PER_PAGE = 12;

/** Cách sắp xếp cho phép: khóa trên URL → [nhãn, ORDER BY] */
const CATALOG_SORTS = [
    'newest'     => ['Mới nhất', 'p.created_at DESC, p.id DESC'],
    'price_asc'  => ['Giá thấp đến cao', 'eff_price ASC, p.id ASC'],
    'price_desc' => ['Giá cao đến thấp', 'eff_price DESC, p.id DESC'],
    'rating'     => ['Đánh giá cao', 's.rating_avg DESC, s.rating_count DESC, p.created_at DESC, p.id DESC'],
    'popular'    => ['Xem nhiều', 'p.view_count DESC, p.id DESC'],
];

/** Lọc theo ngày thu hoạch: số ngày tính tới hôm nay → nhãn */
const CATALOG_HARVEST = [
    '3'  => 'Trong 3 ngày qua',
    '7'  => 'Trong 7 ngày qua',
    '30' => 'Trong 30 ngày qua',
];

/** Phần FROM dùng chung. sp = đợt dư thừa đang hiệu lực của nông sản (nếu có). */
function catalog_from_sql(): string
{
    return ' FROM products p
        JOIN suppliers s ON s.id = p.supplier_id
        JOIN users u ON u.id = s.user_id
        JOIN categories c ON c.id = p.category_id
        LEFT JOIN categories cp ON cp.id = c.parent_id
        JOIN provinces pr ON pr.id = p.province_id
        LEFT JOIN surplus_products sp ON sp.id = (
            SELECT x.id FROM surplus_products x
            WHERE x.product_id = p.id AND x.is_closed = 0 AND x.is_hidden = 0 AND x.remaining_quantity > 0
              AND x.start_at <= NOW() AND x.end_at > NOW()
            ORDER BY x.id LIMIT 1) ';
}

/** Điều kiện nhà cung cấp hiện công khai (alias s, u) */
function supplier_visible_sql(): string
{
    return "s.approval_status = 'approved' AND u.status = 'active'";
}

/** Điều kiện danh mục đang bật (alias c, cp) */
function category_visible_sql(): string
{
    return 'c.is_active = 1 AND (cp.id IS NULL OR cp.is_active = 1)';
}

/** Điều kiện nông sản hiện công khai (chưa xét tồn kho) */
function catalog_visible_sql(): string
{
    return "p.status = 'active' AND p.is_hidden = 0 AND " . supplier_visible_sql() . ' AND ' . category_visible_sql();
}

/** Biểu thức: số lượng có thể đặt */
function catalog_available_sql(): string
{
    return '(p.stock_quantity - p.reserved_quantity - ' . stock_held_sql() . ')';   // = stock_position()['orderable']
}

/** Biểu thức: số dư có thể đặt của đợt dư thừa (NULL khi không có đợt) */
function catalog_surplus_available_sql(): string
{
    return 'GREATEST(0, LEAST(sp.remaining_quantity - sp.reserved_quantity, p.stock_quantity - p.reserved_quantity))';
}

/** Biểu thức: giá hiện hành ở mức MOQ = giá dư thừa nếu đợt còn số dư, không thì giá niêm yết */
function catalog_price_sql(): string
{
    return 'CASE WHEN sp.id IS NOT NULL AND ' . catalog_surplus_available_sql() . ' > 0
                 THEN LEAST(sp.discount_price, p.base_price) ELSE p.base_price END';
}

/** Cột lấy ra cho thẻ nông sản và trang chi tiết */
function catalog_select_sql(): string
{
    return 'SELECT p.id, p.supplier_id, p.category_id, p.province_id, p.name, p.slug, p.description, p.unit,
            p.base_price, p.stock_quantity, p.reserved_quantity, p.min_order_qty, p.harvest_date,
            p.quality_grade, p.quality_note, p.farming_standard, p.status, p.is_hidden, p.hidden_reason,
            p.view_count, p.created_at, p.updated_at,
            c.name AS category_name, c.slug AS category_slug, c.is_active AS category_active,
            cp.id AS parent_category_id, cp.name AS parent_category_name, cp.slug AS parent_category_slug,
            cp.is_active AS parent_category_active,
            pr.name AS province_name, pr.region,
            s.business_name AS supplier_name, s.slug AS supplier_slug, s.supplier_type, s.logo AS supplier_logo,
            s.rating_avg, s.rating_count, s.approval_status, u.status AS supplier_user_status, s.user_id AS supplier_user_id,
            sp.id AS surplus_id, sp.surplus_quantity, sp.remaining_quantity AS surplus_remaining,
            sp.reserved_quantity AS surplus_reserved, sp.discount_price, sp.start_at AS surplus_start,
            sp.end_at AS surplus_end, sp.reason AS surplus_reason, ' . catalog_available_sql() . ' AS orderable, '
        . catalog_surplus_available_sql() . ' AS surplus_available, '
        . catalog_price_sql() . ' AS eff_price';
}

/** Escape ký tự đại diện của LIKE (dùng cùng ESCAPE '!') */
function like_escape(string $s): string
{
    return strtr($s, ['!' => '!!', '%' => '!%', '_' => '!_']);
}

/** Chữ đ/Đ → d để gõ không dấu vẫn tìm ra (các dấu khác collation utf8mb4_unicode_ci đã bỏ qua) */
function search_fold(string $s): string
{
    return strtr($s, ['đ' => 'd', 'Đ' => 'D']);
}

/**
 * Điều kiện tìm theo tên: mỗi từ phải có trong cột (tối đa 6 từ).
 * @return array{0: string, 1: array}
 */
function search_words_sql(string $q, string $column): array
{
    $words = array_slice(preg_split('/\s+/u', trim($q), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6);
    $where = [];
    $params = [];
    foreach ($words as $w) {
        $where[] = "REPLACE(REPLACE($column, 'đ', 'd'), 'Đ', 'D') LIKE ? ESCAPE '!'";
        $params[] = '%' . like_escape(search_fold($w)) . '%';
    }
    return [$where === [] ? '' : implode(' AND ', $where), $params];
}

/** Chuỗi tìm kiếm: bỏ ký tự điều khiển, gộp khoảng trắng, tối đa 80 ký tự */
function clean_search(mixed $raw): string
{
    if (!is_string($raw)) {
        return '';
    }
    $s = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $raw);
    if (!is_string($s) || !mb_check_encoding($s, 'UTF-8')) {
        return '';
    }
    $s = trim((string)preg_replace('/\s+/u', ' ', $s));
    return mb_substr($s, 0, 80, 'UTF-8');
}

/** Số nguyên dương trong chuỗi GET (chỉ chữ số), không hợp lệ → null */
function get_int(mixed $raw, int $max = PHP_INT_MAX): ?int
{
    if (is_int($raw)) {
        $raw = (string)$raw;
    }
    if (!is_string($raw) || !preg_match('/^\d{1,15}$/', trim($raw))) {
        return null;
    }
    $v = (int)trim($raw);
    return $v > $max ? $max : $v;
}

/** Slug hợp lệ hay không */
function is_slug(mixed $raw): bool
{
    return is_string($raw) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $raw) === 1 && strlen($raw) <= 191;
}

/** Ô khu vực: 'north' | 'central' | 'south' | id tỉnh */
function clean_area(mixed $raw): string
{
    if (is_string($raw) && isset(REGION_LABELS[$raw])) {
        return $raw;
    }
    $id = get_int($raw, 9999);
    return $id !== null && $id > 0 ? (string)$id : '';
}

/**
 * Chuẩn hóa bộ lọc Marketplace từ $_GET.
 */
function catalog_filters(array $in): array
{
    $std = [];
    $rawStd = $in['std'] ?? [];
    foreach (is_array($rawStd) ? $rawStd : [$rawStd] as $v) {
        if (is_string($v) && isset(FARMING_LABELS[$v]) && !in_array($v, $std, true)) {
            $std[] = $v;
        }
    }
    sort($std);
    $need = null;
    $needError = null;
    if (isset($in['need']) && is_string($in['need']) && trim($in['need']) !== '') {
        [$need, $needError] = qty_parse($in['need'], 'kg');
    }
    $priceMin = get_int($in['price_min'] ?? null, 1000000000000);
    $priceMax = get_int($in['price_max'] ?? null, 1000000000000);
    if ($priceMin !== null && $priceMax !== null && $priceMin > $priceMax) {
        [$priceMin, $priceMax] = [$priceMax, $priceMin];
    }
    $sort = is_string($in['sort'] ?? null) && isset(CATALOG_SORTS[$in['sort']]) ? $in['sort'] : 'newest';
    return [
        'q'         => clean_search($in['q'] ?? ''),
        'cat'       => is_slug($in['cat'] ?? null) ? $in['cat'] : '',
        'area'      => clean_area($in['area'] ?? ''),
        'price_min' => $priceMin,
        'price_max' => $priceMax,
        'need'      => $need,
        'need_error'=> $needError,
        'harvest'   => is_string($in['harvest'] ?? null) && isset(CATALOG_HARVEST[$in['harvest']]) ? $in['harvest'] : '',
        'quality'   => is_string($in['quality'] ?? null) && isset(QUALITY_LABELS[$in['quality']]) ? $in['quality'] : '',
        'std'       => $std,
        'deal'      => ($in['deal'] ?? '') === '1',
        'stock'     => ($in['stock'] ?? '') === 'all' ? 'all' : '',
        'supplier'  => is_slug($in['supplier'] ?? null) ? $in['supplier'] : '',
        'sort'      => $sort,
        'page'      => max(1, (int)(get_int($in['page'] ?? null, 100000) ?? 1)),
    ];
}

/** Tham số GET của bộ lọc (bỏ giá trị mặc định), dùng để tạo link */
function catalog_query(array $f, array $override = []): array
{
    $f = array_merge($f, $override);
    $out = [];
    foreach (['q', 'cat', 'area', 'harvest', 'quality', 'stock', 'supplier'] as $k) {
        if (($f[$k] ?? '') !== '') {
            $out[$k] = $f[$k];
        }
    }
    foreach (['price_min', 'price_max'] as $k) {
        if (($f[$k] ?? null) !== null) {
            $out[$k] = (string)$f[$k];
        }
    }
    if (($f['need'] ?? null) !== null) {
        $out['need'] = qty_raw((float)$f['need']);   // số thô: catalog_filters() đọc lại được
    }
    if (!empty($f['std'])) {
        $out['std'] = array_values($f['std']);
    }
    if (!empty($f['deal'])) {
        $out['deal'] = '1';
    }
    if (($f['sort'] ?? 'newest') !== 'newest') {
        $out['sort'] = $f['sort'];
    }
    if (($f['page'] ?? 1) > 1) {
        $out['page'] = (string)$f['page'];
    }
    return $out;
}

/** Link Marketplace theo bộ lọc; mảng std ghi dạng std[]=... (không đánh số) cho gọn và khớp với form */
function catalog_url(array $f, array $override = []): string
{
    return (string)preg_replace('/std%5B\d+%5D=/', 'std%5B%5D=', url('marketplace/', catalog_query($f, $override)));
}

/** Danh mục theo slug (chỉ danh mục đang bật, cha cũng bật) */
function category_by_slug(PDO $pdo, string $slug): ?array
{
    if ($slug === '') {
        return null;
    }
    return db_row(
        $pdo,
        'SELECT c.id, c.parent_id, c.name, c.slug, c.icon, cp.name AS parent_name, cp.slug AS parent_slug
         FROM categories c LEFT JOIN categories cp ON cp.id = c.parent_id
         WHERE c.slug = ? AND ' . category_visible_sql(),
        [$slug]
    );
}

/** id của danh mục và các danh mục con đang bật */
function category_ids_with_children(PDO $pdo, array $cat): array
{
    $ids = [(int)$cat['id']];
    if ($cat['parent_id'] === null) {
        foreach (db_all($pdo, 'SELECT id FROM categories WHERE parent_id = ? AND is_active = 1', [(int)$cat['id']]) as $r) {
            $ids[] = (int)$r['id'];
        }
    }
    return $ids;
}

/** Tỉnh theo id */
function province_by_id(PDO $pdo, int $id): ?array
{
    return db_row($pdo, 'SELECT id, name, region FROM provinces WHERE id = ?', [$id]);
}

/** Tất cả tỉnh, gom theo miền (cho ô chọn khu vực) */
function provinces_by_region(PDO $pdo): array
{
    $out = ['north' => [], 'central' => [], 'south' => []];
    foreach (db_all($pdo, 'SELECT id, name, region FROM provinces ORDER BY sort_order, name') as $r) {
        $out[$r['region']][] = $r;
    }
    return $out;
}

/**
 * Điều kiện khu vực cho cột tỉnh $col (id) và alias tỉnh $prAlias.
 * @return array{0: string, 1: array, 2: ?string}  [sql, params, nhãn hiển thị]
 */
function area_condition(PDO $pdo, string $area, string $col, string $prAlias): array
{
    if ($area === '') {
        return ['', [], null];
    }
    if (isset(REGION_LABELS[$area])) {
        return ["$prAlias.region = ?", [$area], REGION_LABELS[$area]];
    }
    $prov = province_by_id($pdo, (int)$area);
    if ($prov === null) {
        return ['', [], null];
    }
    return ["$col = ?", [(int)$prov['id']], (string)$prov['name']];
}

/**
 * Tìm kiếm Marketplace.
 * @return array{items: list<array>, total: int, page: int, pages: int, filters: array, chips: list<array>, category: ?array, supplier: ?array}
 */
function catalog_search(PDO $pdo, array $f, int $perPage = CATALOG_PER_PAGE): array
{
    $where = [catalog_visible_sql()];
    $params = [];
    $chips = [];

    if ($f['stock'] !== 'all') {
        $where[] = catalog_available_sql() . ' > 0';
    } else {
        $chips[] = ['key' => 'stock', 'label' => 'Gồm cả hàng đã hết'];
    }
    if ($f['q'] !== '') {
        [$sql, $p] = search_words_sql($f['q'], 'p.name');
        if ($sql !== '') {
            $where[] = $sql;
            $params = array_merge($params, $p);
            $chips[] = ['key' => 'q', 'label' => 'Từ khóa: ' . $f['q']];
        }
    }
    $category = null;
    if ($f['cat'] !== '') {
        $category = category_by_slug($pdo, $f['cat']);
        if ($category === null) {
            $f['cat'] = '';
        } else {
            $ids = category_ids_with_children($pdo, $category);
            $where[] = 'p.category_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = array_merge($params, $ids);
            $chips[] = ['key' => 'cat', 'label' => 'Danh mục: ' . $category['name']];
        }
    }
    [$sql, $p, $label] = area_condition($pdo, $f['area'], 'p.province_id', 'pr');
    if ($sql !== '') {
        $where[] = $sql;
        $params = array_merge($params, $p);
        $chips[] = ['key' => 'area', 'label' => 'Khu vực: ' . $label];
    } else {
        $f['area'] = '';
    }
    $supplier = null;
    if ($f['supplier'] !== '') {
        $supplier = db_row($pdo, 'SELECT s.id, s.business_name, s.slug FROM suppliers s JOIN users u ON u.id = s.user_id
                                  WHERE s.slug = ? AND ' . supplier_visible_sql(), [$f['supplier']]);
        if ($supplier === null) {
            $f['supplier'] = '';
        } else {
            $where[] = 'p.supplier_id = ?';
            $params[] = (int)$supplier['id'];
            $chips[] = ['key' => 'supplier', 'label' => 'Nhà cung cấp: ' . $supplier['business_name']];
        }
    }
    if ($f['price_min'] !== null) {
        $where[] = catalog_price_sql() . ' >= ?';
        $params[] = $f['price_min'];
        $chips[] = ['key' => 'price_min', 'label' => 'Giá từ ' . money($f['price_min'])];
    }
    if ($f['price_max'] !== null) {
        $where[] = catalog_price_sql() . ' <= ?';
        $params[] = $f['price_max'];
        $chips[] = ['key' => 'price_max', 'label' => 'Giá đến ' . money($f['price_max'])];
    }
    if ($f['need'] !== null) {
        $where[] = catalog_available_sql() . ' >= ? AND p.min_order_qty <= ?';
        $params[] = (string)$f['need'];
        $params[] = (string)$f['need'];
        $chips[] = ['key' => 'need', 'label' => 'Đặt được ' . qty_vn($f['need'])];
    }
    if ($f['harvest'] !== '') {
        $days = (int)$f['harvest'];   // chỉ là 3, 7 hoặc 30 (đã kiểm tra trong CATALOG_HARVEST)
        $where[] = "p.harvest_date BETWEEN CURDATE() - INTERVAL $days DAY AND CURDATE()";
        $chips[] = ['key' => 'harvest', 'label' => 'Thu hoạch ' . mb_strtolower(CATALOG_HARVEST[$f['harvest']], 'UTF-8')];
    }
    if ($f['quality'] !== '') {
        $where[] = 'p.quality_grade = ?';
        $params[] = $f['quality'];
        $chips[] = ['key' => 'quality', 'label' => 'Chất lượng: ' . QUALITY_LABELS[$f['quality']]];
    }
    if ($f['std'] !== []) {
        $where[] = 'p.farming_standard IN (' . implode(',', array_fill(0, count($f['std']), '?')) . ')';
        $params = array_merge($params, $f['std']);
        foreach ($f['std'] as $s) {
            $chips[] = ['key' => 'std', 'value' => $s, 'label' => FARMING_LABELS[$s]];
        }
    }
    if ($f['deal']) {
        // Lọc trước bằng IN (dùng chỉ mục idx_surplus_period) rồi mới xét số dư còn đặt được
        $where[] = 'p.id IN (SELECT y.product_id FROM surplus_products y WHERE y.is_closed = 0 AND y.is_hidden = 0
                     AND y.remaining_quantity > 0 AND y.start_at <= NOW() AND y.end_at > NOW())';
        $where[] = 'sp.id IS NOT NULL AND ' . catalog_surplus_available_sql() . ' > 0';
        $chips[] = ['key' => 'deal', 'label' => 'Đang có giá dư thừa'];
    }

    $from = catalog_from_sql();
    $whereSql = ' WHERE ' . implode(' AND ', $where);
    $total = (int)db_one($pdo, 'SELECT COUNT(*)' . $from . $whereSql, $params);
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($f['page'], $pages);
    $f['page'] = $page;

    $order = CATALOG_SORTS[$f['sort']][1];
    if ($f['stock'] === 'all') {
        $order = '(' . catalog_available_sql() . ' > 0) DESC, ' . $order;
    }
    $idRows = db_all(
        $pdo,
        'SELECT p.id, ' . catalog_price_sql() . ' AS eff_price' . $from . $whereSql . " ORDER BY $order LIMIT ? OFFSET ?",
        array_merge($params, [$perPage, ($page - 1) * $perPage])
    );
    $items = catalog_products_by_ids($pdo, array_map('intval', array_column($idRows, 'id')));

    // Link bỏ từng điều kiện
    foreach ($chips as &$chip) {
        if ($chip['key'] === 'std') {
            $override = ['std' => array_values(array_diff($f['std'], [$chip['value']]))];
        } else {
            $empty = in_array($chip['key'], ['price_min', 'price_max', 'need'], true) ? null : '';
            $override = [$chip['key'] => $chip['key'] === 'deal' ? false : $empty];
        }
        $chip['remove'] = catalog_url($f, $override + ['page' => 1]);
        unset($chip['value']);
    }
    unset($chip);

    return [
        'items'    => $items,
        'total'    => $total,
        'page'     => $page,
        'pages'    => $pages,
        'filters'  => $f,
        'chips'    => $chips,
        'category' => $category,
        'supplier' => $supplier,
    ];
}

/** Nạp đầy đủ nông sản theo danh sách id, giữ đúng thứ tự, kèm ảnh chính và bậc giá thấp nhất */
function catalog_products_by_ids(PDO $pdo, array $ids): array
{
    if ($ids === []) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $rows = db_all($pdo, catalog_select_sql() . catalog_from_sql() . " WHERE p.id IN ($in)", $ids);
    $byId = [];
    foreach ($rows as $r) {
        $r['image_path'] = null;
        $r['tier_min'] = null;
        $byId[(int)$r['id']] = $r;
    }
    foreach (db_all($pdo, "SELECT product_id, image_path FROM product_images WHERE product_id IN ($in)
                           ORDER BY is_primary DESC, sort_order, id", $ids) as $img) {
        $pid = (int)$img['product_id'];
        if (isset($byId[$pid]) && $byId[$pid]['image_path'] === null) {
            $byId[$pid]['image_path'] = $img['image_path'];
        }
    }
    foreach (db_all($pdo, "SELECT product_id, min_quantity, unit_price FROM bulk_prices WHERE product_id IN ($in)
                           ORDER BY unit_price ASC, min_quantity ASC", $ids) as $t) {
        $pid = (int)$t['product_id'];
        if (isset($byId[$pid]) && $byId[$pid]['tier_min'] === null) {
            $byId[$pid]['tier_min'] = ['min' => (float)$t['min_quantity'], 'price' => (float)$t['unit_price']];
        }
    }
    $out = [];
    foreach ($ids as $id) {
        if (isset($byId[$id])) {
            $out[] = $byId[$id];
        }
    }
    return $out;
}

/** Ảnh hiển thị: đường dẫn trong DB nếu hợp lệ và file có thật, không thì ảnh thay thế */
function image_src(?string $path, string $fallback = 'images/placeholder-product.svg'): string
{
    if ($path !== null && $path !== '' && file_url($path) !== null && is_file(APP_ROOT . '/' . $path)) {
        return (string)file_url($path);
    }
    return asset($fallback);
}

/** Đợt dư thừa trên dòng nông sản còn số dư để đặt hay không */
function row_has_surplus(array $r): bool
{
    return $r['surplus_id'] !== null && (float)$r['surplus_available'] > 0;
}

/** Dữ liệu thẻ nông sản đã định dạng (dùng chung cho HTML và JSON của AJAX) */
function catalog_card(array $r): array
{
    $unit = (string)$r['unit'];
    $available = max(0.0, (float)$r['orderable']);
    $surplus = row_has_surplus($r);
    $base = (float)$r['base_price'];
    $price = $surplus ? min((float)$r['discount_price'], $base) : $base;
    $tier = $r['tier_min'] ?? null;
    $rating = (int)$r['rating_count'] > 0 ? number_vn((float)$r['rating_avg'], 1) : null;
    return [
        'id'           => (int)$r['id'],
        'url'          => url('marketplace/product.php', ['id' => (int)$r['id']]),
        'image'        => image_src($r['image_path'] ?? null),
        'name'         => (string)$r['name'],
        'category'     => (string)$r['category_name'],
        'price'        => money($price),
        'unit'         => '/' . unit_label($unit),
        'price_old'    => $surplus && $price < $base ? money($base) : null,
        'discount'     => $surplus && $price < $base ? '−' . (int)round(($base - $price) / $base * 100) . '%' : null,
        'surplus'      => $surplus ? 'Dư thừa' : null,
        'tier'         => $tier !== null && $tier['price'] < $price
            ? 'Từ ' . qty_vn($tier['min'], $unit) . ': ' . money($tier['price']) . '/' . unit_label($unit) : null,
        'moq'          => 'Đặt từ ' . qty_vn((float)$r['min_order_qty'], $unit),
        'available'    => $available > 0 ? 'Có thể đặt ' . qty_vn($available, $unit) : null,
        'soldout'      => $available > 0 ? null : 'Hết hàng',
        'origin'       => (string)$r['province_name'],
        'supplier'     => (string)$r['supplier_name'],
        'supplier_url' => url('suppliers/view.php', ['slug' => (string)$r['supplier_slug']]),
        'rating'       => $rating !== null ? $rating . ' ★' : null,
        'quality'      => $r['quality_grade'] === 'uneven' ? QUALITY_LABELS['uneven'] : null,
        'standard'     => $r['farming_standard'] !== 'conventional' ? FARMING_LABELS[$r['farming_standard']] : null,
        'harvest'      => $r['harvest_date'] !== null ? 'Thu hoạch ' . date_vn($r['harvest_date']) : null,
    ];
}

/**
 * Cây danh mục đang bật kèm số nông sản đang hiện và còn hàng.
 * @return list<array> danh mục cấp 1, mỗi mục có 'children' và 'count'
 */
function catalog_categories(PDO $pdo): array
{
    $counts = [];
    foreach (db_all($pdo, 'SELECT p.category_id, COUNT(*) AS n' . catalog_from_sql() . ' WHERE ' . catalog_visible_sql()
        . ' AND ' . catalog_available_sql() . ' > 0 GROUP BY p.category_id') as $r) {
        $counts[(int)$r['category_id']] = (int)$r['n'];
    }
    $rows = db_all($pdo, 'SELECT id, parent_id, name, slug, icon FROM categories WHERE is_active = 1 ORDER BY sort_order, id');
    $tree = [];
    foreach ($rows as $r) {
        if ($r['parent_id'] === null) {
            $tree[(int)$r['id']] = $r + ['count' => $counts[(int)$r['id']] ?? 0, 'children' => []];
        }
    }
    foreach ($rows as $r) {
        $pid = $r['parent_id'] === null ? null : (int)$r['parent_id'];
        if ($pid !== null && isset($tree[$pid])) {
            $n = $counts[(int)$r['id']] ?? 0;
            $tree[$pid]['children'][] = $r + ['count' => $n];
            $tree[$pid]['count'] += $n;
        }
    }
    return array_values($tree);
}

/** Nông sản nổi bật cho trang chủ: còn hàng, nhiều lượt xem nhất */
function catalog_featured(PDO $pdo, int $limit = 8): array
{
    $f = catalog_filters(['sort' => 'popular']);
    return catalog_search($pdo, $f, $limit)['items'];
}

/**
 * Nông sản theo id kèm cờ hiển thị.
 * 'public' = khách xem được; 'reasons' = lý do bị ẩn (cho chủ nông sản và Admin xem trước).
 */
function catalog_product(PDO $pdo, int $id): ?array
{
    $rows = catalog_products_by_ids($pdo, [$id]);
    if ($rows === []) {
        return null;
    }
    $p = $rows[0];
    $reasons = [];
    if ($p['status'] === 'paused') {
        $reasons[] = 'Nhà cung cấp đang tạm ngừng bán nông sản này.';
    } elseif ($p['status'] === 'archived') {
        $reasons[] = 'Nông sản đã ngừng kinh doanh.';
    }
    if ((int)$p['is_hidden'] === 1) {
        $reasons[] = 'Admin đã ẩn nông sản' . ($p['hidden_reason'] ? ': ' . $p['hidden_reason'] : '.');
    }
    if ($p['approval_status'] !== 'approved') {
        $reasons[] = 'Hồ sơ nhà cung cấp chưa được duyệt.';
    }
    if ($p['supplier_user_status'] !== 'active') {
        $reasons[] = 'Tài khoản nhà cung cấp đang bị khóa.';
    }
    if ((int)$p['category_active'] !== 1 || ($p['parent_category_id'] !== null && (int)$p['parent_category_active'] !== 1)) {
        $reasons[] = 'Danh mục của nông sản đang bị ẩn.';
    }
    $p['public'] = $reasons === [];
    $p['reasons'] = $reasons;
    return $p;
}

/** Người đang xem có được xem trước nông sản đang ẩn không: Admin hoặc chính nhà cung cấp */
function can_preview_product(?array $user, array $p): bool
{
    if ($user === null) {
        return false;
    }
    return $user['role'] === ROLE_ADMIN
        || ($user['role'] === ROLE_SUPPLIER && (int)($user['supplier_id'] ?? 0) === (int)$p['supplier_id']);
}

/** Nông sản mà người đang xem được phép mở; không được thì null (trang trả 404) */
function catalog_product_for_viewer(PDO $pdo, int $id, ?array $user): ?array
{
    $p = $id > 0 ? catalog_product($pdo, $id) : null;
    if ($p === null || (!$p['public'] && !can_preview_product($user, $p))) {
        return null;
    }
    return $p;
}

/** Mọi ảnh của nông sản */
function product_images(PDO $pdo, int $productId): array
{
    return db_all($pdo, 'SELECT image_path FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order, id', [$productId]);
}

/** Đợt dư thừa sắp diễn ra của nông sản (để báo trước) */
function product_upcoming_surplus(PDO $pdo, int $productId): ?array
{
    return db_row($pdo, 'SELECT id, discount_price, surplus_quantity, start_at, end_at FROM surplus_products
                         WHERE product_id = ? AND is_closed = 0 AND is_hidden = 0 AND start_at > NOW()
                         ORDER BY start_at LIMIT 1', [$productId]);
}

/**
 * Hỏi đáp của nông sản: bình luận gốc đang hiện kèm trả lời đang hiện.
 * Người viết hiện bằng tên doanh nghiệp, không hiện họ tên hay email.
 */
function product_comments(PDO $pdo, int $productId): array
{
    $rows = db_all(
        $pdo,
        "SELECT cm.id, cm.parent_id, cm.content, cm.created_at, r.code AS role,
                COALESCE(b.business_name, s.business_name, 'Quản trị viên') AS author,
                (s.id IS NOT NULL AND s.id = p.supplier_id) AS is_seller
         FROM comments cm
         JOIN products p ON p.id = cm.product_id
         JOIN users u ON u.id = cm.user_id
         JOIN roles r ON r.id = u.role_id
         LEFT JOIN buyers b ON b.user_id = u.id
         LEFT JOIN suppliers s ON s.user_id = u.id
         WHERE cm.product_id = ? AND cm.is_hidden = 0
         ORDER BY cm.created_at, cm.id",
        [$productId]
    );
    $roots = [];
    foreach ($rows as $r) {
        if ($r['parent_id'] === null) {
            $roots[(int)$r['id']] = $r + ['replies' => []];
        }
    }
    foreach ($rows as $r) {
        $pid = $r['parent_id'] === null ? null : (int)$r['parent_id'];
        if ($pid !== null && isset($roots[$pid])) {   // trả lời của bình luận đã bị ẩn cũng không hiện
            $roots[$pid]['replies'][] = $r;
        }
    }
    return array_values($roots);
}

/** Nông sản khác của cùng nhà cung cấp (đang hiện, còn hàng) */
function catalog_more_from_supplier(PDO $pdo, array $p, int $limit = 4): array
{
    $ids = db_all(
        $pdo,
        'SELECT p.id' . catalog_from_sql() . ' WHERE ' . catalog_visible_sql() . ' AND ' . catalog_available_sql()
        . ' > 0 AND p.supplier_id = ? AND p.id <> ? ORDER BY p.view_count DESC, p.id LIMIT ?',
        [(int)$p['supplier_id'], (int)$p['id'], $limit]
    );
    return catalog_products_by_ids($pdo, array_map('intval', array_column($ids, 'id')));
}

/**
 * Tăng lượt xem, mỗi phiên một lần cho mỗi nông sản. Gán updated_at = updated_at để cột này
 * không tự đổi (ON UPDATE CURRENT_TIMESTAMP), vì lượt xem không phải là sửa nông sản.
 */
function product_count_view(PDO $pdo, int $id): void
{
    $seen = $_SESSION['viewed_products'] ?? [];
    if (!is_array($seen) || isset($seen[$id])) {
        return;
    }
    if (count($seen) >= 200) {
        $seen = array_slice($seen, -100, null, true);
    }
    $seen[$id] = 1;
    $_SESSION['viewed_products'] = $seen;
    db_exec($pdo, 'UPDATE products SET view_count = view_count + 1, updated_at = updated_at WHERE id = ?', [$id]);
}

/**
 * Danh sách trang để vẽ phân trang: 1 … 4 5 [6] 7 8 … 20
 * @return list<?int>  null = dấu …
 */
function pager_pages(int $page, int $pages): array
{
    if ($pages <= 7) {
        return range(1, $pages);
    }
    $out = [1];
    $from = max(2, $page - 2);
    $to = min($pages - 1, $page + 2);
    if ($from > 2) {
        $out[] = null;
    }
    for ($i = $from; $i <= $to; $i++) {
        $out[] = $i;
    }
    if ($to < $pages - 1) {
        $out[] = null;
    }
    $out[] = $pages;
    return $out;
}

/**
 * Phân trang dạng dữ liệu (dùng chung cho HTML và JSON).
 * @param callable(int): string $urlFor
 */
function pager_links(int $page, int $pages, callable $urlFor): array
{
    if ($pages <= 1) {
        return [];
    }
    $links = [];
    $links[] = ['label' => 'Trang trước', 'url' => $page > 1 ? $urlFor($page - 1) : null, 'page' => $page - 1, 'rel' => 'prev'];
    foreach (pager_pages($page, $pages) as $n) {
        $links[] = $n === null
            ? ['label' => '…', 'url' => null, 'page' => null, 'rel' => 'gap']
            : ['label' => (string)$n, 'url' => $urlFor($n), 'page' => $n, 'rel' => $n === $page ? 'current' : 'page'];
    }
    $links[] = ['label' => 'Trang sau', 'url' => $page < $pages ? $urlFor($page + 1) : null, 'page' => $page + 1, 'rel' => 'next'];
    return $links;
}
