<?php
/**
 * File: includes/pricing.php
 * UC-X01 Tính đơn giá theo số lượng (mục 8.6 tài liệu Giai đoạn 1).
 *
 *  - Giá bậc thang P_b(q): bậc có ngưỡng lớn nhất không vượt q; không bậc nào đạt thì là giá niêm yết.
 *  - BR10: khi có đợt dư thừa đang hiệu lực, phần q_dt = min(q, số dư có thể đặt) lấy giá min(P_dt, P_b(q)),
 *    phần còn lại lấy P_b(q). Bậc giá luôn xét theo TỔNG số lượng q.
 *  - Số dư có thể đặt = min(còn lại − đang giữ chỗ của đợt, tồn − đang giữ chỗ của nông sản).
 *  - BR08: kg, tấn nhận tối đa 2 chữ số thập phân; thùng, bao, bó, trái chỉ nhận số nguyên.
 *
 * Trang chi tiết nông sản (Giai đoạn 4) dùng để xem trước giá; giỏ hàng và đặt hàng (Giai đoạn 8)
 * gọi lại đúng các hàm này rồi khóa dòng bằng SELECT ... FOR UPDATE trước khi ghi.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

/** Đơn vị đếm: chỉ nhận số nguyên (BR08) */
const COUNT_UNITS = ['thung', 'bao', 'bo', 'trai'];

/** Số lượng lớn nhất nhận vào (cột DECIMAL(12,2) chứa tối đa 10 chữ số phần nguyên) */
const QTY_MAX = 999999999;

function unit_is_count(string $unit): bool
{
    return in_array($unit, COUNT_UNITS, true);
}

/** 1500 → "1.500 kg"; 2.5 → "2,5 tấn" */
function qty_vn(float $q, ?string $unit = null): string
{
    $text = number_format($q, 2, ',', '.');
    $text = rtrim(rtrim($text, '0'), ',');
    return $unit === null ? $text : $text . ' ' . unit_label($unit);
}

/** Số lượng dạng thô cho URL và ô nhập: 1000 → "1000", 2.5 → "2.5" (không có dấu ngăn cách hàng nghìn) */
function qty_raw(float $q): string
{
    return rtrim(rtrim(number_format($q, 2, '.', ''), '0'), '.');
}

function unit_label(string $unit): string
{
    return UNIT_LABELS[$unit] ?? $unit;
}

/**
 * Đọc số lượng người dùng gõ. Nhận dấu phẩy hoặc dấu chấm làm dấu thập phân, tối đa 2 chữ số sau dấu.
 * Không nhận dấu phân cách hàng nghìn: "1.000" bị từ chối kèm lời nhắc nhập 1000, không bị hiểu nhầm thành 1.
 *
 * @return array{0: ?float, 1: ?string}  [số lượng, thông báo lỗi]
 */
function qty_parse(string $raw, string $unit): array
{
    $raw = trim($raw);
    if ($raw === '') {
        return [null, 'Nhập số lượng cần mua.'];
    }
    // "1.000" hay "12.500.000": người dùng viết kiểu ngăn cách hàng nghìn, không đoán mà báo rõ cách nhập
    if (preg_match('/^\d{1,3}(?:[.]\d{3})+$/', $raw)) {
        return [null, 'Không dùng dấu chấm ngăn cách hàng nghìn, nhập ' . str_replace('.', '', $raw) . '.'];
    }
    if (!preg_match('/^(\d{1,9})(?:[.,](\d+))?$/', $raw, $m)) {
        return [null, 'Số lượng chỉ gồm chữ số, tối đa một dấu thập phân.'];
    }
    $frac = $m[2] ?? '';
    if (strlen($frac) > 2) {
        return [null, unit_is_count($unit)
            ? 'Đơn vị ' . unit_label($unit) . ' chỉ nhận số nguyên.'
            : 'Số lượng có tối đa 2 chữ số thập phân.'];
    }
    if (unit_is_count($unit) && $frac !== '' && (int)$frac !== 0) {
        return [null, 'Đơn vị ' . unit_label($unit) . ' chỉ nhận số nguyên.'];
    }
    $q = (float)($m[1] . ($frac !== '' ? '.' . $frac : ''));
    if ($q <= 0) {
        return [null, 'Số lượng phải lớn hơn 0.'];
    }
    return [round($q, 2), null];
}

/** Các bậc giá của nông sản, ngưỡng tăng dần */
function pricing_tiers(PDO $pdo, int $productId, bool $latest = false): array
{
    $rows = db_all($pdo, 'SELECT min_quantity, unit_price FROM bulk_prices WHERE product_id = ? ORDER BY min_quantity' . ($latest ? ' LOCK IN SHARE MODE' : ''), [$productId]);
    return array_map(static function (array $r): array {
        return ['min' => (float)$r['min_quantity'], 'price' => (float)$r['unit_price']];
    }, $rows);
}

