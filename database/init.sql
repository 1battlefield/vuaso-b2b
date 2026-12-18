-- =====================================================================
--  VựaSố – Sàn nông sản B2B
--  File: database/init.sql  (Dữ liệu khởi tạo bắt buộc)
--
--  Import MỘT LẦN, ngay sau database.sql, trên cả XAMPP lẫn hosting.
--  Gồm: 3 vai trò, 34 tỉnh/thành, 17 danh mục, nội dung trang chủ và
--  một tài khoản admin. Website cần các dữ liệu này để chạy, kể cả khi
--  không import dữ liệu demo (seed.sql).
--
--  Tài khoản admin: admin@vuaso.vn / Vuaso@123
--  ĐỔI MẬT KHẨU NGAY sau khi import trên hosting, vì mật khẩu này đã
--  được công bố trong tài liệu.
--
--  Muốn chạy lại file này: import lại database.sql trước (file này dùng
--  khóa chính cố định nên sẽ báo trùng nếu chạy hai lần).
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- ---------------------------------------------------------------------
-- 1. Vai trò
-- ---------------------------------------------------------------------
INSERT INTO roles (id, code, name) VALUES
(1, 'admin',    'Quản trị viên'),
(2, 'supplier', 'Nhà cung cấp'),
(3, 'buyer',    'Doanh nghiệp thu mua');

-- ---------------------------------------------------------------------
-- 2. 34 tỉnh/thành (sắp xếp hành chính có hiệu lực từ 12/6/2025)
-- ---------------------------------------------------------------------
INSERT INTO provinces (id, name, type, region, sort_order) VALUES
(1,  'Hà Nội',          'city',     'north',   1),
(2,  'Hải Phòng',       'city',     'north',   2),
(3,  'Quảng Ninh',      'province', 'north',   3),
(4,  'Cao Bằng',        'province', 'north',   4),
(5,  'Lạng Sơn',        'province', 'north',   5),
(6,  'Lai Châu',        'province', 'north',   6),
(7,  'Điện Biên',       'province', 'north',   7),
(8,  'Sơn La',          'province', 'north',   8),
(9,  'Tuyên Quang',     'province', 'north',   9),
(10, 'Lào Cai',         'province', 'north',   10),
(11, 'Thái Nguyên',     'province', 'north',   11),
(12, 'Phú Thọ',         'province', 'north',   12),
(13, 'Bắc Ninh',        'province', 'north',   13),
(14, 'Hưng Yên',        'province', 'north',   14),
(15, 'Ninh Bình',       'province', 'north',   15),
(16, 'Thanh Hóa',       'province', 'central', 16),
(17, 'Nghệ An',         'province', 'central', 17),
(18, 'Hà Tĩnh',         'province', 'central', 18),
(19, 'Quảng Trị',       'province', 'central', 19),
(20, 'Huế',             'city',     'central', 20),
(21, 'Đà Nẵng',         'city',     'central', 21),
(22, 'Quảng Ngãi',      'province', 'central', 22),
(23, 'Gia Lai',         'province', 'central', 23),
(24, 'Đắk Lắk',         'province', 'central', 24),
(25, 'Khánh Hòa',       'province', 'central', 25),
(26, 'Lâm Đồng',        'province', 'central', 26),
(27, 'TP. Hồ Chí Minh', 'city',     'south',   27),
(28, 'Đồng Nai',        'province', 'south',   28),
(29, 'Tây Ninh',        'province', 'south',   29),
(30, 'Vĩnh Long',       'province', 'south',   30),
(31, 'Đồng Tháp',       'province', 'south',   31),
(32, 'An Giang',        'province', 'south',   32),
(33, 'Cần Thơ',         'city',     'south',   33),
(34, 'Cà Mau',          'province', 'south',   34);

-- ---------------------------------------------------------------------
-- 3. Tài khoản quản trị (mật khẩu: Vuaso@123 – đổi ngay khi lên hosting)
-- ---------------------------------------------------------------------
INSERT INTO users (id, role_id, email, password_hash, full_name, phone, status, lock_reason, last_login_at, created_at) VALUES
(1,  1, 'admin@vuaso.vn',           '$2y$10$nr1f6mQP6FkKcfZdFaSZG.jPi.BeZXOx5qD4jgEyZHtDRIQa0ygKu', 'Quản trị VựaSố',   '0900000001', 'active', NULL, NOW() - INTERVAL 1 HOUR,  NOW() - INTERVAL 220 DAY);

