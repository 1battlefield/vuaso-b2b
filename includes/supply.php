<?php
/**
 * File: includes/supply.php
 * Chợ nông sản dư thừa (UC-C07) và nguồn cung mùa vụ (UC-C08).
 *
 *  - Đợt dư thừa hiện khi: chưa đóng, không bị Admin ẩn, còn số lượng (BR11), đang trong thời gian ưu đãi,
 *    nông sản của đợt đang hiện công khai. Đợt có số dư đã được giữ chỗ hết vẫn hiện, xếp sau, ghi rõ.
 *  - Nguồn cung mùa vụ hiện khi: đang mở, không bị ẩn, chưa qua ngày kết thúc thu hoạch (BR13),
 *    nhà cung cấp và danh mục đang hiện.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

const SURPLUS_SORTS = [
    'ending'   => ['Sắp hết hạn', 'sp.end_at ASC, sp.id ASC'],
    'discount' => ['Giảm nhiều nhất', 'discount_pct DESC, sp.id ASC'],
    'newest'   => ['Mới mở', 'sp.start_at DESC, sp.id DESC'],
];

function surplus_from_sql(): string
{
    return ' FROM surplus_products sp
        JOIN products p ON p.id = sp.product_id
        JOIN suppliers s ON s.id = p.supplier_id
        JOIN users u ON u.id = s.user_id
        JOIN categories c ON c.id = p.category_id
        LEFT JOIN categories cp ON cp.id = c.parent_id
        JOIN provinces pr ON pr.id = p.province_id ';
}

function surplus_select_sql(): string
{
    return 'SELECT sp.id, sp.product_id, sp.surplus_quantity, sp.remaining_quantity, sp.reserved_quantity,
            sp.discount_price, sp.start_at, sp.end_at, sp.reason, sp.note,
            p.name, p.unit, p.base_price, p.stock_quantity, p.reserved_quantity AS product_reserved, p.min_order_qty,
            p.quality_grade, p.farming_standard, c.name AS category_name, pr.name AS province_name,
            s.business_name AS supplier_name, s.slug AS supplier_slug, s.rating_avg, s.rating_count,
            (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id
             ORDER BY pi.is_primary DESC, pi.sort_order, pi.id LIMIT 1) AS image_path,
            GREATEST(0, LEAST(sp.remaining_quantity - sp.reserved_quantity, p.stock_quantity - p.reserved_quantity)) AS available,
            ROUND((p.base_price - sp.discount_price) / p.base_price * 100) AS discount_pct';
}

/** Điều kiện chung: đợt chưa đóng, không ẩn, còn hàng, nông sản đang hiện */
function surplus_base_where(): string
{
    return 'sp.is_closed = 0 AND sp.is_hidden = 0 AND sp.remaining_quantity > 0 AND ' . catalog_visible_sql();
}

/** Bộ lọc của chợ dư thừa và mùa vụ: danh mục, khu vực, sắp xếp, trang, tháng */
function supply_filters(array $in, array $sorts, string $defaultSort): array
{
    return [
        'cat'   => is_slug($in['cat'] ?? null) ? $in['cat'] : '',
        'area'  => clean_area($in['area'] ?? ''),
        'month' => is_string($in['month'] ?? null) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $in['month']) ? $in['month'] : '',
        'sort'  => is_string($in['sort'] ?? null) && isset($sorts[$in['sort']]) ? $in['sort'] : $defaultSort,
        'page'  => max(1, (int)(get_int($in['page'] ?? null, 100000) ?? 1)),
    ];
}

/** Điều kiện danh mục và khu vực dùng chung; sửa $f khi giá trị không tồn tại */
function supply_conditions(PDO $pdo, array &$f, string $catCol, string $provCol, string $prAlias): array
{
    $where = [];
    $params = [];
    $f['category'] = null;
    if ($f['cat'] !== '') {
        $cat = category_by_slug($pdo, $f['cat']);
        if ($cat === null) {
            $f['cat'] = '';
        } else {
            $ids = category_ids_with_children($pdo, $cat);
            $where[] = "$catCol IN (" . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = array_merge($params, $ids);
            $f['category'] = $cat;
        }
    }
    [$sql, $p, $label] = area_condition($pdo, $f['area'], $provCol, $prAlias);
    $f['area_label'] = $label;
    if ($sql === '') {
        $f['area'] = '';
    } else {
        $where[] = $sql;
        $params = array_merge($params, $p);
    }
    return [$where, $params];
}

/**
 * Các đợt dư thừa đang hiệu lực.
 * @return array{items: list<array>, total: int, page: int, pages: int, filters: array}
 */
