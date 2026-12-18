# VựaSố – Giai đoạn 5: Chức năng Supplier

11/12/2026

## Tóm tắt

Giai đoạn 5 hoàn thành ngày 11/12/2026. Nhà cung cấp tự cập nhật hồ sơ trang trại, quản lý nông sản (nhiều ảnh), bậc giá theo số lượng, đợt dư thừa và nguồn cung mùa vụ. Mọi dữ liệu nhập vào tự hiện trên Marketplace, chợ dư thừa, lịch mùa vụ và hồ sơ công khai của Giai đoạn 4 mà không phải sửa các trang đó. **Không đổi lược đồ database**: website đang chạy chỉ cần tải đè file mới.

- 1 file nghiệp vụ mới `includes/supplier.php`, 5 trang mới trong `supplier/`, `assets/js/supplier.js`.
- Mỗi hàm ghi tự kiểm tra 3 điều: tài khoản Supplier đang hoạt động, hồ sơ đã duyệt (BR02) và là chủ của dữ liệu (BR04). Hàm chạy trong transaction, khóa dòng bằng `SELECT ... FOR UPDATE`.
- Thêm `tests/supplier_test.php` (129 kiểm tra sau góp ý kiểm thử và hồi quy) và 12 kiểm tra HTTP trong `web_test.php`.
- **Lần đầu chạy toàn bộ kiểm thử trên đúng MariaDB 10.4 của XAMPP** (10.4.32, PHP 8.0.30, Apache 2.4.58): tất cả đạt, không có khác biệt nào so với MariaDB 10.11 và MySQL 8.0.

| Bộ kiểm thử | Kết quả trên MariaDB 10.4.32 |
| --- | --- |
| supplier_test.php (mới) | 129/129 |
| web_test.php | 86/86 khi có `--write` (74 cũ + 12 mới), 40/40 khi chỉ đọc |
| verify_db, constraints, auth_test, catalog_test, scenarios, verify_erd | 65, 25, 108, 104, 83, 18: không đổi, đều đạt |
| verify_db sau khi chạy supplier_test | 65/65 (dữ liệu demo không bị ảnh hưởng) |

## Xử lý góp ý kiểm thử ngày 11/12/2026

Báo cáo kiểm thử độc lập trên commit 23795df (MariaDB 10.11, MySQL 8.0) nêu 4 lỗi mức trung bình, 4 lỗi nhỏ và 1 điểm cần theo dõi. Đã sửa tất cả trên cấu trúc hiện tại, không đổi lược đồ. Mỗi ca kiểm thử mới đều đã được chạy lại với code cũ (tạm đưa đúng đoạn code cũ về) và báo FAIL, rồi PASS với code mới.

