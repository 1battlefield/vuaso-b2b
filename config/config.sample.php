<?php
/**
 * File: config/config.sample.php  (file mẫu)
 *
 * Trình cài đặt install/ tạo config.local.php tự động. Nếu muốn tự tạo:
 *   1. Chép file này thành config/config.local.php (cùng thư mục).
 *   2. Sửa các giá trị bên dưới. Chỉ cần giữ những dòng khác mặc định
 *      trong config/config.php.
 *
 * Thông tin database trên hosting lấy ở trang quản lý MySQL của hosting.
 * InfinityFree: MySQL Hostname dạng sqlXXX.infinityfree.com (không phải localhost),
 * tên database và user bắt đầu bằng if0_.
 */
return [
    'app' => [
        'env'         => 'production',   // XAMPP: đổi thành 'development' để thấy lỗi chi tiết
        'base_url'    => '',             // để trống là tự nhận địa chỉ
        'force_https' => false,          // đổi thành true sau khi hosting đã bật SSL
    ],
    'db' => [
        'host' => 'sql123.infinityfree.com',   // XAMPP: '127.0.0.1'
        'port' => 3306,
        'name' => 'if0_12345678_agri_b2b',     // XAMPP: 'agri_b2b'
        'user' => 'if0_12345678',              // XAMPP: 'root'
        'pass' => 'mat-khau-database',         // XAMPP: ''
    ],
    // Chỉ thêm phần này khi dòng IP trên trang quản trị khác IP thật của bạn, tức website đứng sau proxy
    // (xem config.php, mục security). IP đúng mà trang vẫn nhắc về header proxy thì không thêm:
    // 'security' => [
    //     'trusted_proxies' => ['cloudflare'],     // tên miền đi qua Cloudflare
    //     // 'trusted_proxies' => ['127.0.0.1'],   // proxy của hosting chạy trên cùng máy
    // ],
    // Giai đoạn 7: chỉ thêm khi muốn đổi số vòng thương lượng hoặc trọng số gợi ý (mặc định ở config.php):
    // 'payment' => ['transfer_account' => ['bank' => 'Ngân hàng mô phỏng VuaSo Bank', 'number' => '0000 1234 5678', 'holder' => 'CONG TY VUASO (MO PHONG)']],
    // 'rfq' => ['max_rounds' => 10, 'match_weights' => ['sp' => 25, 'sl' => 25, 'gia' => 20, 'kv' => 10, 'tg' => 10, 'dg' => 10]],
];
