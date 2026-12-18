<?php
/**
 * File: admin/suppliers.php
 * UC-A03 Phê duyệt nhà cung cấp. Nhận ?status=pending|approved|rejected (thông báo supplier_resubmit, supplier_bank_change của
 * Giai đoạn 5 trỏ tới đây). ?id= xem hồ sơ đầy đủ; hồ sơ chờ duyệt thì duyệt hoặc từ chối (bắt buộc lý do). Khối "Đổi tài khoản
 * ngân hàng" đọc nhật ký supplier.update_bank (Giai đoạn 5 chỉ ghi 4 số cuối).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_ADMIN);
$pdo = db();
$uid = (int)$me['id'];

$id = (int)query('id');
$sup = null;
if ($id > 0) {
    $sup = db_row($pdo, 'SELECT s.*, u.email, u.full_name, u.status AS user_status, u.id AS user_id, p.name AS province, rv.full_name AS reviewer
                         FROM suppliers s JOIN users u ON u.id = s.user_id JOIN provinces p ON p.id = s.province_id
                         LEFT JOIN users rv ON rv.id = s.reviewed_by WHERE s.id = ?', [$id]);
    if ($sup === null) {
        abort(404, 'Không tìm thấy nhà cung cấp.');
    }
}

if (is_post()) {
    csrf_verify();
    try {
        if ($sup === null) {
            throw new BizError('Thao tác không hợp lệ.');
        }
        $action = input('action');
        admin_supplier_review($pdo, $uid, $id, $action, input_raw('reason'));
        flash('success', $action === 'approve' ? "Đã duyệt {$sup['business_name']}." : "Đã từ chối hồ sơ {$sup['business_name']}.");
    } catch (BizError $e) {
        flash('danger', $e->getMessage());
    }
    redirect('admin/suppliers.php', ['id' => $id]);
}

$status = query('status');
if ($sup !== null) {
    $bank = admin_bank_changes($pdo, $id);
    $stats = db_row($pdo, "SELECT (SELECT COUNT(*) FROM products WHERE supplier_id = ? AND status <> 'archived') AS products,
                                  (SELECT COUNT(*) FROM orders WHERE supplier_id = ?) AS orders,
                                  (SELECT COUNT(*) FROM orders WHERE supplier_id = ? AND status = 'pending') AS pending", [$id, $id, $id]);
    $page_title = $sup['business_name'];
} else {
    $q = clean_text(query('q'));
    $list = admin_suppliers($pdo, $status, $q, max(1, (int)query('page', '1')));
    $filters = array_filter(['status' => $status, 'q' => $q], static fn($v): bool => $v !== '');
    $pager = pager_links($list['page'], $list['pages'], static fn(int $p): string => url('admin/suppliers.php', $filters + ($p > 1 ? ['page' => $p] : [])));
    $bank = $status === 'approved' ? admin_bank_changes($pdo, null, 10) : [];
    $page_title = 'Nhà cung cấp';
}
$page_layout = 'app';
$page_scripts = ['js/order.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
<?php if ($sup === null): ?>
  <div class="page-head">
    <h1>Nhà cung cấp</h1>
    <p>Hồ sơ chờ duyệt xếp theo thời điểm gửi (gửi trước xếp trước). Nhà cung cấp chỉ đăng bán, báo giá và nhận đơn khi đã được duyệt (BR02).</p>
  </div>
  <ul class="nav nav-tabs mb-3 flex-nowrap overflow-auto">
    <?php foreach (['' => 'Tất cả', 'pending' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'rejected' => 'Bị từ chối'] as $k => $label): ?>
      <li class="nav-item"><a class="nav-link text-nowrap<?= $k === $status ? ' active' : '' ?>" href="<?= e(url('admin/suppliers.php', $k !== '' ? ['status' => $k] : [])) ?>"><?= e($label) ?></a></li>
    <?php endforeach; ?>
  </ul>
  <form class="row g-2 align-items-end mb-3" method="get">
    <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <div class="col-sm-8 col-lg-5"><label class="form-label" for="q">Tìm</label>
      <input class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Tên, email, mã số thuế" maxlength="100"></div>
    <div class="col-sm-4 col-lg-2"><button class="btn btn-primary w-100" type="submit">Tìm</button></div>
  </form>
  <?php if ($list['rows'] === []): ?>
    <?= render_empty('Không có hồ sơ', $status === 'pending' ? 'Không có hồ sơ nào đang chờ duyệt.' : 'Thử bỏ bớt điều kiện lọc.') ?>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Nhà cung cấp</th><th>Tỉnh/thành</th><th>Duyệt</th><th>Tài khoản</th><th><?= $status === 'pending' ? 'Gửi lúc' : 'Đánh giá' ?></th></tr></thead>
        <tbody>
          <?php foreach ($list['rows'] as $r): ?>
            <tr>
              <td class="text-break"><a class="fw-semibold" href="<?= e(url('admin/suppliers.php', ['id' => (int)$r['id']])) ?>"><?= e($r['business_name']) ?></a>
                <div class="small text-body-secondary"><?= e($r['email']) ?><?= (int)$r['bank_changes'] > 0 ? ' · đổi ngân hàng ' . (int)$r['bank_changes'] . ' lần' : '' ?></div></td>
              <td><?= e($r['province']) ?></td>
              <td><?= label_badge(APPROVAL_LABELS, $r['approval_status']) ?></td>
              <td><?= label_badge(USER_STATUS_LABELS, $r['user_status']) ?></td>
              <td class="text-nowrap small"><?= $status === 'pending' ? e(date_vn($r['updated_at'], true)) : e(number_vn((float)$r['rating_avg'], 1) . ' ★ (' . (int)$r['rating_count'] . ')') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= render_pager($pager) ?>
  <?php endif; ?>
  <?php if ($bank !== []): ?>
    <section class="panel mt-4" aria-labelledby="bankTitle">
      <h2 class="panel-title" id="bankTitle">Đổi tài khoản ngân hàng gần đây</h2>
      <p class="small text-body-secondary">Nhà cung cấp đã duyệt đổi tài khoản nhận tiền được áp dụng ngay và ghi nhật ký; kiểm tra lại khi có khiếu nại.</p>
      <ul class="list-unstyled small mb-0">
        <?php foreach ($bank as $l): ?>
          <li class="mb-2 text-break"><span class="text-body-secondary"><?= e(date_vn($l['created_at'], true)) ?></span> ·
            <a href="<?= e(url('admin/suppliers.php', ['id' => (int)$l['supplier_id']])) ?>"><?= e($l['business_name']) ?></a> · <?= e($l['description'] ?? '') ?></li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>
<?php else: ?>
  <div class="page-head">
    <p class="mb-1"><a href="<?= e(url('admin/suppliers.php', ['status' => $sup['approval_status']])) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Nhà cung cấp</a></p>
    <h1 class="text-break"><?= e($sup['business_name']) ?> <?= label_badge(APPROVAL_LABELS, $sup['approval_status']) ?></h1>
    <p><?= e(SUPPLIER_TYPES[$sup['supplier_type']] ?? $sup['supplier_type']) ?> · <?= e($sup['province']) ?> · tài khoản <?= label_badge(USER_STATUS_LABELS, $sup['user_status']) ?></p>
  </div>
  <div class="row g-4">
    <div class="col-lg-7">
      <section class="panel mb-3" aria-labelledby="pTitle">
        <h2 class="panel-title" id="pTitle">Hồ sơ</h2>
        <dl class="row mb-0 small">
          <dt class="col-sm-4">Mã số thuế</dt><dd class="col-sm-8"><?= e($sup['tax_code'] ?? '—') ?></dd>
          <dt class="col-sm-4">Địa chỉ</dt><dd class="col-sm-8 text-break"><?= e($sup['address_line']) ?>, <?= e($sup['province']) ?></dd>
          <dt class="col-sm-4">Diện tích</dt><dd class="col-sm-8"><?= $sup['farm_area'] !== null ? e(number_vn((float)$sup['farm_area'], 2)) . ' ha' : '—' ?></dd>
          <dt class="col-sm-4">Người liên hệ</dt><dd class="col-sm-8 text-break"><?= e($sup['contact_name']) ?> · <?= e($sup['contact_phone']) ?><?= $sup['contact_email'] ? ' · ' . e($sup['contact_email']) : '' ?></dd>
          <dt class="col-sm-4">Tài khoản đăng nhập</dt><dd class="col-sm-8 text-break"><a href="<?= e(url('admin/users.php', ['id' => (int)$sup['user_id']])) ?>"><?= e($sup['email']) ?></a> (<?= e($sup['full_name']) ?>)</dd>
          <dt class="col-sm-4">Ngân hàng</dt><dd class="col-sm-8 text-break"><?= $sup['bank_name'] ? e($sup['bank_name'] . ' · ' . $sup['bank_account_number'] . ' · ' . $sup['bank_account_holder']) : '—' ?></dd>
          <dt class="col-sm-4">Mô tả</dt><dd class="col-sm-8 text-break"><?= nl2br(e($sup['description'] ?? '—')) ?></dd>
          <dt class="col-sm-4">Hoạt động</dt><dd class="col-sm-8"><?= (int)$stats['products'] ?> nông sản, <?= (int)$stats['orders'] ?> đơn (<?= (int)$stats['pending'] ?> chờ xác nhận)</dd>
          <?php if ($sup['reviewed_at'] !== null): ?>
            <dt class="col-sm-4">Xét duyệt</dt><dd class="col-sm-8"><?= e(date_vn($sup['reviewed_at'], true)) ?> bởi <?= e($sup['reviewer'] ?? '—') ?></dd>
          <?php endif; ?>
          <?php if ($sup['rejection_reason'] !== null): ?>
            <dt class="col-sm-4">Lý do từ chối</dt><dd class="col-sm-8 text-break"><?= e($sup['rejection_reason']) ?></dd>
          <?php endif; ?>
        </dl>
      </section>
      <section class="panel" aria-labelledby="bkTitle">
        <h2 class="panel-title" id="bkTitle">Đổi tài khoản ngân hàng</h2>
        <?php if ($bank === []): ?><p class="small text-body-secondary mb-0">Chưa đổi lần nào.</p><?php endif; ?>
        <ul class="list-unstyled small mb-0">
          <?php foreach ($bank as $l): ?><li class="mb-1 text-break"><?= e(date_vn($l['created_at'], true)) ?> · <?= e($l['description'] ?? '') ?></li><?php endforeach; ?>
        </ul>
      </section>
    </div>
    <div class="col-lg-5">
      <?php if ($sup['approval_status'] === 'pending'): ?>
        <section class="panel mb-3" aria-labelledby="rvTitle">
          <h2 class="panel-title" id="rvTitle">Xét duyệt (UC-A03)</h2>
          <form method="post" class="mb-3"><?= csrf_field() ?><input type="hidden" name="action" value="approve">
            <label class="form-label" for="note">Ghi chú (không bắt buộc)</label>
            <input class="form-control mb-2" id="note" name="reason" maxlength="255">
            <button class="btn btn-success" type="submit" data-once>Duyệt hồ sơ</button></form>
          <form method="post" data-confirm="Từ chối hồ sơ <?= e($sup['business_name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="reject">
            <label class="form-label" for="reason">Lý do từ chối</label>
            <textarea class="form-control mb-2" id="reason" name="reason" rows="2" maxlength="255" required></textarea>
            <button class="btn btn-outline-danger" type="submit" data-once>Từ chối</button></form>
        </section>
      <?php else: ?>
        <p class="small text-body-secondary">Chỉ hồ sơ đang chờ duyệt mới xét duyệt được. Muốn chặn nhà cung cấp đã duyệt, khóa tài khoản ở trang
          <a href="<?= e(url('admin/users.php', ['id' => (int)$sup['user_id']])) ?>">Người dùng</a>.</p>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
