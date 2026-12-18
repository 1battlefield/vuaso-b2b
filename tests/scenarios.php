<?php
/**
 * Chạy thử các tình huống nghiệp vụ trên database thật (không dùng dữ liệu giả lập trong PHP).
 *
 * Dùng (sau khi import database.sql, init.sql, seed.sql):
 *   php tests/scenarios.php <dsn> <user> <pass>
 *   XAMPP: C:\xampp\php\php.exe tests\scenarios.php "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
 * Sau đó chạy tests/verify_db.php để chắc chắn mọi bất biến của dữ liệu vẫn đúng.
 * Script ghi thêm dữ liệu kiểm thử; import lại seed.sql để đưa dữ liệu demo về ban đầu.
 * KHÔNG chạy trên database thật của website đã triển khai.
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Ho_Chi_Minh');
require __DIR__ . '/lib/nghiep_vu.php';

function make_pdo(string $dsn, string $user, string $pass): PDO {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
    // Script độc lập, dùng cùng chế độ đọc có khóa như includes/db.php.
    $version = preg_replace('/^5\.5\.5-/', '', $pdo->getAttribute(PDO::ATTR_SERVER_VERSION));
    if (stripos($version, 'MariaDB') !== false && version_compare($version, '11.6.0', '>=')) {
        $pdo->exec('SET SESSION innodb_snapshot_isolation = OFF');
    }
    return $pdo;
}

// ------------------------------------------------------------------ tiến trình con (kịch bản 2 và 11)
if (isset($argv[1]) && str_starts_with($argv[1], '--child=addr_')) {
    // Kịch bản 11: hai request đổi địa chỉ mặc định của cùng một Buyer
    [, , $dsn, $user, $pass, $buyerId, $addrId, $startAt, $pauseMs] = $argv;
    $mode = substr($argv[1], 8);
    $pdo = make_pdo($dsn, $user, $pass);
    while (microtime(true) < (float)$startAt) usleep(1000);
    $t0 = microtime(true);
    try {
        if ($mode === 'addr_dung') {
            $GLOBALS['TEST_PAUSE_DEFAULT_ADDRESS_MS'] = (int)$pauseMs;
            set_default_address($pdo, (int)$buyerId, (int)$addrId);
        } else {
            // Cách làm SAI để đối chứng: hai câu lệnh rời, không transaction, không khóa dòng Buyer
            db_exec($pdo, "UPDATE buyer_addresses SET is_default = 0 WHERE buyer_id = ? AND id <> ?", [(int)$buyerId, (int)$addrId]);
            usleep((int)$pauseMs * 1000);
            db_exec($pdo, "UPDATE buyer_addresses SET is_default = 1 WHERE id = ?", [(int)$addrId]);
        }
        $out = ['ok' => true, 'msg' => "Đặt địa chỉ #$addrId làm mặc định"];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $out = ['ok' => false, 'msg' => mb_substr($e->getMessage(), 0, 110)];
    }
    $out['ms'] = (int)round((microtime(true) - $t0) * 1000);
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit(0);
}
if (isset($argv[1]) && str_starts_with($argv[1], '--child=')) {
    [, , $dsn, $user, $pass, $pid, $qty, $buyerId, $addrId, $startAt, $pauseMs] = $argv;
    $mode = substr($argv[1], 8);
    $pdo = make_pdo($dsn, $user, $pass);
    while (microtime(true) < (float)$startAt) usleep(1000);
    $t0 = microtime(true);
    try {
        if ($mode === 'dung') {
            $GLOBALS['TEST_PAUSE_AFTER_LOCK_MS'] = (int)$pauseMs;
            $ids = place_order($pdo, (int)$buyerId, (int)$addrId, 'cod', [(int)$pid => (float)$qty]);
            $out = ['ok' => true, 'msg' => 'Tạo đơn #' . $ids[0]];
        } else {
            // Cách làm SAI: đọc, kiểm tra trong PHP, rồi ghi không điều kiện
            $pdo->beginTransaction();
            $p = db_row($pdo, "SELECT stock_quantity, reserved_quantity FROM products WHERE id = ?", [(int)$pid]);
            if ((float)$qty > product_available($p)) throw new BizError('PHP thấy không đủ hàng');
            usleep((int)$pauseMs * 1000);
            db_exec($pdo, "UPDATE products SET reserved_quantity = reserved_quantity + ? WHERE id = ?", [(float)$qty, (int)$pid]);
            $pdo->commit();
            $out = ['ok' => true, 'msg' => 'Qua kiểm tra trong PHP và ghi được'];
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $out = ['ok' => false, 'msg' => ($e instanceof PDOException ? 'Database chặn: ' : '') . mb_substr($e->getMessage(), 0, 110)];
    }
    $out['ms'] = (int)round((microtime(true) - $t0) * 1000);
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit(0);
}

// ------------------------------------------------------------------ chương trình chính
[, $dsn, $user, $pass] = $argv + [null, null, null, null];
if (!$dsn) { fwrite(STDERR, "Dùng: php tests/scenarios.php <dsn> <user> <pass>\n"); exit(2); }
$pdo = make_pdo($dsn, (string)$user, (string)$pass);
if (db_one($pdo, "SELECT COUNT(*) FROM users WHERE email = 'bepviet@vuaso.vn'") == 0) {
    fwrite(STDERR, "Chỉ chạy trên database đã import seed.sql (dữ liệu demo).\n"); exit(2);
}

$PASS = 0; $FAIL = 0;
function check(string $label, bool $ok, string $detail = ''): void {
    global $PASS, $FAIL;
    if ($ok) { $PASS++; echo "  PASS  $label\n"; } else { $FAIL++; echo "  FAIL  $label" . ($detail !== '' ? " – $detail" : '') . "\n"; }
}
function expect_biz(callable $fn, string $contains, string $label): void {
    try { $fn(); check($label, false, 'không bị chặn'); }
    catch (BizError $e) { check("$label → \"{$e->getMessage()}\"", str_contains($e->getMessage(), $contains), "mong đợi chứa: $contains"); }
}
function expect_db_block(PDO $pdo, string $sql, array $params, string $label): void {
    $pdo->beginTransaction();
    try { db_exec($pdo, $sql, $params); check($label, false, 'database không chặn'); }
    catch (PDOException $e) {
        preg_match('/(chk_[a-z_]+)/', $e->getMessage(), $m);
        check("$label → database chặn (mã {$e->errorInfo[1]}" . (isset($m[1]) ? ", ràng buộc {$m[1]}" : '') . ')', true);
    }
    if ($pdo->inTransaction()) $pdo->rollBack();
}
function title(string $t): void { echo "\n== $t\n"; }
function table(array $head, array $rows): void {
    $w = array_map('mb_strlen', $head);
    foreach ($rows as $r) foreach (array_values($r) as $i => $c) $w[$i] = max($w[$i], mb_strlen((string)$c));
    $line = fn($r) => '  | ' . implode(' | ', array_map(fn($c, $i) => (string)$c . str_repeat(' ', $w[$i] - mb_strlen((string)$c)), array_values($r), array_keys(array_values($r)))) . ' |';
    echo $line($head), "\n  |", implode('|', array_map(fn($x) => str_repeat('-', $x + 2), $w)), "|\n";
    foreach ($rows as $r) echo $line($r), "\n";
}
function stock_row(PDO $pdo, int $pid): array {
    $p = db_row($pdo, "SELECT stock_quantity s, reserved_quantity r FROM products WHERE id = ?", [$pid]);
    return [(float)$p['s'], (float)$p['r'], (float)$p['s'] - (float)$p['r']];
}
function create_test_product(PDO $pdo, string $name, float $stock, float $base, array $tiers = []): int {
    $id = db_insert($pdo, "INSERT INTO products (supplier_id, category_id, province_id, name, slug, unit, base_price, stock_quantity, min_order_qty, harvest_date)
                           VALUES (1, 8, 26, ?, ?, 'kg', ?, ?, 1, CURDATE())", [$name, 'kiem-thu-' . bin2hex(random_bytes(5)), $base, $stock]);
    foreach ($tiers as $min => $price) db_exec($pdo, "INSERT INTO bulk_prices (product_id, min_quantity, unit_price) VALUES (?, ?, ?)", [$id, $min, $price]);
    return $id;
}
function lines_text(array $lines): string {
    return implode(' + ', array_map(fn($l) => qty_text($l[0]) . ' × ' . number_format($l[1], 0, ',', '.') . " ({$l[2]})", $lines));
}

// Người dùng trong dữ liệu demo
const SUP1_USER = 2;    // HTX Đơn Dương (supplier 1)
const SUP4_USER = 5;    // Nông trại Mộc Châu Xanh (supplier 4)
const SUP5_USER = 6;    // Phân phối Nông sản Miền Bắc (supplier 5)
const ADMIN_USER = 1;
$buyers = [1 => [11, 1], 2 => [12, 3], 3 => [13, 4], 4 => [14, 5]];   // buyer_id => [user_id, address_id]

echo "Server: " . db_one($pdo, "SELECT VERSION()") . "\n";
$runScenario = function (string $name, callable $fn) {
    try { $fn(); } catch (Throwable $e) { check("$name: lỗi không mong đợi", false, get_class($e) . ': ' . $e->getMessage()); }
};

// =========================================================== 1. Giữ chỗ
$runScenario('Kịch bản 1', function () use ($pdo, $buyers) {
    title('Kịch bản 1 – Giữ chỗ tồn kho (góp ý 2.1, BR08, BR24, BR35)');
    $pid = create_test_product($pdo, 'Cà chua kiểm thử giữ chỗ', 100, 20000);
    $rows = [];
    $snap = function (string $ev) use (&$rows, $pdo, $pid) { [$s, $r, $a] = stock_row($pdo, $pid); $rows[] = [count($rows) + 1, $ev, $s, $r, $a]; };
    $snap('Ban đầu');
    [$oa] = place_order($pdo, 1, $buyers[1][1], 'cod', [$pid => 80]);
    $snap('Buyer A đặt 80 kg, đơn Chờ xác nhận');
    expect_biz(fn() => place_order($pdo, 2, $buyers[2][1], 'cod', [$pid => 80]), 'chỉ còn có thể đặt 20 kg', 'Buyer B đặt 80 kg bị chặn ngay khi đặt');
    $snap('Buyer B đặt 80 kg: bị chặn');
    [$ob] = place_order($pdo, 2, $buyers[2][1], 'cod', [$pid => 20]);
    $snap('Buyer B đặt 20 kg');
    expect_biz(fn() => supplier_set_stock($pdo, $pid, SUP1_USER, 90), 'đang có 100 kg giữ chỗ', 'Supplier giảm tồn kho xuống 90 kg bị chặn (BR35)');
    expect_db_block($pdo, "UPDATE products SET stock_quantity = 90 WHERE id = ?", [$pid], 'Sửa thẳng database xuống 90 kg');
    confirm_order($pdo, $oa, SUP1_USER);
    $snap('Supplier xác nhận đơn A (trừ kho)');
    cancel_order($pdo, $ob, 'supplier', SUP1_USER, 'Không giao kịp trong tuần');
    $snap('Supplier từ chối đơn B (trả chỗ giữ)');
    cancel_order($pdo, $oa, 'buyer', $buyers[1][0], 'Đổi thực đơn');
    $snap('Buyer A hủy đơn đã xác nhận, chưa thanh toán (hoàn kho)');
    table(['Bước', 'Sự kiện', 'Tồn kho', 'Giữ chỗ', 'Có thể đặt'], $rows);
    $expect = [[100, 0, 100], [100, 80, 20], [100, 80, 20], [100, 100, 0], [20, 20, 0], [20, 0, 20], [100, 0, 100]];
    check('Số liệu từng bước đúng như bảng ví dụ', array_map(fn($r) => [$r[2], $r[3], $r[4]], $rows) == $expect);
    check('Đơn B ở trạng thái Bị từ chối, đơn A ở trạng thái Đã hủy',
          db_one($pdo, "SELECT status FROM orders WHERE id = ?", [$ob]) === 'rejected' && db_one($pdo, "SELECT status FROM orders WHERE id = ?", [$oa]) === 'cancelled');
});

// =========================================================== 2. Đặt đồng thời
$runScenario('Kịch bản 2', function () use ($pdo, $dsn, $user, $pass, $buyers) {
    title('Kịch bản 2 – Hai Buyer bấm đặt 80 kg cùng lúc, tồn kho 100 kg (hai tiến trình PHP thật)');
    $pid = create_test_product($pdo, 'Cà chua kiểm thử đặt đồng thời', 100, 20000);
    $run = function (string $mode) use ($dsn, $user, $pass, $pid, $buyers): array {
        $start = microtime(true) + 0.6; $procs = []; $pipes = [];
        foreach ([1, 2] as $i => $b) {
            $cmd = [PHP_BINARY, __FILE__, "--child=$mode", $dsn, (string)$user, (string)$pass, (string)$pid, '80', (string)$b, (string)$buyers[$b][1], sprintf('%.4f', $start), '400'];
            $procs[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
        }
        $res = [];
        foreach ($procs as $i => $p) { $res[$i] = json_decode(stream_get_contents($pipes[$i][1]), true) ?: ['ok' => false, 'msg' => stream_get_contents($pipes[$i][2]), 'ms' => 0]; proc_close($p); }
        return $res;
    };
    // Cách sai: đọc rồi ghi không điều kiện -> ràng buộc CHECK của database là lớp chặn cuối cùng
    $r = $run('sai');
    table(['Tiến trình', 'Cách làm sai (đọc, kiểm tra, rồi ghi)', 'Thời gian'], [[1, $r[0]['msg'], $r[0]['ms'] . ' ms'], [2, $r[1]['msg'], $r[1]['ms'] . ' ms']]);
    check('Cách sai: cả hai đều qua bước kiểm tra trong PHP, nhưng database chỉ cho một tiến trình ghi',
          count(array_filter($r, fn($x) => $x['ok'])) === 1 && str_contains(implode(' ', array_column($r, 'msg')), 'Database chặn'));
    db_exec($pdo, "UPDATE products SET reserved_quantity = 0 WHERE id = ?", [$pid]);   // dọn phần ghi của cách sai (không có đơn đi kèm)
    // Cách đúng: khóa dòng nông sản + UPDATE có điều kiện
    $r = $run('dung');
    table(['Tiến trình', 'Cách làm đúng (place_order)', 'Thời gian'], [[1, $r[0]['msg'], $r[0]['ms'] . ' ms'], [2, $r[1]['msg'], $r[1]['ms'] . ' ms']]);
    $okCount = count(array_filter($r, fn($x) => $x['ok']));
    $loser  = array_values(array_filter($r, fn($x) => !$x['ok']))[0] ?? ['msg' => '', 'ms' => 0];
    $winner = array_values(array_filter($r, fn($x) => $x['ok']))[0] ?? ['msg' => '', 'ms' => 0];
    check('Cách đúng: đúng một đơn 80 kg được tạo, tiến trình kia nhận thông báo chỉ còn 20 kg',
          $okCount === 1 && str_contains($loser['msg'], 'chỉ còn có thể đặt 20 kg'));
    check("Tiến trình đến sau phải chờ tiến trình đầu commit rồi mới đọc số liệu ({$winner['ms']} ms so với {$loser['ms']} ms)",
          $loser['ms'] >= $winner['ms'] + 300);
    [$s, $res, $a] = stock_row($pdo, $pid);
    check("Sau cùng: tồn kho $s, giữ chỗ $res, có thể đặt $a", [$s, $res, $a] == [100.0, 80.0, 20.0]);
});

// =========================================================== 3. Tách giá dư thừa
$runScenario('Kịch bản 3', function () use ($pdo, $buyers) {
    title('Kịch bản 3 – Giá dư thừa và giá bậc thang (góp ý 2.4, BR10)');
    $pid = create_test_product($pdo, 'Cà chua kiểm thử tách giá', 500, 15000, [100 => 12000]);
    $sid = create_surplus($pdo, $pid, SUP1_USER, 100, 10000, date('Y-m-d H:i:s', strtotime('-1 hour')), date('Y-m-d H:i:s', strtotime('+2 days')));
    echo "  Nông sản: niêm yết 15.000 đ/kg, bậc từ 100 kg 12.000 đ/kg; đợt dư thừa còn 100 kg, giá 10.000 đ/kg\n";
    $rows = [];
    foreach ([80, 100, 150] as $q) { $pv = preview_price($pdo, $pid, $q); $rows[] = [qty_text($q), lines_text($pv['lines']), money($pv['total'])]; }
    $p150 = preview_price($pdo, $pid, 150);
    table(['Mua', 'Tách dòng', 'Thành tiền'], $rows);
    check('Mua 150 kg: 100 kg × 10.000 + 50 kg × 12.000 = 1.600.000 đ (cách cũ tính cả dòng 12.000 = 1.800.000 đ)', $p150['total'] == 1600000.0 && count($p150['lines']) === 2);
    [$oid] = place_order($pdo, 1, $buyers[1][1], 'cod', [$pid => 150]);
    $d = db_all($pdo, "SELECT quantity, unit_price, price_type, surplus_id FROM order_details WHERE order_id = ? ORDER BY id", [$oid]);
    check('Đơn lưu 2 dòng chi tiết: dòng dư thừa gắn surplus_id và dòng giá bậc thang',
          count($d) === 2 && $d[0]['price_type'] === 'surplus' && (int)$d[0]['surplus_id'] === $sid && $d[1]['price_type'] === 'bulk' && $d[1]['surplus_id'] === null);
    $s = db_row($pdo, "SELECT remaining_quantity, reserved_quantity FROM surplus_products WHERE id = ?", [$sid]);
    check('Đơn chờ xác nhận giữ chỗ 100 kg số dư, số dư có thể đặt còn 0', (float)$s['reserved_quantity'] == 100.0 && (float)$s['remaining_quantity'] == 100.0);
    $other = preview_price($pdo, $pid, 150);
    check('Buyer khác mua 150 kg lúc này: ' . lines_text($other['lines']) . ' = ' . money($other['total']), $other['total'] == 1800000.0);
    confirm_order($pdo, $oid, SUP1_USER);
    $s = db_row($pdo, "SELECT remaining_quantity, reserved_quantity FROM surplus_products WHERE id = ?", [$sid]);
    check('Xác nhận: số dư còn lại 0, tồn kho 350 kg', (float)$s['remaining_quantity'] == 0.0 && stock_row($pdo, $pid)[0] == 350.0);
    cancel_order($pdo, $oid, 'supplier', SUP1_USER, 'Lô hàng bị dập khi vận chuyển nội bộ');
    $again = preview_price($pdo, $pid, 150);
    check('Supplier hủy đơn đã xác nhận: hoàn 150 kg tồn kho và 100 kg số dư, giá dư thừa áp dụng lại', stock_row($pdo, $pid)[0] == 500.0 && $again['total'] == 1600000.0);
    close_surplus($pdo, $sid, SUP1_USER);
    check('Supplier kết thúc đợt sớm: 150 kg tính hoàn toàn theo giá bậc thang', preview_price($pdo, $pid, 150)['total'] == 1800000.0);
});

// =========================================================== 4. RFQ nhiều dòng, nhiều nhà cung cấp
$runScenario('Kịch bản 4', function () use ($pdo, $buyers) {
    title('Kịch bản 4 – RFQ 3 dòng, 2 nhà cung cấp chốt (góp ý 2.5, BR16–BR22)');
    [$bu, $ba] = $buyers[3];
    $stock0 = ['p1' => stock_row($pdo, 1), 'p15' => stock_row($pdo, 15), 'p16' => stock_row($pdo, 16)];
    $rfq = create_rfq($pdo, 3, ['title' => 'Rau củ cho dây chuyền chế biến (kiểm thử)', 'needed_by' => date('Y-m-d', strtotime('+10 days')),
                                'expires_at' => date('Y-m-d H:i:s', strtotime('+3 days')), 'address_id' => $ba],
        [['category_id' => 8, 'name' => 'Cà chua', 'quantity' => 500, 'target_price' => 13000],
         ['category_id' => 9, 'name' => 'Khoai tây', 'quantity' => 300],
         ['category_id' => 9, 'name' => 'Hành tây', 'quantity' => 200]], [1, 5, 4]);
    [$i1, $i2, $i3] = array_map('intval', array_column(db_all($pdo, "SELECT id FROM rfq_items WHERE rfq_id = ? ORDER BY sort_order", [$rfq]), 'id'));
    $deliv = date('Y-m-d', strtotime('+7 days'));
    $qa = submit_quotation($pdo, $rfq, SUP1_USER, [$i1 => [500, 12500, 1], $i2 => [200, 9000, null]], $deliv, 'A: cà chua beef + khoai tây');
    $qb = submit_quotation($pdo, $rfq, SUP5_USER, [$i2 => [150, 8800, 16], $i3 => [200, 11000, 15]], $deliv, 'B: khoai tây + hành tây');
    $qc = submit_quotation($pdo, $rfq, SUP4_USER, [$i3 => [200, 11500, null]], $deliv, 'C: chỉ có hành tây');
    expect_biz(fn() => submit_quotation($pdo, $rfq, SUP1_USER, [$i3 => [10, 9000, null]], $deliv, 'lần 2'), 'một báo giá', 'Supplier A gửi báo giá thứ hai bị chặn');
    $ful = fn() => array_map(fn($r) => (float)$r, array_column(db_all($pdo, "SELECT fulfilled_quantity f FROM rfq_items WHERE rfq_id = ? ORDER BY sort_order", [$rfq]), 'f'));
    $state = [];
    $st = function (string $ev) use (&$state, $pdo, $rfq, $ful) { $f = $ful(); $state[] = [$ev, $f[0] . '/500', $f[1] . '/300', $f[2] . '/200', db_one($pdo, "SELECT status FROM rfqs WHERE id = ?", [$rfq])]; };
    $st('3 báo giá đã gửi (A, B, C)');
    $oa = accept_quotation($pdo, $qa, $bu, $ba, 'bank_transfer');
    $st('Chấp nhận A → đơn ' . db_one($pdo, "SELECT code FROM orders WHERE id = ?", [$oa]));
    expect_biz(fn() => accept_quotation($pdo, $qb, $bu, $ba, 'bank_transfer'), 'chỉ còn thiếu 100 kg', 'Chấp nhận B (khoai tây 150 kg) bị chặn');
    negotiate($pdo, $qb, 'buyer', $bu, 'counter', [$i2 => [100, 8800, 16], $i3 => [200, 10800, 15]], $deliv, 'Chỉ còn thiếu 100 kg khoai tây; hành tây xin 10.800 đ');
    negotiate($pdo, $qb, 'supplier', SUP5_USER, 'agree', null, null, 'Đồng ý');
    $st('Buyer trả giá B: khoai tây 100 kg; B đồng ý (vòng 3)');
    $ob = accept_quotation($pdo, $qb, $bu, $ba, 'cod');
    $st('Chấp nhận B → đơn ' . db_one($pdo, "SELECT code FROM orders WHERE id = ?", [$ob]));
    table(['Sự kiện', 'Cà chua', 'Khoai tây', 'Hành tây', 'RFQ'], $state);
    check('Sau khi chốt A và B: đủ 500/300/200, RFQ chuyển Đã chốt đủ', $ful() == [500.0, 300.0, 200.0] && db_one($pdo, "SELECT status FROM rfqs WHERE id = ?", [$rfq]) === 'completed');
    check('Báo giá C còn mở chuyển Không được chọn', db_one($pdo, "SELECT status FROM quotations WHERE id = ?", [$qc]) === 'not_selected');
    check('Tổng tiền đơn A = 500 × 12.500 + 200 × 9.000 = 8.050.000 đ, đơn B = 100 × 8.800 + 200 × 10.800 = 3.040.000 đ',
          (float)db_one($pdo, "SELECT total_amount FROM orders WHERE id = ?", [$oa]) == 8050000.0 && (float)db_one($pdo, "SELECT total_amount FROM orders WHERE id = ?", [$ob]) == 3040000.0);
    check('Dòng có liên kết nông sản trừ kho ngay: cà chua -500, khoai tây -100, hành tây -200 (không đụng 1.000 kg hành tây đang giữ chỗ)',
          stock_row($pdo, 1)[0] == $stock0['p1'][0] - 500 && stock_row($pdo, 16)[0] == $stock0['p16'][0] - 100 && stock_row($pdo, 15)[0] == $stock0['p15'][0] - 200
          && stock_row($pdo, 15)[1] == $stock0['p15'][1]);
    expect_db_block($pdo, "UPDATE rfq_items SET fulfilled_quantity = quantity + 1 WHERE id = ?", [$i2], 'Ghi thẳng số lượng đã chốt vượt yêu cầu');
    // Chuỗi liên kết RFQ → báo giá → đơn hàng
    $chain = db_all($pdo, "SELECT o.code, ri.product_name item, q.code qcode, n.round_no, d.product_name, d.quantity, d.unit_price, d.stock_deducted
                           FROM orders o JOIN order_details d ON d.order_id = o.id
                           JOIN quotation_items qi ON qi.id = d.quotation_item_id JOIN negotiation_histories n ON n.id = qi.negotiation_id
                           JOIN quotations q ON q.id = n.quotation_id AND q.id = o.quotation_id JOIN rfq_items ri ON ri.id = qi.rfq_item_id
                           WHERE o.id IN (?, ?) ORDER BY o.id, ri.sort_order", [$oa, $ob]);
    table(['Đơn', 'Dòng RFQ', 'Báo giá', 'Vòng', 'Tên trong đơn', 'SL', 'Đơn giá', 'Trừ kho'],
          array_map(fn($r) => [$r['code'], $r['item'], $r['qcode'], $r['round_no'], $r['product_name'], (float)$r['quantity'], number_format((float)$r['unit_price'], 0, ',', '.'), $r['stock_deducted']], $chain));
    check('Mỗi dòng đơn trỏ về đúng dòng báo giá của vòng cuối (A vòng 1, B vòng 3)', count($chain) === 4 && $chain[0]['round_no'] == 1 && $chain[2]['round_no'] == 3);
    cancel_order($pdo, $ob, 'buyer', $bu, 'Đổi kế hoạch sản xuất');
    check('Buyer hủy đơn B (đã xác nhận, chưa thanh toán): hoàn kho, số lượng đã chốt còn 500/200/0', $ful() == [500.0, 200.0, 0.0]
          && stock_row($pdo, 15)[0] == $stock0['p15'][0] && stock_row($pdo, 16)[0] == $stock0['p16'][0]);
    check('RFQ đã chốt đủ không mở lại; báo giá C vẫn là Không được chọn',
          db_one($pdo, "SELECT status FROM rfqs WHERE id = ?", [$rfq]) === 'completed' && db_one($pdo, "SELECT status FROM quotations WHERE id = ?", [$qc]) === 'not_selected');
});

// =========================================================== 5. Hủy đơn, thanh toán, hóa đơn
$runScenario('Kịch bản 5', function () use ($pdo, $buyers) {
    title('Kịch bản 5 – Quyền hủy đơn, thanh toán và hóa đơn (góp ý 2.2, 2.3, 2.6)');
    $vn = ['pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'preparing' => 'Đang chuẩn bị', 'shipping' => 'Đang giao', 'completed' => 'Hoàn thành',
           'unpaid' => 'Chưa thanh toán', 'failed' => 'Thất bại', 'pending_verification' => 'Chờ đối soát', 'processing' => 'Đang xử lý', 'paid' => 'Đã thanh toán'];
    $cases = [['pending', 'unpaid'], ['confirmed', 'unpaid'], ['confirmed', 'failed'], ['confirmed', 'processing'], ['confirmed', 'pending_verification'],
              ['confirmed', 'paid'], ['preparing', 'unpaid'], ['preparing', 'paid'], ['shipping', 'unpaid'], ['shipping', 'paid'], ['completed', 'paid']];
    $expected = ['YYY', 'YYY', 'YYY', 'NNN', 'NNN', 'NYY', 'NYY', 'NYY', 'NNN', 'NNN', 'NNN'];
    $rows = []; $got = [];
    foreach ($cases as [$s, $p]) {
        $r = ''; $cells = [];
        foreach (['buyer', 'supplier', 'admin'] as $role) {
            $ok = cancel_denied_reason($role, $s, $p) === null; $r .= $ok ? 'Y' : 'N';
            $cells[] = $ok ? ($role === 'supplier' && $s === 'pending' ? 'Được (Từ chối)' : 'Được') : 'Không';
        }
        $got[] = $r; $rows[] = array_merge([$vn[$s], $vn[$p]], $cells);
    }
    table(['Trạng thái đơn', 'Thanh toán', 'Buyer', 'Supplier', 'Admin'], $rows);
    check('Bảng quyền hủy khớp mục 7.1 (11 trường hợp × 3 vai trò)', $got === $expected);

    $pid = create_test_product($pdo, 'Cà chua kiểm thử thanh toán', 1000, 20000);
    // D: trực tuyến, chưa xác nhận đã muốn trả tiền; Buyer hủy đơn chờ xác nhận không cần lý do
    [$od] = place_order($pdo, 2, $buyers[2][1], 'online', [$pid => 10]);
    expect_biz(fn() => online_start($pdo, $od, $buyers[2][0]), 'đã được xác nhận', 'Trả tiền trực tuyến khi đơn còn Chờ xác nhận bị chặn (BR29)');
    cancel_order($pdo, $od, 'buyer', $buyers[2][0], null);
    $o = db_row($pdo, "SELECT status, payment_status, cancel_reason FROM orders WHERE id = ?", [$od]);
    check("Buyer hủy đơn chờ xác nhận không nhập lý do → {$o['status']}, thanh toán {$o['payment_status']}, lý do mặc định \"{$o['cancel_reason']}\"",
          $o['status'] === 'cancelled' && $o['payment_status'] === 'cancelled');
    // E: trực tuyến thất bại, trả lại thành công, rồi Supplier hủy khi đang chuẩn bị
    [$oe] = place_order($pdo, 2, $buyers[2][1], 'online', [$pid => 20]);
    confirm_order($pdo, $oe, SUP1_USER);
    $p1 = online_start($pdo, $oe, $buyers[2][0]); online_result($pdo, $p1, false);
    $p2 = online_start($pdo, $oe, $buyers[2][0]); online_result($pdo, $p2, true);
    check('Thanh toán lần 1 thất bại, lần 2 thành công: 2 bản ghi thanh toán, 1 hóa đơn',
          $p1 !== $p2 && (int)db_one($pdo, "SELECT COUNT(*) FROM payments WHERE order_id = ?", [$oe]) === 2 && (int)db_one($pdo, "SELECT COUNT(*) FROM invoices WHERE order_id = ?", [$oe]) === 1);
    expect_biz(fn() => online_result($pdo, $p2, true), 'đã được xử lý', 'Cổng gọi lại lần hai (bấm Back) không xử lý lại');
    expect_biz(fn() => tx($pdo, fn() => issue_invoice($pdo, $oe, $p2)), 'tối đa một hóa đơn', 'Tạo hóa đơn thứ hai cho cùng đơn bị chặn');
    expect_biz(fn() => cancel_order($pdo, $oe, 'buyer', $buyers[2][0], 'Muốn hủy'), 'liên hệ', 'Buyer tự hủy đơn đã thanh toán bị chặn');
    supplier_advance($pdo, $oe, SUP1_USER, 'preparing');
    expect_biz(fn() => cancel_order($pdo, $oe, 'supplier', SUP1_USER, ''), 'lý do', 'Supplier hủy không nhập lý do bị chặn');
    cancel_order($pdo, $oe, 'supplier', SUP1_USER, 'Mưa lớn, không thu hoạch kịp');
    $inv = db_row($pdo, "SELECT invoice_no, status FROM invoices WHERE order_id = ?", [$oe]);
    check("Supplier hủy đơn đang chuẩn bị đã thanh toán: thanh toán Đã hoàn tiền, hóa đơn {$inv['invoice_no']} chuyển Đã hủy",
          db_one($pdo, "SELECT payment_status FROM orders WHERE id = ?", [$oe]) === 'refunded' && $inv['status'] === 'voided');
    // F: chuyển khoản chờ đối soát thì không ai hủy được; Admin đối soát rồi đơn đi hết vòng đời
    [$of] = place_order($pdo, 4, $buyers[4][1], 'bank_transfer', [$pid => 30]);
    confirm_order($pdo, $of, SUP1_USER);
    transfer_report($pdo, $of, $buyers[4][0], 'FT-KT-0001');
    expect_biz(fn() => cancel_order($pdo, $of, 'buyer', $buyers[4][0], 'x'), 'chờ kết quả', 'Buyer hủy khi đang Chờ đối soát bị chặn');
    expect_biz(fn() => cancel_order($pdo, $of, 'supplier', SUP1_USER, 'x'), 'chờ kết quả', 'Supplier hủy khi đang Chờ đối soát bị chặn');
    transfer_verify($pdo, $of, 'admin', ADMIN_USER, true);
    foreach (['preparing', 'shipping', 'completed'] as $to) supplier_advance($pdo, $of, SUP1_USER, $to);
    expect_biz(fn() => cancel_order($pdo, $of, 'admin', ADMIN_USER, 'Khiếu nại'), 'không hủy được', 'Admin hủy đơn đã hoàn thành bị chặn');
    check('Chuyển khoản: hóa đơn tạo lúc Admin xác nhận đã nhận tiền',
          (int)db_one($pdo, "SELECT COUNT(*) FROM invoices i JOIN payments p ON p.id = i.payment_id WHERE i.order_id = ? AND p.verified_by = ?", [$of, ADMIN_USER]) === 1);
    // G: COD – hóa đơn tạo khi hoàn thành và xác nhận đã thu tiền
    [$og] = place_order($pdo, 1, $buyers[1][1], 'cod', [$pid => 40]);
    confirm_order($pdo, $og, SUP1_USER);
    supplier_advance($pdo, $og, SUP1_USER, 'preparing'); supplier_advance($pdo, $og, SUP1_USER, 'shipping');
    check('COD đang giao: chưa có hóa đơn', (int)db_one($pdo, "SELECT COUNT(*) FROM invoices WHERE order_id = ?", [$og]) === 0);
    expect_biz(fn() => supplier_advance($pdo, $og, SUP1_USER, 'completed', false), 'đã thu tiền', 'Hoàn thành đơn COD mà không xác nhận thu tiền bị chặn');
    supplier_advance($pdo, $og, SUP1_USER, 'completed', true);
    check('COD hoàn thành + đã thu tiền: thanh toán Đã thanh toán, có 1 hóa đơn',
          db_one($pdo, "SELECT payment_status FROM orders WHERE id = ?", [$og]) === 'paid' && (int)db_one($pdo, "SELECT COUNT(*) FROM invoices WHERE order_id = ?", [$og]) === 1);
    // H: đơn trả trước chưa thanh toán không được chuyển Đang giao
    [$oh] = place_order($pdo, 1, $buyers[1][1], 'online', [$pid => 15]);
    confirm_order($pdo, $oh, SUP1_USER); supplier_advance($pdo, $oh, SUP1_USER, 'preparing');
    expect_biz(fn() => supplier_advance($pdo, $oh, SUP1_USER, 'shipping'), 'BR28', 'Đơn trả trước chưa thanh toán chuyển Đang giao bị chặn');
    cancel_order($pdo, $oh, 'admin', ADMIN_USER, 'Buyer báo không còn nhu cầu, hai bên đồng ý hủy');
    [$s, $r, $a] = stock_row($pdo, $pid);
    check("Tồn kho cuối = 1000 - 30 - 40 = 930 kg, không còn giữ chỗ (thực tế: $s, giữ chỗ $r)", $s == 930.0 && $r == 0.0);
});

// =========================================================== 6. RFQ hết hạn
$runScenario('Kịch bản 6', function () use ($pdo, $buyers) {
    title('Kịch bản 6 – RFQ hết hạn: kiểm tra trong transaction và cập nhật trạng thái kiểu "lười" (UC-X05)');
    [$bu, $ba] = $buyers[4];
    $rfq = create_rfq($pdo, 4, ['title' => 'Xà lách cho cửa hàng (kiểm thử hết hạn)', 'needed_by' => date('Y-m-d', strtotime('+5 days')),
                                'expires_at' => date('Y-m-d H:i:s', strtotime('+1 day')), 'address_id' => $ba],
        [['category_id' => 7, 'name' => 'Xà lách', 'quantity' => 100]], [1]);
    $item = (int)db_one($pdo, "SELECT id FROM rfq_items WHERE rfq_id = ?", [$rfq]);
    $qid = submit_quotation($pdo, $rfq, SUP1_USER, [$item => [100, 30000, null]], date('Y-m-d', strtotime('+3 days')), 'Xà lách thủy canh');
    db_exec($pdo, "UPDATE rfqs SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE id = ?", [$rfq]);   // giả lập thời gian trôi qua
    check('Ngay sau thời điểm hết hạn, khi chưa ai mở trang: RFQ vẫn lưu Đang nhận báo giá', db_one($pdo, "SELECT status FROM rfqs WHERE id = ?", [$rfq]) === 'open');
    expect_biz(fn() => accept_quotation($pdo, $qid, $bu, $ba, 'cod'), 'đã hết hạn', 'Chấp nhận báo giá bị chặn nhờ kiểm tra lại trong transaction');
    expect_biz(fn() => negotiate($pdo, $qid, 'buyer', $bu, 'counter', [$item => [100, 28000, null]], null, 'giảm giá'), 'đã hết hạn', 'Trả giá cũng bị chặn');
    $n = expire_rfqs($pdo);
    $r = db_row($pdo, "SELECT status, closed_at, expires_at FROM rfqs WHERE id = ?", [$rfq]);
    check("Đầu request kế tiếp: expire_rfqs() cập nhật $n RFQ → {$r['status']}, closed_at = expires_at", $n === 1 && $r['status'] === 'expired' && $r['closed_at'] === $r['expires_at']);
    check('Báo giá còn mở chuyển Không được chọn; Buyer và Supplier có thông báo',
          db_one($pdo, "SELECT status FROM quotations WHERE id = ?", [$qid]) === 'not_selected'
          && (int)db_one($pdo, "SELECT COUNT(*) FROM notifications WHERE type IN ('rfq_expired','quotation_closed') AND link LIKE ?", ["%rfqs.php?id=$rfq"]) === 2);
    check('Chạy lại expire_rfqs() không đổi gì thêm', expire_rfqs($pdo) === 0);
});

// =========================================================== 7. Chấm điểm gợi ý
$runScenario('Kịch bản 7', function () {
    title('Kịch bản 7 – Kiểm tra lại ví dụ chấm điểm gợi ý ở mục 8.7');
    $needed = date('Y-m-d', strtotime('+7 days'));
    $line = ['quantity' => 500.0, 'target_price' => 13000.0, 'needed_by' => $needed];
    $a = match_score(['name_match' => true, 'quality_ok' => true, 'available' => 300.0, 'price' => 13500.0, 'same_province' => true, 'same_region' => true,
                      'available_date' => date('Y-m-d'), 'rating_avg' => 4.6, 'rating_count' => 5], $line);
    $b = match_score(['name_match' => true, 'quality_ok' => true, 'available' => 800.0, 'price' => 11500.0, 'same_province' => false, 'same_region' => false,
                      'available_date' => date('Y-m-d', strtotime($needed . ' +10 days')), 'rating_avg' => 0.0, 'rating_count' => 0], $line);
    $fmt = fn($x) => rtrim(rtrim(number_format($x, 4, ',', '.'), '0'), ',');
    $rows = [];
    foreach (MATCH_WEIGHTS as $k => $w) $rows[] = ["S_$k ($w)", $fmt($a['criteria'][$k]), $fmt($w * $a['criteria'][$k]), $fmt($b['criteria'][$k]), $fmt($w * $b['criteria'][$k])];
    $rows[] = ['Điểm D', '', $fmt($a['raw']) . ' → ' . number_format($a['score'], 1, ',', '.'), '', $fmt($b['raw']) . ' → ' . number_format($b['score'], 1, ',', '.')];
    table(['Tiêu chí (trọng số)', 'A', 'A × trọng số', 'B', 'B × trọng số'], $rows);
    check('A = 88,4 và B = 76,0 đúng như tài liệu', $a['score'] == 88.4 && $b['score'] == 76.0);
});

// =========================================================== 8. Số dư không vượt tồn kho thực tế
$runScenario('Kịch bản 8', function () use ($pdo, $buyers) {
    title('Kịch bản 8 – Số dư của đợt dư thừa không vượt tồn kho thực tế (góp ý ERD 1.4, BR09, BR35)');
    $pid = create_test_product($pdo, 'Cà chua kiểm thử số dư và tồn kho', 500, 15000);
    $sid = create_surplus($pdo, $pid, SUP1_USER, 100, 10000, date('Y-m-d H:i:s', strtotime('-1 hour')), date('Y-m-d H:i:s', strtotime('+2 days')));
    $inv = function () use ($pdo, $pid): array {     // [số dư chưa bán của đợt chưa kết thúc, có thể đặt của nông sản]
        $r = db_row($pdo, "SELECT p.stock_quantity - p.reserved_quantity AS avail,
                                  COALESCE((SELECT s.remaining_quantity - s.reserved_quantity FROM surplus_products s
                                            WHERE s.product_id = p.id AND s.is_closed = 0 AND s.end_at > NOW()), 0) AS pool
                           FROM products p WHERE p.id = ?", [$pid]);
        return [(float)$r['pool'], (float)$r['avail']];
    };
    expect_biz(fn() => create_surplus($pdo, $pid, SUP1_USER, 50, 9000, date('Y-m-d H:i:s'), date('Y-m-d H:i:s', strtotime('+1 day'))), 'chưa kết thúc', 'Tạo đợt thứ hai khi đợt đầu chưa kết thúc bị chặn');
    [$bu, $ba] = $buyers[3];
    $rfq = create_rfq($pdo, 3, ['title' => 'Cà chua cho bếp ăn công nghiệp (kiểm thử)', 'needed_by' => date('Y-m-d', strtotime('+10 days')),
                                'expires_at' => date('Y-m-d H:i:s', strtotime('+3 days')), 'address_id' => $ba],
        [['category_id' => 8, 'name' => 'Cà chua', 'quantity' => 450]], [1]);
    $item = (int)db_one($pdo, "SELECT id FROM rfq_items WHERE rfq_id = ?", [$rfq]);
    expect_biz(fn() => submit_quotation($pdo, $rfq, SUP1_USER, [$item => [450, 12000, $pid]], date('Y-m-d', strtotime('+5 days')), 'x'),
               'chỉ còn 400 kg', 'Báo giá 450 kg liên kết nông sản bị chặn: 100 kg đang dành cho đợt dư thừa');
    $qid = submit_quotation($pdo, $rfq, SUP1_USER, [$item => [400, 12000, $pid]], date('Y-m-d', strtotime('+5 days')), 'Giao một lần');
    accept_quotation($pdo, $qid, $bu, $ba, 'cod');
    [$pool, $avail] = $inv();
    check("Chấp nhận báo giá 400 kg: tồn kho còn 100 kg, số dư chưa bán $pool kg ≤ có thể đặt $avail kg", $pool == 100.0 && $avail == 100.0);
    expect_biz(fn() => supplier_set_stock($pdo, $pid, SUP1_USER, 50), 'dành cho đợt dư thừa', 'Supplier giảm tồn kho xuống 50 kg bị chặn');
    [$o1] = place_order($pdo, 1, $buyers[1][1], 'cod', [$pid => 100]);
    $d = db_all($pdo, "SELECT price_type, quantity FROM order_details WHERE order_id = ?", [$o1]);
    check('Buyer mua 100 kg: cả 100 kg lấy từ đợt dư thừa với giá ưu đãi', count($d) === 1 && $d[0]['price_type'] === 'surplus' && (float)$d[0]['quantity'] == 100.0);
    expect_biz(fn() => place_order($pdo, 2, $buyers[2][1], 'cod', [$pid => 1]), 'chỉ còn có thể đặt 0 kg', 'Buyer khác đặt thêm 1 kg bị chặn');
    cancel_order($pdo, $o1, 'buyer', $buyers[1][0], null);
    close_surplus($pdo, $sid, SUP1_USER);
    supplier_set_stock($pdo, $pid, SUP1_USER, 50);
    [$pool, $avail] = $inv();
    check('Kết thúc đợt sớm: phần dư trở về tồn kho thường, Supplier giảm được tồn kho xuống 50 kg', $pool == 0.0 && $avail == 50.0);
});

// =========================================================== 9. Địa chỉ mặc định, quyền đánh giá
$runScenario('Kịch bản 9', function () use ($pdo, $buyers) {
    title('Kịch bản 9 – Địa chỉ mặc định và quyền đánh giá (góp ý ERD 2.2, 2.6)');
    $defaults = fn() => array_map('intval', array_column(db_all($pdo, "SELECT id FROM buyer_addresses WHERE buyer_id = 1 AND is_default = 1"), 'id'));
    set_default_address($pdo, 1, 2);
    check('Đổi địa chỉ mặc định của Buyer 1 sang địa chỉ 2: đúng một địa chỉ mặc định', $defaults() === [2]);
    expect_biz(fn() => set_default_address($pdo, 1, 3), 'không thuộc', 'Chọn địa chỉ của Buyer khác làm mặc định bị chặn');
    set_default_address($pdo, 1, 1);
    check('Đổi lại về địa chỉ 1', $defaults() === [1]);
    $pid = create_test_product($pdo, 'Cà chua kiểm thử đánh giá', 200, 20000);
    [$done] = place_order($pdo, 1, $buyers[1][1], 'cod', [$pid => 10]);
    confirm_order($pdo, $done, SUP1_USER);
    foreach (['preparing', 'shipping'] as $to) supplier_advance($pdo, $done, SUP1_USER, $to);
    supplier_advance($pdo, $done, SUP1_USER, 'completed', true);
    [$open] = place_order($pdo, 1, $buyers[1][1], 'cod', [$pid => 10]);
    expect_biz(fn() => create_review($pdo, $done, $buyers[2][0], 5, 'x'), 'Chỉ Buyer của đơn này', 'Buyer khác đánh giá đơn của Buyer 1 bị chặn');
    expect_biz(fn() => create_review($pdo, $open, $buyers[1][0], 5, 'x'), 'đã hoàn thành', 'Đánh giá đơn chưa hoàn thành bị chặn');
    cancel_order($pdo, $open, 'buyer', $buyers[1][0], null);
    $rid = create_review($pdo, $done, $buyers[1][0], 2, 'Đánh giá kiểm thử');
    $r = db_row($pdo, "SELECT rating_avg, rating_count FROM suppliers WHERE id = 1");
    check("Buyer của đơn đánh giá 2 sao: nhà cung cấp còn {$r['rating_avg']} điểm từ {$r['rating_count']} đánh giá", (int)$r['rating_count'] === 4);
    expect_biz(fn() => create_review($pdo, $done, $buyers[1][0], 5, 'lần 2'), 'đã được đánh giá', 'Đánh giá lần hai cho cùng đơn bị chặn');
    hide_review($pdo, $rid, 'Dữ liệu kiểm thử');
    $r = db_row($pdo, "SELECT rating_avg, rating_count FROM suppliers WHERE id = 1");
    check("Admin ẩn đánh giá: điểm tính lại về {$r['rating_avg']} từ {$r['rating_count']} đánh giá", $r['rating_avg'] === '4.7' && (int)$r['rating_count'] === 3);
});

// =========================================================== 10. Dòng đơn đúng báo giá, vòng thương lượng
$runScenario('Kịch bản 10', function () use ($pdo, $buyers) {
    title('Kịch bản 10 – Dòng đơn đúng báo giá và đúng vòng được chấp nhận (góp ý 2.2, 2.3)');
    [$bu, $ba] = $buyers[3];
    $rfq = create_rfq($pdo, 3, ['title' => 'Rau củ cho bếp ăn (kiểm thử vòng thương lượng)', 'needed_by' => date('Y-m-d', strtotime('+10 days')),
                               'expires_at' => date('Y-m-d H:i:s', strtotime('+3 days')), 'address_id' => $ba],
        [['category_id' => 8, 'name' => 'Cà chua', 'quantity' => 200], ['category_id' => 8, 'name' => 'Ớt chuông', 'quantity' => 100]], [1]);
    $items = array_map('intval', array_column(db_all($pdo, "SELECT id FROM rfq_items WHERE rfq_id = ? ORDER BY id", [$rfq]), 'id'));
    $due = date('Y-m-d', strtotime('+5 days'));
    $qid = submit_quotation($pdo, $rfq, SUP1_USER, [$items[0] => [200, 14000, null], $items[1] => [100, 30000, null]], $due, 'Vòng 1');
    negotiate($pdo, $qid, 'buyer', $bu, 'counter', [$items[0] => [200, 13000, null], $items[1] => [100, 28000, null]], $due, 'Vòng 2: đề nghị giảm giá');
    negotiate($pdo, $qid, 'supplier', SUP1_USER, 'agree', null, null, 'Vòng 3: đồng ý');
    $oid = accept_quotation($pdo, $qid, $bu, $ba, 'cod');
    $d = db_all($pdo, "SELECT od.unit_price, n.round_no FROM order_details od JOIN quotation_items qi ON qi.id = od.quotation_item_id
                       JOIN negotiation_histories n ON n.id = qi.negotiation_id WHERE od.order_id = ? ORDER BY od.id", [$oid]);
    check('Ba vòng rồi chấp nhận: đơn có 2 dòng, cùng trỏ tới vòng 3, đơn giá 13.000 và 28.000',
          count($d) === 2 && array_map('intval', array_column($d, 'round_no')) === [3, 3]
          && array_map('floatval', array_column($d, 'unit_price')) === [13000.0, 28000.0]);
    check('Hàm kiểm tra của PHP (chạy trong transaction tạo đơn) không thấy dòng sai', order_quotation_line_errors($pdo, $oid) === []);
    $last = db_row($pdo, "SELECT action, round_no FROM negotiation_histories WHERE quotation_id = ? ORDER BY id DESC LIMIT 1", [$qid]);
    $q = db_row($pdo, "SELECT status, current_round FROM quotations WHERE id = ?", [$qid]);
    $endItems = (int)db_one($pdo, "SELECT COUNT(*) FROM quotation_items qi JOIN negotiation_histories n ON n.id = qi.negotiation_id
                                   WHERE n.quotation_id = ? AND n.round_no IS NULL", [$qid]);
    check('Chấp nhận là sự kiện kết thúc: không có số vòng, không có điều khoản, current_round vẫn là 3',
          $last['action'] === 'accept' && $last['round_no'] === null && $endItems === 0 && (int)$q['current_round'] === 3 && $q['status'] === 'accepted');
    expect_biz(fn() => negotiate($pdo, $qid, 'buyer', $bu, 'counter', [$items[0] => [200, 12000, null]], $due, 'x'),
               'không còn nhận báo giá', 'Trả giá tiếp sau khi đã chấp nhận bị chặn');
    // Database không có khóa ngoại cho quy tắc này: mô phỏng code ghi sai dòng, hàm kiểm tra của PHP phải phát hiện
    $round1 = (int)db_one($pdo, "SELECT qi.id FROM quotation_items qi JOIN negotiation_histories n ON n.id = qi.negotiation_id
                                 WHERE n.quotation_id = ? AND n.round_no = 1 ORDER BY qi.id LIMIT 1", [$qid]);
    $other  = (int)db_one($pdo, "SELECT qi.id FROM quotation_items qi JOIN negotiation_histories n ON n.id = qi.negotiation_id
                                 WHERE n.quotation_id <> ? ORDER BY qi.id LIMIT 1", [$qid]);
    $first  = (int)db_one($pdo, "SELECT id FROM order_details WHERE order_id = ? ORDER BY id LIMIT 1", [$oid]);
    foreach ([[$round1, 'vòng 1 của cùng báo giá', 'không phải vòng được chấp nhận'], [$other, 'báo giá khác', 'báo giá khác']] as [$qi, $what, $expect]) {
        $pdo->beginTransaction();
        $n = db_exec($pdo, "UPDATE order_details SET quotation_item_id = ? WHERE id = ?", [$qi, $first]);
        $errs = order_quotation_line_errors($pdo, $oid);
        $pdo->rollBack();
        check("Database nhận dòng đơn trỏ tới $what ($n dòng), hàm kiểm tra của PHP phát hiện: \"" . ($errs[0] ?? 'không phát hiện') . '"',
              $n === 1 && str_contains(implode(' ', $errs), $expect));
    }
});

// =========================================================== 11. Địa chỉ mặc định
$runScenario('Kịch bản 11', function () use ($pdo, $dsn, $user, $pass) {
    title('Kịch bản 11 – Địa chỉ mặc định: thêm, đổi, xóa và hai request cùng lúc (góp ý 2.4)');
    $uid = db_insert($pdo, "INSERT INTO users (role_id, email, password_hash, full_name) VALUES (3, ?, ?, 'Buyer kiểm thử địa chỉ')",
                     ['kiemthu.diachi.' . bin2hex(random_bytes(3)) . '@vuaso.vn', password_hash('Vuaso@123', PASSWORD_DEFAULT)]);
    $bid = db_insert($pdo, "INSERT INTO buyers (user_id, business_type, business_name, province_id, address_line, contact_name, contact_phone)
                            VALUES (?, 'restaurant', 'Nhà hàng kiểm thử địa chỉ', 1, '1 Tràng Tiền, phường Hoàn Kiếm', 'Kiểm thử', '0900000000')", [$uid]);
    $defaults = fn() => array_map('intval', array_column(db_all($pdo, "SELECT id FROM buyer_addresses WHERE buyer_id = ? AND is_default = 1 ORDER BY id", [$bid]), 'id'));
    $addr = fn(string $label) => ['label' => $label, 'receiver_name' => 'Kiểm thử', 'receiver_phone' => '0900000000', 'province_id' => 1,
                                  'address_line' => "$label, phường Hoàn Kiếm"];
    $a1 = add_address($pdo, $bid, $addr('Kho 1'));
    check('Buyer tạo địa chỉ đầu tiên: địa chỉ này tự thành mặc định', $defaults() === [$a1]);
    $a2 = add_address($pdo, $bid, $addr('Kho 2'));
    check('Thêm địa chỉ thứ hai, không chọn mặc định: mặc định vẫn là Kho 1', $defaults() === [$a1]);
    $a3 = add_address($pdo, $bid, $addr('Kho 3'), true);
    check('Thêm địa chỉ thứ ba và chọn làm mặc định: chỉ Kho 3 là mặc định', $defaults() === [$a3]);
    set_default_address($pdo, $bid, $a2);
    check('Đổi địa chỉ mặc định sang Kho 2', $defaults() === [$a2]);
    expect_biz(fn() => set_default_address($pdo, 1, $a2), 'không thuộc', 'Buyer khác chọn Kho 2 làm mặc định bị chặn');
    delete_address($pdo, $bid, $a2);
    check('Xóa địa chỉ mặc định (Kho 2): địa chỉ thêm gần nhất còn lại (Kho 3) thành mặc định', $defaults() === [$a3]);
    delete_address($pdo, $bid, $a3);
    check('Buyer chỉ còn một địa chỉ (Kho 1): địa chỉ đó là mặc định', $defaults() === [$a1]);
    expect_biz(fn() => delete_address($pdo, 1, $a1), 'không thuộc', 'Buyer khác xóa Kho 1 bị chặn');
    delete_address($pdo, $bid, $a1);
    check('Xóa địa chỉ cuối cùng: Buyer không còn địa chỉ nên không cần mặc định',
          (int)db_one($pdo, "SELECT COUNT(*) FROM buyer_addresses WHERE buyer_id = ?", [$bid]) === 0);
    // Hai request đổi mặc định cùng lúc: hai tiến trình PHP thật, tiến trình 2 bắt đầu sau 100 ms
    $b1 = add_address($pdo, $bid, $addr('Kho A'));
    $b2 = add_address($pdo, $bid, $addr('Kho B'));
    $b3 = add_address($pdo, $bid, $addr('Kho C'));
    $run = function (string $mode) use ($dsn, $user, $pass, $bid, $b2, $b3): array {
        $start = microtime(true) + 0.6; $procs = []; $pipes = [];
        foreach ([$b2, $b3] as $i => $a) {
            $cmd = [PHP_BINARY, __FILE__, "--child=$mode", $dsn, (string)$user, (string)$pass, (string)$bid, (string)$a, sprintf('%.4f', $start + $i * 0.1), '400'];
            $procs[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
        }
        $res = [];
        foreach ($procs as $i => $p) { $res[$i] = json_decode(stream_get_contents($pipes[$i][1]), true) ?: ['ok' => false, 'msg' => stream_get_contents($pipes[$i][2]), 'ms' => 0]; proc_close($p); }
        return $res;
    };
    $r = $run('addr_sai');
    $after = $defaults();
    table(['Tiến trình', 'Cách sai: hai câu lệnh rời, không khóa', 'Thời gian'], [[1, $r[0]['msg'], $r[0]['ms'] . ' ms'], [2, $r[1]['msg'], $r[1]['ms'] . ' ms']]);
    check('Cách sai: hai request cùng lúc để lại ' . count($after) . ' địa chỉ mặc định, chứng tỏ cần khóa', count($after) === 2);
    set_default_address($pdo, $bid, $b1);                     // sửa lại về đúng một mặc định trước khi thử cách đúng
    $r = $run('addr_dung');
    $after = $defaults();
    table(['Tiến trình', 'Cách đúng: set_default_address()', 'Thời gian'], [[1, $r[0]['msg'], $r[0]['ms'] . ' ms'], [2, $r[1]['msg'], $r[1]['ms'] . ' ms']]);
    check("Cách đúng: cả hai request thành công, request sau chờ request trước commit ({$r[1]['ms']} ms so với {$r[0]['ms']} ms); cuối cùng chỉ Kho C là mặc định",
          $r[0]['ok'] && $r[1]['ok'] && $after === [$b3] && $r[1]['ms'] >= $r[0]['ms'] + 200);
});

echo "\nKết quả: $PASS PASS, $FAIL FAIL\n";
exit($FAIL ? 1 : 0);
