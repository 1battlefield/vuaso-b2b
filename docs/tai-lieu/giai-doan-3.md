# VựaSố – Giai đoạn 3: Nền tảng, xác thực và đưa lên hosting

·

## Tóm tắt

Giai đoạn 3 đã xong. Website có cấu hình, kết nối cơ sở dữ liệu, đăng ký, đăng nhập, phân quyền 3 vai trò, thông tin cá nhân, và một trình cài đặt chạy trên trình duyệt để đưa website lên hosting. Cả 6 bộ kiểm thử đều đạt trên MariaDB 10.11 và MySQL 8.0.46.



Trang chủ chạy trên Apache với dữ liệu demo. Bảng giá sỉ bên phải lấy giá niêm yết thật của các nông sản đang bán, nên đổi theo dữ liệu trong database.

Phạm vi bám đúng tài liệu Giai đoạn 1:

- Use case UC-C01 (đăng ký), UC-C02 (đăng nhập, đăng xuất), UC-C03 (cập nhật thông tin cá nhân).
- Quy trình QT1 và quy tắc BR01–BR04.
- Toàn bộ biện pháp ở mục 9.2 Bảo mật.

Điểm khác kế hoạch: theo yêu cầu đưa bài lên web thay vì chạy local, website đưa lên hosting được ngay từ giai đoạn này, không đợi sau Giai đoạn 8. Mỗi giai đoạn sau chỉ cần tải đè file mới lên.

|  | Bộ kiểm thử | Nội dung | MariaDB 10.11 | MySQL 8.0.46
|  | verify_db.php | 65 bất biến của dữ liệu | 65/65 | 65/65
|  | constraints.php | 25 thao tác sai bị database chặn | 25/25 | 25/25
|  | auth_test.php (mới) | 108 kiểm tra hàm của Giai đoạn 3 | 108/108 | 108/108
|  | scenarios.php | 11 kịch bản nghiệp vụ | 83/83 | 83/83
|  | verify_erd.php | ERD khớp database | 18/18 | 18/18
|  | web_test.php (mới) | 53 kiểm tra qua HTTP trên Apache | 53/53 (thư mục con) | 53/53 (gốc tên miền)

Các điểm còn treo từ Giai đoạn 2 được coi như đã chốt theo ý bạn ("nếu ổn rồi thì triển khai luôn"):

- 3 giả định của góp ý lần 1: giá dư thừa tách dòng; RFQ đã chốt đủ không mở lại khi một đơn bị hủy; Buyer không tự hủy đơn đã thanh toán.
- Siết BR09.
- Chốt phương thức thanh toán lúc đặt hàng.

Hosting chưa chọn, nên code chạy trên mọi hosting có PHP 8.0+ và MariaDB 10.4+ hoặc MySQL 8.0.16+. Hướng dẫn viết theo InfinityFree, nơi đang dùng MariaDB 10.4. Việc còn lại: chưa chạy thử trên đúng MariaDB 10.4, vì môi trường của mình không tải được bản này.

## Xử lý góp ý ngày 10/12/2026

Hai lượt góp ý ngày 10/12/2026, tổng cộng 13 điểm, đều đã sửa trong code; database chỉ đổi một chỉ mục của bảng activity_logs, không thêm bảng hay cột. Bộ kiểm thử có thêm 48 kiểm tra cho các thay đổi này: auth_test.php từ 69 lên 108, web_test.php từ 44 lên 53. Tất cả đều đạt trên MariaDB 10.11 và MySQL 8.0.46.

### Lượt 1: bảo mật khi chạy công khai và câu chữ trang chủ

|  | Góp ý | Cách sửa | File | Kiểm thử
|  | 1. Tài khoản demo trên hosting công khai | Làm cả hai cách. Ở chế độ production, tài khoản Supplier, Buyer còn dùng mật khẩu Vuaso@123 không đổi được họ tên, số điện thoại, ảnh đại diện và mật khẩu: form bị khóa kèm thông báo, gửi thẳng POST cũng bị từ chối. Admin không bị khóa, vì phải đổi được mật khẩu demo. Hướng dẫn hosting thêm bước import lại seed.sql trước buổi chấm | includes/account.php, account/profile.php, account/password.php | auth_test mục 7b; web_test mục 8b
|  | 2. Email Admin công khai, khóa sau 5 lần sai bị lợi dụng | Trên tên miền thật, trình cài đặt không điền sẵn và không nhận admin@vuaso.vn; trang quản trị cảnh báo nếu Admin còn dùng email này. Đếm lần sai theo cặp tài khoản và IP: sai 5 lần thì chỉ IP đó bị chặn 15 phút, người ở IP khác vẫn đăng nhập được. Thêm lớp khóa cả tài khoản khi sai 20 lần trong 15 phút từ mọi IP; một IP không bao giờ đủ con số này | includes/auth.php, install/index.php, admin/index.php | auth_test mục 5; web_test mục 6; cài thử từ zip
|  | 3. Trình cài đặt mở công khai | Lần mở đầu, trình cài đặt tạo mã ngẫu nhiên dạng XXXX-XXXX trong storage/install-code.txt (thư mục bị chặn đọc qua web). Phải nhập đúng mã mới kết nối database; cài xong file mã bị xóa. Hướng dẫn vẫn giữ bước chạy install/ ngay sau khi tải file lên | install/index.php | Cài thử từ zip trên MariaDB và MySQL 8
|  | 4. Ảnh không phải lúc nào cũng được vẽ lại | Bỏ đường lưu nguyên file gốc. Thiếu GD, máy chủ không đọc được WEBP, thiếu bộ nhớ hay ảnh hỏng thì từ chối ảnh và nêu lý do. Ảnh được thu nhỏ trước rồi mới xoay theo EXIF, nên cần ít bộ nhớ hơn | includes/upload.php | auth_test mục 8: ảnh có GPS, ảnh xoay, memory_limit 24M
|  | 5. assets/ bị liệt kê file | Thêm index.html rỗng vào assets/ và 11 thư mục con. Thêm auth/index.php, account/index.php chuyển tới trang đăng nhập và trang thông tin cá nhân | assets/**/index.html, auth/index.php, account/index.php | web_test mục 2
|  | 6. "khắp 34 tỉnh, thành" mâu thuẫn với "ở 8 tỉnh, thành" | Bỏ con số khỏi câu giới thiệu. Số tỉnh, thành ở dòng dưới vẫn đếm từ database | database/init.sql | Ảnh trang chủ ở phần Tóm tắt

Câu giới thiệu nằm trong database, nên database đã import trước bản này (ví dụ trên XAMPP) cần chạy một câu trong tab SQL của phpMyAdmin: UPDATE site_contents SET content = 'Mua trực tiếp từ hợp tác xã và trang trại. Giá theo số lượng, báo giá cạnh tranh, giao dịch minh bạch.' WHERE id = 1;. Cài mới bằng trình cài đặt thì không cần.

### Lượt 2: proxy, giao diện điện thoại, kiểm thử và chỉ mục

Góp ý về proxy được tái hiện đúng trên một reverse proxy Apache thật: chưa khai báo proxy thì nhật ký ghi mọi người dùng là 127.0.0.1 và chủ tài khoản bị chặn nhầm; khai báo rồi thì web_test chạy qua proxy đạt 53/53.

