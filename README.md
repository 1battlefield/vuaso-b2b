# VựaSố – Sàn nông sản B2B

Đồ án môn Mã nguồn mở: **Xây dựng nền tảng kết nối và giao dịch nông sản B2B giữa nhà sản xuất và doanh nghiệp thu mua.**

Công nghệ: PHP thuần (8.0 trở lên), MySQL/MariaDB qua PDO, HTML5, CSS3, JavaScript, AJAX, Bootstrap 5, Chart.js.
Không dùng framework backend. Cùng một mã nguồn chạy được trên XAMPP (localhost) và trên hosting có tên miền thật.

**Yêu cầu database: MariaDB 10.4 trở lên hoặc MySQL 8.0.16 trở lên.** Nhiều quy tắc dữ liệu dựa vào ràng buộc CHECK;
MySQL 5.7 và MySQL 8.0 trước 8.0.16 đọc nhưng bỏ qua CHECK nên không được hỗ trợ. Câu `SELECT` đầu `database.sql`
dừng việc import trên các máy chủ đó (lỗi `#1109 Unknown table 'CHECK_CONSTRAINTS'`), và website kiểm tra lại phiên bản
mỗi khi kết nối (`includes/db.php`).

## Tiến độ

| Giai đoạn | Nội dung | Trạng thái |
| --- | --- | --- |
| 1 | Phân tích nghiệp vụ, tác nhân, use case | Xong, cập nhật theo các góp ý 04/12 và 05/12/2026 |
| 2 | ERD và cơ sở dữ liệu (`database/`, `tests/`) | Xong, cập nhật theo góp ý 04/12, góp ý ERD và góp ý hoàn thiện 05/12/2026 |
| 3 | Cấu hình, kết nối database, đăng ký/đăng nhập, phân quyền, thông tin cá nhân, trình cài đặt để đưa lên hosting | Xong 10/12/2026, cập nhật theo góp ý cùng ngày |
| 4 | Trang chủ, Marketplace (tìm, lọc, sắp xếp bằng AJAX), chi tiết nông sản và tính giá, chợ dư thừa, mùa vụ, hồ sơ nhà cung cấp | Xong 10/12/2026 |
| 5 | Chức năng Supplier: hồ sơ trang trại, nông sản và ảnh, bậc giá, đợt dư thừa, nguồn cung mùa vụ | Xong 11/12/2026 |
| 6 | Chức năng Buyer: hồ sơ doanh nghiệp, sổ địa chỉ nhận hàng, yêu thích | Xong 11/12/2026 |
| 7 | RFQ, báo giá, thương lượng | Xong 11/12/2026, đạt kiểm thử hồi quy 12/12/2026 |
| 8 | Giỏ hàng, đặt hàng, quản lý đơn, thanh toán mô phỏng, hóa đơn | Xong 12/12/2026, bổ sung ca đồng thời 13/12/2026 |
| 9 | Quản trị (Admin): tài khoản, duyệt nhà cung cấp, danh mục, kiểm duyệt nội dung, RFQ, đơn, thanh toán, nội dung trang chủ, nhật ký | Xong 13/12/2026 |
| 10 | Thông báo (chuông AJAX), hỏi đáp trên nông sản, nhắn tin Buyer–Supplier, đánh giá đơn hoàn thành, Admin quản lý bình luận / đánh giá | Xong 13/12/2026 |
| 11 | Thống kê và dashboard: doanh thu / chi tiêu / giá trị giao dịch theo tháng (Chart.js), bảng xếp hạng, số đơn theo trạng thái | Xong 13/12/2026 |
| 12 | Kiểm thử và hoàn thiện: kịch bản end-to-end qua HTTP, rà bảo mật tĩnh, quét giao diện 85 trang × 4 khổ | Xong 13/12/2026 |
| 13 | Đóng gói bản cuối (2 zip), hướng dẫn triển khai `docs/huong-dan-trien-khai.md`, thử cài mới từ zip hosting | Xong 14/12/2026 (chưa tải lên hosting thật) |

Từ Giai đoạn 3, website đưa lên hosting được ngay; mỗi giai đoạn sau chỉ cần tải đè các file mới lên.
**Khi tải đè bản mới lên website đã cài, bỏ qua thư mục `install/`** (và giữ nguyên `config/config.local.php`, `storage/`, `uploads/`).
Lỡ chép cả `install/` thì trình cài đặt vẫn tự khóa nên không nguy hiểm, nhưng trang quản trị sẽ nhắc lại: xóa thư mục đó lần nữa.

## Đưa lên hosting (InfinityFree hoặc hosting cPanel)

Dùng file `vuaso-upload-hosting.zip` (chỉ gồm file website cần chạy, không có `tests/`, `docs/`, ảnh ERD, README). Hướng dẫn đầy đủ, kèm việc cần làm trước buổi chấm: `docs/huong-dan-trien-khai.md`.

1. Tạo tài khoản hosting và một database trong bảng điều khiển; ghi lại **MySQL Hostname, tên database, user, mật khẩu**.
   InfinityFree: hostname dạng `sqlXXX.infinityfree.com` (không phải `localhost`), tên database và user bắt đầu bằng `if0_`.
   Hosting trả phí: hỏi trước phiên bản database (cần MariaDB 10.4+ hoặc MySQL 8.0.16+).
2. Giải nén zip **trên máy tính**, rồi tải toàn bộ nội dung bên trong thư mục `vuaso/` (không tải cả thư mục `vuaso/`, nếu không website sẽ nằm ở `ten-mien/vuaso/`) vào thư mục gốc website
   (`htdocs` trên InfinityFree, `public_html` trên cPanel) bằng FileZilla, dùng thông tin FTP trong bảng điều khiển.
   Nhớ tải cả các file `.htaccess` (macOS ẩn file bắt đầu bằng dấu chấm; FileZilla vẫn tải lên nếu kéo cả thư mục).
   File Manager trên web có nút "Upload and unzip", nhưng InfinityFree khuyên giải nén ở máy rồi tải bằng FTP vì giải nén trên web hay lỗi.
