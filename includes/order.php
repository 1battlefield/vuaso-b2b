<?php
/**
 * Giai đoạn 8: giỏ hàng, đặt hàng, xử lý đơn, thanh toán mô phỏng, hóa đơn
 * (UC-B04 đến B07, UC-S10 đến S12, UC-X02, UC-X06; BR07, BR08, BR10, BR23 đến BR30; mục 7.1, 7.4, 8.4, 8.6).
 *
 * Thứ tự khóa dùng chung để không deadlock giữa đơn giỏ, đơn RFQ và form sửa nông sản:
 *   carts → rfqs → quotations → rfq_items → orders → payments → products (id tăng dần) → surplus_products (id tăng dần).
 * quote_accept() (Giai đoạn 7) và supplier_product_save() (Giai đoạn 5) đi theo cùng chiều.
 *
 * Giữ chỗ (BR24): products.reserved_quantity = tổng số lượng các dòng đơn "Chờ xác nhận" của nông sản, GỒM CẢ phần giá dư thừa;
 * surplus_products.reserved_quantity = tổng riêng phần giá dư thừa của đợt. Xác nhận: trừ tồn kho và số dư, gỡ cả hai phần giữ chỗ.
 */
declare(strict_types=1);

const CART_MAX_ITEMS = 50;
// Tổng đơn, dòng hàng, thanh toán và hóa đơn dùng DECIMAL(15,2), làm tròn đồng.
function check_order_amount(float $amount): void
{
    if ($amount > 9999999999999) {
        throw new BizError('Tổng tiền một đơn vượt 9.999.999.999.999 đ. Hãy giảm số lượng hoặc chia thành nhiều đơn.');
    }
}

const ORDER_QTY_MAX = 999999999;
const ORDER_PER_PAGE = 20;
const ORDER_EPS = 0.005;
const ORDER_FINAL = ['shipping', 'completed', 'rejected', 'cancelled'];

/** Phương thức thanh toán (dùng chung với Giai đoạn 7) */
function order_methods(): array
{
    return RFQ_PAYMENT_METHODS;
}

/**
 * Tài khoản nhận chuyển khoản mô phỏng của sàn (không phải tài khoản thật của Supplier).
 * Website cài trước Giai đoạn 8 chưa có khóa payment trong config vẫn dùng giá trị mặc định này.
 */
function order_transfer_account(): array
{
    return (array)config('payment.transfer_account', []) + [
        'bank' => 'Ngân hàng mô phỏng VuaSo Bank', 'number' => '0000 1234 5678', 'holder' => 'CONG TY VUASO (MO PHONG)',
    ];
}

// ===================================================================== người thao tác

/**
 * Người đang thao tác, vai trò lấy từ database theo id trong phiên (không tin dữ liệu gửi lên).
 * Supplier phải đang hoạt động và đã duyệt (BR02); Buyer phải đang hoạt động.
 */
