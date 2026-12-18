<?php
/**
 * Kiểm thử Giai đoạn 4 (trang chủ, Marketplace, chi tiết, dư thừa, mùa vụ, nhà cung cấp) trên database thật.
 * Gọi thẳng các hàm trong includes/catalog.php, pricing.php, supply.php, directory.php.
 *
 * Dùng (sau khi import database.sql, init.sql, seed.sql):
 *   php tests/catalog_test.php <dsn> <user> <pass>
 *   XAMPP: C:\xampp\php\php.exe tests\catalog_test.php "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
 *
 * Dữ liệu thử được chèn trong một transaction rồi ROLLBACK, nên dữ liệu không đổi (bộ đếm AUTO_INCREMENT
 * vẫn có thể tăng). Không chạy trên database của website đã triển khai.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
if ($argc < 4) {
    fwrite(STDERR, "Cách dùng: php tests/catalog_test.php <dsn> <user> <pass>\n");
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
/** Toàn bộ id của một lần tìm (gom mọi trang) */
function all_ids(PDO $pdo, array $in): array
{
    $f = catalog_filters($in);
    $f['page'] = 1;
    $r = catalog_search($pdo, $f, 1000);
    return array_map(static function (array $x): int { return (int)$x['id']; }, $r['items']);
}

if ((int)db_one($pdo, 'SELECT COUNT(*) FROM products') === 0) {
    fwrite(STDERR, "Database chưa có dữ liệu demo (seed.sql).\n");
    exit(2);
}

