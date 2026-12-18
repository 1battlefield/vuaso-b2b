# VựaSố – Giai đoạn 8: Giỏ hàng, đặt hàng, quản lý đơn, thanh toán, hóa đơn

12/12/2026

## Tóm tắt

Giai đoạn 8 hoàn thành ngày 12/12/2026. Buyer thêm nông sản vào giỏ, đặt hàng (giỏ nhiều nhà cung cấp tách thành nhiều đơn), theo dõi và hủy đơn, thanh toán mô phỏng (COD, chuyển khoản, cổng trực tuyến), xem và in hóa đơn. Supplier xác nhận, từ chối, chuyển trạng thái, hủy đơn, đối soát chuyển khoản, xem lịch sử bán hàng. **Không đổi lược đồ database**: website đang chạy chỉ cần tải đè file mới.

- 1 file nghiệp vụ mới `includes/order.php`; 5 trang Buyer (`buyer/cart.php`, `checkout.php`, `orders.php`, `payment.php`, `invoice.php`); 2 trang Supplier (`supplier/orders.php`, `invoice.php`); 2 phần dùng chung (`includes/layout/order-detail.php`, `invoice.php`); `assets/js/order.js`.
- Sửa 3 chỗ code cũ lệch tài liệu (mục A dưới đây), có test.
- Thêm `tests/order_test.php` (135 kiểm tra, 14 ca chạy song song bằng tiến trình con), `tests/lib/invariants.php` (bất biến kho, dùng chung với verify_db), 31 kiểm tra HTTP trong `web_test.php` (phần 13), 2 kiểm tra trong supplier_test và catalog_test.
- 15 lần đưa code sai trở lại: 14 lần làm test FAIL, 1 lần không (M13, có giải thích) (bảng ở mục Kiểm thử).
- Bổ sung 13/12/2026 (trước khi sang Giai đoạn 9): 6 ca đồng thời còn thiếu của mục D và ca giỏ tối đa 50 dòng; hai ca mới bắt được 2 lỗi, đã sửa (mục "Lỗi đồng thời").

| Bộ kiểm thử | Kết quả trên MariaDB 10.4.32 |
| --- | --- |
| order_test.php (mới) | 135/135 |
| web_test.php | 169/169 khi có `--write` (138 cũ + 31 mới), 40/40 khi chỉ đọc |
| verify_db.php | 67/67 (65 cũ: thay 4 kiểm tra giữ chỗ/trừ kho bằng 6 bất biến của mục C) |
| catalog_test.php, supplier_test.php | 105/105 (+1), 133/133 (+1) |
| constraints, auth_test, buyer_test, rfq_test, scenarios, verify_erd | 25, 108, 51, 121, 83, 18: không đổi, đều đạt |

## A. Ba chỗ code cũ lệch tài liệu (đã báo trước khi sửa, đã được đồng ý)

1. **Một cách tính "có thể đặt" cho mọi nơi.** Trước đây trang chi tiết (`pricing_quote`), thẻ nông sản, RFQ và sàn tồn kho BR35 mỗi nơi tính một kiểu; số dư của đợt dư thừa *sắp diễn ra* hoặc *bị Admin ẩn* vẫn bị bán theo giá thường, trái BR09 ("phần số dư chưa bán được dành riêng cho đợt tới khi đợt kết thúc"). Nay chỉ có một hàm `stock_position()` trong `includes/pricing.php` (và hai biểu thức SQL cùng định nghĩa `stock_held_sql()`, `stock_pool_sql()`):

   | Đại lượng | Công thức | Dùng ở |
   | --- | --- | --- |
   | available | tồn kho − giữ chỗ | sàn BR35 cộng thêm pool |
   | pool | min(còn lại − giữ chỗ của đợt chưa kết thúc, available) | phần dành riêng cho đợt |
   | free | available − pool | báo giá RFQ (`quote_accept`), gợi ý RFQ |
   | orderable | đợt đang bán được: available; đợt sắp diễn ra / bị ẩn: free | trang chi tiết, thẻ Marketplace, yêu thích, giỏ, đặt hàng |

   **Con số hiển thị thay đổi:** chỉ ở nông sản có đợt sắp diễn ra hoặc bị ẩn. Dữ liệu mẫu: cà rốt Đà Lạt loại 2 (tồn 3.000 kg, đợt sắp diễn ra 1.000 kg) trước hiện "Có thể đặt 3.000 kg", nay hiện 2.000 kg. Nông sản có đợt đang hiệu lực (cà chua, thanh long, xoài) không đổi. catalog_test có thêm kiểm tra này; bộ so sánh độc lập của catalog_test trừ phần đợt chưa bán được.
