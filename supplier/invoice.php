<?php
/**
 * File: supplier/invoice.php
 * Xem và in hóa đơn của một đơn (?id=<đơn>). Đơn không thuộc người đang đăng nhập hoặc chưa có hóa đơn: 404 (BR04).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_approved_supplier();
$pdo = db();
$order = order_find($pdo, ['role' => 'supplier', 'buyer_id' => 0, 'supplier_id' => (int)$me['supplier_id']], (int)query('id'));
$inv = $order !== null ? order_invoice($pdo, (int)$order['id']) : null;
if ($inv === null) {
    abort(404, 'Không tìm thấy hóa đơn của bạn.');
}
$invLines = order_lines($pdo, (int)$order['id']);
$invPay = db_row($pdo, 'SELECT * FROM payments WHERE id = ?', [(int)$inv['payment_id']]);
$backUrl = url('supplier/orders.php', ['id' => (int)$order['id']]);
require APP_ROOT . '/includes/layout/invoice.php';
