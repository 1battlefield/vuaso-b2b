<?php
/**
 * File: includes/activity.php
 *
 * Ghi nhật ký hoạt động vào bảng activity_logs (mục 9.1: khi đăng nhập, khi Admin thao tác,
 * khi đơn, RFQ, thanh toán đổi trạng thái). Mã hành động dạng nhom.hanh_dong, ví dụ auth.login, supplier.approve;
 * nhãn tiếng Việt nằm trong ACTIVITY_LABELS (includes/labels.php).
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

function activity_log(
    PDO $pdo,
    ?int $userId,
    string $action,
    ?string $entityType = null,
    ?int $entityId = null,
    ?string $description = null
): void {
    db_exec(
        $pdo,
        'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address, user_agent)
         VALUES (?, ?, ?, ?, ?, ?, ?)',
        [
            $userId,
            str_limit($action, 100),
            $entityType,
            $entityId,
            $description === null ? null : str_limit(clean_text($description), 500),
            client_ip(),
            client_agent(),
        ]
    );
}
