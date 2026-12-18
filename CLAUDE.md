# VựaSố – hướng dẫn cho Claude Code

Đồ án môn Mã nguồn mở: sàn nông sản B2B (mô phỏng Full Harvest), 3 vai trò Admin, Supplier, Buyer.
Đã xong Giai đoạn 1–13 (Giai đoạn 13 xong 14/12/2026: 2 zip ở C:\Users\LENOVO\Downloads\vuaso-ban-cuoi\, docs/huong-dan-trien-khai.md, đã thử cài mới). **Còn lại: người dùng tự tải lên hosting** (không tự tải) (người dùng đã giao làm liền GĐ10 → GĐ13 không chờ duyệt kế hoạch; yêu cầu từng giai đoạn ở mục "Kế hoạch GĐ10–13" cuối file). Giai đoạn 5–13 xem `docs/tai-lieu/giai-doan-5.md` … `giai-doan-13.md`;
nghiệp vụ Supplier ở includes/supplier.php (mọi hàm tự kiểm tra Supplier đã duyệt và chủ sở hữu qua `supplier_ctx()`),
nghiệp vụ Buyer ở includes/buyer.php (`buyer_ctx()`: Buyer đang hoạt động, buyer_id lấy từ phiên), RFQ/báo giá ở includes/rfq.php,
giỏ/đơn/thanh toán/hóa đơn ở includes/order.php (`order_actor()` lấy vai trò từ database theo user id của phiên),
nghiệp vụ Admin ở includes/admin.php (`admin_ctx()`: Admin đang hoạt động; lý do qua `admin_reason()`; mỗi hàm ghi nhật ký),
thông báo / hỏi đáp / nhắn tin / đánh giá ở includes/social.php (Giai đoạn 10), số liệu dashboard ở includes/stats.php (Giai đoạn 11).
Trả lời người dùng bằng tiếng Việt.

Tài liệu các giai đoạn trước (xuất từ Claude Docs, bản gốc nằm trên claude.ai):
`docs/tai-lieu/giai-doan-1.md` (nghiệp vụ, use case, BR01–BR35), `giai-doan-2.md` (thiết kế database),
`giai-doan-3.md` (nền tảng, xác thực, hosting), `giai-doan-4.md` (trang chủ, Marketplace), `giai-doan-5.md` (Supplier), `giai-doan-6.md` (Buyer),
`giai-doan-7.md` (RFQ, báo giá, thương lượng), `giai-doan-8.md` (giỏ hàng, đơn, thanh toán, hóa đơn), `giai-doan-9.md` (Admin),
`giai-doan-10.md` (thông báo, hỏi đáp, nhắn tin, đánh giá), `giai-doan-11.md` (thống kê, dashboard), `giai-doan-12.md` (kiểm thử tổng hợp, rà bảo mật).
`README.md` có quy ước code, lệnh kiểm thử, hướng dẫn XAMPP và hosting.

## Yêu cầu bắt buộc của người dùng (giữ nguyên)

- PHP thuần (code chạy được từ PHP 8.0), MySQL/MariaDB qua PDO, XAMPP, Apache, HTML5/CSS3/JS, Bootstrap 5, AJAX, Chart.js.
  "Không sử dụng Laravel, React, Node.js hoặc các framework backend khác."
- Bảo mật: password_hash()/password_verify(), session, phân quyền 3 vai trò, PDO Prepared Statements, chống SQL Injection,
  chống XSS, CSRF token cho form quan trọng, kiểm tra đầu vào, kiểm tra file upload, kiểm tra quyền truy cập dữ liệu,
  không cho người dùng thao tác dữ liệu của người khác (BR04: chủ sở hữu lấy từ session, không tin id gửi lên).
- "Viết code hoàn chỉnh cho từng file… Không chỉ tạo giao diện tĩnh. Các chức năng phải hoạt động và kết nối Database.
  Không sử dụng dữ liệu giả thay thế chức năng thật. Chia nhỏ từng giai đoạn. Kiểm tra code trước khi chuyển giai đoạn.
  Giải thích cách hoạt động. Hướng dẫn chạy từng chức năng trên localhost. Không tự ý bỏ qua những chức năng đã thống nhất.
  Nếu phát hiện lỗi phải sửa dựa trên cấu trúc hiện tại, không tùy tiện viết lại toàn bộ."
