/**
 * File: assets/js/catalog.js
 * JavaScript của các trang công khai (Giai đoạn 4). Không có JavaScript các trang vẫn chạy bằng form GET.
 *  1. Marketplace: đổi bộ lọc là tải kết quả bằng AJAX (fetch ?format=json), vẽ thẻ từ <template>,
 *     gán chữ bằng textContent; cập nhật URL (history.pushState) để chia sẻ link và bấm Back được.
 *  2. Ô tính giá ở trang chi tiết: gọi marketplace/price.php khi gõ số lượng.
 *  3. Ảnh nông sản: bấm ảnh nhỏ để đổi ảnh lớn.
 *  4. Form lọc ở chợ dư thừa, mùa vụ, nhà cung cấp: tự gửi khi đổi ô chọn.
 */
(function () {
  'use strict';

  function debounce(fn, ms) {
    var t;
    function delayed() {
      var args = arguments, self = this;
      clearTimeout(t);
      t = setTimeout(function () { fn.apply(self, args); }, ms);
    }
    delayed.cancel = function () { clearTimeout(t); };
    return delayed;
  }

  // ------------------------------------------------------------ 1. Marketplace
  var form = document.getElementById('catalogFilters');
  var grid = document.getElementById('productGrid');
  var tpl = document.getElementById('productCardTemplate');

  if (form && grid && tpl && window.fetch && window.history && window.URLSearchParams) {
    var endpoint = form.getAttribute('data-endpoint');
    var summary = document.getElementById('resultSummary');
    var heading = document.getElementById('catalogHeading');
    var chips = document.getElementById('activeChips');
    var pagerWrap = document.getElementById('pagerWrap');
    var empty = document.getElementById('emptyState');
    var errorBox = document.getElementById('catalogError');
    var results = document.getElementById('results');
    var filterCount = document.querySelector('[data-filter-count]');
    var controller = null;
    var requestId = 0;

    var queryFromForm = function (page) {
      var params = new URLSearchParams();
      var data = new FormData(form);
      data.forEach(function (value, key) {
        if (typeof value === 'string' && value.trim() !== '') {
          if (key === 'sort' && value === 'newest') { return; }
          params.append(key, value.trim());
        }
      });
      if (page && page > 1) { params.set('page', String(page)); }
      return params.toString();
    };

    var fillCard = function (data) {
      var node = tpl.content.firstElementChild.cloneNode(true);
      node.querySelectorAll('[data-slot]').forEach(function (el) {
        var v = data[el.getAttribute('data-slot')];
        if (v === null || v === undefined || v === '') {
          el.hidden = true;
          el.textContent = '';
        } else {
          el.hidden = false;
          el.textContent = String(v);
        }
      });
      node.querySelectorAll('[data-href]').forEach(function (el) {
        el.setAttribute('href', data[el.getAttribute('data-href')] || '#');
      });
      node.querySelectorAll('[data-src]').forEach(function (el) {
        el.setAttribute('src', data[el.getAttribute('data-src')] || el.getAttribute('src'));
      });
      if (data.soldout) { node.classList.add('pcard--soldout'); }
      return node;
    };

    var renderPager = function (links) {
      pagerWrap.textContent = '';
      if (!links || !links.length) { return; }
      var nav = document.createElement('nav');
      nav.className = 'pager';
      nav.setAttribute('aria-label', 'Phân trang');
      var ul = document.createElement('ul');
      links.forEach(function (l) {
        var li = document.createElement('li');
        var el;
        if (l.rel === 'current' || !l.url) {
          el = document.createElement('span');
          el.className = 'pager__item ' + (l.rel === 'current' ? 'is-current' : 'is-disabled');
          if (l.rel === 'current') { el.setAttribute('aria-current', 'page'); }
        } else {
          el = document.createElement('a');
          el.className = 'pager__item';
          el.href = l.url;
          el.setAttribute('data-page', String(l.page));
        }
        if (l.rel === 'prev' || l.rel === 'next') {
          var icon = document.createElement('i');
          icon.className = 'bi ' + (l.rel === 'prev' ? 'bi-chevron-left' : 'bi-chevron-right');
          icon.setAttribute('aria-hidden', 'true');
          var sr = document.createElement('span');
          sr.className = 'visually-hidden';
          sr.textContent = l.label;
          el.appendChild(icon);
          el.appendChild(sr);
        } else {
          el.textContent = l.label;
        }
        li.appendChild(el);
        ul.appendChild(li);
      });
      nav.appendChild(ul);
      pagerWrap.appendChild(nav);
    };

    var renderChips = function (list, clearUrl) {
      chips.textContent = '';
      chips.hidden = !list.length;
      list.forEach(function (c) {
        var li = document.createElement('li');
        var a = document.createElement('a');
        a.className = 'chip';
        a.href = c.remove;
        a.setAttribute('data-chip', '');
        var t = document.createElement('span');
        t.textContent = c.label;
        var i = document.createElement('i');
        i.className = 'bi bi-x';
        i.setAttribute('aria-hidden', 'true');
        var sr = document.createElement('span');
        sr.className = 'visually-hidden';
        sr.textContent = '(bỏ điều kiện này)';
        a.appendChild(t); a.appendChild(i); a.appendChild(sr);
        li.appendChild(a);
        chips.appendChild(li);
      });
      if (list.length) {
        var li2 = document.createElement('li');
        var clear = document.createElement('a');
        clear.className = 'chip chip--clear';
        clear.href = clearUrl;
        clear.setAttribute('data-chip', '');
        clear.textContent = 'Xóa tất cả';
        li2.appendChild(clear);
        chips.appendChild(li2);
      }
      if (filterCount) { filterCount.textContent = list.length ? ' (' + list.length + ')' : ''; }
    };

    // Đồng bộ ô lọc theo URL (khi bấm Back hoặc bấm chip)
    var syncForm = function (qs) {
      var params = new URLSearchParams(qs);
      Array.prototype.forEach.call(form.elements, function (el) {
        if (!el.name || el.type === 'hidden' || el.type === 'submit') { return; }
        if (el.type === 'checkbox') {
          el.checked = params.getAll(el.name).indexOf(el.value) !== -1;
        } else if (el.name === 'sort') {
          el.value = params.get('sort') || 'newest';
        } else {
          el.value = params.get(el.name) || '';
        }
      });
    };

    var load = function (qs, push, focusResults) {
      submitLater.cancel();
      var current = ++requestId;
      if (controller) { controller.abort(); }
      controller = window.AbortController ? new AbortController() : null;
      results.setAttribute('aria-busy', 'true');
      var url = endpoint + '?' + (qs ? qs + '&' : '') + 'format=json';
      fetch(url, { headers: { 'Accept': 'application/json' }, signal: controller ? controller.signal : undefined, credentials: 'same-origin' })
        .then(function (r) {
          if (!r.ok) { throw new Error('HTTP ' + r.status); }
          return r.json();
        })
        .then(function (data) {
          if (current !== requestId) { return; }
          errorBox.hidden = true;
          grid.textContent = '';
          data.items.forEach(function (item) { grid.appendChild(fillCard(item)); });
          empty.hidden = data.items.length > 0;
          summary.textContent = data.summary;
          heading.textContent = data.heading;
          renderChips(data.chips || [], data.clear);
          renderPager(data.pager);
          var clean = data.url;
          if (push && new URL(clean, location.href).href !== location.href) { history.pushState({ catalog: true }, '', clean); } else { history.replaceState({ catalog: true }, '', clean); }
          if (focusResults) {
            heading.setAttribute('tabindex', '-1');
            heading.focus({ preventScroll: true });
            results.scrollIntoView({ behavior: 'smooth', block: 'start' });
          }
        })
        .catch(function (err) {
          if (err && err.name === 'AbortError') { return; }
          if (current !== requestId) { return; }
          errorBox.hidden = false;
          window.location.href = endpoint + (qs ? '?' + qs : '');
        })
        .then(function () { if (current === requestId) { results.removeAttribute('aria-busy'); } });
    };

    var submitNow = function () { load(queryFromForm(1), true, false); };
    var submitLater = debounce(submitNow, 450);

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      submitNow();
      var panel = document.getElementById('filterPanel');
      if (panel && window.bootstrap && panel.classList.contains('show')) {
        var oc = window.bootstrap.Offcanvas.getInstance(panel);
        if (oc) { oc.hide(); }
      }
    });
    // Ô chọn, ô đánh dấu (kể cả ô sắp xếp nằm ngoài form nhờ thuộc tính form=)
    document.addEventListener('change', function (e) {
      var el = e.target;
      if (el.form === form && (el.tagName === 'SELECT' || el.type === 'checkbox')) { submitNow(); }
    });
    document.addEventListener('input', function (e) {
      var el = e.target;
      if (el.form === form && (el.type === 'search' || el.type === 'text' || el.type === 'number')) { submitLater(); }
    });
    // Phân trang và chip: tải bằng AJAX thay vì tải lại trang
    document.addEventListener('click', function (e) {
      var a = e.target.closest ? e.target.closest('#pagerWrap a[data-page], #activeChips a[data-chip]') : null;
      if (!a || e.ctrlKey || e.metaKey || e.shiftKey) { return; }
      e.preventDefault();
      var qs = a.search.replace(/^\?/, '');
      syncForm(qs);
      load(qs, true, !!a.getAttribute('data-page'));
    });
    window.addEventListener('popstate', function () {
      var qs = window.location.search.replace(/^\?/, '');
      syncForm(qs);
      load(qs, false, false);
    });
  }

  // ------------------------------------------------------------ 2. Ô tính giá
  var calc = document.querySelector('form[data-price-endpoint]');
  if (calc && window.fetch) {
    var qtyInput = calc.querySelector('#calc-qty');
    var idInput = calc.querySelector('input[name="id"]');
    var errEl = calc.querySelector('#calc-error');
    var resEl = calc.querySelector('#calc-result');
    var linesEl = calc.querySelector('[data-quote-lines]');
    var totalEl = calc.querySelector('[data-quote-total]');
    var qtyEl = calc.querySelector('[data-quote-qty]');
    var avgEl = calc.querySelector('[data-quote-avg]');
    var issuesEl = calc.querySelector('[data-quote-issues]');
    var hintEl = calc.querySelector('[data-quote-hint]');
    var priceEndpoint = calc.getAttribute('data-price-endpoint');
    var pending = null;
    var cartQty = document.getElementById('cart-qty');
    var revision = 0;

    var showError = function (msg) {
      resEl.removeAttribute('aria-busy');
      errEl.textContent = msg;
      errEl.hidden = false;
      qtyInput.classList.add('is-invalid');
      resEl.hidden = true;            // không để kết quả của số lượng trước nằm cạnh lời báo lỗi
      linesEl.textContent = '';
    };

    var quote = function () {
      var request = ++revision;
      var q = qtyInput.value.trim();
      if (q === '') { showError('Nhập số lượng cần mua.'); return; }
      if (pending) { pending.abort(); }
      pending = window.AbortController ? new AbortController() : null;
      var url = priceEndpoint + '?id=' + encodeURIComponent(idInput.value) + '&qty=' + encodeURIComponent(q);
      fetch(url, { headers: { 'Accept': 'application/json' }, signal: pending ? pending.signal : undefined, credentials: 'same-origin' })
        .then(function (r) { return r.json().then(function (d) { return { status: r.status, data: d }; }); })
        .then(function (res) {
          if (request !== revision) { return; }
          var d = res.data;
          if (res.status !== 200) { showError(d.error || 'Không tính được giá.'); return; }
          errEl.hidden = true;
          qtyInput.classList.remove('is-invalid');
          linesEl.textContent = '';
          d.lines.forEach(function (l) {
            var tr = document.createElement('tr');
            var td1 = document.createElement('td');
            td1.appendChild(document.createTextNode(l.label));
            td1.appendChild(document.createElement('br'));
            var small = document.createElement('small');
            small.textContent = l.qty + ' × ' + l.price;
            td1.appendChild(small);
            var td2 = document.createElement('td');
            td2.className = 'text-end num';
            td2.textContent = l.total;
            tr.appendChild(td1); tr.appendChild(td2);
            linesEl.appendChild(tr);
          });
          totalEl.textContent = d.total;
          qtyEl.textContent = d.quantity;
          avgEl.textContent = 'Bình quân ' + d.average;
          issuesEl.textContent = '';
          d.issues.forEach(function (msg) {
            var li = document.createElement('li');
            li.textContent = msg;
            issuesEl.appendChild(li);
          });
          issuesEl.hidden = d.issues.length === 0;
          hintEl.querySelector('span').textContent = d.hint || '';
          hintEl.hidden = !d.hint;
          resEl.hidden = false;
          resEl.removeAttribute('aria-busy');
        })
        .catch(function (err) {
          if (err && err.name === 'AbortError') { return; }
          if (request === revision) { calc.submit(); }
        });
    };

    // Gõ là ẩn ngay kết quả cũ, chờ server tính xong mới hiện lại
    var quoteLater = debounce(quote, 350);
    function quantityChanged(event) {
      revision++;
      if (pending) { pending.abort(); }
      qtyInput.value = event.target.value;
      if (cartQty) { cartQty.value = qtyInput.value; }
      resEl.hidden = true;
      errEl.hidden = true;
      resEl.setAttribute('aria-busy', 'true');
      quoteLater();
    }
    qtyInput.addEventListener('input', quantityChanged);
    if (cartQty) { cartQty.addEventListener('input', quantityChanged); }
    calc.addEventListener('submit', function (e) { e.preventDefault(); quoteLater.cancel(); quote(); });
  }

  // ------------------------------------------------------------ 3. Ảnh nông sản
  var gallery = document.querySelector('[data-gallery]');
  if (gallery) {
    var main = gallery.querySelector('[data-gallery-main]');
    gallery.addEventListener('click', function (e) {
      var btn = e.target.closest ? e.target.closest('[data-gallery-thumb]') : null;
      if (!btn) { return; }
      main.setAttribute('src', btn.getAttribute('data-gallery-thumb'));
      gallery.querySelectorAll('[data-gallery-thumb]').forEach(function (b) {
        b.classList.toggle('is-active', b === btn);
        if (b === btn) { b.setAttribute('aria-current', 'true'); } else { b.removeAttribute('aria-current'); }
      });
    });
  }

  // ------------------------------------------------------------ 4. Form tự gửi
  document.querySelectorAll('form[data-autosubmit]').forEach(function (f) {
    f.addEventListener('change', function (e) {
      if (e.target.tagName === 'SELECT') { f.submit(); }
    });
  });
})();
