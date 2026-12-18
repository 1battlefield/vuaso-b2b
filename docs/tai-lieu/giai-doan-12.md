# VựaSố – Giai đoạn 12: Kiểm thử tổng hợp, rà bảo mật, dữ liệu demo

13/12/2026

## Tóm tắt

Giai đoạn 12 hoàn thành ngày 13/12/2026. Không thêm chức năng mới. Việc đã làm:

- Chạy lại toàn bộ bộ kiểm thử của Giai đoạn 1–11 trên MariaDB 10.4.32 của XAMPP, database xóa và import lại.
- Thêm `tests/e2e_test.php`: một kịch bản đi trọn luồng qua HTTP như người dùng thật, từ Buyer đăng ký tới dashboard ra đúng số (29 kiểm tra).
- Thêm `tests/audit.php`: rà bảo mật tĩnh trên mã nguồn (9 kiểm tra). Sửa 38 dòng ở 14 file in số nguyên / mã cố định chưa ép kiểu mà audit tìm thấy.
- Quét giao diện 85 trang ở 360 / 390 / 768 / 1366 px với 4 vai trò (khách, Buyer, Supplier, Admin): không tràn ngang, không lỗi JavaScript.
- Seed demo thêm 6 tin nhắn (3 hội thoại mới).
- **Không đổi lược đồ database.**

| Bộ kiểm thử | Kết quả |
| --- | --- |
| e2e_test.php (mới) | 29/29 |
| audit.php (mới) | 9/9 |
| Các bộ của Giai đoạn 1–11 | đều đạt (bảng cuối tài liệu) |

## Quyết định tự chốt

1. **MySQL 8 không chạy được.** Máy có dịch vụ MySQL80 (MySQL Server 8.0, cổng 3306), nhưng tài khoản `root` có mật khẩu mà tôi không có. Tôi không dò mật khẩu và không đổi cấu hình dịch vụ. Bộ test chỉ chạy trên MariaDB 10.4.32. Giai đoạn 1–4 đã chạy đạt trên MySQL 8.0.46 (README). Cách tự chạy nằm ở mục "Chạy trên MySQL 8".
2. **Seed: không thêm đơn cũ hơn.** Seed đã có đủ cả 7 trạng thái đơn và 9 đánh giá, trong đó 1 đánh giá bị ẩn. Seed cũng có bình luận, thông báo, tin nhắn, cùng 10 đơn hoàn thành trải trên 6 tháng (từ khoảng 150 ngày trước tới nay), nên biểu đồ 6 / 12 tháng đã có nhiều cột.
   - Lý do không thêm đơn 7–12 tháng trước: tài khoản và nông sản trong seed được tạo trong khoảng 210 ngày gần đây, nên đơn cũ hơn sẽ đặt trước khi nhà cung cấp tồn tại.
   - Muốn thêm đơn cũ thì phải chèn mã đơn lớn hơn (DH000019…) với ngày cũ hơn đơn DH000001, làm sai thứ tự mã theo thời gian.
   - Thay vào đó, seed chỉ thêm 6 tin nhắn để trang Tin nhắn có nhiều hội thoại hơn.
3. **e2e_test dùng giao diện, không gọi hàm PHP.** Mọi bước đi qua form như trình duyệt: đọc token CSRF từ trang, gửi POST, đọc kết quả trong HTML. Database chỉ được đọc ở bước đối chiếu cuối, và chỉ khi có truyền DSN. Admin dùng tài khoản seed (`admin@vuaso.vn`); đổi được bằng biến môi trường `VUASO_ADMIN_EMAIL` / `VUASO_ADMIN_PASS`.
4. **audit.php kiểm tra mã nguồn, không chạy website.** Danh sách hàm được coi là an toàn khi in chỉ gồm những hàm đã đọc lại thân hàm. Audit tự báo lỗi nếu tên trong danh sách không còn tồn tại. Các số nguyên trong trang được ép `(int)` rõ ràng để audit chứng minh được, dù trước đó đã là số. Đây không phải lỗ hổng.

## Kịch bản end-to-end (tests/e2e_test.php)

```
php tests/e2e_test.php http://localhost/agri-b2b "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
```

| Bước | Kiểm tra |
| --- | --- |
| 1 | Buyer đăng ký → vào bảng điều khiển; Supplier đăng ký → trang hồ sơ "Chờ duyệt", chưa đăng nông sản được (BR02) |
| 2 | Admin tìm hồ sơ trong danh sách chờ duyệt, duyệt; Supplier mở được trang bán hàng |
| 3 | Supplier đăng nông sản (nấm, 40.000 đ/kg, MOQ 10); khách thấy ngay trên Marketplace |
| 4 | Buyer thêm địa chỉ, cho 50 kg vào giỏ, đặt hàng COD → đơn 2.000.000 đ; Supplier xác nhận → chuẩn bị → giao → hoàn thành (đã thu tiền) |
| 5 | Buyer gửi RFQ mở theo danh mục; Supplier được mời, báo giá 100 kg × 36.000 đ; Buyer xem lại rồi chấp nhận → đơn "Đã xác nhận" 3.600.000 đ; thanh toán trực tuyến mô phỏng → "Đã thanh toán", có hóa đơn; Supplier đưa tới Hoàn thành |
| 6 | Buyer đánh giá 5 và 4 sao → hồ sơ công khai "4,5", "2 đánh giá"; chấm lại bị từ chối, điểm không đổi |
| 7 | Dashboard: doanh thu Supplier = 5.600.000 đ (từ trước tới nay và 12 tháng), sản lượng 150 kg; chi tiêu Buyer = 5.600.000 đ; giá trị toàn sàn của Admin tăng đúng 5.600.000 đ; số trên dashboard = SUM trực tiếp trong database |

