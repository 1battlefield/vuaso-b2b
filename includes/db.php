<?php
/**
 * File: includes/db.php
 *
 * Kết nối MySQL/MariaDB bằng PDO và các hàm truy vấn dùng chung.
 *   - Một kết nối duy nhất cho mỗi request, mở khi gọi db() lần đầu.
 *   - ERRMODE_EXCEPTION, tắt mô phỏng prepare: mọi giá trị đi qua prepared statement
 *     thật của máy chủ, nên không thể chèn SQL (mục 9.2).
 *   - Kiểm tra phiên bản ngay khi kết nối: cần MariaDB 10.4+ hoặc MySQL 8.0.16+
 *     vì dữ liệu dựa vào ràng buộc CHECK (quy ước từ Giai đoạn 2).
 *   - Mỗi kết nối đặt giờ Việt Nam (+07:00) và chế độ SQL nghiêm ngặt, để website
 *     chạy giống nhau trên XAMPP và trên hosting dù hosting cấu hình mặc định khác.
 *
 * Các hàm db_all, db_row, db_one, db_exec, db_insert, tx giữ đúng chữ ký của bản mẫu
 * tests/lib/nghiep_vu.php, để Giai đoạn 7 và 8 chuyển hàm nghiệp vụ sang includes/ nguyên vẹn.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

const DB_MIN_MARIADB = '10.4.0';
const DB_MIN_MYSQL   = '8.0.16';
const DB_SQL_MODE    = 'STRICT_TRANS_TABLES,ONLY_FULL_GROUP_BY,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

/**
 * Đọc chuỗi phiên bản máy chủ và so với mức tối thiểu.
 * MariaDB bản 10.x báo qua giao thức MySQL dạng "5.5.5-10.4.32-MariaDB"; phần "5.5.5-" bị bỏ đi.
 *
 * @return array{ok: bool, server: string, version: string, message: string}
 */
function db_version_check(string $raw): array
{
    $isMaria = stripos($raw, 'mariadb') !== false;
    $server = $isMaria ? 'MariaDB' : 'MySQL';
    $s = $isMaria ? (preg_replace('/^5\.5\.5-/', '', $raw) ?? $raw) : $raw;
    if (!preg_match('/(\d+)\.(\d+)\.(\d+)/', $s, $m)) {
        return ['ok' => false, 'server' => $server, 'version' => $raw,
                'message' => "Không đọc được phiên bản máy chủ cơ sở dữ liệu ($raw)."];
    }
    $version = $m[1] . '.' . $m[2] . '.' . $m[3];
    $ok = version_compare($version, $isMaria ? DB_MIN_MARIADB : DB_MIN_MYSQL, '>=');
    return [
        'ok'      => $ok,
        'server'  => $server,
        'version' => $version,
        'message' => $ok
            ? "$server $version"
            : "Máy chủ cơ sở dữ liệu đang chạy $server $version. VựaSố cần MariaDB 10.4 trở lên hoặc "
              . 'MySQL 8.0.16 trở lên, vì các bản cũ hơn bỏ qua ràng buộc CHECK nên không chặn được dữ liệu sai.',
    ];
}

/**
 * Mở kết nối mới theo cấu hình ['host','port','name','user','pass'].
 * Ném PDOException khi sai thông tin, DbUnavailable (mã 2) khi máy chủ quá cũ.
 */
function db_connect(array $c): PDO
{
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        (string)($c['host'] ?? '127.0.0.1'),
        (int)($c['port'] ?? 3306),
        (string)($c['name'] ?? '')
    );
    $pdo = new PDO($dsn, (string)($c['user'] ?? ''), (string)($c['pass'] ?? ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 10,
    ]);
    $check = db_version_check((string)$pdo->getAttribute(PDO::ATTR_SERVER_VERSION));
    if (!$check['ok']) {
        throw new DbUnavailable($check['message'], 2);
    }
    $pdo->exec("SET time_zone = '+07:00', sql_mode = '" . DB_SQL_MODE . "'");
    // MariaDB 11.6+ mặc định có thể báo 1020 thay vì trả bản mới nhất khi
    // SELECT ... FOR UPDATE chờ khóa. Giữ cách đọc có khóa như MySQL và
    // MariaDB đời trước, chỉ cho kết nối này. Vẫn xử lý 1020 trong tx().
    if ($check['server'] === 'MariaDB' && version_compare($check['version'], '11.6.0', '>=')) {
        try {
            $pdo->exec('SET SESSION innodb_snapshot_isolation = OFF');
        } catch (PDOException $e) {
            // Hosting có thể chặn thay đổi biến phiên. Không bỏ qua lỗi mất kết nối.
            if (!in_array((int)($e->errorInfo[1] ?? 0), [1193, 1227], true)) {
                throw $e;
            }
        }
    }
    return $pdo;
}

