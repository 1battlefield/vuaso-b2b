<?php
/**
 * File: tests/e2e_test.php
 *
 * Giai đoạn 12 – một kịch bản đi trọn luồng qua HTTP như người dùng thật (không gọi hàm PHP, không sửa database bằng tay):
 * Buyer đăng ký → Supplier đăng ký → Admin duyệt → Supplier đăng nông sản → Buyer mua bằng giỏ → Supplier xử lý tới Hoàn thành
 * → Buyer gửi RFQ → Supplier báo giá → Buyer chấp nhận (tạo đơn) → thanh toán trực tuyến mô phỏng → Hoàn thành
 * → Buyer đánh giá hai đơn → dashboard của Supplier, Buyer, Admin ra đúng số.
 *
 * Cách dùng (chỉ trên máy phát triển, database có seed.sql; ghi thêm dữ liệu thử, import lại seed.sql sau khi chạy):
 *   php tests/e2e_test.php http://localhost/agri-b2b
 *   php tests/e2e_test.php http://localhost/agri-b2b "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
 * Có DSN thì đối chiếu thêm số trên dashboard với SUM trực tiếp từ database.
 * Admin: admin@vuaso.vn / Vuaso@123 của seed (đổi bằng biến môi trường VUASO_ADMIN_EMAIL, VUASO_ADMIN_PASS).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
if ($argc < 2 || !preg_match('#^https?://#', $argv[1])) {
    fwrite(STDERR, "Cách dùng: php tests/e2e_test.php <địa chỉ website> [dsn user pass]\n");
    exit(2);
}
$base = rtrim($argv[1], '/');
$pdo = null;
if ($argc >= 3) {
    $pdo = new PDO($argv[2], $argv[3] ?? 'root', $argv[4] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
}
$pass = 0;
$fail = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $name . ($ok || $detail === '' ? '' : "  ($detail)") . PHP_EOL;
}

/** Trình duyệt tối giản: hũ cookie riêng, không tự theo chuyển hướng */
final class E2eBrowser
{
    private string $jar;

    public function __construct(private string $base)
    {
        $this->jar = (string)tempnam(sys_get_temp_dir(), 'vuaso-e2e-');
    }

    public function __destruct()
    {
        @unlink($this->jar);
    }

    public function request(string $method, string $path, ?array $data = null): array
    {
        $url = preg_match('#^https?://#', $path) ? $path : $this->base . '/' . ltrim($path, '/');
        $ch = curl_init($url);
        $loc = '';
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_TIMEOUT => 60, CURLOPT_USERAGENT => 'VuaSo-e2e-test/1.0', CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$loc): int {
                if (stripos($line, 'Location:') === 0) {
                    $loc = trim(substr($line, 9));
                }
                return strlen($line);
            }]);
        if ($data !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        }
        $body = curl_exec($ch);
        if ($body === false) {
            throw new RuntimeException("Không gọi được $url: " . curl_error($ch));
        }
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_setopt($ch, CURLOPT_COOKIELIST, 'FLUSH');
        return ['status' => $status, 'body' => (string)$body, 'location' => $loc];
    }

    public function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    /** POST kèm token CSRF đọc từ trang $formPage (mặc định chính trang gửi tới) */
    public function submit(string $path, array $data, ?string $formPage = null): array
    {
        $html = $this->get($formPage ?? $path)['body'];
        $token = preg_match('/name="_csrf" value="([0-9a-f]{64})"/', $html, $m) ? $m[1] : '';
        return $this->request('POST', $path, ['_csrf' => $token] + $data);
    }

    /** Đi theo Location tới trang đích, trả nội dung (để đọc thông báo flash) */
    public function follow(array $r): string
    {
        if ($r['location'] === '') {
            return $r['body'];
        }
        $loc = $r['location'];
        if (str_starts_with($loc, '/')) {   // Location dạng /agri-b2b/...: ghép với scheme + host
            $loc = (string)preg_replace('#^(https?://[^/]+).*$#', '$1', $this->base) . $loc;
        }
        return $this->get($loc)['body'];
    }

    public function login(string $email, string $password): bool
    {
        return $this->submit('auth/login.php', ['email' => $email, 'password' => $password])['status'] === 302;
    }
}

$moneyOf = static fn(string $s): int => (int)preg_replace('/\D/', '', $s);
$stat = static fn(string $html, string $key): int => preg_match('#data-stat="' . $key . '">([^<]*)<#', $html, $m) ? $moneyOf($m[1]) : -1;
$idFrom = static fn(string $s, string $pattern): int => preg_match($pattern, $s, $m) ? (int)$m[1] : 0;
$tz = new DateTimeZone('+07:00');
$day = static fn(int $d): string => (new DateTime(sprintf('%+d days', $d), $tz))->format('Y-m-d');
$rand = bin2hex(random_bytes(3));
$pwd = 'E2eTest#2026';