| Lỗi | Đã sửa | File | Kiểm chứng |
| --- | --- | --- | --- |
| 1. products, surplus, seasonal tràn ngang ở 360 px (556–769 px) | `.table-responsive { position: relative; }`: `<span class="visually-hidden">` trong tiêu đề cột không thoát khỏi khung cuộn | assets/css/app.css | Đo `scrollWidth` trên Chromium: CSS cũ 584 / 652 / 766 px, CSS mới 360 px |
| 2. Bảng xem trước giá theo bậc tràn ở 360 px (408 px) | Chỉ cột đơn giá và cột % giữ `nowrap`; cột "Từ … đến dưới …" được xuống dòng | assets/css/app.css | CSS cũ 408 px, CSS mới 360 px |
| 3. Danh mục đang dùng bị Admin ẩn thì nông sản không lưu được, kể cả chỉ đổi tồn kho | Khi sửa, giữ nguyên danh mục hiện tại thì được dù đã ẩn; tạo mới hoặc đổi sang danh mục khác vẫn phải là danh mục cấp 2 đang hiển thị. Ô chọn giữ danh mục hiện tại, ghi "(đã ẩn)" | includes/supplier.php (`supplier_category_ok`, `supplier_product_validate`, `supplier_product_save`, `supplier_category_options`), supplier/product-edit.php | 4 ca `[Góp ý 3]`; code cũ: 2 FAIL |
| 4. Đổi tài khoản ngân hàng không có nhật ký, không báo Admin | Đổi ngân hàng, số tài khoản hoặc chủ tài khoản thì ghi nhật ký `supplier.update_bank` dạng "Vietcombank …6789 (chủ TK) → …3210", chỉ 4 số cuối. Supplier đã duyệt thì gọi `notify_admins` (loại `supplier_bank_change`). Không đưa hồ sơ về chờ duyệt | includes/supplier.php (`supplier_profile_save`), includes/labels.php | 4 ca `[Góp ý 4]`, gồm "không chứa số tài khoản đầy đủ" và "không đổi ngân hàng thì không báo"; code cũ: 1 FAIL |
| 5. Vẫn thêm được ảnh vào nông sản "Ngừng kinh doanh" bằng POST trực tiếp | `supplier_product_add_images` chặn `archived`; các file vừa tải bị xóa | includes/supplier.php | 1 ca `[Góp ý 5]`; code cũ: 1 FAIL |
| 6. Đủ 10 bậc mà nút "Thêm dòng" vẫn bấm được, không có phản hồi | Đủ 10 dòng thì khóa nút và hiện "Tối đa 10 bậc giá"; ít hơn 10 dòng thì mở lại | assets/js/supplier.js | Chromium: bấm 12 lần → 10 dòng, nút khóa, có câu báo |
| 7. Lỗi không phải BizError (GD, ghi đĩa) khi lưu nhiều ảnh có thể để sót file | Vòng lặp lưu ảnh chuyển vào hàm `supplier_upload_images()`, bắt mọi `Throwable`, xóa các file đã ghi rồi ném lại lỗi | includes/supplier.php, supplier/product-edit.php | 1 ca `[Góp ý 7]` (ảnh thứ hai gây ErrorException); code cũ: 1 FAIL, sót 1 file |
| 8. Trang 404 rộng 373 px ở 360 px (có từ trước) | `.error-page` chỉ đặt padding dọc (`padding-block`), không xóa padding ngang của `.container` nữa | assets/css/app.css | CSS cũ 372 px, CSS mới 360 px |
| Ghi nhận: thông báo trỏ tới `admin/suppliers.php` chưa có | Không sửa lúc này; đã ghi vào CLAUDE.md để Giai đoạn 9 làm đúng đường dẫn `?status=pending` và `?status=approved` | CLAUDE.md | |

Số đo `document.documentElement.scrollWidth` sau khi sửa (Chromium, iframe cùng origin, đăng nhập `dongduong@vuaso.vn`):

| Trang | 360 px | 390 px | 1366 px |
| --- | --- | --- | --- |
| supplier/products.php | 360 | 390 | 1366 |
| supplier/surplus.php | 360 | 390 | 1366 |
| supplier/seasonal.php | 360 | 390 | 1366 |
| supplier/product-edit.php?id=1 | 360 | 390 | 1366 |
| marketplace/product.php?id=99999 (404) | 360 | 390 | 1366 |

Các lỗi giao diện (1, 2, 6, 8) được kiểm bằng trình duyệt như trên. Bộ `tests/` chỉ có PHP CLI và HTTP, nên các phép đo này không nằm trong script kiểm thử. `supplier_test.php` tăng từ 116 lên 126 kiểm tra.

### Kiểm thử hồi quy (commit afa6ec1)

Báo cáo hồi quy kết luận **đạt**: cả 8 lỗi đã sửa đúng; supplier_test 126/126 trên MariaDB 10.11 và MySQL 8.0; cài mới bằng zip hosting trên tên miền giả đạt 19/19. Báo cáo cũng xác nhận việc giữ `install/` trong zip hosting là đúng. Còn đúng một việc, đã sửa:

| Việc | Đã sửa | File | Kiểm chứng |
| --- | --- | --- | --- |
| Nguồn cung mùa vụ cùng kiểu lỗi 3: danh mục của mùa vụ đang mở bị Admin ẩn thì không sửa được mùa vụ đó | Khi sửa mùa vụ, giữ nguyên danh mục hiện tại thì lưu được; đăng mới hoặc đổi danh mục vẫn phải là danh mục cấp 2 đang hiển thị. `supplier_seasonal_save` khóa dòng mùa vụ trước rồi mới kiểm tra danh mục. Ô chọn của form sửa giữ danh mục hiện tại, ghi "(đã ẩn)". "Chuyển thành nông sản" tạo nông sản mới nên vẫn chỉ nhận danh mục đang hiển thị | includes/supplier.php (`supplier_seasonal_validate`, `supplier_seasonal_save`), supplier/seasonal.php | 3 ca `[Hồi quy]`. Code cũ: ca "vẫn sửa được lượng có thể cung cấp" FAIL. Ca "đổi sang danh mục ẩn khác bị chặn" PASS với code cũ, vì code cũ chặn mọi danh mục ẩn; ca này bắt lỗi theo chiều ngược lại: thử bản sửa sai "có danh mục hiện tại thì nhận mọi danh mục" thì nó FAIL (cùng ca `[Góp ý 3]`) |

