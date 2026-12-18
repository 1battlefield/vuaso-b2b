<?php
/**
 * File: admin/rfqs.php
 * UC-A08 Giám sát RFQ: xem mọi RFQ, báo giá và từng vòng thương lượng (chỉ xem); đóng RFQ vi phạm đang mở, bắt buộc lý do.
 * Đóng thì báo giá còn mở chuyển "Không được chọn" (BR21), Buyer và nhà cung cấp được thông báo.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_ADMIN);
$pdo = db();
$uid = (int)$me['id'];
rfq_expire_due($pdo);

$id = (int)query('id');
$rfq = null;
if ($id > 0) {
    $rfq = db_row($pdo, 'SELECT r.*, b.business_name AS buyer_name, b.user_id AS buyer_user_id, p.name AS province_name, cu.full_name AS closer
                         FROM rfqs r JOIN buyers b ON b.id = r.buyer_id JOIN provinces p ON p.id = r.delivery_province_id
                         LEFT JOIN users cu ON cu.id = r.closed_by WHERE r.id = ?', [$id]);
    if ($rfq === null) {
        abort(404, 'Không tìm thấy RFQ.');
    }
}

if (is_post()) {
    csrf_verify();
    try {
        if ($rfq === null || input('action') !== 'close') {
            throw new BizError('Thao tác không hợp lệ.');
        }
        admin_rfq_close($pdo, $uid, $id, input_raw('reason'));
        flash('success', "Đã đóng {$rfq['code']}; báo giá còn mở chuyển sang Không được chọn.");
    } catch (BizError $e) {
        flash('danger', $e->getMessage());
    }
    redirect('admin/rfqs.php', ['id' => $id]);
}

$status = query('status');
if ($rfq !== null) {
    $items = rfq_items($pdo, $id);
    $quotes = db_all($pdo, 'SELECT q.*, s.business_name FROM quotations q JOIN suppliers s ON s.id = q.supplier_id WHERE q.rfq_id = ? ORDER BY q.id', [$id]);
    foreach ($quotes as &$q) {
        $q['history'] = quote_history($pdo, (int)$q['id']);
    }
    unset($q);
    $page_title = 'RFQ ' . $rfq['code'];
} else {
    $q = clean_text(query('q'));
    $list = admin_rfqs($pdo, $status, $q, max(1, (int)query('page', '1')));
    $filters = array_filter(['status' => $status, 'q' => $q], static fn($v): bool => $v !== '');
    $pager = pager_links($list['page'], $list['pages'], static fn(int $p): string => url('admin/rfqs.php', $filters + ($p > 1 ? ['page' => $p] : [])));
    $page_title = 'RFQ';
}
$page_layout = 'app';
$page_scripts = ['js/order.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
<?php if ($rfq === null): ?>
  <div class="page-head">
    <h1>Yêu cầu báo giá</h1>
    <p>Mọi RFQ trên sàn. Quản trị viên chỉ xem và đóng RFQ vi phạm; không sửa nội dung RFQ hay báo giá.</p>
  </div>
  <ul class="nav nav-tabs mb-3 flex-nowrap overflow-auto">
    <?php foreach (['' => 'Tất cả'] + array_map(static fn(array $v): string => $v[0], RFQ_STATUS_LABELS) as $k => $label): ?>
      <li class="nav-item"><a class="nav-link text-nowrap<?= $k === $status ? ' active' : '' ?>" href="<?= e(url('admin/rfqs.php', $k !== '' ? ['status' => $k] : [])) ?>"><?= e($label) ?></a></li>
    <?php endforeach; ?>
  </ul>
  <form class="row g-2 align-items-end mb-3" method="get">
    <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <div class="col-sm-8 col-lg-5"><label class="form-label" for="q">Tìm</label>
      <input class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Mã, tiêu đề, Buyer" maxlength="100"></div>
    <div class="col-sm-4 col-lg-2"><button class="btn btn-primary w-100" type="submit">Tìm</button></div>
  </form>
  <?php if ($list['rows'] === []): ?>
    <?= render_empty('Không có RFQ', 'Thử bỏ bớt điều kiện lọc.') ?>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Mã</th><th>Tiêu đề</th><th>Buyer</th><th class="text-end">Báo giá</th><th>Hạn</th><th>Trạng thái</th></tr></thead>
        <tbody>
          <?php foreach ($list['rows'] as $r): ?>
            <tr>
              <td><a class="fw-semibold" href="<?= e(url('admin/rfqs.php', ['id' => (int)$r['id']])) ?>"><?= e($r['code']) ?></a></td>
              <td class="text-break"><?= e($r['title']) ?></td>
              <td class="text-break"><?= e($r['buyer_name']) ?></td>
              <td class="text-end num"><?= (int)$r['quotes'] ?></td>
              <td class="text-nowrap small"><?= e(date_vn($r['expires_at'], true)) ?></td>
              <td><?= label_badge(RFQ_STATUS_LABELS, $r['status']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= render_pager($pager) ?>
  <?php endif; ?>
<?php else: ?>
  <div class="page-head">
    <p class="mb-1"><a href="<?= e(url('admin/rfqs.php')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> RFQ</a></p>
    <h1 class="text-break"><?= e($rfq['code']) ?> · <?= e($rfq['title']) ?> <?= label_badge(RFQ_STATUS_LABELS, $rfq['status']) ?></h1>
    <p><?= e($rfq['buyer_name']) ?> · giao tại <?= e($rfq['province_name']) ?> · cần ngày <?= e(date_vn($rfq['needed_by'])) ?> · hạn báo giá <?= e(date_vn($rfq['expires_at'], true)) ?></p>
  </div>
  <div class="row g-4">
    <div class="col-lg-8">
      <?php if ($rfq['closed_reason'] !== null): ?>
        <div class="status-callout mb-3">Đóng lúc <?= e(date_vn((string)$rfq['closed_at'], true)) ?><?= $rfq['closer'] ? ' bởi ' . e($rfq['closer']) : '' ?>. Lý do: <?= e($rfq['closed_reason']) ?></div>
      <?php endif; ?>
      <section class="panel mb-3" aria-labelledby="iTitle">
        <h2 class="panel-title" id="iTitle">Nông sản cần mua</h2>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
          <thead><tr><th>Nông sản</th><th>Danh mục</th><th class="text-end">Cần</th><th class="text-end">Đã chốt</th></tr></thead>
          <tbody><?php foreach ($items as $it): ?>
            <tr><td class="text-break"><?= e($it['product_name']) ?></td><td><?= e($it['category_name']) ?></td>
              <td class="text-end num"><?= e(qty_vn((float)$it['quantity'], (string)$it['unit'])) ?></td>
              <td class="text-end num"><?= e(qty_vn((float)$it['fulfilled_quantity'], (string)$it['unit'])) ?></td></tr>
          <?php endforeach; ?></tbody></table></div>
        <?php if ($rfq['note']): ?><p class="small mt-2 mb-0 text-break">Ghi chú: <?= e($rfq['note']) ?></p><?php endif; ?>
      </section>
      <h2 class="h5">Báo giá (<?= count($quotes) ?>)</h2>
      <?php if ($quotes === []): ?><p class="text-body-secondary">Chưa có báo giá.</p><?php endif; ?>
      <?php foreach ($quotes as $qt): ?>
        <section class="panel mb-3">
          <h3 class="h6 text-break"><?= e($qt['code']) ?> · <?= e($qt['business_name']) ?> <?= label_badge(QUOTATION_STATUS_LABELS, $qt['status']) ?> <span class="small text-body-secondary">vòng <?= (int)$qt['current_round'] ?></span></h3>
          <ol class="list-unstyled small mb-0">
            <?php foreach ($qt['history'] as $ev): ?>
              <li class="mb-2 border-start ps-2">
                <div><strong><?= e(NEGOTIATION_ACTION_LABELS[$ev['action']] ?? $ev['action']) ?></strong> · <?= $ev['actor'] === 'buyer' ? 'Buyer' : 'Nhà cung cấp' ?>
                  · <?= e(date_vn($ev['created_at'], true)) ?><?= $ev['round_no'] !== null ? ' · vòng ' . (int)$ev['round_no'] : '' ?></div>
                <?php foreach ($ev['lines'] as $l): ?>
                  <div class="text-break"><?= e($l['item_name']) ?>: <?= e(qty_vn((float)$l['quantity'], (string)$l['unit'])) ?> × <?= e(money((float)$l['unit_price'])) ?></div>
                <?php endforeach; ?>
                <?php if ($ev['message']): ?><div class="text-break fst-italic"><?= e($ev['message']) ?></div><?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ol>
        </section>
      <?php endforeach; ?>
    </div>
    <div class="col-lg-4">
      <section class="panel" aria-labelledby="cTitle">
        <h2 class="panel-title" id="cTitle">Đóng RFQ vi phạm</h2>
        <?php if ($rfq['status'] === 'open'): ?>
          <form method="post" data-confirm="Đóng <?= e($rfq['code']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="close">
            <label class="form-label" for="reason">Lý do đóng</label>
            <textarea class="form-control mb-2" id="reason" name="reason" rows="2" maxlength="255" required></textarea>
            <button class="btn btn-outline-danger" type="submit" data-once>Đóng RFQ</button></form>
        <?php else: ?>
          <p class="small text-body-secondary mb-0">RFQ không còn mở nên không cần đóng.</p>
        <?php endif; ?>
      </section>
    </div>
  </div>
<?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