/**
 * P_b(q).
 * @return array{price: float, type: string, min: ?float}
 */
function pricing_tier_for(array $tiers, float $basePrice, float $q): array
{
    $hit = null;
    foreach ($tiers as $t) {
        if ($t['min'] <= $q + 1e-9) {
            $hit = $t;
        }
    }
    return $hit === null
        ? ['price' => $basePrice, 'type' => 'base', 'min' => null]
        : ['price' => $hit['price'], 'type' => 'bulk', 'min' => $hit['min']];
}

/** Đợt dư thừa đang hiệu lực của nông sản (BR09 bảo đảm tối đa một đợt). */
function pricing_active_surplus(PDO $pdo, int $productId): ?array
{
    return db_row(
        $pdo,
        'SELECT id, surplus_quantity, remaining_quantity, reserved_quantity, discount_price, start_at, end_at, reason
         FROM surplus_products
         WHERE product_id = ? AND is_closed = 0 AND is_hidden = 0 AND remaining_quantity > 0
           AND start_at <= NOW() AND end_at > NOW()
         ORDER BY id LIMIT 1',
        [$productId]
    );
}

/**
 * Đợt dư thừa chưa kết thúc của nông sản: chưa kết thúc sớm, chưa hết hạn và còn số dư (BR11).
 * Đợt bị Admin ẩn vẫn tính là chưa kết thúc. Cột sellable = 1 khi đợt đang bán được (đã bắt đầu, không bị ẩn).
 * Lệch so với surplus_pool_row() của tests/lib/nghiep_vu.php: bản mẫu không xét remaining_quantity > 0,
 * nên đợt đã bán hết số dư vẫn bị coi là chưa kết thúc và chặn tạo đợt mới; BR11 nói đợt kết thúc khi số dư về 0.
 */
function supplier_surplus_pool_row(PDO $pdo, int $productId, bool $lock = false): ?array
{
    return db_row($pdo, 'SELECT *, (start_at <= NOW() AND is_hidden = 0) AS sellable FROM surplus_products
                         WHERE product_id = ? AND is_closed = 0 AND end_at > NOW() AND remaining_quantity > 0
                         ORDER BY id LIMIT 1' . ($lock ? ' FOR UPDATE' : ''), [$productId]);
}

/** Phần số dư chưa bán dành riêng cho đợt (BR09) */
function supplier_surplus_pool(?array $row): float
{
    return $row === null ? 0.0 : max(0.0, (float)$row['remaining_quantity'] - (float)$row['reserved_quantity']);
}

/**
 * Số lượng của nông sản, một chỗ tính duy nhất (Giai đoạn 8, góp ý A1). $poolRow = supplier_surplus_pool_row().
 * - available: tồn − giữ chỗ;
 * - pool: số dư chưa bán của đợt chưa kết thúc, dành riêng cho đợt (BR09), cũng là phần cộng thêm vào sàn tồn kho BR35;
 * - free: phần bán theo giá thường hoặc báo giá RFQ = available − pool;
 * - orderable: phần Buyer đặt được qua giỏ = free, cộng pool khi đợt đang bán được (phần đó tính giá dư thừa).
 */
function stock_position(array $p, ?array $poolRow): array
{
    $available = product_available($p);
    $pool = min(supplier_surplus_pool($poolRow), $available);
    $sellable = $poolRow !== null && (int)$poolRow['sellable'] === 1;
    $free = round($available - $pool, 2);
    return ['available' => $available, 'pool' => $pool, 'free' => $free, 'sellable' => $sellable,
            'orderable' => $sellable ? $available : $free];
}

/** Biểu thức SQL: số dư của đợt chưa kết thúc mà chưa bán được (sắp diễn ra hoặc bị ẩn), cùng định nghĩa với stock_position() */
function stock_held_sql(string $p = 'p'): string
{
    return "(SELECT COALESCE(SUM(GREATEST(0, h.remaining_quantity - h.reserved_quantity)), 0) FROM surplus_products h
             WHERE h.product_id = $p.id AND h.is_closed = 0 AND h.end_at > NOW() AND h.remaining_quantity > 0
               AND (h.start_at > NOW() OR h.is_hidden = 1))";
}

/** Biểu thức SQL: số dư chưa bán của mọi đợt chưa kết thúc (phần không bán theo giá thường, không dùng cho RFQ) */
function stock_pool_sql(string $p = 'p'): string
{
    return "(SELECT COALESCE(SUM(GREATEST(0, h.remaining_quantity - h.reserved_quantity)), 0) FROM surplus_products h
             WHERE h.product_id = $p.id AND h.is_closed = 0 AND h.end_at > NOW() AND h.remaining_quantity > 0)";
}

