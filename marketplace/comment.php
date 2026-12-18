<?php
/**
 * File: marketplace/comment.php
 * UC-C11 Hỏi đáp trên nông sản (BR33). Chỉ nhận POST có token CSRF (GET: 405).
 * product_id, content, parent_id (có khi trả lời). Quyền kiểm tra trong comment_post(): Buyer hỏi, nhà cung cấp chủ nông sản trả lời;
 * người viết lấy từ phiên. Xong thì về trang nông sản ở mục Hỏi đáp; lỗi thì giữ lại nội dung đã gõ để sửa.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

require_post();
$me = require_login();
$pid = (int)(get_int($_POST['product_id'] ?? null, 4294967295) ?? 0);
$parent = (int)(get_int($_POST['parent_id'] ?? null, 4294967295) ?? 0);
try {
    comment_post(db(), (int)$me['id'], $pid, input_raw('content'), $parent > 0 ? $parent : null);
    flash('success', $parent > 0 ? 'Đã gửi câu trả lời.' : 'Đã gửi câu hỏi. Nhà cung cấp sẽ nhận được thông báo.');
} catch (BizError $e) {
    flash('danger', $e->getMessage());
    $_SESSION['comment_draft'] = ['product_id' => $pid, 'parent_id' => $parent, 'content' => str_limit(input_raw('content'), COMMENT_MAX + 10)];
}
header('Location: ' . url('marketplace/product.php', ['id' => $pid]) . '#hoi-dap', true, 302);
exit;
