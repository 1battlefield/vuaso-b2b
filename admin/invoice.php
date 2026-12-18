<?php
/**
 * File: admin/invoice.php
 * Xem và in hóa đơn của một đơn (?id=<đơn>). Đơn không tồn tại hoặc chưa có hóa đơn: 404 (BR04).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_ADMIN);
$pdo = db();
$order = order_find($pdo, ['role' => 'admin', 'buyer_id' => 0, 'supplier_id' => 0], (int)query('id'));
$inv = $order !== null ? order_invoice($pdo, (int)$order['id']) : null;
if ($inv === null) {
    abort(404, 'Không tìm thấy hóa đơn.');
}
$invLines = order_lines($pdo, (int)$order['id']);
$invPay = db_row($pdo, 'SELECT * FROM payments WHERE id = ?', [(int)$inv['payment_id']]);
$backUrl = url('admin/orders.php', ['id' => (int)$order['id']]);
require APP_ROOT . '/includes/layout/invoice.php';
