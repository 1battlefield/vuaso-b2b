<?php
/**
 * Kiểm thử website qua HTTP như một trình duyệt (cookie, chuyển hướng, form có token CSRF).
 *
 * Dùng:
 *   php tests/web_test.php <địa chỉ website>            chỉ đọc, dùng được cho hosting
 *                                                       (trừ InfinityFree: hosting này chặn mọi công cụ không phải trình duyệt)
 *   php tests/web_test.php <địa chỉ website> --write    thêm phần tạo tài khoản thử (chỉ chạy ở localhost)
 *   --from=127.0.0.3   gửi mọi request từ địa chỉ này (dùng khi thử website đặt sau proxy chạy trên 127.0.0.1)
 * Ví dụ:
 *   php tests/web_test.php http://localhost/agri-b2b --write
 *   php tests/web_test.php https://vuaso.example.id.vn
 * XAMPP: C:\xampp\php\php.exe tests\web_test.php http://localhost/agri-b2b --write
 *
 * Phần --write tạo vài tài khoản có email đuôi @kiemthu.vuaso.test (chưa có chức năng xóa tài khoản
 * trước Giai đoạn 9); import lại seed.sql để dọn. Cần extension curl của PHP (XAMPP có sẵn).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
if ($argc < 2 || !preg_match('#^https?://#', $argv[1])) {
    fwrite(STDERR, "Cách dùng: php tests/web_test.php <địa chỉ website> [--write]\n");
    exit(2);
}
if (!function_exists('curl_init')) {
    fwrite(STDERR, "Cần bật extension curl của PHP.\n");
    exit(2);
}

$base = rtrim($argv[1], '/');
$write = in_array('--write', $argv, true);
$fromIp = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--from=')) {
        $fromIp = substr($arg, 7);
    }
}
$ownerIp = $fromIp === '127.0.0.2' ? '127.0.0.4' : '127.0.0.2';   // "chủ tài khoản" ở một địa chỉ khác
$pass = 0;
$fail = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $name . ($ok || $detail === '' ? '' : "  ($detail)") . PHP_EOL;
}

/** Một "trình duyệt" có hũ cookie riêng; không tự đi theo chuyển hướng để kiểm tra được Location. */
/** Bỏ dấu tiếng Việt để so sánh giống cách database tìm (utf8mb4_unicode_ci, đ = d) */
function web_fold(string $s): string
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

final class Browser
{
    /** @var string */
    private $jar;
    /** @var string */
    private $base;
    /** @var string|null */
    private $localIp;

    /** $localIp: địa chỉ nguồn của kết nối, để giả lập người dùng ở một địa chỉ IP khác (ví dụ 127.0.0.2). */
    public function __construct(string $base, ?string $localIp = null)
    {
        global $fromIp;
        $this->base = $base;
        $this->localIp = $localIp ?? $fromIp;
        $this->jar = (string)tempnam(sys_get_temp_dir(), 'vuaso-cookie-');
    }

    public function __destruct()
    {
        @unlink($this->jar);
    }

    /**
     * @param string[] $extraHeaders header gửi thêm, ví dụ ['X-Forwarded-For: 1.2.3.4']
     * @return array{status: int, headers: array<string, string[]>, body: string, location: string}
     */
    public function request(string $method, string $path, ?array $data = null, array $extraHeaders = []): array
    {
        $ch = curl_init(str_starts_with($path, 'http') ? $path : $this->base . '/' . ltrim($path, '/'));
        $headers = [];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEFILE     => $this->jar,
            CURLOPT_COOKIEJAR      => $this->jar,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_USERAGENT      => 'VuaSo-web-test/1.0',
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))][] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        if ($this->localIp !== null) {
            curl_setopt($ch, CURLOPT_INTERFACE, $this->localIp);
            curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        }
        if ($extraHeaders) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $extraHeaders);
        }
        if ($data !== null) {
            $hasFile = (bool)array_filter($data, static fn($v) => $v instanceof CURLFile);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $hasFile ? $data : http_build_query($data));
        }
        $body = curl_exec($ch);
        if ($body === false) {
            throw new RuntimeException('Không gọi được ' . $path . ': ' . curl_error($ch));
        }
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        // Mỗi lần ghi lại hũ cookie để request kế tiếp dùng
        curl_setopt($ch, CURLOPT_COOKIELIST, 'FLUSH');
        return ['status' => $status, 'headers' => $headers, 'body' => (string)$body, 'location' => $headers['location'][0] ?? ''];
    }

    public function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    public function post(string $path, array $data, array $extraHeaders = []): array
    {
        return $this->request('POST', $path, $data, $extraHeaders);
    }

    /** Token CSRF đọc từ trang (ô ẩn _csrf). */
    public function token(string $path): string
    {
        $r = $this->get($path);
        return preg_match('/name="_csrf" value="([0-9a-f]{64})"/', $r['body'], $m) ? $m[1] : '';
    }

    /** POST chưa gửi, để chạy song song nhiều phiên bằng web_multi() (Giai đoạn 8) */
    public function postHandle(string $path, array $data)
    {
        $ch = curl_init($this->base . '/' . ltrim($path, '/'));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_TIMEOUT => 60, CURLOPT_USERAGENT => 'VuaSo-web-test/1.0', CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($data), CURLOPT_HEADER => true]);
        if ($this->localIp !== null) {
            curl_setopt($ch, CURLOPT_INTERFACE, $this->localIp);
        }
        return $ch;
    }

    public function sessionId(): string
    {
        $c = (string)@file_get_contents($this->jar);
        return preg_match('/\tvuaso_sid\t(\S+)/', $c, $m) ? $m[1] : '';
    }
}

/** Gửi các POST cùng lúc (mỗi Browser là một phiên riêng), trả về [status, location] theo thứ tự. */
function web_multi(array $handles): array
{
    $mh = curl_multi_init();
    foreach ($handles as $h) {
        curl_multi_add_handle($mh, $h);
    }
    do {
        $st = curl_multi_exec($mh, $running);
        if ($running) {
            curl_multi_select($mh, 1.0);
        }
    } while ($running && $st === CURLM_OK);
    $out = [];
    foreach ($handles as $h) {
        $raw = (string)curl_multi_getcontent($h);
        $out[] = [(int)curl_getinfo($h, CURLINFO_RESPONSE_CODE), preg_match('/^Location:\s*(\S+)/mi', $raw, $m) ? $m[1] : ''];
        curl_multi_remove_handle($mh, $h);
        curl_close($h);
    }
    curl_multi_close($mh);
    return $out;
}

$b = new Browser($base);
echo "Website: $base" . ($write ? ' (có tạo dữ liệu thử)' : ' (chỉ đọc)') . PHP_EOL;

// ======================================================================
echo PHP_EOL . '1. Trang chủ, header bảo mật, cookie phiên' . PHP_EOL;
$home = $b->get('/');
if (str_contains($home['body'], 'aes.js') || str_contains($home['body'], 'slowAES')) {
    // InfinityFree và một số hosting miễn phí bắt chạy JavaScript trước khi vào trang, chặn mọi công cụ dòng lệnh
    fwrite(STDERR, "Hosting này chặn công cụ không phải trình duyệt (trang kiểm tra aes.js của InfinityFree).\n"
        . "Hãy thử website bằng trình duyệt theo bảng kiểm tra trong tài liệu Giai đoạn 3.\n");
    exit(2);
}
check('Trang chủ trả 200, ngôn ngữ tiếng Việt', $home['status'] === 200 && str_contains($home['body'], '<html lang="vi">'), (string)$home['status']);
$h = $home['headers'];
check('Có Content-Security-Policy chỉ cho chạy script của website', str_contains($h['content-security-policy'][0] ?? '', "script-src 'self'"));
check('Có X-Frame-Options và X-Content-Type-Options: nosniff', ($h['x-frame-options'][0] ?? '') === 'SAMEORIGIN' && ($h['x-content-type-options'][0] ?? '') === 'nosniff');
$cookie = implode(' ', array_filter($h['set-cookie'] ?? [], static fn($c) => str_starts_with($c, 'vuaso_sid=')));
check('Cookie phiên có HttpOnly và SameSite=Lax', stripos($cookie, 'HttpOnly') !== false && stripos($cookie, 'SameSite=Lax') !== false, $cookie);
if (str_starts_with($base, 'https://')) {
    check('Chạy HTTPS thì cookie phiên có Secure', stripos($cookie, 'secure') !== false, $cookie);
}
check('Mọi link CSS, JS đi theo đường dẫn gốc của website', (bool)preg_match('#href="' . preg_quote((string)parse_url($base, PHP_URL_PATH), '#') . '/assets/css/app\.css\?v=\d+"#', $home['body']));

// ======================================================================
echo PHP_EOL . '2. File và thư mục không được mở qua trình duyệt' . PHP_EOL;
$blocked = [
    'config/config.php', 'config/config.local.php', 'config/config.sample.php', 'includes/bootstrap.php', 'includes/db.php',
    'database/database.sql', 'database/seed.sql', 'storage/installed.lock', 'storage/logs/php-error.log',
    'tests/verify_db.php', 'README.md', '.htaccess', 'uploads/.htaccess', 'uploads/shell.php', 'uploads/avatars/x.php',
    'storage/install-code.txt',
];
$leaks = [];
foreach ($blocked as $path) {
    $r = $b->get($path);
    if ($r['status'] === 200) {
        $leaks[] = "$path (200)";
    }
}
check(count($blocked) . ' đường dẫn nhạy cảm (gồm file mã cài đặt) đều trả 403 hoặc 404', $leaks === [], implode(', ', $leaks));
$listed = [];
foreach (['assets/', 'assets/css/', 'assets/js/', 'assets/images/', 'assets/images/banners/', 'assets/vendor/', 'assets/vendor/bootstrap/css/',
          'assets/vendor/bootstrap/js/', 'assets/vendor/bootstrap-icons/fonts/', 'assets/vendor/fonts/', 'uploads/', 'uploads/avatars/',
          'assets/images/samples/', 'uploads/products/'] as $dir) {
    $r = $b->get($dir);
    if (stripos($r['body'], 'Index of') !== false) {
        $listed[] = $dir;
    }
}
check('14 thư mục trong assets/ và uploads/ không bị liệt kê file (lỗi "Index of")', $listed === [], implode(', ', $listed));
$dirAuth = $b->get('auth/');
check('Mở thư mục auth/ thì chuyển tới trang đăng nhập', $dirAuth['status'] === 302 && str_ends_with($dirAuth['location'], 'auth/login.php'), $dirAuth['status'] . ' ' . $dirAuth['location']);
$dirAccount = $b->get('account/');
check('Mở thư mục account/ thì chuyển tới trang thông tin cá nhân', $dirAccount['status'] === 302 && str_ends_with($dirAccount['location'], 'account/profile.php'), $dirAccount['status'] . ' ' . $dirAccount['location']);
$css = $b->get('assets/css/app.css');
check('File tĩnh trong assets/ vẫn tải được', $css['status'] === 200 && str_contains($css['body'], '--vs-green-700'));
check('Trang không tồn tại trả 404', $b->get('khong-co-trang-nay.php')['status'] === 404);
$install = $b->get('install/index.php');
if ($install['status'] === 200) {
    check('Trình cài đặt đã tự khóa', str_contains($install['body'], 'đã được cài đặt'), 'install/ vẫn mở được form cài đặt');
} else {
    check('Thư mục install/ đã được xóa', $install['status'] === 404 || $install['status'] === 403, (string)$install['status']);
}

// ======================================================================
echo PHP_EOL . '3. Đăng nhập, CSRF và phân quyền khi chưa đăng nhập' . PHP_EOL;
$login = $b->get('auth/login.php');
check('Trang đăng nhập có form và token CSRF', $login['status'] === 200 && (bool)preg_match('/name="_csrf" value="[0-9a-f]{64}"/', $login['body']));
$noToken = $b->post('auth/login.php', ['email' => 'a@b.vn', 'password' => 'x']);
check('POST không có token CSRF bị chặn (403)', $noToken['status'] === 403, (string)$noToken['status']);
foreach (['admin/index.php', 'supplier/index.php', 'buyer/index.php', 'account/profile.php'] as $p) {
    $r = $b->get($p);
    $ok = $r['status'] === 302 && str_contains($r['location'], 'auth/login.php') && str_contains($r['location'], 'next=' . rawurlencode($p));
    check("Chưa đăng nhập mở $p thì chuyển tới trang đăng nhập", $ok, $r['status'] . ' ' . $r['location']);
}
$logoutGet = $b->get('auth/logout.php');
check('Mở auth/logout.php bằng GET khi chưa đăng nhập thì về trang đăng nhập', $logoutGet['status'] === 302);

// ======================================================================
echo PHP_EOL . '3b. Trang công khai Giai đoạn 4: trang chủ, Marketplace, chi tiết, dư thừa, mùa vụ, nhà cung cấp' . PHP_EOL;
$pages = ['' => 'Danh mục nông sản', 'marketplace/' => 'Tất cả nông sản', 'surplus/' => 'Chợ nông sản dư thừa',
    'seasonal/' => 'Nguồn cung mùa vụ', 'suppliers/' => 'Nhà cung cấp'];
$bad = [];
$inline = [];
foreach ($pages as $path => $text) {
    $r = $b->get($path);
    if ($r['status'] !== 200 || !str_contains($r['body'], $text)) {
        $bad[] = "$path ({$r['status']})";
    }
    if (preg_match_all('#<script(?![^>]*\bsrc=)[^>]*>#i', $r['body']) > 0) {
        $inline[] = $path;
    }
}
check('5 trang công khai trả 200 và có nội dung', $bad === [], implode(', ', $bad));
check('Không trang nào có script viết trong trang (CSP script-src self)', $inline === [], implode(', ', $inline));
$homeNow = $b->get('')['body'];
check('Menu tự hiện đủ Nông sản, Chợ dư thừa, Mùa vụ, Nhà cung cấp', str_contains($homeNow, '/marketplace/"') && str_contains($homeNow, '/surplus/"')
    && str_contains($homeNow, '/seasonal/"') && str_contains($homeNow, '/suppliers/"'));