3. Mở `https://ten-mien/install/` **ngay sau khi tải file lên**. Ô *Mã cài đặt* lấy từ file `storage/install-code.txt`
   (mở bằng File Manager hoặc FileZilla; trình duyệt bị chặn đọc thư mục `storage/`). Điền thông tin database, **email riêng**
   và **mật khẩu mới cho Admin** (trên tên miền thật, trình cài đặt không nhận `admin@vuaso.vn` đã công bố), chọn có nạp dữ liệu demo hay không.
   Trình cài đặt nạp `database.sql`, `init.sql`, `seed.sql`, ghi `config/config.local.php`, xóa file mã rồi tự khóa.
4. Xóa thư mục `install/` bằng File Manager (trang quản trị nhắc nếu còn).
5. Khi địa chỉ `https://` đã mở được: mở `config/config.local.php`, đổi `'force_https' => false` thành `true`
   (hoặc chọn sẵn ô này khi cài qua https). Đổi xong chờ vài giây để PHP nạp lại file.
6. Thử trên tên miền bằng trình duyệt theo bảng kiểm tra trong tài liệu Giai đoạn 3 (đăng ký, đăng nhập 3 vai trò, chặn sau 5 lần sai,
   ảnh đại diện, đổi mật khẩu). Với hosting không có lớp chống bot, chạy thêm `php tests/web_test.php https://ten-mien` từ máy cá nhân
   (chỉ đọc, không tạo dữ liệu); InfinityFree bắt mọi request phải qua trang kiểm tra JavaScript nên script này dừng và báo ở đó.
   Kiểm tra luôn địa chỉ IP: ở khung *Hoạt động gần đây* của trang quản trị, dòng "Máy chủ đang ghi địa chỉ IP của bạn là…"
   phải trùng IP thật của bạn (xem bằng một trang tra IP). Chỉ khi khác thì mới làm theo mục *Website đứng sau proxy* bên dưới.
7. **Trước buổi chấm**, import lại `seed.sql` bằng phpMyAdmin: dữ liệu demo về như ban đầu, tài khoản người xem tự đăng ký và các lần
   chặn đăng nhập theo IP bị xóa; Admin cùng email và mật khẩu đã đổi giữ nguyên.

Nếu không dùng trình cài đặt: import `database.sql` → `init.sql` → (tùy chọn) `seed.sql` bằng phpMyAdmin của hosting,
chép `config/config.sample.php` thành `config/config.local.php` rồi điền thông tin database, sau đó đăng nhập Admin
và đổi mật khẩu ngay (website hiện cảnh báo khi Admin còn dùng mật khẩu demo). Đổi luôn email `admin@vuaso.vn` sang email riêng
trong phpMyAdmin (bảng `users`, dòng có `role_id` = 1); trang quản trị cảnh báo cho tới khi đổi.

Tải phiên bản mới của các giai đoạn sau: tải đè các file trong zip mới, **không xóa** `config/config.local.php`,
`storage/` và `uploads/` trên hosting.

### Website đứng sau proxy (tên miền đi qua Cloudflare, proxy của hosting)

Khi đó máy chủ thấy mọi người dùng cùng một địa chỉ (của proxy), nên chặn đăng nhập theo IP chặn nhầm cả người khác.

**Chỉ bật khi dòng IP trên trang quản trị khác IP thật của bạn.** Nếu IP hiện đúng của bạn mà trang vẫn nhắc về header
`X-Forwarded-For`, header đó do mạng của bạn thêm (proxy công ty, trường học), không phải hosting đứng sau proxy: không cần bật.
Bật nhầm thì máy chủ sẽ tin header gửi từ địa chỉ của mạng đó. Trang quản trị chỉ cảnh báo đỏ khi kết nối đến từ địa chỉ
nội bộ hoặc Cloudflare kèm header proxy; kết nối từ địa chỉ công khai kèm header thì chỉ nhắc so IP.

Khi cần bật: mở `config/config.local.php`, bỏ hai dấu `//` ở dòng có sẵn cuối file (trình cài đặt ghi sẵn) và điền giá trị trang
quản trị gợi ý, hoặc thêm dòng này ngay trên dòng đóng cuối file (`);` hoặc `];`):

```php
'security' => ['trusted_proxies' => ['cloudflare']],   // Cloudflare; proxy của hosting: điền địa chỉ trang quản trị báo, ví dụ ['127.0.0.1']
```

Chỉ khai báo proxy thật sự đứng trước website: địa chỉ đã khai báo được tin header `X-Forwarded-For`. Giá trị `'cloudflare'`
gồm các dải IP Cloudflare công bố tại https://www.cloudflare.com/ips/ (cập nhật lần cuối 28/09/2023).

## Chạy trên XAMPP

1. Chép thư mục dự án vào `C:\xampp\htdocs\agri-b2b`. Bật GD: mở `C:\xampp\php\php.ini`, đổi `;extension=gd` thành `extension=gd`
   (PHP 8.0 của XAMPP tắt sẵn; thiếu GD thì mọi lần tải ảnh bị từ chối vì ảnh luôn được vẽ lại). Start **Apache** và **MySQL** trong XAMPP Control Panel.
