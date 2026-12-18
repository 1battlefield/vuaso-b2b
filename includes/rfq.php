<?php
/**
 * File: includes/rfq.php
 * Giai đoạn 7: RFQ, báo giá, thương lượng (UC-B08..B13, UC-S06..S09, UC-X03, UC-X05).
 * Chuyển từ bản mẫu tests/lib/nghiep_vu.php, đặt tên khác để không trùng.
 *
 * Quy ước:
 * - Mọi hàm ghi lấy Buyer/Supplier từ user id trong phiên (buyer_ctx(), supplier_ctx(): BR02, BR03, BR04).
 * - Thứ tự khóa (tránh deadlock): rfqs → quotations → rfq_items → products → surplus_products; nhiều dòng cùng bảng
 *   theo id tăng dần. RFQ luôn được khóa trước báo giá.
 * - Kiểm tra chủ sở hữu TRƯỚC trạng thái, để id của người khác chỉ nhận "không tìm thấy" (không lộ trạng thái).
 * - Hạn được so bằng NOW() của database (time_zone +07:00 đặt ở db.php) ngay trong transaction (BR19).
 * - Thao tác thương lượng và chấp nhận gửi kèm số vòng đang xem: báo giá vừa đổi vòng thì từ chối, không chốt nhầm vòng.
 */
declare(strict_types=1);

const RFQ_MAX_ITEMS = 20;
const RFQ_SUGGEST_LIMIT = 10;
const RFQ_DEFAULT_MAX_ROUNDS = 10;
const RFQ_DEFAULT_WEIGHTS = ['sp' => 25, 'sl' => 25, 'gia' => 20, 'kv' => 10, 'tg' => 10, 'dg' => 10];
const RFQ_QUALITY = ['any' => 'Chấp nhận cả ngoại hình không đồng đều', 'standard' => 'Chỉ hàng tiêu chuẩn'];
const RFQ_FARMING = ['any' => 'Không yêu cầu', 'vietgap' => 'VietGAP', 'globalgap' => 'GlobalGAP', 'organic' => 'Hữu cơ'];
const RFQ_PAYMENT_METHODS = ['cod' => 'Thanh toán khi nhận hàng (COD)', 'bank_transfer' => 'Chuyển khoản', 'online' => 'Thanh toán trực tuyến (mô phỏng)'];
const QUOTE_OPEN = ['waiting_buyer', 'waiting_supplier'];
const RFQ_QTY_EPS = 0.005;

/** Số vòng tối đa (BR17). Website đã cài với config cũ chưa có khóa rfq vẫn dùng mặc định 10; cột current_round có CHECK 1..10. */
function rfq_max_rounds(): int
{
    return max(1, min(10, (int)config('rfq.max_rounds', RFQ_DEFAULT_MAX_ROUNDS)));
}

/** Trọng số chấm điểm (mục 8.7), đọc từ config, thiếu khóa nào thì lấy mặc định. */
function rfq_weights(): array
{
    $w = config('rfq.match_weights', []);
    $out = RFQ_DEFAULT_WEIGHTS;
    foreach ($out as $k => $v) {
        if (is_array($w) && isset($w[$k]) && is_numeric($w[$k])) {
            $out[$k] = (float)$w[$k];
        }
    }
    return $out;
}

/** Chuỗi từ form: mảng lồng (tham số bị sửa) coi như rỗng */
function rfq_str($v): string
{
    return is_string($v) ? trim($v) : '';
}

// ===================================================================== UC-X03 chấm điểm gợi ý

/**
 * Điểm của một nguồn hàng với một dòng RFQ (mục 8.7). $c: name_match, quality_ok, available, price, same_province,
 * same_region, available_date, rating_avg, rating_count. $line: quantity, target_price, needed_by.
 * $pMin: giá thấp nhất trong các ứng viên của dòng (dùng khi Buyer không nhập giá mong muốn).
 */
function rfq_match_score(array $c, array $line, ?float $pMin = null): array
{
    $s = [];
    $s['sp'] = ($c['name_match'] ? 1.0 : 0.6) * ($c['quality_ok'] ? 1.0 : 0.5);
    $s['sl'] = min(1.0, (float)$c['available'] / (float)$line['quantity']);
    $T = $line['target_price'] !== null ? (float)$line['target_price'] : null;
    $P = (float)$c['price'];
    $s['gia'] = $T !== null ? ($P <= $T ? 1.0 : max(0.0, 1 - ($P - $T) / $T)) : ($P > 0 ? min(1.0, (float)($pMin ?? $P) / $P) : 0.0);
    $s['kv'] = $c['same_province'] ? 1.0 : ($c['same_region'] ? 0.5 : 0.0);
    $late = (strtotime((string)$c['available_date']) - strtotime((string)$line['needed_by'])) / 86400;
    $s['tg'] = $late <= 0 ? 1.0 : ($late <= 7 ? 0.5 : 0.0);
    $s['dg'] = (int)$c['rating_count'] > 0 ? (float)$c['rating_avg'] / 5 : 0.6;
    $points = [];
    $d = 0.0;
    foreach (rfq_weights() as $k => $w) {
        $points[$k] = $w * $s[$k];
        $d += $points[$k];
    }
    return ['criteria' => $s, 'points' => $points, 'score' => round($d, 1), 'raw' => $d];
}

/** Hệ số quy đổi về kg; null nếu đơn vị không quy đổi được */
function rfq_unit_factor(string $unit): ?float
{
    return $unit === 'kg' ? 1.0 : ($unit === 'tan' ? 1000.0 : null);
}

/** Các đơn vị nguồn hàng dùng được cho dòng RFQ đơn vị $unit (kg và tấn quy đổi được) */
function rfq_compatible_units(string $unit): array
{
    return rfq_unit_factor($unit) !== null ? ['kg', 'tan'] : [$unit];
}

/**
 * UC-X03: gợi ý nhà cung cấp cho các dòng RFQ, tính lại mỗi lần gọi.
 * $rfq: needed_by, province_id, items (category_id, product_name, quantity, unit, target_price, required_quality,
 * required_farming_standard). Chỉ xét nhà cung cấp và nguồn hàng đang hiện công khai.
 * Trả danh sách nhà cung cấp xếp theo điểm, mỗi mục có điểm từng dòng và từng tiêu chí; $limit null = tất cả ứng viên.
 */
