<?php
/**
 * Rà bảo mật tĩnh (Giai đoạn 12), chỉ đọc mã nguồn, không cần database:
 *   php tests/audit.php
 * 1. Mọi file .php trong buyer/, supplier/, admin/, account/ gọi require_role / require_approved_supplier / require_login
 *    (trừ file chỉ chuyển hướng, khai báo ở $redirectOnly).
 * 2. Mọi <form method="post"> có csrf_field() trong cùng form; mọi trang nhận POST gọi csrf_verify / require_post / csrf_valid.
 * 3. Mọi biểu thức in ra bằng <?= … ?> hoặc echo / print trong trang đi qua e() hoặc là giá trị an toàn
 *    (ép kiểu số, hàm trả HTML đã escape bên trong, chuỗi cố định, toán tử ba ngôi giữa các giá trị an toàn).
 * 4. Không có truy vấn nối chuỗi trực tiếp từ $_GET / $_POST / $_REQUEST / $_COOKIE / input() / query() vào SQL.
 * In danh sách vi phạm; không có vi phạm thì thoát 0.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $name . ($ok || $detail === '' ? '' : "\n        " . str_replace("\n", "\n        ", $detail)) . PHP_EOL;
}

/** Mọi file .php của website (bỏ tests/, install/ được rà riêng ở mục 2–4, vendor không có PHP) */
function php_files(string $root, array $dirs): array
{
    $out = [];
    foreach ($dirs as $d) {
        $path = $d === '' ? $root : "$root/$d";
        foreach (glob("$path/*.php") ?: [] as $f) {
            $out[] = $f;
        }
    }
    sort($out);
    return $out;
}
$rel = static fn(string $f): string => str_replace('\\', '/', substr($f, strlen($root) + 1));

// ------------------------------------------------------------------ 1. kiểm tra vai trò
echo PHP_EOL . '1. Trang trong buyer/, supplier/, admin/, account/ kiểm tra đăng nhập và vai trò' . PHP_EOL;
$redirectOnly = ['account/index.php'];
$missing = [];
$roleFiles = php_files($root, ['buyer', 'supplier', 'admin', 'account']);
foreach ($roleFiles as $f) {
    $src = (string)file_get_contents($f);
    $r = $rel($f);
    if (in_array($r, $redirectOnly, true)) {
        if (!preg_match("#^\s*redirect\('[a-z/]+\.php'\);\s*$#m", $src) || preg_match('#\b(db|db_all|db_row|db_one|db_exec)\(#', $src)) {
            $missing[] = "$r (khai báo chỉ chuyển hướng nhưng có xử lý khác)";
        }
        continue;
    }
    $want = match (true) {
        str_starts_with($r, 'admin/')    => '#require_role\(ROLE_ADMIN\)#',
        str_starts_with($r, 'supplier/') => '#require_approved_supplier\(\)|require_role\(ROLE_SUPPLIER\)#',
        str_starts_with($r, 'buyer/')    => '#require_role\(ROLE_BUYER\)|auth_user\(\)[\s\S]{0,400}ROLE_BUYER#',
        default                          => '#require_login\(\)|require_role\(|auth_user\(\)#',
    };
    if (!preg_match($want, $src)) {
        $missing[] = $r;
    }
}
check(count($roleFiles) . ' file: đều kiểm tra vai trò đúng thư mục', $missing === [], implode("\n", $missing));

// ------------------------------------------------------------------ 2. CSRF
echo PHP_EOL . '2. Form ghi có token CSRF, trang nhận POST kiểm tra token' . PHP_EOL;
$all = array_merge(php_files($root, ['', 'auth', 'marketplace', 'suppliers', 'surplus', 'seasonal', 'buyer', 'supplier', 'admin', 'account', 'install', 'includes/layout']),
    php_files($root, ['includes']));
$all = array_values(array_unique($all));
$noToken = [];
$noVerify = [];
foreach ($all as $f) {
    $src = (string)file_get_contents($f);
    $r = $rel($f);
    if (preg_match_all('#<form\b[^>]*method="post"[^>]*>([\s\S]*?)</form>#i', $src, $m)) {
        foreach ($m[1] as $i => $body) {
            if (!str_contains($body, 'csrf_field()')) {
                $noToken[] = "$r: form thứ " . ($i + 1);
            }
        }
    }
    $handlesPost = preg_match('#\bis_post\(\)|\$_SERVER\[\'REQUEST_METHOD\'\]\s*===\s*\'POST\'|require_post\(\)#', $src);
    if ($handlesPost && !str_starts_with($r, 'includes/') && !preg_match('#csrf_verify\(\)|require_post\(\)|csrf_valid\(#', $src)) {
        $noVerify[] = $r;
    }
}
check('Mọi <form method="post"> (' . count($all) . ' file) có csrf_field()', $noToken === [], implode("\n", $noToken));
check('Mọi trang nhận POST gọi csrf_verify() / require_post() / csrf_valid()', $noVerify === [], implode("\n", $noVerify));

