<?php
/**
 * File: includes/layout/stats-block.php
 * Khối thống kê dashboard (Giai đoạn 11). Trang gọi đặt $statsRole ('supplier'|'buyer'|'admin'), $statsOwner (supplier_id / buyer_id
 * lấy từ phiên; 0 với admin). Bộ lọc ?months=6|12|24 (mặc định 12). Mọi số lấy qua includes/stats.php (BR34).
 * - supplier (UC-S13): doanh thu, đơn, sản lượng bán, nông sản bán chạy, biểu đồ doanh thu theo tháng.
 * - buyer (UC-B15): chi tiêu, đơn, nhà cung cấp mua thường xuyên, biểu đồ chi tiêu theo tháng (lịch sử mua: buyer/orders.php?status=history).
 * - admin (UC-A14): giá trị giao dịch theo tháng, số đơn theo trạng thái, nông sản và danh mục phổ biến, top nhà cung cấp.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}
$statsMonths = stats_months_param($_GET['months'] ?? null);
$statsMonthly = stats_monthly($pdo, $statsRole, $statsOwner, $statsMonths);
$statsTotals = stats_totals($pdo, $statsRole, $statsOwner);
$statsQty = stats_quantity($pdo, $statsRole, $statsOwner);
$statsWord = ['supplier' => 'Doanh thu', 'buyer' => 'Chi tiêu', 'admin' => 'Giá trị giao dịch'][$statsRole];
$statsPeriod = array_sum(array_column($statsMonthly, 'amount'));
$statsPeriodOrders = array_sum(array_column($statsMonthly, 'orders'));
?>
<section class="mb-4" aria-labelledby="statsTitle">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-2">
    <h2 class="h4 mb-0" id="statsTitle">Thống kê <?= $statsRole === 'buyer' ? 'mua hàng' : ($statsRole === 'admin' ? 'toàn sàn' : 'bán hàng') ?></h2>
    <form method="get" class="d-flex align-items-center gap-2">
      <label class="small" for="months">Khoảng thời gian</label>
      <select class="form-select form-select-sm w-auto" id="months" name="months">
        <?php foreach (STATS_MONTH_CHOICES as $n): ?><option value="<?= (int)$n ?>"<?= $n === $statsMonths ? ' selected' : '' ?>><?= (int)$n ?> tháng gần nhất</option><?php endforeach; ?>
      </select>
      <button class="btn btn-outline-primary btn-sm" type="submit">Xem</button>
    </form>
  </div>
  <p class="small text-body-secondary">Chỉ tính đơn <strong>Hoàn thành</strong>, xếp theo ngày hoàn thành (BR34); đơn chờ, đang xử lý, bị từ chối hoặc đã hủy không tính vào <?= e(mb_strtolower($statsWord, 'UTF-8')) ?>. Tấn được quy đổi sang kg.</p>
  <div class="stats mb-3">
    <div class="stat">
      <div class="stat__value" data-stat="period-amount"><?= e(money($statsPeriod)) ?></div>
      <div class="stat__label"><?= e($statsWord) ?> <?= (int)$statsMonths ?> tháng</div>
      <div class="stat__detail"><?= e(number_vn($statsPeriodOrders)) ?> đơn hoàn thành trong kỳ</div>
    </div>
    <div class="stat">
      <div class="stat__value" data-stat="total-amount"><?= e(money($statsTotals['amount'])) ?></div>
      <div class="stat__label"><?= e($statsWord) ?> từ trước tới nay</div>
      <div class="stat__detail"><?= e(number_vn($statsTotals['completed'])) ?> / <?= e(number_vn($statsTotals['orders'])) ?> đơn đã hoàn thành</div>
    </div>
    <div class="stat">
      <div class="stat__value" data-stat="quantity"><?= $statsQty === [] ? '0' : e(qty_vn($statsQty[0]['qty']) . ' ' . unit_label($statsQty[0]['unit'])) ?></div>
      <div class="stat__label">Sản lượng <?= $statsRole === 'buyer' ? 'đã mua' : 'đã bán' ?></div>
      <div class="stat__detail"><?= e(implode(' · ', array_map(static fn(array $q): string => qty_vn($q['qty']) . ' ' . unit_label($q['unit']), array_slice($statsQty, 1))) ?: 'Theo đơn vị chính') ?></div>
    </div>
  </div>
  <div class="row g-3">
    <div class="col-lg-7">
      <?php
      $chartId = 'chart-' . $statsRole;
      $chartTitle = $statsWord . ' theo tháng';
      $chartMonthly = $statsMonthly;
      $chartSeries = $statsWord;
      $chartNote = 'Tổng giá trị đơn hoàn thành trong từng tháng.';
      require APP_ROOT . '/includes/layout/stats-chart.php';
      ?>
    </div>
    <div class="col-lg-5">
      <?php if ($statsRole === 'buyer'): $statsTop = stats_top_suppliers($pdo, 'buyer', $statsOwner); ?>
        <section class="panel h-100" aria-labelledby="topSupTitle">
          <h2 class="panel-title" id="topSupTitle">Nhà cung cấp mua thường xuyên</h2>
          <?php if ($statsTop === []): ?><p class="small text-body-secondary mb-0">Chưa có đơn hoàn thành.</p><?php else: ?>
          <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th scope="col">Nhà cung cấp</th><th scope="col" class="text-end">Đơn</th><th scope="col" class="text-end">Đã chi</th></tr></thead><tbody>
            <?php foreach ($statsTop as $t): ?><tr><td><a href="<?= e(url('suppliers/view.php', ['slug' => $t['slug']])) ?>"><?= e($t['name']) ?></a></td><td class="text-end num"><?= e(number_vn((float)$t['orders'])) ?></td><td class="text-end num text-nowrap"><?= e(money((float)$t['amount'])) ?></td></tr><?php endforeach; ?>
          </tbody></table></div>
          <p class="small mt-2 mb-0"><a href="<?= e(url('buyer/orders.php', ['status' => 'history'])) ?>">Lịch sử mua hàng</a></p>
          <?php endif; ?>
        </section>
      <?php else: $statsTop = stats_top_products($pdo, $statsRole, $statsOwner); ?>
        <section class="panel h-100" aria-labelledby="topProdTitle">
          <h2 class="panel-title" id="topProdTitle">Nông sản bán chạy</h2>
          <?php if ($statsTop === []): ?><p class="small text-body-secondary mb-0">Chưa có đơn hoàn thành.</p><?php else: ?>
          <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th scope="col">Nông sản</th><th scope="col" class="text-end">Sản lượng</th><th scope="col" class="text-end">Thành tiền</th></tr></thead><tbody>
            <?php foreach ($statsTop as $t): ?><tr><td><?= e($t['name']) ?></td><td class="text-end num text-nowrap"><?= e(qty_vn((float)$t['qty']) . ' ' . unit_label($t['unit'])) ?></td><td class="text-end num text-nowrap"><?= e(money((float)$t['amount'])) ?></td></tr><?php endforeach; ?>
          </tbody></table></div>
          <?php endif; ?>
        </section>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($statsRole === 'admin'): $statsStatus = stats_status_counts($pdo, 'admin', 0); $statsCats = stats_top_categories($pdo); $statsSup = stats_top_suppliers($pdo, 'admin', 0); ?>
    <div class="row g-3 mt-1">
      <div class="col-md-4">
        <section class="panel h-100" aria-labelledby="statusTitle">
          <h2 class="panel-title" id="statusTitle">Số đơn theo trạng thái</h2>
          <p class="small text-body-secondary">Mọi đơn, theo trạng thái hiện tại.</p>
          <table class="table table-sm mb-0"><tbody>
            <?php foreach ($statsStatus as $st => $n): ?><tr><th scope="row" class="fw-normal"><?= label_badge(ORDER_STATUS_LABELS, $st) ?></th><td class="text-end num" data-status="<?= e($st) ?>"><?= e(number_vn((float)$n)) ?></td></tr><?php endforeach; ?>
          </tbody></table>
        </section>
      </div>
      <div class="col-md-4">
        <section class="panel h-100" aria-labelledby="catTitle">
          <h2 class="panel-title" id="catTitle">Danh mục phổ biến</h2>
          <?php if ($statsCats === []): ?><p class="small text-body-secondary mb-0">Chưa có đơn hoàn thành.</p><?php else: ?>
          <table class="table table-sm mb-0"><tbody>
            <?php foreach ($statsCats as $c): ?><tr><th scope="row" class="fw-normal"><?= e($c['name']) ?></th><td class="text-end num text-nowrap"><?= e(money((float)$c['amount'])) ?></td></tr><?php endforeach; ?>
          </tbody></table>
          <?php endif; ?>
        </section>
      </div>
      <div class="col-md-4">
        <section class="panel h-100" aria-labelledby="supTitle">
          <h2 class="panel-title" id="supTitle">Top nhà cung cấp</h2>
          <?php if ($statsSup === []): ?><p class="small text-body-secondary mb-0">Chưa có đơn hoàn thành.</p><?php else: ?>
          <table class="table table-sm mb-0"><tbody>
            <?php foreach ($statsSup as $s): ?><tr><th scope="row" class="fw-normal"><?= e($s['name']) ?></th><td class="text-end num text-nowrap"><?= e(money((float)$s['amount'])) ?></td></tr><?php endforeach; ?>
          </tbody></table>
          <?php endif; ?>
        </section>
      </div>
    </div>
  <?php endif; ?>
</section>