2. **Đợt dư thừa về 0 thì kết thúc ngay.** Xác nhận đơn làm `remaining_quantity = 0` thì đặt `is_closed = 1`, `closed_at = NOW()` (BR11). Quy tắc hoàn số dư khi hủy đơn **đã xác nhận** (chọn một cách, có test):

   | Đợt lúc hủy | Tồn kho | Số dư `remaining_quantity` |
   | --- | --- | --- |
   | Chưa kết thúc (is_closed = 0 và end_at > NOW()) | hoàn | hoàn phần giá dư thừa của đơn |
   | Đã kết thúc sớm, hết hạn, hoặc kết thúc vì về 0 | hoàn | không hoàn, đợt vẫn kết thúc; phần đó trở về tồn kho bán giá thường |

   Hủy hoặc từ chối đơn **chờ xác nhận** chỉ trả giữ chỗ (nông sản và đợt), không đụng tồn kho và số dư. Câu trong tài liệu Giai đoạn 1 "hoàn lại tồn kho và số dư" (bảng 7.1) được hiểu theo bảng trên, khớp BR26 "đợt đã hết hạn hoặc đã kết thúc sớm thì vẫn kết thúc".
3. **Thứ tự khóa khi hủy đơn RFQ.** `order_lock(..., true)` đọc `quotation_id → rfq_id` trước (hai cột không đổi sau khi tạo đơn), khóa `rfqs → quotations → rfq_items`, rồi mới khóa đơn và kiểm tra lại trạng thái trong khóa.

Thứ tự khóa chung của mọi hàm ghi: `carts → rfqs → quotations → rfq_items → orders → payments → products (id tăng dần) → surplus_products (id tăng dần)`. Đặt hàng khóa hết nông sản rồi mới tới đợt dư thừa (bản mẫu `tests/lib/nghiep_vu.php` khóa xen kẽ; đã đổi).

## B. Các điểm tự chốt

1. Giỏ nhiều nhà cung cấp: một transaction, mỗi nhà cung cấp một đơn; **một dòng lỗi thì rollback tất cả**, báo lỗi theo từng dòng, giỏ giữ nguyên.
2. Giá: `cart_items.added_unit_price` lưu đơn giá bình quân lúc thêm/sửa; giỏ cảnh báo khi đơn giá bình quân hiện tại khác (so sau khi làm tròn tới đồng). Trang đặt hàng gửi kèm "số lượng|thành tiền" của từng dòng đúng như đã hiện; server tính lại, khác (làm tròn tới đồng) thì không đặt, rollback, rồi lưu giá mới vào giỏ. Lần bấm sau phải là trang đã hiện giá mới; giá đổi thêm lần nữa thì báo lại, không tự đặt. Giá gửi lên chỉ để so, không bao giờ dùng để tính.
3. **Thống nhất với Giai đoạn 7:** nông sản tạm ngừng (paused) vẫn xác nhận được đơn đã đặt; bị Admin ẩn (`is_hidden`) thì Supplier không xác nhận được, chỉ từ chối; Buyer vẫn hủy được. Giống `quote_accept()`.
4. Supplier bị khóa hoặc hết duyệt: không thao tác được đơn (`supplier_ctx()`); Buyer vẫn hủy được đơn chờ. **Ghi chú cho Giai đoạn 9:** Admin cần xử lý đơn chờ của Supplier bị khóa (các đơn này đang giữ chỗ tồn kho), ví dụ hủy kèm lý do; hàm `order_cancel()` đã nhận vai trò admin.
5. Hủy đơn RFQ: trừ lại `fulfilled_quantity` của dòng RFQ; RFQ còn mở thì vẫn mở, đã chốt đủ / đóng / hết hạn thì giữ nguyên trạng thái (có test cả ba).
6. Thanh toán mô phỏng: số tiền luôn lấy từ `orders.total_amount` ở server; trang cổng kiểm tra giao dịch thuộc đơn của Buyer đang đăng nhập, đơn đã xác nhận (BR29), giao dịch còn "Đang xử lý". Không tham số nào trên URL hay form quyết định số tiền hoặc kết quả mà không kiểm tra lại. Không có ô nhập thẻ. Tài khoản nhận chuyển khoản mô phỏng lấy từ khóa `payment` trong config (thiếu khóa thì dùng mặc định). Mã giao dịch Buyer nhập: 6–30 ký tự chữ không dấu, số, gạch ngang (lưu chữ hoa). Mã cổng: `VSP` + 12 ký tự hex.
7. Giỏ: `qty_parse()` (không nhận "1.000", kèm lời nhắc), đơn vị đếm không nhận số lẻ (BR08), MOQ và số có thể đặt báo ngay trên giỏ và chặn lúc đặt. Tài liệu Giai đoạn 1 không có quy tắc "bội số" nên không thêm. Thêm cùng nông sản thì cộng vào dòng cũ. Tối đa 50 dòng. Dòng của nông sản không còn hiện công khai chỉ bỏ được.
8. **Hóa đơn được tạo đúng một lần, ngay khi thanh toán chuyển "Đã thanh toán"** (BR30): trực tuyến – cổng trả "Thành công"; chuyển khoản – Supplier hoặc Admin xác nhận đã nhận tiền; COD – Supplier chuyển đơn "Hoàn thành" kèm xác nhận đã thu tiền. Số hóa đơn `HD-YYYYMM-NNNNN`: tháng lấy theo `issued_at` (= thời điểm thanh toán thành công, giờ +07:00), NNNNN = id hóa đơn; gán trong cùng transaction và không đổi sau đó. Hủy đơn đã thanh toán: thanh toán "Đã hoàn tiền (mô phỏng)", hóa đơn "Đã hủy" (`voided_at`), không xóa, số giữ nguyên.
9. Đặt hàng hai lần: mã form dùng một lần trong phiên (bấm hai lần, F5 → chuyển tới danh sách đơn, báo "đã được đặt trước đó"). Cùng Buyer đặt cùng giỏ từ **hai phiên khác nhau**: mã form trong phiên không chặn được, nên `order_place()` khóa dòng `carts` trước, đọc dòng giỏ bằng câu đọc có khóa (bản mới nhất), so chữ ký giỏ (id dòng + số lượng) với trang đã hiện, và xóa các dòng đã đặt trong cùng transaction: phiên thứ hai thấy "Giỏ hàng đang trống" hoặc "vừa thay đổi".
10. Admin: các hàm nhận vai trò admin (hủy, đối soát); trang quản trị đơn ở Giai đoạn 9. Đánh giá đơn hoàn thành ở Giai đoạn 10, biểu đồ ở Giai đoạn 11.

