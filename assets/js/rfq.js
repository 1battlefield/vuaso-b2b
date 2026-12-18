/*
 * File: assets/js/rfq.js
 * Giai đoạn 7: form RFQ và báo giá.
 *   - [data-rfq-items]: thêm dòng từ <template data-rfq-template> (thay __i__ bằng chỉ số mới), bỏ dòng, đánh lại số thứ tự.
 *   - [data-rfq-qty] + [data-rfq-price] trong cùng dòng: hiện thành tiền tạm tính; [data-rfq-total]: tổng tạm tính.
 *     Chỉ để xem; server luôn tính lại (không gửi số này lên).
 *   - button[data-once]: chặn gửi form hai lần (không disable nút để giữ name/value của nút trong dữ liệu gửi).
 * Số nhập dạng thô (1000 hoặc 12.5); ô có dấu chấm ngăn cách nghìn thì bỏ qua, server báo lỗi (BR08).
 */
(function () {
  'use strict';

  function num(v) {
    v = (v || '').trim().replace(',', '.');
    return /^\d+(\.\d+)?$/.test(v) && !/^\d{1,3}\.\d{3}$/.test(v) ? parseFloat(v) : NaN;
  }
  function money(v) {
    return Math.round(v).toLocaleString('vi-VN') + ' đ';
  }

  function recalc(scope) {
    var total = 0;
    var any = false;
    scope.querySelectorAll('[data-rfq-item], [data-rfq-line]').forEach(function (row) {
      var q = row.querySelector('[data-rfq-qty]');
      var p = row.querySelector('[data-rfq-price]');
      var out = row.querySelector('[data-rfq-line-total]');
      if (!q || !p || !out) { return; }
      var qv = num(q.value);
      var pv = num(p.value);
      if (qv > 0 && pv > 0) {
        var line = Math.round(qv * pv);
        out.textContent = 'Thành tiền tạm tính: ' + money(line);
        total += line;
        any = true;
      } else {
        out.textContent = '';
      }
    });
    scope.querySelectorAll('[data-rfq-total]').forEach(function (el) {
      el.textContent = any ? 'Tổng tạm tính: ' + money(total) : '';
    });
  }

  document.querySelectorAll('form').forEach(function (form) {
    if (!form.querySelector('[data-rfq-qty]')) { return; }
    form.addEventListener('input', function () { recalc(form); });
    recalc(form);
  });

  var box = document.querySelector('[data-rfq-items]');
  var tpl = document.querySelector('template[data-rfq-template]');
  var addBtn = document.querySelector('[data-rfq-add]');
  if (box && tpl && addBtn) {
    var max = parseInt(box.getAttribute('data-max'), 10) || 20;
    var next = box.querySelectorAll('[data-rfq-item]').length;
    var renumber = function () {
      var rows = box.querySelectorAll('[data-rfq-item]');
      rows.forEach(function (row, i) {
        var no = row.querySelector('[data-rfq-no]');
        if (no) { no.textContent = String(i + 1); }
        var rm = row.querySelector('[data-rfq-remove]');
        if (rm) { rm.hidden = rows.length <= 1; }
      });
      addBtn.hidden = rows.length >= max;
    };
    addBtn.addEventListener('click', function () {
      var html = tpl.innerHTML.replace(/__i__/g, String(next++));
      var wrap = document.createElement('div');
      wrap.innerHTML = html;     // mẫu do server dựng, không chứa dữ liệu người dùng
      var row = wrap.firstElementChild;
      box.appendChild(row);
      renumber();
      var first = row.querySelector('select, input');
      if (first) { first.focus(); }
    });
    box.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-rfq-remove]');
      if (!btn) { return; }
      var row = btn.closest('[data-rfq-item]');
      if (row && box.querySelectorAll('[data-rfq-item]').length > 1) {
        row.remove();
        renumber();
        recalc(box.closest('form') || document);
      }
    });
    renumber();
  } else {
    document.querySelectorAll('[data-rfq-remove]').forEach(function (b) { b.hidden = true; });
  }

  // Chống bấm hai lần: lần gửi thứ hai của cùng form bị chặn
  document.querySelectorAll('button[data-once]').forEach(function (btn) {
    var form = btn.form;
    if (!form || form.hasAttribute('data-once-bound')) { return; }
    form.setAttribute('data-once-bound', '');
    form.addEventListener('submit', function (ev) {
      if (ev.defaultPrevented) { return; }
      if (form.getAttribute('data-sending') === '1') { ev.preventDefault(); return; }
      form.setAttribute('data-sending', '1');
      form.querySelectorAll('button[data-once]').forEach(function (b) {
        b.classList.add('disabled');
        b.setAttribute('aria-disabled', 'true');
      });
    });
  });
})();
