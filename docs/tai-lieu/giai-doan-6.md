# VựaSố – Giai đoạn 6: Chức năng Buyer

11/12/2026

## Tóm tắt

Giai đoạn 6 hoàn thành ngày 11/12/2026. Doanh nghiệp thu mua tự cập nhật hồ sơ doanh nghiệp (UC-B01), quản lý sổ địa chỉ nhận hàng (UC-B02) và lưu nông sản, nhà cung cấp yêu thích (UC-B03). **Không đổi lược đồ database**: website đang chạy chỉ cần tải đè file mới.

- 1 file nghiệp vụ mới `includes/buyer.php`, 4 trang mới trong `buyer/`, nút ♡ Lưu ở trang chi tiết nông sản và trang hồ sơ nhà cung cấp.
- Mỗi hàm ghi tự kiểm tra tài khoản là Buyer đang hoạt động (BR03), lấy `buyer_id` từ phiên (BR04), chạy trong transaction và khóa dòng `buyers` bằng `SELECT ... FOR UPDATE` trước khi đếm hoặc đổi địa chỉ mặc định.
- Thêm `tests/buyer_test.php` (51 kiểm tra, có phần chạy song song bằng 6 tiến trình) và 27 kiểm tra HTTP trong `web_test.php` (phần 11).
- 17 lần đưa code sai trở lại đều làm test FAIL (bảng ở mục Kiểm thử).

| Bộ kiểm thử | Kết quả trên MariaDB 10.4.32 |
| --- | --- |
| buyer_test.php (mới) | 51/51 |
| web_test.php | 113/113 khi có `--write` (86 cũ + 27 mới), 40/40 khi chỉ đọc |
| verify_db, constraints, auth_test, catalog_test, supplier_test, scenarios, verify_erd | 65, 25, 108, 104, 129, 83, 18: không đổi, đều đạt |

## Các điểm đã thống nhất trước khi làm

- Hồ sơ doanh nghiệp lưu xong áp dụng ngay, không qua duyệt.
- Hồ sơ doanh nghiệp của tài khoản demo bị khóa sửa ở production, như hồ sơ trang trại (`demo_account_locked()`). Sổ địa chỉ và yêu thích không khóa vì cần cho buổi chấm. **Import lại `seed.sql` trước buổi chấm.**
- Nút ♡ chỉ đặt ở trang chi tiết nông sản và trang hồ sơ nhà cung cấp. Thẻ nông sản và AJAX lọc của Giai đoạn 4 giữ nguyên.
- Menu Buyer thêm "Hồ sơ doanh nghiệp" (`includes/site.php`). "Yêu thích" và "Sổ địa chỉ" đã khai sẵn từ Giai đoạn 3 nên tự hiện khi có file.

## Hồ sơ doanh nghiệp (UC-B01) – `buyer/profile.php`

- Loại hình là một trong 5 giá trị ENUM (`BUYER_TYPES`). Tỉnh phải có trong bảng `provinces`. Mã số thuế không bắt buộc và dùng chung quy tắc `tax_code` của `Validator` với hồ sơ trang trại. Điện thoại dùng quy tắc `phone`.
- Logo đi qua `upload_image($file, 'logos', ['max_dim' => SUPPLIER_LOGO_DIM])` (vẽ lại bằng GD, xóa EXIF). `buyer_profile_save()` trả về đường dẫn logo cũ, và trang chỉ xóa file cũ **sau khi** lưu thành công. Lưu lỗi thì xóa logo vừa tải.
- Nhật ký `buyer.update_profile` ghi tên cũ → mới và mã số thuế cũ → mới.
- Form không gửi id nào; hồ sơ sửa luôn là của tài khoản trong phiên.

## Sổ địa chỉ (UC-B02) – `buyer/addresses.php`

- Mỗi Buyer tối đa 20 địa chỉ (`BUYER_MAX_ADDRESSES`). Số địa chỉ được đếm **sau khi** khóa dòng `buyers`, nên nhiều request thêm cùng lúc không vượt được 20.
- Buyer có địa chỉ thì luôn có đúng một địa chỉ mặc định:
  - địa chỉ đầu tiên tự thành mặc định;
  - khi thêm có thể đánh dấu "Đặt làm địa chỉ mặc định";
  - nút "Đặt mặc định" đổi trong một transaction;
  - xóa địa chỉ mặc định thì địa chỉ thêm gần nhất còn lại thành mặc định (`ORDER BY id DESC LIMIT 1`).