- Không mở rộng sang logistics, truy xuất QR, quản lý phương tiện, GPS, hợp đồng điện tử, hệ thống doanh nghiệp chuyên sâu.
- Website phải đưa lên hosting có tên miền ("up lên web luôn không phải chạy local"); cùng mã nguồn chạy trên XAMPP và hosting.

## Cấu trúc và quy ước (đọc README.md mục "Quy ước dùng chung")

- Mỗi trang: `require __DIR__ . '/../includes/bootstrap.php';` rồi `require_role()` / `require_approved_supplier()`.
  Form POST: `csrf_field()` trong form, `csrf_verify()` khi nhận. Kiểm tra đầu vào bằng class `Validator` (includes/validator.php).
- Truy vấn: `db_all/db_row/db_one/db_exec/db_insert`, transaction `tx($pdo, fn)`; PDO EMULATE_PREPARES=false; số nguyên bind kiểu INT.
- Lỗi nghiệp vụ: `throw new BizError('...')`. Thông báo: `flash()` + `redirect()`. Nhật ký: `activity_log()`. Thông báo: `notify()`, `notify_admins()`.
- In HTML bằng `e()`, link bằng `url()`, file tĩnh bằng `asset()`. Không viết JavaScript trong trang (CSP `script-src 'self'`);
  JS riêng của trang khai báo `$page_scripts = ['js/ten-file.js'];` trước khi nạp header. AJAX trả `json_response()`, JS gán bằng textContent.
- Biến của header/footer (`$me`, `$current`, `$layout`, `$flashes`, `$appName`, `$docTitle`) dùng chung phạm vi với trang: không đặt trùng tên.
- Menu Supplier (includes/site.php `role_nav`) đã khai sẵn `supplier/products.php`, `surplus.php`, `seasonal.php`…; trang tự hiện trên menu khi có file.
  Link tới trang của giai đoạn sau dùng `app_page_exists()` để chỉ hiện khi file đã có.
- Ảnh: `upload_image($file, 'thu-muc', ['max_dim' => …])` luôn vẽ lại bằng GD (xóa EXIF/GPS), từ chối khi không vẽ lại được;
  `upload_delete()` xóa file cũ. Ảnh mẫu SVG ở `assets/images/samples/`.
- Quy tắc hiển thị công khai nằm ở includes/catalog.php (`catalog_visible_sql()`), supply.php, directory.php: dữ liệu Supplier nhập
  tự hiện trên Marketplace, chợ dư thừa, mùa vụ, hồ sơ công khai mà không phải sửa các trang đó.
- Giá: `pricing_quote()` trong includes/pricing.php (bậc giá, BR10). Số lượng: `qty_parse()` (BR08; từ chối "1.000" kèm lời nhắc),
  hiển thị `qty_vn()`, ghi vào URL/ô nhập `qty_raw()`.
- Tài khoản demo dùng chung (mật khẩu `Vuaso@123`) bị khóa sửa hồ sơ/mật khẩu/ảnh khi chạy production: `demo_account_locked($me)`.
  **Form sửa hồ sơ trang trại ở Giai đoạn 5 phải kiểm tra hàm này** như account/profile.php. Quản lý nông sản không khóa
  (cần cho buổi chấm); hướng dẫn đã ghi: import lại seed.sql trước buổi chấm.
- Database: 32 bảng, 34 CHECK; cần MariaDB ≥ 10.4 hoặc MySQL ≥ 8.0.16. Không đổi lược đồ nếu không thật cần; nếu đổi, ghi câu
  ALTER cho database cũ vào README và tài liệu, và cập nhật ERD (tests/verify_erd.php kiểm tra).
- `tests/lib/nghiep_vu.php` là bản mẫu chạy được của quy tắc nghiệp vụ (giữ chỗ, giá, đợt dư thừa, tồn kho…). Giai đoạn 5 chuyển
  phần liên quan vào includes/ (ví dụ `supplier_set_stock()`, `create_surplus()`, `close_surplus()`, `surplus_pool_row()`),
  đặt tên khác để không trùng hàm `product_available()`/`surplus_available()` đã có trong includes/pricing.php.

