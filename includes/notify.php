<?php
/**
 * File: includes/notify.php
 *
 * Tạo thông báo trong bảng notifications (bảng sự kiện ở mục 8.8 tài liệu Giai đoạn 1).
 * Đường dẫn lưu dạng tương đối, ví dụ admin/suppliers.php?status=pending, rồi được
 * ghép với địa chỉ gốc khi hiển thị, nên vẫn đúng khi website chuyển từ localhost lên hosting.
 * Chuông thông báo đọc bảng này bằng AJAX ở Giai đoạn 10.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

/** Cùng chữ ký với bản mẫu tests/lib/nghiep_vu.php. */
function notify(PDO $pdo, int $userId, string $type, string $title, string $content, string $link): void
{
    db_exec(
        $pdo,
        'INSERT INTO notifications (user_id, type, title, content, link) VALUES (?, ?, ?, ?, ?)',
        [$userId, $type, str_limit($title, 200), str_limit($content, 500), str_limit($link, 255)]
    );
}

/** Gửi cùng một thông báo cho mọi Admin đang hoạt động; trả số người nhận. */
function notify_admins(PDO $pdo, string $type, string $title, string $content, string $link): int
{
    $admins = db_all(
        $pdo,
        "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
         WHERE r.code = 'admin' AND u.status = 'active' ORDER BY u.id"
    );
    foreach ($admins as $a) {
        notify($pdo, (int)$a['id'], $type, $title, $content, $link);
    }
    return count($admins);
}