- **Form sửa không đổi `is_default`**, kể cả khi request gửi kèm `make_default`.
- Kiểm tra đầu vào:
  - nhãn tối đa 50 ký tự;
  - người nhận dùng quy tắc `person_name`, nên không nhận thẻ HTML;
  - điện thoại người nhận cùng quy tắc với điện thoại tài khoản;
  - địa chỉ chi tiết bắt buộc, 5–255 ký tự.
- Mở `?edit=` hoặc POST bằng id địa chỉ của người khác: 404, hoặc báo "Không tìm thấy địa chỉ của bạn." mà không lộ dữ liệu.
- Đơn hàng, RFQ, hóa đơn lưu bản sao địa chỉ, nên xóa địa chỉ trong sổ không ảnh hưởng đơn cũ.

## Yêu thích (UC-B03) – `buyer/favorite.php`, `buyer/favorites.php`

- Hai hành động rõ ràng là `save` và `remove`, không có "toggle". Bấm hai lần hay mạng gửi lặp vẫn cho đúng kết quả. Lưu trùng (lỗi 1062 của khóa UNIQUE) được coi là đã lưu.
- Chỉ lưu được mục đang hiện công khai:
  - nông sản xét theo `catalog_visible_sql()`;
  - nhà cung cấp xét theo `supplier_visible_sql()`, không viết lại điều kiện;
  - nông sản hết hàng nhưng vẫn hiện công khai thì vẫn lưu được.
- Bỏ lưu xóa theo `buyer_id` của phiên kèm id nông sản hoặc nhà cung cấp, không theo id dòng favorites. Vì vậy Buyer A không thể xóa lượt lưu của B.
- Trang danh sách:
  - 2 tab, mỗi trang một câu JOIN, 20 mục mỗi trang;
  - mục không còn hiện công khai (tạm ngừng, nhà cung cấp bị khóa…) vẫn nằm trong danh sách để bỏ lưu, nhưng không có link và không hiện giá.
- `buyer/favorite.php` chỉ nhận POST; GET trả 405.
  - **AJAX** (header `X-Requested-With`) đọc token CSRF từ header `X-CSRF-Token` (lấy ở meta `csrf-token`) và trả JSON `{ok, saved, message}`.
    - Hết phiên: 401 kèm link đăng nhập; JS chuyển tới trang đăng nhập với `next` là trang đang xem.
    - Sai token: 403 JSON (cùng mã với `abort(419)`, vì Apache không nhận mã 419).
  - **Form thường** (tắt JavaScript) gửi token ở ô `_csrf`, rồi quay về trang cũ theo tham số `return`.
    - `return` chỉ nhận đường dẫn nội bộ qua `safe_next()`; `https://…`, `//…`, `\\…` bị bỏ và chuyển về `buyer/favorites.php`.
- Nút có `aria-pressed`, chữ "Lưu" / "Đã lưu", và vùng `role="status"` cho trình đọc màn hình. JS nằm trong `assets/js/app.js` và gán nội dung bằng `textContent`.
- Supplier xóa hẳn nông sản (Giai đoạn 5) vẫn xóa lượt yêu thích trước trong cùng transaction (khóa ngoại RESTRICT). `buyer_test` có ca kiểm tra riêng cho việc này.

## Bảo mật

- BR04: mọi truy vấn đọc và ghi đều lọc theo `buyer_id` lấy từ phiên. Id gửi lên chỉ dùng để tìm trong phạm vi đó.
- Buyer bị khóa trong lúc đang đăng nhập:
  - request kế tiếp bị đăng xuất (`auth_user()` đọc lại database mỗi request);
  - hàm nghiệp vụ cũng tự báo BR03 (`buyer_ctx()`).
- CSRF cho mọi form POST. GET kèm tham số `action` không đổi dữ liệu.
- XSS: tên doanh nghiệp, nhãn địa chỉ, địa chỉ có `<script>` được in dạng chữ ở hồ sơ, sổ địa chỉ, bảng điều khiển.

## Chạy thử trên XAMPP

