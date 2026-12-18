# VựaSố – Giai đoạn 10: Thông báo, hỏi đáp, nhắn tin, đánh giá

13/12/2026

## Tóm tắt

Giai đoạn 10 hoàn thành ngày 13/12/2026. Người dùng có chuông thông báo cập nhật bằng AJAX, Buyer hỏi công khai trên nông sản và nhà cung cấp chủ nông sản trả lời, Buyer và nhà cung cấp nhắn tin riêng theo cặp, Buyer đánh giá 1–5 sao đơn đã hoàn thành, Admin ẩn / xóa bình luận và ẩn / hiện đánh giá. **Không đổi lược đồ database** (các bảng `notifications`, `comments`, `messages`, `reviews` và cột `suppliers.rating_avg`, `rating_count` có từ Giai đoạn 2): website đang chạy chỉ cần tải đè file mới.

- 1 file nghiệp vụ mới `includes/social.php`: mọi hàm ghi lấy người thao tác từ id của phiên, kiểm tra vai trò theo database, khóa dòng FOR UPDATE trước khi đọc rồi ghi, ghi nhật ký, gửi thông báo.
- 6 trang mới: `account/notifications.php` (UC-C10), `account/messages.php` (UC-C12), `marketplace/comment.php` (UC-C11, chỉ POST), `buyer/reviews.php`, `supplier/reviews.php` (UC-B14), `admin/reviews.php` (UC-A11, A12). 2 file JS mới: `assets/js/notify.js`, `assets/js/messages.js`.
- Sửa trang có sẵn: chuông và biểu tượng tin nhắn ở header; ô hỏi / trả lời ở trang nông sản; form đánh giá và nút nhắn tin ở trang đơn của Buyer; nút nhắn tin ở hồ sơ nhà cung cấp; menu Buyer, Supplier thêm "Đánh giá", "Tin nhắn".
- Thêm `tests/social_test.php` (70 kiểm tra, 2 ca chạy song song) và 32 kiểm tra HTTP trong `web_test.php` (phần 15).
- 18 lần đưa code sai trở lại: cả 18 làm test FAIL (bảng ở mục Kiểm thử).

| Bộ kiểm thử | Kết quả trên MariaDB 10.4.32 |
| --- | --- |
| social_test.php (mới) | 70/70 |
| web_test.php | 217/217 khi có `--write` (185 cũ + 32 mới) |
| Các bộ còn lại | không đổi, đều đạt (bảng cuối tài liệu) |

## Use case đã làm

| Use case | Trang | Nội dung |
| --- | --- | --- |
| UC-C10 | header (mọi trang khi đã đăng nhập), `account/notifications.php` | Chuông hiện số chưa đọc và 8 thông báo mới nhất; `notify.js` hỏi `?format=json` mỗi 30 giây (mục 9.1), dừng khi tab bị ẩn, hỏi lại ngay khi tab hiện lại, dừng hẳn khi hết phiên (401). Bấm một thông báo: POST đánh dấu đã đọc, server trả đường dẫn đã qua `safe_next()` rồi mới chuyển trang. Trang danh sách có tab "Chưa đọc", phân trang, "Đánh dấu tất cả đã đọc". |
| UC-C11 | `marketplace/product.php`, `marketplace/comment.php`, `supplier/reviews.php?tab=questions` | Buyer đăng nhập đặt câu hỏi công khai; chỉ nhà cung cấp chủ nông sản (đã duyệt) trả lời; người hỏi và chủ nông sản nhận thông báo (mục 8.8). Tối đa 1.000 ký tự; mỗi người cách nhau ít nhất 20 giây và tối đa 10 bình luận / giờ. Nhà cung cấp xem câu hỏi chưa trả lời ở tab "Câu hỏi về nông sản". |
| UC-C12 | `account/messages.php` | Danh sách hội thoại (tin cuối, số chưa đọc) và từng hội thoại. Chỉ cặp Buyer – Supplier; người ngoài cặp mở `?with=` → 404. `messages.js` hỏi tin có id lớn hơn tin cuối mỗi 5 giây khi tab đang mở, gửi bằng AJAX, tạo phần tử bằng DOM và `textContent` (không `innerHTML`); tắt JavaScript thì form thường vẫn gửi được. |
| UC-B14 | `buyer/orders.php?id=`, `buyer/reviews.php`, `supplier/reviews.php` | Đơn "Hoàn thành" của chính Buyer có form 1–5 sao và nhận xét (tối đa 1.000 ký tự); mỗi đơn một lần (BR31); điểm trung bình tính lại trong cùng transaction (BR32); nhà cung cấp được thông báo. Buyer xem lịch sử đánh giá đã viết và đơn chờ đánh giá; nhà cung cấp xem đánh giá đang hiện. |
| UC-A11 | `admin/reviews.php?tab=comment` | Tìm bình luận; ẩn, hiện lại, xóa hẳn (xóa câu hỏi thì xóa cả trả lời), bắt buộc lý do, ghi nhật ký. |
| UC-A12 | `admin/reviews.php` | Ẩn / hiện lại đánh giá kèm lý do; điểm trung bình tính lại trong cùng transaction; ghi nhật ký. |

