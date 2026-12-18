# VựaSố – Giai đoạn 9: Quản trị (Admin)

13/12/2026

## Tóm tắt

Giai đoạn 9 hoàn thành ngày 13/12/2026. Admin quản lý tài khoản (khóa / mở khóa kèm lý do), duyệt nhà cung cấp, danh mục hai cấp, kiểm duyệt nông sản, đợt dư thừa, mùa vụ, giám sát RFQ (đóng RFQ vi phạm), giám sát đơn hàng (hủy theo bảng quyền hủy, xử lý đơn bị treo), thanh toán (xác nhận chuyển khoản thay nhà cung cấp, hoàn tiền mô phỏng), nội dung trang chủ và nhật ký hoạt động. **Không đổi lược đồ database**: website đang chạy chỉ cần tải đè file mới.

- 1 file nghiệp vụ mới `includes/admin.php` (mọi hàm ghi tự kiểm tra Admin đang hoạt động bằng `admin_ctx()`, khóa dòng FOR UPDATE, ghi nhật ký, gửi thông báo).
- 10 trang mới trong `admin/`: `users.php`, `suppliers.php`, `categories.php`, `products.php`, `rfqs.php`, `orders.php`, `invoice.php`, `payments.php`, `contents.php`, `logs.php`. `admin/index.php` có thêm cảnh báo đơn bị treo và link nhật ký; menu Admin có số hồ sơ chờ duyệt.
- Dùng lại hàm của Giai đoạn 7, 8: `order_cancel()`, `payment_transfer_verify()` với vai trò admin, `rfq_lock()`, `rfq_assert_open()`, `rfq_close_open_quotes()`, `orders_list()`, phần chi tiết đơn `includes/layout/order-detail.php`, trang hóa đơn `includes/layout/invoice.php`.
- Thêm `tests/admin_test.php` (73 kiểm tra, 3 ca chạy song song), 16 kiểm tra HTTP trong `web_test.php` (phần 14).
- 15 lần đưa code sai trở lại: cả 15 làm test FAIL (bảng ở mục Kiểm thử).
- Sửa 4 lỗi tìm thấy khi làm giai đoạn này (mục "Lỗi tìm thấy"), trong đó 1 lỗi JavaScript có từ Giai đoạn 8 và 1 lỗi của script kiểm thử ERD.

| Bộ kiểm thử | Kết quả trên MariaDB 10.4.32 |
| --- | --- |
| admin_test.php (mới) | 73/73 |
| web_test.php | 185/185 khi có `--write` (169 cũ + 16 mới), 40/40 khi chỉ đọc |
| verify_db, constraints, auth_test, catalog_test, supplier_test, buyer_test, rfq_test, order_test, scenarios, verify_erd | 67, 25, 108, 105, 133, 51, 121, 135, 83, 18: không đổi, đều đạt |

## Use case đã làm

