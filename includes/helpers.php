<?php
/**
 * File: includes/helpers.php
 *
 * Hàm tiện ích dùng ở mọi trang: thoát HTML (chống XSS), đọc dữ liệu form an toàn,
 * thông báo flash, định dạng tiền và ngày kiểu Việt Nam, chuẩn hóa email, số điện thoại,
 * bỏ dấu tiếng Việt để tạo slug.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

// ------------------------------------------------------------------ chống XSS

/** Mọi dữ liệu in ra HTML đều đi qua e() (mục 9.2). */
function e($value): string
{
    if ($value === null) {
        return '';
    }
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** JSON an toàn để nhúng vào HTML (thuộc tính data-* hoặc thẻ script type="application/json"). */
function e_json($value): string
{
    return (string)json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

// ------------------------------------------------------------------ đọc dữ liệu gửi lên

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/**
 * Đọc một trường của form POST đã cắt khoảng trắng. Trường gửi lên dạng mảng (name[]=...)
 * bị coi là rỗng, nên không thể làm hỏng hàm xử lý chuỗi.
 */
function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? null;
    return is_string($v) ? trim($v) : $default;
}

/** Như input() nhưng giữ nguyên khoảng trắng (dùng cho mật khẩu). */
function input_raw(string $key): string
{
    $v = $_POST[$key] ?? null;
    return is_string($v) ? $v : '';
}

/** Đọc tham số trên URL (GET). */
function query(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? null;
    return is_string($v) ? trim($v) : $default;
}

/** Dữ liệu POST vượt post_max_size thì PHP bỏ trống $_POST và $_FILES. */
function request_too_large(): bool
{
    $len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    $max = post_max_bytes();
    return is_post() && $len > 0 && (($max > 0 && $len > $max) || (empty($_POST) && empty($_FILES)));
}

/** post_max_size của PHP tính bằng byte ("40M" → 41943040); 0 là không giới hạn */
function post_max_bytes(): int
{
    $v = trim((string)ini_get('post_max_size'));
    $n = (int)$v;
    switch (strtoupper(substr($v, -1))) {
        case 'G': return $n * 1073741824;
        case 'M': return $n * 1048576;
        case 'K': return $n * 1024;
    }
    return $n;
}

// ------------------------------------------------------------------ địa chỉ IP của người dùng

/** Dải IP Cloudflare công bố tại https://www.cloudflare.com/ips/ (cập nhật lần cuối 28/09/2023). */
const CLOUDFLARE_IP_RANGES = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
    '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
    '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
    '2a06:98c0::/29', '2c0f:f248::/32',
];

/**
 * Chuẩn hóa một địa chỉ IP: bỏ cổng ("1.2.3.4:5678", "[2001:db8::1]:443"), đổi IPv4 viết dạng IPv6
 * (::ffff:1.2.3.4) về IPv4, viết IPv6 dạng rút gọn chữ thường. Không phải IP thì trả null.
 */
function ip_normalize(string $ip): ?string
{
    $ip = trim($ip);
    if (preg_match('/^\[([0-9A-Fa-f:.]+)\](?::\d+)?$/', $ip, $m)) {
        $ip = $m[1];
    } elseif (preg_match('/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $ip, $m)) {
        $ip = $m[1];
    }
    if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return null;
    }
    $bin = (string)inet_pton($ip);
    if (strlen($bin) === 16 && strncmp($bin, str_repeat("\0", 10) . "\xff\xff", 12) === 0) {
        $bin = substr($bin, 12);
    }
    return (string)inet_ntop($bin);
}

/** $ip có thuộc $rule không. $rule là một địa chỉ IP hoặc một dải CIDR, IPv4 hay IPv6 ("10.0.0.0/8"). */
function ip_in_range(string $ip, string $rule): bool
{
    $bits = null;
    if (str_contains($rule, '/')) {
        [$rule, $len] = explode('/', $rule, 2);
        if (!ctype_digit($len)) {
            return false;
        }
        $bits = (int)$len;
    }
    $ip = ip_normalize($ip);
    $rule = ip_normalize($rule);
    if ($ip === null || $rule === null) {
        return false;
    }
    $a = (string)inet_pton($ip);
    $b = (string)inet_pton($rule);
    if (strlen($a) !== strlen($b)) {
        return false;                                   // IPv4 không thuộc dải IPv6 và ngược lại
    }
    $max = strlen($a) * 8;
    $bits ??= $max;
    if ($bits > $max) {
        return false;
    }
    $bytes = intdiv($bits, 8);
    if (strncmp($a, $b, $bytes) !== 0) {
        return false;
    }
    $rest = $bits % 8;
    if ($rest === 0) {
        return true;
    }
    $mask = (0xFF << (8 - $rest)) & 0xFF;
    return (ord($a[$bytes]) & $mask) === (ord($b[$bytes]) & $mask);
}