$mk = $b->get('marketplace/');
check('Marketplace có thẻ mẫu cho AJAX và file catalog.js', str_contains($mk['body'], 'id="productCardTemplate"') && str_contains($mk['body'], 'js/catalog.js'));
$cards = preg_match_all('/<article class="pcard/', $mk['body']) - 1;   // trừ thẻ mẫu trong <template>
check('Trang đầu Marketplace có từ 1 đến 12 thẻ nông sản', $cards >= 1 && $cards <= 12, (string)$cards);
$js = $b->get('marketplace/?format=json');
$data = json_decode($js['body'], true);
check('AJAX: ?format=json trả JSON đúng kiểu', $js['status'] === 200 && str_starts_with($js['headers']['content-type'][0] ?? '', 'application/json') && is_array($data));
check('AJAX: tối đa 12 nông sản, có tổng số, số trang, dữ liệu phân trang', is_array($data['items'] ?? null) && count($data['items']) <= 12
    && is_int($data['total'] ?? null) && is_int($data['pages'] ?? null) && is_array($data['pager'] ?? null));
check('AJAX: số thẻ trang HTML = số nông sản trong JSON', $cards === count($data['items'] ?? []));
$first = $data['items'][0] ?? null;
if ($first !== null) {
    $word = (string)(preg_split('/\s+/u', $first['name'])[0] ?? '');
    $q = json_decode($b->get('marketplace/?format=json&q=' . rawurlencode($word))['body'], true);
    $allMatch = $q['items'] !== [] && array_reduce($q['items'], static function ($c, $it) use ($word) {
        return $c && mb_strpos(web_fold($it['name']), web_fold($word)) !== false;
    }, true);
    check("Tìm \"$word\": mọi kết quả có từ này trong tên (không phân biệt dấu)", $allMatch);
    $detailPath = ltrim(substr((string)$first['url'], strlen((string)parse_url($base, PHP_URL_PATH))), '/');
    $d = $b->get($detailPath);
    check('Trang chi tiết nông sản đầu tiên: 200, có bảng giá và ô tính giá', $d['status'] === 200 && str_contains($d['body'], 'tier-table')
        && str_contains($d['body'], 'id="tinh-gia"'));
    preg_match('/id=(\d+)/', $detailPath, $m);
    $pid = $m[1] ?? '0';
    $pr = $b->get('marketplace/price.php?id=' . $pid . '&qty=1000');
    $pj = json_decode($pr['body'], true);
    check('Tính giá AJAX: 200, có dòng giá và tổng tiền', $pr['status'] === 200 && !empty($pj['lines']) && str_ends_with((string)($pj['total'] ?? ''), 'đ'));
    check('Tính giá: số lượng sai trả 422 kèm thông báo', $b->get('marketplace/price.php?id=' . $pid . '&qty=abc')['status'] === 422);
    check('Tính giá: chỉ nhận GET (POST trả 405)', $b->post('marketplace/price.php?id=' . $pid . '&qty=5', [])['status'] === 405);
}
// Link do server trả về (URL mới và các trang) mở lại phải ra cùng kết quả: bắt lỗi điều kiện bị rơi khi chuyển trang, F5, gửi link
$reopen = [];
foreach (['need=1000', 'need=3000.5', 'need=50&sort=price_asc', 'std[]=organic&std[]=vietgap&stock=all', 'area=south&price_max=50000'] as $qs) {
    $j = json_decode($b->get('marketplace/?format=json&' . $qs)['body'], true);
    $links = [(string)($j['url'] ?? '')];
    foreach ($j['pager'] ?? [] as $l) {
        if (!empty($l['url']) && $l['rel'] === 'page') {
            $links[] = (string)$l['url'];
        }
    }
    foreach ($links as $u) {
        $path = ltrim(substr($u, strlen((string)parse_url($base, PHP_URL_PATH))), '/');
        $again = json_decode($b->get($path . (str_contains($path, '?') ? '&' : '?') . 'format=json')['body'], true);
        if (($again['total'] ?? -1) !== ($j['total'] ?? -2)) {
            $reopen[] = "$qs → $u (" . ($again['total'] ?? '?') . ' thay vì ' . ($j['total'] ?? '?') . ')';
        }
    }
}
check('Mở lại URL và link phân trang do server trả về: cùng tổng số kết quả (5 bộ lọc)', $reopen === [], implode('; ', $reopen));
$nd = json_decode($b->get('marketplace/?format=json&need=1.000')['body'], true);
check('need=1.000: báo ô số lượng chưa đúng thay vì lặng lẽ bỏ điều kiện', str_contains((string)($nd['summary'] ?? ''), 'nhập 1000'), (string)($nd['summary'] ?? ''));
check('Tính giá: nông sản không tồn tại trả 404', $b->get('marketplace/price.php?id=999999999&qty=5')['status'] === 404);
$bad404 = [];
foreach (['marketplace/product.php', 'marketplace/product.php?id=0', 'marketplace/product.php?id=abc', 'marketplace/product.php?id=999999999',
          'suppliers/view.php', "suppliers/view.php?slug=khong-co-nha-cung-cap", "suppliers/view.php?slug=x'%20OR%20'1'='1"] as $p) {
    $r = $b->get($p);
    if ($r['status'] !== 404) {
        $bad404[] = "$p ({$r['status']})";
    }
}
check('Nông sản và nhà cung cấp không tồn tại trả 404', $bad404 === [], implode(', ', $bad404));
$xss = $b->get('marketplace/?q=' . rawurlencode('<script>alert(1)</script>"><img src=x onerror=alert(2)>'));
check('Từ khóa chứa mã HTML được escape khi in lại (chống XSS phản xạ)', $xss['status'] === 200 && !str_contains($xss['body'], '<script>alert(1)')
    && !str_contains($xss['body'], '<img src=x'));
$sqli = ['marketplace/?q=%27%20OR%201%3D1--%20', 'marketplace/?sort=id%3BDROP%20TABLE%20products', 'marketplace/?cat=x%27%20OR%20%271',
         'marketplace/?area=1%20OR%201%3D1', 'marketplace/?std[]=organic%27%20OR%201', 'marketplace/?page=99999999999999999999',
         'marketplace/?price_min[]=1', 'surplus/?cat[]=a', 'seasonal/?month=2027-13', 'suppliers/?q[]=a'];
$err = [];
foreach ($sqli as $p) {
    $r = $b->get($p);
    if ($r['status'] !== 200) {
        $err[] = "$p ({$r['status']})";
    }
}
check(count($sqli) . ' đường dẫn có tham số độc hại vẫn trả 200 (bị bỏ qua, không lỗi 500)', $err === [], implode(', ', $err));
check('Từ khóa tiêm SQL trả 0 nông sản', (json_decode($b->get('marketplace/?format=json&q=%27%20OR%201%3D1--%20')['body'], true)['total'] ?? -1) === 0);
$sv = $b->get('suppliers/');
if (preg_match('#href="[^"]*suppliers/view\.php\?slug=([a-z0-9-]+)"#', $sv['body'], $m)) {
    $prof = $b->get('suppliers/view.php?slug=' . $m[1]);
    check('Hồ sơ nhà cung cấp đầu danh bạ mở được, có mục đánh giá', $prof['status'] === 200 && str_contains($prof['body'], 'id="danh-gia"'));
}

if (!$write) {
    echo PHP_EOL . "Kết quả: $pass PASS, $fail FAIL" . PHP_EOL;
    exit($fail === 0 ? 0 : 1);
}

// ======================================================================
echo PHP_EOL . '4. Đăng ký Buyer, chống XSS, chống chiếm phiên' . PHP_EOL;
$rand = bin2hex(random_bytes(3));
$buyerEmail = "web.buyer.$rand@kiemthu.vuaso.test";
$token = $b->token('auth/register.php?role=buyer');
$before = $b->sessionId();
$reg = $b->post('auth/register.php', [
    '_csrf' => $token, 'role' => 'buyer', 'website' => '', 'email' => $buyerEmail, 'password' => 'WebTest#2026', 'password_confirmation' => 'WebTest#2026',
    'full_name' => 'Kiểm Thử Web', 'phone' => '0901234567', 'business_name' => 'Nhà hàng <script>alert(1)</script>',
    'business_type' => 'restaurant', 'province_id' => '1', 'address_line' => '1 Đường Thử, phường Một', 'tax_code' => '',
]);
check('Đăng ký Buyer xong chuyển tới buyer/index.php', $reg['status'] === 302 && str_ends_with($reg['location'], 'buyer/index.php'), $reg['status'] . ' ' . $reg['location']);
check('Mã phiên đổi sau khi đăng nhập (chống cố định phiên)', $before !== '' && $b->sessionId() !== '' && $b->sessionId() !== $before);
$dash = $b->get('buyer/index.php');
check('Bảng điều khiển Buyer mở được', $dash['status'] === 200);
check('Tên có thẻ <script> được in ra dạng chữ (đã thoát HTML)', str_contains($dash['body'], '&lt;script&gt;alert(1)&lt;/script&gt;') && !str_contains($dash['body'], '<script>alert(1)</script>'));
check('Buyer mở trang Admin bị chặn 403', $b->get('admin/index.php')['status'] === 403);
check('Buyer mở trang Supplier bị chặn 403', $b->get('supplier/index.php')['status'] === 403);
check('Đã đăng nhập mở lại trang đăng nhập thì về bảng điều khiển', $b->get('auth/login.php')['status'] === 302);
$dupToken = $b->token('account/profile.php');

// ======================================================================
echo PHP_EOL . '5. Đăng xuất chỉ nhận POST có token' . PHP_EOL;
check('POST đăng xuất thiếu token bị chặn', $b->post('auth/logout.php', [])['status'] === 403);
$out = $b->post('auth/logout.php', ['_csrf' => $dupToken]);
check('POST đăng xuất có token: về trang đăng nhập', $out['status'] === 302 && str_contains($out['location'], 'bye=1'), $out['location']);
check('Sau khi đăng xuất không vào lại được bảng điều khiển', $b->get('buyer/index.php')['status'] === 302);

// ======================================================================
echo PHP_EOL . '6. Chuyển hướng sau đăng nhập, chặn địa chỉ IP sau 5 lần sai' . PHP_EOL;
$t = $b->token('auth/login.php?next=account%2Fpassword.php');
$in = $b->post('auth/login.php', ['_csrf' => $t, 'email' => $buyerEmail, 'password' => 'WebTest#2026', 'next' => 'account/password.php']);
check('Đăng nhập kèm next quay lại đúng trang đang mở dở', $in['status'] === 302 && str_ends_with($in['location'], 'account/password.php'), $in['location']);
$b2 = new Browser($base);
$t = $b2->token('auth/login.php');
$evil = $b2->post('auth/login.php', ['_csrf' => $t, 'email' => $buyerEmail, 'password' => 'WebTest#2026', 'next' => 'http://evil.example/']);
check('Tham số next trỏ ra ngoài bị bỏ qua (chống chuyển hướng mở)', $evil['status'] === 302 && !str_contains($evil['location'], 'evil'), $evil['location']);

$b3 = new Browser($base);
$last = '';
for ($i = 1; $i <= 5; $i++) {
    $t = $b3->token('auth/login.php');
    $last = $b3->post('auth/login.php', ['_csrf' => $t, 'email' => $buyerEmail, 'password' => 'sai-mat-khau'])['body'];
}
check('Lần sai thứ 5 từ cùng địa chỉ: địa chỉ đó bị chặn 15 phút', str_contains($last, 'địa chỉ mạng hiện tại') && str_contains($last, '15 phút'));
$t = $b3->token('auth/login.php');
$still = $b3->post('auth/login.php', ['_csrf' => $t, 'email' => $buyerEmail, 'password' => 'WebTest#2026']);
check('Trong lúc bị chặn, mật khẩu đúng từ địa chỉ đó vẫn không vào được', $still['status'] === 200 && str_contains($still['body'], 'địa chỉ mạng hiện tại'));
$t = $b3->token('auth/login.php');
$spoof = $b3->post('auth/login.php', ['_csrf' => $t, 'email' => $buyerEmail, 'password' => 'WebTest#2026'],
    ['X-Forwarded-For: 203.0.113.200', 'CF-Connecting-IP: 203.0.113.201']);
check('Tự gửi header X-Forwarded-For, CF-Connecting-IP giả không gỡ được chặn', $spoof['status'] === 200 && str_contains($spoof['body'], 'địa chỉ mạng hiện tại'));
// Chủ tài khoản ở địa chỉ khác: kết nối từ 127.0.0.2 (Linux và Windows coi cả dải 127.x là máy mình)
try {
    $owner = new Browser($base, $ownerIp);
    $t = $owner->token('auth/login.php');
    $ownerIn = $t === '' ? ['status' => 0, 'location' => ''] : $owner->post('auth/login.php', ['_csrf' => $t, 'email' => $buyerEmail, 'password' => 'WebTest#2026']);
    check("Chủ tài khoản ở địa chỉ khác ($ownerIp) vẫn đăng nhập được", $ownerIn['status'] === 302 && str_ends_with($ownerIn['location'], 'buyer/index.php'), $ownerIn['status'] . ' ' . $ownerIn['location']);
} catch (RuntimeException $e) {
    echo "  SKIP  Máy này không kết nối được từ địa chỉ $ownerIp nên bỏ qua phần người dùng ở địa chỉ khác" . PHP_EOL;
}

// ======================================================================
echo PHP_EOL . '7. Đổi mật khẩu kết thúc các phiên khác' . PHP_EOL;
$t = $b->token('account/password.php');
$wrong = $b->post('account/password.php', ['_csrf' => $t, 'current_password' => 'sai', 'new_password' => 'MatKhauMoi#9', 'new_password_confirmation' => 'MatKhauMoi#9']);
check('Sai mật khẩu hiện tại: báo lỗi, không đổi', $wrong['status'] === 200 && str_contains($wrong['body'], 'Mật khẩu hiện tại không đúng'));
check('Phiên thứ hai (trình duyệt khác) đang mở bảng điều khiển', $b2->get('buyer/index.php')['status'] === 200);
$t = $b->token('account/password.php');
$changed = $b->post('account/password.php', ['_csrf' => $t, 'current_password' => 'WebTest#2026', 'new_password' => 'MatKhauMoi#9', 'new_password_confirmation' => 'MatKhauMoi#9']);
check('Đổi mật khẩu thành công', $changed['status'] === 302);
check('Trình duyệt đang dùng vẫn giữ đăng nhập', $b->get('buyer/index.php')['status'] === 200);
$kicked = $b2->get('buyer/index.php');
check('Phiên ở trình duyệt khác bị kết thúc', $kicked['status'] === 302 && str_contains($kicked['location'], 'revoked=1'), $kicked['location']);

