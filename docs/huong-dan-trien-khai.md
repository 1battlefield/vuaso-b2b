# VựaSố – Hướng dẫn triển khai lên hosting

Tài liệu này dùng cho bản cuối (Giai đoạn 13). Có hai file zip ở `C:\Users\LENOVO\Downloads\vuaso-ban-cuoi\`:

| File | Dùng để | Nội dung |
| --- | --- | --- |
| `vuaso-ban-day-du.zip` | Nộp đồ án, chạy trên XAMPP, chạy kiểm thử | Toàn bộ mã nguồn, `tests/`, `docs/`, `README.md`, `CLAUDE.md`, `database/erd/` |
| `vuaso-upload-hosting.zip` | Tải lên hosting | Chỉ phần website cần chạy. Đã bỏ `tests/`, `docs/`, `README.md`, `CLAUDE.md`, `.gitignore`, `database/erd/`; vẫn giữ `install/` |

Cả hai zip **không có**:
- `config/config.local.php` (thông tin database của máy phát triển);
- `storage/installed.lock`, `storage/install-code.txt`;
- file phiên trong `storage/sessions/` và file log trong `storage/logs/`;
- ảnh do người dùng tải lên trong `uploads/`.

Các thư mục rỗng vẫn có file `index.html` và `.htaccess` chặn truy cập trực tiếp.

## Yêu cầu của hosting

- PHP 8.0 trở lên, có các extension `pdo_mysql`, `mbstring`, `gd`, `fileinfo`. Thiếu GD thì không tải ảnh được.
- MariaDB 10.4 trở lên hoặc MySQL 8.0.16 trở lên. Bản cũ hơn không có CHECK, nên trình cài đặt từ chối.
- Apache có đọc `.htaccess` (InfinityFree và hosting cPanel đều có).
- Có tên miền (tên miền phụ miễn phí của hosting cũng được) và nên có HTTPS.

## Các bước đưa lên hosting

1. **Tạo database** trong bảng điều khiển hosting. Ghi lại *MySQL Hostname*, tên database, user và mật khẩu.
   InfinityFree: hostname có dạng `sqlXXX.infinityfree.com` (không phải `localhost`), tên database và user bắt đầu bằng `if0_`.
2. **Tải file lên.** Giải nén `vuaso-upload-hosting.zip` **trên máy tính**. Zip có một thư mục gốc tên `vuaso/`.
   - Mở thư mục `vuaso/`, chọn **toàn bộ nội dung bên trong** (`index.php`, `.htaccess`, `account/`, `admin/`, `install/`…), rồi dùng FileZilla tải vào thư mục gốc của website: `htdocs` (InfinityFree) hoặc `public_html` (cPanel).
   - **Không tải cả thư mục `vuaso/`**: website sẽ nằm ở `ten-mien/vuaso/` thay vì ở gốc tên miền.
   - Tải xong, trong `htdocs` / `public_html` phải thấy ngay `index.php` và `install/`, không phải thư mục `vuaso/`.
   - Phải có các file `.htaccess` ở thư mục gốc và trong `config/`, `storage/`, `uploads/`, `database/`, `includes/`. FileZilla tải cả file bắt đầu bằng dấu chấm; macOS ẩn các file này trong Finder nhưng chúng vẫn được tải nếu chọn từ FileZilla.
   - Hai thư mục `storage/` và `uploads/` phải ghi được. Hosting thường để sẵn quyền 755, là đủ.
3. **Cài qua trình cài đặt.** Mở `https://ten-mien/install/` ngay sau khi tải xong.
   - **Mã cài đặt**: trang tự tạo file `storage/install-code.txt` ở lần mở đầu tiên. Mở file này bằng File Manager hoặc FileZilla để đọc mã. Trình duyệt bị chặn đọc thư mục `storage/`, nên người khác không xem được mã.
   - Điền thông tin database ở bước 1.
   - Đặt **email riêng** và **mật khẩu mới** cho Admin. Trên tên miền thật, trình cài đặt không nhận email `admin@vuaso.vn` đã công bố.
   - Chọn **nạp dữ liệu demo** để có tài khoản và dữ liệu cho buổi chấm.
   - Bấm cài. Trình cài đặt nạp `database.sql`, `init.sql` (và `seed.sql` nếu chọn), ghi `config/config.local.php`, xóa file mã, rồi tự khóa bằng `storage/installed.lock`.
