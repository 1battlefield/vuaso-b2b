<?php
/**
 * Bản mẫu các hàm nghiệp vụ cốt lõi của VựaSố, dùng cho tests/scenarios.php.
 *
 * Đây là "đặc tả chạy được" của các quy tắc trong tài liệu Giai đoạn 1:
 * giữ chỗ tồn kho (BR08, BR24, BR35), tách giá dư thừa (BR10), quyền hủy đơn
 * (mục 7.1, BR26, BR27), thanh toán và hóa đơn (BR28–BR30), RFQ nhiều dòng
 * nhiều nhà cung cấp (BR16–BR22), RFQ hết hạn (UC-X05) và chấm điểm gợi ý (mục 8.7).
 * Ở Giai đoạn 7 và 8, các hàm này được chuyển vào includes/ (pricing.php,
 * orders.php, rfq.php, payments.php) và gọi từ các trang PHP.
 *
 * Quy ước khóa dòng (tránh deadlock): rfqs → quotations → rfq_items → orders
 * → products → surplus_products. Mọi hàm đều khóa theo đúng thứ tự này và
 * khóa nhiều dòng cùng bảng theo id tăng dần.
 */
declare(strict_types=1);

final class BizError extends RuntimeException {}

const MAX_ROUNDS = 10;          // BR17: số vòng thương lượng tối đa (config)
const QTY_EPS    = 0.0001;

// ---------------------------------------------------------------- tiện ích DB
function db_all(PDO $pdo, string $sql, array $p = []): array { $st = $pdo->prepare($sql); $st->execute($p); return $st->fetchAll(PDO::FETCH_ASSOC); }
function db_row(PDO $pdo, string $sql, array $p = []): ?array { $st = $pdo->prepare($sql); $st->execute($p); $r = $st->fetch(PDO::FETCH_ASSOC); return $r === false ? null : $r; }
function db_one(PDO $pdo, string $sql, array $p = []) { $st = $pdo->prepare($sql); $st->execute($p); return $st->fetchColumn(); }
function db_exec(PDO $pdo, string $sql, array $p = []): int { $st = $pdo->prepare($sql); $st->execute($p); return $st->rowCount(); }
function db_insert(PDO $pdo, string $sql, array $p = []): int { db_exec($pdo, $sql, $p); return (int)$pdo->lastInsertId(); }

/** Chạy $fn trong transaction; lỗi thì rollback rồi ném tiếp. */
function tx(PDO $pdo, callable $fn) {
    $pdo->beginTransaction();
    try { $r = $fn(); $pdo->commit(); return $r; }
    catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function money(float $v): string { return number_format($v, 0, ',', '.') . ' đ'; }
function qty_text(float $v, string $unit = 'kg'): string { return rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',') . ' ' . $unit; }
function line_total(float $price, float $qty): float { return round($price * $qty, 0); }
function temp_code(): string { return 'TMP' . bin2hex(random_bytes(6)); }

/** Mã tăng dần theo id: DH000019, RFQ000005, BG000007 */
function assign_code(PDO $pdo, string $table, string $prefix, int $id): string {
    $code = $prefix . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
    db_exec($pdo, "UPDATE `$table` SET code = ? WHERE id = ?", [$code, $id]);
    return $code;
}

function notify(PDO $pdo, int $userId, string $type, string $title, string $content, string $link): void {
    db_exec($pdo, "INSERT INTO notifications (user_id, type, title, content, link) VALUES (?, ?, ?, ?, ?)",
            [$userId, $type, $title, $content, $link]);
}

// ---------------------------------------------------------- giá (mục 8.6)
/** P_b(q): đơn giá của bậc có ngưỡng lớn nhất không vượt q, không có thì giá niêm yết. */
function tier_price(PDO $pdo, int $productId, float $q): array {
    $tier = db_one($pdo, "SELECT unit_price FROM bulk_prices WHERE product_id = ? AND min_quantity <= ? ORDER BY min_quantity DESC LIMIT 1", [$productId, $q]);
    if ($tier !== false) return [(float)$tier, 'bulk'];
    return [(float)db_one($pdo, "SELECT base_price FROM products WHERE id = ?", [$productId]), 'base'];
}