2. Vào http://localhost/phpmyadmin → **New** → database `agri_b2b`, collation `utf8mb4_unicode_ci`.
3. Chọn một trong hai cách:
   - Mở http://localhost/agri-b2b/install/ (mã cài đặt trong `C:\xampp\htdocs\agri-b2b\storage\install-code.txt`; host `127.0.0.1`,
     user `root`, mật khẩu để trống, database `agri_b2b`), hoặc
   - Import lần lượt `database/database.sql`, `database/init.sql`, `database/seed.sql` bằng phpMyAdmin. Không cần tạo
     `config.local.php` vì cấu hình mặc định đã khớp XAMPP; muốn thấy lỗi chi tiết thì tạo file này với `'env' => 'development'`.
4. Mở http://localhost/agri-b2b/.

- MySQL của XAMPP chạy ở cổng khác 3306 (ví dụ máy đã có dịch vụ MySQL80 chiếm 3306): tạo `config/config.local.php` chỉ gồm
  `<?php return ['db' => ['host' => '127.0.0.1', 'port' => 3307, 'name' => 'agri_b2b', 'user' => 'root', 'pass' => '']];`
  và thêm `port=3307;` vào DSN của lệnh kiểm thử. Không đóng gói file này vào zip.
- Đưa dữ liệu demo về ban đầu: import lại `seed.sql` (file tự xóa dữ liệu demo cũ, giữ dữ liệu khởi tạo).
- Database đã import trước bản ngày 10/12/2026: chạy thêm hai câu trong tab SQL của phpMyAdmin (cài mới thì không cần):
  `ALTER TABLE activity_logs ADD INDEX idx_activity_user_action (user_id, action, id), DROP INDEX idx_activity_user;` và
  `UPDATE site_contents SET content = 'Mua trực tiếp từ hợp tác xã và trang trại. Giá theo số lượng, báo giá cạnh tranh, giao dịch minh bạch.' WHERE id = 1;`
- Tạo lại toàn bộ: import lại `database.sql` → `init.sql` → `seed.sql`, hoặc xóa `config/config.local.php` và
  `storage/installed.lock` rồi chạy lại trình cài đặt với ô "Xóa các bảng VựaSố đã có".

## Tài khoản demo

Mật khẩu chung: `Vuaso@123`

Khi website chạy production (mặc định nếu `config.local.php` không đặt `'env' => 'development'`), các tài khoản Supplier, Buyer
dưới đây không đổi được thông tin cá nhân, ảnh đại diện và mật khẩu, để người xem bản công khai không làm hỏng kịch bản chấm.
Thử các chức năng đó bằng tài khoản tự đăng ký. Tắt việc khóa: `'security' => ['lock_demo_accounts' => false]` trong `config.local.php`.

| Vai trò | Email |
| --- | --- |
| Admin (trong `init.sql`) | admin@vuaso.vn (cài bằng `install/` thì dùng email và mật khẩu đã đặt khi cài) |
| Supplier | dongduong@vuaso.vn, hamthuan@vuaso.vn, caibe@vuaso.vn, mocchau@vuaso.vn, nongsanmienbac@vuaso.vn, gaost25@vuaso.vn, rauhuucocuchi@vuaso.vn |
| Supplier chờ duyệt / bị từ chối | caphekrongpac@vuaso.vn / nongsanhaiduong@vuaso.vn |
| Buyer | bepviet@vuaso.vn, xanhmart@vuaso.vn, anphat@vuaso.vn, nhaminh@vuaso.vn |
| Buyer bị khóa | phoco@vuaso.vn |

## Kiểm thử

Chạy trong thư mục dự án, sau khi import đủ 3 file. Trên XAMPP dùng `C:\xampp\php\php.exe` thay cho `php`.

```
php tests/verify_db.php   "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/constraints.php "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/auth_test.php   "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/catalog_test.php "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/supplier_test.php "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/buyer_test.php  "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/rfq_test.php    "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/order_test.php  "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/admin_test.php  "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/social_test.php "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/stats_test.php  "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/scenarios.php   "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/verify_erd.php  "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/web_test.php    http://localhost/agri-b2b --write
php tests/e2e_test.php    http://localhost/agri-b2b "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/audit.php
```