| Use case | Trang | Nội dung |
| --- | --- | --- |
| UC-A02 | `admin/users.php` | Tìm, lọc vai trò / trạng thái; khóa, mở khóa kèm lý do. Không tự khóa mình, không khóa Admin hoạt động cuối cùng. Khóa thì phiên của người đó bị hủy ở request kế tiếp (cơ chế BR03 có từ Giai đoạn 3: `auth_user()` đọc lại trạng thái mỗi request). |
| UC-A03 | `admin/suppliers.php` | Nhận `?status=pending|approved|rejected` (thông báo `supplier_resubmit`, `supplier_bank_change` của Giai đoạn 5 trỏ tới đây). Duyệt (ghi chú không bắt buộc) hoặc từ chối (bắt buộc lý do); lưu `reviewed_by`, `reviewed_at`; thông báo Supplier. Khối "Đổi tài khoản ngân hàng" đọc nhật ký `supplier.update_bank`. Số hồ sơ chờ duyệt hiện trên menu. |
| UC-A04 | `admin/users.php?id=` | Với Buyer: hồ sơ doanh nghiệp, sổ địa chỉ, 20 đơn gần nhất, tổng đã mua (đơn hoàn thành). |
| UC-A05 | `admin/categories.php` | Hai cấp; thêm, sửa, ẩn / hiện; xóa chỉ khi chưa từng được dùng (nông sản, mùa vụ, danh mục con, dòng RFQ, dòng đơn), còn lại chỉ ẩn. |
| UC-A06, A07 | `admin/products.php` | Ba tab nông sản / đợt dư thừa / mùa vụ; lọc "chỉ mục đang bị ẩn", tìm theo tên hoặc nhà cung cấp; ẩn / hiện lại kèm lý do, thông báo Supplier. |
| UC-A08 | `admin/rfqs.php` | Xem mọi RFQ, dòng hàng, báo giá và từng vòng thương lượng (chỉ xem). Đóng RFQ đang mở, bắt buộc lý do: `closed_by`, `closed_reason`, báo giá mở → "Không được chọn" (BR21), thông báo Buyer và nhà cung cấp. |
| UC-A09 | `admin/orders.php` | Mọi đơn; tab "Đơn bị treo": đơn chờ xác nhận của nhà cung cấp bị khóa hoặc không còn được duyệt. Hủy đơn theo bảng quyền hủy mục 7.1 bằng `order_cancel()` vai trò admin (bắt buộc lý do). |
| UC-A10 | `admin/payments.php`, `admin/orders.php?id=` | Danh sách thanh toán lọc trạng thái / phương thức, tổng theo trạng thái. Xác nhận chuyển khoản thay nhà cung cấp (`payment_transfer_verify()`); hủy đơn đã thanh toán thì hoàn tiền mô phỏng, hóa đơn "Đã hủy". |
| UC-A13 | `admin/contents.php` | Banner, lợi ích, quy trình, liên hệ, giới thiệu: thêm, sửa, ẩn, xóa; ảnh qua `upload_image()`; đường dẫn nút chỉ nhận đường dẫn nội bộ. |
| UC-A15 | `admin/logs.php` | Lọc theo người dùng (email / họ tên), hành động (một mã hoặc cả nhóm), khoảng ngày; 30 dòng/trang. |

UC-A01 (bảng điều khiển) có từ Giai đoạn 3, nay thêm cảnh báo đơn bị treo. UC-A11, A12 (bình luận, đánh giá) ở Giai đoạn 10; UC-A14 (thống kê, biểu đồ) ở Giai đoạn 11.

## Quyết định tự chốt

