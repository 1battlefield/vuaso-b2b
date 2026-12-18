<?php
/**
 * File: admin/logs.php
 * UC-A15 Nhật ký hoạt động: lọc theo người dùng (email / họ tên), hành động (một mã hoặc cả nhóm "order."), khoảng ngày; phân trang.
 * Chỉ đọc; không có thao tác xóa nhật ký.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_ADMIN);
$pdo = db();

$user = clean_text(query('user'));
$action = query('action');
$from = query('from');
$to = query('to');
$list = admin_logs($pdo, $user, $action, $from, $to, max(1, (int)query('page', '1')));
$filters = array_filter(['user' => $user, 'action' => $action, 'from' => $from, 'to' => $to], static fn($v): bool => $v !== '');
$pager = pager_links($list['page'], $list['pages'], static fn(int $p): string => url('admin/logs.php', $filters + ($p > 1 ? ['page' => $p] : [])));
$groups = [];
foreach (array_keys(ACTIVITY_LABELS) as $code) {
    $groups[strstr($code, '.', true)][] = $code;
}
$groupLabels = ['auth' => 'Đăng nhập', 'account' => 'Tài khoản', 'system' => 'Hệ thống', 'supplier' => 'Nhà cung cấp', 'user' => 'Người dùng', 'order' => 'Đơn hàng',
    'payment' => 'Thanh toán', 'comment' => 'Bình luận', 'review' => 'Đánh giá', 'buyer' => 'Buyer', 'rfq' => 'RFQ', 'quotation' => 'Báo giá', 'product' => 'Nông sản',
    'surplus' => 'Dư thừa', 'seasonal' => 'Mùa vụ', 'category' => 'Danh mục', 'content' => 'Nội dung trang chủ', 'message' => 'Tin nhắn'];

$page_title = 'Nhật ký hoạt động';
$page_layout = 'app';
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Nhật ký hoạt động</h1>
    <p><?= e(number_vn($list['total'])) ?> bản ghi phù hợp. Mỗi thao tác quan trọng của mọi vai trò được ghi kèm thời điểm và địa chỉ mạng.</p>
  </div>
  <form class="row g-2 align-items-end mb-3" method="get">
    <div class="col-sm-6 col-lg-3"><label class="form-label" for="user">Người dùng</label>
      <input class="form-control" id="user" name="user" value="<?= e($user) ?>" placeholder="Email hoặc họ tên" maxlength="100"></div>
    <div class="col-sm-6 col-lg-3"><label class="form-label" for="action">Hành động</label>
      <select class="form-select" id="action" name="action"><option value="">Tất cả</option>
        <?php foreach ($groups as $g => $codes): ?>
          <optgroup label="<?= e($groupLabels[$g] ?? $g) ?>">
            <option value="<?= e($g) ?>."<?= ($action === $g . '.') ? ' selected' : '' ?>>Mọi hành động nhóm <?= e($groupLabels[$g] ?? $g) ?></option>
            <?php foreach ($codes as $c): ?><option value="<?= e($c) ?>"<?= $action === $c ? ' selected' : '' ?>><?= e(ACTIVITY_LABELS[$c]) ?></option><?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select></div>
    <div class="col-6 col-lg-2"><label class="form-label" for="from">Từ ngày</label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
    <div class="col-6 col-lg-2"><label class="form-label" for="to">Đến ngày</label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
    <div class="col-lg-2"><button class="btn btn-primary w-100" type="submit">Lọc</button></div>
  </form>
  <?php if ($list['rows'] === []): ?>
    <?= render_empty('Không có bản ghi', 'Thử bỏ bớt điều kiện lọc.') ?>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-sm align-middle">
        <thead><tr><th>Thời điểm</th><th>Người thực hiện</th><th>Hành động</th><th>Nội dung</th><th>IP</th></tr></thead>
        <tbody>
          <?php foreach ($list['rows'] as $l): ?>
            <tr>
              <td class="text-nowrap small"><?= e(date_vn($l['created_at'], true)) ?></td>
              <td class="text-break small"><?php if ($l['user_id'] !== null): ?><a href="<?= e(url('admin/users.php', ['id' => (int)$l['user_id']])) ?>"><?= e($l['email'] ?? ('#' . $l['user_id'])) ?></a><?php else: ?>—<?php endif; ?></td>
              <td class="small"><?= e(ACTIVITY_LABELS[$l['action']] ?? $l['action']) ?></td>
              <td class="text-break small"><?= e($l['description'] ?? '') ?></td>
              <td class="text-nowrap small"><?= e($l['ip_address'] ?? '') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= render_pager($pager) ?>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