## C. Bất biến về kho (`tests/lib/invariants.php`)

Thiết kế: **`products.reserved_quantity` GỒM CẢ phần giá dư thừa** của các đơn chờ xác nhận; `surplus_products.reserved_quantity` chỉ là phần giá dư thừa của đợt đó.

| # | Bất biến |
| --- | --- |
| C1 | 0 ≤ products.reserved_quantity ≤ stock_quantity |
| C2 | 0 ≤ surplus_products.reserved_quantity ≤ remaining_quantity |
| C3 | products.reserved_quantity = tổng số lượng các dòng đơn "Chờ xác nhận" của nông sản (gồm cả phần giá dư thừa) |
| C4 | surplus_products.reserved_quantity = tổng phần giá dư thừa của các đơn "Chờ xác nhận" của đợt |
| C5 | stock_deducted = 1 ở mọi dòng của đơn Đã xác nhận / Đang chuẩn bị / Đang giao / Hoàn thành; = 0 ở đơn Chờ xác nhận / Bị từ chối / Đã hủy |
| C6 | Đợt chưa kết thúc: còn lại = số dư − đã bán; đợt đã kết thúc: còn lại ≤ số dư − đã bán (theo bảng A2) |

`verify_db.php` chạy cả 6 (thay 4 kiểm tra cũ); `order_test.php` chạy lại sau mỗi mục và sau mỗi ca đồng thời, chỉ trên nông sản của nhà cung cấp thử.

## Trạng thái đơn và quyền hủy

Theo mục 7.1 tài liệu Giai đoạn 1, hàm duy nhất `order_action_denied($role, $action, $order)` quyết định cho cả trang (hiện nút) và hàm ghi (kiểm tra lại trong khóa):

| Thao tác | Ai | Từ | Sang | Điều kiện thêm |
| --- | --- | --- | --- | --- |
| Đặt hàng | Buyer | (mới) | pending | giữ chỗ (BR24) |
| confirm | Supplier của đơn | pending | confirmed | trừ tồn kho và số dư có điều kiện, gỡ giữ chỗ; nông sản bị ẩn thì chặn |
| reject | Supplier của đơn | pending | rejected | bắt buộc lý do; trả giữ chỗ |
| prepare | Supplier | confirmed | preparing | |
| ship | Supplier | preparing | shipping | đơn trả trước phải "Đã thanh toán" (BR28) |
| complete | Supplier | shipping | completed | COD phải xác nhận đã thu tiền → thanh toán "Đã thanh toán" + hóa đơn |
| cancel | Buyer | pending; confirmed khi Chưa thanh toán/Thất bại | cancelled | lý do bắt buộc trừ khi đơn đang chờ (ghi lý do mặc định) |
| cancel | Supplier | confirmed, preparing | cancelled | bắt buộc lý do |
| cancel | Admin | pending, confirmed, preparing | cancelled | bắt buộc lý do |