// ------------------------------------------------------------------ 3. in ra không qua e()
echo PHP_EOL . '3. Mọi giá trị in ra trang đi qua e() hoặc là giá trị an toàn' . PHP_EOL;
/**
 * Hàm trả về HTML đã tự escape bên trong, hoặc trả số / chuỗi cố định. Mỗi tên trong danh sách đã được đọc lại thân hàm
 * (Giai đoạn 12): mọi dữ liệu ghép vào HTML đều qua e(), (int) hoặc một hàm khác trong danh sách.
 */
$safeFns = ['e', 'csrf_field', 'label_badge', 'render_pager', 'render_empty', 'avatar_html', 'supplier_logo_html', 'favorite_button', 'icon_class',
    'nl2br', 'number_vn', 'money', 'count', 'intval', 'number_format',
    'supplier_input', 'supplier_select', 'is_invalid', 'field_error', 'selected', 'checked', 'slot_attr', 'rfq_max_rounds', 'rfq_link',
    'render_product_card', 'render_surplus_card', 'render_seasonal_card', 'render_supplier_card', 'render_area_select', 'render_category_select',
    'quote_lines_form', 'rfq_item_row'];
$defined = '';
foreach (array_merge(glob("$root/includes/*.php") ?: [], ["$root/buyer/rfq-create.php"]) as $f) {
    $defined .= (string)file_get_contents($f);
}
$missing = array_filter($safeFns, static fn(string $fn): bool => !in_array($fn, ['e', 'nl2br', 'count', 'intval', 'number_format'], true)
    && !preg_match('#\bfunction ' . $fn . '\(#', $defined));
check('Danh sách hàm an toàn chỉ gồm hàm có thật trong includes/ (' . count($safeFns) . ' hàm)', $missing === [], implode(', ', $missing));
/**
 * Ngoại lệ theo file, đã đọc lại: closure trong trang trả HTML qua field_error / is_invalid / e();
 * json_encode trong json_response() in JSON (Content-Type application/json), không phải HTML.
 */
$safeLocal = ['buyer/rfq-create.php' => ['$inv', '$err', '$opt'], 'buyer/favorites.php' => ['$removeForm'], 'includes/helpers.php' => ['json_encode']];
$unsafe = [];
foreach ($all as $f) {
    $toks = token_get_all((string)file_get_contents($f));
    $n = count($toks);
    for ($i = 0; $i < $n; $i++) {
        $t = $toks[$i];
        $isEcho = is_array($t) && ($t[0] === T_OPEN_TAG_WITH_ECHO || $t[0] === T_ECHO || $t[0] === T_PRINT);
        if (!$isEcho) {
            continue;
        }
        $line = $t[2];
        // lấy biểu thức tới thẻ đóng PHP hoặc dấu ; ở cùng mức ngoặc
        $expr = [];
        $depth = 0;
        for ($j = $i + 1; $j < $n; $j++) {
            $u = $toks[$j];
            if (is_array($u) && $u[0] === T_CLOSE_TAG) {
                break;
            }
            if ($u === '(' || $u === '[') {
                $depth++;
            } elseif ($u === ')' || $u === ']') {
                $depth--;
            } elseif ($u === ';' && $depth === 0) {
                break;
            }
            if (!(is_array($u) && $u[0] === T_WHITESPACE)) {
                $expr[] = $u;
            }
        }
        $fnsHere = array_merge($safeFns, $safeLocal[$rel($f)] ?? []);
        if (!audit_safe_expr($expr, $fnsHere)) {
            $text = implode('', array_map(static fn($x): string => is_array($x) ? $x[1] : $x, $expr));
            $unsafe[] = $rel($f) . ":$line  " . mb_substr($text, 0, 110);
        }
    }
}
/**
 * Biểu thức an toàn: ghép (.) / ba ngôi (? :) / ?? của các thành phần an toàn. Thành phần an toàn: chuỗi cố định, số, hằng số,
 * ép kiểu (int)/(float), lời gọi hàm trong danh sách an toàn (đối số không cần xét), true/false/null, phép so sánh / toán học
 * giữa các biến (kết quả là bool / số).
 */
function audit_safe_expr(array $toks, array $safeFns): bool
{
    // tách theo toán tử cấp cao nhất ., ?, :, ??
    $parts = [];
    $cur = [];
    $depth = 0;
    $hasCompare = false;
    foreach ($toks as $t) {
        if ($t === '(' || $t === '[') {
            $depth++;
        } elseif ($t === ')' || $t === ']') {
            $depth--;
        }
        $isSplit = $depth === 0 && ($t === '.' || $t === '?' || $t === ':' || (is_array($t) && $t[0] === T_COALESCE));
        if ($isSplit) {
            $parts[] = [$cur, $t === '?'];
            $cur = [];
            continue;
        }
        $cur[] = $t;
    }
    $parts[] = [$cur, false];
    foreach ($parts as [$p, $isCondition]) {
        if ($isCondition) {
            continue;   // phần điều kiện của ba ngôi không được in ra
        }
        if (!audit_safe_atom($p, $safeFns)) {
            return false;
        }
    }
    return true;
}

