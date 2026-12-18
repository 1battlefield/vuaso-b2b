# VựaSố – Giai đoạn 11: Thống kê và dashboard (Chart.js)

13/12/2026

## Tóm tắt

Giai đoạn 11 hoàn thành ngày 13/12/2026. Ba bảng điều khiển có khối thống kê đọc thẳng từ database: nhà cung cấp xem doanh thu (UC-S13), Buyer xem chi tiêu (UC-B15), Admin xem giá trị giao dịch toàn sàn (UC-A14), mỗi khối có biểu đồ cột theo tháng vẽ bằng Chart.js và bảng số liệu thay thế. **Không đổi lược đồ database**: website đang chạy chỉ cần tải đè file mới.

- 1 file nghiệp vụ mới `includes/stats.php`: mọi truy vấn thống kê nằm ở đây, phạm vi lấy từ `stats_scope()` (nhà cung cấp `supplier_id`, Buyer `buyer_id`, cả hai lấy từ phiên; Admin toàn sàn).
- 2 mẫu giao diện mới: `includes/layout/stats-block.php` (bộ lọc 6 / 12 / 24 tháng, các ô số, biểu đồ, bảng xếp hạng), `includes/layout/stats-chart.php` (canvas + bảng số liệu).
- Chart.js 4.6.3 đặt ở `assets/vendor/chartjs/chart.umd.min.js` (lấy từ gói npm chính thức, kèm LICENSE.md), khởi tạo bằng `assets/js/charts.js`; dữ liệu truyền qua thuộc tính `data-chart` (JSON đã mã hóa `< > & ' "`, in qua `e()`).
- Sửa trang có sẵn: `supplier/index.php`, `buyer/index.php`, `admin/index.php` (nạp khối thống kê), `includes/bootstrap.php` (nạp stats.php), `includes/layout/footer.php` (cho phép nạp đúng file Chart.js trong `assets/vendor/chartjs/`), `assets/css/app.css` (khung biểu đồ).
- Thêm `tests/stats_test.php` (27 kiểm tra, đối chiếu mọi con số với SUM / COUNT / GROUP BY viết trực tiếp) và 13 kiểm tra HTTP trong `web_test.php` (phần 16).
- 14 lần đưa code sai trở lại: cả 14 làm test FAIL (một lần phải thêm ca thử mới, bảng ở mục Kiểm thử).

| Bộ kiểm thử | Kết quả trên MariaDB 10.4.32 |
| --- | --- |
| stats_test.php (mới) | 27/27 |
| web_test.php | 230/230 khi có `--write` (217 cũ + 13 mới) |
| Các bộ còn lại | không đổi, đều đạt (bảng cuối tài liệu) |

## Use case đã làm

| Use case | Trang | Nội dung |
| --- | --- | --- |
| UC-S13 | `supplier/index.php` | Doanh thu trong kỳ và từ trước tới nay, số đơn (tổng / hoàn thành), sản lượng đã bán, nông sản bán chạy (5), biểu đồ doanh thu theo tháng. Tổng nông sản, đơn chờ, đợt dư thừa có sẵn từ Giai đoạn 5, 8 ở cùng trang. |
| UC-B15 | `buyer/index.php` | Chi tiêu trong kỳ và từ trước tới nay, số đơn, sản lượng đã mua, nhà cung cấp mua thường xuyên (5), biểu đồ chi tiêu theo tháng; lịch sử mua hàng là bảng "Đơn hàng gần đây" và trang `buyer/orders.php?status=history` có sẵn. |
| UC-A14 | `admin/index.php` | Giá trị giao dịch theo tháng, số đơn theo từng trạng thái (đủ 7), nông sản bán chạy, danh mục phổ biến (cấp 1), top nhà cung cấp. |

## Cách tính số liệu (BR34)

