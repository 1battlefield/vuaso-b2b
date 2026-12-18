<?php
/**
 * File: admin/users.php
 * UC-A02 Quản lý tài khoản: tìm, lọc theo vai trò và trạng thái; khóa / mở khóa kèm lý do (không tự khóa mình, không khóa
 * Admin cuối cùng). ?id= xem một tài khoản; với Buyer là UC-A04: hồ sơ doanh nghiệp, sổ địa chỉ, lịch sử giao dịch.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_ADMIN);
$pdo = db();
$uid = (int)$me['id'];

$id = (int)query('id');
$user = null;
if ($id > 0) {
    $user = db_row($pdo, 'SELECT u.*, r.code AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$id]);
    if ($user === null) {
        abort(404, 'Không tìm thấy tài khoản.');
    }
}

if (is_post()) {
    csrf_verify();
    try {
        if ($user === null) {
            throw new BizError('Thao tác không hợp lệ.');
        }
        $action = input('action');
        admin_user_set_status($pdo, $uid, $id, $action, input_raw('reason'));
        flash('success', $action === 'lock' ? "Đã khóa tài khoản {$user['email']}. Phiên đang đăng nhập của tài khoản này bị hủy ở lần tải trang kế tiếp."
            : "Đã mở khóa tài khoản {$user['email']}.");
    } catch (BizError $e) {
        flash('danger', $e->getMessage());
    }
    redirect('admin/users.php', ['id' => $id]);
}

if ($user !== null) {
    $buyer = $user['role'] === ROLE_BUYER ? db_row($pdo, 'SELECT b.*, p.name AS province FROM buyers b JOIN provinces p ON p.id = b.province_id WHERE b.user_id = ?', [$id]) : null;
    $supplierId = $user['role'] === ROLE_SUPPLIER ? (int)db_one($pdo, 'SELECT id FROM suppliers WHERE user_id = ?', [$id]) : 0;
    $addresses = $buyer !== null ? buyer_addresses($pdo, (int)$buyer['id']) : [];
    $buyerOrders = $buyer !== null ? db_all($pdo, "SELECT o.id, o.code, o.status, o.payment_status, o.total_amount, o.created_at, s.business_name AS supplier_name
                                                  FROM orders o JOIN suppliers s ON s.id = o.supplier_id WHERE o.buyer_id = ? ORDER BY o.id DESC LIMIT 20", [(int)$buyer['id']]) : [];
    $buyerTotals = $buyer !== null ? db_row($pdo, "SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN status = 'completed' THEN total_amount END), 0) AS spent
                                                  FROM orders WHERE buyer_id = ?", [(int)$buyer['id']]) : null;
    $userLogs = db_all($pdo, 'SELECT * FROM activity_logs WHERE entity_type = ? AND entity_id = ? AND action IN (?, ?) ORDER BY id DESC LIMIT 10', ['user', $id, 'user.lock', 'user.unlock']);
    $page_title = 'Tài khoản ' . $user['email'];
} else {
    $role = query('role');
    $status = query('status');
    $q = clean_text(query('q'));
    $list = admin_users($pdo, $role, $status, $q, max(1, (int)query('page', '1')));
    $filters = array_filter(['role' => $role, 'status' => $status, 'q' => $q], static fn($v): bool => $v !== '');
    $pager = pager_links($list['page'], $list['pages'], static fn(int $p): string => url('admin/users.php', $filters + ($p > 1 ? ['page' => $p] : [])));
    $page_title = 'Người dùng';
}
$page_layout = 'app';
$page_scripts = ['js/order.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
<?php if ($user === null): ?>
  <div class="page-head">
    <h1>Người dùng</h1>
    <p><?= e(number_vn($list['total'])) ?> tài khoản. Khóa tài khoản thì người đó bị đăng xuất ở lần tải trang kế tiếp (BR03); nông sản của nhà cung cấp bị khóa tự ẩn khỏi Marketplace.</p>
  </div>
  <form class="filter-bar row g-2 align-items-end mb-3" method="get">
    <div class="col-sm-4 col-lg-4"><label class="form-label" for="q">Tìm</label>
      <input class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Email, họ tên, tên doanh nghiệp" maxlength="100"></div>
    <div class="col-6 col-sm-3 col-lg-2"><label class="form-label" for="role">Vai trò</label>
      <select class="form-select" id="role" name="role"><option value="">Tất cả</option>
        <?php foreach (ROLE_LABELS as $k => $v): ?><option value="<?= e($k) ?>"<?= $k === $role ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-sm-3 col-lg-2"><label class="form-label" for="status">Trạng thái</label>
      <select class="form-select" id="status" name="status"><option value="">Tất cả</option>
        <?php foreach (USER_STATUS_LABELS as $k => $v): ?><option value="<?= e($k) ?>"<?= $k === $status ? ' selected' : '' ?>><?= e($v[0]) ?></option><?php endforeach; ?></select></div>
    <div class="col-sm-2 col-lg-2"><button class="btn btn-primary w-100" type="submit">Lọc</button></div>
  </form>
  <?php if ($list['rows'] === []): ?>
    <?= render_empty('Không có tài khoản phù hợp', 'Thử bỏ bớt điều kiện lọc.') ?>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Tài khoản</th><th>Vai trò</th><th>Doanh nghiệp</th><th>Trạng thái</th><th>Đăng nhập gần nhất</th></tr></thead>
        <tbody>
          <?php foreach ($list['rows'] as $r): ?>
            <tr>
              <td class="text-break"><a class="fw-semibold" href="<?= e(url('admin/users.php', ['id' => (int)$r['id']])) ?>"><?= e($r['email']) ?></a><div class="small text-body-secondary"><?= e($r['full_name']) ?></div></td>
              <td><?= e(ROLE_LABELS[$r['role']] ?? $r['role']) ?></td>
              <td class="text-break"><?= e($r['buyer_name'] ?? $r['supplier_name'] ?? '') ?><?= $r['approval_status'] !== null ? ' ' . label_badge(APPROVAL_LABELS, $r['approval_status']) : '' ?></td>
              <td><?= label_badge(USER_STATUS_LABELS, $r['status']) ?></td>
              <td class="text-nowrap small"><?= e($r['last_login_at'] !== null ? date_vn($r['last_login_at'], true) : '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= render_pager($pager) ?>
  <?php endif; ?>
<?php else: ?>
  <div class="page-head">
    <p class="mb-1"><a href="<?= e(url('admin/users.php')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Người dùng</a></p>
    <h1 class="text-break"><?= e($user['email']) ?> <?= label_badge(USER_STATUS_LABELS, $user['status']) ?></h1>
    <p><?= e($user['full_name']) ?> · <?= e(ROLE_LABELS[$user['role']] ?? $user['role']) ?> · tạo ngày <?= e(date_vn($user['created_at'])) ?></p>
  </div>
  <div class="row g-4">
    <div class="col-lg-7">
      <?php if ($user['status'] === 'locked'): ?>
        <div class="status-callout is-danger mb-3"><strong>Đang bị khóa.</strong> Lý do: <?= e($user['lock_reason'] ?? '') ?></div>
      <?php endif; ?>
      <?php if ($supplierId > 0): ?>
        <p><a class="btn btn-outline-primary btn-sm" href="<?= e(url('admin/suppliers.php', ['id' => $supplierId])) ?>">Xem hồ sơ nhà cung cấp</a></p>
      <?php endif; ?>
      <?php if ($buyer !== null): ?>
        <section class="panel mb-3" aria-labelledby="bTitle">
          <h2 class="panel-title" id="bTitle">Hồ sơ doanh nghiệp (UC-A04)</h2>
          <dl class="row mb-0 small">
            <dt class="col-sm-4">Tên</dt><dd class="col-sm-8 text-break"><?= e($buyer['business_name']) ?></dd>
            <dt class="col-sm-4">Mã số thuế</dt><dd class="col-sm-8"><?= e($buyer['tax_code'] ?? '—') ?></dd>
            <dt class="col-sm-4">Địa chỉ</dt><dd class="col-sm-8 text-break"><?= e($buyer['address_line']) ?>, <?= e($buyer['province']) ?></dd>
            <dt class="col-sm-4">Liên hệ</dt><dd class="col-sm-8 text-break"><?= e($buyer['contact_name']) ?> · <?= e($buyer['contact_phone']) ?></dd>
            <dt class="col-sm-4">Giao dịch</dt><dd class="col-sm-8"><?= e(number_vn((float)$buyerTotals['n'])) ?> đơn, đã mua <?= e(money((float)$buyerTotals['spent'])) ?> (đơn hoàn thành)</dd>
          </dl>
        </section>
        <section class="panel mb-3" aria-labelledby="aTitle">
          <h2 class="panel-title" id="aTitle">Sổ địa chỉ (<?= count($addresses) ?>)</h2>
          <?php if ($addresses === []): ?><p class="text-body-secondary mb-0">Chưa có địa chỉ.</p><?php endif; ?>
          <ul class="list-unstyled mb-0 small">
            <?php foreach ($addresses as $a): ?>
              <li class="mb-2 text-break"><strong><?= e($a['label'] ?? '') ?></strong><?= (int)$a['is_default'] === 1 ? ' <span class="badge text-bg-light">Mặc định</span>' : '' ?>
                <div><?= e($a['receiver_name']) ?> · <?= e($a['receiver_phone']) ?> · <?= e($a['address_line']) ?>, <?= e($a['province_name'] ?? '') ?></div></li>
            <?php endforeach; ?>
          </ul>
        </section>
        <section class="panel mb-3" aria-labelledby="oTitle">
          <h2 class="panel-title" id="oTitle">Lịch sử giao dịch (20 đơn gần nhất)</h2>
          <?php if ($buyerOrders === []): ?><p class="text-body-secondary mb-0">Chưa có đơn.</p><?php else: ?>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
              <thead><tr><th>Mã đơn</th><th>Nhà cung cấp</th><th>Ngày</th><th class="text-end">Tổng</th><th>Trạng thái</th></tr></thead>
              <tbody><?php foreach ($buyerOrders as $o): ?>
                <tr><td><a href="<?= e(url('admin/orders.php', ['id' => (int)$o['id']])) ?>"><?= e($o['code']) ?></a></td><td><?= e($o['supplier_name']) ?></td>
                  <td class="text-nowrap"><?= e(date_vn($o['created_at'])) ?></td><td class="text-end num"><?= e(money((float)$o['total_amount'])) ?></td>
                  <td><?= label_badge(ORDER_STATUS_LABELS, $o['status']) ?></td></tr>
              <?php endforeach; ?></tbody></table></div>
          <?php endif; ?>
        </section>
      <?php endif; ?>
    </div>
    <div class="col-lg-5">
      <section class="panel mb-3" aria-labelledby="lockTitle">
        <h2 class="panel-title" id="lockTitle"><?= $user['status'] === 'locked' ? 'Mở khóa tài khoản' : 'Khóa tài khoản' ?></h2>
        <?php if ($user['status'] === 'active' && (int)$user['id'] === $uid): ?>
          <p class="small text-body-secondary mb-0">Đây là tài khoản của bạn; không tự khóa được.</p>
        <?php else: ?>
          <form method="post" <?= $user['status'] === 'active' ? 'data-confirm="Khóa tài khoản ' . e($user['email']) . '?"' : '' ?>><?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $user['status'] === 'locked' ? 'unlock' : 'lock' ?>">
            <label class="form-label" for="reason">Lý do</label>
            <textarea class="form-control mb-2" id="reason" name="reason" rows="2" maxlength="255" required></textarea>
            <button class="btn <?= $user['status'] === 'locked' ? 'btn-success' : 'btn-outline-danger' ?>" type="submit" data-once><?= $user['status'] === 'locked' ? 'Mở khóa' : 'Khóa tài khoản' ?></button>
          </form>
        <?php endif; ?>
      </section>
      <section class="panel" aria-labelledby="hTitle">
        <h2 class="panel-title" id="hTitle">Lịch sử khóa / mở khóa</h2>
        <?php if ($userLogs === []): ?><p class="text-body-secondary small mb-0">Chưa có.</p><?php endif; ?>
        <ul class="list-unstyled small mb-0">
          <?php foreach ($userLogs as $l): ?>
            <li class="mb-2 text-break"><span class="text-body-secondary"><?= e(date_vn($l['created_at'], true)) ?></span> · <?= e(ACTIVITY_LABELS[$l['action']] ?? $l['action']) ?><div><?= e($l['description'] ?? '') ?></div></li>
          <?php endforeach; ?>
        </ul>
      </section>
    </div>
  </div>
<?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
