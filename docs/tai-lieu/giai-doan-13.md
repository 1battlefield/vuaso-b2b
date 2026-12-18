# VựaSố – Giai đoạn 13: Đóng gói bản cuối, hướng dẫn triển khai

14/12/2026

## Tóm tắt

Giai đoạn 13 hoàn thành ngày 14/12/2026. Không đổi code và không đổi database. Việc đã làm:

- Đóng 2 file zip vào `C:\Users\LENOVO\Downloads\vuaso-ban-cuoi\`:
  - `vuaso-ban-day-du.zip`: toàn bộ mã nguồn, tài liệu và kiểm thử;
  - `vuaso-upload-hosting.zip`: chỉ phần website cần chạy, giữ `install/`.
- Viết `docs/huong-dan-trien-khai.md`: đưa lên hosting, cài qua `install/`, xóa `install/`, bật HTTPS, các việc trước buổi chấm (import lại seed, xóa `storage/logs/php-error.log`, đổi mật khẩu Admin), cập nhật website đã cài.
- Thử cài mới từ zip hosting trên XAMPP ở thư mục khác. Cài đạt; kết quả chi tiết ở cuối `docs/huong-dan-trien-khai.md`.
- **Không tự tải lên hosting** (đúng yêu cầu).

## Quyết định tự chốt

1. **Đóng zip bằng `git archive` từ commit cuối**, không nén thư mục làm việc. Zip chỉ chứa file có trong git, nên tự loại:
   - `config/config.local.php`;
   - `storage/installed.lock`, `storage/install-code.txt`;
   - file phiên, log, ảnh tải lên.

   Không cần danh sách loại trừ viết tay, nên không có rủi ro sót file. Các file `index.html` và `.htaccess` giữ chỗ trong `storage/` và `uploads/` vẫn có trong zip.
2. **Mọi file nằm trong thư mục bọc `vuaso/`**, để giải nén không bị tràn file ra thư mục đang đứng. Hướng dẫn ghi rõ: tải lên *nội dung bên trong* thư mục này.
3. **Bản hosting bỏ** `tests/`, `docs/`, `README.md`, `CLAUDE.md`, `.gitignore`, `database/erd/`, **giữ** `install/` và `database/*.sql`. Trình cài đặt cần các file SQL; `.htaccess` chặn tải các file này qua HTTP.
4. **Thử cài trên cùng XAMPP**, ở thư mục `C:\xampp\htdocs\vuaso-thu` với database riêng `vuaso_thu`. Chọn môi trường *production* như hosting, để kiểm tra luôn việc khóa tài khoản demo và cảnh báo `install/`.
   - Thư mục thử và database `vuaso_thu` có thể xóa sau khi xem kết quả; chúng không thuộc dự án.
   - Mật khẩu Admin của bản thử chỉ dùng cho bản thử, không ghi vào dự án.

## Kiểm tra zip

| Kiểm tra | `vuaso-ban-day-du.zip` | `vuaso-upload-hosting.zip` |
| --- | --- | --- |
| Không có `config.local.php`, `installed.lock`, `install-code.txt`, `sess_*`, `*.log`, ảnh trong `uploads/` | Đạt | Đạt |
| Không có `tests/`, `docs/`, `README.md`, `CLAUDE.md`, `.gitignore`, `database/erd/` | (có, đúng ý) | Đạt |
| Có `install/index.php`, `database/database.sql`, `init.sql`, `seed.sql`, các `.htaccess` | Đạt | Đạt |
| Nội dung website trùng bản đã thử cài (so từng file sau khi giải nén) | – | Đạt |

## Bảng tổng hợp Giai đoạn 8–13 (đợt làm liền)

| Giai đoạn | Commit | Use case | Test mới | Đột biến | Quyết định tự chốt chính |
| --- | --- | --- | --- | --- | --- |
| 8 | 90c277c | Giỏ hàng, đặt hàng, quản lý đơn, thanh toán mô phỏng, hóa đơn | order_test 135, web_test thêm | xem giai-doan-8.md | khóa carts → products → surplus; một đơn mỗi NCC; hóa đơn một lần khi thanh toán |
| 9 | 050915c | A02–A10, A13, A15 | admin_test 73, web_test +16 | 15/15 làm test FAIL | lý do bắt buộc; không khóa Admin cuối; hoàn tiền = hủy đơn đã trả; nhật ký chỉ đọc |
| 10 | d2d7f36 | C10, C11, C12, B14, A11, A12 | social_test 70, web_test +32 | 18/18 làm test FAIL | Buyer hỏi / chủ nông sản trả lời; chống gửi liên tục; đánh dấu đã đọc bằng POST; điểm tính lại bằng một UPDATE |
| 11 | 9fd01b2 | S13, B15, A14 | stats_test 27, web_test +13 | 14/14 làm test FAIL (1 lần phải thêm ca thử) | doanh thu = đơn Hoàn thành theo tháng `completed_at` (BR34); 6/12/24 tháng; dữ liệu qua `data-chart` |
| 12 | a3e1e2f | Kiểm thử tổng hợp, rà bảo mật | e2e_test 29, audit 9 | 7/7 lỗi bảo mật đưa vào đều bị audit bắt | không chạy được MySQL 8 (không có mật khẩu root); seed chỉ thêm tin nhắn |
| 13 | d90d4b2 và commit sửa deadlock | Đóng gói, hướng dẫn triển khai; sửa deadlock sau kiểm thử bản cuối | order_test +11 (phần 13) | 5/6 làm test FAIL (L6 giải thích ở mục dưới) | `git archive`; thử cài ở thư mục riêng; chỉ khóa bảng chính, `tx()` chạy lại khi 1213/1205 |

## Kết quả lần chạy cuối

Bộ đầy đủ chạy lại ngày 14/12/2026 sau khi sửa deadlock (mục dưới), MariaDB 10.4.32, database import mới:

| Script | Kết quả | Script | Kết quả |
| --- | --- | --- | --- |
| verify_db | 67/67 | stats_test | 27/27 |
| constraints | 25/25 | scenarios | 83/83 |
| auth_test | 108/108 | verify_erd | 18/18 |
| catalog_test | 105/105 | web_test --write | 230/230 |
| supplier_test | 133/133 | web_test chỉ đọc | 40/40 |
| buyer_test | 51/51 | audit | 9/9 |
| rfq_test | 121/121 (1 ca đổi kỳ vọng, xem mục dưới) | e2e_test | 29/29 |
| order_test | 146/146 (11 kiểm tra mới ở phần 13) | verify_db (cuối, sau import lại seed) | 67/67 |
| admin_test | 73/73 | | |
| social_test | 70/70 | | |

Trên bản thử cài từ zip hosting: verify_db 67/67, web_test chỉ đọc 40/40.

### Kết quả trên MySQL 8 (do kiểm thử độc lập chạy)

**Ai chạy, ở đâu:** tôi (Claude Code) không chạy được MySQL 8 trên máy phát triển. Kết quả dưới đây do người kiểm thử độc lập chạy và ghi trong báo cáo kiểm thử hồi quy ngày 14/12/2026, trên commit 63cdb5b.

**Môi trường:** PHP 8.3, MySQL 8.0, database import mới (`database.sql`, `init.sql`, `seed.sql`).

**Kết quả:** cả 13 script chạy trên database đều đạt, cùng số với MariaDB. Cùng đợt đó, người kiểm thử cũng chạy trên MariaDB 10.11 và đạt hết, kể cả `web_test`, `e2e_test` và `audit`.

| Script | MySQL 8.0 (kiểm thử độc lập) | MariaDB 10.4.32 (máy phát triển) |
| --- | --- | --- |
| verify_db | 67/67 | 67/67 |
| constraints | 25/25 | 25/25 |
| auth_test | 108/108 | 108/108 |
| catalog_test | 105/105 | 105/105 |
| supplier_test | 133/133 | 133/133 |
| buyer_test | 51/51 | 51/51 |
| rfq_test | 121/121 | 121/121 |
| order_test | 146/146 | 146/146 |
| admin_test | 73/73 | 73/73 |
| social_test | 70/70 | 70/70 |
| stats_test | 27/27 | 27/27 |
| scenarios | 83/83 | 83/83 |
| verify_erd | 18/18 | 18/18 |

## Sửa sau kiểm thử bản cuối (14/12/2026)

Báo cáo kiểm thử độc lập bản d90d4b2 đã chạy đạt toàn bộ bộ test trên MariaDB 10.11 và MySQL 8.0, và báo 1 lỗi cao cùng 1 góp ý nhỏ.

### Lỗi: deadlock giữa xác nhận đơn và đặt hàng / chấp nhận báo giá → trang 500

**Tái hiện trước khi sửa:** script gửi song song qua HTTP lệnh Supplier xác nhận đơn A và lệnh Buyer khác đặt đơn B cùng nông sản, chạy trên đúng code d90d4b2 ở máy phát triển. Kết quả: **4/15 lần trang 500**, log có 4 dòng `1213 Deadlock found`. Báo cáo ghi 7/15 lần.

**Nguyên nhân và cách sửa:**

| # | Chỗ | Vấn đề | Sửa |
| --- | --- | --- | --- |
| 1 | `order_lock()` (includes/order.php) | `SELECT o.*, s.user_id, b.user_id FROM orders o JOIN suppliers s JOIN buyers b … FOR UPDATE` khóa X cả dòng nhà cung cấp và Buyer. Đặt hàng và chấp nhận báo giá khóa nông sản trước, rồi cần khóa S của khóa ngoại trên dòng nhà cung cấp → hai bên chờ nhau | Chỉ khóa dòng `orders`; `user_id` của hai bên (không đổi) đọc thường |
| 2 | `order_cancel()` | **Lỗi thứ hai do test mới tìm ra**, không có trong báo cáo. Hàm khóa `payments WHERE order_id = ? FOR UPDATE` trước nông sản. Với đơn mới nhất, khóa này khóa luôn khoảng trống tới cuối chỉ mục, đúng chỗ lần đặt hàng song song cần chèn dòng thanh toán, trong khi lần đặt hàng đó đang giữ nông sản. Sau khi sửa #1, ca hủy ‖ đặt hàng vẫn deadlock 20/20 lần | Khóa thanh toán sau nông sản và đợt dư thừa: thứ tự chung orders → products → surplus_products → payments, giống lúc đặt hàng |
| 3 | `admin_set_hidden()`, `admin_user_set_status()`, `admin_comment_action()`, `review_create()`, `admin_review_set_hidden()`, `buyer_ctx($lock)`, `social_user($lock)` | `JOIN … FOR UPDATE` khóa X dòng nhà cung cấp, nông sản, đơn hàng, hoặc dòng `roles` (dùng chung cho mọi người cùng vai trò) | Chỉ khóa bảng chính; cột phụ đọc thường. `buyer_ctx` / `social_user` khóa dòng chính ở đầu transaction rồi mới đọc JOIN, nên vẫn thấy bản mới nhất |
| 4 | `tx()` (includes/db.php) | Không có lớp phòng thủ: deadlock thì ném thẳng ra thành trang 500 | Gặp 1213 hoặc 1205 thì chạy lại toàn bộ transaction, tối đa 2 lần, có lùi ngẫu nhiên. Vẫn lỗi thì báo "Hệ thống đang bận… thử lại" (BizError, hiện như thông báo thường) và ghi một dòng vào log |

Vì `tx()` có thể chạy lại, tôi đã rà 109 chỗ gọi:
- Ảnh luôn tải lên trước transaction, xóa ảnh cũ sau khi commit.
- 5 closure có biến tham chiếu nay gán lại biến ở đầu: `order_place` (`$lineErrors`, `$priceUpdates`), `quote_accept` (`$short`), `supplier_product_delete` (`$files`), `admin_content_save` (`$old`), `supplier_seasonal_convert` (xóa ảnh đã chép ở lần chạy trước).
- Không closure nào gửi mail hay ghi file khác.

**Test mới:** order_test phần 13, 11 kiểm tra, nâng order_test từ 135 lên 146.
- Kết nối của script giữ khóa dòng nông sản như một "cổng". Tiến trình đặt hàng xếp hàng trước, tiến trình kia xếp sau 0,4 giây, rồi mới thả cổng. Như vậy mỗi lần chạy đều ép đúng thứ tự gây deadlock, không phụ thuộc may rủi.
- 4 ca × 20 lần: xác nhận ‖ đặt hàng, xác nhận ‖ chấp nhận báo giá, hủy ‖ đặt hàng, Admin ẩn nông sản ‖ đặt hàng.
- Yêu cầu mỗi ca: không lỗi hệ thống, bất biến kho đúng sau mỗi lần, và **không lần nào `tx()` phải chạy lại**. Điều kiện cuối có nghĩa là không có deadlock thật; chỉ dựa vào cơ chế chạy lại thì không đạt.
- 3 kiểm tra cho `tx()`: gặp 1213 một lần thì chạy lại và thành công; gặp 1205 mãi thì thử 3 lần rồi báo "đang bận"; lỗi khác (1062) ném tiếp ngay, không chạy lại.

**Bảng đột biến** (đưa code sai trở lại, chạy order_test):

| # | Code sai | Kết quả |
| --- | --- | --- |
| L1 | `order_lock` dùng lại `JOIN suppliers/buyers … FOR UPDATE` | FAIL 3: ba ca xác nhận/hủy ‖ đặt hàng/báo giá đều chạy lại 20/20 lần |
| L2 | Như L1 và `tx()` không chạy lại (tương đương d90d4b2) | FAIL 4: ca đầu tiên đã lỗi ở lần 0 |
| L3 | `order_cancel` khóa thanh toán trước nông sản (thứ tự cũ) | FAIL 1: hủy ‖ đặt hàng chạy lại 20/20 lần |
| L4 | `tx()` không chạy lại (`TX_RETRIES = 0`) | FAIL 1 |
| L5 | `tx()` không nhận ra lỗi xung đột khóa | FAIL 1 |
| L6 | `admin_set_hidden` dùng lại `JOIN suppliers … FOR UPDATE` | **Không FAIL.** Câu cũ khóa dòng nông sản trước rồi mới tới dòng nhà cung cấp, nên với đặt hàng chỉ chờ, không tạo vòng. Tôi vẫn giữ bản sửa để mọi câu khóa theo cùng một quy tắc |

**Kiểm tra lại qua HTTP** (cùng script, 15 lần):
- code d90d4b2: 4 trang 500 và 4 dòng Deadlock;
- code mới: **0 trang 500, 0 dòng Deadlock**.

**Một test cũ đổi kỳ vọng:** rfq_test ca g giữ khóa RFQ ở kết nối khác và đặt thời gian chờ khóa 2 giây.
- Trước đây ca này mong lỗi thô `Lock wait timeout`, tức người dùng sẽ thấy trang 500.
- Nay `tx()` thử lại 2 lần rồi báo "Hệ thống đang bận".
- Test kiểm tra đúng câu báo này, và vẫn kiểm tra không có gì được ghi (không có đơn, vòng thương lượng giữ nguyên).

### Góp ý nhỏ: hướng dẫn triển khai

`docs/huong-dan-trien-khai.md` bước 2 và README ghi rõ: tải **nội dung bên trong** thư mục `vuaso/` của zip, không tải cả thư mục (nếu tải cả, website sẽ nằm ở `ten-mien/vuaso/`). Mục cập nhật website đã cài cũng ghi như vậy.

## Chuyển trang mượt hơn (14/12/2026)

Mục tiêu: bấm menu không còn cảm giác tải lại cả trang và chớp trắng. Cách điều hướng giữ nguyên: vẫn là tải trang bình thường, không SPA/PJAX/AJAX. Không đổi nghiệp vụ, form, CSRF, cũng không đổi CSP (`script-src 'self'`, không JS inline).

| Phần | Làm gì | File |
| --- | --- | --- |
| Hiệu ứng chuyển trang | CSS View Transitions giữa hai trang (`@view-transition { navigation: auto; }`): trang cũ mờ dần sang trang mới trong 180 ms. Thanh điều hướng có `view-transition-name` riêng nên đứng yên. Nền `html` trùng màu nền trang nên không chớp trắng. Khi bật giảm chuyển động (`prefers-reduced-motion`) thì tắt hiệu ứng. Trình duyệt không hỗ trợ thì bỏ qua và chạy như cũ. | `assets/css/app.css` (cuối file) |
| Tải trước trang | Rê chuột hoặc chạm vào link nội bộ thì trình duyệt tải trước trang đó, lúc bấm trang mở gần như ngay. | `speculationrules.json` (gốc website), header `Speculation-Rules` gửi ở `includes/layout/header.php` |
| Bộ nhớ đệm file tĩnh | css, js, woff2, svg, png, jpg, webp: `Cache-Control: public, max-age=2592000` (30 ngày) và `mod_expires`. Bật nén `mod_deflate` cho html, css, js, json, svg nếu hosting có. Mọi khối đều bọc `<IfModule>`. Trang `.php` giữ nguyên `no-store` của PHP. `asset()` đã có sẵn `?v=<thời điểm sửa file>`, nên sửa CSS/JS thì trình duyệt tự tải bản mới. | `.htaccess` |

**Quyết định tự chốt: không dùng `<link rel="prefetch">` (prefetch.js) mà dùng Speculation Rules.** Lý do là đã đo bằng Chrome headless:

| Cách | Trang PHP gửi `no-store` | Server nhận |
| --- | --- | --- |
| `<link rel="prefetch">` | Chrome tải trước rồi **bỏ** (không lưu được vào bộ nhớ đệm), lúc bấm tải lại | 2 lần |
| Speculation Rules | Bản tải trước giữ trong bộ nhớ, không ghi đĩa, và được dùng luôn | 1 lần (header `Sec-Purpose: prefetch`) |

Muốn `<link rel="prefetch">` có tác dụng thì phải cho trình duyệt lưu đệm trang PHP. Điều này ngược với yêu cầu giữ `no-store`, và trang đã đăng nhập sẽ bị ghi xuống đĩa. Speculation Rules khai bằng header trỏ tới file JSON cùng website, nên không cần script trong trang và CSP giữ nguyên. Đã thử: dưới CSP `default-src 'self'; script-src 'self'` luật vẫn chạy.

- File `speculationrules.json` đặt ở gốc website. Lý do: mẫu đường dẫn tương đối (`*`, `auth/logout.php`) được tính theo vị trí file luật, nên đúng cả khi chạy trong `/agri-b2b/` lẫn ở gốc tên miền. Chrome không nhận mẫu `../*`.
- File này cần kiểu MIME `application/speculationrules+json`, khai bằng `AddType` trong `.htaccess`.
- **Không tải trước:**
  - `auth/logout.php` (đăng xuất vốn đã chỉ nhận POST);
  - link có `?action=` hoặc `&action=`;
  - `*invoice.php` (trang hóa đơn in);
  - file `.pdf`, `.zip`, ảnh…;
  - `assets/`, `uploads/`;
  - link trong `<form>`, link có `download`, `target=_blank`, `rel=nofollow`;
  - link sang website khác.
- **Đã kiểm tra bộ luật bằng trang thử có đủ các loại link trên.** Chrome chỉ tải trước đúng 3 link hợp lệ (trong đó có `?transaction=1`, để chắc `action=` không bắt nhầm).
- **Mức `moderate`:** máy tính tải trước khi rê chuột khoảng 200 ms hoặc khi nhấn xuống, điện thoại khi chạm. Mỗi URL một lần do trình duyệt tự quản lý. Chrome tự tắt khi bật tiết kiệm dữ liệu, tiết kiệm pin, hoặc máy thiếu bộ nhớ.
- **Khác với yêu cầu ban đầu:** không chỉnh được thời gian rê chuột 65 ms, vì trình duyệt tự đặt mức này. Safari và Firefox chưa hỗ trợ Speculation Rules nên không tải trước, nhưng chuyển trang vẫn như cũ.

**Rà request GET khi tải trước:**
- Đăng xuất, đánh dấu đã đọc thông báo, đánh dấu đã đọc tin nhắn đều chỉ nhận POST kèm CSRF, nên tải trước không làm đổi gì.
- GET chỉ ghi hai thứ:
  - `rfq_expire_due()`: đóng RFQ đã quá hạn, không phụ thuộc người xem;
  - lượt xem nông sản: mỗi phiên một lần. Vẫn đếm cả request tải trước, vì trang tải trước được dùng luôn mà không gọi lại server; nếu bỏ qua request tải trước thì gần như không đếm được lượt xem từ máy tính. Rê chuột trên 200 ms vào một nông sản được tính là xem.

**Kiểm tra:**
- **Header:** `.css`, `.js`, `.woff2`, `.svg` có `Cache-Control: public, max-age=2592000`. Trang `.php` vẫn `no-store, no-cache, must-revalidate`. `speculationrules.json` đúng kiểu MIME.
- **Module của XAMPP trên máy này:** không nạp `mod_expires` và `mod_deflate`, nên hai khối đó được `<IfModule>` bỏ qua mà không lỗi; `mod_headers` có nạp.
- **Chrome (thời gian thật):** khi chuyển trang `pageswap` có `viewTransition`. Khi bật `--force-prefers-reduced-motion` thì không có hiệu ứng. Không lỗi console.
- **Trình duyệt tích hợp:**
  - đã đi qua menu khách và Buyer (giỏ hàng, đơn hàng, yêu thích, tin nhắn): không tràn ngang, không vi phạm CSP;
  - có báo "Transition was aborted… Page already revealed", nhưng chỉ vì khung trình duyệt đang chạy ẩn (trang ẩn không vẽ hiệu ứng); Chrome thật không có lỗi này;
  - khung này chặn mọi request tải trước, nên phần tải trước chỉ thử được bằng Chrome.
- **Bộ test:** chạy lại toàn bộ trên MariaDB 10.4.32 với database import mới, tất cả đạt:
  - 13 script trên database cùng số như bảng ở trên (order_test 146, rfq_test 121…);
  - web_test --write 230/230, web_test chỉ đọc 40/40, e2e_test 29/29, audit 9/9;
  - verify_db sau khi import lại seed 67/67.

## Chưa làm được

- **Chạy test trên MySQL 8 trên máy phát triển:** máy có MySQL80 nhưng không có mật khẩu root. Phần này đã được bù: kiểm thử độc lập chạy trên MySQL 8.0 và đạt cả 13 script (bảng ở trên).
- **Tải lên hosting thật:** theo yêu cầu, người dùng tự tải lên và làm theo `docs/huong-dan-trien-khai.md`.
