<?php
/**
 * File: buyer/quotations.php
 * UC-B11 Thương lượng và UC-B12 Chấp nhận báo giá.
 * - Không có ?id: báo giá nhận được cho các RFQ của Buyer, lọc theo trạng thái.
 * - ?id=<báo giá>: chỉ báo giá thuộc RFQ của Buyer (khác thì 404). Lịch sử các vòng; khi đến lượt Buyer: trả giá (sửa hoặc
 *   bỏ dòng của vòng hiện hành), từ chối, chấp nhận. Chấp nhận qua hai bước: "Xem lại" hiện tóm tắt tổng tiền, địa chỉ,
 *   phương thức; "Xác nhận chấp nhận" mới tạo đơn. Mọi thao tác gửi kèm số vòng đang xem (báo giá vừa đổi thì từ chối).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_BUYER);
$pdo = db();
$bid = (int)$me['buyer_id'];
$uid = (int)$me['id'];
rfq_expire_due($pdo);

$id = (int)query('id');
$q = null;
if ($id > 0) {
    $q = db_row($pdo, 'SELECT q.*, r.code AS rfq_code, r.title AS rfq_title, r.status AS rfq_status, r.expires_at, r.needed_by,
                              NOW() >= r.expires_at AS is_past, s.business_name, s.slug, s.rating_avg, s.rating_count
                       FROM quotations q JOIN rfqs r ON r.id = q.rfq_id JOIN suppliers s ON s.id = q.supplier_id
                       WHERE q.id = ? AND r.buyer_id = ?', [$id, $bid]);
    if ($q === null) {
        abort(404, 'Không tìm thấy báo giá của bạn.');
    }
}

$errors = [];
$review = null;      // bước xác nhận chấp nhận
$counterOld = null;  // giá trị form trả giá khi có lỗi
if (is_post()) {
    csrf_verify();
    $action = input('action');
    $round = (int)input('round');
    try {
        if ($q === null) {
            throw new BizError('Thao tác không hợp lệ.');
        }
        if ($action === 'counter') {
            $counterOld = is_array($_POST['lines'] ?? null) ? $_POST['lines'] : [];
            $current = quote_round_lines($pdo, $id, (int)$q['current_round']);
            $items = array_map(static fn(array $l): array => ['id' => $l['rfq_item_id'], 'unit' => $l['unit']], $current);
            [$lines, $errors] = quote_lines_parse($counterOld, $items, false);
            if ($errors === []) {
                $n = quote_counter_buyer($pdo, $uid, $id, $round, $lines, input('delivery_date'), input_raw('message'));
                flash('success', "Đã gửi đề nghị vòng $n. Báo giá chờ nhà cung cấp phản hồi.");
                redirect('buyer/quotations.php', ['id' => $id]);
            }
        } elseif ($action === 'reject') {
            quote_reject($pdo, $uid, $id, input_raw('message'));
            flash('success', 'Đã từ chối báo giá.');
            redirect('buyer/quotations.php', ['id' => $id]);
        } elseif ($action === 'review') {
            $addr = db_row($pdo, 'SELECT a.*, p.name AS province_name FROM buyer_addresses a JOIN provinces p ON p.id = a.province_id
                                  WHERE a.id = ? AND a.buyer_id = ?', [(int)input('address_id'), $bid]);
            $method = input('payment_method');
            if ($addr === null) {
                $errors['address_id'] = 'Chọn địa chỉ nhận hàng trong sổ địa chỉ của bạn.';
            }
            if (!isset(RFQ_PAYMENT_METHODS[$method])) {
                $errors['payment_method'] = 'Chọn phương thức thanh toán.';
            }
            if ($round !== (int)$q['current_round']) {
                throw new BizError("Báo giá vừa được cập nhật sang vòng {$q['current_round']}. Hãy xem lại điều khoản mới.");
            }
            if ($errors === []) {
                $review = ['addr' => $addr, 'method' => $method];
                $reviewKey = bin2hex(random_bytes(12));
                $scope = implode('-', [$id, $round, $addr['id'], $method]);
                $_SESSION['quote_seen'][$reviewKey] = [$scope, delivery_fingerprint($addr)];
                $_SESSION['quote_seen'] = array_slice($_SESSION['quote_seen'], -20, null, true);
                $_SESSION['quote_last'] = $reviewKey;
            }
        } elseif ($action === 'accept') {
            $reviewKey = input('review_key', $_SESSION['quote_last'] ?? '');
            [$scope, $seen] = $_SESSION['quote_seen'][$reviewKey] ?? ['', ''];
            $expected = implode('-', [$id, $round, (int)input('address_id'), input('payment_method')]);
            $orderId = quote_accept($pdo, $uid, $id, $round, (int)input('address_id'), input('payment_method'),
                $scope === $expected ? $seen : '');
            unset($_SESSION['quote_seen'][$reviewKey]);
            $code = db_one($pdo, 'SELECT code FROM orders WHERE id = ?', [$orderId]);
            flash('success', "Đã chấp nhận báo giá. Đơn $code được tạo ở trạng thái Đã xác nhận.");
            redirect('buyer/rfqs.php', ['id' => (int)$q['rfq_id']]);
        } else {
            throw new BizError('Thao tác không hợp lệ.');
        }
    } catch (BizError $e) {
        flash('danger', $e->getMessage());
        redirect('buyer/quotations.php', ['id' => $id]);
    }
}

if ($q !== null) {
    $history = quote_history($pdo, $id);
    $lines = quote_round_lines($pdo, $id, (int)$q['current_round']);
    $total = quote_total($lines);
    $isTurn = $q['status'] === 'waiting_buyer' && $q['rfq_status'] === 'open' && (int)$q['is_past'] === 0;
    $canReject = in_array($q['status'], QUOTE_OPEN, true) && $q['rfq_status'] === 'open' && (int)$q['is_past'] === 0;
    $atMax = (int)$q['current_round'] >= rfq_max_rounds();
    $addresses = buyer_addresses($pdo, $bid);
    $order = rfq_order_of_quote($pdo, $id);
    $page_title = $q['code'];
} else {
    $status = query('status');
    if (!isset(QUOTATION_STATUS_LABELS[$status])) {
        $status = '';
    }
    $where = 'r.buyer_id = ?' . ($status !== '' ? ' AND q.status = ?' : '');
    $params = $status !== '' ? [$bid, $status] : [$bid];
    $count = (int)db_one($pdo, "SELECT COUNT(*) FROM quotations q JOIN rfqs r ON r.id = q.rfq_id WHERE $where", $params);
    $per = 20;
    $pages = max(1, (int)ceil($count / $per));
    $pageNo = min($pages, max(1, (int)query('page', '1')));
    $rows = db_all($pdo, "SELECT q.*, r.code AS rfq_code, r.title AS rfq_title, s.business_name FROM quotations q JOIN rfqs r ON r.id = q.rfq_id
                          JOIN suppliers s ON s.id = q.supplier_id WHERE $where
                          ORDER BY q.status = 'waiting_buyer' DESC, q.updated_at DESC, q.id DESC LIMIT $per OFFSET " . (($pageNo - 1) * $per), $params);
    foreach ($rows as &$r) {
        $r['total'] = quote_total(quote_round_lines($pdo, (int)$r['id'], (int)$r['current_round']));
    }
    unset($r);
    $pager = pager_links($pageNo, $pages, static fn(int $p): string => url('buyer/quotations.php', ($status !== '' ? ['status' => $status] : []) + ($p > 1 ? ['page' => $p] : [])));
    $page_title = 'Báo giá nhận được';
}
$page_layout = 'app';
$page_scripts = ['js/rfq.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
<?php if ($q === null): ?>
  <div class="page-head">
    <h1>Báo giá nhận được</h1>
    <p>Báo giá cho các RFQ của bạn. Báo giá “Chờ Buyer phản hồi” đang đến lượt bạn chấp nhận, trả giá hoặc từ chối.</p>
  </div>
  <nav class="nav nav-pills mb-3 flex-wrap" aria-label="Lọc theo trạng thái">
    <a class="nav-link<?= $status === '' ? ' active' : '' ?>" href="<?= e(url('buyer/quotations.php')) ?>">Tất cả</a>
    <?php foreach (QUOTATION_STATUS_LABELS as $k => $_): ?>
      <a class="nav-link<?= $status === $k ? ' active' : '' ?>" href="<?= e(url('buyer/quotations.php', ['status' => $k])) ?>"><?= e(label_text(QUOTATION_STATUS_LABELS, $k)) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($rows === []): ?>
    <?= render_empty('Chưa có báo giá', 'Báo giá xuất hiện ở đây khi nhà cung cấp phản hồi RFQ của bạn.', ['Xem RFQ của bạn' => url('buyer/rfqs.php')]) ?>
  <?php else: ?>
    <div class="table-responsive panel p-0">
      <table class="table align-middle mb-0">
        <thead><tr><th>Mã</th><th>RFQ</th><th>Nhà cung cấp</th><th class="text-end">Tổng vòng hiện hành</th><th>Trạng thái</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><a href="<?= e(url('buyer/quotations.php', ['id' => (int)$r['id']])) ?>"><?= e($r['code']) ?></a><div class="small text-body-secondary">vòng <?= (int)$r['current_round'] ?></div></td>
              <td><?= e($r['rfq_code']) ?><div class="small text-body-secondary"><?= e($r['rfq_title']) ?></div></td>
              <td><?= e($r['business_name']) ?></td>
              <td class="text-end"><?= e(money((float)$r['total'])) ?></td>
              <td><?= label_badge(QUOTATION_STATUS_LABELS, $r['status']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= render_pager($pager) ?>
  <?php endif; ?>

<?php else: ?>
  <nav aria-label="breadcrumb"><ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?= e(url('buyer/quotations.php')) ?>">Báo giá nhận được</a></li>
    <li class="breadcrumb-item"><a href="<?= e(url('buyer/rfqs.php', ['id' => (int)$q['rfq_id']])) ?>"><?= e($q['rfq_code']) ?></a></li>
    <li class="breadcrumb-item active" aria-current="page"><?= e($q['code']) ?></li></ol></nav>
  <div class="page-head">
    <h1><?= e($q['code']) ?> <?= label_badge(QUOTATION_STATUS_LABELS, $q['status']) ?></h1>
    <p><a href="<?= e(url('suppliers/view.php', ['slug' => $q['slug']])) ?>"><?= e($q['business_name']) ?></a>
      <?= (int)$q['rating_count'] > 0 ? '· ' . e(number_vn((float)$q['rating_avg'], 1)) . ' ★' : '' ?>
      · cho <?= e($q['rfq_code']) ?>: <?= e($q['rfq_title']) ?> · vòng <?= (int)$q['current_round'] ?>/<?= rfq_max_rounds() ?>
      · hạn nhận báo giá <?= e(date_vn($q['expires_at'], true)) ?></p>
  </div>

  <section class="panel mb-4" aria-labelledby="curTitle">
    <h2 class="panel-title" id="curTitle">Điều khoản hiện hành (vòng <?= (int)$q['current_round'] ?>)</h2>
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead><tr><th>Nông sản</th><th class="text-end">Số lượng</th><th class="text-end">Đơn giá</th><th class="text-end">Thành tiền</th></tr></thead>
        <tbody>
          <?php foreach ($lines as $l): ?>
            <tr><td><?= e($l['item_name']) ?><?php if ($l['product_name'] !== null): ?><div class="small text-body-secondary">Nông sản: <?= e($l['product_name']) ?></div><?php endif; ?></td>
              <td class="text-end"><?= e(qty_vn((float)$l['quantity'], $l['unit'])) ?><div class="small text-body-secondary">còn thiếu <?= e(qty_vn(max(0.0, (float)$l['need'] - (float)$l['fulfilled_quantity']), $l['unit'])) ?></div></td>
              <td class="text-end"><?= e(money((float)$l['unit_price'])) ?>/<?= e(unit_label($l['unit'])) ?></td>
              <td class="text-end"><?= e(money(round((float)$l['unit_price'] * (float)$l['quantity']))) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th colspan="3" class="text-end">Tổng</th><th class="text-end"><?= e(money($total)) ?></th></tr></tfoot>
      </table>
    </div>
    <p class="mb-0 mt-2">Ngày giao dự kiến: <strong><?= e(date_vn($lines[0]['delivery_date'] ?? null)) ?></strong></p>
  </section>

  <?php if ($order !== null): ?>
    <section class="panel mb-4" aria-labelledby="orderTitle">
      <h2 class="panel-title" id="orderTitle">Đơn hàng đã tạo</h2>
      <p class="mb-1"><a class="fw-semibold" href="<?= e(url('buyer/orders.php', ['id' => (int)$order['id']])) ?>"><?= e($order['code']) ?></a> · <?= label_badge(ORDER_STATUS_LABELS, $order['status']) ?> · <?= e(money((float)$order['total_amount'])) ?>
        · <?= e(RFQ_PAYMENT_METHODS[$order['payment_method']] ?? $order['payment_method']) ?></p>
      <p class="small mb-0">Giao tới <?= e($order['receiver_name']) ?> (<?= e($order['receiver_phone']) ?>), <?= e($order['delivery_address_line']) ?>, <?= e($order['province_name']) ?></p>
    </section>
  <?php endif; ?>

  <?php if ($review !== null && $isTurn): ?>
    <section class="panel mb-4 border-primary" aria-labelledby="reviewTitle">
      <h2 class="panel-title" id="reviewTitle">Xác nhận chấp nhận báo giá</h2>
      <ul>
        <li>Tổng tiền: <strong><?= e(money($total)) ?></strong> (<?= count($lines) ?> dòng, vòng <?= (int)$q['current_round'] ?>)</li>
        <li>Giao tới: <?= e($review['addr']['receiver_name']) ?> · <?= e($review['addr']['receiver_phone']) ?> · <?= e($review['addr']['address_line']) ?>, <?= e($review['addr']['province_name']) ?></li>
        <li>Thanh toán: <?= e(RFQ_PAYMENT_METHODS[$review['method']]) ?></li>
      </ul>
      <p class="small">Hệ thống tạo đơn ở trạng thái “Đã xác nhận” và trừ kho của nông sản liên kết. Báo giá đã chấp nhận không thương lượng tiếp được.</p>
      <form method="post" action="<?= e(url('buyer/quotations.php', ['id' => $id])) ?>" class="d-flex gap-2 flex-wrap">
        <?= csrf_field() ?><input type="hidden" name="action" value="accept"><input type="hidden" name="round" value="<?= (int)$q['current_round'] ?>">
        <input type="hidden" name="review_key" value="<?= e($reviewKey) ?>">
        <input type="hidden" name="address_id" value="<?= (int)$review['addr']['id'] ?>"><input type="hidden" name="payment_method" value="<?= e($review['method']) ?>">
        <button class="btn btn-success" type="submit" data-once>Xác nhận chấp nhận</button>
        <a class="btn btn-outline-secondary" href="<?= e(url('buyer/quotations.php', ['id' => $id])) ?>">Quay lại</a>
      </form>
    </section>
  <?php elseif ($isTurn): ?>
    <div class="row g-4 mb-4">
      <div class="col-lg-6">
        <form class="panel h-100" method="post" action="<?= e(url('buyer/quotations.php', ['id' => $id])) ?>" novalidate>
          <?= csrf_field() ?><input type="hidden" name="action" value="review"><input type="hidden" name="round" value="<?= (int)$q['current_round'] ?>">
          <h2 class="panel-title">Chấp nhận</h2>
          <?php $addrOpts = [];
          foreach ($addresses as $a) {
              $addrOpts[$a['id']] = ($a['label'] ? $a['label'] . ': ' : '') . $a['receiver_name'] . ', ' . $a['address_line'] . ', ' . $a['province_name'];
          } ?>
          <div class="mb-2"><?= supplier_select('address_id', 'Địa chỉ nhận hàng', $addrOpts, (string)($addresses[0]['id'] ?? ''), $errors) ?></div>
          <div class="mb-3"><?= supplier_select('payment_method', 'Phương thức thanh toán', RFQ_PAYMENT_METHODS, 'cod', $errors) ?></div>
          <?php if ($addresses === []): ?><p class="small">Bạn cần <a href="<?= e(url('buyer/addresses.php')) ?>">thêm địa chỉ nhận hàng</a> trước.</p><?php endif; ?>
          <button class="btn btn-success" type="submit">Xem lại và chấp nhận</button>
        </form>
      </div>
      <div class="col-lg-6">
        <form class="panel h-100" method="post" action="<?= e(url('buyer/quotations.php', ['id' => $id])) ?>" novalidate>
          <?= csrf_field() ?><input type="hidden" name="action" value="counter"><input type="hidden" name="round" value="<?= (int)$q['current_round'] ?>">
          <h2 class="panel-title">Trả giá</h2>
          <?php if ($atMax): ?>
            <p class="mb-0">Báo giá đã đủ <?= rfq_max_rounds() ?> vòng (BR17): chỉ còn chấp nhận hoặc từ chối.</p>
          <?php else: ?>
            <p class="small">Sửa giá hoặc số lượng của các dòng; xóa trống cả hai ô để bỏ dòng. Không thêm được dòng mới.</p>
            <?php if (isset($errors['lines'])): ?><div class="alert alert-danger py-2"><?= e($errors['lines']) ?></div><?php endif; ?>
            <?php foreach ($lines as $l): $iid = (int)$l['rfq_item_id']; $ov = $counterOld[$iid] ?? null; ?>
              <fieldset class="mb-2" data-rfq-line>
                <legend class="fs-6 fw-semibold mb-1"><?= e($l['item_name']) ?> (<?= e(unit_label($l['unit'])) ?>)</legend>
                <div class="row g-2">
                  <div class="col-6"><label class="form-label small" for="cq_<?= (int)$iid ?>">Số lượng</label>
                    <input class="form-control<?= is_invalid($errors, "line.$iid.qty") ?>" id="cq_<?= (int)$iid ?>" name="lines[<?= (int)$iid ?>][qty]" inputmode="decimal" data-rfq-qty
                           value="<?= e(is_array($ov) ? rfq_str($ov['qty'] ?? '') : qty_raw((float)$l['quantity'])) ?>"><?= field_error($errors, "line.$iid.qty") ?></div>
                  <div class="col-6"><label class="form-label small" for="cp_<?= (int)$iid ?>">Đơn giá (đ)</label>
                    <input class="form-control<?= is_invalid($errors, "line.$iid.price") ?>" id="cp_<?= (int)$iid ?>" name="lines[<?= (int)$iid ?>][price]" inputmode="numeric" data-rfq-price
                           value="<?= e(is_array($ov) ? rfq_str($ov['price'] ?? '') : qty_raw((float)$l['unit_price'])) ?>"><?= field_error($errors, "line.$iid.price") ?></div>
                </div>
                <div class="form-text" data-rfq-line-total></div>
              </fieldset>
            <?php endforeach; ?>
            <p class="small fw-semibold" data-rfq-total></p>
            <div class="mb-2"><label class="form-label" for="c_date">Ngày giao mong muốn</label>
              <input class="form-control" type="date" id="c_date" name="delivery_date" value="<?= e((string)($lines[0]['delivery_date'] ?? $q['needed_by'])) ?>" required></div>
            <div class="mb-2"><label class="form-label" for="c_msg">Lời nhắn</label><textarea class="form-control" id="c_msg" name="message" rows="2" maxlength="2000"></textarea></div>
            <button class="btn btn-outline-primary" type="submit" data-once>Gửi đề nghị</button>
          <?php endif; ?>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($canReject && $review === null): ?>
    <form class="panel mb-4" method="post" action="<?= e(url('buyer/quotations.php', ['id' => $id])) ?>" data-confirm="Từ chối báo giá này? Không hoàn tác được.">
      <?= csrf_field() ?><input type="hidden" name="action" value="reject">
      <h2 class="panel-title">Từ chối báo giá</h2>
      <label class="form-label" for="r_msg">Lý do (không bắt buộc)</label>
      <textarea class="form-control mb-2" id="r_msg" name="message" rows="2" maxlength="2000"></textarea>
      <button class="btn btn-outline-danger" type="submit">Từ chối</button>
    </form>
  <?php endif; ?>

  <section class="panel" aria-labelledby="histTitle">
    <h2 class="panel-title" id="histTitle">Lịch sử thương lượng</h2>
    <ol class="nego-history">
      <?php foreach ($history as $h): ?>
        <li class="nego-history__item nego-history__item--<?= e($h['actor']) ?>">
          <div><strong><?= $h['actor'] === 'buyer' ? 'Bạn' : e($q['business_name']) ?></strong> · <?= e(NEGOTIATION_ACTION_LABELS[$h['action']] ?? $h['action']) ?>
            <?= $h['round_no'] !== null ? '· vòng ' . (int)$h['round_no'] : '' ?> · <span class="text-body-secondary"><?= e(date_vn($h['created_at'], true)) ?></span></div>
          <?php if ($h['message'] !== null): ?><div class="prewrap"><?= e($h['message']) ?></div><?php endif; ?>
          <?php if ($h['lines'] !== []): ?>
            <ul class="small mb-0">
              <?php foreach ($h['lines'] as $l): ?>
                <li><?= e($l['item_name']) ?>: <?= e(qty_vn((float)$l['quantity'], $l['unit'])) ?> × <?= e(money((float)$l['unit_price'])) ?></li>
              <?php endforeach; ?>
              <li>Giao ngày <?= e(date_vn($h['delivery_date'])) ?> · Tổng <?= e(money(quote_total($h['lines']))) ?></li>
            </ul>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>
<?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
