<?php
// Kiểm tra tính nhất quán của dữ liệu sau khi import database.sql + init.sql + seed.sql,
// và sau khi chạy tests/scenarios.php (các kịch bản phải giữ nguyên mọi bất biến này).
// Dùng: php tests/verify_db.php <dsn> <user> <pass>
//   XAMPP: C:\xampp\php\php.exe tests\verify_db.php "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
declare(strict_types=1);

[$script, $dsn, $user, $pass] = $argv + [null, null, null, null];
$pdo = new PDO($dsn, $user, $pass, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
]);
$pdo->exec("SET time_zone = '+07:00'");
$pdo->exec("SET NAMES utf8mb4");

$fail = 0; $pass_ = 0;
function check(string $name, bool $ok, string $detail = ''): void {
    global $fail, $pass_;
    if ($ok) { $pass_++; echo "  PASS  $name\n"; }
    else     { $fail++;  echo "  FAIL  $name $detail\n"; }
}
function q(PDO $pdo, string $sql, array $p = []): array {
    $st = $pdo->prepare($sql); $st->execute($p); return $st->fetchAll();
}
function one(PDO $pdo, string $sql, array $p = []) {
    $st = $pdo->prepare($sql); $st->execute($p); return $st->fetchColumn();
}

$ver = (string)one($pdo, "SELECT VERSION()");
echo "Server: $ver\n";

// 0. Góp ý 2.1: máy chủ phải thực thi CHECK (MySQL 8.0.16+ hoặc MariaDB 10.4+; MySQL 5.7 bỏ qua CHECK)
preg_match('/^(\d+\.\d+\.\d+)/', $ver, $m);
$isMaria = stripos($ver, 'mariadb') !== false;
check('Phiên bản được hỗ trợ: ' . ($isMaria ? 'MariaDB >= 10.4' : 'MySQL >= 8.0.16') . " (đang chạy {$m[1]})",
      version_compare($m[1], $isMaria ? '10.4.0' : '8.0.16', '>='));
$nCheck = (int)one($pdo, "SELECT COUNT(*) FROM information_schema.check_constraints WHERE constraint_schema = DATABASE()");
check('Đủ 34 ràng buộc CHECK trong database', $nCheck === 34, (string)$nCheck);

// 1. Số bảng và số dòng
$tables = q($pdo, "SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name");
check('32 bảng', count($tables) === 32, (string)count($tables));
$counts = [];
foreach ($tables as $r) { $t = $r['t']; $counts[$t] = (int)one($pdo, "SELECT COUNT(*) FROM `$t`"); }
$empty = array_keys(array_filter($counts, fn($c) => $c === 0));
check('Mọi bảng đều có dữ liệu mẫu', !$empty, implode(',', $empty));

// 2. Đăng nhập: password_verify với mật khẩu demo. Dùng tài khoản demo bepviet@vuaso.vn vì mật khẩu
//    admin@vuaso.vn được đổi khi cài trên hosting (trình cài đặt install/ bắt đặt mật khẩu mới).
$hash = one($pdo, "SELECT password_hash FROM users WHERE email = ?", ['bepviet@vuaso.vn']);
check('password_verify("Vuaso@123") cho tài khoản demo', password_verify('Vuaso@123', (string)$hash));
check('password_verify sai mật khẩu trả về false', !password_verify('sai-mat-khau', (string)$hash));
check('Tiếng Việt đọc đúng qua PDO', one($pdo, "SELECT name FROM provinces WHERE id = 26") === 'Lâm Đồng');