/** Kết nối dùng chung của request. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    try {
        $pdo = db_connect((array)config('db', []));
    } catch (PDOException $e) {
        error_log('[db] Không kết nối được: ' . $e->getMessage());
        throw new DbUnavailable('Không kết nối được cơ sở dữ liệu.', 1, $e);
    }
    return $pdo;
}

// ------------------------------------------------------------------ truy vấn

/**
 * Prepare + bind + execute. Tham số theo vị trí (?) hoặc theo tên (:ten).
 * Số nguyên được bind kiểu INT (dùng được cho LIMIT), null kiểu NULL, còn lại kiểu chuỗi.
 */
function db_stmt(PDO $pdo, string $sql, array $p = []): PDOStatement
{
    $st = $pdo->prepare($sql);
    $positional = $p === [] || array_keys($p) === range(0, count($p) - 1);
    foreach ($p as $k => $v) {
        $param = $positional ? (int)$k + 1 : (str_starts_with((string)$k, ':') ? (string)$k : ':' . $k);
        if (is_bool($v)) {
            $v = (int)$v;
        }
        $type = is_int($v) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $st->bindValue($param, is_float($v) ? (string)$v : $v, $type);
    }
    $st->execute();
    return $st;
}

function db_all(PDO $pdo, string $sql, array $p = []): array
{
    return db_stmt($pdo, $sql, $p)->fetchAll(PDO::FETCH_ASSOC);
}

function db_row(PDO $pdo, string $sql, array $p = []): ?array
{
    $r = db_stmt($pdo, $sql, $p)->fetch(PDO::FETCH_ASSOC);
    return $r === false ? null : $r;
}

/** Giá trị cột đầu của dòng đầu; false nếu không có dòng nào (giống PDOStatement::fetchColumn). */
function db_one(PDO $pdo, string $sql, array $p = [])
{
    return db_stmt($pdo, $sql, $p)->fetchColumn();
}

/** Chạy INSERT/UPDATE/DELETE, trả số dòng bị thay đổi. */
function db_exec(PDO $pdo, string $sql, array $p = []): int
{
    return db_stmt($pdo, $sql, $p)->rowCount();
}

function db_insert(PDO $pdo, string $sql, array $p = []): int
{
    db_stmt($pdo, $sql, $p);
    return (int)$pdo->lastInsertId();
}

const TX_RETRIES = 2;   // số lần chạy lại khi deadlock (1213) / chờ khóa quá lâu (1205)

/**
 * Chạy $fn trong transaction; lỗi thì rollback rồi ném tiếp. Khi gặp xung đột, hủy transaction còn mở,
 * nên chạy lại toàn bộ $fn (tối đa TX_RETRIES lần); vẫn lỗi thì báo "hệ thống đang bận" thay vì trang 500.
 * Vì có thể chạy lại, $fn không được để lại tác dụng ngoài database (file, biến tham chiếu) từ lần chạy trước:
 * biến &$... phải gán lại ở đầu $fn, file tạo trong $fn phải dọn ở đầu lần chạy sau.
 */
function tx(PDO $pdo, callable $fn)
{
    for ($attempt = 0; ; $attempt++) {
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (!db_is_lock_conflict($e)) {
                throw $e;
            }
            if ($attempt >= TX_RETRIES) {
                error_log('[tx] Bỏ cuộc sau ' . (TX_RETRIES + 1) . ' lần xung đột khóa: ' . $e->getMessage());
                throw new BizError('Hệ thống đang bận vì nhiều người cùng thao tác. Vui lòng thử lại sau giây lát.');
            }
            $GLOBALS['TX_LOCK_RETRIES'] = ($GLOBALS['TX_LOCK_RETRIES'] ?? 0) + 1;   // tests/order_test.php đọc số này
            usleep(random_int(20, 80) * 1000 * ($attempt + 1));   // lùi ngẫu nhiên để hai bên không đụng nhau lần nữa
        }
    }
}

/** Lỗi do xung đột khóa (1020 bản ghi đã thay đổi, 1213 deadlock, 1205 chờ khóa quá lâu): chạy lại transaction là an toàn */
function db_is_lock_conflict(Throwable $e): bool
{
    if (!$e instanceof PDOException) {
        return false;
    }
    $code = is_array($e->errorInfo) ? (int)($e->errorInfo[1] ?? 0) : 0;
    return $code === 1213 || $code === 1205 || $code === 1020;
}

/** Lỗi trùng khóa UNIQUE (mã 1062); $key để biết trùng ở khóa nào, ví dụ 'uq_users_email'. */
function db_is_duplicate(PDOException $e, ?string $key = null): bool
{
    $info = $e->errorInfo;
    $code = is_array($info) ? (int)($info[1] ?? 0) : 0;
    if ($code !== 1062) {
        return false;
    }
    return $key === null || str_contains($e->getMessage(), $key);
}
