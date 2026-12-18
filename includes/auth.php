<?php
/**
 * File: includes/auth.php
 *
 * Đăng nhập, đăng xuất, phiên làm việc và phân quyền (UC-C02, BR02, BR03, mục 9.2).
 *
 *   - Mật khẩu kiểm tra bằng password_verify(); băm lại bằng password_hash() khi PHP đổi
 *     thuật toán hoặc độ khó mặc định.
 *   - Chặn dò mật khẩu hai lớp (mục 9.2, cập nhật theo góp ý 10/12/2026):
 *       1. Theo cặp tài khoản + địa chỉ IP: sai 5 lần liên tiếp thì IP đó bị chặn đăng nhập vào
 *          tài khoản này 15 phút. Đếm từ bảng activity_logs (đã ghi IP của mỗi lần đăng nhập), nên
 *          người cố tình nhập sai chỉ tự chặn mình; chủ tài khoản ở IP khác vẫn vào được.
 *       2. Theo tài khoản: sai 20 lần trong 15 phút tính trên mọi IP thì khóa cả tài khoản 15 phút
 *          (users.login_locked_until), chặn dò mật khẩu từ nhiều địa chỉ cùng lúc. Lớp 1 giới hạn
 *          mỗi IP chỉ sai được 5 lần rồi phải chờ 15 phút, nên một IP không bao giờ đủ 20 lần trong
 *          15 phút: một người không thể khóa cả tài khoản của người khác.
 *     Hai điều trên chỉ đúng khi client_ip() trả đúng IP từng người. Website đứng sau proxy mà chưa
 *     khai báo security.trusted_proxies thì mọi người dùng chung IP của proxy (trang quản trị cảnh báo).
 *     Bộ đếm đọc lại từ activity_logs sau khi đã ghi lần sai hiện tại, nên đúng cả khi nhiều
 *     request đến cùng lúc.
 *   - Đăng nhập thành công: session_regenerate_id(true) để chống chiếm phiên.
 *   - Mỗi request đọc lại tài khoản từ database: bị khóa (BR03) hoặc đã đổi mật khẩu ở nơi
 *     khác thì phiên bị hủy ngay ở request đó; 2 giờ không hoạt động thì phiên hết hạn.
 *   - Mỗi trang gọi require_role(...) hoặc require_approved_supplier() ở dòng đầu.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

/** Hash giả để thời gian xử lý email không tồn tại gần bằng email có thật (khó dò email). */
const AUTH_DUMMY_HASH = '$2y$10$SwJV4VyKWqUuyI7HFrDxlulrQgwBdUrTvmtWyMMg1Yw6oZJrY3FwC';

/** Tài khoản kèm vai trò và hồ sơ Supplier/Buyer; null nếu không có. */
function auth_load_user(PDO $pdo, int $id): ?array
{
    return db_row(
        $pdo,
        'SELECT u.id, u.role_id, r.code AS role, u.email, u.password_hash, u.full_name, u.phone, u.avatar,
                u.status, u.lock_reason, u.last_login_at, u.created_at,
                s.id AS supplier_id, s.business_name AS supplier_name, s.approval_status, s.rejection_reason,
                b.id AS buyer_id, b.business_name AS buyer_name
         FROM users u
         JOIN roles r ON r.id = u.role_id
         LEFT JOIN suppliers s ON s.user_id = u.id
         LEFT JOIN buyers b ON b.user_id = u.id
         WHERE u.id = ?',
        [$id]
    );
}

/** Dấu vân tay của hash mật khẩu, lưu trong phiên để biết mật khẩu đã đổi ở nơi khác. */
function password_fingerprint(string $hash): string
{
    return substr(hash('sha256', $hash), 0, 32);
}

/**
 * Số lần sai liên tiếp của cặp (tài khoản, IP): đếm các lần auth.login_failed sau lần đăng nhập thành
 * công hoặc lần bị chặn gần nhất từ chính IP đó. ip_address <=> ? so sánh được cả khi IP là NULL.
 */