/** Địa chỉ này có phải proxy khai báo trong security.trusted_proxies không ('cloudflare' = dải IP Cloudflare). */
function ip_is_trusted_proxy(string $ip): bool
{
    foreach ((array)config('security.trusted_proxies', []) as $rule) {
        $rule = trim((string)$rule);
        foreach (strtolower($rule) === 'cloudflare' ? CLOUDFLARE_IP_RANGES : [$rule] as $range) {
            if ($range !== '' && ip_in_range($ip, $range)) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Địa chỉ IP của người dùng, dùng cho nhật ký và chặn đăng nhập theo IP.
 * Mặc định chỉ tin REMOTE_ADDR (địa chỉ của kết nối TCP), vì header như X-Forwarded-For do người gửi tự điền được.
 * Khi REMOTE_ADDR là proxy khai báo trong security.trusted_proxies, IP thật đọc từ security.proxy_header:
 *   - X-Forwarded-For: mỗi proxy nối địa chỉ mà nó nhận kết nối vào cuối danh sách, nên đọc từ phải sang trái và
 *     bỏ qua các proxy tin cậy; địa chỉ đầu tiên không phải proxy tin cậy là người dùng. Phần bên trái do người
 *     dùng tự điền, không được tin, nên không ai giả được IP của người khác.
 *   - CF-Connecting-IP: Cloudflare ghi đè header này bằng IP người dùng; chỉ dùng khi mọi proxy tin cậy là Cloudflare.
 */
function client_ip(): ?string
{
    $remote = ip_normalize((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($remote === null || !ip_is_trusted_proxy($remote)) {
        return $remote;
    }
    if (strcasecmp((string)config('security.proxy_header', 'X-Forwarded-For'), 'CF-Connecting-IP') === 0) {
        return ip_normalize((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '')) ?? $remote;
    }
    $client = $remote;
    foreach (array_reverse(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))) as $hop) {
        $ip = ip_normalize($hop);
        if ($ip === null) {
            break;                                      // phần hỏng: dừng ở địa chỉ tin được gần nhất
        }
        $client = $ip;
        if (!ip_is_trusted_proxy($ip)) {
            break;
        }
    }
    return $client;
}

/** Giá trị gợi ý cho trusted_proxies theo kết nối hiện tại: 'cloudflare' nếu REMOTE_ADDR thuộc Cloudflare, nếu không thì chính REMOTE_ADDR. */
function trusted_proxy_hint(): string
{
    $remote = ip_normalize((string)($_SERVER['REMOTE_ADDR'] ?? '')) ?? '';
    foreach (CLOUDFLARE_IP_RANGES as $range) {
        if ($remote !== '' && ip_in_range($remote, $range)) {
            return 'cloudflare';
        }
    }
    return $remote;
}

/**
 * Kết nối hiện tại đến từ đâu: 'cloudflare' (REMOTE_ADDR thuộc dải Cloudflare), 'internal' (địa chỉ nội bộ: loopback,
 * mạng riêng 10/8, 172.16/12, 192.168/16, 100.64/10, fc00::/7, link-local) hoặc 'public' (địa chỉ công khai khác).
 * Hosting đặt website sau proxy thì kết nối tới PHP đến từ địa chỉ nội bộ hoặc Cloudflare. Header proxy đi kèm kết nối
 * từ địa chỉ công khai thường do mạng của người dùng thêm (proxy công ty, trường học), và địa chỉ đó chính là IP thật.
 */
function connection_source(): string
{
    $remote = ip_normalize((string)($_SERVER['REMOTE_ADDR'] ?? '')) ?? '';
    if ($remote === '') {
        return 'internal';
    }
    if (trusted_proxy_hint() === 'cloudflare') {
        return 'cloudflare';
    }
    $public = filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
        && !ip_in_range($remote, '100.64.0.0/10');
    return $public ? 'public' : 'internal';
}

/**
 * Mức cảnh báo về proxy cho trang quản trị:
 *   'strong' – có header proxy và kết nối đến từ địa chỉ nội bộ hoặc Cloudflare: website chắc chắn đứng sau một proxy
 *              chưa khai báo, mọi người dùng đang bị ghi chung IP của proxy.
 *   'check'  – có header proxy nhưng kết nối đến từ địa chỉ công khai: có thể mạng của người dùng tự thêm header. Chỉ khai
 *              báo trusted_proxies khi IP máy chủ ghi khác IP thật của người dùng.
 *   null     – không có gì cần báo.
 */
function proxy_warning_level(): ?string
{
    if (proxy_headers_untrusted() === []) {
        return null;
    }
    return connection_source() === 'public' ? 'check' : 'strong';
}

/**
 * Header proxy có trong request hiện tại trong khi REMOTE_ADDR chưa được khai báo là proxy tin cậy.
 * Khác rỗng nghĩa là website có vẻ đứng sau một proxy chưa khai báo: trang quản trị dùng để cảnh báo.
 * @return string[] tên các header tìm thấy
 */
function proxy_headers_untrusted(): array
{
    $remote = ip_normalize((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($remote === null || ip_is_trusted_proxy($remote)) {
        return [];
    }
    $found = [];
    foreach (['HTTP_X_FORWARDED_FOR' => 'X-Forwarded-For', 'HTTP_CF_CONNECTING_IP' => 'CF-Connecting-IP', 'HTTP_X_REAL_IP' => 'X-Real-IP'] as $key => $name) {
        if (trim((string)($_SERVER[$key] ?? '')) !== '') {
            $found[] = $name;
        }
    }
    return $found;
}

function client_agent(): ?string
{
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    return $ua === '' ? null : str_limit(clean_text($ua), 255);
}

// ------------------------------------------------------------------ chuyển hướng an toàn sau đăng nhập

/**
 * Chỉ chấp nhận đường dẫn tương đối trong website, dạng thu-muc/trang.php?x=1.
 * Chặn mọi địa chỉ ngoài (http://, //, \\) để không bị lợi dụng chuyển hướng sang trang lừa đảo.
 */
function safe_next(?string $next): ?string
{
    if ($next === null || $next === '' || strlen($next) > 300) {
        return null;
    }
    if (!preg_match('#^(?:[a-z0-9_-]+/)*[a-z0-9_-]+\.php(?:\?[A-Za-z0-9_=&%.\-]*)?$#', $next)) {
        return null;
    }
    return $next;
}

/** Đường dẫn tương đối của request hiện tại, ví dụ buyer/index.php?tab=1 */
function current_app_path(): ?string
{
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    $base = base_path();
    if ($base !== '' && str_starts_with($uri, $base . '/')) {
        $uri = substr($uri, strlen($base));
    }
    $uri = ltrim($uri, '/');
    $path = (string)parse_url('/' . $uri, PHP_URL_PATH);
    $qs = (string)parse_url('/' . $uri, PHP_URL_QUERY);
    $path = ltrim($path, '/');
    if ($path === '' || str_ends_with($path, '/')) {
        $path .= 'index.php';
    }
    return safe_next($path . ($qs !== '' ? '?' . $qs : ''));
}

// ------------------------------------------------------------------ thông báo flash

/** Lưu thông báo để hiện ở trang kế tiếp (sau khi chuyển hướng). $type: success, danger, warning, info */
function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

/** Lấy rồi xóa các thông báo flash. */
function flash_messages(): array
{
    $items = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return is_array($items) ? $items : [];
}

// ------------------------------------------------------------------ chuỗi tiếng Việt

/** Độ dài theo ký tự (không theo byte); dùng mbstring nếu có. */
function str_length(string $s): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($s, 'UTF-8');
    }
    return (int)preg_match_all('/./us', $s);
}

function str_limit(string $s, int $max): string
{
    if (str_length($s) <= $max) {
        return $s;
    }
    if (function_exists('mb_substr')) {
        return mb_substr($s, 0, $max, 'UTF-8');
    }
    preg_match('/^.{0,' . $max . '}/us', $s, $m);
    return $m[0] ?? '';
}

function str_lower(string $s): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

/** Chuỗi UTF-8 hợp lệ? */
function is_utf8(string $s): bool
{
    return preg_match('//u', $s) === 1;
}

/** Bỏ ký tự điều khiển, gộp khoảng trắng liên tiếp (dùng cho trường một dòng). */
function clean_text(string $s): string
{
    $s = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s) ?? '';
    return trim(preg_replace('/\s{2,}/u', ' ', $s) ?? '');
}

/** Bỏ dấu tiếng Việt: "Hợp tác xã Đông Dương" → "Hop tac xa Dong Duong" */
function vn_unaccent(string $s): string
{
    static $map = null;
    if ($map === null) {
        $groups = [
            'a' => 'àáạảãâầấậẩẫăằắặẳẵ', 'A' => 'ÀÁẠẢÃÂẦẤẬẨẪĂẰẮẶẲẴ',
            'e' => 'èéẹẻẽêềếệểễ',       'E' => 'ÈÉẸẺẼÊỀẾỆỂỄ',
            'i' => 'ìíịỉĩ',             'I' => 'ÌÍỊỈĨ',
            'o' => 'òóọỏõôồốộổỗơờớợởỡ', 'O' => 'ÒÓỌỎÕÔỒỐỘỔỖƠỜỚỢỞỠ',
            'u' => 'ùúụủũưừứựửữ',       'U' => 'ÙÚỤỦŨƯỪỨỰỬỮ',
            'y' => 'ỳýỵỷỹ',             'Y' => 'ỲÝỴỶỸ',
            'd' => 'đ',                 'D' => 'Đ',
        ];
        $map = [];
        foreach ($groups as $ascii => $chars) {
            preg_match_all('/./u', $chars, $m);
            foreach ($m[0] as $ch) {
                $map[$ch] = $ascii;
            }
        }
    }
    if (class_exists('Normalizer')) {
        $n = Normalizer::normalize($s, Normalizer::FORM_C);
        if (is_string($n)) {
            $s = $n;
        }
    }
    $s = strtr($s, $map);
    return preg_replace('/\p{Mn}+/u', '', $s) ?? $s;      // dấu kết hợp còn sót (chuỗi dạng NFD)
}

/** Slug cho URL: chữ thường không dấu, nối bằng gạch ngang. */
function slugify(string $s, int $maxLength = 150): string
{
    $s = strtolower(vn_unaccent($s));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    $s = trim($s, '-');
    if (strlen($s) > $maxLength) {
        $s = rtrim(substr($s, 0, $maxLength), '-');
    }
    return $s;
}

function normalize_email(string $s): string
{
    return str_lower(trim($s));
}

/** "0912 345 678", "+84 912.345.678" → "0912345678" */
function normalize_phone(string $s): string
{
    $digits = preg_replace('/[\s.\-()]/', '', trim($s)) ?? '';
    if (str_starts_with($digits, '+84')) {
        $digits = '0' . substr($digits, 3);
    } elseif (str_starts_with($digits, '84') && strlen($digits) === 11) {
        $digits = '0' . substr($digits, 2);
    }
    return $digits;
}

/** Mã hiển thị theo id (RFQ000001, BG000001, DH000001): chèn bằng mã tạm rồi gọi hàm này trong cùng transaction. */
function doc_code(PDO $pdo, string $table, string $prefix, int $id): string
{
    if (!in_array($table, ['rfqs', 'quotations', 'orders'], true)) {
        throw new InvalidArgumentException('Bảng không có mã hiển thị: ' . $table);
    }
    $code = $prefix . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
    db_exec($pdo, "UPDATE $table SET code = ? WHERE id = ?", [$code, $id]);
    return $code;
}

// ------------------------------------------------------------------ định dạng hiển thị (mục 9.1)

/** 12000 → "12.000 đ" */
function money(float $v): string
{
    return number_format($v, 0, ',', '.') . ' đ';
}

function number_vn(float $v, int $decimals = 0): string
{
    return number_format($v, $decimals, ',', '.');
}

/** '2026-12-10 08:40:00' → '10/12/2026' (hoặc '10/12/2026 08:40' khi $withTime) */
function date_vn(?string $value, bool $withTime = false): string
{
    if ($value === null || $value === '') {
        return '';
    }
    $ts = strtotime($value);
    if ($ts === false) {
        return '';
    }
    return date($withTime ? 'd/m/Y H:i' : 'd/m/Y', $ts);
}

/** Chữ cái đầu của tên, dùng làm ảnh đại diện mặc định: "Quản trị VựaSố" → "QV" */
function initials(string $name): string
{
    $words = preg_split('/\s+/u', trim($name)) ?: [];
    $first = $words[0] ?? '';
    $last = count($words) > 1 ? (string)end($words) : '';
    $pick = static function (string $w): string {
        return function_exists('mb_substr') ? mb_substr($w, 0, 1, 'UTF-8') : substr($w, 0, 1);
    };
    $out = $pick($first) . ($last !== '' ? $pick($last) : '');
    return function_exists('mb_strtoupper') ? mb_strtoupper($out, 'UTF-8') : strtoupper($out);
}

// ------------------------------------------------------------------ hỗ trợ form

function is_invalid(array $errors, string $field): string
{
    return isset($errors[$field]) ? ' is-invalid' : '';
}

function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<div class="invalid-feedback">' . e($errors[$field]) . '</div>' : '';
}

function selected($a, $b): string
{
    return (string)$a === (string)$b ? ' selected' : '';
}

function checked(bool $on): string
{
    return $on ? ' checked' : '';
}

/** Trả JSON cho các lời gọi AJAX (dùng từ giai đoạn sau). */
function json_response(array $data, int $status = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
