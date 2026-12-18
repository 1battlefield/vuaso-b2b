<?php
/**
 * File: account/messages.php
 * UC-C12 Nhắn tin theo cặp Buyer – Supplier. Chỉ hai người trong cặp đọc được: ?with=<user id> của người không nằm trong một cặp
 * hợp lệ với người đang đăng nhập trả 404 (message_peer()).
 * - GET: danh sách hội thoại; ?with=: hội thoại (50 tin gần nhất).
 * - GET ?with=&after=<id>&format=json: tin có id lớn hơn tin cuối đang hiện (assets/js/messages.js hỏi mỗi 5 giây khi tab đang mở). Không ghi.
 * - POST action=send (AJAX hoặc form thường), action=read&up_to=<id> (AJAX, đánh dấu đã đọc tin người kia gửi).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
$json = $ajax || query('format') === 'json';
if ($json) {
    $viewer = auth_user();
    if ($viewer === null) {
        json_response(['ok' => false, 'message' => 'Phiên đăng nhập đã hết.', 'login' => url('auth/login.php')], 401);
    }
    if (!in_array($viewer['role'], [ROLE_BUYER, ROLE_SUPPLIER], true)) {
        json_response(['ok' => false, 'message' => 'Chức năng dành cho Buyer và nhà cung cấp.'], 403);
    }
} else {
    $viewer = require_role(ROLE_BUYER, ROLE_SUPPLIER);
}
$pdo = db();
$uid = (int)$viewer['id'];
$me = db_row($pdo, 'SELECT u.id, u.status, r.code AS role, b.id AS buyer_id, s.id AS supplier_id, s.approval_status
                    FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN buyers b ON b.user_id = u.id LEFT JOIN suppliers s ON s.user_id = u.id WHERE u.id = ?', [$uid]);

$withId = (int)(get_int($_GET['with'] ?? ($_POST['with'] ?? null), 4294967295) ?? 0);
$peer = $withId > 0 ? message_peer($pdo, $me, $withId) : null;
if ($withId > 0 && $peer === null) {
    $json ? json_response(['ok' => false, 'message' => 'Không tìm thấy hội thoại.'], 404) : abort(404, 'Không tìm thấy hội thoại.');
}
$item = static fn(array $m): array => ['id' => (int)$m['id'], 'mine' => (int)$m['sender_id'] === $uid, 'content' => (string)$m['content'],
    'time' => date_vn((string)$m['created_at'], true)];

if (is_post()) {
    if ($ajax && !csrf_valid()) {
        json_response(['ok' => false, 'message' => 'Phiên làm việc đã đổi, vui lòng tải lại trang.'], 403);
    }
    if (!$ajax) {
        csrf_verify();
    }
    try {
        if ($peer === null) {
            throw new BizError('Không tìm thấy hội thoại.');
        }
        $action = input('action');
        if ($action === 'read') {
            $n = message_mark_read($pdo, $uid, $withId, (int)input('up_to'));
            json_response(['ok' => true, 'marked' => $n, 'unread' => message_unread($pdo, $uid)]);
        }
        if ($action !== 'send') {
            throw new BizError('Thao tác không hợp lệ.');
        }
        $newId = message_send($pdo, $uid, $withId, input_raw('content'));
        message_mark_read($pdo, $uid, $withId, $newId);   // đã trả lời thì coi như đã đọc các tin trước
        if ($ajax) {
            json_response(['ok' => true, 'id' => $newId]);
        }
    } catch (BizError $e) {
        if ($ajax) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
        flash('danger', $e->getMessage());
        $_SESSION['message_draft'] = [$withId, str_limit(input_raw('content'), MESSAGE_MAX + 10)];
    }
    redirect('account/messages.php', ['with' => $withId]);
}

if ($peer !== null && query('format') === 'json') {
    $after = max(0, (int)query('after'));
    json_response(['ok' => true, 'items' => array_map($item, message_thread($pdo, $uid, $withId, $after)), 'can_send' => $peer['can_send']]);
}

$conversations = message_conversations($pdo, $uid);
if ($peer !== null) {
    $thread = message_thread($pdo, $uid, $withId);
    $draft = ($_SESSION['message_draft'][0] ?? 0) === $withId ? (string)$_SESSION['message_draft'][1] : '';
    unset($_SESSION['message_draft']);
    $lastId = $thread !== [] ? (int)end($thread)['id'] : 0;
    $page_title = 'Nhắn tin với ' . $peer['name'];
} else {
    $page_title = 'Tin nhắn';
}
$page_layout = 'app';
$page_scripts = ['js/messages.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1><?= $peer !== null ? 'Nhắn tin với ' . e($peer['name']) : 'Tin nhắn' ?></h1>
    <p class="mb-0">Trao đổi riêng giữa doanh nghiệp thu mua và nhà cung cấp; chỉ hai bên đọc được.
      <?php if ($me['role'] === ROLE_BUYER): ?>Bắt đầu hội thoại từ nút "Nhắn tin" ở hồ sơ nhà cung cấp hoặc trang đơn hàng.<?php else: ?>Bạn nhắn được Buyer đã có đơn hoặc RFQ với mình.<?php endif; ?></p>
  </div>
  <div class="row g-4">
    <div class="col-lg-4<?= $peer !== null ? ' d-none d-lg-block' : '' ?>">
      <section class="panel" aria-labelledby="convTitle">
        <h2 class="panel-title" id="convTitle">Hội thoại</h2>
        <?php if ($conversations === []): ?>
          <p class="small text-body-secondary mb-0">Chưa có hội thoại nào.</p>
        <?php else: ?>
          <ul class="list-unstyled conv-list mb-0">
            <?php foreach ($conversations as $c): ?>
              <li><a class="conv-item<?= (int)$c['peer_id'] === $withId ? ' active' : '' ?>" href="<?= e(url('account/messages.php', ['with' => (int)$c['peer_id']])) ?>">
                <span class="conv-name"><?= e($c['name'] ?? '') ?><?php if ((int)$c['unread'] > 0): ?> <span class="badge rounded-pill text-bg-danger"><?= (int)$c['unread'] ?><span class="visually-hidden"> tin chưa đọc</span></span><?php endif; ?></span>
                <span class="conv-last"><?= e(str_limit((string)$c['last_content'], 70)) ?></span>
                <span class="conv-time"><?= e(date_vn((string)$c['last_at'], true)) ?></span></a></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>
    </div>
    <?php if ($peer !== null): ?>
      <div class="col-lg-8">
        <p class="d-lg-none"><a href="<?= e(url('account/messages.php')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Mọi hội thoại</a></p>
        <section class="panel chat" aria-label="Hội thoại với <?= e($peer['name']) ?>"
                 data-thread="<?= e(url('account/messages.php')) ?>" data-with="<?= (int)$withId ?>" data-last="<?= (int)$lastId ?>">
          <ol class="chat-log list-unstyled" data-chat-log aria-live="polite">
            <?php if ($thread === []): ?><li class="chat-empty small text-body-secondary" data-chat-empty>Chưa có tin nhắn. Gửi lời chào đầu tiên.</li><?php endif; ?>
            <?php foreach ($thread as $m): $mine = (int)$m['sender_id'] === $uid; ?>
              <li class="chat-msg<?= $mine ? ' is-mine' : '' ?>" data-id="<?= (int)$m['id'] ?>">
                <span class="visually-hidden"><?= $mine ? 'Bạn' : e($peer['name']) ?>:</span>
                <div class="chat-bubble"><?= nl2br(e($m['content'])) ?></div>
                <time class="chat-time"><?= e(date_vn((string)$m['created_at'], true)) ?></time>
              </li>
            <?php endforeach; ?>
          </ol>
          <?php if ($peer['can_send'] && ($me['role'] !== ROLE_SUPPLIER || $me['approval_status'] === 'approved')): ?>
            <form method="post" class="chat-form" data-chat-form novalidate><?= csrf_field() ?>
              <input type="hidden" name="action" value="send"><input type="hidden" name="with" value="<?= (int)$withId ?>">
              <label class="visually-hidden" for="content">Nội dung tin nhắn</label>
              <textarea class="form-control" id="content" name="content" rows="2" maxlength="<?= MESSAGE_MAX ?>" required placeholder="Nhập tin nhắn…"><?= e($draft) ?></textarea>
              <div class="d-flex justify-content-between align-items-center mt-2 gap-2">
                <span class="small text-danger" role="status" data-chat-error></span>
                <button class="btn btn-primary" type="submit">Gửi</button>
              </div>
            </form>
          <?php else: ?>
            <p class="small text-body-secondary mb-0">Tài khoản bên kia đang bị khóa hoặc chưa được duyệt nên chưa gửi được tin nhắn mới.</p>
          <?php endif; ?>
        </section>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