function auth_ip_failures(PDO $pdo, int $userId, ?string $ip): int
{
    return (int)db_one(
        $pdo,
        "SELECT COUNT(*) FROM activity_logs
         WHERE user_id = ? AND ip_address <=> ? AND action = 'auth.login_failed'
           AND id > COALESCE((SELECT MAX(id) FROM activity_logs
                              WHERE user_id = ? AND ip_address <=> ? AND action IN ('auth.login', 'auth.login_locked')), 0)",
        [$userId, $ip, $userId, $ip]
    );
}

/**
 * Số lần sai của tài khoản trên mọi IP trong $minutes phút gần nhất, chỉ tính sau lần đăng nhập thành
 * công hoặc lần khóa cả tài khoản gần nhất.
 */
function auth_account_failures(PDO $pdo, int $userId, int $minutes): int
{
    return (int)db_one(
        $pdo,
        "SELECT COUNT(*) FROM activity_logs
         WHERE user_id = ? AND action = 'auth.login_failed' AND created_at > NOW() - INTERVAL ? MINUTE
           AND id > COALESCE((SELECT MAX(id) FROM activity_logs
                              WHERE user_id = ? AND action IN ('auth.login', 'auth.account_locked')), 0)",
        [$userId, $minutes, $userId]
    );
}

/** Số giây cặp (tài khoản, IP) còn bị chặn; 0 nếu không bị chặn. */
function auth_ip_lock_seconds(PDO $pdo, int $userId, ?string $ip, int $minutes): int
{
    return (int)db_one(
        $pdo,
        "SELECT COALESCE(GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), MAX(created_at) + INTERVAL ? MINUTE)), 0)
         FROM activity_logs
         WHERE user_id = ? AND ip_address <=> ? AND action = 'auth.login_locked'
           AND created_at > NOW() - INTERVAL ? MINUTE",
        [$minutes, $userId, $ip, $minutes]
    );
}

/**
 * Kiểm tra email + mật khẩu. Không tạo phiên (việc đó do auth_login() làm).
 * @return array{ok: bool, user?: array, error?: string}
 */