`supplier_test.php` tăng từ 126 lên 129 kiểm tra. Mọi script chạy lại trên MariaDB 10.4.32 đều đạt.

## Phạm vi

Giai đoạn 5 làm đủ 5 use case của Supplier theo mục 5.2, 6.8, 8.2, 8.4 tài liệu Giai đoạn 1, đúng các quy tắc BR02, BR04, BR05, BR06, BR08, BR09, BR11, BR12, BR13, BR35.

| Use case | Trang | Nội dung |
| --- | --- | --- |
| UC-S01 Cập nhật hồ sơ trang trại | supplier/profile-edit.php | Loại NCC, tên, mã số thuế, tỉnh, địa chỉ, diện tích, giới thiệu, logo, ảnh bìa, người liên hệ, tài khoản ngân hàng; gửi duyệt lại khi bị từ chối |
| UC-S02 Quản lý nông sản | supplier/products.php, product-edit.php | Thêm, sửa, xóa; tối đa 8 ảnh; danh mục; giá, tồn kho, đơn vị, MOQ, ngày thu hoạch, chất lượng, tiêu chuẩn; bật bán hoặc tạm ngừng |
| UC-S03 Thiết lập bậc giá | supplier/product-edit.php | Thêm, sửa, xóa bậc "từ X đơn vị, giá Y"; xem trước bảng giá Buyer thấy |
| UC-S04 Quản lý đợt dư thừa | supplier/surplus.php | Tạo trên nông sản đang bán, sửa khi chưa có đơn, kết thúc sớm; xem trước thẻ và % giảm |
| UC-S05 Nguồn cung mùa vụ | supplier/seasonal.php | Đăng, sửa, hủy; chuyển thành nông sản đang bán khi thu hoạch |

Bảng điều khiển `supplier/index.php` có thêm lối tắt tới các trang trên và cảnh báo khi có nông sản bị Admin ẩn. Mỗi nông sản có nút "Xem trên sàn" mở `marketplace/product.php`; chủ nông sản xem trước được cả nông sản đang tạm ngừng hoặc bị ẩn.

Những chỗ tài liệu Giai đoạn 1 chưa nói rõ đã được chốt như sau:

| Vấn đề | Cách làm |
| --- | --- |
| Supplier đã duyệt sửa hồ sơ có phải duyệt lại không | Không. Lưu ngay, nhật ký ghi tên cũ → mới, mã số thuế cũ → mới để Admin tra được |
| Đổi tên trang trại | Giữ nguyên slug, link hồ sơ công khai không hỏng |
| Xóa nông sản đang có đơn chờ xác nhận | Không cho xóa hay ngừng kinh doanh; phải xử lý đơn trước |
| Nông sản "Ngừng kinh doanh" (archived) | Trạng thái cuối, không sửa và không bật bán lại được |
| Số ảnh, kích thước ảnh | Tối đa 8 ảnh, thu về cạnh dài 1.600 px; logo 600 px |
| Số bậc giá | Tối đa 10 bậc |
| Thời gian bắt đầu đợt dư thừa để trống hoặc đã qua | Bắt đầu ngay |
| "Sửa đợt khi chưa có đơn" | Chưa có dòng đơn nào trỏ tới đợt, kể cả đơn đã hủy |
| Ảnh khi chuyển mùa vụ thành nông sản | Chép thành file riêng; ảnh mẫu trong assets/ dùng chung đường dẫn |

## Hồ sơ trang trại (UC-S01)

Supplier chờ duyệt, bị từ chối hay đã duyệt đều mở được `supplier/profile-edit.php` (BR02: chờ duyệt vẫn đăng nhập để hoàn thiện hồ sơ). Hồ sơ sửa luôn là hồ sơ của tài khoản trong phiên; form không gửi id nào.