// ======================================================================
echo PHP_EOL . '8. Ảnh đại diện' . PHP_EOL;
if (function_exists('imagecreatetruecolor')) {
    $png = sys_get_temp_dir() . '/vuaso-web-' . $rand . '.png';
    $img = imagecreatetruecolor(800, 800);
    imagefill($img, 0, 0, imagecolorallocate($img, 224, 165, 38));
    imagepng($img, $png);
    $t = $b->token('account/profile.php');
    $up = $b->post('account/profile.php', ['_csrf' => $t, 'full_name' => 'Kiểm Thử Web', 'phone' => '0901234567', 'avatar' => new CURLFile($png, 'image/png', 'anh-dai-dien.png')]);
    check('Tải ảnh PNG hợp lệ: lưu xong chuyển về trang hồ sơ', $up['status'] === 302, (string)$up['status']);
    $page = $b->get('account/profile.php')['body'];
    preg_match('#src="([^"]*/uploads/avatars/[a-f0-9]{32}\.png)"#', $page, $m);
    $imgUrl = $m[1] ?? '';
    $scheme = (string)parse_url($base, PHP_URL_SCHEME) . '://' . (string)parse_url($base, PHP_URL_HOST) . (parse_url($base, PHP_URL_PORT) ? ':' . parse_url($base, PHP_URL_PORT) : '');
    $served = $imgUrl !== '' ? $b->get($scheme . $imgUrl) : ['status' => 0, 'headers' => [], 'body' => ''];
    check('Ảnh đổi tên ngẫu nhiên, mở được với kiểu image/png', $served['status'] === 200 && str_starts_with($served['headers']['content-type'][0] ?? '', 'image/png'), $imgUrl);
    $size = $served['body'] !== '' ? @getimagesizefromstring($served['body']) : false;
    check('Ảnh 800 px được thu về 400 px', is_array($size) && $size[0] === 400);
    @unlink($png);
}
$fake = sys_get_temp_dir() . '/vuaso-web-' . $rand . '.jpg';
file_put_contents($fake, "<?php system('id'); ?>");
$t = $b->token('account/profile.php');
$bad = $b->post('account/profile.php', ['_csrf' => $t, 'full_name' => 'Kiểm Thử Web', 'phone' => '', 'avatar' => new CURLFile($fake, 'image/jpeg', 'anh.jpg')]);
check('File PHP giả làm .jpg bị từ chối', $bad['status'] === 200 && str_contains($bad['body'], 'Chỉ nhận ảnh JPG, PNG hoặc WEBP'));
@unlink($fake);

// ======================================================================
echo PHP_EOL . '8b. Tài khoản demo dùng chung (bepviet@vuaso.vn, mật khẩu đã công bố)' . PHP_EOL;
$demoLogin = static function () use ($base): array {
    $br = new Browser($base);
    $t = $br->token('auth/login.php');
    return [$br, $br->post('auth/login.php', ['_csrf' => $t, 'email' => 'bepviet@vuaso.vn', 'password' => 'Vuaso@123'])];
};
[$d, $demoIn] = $demoLogin();
if ($demoIn['status'] !== 302) {
    echo '  SKIP  Không đăng nhập được bepviet@vuaso.vn bằng mật khẩu demo (chưa import seed.sql hoặc mật khẩu đã bị đổi)' . PHP_EOL;
} else {
    $pwPage = $d->get('account/password.php')['body'];
    if (str_contains($pwPage, 'tài khoản demo dùng chung')) {
        check('Production: trang đổi mật khẩu báo đây là tài khoản demo, form bị khóa', str_contains($pwPage, '<fieldset disabled>'));
        $t = $d->token('account/password.php');
        $try = $d->post('account/password.php', ['_csrf' => $t, 'current_password' => 'Vuaso@123', 'new_password' => 'PhaDemo#2026', 'new_password_confirmation' => 'PhaDemo#2026']);
        [, $again] = $demoLogin();
        check('Gửi thẳng POST đổi mật khẩu (đúng mật khẩu hiện tại) vẫn bị từ chối, mật khẩu demo còn dùng được',
            $try['status'] === 302 && $again['status'] === 302 && str_ends_with($again['location'], 'buyer/index.php'), $try['status'] . ' / ' . $again['status']);
        $prof = $d->get('account/profile.php')['body'];
        check('Trang thông tin cá nhân cũng bị khóa', str_contains($prof, 'tài khoản demo dùng chung') && str_contains($prof, '<fieldset disabled>'));
        $t = $d->token('account/profile.php');
        $tryProfile = $d->post('account/profile.php', ['_csrf' => $t, 'full_name' => 'Kẻ Phá Demo', 'phone' => '0911111111']);
        check('Gửi thẳng POST sửa họ tên bị từ chối, họ tên giữ nguyên', $tryProfile['status'] === 302 && !str_contains($d->get('account/profile.php')['body'], 'Kẻ Phá Demo'));
    } else {
        check('Development: tài khoản demo không bị khóa sửa', !str_contains($pwPage, '<fieldset disabled>'));
        echo '        Website chạy development nên không gửi form, để không đổi mật khẩu của bepviet.' . PHP_EOL;
    }
}

// ======================================================================
echo PHP_EOL . '9. Đăng ký Supplier: chờ duyệt chỉ vào được trang hồ sơ' . PHP_EOL;
$s = new Browser($base);
$t = $s->token('auth/register.php?role=supplier');
$regS = $s->post('auth/register.php', [
    '_csrf' => $t, 'role' => 'supplier', 'website' => '', 'email' => "web.supplier.$rand@kiemthu.vuaso.test", 'password' => 'WebTest#2026',
    'password_confirmation' => 'WebTest#2026', 'full_name' => 'Chủ Trang Trại Thử', 'phone' => '0398765432',
    'business_name' => "Trang trại Thử $rand", 'supplier_type' => 'producer', 'province_id' => '2', 'address_line' => 'Thôn Thử, xã Một', 'tax_code' => '0312345678',
]);
check('Đăng ký Supplier xong chuyển tới supplier/profile.php', $regS['status'] === 302 && str_ends_with($regS['location'], 'supplier/profile.php'), $regS['location']);
$blockedSales = $s->get('supplier/index.php');
check('Supplier chờ duyệt mở trang bán hàng thì bị đưa về trang hồ sơ (BR02)', $blockedSales['status'] === 302 && str_ends_with($blockedSales['location'], 'supplier/profile.php'));
check('Trang hồ sơ hiện trạng thái Chờ duyệt', str_contains($s->get('supplier/profile.php')['body'], 'Chờ duyệt'));
check('Đã đăng nhập thì không mở form đăng ký nữa', $s->get('auth/register.php')['status'] === 302);
$bot = new Browser($base);
$t = $bot->token('auth/register.php');
$botTry = $bot->post('auth/register.php', ['_csrf' => $t, 'role' => 'buyer', 'website' => 'http://spam.example', 'email' => "bot.$rand@kiemthu.vuaso.test"]);
check('Bot điền ô ẩn "website" thì không tạo được tài khoản', $botTry['status'] === 200 && str_contains($botTry['body'], 'Không tạo được tài khoản'));