## Rà bảo mật lần cuối (tests/audit.php)

```
php tests/audit.php
```

| # | Kiểm tra | Kết quả |
| --- | --- | --- |
| 1 | Mọi file .php trong `buyer/`, `supplier/`, `admin/`, `account/` gọi `require_role` / `require_approved_supplier` / `require_login` đúng vai trò của thư mục (43 file) | Đạt |
| 2 | Mọi `<form method="post">` có `csrf_field()` trong cùng form (90 file được quét) | Đạt |
| 3 | Mọi trang nhận POST gọi `csrf_verify()` / `require_post()` / `csrf_valid()` | Đạt |
| 4 | Danh sách hàm an toàn chỉ gồm hàm có thật (32 hàm, mỗi hàm đã đọc lại thân) | Đạt |
| 5 | Không có giá trị nào in ra mà chưa qua `e()`, ép `(int)`, hoặc qua hàm an toàn | Đạt sau khi sửa (lần đầu báo 287 chỗ, chủ yếu là hàm an toàn chưa có trong danh sách; phần còn lại là số nguyên / mã cố định: thêm `(int)` hoặc `e()` ở 38 dòng) |
| 6 | Không có câu SQL nối `$_GET` / `$_POST` / `input()` / `query()` (cả `includes/`) | Đạt |
| 7 | PDO tắt chế độ mô phỏng prepare | Đạt |
| 8 | CSP `script-src 'self'` | Đạt |
| 9 | Không có JavaScript viết trong trang (thẻ `<script>` không có src, `onclick`…) | Đạt |

**Rà tay câu SQL có ghép biến.** Tìm mọi lời gọi `db_*` / `query` / `exec` mà câu SQL có biến PHP. Có 37 chỗ, tất cả là phần câu do chính code tạo ra:
- tên bảng hoặc tên cột lấy từ mảng cố định trong code (`$map[$type]`, khóa của `$sets`, `in_array` với danh sách trắng);
- danh sách dấu `?` (`$in`, `$placeholders`);
- điều kiện cố định (`$where`, `$from`, `$pair`, `$w`, `$stamp`, `$setHash`).

Mọi giá trị người dùng đều đi qua tham số `?`. `LIMIT` dùng số đã ép `(int)`.

**Các chỗ đã sửa** (không phải lỗ hổng: giá trị đều là số nguyên hoặc mã cố định của code, sửa để kiểm chứng được bằng audit):
- `account/messages.php`, `admin/logs.php` (điều kiện ba ngôi đặt trong ngoặc);
- `buyer/cart.php`, `buyer/checkout.php`, `buyer/orders.php`, `buyer/quotations.php`;
- `includes/rfq.php`, `includes/layout/header.php`, `includes/layout/invoice.php`;
- `marketplace/index.php`, `marketplace/product.php`;
- `supplier/orders.php` (`e($a)`), `supplier/product-edit.php`, `suppliers/view.php`.

**Chứng minh audit bắt được lỗi.** Mỗi dòng dưới đây đưa đúng một lỗi vào code, chạy audit, rồi khôi phục file (đối chiếu nội dung với bản gốc).

| # | Code sai | Kết quả |
| --- | --- | --- |
| A1 | `buyer/reviews.php` bỏ `require_role` | audit FAIL mục 1 |
| A2 | `buyer/addresses.php` bỏ `csrf_field()` trong form | audit FAIL mục 2 |
| A3 | `admin/categories.php` bỏ `csrf_verify()` | audit FAIL mục 3 |
| A4 | `buyer/reviews.php` in tên nhà cung cấp không qua `e()` | audit FAIL mục 5 |
| A5 | `admin/logs.php` nối `$_GET['action']` vào SQL | audit FAIL mục 6 |
| A6 | Bật `ATTR_EMULATE_PREPARES` | audit FAIL mục 7 |
| A7 | Thêm `<script>` nội tuyến | audit FAIL mục 9 |

Các test trước cũng đã kiểm những điểm này qua HTTP:
- `web_test.php` có 230 kiểm tra: 403/404 theo vai trò, POST không token bị chặn, XSS ở mọi ô nhập chính, chuyển hướng mở, khóa phiên…;
- `auth_test.php`, `buyer_test.php`, `social_test.php`… kiểm tra chủ sở hữu theo id lấy từ phiên.

## Giao diện: 85 trang × 4 khổ

