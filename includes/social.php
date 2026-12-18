<?php
/**
 * File: includes/social.php
 *
 * Giai đoạn 10 – tương tác:
 * - UC-C10 thông báo: đếm chưa đọc, danh sách, đánh dấu đã đọc (chỉ thông báo của chính người dùng; link chỉ mở đường dẫn nội bộ).
 * - UC-C11 hỏi đáp trên nông sản (BR33): Buyer hỏi, chỉ nhà cung cấp chủ nông sản trả lời; giới hạn độ dài và tần suất.
 * - UC-C12 nhắn tin theo cặp Buyer – Supplier: chỉ hai người trong cặp đọc được.
 * - UC-B14 đánh giá đơn hoàn thành (BR31, BR32); UC-A11 ẩn / xóa bình luận; UC-A12 ẩn / hiện đánh giá.
 * Mọi hàm ghi lấy người thao tác từ id trong phiên, kiểm tra vai trò bằng database, khóa dòng trước khi đọc rồi ghi.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

const COMMENT_MAX = 1000;
const MESSAGE_MAX = 2000;
const REVIEW_COMMENT_MAX = 1000;
/** Chống gửi liên tục: [số giây tối thiểu giữa hai lần, số lần tối đa trong cửa sổ, độ dài cửa sổ (giây)] */
const COMMENT_RATE = [20, 10, 3600];
const MESSAGE_RATE = [2, 30, 300];
const NOTIFY_PER_PAGE = 20;
const MESSAGE_PAGE = 50;