- **Chờ duyệt**: lưu xong vẫn chờ duyệt.
- **Bị từ chối**: có hai nút. "Chỉ lưu" giữ trạng thái bị từ chối. "Lưu và gửi duyệt lại" chuyển về chờ duyệt, xóa lý do từ chối và người duyệt, ghi nhật ký `supplier.resubmit` và gửi thông báo cho mọi Admin (link `admin/suppliers.php?status=pending`, trang này có ở Giai đoạn 9).
- **Đã duyệt**: lưu ngay; nhật ký `supplier.update_profile` ghi tên cũ → mới và mã số thuế cũ → mới.
- **Tài khoản demo dùng chung**: khi website chạy production, form bị khóa và POST gửi thẳng cũng bị từ chối (`demo_account_locked()`), giống trang thông tin cá nhân.
- Tài khoản ngân hàng phải điền đủ cả ba ô (ngân hàng, số tài khoản, chủ tài khoản) hoặc để trống cả ba.
- Logo và ảnh bìa qua `upload_image()`: ảnh luôn được vẽ lại bằng GD, xóa EXIF và GPS. Ảnh cũ chỉ bị xóa sau khi hồ sơ đã lưu thành công; lưu lỗi thì ảnh vừa tải bị xóa.

Trang hồ sơ công khai vẫn không in điện thoại, email, mã số thuế, tài khoản ngân hàng và địa chỉ chi tiết.

## Nông sản và ảnh (UC-S02)

`supplier/products.php` liệt kê nông sản theo 4 mục: Đang quản lý, Đang bán, Tạm ngừng, Ngừng kinh doanh. Mỗi dòng có ảnh chính, giá, tồn kho, số lượng có thể đặt, số đang giữ chỗ, số bậc giá, dấu hiệu có đợt dư thừa, lý do Admin ẩn (nếu có).

Kiểm tra khi thêm và sửa (`supplier_product_save()`):

- **Danh mục**: chỉ danh mục cấp 2 đang bật và có danh mục cha cũng đang bật (BR05). Kiểm tra ở server, không chỉ ở ô chọn.
- **Số lượng** theo đơn vị (BR08): thùng, bao, bó, trái chỉ nhận số nguyên; kg, tấn tối đa 2 chữ số thập phân. Không nhận "1.000", có lời nhắc nhập 1000. Giá là số đồng nguyên.
- **Tồn kho** (BR35): không thấp hơn số đang giữ chỗ cộng phần số dư chưa bán của đợt dư thừa chưa kết thúc.
- **Giá niêm yết, MOQ mới** phải vẫn đúng BR06 với bậc giá hiện có, và vẫn cao hơn giá ưu đãi của đợt dư thừa chưa kết thúc (BR09).
- **Đổi đơn vị tính** bị chặn khi nông sản đã có đơn hàng, dòng báo giá, giữ chỗ hoặc đợt dư thừa chưa kết thúc. Khi được đổi, tồn kho, MOQ và ngưỡng bậc giá được kiểm tra lại theo đơn vị mới.

Xóa nông sản (`supplier_product_delete()`):

| Tình huống | Kết quả |
| --- | --- |
| Đang có giữ chỗ cho đơn chờ xác nhận | Báo lỗi, không xóa |
| Đã có `order_details` hoặc `quotation_items` | Chuyển "Ngừng kinh doanh" (archived, BR05), kết thúc đợt dư thừa đang mở |
| Chưa có | Xóa hẳn: xóa lượt yêu thích trước (khóa ngoại RESTRICT), ảnh, bậc giá, đợt, giỏ hàng, hỏi đáp xóa theo CASCADE |

**File ảnh chỉ bị xóa sau khi transaction commit**. Nếu transaction rollback (ví dụ database chặn bằng khóa ngoại), ảnh còn nguyên; `supplier_test` có kiểm tra đúng trường hợp này.

Ảnh nông sản lưu ở `uploads/products/`, tối đa 8 ảnh mỗi nông sản, thu về cạnh dài 1.600 px. Ảnh đầu tiên thành ảnh chính; Supplier đổi được ảnh chính. Xóa ảnh chính thì ảnh kế tiếp thành ảnh chính. Thêm quá 8 ảnh thì các file vừa tải bị xóa.