// ---------------------------------------------------------------- Bộ so sánh độc lập (oracle)
// Đọc mọi nông sản bằng câu SQL đơn giản rồi lọc bằng PHP, để đối chiếu với catalog_search().
function oracle_rows(PDO $pdo): array
{
    $rows = db_all($pdo, "SELECT p.*, s.approval_status, s.rating_avg, s.rating_count, u.status AS ustatus,
            c.is_active AS c_active, c.parent_id AS c_parent, cp.is_active AS cp_active, pr.region
        FROM products p JOIN suppliers s ON s.id = p.supplier_id JOIN users u ON u.id = s.user_id
        JOIN categories c ON c.id = p.category_id LEFT JOIN categories cp ON cp.id = c.parent_id
        JOIN provinces pr ON pr.id = p.province_id");
    $now = (string)db_one($pdo, 'SELECT NOW()');
    $lots = db_all($pdo, 'SELECT * FROM surplus_products ORDER BY id');
    foreach ($rows as &$r) {
        $r['avail'] = round((float)$r['stock_quantity'] - (float)$r['reserved_quantity'], 2);
        // Giai đoạn 8 (góp ý A1, BR09): số dư của đợt chưa kết thúc nhưng chưa bán được (sắp diễn ra / bị ẩn) dành riêng cho đợt
        foreach ($lots as $l) {
            if ((int)$l['product_id'] === (int)$r['id'] && (int)$l['is_closed'] === 0 && (float)$l['remaining_quantity'] > 0
                && $l['end_at'] > $now && ($l['start_at'] > $now || (int)$l['is_hidden'] === 1)) {
                $r['avail'] = round($r['avail'] - max(0.0, (float)$l['remaining_quantity'] - (float)$l['reserved_quantity']), 2);
            }
        }
        $r['visible'] = $r['status'] === 'active' && (int)$r['is_hidden'] === 0 && $r['approval_status'] === 'approved'
            && $r['ustatus'] === 'active' && (int)$r['c_active'] === 1 && ($r['c_parent'] === null || (int)$r['cp_active'] === 1);
        $r['eff'] = (float)$r['base_price'];
        $r['deal'] = false;
        foreach ($lots as $l) {
            if ((int)$l['product_id'] === (int)$r['id'] && (int)$l['is_closed'] === 0 && (int)$l['is_hidden'] === 0
                && (float)$l['remaining_quantity'] > 0 && $l['start_at'] <= $now && $l['end_at'] > $now) {
                $sa = min((float)$l['remaining_quantity'] - (float)$l['reserved_quantity'], $r['avail']);
                if ($sa > 0) {
                    $r['eff'] = min((float)$l['discount_price'], (float)$r['base_price']);
                    $r['deal'] = true;
                }
                break;
            }
        }
    }
    unset($r);
    return $rows;
}
/** Bỏ dấu tiếng Việt (không cần extension intl, XAMPP mặc định có thể chưa bật) */
function fold(string $s): string
{
    static $map = null;
    if ($map === null) {
        $map = ['đ' => 'd'];
        $groups = ['a' => 'àáảãạăằắẳẵặâầấẩẫậ', 'e' => 'èéẻẽẹêềếểễệ', 'i' => 'ìíỉĩị', 'o' => 'òóỏõọôồốổỗộơờớởỡợ',
                   'u' => 'ùúủũụưừứửữự', 'y' => 'ỳýỷỹỵ'];
        foreach ($groups as $plain => $chars) {
            foreach (preg_split('//u', $chars, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
                $map[$ch] = $plain;
            }
        }
    }
    return strtr(mb_strtolower($s, 'UTF-8'), $map);
}
function oracle(PDO $pdo, array $rows, array $in): array
{
    $f = catalog_filters($in);
    $catIds = null;
    if ($f['cat'] !== '' && ($cat = category_by_slug($pdo, $f['cat'])) !== null) {
        $catIds = category_ids_with_children($pdo, $cat);
    }
    $today = date('Y-m-d');
    $out = array_filter($rows, static function (array $r) use ($f, $catIds, $pdo, $today): bool {
        if (!$r['visible'] || ($f['stock'] !== 'all' && $r['avail'] <= 0)) {
            return false;
        }
        foreach (preg_split('/\s+/u', $f['q'], -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) {
            if (mb_strpos(fold($r['name']), fold($w)) === false) {
                return false;
            }
        }
        if ($catIds !== null && !in_array((int)$r['category_id'], $catIds, true)) {
            return false;
        }
        if ($f['area'] !== '') {
            if (isset(REGION_LABELS[$f['area']]) ? $r['region'] !== $f['area'] : (int)$r['province_id'] !== (int)$f['area']) {
                return false;
            }
        }
        if ($f['price_min'] !== null && $r['eff'] < $f['price_min']) { return false; }
        if ($f['price_max'] !== null && $r['eff'] > $f['price_max']) { return false; }
        if ($f['need'] !== null && ($r['avail'] < $f['need'] || (float)$r['min_order_qty'] > $f['need'])) { return false; }
        if ($f['harvest'] !== '') {
            $from = date('Y-m-d', strtotime("-{$f['harvest']} day"));
            if ($r['harvest_date'] === null || $r['harvest_date'] < $from || $r['harvest_date'] > $today) { return false; }
        }
        if ($f['quality'] !== '' && $r['quality_grade'] !== $f['quality']) { return false; }
        if ($f['std'] !== [] && !in_array($r['farming_standard'], $f['std'], true)) { return false; }
        if ($f['deal'] && !$r['deal']) { return false; }
        return true;
    });
    $cmp = [
        'newest'     => static function ($a, $b) { return [$b['created_at'], (int)$b['id']] <=> [$a['created_at'], (int)$a['id']]; },
        'price_asc'  => static function ($a, $b) { return [$a['eff'], (int)$a['id']] <=> [$b['eff'], (int)$b['id']]; },
        'price_desc' => static function ($a, $b) { return [$b['eff'], (int)$b['id']] <=> [$a['eff'], (int)$a['id']]; },
        'rating'     => static function ($a, $b) {
            return [(float)$b['rating_avg'], (int)$b['rating_count'], $b['created_at'], (int)$b['id']]
                <=> [(float)$a['rating_avg'], (int)$a['rating_count'], $a['created_at'], (int)$a['id']];
        },
        'popular'    => static function ($a, $b) { return [(int)$b['view_count'], (int)$a['id']] <=> [(int)$a['view_count'], (int)$b['id']]; },
    ][$f['sort']];
    usort($out, static function ($a, $b) use ($cmp, $f) {
        if ($f['stock'] === 'all' && (($a['avail'] > 0) !== ($b['avail'] > 0))) {
            return $a['avail'] > 0 ? -1 : 1;
        }
        return $cmp($a, $b);
    });
    return array_map(static function ($r) { return (int)$r['id']; }, array_values($out));
}

// ================================================================ 1. Bộ lọc Marketplace so với oracle
section('1. Tìm kiếm, lọc, sắp xếp (UC-C05) khớp với cách tính độc lập');
$rows = oracle_rows($pdo);
$cases = [
    [], ['q' => 'cà chua'], ['q' => 'ca chua'], ['q' => 'da lat'], ['q' => 'ĐÀ LẠT'], ['q' => 'thanh long ruot'],
    ['cat' => 'trai-cay'], ['cat' => 'rau-an-la'], ['area' => 'north'], ['area' => 'south'], ['area' => '26'],
    ['price_min' => '10000', 'price_max' => '30000'], ['price_max' => '12000', 'sort' => 'price_asc'],
    ['need' => '3000'], ['need' => '2,5'], ['harvest' => '3'], ['harvest' => '30'], ['quality' => 'uneven'],
    ['std' => ['organic', 'vietgap']], ['deal' => '1'], ['stock' => 'all'], ['stock' => 'all', 'sort' => 'price_desc'],
    ['sort' => 'rating'], ['sort' => 'popular'], ['cat' => 'rau-cu', 'area' => 'central', 'sort' => 'price_desc'],
];
foreach ($cases as $in) {
    $got = all_ids($pdo, $in);
    $exp = oracle($pdo, $rows, $in);
    check('Bộ lọc ' . json_encode($in, JSON_UNESCAPED_UNICODE) . ' → ' . count($exp) . ' nông sản', $got === $exp,
        'được ' . implode(',', $got) . ' / cần ' . implode(',', $exp));
}
// 120 tổ hợp ngẫu nhiên
mt_srand(2026);
$keys = ['q' => ['ca', 'da lat', 'gao', 'xoai', 'rau', 'h'], 'cat' => ['rau-cu', 'trai-cay', 'gao', 'cu', 'nam'],
    'area' => ['north', 'central', 'south', '26', '27', '31'], 'price_max' => ['10000', '30000', '100000'],
    'price_min' => ['5000', '20000'], 'need' => ['50', '500', '1000'], 'harvest' => ['3', '7', '30'],
    'quality' => ['standard', 'uneven'], 'deal' => ['1'], 'stock' => ['all'], 'sort' => array_keys(CATALOG_SORTS)];
$bad = 0;
for ($i = 0; $i < 120; $i++) {
    $in = [];
    foreach ($keys as $k => $vals) {
        if (mt_rand(0, 3) === 0) {
            $in[$k] = $vals[mt_rand(0, count($vals) - 1)];
        }
    }
    if (mt_rand(0, 4) === 0) {
        $in['std'] = [array_keys(FARMING_LABELS)[mt_rand(0, 3)]];
    }
    if (all_ids($pdo, $in) !== oracle($pdo, $rows, $in)) {
        $bad++;
        echo '        lệch: ' . json_encode($in, JSON_UNESCAPED_UNICODE) . PHP_EOL;
    }
}
check('120 tổ hợp bộ lọc ngẫu nhiên đều khớp', $bad === 0, "$bad tổ hợp lệch");

// ================================================================ 2. Phân trang
section('2. Phân trang 12 nông sản mỗi trang');
$allIds = all_ids($pdo, ['stock' => 'all']);
$pages = [];
$p = 1;
do {
    $r = catalog_search($pdo, catalog_filters(['stock' => 'all', 'page' => (string)$p]));
    $pages[] = array_map('intval', array_column($r['items'], 'id'));
    $p++;
} while ($p <= $r['pages']);
check('Mỗi trang tối đa 12', max(array_map('count', $pages)) <= CATALOG_PER_PAGE);
check('Gộp các trang = danh sách đầy đủ, không trùng, không sót', array_merge(...$pages) === $allIds);
$r = catalog_search($pdo, catalog_filters(['page' => '999']));
check('Trang vượt quá số trang được đưa về trang cuối', $r['page'] === $r['pages'] && count($r['items']) > 0);
check('page=0, page=-1, page=abc đều thành trang 1', catalog_filters(['page' => '0'])['page'] === 1
    && catalog_filters(['page' => '-1'])['page'] === 1 && catalog_filters(['page' => 'abc'])['page'] === 1);
check('pager_pages(6, 20) = 1 … 4 5 6 7 8 … 20', pager_pages(6, 20) === [1, null, 4, 5, 6, 7, 8, null, 20]);

// Mọi link do server tạo (URL sau AJAX, phân trang, bỏ chip) phải đọc lại ra đúng bộ lọc cũ
$roundBad = [];
$tryKeys = $keys + ['need' => ['1000', '2.5', '3000,5', '12345678.25', '0.01'], 'supplier' => ['htx-rau-sach-don-duong']];
mt_srand(7);
for ($i = 0; $i < 200; $i++) {
    $in = [];
    foreach ($tryKeys as $k => $vals) {
        if (mt_rand(0, 2) === 0) {
            $in[$k] = $vals[mt_rand(0, count($vals) - 1)];
        }
    }
    if (mt_rand(0, 2) === 0) {
        $in['std'] = array_slice(array_keys(FARMING_LABELS), mt_rand(0, 2), mt_rand(1, 2));
    }
    $in['page'] = (string)mt_rand(1, 3);
    $f = catalog_filters($in);
    parse_str((string)parse_url(catalog_url($f), PHP_URL_QUERY), $back);
    $again = catalog_filters($back);
    if ($again != $f) {
        $roundBad[] = json_encode($in);
    }
}
check('200 bộ lọc ngẫu nhiên: link do server tạo đọc lại ra đúng bộ lọc (gồm số lượng cần mua)', $roundBad === [], implode(' ', array_slice($roundBad, 0, 3)));
$f1000 = catalog_filters(['need' => '1000']);
parse_str((string)parse_url(catalog_url($f1000, ['page' => 2]), PHP_URL_QUERY), $back);
check('need=1000: link trang 2 ghi need=1000, không ghi 1.000', ($back['need'] ?? '') === '1000', catalog_url($f1000, ['page' => 2]));
$r1 = catalog_search($pdo, $f1000);
$r2 = catalog_search($pdo, catalog_filters($back));
check('need=1000: trang 2 vẫn giữ điều kiện (cùng tổng số)', $r1['total'] === $r2['total'] && $r1['total'] < count(all_ids($pdo, [])), $r1['total'] . ' / ' . $r2['total']);
$bad = catalog_filters(['need' => '1.000']);
check('need=1.000: không lặng lẽ bỏ, có lời báo nhập 1000', $bad['need'] === null && str_contains((string)$bad['need_error'], 'nhập 1000'));

// ================================================================ 3. Đầu vào độc hại
section('3. Đầu vào độc hại không gây lỗi, không vượt bộ lọc');
$total = count(all_ids($pdo, []));
$evil = [
    ['q' => "' OR 1=1 -- "], ['q' => '%'], ['q' => '_'], ['q' => '\\'], ['q' => '!'], ['q' => str_repeat('a', 5000)],
    ['q' => ['mảng']], ['q' => "c\x00a"], ['q' => "\xC3\x28"], ['cat' => "rau-cu' OR '1'='1"], ['cat' => ['x']],
    ['area' => '1 OR 1=1'], ['area' => '-5'], ['area' => '99999'], ['sort' => 'p.id; DROP TABLE products'],
    ['sort' => 'eff_price'], ['price_min' => '1e9'], ['price_max' => '-1'], ['need' => '1.000'], ['need' => '0'],
    ['std' => ["organic' OR 1=1"]], ['std' => 'organic'], ['harvest' => '3 OR 1=1'], ['quality' => 'uneven OR 1'],
    ['page' => '99999999999999999999'], ['supplier' => '../../etc'], ['stock' => 'all OR 1'],
];
$okAll = true;
foreach ($evil as $in) {
    try {
        $ids = all_ids($pdo, $in);
        if (count($ids) > $total && !isset($in['stock'])) {
            $okAll = false;
            echo '        vượt bộ lọc: ' . json_encode($in) . PHP_EOL;
        }
    } catch (Throwable $e) {
        $okAll = false;
        echo '        lỗi: ' . json_encode($in) . ' ' . $e->getMessage() . PHP_EOL;
    }
}
check(count($evil) . ' kiểu đầu vào độc hại chạy không lỗi và không trả quá phạm vi', $okAll);
check("Từ khóa '%' và '_' tìm đúng ký tự, không thành ký tự đại diện", all_ids($pdo, ['q' => '%']) === [] && all_ids($pdo, ['q' => '_']) === []);
check('Câu tiêm SQL trong từ khóa trả 0 kết quả', all_ids($pdo, ['q' => "' OR 1=1 -- "]) === []);
check('Sắp xếp lạ quay về mặc định', catalog_filters(['sort' => 'p.id; DROP TABLE products'])['sort'] === 'newest');
check('Tiêu chuẩn lạ bị bỏ, chỉ giữ giá trị trong danh sách', catalog_filters(['std' => ["organic' OR 1=1", 'organic']])['std'] === ['organic']);
check('Bảng products vẫn còn', (int)db_one($pdo, 'SELECT COUNT(*) FROM products') > 0);

// ================================================================ 4. Quy tắc hiển thị (dữ liệu thử trong transaction)
section('4. Quy tắc hiển thị: nông sản ẩn không lọt ra trang công khai');
$pdo->beginTransaction();
try {
    $base = db_row($pdo, "SELECT p.* FROM products p JOIN suppliers s ON s.id = p.supplier_id WHERE s.slug = 'htx-rau-sach-don-duong' LIMIT 1");
    $mk = static function (string $name, array $over = []) use ($pdo, $base): int {
        $row = array_merge([
            'supplier_id' => $base['supplier_id'], 'category_id' => $base['category_id'], 'province_id' => $base['province_id'],
            'name' => $name, 'slug' => 'kiem-thu-' . bin2hex(random_bytes(5)), 'unit' => 'kg', 'base_price' => 20000,
            'stock_quantity' => 100, 'reserved_quantity' => 0, 'min_order_qty' => 1, 'status' => 'active', 'is_hidden' => 0,
        ], $over);
        $cols = implode(', ', array_keys($row));
        return db_insert($pdo, "INSERT INTO products ($cols) VALUES (" . implode(',', array_fill(0, count($row), '?')) . ')', array_values($row));
    };
    $ok = $mk('Kiemthu hienthi binhthuong');
    $paused = $mk('Kiemthu hienthi tamngung', ['status' => 'paused']);
    $archived = $mk('Kiemthu hienthi ngungkd', ['status' => 'archived']);
    $hidden = $mk('Kiemthu hienthi admin an', ['is_hidden' => 1, 'hidden_reason' => 'Thử']);
    $soldout = $mk('Kiemthu hienthi het hang', ['stock_quantity' => 50, 'reserved_quantity' => 50]);
    $pendingSup = (int)db_one($pdo, "SELECT id FROM suppliers WHERE approval_status = 'pending' LIMIT 1");
    $rejectedSup = (int)db_one($pdo, "SELECT id FROM suppliers WHERE approval_status = 'rejected' LIMIT 1");
    $pend = $mk('Kiemthu hienthi ncc cho duyet', ['supplier_id' => $pendingSup]);
    $rej = $mk('Kiemthu hienthi ncc tu choi', ['supplier_id' => $rejectedSup]);
    $ids = all_ids($pdo, ['q' => 'kiemthu hienthi']);
    check('Chỉ nông sản bình thường hiện', $ids === [$ok], implode(',', $ids));
    check('Hiện cả hàng hết: thêm nông sản hết hàng, xếp sau', all_ids($pdo, ['q' => 'kiemthu hienthi', 'stock' => 'all']) === [$ok, $soldout]);
    $guest = null;
    check('Khách mở nông sản tạm ngừng / ngừng KD / bị ẩn → không thấy (404)',
        catalog_product_for_viewer($pdo, $paused, $guest) === null && catalog_product_for_viewer($pdo, $archived, $guest) === null
        && catalog_product_for_viewer($pdo, $hidden, $guest) === null);
    check('Khách mở nông sản của NCC chưa duyệt / bị từ chối → không thấy',
        catalog_product_for_viewer($pdo, $pend, $guest) === null && catalog_product_for_viewer($pdo, $rej, $guest) === null);
    check('Khách mở nông sản hết hàng vẫn thấy (trang ghi Hết hàng)', catalog_product_for_viewer($pdo, $soldout, $guest) !== null);
    $owner = ['role' => ROLE_SUPPLIER, 'supplier_id' => (int)$base['supplier_id']];
    $other = ['role' => ROLE_SUPPLIER, 'supplier_id' => (int)$base['supplier_id'] + 1];
    $buyer = ['role' => ROLE_BUYER, 'supplier_id' => null];
    $admin = ['role' => ROLE_ADMIN, 'supplier_id' => null];
    $pv = catalog_product_for_viewer($pdo, $hidden, $owner);
    check('Chủ nông sản xem trước được nông sản bị ẩn, kèm lý do của Admin', $pv !== null && !$pv['public']
        && str_contains(implode(' ', $pv['reasons']), 'Thử'));
    check('Admin xem trước được', catalog_product_for_viewer($pdo, $paused, $admin) !== null);
    check('NCC khác và Buyer không xem được (không lộ dữ liệu của người khác)',
        catalog_product_for_viewer($pdo, $hidden, $other) === null && catalog_product_for_viewer($pdo, $hidden, $buyer) === null);
    check('id không tồn tại → null', catalog_product_for_viewer($pdo, 999999999, $admin) === null);

    // Khóa tài khoản NCC (BR03) và ẩn danh mục
    $uid = (int)db_one($pdo, 'SELECT user_id FROM suppliers WHERE id = ?', [(int)$base['supplier_id']]);
    db_exec($pdo, "UPDATE users SET status = 'locked' WHERE id = ?", [$uid]);
    check('Khóa tài khoản NCC → mọi nông sản của NCC biến mất (BR03)', all_ids($pdo, ['supplier' => '', 'q' => 'kiemthu hienthi']) === []
        && all_ids($pdo, ['q' => 'cà chua beef']) === []);
    check('Hồ sơ NCC bị khóa không mở được với khách', supplier_profile_for_viewer($pdo, 'htx-rau-sach-don-duong', null) === null);
    check('Hồ sơ NCC bị khóa: Admin vẫn xem trước', supplier_profile_for_viewer($pdo, 'htx-rau-sach-don-duong', $admin) !== null);
    $lockedSurplus = array_column(surplus_search($pdo, supply_filters([], SURPLUS_SORTS, 'ending'))['items'], 'product_id');
    check('Đợt dư thừa của NCC bị khóa cũng biến mất', !in_array((int)db_one($pdo, "SELECT id FROM products WHERE name = 'Cà chua beef Đà Lạt'"), array_map('intval', $lockedSurplus), true));
    db_exec($pdo, "UPDATE users SET status = 'active' WHERE id = ?", [$uid]);
    $parent = (int)db_one($pdo, 'SELECT parent_id FROM categories WHERE id = ?', [(int)$base['category_id']]);
    db_exec($pdo, 'UPDATE categories SET is_active = 0 WHERE id = ?', [$parent]);
    check('Ẩn danh mục cha → nông sản trong danh mục con biến mất', all_ids($pdo, ['q' => 'kiemthu hienthi']) === []);
    check('Danh mục bị ẩn không còn trong cây danh mục', !in_array($parent, array_map('intval', array_column(catalog_categories($pdo), 'id')), true));
    db_exec($pdo, 'UPDATE categories SET is_active = 1 WHERE id = ?', [$parent]);

    // XSS: tên chứa thẻ HTML được escape trong thẻ nông sản
    db_exec($pdo, 'UPDATE products SET name = ? WHERE id = ?', ['<script>alert(1)</script><img src=x onerror=alert(2)>', $ok]);
    $card = catalog_card(catalog_products_by_ids($pdo, [$ok])[0]);
    $html = render_product_card($card);
    check('Thẻ nông sản escape tên có mã HTML', !str_contains($html, '<script>') && !str_contains($html, '<img src=x')
        && str_contains($html, '&lt;script&gt;'));
    check('JSON của AJAX giữ nguyên chuỗi (JavaScript gán bằng textContent)', $card['name'] === '<script>alert(1)</script><img src=x onerror=alert(2)>');

    // Lượt xem không đổi updated_at
    $before = db_row($pdo, 'SELECT view_count, updated_at FROM products WHERE id = ?', [$ok]);
    $_SESSION = [];
    product_count_view($pdo, $ok);
    product_count_view($pdo, $ok);
    $after = db_row($pdo, 'SELECT view_count, updated_at FROM products WHERE id = ?', [$ok]);
    check('Lượt xem tăng 1 lần mỗi phiên', (int)$after['view_count'] === (int)$before['view_count'] + 1);
    check('Tăng lượt xem không đổi updated_at (bảng giá sỉ trang chủ xếp theo cột này)', $after['updated_at'] === $before['updated_at']);
} finally {
    $pdo->rollBack();
}
check('Dữ liệu thử đã ROLLBACK', (int)db_one($pdo, "SELECT COUNT(*) FROM products WHERE name LIKE 'Kiemthu%'") === 0);

// ================================================================ 5. Tính giá UC-X01
section('5. Tính đơn giá theo số lượng (UC-X01, BR07, BR08, BR10)');
$tp = ['unit' => 'kg', 'base_price' => 15000, 'stock_quantity' => 2000, 'reserved_quantity' => 0, 'min_order_qty' => 1];
$tiers = [['min' => 100.0, 'price' => 13500.0], ['min' => 500.0, 'price' => 12000.0]];
foreach ([[80, 1200000], [100, 1350000], [499, 6736500], [500, 6000000]] as [$q, $exp]) {
    $t = pricing_quote($tp, $tiers, null, (float)$q)['total'];
    check("Bảng giá đề bài: $q kg = " . money($exp), $t == $exp, money($t));
}
$q499 = pricing_quote($tp, $tiers, null, 499.0);
check('499 kg: gợi ý mua thêm 1 kg, trả ít hơn 736.500 đ (mục 8.6)', $q499['hint'] !== null && str_contains($q499['hint'], '736.500 đ'), (string)$q499['hint']);
$lot = ['remaining_quantity' => 100, 'reserved_quantity' => 0, 'discount_price' => 10000];
$l = pricing_quote($tp, $tiers, $lot, 150.0);
check('BR10: 150 kg = 100 kg × 10.000 + 50 kg × 13.500 (bậc theo tổng 150 kg) = 1.675.000 đ',
    $l['total'] == 1675000 && count($l['lines']) === 2 && $l['lines'][0]['type'] === 'surplus' && $l['lines'][1]['price'] == 13500, json_encode($l['lines']));
$l = pricing_quote($tp, [['min' => 100.0, 'price' => 9000.0]], $lot, 150.0);
check('Phần dư thừa lấy min(giá dư thừa, giá bậc): bậc 9.000 < dư thừa 10.000 → 9.000', $l['lines'][0]['price'] == 9000);
$l = pricing_quote($tp, $tiers, ['remaining_quantity' => 100, 'reserved_quantity' => 100, 'discount_price' => 10000], 50.0);
check('Đợt dư thừa đã được giữ chỗ hết → không áp giá dư thừa', count($l['lines']) === 1 && $l['lines'][0]['type'] === 'base');
$l = pricing_quote(array_merge($tp, ['stock_quantity' => 60]), $tiers, $lot, 50.0);
check('Số dư bị giới hạn bởi tồn còn đặt được', $l['lines'][0]['qty'] == 50);
$l = pricing_quote(array_merge($tp, ['min_order_qty' => 100]), $tiers, null, 50.0);
check('Dưới MOQ → báo lỗi', !$l['ok'] && str_contains(implode(' ', $l['issues']), 'tối thiểu'));
$l = pricing_quote(array_merge($tp, ['reserved_quantity' => 1950]), $tiers, null, 80.0);
check('Vượt số lượng có thể đặt (tồn − giữ chỗ) → báo lỗi', !$l['ok'] && str_contains(implode(' ', $l['issues']), 'Chỉ còn 50 kg'));
check('qty_parse: "2,5" kg = 2.5; "2.55" = 2.55', qty_parse('2,5', 'kg')[0] === 2.5 && qty_parse('2.55', 'kg')[0] === 2.55);
check('qty_parse: 3 chữ số thập phân bị từ chối ("1.000" không bị hiểu thành 1)', qty_parse('1.000', 'kg')[0] === null && qty_parse('2.555', 'kg')[0] === null);
check('qty_parse: "1.000" và "12.500.000" được nhắc không dùng dấu chấm hàng nghìn', str_contains((string)qty_parse('1.000', 'kg')[1], 'nhập 1000')
    && str_contains((string)qty_parse('12.500.000', 'trai')[1], 'nhập 12500000'));
check('qty_raw: 1000 → "1000", 2.5 → "2.5", 3000.5 → "3000.5"', qty_raw(1000.0) === '1000' && qty_raw(2.5) === '2.5' && qty_raw(3000.5) === '3000.5');
check('qty_parse: đơn vị trái chỉ nhận số nguyên (BR08)', qty_parse('2,5', 'trai')[0] === null && qty_parse('3', 'trai')[0] === 3.0);
check('qty_parse: 0, số âm, chữ, rỗng bị từ chối', qty_parse('0', 'kg')[0] === null && qty_parse('-1', 'kg')[0] === null
    && qty_parse('abc', 'kg')[0] === null && qty_parse('', 'kg')[0] === null && qty_parse('1e3', 'kg')[0] === null);
// Đối chiếu với dữ liệu demo
$mango = db_row($pdo, "SELECT * FROM products WHERE name = 'Xoài cát Hòa Lộc'");
if ($mango !== null) {
    $mq = pricing_quote($mango, pricing_tiers($pdo, (int)$mango['id']), pricing_active_surplus($pdo, (int)$mango['id']), 230.0);
    check('Demo: 230 kg xoài lúc này = 1 dòng giá bậc, vì 200 kg dư thừa đã được DH000017 giữ chỗ', count($mq['lines']) === 1 && $mq['lines'][0]['type'] === 'bulk');
    check('Demo: xoài có thể đặt 570 kg (800 − 230 giữ chỗ)', $mq['available'] == 570);
}
// Giai đoạn 8 (góp ý A1): đợt sắp diễn ra giữ riêng phần số dư; trang chi tiết, thẻ nông sản, giỏ và RFQ dùng chung stock_position()
$carrot = db_row($pdo, "SELECT * FROM products WHERE name = 'Cà rốt Đà Lạt loại 2'");
if ($carrot !== null) {
    $cid = (int)$carrot['id'];
    $pos = stock_position($carrot, supplier_surplus_pool_row($pdo, $cid));
    $cq = pricing_quote($carrot, pricing_tiers($pdo, $cid), pricing_active_surplus($pdo, $cid), 2500.0, supplier_surplus_pool_row($pdo, $cid));
    $card = db_row($pdo, catalog_select_sql() . catalog_from_sql() . ' WHERE p.id = ?', [$cid]);
    check('Đợt sắp diễn ra 1.000 kg của cà rốt loại 2 (tồn 3.000): có thể đặt qua giỏ 2.000, giá thường/RFQ 2.000, sàn BR35 1.000',
        $pos['orderable'] == 2000 && $pos['free'] == 2000 && $pos['pool'] == 1000 && !$pos['sellable']
        && $cq['available'] == 2000 && !$cq['ok'] && (float)$card['orderable'] == 2000, json_encode([$pos, $cq['available'], $card['orderable'] ?? null]));
}

// ================================================================ 6. Chợ dư thừa, mùa vụ
section('6. Chợ dư thừa (UC-C07) và nguồn cung mùa vụ (UC-C08)');
$sr = surplus_search($pdo, supply_filters([], SURPLUS_SORTS, 'ending'), 100);
$expLots = array_map('intval', array_column(db_all($pdo, "SELECT sp.id FROM surplus_products sp JOIN products p ON p.id = sp.product_id
    JOIN suppliers s ON s.id = p.supplier_id JOIN users u ON u.id = s.user_id
    WHERE sp.is_closed = 0 AND sp.is_hidden = 0 AND sp.remaining_quantity > 0 AND sp.start_at <= NOW() AND sp.end_at > NOW()
      AND p.status = 'active' AND p.is_hidden = 0 AND s.approval_status = 'approved' AND u.status = 'active' ORDER BY sp.id"), 'id'));
$gotLots = array_map('intval', array_column($sr['items'], 'id'));
sort($gotLots);
check('Đúng các đợt đang hiệu lực (' . count($expLots) . ' đợt)', $gotLots === $expLots, implode(',', $gotLots));
$avail = array_map(static function ($r) { return (float)$r['available'] > 0; }, $sr['items']);
check('Đợt còn số dư xếp trước đợt đã giữ chỗ hết', $avail === array_values(array_merge(array_filter($avail), array_filter($avail, static function ($x) { return !$x; }))));
$ended = (int)db_one($pdo, 'SELECT COUNT(*) FROM surplus_products WHERE end_at <= NOW() OR remaining_quantity = 0');
check('Đợt đã hết hạn hoặc hết số lượng không hiện', array_intersect($gotLots, array_map('intval', array_column(db_all($pdo, 'SELECT id FROM surplus_products WHERE end_at <= NOW() OR remaining_quantity = 0'), 'id'))) === [] && $ended >= 0);
$up = surplus_upcoming($pdo, supply_filters([], SURPLUS_SORTS, 'ending'));
check('Đợt sắp diễn ra nằm ở mục riêng', array_reduce($up, static function ($c, $r) { return $c && strtotime($r['start_at']) > time(); }, true));
foreach ($sr['items'] as $r) {
    $exp = (int)round(((float)$r['base_price'] - (float)$r['discount_price']) / (float)$r['base_price'] * 100);
    if ((int)$r['discount_pct'] !== $exp) {
        check('Phần trăm giảm đúng', false, $r['name']);
    }
}
check('Phần trăm giảm = (giá niêm yết − giá dư thừa) / giá niêm yết', true);
$card = $sr['items'] ? surplus_card($sr['items'][0]) : null;
check('Thẻ dư thừa không dùng từ hàm ý kém chất lượng (BR12)', $card !== null && !preg_match('/kém|xấu|dạt|loại thải|hàng lỗi/ui', implode(' ', array_filter($card, 'is_string'))));

$ss = seasonal_search($pdo, supply_filters([], [], ''), 100);
$expSeason = array_map('intval', array_column(db_all($pdo, "SELECT ss.id FROM seasonal_supplies ss JOIN suppliers s ON s.id = ss.supplier_id
    JOIN users u ON u.id = s.user_id WHERE ss.status = 'open' AND ss.is_hidden = 0 AND ss.harvest_end >= CURDATE()
    AND s.approval_status = 'approved' AND u.status = 'active' ORDER BY ss.harvest_start, ss.id"), 'id'));
check('Mùa vụ: chỉ nguồn cung đang mở, chưa kết thúc (BR13), xếp theo ngày bắt đầu', array_map('intval', array_column($ss['items'], 'id')) === $expSeason);
$months = array_keys(season_months());
$monthOk = true;
foreach ($months as $m) {
    $first = $m . '-01';
    $last = date('Y-m-t', strtotime($first));
    $got = array_map('intval', array_column(seasonal_search($pdo, supply_filters(['month' => $m], [], ''), 100)['items'], 'id'));
    $exp = array_values(array_map(static function ($r) { return (int)$r['id']; }, array_filter($ss['items'], static function ($r) use ($first, $last) {
        return $r['harvest_start'] <= $last && $r['harvest_end'] >= $first;
    })));
    $monthOk = $monthOk && $got === $exp;
}
check('Lọc theo tháng: khoảng thu hoạch giao với tháng (12 tháng)', $monthOk);
check('Tháng ngoài danh sách bị bỏ qua', supply_filters(['month' => '1999-01'], [], '')['month'] === '1999-01'
    && seasonal_search($pdo, supply_filters(['month' => '1999-01'], [], ''))['filters']['month'] === '');
$bar = season_bar('2027-01-01', '2027-01-31', new DateTimeImmutable('2027-01-01'), new DateTimeImmutable('2027-07-01'));
check('Thanh lịch tháng 1 trên khung 6 tháng bắt đầu ở 0% và dài khoảng 1/6', $bar !== null && $bar['left'] == 0 && abs($bar['width'] - 17.13) < 0.2, json_encode($bar));
check('Thanh nằm ngoài khung → null', season_bar('2026-01-01', '2026-02-01', new DateTimeImmutable('2027-01-01'), new DateTimeImmutable('2027-07-01')) === null);

// ================================================================ 7. Nhà cung cấp
section('7. Danh bạ và hồ sơ nhà cung cấp (UC-C09)');
$ds = supplier_search($pdo, supplier_filters([]), 100);
$expSup = (int)db_one($pdo, "SELECT COUNT(*) FROM suppliers s JOIN users u ON u.id = s.user_id WHERE s.approval_status = 'approved' AND u.status = 'active'");
check('Danh bạ chỉ có NCC đã duyệt, không bị khóa', $ds['total'] === $expSup && count($ds['items']) === $expSup);
check('Hồ sơ chờ duyệt / bị từ chối: khách không mở được', supplier_profile_for_viewer($pdo, 'htx-ca-phe-krong-pac', null) === null
    && supplier_profile_for_viewer($pdo, 'hkd-nong-san-hai-duong', null) === null);
$pendOwner = db_row($pdo, "SELECT id FROM suppliers WHERE slug = 'htx-ca-phe-krong-pac'");
if ($pendOwner) {
    check('NCC chờ duyệt tự xem trước được hồ sơ của mình', supplier_profile_for_viewer($pdo, 'htx-ca-phe-krong-pac', ['role' => ROLE_SUPPLIER, 'supplier_id' => (int)$pendOwner['id']]) !== null);
}
check('Slug lạ hoặc độc hại → null', supplier_profile($pdo, "x' OR '1'='1") === null && supplier_profile($pdo, '../x') === null);
$sp = supplier_profile($pdo, 'htx-rau-sach-don-duong');
$rv = supplier_reviews($pdo, (int)$sp['id'], 1, 100);
$hidden = (int)db_one($pdo, 'SELECT COUNT(*) FROM reviews r JOIN orders o ON o.id = r.order_id WHERE o.supplier_id = ? AND r.is_hidden = 1', [(int)$sp['id']]);
$shownAvg = $rv['total'] > 0 ? round(array_sum(array_column($rv['items'], 'rating')) / $rv['total'], 1) : 0;
check('Nhận xét bị Admin ẩn không hiện; số đánh giá hiện = rating_count', $rv['total'] === (int)$sp['rating_count']);
check('Điểm trung bình các nhận xét đang hiện = rating_avg đã lưu (BR32)', abs($shownAvg - (float)$sp['rating_avg']) < 0.051, "$shownAvg / {$sp['rating_avg']}");
check('Tổng phân bố sao = số đánh giá đang hiện', array_sum(supplier_rating_breakdown($pdo, (int)$sp['id'])) === $rv['total']);
$publicText = json_encode([$sp, $rv, $ds['items']], JSON_UNESCAPED_UNICODE);
$secret = db_row($pdo, 'SELECT contact_phone, tax_code, bank_account_number FROM suppliers WHERE id = ?', [(int)$sp['id']]);
check('Dữ liệu trang công khai không chứa điện thoại, mã số thuế, số tài khoản của NCC',
    !str_contains($publicText, (string)$secret['contact_phone']) && ($secret['tax_code'] === null || !str_contains($publicText, (string)$secret['tax_code']))
    && ($secret['bank_account_number'] === null || !str_contains($publicText, (string)$secret['bank_account_number'])));
$prods = supplier_products($pdo, (int)db_one($pdo, "SELECT id FROM suppliers WHERE slug = 'trang-trai-rau-huu-co-cu-chi'"));
$last = end($prods['items']);
check('Hồ sơ NCC liệt kê cả nông sản hết hàng, xếp cuối', $last !== false && product_available($last) <= 0);
$cm = product_comments($pdo, (int)db_one($pdo, 'SELECT product_id FROM comments WHERE is_hidden = 1 LIMIT 1'));
$hiddenIds = array_map('intval', array_column(db_all($pdo, 'SELECT id FROM comments WHERE is_hidden = 1'), 'id'));
$shownIds = [];
foreach ($cm as $c) {
    $shownIds[] = (int)$c['id'];
    foreach ($c['replies'] as $r) {
        $shownIds[] = (int)$r['id'];
    }
}
check('Bình luận bị ẩn không hiện ở hỏi đáp', array_intersect($shownIds, $hiddenIds) === []);

// ================================================================ 8. Trang chủ
section('8. Trang chủ (UC-C04)');
$feat = catalog_featured($pdo, 8);
check('Nông sản nổi bật: tối đa 8, còn hàng, xếp theo lượt xem', count($feat) <= 8 && $feat !== []
    && array_column($feat, 'view_count') == array_values(array_reverse(array_values(array_column(array_reverse($feat), 'view_count'))))
    && min(array_map('product_available', $feat)) > 0);
$tree = catalog_categories($pdo);
$sumTree = array_sum(array_column($tree, 'count'));
check('Tổng số nông sản theo danh mục = số nông sản đang hiện', $sumTree === count(all_ids($pdo, [])), "$sumTree");
$top = suppliers_featured($pdo, 4);
check('Nhà cung cấp nổi bật: tối đa 4, đều đang có hàng', count($top) <= 4 && $top !== [] && min(array_map('intval', array_column($top, 'product_count'))) > 0);

echo PHP_EOL . "Kết quả: $pass PASS, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