1. **Lý do bắt buộc** ở mọi thao tác tài liệu yêu cầu (khóa, từ chối hồ sơ, ẩn nội dung, đóng RFQ, hủy đơn) và, để thống nhất, cả mở khóa và hiện lại. Duyệt hồ sơ không bắt buộc (có ô ghi chú). Lý do tối đa 255 ký tự (cột `lock_reason`, `rejection_reason`, `hidden_reason`, `closed_reason`, `cancel_reason` đều VARCHAR(255)).
2. **Khóa Admin cuối cùng.** Đếm Admin *đang hoạt động*. Khi mục tiêu là Admin, hàm khóa mọi dòng Admin theo id tăng dần **trước** dòng mục tiêu; hai Admin khóa nhau cùng lúc thì người sau chờ và thấy đúng số còn lại. Thứ tự khóa đầu tiên (khóa mục tiêu trước) gây deadlock, có test (M5).
3. **Mở khóa** xóa lý do khóa, bộ đếm đăng nhập sai và thời điểm tạm khóa đăng nhập (`failed_login_count`, `login_locked_until`), gửi thông báo `account_unlocked`. Khóa không gửi thông báo (người bị khóa không đăng nhập được để đọc).
4. **Supplier bị khóa:** nông sản tự ẩn khỏi Marketplace (`supplier_visible_sql()` có từ Giai đoạn 4); đơn chờ của họ hiện ở tab "Đơn bị treo" và trên bảng điều khiển; Admin hủy kèm lý do để trả giữ chỗ. Đơn đã xác nhận trở đi của Supplier bị khóa không tự hủy: Admin quyết định từng đơn (hủy được theo bảng 7.1 khi chưa giao).
5. **Duyệt lại** chỉ áp dụng cho hồ sơ "Chờ duyệt". Muốn chặn nhà cung cấp đã duyệt: khóa tài khoản (UC-A02). Không thêm thao tác "thu hồi duyệt" vì tài liệu không có.
6. **Admin không "từ chối" đơn** (việc của Supplier ở trạng thái chờ xác nhận), chỉ hủy; bảng quyền dùng chung `order_action_denied()`. Thanh toán đang xử lý / chờ đối soát thì phải có kết quả rồi mới hủy được (giữ nguyên quy tắc Giai đoạn 8).
7. **Hoàn tiền mô phỏng** không có nút riêng: hủy đơn đã thanh toán thì `order_cancel()` đặt thanh toán "Đã hoàn tiền", hóa đơn "Đã hủy" (đã có từ Giai đoạn 8). Như vậy không có trạng thái "đã hoàn tiền nhưng đơn vẫn chạy". Trang chi tiết đơn ghi rõ trước khi hủy.
8. **Danh mục:** xóa hẳn chỉ khi chưa từng được dùng ở bất kỳ bảng nào có khóa ngoại tới nó; ngược lại báo số chỗ đang dùng và chỉ cho ẩn. Danh mục đang có danh mục con giữ ở cấp 1. Slug sinh từ tên (thêm -2, -3 khi trùng) và không đổi khi sửa tên để link cũ còn dùng được. Ẩn danh mục cha thì danh mục con cũng rời Marketplace (`category_visible_sql()` xét cả cha).
9. **Ẩn đợt dư thừa** khóa dòng nông sản trước rồi mới tới đợt (thứ tự khóa chung `products → surplus_products`).
10. **Nội dung trang chủ:** đường dẫn nút chỉ nhận đường dẫn tương đối trong website (chữ, số, `/ _ . -`, tham số và `#`), không nhận `http://`, `//`, `javascript:`, `..`, đường dẫn bắt đầu bằng `/`. Nội dung lưu nguyên văn và luôn in bằng `e()`. Ảnh banner do Admin tải lên (đường dẫn `uploads/contents/…`) hiện ở cột phải phần đầu trang chủ; ảnh minh họa mẫu trong `assets/images/banners/` không hiện để giữ bố cục Giai đoạn 4. Ảnh cũ chỉ bị xóa sau khi lưu thành công; lưu lỗi thì xóa ảnh mới vừa tải.
11. **Nhật ký** chỉ đọc, không có thao tác xóa. Mã hành động lọc phải khớp `^[a-z_]+(\.[a-z_]*)?$`, khác thì bỏ qua; ngày sai định dạng bị bỏ qua. Ký tự `%` `_` trong ô tìm được tìm như chữ thường (dùng `like_escape()` có sẵn, `ESCAPE '!'`).
12. **Trang chi tiết với id không tồn tại** trả 404 (đơn, tài khoản, nhà cung cấp, RFQ, danh mục, nội dung).
13. Thêm `admin/payments.php` vào menu Admin (`role_nav`), vì menu Giai đoạn 3 chưa có mục thanh toán.

## Lỗi tìm thấy (đã sửa)

1. **Deadlock khi hai Admin khóa nhau** (bản đầu của `admin_user_set_status`): khóa dòng mục tiêu rồi mới khóa danh sách Admin, hai giao dịch khóa ngược thứ tự. Sửa: khóa danh sách Admin theo id trước. Ca song song trong admin_test bắt được (M5).
2. **Hộp hỏi lại hiện hai lần** (lỗi có từ Giai đoạn 8): `app.js` và `order.js` cùng gắn xử lý `form[data-confirm]`, bấm "Đồng ý" thì bị hỏi lần nữa. Sửa: bỏ phần trùng ở `order.js`; `app.js` được nạp trước nên khi bấm "Hủy" thì `data-once` không khóa nút. Đã thử bằng trình duyệt (một lần hỏi; hủy thì form không gửi, nút không bị khóa).
3. **`rfq_close_open_quotes()` khóa X dòng nhà cung cấp** (`JOIN suppliers … FOR UPDATE`, cùng loại lỗi M15 của Giai đoạn 8 ở `quote_lock`): đổi thành khóa riêng dòng báo giá rồi đọc `user_id` không khóa.

4. **`verify_erd.php` hỏng trên bản checkout git của Windows** (lỗi kiểm thử có từ Giai đoạn 2): git đổi xuống dòng của `erd-0-tong-the.dot` thành CRLF, biểu thức `$` của PHP không khớp `\r`, test báo 0 bảng. Sửa: đổi CRLF về LF trước khi đọc. Mã nguồn website không bị ảnh hưởng.