function auth_attempt(PDO $pdo, string $email, string $password): array
{
    $max = max(1, (int)config('security.max_login_attempts', 5));
    $accountMax = max($max, (int)config('security.account_lock_attempts', 20));
    $minutes = max(1, (int)config('security.lockout_minutes', 15));
    $email = normalize_email($email);
    $ip = client_ip();
    $generic = 'Email hoặc mật khẩu không đúng.';
    $ipLockedMessage = static function (int $seconds) use ($max): string {
        $left = max(1, (int)ceil($seconds / 60));
        return "Bạn đã nhập sai mật khẩu $max lần liên tiếp nên tạm thời không đăng nhập được tài khoản này "
            . "từ địa chỉ mạng hiện tại. Thử lại sau $left phút.";
    };
    $accountLockedMessage = static function (int $seconds): string {
        $left = max(1, (int)ceil($seconds / 60));
        return "Tài khoản đang tạm khóa đăng nhập vì bị nhập sai mật khẩu nhiều lần từ nhiều nơi. Thử lại sau $left phút.";
    };

    $row = db_row(
        $pdo,
        'SELECT id, password_hash, status, lock_reason,
                (login_locked_until IS NOT NULL AND login_locked_until > NOW()) AS account_locked,
                GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), login_locked_until)) AS account_lock_seconds
         FROM users WHERE email = ?',
        [$email]
    );
    if ($row === null) {
        password_verify($password, AUTH_DUMMY_HASH);
        activity_log($pdo, null, 'auth.login_failed', 'user', null, 'Email không tồn tại: ' . str_limit($email, 191));
        return ['ok' => false, 'error' => $generic];
    }
    $id = (int)$row['id'];

    // Đang bị chặn (theo IP hoặc cả tài khoản): không kiểm tra mật khẩu, để không thể dò tiếp
    $ipLock = auth_ip_lock_seconds($pdo, $id, $ip, $minutes);
    if ($ipLock > 0) {
        return ['ok' => false, 'error' => $ipLockedMessage($ipLock)];
    }
    if ((int)$row['account_locked'] === 1) {
        return ['ok' => false, 'error' => $accountLockedMessage((int)$row['account_lock_seconds'])];
    }

    if (!password_verify($password, (string)$row['password_hash'])) {
        activity_log($pdo, $id, 'auth.login_failed', 'user', $id, 'Sai mật khẩu');

        // Lớp 1: cặp (tài khoản, IP) sai đủ 5 lần thì chặn IP này
        $ipLocked = auth_ip_failures($pdo, $id, $ip) >= $max;
        if ($ipLocked) {
            activity_log($pdo, $id, 'auth.login_locked', 'user', $id, "Sai mật khẩu $max lần liên tiếp từ địa chỉ này, chặn $minutes phút");
        }

        // Lớp 2: mọi IP sai đủ 20 lần trong 15 phút thì khóa cả tài khoản.
        // users.failed_login_count lưu số lần sai đó để Admin xem; khóa xong thì đếm lại từ 0.
        $recent = auth_account_failures($pdo, $id, $minutes);
        $accountLocked = $recent >= $accountMax;
        db_exec(
            $pdo,
            'UPDATE users SET failed_login_count = ?,
                    login_locked_until = IF(? = 1, NOW() + INTERVAL ? MINUTE, login_locked_until)
             WHERE id = ?',
            [$accountLocked ? 0 : min($recent, 255), $accountLocked ? 1 : 0, $minutes, $id]
        );
        if ($accountLocked) {
            activity_log($pdo, $id, 'auth.account_locked', 'user', $id, "Sai mật khẩu $accountMax lần trong $minutes phút từ nhiều địa chỉ, khóa cả tài khoản $minutes phút");
            return ['ok' => false, 'error' => $accountLockedMessage($minutes * 60)];
        }
        return ['ok' => false, 'error' => $ipLocked ? $ipLockedMessage($minutes * 60) : $generic];
    }

    // Đúng mật khẩu nhưng tài khoản bị Admin khóa (BR03)
    if ($row['status'] !== 'active') {
        activity_log($pdo, $id, 'auth.login_blocked', 'user', $id, 'Tài khoản bị khóa cố đăng nhập');
        $reason = trim((string)$row['lock_reason']);
        return ['ok' => false, 'error' => 'Tài khoản đã bị khóa' . ($reason !== '' ? ": $reason" : '') . '. Vui lòng liên hệ quản trị viên.'];
    }

    $params = [$id];
    $setHash = '';
    if (password_needs_rehash((string)$row['password_hash'], PASSWORD_DEFAULT)) {
        $setHash = ', password_hash = ?';
        array_unshift($params, password_hash($password, PASSWORD_DEFAULT));
    }
    db_exec($pdo, "UPDATE users SET failed_login_count = 0, login_locked_until = NULL, last_login_at = NOW()$setHash WHERE id = ?", $params);
    // Dòng nhật ký này cũng đặt lại bộ đếm sai của cặp (tài khoản, IP)
    activity_log($pdo, $id, 'auth.login', 'user', $id, 'Đăng nhập thành công');

    return ['ok' => true, 'user' => auth_load_user($pdo, $id)];
}

/** Tạo phiên đăng nhập mới cho $user (đã kiểm tra mật khẩu). */
function auth_login(array $user): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    $flash = $_SESSION['_flash'] ?? null;
    $_SESSION = [];
    if ($flash) {
        $_SESSION['_flash'] = $flash;
    }
    $_SESSION['uid'] = (int)$user['id'];
    $_SESSION['role'] = (string)$user['role'];
    $_SESSION['pw_fp'] = password_fingerprint((string)$user['password_hash']);
    $_SESSION['login_at'] = time();
    $_SESSION['last_activity'] = time();
    $GLOBALS['AUTH_USER'] = $user;
}

