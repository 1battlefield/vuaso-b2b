/*
 * File: assets/js/notify.js
 * Giai đoạn 10 – UC-C10 chuông thông báo ở header (chỉ nạp khi đã đăng nhập).
 *   - Hỏi account/notifications.php?format=json mỗi 30 giây; tab bị ẩn thì dừng, mở lại thì hỏi ngay (mục 9.1: 30 giây).
 *   - Mở chuông: hiện 8 thông báo mới nhất, gán bằng textContent (không dùng innerHTML với dữ liệu).
 *   - Bấm một thông báo: POST AJAX đánh dấu đã đọc, server trả đường dẫn nội bộ đã kiểm tra (safe_next) rồi mới chuyển trang.
 *   - Hết phiên (401): dừng hỏi. Tắt JavaScript: chuông là link tới trang thông báo.
 */
(function () {
  'use strict';

  var bell = document.querySelector('[data-notify]');
  if (!bell || !window.VuaSo) { return; }
  var endpoint = bell.getAttribute('data-notify');
  var badge = bell.querySelector('[data-notify-count]');
  var msgBadge = document.querySelector('[data-message-count]');
  var list = bell.querySelector('[data-notify-list]');
  var toggle = bell.querySelector('[data-bs-toggle="dropdown"]');
  var INTERVAL = 30000;
  var timer = null;
  var stopped = false;

  function setCount(el, n) {
    if (!el) { return; }
    el.textContent = n > 99 ? '99+' : String(n);
    el.hidden = n <= 0;
  }

  function render(items) {
    if (!list) { return; }
    list.replaceChildren();
    if (!items.length) {
      var empty = document.createElement('li');
      empty.className = 'px-3 py-2 small text-body-secondary';
      empty.textContent = 'Chưa có thông báo.';
      list.appendChild(empty);
      return;
    }
    items.forEach(function (n) {
      var li = document.createElement('li');
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'dropdown-item notif-drop' + (n.read ? '' : ' is-unread');
      var t = document.createElement('span');
      t.className = 'notif-title';
      t.textContent = n.title;
      var c = document.createElement('span');
      c.className = 'notif-content';
      c.textContent = n.content;
      var time = document.createElement('span');
      time.className = 'notif-time';
      time.textContent = n.time;
      btn.append(t, c, time);
      btn.addEventListener('click', function () {
        btn.disabled = true;
        window.VuaSo.postJson(endpoint, { action: 'open', id: n.id }).then(function (res) {
          window.location.href = res.url;
        }).catch(function () {
          window.location.href = endpoint;
        });
      });
      li.appendChild(btn);
      list.appendChild(li);
    });
  }

  function poll() {
    if (stopped || document.hidden) { return; }
    fetch(endpoint + (endpoint.indexOf('?') < 0 ? '?' : '&') + 'format=json', {
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (res) {
      if (res.status === 401) { stopped = true; throw new Error('401'); }
      return res.json();
    }).then(function (data) {
      if (!data || !data.ok) { return; }
      setCount(badge, data.unread);
      setCount(msgBadge, data.messages);
      render(data.items || []);
    }).catch(function () { /* mạng chập chờn: lần sau hỏi lại */ });
  }

  function start() {
    clearInterval(timer);
    timer = setInterval(poll, INTERVAL);
  }

  document.addEventListener('visibilitychange', function () {
    if (document.hidden) {
      clearInterval(timer);
    } else if (!stopped) {
      poll();
      start();
    }
  });
  if (toggle) {
    toggle.addEventListener('show.bs.dropdown', poll);
  }
  poll();
  start();
})();
