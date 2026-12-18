<?php
/**
 * File: buyer/reviews.php
 * UC-B14: lịch sử đánh giá Buyer đã viết, và các đơn hoàn thành chưa đánh giá (bấm để mở trang đơn và đánh giá).
 * Chỉ đơn của Buyer lấy từ phiên (BR04).
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_BUYER);
$pdo = db();
$bid = (int)$me['buyer_id'];
$list = reviews_list($pdo, 'buyer', $bid, '', max(1, (int)query('page', '1')));
$pager = pager_links($list['page'], $list['pages'], static fn(int $n): string => url('buyer/reviews.php', $n > 1 ? ['page' => $n] : []));
$todo = db_all($pdo, 'SELECT o.id, o.code, o.completed_at, s.business_name FROM orders o JOIN suppliers s ON s.id = o.supplier_id
                      LEFT JOIN reviews r ON r.order_id = o.id WHERE o.buyer_id = ? AND o.status = ? AND r.id IS NULL
                      ORDER BY o.completed_at DESC LIMIT 20', [$bid, 'completed']);

$page_title = 'Đánh giá đã viết';
$page_layout = 'app';
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Đánh giá nhà cung cấp</h1>
    <p class="mb-0">Mỗi đơn hoàn thành được đánh giá một lần (BR31).</p>
  </div>
  <?php if ($todo !== []): ?>
    <section class="panel mb-4" aria-labelledby="todoTitle">
      <h2 class="panel-title" id="todoTitle">Đơn chờ đánh giá</h2>
      <ul class="mb-0">
        <?php foreach ($todo as $o): ?>
          <li><a href="<?= e(url('buyer/orders.php', ['id' => (int)$o['id']])) ?>#danh-gia"><?= e($o['code']) ?></a> · <?= e($o['business_name']) ?>
            · hoàn thành <?= e(date_vn((string)$o['completed_at'])) ?></li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>
  <?php if ($list['rows'] === []): ?>
    <?= render_empty('Chưa có đánh giá', 'Đánh giá ở trang đơn hàng sau khi đơn hoàn thành.') ?>
  <?php else: ?>
    <ol class="review-list list-unstyled">
      <?php foreach ($list['rows'] as $r): ?>
        <li class="review panel mb-2">
          <p class="mb-1"><span class="stars" aria-hidden="true"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></span>
            <span class="visually-hidden"><?= (int)$r['rating'] ?> trên 5 sao</span>
            · <a href="<?= e(url('suppliers/view.php', ['slug' => $r['supplier_slug']])) ?>"><?= e($r['supplier_name']) ?></a>
            · <a href="<?= e(url('buyer/orders.php', ['id' => (int)$r['order_id']])) ?>"><?= e($r['order_code']) ?></a> · <?= e(date_vn((string)$r['created_at'])) ?>
            <?php if ((int)$r['is_hidden'] === 1): ?><span class="badge text-bg-secondary">Đã bị ẩn</span><?php endif; ?></p>
          <?php if ($r['comment'] !== null): ?><p class="mb-0"><?= nl2br(e($r['comment'])) ?></p><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>
    <?= render_pager($pager) ?>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