4. **Xóa thư mục `install/`** bằng File Manager hoặc FileZilla. Nếu còn, trang quản trị sẽ hiện cảnh báo tới khi xóa.
5. **Bật HTTPS bắt buộc.** Khi địa chỉ `https://` đã mở được, sửa `config/config.local.php`: đổi `'force_https' => false` thành `true`. Nếu cài bằng địa chỉ https thì có thể đã chọn sẵn ô này lúc cài.
6. **Thử trên trình duyệt.**
   - Trang chủ và Marketplace có dữ liệu.
   - Đăng nhập được bằng Admin vừa đặt, một Supplier và một Buyer demo (bảng tài khoản ở cuối tài liệu).
   - Ở khung *Hoạt động gần đây* của trang quản trị, dòng "Máy chủ đang ghi địa chỉ IP của bạn là…" phải trùng IP thật của bạn. Nếu khác, xem mục *Website đứng sau proxy* trong README của bản đầy đủ.

### Cài không qua trình cài đặt (khi hosting chặn trang cài)

1. Trong phpMyAdmin của hosting, import lần lượt `database/database.sql`, `database/init.sql`, `database/seed.sql`.
2. Chép `config/config.sample.php` thành `config/config.local.php` rồi điền host, tên database, user, mật khẩu.
3. Xóa thư mục `install/`.
4. Đăng nhập `admin@vuaso.vn` (mật khẩu `Vuaso@123`) và **đổi mật khẩu ngay** (bước 3 của mục sau).
5. Đổi email Admin sang email riêng trong phpMyAdmin: bảng `users`, dòng có `role_id` = 1. Trang quản trị nhắc cho tới khi đổi.

## Trước buổi chấm (làm theo thứ tự)

1. **Import lại `database/seed.sql`** bằng phpMyAdmin (tab Import, chọn đúng database). Việc này đưa dữ liệu demo về như ban đầu:
   - xóa tài khoản và dữ liệu do người xem tự tạo;
   - xóa các lần chặn đăng nhập theo IP;
   - các ngày trong seed tính theo `NOW()`, nên đơn và biểu đồ dashboard lại rơi vào các tháng gần đây.

   Tài khoản Admin không bị ảnh hưởng: email và mật khẩu đã đổi được giữ nguyên.
2. **Xóa `storage/logs/php-error.log`** nếu có, để log chỉ còn lỗi phát sinh trong buổi chấm. Website tự tạo lại file khi cần.
3. **Đổi mật khẩu Admin** nếu vẫn còn là mật khẩu demo:
   - đăng nhập Admin → menu tài khoản → *Đổi mật khẩu* (`account/password.php`);
   - mật khẩu mới ít nhất 8 ký tự; đừng dùng lại mật khẩu demo;
   - khi Admin còn dùng `Vuaso@123`, đầu mọi trang của Admin hiện cảnh báo "đang dùng mật khẩu demo".
4. Kiểm tra lại thư mục `install/` đã bị xóa.
5. Thử nhanh một vòng: Buyer thêm vào giỏ và đặt hàng → Supplier xác nhận → bảng điều khiển hiện số liệu.

## Cập nhật website đã cài

Khi có bản sửa:
- tải đè nội dung bên trong thư mục `vuaso/` của `vuaso-upload-hosting.zip` mới;
- **bỏ qua thư mục `install/`**;
- **không xóa** `config/config.local.php`, `storage/`, `uploads/` trên hosting.

Giai đoạn 9–13 không đổi lược đồ database nên không cần chạy câu SQL nào thêm.

