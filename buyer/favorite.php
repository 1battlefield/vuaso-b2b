<?php
/**
 * File: buyer/favorite.php
 * UC-B03: lưu hoặc bỏ lưu một nông sản, nhà cung cấp. Chỉ nhận POST với action=save|remove (không có "toggle":
 * bấm hai lần, mạng chậm hay gửi lặp vẫn cho đúng kết quả), type=product|supplier, id.
 *
 * - AJAX (header X-Requested-With, token CSRF ở header X-CSRF-Token từ meta csrf-token): trả JSON.
 *   Hết phiên đăng nhập: 401 kèm đường dẫn đăng nhập để JavaScript chuyển trang.
 * - Form thường (tắt JavaScript, token ở ô _csrf): chuyển về trang cũ theo tham số return. return chỉ nhận đường
 *   dẫn nội bộ qua safe_next() (không scheme, không // hay \\), để không bị lợi dụng chuyển hướng ra ngoài.
 * GET không đổi dữ liệu (405).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
$back = safe_next(input('return')) ?? 'buyer/favorites.php';

if (!is_post()) {
    header('Allow: POST');
    $ajax ? json_response(['ok' => false, 'message' => 'Chỉ nhận POST.'], 405) : abort(405);
}
if ($ajax) {
    // Kiểm tra đăng nhập trước CSRF: phiên hết hạn thì token cũng mất, người dùng cần được đưa về trang đăng nhập
    $viewer = auth_user();
    if ($viewer === null) {
        json_response(['ok' => false, 'message' => 'Phiên đăng nhập đã hết, vui lòng đăng nhập lại.',
                       'login' => url('auth/login.php', ['next' => $back])], 401);
    }
    if ($viewer['role'] !== ROLE_BUYER) {
        json_response(['ok' => false, 'message' => 'Chức năng này dành cho Doanh nghiệp thu mua.'], 403);
    }
    if (!csrf_valid()) {
        json_response(['ok' => false, 'message' => 'Phiên làm việc đã đổi, vui lòng tải lại trang.'], 403);   // như abort(419): Apache không nhận mã 419
    }
} else {
    $viewer = require_role(ROLE_BUYER);
    csrf_verify();
}

$pdo = db();
$action = input('action');
$type = input('type');
$id = (int)input('id');
try {
    if ($action === 'save') {
        buyer_favorite_save($pdo, (int)$viewer['id'], $type, $id);
        $saved = true;
        $msg = 'Đã lưu vào danh sách yêu thích.';
    } elseif ($action === 'remove') {
        buyer_favorite_remove($pdo, (int)$viewer['id'], $type, $id);
        $saved = false;
        $msg = 'Đã bỏ lưu.';
    } else {
        throw new BizError('Thao tác không hợp lệ.');
    }
} catch (BizError $e) {
    if ($ajax) {
        json_response(['ok' => false, 'message' => $e->getMessage()], 422);
    }
    flash('danger', $e->getMessage());
    redirect($back);
}
if ($ajax) {
    json_response(['ok' => true, 'saved' => $saved, 'message' => $msg]);
}
flash('success', $msg);
redirect($back);