**Tải nhiều ảnh vượt `post_max_size`**: 8 ảnh × 2 MB có thể vượt giới hạn của hosting. Khi đó PHP bỏ trống `$_POST` và trước đây người dùng chỉ thấy lỗi CSRF 403. Giờ `request_too_large()` so `CONTENT_LENGTH` với `post_max_size` và báo: "Tổng dung lượng ảnh vượt giới hạn máy chủ (X MB), hãy tải ít ảnh hơn mỗi lần". JavaScript cũng nhắc ngay khi chọn ảnh.

## Bậc giá (UC-S03)

Bậc giá nằm ở cuối trang sửa nông sản. Supplier sửa cả bảng rồi lưu một lần (thêm dòng, sửa số, để trống cả dòng để xóa bậc). Server thay toàn bộ bậc trong một transaction sau khi kiểm tra BR06:

- ngưỡng lớn hơn MOQ;
- không trùng ngưỡng;
- ngưỡng cao hơn thì đơn giá thấp hơn;
- mọi bậc thấp hơn giá niêm yết;
- đơn vị đếm chỉ nhận ngưỡng nguyên; tối đa 10 bậc.

Lỗi thì không bậc nào bị đổi. Bảng "Bảng giá Buyer thấy" bên cạnh được JavaScript vẽ lại mỗi khi gõ (từ X đến dưới Y, đơn giá, % giảm so với giá niêm yết) và nhắc lỗi BR06 ngay. Giá trên Marketplace vẫn do `pricing_quote()` tính, nên bậc mới có hiệu lực ngay sau khi lưu.

## Đợt dư thừa (UC-S04)

`supplier/surplus.php` có form "Đăng bán dư thừa" và danh sách mọi đợt đã tạo với trạng thái suy ra mỗi lần đọc: Sắp diễn ra, Đang hiệu lực, Đã kết thúc (mục 7.5 tài liệu Giai đoạn 1).

Khi tạo hoặc sửa, server từ chối và không lưu nếu (BR09, ngoại lệ 3a của UC-S04):

- nông sản không đang bán hoặc đang bị Admin ẩn;
- đã có một đợt chưa kết thúc;
- số lượng dư lớn hơn số lượng có thể đặt;
- giá ưu đãi lớn hơn hoặc bằng giá niêm yết;
- thời gian kết thúc không sau thời gian bắt đầu, hoặc đã ở quá khứ.

Ô thời gian là `datetime-local`, hiểu theo giờ Việt Nam (+07:00), khớp `time_zone` của kết nối database.

- **Sửa đợt**: chỉ khi chưa có dòng đơn nào trên đợt. Đợt đã bắt đầu giữ nguyên thời gian bắt đầu.
- **Kết thúc sớm**: đơn đã đặt giữ giá ưu đãi đã ghi trong đơn; đơn chờ xác nhận vẫn giữ chỗ trên số dư tới khi được xử lý.
- **Đợt bị Admin ẩn** vẫn tính là chưa kết thúc: Supplier thấy đợt đó kèm lý do ẩn và kết thúc sớm được để tạo đợt mới.
- **Xem trước thẻ** ở chợ dư thừa: tên, giá ưu đãi, giá niêm yết gạch ngang, % giảm = (giá niêm yết − giá ưu đãi) / giá niêm yết, nhãn lý do. Nhãn "Ngoại hình không đồng đều" chỉ hiện khi phân loại chất lượng là như vậy, tách hẳn khỏi nhãn dư thừa (BR12).

**Lệch so với bản mẫu `tests/lib/nghiep_vu.php`**: `surplus_pool_row()` của bản mẫu không xét `remaining_quantity > 0`, nên một đợt đã bán hết số dư nhưng còn trong thời hạn vẫn bị coi là chưa kết thúc và chặn tạo đợt mới. BR11 ghi đợt kết thúc khi số dư còn lại về 0, nên `supplier_surplus_pool_row()` thêm điều kiện này. Khi tạo đợt mới, đợt cũ có số dư bằng 0 được đánh dấu kết thúc. Nhờ vậy, nếu sau này một đơn bị hủy và hoàn số dư (Giai đoạn 8), đợt cũ không "sống lại" song song với đợt mới, và BR09 (tối đa một đợt chưa kết thúc) vẫn đúng.

## Mùa vụ (UC-S05)