## Bảo mật

- Mọi trang `admin/` gọi `require_role(ROLE_ADMIN)` (khách → trang đăng nhập, Buyer / Supplier → 403); mọi hàm ghi trong `includes/admin.php` kiểm tra lại Admin đang hoạt động theo database (`admin_ctx()`), nên Admin vừa bị khóa không ghi được dù trang đã mở sẵn.
- Mọi form ghi có `csrf_field()`, trang gọi `csrf_verify()` trước khi xử lý; GET không ghi dữ liệu.
- Mọi thao tác đọc-rồi-ghi khóa dòng FOR UPDATE; mọi thao tác ghi nhật ký `activity_logs` (15 mã hành động mới có nhãn tiếng Việt ở `ACTIVITY_LABELS`).
- Mọi chữ do người dùng nhập in bằng `e()`; không có JavaScript trong trang; JS dùng chung `app.js`, `order.js`.
- Truy vấn dùng prepared statement; phần nối chuỗi SQL chỉ là tên cột / bảng cố định chọn từ `match` hoặc mảng trong code, số trang ép kiểu `int`.
- Admin không bị khóa demo (`demo_account_locked`) khi làm chức năng quản trị; khóa demo chỉ áp dụng cho trang hồ sơ / mật khẩu như trước.

## Chạy thử trên XAMPP

1. Import lại `database/seed.sql`, đăng nhập `admin@vuaso.vn` / `Vuaso@123`.
2. Menu "Duyệt nhà cung cấp" có số hồ sơ chờ duyệt. Mở hồ sơ, từ chối không nhập lý do (báo lỗi), rồi duyệt; đăng nhập Supplier đó thấy thông báo.
3. "Người dùng" → mở một Buyer → khóa kèm lý do. Trong cửa sổ ẩn danh đang đăng nhập Buyer đó, tải lại trang: bị đưa về trang đăng nhập. Mở khóa lại.
4. Khóa một nhà cung cấp có đơn chờ xác nhận → bảng điều khiển hiện cảnh báo đơn bị treo → "Đơn hàng" tab "Đơn bị treo" → hủy kèm lý do.
5. "Nông sản" → ẩn một nông sản kèm lý do → trang Marketplace không còn nông sản đó; Supplier nhận thông báo.
6. "RFQ" → mở RFQ đang mở → đóng kèm lý do → báo giá chuyển "Không được chọn".
7. "Thanh toán" → lọc "Chờ đối soát" → mở đơn → "Đã nhận chuyển khoản" → hóa đơn xuất. Hủy đơn đó → "Đã hoàn tiền".
8. "Nội dung trang chủ" → banner đầu → tải ảnh → trang chủ hiện ảnh ở cột phải.
9. "Nhật ký" → lọc nhóm "Người dùng", khoảng ngày hôm nay.

## Kiểm thử

`tests/admin_test.php` gọi thẳng các hàm, tự tạo 2 Admin, Buyer, 2 Supplier, danh mục, nông sản, đơn, RFQ, nội dung (email đuôi `@kiemthu.vuaso.test`) và xóa hết khi chạy xong. Ca "khóa Admin cuối cùng" tạm khóa các Admin của seed rồi mở lại ở bước dọn (kể cả khi test dừng giữa chừng, nhờ `register_shutdown_function`).