| Script | Kiểm tra | Kết quả trên MariaDB 10.11, MySQL 8.0.46 và MariaDB 10.4.32 (XAMPP) |
| --- | --- | --- |
| `verify_db.php` | 67 bất biến của dữ liệu: phiên bản máy chủ và đủ 34 CHECK, giá, giữ chỗ, số dư, trạng thái, thanh toán, hóa đơn, RFQ, vòng thương lượng, vai trò, địa chỉ mặc định…; 6 bất biến kho của Giai đoạn 8 ở `tests/lib/invariants.php` (dùng chung với order_test) | 67/67, cả trước và sau khi chạy kịch bản |
| `constraints.php` | 25 thao tác sai phải bị database chặn; cần dữ liệu demo, email thử lấy từ database nên chạy được cả trên database cài bằng `install/`; mọi câu lệnh đều rollback | 25/25 |
| `auth_test.php` | 108 kiểm tra Giai đoạn 3 gọi thẳng hàm trong `includes/`: phiên bản máy chủ, chống XSS, chuyển hướng an toàn, kiểm tra đầu vào, đăng ký, đăng nhập, chặn theo IP sau 5 lần sai và khóa cả tài khoản sau 20 lần sai trong 15 phút, IP thật khi website đứng sau proxy (`trusted_proxies`) và phân biệt với header do mạng người dùng thêm, phiên, phân quyền, đổi mật khẩu, tài khoản demo bị khóa sửa ở production, ảnh tải lên (xóa EXIF và GPS, xoay ảnh, thiếu bộ nhớ), bộ tách câu lệnh SQL; tự dọn dữ liệu thử | 108/108 |
| `catalog_test.php` | 105 kiểm tra Giai đoạn 4: 25 bộ lọc mẫu và 120 tổ hợp ngẫu nhiên đối chiếu với cách tính độc lập bằng PHP (tìm không dấu, danh mục cha con, miền/tỉnh, giá đã tính dư thừa, số lượng cần mua, ngày thu hoạch, chất lượng, tiêu chuẩn, sắp xếp), 200 bộ lọc ngẫu nhiên đi qua link do server tạo rồi đọc lại phải ra đúng bộ lọc cũ, phân trang, 27 kiểu đầu vào độc hại, quy tắc hiển thị (tạm ngừng, ẩn, hết hàng, NCC chờ duyệt, khóa tài khoản BR03, ẩn danh mục), xem trước của chủ nông sản và Admin, escape HTML, lượt xem không đổi `updated_at`, tính giá UC-X01 theo bảng giá của đề bài và BR10, chợ dư thừa, lọc mùa vụ theo tháng, nhận xét bị ẩn, không lộ điện thoại và tài khoản ngân hàng của NCC; số dư của đợt dư thừa sắp diễn ra không tính vào "có thể đặt" (Giai đoạn 8). Dữ liệu thử chèn trong transaction rồi ROLLBACK | 105/105 |
| `supplier_test.php` | 133 kiểm tra Giai đoạn 5 gọi thẳng hàm trong `includes/supplier.php`: hồ sơ trang trại (chờ duyệt, gửi duyệt lại, nhật ký đổi tên, mã số thuế và tài khoản ngân hàng (chỉ 4 số cuối), tài khoản demo ở production), nông sản (danh mục cấp 2 đang bật, giữ được danh mục đang dùng đã bị ẩn (cả khi sửa mùa vụ), BR35, đổi đơn vị, giá mới so với bậc giá và đợt dư thừa), ảnh (thu về 1.600 px, tối đa 8, file PHP đổi đuôi), bậc giá BR06, đợt dư thừa BR09/BR11, xóa hẳn hoặc ngừng kinh doanh (rollback giữ nguyên file ảnh), mùa vụ BR13 và chuyển thành nông sản trong một transaction, 14 kiểu Supplier A dùng id của B, Supplier chưa duyệt gọi hàm bán hàng (BR02); lưu form sửa khi tồn kho đã đổi từ lúc mở form (đơn vừa trừ kho) bị chặn, kể cả request không có `stock_seen`. Tự dọn dữ liệu và file thử | 133/133 |
| `buyer_test.php` | 51 kiểm tra Giai đoạn 6 gọi thẳng hàm trong `includes/buyer.php`: hồ sơ doanh nghiệp (mã số thuế chung quy tắc với hồ sơ trang trại, logo cũ xóa sau khi lưu, tài khoản demo ở production), sổ địa chỉ (đúng một mặc định, sửa không đổi mặc định, xóa mặc định chọn địa chỉ thêm gần nhất, tối đa 20, 6 request song song thêm hoặc đặt mặc định), yêu thích (lưu trùng 1062, chỉ mục hiện công khai, phân trang, Supplier xóa hẳn nông sản đang được lưu), Buyer A dùng id của B, Buyer bị khóa (BR03), `safe_next()`. Tự dọn dữ liệu và file thử | 51/51 |
| `rfq_test.php` | 121 kiểm tra Giai đoạn 7 gọi thẳng hàm trong `includes/rfq.php`: chấm điểm gợi ý (ví dụ mục 8.7: 88,4 và 76,0; quy đổi tấn/kg; config cũ không có khóa `rfq`), BR14, gửi theo lời mời và gửi mở, BR15/BR16 khi báo giá, thương lượng đến 10 vòng (BR17), 16 cặp chuyển trạng thái không hợp lệ, chấp nhận tạo đơn (BR18–BR23, nhà cung cấp bị khóa / hết duyệt, nông sản bị ẩn / ngừng kinh doanh / tạm ngừng, thiếu hàng rollback), hết hạn BR19 và UC-X05 không thông báo trùng, BR04/BR15, 9 ca chạy song song (chấp nhận hai lần, vượt số lượng, sửa báo giá hoặc giảm tồn kho lúc chấp nhận, gia hạn lúc UC-X05 chạy, khóa RFQ trước). Danh mục thử riêng, tự dọn | 121/121 |
| `order_test.php` | 146 kiểm tra Giai đoạn 8 gọi thẳng hàm trong `includes/order.php`: giỏ hàng (BR08, MOQ, cộng dòng cũ), ví dụ giữ chỗ mục 8.4, giá dư thừa tách dòng (BR10), đợt về 0 thì kết thúc, hoàn số dư khi hủy chỉ cho đợt chưa kết thúc, giá đổi sau khi xem, giỏ nhiều nhà cung cấp (một dòng lỗi thì không đơn nào), 1.764 tổ hợp trạng thái × thanh toán × vai trò × thao tác đối chiếu bảng 7.1, thanh toán trực tuyến và chuyển khoản mô phỏng, hóa đơn, nông sản bị ẩn/tạm ngừng, Supplier bị khóa, BR04, hủy đơn RFQ, 14 ca chạy song song (mỗi luồng một kết nối) và 6 bất biến kho sau mỗi ca; phần 13 (sửa sau kiểm thử bản cuối): 4 ca khóa chéo × 20 lần ép thứ tự bằng "cổng" khóa (xác nhận ‖ đặt hàng, xác nhận ‖ chấp nhận báo giá, hủy ‖ đặt hàng, Admin ẩn ‖ đặt hàng) không có deadlock, và `tx()` chạy lại khi gặp 1213/1205. Tự dọn, chạy khoảng 4 phút | 146/146 |
| `admin_test.php` | 73 kiểm tra Giai đoạn 9 gọi thẳng hàm trong `includes/admin.php`: Buyer/Supplier/Admin bị khóa gọi hàm Admin bị từ chối, lý do bắt buộc, khóa/mở khóa (không tự khóa, không khóa Admin hoạt động cuối cùng, hai Admin khóa nhau cùng lúc), duyệt/từ chối nhà cung cấp (hai Admin duyệt cùng lúc), danh mục hai cấp (không xóa danh mục đang dùng), ẩn/hiện nông sản, đợt dư thừa, mùa vụ, đóng RFQ (BR21), đơn bị treo, hủy theo bảng 7.1, xác nhận chuyển khoản và hoàn tiền, nội dung trang chủ (đường dẫn nút, ảnh), lọc nhật ký; nhật ký có ở mọi thao tác. Tự dọn, tạm khóa rồi mở lại Admin của seed | 73/73 |
| `social_test.php` | 70 kiểm tra Giai đoạn 10 gọi thẳng hàm trong `includes/social.php`: thông báo chỉ của chính mình, link qua `safe_next()`; hỏi đáp (chỉ Buyer hỏi, chỉ nhà cung cấp chủ nông sản trả lời, 1.000 ký tự, chống gửi liên tục); Admin ẩn / hiện / xóa bình luận; nhắn tin theo cặp (người ngoài cặp không mở được, tải tin theo id, chưa đọc, bên bị khóa); đánh giá (chỉ đơn hoàn thành của chính Buyer, một lần, hai lần gửi song song), điểm trung bình khớp tính trực tiếp khi thêm / ẩn / hiện (cả ẩn song song), S_dg của gợi ý RFQ. Tự dọn | 70/70 |
| `stats_test.php` | 27 kiểm tra Giai đoạn 11 gọi thẳng hàm trong `includes/stats.php`: doanh thu / chi tiêu / giá trị giao dịch chỉ tính đơn Hoàn thành theo tháng hoàn thành (BR34), mọi con số đối chiếu với SUM / COUNT / GROUP BY viết trực tiếp, đơn hủy / từ chối / đang xử lý không tính, phạm vi nhà cung cấp / Buyer / toàn sàn, tấn quy đổi kg, tham số tháng, JSON biểu đồ an toàn. Tự dọn | 27/27 |
| `scenarios.php` | 11 kịch bản nghiệp vụ, gồm hai lần chạy hai tiến trình cùng lúc | 83/83 |
| `verify_erd.php` | Đối chiếu ERD (draw.io, Graphviz, 7 sơ đồ Mermaid) với database | 18/18 |
| `web_test.php` | 86 kiểm tra qua HTTP như trình duyệt: header bảo mật, cookie phiên, 16 đường dẫn nhạy cảm bị chặn, 14 thư mục không bị liệt kê file, CSRF, phân quyền 3 vai trò, XSS, chống cố định phiên, chuyển hướng mở, chặn IP sau 5 lần sai (máy ở địa chỉ khác vẫn đăng nhập được, header `X-Forwarded-For` giả không gỡ được chặn), đổi mật khẩu đăng xuất phiên khác, ảnh đại diện, tài khoản demo bị khóa sửa, Supplier chờ duyệt; 21 kiểm tra trang công khai Giai đoạn 4 (JSON của AJAX, mở lại URL và link phân trang do server trả về phải ra cùng kết quả, ô tính giá, 404, XSS phản xạ, 10 đường dẫn có tham số độc hại, không có script trong trang); 12 kiểm tra Giai đoạn 5 (Supplier sửa, tạm ngừng, xóa, đặt bậc giá nông sản của người khác bằng id, POST không có token, Supplier chờ duyệt mở trang bán hàng, file PHP đổi đuôi .jpg làm ảnh nông sản); 27 kiểm tra Giai đoạn 6 (XSS ở hồ sơ và sổ địa chỉ, Buyer sửa/xóa/đặt mặc định địa chỉ của người khác bằng id, AJAX lưu yêu thích với token ở header, 401 JSON khi hết phiên, 403 khi thiếu token, GET 405, tham số `return` trỏ ra ngoài bị bỏ); 21 kiểm tra Giai đoạn 7 (XSS ở RFQ và lời nhắn, POST không token, GET kèm `action` không ghi, nhà cung cấp không được mời và Buyer khác: 404, chấp nhận hai bước, số vòng cũ, gửi lại không tạo đơn thứ hai, RFQ tự hết hạn khi mở trang: chờ khoảng 2 phút) và 4 kiểm tra góp ý 12/12 (gửi lại đúng form tạo RFQ không tạo RFQ thứ hai; form sửa nông sản mở trước khi đơn RFQ trừ kho không ghi đè tồn kho); 31 kiểm tra Giai đoạn 8 (giỏ hàng, đặt hàng, xử lý đơn, cổng thanh toán và hóa đơn: CSRF, Buyer/Supplier khác: 404, sai vai trò: 403, XSS ở ghi chú và lý do, sửa thành tiền gửi lên, gửi lại form đặt hàng, hai phiên của cùng Buyer đặt cùng giỏ và hai phiên Supplier xác nhận cùng đơn chạy song song bằng `curl_multi`, số tiền và kết quả cổng không nhận từ form, trang hóa đơn chỉ một đơn và có CSS in); 16 kiểm tra Giai đoạn 9 (14 trang `admin/` với khách, Buyer, Supplier, Admin; POST không token; lý do bắt buộc; khóa tài khoản chặn phiên đang mở ở request kế tiếp; XSS ở lý do và nội dung trang chủ; đường dẫn nút ra ngoài; xóa danh mục đang dùng; id lạ 404); 32 kiểm tra Giai đoạn 10 (JSON thông báo 401 khi hết phiên, hỏi đáp: CSRF, XSS, chống gửi liên tục, nhà cung cấp khác trả lời bằng POST tự dựng; bấm thông báo trả đường dẫn nội bộ; nhắn tin AJAX, người ngoài cặp mở hội thoại: 404; đánh giá: Buyer khác 404, số sao sai, chấm lại, XSS ở hồ sơ công khai; Admin ẩn / hiện đánh giá, xóa câu hỏi); 13 kiểm tra Giai đoạn 11 (dashboard 3 vai trò: Chart.js nạp từ `assets/`, tổng biểu đồ = bảng số liệu = ô tổng, tham số `months`, chi tiêu của Buyer = tổng đơn Hoàn thành trong lịch sử đơn, id trên URL bị bỏ qua, 403 khi sai vai trò). Không có `--write` thì chỉ đọc (dùng cho hosting không có lớp chống bot); `--from=127.0.0.3` gửi request từ địa chỉ đó khi thử website đặt sau proxy trên cùng máy | 230/230 (40/40 khi chỉ đọc) trên Apache, cả ở thư mục con (giống XAMPP), ở gốc tên miền (giống hosting) và sau proxy |
| `e2e_test.php` | Giai đoạn 12: một kịch bản qua HTTP như người dùng thật: Buyer đăng ký → Supplier đăng ký → Admin duyệt → đăng nông sản → mua bằng giỏ (COD) → xử lý tới Hoàn thành → RFQ → báo giá → chấp nhận → thanh toán trực tuyến mô phỏng → Hoàn thành → đánh giá → dashboard 3 vai trò ra đúng số (đối chiếu SUM trong database khi có DSN). Ghi dữ liệu thử, import lại seed sau khi chạy | 29/29 |
| `audit.php` | Giai đoạn 12: rà tĩnh mã nguồn: trang theo vai trò có kiểm tra quyền, form ghi có CSRF, trang nhận POST kiểm tra token, mọi giá trị in ra qua `e()` / `(int)` / hàm an toàn đã đọc lại, không nối input vào SQL, PDO tắt mô phỏng prepare, CSP, không có JavaScript trong trang. Không cần database | 9/9 |