|  | Góp ý | Cách sửa | File | Kiểm thử
|  | 1. Chặn theo IP sai khi website đứng sau proxy | Thêm cấu hình security.trusted_proxies (địa chỉ IP, dải CIDR hoặc 'cloudflare') và proxy_header. client_ip() chỉ đọc X-Forwarded-For (từ phải sang trái, bỏ qua các proxy tin cậy) hoặc CF-Connecting-IP khi REMOTE_ADDR thuộc danh sách. Trang quản trị hiện IP máy chủ đang ghi cho Admin, thêm cột IP trong nhật ký, và cảnh báo đỏ kèm đúng dòng cấu hình cần bật khi kết nối đến từ địa chỉ nội bộ hoặc Cloudflare kèm header proxy. Kết nối từ địa chỉ công khai kèm header thì chỉ nhắc so IP, vì header có thể do mạng của người dùng thêm (proxy công ty, trường học); quy tắc chung: chỉ bật khi IP trang quản trị ghi khác IP thật. Trình cài đặt ghi sẵn dòng đó (đang tắt) vào config.local.php; phát hiện proxy lúc cài thì điền đúng địa chỉ và báo ở trang Cài đặt xong | includes/helpers.php, config/config.php, admin/index.php, install/index.php | auth_test mục 5b; web_test mục 6; cài từ zip sau proxy thật
|  | 2. Trang chủ kéo ngang được 12 px trên điện thoại | row g-5 thành g-4 g-lg-5 | index.php | Đo bằng Chromium ở 360, 390, 1366 px trên 13 trang
|  | 3. Email dài tràn khung Tài khoản | Ô email có text-break; mọi giá trị trong danh sách thông tin được xuống dòng. Đo lại cho thấy lỗi này còn làm cả trang tràn 188–218 px trên điện thoại, nay đã hết. Email trong các bảng của trang quản trị cũng xuống dòng | account/profile.php, assets/css/app.css, admin/index.php | Như trên, với tài khoản có email 80 ký tự
|  | 4. Dòng Đăng nhập trống sau khi đăng ký | Ghi last_login_at ngay lúc đăng ký; tài khoản chưa đăng nhập lần nào thì hiện "–" | includes/account.php, account/profile.php | auth_test mục 4
|  | 5. Số tiền lớn sát mép thẻ trên điện thoại | Số tiền có cỡ chữ theo độ rộng thẻ (14% bề ngang, container query), từ 1,15rem đến 1,8rem. Ở 390 px, "11.075.000 đ" nằm một dòng, cách mép phải 36 px; số đếm giữ nguyên cỡ | assets/css/app.css, buyer/index.php | Đo ở 360, 390, 768 px
|  | 6. constraints.php ghi cứng admin@vuaso.vn | Lấy email có sẵn bằng SELECT; database chưa có dữ liệu demo thì dừng và báo. Mỗi câu lệnh vốn chạy trong transaction rồi rollback, nên lần FAIL cũ không để lại tài khoản nào, chỉ làm bộ đếm AUTO_INCREMENT nhảy một số. Hướng dẫn ghi rõ không chạy script trên database của hosting | tests/constraints.php, README | 25/25 trên database cài bằng trình cài đặt
|  | 7. Chỉ mục cho activity_logs | Thay idx_activity_user (user_id) bằng idx_activity_user_action (user_id, action, id); user_id đứng đầu nên chỉ mục mới vẫn phục vụ khóa ngoại. Với 30.000 dòng nhật ký, hai câu đếm lần sai dùng chỉ mục này và chỉ quét khoảng 500 dòng | database/database.sql | EXPLAIN trên MariaDB 10.11

Database đã import trước bản này cần chạy thêm một câu trong tab SQL của phpMyAdmin (đã thử trên MariaDB 10.11 và MySQL 8.0.46, khóa ngoại giữ nguyên): ALTER TABLE activity_logs ADD INDEX idx_activity_user_action (user_id, action, id), DROP INDEX idx_activity_user;. Cài mới bằng trình cài đặt thì không cần.

## Cấu trúc thư mục và cấu hình

Cùng một mã nguồn chạy ở http://localhost/agri-b2b/ lẫn https://tên-miền/. Mọi khác biệt giữa hai nơi nằm trong file config/config.local.php. File này không có trong bản nén, nên tải phiên bản mới lên hosting không ghi đè cấu hình.

|  | Khác biệt giữa localhost và hosting | Cách xử lý | File
|  | Địa chỉ gốc khác nhau | base_path() tự nhận từ SCRIPT_NAME và SCRIPT_FILENAME. Mọi link tạo qua url(), file tĩnh qua asset() (kèm ?v= để trình duyệt không giữ CSS cũ). Hằng BASE_URL có sẵn khi cần link tuyệt đối | includes/app.php
|  | Thông tin database | config.php giữ mặc định khớp XAMPP; config.local.php ghi đè phần khác; trình cài đặt tự tạo file này; config.sample.php làm mẫu khi tạo tay | config/
|  | Lỗi PHP lộ ra người xem | Mặc định production: ẩn lỗi, ghi vào storage/logs/php-error.log. Development hiện chi tiết. Trang lỗi riêng không cần database | includes/app.php, includes/layout/error.php
|  | Hosting cấm php_value trong .htaccess (InfinityFree báo lỗi 500) | Thiết lập PHP bằng ini_set(), header bảo mật gửi bằng PHP; .htaccess chỉ dùng Require và FilesMatch | .htaccess, includes/app.php
|  | HTTPS đi qua proxy của hosting | is_https() đọc cả X-Forwarded-Proto; cookie phiên bật Secure khi có HTTPS; force_https chuyển http sang https; đoạn .htaccess tương đương để sẵn dạng chú thích | includes/app.php, .htaccess
|  | Hosting dùng chung có thể xóa file phiên sớm hơn 2 giờ | Phiên lưu ở storage/sessions (chặn truy cập qua web) | includes/app.php
|  | Máy chấm không có mạng hoặc CDN bị chặn | Bootstrap 5.3.9, Bootstrap Icons và 2 font lưu sẵn trong assets/vendor (964 KB) | assets/vendor
|  | XAMPP chạy PHP 8.2, InfinityFree chạy PHP 8.4 | Chỉ dùng cú pháp PHP 8.0. Bản quét toàn bộ mã không thấy tính năng từ 8.1 trở lên hay hàm bị khai tử ở 8.4, 8.5 | toàn bộ
|  | Hosting Linux phân biệt chữ hoa, chữ thường | Tên file và thư mục viết thường, nối bằng gạch ngang | toàn bộ
|  | File lưu bằng Notepad có BOM làm hỏng chuyển hướng | ob_start() ở đầu mỗi request | includes/app.php

<![CDATA[agri-b2b/
├── index.php, .htaccess
├── auth/          đăng nhập, đăng ký, đăng xuất
├── account/       thông tin cá nhân, đổi mật khẩu
├── admin/  supplier/  buyer/     trang riêng của từng vai trò
├── install/       trình cài đặt (xóa sau khi cài trên hosting)
├── config/        config.php, config.sample.php, config.local.php
├── includes/      bootstrap, app, db, auth, account, csrf, validator, upload, layout/...
├── assets/        css, js, images, vendor
├── uploads/       ảnh tải lên
├── storage/       nhật ký lỗi, phiên, ]]><![CDATA[mã và ]]><![CDATA[khóa cài đặt
├── database/      3 file SQL và ERD
└── tests/         6 script kiểm thử (không tải lên hosting)]]>

Mỗi trang nạp đúng một dòng require .../includes/bootstrap.php. File này nạp cấu hình và các nhóm hàm rồi khởi động theo thứ tự:

- Đặt múi giờ Việt Nam và chế độ báo lỗi.
- Mở bộ đệm đầu ra.
- Chuyển sang HTTPS nếu được bật.
- Gửi header bảo mật.
- Mở phiên đăng nhập.

Kết nối database chỉ mở khi trang gọi db() lần đầu.

## Kết nối cơ sở dữ liệu

includes/db.php mở một kết nối PDO cho mỗi request và kiểm tra phiên bản máy chủ ngay khi kết nối, đúng cam kết ở Giai đoạn 2. Phần cốt lõi của db_connect():

<![CDATA[$pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,   // prepared statement thật của máy chủ
    PDO::ATTR_TIMEOUT            => 10,
]);
$check = db_version_check((string)$pdo->getAttribute(PDO::ATTR_SERVER_VERSION));
if (!$check['ok']) {
    throw new DbUnavailable($check['message'], 2);  // MariaDB ]]><<![CDATA[ 10.4 hoặc MySQL ]]><<![CDATA[ 8.0.16
}
$pdo->exec("SET time_zone = '+07:00', sql_mode = '" . DB_SQL_MODE . "'");]]>

- Kiểm tra phiên bản. Hàm đọc chuỗi phiên bản máy chủ và bỏ tiền tố "5.5.5-" mà MariaDB 10.x gửi qua giao thức MySQL. MariaDB dưới 10.4 hoặc MySQL dưới 8.0.16 thì website dừng với trang lỗi nêu rõ phiên bản đang chạy. Đã thử 9 chuỗi phiên bản, gồm cả bản Percona và MariaDB 11 (auth_test mục 1).
- Giờ Việt Nam đặt theo từng kết nối (+07:00), nên không phụ thuộc múi giờ của máy chủ hosting.
- Chế độ SQL nghiêm ngặt (STRICT_TRANS_TABLES, ONLY_FULL_GROUP_BY...). Một số hosting đặt chế độ lỏng; khi đó chuỗi quá dài bị cắt mà không báo lỗi. Đặt lại ở mỗi kết nối để XAMPP và hosting xử lý giống nhau.
- Không dùng hằng PDO::MYSQL_ATTR_INIT_COMMAND vì PHP 8.5 khai tử nhóm hằng này; bảng mã đặt qua charset=utf8mb4 trong DSN.
- Hàm truy vấn db_all, db_row, db_one, db_exec, db_insert, tx giữ đúng chữ ký của bản mẫu tests/lib/nghiep_vu.php, để Giai đoạn 7 và 8 chuyển hàm nghiệp vụ sang nguyên vẹn. db_stmt() bind số nguyên kiểu INT (dùng được cho LIMIT) và null kiểu NULL.
- Không kết nối được (chưa cài, sai mật khẩu): website trả trang 503 "Chưa kết nối được cơ sở dữ liệu", kèm nút mở trình cài đặt khi thư mục install/ còn. Chi tiết lỗi chỉ hiện ở chế độ development; production ghi vào nhật ký, không để lộ tên máy chủ hay tài khoản database.

## Đăng ký, đăng nhập, phiên và phân quyền

Mỗi tài khoản mang đúng một vai trò. Buyer dùng được ngay sau khi đăng ký; Supplier chờ Admin duyệt và chỉ vào được trang hồ sơ cho tới khi được duyệt.

### Đăng ký (UC-C01, QT1, BR01)

Khách chọn vai trò ở hai thẻ đầu trang (?role=buyer hoặc ?role=supplier). Form hỏi thêm địa chỉ chi tiết so với mô tả UC-C01, vì bảng suppliers và buyers bắt buộc cột address_line.

|  | Trường | Quy tắc kiểm tra ở server
|  | Email | Bắt buộc, đúng định dạng, tối đa 191 ký tự, chưa tài khoản nào dùng (không phân biệt hoa thường), lưu chữ thường
|  | Mật khẩu | Ít nhất 8 ký tự (BR01), tối đa 72 byte vì bcrypt bỏ phần sau; ô nhập lại phải khớp
|  | Họ tên người liên hệ | 2–100 ký tự, chỉ chữ cái có dấu và khoảng trắng
|  | Số điện thoại | Di động 10 số (03, 05, 07, 08, 09) hoặc cố định 11 số (02...); "+84 912.345.678" được chuẩn hóa thành 0912345678
|  | Tên doanh nghiệp, trang trại | 2–150 ký tự; gộp khoảng trắng thừa, bỏ ký tự điều khiển
|  | Loại hình | Nằm trong danh sách: 2 loại Supplier, 5 loại Buyer
|  | Tỉnh/thành | Có trong bảng provinces
|  | Địa chỉ chi tiết | 5–255 ký tự
|  | Mã số thuế | Không bắt buộc; 10 chữ số, chi nhánh thêm -XXX

account_register() ghi tất cả trong một transaction:

- Thêm dòng users, mật khẩu băm bằng password_hash(). Vai trò lấy theo mã buyer hoặc supplier; không có đường nào tạo ra admin.
- Thêm hồ sơ buyers, hoặc suppliers ở trạng thái pending với slug không dấu, duy nhất (trùng tên thì thêm -2, -3).
- Với Supplier, mỗi Admin đang hoạt động nhận thông báo "Nhà cung cấp mới chờ duyệt" với link admin/suppliers.php?status=pending (bảng sự kiện mục 8.8).
- Ghi nhật ký auth.register, đăng nhập luôn rồi chuyển tới trang theo vai trò.

Một ô ẩn tên "website" chặn bot tự điền form: người thật không thấy ô này, bot điền vào thì không tạo được tài khoản.

### Đăng nhập và chặn dò mật khẩu (UC-C02, mục 9.2)

auth_attempt() xử lý theo thứ tự ở sơ đồ dưới.



Mọi nhánh từ chối dừng trước khi tạo phiên; chỉ nhánh cuối mới đổi mã phiên và chuyển trang theo vai trò.

- Cùng một thông báo cho mọi lần sai. Sai email hay sai mật khẩu đều nhận "Email hoặc mật khẩu không đúng.", nên không dò được email nào đã đăng ký. Email không tồn tại vẫn chạy password_verify() với một hash giả để thời gian phản hồi gần như nhau.
- Chặn theo cặp tài khoản và địa chỉ IP. Mỗi lần đăng nhập đều được ghi vào activity_logs kèm IP. Một IP sai 5 lần liên tiếp với cùng một tài khoản thì IP đó bị chặn đăng nhập vào tài khoản này 15 phút; trong thời gian đó mật khẩu đúng cũng bị từ chối mà không được kiểm tra. Người ở IP khác, kể cả chủ tài khoản, vẫn đăng nhập bình thường, nên biết email của người khác cũng không khóa được tài khoản của họ, với điều kiện máy chủ nhận đúng IP của từng người. IP lấy từ client_ip(): mặc định là REMOTE_ADDR, bỏ qua header X-Forwarded-For vì người gửi tự điền được. Website đứng sau proxy (tên miền đi qua Cloudflare, proxy của hosting) thì khai báo proxy trong security.trusted_proxies; khi đó IP đọc từ X-Forwarded-For theo chiều từ phải sang trái, phần người dùng tự điền ở đầu không được tin.
- Khóa cả tài khoản khi bị dò từ nhiều nơi. Sai 20 lần trong 15 phút tính trên mọi IP thì login_locked_until được đặt thành hiện tại cộng 15 phút và mọi IP đều phải chờ. Mỗi IP chỉ sai được 5 lần rồi phải chờ 15 phút, nên một IP không bao giờ đủ 20 lần: muốn khóa cả tài khoản phải dò từ nhiều địa chỉ cùng lúc. failed_login_count lưu số lần sai trong 15 phút gần nhất để Admin xem.
- Tài khoản bị Admin khóa (BR03). Khi mật khẩu đúng, trang báo khóa kèm lý do. Trạng thái khóa chỉ lộ ra với người đã nhập đúng mật khẩu.
- Đăng nhập thành công. Mật khẩu được băm lại nếu PHP tăng độ khó mặc định (PHP 8.4 tăng bcrypt từ 10 lên 12). Hệ thống ghi last_login_at và nhật ký auth.login, đưa bộ đếm sai của tài khoản về 0. Admin còn dùng mật khẩu demo thì mọi trang hiện cảnh báo cho tới khi đổi.

