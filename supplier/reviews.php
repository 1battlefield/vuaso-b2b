<?php
/**
 * File: supplier/reviews.php
 * Nhà cung cấp xem đánh giá đang hiện về mình (UC-B14, BR32: điểm trung bình chỉ tính đánh giá đang hiện)
 * và câu hỏi trên nông sản của mình (?tab=questions, UC-C11): câu hỏi chưa trả lời lên đầu, trả lời ở trang nông sản.
 * Chỉ dữ liệu của nhà cung cấp lấy từ phiên (BR04).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_approved_supplier();
$pdo = db();
$sid = (int)$me['supplier_id'];
$tab = query('tab') === 'questions' ? 'questions' : 'reviews';
$page = max(1, (int)query('page', '1'));
$sup = db_row($pdo, 'SELECT rating_avg, rating_count FROM suppliers WHERE id = ?', [$sid]);

if ($tab === 'reviews') {
    $list = reviews_list($pdo, 'supplier', $sid, '', $page);
} else {
    $where = 'FROM comments cm JOIN products p ON p.id = cm.product_id LEFT JOIN buyers b ON b.user_id = cm.user_id
              WHERE p.supplier_id = ? AND cm.parent_id IS NULL AND cm.is_hidden = 0';
    $total = (int)db_one($pdo, "SELECT COUNT(*) $where", [$sid]);
    $pages = max(1, (int)ceil($total / ADMIN_PER_PAGE));
    $page = min($page, $pages);
    $rows = db_all($pdo, "SELECT cm.id, cm.content, cm.created_at, p.id AS product_id, p.name AS product_name, b.business_name AS author,
                                 (SELECT COUNT(*) FROM comments r WHERE r.parent_id = cm.id AND r.is_hidden = 0) AS replies
                          $where ORDER BY replies = 0 DESC, cm.id DESC LIMIT " . ADMIN_PER_PAGE . ' OFFSET ' . (($page - 1) * ADMIN_PER_PAGE), [$sid]);
    $list = ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
}
$pager = pager_links($list['page'], $list['pages'], static fn(int $n): string => url('supplier/reviews.php', ($tab === 'questions' ? ['tab' => 'questions'] : []) + ($n > 1 ? ['page' => $n] : [])));

$page_title = 'Đánh giá và hỏi đáp';
$page_layout = 'app';
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Đánh giá và hỏi đáp</h1>
    <p class="mb-0">Điểm hiện tại: <strong><?= e(rating_text((float)$sup['rating_avg'], (int)$sup['rating_count'])) ?></strong>.
      Điểm là trung bình số sao các đánh giá đang hiển thị, làm tròn 1 chữ số (BR32).</p>
  </div>
  <ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link<?= $tab === 'reviews' ? ' active' : '' ?>" href="<?= e(url('supplier/reviews.php')) ?>">Đánh giá</a></li>
    <li class="nav-item"><a class="nav-link<?= $tab === 'questions' ? ' active' : '' ?>" href="<?= e(url('supplier/reviews.php', ['tab' => 'questions'])) ?>">Câu hỏi về nông sản</a></li>
  </ul>
  <?php if ($list['rows'] === []): ?>
    <?= $tab === 'reviews' ? render_empty('Chưa có đánh giá', 'Buyer đánh giá sau khi đơn hoàn thành.') : render_empty('Chưa có câu hỏi', 'Câu hỏi của Buyer trên nông sản của bạn sẽ hiện ở đây.') ?>
  <?php elseif ($tab === 'reviews'): ?>
    <ol class="review-list list-unstyled">
      <?php foreach ($list['rows'] as $r): ?>
        <li class="review panel mb-2">
          <p class="mb-1"><span class="stars" aria-hidden="true"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></span>
            <span class="visually-hidden"><?= (int)$r['rating'] ?> trên 5 sao</span>
            · <?= e($r['buyer_name']) ?> · <a href="<?= e(url('supplier/orders.php', ['id' => (int)$r['order_id']])) ?>"><?= e($r['order_code']) ?></a>
            · <?= e(date_vn((string)$r['created_at'])) ?></p>
          <?php if ($r['comment'] !== null): ?><p class="mb-0"><?= nl2br(e($r['comment'])) ?></p><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>
  <?php else: ?>
    <ul class="list-unstyled">
      <?php foreach ($list['rows'] as $q): ?>
        <li class="panel mb-2">
          <p class="small mb-1"><strong><?= e($q['author'] ?? '') ?></strong> hỏi về <a href="<?= e(url('marketplace/product.php', ['id' => (int)$q['product_id']])) ?>#hoi-dap"><?= e($q['product_name']) ?></a>
            · <?= e(date_vn((string)$q['created_at'], true)) ?>
            <?= (int)$q['replies'] === 0 ? '<span class="badge text-bg-warning">Chưa trả lời</span>' : '<span class="badge text-bg-light">Đã trả lời</span>' ?></p>
          <p class="mb-0"><?= nl2br(e($q['content'])) ?></p>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <?= render_pager($pager) ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