`supplier/seasonal.php` đăng, sửa, hủy nguồn cung sắp thu hoạch. BR13: sản lượng có thể cung cấp không vượt sản lượng dự kiến, ngày kết thúc thu hoạch không ở quá khứ và không trước ngày bắt đầu. Chỉ nguồn cung đang đăng mới sửa, hủy hoặc chuyển được. Nguồn cung mùa vụ không đặt mua trực tiếp; nút tạo RFQ ở lịch mùa vụ tự hiện khi Giai đoạn 7 có `buyer/rfq-create.php`.

**"Đã thu hoạch"** mở form nông sản điền sẵn từ mùa vụ (giá dự kiến thành giá niêm yết, sản lượng có thể cung cấp thành tồn kho). Supplier sửa số thật rồi lưu. Trong **một transaction**:

1. chép ảnh của mùa vụ thành file mới trong `uploads/products/`;
2. tạo nông sản đang bán kèm ảnh;
3. đổi mùa vụ sang `converted` và gán `converted_product_id`.

Lỗi ở bất kỳ bước nào: transaction rollback, file vừa chép bị xóa, mùa vụ vẫn đang đăng, không có nông sản nửa vời.

## Bảo mật

| Yêu cầu | Cách làm |
| --- | --- |
| Phân quyền | Trang gọi `require_approved_supplier()` (hồ sơ dùng `require_role(ROLE_SUPPLIER)`); mọi hàm trong `includes/supplier.php` tự kiểm tra lại qua `supplier_ctx()`: Supplier đang hoạt động, đã duyệt (BR02) |
| Không thao tác dữ liệu người khác (BR04) | Mọi câu khóa dòng lọc thêm `supplier_id` lấy từ phiên. Id của người khác nhận cùng một lời báo "Không tìm thấy … của bạn", không lộ dữ liệu có tồn tại hay không |
| CSRF | Mọi form POST có `csrf_field()`, trang gọi `csrf_verify()` |
| SQL Injection | Chỉ prepared statement, số nguyên bind kiểu INT |
| XSS | In bằng `e()`; JavaScript gán bằng `textContent`; không có script trong trang (CSP `script-src 'self'`) |
| File tải lên | `upload_image()`: finfo + getimagesize, vẽ lại bằng GD, tên ngẫu nhiên; `uploads/` chỉ phục vụ ảnh; `uploads/products/` có `index.html` rỗng |
| Đồng thời | Thao tác ghi khóa `products` trước rồi `surplus_products`, đúng thứ tự trong README |

## Chạy thử trên XAMPP và cập nhật hosting

Máy phát triển của đồ án có dịch vụ MySQL80 chiếm cổng 3306, nên MariaDB của XAMPP chạy ở cổng 3307 (`C:\xampp\mysql\bin\my.ini` đã đặt sẵn `port=3307`). `config/config.local.php` của máy này chỉ đổi `port` thành 3307 và không được đóng gói vào zip. Máy khác dùng cổng 3306 thì không cần file này.

Đăng nhập `dongduong@vuaso.vn` (đã duyệt), mật khẩu `Vuaso@123`:

1. **Nông sản → Thêm nông sản**: nhập "1.000" ở ô giá thì có lời nhắc; nhập đúng rồi lưu. Tải 2 ảnh, đổi ảnh chính, xóa một ảnh. Bấm "Xem trên sàn".
2. **Bậc giá**: thêm bậc "từ 100, giá 13500", "từ 500, giá 12000" và xem bảng giá đổi ngay. Thử ngưỡng nhỏ hơn MOQ hoặc giá cao hơn giá niêm yết thì có lỗi, không lưu.
3. **Tồn kho**: với Cà chua beef Đà Lạt (đang có đợt dư thừa), giảm tồn kho dưới phần dành cho đợt thì bị chặn (BR35).
4. **Dư thừa → Đăng bán dư thừa**: chọn nông sản, nhập giá ưu đãi và xem thẻ xem trước với % giảm. Tạo đợt, rồi thử tạo đợt thứ hai trên cùng nông sản thì bị chặn (BR09). Kết thúc sớm rồi tạo lại được.
5. **Mùa vụ**: đăng nguồn cung có ngày kết thúc ở quá khứ thì bị chặn (BR13). Đăng đúng, rồi bấm "Đã thu hoạch" để chuyển thành nông sản.
6. **Hồ sơ nhà cung cấp → Cập nhật hồ sơ**: đổi logo, ảnh bìa, giới thiệu.
7. Đăng nhập `nongsanhaiduong@vuaso.vn` (bị từ chối): sửa hồ sơ, bấm "Lưu và gửi duyệt lại", trạng thái chuyển Chờ duyệt. `caphekrongpac@vuaso.vn` (chờ duyệt) mở trang nông sản thì bị đưa về trang hồ sơ.