- **Doanh thu / chi tiêu / giá trị giao dịch = tổng `orders.total_amount` của đơn "Hoàn thành"**, xếp vào tháng của `orders.completed_at`. Đơn chờ xác nhận, đã xác nhận, đang chuẩn bị, đang giao chưa tính; đơn bị từ chối, đã hủy không bao giờ tính (đơn hủy sau khi thanh toán đã được hoàn tiền ở Giai đoạn 8).
- Mỗi trang ghi câu giải thích này ngay dưới tiêu đề khối thống kê.
- **Sản lượng** cộng `order_details.quantity` của đơn hoàn thành, riêng từng đơn vị; tấn quy đổi sang kg (1 tấn = 1.000 kg). Ô "Sản lượng" hiện đơn vị có sản lượng lớn nhất, dòng phụ liệt kê các đơn vị còn lại (ví dụ "300 trái · 200 kg").
- **Nông sản bán chạy** xếp theo tổng thành tiền dòng đơn (`line_total`) của đơn hoàn thành, gộp theo nông sản; dòng đơn RFQ không liên kết nông sản gộp theo tên đã lưu.
- **Số đơn theo trạng thái** (Admin) đếm mọi đơn theo trạng thái hiện tại, để thấy cả đơn hủy / từ chối; trang ghi rõ "Mọi đơn, theo trạng thái hiện tại".

## Quyết định tự chốt

1. **Mốc thời gian:** tháng của `completed_at` theo BR34 (không dùng ngày đặt hay ngày thanh toán). Đơn COD hoàn thành khi đã thu tiền nên ngày hoàn thành cũng là ngày có doanh thu.
2. **Khoảng thời gian:** chọn 6, 12 (mặc định) hoặc 24 tháng gần nhất, tính cả tháng hiện tại; tháng không có đơn hiện 0 để trục thời gian liên tục. Giá trị `months` khác (chữ, số khác, chuỗi SQL) về 12. Ô "từ trước tới nay" không phụ thuộc khoảng chọn.
3. **Không làm endpoint JSON riêng:** dữ liệu biểu đồ nằm trong thuộc tính `data-chart` của chính trang (yêu cầu cho phép "data-* hoặc JSON endpoint"), nên không thêm URL mới phải kiểm tra quyền; bảng số liệu dùng đúng mảng đó.
4. **Chart.js 4.6.3 bản UMD** đặt trong `assets/vendor/chartjs/` (không CDN, đúng CSP `script-src 'self'`). Footer chỉ nhận `js/*.js` và đúng file `vendor/chartjs/chart.umd.min.js`. Chỉ ba dashboard nạp Chart.js (222 KB); các trang khác không tải.
5. **Truy cập cho trình đọc màn hình:** canvas có `aria-hidden="true"`; ngay dưới là `<details>` "Bảng số liệu" (tháng, giá trị, số đơn hoàn thành) có `<caption>`; tắt JavaScript hoặc Chart.js không tải được thì bảng vẫn đủ thông tin.
6. **Danh mục phổ biến** gộp về danh mục cấp 1 (danh mục cha) theo `order_details.category_id` đã lưu lúc đặt, nên đổi danh mục nông sản sau này không làm sai số cũ.
7. **Buyer: "nhà cung cấp mua thường xuyên"** xếp theo số đơn hoàn thành rồi tới giá trị; Admin: top nhà cung cấp xếp theo giá trị.
8. Không thêm bảng tổng hợp / bộ nhớ đệm: dữ liệu đồ án nhỏ, đọc trực tiếp luôn đúng; các truy vấn đều có điều kiện theo cột đã có chỉ mục (`supplier_id`, `buyer_id`, `status`).

## Bảo mật

- Không có trang mới; ba dashboard giữ kiểm tra vai trò cũ (`require_approved_supplier`, `require_role(ROLE_BUYER)`, `require_role(ROLE_ADMIN)`).
- Phạm vi số liệu lấy từ phiên (`$me['supplier_id']`, `$me['buyer_id']`); tham số `buyer_id`, `supplier_id`… trên URL bị bỏ qua (có test).
- Truy vấn dùng PDO prepared; `LIMIT` là số nguyên ép kiểu trong code; `months` chỉ nhận 6 / 12 / 24.
- Mọi số in qua `e()`; JSON biểu đồ mã hóa `< > & ' "` rồi in qua `e()`; `charts.js` không dùng `innerHTML`.

## Chạy thử trên XAMPP