function audit_safe_atom(array $p, array $safeFns): bool
{
    if ($p === []) {
        return true;
    }
    $first = $p[0];
    $cnt = count($p);
    if ($first === '(' && end($p) === ')') {
        return audit_safe_expr(array_slice($p, 1, -1), $safeFns);
    }
    if (is_array($first) && $first[0] === T_VARIABLE && in_array($first[1], $safeFns, true) && ($p[1] ?? null) === '(' && end($p) === ')') {
        return true;   // closure đã đọc lại trong chính trang ($safeLocal)
    }
    if (is_array($first) && $first[0] === T_STRING && strtolower($first[1]) === 'str_repeat' && ($p[1] ?? null) === '('
        && is_array($p[2] ?? null) && $p[2][0] === T_CONSTANT_ENCAPSED_STRING && end($p) === ')') {
        return true;   // str_repeat('★', n): chuỗi cố định lặp lại
    }
    if (is_array($first)) {
        if (in_array($first[0], [T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER], true) && $cnt === 1) {
            return true;
        }
        if (in_array($first[0], [T_INT_CAST, T_DOUBLE_CAST], true)) {
            return true;
        }
        if ($first[0] === T_STRING) {
            $name = strtolower($first[1]);
            if (in_array($name, ['true', 'false', 'null'], true) && $cnt === 1) {
                return true;
            }
            if ($cnt === 1 && strtoupper($first[1]) === $first[1]) {
                return true;   // hằng số
            }
            if (in_array($name, $safeFns, true) && ($p[1] ?? null) === '(') {
                // lời gọi hàm an toàn phải bao trọn thành phần
                $depth = 0;
                foreach (array_slice($p, 1) as $k => $t) {
                    if ($t === '(') {
                        $depth++;
                    } elseif ($t === ')') {
                        $depth--;
                        if ($depth === 0) {
                            return $k + 2 === $cnt;
                        }
                    }
                }
            }
        }
    }
    // biểu thức số học / so sánh chỉ gồm biến, số, toán tử: kết quả là số
    $numeric = true;
    foreach ($p as $t) {
        if (is_string($t) && in_array($t, ['+', '-', '*', '/', '%', '(', ')'], true)) {
            continue;
        }
        if (is_array($t) && in_array($t[0], [T_LNUMBER, T_DNUMBER, T_INT_CAST, T_DOUBLE_CAST], true)) {
            continue;
        }
        $numeric = false;
        break;
    }
    return $numeric && $cnt > 0;
}
check('Không có giá trị nào in ra mà chưa qua e() (' . count($all) . ' file)', $unsafe === [], implode("\n", $unsafe));

// ------------------------------------------------------------------ 4. SQL nối chuỗi từ input
echo PHP_EOL . '4. Không nối chuỗi dữ liệu người dùng vào câu SQL' . PHP_EOL;
$sqlBad = [];
$inputRe = '#(\$_(GET|POST|REQUEST|COOKIE)\b|\binput(_raw)?\(|\bquery\()#';
$sqlFiles = array_values(array_unique(array_merge($all, glob("$root/includes/*.php") ?: [])));
foreach ($sqlFiles as $f) {
    $lines = file($f) ?: [];
    foreach ($lines as $no => $l) {
        if (preg_match('#\b(SELECT|INSERT|UPDATE|DELETE|WHERE|ORDER BY|LIMIT)\b#', $l) && preg_match($inputRe, $l)
            && preg_match('#(["\'])\s*\.\s*(\$_|input|query)|\{\$_(GET|POST)#', $l)) {
            $sqlBad[] = $rel($f) . ':' . ($no + 1) . '  ' . trim($l);
        }
    }
}
check('Không có câu SQL nối trực tiếp $_GET / $_POST / input() / query() (' . count($sqlFiles) . ' file, gồm includes/)', $sqlBad === [], implode("\n", $sqlBad));
$emulate = (string)file_get_contents("$root/includes/db.php");
check('PDO tắt chế độ mô phỏng prepare (ATTR_EMULATE_PREPARES = false)', (bool)preg_match('#ATTR_EMULATE_PREPARES\s*=>\s*false#', $emulate));
$csp = (string)file_get_contents("$root/includes/app.php");
check("CSP chỉ cho chạy script trong website (script-src 'self')", str_contains($csp, "script-src 'self'"));
$inline = [];
foreach ($all as $f) {
    $src = (string)file_get_contents($f);
    if (preg_match('#<script(?![^>]*\bsrc=)[^>]*>#i', $src) || preg_match('#\son(click|load|error|submit|change|input)=#i', $src)) {
        $inline[] = $rel($f);
    }
}
check('Không có JavaScript viết trong trang (thẻ <script> không src, thuộc tính onclick…)', $inline === [], implode("\n", $inline));

echo PHP_EOL . "Kết quả: $pass PASS, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