## Giai đoạn 5 (đã xong, giữ làm tham chiếu quy tắc; theo docs/tai-lieu/giai-doan-1.md mục 5.2, 6.8, 8.2, 8.4)

| Use case | Nội dung |
| --- | --- |
| UC-S01 | Cập nhật hồ sơ trang trại: loại NCC, tên, mã số thuế, tỉnh, địa chỉ, diện tích, mô tả, logo, (ảnh bìa), liên hệ, ngân hàng; gửi duyệt lại khi bị từ chối. Trang supplier/profile.php đã chờ sẵn file `supplier/profile-edit.php` |
| UC-S02 | Quản lý nông sản: thêm, sửa, xóa; nhiều ảnh; chọn danh mục; mô tả, giá niêm yết, tồn kho, đơn vị, MOQ, ngày thu hoạch, chất lượng, tiêu chuẩn canh tác; bật/tắt bán; không giảm tồn kho dưới giữ chỗ + số dư đợt dư thừa (BR35) |
| UC-S03 | Bậc giá "từ X đơn vị, giá Y": thêm, sửa, xóa; xem trước bảng giá Buyer thấy |
| UC-S04 | Đợt dư thừa: tạo trên nông sản đang bán, sửa khi chưa có đơn, kết thúc sớm; xem trước thẻ và % giảm |
| UC-S05 | Nguồn cung mùa vụ: đăng, sửa, hủy; chuyển thành nông sản đang bán khi thu hoạch (status converted, converted_product_id) |

Quy tắc (nguyên văn tài liệu Giai đoạn 1):
- BR02: Supplier chỉ được đăng bán, báo giá và nhận đơn khi đã duyệt; chờ duyệt vẫn đăng nhập để hoàn thiện hồ sơ.
- BR05: Danh mục do Admin quản lý, Supplier chỉ được chọn. Nông sản đã có đơn hàng không bị xóa hẳn, chỉ chuyển sang "Ngừng bán".
- BR06: Ngưỡng của bậc giá phải lớn hơn MOQ và không trùng nhau. Ngưỡng càng cao thì đơn giá càng thấp, và mọi bậc đều thấp hơn giá niêm yết.
- BR09: Mỗi nông sản có tối đa một đợt dư thừa chưa kết thúc (sắp diễn ra hoặc đang hiệu lực). Số lượng dư không vượt số lượng có thể đặt
  lúc tạo đợt; phần số dư chưa bán được dành riêng cho đợt tới khi đợt kết thúc. Giá ưu đãi thấp hơn giá niêm yết, kết thúc sau bắt đầu.
- BR11: Đợt kết thúc khi hết hạn, Supplier kết thúc sớm hoặc số dư còn lại về 0. Số dư có thể đặt = min(còn lại − giữ chỗ của đợt, có thể đặt của nông sản).
- BR12: Nhãn "Dư thừa" và phân loại chất lượng độc lập; không dùng từ hàm ý kém chất lượng.
- BR13: Nguồn cung mùa vụ chỉ dùng để tạo RFQ; sản lượng có thể cung cấp ≤ sản lượng dự kiến; ngày kết thúc thu hoạch không ở quá khứ.
- BR35: Không giảm tồn kho xuống dưới giữ chỗ + số dư chưa bán của đợt chưa kết thúc; CHECK (giữ chỗ ≤ tồn kho) chặn ở database.
- UC-S04 ngoại lệ: giá ưu đãi ≥ giá niêm yết, số dư > có thể đặt, kết thúc không sau bắt đầu, hoặc đã có đợt chưa kết thúc → báo lỗi, không lưu.
  Kết thúc sớm: đơn đã đặt giữ giá ưu đãi; đơn chờ xác nhận vẫn giữ chỗ trên số dư.