function rfq_suggest(PDO $pdo, array $rfq, ?int $limit = RFQ_SUGGEST_LIMIT): array
{
    $dest = db_row($pdo, 'SELECT id, region FROM provinces WHERE id = ?', [(int)$rfq['province_id']]);
    $today = (new DateTime('now', new DateTimeZone('+07:00')))->format('Y-m-d');
    $items = array_values($rfq['items']);
    $perLine = [];        // [i][supplier_id] = kết quả tốt nhất
    $suppliers = [];
    foreach ($items as $i => $it) {
        $units = rfq_compatible_units((string)$it['unit']);
        $in = implode(',', array_fill(0, count($units), '?'));
        $sources = [];
        $products = db_all($pdo, "SELECT p.id, p.supplier_id, p.name, p.unit, p.base_price, p.stock_quantity, p.reserved_quantity,
                                         p.quality_grade, p.farming_standard, p.province_id, pr.region
                                  FROM products p JOIN suppliers s ON s.id = p.supplier_id JOIN users u ON u.id = s.user_id
                                  JOIN categories c ON c.id = p.category_id LEFT JOIN categories cp ON cp.id = c.parent_id
                                  JOIN provinces pr ON pr.id = p.province_id
                                  WHERE " . catalog_visible_sql() . " AND p.category_id = ? AND p.unit IN ($in)
                                    AND p.stock_quantity - p.reserved_quantity - " . stock_pool_sql() . " > 0
                                  ORDER BY p.id", array_merge([(int)$it['category_id']], $units));
        foreach ($products as $p) {
            $sources[] = ['kind' => 'product', 'row' => $p, 'available_src' => stock_position($p, supplier_surplus_pool_row($pdo, (int)$p['id']))['free'],
                          'date' => $today, 'quality' => $p['quality_grade']];
        }
        $seasonal = db_all($pdo, 'SELECT ss.id, ss.supplier_id, ss.product_name AS name, ss.unit, ss.expected_price, ss.available_quantity,
                                         ss.harvest_start, ss.quality_grade, ss.farming_standard, ss.province_id, pr.region'
            . seasonal_from_sql() . ' WHERE ' . seasonal_visible_sql() . " AND ss.category_id = ? AND ss.unit IN ($in) ORDER BY ss.id",
            array_merge([(int)$it['category_id']], $units));
        foreach ($seasonal as $ss) {
            $sources[] = ['kind' => 'seasonal', 'row' => $ss, 'available_src' => (float)$ss['available_quantity'],
                          'date' => max($today, (string)$ss['harvest_start']), 'quality' => $ss['quality_grade']];
        }
        $need = (float)$it['quantity'];
        $fRfq = rfq_unit_factor((string)$it['unit']) ?? 1.0;
        $kw = str_lower(vn_unaccent((string)$it['product_name']));
        $cands = [];
        foreach ($sources as $src) {
            $row = $src['row'];
            $fSrc = rfq_unit_factor((string)$row['unit']) ?? 1.0;
            $available = round($src['available_src'] * $fSrc / $fRfq, 2);
            if ($src['kind'] === 'product') {
                $qSrc = min($need * $fRfq / $fSrc, $src['available_src']);
                $priceSrc = pricing_tier_for(pricing_tiers($pdo, (int)$row['id']), (float)$row['base_price'], $qSrc)['price'];
            } else {
                $priceSrc = (float)$row['expected_price'];
            }
            $price = $priceSrc * $fRfq / $fSrc;
            $qualityOk = ($it['required_quality'] !== 'standard' || $src['quality'] === 'standard')
                && ($it['required_farming_standard'] === 'any' || $it['required_farming_standard'] === $row['farming_standard']);
            $cands[] = [
                'supplier_id'    => (int)$row['supplier_id'],
                'kind'           => $src['kind'],
                'source_id'      => (int)$row['id'],
                'source_name'    => (string)$row['name'],
                'name_match'     => $kw !== '' && str_contains(str_lower(vn_unaccent((string)$row['name'])), $kw),
                'quality_ok'     => $qualityOk,
                'available'      => $available,
                'price'          => $price,
                'same_province'  => $dest !== null && (int)$row['province_id'] === (int)$dest['id'],
                'same_region'    => $dest !== null && $row['region'] === $dest['region'],
                'available_date' => $src['date'],
            ];
        }
        $pMin = $cands ? min(array_column($cands, 'price')) : null;
        foreach ($cands as $c) {
            $suppliers[$c['supplier_id']] = true;
            $perLine[$i][$c['supplier_id']][] = $c;
        }
        $perLine[$i]['_pmin'] = $pMin;
    }
    if ($suppliers === []) {
        return [];
    }
    $ids = array_map('intval', array_keys($suppliers));
    $in = implode(',', array_fill(0, count($ids), '?'));
    $info = [];
    foreach (db_all($pdo, "SELECT s.id, s.business_name, s.slug, s.logo, s.rating_avg, s.rating_count, pr.name AS province_name, pr.region,
                                  (SELECT COUNT(*) FROM orders o WHERE o.supplier_id = s.id AND o.status = 'completed') AS completed_orders
                           FROM suppliers s JOIN provinces pr ON pr.id = s.province_id WHERE s.id IN ($in)", $ids) as $r) {
        $info[(int)$r['id']] = $r;
    }
    $out = [];
    foreach ($ids as $sid) {
        if (!isset($info[$sid])) {
            continue;
        }
        $lines = [];
        $sum = 0.0;
        foreach ($items as $i => $it) {
            $best = null;
            foreach ($perLine[$i][$sid] ?? [] as $c) {
                $c['rating_avg'] = (float)$info[$sid]['rating_avg'];
                $c['rating_count'] = (int)$info[$sid]['rating_count'];
                $res = rfq_match_score($c, ['quantity' => (float)$it['quantity'], 'target_price' => $it['target_price'], 'needed_by' => $rfq['needed_by']],
                    $perLine[$i]['_pmin']);
                if ($best === null || $res['raw'] > $best['raw']) {
                    $best = $res + ['source' => $c];
                }
            }
            $lines[$i] = $best;
            $sum += $best['raw'] ?? 0.0;
        }
        $raw = $sum / max(1, count($items));
        $out[] = $info[$sid] + ['supplier_id' => $sid, 'score' => round($raw, 1), 'raw' => $raw, 'lines' => $lines];
    }
    usort($out, static function (array $a, array $b): int {
        return [$b['raw'], (float)$b['rating_avg'], (int)$b['completed_orders'], -$b['supplier_id']]
           <=> [$a['raw'], (float)$a['rating_avg'], (int)$a['completed_orders'], -$a['supplier_id']];
    });
    return $limit === null ? $out : array_slice($out, 0, $limit);
}

/** Diễn giải điểm từng tiêu chí cho Buyer: [[nhãn, điểm, trọng số, lý do], ...] */
function rfq_explain(array $res, array $item): array
{
    $c = $res['source'];
    $s = $res['criteria'];
    $w = rfq_weights();
    $unit = (string)$item['unit'];
    $late = (int)round((strtotime($c['available_date']) - strtotime((string)$item['needed_by'])) / 86400);
    return [
        ['Mức khớp nông sản', $res['points']['sp'], $w['sp'], ($c['name_match'] ? 'Cùng danh mục, tên khớp' : 'Cùng danh mục, tên khác')
            . ($c['quality_ok'] ? '' : '; chưa đạt chất lượng hoặc tiêu chuẩn yêu cầu')],
        ['Số lượng', $res['points']['sl'], $w['sl'], 'Có thể cung cấp ' . qty_vn($c['available'], $unit) . '/' . qty_vn((float)$item['quantity'], $unit)],
        ['Giá', $res['points']['gia'], $w['gia'], money($c['price']) . '/' . unit_label($unit)
            . ($item['target_price'] !== null ? ' so với giá mong muốn ' . money((float)$item['target_price']) : ' so với giá thấp nhất trong các gợi ý')],
        ['Khu vực', $res['points']['kv'], $w['kv'], $c['same_province'] ? 'Cùng tỉnh nhận hàng' : ($c['same_region'] ? 'Cùng miền' : 'Khác miền')],
        ['Thời gian', $res['points']['tg'], $w['tg'], $late <= 0 ? 'Kịp ngày cần hàng' : 'Có hàng trễ ' . $late . ' ngày'],
        ['Đánh giá', $res['points']['dg'], $w['dg'], (int)$c['rating_count'] > 0 ? number_vn((float)$c['rating_avg'], 1) . ' ★' : 'Chưa có đánh giá (tính như 3 sao)'],
    ];
}

/**
 * Gửi mở (UC-B08): mọi nhà cung cấp hiện công khai đang có hàng thuộc danh mục của ít nhất một dòng: nông sản hiện công
 * khai còn số lượng có thể đặt, hoặc nguồn cung mùa vụ đang mở. Không lọc theo điểm hay đơn vị (đã chốt với người dùng).
 */
function rfq_open_supplier_ids(PDO $pdo, array $categoryIds): array
{
    $categoryIds = array_values(array_unique(array_map('intval', $categoryIds)));
    if ($categoryIds === []) {
        return [];
    }
    $in = implode(',', array_fill(0, count($categoryIds), '?'));
    $rows = db_all($pdo, "SELECT p.supplier_id AS id FROM products p JOIN suppliers s ON s.id = p.supplier_id JOIN users u ON u.id = s.user_id
                          JOIN categories c ON c.id = p.category_id LEFT JOIN categories cp ON cp.id = c.parent_id
                          WHERE " . catalog_visible_sql() . " AND p.stock_quantity - p.reserved_quantity > 0 AND p.category_id IN ($in)
                          UNION
                          SELECT ss.supplier_id AS id" . seasonal_from_sql() . ' WHERE ' . seasonal_visible_sql() . " AND ss.category_id IN ($in)",
        array_merge($categoryIds, $categoryIds));
    $ids = array_map('intval', array_column($rows, 'id'));
    sort($ids);
    return $ids;
}

// ===================================================================== UC-B08 tạo RFQ

/**
 * Kiểm tra form RFQ. Trả [dữ liệu, lỗi theo ô]. Ô của dòng có khóa "item.{i}.{trường}".
 * Địa chỉ phải thuộc Buyer (kiểm tra lại trong transaction lưu).
 */
function rfq_validate(PDO $pdo, array $in, int $buyerId): array
{
    $e = [];
    $d = [];
    $d['title'] = clean_text(rfq_str($in['title'] ?? ''));
    if (str_length($d['title']) < 5 || str_length($d['title']) > 200) {
        $e['title'] = 'Tiêu đề dài từ 5 đến 200 ký tự.';
    }
    $d['needed_by'] = supplier_date_parse(rfq_str($in['needed_by'] ?? ''));
    $today = (new DateTime('now', new DateTimeZone('+07:00')))->format('Y-m-d');
    if ($d['needed_by'] === null) {
        $e['needed_by'] = 'Chọn ngày cần hàng.';
    } elseif ($d['needed_by'] < $today) {
        $e['needed_by'] = 'Ngày cần hàng không được ở quá khứ.';
    }
    $d['expires_at'] = supplier_datetime_parse(rfq_str($in['expires_at'] ?? ''));
    if ($d['expires_at'] === null) {
        $e['expires_at'] = 'Chọn hạn nhận báo giá (ngày và giờ).';
    } elseif ($d['expires_at'] <= supplier_now()) {
        $e['expires_at'] = 'Hạn nhận báo giá phải sau thời điểm hiện tại (BR14).';
    } elseif ($d['needed_by'] !== null && substr($d['expires_at'], 0, 10) > $d['needed_by']) {
        $e['expires_at'] = 'Hạn nhận báo giá không được sau ngày cần hàng (BR14).';
    }
    $d['address_id'] = (int)rfq_str($in['address_id'] ?? '');
    $addr = db_row($pdo, 'SELECT * FROM buyer_addresses WHERE id = ? AND buyer_id = ?', [$d['address_id'], $buyerId]);
    if ($addr === null) {
        $e['address_id'] = 'Chọn địa chỉ nhận hàng trong sổ địa chỉ của bạn.';
    } else {
        $d['province_id'] = (int)$addr['province_id'];
        $d['address_line'] = (string)$addr['address_line'];
    }
    $d['note'] = trim(str_replace("\r\n", "\n", rfq_str($in['note'] ?? '')));
    if (str_length($d['note']) > 2000) {
        $e['note'] = 'Ghi chú tối đa 2.000 ký tự.';
    }
    $d['note'] = $d['note'] === '' ? null : $d['note'];
    $d['source_seasonal_id'] = null;
    $sid = (int)rfq_str($in['seasonal'] ?? '');
    if ($sid > 0 && db_one($pdo, 'SELECT ss.id' . seasonal_from_sql() . ' WHERE ss.id = ? AND ' . seasonal_visible_sql(), [$sid]) !== false) {
        $d['source_seasonal_id'] = $sid;
    }

    $d['items'] = [];
    $rows = is_array($in['items'] ?? null) ? array_values($in['items']) : [];
    foreach ($rows as $i => $row) {
        if (!is_array($row)) {
            continue;
        }
        $vals = array_map('rfq_str', array_intersect_key($row, array_flip(['category_id', 'product_name', 'quantity', 'target_price', 'specification'])));
        if (implode('', $vals) === '') {
            continue;   // dòng trống: bỏ qua
        }
        $k = "item.$i.";
        $it = [];
        $it['category_id'] = (int)rfq_str($row['category_id'] ?? '');
        if (!supplier_category_ok($pdo, $it['category_id'])) {
            $e[$k . 'category_id'] = 'Chọn danh mục.';
        }
        $it['product_name'] = clean_text(rfq_str($row['product_name'] ?? ''));
        if (str_length($it['product_name']) < 2 || str_length($it['product_name']) > 150) {
            $e[$k . 'product_name'] = 'Tên nông sản dài từ 2 đến 150 ký tự.';
        }
        $it['unit'] = rfq_str($row['unit'] ?? '');
        if (!isset(UNIT_LABELS[$it['unit']])) {
            $e[$k . 'unit'] = 'Chọn đơn vị.';
            $it['unit'] = 'kg';
        }
        [$it['quantity'], $err] = supplier_qty_parse(rfq_str($row['quantity'] ?? ''), $it['unit']);
        if ($err !== null) {
            $e[$k . 'quantity'] = $err;
        }
        $it['target_price'] = null;
        if (rfq_str($row['target_price'] ?? '') !== '') {
            [$it['target_price'], $err] = supplier_money_parse(rfq_str($row['target_price']));
            if ($err !== null) {
                $e[$k . 'target_price'] = $err;
            }
        }
        $it['required_quality'] = rfq_str($row['required_quality'] ?? 'any');
        if (!isset(RFQ_QUALITY[$it['required_quality']])) {
            $e[$k . 'required_quality'] = 'Chọn yêu cầu chất lượng.';
        }
        $it['required_farming_standard'] = rfq_str($row['required_farming_standard'] ?? 'any');
        if (!isset(RFQ_FARMING[$it['required_farming_standard']])) {
            $e[$k . 'required_farming_standard'] = 'Chọn tiêu chuẩn canh tác.';
        }
        $it['specification'] = clean_text(rfq_str($row['specification'] ?? ''));
        if (str_length($it['specification']) > 1000) {
            $e[$k . 'specification'] = 'Yêu cầu khác tối đa 1.000 ký tự.';
        }
        $it['specification'] = $it['specification'] === '' ? null : $it['specification'];
        $it['row'] = $i;
        $d['items'][] = $it;
    }
    if ($d['items'] === []) {
        $e['items'] = 'RFQ phải có ít nhất một dòng nông sản (BR14).';
    } elseif (count($d['items']) > RFQ_MAX_ITEMS) {
        $e['items'] = 'Mỗi RFQ có tối đa ' . RFQ_MAX_ITEMS . ' dòng.';
    }
    return [$d, $e];
}

/** Mã hiển thị tạm, thay bằng RFQ/BG/DH + id ngay sau khi chèn (doc_code()) */
function rfq_temp_code(): string
{
    return 'T' . bin2hex(random_bytes(6));
}

/**
 * UC-B08: lưu RFQ, các dòng và lời mời trong một transaction, gửi thông báo cho nhà cung cấp được mời.
 * $mode 'invited': chỉ nhận nhà cung cấp nằm trong danh sách ứng viên tính lại lúc gửi; 'open': mời mọi nhà cung cấp
 * đang có hàng thuộc danh mục của RFQ. Không có ai để mời vẫn lưu RFQ (4a), Buyer mời thêm sau.
 */
function rfq_create(PDO $pdo, int $userId, array $d, string $mode, array $supplierIds): int
{
    return tx($pdo, function () use ($pdo, $userId, $d, $mode, $supplierIds): int {
        $b = buyer_ctx($pdo, $userId, true);
        $addr = db_row($pdo, 'SELECT * FROM buyer_addresses WHERE id = ? AND buyer_id = ?', [(int)$d['address_id'], (int)$b['id']]);
        if ($addr === null) {
            throw new BizError('Địa chỉ nhận hàng không thuộc sổ địa chỉ của bạn.');
        }
        if (!in_array($mode, ['invited', 'open'], true)) {
            throw new BizError('Chọn cách gửi RFQ.');
        }
        if ($d['items'] === [] || count($d['items']) > RFQ_MAX_ITEMS) {
            throw new BizError('RFQ phải có từ 1 đến ' . RFQ_MAX_ITEMS . ' dòng (BR14).');
        }
        if ((int)db_one($pdo, 'SELECT ? > NOW()', [$d['expires_at']]) !== 1 || substr($d['expires_at'], 0, 10) > $d['needed_by']) {
            throw new BizError('Hạn nhận báo giá phải sau hiện tại và không sau ngày cần hàng (BR14).');
        }
        $rfqData = ['needed_by' => $d['needed_by'], 'province_id' => (int)$addr['province_id'], 'items' => $d['items']];
        $scores = [];
        foreach (rfq_suggest($pdo, $rfqData, null) as $s) {
            $scores[$s['supplier_id']] = $s['score'];
        }
        if ($mode === 'open') {
            $invite = rfq_open_supplier_ids($pdo, array_column($d['items'], 'category_id'));
        } else {
            $invite = array_values(array_unique(array_map('intval', $supplierIds)));
            sort($invite);
            foreach ($invite as $sid) {
                if (!isset($scores[$sid])) {
                    throw new BizError('Một nhà cung cấp đã chọn không còn phù hợp hoặc không còn hoạt động. Hãy tìm lại nhà cung cấp phù hợp.');
                }
            }
        }
        $id = db_insert($pdo, 'INSERT INTO rfqs (code, buyer_id, title, needed_by, delivery_province_id, delivery_address_line, expires_at, send_mode, note,
                                                 status, source_seasonal_supply_id)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'open\', ?)',
            [rfq_temp_code(), (int)$b['id'], $d['title'], $d['needed_by'], (int)$addr['province_id'], (string)$addr['address_line'], $d['expires_at'],
             $mode, $d['note'], $d['source_seasonal_id']]);
        $code = doc_code($pdo, 'rfqs', 'RFQ', $id);
        foreach (array_values($d['items']) as $i => $it) {
            db_exec($pdo, 'INSERT INTO rfq_items (rfq_id, category_id, product_name, quantity, unit, target_price, required_quality, required_farming_standard,
                                                  specification, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, (int)$it['category_id'], $it['product_name'], $it['quantity'], $it['unit'], $it['target_price'], $it['required_quality'],
                 $it['required_farming_standard'], $it['specification'], $i + 1]);
        }
        rfq_insert_invites($pdo, $id, $code, $d['title'], $invite, $scores);
        activity_log($pdo, $userId, 'rfq.create', 'rfq', $id, "Tạo $code, " . count($d['items']) . ' dòng, mời ' . count($invite) . ' nhà cung cấp');
        return $id;
    });
}