/** Hủy toàn bộ phiên và cookie phiên (mục 9.2). */
function auth_logout(): void
{
    $_SESSION = [];
    $GLOBALS['AUTH_USER'] = null;
    if (session_status() === PHP_SESSION_ACTIVE) {
        $p = session_get_cookie_params();
        if (!headers_sent()) {
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $p['path'],
                'domain'   => $p['domain'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
    }
}

/**
 * Người dùng đang đăng nhập, đọc lại từ database ở mỗi request; null nếu chưa đăng nhập.
 * Đặt $GLOBALS['AUTH_ENDED'] = 'expired' | 'locked' | 'revoked' khi phiên vừa bị hủy.
 */
function auth_user(): ?array
{
    if (array_key_exists('AUTH_USER', $GLOBALS)) {
        return $GLOBALS['AUTH_USER'];
    }
    $GLOBALS['AUTH_USER'] = null;
    $uid = $_SESSION['uid'] ?? null;
    if (!is_int($uid) || $uid <= 0) {
        return null;
    }
    $idle = max(60, (int)config('session.idle_timeout', 7200));
    if (time() - (int)($_SESSION['last_activity'] ?? 0) > $idle) {
        auth_logout();
        $GLOBALS['AUTH_ENDED'] = 'expired';
        return null;
    }
    $user = auth_load_user(db(), $uid);
    $fingerprintOk = $user !== null
        && hash_equals((string)($_SESSION['pw_fp'] ?? ''), password_fingerprint((string)$user['password_hash']));
    if ($user === null || $user['status'] !== 'active' || !$fingerprintOk) {
        auth_logout();
        $GLOBALS['AUTH_ENDED'] = ($user !== null && $user['status'] !== 'active') ? 'locked' : 'revoked';
        return null;
    }
    $_SESSION['last_activity'] = time();
    return $GLOBALS['AUTH_USER'] = $user;
}

function auth_id(): ?int
{
    $u = auth_user();
    return $u === null ? null : (int)$u['id'];
}

/** Trang mặc định sau khi đăng nhập, theo vai trò (UC-C02). */
function dashboard_path(array $user): string
{
    switch ($user['role']) {
        case ROLE_ADMIN:
            return 'admin/index.php';
        case ROLE_SUPPLIER:
            return ($user['approval_status'] ?? '') === 'approved' ? 'supplier/index.php' : 'supplier/profile.php';
        default:
            return 'buyer/index.php';
    }
}

/** Vai trò có được vào đường dẫn tương đối này không (dùng cho tham số next sau đăng nhập). */
function role_can_open(array $user, string $path): bool
{
    $first = explode('/', $path, 2)[0];
    $owners = ['admin' => ROLE_ADMIN, 'supplier' => ROLE_SUPPLIER, 'buyer' => ROLE_BUYER];
    if (!isset($owners[$first])) {
        return !in_array($first, ['auth', 'install'], true);
    }
    if ($owners[$first] !== $user['role']) {
        return false;
    }
    // Supplier chưa được duyệt chỉ vào trang hồ sơ (UC-C02)
    return $user['role'] !== ROLE_SUPPLIER || ($user['approval_status'] ?? '') === 'approved'
        || str_starts_with($path, 'supplier/profile.php');
}

/** Bắt buộc đăng nhập; chưa đăng nhập thì chuyển tới trang đăng nhập rồi quay lại trang này. */
function require_login(): array
{
    $user = auth_user();
    if ($user !== null) {
        return $user;
    }
    $query = [];
    $ended = $GLOBALS['AUTH_ENDED'] ?? null;
    if ($ended === 'expired' || $ended === 'locked' || $ended === 'revoked') {
        $query[$ended] = 1;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $next = current_app_path();
        if ($next !== null) {
            $query['next'] = $next;
        }
    }
    redirect('auth/login.php', $query);
    return [];
}

/** Bắt buộc đúng vai trò (mỗi trang trong admin/, supplier/, buyer/ gọi ở dòng đầu). */
function require_role(string ...$roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        abort(403, 'Trang này dành cho ' . implode(', ', array_map(static function (string $r): string {
            return ROLE_LABELS[$r] ?? $r;
        }, $roles)) . '.');
    }
    return $user;
}

/** Trang bán hàng của Supplier: chỉ Supplier đã được duyệt (BR02); chưa duyệt thì về trang hồ sơ. */
function require_approved_supplier(): array
{
    $user = require_role(ROLE_SUPPLIER);
    if (($user['approval_status'] ?? '') !== 'approved') {
        flash('warning', 'Hồ sơ nhà cung cấp của bạn chưa được duyệt nên chưa dùng được chức năng bán hàng.');
        redirect('supplier/profile.php');
    }
    return $user;
}

/** Tên hiển thị của tài khoản: tên doanh nghiệp nếu có, không thì họ tên. */
function display_name(array $user): string
{
    return (string)($user['supplier_name'] ?? $user['buyer_name'] ?? $user['full_name']);
}