| Phần | Kiểm tra |
| --- | --- |
| 1 | Buyer, Supplier gọi 7 hàm ghi của Admin: đều bị từ chối, không ghi gì; Admin đang bị khóa cũng bị từ chối |
| 2 (UC-A02) | Lý do bắt buộc, tối đa 255; khóa / mở khóa ghi nhật ký, xóa bộ đếm đăng nhập sai, thông báo; không tự khóa; **hai Admin cuối cùng khóa nhau cùng lúc: đúng một người thành công**; không khóa Admin hoạt động cuối cùng; lọc danh sách, ký tự `%` `_` |
| 3 (UC-A03) | Từ chối bắt buộc lý do; lưu người duyệt, thời điểm; nhật ký, thông báo; không duyệt hồ sơ không chờ duyệt; **hai Admin cùng duyệt: một lần thành công, một thông báo**; nhật ký đổi ngân hàng |
| 4 (UC-A05) | Không cấp 3; không chuyển danh mục có con xuống cấp 2; không xóa danh mục có con / có nông sản; ẩn → nông sản rời Marketplace, vẫn sửa được nông sản; xóa danh mục chưa dùng |
| 5 (UC-A06, A07) | Ẩn bắt buộc lý do; ẩn → rời Marketplace, Supplier không xác nhận được đơn chờ; hiện lại → xác nhận được; ẩn đợt dư thừa giữ bất biến kho; ẩn mùa vụ; thông báo |
| 6 (UC-A08) | Đóng bắt buộc lý do; closed_by, closed_reason; báo giá mở → không được chọn; thông báo hai bên; không đóng hai lần |
| 7 (UC-A09) | Đơn bị treo xuất hiện khi khóa Supplier, biến mất khi hủy; hủy bắt buộc lý do; trả giữ chỗ; Admin không "từ chối"; **hai Admin cùng hủy: một lần, giữ chỗ trả một lần**; đơn đang giao không hủy được |
| 8 (UC-A10) | Chờ đối soát không hủy được; Admin xác nhận → đã thanh toán, verified_by, hóa đơn; không đối soát hai lần; hủy đơn đã thanh toán → hoàn tiền, hóa đơn hủy, hoàn tồn kho |
| 9 (UC-A13) | 6 kiểu đường dẫn nút xấu bị từ chối; ảnh qua upload_image; ẩn, bỏ ảnh (xóa file), xóa khối; nhật ký |
| 10 (UC-A15) | Lọc người dùng, nhóm, một hành động, khoảng ngày (tổng = COUNT trực tiếp); mã lạ bị bỏ qua; phân trang; mọi hành động Admin có nhãn |

`web_test.php` phần 14 (16 kiểm tra, chạy với `--write`): 14 trang `admin/` với khách (về trang đăng nhập), Buyer và Supplier (403); Supplier gửi POST tới trang Admin kèm token hợp lệ của chính mình (403); Admin mở 14 trang (200, không lỗi PHP); POST không token (403); khóa không lý do; **khóa có lý do thì phiên đang mở của Buyer bị chặn ở request kế tiếp**; lý do chứa `<script>` hiện dạng chữ; không tự khóa; nhật ký có khóa và mở khóa; đường dẫn nút ra ngoài bị từ chối; khối nội dung chứa `<script>` hiện ở trang chủ dạng chữ; xóa danh mục đang dùng bằng POST tự dựng bị từ chối; ẩn không lý do bị từ chối; id không tồn tại trả 404.

### Chứng minh test bắt được lỗi (đưa code sai trở lại rồi chạy)

Mỗi dòng: sửa đúng một chỗ, chạy test, khôi phục file (kiểm tra sha1 giống bản gốc), import lại seed.

| # | Code sai | Kết quả |
| --- | --- | --- |
| M1 | `admin_ctx()` nhận mọi người dùng đang hoạt động (bỏ điều kiện vai trò admin) | admin_test FAIL 3: Buyer, Supplier gọi được cả 7 hàm ghi |
| M2 | `admin_reason()` nhận lý do rỗng | admin_test FAIL 2, web_test FAIL 3 (khóa / ẩn không lý do) |
| M3 | Bỏ chặn Admin tự khóa mình | admin_test FAIL 2, web_test FAIL 1 |
| M4 | Bỏ chặn khóa Admin hoạt động cuối cùng | admin_test FAIL 1: hai Admin cuối khóa nhau đều thành công |
| M5 | Khóa dòng mục tiêu trước danh sách Admin (thứ tự cũ) | admin_test FAIL 1: deadlock 1213 ở ca song song |
| M6 | Duyệt hồ sơ không ở trạng thái chờ duyệt | admin_test FAIL 2 (kể cả hai Admin cùng duyệt đều "ok") |
| M7 | Cho tạo danh mục cấp 3 | admin_test FAIL 1 |
| M8 | Bỏ chặn xóa danh mục đang được dùng | admin_test FAIL 1 (lỗi khóa ngoại 1451 lọt ra người dùng) |
| M9 | Ẩn nội dung không thông báo nhà cung cấp | admin_test FAIL 2 |
| M10 | Admin đóng RFQ không chuyển báo giá mở (BR21) | admin_test FAIL 1 |
| M11 | Nhận đường dẫn nút bất kỳ | admin_test FAIL 1 (5 kiểu đường dẫn xấu lọt), web_test FAIL 1 |
| M12 | Nhật ký bỏ qua bộ lọc hành động | admin_test FAIL 2 |
| M13 | `admin/users.php` chỉ gọi `require_login()` | web_test FAIL 2: Buyer, Supplier mở được (200), Supplier gửi POST khóa được |
| M14 | `admin/users.php` bỏ `csrf_verify()` | web_test FAIL 3: POST không token được nhận |
| M15 | Trang chủ in tiêu đề khối lợi ích không qua `e()` | web_test FAIL 1: thẻ `<script>` chạy |