function surplus_search(PDO $pdo, array $f, int $perPage = CATALOG_PER_PAGE): array
{
    [$where, $params] = supply_conditions($pdo, $f, 'p.category_id', 'p.province_id', 'pr');
    $where[] = surplus_base_where();
    $where[] = 'sp.start_at <= NOW() AND sp.end_at > NOW()';
    $whereSql = ' WHERE ' . implode(' AND ', $where);
    $total = (int)db_one($pdo, 'SELECT COUNT(*)' . surplus_from_sql() . $whereSql, $params);
    $pages = max(1, (int)ceil($total / $perPage));
    $f['page'] = min($f['page'], $pages);
    $order = '(available > 0) DESC, ' . SURPLUS_SORTS[$f['sort']][1];
    $items = db_all(
        $pdo,
        surplus_select_sql() . surplus_from_sql() . $whereSql . " ORDER BY $order LIMIT ? OFFSET ?",
        array_merge($params, [$perPage, ($f['page'] - 1) * $perPage])
    );
    return ['items' => $items, 'total' => $total, 'page' => $f['page'], 'pages' => $pages, 'filters' => $f];
}

/** Các đợt sắp diễn ra (đã đăng, chưa tới giờ bắt đầu) */
function surplus_upcoming(PDO $pdo, array $f, int $limit = 6): array
{
    [$where, $params] = supply_conditions($pdo, $f, 'p.category_id', 'p.province_id', 'pr');
    $where[] = surplus_base_where();
    $where[] = 'sp.start_at > NOW()';
    return db_all(
        $pdo,
        surplus_select_sql() . surplus_from_sql() . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY sp.start_at, sp.id LIMIT ?',
        array_merge($params, [$limit])
    );
}

/** Thời gian còn lại dạng chữ: "còn 2 ngày 5 giờ", "còn 40 phút" */
function time_left(string $until): string
{
    $sec = strtotime($until) - time();
    if ($sec <= 0) {
        return 'đã hết hạn';
    }
    $d = intdiv($sec, 86400);
    $h = intdiv($sec % 86400, 3600);
    if ($d > 0) {
        return 'còn ' . $d . ' ngày' . ($h > 0 ? ' ' . $h . ' giờ' : '');
    }
    if ($h > 0) {
        return 'còn ' . $h . ' giờ';
    }
    return 'còn ' . max(1, intdiv($sec, 60)) . ' phút';
}

/** Thẻ đợt dư thừa đã định dạng */
function surplus_card(array $r): array
{
    $unit = (string)$r['unit'];
    $sold = max(0.0, (float)$r['surplus_quantity'] - (float)$r['remaining_quantity']);
    $avail = (float)$r['available'];
    $started = strtotime((string)$r['start_at']) <= time();
    return [
        'id'           => (int)$r['id'],
        'url'          => url('marketplace/product.php', ['id' => (int)$r['product_id']]),
        'image'        => image_src($r['image_path'] ?? null),
        'name'         => (string)$r['name'],
        'category'     => (string)$r['category_name'],
        'origin'       => (string)$r['province_name'],
        'supplier'     => (string)$r['supplier_name'],
        'supplier_url' => url('suppliers/view.php', ['slug' => (string)$r['supplier_slug']]),
        'price'        => money((float)$r['discount_price']),
        'price_old'    => money((float)$r['base_price']),
        'unit'         => '/' . unit_label($unit),
        'discount'     => '−' . (int)$r['discount_pct'] . '%',
        'reason'       => SURPLUS_REASON_LABELS[$r['reason']] ?? '',
        'quality'      => $r['quality_grade'] === 'uneven' ? QUALITY_LABELS['uneven'] : null,
        'available'    => $avail > 0 ? 'Còn ' . qty_vn($avail, $unit) . ' giá dư thừa' : null,
        'reserved_all' => $started && $avail <= 0
            ? 'Số dư còn lại đang được giữ cho đơn chờ xác nhận; sẽ mở lại nếu đơn bị từ chối hoặc hủy.' : null,
        'progress'     => (float)$r['surplus_quantity'] > 0
            ? (int)round(($sold + (float)$r['reserved_quantity']) / (float)$r['surplus_quantity'] * 100) : 0,
        'progress_text'=> 'Đã đặt ' . qty_vn($sold + (float)$r['reserved_quantity'], $unit) . ' / ' . qty_vn((float)$r['surplus_quantity'], $unit),
        'deadline'     => $started
            ? 'Đến ' . date_vn((string)$r['end_at'], true) . ' (' . time_left((string)$r['end_at']) . ')'
            : 'Mở bán ' . date_vn((string)$r['start_at'], true),
        'moq'          => 'Đặt từ ' . qty_vn((float)$r['min_order_qty'], $unit),
    ];
}

// ------------------------------------------------------------------ nguồn cung mùa vụ (UC-C08)

function seasonal_from_sql(): string
{
    return ' FROM seasonal_supplies ss
        JOIN suppliers s ON s.id = ss.supplier_id
        JOIN users u ON u.id = s.user_id
        JOIN categories c ON c.id = ss.category_id
        LEFT JOIN categories cp ON cp.id = c.parent_id
        JOIN provinces pr ON pr.id = ss.province_id ';
}

