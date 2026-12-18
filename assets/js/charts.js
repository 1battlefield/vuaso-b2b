/*
 * File: assets/js/charts.js
 * Giai đoạn 11 – vẽ biểu đồ dashboard bằng Chart.js (assets/vendor/chartjs, không dùng CDN vì CSP script-src 'self').
 * Mỗi <canvas data-chart='{"type","labels","series":[{"label","data","money"}]}'> được vẽ một lần.
 * Không có Chart.js (tải lỗi) thì bảng số liệu bên dưới vẫn đủ thông tin.
 */
(function () {
  'use strict';

  if (typeof window.Chart === 'undefined') { return; }
  var nf = new Intl.NumberFormat('vi-VN');
  function money(v) { return nf.format(Math.round(v)) + ' đ'; }
  function short(v) {
    if (v >= 1e9) { return nf.format(Math.round(v / 1e8) / 10) + ' tỷ'; }
    if (v >= 1e6) { return nf.format(Math.round(v / 1e5) / 10) + ' tr'; }
    return nf.format(v);
  }

  document.querySelectorAll('canvas[data-chart]').forEach(function (canvas) {
    var cfg;
    try { cfg = JSON.parse(canvas.getAttribute('data-chart')); } catch (e) { return; }
    var isMoney = cfg.series.some(function (s) { return s.money; });
    new window.Chart(canvas, {
      type: cfg.type || 'bar',
      data: {
        labels: cfg.labels,
        datasets: cfg.series.map(function (s) {
          return { label: s.label, data: s.data, backgroundColor: '#2e7d32', borderColor: '#2e7d32', borderRadius: 4, maxBarThickness: 36 };
        })
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        plugins: {
          legend: { display: false },
          tooltip: { callbacks: { label: function (ctx) { return ctx.dataset.label + ': ' + (isMoney ? money(ctx.parsed.y) : nf.format(ctx.parsed.y)); } } }
        },
        scales: {
          x: { grid: { display: false }, ticks: { autoSkip: true, maxRotation: 0 } },
          y: { beginAtZero: true, ticks: { callback: function (v) { return isMoney ? short(v) : nf.format(v); } } }
        }
      }
    });
  });
})();