Trên website production, tài khoản demo không sửa được hồ sơ trang trại. Quản lý nông sản vẫn mở để thử trong buổi chấm. **Import lại `seed.sql` trước buổi chấm.**

Cập nhật hosting: tải đè các file mới từ `vuaso-upload-hosting.zip` (bỏ qua thư mục `install/`, giữ `config/config.local.php`, `storage/`, `uploads/`). Không có câu ALTER nào. Tạo thư mục `uploads/products/` nếu hosting không tự tạo khi giải nén (zip đã có sẵn kèm `index.html`).

## Kiểm thử

```
php tests/supplier_test.php "mysql:host=127.0.0.1;port=3307;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/web_test.php http://localhost/agri-b2b --write
```

`supplier_test.php` gọi thẳng các hàm trong `includes/supplier.php`. Vì các hàm tự mở transaction, script không bọc tất cả trong một transaction như `catalog_test`. Script tạo 5 nhà cung cấp thử (email `@kiemthu.vuaso.test`) và xóa hết khi chạy xong, kể cả file ảnh. Một số dòng `order_details` của dữ liệu demo được trỏ tạm sang nông sản thử để giả lập "đã có đơn", rồi trả lại ngay; `verify_db` chạy sau vẫn 65/65.

| Nhóm | Số kiểm tra | Nội dung chính |
| --- | --- | --- |
| Đọc số, giá, thời gian | 7 | "12.000", số lẻ với đơn vị thùng, datetime-local +07:00, giờ PHP khớp NOW() của database, nhận ra POST vượt post_max_size |
| Hồ sơ | 16 | Chờ duyệt vẫn chờ duyệt, gửi duyệt lại kèm thông báo Admin, nhật ký tên và mã số thuế, slug giữ nguyên, tài khoản demo bị khóa ở production |
| Nông sản | 20 | Danh mục cấp 1, danh mục ẩn, cha ẩn; BR35; đổi đơn vị; giá mới so với giá ưu đãi (BR09) và bậc giá (BR06); tạm ngừng ẩn khỏi Marketplace |
| Ảnh | 8 | Ảnh vẽ lại, thu về 1.600 px, quá 8 ảnh thì xóa file vừa tải, đổi và xóa ảnh chính, file PHP đổi đuôi .jpg |
| Bậc giá | 12 | 6 kiểu sai BR06 đều không đổi bậc cũ, bậc mới được `pricing_quote()` dùng ngay |
| Đợt dư thừa | 21 | 4 ngoại lệ 3a, hai đợt cùng lúc, đợt có đơn, đợt bị ẩn, kết thúc sớm, đợt hết số dư (BR11) |
| Xóa nông sản | 8 | Giữ chỗ chặn xóa, **rollback giữ nguyên file ảnh**, xóa hẳn kèm yêu thích, đã có đơn thì archived |
| Mùa vụ | 14 | BR13, chuyển thất bại không nửa vời, chuyển thành công, ảnh chép riêng, mùa vụ đã chuyển bị khóa |
| Tấn công | 17 | Supplier A dùng id của B: 14 thao tác (sửa, tồn kho, xóa, trạng thái, thêm/xóa ảnh, ảnh chính, bậc giá, tạo/sửa/kết thúc đợt, sửa/hủy/chuyển mùa vụ) đều bị chặn, dữ liệu và file của B không đổi |
| BR02 và dọn dẹp | 6 | Supplier chờ duyệt, bị từ chối: 5 hàm bán hàng đều báo BR02; tài khoản bị khóa; Buyer; dữ liệu thử đã được dọn hết |

Đã kiểm tra lại bằng cách tạm bỏ điều kiện chủ sở hữu trong `supplier_lock_product()`: `supplier_test` báo 5 FAIL ở phần tấn công. Code đã được trả lại ngay sau đó.

Phần 10 mới của `web_test.php` (chỉ chạy với `--write`):