## Quyết định tự chốt

1. **Ai hỏi, ai trả lời (BR33).** Câu hỏi gốc chỉ do Buyer viết; trả lời chỉ do nhà cung cấp chủ nông sản đã duyệt. Supplier không hỏi trên nông sản (kể cả của người khác) vì tài liệu mô tả "Buyer đặt câu hỏi công khai, Supplier chủ nông sản trả lời"; Admin không viết, chỉ ẩn / xóa. Hỏi đáp hai cấp: không trả lời vào câu trả lời. Chỉ hỏi được trên nông sản đang hiện công khai.
2. **Chống gửi liên tục** đặt trong `includes/social.php` (`COMMENT_RATE`, `MESSAGE_RATE`): bình luận cách nhau ≥ 20 giây, tối đa 10 / giờ; tin nhắn cách nhau ≥ 2 giây, tối đa 30 / 5 phút. Đếm trên dữ liệu đã lưu sau khi khóa dòng `users` của người gửi, nên gửi song song cũng không vượt. Không thêm bảng mới.
3. **Cặp nhắn tin.** Buyer bắt đầu được hội thoại với mọi nhà cung cấp đang hiện công khai (nút "Nhắn tin" ở hồ sơ nhà cung cấp, trang nông sản, trang đơn). Nhà cung cấp chỉ bắt đầu được với Buyer đã có đơn, RFQ mời mình hoặc báo giá của mình, hoặc đã nhắn cho mình trước (không cho nhắn chào hàng tới Buyer lạ). Đã có tin thì hai bên luôn xem được lịch sử; bên kia bị khóa / hết duyệt thì không gửi thêm được. Admin không có hộp tin (UC-C12 chỉ có Buyer, Supplier).
4. **Đánh dấu tin đã đọc** bằng POST (`action=read&up_to=`), không đánh dấu trong GET JSON, để giữ quy tắc GET không ghi dữ liệu. Mở trang hội thoại có tin chưa đọc thì JS gửi POST này; trả lời một hội thoại cũng coi các tin trước là đã đọc.
5. **Thông báo:** đường dẫn khi bấm luôn qua `safe_next()` (chỉ trang `.php` nội bộ); thông báo có link khác thì mở trang danh sách thông báo. Đánh dấu thông báo của người khác trả "không tìm thấy" (404 JSON), không phân biệt với id không tồn tại. Polling 30 giây theo mục 9.1, tin nhắn 5 giây khi đang mở hội thoại.
6. **Đánh giá:** số sao phải đúng một chữ số 1–5 (từ chối "3.5", "0", "6", chữ); nhận xét rỗng lưu NULL. Không sửa, không xóa đánh giá (tài liệu: "mỗi đơn tối đa một đánh giá"). Khóa thứ tự: đơn → dòng `reviews` của đơn (đọc có khóa) → nhà cung cấp; hai lần gửi song song chỉ một lần thành công (UNIQUE `order_id` là lớp chặn cuối).
7. **Tính lại điểm (BR32)** bằng một câu UPDATE đọc lại toàn bộ đánh giá đang hiện của nhà cung cấp (`ROUND(AVG, 1)`, đếm), chạy sau khi khóa dòng `suppliers`, nên nhiều thao tác cùng lúc không làm mất cập nhật (có ca ẩn song song). Hết đánh giá đang hiện thì 0,0 / 0. Gợi ý RFQ (`rfq_match_score`, S_dg) đọc đúng hai cột này: có đánh giá thì `rating_avg / 5`, chưa có thì 0,6.
8. **Ẩn đánh giá** lưu lý do ở `reviews.hidden_reason` (hiện lại thì xóa); Buyer vẫn thấy đánh giá của mình kèm nhãn "Đã bị ẩn"; hồ sơ công khai và trang nhà cung cấp không hiện. **Ẩn / xóa bình luận** cần lý do; lý do ghi ở nhật ký (bảng `comments` không có cột lý do, không đổi lược đồ). Xóa hẳn dùng khóa ngoại CASCADE để xóa cả trả lời.
9. Nội dung bình luận, tin nhắn, đánh giá lưu nguyên văn (chỉ bỏ ký tự điều khiển, gộp quá hai dòng trống) và luôn in bằng `e()`; JSON trả nguyên văn, JS gán `textContent`.