function order_actor(PDO $pdo, int $userId): array
{
    $role = (string)db_one($pdo, 'SELECT r.code FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$userId]);
    if ($role === ROLE_BUYER) {
        $b = buyer_ctx($pdo, $userId);
        return ['role' => 'buyer', 'user_id' => $userId, 'buyer_id' => (int)$b['id'], 'supplier_id' => 0, 'name' => (string)$b['business_name']];
    }
    if ($role === ROLE_SUPPLIER) {
        $s = supplier_ctx($pdo, $userId);
        return ['role' => 'supplier', 'user_id' => $userId, 'buyer_id' => 0, 'supplier_id' => (int)$s['id'], 'name' => (string)$s['business_name']];
    }
    if ($role === ROLE_ADMIN && db_one($pdo, "SELECT status FROM users WHERE id = ?", [$userId]) === 'active') {
        return ['role' => 'admin', 'user_id' => $userId, 'buyer_id' => 0, 'supplier_id' => 0, 'name' => 'Quản trị viên'];
    }
    throw new BizError('Tài khoản không có quyền thao tác đơn hàng.');
}

// ===================================================================== giỏ hàng (UC-B04)

/** Id giỏ của Buyer, khóa dòng giỏ (mọi thao tác ghi vào giỏ và đặt hàng khóa dòng này trước). */
function cart_lock(PDO $pdo, int $buyerId): int
{
    // Khóa dòng có sẵn trước; INSERT IGNORE trên dòng đã có lấy khóa S, hai phiên cùng giữ S rồi cùng xin X sẽ deadlock
    $id = db_one($pdo, 'SELECT id FROM carts WHERE buyer_id = ? FOR UPDATE', [$buyerId]);
    if ($id === false) {
        db_exec($pdo, 'INSERT IGNORE INTO carts (buyer_id) VALUES (?)', [$buyerId]);
        $id = db_one($pdo, 'SELECT id FROM carts WHERE buyer_id = ? FOR UPDATE', [$buyerId]);
    }
    return (int)$id;
}

/** Dòng nông sản kèm cờ hiện công khai (catalog_visible_sql) */
function order_product_rows(PDO $pdo, array $ids, bool $latest = false): array
{
    if ($ids === []) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    // $latest: câu đọc có khóa (bản mới nhất); câu đọc thường trong transaction thấy snapshot có trước lúc chờ khóa nông sản
    $rows = db_all($pdo, "SELECT p.*, s.business_name AS supplier_name, s.slug AS supplier_slug, (" . catalog_visible_sql() . ") AS is_public
                          FROM products p JOIN suppliers s ON s.id = p.supplier_id JOIN users u ON u.id = s.user_id
                          JOIN categories c ON c.id = p.category_id LEFT JOIN categories cp ON cp.id = c.parent_id
                          WHERE p.id IN ($in)" . ($latest ? ' LOCK IN SHARE MODE' : ''), array_map('intval', array_values($ids)));
    return array_column($rows, null, 'id');
}

/** Giá của q đơn vị: cùng một hàm cho giỏ, trang đặt hàng và lúc đặt (BR07, BR10) */
function cart_quote(PDO $pdo, array $p, ?array $poolRow, float $q, bool $latest = false): array
{
    $sellable = $poolRow !== null && (int)$poolRow['sellable'] === 1;
    return pricing_quote($p, pricing_tiers($pdo, (int)$p['id'], $latest), $sellable ? $poolRow : null, $q, $poolRow);
}

/** Thêm vào giỏ; cùng nông sản thì cộng vào dòng cũ. Trả về số lượng mới của dòng. */
function cart_add(PDO $pdo, int $userId, int $productId, string $qtyRaw): float
{
    return tx($pdo, function () use ($pdo, $userId, $productId, $qtyRaw): float {
        $b = buyer_ctx($pdo, $userId);
        $cartId = cart_lock($pdo, (int)$b['id']);
        $p = order_product_rows($pdo, [$productId])[$productId] ?? null;
        if ($p === null || (int)$p['is_public'] !== 1) {
            throw new BizError('Nông sản không còn được bán.');
        }
        [$q, $err] = qty_parse($qtyRaw, (string)$p['unit']);
        if ($q === null) {
            throw new BizError($err);
        }
        // Đọc có khóa: câu đọc thường trong REPEATABLE READ thấy snapshot tạo từ trước lúc chờ khóa giỏ (buyer_ctx), có thể đã cũ
        $old = db_row($pdo, 'SELECT id, quantity FROM cart_items WHERE cart_id = ? AND product_id = ? FOR UPDATE', [$cartId, $productId]);
        $new = round($q + ($old !== null ? (float)$old['quantity'] : 0.0), 2);
        if ($new > ORDER_QTY_MAX) {
            throw new BizError('Số lượng quá lớn.');
        }
        if ($old === null && count(db_all($pdo, 'SELECT id FROM cart_items WHERE cart_id = ? FOR UPDATE', [$cartId])) >= CART_MAX_ITEMS) {
            throw new BizError('Giỏ hàng có tối đa ' . CART_MAX_ITEMS . ' nông sản. Hãy đặt hoặc bỏ bớt trước.');
        }
        $quote = cart_quote($pdo, $p, supplier_surplus_pool_row($pdo, $productId), $new);
        $avg = round($quote['average'], 2);
        if ($old === null) {
            db_exec($pdo, 'INSERT INTO cart_items (cart_id, product_id, quantity, added_unit_price) VALUES (?, ?, ?, ?)', [$cartId, $productId, $new, $avg]);
        } else {
            db_exec($pdo, 'UPDATE cart_items SET quantity = ?, added_unit_price = ? WHERE id = ?', [$new, $avg, (int)$old['id']]);
        }
        return $new;
    });
}

/** Đổi số lượng một dòng giỏ (giá lúc đổi được lưu lại làm mốc so sánh) */
function cart_update(PDO $pdo, int $userId, int $itemId, string $qtyRaw, ?string $previous = null): array
{
    return tx($pdo, function () use ($pdo, $userId, $itemId, $qtyRaw, $previous): array {
        $b = buyer_ctx($pdo, $userId);
        $cartId = cart_lock($pdo, (int)$b['id']);
        $it = db_row($pdo, 'SELECT * FROM cart_items WHERE id = ? AND cart_id = ? FOR UPDATE', [$itemId, $cartId]);
        if ($it === null) {
            throw new BizError('Không tìm thấy dòng này trong giỏ của bạn.');
        }
        if ($previous !== null && $previous !== qty_raw((float)$it['quantity'])) {
            throw new BizError('Số lượng đã đổi ở cửa sổ khác. Hãy xem lại trước khi cập nhật.');
        }
        $pid = (int)$it['product_id'];
        $p = order_product_rows($pdo, [$pid])[$pid];
        if ((int)$p['is_public'] !== 1) {
            throw new BizError('Nông sản không còn được bán, chỉ bỏ khỏi giỏ được.');
        }
        [$q, $err] = qty_parse($qtyRaw, (string)$p['unit']);
        if ($q === null) {
            throw new BizError($err);
        }
        if ($q > ORDER_QTY_MAX) {
            throw new BizError('Số lượng quá lớn.');
        }
        $quote = cart_quote($pdo, $p, supplier_surplus_pool_row($pdo, $pid), $q);
        db_exec($pdo, 'UPDATE cart_items SET quantity = ?, added_unit_price = ? WHERE id = ?', [$q, round($quote['average'], 2), $itemId]);
        return $quote;
    });
}

function cart_remove(PDO $pdo, int $userId, int $itemId, ?string $previous = null): void
{
    tx($pdo, function () use ($pdo, $userId, $itemId, $previous): void {
        $b = buyer_ctx($pdo, $userId);
        $cartId = cart_lock($pdo, (int)$b['id']);
        if ($previous !== null) {
            $current = db_one($pdo, 'SELECT quantity FROM cart_items WHERE id = ? AND cart_id = ? FOR UPDATE', [$itemId, $cartId]);
            if ($current !== null && $previous !== qty_raw((float)$current)) {
                throw new BizError('Số lượng đã đổi ở cửa sổ khác. Hãy xem lại trước khi bỏ sản phẩm.');
            }
        }
        if (db_exec($pdo, 'DELETE FROM cart_items WHERE id = ? AND cart_id = ?', [$itemId, $cartId]) !== 1) {
            throw new BizError('Không tìm thấy dòng này trong giỏ của bạn.');
        }
    });
}

/**
 * Nội dung giỏ, nhóm theo nhà cung cấp, giá tính lại ở server (UC-X01, UC-X02: chỉ cảnh báo).
 * changed: đơn giá bình quân (làm tròn tới đồng) khác lúc thêm/sửa.
 */
function cart_view(PDO $pdo, int $buyerId): array
{
    $items = db_all($pdo, 'SELECT ci.* FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.buyer_id = ? ORDER BY ci.id', [$buyerId]);
    $products = order_product_rows($pdo, array_column($items, 'product_id'));
    $groups = [];
    foreach ($items as $it) {
        $p = $products[(int)$it['product_id']];
        $q = (float)$it['quantity'];
        $line = ['item_id' => (int)$it['id'], 'product' => $p, 'qty' => $q, 'public' => (int)$p['is_public'] === 1,
                 'added' => (float)$it['added_unit_price'], 'quote' => null, 'changed' => false, 'ok' => false];
        if ($line['public']) {
            $line['quote'] = cart_quote($pdo, $p, supplier_surplus_pool_row($pdo, (int)$p['id']), $q);
            $line['changed'] = round($line['quote']['average']) != round($line['added']);
            $line['ok'] = $line['quote']['ok'];
        }
        $sid = (int)$p['supplier_id'];
        $groups[$sid] ??= ['supplier_id' => $sid, 'supplier_name' => (string)$p['supplier_name'], 'supplier_slug' => (string)$p['supplier_slug'], 'lines' => [], 'total' => 0.0];
        $groups[$sid]['lines'][] = $line;
        $groups[$sid]['total'] += $line['quote']['total'] ?? 0.0;
    }
    ksort($groups);
    return array_values($groups);
}

/** Số dòng trong giỏ (hiện trên menu) */
function cart_count(PDO $pdo, int $buyerId): int
{
    return (int)db_one($pdo, 'SELECT COUNT(*) FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.buyer_id = ?', [$buyerId]);
}

// ===================================================================== đặt hàng (UC-B05)

function delivery_fingerprint(array $a): string
{
    return hash('sha256', serialize([(string)$a['receiver_name'], (string)$a['receiver_phone'],
        (int)$a['province_id'], (string)$a['address_line']]));
}

/**
 * Đặt hàng từ giỏ: một transaction, mỗi nhà cung cấp một đơn "Chờ xác nhận" (BR23); một dòng lỗi thì rollback tất cả (mục 6.5, 4a).
 * $seen[item_id] = 'số lượng|thành tiền' đúng như trang đặt hàng đã hiện: giỏ khác đi (phiên khác vừa đặt, vừa sửa giỏ)
 * hoặc thành tiền tính lại khác (làm tròn tới đồng) thì không đặt (4b). Giá gửi lên chỉ để so, không bao giờ dùng để tính (BR07).
 * $lineErrors nhận lỗi theo dòng giỏ; dòng đổi giá được cập nhật giá mới vào giỏ sau khi rollback.
 * @return list<int> id các đơn
 */
function order_place(PDO $pdo, int $userId, array $seen, int $addressId, string $method, array $notes, array &$lineErrors = [], ?string $deliverySeen = null): array
{
    $lineErrors = [];
    $priceUpdates = [];
    try {
        return tx($pdo, function () use ($pdo, $userId, $seen, $addressId, $method, $notes, &$lineErrors, &$priceUpdates, $deliverySeen): array {
            $lineErrors = $priceUpdates = [];   // tx() có thể chạy lại
            $b = buyer_ctx($pdo, $userId);
            $bid = (int)$b['id'];
            $cartId = cart_lock($pdo, $bid);
            if (!isset(order_methods()[$method])) {
                throw new BizError('Phương thức thanh toán không hợp lệ.');
            }
            $addr = db_row($pdo, 'SELECT * FROM buyer_addresses WHERE id = ? AND buyer_id = ? LOCK IN SHARE MODE', [$addressId, $bid]);
            if ($addr === null) {
                throw new BizError('Hãy chọn địa chỉ nhận hàng trong sổ địa chỉ của bạn.');
            }
            if ($deliverySeen !== null && $deliverySeen !== delivery_fingerprint($addr)) {
                throw new BizError('Thông tin nhận hàng đã thay đổi hoặc trang đã hết hạn. Hãy kiểm tra lại trước khi đặt.');
            }
            // Đọc có khóa (bản mới nhất): phiên khác vừa đặt cùng giỏ thì ở đây thấy giỏ đã trống / đã đổi, không đặt lần hai
            $items = db_all($pdo, 'SELECT * FROM cart_items WHERE cart_id = ? ORDER BY product_id FOR UPDATE', [$cartId]);
            if ($items === []) {
                throw new BizError('Giỏ hàng đang trống. Có thể đơn đã được đặt ở một phiên khác; hãy xem mục Đơn hàng.');
            }
            $sig = [];
            foreach ($items as $it) {
                $sig[(int)$it['id']] = qty_raw((float)$it['quantity']);
            }
            $seenQty = [];
            foreach ($seen as $id => $v) {
                $seenQty[(int)$id] = explode('|', (string)$v)[0];
            }
            ksort($sig);
            ksort($seenQty);
            if ($sig !== $seenQty) {
                throw new BizError('Giỏ hàng vừa thay đổi (ở trang khác hoặc phiên khác). Hãy xem lại giỏ trước khi đặt.');
            }

            // Khóa toàn bộ nông sản theo id tăng dần, rồi mới tới các đợt dư thừa (thứ tự khóa chung). Tồn kho, giữ chỗ, giá lấy
            // từ câu đọc có khóa (bản mới nhất); cờ hiện công khai và tên nhà cung cấp lấy từ order_product_rows().
            $ids = array_map('intval', array_column($items, 'product_id'));
            $in = implode(',', array_fill(0, count($ids), '?'));
            $locked = array_column(db_all($pdo, "SELECT * FROM products WHERE id IN ($in) ORDER BY id FOR UPDATE", $ids), null, 'id');
            $pools = [];
            foreach (db_all($pdo, "SELECT *, (start_at <= NOW() AND is_hidden = 0) AS sellable FROM surplus_products
                                   WHERE product_id IN ($in) AND is_closed = 0 AND end_at > NOW() AND remaining_quantity > 0
                                   ORDER BY id FOR UPDATE", $ids) as $sp) {
                $pools[(int)$sp['product_id']] ??= $sp;
            }
            $products = order_product_rows($pdo, $ids, true);
            foreach ($products as $pid => $row) {
                $products[$pid] = $locked[$pid] + $row;
            }

            $groups = [];
            foreach ($items as $it) {
                $iid = (int)$it['id'];
                $p = $products[(int)$it['product_id']];
                $q = (float)$it['quantity'];
                $name = (string)$p['name'];
                if ((int)$p['is_public'] !== 1) {
                    $lineErrors[$iid] = "$name không còn được bán. Hãy bỏ khỏi giỏ.";
                    continue;
                }
                [$okQty, $err] = qty_parse(qty_raw($q), (string)$p['unit']);
                if ($okQty === null) {
                    $lineErrors[$iid] = "$name: $err";
                    continue;
                }
                $quote = cart_quote($pdo, $p, $pools[(int)$p['id']] ?? null, $q, true);
                if (!$quote['ok']) {
                    $lineErrors[$iid] = "$name: " . implode(' ', $quote['issues']);
                    continue;
                }
                $seenTotal = explode('|', (string)$seen[$iid] . '|')[1];
                if ((string)(int)round($quote['total']) !== $seenTotal) {
                    $lineErrors[$iid] = "$name: giá vừa thay đổi, thành tiền mới là " . money($quote['total']) . '. Hãy xem lại rồi đặt.';
                    $priceUpdates[$iid] = round($quote['average'], 2);
                    continue;
                }
                $groups[(int)$p['supplier_id']][] = ['item' => $it, 'p' => $p, 'q' => $q, 'quote' => $quote, 'pool' => $pools[(int)$p['id']] ?? null];
            }
            if ($lineErrors !== []) {
                throw new BizError('Chưa đặt đơn nào: ' . count($lineErrors) . ' dòng cần xem lại.');
            }

            ksort($groups);
            $orderIds = [];
            foreach ($groups as $sid => $rows) {
                $total = 0.0;
                foreach ($rows as $r) {
                    $total += $r['quote']['total'];
                }
                check_order_amount($total);
                $note = clean_text((string)($notes[$sid] ?? ''));
                if (str_length($note) > 1000) {
                    throw new BizError('Ghi chú cho mỗi nhà cung cấp tối đa 1.000 ký tự.');
                }
                $oid = db_insert($pdo, "INSERT INTO orders (code, buyer_id, supplier_id, source, status, payment_method, payment_status,
                                          receiver_name, receiver_phone, delivery_province_id, delivery_address_line, total_amount, buyer_note)
                                        VALUES (?, ?, ?, 'cart', 'pending', ?, 'unpaid', ?, ?, ?, ?, ?, ?)",
                    [rfq_temp_code(), $bid, $sid, $method, $addr['receiver_name'], $addr['receiver_phone'], (int)$addr['province_id'],
                     $addr['address_line'], $total, $note !== '' ? $note : null]);
                $code = doc_code($pdo, 'orders', 'DH', $oid);
                foreach ($rows as $r) {
                    $p = $r['p'];
                    $pid = (int)$p['id'];
                    $held = $r['pool'] !== null && (int)$r['pool']['sellable'] !== 1 ? supplier_surplus_pool($r['pool']) : 0.0;
                    foreach ($r['quote']['lines'] as $l) {
                        $sp = $l['type'] === 'surplus' ? (int)$r['pool']['id'] : null;
                        db_exec($pdo, 'INSERT INTO order_details (order_id, product_id, category_id, surplus_id, product_name, unit, quantity, unit_price, price_type, line_total)
                                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                            [$oid, $pid, (int)$p['category_id'], $sp, $p['name'], $p['unit'], $l['qty'], $l['price'], $l['type'], $l['total']]);
                        if ($sp !== null && db_exec($pdo, 'UPDATE surplus_products SET reserved_quantity = reserved_quantity + ?
                                                           WHERE id = ? AND remaining_quantity - reserved_quantity >= ? - 0.001', [$l['qty'], $sp, $l['qty']]) !== 1) {
                            throw new BizError("{$p['name']}: số dư ưu đãi vừa thay đổi, hãy xem lại giỏ.");
                        }
                    }
                    // Giữ chỗ bằng câu lệnh có điều kiện: lớp chặn cuối, kể cả khi hai request cùng lúc (BR08, 4c)
                    if (db_exec($pdo, 'UPDATE products SET reserved_quantity = reserved_quantity + ?
                                       WHERE id = ? AND stock_quantity - reserved_quantity - ? >= ? - 0.001', [$r['q'], $pid, $held, $r['q']]) !== 1) {
                        throw new BizError("{$p['name']}: không đủ số lượng có thể đặt.");
                    }
                }
                db_exec($pdo, "INSERT INTO payments (order_id, method, amount, status) VALUES (?, ?, ?, 'unpaid')", [$oid, $method, $total]);
                order_history($pdo, $oid, null, 'pending', $userId, 'Đặt hàng từ giỏ');
                notify($pdo, (int)db_one($pdo, 'SELECT user_id FROM suppliers WHERE id = ?', [$sid]), 'order_new', "Đơn hàng mới $code",
                    "{$b['business_name']} vừa đặt đơn " . money($total) . '.', "supplier/orders.php?id=$oid");
                activity_log($pdo, $userId, 'order.create', 'order', $oid, "Đặt đơn $code");
                $orderIds[] = $oid;
            }
            $itemIds = array_map('intval', array_column($items, 'id'));
            db_exec($pdo, 'DELETE FROM cart_items WHERE cart_id = ? AND id IN (' . implode(',', array_fill(0, count($itemIds), '?')) . ')',
                array_merge([$cartId], $itemIds));
            return $orderIds;
        });
    } catch (BizError $e) {
        foreach ($priceUpdates as $iid => $avg) {   // sau rollback: lưu giá mới làm mốc, lần bấm sau là Buyer đã xem giá mới
            db_exec($pdo, 'UPDATE cart_items SET added_unit_price = ? WHERE id = ?', [$avg, $iid]);
        }
        throw $e;
    }
}

// ===================================================================== máy trạng thái (BR25 đến BR28, mục 7.1)

/**
 * Lý do không được làm $action trên đơn $o với vai trò $role; null nếu được.
 * action: confirm | reject | prepare | ship | complete | cancel. Bảng quyền hủy đủ 11 trường hợp của mục 7.1.
 */
function order_action_denied(string $role, string $action, array $o): ?string
{
    $s = (string)$o['status'];
    $pay = (string)$o['payment_status'];
    $prepaid = $o['payment_method'] !== 'cod';
    $supplierStep = ['confirm' => 'pending', 'reject' => 'pending', 'prepare' => 'confirmed', 'ship' => 'preparing', 'complete' => 'shipping'];
    if (isset($supplierStep[$action])) {
        if ($role !== 'supplier') {
            return 'Chỉ nhà cung cấp của đơn được làm thao tác này.';
        }
        if ($s !== $supplierStep[$action]) {
            return 'Đơn đang ở trạng thái "' . label_text(ORDER_STATUS_LABELS, $s) . '", không làm được thao tác này.';
        }
        if ($action === 'ship' && $prepaid && $pay !== 'paid') {
            return 'Đơn trả trước chưa thanh toán, chưa được chuyển Đang giao (BR28).';
        }
        return null;
    }
    if ($action !== 'cancel') {
        return 'Thao tác không hợp lệ.';
    }
    if (in_array($s, ORDER_FINAL, true)) {
        return 'Đơn ở trạng thái "' . label_text(ORDER_STATUS_LABELS, $s) . '" không hủy được.';
    }
    if (in_array($pay, ['processing', 'pending_verification'], true)) {
        return 'Thanh toán đang chờ kết quả hoặc chờ đối soát; cần có kết quả rồi mới hủy được.';
    }
    if ($role === 'buyer') {
        if ($s === 'pending' || ($s === 'confirmed' && in_array($pay, ['unpaid', 'failed'], true))) {
            return null;
        }
        return $s === 'confirmed' ? 'Đơn đã thanh toán; hãy liên hệ nhà cung cấp hoặc quản trị viên để hủy.'
                                  : 'Đơn đang chuẩn bị, Buyer không tự hủy được; hãy liên hệ nhà cung cấp.';
    }
    if ($role === 'supplier') {
        return $s === 'pending' ? 'Đơn đang chờ xác nhận: dùng "Từ chối" kèm lý do.' : null;
    }
    return $role === 'admin' ? null : 'Vai trò không hợp lệ.';
}

function order_history(PDO $pdo, int $orderId, ?string $from, string $to, ?int $userId, ?string $note): void
{
    db_exec($pdo, 'INSERT INTO order_status_histories (order_id, from_status, to_status, changed_by, note) VALUES (?, ?, ?, ?, ?)',
        [$orderId, $from, $to, $userId, $note]);
}

/** Đơn mà người thao tác được thấy; của người khác thì null (trang trả 404, không lộ dữ liệu) */
function order_find(PDO $pdo, array $actor, int $orderId): ?array
{
    [$where, $param] = order_scope($actor);
    return db_row($pdo, "SELECT o.*, s.user_id AS supplier_user_id, s.business_name AS supplier_name, b.user_id AS buyer_user_id,
                                b.business_name AS buyer_name, pr.name AS province_name
                         FROM orders o JOIN suppliers s ON s.id = o.supplier_id JOIN buyers b ON b.id = o.buyer_id
                         JOIN provinces pr ON pr.id = o.delivery_province_id
                         WHERE o.id = ? AND $where", array_merge([$orderId], $param));
}

/** Điều kiện chủ sở hữu theo vai trò (BR04) */
function order_scope(array $actor, string $alias = 'o'): array
{
    return match ($actor['role']) {
        'buyer'    => ["$alias.buyer_id = ?", [(int)$actor['buyer_id']]],
        'supplier' => ["$alias.supplier_id = ?", [(int)$actor['supplier_id']]],
        default    => ['1 = 1', []],
    };
}

/**
 * Khóa đơn theo thứ tự chung. Đơn RFQ: đọc quotation_id → rfq_id (hai cột không đổi sau khi tạo đơn), khóa rfqs → quotations →
 * rfq_items trước, rồi mới khóa đơn và kiểm tra lại (góp ý A3). Đơn không thuộc người thao tác: báo như không tồn tại.
 */
function order_lock(PDO $pdo, array $actor, int $orderId, bool $withRfq = false): array
{
    if ($withRfq) {
        $qid = db_one($pdo, "SELECT quotation_id FROM orders WHERE id = ? AND source = 'rfq'", [$orderId]);
        if ($qid !== false && $qid !== null) {
            $rid = (int)db_one($pdo, 'SELECT rfq_id FROM quotations WHERE id = ?', [(int)$qid]);
            db_one($pdo, 'SELECT id FROM rfqs WHERE id = ? FOR UPDATE', [$rid]);
            db_one($pdo, 'SELECT id FROM quotations WHERE id = ? FOR UPDATE', [(int)$qid]);
            db_all($pdo, 'SELECT id FROM rfq_items WHERE rfq_id = ? ORDER BY id FOR UPDATE', [$rid]);
        }
    }
    [$where, $param] = order_scope($actor);
    // Chỉ khóa dòng đơn: JOIN suppliers/buyers ... FOR UPDATE khóa X cả hai dòng đó, đụng khóa S của khóa ngoại khi đặt hàng /
    // chấp nhận báo giá cùng nông sản (họ khóa products trước) → deadlock. user_id của hai bên không đổi nên đọc thường.
    $o = db_row($pdo, "SELECT o.* FROM orders o WHERE o.id = ? AND $where FOR UPDATE", array_merge([$orderId], $param));
    if ($o === null) {
        throw new BizError('Không tìm thấy đơn hàng của bạn.');
    }
    $o['supplier_user_id'] = (int)db_one($pdo, 'SELECT user_id FROM suppliers WHERE id = ?', [(int)$o['supplier_id']]);
    $o['buyer_user_id'] = (int)db_one($pdo, 'SELECT user_id FROM buyers WHERE id = ?', [(int)$o['buyer_id']]);
    return $o;
}

/** Lần thanh toán mới nhất của đơn, khóa dòng */
function order_payment_lock(PDO $pdo, int $orderId): array
{
    return db_row($pdo, 'SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE', [$orderId]);
}

/** Số lượng theo nông sản (id tăng dần) và theo đợt dư thừa của các dòng đơn */
function order_quantities(PDO $pdo, int $orderId, bool $deductedOnly = false): array
{
    $byProduct = [];
    $bySurplus = [];
    foreach (db_all($pdo, 'SELECT product_id, surplus_id, quantity FROM order_details WHERE order_id = ? AND product_id IS NOT NULL'
        . ($deductedOnly ? ' AND stock_deducted = 1' : '') . ' ORDER BY id', [$orderId]) as $d) {
        $byProduct[(int)$d['product_id']] = round(($byProduct[(int)$d['product_id']] ?? 0) + (float)$d['quantity'], 2);
        if ($d['surplus_id'] !== null) {
            $bySurplus[(int)$d['surplus_id']] = round(($bySurplus[(int)$d['surplus_id']] ?? 0) + (float)$d['quantity'], 2);
        }
    }
    ksort($byProduct);
    ksort($bySurplus);
    return [$byProduct, $bySurplus];
}

/**
 * UC-S10: Supplier xác nhận đơn chờ: trừ tồn kho và số dư, gỡ giữ chỗ (BR24). Đợt dư thừa có số dư về 0 thì kết thúc ngay (BR11).
 * Nông sản tạm ngừng vẫn xác nhận được; nông sản bị Admin ẩn thì không, chỉ từ chối được (thống nhất với quote_accept).
 */
function order_confirm(PDO $pdo, int $userId, int $orderId): void
{
    tx($pdo, function () use ($pdo, $userId, $orderId): void {
        $actor = order_actor($pdo, $userId);
        $o = order_lock($pdo, $actor, $orderId);
        if (($deny = order_action_denied($actor['role'], 'confirm', $o)) !== null) {
            throw new BizError($deny);
        }
        [$byProduct, $bySurplus] = order_quantities($pdo, $orderId);
        foreach ($byProduct as $pid => $q) {
            $p = db_row($pdo, 'SELECT name, is_hidden FROM products WHERE id = ? FOR UPDATE', [$pid]);
            if ((int)$p['is_hidden'] === 1) {
                throw new BizError("Nông sản {$p['name']} đang bị quản trị viên ẩn nên chưa xác nhận được đơn; bạn có thể từ chối đơn kèm lý do.");
            }
        }
        foreach ($byProduct as $pid => $q) {
            if (db_exec($pdo, 'UPDATE products SET stock_quantity = stock_quantity - ?, reserved_quantity = reserved_quantity - ?
                               WHERE id = ? AND stock_quantity >= ? - 0.001 AND reserved_quantity >= ? - 0.001', [$q, $q, $pid, $q, $q]) !== 1) {
                throw new BizError('Tồn kho không khớp số giữ chỗ của đơn; kiểm tra lại tồn kho rồi thử lại.');   // chỉ khi dữ liệu bị sửa ngoài hệ thống
            }
        }
        foreach ($bySurplus as $sid => $q) {
            db_one($pdo, 'SELECT id FROM surplus_products WHERE id = ? FOR UPDATE', [$sid]);
            if (db_exec($pdo, 'UPDATE surplus_products SET remaining_quantity = remaining_quantity - ?, reserved_quantity = reserved_quantity - ?
                               WHERE id = ? AND reserved_quantity >= ? - 0.001', [$q, $q, $sid, $q]) !== 1) {
                throw new BizError('Số dư đợt dư thừa không khớp số giữ chỗ của đơn.');
            }
            db_exec($pdo, 'UPDATE surplus_products SET is_closed = 1, closed_at = NOW() WHERE id = ? AND is_closed = 0 AND remaining_quantity <= 0', [$sid]);
        }
        db_exec($pdo, 'UPDATE order_details SET stock_deducted = 1 WHERE order_id = ? AND product_id IS NOT NULL', [$orderId]);
        db_exec($pdo, "UPDATE orders SET status = 'confirmed', confirmed_at = NOW() WHERE id = ?", [$orderId]);
        order_history($pdo, $orderId, 'pending', 'confirmed', $userId, 'Nhà cung cấp xác nhận, đã trừ tồn kho');
        notify($pdo, (int)$o['buyer_user_id'], 'order_status', "Đơn {$o['code']} đã được xác nhận",
            $o['payment_method'] === 'cod' ? 'Nhà cung cấp đã xác nhận đơn hàng.' : 'Nhà cung cấp đã xác nhận đơn hàng. Bạn có thể thanh toán ngay.',
            "buyer/orders.php?id=$orderId");
        activity_log($pdo, $userId, 'order.confirm', 'order', $orderId, "Xác nhận đơn {$o['code']}");
    });
}

/**
 * UC-S10 bước 3: confirmed → preparing → shipping → completed (BR25, BR28).
 * Hoàn thành đơn COD phải kèm xác nhận đã thu tiền: thanh toán chuyển Đã thanh toán và tạo hóa đơn (BR30).
 */
function order_advance(PDO $pdo, int $userId, int $orderId, string $action, bool $cashCollected = false): string
{
    return tx($pdo, function () use ($pdo, $userId, $orderId, $action, $cashCollected): string {
        $actor = order_actor($pdo, $userId);
        $o = order_lock($pdo, $actor, $orderId);
        if (!in_array($action, ['prepare', 'ship', 'complete'], true)) {
            throw new BizError('Thao tác không hợp lệ.');
        }
        if (($deny = order_action_denied($actor['role'], $action, $o)) !== null) {
            throw new BizError($deny);
        }
        $to = ['prepare' => 'preparing', 'ship' => 'shipping', 'complete' => 'completed'][$action];
        if ($to === 'completed') {
            $pay = order_payment_lock($pdo, $orderId);
            if ($o['payment_method'] === 'cod') {
                if (!$cashCollected) {
                    throw new BizError('Đơn COD: hãy xác nhận đã thu tiền khi chuyển Hoàn thành (BR28).');
                }
                if ($pay['status'] !== 'unpaid') {
                    throw new BizError('Thanh toán của đơn không ở trạng thái chờ thu tiền.');
                }
                db_exec($pdo, "UPDATE payments SET status = 'paid', paid_at = NOW(), verified_by = ?, verified_at = NOW(), note = 'Thu tiền khi giao hàng' WHERE id = ?",
                    [$userId, (int)$pay['id']]);
                db_exec($pdo, "UPDATE orders SET payment_status = 'paid' WHERE id = ?", [$orderId]);
                invoice_issue($pdo, $orderId, (int)$pay['id']);
            } elseif ($pay['status'] !== 'paid') {
                throw new BizError('Đơn trả trước chưa thanh toán (BR28).');
            }
        }
        $stamp = ['preparing' => '', 'shipping' => ', shipped_at = NOW()', 'completed' => ', completed_at = NOW()'][$to];
        db_exec($pdo, "UPDATE orders SET status = ?$stamp WHERE id = ?", [$to, $orderId]);
        order_history($pdo, $orderId, (string)$o['status'], $to, $userId, $to === 'completed' && $o['payment_method'] === 'cod' ? 'Đã giao và thu tiền' : null);
        notify($pdo, (int)$o['buyer_user_id'], $to === 'completed' ? 'order_completed' : 'order_status',
            "Đơn {$o['code']}: " . label_text(ORDER_STATUS_LABELS, $to), 'Trạng thái mới: ' . label_text(ORDER_STATUS_LABELS, $to) . '.', "buyer/orders.php?id=$orderId");
        activity_log($pdo, $userId, 'order.' . $action, 'order', $orderId, "Đơn {$o['code']}: " . label_text(ORDER_STATUS_LABELS, $to));
        return $to;
    });
}

/**
 * Từ chối (Supplier, đơn chờ xác nhận) hoặc hủy đơn theo bảng quyền hủy (BR26, BR27). Trả về rejected | cancelled.
 * - Từ "Chờ xác nhận": trả chỗ giữ của nông sản và của đợt dư thừa, tồn kho không đổi.
 * - Từ "Đã xác nhận", "Đang chuẩn bị": hoàn tồn kho; phần giá dư thừa chỉ hoàn số dư cho đợt CHƯA kết thúc
 *   (chưa kết thúc sớm và chưa hết hạn); đợt đã kết thúc (kể cả vì số dư về 0) thì vẫn kết thúc, phần đó về tồn kho bán giá thường.
 * - Đơn RFQ: trừ lại số lượng đã chốt của dòng RFQ; RFQ đã chốt đủ, đóng hay hết hạn thì giữ nguyên trạng thái (mục 7.1).
 * - Thanh toán: chưa thu tiền → Đã hủy; đã thu → Đã hoàn tiền (mô phỏng); hóa đơn → Đã hủy, không xóa (BR30).
 */
function order_cancel(PDO $pdo, int $userId, int $orderId, string $action, string $reason): string
{
    return tx($pdo, function () use ($pdo, $userId, $orderId, $action, $reason): string {
        $actor = order_actor($pdo, $userId);
        $o = order_lock($pdo, $actor, $orderId, true);
        if (!in_array($action, ['reject', 'cancel'], true)) {
            throw new BizError('Thao tác không hợp lệ.');
        }
        if (($deny = order_action_denied($actor['role'], $action, $o)) !== null) {
            throw new BizError($deny);
        }
        $reason = clean_text($reason);
        if (str_length($reason) > 255) {
            throw new BizError('Lý do tối đa 255 ký tự.');
        }
        if ($reason === '') {
            if ($actor['role'] === 'buyer' && $o['status'] === 'pending') {
                $reason = 'Buyer hủy khi đơn đang chờ xác nhận';
            } else {
                throw new BizError($action === 'reject' ? 'Hãy nhập lý do từ chối.' : 'Hãy nhập lý do hủy.');
            }
        }
        $new = $action === 'reject' ? 'rejected' : 'cancelled';

        if ($o['source'] === 'rfq') {
            foreach (db_all($pdo, 'SELECT qi.rfq_item_id, qi.quantity FROM order_details d JOIN quotation_items qi ON qi.id = d.quotation_item_id
                                   WHERE d.order_id = ? ORDER BY qi.rfq_item_id', [$orderId]) as $r) {
                if (db_exec($pdo, 'UPDATE rfq_items SET fulfilled_quantity = fulfilled_quantity - ? WHERE id = ? AND fulfilled_quantity >= ? - 0.001',
                    [(float)$r['quantity'], (int)$r['rfq_item_id'], (float)$r['quantity']]) !== 1) {
                    throw new BizError('Số lượng đã chốt của RFQ không khớp đơn.');
                }
            }
        }
        if ($o['status'] === 'pending') {
            [$byProduct, $bySurplus] = order_quantities($pdo, $orderId);
            foreach ($byProduct as $pid => $q) {
                db_exec($pdo, 'UPDATE products SET reserved_quantity = GREATEST(0, reserved_quantity - ?) WHERE id = ?', [$q, $pid]);
            }
            foreach ($bySurplus as $sid => $q) {
                db_exec($pdo, 'UPDATE surplus_products SET reserved_quantity = GREATEST(0, reserved_quantity - ?) WHERE id = ?', [$q, $sid]);
            }
        } else {
            [$byProduct, $bySurplus] = order_quantities($pdo, $orderId, true);
            foreach ($byProduct as $pid => $q) {
                db_exec($pdo, 'UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?', [$q, $pid]);
            }
            foreach ($bySurplus as $sid => $q) {
                db_exec($pdo, 'UPDATE surplus_products SET remaining_quantity = LEAST(surplus_quantity, remaining_quantity + ?)
                               WHERE id = ? AND is_closed = 0 AND end_at > NOW()', [$q, $sid]);
            }
            db_exec($pdo, 'UPDATE order_details SET stock_deducted = 0 WHERE order_id = ?', [$orderId]);
        }
        // Thứ tự khóa như lúc đặt hàng: orders → products → surplus_products → payments. Khóa payments theo order_id khóa luôn khoảng
        // trống sau đó (đơn mới nhất: tới cuối chỉ mục); khóa trước products thì đụng lần đặt hàng đang giữ nông sản và chèn thanh toán → deadlock.
        $pay = order_payment_lock($pdo, $orderId);
        $payNew = $pay['status'] === 'paid' ? 'refunded' : 'cancelled';
        db_exec($pdo, 'UPDATE payments SET status = ?, note = ? WHERE id = ?',
            [$payNew, $payNew === 'refunded' ? 'Hoàn tiền mô phỏng vì đơn bị hủy' : ($new === 'rejected' ? 'Đơn bị từ chối' : 'Đơn bị hủy'), (int)$pay['id']]);
        db_exec($pdo, "UPDATE invoices SET status = 'voided', voided_at = NOW() WHERE order_id = ? AND status = 'issued'", [$orderId]);
        db_exec($pdo, 'UPDATE orders SET status = ?, payment_status = ?, cancel_reason = ?, cancelled_by = ?, cancelled_at = NOW() WHERE id = ?',
            [$new, $payNew, $reason, $userId, $orderId]);
        order_history($pdo, $orderId, (string)$o['status'], $new, $userId, $reason);
        $title = "Đơn {$o['code']} " . ($new === 'rejected' ? 'bị từ chối' : 'đã bị hủy');
        $body = $reason . ($payNew === 'refunded' ? ' Tiền đã được hoàn (mô phỏng).' : '');
        if ($actor['role'] !== 'buyer') {
            notify($pdo, (int)$o['buyer_user_id'], 'order_cancelled', $title, $body, "buyer/orders.php?id=$orderId");
        }
        if ($actor['role'] !== 'supplier') {
            notify($pdo, (int)$o['supplier_user_id'], 'order_cancelled', $title, $body, "supplier/orders.php?id=$orderId");
        }
        activity_log($pdo, $userId, 'order.' . $action, 'order', $orderId, $title);
        return $new;
    });
}

// ===================================================================== thanh toán mô phỏng, hóa đơn (UC-B07, UC-S11, BR29, BR30)

/**
 * Tạo hóa đơn đúng một lần cho mỗi đơn, ngay khi thanh toán chuyển Đã thanh toán. Gọi trong transaction.
 * Số hóa đơn HD-YYYYMM-NNNNN: tháng theo ngày xuất (issued_at = thời điểm thanh toán thành công), NNNNN = id; gán một lần, không đổi.
 */
function invoice_issue(PDO $pdo, int $orderId, int $paymentId): int
{
    if (db_one($pdo, 'SELECT id FROM invoices WHERE order_id = ?', [$orderId]) !== false) {
        throw new BizError('Đơn đã có hóa đơn (mỗi đơn tối đa một hóa đơn).');
    }
    $r = db_row($pdo, "SELECT o.total_amount, s.business_name sn, s.tax_code st, CONCAT(s.address_line, ', ', sp.name) sa,
                              b.business_name bn, b.tax_code bt, CONCAT(b.address_line, ', ', bp.name) ba
                       FROM orders o JOIN suppliers s ON s.id = o.supplier_id JOIN provinces sp ON sp.id = s.province_id
                       JOIN buyers b ON b.id = o.buyer_id JOIN provinces bp ON bp.id = b.province_id WHERE o.id = ?", [$orderId]);
    $id = db_insert($pdo, 'INSERT INTO invoices (invoice_no, order_id, payment_id, amount, seller_name, seller_tax_code, seller_address,
                                                 buyer_name, buyer_tax_code, buyer_address)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        ['TMP' . bin2hex(random_bytes(6)), $orderId, $paymentId, $r['total_amount'], $r['sn'], $r['st'], $r['sa'], $r['bn'], $r['bt'], $r['ba']]);
    db_exec($pdo, "UPDATE invoices SET invoice_no = CONCAT('HD-', DATE_FORMAT(issued_at, '%Y%m'), '-', LPAD(id, 5, '0')) WHERE id = ?", [$id]);
    return $id;
}

/** Bản ghi thanh toán cho một lần trả trước mới: dùng lại bản "Chưa thanh toán", hoặc tạo bản mới sau lần "Thất bại" */
function payment_attempt(PDO $pdo, array $o): array
{
    if ($o['payment_method'] === 'cod') {
        throw new BizError('Đơn COD thanh toán khi nhận hàng.');
    }
    if ($o['status'] === 'pending') {
        throw new BizError('Đơn chưa được nhà cung cấp xác nhận nên chưa thanh toán được (BR29).');
    }
    if (!in_array($o['status'], ['confirmed', 'preparing'], true)) {
        throw new BizError('Đơn không ở trạng thái thanh toán được.');
    }
    $pay = order_payment_lock($pdo, (int)$o['id']);
    if ($pay['status'] === 'paid') {
        throw new BizError('Đơn đã được thanh toán.');
    }
    if (in_array($pay['status'], ['processing', 'pending_verification'], true)) {
        throw new BizError('Đơn đang có một giao dịch chờ kết quả.');
    }
    if ($pay['status'] === 'failed') {
        $id = db_insert($pdo, "INSERT INTO payments (order_id, method, amount, status, note) VALUES (?, ?, ?, 'unpaid', 'Thanh toán lại')",
            [(int)$o['id'], $o['payment_method'], $o['total_amount']]);
        return db_row($pdo, 'SELECT * FROM payments WHERE id = ? FOR UPDATE', [$id]);
    }
    return $pay;
}

/** Luồng A bước 1–2: mở cổng trực tuyến mô phỏng. Số tiền lấy từ orders.total_amount. Trả về id lần thanh toán. */
function payment_online_start(PDO $pdo, int $userId, int $orderId): int
{
    return tx($pdo, function () use ($pdo, $userId, $orderId): int {
        $actor = order_actor($pdo, $userId);
        if ($actor['role'] !== 'buyer') {
            throw new BizError('Chỉ Buyer của đơn thanh toán được.');
        }
        $o = order_lock($pdo, $actor, $orderId);
        if ($o['payment_method'] !== 'online') {
            throw new BizError('Đơn này không chọn thanh toán trực tuyến.');
        }
        $pay = payment_attempt($pdo, $o);
        db_exec($pdo, "UPDATE payments SET status = 'processing', amount = ?, transaction_code = ? WHERE id = ?",
            [$o['total_amount'], 'VSP' . strtoupper(bin2hex(random_bytes(6))), (int)$pay['id']]);
        db_exec($pdo, "UPDATE orders SET payment_status = 'processing' WHERE id = ?", [$orderId]);
        return (int)$pay['id'];
    });
}

/**
 * Luồng A bước 3–4: cổng mô phỏng trả kết quả. Chỉ xử lý khi lần thanh toán còn "Đang xử lý" (bấm hai lần, bấm Back:
 * báo "Giao dịch đã được xử lý"). Đơn phải của Buyer và đã xác nhận.
 */
function payment_online_result(PDO $pdo, int $userId, int $paymentId, bool $success): string
{
    return tx($pdo, function () use ($pdo, $userId, $paymentId, $success): string {
        $actor = order_actor($pdo, $userId);
        $orderId = (int)db_one($pdo, 'SELECT order_id FROM payments WHERE id = ?', [$paymentId]);
        if ($actor['role'] !== 'buyer' || $orderId === 0) {
            throw new BizError('Không tìm thấy giao dịch của bạn.');
        }
        $o = order_lock($pdo, $actor, $orderId);
        $pay = db_row($pdo, 'SELECT * FROM payments WHERE id = ? AND order_id = ? FOR UPDATE', [$paymentId, $orderId]);
        if ($pay['status'] !== 'processing') {
            throw new BizError('Giao dịch đã được xử lý.');
        }
        if (!in_array($o['status'], ['confirmed', 'preparing'], true) || $o['payment_method'] !== 'online') {
            throw new BizError('Đơn không ở trạng thái thanh toán được.');
        }
        $new = $success ? 'paid' : 'failed';
        db_exec($pdo, "UPDATE payments SET status = ?, paid_at = IF(? = 'paid', NOW(), NULL) WHERE id = ?", [$new, $new, $paymentId]);
        db_exec($pdo, 'UPDATE orders SET payment_status = ? WHERE id = ?', [$new, $orderId]);
        if ($success) {
            invoice_issue($pdo, $orderId, $paymentId);
            notify($pdo, (int)$o['supplier_user_id'], 'payment_paid', "Đơn {$o['code']} đã thanh toán", 'Thanh toán trực tuyến (mô phỏng) thành công ' . money((float)$o['total_amount']) . '.', "supplier/orders.php?id=$orderId");
            notify($pdo, (int)$o['buyer_user_id'], 'payment_paid', "Đơn {$o['code']} đã thanh toán", 'Hóa đơn đã được xuất.', "buyer/orders.php?id=$orderId");
        }
        activity_log($pdo, $userId, $success ? 'payment.paid' : 'payment.failed', 'order', $orderId, "Thanh toán trực tuyến đơn {$o['code']}: " . ($success ? 'thành công' : 'thất bại'));
        return $new;
    });
}

/** Luồng B: Buyer báo đã chuyển khoản, kèm mã giao dịch ngân hàng (6–30 ký tự: chữ, số, gạch ngang) */
function payment_transfer_report(PDO $pdo, int $userId, int $orderId, string $bankRef): void
{
    $ref = strtoupper(trim($bankRef));
    if (!preg_match('/^[A-Z0-9-]{6,30}$/', $ref)) {
        throw new BizError('Mã giao dịch gồm 6–30 ký tự: chữ không dấu, số hoặc dấu gạch ngang.');
    }
    tx($pdo, function () use ($pdo, $userId, $orderId, $ref): void {
        $actor = order_actor($pdo, $userId);
        if ($actor['role'] !== 'buyer') {
            throw new BizError('Chỉ Buyer của đơn thanh toán được.');
        }
        $o = order_lock($pdo, $actor, $orderId);
        if ($o['payment_method'] !== 'bank_transfer') {
            throw new BizError('Đơn này không chọn chuyển khoản.');
        }
        $pay = payment_attempt($pdo, $o);
        db_exec($pdo, "UPDATE payments SET status = 'pending_verification', amount = ?, bank_reference = ? WHERE id = ?", [$o['total_amount'], $ref, (int)$pay['id']]);
        db_exec($pdo, "UPDATE orders SET payment_status = 'pending_verification' WHERE id = ?", [$orderId]);
        notify($pdo, (int)$o['supplier_user_id'], 'payment_pending', "Buyer báo đã chuyển khoản đơn {$o['code']}", "Mã giao dịch $ref, số tiền " . money((float)$o['total_amount']) . '.', "supplier/orders.php?id=$orderId");
        activity_log($pdo, $userId, 'payment.report', 'order', $orderId, "Báo đã chuyển khoản đơn {$o['code']}");
    });
}

/** UC-S11 / UC-A10: Supplier của đơn hoặc Admin đối soát chuyển khoản */
function payment_transfer_verify(PDO $pdo, int $userId, int $orderId, bool $received): string
{
    return tx($pdo, function () use ($pdo, $userId, $orderId, $received): string {
        $actor = order_actor($pdo, $userId);
        if (!in_array($actor['role'], ['supplier', 'admin'], true)) {
            throw new BizError('Không có quyền đối soát.');
        }
        $o = order_lock($pdo, $actor, $orderId);
        $pay = order_payment_lock($pdo, $orderId);
        if ($pay['status'] !== 'pending_verification') {
            throw new BizError('Không có giao dịch chờ đối soát (có thể đã được xử lý).');
        }
        $new = $received ? 'paid' : 'failed';
        db_exec($pdo, "UPDATE payments SET status = ?, paid_at = IF(? = 'paid', NOW(), NULL), verified_by = ?, verified_at = NOW() WHERE id = ?",
            [$new, $new, $userId, (int)$pay['id']]);
        db_exec($pdo, 'UPDATE orders SET payment_status = ? WHERE id = ?', [$new, $orderId]);
        if ($received) {
            invoice_issue($pdo, $orderId, (int)$pay['id']);
            notify($pdo, (int)$o['buyer_user_id'], 'payment_paid', "Đơn {$o['code']} đã thanh toán", ($actor['role'] === 'admin' ? 'Quản trị viên' : 'Nhà cung cấp') . ' đã xác nhận nhận tiền chuyển khoản. Hóa đơn đã được xuất.', "buyer/orders.php?id=$orderId");
        } else {
            notify($pdo, (int)$o['buyer_user_id'], 'payment_failed', "Chưa nhận được chuyển khoản đơn {$o['code']}", 'Hãy kiểm tra lại và báo chuyển khoản lần nữa.', "buyer/orders.php?id=$orderId");
        }
        activity_log($pdo, $userId, $received ? 'payment.verify' : 'payment.failed', 'order', $orderId, "Đối soát chuyển khoản đơn {$o['code']}: " . ($received ? 'đã nhận' : 'chưa nhận'));
        return $new;
    });
}

// ===================================================================== đọc dữ liệu cho trang

/** Danh sách đơn theo vai trò, lọc trạng thái; $history = chỉ đơn đã kết thúc (lịch sử mua / bán hàng) */
function orders_list(PDO $pdo, array $actor, string $status, bool $history, int $page): array
{
    [$where, $params] = order_scope($actor);
    if (isset(ORDER_STATUS_LABELS[$status])) {
        $where .= ' AND o.status = ?';
        $params[] = $status;
    } elseif ($history) {
        $where .= " AND o.status IN ('completed','rejected','cancelled')";
    }
    $total = (int)db_one($pdo, "SELECT COUNT(*) FROM orders o WHERE $where", $params);
    $pages = max(1, (int)ceil($total / ORDER_PER_PAGE));
    $page = min(max(1, $page), $pages);
    $rows = db_all($pdo, "SELECT o.*, s.business_name AS supplier_name, b.business_name AS buyer_name,
                                 (SELECT COUNT(*) FROM order_details d WHERE d.order_id = o.id) AS line_count
                          FROM orders o JOIN suppliers s ON s.id = o.supplier_id JOIN buyers b ON b.id = o.buyer_id
                          WHERE $where ORDER BY o.created_at DESC, o.id DESC LIMIT ? OFFSET ?",
        array_merge($params, [ORDER_PER_PAGE, ($page - 1) * ORDER_PER_PAGE]));
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
}

function order_lines(PDO $pdo, int $orderId): array
{
    return db_all($pdo, 'SELECT d.*, p.stock_quantity, p.reserved_quantity, p.status AS product_status, p.is_hidden AS product_hidden
                         FROM order_details d LEFT JOIN products p ON p.id = d.product_id WHERE d.order_id = ? ORDER BY d.id', [$orderId]);
}

function order_timeline(PDO $pdo, int $orderId): array
{
    return db_all($pdo, "SELECT h.*, COALESCE(s.business_name, b.business_name, IF(r.code = 'admin', 'Quản trị viên', NULL), 'Hệ thống') AS actor_name
                         FROM order_status_histories h LEFT JOIN users u ON u.id = h.changed_by LEFT JOIN roles r ON r.id = u.role_id
                         LEFT JOIN suppliers s ON s.user_id = u.id LEFT JOIN buyers b ON b.user_id = u.id
                         WHERE h.order_id = ? ORDER BY h.created_at, h.id", [$orderId]);
}

function order_payments(PDO $pdo, int $orderId): array
{
    return db_all($pdo, 'SELECT * FROM payments WHERE order_id = ? ORDER BY id', [$orderId]);
}

function order_invoice(PDO $pdo, int $orderId): ?array
{
    return db_row($pdo, 'SELECT * FROM invoices WHERE order_id = ?', [$orderId]);
}

/** Thao tác hiện được trên trang chi tiết (cùng bảng quyền với hàm ghi; server vẫn kiểm tra lại khi nhận) */
function order_allowed(string $role, array $o): array
{
    $out = [];
    foreach (['confirm', 'reject', 'prepare', 'ship', 'complete', 'cancel'] as $a) {
        $out[$a] = order_action_denied($role, $a, $o);
    }
    return $out;
}

/** Số đơn chờ xử lý cho bảng điều khiển */
function order_counts(PDO $pdo, array $actor): array
{
    [$where, $params] = order_scope($actor);
    $r = db_row($pdo, "SELECT COALESCE(SUM(o.status = 'pending'), 0) AS pending,
                              COALESCE(SUM(o.status IN ('confirmed','preparing','shipping')), 0) AS active,
                              COALESCE(SUM(o.payment_status = 'pending_verification'), 0) AS verify
                       FROM orders o WHERE $where", $params);
    return array_map('intval', $r);
}
