<?php
/**
 * File: config/config.php
 *
 * Cấu hình mặc định của VựaSố. Không ghi thông tin máy chủ vào file này:
 * mỗi nơi chạy (XAMPP, hosting) có một file config/config.local.php riêng,
 * chỉ cần ghi những giá trị khác mặc định. Trình cài đặt (install/) tự tạo
 * file đó; cũng có thể chép config.sample.php rồi sửa.
 *
 * config.local.php không nằm trong bản nén của đồ án, nên khi tải phiên bản
 * mới lên hosting, cấu hình trên hosting không bị ghi đè.
 */
declare(strict_types=1);

$config = [
    'app' => [
        'name'        => 'VựaSố',
        'tagline'     => 'Sàn nông sản B2B',
        // production: ẩn lỗi khỏi người xem, ghi vào storage/logs/php-error.log
        // development: hiện lỗi chi tiết (chỉ dùng trên máy cá nhân)
        'env'         => 'production',
        // Để trống thì tự nhận (http://localhost/agri-b2b hoặc https://ten-mien).
        // Chỉ ghi khi website chạy sau proxy làm sai địa chỉ, ví dụ 'https://vuaso.id.vn'
        'base_url'    => '',
        // true: tự chuyển http sang https. Chỉ bật khi hosting đã cấp SSL.
        'force_https' => false,
        'timezone'    => 'Asia/Ho_Chi_Minh',
    ],

    // Mặc định khớp XAMPP: MariaDB ở 127.0.0.1, user root, mật khẩu rỗng, database agri_b2b
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'agri_b2b',
        'user' => 'root',
        'pass' => '',
    ],

    'session' => [
        'name'         => 'vuaso_sid',
        'idle_timeout' => 7200,          // giây; mục 9.2: hết hạn sau 2 giờ không hoạt động
    ],

    'security' => [
        'password_min'          => 8,    // BR01
        // Mục 9.2: sai 5 lần liên tiếp từ cùng một địa chỉ IP thì IP đó bị chặn đăng nhập vào
        // tài khoản này 15 phút. Người khác (IP khác) vẫn đăng nhập được, nên không ai khóa
        // được tài khoản của người khác chỉ bằng cách cố tình nhập sai, với điều kiện máy chủ nhận
        // đúng IP từng người (đứng sau proxy thì khai báo trusted_proxies ở dưới).
        'max_login_attempts'    => 5,
        // Sai 20 lần trong 15 phút tính trên mọi IP thì khóa cả tài khoản 15 phút (chặn dò mật khẩu
        // từ nhiều địa chỉ cùng lúc). Mỗi IP chỉ sai được 5 lần mỗi 15 phút nên một IP không đủ 20 lần.
        'account_lock_attempts' => 20,
        'lockout_minutes'       => 15,
        // Mật khẩu demo đã công bố trong tài liệu. Admin còn dùng thì bị nhắc đổi; ở chế độ
        // production, tài khoản Supplier/Buyer còn dùng mật khẩu này là tài khoản demo dùng chung
        // nên không đổi được thông tin, ảnh đại diện và mật khẩu.
        'demo_password'         => 'Vuaso@123',
        'lock_demo_accounts'    => true,
        // Website đứng sau proxy (tên miền đi qua Cloudflare, proxy của hosting): REMOTE_ADDR là địa chỉ của
        // proxy nên mọi người dùng bị coi là một IP, và việc chặn đăng nhập theo IP chặn nhầm cả người khác.
        // Khai báo proxy ở đây thì client_ip() đọc IP thật từ header. Mỗi phần tử là một địa chỉ IP, một dải
        // CIDR ('10.0.0.0/8', '2400:cb00::/32') hoặc 'cloudflare' (dải IP Cloudflare công bố).
        // Để trống: không tin header nào, đúng khi website nhận kết nối trực tiếp từ người dùng.
        // Cách kiểm tra: trang quản trị hiện địa chỉ IP máy chủ đang ghi cho bạn. Chỉ khai báo khi địa chỉ đó khác IP thật
        // của bạn; IP đúng mà vẫn thấy nhắc về header proxy thì header do mạng của bạn thêm (proxy công ty, trường học).
        'trusted_proxies'       => [],
        // Header chứa IP thật khi kết nối đến từ proxy tin cậy:
        //   'X-Forwarded-For' (mặc định): đọc từ phải sang trái, bỏ qua các proxy tin cậy; dùng được cả sau Cloudflare.
        //   'CF-Connecting-IP': chỉ chọn khi mọi proxy khai báo ở trên đều là Cloudflare (Cloudflare ghi đè header này).
        'proxy_header'          => 'X-Forwarded-For',
    ],

    // Giai đoạn 7: RFQ và báo giá (mục 8.3, 8.7). Website cài trước Giai đoạn 7 chưa có khóa này vẫn chạy với giá trị mặc định trong includes/rfq.php.
    'rfq' => [
        'max_rounds'    => 10,   // BR17: số vòng thương lượng tối đa (database chặn ở 10)
        'match_weights' => ['sp' => 25, 'sl' => 25, 'gia' => 20, 'kv' => 10, 'tg' => 10, 'dg' => 10],
    ],

    // Giai đoạn 8: tài khoản nhận chuyển khoản MÔ PHỎNG hiện cho Buyer (không phải tài khoản thật). Thiếu khóa này thì dùng mặc định trong includes/order.php.
    'payment' => [
        'transfer_account' => ['bank' => 'Ngân hàng mô phỏng VuaSo Bank', 'number' => '0000 1234 5678', 'holder' => 'CONG TY VUASO (MO PHONG)'],
    ],

    'upload' => [
        'max_bytes'   => 2 * 1024 * 1024, // mục 9.2: ảnh tối đa 2 MB
        'max_pixels'  => 25000000,        // chặn ảnh quá lớn khi giải nén (25 megapixel)
        'avatar_size' => 400,             // ảnh đại diện thu về tối đa 400 x 400 px
    ],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $override = require $local;
    if (is_array($override)) {
        $config = array_replace_recursive($config, $override);
    }
}

return $config;
