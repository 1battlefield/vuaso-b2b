<?php
/**
 * File: marketplace/product.php
 * UC-C06 Xem chi tiết nông sản «include» UC-X01 Tính đơn giá.
 * ?id=<id nông sản>[&qty=<số lượng>]. Nông sản không hiện công khai trả 404; chủ nông sản và Admin
 * vẫn mở được để xem trước, kèm dòng báo lý do.
 * Ô tính giá là form GET (chạy cả khi tắt JavaScript); có JavaScript thì gọi marketplace/price.php bằng AJAX.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$pdo = db();
$viewer = auth_user();
$id = (int)(get_int($_GET['id'] ?? null, 4294967295) ?? 0);
$p = catalog_product_for_viewer($pdo, $id, $viewer);
if ($p === null) {
    abort(404, 'Nông sản không tồn tại hoặc đã ngừng hiển thị.');
}
if ($p['public']) {
    product_count_view($pdo, $id);
}

$unit = (string)$p['unit'];
$unitLabel = unit_label($unit);
$tiers = pricing_tiers($pdo, $id);
$surplus = pricing_active_surplus($pdo, $id);
$surplusAvail = surplus_available($surplus, $p);
$upcoming = $surplus === null ? product_upcoming_surplus($pdo, $id) : null;
$poolRow = supplier_surplus_pool_row($pdo, $id);
$available = stock_position($p, $poolRow)['orderable'];
$moq = (float)$p['min_order_qty'];
$images = product_images($pdo, $id);
$comments = product_comments($pdo, $id);
// UC-C11: Buyer hỏi; nhà cung cấp chủ nông sản trả lời (BR33). Nội dung lỗi lần trước (comment.php) hiện lại để sửa.
$canAsk = $viewer !== null && $viewer['role'] === ROLE_BUYER && $p['public'];
$canReply = $viewer !== null && $viewer['role'] === ROLE_SUPPLIER && (int)($viewer['supplier_id'] ?? 0) === (int)$p['supplier_id']
    && ($viewer['approval_status'] ?? '') === 'approved' && $p['public'];
$draft = ($_SESSION['comment_draft']['product_id'] ?? 0) === $id ? $_SESSION['comment_draft'] : ['parent_id' => 0, 'content' => ''];
unset($_SESSION['comment_draft']);
$more = catalog_more_from_supplier($pdo, $p);
$basePrice = (float)$p['base_price'];
$priceNow = $surplus !== null && $surplusAvail > 0 ? min((float)$surplus['discount_price'], $basePrice) : $basePrice;

// Ô tính giá: số lượng mặc định = MOQ; người dùng gửi form thì tính theo số đã nhập
$qtyRaw = is_string($_GET['qty'] ?? null) ? trim($_GET['qty']) : '';
$qtyError = null;
$quote = null;
if ($qtyRaw !== '') {
    [$qty, $qtyError] = qty_parse($qtyRaw, $unit);
    if ($qty !== null) {
        $quote = pricing_quote_view(pricing_quote($p, $tiers, $surplus, $qty, $poolRow));
    }
} else {
    $qtyRaw = qty_raw($moq);
    $quote = pricing_quote_view(pricing_quote($p, $tiers, $surplus, $moq, $poolRow));
}

$page_title = (string)$p['name'];
$page_layout = 'site';
$page_scripts = ['js/catalog.js', 'js/order.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container product-page">
  <nav aria-label="Đường dẫn"><ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?= e(url('index.php')) ?>">Trang chủ</a></li>
    <li class="breadcrumb-item"><a href="<?= e(url('marketplace/')) ?>">Marketplace</a></li>
    <?php if ($p['parent_category_slug']): ?>
      <li class="breadcrumb-item"><a href="<?= e(url('marketplace/', ['cat' => $p['parent_category_slug']])) ?>"><?= e($p['parent_category_name']) ?></a></li>
    <?php endif; ?>
    <li class="breadcrumb-item"><a href="<?= e(url('marketplace/', ['cat' => $p['category_slug']])) ?>"><?= e($p['category_name']) ?></a></li>
  </ol></nav>

  <?php if (!$p['public']): ?>
    <div class="status-callout d-flex gap-3 mb-4" role="status">
      <i class="bi bi-eye-slash" aria-hidden="true"></i>
      <div>
        <p class="fw-semibold mb-1">Bạn đang xem trước. Khách không thấy nông sản này vì:</p>
        <ul class="mb-0"><?php foreach ($p['reasons'] as $r): ?><li><?= e($r) ?></li><?php endforeach; ?></ul>
      </div>
    </div>
  <?php endif; ?>

  <div class="product">
    <div class="product__gallery" data-gallery>
      <figure class="product__main">
        <img src="<?= e(image_src($images[0]['image_path'] ?? null)) ?>" alt="<?= e($p['name']) ?>" width="800" height="600" data-gallery-main>
        <?php if ($surplus !== null && $surplusAvail > 0): ?><span class="pcard__flag pcard__flag--surplus">Dư thừa</span><?php endif; ?>
        <?php if ($available <= 0): ?><span class="pcard__flag pcard__flag--soldout">Hết hàng</span><?php endif; ?>
      </figure>
      <?php if (count($images) > 1): ?>
        <ul class="product__thumbs" aria-label="Ảnh khác">
          <?php foreach ($images as $i => $img): $src = image_src($img['image_path']); ?>
            <li><button type="button" class="product__thumb<?= $i === 0 ? ' is-active' : '' ?>" data-gallery-thumb="<?= e($src) ?>" aria-label="Xem ảnh <?= (int)$i + 1 ?>"<?= $i === 0 ? ' aria-current="true"' : '' ?>>
              <img src="<?= e($src) ?>" alt="" width="96" height="72" loading="lazy"></button></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>

    <div class="product__info">
      <p class="pcard__cat mb-1"><?= e($p['category_name']) ?></p>
      <h1 class="product__name"><?= e($p['name']) ?></h1>
      <p class="pcard__tags">
        <?php if ($p['farming_standard'] !== 'conventional'): ?><span class="tag tag--std"><?= e(FARMING_LABELS[$p['farming_standard']]) ?></span><?php endif; ?>
        <span class="tag <?= $p['quality_grade'] === 'uneven' ? 'tag--uneven' : 'tag--plain' ?>"><?= e(QUALITY_LABELS[$p['quality_grade']]) ?></span>
        <span class="tag tag--plain"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e($p['province_name']) ?></span>
      </p>

      <div class="price-block<?= $priceNow < $basePrice ? ' price-block--surplus' : '' ?>">
        <p class="price-block__now"><strong><?= e(money($priceNow)) ?></strong><span>/<?= e($unitLabel) ?></span>
          <?php if ($priceNow < $basePrice): ?>
            <s><?= e(money($basePrice)) ?></s> <span class="pcard__off">−<?= (int)round(($basePrice - $priceNow) / $basePrice * 100) ?>%</span>
          <?php endif; ?>
        </p>
        <?php if ($surplus !== null && $surplusAvail > 0): ?>
          <p class="price-block__note">Giá dư thừa cho <?= e(qty_vn($surplusAvail, $unit)) ?> còn lại, đến <?= e(date_vn((string)$surplus['end_at'], true)) ?> (<?= e(time_left((string)$surplus['end_at'])) ?>). Phần mua vượt số dư tính theo bảng giá bên dưới.</p>
        <?php elseif ($surplus !== null): ?>
          <p class="price-block__note">Số dư của đợt giá dư thừa đang được giữ cho đơn chờ xác nhận; giá áp dụng theo bảng bên dưới.</p>
        <?php elseif ($upcoming !== null): ?>
          <p class="price-block__note">Đợt giá dư thừa <?= e(money((float)$upcoming['discount_price'])) ?>/<?= e($unitLabel) ?> mở lúc <?= e(date_vn((string)$upcoming['start_at'], true)) ?>.</p>
        <?php endif; ?>
      </div>

      <table class="tier-table">
        <caption>Giá theo số lượng (tính trên tổng số lượng của đơn)</caption>
        <thead><tr><th scope="col">Số lượng</th><th scope="col" class="text-end">Đơn giá</th></tr></thead>
        <tbody>
          <?php
          $rows = [['from' => $moq, 'price' => $basePrice]];
          foreach ($tiers as $t) {
              $rows[] = ['from' => $t['min'], 'price' => $t['price']];
          }
          foreach ($rows as $i => $row):
              $next = $rows[$i + 1]['from'] ?? null; ?>
            <tr>
              <td><?= e($next === null ? 'Từ ' . qty_vn($row['from'], $unit) : qty_vn($row['from']) . ' – dưới ' . qty_vn($next, $unit)) ?></td>
              <td class="text-end num"><?= e(money($row['price'])) ?>/<?= e($unitLabel) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <dl class="facts">
        <div><dt>Đặt tối thiểu</dt><dd><?= e(qty_vn($moq, $unit)) ?></dd></div>
        <div><dt>Có thể đặt</dt><dd><?= $available > 0 ? e(qty_vn($available, $unit)) : '<span class="text-danger fw-semibold">Hết hàng</span>' ?></dd></div>
        <div><dt>Ngày thu hoạch</dt><dd><?= $p['harvest_date'] ? e(date_vn($p['harvest_date'])) : '–' ?></dd></div>
        <div><dt>Đơn vị tính</dt><dd><?= e($unitLabel) ?></dd></div>
        <?php if ($p['quality_note']): ?><div class="facts__wide"><dt>Ghi chú chất lượng</dt><dd><?= e($p['quality_note']) ?></dd></div><?php endif; ?>
      </dl>

      <form class="calc" id="tinh-gia" action="<?= e(url('marketplace/product.php')) ?>" method="get"
            data-price-endpoint="<?= e(url('marketplace/price.php')) ?>">
        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
        <label class="form-label" for="calc-qty">Tính tiền theo số lượng</label>
        <div class="calc__row">
          <div class="input-group">
            <input class="form-control<?= $qtyError ? ' is-invalid' : '' ?>" type="text" inputmode="decimal" id="calc-qty" name="qty"
                   value="<?= e($qtyRaw) ?>" maxlength="13" aria-describedby="calc-help calc-error" autocomplete="off">
            <span class="input-group-text"><?= e($unitLabel) ?></span>
          </div>
          <button class="btn btn-outline-primary" type="submit">Tính</button>
        </div>
        <p class="form-text" id="calc-help"><?= unit_is_count($unit) ? 'Nhập số nguyên.' : 'Tối đa 2 chữ số thập phân, dùng dấu phẩy hoặc dấu chấm.' ?></p>
        <p class="calc__error" id="calc-error" role="alert"<?= $qtyError ? '' : ' hidden' ?>><?= e($qtyError ?? '') ?></p>
        <div class="calc__result" id="calc-result" aria-live="polite"<?= $quote === null ? ' hidden' : '' ?>>
          <table class="calc__lines">
            <tbody data-quote-lines>
              <?php foreach ($quote['lines'] ?? [] as $l): ?>
                <tr><td><?= e($l['label']) ?><br><small><?= e($l['qty']) ?> × <?= e($l['price']) ?></small></td><td class="text-end num"><?= e($l['total']) ?></td></tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th scope="row">Tạm tính <small data-quote-qty><?= e($quote['quantity'] ?? '') ?></small></th>
              <td class="text-end num"><strong data-quote-total><?= e($quote['total'] ?? '') ?></strong><br><small data-quote-avg>Bình quân <?= e($quote['average'] ?? '') ?></small></td></tr></tfoot>
          </table>
          <ul class="calc__issues" data-quote-issues<?= empty($quote['issues']) ? ' hidden' : '' ?>>
            <?php foreach ($quote['issues'] ?? [] as $is): ?><li><?= e($is) ?></li><?php endforeach; ?>
          </ul>
          <p class="calc__hint" data-quote-hint<?= empty($quote['hint']) ? ' hidden' : '' ?>><i class="bi bi-lightbulb" aria-hidden="true"></i> <span><?= e($quote['hint'] ?? '') ?></span></p>
          <p class="form-text mb-0">Giá được tính lại khi thêm vào giỏ và khi đặt hàng.</p>
        </div>
      </form>

      <?php if ($viewer !== null && $viewer['role'] === ROLE_BUYER && $p['public'] && $available > 0 && app_page_exists('buyer/cart.php')): ?>
        <form class="cart-add" method="post" action="<?= e(url('buyer/cart.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
          <label class="form-label" for="cart-qty">Số lượng thêm vào giỏ (<?= e(unit_label($unit)) ?>)</label>
          <div class="input-group">
            <input class="form-control" type="text" inputmode="decimal" id="cart-qty" name="quantity" value="<?= e($qtyRaw) ?>" maxlength="13" required autocomplete="off">
            <button class="btn btn-primary" type="submit" data-once><i class="bi bi-cart-plus" aria-hidden="true"></i> Thêm vào giỏ</button>
          </div>
        </form>
      <?php endif; ?>
      <div class="product__actions">
        <?= rfq_link($viewer, ['product' => (int)$p['id']], 'Yêu cầu báo giá', 'btn btn-outline-primary') ?>
        <?= $p['public'] ? favorite_button($pdo, $viewer, 'product', (int)$p['id']) : '' ?>
        <?php if ($viewer === null): ?>
          <p class="mb-0">Doanh nghiệp thu mua cần
            <a href="<?= e(url('auth/register.php', ['role' => 'buyer'])) ?>">đăng ký tài khoản</a> hoặc
            <a href="<?= e(url('auth/login.php', ['next' => current_app_path()])) ?>">đăng nhập</a> để đặt hàng.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="product-more">
    <section class="product-more__main" aria-labelledby="mo-ta">
      <h2 id="mo-ta">Mô tả</h2>
      <?php if (trim((string)$p['description']) !== ''): ?>
        <div class="prose"><?= nl2br(e((string)$p['description'])) ?></div>
      <?php else: ?>
        <p class="text-muted">Nhà cung cấp chưa viết mô tả.</p>
      <?php endif; ?>

      <h2 id="hoi-dap" class="mt-5">Hỏi đáp <span class="count"><?= count($comments) ?></span></h2>
      <?php if ($comments === []): ?>
        <p class="text-muted">Chưa có câu hỏi nào về nông sản này.</p>
      <?php else: ?>
        <ol class="qa">
          <?php foreach ($comments as $c): ?>
            <li class="qa__item">
              <p class="qa__meta"><strong><?= e($c['author']) ?></strong> <time datetime="<?= e(date('c', strtotime($c['created_at']))) ?>"><?= e(date_vn($c['created_at'], true)) ?></time></p>
              <p class="qa__text"><?= nl2br(e($c['content'])) ?></p>
              <?php foreach ($c['replies'] as $r): ?>
                <div class="qa__reply">
                  <p class="qa__meta"><strong><?= e($r['author']) ?></strong>
                    <?php if ((int)$r['is_seller'] === 1): ?><span class="tag tag--std">Người bán</span><?php endif; ?>
                    <time datetime="<?= e(date('c', strtotime($r['created_at']))) ?>"><?= e(date_vn($r['created_at'], true)) ?></time></p>
                  <p class="qa__text"><?= nl2br(e($r['content'])) ?></p>
                </div>
              <?php endforeach; ?>
              <?php if ($canReply): ?>
                <details class="qa__reply-form"<?= (int)$draft['parent_id'] === (int)$c['id'] ? ' open' : '' ?>>
                  <summary>Trả lời</summary>
                  <form method="post" action="<?= e(url('marketplace/comment.php')) ?>">
                    <?= csrf_field() ?><input type="hidden" name="product_id" value="<?= (int)$id ?>"><input type="hidden" name="parent_id" value="<?= (int)$c['id'] ?>">
                    <label class="visually-hidden" for="reply<?= (int)$c['id'] ?>">Câu trả lời</label>
                    <textarea class="form-control mb-2" id="reply<?= (int)$c['id'] ?>" name="content" rows="2" maxlength="<?= COMMENT_MAX ?>" required><?= (int)$draft['parent_id'] === (int)$c['id'] ? e($draft['content']) : '' ?></textarea>
                    <button class="btn btn-primary btn-sm" type="submit" data-once>Gửi trả lời</button>
                  </form>
                </details>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
      <?php if ($canAsk): ?>
        <form class="qa-form" method="post" action="<?= e(url('marketplace/comment.php')) ?>">
          <?= csrf_field() ?><input type="hidden" name="product_id" value="<?= (int)$id ?>">
          <label class="form-label" for="ask">Đặt câu hỏi công khai cho nhà cung cấp</label>
          <textarea class="form-control mb-2" id="ask" name="content" rows="3" maxlength="<?= COMMENT_MAX ?>" required><?= (int)$draft['parent_id'] === 0 ? e($draft['content']) : '' ?></textarea>
          <button class="btn btn-primary btn-sm" type="submit" data-once>Gửi câu hỏi</button>
          <span class="form-text ms-2">Tối đa <?= number_vn(COMMENT_MAX) ?> ký tự; câu hỏi hiện công khai. Trao đổi riêng: dùng Nhắn tin.</span>
        </form>
      <?php elseif ($viewer === null && $p['public']): ?>
        <p class="small"><a href="<?= e(url('auth/login.php', ['next' => 'marketplace/product.php?id=' . $id])) ?>">Đăng nhập</a> bằng tài khoản doanh nghiệp thu mua để đặt câu hỏi.</p>
      <?php endif; ?>
    </section>

    <aside class="product-more__side" aria-label="Nhà cung cấp">
      <div class="seller-box">
        <div class="vcard__head">
          <?= supplier_logo_html(['logo' => $p['supplier_logo'], 'business_name' => $p['supplier_name']]) ?>
          <div>
            <p class="seller-box__label">Nhà cung cấp</p>
            <h2 class="vcard__name"><a href="<?= e(url('suppliers/view.php', ['slug' => $p['supplier_slug']])) ?>"><?= e($p['supplier_name']) ?></a></h2>
          </div>
        </div>
        <p class="mb-1"><?= e(label_text(SUPPLIER_TYPES, $p['supplier_type'])) ?></p>
        <p class="mb-3"><?= e(rating_text((float)$p['rating_avg'], (int)$p['rating_count'])) ?></p>
        <a class="btn btn-outline-primary btn-sm" href="<?= e(url('suppliers/view.php', ['slug' => $p['supplier_slug']])) ?>">Xem hồ sơ nhà cung cấp</a>
        <?php if ($viewer !== null && $viewer['role'] === ROLE_BUYER && $p['public']): ?>
          <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('account/messages.php', ['with' => (int)$p['supplier_user_id']])) ?>"><i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Nhắn tin</a>
        <?php endif; ?>
      </div>
    </aside>
  </div>

  <?php if ($more !== []): ?>
    <section class="section-block" aria-labelledby="cung-ncc">
      <div class="section-head">
        <h2 id="cung-ncc">Nông sản khác của <?= e($p['supplier_name']) ?></h2>
        <a href="<?= e(url('marketplace/', ['supplier' => $p['supplier_slug']])) ?>">Xem tất cả</a>
      </div>
      <div class="product-grid product-grid--row">
        <?php foreach ($more as $m): ?><?= render_product_card(catalog_card($m)) ?><?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
