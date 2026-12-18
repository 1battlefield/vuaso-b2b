<?php
/**
 * File: buyer/rfqs.php
 * UC-B13 Quản lý RFQ và UC-B10 so sánh báo giá.
 * - Không có ?id: danh sách RFQ của Buyer, lọc theo trạng thái.
 * - ?id=<rfq>: chi tiết RFQ của chính Buyer (RFQ của người khác trả 404), tiến độ từng dòng, lời mời, bảng so sánh báo giá,
 *   gia hạn / mời thêm / đóng sớm khi RFQ còn mở, và các đơn đã tạo từ báo giá (chỉ xem; quản lý đơn ở Giai đoạn 8).
 * Đầu trang chạy rfq_expire_due() để RFQ quá hạn chuyển "Hết hạn" (UC-X05).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_BUYER);
$pdo = db();
$bid = (int)$me['buyer_id'];
$uid = (int)$me['id'];
rfq_expire_due($pdo);

$id = (int)query('id');
$rfq = null;
if ($id > 0) {
    $rfq = db_row($pdo, 'SELECT r.*, pr.name AS province_name, NOW() >= r.expires_at AS is_past FROM rfqs r
                         JOIN provinces pr ON pr.id = r.delivery_province_id WHERE r.id = ? AND r.buyer_id = ?', [$id, $bid]);
    if ($rfq === null) {
        abort(404, 'Không tìm thấy yêu cầu báo giá của bạn.');
    }
}

if (is_post()) {
    csrf_verify();
    $action = input('action');
    $back = ['id' => $id];
    try {
        if ($rfq === null) {
            throw new BizError('Thao tác không hợp lệ.');
        }
        if ($action === 'extend') {
            rfq_extend($pdo, $uid, $id, input('expires_at'));
            flash('success', 'Đã gia hạn nhận báo giá.');
        } elseif ($action === 'close') {
            rfq_close($pdo, $uid, $id);
            flash('success', 'Đã đóng RFQ. Các báo giá còn mở chuyển "Không được chọn" và nhà cung cấp đã được thông báo.');
        } elseif ($action === 'invite') {
            $ids = [];
            foreach (is_array($_POST['supplier_ids'] ?? null) ? $_POST['supplier_ids'] : [] as $v) {
                if (is_string($v) && ctype_digit($v)) {
                    $ids[] = (int)$v;
                }
            }
            $n = rfq_invite_more($pdo, $uid, $id, $ids);
            flash('success', "Đã mời thêm $n nhà cung cấp.");
        } else {
            throw new BizError('Thao tác không hợp lệ.');
        }
    } catch (BizError $e) {
        flash('danger', $e->getMessage());
    }
    redirect('buyer/rfqs.php', $back);
}

if ($rfq !== null) {
    $items = rfq_items($pdo, $id);
    $invites = db_all($pdo, 'SELECT rs.*, s.business_name, s.slug FROM rfq_suppliers rs JOIN suppliers s ON s.id = rs.supplier_id
                             WHERE rs.rfq_id = ? ORDER BY rs.match_score IS NULL, rs.match_score DESC, rs.id', [$id]);
    $quotes = rfq_quotes_for_buyer($pdo, $id);
    $isOpen = $rfq['status'] === 'open' && (int)$rfq['is_past'] === 0;
    // Giá thấp nhất mỗi dòng trong các báo giá còn mở
    $minPrice = [];
    foreach ($quotes as $q) {
        if (in_array($q['status'], QUOTE_OPEN, true)) {
            foreach ($q['lines'] as $itemId => $l) {
                $minPrice[$itemId] = min($minPrice[$itemId] ?? INF, (float)$l['unit_price']);
            }
        }
    }
    $more = [];
    if ($isOpen) {
        $invited = array_flip(array_map('intval', array_column($invites, 'supplier_id')));
        foreach (rfq_suggest($pdo, ['needed_by' => $rfq['needed_by'], 'province_id' => (int)$rfq['delivery_province_id'], 'items' => $items]) as $s) {
            if (!isset($invited[$s['supplier_id']])) {
                $more[] = $s;
            }
        }
    }
    $orders = db_all($pdo, 'SELECT o.*, q.code AS quotation_code, s.business_name FROM orders o JOIN quotations q ON q.id = o.quotation_id
                            JOIN suppliers s ON s.id = o.supplier_id WHERE q.rfq_id = ? AND o.buyer_id = ? ORDER BY o.id', [$id, $bid]);
    foreach ($orders as &$o) {
        $o['details'] = db_all($pdo, 'SELECT * FROM order_details WHERE order_id = ? ORDER BY id', [(int)$o['id']]);
    }
    unset($o);
    $source = $rfq['source_seasonal_supply_id'] !== null
        ? db_row($pdo, 'SELECT product_name FROM seasonal_supplies WHERE id = ?', [(int)$rfq['source_seasonal_supply_id']]) : null;
    $page_title = $rfq['code'];
} else {
    $status = query('status');
    if (!isset(RFQ_STATUS_LABELS[$status])) {
        $status = '';
    }
    $where = 'r.buyer_id = ?' . ($status !== '' ? ' AND r.status = ?' : '');
    $params = $status !== '' ? [$bid, $status] : [$bid];
    $total = (int)db_one($pdo, "SELECT COUNT(*) FROM rfqs r WHERE $where", $params);
    $per = 20;
    $pages = max(1, (int)ceil($total / $per));
    $pageNo = min($pages, max(1, (int)query('page', '1')));
    $rows = db_all($pdo, "SELECT r.*, (SELECT COUNT(*) FROM rfq_items ri WHERE ri.rfq_id = r.id) AS item_count,
                                 (SELECT COUNT(*) FROM quotations q WHERE q.rfq_id = r.id) AS quote_count,
                                 (SELECT COUNT(*) FROM quotations q WHERE q.rfq_id = r.id AND q.status = 'waiting_buyer') AS waiting_count
                          FROM rfqs r WHERE $where ORDER BY r.id DESC LIMIT $per OFFSET " . (($pageNo - 1) * $per), $params);
    $pager = pager_links($pageNo, $pages, static fn(int $p): string => url('buyer/rfqs.php', ($status !== '' ? ['status' => $status] : []) + ($p > 1 ? ['page' => $p] : [])));
    $page_title = 'Yêu cầu báo giá';
}
$page_layout = 'app';
$page_scripts = ['js/rfq.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
<?php if ($rfq === null): ?>
  <div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-2">
    <div>
      <h1>Yêu cầu báo giá</h1>
      <p>RFQ bạn đã gửi, số báo giá nhận được và báo giá đang chờ bạn phản hồi.</p>
    </div>
    <a class="btn btn-primary" href="<?= e(url('buyer/rfq-create.php')) ?>">+ Tạo RFQ</a>
  </div>
  <nav class="nav nav-pills mb-3 flex-wrap" aria-label="Lọc theo trạng thái">
    <a class="nav-link<?= $status === '' ? ' active' : '' ?>" href="<?= e(url('buyer/rfqs.php')) ?>">Tất cả</a>
    <?php foreach (RFQ_STATUS_LABELS as $k => $_): ?>
      <a class="nav-link<?= $status === $k ? ' active' : '' ?>" href="<?= e(url('buyer/rfqs.php', ['status' => $k])) ?>"><?= e(label_text(RFQ_STATUS_LABELS, $k)) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($rows === []): ?>
    <?= render_empty('Chưa có yêu cầu báo giá', 'Tạo RFQ để nhận báo giá từ nhiều nhà cung cấp cho đơn số lượng lớn.', ['Tạo RFQ' => url('buyer/rfq-create.php')]) ?>
  <?php else: ?>
    <div class="table-responsive panel p-0">
      <table class="table align-middle mb-0">
        <thead><tr><th>Mã</th><th>Tiêu đề</th><th>Hạn nhận báo giá</th><th class="text-end">Báo giá</th><th>Trạng thái</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><a href="<?= e(url('buyer/rfqs.php', ['id' => (int)$r['id']])) ?>"><?= e($r['code']) ?></a></td>
              <td><?= e($r['title']) ?><div class="small text-body-secondary"><?= (int)$r['item_count'] ?> dòng · cần ngày <?= e(date_vn($r['needed_by'])) ?></div></td>
              <td><?= e(date_vn($r['expires_at'], true)) ?></td>
              <td class="text-end"><?= (int)$r['quote_count'] ?><?php if ((int)$r['waiting_count'] > 0): ?> <span class="badge text-bg-warning"><?= (int)$r['waiting_count'] ?> chờ bạn</span><?php endif; ?></td>
              <td><?= label_badge(RFQ_STATUS_LABELS, $r['status']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= render_pager($pager) ?>
  <?php endif; ?>

<?php else: ?>
  <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="<?= e(url('buyer/rfqs.php')) ?>">Yêu cầu báo giá</a></li><li class="breadcrumb-item active" aria-current="page"><?= e($rfq['code']) ?></li></ol></nav>
  <div class="page-head">
    <h1><?= e($rfq['code']) ?>: <?= e($rfq['title']) ?> <?= label_badge(RFQ_STATUS_LABELS, $rfq['status']) ?></h1>
    <p>Cần hàng ngày <?= e(date_vn($rfq['needed_by'])) ?> · Hạn nhận báo giá <?= e(date_vn($rfq['expires_at'], true)) ?>
      · Giao tới <?= e($rfq['delivery_address_line']) ?>, <?= e($rfq['province_name']) ?>
      · <?= $rfq['send_mode'] === 'open' ? 'Gửi mở' : 'Gửi theo lời mời' ?>
      <?php if ($source !== null): ?> · Từ mùa vụ “<?= e($source['product_name']) ?>”<?php endif; ?></p>
    <?php if ($rfq['note'] !== null && $rfq['note'] !== ''): ?><p class="prewrap"><?= e($rfq['note']) ?></p><?php endif; ?>
    <?php if ($rfq['status'] !== 'open' && $rfq['closed_at'] !== null): ?><p class="text-body-secondary">Kết thúc lúc <?= e(date_vn($rfq['closed_at'], true)) ?><?= $rfq['closed_reason'] ? ': ' . e($rfq['closed_reason']) : '' ?>.</p><?php endif; ?>
  </div>

  <section class="panel mb-4" aria-labelledby="itemsTitle">
    <h2 class="panel-title" id="itemsTitle">Nông sản cần mua và tiến độ chốt</h2>
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead><tr><th>Nông sản</th><th>Yêu cầu</th><th class="text-end">Giá mong muốn</th><th style="min-width:10rem">Đã chốt</th></tr></thead>
        <tbody>
          <?php foreach ($items as $it): $pct = (float)$it['quantity'] > 0 ? min(100, 100 * (float)$it['fulfilled_quantity'] / (float)$it['quantity']) : 0; ?>
            <tr>
              <td><strong><?= e($it['product_name']) ?></strong><div class="small text-body-secondary"><?= e($it['category_name']) ?></div></td>
              <td class="small"><?= e(RFQ_QUALITY[$it['required_quality']]) ?> · <?= e(RFQ_FARMING[$it['required_farming_standard']]) ?>
                <?php if ($it['specification'] !== null): ?><div class="prewrap"><?= e($it['specification']) ?></div><?php endif; ?></td>
              <td class="text-end"><?= $it['target_price'] !== null ? e(money((float)$it['target_price'])) : '—' ?></td>
              <td><?= e(qty_vn((float)$it['fulfilled_quantity'], $it['unit'])) ?> / <?= e(qty_vn((float)$it['quantity'], $it['unit'])) ?>
                <div class="progress mt-1" role="progressbar" aria-label="Tiến độ <?= e($it['product_name']) ?>" aria-valuenow="<?= (int)round($pct) ?>" aria-valuemin="0" aria-valuemax="100">
                  <div class="progress-bar bg-success" style="width: <?= (int)round($pct) ?>%"></div></div></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="panel mb-4" aria-labelledby="compareTitle">
    <h2 class="panel-title" id="compareTitle">So sánh báo giá</h2>
    <?php if ($quotes === []): ?>
      <p class="text-body-secondary mb-0">Chưa có báo giá đang mở.</p>
    <?php else: ?>
      <p class="form-text">Giá, số lượng và thành tiền theo vòng mới nhất của từng báo giá. Ô trống: nhà cung cấp không báo giá dòng đó.</p>
      <div class="table-responsive">
        <table class="table table-bordered align-middle compare-table">
          <thead>
            <tr><th scope="col">Dòng RFQ</th>
              <?php foreach ($quotes as $q): ?>
                <th scope="col"><?= e($q['business_name']) ?><div class="small fw-normal"><?= e($q['code']) ?> · vòng <?= (int)$q['current_round'] ?></div><?= label_badge(QUOTATION_STATUS_LABELS, $q['status']) ?></th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $it): $iid = (int)$it['id']; ?>
              <tr><th scope="row"><?= e($it['product_name']) ?><div class="small fw-normal">cần <?= e(qty_vn((float)$it['quantity'], $it['unit'])) ?></div></th>
                <?php foreach ($quotes as $q): $l = $q['lines'][$iid] ?? null; ?>
                  <td><?php if ($l === null): ?><span class="text-body-secondary">—</span>
                    <?php else: ?><?= e(money((float)$l['unit_price'])) ?>/<?= e(unit_label($it['unit'])) ?>
                      <?php if (in_array($q['status'], QUOTE_OPEN, true) && isset($minPrice[$iid]) && (float)$l['unit_price'] <= $minPrice[$iid]): ?><span class="badge text-bg-success">Giá thấp nhất</span><?php endif; ?>
                      <div class="small"><?= e(qty_vn((float)$l['quantity'], $it['unit'])) ?> · <?= e(money(round((float)$l['unit_price'] * (float)$l['quantity']))) ?></div>
                    <?php endif; ?></td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
            <tr><th scope="row">Ngày giao dự kiến</th><?php foreach ($quotes as $q): ?><td><?= e(date_vn($q['delivery_date'])) ?></td><?php endforeach; ?></tr>
            <tr><th scope="row">Tổng các dòng đã báo</th><?php foreach ($quotes as $q): ?><td><strong><?= e(money((float)$q['total'])) ?></strong></td><?php endforeach; ?></tr>
            <tr><th scope="row">Đánh giá</th><?php foreach ($quotes as $q): ?><td><?= (int)$q['rating_count'] > 0 ? e(number_vn((float)$q['rating_avg'], 1)) . ' ★ (' . (int)$q['rating_count'] . ')' : 'Chưa có' ?></td><?php endforeach; ?></tr>
            <tr><th scope="row">Thao tác</th>
              <?php foreach ($quotes as $q): ?>
                <td><a class="btn btn-sm <?= $q['status'] === 'waiting_buyer' && $isOpen ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?= e(url('buyer/quotations.php', ['id' => (int)$q['id']])) ?>">
                  <?= $q['status'] === 'waiting_buyer' && $isOpen ? 'Chấp nhận / trả giá' : 'Xem' ?></a></td>
              <?php endforeach; ?>
            </tr>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <?php if ($orders !== []): ?>
  <section class="panel mb-4" aria-labelledby="ordersTitle">
    <h2 class="panel-title" id="ordersTitle">Đơn hàng đã tạo</h2>
    <?php foreach ($orders as $o): ?>
      <div class="mb-3">
        <p class="mb-1"><a class="fw-semibold" href="<?= e(url('buyer/orders.php', ['id' => (int)$o['id']])) ?>"><?= e($o['code']) ?></a> từ <?= e($o['quotation_code']) ?> · <?= e($o['business_name']) ?> · <?= label_badge(ORDER_STATUS_LABELS, $o['status']) ?>
          · <?= e(RFQ_PAYMENT_METHODS[$o['payment_method']] ?? $o['payment_method']) ?> · <?= label_badge(PAYMENT_STATUS_LABELS, $o['payment_status']) ?></p>
        <ul class="small mb-1">
          <?php foreach ($o['details'] as $d): ?>
            <li><?= e($d['product_name']) ?>: <?= e(qty_vn((float)$d['quantity'], $d['unit'])) ?> × <?= e(money((float)$d['unit_price'])) ?> = <?= e(money((float)$d['line_total'])) ?></li>
          <?php endforeach; ?>
        </ul>
        <p class="small mb-0">Tổng <strong><?= e(money((float)$o['total_amount'])) ?></strong> · Giao tới <?= e($o['receiver_name']) ?>, <?= e($o['delivery_address_line']) ?></p>
      </div>
    <?php endforeach; ?>
    <p class="form-text mb-0">Theo dõi, thanh toán và hủy đơn ở trang <a href="<?= e(url('buyer/orders.php')) ?>">Đơn hàng</a>.</p>
  </section>
  <?php endif; ?>

  <section class="panel mb-4" aria-labelledby="invTitle">
    <h2 class="panel-title" id="invTitle">Nhà cung cấp được mời (<?= count($invites) ?>)</h2>
    <?php if ($invites === []): ?>
      <p class="text-body-secondary mb-0">Chưa mời nhà cung cấp nào.</p>
    <?php else: ?>
      <ul class="list-unstyled mb-0">
        <?php foreach ($invites as $inv): ?>
          <li class="py-1"><a href="<?= e(url('suppliers/view.php', ['slug' => $inv['slug']])) ?>"><?= e($inv['business_name']) ?></a>
            <?= label_badge(INVITATION_STATUS_LABELS, $inv['status']) ?>
            <?php if ($inv['match_score'] !== null): ?><span class="small text-body-secondary"><?= e(number_vn((float)$inv['match_score'], 1)) ?> điểm</span><?php endif; ?>
            <?php if ($inv['decline_reason'] !== null): ?><div class="small text-body-secondary">Lý do: <?= e($inv['decline_reason']) ?></div><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <?php if ($isOpen): ?>
  <div class="row g-4">
    <div class="col-lg-6">
      <form class="panel h-100" method="post" action="<?= e(url('buyer/rfqs.php', ['id' => $id])) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="invite">
        <h2 class="panel-title">Mời thêm nhà cung cấp</h2>
        <?php if ($more === []): ?>
          <p class="text-body-secondary mb-0">Không còn nhà cung cấp phù hợp chưa được mời.</p>
        <?php else: ?>
          <?php foreach ($more as $s): ?>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="supplier_ids[]" value="<?= (int)$s['supplier_id'] ?>" id="more_<?= (int)$s['supplier_id'] ?>">
              <label class="form-check-label" for="more_<?= (int)$s['supplier_id'] ?>"><?= e($s['business_name']) ?> · <?= e($s['province_name']) ?> · <?= e(number_vn((float)$s['score'], 1)) ?> điểm</label>
            </div>
          <?php endforeach; ?>
          <button class="btn btn-outline-primary btn-sm mt-2" type="submit" data-once>Mời</button>
        <?php endif; ?>
      </form>
    </div>
    <div class="col-lg-6">
      <form class="panel mb-3" method="post" action="<?= e(url('buyer/rfqs.php', ['id' => $id])) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="extend">
        <h2 class="panel-title">Gia hạn nhận báo giá</h2>
        <label class="form-label" for="f_expires_at">Hạn mới (giờ Việt Nam, không sau ngày cần hàng)</label>
        <div class="d-flex gap-2 flex-wrap">
          <input class="form-control w-auto" type="datetime-local" id="f_expires_at" name="expires_at" value="<?= e(supplier_datetime_input($rfq['expires_at'])) ?>" required>
          <button class="btn btn-outline-primary" type="submit" data-once>Gia hạn</button>
        </div>
      </form>
      <form class="panel" method="post" action="<?= e(url('buyer/rfqs.php', ['id' => $id])) ?>" data-confirm="Đóng RFQ này? Các báo giá còn mở sẽ chuyển 'Không được chọn' và không mở lại được.">
        <?= csrf_field() ?><input type="hidden" name="action" value="close">
        <h2 class="panel-title">Đóng sớm</h2>
        <p class="small">Dừng nhận báo giá. Đơn đã tạo không bị ảnh hưởng.</p>
        <button class="btn btn-outline-danger" type="submit">Đóng RFQ</button>
      </form>
    </div>
  </div>
  <?php endif; ?>
<?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
