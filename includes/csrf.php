<?php
/**
 * File: includes/csrf.php
 *
 * Chống CSRF (mục 9.2): mỗi phiên có một token ngẫu nhiên 64 ký tự. Mọi form POST
 * in csrf_field(); mọi lời gọi AJAX thay đổi dữ liệu gửi token qua header X-CSRF-Token
 * (assets/js/app.js tự làm việc này). Trang xử lý POST gọi csrf_verify() trước tiên.
 * Thao tác thay đổi dữ liệu chỉ nhận POST (require_post()).
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** So token gửi lên với token của phiên bằng hash_equals (thời gian so sánh không lộ thông tin). */
function csrf_valid(?string $token = null): bool
{
    if ($token === null) {
        $posted = $_POST['_csrf'] ?? null;
        $token = is_string($posted) ? $posted : (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    }
    $expected = $_SESSION['_csrf'] ?? '';
    return is_string($expected) && $expected !== '' && $token !== '' && hash_equals($expected, $token);
}

/**
 * Gọi ở đầu mọi xử lý POST. Sai token thì dừng với trang lỗi; dữ liệu gửi lên quá lớn
 * (ảnh vượt giới hạn của máy chủ) thì báo rõ thay vì báo hết hạn biểu mẫu.
 */
function csrf_verify(): void
{
    if (request_too_large()) {
        // 8 ảnh × 2 MB có thể vượt post_max_size của hosting: PHP bỏ trống $_POST nên báo rõ thay vì lỗi CSRF khó hiểu
        flash('danger', 'Tổng dung lượng ảnh vượt giới hạn máy chủ (' . qty_vn(post_max_bytes() / 1048576) . ' MB), hãy tải ít ảnh hơn mỗi lần. Mỗi ảnh tối đa 2 MB.');
        $back = current_app_path();
        redirect($back ?? 'index.php');
    }
    if (!csrf_valid()) {
        abort(419);
    }
}

/** Trang chỉ nhận POST (ví dụ đăng xuất). */
function require_post(): void
{
    if (!is_post()) {
        header('Allow: POST');
        abort(405);
    }
    csrf_verify();
}