/** Chèn lời mời (bỏ qua nhà cung cấp đã được mời) và thông báo. Trả số lời mời mới. */
function rfq_insert_invites(PDO $pdo, int $rfqId, string $code, string $title, array $supplierIds, array $scores): int
{
    $n = 0;
    foreach ($supplierIds as $sid) {
        if (db_one($pdo, 'SELECT 1 FROM rfq_suppliers WHERE rfq_id = ? AND supplier_id = ?', [$rfqId, $sid]) !== false) {
            continue;
        }
        db_exec($pdo, 'INSERT INTO rfq_suppliers (rfq_id, supplier_id, match_score) VALUES (?, ?, ?)', [$rfqId, $sid, $scores[$sid] ?? null]);
        $uid = (int)db_one($pdo, 'SELECT user_id FROM suppliers WHERE id = ?', [$sid]);
        notify($pdo, $uid, 'rfq_invited', "Bạn được mời báo giá $code", $title, "supplier/rfqs.php?id=$rfqId");
        $n++;
    }
    return $n;
}

// ===================================================================== khóa và kiểm tra RFQ

/** Dòng RFQ kèm các dòng nông sản (đọc, không khóa) */
function rfq_items(PDO $pdo, int $rfqId): array
{
    return db_all($pdo, 'SELECT ri.*, c.name AS category_name FROM rfq_items ri JOIN categories c ON c.id = ri.category_id
                         WHERE ri.rfq_id = ? ORDER BY ri.sort_order, ri.id', [$rfqId]);
}

/**
 * Khóa dòng RFQ (FOR UPDATE). $buyerId: phải là RFQ của Buyer này, không thì báo như không tồn tại.
 * Cột is_past so hạn bằng NOW() của database.
 */
function rfq_lock(PDO $pdo, int $rfqId, ?int $buyerId = null): array
{
    $r = db_row($pdo, 'SELECT r.*, NOW() >= r.expires_at AS is_past FROM rfqs r WHERE r.id = ? FOR UPDATE', [$rfqId]);
    if ($r === null || ($buyerId !== null && (int)$r['buyer_id'] !== $buyerId)) {
        throw new BizError('Không tìm thấy RFQ của bạn.');
    }
    return $r;
}

/** BR19: RFQ phải đang nhận báo giá và chưa tới hạn (kể cả khi UC-X05 chưa kịp chuyển "Hết hạn"). */
function rfq_assert_open(array $r): void
{
    if ($r['status'] !== 'open') {
        throw new BizError('RFQ ' . $r['code'] . ' không còn nhận báo giá (' . mb_strtolower(label_text(RFQ_STATUS_LABELS, $r['status']), 'UTF-8') . ').');
    }
    if ((int)$r['is_past'] === 1) {
        throw new BizError('RFQ ' . $r['code'] . ' đã hết hạn lúc ' . date_vn($r['expires_at'], true) . ', không thể thao tác (BR19).');
    }
}

/**
 * BR21: chuyển các báo giá còn mở của RFQ sang "Không được chọn" và thông báo Supplier.
 * UPDATE có điều kiện trạng thái: chạy lại hoặc hai request cùng lúc không chuyển và không thông báo hai lần.
 */
function rfq_close_open_quotes(PDO $pdo, array $r, string $why, ?string $closedAt = null): int
{
    $n = 0;
    // Chỉ khóa dòng báo giá (không JOIN suppliers ... FOR UPDATE: khóa X dòng nhà cung cấp, đụng khóa ngoại khi đặt hàng)
    foreach (db_all($pdo, "SELECT q.id, q.code, q.supplier_id FROM quotations q
                           WHERE q.rfq_id = ? AND q.status IN ('waiting_buyer','waiting_supplier') ORDER BY q.id FOR UPDATE", [(int)$r['id']]) as $q) {
        $q['user_id'] = db_one($pdo, 'SELECT user_id FROM suppliers WHERE id = ?', [(int)$q['supplier_id']]);
        $ok = db_exec($pdo, "UPDATE quotations SET status = 'not_selected', closed_at = COALESCE(?, NOW())
                             WHERE id = ? AND status IN ('waiting_buyer','waiting_supplier')", [$closedAt, (int)$q['id']]);
        if ($ok === 1) {
            notify($pdo, (int)$q['user_id'], 'quotation_closed', "Báo giá {$q['code']} không được chọn", "RFQ {$r['code']} $why.",
                "supplier/quotations.php?id={$q['id']}");
            $n++;
        }
    }
    return $n;
}

/**
 * UC-X05: chuyển RFQ đang mở đã quá hạn sang "Hết hạn" (thời điểm kết thúc = expires_at), báo giá còn mở sang
 * "Không được chọn", thông báo Buyer và Supplier. Gọi đầu mỗi trang có RFQ hoặc báo giá; mỗi RFQ một transaction ngắn.
 * Chạy lặp hoặc chạy cùng lúc ở hai request vẫn chỉ chuyển và thông báo đúng một lần. Trả số RFQ đã chuyển.
 */
function rfq_expire_due(PDO $pdo): int
{
    $ids = array_map('intval', array_column(db_all($pdo, "SELECT id FROM rfqs WHERE status = 'open' AND expires_at <= NOW() ORDER BY id LIMIT 50"), 'id'));
    $n = 0;
    foreach ($ids as $id) {
        $n += tx($pdo, function () use ($pdo, $id): int {
            $r = db_row($pdo, "SELECT * FROM rfqs WHERE id = ? AND status = 'open' AND expires_at <= NOW() FOR UPDATE", [$id]);
            if ($r === null || db_exec($pdo, "UPDATE rfqs SET status = 'expired', closed_at = expires_at WHERE id = ? AND status = 'open'", [$id]) !== 1) {
                return 0;
            }
            rfq_close_open_quotes($pdo, $r, 'đã hết hạn nhận báo giá', (string)$r['expires_at']);
            notify($pdo, (int)db_one($pdo, 'SELECT user_id FROM buyers WHERE id = ?', [(int)$r['buyer_id']]), 'rfq_expired',
                "RFQ {$r['code']} đã hết hạn", 'Hạn nhận báo giá đã qua.', "buyer/rfqs.php?id=$id");
            return 1;
        });
    }
    return $n;
}

// ===================================================================== UC-B13 quản lý RFQ

/** Gia hạn khi RFQ còn mở; hạn mới sau hạn cũ, sau hiện tại và không sau ngày cần hàng (BR14). */
function rfq_extend(PDO $pdo, int $userId, int $rfqId, string $raw): void
{
    tx($pdo, function () use ($pdo, $userId, $rfqId, $raw): void {
        $b = buyer_ctx($pdo, $userId);
        $r = rfq_lock($pdo, $rfqId, (int)$b['id']);
        rfq_assert_open($r);
        $new = supplier_datetime_parse($raw);
        if ($new === null) {
            throw new BizError('Chọn hạn mới (ngày và giờ).');
        }
        if ($new <= $r['expires_at'] || (int)db_one($pdo, 'SELECT ? > NOW()', [$new]) !== 1) {
            throw new BizError('Hạn mới phải sau hạn hiện tại (' . date_vn($r['expires_at'], true) . ').');
        }
        if (substr($new, 0, 10) > $r['needed_by']) {
            throw new BizError('Hạn nhận báo giá không được sau ngày cần hàng ' . date_vn($r['needed_by']) . ' (BR14).');
        }
        db_exec($pdo, 'UPDATE rfqs SET expires_at = ? WHERE id = ?', [$new, $rfqId]);
        activity_log($pdo, $userId, 'rfq.extend', 'rfq', $rfqId, "Gia hạn {$r['code']} đến $new");
    });
}

/** Buyer đóng sớm RFQ đang mở; báo giá còn mở chuyển "Không được chọn" (BR21). */
function rfq_close(PDO $pdo, int $userId, int $rfqId): void
{
    tx($pdo, function () use ($pdo, $userId, $rfqId): void {
        $b = buyer_ctx($pdo, $userId);
        $r = rfq_lock($pdo, $rfqId, (int)$b['id']);
        rfq_assert_open($r);
        db_exec($pdo, "UPDATE rfqs SET status = 'closed', closed_by = ?, closed_at = NOW(), closed_reason = 'Buyer đóng sớm' WHERE id = ?", [$userId, $rfqId]);
        rfq_close_open_quotes($pdo, $r, 'đã được Buyer đóng');
        activity_log($pdo, $userId, 'rfq.close', 'rfq', $rfqId, "Đóng sớm {$r['code']}");
    });
}

/** Mời thêm nhà cung cấp khi RFQ còn mở (4a); chỉ nhận ứng viên tính lại lúc mời. Trả số lời mời mới. */
function rfq_invite_more(PDO $pdo, int $userId, int $rfqId, array $supplierIds): int
{
    return tx($pdo, function () use ($pdo, $userId, $rfqId, $supplierIds): int {
        $b = buyer_ctx($pdo, $userId);
        $r = rfq_lock($pdo, $rfqId, (int)$b['id']);
        rfq_assert_open($r);
        $scores = [];
        foreach (rfq_suggest($pdo, ['needed_by' => $r['needed_by'], 'province_id' => (int)$r['delivery_province_id'], 'items' => rfq_items($pdo, $rfqId)], null) as $s) {
            $scores[$s['supplier_id']] = $s['score'];
        }
        $ids = array_values(array_unique(array_map('intval', $supplierIds)));
        sort($ids);
        foreach ($ids as $sid) {
            if (!isset($scores[$sid])) {
                throw new BizError('Một nhà cung cấp đã chọn không còn phù hợp hoặc không còn hoạt động.');
            }
        }
        if ($ids === []) {
            throw new BizError('Chọn ít nhất một nhà cung cấp để mời.');
        }
        $n = rfq_insert_invites($pdo, $rfqId, (string)$r['code'], (string)$r['title'], $ids, $scores);
        activity_log($pdo, $userId, 'rfq.invite', 'rfq', $rfqId, "Mời thêm $n nhà cung cấp vào {$r['code']}");
        return $n;
    });
}

// ===================================================================== UC-S06 lời mời

/** Lời mời của Supplier vào RFQ (BR15); không được mời thì báo như không tồn tại */
function rfq_invitation(PDO $pdo, int $supplierId, int $rfqId, bool $lock = false): array
{
    $inv = db_row($pdo, 'SELECT * FROM rfq_suppliers WHERE rfq_id = ? AND supplier_id = ?' . ($lock ? ' FOR UPDATE' : ''), [$rfqId, $supplierId]);
    if ($inv === null) {
        throw new BizError('Không tìm thấy RFQ bạn được mời.');
    }
    return $inv;
}

/** Lần đầu Supplier mở RFQ: lời mời chuyển "Đã xem" (một câu lệnh có điều kiện, không cần transaction) */
function rfq_mark_viewed(PDO $pdo, int $supplierId, int $rfqId): void
{
    db_exec($pdo, "UPDATE rfq_suppliers SET status = 'viewed' WHERE rfq_id = ? AND supplier_id = ? AND status = 'invited'", [$rfqId, $supplierId]);
}

/** UC-S06: từ chối lời mời kèm lý do; chỉ khi chưa báo giá và RFQ còn mở. */
function rfq_decline(PDO $pdo, int $userId, int $rfqId, string $reason): void
{
    tx($pdo, function () use ($pdo, $userId, $rfqId, $reason): void {
        $s = supplier_ctx($pdo, $userId);
        $r = rfq_lock($pdo, $rfqId);
        $inv = rfq_invitation($pdo, (int)$s['id'], $rfqId, true);
        rfq_assert_open($r);
        if (!in_array($inv['status'], ['invited', 'viewed'], true)) {
            throw new BizError($inv['status'] === 'quoted' ? 'Bạn đã gửi báo giá; hãy rút báo giá nếu không cung cấp được nữa.' : 'Bạn đã từ chối lời mời này.');
        }
        $reason = clean_text($reason);
        if (str_length($reason) < 5 || str_length($reason) > 255) {
            throw new BizError('Lý do từ chối dài từ 5 đến 255 ký tự.');
        }
        db_exec($pdo, "UPDATE rfq_suppliers SET status = 'declined', decline_reason = ?, responded_at = NOW() WHERE id = ?", [$reason, (int)$inv['id']]);
        notify($pdo, (int)db_one($pdo, 'SELECT user_id FROM buyers WHERE id = ?', [(int)$r['buyer_id']]), 'invitation_declined',
            "Một nhà cung cấp từ chối {$r['code']}", "{$s['business_name']}: $reason", "buyer/rfqs.php?id=$rfqId");
        activity_log($pdo, $userId, 'rfq.decline', 'rfq', $rfqId, "Từ chối lời mời {$r['code']}");
    });
}

// ===================================================================== dòng báo giá

/**
 * Đọc các dòng báo giá từ form: $in[rfq_item_id] = [qty, price, product_id]. Dòng để trống cả số lượng và giá thì bỏ qua
 * (báo giá một phần). Số lượng theo đơn vị của dòng RFQ (đơn vị đếm chỉ nhận số nguyên, BR08); giá là số đồng nguyên.
 * Trả [dòng, lỗi]; khóa lỗi "line.{id}.qty|price|product".
 */
function quote_lines_parse(array $in, array $items, bool $allowProduct = true): array
{
    $lines = [];
    $e = [];
    foreach ($items as $it) {
        $id = (int)$it['id'];
        $row = is_array($in[$id] ?? null) ? $in[$id] : [];
        $qRaw = rfq_str($row['qty'] ?? '');
        $pRaw = rfq_str($row['price'] ?? '');
        if ($qRaw === '' && $pRaw === '') {
            continue;
        }
        [$q, $err] = supplier_qty_parse($qRaw, (string)$it['unit']);
        if ($err !== null) {
            $e["line.$id.qty"] = $err;
        }
        [$p, $err] = supplier_money_parse($pRaw);
        if ($err !== null) {
            $e["line.$id.price"] = $err;
        }
        $pid = $allowProduct ? (int)rfq_str($row['product_id'] ?? '') : 0;
        $lines[$id] = ['qty' => $q, 'price' => $p, 'product_id' => $pid > 0 ? $pid : null];
    }
    if ($lines === [] && $e === []) {
        $e['lines'] = 'Nhập đơn giá và số lượng cho ít nhất một dòng.';
    }
    return [$lines, $e];
}

/** Ngày giao dự kiến: hợp lệ và không ở quá khứ */
function quote_delivery_parse(string $raw): string
{
    $d = supplier_date_parse(trim($raw));
    if ($d === null) {
        throw new BizError('Chọn ngày giao dự kiến.');
    }
    if ($d < (new DateTime('now', new DateTimeZone('+07:00')))->format('Y-m-d')) {
        throw new BizError('Ngày giao dự kiến không được ở quá khứ.');
    }
    return $d;
}

function quote_message(string $raw): ?string
{
    $m = trim(str_replace("\r\n", "\n", $raw));
    if (str_length($m) > 2000) {
        throw new BizError('Lời nhắn tối đa 2.000 ký tự.');
    }
    return $m === '' ? null : $m;
}

/**
 * Kiểm tra và lưu các dòng điều khoản của một vòng. Gọi sau khi đã khóa RFQ và báo giá.
 * BR16: 0 < số lượng ≤ phần còn thiếu TẠI THỜI ĐIỂM NÀY (khóa dòng rfq_items). Nông sản liên kết: của chính Supplier,
 * chưa ngừng kinh doanh, cùng đơn vị với dòng RFQ, số lượng không vượt phần có thể đặt trừ phần dành cho đợt dư thừa
 * (kiểm tra sớm, 4a; khi chấp nhận kiểm tra lại).
 */
function quote_save_lines(PDO $pdo, int $rfqId, int $supplierId, int $negotiationId, array $lines): void
{
    if ($lines === []) {
        throw new BizError('Báo giá phải có ít nhất một dòng.');
    }
    ksort($lines);
    $roundTotal = 0.0;
    foreach ($lines as $itemId => $l) {
        $it = db_row($pdo, 'SELECT * FROM rfq_items WHERE id = ? AND rfq_id = ? FOR UPDATE', [(int)$itemId, $rfqId]);
        if ($it === null) {
            throw new BizError('Dòng báo giá không thuộc RFQ này.');
        }
        $name = $it['product_name'];
        $q = (float)$l['qty'];
        $missing = round((float)$it['quantity'] - (float)$it['fulfilled_quantity'], 2);
        if ($q <= 0 || $q > $missing + RFQ_QTY_EPS) {
            throw new BizError("$name: số lượng phải lớn hơn 0 và không vượt phần còn thiếu " . qty_vn(max(0.0, $missing), $it['unit']) . ' (BR16).');
        }
        if ((float)$l['price'] <= 0) {
            throw new BizError("$name: đơn giá phải lớn hơn 0.");
        }
        $roundTotal += round($q * (float)$l['price']);
        check_order_amount($roundTotal);
        if ($l['product_id'] !== null) {
            $p = db_row($pdo, 'SELECT * FROM products WHERE id = ? AND supplier_id = ?', [(int)$l['product_id'], $supplierId]);
            if ($p === null) {
                throw new BizError("$name: chỉ liên kết được với nông sản của chính bạn.");
            }
            if ($p['status'] === 'archived') {
                throw new BizError("$name: nông sản {$p['name']} đã ngừng kinh doanh.");
            }
            if ($p['unit'] !== $it['unit']) {
                throw new BizError("$name: nông sản {$p['name']} tính theo " . unit_label($p['unit']) . ', khác đơn vị của dòng RFQ (' . unit_label($it['unit']) . ').');
            }
            $free = stock_position($p, supplier_surplus_pool_row($pdo, (int)$p['id']))['free'];
            if ($q > $free + RFQ_QTY_EPS) {
                throw new BizError("$name: nông sản {$p['name']} chỉ còn " . qty_vn(max(0.0, $free), $p['unit']) . ' có thể đặt (ngoài phần giữ chỗ và phần dành cho đợt dư thừa).');
            }
        }
        db_exec($pdo, 'INSERT INTO quotation_items (negotiation_id, rfq_id, rfq_item_id, product_id, unit_price, quantity) VALUES (?, ?, ?, ?, ?, ?)',
            [$negotiationId, $rfqId, (int)$itemId, $l['product_id'], (float)$l['price'], $q]);
    }
}

/** Điều khoản của một vòng: các dòng kèm dòng RFQ */
function quote_round_lines(PDO $pdo, int $quotationId, int $round): array
{
    return db_all($pdo, 'SELECT qi.*, ri.product_name AS item_name, ri.unit, ri.category_id, ri.quantity AS need, ri.fulfilled_quantity,
                                p.name AS product_name, n.delivery_date
                         FROM negotiation_histories n JOIN quotation_items qi ON qi.negotiation_id = n.id
                         JOIN rfq_items ri ON ri.id = qi.rfq_item_id LEFT JOIN products p ON p.id = qi.product_id
                         WHERE n.quotation_id = ? AND n.round_no = ? ORDER BY ri.sort_order, ri.id', [$quotationId, $round]);
}

/** Tổng tiền của các dòng: thành tiền mỗi dòng làm tròn đến đồng, luôn tính ở server */
function quote_total(array $lines): float
{
    $t = 0.0;
    foreach ($lines as $l) {
        $t += round((float)$l['unit_price'] * (float)$l['quantity']);
    }
    return $t;
}

// ===================================================================== UC-S07 gửi báo giá

/** UC-S07: gửi báo giá (vòng 1), được báo giá một phần. Mỗi Supplier tối đa một báo giá cho mỗi RFQ (BR15). */
function quote_submit(PDO $pdo, int $userId, int $rfqId, array $lines, string $deliveryRaw, string $messageRaw): int
{
    return tx($pdo, function () use ($pdo, $userId, $rfqId, $lines, $deliveryRaw, $messageRaw): int {
        $s = supplier_ctx($pdo, $userId);
        $r = rfq_lock($pdo, $rfqId);
        $inv = rfq_invitation($pdo, (int)$s['id'], $rfqId, true);
        rfq_assert_open($r);
        if ($inv['status'] === 'declined') {
            throw new BizError('Bạn đã từ chối lời mời này nên không gửi báo giá được.');
        }
        if ($inv['status'] === 'quoted' || db_one($pdo, 'SELECT 1 FROM quotations WHERE rfq_id = ? AND supplier_id = ?', [$rfqId, (int)$s['id']]) !== false) {
            throw new BizError('Mỗi nhà cung cấp chỉ gửi một báo giá cho mỗi RFQ (BR15); hãy sửa báo giá đã gửi.');
        }
        $date = quote_delivery_parse($deliveryRaw);
        $msg = quote_message($messageRaw);
        $qid = db_insert($pdo, "INSERT INTO quotations (code, rfq_id, supplier_id, status, current_round) VALUES (?, ?, ?, 'waiting_buyer', 1)",
            [rfq_temp_code(), $rfqId, (int)$s['id']]);
        $code = doc_code($pdo, 'quotations', 'BG', $qid);
        $nid = db_insert($pdo, "INSERT INTO negotiation_histories (quotation_id, rfq_id, round_no, actor, action, delivery_date, message, created_by)
                                VALUES (?, ?, 1, 'supplier', 'submit', ?, ?, ?)", [$qid, $rfqId, $date, $msg, $userId]);
        quote_save_lines($pdo, $rfqId, (int)$s['id'], $nid, $lines);
        db_exec($pdo, "UPDATE rfq_suppliers SET status = 'quoted', responded_at = NOW() WHERE id = ?", [(int)$inv['id']]);
        notify($pdo, (int)db_one($pdo, 'SELECT user_id FROM buyers WHERE id = ?', [(int)$r['buyer_id']]), 'quotation_new',
            "Báo giá mới cho {$r['code']}", "{$s['business_name']} đã gửi báo giá $code.", "buyer/quotations.php?id=$qid");
        activity_log($pdo, $userId, 'quotation.submit', 'quotation', $qid, "Gửi $code cho {$r['code']}");
        return $qid;
    });
}

// ===================================================================== thương lượng

/**
 * Khóa RFQ rồi báo giá, kiểm tra chủ sở hữu trước, rồi BR19. $side 'buyer' | 'supplier', $ownerId là buyer_id hoặc supplier_id.
 * $expectedRound: số vòng người dùng đang xem; khác vòng hiện hành thì từ chối (báo giá vừa đổi).
 */
function quote_lock(PDO $pdo, int $quotationId, string $side, int $ownerId, ?int $expectedRound = null): array
{
    $rfqId = db_one($pdo, 'SELECT rfq_id FROM quotations WHERE id = ?', [$quotationId]);
    $notFound = new BizError('Không tìm thấy báo giá của bạn.');
    if ($rfqId === false) {
        throw $notFound;
    }
    $r = db_row($pdo, 'SELECT r.*, NOW() >= r.expires_at AS is_past FROM rfqs r WHERE r.id = ? FOR UPDATE', [(int)$rfqId]);
    // Chỉ khóa dòng báo giá: JOIN suppliers ... FOR UPDATE khóa X cả dòng nhà cung cấp, đụng khóa S của khóa ngoại khi đặt hàng (deadlock)
    $q = db_row($pdo, 'SELECT * FROM quotations WHERE id = ? FOR UPDATE', [$quotationId]);
    if ($q !== null) {
        $q += db_row($pdo, 'SELECT user_id AS supplier_user_id, business_name AS supplier_name FROM suppliers WHERE id = ?', [(int)$q['supplier_id']]);
    }
    if ($r === null || $q === null || ($side === 'buyer' ? (int)$r['buyer_id'] : (int)$q['supplier_id']) !== $ownerId) {
        throw $notFound;
    }
    if (!in_array($q['status'], QUOTE_OPEN, true)) {
        throw new BizError("Báo giá {$q['code']} đã kết thúc (" . mb_strtolower(label_text(QUOTATION_STATUS_LABELS, $q['status']), 'UTF-8') . ').');
    }
    rfq_assert_open($r);
    if ($expectedRound !== null && (int)$q['current_round'] !== $expectedRound) {
        throw new BizError("Báo giá {$q['code']} vừa được cập nhật sang vòng {$q['current_round']}. Hãy xem lại điều khoản mới rồi thao tác lại.");
    }
    return [$r, $q];
}

/** Thêm vòng mới (BR17: tối đa rfq_max_rounds() vòng), lưu dòng, đổi trạng thái, thông báo bên kia. Trả số vòng mới. */
function quote_add_round(PDO $pdo, array $r, array $q, string $actor, string $action, int $userId, array $lines, string $date, ?string $msg, string $newStatus): int
{
    $round = (int)$q['current_round'] + 1;
    if ($round > rfq_max_rounds()) {
        throw new BizError("Báo giá {$q['code']} đã đủ " . rfq_max_rounds() . ' vòng (BR17): chỉ còn chấp nhận, từ chối hoặc rút.');
    }
    $nid = db_insert($pdo, 'INSERT INTO negotiation_histories (quotation_id, rfq_id, round_no, actor, action, delivery_date, message, created_by)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [(int)$q['id'], (int)$r['id'], $round, $actor, $action, $date, $msg, $userId]);
    quote_save_lines($pdo, (int)$r['id'], (int)$q['supplier_id'], $nid, $lines);
    db_exec($pdo, 'UPDATE quotations SET current_round = ?, status = ? WHERE id = ?', [$round, $newStatus, (int)$q['id']]);
    if ($actor === 'buyer') {
        notify($pdo, (int)$q['supplier_user_id'], 'negotiation_reply', "Buyer trả giá {$q['code']}", "Vòng $round của {$r['code']}" . ($msg !== null ? ": $msg" : '.'),
            "supplier/quotations.php?id={$q['id']}");
    } else {
        notify($pdo, (int)db_one($pdo, 'SELECT user_id FROM buyers WHERE id = ?', [(int)$r['buyer_id']]), 'negotiation_reply',
            "Có đề nghị mới cho {$q['code']}", "{$q['supplier_name']}, vòng $round" . ($msg !== null ? ": $msg" : '.'), "buyer/quotations.php?id={$q['id']}");
    }
    activity_log($pdo, $userId, 'quotation.' . $action, 'quotation', (int)$q['id'], "{$q['code']} vòng $round");
    return $round;
}

/**
 * UC-B11: Buyer trả giá khi đến lượt mình. Chỉ sửa hoặc bỏ dòng của vòng hiện hành, không thêm dòng, không đổi nông sản
 * liên kết (giữ theo vòng hiện hành). Báo giá chuyển "Chờ Supplier phản hồi".
 */
function quote_counter_buyer(PDO $pdo, int $userId, int $quotationId, int $expectedRound, array $lines, string $deliveryRaw, string $messageRaw): int
{
    return tx($pdo, function () use ($pdo, $userId, $quotationId, $expectedRound, $lines, $deliveryRaw, $messageRaw): int {
        $b = buyer_ctx($pdo, $userId);
        [$r, $q] = quote_lock($pdo, $quotationId, 'buyer', (int)$b['id'], $expectedRound);
        if ($q['status'] !== 'waiting_buyer') {
            throw new BizError('Báo giá đang chờ nhà cung cấp phản hồi, chưa tới lượt bạn trả giá.');
        }
        $current = [];
        foreach (quote_round_lines($pdo, $quotationId, (int)$q['current_round']) as $l) {
            $current[(int)$l['rfq_item_id']] = $l['product_id'] !== null ? (int)$l['product_id'] : null;
        }
        foreach ($lines as $itemId => &$l) {
            if (!array_key_exists((int)$itemId, $current)) {
                throw new BizError('Trả giá chỉ sửa hoặc bỏ dòng của vòng hiện hành, không thêm dòng mới.');
            }
            $l['product_id'] = $current[(int)$itemId];
        }
        unset($l);
        return quote_add_round($pdo, $r, $q, 'buyer', 'counter', $userId, $lines, quote_delivery_parse($deliveryRaw), quote_message($messageRaw), 'waiting_supplier');
    });
}

/**
 * UC-S08: Supplier đưa điều khoản mới. Đang "Chờ Buyer" là tự sửa (revise, 1a); đang "Chờ Supplier" là đề nghị mới (counter).
 * Được báo giá lại bất kỳ dòng nào của RFQ; mỗi vòng kiểm tra lại BR16. Báo giá chuyển "Chờ Buyer phản hồi".
 */
function quote_supplier_offer(PDO $pdo, int $userId, int $quotationId, int $expectedRound, array $lines, string $deliveryRaw, string $messageRaw): int
{
    return tx($pdo, function () use ($pdo, $userId, $quotationId, $expectedRound, $lines, $deliveryRaw, $messageRaw): int {
        $s = supplier_ctx($pdo, $userId);
        [$r, $q] = quote_lock($pdo, $quotationId, 'supplier', (int)$s['id'], $expectedRound);
        $action = $q['status'] === 'waiting_buyer' ? 'revise' : 'counter';
        return quote_add_round($pdo, $r, $q, 'supplier', $action, $userId, $lines, quote_delivery_parse($deliveryRaw), quote_message($messageRaw), 'waiting_buyer');
    });
}

/** UC-S08 (a): Supplier đồng ý đề nghị của Buyer: vòng mới chép nguyên điều khoản và ngày giao của vòng Buyer. */
function quote_agree(PDO $pdo, int $userId, int $quotationId, int $expectedRound, string $messageRaw = ''): int
{
    return tx($pdo, function () use ($pdo, $userId, $quotationId, $expectedRound, $messageRaw): int {
        $s = supplier_ctx($pdo, $userId);
        [$r, $q] = quote_lock($pdo, $quotationId, 'supplier', (int)$s['id'], $expectedRound);
        if ($q['status'] !== 'waiting_supplier') {
            throw new BizError('Chỉ đồng ý được khi Buyer vừa đưa đề nghị.');
        }
        $lines = [];
        $date = null;
        foreach (quote_round_lines($pdo, $quotationId, (int)$q['current_round']) as $l) {
            $lines[(int)$l['rfq_item_id']] = ['qty' => (float)$l['quantity'], 'price' => (float)$l['unit_price'],
                                              'product_id' => $l['product_id'] !== null ? (int)$l['product_id'] : null];
            $date = $l['delivery_date'];
        }
        return quote_add_round($pdo, $r, $q, 'supplier', 'agree', $userId, $lines, (string)$date, quote_message($messageRaw) ?? 'Đồng ý đề nghị của Buyer.', 'waiting_buyer');
    });
}

/** Sự kiện kết thúc (BR17: ghi lịch sử, không tạo vòng) */
function quote_end_event(PDO $pdo, array $q, string $actor, string $action, int $userId, ?string $msg): void
{
    db_exec($pdo, 'INSERT INTO negotiation_histories (quotation_id, rfq_id, round_no, actor, action, message, created_by) VALUES (?, ?, NULL, ?, ?, ?, ?)',
        [(int)$q['id'], (int)$q['rfq_id'], $actor, $action, $msg, $userId]);
}

/** UC-B11 (1b): Buyer từ chối báo giá đang mở (cả khi đang chờ Supplier). */
function quote_reject(PDO $pdo, int $userId, int $quotationId, string $messageRaw = ''): void
{
    tx($pdo, function () use ($pdo, $userId, $quotationId, $messageRaw): void {
        $b = buyer_ctx($pdo, $userId);
        [$r, $q] = quote_lock($pdo, $quotationId, 'buyer', (int)$b['id']);
        $msg = quote_message($messageRaw);
        quote_end_event($pdo, $q, 'buyer', 'reject', $userId, $msg);
        db_exec($pdo, "UPDATE quotations SET status = 'rejected', closed_at = NOW() WHERE id = ?", [$quotationId]);
        notify($pdo, (int)$q['supplier_user_id'], 'quotation_rejected', "Báo giá {$q['code']} bị từ chối", "Buyer từ chối báo giá cho {$r['code']}" . ($msg !== null ? ": $msg" : '.'),
            "supplier/quotations.php?id=$quotationId");
        activity_log($pdo, $userId, 'quotation.reject', 'quotation', $quotationId, "Từ chối {$q['code']}");
    });
}

/** UC-S08 (c): Supplier rút báo giá đang mở. */
function quote_withdraw(PDO $pdo, int $userId, int $quotationId, string $messageRaw = ''): void
{
    tx($pdo, function () use ($pdo, $userId, $quotationId, $messageRaw): void {
        $s = supplier_ctx($pdo, $userId);
        [$r, $q] = quote_lock($pdo, $quotationId, 'supplier', (int)$s['id']);
        $msg = quote_message($messageRaw);
        quote_end_event($pdo, $q, 'supplier', 'withdraw', $userId, $msg);
        db_exec($pdo, "UPDATE quotations SET status = 'withdrawn', closed_at = NOW() WHERE id = ?", [$quotationId]);
        notify($pdo, (int)db_one($pdo, 'SELECT user_id FROM buyers WHERE id = ?', [(int)$r['buyer_id']]), 'quotation_withdrawn',
            "{$q['supplier_name']} rút báo giá {$q['code']}", "Báo giá cho {$r['code']} đã được rút" . ($msg !== null ? ": $msg" : '.'), "buyer/quotations.php?id=$quotationId");
        activity_log($pdo, $userId, 'quotation.withdraw', 'quotation', $quotationId, "Rút {$q['code']}");
    });
}

// ===================================================================== UC-B12 chấp nhận báo giá

/**
 * UC-B12: chấp nhận cả báo giá theo vòng cuối của Supplier, tạo đơn "Đã xác nhận" (BR18–BR23). Trả id đơn.
 * Kiểm tra lại toàn bộ trong transaction: RFQ mở và chưa tới hạn, báo giá chờ Buyer đúng vòng đang xem, địa chỉ của Buyer,
 * phương thức thanh toán, nhà cung cấp còn duyệt và hoạt động, từng dòng không vượt phần còn thiếu, nông sản liên kết
 * chưa ngừng kinh doanh và không bị Admin ẩn (tạm ngừng bán vẫn cho chốt), đủ hàng ngoài phần giữ chỗ và phần đợt dư thừa.
 * Thiếu hàng: rollback rồi thông báo Supplier cập nhật tồn kho (3c).
 */
function quote_accept(PDO $pdo, int $userId, int $quotationId, int $expectedRound, int $addressId, string $method, ?string $deliverySeen = null): int
{
    $short = null;
    try {
        return tx($pdo, function () use ($pdo, $userId, $quotationId, $expectedRound, $addressId, $method, &$short, $deliverySeen): int {
            $short = null;   // tx() có thể chạy lại
            $b = buyer_ctx($pdo, $userId);
            [$r, $q] = quote_lock($pdo, $quotationId, 'buyer', (int)$b['id'], $expectedRound);
            if ($q['status'] !== 'waiting_buyer') {
                throw new BizError('Chỉ chấp nhận được báo giá đang chờ bạn phản hồi, vòng cuối do nhà cung cấp đưa ra (BR18).');
            }
            if (!isset(RFQ_PAYMENT_METHODS[$method])) {
                throw new BizError('Chọn phương thức thanh toán.');
            }
            $addr = db_row($pdo, 'SELECT * FROM buyer_addresses WHERE id = ? AND buyer_id = ? LOCK IN SHARE MODE', [$addressId, (int)$b['id']]);
            if ($addr === null) {
                throw new BizError('Chọn địa chỉ nhận hàng trong sổ địa chỉ của bạn.');
            }
            if ($deliverySeen !== null && $deliverySeen !== delivery_fingerprint($addr)) {
                throw new BizError('Thông tin nhận hàng đã thay đổi hoặc trang đã hết hạn. Hãy xem lại báo giá trước khi chấp nhận.');
            }
            $sup = db_row($pdo, 'SELECT s.approval_status, u.status FROM suppliers s JOIN users u ON u.id = s.user_id WHERE s.id = ?', [(int)$q['supplier_id']]);
            if ($sup['status'] !== 'active') {
                throw new BizError("Tài khoản của {$q['supplier_name']} đang bị khóa nên chưa chấp nhận được báo giá này (BR03).");
            }
            if ($sup['approval_status'] !== 'approved') {
                throw new BizError("Hồ sơ của {$q['supplier_name']} không còn ở trạng thái đã duyệt nên chưa chấp nhận được báo giá này (BR02).");
            }
            $nid = (int)db_one($pdo, 'SELECT id FROM negotiation_histories WHERE quotation_id = ? AND round_no = ?', [$quotationId, (int)$q['current_round']]);
            $lines = db_all($pdo, 'SELECT qi.*, ri.product_name AS item_name, ri.category_id, ri.unit, ri.quantity AS need, ri.fulfilled_quantity
                                   FROM quotation_items qi JOIN rfq_items ri ON ri.id = qi.rfq_item_id
                                   WHERE qi.negotiation_id = ? ORDER BY ri.id FOR UPDATE', [$nid]);
            if ($lines === []) {
                throw new BizError('Báo giá không có dòng nào để chốt.');
            }
            foreach ($lines as $l) {                                            // BR20
                $missing = round((float)$l['need'] - (float)$l['fulfilled_quantity'], 2);
                if ((float)$l['quantity'] > $missing + RFQ_QTY_EPS) {
                    throw new BizError("{$l['item_name']}: báo giá " . qty_vn((float)$l['quantity'], $l['unit']) . ' nhưng chỉ còn thiếu '
                        . qty_vn(max(0.0, $missing), $l['unit']) . '. Hãy trả giá lại với số lượng phù hợp (BR20).');
                }
            }
            $linked = array_values(array_filter($lines, static fn(array $l): bool => $l['product_id'] !== null));
            usort($linked, static fn(array $a, array $b): int => [(int)$a['product_id'], (int)$a['id']] <=> [(int)$b['product_id'], (int)$b['id']]);
            $names = [];
            foreach ($linked as $l) {                                           // BR22, khóa nông sản theo id tăng dần
                $p = db_row($pdo, 'SELECT * FROM products WHERE id = ? FOR UPDATE', [(int)$l['product_id']]);
                $names[(int)$p['id']] = (string)$p['name'];
                if ($p['status'] === 'archived') {
                    throw new BizError("Dòng {$l['item_name']}: nông sản {$p['name']} đã ngừng kinh doanh sau khi báo giá, không chốt được. Hãy trả giá để nhà cung cấp đưa điều khoản mới.");
                }
                if ((int)$p['is_hidden'] === 1) {
                    throw new BizError("Dòng {$l['item_name']}: nông sản {$p['name']} đang bị quản trị viên ẩn, không chốt được.");
                }
                if ($p['unit'] !== $l['unit']) {
                    throw new BizError("Dòng {$l['item_name']}: nông sản {$p['name']} đã đổi đơn vị, không còn khớp dòng RFQ.");
                }
                $pool = supplier_surplus_pool(supplier_surplus_pool_row($pdo, (int)$p['id'], true));
                $ok = db_exec($pdo, 'UPDATE products SET stock_quantity = stock_quantity - ?
                                     WHERE id = ? AND stock_quantity - reserved_quantity - ? >= ? - 0.001',
                    [(float)$l['quantity'], (int)$p['id'], $pool, (float)$l['quantity']]);
                if ($ok !== 1) {
                    $short = ['user' => (int)$q['supplier_user_id'], 'product' => $p, 'code' => $q['code'], 'qid' => $quotationId];
                    throw new BizError("Dòng {$l['item_name']}: nông sản {$p['name']} không đủ số lượng có thể đặt (ngoài phần giữ chỗ và phần dành cho đợt dư thừa). Nhà cung cấp đã được nhắc cập nhật tồn kho.");
                }
            }
            $total = quote_total($lines);
            check_order_amount($total);
            $orderId = db_insert($pdo, "INSERT INTO orders (code, buyer_id, supplier_id, source, quotation_id, status, payment_method, payment_status,
                                          receiver_name, receiver_phone, delivery_province_id, delivery_address_line, total_amount, confirmed_at)
                                        VALUES (?, ?, ?, 'rfq', ?, 'confirmed', ?, 'unpaid', ?, ?, ?, ?, ?, NOW())",
                [rfq_temp_code(), (int)$b['id'], (int)$q['supplier_id'], $quotationId, $method, $addr['receiver_name'], $addr['receiver_phone'],
                 (int)$addr['province_id'], $addr['address_line'], $total]);
            $code = doc_code($pdo, 'orders', 'DH', $orderId);
            foreach ($lines as $l) {
                $pid = $l['product_id'] !== null ? (int)$l['product_id'] : null;
                db_exec($pdo, "INSERT INTO order_details (order_id, product_id, category_id, quotation_item_id, product_name, unit, quantity, unit_price,
                                                          price_type, line_total, stock_deducted)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'quotation', ?, ?)",
                    [$orderId, $pid, (int)$l['category_id'], (int)$l['id'], $pid !== null ? $names[$pid] : $l['item_name'], $l['unit'],
                     (float)$l['quantity'], (float)$l['unit_price'], round((float)$l['unit_price'] * (float)$l['quantity']), $pid !== null ? 1 : 0]);
                db_exec($pdo, 'UPDATE rfq_items SET fulfilled_quantity = fulfilled_quantity + ? WHERE id = ?', [(float)$l['quantity'], (int)$l['rfq_item_id']]);
            }
            $errs = rfq_order_line_errors($pdo, $orderId);
            if ($errs !== []) {
                throw new BizError('Dòng đơn không khớp báo giá được chấp nhận: ' . implode('; ', $errs));
            }
            db_exec($pdo, "INSERT INTO payments (order_id, method, amount, status) VALUES (?, ?, ?, 'unpaid')", [$orderId, $method, $total]);
            db_exec($pdo, "INSERT INTO order_status_histories (order_id, from_status, to_status, changed_by, note) VALUES (?, NULL, 'confirmed', ?, ?)",
                [$orderId, $userId, "Tạo từ báo giá {$q['code']} của {$r['code']}"]);
            quote_end_event($pdo, $q, 'buyer', 'accept', $userId, "Chốt báo giá, hệ thống tạo đơn $code.");
            db_exec($pdo, "UPDATE quotations SET status = 'accepted', accepted_at = NOW() WHERE id = ?", [$quotationId]);
            notify($pdo, (int)$q['supplier_user_id'], 'quotation_accepted', "Báo giá {$q['code']} được chấp nhận",
                "Đơn $code (" . money($total) . ") đã được tạo ở trạng thái Đã xác nhận.", "supplier/quotations.php?id=$quotationId");
            if ((int)db_one($pdo, 'SELECT COUNT(*) FROM rfq_items WHERE rfq_id = ? AND fulfilled_quantity < quantity', [(int)$r['id']]) === 0) {
                db_exec($pdo, "UPDATE rfqs SET status = 'completed', closed_at = NOW() WHERE id = ?", [(int)$r['id']]);
                rfq_close_open_quotes($pdo, $r, 'đã chốt đủ số lượng');
            }
            activity_log($pdo, $userId, 'quotation.accept', 'quotation', $quotationId, "Chấp nhận {$q['code']}, tạo đơn $code");
            return $orderId;
        });
    } catch (BizError $e) {
        if ($short !== null) {   // 3c: thông báo ngoài transaction đã rollback
            notify($pdo, $short['user'], 'stock_short', "Thiếu hàng khi chốt {$short['code']}",
                "Buyer không chốt được vì {$short['product']['name']} không đủ số lượng có thể đặt. Hãy cập nhật tồn kho hoặc đưa điều khoản mới.",
                "supplier/quotations.php?id={$short['qid']}");
        }
        throw $e;
    }
}

/**
 * Quy tắc do PHP bảo đảm (bản mẫu order_quotation_line_errors): mỗi dòng của đơn RFQ trỏ tới dòng báo giá đúng báo giá,
 * đúng vòng được chấp nhận, cùng số lượng và đơn giá; mỗi dòng điều khoản của vòng đó có đúng một dòng đơn. Mảng rỗng là đúng.
 */
function rfq_order_line_errors(PDO $pdo, int $orderId): array
{
    $o = db_row($pdo, 'SELECT o.source, o.quotation_id, q.current_round,
                              (SELECT n.id FROM negotiation_histories n WHERE n.quotation_id = q.id AND n.round_no = q.current_round) AS round_id
                       FROM orders o LEFT JOIN quotations q ON q.id = o.quotation_id WHERE o.id = ?', [$orderId]);
    if ($o === null || $o['source'] !== 'rfq') {
        return [];
    }
    $errs = [];
    foreach (db_all($pdo, 'SELECT od.id, od.quantity, od.unit_price, qi.id AS qi_id, qi.negotiation_id, qi.quantity AS qi_qty, qi.unit_price AS qi_price,
                                  n.quotation_id AS qi_quotation, n.round_no AS qi_round
                           FROM order_details od LEFT JOIN quotation_items qi ON qi.id = od.quotation_item_id
                           LEFT JOIN negotiation_histories n ON n.id = qi.negotiation_id WHERE od.order_id = ? ORDER BY od.id', [$orderId]) as $d) {
        if ($d['qi_id'] === null) {
            $errs[] = "dòng #{$d['id']} không trỏ tới dòng báo giá";
        } elseif ((int)$d['qi_quotation'] !== (int)$o['quotation_id']) {
            $errs[] = "dòng #{$d['id']} trỏ tới dòng của báo giá khác";
        } elseif ((int)$d['negotiation_id'] !== (int)$o['round_id']) {
            $errs[] = "dòng #{$d['id']} trỏ tới vòng {$d['qi_round']}, không phải vòng được chấp nhận {$o['current_round']}";
        } elseif (abs((float)$d['quantity'] - (float)$d['qi_qty']) > RFQ_QTY_EPS || abs((float)$d['unit_price'] - (float)$d['qi_price']) > 0.001) {
            $errs[] = "dòng #{$d['id']} khác số lượng hoặc đơn giá đã chốt";
        }
    }
    foreach (db_all($pdo, 'SELECT qi.id FROM quotation_items qi WHERE qi.negotiation_id = ?
                           AND (SELECT COUNT(*) FROM order_details od WHERE od.order_id = ? AND od.quotation_item_id = qi.id) <> 1',
        [(int)$o['round_id'], $orderId]) as $m) {
        $errs[] = "dòng báo giá #{$m['id']} của vòng được chấp nhận không có đúng một dòng đơn";
    }
    return $errs;
}

// ===================================================================== đọc cho các trang

/** Báo giá của RFQ kèm tổng tiền vòng hiện hành (bảng so sánh B10, chỉ Buyer chủ RFQ dùng) */
function rfq_quotes_for_buyer(PDO $pdo, int $rfqId): array
{
    $out = [];
    foreach (db_all($pdo, "SELECT q.*, s.business_name, s.slug, s.rating_avg, s.rating_count FROM quotations q JOIN suppliers s ON s.id = q.supplier_id
                           WHERE q.rfq_id = ? AND q.status IN ('waiting_buyer','waiting_supplier','accepted') ORDER BY q.id", [$rfqId]) as $q) {
        $lines = quote_round_lines($pdo, (int)$q['id'], (int)$q['current_round']);
        $q['lines'] = [];
        foreach ($lines as $l) {
            $q['lines'][(int)$l['rfq_item_id']] = $l;
        }
        $q['total'] = quote_total($lines);
        $q['delivery_date'] = $lines[0]['delivery_date'] ?? null;
        $out[] = $q;
    }
    return $out;
}

/** Lịch sử thương lượng: các sự kiện kèm điều khoản của vòng (nếu có) */
function quote_history(PDO $pdo, int $quotationId): array
{
    $events = db_all($pdo, 'SELECT * FROM negotiation_histories WHERE quotation_id = ? ORDER BY created_at, id', [$quotationId]);
    foreach ($events as &$ev) {
        $ev['lines'] = $ev['round_no'] !== null ? quote_round_lines($pdo, $quotationId, (int)$ev['round_no']) : [];
    }
    unset($ev);
    return $events;
}

/** Đơn tạo từ báo giá (chỉ xem; quản lý đơn thuộc Giai đoạn 8) */
function rfq_order_of_quote(PDO $pdo, int $quotationId): ?array
{
    $o = db_row($pdo, 'SELECT o.*, pr.name AS province_name FROM orders o JOIN provinces pr ON pr.id = o.delivery_province_id WHERE o.quotation_id = ?', [$quotationId]);
    if ($o !== null) {
        $o['details'] = db_all($pdo, 'SELECT * FROM order_details WHERE order_id = ? ORDER BY id', [(int)$o['id']]);
    }
    return $o;
}

// ===================================================================== hiển thị dùng chung cho trang Supplier

/** Nông sản của Supplier liên kết được với dòng RFQ đơn vị $unit: chưa ngừng kinh doanh, cùng đơn vị */
function quote_product_options(PDO $pdo, int $supplierId, string $unit): array
{
    $out = [];
    foreach (db_all($pdo, "SELECT id, name, unit, stock_quantity, reserved_quantity, status FROM products
                           WHERE supplier_id = ? AND unit = ? AND status <> 'archived' ORDER BY name", [$supplierId, $unit]) as $p) {
        $out[(int)$p['id']] = $p['name'] . ' (có thể đặt ' . qty_vn(stock_position($p, supplier_surplus_pool_row($pdo, (int)$p['id']))['free'], $p['unit']) . ($p['status'] === 'active' ? '' : ', tạm ngừng bán') . ')';
    }
    return $out;
}

/**
 * Các ô báo giá theo từng dòng RFQ cho Supplier: số lượng, đơn giá, nông sản liên kết. $values[rfq_item_id] = [qty, price, product_id]
 * (chuỗi). Dòng để trống cả số lượng và giá là không báo giá dòng đó.
 */
function quote_lines_form(PDO $pdo, int $supplierId, array $items, array $values, array $errors): string
{
    ob_start();
    foreach ($items as $it) {
        $iid = (int)$it['id'];
        $v = $values[$iid] ?? [];
        $missing = max(0.0, (float)$it['quantity'] - (float)$it['fulfilled_quantity']);
        $opts = quote_product_options($pdo, $supplierId, (string)$it['unit']); ?>
        <fieldset class="rfq-item" data-rfq-line>
          <legend class="rfq-item__title"><?= e($it['product_name']) ?> · còn thiếu <?= e(qty_vn($missing, $it['unit'])) ?>
            <?php if ($it['target_price'] !== null): ?><span class="small fw-normal">· giá mong muốn <?= e(money((float)$it['target_price'])) ?></span><?php endif; ?></legend>
          <div class="row g-2">
            <div class="col-6 col-md-3"><label class="form-label small" for="q_<?= (int)$iid ?>">Số lượng (<?= e(unit_label($it['unit'])) ?>)</label>
              <input class="form-control<?= is_invalid($errors, "line.$iid.qty") ?>" id="q_<?= (int)$iid ?>" name="lines[<?= (int)$iid ?>][qty]" inputmode="decimal" data-rfq-qty
                     value="<?= e((string)($v['qty'] ?? '')) ?>"><?= field_error($errors, "line.$iid.qty") ?></div>
            <div class="col-6 col-md-3"><label class="form-label small" for="p_<?= (int)$iid ?>">Đơn giá (đ)</label>
              <input class="form-control<?= is_invalid($errors, "line.$iid.price") ?>" id="p_<?= (int)$iid ?>" name="lines[<?= (int)$iid ?>][price]" inputmode="numeric" data-rfq-price
                     value="<?= e((string)($v['price'] ?? '')) ?>"><?= field_error($errors, "line.$iid.price") ?></div>
            <div class="col-md-6"><label class="form-label small" for="l_<?= (int)$iid ?>">Liên kết nông sản đang bán (trừ kho khi chốt)</label>
              <select class="form-select" id="l_<?= (int)$iid ?>" name="lines[<?= (int)$iid ?>][product_id]">
                <option value="">Không liên kết</option>
                <?php foreach ($opts as $pid => $label): ?><option value="<?= (int)$pid ?>"<?= selected((string)($v['product_id'] ?? ''), $pid) ?>><?= e($label) ?></option><?php endforeach; ?>
              </select></div>
          </div>
          <div class="form-text" data-rfq-line-total></div>
        </fieldset>
        <?php
    }
    return (string)ob_get_clean();
}