Giai đoạn 1–4 đã chạy trên MariaDB 10.11 và MySQL 8.0.46 với PHP 8.3. Từ Giai đoạn 5 chạy toàn bộ trên đúng MariaDB 10.4.32 của XAMPP
(PHP 8.0.30, Apache 2.4.58): mọi script đều đạt, không khác biệt so với 10.11.
Trình cài đặt tự đếm 32 bảng và 34 CHECK sau khi nạp và báo ngay câu lệnh lỗi nếu có, nên chạy cài đặt trên hosting cũng là một lần kiểm tra.

`scenarios.php` và `web_test.php --write` ghi thêm dữ liệu thử; import lại `seed.sql` sau khi chạy. **Không chạy các script trong `tests/`
trên database của website đã triển khai** (kể cả `constraints.php`: dữ liệu không đổi nhưng bộ đếm AUTO_INCREMENT có thể nhảy số), và
**không tải thư mục `tests/` lên hosting** (thư mục có `.htaccess` chặn truy cập phòng khi lỡ tải lên).

`tests/lib/nghiep_vu.php` là bản mẫu chạy được của các quy tắc nghiệp vụ (giữ chỗ, giá, RFQ, thanh toán, hóa đơn, địa chỉ mặc định…);
Giai đoạn 7 và 8 chuyển các hàm này vào `includes/`. Hàm truy vấn trong `includes/db.php` giữ đúng chữ ký của bản mẫu để chuyển nguyên vẹn.

