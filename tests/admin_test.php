<?php
/**
 * Kiểm thử Giai đoạn 9 (chức năng Admin) trên database thật, gọi thẳng các hàm trong includes/admin.php và các hàm
 * hủy đơn / đối soát của Giai đoạn 8 với vai trò admin.
 *
 * Dùng (sau khi import database.sql, init.sql, seed.sql):
 *   php tests/admin_test.php <dsn> <user> <pass>
 *   XAMPP: C:\xampp\php\php.exe tests\admin_test.php "mysql:host=127.0.0.1;port=3307;dbname=agri_b2b;charset=utf8mb4" root ""
 *
 * Script tạo 2 Admin thử, Buyer, Supplier (email đuôi @kiemthu.vuaso.test), danh mục, nông sản, đơn, RFQ, nội dung trang chủ
 * của họ và xóa toàn bộ khi chạy xong. Ca "khóa Admin cuối cùng" tạm khóa các Admin của seed rồi mở lại ở bước dọn.
 * Phần song song gọi lại chính file này với --child=... Không chạy trên database của website đã triển khai.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
if ($argc < 4) {
    fwrite(STDERR, "Cách dùng: php tests/admin_test.php <dsn> <user> <pass>\n");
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
        if ($mode === 'lock') {
            admin_user_set_status($pdo, $a['admin'], $a['target'], 'lock', 'Khóa song song');
        } elseif ($mode === 'cancel') {
            order_cancel($pdo, $a['uid'], $a['oid'], 'cancel', 'Hủy song song');
        } elseif ($mode === 'approve') {
            admin_supplier_review($pdo, $a['admin'], $a['sid'], 'approve', '');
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
$tag = 'at' . bin2hex(random_bytes(3));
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

try {
    // ==============================================================
    section('1. Chỉ Admin đang hoạt động mới gọi được hàm Admin');
    $calls = [
        'khóa tài khoản'  => fn(int $u) => admin_user_set_status($pdo, $u, $B1, 'lock', 'x'),
        'duyệt NCC'       => fn(int $u) => admin_supplier_review($pdo, $u, $sid2, 'approve', ''),
        'thêm danh mục'   => fn(int $u) => admin_category_save($pdo, $u, null, ['name' => 'X', 'sort_order' => '0']),
        'xóa danh mục'    => fn(int $u) => admin_category_delete($pdo, $u, $cat),
        'ẩn nông sản'     => fn(int $u) => admin_set_hidden($pdo, $u, 'product', 1, true, 'x'),
        'đóng RFQ'        => fn(int $u) => admin_rfq_close($pdo, $u, 1, 'x'),
        'sửa nội dung'    => fn(int $u) => admin_content_save($pdo, $u, null, ['section' => 'benefit', 'title' => 'X'], null),
    ];
    $denied = [];
    foreach ([$B1 => 'Buyer', $S1 => 'Supplier'] as $u => $who) {
        foreach ($calls as $name => $fn) {
            if (!str_contains(biz(fn() => $fn($u)), 'quản trị viên')) {
                $denied[] = "$who: $name";
            }
        }
    }
    check('Buyer và Supplier gọi 7 hàm ghi của Admin đều bị từ chối, không ghi gì', $denied === [] && (int)db_one($pdo, 'SELECT approval_status = \'pending\' FROM suppliers WHERE id = ?', [$sid2]) === 1, implode(', ', $denied));
    db_exec($pdo, "UPDATE users SET status = 'locked', lock_reason = 'thử' WHERE id = ?", [$A2]);
    check('Admin đang bị khóa cũng bị từ chối', str_contains(biz(fn() => admin_category_save($pdo, $A2, null, ['name' => 'X', 'sort_order' => '0'])), 'quản trị viên'));
    db_exec($pdo, "UPDATE users SET status = 'active', lock_reason = NULL WHERE id = ?", [$A2]);

    // ==============================================================
    section('2. UC-A02 khóa / mở khóa tài khoản');
    check('Khóa không có lý do: báo lỗi, không khóa', str_contains(biz(fn() => admin_user_set_status($pdo, $A1, $B1, 'lock', "  \n ")), 'lý do khóa')
        && db_one($pdo, 'SELECT status FROM users WHERE id = ?', [$B1]) === 'active');
    check('Lý do dài hơn 255 ký tự: báo lỗi', str_contains(biz(fn() => admin_user_set_status($pdo, $A1, $B1, 'lock', str_repeat('a', 256))), '255'));
    admin_user_set_status($pdo, $A1, $B1, 'lock', 'Spam đơn ảo <b>x</b>');
    $u = db_row($pdo, 'SELECT * FROM users WHERE id = ?', [$B1]);
    check('Khóa có lý do: trạng thái Bị khóa, lưu lý do, ghi nhật ký user.lock', $u['status'] === 'locked' && $u['lock_reason'] === 'Spam đơn ảo <b>x</b>' && $logged($A1, 'user.lock', $B1));
    check('Buyer bị khóa không thao tác được (BR03): thêm vào giỏ báo lỗi', biz(fn() => cart_add($pdo, $B1, 1, '10')) !== '');
    check('Khóa lần nữa: báo đã khóa', str_contains(biz(fn() => admin_user_set_status($pdo, $A1, $B1, 'lock', 'x')), 'đã bị khóa'));
    check('Mở khóa không có lý do: báo lỗi', str_contains(biz(fn() => admin_user_set_status($pdo, $A1, $B1, 'unlock', '')), 'lý do mở khóa'));
    db_exec($pdo, 'UPDATE users SET failed_login_count = 7, login_locked_until = NOW() + INTERVAL 10 MINUTE WHERE id = ?', [$B1]);
    admin_user_set_status($pdo, $A1, $B1, 'unlock', 'Đã xác minh');
    $u = db_row($pdo, 'SELECT * FROM users WHERE id = ?', [$B1]);
    check('Mở khóa: hoạt động lại, xóa lý do và bộ đếm đăng nhập sai, ghi nhật ký, thông báo người dùng',
        $u['status'] === 'active' && $u['lock_reason'] === null && (int)$u['failed_login_count'] === 0 && $u['login_locked_until'] === null
        && $logged($A1, 'user.unlock', $B1) && $notified($B1, 'account_unlocked') === 1);
    check('Admin không tự khóa mình', str_contains(biz(fn() => admin_user_set_status($pdo, $A1, $A1, 'lock', 'x')), 'chính mình'));
    check('Thao tác không hợp lệ bị từ chối', str_contains(biz(fn() => admin_user_set_status($pdo, $A1, $B1, 'delete', 'x')), 'không hợp lệ'));
    // Chỉ còn A1, A2 đang hoạt động; hai người khóa nhau cùng lúc
    db_exec($pdo, "UPDATE users SET status = 'locked', lock_reason = 'tạm khóa khi chạy admin_test' WHERE id IN (" . implode(',', $seedAdmins ?: [0]) . ')');
    $out = $spawn([['lock', ['admin' => $A1, 'target' => $A2]], ['lock', ['admin' => $A2, 'target' => $A1]]]);
    $active = (int)db_one($pdo, "SELECT COUNT(*) FROM users WHERE id IN (?, ?) AND status = 'active'", [$A1, $A2]);
    check('Hai Admin cuối cùng khóa nhau cùng lúc: đúng một người thành công, luôn còn một Admin hoạt động',
        count(array_filter($out, static fn($o) => $o === 'ok')) === 1 && $active === 1
        && count(array_filter($out, static fn($o) => str_contains($o, 'cuối cùng') || str_contains($o, 'quản trị viên đang hoạt động'))) === 1, json_encode($out, JSON_UNESCAPED_UNICODE));
    $alive = (int)db_one($pdo, "SELECT id FROM users WHERE id IN (?, ?) AND status = 'active'", [$A1, $A2]);
    $dead = $alive === $A1 ? $A2 : $A1;
    db_exec($pdo, "UPDATE users SET status = 'active', lock_reason = NULL WHERE id = ?", [$dead]);
    db_exec($pdo, "UPDATE users SET status = 'locked' WHERE id = ?", [$dead]);   // giờ chỉ còn $alive
    check('Không còn Admin nào khác: không khóa được Admin hoạt động cuối cùng (kể cả qua Admin đã khóa)',
        str_contains(biz(fn() => admin_user_set_status($pdo, $dead, $alive, 'lock', 'x')), 'quản trị viên đang hoạt động'));
    db_exec($pdo, "UPDATE users SET status = 'active', lock_reason = NULL WHERE id IN (?, ?)", [$A1, $A2]);
    db_exec($pdo, "UPDATE users SET status = 'active', lock_reason = NULL WHERE id IN (" . implode(',', $seedAdmins ?: [0]) . ')');
    check('Còn Admin khác: khóa được Admin, mở lại được', biz(fn() => admin_user_set_status($pdo, $A1, $A2, 'lock', 'Thử')) === ''
        && biz(fn() => admin_user_set_status($pdo, $A1, $A2, 'unlock', 'Thử')) === '');
    $list = admin_users($pdo, 'buyer', 'active', "b1.$tag", 1);
    check('Danh sách tài khoản lọc vai trò + trạng thái + từ khóa ra đúng Buyer thử', $list['total'] === 1 && (int)$list['rows'][0]['id'] === $B1);
    check('Từ khóa có ký tự % _ được tìm như chữ thường (không khớp tất cả)', admin_users($pdo, '', '', '%', 1)['total'] === 0
        && admin_users($pdo, '', '', '_', 1)['total'] === (int)db_one($pdo, "SELECT COUNT(*) FROM users u LEFT JOIN buyers b ON b.user_id = u.id LEFT JOIN suppliers s ON s.user_id = u.id
             WHERE INSTR(u.email, '_') OR INSTR(u.full_name, '_') OR INSTR(COALESCE(b.business_name, ''), '_') OR INSTR(COALESCE(s.business_name, ''), '_')"));

    // ==============================================================
    section('3. UC-A03 duyệt / từ chối nhà cung cấp');
    check('Từ chối không có lý do: báo lỗi, vẫn chờ duyệt', str_contains(biz(fn() => admin_supplier_review($pdo, $A1, $sid2, 'reject', '')), 'lý do từ chối')
        && db_one($pdo, 'SELECT approval_status FROM suppliers WHERE id = ?', [$sid2]) === 'pending');
    admin_supplier_review($pdo, $A1, $sid2, 'reject', 'Thiếu mã số thuế');
    $s = db_row($pdo, 'SELECT * FROM suppliers WHERE id = ?', [$sid2]);
    check('Từ chối: Bị từ chối, lưu lý do, người duyệt, thời điểm; nhật ký; thông báo Supplier',
        $s['approval_status'] === 'rejected' && $s['rejection_reason'] === 'Thiếu mã số thuế' && (int)$s['reviewed_by'] === $A1 && $s['reviewed_at'] !== null
        && $logged($A1, 'supplier.reject', $sid2) && $notified($S2, 'supplier_rejected') === 1);
    check('Hồ sơ không ở trạng thái chờ duyệt: không duyệt được', str_contains(biz(fn() => admin_supplier_review($pdo, $A1, $sid2, 'approve', '')), 'không ở trạng thái chờ duyệt'));
    db_exec($pdo, "UPDATE suppliers SET approval_status = 'pending' WHERE id = ?", [$sid2]);   // như khi Supplier gửi duyệt lại
    check('Danh sách ?status=pending có hồ sơ gửi lại', in_array($sid2, array_map('intval', array_column(admin_suppliers($pdo, 'pending', $tag, 1)['rows'], 'id')), true));
    $out = $spawn([['approve', ['admin' => $A1, 'sid' => $sid2]], ['approve', ['admin' => $A2, 'sid' => $sid2]]]);
    check('Hai Admin cùng duyệt một hồ sơ: một lần thành công, một thông báo, một dòng nhật ký',
        count(array_filter($out, static fn($o) => $o === 'ok')) === 1 && $notified($S2, 'supplier_approved') === 1
        && (int)db_one($pdo, "SELECT COUNT(*) FROM activity_logs WHERE action = 'supplier.approve' AND entity_id = ?", [$sid2]) === 1, json_encode($out, JSON_UNESCAPED_UNICODE));
    $s = db_row($pdo, 'SELECT * FROM suppliers WHERE id = ?', [$sid2]);
    check('Duyệt: Đã duyệt, xóa lý do từ chối cũ', $s['approval_status'] === 'approved' && $s['rejection_reason'] === null);
    activity_log($pdo, $S1, 'supplier.update_bank', 'supplier', $sid1, 'Đổi tài khoản nhận tiền: ****6789');
    $bank = admin_bank_changes($pdo, $sid1);
    check('Nhật ký đổi ngân hàng (supplier.update_bank) hiện ở trang nhà cung cấp', count($bank) === 1 && str_contains((string)$bank[0]['description'], '6789')
        && (int)array_column(admin_suppliers($pdo, 'approved', "s1 $tag", 1)['rows'], 'bank_changes')[0] === 1);

    // ==============================================================
    section('4. UC-A05 danh mục hai cấp');
    check('Danh mục mới có slug, nhật ký category.create', (string)db_one($pdo, 'SELECT slug FROM categories WHERE id = ?', [$cat]) !== '' && $logged($A1, 'category.create', $cat));
    check('Không tạo cấp 3 (cha là danh mục con)', str_contains(biz(fn() => admin_category_save($pdo, $A1, null, ['name' => 'Cấp 3', 'parent_id' => (string)$cat, 'sort_order' => '0'])), 'hai cấp'));
    check('Tên rỗng, biểu tượng lạ, thứ tự âm bị từ chối', biz(fn() => admin_category_save($pdo, $A1, null, ['name' => ' ', 'sort_order' => '0'])) !== ''
        && biz(fn() => admin_category_save($pdo, $A1, null, ['name' => 'X', 'icon' => 'x" onclick="a', 'sort_order' => '0'])) !== ''
        && biz(fn() => admin_category_save($pdo, $A1, null, ['name' => 'X', 'sort_order' => '-1'])) !== '');
    $top = admin_category_save($pdo, $A1, null, ['name' => "Cha thử $tag", 'sort_order' => '0']);
    $cats[] = $top;
    $child = admin_category_save($pdo, $A1, null, ['name' => "Con thử $tag", 'parent_id' => (string)$top, 'sort_order' => '0']);
    $cats[] = $child;
    check('Danh mục đang có danh mục con không chuyển xuống cấp 2', str_contains(biz(fn() => admin_category_save($pdo, $A1, $top, ['name' => 'Cha', 'parent_id' => (string)$root, 'sort_order' => '0'])), 'cấp 1'));
    check('Không xóa danh mục đang có danh mục con', str_contains(biz(fn() => admin_category_delete($pdo, $A1, $top)), 'không xóa được'));
    $PX = $newProduct($S1, "Cải thử $tag");
    check('Không xóa danh mục đang có nông sản (chỉ ẩn được)', str_contains(biz(fn() => admin_category_delete($pdo, $A1, $cat)), 'chỉ ẩn được') && $visible($PX));
    admin_category_toggle($pdo, $A1, $cat, false);
    check('Ẩn danh mục: nông sản rời Marketplace; nhật ký category.hide', !$visible($PX) && $logged($A1, 'category.hide', $cat));
    check('Nông sản đang ở danh mục bị ẩn vẫn sửa được (giữ danh mục)', biz(fn() => supplier_product_save($pdo, $S1, $PX, ['name' => "Cải thử sửa $tag", 'category_id' => $cat, 'province_id' => $prov,
        'description' => null, 'unit' => 'kg', 'base_price' => 15000.0, 'stock_quantity' => 1000.0, 'stock_seen' => '1000', 'min_order_qty' => 10.0, 'harvest_date' => null,
        'quality_grade' => 'standard', 'quality_note' => null, 'farming_standard' => 'vietgap'])) === '');
    admin_category_toggle($pdo, $A1, $cat, true);
    check('Hiện lại: nông sản trở lại Marketplace', $visible($PX));
    admin_category_delete($pdo, $A1, $child);
    $cats = array_values(array_diff($cats, [$child]));
    check('Xóa được danh mục chưa dùng; nhật ký category.delete', db_one($pdo, 'SELECT id FROM categories WHERE id = ?', [$child]) === false && $logged($A1, 'category.delete', $child));

    // ==============================================================
    section('5. UC-A06, UC-A07 ẩn / hiện nông sản, đợt dư thừa, mùa vụ');
    check('Ẩn không có lý do: báo lỗi, vẫn hiện', str_contains(biz(fn() => admin_set_hidden($pdo, $A1, 'product', $PX, true, '')), 'lý do ẩn') && $visible($PX));
    $o1 = $buy($PX, '20');
    admin_set_hidden($pdo, $A1, 'product', $PX, true, 'Ảnh không đúng sản phẩm');
    $p = $P($PX);
    check('Ẩn: is_hidden, lý do, rời Marketplace; nhật ký product.hide; thông báo Supplier',
        (int)$p['is_hidden'] === 1 && $p['hidden_reason'] === 'Ảnh không đúng sản phẩm' && !$visible($PX) && $logged($A1, 'product.hide', $PX) && $notified($S1, 'content_hidden') === 1);
    check('Nông sản bị ẩn: Supplier không xác nhận được đơn chờ (chỉ từ chối)', biz(fn() => order_confirm($pdo, $S1, $o1)) !== '');
    check('Ẩn lần nữa: báo đang bị ẩn', str_contains(biz(fn() => admin_set_hidden($pdo, $A1, 'product', $PX, true, 'x')), 'đang bị ẩn'));
    admin_set_hidden($pdo, $A1, 'product', $PX, false, 'Đã thay ảnh');
    check('Hiện lại: trở lại Marketplace, xóa lý do; Supplier xác nhận được đơn', $visible($PX) && $P($PX)['hidden_reason'] === null && biz(fn() => order_confirm($pdo, $S1, $o1)) === '');
    $sp = supplier_surplus_create($pdo, $S1, $PX, ['quantity' => 100.0, 'discount_price' => 10000.0, 'start_at' => null, 'end_at' => $plusDT(3), 'reason' => 'bumper_crop', 'note' => null]);
    admin_set_hidden($pdo, $A1, 'surplus', $sp, true, 'Giá ưu đãi gây hiểu nhầm');
    check('Ẩn đợt dư thừa: is_hidden, nhật ký surplus.hide, số dư giữ riêng (stock_position)',
        (int)db_one($pdo, 'SELECT is_hidden FROM surplus_products WHERE id = ?', [$sp]) === 1 && $logged($A1, 'surplus.hide', $sp) && $invOk("p.id = $PX"));
    admin_set_hidden($pdo, $A1, 'surplus', $sp, false, 'Đã sửa');
    [$ss] = supplier_seasonal_save($pdo, $S1, null, ['category_id' => $cat, 'province_id' => $prov, 'product_name' => "Cải mùa vụ $tag", 'description' => null,
        'harvest_start' => $plus(10), 'harvest_end' => $plus(30), 'expected_yield' => 5000.0, 'available_quantity' => 3000.0, 'unit' => 'kg', 'expected_price' => 12000.0,
        'quality_grade' => 'standard', 'farming_standard' => 'vietgap']);
    admin_set_hidden($pdo, $A1, 'seasonal', $ss, true, 'Sai mùa');
    check('Ẩn mùa vụ: is_hidden, nhật ký seasonal.hide, thông báo', (int)db_one($pdo, 'SELECT is_hidden FROM seasonal_supplies WHERE id = ?', [$ss]) === 1
        && $logged($A1, 'seasonal.hide', $ss) && $notified($S1, 'content_hidden') === 3);
    check('Loại nội dung lạ bị từ chối', str_contains(biz(fn() => admin_set_hidden($pdo, $A1, 'users', 1, true, 'x')), 'không hợp lệ'));
    $tabs = db_one($pdo, 'SELECT COUNT(*) FROM seasonal_supplies t WHERE t.is_hidden = 1 AND t.id = ?', [$ss]);
    check('Mục bị ẩn lọc được (?hidden=1)', (int)$tabs === 1);

    // ==============================================================
    section('6. UC-A08 đóng RFQ vi phạm (BR21)');
    $form = ['title' => 'Cải cho bếp thử', 'needed_by' => $plus(7), 'expires_at' => $plus(3) . 'T17:00', 'address_id' => (string)$addr1, 'note' => '',
        'items' => [['category_id' => (string)$cat, 'product_name' => 'Cải', 'quantity' => '300', 'unit' => 'kg', 'target_price' => '13000',
                     'required_quality' => 'standard', 'required_farming_standard' => 'any', 'specification' => '']]];
    [$d, $e] = rfq_validate($pdo, $form, $bid1);
    $rid = rfq_create($pdo, $B1, $d, 'invited', [$sid1]);
    $iid = (int)db_one($pdo, 'SELECT id FROM rfq_items WHERE rfq_id = ?', [$rid]);
    $qid = quote_submit($pdo, $S1, $rid, [$iid => ['qty' => 300.0, 'price' => 13000.0, 'product_id' => $PX]], $plus(5), '');
    check('Đóng không có lý do: báo lỗi, RFQ vẫn mở', str_contains(biz(fn() => admin_rfq_close($pdo, $A1, $rid, '')), 'lý do đóng') && db_one($pdo, 'SELECT status FROM rfqs WHERE id = ?', [$rid]) === 'open');
    admin_rfq_close($pdo, $A1, $rid, 'Nội dung quảng cáo trá hình');
    $r = db_row($pdo, 'SELECT * FROM rfqs WHERE id = ?', [$rid]);
    check('Đóng: Đã đóng, closed_by = Admin, lưu lý do; báo giá mở → Không được chọn; thông báo Buyer và Supplier; nhật ký rfq.admin_close',
        $r['status'] === 'closed' && (int)$r['closed_by'] === $A1 && $r['closed_reason'] === 'Nội dung quảng cáo trá hình' && $r['closed_at'] !== null
        && db_one($pdo, 'SELECT status FROM quotations WHERE id = ?', [$qid]) === 'not_selected'
        && $notified($B1, 'rfq_closed') === 1 && $notified($S1, 'quotation_closed') === 1 && $logged($A1, 'rfq.admin_close', $rid));
    check('RFQ đã đóng: không đóng lần nữa', str_contains(biz(fn() => admin_rfq_close($pdo, $A1, $rid, 'x')), 'không còn nhận báo giá'));
    check('Danh sách RFQ lọc trạng thái + từ khóa', in_array($rid, array_map('intval', array_column(admin_rfqs($pdo, 'closed', $r['code'], 1)['rows'], 'id')), true));

    // ==============================================================
    section('7. UC-A09 đơn bị treo, hủy đơn theo bảng quyền (mục 7.1)');
    $PY = $newProduct($S1, "Bắp cải thử $tag");
    $o2 = $buy($PY, '50');
    check('Đơn chờ của Supplier đang hoạt động: không nằm trong danh sách treo', !in_array($o2, array_map('intval', array_column(admin_stuck_orders($pdo), 'id')), true));
    admin_user_set_status($pdo, $A1, $S1, 'lock', 'Vi phạm điều khoản');
    check('Khóa Supplier: đơn chờ hiện ở danh sách "Đơn bị treo"; Supplier không tự hủy được',
        in_array($o2, array_map('intval', array_column(admin_stuck_orders($pdo), 'id')), true) && biz(fn() => order_cancel($pdo, $S1, $o2, 'reject', 'x')) !== '');
    check('Admin hủy không có lý do: báo lỗi', str_contains(biz(fn() => order_cancel($pdo, $A1, $o2, 'cancel', '')), 'lý do hủy'));
    check('Admin không "từ chối" đơn (việc của Supplier)', biz(fn() => order_cancel($pdo, $A1, $o2, 'reject', 'x')) !== '');
    $resBefore = (float)$P($PY)['reserved_quantity'];
    order_cancel($pdo, $A1, $o2, 'cancel', 'Nhà cung cấp bị khóa');
    $o = $O($o2);
    check('Admin hủy đơn treo: Đã hủy, trả 50 kg giữ chỗ, cancelled_by = Admin, nhật ký order.cancel, Buyer được báo',
        $o['status'] === 'cancelled' && (int)$o['cancelled_by'] === $A1 && $resBefore - (float)$P($PY)['reserved_quantity'] == 50.0
        && $logged($A1, 'order.cancel', $o2) && $notified($B1, 'order_cancelled') >= 1);
    check('Danh sách treo không còn đơn đã hủy', !in_array($o2, array_map('intval', array_column(admin_stuck_orders($pdo), 'id')), true));
    admin_user_set_status($pdo, $A1, $S1, 'unlock', 'Đã xử lý');
    $o3 = $buy($PY, '30');
    $o4 = $buy($PY, '30');
    $out = $spawn([['cancel', ['uid' => $A1, 'oid' => $o3]], ['cancel', ['uid' => $A2, 'oid' => $o3]]]);
    check('Hai Admin cùng hủy một đơn: một lần thành công, giữ chỗ trả đúng một lần',
        count(array_filter($out, static fn($x) => $x === 'ok')) === 1 && $invOk("p.id = $PY"),
        json_encode($out, JSON_UNESCAPED_UNICODE));
    order_confirm($pdo, $S1, $o4);
    order_advance($pdo, $S1, $o4, 'prepare');
    order_advance($pdo, $S1, $o4, 'ship');
    check('Đơn Đang giao: Admin không hủy được (mục 7.1)', str_contains(biz(fn() => order_cancel($pdo, $A1, $o4, 'cancel', 'x')), 'không hủy được'));

    // ==============================================================
    section('8. UC-A10 xác nhận chuyển khoản thay Supplier, hoàn tiền mô phỏng');
    $o5 = $buy($PY, '40', 'bank_transfer');
    order_confirm($pdo, $S1, $o5);
    payment_transfer_report($pdo, $B1, $o5, 'FT2612' . random_int(1000, 9999));
    check('Thanh toán chờ đối soát: Admin không hủy được', str_contains(biz(fn() => order_cancel($pdo, $A1, $o5, 'cancel', 'x')), 'chờ đối soát'));
    payment_transfer_verify($pdo, $A1, $o5, true);
    $pay = db_row($pdo, 'SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$o5]);
    check('Admin xác nhận đã nhận tiền: Đã thanh toán, verified_by = Admin, xuất hóa đơn, nhật ký payment.verify',
        $pay['status'] === 'paid' && (int)$pay['verified_by'] === $A1 && db_one($pdo, "SELECT status FROM invoices WHERE order_id = ?", [$o5]) === 'issued' && $logged($A1, 'payment.verify', $o5));
    check('Đối soát lần nữa: báo không có giao dịch chờ', str_contains(biz(fn() => payment_transfer_verify($pdo, $A1, $o5, true)), 'chờ đối soát'));
    $stockBefore = (float)$P($PY)['stock_quantity'];
    order_cancel($pdo, $A1, $o5, 'cancel', 'Buyer khiếu nại, hoàn tiền');
    check('Admin hủy đơn đã thanh toán: Đã hoàn tiền (mô phỏng), hóa đơn Đã hủy, hoàn 40 kg tồn kho',
        $O($o5)['payment_status'] === 'refunded' && db_one($pdo, 'SELECT status FROM payments WHERE id = ?', [(int)$pay['id']]) === 'refunded'
        && db_one($pdo, 'SELECT status FROM invoices WHERE order_id = ?', [$o5]) === 'voided' && (float)$P($PY)['stock_quantity'] - $stockBefore == 40.0);
    check('Danh sách thanh toán lọc "Đã hoàn tiền" có giao dịch này', in_array((int)$pay['id'], array_map('intval', array_column(admin_payments($pdo, 'refunded', '', 1)['rows'], 'id')), true));

    // ==============================================================
    section('9. UC-A13 nội dung trang chủ');
    $base = ['section' => 'benefit', 'title' => "Lợi ích thử $tag", 'content' => 'Giao nhanh', 'icon' => 'bi-truck', 'link_url' => '', 'link_text' => '', 'sort_order' => '50', 'is_active' => '1'];
    $bad = [];
    foreach (['http://evil.example/', '//evil.example', 'javascript:alert(1)', '../config/config.php', 'a b', '/marketplace/'] as $u) {
        if (biz(fn() => admin_content_save($pdo, $A1, null, ['link_url' => $u] + $base, null)) === '') {
            $bad[] = $u;
        }
    }
    check('Đường dẫn nút ngoài website, giao thức javascript:, "..", khoảng trắng, đường dẫn tuyệt đối đều bị từ chối', $bad === [], implode(', ', $bad));
    check('Mục lạ, tiêu đề rỗng, biểu tượng lạ bị từ chối', biz(fn() => admin_content_save($pdo, $A1, null, ['section' => 'script'] + $base, null)) !== ''
        && biz(fn() => admin_content_save($pdo, $A1, null, ['title' => ''] + $base, null)) !== ''
        && biz(fn() => admin_content_save($pdo, $A1, null, ['icon' => 'bi-x"><script>'] + $base, null)) !== '');
    $png = tempnam(sys_get_temp_dir(), 'img');
    $im = imagecreatetruecolor(320, 200);
    imagefill($im, 0, 0, imagecolorallocate($im, 40, 120, 60));
    imagepng($im, $png);
    $img = upload_image(['error' => UPLOAD_ERR_OK, 'tmp_name' => $png, 'size' => filesize($png), 'name' => 'a.png'], 'contents', ['max_dim' => 1600, 'check_uploaded' => false]);
    $files[] = $img;
    $cid = admin_content_save($pdo, $A1, null, ['title' => "<script>alert(9)</script> $tag", 'link_url' => 'surplus/index.php?sort=ending#top'] + $base, $img);
    $contents[] = $cid;
    $row = db_row($pdo, 'SELECT * FROM site_contents WHERE id = ?', [$cid]);
    check('Lưu được: ảnh vẽ lại qua upload_image ở uploads/contents/, đường dẫn nội bộ có tham số, updated_by, nhật ký content.create',
        str_starts_with((string)$row['image'], 'uploads/contents/') && is_file(APP_ROOT . '/' . $row['image']) && $row['link_url'] === 'surplus/index.php?sort=ending#top'
        && (int)$row['updated_by'] === $A1 && $logged($A1, 'content.create', $cid));
    check('Nội dung lưu nguyên văn (thoát HTML khi in, kiểm tra ở web_test)', str_starts_with($row['title'], '<script>'));
    check('Khối đang hiện có trong site_contents("benefit") của trang chủ', in_array($cid, array_map('intval', array_column(db_all($pdo, "SELECT id FROM site_contents WHERE section = 'benefit' AND is_active = 1"), 'id')), true));
    admin_content_save($pdo, $A1, $cid, ['is_active' => ''] + $base, null, true);
    check('Sửa: ẩn khối, bỏ ảnh thì file ảnh cũ bị xóa; nhật ký content.update', (int)db_one($pdo, 'SELECT is_active FROM site_contents WHERE id = ?', [$cid]) === 0
        && db_one($pdo, 'SELECT image FROM site_contents WHERE id = ?', [$cid]) === null && !is_file(APP_ROOT . '/' . $img) && $logged($A1, 'content.update', $cid));
    admin_content_delete($pdo, $A1, $cid);
    check('Xóa khối nội dung; nhật ký content.delete', db_one($pdo, 'SELECT id FROM site_contents WHERE id = ?', [$cid]) === false && $logged($A1, 'content.delete', $cid));
    @unlink($png);

    // ==============================================================
    section('10. UC-A15 nhật ký: lọc, phân trang; mọi thao tác Admin có nhật ký');
    $mine = admin_logs($pdo, "ad1.$tag", '', '', '', 1);
    $direct = (int)db_one($pdo, 'SELECT COUNT(*) FROM activity_logs WHERE user_id = ?', [$A1]);
    check('Lọc theo người dùng: tổng = COUNT trực tiếp (' . $direct . ')', $mine['total'] === $direct && $direct > 0);
    $grp = admin_logs($pdo, "ad1.$tag", 'category.', '', '', 1)['total'];
    check('Lọc theo nhóm hành động "category."', $grp === (int)db_one($pdo, "SELECT COUNT(*) FROM activity_logs WHERE user_id = ? AND action LIKE 'category.%'", [$A1]) && $grp >= 5);
    check('Lọc đúng một hành động', admin_logs($pdo, "ad1.$tag", 'user.lock', '', '', 1)['total'] === (int)db_one($pdo, "SELECT COUNT(*) FROM activity_logs WHERE user_id = ? AND action = 'user.lock'", [$A1]));
    $today = (new DateTime('now', new DateTimeZone('+07:00')))->format('Y-m-d');
    check('Lọc khoảng ngày: hôm nay có, ngày mai không; ngày sai định dạng bị bỏ qua', admin_logs($pdo, "ad1.$tag", '', $today, $today, 1)['total'] === $direct
        && admin_logs($pdo, "ad1.$tag", '', $plus(1), $plus(2), 1)['total'] === 0 && admin_logs($pdo, "ad1.$tag", '', '2026-13-45', 'x', 1)['total'] === $direct);
    check('Mã hành động lạ (có ký tự SQL) bị bỏ qua, không lỗi', admin_logs($pdo, "ad1.$tag", "x' OR 1=1 --", '', '', 1)['total'] === $direct);
    $all = admin_logs($pdo, '', '', '', '', 1);
    $last = admin_logs($pdo, '', '', '', '', 9999);
    check('Phân trang 30 dòng/trang; trang quá lớn về trang cuối', count($all['rows']) === min(30, $all['total']) && $last['page'] === $all['pages']);
    $unlabeled = array_diff(array_column(db_all($pdo, 'SELECT DISTINCT action FROM activity_logs WHERE user_id IN (?, ?)', [$A1, $A2]), 'action'), array_keys(ACTIVITY_LABELS));
    check('Mọi hành động Admin đã ghi đều có nhãn tiếng Việt', $unlabeled === [], implode(', ', $unlabeled));
} catch (Throwable $e) {
    $at = array_values(array_filter($e->getTrace(), static fn(array $f): bool => ($f['file'] ?? '') === __FILE__))[0]['line'] ?? 0;
    check('Không có lỗi ngoài dự kiến', false, get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . " (test dòng $at)");
}

$cleanup();
echo PHP_EOL . "Kết quả: $pass PASS, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