Không ai hủy được khi thanh toán "Đang xử lý" hoặc "Chờ đối soát", và từ "Đang giao" trở đi. order_test kiểm toàn bộ 1.764 tổ hợp (7 trạng thái × 7 trạng thái thanh toán × 2 phương thức × 3 vai trò × 6 thao tác) với bảng 7.1 viết lại độc lập trong test, cộng các lần gọi thật cho từng cặp không cho phép (báo lỗi, dữ liệu không đổi).

Thanh toán: unpaid → processing (mở cổng) → paid / failed; unpaid → pending_verification (báo chuyển khoản) → paid / failed (đối soát); unpaid (COD) → paid khi hoàn thành; failed → bản ghi thanh toán mới; unpaid/failed → cancelled khi đơn bị từ chối/hủy; paid → refunded khi đơn bị hủy.

## Các trang

| Trang | Nội dung |
| --- | --- |
| `marketplace/product.php` | Form "Thêm vào giỏ" cho Buyer khi nông sản còn hàng (khách và Supplier không thấy) |
| `buyer/cart.php` | Giỏ nhóm theo nhà cung cấp; đổi số lượng, bỏ dòng; giá tách dòng (dư thừa / bậc / niêm yết), cảnh báo đổi giá, lỗi MOQ / vượt số có thể đặt |
| `buyer/checkout.php` | Địa chỉ trong sổ địa chỉ, phương thức, ghi chú cho từng nhà cung cấp, tổng từng đơn; lỗi theo dòng khi không đặt được |
| `buyer/orders.php` | Danh sách lọc trạng thái, tab Lịch sử; `?id=` chi tiết (dòng, lịch sử trạng thái, thanh toán, hóa đơn), hủy, mở cổng trực tuyến, chuyển khoản (tài khoản mô phỏng, nội dung = mã đơn, nhập mã giao dịch) |
| `buyer/payment.php` | Cổng mô phỏng: mã giao dịch, số tiền, hai nút Thành công / Thất bại |
| `supplier/orders.php` | Danh sách, tab "Lịch sử bán hàng" (UC-S12); chi tiết: xác nhận, từ chối, chuẩn bị, giao, hoàn thành (COD: ô "đã thu đủ"), hủy, đối soát chuyển khoản |
| `buyer/invoice.php`, `supplier/invoice.php` | Hóa đơn của đúng một đơn (bản chụp bên bán/bên mua, dòng đơn, lần thanh toán), dấu "ĐÃ HỦY" khi voided, nút In (`order.js`), CSS `@media print` ẩn menu, chân trang, nút |

Khối "Đơn hàng đã tạo" ở `buyer/rfqs.php`, `buyer/quotations.php`, `supplier/quotations.php` và bảng "Đơn hàng gần đây" ở hai bảng điều khiển nay có link tới trang đơn.

## Bảo mật

- BR04: `order_find()`/`order_lock()` lọc theo `buyer_id`/`supplier_id` lấy từ phiên; đơn, hóa đơn, giao dịch, dòng giỏ, địa chỉ của người khác trả 404 ở trang và "Không tìm thấy" ở hàm.
- CSRF ở mọi form POST (giỏ, đặt hàng, hủy, thanh toán, cổng, xử lý đơn, đối soát). GET kèm `action` không ghi gì. Sai vai trò: 403.
- XSS: ghi chú đơn, lý do từ chối/hủy, mã giao dịch, tên người nhận và địa chỉ (bản chụp), các trang hóa đơn đều in qua `e()`. Không có JavaScript trong trang (nút In, hỏi lại khi hủy, chống bấm hai lần đều ở `assets/js/order.js`).
- Trang hóa đơn chỉ đọc đơn đã qua kiểm tra chủ sở hữu, không in thông tin ngoài đơn đó.
- Tài khoản demo vẫn đặt hàng và thanh toán được ở production (cần cho buổi chấm); không có gì liên quan tới `demo_account_locked()`.

## Lỗi đồng thời tìm thấy khi chạy test (đã sửa trước khi giao)