Ràng buộc database liên quan: products CHECK base_price > 0, stock ≥ 0, 0 ≤ reserved ≤ stock, MOQ > 0;
bulk_prices UNIQUE(product_id, min_quantity), min_quantity > 0, unit_price > 0; surplus_products 0 ≤ reserved ≤ remaining ≤ surplus_quantity,
end_at > start_at; seasonal_supplies harvest_end ≥ harvest_start, 0 < available_quantity ≤ expected_yield.
Khóa ngoại: favorites → products là RESTRICT (xóa hẳn nông sản thì xóa favorites trước trong cùng transaction);
order_details.surplus_id → surplus_products RESTRICT; images, bulk_prices, surplus, cart_items, comments xóa theo CASCADE;
order_details.product_id, quotation_items.product_id SET NULL. Nông sản đã có order_details hoặc quotation_items thì chỉ chuyển `archived`.

## Giai đoạn 6 (đã xong)

UC-B01 buyer/profile.php (áp dụng ngay, không duyệt; demo bị khóa ở production), UC-B02 buyer/addresses.php (tối đa 20, đếm sau khi
khóa dòng buyers; luôn đúng một mặc định; form sửa không đổi mặc định; xóa mặc định thì `ORDER BY id DESC` thành mặc định),
UC-B03 buyer/favorite.php + favorites.php (action save/remove, không toggle; 1062 = đã lưu; chỉ mục hiện công khai theo
`catalog_visible_sql()`/`supplier_visible_sql()`; AJAX token ở header X-CSRF-Token, hết phiên 401 JSON, sai token 403 JSON vì Apache
không nhận 419; form thường quay về bằng `return` qua `safe_next()`). Nút ♡ `favorite_button()` chỉ ở trang chi tiết nông sản và
hồ sơ nhà cung cấp. Lưu ý JS: form có ô name="action" nên đọc URL bằng `form.getAttribute('action')`, không dùng `form.action`.
Giai đoạn 7/8 lấy địa chỉ bằng `buyer_addresses()` (dòng đầu là mặc định) và lưu bản sao vào RFQ/đơn.

## Giai đoạn 7 (đã xong)

includes/rfq.php: `rfq_create()` (gửi theo lời mời chỉ nhận NCC trong gợi ý; gửi mở mời mọi NCC hiện công khai có hàng/mùa vụ thuộc danh mục),
`rfq_suggest()` (mục 8.7, trọng số `config('rfq.match_weights')`), `quote_*` (thương lượng, mỗi thao tác gửi kèm số vòng đang xem),
`quote_accept()` (tạo đơn `confirmed` nguồn `rfq`, thanh toán `unpaid`, trừ kho dòng liên kết; tạm ngừng bán vẫn chốt, bị ẩn hoặc archived thì chặn),
`rfq_expire_due()` (UC-X05, gọi đầu mọi trang RFQ/báo giá và 2 bảng điều khiển). Thứ tự khóa: rfqs → quotations → rfq_items → products →
surplus_products. Mã hiển thị bằng `doc_code($pdo, 'rfqs'|'quotations'|'orders', 'RFQ'|'BG'|'DH', $id)` (chèn mã tạm rồi gọi trong cùng transaction).
Form sửa nông sản gửi `stock_seen`; `supplier_product_save` chặn khi tồn kho đã đổi từ lúc mở form (đơn vừa trừ kho), Giai đoạn 8 trừ kho không cần làm gì thêm.
Request không có `stock_seen` (tự dựng, không qua form) báo "Tồn kho hiện là …, hãy mở lại form rồi lưu" (làm ở Giai đoạn 8).
**Giai đoạn 8 tạo đơn từ giỏ hàng phải dùng `doc_code($pdo, 'orders', 'DH', $id)`**; trang quản lý đơn hiện cả đơn nguồn `rfq`
(đã ở trạng thái `confirmed`, `stock_deducted = 1` ở dòng liên kết). Khối "Đơn hàng đã tạo" ở buyer/rfqs.php, quotations.php, supplier/quotations.php
chỉ xem, có link tới buyer/orders.php, supplier/orders.php (Giai đoạn 8). Thông báo đã lưu (loại rfq_invited, quotation_new, negotiation_reply,
quotation_accepted, quotation_rejected, quotation_withdrawn, quotation_closed, rfq_expired, invitation_declined, stock_short); trang xem ở Giai đoạn 10.

## Kiểm thử (phải đạt hết trước khi giao)

Import `database/database.sql`, `init.sql`, `seed.sql` vào database `agri_b2b`, rồi:

```
php tests/verify_db.php    "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""   # 67
php tests/constraints.php  "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""   # 25
php tests/auth_test.php    "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""   # 108
php tests/catalog_test.php "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""   # 105
php tests/supplier_test.php "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""  # 133 (tự dọn)
php tests/buyer_test.php   "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""   # 51 (tự dọn)
php tests/rfq_test.php     "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""   # 121 (tự dọn)
php tests/order_test.php   "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""   # 146 (tự dọn, ~4 phút)
php tests/admin_test.php   "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""   # 73 (tự dọn)
php tests/social_test.php  "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""   # 70 (tự dọn)
php tests/stats_test.php   "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""   # 27 (tự dọn)
php tests/scenarios.php    "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""   # 83 (ghi dữ liệu thử)
php tests/verify_erd.php   "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""   # 18
php tests/web_test.php     http://localhost/agri-b2b --write                                 # 230 (40 khi chỉ đọc), chờ ~2 phút ở phần 12
php tests/e2e_test.php     http://localhost/agri-b2b "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""  # 29 (ghi dữ liệu thử)
php tests/audit.php                                                                        # 9 (rà tĩnh, không cần DB)
```

Chạy catalog_test trước scenarios. Sau scenarios hoặc web_test --write thì import lại seed.sql.
Không chạy script trong tests/ trên database của website đã triển khai; không tải tests/, docs/, README.md, CLAUDE.md lên hosting.
Kết quả cuối Giai đoạn 9: tất cả đạt trên MariaDB 10.4.32 của XAMPP (PHP 8.0.30, Apache 2.4.58). Máy phát triển: MariaDB XAMPP ở cổng 3307
(MySQL80 chiếm 3306), config/config.local.php riêng chỉ đổi port, DSN thêm `port=3307;`; GD đã bật trong C:\xampp\php\php.ini.
Đã thử giao diện bằng Playwright ở 360, 390, 1366 px (Giai đoạn 5) và trình duyệt tích hợp ở 360, 390, 768, 1366 px (Giai đoạn 6, 7, 8):
không tràn ngang, không lỗi JS; script đo không nằm trong dự án.

## Giai đoạn 8 (đã xong)

includes/order.php: `cart_add/update/remove/view` (qty_parse, cộng dòng cũ, tối đa 50), `order_place()` (khóa carts → products tăng dần → surplus;
đọc có khóa; so "số lượng|thành tiền" đã hiện; một dòng lỗi rollback tất cả; mỗi NCC một đơn `doc_code(...'DH'...)`; xóa dòng giỏ trong cùng transaction),
`order_action_denied()` (bảng 7.1, dùng cho cả nút và hàm ghi), `order_confirm/advance/cancel`, `payment_online_start/result`,
`payment_transfer_report/verify`, `invoice_issue()` (một lần khi thanh toán thành công, số HD-YYYYMM-NNNNN theo issued_at).
"Có thể đặt" chỉ tính bằng `stock_position()` ở includes/pricing.php (đợt sắp diễn ra/bị ẩn giữ riêng số dư). Đợt về 0 khi xác nhận thì is_closed = 1;
hủy đơn đã xác nhận chỉ hoàn số dư cho đợt chưa kết thúc. Nông sản bị ẩn: Supplier không xác nhận được, chỉ từ chối (như quote_accept).
products.reserved_quantity gồm cả phần giá dư thừa. Bất biến kho ở tests/lib/invariants.php (verify_db và order_test dùng chung).
Thông báo mới: payment_paid, payment_failed (cùng order_new, order_status, order_cancelled, order_completed, payment_pending).

## Giai đoạn 9 (đã xong)

admin/users.php (A02, A04), suppliers.php (A03, nhận ?status=), categories.php (A05), products.php (A06/A07, ?tab=product|surplus|seasonal),
rfqs.php (A08, `admin_rfq_close`), orders.php (A09, tab ?status=stuck = đơn chờ của Supplier bị khóa/hết duyệt, hủy qua `order_cancel` vai trò admin),
payments.php (A10; xác nhận chuyển khoản ở orders.php?id=), contents.php (A13, ảnh uploads/contents/), logs.php (A15), invoice.php.
Khóa Admin: khóa các dòng Admin theo id tăng dần TRƯỚC dòng mục tiêu (tránh deadlock). Hoàn tiền = hủy đơn đã thanh toán (không có nút riêng).
`app.js` xử lý `form[data-confirm]` cho mọi trang (order.js không gắn lần hai). Trang Admin dùng `$page_scripts = ['js/order.js']` cho `data-once`.
Giai đoạn 10 đã thêm nhãn nhật ký comment.*, review.* vào `ACTIVITY_LABELS`; A11, A12 ở admin/reviews.php.