## Thư mục

```
agri-b2b/
├── index.php                 trang chủ (UC-C04): danh mục, nông sản nổi bật, đợt dư thừa, mùa vụ, nhà cung cấp nổi bật
├── marketplace/              index.php tìm, lọc, sắp xếp (UC-C05, trả JSON cho AJAX), product.php chi tiết (UC-C06),
│                             price.php tính giá theo số lượng (UC-X01, JSON), comment.php gửi câu hỏi / trả lời (UC-C11, chỉ POST)
├── surplus/index.php         chợ nông sản dư thừa (UC-C07)
├── seasonal/index.php        lịch và danh sách nguồn cung mùa vụ (UC-C08)
├── suppliers/                index.php danh bạ, view.php hồ sơ công khai (UC-C09)
├── .htaccess                 chặn file nhạy cảm; đoạn chuyển https (bật khi có SSL)
├── auth/                     login.php, register.php, logout.php (UC-C01, UC-C02); index.php chuyển tới trang đăng nhập
├── account/                  profile.php (họ tên, điện thoại, ảnh đại diện), password.php (UC-C03); index.php chuyển trang;
│                             Giai đoạn 10: notifications.php (UC-C10, JSON cho chuông), messages.php (UC-C12)
├── admin/                    Giai đoạn 9: index.php (số liệu, hồ sơ chờ duyệt, đơn bị treo, cảnh báo bảo mật), users.php, suppliers.php,
│                             categories.php, products.php, rfqs.php, orders.php, invoice.php, payments.php, contents.php, logs.php;
│                             Giai đoạn 10: reviews.php (UC-A11 bình luận, UC-A12 đánh giá)
├── supplier/                 index.php (chỉ Supplier đã duyệt), profile.php (trạng thái duyệt)
├── buyer/                    index.php (bảng điều khiển), profile.php (UC-B01), addresses.php (UC-B02), favorites.php, favorite.php (UC-B03)
├── install/index.php         trình cài đặt trên trình duyệt (xóa sau khi cài trên hosting)
├── config/
│   ├── config.php            cấu hình mặc định (khớp XAMPP)
│   ├── config.sample.php     mẫu cho config.local.php
│   └── config.local.php      cấu hình riêng từng máy, do trình cài đặt tạo, không nằm trong zip
├── includes/
│   ├── bootstrap.php         mỗi trang nạp một dòng này
│   ├── app.php               môi trường, url(), HTTPS, header bảo mật, phiên, trang lỗi
│   ├── db.php                PDO, kiểm tra phiên bản, db_all/db_row/db_one/db_exec/db_insert/tx
│   ├── auth.php              đăng nhập, chặn dò mật khẩu theo IP và theo tài khoản, phiên, require_role(), require_approved_supplier()
│   ├── account.php           đăng ký, cập nhật thông tin, đổi mật khẩu, demo_account_locked()
│   ├── csrf.php, validator.php, upload.php, helpers.php, labels.php, site.php
│   ├── activity.php, notify.php, sql-import.php
│   ├── catalog.php           quy tắc hiển thị, tìm kiếm, bộ lọc, phân trang, chi tiết nông sản, hỏi đáp
│   ├── pricing.php           UC-X01: bậc giá, giá dư thừa tách dòng (BR10), đọc số lượng (BR08)
│   ├── supply.php, directory.php   chợ dư thừa, mùa vụ; danh bạ và hồ sơ nhà cung cấp
│   ├── supplier.php          Giai đoạn 5: hồ sơ trang trại, nông sản, ảnh, bậc giá, đợt dư thừa, mùa vụ (mỗi hàm tự kiểm tra duyệt và chủ sở hữu)
│   ├── buyer.php             Giai đoạn 6: hồ sơ doanh nghiệp, sổ địa chỉ, yêu thích, nút ♡ (mỗi hàm tự kiểm tra Buyer đang hoạt động và chủ sở hữu)
│   ├── rfq.php               Giai đoạn 7: RFQ, gợi ý nhà cung cấp, báo giá, thương lượng, chấp nhận tạo đơn, hết hạn RFQ (UC-X05)
│   ├── stats.php             Giai đoạn 11: số liệu dashboard (BR34: chỉ đơn Hoàn thành, theo ngày hoàn thành; phạm vi theo phiên)
│   ├── social.php            Giai đoạn 10: thông báo, hỏi đáp, nhắn tin theo cặp, đánh giá và tính lại điểm (BR31, BR32, BR33)
│   ├── admin.php             Giai đoạn 9: nghiệp vụ Admin (mỗi hàm tự kiểm tra Admin đang hoạt động bằng admin_ctx(), ghi nhật ký)
│   ├── order.php             Giai đoạn 8: giỏ hàng, đặt hàng (tách theo nhà cung cấp), trạng thái và hủy đơn, thanh toán mô phỏng, hóa đơn
│   ├── views.php             thẻ nông sản (dùng chung cho PHP và AJAX), thẻ dư thừa, mùa vụ, nhà cung cấp, phân trang
│   └── layout/               header.php, footer.php, error.php, order-detail.php, invoice.php (Giai đoạn 8), stats-block.php, stats-chart.php (Giai đoạn 11)
├── assets/                   css/app.css, js/app.js, js/catalog.js, js/supplier.js, js/rfq.js, js/order.js, js/notify.js (chuông), js/messages.js, js/charts.js (biểu đồ), images/ (samples/: 25 ảnh minh họa nông sản), vendor/ (Bootstrap 5.3.9, Chart.js 4.6.3, Bootstrap Icons, font Be Vietnam Pro, Bitter);
│                             mỗi thư mục có index.html rỗng để Apache không liệt kê file
├── uploads/                  ảnh tải lên: avatars/, products/, logos/, covers/, seasonal/, contents/ (.htaccess chỉ cho mở file ảnh)
├── storage/                  logs/ (nhật ký lỗi), sessions/ (phiên), install-code.txt, installed.lock (chặn truy cập)
├── database/                 database.sql, init.sql, seed.sql, erd/ (chặn truy cập)
├── docs/tai-lieu/            tài liệu Giai đoạn 1–9 xuất ra Markdown (không tải lên hosting)
├── CLAUDE.md                 bối cảnh dự án cho Claude Code (không tải lên hosting)
└── tests/                    12 script kiểm thử, lib/nghiep_vu.php, lib/invariants.php (không tải lên hosting)
```