1. Import lại `database/seed.sql` (có 10 đơn hoàn thành từ tháng 7 tới tháng 12/2026).
2. Đăng nhập `dongduong@vuaso.vn` / `Vuaso@123` → "Tổng quan": khối "Thống kê bán hàng", biểu đồ doanh thu; đổi "Khoảng thời gian" sang 6 / 24 tháng → "Xem". Mở "Bảng số liệu" dưới biểu đồ.
3. Đăng nhập `nhaminh@vuaso.vn` → "Tổng quan": "Chi tiêu từ trước tới nay" bằng tổng các đơn "Hoàn thành" ở trang "Đơn hàng" (đơn đã hủy DH000012 không tính).
4. Đăng nhập `admin@vuaso.vn` → "Tổng quan": giá trị giao dịch toàn sàn, số đơn theo trạng thái, danh mục và nhà cung cấp hàng đầu.
5. Hoàn thành thêm một đơn (nhà cung cấp: xác nhận → chuẩn bị → giao → hoàn thành) rồi mở lại dashboard: cột tháng hiện tại tăng đúng tổng đơn.

## Kiểm thử

`tests/stats_test.php` tự tạo Admin, 2 Buyer, 3 nhà cung cấp, danh mục, nông sản (một nông sản bán theo tấn), cho đơn đi trọn luồng thật của Giai đoạn 8 rồi dời `completed_at` của vài đơn về 2, 5, 30 tháng trước; xóa hết khi chạy xong.

| Phần | Kiểm tra |
| --- | --- |
| 1 | `months` chỉ nhận 6 / 12 / 24; 12 tháng liên tiếp kết thúc ở tháng hiện tại |
| 2 | Có đơn ở các trạng thái hoàn thành, đã hủy, bị từ chối, chờ xác nhận, đang giao |
| 3 (UC-S13) | Đơn vào đúng tháng hoàn thành; **đơn hủy / từ chối / chờ / đang giao không vào doanh thu**; **tổng = SUM trực tiếp** (cả đơn 30 tháng trước); không lẫn đơn nhà cung cấp khác; tấn → kg; nông sản bán chạy; số đơn theo trạng thái = GROUP BY |
| 4 (UC-B15) | **Chi tiêu = SUM trực tiếp** (đơn của hai nhà cung cấp); 12 tháng = SUM có điều kiện ngày; Buyer khác thấy 0; nhà cung cấp mua thường xuyên xếp theo số đơn (cả khi nhà cung cấp ít đơn có giá trị lớn hơn) |
| 5 (UC-A14) | 12 và 24 tháng toàn sàn = SUM; tổng = SUM, số đơn = COUNT(*); trạng thái = GROUP BY; danh mục, top nhà cung cấp cộng lại bằng tổng toàn sàn, đúng thứ tự |
| 6 | JSON biểu đồ: nhãn mm/yyyy, tổng khớp; không chứa `<` `>` thô |

`web_test.php` phần 16 (13 kiểm tra, qua HTTP như trình duyệt): ở cả ba vai trò, dashboard có biểu đồ (Chart.js nạp từ `assets/`, không CDN, không script nội tuyến), mặc định 12 tháng, **tổng dữ liệu biểu đồ = tổng bảng số liệu = ô "12 tháng"**; `months=24` ra 24 tháng, `months=7` hoặc chuỗi SQL về 12; **"Chi tiêu từ trước tới nay" của Buyer = tổng các đơn "Hoàn thành" trong lịch sử đơn của chính Buyer**; Buyer khác có số riêng; thêm `buyer_id` của Buyer khác vào URL không đổi số; Buyer mở dashboard nhà cung cấp / Admin, nhà cung cấp mở dashboard Admin → 403; Admin có đủ 7 trạng thái; số toàn sàn ≥ số của một nhà cung cấp, một Buyer.

### Chứng minh test bắt được lỗi (đưa code sai trở lại rồi chạy)

Mỗi dòng: sửa đúng một chỗ, chạy test, khôi phục file (kiểm tra sha1 giống bản gốc), import lại seed.

