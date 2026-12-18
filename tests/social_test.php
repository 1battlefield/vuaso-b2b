<?php
/**
 * Kiểm thử Giai đoạn 10 (thông báo, hỏi đáp, nhắn tin, đánh giá: UC-C10, C11, C12, B14, A11, A12) trên database thật,
 * gọi thẳng các hàm trong includes/social.php.
 *
 * Dùng (sau khi import database.sql, init.sql, seed.sql):
 *   php tests/social_test.php <dsn> <user> <pass>
 *   XAMPP: C:\xampp\php\php.exe tests\social_test.php "mysql:host=127.0.0.1;port=3307;dbname=agri_b2b;charset=utf8mb4" root ""
 *
 * Script tạo Admin, Buyer, Supplier thử (email đuôi @kiemthu.vuaso.test), danh mục, nông sản, đơn, bình luận, tin nhắn, đánh giá
 * của họ và xóa toàn bộ khi chạy xong.
 * Phần song song gọi lại chính file này với --child=... Không chạy trên database của website đã triển khai.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
if ($argc < 4) {
    fwrite(STDERR, "Cách dùng: php tests/social_test.php <dsn> <user> <pass>\n");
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

// ------------------------------------------------------------------ tiến trình con: một request song song, phiên riêng
if (isset($argv[4]) && str_starts_with($argv[4], '--child=')) {
    $mode = substr($argv[4], 8);
    $a = json_decode($argv[5], true);
    while (microtime(true) < (float)$argv[6]) {
        usleep(300);
    }
    try {
        if ($mode === 'review') {
            review_create($pdo, $a['uid'], $a['oid'], (string)$a['rating'], 'Đánh giá song song');
        } elseif ($mode === 'hide') {
            admin_review_set_hidden($pdo, $a['admin'], $a['rid'], true, 'Ẩn song song');
        }
        echo 'ok';
    } catch (BizError $e) {
        echo 'biz:' . $e->getMessage();
    } catch (Throwable $e) {
        echo 'err:' . $e->getMessage();
    }
    exit(0);
}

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
$tag = 'so' . bin2hex(random_bytes(3));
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
$spawn = static function (array $jobs) use ($dsn, $dbUser, $dbPass): array {
    $start = microtime(true) + 1.5;
    $procs = [];
    foreach ($jobs as $i => [$mode, $arg]) {
        $p = proc_open([PHP_BINARY, __FILE__, $dsn, $dbUser, $dbPass, "--child=$mode", json_encode($arg), sprintf('%.4f', $start)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $procs[$i] = [$p, $pipes];
    }
    $out = [];
    foreach ($procs as $i => [$p, $pipes]) {
        $out[$i] = trim(stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]));
        proc_close($p);
    }
    return $out;
};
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

try {
    $PX = $newProduct($S1, "Cải thử $tag");
    $PY = $newProduct($S3, "Bí thử $tag");

    // ------------------------------------------------------------------ 1. UC-C10 thông báo
    section('1. Thông báo (UC-C10)');
    $before = notif_unread($pdo, $B1);
    notify($pdo, $B1, 'test', 'Thông báo 1', '', 'buyer/orders.php?id=1');
    notify($pdo, $B1, 'test', 'Thông báo 2', '<script>alert(1)</script>', 'https://evil.example/');
    notify($pdo, $B2, 'test', 'Thông báo của B2', '', '');
    $mine = notif_list($pdo, $B1, 1)['rows'];
    $other = (int)db_one($pdo, 'SELECT id FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$B2]);
    check('Đếm chưa đọc chỉ của chính người dùng', notif_unread($pdo, $B1) === $before + 2 && notif_unread($pdo, $B2) === 1);
    check('Danh sách chỉ có thông báo của chính người dùng, mới nhất trước', array_unique(array_column(db_all($pdo, 'SELECT user_id FROM notifications WHERE id IN (' . implode(',', array_map('intval', array_column($mine, 'id'))) . ')'), 'user_id')) == [$B1]
        && $mine[0]['title'] === 'Thông báo 2');
    $err = biz(fn() => notif_mark_read($pdo, $B1, $other));
    check('Đánh dấu thông báo của người khác: báo không tìm thấy, không đổi', $err !== '' && notif_unread($pdo, $B2) === 1, $err);
    $n = notif_mark_read($pdo, $B1, (int)$mine[0]['id']);
    check('Đánh dấu một thông báo đã đọc', notif_unread($pdo, $B1) === $before + 1 && (int)db_one($pdo, 'SELECT is_read FROM notifications WHERE id = ?', [(int)$mine[0]['id']]) === 1);
    check('Link ngoài website bị thay bằng trang thông báo (safe_next)', notif_target($n['link']) === 'account/notifications.php');
    check('Link nội bộ giữ nguyên; //, javascript:, \\\\, .. bị bỏ', notif_target('buyer/orders.php?id=1') === 'buyer/orders.php?id=1'
        && notif_target('//evil.example/x.php') === 'account/notifications.php' && notif_target('javascript:alert(1)') === 'account/notifications.php'
        && notif_target('\\\\evil\\x.php') === 'account/notifications.php' && notif_target('../x.php') === 'account/notifications.php' && notif_target(null) === 'account/notifications.php');
    notif_mark_read($pdo, $B1, null);
    check('Đánh dấu tất cả đã đọc: về 0, không đụng thông báo người khác', notif_unread($pdo, $B1) === 0 && notif_unread($pdo, $B2) === 1);

    // ------------------------------------------------------------------ 2. UC-C11 hỏi đáp (BR33)
    section('2. Hỏi đáp trên nông sản (UC-C11, BR33)');
    $q1 = comment_post($pdo, $B1, $PX, "  Có giao Hà Nội không?\r\n<script>alert(1)</script>  ");
    $row = db_row($pdo, 'SELECT * FROM comments WHERE id = ?', [$q1]);
    check('Buyer hỏi: lưu câu hỏi gốc, cắt khoảng trắng, giữ nguyên chữ (escape khi in)', $row['parent_id'] === null && $row['content'] === "Có giao Hà Nội không?\n<script>alert(1)</script>");
    check('Thông báo nhà cung cấp chủ nông sản (comment_new), ghi nhật ký comment.create', $notified($S1, 'comment_new') === 1 && $logged($B1, 'comment.create', $q1));
    check('Câu hỏi hiện ở trang nông sản', in_array($q1, array_map('intval', array_column(product_comments($pdo, $PX), 'id')), true));
    $err = biz(fn() => comment_post($pdo, $S1, $PX, 'Supplier tự hỏi'));
    check('Nhà cung cấp không đặt câu hỏi gốc', $err !== '', $err);
    $err = biz(fn() => comment_post($pdo, $A1, $PX, 'Admin hỏi'));
    check('Admin không viết bình luận', $err !== '', $err);
    $err = biz(fn() => comment_post($pdo, $S3, $PX, 'Trả lời hộ', $q1));
    check('Nhà cung cấp khác không trả lời câu hỏi trên nông sản không phải của mình', $err !== '', $err);
    $err = biz(fn() => comment_post($pdo, $B2, $PX, 'Buyer trả lời', $q1));
    check('Buyer không trả lời câu hỏi', $err !== '', $err);
    $r1 = comment_post($pdo, $S1, $PX, 'Có, giao trong 2 ngày.', $q1);
    check('Chủ nông sản trả lời; người hỏi được thông báo (comment_reply); nhật ký comment.reply',
        (int)db_one($pdo, 'SELECT parent_id FROM comments WHERE id = ?', [$r1]) === $q1 && $notified($B1, 'comment_reply') === 1 && $logged($S1, 'comment.reply', $r1));
    $back('comments', 'user_id', $S1, 60);
    $err = biz(fn() => comment_post($pdo, $S1, $PX, 'Trả lời câu trả lời', $r1));
    check('Không trả lời vào một câu trả lời (chỉ hai cấp)', $err !== '', $err);
    $err = biz(fn() => comment_post($pdo, $S3, $PY, 'Câu hỏi nông sản khác', $q1));
    check('parent_id thuộc nông sản khác bị từ chối', $err !== '', $err);
    $err = biz(fn() => comment_post($pdo, $B1, $PX, 'Hỏi tiếp ngay'));
    check('Chống gửi liên tục: câu hỏi thứ hai trong 20 giây bị chặn', str_contains($err, 'vừa gửi'), $err);
    $back('comments', 'user_id', $B1, 30);
    $err = biz(fn() => comment_post($pdo, $B1, $PX, str_repeat('a', COMMENT_MAX + 1)));
    check('Quá 1.000 ký tự bị từ chối; rỗng / toàn khoảng trắng bị từ chối', $err !== '' && biz(fn() => comment_post($pdo, $B1, $PX, "  \n ")) !== '', $err);
    $ok = comment_post($pdo, $B1, $PX, str_repeat('á', COMMENT_MAX));
    check('Đúng 1.000 ký tự tiếng Việt vẫn nhận (đếm theo ký tự, không theo byte)', $ok > 0);
    for ($i = 0; $i < COMMENT_RATE[1] - 2; $i++) {
        $back('comments', 'user_id', $B1, 30);
        comment_post($pdo, $B1, $PY, "Câu hỏi số $i");
    }
    $back('comments', 'user_id', $B1, 30);
    $err = biz(fn() => comment_post($pdo, $B1, $PY, 'Câu hỏi thứ 11 trong giờ'));
    check('Chống gửi liên tục: tối đa 10 câu trong 1 giờ', $err !== '' && (int)db_one($pdo, 'SELECT COUNT(*) FROM comments WHERE user_id = ?', [$B1]) === COMMENT_RATE[1], $err);
    $back('comments', 'user_id', $B1, 3600);
    db_exec($pdo, "UPDATE products SET is_hidden = 1 WHERE id = ?", [$PY]);
    $err = biz(fn() => comment_post($pdo, $B2, $PY, 'Hỏi nông sản bị ẩn'));
    check('Nông sản không hiện công khai: không hỏi được', $err !== '', $err);
    db_exec($pdo, "UPDATE products SET is_hidden = 0 WHERE id = ?", [$PY]);
    $err = biz(fn() => comment_post($pdo, $B2, 999999999, 'Hỏi nông sản không có'));
    check('Nông sản không tồn tại: không hỏi được', $err !== '', $err);

    // ------------------------------------------------------------------ 3. UC-A11 quản lý bình luận
    section('3. Admin ẩn / xóa bình luận (UC-A11)');
    $err = biz(fn() => admin_comment_action($pdo, $B2, $q1, 'hide', 'Spam'));
    check('Người không phải Admin không ẩn được', $err !== '' && (int)db_one($pdo, 'SELECT is_hidden FROM comments WHERE id = ?', [$q1]) === 0, $err);
    $err = biz(fn() => admin_comment_action($pdo, $A1, $q1, 'hide', '   '));
    check('Thiếu lý do: báo lỗi, không ẩn', $err !== '' && (int)db_one($pdo, 'SELECT is_hidden FROM comments WHERE id = ?', [$q1]) === 0, $err);
    admin_comment_action($pdo, $A1, $q1, 'hide', 'Nội dung không phù hợp');
    $ids = array_map('intval', array_column(product_comments($pdo, $PX), 'id'));
    check('Ẩn câu hỏi: rời trang nông sản (cùng trả lời); nhật ký comment.hide', !in_array($q1, $ids, true) && $logged($A1, 'comment.hide', $q1));
    $err = biz(fn() => admin_comment_action($pdo, $A1, $q1, 'hide', 'Lần nữa'));
    check('Ẩn hai lần: báo đã ẩn', $err !== '', $err);
    $err = biz(fn() => comment_post($pdo, $S1, $PX, 'Trả lời câu bị ẩn', $q1));
    check('Không trả lời được câu hỏi đang bị ẩn', $err !== '', $err);
    admin_comment_action($pdo, $A1, $q1, 'unhide', 'Đã xem lại');
    check('Hiện lại: câu hỏi và trả lời về trang nông sản; nhật ký comment.unhide', in_array($q1, array_map('intval', array_column(product_comments($pdo, $PX), 'id')), true)
        && count(array_values(array_filter(product_comments($pdo, $PX), static fn($c): bool => (int)$c['id'] === $q1))[0]['replies']) === 1 && $logged($A1, 'comment.unhide', $q1));
    admin_comment_action($pdo, $A1, $q1, 'delete', 'Vi phạm');
    check('Xóa câu hỏi: xóa cả câu trả lời; nhật ký comment.delete', db_one($pdo, 'SELECT COUNT(*) FROM comments WHERE id IN (?, ?)', [$q1, $r1]) == 0 && $logged($A1, 'comment.delete', $q1));
    check('Tìm bình luận theo nội dung (ký tự % _ được escape)', admin_comments($pdo, '', "Câu hỏi số 1", 1)['total'] >= 1 && admin_comments($pdo, '', '%_%_%_zz', 1)['total'] === 0);

    // ------------------------------------------------------------------ 4. UC-C12 nhắn tin
    section('4. Nhắn tin Buyer – Supplier (UC-C12)');
    $meB1 = social_user($pdo, $B1);
    $meS1 = social_user($pdo, $S1);
    $m1 = message_send($pdo, $B1, $S1, "Chào anh,\nem cần 500 kg. <b>gấp</b>");
    check('Buyer nhắn nhà cung cấp đang hiện công khai', $m1 > 0 && db_one($pdo, 'SELECT content FROM messages WHERE id = ?', [$m1]) === "Chào anh,\nem cần 500 kg. <b>gấp</b>");
    $err = biz(fn() => message_send($pdo, $S3, $B2, 'Chào hàng'));
    check('Nhà cung cấp không nhắn chào hàng tới Buyer chưa từng giao dịch', $err !== '' && message_peer($pdo, social_user($pdo, $S3), $B2) === null, $err);
    $err = biz(fn() => message_send($pdo, $B1, $B2, 'Buyer nhắn Buyer'));
    check('Buyer nhắn Buyer: không có cặp', $err !== '' && message_peer($pdo, $meB1, $B2) === null, $err);
    check('Nhắn chính mình / Admin / nhà cung cấp chưa duyệt: không có cặp', message_peer($pdo, $meB1, $B1) === null && message_peer($pdo, $meB1, $A1) === null && message_peer($pdo, $meB1, $S2) === null);
    $err = biz(fn() => message_send($pdo, $S2, $B1, 'Nhà cung cấp chờ duyệt'));
    check('Nhà cung cấp chưa duyệt không gửi được (BR02)', $err !== '', $err);
    $err = biz(fn() => message_send($pdo, $B1, $S1, 'Gửi liền'));
    check('Chống gửi liên tục: tin thứ hai trong 2 giây bị chặn', str_contains($err, 'vừa gửi'), $err);
    $back('messages', 'sender_id', $B1, 5);
    $m2 = message_send($pdo, $S1, $B1, 'Dạ được ạ');
    check('Nhà cung cấp trả lời Buyer đã nhắn mình', $m2 > $m1);
    check('Hai người trong cặp đọc được cùng hội thoại', array_column(message_thread($pdo, $B1, $S1), 'id') == [$m1, $m2] && array_column(message_thread($pdo, $S1, $B1), 'id') == [$m1, $m2]);
    check('Người ngoài cặp (nhà cung cấp khác, Buyer khác) không có quyền mở: message_peer = null (trang trả 404)',
        message_peer($pdo, social_user($pdo, $S3), $B1) === null && message_peer($pdo, social_user($pdo, $B2), $B1) === null);
    check('Hội thoại của người khác không lọt vào thread của mình', message_thread($pdo, $B2, $S1) === [] && message_thread($pdo, $S3, $B1) === []);
    $back('messages', 'sender_id', $S1, 5);
    $m3 = message_send($pdo, $S1, $B1, 'Tin mới');
    check('Tải tin mới theo id: chỉ tin có id lớn hơn tin cuối', array_column(message_thread($pdo, $B1, $S1, $m2), 'id') == [$m3] && message_thread($pdo, $B1, $S1, $m3) === []);
    check('Chưa đọc: chỉ đếm tin người khác gửi cho mình', message_unread($pdo, $B1) === 2 && message_unread($pdo, $S1) === 1);
    message_mark_read($pdo, $B1, $S1, $m2);
    check('Đánh dấu đã đọc đến id: chỉ tin tới id đó, chỉ tin gửi cho mình', message_unread($pdo, $B1) === 1 && message_unread($pdo, $S1) === 1);
    $conv = message_conversations($pdo, $B1);
    check('Danh sách hội thoại: một dòng mỗi người, tin cuối, số chưa đọc', count($conv) === 1 && (int)$conv[0]['peer_id'] === $S1 && (int)$conv[0]['last_id'] === $m3 && (int)$conv[0]['unread'] === 1);
    $back('messages', 'sender_id', $B1, 5);
    $err = biz(fn() => message_send($pdo, $B1, $S1, str_repeat('x', MESSAGE_MAX + 1)));
    check('Tin quá 2.000 ký tự bị từ chối', $err !== '', $err);
    db_exec($pdo, "UPDATE users SET status = 'locked' WHERE id = ?", [$S1]);
    $err = biz(fn() => message_send($pdo, $B1, $S1, 'Gửi tới tài khoản bị khóa'));
    $peer = message_peer($pdo, $meB1, $S1);
    check('Bên kia bị khóa: vẫn xem lịch sử, không gửi được', $err !== '' && $peer !== null && $peer['can_send'] === false, $err);
    $err = biz(fn() => message_send($pdo, $S1, $B1, 'Người bị khóa gửi'));
    check('Người gửi bị khóa không gửi được (BR03)', $err !== '', $err);
    db_exec($pdo, "UPDATE users SET status = 'active' WHERE id = ?", [$S1]);
    $oS3 = $buyAs($B2, $bid2, $addr2, $PY, '10');
    check('Có đơn với Buyer thì nhà cung cấp nhắn được Buyer đó', message_peer($pdo, social_user($pdo, $S3), $B2) !== null);

    // ------------------------------------------------------------------ 5. UC-B14 đánh giá (BR31, BR32)
    section('5. Đánh giá nhà cung cấp (UC-B14, BR31, BR32)');
    $o1 = $buyAs($B1, $bid1, $addr1, $PX, '10');
    $err = biz(fn() => review_create($pdo, $B1, $o1, '5', ''));
    check('Đơn chưa hoàn thành: không đánh giá được', $err !== '', $err);
    $complete($S1, $o1);
    foreach (['0', '6', '3.5', 'abc', '', ' 5 x'] as $bad) {
        if (biz(fn() => review_create($pdo, $B1, $o1, $bad, '')) === '') {
            check("Số sao '$bad' bị từ chối", false);
        }
    }
    check('Số sao ngoài 1–5, số lẻ, chữ đều bị từ chối', (int)db_one($pdo, 'SELECT COUNT(*) FROM reviews WHERE order_id = ?', [$o1]) === 0);
    $err = biz(fn() => review_create($pdo, $B1, $o1, '4', str_repeat('n', REVIEW_COMMENT_MAX + 1)));
    check('Nhận xét quá 1.000 ký tự bị từ chối', $err !== '', $err);
    $err = biz(fn() => review_create($pdo, $B2, $o1, '1', 'Đánh giá hộ'));
    check('Buyer khác không đánh giá đơn không phải của mình', $err !== '' && (int)db_one($pdo, 'SELECT COUNT(*) FROM reviews WHERE order_id = ?', [$o1]) === 0, $err);
    $err = biz(fn() => review_create($pdo, $S1, $o1, '5', 'Tự khen'));
    check('Nhà cung cấp không tự đánh giá', $err !== '', $err);
    $rv1 = review_create($pdo, $B1, $o1, '5', '<img src=x onerror=alert(1)>Hàng tươi');
    check('Đánh giá đơn hoàn thành: lưu, điểm 5.0 (1); thông báo review_new; nhật ký review.create',
        $rating($sid1) == ['5.0', 1] && $notified($S1, 'review_new') === 1 && $logged($B1, 'review.create', $rv1));
    $err = biz(fn() => review_create($pdo, $B1, $o1, '1', 'Chấm lại'));
    check('Chấm lại lần hai: bị từ chối, điểm không đổi', $err !== '' && $rating($sid1) == ['5.0', 1] && (int)db_one($pdo, 'SELECT rating FROM reviews WHERE order_id = ?', [$o1]) === 5, $err);
    $o2 = $buyAs($B1, $bid1, $addr1, $PX, '10');
    $complete($S1, $o2);
    $o3 = $buyAs($B1, $bid1, $addr1, $PX, '10');
    $complete($S1, $o3);
    $res = $spawn([['review', ['uid' => $B1, 'oid' => $o2, 'rating' => 2]], ['review', ['uid' => $B1, 'oid' => $o2, 'rating' => 1]]]);
    check('Hai lần gửi song song cùng đơn: đúng một lần thành công', count(array_filter($res, static fn($r): bool => $r === 'ok')) === 1
        && (int)db_one($pdo, 'SELECT COUNT(*) FROM reviews WHERE order_id = ?', [$o2]) === 1, implode(' | ', $res));
    $s2 = (int)db_one($pdo, 'SELECT rating FROM reviews WHERE order_id = ?', [$o2]);
    $rv3 = review_create($pdo, $B1, $o3, '4', '');
    $exp = number_format(round((5 + $s2 + 4) / 3, 1), 1, '.', '');
    check("Điểm trung bình = ROUND(AVG, 1) = $exp, đếm 3; khớp tính trực tiếp", $rating($sid1) == [$exp, 3] && $rating($sid1) == $direct($sid1), json_encode($rating($sid1)));
    check('Nhận xét rỗng lưu NULL', db_one($pdo, 'SELECT comment FROM reviews WHERE id = ?', [$rv3]) === null);

    // ------------------------------------------------------------------ 6. UC-A12 ẩn / hiện đánh giá
    section('6. Admin ẩn / hiện đánh giá (UC-A12, BR32)');
    $err = biz(fn() => admin_review_set_hidden($pdo, $S1, $rv1, true, 'Tự ẩn'));
    check('Người không phải Admin không ẩn được', $err !== '' && $rating($sid1) == [$exp, 3], $err);
    $err = biz(fn() => admin_review_set_hidden($pdo, $A1, $rv1, true, ''));
    check('Thiếu lý do: báo lỗi, không ẩn', $err !== '', $err);
    admin_review_set_hidden($pdo, $A1, $rv1, true, 'Nội dung có mã độc');
    $exp2 = number_format(round(($s2 + 4) / 2, 1), 1, '.', '');
    check("Ẩn đánh giá 5 sao: điểm còn $exp2 (2), khớp tính trực tiếp; lưu lý do; nhật ký review.hide",
        $rating($sid1) == [$exp2, 2] && $rating($sid1) == $direct($sid1) && db_one($pdo, 'SELECT hidden_reason FROM reviews WHERE id = ?', [$rv1]) === 'Nội dung có mã độc' && $logged($A1, 'review.hide', $rv1), json_encode($rating($sid1)));
    check('Đánh giá bị ẩn không hiện ở hồ sơ công khai và trang của nhà cung cấp', !in_array($rv1, array_map('intval', array_column(supplier_reviews($pdo, $sid1)['items'], 'id')), true)
        && !in_array($rv1, array_map('intval', array_column(reviews_list($pdo, 'supplier', $sid1, '', 1)['rows'], 'id')), true));
    check('Buyer vẫn thấy đánh giá của mình (đánh dấu đã ẩn)', in_array($rv1, array_map('intval', array_column(reviews_list($pdo, 'buyer', $bid1, '', 1)['rows'], 'id')), true));
    $err = biz(fn() => admin_review_set_hidden($pdo, $A1, $rv1, true, 'Lần nữa'));
    check('Ẩn hai lần: báo đã ẩn, điểm không đổi', $err !== '' && $rating($sid1) == [$exp2, 2], $err);
    admin_review_set_hidden($pdo, $A1, $rv1, false, 'Đã xác minh');
    check('Hiện lại: điểm về như trước; hidden_reason xóa; nhật ký review.unhide', $rating($sid1) == [$exp, 3] && db_one($pdo, 'SELECT hidden_reason FROM reviews WHERE id = ?', [$rv1]) === null && $logged($A1, 'review.unhide', $rv1));
    $ids = array_map('intval', array_column(db_all($pdo, 'SELECT r.id FROM reviews r JOIN orders o ON o.id = r.order_id WHERE o.supplier_id = ?', [$sid1]), 'id'));
    $res = $spawn(array_map(static fn(int $rid): array => ['hide', ['admin' => $A1, 'rid' => $rid]], $ids));
    check('Ẩn song song mọi đánh giá: điểm 0.0 (0), khớp tính trực tiếp (không mất cập nhật)', $rating($sid1) == ['0.0', 0] && $rating($sid1) == $direct($sid1), implode(' | ', $res) . ' ' . json_encode($rating($sid1)));
    foreach ($ids as $rid) {
        admin_review_set_hidden($pdo, $A1, $rid, false, 'Mở lại');
    }

    // ------------------------------------------------------------------ 7. Điểm gợi ý RFQ dùng đúng điểm đánh giá
    section('7. S_dg của gợi ý RFQ (mục 8.7) dùng rating_avg / rating_count');
    $line = ['category_id' => $cat, 'unit' => 'kg', 'quantity' => 10.0, 'target_price' => null, 'product_name' => "Cải thử $tag",
             'required_quality' => null, 'required_farming_standard' => null];
    $sug = static function () use ($pdo, $line, $plus, $prov, $sid1): ?array {
        foreach (rfq_suggest($pdo, ['needed_by' => $plus(7), 'province_id' => $prov, 'items' => [$line]], null) as $c) {
            if ((int)$c['supplier_id'] === $sid1) {
                return $c;
            }
        }
        return null;
    };
    $c = $sug();
    check('Có điểm đánh giá: S_dg = rating_avg / 5', $c !== null && abs($c['lines'][0]['criteria']['dg'] - (float)$exp / 5) < 1e-9, json_encode($c['lines'][0]['criteria'] ?? null));
    foreach ($ids as $rid) {
        admin_review_set_hidden($pdo, $A1, $rid, true, 'Ẩn để thử điểm');
    }
    $c = $sug();
    check('Ẩn hết đánh giá: chưa có đánh giá, S_dg = 0,6 (tính như 3 sao)', $c !== null && abs($c['lines'][0]['criteria']['dg'] - 0.6) < 1e-9, json_encode($c['lines'][0]['criteria'] ?? null));

    // ------------------------------------------------------------------ 8. Nhãn nhật ký
    section('8. Nhãn nhật ký');
    $unlabeled = array_diff(array_column(db_all($pdo, "SELECT DISTINCT action FROM activity_logs WHERE user_id IN (" . implode(',', array_map('intval', $users)) . ") AND (action LIKE 'comment.%' OR action LIKE 'review.%')"), 'action'), array_keys(ACTIVITY_LABELS));
    check('Mọi hành động của Giai đoạn 10 đã ghi đều có nhãn tiếng Việt', $unlabeled === [], implode(', ', $unlabeled));
} catch (Throwable $e) {
    $at = array_values(array_filter($e->getTrace(), static fn(array $f): bool => ($f['file'] ?? '') === __FILE__))[0]['line'] ?? 0;
    check('Không có lỗi ngoài dự kiến', false, get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . " (test dòng $at)");
}

$cleanup();
echo PHP_EOL . "Kết quả: $pass PASS, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
