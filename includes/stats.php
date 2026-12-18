<?php
/**
 * File: includes/stats.php
 *
 * Giai đoạn 11 – thống kê cho dashboard: UC-S13 (nhà cung cấp), UC-B15 (Buyer), UC-A14 (Admin).
 * Quy tắc số liệu (BR34):
 * - Doanh thu / chi tiêu / giá trị giao dịch = SUM(orders.total_amount) của đơn "Hoàn thành", xếp theo tháng của completed_at.
 *   Đơn chờ, đang xử lý, bị từ chối, đã hủy không tính (đơn hủy sau khi thanh toán đã được hoàn tiền).
 * - Sản lượng tính từ order_details của đơn hoàn thành, riêng từng đơn vị; tấn quy đổi sang kg.
 * - "Số đơn theo trạng thái" đếm mọi đơn theo trạng thái hiện tại (để thấy cả đơn hủy / từ chối), ghi rõ trên trang.
 * Phạm vi: nhà cung cấp chỉ đơn có supplier_id của mình, Buyer chỉ buyer_id của mình (lấy từ phiên), Admin toàn sàn.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

const STATS_MONTH_CHOICES = [6, 12, 24];

/** Số tháng hợp lệ từ tham số ?months=, mặc định 12 */
function stats_months_param(mixed $raw): int
{
    $n = is_string($raw) && ctype_digit($raw) ? (int)$raw : 12;
    return in_array($n, STATS_MONTH_CHOICES, true) ? $n : 12;
}

/** Danh sách tháng 'Y-m' từ (n-1) tháng trước tới tháng này, và mốc bắt đầu (ngày 1 của tháng đầu, 00:00) */
function stats_month_keys(int $n): array
{
    $first = new DateTimeImmutable('first day of this month 00:00', new DateTimeZone((string)config('app.timezone', 'Asia/Ho_Chi_Minh')));
    $first = $first->modify(sprintf('%+d months', -($n - 1)));
    $keys = [];
    for ($i = 0; $i < $n; $i++) {
        $keys[] = $first->modify(sprintf('%+d months', $i))->format('Y-m');
    }
    return [$keys, $first->format('Y-m-d H:i:s')];
}

/** Điều kiện phạm vi: ['o.supplier_id = ?', [id]] / ['o.buyer_id = ?', [id]] / toàn sàn */
function stats_scope(string $role, int $ownerId): array
{
    return match ($role) {
        'supplier' => ['o.supplier_id = ?', [$ownerId]],
        'buyer'    => ['o.buyer_id = ?', [$ownerId]],
        'admin'    => ['1 = 1', []],
        default    => throw new InvalidArgumentException('Vai trò thống kê không hợp lệ'),
    };
}