1. `cart_lock()` ban đầu chạy `INSERT IGNORE INTO carts` rồi `SELECT … FOR UPDATE`. Với giỏ đã có, `INSERT IGNORE` lấy khóa S trên dòng trùng; hai phiên cùng giữ S rồi cùng xin X → deadlock (MariaDB báo 1213). Sửa: khóa dòng có sẵn trước, chỉ INSERT khi chưa có giỏ.
2. Sau khi sửa (1), hai phiên của cùng Buyer vẫn tạo được hai lần đơn: `buyer_ctx()` là câu đọc thường nên tạo snapshot REPEATABLE READ *trước* khi chờ khóa giỏ; phiên thứ hai có khóa rồi vẫn đọc `cart_items` theo snapshot cũ. Sửa: mọi lần đọc dòng giỏ và dòng nông sản sau khi khóa đều là câu đọc có khóa (`FOR UPDATE`, đọc bản mới nhất). Ca "Cùng Buyer đặt cùng giỏ từ 2 phiên" là bằng chứng (M1, M13 ở bảng dưới).
3. *(bổ sung 13/12)* Đặt hàng đúng lúc Supplier ngừng kinh doanh: cờ "hiện công khai" (`order_product_rows()`) là câu đọc thường nên thấy snapshot cũ, đơn được tạo trên nông sản vừa `archived`. Sửa: trong `order_place()` câu này đọc có khóa (`LOCK IN SHARE MODE`), thấy bản mới nhất của nông sản, nhà cung cấp, tài khoản, danh mục.
4. *(bổ sung 13/12, lỗi của Giai đoạn 7)* Đặt từ giỏ cùng lúc chấp nhận báo giá cùng nông sản: `quote_lock()` chạy `SELECT q.* … JOIN suppliers … FOR UPDATE` nên khóa X cả dòng `suppliers` trước khi khóa `products`; đặt hàng giữ `products` rồi xin khóa S trên `suppliers` (khóa ngoại khi INSERT `orders`) → deadlock 1213. Sửa: chỉ khóa dòng `quotations`, đọc tên/user của nhà cung cấp bằng câu riêng không khóa. Hệ quả tốt thêm: thao tác báo giá không còn chặn Supplier lưu hồ sơ. rfq_test vẫn 121/121.

## Chạy thử trên XAMPP

Đăng nhập `bepviet@vuaso.vn` (Buyer), `dongduong@vuaso.vn` (Supplier), mật khẩu `Vuaso@123`:

1. Buyer mở nông sản "Cà chua beef Đà Lạt" → nhập 150 → "Thêm vào giỏ". Giỏ hiện tách dòng giá dư thừa / giá bậc.
2. Thêm một nông sản của nhà cung cấp khác → "Tiến hành đặt hàng" → chọn địa chỉ, phương thức "Thanh toán trực tuyến", ghi chú → "Đặt 2 đơn". Trang chi tiết nông sản: "Có thể đặt" giảm đúng số vừa giữ chỗ.
3. Supplier `dongduong` → **Đơn hàng** → mở đơn → "Xác nhận đơn (trừ tồn kho)".
4. Buyer → **Đơn hàng** → mở đơn → "Thanh toán trực tuyến" → cổng mô phỏng → "Thanh toán thành công" → có số hóa đơn → mở hóa đơn → "In hóa đơn".
5. Supplier → "Chuyển sang Đang chuẩn bị" → "Đang giao" → "Hoàn thành đơn". Với đơn COD, phải đánh dấu "Đã giao hàng và thu đủ …" thì mới hoàn thành và có hóa đơn.
6. Chuyển khoản: Buyer chọn "Chuyển khoản", sau khi đơn được xác nhận nhập mã giao dịch (ví dụ `FT-2026-0001`); Supplier bấm "Đã nhận chuyển khoản" hoặc "Chưa nhận được".
7. Hủy: Buyer hủy đơn chờ (không cần lý do) hoặc đơn đã xác nhận chưa trả tiền (cần lý do); Supplier hủy đơn đã thanh toán → thanh toán "Đã hoàn tiền (mô phỏng)", hóa đơn "Đã hủy".

Cập nhật hosting: tải đè các file mới từ `vuaso-upload-hosting.zip` (bỏ qua thư mục `install/`, giữ `config/config.local.php`, `storage/`, `uploads/`). Không có câu ALTER nào. Không cần thêm khóa `payment` vào `config.local.php` (thiếu thì dùng tài khoản mô phỏng mặc định).

## Kiểm thử

```
php tests/order_test.php "mysql:host=127.0.0.1;port=3307;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/web_test.php http://localhost/agri-b2b --write
```

`order_test.php` gọi thẳng các hàm trong `includes/order.php`; tạo danh mục thử, 3 Buyer, 3 Supplier (email `@kiemthu.vuaso.test`) và xóa hết khi chạy xong (đơn, thanh toán, hóa đơn, giỏ, RFQ, thông báo, nhật ký của Admin về các đơn thử). Phần đồng thời gọi lại chính file đó bằng `--child=`, mỗi tiến trình một kết nối riêng, giờ bắt đầu chung.

