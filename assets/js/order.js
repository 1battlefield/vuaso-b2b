/*
 * File: assets/js/order.js
 * Giai đoạn 8: giỏ hàng, đặt hàng, đơn hàng, hóa đơn.
 *   - button[data-once]: chặn gửi form hai lần (giống rfq.js; server vẫn chặn bằng mã form dùng một lần và khóa dòng).
 *   - [data-confirm]: do app.js xử lý (nạp trước file này, nên form bị hủy ở hộp hỏi lại thì data-once không khóa nút).
 *   - [data-print]: in trang (CSP không cho onclick trong HTML).
 */
(function () {
  'use strict';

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

  // Mỗi dòng có form riêng. Không để thao tác ở một dòng âm thầm xóa sửa đổi ở dòng khác.
  document.querySelectorAll('.purchase-lines form').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      var other = Array.from(document.querySelectorAll('[data-cart-update] [name="quantity"]'))
        .some(function (f) { return f.form !== form && f.value !== f.defaultValue; });
      if (other && !window.confirm('Thao tác này sẽ bỏ các số lượng chưa lưu ở dòng khác. Bạn có muốn tiếp tục?')) {
        event.preventDefault();
      }
    }, true);
  });

  var checkout = document.querySelector('[data-checkout]');
  if (checkout) {
    var fields = Array.from(document.querySelectorAll('[data-cart-update] [name="quantity"]'));
    var warning = document.querySelector('[data-cart-warning]');
    function checkChanges() {
      var changed = fields.filter(function (f) { return f.value !== f.defaultValue; });
      warning.hidden = !changed.length;
      warning.textContent = changed.length
        ? 'Tổng tiền vẫn theo số lượng đã lưu. Hãy bấm Cập nhật trước khi đặt hàng.' : '';
      checkout.setAttribute('aria-disabled', changed.length ? 'true' : 'false');
      return changed;
    }
    fields.forEach(function (field) {
      field.addEventListener('input', checkChanges);
    });
    checkout.addEventListener('click', function (event) {
      var changed = checkChanges();
      if (!changed.length) { return; }
      event.preventDefault();
      changed[0].focus();
      changed[0].setCustomValidity('Hãy bấm Cập nhật để lưu số lượng mới.');
      changed[0].reportValidity();
      changed[0].setCustomValidity('');
    });
    window.addEventListener('pageshow', checkChanges);
  }

  document.querySelectorAll('[data-print]').forEach(function (btn) {
    btn.addEventListener('click', function () { window.print(); });
  });
})();