/** Giá trị đơn hoàn thành và số đơn hoàn thành theo tháng (BR34), đủ mọi tháng (tháng không có đơn = 0) */
function stats_monthly(PDO $pdo, string $role, int $ownerId, int $months): array
{
    [$keys, $from] = stats_month_keys($months);
    [$w, $p] = stats_scope($role, $ownerId);
    $rows = db_all($pdo, "SELECT DATE_FORMAT(o.completed_at, '%Y-%m') AS ym, SUM(o.total_amount) AS amount, COUNT(*) AS orders
                          FROM orders o WHERE $w AND o.status = 'completed' AND o.completed_at >= ? GROUP BY ym", array_merge($p, [$from]));
    $by = array_column($rows, null, 'ym');
    $out = [];
    foreach ($keys as $k) {
        $out[] = ['month' => $k, 'label' => substr($k, 5, 2) . '/' . substr($k, 0, 4),
                  'amount' => (float)($by[$k]['amount'] ?? 0), 'orders' => (int)($by[$k]['orders'] ?? 0)];
    }
    return $out;
}

/** Tổng: số đơn (mọi trạng thái), số đơn hoàn thành, giá trị đơn hoàn thành (mọi thời gian) */
function stats_totals(PDO $pdo, string $role, int $ownerId): array
{
    [$w, $p] = stats_scope($role, $ownerId);
    $r = db_row($pdo, "SELECT COUNT(*) AS orders, COALESCE(SUM(o.status = 'completed'), 0) AS completed,
                              COALESCE(SUM(CASE WHEN o.status = 'completed' THEN o.total_amount END), 0) AS amount
                       FROM orders o WHERE $w", $p);
    return ['orders' => (int)$r['orders'], 'completed' => (int)$r['completed'], 'amount' => (float)$r['amount']];
}

/** Số đơn theo trạng thái hiện tại (đủ 7 trạng thái) */
function stats_status_counts(PDO $pdo, string $role, int $ownerId): array
{
    [$w, $p] = stats_scope($role, $ownerId);
    $out = array_fill_keys(array_keys(ORDER_STATUS_LABELS), 0);
    foreach (db_all($pdo, "SELECT o.status, COUNT(*) AS n FROM orders o WHERE $w GROUP BY o.status", $p) as $r) {
        $out[$r['status']] = (int)$r['n'];
    }
    return $out;
}

/** Sản lượng đã bán / đã mua (đơn hoàn thành) theo đơn vị; tấn quy đổi sang kg (BR34) */
function stats_quantity(PDO $pdo, string $role, int $ownerId): array
{
    [$w, $p] = stats_scope($role, $ownerId);
    $rows = db_all($pdo, "SELECT IF(d.unit = 'tan', 'kg', d.unit) AS unit, SUM(d.quantity * IF(d.unit = 'tan', 1000, 1)) AS qty
                          FROM order_details d JOIN orders o ON o.id = d.order_id
                          WHERE $w AND o.status = 'completed' GROUP BY IF(d.unit = 'tan', 'kg', d.unit) ORDER BY qty DESC", $p);
    return array_map(static fn(array $r): array => ['unit' => (string)$r['unit'], 'qty' => (float)$r['qty']], $rows);
}

/**
 * Nông sản bán chạy (đơn hoàn thành) theo thành tiền: gộp theo product_id (dòng RFQ không liên kết gộp theo tên bản chụp),
 * kèm sản lượng theo đơn vị đã quy đổi.
 */
function stats_top_products(PDO $pdo, string $role, int $ownerId, int $limit = 5): array
{
    [$w, $p] = stats_scope($role, $ownerId);
    return db_all($pdo, "SELECT MAX(d.product_name) AS name, IF(d.unit = 'tan', 'kg', d.unit) AS unit,
                                SUM(d.quantity * IF(d.unit = 'tan', 1000, 1)) AS qty, SUM(d.line_total) AS amount, COUNT(DISTINCT o.id) AS orders
                         FROM order_details d JOIN orders o ON o.id = d.order_id
                         WHERE $w AND o.status = 'completed'
                         GROUP BY COALESCE(CONCAT('p', d.product_id), CONCAT('n', d.product_name)), IF(d.unit = 'tan', 'kg', d.unit)
                         ORDER BY amount DESC, name LIMIT " . (int)$limit, $p);
}

/** Danh mục phổ biến (đơn hoàn thành, toàn sàn): theo danh mục cấp 1 */
function stats_top_categories(PDO $pdo, int $limit = 6): array
{
    return db_all($pdo, "SELECT COALESCE(cp.name, c.name) AS name, SUM(d.line_total) AS amount, COUNT(DISTINCT o.id) AS orders
                         FROM order_details d JOIN orders o ON o.id = d.order_id
                         JOIN categories c ON c.id = d.category_id LEFT JOIN categories cp ON cp.id = c.parent_id
                         WHERE o.status = 'completed'
                         GROUP BY COALESCE(cp.id, c.id), COALESCE(cp.name, c.name) ORDER BY amount DESC, name LIMIT " . (int)$limit);
}

/** Nhà cung cấp: Buyer xem nơi mình mua thường xuyên (xếp theo số đơn), Admin xem top toàn sàn (xếp theo giá trị) */
function stats_top_suppliers(PDO $pdo, string $role, int $ownerId, int $limit = 5): array
{
    [$w, $p] = stats_scope($role, $ownerId);
    return db_all($pdo, "SELECT s.business_name AS name, s.slug, COUNT(*) AS orders, SUM(o.total_amount) AS amount
                         FROM orders o JOIN suppliers s ON s.id = o.supplier_id
                         WHERE $w AND o.status = 'completed'
                         GROUP BY s.id, s.business_name, s.slug ORDER BY " . ($role === 'buyer' ? 'orders DESC, amount DESC' : 'amount DESC, orders DESC') . ', s.business_name LIMIT ' . (int)$limit, $p);
}

/** Dữ liệu biểu đồ cột / đường cho thuộc tính data-chart (JSON), đọc bởi assets/js/charts.js */
function stats_chart_json(array $monthly, string $seriesLabel): string
{
    return (string)json_encode([
        'type'   => 'bar',
        'labels' => array_column($monthly, 'label'),
        'series' => [['label' => $seriesLabel, 'data' => array_column($monthly, 'amount'), 'money' => true]],
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}