/** Đợt dư thừa đang hiệu lực (trạng thái suy ra từ thời gian, cờ kết thúc sớm, cờ ẩn). */
function active_surplus(PDO $pdo, int $productId, bool $lock = false): ?array {
    return db_row($pdo, "SELECT * FROM surplus_products
                         WHERE product_id = ? AND is_closed = 0 AND is_hidden = 0 AND start_at <= NOW() AND end_at > NOW()
                         ORDER BY id LIMIT 1" . ($lock ? ' FOR UPDATE' : ''), [$productId]);
}

/**
 * Đợt dư thừa chưa kết thúc (sắp diễn ra hoặc đang hiệu lực, kể cả đang bị ẩn) của nông sản.
 * Phần số dư chưa bán (remaining - reserved) được dành riêng cho đợt: đơn RFQ và việc Supplier giảm tồn kho
 * không được lấn vào phần này, nhờ đó số dư không bao giờ vượt tồn kho thực tế (BR09, BR35).
 * Cột sellable = 1 khi đợt đang bán được (đã tới giờ bắt đầu và không bị ẩn).
 */
function surplus_pool_row(PDO $pdo, int $productId, bool $lock = false): ?array {
    return db_row($pdo, "SELECT s.*, (s.start_at <= NOW() AND s.is_hidden = 0) AS sellable FROM surplus_products s
                         WHERE s.product_id = ? AND s.is_closed = 0 AND s.end_at > NOW() ORDER BY s.id LIMIT 1" . ($lock ? ' FOR UPDATE' : ''), [$productId]);
}
function surplus_pool(?array $row): float {
    return $row ? max(0.0, (float)$row['remaining_quantity'] - (float)$row['reserved_quantity']) : 0.0;
}

/** Số lượng có thể đặt của nông sản = tồn kho - đang giữ chỗ. */
function product_available(array $p): float { return (float)$p['stock_quantity'] - (float)$p['reserved_quantity']; }

/** Số dư có thể đặt của đợt = min(số dư còn lại - số dư giữ chỗ, có thể đặt của nông sản). */
function surplus_available(?array $s, array $p): float {
    if (!$s) return 0.0;
    return max(0.0, min((float)$s['remaining_quantity'] - (float)$s['reserved_quantity'], product_available($p)));
}

/**
 * BR10 – tách dòng: q_dt = min(q, số dư có thể đặt) hưởng min(P_dt, P_b(q));
 * phần còn lại tính P_b(q). Bậc giá luôn tính theo TỔNG số lượng q.
 * Trả về 1 hoặc 2 dòng: [qty, unit_price, price_type, surplus_id].
 */
function price_lines(PDO $pdo, array $p, ?array $s, float $q): array {
    [$pb, $type] = tier_price($pdo, (int)$p['id'], $q);
    $qs = round(min($q, surplus_available($s, $p)), 2);
    $lines = [];
    if ($qs > 0) $lines[] = [$qs, min((float)$s['discount_price'], $pb), 'surplus', (int)$s['id']];
    if ($q - $qs > QTY_EPS) $lines[] = [round($q - $qs, 2), $pb, $type, null];
    return $lines;
}

/** Xem trước giá trong giỏ (không khóa, không giữ chỗ). */
function preview_price(PDO $pdo, int $productId, float $q): array {
    $p = db_row($pdo, "SELECT * FROM products WHERE id = ?", [$productId]);
    $lines = price_lines($pdo, $p, active_surplus($pdo, $productId), $q);
    $total = array_sum(array_map(fn($l) => line_total($l[1], $l[0]), $lines));
    return ['lines' => $lines, 'total' => $total];
}

// --------------------------------------------------- đặt hàng (UC-B05, BR08)
/** Hook chỉ dùng trong kiểm thử đồng thời: dừng sau khi khóa để tiến trình khác phải chờ. */
$GLOBALS['TEST_PAUSE_AFTER_LOCK_MS'] = 0;

/**
 * Đặt hàng từ giỏ. $items = [product_id => số lượng]. Giỏ có nhiều nhà cung cấp thì tách đơn.
 * Mỗi nông sản: khóa dòng (FOR UPDATE), kiểm tra MOQ và số lượng có thể đặt, tách giá,
 * rồi giữ chỗ bằng UPDATE có điều kiện. Trả về danh sách id đơn đã tạo.
 */
function place_order(PDO $pdo, int $buyerId, int $addressId, string $method, array $items, ?string $note = null): array {
    if (!in_array($method, ['cod', 'bank_transfer', 'online'], true)) throw new BizError('Phương thức thanh toán không hợp lệ');
    ksort($items);
    return tx($pdo, function () use ($pdo, $buyerId, $addressId, $method, $items, $note) {
        $buyer = db_row($pdo, "SELECT b.*, u.id AS user_id, u.status AS user_status FROM buyers b JOIN users u ON u.id = b.user_id WHERE b.id = ?", [$buyerId]);
        if (!$buyer || $buyer['user_status'] !== 'active') throw new BizError('Tài khoản Buyer không hoạt động');
        $addr = db_row($pdo, "SELECT * FROM buyer_addresses WHERE id = ? AND buyer_id = ?", [$addressId, $buyerId]);
        if (!$addr) throw new BizError('Địa chỉ nhận hàng không thuộc Buyer này');   // BR04

        $groups = [];
        foreach ($items as $pid => $q) {
            $q = round((float)$q, 2);
            $p = db_row($pdo, "SELECT p.*, s.approval_status, u.status AS supplier_user_status
                               FROM products p JOIN suppliers s ON s.id = p.supplier_id JOIN users u ON u.id = s.user_id
                               WHERE p.id = ? FOR UPDATE", [$pid]);
            if (!$p || $p['status'] !== 'active' || $p['is_hidden'] || $p['approval_status'] !== 'approved' || $p['supplier_user_status'] !== 'active') {
                throw new BizError("Nông sản #$pid không còn được bán");
            }
            if ($GLOBALS['TEST_PAUSE_AFTER_LOCK_MS'] > 0) usleep($GLOBALS['TEST_PAUSE_AFTER_LOCK_MS'] * 1000);
            if (in_array($p['unit'], ['thung', 'bao', 'bo', 'trai'], true) && $q != floor($q)) throw new BizError("{$p['name']}: đơn vị đếm chỉ nhận số nguyên");
            if ($q < (float)$p['min_order_qty'] - QTY_EPS) throw new BizError("{$p['name']}: tối thiểu " . qty_text((float)$p['min_order_qty'], $p['unit']));
            // Đợt đang bán: phần dư được dùng trước (tách giá). Đợt sắp diễn ra hoặc bị ẩn: phần dư được dành riêng, không bán giá thường.
            $poolRow = surplus_pool_row($pdo, (int)$pid, true);
            $sellable = $poolRow && (int)$poolRow['sellable'] === 1;
            $avail = product_available($p) - ($sellable ? 0.0 : surplus_pool($poolRow));
            if ($q > $avail + QTY_EPS) throw new BizError("{$p['name']}: chỉ còn có thể đặt " . qty_text(max(0.0, $avail), $p['unit']));
            $s = $sellable ? $poolRow : null;
            $groups[(int)$p['supplier_id']][] = ['p' => $p, 'q' => $q, 'lines' => price_lines($pdo, $p, $s, $q)];
        }

        $orderIds = [];
        foreach ($groups as $supplierId => $rows) {
            $total = 0.0;
            foreach ($rows as $r) foreach ($r['lines'] as $l) $total += line_total($l[1], $l[0]);
            $orderId = db_insert($pdo, "INSERT INTO orders (code, buyer_id, supplier_id, source, status, payment_method, payment_status,
                                          receiver_name, receiver_phone, delivery_province_id, delivery_address_line, total_amount, buyer_note)
                                        VALUES (?, ?, ?, 'cart', 'pending', ?, 'unpaid', ?, ?, ?, ?, ?, ?)",
                [temp_code(), $buyerId, $supplierId, $method, $addr['receiver_name'], $addr['receiver_phone'],
                 $addr['province_id'], $addr['address_line'], $total, $note]);
            $code = assign_code($pdo, 'orders', 'DH', $orderId);
            foreach ($rows as $r) {
                $p = $r['p'];
                foreach ($r['lines'] as [$lq, $lp, $ltype, $lsid]) {
                    db_exec($pdo, "INSERT INTO order_details (order_id, product_id, category_id, surplus_id, product_name, unit, quantity, unit_price, price_type, line_total)
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                        [$orderId, $p['id'], $p['category_id'], $lsid, $p['name'], $p['unit'], $lq, $lp, $ltype, line_total($lp, $lq)]);
                    if ($lsid !== null) {
                        $ok = db_exec($pdo, "UPDATE surplus_products SET reserved_quantity = reserved_quantity + ?
                                             WHERE id = ? AND remaining_quantity - reserved_quantity >= ?", [$lq, $lsid, $lq]);
                        if ($ok !== 1) throw new BizError("{$p['name']}: số dư ưu đãi vừa thay đổi, vui lòng xem lại giỏ");
                    }
                }
                // Giữ chỗ: câu lệnh có điều kiện là lớp chặn cuối cùng, kể cả khi có hai request cùng lúc
                $ok = db_exec($pdo, "UPDATE products SET reserved_quantity = reserved_quantity + ?
                                     WHERE id = ? AND stock_quantity - reserved_quantity >= ?", [$r['q'], $p['id'], $r['q']]);
                if ($ok !== 1) throw new BizError("{$p['name']}: không đủ số lượng có thể đặt");
            }
            db_exec($pdo, "INSERT INTO payments (order_id, method, amount, status) VALUES (?, ?, ?, 'unpaid')", [$orderId, $method, $total]);
            db_exec($pdo, "INSERT INTO order_status_histories (order_id, from_status, to_status, changed_by, note) VALUES (?, NULL, 'pending', ?, 'Đặt hàng từ giỏ')",
                    [$orderId, $buyer['user_id']]);
            $supUser = (int)db_one($pdo, "SELECT user_id FROM suppliers WHERE id = ?", [$supplierId]);
            notify($pdo, $supUser, 'order_new', "Đơn hàng mới $code", "{$buyer['business_name']} vừa đặt đơn " . money($total) . '.', "supplier/orders.php?id=$orderId");
            $orderIds[] = $orderId;
        }
        return $orderIds;
    });
}

/** UC-S02 + BR35: Supplier sửa tồn kho, không thấp hơn số đang giữ chỗ cộng phần dành cho đợt dư thừa chưa kết thúc. */
function supplier_set_stock(PDO $pdo, int $productId, int $supplierUserId, float $newStock): void {
    tx($pdo, function () use ($pdo, $productId, $supplierUserId, $newStock) {
        $p = db_row($pdo, "SELECT p.* FROM products p JOIN suppliers s ON s.id = p.supplier_id WHERE p.id = ? AND s.user_id = ? FOR UPDATE", [$productId, $supplierUserId]);
        if (!$p) throw new BizError('Không tìm thấy nông sản của bạn');
        $pool = surplus_pool(surplus_pool_row($pdo, $productId, true));
        $min = (float)$p['reserved_quantity'] + $pool;
        if ($newStock < $min - QTY_EPS) {
            throw new BizError('Không thể giảm tồn kho xuống ' . qty_text($newStock, $p['unit']) . ': đang có ' . qty_text((float)$p['reserved_quantity'], $p['unit'])
                . ' giữ chỗ cho đơn chờ xác nhận và ' . qty_text($pool, $p['unit']) . ' dành cho đợt dư thừa. Hãy xử lý các đơn đó hoặc kết thúc đợt trước.');
        }
        db_exec($pdo, "UPDATE products SET stock_quantity = ? WHERE id = ?", [$newStock, $productId]);
    });
}

/** UC-S04 + BR09: tạo đợt dư thừa từ tồn kho hiện có. */
function create_surplus(PDO $pdo, int $productId, int $supplierUserId, float $qty, float $price, string $startAt, string $endAt, string $reason = 'bumper_crop'): int {
    return tx($pdo, function () use ($pdo, $productId, $supplierUserId, $qty, $price, $startAt, $endAt, $reason) {
        $p = db_row($pdo, "SELECT p.* FROM products p JOIN suppliers s ON s.id = p.supplier_id WHERE p.id = ? AND s.user_id = ? FOR UPDATE", [$productId, $supplierUserId]);
        if (!$p || $p['status'] !== 'active') throw new BizError('Chỉ tạo đợt dư thừa cho nông sản đang bán của mình');
        if (surplus_pool_row($pdo, $productId, true)) throw new BizError('Nông sản đã có một đợt dư thừa chưa kết thúc (BR09)');
        if ($qty <= 0 || $qty > product_available($p) + QTY_EPS) throw new BizError('Số lượng dư phải lớn hơn 0 và không vượt số lượng có thể đặt ' . qty_text(product_available($p), $p['unit']));
        if ($price >= (float)$p['base_price']) throw new BizError('Giá ưu đãi phải thấp hơn giá niêm yết (BR09)');
        if (strtotime($endAt) <= strtotime($startAt) || strtotime($endAt) <= time()) throw new BizError('Thời gian kết thúc không hợp lệ');
        return db_insert($pdo, "INSERT INTO surplus_products (product_id, surplus_quantity, remaining_quantity, discount_price, start_at, end_at, reason) VALUES (?, ?, ?, ?, ?, ?, ?)",
                         [$productId, $qty, $qty, $price, $startAt, $endAt, $reason]);
    });
}

// ------------------------------------------- xử lý đơn (UC-S10, BR24–BR28)
function lock_order(PDO $pdo, int $orderId): array {
    $o = db_row($pdo, "SELECT o.*, s.user_id AS supplier_user_id, b.user_id AS buyer_user_id
                       FROM orders o JOIN suppliers s ON s.id = o.supplier_id JOIN buyers b ON b.id = o.buyer_id
                       WHERE o.id = ? FOR UPDATE", [$orderId]);
    if (!$o) throw new BizError("Không tìm thấy đơn #$orderId");
    return $o;
}
function add_history(PDO $pdo, int $orderId, ?string $from, string $to, int $userId, ?string $note): void {
    db_exec($pdo, "INSERT INTO order_status_histories (order_id, from_status, to_status, changed_by, note) VALUES (?, ?, ?, ?, ?)",
            [$orderId, $from, $to, $userId, $note]);
}
/** Số lượng theo nông sản và theo đợt dư thừa của một đơn. */
function order_quantities(PDO $pdo, int $orderId): array {
    $byProduct = []; $bySurplus = [];
    foreach (db_all($pdo, "SELECT product_id, surplus_id, quantity, stock_deducted FROM order_details WHERE order_id = ? ORDER BY product_id, id", [$orderId]) as $d) {
        if ($d['product_id'] === null) continue;
        $byProduct[(int)$d['product_id']] = ($byProduct[(int)$d['product_id']] ?? 0) + (float)$d['quantity'];
        if ($d['surplus_id'] !== null) $bySurplus[(int)$d['surplus_id']] = ($bySurplus[(int)$d['surplus_id']] ?? 0) + (float)$d['quantity'];
    }
    ksort($byProduct); ksort($bySurplus);
    return [$byProduct, $bySurplus];
}

/** Supplier xác nhận: chuyển phần giữ chỗ thành phần đã trừ tồn kho (BR24). */
function confirm_order(PDO $pdo, int $orderId, int $supplierUserId): void {
    tx($pdo, function () use ($pdo, $orderId, $supplierUserId) {
        $o = lock_order($pdo, $orderId);
        if ((int)$o['supplier_user_id'] !== $supplierUserId) throw new BizError('Đơn không thuộc nhà cung cấp này');
        if ($o['status'] !== 'pending') throw new BizError('Chỉ xác nhận được đơn đang chờ xác nhận');
        [$byProduct, $bySurplus] = order_quantities($pdo, $orderId);
        foreach ($byProduct as $pid => $q) {
            $ok = db_exec($pdo, "UPDATE products SET stock_quantity = stock_quantity - ?, reserved_quantity = reserved_quantity - ?
                                 WHERE id = ? AND stock_quantity >= ? AND reserved_quantity >= ?", [$q, $q, $pid, $q, $q]);
            if ($ok !== 1) throw new BizError("Nông sản #$pid không đủ tồn kho để xác nhận");   // chỉ xảy ra khi dữ liệu bị sửa ngoài hệ thống
        }
        foreach ($bySurplus as $sid => $q) {
            $ok = db_exec($pdo, "UPDATE surplus_products SET remaining_quantity = remaining_quantity - ?, reserved_quantity = reserved_quantity - ?
                                 WHERE id = ? AND reserved_quantity >= ?", [$q, $q, $sid, $q]);
            if ($ok !== 1) throw new BizError("Đợt dư thừa #$sid không khớp số giữ chỗ");
        }
        db_exec($pdo, "UPDATE order_details SET stock_deducted = 1 WHERE order_id = ? AND product_id IS NOT NULL", [$orderId]);
        db_exec($pdo, "UPDATE orders SET status = 'confirmed', confirmed_at = NOW() WHERE id = ?", [$orderId]);
        add_history($pdo, $orderId, 'pending', 'confirmed', $supplierUserId, 'Nhà cung cấp xác nhận, đã trừ tồn kho');
        notify($pdo, (int)$o['buyer_user_id'], 'order_confirmed', "Đơn {$o['code']} đã được xác nhận", 'Nhà cung cấp đã xác nhận đơn hàng.', "buyer/orders.php?id=$orderId");
    });
}

/**
 * Bảng quyền hủy (mục 7.1). Trả về null nếu được hủy, ngược lại là lý do không được hủy.
 * role: buyer | supplier | admin.
 */
function cancel_denied_reason(string $role, string $status, string $payment): ?string {
    if (in_array($status, ['shipping', 'completed', 'rejected', 'cancelled'], true)) return 'Đơn ở trạng thái này không hủy được';
    if (in_array($payment, ['processing', 'pending_verification'], true)) return 'Thanh toán đang chờ kết quả, cần có kết quả hoặc đối soát xong rồi mới hủy';
    if ($role === 'buyer') {
        if ($status === 'pending') return null;
        if ($status === 'confirmed' && in_array($payment, ['unpaid', 'failed'], true)) return null;
        return $status === 'confirmed' ? 'Đơn đã thanh toán, Buyer cần liên hệ nhà cung cấp hoặc Admin để hủy'
                                       : 'Buyer không tự hủy được đơn đang chuẩn bị';
    }
    if ($role === 'supplier' || $role === 'admin') return null;   // pending, confirmed, preparing
    return 'Vai trò không hợp lệ';
}

/**
 * Hủy hoặc từ chối đơn (UC-B06, UC-S10, UC-A09). Supplier thao tác trên đơn chờ xác nhận là "Từ chối".
 * Trả về trạng thái mới: rejected | cancelled.
 */
function cancel_order(PDO $pdo, int $orderId, string $role, int $userId, ?string $reason): string {
    return tx($pdo, function () use ($pdo, $orderId, $role, $userId, $reason) {
        $o = lock_order($pdo, $orderId);
        if ($role === 'buyer' && (int)$o['buyer_user_id'] !== $userId) throw new BizError('Đơn không thuộc Buyer này');
        if ($role === 'supplier' && (int)$o['supplier_user_id'] !== $userId) throw new BizError('Đơn không thuộc nhà cung cấp này');
        if ($deny = cancel_denied_reason($role, $o['status'], $o['payment_status'])) throw new BizError($deny);
        $reason = trim((string)$reason);
        if ($reason === '') {
            if ($role === 'buyer' && $o['status'] === 'pending') $reason = 'Buyer hủy khi đơn đang chờ xác nhận';
            else throw new BizError('Phải nhập lý do hủy');
        }
        $new = ($role === 'supplier' && $o['status'] === 'pending') ? 'rejected' : 'cancelled';

        // Đơn từ RFQ: trả lại số lượng đã chốt (BR20). Khóa rfq_items trước products.
        if ($o['source'] === 'rfq') {
            foreach (db_all($pdo, "SELECT qi.rfq_item_id, qi.quantity FROM order_details d JOIN quotation_items qi ON qi.id = d.quotation_item_id
                                   WHERE d.order_id = ? ORDER BY qi.rfq_item_id", [$orderId]) as $r) {
                db_exec($pdo, "UPDATE rfq_items SET fulfilled_quantity = fulfilled_quantity - ? WHERE id = ?", [$r['quantity'], $r['rfq_item_id']]);
            }
        }
        [$byProduct, $bySurplus] = order_quantities($pdo, $orderId);
        if ($o['status'] === 'pending') {
            foreach ($byProduct as $pid => $q) db_exec($pdo, "UPDATE products SET reserved_quantity = reserved_quantity - ? WHERE id = ?", [$q, $pid]);
            foreach ($bySurplus as $sid => $q) db_exec($pdo, "UPDATE surplus_products SET reserved_quantity = reserved_quantity - ? WHERE id = ?", [$q, $sid]);
        } else {
            // Đã trừ kho: hoàn lại tồn kho và số dư (BR26). Đợt đã hết hạn hoặc đã kết thúc sớm thì vẫn kết thúc.
            foreach (db_all($pdo, "SELECT product_id, SUM(quantity) q FROM order_details WHERE order_id = ? AND stock_deducted = 1 GROUP BY product_id ORDER BY product_id", [$orderId]) as $r) {
                db_exec($pdo, "UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?", [$r['q'], $r['product_id']]);
            }
            foreach (db_all($pdo, "SELECT surplus_id, SUM(quantity) q FROM order_details WHERE order_id = ? AND stock_deducted = 1 AND surplus_id IS NOT NULL GROUP BY surplus_id ORDER BY surplus_id", [$orderId]) as $r) {
                db_exec($pdo, "UPDATE surplus_products SET remaining_quantity = remaining_quantity + ? WHERE id = ?", [$r['q'], $r['surplus_id']]);
            }
            db_exec($pdo, "UPDATE order_details SET stock_deducted = 0 WHERE order_id = ?", [$orderId]);
        }
        // Thanh toán: chưa thu tiền -> Đã hủy; đã thu -> Đã hoàn tiền (mô phỏng); hóa đơn -> Đã hủy (BR27, BR30)
        $pay = db_row($pdo, "SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE", [$orderId]);
        $payNew = $pay['status'] === 'paid' ? 'refunded' : 'cancelled';
        db_exec($pdo, "UPDATE payments SET status = ?, note = ? WHERE id = ?",
                [$payNew, $payNew === 'refunded' ? 'Hoàn tiền mô phỏng vì đơn bị hủy' : ($new === 'rejected' ? 'Đơn bị từ chối' : 'Đơn bị hủy'), $pay['id']]);
        db_exec($pdo, "UPDATE invoices SET status = 'voided', voided_at = NOW() WHERE order_id = ? AND status = 'issued'", [$orderId]);
        db_exec($pdo, "UPDATE orders SET status = ?, payment_status = ?, cancel_reason = ?, cancelled_by = ?, cancelled_at = NOW() WHERE id = ?",
                [$new, $payNew, $reason, $userId, $orderId]);
        add_history($pdo, $orderId, $o['status'], $new, $userId, $reason);
        $to = $role === 'buyer' ? (int)$o['supplier_user_id'] : (int)$o['buyer_user_id'];
        notify($pdo, $to, 'order_cancelled', "Đơn {$o['code']} " . ($new === 'rejected' ? 'bị từ chối' : 'đã bị hủy'), $reason,
               ($role === 'buyer' ? 'supplier' : 'buyer') . "/orders.php?id=$orderId");
        return $new;
    });
}

/** Supplier chuyển trạng thái tiếp theo: confirmed→preparing→shipping→completed (BR25, BR28). */
function supplier_advance(PDO $pdo, int $orderId, int $supplierUserId, string $to, bool $cashCollected = false): void {
    tx($pdo, function () use ($pdo, $orderId, $supplierUserId, $to, $cashCollected) {
        $o = lock_order($pdo, $orderId);
        if ((int)$o['supplier_user_id'] !== $supplierUserId) throw new BizError('Đơn không thuộc nhà cung cấp này');
        $next = ['confirmed' => 'preparing', 'preparing' => 'shipping', 'shipping' => 'completed'];
        if (($next[$o['status']] ?? null) !== $to) throw new BizError("Không chuyển được từ {$o['status']} sang $to");
        if ($to === 'shipping' && $o['payment_method'] !== 'cod' && $o['payment_status'] !== 'paid') {
            throw new BizError('Đơn trả trước chưa thanh toán, chưa được chuyển Đang giao (BR28)');
        }
        $set = ['preparing' => '', 'shipping' => ', shipped_at = NOW()', 'completed' => ', completed_at = NOW()'][$to];
        if ($to === 'completed' && $o['payment_method'] === 'cod') {
            if (!$cashCollected) throw new BizError('Đơn COD phải xác nhận đã thu tiền khi hoàn thành (BR28)');
            $pay = db_row($pdo, "SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE", [$orderId]);
            db_exec($pdo, "UPDATE payments SET status = 'paid', paid_at = NOW(), verified_by = ?, verified_at = NOW(), note = 'Thu tiền khi giao' WHERE id = ?",
                    [$supplierUserId, $pay['id']]);
            db_exec($pdo, "UPDATE orders SET payment_status = 'paid' WHERE id = ?", [$orderId]);
            issue_invoice($pdo, $orderId, (int)$pay['id']);
        }
        db_exec($pdo, "UPDATE orders SET status = ?$set WHERE id = ?", [$to, $orderId]);
        add_history($pdo, $orderId, $o['status'], $to, $supplierUserId, null);
        notify($pdo, (int)$o['buyer_user_id'], 'order_status', "Đơn {$o['code']} chuyển trạng thái", "Trạng thái mới: $to", "buyer/orders.php?id=$orderId");
    });
}

// ------------------------------------------ thanh toán, hóa đơn (BR29, BR30)
/** Tạo hóa đơn đúng một lần cho mỗi đơn, ngay khi thanh toán thành công. Gọi bên trong transaction. */
function issue_invoice(PDO $pdo, int $orderId, int $paymentId): int {
    if (db_one($pdo, "SELECT id FROM invoices WHERE order_id = ?", [$orderId]) !== false) throw new BizError('Đơn đã có hóa đơn (mỗi đơn tối đa một hóa đơn)');
    $r = db_row($pdo, "SELECT o.total_amount, s.business_name sn, s.tax_code st, CONCAT(s.address_line, ', ', sp.name) sa,
                              b.business_name bn, b.tax_code bt, CONCAT(b.address_line, ', ', bp.name) ba
                       FROM orders o JOIN suppliers s ON s.id = o.supplier_id JOIN provinces sp ON sp.id = s.province_id
                       JOIN buyers b ON b.id = o.buyer_id JOIN provinces bp ON bp.id = b.province_id WHERE o.id = ?", [$orderId]);
    $id = db_insert($pdo, "INSERT INTO invoices (invoice_no, order_id, payment_id, amount, seller_name, seller_tax_code, seller_address, buyer_name, buyer_tax_code, buyer_address)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [temp_code(), $orderId, $paymentId, $r['total_amount'], $r['sn'], $r['st'], $r['sa'], $r['bn'], $r['bt'], $r['ba']]);
    db_exec($pdo, "UPDATE invoices SET invoice_no = CONCAT('HD-', DATE_FORMAT(issued_at, '%Y%m'), '-', LPAD(id, 5, '0')) WHERE id = ?", [$id]);
    return $id;
}

/** Lấy bản ghi thanh toán dùng cho lần trả tiền mới: dùng lại bản ghi "Chưa thanh toán", hoặc tạo bản ghi mới sau lần "Thất bại". */
function payment_for_attempt(PDO $pdo, array $o, string $buyerAction): int {
    if ($o['payment_method'] === 'cod') throw new BizError('Đơn COD thanh toán khi nhận hàng');
    if ($o['status'] === 'pending') throw new BizError('Chỉ thanh toán trước khi đơn đã được xác nhận (BR29)');
    if (!in_array($o['status'], ['confirmed', 'preparing'], true)) throw new BizError('Đơn không ở trạng thái thanh toán được');
    $pay = db_row($pdo, "SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE", [$o['id']]);
    if ($pay['status'] === 'paid') throw new BizError('Đơn đã thanh toán');
    if (in_array($pay['status'], ['processing', 'pending_verification'], true)) throw new BizError('Đang có một giao dịch chờ kết quả');
    if ($pay['status'] === 'unpaid') return (int)$pay['id'];
    return db_insert($pdo, "INSERT INTO payments (order_id, method, amount, status, note) VALUES (?, ?, ?, 'unpaid', ?)",
                     [$o['id'], $o['payment_method'], $o['total_amount'], "Thanh toán lại ($buyerAction)"]);
}

/** UC-B07 luồng A, bước 1–2: mở cổng trực tuyến mô phỏng. Trả về id bản ghi thanh toán. */
function online_start(PDO $pdo, int $orderId, int $buyerUserId): int {
    return tx($pdo, function () use ($pdo, $orderId, $buyerUserId) {
        $o = lock_order($pdo, $orderId);
        if ((int)$o['buyer_user_id'] !== $buyerUserId) throw new BizError('Đơn không thuộc Buyer này');
        $pid = payment_for_attempt($pdo, $o, 'trực tuyến');
        db_exec($pdo, "UPDATE payments SET status = 'processing', transaction_code = ? WHERE id = ?", ['VSP' . strtoupper(bin2hex(random_bytes(4))), $pid]);
        db_exec($pdo, "UPDATE orders SET payment_status = 'processing' WHERE id = ?", [$orderId]);
        return $pid;
    });
}
/** UC-B07 luồng A, bước 3–4: cổng trả kết quả. Mỗi giao dịch chỉ xử lý một lần. */
function online_result(PDO $pdo, int $paymentId, bool $success): string {
    return tx($pdo, function () use ($pdo, $paymentId, $success) {
        $orderId = (int)db_one($pdo, "SELECT order_id FROM payments WHERE id = ?", [$paymentId]);
        $o = lock_order($pdo, $orderId);
        $pay = db_row($pdo, "SELECT * FROM payments WHERE id = ? FOR UPDATE", [$paymentId]);
        if ($pay['status'] !== 'processing') throw new BizError('Giao dịch đã được xử lý');
        $new = $success ? 'paid' : 'failed';
        db_exec($pdo, "UPDATE payments SET status = ?, paid_at = IF(? = 'paid', NOW(), NULL) WHERE id = ?", [$new, $new, $paymentId]);
        db_exec($pdo, "UPDATE orders SET payment_status = ? WHERE id = ?", [$new, $orderId]);
        if ($success) {
            issue_invoice($pdo, $orderId, $paymentId);
            notify($pdo, (int)$o['supplier_user_id'], 'payment_paid', "Đơn {$o['code']} đã thanh toán", 'Thanh toán trực tuyến mô phỏng thành công.', "supplier/orders.php?id=$orderId");
        }
        return $new;
    });
}
/** UC-B07 luồng B: Buyer báo đã chuyển khoản. */
function transfer_report(PDO $pdo, int $orderId, int $buyerUserId, string $bankRef): void {
    tx($pdo, function () use ($pdo, $orderId, $buyerUserId, $bankRef) {
        $o = lock_order($pdo, $orderId);
        if ((int)$o['buyer_user_id'] !== $buyerUserId) throw new BizError('Đơn không thuộc Buyer này');
        $pid = payment_for_attempt($pdo, $o, 'chuyển khoản');
        db_exec($pdo, "UPDATE payments SET status = 'pending_verification', bank_reference = ? WHERE id = ?", [$bankRef, $pid]);
        db_exec($pdo, "UPDATE orders SET payment_status = 'pending_verification' WHERE id = ?", [$orderId]);
        notify($pdo, (int)$o['supplier_user_id'], 'payment_pending', 'Buyer báo đã chuyển khoản', "Đơn {$o['code']}, mã $bankRef", "supplier/orders.php?id=$orderId");
    });
}
/** UC-S11 / UC-A10: đối soát chuyển khoản. */
function transfer_verify(PDO $pdo, int $orderId, string $role, int $userId, bool $received): void {
    tx($pdo, function () use ($pdo, $orderId, $role, $userId, $received) {
        $o = lock_order($pdo, $orderId);
        if ($role === 'supplier' && (int)$o['supplier_user_id'] !== $userId) throw new BizError('Đơn không thuộc nhà cung cấp này');
        if (!in_array($role, ['supplier', 'admin'], true)) throw new BizError('Không có quyền đối soát');
        $pay = db_row($pdo, "SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE", [$orderId]);
        if ($pay['status'] !== 'pending_verification') throw new BizError('Không có giao dịch chờ đối soát');
        $new = $received ? 'paid' : 'failed';
        db_exec($pdo, "UPDATE payments SET status = ?, paid_at = IF(? = 'paid', NOW(), NULL), verified_by = ?, verified_at = NOW() WHERE id = ?",
                [$new, $new, $userId, $pay['id']]);
        db_exec($pdo, "UPDATE orders SET payment_status = ? WHERE id = ?", [$new, $orderId]);
        if ($received) issue_invoice($pdo, $orderId, (int)$pay['id']);
    });
}

// ------------------------------------------------ RFQ (UC-B08, S07, B11, S08, B12)
/** UC-X05: chuyển các RFQ quá hạn sang Hết hạn. Gọi ở đầu mỗi request có RFQ hoặc báo giá; chạy lại nhiều lần vẫn đúng. */
function expire_rfqs(PDO $pdo): int {
    return tx($pdo, function () use ($pdo) {
        $rfqs = db_all($pdo, "SELECT id, code, buyer_id, expires_at FROM rfqs WHERE status = 'open' AND expires_at <= NOW() ORDER BY id FOR UPDATE");
        foreach ($rfqs as $r) {
            db_exec($pdo, "UPDATE rfqs SET status = 'expired', closed_at = expires_at WHERE id = ?", [$r['id']]);
            foreach (db_all($pdo, "SELECT q.id, q.code, s.user_id FROM quotations q JOIN suppliers s ON s.id = q.supplier_id
                                   WHERE q.rfq_id = ? AND q.status IN ('waiting_buyer','waiting_supplier') ORDER BY q.id FOR UPDATE", [$r['id']]) as $q) {
                db_exec($pdo, "UPDATE quotations SET status = 'not_selected', closed_at = ? WHERE id = ?", [$r['expires_at'], $q['id']]);
                notify($pdo, (int)$q['user_id'], 'quotation_closed', "Báo giá {$q['code']} không được chọn", "RFQ {$r['code']} đã hết hạn.", "supplier/rfqs.php?id={$r['id']}");
            }
            $buyerUser = (int)db_one($pdo, "SELECT user_id FROM buyers WHERE id = ?", [$r['buyer_id']]);
            notify($pdo, $buyerUser, 'rfq_expired', "RFQ {$r['code']} đã hết hạn", 'Hạn nhận báo giá đã qua.', "buyer/rfqs.php?id={$r['id']}");
        }
        return count($rfqs);
    });
}

/** Khóa RFQ và kiểm tra lại trong transaction (BR19). */
function lock_open_rfq(PDO $pdo, int $rfqId): array {
    $r = db_row($pdo, "SELECT r.*, NOW() >= r.expires_at AS is_past FROM rfqs r WHERE r.id = ? FOR UPDATE", [$rfqId]);
    if (!$r) throw new BizError('Không tìm thấy RFQ');
    if ($r['status'] !== 'open') throw new BizError('RFQ không còn nhận báo giá');
    if ((int)$r['is_past'] === 1) throw new BizError("RFQ đã hết hạn lúc {$r['expires_at']}, không thể thao tác");
    return $r;
}

function create_rfq(PDO $pdo, int $buyerId, array $d, array $items, array $supplierIds): int {
    return tx($pdo, function () use ($pdo, $buyerId, $d, $items, $supplierIds) {
        if (!$items) throw new BizError('RFQ phải có ít nhất một dòng');
        if (strtotime($d['expires_at']) <= time() || substr($d['expires_at'], 0, 10) > $d['needed_by']) throw new BizError('Hạn nhận báo giá không hợp lệ (BR14)');
        $addr = db_row($pdo, "SELECT * FROM buyer_addresses WHERE id = ? AND buyer_id = ?", [$d['address_id'], $buyerId]);
        if (!$addr) throw new BizError('Địa chỉ không thuộc Buyer này');
        $id = db_insert($pdo, "INSERT INTO rfqs (code, buyer_id, title, needed_by, delivery_province_id, delivery_address_line, expires_at, send_mode)
                               VALUES (?, ?, ?, ?, ?, ?, ?, 'invited')",
                        [temp_code(), $buyerId, $d['title'], $d['needed_by'], $addr['province_id'], $addr['address_line'], $d['expires_at']]);
        $code = assign_code($pdo, 'rfqs', 'RFQ', $id);
        foreach (array_values($items) as $i => $it) {
            if ($it['quantity'] <= 0) throw new BizError('Số lượng phải lớn hơn 0');
            db_exec($pdo, "INSERT INTO rfq_items (rfq_id, category_id, product_name, quantity, unit, target_price, sort_order) VALUES (?, ?, ?, ?, 'kg', ?, ?)",
                    [$id, $it['category_id'], $it['name'], $it['quantity'], $it['target_price'] ?? null, $i + 1]);
        }
        foreach ($supplierIds as $sid) {
            db_exec($pdo, "INSERT INTO rfq_suppliers (rfq_id, supplier_id) VALUES (?, ?)", [$id, $sid]);
            notify($pdo, (int)db_one($pdo, "SELECT user_id FROM suppliers WHERE id = ?", [$sid]), 'rfq_invited', "Bạn được mời báo giá $code", $d['title'], "supplier/rfqs.php?id=$id");
        }
        return $id;
    });
}

/** Kiểm tra và lưu các dòng điều khoản của một vòng. $lines = [rfq_item_id => [qty, price, product_id|null]] */
function save_round_items(PDO $pdo, int $rfqId, int $supplierId, int $negotiationId, array $lines): void {
    if (!$lines) throw new BizError('Báo giá phải có ít nhất một dòng');
    ksort($lines);
    foreach ($lines as $itemId => [$q, $price, $productId]) {
        $it = db_row($pdo, "SELECT * FROM rfq_items WHERE id = ? AND rfq_id = ?", [$itemId, $rfqId]);
        if (!$it) throw new BizError('Dòng không thuộc RFQ này');
        $missing = (float)$it['quantity'] - (float)$it['fulfilled_quantity'];
        if ($q <= 0 || $q > $missing + QTY_EPS) throw new BizError("{$it['product_name']}: số lượng phải từ 0 đến phần còn thiếu " . qty_text($missing) . ' (BR16)');
        if ($price <= 0) throw new BizError('Đơn giá phải lớn hơn 0');
        if ($productId !== null) {
            $p = db_row($pdo, "SELECT * FROM products WHERE id = ? AND supplier_id = ?", [$productId, $supplierId]);
            if (!$p) throw new BizError('Chỉ liên kết được với nông sản của chính mình');
            $free = product_available($p) - surplus_pool(surplus_pool_row($pdo, (int)$productId));
            if ($q > $free + QTY_EPS) throw new BizError("{$p['name']}: chỉ còn " . qty_text(max(0.0, $free)) . ' ngoài phần giữ chỗ và phần dành cho đợt dư thừa');
        }
        db_exec($pdo, "INSERT INTO quotation_items (negotiation_id, rfq_id, rfq_item_id, product_id, unit_price, quantity) VALUES (?, ?, ?, ?, ?, ?)",
                [$negotiationId, $rfqId, $itemId, $productId, $price, $q]);
    }
}

/** UC-S07: gửi báo giá, được phép báo giá một phần (ít dòng hơn, ít số lượng hơn). */
function submit_quotation(PDO $pdo, int $rfqId, int $supplierUserId, array $lines, string $deliveryDate, string $message): int {
    return tx($pdo, function () use ($pdo, $rfqId, $supplierUserId, $lines, $deliveryDate, $message) {
        $r = lock_open_rfq($pdo, $rfqId);
        $s = db_row($pdo, "SELECT * FROM suppliers WHERE user_id = ?", [$supplierUserId]);
        if (!$s || $s['approval_status'] !== 'approved') throw new BizError('Nhà cung cấp chưa được duyệt (BR02)');
        $inv = db_row($pdo, "SELECT * FROM rfq_suppliers WHERE rfq_id = ? AND supplier_id = ? FOR UPDATE", [$rfqId, $s['id']]);
        if (!$inv || $inv['status'] === 'declined') throw new BizError('Bạn không được mời vào RFQ này (BR15)');
        if ($inv['status'] === 'quoted') throw new BizError('Mỗi nhà cung cấp chỉ gửi một báo giá cho mỗi RFQ (BR15)');
        $qid = db_insert($pdo, "INSERT INTO quotations (code, rfq_id, supplier_id, status, current_round) VALUES (?, ?, ?, 'waiting_buyer', 1)", [temp_code(), $rfqId, $s['id']]);
        $code = assign_code($pdo, 'quotations', 'BG', $qid);
        $nid = db_insert($pdo, "INSERT INTO negotiation_histories (quotation_id, rfq_id, round_no, actor, action, delivery_date, message, created_by) VALUES (?, ?, 1, 'supplier', 'submit', ?, ?, ?)",
                         [$qid, $rfqId, $deliveryDate, $message, $supplierUserId]);
        save_round_items($pdo, $rfqId, (int)$s['id'], $nid, $lines);
        db_exec($pdo, "UPDATE rfq_suppliers SET status = 'quoted', responded_at = NOW() WHERE id = ?", [$inv['id']]);
        notify($pdo, (int)db_one($pdo, "SELECT user_id FROM buyers WHERE id = ?", [$r['buyer_id']]), 'quotation_new', "Báo giá mới $code", "{$s['business_name']} đã gửi báo giá cho {$r['code']}.", "buyer/quotations.php?id=$qid");
        return $qid;
    });
}

/** UC-B11 (buyer counter) / UC-S08 (supplier counter, agree). Mỗi lần đổi điều khoản là một vòng mới (BR17). */
function negotiate(PDO $pdo, int $quotationId, string $actor, int $userId, string $action, ?array $lines, ?string $deliveryDate, string $message): int {
    return tx($pdo, function () use ($pdo, $quotationId, $actor, $userId, $action, $lines, $deliveryDate, $message) {
        $rfqId = (int)db_one($pdo, "SELECT rfq_id FROM quotations WHERE id = ?", [$quotationId]);
        $r = lock_open_rfq($pdo, $rfqId);
        $q = db_row($pdo, "SELECT q.*, s.user_id AS supplier_user_id FROM quotations q JOIN suppliers s ON s.id = q.supplier_id WHERE q.id = ? FOR UPDATE", [$quotationId]);
        $buyerUser = (int)db_one($pdo, "SELECT user_id FROM buyers WHERE id = ?", [$r['buyer_id']]);
        if ($actor === 'buyer' && ($userId !== $buyerUser || $q['status'] !== 'waiting_buyer')) throw new BizError('Chưa tới lượt Buyer phản hồi');
        if ($actor === 'supplier' && ($userId !== (int)$q['supplier_user_id'] || $q['status'] !== 'waiting_supplier')) throw new BizError('Chưa tới lượt nhà cung cấp phản hồi');
        if ((int)$q['current_round'] >= MAX_ROUNDS) throw new BizError('Báo giá đã đủ ' . MAX_ROUNDS . ' vòng (BR17)');
        if ($action === 'agree') {
            // Đồng ý: chép nguyên điều khoản của vòng Buyer vừa đề nghị
            $last = db_row($pdo, "SELECT * FROM negotiation_histories WHERE quotation_id = ? AND round_no = ?", [$quotationId, $q['current_round']]);
            $lines = [];
            foreach (db_all($pdo, "SELECT * FROM quotation_items WHERE negotiation_id = ?", [$last['id']]) as $it) {
                $lines[(int)$it['rfq_item_id']] = [(float)$it['quantity'], (float)$it['unit_price'], $it['product_id'] !== null ? (int)$it['product_id'] : null];
            }
            $deliveryDate = $last['delivery_date'];
        }
        $round = (int)$q['current_round'] + 1;
        $nid = db_insert($pdo, "INSERT INTO negotiation_histories (quotation_id, rfq_id, round_no, actor, action, delivery_date, message, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                         [$quotationId, $rfqId, $round, $actor, $action, $deliveryDate, $message, $userId]);
        save_round_items($pdo, $rfqId, (int)$q['supplier_id'], $nid, $lines);
        $status = $actor === 'buyer' ? 'waiting_supplier' : 'waiting_buyer';
        db_exec($pdo, "UPDATE quotations SET current_round = ?, status = ? WHERE id = ?", [$round, $status, $quotationId]);
        notify($pdo, $actor === 'buyer' ? (int)$q['supplier_user_id'] : $buyerUser, 'quotation_round', "Báo giá {$q['code']}: vòng $round", $message,
               $actor === 'buyer' ? "supplier/rfqs.php?id=$rfqId" : "buyer/quotations.php?id=$quotationId");
        return $round;
    });
}

/**
 * UC-B12: chấp nhận cả báo giá theo vòng cuối của Supplier, tạo đơn "Đã xác nhận" (BR18–BR22).
 * Trả về id đơn hàng.
 */
function accept_quotation(PDO $pdo, int $quotationId, int $buyerUserId, int $addressId, string $method): int {
    return tx($pdo, function () use ($pdo, $quotationId, $buyerUserId, $addressId, $method) {
        $rfqId = (int)db_one($pdo, "SELECT rfq_id FROM quotations WHERE id = ?", [$quotationId]);
        $r = lock_open_rfq($pdo, $rfqId);                                         // BR19, kiểm tra lại hạn ngay trong transaction
        $buyer = db_row($pdo, "SELECT * FROM buyers WHERE id = ?", [$r['buyer_id']]);
        if ((int)$buyer['user_id'] !== $buyerUserId) throw new BizError('RFQ không thuộc Buyer này');
        $addr = db_row($pdo, "SELECT * FROM buyer_addresses WHERE id = ? AND buyer_id = ?", [$addressId, $buyer['id']]);
        if (!$addr) throw new BizError('Địa chỉ không thuộc Buyer này');
        $q = db_row($pdo, "SELECT q.*, s.user_id AS supplier_user_id FROM quotations q JOIN suppliers s ON s.id = q.supplier_id WHERE q.id = ? FOR UPDATE", [$quotationId]);
        if ($q['status'] !== 'waiting_buyer') throw new BizError('Chỉ chấp nhận được báo giá đang chờ Buyer, vòng cuối do Supplier đưa ra (BR18)');
        $nid = (int)db_one($pdo, "SELECT id FROM negotiation_histories WHERE quotation_id = ? AND round_no = ?", [$quotationId, $q['current_round']]);
        $lines = db_all($pdo, "SELECT qi.*, ri.product_name AS item_name, ri.category_id, ri.unit, ri.quantity AS need, ri.fulfilled_quantity
                               FROM quotation_items qi JOIN rfq_items ri ON ri.id = qi.rfq_item_id
                               WHERE qi.negotiation_id = ? ORDER BY ri.id FOR UPDATE", [$nid]);
        foreach ($lines as $l) {                                                   // BR20
            $missing = (float)$l['need'] - (float)$l['fulfilled_quantity'];
            if ((float)$l['quantity'] > $missing + QTY_EPS) {
                throw new BizError("{$l['item_name']}: báo giá " . qty_text((float)$l['quantity']) . ' nhưng chỉ còn thiếu ' . qty_text($missing)
                    . '. Hãy trả giá lại với số lượng phù hợp.');
            }
        }
        $linked = array_filter($lines, fn($l) => $l['product_id'] !== null);
        usort($linked, fn($a, $b) => $a['product_id'] <=> $b['product_id']);
        foreach ($linked as $l) {        // BR22: trừ kho ngay, không lấn phần đang giữ chỗ và phần dành cho đợt dư thừa (BR09)
            db_one($pdo, "SELECT id FROM products WHERE id = ? FOR UPDATE", [$l['product_id']]);
            $pool = surplus_pool(surplus_pool_row($pdo, (int)$l['product_id'], true));
            $ok = db_exec($pdo, "UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity - reserved_quantity - ? >= ?",
                          [$l['quantity'], $l['product_id'], $pool, $l['quantity']]);
            if ($ok !== 1) throw new BizError("Nông sản #{$l['product_id']} không đủ số lượng ngoài phần giữ chỗ và phần dành cho đợt dư thừa");
        }
        $total = 0.0;
        foreach ($lines as $l) $total += line_total((float)$l['unit_price'], (float)$l['quantity']);
        $orderId = db_insert($pdo, "INSERT INTO orders (code, buyer_id, supplier_id, source, quotation_id, status, payment_method, payment_status,
                                      receiver_name, receiver_phone, delivery_province_id, delivery_address_line, total_amount, confirmed_at)
                                    VALUES (?, ?, ?, 'rfq', ?, 'confirmed', ?, 'unpaid', ?, ?, ?, ?, ?, NOW())",
            [temp_code(), $buyer['id'], $q['supplier_id'], $quotationId, $method, $addr['receiver_name'], $addr['receiver_phone'], $addr['province_id'], $addr['address_line'], $total]);
        $code = assign_code($pdo, 'orders', 'DH', $orderId);
        foreach ($lines as $l) {
            $name = $l['product_id'] !== null ? (string)db_one($pdo, "SELECT name FROM products WHERE id = ?", [$l['product_id']]) : $l['item_name'];
            db_exec($pdo, "INSERT INTO order_details (order_id, product_id, category_id, quotation_item_id, product_name, unit, quantity, unit_price, price_type, line_total, stock_deducted)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'quotation', ?, ?)",
                [$orderId, $l['product_id'], $l['category_id'], $l['id'], $name, $l['unit'], $l['quantity'], $l['unit_price'],
                 line_total((float)$l['unit_price'], (float)$l['quantity']), $l['product_id'] !== null ? 1 : 0]);
            db_exec($pdo, "UPDATE rfq_items SET fulfilled_quantity = fulfilled_quantity + ? WHERE id = ?", [$l['quantity'], $l['rfq_item_id']]);
        }
        $errs = order_quotation_line_errors($pdo, $orderId);        // góp ý 2.2: quy tắc do PHP bảo đảm, sai thì rollback cả đơn
        if ($errs) throw new BizError('Dòng đơn không khớp báo giá được chấp nhận: ' . implode('; ', $errs));
        db_exec($pdo, "INSERT INTO payments (order_id, method, amount, status) VALUES (?, ?, ?, 'unpaid')", [$orderId, $method, $total]);
        add_history($pdo, $orderId, null, 'confirmed', $buyerUserId, "Tạo từ báo giá {$q['code']} của {$r['code']}");
        db_exec($pdo, "INSERT INTO negotiation_histories (quotation_id, rfq_id, round_no, actor, action, message, created_by) VALUES (?, ?, NULL, 'buyer', 'accept', ?, ?)",
                [$quotationId, $rfqId, "Chốt báo giá, hệ thống tạo đơn $code.", $buyerUserId]);
        db_exec($pdo, "UPDATE quotations SET status = 'accepted', accepted_at = NOW() WHERE id = ?", [$quotationId]);
        notify($pdo, (int)$q['supplier_user_id'], 'quotation_accepted', "Báo giá {$q['code']} được chấp nhận", "Đơn $code đã được tạo.", "supplier/orders.php?id=$orderId");
        // Mọi dòng đã đủ: RFQ "Đã chốt đủ", báo giá còn mở chuyển "Không được chọn" (BR21)
        $left = (int)db_one($pdo, "SELECT COUNT(*) FROM rfq_items WHERE rfq_id = ? AND fulfilled_quantity < quantity", [$rfqId]);
        if ($left === 0) {
            db_exec($pdo, "UPDATE rfqs SET status = 'completed', closed_at = NOW() WHERE id = ?", [$rfqId]);
            foreach (db_all($pdo, "SELECT q.id, q.code, s.user_id FROM quotations q JOIN suppliers s ON s.id = q.supplier_id
                                   WHERE q.rfq_id = ? AND q.status IN ('waiting_buyer','waiting_supplier') ORDER BY q.id FOR UPDATE", [$rfqId]) as $o) {
                db_exec($pdo, "UPDATE quotations SET status = 'not_selected', closed_at = NOW() WHERE id = ?", [$o['id']]);
                notify($pdo, (int)$o['user_id'], 'quotation_closed', "Báo giá {$o['code']} không được chọn", "RFQ {$r['code']} đã chốt đủ số lượng.", "supplier/rfqs.php?id=$rfqId");
            }
        }
        return $orderId;
    });
}

/**
 * Góp ý 2.2 (quy tắc do PHP bảo đảm): mỗi dòng của đơn RFQ trỏ tới dòng báo giá thuộc đúng báo giá của đơn
 * (orders.quotation_id), đúng vòng được chấp nhận (quotations.current_round), cùng số lượng và đơn giá; mỗi dòng
 * điều khoản của vòng đó có đúng một dòng đơn. Database không có khóa ngoại cho quy tắc này (khóa ngoại kép chỉ
 * bảo đảm được "cùng báo giá", không bảo đảm "đúng vòng"), nên PHP kiểm tra trong cùng transaction tạo đơn.
 * Trả về danh sách lỗi; mảng rỗng là đúng.
 */
function order_quotation_line_errors(PDO $pdo, int $orderId): array {
    $o = db_row($pdo, "SELECT o.source, o.quotation_id, q.current_round,
                              (SELECT n.id FROM negotiation_histories n WHERE n.quotation_id = q.id AND n.round_no = q.current_round) AS round_id
                       FROM orders o LEFT JOIN quotations q ON q.id = o.quotation_id WHERE o.id = ?", [$orderId]);
    if (!$o || $o['source'] !== 'rfq') return [];
    $errs = [];
    foreach (db_all($pdo, "SELECT od.id, od.quantity, od.unit_price, qi.id AS qi_id, qi.negotiation_id, qi.quantity AS qi_qty,
                                  qi.unit_price AS qi_price, n.quotation_id AS qi_quotation, n.round_no AS qi_round
                           FROM order_details od
                           LEFT JOIN quotation_items qi ON qi.id = od.quotation_item_id
                           LEFT JOIN negotiation_histories n ON n.id = qi.negotiation_id
                           WHERE od.order_id = ? ORDER BY od.id", [$orderId]) as $d) {
        if ($d['qi_id'] === null) {
            $errs[] = "dòng #{$d['id']} không trỏ tới dòng báo giá";
        } elseif ((int)$d['qi_quotation'] !== (int)$o['quotation_id']) {
            $errs[] = "dòng #{$d['id']} trỏ tới dòng của báo giá khác";
        } elseif ((int)$d['negotiation_id'] !== (int)$o['round_id']) {
            $errs[] = "dòng #{$d['id']} trỏ tới vòng {$d['qi_round']}, không phải vòng được chấp nhận {$o['current_round']}";
        } elseif (abs((float)$d['quantity'] - (float)$d['qi_qty']) > QTY_EPS || abs((float)$d['unit_price'] - (float)$d['qi_price']) > 0.001) {
            $errs[] = "dòng #{$d['id']} khác số lượng hoặc đơn giá đã chốt";
        }
    }
    foreach (db_all($pdo, "SELECT qi.id FROM quotation_items qi WHERE qi.negotiation_id = ?
                           AND (SELECT COUNT(*) FROM order_details od WHERE od.order_id = ? AND od.quotation_item_id = qi.id) <> 1",
                    [$o['round_id'], $orderId]) as $m) {
        $errs[] = "dòng báo giá #{$m['id']} của vòng được chấp nhận không có đúng một dòng đơn";
    }
    return $errs;
}

// ------------------------------------- địa chỉ mặc định (góp ý 2.4), quyền đánh giá
/** Hook chỉ dùng trong kiểm thử đồng thời: dừng giữa hai câu lệnh đổi địa chỉ mặc định. */
$GLOBALS['TEST_PAUSE_DEFAULT_ADDRESS_MS'] = 0;

/**
 * UC-B02: thêm địa chỉ. Địa chỉ đầu tiên tự thành mặc định; chọn "Đặt làm mặc định" thì bỏ mặc định ở địa chỉ khác.
 * Mọi thao tác địa chỉ khóa dòng buyers trước, nên các request của cùng một Buyer chạy lần lượt.
 */
function add_address(PDO $pdo, int $buyerId, array $d, bool $makeDefault = false): int {
    return tx($pdo, function () use ($pdo, $buyerId, $d, $makeDefault) {
        if (db_one($pdo, "SELECT id FROM buyers WHERE id = ? FOR UPDATE", [$buyerId]) === false) throw new BizError('Không tìm thấy Buyer');
        $isDefault = $makeDefault || (int)db_one($pdo, "SELECT COUNT(*) FROM buyer_addresses WHERE buyer_id = ?", [$buyerId]) === 0;
        if ($isDefault) db_exec($pdo, "UPDATE buyer_addresses SET is_default = 0 WHERE buyer_id = ?", [$buyerId]);
        return db_insert($pdo, "INSERT INTO buyer_addresses (buyer_id, label, receiver_name, receiver_phone, province_id, address_line, is_default)
                                VALUES (?, ?, ?, ?, ?, ?, ?)",
                         [$buyerId, $d['label'] ?? null, $d['receiver_name'], $d['receiver_phone'], $d['province_id'], $d['address_line'], $isDefault ? 1 : 0]);
    });
}

/** UC-B02: đổi địa chỉ mặc định. Hai câu lệnh trong một transaction nên mỗi Buyer luôn có đúng một địa chỉ mặc định. */
function set_default_address(PDO $pdo, int $buyerId, int $addressId): void {
    tx($pdo, function () use ($pdo, $buyerId, $addressId) {
        db_one($pdo, "SELECT id FROM buyers WHERE id = ? FOR UPDATE", [$buyerId]);          // tuần tự hóa các lần đổi của cùng Buyer
        if (db_one($pdo, "SELECT id FROM buyer_addresses WHERE id = ? AND buyer_id = ?", [$addressId, $buyerId]) === false) {
            throw new BizError('Địa chỉ không thuộc Buyer này');
        }
        db_exec($pdo, "UPDATE buyer_addresses SET is_default = 0 WHERE buyer_id = ? AND id <> ?", [$buyerId, $addressId]);
        if ($GLOBALS['TEST_PAUSE_DEFAULT_ADDRESS_MS'] > 0) usleep($GLOBALS['TEST_PAUSE_DEFAULT_ADDRESS_MS'] * 1000);
        db_exec($pdo, "UPDATE buyer_addresses SET is_default = 1 WHERE id = ?", [$addressId]);
    });
}

/**
 * UC-B02: xóa địa chỉ. Xóa địa chỉ mặc định thì địa chỉ được thêm gần nhất còn lại thành mặc định, nên Buyer còn
 * địa chỉ thì luôn có đúng một địa chỉ mặc định. Đơn hàng và RFQ lưu bản chụp địa chỉ nên xóa không ảnh hưởng đơn cũ.
 */
function delete_address(PDO $pdo, int $buyerId, int $addressId): void {
    tx($pdo, function () use ($pdo, $buyerId, $addressId) {
        db_one($pdo, "SELECT id FROM buyers WHERE id = ? FOR UPDATE", [$buyerId]);
        $a = db_row($pdo, "SELECT * FROM buyer_addresses WHERE id = ? AND buyer_id = ?", [$addressId, $buyerId]);
        if (!$a) throw new BizError('Địa chỉ không thuộc Buyer này');
        db_exec($pdo, "DELETE FROM buyer_addresses WHERE id = ?", [$addressId]);
        if ((int)$a['is_default'] === 1) {
            db_exec($pdo, "UPDATE buyer_addresses SET is_default = 1 WHERE buyer_id = ? ORDER BY id DESC LIMIT 1", [$buyerId]);
        }
    });
}

/** UC-S04: Supplier kết thúc đợt dư thừa sớm; phần chưa bán trở về tồn kho thường. */
function close_surplus(PDO $pdo, int $surplusId, int $supplierUserId): void {
    tx($pdo, function () use ($pdo, $surplusId, $supplierUserId) {
        $ok = db_exec($pdo, "UPDATE surplus_products sp JOIN products p ON p.id = sp.product_id JOIN suppliers s ON s.id = p.supplier_id
                             SET sp.is_closed = 1, sp.closed_at = NOW() WHERE sp.id = ? AND s.user_id = ? AND sp.is_closed = 0", [$surplusId, $supplierUserId]);
        if ($ok !== 1) throw new BizError('Không tìm thấy đợt dư thừa đang mở của bạn');
    });
}

/** UC-A12 + BR32: Admin ẩn đánh giá vi phạm, điểm của nhà cung cấp tính lại chỉ từ đánh giá đang hiển thị. */
function hide_review(PDO $pdo, int $reviewId, string $reason): void {
    tx($pdo, function () use ($pdo, $reviewId, $reason) {
        $supplierId = db_one($pdo, "SELECT o.supplier_id FROM reviews r JOIN orders o ON o.id = r.order_id WHERE r.id = ? FOR UPDATE", [$reviewId]);
        if ($supplierId === false) throw new BizError('Không tìm thấy đánh giá');
        db_exec($pdo, "UPDATE reviews SET is_hidden = 1, hidden_reason = ? WHERE id = ?", [$reason, $reviewId]);
        recalc_rating($pdo, (int)$supplierId);
    });
}
function recalc_rating(PDO $pdo, int $supplierId): void {
    db_exec($pdo, "UPDATE suppliers s SET
                      rating_count = (SELECT COUNT(*) FROM reviews r JOIN orders o ON o.id = r.order_id WHERE o.supplier_id = s.id AND r.is_hidden = 0),
                      rating_avg   = (SELECT COALESCE(ROUND(AVG(r.rating), 1), 0) FROM reviews r JOIN orders o ON o.id = r.order_id WHERE o.supplier_id = s.id AND r.is_hidden = 0)
                   WHERE s.id = ?", [$supplierId]);
}

/** UC-B14 + BR31: chỉ Buyer của chính đơn, đơn đã hoàn thành, chưa có đánh giá. Người đánh giá không lưu riêng mà là orders.buyer_id. */
function create_review(PDO $pdo, int $orderId, int $buyerUserId, int $rating, ?string $comment): int {
    return tx($pdo, function () use ($pdo, $orderId, $buyerUserId, $rating, $comment) {
        $o = db_row($pdo, "SELECT o.id, o.status, o.supplier_id FROM orders o JOIN buyers b ON b.id = o.buyer_id
                           WHERE o.id = ? AND b.user_id = ? FOR UPDATE", [$orderId, $buyerUserId]);
        if (!$o) throw new BizError('Chỉ Buyer của đơn này mới được đánh giá');
        if ($o['status'] !== 'completed') throw new BizError('Chỉ đánh giá được đơn đã hoàn thành (BR31)');
        if ($rating < 1 || $rating > 5) throw new BizError('Số sao từ 1 đến 5');
        if (db_one($pdo, "SELECT id FROM reviews WHERE order_id = ?", [$orderId]) !== false) throw new BizError('Đơn này đã được đánh giá');
        $id = db_insert($pdo, "INSERT INTO reviews (order_id, rating, comment) VALUES (?, ?, ?)", [$orderId, $rating, $comment]);
        recalc_rating($pdo, (int)$o['supplier_id']);
        return $id;
    });
}

// ----------------------------------------------- gợi ý nhà cung cấp (mục 8.7)
const MATCH_WEIGHTS = ['sp' => 25, 'sl' => 25, 'gia' => 20, 'kv' => 10, 'tg' => 10, 'dg' => 10];

/**
 * Điểm phù hợp của một nguồn hàng với một dòng RFQ. $c gồm: name_match, quality_ok, available, price,
 * same_province, same_region, available_date, rating_avg, rating_count. $line gồm: quantity, target_price, needed_by.
 * $pMin: giá thấp nhất trong các ứng viên (dùng khi Buyer không nhập giá mong muốn).
 */
function match_score(array $c, array $line, ?float $pMin = null): array {
    $s = [];
    $s['sp']  = ($c['name_match'] ? 1.0 : 0.6) * ($c['quality_ok'] ? 1.0 : 0.5);
    $s['sl']  = min(1.0, $c['available'] / $line['quantity']);
    $T = $line['target_price'];
    $P = $c['price'];
    $s['gia'] = $T !== null ? ($P <= $T ? 1.0 : max(0.0, 1 - ($P - $T) / $T)) : ($pMin / $P);
    $s['kv']  = $c['same_province'] ? 1.0 : ($c['same_region'] ? 0.5 : 0.0);
    $late     = (strtotime($c['available_date']) - strtotime($line['needed_by'])) / 86400;
    $s['tg']  = $late <= 0 ? 1.0 : ($late <= 7 ? 0.5 : 0.0);
    $s['dg']  = $c['rating_count'] > 0 ? $c['rating_avg'] / 5 : 0.6;
    $d = 0.0;
    foreach (MATCH_WEIGHTS as $k => $w) $d += $w * $s[$k];
    return ['criteria' => $s, 'score' => round($d, 1), 'raw' => $d];
}