/** Người dùng đang hoạt động kèm vai trò, buyer_id / supplier_id; khóa dòng users khi $lock (xếp hàng các lần gửi của cùng người) */
function social_user(PDO $pdo, int $userId, bool $lock = false): array
{
    if ($lock) {   // chỉ khóa dòng users (đầu transaction), không khóa X dòng vai trò / nhà cung cấp qua JOIN
        db_one($pdo, 'SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId]);
    }
    $u = db_row($pdo, 'SELECT u.id, u.status, r.code AS role, b.id AS buyer_id, b.business_name AS buyer_name,
                              s.id AS supplier_id, s.business_name AS supplier_name, s.approval_status
                       FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN buyers b ON b.user_id = u.id LEFT JOIN suppliers s ON s.user_id = u.id
                       WHERE u.id = ?', [$userId]);
    if ($u === null || $u['status'] !== 'active') {
        throw new BizError('Tài khoản đã bị khóa hoặc ngừng hoạt động (BR03).');
    }
    return $u;
}

/** Nội dung nhiều dòng: bỏ khoảng trắng đầu cuối, gộp quá 2 dòng trống, giới hạn ký tự */
function social_text(string $raw, int $max, string $what): string
{
    $t = trim(preg_replace("/\n{3,}/", "\n\n", str_replace(["\r\n", "\r"], "\n", $raw)) ?? '');
    $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $t) ?? '';
    if ($t === '') {
        throw new BizError("Hãy nhập $what.");
    }
    if (mb_strlen($t, 'UTF-8') > $max) {
        throw new BizError(ucfirst($what) . ' tối đa ' . number_vn($max) . ' ký tự.');
    }
    return $t;
}

/** Chống gửi liên tục, gọi sau khi đã khóa dòng users của người gửi */
function social_rate(PDO $pdo, string $sql, int $userId, array $rate, string $what): void
{
    [$gap, $max, $window] = $rate;
    $r = db_row($pdo, "SELECT COALESCE(TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()), 999999) AS since,
                              COALESCE(SUM(created_at > NOW() - INTERVAL ? SECOND), 0) AS n FROM ($sql) x", [$window, $userId]);
    if ((int)$r['since'] < $gap) {
        throw new BizError("Bạn vừa gửi $what, hãy chờ vài giây rồi gửi tiếp.");
    }
    if ((int)$r['n'] >= $max) {
        throw new BizError("Bạn đã gửi $max $what trong " . ($window >= 3600 ? ($window / 3600) . ' giờ' : ($window / 60) . ' phút') . ' qua, hãy thử lại sau.');
    }
}

// ===================================================================== UC-C10 thông báo

function notif_unread(PDO $pdo, int $userId): int
{
    return (int)db_one($pdo, 'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$userId]);
}

function notif_list(PDO $pdo, int $userId, int $page, bool $unreadOnly = false): array
{
    $where = 'user_id = ?' . ($unreadOnly ? ' AND is_read = 0' : '');
    $total = (int)db_one($pdo, "SELECT COUNT(*) FROM notifications WHERE $where", [$userId]);
    $pages = max(1, (int)ceil($total / NOTIFY_PER_PAGE));
    $page = min(max(1, $page), $pages);
    $rows = db_all($pdo, "SELECT id, type, title, content, link, is_read, created_at FROM notifications WHERE $where
                          ORDER BY id DESC LIMIT " . NOTIFY_PER_PAGE . ' OFFSET ' . (($page - 1) * NOTIFY_PER_PAGE), [$userId]);
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
}

/** Đường dẫn khi bấm thông báo: chỉ đường dẫn nội bộ dạng trang .php (safe_next), khác thì về trang thông báo */
function notif_target(?string $link): string
{
    return safe_next($link) ?? 'account/notifications.php';
}

/** Đánh dấu đã đọc một thông báo (của chính người dùng; của người khác thì báo không tìm thấy) hoặc tất cả ($id = null). */
function notif_mark_read(PDO $pdo, int $userId, ?int $id): ?array
{
    if ($id === null) {
        db_exec($pdo, 'UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0', [$userId]);
        return null;
    }
    $n = db_row($pdo, 'SELECT id, link FROM notifications WHERE id = ? AND user_id = ?', [$id, $userId]);
    if ($n === null) {
        throw new BizError('Không tìm thấy thông báo.');
    }
    db_exec($pdo, 'UPDATE notifications SET is_read = 1, read_at = COALESCE(read_at, NOW()) WHERE id = ? AND user_id = ?', [$id, $userId]);
    return $n;
}

// ===================================================================== UC-C11 hỏi đáp trên nông sản (BR33)

/**
 * Buyer đặt câu hỏi ($parentId = null) trên nông sản đang hiện công khai; nhà cung cấp chủ nông sản trả lời câu hỏi đang hiện.
 * Supplier không hỏi trên nông sản (của mình hay của người khác), Buyer không trả lời, Admin không viết (chỉ ẩn / xóa).
 * Trả id bình luận mới.
 */
function comment_post(PDO $pdo, int $userId, int $productId, string $raw, ?int $parentId = null): int
{
    $content = social_text($raw, COMMENT_MAX, $parentId === null ? 'câu hỏi' : 'câu trả lời');
    return tx($pdo, function () use ($pdo, $userId, $productId, $content, $parentId): int {
        $u = social_user($pdo, $userId, true);
        $p = db_row($pdo, 'SELECT p.id, p.name, p.supplier_id, s.user_id AS owner FROM products p JOIN suppliers s ON s.id = p.supplier_id
                           JOIN users u ON u.id = s.user_id JOIN categories c ON c.id = p.category_id LEFT JOIN categories cp ON cp.id = c.parent_id
                           WHERE p.id = ? AND ' . catalog_visible_sql(), [$productId]);
        if ($p === null) {
            throw new BizError('Nông sản không còn hiển thị công khai.');
        }
        if ($parentId === null) {
            if ($u['role'] !== ROLE_BUYER) {
                throw new BizError('Chỉ Doanh nghiệp thu mua đặt câu hỏi trên nông sản (BR33).');
            }
        } else {
            if ($u['role'] !== ROLE_SUPPLIER || (int)$u['supplier_id'] !== (int)$p['supplier_id'] || $u['approval_status'] !== 'approved') {
                throw new BizError('Chỉ nhà cung cấp của nông sản này trả lời câu hỏi (BR33).');
            }
            $q = db_row($pdo, 'SELECT id, user_id, is_hidden, parent_id FROM comments WHERE id = ? AND product_id = ? FOR UPDATE', [$parentId, $productId]);
            if ($q === null || $q['parent_id'] !== null || (int)$q['is_hidden'] === 1) {
                throw new BizError('Không tìm thấy câu hỏi để trả lời.');
            }
        }
        social_rate($pdo, 'SELECT created_at FROM comments WHERE user_id = ?', $userId, COMMENT_RATE, $parentId === null ? 'câu hỏi' : 'câu trả lời');
        $id = db_insert($pdo, 'INSERT INTO comments (product_id, user_id, parent_id, content) VALUES (?, ?, ?, ?)', [$productId, $userId, $parentId, $content]);
        $link = "marketplace/product.php?id=$productId";
        if ($parentId === null) {
            notify($pdo, (int)$p['owner'], 'comment_new', "Câu hỏi mới về {$p['name']}", str_limit($content, 200), $link);
            activity_log($pdo, $userId, 'comment.create', 'comment', $id, "Hỏi về {$p['name']}");
        } else {
            notify($pdo, (int)$q['user_id'], 'comment_reply', "Nhà cung cấp đã trả lời câu hỏi về {$p['name']}", str_limit($content, 200), $link);
            activity_log($pdo, $userId, 'comment.reply', 'comment', $id, "Trả lời câu hỏi #$parentId về {$p['name']}");
        }
        return $id;
    });
}

/** UC-A11: ẩn / hiện lại (kèm lý do, ghi nhật ký) hoặc xóa hẳn bình luận (xóa câu hỏi thì xóa cả trả lời, khóa ngoại CASCADE). */
function admin_comment_action(PDO $pdo, int $adminId, int $id, string $action, string $reasonRaw): void
{
    if (!in_array($action, ['hide', 'unhide', 'delete'], true)) {
        throw new BizError('Thao tác không hợp lệ.');
    }
    $reason = admin_reason($reasonRaw, $action === 'unhide' ? 'lý do hiện lại' : ($action === 'hide' ? 'lý do ẩn' : 'lý do xóa'));
    tx($pdo, function () use ($pdo, $adminId, $id, $action, $reason): void {
        admin_ctx($pdo, $adminId);
        $c = db_row($pdo, 'SELECT * FROM comments WHERE id = ? FOR UPDATE', [$id]);   // không khóa X dòng nông sản (deadlock với đặt hàng)
        if ($c === null) {
            throw new BizError('Không tìm thấy bình luận.');
        }
        $c['product_name'] = (string)db_one($pdo, 'SELECT name FROM products WHERE id = ?', [(int)$c['product_id']]);
        $short = str_limit((string)$c['content'], 80);
        if ($action === 'delete') {
            $n = (int)db_one($pdo, 'SELECT COUNT(*) FROM comments WHERE parent_id = ?', [$id]);
            db_exec($pdo, 'DELETE FROM comments WHERE id = ?', [$id]);
            activity_log($pdo, $adminId, 'comment.delete', 'comment', $id, "Xóa bình luận về {$c['product_name']}" . ($n > 0 ? " (kèm $n trả lời)" : '') . ": \"$short\". Lý do: $reason");
            return;
        }
        $hide = $action === 'hide';
        if ((int)$c['is_hidden'] === ($hide ? 1 : 0)) {
            throw new BizError($hide ? 'Bình luận đang bị ẩn.' : 'Bình luận đang hiển thị.');
        }
        db_exec($pdo, 'UPDATE comments SET is_hidden = ? WHERE id = ?', [$hide ? 1 : 0, $id]);
        activity_log($pdo, $adminId, $hide ? 'comment.hide' : 'comment.unhide', 'comment', $id, ($hide ? 'Ẩn' : 'Hiện lại') . " bình luận về {$c['product_name']}: \"$short\". Lý do: $reason");
    });
}

function admin_comments(PDO $pdo, string $state, string $q, int $page): array
{
    $where = ['1 = 1'];
    $params = [];
    if ($state === 'hidden') {
        $where[] = 'cm.is_hidden = 1';
    }
    if ($q !== '') {
        $where[] = "(cm.content LIKE ? ESCAPE '!' OR p.name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!')";
        $like = '%' . like_escape($q) . '%';
        array_push($params, $like, $like, $like);
    }
    $from = 'FROM comments cm JOIN products p ON p.id = cm.product_id JOIN users u ON u.id = cm.user_id JOIN roles r ON r.id = u.role_id
             LEFT JOIN buyers b ON b.user_id = u.id LEFT JOIN suppliers s ON s.user_id = u.id WHERE ' . implode(' AND ', $where);
    $total = (int)db_one($pdo, "SELECT COUNT(*) $from", $params);
    $pages = max(1, (int)ceil($total / ADMIN_PER_PAGE));
    $page = min(max(1, $page), $pages);
    $rows = db_all($pdo, "SELECT cm.*, p.name AS product_name, u.email, r.code AS role, COALESCE(b.business_name, s.business_name) AS author
                          $from ORDER BY cm.id DESC LIMIT " . ADMIN_PER_PAGE . ' OFFSET ' . (($page - 1) * ADMIN_PER_PAGE), $params);
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
}

// ===================================================================== UC-C12 nhắn tin

/**
 * Người kia trong cặp Buyer – Supplier mà $me được nhắn / được xem. Trả null nếu không phải một cặp hợp lệ (trang trả 404).
 * - Buyer nhắn được nhà cung cấp đang hiện công khai (đã duyệt, tài khoản hoạt động), hoặc nhà cung cấp đã từng nhắn với mình.
 * - Supplier nhắn được Buyer đã có đơn, RFQ mời mình / báo giá của mình, hoặc đã từng nhắn với mình (không nhắn chào hàng tới Buyer lạ).
 * Đã có tin nhắn thì hai bên luôn xem được lịch sử, kể cả khi một bên bị khóa sau đó (nhưng không gửi thêm được).
 */
function message_peer(PDO $pdo, array $me, int $peerId): ?array
{
    if ($peerId === (int)$me['id']) {
        return null;
    }
    $peer = db_row($pdo, 'SELECT u.id, u.status, r.code AS role, b.id AS buyer_id, s.id AS supplier_id, s.approval_status, s.slug,
                                 COALESCE(b.business_name, s.business_name) AS name
                          FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN buyers b ON b.user_id = u.id LEFT JOIN suppliers s ON s.user_id = u.id
                          WHERE u.id = ?', [$peerId]);
    if ($peer === null) {
        return null;
    }
    $pair = ($me['role'] === ROLE_BUYER && $peer['role'] === ROLE_SUPPLIER) || ($me['role'] === ROLE_SUPPLIER && $peer['role'] === ROLE_BUYER);
    if (!$pair) {
        return null;
    }
    $history = (int)db_one($pdo, 'SELECT COUNT(*) FROM messages WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)',
        [(int)$me['id'], $peerId, $peerId, (int)$me['id']]) > 0;
    if ($me['role'] === ROLE_BUYER) {
        $canStart = $peer['status'] === 'active' && $peer['approval_status'] === 'approved';
    } else {
        $bid = (int)$peer['buyer_id'];
        $sid = (int)$me['supplier_id'];
        $canStart = (int)db_one($pdo, 'SELECT (EXISTS (SELECT 1 FROM orders WHERE buyer_id = ? AND supplier_id = ?)
                                              OR EXISTS (SELECT 1 FROM rfqs r JOIN rfq_suppliers rs ON rs.rfq_id = r.id WHERE r.buyer_id = ? AND rs.supplier_id = ?)
                                              OR EXISTS (SELECT 1 FROM rfqs r JOIN quotations q ON q.rfq_id = r.id WHERE r.buyer_id = ? AND q.supplier_id = ?))',
            [$bid, $sid, $bid, $sid, $bid, $sid]) === 1;
    }
    if (!$history && !$canStart) {
        return null;
    }
    $peer['can_send'] = $peer['status'] === 'active' && ($peer['role'] !== ROLE_SUPPLIER || $peer['approval_status'] === 'approved');
    return $peer;
}

/** Gửi tin nhắn; trả id. Người gửi phải đang hoạt động (Supplier phải đã duyệt), cặp phải hợp lệ. */
function message_send(PDO $pdo, int $userId, int $peerId, string $raw): int
{
    $content = social_text($raw, MESSAGE_MAX, 'nội dung tin nhắn');
    return tx($pdo, function () use ($pdo, $userId, $peerId, $content): int {
        $me = social_user($pdo, $userId, true);
        if ($me['role'] === ROLE_SUPPLIER && $me['approval_status'] !== 'approved') {
            throw new BizError('Nhà cung cấp cần được duyệt trước khi nhắn tin (BR02).');
        }
        $peer = message_peer($pdo, $me, $peerId);
        if ($peer === null) {
            throw new BizError('Không tìm thấy người nhận.');
        }
        if (!$peer['can_send']) {
            throw new BizError('Tài khoản bên kia đang bị khóa hoặc chưa được duyệt, chưa gửi được tin nhắn.');
        }
        social_rate($pdo, 'SELECT created_at FROM messages WHERE sender_id = ?', $userId, MESSAGE_RATE, 'tin nhắn');
        return db_insert($pdo, 'INSERT INTO messages (sender_id, receiver_id, content) VALUES (?, ?, ?)', [$userId, $peerId, $content]);
    });
}

/** Tin nhắn của cặp: id > $afterId (tải tin mới), hoặc 50 tin gần nhất khi $afterId = 0 */
function message_thread(PDO $pdo, int $meId, int $peerId, int $afterId = 0): array
{
    $pair = '((m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?))';
    $params = [$meId, $peerId, $peerId, $meId];
    if ($afterId > 0) {
        return db_all($pdo, "SELECT m.id, m.sender_id, m.content, m.created_at, m.is_read FROM messages m WHERE $pair AND m.id > ? ORDER BY m.id LIMIT 200",
            array_merge($params, [$afterId]));
    }
    return array_reverse(db_all($pdo, "SELECT m.id, m.sender_id, m.content, m.created_at, m.is_read FROM messages m WHERE $pair ORDER BY m.id DESC LIMIT " . MESSAGE_PAGE, $params));
}

/** Đánh dấu đã đọc các tin người kia gửi cho mình, đến id $upTo */
function message_mark_read(PDO $pdo, int $meId, int $peerId, int $upTo): int
{
    return db_exec($pdo, 'UPDATE messages SET is_read = 1, read_at = NOW() WHERE receiver_id = ? AND sender_id = ? AND id <= ? AND is_read = 0', [$meId, $peerId, $upTo]);
}

/** Danh sách hội thoại: mỗi người kia một dòng, tin cuối, số tin chưa đọc */
function message_conversations(PDO $pdo, int $meId): array
{
    return db_all($pdo, 'SELECT g.peer_id, g.last_id, g.unread, m.content AS last_content, m.created_at AS last_at,
                                COALESCE(b.business_name, s.business_name) AS name, r.code AS role
                         FROM (SELECT IF(sender_id = ?, receiver_id, sender_id) AS peer_id, MAX(id) AS last_id, SUM(receiver_id = ? AND is_read = 0) AS unread
                               FROM messages WHERE sender_id = ? OR receiver_id = ? GROUP BY peer_id) g
                         JOIN messages m ON m.id = g.last_id
                         JOIN users u ON u.id = g.peer_id JOIN roles r ON r.id = u.role_id
                         LEFT JOIN buyers b ON b.user_id = u.id LEFT JOIN suppliers s ON s.user_id = u.id
                         ORDER BY g.last_id DESC', [$meId, $meId, $meId, $meId]);
}

function message_unread(PDO $pdo, int $meId): int
{
    return (int)db_one($pdo, 'SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0', [$meId]);
}

// ===================================================================== UC-B14, UC-A12 đánh giá (BR31, BR32)

/** BR32: điểm trung bình các đánh giá đang hiện, làm tròn 1 chữ số; gọi trong transaction, sau khi đã khóa dòng nhà cung cấp */
function review_recompute(PDO $pdo, int $supplierId): void
{
    db_exec($pdo, 'UPDATE suppliers s SET
                       rating_count = (SELECT COUNT(*) FROM reviews r JOIN orders o ON o.id = r.order_id WHERE o.supplier_id = s.id AND r.is_hidden = 0),
                       rating_avg = COALESCE((SELECT ROUND(AVG(r.rating), 1) FROM reviews r JOIN orders o ON o.id = r.order_id WHERE o.supplier_id = s.id AND r.is_hidden = 0), 0)
                   WHERE s.id = ?', [$supplierId]);
}

/** Buyer đánh giá đơn "Hoàn thành" của mình, mỗi đơn một lần (BR31); tính lại điểm (BR32); thông báo nhà cung cấp. */
function review_create(PDO $pdo, int $userId, int $orderId, string $ratingRaw, string $commentRaw): int
{
    if (!preg_match('/^[1-5]$/', trim($ratingRaw))) {
        throw new BizError('Hãy chọn từ 1 đến 5 sao.');
    }
    $rating = (int)$ratingRaw;
    $comment = trim(str_replace(["\r\n", "\r"], "\n", $commentRaw));
    if (mb_strlen($comment, 'UTF-8') > REVIEW_COMMENT_MAX) {
        throw new BizError('Nhận xét tối đa 1.000 ký tự (BR31).');
    }
    return tx($pdo, function () use ($pdo, $userId, $orderId, $rating, $comment): int {
        $b = buyer_ctx($pdo, $userId);
        $o = db_row($pdo, 'SELECT id, code, status, supplier_id FROM orders WHERE id = ? AND buyer_id = ? FOR UPDATE', [$orderId, (int)$b['id']]);
        if ($o === null) {
            throw new BizError('Không tìm thấy đơn hàng của bạn.');
        }
        $o['supplier_user_id'] = (int)db_one($pdo, 'SELECT user_id FROM suppliers WHERE id = ?', [(int)$o['supplier_id']]);
        if ($o['status'] !== 'completed') {
            throw new BizError('Chỉ đánh giá được đơn đã hoàn thành (BR31).');
        }
        // Đọc có khóa: buyer_ctx() đã đọc thường trước khi chờ khóa đơn, đọc thường lúc này chỉ thấy ảnh chụp cũ (lần gửi song song)
        if (db_one($pdo, 'SELECT id FROM reviews WHERE order_id = ? FOR UPDATE', [$orderId]) !== false) {
            throw new BizError("Đơn {$o['code']} đã được đánh giá; mỗi đơn chỉ đánh giá một lần (BR31).");
        }
        db_one($pdo, 'SELECT id FROM suppliers WHERE id = ? FOR UPDATE', [(int)$o['supplier_id']]);
        $id = db_insert($pdo, 'INSERT INTO reviews (order_id, rating, comment) VALUES (?, ?, ?)', [$orderId, $rating, $comment !== '' ? $comment : null]);
        review_recompute($pdo, (int)$o['supplier_id']);
        notify($pdo, (int)$o['supplier_user_id'], 'review_new', "Đánh giá mới {$rating}★ cho đơn {$o['code']}", $comment !== '' ? str_limit($comment, 200) : 'Không có nhận xét.', 'supplier/reviews.php');
        activity_log($pdo, $userId, 'review.create', 'review', $id, "Đánh giá {$rating} sao đơn {$o['code']}");
        return $id;
    });
}

/** UC-A12: ẩn / hiện lại đánh giá kèm lý do; điểm trung bình tính lại trong cùng transaction. */
function admin_review_set_hidden(PDO $pdo, int $adminId, int $id, bool $hide, string $reasonRaw): void
{
    $reason = admin_reason($reasonRaw, $hide ? 'lý do ẩn' : 'lý do hiện lại');
    tx($pdo, function () use ($pdo, $adminId, $id, $hide, $reason): void {
        admin_ctx($pdo, $adminId);
        $sid = db_one($pdo, 'SELECT o.supplier_id FROM reviews r JOIN orders o ON o.id = r.order_id WHERE r.id = ?', [$id]);
        if ($sid === false) {
            throw new BizError('Không tìm thấy đánh giá.');
        }
        db_one($pdo, 'SELECT id FROM suppliers WHERE id = ? FOR UPDATE', [(int)$sid]);   // xếp hàng các lần tính lại điểm của cùng nhà cung cấp
        $r = db_row($pdo, 'SELECT * FROM reviews WHERE id = ? FOR UPDATE', [$id]);   // không khóa X dòng đơn hàng
        $r['code'] = (string)db_one($pdo, 'SELECT code FROM orders WHERE id = ?', [(int)$r['order_id']]);
        if ((int)$r['is_hidden'] === ($hide ? 1 : 0)) {
            throw new BizError($hide ? 'Đánh giá đang bị ẩn.' : 'Đánh giá đang hiển thị.');
        }
        db_exec($pdo, 'UPDATE reviews SET is_hidden = ?, hidden_reason = ? WHERE id = ?', [$hide ? 1 : 0, $hide ? $reason : null, $id]);
        review_recompute($pdo, (int)$sid);
        activity_log($pdo, $adminId, $hide ? 'review.hide' : 'review.unhide', 'review', $id, ($hide ? 'Ẩn' : 'Hiện lại') . " đánh giá đơn {$r['code']}: $reason");
    });
}

/** Đánh giá theo bên: Buyer đã viết, Supplier nhận được (chỉ đang hiện), Admin tất cả */
function reviews_list(PDO $pdo, string $side, int $ownerId, string $state, int $page): array
{
    $where = match ($side) {
        'buyer'    => ['o.buyer_id = ?', [$ownerId]],
        'supplier' => ['o.supplier_id = ? AND r.is_hidden = 0', [$ownerId]],
        default    => ['1 = 1', []],
    };
    [$w, $params] = $where;
    if ($side === 'admin' && $state === 'hidden') {
        $w .= ' AND r.is_hidden = 1';
    }
    $from = "FROM reviews r JOIN orders o ON o.id = r.order_id JOIN buyers b ON b.id = o.buyer_id JOIN suppliers s ON s.id = o.supplier_id WHERE $w";
    $total = (int)db_one($pdo, "SELECT COUNT(*) $from", $params);
    $pages = max(1, (int)ceil($total / ADMIN_PER_PAGE));
    $page = min(max(1, $page), $pages);
    $rows = db_all($pdo, "SELECT r.*, o.code AS order_code, o.id AS order_id, o.completed_at, b.business_name AS buyer_name, s.business_name AS supplier_name, s.slug AS supplier_slug
                          $from ORDER BY r.id DESC LIMIT " . ADMIN_PER_PAGE . ' OFFSET ' . (($page - 1) * ADMIN_PER_PAGE), $params);
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
}
