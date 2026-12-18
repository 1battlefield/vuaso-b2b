<?php
/**
 * File: admin/reviews.php
 * UC-A12 quản lý đánh giá (?tab=review, mặc định): ẩn / hiện lại kèm lý do; điểm trung bình nhà cung cấp tính lại trong cùng transaction (BR32).
 * UC-A11 quản lý bình luận (?tab=comment): ẩn / hiện lại / xóa hẳn kèm lý do (BR33). Mọi thao tác ghi nhật ký.
 * ?hidden=1 chỉ mục đang ẩn; ?q= tìm trong bình luận (nội dung, nông sản, email người viết).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_ADMIN);
$pdo = db();
$uid = (int)$me['id'];
$tab = query('tab') === 'comment' ? 'comment' : 'review';
$hidden = query('hidden') === '1';
$q = clean_text(query('q'));
$back = array_filter(['tab' => $tab === 'comment' ? 'comment' : '', 'hidden' => $hidden ? '1' : '', 'q' => $q], static fn($v): bool => $v !== '');

if (is_post()) {
    csrf_verify();
    $action = input('action');
    try {
        if (input('type') === 'comment') {
            admin_comment_action($pdo, $uid, (int)input('id'), $action, input_raw('reason'));
            flash('success', ['hide' => 'Đã ẩn bình luận.', 'unhide' => 'Đã hiện lại bình luận.', 'delete' => 'Đã xóa bình luận.'][$action]);
        } elseif (in_array($action, ['hide', 'unhide'], true)) {
            admin_review_set_hidden($pdo, $uid, (int)input('id'), $action === 'hide', input_raw('reason'));
            flash('success', $action === 'hide' ? 'Đã ẩn đánh giá; điểm nhà cung cấp đã tính lại.' : 'Đã hiện lại đánh giá; điểm nhà cung cấp đã tính lại.');
        } else {
            throw new BizError('Thao tác không hợp lệ.');
        }
    } catch (BizError $e) {
        flash('danger', $e->getMessage());
    }
    redirect('admin/reviews.php', $back);
}

$page = max(1, (int)query('page', '1'));
$list = $tab === 'comment' ? admin_comments($pdo, $hidden ? 'hidden' : '', $q, $page) : reviews_list($pdo, 'admin', 0, $hidden ? 'hidden' : '', $page);
$pager = pager_links($list['page'], $list['pages'], static fn(int $n): string => url('admin/reviews.php', $back + ($n > 1 ? ['page' => $n] : [])));

$page_title = $tab === 'comment' ? 'Quản lý bình luận' : 'Quản lý đánh giá';
$page_layout = 'app';
$page_scripts = ['js/order.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1><?= e($page_title) ?></h1>
    <p class="mb-0"><?= $tab === 'comment' ? 'Ẩn hoặc xóa câu hỏi, câu trả lời không phù hợp trên nông sản. Xóa câu hỏi thì xóa cả các câu trả lời.'
      : 'Ẩn đánh giá vi phạm; đánh giá bị ẩn không tính vào điểm trung bình của nhà cung cấp.' ?> Mọi thao tác cần lý do và được ghi nhật ký.</p>
  </div>
  <ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link<?= $tab === 'review' ? ' active' : '' ?>" href="<?= e(url('admin/reviews.php')) ?>">Đánh giá</a></li>
    <li class="nav-item"><a class="nav-link<?= $tab === 'comment' ? ' active' : '' ?>" href="<?= e(url('admin/reviews.php', ['tab' => 'comment'])) ?>">Bình luận</a></li>
  </ul>
  <form class="row g-2 mb-3" method="get">
    <?php if ($tab === 'comment'): ?><input type="hidden" name="tab" value="comment">
      <div class="col-sm-6 col-lg-4"><label class="visually-hidden" for="q">Tìm</label><input class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Nội dung, nông sản, email"></div>
    <?php endif; ?>
    <div class="col-auto form-check ms-2 align-self-center"><input class="form-check-input" type="checkbox" id="hidden" name="hidden" value="1"<?= $hidden ? ' checked' : '' ?>><label class="form-check-label" for="hidden">Chỉ mục đang ẩn</label></div>
    <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Lọc</button></div>
  </form>

  <?php if ($list['rows'] === []): ?>
    <?= render_empty('Không có mục nào', 'Thử bỏ bộ lọc.') ?>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle">
        <?php if ($tab === 'review'): ?>
          <thead><tr><th>Đánh giá</th><th>Đơn</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
          <tbody>
          <?php foreach ($list['rows'] as $r): $isHidden = (int)$r['is_hidden'] === 1; ?>
            <tr>
              <td class="text-break cell-wide"><span class="stars" aria-hidden="true"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></span>
                <span class="visually-hidden"><?= (int)$r['rating'] ?> trên 5 sao</span>
                <div class="small"><?= $r['comment'] !== null ? nl2br(e($r['comment'])) : '<span class="text-body-secondary">Không có nhận xét</span>' ?></div></td>
              <td class="small"><a href="<?= e(url('admin/orders.php', ['id' => (int)$r['order_id']])) ?>"><?= e($r['order_code']) ?></a><br><?= e($r['buyer_name']) ?> → <?= e($r['supplier_name']) ?><br><?= e(date_vn((string)$r['created_at'])) ?></td>
              <td><?= $isHidden ? '<span class="badge text-bg-secondary">Đã ẩn</span><div class="small">' . e((string)$r['hidden_reason']) . '</div>' : '<span class="badge text-bg-success">Đang hiện</span>' ?></td>
              <td>
                <form class="admin-reason-form" method="post"<?= $isHidden ? '' : ' data-confirm="Ẩn đánh giá đơn ' . e($r['order_code']) . '?"' ?>><?= csrf_field() ?>
                  <input type="hidden" name="type" value="review"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <input type="hidden" name="action" value="<?= $isHidden ? 'unhide' : 'hide' ?>">
                  <label class="visually-hidden" for="reason<?= (int)$r['id'] ?>">Lý do</label>
                  <div class="input-group input-group-sm">
                    <input class="form-control" id="reason<?= (int)$r['id'] ?>" name="reason" maxlength="255" required placeholder="<?= $isHidden ? 'Lý do hiện lại' : 'Lý do ẩn' ?>">
                    <button class="btn <?= $isHidden ? 'btn-outline-success' : 'btn-outline-danger' ?>" type="submit" data-once><?= $isHidden ? 'Hiện lại' : 'Ẩn' ?></button>
                  </div>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        <?php else: ?>
          <thead><tr><th>Bình luận</th><th>Người viết</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
          <tbody>
          <?php foreach ($list['rows'] as $c): $isHidden = (int)$c['is_hidden'] === 1; ?>
            <tr>
              <td class="text-break cell-wide"><div class="small text-body-secondary"><?= $c['parent_id'] === null ? 'Câu hỏi' : 'Trả lời' ?> ·
                <a href="<?= e(url('marketplace/product.php', ['id' => (int)$c['product_id']])) ?>#hoi-dap"><?= e($c['product_name']) ?></a></div><?= nl2br(e($c['content'])) ?></td>
              <td class="small"><?= e($c['author'] ?? '') ?><br><?= e($c['email']) ?><br><?= e(date_vn((string)$c['created_at'], true)) ?></td>
              <td><?= $isHidden ? '<span class="badge text-bg-secondary">Đã ẩn</span>' : '<span class="badge text-bg-success">Đang hiện</span>' ?></td>
              <td>
                <form class="admin-reason-form" method="post" data-confirm="Thực hiện thao tác đã chọn với bình luận này?"><?= csrf_field() ?>
                  <input type="hidden" name="type" value="comment"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                  <label class="visually-hidden" for="creason<?= (int)$c['id'] ?>">Lý do</label>
                  <input class="form-control form-control-sm mb-1" id="creason<?= (int)$c['id'] ?>" name="reason" maxlength="255" required placeholder="Lý do">
                  <div class="d-flex flex-wrap gap-1">
                    <button class="btn btn-sm <?= $isHidden ? 'btn-outline-success' : 'btn-outline-warning' ?>" type="submit" name="action" value="<?= $isHidden ? 'unhide' : 'hide' ?>"><?= $isHidden ? 'Hiện lại' : 'Ẩn' ?></button>
                    <button class="btn btn-sm btn-outline-danger" type="submit" name="action" value="delete">Xóa hẳn</button>
                  </div>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        <?php endif; ?>
      </table>
    </div>
    <?= render_pager($pager) ?>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
