<?php
/**
 * File: includes/bootstrap.php
 *
 * Mỗi trang PHP nạp đúng một dòng ở đầu file:
 *   require __DIR__ . '/includes/bootstrap.php';        (trang ở thư mục gốc)
 *   require __DIR__ . '/../includes/bootstrap.php';     (trang trong admin/, buyer/...)
 *
 * File này nạp cấu hình, các nhóm hàm dùng chung, rồi khởi động: múi giờ,
 * chế độ báo lỗi, HTTPS, header bảo mật và phiên làm việc. Kết nối database
 * chỉ mở khi trang thật sự cần (hàm db()).
 */
declare(strict_types=1);

if (defined('APP_ROOT')) {
    return;
}

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '0.3.0');

$GLOBALS['APP_CONFIG'] = require APP_ROOT . '/config/config.php';

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/labels.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/validator.php';
require_once __DIR__ . '/activity.php';
require_once __DIR__ . '/notify.php';
require_once __DIR__ . '/upload.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/account.php';
require_once __DIR__ . '/site.php';
require_once __DIR__ . '/pricing.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/supply.php';
require_once __DIR__ . '/directory.php';
require_once __DIR__ . '/views.php';
require_once __DIR__ . '/supplier.php';
require_once __DIR__ . '/buyer.php';
require_once __DIR__ . '/rfq.php';
require_once __DIR__ . '/order.php';
require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/social.php';
require_once __DIR__ . '/stats.php';

app_boot();
