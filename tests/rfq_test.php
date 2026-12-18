<?php
/**
 * Kiểm thử Giai đoạn 7 (RFQ, báo giá, thương lượng) trên database thật, gọi thẳng các hàm trong includes/rfq.php.
 *
 * Dùng (sau khi import database.sql, init.sql, seed.sql):
 *   php tests/rfq_test.php <dsn> <user> <pass>
 *   XAMPP: C:\xampp\php\php.exe tests\rfq_test.php "mysql:host=127.0.0.1;port=3307;dbname=agri_b2b;charset=utf8mb4" root ""
 *
 * Script tạo một danh mục thử riêng, 3 Buyer, 5 Supplier (email đuôi @kiemthu.vuaso.test) cùng nông sản, mùa vụ, RFQ, báo giá,
 * đơn của họ, và xóa toàn bộ khi chạy xong. Gợi ý và "gửi mở" chỉ xét danh mục thử nên không đụng nhà cung cấp của dữ liệu demo.
 * Phần chạy song song gọi lại chính file này với tham số --child=... Không chạy trên database của website đã triển khai.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
if ($argc < 4) {
    fwrite(STDERR, "Cách dùng: php tests/rfq_test.php <dsn> <user> <pass>\n");
    exit(2);
}

require __DIR__ . '/../includes/bootstrap.php';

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

// ------------------------------------------------------------------ tiến trình con: một request song song
if (isset($argv[4]) && str_starts_with($argv[4], '--child=')) {
    $mode = substr($argv[4], 8);
    $a = json_decode($argv[5], true);
    $startAt = (float)$argv[6];
    if (!empty($a['lockwait'])) {
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = ' . (int)$a['lockwait']);
    }
    while (microtime(true) < $startAt) {
        usleep(300);
    }
    try {
        switch ($mode) {
            case 'accept':
                echo 'ok:' . quote_accept($pdo, $a['uid'], $a['qid'], $a['round'], $a['addr'], 'cod');
                break;
            case 'offer':
                $lines = [];
                foreach ($a['lines'] as $iid => $l) {
                    $lines[(int)$iid] = $l;
                }
                echo 'ok:' . quote_supplier_offer($pdo, $a['uid'], $a['qid'], $a['round'], $lines, $a['date'], '');
                break;
            case 'stock':
                supplier_set_stock($pdo, $a['uid'], $a['pid'], (float)$a['stock']);
                echo 'ok';
                break;
            case 'archive':
                echo 'ok:' . supplier_product_delete($pdo, $a['uid'], $a['pid']);
                break;
            case 'extend':
                rfq_extend($pdo, $a['uid'], $a['rfq'], $a['raw']);
                echo 'ok';
                break;
            case 'expire':
                echo 'ok:' . rfq_expire_due($pdo);
                break;
        }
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
$tag = 'rt' . bin2hex(random_bytes(3));
$users = [];
$catId = 0;
$cleanup = static function () use (&$users, &$catId, $pdo): void {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($users) {
        $in = implode(',', array_map('intval', $users));
        $bids = implode(',', array_map('intval', array_column(db_all($pdo, "SELECT id FROM buyers WHERE user_id IN ($in)"), 'id'))) ?: '0';
        $sids = implode(',', array_map('intval', array_column(db_all($pdo, "SELECT id FROM suppliers WHERE user_id IN ($in)"), 'id'))) ?: '0';
        $rfqs = "SELECT id FROM rfqs WHERE buyer_id IN ($bids)";
        $orders = "SELECT id FROM orders WHERE buyer_id IN ($bids) OR supplier_id IN ($sids)";
        $pdo->exec("DELETE FROM payments WHERE order_id IN ($orders)");
        $pdo->exec("DELETE FROM order_status_histories WHERE order_id IN ($orders)");
        $pdo->exec("DELETE FROM order_details WHERE order_id IN ($orders)");
        $pdo->exec("DELETE FROM orders WHERE id IN (SELECT id FROM ($orders) x)");
        $pdo->exec("DELETE FROM quotation_items WHERE rfq_id IN ($rfqs)");
        $pdo->exec("DELETE FROM negotiation_histories WHERE rfq_id IN ($rfqs)");
        $pdo->exec("DELETE FROM quotations WHERE rfq_id IN ($rfqs) OR supplier_id IN ($sids)");
        $pdo->exec("DELETE FROM rfq_suppliers WHERE rfq_id IN ($rfqs) OR supplier_id IN ($sids)");
        $pdo->exec("DELETE FROM rfq_items WHERE rfq_id IN ($rfqs)");
        $pdo->exec("DELETE FROM rfqs WHERE buyer_id IN ($bids)");
        $pdo->exec("DELETE FROM buyer_addresses WHERE buyer_id IN ($bids)");
        $pdo->exec("DELETE FROM seasonal_supplies WHERE supplier_id IN ($sids)");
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
$pN1 = 1;   // Miền Bắc (provinces 1–15)
$pN2 = 2;
$pS = (int)db_one($pdo, "SELECT id FROM provinces WHERE region = 'south' ORDER BY id LIMIT 1");
$parent = (int)db_one($pdo, 'SELECT id FROM categories WHERE parent_id IS NULL AND is_active = 1 ORDER BY id LIMIT 1');
$catId = db_insert($pdo, 'INSERT INTO categories (parent_id, name, slug, sort_order, is_active) VALUES (?, ?, ?, 99, 1)', [$parent, "Danh mục thử $tag", "danh-muc-thu-$tag"]);
$cat2 = (int)db_one($pdo, 'SELECT c.id FROM categories c JOIN categories cp ON cp.id = c.parent_id WHERE c.is_active = 1 AND cp.is_active = 1 AND c.id <> ? ORDER BY c.id LIMIT 1', [$catId]);
$roleId = static fn(string $code): int => (int)db_one($pdo, 'SELECT id FROM roles WHERE code = ?', [$code]);
$newBuyer = static function (string $name) use ($pdo, $roleId, $pN1, $tag, &$users): array {
    $uid = db_insert($pdo, 'INSERT INTO users (role_id, email, password_hash, full_name, phone) VALUES (?, ?, ?, ?, ?)',
        [$roleId('buyer'), "$name.$tag@kiemthu.vuaso.test", password_hash('KiemThu#2026', PASSWORD_DEFAULT), 'Kiểm Thử ' . $name, '0912345678']);
    $users[] = $uid;
    $bid = db_insert($pdo, "INSERT INTO buyers (user_id, business_type, business_name, province_id, address_line, contact_name, contact_phone)
                            VALUES (?, 'restaurant', ?, ?, 'Số 1 đường Thử', 'Kiểm Thử', '0912345678')", [$uid, "Nhà hàng Thử $name $tag", $pN1]);
    $aid = buyer_address_save($pdo, $uid, null, ['label' => 'Kho', 'receiver_name' => "Người nhận $name", 'receiver_phone' => '0912345678',
                                                 'province_id' => $pN1, 'address_line' => "Số 9 đường $name"]);
    return [$uid, $bid, $aid];
};
$newSupplier = static function (string $name, int $province, string $approval = 'approved') use ($pdo, $roleId, $tag, &$users): array {
    $uid = db_insert($pdo, 'INSERT INTO users (role_id, email, password_hash, full_name, phone) VALUES (?, ?, ?, ?, ?)',
        [$roleId('supplier'), "$name.$tag@kiemthu.vuaso.test", password_hash('KiemThu#2026', PASSWORD_DEFAULT), 'NCC ' . $name, '0912345678']);
    $users[] = $uid;
    $sid = db_insert($pdo, "INSERT INTO suppliers (user_id, business_name, slug, province_id, address_line, contact_name, contact_phone, approval_status)
                            VALUES (?, ?, ?, ?, 'Thôn Thử', 'Kiểm Thử', '0912345678', 'approved')", [$uid, "Trang trại $name $tag", "tt-$name-$tag", $province]);
    return [$uid, $sid];
};
$newProduct = static fn(int $suid, string $name, int $province, array $over = []): int => supplier_product_save($pdo, $suid, null, array_merge([
    'name' => $name, 'category_id' => $catId, 'province_id' => $province, 'description' => null, 'unit' => 'kg', 'base_price' => 15000.0,
    'stock_quantity' => 1000.0, 'min_order_qty' => 10.0, 'harvest_date' => null, 'quality_grade' => 'standard', 'quality_note' => null,
    'farming_standard' => 'vietgap'], $over));

[$BA, $bidA, $addrA] = $newBuyer('a');
[$BB, $bidB, $addrB] = $newBuyer('b');
[$BC, $bidC, $addrC] = $newBuyer('c');
[$S1, $sid1] = $newSupplier('s1', $pN1);        // cùng tỉnh với Buyer
[$S2, $sid2] = $newSupplier('s2', $pS);         // khác miền
[$S3, $sid3] = $newSupplier('s3', $pN2);        // cùng miền, chỉ có mùa vụ
[$S4, $sid4] = $newSupplier('s4', $pN1);        // sẽ chuyển chờ duyệt
[$S5, $sid5] = $newSupplier('s5', $pN1);        // hết hàng
db_exec($pdo, 'UPDATE suppliers SET rating_avg = 4.5, rating_count = 4 WHERE id = ?', [$sid1]);
$P1 = $newProduct($S1, "Cà chua thử $tag", $pN1);
$P1b = $newProduct($S1, "Cà chua phụ $tag", $pN1, ['stock_quantity' => 300.0]);
$P2 = $newProduct($S2, "Cà chua bi thử $tag", $pS, ['unit' => 'tan', 'base_price' => 11000000.0, 'stock_quantity' => 5.0, 'min_order_qty' => 1.0, 'farming_standard' => 'conventional']);
$P4 = $newProduct($S4, "Cà chua chờ duyệt $tag", $pN1);
$P5 = $newProduct($S5, "Cà chua hết $tag", $pN1, ['stock_quantity' => 0.0]);
$today = (new DateTime('now', new DateTimeZone('+07:00')))->format('Y-m-d');
$plus = static fn(int $d): string => (new DateTime(sprintf('%+d days', $d), new DateTimeZone('+07:00')))->format('Y-m-d');
[$SS3] = supplier_seasonal_save($pdo, $S3, null, ['category_id' => $catId, 'province_id' => $pN2, 'product_name' => "Cà chua mùa vụ $tag", 'description' => null,
    'harvest_start' => $plus(2), 'harvest_end' => $plus(30), 'expected_yield' => 2000.0, 'available_quantity' => 1500.0, 'unit' => 'kg',
    'expected_price' => 12000.0, 'quality_grade' => 'standard', 'farming_standard' => 'vietgap']);
db_exec($pdo, "UPDATE suppliers SET approval_status = 'pending' WHERE id = ?", [$sid4]);

$item = static fn(array $over = []): array => array_merge(['category_id' => (string)$catId, 'product_name' => 'Cà chua', 'quantity' => '500', 'unit' => 'kg',
    'target_price' => '13000', 'required_quality' => 'standard', 'required_farming_standard' => 'any', 'specification' => ''], $over);
$form = static fn(int $addr, array $over = []): array => array_merge(['title' => 'Cà chua cho bếp thử', 'needed_by' => $plus(7),
    'expires_at' => $plus(3) . 'T17:00', 'address_id' => (string)$addr, 'note' => '', 'items' => [$item()]], $over);
$create = static function (int $uid, int $bid, array $f, string $mode, array $sids) use ($pdo): int {
    [$d, $e] = rfq_validate($pdo, $f, $bid);
    if ($e !== []) {
        throw new BizError('validate: ' . json_encode($e, JSON_UNESCAPED_UNICODE));
    }
    return rfq_create($pdo, $uid, $d, $mode, $sids);
};
$itemsOf = static fn(int $rfq): array => array_map('intval', array_column(db_all($pdo, 'SELECT id FROM rfq_items WHERE rfq_id = ? ORDER BY sort_order', [$rfq]), 'id'));
$q = static fn(int $id): array => db_row($pdo, 'SELECT * FROM quotations WHERE id = ?', [$id]);
$stock = static fn(int $pid): float => (float)db_one($pdo, 'SELECT stock_quantity FROM products WHERE id = ?', [$pid]);
$notes = static fn(int $uid, string $type): int => (int)db_one($pdo, 'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = ?', [$uid, $type]);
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

try {
    // ==============================================================
    section('1. Chấm điểm gợi ý (UC-X03, mục 8.7)');
    $line = ['quantity' => 500.0, 'target_price' => 13000.0, 'needed_by' => $plus(7)];
    $sa = rfq_match_score(['name_match' => true, 'quality_ok' => true, 'available' => 300.0, 'price' => 13500.0, 'same_province' => true, 'same_region' => true,
                           'available_date' => $today, 'rating_avg' => 4.6, 'rating_count' => 5], $line);
    $sb = rfq_match_score(['name_match' => true, 'quality_ok' => true, 'available' => 800.0, 'price' => 11500.0, 'same_province' => false, 'same_region' => false,
                           'available_date' => $plus(17), 'rating_avg' => 0.0, 'rating_count' => 0], $line);
    check('Ví dụ mục 8.7: A = 88,4 và B = 76,0', $sa['score'] == 88.4 && $sb['score'] == 76.0, "{$sa['score']} / {$sb['score']}");
    unset($GLOBALS['APP_CONFIG']['rfq']);
    check('Config cũ chưa có khóa rfq: vẫn 10 vòng và trọng số mặc định', rfq_max_rounds() === 10 && rfq_weights() == RFQ_DEFAULT_WEIGHTS);
    $GLOBALS['APP_CONFIG']['rfq'] = ['max_rounds' => 10, 'match_weights' => RFQ_DEFAULT_WEIGHTS];
    $sug = rfq_suggest($pdo, ['needed_by' => $plus(7), 'province_id' => $pN1, 'items' => [rfq_validate($pdo, $form($addrA), $bidA)[0]['items'][0]]], null);
    $ids = array_column($sug, 'supplier_id');
    check('Gợi ý gồm S1, S2 (tấn quy đổi kg), S3 (chỉ có mùa vụ); không có S4 chờ duyệt, S5 hết hàng',
        in_array($sid1, $ids, true) && in_array($sid2, $ids, true) && in_array($sid3, $ids, true) && !in_array($sid4, $ids, true) && !in_array($sid5, $ids, true),
        json_encode($ids));
    check('S1 (cùng tỉnh, đủ hàng, có đánh giá) đứng đầu', ($ids[0] ?? 0) === $sid1);
    $l2 = array_values(array_filter($sug, fn($s) => $s['supplier_id'] === $sid2))[0]['lines'][0];
    check('Nguồn tính theo tấn quy về kg: 5 tấn = 5.000 kg, giá 11.000.000 đ/tấn = 11.000 đ/kg',
        abs($l2['source']['available'] - 5000) < 0.01 && abs($l2['source']['price'] - 11000) < 0.01, json_encode($l2['source']));
    $sugOrg = rfq_suggest($pdo, ['needed_by' => $plus(7), 'province_id' => $pN1, 'items' => [['required_farming_standard' => 'organic'] + rfq_validate($pdo, $form($addrA), $bidA)[0]['items'][0]]], null);
    $s1org = array_values(array_filter($sugOrg, fn($s) => $s['supplier_id'] === $sid1))[0]['lines'][0];
    check('Yêu cầu hữu cơ mà nguồn là VietGAP: mức khớp nông sản nhân 0,5', abs($s1org['criteria']['sp'] - 0.5) < 1e-9, (string)$s1org['criteria']['sp']);
    $html = '';
    foreach (rfq_explain($sug[0]['lines'][0], rfq_validate($pdo, $form($addrA), $bidA)[0]['items'][0] + ['needed_by' => $plus(7)]) as $row) {
        $html .= implode(' ', $row);
    }
    check('Diễn giải điểm không chứa điện thoại hay email nhà cung cấp', !str_contains($html, '0912345678') && !str_contains($html, '@'));

    // ==============================================================
    section('2. Kiểm tra form RFQ (UC-B08, BR14, BR08)');
    [, $e] = rfq_validate($pdo, $form($addrA, ['items' => []]), $bidA);
    check('RFQ không có dòng nào báo lỗi (BR14)', isset($e['items']));
    [, $e] = rfq_validate($pdo, $form($addrA, ['expires_at' => $plus(-1) . 'T08:00']), $bidA);
    check('Hạn nhận báo giá ở quá khứ báo lỗi', isset($e['expires_at']));
    [, $e] = rfq_validate($pdo, $form($addrA, ['expires_at' => $plus(9) . 'T08:00']), $bidA);
    check('Hạn nhận báo giá sau ngày cần hàng báo lỗi (BR14)', isset($e['expires_at']));
    [, $e] = rfq_validate($pdo, $form($addrB), $bidA);
    check('Địa chỉ của Buyer khác báo lỗi', isset($e['address_id']));
    [, $e] = rfq_validate($pdo, $form($addrA, ['items' => [$item(['quantity' => '1.000', 'target_price' => '12.000'])]]), $bidA);
    check('Số lượng "1.000" và giá "12.000" bị từ chối', isset($e['item.0.quantity'], $e['item.0.target_price']));
    [, $e] = rfq_validate($pdo, $form($addrA, ['items' => [$item(['unit' => 'thung', 'quantity' => '2.5'])]]), $bidA);
    check('Đơn vị thùng không nhận số lẻ (BR08)', isset($e['item.0.quantity']));
    [, $e] = rfq_validate($pdo, $form($addrA, ['items' => array_fill(0, 21, $item())]), $bidA);
    check('21 dòng báo lỗi (tối đa 20)', isset($e['items']));
    [, $e] = rfq_validate($pdo, $form($addrA, ['items' => [$item(['category_id' => '999999', 'required_farming_standard' => 'conventional'])]]), $bidA);
    check('Danh mục không có và tiêu chuẩn ngoài ENUM báo lỗi', isset($e['item.0.category_id'], $e['item.0.required_farming_standard']));
    [$d, $e] = rfq_validate($pdo, $form($addrA, ['items' => [$item(), $item(['product_name' => '', 'quantity' => '', 'target_price' => '', 'category_id' => ''])]]), $bidA);
    check('Dòng để trống bị bỏ qua', $e === [] && count($d['items']) === 1, json_encode($e, JSON_UNESCAPED_UNICODE));
    $err = biz(fn() => rfq_create($pdo, $BA, ['address_id' => $addrB] + $d, 'invited', [$sid1]));
    check('rfq_create kiểm tra lại địa chỉ trong transaction', str_contains($err, 'Địa chỉ'), $err);

    // ==============================================================
    section('3. Tạo RFQ, lời mời, gửi mở (UC-B08)');
    $err = biz(fn() => $create($BA, $bidA, $form($addrA), 'invited', [$sid1, $sid4]));
    check('Mời nhà cung cấp chờ duyệt (không có trong gợi ý) bị từ chối, không lưu gì', $err !== '' && (int)db_one($pdo, 'SELECT COUNT(*) FROM rfqs WHERE buyer_id = ?', [$bidA]) === 0, $err);
    $R1 = $create($BA, $bidA, $form($addrA, ['title' => '<script>alert(1)</script> RFQ thử', 'items' => [$item(), $item(['product_name' => 'Cà chua bi', 'quantity' => '200', 'target_price' => ''])]]), 'invited', [$sid1, $sid2]);
    $r1 = db_row($pdo, 'SELECT * FROM rfqs WHERE id = ?', [$R1]);
    check('Mã RFQ theo id (RFQ + 6 số), trạng thái Đang mở, lưu bản sao địa chỉ', $r1['code'] === sprintf('RFQ%06d', $R1) && $r1['status'] === 'open'
        && $r1['delivery_address_line'] === 'Số 9 đường a' && (int)$r1['delivery_province_id'] === $pN1);
    check('Tiêu đề lưu nguyên văn (escape khi in, kiểm ở web_test)', $r1['title'] === '<script>alert(1)</script> RFQ thử');
    $inv = array_map('intval', array_column(db_all($pdo, 'SELECT supplier_id FROM rfq_suppliers WHERE rfq_id = ? ORDER BY supplier_id', [$R1]), 'supplier_id'));
    check('Lời mời đúng S1, S2 kèm điểm; mỗi nhà cung cấp một thông báo', $inv === [$sid1, $sid2] && $notes($S1, 'rfq_invited') === 1 && $notes($S3, 'rfq_invited') === 0
        && db_one($pdo, 'SELECT COUNT(*) FROM rfq_suppliers WHERE rfq_id = ? AND match_score IS NULL', [$R1]) == 0);
    $R2 = $create($BB, $bidB, $form($addrB, ['items' => [$item(['quantity' => '100'])]]), 'open', []);
    $inv = array_map('intval', array_column(db_all($pdo, 'SELECT supplier_id FROM rfq_suppliers WHERE rfq_id = ? ORDER BY supplier_id', [$R2]), 'supplier_id'));
    check('Gửi mở: mời S1, S2, S3 (mùa vụ), không mời S4 chờ duyệt, S5 hết hàng', $inv === [$sid1, $sid2, $sid3], json_encode($inv));
    $R3 = $create($BC, $bidC, $form($addrC, ['items' => [$item(['category_id' => (string)$cat2, 'product_name' => 'Không ai bán ' . $tag])]]), 'invited', []);
    check('Không có ai để mời vẫn lưu RFQ (4a)', (int)db_one($pdo, 'SELECT COUNT(*) FROM rfq_suppliers WHERE rfq_id = ?', [$R3]) === 0);
    $n = rfq_invite_more($pdo, $BA, $R1, [$sid3]);
    check('Mời thêm S3 vào RFQ đang mở; mời lại không tạo trùng', $n === 1 && rfq_invite_more($pdo, $BA, $R1, [$sid3]) === 0);
    check('Buyer khác không mời thêm được vào RFQ của Buyer A', str_contains(biz(fn() => rfq_invite_more($pdo, $BB, $R1, [$sid3])), 'Không tìm thấy'));

    // ==============================================================
    section('4. Supplier xem, từ chối, gửi báo giá (UC-S06, UC-S07, BR15, BR16)');
    [$i1, $i2] = $itemsOf($R1);
    rfq_mark_viewed($pdo, $sid3, $R1);
    check('Lần đầu mở: lời mời chuyển Đã xem', db_one($pdo, 'SELECT status FROM rfq_suppliers WHERE rfq_id = ? AND supplier_id = ?', [$R1, $sid3]) === 'viewed');
    check('Lý do từ chối ngắn hơn 5 ký tự báo lỗi', biz(fn() => rfq_decline($pdo, $S3, $R1, 'abc')) !== '');
    rfq_decline($pdo, $S3, $R1, 'Hết vụ <b>rồi</b>');
    check('Từ chối kèm lý do; Buyer được thông báo', db_one($pdo, 'SELECT decline_reason FROM rfq_suppliers WHERE rfq_id = ? AND supplier_id = ?', [$R1, $sid3]) === 'Hết vụ <b>rồi</b>'
        && $notes($BA, 'invitation_declined') === 1);
    check('Đã từ chối thì không gửi báo giá được', biz(fn() => quote_submit($pdo, $S3, $R1, [$i1 => ['qty' => 100.0, 'price' => 12000.0, 'product_id' => null]], $plus(5), '')) !== '');
    check('Supplier không được mời: báo như không tồn tại', str_contains(biz(fn() => quote_submit($pdo, $S5, $R1, [$i1 => ['qty' => 1.0, 'price' => 1.0, 'product_id' => null]], $plus(5), '')), 'Không tìm thấy'));
    db_exec($pdo, "UPDATE suppliers SET approval_status = 'approved' WHERE id = ?", [$sid4]);
    rfq_invite_more($pdo, $BA, $R1, [$sid4]);
    db_exec($pdo, "UPDATE suppliers SET approval_status = 'pending' WHERE id = ?", [$sid4]);
    check('Supplier chờ duyệt không gửi báo giá được (BR02)', str_contains(biz(fn() => quote_submit($pdo, $S4, $R1, [$i1 => ['qty' => 1.0, 'price' => 1.0, 'product_id' => null]], $plus(5), '')), 'BR02'));
    $items1 = rfq_items($pdo, $R1);
    [, $e] = quote_lines_parse([$i1 => ['qty' => '1.000', 'price' => '12.000']], $items1);
    check('Dòng báo giá: "1.000" và "12.000" bị từ chối', isset($e["line.$i1.qty"], $e["line.$i1.price"]));
    [, $e] = quote_lines_parse([], $items1);
    check('Báo giá không có dòng nào báo lỗi', isset($e['lines']));
    $sub = fn(int $uid, array $lines) => biz(fn() => quote_submit($pdo, $uid, $R1, $lines, $plus(6), 'Giao <i>sớm</i>'));
    check('Số lượng vượt phần còn thiếu 500 kg bị từ chối (BR16)', str_contains($sub($S1, [$i1 => ['qty' => 501.0, 'price' => 13000.0, 'product_id' => null]]), 'BR16'));
    check('Liên kết nông sản của Supplier khác bị từ chối', str_contains($sub($S1, [$i1 => ['qty' => 100.0, 'price' => 13000.0, 'product_id' => $P2]]), 'chính bạn'));
    check('Liên kết nông sản khác đơn vị (tấn với dòng kg) bị từ chối', str_contains($sub($S2, [$i1 => ['qty' => 1.0, 'price' => 13000.0, 'product_id' => $P2]]), 'đơn vị'));
    check('Liên kết số lượng vượt phần có thể đặt (300 kg) bị từ chối', str_contains($sub($S1, [$i1 => ['qty' => 400.0, 'price' => 1.0, 'product_id' => $P1b]]), 'có thể đặt'));
    check('Ngày giao ở quá khứ bị từ chối', biz(fn() => quote_submit($pdo, $S1, $R1, [$i1 => ['qty' => 1.0, 'price' => 1.0, 'product_id' => null]], $plus(-1), '')) !== '');
    $Q1 = quote_submit($pdo, $S1, $R1, [$i1 => ['qty' => 300.0, 'price' => 13500.0, 'product_id' => $P1], $i2 => ['qty' => 200.0, 'price' => 20000.0, 'product_id' => null]], $plus(6), 'Giao <i>sớm</i>');
    $q1 = $q($Q1);
    check('Gửi báo giá: BG + 6 số, Chờ Buyer, vòng 1; lời mời Đã báo giá; Buyer được thông báo', $q1['code'] === sprintf('BG%06d', $Q1) && $q1['status'] === 'waiting_buyer'
        && (int)$q1['current_round'] === 1 && db_one($pdo, 'SELECT status FROM rfq_suppliers WHERE rfq_id = ? AND supplier_id = ?', [$R1, $sid1]) === 'quoted'
        && $notes($BA, 'quotation_new') === 1);
    check('Mỗi Supplier tối đa một báo giá cho mỗi RFQ (BR15)', str_contains($sub($S1, [$i1 => ['qty' => 1.0, 'price' => 1.0, 'product_id' => null]]), 'BR15'));
    $Q2 = quote_submit($pdo, $S2, $R1, [$i1 => ['qty' => 250.0, 'price' => 12500.0, 'product_id' => null]], $plus(8), '');
    check('Báo giá một phần (chỉ dòng 1) được nhận', count(quote_round_lines($pdo, $Q2, 1)) === 1);
    check('Tổng tiền tính ở server: 300 × 13.500 + 200 × 20.000 = 8.050.000', quote_total(quote_round_lines($pdo, $Q1, 1)) == 8050000.0);

    // ==============================================================
    section('5. Phân quyền BR04/BR15');
    check('Buyer B không xem/thao tác được báo giá của RFQ Buyer A', str_contains(biz(fn() => quote_reject($pdo, $BB, $Q1)), 'Không tìm thấy')
        && str_contains(biz(fn() => quote_accept($pdo, $BB, $Q1, 1, $addrB, 'cod')), 'Không tìm thấy'));
    check('Supplier S2 không thao tác được báo giá của S1', str_contains(biz(fn() => quote_withdraw($pdo, $S2, $Q1)), 'Không tìm thấy')
        && str_contains(biz(fn() => quote_agree($pdo, $S2, $Q1, 1)), 'Không tìm thấy'));
    check('Buyer B không gia hạn, đóng RFQ của Buyer A', str_contains(biz(fn() => rfq_extend($pdo, $BB, $R1, $plus(5) . 'T08:00')), 'Không tìm thấy')
        && str_contains(biz(fn() => rfq_close($pdo, $BB, $R1)), 'Không tìm thấy'));
    check('Supplier không gọi được hàm của Buyer và ngược lại', biz(fn() => quote_reject($pdo, $S1, $Q1)) !== '' && biz(fn() => quote_withdraw($pdo, $BA, $Q1)) !== '');
    db_exec($pdo, "UPDATE users SET status = 'locked' WHERE id = ?", [$BC]);
    check('Buyer bị khóa không tạo RFQ (BR03)', str_contains(biz(fn() => $create($BC, $bidC, $form($addrC), 'open', [])), 'BR03'));
    db_exec($pdo, "UPDATE users SET status = 'active' WHERE id = ?", [$BC]);
    $view = rfq_quotes_for_buyer($pdo, $R1);
    check('Bảng so sánh chỉ gồm báo giá của RFQ đó', array_map('intval', array_column($view, 'id')) === [$Q1, $Q2]);

    // ==============================================================
    section('6. Thương lượng (UC-B11, UC-S08, BR17)');
    check('Buyer trả giá thêm dòng mới (dòng 2 cho Q2) bị từ chối', str_contains(biz(fn() => quote_counter_buyer($pdo, $BA, $Q2, 1,
        [$i1 => ['qty' => 250.0, 'price' => 12000.0, 'product_id' => null], $i2 => ['qty' => 50.0, 'price' => 1.0, 'product_id' => null]], $plus(8), '')), 'không thêm'));
    check('Trả giá với số vòng cũ bị từ chối', str_contains(biz(fn() => quote_counter_buyer($pdo, $BA, $Q1, 0, [$i1 => ['qty' => 300.0, 'price' => 13000.0, 'product_id' => null]], $plus(6), '')), 'vừa được cập nhật'));
    $r = quote_counter_buyer($pdo, $BA, $Q1, 1, [$i1 => ['qty' => 300.0, 'price' => 13000.0, 'product_id' => null]], $plus(6), 'Giảm <b>giá</b> nhé');
    $l = quote_round_lines($pdo, $Q1, 2);
    check('Buyer trả giá: vòng 2, Chờ Supplier, bỏ dòng 2, giữ liên kết nông sản của vòng trước', $r === 2 && $q($Q1)['status'] === 'waiting_supplier'
        && count($l) === 1 && (int)$l[0]['product_id'] === $P1 && $notes($S1, 'negotiation_reply') === 1);
    check('Chưa tới lượt: Buyer không chấp nhận khi đang chờ Supplier (BR18)', str_contains(biz(fn() => quote_accept($pdo, $BA, $Q1, 2, $addrA, 'cod')), 'BR18'));
    $r = quote_agree($pdo, $S1, $Q1, 2);
    $l3 = quote_round_lines($pdo, $Q1, 3);
    check('Supplier đồng ý: vòng 3 chép đúng điều khoản và ngày giao vòng 2, Chờ Buyer', $r === 3 && $q($Q1)['status'] === 'waiting_buyer'
        && count($l3) === 1 && (float)$l3[0]['unit_price'] == 13000.0 && (float)$l3[0]['quantity'] == 300.0 && $l3[0]['delivery_date'] === $l[0]['delivery_date']);
    $r = quote_supplier_offer($pdo, $S1, $Q1, 3, [$i1 => ['qty' => 300.0, 'price' => 12900.0, 'product_id' => $P1], $i2 => ['qty' => 100.0, 'price' => 19000.0, 'product_id' => null]], $plus(6), '');
    check('Supplier sửa khi đang Chờ Buyer (revise): vòng 4, vẫn Chờ Buyer, báo lại cả dòng 2', $r === 4 && $q($Q1)['status'] === 'waiting_buyer'
        && db_one($pdo, 'SELECT action FROM negotiation_histories WHERE quotation_id = ? AND round_no = 4', [$Q1]) === 'revise' && count(quote_round_lines($pdo, $Q1, 4)) === 2);
    // BR17 trên báo giá Q2
    $round = 1;
    for ($k = 0; $k < 9; $k++) {
        $round = $k % 2 === 0
            ? quote_counter_buyer($pdo, $BA, $Q2, $round, [$i1 => ['qty' => 250.0, 'price' => 12400.0 - $k, 'product_id' => null]], $plus(8), '')
            : quote_supplier_offer($pdo, $S2, $Q2, $round, [$i1 => ['qty' => 250.0, 'price' => 12450.0 - $k, 'product_id' => null]], $plus(8), '');
    }
    check('Đến vòng 10 (BR17)', $round === 10 && (int)$q($Q2)['current_round'] === 10, (string)$round);
    $q2s = $q($Q2)['status'];
    $e1 = $q2s === 'waiting_supplier' ? biz(fn() => quote_agree($pdo, $S2, $Q2, 10)) : biz(fn() => quote_counter_buyer($pdo, $BA, $Q2, 10, [$i1 => ['qty' => 250.0, 'price' => 12000.0, 'product_id' => null]], $plus(8), ''));
    check('Vòng 11 bị từ chối, chỉ còn chấp nhận/từ chối/rút (BR17)', str_contains($e1, 'BR17'), $e1);
    $hist = (int)db_one($pdo, 'SELECT COUNT(*) FROM negotiation_histories WHERE quotation_id = ?', [$Q2]);
    check('Lịch sử có đúng 10 vòng', $hist === 10);

    // ==============================================================
    section('7. Bảng chuyển trạng thái: các cặp không được phép');
    $R4 = $create($BA, $bidA, $form($addrA, ['items' => [$item(['quantity' => '100'])]]), 'invited', [$sid1, $sid2]);
    [$i4] = $itemsOf($R4);
    $mk = fn(int $suid) => quote_submit($pdo, $suid, $R4, [$i4 => ['qty' => 10.0, 'price' => 12000.0, 'product_id' => null]], $plus(5), '');
    $Qa = $mk($S1);
    $Qb = $mk($S2);
    quote_reject($pdo, $BA, $Qa);
    quote_withdraw($pdo, $S2, $Qb);
    $L = [$i4 => ['qty' => 10.0, 'price' => 11000.0, 'product_id' => null]];
    $acts = [
        'Buyer trả giá'      => fn(int $id, int $rd) => quote_counter_buyer($pdo, $BA, $id, $rd, $L, $plus(5), ''),
        'Buyer chấp nhận'    => fn(int $id, int $rd) => quote_accept($pdo, $BA, $id, $rd, $addrA, 'cod'),
        'Buyer từ chối'      => fn(int $id, int $rd) => quote_reject($pdo, $BA, $id),
        'Supplier đề nghị'   => fn(int $id, int $rd) => quote_supplier_offer($pdo, $id === $Qa ? $S1 : $S2, $id, $rd, $L, $plus(5), ''),
        'Supplier đồng ý'    => fn(int $id, int $rd) => quote_agree($pdo, $id === $Qa ? $S1 : $S2, $id, $rd),
        'Supplier rút'       => fn(int $id, int $rd) => quote_withdraw($pdo, $id === $Qa ? $S1 : $S2, $id),
    ];
    foreach (['rejected' => $Qa, 'withdrawn' => $Qb] as $st => $qid) {
        foreach ($acts as $name => $fn) {
            $before = json_encode($q($qid));
            $err = biz(fn() => $fn($qid, 1));
            check("$st → $name: bị từ chối, không đổi dữ liệu", $err !== '' && json_encode($q($qid)) === $before, $err);
        }
    }
    // waiting_buyer: Supplier đồng ý không có; waiting_supplier: Buyer trả giá / chấp nhận / Supplier... không có
    $R5 = $create($BA, $bidA, $form($addrA, ['items' => [$item(['quantity' => '100'])]]), 'invited', [$sid1]);
    [$i5] = $itemsOf($R5);
    $Qw = quote_submit($pdo, $S1, $R5, [$i5 => ['qty' => 10.0, 'price' => 12000.0, 'product_id' => null]], $plus(5), '');
    check('waiting_buyer → Supplier đồng ý: bị từ chối', biz(fn() => quote_agree($pdo, $S1, $Qw, 1)) !== '' && $q($Qw)['status'] === 'waiting_buyer');
    quote_counter_buyer($pdo, $BA, $Qw, 1, [$i5 => ['qty' => 10.0, 'price' => 11000.0, 'product_id' => null]], $plus(5), '');
    check('waiting_supplier → Buyer trả giá: bị từ chối', biz(fn() => quote_counter_buyer($pdo, $BA, $Qw, 2, [$i5 => ['qty' => 10.0, 'price' => 10000.0, 'product_id' => null]], $plus(5), '')) !== ''
        && (int)$q($Qw)['current_round'] === 2);
    check('waiting_supplier → Buyer chấp nhận: bị từ chối', biz(fn() => quote_accept($pdo, $BA, $Qw, 2, $addrA, 'cod')) !== '' && $q($Qw)['status'] === 'waiting_supplier');
    quote_reject($pdo, $BA, $Qw);
    check('waiting_supplier → Buyer từ chối được; sự kiện kết thúc không có số vòng', $q($Qw)['status'] === 'rejected'
        && db_one($pdo, "SELECT round_no FROM negotiation_histories WHERE quotation_id = ? AND action = 'reject'", [$Qw]) === null);

    // ==============================================================
    section('8. Chấp nhận báo giá, tạo đơn (UC-B12, BR18–BR23)');
    // S3 đã từ chối ở mục 4: đặt lại lời mời (dữ liệu thử) để có báo giá thứ ba gửi TRƯỚC khi Q1 được chốt
    db_exec($pdo, "UPDATE rfq_suppliers SET status = 'viewed', decline_reason = NULL WHERE rfq_id = ? AND supplier_id = ?", [$R1, $sid3]);
    $Q3 = quote_submit($pdo, $S3, $R1, [$i1 => ['qty' => 250.0, 'price' => 12000.0, 'product_id' => null], $i2 => ['qty' => 100.0, 'price' => 18000.0, 'product_id' => null]], $plus(6), '');
    check('Phương thức thanh toán ngoài ENUM bị từ chối', str_contains(biz(fn() => quote_accept($pdo, $BA, $Q1, 4, $addrA, 'bitcoin')), 'phương thức'));
    check('Địa chỉ không thuộc Buyer bị từ chối', str_contains(biz(fn() => quote_accept($pdo, $BA, $Q1, 4, $addrB, 'cod')), 'sổ địa chỉ'));
    db_exec($pdo, "UPDATE users SET status = 'locked' WHERE id = ?", [$S1]);
    check('Nhà cung cấp bị khóa sau khi báo giá: chặn chấp nhận, báo rõ', str_contains(biz(fn() => quote_accept($pdo, $BA, $Q1, 4, $addrA, 'cod')), 'bị khóa'));
    db_exec($pdo, "UPDATE users SET status = 'active' WHERE id = ?", [$S1]);
    db_exec($pdo, "UPDATE suppliers SET approval_status = 'pending' WHERE id = ?", [$sid1]);
    check('Nhà cung cấp không còn được duyệt: chặn chấp nhận, báo rõ', str_contains(biz(fn() => quote_accept($pdo, $BA, $Q1, 4, $addrA, 'cod')), 'đã duyệt'));
    db_exec($pdo, "UPDATE suppliers SET approval_status = 'approved' WHERE id = ?", [$sid1]);
    db_exec($pdo, 'UPDATE products SET is_hidden = 1 WHERE id = ?', [$P1]);
    $err = biz(fn() => quote_accept($pdo, $BA, $Q1, 4, $addrA, 'cod'));
    check('Nông sản liên kết bị Admin ẩn: chặn dòng đó, không tạo đơn', str_contains($err, 'bị quản trị viên ẩn') && str_contains($err, 'Cà chua') && db_one($pdo, 'SELECT 1 FROM orders WHERE quotation_id = ?', [$Q1]) === false, $err);
    db_exec($pdo, 'UPDATE products SET is_hidden = 0 WHERE id = ?', [$P1]);
    supplier_set_stock($pdo, $S1, $P1, 250.0);
    $notesBefore = $notes($S1, 'stock_short');
    $err = biz(fn() => quote_accept($pdo, $BA, $Q1, 4, $addrA, 'cod'));
    check('Thiếu hàng: rollback toàn bộ (không đơn, kho giữ nguyên, RFQ chưa chốt) và nhắc Supplier (3c)', str_contains($err, 'không đủ')
        && $stock($P1) == 250.0 && db_one($pdo, 'SELECT 1 FROM orders WHERE quotation_id = ?', [$Q1]) === false
        && (float)db_one($pdo, 'SELECT fulfilled_quantity FROM rfq_items WHERE id = ?', [$i1]) == 0.0 && $notes($S1, 'stock_short') === $notesBefore + 1, $err);
    supplier_set_stock($pdo, $S1, $P1, 1000.0);
    supplier_product_set_status($pdo, $S1, $P1, 'paused');
    $O1 = quote_accept($pdo, $BA, $Q1, 4, $addrA, 'bank_transfer');
    $o = db_row($pdo, 'SELECT * FROM orders WHERE id = ?', [$O1]);
    check('Nông sản tạm ngừng bán vẫn cho chốt (đã chốt trong tài liệu)', $O1 > 0);
    supplier_product_set_status($pdo, $S1, $P1, 'active');
    check('Đơn: DH + 6 số, nguồn rfq, Đã xác nhận, confirmed_at, quotation_id', $o['code'] === sprintf('DH%06d', $O1) && $o['source'] === 'rfq' && $o['status'] === 'confirmed'
        && $o['confirmed_at'] !== null && (int)$o['quotation_id'] === $Q1);
    check('Tổng tiền tính lại ở server: 300 × 12.900 + 100 × 19.000 = 5.770.000', (float)$o['total_amount'] == 5770000.0, $o['total_amount']);
    check('Bản sao người nhận và địa chỉ từ sổ địa chỉ (BR23)', $o['receiver_name'] === 'Người nhận a' && $o['delivery_address_line'] === 'Số 9 đường a' && (int)$o['delivery_province_id'] === $pN1);
    $det = db_all($pdo, 'SELECT * FROM order_details WHERE order_id = ? ORDER BY id', [$O1]);
    check('Dòng đơn: giá báo giá, tên nông sản liên kết hoặc tên dòng RFQ, chỉ dòng liên kết trừ kho', count($det) === 2 && $det[0]['price_type'] === 'quotation'
        && $det[0]['product_name'] === "Cà chua thử $tag" && (int)$det[0]['stock_deducted'] === 1 && $det[1]['product_name'] === 'Cà chua bi' && (int)$det[1]['stock_deducted'] === 0
        && (float)$det[0]['line_total'] == 3870000.0);
    check('Trừ kho nông sản liên kết 300 kg (BR22)', $stock($P1) == 700.0, (string)$stock($P1));
    check('Thanh toán chưa trả đúng phương thức, lịch sử NULL → Đã xác nhận', db_one($pdo, "SELECT COUNT(*) FROM payments WHERE order_id = ? AND method = 'bank_transfer' AND status = 'unpaid' AND amount = 5770000", [$O1]) == 1
        && db_one($pdo, "SELECT COUNT(*) FROM order_status_histories WHERE order_id = ? AND from_status IS NULL AND to_status = 'confirmed'", [$O1]) == 1);
    check('Dòng đơn khớp vòng được chấp nhận (rfq_order_line_errors rỗng)', rfq_order_line_errors($pdo, $O1) === []);
    check('Báo giá Đã chấp nhận; sự kiện accept không có số vòng; Supplier được thông báo', $q($Q1)['status'] === 'accepted'
        && db_one($pdo, "SELECT round_no FROM negotiation_histories WHERE quotation_id = ? AND action = 'accept'", [$Q1]) === null && $notes($S1, 'quotation_accepted') === 1);
    check('Đã chốt 300/500 và 100/200; RFQ vẫn mở', (float)db_one($pdo, 'SELECT fulfilled_quantity FROM rfq_items WHERE id = ?', [$i1]) == 300.0
        && (float)db_one($pdo, 'SELECT fulfilled_quantity FROM rfq_items WHERE id = ?', [$i2]) == 100.0 && db_one($pdo, 'SELECT status FROM rfqs WHERE id = ?', [$R1]) === 'open');
    check('Chấp nhận lại báo giá đã chấp nhận bị từ chối, không tạo đơn thứ hai', biz(fn() => quote_accept($pdo, $BA, $Q1, 4, $addrA, 'cod')) !== ''
        && (int)db_one($pdo, 'SELECT COUNT(*) FROM orders WHERE quotation_id = ?', [$Q1]) === 1);
    check('BR35 sau khi trừ kho: không giảm tồn kho dưới giữ chỗ, giảm về 0 được (không còn giữ chỗ)', biz(fn() => supplier_set_stock($pdo, $S1, $P1, -1.0)) !== ''
        && biz(fn() => supplier_set_stock($pdo, $S1, $P1, 700.0)) === '');
    $err = biz(fn() => quote_accept($pdo, $BA, $Q3, 1, $addrA, 'cod'));
    check('Báo giá 250 kg gửi trước, nay chỉ còn thiếu 200 kg: chấp nhận bị từ chối (BR20), không tạo đơn', str_contains($err, 'BR20')
        && db_one($pdo, 'SELECT 1 FROM orders WHERE quotation_id = ?', [$Q3]) === false, $err);
    check('Supplier đề nghị lại vượt phần còn thiếu tại thời điểm đó bị từ chối (BR16)', str_contains(biz(fn() => quote_supplier_offer($pdo, $S3, $Q3, 1,
        [$i1 => ['qty' => 250.0, 'price' => 12000.0, 'product_id' => null]], $plus(6), '')), 'BR16'));
    quote_supplier_offer($pdo, $S3, $Q3, 1, [$i1 => ['qty' => 200.0, 'price' => 12000.0, 'product_id' => null], $i2 => ['qty' => 100.0, 'price' => 18000.0, 'product_id' => null]], $plus(6), '');
    $nsBefore = $notes($S2, 'quotation_closed');
    quote_accept($pdo, $BA, $Q3, 2, $addrA, 'cod');
    check('Chốt đủ mọi dòng: RFQ Hoàn tất (BR20)', db_one($pdo, 'SELECT status FROM rfqs WHERE id = ?', [$R1]) === 'completed');
    check('Báo giá còn mở chuyển Không được chọn và Supplier được thông báo (BR21)', $q($Q2)['status'] === 'not_selected' && $notes($S2, 'quotation_closed') === $nsBefore + 1);
    check('RFQ đã hoàn tất không nhận thao tác mới', biz(fn() => rfq_extend($pdo, $BA, $R1, $plus(5) . 'T08:00')) !== '' && biz(fn() => rfq_invite_more($pdo, $BA, $R1, [$sid5])) !== '');

    // ==============================================================
    section('9. Ngừng kinh doanh nông sản đang liên kết (Giai đoạn 5)');
    $R6 = $create($BA, $bidA, $form($addrA, ['items' => [$item(['quantity' => '50'])]]), 'invited', [$sid1]);
    [$i6] = $itemsOf($R6);
    $P6 = $newProduct($S1, "Cà chua lưu trữ $tag", $pN1);
    $Q6 = quote_submit($pdo, $S1, $R6, [$i6 => ['qty' => 50.0, 'price' => 12000.0, 'product_id' => $P6]], $plus(5), '');
    check('Xóa nông sản đang có báo giá mở: chỉ chuyển Ngừng kinh doanh', supplier_product_delete($pdo, $S1, $P6) === 'archived'
        && db_one($pdo, 'SELECT status FROM products WHERE id = ?', [$P6]) === 'archived');
    $err = biz(fn() => quote_accept($pdo, $BA, $Q6, 1, $addrA, 'cod'));
    check('Chấp nhận báo giá có nông sản đã ngừng kinh doanh: chặn, nêu rõ dòng, không tạo đơn', str_contains($err, 'ngừng kinh doanh') && str_contains($err, 'Cà chua')
        && db_one($pdo, 'SELECT 1 FROM orders WHERE quotation_id = ?', [$Q6]) === false && $stock($P6) == 1000.0, $err);
    check('Đề nghị mới liên kết nông sản đã ngừng kinh doanh bị từ chối', str_contains(biz(fn() => quote_supplier_offer($pdo, $S1, $Q6, 1, [$i6 => ['qty' => 50.0, 'price' => 1.0, 'product_id' => $P6]], $plus(5), '')), 'ngừng kinh doanh'));

    // ==============================================================
    section('10. Hạn nhận báo giá (BR19, UC-X05), gia hạn, đóng sớm (UC-B13)');
    check('Gia hạn sau ngày cần hàng bị từ chối (BR14)', str_contains(biz(fn() => rfq_extend($pdo, $BA, $R6, $plus(9) . 'T08:00')), 'BR14'));
    check('Gia hạn sớm hơn hạn cũ bị từ chối', biz(fn() => rfq_extend($pdo, $BA, $R6, $plus(1) . 'T08:00')) !== '');
    rfq_extend($pdo, $BA, $R6, $plus(5) . 'T09:30');
    check('Gia hạn hợp lệ', db_one($pdo, 'SELECT expires_at FROM rfqs WHERE id = ?', [$R6]) === $plus(5) . ' 09:30:00');
    check('Múi giờ kết nối database là +07:00, khớp giờ lưu', db_one($pdo, 'SELECT @@session.time_zone') === '+07:00'
        && abs(strtotime((string)db_one($pdo, 'SELECT NOW()')) - strtotime(supplier_now())) < 5);
    db_exec($pdo, 'UPDATE rfqs SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE id = ?', [$R6]);
    check('Quá hạn nhưng chưa chạy UC-X05: chấp nhận bị chặn (BR19)', str_contains(biz(fn() => quote_accept($pdo, $BA, $Q6, 1, $addrA, 'cod')), 'BR19'));
    check('Quá hạn: Supplier không đề nghị, không rút, Buyer không gia hạn (BR19)', str_contains(biz(fn() => quote_withdraw($pdo, $S1, $Q6)), 'BR19')
        && str_contains(biz(fn() => rfq_extend($pdo, $BA, $R6, $plus(6) . 'T08:00')), 'BR19'));
    $exp = (string)db_one($pdo, 'SELECT expires_at FROM rfqs WHERE id = ?', [$R6]);
    $nb = $notes($BA, 'rfq_expired');
    $ns = $notes($S1, 'quotation_closed');
    $n1 = rfq_expire_due($pdo);
    $n2 = rfq_expire_due($pdo);
    $r6 = db_row($pdo, 'SELECT * FROM rfqs WHERE id = ?', [$R6]);
    check('UC-X05: RFQ Hết hạn, thời điểm kết thúc = hạn nhận báo giá', $n1 >= 1 && $r6['status'] === 'expired' && $r6['closed_at'] === $exp);
    check('UC-X05: báo giá mở Không được chọn; chạy lần 2 không thông báo trùng', $q($Q6)['status'] === 'not_selected' && $n2 === 0
        && $notes($BA, 'rfq_expired') === $nb + 1 && $notes($S1, 'quotation_closed') === $ns + 1);
    $R7 = $create($BA, $bidA, $form($addrA, ['items' => [$item(['quantity' => '50'])]]), 'invited', [$sid1, $sid2]);
    [$i7] = $itemsOf($R7);
    $Q7 = quote_submit($pdo, $S1, $R7, [$i7 => ['qty' => 50.0, 'price' => 12000.0, 'product_id' => null]], $plus(5), '');
    rfq_close($pdo, $BA, $R7);
    check('Đóng sớm: RFQ Đã đóng, người đóng là Buyer, báo giá Không được chọn', db_one($pdo, 'SELECT status FROM rfqs WHERE id = ?', [$R7]) === 'closed'
        && (int)db_one($pdo, 'SELECT closed_by FROM rfqs WHERE id = ?', [$R7]) === $BA && $q($Q7)['status'] === 'not_selected');
    check('RFQ đã đóng: Supplier chưa báo giá không gửi được nữa', biz(fn() => quote_submit($pdo, $S2, $R7, [$i7 => ['qty' => 5.0, 'price' => 1.0, 'product_id' => null]], $plus(5), '')) !== '');

    // ==============================================================
    section('11. Đồng thời (tiến trình song song)');
    // a. Hai lần chấp nhận cùng một báo giá
    $Ra = $create($BA, $bidA, $form($addrA, ['items' => [$item(['quantity' => '100'])]]), 'invited', [$sid1, $sid2]);
    [$ia] = $itemsOf($Ra);
    $Qa1 = quote_submit($pdo, $S1, $Ra, [$ia => ['qty' => 60.0, 'price' => 12000.0, 'product_id' => $P1]], $plus(5), '');
    $Qa2 = quote_submit($pdo, $S2, $Ra, [$ia => ['qty' => 60.0, 'price' => 12100.0, 'product_id' => null]], $plus(5), '');
    $st0 = $stock($P1);
    $out = $spawn([['accept', ['uid' => $BA, 'qid' => $Qa1, 'round' => 1, 'addr' => $addrA], 0], ['accept', ['uid' => $BA, 'qid' => $Qa1, 'round' => 1, 'addr' => $addrA], 0]]);
    $oks = count(array_filter($out, fn($o) => str_starts_with($o, 'ok:')));
    check('Bấm chấp nhận hai lần cùng lúc: đúng một đơn, trừ kho một lần', $oks === 1 && (int)db_one($pdo, 'SELECT COUNT(*) FROM orders WHERE quotation_id = ?', [$Qa1]) === 1
        && $stock($P1) == $st0 - 60, implode(' | ', $out));
    // b. Hai báo giá cùng lúc, tổng vượt số lượng cần
    $Rb = $create($BA, $bidA, $form($addrA, ['items' => [$item(['quantity' => '100'])]]), 'invited', [$sid1, $sid2]);
    [$ib] = $itemsOf($Rb);
    $Qb1 = quote_submit($pdo, $S1, $Rb, [$ib => ['qty' => 60.0, 'price' => 12000.0, 'product_id' => null]], $plus(5), '');
    $Qb2 = quote_submit($pdo, $S2, $Rb, [$ib => ['qty' => 60.0, 'price' => 12100.0, 'product_id' => null]], $plus(5), '');
    $out = $spawn([['accept', ['uid' => $BA, 'qid' => $Qb1, 'round' => 1, 'addr' => $addrA], 0], ['accept', ['uid' => $BA, 'qid' => $Qb2, 'round' => 1, 'addr' => $addrA], 0]]);
    $oks = count(array_filter($out, fn($o) => str_starts_with($o, 'ok:')));
    check('Hai báo giá 60 + 60 cho dòng cần 100 chấp nhận cùng lúc: một đơn, đã chốt 60 ≤ 100 (BR20)', $oks === 1
        && (float)db_one($pdo, 'SELECT fulfilled_quantity FROM rfq_items WHERE id = ?', [$ib]) == 60.0 && count(array_filter($out, fn($o) => str_contains($o, 'BR20'))) === 1, implode(' | ', $out));
    // c. Hai RFQ khác nhau cùng một nông sản chỉ đủ cho một
    $Pc = $newProduct($S1, "Cà chua ít $tag", $pN1, ['stock_quantity' => 100.0]);
    $Rc1 = $create($BA, $bidA, $form($addrA, ['items' => [$item(['quantity' => '80'])]]), 'invited', [$sid1]);
    $Rc2 = $create($BB, $bidB, $form($addrB, ['items' => [$item(['quantity' => '80'])]]), 'invited', [$sid1]);
    $Qc1 = quote_submit($pdo, $S1, $Rc1, [$itemsOf($Rc1)[0] => ['qty' => 80.0, 'price' => 12000.0, 'product_id' => $Pc]], $plus(5), '');
    $Qc2 = quote_submit($pdo, $S1, $Rc2, [$itemsOf($Rc2)[0] => ['qty' => 80.0, 'price' => 12000.0, 'product_id' => $Pc]], $plus(5), '');
    $out = $spawn([['accept', ['uid' => $BA, 'qid' => $Qc1, 'round' => 1, 'addr' => $addrA], 0], ['accept', ['uid' => $BB, 'qid' => $Qc2, 'round' => 1, 'addr' => $addrB], 0]]);
    check('Hai Buyer chốt cùng nông sản chỉ đủ cho một: một đơn, kho còn 20 không âm (BR22)', count(array_filter($out, fn($o) => str_starts_with($o, 'ok:'))) === 1 && $stock($Pc) == 20.0, implode(' | ', $out));
    // d. Supplier sửa báo giá đúng lúc Buyer chấp nhận
    $Rd = $create($BA, $bidA, $form($addrA, ['items' => [$item(['quantity' => '100'])]]), 'invited', [$sid1]);
    [$id_] = $itemsOf($Rd);
    $Qd = quote_submit($pdo, $S1, $Rd, [$id_ => ['qty' => 50.0, 'price' => 12000.0, 'product_id' => null]], $plus(5), '');
    $out = $spawn([['accept', ['uid' => $BA, 'qid' => $Qd, 'round' => 1, 'addr' => $addrA], 0],
                   ['offer', ['uid' => $S1, 'qid' => $Qd, 'round' => 1, 'lines' => [$id_ => ['qty' => 90.0, 'price' => 15000.0, 'product_id' => null]], 'date' => $plus(5)], 0]]);
    $ord = db_row($pdo, 'SELECT * FROM orders WHERE quotation_id = ?', [$Qd]);
    $okAccept = str_starts_with($out[0], 'ok:');
    $okOffer = str_starts_with($out[1], 'ok:');
    $consistent = $okAccept !== $okOffer && ($okAccept
        ? ($ord !== null && (float)$ord['total_amount'] == 600000.0 && rfq_order_line_errors($pdo, (int)$ord['id']) === [] && (int)$q($Qd)['current_round'] === 1)
        : ($ord === null && (int)$q($Qd)['current_round'] === 2 && (str_contains($out[0], 'vừa được cập nhật') || str_contains($out[0], 'đã kết thúc'))));
    check('Supplier sửa đúng lúc Buyer chấp nhận: hoặc chốt vòng 1 (600.000 đ), hoặc báo "vừa được cập nhật"; không chốt nửa vời', $consistent, implode(' | ', $out));
    // e. Supplier giảm tồn kho / ngừng kinh doanh đúng lúc Buyer chấp nhận
    $Pe = $newProduct($S1, "Cà chua đua $tag", $pN1, ['stock_quantity' => 100.0]);
    $Re = $create($BA, $bidA, $form($addrA, ['items' => [$item(['quantity' => '80'])]]), 'invited', [$sid1]);
    $Qe = quote_submit($pdo, $S1, $Re, [$itemsOf($Re)[0] => ['qty' => 80.0, 'price' => 12000.0, 'product_id' => $Pe]], $plus(5), '');
    $out = $spawn([['accept', ['uid' => $BA, 'qid' => $Qe, 'round' => 1, 'addr' => $addrA], 0], ['stock', ['uid' => $S1, 'pid' => $Pe, 'stock' => 50], 0]]);
    $ordE = db_one($pdo, 'SELECT id FROM orders WHERE quotation_id = ?', [$Qe]);
    $se = $stock($Pe);
    check('Giảm tồn kho (đặt 50) đúng lúc chấp nhận 80: kho cuối 50; hoặc có đơn (chốt trước), hoặc chấp nhận báo "không đủ"; không bao giờ âm',
        str_starts_with($out[1], 'ok') && abs($se - 50) < 0.01 && (($ordE !== false && str_starts_with($out[0], 'ok:')) || ($ordE === false && str_contains($out[0], 'không đủ'))),
        implode(' | ', $out) . " stock=$se");
    $Pf = $newProduct($S1, "Cà chua ngừng $tag", $pN1, ['stock_quantity' => 100.0]);
    $Rf = $create($BA, $bidA, $form($addrA, ['items' => [$item(['quantity' => '80'])]]), 'invited', [$sid1]);
    $Qf = quote_submit($pdo, $S1, $Rf, [$itemsOf($Rf)[0] => ['qty' => 80.0, 'price' => 12000.0, 'product_id' => $Pf]], $plus(5), '');
    $out = $spawn([['accept', ['uid' => $BA, 'qid' => $Qf, 'round' => 1, 'addr' => $addrA], 0], ['archive', ['uid' => $S1, 'pid' => $Pf], 0]]);
    $ordF = db_one($pdo, 'SELECT id FROM orders WHERE quotation_id = ?', [$Qf]);
    $pf = db_row($pdo, 'SELECT status, stock_quantity FROM products WHERE id = ?', [$Pf]);
    check('Ngừng kinh doanh đúng lúc chấp nhận: có đơn thì kho đã trừ 80; không đơn thì báo "ngừng kinh doanh"; nông sản luôn archived',
        $pf['status'] === 'archived' && (($ordF !== false && (float)$pf['stock_quantity'] == 20.0) || ($ordF === false && (float)$pf['stock_quantity'] == 100.0 && str_contains($out[0], 'ngừng kinh doanh'))),
        implode(' | ', $out) . ' ' . json_encode($pf));
    // f. Gia hạn đúng lúc rfq_expire_due chạy (RFQ vừa quá hạn)
    $Rg = $create($BA, $bidA, $form($addrA, ['items' => [$item(['quantity' => '80'])]]), 'invited', [$sid1, $sid2]);
    $Qg = quote_submit($pdo, $S1, $Rg, [$itemsOf($Rg)[0] => ['qty' => 80.0, 'price' => 12000.0, 'product_id' => null]], $plus(5), '');
    db_exec($pdo, 'UPDATE rfqs SET expires_at = NOW() - INTERVAL 1 SECOND WHERE id = ?', [$Rg]);
    $exp = (string)db_one($pdo, 'SELECT expires_at FROM rfqs WHERE id = ?', [$Rg]);
    $nb = $notes($BA, 'rfq_expired');
    $ns = $notes($S1, 'quotation_closed');
    $out = $spawn([['extend', ['uid' => $BA, 'rfq' => $Rg, 'raw' => $plus(5) . 'T10:00'], 0], ['expire', [], 0], ['expire', [], 0], ['expire', [], 0]]);
    $rg = db_row($pdo, 'SELECT * FROM rfqs WHERE id = ?', [$Rg]);
    check('Gia hạn đúng lúc UC-X05 chạy: RFQ Hết hạn, hạn không đổi, gia hạn bị từ chối (BR19)', $rg['status'] === 'expired' && $rg['expires_at'] === $exp
        && str_starts_with($out[0], 'biz:'), implode(' | ', $out));
    check('Ba tiến trình UC-X05 cùng lúc: báo giá chuyển Không được chọn và thông báo đúng một lần', $q($Qg)['status'] === 'not_selected'
        && $notes($BA, 'rfq_expired') === $nb + 1 && $notes($S1, 'quotation_closed') === $ns + 1, ($notes($BA, 'rfq_expired') - $nb) . '/' . ($notes($S1, 'quotation_closed') - $ns));

    // g. Thao tác ghi phải khóa RFQ trước: kết nối khác đang giữ khóa RFQ thì chấp nhận và đề nghị mới phải chờ (hết 2 giây thì bỏ)
    $Rh = $create($BA, $bidA, $form($addrA, ['items' => [$item(['quantity' => '80'])]]), 'invited', [$sid1]);
    [$ih] = $itemsOf($Rh);
    $Qh = quote_submit($pdo, $S1, $Rh, [$ih => ['qty' => 80.0, 'price' => 12000.0, 'product_id' => null]], $plus(5), '');
    $other = new PDO($dsn, $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $other->beginTransaction();
    $other->query('SELECT id FROM rfqs WHERE id = ' . $Rh . ' FOR UPDATE')->fetchAll();
    $out = $spawn([['accept', ['uid' => $BA, 'qid' => $Qh, 'round' => 1, 'addr' => $addrA, 'lockwait' => 2], 0],
                   ['offer', ['uid' => $S1, 'qid' => $Qh, 'round' => 1, 'lines' => [$ih => ['qty' => 70.0, 'price' => 11000.0, 'product_id' => null]], 'date' => $plus(5), 'lockwait' => 2], 0]]);
    $other->rollBack();
    $other = null;
    // Hết giờ chờ khóa (1205): tx() chạy lại 2 lần rồi báo "Hệ thống đang bận" (lỗi nghiệp vụ, không trang 500; sửa 14/12/2026)
    check('RFQ đang bị khóa ở kết nối khác: chấp nhận và đề nghị mới đều chờ khóa RFQ (hết giờ chờ, thử lại rồi báo đang bận), không ghi gì',
        str_starts_with($out[0], 'biz:Hệ thống đang bận') && str_starts_with($out[1], 'biz:Hệ thống đang bận') && db_one($pdo, 'SELECT 1 FROM orders WHERE quotation_id = ?', [$Qh]) === false && (int)$q($Qh)['current_round'] === 1,
        implode(' | ', $out));

    // ==============================================================
    section('12. Toàn vẹn sau các thao tác');
    $bad = (int)db_one($pdo, 'SELECT COUNT(*) FROM rfq_items WHERE fulfilled_quantity > quantity OR fulfilled_quantity < 0');
    check('Không dòng RFQ nào chốt vượt số lượng cần', $bad === 0);
    $sids = implode(',', [$sid1, $sid2, $sid3]);
    $bad = 0;
    foreach (db_all($pdo, "SELECT id FROM orders WHERE source = 'rfq' AND supplier_id IN ($sids)") as $r) {
        $bad += count(rfq_order_line_errors($pdo, (int)$r['id']));
    }
    check('Mọi đơn RFQ thử khớp vòng được chấp nhận', $bad === 0);
    check('Không nông sản thử nào có tồn kho âm hoặc giữ chỗ vượt tồn kho', (int)db_one($pdo, "SELECT COUNT(*) FROM products WHERE supplier_id IN ($sids) AND (stock_quantity < 0 OR reserved_quantity > stock_quantity)") === 0);
} catch (Throwable $e) {
    check('Không có lỗi ngoài dự kiến', false, get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
}

echo PHP_EOL . "Kết quả: $pass PASS, $fail FAIL" . PHP_EOL;
$cleanup();
exit($fail === 0 ? 0 : 1);
