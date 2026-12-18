<?php
/**
 * File: includes/app.php
 *
 * Hạ tầng dùng chung, viết để cùng một mã nguồn chạy được trên XAMPP
 * (http://localhost/agri-b2b/) lẫn hosting (https://ten-mien/):
 *   - đọc cấu hình, chế độ development/production
 *   - tự nhận đường dẫn gốc, tạo mọi link qua url() và asset()
 *   - nhận biết HTTPS (kể cả khi hosting đặt proxy phía trước), chuyển http sang https
 *   - header bảo mật, xử lý lỗi, trang lỗi, phiên đăng nhập
 *
 * Không dùng php_value trong .htaccess vì nhiều hosting (InfinityFree, cPanel suEXEC)
 * báo lỗi 500; mọi thiết lập PHP được đặt ở đây bằng ini_set().
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

/** Lỗi không mở được database (sai cấu hình, chưa cài đặt, sai phiên bản máy chủ). */
final class DbUnavailable extends RuntimeException {}

/** Vi phạm quy tắc nghiệp vụ; thông điệp được hiển thị cho người dùng. */
final class BizError extends RuntimeException {}

// ------------------------------------------------------------------ cấu hình, môi trường

/** Đọc cấu hình theo đường dẫn có dấu chấm, ví dụ config('db.host'). */
function config(string $key, $default = null)
{
    $value = $GLOBALS['APP_CONFIG'] ?? [];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function app_env(): string
{
    return config('app.env') === 'development' ? 'development' : 'production';
}

function is_dev(): bool
{
    return app_env() === 'development';
}

function is_cli(): bool
{
    return PHP_SAPI === 'cli';
}

/** ini_set có thể bị hosting tắt; khi đó bỏ qua thay vì làm hỏng trang. */
function ini_set_safe(string $key, string $value): void
{
    if (function_exists('ini_set')) {
        @ini_set($key, $value);
    }
}

// ------------------------------------------------------------------ đường dẫn và HTTPS

/**
 * Trình duyệt đang dùng HTTPS? Hosting miễn phí thường đặt proxy trước Apache,
 * khi đó Apache thấy http còn proxy báo giao thức thật qua X-Forwarded-Proto.
 */
function is_https(): bool
{
    $https = strtolower((string)($_SERVER['HTTPS'] ?? ''));
    if ($https !== '' && $https !== 'off') {
        return true;
    }
    if ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }
    $proto = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    if ($proto === 'https') {
        return true;
    }
    if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on') {
        return true;
    }
    return str_contains((string)($_SERVER['HTTP_CF_VISITOR'] ?? ''), '"https"');
}

/**
 * Đường dẫn gốc của website trên URL, không có dấu / ở cuối:
 * '' khi website ở gốc tên miền, '/agri-b2b' khi nằm trong thư mục con của XAMPP.
 */
function base_path(): string
{
    static $path = null;
    if ($path !== null) {
        return $path;
    }
    $configured = trim((string)config('app.base_url', ''));
    if ($configured !== '') {
        $p = parse_url($configured, PHP_URL_PATH);
        return $path = rtrim(is_string($p) ? $p : '', '/');
    }
    return $path = detect_base_path();
}

/**
 * Tự nhận đường dẫn gốc: so đường dẫn file đang chạy (SCRIPT_FILENAME) với thư mục
 * dự án, phần còn lại của SCRIPT_NAME chính là đường dẫn gốc. Cách này đúng cả khi
 * website ở gốc tên miền, trong thư mục con, hay qua Alias của Apache.
 */
function detect_base_path(): string
{
    if (is_cli()) {
        return '';
    }
    $norm = static function (string $p): string {
        return str_replace('\\', '/', $p);
    };
    $ci   = PHP_OS_FAMILY === 'Windows';
    $root = $norm((string)realpath(APP_ROOT));
    $file = $norm((string)realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')));
    $name = $norm((string)($_SERVER['SCRIPT_NAME'] ?? ''));

    if ($root !== '' && $file !== '' && $name !== '') {
        $startsWith = $ci ? stripos($file, $root . '/') === 0 : str_starts_with($file, $root . '/');
        if ($startsWith) {
            $rel = substr($file, strlen($root));                 // ví dụ /auth/login.php
            if (strlen($name) >= strlen($rel)) {
                $tail = substr($name, -strlen($rel));
                if ($ci ? strcasecmp($tail, $rel) === 0 : $tail === $rel) {
                    return rtrim(substr($name, 0, strlen($name) - strlen($rel)), '/');
                }
            }
        }
    }

    $doc = $norm((string)realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? '')));
    if ($doc !== '' && $root !== '' && ($ci ? stripos($root, $doc) === 0 : str_starts_with($root, $doc))) {
        return rtrim(substr($root, strlen($doc)), '/');
    }
    return '';
}