## Giai đoạn 13 (đã xong)

**Quy tắc khóa (sửa sau kiểm thử bản cuối 14/12/2026):** câu `FOR UPDATE` / `LOCK IN SHARE MODE` chỉ khóa bảng chính, không JOIN bảng khác
(JOIN … FOR UPDATE khóa X luôn dòng suppliers/buyers/roles, đụng khóa S của khóa ngoại khi đặt hàng → deadlock); cột phụ không đổi (user_id) đọc
thường. Thứ tự khóa chung: orders → products (id tăng dần) → surplus_products → payments. `tx()` (includes/db.php) chạy lại cả transaction tối đa
`TX_RETRIES` = 2 lần khi lỗi 1213/1205, vẫn lỗi thì BizError "Hệ thống đang bận"; vì vậy closure trong tx() phải gán lại biến &$... ở đầu và dọn file
tạo ở lần trước. order_test phần 13 kiểm tra (ép thứ tự bằng "cổng" khóa, yêu cầu 0 lần chạy lại).

Đóng zip bằng `git archive` từ HEAD (chỉ file có trong git, nên tự loại config.local.php, phiên, log, ảnh tải lên):
`git archive --format=zip --prefix=vuaso/ -o …/vuaso-ban-day-du.zip HEAD` và bản hosting thêm
`-- . ':!tests' ':!docs' ':!README.md' ':!CLAUDE.md' ':!.gitignore' ':!database/erd'`. Đã thử cài ở C:\xampp\htdocs\vuaso-thu, database vuaso_thu
(có thể xóa cả hai). Kết quả ghi ở cuối docs/huong-dan-trien-khai.md và docs/tai-lieu/giai-doan-13.md.

**Chuyển trang mượt (14/12/2026):** CSS View Transitions cuối assets/css/app.css (header `view-transition-name`, tắt khi reduced-motion);
tải trước bằng Speculation Rules: `speculationrules.json` ở gốc website (mẫu tương đối, Chrome không nhận `../`), header `Speculation-Rules` ở
includes/layout/header.php, MIME ở .htaccess. Không dùng `<link rel=prefetch>`: trang PHP `no-store` bị tải 2 lần (đã đo). .htaccess cache 30 ngày
file tĩnh, nén nếu có module; trang .php giữ no-store. Lượt xem nông sản vẫn đếm request tải trước (trang được dùng luôn).

## Giai đoạn 12 (đã xong)

tests/e2e_test.php (luồng trọn vẹn qua HTTP, có lớp E2eBrowser riêng), tests/audit.php (rà tĩnh; danh sách `$safeFns` chỉ thêm hàm đã đọc lại thân,
ngoại lệ theo file ở `$safeLocal`). Quy ước mới: in số trong trang luôn ép `(int)` hoặc qua `e()` để audit chứng minh được.
MySQL80 (cổng 3306) có trên máy nhưng không có mật khẩu root; kiểm thử độc lập đã chạy 13 script trên MySQL 8.0 + PHP 8.3 (commit 63cdb5b), đạt hết (giai-doan-13.md). Seed thêm 6 tin nhắn; không thêm đơn cũ (giữ thứ tự mã theo thời gian).

## Giai đoạn 11 (đã xong)