-- ---------------------------------------------------------------------
-- 4. Danh mục 2 cấp (Admin quản lý, Supplier chỉ được chọn)
-- ---------------------------------------------------------------------
INSERT INTO categories (id, parent_id, name, slug, description, icon, sort_order) VALUES
(1,  NULL, 'Rau củ',              'rau-cu',              'Rau ăn lá, rau ăn quả và các loại củ', 'bi-basket2', 1),
(2,  NULL, 'Trái cây',            'trai-cay',            'Trái cây nhiệt đới và cây có múi',     'bi-tree',    2),
(3,  NULL, 'Lúa gạo & ngũ cốc',   'lua-gao-ngu-coc',     'Gạo, ngô, đậu',                        'bi-bag',     3),
(4,  NULL, 'Gia vị & thảo mộc',   'gia-vi-thao-moc',     'Gừng, tỏi, sả, ớt và thảo mộc tươi',   'bi-fire',    4),
(5,  NULL, 'Nấm',                 'nam',                 'Nấm tươi các loại',                    'bi-umbrella',5),
(6,  NULL, 'Cà phê & hạt',        'ca-phe-hat',          'Cà phê nhân, hạt điều, hồ tiêu',       'bi-cup-hot', 6),
(7,  1,    'Rau ăn lá',           'rau-an-la',           NULL, NULL, 1),
(8,  1,    'Rau ăn quả',          'rau-an-qua',          NULL, NULL, 2),
(9,  1,    'Củ',                  'cu',                  NULL, NULL, 3),
(10, 2,    'Trái cây nhiệt đới',  'trai-cay-nhiet-doi',  NULL, NULL, 1),
(11, 2,    'Cây có múi',          'cay-co-mui',          NULL, NULL, 2),
(12, 3,    'Gạo',                 'gao',                 NULL, NULL, 1),
(13, 3,    'Ngô & đậu',           'ngo-dau',             NULL, NULL, 2),
(14, 4,    'Gia vị tươi',         'gia-vi-tuoi',         NULL, NULL, 1),
(15, 5,    'Nấm tươi',            'nam-tuoi',            NULL, NULL, 1),
(16, 6,    'Cà phê nhân',         'ca-phe-nhan',         NULL, NULL, 1),
(17, 6,    'Hạt điều & hồ tiêu',  'hat-dieu-ho-tieu',    NULL, NULL, 2);

-- ---------------------------------------------------------------------
-- 5. Nội dung trang chủ (Admin sửa trong UC-A13)
-- ---------------------------------------------------------------------
INSERT INTO site_contents (section, title, content, image, icon, link_url, link_text, sort_order, is_active, updated_by) VALUES
('banner',       'Kết nối nông sản tận gốc cho doanh nghiệp', 'Mua trực tiếp từ hợp tác xã và trang trại. Giá theo số lượng, báo giá cạnh tranh, giao dịch minh bạch.', 'assets/images/banners/banner-1.svg', NULL, 'marketplace/', 'Khám phá nông sản', 1, 1, 1),
('banner',       'Nông sản dư thừa – giá tốt, chất lượng không đổi', 'Giúp nhà vườn tiêu thụ phần sản lượng vượt kế hoạch và giảm lãng phí thực phẩm.', 'assets/images/banners/banner-2.svg', NULL, 'surplus/', 'Xem chợ dư thừa', 2, 1, 1),
('benefit',      'Giá theo số lượng',      'Mua càng nhiều, đơn giá càng giảm theo bậc do nhà cung cấp công bố.', NULL, 'bi-graph-down-arrow', NULL, NULL, 1, 1, 1),
('benefit',      'Báo giá cạnh tranh',     'Gửi một yêu cầu, nhận nhiều báo giá và thương lượng trực tiếp.',       NULL, 'bi-chat-square-quote', NULL, NULL, 2, 1, 1),
('benefit',      'Nguồn cung theo mùa vụ', 'Biết trước sản lượng sắp thu hoạch để chủ động kế hoạch thu mua.',      NULL, 'bi-calendar2-week', NULL, NULL, 3, 1, 1),
('benefit',      'Giảm lãng phí',          'Chợ dư thừa giúp nông sản tốt không bị bỏ đi chỉ vì thừa sản lượng.',    NULL, 'bi-recycle', NULL, NULL, 4, 1, 1),
('process_step', 'Tìm nguồn hàng',          'Lọc theo danh mục, khu vực, giá và thời gian thu hoạch.',               NULL, 'bi-search', NULL, NULL, 1, 1, 1),
('process_step', 'Gửi yêu cầu báo giá',     'Nhận gợi ý nhà cung cấp phù hợp và gửi RFQ trong vài phút.',            NULL, 'bi-send', NULL, NULL, 2, 1, 1),
('process_step', 'Thương lượng và chốt đơn','So sánh báo giá, trả giá và chốt đơn ngay trên sàn.',                   NULL, 'bi-check2-circle', NULL, NULL, 3, 1, 1),
('process_step', 'Thanh toán và đánh giá',  'Thanh toán, nhận hóa đơn và đánh giá nhà cung cấp sau khi nhận hàng.',  NULL, 'bi-star', NULL, NULL, 4, 1, 1),
('contact',      'Hotline',  '1900 0000 (mô phỏng)', NULL, 'bi-telephone', NULL, NULL, 1, 1, 1),
('contact',      'Email',    'hotro@vuaso.vn',       NULL, 'bi-envelope',  NULL, NULL, 2, 1, 1),
('contact',      'Địa chỉ',  'TP. Hồ Chí Minh, Việt Nam', NULL, 'bi-geo-alt', NULL, NULL, 3, 1, 1),
('about',        'Về VựaSố', 'VựaSố là đồ án môn học Mã nguồn mở: nền tảng kết nối và giao dịch nông sản B2B giữa nhà sản xuất và doanh nghiệp thu mua.', NULL, NULL, NULL, NULL, 1, 1, 1);

-- Hết file init.sql
