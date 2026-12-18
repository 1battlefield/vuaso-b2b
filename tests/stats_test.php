<?php
/**
 * Kiểm thử Giai đoạn 11 (thống kê dashboard: UC-S13, B15, A14) trên database thật: đối chiếu mọi số của includes/stats.php
 * với câu SUM / COUNT viết trực tiếp, kiểm tra phạm vi từng vai trò và quy tắc BR34 (chỉ đơn hoàn thành, theo ngày hoàn thành).
 *
 * Dùng (sau khi import database.sql, init.sql, seed.sql):
 *   php tests/stats_test.php <dsn> <user> <pass>
 *   XAMPP: C:\xampp\php\php.exe tests\stats_test.php "mysql:host=127.0.0.1;port=3307;dbname=agri_b2b;charset=utf8mb4" root ""
 *
 * Script tạo Admin, Buyer, Supplier thử (email đuôi @kiemthu.vuaso.test), danh mục, nông sản, đơn ở nhiều trạng thái
 * của họ và xóa toàn bộ khi chạy xong.
 * Không chạy trên database của website đã triển khai.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
if ($argc < 4) {
    fwrite(STDERR, "Cách dùng: php tests/stats_test.php <dsn> <user> <pass>\n");
    exit(2);
}

require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/lib/invariants.php';

[, $dsn, $dbUser, $dbPass] = $argv;
$parts = [];
foreach (explode(';', substr($dsn, strpos($dsn, ':') + 1)) as $kv) {
    [$k, $v] = array_pad(explode('=', $kv, 2), 2, '');
    $parts[trim($k)] = trim($v);
}
$GLOBALS['APP_CONFIG']['db'] = [
    'host' => $parts['host'] ?? '127.0.0.1',
    'port' => (int)($parts['port'] ?? 3306),
    'name' => $parts['dbname'] ?? 'agri_b2b',
    'user' => $dbUser,
    'pass' => $dbPass,
];
$_SESSION = [];
$pdo = db();

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $name . ($ok || $detail === '' ? '' : "  ($detail)") . PHP_EOL;
}
function section(string $title): void
{
    echo PHP_EOL . $title . PHP_EOL;
}
function biz(callable $fn): string
{
    try {
        $fn();
        return '';
    } catch (BizError $e) {
        return $e->getMessage() ?: '(BizError rỗng)';
    }
}

if ((int)db_one($pdo, 'SELECT COUNT(*) FROM products') === 0) {
    fwrite(STDERR, "Database chưa có dữ liệu demo (seed.sql).\n");
    exit(2);
}

// ------------------------------------------------------------------ dữ liệu thử và dọn dẹp
$tag = 'st' . bin2hex(random_bytes(3));
$users = [];
$cats = [];
$contents = [];
$files = [];
$seedAdmins = array_map('intval', array_column(db_all($pdo, "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'admin' AND u.status = 'active'"), 'id'));
$cleanup = static function () use (&$users, &$cats, &$contents, &$files, $pdo, $seedAdmins): void {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($seedAdmins) {
        $pdo->exec("UPDATE users SET status = 'active', lock_reason = NULL WHERE id IN (" . implode(',', $seedAdmins) . ')');
    }
    if ($contents) {
        $pdo->exec('DELETE FROM site_contents WHERE id IN (' . implode(',', array_map('intval', $contents)) . ')');
        $contents = [];
    }
    if ($users) {
        $in = implode(',', array_map('intval', $users));
        $bids = implode(',', array_map('intval', array_column(db_all($pdo, "SELECT id FROM buyers WHERE user_id IN ($in)"), 'id'))) ?: '0';
        $sids = implode(',', array_map('intval', array_column(db_all($pdo, "SELECT id FROM suppliers WHERE user_id IN ($in)"), 'id'))) ?: '0';
        $rfqs = "SELECT id FROM rfqs WHERE buyer_id IN ($bids)";
        $oids = implode(',', array_map('intval', array_column(db_all($pdo, "SELECT id FROM orders WHERE buyer_id IN ($bids) OR supplier_id IN ($sids)"), 'id'))) ?: '0';
        $pdo->exec("DELETE FROM reviews WHERE order_id IN ($oids)");
        $pdo->exec("DELETE FROM messages WHERE sender_id IN ($in) OR receiver_id IN ($in)");
        $pdo->exec("DELETE FROM comments WHERE user_id IN ($in) AND parent_id IS NOT NULL");
        $pdo->exec("DELETE FROM comments WHERE user_id IN ($in)");
        $pdo->exec("DELETE FROM invoices WHERE order_id IN ($oids)");
        $pdo->exec("DELETE FROM payments WHERE order_id IN ($oids)");
        $pdo->exec("DELETE FROM order_status_histories WHERE order_id IN ($oids)");
        $pdo->exec("DELETE FROM order_details WHERE order_id IN ($oids)");
        $pdo->exec("DELETE FROM orders WHERE id IN ($oids)");
        $pdo->exec("DELETE FROM quotation_items WHERE rfq_id IN ($rfqs)");
        $pdo->exec("DELETE FROM negotiation_histories WHERE rfq_id IN ($rfqs)");
        $pdo->exec("DELETE FROM quotations WHERE rfq_id IN ($rfqs) OR supplier_id IN ($sids)");
        $pdo->exec("DELETE FROM rfq_suppliers WHERE rfq_id IN ($rfqs) OR supplier_id IN ($sids)");
        $pdo->exec("DELETE FROM rfq_items WHERE rfq_id IN ($rfqs)");
        $pdo->exec("DELETE FROM rfqs WHERE buyer_id IN ($bids)");
        $pdo->exec("DELETE FROM cart_items WHERE cart_id IN (SELECT id FROM carts WHERE buyer_id IN ($bids))");
        $pdo->exec("DELETE FROM carts WHERE buyer_id IN ($bids)");
        $pdo->exec("DELETE FROM buyer_addresses WHERE buyer_id IN ($bids)");
        $pdo->exec("DELETE FROM seasonal_supplies WHERE supplier_id IN ($sids)");
        $pdo->exec("DELETE FROM products WHERE supplier_id IN ($sids)");
        $pdo->exec("UPDATE suppliers SET reviewed_by = NULL WHERE reviewed_by IN ($in)");
        $pdo->exec("UPDATE site_contents SET updated_by = NULL WHERE updated_by IN ($in)");
        $pdo->exec("UPDATE rfqs SET closed_by = NULL WHERE closed_by IN ($in)");
        $pdo->exec("UPDATE orders SET cancelled_by = NULL WHERE cancelled_by IN ($in)");
        $pdo->exec("UPDATE payments SET verified_by = NULL WHERE verified_by IN ($in)");
        $pdo->exec("UPDATE order_status_histories SET changed_by = NULL WHERE changed_by IN ($in)");
        $pdo->exec("DELETE FROM activity_logs WHERE user_id IN ($in)");
        $pdo->exec("DELETE FROM notifications WHERE user_id IN ($in)");
        $pdo->exec("DELETE FROM buyers WHERE id IN ($bids)");
        $pdo->exec("DELETE FROM suppliers WHERE id IN ($sids)");
        $pdo->exec("DELETE FROM users WHERE id IN ($in)");
        $users = [];
    }
    if ($cats) {
        rsort($cats);   // con trước cha
        foreach ($cats as $c) {
            $pdo->exec('DELETE FROM categories WHERE id = ' . (int)$c);
        }
        $cats = [];
    }
    foreach (array_unique(array_filter($files)) as $f) {
        upload_delete((string)$f);
    }
    $files = [];
};
register_shutdown_function($cleanup);

$GLOBALS['APP_CONFIG']['rfq'] = ['max_rounds' => 10, 'match_weights' => RFQ_DEFAULT_WEIGHTS];
$prov = 1;
$roleId = static fn(string $code): int => (int)db_one($pdo, 'SELECT id FROM roles WHERE code = ?', [$code]);
$newUser = static function (string $role, string $name) use ($pdo, $roleId, $tag, &$users): int {
    $uid = db_insert($pdo, 'INSERT INTO users (role_id, email, password_hash, full_name, phone) VALUES (?, ?, ?, ?, ?)',
        [$roleId($role), "$name.$tag@kiemthu.vuaso.test", password_hash('KiemThu#2026', PASSWORD_DEFAULT), 'Kiểm Thử ' . $name, '0912345678']);
    $users[] = $uid;
    return $uid;
};
$newBuyer = static function (string $name) use ($pdo, $newUser, $prov, $tag): array {
    $uid = $newUser('buyer', $name);
    $bid = db_insert($pdo, "INSERT INTO buyers (user_id, business_type, business_name, province_id, address_line, contact_name, contact_phone)
                            VALUES (?, 'restaurant', ?, ?, 'Số 1 đường Thử', 'Kiểm Thử', '0912345678')", [$uid, "Nhà hàng Thử $name $tag", $prov]);
    $aid = buyer_address_save($pdo, $uid, null, ['label' => 'Kho', 'receiver_name' => 'Người nhận', 'receiver_phone' => '0912345678',
                                                 'province_id' => $prov, 'address_line' => "Số 9 đường $name"]);
    return [$uid, $bid, $aid];
};
$newSupplier = static function (string $name, string $status = 'approved') use ($pdo, $newUser, $prov, $tag): array {
    $uid = $newUser('supplier', $name);
    $sid = db_insert($pdo, "INSERT INTO suppliers (user_id, business_name, slug, province_id, address_line, contact_name, contact_phone, approval_status)
                            VALUES (?, ?, ?, ?, 'Thôn Thử', 'Kiểm Thử', '0912345678', ?)", [$uid, "Trang trại $name $tag", "tt-$name-$tag", $prov, $status]);
    return [$uid, $sid];
};
$plus = static fn(int $d): string => (new DateTime(sprintf('%+d days', $d), new DateTimeZone('+07:00')))->format('Y-m-d');
$plusDT = static fn(int $d): string => (new DateTime(sprintf('%+d days', $d), new DateTimeZone('+07:00')))->format('Y-m-d H:i:s');
$logged = static fn(int $uid, string $action, int $entityId): bool => (int)db_one($pdo, 'SELECT COUNT(*) FROM activity_logs WHERE user_id = ? AND action = ? AND entity_id = ?', [$uid, $action, $entityId]) === 1;
$notified = static fn(int $uid, string $type): int => (int)db_one($pdo, 'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = ?', [$uid, $type]);
$visible = static fn(int $pid): bool => (int)db_one($pdo, 'SELECT COUNT(*) FROM products p JOIN suppliers s ON s.id = p.supplier_id JOIN users u ON u.id = s.user_id
    JOIN categories c ON c.id = p.category_id LEFT JOIN categories cp ON cp.id = c.parent_id WHERE p.id = ? AND ' . catalog_visible_sql(), [$pid]) === 1;

$A1 = $newUser('admin', 'ad1');
$A2 = $newUser('admin', 'ad2');
[$B1, $bid1, $addr1] = $newBuyer('b1');
[$S1, $sid1] = $newSupplier('s1');
[$S2, $sid2] = $newSupplier('s2', 'pending');
$root = (int)db_one($pdo, 'SELECT id FROM categories WHERE parent_id IS NULL AND is_active = 1 ORDER BY id LIMIT 1');
$cat = admin_category_save($pdo, $A1, null, ['name' => "Rau thử $tag", 'parent_id' => (string)$root, 'icon' => 'bi-basket2', 'sort_order' => '9', 'description' => '']);
$cats[] = $cat;
$newProduct = static fn(int $suid, string $name, array $over = []): int => supplier_product_save($pdo, $suid, null, array_merge([
    'name' => $name, 'category_id' => $cat, 'province_id' => $prov, 'description' => null, 'unit' => 'kg', 'base_price' => 15000.0,
    'stock_quantity' => 1000.0, 'min_order_qty' => 10.0, 'harvest_date' => null, 'quality_grade' => 'standard', 'quality_note' => null,
    'farming_standard' => 'vietgap'], $over));
$buy = static function (int $pid, string $qty, string $method = 'cod') use ($pdo, $B1, $bid1, $addr1): int {
    cart_add($pdo, $B1, $pid, $qty);
    $seen = [];
    foreach (cart_view($pdo, $bid1) as $g) {
        foreach ($g['lines'] as $l) {
            $seen[$l['item_id']] = qty_raw($l['qty']) . '|' . (int)round($l['quote']['total'] ?? 0);
        }
    }
    return order_place($pdo, $B1, $seen, $addr1, $method, [])[0];
};
$invOk = static fn(string $f): bool => array_filter(stock_invariants($pdo, $f), static fn(array $x): bool => $x[1] !== []) === [];
$O = static fn(int $id): array => db_row($pdo, 'SELECT * FROM orders WHERE id = ?', [$id]);
$P = static fn(int $id): array => db_row($pdo, 'SELECT * FROM products WHERE id = ?', [$id]);
[$B2, $bid2, $addr2] = $newBuyer('b2');
[$S3, $sid3] = $newSupplier('s3');
$buyAs = static function (int $uid, int $bid, int $addr, int $pid, string $qty) use ($pdo): int {
    cart_add($pdo, $uid, $pid, $qty);
    $seen = [];
    foreach (cart_view($pdo, $bid) as $g) {
        foreach ($g['lines'] as $l) {
            $seen[$l['item_id']] = qty_raw($l['qty']) . '|' . (int)round($l['quote']['total'] ?? 0);
        }
    }
    return order_place($pdo, $uid, $seen, $addr, 'cod', [])[0];
};
// Đơn đi trọn luồng thật của Giai đoạn 8: xác nhận → chuẩn bị → giao → hoàn thành (đã thu tiền COD)
$complete = static function (int $suid, int $oid) use ($pdo): void {
    order_confirm($pdo, $suid, $oid);
    order_advance($pdo, $suid, $oid, 'prepare');
    order_advance($pdo, $suid, $oid, 'ship');
    order_advance($pdo, $suid, $oid, 'complete', true);
};
$rating = static fn(int $sid): array => array_values(db_row($pdo, 'SELECT rating_avg, rating_count FROM suppliers WHERE id = ?', [$sid]));
$direct = static fn(int $sid): array => array_values(db_row($pdo, 'SELECT COALESCE(ROUND(AVG(r.rating), 1), 0.0) AS a, COUNT(r.id) AS n
    FROM reviews r JOIN orders o ON o.id = r.order_id WHERE o.supplier_id = ? AND r.is_hidden = 0', [$sid]));
$back = static fn(string $table, string $col, int $uid, int $sec): int => db_exec($pdo, "UPDATE $table SET created_at = created_at - INTERVAL ? SECOND WHERE $col = ?", [$sec, $uid]);

// Đơn hoàn thành lùi về $monthsAgo tháng trước (dữ liệu thử: đổi completed_at sau khi đi trọn luồng thật)
$shift = static function (int $oid, int $monthsAgo) use ($pdo): void {
    $d = (new DateTimeImmutable('first day of this month 10:00'))->modify(sprintf('%+d months', -$monthsAgo))->modify('+4 days')->format('Y-m-d H:i:s');
    db_exec($pdo, 'UPDATE orders SET completed_at = ? WHERE id = ?', [$d, $oid]);
};
$sumDirect = static fn(string $where, array $p): float => (float)db_one($pdo, "SELECT COALESCE(SUM(o.total_amount), 0) FROM orders o WHERE $where", $p);
$monthStart = static fn(int $n): string => (new DateTimeImmutable('first day of this month 00:00'))->modify(sprintf('%+d months', -($n - 1)))->format('Y-m-d H:i:s');

try {
    section('1. Tham số và tháng');
    check('months: 6, 12, 24 nhận; giá trị khác về 12', stats_months_param('6') === 6 && stats_months_param('24') === 24 && stats_months_param('7') === 12
        && stats_months_param('abc') === 12 && stats_months_param(null) === 12 && stats_months_param(['6']) === 12 && stats_months_param('-6') === 12);
    [$keys] = stats_month_keys(12);
    check('12 tháng liên tiếp, kết thúc ở tháng hiện tại', count($keys) === 12 && end($keys) === date('Y-m') && $keys[0] === (new DateTimeImmutable('first day of this month'))->modify('-11 months')->format('Y-m'));

    section('2. Dữ liệu thử: đơn ở mọi trạng thái');
    $PK = $newProduct($S1, "Cải thử $tag");
    $PT = $newProduct($S1, "Lúa thử $tag", ['unit' => 'tan', 'base_price' => 8000000.0, 'stock_quantity' => 100.0, 'min_order_qty' => 1.0]);
    $PO = $newProduct($S3, "Bí thử $tag");
    $complete = static function (int $suid, int $oid) use ($pdo): void {
        order_confirm($pdo, $suid, $oid);
        order_advance($pdo, $suid, $oid, 'prepare');
        order_advance($pdo, $suid, $oid, 'ship');
        order_advance($pdo, $suid, $oid, 'complete', true);
    };
    $oNow = $buy($PK, '10');          $complete($S1, $oNow);                   // tháng này
    $o2 = $buy($PK, '20');            $complete($S1, $o2); $shift($o2, 2);     // 2 tháng trước
    $oTan = $buy($PT, '2');           $complete($S1, $oTan); $shift($oTan, 5); // 2 tấn, 5 tháng trước
    $oOld = $buy($PK, '30');          $complete($S1, $oOld); $shift($oOld, 30);// ngoài 24 tháng
    $oCancel = $buy($PK, '40');       order_confirm($pdo, $S1, $oCancel); order_cancel($pdo, $S1, $oCancel, 'cancel', 'Hết xe');
    $oReject = $buy($PK, '50');       order_cancel($pdo, $S1, $oReject, 'reject', 'Không giao được');
    $oPending = $buy($PK, '60');
    $oShip = $buy($PK, '70');         order_confirm($pdo, $S1, $oShip); order_advance($pdo, $S1, $oShip, 'prepare'); order_advance($pdo, $S1, $oShip, 'ship');
    $oOther = $buy($PO, '15');        $complete($S3, $oOther);                 // nhà cung cấp khác, cùng Buyer
    $st = array_column(db_all($pdo, 'SELECT id, status FROM orders WHERE id IN (' . implode(',', [$oNow, $o2, $oTan, $oOld, $oCancel, $oReject, $oPending, $oShip, $oOther]) . ')'), 'status', 'id');
    check('Có đơn hoàn thành, đã hủy, bị từ chối, chờ xác nhận, đang giao', $st[$oNow] === 'completed' && $st[$oCancel] === 'cancelled' && $st[$oReject] === 'rejected'
        && $st[$oPending] === 'pending' && $st[$oShip] === 'shipping', json_encode($st));
    $amt = static fn(int $id): float => (float)db_one($pdo, 'SELECT total_amount FROM orders WHERE id = ?', [$id]);

    section('3. Nhà cung cấp (UC-S13): chỉ số của mình, chỉ đơn hoàn thành');
    foreach ([6, 12, 24] as $n) {
        $m = stats_monthly($pdo, 'supplier', $sid1, $n);
        $direct = $sumDirect("o.supplier_id = ? AND o.status = 'completed' AND o.completed_at >= ?", [$sid1, $monthStart($n)]);
        check("Tổng biểu đồ $n tháng = SUM trực tiếp (" . number_vn($direct) . ')', count($m) === $n && abs(array_sum(array_column($m, 'amount')) - $direct) < 0.01, (string)array_sum(array_column($m, 'amount')));
    }
    $m = array_column(stats_monthly($pdo, 'supplier', $sid1, 12), null, 'month');
    $k = static fn(int $ago): string => (new DateTimeImmutable('first day of this month'))->modify(sprintf('%+d months', -$ago))->format('Y-m');
    check('Đơn xếp đúng tháng hoàn thành (tháng này, 2 và 5 tháng trước)', abs($m[$k(0)]['amount'] - $amt($oNow)) < 0.01 && abs($m[$k(2)]['amount'] - $amt($o2)) < 0.01
        && abs($m[$k(5)]['amount'] - $amt($oTan)) < 0.01 && $m[$k(1)]['amount'] == 0 && $m[$k(0)]['orders'] === 1);
    check('Đơn đã hủy, bị từ chối, chờ, đang giao không vào doanh thu', abs(array_sum(array_column($m, 'amount')) - ($amt($oNow) + $amt($o2) + $amt($oTan))) < 0.01);
    $t = stats_totals($pdo, 'supplier', $sid1);
    check('Tổng từ trước tới nay = SUM trực tiếp (gồm đơn 30 tháng trước); đếm đơn = COUNT', abs($t['amount'] - $sumDirect("o.supplier_id = ? AND o.status = 'completed'", [$sid1])) < 0.01
        && $t['amount'] > array_sum(array_column($m, 'amount')) && $t['completed'] === 4 && $t['orders'] === (int)db_one($pdo, 'SELECT COUNT(*) FROM orders WHERE supplier_id = ?', [$sid1]));
    check('Không lẫn đơn của nhà cung cấp khác', abs(stats_totals($pdo, 'supplier', $sid3)['amount'] - $amt($oOther)) < 0.01
        && !in_array("Bí thử $tag", array_column(stats_top_products($pdo, 'supplier', $sid1), 'name'), true));
    $q = array_column(stats_quantity($pdo, 'supplier', $sid1), 'qty', 'unit');
    $qDirect = (float)db_one($pdo, "SELECT SUM(d.quantity * IF(d.unit = 'tan', 1000, 1)) FROM order_details d JOIN orders o ON o.id = d.order_id WHERE o.supplier_id = ? AND o.status = 'completed'", [$sid1]);
    check('Sản lượng: tấn quy đổi kg (10 + 20 + 30 kg + 2 tấn = 2.060 kg), khớp SUM trực tiếp', array_keys($q) === ['kg'] && abs($q['kg'] - 2060) < 0.001 && abs($qDirect - 2060) < 0.001, json_encode($q));
    $top = stats_top_products($pdo, 'supplier', $sid1);
    check('Nông sản bán chạy xếp theo thành tiền, gộp các đơn, đơn vị kg', count($top) === 2 && $top[0]['name'] === "Lúa thử $tag" && $top[0]['unit'] === 'kg' && abs((float)$top[0]['qty'] - 2000) < 0.001
        && abs((float)$top[1]['qty'] - 60) < 0.001 && (int)$top[1]['orders'] === 3, json_encode($top, JSON_UNESCAPED_UNICODE));
    $sc = stats_status_counts($pdo, 'supplier', $sid1);
    check('Số đơn theo trạng thái = GROUP BY trực tiếp', $sc['completed'] === 4 && $sc['cancelled'] === 1 && $sc['rejected'] === 1 && $sc['pending'] === 1 && $sc['shipping'] === 1 && array_sum($sc) === $t['orders']);

    section('4. Buyer (UC-B15): chỉ số của mình');
    $tb = stats_totals($pdo, 'buyer', $bid1);
    check('Chi tiêu = SUM đơn hoàn thành của Buyer (hai nhà cung cấp)', abs($tb['amount'] - $sumDirect("o.buyer_id = ? AND o.status = 'completed'", [$bid1])) < 0.01
        && abs($tb['amount'] - ($amt($oNow) + $amt($o2) + $amt($oTan) + $amt($oOld) + $amt($oOther))) < 0.01);
    $mb = stats_monthly($pdo, 'buyer', $bid1, 12);
    check('Chi tiêu 12 tháng = SUM trực tiếp', abs(array_sum(array_column($mb, 'amount')) - $sumDirect("o.buyer_id = ? AND o.status = 'completed' AND o.completed_at >= ?", [$bid1, $monthStart(12)])) < 0.01);
    // $B2 tạo ở đầu test, chưa có đơn nào
    check('Buyer khác: mọi số bằng 0', stats_totals($pdo, 'buyer', $bid2) === ['orders' => 0, 'completed' => 0, 'amount' => 0.0]
        && array_sum(array_column(stats_monthly($pdo, 'buyer', $bid2, 24), 'amount')) == 0 && stats_top_suppliers($pdo, 'buyer', $bid2) === []);
    $ts = stats_top_suppliers($pdo, 'buyer', $bid1);
    check('Nhà cung cấp mua thường xuyên: xếp theo số đơn hoàn thành', count($ts) === 2 && (int)$ts[0]['orders'] === 4 && (int)$ts[1]['orders'] === 1);
    // Buyer 2: hai đơn nhỏ của S1, một đơn lớn của S3 → theo số đơn S1 đứng đầu dù S3 nhiều tiền hơn
    foreach ([[$S1, $PK, '10'], [$S1, $PK, '10'], [$S3, $PO, '200']] as [$su, $pp, $qq]) {
        $complete($su, $buyAs($B2, $bid2, $addr2, $pp, $qq));
    }
    $ts2 = stats_top_suppliers($pdo, 'buyer', $bid2);
    check('Xếp theo số đơn chứ không theo giá trị (2 đơn nhỏ đứng trên 1 đơn lớn)', count($ts2) === 2 && (int)$ts2[0]['orders'] === 2
        && (float)$ts2[0]['amount'] < (float)$ts2[1]['amount'], json_encode($ts2, JSON_UNESCAPED_UNICODE));

    section('5. Admin (UC-A14): toàn sàn');
    foreach ([12, 24] as $n) {
        $ma = stats_monthly($pdo, 'admin', 0, $n);
        $direct = $sumDirect("o.status = 'completed' AND o.completed_at >= ?", [$monthStart($n)]);
        check("Giá trị giao dịch $n tháng toàn sàn = SUM trực tiếp", abs(array_sum(array_column($ma, 'amount')) - $direct) < 0.01, array_sum(array_column($ma, 'amount')) . " / $direct");
    }
    $ta = stats_totals($pdo, 'admin', 0);
    check('Tổng toàn sàn = SUM trực tiếp; số đơn = COUNT(*)', abs($ta['amount'] - $sumDirect("o.status = 'completed'", [])) < 0.01 && $ta['orders'] === (int)db_one($pdo, 'SELECT COUNT(*) FROM orders'));
    $sa = stats_status_counts($pdo, 'admin', 0);
    $direct = array_column(db_all($pdo, 'SELECT status, COUNT(*) AS n FROM orders GROUP BY status'), 'n', 'status');
    check('Số đơn theo trạng thái toàn sàn = GROUP BY trực tiếp', array_filter($sa) == array_map('intval', $direct));
    $topCats = stats_top_categories($pdo, 100);
    check('Danh mục phổ biến: tổng thành tiền = SUM dòng đơn hoàn thành có danh mục', abs(array_sum(array_column($topCats, 'amount'))
        - (float)db_one($pdo, "SELECT SUM(d.line_total) FROM order_details d JOIN orders o ON o.id = d.order_id WHERE o.status = 'completed' AND d.category_id IS NOT NULL")) < 0.01);
    $tsa = stats_top_suppliers($pdo, 'admin', 0, 1000);
    check('Top nhà cung cấp: tổng = SUM toàn sàn', abs(array_sum(array_column($tsa, 'amount')) - $ta['amount']) < 0.01);
    $am = array_map('floatval', array_column($tsa, 'amount'));
    $sorted = $am;
    rsort($sorted);
    check('Top nhà cung cấp: thứ tự giảm dần theo giá trị', $am === $sorted);

    section('6. Dữ liệu biểu đồ');
    $json = json_decode(stats_chart_json(stats_monthly($pdo, 'supplier', $sid1, 6), 'Doanh thu <b>'), true);
    check('JSON biểu đồ: 6 nhãn mm/yyyy, số liệu là số, khớp tổng', count($json['labels']) === 6 && preg_match('#^\d{2}/\d{4}$#', $json['labels'][5]) === 1
        && abs(array_sum($json['series'][0]['data']) - array_sum(array_column(stats_monthly($pdo, 'supplier', $sid1, 6), 'amount'))) < 0.01);
    check('Chuỗi JSON không chứa < > thô (JSON_HEX_TAG), an toàn khi in vào thuộc tính', !str_contains(stats_chart_json([], 'a<b>'), '<'));
} catch (Throwable $e) {
    $at = array_values(array_filter($e->getTrace(), static fn(array $f): bool => ($f['file'] ?? '') === __FILE__))[0]['line'] ?? 0;
    check('Không có lỗi ngoài dự kiến', false, get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . " (test dòng $at)");
}

$cleanup();
echo PHP_EOL . "Kết quả: $pass PASS, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