| Nhóm | Số kiểm tra | Nội dung chính |
| --- | --- | --- |
| 1. Giỏ hàng | 11 | "1.000", số lẻ với thùng, 0/chữ/số âm, cộng dòng cũ, giá lưu lúc thêm, nhóm theo nhà cung cấp, dòng dưới MOQ chặn cả lần đặt, Buyer khác sửa/xóa dòng giỏ, nông sản tạm ngừng chỉ bỏ được, tối đa 50 dòng (dòng thứ 51 bị chặn, cộng vào dòng cũ vẫn được) |
| 2. Ví dụ giữ chỗ mục 8.4 | 12 | Đủ 7 bước (100/0/100 → … → 100/0/100), lý do có `<script>` lưu nguyên văn, lịch sử trạng thái, thông báo, bất biến |
| 3. Đợt dư thừa | 14 | 100 × 10.000 + 50 × 12.000 = 1.600.000 đ, giữ chỗ 150/100, Buyer khác chỉ còn giá bậc, về 0 thì kết thúc, bảng A2 đủ 4 trường hợp (về 0, còn mở, kết thúc sớm, hết hạn), hủy đơn chờ trả giữ chỗ cả hai, đợt sắp diễn ra giữ riêng số dư, bất biến |
| 4. Giá đổi | 4 | Giá tăng sau khi xem, giá mới lưu vào giỏ sau rollback, giá đổi lần nữa vẫn báo lại, bấm lại với giá đang hiện thì đặt được |
| 5. Nhiều nhà cung cấp | 7 | Một dòng hết hàng → không đơn nào, không giữ chỗ, giỏ giữ nguyên; tách 2 đơn, mã DH, ghi chú từng NCC, bản chụp tên và địa chỉ, thanh toán unpaid, bất biến |
| 6. Trạng thái và quyền hủy | 18 | 1.764 tổ hợp đối chiếu bảng 7.1; gọi thật 6 cặp không cho phép; xác nhận hai lần; không nhảy cóc; COD giao khi chưa thu; Đang giao không ai hủy; COD hoàn thành cần "đã thu tiền" → hóa đơn; Admin hủy |
| 7. Trực tuyến và hóa đơn | 17 | BR29, BR28, sai phương thức, mã VSP, số tiền = tổng đơn, Đang xử lý không ai hủy, Buyer khác gửi kết quả, Thất bại, gửi lại kết quả, thanh toán lại tạo bản ghi mới, số hóa đơn theo `issued_at`, bản chụp hai bên, F5 không tạo thêm, hoàn tiền + hóa đơn Đã hủy giữ số, hóa đơn thứ hai bị chặn |
| 8. Chuyển khoản | 15 | BR29, 4 mã giao dịch sai, Buyer khác, Chờ đối soát không ai hủy, NCC khác / Buyer không đối soát được, Chưa nhận → bản ghi mới, Admin xác nhận, đối soát lần hai, trả trước hoàn thành không tạo hóa đơn thứ hai |
| 9. Ẩn, tạm ngừng, khóa | 7 | Tạm ngừng vẫn xác nhận, bị ẩn chỉ từ chối, Supplier bị khóa / hết duyệt không thao tác được, Buyer vẫn hủy đơn chờ |
| 10. BR04 | 4 | `order_find` theo vai trò, Buyer/Supplier khác thao tác đơn, địa chỉ của người khác, phương thức lạ |
| 11. Đơn RFQ | 6 | Hủy khi RFQ còn mở, đã chốt đủ, đã hết hạn: trừ `fulfilled_quantity`, trạng thái RFQ giữ nguyên; hoàn tồn kho |
| 12. Đồng thời | 20 | Hai Buyer đặt 80/100 kg; Supplier xác nhận ở 2 tab; Buyer hủy ở 2 thiết bị; cùng Buyer đặt cùng giỏ từ 2 phiên; cổng "Thành công" lúc Buyer hủy; mở cổng lúc Buyer hủy; "Đã nhận chuyển khoản" lúc Buyer hủy; đặt hàng lúc Supplier giảm tồn kho; bất biến sau từng ca; Supplier xác nhận đúng lúc Buyer hủy đơn chờ; bấm "Thành công" ở cổng hai lần cùng lúc; đặt hàng đúng lúc Supplier tạm ngừng / ngừng kinh doanh; đợt hết hạn giữa lúc xem và lúc đặt; đặt giá dư thừa đúng lúc kết thúc sớm đợt; đặt từ giỏ cùng lúc chấp nhận báo giá cùng nông sản |

Phần 13 mới của `web_test.php` (chỉ chạy với `--write`, 31 kiểm tra): form Thêm vào giỏ chỉ cho Buyer; POST không token 403 (giỏ, đặt hàng, xác nhận, cổng); GET kèm `action` không ghi; "1.000"; cộng dòng cũ; Buyer khác sửa/xóa dòng giỏ; sai vai trò 403; sửa thành tiền gửi lên thành 1 đ bị từ chối; gửi lại form đặt hàng; XSS ở ghi chú, địa chỉ, lý do hủy/từ chối; Buyer/NCC khác 404; hai phiên Supplier xác nhận cùng lúc và hai phiên của cùng Buyer đặt cùng giỏ (`curl_multi`); cổng: số tiền từ server, không ô thẻ, Buyer khác 404, tham số `amount`/`status` gửi kèm bị bỏ qua, gửi lại kết quả; trang hóa đơn: một mã đơn, nút In không `onclick`, 404 với người khác và đơn chưa có hóa đơn; CSS có `@media print`; lịch sử bán hàng.

