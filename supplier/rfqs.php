<?php
/**
 * File: supplier/rfqs.php
 * UC-S06 Xem RFQ được mời và UC-S07 Gửi báo giá.
 * - Không có ?id: các RFQ Supplier được mời (BR15: chỉ thấy RFQ mình được mời), lọc theo trạng thái lời mời.
 * - ?id=<rfq>: chỉ khi được mời (khác thì 404). Lần mở đầu tiên lời mời chuyển "Đã xem". Supplier từ chối kèm lý do hoặc
 *   gửi báo giá (được báo giá một phần các dòng, mỗi dòng không vượt phần còn thiếu, BR16). Đã báo giá thì chuyển sang
 *   trang báo giá. Trang không hiện báo giá, giá hay tên của nhà cung cấp khác.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_approved_supplier();
$pdo = db();
$uid = (int)$me['id'];
$sid = (int)$me['supplier_id'];
rfq_expire_due($pdo);

$id = (int)query('id');
$rfq = null;
if ($id > 0) {
    $rfq = db_row($pdo, 'SELECT r.*, rs.status AS inv_status, rs.decline_reason, b.business_name AS buyer_name, pr.name AS province_name,
                                NOW() >= r.expires_at AS is_past
                         FROM rfqs r JOIN rfq_suppliers rs ON rs.rfq_id = r.id AND rs.supplier_id = ?
                         JOIN buyers b ON b.id = r.buyer_id JOIN provinces pr ON pr.id = r.delivery_province_id WHERE r.id = ?', [$sid, $id]);
    if ($rfq === null) {
        abort(404, 'Không tìm thấy RFQ bạn được mời.');
    }
    if (!is_post()) {
        rfq_mark_viewed($pdo, $sid, $id);
    }
}

$errors = [];
$values = [];
if (is_post()) {
    csrf_verify();
    $action = input('action');
    try {
        if ($rfq === null) {
            throw new BizError('Thao tác không hợp lệ.');
        }
        if ($action === 'decline') {
            rfq_decline($pdo, $uid, $id, input('reason'));
            flash('success', 'Đã từ chối lời mời. Buyer đã được thông báo.');
            redirect('supplier/rfqs.php', ['id' => $id]);
        } elseif ($action === 'quote') {
            $raw = is_array($_POST['lines'] ?? null) ? $_POST['lines'] : [];
            foreach ($raw as $k => $v) {
                if (is_array($v)) {
                    $values[(int)$k] = array_map('rfq_str', array_intersect_key($v, ['qty' => 1, 'price' => 1, 'product_id' => 1]));
                }
            }
            [$lines, $errors] = quote_lines_parse($raw, rfq_items($pdo, $id));
            if ($errors === []) {
                $qid = quote_submit($pdo, $uid, $id, $lines, input('delivery_date'), input_raw('message'));
                flash('success', 'Đã gửi báo giá. Buyer đã được thông báo.');
                redirect('supplier/quotations.php', ['id' => $qid]);
            }
        } else {
            throw new BizError('Thao tác không hợp lệ.');
        }
    } catch (BizError $e) {
        $errors['form'] = $e->getMessage();
    }
}

if ($rfq !== null) {
    $items = rfq_items($pdo, $id);
    $myQuote = db_row($pdo, 'SELECT id, code, status FROM quotations WHERE rfq_id = ? AND supplier_id = ?', [$id, $sid]);
    $isOpen = $rfq['status'] === 'open' && (int)$rfq['is_past'] === 0;
    $inv = db_one($pdo, 'SELECT status FROM rfq_suppliers WHERE rfq_id = ? AND supplier_id = ?', [$id, $sid]);
    $page_title = $rfq['code'];
} else {
    $status = query('status');
    if (!isset(INVITATION_STATUS_LABELS[$status])) {
        $status = '';
    }
    $where = 'rs.supplier_id = ?' . ($status !== '' ? ' AND rs.status = ?' : '');
    $params = $status !== '' ? [$sid, $status] : [$sid];
    $count = (int)db_one($pdo, "SELECT COUNT(*) FROM rfq_suppliers rs WHERE $where", $params);
    $per = 20;
    $pages = max(1, (int)ceil($count / $per));
    $pageNo = min($pages, max(1, (int)query('page', '1')));
    $rows = db_all($pdo, "SELECT r.id, r.code, r.title, r.status, r.expires_at, r.needed_by, rs.status AS inv_status, rs.invited_at, b.business_name AS buyer_name,
                                 (SELECT COUNT(*) FROM rfq_items ri WHERE ri.rfq_id = r.id) AS item_count
                          FROM rfq_suppliers rs JOIN rfqs r ON r.id = rs.rfq_id JOIN buyers b ON b.id = r.buyer_id
                          WHERE $where ORDER BY r.status = 'open' DESC, rs.invited_at DESC, rs.id DESC LIMIT $per OFFSET " . (($pageNo - 1) * $per), $params);
    $pager = pager_links($pageNo, $pages, static fn(int $p): string => url('supplier/rfqs.php', ($status !== '' ? ['status' => $status] : []) + ($p > 1 ? ['page' => $p] : [])));
    $page_title = 'RFQ được mời';
}
$page_layout = 'app';
$page_scripts = ['js/rfq.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
<?php if ($rfq === null): ?>
  <div class="page-head">
    <h1>RFQ được mời</h1>
    <p>Yêu cầu báo giá Buyer gửi tới bạn. Mỗi RFQ bạn gửi tối đa một báo giá; sửa và thương lượng ở trang Báo giá.</p>
  </div>
  <nav class="nav nav-pills mb-3 flex-wrap" aria-label="Lọc theo trạng thái lời mời">
    <a class="nav-link<?= $status === '' ? ' active' : '' ?>" href="<?= e(url('supplier/rfqs.php')) ?>">Tất cả</a>
    <?php foreach (INVITATION_STATUS_LABELS as $k => $_): ?>
      <a class="nav-link<?= $status === $k ? ' active' : '' ?>" href="<?= e(url('supplier/rfqs.php', ['status' => $k])) ?>"><?= e(label_text(INVITATION_STATUS_LABELS, $k)) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($rows === []): ?>
    <?= render_empty('Chưa có lời mời', 'RFQ xuất hiện ở đây khi Buyer mời bạn báo giá. Cập nhật nông sản và nguồn cung mùa vụ để được gợi ý nhiều hơn.') ?>
  <?php else: ?>
    <div class="table-responsive panel p-0">
      <table class="table align-middle mb-0">
        <thead><tr><th>Mã</th><th>Tiêu đề</th><th>Buyer</th><th>Hạn nhận báo giá</th><th>Lời mời</th><th>RFQ</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><a href="<?= e(url('supplier/rfqs.php', ['id' => (int)$r['id']])) ?>"><?= e($r['code']) ?></a></td>
              <td><?= e($r['title']) ?><div class="small text-body-secondary"><?= (int)$r['item_count'] ?> dòng · cần ngày <?= e(date_vn($r['needed_by'])) ?></div></td>
              <td><?= e($r['buyer_name']) ?></td>
              <td><?= e(date_vn($r['expires_at'], true)) ?></td>
              <td><?= label_badge(INVITATION_STATUS_LABELS, $r['inv_status']) ?></td>
              <td><?= label_badge(RFQ_STATUS_LABELS, $r['status']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= render_pager($pager) ?>
  <?php endif; ?>

<?php else: ?>
  <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="<?= e(url('supplier/rfqs.php')) ?>">RFQ được mời</a></li><li class="breadcrumb-item active" aria-current="page"><?= e($rfq['code']) ?></li></ol></nav>
  <div class="page-head">
    <h1><?= e($rfq['code']) ?>: <?= e($rfq['title']) ?> <?= label_badge(RFQ_STATUS_LABELS, $rfq['status']) ?></h1>
    <p><?= e($rfq['buyer_name']) ?> · cần hàng ngày <?= e(date_vn($rfq['needed_by'])) ?> · giao tới <?= e($rfq['province_name']) ?>
      · hạn nhận báo giá <strong><?= e(date_vn($rfq['expires_at'], true)) ?></strong> · lời mời <?= label_badge(INVITATION_STATUS_LABELS, (string)$inv) ?></p>
    <?php if ($rfq['note'] !== null && $rfq['note'] !== ''): ?><p class="prewrap"><?= e($rfq['note']) ?></p><?php endif; ?>
  </div>
  <?php if (isset($errors['form'])): ?><div class="alert alert-danger" role="alert"><?= e($errors['form']) ?></div><?php endif; ?>

  <section class="panel mb-4" aria-labelledby="itemsTitle">
    <h2 class="panel-title" id="itemsTitle">Nông sản Buyer cần</h2>
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead><tr><th>Nông sản</th><th>Yêu cầu</th><th class="text-end">Cần</th><th class="text-end">Còn thiếu</th><th class="text-end">Giá mong muốn</th></tr></thead>
        <tbody>
          <?php foreach ($items as $it): ?>
            <tr><td><strong><?= e($it['product_name']) ?></strong><div class="small text-body-secondary"><?= e($it['category_name']) ?></div></td>
              <td class="small"><?= e(RFQ_QUALITY[$it['required_quality']]) ?> · <?= e(RFQ_FARMING[$it['required_farming_standard']]) ?>
                <?php if ($it['specification'] !== null): ?><div class="prewrap"><?= e($it['specification']) ?></div><?php endif; ?></td>
              <td class="text-end"><?= e(qty_vn((float)$it['quantity'], $it['unit'])) ?></td>
              <td class="text-end"><?= e(qty_vn(max(0.0, (float)$it['quantity'] - (float)$it['fulfilled_quantity']), $it['unit'])) ?></td>
              <td class="text-end"><?= $it['target_price'] !== null ? e(money((float)$it['target_price'])) : '—' ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <?php if ($myQuote !== null): ?>
    <div class="alert alert-info">Bạn đã gửi báo giá <a href="<?= e(url('supplier/quotations.php', ['id' => (int)$myQuote['id']])) ?>"><?= e($myQuote['code']) ?></a>
      (<?= e(label_text(QUOTATION_STATUS_LABELS, $myQuote['status'])) ?>). Sửa, thương lượng hoặc rút ở trang báo giá.</div>
  <?php elseif ($inv === 'declined'): ?>
    <div class="alert alert-secondary">Bạn đã từ chối lời mời này. Lý do: <?= e((string)$rfq['decline_reason']) ?></div>
  <?php elseif (!$isOpen): ?>
    <div class="alert alert-secondary">RFQ không còn nhận báo giá.</div>
  <?php else: ?>
    <form class="panel mb-4" method="post" action="<?= e(url('supplier/rfqs.php', ['id' => $id])) ?>" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="quote">
      <h2 class="panel-title">Gửi báo giá</h2>
      <p class="small">Được báo giá một phần: để trống cả số lượng và đơn giá ở dòng không cung cấp. Số lượng không vượt phần còn thiếu (BR16).
        Liên kết nông sản đang bán thì kho được trừ khi Buyer chấp nhận.</p>
      <?php if (isset($errors['lines'])): ?><div class="alert alert-danger py-2"><?= e($errors['lines']) ?></div><?php endif; ?>
      <?= quote_lines_form($pdo, $sid, $items, $values, $errors) ?>
      <p class="small fw-semibold" data-rfq-total></p>
      <div class="row g-2">
        <div class="col-md-4"><label class="form-label" for="d_date">Ngày giao dự kiến<span class="required-mark" aria-hidden="true">*</span></label>
          <input class="form-control" type="date" id="d_date" name="delivery_date" value="<?= e(is_post() ? input('delivery_date') : (string)$rfq['needed_by']) ?>" required></div>
        <div class="col-md-8"><label class="form-label" for="d_msg">Lời nhắn cho Buyer</label>
          <textarea class="form-control" id="d_msg" name="message" rows="2" maxlength="2000"><?= e(is_post() ? input_raw('message') : '') ?></textarea></div>
      </div>
      <button class="btn btn-primary mt-3" type="submit" data-once>Gửi báo giá</button>
    </form>

    <?php if (in_array($inv, ['invited', 'viewed'], true)): ?>
    <form class="panel" method="post" action="<?= e(url('supplier/rfqs.php', ['id' => $id])) ?>" data-confirm="Từ chối lời mời này? Sau khi từ chối bạn không gửi báo giá cho RFQ này được nữa.">
      <?= csrf_field() ?><input type="hidden" name="action" value="decline">
      <h2 class="panel-title">Từ chối lời mời</h2>
      <label class="form-label" for="dec_reason">Lý do (5–255 ký tự)<span class="required-mark" aria-hidden="true">*</span></label>
      <input class="form-control mb-2" id="dec_reason" name="reason" maxlength="255" required>
      <button class="btn btn-outline-danger" type="submit">Từ chối</button>
    </form>
    <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