### Phiên làm việc

- Gọi session_regenerate_id(true) khi đăng nhập và khi đổi mật khẩu, chống cố định phiên.
- Cookie vuaso_sid có HttpOnly và SameSite=Lax, có Secure khi chạy HTTPS, và chỉ gửi trong thư mục của website.
- Mỗi request đọc lại tài khoản từ database. Phiên bị hủy khi tài khoản bị khóa (BR03), khi mật khẩu đã đổi ở nơi khác (so dấu vân tay của hash), hoặc sau 2 giờ không hoạt động. Trang đăng nhập báo đúng lý do.
- Đăng xuất chỉ nhận POST có token CSRF, hủy toàn bộ phiên và cookie.

### Phân quyền theo trang

|  | Trang | Ai vào được | Người khác mở thì
|  | index.php, auth/ | Mọi người | Đã đăng nhập mà mở trang đăng nhập hoặc đăng ký thì về bảng điều khiển
|  | account/profile.php, account/password.php | Mọi tài khoản đã đăng nhập | Chưa đăng nhập: về trang đăng nhập, xong quay lại đúng trang
|  | admin/ | Admin | Lỗi 403
|  | supplier/profile.php | Supplier ở mọi trạng thái duyệt | Lỗi 403
|  | supplier/ (các trang còn lại) | Supplier đã duyệt (BR02) | Supplier chờ duyệt hoặc bị từ chối: về supplier/profile.php
|  | buyer/ | Buyer | Lỗi 403

Tham số next (trang cần quay lại sau đăng nhập) chỉ nhận đường dẫn nội bộ dạng thu-muc/trang.php, nên không bị lợi dụng để chuyển sang trang lừa đảo. Mọi truy vấn dữ liệu riêng lọc theo id lấy từ phiên ($me['buyer_id'], $me['supplier_id']), không theo id gửi lên từ form hay URL (BR04).

### Thông tin cá nhân (UC-C03)

- account/profile.php: họ tên, số điện thoại, ảnh đại diện (JPG, PNG, WEBP, tối đa 2 MB, thu về 400 px). Email và vai trò chỉ để xem.
- account/password.php: phải nhập đúng mật khẩu hiện tại, và mật khẩu mới phải khác mật khẩu cũ. Sau khi đổi, trình duyệt đang dùng vẫn giữ đăng nhập, các phiên khác kết thúc. Sai mật khẩu hiện tại 5 lần trong một phiên thì phiên bị đăng xuất.
- Tài khoản demo dùng chung: ở chế độ production, tài khoản Supplier, Buyer còn dùng mật khẩu demo không sửa được ở cả hai trang trên. Form bị khóa kèm thông báo mời đăng ký tài khoản riêng; POST gửi thẳng cũng bị demo_account_locked() chặn trước khi nhận ảnh. Admin không bị khóa vì phải đổi được mật khẩu demo. Ở chế độ development (XAMPP), tài khoản demo vẫn sửa được để thử chức năng; muốn tắt hẳn việc khóa, thêm 'security' => ['lock_demo_accounts' => false] vào config.local.php.
- supplier/profile.php: trạng thái duyệt và thông tin đã khai báo. Form sửa hồ sơ và gửi duyệt lại (UC-S01) thuộc Giai đoạn 5, và cũng khóa với tài khoản demo.

## Các lớp bảo mật

Mười yêu cầu bảo mật của đề bài đều đã có trong code và có kiểm thử chứng minh. Cột cuối chỉ mục tương ứng trong kết quả của auth_test.php và web_test.php.

|  | Yêu cầu của đề bài | Cách làm | File | Kiểm thử
|  | password_hash() | Băm mật khẩu khi đăng ký, đổi mật khẩu, cài đặt; thuật toán mặc định của PHP (bcrypt) | includes/account.php, install/index.php | auth_test mục 4
|  | password_verify() | So mật khẩu khi đăng nhập và đổi mật khẩu; băm lại khi PHP tăng độ khó | includes/auth.php | auth_test mục 5
|  | Quản lý session | Cookie HttpOnly, SameSite=Lax, Secure khi có HTTPS; đổi mã phiên khi đăng nhập; hết hạn sau 2 giờ không hoạt động; hủy phiên khi tài khoản bị khóa hoặc đổi mật khẩu | includes/app.php, includes/auth.php | auth_test mục 6; web_test mục 1, 4, 7
|  | Phân quyền Admin, Supplier, Buyer | require_role() hoặc require_approved_supplier() ở dòng đầu mỗi trang | includes/auth.php | web_test mục 3, 4, 9
|  | PDO Prepared Statements, chống SQL Injection | Mọi câu SQL có dữ liệu đi qua prepare rồi bind; tắt mô phỏng prepare; tên bảng trong quy tắc exists chỉ nhận chữ thường và gạch dưới | includes/db.php, includes/validator.php | auth_test mục 1, 5
|  | Chống XSS | Mọi dữ liệu in ra trang đi qua e(); Content-Security-Policy chỉ cho chạy script của website; không có JavaScript viết trong trang | includes/helpers.php, includes/app.php | auth_test mục 2; web_test mục 4
|  | CSRF token cho biểu mẫu quan trọng | Token 64 ký tự mỗi phiên; mọi form POST có csrf_field(), so bằng hash_equals(); đăng xuất chỉ nhận POST; AJAX gửi token qua header X-CSRF-Token | includes/csrf.php, assets/js/app.js | web_test mục 3, 5
|  | Kiểm tra dữ liệu đầu vào | Validator ở server: độ dài, định dạng, danh sách cho phép, tồn tại trong database, UTF-8 hợp lệ, không nhận mảng. Kiểm tra HTML5 ở trình duyệt chỉ để tiện cho người dùng | includes/validator.php, includes/account.php | auth_test mục 3
|  | Kiểm tra file upload | Chỉ JPG, PNG, WEBP, tối đa 2 MB; kiểm tra bằng finfo và getimagesize; tên ngẫu nhiên; luôn vẽ lại bằng GD (bỏ mã chèn trong ảnh, xóa EXIF cùng vị trí GPS), không vẽ lại được thì từ chối chứ không lưu file gốc; uploads/.htaccess chỉ mở file ảnh | includes/upload.php, uploads/.htaccess | auth_test mục 8; web_test mục 2, 8
|  | Kiểm tra quyền truy cập dữ liệu, không thao tác dữ liệu của người khác | Id lấy từ phiên, không từ form hay URL; trạng thái tài khoản kiểm tra lại ở mỗi request | includes/auth.php, account/, admin/, supplier/, buyer/ | auth_test mục 6; web_test mục 4

