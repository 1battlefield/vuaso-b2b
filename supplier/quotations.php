<?php
/**
 * File: supplier/quotations.php
 * UC-S08 Thương lượng báo giá và UC-S09 theo dõi báo giá đã gửi.
 * - Không có ?id: báo giá của Supplier, lọc theo trạng thái.
 * - ?id=<báo giá>: chỉ báo giá của chính Supplier (khác thì 404). Đang "Chờ Buyer": sửa báo giá (vòng mới) hoặc rút.
 *   Đang "Chờ Supplier": đồng ý đề nghị của Buyer, đưa đề nghị mới, hoặc rút. Đã chấp nhận: xem đơn đã tạo (chỉ xem).
 * Trang không hiện báo giá hay giá của nhà cung cấp khác (BR15).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_approved_supplier();
$pdo = db();
$uid = (int)$me['id'];
$sid = (int)$me['supplier_id'];
rfq_expire_due($pdo);

$id = (int)query('id');
$q = null;
if ($id > 0) {
    $q = db_row($pdo, 'SELECT q.*, r.code AS rfq_code, r.title AS rfq_title, r.status AS rfq_status, r.expires_at, r.needed_by,
                              NOW() >= r.expires_at AS is_past, b.business_name AS buyer_name
                       FROM quotations q JOIN rfqs r ON r.id = q.rfq_id JOIN buyers b ON b.id = r.buyer_id
                       WHERE q.id = ? AND q.supplier_id = ?', [$id, $sid]);
    if ($q === null) {
        abort(404, 'Không tìm thấy báo giá của bạn.');
    }
}

$errors = [];
$values = null;
if (is_post()) {
    csrf_verify();
    $action = input('action');
    $round = (int)input('round');
    try {
        if ($q === null) {
            throw new BizError('Thao tác không hợp lệ.');
        }
        if ($action === 'offer') {
            $raw = is_array($_POST['lines'] ?? null) ? $_POST['lines'] : [];
            $values = [];
            foreach ($raw as $k => $v) {
                if (is_array($v)) {
                    $values[(int)$k] = array_map('rfq_str', array_intersect_key($v, ['qty' => 1, 'price' => 1, 'product_id' => 1]));
                }
            }
            [$lines, $errors] = quote_lines_parse($raw, rfq_items($pdo, (int)$q['rfq_id']));
            if ($errors === []) {
                $n = quote_supplier_offer($pdo, $uid, $id, $round, $lines, input('delivery_date'), input_raw('message'));
                flash('success', "Đã gửi điều khoản vòng $n. Báo giá chờ Buyer phản hồi.");
                redirect('supplier/quotations.php', ['id' => $id]);
            }
        } elseif ($action === 'agree') {
            $n = quote_agree($pdo, $uid, $id, $round, input_raw('message'));
            flash('success', "Đã đồng ý đề nghị của Buyer (vòng $n). Buyer có thể chấp nhận để tạo đơn.");
            redirect('supplier/quotations.php', ['id' => $id]);
        } elseif ($action === 'withdraw') {
            quote_withdraw($pdo, $uid, $id, input_raw('message'));
            flash('success', 'Đã rút báo giá.');
            redirect('supplier/quotations.php', ['id' => $id]);
        } else {
            throw new BizError('Thao tác không hợp lệ.');
        }
    } catch (BizError $e) {
        if ($action === 'offer') {
            $errors['form'] = $e->getMessage();
        } else {
            flash('danger', $e->getMessage());
            redirect('supplier/quotations.php', ['id' => $id]);
        }
    }
}

if ($q !== null) {
    $history = quote_history($pdo, $id);
    $lines = quote_round_lines($pdo, $id, (int)$q['current_round']);
    $total = quote_total($lines);
    $active = in_array($q['status'], QUOTE_OPEN, true) && $q['rfq_status'] === 'open' && (int)$q['is_past'] === 0;
    $atMax = (int)$q['current_round'] >= rfq_max_rounds();
    $items = rfq_items($pdo, (int)$q['rfq_id']);
    if ($values === null) {
        $values = [];
        foreach ($lines as $l) {
            $values[(int)$l['rfq_item_id']] = ['qty' => qty_raw((float)$l['quantity']), 'price' => qty_raw((float)$l['unit_price']),
                                               'product_id' => $l['product_id'] !== null ? (string)$l['product_id'] : ''];
        }
    }
    $order = rfq_order_of_quote($pdo, $id);
    $page_title = $q['code'];
} else {
    $status = query('status');
    if (!isset(QUOTATION_STATUS_LABELS[$status])) {
        $status = '';
    }
    $where = 'q.supplier_id = ?' . ($status !== '' ? ' AND q.status = ?' : '');
    $params = $status !== '' ? [$sid, $status] : [$sid];
    $count = (int)db_one($pdo, "SELECT COUNT(*) FROM quotations q WHERE $where", $params);
    $per = 20;
    $pages = max(1, (int)ceil($count / $per));
    $pageNo = min($pages, max(1, (int)query('page', '1')));
    $rows = db_all($pdo, "SELECT q.*, r.code AS rfq_code, r.title AS rfq_title, b.business_name AS buyer_name FROM quotations q
                          JOIN rfqs r ON r.id = q.rfq_id JOIN buyers b ON b.id = r.buyer_id WHERE $where
                          ORDER BY q.status = 'waiting_supplier' DESC, q.updated_at DESC, q.id DESC LIMIT $per OFFSET " . (($pageNo - 1) * $per), $params);
    foreach ($rows as &$r) {
        $r['total'] = quote_total(quote_round_lines($pdo, (int)$r['id'], (int)$r['current_round']));
    }
    unset($r);
    $pager = pager_links($pageNo, $pages, static fn(int $p): string => url('supplier/quotations.php', ($status !== '' ? ['status' => $status] : []) + ($p > 1 ? ['page' => $p] : [])));
    $page_title = 'Báo giá';
}
$page_layout = 'app';
$page_scripts = ['js/rfq.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
<?php if ($q === null): ?>
  <div class="page-head">
    <h1>Báo giá đã gửi</h1>
    <p>Báo giá “Chờ nhà cung cấp phản hồi” là Buyer vừa trả giá: đồng ý, đưa đề nghị mới hoặc rút.</p>
  </div>
  <nav class="nav nav-pills mb-3 flex-wrap" aria-label="Lọc theo trạng thái">
    <a class="nav-link<?= $status === '' ? ' active' : '' ?>" href="<?= e(url('supplier/quotations.php')) ?>">Tất cả</a>
    <?php foreach (QUOTATION_STATUS_LABELS as $k => $_): ?>
      <a class="nav-link<?= $status === $k ? ' active' : '' ?>" href="<?= e(url('supplier/quotations.php', ['status' => $k])) ?>"><?= e(label_text(QUOTATION_STATUS_LABELS, $k)) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($rows === []): ?>
    <?= render_empty('Chưa có báo giá', 'Gửi báo giá từ trang RFQ được mời.', ['RFQ được mời' => url('supplier/rfqs.php')]) ?>
  <?php else: ?>
    <div class="table-responsive panel p-0">
      <table class="table align-middle mb-0">
        <thead><tr><th>Mã</th><th>RFQ</th><th>Buyer</th><th class="text-end">Tổng vòng hiện hành</th><th>Trạng thái</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><a href="<?= e(url('supplier/quotations.php', ['id' => (int)$r['id']])) ?>"><?= e($r['code']) ?></a><div class="small text-body-secondary">vòng <?= (int)$r['current_round'] ?></div></td>
              <td><?= e($r['rfq_code']) ?><div class="small text-body-secondary"><?= e($r['rfq_title']) ?></div></td>
              <td><?= e($r['buyer_name']) ?></td>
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
    <li class="breadcrumb-item"><a href="<?= e(url('supplier/quotations.php')) ?>">Báo giá</a></li>
    <li class="breadcrumb-item"><a href="<?= e(url('supplier/rfqs.php', ['id' => (int)$q['rfq_id']])) ?>"><?= e($q['rfq_code']) ?></a></li>
    <li class="breadcrumb-item active" aria-current="page"><?= e($q['code']) ?></li></ol></nav>
  <div class="page-head">
    <h1><?= e($q['code']) ?> <?= label_badge(QUOTATION_STATUS_LABELS, $q['status']) ?></h1>
    <p><?= e($q['buyer_name']) ?> · <?= e($q['rfq_code']) ?>: <?= e($q['rfq_title']) ?> · vòng <?= (int)$q['current_round'] ?>/<?= rfq_max_rounds() ?>
      · hạn nhận báo giá <?= e(date_vn($q['expires_at'], true)) ?></p>
  </div>
  <?php if (isset($errors['form'])): ?><div class="alert alert-danger" role="alert"><?= e($errors['form']) ?></div><?php endif; ?>

  <section class="panel mb-4" aria-labelledby="curTitle">
    <h2 class="panel-title" id="curTitle">Điều khoản hiện hành (vòng <?= (int)$q['current_round'] ?><?= $q['status'] === 'waiting_supplier' ? ', đề nghị của Buyer' : '' ?>)</h2>
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead><tr><th>Nông sản</th><th class="text-end">Số lượng</th><th class="text-end">Đơn giá</th><th class="text-end">Thành tiền</th></tr></thead>
        <tbody>
          <?php foreach ($lines as $l): ?>
            <tr><td><?= e($l['item_name']) ?><?php if ($l['product_name'] !== null): ?><div class="small text-body-secondary">Liên kết: <?= e($l['product_name']) ?></div><?php endif; ?></td>
              <td class="text-end"><?= e(qty_vn((float)$l['quantity'], $l['unit'])) ?></td>
              <td class="text-end"><?= e(money((float)$l['unit_price'])) ?>/<?= e(unit_label($l['unit'])) ?></td>
              <td class="text-end"><?= e(money(round((float)$l['unit_price'] * (float)$l['quantity']))) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th colspan="3" class="text-end">Tổng</th><th class="text-end"><?= e(money($total)) ?></th></tr></tfoot>
      </table>
    </div>
    <p class="mb-0 mt-2">Ngày giao: <strong><?= e(date_vn($lines[0]['delivery_date'] ?? null)) ?></strong></p>
  </section>

  <?php if ($order !== null): ?>
    <section class="panel mb-4" aria-labelledby="orderTitle">
      <h2 class="panel-title" id="orderTitle">Đơn hàng đã tạo</h2>
      <p class="mb-1"><a class="fw-semibold" href="<?= e(url('supplier/orders.php', ['id' => (int)$order['id']])) ?>"><?= e($order['code']) ?></a> · <?= label_badge(ORDER_STATUS_LABELS, $order['status']) ?> · <?= e(money((float)$order['total_amount'])) ?>
        · <?= e(RFQ_PAYMENT_METHODS[$order['payment_method']] ?? $order['payment_method']) ?></p>
      <ul class="small mb-1">
        <?php foreach ($order['details'] as $d): ?>
          <li><?= e($d['product_name']) ?>: <?= e(qty_vn((float)$d['quantity'], $d['unit'])) ?> × <?= e(money((float)$d['unit_price'])) ?><?= (int)$d['stock_deducted'] === 1 ? ' (đã trừ kho)' : '' ?></li>
        <?php endforeach; ?>
      </ul>
      <p class="small mb-0">Giao tới <?= e($order['receiver_name']) ?> (<?= e($order['receiver_phone']) ?>), <?= e($order['delivery_address_line']) ?>, <?= e($order['province_name']) ?></p>
    </section>
  <?php endif; ?>

  <?php if ($active): ?>
    <?php if ($q['status'] === 'waiting_supplier'): ?>
      <form class="panel mb-4" method="post" action="<?= e(url('supplier/quotations.php', ['id' => $id])) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="agree"><input type="hidden" name="round" value="<?= (int)$q['current_round'] ?>">
        <h2 class="panel-title">Đồng ý đề nghị của Buyer</h2>
        <?php if ($atMax): ?><p class="mb-0">Đã đủ <?= rfq_max_rounds() ?> vòng (BR17): chỉ còn rút báo giá.</p>
        <?php else: ?>
          <p class="small">Tạo vòng mới với đúng số lượng, đơn giá và ngày giao Buyer đề nghị. Buyer sẽ chấp nhận để tạo đơn.</p>
          <button class="btn btn-success" type="submit" data-once>Đồng ý</button>
        <?php endif; ?>
      </form>
    <?php endif; ?>

    <?php if (!$atMax): ?>
    <form class="panel mb-4" method="post" action="<?= e(url('supplier/quotations.php', ['id' => $id])) ?>" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="offer"><input type="hidden" name="round" value="<?= (int)$q['current_round'] ?>">
      <h2 class="panel-title"><?= $q['status'] === 'waiting_buyer' ? 'Sửa báo giá' : 'Đưa đề nghị mới' ?></h2>
      <p class="small">Mỗi lần gửi tạo một vòng mới (tối đa <?= rfq_max_rounds() ?> vòng). Số lượng mỗi dòng không vượt phần còn thiếu tại thời điểm gửi (BR16).</p>
      <?php if (isset($errors['lines'])): ?><div class="alert alert-danger py-2"><?= e($errors['lines']) ?></div><?php endif; ?>
      <?= quote_lines_form($pdo, $sid, $items, $values, $errors) ?>
      <p class="small fw-semibold" data-rfq-total></p>
      <div class="row g-2">
        <div class="col-md-4"><label class="form-label" for="d_date">Ngày giao dự kiến</label>
          <input class="form-control" type="date" id="d_date" name="delivery_date" value="<?= e(is_post() ? input('delivery_date') : (string)($lines[0]['delivery_date'] ?? $q['needed_by'])) ?>" required></div>
        <div class="col-md-8"><label class="form-label" for="d_msg">Lời nhắn cho Buyer</label>
          <textarea class="form-control" id="d_msg" name="message" rows="2" maxlength="2000"></textarea></div>
      </div>
      <button class="btn btn-primary mt-3" type="submit" data-once>Gửi</button>
    </form>
    <?php endif; ?>

    <form class="panel mb-4" method="post" action="<?= e(url('supplier/quotations.php', ['id' => $id])) ?>" data-confirm="Rút báo giá này? Không hoàn tác được.">
      <?= csrf_field() ?><input type="hidden" name="action" value="withdraw">
      <h2 class="panel-title">Rút báo giá</h2>
      <label class="form-label" for="w_msg">Lý do (không bắt buộc)</label>
      <textarea class="form-control mb-2" id="w_msg" name="message" rows="2" maxlength="2000"></textarea>
      <button class="btn btn-outline-danger" type="submit">Rút báo giá</button>
    </form>
  <?php endif; ?>

  <section class="panel" aria-labelledby="histTitle">
    <h2 class="panel-title" id="histTitle">Lịch sử thương lượng</h2>
    <ol class="nego-history">
      <?php foreach ($history as $h): ?>
        <li class="nego-history__item nego-history__item--<?= e($h['actor']) ?>">
          <div><strong><?= $h['actor'] === 'supplier' ? 'Bạn' : 'Buyer' ?></strong> · <?= e(NEGOTIATION_ACTION_LABELS[$h['action']] ?? $h['action']) ?>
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