### Chứng minh test bắt được lỗi (đưa code sai trở lại rồi chạy)

| # | Code sai đưa vào (`includes/order.php` trừ khi ghi khác) | Test FAIL |
| --- | --- | --- |
| M1 | Đọc dòng giỏ không khóa (snapshot cũ) | order_test "Cùng Buyer đặt cùng giỏ từ 2 phiên" (cả hai phiên đều tạo đơn) |
| M2 | Hoàn số dư cho cả đợt đã kết thúc | 3 ca bảng A2 (về 0, kết thúc sớm, hết hạn) |
| M3 | Số dư về 0 không kết thúc đợt | "Xác nhận: số dư về 0 → đợt kết thúc ngay" và các ca sau |
| M4 | Cho xác nhận nông sản bị Admin ẩn | "Nông sản bị Admin ẩn: Supplier không xác nhận được" |
| M5 | `includes/pricing.php`: có thể đặt không trừ số dư đợt sắp diễn ra (A1) | catalog_test ca cà rốt loại 2; order_test "mua 950 kg bị chặn" |
| M6 | Cổng nhận kết quả khi giao dịch không còn Đang xử lý | order_test "Gửi lại kết quả … đã được xử lý"; web_test "Gửi lại kết quả (Back rồi bấm lại)" |
| M7 | Hủy đơn RFQ không trừ số đã chốt | 3 ca mục 11 |
| M8 | Không so thành tiền đã xem với giá tính lại | order_test 3 ca mục 4; web_test "Sửa thành tiền gửi lên thành 1 đ" |
| M9 | `buyer/checkout.php` bỏ mã form dùng một lần | web_test "Gửi lại đúng form đặt hàng (F5, tắt JS)" |
| M10 | `order_find()` không lọc chủ sở hữu (BR04) | order_test `order_find`; web_test 3 ca 404 (đơn, NCC khác, hóa đơn) |
| M11 | Buyer được hủy đơn đang chuẩn bị | Bảng 1.764 tổ hợp (liệt kê đúng các tổ hợp sai) và "Đang chuẩn bị: Buyer không tự hủy được" |
| M12 | `includes/supplier.php`: câu báo cũ khi thiếu `stock_seen` | supplier_test "Request không có stock_seen" |
| M13 | Bỏ `cart_lock()` trong `order_place()` | **Không FAIL.** Câu đọc `cart_items … FOR UPDATE` (sửa ở M1) đã tự xếp hàng hai phiên cùng giỏ, nên ca đồng thời vẫn đúng. Vẫn giữ `cart_lock()`: `cart_add()` cần nó khi hai phiên cùng thêm dòng mới (khóa dòng chưa tồn tại không được), và nó giữ thứ tự khóa chung `carts` trước |
| M14 | `order_place()` đọc cờ hiện công khai bằng câu đọc thường (snapshot) | "Đặt hàng đúng lúc Supplier ngừng kinh doanh": cả hai cùng thành công, đơn chờ trên nông sản đã ngừng kinh doanh |
| M15 | `includes/rfq.php`: `quote_lock()` khóa `quotations JOIN suppliers … FOR UPDATE` (code Giai đoạn 7) | "Đặt từ giỏ và chấp nhận báo giá cùng lúc": deadlock 1213 |

Sau mỗi lần, file được ghi lại nội dung gốc và so khớp từng byte (sha1).

### Kết quả trên database mới import (MariaDB 10.4.32, PHP 8.0.30, Apache 2.4.58)

| Script | Kết quả |
| --- | --- |
| verify_db (trước và sau mọi script) | 67/67, 67/67 |
| constraints, auth_test, catalog_test, supplier_test | 25/25, 108/108, 105/105, 133/133 |
| buyer_test, rfq_test, order_test | 51/51, 121/121, 135/135 |
| scenarios, verify_erd | 83/83, 18/18 |
| web_test `--write` / chỉ đọc | 169/169, 40/40 |

order_test chạy 3 lần liên tiếp trên database đang dùng: 135/135 cả 3 lần (phần đồng thời không phụ thuộc may rủi).

### Độ rộng trang (scrollWidth / clientWidth)

Đo bằng trình duyệt tích hợp, đăng nhập tài khoản demo `bepviet` (Buyer) và `dongduong` (Supplier), dữ liệu thật: giỏ 3 nhà cung cấp → đặt 3 đơn trực tuyến → Supplier xác nhận → cổng "Thành công" → hóa đơn HD-202612-00016. Số đo là scrollWidth/clientWidth của trang (bằng nhau = không tràn ngang; ở 768 và 1366 clientWidth nhỏ hơn 15 px do thanh cuộn dọc).