## Bảo mật

- Trang mới kiểm tra vai trò: `account/notifications.php` (`require_login`, JSON 401 khi hết phiên), `account/messages.php` (`require_role(BUYER, SUPPLIER)`; Admin 403), `buyer/reviews.php` (`ROLE_BUYER`), `supplier/reviews.php` (`require_approved_supplier`), `admin/reviews.php` (`ROLE_ADMIN`), `marketplace/comment.php` (`require_post` + `require_login`, quyền chi tiết trong `comment_post`).
- Mọi form và AJAX ghi có CSRF (token ở header `X-CSRF-Token` cho AJAX, ô `_csrf` cho form). GET không ghi dữ liệu (`comment.php` GET → 405).
- Id lấy từ phiên: thông báo lọc `user_id` của phiên; hội thoại kiểm tra cặp bằng `message_peer()` trước khi đọc; đánh giá tìm đơn theo `buyer_id` của phiên.
- Không `innerHTML` với dữ liệu người dùng (`notify.js`, `messages.js` dùng `textContent`, `createTextNode`, `replaceChildren`).
- 8 mã nhật ký mới có nhãn tiếng Việt: `comment.create`, `comment.reply`, `comment.hide`, `comment.unhide`, `comment.delete`, `review.create`, `review.hide`, `review.unhide`.

## Chạy thử trên XAMPP

1. Import lại `database/seed.sql`. Đăng nhập Buyer `anphat@vuaso.vn` / `Vuaso@123`, mở một nông sản, đặt câu hỏi ở mục "Hỏi đáp".
2. Cửa sổ ẩn danh: đăng nhập nhà cung cấp của nông sản đó; trong 30 giây chuông hiện số mới (không cần tải lại trang). Bấm thông báo → về đúng nông sản → "Trả lời".
3. Buyer: chuông báo "Nhà cung cấp đã trả lời". Bấm "Nhắn tin" ở khung nhà cung cấp → gửi tin; bên nhà cung cấp mở "Tin nhắn": tin mới hiện trong vài giây.
4. Đăng nhập `nhaminh@vuaso.vn` → "Đánh giá" → đơn chờ đánh giá → chọn sao, gửi. Hồ sơ công khai nhà cung cấp đổi điểm.
5. Admin → "Đánh giá" → ẩn đánh giá vừa viết kèm lý do → điểm nhà cung cấp tính lại. Tab "Bình luận" → ẩn / xóa câu hỏi.

## Kiểm thử

`tests/social_test.php` gọi thẳng các hàm, tự tạo Admin, 2 Buyer, 3 Supplier (một chờ duyệt), danh mục, nông sản, đơn đi trọn luồng thật của Giai đoạn 8 (xác nhận → chuẩn bị → giao → hoàn thành) và xóa hết khi chạy xong.

| Phần | Kiểm tra |
| --- | --- |
| 1 (UC-C10) | Đếm / danh sách chỉ của mình; đánh dấu thông báo người khác bị từ chối; đánh dấu một, tất cả; link ngoài, `//`, `javascript:`, `\\`, `..` thay bằng trang thông báo |
| 2 (UC-C11) | Buyer hỏi (cắt khoảng trắng, giữ nguyên chữ), thông báo chủ nông sản, nhật ký; Supplier / Admin không hỏi; Supplier khác, Buyer không trả lời; chủ nông sản trả lời, thông báo người hỏi; không trả lời vào trả lời; parent thuộc nông sản khác; 20 giây; 1.000 ký tự (đếm theo ký tự); 10 / giờ; nông sản bị ẩn / không tồn tại |
| 3 (UC-A11) | Không phải Admin, thiếu lý do: không ẩn; ẩn → rời trang nông sản; ẩn hai lần; không trả lời câu bị ẩn; hiện lại; xóa kèm trả lời; tìm có escape `%` `_` |
| 4 (UC-C12) | Buyer nhắn Supplier; Supplier không nhắn Buyer lạ; Buyer–Buyer, chính mình, Admin, Supplier chờ duyệt không có cặp; 2 giây; hai bên đọc cùng hội thoại; **người ngoài cặp: null (404)**; không lọt tin cặp khác; tải theo id; đếm / đánh dấu chưa đọc; danh sách hội thoại; 2.000 ký tự; bên kia bị khóa / người gửi bị khóa; có đơn thì Supplier nhắn được |
| 5 (UC-B14) | Đơn chưa hoàn thành; số sao sai (6 kiểu); nhận xét quá dài; Buyer khác; Supplier tự đánh giá; đánh giá → điểm, thông báo, nhật ký; **chấm lại lần hai bị từ chối, điểm không đổi**; **hai lần gửi song song: đúng một**; điểm = ROUND(AVG,1) khớp tính trực tiếp |
| 6 (UC-A12) | Không phải Admin, thiếu lý do; **ẩn đánh giá → điểm trung bình đổi đúng, khớp tính trực tiếp**; không hiện công khai, Buyer vẫn thấy; ẩn hai lần; hiện lại → điểm về như cũ; **ẩn song song mọi đánh giá → 0,0 / 0** |
| 7 | S_dg của gợi ý RFQ = rating_avg / 5; ẩn hết đánh giá → 0,6 |
| 8 | Mọi hành động mới có nhãn nhật ký |