includes/stats.php: `stats_scope()` (supplier_id / buyer_id từ phiên, admin toàn sàn), `stats_monthly()` (đơn `completed` theo tháng `completed_at`,
đủ mọi tháng; BR34), `stats_totals/status_counts/quantity` (tấn → kg)/`top_products/top_categories/top_suppliers`, `stats_chart_json()` (JSON_HEX_*).
Khối giao diện includes/layout/stats-block.php (đặt `$statsRole`, `$statsOwner` rồi require; `?months=6|12|24`), stats-chart.php (canvas aria-hidden
+ `<details>` bảng số liệu). Chart.js 4.6.3 ở assets/vendor/chartjs/, trang nạp `$page_scripts = ['vendor/chartjs/chart.umd.min.js', 'js/charts.js']`
(footer chỉ nhận js/*.js và đúng file này). Dashboard: supplier/index.php, buyer/index.php, admin/index.php.

## Giai đoạn 10 (đã xong)

includes/social.php: `notif_*` (chỉ của user phiên; `notif_target()` qua safe_next), `comment_post()` (Buyer hỏi, chủ nông sản đã duyệt trả lời,
hai cấp, `COMMENT_RATE`), `admin_comment_action()` (hide/unhide/delete, lý do vào nhật ký), `message_peer()` (cặp Buyer–Supplier; Supplier chỉ
bắt đầu với Buyer có đơn / RFQ / báo giá / đã nhắn trước; null → trang 404), `message_send/thread/mark_read/conversations`, `review_create()`
(khóa đơn → reviews FOR UPDATE → suppliers; BR31), `review_recompute()` (UPDATE đọc lại toàn bộ đánh giá đang hiện, BR32), `admin_review_set_hidden()`.
Trang: account/notifications.php (?format=json cho chuông, POST open/read_all), account/messages.php (?with=&after=&format=json; POST send/read),
marketplace/comment.php, buyer/reviews.php, supplier/reviews.php (?tab=questions), admin/reviews.php (?tab=comment). JS: notify.js (30 s, dừng khi tab ẩn),
messages.js (5 s, textContent). Header có chuông + biểu tượng tin nhắn (Admin chỉ chuông); `catalog_select_sql()` có thêm `supplier_user_id`.
Thông báo mới: comment_new, comment_reply, review_new.

## Ghi chú cũ cho Giai đoạn 9 (đã làm)

- Admin cần xử lý đơn chờ xác nhận của Supplier bị khóa hoặc hết duyệt: các đơn này đang giữ chỗ tồn kho và Supplier không thao tác được.
  `order_cancel($pdo, $adminId, $id, 'cancel', $lyDo)` và `payment_transfer_verify()` đã nhận vai trò admin; `order_scope()` cho admin thấy mọi đơn.

- Giai đoạn 5 đã gửi thông báo trỏ tới trang chưa có: `admin/suppliers.php?status=pending` (Supplier gửi duyệt lại hồ sơ, loại
  `supplier_resubmit`) và `admin/suppliers.php?status=approved` (Supplier đã duyệt đổi tài khoản ngân hàng, loại `supplier_bank_change`).
  Trang quản lý nhà cung cấp của Giai đoạn 9 phải đặt đúng đường dẫn và nhận tham số `status` này. Nhật ký đổi ngân hàng: action `supplier.update_bank`.
- Admin ẩn danh mục: nông sản và mùa vụ đang dùng danh mục đó vẫn sửa được (giữ nguyên danh mục, ô chọn ghi "(đã ẩn)"); chỉ chặn chọn mới.

## Đóng gói

- Bản đầy đủ: cả thư mục trừ config/config.local.php, storage/installed.lock, storage/install-code.txt, phiên, log, ảnh tải lên.
- Bản hosting (vuaso-upload-hosting.zip): như trên, bỏ thêm tests/, docs/, README.md, CLAUDE.md, database/erd/.
- Cập nhật website đã cài: tải đè, **bỏ qua thư mục install/**, giữ config/config.local.php, storage/, uploads/.

## Đã chốt trong các lượt góp ý (đừng làm ngược lại)

- Đăng nhập: chặn theo cặp (tài khoản, IP) sau 5 lần sai trong 15 phút; khóa cả tài khoản sau 20 lần sai trong 15 phút.
- IP thật sau proxy: chỉ tin header khi REMOTE_ADDR nằm trong `security.trusted_proxies` (preset 'cloudflare').
  Chỉ bật khi IP trên trang quản trị khác IP thật; header do mạng người dùng thêm chỉ là cảnh báo vàng.
- Cài đặt trên hosting cần mã cài đặt trong storage/install-code.txt; tên miền thật không nhận email Admin mặc định admin@vuaso.vn.
- Trang công khai không in điện thoại, email, mã số thuế, tài khoản ngân hàng, địa chỉ chi tiết của nhà cung cấp.
- Hiển thị số kiểu Việt Nam (1.000 kg, 12.000 đ) nhưng URL và ô nhập dùng số thô (1000).

## Kế hoạch GĐ10–13 (người dùng giao 13/12/2026, làm liền, mỗi giai đoạn: chạy toàn bộ test trên DB import mới, viết giai-doan-N.md có mục
"Quyết định tự chốt" và bảng đột biến, cập nhật README + CLAUDE.md, commit riêng; đo scrollWidth 360/390/768/1366 mọi trang mới; ngày trong test dùng sprintf('%+d days'))

- GĐ10 (C10, C11, C12, B14, A11, A12): chuông thông báo AJAX polling 30–60 s, dừng khi tab ẩn, đánh dấu đã đọc, link chỉ nội bộ (safe_next);
  hỏi đáp công khai trên nông sản (Buyer hỏi, chỉ Supplier chủ nông sản trả lời, giới hạn độ dài, chống gửi liên tục); nhắn tin theo cặp
  Buyer–Supplier (chỉ hai người đọc được, id khác → 404, AJAX tải tin có id lớn hơn tin cuối, không innerHTML); đánh giá 1–5 sao đơn hoàn thành
  (mỗi đơn một lần, chỉ Buyer của đơn; rating_avg/rating_count tính lại trong transaction; A12 ẩn/hiện cũng tính lại; S_dg của gợi ý RFQ dùng số này);
  A11 ẩn/xóa bình luận. Test: phân quyền, XSS, chấm lại hai lần, ẩn đánh giá đổi điểm trung bình đúng.
- GĐ11 (S13, B15, A14): Chart.js đặt trong assets/ (không CDN), khởi tạo bằng file JS riêng, dữ liệu qua data-* hoặc JSON; số liệu chỉ từ đơn đúng
  trạng thái (nói rõ: doanh thu = đơn hoàn thành theo ngày hoàn thành, BR34), test đối chiếu tổng dashboard với SUM trực tiếp; mỗi vai trò chỉ thấy
  số của mình, Admin toàn sàn; bảng số liệu thay thế cho trình đọc màn hình; không tràn 360 px.
- GĐ12: chạy lại toàn bộ test trên MariaDB 10.4 (và MySQL 8 nếu có: dịch vụ MySQL80 cổng 3306); kịch bản end-to-end qua HTTP (Buyer đăng ký →
  Supplier đăng ký → Admin duyệt → đăng nông sản → mua bằng giỏ → RFQ → thanh toán → hoàn thành → đánh giá → dashboard đúng số); rà mọi trang
  4 khổ, không lỗi console; rà bảo mật (mọi file trong buyer/, supplier/, admin/ kiểm tra vai trò; mọi form ghi có CSRF; không echo chưa qua e();
  không query nối chuỗi từ input) và liệt kê kết quả trong tài liệu; seed demo đẹp: đơn ở mọi trạng thái, đánh giá, tin nhắn, dashboard nhiều tháng.
- GĐ13: 2 zip vào C:\Users\LENOVO\Downloads\vuaso-ban-cuoi\ (bản đầy đủ; bản hosting bỏ tests/, docs/, README.md, CLAUDE.md, .gitignore,
  database/erd/, giữ install/; không có config.local.php, phiên, log, ảnh tải lên); docs/huong-dan-trien-khai.md (đưa lên hosting, cài qua install/,
  xóa install/, import lại seed trước buổi chấm, xóa storage/logs/php-error.log, đổi mật khẩu Admin); thử cài mới từ zip hosting trên XAMPP ở
  thư mục khác và ghi kết quả. Không tự tải lên hosting.
- Báo cáo cuối (một lần sau GĐ13): bảng giai đoạn (commit, use case, số test mới, quyết định tự chốt); kết quả từng script lần chạy cuối; tóm tắt
  bảng đột biến; scrollWidth các trang mới; những gì chưa làm được và lý do; đường dẫn 2 zip.