Các lớp thêm ngoài danh sách của đề bài:

- Header bảo mật gửi bằng PHP nên có hiệu lực trên mọi hosting: X-Frame-Options chống nhúng trang vào khung, nosniff, Referrer-Policy, Permissions-Policy.
- Chặn truy cập thư mục: config, includes, database, storage, tests có .htaccess Require all denied. File .sql, .log, .md, file ẩn bị chặn ở .htaccess gốc. File trong includes còn tự trả 403 nếu bị gọi thẳng, phòng khi hosting bỏ qua .htaccess. assets/ cùng 11 thư mục con và uploads/ có index.html rỗng; auth/, account/ có index.php chuyển trang, nên Apache mặc định không liệt kê file.
- Chống chuyển hướng mở: tham số next chỉ nhận đường dẫn nội bộ.
- Trình cài đặt tự khóa khi đã có config.local.php hoặc installed.lock. Trước đó, phải nhập mã cài đặt trong storage/install-code.txt mới kết nối được database; Admin phải đặt mật khẩu mới khác mật khẩu demo, và trên tên miền thật phải dùng email riêng thay cho admin@vuaso.vn.
- Proxy tin cậy: chỉ địa chỉ khai báo trong security.trusted_proxies mới được tin header X-Forwarded-For hoặc CF-Connecting-IP; giá trị 'cloudflare' gồm 22 dải IP Cloudflare công bố. Trang quản trị hiện IP máy chủ đang ghi cho Admin; chỉ khai báo khi IP đó khác IP thật, vì header kèm kết nối từ địa chỉ công khai có thể do mạng của người dùng thêm, và khai báo nhầm thì máy chủ tin header từ địa chỉ của mạng đó.
- Nhật ký hoạt động ghi đăng ký, đăng nhập, đăng nhập sai, chặn theo IP (auth.login_locked), khóa cả tài khoản (auth.account_locked), đổi mật khẩu và cài đặt, kèm IP. Mã hành động cùng kiểu với dữ liệu demo (auth.login, supplier.approve).

## Đưa lên hosting

Đưa website lên hosting gồm 7 bước và không phải sửa code. Bạn tự đăng ký hosting và tự nhập mật khẩu; mình không làm thay được các bước cần đăng nhập tài khoản của bạn. File dùng là vuaso-upload-hosting.zip, chỉ gồm file website cần chạy (không có tests/, ảnh ERD, README).

- Tạo hosting và database. Trên InfinityFree, tạo hosting account (tên miền con miễn phí hoặc tên miền riêng), vào MySQL Databases tạo một database. Ghi lại 4 thông tin:
- MySQL Hostname, dạng sqlXXX.infinityfree.com
- tên database, dạng if0_12345678_agri_b2b
- MySQL username, dạng if0_12345678
- mật khẩu MySQL hiện trong trang quản lý hostingTài khoản mới có thể mất tới 72 giờ mới chạy ổn định.
- Tải file lên. Giải nén zip trên máy tính. Mở FileZilla, dùng thông tin mục FTP Details, kéo toàn bộ nội dung bên trong vào thư mục htdocs (cPanel: public_html). Xóa file trang mặc định của hosting nếu có, ví dụ index2.html.File Manager trên web có nút Upload and unzip, nhưng theo diễn đàn InfinityFree, giải nén trên web hay lỗi nên nên giải nén ở máy rồi tải bằng FTP.
- Chạy trình cài đặt ngay sau khi tải file lên. Mở https://ten-mien/install/ và xem bảng kiểm tra máy chủ đạt. Ô Mã cài đặt cần mã trong file storage/install-code.txt: mở file này bằng File Manager hoặc FileZilla, vì trình duyệt bị chặn đọc thư mục storage/. Điền 4 thông tin database, rồi email và mật khẩu mới cho Admin; dùng email riêng, vì trình cài đặt không nhận admin@vuaso.vn đã công bố. Chọn Nạp dữ liệu demo nếu cần dữ liệu để chấm. Màn hình Cài đặt xong phải hiện 32/32 bảng và 34/34 ràng buộc CHECK; file mã cài đặt tự bị xóa.
- Xóa thư mục install/ bằng File Manager. Trình cài đặt đã tự khóa, nhưng trang quản trị vẫn nhắc tới khi thư mục bị xóa.
- Bật HTTPS. Cấp SSL miễn phí trong mục SSL Certificates. Khi https:// đã mở được, sửa config/config.local.php thành 'force_https' => true rồi chờ vài giây. Cách khác là bỏ dấu # ở đoạn chuyển https trong .htaccess.
- Kiểm tra trên tên miền. Đăng nhập Admin bằng mật khẩu vừa đặt, đăng nhập thử bepviet@vuaso.vn, rồi thử bằng trình duyệt theo bảng ở phần Chạy và thử trên XAMPP. Với hosting không có lớp chống bot, chạy thêm php tests/web_test.php https://ten-mien từ máy tính (chỉ đọc, không tạo dữ liệu). InfinityFree bắt mọi request qua trang kiểm tra JavaScript, nên ở đó script tự dừng và nhắc dùng trình duyệt.Kiểm tra luôn địa chỉ IP: ở khung Hoạt động gần đây của trang quản trị, dòng "Máy chủ đang ghi địa chỉ IP của bạn là…" phải trùng IP thật của bạn (xem bằng một trang tra IP). Chỉ khi IP đó khác IP thật của bạn mới mở config/config.local.php, bỏ hai dấu // ở dòng 'security' => ['trusted_proxies' => ...] cuối file và điền giá trị trang quản trị gợi ý (tên miền đi qua Cloudflare: 'cloudflare'). Nếu IP hiện đúng mà trang vẫn nhắc về header proxy, header do mạng của bạn thêm (proxy công ty, trường học), không phải hosting đứng sau proxy: không cần bật.
- Trước buổi chấm, import lại seed.sql bằng phpMyAdmin của hosting. Tài khoản demo và dữ liệu mẫu về như ban đầu; tài khoản người xem tự đăng ký bị xóa, các lần chặn đăng nhập theo IP cũng được xóa. Tài khoản Admin cùng email và mật khẩu đã đổi giữ nguyên.

Cập nhật ở các giai đoạn sau: tải đè file trong zip mới, không xóa config/config.local.php, storage/ và uploads/. Nếu không muốn dùng trình cài đặt, làm thủ công theo thứ tự:

- Import 3 file SQL bằng phpMyAdmin của hosting.
- Chép config.sample.php thành config.local.php rồi điền thông tin database.
- Đăng nhập Admin và đổi mật khẩu ngay; website hiện cảnh báo cho tới khi đổi.
- Đổi email Admin sang email riêng trong phpMyAdmin: bảng users, cột email của dòng có role_id = 1. Trên website production, trang quản trị cảnh báo cho tới khi Admin thôi dùng admin@vuaso.vn.

