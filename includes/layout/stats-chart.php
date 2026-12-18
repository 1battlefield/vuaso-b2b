<?php
/**
 * File: includes/layout/stats-chart.php
 * Biểu đồ theo tháng (Giai đoạn 11) kèm bảng số liệu thay thế. Trang gọi đặt trước:
 *   $chartId (id duy nhất), $chartTitle, $chartMonthly (stats_monthly()), $chartSeries (tên chuỗi, ví dụ "Doanh thu"),
 *   $chartNote (câu giải thích cách tính).
 * Canvas chỉ để nhìn (aria-hidden); trình đọc màn hình và người tắt JavaScript dùng bảng số liệu ngay bên dưới.
 * Dữ liệu cho JavaScript nằm ở data-chart (JSON đã mã hóa, in qua e()); assets/js/charts.js vẽ bằng Chart.js trong assets/vendor.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}
$chartSum = array_sum(array_column($chartMonthly, 'amount'));
?>
<figure class="panel chart-panel" aria-labelledby="<?= e($chartId) ?>-title">
  <figcaption>
    <h2 class="panel-title" id="<?= e($chartId) ?>-title"><?= e($chartTitle) ?></h2>
    <p class="small text-body-secondary mb-2"><?= e($chartNote) ?> Tổng <?= e(count($chartMonthly)) ?> tháng: <strong><?= e(money($chartSum)) ?></strong>.</p>
  </figcaption>
  <div class="chart-box">
    <canvas id="<?= e($chartId) ?>" aria-hidden="true" data-chart="<?= e(stats_chart_json($chartMonthly, $chartSeries)) ?>"></canvas>
  </div>
  <details class="mt-2">
    <summary class="small">Bảng số liệu</summary>
    <div class="table-responsive">
      <table class="table table-sm mb-0">
        <caption class="visually-hidden"><?= e($chartTitle) ?></caption>
        <thead><tr><th scope="col">Tháng</th><th scope="col" class="text-end"><?= e($chartSeries) ?></th><th scope="col" class="text-end">Số đơn hoàn thành</th></tr></thead>
        <tbody>
          <?php foreach ($chartMonthly as $m): ?>
            <tr><th scope="row"><?= e($m['label']) ?></th><td class="text-end num"><?= e(money((float)$m['amount'])) ?></td><td class="text-end num"><?= e(number_vn((float)$m['orders'])) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </details>
</figure>
