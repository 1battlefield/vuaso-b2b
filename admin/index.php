<?php
/**
 * File: admin/index.php
 * Trang quản trị (chỉ Admin). Giai đoạn 3 có phần tổng quan đọc thẳng từ database: số tài khoản
 * theo vai trò, hồ sơ nhà cung cấp chờ duyệt, nhật ký hoạt động gần đây và các cảnh báo bảo mật
 * khi chạy trên hosting (còn thư mục install/, Admin còn dùng email mặc định đã công bố, website đứng sau
 * proxy chưa khai báo nên mọi người dùng bị ghi chung một IP).
 * Các chức năng quản trị (duyệt Supplier, khóa tài khoản...) ở Giai đoạn 9.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_ADMIN);
$pdo = db();

$roles = [];
foreach (db_all(
    $pdo,
    "SELECT r.code, COUNT(u.id) AS total, COALESCE(SUM(u.status = 'locked'), 0) AS locked
     FROM roles r LEFT JOIN users u ON u.role_id = r.id
     GROUP BY r.id, r.code"
) as $row) {
    $roles[$row['code']] = ['total' => (int)$row['total'], 'locked' => (int)$row['locked']];
}
$approval = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach (db_all($pdo, 'SELECT approval_status, COUNT(*) AS n FROM suppliers GROUP BY approval_status') as $row) {
    $approval[$row['approval_status']] = (int)$row['n'];
}
$products      = (int)db_one($pdo, "SELECT COUNT(*) FROM products WHERE status <> 'archived'");
$ordersTotal   = (int)db_one($pdo, 'SELECT COUNT(*) FROM orders');
$ordersPending = (int)db_one($pdo, "SELECT COUNT(*) FROM orders WHERE status = 'pending'");
$rfqsOpen      = (int)db_one($pdo, "SELECT COUNT(*) FROM rfqs WHERE status = 'open' AND expires_at > NOW()");

$pendingSuppliers = db_all(
    $pdo,
    "SELECT s.business_name, s.supplier_type, s.created_at, p.name AS province, u.email
     FROM suppliers s
     JOIN users u ON u.id = s.user_id
     JOIN provinces p ON p.id = s.province_id
     WHERE s.approval_status = 'pending'
     ORDER BY s.created_at, s.id
     LIMIT 8"
);
$logs = db_all(
    $pdo,
    'SELECT l.action, l.description, l.ip_address, l.created_at, u.full_name, u.email
     FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id
     ORDER BY l.id DESC
     LIMIT 12'
);
$installLeft = is_dir(APP_ROOT . '/install');
// Email Admin mặc định đã công bố trong tài liệu: trên website công khai ai cũng biết tên đăng nhập của Admin
$publicAdminEmail = app_env() === 'production' && normalize_email((string)$me['email']) === 'admin@vuaso.vn';
$canReview   = app_page_exists('admin/suppliers.php');
$stuckOrders = count(admin_stuck_orders($pdo));
// Địa chỉ IP máy chủ đang ghi cho chính Admin; sai thì website đứng sau proxy chưa khai báo (trusted_proxies)
// 'strong': kết nối đến từ địa chỉ nội bộ hoặc Cloudflare kèm header proxy, website chắc chắn đứng sau proxy chưa khai báo.
// 'check': kết nối từ địa chỉ công khai kèm header, có thể do mạng của Admin thêm (proxy công ty, trường học), chỉ nhắc so IP.
$myIp         = client_ip();
$proxyLevel   = proxy_warning_level();
$proxyHeaders = proxy_headers_untrusted();
$remoteAddr   = ip_normalize((string)($_SERVER['REMOTE_ADDR'] ?? '')) ?? '';
$proxyHint    = trusted_proxy_hint();

$page_title  = 'Trang quản trị';
$page_layout = 'app';
$page_scripts = ['vendor/chartjs/chart.umd.min.js', 'js/charts.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Trang quản trị</h1>
    <p>Số liệu đọc trực tiếp từ cơ sở dữ liệu lúc <?= e(date('H:i d/m/Y')) ?>.</p>
  </div>

  <?php if ($installLeft): ?>
    <div class="status-callout is-danger mb-4">
      <strong>Thư mục install/ vẫn còn trên máy chủ.</strong>
      Trình cài đặt đã tự khóa sau khi cài, nhưng nên xóa thư mục này trong File Manager của hosting.
    </div>
  <?php endif; ?>
  <?php if ($proxyLevel === 'strong'): ?>
    <div class="status-callout is-danger mb-4">
      <strong>Website có vẻ đứng sau một proxy chưa khai báo.</strong>
      Máy chủ nhận kết nối từ <code><?= e($remoteAddr) ?></code>, <?= $proxyHint === 'cloudflare' ? 'một địa chỉ của Cloudflare' : 'một địa chỉ nội bộ' ?>,
      kèm header <?= e(implode(', ', $proxyHeaders)) ?>, nên đang ghi địa chỉ đó cho mọi người dùng thay vì IP thật của từng người,
      và chặn đăng nhập theo IP chặn nhầm cả người khác. Khi dòng IP ở khung Hoạt động gần đây khác IP thật của bạn: mở
      <code>config/config.local.php</code> trên hosting, bỏ hai dấu <code>//</code> ở dòng <code>// 'security' =&gt; ...</code> do trình cài đặt
      ghi sẵn; file không có dòng đó thì thêm <code>'security' =&gt; ['trusted_proxies' =&gt; ['<?= e($proxyHint) ?>']],</code> ngay trên dòng
      đóng cuối file (<code>);</code> hoặc <code>];</code>). Lưu lại, chờ vài giây rồi tải lại trang này.
    </div>
  <?php elseif ($proxyLevel === 'check'): ?>
    <div class="status-callout mb-4">
      <strong>Yêu cầu của bạn có header <?= e(implode(', ', $proxyHeaders)) ?>.</strong>
      Máy chủ nhận kết nối từ địa chỉ công khai <code><?= e($remoteAddr) ?></code>. So địa chỉ này với IP thật của bạn (xem bằng một trang
      tra IP): trùng thì header do mạng của bạn thêm (proxy công ty, trường học), không phải hosting đứng sau proxy, nên
      <strong>không cần làm gì</strong>. Chỉ khi khác thì hosting mới đặt website sau proxy: bỏ hai dấu <code>//</code> ở dòng
      <code>trusted_proxies</code> cuối <code>config/config.local.php</code> và điền <code>'<?= e($remoteAddr) ?>'</code>.
    </div>
  <?php endif; ?>
  <?php if ($publicAdminEmail): ?>
    <div class="status-callout is-danger mb-4">
      <strong>Tài khoản Admin đang dùng email admin@vuaso.vn đã công bố trong tài liệu.</strong>
      Người khác biết tên đăng nhập của Admin và có thể cố tình nhập sai mật khẩu. Đổi sang email riêng:
      mở phpMyAdmin của hosting, bảng <code>users</code>, sửa cột <code>email</code> của dòng có <code>role_id</code> = 1.
    </div>
  <?php endif; ?>

  <?php if ($stuckOrders > 0): ?>
    <div class="status-callout is-danger mb-4">
      <strong><?= e(number_vn($stuckOrders)) ?> đơn chờ xác nhận của nhà cung cấp bị khóa hoặc không còn được duyệt</strong> đang giữ chỗ tồn kho.
      <a href="<?= e(url('admin/orders.php', ['status' => 'stuck'])) ?>">Xem và xử lý</a>
    </div>
  <?php endif; ?>

  <div class="stats mb-4">
    <div class="stat">
      <div class="stat__value"><?= e(number_vn($roles['buyer']['total'] ?? 0)) ?></div>
      <div class="stat__label">Doanh nghiệp thu mua</div>
      <div class="stat__detail"><?= e(number_vn($roles['buyer']['locked'] ?? 0)) ?> tài khoản bị khóa</div>
    </div>
    <div class="stat">
      <div class="stat__value"><?= e(number_vn($roles['supplier']['total'] ?? 0)) ?></div>
      <div class="stat__label">Nhà cung cấp</div>
      <div class="stat__detail"><?= e(number_vn($approval['approved'])) ?> đã duyệt, <?= e(number_vn($approval['pending'])) ?> chờ duyệt</div>
    </div>
    <div class="stat">
      <div class="stat__value"><?= e(number_vn($products)) ?></div>
      <div class="stat__label">Nông sản đang quản lý</div>
    </div>
    <div class="stat">
      <div class="stat__value"><?= e(number_vn($ordersTotal)) ?></div>
      <div class="stat__label">Đơn hàng</div>
      <div class="stat__detail"><?= e(number_vn($ordersPending)) ?> đơn chờ xác nhận</div>
    </div>
    <div class="stat">
      <div class="stat__value"><?= e(number_vn($rfqsOpen)) ?></div>
      <div class="stat__label">RFQ đang nhận báo giá</div>
    </div>
  </div>

  <?php $statsRole = 'admin'; $statsOwner = 0; require APP_ROOT . '/includes/layout/stats-block.php'; ?>

  <div class="row g-4">
    <div class="col-xl-5">
      <section class="panel h-100" aria-labelledby="pendingTitle">
        <h2 class="panel-title" id="pendingTitle">Nhà cung cấp chờ duyệt (<?= e($approval['pending']) ?>)</h2>
        <?php if (!$pendingSuppliers): ?>
          <p class="text-body-secondary mb-0">Không có hồ sơ nào đang chờ duyệt.</p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table align-middle mb-2">
              <thead><tr><th scope="col">Nhà cung cấp</th><th scope="col">Tỉnh/thành</th><th scope="col">Ngày gửi</th></tr></thead>
              <tbody>
                <?php foreach ($pendingSuppliers as $s): ?>
                  <tr>
                    <td class="text-break"><div class="fw-semibold"><?= e($s['business_name']) ?></div><div class="small text-body-secondary"><?= e($s['email']) ?></div></td>
                    <td><?= e($s['province']) ?></td>
                    <td><?= e(date_vn($s['created_at'])) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php if ($canReview): ?>
            <a class="btn btn-outline-primary btn-sm" href="<?= e(url('admin/suppliers.php', ['status' => 'pending'])) ?>">Xem và duyệt hồ sơ</a>
          <?php else: ?>
            <p class="small text-body-secondary mb-0">Duyệt hoặc từ chối hồ sơ có ở trang quản lý nhà cung cấp (Giai đoạn 9).</p>
          <?php endif; ?>
        <?php endif; ?>
      </section>
    </div>
    <div class="col-xl-7">
      <section class="panel h-100" aria-labelledby="logTitle">
        <h2 class="panel-title" id="logTitle">Hoạt động gần đây <a class="small fw-normal" href="<?= e(url('admin/logs.php')) ?>">Xem toàn bộ nhật ký</a></h2>
        <p class="small text-body-secondary">Máy chủ đang ghi địa chỉ IP của bạn là <strong class="text-body"><?= e($myIp ?? 'không rõ') ?></strong>.
          Chỉ khi địa chỉ này khác IP thật của bạn (xem bằng một trang tra IP), website mới đang đứng sau một proxy cần khai báo ở mục
          <code>trusted_proxies</code> (xem <code>config/config.php</code>).</p>
        <?php if (!$logs): ?>
          <p class="text-body-secondary mb-0">Chưa có hoạt động nào.</p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead><tr><th scope="col">Thời gian</th><th scope="col">Người dùng</th><th scope="col">Hoạt động</th></tr></thead>
              <tbody>
                <?php foreach ($logs as $l): ?>
                  <tr>
                    <td class="text-nowrap small"><?= e(date_vn($l['created_at'], true)) ?><?php if ($l['ip_address'] !== null): ?><div class="text-body-secondary">IP <?= e($l['ip_address']) ?></div><?php endif; ?></td>
                    <td class="small text-break"><?= $l['email'] !== null ? e($l['full_name']) . '<div class="text-body-secondary">' . e($l['email']) . '</div>' : '<span class="text-body-secondary">Khách</span>' ?></td>
                    <td class="small">
                      <span class="fw-semibold"><?= e(ACTIVITY_LABELS[$l['action']] ?? $l['action']) ?></span>
                      <?php if ($l['description'] !== null): ?><div class="text-body-secondary"><?= e($l['description']) ?></div><?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