/** Link nội bộ: url('auth/login.php') → /agri-b2b/auth/login.php hoặc /auth/login.php */
function url(string $path = '', array $query = []): string
{
    $u = base_path() . '/' . ltrim($path, '/');
    if ($query) {
        $u .= (str_contains($u, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
    return $u;
}

/** Địa chỉ đầy đủ có tên miền (dùng khi cần link tuyệt đối). */
function absolute_url(string $path = ''): string
{
    $configured = rtrim(trim((string)config('app.base_url', '')), '/');
    if ($configured !== '' && preg_match('#^https?://#i', $configured)) {
        return $configured . '/' . ltrim($path, '/');
    }
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
        $host = 'localhost';
    }
    return (is_https() ? 'https' : 'http') . '://' . $host . url($path);
}

/** File tĩnh trong assets/, kèm ?v= theo thời điểm sửa file để trình duyệt không giữ bản cũ. */
function asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = APP_ROOT . '/assets/' . $path;
    $version = is_file($file) ? (string)filemtime($file) : APP_VERSION;
    return url('assets/' . $path) . '?v=' . $version;
}

/** Link tới file đã lưu trong dự án (ảnh tải lên, ảnh mẫu); null nếu đường dẫn không hợp lệ. */
function file_url(?string $relativePath): ?string
{
    if ($relativePath === null || $relativePath === '') {
        return null;
    }
    if (!preg_match('#^(uploads|assets)/[A-Za-z0-9_\-./]+$#', $relativePath) || str_contains($relativePath, '..')) {
        return null;
    }
    return url($relativePath);
}

/** Đường dẫn nội bộ đã có trang chưa (để không hiện link tới chức năng của giai đoạn sau). */
function app_page_exists(?string $relative): bool
{
    if ($relative === null || $relative === '' || preg_match('#^[a-z]+:|^//#i', $relative)) {
        return false;
    }
    $path = (string)parse_url($relative, PHP_URL_PATH);
    if ($path === '' || str_contains($path, '..')) {
        return false;
    }
    $full = APP_ROOT . '/' . ltrim($path, '/');
    return str_ends_with($path, '/') ? is_file($full . 'index.php') : is_file($full);
}

/** Chuyển hướng tới một trang nội bộ rồi dừng. */
function redirect(string $path, array $query = [], int $status = 302): void
{
    header('Location: ' . url($path, $query), true, $status);
    exit;
}

// ------------------------------------------------------------------ khởi động

function app_boot(): void
{
    date_default_timezone_set((string)config('app.timezone', 'Asia/Ho_Chi_Minh'));
    if (function_exists('mb_internal_encoding')) {
        mb_internal_encoding('UTF-8');
    }
    app_configure_errors();

    if (!defined('BASE_PATH')) {
        define('BASE_PATH', base_path());
        define('BASE_URL', rtrim(absolute_url(''), '/'));
    }
    if (is_cli()) {
        return;
    }
    // Bộ đệm đầu ra: header và chuyển hướng vẫn chạy được dù file bị lẫn khoảng trắng hay BOM
    ob_start();
    app_force_https();
    app_security_headers();
    app_start_session();
}

function app_configure_errors(): void
{
    error_reporting(E_ALL);
    ini_set_safe('log_errors', '1');
    $logDir = APP_ROOT . '/storage/logs';
    if (!is_dir($logDir) && is_writable(APP_ROOT . '/storage')) {
        @mkdir($logDir, 0700);
    }
    if (is_dir($logDir) && is_writable($logDir)) {
        ini_set_safe('error_log', $logDir . '/php-error.log');
    }
    ini_set_safe('display_errors', is_dev() ? '1' : '0');
    ini_set_safe('display_startup_errors', is_dev() ? '1' : '0');
    set_exception_handler('app_handle_exception');
}

function app_force_https(): void
{
    if (!config('app.force_https') || is_https()) {
        return;
    }
    $method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method !== 'GET' && $method !== 'HEAD') {
        return;                                   // không chuyển hướng POST để khỏi mất dữ liệu form
    }
    $configured = (string)config('app.base_url', '');
    $host = $configured !== '' ? (string)parse_url($configured, PHP_URL_HOST) : (string)($_SERVER['HTTP_HOST'] ?? '');
    if ($host === '' || !preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
        return;
    }
    header('Location: https://' . $host . (string)($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

/** Header bảo mật gửi bằng PHP để có hiệu lực trên mọi hosting (không phụ thuộc mod_headers). */
function app_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    // Chỉ tải script, font, ảnh từ chính website: chặn script lạ chèn vào trang (lớp chặn XSS thứ hai)
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; form-action 'self'; "
        . "frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
}

/**
 * Phiên làm việc (mục 9.2): cookie HttpOnly, SameSite=Lax, Secure khi có HTTPS,
 * chỉ gửi trong thư mục của website. File phiên lưu ở storage/sessions nếu ghi được,
 * để hosting dùng chung không xóa phiên sớm hơn 2 giờ.
 */
function app_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $idle = max(600, (int)config('session.idle_timeout', 7200));
    $dir = APP_ROOT . '/storage/sessions';
    if (!is_dir($dir) && is_writable(APP_ROOT . '/storage')) {
        @mkdir($dir, 0700);
    }
    if (is_dir($dir) && is_writable($dir)) {
        session_save_path($dir);
        ini_set_safe('session.gc_probability', '1');
        ini_set_safe('session.gc_divisor', '100');
    }
    ini_set_safe('session.gc_maxlifetime', (string)$idle);
    ini_set_safe('session.use_strict_mode', '1');
    ini_set_safe('session.use_only_cookies', '1');
    ini_set_safe('session.use_trans_sid', '0');
    session_name((string)config('session.name', 'vuaso_sid'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_path() . '/',
        'domain'   => '',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ------------------------------------------------------------------ lỗi

function app_handle_exception(Throwable $e): void
{
    error_log(sprintf('[%s] %s in %s:%d', get_class($e), $e->getMessage(), $e->getFile(), $e->getLine()));
    if (is_cli()) {
        fwrite(STDERR, (string)$e . PHP_EOL);
        exit(1);
    }
    $detail = is_dev() ? get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() : null;

    if ($e instanceof DbUnavailable) {
        $message = $e->getCode() === 2
            ? $e->getMessage()
            : 'Website chưa kết nối được cơ sở dữ liệu. Nếu đây là lần đầu đưa website lên, hãy chạy trình cài đặt; '
              . 'nếu đã cài, kiểm tra lại thông tin trong config/config.local.php.';
        if ($e->getPrevious() && is_dev()) {
            $detail = $e->getPrevious()->getMessage();
        }
        render_error_page(503, 'Chưa kết nối được cơ sở dữ liệu', $message, $detail, is_dir(APP_ROOT . '/install'));
        exit;
    }
    render_error_page(500, 'Đã có lỗi xảy ra', 'Vui lòng thử lại sau ít phút. Lỗi đã được ghi lại để quản trị viên kiểm tra.', $detail);
    exit;
}

/** Trang lỗi riêng, không truy vấn database (để vẫn hiện được khi database hỏng). */
function render_error_page(int $status, string $title, string $message, ?string $detail = null, bool $showInstallLink = false): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: text/html; charset=UTF-8');
    }
    while (ob_get_level() > 1) {
        ob_end_clean();
    }
    if (ob_get_level() === 1) {
        ob_clean();
    }
    $error = [
        'status'  => $status,
        'title'   => $title,
        'message' => $message,
        'detail'  => $detail,
        'install' => $showInstallLink,
    ];
    require APP_ROOT . '/includes/layout/error.php';
}

/** Dừng với trang lỗi theo mã HTTP. */
function abort(int $status, string $message = ''): void
{
    $titles = [
        400 => 'Yêu cầu không hợp lệ',
        403 => 'Không có quyền truy cập',
        404 => 'Không tìm thấy trang',
        405 => 'Phương thức không được hỗ trợ',
        419 => 'Biểu mẫu đã hết hạn',
        500 => 'Đã có lỗi xảy ra',
    ];
    $defaults = [
        403 => 'Bạn không có quyền xem trang này.',
        404 => 'Trang bạn tìm không tồn tại hoặc đã bị xóa.',
        405 => 'Thao tác này chỉ nhận dữ liệu gửi bằng biểu mẫu.',
        419 => 'Phiên làm việc của biểu mẫu đã hết hạn. Hãy tải lại trang rồi thử lại.',
    ];
    $httpStatus = $status === 419 ? 403 : $status;
    render_error_page($httpStatus, $titles[$status] ?? 'Lỗi', $message !== '' ? $message : ($defaults[$status] ?? ''));
    exit;
}