`web_test.php` phần 15 (32 kiểm tra): khách hỏi JSON thông báo → 401, mở trang thông báo / tin nhắn → trang đăng nhập, GET `comment.php` → 405; POST câu hỏi không token → 403; câu hỏi chứa `<script>` hiện dạng chữ; gửi liên tục bị chặn; chỉ chủ nông sản thấy ô trả lời, nhà cung cấp khác gửi POST trả lời tự dựng bị từ chối; chuông JSON của người hỏi; bấm thông báo (AJAX) trả đường dẫn nội bộ; mở thông báo người khác → 404; nhắn tin AJAX; tin chứa `<script>` hiện dạng chữ; **nhà cung cấp khác / Buyer khác mở hội thoại → 404 (trang và JSON)**; tải theo `after=`; AJAX không token → 403; Admin mở tin nhắn → 403; form đánh giá; Buyer khác mở / POST đánh giá → 404; số sao 9; đánh giá có `<script>` hiện dạng chữ ở trang đơn và hồ sơ công khai; chấm lại bằng POST tự dựng bị từ chối; Buyer / Supplier mở `admin/reviews.php` → 403; Admin ẩn không lý do bị từ chối; ẩn rồi hiện lại có nhật ký; xóa câu hỏi thử.

### Chứng minh test bắt được lỗi (đưa code sai trở lại rồi chạy)

Mỗi dòng: sửa đúng một chỗ, chạy test, khôi phục file (kiểm tra sha1 giống bản gốc), import lại seed.

| # | Code sai | Kết quả |
| --- | --- | --- |
| N1 | Đánh dấu thông báo đã đọc không lọc `user_id` | social_test FAIL 2 |
| N2 | Link thông báo không qua `safe_next()` | social_test FAIL 2 |
| N3 | Nhà cung cấp nào cũng trả lời được câu hỏi | social_test FAIL 3, web_test FAIL 1 (POST trả lời tự dựng được nhận) |
| N4 | Supplier được đặt câu hỏi gốc | social_test FAIL 2 |
| N5 | Bỏ khoảng cách 20 giây giữa hai bình luận | social_test FAIL 2 |
| N6 | Đếm độ dài theo byte (`strlen`) | social_test FAIL 1: 1.000 ký tự tiếng Việt bị từ chối |
| N7 | Supplier nhắn được mọi Buyer | social_test FAIL 2 (người ngoài cặp mở được hội thoại) |
| N8 | Thread lấy mọi tin có người dùng (sai điều kiện cặp) | social_test FAIL 2: lọt tin của cặp khác |
| N9 | Tải tin mới bỏ điều kiện `id > tin cuối` | social_test FAIL 1 |
| N10 | Đánh giá đơn chưa hoàn thành | social_test FAIL 4 |
| N11 | Bỏ kiểm tra đơn đã được đánh giá | social_test FAIL 1 (lỗi UNIQUE 1062 lọt ra người dùng) |
| N12 | Tìm đơn không theo `buyer_id` của phiên | social_test FAIL 2: Buyer khác đánh giá được |
| N13 | Điểm trung bình tính cả đánh giá bị ẩn | social_test FAIL 3 |
| N14 | Ẩn đánh giá không tính lại điểm | social_test FAIL 4 (kể cả S_dg của gợi ý RFQ) |
| N15 | Không kiểm tra Admin khi ẩn / xóa bình luận | social_test FAIL 3 |
| N16 | Nhận số sao 0–9 | social_test FAIL 1 (CHECK 4025 lọt ra người dùng) |
| N17 | `account/messages.php` bỏ 404 khi không phải cặp hợp lệ | web_test FAIL 2 |
| N18 | Câu hỏi in ở trang nông sản không qua `e()` | web_test FAIL 1: thẻ `<script>` chạy |

