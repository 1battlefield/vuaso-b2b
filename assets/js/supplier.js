/**
 * File: assets/js/supplier.js
 * Trang của nhà cung cấp (Giai đoạn 5). Chỉ để xem trước và nhắc sớm; server kiểm tra lại mọi quy tắc.
 *  - [data-tier-editor]: thêm dòng bậc giá, xem trước bảng giá Buyer thấy, nhắc lỗi BR06.
 *  - [data-surplus-form]: xem trước thẻ dư thừa và % giảm = (giá niêm yết − giá ưu đãi) / giá niêm yết.
 *  - [data-multi-images]: chặn chọn quá số ảnh, ảnh quá 2 MB, tổng dung lượng vượt giới hạn máy chủ.
 * Mọi nội dung gán bằng textContent (không chèn HTML).
 */
(function () {
  'use strict';

  function num(s) {
    s = String(s || '').trim().replace(',', '.');
    return /^\d+(\.\d{1,2})?$/.test(s) ? parseFloat(s) : NaN;
  }
  function vn(n) {
    return n.toLocaleString('vi-VN', { maximumFractionDigits: 2 });
  }
  function money(n) {
    return Math.round(n).toLocaleString('vi-VN') + ' đ';
  }
  function cell(tr, text, cls) {
    var td = document.createElement('td');
    if (cls) { td.className = cls; }
    td.textContent = text;
    tr.appendChild(td);
  }

  // ------------------------------------------------------------ bậc giá
  document.querySelectorAll('[data-tier-editor]').forEach(function (box) {
    var base = num(box.getAttribute('data-base-price'));
    var moq = num(box.getAttribute('data-moq'));
    var unit = box.getAttribute('data-unit') || '';
    var rows = box.querySelector('[data-tier-rows]');
    var preview = box.querySelector('[data-tier-preview]');
    var msg = box.querySelector('[data-tier-message]');
    var add = box.querySelector('[data-tier-add]');

    function render() {
      var tiers = [];
      var problem = '';
      rows.querySelectorAll('tr').forEach(function (tr) {
        var inputs = tr.querySelectorAll('input');
        var rawMin = inputs[0].value.trim();
        var rawPrice = inputs[1].value.trim();
        if (rawMin === '' && rawPrice === '') { return; }
        var t = { min: num(rawMin), price: num(rawPrice) };
        if (isNaN(t.min) || isNaN(t.price)) { problem = problem || 'Có dòng chưa nhập đúng số (không dùng dấu chấm ngăn cách hàng nghìn).'; return; }
        tiers.push(t);
      });
      tiers.sort(function (a, b) { return a.min - b.min; });
      tiers.forEach(function (t, i) {
        if (problem) { return; }
        if (t.min <= moq) { problem = 'Ngưỡng ' + vn(t.min) + ' ' + unit + ' phải lớn hơn MOQ ' + vn(moq) + ' ' + unit + '.'; }
        else if (t.price >= base) { problem = 'Đơn giá ' + money(t.price) + ' phải thấp hơn giá niêm yết ' + money(base) + '.'; }
        else if (i > 0 && t.min === tiers[i - 1].min) { problem = 'Hai bậc trùng ngưỡng ' + vn(t.min) + ' ' + unit + '.'; }
        else if (i > 0 && t.price >= tiers[i - 1].price) { problem = 'Ngưỡng cao hơn thì đơn giá phải thấp hơn bậc trước.'; }
      });
      msg.textContent = problem;
      msg.classList.toggle('text-danger', problem !== '');
      var list = [{ min: moq, price: base }].concat(tiers);
      preview.replaceChildren();
      list.forEach(function (t, i) {
        var tr = document.createElement('tr');
        var next = list[i + 1];
        cell(tr, 'Từ ' + vn(t.min) + ' ' + unit + (next ? ' đến dưới ' + vn(next.min) + ' ' + unit : ' trở lên'));
        cell(tr, money(t.price), 'text-end');
        cell(tr, i === 0 || t.price >= base ? '–' : '−' + Math.round((1 - t.price / base) * 100) + '%', 'text-end');
        preview.appendChild(tr);
      });
    }

    // Đủ số bậc tối đa thì khóa nút "Thêm dòng" và nói rõ lý do
    var full = null;
    function syncAdd() {
      if (!add) { return; }
      var max = parseInt(add.getAttribute('data-max'), 10);
      var isFull = rows.querySelectorAll('tr').length >= max;
      add.disabled = isFull;
      if (isFull && !full) {
        full = document.createElement('span');
        full.className = 'small text-body-secondary ms-2';
        full.textContent = 'Tối đa ' + max + ' bậc giá';
        add.insertAdjacentElement('afterend', full);
      } else if (!isFull && full) {
        full.remove();
        full = null;
      }
    }

    rows.addEventListener('input', render);
    if (add) {
      add.addEventListener('click', function () {
        var count = rows.querySelectorAll('tr').length;
        if (count >= parseInt(add.getAttribute('data-max'), 10)) { syncAdd(); return; }
        var tr = rows.querySelector('tr').cloneNode(true);
        tr.querySelectorAll('input').forEach(function (inp, k) {
          inp.value = '';
          inp.setAttribute('aria-label', (k === 0 ? 'Ngưỡng bậc ' : 'Đơn giá bậc ') + (count + 1));
        });
        rows.appendChild(tr);
        tr.querySelector('input').focus();
        syncAdd();
      });
    }
    render();
    syncAdd();
  });

  // ------------------------------------------------------------ xem trước thẻ dư thừa
  document.querySelectorAll('[data-surplus-form]').forEach(function (form) {
    var card = form.querySelector('[data-surplus-preview]');
    var select = form.querySelector('[data-surplus-product]');
    var price = form.querySelector('[data-surplus-price]');
    var reason = form.querySelector('[data-surplus-reason]');
    var q = function (sel) { return card.querySelector(sel); };

    function render() {
      var base = num(card.getAttribute('data-base'));
      var unit = card.getAttribute('data-unit') || '';
      if (select && select.selectedOptions[0] && select.value) {
        var o = select.selectedOptions[0];
        base = num(o.getAttribute('data-base'));
        unit = o.getAttribute('data-unit');
        q('[data-preview-name]').textContent = o.textContent;
        q('[data-preview-old]').textContent = money(base);
        q('[data-preview-quality]').hidden = o.getAttribute('data-quality') === '';
      }
      var p = num(price.value);
      q('[data-preview-unit]').textContent = unit ? '/' + unit : '';
      q('[data-preview-price]').textContent = isNaN(p) ? '–' : money(p);
      q('[data-preview-reason]').textContent = reason.selectedOptions[0] && reason.value ? reason.selectedOptions[0].textContent : '';
      var off = !isNaN(p) && !isNaN(base) && base > 0 ? Math.round((base - p) / base * 100) : NaN;
      q('[data-preview-off]').textContent = !isNaN(off) && off > 0 ? '−' + off + '%' : '';
      q('[data-preview-msg]').textContent = !isNaN(p) && !isNaN(base) && p >= base
        ? 'Giá ưu đãi phải thấp hơn giá niêm yết ' + money(base) + ' (BR09).' : '';
    }
    form.addEventListener('input', render);
    form.addEventListener('change', render);
    render();
  });

  // ------------------------------------------------------------ chọn nhiều ảnh
  document.querySelectorAll('[data-multi-images]').forEach(function (input) {
    var maxCount = parseInt(input.getAttribute('data-max-count'), 10);
    var maxBytes = parseInt(input.getAttribute('data-max-bytes'), 10);
    var maxTotal = parseInt(input.getAttribute('data-max-total'), 10);
    input.addEventListener('change', function () {
      var files = Array.prototype.slice.call(input.files || []);
      var total = files.reduce(function (s, f) { return s + f.size; }, 0);
      var msg = '';
      if (files.length > maxCount) { msg = 'Chỉ còn thêm được ' + maxCount + ' ảnh.'; }
      else if (files.some(function (f) { return f.size > maxBytes; })) { msg = 'Có ảnh vượt quá 2 MB.'; }
      else if (maxTotal > 0 && total > maxTotal * 0.95) {
        msg = 'Tổng dung lượng ảnh vượt giới hạn máy chủ (' + Math.floor(maxTotal / 1048576) + ' MB), hãy tải ít ảnh hơn mỗi lần.';
      }
      input.setCustomValidity(msg);
      if (msg) { input.reportValidity(); }
    });
  });
})();