- `dongduong` mở form sửa nông sản của `caibe` bằng id của caibe thì nhận 404.
- POST sửa, tạm ngừng, xóa, đặt bậc giá nông sản của caibe đều bị chặn; caibe đăng nhập lại thấy dữ liệu không đổi.
- POST không có token CSRF nhận 403.
- `caphekrongpac` (chờ duyệt) mở 4 trang bán hàng thì về trang hồ sơ, nhưng vẫn mở được form sửa hồ sơ.
- File `.php` đổi đuôi `.jpg` làm ảnh nông sản bị từ chối.
- `uploads/products/` không bị liệt kê file.

Kết quả chạy trên database mới import, MariaDB 10.4.32, PHP 8.0.30, Apache 2.4.58:

| Script | Kết quả |
| --- | --- |
| verify_db.php | 65/65 |
| constraints.php | 25/25 |
| auth_test.php | 108/108 |
| catalog_test.php | 104/104 |
| supplier_test.php | 129/129 |
| scenarios.php | 83/83 |
| verify_erd.php | 18/18 |
| web_test.php --write | 86/86 |
| web_test.php (chỉ đọc) | 40/40 |

**MariaDB 10.4 so với các bản đã thử trước**: không có kiểm tra nào cho kết quả khác; 34 CHECK được nạp và chặn đúng. Hai chỗ cần biết khi chạy trên XAMPP:

- PHP 8.0 của XAMPP **tắt GD mặc định** (`;extension=gd` trong `php.ini`). Khi đó mọi lần tải ảnh đều bị từ chối vì code luôn vẽ lại ảnh. Phải bỏ dấu `;` rồi khởi động lại Apache. README đã ghi bước này.
- Trên PowerShell, client `mysql.exe` hiểu sai `-h127.0.0.1`; dùng `--host=127.0.0.1 --port=3307`.

## Danh sách file và giai đoạn tiếp theo

| File | Thay đổi |
| --- | --- |
| includes/supplier.php | Mới: nghiệp vụ UC-S01 đến UC-S05, ô nhập dùng chung cho các trang supplier/ |
| supplier/profile-edit.php | Mới: UC-S01 |
| supplier/products.php | Mới: danh sách, bật bán, tạm ngừng, xóa |
| supplier/product-edit.php | Mới: UC-S02 thông tin và ảnh, UC-S03 bậc giá |
| supplier/surplus.php | Mới: UC-S04 |
| supplier/seasonal.php | Mới: UC-S05 |
| assets/js/supplier.js | Mới: xem trước bảng giá, thẻ dư thừa, kiểm tra ảnh trước khi tải |
| tests/supplier_test.php | Mới: 129 kiểm tra |
| uploads/products/, logos/, covers/, seasonal/ | Mới, mỗi thư mục có index.html rỗng |
| supplier/index.php | Lối tắt, cảnh báo nông sản bị ẩn; đếm đợt đang mở bỏ đợt hết số dư |
| includes/bootstrap.php | Nạp supplier.php |
| includes/labels.php | Nhãn trạng thái nông sản, đợt, mùa vụ; 16 mã nhật ký mới |
| includes/helpers.php, includes/csrf.php | `post_max_bytes()`; nhận ra POST vượt post_max_size và báo rõ dung lượng |
| assets/css/app.css | Kiểu cho ảnh xem trước, thư viện ảnh, bảng bậc giá |
| tests/web_test.php | Phần 10 (12 kiểm tra), thêm uploads/products/ vào danh sách thư mục không liệt kê |
| README.md, CLAUDE.md | Tiến độ, lệnh kiểm thử có cổng, GD trên XAMPP |
| .gitignore | Bỏ qua config.local.php, phiên, log, ảnh tải lên |

Chưa làm trong giai đoạn này: trang Admin duyệt hồ sơ gửi lại (Giai đoạn 9; thông báo đã trỏ sẵn tới `admin/suppliers.php?status=pending`), xử lý đơn hàng của Supplier (Giai đoạn 8), RFQ và báo giá (Giai đoạn 7). Giao diện ở 360, 390, 1366 px đã đo lại sau góp ý kiểm thử (mục Xử lý góp ý).

**Giai đoạn tiếp theo: Giai đoạn 6 – chức năng Buyer** (hồ sơ doanh nghiệp, sổ địa chỉ, yêu thích).
