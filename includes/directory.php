<?php
/**
 * File: includes/directory.php
 * Danh bạ và hồ sơ công khai của nhà cung cấp (UC-C09).
 * Chỉ hiện nhà cung cấp đã duyệt, tài khoản không bị khóa. Không in số điện thoại, email, mã số thuế,
 * tài khoản ngân hàng, địa chỉ chi tiết: giao dịch và trao đổi diễn ra trên sàn.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

const SUPPLIER_SORTS = [
    'rating'   => ['Đánh giá cao', 's.rating_avg DESC, s.rating_count DESC, s.id ASC'],
    'products' => ['Nhiều nông sản', 'product_count DESC, s.id ASC'],
    'newest'   => ['Mới tham gia', 's.created_at DESC, s.id DESC'],
];

/** Số nông sản đang hiện và còn hàng của nhà cung cấp (alias s) */
function supplier_product_count_sql(): string
{
    return '(SELECT COUNT(*) FROM products p JOIN categories c ON c.id = p.category_id
             LEFT JOIN categories cp ON cp.id = c.parent_id
             WHERE p.supplier_id = s.id AND p.status = \'active\' AND p.is_hidden = 0
               AND ' . category_visible_sql() . ' AND ' . catalog_available_sql() . ' > 0)';
}

function supplier_filters(array $in): array
{
    return [
        'q'    => clean_search($in['q'] ?? ''),
        'area' => clean_area($in['area'] ?? ''),
        'type' => is_string($in['type'] ?? null) && isset(SUPPLIER_TYPES[$in['type']]) ? $in['type'] : '',
        'sort' => is_string($in['sort'] ?? null) && isset(SUPPLIER_SORTS[$in['sort']]) ? $in['sort'] : 'rating',
        'page' => max(1, (int)(get_int($in['page'] ?? null, 100000) ?? 1)),
    ];
}

/**
 * Danh bạ nhà cung cấp.
 * @return array{items: list<array>, total: int, page: int, pages: int, filters: array}
 */
function supplier_search(PDO $pdo, array $f, int $perPage = CATALOG_PER_PAGE): array
{
    $where = [supplier_visible_sql()];
    $params = [];
    if ($f['q'] !== '') {
        [$sql, $p] = search_words_sql($f['q'], 's.business_name');
        if ($sql !== '') {
            $where[] = $sql;
            $params = array_merge($params, $p);
        }
    }
    [$sql, $p, $label] = area_condition($pdo, $f['area'], 's.province_id', 'pr');
    $f['area_label'] = $label;
    if ($sql === '') {
        $f['area'] = '';
    } else {
        $where[] = $sql;
        $params = array_merge($params, $p);
    }
    if ($f['type'] !== '') {
        $where[] = 's.supplier_type = ?';
        $params[] = $f['type'];
    }
    $from = ' FROM suppliers s JOIN users u ON u.id = s.user_id JOIN provinces pr ON pr.id = s.province_id ';
    $whereSql = ' WHERE ' . implode(' AND ', $where);
    $total = (int)db_one($pdo, 'SELECT COUNT(*)' . $from . $whereSql, $params);
    $pages = max(1, (int)ceil($total / $perPage));
    $f['page'] = min($f['page'], $pages);
    $items = db_all(
        $pdo,
        'SELECT s.id, s.business_name, s.slug, s.supplier_type, s.farm_area, s.description, s.logo, s.rating_avg,
                s.rating_count, s.created_at, pr.name AS province_name, ' . supplier_product_count_sql() . ' AS product_count'
        . $from . $whereSql . ' ORDER BY ' . SUPPLIER_SORTS[$f['sort']][1] . ' LIMIT ? OFFSET ?',
        array_merge($params, [$perPage, ($f['page'] - 1) * $perPage])
    );
    // Tên các danh mục đang bán của từng nhà cung cấp (tối đa 3)
    if ($items !== []) {
        $ids = array_map('intval', array_column($items, 'id'));
        $in = implode(',', array_fill(0, count($ids), '?'));
        $cats = [];
        foreach (db_all(
            $pdo,
            "SELECT p.supplier_id, COALESCE(cp.name, c.name) AS name, COUNT(*) AS n
             FROM products p JOIN categories c ON c.id = p.category_id LEFT JOIN categories cp ON cp.id = c.parent_id
             WHERE p.supplier_id IN ($in) AND p.status = 'active' AND p.is_hidden = 0 AND " . category_visible_sql() . '
             GROUP BY p.supplier_id, COALESCE(cp.name, c.name) ORDER BY n DESC',
            $ids
        ) as $r) {
            $cats[(int)$r['supplier_id']][] = $r['name'];
        }
        foreach ($items as &$it) {
            $it['categories'] = array_slice($cats[(int)$it['id']] ?? [], 0, 3);
        }
        unset($it);
    }
    return ['items' => $items, 'total' => $total, 'page' => $f['page'], 'pages' => $pages, 'filters' => $f];
}

/** Nhà cung cấp nổi bật cho trang chủ: điểm cao, có nông sản đang bán */
function suppliers_featured(PDO $pdo, int $limit = 4): array
{
    $items = supplier_search($pdo, supplier_filters([]), 50)['items'];
    $items = array_values(array_filter($items, static function (array $s): bool {
        return (int)$s['product_count'] > 0;
    }));
    return array_slice($items, 0, $limit);
}