Đăng nhập `bepviet@vuaso.vn`, mật khẩu `Vuaso@123`:

1. **Bảng điều khiển**: có lối tắt Yêu thích, Sổ địa chỉ, Hồ sơ doanh nghiệp.
2. **Hồ sơ doanh nghiệp**: đổi loại hình, tên, logo rồi lưu; nhập mã số thuế "123" thì có lỗi. Trên production, tài khoản demo thấy form bị khóa.
3. **Sổ địa chỉ**: thêm địa chỉ, đặt mặc định, sửa (mặc định không đổi), xóa địa chỉ mặc định (địa chỉ thêm gần nhất thành mặc định).
4. **Nông sản → chi tiết**: bấm ♡ Lưu, nút đổi thành "Đã lưu" mà không tải lại trang. Mở **Yêu thích** thấy nông sản vừa lưu; bấm "Bỏ lưu".
5. **Nhà cung cấp → hồ sơ**: bấm ♡ Lưu, rồi xem tab Nhà cung cấp trong Yêu thích.
6. Đăng nhập Supplier rồi mở `buyer/addresses.php`: 403.

Cập nhật hosting: tải đè các file mới từ `vuaso-upload-hosting.zip` (bỏ qua thư mục `install/`, giữ `config/config.local.php`, `storage/`, `uploads/`). Không có câu ALTER nào.

## Kiểm thử

```
php tests/buyer_test.php "mysql:host=127.0.0.1;port=3307;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/web_test.php http://localhost/agri-b2b --write
```

`buyer_test.php` gọi thẳng các hàm trong `includes/buyer.php`.

- Script tạo 4 Buyer và 1 Supplier thử (email `@kiemthu.vuaso.test`), rồi xóa hết khi chạy xong, kể cả file logo.
- Phần chạy song song gọi lại chính file đó bằng tham số `--child=` với giờ bắt đầu chung, giống `scenarios.php`.

| Nhóm | Số kiểm tra | Nội dung chính |
| --- | --- | --- |
| Hồ sơ | 10 | Hợp lệ, 4 ô sai, mã số thuế cùng quy tắc với hồ sơ trang trại, nhật ký tên/mã số thuế, logo cũ trả về để xóa sau, `<script>` lưu nguyên văn, demo bị khóa ở production (mã 3), sổ địa chỉ của demo không khóa |
| Sổ địa chỉ | 18 | Độ dài nhãn/địa chỉ, 8 số điện thoại mẫu cho cùng kết quả với điện thoại tài khoản, địa chỉ đầu tiên mặc định, sửa không đổi mặc định, xóa mặc định chọn id lớn nhất, giới hạn 20, **6 request thêm song song khi còn 2 chỗ → đúng 2 thành công**, **6 request đặt mặc định song song → đúng 1 mặc định** |
| Yêu thích | 13 | Lưu, lưu trùng (1062), hết hàng vẫn lưu, tạm ngừng / chưa duyệt / nhà cung cấp bị khóa không lưu được, danh sách đánh dấu mục không công khai, phân trang 24 mục, Supplier xóa hẳn nông sản đang được 2 Buyer lưu |
| Tấn công | 6 | A sửa, xóa, đặt mặc định địa chỉ của B bằng id của B; A bỏ lưu bằng id mục B đã lưu; dữ liệu B không đổi |
| Vai trò, BR03, dọn dẹp | 4 | Buyer bị khóa: 6 hàm đều báo BR03; Supplier gọi hàm Buyer; `safe_next()` bỏ `https://evil.test`, `//evil.test`, `\\evil.test`; dữ liệu thử đã được dọn hết |

Phần 11 mới của `web_test.php` (chỉ chạy với `--write`, 27 kiểm tra):