|  | Hiện tượng | Cách xử lý
|  | Trình cài đặt báo không kết nối được máy chủ database | Điền đúng MySQL Hostname (không phải localhost trên InfinityFree); tài khoản mới chờ thêm vài giờ
|  | Sai tên đăng nhập hoặc mật khẩu database | Lấy lại thông tin ở trang quản lý MySQL của hosting
|  | Database chưa tồn tại | Tạo database trước; chép đủ tên có tiền tố if0_
|  | Báo máy chủ đang chạy MySQL 5.7 hoặc MariaDB 10.3 | Hosting quá cũ; chọn gói có MariaDB 10.4+ hoặc MySQL 8.0.16+
|  | Cả website lỗi 500 hoặc trang Something Went Wrong ngay sau khi tải lên | File .htaccess bị thêm lệnh hosting không cho phép (php_value, Options); tải lại .htaccess gốc của đồ án
|  | Chuyển hướng lặp sau khi bật https | SSL chưa chạy: tắt force_https, đợi https:// mở được rồi bật lại
|  | Cài xong nhưng trang chủ báo chưa kết nối được database | Máy chủ không cho ghi thư mục config/: tạo config.local.php theo nội dung trình cài đặt hiện ra
|  | Sửa config.local.php chưa thấy tác dụng | PHP giữ bản đệm vài giây; chờ rồi tải lại trang
|  | Trình cài đặt báo mã cài đặt không đúng | Mở storage/install-code.txt trên hosting rồi nhập lại; không phân biệt chữ hoa, chữ thường, có hay không dấu gạch đều được
|  | Trình cài đặt báo chưa tạo được file mã cài đặt | Thư mục storage/ không cho ghi: tự tạo file storage/install-code.txt chứa một mã tự chọn (ít nhất 8 chữ và số), nhập mã đó, cài xong thì xóa file
|  | Trình cài đặt không nhận email admin@vuaso.vn | Email này đã công bố trong tài liệu; dùng một email riêng cho Admin
|  | Bị chặn đăng nhập dù chưa nhập sai lần nào | Một người dùng chung địa chỉ IP (cùng mạng) đã nhập sai 5 lần: chờ 15 phút. Nếu dòng IP trên trang quản trị khác IP thật của bạn, website đứng sau proxy (Cloudflare, proxy của hosting) và mọi người đang bị ghi chung IP của proxy: bỏ hai dấu // ở dòng trusted_proxies cuối config/config.local.php theo gợi ý trên trang quản trị
|  | Ảnh tải lên bị từ chối vì máy chủ thiếu thư viện GD | Bật extension gd trong php.ini (XAMPP: bỏ dấu ; trước dòng extension=gd rồi khởi động lại Apache)
|  | Ảnh bị từ chối vì độ phân giải quá lớn | Máy chủ không đủ bộ nhớ để vẽ lại ảnh: thu nhỏ còn khoảng 3000 px chiều dài rồi tải lại
|  | Trang quản trị nhắc có header X-Forwarded-For nhưng dòng IP đúng IP thật của bạn | Header do mạng của bạn thêm (proxy công ty, trường học), không phải hosting đứng sau proxy: không bật trusted_proxies. Bật nhầm thì máy chủ tin header từ địa chỉ của mạng đó

## Chạy và thử trên XAMPP

Trên XAMPP, website chạy mà không cần tạo file cấu hình, vì cấu hình mặc định đã khớp MariaDB của XAMPP: máy chủ 127.0.0.1, user root, mật khẩu trống, database agri_b2b.

- Chép thư mục agri-b2b vào C:\xampp\htdocs\, Start Apache và MySQL trong XAMPP Control Panel.
- Vào http://localhost/phpmyadmin → New → tạo database agri_b2b, collation utf8mb4_unicode_ci.
- Nạp dữ liệu bằng một trong hai cách:
- mở http://localhost/agri-b2b/install/, nhập mã trong file C:\xampp\htdocs\agri-b2b\storage\install-code.txt, rồi điền host 127.0.0.1, user root, mật khẩu trống; hoặc
- import lần lượt database.sql, init.sql, seed.sql bằng phpMyAdmin.
- Mở http://localhost/agri-b2b/. Muốn thấy lỗi PHP chi tiết khi nạp bằng phpMyAdmin, tạo config/config.local.php với nội dung <?php return ['app' => ['env' => 'development']];. Cài bằng install/ thì chọn chế độ Development ngay trong form.

Các tài khoản demo dùng chung mật khẩu Vuaso@123 (bảng đầy đủ trong README). Khi website chạy production (mặc định khi chưa có config.local.php), các tài khoản này không đổi được thông tin cá nhân, ảnh và mật khẩu; thử những chức năng đó bằng tài khoản tự đăng ký. Bảng dưới là cách thử bằng tay từng chức năng của giai đoạn này.

|  | Chức năng | Cách thử | Kết quả đúng
|  | Đăng ký Buyer | Đăng ký → thẻ Tôi cần mua nông sản → điền form | Vào ngay bảng điều khiển doanh nghiệp, có thông báo chào mừng
|  | Kiểm tra dữ liệu | Để trống email, mật khẩu 5 ký tự, số điện thoại 12345 | Ô viền đỏ kèm lý do bằng tiếng Việt; các ô khác giữ nguyên nội dung đã nhập, trừ mật khẩu
|  | Email trùng | Đăng ký bằng bepviet@vuaso.vn | Báo email này đã được đăng ký
|  | Đăng ký Supplier | Thẻ Tôi muốn bán nông sản → điền form | Vào trang Hồ sơ nhà cung cấp, trạng thái Chờ duyệt; trang quản trị của Admin thấy hồ sơ mới
|  | Supplier chờ duyệt | Đăng nhập caphekrongpac@vuaso.vn rồi gõ supplier/index.php | Bị đưa về trang hồ sơ kèm thông báo
|  | Supplier bị từ chối | Đăng nhập nongsanhaiduong@vuaso.vn | Trang hồ sơ hiện lý do từ chối
|  | Tài khoản bị khóa | Đăng nhập phoco@vuaso.vn | Báo tài khoản đã bị khóa kèm lý do
|  | Chặn sau 5 lần sai | Nhập sai mật khẩu của nhaminh@vuaso.vn 5 lần, rồi nhập đúng. Khi website đã lên hosting, đăng nhập tiếp bằng điện thoại dùng 4G | Lần thứ 5 báo địa chỉ mạng hiện tại bị chặn 15 phút; mật khẩu đúng từ máy đó cũng không vào được, còn điện thoại (IP khác) vẫn đăng nhập được
|  | Phân quyền | Đăng nhập bepviet@vuaso.vn rồi gõ admin/index.php | Trang lỗi 403
|  | Quay lại trang đang mở dở | Đăng xuất, gõ account/password.php | Sang trang đăng nhập; đăng nhập xong quay lại đúng trang đổi mật khẩu
|  | Ảnh đại diện | Đăng nhập tài khoản vừa đăng ký → Thông tin cá nhân → chọn ảnh JPG hoặc PNG dưới 2 MB; thử thêm một file .txt đổi đuôi thành .jpg | Ảnh hiện trên menu; file giả bị từ chối với lý do chỉ nhận ảnh JPG, PNG hoặc WEBP
|  | Đổi mật khẩu | Mở hai trình duyệt cùng một tài khoản tự đăng ký, đổi mật khẩu ở một bên | Trình duyệt còn lại bị đăng xuất ở lần bấm kế tiếp
|  | Chống XSS | Đăng ký với tên doanh nghiệp <script>alert(1)</script> | Tên hiện nguyên văn dạng chữ, không có hộp thoại nào bật lên
|  | Chống CSRF | Mở công cụ nhà phát triển (F12), xóa ô ẩn _csrf của form đăng nhập rồi gửi | Trang Biểu mẫu đã hết hạn (mã 403)
|  | Hết hạn phiên | Thêm 'session' => ['idle_timeout' => 60] vào config.local.php, đăng nhập rồi chờ 1 phút | Bị đưa về trang đăng nhập kèm thông báo phiên hết hạn
|  | Tài khoản demo trên bản công khai | Website chạy production, đăng nhập bepviet@vuaso.vn → Thông tin cá nhân, rồi Đổi mật khẩu | Thông báo đây là tài khoản demo dùng chung, form bị khóa; ở development thì sửa được
|  | Thư mục không bị liệt kê | Mở http://localhost/agri-b2b/assets/ và http://localhost/agri-b2b/auth/ | assets/ hiện trang trắng; auth/ chuyển sang trang đăng nhập
|  | Địa chỉ IP trong nhật ký | Đăng nhập Admin, xem khung Hoạt động gần đây | Dòng IP máy chủ ghi cho bạn (trên XAMPP là ::1 hoặc 127.0.0.1) và cột IP của từng hoạt động; không có cảnh báo proxy