Mọi sơ đồ ERD được sinh tự động từ lược đồ đã import. File `.drawio` mở bằng https://app.diagrams.net hoặc draw.io Desktop;
file `.mmd` mở bằng https://mermaid.live; file `.dot` dựng lại ảnh bằng Graphviz (`dot -Tpng erd-0-tong-the.dot -o erd.png`).

## Quy ước dùng chung cho các giai đoạn sau

**Viết một trang mới**

```php
<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$me = require_role(ROLE_BUYER);               // hoặc require_approved_supplier(), require_role(ROLE_ADMIN)
if (is_post()) { csrf_verify(); /* kiểm tra bằng Validator, ghi bằng db_exec()/tx() */ }
$page_title = 'Tên trang'; $page_layout = 'app';
require APP_ROOT . '/includes/layout/header.php';
// in dữ liệu bằng e(), link bằng url(), file tĩnh bằng asset(), form có csrf_field()
require APP_ROOT . '/includes/layout/footer.php';
```

- Mọi truy vấn dữ liệu riêng lọc theo id lấy từ phiên (`$me['buyer_id']`, `$me['supplier_id']`), không theo id gửi lên (BR04).
- Menu theo vai trò (`includes/site.php`) chỉ hiện trang đã có file, nên trang mới tự xuất hiện trên menu.
- Thông báo cho người dùng: `flash('success', '...')` rồi `redirect('trang.php')`. Lỗi nghiệp vụ: `throw new BizError('...')`.
- Nhật ký: `activity_log($pdo, $userId, 'nhom.hanh_dong', ...)`, mã cùng kiểu dữ liệu demo (`auth.login`, `supplier.approve`); nhãn trong `ACTIVITY_LABELS`.
- AJAX: `VuaSo.postJson(url, data)` trong `assets/js/app.js` gửi kèm token CSRF; server trả `json_response()`; JavaScript gán nội dung bằng `textContent`.
- Không viết JavaScript trong trang (CSP chỉ cho chạy file trong website); gắn hành vi bằng thuộc tính `data-*`.
- Trạng thái lưu bằng mã tiếng Anh (`pending`, `approved`…); nhãn tiếng Việt và màu nằm trong `includes/labels.php`.
- Tiền: `DECIMAL(15,2)`, hiển thị bằng `money()` (12.000 đ). Ngày hiển thị bằng `date_vn()` (dd/mm/yyyy).
- Mỗi kết nối PDO đặt `time_zone = '+07:00'` và chế độ SQL nghiêm ngặt, để chạy giống nhau trên XAMPP và hosting.
- Địa chỉ: `province_id` + `address_line` (riêng `rfqs`, `orders`: `delivery_province_id` + `delivery_address_line`).
- Tồn kho: `stock_quantity` (đã trừ đơn đã xác nhận), `reserved_quantity` (đơn chờ xác nhận); có thể đặt = `stock_quantity - reserved_quantity`. Giữ chỗ và trừ kho luôn bằng `UPDATE ... WHERE` có điều kiện, kiểm tra `rowCount()`.
- Đợt dư thừa: mỗi nông sản tối đa một đợt chưa kết thúc; phần số dư chưa bán được dành riêng cho đợt, nên báo giá RFQ và việc giảm tồn kho không lấn vào.
- Khóa ngoại kép: `negotiation_histories` và `quotation_items` chép `rfq_id` từ dòng cha, `invoices` dùng `(payment_id, order_id)`.
- Phương thức thanh toán chọn khi đặt hàng và không đổi; `payments.method` luôn bằng `orders.payment_method`.
- Quy tắc do PHP bảo đảm (bảng đầy đủ ở mục 1.3 tài liệu Giai đoạn 2): dòng đơn RFQ thuộc đúng vòng được chấp nhận; `current_round` là vòng mới nhất; mỗi Buyer có địa chỉ thì có đúng một địa chỉ mặc định; chỉ Buyer của đơn đã hoàn thành mới được đánh giá.
- Vòng thương lượng: chấp nhận, từ chối, rút là sự kiện kết thúc, `round_no` để NULL (CHECK bảo đảm).
- Khóa dòng theo đúng thứ tự: `carts` → `rfqs` → `quotations` → `rfq_items` → `orders` → `payments` → `products` (id tăng dần) → `surplus_products` (id tăng dần). Sau khi chờ khóa, đọc dòng cần dùng bằng câu đọc có khóa (`FOR UPDATE`): câu đọc thường trong REPEATABLE READ có thể thấy snapshot cũ.
- RFQ hết hạn: cập nhật hết hạn ở đầu mỗi request có RFQ hoặc báo giá, và kiểm tra lại `NOW() >= expires_at` trong transaction ghi.
- Hóa đơn: tối đa một hóa đơn mỗi đơn; đơn đã thanh toán bị hủy thì `invoices.status = 'voided'`, không xóa.
- Đường dẫn trong bảng `notifications` theo dạng tương đối, ví dụ `admin/suppliers.php?status=pending`, `buyer/orders.php?id=`.
- Ảnh tải lên qua `upload_image()` (JPG, PNG, WEBP, tối đa 2 MB, kiểm tra bằng finfo và getimagesize, tên ngẫu nhiên, luôn vẽ lại bằng GD;
  không vẽ lại được thì từ chối ảnh, không bao giờ lưu nguyên file gốc).