function seasonal_visible_sql(): string
{
    return "ss.status = 'open' AND ss.is_hidden = 0 AND ss.harvest_end >= CURDATE() AND "
        . supplier_visible_sql() . ' AND ' . category_visible_sql();
}

/** Các tháng có thể lọc: tháng này và 11 tháng sau, dạng 'YYYY-MM' => 'Tháng 12/2026' */
function season_months(int $count = 12): array
{
    $out = [];
    $start = new DateTimeImmutable('first day of this month');
    for ($i = 0; $i < $count; $i++) {
        $m = $start->modify("+$i month");
        $out[$m->format('Y-m')] = 'Tháng ' . $m->format('n/Y');
    }
    return $out;
}

/**
 * Nguồn cung mùa vụ theo bộ lọc (tháng: khoảng thu hoạch giao với tháng đó).
 * @return array{items: list<array>, total: int, page: int, pages: int, filters: array}
 */
function seasonal_search(PDO $pdo, array $f, int $perPage = 24, ?int $supplierId = null): array
{
    [$where, $params] = supply_conditions($pdo, $f, 'ss.category_id', 'ss.province_id', 'pr');
    $where[] = seasonal_visible_sql();
    if ($f['month'] !== '' && isset(season_months()[$f['month']])) {
        $first = $f['month'] . '-01';
        $where[] = 'ss.harvest_start <= LAST_DAY(?) AND ss.harvest_end >= ?';
        $params[] = $first;
        $params[] = $first;
    } else {
        $f['month'] = '';
    }
    if ($supplierId !== null) {
        $where[] = 'ss.supplier_id = ?';
        $params[] = $supplierId;
    }
    $whereSql = ' WHERE ' . implode(' AND ', $where);
    $total = (int)db_one($pdo, 'SELECT COUNT(*)' . seasonal_from_sql() . $whereSql, $params);
    $pages = max(1, (int)ceil($total / $perPage));
    $f['page'] = min($f['page'], $pages);
    $items = db_all(
        $pdo,
        'SELECT ss.id, ss.supplier_id, ss.product_name, ss.description, ss.harvest_start, ss.harvest_end,
                ss.expected_yield, ss.available_quantity, ss.unit, ss.expected_price, ss.quality_grade,
                ss.farming_standard, ss.image, c.name AS category_name, pr.name AS province_name,
                s.business_name AS supplier_name, s.slug AS supplier_slug'
        . seasonal_from_sql() . $whereSql . ' ORDER BY ss.harvest_start, ss.id LIMIT ? OFFSET ?',
        array_merge($params, [$perPage, ($f['page'] - 1) * $perPage])
    );
    return ['items' => $items, 'total' => $total, 'page' => $f['page'], 'pages' => $pages, 'filters' => $f];
}

/** Thẻ nguồn cung mùa vụ đã định dạng */
function seasonal_card(array $r): array
{
    $unit = (string)$r['unit'];
    $start = (string)$r['harvest_start'];
    $days = (int)floor((strtotime($start) - strtotime(date('Y-m-d'))) / 86400);
    return [
        'id'           => (int)$r['id'],
        'name'         => (string)$r['product_name'],
        'image'        => image_src($r['image'] ?? null),
        'category'     => (string)$r['category_name'],
        'origin'       => (string)$r['province_name'],
        'supplier'     => (string)$r['supplier_name'],
        'supplier_url' => url('suppliers/view.php', ['slug' => (string)$r['supplier_slug']]),
        'window'       => date_vn($start) . ' – ' . date_vn((string)$r['harvest_end']),
        'when'         => $days > 0 ? 'Thu hoạch sau ' . $days . ' ngày' : 'Đang thu hoạch',
        'quantity'     => 'Nhận đặt trước ' . qty_vn((float)$r['available_quantity'], $unit)
            . ' / sản lượng dự kiến ' . qty_vn((float)$r['expected_yield'], $unit),
        'price'        => money((float)$r['expected_price']) . '/' . unit_label($unit),
        'standard'     => $r['farming_standard'] !== 'conventional' ? FARMING_LABELS[$r['farming_standard']] : null,
        'quality'      => $r['quality_grade'] === 'uneven' ? QUALITY_LABELS['uneven'] : null,
        'description'  => (string)($r['description'] ?? ''),
    ];
}

/**
 * Vị trí thanh thu hoạch trên lịch nhiều tháng (phần trăm), cắt theo khung lịch.
 * @return array{left: float, width: float}|null  null khi nằm ngoài khung
 */
function season_bar(string $start, string $end, DateTimeImmutable $from, DateTimeImmutable $to): ?array
{
    $s = max(strtotime($start), $from->getTimestamp());
    $e = min(strtotime($end) + 86400, $to->getTimestamp());
    if ($e <= $s) {
        return null;
    }
    $span = $to->getTimestamp() - $from->getTimestamp();
    return [
        'left'  => round(($s - $from->getTimestamp()) / $span * 100, 2),
        'width' => max(1.5, round(($e - $s) / $span * 100, 2)),
    ];
}
