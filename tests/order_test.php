<?php
/**
 * Kiểm thử Giai đoạn 8 (giỏ hàng, đặt hàng, xử lý đơn, thanh toán mô phỏng, hóa đơn) trên database thật,
 * gọi thẳng các hàm trong includes/order.php.
 *
 * Dùng (sau khi import database.sql, init.sql, seed.sql):
 *   php tests/order_test.php <dsn> <user> <pass>
 *   XAMPP: C:\xampp\php\php.exe tests\order_test.php "mysql:host=127.0.0.1;port=3307;dbname=agri_b2b;charset=utf8mb4" root ""
 *
 * Script tạo một danh mục thử, 3 Buyer, 3 Supplier (email đuôi @kiemthu.vuaso.test) cùng nông sản, đợt dư thừa, giỏ, đơn,
 * thanh toán, hóa đơn, RFQ của họ và xóa toàn bộ khi chạy xong. Phần đồng thời gọi lại chính file này với --child=...,
 * mỗi tiến trình con là một kết nối (một phiên) riêng; sau mỗi ca chạy lại bất biến kho ở tests/lib/invariants.php.
 * Không chạy trên database của website đã triển khai.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
if ($argc < 4) {
    fwrite(STDERR, "Cách dùng: php tests/order_test.php <dsn> <user> <pass>\n");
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
    $showRetry = str_ends_with($mode, '+r');   // phần 13: in thêm số lần tx() phải chạy lại vì xung đột khóa
    $mode = $showRetry ? substr($mode, 0, -2) : $mode;
    $a = json_decode($argv[5], true);
    ob_start();
    $startAt = (float)$argv[6];
    while (microtime(true) < $startAt) {
        usleep(300);
    }
    try {
        switch ($mode) {
            case 'place':
                echo 'ok:' . implode(',', order_place($pdo, $a['uid'], $a['seen'], $a['addr'], $a['method'] ?? 'cod', []));
                break;
            case 'confirm':
                order_confirm($pdo, $a['uid'], $a['oid']);
                echo 'ok';
                break;
            case 'cancel':
                echo 'ok:' . order_cancel($pdo, $a['uid'], $a['oid'], $a['action'] ?? 'cancel', $a['reason'] ?? 'Hủy thử song song');
                break;
            case 'online_start':
                echo 'ok:' . payment_online_start($pdo, $a['uid'], $a['oid']);
                break;
            case 'online_result':
                echo 'ok:' . payment_online_result($pdo, $a['uid'], $a['pay'], (bool)$a['success']);
                break;
            case 'verify':
                echo 'ok:' . payment_transfer_verify($pdo, $a['uid'], $a['oid'], (bool)$a['received']);
                break;
            case 'stock':
                supplier_set_stock($pdo, $a['uid'], $a['pid'], (float)$a['stock']);
                echo 'ok';
                break;
            case 'pause':
                supplier_product_set_status($pdo, $a['uid'], $a['pid'], 'paused');
                echo 'ok';
                break;
            case 'pdelete':
                echo 'ok:' . supplier_product_delete($pdo, $a['uid'], $a['pid']);
                break;
            case 'sclose':
                supplier_surplus_close($pdo, $a['uid'], $a['sid']);
                echo 'ok';
                break;
            case 'qaccept':
                echo 'ok:' . quote_accept($pdo, $a['uid'], $a['qid'], 1, $a['addr'], 'cod');
                break;
            case 'ahide':
                admin_set_hidden($pdo, $a['uid'], 'product', $a['pid'], true, 'Ẩn thử song song với đặt hàng');
                echo 'ok';
                break;
        }
    } catch (BizError $e) {
        echo 'biz:' . $e->getMessage();
    } catch (Throwable $e) {
        echo 'err:' . $e->getMessage();
    }
    echo ob_get_clean() . ($showRetry ? ' #retry=' . (int)($GLOBALS['TX_LOCK_RETRIES'] ?? 0) : '');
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
$tag = 'ot' . bin2hex(random_bytes(3));
$users = [];
$catId = 0;
$adminId = (int)db_one($pdo, "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'admin' AND u.status = 'active' ORDER BY u.id LIMIT 1");
$cleanup = static function () use (&$users, &$catId, $pdo, $adminId): void {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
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
        $pdo->exec("DELETE FROM activity_logs WHERE user_id = $adminId AND entity_type = 'order' AND entity_id IN ($oids)");
        $pdo->exec("DELETE FROM quotation_items WHERE rfq_id IN ($rfqs)");
        $pdo->exec("DELETE FROM negotiation_histories WHERE rfq_id IN ($rfqs)");
        $pdo->exec("DELETE FROM quotations WHERE rfq_id IN ($rfqs) OR supplier_id IN ($sids)");
        $pdo->exec("DELETE FROM rfq_suppliers WHERE rfq_id IN ($rfqs) OR supplier_id IN ($sids)");
        $pdo->exec("DELETE FROM rfq_items WHERE rfq_id IN ($rfqs)");
        $pdo->exec("DELETE FROM rfqs WHERE buyer_id IN ($bids)");
        $pdo->exec("DELETE FROM cart_items WHERE cart_id IN (SELECT id FROM carts WHERE buyer_id IN ($bids))");
        $pdo->exec("DELETE FROM carts WHERE buyer_id IN ($bids)");
        $pdo->exec("DELETE FROM buyer_addresses WHERE buyer_id IN ($bids)");
        $pdo->exec("DELETE FROM products WHERE supplier_id IN ($sids)");
        $pdo->exec("DELETE FROM activity_logs WHERE user_id IN ($in)");
        $pdo->exec("DELETE FROM notifications WHERE user_id IN ($in)");
        $pdo->exec("DELETE FROM buyers WHERE id IN ($bids)");
        $pdo->exec("DELETE FROM suppliers WHERE id IN ($sids)");
        $pdo->exec("DELETE FROM users WHERE id IN ($in)");
        $users = [];
    }
    if ($catId > 0) {
        $pdo->exec('DELETE FROM categories WHERE id = ' . (int)$catId);
        $catId = 0;
    }
};
register_shutdown_function($cleanup);

$GLOBALS['APP_CONFIG']['rfq'] = ['max_rounds' => 10, 'match_weights' => RFQ_DEFAULT_WEIGHTS];
$prov = 1;
$parent = (int)db_one($pdo, 'SELECT id FROM categories WHERE parent_id IS NULL AND is_active = 1 ORDER BY id LIMIT 1');
$catId = db_insert($pdo, 'INSERT INTO categories (parent_id, name, slug, sort_order, is_active) VALUES (?, ?, ?, 99, 1)', [$parent, "Danh mục thử $tag", "danh-muc-thu-$tag"]);
$roleId = static fn(string $code): int => (int)db_one($pdo, 'SELECT id FROM roles WHERE code = ?', [$code]);
$newBuyer = static function (string $name) use ($pdo, $roleId, $prov, $tag, &$users): array {
    $uid = db_insert($pdo, 'INSERT INTO users (role_id, email, password_hash, full_name, phone) VALUES (?, ?, ?, ?, ?)',
        [$roleId('buyer'), "$name.$tag@kiemthu.vuaso.test", password_hash('KiemThu#2026', PASSWORD_DEFAULT), 'Kiểm Thử ' . $name, '0912345678']);
    $users[] = $uid;
    $bid = db_insert($pdo, "INSERT INTO buyers (user_id, business_type, business_name, tax_code, province_id, address_line, contact_name, contact_phone)
                            VALUES (?, 'restaurant', ?, '0101234567', ?, 'Số 1 đường Thử', 'Kiểm Thử', '0912345678')", [$uid, "Nhà hàng Thử $name $tag", $prov]);
    $aid = buyer_address_save($pdo, $uid, null, ['label' => 'Kho', 'receiver_name' => "Người nhận <b>$name</b>", 'receiver_phone' => '0912345678',
                                                 'province_id' => $prov, 'address_line' => "Số 9 đường $name"]);
    return [$uid, $bid, $aid];
};
$newSupplier = static function (string $name) use ($pdo, $roleId, $prov, $tag, &$users): array {
    $uid = db_insert($pdo, 'INSERT INTO users (role_id, email, password_hash, full_name, phone) VALUES (?, ?, ?, ?, ?)',
        [$roleId('supplier'), "$name.$tag@kiemthu.vuaso.test", password_hash('KiemThu#2026', PASSWORD_DEFAULT), 'NCC ' . $name, '0912345678']);
    $users[] = $uid;
    $sid = db_insert($pdo, "INSERT INTO suppliers (user_id, business_name, slug, tax_code, province_id, address_line, contact_name, contact_phone, approval_status)
                            VALUES (?, ?, ?, '0309999999', ?, 'Thôn Thử', 'Kiểm Thử', '0912345678', 'approved')", [$uid, "Trang trại $name $tag", "tt-$name-$tag", $prov]);
    return [$uid, $sid];
};
$newProduct = static fn(int $suid, string $name, array $over = []): int => supplier_product_save($pdo, $suid, null, array_merge([
    'name' => $name, 'category_id' => $catId, 'province_id' => $prov, 'description' => null, 'unit' => 'kg', 'base_price' => 15000.0,
    'stock_quantity' => 1000.0, 'min_order_qty' => 10.0, 'harvest_date' => null, 'quality_grade' => 'standard', 'quality_note' => null,
    'farming_standard' => 'vietgap'], $over));
$plus = static fn(int $d): string => (new DateTime(sprintf('%+d days', $d), new DateTimeZone('+07:00')))->format('Y-m-d');
$plusDT = static fn(int $d): string => (new DateTime(sprintf('%+d days', $d), new DateTimeZone('+07:00')))->format('Y-m-d H:i:s');

[$BA, $bidA, $addrA] = $newBuyer('a');
[$BB, $bidB, $addrB] = $newBuyer('b');
[$BC, $bidC, $addrC] = $newBuyer('c');
[$S1, $sid1] = $newSupplier('s1');
[$S2, $sid2] = $newSupplier('s2');
[$S3, $sid3] = $newSupplier('s3');
$filter = "p.supplier_id IN ($sid1, $sid2, $sid3)";

$P = static fn(int $id): array => db_row($pdo, 'SELECT * FROM products WHERE id = ?', [$id]);
$SP = static fn(int $id): array => db_row($pdo, 'SELECT * FROM surplus_products WHERE id = ?', [$id]);
$O = static fn(int $id): array => db_row($pdo, 'SELECT * FROM orders WHERE id = ?', [$id]);
$lastPay = static fn(int $oid): array => db_row($pdo, 'SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$oid]);
$seenOf = static function (int $bid) use ($pdo): array {
    $seen = [];
    foreach (cart_view($pdo, $bid) as $g) {
        foreach ($g['lines'] as $l) {
            $seen[$l['item_id']] = qty_raw($l['qty']) . '|' . (int)round($l['quote']['total'] ?? 0);
        }
    }
    return $seen;
};
$place = static fn(int $uid, int $bid, int $addr, string $method = 'cod', array $notes = []): array => order_place($pdo, $uid, $seenOf($bid), $addr, $method, $notes);
$buy = static function (int $uid, int $bid, int $addr, int $pid, string $qty, string $method = 'cod') use ($pdo, $place): int {
    cart_add($pdo, $uid, $pid, $qty);
    $ids = $place($uid, $bid, $addr, $method);
    return $ids[0];
};
$cartRows = static fn(int $bid): array => db_all($pdo, 'SELECT ci.* FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.buyer_id = ? ORDER BY ci.id', [$bid]);
$clearCart = static fn(int $bid) => db_exec($pdo, 'DELETE ci FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.buyer_id = ?', [$bid]);
$inv = static function () use ($pdo, $filter): array {
    $bad = [];
    foreach (stock_invariants($pdo, $filter) as [$name, $rows]) {
        if ($rows) {
            $bad[] = $name . ': ' . json_encode($rows, JSON_UNESCAPED_UNICODE);
        }
    }
    return $bad;
};
$spawn = static function (array $jobs) use ($dsn, $dbUser, $dbPass): array {
    $start = microtime(true) + 1.5;
    $procs = [];
    foreach ($jobs as $i => [$mode, $arg, $delay]) {
        $p = proc_open([PHP_BINARY, __FILE__, $dsn, $dbUser, $dbPass, "--child=$mode", json_encode($arg), sprintf('%.4f', $start + $delay)],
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
// Phần 13: kết nối của script giữ khóa dòng nông sản $gatePid ("cổng"); các job xếp hàng chờ theo thứ tự $delay rồi mới thả cổng.
// Job đến trước lấy được dòng nông sản trước, nên thứ tự khóa của hai bên được ép đúng kiểu gây deadlock nếu code khóa sai thứ tự.
$spawnGated = static function (int $gatePid, array $jobs) use ($pdo, $dsn, $dbUser, $dbPass): array {
    $pdo->beginTransaction();
    db_one($pdo, 'SELECT id FROM products WHERE id = ? FOR UPDATE', [$gatePid]);
    $start = microtime(true) + 1.5;
    $procs = [];
    $last = 0.0;
    foreach ($jobs as $i => [$mode, $arg, $delay]) {
        $p = proc_open([PHP_BINARY, __FILE__, $dsn, $dbUser, $dbPass, "--child=$mode+r", json_encode($arg), sprintf('%.4f', $start + $delay)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $procs[$i] = [$p, $pipes];
        $last = max($last, $delay);
    }
    usleep((int)((($start + $last + 0.5) - microtime(true)) * 1e6));   // job cuối đã xếp hàng chờ khóa
    $pdo->commit();                                                    // thả cổng
    $out = [];
    foreach ($procs as $i => [$p, $pipes]) {
        $out[$i] = trim(stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]));
        proc_close($p);
    }
    return $out;
};
$retries = static fn(array $out): int => array_sum(array_map(static fn(string $o): int => preg_match('/#retry=(\d+)$/', $o, $m) ? (int)$m[1] : 99, $out));
$okCount = static fn(array $out): int => count(array_filter($out, static fn(string $o): bool => str_starts_with($o, 'ok')));
$noErr = static fn(array $out): bool => count(array_filter($out, static fn(string $o): bool => !str_starts_with($o, 'ok') && !str_starts_with($o, 'biz:'))) === 0;

try {
    // ==============================================================
    section('1. Giỏ hàng (UC-B04, BR07, BR08)');
    $PK = $newProduct($S1, "Cà chua giỏ $tag");
    $PT = $newProduct($S2, "Bưởi thùng $tag", ['unit' => 'thung', 'base_price' => 200000.0, 'stock_quantity' => 50.0, 'min_order_qty' => 2.0]);
    check('Không nhận "1.000" (dấu chấm ngăn cách nghìn), kèm lời nhắc', str_contains(biz(fn() => cart_add($pdo, $BA, $PK, '1.000')), 'nhập 1000'));
    check('Đơn vị đếm (thùng) không nhận 2,5', str_contains(biz(fn() => cart_add($pdo, $BA, $PT, '2,5')), 'chỉ nhận số nguyên'));
    check('Không nhận số 0, chữ, số âm', biz(fn() => cart_add($pdo, $BA, $PK, '0')) !== '' && biz(fn() => cart_add($pdo, $BA, $PK, 'abc')) !== '' && biz(fn() => cart_add($pdo, $BA, $PK, '-5')) !== '');
    cart_add($pdo, $BA, $PK, '20');
    cart_add($pdo, $BA, $PK, '30.5');
    $rows = $cartRows($bidA);
    check('Thêm cùng nông sản lần nữa: cộng vào dòng cũ (1 dòng, 50,5 kg)', count($rows) === 1 && (float)$rows[0]['quantity'] == 50.5, json_encode($rows));
    check('Giá lưu trong giỏ = đơn giá bình quân lúc thêm', (float)$rows[0]['added_unit_price'] == 15000.0);
    cart_add($pdo, $BA, $PT, '1');
    $view = cart_view($pdo, $bidA);
    $tLine = $view[1]['lines'][0] ?? [];
    check('Giỏ nhóm theo nhà cung cấp (2 nhóm); dưới MOQ chỉ báo trên giỏ, chưa chặn lúc thêm', count($view) === 2
        && !$tLine['ok'] && in_array('Đơn tối thiểu là 2 thùng.', $tLine['quote']['issues'], true), json_encode($tLine['quote']['issues'] ?? null, JSON_UNESCAPED_UNICODE));
    $err = '';
    $le = [];
    $err = biz(function () use ($pdo, $BA, $bidA, $addrA, $seenOf, &$le) { order_place($pdo, $BA, $seenOf($bidA), $addrA, 'cod', [], $le); });
    check('Đặt hàng khi một dòng dưới MOQ: không đặt đơn nào, báo đúng dòng', str_contains($err, 'Chưa đặt đơn nào') && count($le) === 1
        && (int)db_one($pdo, 'SELECT COUNT(*) FROM orders WHERE buyer_id = ?', [$bidA]) === 0, $err);
    $tItem = (int)$tLine['item_id'];
    check('BR04: Buyer khác sửa / bỏ dòng giỏ của A → "Không tìm thấy"', str_contains(biz(fn() => cart_update($pdo, $BB, $tItem, '5')), 'Không tìm thấy')
        && str_contains(biz(fn() => cart_remove($pdo, $BB, $tItem)), 'Không tìm thấy'));
    cart_update($pdo, $BA, $tItem, '3');
    supplier_product_set_status($pdo, $S2, $PT, 'paused');
    check('Nông sản tạm ngừng: không thêm được, dòng cũ chỉ bỏ được', str_contains(biz(fn() => cart_add($pdo, $BA, $PT, '2')), 'không còn được bán')
        && str_contains(biz(fn() => cart_update($pdo, $BA, $tItem, '4')), 'chỉ bỏ khỏi giỏ'));
    cart_remove($pdo, $BA, $tItem);
    supplier_product_set_status($pdo, $S2, $PT, 'active');
    check('Bỏ dòng: giỏ còn 1 dòng', count($cartRows($bidA)) === 1);
    $clearCart($bidA);
    $many = [];
    for ($i = 1; $i <= CART_MAX_ITEMS + 1; $i++) {
        $many[] = $newProduct($S3, "Rau giới hạn $i $tag", ['min_order_qty' => 1.0, 'stock_quantity' => 10.0]);
    }
    foreach (array_slice($many, 0, CART_MAX_ITEMS) as $pid) {
        cart_add($pdo, $BC, $pid, '1');
    }
    $err = biz(fn() => cart_add($pdo, $BC, $many[CART_MAX_ITEMS], '1'));
    cart_add($pdo, $BC, $many[0], '1');
    check('Giỏ tối đa 50 dòng: dòng thứ 51 bị chặn, cộng thêm vào dòng cũ vẫn được', str_contains($err, 'tối đa 50 nông sản')
        && count($cartRows($bidC)) === CART_MAX_ITEMS && (float)$cartRows($bidC)[0]['quantity'] == 2.0, $err);
    $clearCart($bidC);
    foreach ($many as $pid) {
        supplier_product_delete($pdo, $S3, $pid);
    }

    // ==============================================================
    section('2. Ví dụ giữ chỗ mục 8.4 (tồn kho 100 kg, 7 bước)');
    $P7 = $newProduct($S1, "Cà chua giữ chỗ $tag", ['stock_quantity' => 100.0]);
    $st = static fn(): array => [(float)$P($P7)['stock_quantity'], (float)$P($P7)['reserved_quantity'], product_available($P($P7))];
    check('Bước 1: 100 / 0 / 100', $st() === [100.0, 0.0, 100.0]);
    $oA = $buy($BA, $bidA, $addrA, $P7, '80');
    check('Bước 2: A đặt 80 → 100 / 80 / 20, đơn Chờ xác nhận', $st() === [100.0, 80.0, 20.0] && $O($oA)['status'] === 'pending', json_encode($st()));
    cart_add($pdo, $BB, $P7, '80');
    $le = [];
    $err = biz(function () use ($pdo, $BB, $bidB, $addrB, $seenOf, &$le) { order_place($pdo, $BB, $seenOf($bidB), $addrB, 'cod', [], $le); });
    check('Bước 3: B đặt 80 bị chặn "Chỉ còn 20 kg có thể đặt."', str_contains(implode(' ', $le), 'Chỉ còn 20 kg có thể đặt.') && $st() === [100.0, 80.0, 20.0], json_encode($le, JSON_UNESCAPED_UNICODE));
    $item = (int)$cartRows($bidB)[0]['id'];
    cart_update($pdo, $BB, $item, '20');
    $oB = $place($BB, $bidB, $addrB)[0];
    check('Bước 4: B đặt 20 → 100 / 100 / 0', $st() === [100.0, 100.0, 0.0]);
    order_confirm($pdo, $S1, $oA);
    check('Bước 5: xác nhận đơn A → 20 / 20 / 0, dòng đơn stock_deducted = 1', $st() === [20.0, 20.0, 0.0]
        && (int)db_one($pdo, 'SELECT MIN(stock_deducted) FROM order_details WHERE order_id = ?', [$oA]) === 1);
    check('Từ chối cần lý do', str_contains(biz(fn() => order_cancel($pdo, $S1, $oB, 'reject', '  ')), 'lý do từ chối'));
    order_cancel($pdo, $S1, $oB, 'reject', 'Hết xe giao <script>alert(1)</script>');
    check('Bước 6: từ chối đơn B → 20 / 0 / 20; lý do lưu nguyên văn (in ra bằng e())', $st() === [20.0, 0.0, 20.0]
        && $O($oB)['status'] === 'rejected' && $O($oB)['cancel_reason'] === 'Hết xe giao <script>alert(1)</script>' && $lastPay($oB)['status'] === 'cancelled');
    check('Buyer hủy đơn đã xác nhận phải nhập lý do', str_contains(biz(fn() => order_cancel($pdo, $BA, $oA, 'cancel', '')), 'lý do hủy'));
    order_cancel($pdo, $BA, $oA, 'cancel', 'Đổi kế hoạch');
    check('Bước 7: A hủy đơn đã xác nhận chưa thanh toán → 100 / 0 / 100, stock_deducted về 0', $st() === [100.0, 0.0, 100.0]
        && (int)db_one($pdo, 'SELECT MAX(stock_deducted) FROM order_details WHERE order_id = ?', [$oA]) === 0);
    $hist = array_column(db_all($pdo, 'SELECT to_status FROM order_status_histories WHERE order_id = ? ORDER BY id', [$oA]), 'to_status');
    check('Lịch sử trạng thái đơn A: pending → confirmed → cancelled (BR25)', $hist === ['pending', 'confirmed', 'cancelled'], json_encode($hist));
    check('Supplier nhận thông báo order_new, Buyer nhận order_cancelled khi bị từ chối',
        (int)db_one($pdo, "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'order_new'", [$S1]) >= 2
        && (int)db_one($pdo, "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'order_cancelled'", [$BB]) === 1);
    check('Bất biến kho sau mục 2', ($b = $inv()) === [], implode(' | ', $b));

    // ==============================================================
    section('3. Đợt dư thừa: tách dòng, giữ chỗ, về 0 thì kết thúc, hoàn số dư khi hủy (BR10, BR11, A2)');
    $PS = $newProduct($S1, "Cà chua dư thừa $tag", ['base_price' => 15000.0]);
    supplier_tiers_save($pdo, $S1, $PS, [['min' => 100.0, 'price' => 12000.0]]);
    $mkSurplus = static fn(float $qty): int => supplier_surplus_create($pdo, $S1, $PS, ['quantity' => $qty, 'discount_price' => 10000.0, 'start_at' => null,
        'end_at' => $plusDT(3), 'reason' => 'bumper_crop', 'note' => null]);
    $sp1 = $mkSurplus(100.0);
    $o1 = $buy($BA, $bidA, $addrA, $PS, '150');
    $lines = db_all($pdo, 'SELECT quantity, unit_price, price_type, line_total, surplus_id FROM order_details WHERE order_id = ? ORDER BY id', [$o1]);
    check('Mua 150 kg: 100 × 10.000 (dư thừa) + 50 × 12.000 (bậc) = 1.600.000 đ', count($lines) === 2
        && $lines[0]['price_type'] === 'surplus' && (float)$lines[0]['quantity'] == 100 && (float)$lines[0]['unit_price'] == 10000 && (int)$lines[0]['surplus_id'] === $sp1
        && $lines[1]['price_type'] === 'bulk' && (float)$lines[1]['quantity'] == 50 && (float)$lines[1]['unit_price'] == 12000
        && (float)$O($o1)['total_amount'] == 1600000, json_encode($lines));
    check('Giữ chỗ: nông sản 150 (gồm phần dư thừa), đợt 100', (float)$P($PS)['reserved_quantity'] == 150 && (float)$SP($sp1)['reserved_quantity'] == 100);
    cart_add($pdo, $BB, $PS, '150');
    $vb = cart_view($pdo, $bidB)[0]['lines'][0]['quote'];
    check('Buyer khác mua 150 kg lúc đơn còn chờ: chỉ còn giá bậc 1.800.000 đ (số dư đã giữ chỗ)', $vb['total'] == 1800000 && count($vb['lines']) === 1, json_encode($vb['lines']));
    $clearCart($bidB);
    order_confirm($pdo, $S1, $o1);
    $s = $SP($sp1);
    check('Xác nhận: số dư về 0 → đợt kết thúc ngay (is_closed = 1, closed_at có giá trị)', (float)$s['remaining_quantity'] == 0 && (int)$s['is_closed'] === 1 && $s['closed_at'] !== null);
    check('Tồn kho 850, giữ chỗ 0', (float)$P($PS)['stock_quantity'] == 850 && (float)$P($PS)['reserved_quantity'] == 0);
    order_cancel($pdo, $BA, $o1, 'cancel', 'Thử hủy sau khi đợt kết thúc');
    $s = $SP($sp1);
    check('Hủy đơn đã xác nhận khi đợt đã kết thúc (về 0): CHỈ hoàn tồn kho (1.000), số dư vẫn 0 và đợt vẫn kết thúc',
        (float)$P($PS)['stock_quantity'] == 1000 && (float)$s['remaining_quantity'] == 0 && (int)$s['is_closed'] === 1);
    $sp2 = $mkSurplus(100.0);
    check('Đợt cũ đã kết thúc nên tạo được đợt mới (BR09)', $sp2 > $sp1);
    $o2 = $buy($BA, $bidA, $addrA, $PS, '30');
    order_confirm($pdo, $S1, $o2);
    check('Đợt còn mở: mua 30 kg giá dư thừa, xác nhận → còn lại 70', (float)$SP($sp2)['remaining_quantity'] == 70 && (int)$SP($sp2)['is_closed'] === 0);
    order_cancel($pdo, $S1, $o2, 'cancel', 'Hủy khi đợt còn mở');
    check('Hủy khi đợt chưa kết thúc (chưa đóng, chưa hết hạn): hoàn cả số dư (100) và tồn kho (1.000)',
        (float)$SP($sp2)['remaining_quantity'] == 100 && (float)$P($PS)['stock_quantity'] == 1000);
    $o3 = $buy($BA, $bidA, $addrA, $PS, '30');
    order_confirm($pdo, $S1, $o3);
    supplier_surplus_close($pdo, $S1, $sp2);
    order_cancel($pdo, $BA, $o3, 'cancel', 'Hủy sau khi đợt kết thúc sớm');
    check('Đợt kết thúc sớm rồi mới hủy đơn: số dư giữ 70, đợt vẫn kết thúc, tồn kho hoàn 1.000',
        (float)$SP($sp2)['remaining_quantity'] == 70 && (int)$SP($sp2)['is_closed'] === 1 && (float)$P($PS)['stock_quantity'] == 1000);
    $sp3 = $mkSurplus(100.0);
    $o4 = $buy($BA, $bidA, $addrA, $PS, '30');
    order_confirm($pdo, $S1, $o4);
    db_exec($pdo, 'UPDATE surplus_products SET start_at = NOW() - INTERVAL 2 DAY, end_at = NOW() - INTERVAL 1 MINUTE WHERE id = ?', [$sp3]);
    order_cancel($pdo, $BA, $o4, 'cancel', 'Hủy sau khi đợt hết hạn');
    check('Đợt đã hết hạn rồi mới hủy đơn: số dư giữ 70 (không hoàn), tồn kho hoàn', (float)$SP($sp3)['remaining_quantity'] == 70 && (float)$P($PS)['stock_quantity'] == 1000);
    $sp4 = $mkSurplus(100.0);
    $o5 = $buy($BA, $bidA, $addrA, $PS, '40');
    order_cancel($pdo, $BA, $o5, 'cancel', '');
    check('Buyer hủy đơn chờ không nhập lý do: trả giữ chỗ của nông sản và đợt, ghi lý do mặc định', (float)$P($PS)['reserved_quantity'] == 0
        && (float)$SP($sp4)['reserved_quantity'] == 0 && (float)$SP($sp4)['remaining_quantity'] == 100 && $O($o5)['cancel_reason'] === 'Buyer hủy khi đơn đang chờ xác nhận');
    db_exec($pdo, 'UPDATE surplus_products SET start_at = NOW() + INTERVAL 1 DAY WHERE id = ?', [$sp4]);
    cart_add($pdo, $BA, $PS, '950');
    $le = [];
    $err = biz(function () use ($pdo, $BA, $bidA, $addrA, $seenOf, &$le) { order_place($pdo, $BA, $seenOf($bidA), $addrA, 'cod', [], $le); });
    check('Đợt sắp diễn ra giữ riêng 100 kg: mua 950 kg bị chặn "Chỉ còn 900 kg" (giỏ, trang chi tiết dùng chung stock_position)',
        str_contains(implode(' ', $le), 'Chỉ còn 900 kg'), json_encode($le, JSON_UNESCAPED_UNICODE));
    $clearCart($bidA);
    supplier_surplus_close($pdo, $S1, $sp4);
    check('Bất biến kho sau mục 3', ($b = $inv()) === [], implode(' | ', $b));

    // ==============================================================
    section('4. Giá đổi giữa lúc xem và lúc đặt (BR07, mục 6.5 4b)');
    $PP = $newProduct($S2, "Dưa lưới $tag", ['base_price' => 30000.0, 'stock_quantity' => 500.0]);
    cart_add($pdo, $BA, $PP, '20');
    $seen = $seenOf($bidA);
    db_exec($pdo, 'UPDATE products SET base_price = 32000 WHERE id = ?', [$PP]);
    $le = [];
    $err = biz(function () use ($pdo, $BA, $seen, $addrA, &$le) { order_place($pdo, $BA, $seen, $addrA, 'cod', [], $le); });
    check('Giá tăng sau khi xem: không đặt, báo thành tiền mới 640.000 đ', str_contains(implode(' ', $le), 'giá vừa thay đổi, thành tiền mới là 640.000 đ')
        && (int)db_one($pdo, 'SELECT COUNT(*) FROM orders WHERE buyer_id = ? AND status = "pending"', [$bidA]) === 0, implode(' ', $le));
    check('Sau rollback, giá mới được lưu vào giỏ làm mốc (32.000 đ)', (float)$cartRows($bidA)[0]['added_unit_price'] == 32000);
    $seen2 = $seenOf($bidA);
    db_exec($pdo, 'UPDATE products SET base_price = 31000 WHERE id = ?', [$PP]);
    $le = [];
    biz(function () use ($pdo, $BA, $seen2, $addrA, &$le) { order_place($pdo, $BA, $seen2, $addrA, 'cod', [], $le); });
    check('Giá đổi lần nữa giữa hai lần bấm: vẫn báo lại, không tự đặt', str_contains(implode(' ', $le), '620.000 đ')
        && count($cartRows($bidA)) === 1);
    $ids = $place($BA, $bidA, $addrA);
    check('Bấm lại với giá đang hiện: đặt được, đơn 620.000 đ, giỏ trống', count($ids) === 1 && (float)$O($ids[0])['total_amount'] == 620000 && $cartRows($bidA) === []);
    order_cancel($pdo, $BA, $ids[0], 'cancel', '');

    // ==============================================================
    section('5. Nhiều nhà cung cấp: tách đơn, một dòng lỗi thì rollback tất cả (BR23, B1)');
    cart_add($pdo, $BA, $PK, '50');
    cart_add($pdo, $BA, $PP, '10');
    cart_add($pdo, $BA, $PT, '2');
    $seen = $seenOf($bidA);
    db_exec($pdo, 'UPDATE products SET stock_quantity = 1 WHERE id = ?', [$PT]);
    $before = [(float)$P($PK)['reserved_quantity'], (float)$P($PP)['reserved_quantity'], (int)db_one($pdo, 'SELECT COUNT(*) FROM orders')];
    $le = [];
    $err = biz(function () use ($pdo, $BA, $seen, $addrA, &$le) { order_place($pdo, $BA, $seen, $addrA, 'cod', [], $le); });
    check('Dòng bưởi hết hàng sau khi xem: không đơn nào được tạo, không giữ chỗ, giỏ giữ nguyên 3 dòng',
        $err !== '' && count($le) === 1 && $before === [(float)$P($PK)['reserved_quantity'], (float)$P($PP)['reserved_quantity'], (int)db_one($pdo, 'SELECT COUNT(*) FROM orders')]
        && count($cartRows($bidA)) === 3, $err);
    db_exec($pdo, 'UPDATE products SET stock_quantity = 50 WHERE id = ?', [$PT]);
    $ids = $place($BA, $bidA, $addrA, 'bank_transfer', [$sid1 => 'Giao trước 7 giờ <i>sáng</i>']);
    $os = array_map($O, $ids);
    check('Tách thành 2 đơn theo nhà cung cấp, mã DHxxxxxx, chờ xác nhận, chuyển khoản, chưa thanh toán', count($ids) === 2
        && (int)$os[0]['supplier_id'] === $sid1 && (int)$os[1]['supplier_id'] === $sid2
        && preg_match('/^DH\d{6}$/', $os[0]['code']) === 1 && $os[0]['code'] === sprintf('DH%06d', $ids[0])
        && $os[0]['status'] === 'pending' && $os[1]['payment_method'] === 'bank_transfer' && $os[1]['payment_status'] === 'unpaid', json_encode(array_column($os, 'code')));
    check('Ghi chú theo từng nhà cung cấp, lưu nguyên văn; địa chỉ lưu bản chụp', $os[0]['buyer_note'] === 'Giao trước 7 giờ <i>sáng</i>' && $os[1]['buyer_note'] === null
        && $os[0]['receiver_name'] === 'Người nhận <b>a</b>' && $os[0]['delivery_address_line'] === 'Số 9 đường a');
    check('Mỗi đơn 1 bản ghi thanh toán "Chưa thanh toán", số tiền = tổng đơn', (int)db_one($pdo, "SELECT COUNT(*) FROM payments WHERE order_id IN ({$ids[0]}, {$ids[1]}) AND status = 'unpaid'") === 2
        && (float)$lastPay($ids[1])['amount'] == (float)$os[1]['total_amount']);
    check('Giỏ trống sau khi đặt', $cartRows($bidA) === []);
    db_exec($pdo, "UPDATE products SET name = 'Tên đã đổi' WHERE id = ?", [$PK]);
    check('Tên nông sản trong đơn là bản chụp (BR23)', db_one($pdo, 'SELECT product_name FROM order_details WHERE order_id = ?', [$ids[0]]) === "Cà chua giỏ $tag");
    $multi = $ids;
    check('Bất biến kho sau mục 5', ($b = $inv()) === [], implode(' | ', $b));

    // ==============================================================
    section('6. Bảng chuyển trạng thái và quyền hủy (BR25 đến BR28, mục 7.1)');
    // Bảng mục 7.1 viết lại dạng tra cứu, độc lập với code
    $expect = static function (string $role, string $action, string $st, string $pay, string $method): bool {
        $step = ['confirm' => 'pending', 'reject' => 'pending', 'prepare' => 'confirmed', 'ship' => 'preparing', 'complete' => 'shipping'];
        if (isset($step[$action])) {
            return $role === 'supplier' && $st === $step[$action] && ($action !== 'ship' || $method === 'cod' || $pay === 'paid');
        }
        if (in_array($pay, ['processing', 'pending_verification'], true)) {
            return false;
        }
        $rows = ['pending' => ['buyer' => true, 'supplier' => false, 'admin' => true],
                 'confirmed' => ['buyer' => in_array($pay, ['unpaid', 'failed'], true), 'supplier' => true, 'admin' => true],
                 'preparing' => ['buyer' => false, 'supplier' => true, 'admin' => true]];
        return $rows[$st][$role] ?? false;
    };
    $bad = [];
    $n = 0;
    foreach (array_keys(ORDER_STATUS_LABELS) as $st) {
        foreach (array_keys(PAYMENT_STATUS_LABELS) as $pay) {
            foreach (['cod', 'bank_transfer'] as $method) {
                foreach (['buyer', 'supplier', 'admin'] as $role) {
                    foreach (['confirm', 'reject', 'prepare', 'ship', 'complete', 'cancel'] as $action) {
                        $n++;
                        $got = order_action_denied($role, $action, ['status' => $st, 'payment_status' => $pay, 'payment_method' => $method]) === null;
                        if ($got !== $expect($role, $action, $st, $pay, $method)) {
                            $bad[] = "$role $action $st/$pay/$method";
                        }
                    }
                }
            }
        }
    }
    check("Bảng quyền: $n tổ hợp (7 trạng thái × 7 thanh toán × 2 phương thức × 3 vai trò × 6 thao tác) khớp mục 7.1", $bad === [], implode('; ', array_slice($bad, 0, 8)));
    // Gọi thật các cặp không cho phép: báo lỗi, trạng thái không đổi
    $oc = $buy($BA, $bidA, $addrA, $P7, '10');
    $denied = [
        'Buyer xác nhận đơn' => fn() => order_confirm($pdo, $BA, $oc),
        'Supplier chuyển Đang chuẩn bị khi còn chờ' => fn() => order_advance($pdo, $S1, $oc, 'prepare'),
        'Supplier hoàn thành khi còn chờ' => fn() => order_advance($pdo, $S1, $oc, 'complete', true),
        'Supplier "hủy" đơn chờ (phải dùng Từ chối)' => fn() => order_cancel($pdo, $S1, $oc, 'cancel', 'x'),
        'Buyer từ chối đơn' => fn() => order_cancel($pdo, $BA, $oc, 'reject', 'x'),
        'Thao tác lạ' => fn() => order_advance($pdo, $S1, $oc, 'teleport'),
    ];
    foreach ($denied as $label => $fn) {
        check("Không cho phép: $label", biz($fn) !== '' && $O($oc)['status'] === 'pending');
    }
    order_confirm($pdo, $S1, $oc);
    check('Xác nhận lần hai: báo lỗi, tồn kho không bị trừ thêm', biz(fn() => order_confirm($pdo, $S1, $oc)) !== '' && (float)$P($P7)['stock_quantity'] == 90);
    check('Không nhảy cóc: Đã xác nhận → Đang giao / Hoàn thành', biz(fn() => order_advance($pdo, $S1, $oc, 'ship')) !== '' && biz(fn() => order_advance($pdo, $S1, $oc, 'complete', true)) !== '');
    order_advance($pdo, $S1, $oc, 'prepare');
    check('Đang chuẩn bị: Buyer không tự hủy được', str_contains(biz(fn() => order_cancel($pdo, $BA, $oc, 'cancel', 'x')), 'không tự hủy'));
    order_advance($pdo, $S1, $oc, 'ship');
    check('COD được chuyển Đang giao khi chưa thu tiền (BR28 chỉ chặn đơn trả trước)', $O($oc)['status'] === 'shipping' && $O($oc)['shipped_at'] !== null);
    check('Đang giao: không ai hủy được (Buyer, Supplier, Admin)', biz(fn() => order_cancel($pdo, $BA, $oc, 'cancel', 'x')) !== ''
        && biz(fn() => order_cancel($pdo, $S1, $oc, 'cancel', 'x')) !== '' && biz(fn() => order_cancel($pdo, $adminId, $oc, 'cancel', 'x')) !== '');
    check('COD hoàn thành phải xác nhận đã thu tiền (BR28)', str_contains(biz(fn() => order_advance($pdo, $S1, $oc, 'complete', false)), 'đã thu tiền'));
    order_advance($pdo, $S1, $oc, 'complete', true);
    $ivc = order_invoice($pdo, $oc);
    check('COD hoàn thành + đã thu tiền: thanh toán Đã thanh toán, có hóa đơn', $O($oc)['status'] === 'completed' && $O($oc)['payment_status'] === 'paid'
        && $lastPay($oc)['status'] === 'paid' && $lastPay($oc)['verified_by'] == $S1 && $ivc !== null && (int)$ivc['payment_id'] === (int)$lastPay($oc)['id']);
    check('Hoàn thành rồi: không thao tác gì được nữa', biz(fn() => order_advance($pdo, $S1, $oc, 'complete', true)) !== '' && biz(fn() => order_cancel($pdo, $adminId, $oc, 'cancel', 'x')) !== '');
    $oadm = $buy($BA, $bidA, $addrA, $P7, '10');
    order_confirm($pdo, $S1, $oadm);
    order_advance($pdo, $S1, $oadm, 'prepare');
    check('Admin hủy đơn đang chuẩn bị phải có lý do', biz(fn() => order_cancel($pdo, $adminId, $oadm, 'cancel', '')) !== '');
    order_cancel($pdo, $adminId, $oadm, 'cancel', 'Khiếu nại của Buyer');
    check('Admin hủy đơn đang chuẩn bị: hoàn tồn kho, Buyer và Supplier đều nhận thông báo', $O($oadm)['status'] === 'cancelled' && (float)$P($P7)['stock_quantity'] == 90
        && (int)db_one($pdo, "SELECT COUNT(*) FROM notifications WHERE type = 'order_cancelled' AND link = ?", ["supplier/orders.php?id=$oadm"]) === 1);
    check('Bất biến kho sau mục 6', ($b = $inv()) === [], implode(' | ', $b));

    // ==============================================================
    section('7. Thanh toán trực tuyến mô phỏng và hóa đơn (UC-B07 luồng A, BR29, BR30)');
    $oo = $buy($BA, $bidA, $addrA, $P7, '10', 'online');
    check('Đơn chờ xác nhận: chưa mở cổng được (BR29)', str_contains(biz(fn() => payment_online_start($pdo, $BA, $oo)), 'BR29'));
    order_confirm($pdo, $S1, $oo);
    order_advance($pdo, $S1, $oo, 'prepare');
    check('Trả trước chưa thanh toán: chưa chuyển Đang giao được (BR28)', str_contains(biz(fn() => order_advance($pdo, $S1, $oo, 'ship')), 'BR28'));
    check('Phương thức khác: không báo chuyển khoản cho đơn trực tuyến', biz(fn() => payment_transfer_report($pdo, $BA, $oo, 'FT123456')) !== '');
    $pay1 = payment_online_start($pdo, $BA, $oo);
    $p = $SP = null;
    $p = db_row($pdo, 'SELECT * FROM payments WHERE id = ?', [$pay1]);
    check('Mở cổng: Đang xử lý, mã VSP…, số tiền = tổng đơn ở server', $p['status'] === 'processing' && preg_match('/^VSP[0-9A-F]{12}$/', (string)$p['transaction_code']) === 1
        && (float)$p['amount'] == (float)$O($oo)['total_amount'] && $O($oo)['payment_status'] === 'processing');
    check('Đang xử lý: không ai hủy được, không mở cổng lần nữa', biz(fn() => order_cancel($pdo, $S1, $oo, 'cancel', 'x')) !== ''
        && biz(fn() => order_cancel($pdo, $adminId, $oo, 'cancel', 'x')) !== '' && biz(fn() => payment_online_start($pdo, $BA, $oo)) !== '');
    check('BR04: Buyer khác gửi kết quả cho giao dịch này → "Không tìm thấy"', str_contains(biz(fn() => payment_online_result($pdo, $BB, $pay1, true)), 'Không tìm thấy'));
    payment_online_result($pdo, $BA, $pay1, false);
    check('Cổng trả Thất bại: lần thanh toán Thất bại, chưa có hóa đơn', $lastPay($oo)['status'] === 'failed' && $O($oo)['payment_status'] === 'failed' && order_invoice($pdo, $oo) === null);
    check('Gửi lại kết quả cho giao dịch đã xử lý: "Giao dịch đã được xử lý"', str_contains(biz(fn() => payment_online_result($pdo, $BA, $pay1, true)), 'đã được xử lý'));
    $pay2 = payment_online_start($pdo, $BA, $oo);
    check('Thanh toán lại sau Thất bại: tạo bản ghi thanh toán mới', $pay2 !== $pay1 && (int)db_one($pdo, 'SELECT COUNT(*) FROM payments WHERE order_id = ?', [$oo]) === 2);
    payment_online_result($pdo, $BA, $pay2, true);
    $iv = order_invoice($pdo, $oo);
    $pp = $lastPay($oo);
    check('Thành công: Đã thanh toán, có paid_at, hóa đơn gắn đúng lần thanh toán', $pp['status'] === 'paid' && $pp['paid_at'] !== null && $iv !== null && (int)$iv['payment_id'] === $pay2);
    check('Số hóa đơn HD-YYYYMM-NNNNN, tháng theo ngày xuất (issued_at), NNNNN = id', $iv['invoice_no'] === 'HD-' . substr(str_replace('-', '', (string)$iv['issued_at']), 0, 6) . '-' . sprintf('%05d', $iv['id']), $iv['invoice_no']);
    check('Hóa đơn chụp bên bán/bên mua và số tiền = tổng đơn', $iv['seller_name'] === "Trang trại s1 $tag" && $iv['seller_tax_code'] === '0309999999'
        && $iv['buyer_name'] === "Nhà hàng Thử a $tag" && (float)$iv['amount'] == (float)$O($oo)['total_amount']);
    check('Bấm Thành công lần nữa (Back/F5): không tạo thêm thanh toán hay hóa đơn', biz(fn() => payment_online_result($pdo, $BA, $pay2, true)) !== ''
        && (int)db_one($pdo, "SELECT COUNT(*) FROM payments WHERE order_id = ? AND status = 'paid'", [$oo]) === 1 && (int)db_one($pdo, 'SELECT COUNT(*) FROM invoices WHERE order_id = ?', [$oo]) === 1);
    check('Đã thanh toán: không mở cổng nữa', str_contains(biz(fn() => payment_online_start($pdo, $BA, $oo)), 'đã được thanh toán'));
    check('Buyer không tự hủy đơn đã thanh toán', biz(fn() => order_cancel($pdo, $BA, $oo, 'cancel', 'x')) !== '');
    $no = $iv['invoice_no'];
    order_cancel($pdo, $S1, $oo, 'cancel', 'Hết hàng đột xuất');
    $iv2 = order_invoice($pdo, $oo);
    check('Supplier hủy đơn đã thanh toán: thanh toán Đã hoàn tiền (mô phỏng), hóa đơn Đã hủy, không xóa, số không đổi',
        $lastPay($oo)['status'] === 'refunded' && $O($oo)['payment_status'] === 'refunded' && $iv2['status'] === 'voided' && $iv2['voided_at'] !== null && $iv2['invoice_no'] === $no);
    check('invoice_issue gọi lần hai cho cùng đơn: bị chặn (mỗi đơn tối đa một hóa đơn)', biz(fn() => tx($pdo, fn() => invoice_issue($pdo, $oo, $pay1))) !== '');

    // ==============================================================
    section('8. Chuyển khoản mô phỏng (UC-B07 luồng B, UC-S11)');
    $ot = $multi[1];   // đơn chuyển khoản của S2 ở mục 5
    check('Đơn chờ xác nhận: chưa báo chuyển khoản được (BR29)', biz(fn() => payment_transfer_report($pdo, $BA, $ot, 'FT123456')) !== '');
    order_confirm($pdo, $S2, $ot);
    foreach (['abc', 'FT 123456', '<script>1', str_repeat('A', 31)] as $badRef) {
        check("Mã giao dịch không hợp lệ bị từ chối: " . json_encode($badRef), str_contains(biz(fn() => payment_transfer_report($pdo, $BA, $ot, $badRef)), '6–30 ký tự'));
    }
    check('BR04: Buyer khác báo chuyển khoản đơn của A → "Không tìm thấy"', str_contains(biz(fn() => payment_transfer_report($pdo, $BB, $ot, 'FT123456')), 'Không tìm thấy'));
    payment_transfer_report($pdo, $BA, $ot, 'ft-2026-0001');
    check('Báo đã chuyển: Chờ đối soát, mã viết hoa, Supplier nhận payment_pending', $lastPay($ot)['status'] === 'pending_verification' && $lastPay($ot)['bank_reference'] === 'FT-2026-0001'
        && (int)db_one($pdo, "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'payment_pending'", [$S2]) === 1);
    check('Chờ đối soát: Buyer và Supplier đều không hủy được', biz(fn() => order_cancel($pdo, $BA, $ot, 'cancel', 'x')) !== '' && biz(fn() => order_cancel($pdo, $S2, $ot, 'cancel', 'x')) !== '');
    check('Supplier khác không đối soát được (BR04)', str_contains(biz(fn() => payment_transfer_verify($pdo, $S1, $ot, true)), 'Không tìm thấy'));
    check('Buyer không tự đối soát được', biz(fn() => payment_transfer_verify($pdo, $BA, $ot, true)) !== '');
    payment_transfer_verify($pdo, $S2, $ot, false);
    check('Chưa nhận được: Thất bại, Buyer báo lại tạo lần thanh toán mới', $lastPay($ot)['status'] === 'failed');
    payment_transfer_report($pdo, $BA, $ot, 'FT-2026-0002');
    check('Lần báo thứ hai là bản ghi mới', (int)db_one($pdo, 'SELECT COUNT(*) FROM payments WHERE order_id = ?', [$ot]) === 2);
    payment_transfer_verify($pdo, $adminId, $ot, true);
    check('Admin xác nhận đã nhận: Đã thanh toán, verified_by = Admin, có hóa đơn', $lastPay($ot)['status'] === 'paid' && (int)$lastPay($ot)['verified_by'] === $adminId
        && order_invoice($pdo, $ot) !== null);
    check('Đối soát lần nữa: "Không có giao dịch chờ đối soát"', str_contains(biz(fn() => payment_transfer_verify($pdo, $S2, $ot, true)), 'Không có giao dịch'));
    order_advance($pdo, $S2, $ot, 'prepare');
    order_advance($pdo, $S2, $ot, 'ship');
    order_advance($pdo, $S2, $ot, 'complete');
    check('Trả trước đã thanh toán: Đang giao rồi Hoàn thành không cần xác nhận thu tiền, không tạo hóa đơn thứ hai',
        $O($ot)['status'] === 'completed' && (int)db_one($pdo, 'SELECT COUNT(*) FROM invoices WHERE order_id = ?', [$ot]) === 1);

    // ==============================================================
    section('9. Nông sản bị ẩn / tạm ngừng, Supplier bị khóa (B3, B4)');
    $PH = $newProduct($S3, "Rau ẩn $tag", ['stock_quantity' => 300.0]);
    $oh = $buy($BB, $bidB, $addrB, $PH, '20');
    $oh2 = $buy($BB, $bidB, $addrB, $PH, '20');
    $oh3 = $buy($BB, $bidB, $addrB, $PH, '20');
    supplier_product_set_status($pdo, $S3, $PH, 'paused');
    order_confirm($pdo, $S3, $oh);
    check('Nông sản tạm ngừng: vẫn xác nhận được đơn đã đặt', $O($oh)['status'] === 'confirmed');
    db_exec($pdo, 'UPDATE products SET is_hidden = 1 WHERE id = ?', [$PH]);
    check('Nông sản bị Admin ẩn: Supplier không xác nhận được', str_contains(biz(fn() => order_confirm($pdo, $S3, $oh2)), 'đang bị quản trị viên ẩn') && $O($oh2)['status'] === 'pending');
    order_cancel($pdo, $S3, $oh2, 'reject', 'Nông sản bị ẩn');
    check('… nhưng từ chối được', $O($oh2)['status'] === 'rejected');
    db_exec($pdo, "UPDATE users SET status = 'locked' WHERE id = ?", [$S3]);
    check('Supplier bị khóa: không xử lý đơn được', biz(fn() => order_confirm($pdo, $S3, $oh3)) !== '' && biz(fn() => order_cancel($pdo, $S3, $oh3, 'reject', 'x')) !== '');
    order_cancel($pdo, $BB, $oh3, 'cancel', '');
    check('… Buyer vẫn hủy được đơn chờ của Supplier bị khóa (trả giữ chỗ)', $O($oh3)['status'] === 'cancelled' && (float)$P($PH)['reserved_quantity'] == 0);
    db_exec($pdo, "UPDATE users SET status = 'active' WHERE id = ?", [$S3]);
    db_exec($pdo, "UPDATE suppliers SET approval_status = 'pending' WHERE id = ?", [$sid3]);
    check('Supplier hết duyệt: không xử lý đơn được (BR02)', str_contains(biz(fn() => order_advance($pdo, $S3, $oh, 'prepare')), 'BR02'));
    db_exec($pdo, "UPDATE suppliers SET approval_status = 'approved' WHERE id = ?", [$sid3]);
    check('Bất biến kho sau mục 9', ($b = $inv()) === [], implode(' | ', $b));

    // ==============================================================
    section('10. BR04: dữ liệu của người khác');
    check('order_find: Buyer B không thấy đơn của A, Supplier S2 không thấy đơn của S1, Admin thấy',
        order_find($pdo, ['role' => 'buyer', 'buyer_id' => $bidB, 'supplier_id' => 0], $oc) === null
        && order_find($pdo, ['role' => 'supplier', 'buyer_id' => 0, 'supplier_id' => $sid2], $oc) === null
        && order_find($pdo, ['role' => 'admin', 'buyer_id' => 0, 'supplier_id' => 0], $oc) !== null);
    check('Buyer B hủy đơn của A; Supplier S2 xác nhận / chuyển trạng thái đơn của S1 → "Không tìm thấy"',
        str_contains(biz(fn() => order_cancel($pdo, $BB, $multi[0], 'cancel', 'x')), 'Không tìm thấy')
        && str_contains(biz(fn() => order_confirm($pdo, $S2, $multi[0])), 'Không tìm thấy')
        && str_contains(biz(fn() => order_advance($pdo, $S2, $multi[0], 'prepare')), 'Không tìm thấy'));
    check('Đặt hàng với địa chỉ của Buyer khác: bị chặn', (function () use ($pdo, $BA, $bidA, $addrB, $PK, $seenOf, $clearCart): bool {
        cart_add($pdo, $BA, $PK, '10');
        $r = str_contains(biz(fn() => order_place($pdo, $BA, $seenOf($bidA), $addrB, 'cod', [])), 'sổ địa chỉ');
        $clearCart($bidA);
        return $r;
    })());
    check('Phương thức thanh toán lạ: bị chặn', (function () use ($pdo, $BA, $bidA, $addrA, $PK, $seenOf, $clearCart): bool {
        cart_add($pdo, $BA, $PK, '10');
        $r = str_contains(biz(fn() => order_place($pdo, $BA, $seenOf($bidA), $addrA, 'card', [])), 'Phương thức');
        $clearCart($bidA);
        return $r;
    })());

    // ==============================================================
    section('11. Hủy đơn tạo từ RFQ (mục 7.1, góp ý A3, B5)');
    $PR = $newProduct($S1, "Cà chua RFQ $tag", ['stock_quantity' => 2000.0]);
    $rfqForm = static fn(int $addr, string $qty): array => ['title' => 'Cà chua cho bếp thử', 'needed_by' => $plus(7), 'expires_at' => $plus(3) . 'T17:00',
        'address_id' => (string)$addr, 'note' => '', 'items' => [['category_id' => (string)$catId, 'product_name' => 'Cà chua', 'quantity' => $qty, 'unit' => 'kg',
        'target_price' => '13000', 'required_quality' => 'standard', 'required_farming_standard' => 'any', 'specification' => '']]];
    $rfqOrder = static function (string $rfqQty, float $quoteQty) use ($pdo, $BC, $bidC, $addrC, $S1, $sid1, $PR, $rfqForm, $plus): array {
        [$d, $e] = rfq_validate($pdo, $rfqForm($addrC, $rfqQty), $bidC);
        if ($e !== []) {
            throw new RuntimeException(json_encode($e, JSON_UNESCAPED_UNICODE));
        }
        $rid = rfq_create($pdo, $BC, $d, 'invited', [$sid1]);
        $iid = (int)db_one($pdo, 'SELECT id FROM rfq_items WHERE rfq_id = ?', [$rid]);
        $qid = quote_submit($pdo, $S1, $rid, [$iid => ['qty' => $quoteQty, 'price' => 13000.0, 'product_id' => $PR]], $plus(5), '');
        $oid = quote_accept($pdo, $BC, $qid, 1, $addrC, 'cod');
        return [$rid, $iid, $oid];
    };
    $rf = static fn(int $rid, int $iid): array => [(string)db_one($pdo, 'SELECT status FROM rfqs WHERE id = ?', [$rid]), (float)db_one($pdo, 'SELECT fulfilled_quantity FROM rfq_items WHERE id = ?', [$iid])];
    [$r1, $i1, $or1] = $rfqOrder('500', 200.0);
    check('Đơn RFQ: Đã xác nhận, đã trừ kho; RFQ còn mở, đã chốt 200', $O($or1)['status'] === 'confirmed' && $O($or1)['code'] === sprintf('DH%06d', $or1)
        && $rf($r1, $i1) === ['open', 200.0] && (float)$P($PR)['stock_quantity'] == 1800);
    order_cancel($pdo, $BC, $or1, 'cancel', 'Đổi nhà cung cấp');
    check('Hủy khi RFQ còn mở: trừ lại số đã chốt (0), RFQ vẫn mở, hoàn tồn kho', $rf($r1, $i1) === ['open', 0.0] && (float)$P($PR)['stock_quantity'] == 2000);
    [$r2, $i2, $or2] = $rfqOrder('100', 100.0);
    check('RFQ chốt đủ → Đã chốt đủ', $rf($r2, $i2) === ['completed', 100.0]);
    order_cancel($pdo, $S1, $or2, 'cancel', 'Mất mùa');
    check('Hủy khi RFQ đã chốt đủ: trừ lại số đã chốt, RFQ vẫn "Đã chốt đủ" (không mở lại)', $rf($r2, $i2) === ['completed', 0.0]);
    [$r3, $i3, $or3] = $rfqOrder('500', 100.0);
    db_exec($pdo, 'UPDATE rfqs SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE id = ?', [$r3]);
    rfq_expire_due($pdo);
    order_cancel($pdo, $BC, $or3, 'cancel', 'Không cần nữa');
    check('Hủy khi RFQ đã hết hạn: trừ lại số đã chốt, RFQ vẫn "Hết hạn"', $rf($r3, $i3) === ['expired', 0.0]);
    check('Bất biến kho sau mục 11', ($b = $inv()) === [], implode(' | ', $b));

    // ==============================================================
    section('12. Đồng thời: mỗi luồng là một tiến trình PHP, một kết nối riêng (D)');
    $PC = $newProduct($S2, "Cà chua song song $tag", ['stock_quantity' => 100.0]);
    $clearCart($bidA);
    $clearCart($bidB);
    cart_add($pdo, $BA, $PC, '80');
    cart_add($pdo, $BB, $PC, '80');
    $out = $spawn([['place', ['uid' => $BA, 'seen' => $seenOf($bidA), 'addr' => $addrA], 0], ['place', ['uid' => $BB, 'seen' => $seenOf($bidB), 'addr' => $addrB], 0]]);
    check('Hai Buyer cùng đặt 80 kg (tồn 100): đúng một đơn, giữ chỗ 80', $okCount($out) === 1 && $noErr($out) && (float)$P($PC)['reserved_quantity'] == 80, json_encode($out, JSON_UNESCAPED_UNICODE));
    check('… bất biến kho', ($b = $inv()) === [], implode(' | ', $b));
    $clearCart($bidA);
    $clearCart($bidB);
    $pend = (int)db_one($pdo, "SELECT id FROM orders WHERE supplier_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1", [$sid2]);
    $out = $spawn([['confirm', ['uid' => $S2, 'oid' => $pend], 0], ['confirm', ['uid' => $S2, 'oid' => $pend], 0]]);
    check('Supplier bấm xác nhận cùng một đơn ở 2 tab: một lần thành công, tồn kho trừ đúng một lần (20)', $okCount($out) === 1 && $noErr($out)
        && (float)$P($PC)['stock_quantity'] == 20 && (int)db_one($pdo, "SELECT COUNT(*) FROM order_status_histories WHERE order_id = ? AND to_status = 'confirmed'", [$pend]) === 1, json_encode($out, JSON_UNESCAPED_UNICODE));
    check('… bất biến kho', ($b = $inv()) === [], implode(' | ', $b));
    $owner = (int)$O($pend)['buyer_id'] === $bidA ? $BA : $BB;
    $out = $spawn([['cancel', ['uid' => $owner, 'oid' => $pend], 0], ['cancel', ['uid' => $owner, 'oid' => $pend], 0]]);
    check('Buyer bấm hủy ở 2 thiết bị: một lần thành công, tồn kho hoàn đúng một lần (100)', $okCount($out) === 1 && $noErr($out) && (float)$P($PC)['stock_quantity'] == 100, json_encode($out, JSON_UNESCAPED_UNICODE));
    check('… bất biến kho', ($b = $inv()) === [], implode(' | ', $b));
    cart_add($pdo, $BA, $PC, '30');
    cart_add($pdo, $BA, $PK, '10');
    $seen = $seenOf($bidA);
    $before = (int)db_one($pdo, 'SELECT COUNT(*) FROM orders WHERE buyer_id = ?', [$bidA]);
    $out = $spawn([['place', ['uid' => $BA, 'seen' => $seen, 'addr' => $addrA], 0], ['place', ['uid' => $BA, 'seen' => $seen, 'addr' => $addrA], 0]]);
    $biz = implode(' ', $out);
    check('Cùng Buyer đặt cùng giỏ từ 2 phiên: chỉ một lần tạo đơn (2 đơn), phiên kia báo giỏ đã thay đổi/trống', $okCount($out) === 1 && $noErr($out)
        && (int)db_one($pdo, 'SELECT COUNT(*) FROM orders WHERE buyer_id = ?', [$bidA]) === $before + 2 && (str_contains($biz, 'Giỏ hàng đang trống') || str_contains($biz, 'vừa thay đổi')), $biz);
    check('… bất biến kho', ($b = $inv()) === [], implode(' | ', $b));
    // Thanh toán trực tuyến "Thành công" đúng lúc Buyer hủy
    $oz = $buy($BA, $bidA, $addrA, $PC, '10', 'online');
    order_confirm($pdo, $S2, $oz);
    $pz = payment_online_start($pdo, $BA, $oz);
    $out = $spawn([['online_result', ['uid' => $BA, 'pay' => $pz, 'success' => true], 0], ['cancel', ['uid' => $BA, 'oid' => $oz], 0]]);
    check('Cổng "Thành công" đúng lúc Buyer hủy: thanh toán thành công, hủy bị từ chối (đang xử lý / đã thanh toán), có hóa đơn',
        str_starts_with($out[0], 'ok:paid') && str_starts_with($out[1], 'biz:') && $O($oz)['status'] === 'confirmed' && $O($oz)['payment_status'] === 'paid'
        && order_invoice($pdo, $oz) !== null, json_encode($out, JSON_UNESCAPED_UNICODE));
    // Mở cổng đúng lúc Buyer hủy: chỉ một trong hai thành công, không có đơn đã hủy mà thanh toán đang xử lý
    $oy = $buy($BA, $bidA, $addrA, $PC, '10', 'online');
    order_confirm($pdo, $S2, $oy);
    $out = $spawn([['online_start', ['uid' => $BA, 'oid' => $oy], 0], ['cancel', ['uid' => $BA, 'oid' => $oy], 0]]);
    $oyr = $O($oy);
    check('Mở cổng đúng lúc Buyer hủy: đúng một bên thành công, trạng thái nhất quán', $okCount($out) === 1 && $noErr($out)
        && (($oyr['status'] === 'cancelled' && $oyr['payment_status'] === 'cancelled') || ($oyr['status'] === 'confirmed' && $oyr['payment_status'] === 'processing')),
        json_encode([$out, $oyr['status'], $oyr['payment_status']], JSON_UNESCAPED_UNICODE));
    // Supplier xác nhận "Đã nhận chuyển khoản" đúng lúc Buyer hủy
    $ox = $buy($BA, $bidA, $addrA, $PC, '10', 'bank_transfer');
    order_confirm($pdo, $S2, $ox);
    payment_transfer_report($pdo, $BA, $ox, 'FT-SONGSONG');
    $out = $spawn([['verify', ['uid' => $S2, 'oid' => $ox, 'received' => true], 0], ['cancel', ['uid' => $BA, 'oid' => $ox], 0]]);
    check('Supplier "Đã nhận chuyển khoản" đúng lúc Buyer hủy: đối soát thành công, hủy bị từ chối, có hóa đơn',
        str_starts_with($out[0], 'ok:paid') && str_starts_with($out[1], 'biz:') && $O($ox)['payment_status'] === 'paid' && order_invoice($pdo, $ox) !== null,
        json_encode($out, JSON_UNESCAPED_UNICODE));
    // Đặt hàng đúng lúc Supplier giảm tồn kho: không deadlock, sàn BR35 tính cả phần vừa giữ chỗ
    cart_add($pdo, $BB, $PC, '50');
    $seen = $seenOf($bidB);
    $out = $spawn([['place', ['uid' => $BB, 'seen' => $seen, 'addr' => $addrB], 0], ['stock', ['uid' => $S2, 'pid' => $PC, 'stock' => (float)$P($PC)['stock_quantity'] - 60], 0]]);
    check('Đặt hàng và Supplier giảm tồn kho cùng lúc: không lỗi hệ thống, bất biến giữ', $noErr($out), json_encode($out, JSON_UNESCAPED_UNICODE));
    check('… bất biến kho', ($b = $inv()) === [], implode(' | ', $b));
    $clearCart($bidB);
    $clearCart($bidA);

    // Ca giảm kho trước có thể để lại ít hơn 10 đơn vị trống tùy thứ tự khóa.
    // Dùng lô riêng cho hai ca tiếp theo, giữ nguyên dữ liệu và kiểm tra bất biến của lô cũ.
    $PC = $newProduct($S2, "Cà chua xác nhận $tag", ['stock_quantity' => 100.0]);
    // Supplier xác nhận đúng lúc Buyer hủy đơn chờ
    $ow = $buy($BA, $bidA, $addrA, $PC, '10');
    $out = $spawn([['confirm', ['uid' => $S2, 'oid' => $ow], 0], ['cancel', ['uid' => $BA, 'oid' => $ow], 0]]);
    $owr = $O($ow);
    check('Supplier xác nhận đúng lúc Buyer hủy đơn chờ: hai thao tác đều xong theo thứ tự khóa, trạng thái cuối nhất quán',
        $noErr($out) && in_array($owr['status'], ['confirmed', 'cancelled'], true) && ($inv() === []), json_encode([$out, $owr['status']], JSON_UNESCAPED_UNICODE));

    // Bấm kết quả cổng hai lần cùng lúc
    $ov = $buy($BA, $bidA, $addrA, $PC, '10', 'online');
    order_confirm($pdo, $S2, $ov);
    $pv = payment_online_start($pdo, $BA, $ov);
    $out = $spawn([['online_result', ['uid' => $BA, 'pay' => $pv, 'success' => true], 0], ['online_result', ['uid' => $BA, 'pay' => $pv, 'success' => true], 0]]);
    check('Bấm "Thành công" ở cổng hai lần cùng lúc: một lần ghi nhận, lần kia "Giao dịch đã được xử lý", đúng một hóa đơn',
        $okCount($out) === 1 && str_contains(implode(' ', $out), 'Giao dịch đã được xử lý') && $O($ov)['payment_status'] === 'paid'
        && (int)db_one($pdo, 'SELECT COUNT(*) FROM invoices WHERE order_id = ?', [$ov]) === 1, json_encode($out, JSON_UNESCAPED_UNICODE));

    // Đặt hàng đúng lúc Supplier tạm ngừng bán / ngừng kinh doanh
    $PD = $newProduct($S3, "Rau ngừng bán $tag", ['stock_quantity' => 500.0]);
    cart_add($pdo, $BB, $PD, '20');
    $out = $spawn([['place', ['uid' => $BB, 'seen' => $seenOf($bidB), 'addr' => $addrB], 0], ['pause', ['uid' => $S3, 'pid' => $PD], 0]]);
    check('Đặt hàng đúng lúc Supplier tạm ngừng bán: không lỗi hệ thống, tạm ngừng luôn thành công, bất biến giữ',
        $noErr($out) && $out[1] === 'ok' && $inv() === [], json_encode($out, JSON_UNESCAPED_UNICODE));
    $clearCart($bidB);
    foreach (db_all($pdo, "SELECT id FROM orders WHERE supplier_id = ? AND status = 'pending'", [$sid3]) as $r) {
        order_cancel($pdo, $BB, (int)$r['id'], 'cancel', '');
    }
    supplier_product_set_status($pdo, $S3, $PD, 'active');
    order_cancel($pdo, $BB, $buy($BB, $bidB, $addrB, $PD, '10'), 'cancel', '');   // nông sản đã có đơn → xóa sẽ là "Ngừng kinh doanh"
    cart_add($pdo, $BB, $PD, '20');
    $out = $spawn([['place', ['uid' => $BB, 'seen' => $seenOf($bidB), 'addr' => $addrB], 0], ['pdelete', ['uid' => $S3, 'pid' => $PD], 0]]);
    check('Đặt hàng đúng lúc Supplier ngừng kinh doanh (nông sản đã có đơn): đúng một bên thành công, bất biến giữ',
        $okCount($out) === 1 && $noErr($out) && $inv() === []
        && (str_starts_with($out[0], 'ok') ? (float)$P($PD)['reserved_quantity'] == 20 && $P($PD)['status'] === 'active' : $P($PD)['status'] === 'archived'),
        json_encode([$out, $P($PD)['status']], JSON_UNESCAPED_UNICODE));
    $clearCart($bidB);

    // Đặt giá dư thừa đúng lúc đợt hết hạn / bị kết thúc sớm
    $PE = $newProduct($S3, "Cà rốt dư thừa $tag", ['stock_quantity' => 1000.0]);
    $spE = supplier_surplus_create($pdo, $S3, $PE, ['quantity' => 100.0, 'discount_price' => 10000.0, 'start_at' => null, 'end_at' => $plusDT(2), 'reason' => 'bumper_crop', 'note' => null]);
    cart_add($pdo, $BB, $PE, '50');
    $seen = $seenOf($bidB);
    db_exec($pdo, 'UPDATE surplus_products SET start_at = NOW() - INTERVAL 2 HOUR, end_at = NOW() - INTERVAL 1 SECOND WHERE id = ?', [$spE]);
    $le = [];
    $err = biz(function () use ($pdo, $BB, $seen, $addrB, &$le) { order_place($pdo, $BB, $seen, $addrB, 'cod', [], $le); });
    check('Đợt hết hạn giữa lúc xem và lúc bấm đặt: không đặt theo giá dư thừa, báo thành tiền mới 750.000 đ',
        str_contains($err, 'Chưa đặt đơn nào') && str_contains(implode(' ', $le), '750.000'), json_encode([$err, $le], JSON_UNESCAPED_UNICODE));
    $spE2 = supplier_surplus_create($pdo, $S3, $PE, ['quantity' => 100.0, 'discount_price' => 10000.0, 'start_at' => null, 'end_at' => $plusDT(2), 'reason' => 'bumper_crop', 'note' => null]);
    $out = $spawn([['place', ['uid' => $BB, 'seen' => $seenOf($bidB), 'addr' => $addrB], 0], ['sclose', ['uid' => $S3, 'sid' => $spE2], 0]]);
    $sur = db_one($pdo, "SELECT COUNT(*) FROM order_details d JOIN orders o ON o.id = d.order_id WHERE o.buyer_id = ? AND d.surplus_id = ?", [$bidB, $spE2]);
    check('Đặt giá dư thừa đúng lúc Supplier kết thúc sớm đợt: không lỗi hệ thống; đặt trước thì giữ giá ưu đãi, kết thúc trước thì không đặt theo giá cũ',
        $noErr($out) && $out[1] === 'ok' && $inv() === [] && (str_starts_with($out[0], 'ok') ? (int)$sur === 1 : (int)$sur === 0),
        json_encode([$out, $sur], JSON_UNESCAPED_UNICODE));
    $clearCart($bidB);

    // Đơn từ giỏ và quote_accept cùng một nông sản: không deadlock
    $PQ = $newProduct($S1, "Cà chua giỏ và RFQ $tag", ['stock_quantity' => 1000.0]);
    [$dq, $eq] = rfq_validate($pdo, $rfqForm($addrC, '300'), $bidC);
    $rq = rfq_create($pdo, $BC, $dq, 'invited', [$sid1]);
    $iq = (int)db_one($pdo, 'SELECT id FROM rfq_items WHERE rfq_id = ?', [$rq]);
    $qq = quote_submit($pdo, $S1, $rq, [$iq => ['qty' => 300.0, 'price' => 13000.0, 'product_id' => $PQ]], $plus(5), '');
    cart_add($pdo, $BA, $PQ, '200');
    $out = $spawn([['place', ['uid' => $BA, 'seen' => $seenOf($bidA), 'addr' => $addrA], 0], ['qaccept', ['uid' => $BC, 'qid' => $qq, 'addr' => $addrC], 0]]);
    check('Đặt từ giỏ và chấp nhận báo giá cùng một nông sản cùng lúc: cả hai thành công, không deadlock; tồn 700, giữ chỗ 200',
        $eq === [] && $okCount($out) === 2 && (float)$P($PQ)['stock_quantity'] == 700 && (float)$P($PQ)['reserved_quantity'] == 200 && $inv() === [],
        json_encode($out, JSON_UNESCAPED_UNICODE));
    $clearCart($bidA);

    // ==============================================================
    section('13. Khóa theo thứ tự chung, không deadlock (góp ý kiểm thử bản cuối 14/12/2026); mỗi ca 20 lần, ép thứ tự bằng "cổng" khóa');
    $runs = 20;
    $PL = $newProduct($S1, "Cà chua khóa $tag", ['stock_quantity' => 100000.0]);
    $case = static function (string $name, callable $prepare, callable $jobs, ?callable $after = null) use ($runs, $spawnGated, $PL, $retries, $noErr, $inv): void {
        $bad = [];
        $retry = 0;
        for ($i = 0; $i < $runs; $i++) {
            $ctx = $prepare($i);
            $out = $spawnGated($PL, $jobs($ctx));
            $retry += $retries($out);
            if (!$noErr($out) || ($after !== null && !$after($ctx, $out))) {
                $bad[] = "lần $i: " . json_encode($out, JSON_UNESCAPED_UNICODE);
            }
            if (($b = $inv()) !== []) {
                $bad[] = "lần $i bất biến: " . implode(' | ', $b);
            }
        }
        check("$name: $runs/$runs lần không lỗi hệ thống (không trang 500), bất biến kho đúng", $bad === [], implode(' ;; ', array_slice($bad, 0, 2)));
        check("$name: không lần nào bị deadlock / chờ khóa quá lâu (tx() không phải chạy lại)", $retry === 0, "chạy lại $retry lần");
    };
    $both = static fn($ctx, array $out): bool => count(array_filter($out, static fn(string $o): bool => str_starts_with($o, 'ok'))) === count($out);

    // a) Supplier xác nhận đơn A ‖ Buyer khác đặt đơn B cùng nông sản (đặt hàng lấy khóa nông sản trước)
    $case('Xác nhận đơn ‖ đặt hàng cùng nông sản', static function () use ($buy, $BA, $bidA, $addrA, $PL, $pdo, $BB, $clearCart, $bidB): int {
        $clearCart($bidB);
        cart_add($pdo, $BB, $PL, '10');
        return $buy($BA, $bidA, $addrA, $PL, '10');
    }, static fn(int $oid): array => [['place', ['uid' => $BB, 'seen' => $seenOf($bidB), 'addr' => $addrB], 0], ['confirm', ['uid' => $S1, 'oid' => $oid], 0.4]], $both);

    // b) Xác nhận đơn ‖ Buyer khác chấp nhận báo giá có dòng liên kết cùng nông sản
    $case('Xác nhận đơn ‖ chấp nhận báo giá cùng nông sản', static function () use ($buy, $BA, $bidA, $addrA, $PL, $pdo, $rfqForm, $addrC, $bidC, $BC, $sid1, $S1, $plus): array {
        [$d] = rfq_validate($pdo, $rfqForm($addrC, '20'), $bidC);
        $rid = rfq_create($pdo, $BC, $d, 'invited', [$sid1]);
        $iid = (int)db_one($pdo, 'SELECT id FROM rfq_items WHERE rfq_id = ?', [$rid]);
        $qid = quote_submit($pdo, $S1, $rid, [$iid => ['qty' => 20.0, 'price' => 13000.0, 'product_id' => $PL]], $plus(5), '');
        return [$buy($BA, $bidA, $addrA, $PL, '10'), $qid];
    }, static fn(array $c): array => [['qaccept', ['uid' => $BC, 'qid' => $c[1], 'addr' => $addrC], 0], ['confirm', ['uid' => $S1, 'oid' => $c[0]], 0.4]], $both);

    // c) Buyer hủy đơn chờ ‖ Buyer khác đặt hàng cùng nông sản
    $case('Hủy đơn ‖ đặt hàng cùng nông sản', static function () use ($buy, $BA, $bidA, $addrA, $PL, $pdo, $BB, $clearCart, $bidB): int {
        $clearCart($bidB);
        cart_add($pdo, $BB, $PL, '10');
        return $buy($BA, $bidA, $addrA, $PL, '10');
    }, static fn(int $oid): array => [['place', ['uid' => $BB, 'seen' => $seenOf($bidB), 'addr' => $addrB], 0], ['cancel', ['uid' => $BA, 'oid' => $oid], 0.4]], $both);

    // d) Admin ẩn nông sản ‖ đặt hàng: đặt trước thì có đơn; ẩn xong thì không đặt được (báo lỗi nghiệp vụ, không lỗi hệ thống)
    $case('Admin ẩn nông sản ‖ đặt hàng', static function () use ($pdo, $BB, $PL, $clearCart, $bidB, $adminId): int {
        if ((int)db_one($pdo, 'SELECT is_hidden FROM products WHERE id = ?', [$PL]) === 1) {
            admin_set_hidden($pdo, $adminId, 'product', $PL, false, 'Hiện lại sau lần thử');
        }
        $clearCart($bidB);
        cart_add($pdo, $BB, $PL, '10');
        return 0;
    }, static fn(): array => [['place', ['uid' => $BB, 'seen' => $seenOf($bidB), 'addr' => $addrB], 0], ['ahide', ['uid' => $adminId, 'pid' => $PL], 0.4]],
        static fn($c, array $out): bool => str_starts_with($out[1], 'ok'));
    admin_set_hidden($pdo, $adminId, 'product', $PL, false, 'Hiện lại sau lần thử');
    $clearCart($bidB);

    // tx(): deadlock / chờ khóa quá lâu thì chạy lại cả transaction; vẫn lỗi thì báo "đang bận" (BizError), lỗi khác ném tiếp ngay
    $lockErr = static function (int $code): PDOException {
        $e = new PDOException("SQLSTATE[40001]: giả lập lỗi $code");
        $e->errorInfo = ['40001', $code, 'giả lập'];
        return $e;
    };
    $n = 0;
    $r = tx($pdo, static function () use (&$n, $lockErr) {
        if (++$n === 1) {
            throw $lockErr(1213);
        }
        return 'xong';
    });
    check('tx(): gặp deadlock (1213) một lần thì tự chạy lại và thành công', $r === 'xong' && $n === 2);
    $n = 0;
    $msg = biz(static function () use ($pdo, &$n, $lockErr): void {
        tx($pdo, static function () use (&$n, $lockErr): void {
            $n++;
            throw $lockErr(1205);
        });
    });
    check('tx(): chờ khóa quá lâu (1205) mãi thì thử 3 lần rồi báo "Hệ thống đang bận" (lỗi nghiệp vụ, không trang 500)', $n === 3 && str_contains($msg, 'đang bận'), "$n lần, $msg");
    $n = 0;
    try {
        tx($pdo, static function () use (&$n, $lockErr): void {
            $n++;
            throw $lockErr(1062);
        });
        $other = false;
    } catch (PDOException $e) {
        $other = true;
    }
    check('tx(): lỗi khác (ví dụ trùng khóa 1062) không chạy lại, ném tiếp ngay', $other && $n === 1 && !$pdo->inTransaction());
} catch (Throwable $e) {
    $at = array_values(array_filter($e->getTrace(), static fn(array $f): bool => ($f['file'] ?? '') === __FILE__))[0]['line'] ?? 0;
    check('Không có lỗi ngoài dự kiến', false, get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . " (test dòng $at)");
}

$cleanup();
echo PHP_EOL . "Kết quả: $pass PASS, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