// ======================================================================
echo PHP_EOL . '10. Chức năng Supplier (Giai đoạn 5): chủ sở hữu, CSRF, BR02, ảnh nông sản' . PHP_EOL;
$supplierLogin = static function (string $email) use ($base): array {
    $br = new Browser($base);
    $t = $br->token('auth/login.php');
    return [$br, $br->post('auth/login.php', ['_csrf' => $t, 'email' => $email, 'password' => 'Vuaso@123'])];
};
[$caibe, $caibeIn] = $supplierLogin('caibe@vuaso.vn');
[$dong, $dongIn] = $supplierLogin('dongduong@vuaso.vn');
if ($caibeIn['status'] !== 302 || $dongIn['status'] !== 302) {
    echo '  SKIP  Không đăng nhập được caibe@vuaso.vn hoặc dongduong@vuaso.vn bằng mật khẩu demo (chưa import seed.sql?)' . PHP_EOL;
} else {
    $list = $caibe->get('supplier/products.php');
    preg_match('#supplier/product-edit\.php\?id=(\d+)">([^<]+)</a>#', $list['body'], $m);
    $victimId = (int)($m[1] ?? 0);
    $victimName = html_entity_decode($m[2] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    check('Supplier đã duyệt mở được danh sách nông sản của mình', $list['status'] === 200 && $victimId > 0);
    $victimBefore = $caibe->get('supplier/product-edit.php?id=' . $victimId)['body'];
    $victimStatus = preg_match('#<span class="badge text-bg-\w+">(Đang bán|Tạm ngừng)</span>#u', $victimBefore, $vm) ? $vm[1] : '';

    $t = $dong->token('supplier/products.php');
    $openOther = $dong->get('supplier/product-edit.php?id=' . $victimId);
    check('dongduong mở form sửa nông sản của caibe bằng id của caibe: 404', $openOther['status'] === 404, (string)$openOther['status']);
    $edit = $dong->post('supplier/product-edit.php?id=' . $victimId, ['_csrf' => $t, 'action' => 'save', 'name' => 'Bị sửa trộm', 'category_id' => '7',
        'province_id' => '1', 'unit' => 'kg', 'base_price' => '1000', 'stock_quantity' => '0', 'min_order_qty' => '1',
        'quality_grade' => 'standard', 'farming_standard' => 'conventional']);
    $pause = $dong->post('supplier/products.php', ['_csrf' => $t, 'action' => 'pause', 'id' => (string)$victimId]);
    $del = $dong->post('supplier/products.php', ['_csrf' => $t, 'action' => 'delete', 'id' => (string)$victimId]);
    $tiers = $dong->post('supplier/product-edit.php?id=' . $victimId, ['_csrf' => $t, 'action' => 'tiers', 'tier_min' => ['999'], 'tier_price' => ['1']]);
    $victimAfter = $caibe->get('supplier/product-edit.php?id=' . $victimId)['body'];
    check('POST sửa, tạm ngừng, xóa, đặt bậc giá nông sản của caibe đều bị chặn, dữ liệu không đổi',
        $edit['status'] === 404 && $tiers['status'] === 404 && $pause['status'] === 302 && $del['status'] === 302
        && str_contains($victimAfter, htmlspecialchars($victimName, ENT_QUOTES, "UTF-8")) && !str_contains($victimAfter, 'Bị sửa trộm')
        && str_contains($victimAfter, '<span class="badge text-bg-' ) && $victimStatus !== '' && str_contains($victimAfter, '>' . $victimStatus . '</span>')
        && !str_contains($victimAfter, 'value="999"'),
        "edit {$edit['status']}, tiers {$tiers['status']}, pause {$pause['status']}, delete {$del['status']}");
    check('Thông báo lỗi khi đụng vào nông sản của người khác không lộ dữ liệu', str_contains($dong->get('supplier/products.php')['body'], 'Không tìm thấy nông sản của bạn'));
    $noToken = $dong->post('supplier/products.php', ['action' => 'pause', 'id' => (string)$victimId]);
    check('POST không có token CSRF ở trang nông sản bị chặn (403)', $noToken['status'] === 403, (string)$noToken['status']);

    [$pending, $pendingIn] = $supplierLogin('caphekrongpac@vuaso.vn');
    foreach (['supplier/products.php', 'supplier/product-edit.php', 'supplier/surplus.php', 'supplier/seasonal.php'] as $page) {
        $r = $pending->get($page);
        check("Supplier chờ duyệt mở $page thì về trang hồ sơ (BR02)", $r['status'] === 302 && str_ends_with($r['location'], 'supplier/profile.php'), $r['status'] . ' ' . $r['location']);
    }
    check('Supplier chờ duyệt vẫn mở được form sửa hồ sơ', $pending->get('supplier/profile-edit.php')['status'] === 200);

    preg_match('#supplier/product-edit\.php\?id=(\d+)"#', $dong->get('supplier/products.php')['body'], $mm);
    $ownId = (int)($mm[1] ?? 0);
    $fake = sys_get_temp_dir() . '/vuaso-web-prod-' . $rand . '.jpg';
    file_put_contents($fake, "<?php system('id'); ?>");
    $t = $dong->token('supplier/product-edit.php?id=' . $ownId);
    $up = $dong->request('POST', 'supplier/product-edit.php?id=' . $ownId, ['_csrf' => $t, 'action' => 'images', 'images[0]' => new CURLFile($fake, 'image/jpeg', 'anh.jpg')]);
    @unlink($fake);
    check('Tải file .php đổi đuôi .jpg làm ảnh nông sản bị từ chối', $up['status'] === 200 && str_contains($up['body'], 'Chỉ nhận ảnh JPG, PNG hoặc WEBP'), (string)$up['status']);
    $prof = $dong->get('supplier/profile-edit.php')['body'];
    check('Trang sửa hồ sơ trang trại: tài khoản demo bị khóa ở production, mở khóa ở development',
        str_contains($prof, 'tài khoản demo dùng chung') ? str_contains($prof, '<fieldset disabled>') : !str_contains($prof, '<fieldset disabled>'));
}

// ======================================================================
echo PHP_EOL . '11. Chức năng Buyer (Giai đoạn 6): hồ sơ, sổ địa chỉ, yêu thích, AJAX, chủ sở hữu' . PHP_EOL;
// $b là Buyer đăng ký ở mục 4 (đã đổi mật khẩu ở mục 7, vẫn đăng nhập)
$xss = '<script>alert(6)</script>';
$t = $b->token('buyer/profile.php');
$pf = $b->post('buyer/profile.php', ['_csrf' => $t, 'business_type' => 'restaurant', 'business_name' => "Bếp $xss", 'tax_code' => '', 'province_id' => '1',
    'address_line' => '1 Đường Thử, phường Một', 'contact_name' => 'Kiểm Thử Web', 'contact_phone' => '0901234567', 'description' => "Giới thiệu $xss"]);
check('Lưu hồ sơ doanh nghiệp: áp dụng ngay', $pf['status'] === 302 && str_ends_with($pf['location'], 'buyer/profile.php'), $pf['status'] . ' ' . $pf['location']);
foreach (['buyer/profile.php', 'buyer/index.php'] as $page) {
    $body = $b->get($page)['body'];
    check("Tên doanh nghiệp chứa <script> in dạng chữ ở $page", str_contains($body, '&lt;script&gt;alert(6)&lt;/script&gt;') && !str_contains($body, $xss));
}
$t = $b->token('buyer/addresses.php');
$addA = $b->post('buyer/addresses.php', ['_csrf' => $t, 'action' => 'save', 'label' => $xss, 'receiver_name' => 'Nguyễn Văn Nhận', 'receiver_phone' => '0901234567',
    'province_id' => '1', 'address_line' => "Số 9 đường Thử $xss"]);
$addrPage = $b->get('buyer/addresses.php')['body'];
check('Thêm địa chỉ; nhãn, địa chỉ chứa <script> in dạng chữ, địa chỉ đầu tiên là mặc định',
    $addA['status'] === 302 && str_contains($addrPage, '&lt;script&gt;alert(6)&lt;/script&gt;') && !str_contains($addrPage, $xss) && str_contains($addrPage, 'Mặc định'));
$badName = $b->post('buyer/addresses.php', ['_csrf' => $t, 'action' => 'save', 'label' => 'Kho', 'receiver_name' => $xss, 'receiver_phone' => '0901234567',
    'province_id' => '1', 'address_line' => 'Số 9 đường Thử']);
check('Tên người nhận chứa <script> bị từ chối, giá trị in lại trong ô nhập đã thoát HTML',
    $badName['status'] === 200 && str_contains($badName['body'], 'chỉ gồm chữ cái') && !str_contains($badName['body'], $xss) && str_contains($badName['body'], '&lt;script&gt;'));
preg_match('#buyer/addresses\.php\?edit=(\d+)#', $addrPage, $m);
$myAddr = (int)($m[1] ?? 0);
check('POST sổ địa chỉ không có token CSRF bị chặn (403)', $b->post('buyer/addresses.php', ['action' => 'delete', 'id' => (string)$myAddr])['status'] === 403);
$b->get('buyer/addresses.php?action=delete&id=' . $myAddr);
check('GET kèm action=delete không xóa gì', str_contains($b->get('buyer/addresses.php')['body'], 'edit=' . $myAddr));
check('Supplier mở trang Buyer bị chặn 403', $s->get('buyer/addresses.php')['status'] === 403 && $s->get('buyer/favorites.php')['status'] === 403
    && $s->get('buyer/profile.php')['status'] === 403);

[$x, $xIn] = $demoLogin();   // bepviet
$xPage = $xIn['status'] === 302 ? $x->get('buyer/addresses.php')['body'] : '';
if (!preg_match('#buyer/addresses\.php\?edit=(\d+)#', $xPage, $m)) {
    echo '  SKIP  Không đăng nhập được bepviet@vuaso.vn hoặc bepviet chưa có địa chỉ (chưa import seed.sql?)' . PHP_EOL;
} else {
    $victim = (int)$m[1];
    $listOf = static fn(string $html): string => preg_match('#<ul class="address-list">.*?</ul>#s', $html, $mm) ? $mm[0] : '';
    $before = $listOf($xPage);
    $t = $b->token('buyer/addresses.php');
    $r1 = $b->get('buyer/addresses.php?edit=' . $victim);
    $r2 = $b->post('buyer/addresses.php?edit=' . $victim, ['_csrf' => $t, 'action' => 'save', 'label' => 'Bị sửa trộm', 'receiver_name' => 'Kẻ Trộm',
        'receiver_phone' => '0901234567', 'province_id' => '1', 'address_line' => 'Số 1 đường Trộm']);
    $r3 = $b->post('buyer/addresses.php', ['_csrf' => $t, 'action' => 'default', 'id' => (string)$victim]);
    $r4 = $b->post('buyer/addresses.php', ['_csrf' => $t, 'action' => 'delete', 'id' => (string)$victim]);
    check('Buyer khác mở, sửa, đặt mặc định, xóa địa chỉ của bepviet bằng id của bepviet: bị chặn, sổ địa chỉ của bepviet không đổi',
        $r1['status'] === 404 && $r2['status'] === 404 && $r3['status'] === 302 && $r4['status'] === 302 && $before !== '' && $listOf($x->get('buyer/addresses.php')['body']) === $before,
        "{$r1['status']}/{$r2['status']}/{$r3['status']}/{$r4['status']}");
    check('Thông báo lỗi không lộ dữ liệu của người khác', str_contains($b->get('buyer/addresses.php')['body'], 'Không tìm thấy địa chỉ của bạn'));
}

$prod = $b->get('marketplace/product.php?id=1')['body'];
$meta = preg_match('#<meta name="csrf-token" content="([0-9a-f]{64})">#', $prod, $m) ? $m[1] : '';
check('Trang chi tiết nông sản có nút ♡ Lưu (aria-pressed=false)', str_contains($prod, 'data-favorite') && str_contains($prod, 'aria-pressed="false"') && $meta !== '');
$ajaxH = ['X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $meta, 'Accept: application/json'];
$fav = ['type' => 'product', 'id' => '1', 'return' => 'marketplace/product.php?id=1'];
$j = $b->post('buyer/favorite.php', ['action' => 'save'] + $fav, $ajaxH);
$jj = json_decode($j['body'], true);
check('AJAX lưu (token ở header X-CSRF-Token): JSON saved=true', $j['status'] === 200 && ($jj['saved'] ?? null) === true, $j['status'] . ' ' . $j['body']);
$again = json_decode($b->post('buyer/favorite.php', ['action' => 'save'] + $fav, $ajaxH)['body'], true);
check('AJAX lưu lần nữa vẫn saved=true (không có toggle)', ($again['saved'] ?? null) === true);
$prod = $b->get('marketplace/product.php?id=1')['body'];
check('Tải lại trang: nút hiện "Đã lưu", aria-pressed=true', str_contains($prod, 'aria-pressed="true"') && str_contains($prod, 'Đã lưu'));
check('Trang Yêu thích có nông sản vừa lưu', str_contains($b->get('buyer/favorites.php')['body'], 'marketplace/product.php?id=1"'));
$noTok = $b->post('buyer/favorite.php', ['action' => 'remove'] + $fav, ['X-Requested-With: XMLHttpRequest']);
check('AJAX không có token CSRF: 403 JSON, không bỏ lưu', $noTok['status'] === 403 && str_contains($noTok['body'], 'tải lại trang') && str_contains($b->get('buyer/favorites.php')['body'], 'product.php?id=1"'), (string)$noTok['status']);
$j = json_decode($b->post('buyer/favorite.php', ['action' => 'remove'] + $fav, $ajaxH)['body'], true);
check('AJAX bỏ lưu: JSON saved=false', ($j['saved'] ?? null) === false);
$guest = new Browser($base);
$g = $guest->post('buyer/favorite.php', ['action' => 'save'] + $fav, $ajaxH);
$gj = json_decode($g['body'], true);
check('AJAX khi hết phiên: 401 JSON kèm link đăng nhập (JS chuyển trang)', $g['status'] === 401 && str_contains((string)($gj['login'] ?? ''), 'auth/login.php'), $g['status'] . ' ' . $g['body']);
check('Khách xem trang chi tiết: nút "Đăng nhập để lưu"', str_contains($guest->get('marketplace/product.php?id=1')['body'], 'Đăng nhập để lưu'));
check('Supplier gửi AJAX lưu: 403', $s->post('buyer/favorite.php', ['action' => 'save'] + $fav, ['X-Requested-With: XMLHttpRequest'])['status'] === 403);
check('GET buyer/favorite.php?action=save: 405, không lưu gì', $b->get('buyer/favorite.php?action=save&type=product&id=1')['status'] === 405
    && !str_contains($b->get('buyer/favorites.php')['body'], 'product.php?id=1"'));
$t = $b->token('marketplace/product.php?id=1');
$form = $b->post('buyer/favorite.php', ['_csrf' => $t, 'action' => 'save'] + $fav);
check('Form thường (tắt JavaScript): lưu rồi quay về đúng trang cũ', $form['status'] === 302 && str_ends_with($form['location'], 'marketplace/product.php?id=1'), $form['location']);
foreach (['https://evil.test', '//evil.test', '\\\\evil.test', 'https:/\\evil.test'] as $ret) {
    $r = $b->post('buyer/favorite.php', ['_csrf' => $t, 'action' => 'remove', 'return' => $ret] + array_diff_key($fav, ['return' => 1]));
    check("return=$ret bị bỏ, chuyển về trang nội bộ", $r['status'] === 302 && !str_contains($r['location'], 'evil') && str_contains($r['location'], 'buyer/favorites.php'), $r['location']);
}
$sup = $b->get('suppliers/view.php?slug=' . (preg_match('#suppliers/view\.php\?slug=([a-z0-9-]+)#', $prod, $m) ? $m[1] : ''));
check('Trang hồ sơ nhà cung cấp có nút ♡ Lưu', $sup['status'] === 200 && str_contains($sup['body'], 'name="type" value="supplier"'));

// ======================================================================
echo PHP_EOL . '12. RFQ, báo giá, thương lượng (Giai đoạn 7): CSRF, chủ sở hữu, XSS, hai bước chấp nhận, hết hạn' . PHP_EOL;
$tz7 = new DateTimeZone('+07:00');
$xss7 = '<script>alert(7)</script>';
$rfqForm = static fn(string $token, string $title, string $expires, int $addr): array => ['_csrf' => $token, 'action' => 'send', 'send_mode' => 'open',
    'title' => $title, 'needed_by' => (new DateTime('+7 days', $tz7))->format('Y-m-d'), 'expires_at' => $expires, 'address_id' => (string)$addr,
    'note' => "Ghi chú $xss7", 'items' => [['category_id' => '8', 'product_name' => 'Cà chua', 'quantity' => '100', 'unit' => 'kg', 'target_price' => '',
    'required_quality' => 'any', 'required_farming_standard' => 'any', 'specification' => "Quy cách $xss7"]]];
// RFQ hết hạn sau khoảng 1–2 phút để thử UC-X05 chạy khi mở trang (kiểm ở cuối mục)
$rawQty = static fn(float $q): string => rtrim(rtrim(number_format($q, 3, '.', ''), '0'), '.');
$vnKg = static fn(float $q): string => number_format($q, 0, ',', '.') . ' kg';
// Ô của form sửa nông sản (input, select đang chọn, textarea) như trình duyệt gửi đi
$productForm = static function (string $html): array {
    if (!preg_match('#<form[^>]*>(?:(?!</form>).)*name="action" value="save".*?</form>#s', $html, $f)) {
        return [];
    }
    $out = [];
    preg_match_all('#<input[^>]*\bname="([a-z_]+)"[^>]*\bvalue="([^"]*)"#', $f[0], $m, PREG_SET_ORDER);
    foreach ($m as $x) { $out[$x[1]] = html_entity_decode($x[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
    preg_match_all('#<input(?![^>]*\bvalue=)[^>]*\bname="([a-z_]+)"#', $f[0], $m, PREG_SET_ORDER);
    foreach ($m as $x) { $out[$x[1]] = ''; }
    preg_match_all('#<select[^>]*\bname="([a-z_]+)".*?</select>#s', $f[0], $m, PREG_SET_ORDER);
    foreach ($m as $x) { $out[$x[1]] = preg_match('#<option value="([^"]*)"[^>]*\bselected#', $x[0], $o) ? $o[1] : ''; }
    preg_match_all('#<textarea[^>]*\bname="([a-z_]+)"[^>]*>(.*?)</textarea>#s', $f[0], $m, PREG_SET_ORDER);
    foreach ($m as $x) { $out[$x[1]] = html_entity_decode($x[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
    return $out;
};
$soon = (new DateTime('+2 minutes', $tz7))->format('Y-m-d\TH:i');
$t = $b->token('buyer/rfq-create.php');
$rs = $b->post('buyer/rfq-create.php', $rfqForm($t, "RFQ sắp hết hạn $rand", $soon, $myAddr));
$soonId = preg_match('#buyer/rfqs\.php\?id=(\d+)#', $rs['location'], $m) ? (int)$m[1] : 0;
check('Tạo RFQ (gửi mở) chuyển tới trang chi tiết', $rs['status'] === 302 && $soonId > 0, $rs['status'] . ' ' . $rs['location']);
$createPage = $b->get('buyer/rfq-create.php')['body'];
$t = preg_match('/name="_csrf" value="([0-9a-f]{64})"/', $createPage, $m) ? $m[1] : '';
$formKey = preg_match('/name="form_key" value="([0-9a-f]{16})"/', $createPage, $m) ? $m[1] : '';
$xssForm = ['form_key' => $formKey] + $rfqForm($t, "RFQ $xss7 $rand", (new DateTime('+3 days', $tz7))->format('Y-m-d') . 'T17:00', $myAddr);
$r = $b->post('buyer/rfq-create.php', $xssForm);
$rfqId = preg_match('#buyer/rfqs\.php\?id=(\d+)#', $r['location'], $m) ? (int)$m[1] : 0;
$countAfterFirst = substr_count($b->get('buyer/rfqs.php')['body'], 'buyer/rfqs.php?id=');
$dup = $b->post('buyer/rfq-create.php', $xssForm);   // tắt JS, bấm lại: cùng form, cùng mã
check('[Góp ý GĐ7] Gửi lại đúng form tạo RFQ (không JS): không tạo RFQ thứ hai, chuyển tới RFQ đã tạo', $formKey !== '' && $rfqId > 0
    && $dup['status'] === 302 && str_ends_with($dup['location'], 'buyer/rfqs.php?id=' . $rfqId)
    && substr_count($b->get('buyer/rfqs.php')['body'], 'buyer/rfqs.php?id=') === $countAfterFirst, $dup['status'] . ' ' . $dup['location']);
$detail = $b->get('buyer/rfqs.php?id=' . $rfqId)['body'];
check('Tiêu đề, ghi chú, quy cách chứa <script> in dạng chữ ở chi tiết RFQ', $rfqId > 0 && substr_count($detail, '&lt;script&gt;alert(7)&lt;/script&gt;') >= 3 && !str_contains($detail, $xss7));
$listBefore = substr_count($b->get('buyer/rfqs.php')['body'], 'buyer/rfqs.php?id=');
$noTok = $b->post('buyer/rfq-create.php', ['_csrf' => ''] + array_slice($rfqForm('', 'Không token', $soon, $myAddr), 1, null, true));
$b->get('buyer/rfq-create.php?action=send&send_mode=open&title=GET+khong+tao&address_id=' . $myAddr);
check('POST tạo RFQ không có token CSRF: 403; GET kèm action=send không tạo RFQ', $noTok['status'] === 403
    && substr_count($b->get('buyer/rfqs.php')['body'], 'buyer/rfqs.php?id=') === $listBefore, (string)$noTok['status']);
$t = $b->token('buyer/rfq-create.php');
$foreignAddr = $b->post('buyer/rfq-create.php', $rfqForm($t, "RFQ địa chỉ lạ $rand", $soon, 1));
check('Địa chỉ không thuộc sổ địa chỉ của mình: báo lỗi, không tạo', $foreignAddr['status'] === 200 && str_contains($foreignAddr['body'], 'sổ địa chỉ của bạn'));

[$gao, $gaoIn] = $supplierLogin('gaost25@vuaso.vn');
$dongRfq = $dong->get('supplier/rfqs.php?id=' . $rfqId);
if ($dongIn['status'] !== 302 || $dongRfq['status'] !== 200) {
    echo '  SKIP  dongduong@vuaso.vn không được mời vào RFQ cà chua (chưa import seed.sql?)' . PHP_EOL;
} else {
    check('Nhà cung cấp được mời (gửi mở) xem được RFQ; nội dung Buyer nhập in dạng chữ', !str_contains($dongRfq['body'], $xss7) && str_contains($dongRfq['body'], '&lt;script&gt;'));
    check('Nhà cung cấp không được mời mở RFQ: 404', $gao->get('supplier/rfqs.php?id=' . $rfqId)['status'] === 404);
    check('Supplier mở trang RFQ của Buyer: 403; Buyer mở trang của Supplier: 403', $dong->get('buyer/rfqs.php?id=' . $rfqId)['status'] === 403
        && $b->get('supplier/rfqs.php?id=' . $rfqId)['status'] === 403 && $b->get('supplier/quotations.php')['status'] === 403);
    $itemId = preg_match('#name="lines\[(\d+)\]\[qty\]"#', $dongRfq['body'], $m) ? (int)$m[1] : 0;
    $t = $dong->token('supplier/rfqs.php?id=' . $rfqId);
    check('POST báo giá không có token CSRF bị chặn (403)', $dong->post('supplier/rfqs.php?id=' . $rfqId, ['action' => 'quote', 'lines' => [$itemId => ['qty' => '50', 'price' => '12000']]])['status'] === 403);
    $big = $dong->post('supplier/rfqs.php?id=' . $rfqId, ['_csrf' => $t, 'action' => 'quote', 'lines' => [$itemId => ['qty' => '1.000', 'price' => '12.000', 'product_id' => '']],
        'delivery_date' => (new DateTime('+5 days', $tz7))->format('Y-m-d'), 'message' => '']);
    check('Báo giá nhập "1.000" kg và "12.000" đ bị từ chối', $big['status'] === 200 && substr_count($big['body'], 'is-invalid') >= 2);
    $qr = $dong->post('supplier/rfqs.php?id=' . $rfqId, ['_csrf' => $t, 'action' => 'quote', 'lines' => [$itemId => ['qty' => '50', 'price' => '12000', 'product_id' => '1']],
        'delivery_date' => (new DateTime('+5 days', $tz7))->format('Y-m-d'), 'message' => "Lời nhắn $xss7"]);
    $qid = preg_match('#supplier/quotations\.php\?id=(\d+)#', $qr['location'], $m) ? (int)$m[1] : 0;
    check('Gửi báo giá chuyển tới trang báo giá', $qr['status'] === 302 && $qid > 0, $qr['status'] . ' ' . $qr['location']);
    $bq = $b->get('buyer/quotations.php?id=' . $qid)['body'];
    check('Buyer xem báo giá: lời nhắn chứa <script> in dạng chữ, tổng 600.000 đ tính ở server', str_contains($bq, 'Lời nhắn &lt;script&gt;') && !str_contains($bq, $xss7) && str_contains($bq, '600.000 đ'));
    [$x7, $x7In] = $demoLogin();
    check('Buyer khác (bepviet) mở RFQ và báo giá của Buyer này: 404', $x7->get('buyer/rfqs.php?id=' . $rfqId)['status'] === 404 && $x7->get('buyer/quotations.php?id=' . $qid)['status'] === 404);
    check('Nhà cung cấp khác mở báo giá của dongduong: 404', $gao->get('supplier/quotations.php?id=' . $qid)['status'] === 404);
    $b->get('buyer/quotations.php?id=' . $qid . '&action=accept&round=1&address_id=' . $myAddr . '&payment_method=cod');
    check('GET kèm action=accept không chốt', str_contains($b->get('buyer/quotations.php?id=' . $qid)['body'], 'Chờ Buyer phản hồi'));
    // Supplier mở form sửa nông sản 1 (liên kết trong báo giá) trước khi Buyer chấp nhận
    $editPage = $dong->get('supplier/product-edit.php?id=1')['body'];
    $editForm = $productForm($editPage);
    $t = $b->token('buyer/quotations.php?id=' . $qid);
    $rv = $b->post('buyer/quotations.php?id=' . $qid, ['_csrf' => $t, 'action' => 'review', 'round' => '1', 'address_id' => (string)$myAddr, 'payment_method' => 'cod']);
    check('Bước 1 "Xem lại": tóm tắt tổng tiền, địa chỉ, phương thức; chưa tạo đơn', $rv['status'] === 200 && str_contains($rv['body'], 'Xác nhận chấp nhận')
        && str_contains($rv['body'], '600.000 đ') && str_contains($rv['body'], 'Thanh toán khi nhận hàng') && !str_contains($rv['body'], 'Đơn hàng đã tạo'));
    check('Bước 2 không có token CSRF: 403', $b->post('buyer/quotations.php?id=' . $qid, ['action' => 'accept', 'round' => '1', 'address_id' => (string)$myAddr, 'payment_method' => 'cod'])['status'] === 403);
    $stale = $b->post('buyer/quotations.php?id=' . $qid, ['_csrf' => $t, 'action' => 'accept', 'round' => '0', 'address_id' => (string)$myAddr, 'payment_method' => 'cod']);
    check('Chấp nhận với số vòng cũ bị từ chối, báo "vừa được cập nhật"', $stale['status'] === 302 && str_contains($b->get('buyer/quotations.php?id=' . $qid)['body'], 'vừa được cập nhật'));
    $ac = $b->post('buyer/quotations.php?id=' . $qid, ['_csrf' => $t, 'action' => 'accept', 'round' => '1', 'address_id' => (string)$myAddr, 'payment_method' => 'cod']);
    $after = $b->get('buyer/rfqs.php?id=' . $rfqId)['body'];
    check('Bước 2 "Xác nhận": tạo đơn Đã xác nhận, quay về RFQ, hiện khối Đơn hàng đã tạo', $ac['status'] === 302 && str_ends_with($ac['location'], 'buyer/rfqs.php?id=' . $rfqId)
        && str_contains($after, 'Đơn hàng đã tạo') && str_contains($after, 'Đã xác nhận'), $ac['status'] . ' ' . $ac['location']);
    $twice = $b->post('buyer/quotations.php?id=' . $qid, ['_csrf' => $t, 'action' => 'accept', 'round' => '1', 'address_id' => (string)$myAddr, 'payment_method' => 'cod']);
    check('Gửi lại bước 2 không tạo đơn thứ hai', $twice['status'] === 302 && preg_match_all('#buyer/orders\.php\?id=\d+">DH#', $b->get('buyer/rfqs.php?id=' . $rfqId)['body']) === 1);
    $seen = (float)($editForm['stock_seen'] ?? -1);
    $stale = $dong->post('supplier/product-edit.php?id=1', ['stock_quantity' => $rawQty($seen - 10)] + $editForm);
    $reopen = $productForm($stale['body']);
    check('[Góp ý GĐ7] Lưu form sửa nông sản mở trước khi đơn RFQ trừ kho: bị chặn, nêu số mới, ô tồn kho hiện số mới, các ô khác giữ nguyên',
        $seen > 0 && $stale['status'] === 200 && str_contains($stale['body'], 'Tồn kho vừa thay đổi từ ' . $vnKg($seen) . ' thành ' . $vnKg($seen - 50))
        && ($reopen['stock_quantity'] ?? '') === $rawQty($seen - 50) && ($reopen['stock_seen'] ?? '') === $rawQty($seen - 50)
        && ($reopen['name'] ?? '') === ($editForm['name'] ?? '?'), $stale['status'] . ' ' . ($reopen['stock_quantity'] ?? ''));
    $noSeen = $editForm;
    unset($noSeen['stock_seen']);
    $oldForm = $dong->post('supplier/product-edit.php?id=1', ['stock_quantity' => $rawQty($seen - 10)] + $noSeen);
    check('Form cũ không có stock_seen, gửi tồn kho khác số hiện tại: cũng bị chặn, báo "Tồn kho hiện là …, hãy mở lại form rồi lưu"', $oldForm['status'] === 200 && str_contains($oldForm['body'], 'Tồn kho hiện là ' . $vnKg($seen - 50) . ', hãy mở lại form rồi lưu.'));
    $saveOk = $dong->post('supplier/product-edit.php?id=1', $reopen);
    check('Lưu lại với tồn kho mới (không đổi gì): lưu được, tồn kho đúng số sau khi trừ', $saveOk['status'] === 302
        && ($productForm($dong->get('supplier/product-edit.php?id=1')['body'])['stock_quantity'] ?? '') === $rawQty($seen - 50), (string)$saveOk['status']);
    $sq = $dong->get('supplier/quotations.php?id=' . $qid)['body'];
    check('Supplier thấy báo giá Đã chấp nhận và đơn (chỉ xem)', str_contains($sq, 'Đã chấp nhận') && str_contains($sq, 'Đơn hàng đã tạo') && !str_contains($sq, 'name="action" value="offer"'));
}
$wait = (new DateTime(str_replace('T', ' ', $soon), $tz7))->getTimestamp() - time() + 2;
if ($wait > 0) {
    echo "        Chờ $wait giây để RFQ $soonId quá hạn…" . PHP_EOL;
    sleep($wait);
}
$exp = $b->get('buyer/rfqs.php?id=' . $soonId)['body'];
check('Mở trang sau hạn: RFQ tự chuyển Hết hạn (UC-X05), không còn form gia hạn/đóng', str_contains($exp, 'Hết hạn') && !str_contains($exp, 'name="action" value="extend"'));

// ======================================================================
echo PHP_EOL . '13. Giỏ hàng, đặt hàng, đơn hàng, thanh toán, hóa đơn (Giai đoạn 8): CSRF, chủ sở hữu, XSS, nhiều phiên cùng lúc' . PHP_EOL;
$xss8 = '<script>alert(8)</script>';
// Dữ liệu form đặt hàng như trình duyệt gửi: token, mã form, "số lượng|thành tiền" của từng dòng, địa chỉ đầu tiên
$checkoutData = static function (string $html, string $method, string $note = ''): array {
    $d = ['_csrf' => preg_match('/name="_csrf" value="([0-9a-f]{64})"/', $html, $m) ? $m[1] : '',
          'form_key' => preg_match('/name="form_key" value="([0-9a-f]{16})"/', $html, $m) ? $m[1] : '', 'payment_method' => $method,
          'address_id' => preg_match('/name="address_id" id="addr-\d+" value="(\d+)"/', $html, $m) ? $m[1] : ''];
    preg_match_all('/name="seen\[(\d+)\]" value="([^"]+)"/', $html, $mm, PREG_SET_ORDER);
    foreach ($mm as $x) {
        $d['seen'][$x[1]] = $x[2];
    }
    if (preg_match('/name="(notes\[\d+\])"/', $html, $m)) {
        $d[str_replace(['[', ']'], ['[', ']'], $m[1])] = $note;
    }
    return $d;
};
$newestOrder = static fn(Browser $br, string $role): int => preg_match('#' . $role . '/orders\.php\?id=(\d+)#', $br->get($role . '/orders.php')['body'], $m) ? (int)$m[1] : 0;
$basePath = rtrim((string)parse_url($base, PHP_URL_PATH), '/');
$flashOf = static fn(Browser $br, string $loc): string => $loc === '' ? '' : $br->get(preg_replace('#^(https?://[^/]+)?' . preg_quote($basePath, '#') . '/#', '', $loc))['body'];
$prodPage = $b->get('marketplace/product.php?id=1')['body'];
if ($dongIn['status'] !== 302 || !str_contains($prodPage, 'name="action" value="add"')) {
    echo '  SKIP  Nông sản 1 của dongduong@vuaso.vn không có nút Thêm vào giỏ (chưa import seed.sql?)' . PHP_EOL;
} else {
    check('Buyer thấy form "Thêm vào giỏ"; Supplier và khách không thấy', !str_contains($dong->get('marketplace/product.php?id=1')['body'], 'value="add"')
        && !str_contains((new Browser($base))->get('marketplace/product.php?id=1')['body'], 'value="add"'));
    $t = $b->token('buyer/cart.php');
    check('POST thêm vào giỏ không có token CSRF: 403', $b->post('buyer/cart.php', ['action' => 'add', 'product_id' => '1', 'quantity' => '10'])['status'] === 403);
    $r = $b->post('buyer/cart.php', ['_csrf' => $t, 'action' => 'add', 'product_id' => '1', 'quantity' => '1.000']);
    check('Thêm "1.000" kg: không thêm, quay lại trang nông sản với lời nhắc nhập 1000', $r['status'] === 302 && str_contains($r['location'], 'marketplace/product.php')
        && str_contains($flashOf($b, $r['location']), 'nhập 1000') && !str_contains($b->get('buyer/cart.php')['body'], 'name="item_id"'));
    $b->get('buyer/cart.php?action=add&product_id=1&quantity=10');
    check('GET kèm action=add không thêm vào giỏ', !str_contains($b->get('buyer/cart.php')['body'], 'name="item_id"'));
    $b->post('buyer/cart.php', ['_csrf' => $t, 'action' => 'add', 'product_id' => '1', 'quantity' => '10']);
    $r = $b->post('buyer/cart.php', ['_csrf' => $t, 'action' => 'add', 'product_id' => '1', 'quantity' => '5']);
    $cart = $b->get('buyer/cart.php')['body'];
    preg_match_all('/name="item_id" value="(\d+)"/', $cart, $mm);
    $myItem = (int)($mm[1][0] ?? 0);
    check('Thêm 10 rồi 5 cùng nông sản: một dòng 15 kg, bảng nằm trong .table-responsive', count(array_unique($mm[1])) === 1 && str_contains($cart, 'name="quantity" value="15"')
        && str_contains($cart, 'class="table-responsive"'));
    [$x8, $x8In] = $demoLogin();
    $t8 = $x8->token('buyer/cart.php');
    $x8->post('buyer/cart.php', ['_csrf' => $t8, 'action' => 'update', 'item_id' => (string)$myItem, 'quantity' => '999']);
    $x8->post('buyer/cart.php', ['_csrf' => $t8, 'action' => 'remove', 'item_id' => (string)$myItem]);
    check('Buyer khác (bepviet) sửa/xóa dòng giỏ của Buyer này bằng id: không được, giỏ giữ nguyên', str_contains($b->get('buyer/cart.php')['body'], 'name="quantity" value="15"'));
    check('Supplier mở giỏ hàng / đặt hàng của Buyer: 403', $dong->get('buyer/cart.php')['status'] === 403 && $dong->get('buyer/checkout.php')['status'] === 403);
    $co = $b->get('buyer/checkout.php')['body'];
    $data = $checkoutData($co, 'cod', "Giao sáng $xss8");
    check('Trang đặt hàng có mã form, "số lượng|thành tiền" từng dòng, địa chỉ trong sổ', $data['form_key'] !== '' && count($data['seen'] ?? []) === 1 && $data['address_id'] !== '');
    check('POST đặt hàng không có token CSRF: 403', $b->post('buyer/checkout.php', ['_csrf' => ''] + $data)['status'] === 403);
    $tamper = $data;
    $tamper['seen'] = array_map(static fn(string $v): string => explode('|', $v)[0] . '|1', $data['seen']);
    $tp = $b->post('buyer/checkout.php', $tamper);
    check('Sửa thành tiền gửi lên thành 1 đ: không đặt, báo giá vừa thay đổi (server tự tính giá)', $tp['status'] === 200 && str_contains($tp['body'], 'giá vừa thay đổi'));
    $co = $b->get('buyer/checkout.php')['body'];
    $data = $checkoutData($co, 'cod', "Giao sáng $xss8");
    $before = substr_count($b->get('buyer/orders.php')['body'], 'buyer/orders.php?id=');
    $pl = $b->post('buyer/checkout.php', $data);
    $o1 = $newestOrder($b, 'buyer');
    check('Đặt hàng COD: chuyển tới danh sách đơn, thêm 1 đơn, giỏ trống', $pl['status'] === 302 && str_ends_with($pl['location'], 'buyer/orders.php')
        && substr_count($b->get('buyer/orders.php')['body'], 'buyer/orders.php?id=') === $before + 1 && !str_contains($b->get('buyer/cart.php')['body'], 'name="item_id"'), $pl['status'] . ' ' . $pl['location']);
    $again = $b->post('buyer/checkout.php', $data);
    check('Gửi lại đúng form đặt hàng (F5, tắt JS): không đặt thêm, báo đơn đã đặt', $again['status'] === 302 && str_ends_with($again['location'], 'buyer/orders.php')
        && str_contains($b->get('buyer/orders.php')['body'], 'đã được đặt trước đó') && substr_count($b->get('buyer/orders.php')['body'], 'buyer/orders.php?id=') === $before + 1);
    $od = $b->get('buyer/orders.php?id=' . $o1)['body'];
    check('Chi tiết đơn: ghi chú và địa chỉ chứa <script> in dạng chữ, có lịch sử trạng thái', str_contains($od, 'Giao sáng &lt;script&gt;alert(8)') && !str_contains($od, $xss8)
        && !str_contains($od, '<script>alert(6)') && str_contains($od, 'Lịch sử trạng thái') && str_contains($od, 'Chờ xác nhận'));
    check('Buyer khác mở đơn này: 404; Supplier mở trang đơn của Buyer: 403', $x8->get('buyer/orders.php?id=' . $o1)['status'] === 404 && $dong->get('buyer/orders.php?id=' . $o1)['status'] === 403);
    check('Nhà cung cấp của đơn thấy đơn; nhà cung cấp khác: 404', $dong->get('supplier/orders.php?id=' . $o1)['status'] === 200 && $gao->get('supplier/orders.php?id=' . $o1)['status'] === 404);
    // Supplier bấm xác nhận ở 2 tab (2 phiên đăng nhập) cùng lúc
    [$dong2] = $supplierLogin('dongduong@vuaso.vn');
    $t1 = $dong->token('supplier/orders.php?id=' . $o1);
    $t2 = $dong2->token('supplier/orders.php?id=' . $o1);
    check('POST xác nhận đơn không có token CSRF: 403', $dong->post('supplier/orders.php?id=' . $o1, ['action' => 'confirm'])['status'] === 403);
    $res = web_multi([$dong->postHandle('supplier/orders.php?id=' . $o1, ['_csrf' => $t1, 'action' => 'confirm']), $dong2->postHandle('supplier/orders.php?id=' . $o1, ['_csrf' => $t2, 'action' => 'confirm'])]);
    $sd = $dong->get('supplier/orders.php?id=' . $o1)['body'];
    check('Xác nhận cùng lúc từ 2 phiên: cả hai trả 302, đơn Đã xác nhận đúng một lần trong lịch sử', $res[0][0] === 302 && $res[1][0] === 302
        && substr_count($sd, 'Nhà cung cấp xác nhận, đã trừ tồn kho') === 1, json_encode($res));
    $tb = $b->token('buyer/orders.php?id=' . $o1);
    $b->post('buyer/orders.php?id=' . $o1, ['_csrf' => $tb, 'action' => 'cancel', 'reason' => "Đổi ý $xss8"]);
    $sd = $dong->get('supplier/orders.php?id=' . $o1)['body'];
    check('Buyer hủy đơn đã xác nhận chưa thanh toán; lý do chứa <script> in dạng chữ ở trang Supplier', str_contains($sd, 'Đổi ý &lt;script&gt;') && !str_contains($sd, $xss8) && str_contains($sd, 'Đã hủy'));

    // Cùng Buyer đặt cùng giỏ từ 2 phiên khác nhau (mỗi phiên một mã form riêng)
    $t = $b->token('buyer/cart.php');
    $b->post('buyer/cart.php', ['_csrf' => $t, 'action' => 'add', 'product_id' => '1', 'quantity' => '10']);
    $b2s = new Browser($base, $ownerIp);   // địa chỉ khác: cặp (tài khoản, 127.0.0.1) đã bị chặn ở mục 4 sau 5 lần sai
    $t = $b2s->token('auth/login.php');
    $b2s->post('auth/login.php', ['_csrf' => $t, 'email' => $buyerEmail, 'password' => 'MatKhauMoi#9']);
    $d1 = $checkoutData($b->get('buyer/checkout.php')['body'], 'online');
    $d2 = $checkoutData($b2s->get('buyer/checkout.php')['body'], 'online');
    $before = substr_count($b->get('buyer/orders.php')['body'], 'buyer/orders.php?id=');
    $res = web_multi([$b->postHandle('buyer/checkout.php', $d1), $b2s->postHandle('buyer/checkout.php', $d2)]);
    check('Hai phiên của cùng Buyer bấm đặt cùng giỏ: chỉ một lần tạo đơn, phiên kia ở lại trang báo lỗi', $d1['form_key'] !== $d2['form_key']
        && substr_count($b->get('buyer/orders.php')['body'], 'buyer/orders.php?id=') === $before + 1
        && count(array_filter($res, static fn(array $x): bool => $x[0] === 302)) === 1 && count(array_filter($res, static fn(array $x): bool => $x[0] === 200)) === 1, json_encode($res));

    // Thanh toán trực tuyến mô phỏng
    $o2 = $newestOrder($b, 'buyer');
    $tb = $b->token('buyer/orders.php?id=' . $o2);
    $early = $b->post('buyer/orders.php?id=' . $o2, ['_csrf' => $tb, 'action' => 'pay_online']);
    check('Đơn chờ xác nhận: chưa mở cổng thanh toán được (BR29)', $early['status'] === 302 && str_contains($b->get('buyer/orders.php?id=' . $o2)['body'], 'BR29'));
    $t1 = $dong->token('supplier/orders.php?id=' . $o2);
    $dong->post('supplier/orders.php?id=' . $o2, ['_csrf' => $t1, 'action' => 'confirm']);
    $page = $b->get('buyer/orders.php?id=' . $o2)['body'];
    $total = preg_match('#Thanh toán trực tuyến ([\d.]+ đ)#u', $page, $m) ? $m[1] : '';
    $go = $b->post('buyer/orders.php?id=' . $o2, ['_csrf' => $tb, 'action' => 'pay_online', 'amount' => '1']);
    $payId = preg_match('#buyer/payment\.php\?id=(\d+)#', $go['location'], $m) ? (int)$m[1] : 0;
    $gw = $b->get('buyer/payment.php?id=' . $payId)['body'];
    check('Mở cổng: chuyển tới cổng mô phỏng, số tiền là tổng đơn ở server (tham số amount gửi kèm bị bỏ qua), không có ô nhập thẻ', $payId > 0 && $total !== ''
        && str_contains($gw, $total) && !preg_match('/name="(card|cvv|so_the|amount)/i', $gw), $go['location'] . ' ' . $total);
    check('Buyer khác mở cổng của giao dịch này: 404', $x8->get('buyer/payment.php?id=' . $payId)['status'] === 404);
    $tg = $b->token('buyer/payment.php?id=' . $payId);
    check('POST kết quả cổng không có token CSRF: 403', $b->post('buyer/payment.php?id=' . $payId, ['result' => 'success'])['status'] === 403);
    $ok = $b->post('buyer/payment.php?id=' . $payId, ['_csrf' => $tg, 'result' => 'success', 'amount' => '1', 'status' => 'paid']);
    $paid = $b->get('buyer/orders.php?id=' . $o2)['body'];
    $invNo = preg_match('#(HD-\d{6}-\d{5})#', $paid, $m) ? $m[1] : '';
    check('Thanh toán thành công: Đã thanh toán, có số hóa đơn HD-YYYYMM-NNNNN', $ok['status'] === 302 && str_contains($paid, 'Đã thanh toán') && $invNo !== '');
    $re = $b->post('buyer/payment.php?id=' . $payId, ['_csrf' => $tg, 'result' => 'fail']);
    check('Gửi lại kết quả (Back rồi bấm lại): "Giao dịch đã được xử lý", vẫn Đã thanh toán', str_contains($b->get('buyer/orders.php?id=' . $o2)['body'], 'đã được xử lý')
        && str_contains($b->get('buyer/orders.php?id=' . $o2)['body'], 'Đã thanh toán'));
    $iv = $b->get('buyer/invoice.php?id=' . $o2);
    check('Trang hóa đơn: 200, đúng số, chỉ một mã đơn, nút In dùng file JS (không onclick), có CSS in', $iv['status'] === 200 && str_contains($iv['body'], $invNo)
        && preg_match_all('#DH\d{6}#', $iv['body'], $mm) >= 1 && count(array_unique($mm[0])) === 1 && str_contains($iv['body'], 'data-print')
        && !str_contains($iv['body'], 'onclick') && str_contains($iv['body'], 'js/order.js'));
    check('Hóa đơn: địa chỉ Buyer (bản chụp hồ sơ) không chứa thẻ thô; Buyer khác, nhà cung cấp khác: 404; nhà cung cấp của đơn: 200',
        !str_contains($iv['body'], '<script>alert') && $x8->get('buyer/invoice.php?id=' . $o2)['status'] === 404 && $gao->get('supplier/invoice.php?id=' . $o2)['status'] === 404
        && $dong->get('supplier/invoice.php?id=' . $o2)['status'] === 200);
    check('Đơn chưa có hóa đơn: trang hóa đơn 404', $b->get('buyer/invoice.php?id=' . $o1)['status'] === 404);
    $css = $b->get('assets/css/app.css')['body'];
    check('CSS có @media print ẩn thanh điều hướng, chân trang và nút', str_contains($css, '@media print') && str_contains($css, '.no-print'));
    // Từ chối kèm lý do có <script>
    $t = $b->token('buyer/cart.php');
    $b->post('buyer/cart.php', ['_csrf' => $t, 'action' => 'add', 'product_id' => '1', 'quantity' => '10']);
    $b->post('buyer/checkout.php', $checkoutData($b->get('buyer/checkout.php')['body'], 'bank_transfer'));
    $o3 = $newestOrder($b, 'buyer');
    $t1 = $dong->token('supplier/orders.php?id=' . $o3);
    $dong->post('supplier/orders.php?id=' . $o3, ['_csrf' => $t1, 'action' => 'reject', 'reason' => "Hết xe $xss8"]);
    $bo = $b->get('buyer/orders.php?id=' . $o3)['body'];
    check('Supplier từ chối kèm lý do chứa <script>: Buyer thấy dạng chữ, đơn Bị từ chối', str_contains($bo, 'Hết xe &lt;script&gt;') && !str_contains($bo, $xss8) && str_contains($bo, 'Bị từ chối'));
    $list = $dong->get('supplier/orders.php?status=history')['body'];
    check('Lịch sử bán hàng của Supplier có đơn đã hủy / bị từ chối, bảng trong .table-responsive', str_contains($list, 'supplier/orders.php?id=' . $o3) && str_contains($list, 'table-responsive'));
}

// ======================================================================
echo PHP_EOL . '14. Quản trị (Giai đoạn 9): chỉ Admin vào được, CSRF, lý do bắt buộc, khóa tài khoản chặn phiên, XSS nội dung, nhật ký' . PHP_EOL;
$adminPages = ['admin/index.php', 'admin/users.php', 'admin/suppliers.php', 'admin/suppliers.php?status=pending', 'admin/categories.php', 'admin/products.php',
    'admin/products.php?tab=seasonal', 'admin/orders.php', 'admin/orders.php?status=stuck', 'admin/payments.php', 'admin/rfqs.php', 'admin/contents.php',
    'admin/logs.php', 'admin/invoice.php?id=1'];
$guest = new Browser($base);
$notLogin = array_filter($adminPages, static fn(string $p): bool => !(($r = $guest->get($p))['status'] === 302 && str_contains($r['location'], 'auth/login.php')));
check(count($adminPages) . ' trang admin/: khách chưa đăng nhập bị chuyển tới trang đăng nhập', $notLogin === [], implode(', ', $notLogin));
if (!$write) {
    echo '  SKIP  Phần đăng nhập Admin, Buyer, Supplier chỉ chạy với --write' . PHP_EOL;
} else {
    $admB = new Browser($base);
    $t = $admB->token('auth/login.php');
    $admIn = $admB->post('auth/login.php', ['_csrf' => $t, 'email' => 'admin@vuaso.vn', 'password' => 'Vuaso@123']);
}
if ($write && ($admIn['status'] !== 302 || $dongIn['status'] !== 302)) {
    echo '  SKIP  Không đăng nhập được admin@vuaso.vn bằng mật khẩu demo (chưa import seed.sql?)' . PHP_EOL;
} elseif ($write) {
    $adm = $admB;
    $not403 = [];
    foreach (['Buyer' => $b, 'Supplier' => $dong] as $who => $br) {
        foreach ($adminPages as $p) {
            if (($st = $br->get($p)['status']) !== 403) {
                $not403[] = "$who $p ($st)";
            }
        }
    }
    check('Buyer và Supplier mở ' . count($adminPages) . ' trang admin/: đều 403', $not403 === [], implode(', ', $not403));
    $postAs = static fn(Browser $br, string $page, array $data): array => $br->post($page, ['_csrf' => $br->token($page)] + $data);
    $dongId = preg_match('#admin/users\.php\?id=(\d+)#', $adm->get('admin/users.php?q=dongduong%40vuaso.vn')['body'], $m) ? (int)$m[1] : 0;
    check('Supplier gửi POST khóa tài khoản (kèm token hợp lệ của chính mình) tới trang Admin: 403, tài khoản không bị khóa',
        $dongId > 0 && $dong->post('admin/users.php?id=' . $dongId, ['_csrf' => $dong->token('account/profile.php'), 'action' => 'lock', 'reason' => 'x'])['status'] === 403
        && $dong->get('supplier/index.php')['status'] === 200);
    $okAll = [];
    foreach ($adminPages as $p) {
        $r = $adm->get($p);
        if ($r['status'] !== 200 || preg_match('/(Fatal error|Warning|Notice|Deprecated)/', $r['body'])) {
            $okAll[] = "$p ({$r['status']})";
        }
    }
    check('Admin mở ' . count($adminPages) . ' trang admin/: đều 200, không lỗi PHP; menu có mục Thanh toán',
        $okAll === [] && str_contains($adm->get('admin/index.php')['body'], 'admin/payments.php'), implode(', ', $okAll));
    $buyerId = preg_match('#admin/users\.php\?id=(\d+)#', $adm->get('admin/users.php?q=' . rawurlencode($buyerEmail))['body'], $m) ? (int)$m[1] : 0;
    $up = 'admin/users.php?id=' . $buyerId;
    check('POST khóa tài khoản không có token CSRF: 403', $buyerId > 0 && $adm->post($up, ['action' => 'lock', 'reason' => 'x'])['status'] === 403);
    $r = $postAs($adm, $up, ['action' => 'lock', 'reason' => '   ']);
    check('Khóa không nhập lý do: báo lỗi, tài khoản vẫn hoạt động, Buyer vẫn dùng được', str_contains($flashOf($adm, $r['location']), 'Hãy nhập lý do khóa')
        && $b->get('buyer/index.php')['status'] === 200);
    $postAs($adm, $up, ['action' => 'lock', 'reason' => "Thử khóa $xss8"]);
    $after = $b->get('buyer/index.php');
    check('Khóa có lý do: phiên đang đăng nhập của Buyer bị chặn ở request kế tiếp (BR03)', $after['status'] === 302 && str_contains($after['location'], 'auth/login.php'),
        $after['status'] . ' ' . $after['location']);
    $page = $adm->get($up)['body'];
    check('Trang tài khoản hiện lý do khóa dạng chữ (không chạy thẻ script)', str_contains($page, 'Thử khóa &lt;script&gt;') && !str_contains($page, $xss8));
    $self = preg_match('#admin/users\.php\?id=(\d+)#', $adm->get('admin/users.php?q=admin%40vuaso.vn')['body'], $m) ? (int)$m[1] : 0;
    $r = $postAs($adm, 'admin/users.php?id=' . $self, ['action' => 'lock', 'reason' => 'Thử tự khóa']);
    check('Admin không tự khóa mình (kể cả gửi POST tự dựng)', str_contains($flashOf($adm, $r['location']), 'chính mình') && $adm->get('admin/index.php')['status'] === 200);
    $postAs($adm, $up, ['action' => 'unlock', 'reason' => 'Mở lại sau kiểm thử']);
    $logs = $adm->get('admin/logs.php?action=user.&user=admin%40vuaso.vn')['body'];
    check('Nhật ký lọc nhóm "user." có cả khóa và mở khóa kèm lý do', str_contains($logs, 'Khóa tài khoản') && str_contains($logs, 'Mở khóa tài khoản') && str_contains($logs, 'Mở lại sau kiểm thử'));
    $r = $postAs($adm, 'admin/contents.php', ['action' => 'save', 'id' => '0', 'section' => 'benefit', 'title' => 'Thử', 'link_url' => 'https://evil.example/', 'sort_order' => '1', 'is_active' => '1']);
    check('Nội dung có đường dẫn nút ra ngoài website: báo lỗi, không lưu', $r['status'] === 200 && str_contains($r['body'], 'đường dẫn nội bộ'));
    $title9 = "Lợi ích $rand $xss8";
    $postAs($adm, 'admin/contents.php', ['action' => 'save', 'id' => '0', 'section' => 'benefit', 'title' => $title9, 'content' => 'Nội dung <b>đậm</b>', 'icon' => 'bi-star',
        'link_url' => '', 'link_text' => '', 'sort_order' => '99', 'is_active' => '1']);
    $home9 = $guest->get('/')['body'];
    check('Khối nội dung chứa <script> hiện ở trang chủ dạng chữ', str_contains($home9, "Lợi ích $rand &lt;script&gt;") && !str_contains($home9, $xss8) && !str_contains($home9, '<b>đậm</b>'));
    $cid9 = 0;
    preg_match_all('#contents\.php\?edit=(\d+)#', $adm->get('admin/contents.php?section=benefit')['body'], $mm);
    foreach (array_unique($mm[1]) as $id9) {
        if (str_contains($adm->get('admin/contents.php?edit=' . $id9)['body'], "Lợi ích $rand")) {
            $cid9 = (int)$id9;
        }
    }
    $postAs($adm, 'admin/contents.php', ['action' => 'delete', 'id' => (string)$cid9]);
    check('Xóa khối nội dung thử: trang chủ không còn khối đó', $cid9 > 0 && !str_contains($guest->get('/')['body'], "Lợi ích $rand"));
    $r = $postAs($adm, 'admin/categories.php', ['action' => 'delete', 'id' => '1']);
    check('Xóa danh mục đang có dữ liệu bằng POST tự dựng: bị từ chối (chỉ ẩn được)', str_contains($flashOf($adm, $r['location']), 'chỉ ẩn được'));
    $r = $postAs($adm, 'admin/products.php', ['type' => 'product', 'id' => '1', 'action' => 'hide', 'reason' => '']);
    check('Ẩn nông sản không nhập lý do: báo lỗi, nông sản vẫn hiện', str_contains($flashOf($adm, $r['location']), 'Hãy nhập lý do ẩn') && $guest->get('marketplace/product.php?id=1')['status'] === 200);
    check('id không tồn tại ở trang chi tiết admin/: 404', $adm->get('admin/orders.php?id=99999999')['status'] === 404 && $adm->get('admin/users.php?id=99999999')['status'] === 404
        && $adm->get('admin/rfqs.php?id=99999999')['status'] === 404 && $adm->get('admin/suppliers.php?id=99999999')['status'] === 404);
}

// ======================================================================
echo PHP_EOL . '15. Tương tác (Giai đoạn 10): thông báo, hỏi đáp, nhắn tin, đánh giá – phân quyền, CSRF, XSS' . PHP_EOL;
$login10 = static function (string $email, string $pass = 'Vuaso@123') use ($base): ?Browser {
    $br = new Browser($base);
    $t = $br->token('auth/login.php');
    return $br->post('auth/login.php', ['_csrf' => $t, 'email' => $email, 'password' => $pass])['status'] === 302 ? $br : null;
};
$g10 = new Browser($base);
$j = $g10->get('account/notifications.php?format=json');
check('Khách hỏi số thông báo (JSON): 401 JSON, không lộ dữ liệu', $j['status'] === 401 && (json_decode($j['body'], true)['ok'] ?? null) === false);
check('Khách mở trang thông báo / tin nhắn: chuyển tới đăng nhập', ($r = $g10->get('account/notifications.php'))['status'] === 302 && str_contains($r['location'], 'auth/login.php')
    && ($r = $g10->get('account/messages.php'))['status'] === 302 && str_contains($r['location'], 'auth/login.php'));
check('GET marketplace/comment.php: 405 (GET không ghi dữ liệu)', $g10->get('marketplace/comment.php')['status'] === 405);
$wb = $login10('anphat@vuaso.vn');
$sup10 = $login10('dongduong@vuaso.vn');
$other10 = $login10('hamthuan@vuaso.vn');
$buyer2 = $login10('xanhmart@vuaso.vn');
$minh = $login10('nhaminh@vuaso.vn');
if (!$write || !$wb || !$sup10 || !$other10 || !$buyer2 || !$minh) {
    echo '  SKIP  Phần đăng nhập chỉ chạy với --write và dữ liệu seed.sql (đăng nhập được: '
        . json_encode(['anphat' => (bool)$wb, 'dongduong' => (bool)$sup10, 'hamthuan' => (bool)$other10, 'xanhmart' => (bool)$buyer2, 'nhaminh' => (bool)$minh]) . ')' . PHP_EOL;
} else {
    $xss10 = '<script>alert(10)</script>';
    $meta10 = static fn(Browser $br, string $p): string => preg_match('#<meta name="csrf-token" content="([0-9a-f]{64})">#', $br->get($p)['body'], $m) ? $m[1] : '';
    $ajax10 = static fn(string $tok): array => ['X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $tok, 'Accept: application/json'];
    $prod10 = $wb->get('marketplace/product.php?id=1')['body'];
    check('Buyer thấy ô đặt câu hỏi, không thấy ô trả lời', str_contains($prod10, 'action="' . $basePath . '/marketplace/comment.php"') && !str_contains($prod10, 'name="parent_id"'));
    check('POST câu hỏi không có token CSRF: 403', $wb->post('marketplace/comment.php', ['product_id' => '1', 'content' => 'x'])['status'] === 403);
    $qText = "Hỏi thử $rand $xss10";
    $r = $wb->post('marketplace/comment.php', ['_csrf' => $wb->token('marketplace/product.php?id=1'), 'product_id' => '1', 'content' => $qText]);
    $pub = $g10->get('marketplace/product.php?id=1')['body'];
    check('Câu hỏi chứa <script> hiện công khai dạng chữ', $r['status'] === 302 && str_contains($pub, "Hỏi thử $rand &lt;script&gt;") && !str_contains($pub, $xss10));
    $r = $wb->post('marketplace/comment.php', ['_csrf' => $wb->token('marketplace/product.php?id=1'), 'product_id' => '1', 'content' => "Hỏi liền $rand"]);
    check('Gửi câu hỏi thứ hai ngay: bị chặn (chống gửi liên tục)', str_contains($flashOf($wb, $r['location']), 'vừa gửi') && !str_contains($g10->get('marketplace/product.php?id=1')['body'], "Hỏi liền $rand"));
    $supProd = $sup10->get('marketplace/product.php?id=1')['body'];
    preg_match_all('#name="parent_id" value="(\d+)"#', $supProd, $mm);
    $qid = $mm[1] ? max(array_map('intval', $mm[1])) : 0;
    check('Nhà cung cấp chủ nông sản thấy ô trả lời', $qid > 0);
    $r = $other10->post('marketplace/comment.php', ['_csrf' => $other10->token('account/profile.php'), 'product_id' => '1', 'parent_id' => (string)$qid, 'content' => 'Trả lời hộ']);
    check('Nhà cung cấp khác gửi POST trả lời tự dựng: bị từ chối', str_contains($flashOf($other10, $r['location']), 'Chỉ nhà cung cấp của nông sản này'));
    $r = $sup10->post('marketplace/comment.php', ['_csrf' => $sup10->token('marketplace/product.php?id=1'), 'product_id' => '1', 'parent_id' => (string)$qid, 'content' => "Trả lời $rand"]);
    check('Chủ nông sản trả lời: hiện dưới câu hỏi, có nhãn Người bán', $r['status'] === 302 && str_contains($g10->get('marketplace/product.php?id=1')['body'], "Trả lời $rand"));
    $nj = json_decode($wb->get('account/notifications.php?format=json')['body'], true);
    $item = $nj['items'][0] ?? [];
    check('Chuông của người hỏi (JSON): có thông báo được trả lời, đếm chưa đọc > 0', ($nj['unread'] ?? 0) > 0 && str_contains($item['title'] ?? '', 'đã trả lời'), json_encode($nj, JSON_UNESCAPED_UNICODE));
    $tok = $meta10($wb, 'account/notifications.php');
    $o = $wb->post('account/notifications.php', ['action' => 'open', 'id' => (string)($item['id'] ?? 0)], $ajax10($tok));
    $oj = json_decode($o['body'], true);
    check('Bấm thông báo (AJAX): đánh dấu đã đọc, trả đường dẫn nội bộ tới đúng nông sản', $o['status'] === 200 && str_starts_with($oj['url'] ?? '', $basePath . '/marketplace/product.php?id=1')
        && ($oj['unread'] ?? -1) === ($nj['unread'] - 1), $o['body']);
    $o = $buyer2->post('account/notifications.php', ['action' => 'open', 'id' => (string)($item['id'] ?? 0)], $ajax10($meta10($buyer2, 'account/notifications.php')));
    check('Mở thông báo của người khác: 404 JSON', $o['status'] === 404);
    check('Đánh dấu tất cả không có token: 403', $wb->post('account/notifications.php', ['action' => 'read_all'], ['X-Requested-With: XMLHttpRequest'])['status'] === 403);

    $tok = $meta10($wb, 'account/messages.php?with=2');
    $s = $wb->post('account/messages.php', ['action' => 'send', 'with' => '2', 'content' => "Tin $rand $xss10"], $ajax10($tok));
    $sj = json_decode($s['body'], true);
    check('Buyer nhắn nhà cung cấp (AJAX): 200 JSON có id', $s['status'] === 200 && ($sj['id'] ?? 0) > 0, $s['body']);
    $mid = (int)($sj['id'] ?? 0);
    $conv = $sup10->get('account/messages.php')['body'];
    $wbId = 0;
    preg_match_all('#account/messages\.php\?with=(\d+)#', $conv, $mm);
    foreach (array_unique($mm[1]) as $cand) {
        if (str_contains($sup10->get('account/messages.php?with=' . $cand)['body'], "Tin $rand")) {
            $wbId = (int)$cand;
        }
    }
    $th = $sup10->get('account/messages.php?with=' . $wbId)['body'];
    check('Nhà cung cấp mở hội thoại: tin chứa <script> hiện dạng chữ', $wbId > 0 && str_contains($th, "Tin $rand &lt;script&gt;") && !str_contains($th, $xss10));
    check('Nhà cung cấp khác mở hội thoại của cặp này: 404 (trang và JSON)', $other10->get('account/messages.php?with=' . $wbId)['status'] === 404
        && $other10->get('account/messages.php?with=' . $wbId . '&after=0&format=json')['status'] === 404);
    check('Buyer khác mở ?with= của Buyer: 404', $buyer2->get('account/messages.php?with=' . $wbId)['status'] === 404);
    $nj = $wb->get('account/messages.php?with=2&after=' . ($mid - 1) . '&format=json');
    $items = json_decode($nj['body'], true)['items'] ?? [];
    check('Tải tin mới theo after=id: chỉ tin có id lớn hơn, nội dung trả về trong JSON (JS gán textContent)', $nj['status'] === 200 && array_column($items, 'id') === [$mid] && $items[0]['mine'] === true);
    check('Tin nhắn AJAX không có token: 403', $wb->post('account/messages.php', ['action' => 'send', 'with' => '2', 'content' => 'x'], ['X-Requested-With: XMLHttpRequest'])['status'] === 403);
    check('Admin mở trang tin nhắn: 403 (chỉ cặp Buyer – Supplier)', $adm->get('account/messages.php')['status'] === 403);

    $op = $minh->get('buyer/orders.php?id=9')['body'];
    check('Đơn hoàn thành chưa đánh giá: có form đánh giá', str_contains($op, 'name="action" value="review"'));
    check('Buyer khác mở đơn đó: 404', $buyer2->get('buyer/orders.php?id=9')['status'] === 404);
    $r = $buyer2->post('buyer/orders.php?id=9', ['_csrf' => $buyer2->token('buyer/orders.php'), 'action' => 'review', 'rating' => '1', 'comment' => 'Đánh giá hộ']);
    check('Buyer khác gửi POST đánh giá tự dựng: 404, không lưu', $r['status'] === 404);
    $r = $minh->post('buyer/orders.php?id=9', ['_csrf' => $minh->token('buyer/orders.php?id=9'), 'action' => 'review', 'rating' => '9', 'comment' => '']);
    check('Số sao 9: báo lỗi', str_contains($flashOf($minh, $r['location']), '1 đến 5 sao'));
    $r = $minh->post('buyer/orders.php?id=9', ['_csrf' => $minh->token('buyer/orders.php?id=9'), 'action' => 'review', 'rating' => '4', 'comment' => "Nhận xét $rand $xss10"]);
    $op = $flashOf($minh, $r['location']);
    check('Đánh giá 4 sao: lưu, form biến mất, nhận xét hiện dạng chữ', str_contains($op, 'Cảm ơn bạn đã đánh giá') && !str_contains($op, 'name="action" value="review"')
        && str_contains($op, "Nhận xét $rand &lt;script&gt;") && !str_contains($op, $xss10));
    $r = $minh->post('buyer/orders.php?id=9', ['_csrf' => $minh->token('buyer/orders.php?id=9'), 'action' => 'review', 'rating' => '1', 'comment' => 'Chấm lại']);
    check('Chấm lại lần hai bằng POST tự dựng: báo đã đánh giá', str_contains($flashOf($minh, $r['location']), 'chỉ đánh giá một lần'));
    $pubS = $g10->get('suppliers/view.php?slug=nong-trai-moc-chau-xanh')['body'];
    check('Hồ sơ công khai nhà cung cấp hiện nhận xét dạng chữ', str_contains($pubS, "Nhận xét $rand &lt;script&gt;") && !str_contains($pubS, $xss10));
    check('Buyer, Supplier mở admin/reviews.php: 403', $minh->get('admin/reviews.php')['status'] === 403 && $sup10->get('admin/reviews.php')['status'] === 403);
    $ar = $adm->get('admin/reviews.php')['body'];
    $rid = preg_match('#name="id" value="(\d+)">\s*<input type="hidden" name="action" value="hide">#', $ar, $m) ? (int)$m[1] : 0;
    $r = $postAs($adm, 'admin/reviews.php', ['type' => 'review', 'id' => (string)$rid, 'action' => 'hide', 'reason' => '']);
    check('Admin ẩn đánh giá không nhập lý do: báo lỗi', $rid > 0 && str_contains($flashOf($adm, $r['location']), 'Hãy nhập lý do ẩn'));
    $r = $postAs($adm, 'admin/reviews.php', ['type' => 'review', 'id' => (string)$rid, 'action' => 'hide', 'reason' => 'Thử ẩn']);
    $postAs($adm, 'admin/reviews.php', ['type' => 'review', 'id' => (string)$rid, 'action' => 'unhide', 'reason' => 'Thử hiện lại']);
    check('Admin ẩn rồi hiện lại đánh giá kèm lý do: thành công, nhật ký có cả hai', str_contains($flashOf($adm, $r['location']), 'điểm nhà cung cấp đã tính lại')
        && str_contains($adm->get('admin/logs.php?action=review.')['body'], 'Thử hiện lại'));
    $ac = $adm->get('admin/reviews.php?tab=comment&q=' . rawurlencode("Hỏi thử $rand"))['body'];
    $cid = preg_match('#name="type" value="comment"><input type="hidden" name="id" value="(\d+)">#', $ac, $m) ? (int)$m[1] : 0;
    $postAs($adm, 'admin/reviews.php?tab=comment', ['type' => 'comment', 'id' => (string)$cid, 'action' => 'delete', 'reason' => 'Dọn dữ liệu thử']);
    check('Admin xóa câu hỏi thử: câu hỏi và trả lời rời trang nông sản', $cid > 0 && !str_contains($g10->get('marketplace/product.php?id=1')['body'], "Hỏi thử $rand")
        && !str_contains($g10->get('marketplace/product.php?id=1')['body'], "Trả lời $rand"));
}

// ======================================================================
echo PHP_EOL . '16. Thống kê (Giai đoạn 11): dashboard theo vai trò, số liệu biểu đồ = bảng = ô tổng, tham số months' . PHP_EOL;
$moneyOf = static fn(string $s): int => (int)preg_replace('/\D/', '', $s);
$dash = static function (Browser $br, string $page) use ($moneyOf): array {
    $r = $br->get($page);
    $b = $r['body'];
    $json = preg_match('#<canvas[^>]*data-chart="([^"]*)"#', $b, $m) ? json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true) : null;
    preg_match_all('#<tr><th scope="row">\d{2}/\d{4}</th><td class="text-end num">([^<]*)</td>#', $b, $rows);
    return ['status' => $r['status'], 'json' => $json, 'table' => array_map($moneyOf, $rows[1]),
            'period' => preg_match('#data-stat="period-amount">([^<]*)<#', $b, $m) ? $moneyOf($m[1]) : -1,
            'total' => preg_match('#data-stat="total-amount">([^<]*)<#', $b, $m) ? $moneyOf($m[1]) : -1,
            'scripts' => preg_match_all('#<script src="[^"]*(vendor/chartjs/chart\.umd\.min\.js|js/charts\.js)[?"]#', $b), 'inline' => preg_match('#<script(?![^>]*\bsrc=)#', $b) === 1, 'body' => $b];
};
if (!$write || !isset($adm) || !$wb || !$sup10 || !$minh) {
    echo '  SKIP  Phần đăng nhập chỉ chạy với --write và dữ liệu seed.sql' . PHP_EOL;
} else {
    foreach (['Admin' => [$adm, 'admin/index.php'], 'Supplier' => [$sup10, 'supplier/index.php'], 'Buyer' => [$minh, 'buyer/index.php']] as $who => [$br, $pg]) {
        $d = $dash($br, $pg);
        $sumJson = is_array($d['json']) ? (int)round(array_sum($d['json']['series'][0]['data'])) : -2;
        check("$who: dashboard có biểu đồ (Chart.js trong assets, không CDN, không script nội tuyến), 12 tháng mặc định",
            $d['status'] === 200 && count($d['json']['labels'] ?? []) === 12 && count($d['table']) === 12 && $d['scripts'] === 2 && !$d['inline'] && !str_contains($d['body'], 'cdn.jsdelivr'));
        check("$who: tổng dữ liệu biểu đồ = tổng bảng số liệu = ô \"12 tháng\"", $sumJson === array_sum($d['table']) && $sumJson === $d['period'] && $d['period'] <= $d['total'], "$sumJson / " . array_sum($d['table']) . " / {$d['period']}");
    }
    $d24 = $dash($minh, 'buyer/index.php?months=24');
    $dBad = $dash($minh, 'buyer/index.php?months=' . rawurlencode("24' OR 1=1"));
    $d7 = $dash($minh, 'buyer/index.php?months=7');
    check('months=24 → 24 tháng; months lạ (7, chuỗi SQL) → về 12, vẫn 200', count($d24['table']) === 24 && $dBad['status'] === 200 && count($dBad['table']) === 12 && count($d7['table']) === 12);
    // Đối chiếu qua giao diện: chi tiêu từ trước tới nay = tổng các đơn "Hoàn thành" trong lịch sử mua của chính Buyer
    $hist = $minh->get('buyer/orders.php?status=history')['body'];
    preg_match_all('#<td class="text-end num">([^<]*)</td>\s*<td><span class="badge[^"]*">Hoàn thành</span>#', $hist, $hm);
    check('Buyer: "Chi tiêu từ trước tới nay" = tổng đơn Hoàn thành trong lịch sử đơn (không tính đơn hủy)', count($hm[1]) > 0 && $d24['total'] === array_sum(array_map($moneyOf, $hm[1])),
        $d24['total'] . ' / ' . array_sum(array_map($moneyOf, $hm[1])));
    $dOther = $dash($wb, 'buyer/index.php?months=24');
    check('Buyer khác thấy số của riêng mình (khác Buyer kia)', $dOther['status'] === 200 && $dOther['total'] !== $d24['total']);
    // buyer_id 3 là anphat@vuaso.vn trong seed (số khác với nhaminh)
    $dForged = $dash($minh, 'buyer/index.php?months=24&buyer_id=3&buyer=3&owner=3&supplier_id=1');
    check('Tham số id gửi lên URL bị bỏ qua: Buyer vẫn chỉ thấy số của mình', $dForged['total'] === $d24['total'] && $dForged['period'] === $d24['period']);
    check('Buyer mở dashboard Supplier / Admin: 403; Supplier mở dashboard Admin: 403',
        $minh->get('supplier/index.php')['status'] === 403 && $minh->get('admin/index.php')['status'] === 403 && $sup10->get('admin/index.php')['status'] === 403);
    $ad = $dash($adm, 'admin/index.php?months=24');
    preg_match_all('#data-status="([a-z_]+)">([^<]*)<#', $ad['body'], $sm);
    check('Admin: bảng số đơn theo trạng thái đủ 7 trạng thái', count($sm[1]) === 7 && in_array('cancelled', $sm[1], true) && in_array('rejected', $sm[1], true));
    check('Admin: giá trị toàn sàn >= giá trị của một nhà cung cấp và của một Buyer', $ad['total'] >= $dash($sup10, 'supplier/index.php')['total'] && $ad['total'] >= $d24['total']);
}

echo PHP_EOL . "Kết quả: $pass PASS, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
