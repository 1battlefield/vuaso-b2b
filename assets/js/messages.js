/*
 * File: assets/js/messages.js
 * Giai đoạn 10 – UC-C12 nhắn tin. Trang account/messages.php?with=…
 *   - Hỏi tin mới mỗi 5 giây (chỉ tin có id lớn hơn tin cuối đang hiện), dừng khi tab ẩn.
 *   - Tin mới gán bằng textContent, xuống dòng bằng phần tử <br> tạo bằng DOM (không dùng innerHTML với nội dung tin nhắn).
 *   - Gửi bằng AJAX (token ở header); tắt JavaScript thì form POST thường vẫn chạy.
 *   - Có tin của người kia thì POST action=read để đánh dấu đã đọc (GET không ghi dữ liệu).
 */
(function () {
  'use strict';

  var box = document.querySelector('[data-thread]');
  if (!box || !window.VuaSo) { return; }
  var endpoint = box.getAttribute('data-thread');
  var withId = box.getAttribute('data-with');
  var last = parseInt(box.getAttribute('data-last') || '0', 10);
  var log = box.querySelector('[data-chat-log]');
  var form = box.querySelector('[data-chat-form]');
  var errorBox = box.querySelector('[data-chat-error]');
  var INTERVAL = 5000;
  var timer = null;
  var busy = false;

  function scrollEnd() { log.scrollTop = log.scrollHeight; }

  function append(m) {
    if (log.querySelector('[data-id="' + m.id + '"]')) { return; }
    var empty = log.querySelector('[data-chat-empty]');
    if (empty) { empty.remove(); }
    var li = document.createElement('li');
    li.className = 'chat-msg' + (m.mine ? ' is-mine' : '');
    li.setAttribute('data-id', String(m.id));
    var bubble = document.createElement('div');
    bubble.className = 'chat-bubble';
    String(m.content).split('\n').forEach(function (line, i) {
      if (i > 0) { bubble.appendChild(document.createElement('br')); }
      bubble.appendChild(document.createTextNode(line));
    });
    var time = document.createElement('time');
    time.className = 'chat-time';
    time.textContent = m.time;
    li.append(bubble, time);
    log.appendChild(li);
  }

  function markRead() {
    window.VuaSo.postJson(endpoint, { action: 'read', with: withId, up_to: last }).then(function (res) {
      var badge = document.querySelector('[data-message-count]');
      if (badge) { badge.textContent = String(res.unread); badge.hidden = res.unread <= 0; }
    }).catch(function () {});
  }

  function poll() {
    if (busy || document.hidden) { return; }
    busy = true;
    fetch(endpoint + '?with=' + encodeURIComponent(withId) + '&after=' + last + '&format=json', {
      credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (res) {
      if (res.status === 401) { clearInterval(timer); throw new Error('401'); }
      return res.json();
    }).then(function (data) {
      if (!data || !data.ok || !data.items.length) { return; }
      var incoming = false;
      data.items.forEach(function (m) { append(m); last = Math.max(last, m.id); incoming = incoming || !m.mine; });
      box.setAttribute('data-last', String(last));
      scrollEnd();
      if (incoming) { markRead(); }
    }).catch(function () {}).then(function () { busy = false; });
  }

  if (form) {
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var area = form.querySelector('textarea');
      var text = area.value;
      if (!text.trim()) { errorBox.textContent = 'Hãy nhập nội dung tin nhắn.'; return; }
      var btn = form.querySelector('button[type="submit"]');
      btn.disabled = true;
      errorBox.textContent = '';
      window.VuaSo.postJson(endpoint, { action: 'send', with: withId, content: text }).then(function () {
        area.value = '';
        poll();
      }).catch(function (err) {
        errorBox.textContent = (err && err.message) ? err.message : 'Chưa gửi được, hãy thử lại.';
        if (err && err.login) { window.location.href = err.login; }
      }).then(function () { btn.disabled = false; area.focus(); });
    });
  }

  document.addEventListener('visibilitychange', function () {
    clearInterval(timer);
    if (!document.hidden) { poll(); timer = setInterval(poll, INTERVAL); }
  });
  scrollEnd();
  if (log.querySelector('.chat-msg:not(.is-mine)')) { markRead(); }
  timer = setInterval(poll, INTERVAL);
})();