| Trang | 360 | 390 | 768 | 1366 |
| --- | --- | --- | --- | --- |
| marketplace/product.php (có form Thêm vào giỏ) | 360/360 | 390/390 | 753/753 | 1351/1351 |
| buyer/cart.php (3 bảng, đều trong `.table-responsive`) | 360/360 | 390/390 | 753/753 | 1366/1366 (giỏ trống sau khi đặt) |
| buyer/checkout.php | 360/360 | 390/390 | 753/753 | – (giỏ đã đặt hết; 1024 px: không tràn) |
| buyer/orders.php danh sách / chi tiết | 360/360, 360/360 | 390/390, 390/390 | 753/753, 753/753 | 1351/1351, 1009/1009 ở 1024 |
| buyer/payment.php | 360/360 | 390/390 | 753/753 | 1351/1351 |
| buyer/invoice.php | 360/360 | 390/390 | 753/753 | 1351/1351 |
| supplier/orders.php danh sách / chi tiết | 360/360, 360/360 | 390/390, 390/390 | 753/753, 753/753 | 1351/1351, 1351/1351 |

Khi in (chép các luật `@media print` sang màn hình rồi đo ở 360 px): chỉ còn `<main>`, đầu trang, menu, chân trang, nút In, thông báo đều ẩn; không tràn ngang. Console không có lỗi. Form hủy/từ chối có `data-confirm`, nút In không dùng `onclick`, trang chỉ nạp `bootstrap.bundle.min.js`, `app.js`, `order.js`.

Sửa trong lúc thử: ở 360 px, số tiền trong bảng hóa đơn bị bẻ giữa chừng ("2.835." / "000 đ") vì `.invoice` có `overflow-wrap: anywhere`. Thêm một dòng CSS giữ số và tiêu đề cột trên một dòng; cột cuối cuộn trong khung `.table-responsive` (407/286), trang vẫn 360/360.

## Danh sách file và giai đoạn tiếp theo

| File | Thay đổi |
| --- | --- |
| includes/order.php | Mới: giỏ (UC-B04), đặt hàng (UC-B05), máy trạng thái và hủy (UC-B06, UC-S10), thanh toán mô phỏng (UC-B07, UC-S11), hóa đơn, danh sách đơn |
| buyer/cart.php, checkout.php, orders.php, payment.php, invoice.php | Mới |
| supplier/orders.php, invoice.php | Mới |
| includes/layout/order-detail.php, invoice.php | Mới: phần chi tiết đơn và trang hóa đơn dùng chung |
| assets/js/order.js | Mới: chống gửi hai lần, hỏi lại khi hủy/từ chối, nút In |
| assets/css/app.css | Giỏ, lịch sử trạng thái, hóa đơn, `@media print` |
| includes/pricing.php | A1: `stock_position()`, `stock_held_sql()`, `stock_pool_sql()`; `supplier_surplus_pool_row()`/`supplier_surplus_pool()` chuyển từ supplier.php sang |
| includes/catalog.php, includes/buyer.php, includes/rfq.php, marketplace/product.php, marketplace/price.php | A1: dùng chung cách tính có thể đặt |
| includes/supplier.php, supplier/product-edit.php | Câu báo khi request không có `stock_seen` (việc còn lại của Giai đoạn 7) |
| marketplace/product.php | Form Thêm vào giỏ |
| buyer/rfqs.php, buyer/quotations.php, supplier/quotations.php, buyer/index.php, supplier/index.php | Link tới trang đơn |
| includes/labels.php | 10 mã nhật ký đơn hàng, thanh toán |
| includes/bootstrap.php | Nạp order.php |
| config/config.php, config.sample.php | Khóa `payment.transfer_account` (tùy chọn) |
| tests/order_test.php, tests/lib/invariants.php | Mới |
| tests/verify_db.php | Dùng bất biến mục C (65 → 67) |
| tests/catalog_test.php, supplier_test.php, web_test.php | A1, câu báo stock_seen, phần 13 |
| README.md, CLAUDE.md | Tiến độ, lệnh và kết quả kiểm thử |

Chưa làm trong giai đoạn này, theo đúng phạm vi đã thống nhất:

- trang quản trị đơn `admin/orders.php`, Admin xử lý đơn chờ của Supplier bị khóa (Giai đoạn 9); đánh giá đơn hoàn thành, `supplier/reviews.php`, trang thông báo (Giai đoạn 10); biểu đồ (Giai đoạn 11);
- `tests/scenarios.php` vẫn dùng bản mẫu `tests/lib/nghiep_vu.php` (không sửa); các quy tắc tương ứng có test gọi code thật trong `order_test.php`;
- giới hạn 50 dòng giỏ chưa có test tự động (cần tạo 50 nông sản công khai); kiểm thử JavaScript: thử tay trong trình duyệt.

**Giai đoạn tiếp theo: Giai đoạn 9 – Quản trị (Admin).**