/** Số lượng có thể đặt của nông sản = tồn − đang giữ chỗ */
function product_available(array $p): float
{
    return max(0.0, round((float)$p['stock_quantity'] - (float)$p['reserved_quantity'], 2));
}

/** Số dư có thể đặt của đợt dư thừa */
function surplus_available(?array $s, array $p): float
{
    if ($s === null) {
        return 0.0;
    }
    $lot = (float)$s['remaining_quantity'] - (float)$s['reserved_quantity'];
    return max(0.0, round(min($lot, product_available($p)), 2));
}

/**
 * Tách q thành các dòng giá (BR10).
 * @return list<array{qty: float, price: float, type: string, total: float}>
 */
function pricing_lines(array $product, array $tiers, ?array $surplus, float $q): array
{
    $pb = pricing_tier_for($tiers, (float)$product['base_price'], $q);
    $qs = round(min($q, surplus_available($surplus, $product)), 2);
    $lines = [];
    if ($qs > 0) {
        $price = min((float)$surplus['discount_price'], $pb['price']);
        $lines[] = ['qty' => $qs, 'price' => $price, 'type' => 'surplus', 'total' => round($price * $qs)];
    }
    $rest = round($q - $qs, 2);
    if ($rest > 0) {
        $lines[] = ['qty' => $rest, 'price' => $pb['price'], 'type' => $pb['type'], 'total' => round($pb['price'] * $rest)];
    }
    return $lines;
}

function pricing_total(array $lines): float
{
    return (float)array_sum(array_column($lines, 'total'));
}

/**
 * Kết quả tính giá đầy đủ cho số lượng q: các dòng, tổng tiền, vấn đề (dưới MOQ, vượt số lượng có thể đặt)
 * và gợi ý lên bậc kế tiếp khi tổng tiền không tăng (mục 8.6).
 */
function pricing_quote(array $product, array $tiers, ?array $surplus, float $q, ?array $poolRow = null): array
{
    $unit = (string)$product['unit'];
    $available = stock_position($product, $poolRow)['orderable'];
    $moq = (float)$product['min_order_qty'];
    $lines = pricing_lines($product, $tiers, $surplus, $q);
    $total = pricing_total($lines);

    $issues = [];
    if ($available <= 0) {
        $issues[] = 'Nông sản đang hết hàng.';
    } elseif ($q > $available + 1e-9) {
        $issues[] = 'Chỉ còn ' . qty_vn($available, $unit) . ' có thể đặt.';
    }
    if ($q + 1e-9 < $moq) {
        $issues[] = 'Đơn tối thiểu là ' . qty_vn($moq, $unit) . '.';
    }

    $hint = null;
    foreach ($tiers as $t) {
        if ($t['min'] > $q + 1e-9) {
            if ($t['min'] <= $available + 1e-9) {
                $nextTotal = pricing_total(pricing_lines($product, $tiers, $surplus, $t['min']));
                if ($nextTotal <= $total) {
                    $saving = $total - $nextTotal;
                    $hint = 'Mua thêm ' . qty_vn(round($t['min'] - $q, 2), $unit) . ' (đủ ' . qty_vn($t['min'], $unit)
                        . ') để được giá ' . money($t['price']) . '/' . unit_label($unit)
                        . ($saving > 0 ? ' và trả ít hơn ' . money($saving) . '.' : ' mà tổng tiền không tăng.');
                }
            }
            break;
        }
    }

    return [
        'quantity'  => $q,
        'unit'      => $unit,
        'lines'     => $lines,
        'total'     => $total,
        'average'   => $q > 0 ? $total / $q : 0.0,
        'available' => $available,
        'moq'       => $moq,
        'issues'    => $issues,
        'ok'        => $issues === [],
        'hint'      => $hint,
    ];
}

/** Kết quả tính giá dạng chuỗi đã định dạng, dùng chung cho HTML và JSON. */
function pricing_quote_view(array $quote): array
{
    $unit = $quote['unit'];
    return [
        'ok'        => $quote['ok'],
        'quantity'  => qty_vn($quote['quantity'], $unit),
        'lines'     => array_map(static function (array $l) use ($unit): array {
            return [
                'label' => PRICE_TYPE_LABELS[$l['type']] ?? $l['type'],
                'type'  => $l['type'],
                'qty'   => qty_vn($l['qty'], $unit),
                'price' => money($l['price']) . '/' . unit_label($unit),
                'total' => money($l['total']),
            ];
        }, $quote['lines']),
        'total'     => money($quote['total']),
        'average'   => money(round($quote['average'])) . '/' . unit_label($unit),
        'issues'    => $quote['issues'],
        'hint'      => $quote['hint'],
    ];
}