| # | Code sai | Kết quả |
| --- | --- | --- |
| T1 | Số đơn hoàn thành đếm mọi đơn | stats_test FAIL 1 |
| T2 | Xếp doanh thu theo ngày đặt thay vì ngày hoàn thành | stats_test FAIL 1 |
| T3 | Phạm vi nhà cung cấp thành toàn sàn | stats_test FAIL 10 (lẫn số của nhà cung cấp khác) |
| T4 | Phạm vi Buyer lọc nhầm cột `supplier_id` | stats_test FAIL 4, web_test FAIL 1 (chi tiêu ≠ tổng đơn Hoàn thành trong lịch sử) |
| T5 | Tổng giá trị tính cả đơn hủy / từ chối / đang xử lý | stats_test FAIL 4, web_test FAIL 1 |
| T6 | Không quy đổi tấn sang kg | stats_test FAIL 1 |
| T7 | `months` nhận số bất kỳ | stats_test FAIL 1, web_test FAIL 1 |
| T8 | Lệch một tháng ở mốc bắt đầu | stats_test FAIL 9 |
| T9 | JSON biểu đồ không mã hóa `<` `>` | stats_test FAIL 1 |
| T10 | Buyer: nhà cung cấp mua thường xuyên xếp theo giá trị | lần đầu **không FAIL** (dữ liệu thử có nhà cung cấp nhiều đơn cũng nhiều tiền nhất); thêm ca 2 đơn nhỏ / 1 đơn lớn → stats_test FAIL 1 |
| T11 | Đếm trạng thái bỏ đơn hủy | stats_test FAIL 2 |
| T12 | Danh mục phổ biến tính cả đơn chưa hoàn thành | stats_test FAIL 1 |
| T13 | Dashboard Buyer lấy `buyer_id` từ URL | web_test FAIL 1 |
| T14 | Dữ liệu biểu đồ in vào `data-chart` không qua `e()` | web_test FAIL 6 (thuộc tính vỡ, biểu đồ không đọc được) |

Một đột biến tương đương đã bỏ: "doanh thu theo tháng tính cả đơn chưa hoàn thành" không đổi kết quả vì đơn chưa hoàn thành có `completed_at` NULL nên không vào điều kiện ngày; thay bằng T1.

### Kết quả trên database mới import (MariaDB 10.4.32, PHP 8.0.30, Apache 2.4.58)

Chạy trên đúng commit Giai đoạn 11 (git worktree riêng, `http://localhost/agri-b2b-gd9`), database xóa rồi import lại `database.sql`, `init.sql`, `seed.sql`:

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
| stats_test.php (mới) | 27/27 |
| scenarios.php | 83/83 |
| verify_erd.php | 18/18 |
| web_test.php --write (sau khi import lại seed) | 230/230 (13 kiểm tra mới ở phần 16) |
| web_test.php chỉ đọc (sau khi import lại seed) | 40/40 |
| verify_db.php chạy lại | 67/67 |

### Độ rộng trang (scrollWidth / clientWidth) và thử JavaScript

Đo trong trình duyệt tích hợp, mỗi trang nạp trong khung rộng 360, 390, 768, 1366 px (đã trừ thanh cuộn 15 px), dữ liệu seed: `admin/index.php`, `admin/index.php?months=24` (Admin), `supplier/index.php`, `?months=6` (`dongduong@vuaso.vn`), `buyer/index.php`, `?months=24` (`nhaminh@vuaso.vn`).

| Khung | scrollWidth = clientWidth | Biểu đồ đã vẽ (Chart.getChart) | Chiều rộng canvas |
| --- | --- | --- | --- |
| 360 px | 345 = 345 | có, cả 6 trang | 275 px |
| 390 px | 375 = 375 | có | 305 px |
| 768 px | 753 = 753 | có | 650 px |
| 1366 px | 1351 = 1351 | có | 599 px (cột trái) |

Trên trang thật: Buyer `nhaminh` hiện "6.150.000 đ" = 3.400.000 đ (DH000005) + 2.750.000 đ (DH000009), đơn đã hủy DH000012 không tính. Console không có lỗi JavaScript.

## Danh sách file

- Mới: `includes/stats.php`, `includes/layout/stats-block.php`, `includes/layout/stats-chart.php`, `assets/js/charts.js`, `assets/vendor/chartjs/` (chart.umd.min.js, LICENSE.md, index.html), `tests/stats_test.php`, tài liệu này.
- Sửa: `includes/bootstrap.php`, `includes/layout/footer.php`, `supplier/index.php`, `buyer/index.php`, `admin/index.php`, `assets/css/app.css`, `tests/web_test.php` (phần 16), README.md, CLAUDE.md.

Giai đoạn tiếp theo: **Giai đoạn 12** – kiểm thử tổng hợp, rà bảo mật, dữ liệu demo cho buổi chấm.
