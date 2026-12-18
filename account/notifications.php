<?php
/**
 * File: account/notifications.php
 * UC-C10 Xem thông báo (cả 3 vai trò). Chỉ thông báo của người đang đăng nhập (BR04).
 * - GET: danh sách có phân trang (?unread=1 chỉ chưa đọc).
 * - GET ?format=json: số chưa đọc và 8 thông báo mới nhất cho chuông ở header (assets/js/notify.js hỏi mỗi 30 giây khi tab đang mở).
 *   Hết phiên: 401 JSON. Không ghi dữ liệu.
 * - POST action=open&id=: đánh dấu đã đọc rồi chuyển tới đường dẫn của thông báo; đường dẫn chỉ nhận trang nội bộ (safe_next).
 * - POST action=read_all: đánh dấu tất cả đã đọc. AJAX (X-Requested-With) trả JSON, token ở header X-CSRF-Token.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
if ($ajax || query('format') === 'json') {
    $viewer = auth_user();
    if ($viewer === null) {
        json_response(['ok' => false, 'message' => 'Phiên đăng nhập đã hết.', 'login' => url('auth/login.php')], 401);
    }
} else {
    $viewer = require_login();
}
$uid = (int)$viewer['id'];
$pdo = db();

if (is_post()) {
    if ($ajax && !csrf_valid()) {
        json_response(['ok' => false, 'message' => 'Phiên làm việc đã đổi, vui lòng tải lại trang.'], 403);
    }
    if (!$ajax) {
        csrf_verify();
    }
    try {
        $action = input('action');
        if ($action === 'read_all') {
            notif_mark_read($pdo, $uid, null);
            $ajax ? json_response(['ok' => true, 'unread' => 0]) : flash('success', 'Đã đánh dấu tất cả là đã đọc.');
            redirect('account/notifications.php');
        }
        if ($action === 'open') {
            $n = notif_mark_read($pdo, $uid, (int)input('id'));
            $ajax ? json_response(['ok' => true, 'unread' => notif_unread($pdo, $uid), 'url' => url(notif_target($n['link']))]) : redirect(notif_target($n['link']));
        }
        throw new BizError('Thao tác không hợp lệ.');
    } catch (BizError $e) {
        $ajax ? json_response(['ok' => false, 'message' => $e->getMessage()], 404) : flash('danger', $e->getMessage());
        redirect('account/notifications.php');
    }
}

if (query('format') === 'json') {
    $latest = notif_list($pdo, $uid, 1)['rows'];
    json_response(['ok' => true, 'unread' => notif_unread($pdo, $uid), 'messages' => message_unread($pdo, $uid),
        'items' => array_map(static fn(array $n): array => ['id' => (int)$n['id'], 'title' => (string)$n['title'], 'content' => (string)($n['content'] ?? ''),
            'time' => date_vn((string)$n['created_at'], true), 'read' => (int)$n['is_read'] === 1], array_slice($latest, 0, 8))]);
}

$unreadOnly = query('unread') === '1';
$list = notif_list($pdo, $uid, max(1, (int)query('page', '1')), $unreadOnly);
$unread = notif_unread($pdo, $uid);
$pager = pager_links($list['page'], $list['pages'], static fn(int $p): string => url('account/notifications.php', ($unreadOnly ? ['unread' => '1'] : []) + ($p > 1 ? ['page' => $p] : [])));

$page_title = 'Thông báo';
$page_layout = 'app';
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-2">
    <div>
      <h1>Thông báo</h1>
      <p class="mb-0"><?= e(number_vn($unread)) ?> chưa đọc. Bấm một thông báo để mở trang liên quan.</p>
    </div>
    <?php if ($unread > 0): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all">
        <button class="btn btn-outline-secondary btn-sm" type="submit">Đánh dấu tất cả đã đọc</button></form>
    <?php endif; ?>
  </div>
  <ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link<?= $unreadOnly ? '' : ' active' ?>" href="<?= e(url('account/notifications.php')) ?>">Tất cả</a></li>
    <li class="nav-item"><a class="nav-link<?= $unreadOnly ? ' active' : '' ?>" href="<?= e(url('account/notifications.php', ['unread' => '1'])) ?>">Chưa đọc</a></li>
  </ul>
  <?php if ($list['rows'] === []): ?>
    <?= render_empty('Không có thông báo', $unreadOnly ? 'Bạn đã đọc hết thông báo.' : 'Thông báo về đơn hàng, báo giá, hồ sơ… sẽ hiện ở đây.') ?>
  <?php else: ?>
    <ul class="list-unstyled notif-list">
      <?php foreach ($list['rows'] as $n): ?>
        <li class="notif-item<?= (int)$n['is_read'] === 0 ? ' is-unread' : '' ?>">
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="open"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
            <button class="notif-open" type="submit">
              <span class="notif-title"><?= (int)$n['is_read'] === 0 ? '<span class="visually-hidden">Chưa đọc: </span>' : '' ?><?= e($n['title']) ?></span>
              <?php if ($n['content'] !== null && $n['content'] !== ''): ?><span class="notif-content"><?= e($n['content']) ?></span><?php endif; ?>
              <span class="notif-time"><?= e(date_vn((string)$n['created_at'], true)) ?></span>
            </button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
    <?= render_pager($pager) ?>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