try {
    // ------------------------------------------------------------------
    echo PHP_EOL . '1. Đăng ký Buyer và Supplier' . PHP_EOL;
    $guest = new E2eBrowser($base);
    check('Website mở được', $guest->get('index.php')['status'] === 200);
    $buyer = new E2eBrowser($base);
    $r = $buyer->submit('auth/register.php', ['role' => 'buyer', 'website' => '', 'email' => "e2e.buyer.$rand@kiemthu.vuaso.test", 'password' => $pwd,
        'password_confirmation' => $pwd, 'full_name' => 'Người Mua Thử', 'phone' => '0901234567', 'business_name' => "Bếp ăn Thử $rand",
        'business_type' => 'restaurant', 'province_id' => '1', 'address_line' => '12 Đường Thử, phường Một', 'tax_code' => ''], 'auth/register.php?role=buyer');
    check('Buyer đăng ký xong vào bảng điều khiển', $r['status'] === 302 && str_ends_with($r['location'], 'buyer/index.php'), $r['status'] . ' ' . $r['location']);
    $supplier = new E2eBrowser($base);
    $farm = "Trang trại E2E $rand";
    $r = $supplier->submit('auth/register.php', ['role' => 'supplier', 'website' => '', 'email' => "e2e.supplier.$rand@kiemthu.vuaso.test", 'password' => $pwd,
        'password_confirmation' => $pwd, 'full_name' => 'Chủ Trại Thử', 'phone' => '0398765432', 'business_name' => $farm, 'supplier_type' => 'producer',
        'province_id' => '2', 'address_line' => 'Thôn Thử, xã Một', 'tax_code' => '03' . str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT)],
        'auth/register.php?role=supplier');
    check('Supplier đăng ký xong vào trang hồ sơ (chờ duyệt)', $r['status'] === 302 && str_ends_with($r['location'], 'supplier/profile.php'), $r['location']);
    check('Supplier chờ duyệt chưa đăng nông sản được (BR02)', $supplier->get('supplier/product-edit.php')['status'] === 302);

    // ------------------------------------------------------------------
    echo PHP_EOL . '2. Admin duyệt nhà cung cấp' . PHP_EOL;
    $admin = new E2eBrowser($base);
    $adminIn = $admin->login(getenv('VUASO_ADMIN_EMAIL') ?: 'admin@vuaso.vn', getenv('VUASO_ADMIN_PASS') ?: 'Vuaso@123');
    check('Admin đăng nhập', $adminIn);
    $adminBefore = $stat($admin->get('admin/index.php')['body'], 'total-amount');
    $list = $admin->get('admin/suppliers.php?status=pending&q=' . rawurlencode($farm))['body'];
    $sid = $idFrom($list, '#admin/suppliers\.php\?id=(\d+)#');
    check('Hồ sơ mới nằm trong danh sách chờ duyệt', $sid > 0 && str_contains($list, e2e_h($farm)));
    $r = $admin->submit("admin/suppliers.php?id=$sid", ['action' => 'approve', 'reason' => '']);
    check('Admin duyệt hồ sơ', str_contains($admin->follow($r), 'Đã duyệt'));
    check('Supplier đã duyệt mở được trang bán hàng', $supplier->get('supplier/index.php')['status'] === 200);

    // ------------------------------------------------------------------
    echo PHP_EOL . '3. Supplier đăng nông sản, Marketplace hiện ngay' . PHP_EOL;
    $pname = "Nấm bào ngư E2E $rand";
    $r = $supplier->submit('supplier/product-edit.php', ['action' => 'save', 'name' => $pname, 'category_id' => '15', 'province_id' => '2', 'unit' => 'kg',
        'base_price' => '40000', 'stock_quantity' => '500', 'min_order_qty' => '10', 'harvest_date' => $day(-1), 'quality_grade' => 'standard',
        'quality_note' => '', 'farming_standard' => 'vietgap', 'description' => 'Nấm tươi thu hái trong ngày.']);
    $pid = $idFrom($r['location'], '#[?&]id=(\d+)#');
    check('Lưu nông sản thành công', $r['status'] === 302 && $pid > 0, $r['status'] . ' ' . $r['location'] . ' ' . (preg_match('#invalid-feedback">([^<]*)#', $r['body'], $m) ? $m[1] : ''));
    $pp = $guest->get("marketplace/product.php?id=$pid");
    check('Khách xem được nông sản trên Marketplace', $pp['status'] === 200 && str_contains($pp['body'], e2e_h($pname)) && str_contains($pp['body'], '40.000'));

    // ------------------------------------------------------------------
    echo PHP_EOL . '4. Buyer mua bằng giỏ hàng, Supplier xử lý tới Hoàn thành (COD)' . PHP_EOL;
    $r = $buyer->submit('buyer/addresses.php', ['action' => 'save', 'label' => 'Kho chính', 'receiver_name' => 'Người Nhận Thử', 'receiver_phone' => '0901234567',
        'province_id' => '1', 'address_line' => '12 Đường Thử, phường Một']);
    $addr = $idFrom($buyer->get('buyer/addresses.php')['body'], '#buyer/addresses\.php\?edit=(\d+)#');
    check('Buyer thêm địa chỉ nhận hàng', $addr > 0);
    $r = $buyer->submit('buyer/cart.php', ['action' => 'add', 'product_id' => (string)$pid, 'quantity' => '50'], "marketplace/product.php?id=$pid");
    check('Thêm 50 kg vào giỏ', str_contains($buyer->get('buyer/cart.php')['body'], e2e_h($pname)));
    $co = $buyer->get('buyer/checkout.php')['body'];
    $data = ['_csrf' => preg_match('/name="_csrf" value="([0-9a-f]{64})"/', $co, $m) ? $m[1] : '',
        'form_key' => preg_match('/name="form_key" value="([0-9a-f]{16})"/', $co, $m) ? $m[1] : '', 'payment_method' => 'cod',
        'address_id' => (string)$addr];
    preg_match_all('/name="seen\[(\d+)\]" value="([^"]+)"/', $co, $mm, PREG_SET_ORDER);
    foreach ($mm as $x) {
        $data['seen'][$x[1]] = $x[2];
    }
    $r = $buyer->request('POST', 'buyer/checkout.php', $data);
    $o1 = $idFrom($buyer->get('buyer/orders.php')['body'], '#buyer/orders\.php\?id=(\d+)#');
    check('Đặt hàng: tạo đơn chờ xác nhận, tổng 50 × 40.000 = 2.000.000 đ', $r['status'] === 302 && $o1 > 0
        && str_contains($buyer->get("buyer/orders.php?id=$o1")['body'], '2.000.000 đ'), $r['status'] . ' ' . $r['location']);
    foreach (['confirm' => [], 'prepare' => [], 'ship' => [], 'complete' => ['cash_collected' => '1']] as $act => $extra) {
        $supplier->submit("supplier/orders.php?id=$o1", ['action' => $act] + $extra);
    }
    check('Supplier xác nhận → chuẩn bị → giao → hoàn thành (đã thu COD)', str_contains($buyer->get("buyer/orders.php?id=$o1")['body'], 'Hoàn thành'));

    // ------------------------------------------------------------------
    echo PHP_EOL . '5. RFQ → báo giá → chấp nhận tạo đơn → thanh toán trực tuyến → Hoàn thành' . PHP_EOL;
    $r = $buyer->submit('buyer/rfq-create.php', ['action' => 'send', 'send_mode' => 'open', 'title' => "Cần nấm cho bếp $rand", 'needed_by' => $day(7),
        'expires_at' => (new DateTime('+3 days', $tz))->format('Y-m-d\TH:i'), 'address_id' => (string)$addr, 'note' => '',
        'items' => [['category_id' => '15', 'product_name' => 'Nấm bào ngư', 'quantity' => '100', 'unit' => 'kg', 'target_price' => '',
                     'required_quality' => 'any', 'required_farming_standard' => 'any', 'specification' => '']]]);
    $rfq = $idFrom($r['location'], '#[?&]id=(\d+)#');
    check('Buyer gửi RFQ mở theo danh mục', $r['status'] === 302 && $rfq > 0, $r['status'] . ' ' . $r['location']);
    $sr = $supplier->get("supplier/rfqs.php?id=$rfq");
    $item = $idFrom($sr['body'], '#name="lines\[(\d+)\]\[qty\]"#');
    check('Nhà cung cấp có nông sản đúng danh mục được mời, thấy form báo giá', $sr['status'] === 200 && $item > 0);
    $r = $supplier->submit("supplier/rfqs.php?id=$rfq", ['action' => 'quote', 'lines' => [$item => ['qty' => '100', 'price' => '36000', 'product_id' => (string)$pid]],
        'delivery_date' => $day(5), 'message' => 'Giao trong 5 ngày']);
    $qid = $idFrom($r['location'], '#supplier/quotations\.php\?id=(\d+)#');
    check('Supplier gửi báo giá 100 kg × 36.000 đ', $qid > 0, $r['status'] . ' ' . $r['location']);
    $bq = $buyer->get("buyer/quotations.php?id=$qid")['body'];
    check('Buyer thấy báo giá, tổng 3.600.000 đ', str_contains($bq, '3.600.000 đ'));
    $accept = ['round' => '1', 'address_id' => (string)$addr, 'payment_method' => 'online'];
    $buyer->submit("buyer/quotations.php?id=$qid", ['action' => 'review'] + $accept);
    $r = $buyer->submit("buyer/quotations.php?id=$qid", ['action' => 'accept'] + $accept);
    $o2 = $idFrom($buyer->get('buyer/orders.php')['body'], '#buyer/orders\.php\?id=(\d+)#');
    $op = $buyer->get("buyer/orders.php?id=$o2")['body'];
    check('Chấp nhận báo giá tạo đơn Đã xác nhận 3.600.000 đ', $o2 > 0 && $o2 !== $o1 && str_contains($op, 'Đã xác nhận') && str_contains($op, '3.600.000 đ'));
    $go = $buyer->submit("buyer/orders.php?id=$o2", ['action' => 'pay_online']);
    $pay = $idFrom($go['location'], '#buyer/payment\.php\?id=(\d+)#');
    $r = $buyer->submit("buyer/payment.php?id=$pay", ['result' => 'success']);
    $op = $buyer->get("buyer/orders.php?id=$o2")['body'];
    check('Thanh toán trực tuyến mô phỏng thành công, có hóa đơn', $pay > 0 && str_contains($op, 'Đã thanh toán') && str_contains($op, 'HD-'));
    foreach (['prepare', 'ship', 'complete'] as $act) {
        $supplier->submit("supplier/orders.php?id=$o2", ['action' => $act]);
    }
    check('Đơn RFQ đi tới Hoàn thành', str_contains($buyer->get("buyer/orders.php?id=$o2")['body'], 'Hoàn thành'));

    // ------------------------------------------------------------------
    echo PHP_EOL . '6. Đánh giá' . PHP_EOL;
    $buyer->submit("buyer/orders.php?id=$o1", ['action' => 'review', 'rating' => '5', 'comment' => 'Nấm tươi, giao đúng giờ.']);
    $buyer->submit("buyer/orders.php?id=$o2", ['action' => 'review', 'rating' => '4', 'comment' => 'Đóng gói tốt.']);
    $slug = preg_match('#suppliers/view\.php\?slug=([a-z0-9-]+)#', $guest->get("marketplace/product.php?id=$pid")['body'], $m) ? $m[1] : '';
    $pub = $guest->get('suppliers/view.php?slug=' . $slug)['body'];
    check('Hồ sơ công khai: 2 đánh giá, điểm trung bình 4,5', $slug !== '' && str_contains($pub, '4,5') && str_contains($pub, '2 đánh giá'));
    $r = $buyer->submit("buyer/orders.php?id=$o1", ['action' => 'review', 'rating' => '1', 'comment' => 'Chấm lại']);
    check('Chấm lại đơn đã đánh giá: bị từ chối, điểm không đổi', str_contains($guest->get('suppliers/view.php?slug=' . $slug)['body'], '4,5'));

    // ------------------------------------------------------------------
    echo PHP_EOL . '7. Dashboard ra đúng số (chỉ đơn Hoàn thành, BR34)' . PHP_EOL;
    $expect = 2000000 + 3600000;
    $sd = $supplier->get('supplier/index.php')['body'];
    check('Supplier: doanh thu từ trước tới nay = 2.000.000 + 3.600.000 = 5.600.000 đ', $stat($sd, 'total-amount') === $expect, (string)$stat($sd, 'total-amount'));
    check('Supplier: doanh thu 12 tháng (gồm tháng này) = 5.600.000 đ', $stat($sd, 'period-amount') === $expect);
    check('Supplier: sản lượng đã bán 150 kg', str_contains($sd, 'data-stat="quantity">150 kg<'));
    $bd = $buyer->get('buyer/index.php')['body'];
    check('Buyer: chi tiêu từ trước tới nay = 5.600.000 đ', $stat($bd, 'total-amount') === $expect, (string)$stat($bd, 'total-amount'));
    $ad = $admin->get('admin/index.php')['body'];
    check('Admin: giá trị toàn sàn tăng đúng 5.600.000 đ', $stat($ad, 'total-amount') - $adminBefore === $expect, $stat($ad, 'total-amount') . ' - ' . $adminBefore);
    if ($pdo !== null) {
        $sumS = (int)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status = 'completed' AND supplier_id = " . $sid)->fetchColumn();
        $sumA = (int)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status = 'completed'")->fetchColumn();
        check('Đối chiếu database: số của Supplier, Admin trên dashboard = SUM trực tiếp', $sumS === $stat($sd, 'total-amount') && $sumA === $stat($ad, 'total-amount'), "$sumS / $sumA");
    }
} catch (Throwable $e) {
    check('Không có lỗi ngoài dự kiến', false, get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
}

/** Thoát HTML giống e() của website để tìm chữ trong trang */
function e2e_h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

echo PHP_EOL . "Kết quả: $pass PASS, $fail FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