## Lưu ý an toàn

- Không tải `tests/`, `docs/`, `README.md`, `CLAUDE.md` lên hosting. Zip hosting đã bỏ sẵn.
- Không chạy các script trong `tests/` trên database của website thật: chúng tạo và xóa dữ liệu thử.
- Tài khoản demo Supplier và Buyer dùng chung mật khẩu `Vuaso@123`. Trên hosting, các tài khoản này bị khóa sửa hồ sơ, ảnh đại diện và mật khẩu, để người xem không làm hỏng kịch bản chấm.

## Tài khoản demo (sau khi nạp seed)

Mật khẩu chung: `Vuaso@123`. Admin là tài khoản đã đặt lúc cài; nếu import tay thì dùng `admin@vuaso.vn`.

| Vai trò | Email |
| --- | --- |
| Supplier | dongduong@vuaso.vn, hamthuan@vuaso.vn, caibe@vuaso.vn, mocchau@vuaso.vn, nongsanmienbac@vuaso.vn, gaost25@vuaso.vn, rauhuucocuchi@vuaso.vn |
| Supplier chờ duyệt / bị từ chối | caphekrongpac@vuaso.vn / nongsanhaiduong@vuaso.vn |
| Buyer | bepviet@vuaso.vn, xanhmart@vuaso.vn, anphat@vuaso.vn, nhaminh@vuaso.vn |
| Buyer bị khóa | phoco@vuaso.vn |

## Kết quả thử cài mới từ zip hosting

Thử ngày 14/12/2026 trên XAMPP của máy phát triển (PHP 8.0.30, Apache 2.4.58, MariaDB 10.4.32 cổng 3307), giả lập một hosting mới:
- giải nén `vuaso-upload-hosting.zip` vào thư mục khác: `C:\xampp\htdocs\vuaso-thu`;
- tạo database rỗng `vuaso_thu`.

| Bước | Kết quả |
| --- | --- |
| Mở trang chủ trước khi cài | 503 "không kết nối được cơ sở dữ liệu" (chưa có `config.local.php`), log ghi một dòng lỗi kết nối |
| Mở `install/` | Kiểm tra máy chủ: 9/9 mục đạt (PHP 8.0, PDO MySQL, đủ 3 file SQL, fileinfo, GD, mbstring, ghi được `config/`, `storage/`, `uploads/`) |
| Mã cài đặt | Trang tự tạo `storage/install-code.txt`; mở file đó qua HTTP bị chặn (403) |
| Cài: cổng 3307, database `vuaso_thu`, Admin riêng, nạp demo, môi trường production | "Cài đặt xong": MariaDB 10.4.32, 32/32 bảng, CHECK 34/34, 148 câu SQL, dữ liệu demo đã nạp |
| Sau khi cài | Có `config/config.local.php` và `storage/installed.lock`, file mã đã bị xóa; mở lại `install/` báo "đã được cài đặt", không cài đè được |
| Chặn truy cập trực tiếp | `config/config.local.php` và `database/seed.sql` qua HTTP: 403 |
| Đăng nhập Admin vừa đặt | Vào trang quản trị; dashboard có biểu đồ, giá trị giao dịch toàn sàn 143.635.000 đ (như bản phát triển); có cảnh báo đỏ "Thư mục install/ vẫn còn trên máy chủ" |
| Xóa thư mục `install/` | Cảnh báo biến mất |
| Tài khoản demo Buyer (production) | Đăng nhập được; trang hồ sơ báo tài khoản demo không sửa được thông tin (đúng thiết kế) |
| `verify_db.php` trên `vuaso_thu` | 67/67 |
| `web_test.php http://localhost/vuaso-thu` (chỉ đọc) | 40/40 |

Kết luận: zip hosting đủ file để cài mới, không có file của máy phát triển, và trình cài đặt chạy đúng từ đầu tới cuối.
Chưa thử được trên hosting thật: theo yêu cầu, tôi không tự tải lên hosting.