## Kiểm thử tự động

Cả 6 script đều đạt trên MariaDB 10.11.14 và MySQL 8.0.46 với PHP 8.3.6, mỗi lần chạy trên database vừa import mới (kết quả từng script ở bảng phần Tóm tắt). Giai đoạn này thêm hai script mới.

<![CDATA[php tests/auth_test.php "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/web_test.php  http://localhost/agri-b2b --write     # localhost: có tạo tài khoản thử
php tests/web_test.php  https://ten-mien                       # hosting không có lớp chống bot: chỉ đọc]]>

- auth_test.php gọi thẳng các hàm trong includes/, gồm 9 nhóm và hai mục 5b, 7b:
- Kết nối và kiểm tra phiên bản.
- Chống XSS và chuyển hướng an toàn.
- Kiểm tra đầu vào.
- Đăng ký.
- Đăng nhập, chặn theo IP (giả lập nhiều địa chỉ bằng REMOTE_ADDR) và khóa cả tài khoản; một IP sai 20 lần trong 1 giờ không khóa được tài khoản. Mục 5b: IP thật khi website đứng sau proxy (trusted_proxies), kể cả ca tái hiện lỗi chặn nhầm khi chưa khai báo proxy, và phân biệt proxy của hosting với header do mạng người dùng thêm.
- Phiên và phân quyền.
- Đổi mật khẩu; mục 7b: tài khoản demo bị khóa sửa ở production.
- Ảnh tải lên: định dạng, xóa EXIF và GPS, xoay đúng chiều, từ chối khi thiếu bộ nhớ.
- Bộ tách câu lệnh SQL của trình cài đặt.Script tự xóa tài khoản, thông báo, nhật ký và ảnh thử khi chạy xong. Sau mỗi lần chạy, verify_db.php vẫn đạt 65/65 và số dòng dữ liệu demo không đổi.
- web_test.php chạy như một trình duyệt: có cookie, token CSRF, upload file. Nó kiểm tra:
- header bảo mật và cờ của cookie phiên;
- 16 đường dẫn nhạy cảm bị chặn (gồm file mã cài đặt), 12 thư mục không bị liệt kê file, trình cài đặt đã khóa;
- CSRF, phân quyền khi chưa đăng nhập, XSS, đổi mã phiên sau đăng nhập, chặn chuyển hướng ra ngoài;
- chặn IP sau 5 lần sai trong khi máy ở địa chỉ khác (127.0.0.2) vẫn đăng nhập được, header X-Forwarded-For giả không gỡ được chặn, đổi mật khẩu đăng xuất phiên khác, ảnh đại diện được thu nhỏ;
- tài khoản demo bị khóa sửa khi website chạy production, kể cả khi gửi thẳng POST (mục 8b);
- Supplier chờ duyệt, ô chặn bot.

Website được chạy thật trên Apache 2.4.58 với .htaccess bật, theo hai kiểu đặt thư mục:

- Thư mục con http://127.0.0.1/agri-b2b/, giống XAMPP, dùng MariaDB.
- Gốc tên miền http://127.0.0.1:8081/, giống hosting, dùng MySQL 8. User database chỉ có quyền trên database của mình, giống tài khoản hosting.

Ở cả hai nơi, database được tạo bằng trình cài đặt qua HTTP. Database tạo ra có 32/32 bảng, 34/34 CHECK và đạt verify_db.php 65/65.

Bản sửa theo góp ý được cài lại từ đầu bằng chính file vuaso-upload-hosting.zip vào hai thư mục mới, một dùng MariaDB, một dùng MySQL 8, qua tên miền giả demo.vuaso.test để trình cài đặt áp dụng quy tắc của hosting. Cả hai bản đạt web_test.php 53/53, verify_db.php 65/65 và constraints.php 25/25. Bản zip cũng được cài sau một reverse proxy Apache thật (cổng 8090): trang Cài đặt xong báo proxy 127.0.0.1, file cấu hình có sẵn dòng trusted_proxies điền đúng địa chỉ; bỏ hai dấu // thì trang quản trị hết cảnh báo, ghi đúng IP người dùng, và web_test chạy qua proxy đạt 53/53. Cài từ một mạng tự thêm header X-Forwarded-For (kết nối từ địa chỉ công khai 203.0.113.50) thì trang Cài đặt xong không báo proxy; trang quản trị chỉ nhắc so IP và ghi đúng IP người dùng.

Trình cài đặt được thử thêm 11 tình huống, tình huống nào cũng cho kết quả đúng; 5 tình huống cuối chạy trên bản cài từ file zip nói ở trên:

|  | Tình huống | Trình cài đặt phản hồi
|  | Sai mật khẩu database | Báo rõ sai thông tin đăng nhập
|  | Database chưa tạo | Báo database chưa tồn tại
|  | Sai máy chủ | Chỉ cách điền MySQL Hostname của InfinityFree
|  | Dùng lại mật khẩu demo cho Admin | Từ chối
|  | Database đã có bảng mà chưa đánh dấu xóa | Chặn và liệt kê các bảng trùng
|  | Thư mục config/ chỉ đọc | Vẫn cài xong và hiện nội dung config.local.php để chép tay; chép đúng nội dung đó thì website chạy
|  | Sai mã cài đặt | Báo mã không đúng; chưa kết nối nên database vẫn trống
|  | Email admin@vuaso.vn trên tên miền thật | Ô email để trống từ đầu; nhập email này thì bị từ chối, database vẫn trống
|  | Thư mục storage/ không cho ghi | Hướng dẫn tự tạo file mã; mã tự chọn được nhận dù gõ chữ thường hay thiếu dấu gạch; trang Cài đặt xong nhắc xóa file mã
|  | Cài qua một proxy (website đứng sau proxy) | Trang Cài đặt xong báo proxy; config.local.php có sẵn dòng trusted_proxies điền đúng địa chỉ proxy, đang tắt chờ người cài bật
|  | Cài từ mạng tự thêm header (proxy công ty, trường học) | Không báo proxy; dòng trusted_proxies giữ giá trị ví dụ, không điền địa chỉ của mạng đó

Kiểm tra khác:

- Chụp 10 trang bằng Chromium ở cỡ màn hình 1366 px và 390 px: dấu tiếng Việt đúng ở cả hai font, console không có lỗi nào, kể cả lỗi do Content-Security-Policy chặn.
- Sau toàn bộ kiểm thử, nhật ký lỗi PHP không có cảnh báo hay thông báo khai tử nào.
- force_https chuyển http sang https và giữ nguyên đường dẫn; không chuyển khi proxy báo đã là https, và không chuyển request POST. Đoạn .htaccess tương đương cũng đã bật thử.
- Bản quét mã nguồn không thấy cú pháp từ PHP 8.1 trở lên và không thấy hàm bị khai tử ở PHP 8.4, 8.5.
- Sau khi sửa theo góp ý, chụp lại trang chủ (máy tính và điện thoại), trang thông tin cá nhân của tài khoản demo và form cài đặt: console không có lỗi, form của tài khoản demo bị khóa thật trên trình duyệt.

Chưa chạy được trên đúng MariaDB 10.4 và trên PHP 8.0, 8.4, vì môi trường của mình không tải được các bản này. Lược đồ chỉ dùng tính năng có từ MariaDB 10.3 (CHECK, bảng information_schema.CHECK_CONSTRAINTS, khóa ngoại kép). Trình cài đặt tự đếm bảng và CHECK và báo đúng câu lệnh lỗi nếu có, nên lần cài đặt đầu tiên trên InfinityFree cũng là một lần kiểm tra.

Chặn đăng nhập theo IP cần máy chủ nhận đúng IP từng người. Theo diễn đàn InfinityFree, REMOTE_ADDR trên hosting này là IP công khai của người truy cập, nhưng điều này chưa được kiểm chứng trực tiếp. Sau khi lên hosting, trang quản trị cho biết ngay: dòng IP máy chủ đang ghi cho Admin, cột IP trong nhật ký, và cảnh báo tự động khi thấy proxy chưa khai báo. Dải IP dùng cho giá trị 'cloudflare' lấy từ trang công bố của Cloudflare, cập nhật lần cuối ngày 28/09/2023.

## Danh sách file và giai đoạn tiếp theo

Giai đoạn 3 thêm 46 file mã nguồn, 16 file index.html rỗng để Apache không liệt kê thư mục và 21 file thư viện giao diện, sửa 6 file của Giai đoạn 2. Có hai bản nén:

- agri-b2b-giai-doan-3-gop-y.zip: đầy đủ, dùng để nộp bài và chạy trên XAMPP.
- vuaso-upload-hosting.zip: chỉ gồm file cần tải lên hosting.

|  | File | Vai trò
|  | index.php | Trang chủ: nội dung từ bảng site_contents, bảng giá sỉ đọc giá niêm yết thật
|  | auth/login.php, register.php, logout.php, index.php | Đăng nhập, đăng ký, đăng xuất (UC-C01, UC-C02); index.php chuyển tới trang đăng nhập
|  | account/profile.php, password.php, index.php | Thông tin cá nhân, ảnh đại diện, đổi mật khẩu (UC-C03); khóa sửa tài khoản demo ở production
|  | admin/index.php | Tổng quan quản trị: số liệu, hồ sơ chờ duyệt, nhật ký, cảnh báo bảo mật (còn thư mục install/, Admin còn dùng email mặc định, website đứng sau proxy chưa khai báo); IP máy chủ ghi cho Admin
|  | supplier/index.php, profile.php | Bảng điều khiển Supplier đã duyệt; hồ sơ và trạng thái duyệt
|  | buyer/index.php | Bảng điều khiển doanh nghiệp thu mua
|  | install/index.php | Trình cài đặt trên trình duyệt, có mã cài đặt, không nhận email Admin mặc định trên tên miền thật; ghi sẵn dòng trusted_proxies và báo khi phát hiện proxy
|  | config/config.php, config.sample.php | Cấu hình mặc định khớp XAMPP, file mẫu cho config.local.php; khai báo proxy tin cậy (trusted_proxies)
|  | includes/bootstrap.php, app.php | Khởi động mỗi trang, url(), HTTPS, header bảo mật, phiên, trang lỗi
|  | includes/db.php, sql-import.php | Kết nối PDO, kiểm tra phiên bản, hàm truy vấn; tách và chạy file SQL
|  | includes/auth.php, account.php | Đăng nhập, chặn dò mật khẩu theo IP và theo tài khoản, phân quyền; đăng ký, thông tin cá nhân, đổi mật khẩu, khóa sửa tài khoản demo
|  | includes/csrf.php, validator.php, upload.php | Token CSRF, kiểm tra đầu vào, ảnh tải lên (luôn vẽ lại, không vẽ được thì từ chối)
|  | includes/helpers.php, labels.php, site.php, activity.php, notify.php | Tiện ích (gồm client_ip() đọc IP thật sau proxy tin cậy), nhãn tiếng Việt, menu theo vai trò, nhật ký hoạt động, thông báo
|  | includes/layout/header.php, footer.php, error.php | Giao diện chung; trang lỗi không cần database
|  | assets/css/app.css, js/app.js, images/ | Giao diện, JavaScript dùng chung, logo, ảnh banner
|  | index.html trong assets/ và 11 thư mục con | Trang trắng để Apache không liệt kê file (lỗi Index of)
|  | assets/vendor/ | Bootstrap 5.3.9, Bootstrap Icons 1.13.2, font Be Vietnam Pro và Bitter (giấy phép MIT và OFL kèm theo)
|  | .htaccess gốc và .htaccess trong config, includes, database, storage, tests, uploads | Chặn truy cập file nhạy cảm, chặn chạy mã trong uploads
|  | storage/, uploads/ | Thư mục ghi được: nhật ký lỗi, phiên, mã và khóa cài đặt; ảnh tải lên
|  | tests/auth_test.php, web_test.php | Hai bộ kiểm thử mới
|  | Sửa: README.md | Hướng dẫn hosting, XAMPP, kiểm thử, quy ước viết trang mới
|  | Sửa: database/init.sql | Bỏ một dòng chú thích thừa "Hết file seed.sql"; câu giới thiệu trang chủ bỏ con số "34 tỉnh, thành"
|  | Sửa: database/database.sql | Chú thích cột users.failed_login_count và login_locked_until theo cách chặn đăng nhập mới; chỉ mục idx_activity_user_action (user_id, action, id) thay cho idx_activity_user; không đổi kiểu cột hay ràng buộc
|  | Sửa: tests/verify_db.php | Kiểm tra password_verify trên tài khoản demo bepviet@vuaso.vn, vì mật khẩu Admin được đổi khi cài trên hosting
|  | Sửa: tests/constraints.php | Lấy email có sẵn bằng SELECT thay cho admin@vuaso.vn ghi cứng; dừng và báo khi database chưa có dữ liệu demo
|  | Sửa: tests/.htaccess | Thêm dòng chặn cho Apache 2.2, giống các thư mục khác

Giai đoạn 4 làm phần Trang chủ và Marketplace (UC-C04 đến UC-C09):

- Trang chủ đầy đủ: danh mục, nông sản nổi bật, đợt dư thừa, nhà cung cấp nổi bật, nguồn cung mùa vụ.
- Marketplace: tìm kiếm và lọc theo danh mục, giá, tỉnh hoặc vùng, số lượng có thể đặt, thời gian thu hoạch, chất lượng, tiêu chuẩn canh tác; sắp xếp; 12 nông sản mỗi trang.
- Chi tiết nông sản, chợ dư thừa, nguồn cung mùa vụ, hồ sơ nhà cung cấp công khai.
- Ảnh mẫu assets/images/samples/*.svg đã hẹn từ Giai đoạn 2.

Nút Khám phá nông sản, Xem chợ dư thừa trên trang chủ và mục menu tương ứng tự hiện khi các trang này có file, không phải sửa giao diện chung.

Form sửa hồ sơ trang trại ở Giai đoạn 5 cũng gọi demo_account_locked() như trang thông tin cá nhân, để tài khoản demo không bị đổi tên doanh nghiệp đang hiện trên trang chủ.