- Lưu hồ sơ; tên có `<script>` in dạng chữ ở `buyer/profile.php` và `buyer/index.php`.
- Thêm địa chỉ có nhãn `<script>`, được in dạng chữ. Tên người nhận có `<script>` bị từ chối, giá trị in lại đã thoát HTML.
- POST không token: 403. GET `?action=delete`: không xóa. Supplier mở 3 trang Buyer: 403.
- Buyer khác mở, sửa, đặt mặc định, xóa địa chỉ của `bepviet` bằng id của bepviet: bị chặn, sổ địa chỉ của bepviet không đổi.
- AJAX lưu/bỏ lưu với token ở header. Lưu hai lần vẫn `saved=true`. Tải lại trang thấy `aria-pressed="true"`.
- AJAX không token: 403 JSON. AJAX khi hết phiên: 401 JSON có link đăng nhập. Supplier gửi AJAX: 403. GET: 405.
- Form thường quay về đúng trang cũ. `return=https://evil.test`, `//evil.test`, `\\evil.test`, `https:/\evil.test` đều bị bỏ.
- Khách thấy nút "Đăng nhập để lưu". Trang hồ sơ nhà cung cấp có nút ♡.

### Chứng minh test bắt được lỗi (đưa code sai trở lại rồi chạy)

| # | Code sai đưa vào | File | Test FAIL |
| --- | --- | --- | --- |
| M1 | Bỏ `FOR UPDATE` dòng buyers | includes/buyer.php `buyer_ctx()` | buyer_test: song song thêm địa chỉ (24 địa chỉ, 6/6 thành công), song song đặt mặc định (deadlock) |
| M2 | Form sửa đổi mặc định theo `make_default` | `buyer_address_save()` | 2 ca "Sửa địa chỉ … không đổi mặc định" |
| M3 | Xóa mặc định chọn `ORDER BY id ASC` | `buyer_address_delete()` | "chọn địa chỉ có id lớn nhất" |
| M4 | Khóa địa chỉ không lọc `buyer_id` | `buyer_lock_address()` | 3 ca A sửa/xóa/đặt mặc định của B, dữ liệu B đổi |
| M5 | Bỏ lưu không lọc `buyer_id` | `buyer_favorite_remove()` | "chỉ xóa lượt lưu của A", dữ liệu B đổi |
| M6 | Không bắt lỗi 1062 | `buyer_favorite_save()` | PDOException 1062 |
| M7 | Không kiểm tra hiện công khai | `buyer_favorite_save()` | "Nông sản tạm ngừng không lưu được", FK 1452 |
| M8 | Bỏ khóa hồ sơ demo | `buyer_profile_save()` | "Production: tài khoản demo không sửa được hồ sơ" |
| M9 | Bỏ kiểm tra tài khoản bị khóa | `buyer_ctx()` | "Buyer bị khóa: 6 hàm đều báo BR03" (0/6) |
| M10 | Danh sách coi mọi mục là công khai | `buyer_favorites()` | "mục của nhà cung cấp bị khóa … đánh dấu" |
| M11 | Xóa nông sản không xóa favorites trước | includes/supplier.php | FK 1451 ở ca xóa nông sản đang được lưu |
| M12 | Điện thoại người nhận bỏ quy tắc `phone` | `buyer_address_validate()` | 2 ca (4/8 số mẫu khớp) |
| M13 | Nhãn tối đa 100 thay vì 50 | `buyer_address_validate()` | "Nhãn 51 ký tự … báo lỗi" |
| M14 | `return` không qua `safe_next()` | buyer/favorite.php | web_test: 4 ca return độc hại |
| M15 | In nhãn địa chỉ không `e()` | buyer/addresses.php | web_test: 2 ca XSS |
| M16 | AJAX hết phiên dùng `require_role()` (302) | buyer/favorite.php | web_test: "AJAX khi hết phiên: 401" |
| M17 | Nhận cả GET | buyer/favorite.php | web_test: "GET … 405, không lưu gì" |

Sau mỗi lần, file được chép lại từ bản sao lưu và so khớp từng byte.

### Lỗi tìm thấy khi thử giao diện

Khi bấm ♡ trong trình duyệt, JS gửi request tới `[object HTMLInputElement]` thay vì `buyer/favorite.php`. Nguyên nhân là form có ô `<input name="action">`, nên `form.action` trả về chính ô đó. Đã sửa bằng `form.getAttribute('action')`. Các script PHP không chạy JavaScript nên không bắt được lỗi này. Đã thử lại trong trình duyệt:

- lưu và bỏ lưu đổi `aria-pressed`, chữ và biểu tượng, danh sách Yêu thích khớp;
- đăng xuất ở nền rồi bấm nút thì chuyển tới `auth/login.php?next=marketplace%2Fproduct.php%3Fid%3D1`.

