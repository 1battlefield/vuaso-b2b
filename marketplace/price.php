<?php
/**
 * File: marketplace/price.php
 * UC-X01 Tính đơn giá theo số lượng, trả JSON cho ô tính giá ở trang chi tiết nông sản.
 * GET ?id=<nông sản>&qty=<số lượng>. Chỉ đọc dữ liệu, không ghi gì nên không cần CSRF token.
 * Nông sản không hiện công khai trả 404 như trang chi tiết (trừ chủ nông sản và Admin).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    json_response(['ok' => false, 'error' => 'Chỉ nhận yêu cầu GET.'], 405);
}

$pdo = db();
$id = (int)(get_int($_GET['id'] ?? null, 4294967295) ?? 0);
$product = catalog_product_for_viewer($pdo, $id, auth_user());
if ($product === null) {
    json_response(['ok' => false, 'error' => 'Không tìm thấy nông sản.'], 404);
}

[$qty, $error] = qty_parse(is_string($_GET['qty'] ?? null) ? $_GET['qty'] : '', (string)$product['unit']);
if ($qty === null) {
    json_response(['ok' => false, 'error' => $error], 422);
}

$quote = pricing_quote($product, pricing_tiers($pdo, $id), pricing_active_surplus($pdo, $id), $qty, supplier_surplus_pool_row($pdo, $id));
json_response(pricing_quote_view($quote));