Cách đo: dùng trình duyệt tích hợp, nạp mỗi trang trong khung rộng 360, 390, 768, 1366 px. Thanh cuộn chiếm 15 px; trang ngắn không có thanh cuộn nên số đo bằng đúng khổ. Dữ liệu là seed vừa import. Mỗi lần đo ghi lại:
- mã HTTP của trang;
- `scrollWidth` / `clientWidth`;
- số thẻ `<script>` nội tuyến;
- lỗi JavaScript bắt bằng `window.onerror` của khung.

| Vai trò | Số trang | Trang (tham số mẫu) |
| --- | --- | --- |
| Khách | 13 | trang chủ, Marketplace (có lọc), 2 trang nông sản, chợ dư thừa, mùa vụ, danh bạ, hồ sơ nhà cung cấp, đăng nhập, đăng ký (2 vai trò), 2 trang 404 cố ý |
| Buyer `bepviet@vuaso.vn` | 25 | bảng điều khiển (12 / 24 tháng), giỏ, đặt hàng, đơn (danh sách, lịch sử, 2 đơn), hóa đơn, RFQ (danh sách, chi tiết, tạo), báo giá (danh sách, chi tiết), yêu thích, đánh giá, sổ địa chỉ, hồ sơ, tài khoản, mật khẩu, thông báo, tin nhắn (danh sách, hội thoại), trang nông sản khi đăng nhập |
| Supplier `dongduong@vuaso.vn` | 23 | bảng điều khiển (12 / 6 tháng), nông sản (danh sách, thêm, sửa), dư thừa (danh sách, sửa), mùa vụ (danh sách, sửa), RFQ (danh sách, chi tiết), báo giá (danh sách, chi tiết), đơn (danh sách, 2 đơn), hóa đơn, đánh giá (2 tab), hồ sơ, sửa hồ sơ, tin nhắn, thông báo |
| Admin `admin@vuaso.vn` | 24 | tổng quan (12 / 24 tháng), người dùng (danh sách, chi tiết), nhà cung cấp (danh sách, chờ duyệt, chi tiết), danh mục, nông sản (3 tab), RFQ (danh sách, chi tiết), đơn (danh sách, bị treo, chi tiết), hóa đơn, thanh toán, đánh giá (2 tab), nội dung trang chủ, nhật ký, thông báo, tài khoản |

| Khổ | scrollWidth = clientWidth ở mọi trang |
| --- | --- |
| 360 px | 345 = 345 (trang ngắn không có thanh cuộn: 360 = 360) |
| 390 px | 375 = 375 (390 = 390) |
| 768 px | 753 = 753 (768 = 768) |
| 1366 px | 1351 = 1351 (1366 = 1366) |

Kết quả:
- Mọi trang trả 200, trừ 2 trang 404 cố ý (`marketplace/product.php?id=99999` và một slug sai).
- Không có thẻ `<script>` nội tuyến.
- Không có lỗi JavaScript.
- Console chỉ có thông báo tải tài nguyên 401 / 403 / 404 từ các trang cố ý mở sai vai trò khi đo ở các giai đoạn trước, và 401 của chuông thông báo sau khi đăng xuất.

## Chạy trên MySQL 8

Máy này không có mật khẩu `root` của dịch vụ MySQL80, nên tôi chưa chạy được. Nếu có quyền:

1. Tạo database `agri_b2b` (utf8mb4).
2. Import `database/database.sql`, `init.sql`, `seed.sql` bằng client của MySQL 8: `C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe`. Client của XAMPP không nạp được plugin `caching_sha2_password`.
3. Chạy các script trong `tests/` với DSN `mysql:host=127.0.0.1;port=3306;dbname=agri_b2b;charset=utf8mb4`, kèm user và mật khẩu.

Lược đồ chỉ dùng cú pháp chung của MySQL ≥ 8.0.16 và MariaDB ≥ 10.4. `verify_db.php` kiểm tra phiên bản và đủ 34 CHECK.

## Kết quả toàn bộ kiểm thử (MariaDB 10.4.32, PHP 8.0.30, Apache 2.4.58)

Ngày 14/12/2026, database `agri_b2b` xóa rồi import lại `database.sql`, `init.sql`, `seed.sql` (seed đã có 6 tin nhắn mới):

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
| social_test.php | 70/70 |
| stats_test.php | 27/27 |
| scenarios.php | 83/83 |
| verify_erd.php | 18/18 |
| web_test.php --write (sau khi import lại seed) | 230/230 |
| web_test.php chỉ đọc (sau khi import lại seed) | 40/40 |
| verify_db.php chạy lại | 67/67 |
| audit.php (mới) | 9/9 |
| e2e_test.php (mới, sau khi import lại seed) | 29/29 |
| verify_db.php sau e2e và import lại seed | 67/67 |

## Danh sách file

- Mới: `tests/e2e_test.php`, `tests/audit.php`, tài liệu này.
- Sửa: 14 trang và file giao diện nêu ở mục rà bảo mật (thêm `(int)` / `e()`), `database/seed.sql` (6 tin nhắn), README.md, CLAUDE.md.

Giai đoạn tiếp theo: **Giai đoạn 13**: đóng gói 2 bản zip và viết hướng dẫn triển khai.
