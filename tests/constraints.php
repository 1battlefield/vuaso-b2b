<?php
// Kiểm tra các ràng buộc ở tầng database (lớp bảo vệ cuối cùng, phòng khi code PHP có lỗi).
// Dùng: php tests/constraints.php <dsn> <user> <pass>   (cần dữ liệu demo của seed.sql)
// Mọi câu lệnh chạy trong transaction rồi rollback, nên dữ liệu không đổi; riêng bộ đếm AUTO_INCREMENT vẫn có thể
// nhảy số khi một câu INSERT chạy được. Không chạy trên database của website đã triển khai.
declare(strict_types=1);

[, $dsn, $user, $pass] = $argv + [null, null, null, null];
if (!$dsn) { fwrite(STDERR, "Dùng: php tests/constraints.php <dsn> <user> <pass>\n"); exit(2); }
$pdo = new PDO($dsn, (string)$user, (string)$pass, [
    PDO::ATTR_ERRMODE          => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$pdo->exec("SET time_zone = '+07:00'");

$pass_ = 0; $fail = 0;
function blocked(PDO $pdo, string $label, string $sql): void {
    global $pass_, $fail;
    $pdo->beginTransaction();
    try {
        $n = $pdo->exec($sql);
        echo "  FAIL  $label: KHÔNG bị chặn (rows=$n)\n"; $fail++;
    } catch (PDOException $e) {
        echo "  PASS  $label: bị chặn – " . mb_substr($e->getMessage(), 0, 80) . "\n"; $pass_++;
    }
    $pdo->rollBack();
}
function expect(string $label, bool $ok, string $detail = ''): void {
    global $pass_, $fail;
    if ($ok) { $pass_++; echo "  PASS  $label\n"; } else { $fail++; echo "  FAIL  $label $detail\n"; }
}

echo "Server: " . $pdo->query("SELECT VERSION()")->fetchColumn() . "\n";
if ((int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn() === 0) {
    fwrite(STDERR, "Database chưa có dữ liệu demo: import seed.sql (hoặc cài có chọn Nạp dữ liệu demo) rồi chạy lại.\n");
    exit(2);
}
// Email có sẵn lấy từ database, vì cài bằng install/ thì email Admin không còn là admin@vuaso.vn
$existingEmail = (string)$pdo->query('SELECT email FROM users ORDER BY id LIMIT 1')->fetchColumn();
blocked($pdo, 'Đánh giá 6 sao', "INSERT INTO reviews (order_id, rating) VALUES (9, 6)");
blocked($pdo, 'Tồn kho âm', "UPDATE products SET stock_quantity = -1 WHERE id = 1");
blocked($pdo, 'Xóa danh mục đang có nông sản', "DELETE FROM categories WHERE id = 8");
blocked($pdo, 'Đánh giá thứ hai cho cùng đơn', "INSERT INTO reviews (order_id, rating) VALUES (1, 4)");
blocked($pdo, "Email trùng ($existingEmail)", 'INSERT INTO users (role_id, email, password_hash, full_name) VALUES (3, ' . $pdo->quote($existingEmail) . ", 'x', 'x')");
blocked($pdo, 'Hai báo giá của cùng NCC cho một RFQ', "INSERT INTO quotations (code, rfq_id, supplier_id) VALUES ('BG999999', 1, 1)");
// Giữ chỗ (BR08, BR35): số đang giữ chỗ không vượt tồn kho
blocked($pdo, 'Giữ chỗ vượt tồn kho', "UPDATE products SET reserved_quantity = stock_quantity + 1 WHERE id = 1");
blocked($pdo, 'Giảm tồn kho xuống dưới số đang giữ chỗ (hành tây: giữ 1000 kg)', "UPDATE products SET stock_quantity = 999 WHERE id = 15");
blocked($pdo, 'Giữ chỗ số dư vượt số dư còn lại', "UPDATE surplus_products SET reserved_quantity = remaining_quantity + 1 WHERE id = 1");
// RFQ (BR20): tổng đã chốt không vượt số lượng yêu cầu
blocked($pdo, 'Số lượng đã chốt vượt số lượng yêu cầu', "UPDATE rfq_items SET fulfilled_quantity = quantity + 1 WHERE id = 1");
// Hóa đơn (BR30): mỗi đơn tối đa một hóa đơn
blocked($pdo, 'Hóa đơn thứ hai cho cùng đơn', "INSERT INTO invoices (invoice_no, order_id, payment_id, amount, seller_name, seller_address, buyer_name, buyer_address)
                                               SELECT 'HD-TEST-1', order_id, payment_id, amount, seller_name, seller_address, buyer_name, buyer_address FROM invoices WHERE id = 1");

// Góp ý ERD 1.1: khóa ngoại kép bảo đảm vòng thương lượng, dòng báo giá và dòng RFQ cùng một RFQ
blocked($pdo, 'Dòng báo giá của RFQ000001 trỏ tới dòng của RFQ khác', "INSERT INTO quotation_items (negotiation_id, rfq_id, rfq_item_id, unit_price, quantity) VALUES (1, 1, 3, 1000, 1)");
blocked($pdo, 'Dòng báo giá khai sai RFQ của vòng thương lượng', "INSERT INTO quotation_items (negotiation_id, rfq_id, rfq_item_id, unit_price, quantity) VALUES (1, 2, 3, 1000, 1)");
blocked($pdo, 'Vòng thương lượng khai RFQ khác với RFQ của báo giá', "INSERT INTO negotiation_histories (quotation_id, rfq_id, round_no, actor, action, created_by) VALUES (1, 2, 9, 'supplier', 'revise', 2)");
// Góp ý 2.3: sự kiện kết thúc không được ghi thành vòng mới; vòng đưa ra điều khoản phải có số vòng
blocked($pdo, 'Sự kiện chấp nhận mang số vòng', "INSERT INTO negotiation_histories (quotation_id, rfq_id, round_no, actor, action, created_by) VALUES (1, 1, 9, 'buyer', 'accept', 11)");
blocked($pdo, 'Vòng trả giá không có số vòng', "INSERT INTO negotiation_histories (quotation_id, rfq_id, round_no, actor, action, created_by) VALUES (1, 1, NULL, 'buyer', 'counter', 11)");
// Góp ý ERD 1.2: đơn từ giỏ không có báo giá, đơn từ RFQ bắt buộc có; dòng đơn khớp loại giá
blocked($pdo, 'Đơn từ giỏ hàng gắn báo giá', "UPDATE orders SET quotation_id = 1 WHERE id = 1");
blocked($pdo, 'Đơn từ RFQ không có báo giá', "UPDATE orders SET quotation_id = NULL WHERE source = 'rfq' LIMIT 1");
blocked($pdo, 'Dòng giá báo giá không trỏ về dòng báo giá', "UPDATE order_details SET quotation_item_id = NULL WHERE price_type = 'quotation' LIMIT 1");
blocked($pdo, 'Dòng giá dư thừa không trỏ về đợt dư thừa', "UPDATE order_details SET surplus_id = NULL WHERE price_type = 'surplus' LIMIT 1");
// Góp ý ERD 1.3: hóa đơn chỉ gắn với lần thanh toán của chính đơn đó
blocked($pdo, 'Hóa đơn của DH000017 dùng lần thanh toán của DH000016', "INSERT INTO invoices (invoice_no, order_id, payment_id, amount, seller_name, seller_address, buyer_name, buyer_address)
                                                                  SELECT 'HD-TEST-2', 17, p.id, 1000, 'x', 'x', 'x', 'x' FROM payments p WHERE p.order_id = 16 LIMIT 1");
// Góp ý ERD 2.5: mỗi lượt yêu thích đúng một đối tượng
blocked($pdo, 'Yêu thích cùng lúc nông sản và nhà cung cấp', "INSERT INTO favorites (buyer_id, product_id, supplier_id) VALUES (4, 2, 3)");
blocked($pdo, 'Yêu thích không có đối tượng', "INSERT INTO favorites (buyer_id, product_id, supplier_id) VALUES (4, NULL, NULL)");

// Câu lệnh UPDATE có điều kiện: giữ chỗ và trừ kho đúng/sai theo số lượng có thể đặt
$pdo->beginTransaction();
$reserve = $pdo->prepare("UPDATE products SET reserved_quantity = reserved_quantity + ? WHERE id = ? AND stock_quantity - reserved_quantity >= ?");
$reserve->execute([3000, 15, 3000]); $r1 = $reserve->rowCount();   // hành tây: 4000 tồn, 1000 giữ chỗ -> có thể đặt 3000
$reserve->execute([1, 15, 1]);       $r2 = $reserve->rowCount();   // đã hết
$deduct = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= ?");
$deduct->execute([300, 6, 300]);     $d1 = $deduct->rowCount();
$deduct->execute([5000, 6, 5000]);   $d2 = $deduct->rowCount();
$pdo->rollBack();
expect("Giữ chỗ có điều kiện: đặt 3000 kg rowCount=$r1, đặt thêm 1 kg rowCount=$r2 (mong đợi 1 và 0)", $r1 === 1 && $r2 === 0);
expect("Trừ kho có điều kiện: đủ hàng rowCount=$d1, thiếu hàng rowCount=$d2 (mong đợi 1 và 0)", $d1 === 1 && $d2 === 0);

echo "\nKết quả: $pass_ PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