M13–M15 chạy lần hai sau khi lần đầu trùng lúc đang sửa trang của Giai đoạn 10 (kết quả lần đầu không dùng); lần hai web_test đã có cả phần 15 (217 kiểm tra).

### Kết quả trên database mới import (MariaDB 10.4.32, PHP 8.0.30, Apache 2.4.58)

Chạy trên bản đúng commit Giai đoạn 9 (git worktree riêng ở `C:\xampp\htdocs\agri-b2b-gd9`, Apache phục vụ `http://localhost/agri-b2b-gd9`), database xóa rồi import lại `database.sql`, `init.sql`, `seed.sql`:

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
| scenarios.php | 83/83 |
| verify_erd.php | 18/18 (sau khi sửa lỗi 4 bên dưới; lần đầu 16/18 trên bản checkout) |
| web_test.php --write (sau khi import lại seed) | 185/185 |
| web_test.php chỉ đọc (sau khi import lại seed) | 40/40 |
| verify_db.php chạy lại | 67/67 |

### Độ rộng trang (scrollWidth / clientWidth)

Đo trong trình duyệt tích hợp, mỗi trang nạp trong khung rộng 360, 390, 768, 1366 px (đã trừ thanh cuộn 15 px), đăng nhập Admin, dữ liệu seed. 21 trang: `admin/index.php`, `users.php`, `users.php?id=3`, `suppliers.php?status=pending`, `suppliers.php?id=1`, `categories.php`, `categories.php?edit=1`, `products.php` (3 tab), `orders.php`, `orders.php?status=stuck`, `orders.php?id=1`, `payments.php`, `rfqs.php`, `rfqs.php?id=1`, `contents.php`, `contents.php?edit=1`, `logs.php`, `invoice.php?id=1` và trang chủ.

| Khung | scrollWidth = clientWidth ở cả 21 trang |
| --- | --- |
| 360 px | 345 = 345 |
| 390 px | 375 = 375 |
| 768 px | 753 = 753 |
| 1366 px | 1351 = 1351 |

Không có lỗi trong console; không có thẻ `<script>` nội tuyến (CSP). Bảng dài nằm trong `.table-responsive`, tab dùng `flex-nowrap overflow-auto`.

## Danh sách file

- Mới: `includes/admin.php`, `admin/users.php`, `suppliers.php`, `categories.php`, `products.php`, `rfqs.php`, `orders.php`, `invoice.php`, `payments.php`, `contents.php`, `logs.php`, `tests/admin_test.php`, tài liệu này.
- Sửa: `includes/bootstrap.php` (nạp admin.php), `includes/labels.php` (15 nhãn nhật ký), `includes/site.php` (menu Thanh toán), `includes/layout/header.php` (số hồ sơ chờ duyệt), `includes/order.php` (câu thông báo khi Admin xác nhận chuyển khoản), `includes/rfq.php` (`rfq_close_open_quotes` không khóa dòng nhà cung cấp), `admin/index.php`, `index.php` (ảnh banner tải lên), `assets/css/app.css`, `assets/js/order.js`, `tests/web_test.php` (phần 14), README.md, CLAUDE.md.

Giai đoạn tiếp theo: **Giai đoạn 10** – thông báo (chuông, AJAX), hỏi đáp trên nông sản, nhắn tin Buyer–Supplier, đánh giá đơn hoàn thành, Admin ẩn bình luận / đánh giá.