// 3. Đơn hàng: tổng = tổng dòng; dòng = đơn giá x số lượng
$bad = q($pdo, "SELECT o.code, o.total_amount, SUM(d.line_total) s FROM orders o JOIN order_details d ON d.order_id = o.id
                GROUP BY o.id, o.code, o.total_amount HAVING o.total_amount <> SUM(d.line_total)");
check('total_amount = SUM(line_total) cho mọi đơn', !$bad, json_encode($bad, JSON_UNESCAPED_UNICODE));
$bad = q($pdo, "SELECT id FROM order_details WHERE line_total <> ROUND(unit_price * quantity, 0)");
check('line_total = ROUND(unit_price x quantity)', !$bad, json_encode($bad));

// 4. Thuật toán giá bậc thang (BR07, mục 8.6) khớp đơn giá đã lưu cho dòng base/bulk
function unitPrice(PDO $pdo, int $productId, float $qty): array {
    $base = (float)one($pdo, "SELECT base_price FROM products WHERE id = ?", [$productId]);
    $tier = one($pdo, "SELECT unit_price FROM bulk_prices WHERE product_id = ? AND min_quantity <= ? ORDER BY min_quantity DESC LIMIT 1", [$productId, $qty]);
    return $tier === false ? [$base, 'base'] : [(float)$tier, 'bulk'];
}
$lines = q($pdo, "SELECT d.id, d.product_id, d.unit_price, d.price_type,
                         (SELECT SUM(d2.quantity) FROM order_details d2 WHERE d2.order_id = d.order_id AND d2.product_id = d.product_id) AS total_qty
                  FROM order_details d WHERE d.price_type IN ('base','bulk')");
$wrong = [];
foreach ($lines as $l) {
    [$p, $type] = unitPrice($pdo, (int)$l['product_id'], (float)$l['total_qty']);
    if ((float)$l['unit_price'] !== $p || $l['price_type'] !== $type) $wrong[] = $l['id'];
}
check('Đơn giá base/bulk đúng theo bậc của tổng số lượng nông sản trong đơn', !$wrong, implode(',', $wrong));
// ví dụ trong đề bài
$ex = [];
foreach ([80, 99, 100, 499, 500, 1000] as $qty) { $ex[$qty] = unitPrice($pdo, 1, (float)$qty)[0]; }
check('Ví dụ đề bài: 80→15000, 99→15000, 100→13500, 499→13500, 500→12000',
      $ex === [80 => 15000.0, 99 => 15000.0, 100 => 13500.0, 499 => 13500.0, 500 => 12000.0, 1000 => 12000.0], json_encode($ex));

// 5. Bậc giá hợp lệ (BR06): ngưỡng > MOQ, giá < giá niêm yết, giảm dần
$bad = q($pdo, "SELECT b.id FROM bulk_prices b JOIN products p ON p.id = b.product_id
                WHERE b.min_quantity <= p.min_order_qty OR b.unit_price >= p.base_price");
check('Bậc giá: ngưỡng > MOQ và giá < giá niêm yết', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT b1.id FROM bulk_prices b1 JOIN bulk_prices b2 ON b2.product_id = b1.product_id
                AND b2.min_quantity > b1.min_quantity AND b2.unit_price >= b1.unit_price");
check('Bậc giá giảm dần khi ngưỡng tăng', !$bad, json_encode($bad));

// 6. Dòng đơn: số lượng >= MOQ; đơn vị đếm là số nguyên (BR08)
$bad = q($pdo, "SELECT d.order_id, d.product_id, SUM(d.quantity) qty FROM order_details d JOIN products p ON p.id = d.product_id
                WHERE d.price_type <> 'quotation'
                GROUP BY d.order_id, d.product_id, p.min_order_qty HAVING SUM(d.quantity) < p.min_order_qty");
check('Tổng số lượng của mỗi nông sản trong đơn >= MOQ', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT id FROM order_details WHERE unit IN ('thung','bao','bo','trai') AND quantity <> FLOOR(quantity)");
check('Đơn vị đếm chỉ có số nguyên', !$bad, json_encode($bad));

// 7. Dư thừa (BR09-BR11): còn lại = số dư - đã bán qua đơn đã trừ kho; giá dư thừa = min(ưu đãi, bậc)
$wrong = [];
foreach (q($pdo, "SELECT d.id, d.product_id, d.unit_price, s.discount_price,
                          (SELECT SUM(d2.quantity) FROM order_details d2 WHERE d2.order_id = d.order_id AND d2.product_id = d.product_id) AS total_qty
                   FROM order_details d JOIN surplus_products s ON s.id = d.surplus_id") as $l) {
    $expect = min((float)$l['discount_price'], unitPrice($pdo, (int)$l['product_id'], (float)$l['total_qty'])[0]);
    if ((float)$l['unit_price'] !== $expect) $wrong[] = $l['id'];
}
check('Phần dư thừa = min(giá ưu đãi, giá bậc của tổng số lượng) (BR10)', !$wrong, implode(',', $wrong));
$split = (int)one($pdo, "SELECT COUNT(*) FROM (SELECT order_id, product_id FROM order_details WHERE product_id IS NOT NULL
                         GROUP BY order_id, product_id HAVING COUNT(*) = 2 AND SUM(price_type = 'surplus') = 1) x");
check('Có đơn mẫu tách dòng: phần dư thừa + phần giá bậc thang', $split >= 1, (string)$split);
// Giữ chỗ và trừ kho (BR08, BR24, BR35): bất biến mục C của Giai đoạn 8, dùng chung với tests/order_test.php
require_once __DIR__ . '/lib/invariants.php';
foreach (stock_invariants($pdo) as [$name, $bad]) {
    check($name, !$bad, json_encode($bad));
}
$res = q($pdo, "SELECT id, stock_quantity - reserved_quantity AS available FROM products WHERE id IN (8, 15) ORDER BY id");
check('Có thể đặt = tồn kho - giữ chỗ (xoài 800-230=570, hành tây 4000-1000=3000)',
      array_map(fn($r) => (float)$r['available'], $res) === [570.0, 3000.0], json_encode($res));
$bad = q($pdo, "SELECT s.id FROM surplus_products s JOIN products p ON p.id = s.product_id WHERE s.discount_price >= p.base_price");
check('Đợt dư thừa: giá ưu đãi < giá niêm yết (BR09)', !$bad, json_encode($bad));
// Góp ý ERD 1.4: số dư chưa bán của đợt chưa kết thúc không vượt số lượng có thể đặt của nông sản, nên không vượt tồn kho thực tế
$bad = q($pdo, "SELECT s.id, s.remaining_quantity, s.reserved_quantity, p.stock_quantity, p.reserved_quantity AS p_reserved
                FROM surplus_products s JOIN products p ON p.id = s.product_id
                WHERE s.is_closed = 0 AND s.end_at > NOW()
                  AND (s.remaining_quantity - s.reserved_quantity > p.stock_quantity - p.reserved_quantity
                       OR s.reserved_quantity > p.reserved_quantity OR s.remaining_quantity > p.stock_quantity)");
check('Đợt chưa kết thúc: số dư chưa bán <= có thể đặt của nông sản, số dư còn lại <= tồn kho', !$bad, json_encode($bad));
$active = (int)one($pdo, "SELECT COUNT(*) FROM surplus_products WHERE is_closed = 0 AND is_hidden = 0
                          AND start_at <= NOW() AND end_at > NOW() AND remaining_quantity > 0");
check('Có 3 đợt dư thừa đang hiệu lực tại thời điểm import', $active === 3, (string)$active);
$dup = q($pdo, "SELECT product_id FROM surplus_products WHERE is_closed = 0 AND end_at > NOW() GROUP BY product_id HAVING COUNT(*) > 1");
check('Mỗi nông sản tối đa một đợt chưa kết thúc', !$dup, json_encode($dup));

// 8. RFQ và báo giá
$bad = q($pdo, "SELECT q.id FROM quotations q
                WHERE q.current_round <> (SELECT MAX(n.round_no) FROM negotiation_histories n WHERE n.quotation_id = q.id)");
check('quotations.current_round = vòng lớn nhất', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT q.id, q.status, n.actor FROM quotations q
                JOIN negotiation_histories n ON n.quotation_id = q.id AND n.round_no = q.current_round
                WHERE (q.status = 'waiting_buyer' AND n.actor <> 'supplier')
                   OR (q.status = 'waiting_supplier' AND n.actor <> 'buyer')
                   OR (q.status = 'accepted' AND n.actor <> 'supplier')");
check('Lượt hiện hành khớp trạng thái báo giá (BR18)', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT ri.id, ri.fulfilled_quantity,
                       COALESCE(SUM(CASE WHEN q.status = 'accepted' AND n.round_no = q.current_round AND o.status <> 'cancelled'
                                         THEN qi.quantity ELSE 0 END), 0) AS acc
                FROM rfq_items ri
                LEFT JOIN quotation_items qi ON qi.rfq_item_id = ri.id
                LEFT JOIN negotiation_histories n ON n.id = qi.negotiation_id
                LEFT JOIN quotations q ON q.id = n.quotation_id
                LEFT JOIN orders o ON o.quotation_id = q.id
                GROUP BY ri.id, ri.fulfilled_quantity
                HAVING ri.fulfilled_quantity <> acc");
check('fulfilled_quantity = tổng số lượng các báo giá đã chấp nhận', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT id FROM rfqs WHERE DATE(expires_at) > needed_by");
check('Hạn nhận báo giá không sau ngày cần hàng (BR14)', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT q.id FROM quotations q LEFT JOIN rfq_suppliers rs ON rs.rfq_id = q.rfq_id AND rs.supplier_id = q.supplier_id
                WHERE rs.id IS NULL OR rs.status <> 'quoted'");
check('Chỉ Supplier được mời mới có báo giá (BR15)', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT q.id FROM quotations q JOIN rfqs r ON r.id = q.rfq_id
                WHERE r.status IN ('completed','closed','expired') AND q.status IN ('waiting_buyer','waiting_supplier')");
check('RFQ đã kết thúc không còn báo giá mở (BR21)', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT q.id FROM quotations q LEFT JOIN orders o ON o.quotation_id = q.id
                WHERE (q.status = 'accepted') <> (o.id IS NOT NULL)");
check('Báo giá được chấp nhận ⇔ có đúng một đơn (BR20)', !$bad, json_encode($bad));
// Số lượng báo giá ở mỗi vòng không vượt số lượng yêu cầu
$bad = q($pdo, "SELECT qi.id FROM quotation_items qi JOIN rfq_items ri ON ri.id = qi.rfq_item_id WHERE qi.quantity > ri.quantity");
check('Số lượng báo giá <= số lượng yêu cầu (BR16)', !$bad, json_encode($bad));

// Góp ý 2.3: các vòng liên tục 1..current_round, mỗi vòng có điều khoản, sự kiện kết thúc không thành vòng mới
$bad = q($pdo, "SELECT q.id, q.current_round, COUNT(n.round_no) AS rounds FROM quotations q JOIN negotiation_histories n ON n.quotation_id = q.id
                GROUP BY q.id, q.current_round HAVING COUNT(n.round_no) <> q.current_round");
check('Các vòng của mỗi báo giá liên tục từ 1 đến current_round, mỗi vòng một bản ghi', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT n.id, n.action, n.round_no, COUNT(qi.id) AS items FROM negotiation_histories n
                LEFT JOIN quotation_items qi ON qi.negotiation_id = n.id
                GROUP BY n.id, n.action, n.round_no HAVING (n.round_no IS NULL) <> (COUNT(qi.id) = 0)");
check('Mỗi vòng có điều khoản; sự kiện kết thúc (chấp nhận, từ chối, rút) không có điều khoản', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT q.id, q.status, COUNT(n.id) AS ends FROM quotations q
                LEFT JOIN negotiation_histories n ON n.quotation_id = q.id AND n.round_no IS NULL
                GROUP BY q.id, q.status
                HAVING COUNT(n.id) > 1
                    OR (q.status = 'accepted')  <> (COALESCE(SUM(n.action = 'accept'), 0) = 1)
                    OR (q.status = 'rejected')  <> (COALESCE(SUM(n.action = 'reject'), 0) = 1)
                    OR (q.status = 'withdrawn') <> (COALESCE(SUM(n.action = 'withdraw'), 0) = 1)");
check('Mỗi báo giá tối đa một sự kiện kết thúc, khớp trạng thái báo giá', !$bad, json_encode($bad));

// Góp ý 2.2 (quy tắc do PHP bảo đảm, đây là kiểm tra lại): dòng đơn RFQ khớp vòng được chấp nhận của chính báo giá của đơn
$bad = q($pdo, "SELECT od.id FROM order_details od JOIN orders o ON o.id = od.order_id JOIN quotations q ON q.id = o.quotation_id
                LEFT JOIN quotation_items qi ON qi.id = od.quotation_item_id
                LEFT JOIN negotiation_histories n ON n.id = qi.negotiation_id
                WHERE o.source = 'rfq' AND (qi.id IS NULL OR n.quotation_id <> o.quotation_id OR n.round_no <> q.current_round
                                            OR od.quantity <> qi.quantity OR od.unit_price <> qi.unit_price)");
check('Dòng đơn RFQ trỏ tới dòng báo giá của đúng báo giá, đúng vòng được chấp nhận, cùng số lượng và đơn giá', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT o.id, qi.id AS quotation_item_id FROM orders o JOIN quotations q ON q.id = o.quotation_id
                JOIN negotiation_histories n ON n.quotation_id = q.id AND n.round_no = q.current_round
                JOIN quotation_items qi ON qi.negotiation_id = n.id
                WHERE (SELECT COUNT(*) FROM order_details od WHERE od.order_id = o.id AND od.quotation_item_id = qi.id) <> 1");
check('Mỗi dòng điều khoản của vòng được chấp nhận có đúng một dòng đơn', !$bad, json_encode($bad));

// Góp ý ERD 1.1: vòng thương lượng và dòng báo giá cùng RFQ với báo giá (database đã chặn bằng khóa ngoại kép, đây là kiểm tra lại)
$bad = q($pdo, "SELECT n.id FROM negotiation_histories n JOIN quotations q ON q.id = n.quotation_id WHERE n.rfq_id <> q.rfq_id
                UNION ALL
                SELECT qi.id FROM quotation_items qi JOIN negotiation_histories n ON n.id = qi.negotiation_id JOIN rfq_items ri ON ri.id = qi.rfq_item_id
                WHERE qi.rfq_id <> n.rfq_id OR qi.rfq_id <> ri.rfq_id");
check('Vòng thương lượng, dòng báo giá và dòng RFQ luôn cùng một RFQ', !$bad, json_encode($bad));

// 9. Thanh toán và hóa đơn
$bad = q($pdo, "SELECT p.id FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.method <> o.payment_method");
check('Mọi lần thanh toán dùng đúng phương thức Buyer chọn khi đặt (payments.method = orders.payment_method)', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT i.id FROM invoices i JOIN payments p ON p.id = i.payment_id WHERE p.order_id <> i.order_id");
check('Hóa đơn gắn với lần thanh toán của chính đơn đó', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT o.code, o.payment_status, p.status FROM orders o
                JOIN payments p ON p.id = (SELECT MAX(p2.id) FROM payments p2 WHERE p2.order_id = o.id)
                WHERE o.payment_status <> p.status OR o.payment_method <> p.method");
check('orders.payment_status = trạng thái lần thanh toán mới nhất', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT p.id FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.amount <> o.total_amount");
check('Số tiền thanh toán = tổng đơn', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT order_id FROM payments WHERE status = 'paid' GROUP BY order_id HAVING COUNT(*) > 1");
check('Mỗi đơn tối đa một lần Đã thanh toán (BR30)', !$bad, json_encode($bad));
check('Mỗi lần thanh toán thành công (kể cả đã hoàn tiền) có đúng một hóa đơn',
      (int)one($pdo, "SELECT COUNT(*) FROM payments WHERE status IN ('paid','refunded') AND paid_at IS NOT NULL") === (int)one($pdo, "SELECT COUNT(*) FROM invoices"));
$bad = q($pdo, "SELECT i.invoice_no, i.status, o.status os FROM invoices i JOIN orders o ON o.id = i.order_id
                WHERE (o.status = 'cancelled') <> (i.status = 'voided')");
check('Hóa đơn của đơn bị hủy ở trạng thái Đã hủy, các hóa đơn khác còn hiệu lực (BR30)', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT o.code FROM orders o JOIN payments p ON p.order_id = o.id WHERE o.status = 'cancelled' AND p.status = 'paid'");
check('Đơn bị hủy không còn thanh toán ở trạng thái Đã thanh toán (BR27)', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT invoice_no FROM invoices WHERE invoice_no NOT REGEXP '^HD-[0-9]{6}-[0-9]{5}$'");
check('Số hóa đơn đúng định dạng HD-YYYYMM-00001', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT o.code FROM orders o JOIN payments p ON p.order_id = o.id
                WHERE p.method <> 'cod' AND p.status = 'paid' AND o.confirmed_at IS NOT NULL AND p.paid_at < o.confirmed_at");
check('Thanh toán trước chỉ sau khi đơn đã xác nhận (BR29)', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT code FROM orders WHERE payment_method <> 'cod' AND status IN ('shipping','completed') AND payment_status <> 'paid'");
check('Đơn trả trước chỉ đang giao/hoàn thành khi đã thanh toán (BR28)', !$bad, json_encode($bad));

// Cặp trạng thái đơn - trạng thái thanh toán hợp lệ (bảng trạng thái thống nhất, mục 7.1 tài liệu GĐ1)
$allowed = [
    'pending'   => ['unpaid'],
    'confirmed' => ['unpaid', 'processing', 'pending_verification', 'paid', 'failed'],
    'preparing' => ['unpaid', 'processing', 'pending_verification', 'paid', 'failed'],
    'shipping'  => ['unpaid', 'paid'],
    'completed' => ['paid'],
    'rejected'  => ['cancelled'],
    'cancelled' => ['cancelled', 'refunded'],
];
$bad = [];
foreach (q($pdo, "SELECT code, status, payment_method, payment_status FROM orders") as $o) {
    $ok = in_array($o['payment_status'], $allowed[$o['status']], true);
    if ($o['payment_method'] === 'cod') {
        $ok = $ok && in_array($o['payment_status'], ['unpaid', 'paid', 'cancelled'], true);
    } elseif ($o['status'] === 'shipping') {
        $ok = $ok && $o['payment_status'] === 'paid';
    }
    if (!$ok) $bad[] = $o;
}
check('Cặp trạng thái đơn - thanh toán nằm trong bảng thống nhất (mục 7.1)', !$bad, json_encode($bad));

// 10. Đơn hàng: trạng thái và mốc thời gian, tồn kho
$bad = q($pdo, "SELECT code FROM orders WHERE
   (status = 'completed' AND (confirmed_at IS NULL OR shipped_at IS NULL OR completed_at IS NULL))
OR (status IN ('rejected','cancelled') AND (cancelled_at IS NULL OR cancel_reason IS NULL OR cancelled_by IS NULL))
OR (status = 'pending' AND confirmed_at IS NOT NULL)");
check('Mốc thời gian khớp trạng thái đơn', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT o.code FROM orders o JOIN suppliers s ON s.id = o.supplier_id WHERE s.approval_status <> 'approved'");
check('Chỉ Supplier đã duyệt mới có đơn (BR02)', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT p.id FROM products p JOIN suppliers s ON s.id = p.supplier_id WHERE s.approval_status <> 'approved'");
check('Chỉ Supplier đã duyệt mới có nông sản (BR02)', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT d.id FROM order_details d JOIN orders o ON o.id = d.order_id JOIN products p ON p.id = d.product_id
                WHERE p.supplier_id <> o.supplier_id");
check('Mọi dòng của đơn thuộc cùng một Supplier (BR23)', !$bad, json_encode($bad));
$hist = q($pdo, "SELECT o.code FROM orders o WHERE o.status <> (
                   SELECT h.to_status FROM order_status_histories h WHERE h.order_id = o.id ORDER BY h.created_at DESC, h.id DESC LIMIT 1)");
check('Trạng thái cuối trong lịch sử = trạng thái đơn (BR25)', !$hist, json_encode($hist));
$bad = q($pdo, "SELECT c.id FROM products c JOIN categories k ON k.id = c.category_id WHERE k.parent_id IS NULL");
check('Nông sản gắn với danh mục cấp 2', !$bad, json_encode($bad));

// Góp ý ERD 2.1, 2.2: mỗi tài khoản một vai trò; mỗi Buyer đúng một địa chỉ mặc định
$bad = q($pdo, "SELECT u.id FROM users u
                LEFT JOIN suppliers s ON s.user_id = u.id LEFT JOIN buyers b ON b.user_id = u.id
                WHERE (s.id IS NOT NULL AND u.role_id <> 2) OR (b.id IS NOT NULL AND u.role_id <> 3)
                   OR (s.id IS NOT NULL AND b.id IS NOT NULL)
                   OR (u.role_id = 2 AND s.id IS NULL) OR (u.role_id = 3 AND b.id IS NULL)");
check('Hồ sơ khớp vai trò: Supplier có đúng hồ sơ suppliers, Buyer đúng hồ sơ buyers, không ai có cả hai', !$bad, json_encode($bad));
$bad = q($pdo, "SELECT buyer_id, SUM(is_default) d FROM buyer_addresses GROUP BY buyer_id HAVING SUM(is_default) <> 1");
check('Mỗi Buyer có địa chỉ thì có đúng một địa chỉ mặc định', !$bad, json_encode($bad));

// 11. Đánh giá (BR31, BR32)
$bad = q($pdo, "SELECT r.id FROM reviews r JOIN orders o ON o.id = r.order_id WHERE o.status <> 'completed' OR r.created_at < o.completed_at");
check('Chỉ đơn hoàn thành mới có đánh giá', !$bad, json_encode($bad));
$ratings = [];
foreach (q($pdo, "SELECT id, rating_avg, rating_count FROM suppliers ORDER BY id") as $s) { $ratings[$s['id']] = [$s['rating_avg'], (int)$s['rating_count']]; }
check('Điểm NCC 1 = 4.7 (3 đánh giá, bỏ đánh giá bị ẩn)', $ratings[1] === ['4.7', 3], json_encode($ratings[1]));
check('NCC chưa có đánh giá = 0.0', $ratings[4] === ['0.0', 0], json_encode($ratings[4]));

// 12. Thống kê mẫu (giống truy vấn dashboard sẽ dùng, chạy được với ONLY_FULL_GROUP_BY)
$rev = q($pdo, "SELECT DATE_FORMAT(completed_at, '%Y-%m') ym, SUM(total_amount) revenue, COUNT(*) n
                FROM orders WHERE status = 'completed' GROUP BY DATE_FORMAT(completed_at, '%Y-%m') ORDER BY ym");
check('Doanh thu theo tháng có từ 5 tháng dữ liệu trở lên', count($rev) >= 5, json_encode($rev));
$top = q($pdo, "SELECT d.product_name, SUM(d.quantity) qty FROM order_details d JOIN orders o ON o.id = d.order_id
                WHERE o.status = 'completed' GROUP BY d.product_name ORDER BY qty DESC LIMIT 3");
check('Truy vấn nông sản bán chạy chạy được', count($top) === 3, json_encode($top, JSON_UNESCAPED_UNICODE));

echo "\nKết quả: $pass_ PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