Không kiểm bằng PHP: `notify.js` / `messages.js` không dùng `innerHTML` (đã đọc lại code và thử trong trình duyệt với tin chứa `<img onerror>`).

### Kết quả trên database mới import (MariaDB 10.4.32, PHP 8.0.30, Apache 2.4.58)

Database xóa rồi import lại `database.sql`, `init.sql`, `seed.sql` (MariaDB 10.4.32 của XAMPP, PHP 8.0.30, Apache 2.4.58):

| Script | Kết quả |
| --- | --- |
| verify_db.php | 67/67 |
| constraints.php | 25/25 |
| auth_test.php | 108/108 |
| catalog_test.php | 105/105 |
| supplier_test.php | 133/133 |
| buyer_test.php | 51/51 |
| rfq_test.php | 121/121 |
| order_test.php | 135/135 |
| admin_test.php | 73/73 |
| social_test.php (mới) | 70/70 |
| scenarios.php | 83/83 |
| verify_erd.php | 18/18 |
| web_test.php --write (sau khi import lại seed) | 217/217 (32 kiểm tra mới ở phần 15) |
| web_test.php chỉ đọc (sau khi import lại seed) | 40/40 |
| verify_db.php chạy lại | 67/67 |

### Độ rộng trang (scrollWidth / clientWidth) và thử JavaScript

Đo trong trình duyệt tích hợp, mỗi trang nạp trong khung rộng 360, 390, 768, 1366 px (đã trừ thanh cuộn 15 px), dữ liệu seed, đăng nhập đúng vai trò:
Buyer `anphat@vuaso.vn`: `account/messages.php`, `account/messages.php?with=2`, `account/notifications.php`, `buyer/reviews.php`, `buyer/orders.php?id=4`, `?id=8`,
`marketplace/product.php?id=1`, hồ sơ nhà cung cấp; Buyer `nhaminh@vuaso.vn`: `buyer/orders.php?id=9` (có form đánh giá), `buyer/reviews.php`;
nhà cung cấp `dongduong@vuaso.vn`: `supplier/reviews.php` (2 tab), `account/messages.php`, `?with=11`, `account/notifications.php`, trang nông sản (có ô trả lời);
Admin: `admin/reviews.php` (2 tab), `account/notifications.php`, `admin/index.php`.

| Khung | scrollWidth = clientWidth ở mọi trang trên |
| --- | --- |
| 360 px | 345 = 345 |
| 390 px | 375 = 375 |
| 768 px | 753 = 753 |
| 1366 px | 1351 = 1351 |

Thử JavaScript trong trình duyệt:
- Gửi tin nhắn có `<img src=x onerror=…>` và xuống dòng qua form AJAX: tin hiện ngay, nội dung là chữ (không có thẻ `img`, hàm `onerror` không chạy), xuống dòng thành `<br>` tạo bằng DOM.
- Bấm chuông: danh sách thông báo nạp bằng AJAX, số chưa đọc hiện trên chuông.
- Form đánh giá: chọn 4 sao, gửi → thông báo "Cảm ơn bạn đã đánh giá", form biến mất.
- Trang thông báo khi bấm (form thường, không cần JavaScript): đánh dấu đã đọc và mở đúng `supplier/orders.php?id=15`.
- Không có lỗi JavaScript trong console (chỉ có các mã 404 / 403 do cố ý mở trang không tồn tại khi đo); không có thẻ `<script>` nội tuyến.

## Danh sách file

- Mới: `includes/social.php`, `account/notifications.php`, `account/messages.php`, `marketplace/comment.php`, `buyer/reviews.php`, `supplier/reviews.php`, `admin/reviews.php`, `assets/js/notify.js`, `assets/js/messages.js`, `tests/social_test.php`, tài liệu này.
- Sửa: `includes/bootstrap.php` (nạp social.php), `includes/labels.php` (8 nhãn nhật ký), `includes/site.php` (menu), `includes/catalog.php` (thêm `supplier_user_id` vào câu chọn nông sản cho nút nhắn tin), `includes/layout/header.php` (chuông, tin nhắn), `includes/layout/footer.php` (nạp notify.js khi đã đăng nhập), `marketplace/product.php`, `suppliers/view.php`, `buyer/orders.php`, `assets/css/app.css`, `tests/web_test.php` (phần 15), README.md, CLAUDE.md.

Giai đoạn tiếp theo: **Giai đoạn 11** – thống kê và biểu đồ (UC-S13, B15, A14) bằng Chart.js đặt trong `assets/`.