Lỗi JS (khác lỗi JSON do server trả) giờ hiện "Không lưu được, vui lòng thử lại." thay vì thông báo kỹ thuật.

Góp ý của kiểm thử độc lập (11/12/2026, kết luận Đạt): sau một lần lưu lỗi, lần lưu thành công kế tiếp hiện câu thông báo bằng chữ đỏ. Đã sửa: nhánh thành công đặt lại ô thông báo về `visually-hidden` (trình đọc màn hình vẫn đọc). Thử lại trong trình duyệt: lỗi → chữ đỏ, thành công → ẩn, bỏ lưu → ẩn.

### Kết quả trên database mới import (MariaDB 10.4.32, PHP 8.0.30, Apache 2.4.58)

| Script | Kết quả |
| --- | --- |
| verify_db.php | 65/65 (65/65 lại sau cùng) |
| constraints.php | 25/25 |
| auth_test.php | 108/108 |
| catalog_test.php | 104/104 |
| supplier_test.php | 129/129 |
| buyer_test.php | 51/51 |
| scenarios.php | 83/83 |
| verify_erd.php | 18/18 |
| web_test.php --write | 113/113 |
| web_test.php (chỉ đọc) | 40/40 |

### Độ rộng trang (scrollWidth / clientWidth, đăng nhập bepviet)

| Trang | 360 | 390 | 768 | 1366 |
| --- | --- | --- | --- | --- |
| buyer/index.php | 345/345 | 375/375 | 753/753 | 1351/1351 |
| buyer/profile.php | 345/345 | 375/375 | 753/753 | 1351/1351 |
| buyer/addresses.php (và ?edit=1) | 345/345 | 375/375 | 753/753 | 1351/1351 |
| buyer/favorites.php (2 tab) | 345/345 | 375/375 | 753/753 | 1366/1366 |
| marketplace/product.php?id=1 (có ♡) | 345/345 | 375/375 | 753/753 | 1351/1351 |
| suppliers/view.php (có ♡) | 345/345 | 375/375 | 753/753 | 1351/1351 |

Không trang nào tràn ngang. Chênh 15 px là thanh cuộn dọc; trang Yêu thích ở 1366 px ngắn nên không có thanh cuộn.

## Danh sách file và giai đoạn tiếp theo

| File | Thay đổi |
| --- | --- |
| includes/buyer.php | Mới: nghiệp vụ UC-B01 đến UC-B03, `favorite_button()` |
| buyer/profile.php | Mới: UC-B01 |
| buyer/addresses.php | Mới: UC-B02 |
| buyer/favorite.php | Mới: endpoint lưu/bỏ lưu (AJAX và form thường) |
| buyer/favorites.php | Mới: danh sách yêu thích, 2 tab, phân trang |
| tests/buyer_test.php | Mới: 51 kiểm tra |
| buyer/index.php | Lối tắt, nhắc thêm địa chỉ khi sổ địa chỉ trống |
| marketplace/product.php, suppliers/view.php | Nút ♡ Lưu (chỉ khi mục đang hiện công khai) |
| assets/js/app.js | Xử lý nút ♡ |
| assets/css/app.css | Sổ địa chỉ, danh sách yêu thích, nút ♡ |
| includes/bootstrap.php, labels.php, site.php | Nạp buyer.php; 4 mã nhật ký; menu "Hồ sơ doanh nghiệp" |
| tests/web_test.php | Phần 11 (27 kiểm tra) |
| README.md, CLAUDE.md | Tiến độ, lệnh và kết quả kiểm thử |

Chưa làm trong giai đoạn này, theo đúng phạm vi đã thống nhất:

- nút ♡ trên thẻ nông sản và kết quả lọc AJAX;
- dùng sổ địa chỉ khi đặt hàng (Giai đoạn 8) và khi gửi RFQ (Giai đoạn 7): lấy địa chỉ mặc định bằng `buyer_addresses()` (dòng đầu là mặc định);
- kiểm thử tự động cho JavaScript: các script hiện tại chỉ chạy PHP qua HTTP, nên JS được thử tay trong trình duyệt như trên.

**Giai đoạn tiếp theo: Giai đoạn 7 – RFQ, báo giá, thương lượng.**