- Trang công khai lọc dữ liệu bằng `catalog_visible_sql()`, `supplier_visible_sql()`, `seasonal_visible_sql()` trong `includes/`; không viết lại điều kiện hiển thị ở trang.
- Giá luôn tính bằng `pricing_quote()` (`includes/pricing.php`); giỏ hàng và đặt hàng gọi lại hàm này sau khi khóa dòng `FOR UPDATE`. Số lượng "có thể đặt" chỉ tính bằng `stock_position()` (SQL: `catalog_available_sql()`, `stock_held_sql()`, `stock_pool_sql()`).
- Trang có JavaScript riêng khai báo `$page_scripts = ['js/ten-file.js'];` trước khi nạp header; footer tự gắn file.
- Nút tạo yêu cầu báo giá ở trang chi tiết và trang mùa vụ tự hiện khi có file `buyer/rfq-create.php` (Giai đoạn 7), nhận `?product=` hoặc `?seasonal=`.
- Biến của header, footer (`$me`, `$current`, `$layout`, `$flashes`) dùng chung phạm vi với trang; trang không đặt biến trùng tên.
- Trang sửa thông tin gắn với danh tính (hồ sơ trang trại ở Giai đoạn 5, hồ sơ doanh nghiệp ở Giai đoạn 6) kiểm tra `demo_account_locked($me)` như `account/profile.php`.
- Đặt hàng (Giai đoạn 8) và gửi RFQ (Giai đoạn 7) lấy địa chỉ từ `buyer_addresses($pdo, $buyerId)` (dòng đầu là địa chỉ mặc định) rồi lưu bản sao vào đơn; không trỏ khóa ngoại tới `buyer_addresses`.
- MySQL 8 báo vi phạm CHECK bằng mã 3819, MariaDB bằng mã 4025; trùng khóa UNIQUE là 1062 (`db_is_duplicate()`).
- 5 khóa ngoại có cột nằm trong CHECK dùng RESTRICT; nếu xóa hẳn một nông sản chưa có đơn, xóa lượt yêu thích của nó trước trong cùng transaction.
