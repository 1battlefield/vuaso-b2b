/*
 * File: assets/js/app.js
 * JavaScript dùng chung. Không có script viết thẳng trong trang (CSP chỉ cho chạy file trong
 * website), nên mọi hành vi được gắn qua thuộc tính data-*.
 *   - VuaSo.postJson(): gọi AJAX kèm token CSRF ở header X-CSRF-Token (các giai đoạn sau dùng)
 *   - data-reveal-password: nút hiện/ẩn mật khẩu
 *   - data-avatar-input: xem trước ảnh đại diện trước khi tải lên
 *   - data-confirm: hỏi lại trước khi gửi form
 */
(function () {
  'use strict';

  // Đưa mục đang mở vào tầm nhìn khi thanh chức năng phải cuộn ngang.
  var activeTab = document.querySelector('.subnav .nav-link.active');
  if (activeTab) {
    var nav = activeTab.closest('.nav');
    var tabBox = activeTab.getBoundingClientRect();
    var navBox = nav.getBoundingClientRect();
    if (tabBox.right > navBox.right || tabBox.left < navBox.left) {
      nav.scrollLeft += tabBox.left - navBox.left - (nav.clientWidth - tabBox.width) / 2;
    }
  }

  var csrfMeta = document.querySelector('meta[name="csrf-token"]');

  /** Gửi POST, nhận JSON. Dữ liệu trả về được gán vào trang bằng textContent (chống XSS). */
  function postJson(url, data) {
    var body = new URLSearchParams();
    Object.keys(data || {}).forEach(function (key) { body.append(key, data[key]); });
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'X-CSRF-Token': csrfMeta ? csrfMeta.getAttribute('content') : '',
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: body
    }).then(function (res) {
      return res.json().then(function (json) {
        if (!res.ok) { throw json; }
        return json;
      });
    });
  }

  window.VuaSo = { postJson: postJson };

  // Nút ♡ Lưu (UC-B03): gửi AJAX với action rõ ràng save/remove; tắt JavaScript thì form POST thường vẫn chạy.
  // Hết phiên: server trả 401 kèm link đăng nhập. Lỗi khác hiện trong vùng role="status" để trình đọc màn hình đọc được.
  document.querySelectorAll('form[data-favorite]').forEach(function (form) {
    var btn = form.querySelector('button');
    var action = form.querySelector('input[name="action"]');
    var status = form.querySelector('[role="status"]');
    function show(saved) {
      action.value = saved ? 'remove' : 'save';
      btn.setAttribute('aria-pressed', saved ? 'true' : 'false');
      btn.querySelector('.bi').className = 'bi ' + (saved ? 'bi-heart-fill' : 'bi-heart');
      btn.querySelector('span').textContent = saved ? 'Đã lưu' : 'Lưu';
    }
    form.addEventListener('submit', function (ev) {
      if (!window.fetch) { return; }
      ev.preventDefault();
      if (btn.disabled) { return; }
      btn.disabled = true;
      // form.action trả về ô input name="action" chứ không phải URL, nên đọc thuộc tính
      postJson(form.getAttribute('action'), { action: action.value, type: form.elements.type.value, id: form.elements.id.value, return: form.elements['return'].value })
        .then(function (json) {
          show(json.saved);
          status.className = 'visually-hidden';   // bỏ chữ đỏ của lần lỗi trước
          status.textContent = json.message || '';
        })
        .catch(function (err) {
          if (err && err.login) { window.location.href = err.login; return; }
          status.className = 'small text-danger ms-2';
          status.textContent = (err && !(err instanceof Error) && err.message) || 'Không lưu được, vui lòng thử lại.';
        })
        .then(function () { btn.disabled = false; });
    });
  });

  // Hiện/ẩn mật khẩu
  document.querySelectorAll('[data-reveal-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.getElementById(btn.getAttribute('data-reveal-password'));
      if (!input) { return; }
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      btn.setAttribute('aria-label', show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
      var icon = btn.querySelector('.bi');
      if (icon) { icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye'; }
    });
  });

  // Xem trước ảnh đại diện; báo ngay nếu ảnh quá 2 MB (server vẫn kiểm tra lại)
  document.querySelectorAll('[data-avatar-input]').forEach(function (input) {
    var preview = document.getElementById(input.getAttribute('data-avatar-input'));
    var maxBytes = parseInt(input.getAttribute('data-max-bytes') || '0', 10);
    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      input.setCustomValidity('');
      if (!file) { return; }
      if (maxBytes && file.size > maxBytes) {
        input.setCustomValidity('Ảnh vượt quá 2 MB.');
        input.reportValidity();
        return;
      }
      if (preview && /^image\/(jpeg|png|webp)$/.test(file.type)) {
        var img = document.createElement('img');
        img.className = 'avatar avatar-lg';
        img.alt = 'Ảnh đại diện mới';
        img.src = URL.createObjectURL(file);
        preview.replaceChildren(img);
      }
    });
  });

  // Hỏi lại trước khi gửi
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!window.confirm(form.getAttribute('data-confirm'))) { event.preventDefault(); }
    });
  });
})();

// Chỉ gợi ý cuộn khi còn cột ngoài khung. Theo dõi cả bảng trong các thẻ ẩn.
(function () {
  'use strict';
  document.querySelectorAll('.table-responsive, .season-cal').forEach(function (box, index) {
    var hint = document.createElement('p');
    hint.id = 'vs-scroll-hint-' + index;
    hint.className = 'small mb-1 text-body-secondary d-print-none';
    hint.textContent = '↔ Cuộn ngang để xem thêm cột';
    hint.hidden = true;
    box.before(hint);
    var tab = box.getAttribute('tabindex');
    var desc = box.getAttribute('aria-describedby');
    function update() {
      var wide = box.clientWidth > 0 && box.scrollWidth > box.clientWidth;
      hint.hidden = !wide;
      if (wide) {
        box.setAttribute('tabindex', '0');
        box.setAttribute('aria-describedby', (desc ? desc + ' ' : '') + hint.id);
      } else {
        if (tab === null) { box.removeAttribute('tabindex'); } else { box.setAttribute('tabindex', tab); }
        if (desc === null) { box.removeAttribute('aria-describedby'); } else { box.setAttribute('aria-describedby', desc); }
      }
    }
    update();
    var details = box.closest("details");
    if (details) { details.addEventListener("toggle", update); }
    if (window.ResizeObserver) {
      var observer = new ResizeObserver(update);
      observer.observe(box);
      if (box.firstElementChild) { observer.observe(box.firstElementChild); }
    } else {
      window.addEventListener('resize', update);
    }
  });
})();