/** Hồ sơ theo slug, kèm cờ 'public' và lý do khi không công khai */
function supplier_profile(PDO $pdo, string $slug): ?array
{
    if (!is_slug($slug)) {
        return null;
    }
    $s = db_row(
        $pdo,
        'SELECT s.id, s.user_id, s.supplier_type, s.business_name, s.slug, s.province_id, s.farm_area, s.description,
                s.logo, s.cover_image, s.approval_status, s.rating_avg, s.rating_count, s.created_at,
                u.status AS user_status, pr.name AS province_name, pr.region,
                (SELECT COUNT(*) FROM orders o WHERE o.supplier_id = s.id AND o.status = \'completed\') AS completed_orders,
                ' . supplier_product_count_sql() . ' AS product_count
         FROM suppliers s JOIN users u ON u.id = s.user_id JOIN provinces pr ON pr.id = s.province_id
         WHERE s.slug = ?',
        [$slug]
    );
    if ($s === null) {
        return null;
    }
    $reasons = [];
    if ($s['approval_status'] !== 'approved') {
        $reasons[] = 'Hồ sơ ' . mb_strtolower(label_text(APPROVAL_LABELS, $s['approval_status']), 'UTF-8') . ', khách chưa xem được trang này.';
    }
    if ($s['user_status'] !== 'active') {
        $reasons[] = 'Tài khoản đang bị khóa nên trang và nông sản bị ẩn (BR03).';
    }
    $s['public'] = $reasons === [];
    $s['reasons'] = $reasons;
    return $s;
}

/** Hồ sơ mà người đang xem được mở: công khai, hoặc chính chủ / Admin xem trước */
function supplier_profile_for_viewer(PDO $pdo, string $slug, ?array $user): ?array
{
    $s = supplier_profile($pdo, $slug);
    if ($s === null) {
        return null;
    }
    $own = $user !== null && $user['role'] === ROLE_SUPPLIER && (int)($user['supplier_id'] ?? 0) === (int)$s['id'];
    $admin = $user !== null && $user['role'] === ROLE_ADMIN;
    return $s['public'] || $own || $admin ? $s : null;
}

/**
 * Nông sản đang bán của nhà cung cấp: gồm cả nông sản hết hàng (hiện nhãn Hết hàng), xếp sau.
 * @return array{items: list<array>, total: int}
 */
function supplier_products(PDO $pdo, int $supplierId, int $limit = 12): array
{
    $where = ' WHERE p.supplier_id = ? AND p.status = \'active\' AND p.is_hidden = 0 AND ' . category_visible_sql();
    $total = (int)db_one($pdo, 'SELECT COUNT(*)' . catalog_from_sql() . $where, [$supplierId]);
    $ids = db_all(
        $pdo,
        'SELECT p.id' . catalog_from_sql() . $where . ' ORDER BY (' . catalog_available_sql() . ' > 0) DESC, p.view_count DESC, p.id LIMIT ?',
        [$supplierId, $limit]
    );
    return ['items' => catalog_products_by_ids($pdo, array_map('intval', array_column($ids, 'id'))), 'total' => $total];
}

/** Số đánh giá đang hiện theo từng mức sao 5..1 */
function supplier_rating_breakdown(PDO $pdo, int $supplierId): array
{
    $out = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
    foreach (db_all(
        $pdo,
        'SELECT r.rating, COUNT(*) AS n FROM reviews r JOIN orders o ON o.id = r.order_id
         WHERE o.supplier_id = ? AND r.is_hidden = 0 GROUP BY r.rating',
        [$supplierId]
    ) as $r) {
        $out[(int)$r['rating']] = (int)$r['n'];
    }
    return $out;
}

/**
 * Nhận xét đang hiện, mới nhất trước. Người viết hiện bằng tên doanh nghiệp và loại hình.
 * @return array{items: list<array>, total: int, page: int, pages: int}
 */
function supplier_reviews(PDO $pdo, int $supplierId, int $page = 1, int $perPage = 10): array
{
    $total = (int)db_one($pdo, 'SELECT COUNT(*) FROM reviews r JOIN orders o ON o.id = r.order_id
                                WHERE o.supplier_id = ? AND r.is_hidden = 0', [$supplierId]);
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    $items = db_all(
        $pdo,
        'SELECT r.id, r.rating, r.comment, r.created_at, r.order_id, b.business_name AS buyer_name, b.business_type
         FROM reviews r JOIN orders o ON o.id = r.order_id JOIN buyers b ON b.id = o.buyer_id
         WHERE o.supplier_id = ? AND r.is_hidden = 0
         ORDER BY r.created_at DESC, r.id DESC LIMIT ? OFFSET ?',
        [$supplierId, $perPage, ($page - 1) * $perPage]
    );
    if ($items !== []) {
        $ids = array_map('intval', array_column($items, 'order_id'));
        $in = implode(',', array_fill(0, count($ids), '?'));
        $names = [];
        foreach (db_all($pdo, "SELECT order_id, product_name FROM order_details WHERE order_id IN ($in) ORDER BY id", $ids) as $d) {
            $names[(int)$d['order_id']][$d['product_name']] = true;
        }
        foreach ($items as &$it) {
            $it['products'] = array_keys($names[(int)$it['order_id']] ?? []);
            unset($it['order_id']);
        }
        unset($it);
    }
    return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
}

/** Ảnh logo hoặc chữ cái đầu */
function supplier_logo_html(array $s, string $class = 'supplier-logo'): string
{
    $src = isset($s['logo']) && $s['logo'] && is_file(APP_ROOT . '/' . $s['logo']) ? file_url((string)$s['logo']) : null;
    if ($src !== null) {
        return '<img class="' . e($class) . '" src="' . e($src) . '" alt="" width="56" height="56">';
    }
    return '<span class="' . e($class) . ' supplier-logo--initials" aria-hidden="true">' . e(initials((string)$s['business_name'])) . '</span>';
}

/** Năm tham gia: "Tham gia từ 05/2026" */
function member_since(string $createdAt): string
{
    $ts = strtotime($createdAt);
    return $ts ? 'Tham gia từ ' . date('m/Y', $ts) : '';
}
