<?php
/**
 * Bất biến về kho của Giai đoạn 8 (góp ý C), dùng chung cho tests/verify_db.php và tests/order_test.php
 * (order_test chạy lại sau mỗi ca đồng thời). Chỉ đọc, không phụ thuộc includes/.
 * Thiết kế giữ chỗ: products.reserved_quantity GỒM CẢ phần giá dư thừa của đơn chờ xác nhận;
 * surplus_products.reserved_quantity chỉ là phần giá dư thừa của đợt đó.
 * @return list<array{0:string,1:array}> [tên bất biến, các dòng vi phạm]
 */
declare(strict_types=1);

function stock_invariants(PDO $pdo, string $productFilter = '1 = 1'): array
{
    $q = static function (string $sql) use ($pdo): array {
        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    };
    return [
        ['0 ≤ products.reserved_quantity ≤ stock_quantity',
         $q("SELECT id, stock_quantity, reserved_quantity FROM products p WHERE ($productFilter) AND (reserved_quantity < 0 OR reserved_quantity > stock_quantity OR stock_quantity < 0)")],
        ['0 ≤ surplus_products.reserved_quantity ≤ remaining_quantity',
         $q("SELECT s.id, s.remaining_quantity, s.reserved_quantity FROM surplus_products s JOIN products p ON p.id = s.product_id
             WHERE ($productFilter) AND (s.reserved_quantity < 0 OR s.reserved_quantity > s.remaining_quantity OR s.remaining_quantity < 0)")],
        ['products.reserved_quantity = tổng số lượng các dòng đơn Chờ xác nhận (gồm cả phần giá dư thừa)',
         $q("SELECT p.id, p.reserved_quantity, COALESCE(r.q, 0) AS pending_qty FROM products p
             LEFT JOIN (SELECT d.product_id, SUM(d.quantity) q FROM order_details d JOIN orders o ON o.id = d.order_id
                        WHERE o.status = 'pending' AND d.product_id IS NOT NULL GROUP BY d.product_id) r ON r.product_id = p.id
             WHERE ($productFilter) AND ABS(p.reserved_quantity - COALESCE(r.q, 0)) > 0.001")],
        ['surplus_products.reserved_quantity = tổng phần giá dư thừa của đơn Chờ xác nhận của đợt',
         $q("SELECT s.id, s.reserved_quantity, COALESCE(r.q, 0) AS pending_qty FROM surplus_products s JOIN products p ON p.id = s.product_id
             LEFT JOIN (SELECT d.surplus_id, SUM(d.quantity) q FROM order_details d JOIN orders o ON o.id = d.order_id
                        WHERE o.status = 'pending' AND d.surplus_id IS NOT NULL GROUP BY d.surplus_id) r ON r.surplus_id = s.id
             WHERE ($productFilter) AND ABS(s.reserved_quantity - COALESCE(r.q, 0)) > 0.001")],
        ['stock_deducted = 1 ở mọi dòng của đơn Đã xác nhận/Đang chuẩn bị/Đang giao/Hoàn thành, = 0 ở đơn Chờ/Từ chối/Đã hủy',
         $q("SELECT d.id, o.code, o.status, d.stock_deducted FROM order_details d JOIN orders o ON o.id = d.order_id JOIN products p ON p.id = d.product_id
             WHERE ($productFilter) AND ((o.status IN ('confirmed','preparing','shipping','completed') AND d.stock_deducted = 0)
                OR (o.status IN ('pending','rejected','cancelled') AND d.stock_deducted = 1))")],
        // Đợt chưa kết thúc: hủy đơn đã xác nhận hoàn số dư nên còn lại = số dư − đã bán. Đợt đã kết thúc không được hoàn (A2) nên còn lại ≤ số dư − đã bán.
        ['surplus: còn lại = số dư − đã bán (đợt chưa kết thúc), ≤ (đợt đã kết thúc)',
         $q("SELECT s.id, s.surplus_quantity, s.remaining_quantity, s.is_closed, COALESCE(SUM(d.quantity), 0) sold
             FROM surplus_products s JOIN products p ON p.id = s.product_id
             LEFT JOIN order_details d ON d.surplus_id = s.id AND d.stock_deducted = 1
             WHERE ($productFilter) AND s.id <> 5
             GROUP BY s.id, s.surplus_quantity, s.remaining_quantity, s.is_closed, s.end_at
             HAVING s.remaining_quantity > s.surplus_quantity - COALESCE(SUM(d.quantity), 0) + 0.001
                 OR (s.is_closed = 0 AND s.end_at > NOW() AND ABS(s.remaining_quantity - (s.surplus_quantity - COALESCE(SUM(d.quantity), 0))) > 0.001)")],
    ];
}
