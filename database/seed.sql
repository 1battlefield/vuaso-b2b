-- =====================================================================
--  VựaSố – Sàn nông sản B2B
--  File: database/seed.sql  (Dữ liệu demo – tùy chọn)
--
--  Import SAU database.sql và init.sql. Có thể import lại bất cứ lúc nào
--  để đưa dữ liệu demo về ban đầu: file tự xóa dữ liệu demo cũ, giữ nguyên
--  dữ liệu khởi tạo (vai trò, tỉnh/thành, danh mục, trang chủ, admin).
--
--  Ngày giờ tính tương đối theo thời điểm import (NOW(), CURDATE()), nên
--  đợt dư thừa, RFQ, mùa vụ luôn "đang diễn ra" khi demo.
--
--  TÀI KHOẢN DEMO – mật khẩu chung: Vuaso@123
--    Supplier : dongduong@vuaso.vn, hamthuan@vuaso.vn, caibe@vuaso.vn,
--               mocchau@vuaso.vn, nongsanmienbac@vuaso.vn,
--               gaost25@vuaso.vn, rauhuucocuchi@vuaso.vn
--               caphekrongpac@vuaso.vn   (đang chờ duyệt)
--               nongsanhaiduong@vuaso.vn (bị từ chối duyệt)
--    Buyer    : bepviet@vuaso.vn, xanhmart@vuaso.vn, anphat@vuaso.vn,
--               nhaminh@vuaso.vn
--               phoco@vuaso.vn           (bị khóa)
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';
SET FOREIGN_KEY_CHECKS = 0;

TRUNCATE TABLE activity_logs;
TRUNCATE TABLE messages;
TRUNCATE TABLE favorites;
TRUNCATE TABLE notifications;
TRUNCATE TABLE comments;
TRUNCATE TABLE reviews;
TRUNCATE TABLE invoices;
TRUNCATE TABLE payments;
TRUNCATE TABLE order_status_histories;
TRUNCATE TABLE order_details;
TRUNCATE TABLE orders;
TRUNCATE TABLE cart_items;
TRUNCATE TABLE carts;
TRUNCATE TABLE quotation_items;
TRUNCATE TABLE negotiation_histories;
TRUNCATE TABLE quotations;
TRUNCATE TABLE rfq_suppliers;
TRUNCATE TABLE rfq_items;
TRUNCATE TABLE rfqs;
TRUNCATE TABLE seasonal_supplies;
TRUNCATE TABLE surplus_products;
TRUNCATE TABLE bulk_prices;
TRUNCATE TABLE product_images;
TRUNCATE TABLE products;
TRUNCATE TABLE buyer_addresses;
TRUNCATE TABLE buyers;
TRUNCATE TABLE suppliers;
DELETE FROM users WHERE role_id <> 1;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. Tài khoản demo (mật khẩu: Vuaso@123); admin nằm trong init.sql
-- ---------------------------------------------------------------------
INSERT INTO users (id, role_id, email, password_hash, full_name, phone, status, lock_reason, last_login_at, created_at) VALUES
(2,  2, 'dongduong@vuaso.vn',       '$2y$10$nr1f6mQP6FkKcfZdFaSZG.jPi.BeZXOx5qD4jgEyZHtDRIQa0ygKu', 'Nguyễn Văn Hùng',  '0912000002', 'active', NULL, NOW() - INTERVAL 2 HOUR,  NOW() - INTERVAL 210 DAY),
(3,  2, 'hamthuan@vuaso.vn',        '$2y$10$nr1f6mQP6FkKcfZdFaSZG.jPi.BeZXOx5qD4jgEyZHtDRIQa0ygKu', 'Trần Thị Mai',     '0912000003', 'active', NULL, NOW() - INTERVAL 1 DAY,   NOW() - INTERVAL 205 DAY),
(4,  2, 'caibe@vuaso.vn',           '$2y$10$nr1f6mQP6FkKcfZdFaSZG.jPi.BeZXOx5qD4jgEyZHtDRIQa0ygKu', 'Lê Văn Tâm',       '0912000004', 'active', NULL, NOW() - INTERVAL 5 HOUR,  NOW() - INTERVAL 200 DAY),
(5,  2, 'mocchau@vuaso.vn',         '$2y$10$nr1f6mQP6FkKcfZdFaSZG.jPi.BeZXOx5qD4jgEyZHtDRIQa0ygKu', 'Hà Thị Lan',       '0912000005', 'active', NULL, NOW() - INTERVAL 3 DAY,   NOW() - INTERVAL 198 DAY),
(6,  2, 'nongsanmienbac@vuaso.vn',  '$2y$10$nr1f6mQP6FkKcfZdFaSZG.jPi.BeZXOx5qD4jgEyZHtDRIQa0ygKu', 'Phạm Quang Minh',  '0912000006', 'active', NULL, NOW() - INTERVAL 1 DAY,   NOW() - INTERVAL 195 DAY),
(7,  2, 'gaost25@vuaso.vn',         '$2y$10$nr1f6mQP6FkKcfZdFaSZG.jPi.BeZXOx5qD4jgEyZHtDRIQa0ygKu', 'Lâm Văn Sang',     '0912000007', 'active', NULL, NOW() - INTERVAL 6 DAY,   NOW() - INTERVAL 190 DAY),
(8,  2, 'caphekrongpac@vuaso.vn',   '$2y$10$nr1f6mQP6FkKcfZdFaSZG.jPi.BeZXOx5qD4jgEyZHtDRIQa0ygKu', 'Nguyễn Đình Phúc', '0912000008', 'active', NULL, NOW() - INTERVAL 2 DAY,   NOW() - INTERVAL 2 DAY),
(9,  2, 'rauhuucocuchi@vuaso.vn',   '$2y$10$nr1f6mQP6FkKcfZdFaSZG.jPi.BeZXOx5qD4jgEyZHtDRIQa0ygKu', 'Võ Thanh Tùng',    '0912000009', 'active', NULL, NOW() - INTERVAL 4 HOUR,  NOW() - INTERVAL 185 DAY),
(10, 2, 'nongsanhaiduong@vuaso.vn', '$2y$10$nr1f6mQP6FkKcfZdFaSZG.jPi.BeZXOx5qD4jgEyZHtDRIQa0ygKu', 'Đỗ Văn Khải',      '0912000010', 'active', NULL, NOW() - INTERVAL 9 DAY,   NOW() - INTERVAL 12 DAY),
(11, 3, 'bepviet@vuaso.vn',         '$2y$10$nr1f6mQP6FkKcfZdFaSZG.jPi.BeZXOx5qD4jgEyZHtDRIQa0ygKu', 'Trần Minh Khoa',   '0901234501', 'active', NULL, NOW() - INTERVAL 1 HOUR,  NOW() - INTERVAL 180 DAY),
(12, 3, 'xanhmart@vuaso.vn',        '$2y$10$nr1f6mQP6FkKcfZdFaSZG.jPi.BeZXOx5qD4jgEyZHtDRIQa0ygKu', 'Phạm Đức Anh',     '0912345601', 'active', NULL, NOW() - INTERVAL 7 HOUR,  NOW() - INTERVAL 175 DAY),
(13, 3, 'anphat@vuaso.vn',          '$2y$10$nr1f6mQP6FkKcfZdFaSZG.jPi.BeZXOx5qD4jgEyZHtDRIQa0ygKu', 'Võ Thị Ngọc',      '0938123401', 'active', NULL, NOW() - INTERVAL 2 HOUR,  NOW() - INTERVAL 170 DAY),
(14, 3, 'nhaminh@vuaso.vn',         '$2y$10$nr1f6mQP6FkKcfZdFaSZG.jPi.BeZXOx5qD4jgEyZHtDRIQa0ygKu', 'Đặng Quốc Bảo',    '0905123401', 'active', NULL, NOW() - INTERVAL 20 HOUR, NOW() - INTERVAL 160 DAY),
(15, 3, 'phoco@vuaso.vn',           '$2y$10$nr1f6mQP6FkKcfZdFaSZG.jPi.BeZXOx5qD4jgEyZHtDRIQa0ygKu', 'Ngô Văn Tú',       '0987000111', 'locked', 'Nhiều lần đặt rồi hủy đơn không có lý do', NOW() - INTERVAL 31 DAY, NOW() - INTERVAL 150 DAY);

-- ---------------------------------------------------------------------
-- 2. Nhà cung cấp (9) – 7 đã duyệt, 1 chờ duyệt, 1 bị từ chối
-- ---------------------------------------------------------------------
INSERT INTO suppliers (id, user_id, supplier_type, business_name, slug, tax_code, province_id, address_line, farm_area, description,
  contact_name, contact_phone, contact_email, bank_name, bank_account_number, bank_account_holder,
  approval_status, rejection_reason, reviewed_by, reviewed_at, created_at) VALUES
(1, 2, 'producer', 'Hợp tác xã Rau sạch Đơn Dương', 'htx-rau-sach-don-duong', '5801234567', 26, 'Thôn Lạc Xuân, xã Đơn Dương', 45.50,
  'Hợp tác xã gồm 60 hộ trồng rau, cà chua và cà rốt theo tiêu chuẩn VietGAP trên cao nguyên Lâm Đồng. Có nhà sơ chế và kho mát 50 tấn.',
  'Nguyễn Văn Hùng', '0912000002', 'dongduong@vuaso.vn', 'VựaBank (mô phỏng)', '100000000001', 'HTX RAU SACH DON DUONG',
  'approved', NULL, 1, NOW() - INTERVAL 209 DAY, NOW() - INTERVAL 210 DAY),
(2, 3, 'producer', 'Trang trại Thanh long Hàm Thuận', 'trang-trai-thanh-long-ham-thuan', '3401234568', 26, 'Thôn Phú Điền, xã Hàm Thuận', 30.00,
  'Trang trại thanh long ruột trắng và ruột đỏ, sản lượng khoảng 600 tấn mỗi năm, có vụ nghịch nhờ chong đèn.',
  'Trần Thị Mai', '0912000003', 'hamthuan@vuaso.vn', 'VựaBank (mô phỏng)', '100000000002', 'TRAN THI MAI',
  'approved', NULL, 1, NOW() - INTERVAL 204 DAY, NOW() - INTERVAL 205 DAY),
(3, 4, 'distributor', 'Vựa trái cây Cái Bè', 'vua-trai-cay-cai-be', '1201234569', 31, 'Ấp Hậu Thành, xã Cái Bè', NULL,
  'Vựa thu gom trái cây miền Tây từ hơn 200 nhà vườn: xoài, bưởi, sầu riêng, cam.',
  'Lê Văn Tâm', '0912000004', 'caibe@vuaso.vn', 'VựaBank (mô phỏng)', '100000000003', 'LE VAN TAM',
  'approved', NULL, 1, NOW() - INTERVAL 199 DAY, NOW() - INTERVAL 200 DAY),
(4, 5, 'producer', 'Nông trại Mộc Châu Xanh', 'nong-trai-moc-chau-xanh', NULL, 8, 'Tiểu khu 19/5, phường Mộc Châu', 12.00,
  'Rau ăn lá hữu cơ, su su và ngô nếp trên cao nguyên Mộc Châu.',
  'Hà Thị Lan', '0912000005', 'mocchau@vuaso.vn', 'VựaBank (mô phỏng)', '100000000004', 'HA THI LAN',
  'approved', NULL, 1, NOW() - INTERVAL 197 DAY, NOW() - INTERVAL 198 DAY),
(5, 6, 'distributor', 'Công ty TNHH Phân phối Nông sản Miền Bắc', 'phan-phoi-nong-san-mien-bac', '0101234570', 1, 'Kho B2, chợ đầu mối nông sản, phường Long Biên', NULL,
  'Phân phối hành tây, khoai tây, tỏi, gừng, cà phê và hồ tiêu cho siêu thị và bếp ăn tại Hà Nội và các tỉnh phía Bắc.',
  'Phạm Quang Minh', '0912000006', 'nongsanmienbac@vuaso.vn', 'VựaBank (mô phỏng)', '100000000005', 'CONG TY PHAN PHOI NONG SAN MIEN BAC',
  'approved', NULL, 1, NOW() - INTERVAL 194 DAY, NOW() - INTERVAL 195 DAY),
(6, 7, 'producer', 'Hợp tác xã Lúa gạo ST25 Mỹ Xuyên', 'htx-lua-gao-st25-my-xuyen', '2201234571', 33, 'Ấp Hòa Phuông, xã Mỹ Xuyên', 320.00,
  'Vùng trồng lúa ST25 theo mô hình lúa – tôm, sản lượng khoảng 1.500 tấn mỗi vụ.',
  'Lâm Văn Sang', '0912000007', 'gaost25@vuaso.vn', 'VựaBank (mô phỏng)', '100000000006', 'HTX LUA GAO ST25 MY XUYEN',
  'approved', NULL, 1, NOW() - INTERVAL 189 DAY, NOW() - INTERVAL 190 DAY),
(7, 8, 'producer', 'Hợp tác xã Cà phê Krông Pắc', 'htx-ca-phe-krong-pac', '6001234572', 24, 'Thôn 3, xã Krông Pắc', 80.00,
  'Cà phê Robusta và hồ tiêu của 40 hộ thành viên.',
  'Nguyễn Đình Phúc', '0912000008', 'caphekrongpac@vuaso.vn', NULL, NULL, NULL,
  'pending', NULL, NULL, NULL, NOW() - INTERVAL 2 DAY),
(8, 9, 'producer', 'Trang trại Rau hữu cơ Củ Chi', 'trang-trai-rau-huu-co-cu-chi', '0311234573', 27, 'Ấp Phú Lợi, xã Củ Chi', 8.00,
  'Rau ăn lá, cà chua bi và nấm rơm theo tiêu chuẩn hữu cơ, giao trong ngày cho nhà hàng tại TP. Hồ Chí Minh.',
  'Võ Thanh Tùng', '0912000009', 'rauhuucocuchi@vuaso.vn', 'VựaBank (mô phỏng)', '100000000008', 'VO THANH TUNG',
  'approved', NULL, 1, NOW() - INTERVAL 184 DAY, NOW() - INTERVAL 185 DAY),
(9, 10, 'distributor', 'Hộ kinh doanh Nông sản Hải Dương', 'hkd-nong-san-hai-duong', NULL, 2, 'Thôn Đông Xá', NULL,
  'Thu gom vải thiều và rau củ vụ đông.',
  'Đỗ Văn Khải', '0912000010', NULL, NULL, NULL, NULL,
  'rejected', 'Thiếu giấy đăng ký hộ kinh doanh; địa chỉ kho chưa rõ ràng.', 1, NOW() - INTERVAL 10 DAY, NOW() - INTERVAL 12 DAY);

-- ---------------------------------------------------------------------
-- 3. Doanh nghiệp thu mua (5) và sổ địa chỉ
-- ---------------------------------------------------------------------
INSERT INTO buyers (id, user_id, business_type, business_name, tax_code, province_id, address_line, contact_name, contact_phone, description, created_at) VALUES
(1, 11, 'restaurant',  'Nhà hàng Bếp Việt',                       '0312345678', 27, '45 Nguyễn Thị Minh Khai, phường Bến Thành', 'Trần Minh Khoa', '0901234501', 'Chuỗi 3 nhà hàng món Việt, dùng khoảng 2 tấn rau củ mỗi tuần.', NOW() - INTERVAL 180 DAY),
(2, 12, 'supermarket', 'Siêu thị Xanh Mart',                      '0109876543', 1,  'Số 88 đường Nguyễn Xiển, phường Thanh Liệt', 'Phạm Đức Anh',   '0912345601', 'Chuỗi 12 siêu thị thực phẩm sạch tại Hà Nội.', NOW() - INTERVAL 175 DAY),
(3, 13, 'processor',   'Công ty TNHH Chế biến Thực phẩm An Phát', '3602345678', 28, 'Lô B12, KCN Amata, phường Long Bình',        'Võ Thị Ngọc',    '0938123401', 'Sản xuất rau củ sấy, nước ép và suất ăn công nghiệp.', NOW() - INTERVAL 170 DAY),
(4, 14, 'food_store',  'Cửa hàng Thực phẩm sạch Nhà Mình',        NULL,         21, '102 Lê Duẩn, phường Hải Châu',               'Đặng Quốc Bảo',  '0905123401', NULL, NOW() - INTERVAL 160 DAY),
(5, 15, 'restaurant',  'Quán ăn Phố Cổ',                          NULL,         1,  '15 Hàng Bạc, phường Hoàn Kiếm',              'Ngô Văn Tú',     '0987000111', NULL, NOW() - INTERVAL 150 DAY);

INSERT INTO buyer_addresses (id, buyer_id, label, receiver_name, receiver_phone, province_id, address_line, is_default) VALUES
(1, 1, 'Bếp trung tâm',     'Trần Minh Khoa', '0901234501', 27, '45 Nguyễn Thị Minh Khai, phường Bến Thành', 1),
(2, 1, 'Chi nhánh Thủ Đức', 'Lê Thu Hà',      '0901234502', 27, '12 Võ Văn Ngân, phường Thủ Đức',            0),
(3, 2, 'Kho tổng',          'Phạm Đức Anh',   '0912345601', 1,  'Kho số 3, KCN Đài Tư, phường Long Biên',    1),
(4, 3, 'Nhà máy Amata',     'Võ Thị Ngọc',    '0938123401', 28, 'Lô B12, KCN Amata, phường Long Bình',       1),
(5, 4, 'Cửa hàng',          'Đặng Quốc Bảo',  '0905123401', 21, '102 Lê Duẩn, phường Hải Châu',              1),
(6, 5, 'Quán',              'Ngô Văn Tú',     '0987000111', 1,  '15 Hàng Bạc, phường Hoàn Kiếm',             1);

-- ---------------------------------------------------------------------
-- 4. Nông sản (27)
-- ---------------------------------------------------------------------
INSERT INTO products (id, supplier_id, category_id, province_id, name, slug, description, unit, base_price, stock_quantity, min_order_qty,
  harvest_date, quality_grade, quality_note, farming_standard, status, view_count, created_at) VALUES
(1,  1, 8,  26, 'Cà chua beef Đà Lạt', 'ca-chua-beef-da-lat-1', 'Cà chua beef trồng nhà kính, trái 150–200 g, thịt dày, ít hạt. Đóng thùng nhựa 20 kg.', 'kg', 15000, 2000, 1, CURDATE() - INTERVAL 3 DAY, 'standard', NULL, 'vietgap', 'active', 412, NOW() - INTERVAL 160 DAY),
(2,  1, 7,  26, 'Xà lách thủy canh', 'xa-lach-thuy-canh-2', 'Xà lách lô lô xanh trồng thủy canh, không đất, rửa sơ và đóng túi 1 kg.', 'kg', 32000, 600, 5, CURDATE() - INTERVAL 1 DAY, 'standard', NULL, 'vietgap', 'active', 198, NOW() - INTERVAL 30 DAY),
(3,  1, 9,  26, 'Cà rốt Đà Lạt loại 2', 'ca-rot-da-lat-loai-2-3', 'Cà rốt loại 2 phù hợp cho bếp ăn và xưởng chế biến.', 'kg', 9000, 3000, 50, CURDATE() - INTERVAL 4 DAY, 'uneven', 'Củ cong, kích cỡ không đều; độ ngọt và độ giòn như loại 1', 'conventional', 'active', 265, NOW() - INTERVAL 140 DAY),
(4,  1, 7,  26, 'Bắp cải Đà Lạt', 'bap-cai-da-lat-4', 'Bắp cải trái 1,5–2,5 kg, cuốn chặt.', 'kg', 8000, 2500, 50, CURDATE() - INTERVAL 2 DAY, 'standard', NULL, 'vietgap', 'active', 143, NOW() - INTERVAL 120 DAY),
(5,  2, 10, 26, 'Thanh long ruột trắng', 'thanh-long-ruot-trang-5', 'Thanh long ruột trắng loại 1, vỏ đỏ tươi, tai xanh.', 'kg', 18000, 5000, 50, CURDATE() - INTERVAL 2 DAY, 'standard', 'Trái 350–450 g', 'vietgap', 'active', 520, NOW() - INTERVAL 150 DAY),
(6,  2, 10, 26, 'Thanh long ruột đỏ', 'thanh-long-ruot-do-6', 'Thanh long ruột đỏ ngọt đậm, phù hợp bán lẻ và làm nước ép.', 'kg', 28000, 1500, 30, CURDATE() - INTERVAL 2 DAY, 'standard', NULL, 'globalgap', 'active', 301, NOW() - INTERVAL 150 DAY),
(7,  2, 10, 26, 'Thanh long ruột trắng loại 2', 'thanh-long-ruot-trang-loai-2-7', 'Thanh long loại 2 giá tốt cho làm nước ép, sinh tố, sấy.', 'kg', 11000, 2000, 100, CURDATE() - INTERVAL 2 DAY, 'uneven', 'Trái nhỏ dưới 300 g, vỏ có vết xước nhẹ; ruột không ảnh hưởng', 'vietgap', 'active', 177, NOW() - INTERVAL 100 DAY),
(8,  3, 10, 31, 'Xoài cát Hòa Lộc', 'xoai-cat-hoa-loc-8', 'Xoài cát Hòa Lộc chín cây, thơm, ngọt đậm.', 'kg', 55000, 800, 20, CURDATE() - INTERVAL 1 DAY, 'standard', 'Trái 400–600 g', 'vietgap', 'active', 389, NOW() - INTERVAL 140 DAY),
(9,  3, 11, 31, 'Bưởi da xanh', 'buoi-da-xanh-9', 'Bưởi da xanh ruột hồng, trái 1,2–2 kg.', 'kg', 45000, 1200, 20, CURDATE() - INTERVAL 5 DAY, 'standard', NULL, 'vietgap', 'active', 255, NOW() - INTERVAL 140 DAY),
(10, 3, 10, 31, 'Sầu riêng Ri6', 'sau-rieng-ri6-10', 'Sầu riêng Ri6 cơm vàng, hạt lép, cắt cuống trong ngày.', 'kg', 85000, 600, 10, CURDATE() - INTERVAL 3 DAY, 'standard', NULL, 'conventional', 'active', 467, NOW() - INTERVAL 90 DAY),
(11, 3, 11, 31, 'Cam sành', 'cam-sanh-11', 'Cam sành mọng nước, phù hợp vắt nước.', 'kg', 22000, 2000, 50, CURDATE() - INTERVAL 6 DAY, 'standard', NULL, 'conventional', 'active', 121, NOW() - INTERVAL 80 DAY),
(12, 4, 7,  8,  'Cải ngọt Mộc Châu', 'cai-ngot-moc-chau-12', 'Cải ngọt hữu cơ, thu hoạch buổi sáng, bó 0,5 kg.', 'kg', 14000, 900, 20, CURDATE() - INTERVAL 1 DAY, 'standard', NULL, 'organic', 'active', 96, NOW() - INTERVAL 110 DAY),
(13, 4, 8,  8,  'Su su Mộc Châu', 'su-su-moc-chau-13', 'Su su quả non, vỏ xanh, giòn.', 'kg', 9000, 1500, 50, CURDATE() - INTERVAL 2 DAY, 'standard', NULL, 'conventional', 'active', 74, NOW() - INTERVAL 110 DAY),
(14, 4, 13, 8,  'Ngô nếp Mộc Châu', 'ngo-nep-moc-chau-14', 'Ngô nếp bắp to, hạt dẻo, bán theo trái.', 'trai', 4500, 8000, 100, CURDATE() - INTERVAL 1 DAY, 'standard', NULL, 'conventional', 'active', 88, NOW() - INTERVAL 60 DAY),
(15, 5, 9,  1,  'Hành tây', 'hanh-tay-15', 'Hành tây củ 150–250 g, vỏ vàng, đóng bao lưới 25 kg.', 'kg', 16000, 4000, 100, CURDATE() - INTERVAL 10 DAY, 'standard', NULL, 'conventional', 'active', 230, NOW() - INTERVAL 170 DAY),
(16, 5, 9,  1,  'Khoai tây', 'khoai-tay-16', 'Khoai tây ruột vàng, củ 120–200 g, đóng bao 25 kg.', 'kg', 19000, 3500, 100, CURDATE() - INTERVAL 12 DAY, 'standard', NULL, 'conventional', 'active', 209, NOW() - INTERVAL 170 DAY),
(17, 5, 14, 22, 'Tỏi Lý Sơn', 'toi-ly-son-17', 'Tỏi Lý Sơn tép nhỏ, thơm cay, phơi khô.', 'kg', 120000, 300, 5, CURDATE() - INTERVAL 30 DAY, 'standard', NULL, 'conventional', 'active', 187, NOW() - INTERVAL 150 DAY),
(18, 5, 14, 1,  'Gừng tươi (bao 20 kg)', 'gung-tuoi-bao-20kg-18', 'Gừng trâu củ to, đóng bao 20 kg.', 'bao', 600000, 80, 2, CURDATE() - INTERVAL 15 DAY, 'standard', NULL, 'conventional', 'active', 64, NOW() - INTERVAL 130 DAY),
(19, 6, 12, 33, 'Gạo ST25', 'gao-st25-19', 'Gạo ST25 vụ mới, hạt dài, cơm dẻo thơm. Đóng bao 25 kg.', 'kg', 32000, 20000, 500, CURDATE() - INTERVAL 40 DAY, 'standard', NULL, 'conventional', 'active', 610, NOW() - INTERVAL 180 DAY),
(20, 6, 12, 33, 'Gạo thơm Jasmine', 'gao-thom-jasmine-20', 'Gạo thơm Jasmine cho bếp ăn công nghiệp, bán theo tấn.', 'tan', 18500000, 50, 1, CURDATE() - INTERVAL 40 DAY, 'standard', NULL, 'conventional', 'active', 133, NOW() - INTERVAL 180 DAY),
(21, 8, 7,  27, 'Rau muống hữu cơ', 'rau-muong-huu-co-21', 'Rau muống hữu cơ cắt trong ngày, bó 1 kg.', 'kg', 25000, 400, 10, CURDATE(), 'standard', NULL, 'organic', 'active', 176, NOW() - INTERVAL 100 DAY),
(22, 8, 8,  27, 'Cà chua bi hữu cơ', 'ca-chua-bi-huu-co-22', 'Cà chua bi đỏ, ngọt, đóng hộp 500 g.', 'kg', 45000, 300, 5, CURDATE() - INTERVAL 1 DAY, 'standard', NULL, 'organic', 'active', 142, NOW() - INTERVAL 100 DAY),
(23, 8, 15, 27, 'Nấm rơm', 'nam-rom-23', 'Nấm rơm búp, thu hái trong ngày.', 'kg', 70000, 150, 5, CURDATE(), 'standard', NULL, 'conventional', 'active', 97, NOW() - INTERVAL 90 DAY),
(24, 8, 8,  27, 'Dưa leo baby', 'dua-leo-baby-24', 'Dưa leo baby hữu cơ, trái 10–12 cm.', 'kg', 20000, 0, 10, CURDATE() - INTERVAL 7 DAY, 'standard', NULL, 'organic', 'active', 58, NOW() - INTERVAL 70 DAY),
(25, 1, 8,  26, 'Ớt chuông Đà Lạt', 'ot-chuong-da-lat-25', 'Ớt chuông 3 màu, tạm ngừng bán để chờ lứa mới.', 'kg', 38000, 500, 10, CURDATE() - INTERVAL 5 DAY, 'standard', NULL, 'vietgap', 'paused', 45, NOW() - INTERVAL 60 DAY),
(26, 5, 16, 24, 'Cà phê Robusta nhân xanh', 'ca-phe-robusta-nhan-xanh-26', 'Cà phê Robusta sàng 16, độ ẩm dưới 12,5%, bao 60 kg.', 'kg', 110000, 2000, 60, CURDATE() - INTERVAL 20 DAY, 'standard', NULL, 'conventional', 'active', 154, NOW() - INTERVAL 60 DAY),
(27, 5, 17, 24, 'Hạt tiêu đen', 'hat-tieu-den-27', 'Tiêu đen hạt chắc, dung trọng 550 g/l.', 'kg', 150000, 500, 10, CURDATE() - INTERVAL 25 DAY, 'standard', NULL, 'conventional', 'active', 81, NOW() - INTERVAL 60 DAY);

-- Ảnh mẫu (file SVG minh họa sẽ được thêm ở Giai đoạn 4; giao diện có ảnh thay thế khi thiếu file)
INSERT INTO product_images (product_id, image_path, is_primary, sort_order) VALUES
(1,  'assets/images/samples/tomato.svg',           1, 0),
(2,  'assets/images/samples/lettuce.svg',          1, 0),
(3,  'assets/images/samples/carrot.svg',           1, 0),
(4,  'assets/images/samples/cabbage.svg',          1, 0),
(5,  'assets/images/samples/dragon-fruit.svg',     1, 0),
(6,  'assets/images/samples/dragon-fruit-red.svg', 1, 0),
(7,  'assets/images/samples/dragon-fruit.svg',     1, 0),
(8,  'assets/images/samples/mango.svg',            1, 0),
(9,  'assets/images/samples/pomelo.svg',           1, 0),
(10, 'assets/images/samples/durian.svg',           1, 0),
(11, 'assets/images/samples/orange.svg',           1, 0),
(12, 'assets/images/samples/bok-choy.svg',         1, 0),
(13, 'assets/images/samples/chayote.svg',          1, 0),
(14, 'assets/images/samples/corn.svg',             1, 0),
(15, 'assets/images/samples/onion.svg',            1, 0),
(16, 'assets/images/samples/potato.svg',           1, 0),
(17, 'assets/images/samples/garlic.svg',           1, 0),
(18, 'assets/images/samples/ginger.svg',           1, 0),
(19, 'assets/images/samples/rice.svg',             1, 0),
(20, 'assets/images/samples/rice.svg',             1, 0),
(21, 'assets/images/samples/water-spinach.svg',    1, 0),
(22, 'assets/images/samples/cherry-tomato.svg',    1, 0),
(23, 'assets/images/samples/mushroom.svg',         1, 0),
(24, 'assets/images/samples/cucumber.svg',         1, 0),
(25, 'assets/images/samples/bell-pepper.svg',      1, 0),
(26, 'assets/images/samples/coffee.svg',           1, 0),
(27, 'assets/images/samples/pepper.svg',           1, 0);

-- Bậc giá (sản phẩm 1 đúng ví dụ trong đề bài: 1–99 kg 15.000 đ; 100–499 kg 13.500 đ; từ 500 kg 12.000 đ)
INSERT INTO bulk_prices (product_id, min_quantity, unit_price) VALUES
(1,  100,   13500), (1,  500,   12000),
(2,  50,    30000), (2,  200,   28000),
(3,  500,   8000),  (3,  1000,  7500),
(4,  500,   7200),
(5,  500,   16500), (5,  2000,  15000),
(6,  300,   26000),
(8,  100,   52000), (8,  300,   49000),
(9,  200,   42000),
(15, 1000,  14500),
(16, 1000,  17500),
(19, 2000,  30500), (19, 10000, 29000),
(20, 10,    17800000),
(21, 100,   23000),
(26, 600,   105000);

-- ---------------------------------------------------------------------
-- 5. Đợt dư thừa (đang diễn ra, sắp diễn ra, đã kết thúc)
-- ---------------------------------------------------------------------
INSERT INTO surplus_products (id, product_id, surplus_quantity, remaining_quantity, discount_price, start_at, end_at, reason, note, is_closed, closed_at, created_at) VALUES
(1, 1,  800,  770,  10500, NOW() - INTERVAL 2 DAY,  NOW() + INTERVAL 5 DAY,  'bumper_crop',     'Vào chính vụ, sản lượng vượt kế hoạch khoảng 20%. Hàng loại tiêu chuẩn, thu hoạch trong tuần.', 0, NULL, NOW() - INTERVAL 2 DAY),
(2, 5,  1500, 1500, 13000, NOW() - INTERVAL 1 DAY,  NOW() + INTERVAL 10 DAY, 'cancelled_order', 'Đối tác xuất khẩu hủy đơn; hàng loại 1 đã đóng thùng sẵn.', 0, NULL, NOW() - INTERVAL 1 DAY),
(3, 8,  200,  200,  45000, NOW() - INTERVAL 3 DAY,  NOW() + INTERVAL 3 DAY,  'over_plan',       'Cuối vụ, trái chín cây cần bán nhanh.', 0, NULL, NOW() - INTERVAL 3 DAY),
(4, 3,  1000, 1000, 6500,  NOW() + INTERVAL 2 DAY,  NOW() + INTERVAL 12 DAY, 'bumper_crop',     'Đợt cà rốt loại 2 giá tốt cho xưởng chế biến.', 0, NULL, NOW() - INTERVAL 6 HOUR),
(5, 12, 100,  0,    11000, NOW() - INTERVAL 15 DAY, NOW() - INTERVAL 5 DAY,  'over_plan',       'Đã bán hết.', 0, NULL, NOW() - INTERVAL 15 DAY);

-- ---------------------------------------------------------------------
-- 6. Nguồn cung mùa vụ
-- ---------------------------------------------------------------------
INSERT INTO seasonal_supplies (id, supplier_id, category_id, province_id, product_name, description, harvest_start, harvest_end,
  expected_yield, available_quantity, unit, expected_price, quality_grade, farming_standard, image, status, converted_product_id, created_at) VALUES
(1, 2, 10, 26, 'Thanh long ruột đỏ vụ nghịch', 'Thu hoạch nhờ chong đèn, trái 400–500 g.', CURDATE() + INTERVAL 25 DAY, CURDATE() + INTERVAL 55 DAY, 20000, 12000, 'kg', 24000, 'standard', 'globalgap', 'assets/images/samples/dragon-fruit-red.svg', 'open', NULL, NOW() - INTERVAL 5 DAY),
(2, 1, 8,  26, 'Cà chua beef vụ Tết', 'Lứa cà chua phục vụ nhu cầu cuối năm.', CURDATE() + INTERVAL 40 DAY, CURDATE() + INTERVAL 70 DAY, 30000, 15000, 'kg', 12500, 'standard', 'vietgap', 'assets/images/samples/tomato.svg', 'open', NULL, NOW() - INTERVAL 4 DAY),
(3, 6, 12, 33, 'Gạo ST25 vụ Đông Xuân', 'Lúa đang làm đòng, dự kiến năng suất 6 tấn/ha.', CURDATE() + INTERVAL 75 DAY, CURDATE() + INTERVAL 100 DAY, 200000, 120000, 'kg', 29500, 'standard', 'conventional', 'assets/images/samples/rice.svg', 'open', NULL, NOW() - INTERVAL 8 DAY),
(4, 4, 7,  8,  'Bắp cải Mộc Châu vụ Đông', 'Bắp cải trái 1,5–2 kg.', CURDATE() + INTERVAL 15 DAY, CURDATE() + INTERVAL 45 DAY, 15000, 8000, 'kg', 7500, 'standard', 'vietgap', 'assets/images/samples/cabbage.svg', 'open', NULL, NOW() - INTERVAL 6 DAY),
(5, 3, 10, 31, 'Xoài cát Chu', 'Gom từ 30 nhà vườn, trái 350–500 g.', CURDATE() + INTERVAL 20 DAY, CURDATE() + INTERVAL 50 DAY, 10000, 6000, 'kg', 30000, 'standard', 'vietgap', 'assets/images/samples/mango.svg', 'open', NULL, NOW() - INTERVAL 3 DAY),
(6, 8, 7,  27, 'Rau muống hữu cơ lứa mới', 'Mở rộng thêm 1 ha nhà lưới.', CURDATE() + INTERVAL 7 DAY, CURDATE() + INTERVAL 30 DAY, 3000, 2000, 'kg', 23000, 'standard', 'organic', 'assets/images/samples/water-spinach.svg', 'open', NULL, NOW() - INTERVAL 2 DAY),
(7, 1, 7,  26, 'Xà lách thủy canh lứa tháng trước', 'Đã thu hoạch và đăng bán.', CURDATE() - INTERVAL 35 DAY, CURDATE() - INTERVAL 20 DAY, 2000, 1500, 'kg', 30000, 'standard', 'vietgap', 'assets/images/samples/lettuce.svg', 'converted', 2, NOW() - INTERVAL 50 DAY);

-- ---------------------------------------------------------------------
-- 7. RFQ, lời mời, báo giá, thương lượng
--   RFQ1: đang mở, 2 dòng, 2 báo giá (một báo giá đã qua 3 vòng)
--   RFQ2: đã chốt đủ, báo giá BG000003 tạo đơn DH000010
--   RFQ3: hết hạn
--   RFQ4: đang mở, gửi mở theo danh mục, chấp nhận hàng loại 2
-- ---------------------------------------------------------------------
INSERT INTO rfqs (id, code, buyer_id, title, needed_by, delivery_province_id, delivery_address_line, expires_at, send_mode, note, status, closed_reason, closed_by, closed_at, source_seasonal_supply_id, created_at) VALUES
(1, 'RFQ000001', 1, 'Cà chua và rau ăn lá cho thực đơn tháng 12', CURDATE() + INTERVAL 14 DAY, 27, '45 Nguyễn Thị Minh Khai, phường Bến Thành', NOW() + INTERVAL 5 DAY, 'invited',
   'Giao 2 lần/tuần vào buổi sáng, hàng đóng thùng nhựa.', 'open', NULL, NULL, NULL, NULL, NOW() - INTERVAL 76 HOUR),
(2, 'RFQ000002', 2, 'Thanh long ruột trắng cho chương trình khuyến mãi', CURDATE() - INTERVAL 10 DAY, 1, 'Kho số 3, KCN Đài Tư, phường Long Biên', NOW() - INTERVAL 13 DAY, 'invited',
   'Cần đủ 1 tấn trong một lần giao.', 'completed', NULL, NULL, NOW() - INTERVAL 15 DAY, NULL, NOW() - INTERVAL 20 DAY),
(3, 'RFQ000003', 3, 'Gạo ST25 cho bếp ăn công nghiệp', CURDATE() - INTERVAL 14 DAY, 28, 'Lô B12, KCN Amata, phường Long Bình', NOW() - INTERVAL 16 DAY, 'invited',
   NULL, 'expired', NULL, NULL, NOW() - INTERVAL 16 DAY, NULL, NOW() - INTERVAL 30 DAY),
(4, 'RFQ000004', 3, 'Cà rốt và hành tây cho dây chuyền chế biến', CURDATE() + INTERVAL 10 DAY, 28, 'Lô B12, KCN Amata, phường Long Bình', NOW() + INTERVAL 6 DAY, 'open',
   'Chấp nhận hàng ngoại hình không đồng đều; ưu tiên giao trước 7 giờ sáng.', 'open', NULL, NULL, NULL, NULL, NOW() - INTERVAL 1 DAY);

INSERT INTO rfq_items (id, rfq_id, category_id, product_name, quantity, unit, target_price, required_quality, required_farming_standard, specification, fulfilled_quantity, sort_order) VALUES
(1, 1, 8,  'Cà chua',               500,  'kg', 13000, 'standard', 'any',     'Trái đỏ đều, 120–180 g/trái, chín khoảng 80%', 0,    1),
(2, 1, 7,  'Rau muống',             200,  'kg', 22000, 'any',      'any',     'Cắt trong ngày, bó 1 kg',                       0,    2),
(3, 2, 10, 'Thanh long ruột trắng', 1000, 'kg', 16000, 'standard', 'vietgap', 'Trái từ 350 g trở lên',                         1000, 1),
(4, 3, 12, 'Gạo ST25',              5000, 'kg', 28000, 'standard', 'any',     'Gạo vụ mới, đóng bao 25 kg',                    0,    1),
(5, 4, 9,  'Cà rốt',                2000, 'kg', 7500,  'any',      'any',     'Nhận hàng loại 2; không dập, không hư',         0,    1),
(6, 4, 9,  'Hành tây',              1500, 'kg', 14000, 'any',      'any',     NULL,                                            0,    2);

INSERT INTO rfq_suppliers (id, rfq_id, supplier_id, status, match_score, decline_reason, invited_at, responded_at) VALUES
(1, 1, 1, 'quoted',   86.50, NULL, NOW() - INTERVAL 76 HOUR, NOW() - INTERVAL 3 DAY),
(2, 1, 8, 'quoted',   91.00, NULL, NOW() - INTERVAL 76 HOUR, NOW() - INTERVAL 2 DAY),
(3, 1, 4, 'declined', 64.00, 'Không kịp giao vào TP. Hồ Chí Minh đúng ngày cần hàng', NOW() - INTERVAL 76 HOUR, NOW() - INTERVAL 53 HOUR),
(4, 1, 5, 'viewed',   52.50, NULL, NOW() - INTERVAL 76 HOUR, NULL),
(5, 2, 2, 'quoted',   95.00, NULL, NOW() - INTERVAL 20 DAY,  NOW() - INTERVAL 19 DAY),
(6, 2, 3, 'quoted',   71.00, NULL, NOW() - INTERVAL 20 DAY,  NOW() - INTERVAL 18 DAY),
(7, 3, 6, 'quoted',   88.00, NULL, NOW() - INTERVAL 30 DAY,  NOW() - INTERVAL 27 DAY),
(8, 4, 1, 'quoted',   78.00, NULL, NOW() - INTERVAL 1 DAY,   NOW() - INTERVAL 12 HOUR),
(9, 4, 5, 'invited',  74.00, NULL, NOW() - INTERVAL 1 DAY,   NULL);

INSERT INTO quotations (id, code, rfq_id, supplier_id, status, current_round, accepted_at, closed_at, created_at) VALUES
(1, 'BG000001', 1, 1, 'waiting_buyer', 3, NULL,                    NULL,                    NOW() - INTERVAL 3 DAY),
(2, 'BG000002', 1, 8, 'waiting_buyer', 1, NULL,                    NULL,                    NOW() - INTERVAL 2 DAY),
(3, 'BG000003', 2, 2, 'accepted',      3, NOW() - INTERVAL 15 DAY, NULL,                    NOW() - INTERVAL 19 DAY),
(4, 'BG000004', 2, 3, 'not_selected',  1, NULL,                    NOW() - INTERVAL 15 DAY, NOW() - INTERVAL 18 DAY),
(5, 'BG000005', 4, 1, 'waiting_buyer', 1, NULL,                    NULL,                    NOW() - INTERVAL 12 HOUR),
(6, 'BG000006', 3, 6, 'not_selected',  1, NULL,                    NOW() - INTERVAL 16 DAY, NOW() - INTERVAL 27 DAY);

INSERT INTO negotiation_histories (id, quotation_id, rfq_id, round_no, actor, action, delivery_date, message, created_by, created_at) VALUES
(1,  1, 1, 1,    'supplier', 'submit',  CURDATE() + INTERVAL 7 DAY,  'Cà chua beef VietGAP, có thể giao 2 lần mỗi tuần.', 2,  NOW() - INTERVAL 3 DAY),
(2,  1, 1, 2,    'buyer',    'counter', CURDATE() + INTERVAL 7 DAY,  'Bên mình lấy đều hàng tuần, anh giảm giúp 700 đ/kg nhé.', 11, NOW() - INTERVAL 2 DAY),
(3,  1, 1, 3,    'supplier', 'counter', CURDATE() + INTERVAL 6 DAY,  'Giá tốt nhất bên em chốt được là 13.000 đ/kg, giao sớm hơn 1 ngày.', 2, NOW() - INTERVAL 1 DAY),
(4,  2, 1, 1,    'supplier', 'submit',  CURDATE() + INTERVAL 3 DAY,  'Rau muống hữu cơ cắt trong ngày; cà chua lứa mới thu hoạch tuần này.', 9, NOW() - INTERVAL 2 DAY),
(5,  3, 2, 1,    'supplier', 'submit',  CURDATE() - INTERVAL 11 DAY, 'Thanh long loại 1, trái 350–450 g, đạt VietGAP.', 3, NOW() - INTERVAL 19 DAY),
(6,  3, 2, 2,    'buyer',    'counter', CURDATE() - INTERVAL 11 DAY, 'Chương trình khuyến mãi số lượng lớn, đề nghị 15.800 đ/kg.', 12, NOW() - INTERVAL 18 DAY),
(7,  3, 2, 3,    'supplier', 'agree',   CURDATE() - INTERVAL 11 DAY, 'Đồng ý mức 15.800 đ/kg.', 3, NOW() - INTERVAL 17 DAY),
(8,  3, 2, NULL, 'buyer',    'accept',  NULL,                        'Chốt báo giá, hệ thống tạo đơn DH000010.', 12, NOW() - INTERVAL 15 DAY),
(9,  4, 2, 1,    'supplier', 'submit',  CURDATE() - INTERVAL 11 DAY, 'Thanh long tuyển chọn từ các nhà vườn miền Tây.', 4, NOW() - INTERVAL 18 DAY),
(10, 5, 4, 1,    'supplier', 'submit',  CURDATE() + INTERVAL 5 DAY,  'Cà rốt loại 2: củ cong, kích cỡ không đều, chất lượng ăn như loại 1.', 2, NOW() - INTERVAL 12 HOUR),
(11, 6, 3, 1,    'supplier', 'submit',  CURDATE() - INTERVAL 15 DAY, 'Gạo ST25 vụ mới, đóng bao 25 kg.', 7, NOW() - INTERVAL 27 DAY);

INSERT INTO quotation_items (id, negotiation_id, rfq_id, rfq_item_id, product_id, unit_price, quantity) VALUES
(1,  1, 1,  1, 1,    13500, 300),
(2,  2, 1,  1, 1,    12800, 300),
(3,  3, 1,  1, 1,    13000, 300),
(4,  4, 1,  1, NULL, 14500, 200),
(5,  4, 1,  2, 21,   22000, 200),
(6,  5, 2,  3, 5,    16500, 1000),
(7,  6, 2,  3, 5,    15800, 1000),
(8,  7, 2,  3, 5,    15800, 1000),
(9,  9, 2,  3, NULL, 17000, 1000),
(10, 10, 4, 5, 3,    7200,  2000),
(11, 11, 3, 4, 19,   30500, 3000);

-- ---------------------------------------------------------------------
-- 8. Giỏ hàng
-- ---------------------------------------------------------------------
INSERT INTO carts (id, buyer_id) VALUES (1, 1), (2, 2), (3, 3), (4, 4);

INSERT INTO cart_items (cart_id, product_id, quantity, added_unit_price) VALUES
(1, 1,  120, 10500),
(1, 21, 30,  25000),
(4, 9,  20,  45000),
(4, 12, 25,  14000);

-- ---------------------------------------------------------------------
-- 9. Đơn hàng (18) – trải đều 5 tháng gần nhất để có dữ liệu thống kê
-- ---------------------------------------------------------------------
INSERT INTO orders (id, code, buyer_id, supplier_id, source, quotation_id, status, payment_method, payment_status,
  receiver_name, receiver_phone, delivery_province_id, delivery_address_line, total_amount, buyer_note,
  cancel_reason, cancelled_by, confirmed_at, shipped_at, completed_at, cancelled_at, created_at) VALUES
(1,  'DH000001', 1, 1, 'cart', NULL, 'completed', 'cod',           'paid', 'Trần Minh Khoa', '0901234501', 27, '45 Nguyễn Thị Minh Khai, phường Bến Thành', 4500000,  'Giao trước 7 giờ sáng', NULL, NULL,
  NOW() - INTERVAL 151 DAY, NOW() - INTERVAL 149 DAY, NOW() - INTERVAL 148 DAY, NULL, NOW() - INTERVAL 152 DAY),
(2,  'DH000002', 1, 1, 'cart', NULL, 'completed', 'cod',           'paid', 'Trần Minh Khoa', '0901234501', 27, '45 Nguyễn Thị Minh Khai, phường Bến Thành', 2025000,  NULL, NULL, NULL,
  NOW() - INTERVAL 132 DAY, NOW() - INTERVAL 131 DAY, NOW() - INTERVAL 130 DAY, NULL, NOW() - INTERVAL 133 DAY),
(3,  'DH000003', 2, 5, 'cart', NULL, 'completed', 'bank_transfer', 'paid', 'Phạm Đức Anh',   '0912345601', 1,  'Kho số 3, KCN Đài Tư, phường Long Biên',    32600000, NULL, NULL, NULL,
  NOW() - INTERVAL 124 DAY, NOW() - INTERVAL 122 DAY, NOW() - INTERVAL 120 DAY, NULL, NOW() - INTERVAL 125 DAY),
(4,  'DH000004', 3, 1, 'cart', NULL, 'completed', 'online',        'paid', 'Võ Thị Ngọc',    '0938123401', 28, 'Lô B12, KCN Amata, phường Long Bình',       11250000, 'Hàng loại 2 cũng được', NULL, NULL,
  NOW() - INTERVAL 99 DAY,  NOW() - INTERVAL 97 DAY,  NOW() - INTERVAL 95 DAY,  NULL, NOW() - INTERVAL 100 DAY),
(5,  'DH000005', 4, 8, 'cart', NULL, 'completed', 'cod',           'paid', 'Đặng Quốc Bảo',  '0905123401', 21, '102 Lê Duẩn, phường Hải Châu',              3400000,  NULL, NULL, NULL,
  NOW() - INTERVAL 74 DAY,  NOW() - INTERVAL 73 DAY,  NOW() - INTERVAL 72 DAY,  NULL, NOW() - INTERVAL 75 DAY),
(6,  'DH000006', 1, 3, 'cart', NULL, 'completed', 'online',        'paid', 'Trần Minh Khoa', '0901234501', 27, '45 Nguyễn Thị Minh Khai, phường Bến Thành', 4550000,  NULL, NULL, NULL,
  NOW() - INTERVAL 47 DAY,  NOW() - INTERVAL 45 DAY,  NOW() - INTERVAL 44 DAY,  NULL, NOW() - INTERVAL 48 DAY),
(7,  'DH000007', 3, 1, 'cart', NULL, 'completed', 'cod',           'paid', 'Võ Thị Ngọc',    '0938123401', 28, 'Lô B12, KCN Amata, phường Long Bình',       5760000,  NULL, NULL, NULL,
  NOW() - INTERVAL 39 DAY,  NOW() - INTERVAL 38 DAY,  NOW() - INTERVAL 37 DAY,  NULL, NOW() - INTERVAL 40 DAY),
(8,  'DH000008', 3, 6, 'cart', NULL, 'completed', 'bank_transfer', 'paid', 'Võ Thị Ngọc',    '0938123401', 28, 'Lô B12, KCN Amata, phường Long Bình',       61000000, 'Cần hóa đơn VAT', NULL, NULL,
  NOW() - INTERVAL 32 DAY,  NOW() - INTERVAL 30 DAY,  NOW() - INTERVAL 28 DAY,  NULL, NOW() - INTERVAL 33 DAY),
(9,  'DH000009', 4, 4, 'cart', NULL, 'completed', 'cod',           'paid', 'Đặng Quốc Bảo',  '0905123401', 21, '102 Lê Duẩn, phường Hải Châu',              2750000,  NULL, NULL, NULL,
  NOW() - INTERVAL 20 DAY,  NOW() - INTERVAL 19 DAY,  NOW() - INTERVAL 18 DAY,  NULL, NOW() - INTERVAL 21 DAY),
(10, 'DH000010', 2, 2, 'rfq',  3,    'completed', 'bank_transfer', 'paid', 'Phạm Đức Anh',   '0912345601', 1,  'Kho số 3, KCN Đài Tư, phường Long Biên',    15800000, 'Theo báo giá BG000003', NULL, NULL,
  NOW() - INTERVAL 15 DAY,  NOW() - INTERVAL 12 DAY,  NOW() - INTERVAL 10 DAY,  NULL, NOW() - INTERVAL 15 DAY),
(11, 'DH000011', 2, 4, 'cart', NULL, 'rejected',  'cod',           'cancelled', 'Phạm Đức Anh', '0912345601', 1, 'Kho số 3, KCN Đài Tư, phường Long Biên',  4500000,  NULL, 'Mưa lớn làm hỏng một phần vườn, không đủ hàng để giao', 5,
  NULL, NULL, NULL, NOW() - INTERVAL 8 DAY, NOW() - INTERVAL 9 DAY),
(12, 'DH000012', 4, 3, 'cart', NULL, 'cancelled', 'cod',           'cancelled', 'Đặng Quốc Bảo', '0905123401', 21, '102 Lê Duẩn, phường Hải Châu',           1320000,  NULL, 'Đặt nhầm số lượng', 14,
  NULL, NULL, NULL, NOW() - INTERVAL 143 HOUR, NOW() - INTERVAL 144 HOUR),
(13, 'DH000013', 2, 2, 'cart', NULL, 'preparing', 'cod',           'unpaid', 'Phạm Đức Anh', '0912345601', 1,  'Kho số 3, KCN Đài Tư, phường Long Biên',    7800000,  'Giao vào kho trước thứ Sáu', NULL, NULL,
  NOW() - INTERVAL 50 HOUR, NULL, NULL, NULL, NOW() - INTERVAL 74 HOUR),
(14, 'DH000014', 1, 8, 'cart', NULL, 'shipping',  'online',        'paid', 'Trần Minh Khoa', '0901234501', 27, '45 Nguyễn Thị Minh Khai, phường Bến Thành', 2600000,  NULL, NULL, NULL,
  NOW() - INTERVAL 70 HOUR, NOW() - INTERVAL 24 HOUR, NULL, NULL, NOW() - INTERVAL 72 HOUR),
(15, 'DH000015', 4, 1, 'cart', NULL, 'confirmed', 'bank_transfer', 'pending_verification', 'Đặng Quốc Bảo', '0905123401', 21, '102 Lê Duẩn, phường Hải Châu', 955000, NULL, NULL, NULL,
  NOW() - INTERVAL 26 HOUR, NULL, NULL, NULL, NOW() - INTERVAL 30 HOUR),
(16, 'DH000016', 3, 5, 'cart', NULL, 'pending',   'cod',           'unpaid', 'Võ Thị Ngọc',  '0938123401', 28, 'Lô B12, KCN Amata, phường Long Bình',       14500000, NULL, NULL, NULL,
  NULL, NULL, NULL, NULL, NOW() - INTERVAL 5 HOUR),
(17, 'DH000017', 1, 3, 'cart', NULL, 'pending',   'online',        'unpaid', 'Trần Minh Khoa', '0901234501', 27, '45 Nguyễn Thị Minh Khai, phường Bến Thành', 10560000, NULL, NULL, NULL,
  NULL, NULL, NULL, NULL, NOW() - INTERVAL 3 HOUR),
(18, 'DH000018', 2, 3, 'cart', NULL, 'cancelled', 'online',        'refunded', 'Phạm Đức Anh', '0912345601', 1,  'Kho số 3, KCN Đài Tư, phường Long Biên',    2250000,  NULL, 'Lô bưởi không đạt kích cỡ đã cam kết', 4,
  NOW() - INTERVAL 140 MINUTE, NULL, NULL, NOW() - INTERVAL 60 MINUTE, NOW() - INTERVAL 150 MINUTE);

INSERT INTO order_details (order_id, product_id, category_id, quotation_item_id, surplus_id, product_name, unit, quantity, unit_price, price_type, line_total, stock_deducted) VALUES
(1,  1,  8,  NULL, NULL, 'Cà chua beef Đà Lạt',   'kg',   200,  13500, 'bulk',      2700000,  1),
(1,  2,  7,  NULL, NULL, 'Xà lách thủy canh',     'kg',   60,   30000, 'bulk',      1800000,  1),
(2,  1,  8,  NULL, NULL, 'Cà chua beef Đà Lạt',   'kg',   150,  13500, 'bulk',      2025000,  1),
(3,  15, 9,  NULL, NULL, 'Hành tây',              'kg',   1200, 14500, 'bulk',      17400000, 1),
(3,  16, 9,  NULL, NULL, 'Khoai tây',             'kg',   800,  19000, 'base',      15200000, 1),
(4,  3,  9,  NULL, NULL, 'Cà rốt Đà Lạt loại 2',  'kg',   1500, 7500,  'bulk',      11250000, 1),
(5,  21, 7,  NULL, NULL, 'Rau muống hữu cơ',      'kg',   80,   25000, 'base',      2000000,  1),
(5,  23, 15, NULL, NULL, 'Nấm rơm',               'kg',   20,   70000, 'base',      1400000,  1),
(6,  8,  10, NULL, NULL, 'Xoài cát Hòa Lộc',      'kg',   50,   55000, 'base',      2750000,  1),
(6,  9,  11, NULL, NULL, 'Bưởi da xanh',          'kg',   40,   45000, 'base',      1800000,  1),
(7,  4,  7,  NULL, NULL, 'Bắp cải Đà Lạt',        'kg',   800,  7200,  'bulk',      5760000,  1),
(8,  19, 12, NULL, NULL, 'Gạo ST25',              'kg',   2000, 30500, 'bulk',      61000000, 1),
(9,  12, 7,  NULL, NULL, 'Cải ngọt Mộc Châu',     'kg',   100,  14000, 'base',      1400000,  1),
(9,  14, 13, NULL, NULL, 'Ngô nếp Mộc Châu',      'trai', 300,  4500,  'base',      1350000,  1),
(10, 5,  10, 8,    NULL, 'Thanh long ruột trắng', 'kg',   1000, 15800, 'quotation', 15800000, 1),
(11, 13, 8,  NULL, NULL, 'Su su Mộc Châu',        'kg',   500,  9000,  'base',      4500000,  0),
(12, 11, 11, NULL, NULL, 'Cam sành',              'kg',   60,   22000, 'base',      1320000,  0),
(13, 6,  10, NULL, NULL, 'Thanh long ruột đỏ',    'kg',   300,  26000, 'bulk',      7800000,  1),
(14, 22, 8,  NULL, NULL, 'Cà chua bi hữu cơ',     'kg',   30,   45000, 'base',      1350000,  1),
(14, 21, 7,  NULL, NULL, 'Rau muống hữu cơ',      'kg',   50,   25000, 'base',      1250000,  1),
(15, 2,  7,  NULL, NULL, 'Xà lách thủy canh',     'kg',   20,   32000, 'base',      640000,   1),
(15, 1,  8,  NULL, 1,    'Cà chua beef Đà Lạt',   'kg',   30,   10500, 'surplus',   315000,   1),
(16, 15, 9,  NULL, NULL, 'Hành tây',              'kg',   1000, 14500, 'bulk',      14500000, 0),
(17, 8,  10, NULL, 3,    'Xoài cát Hòa Lộc',      'kg',   200,  45000, 'surplus',   9000000,  0),
(17, 8,  10, NULL, NULL, 'Xoài cát Hòa Lộc',      'kg',   30,   52000, 'bulk',      1560000,  0),
(18, 9,  11, NULL, NULL, 'Bưởi da xanh',          'kg',   50,   45000, 'base',      2250000,  0);

-- Dòng thời gian trạng thái, suy ra từ các mốc thời gian của đơn
INSERT INTO order_status_histories (order_id, from_status, to_status, changed_by, note, created_at)
SELECT o.id, NULL, 'pending', b.user_id, 'Đặt hàng từ giỏ', o.created_at
FROM orders o JOIN buyers b ON b.id = o.buyer_id
WHERE o.source = 'cart';

INSERT INTO order_status_histories (order_id, from_status, to_status, changed_by, note, created_at)
SELECT o.id, NULL, 'confirmed', b.user_id, CONCAT('Tạo từ báo giá ', q.code, ' đã được chấp nhận'), o.created_at
FROM orders o JOIN buyers b ON b.id = o.buyer_id JOIN quotations q ON q.id = o.quotation_id
WHERE o.source = 'rfq';

INSERT INTO order_status_histories (order_id, from_status, to_status, changed_by, note, created_at)
SELECT o.id, 'pending', 'confirmed', s.user_id, 'Nhà cung cấp xác nhận, đã trừ tồn kho', o.confirmed_at
FROM orders o JOIN suppliers s ON s.id = o.supplier_id
WHERE o.source = 'cart' AND o.confirmed_at IS NOT NULL;

INSERT INTO order_status_histories (order_id, from_status, to_status, changed_by, note, created_at)
SELECT o.id, 'confirmed', 'preparing', s.user_id, 'Bắt đầu chuẩn bị hàng', o.confirmed_at + INTERVAL 2 HOUR
FROM orders o JOIN suppliers s ON s.id = o.supplier_id
WHERE o.status IN ('preparing', 'shipping', 'completed');

INSERT INTO order_status_histories (order_id, from_status, to_status, changed_by, note, created_at)
SELECT o.id, 'preparing', 'shipping', s.user_id, 'Bắt đầu giao hàng', o.shipped_at
FROM orders o JOIN suppliers s ON s.id = o.supplier_id
WHERE o.shipped_at IS NOT NULL;

INSERT INTO order_status_histories (order_id, from_status, to_status, changed_by, note, created_at)
SELECT o.id, 'shipping', 'completed', s.user_id,
       CASE WHEN o.payment_method = 'cod' THEN 'Giao xong, đã thu tiền COD' ELSE 'Giao xong' END, o.completed_at
FROM orders o JOIN suppliers s ON s.id = o.supplier_id
WHERE o.completed_at IS NOT NULL;

INSERT INTO order_status_histories (order_id, from_status, to_status, changed_by, note, created_at)
SELECT o.id, 'pending', o.status, o.cancelled_by, o.cancel_reason, o.cancelled_at
FROM orders o
WHERE o.status IN ('rejected', 'cancelled') AND o.confirmed_at IS NULL;

-- Giữ chỗ (BR08): cộng số lượng của các đơn Chờ xác nhận vào cột reserved_quantity,
-- đúng như code PHP làm khi Buyer đặt hàng
UPDATE products p
JOIN (SELECT d.product_id, SUM(d.quantity) AS q
      FROM order_details d JOIN orders o ON o.id = d.order_id
      WHERE o.status = 'pending' AND d.product_id IS NOT NULL
      GROUP BY d.product_id) r ON r.product_id = p.id
SET p.reserved_quantity = r.q;

UPDATE surplus_products s
JOIN (SELECT d.surplus_id, SUM(d.quantity) AS q
      FROM order_details d JOIN orders o ON o.id = d.order_id
      WHERE o.status = 'pending' AND d.surplus_id IS NOT NULL
      GROUP BY d.surplus_id) r ON r.surplus_id = s.id
SET s.reserved_quantity = r.q;

-- Đơn DH000018: đã xác nhận, đã thanh toán, đang chuẩn bị thì Supplier hủy -> hoàn kho, hoàn tiền, hủy hóa đơn
INSERT INTO order_status_histories (order_id, from_status, to_status, changed_by, note, created_at) VALUES
(18, 'confirmed', 'preparing', 4, 'Bắt đầu chuẩn bị hàng', NOW() - INTERVAL 120 MINUTE),
(18, 'preparing', 'cancelled', 4, 'Lô bưởi không đạt kích cỡ đã cam kết; đã hoàn kho và hoàn tiền (mô phỏng)', NOW() - INTERVAL 60 MINUTE);

-- ---------------------------------------------------------------------
-- 10. Thanh toán và hóa đơn
-- ---------------------------------------------------------------------
INSERT INTO payments (id, order_id, method, amount, status, transaction_code, bank_reference, paid_at, verified_by, verified_at, note, created_at) VALUES
(1,  1,  'cod',           4500000,  'paid',      NULL,          NULL,     NOW() - INTERVAL 148 DAY, 2,    NOW() - INTERVAL 148 DAY, 'Thu tiền khi giao', NOW() - INTERVAL 152 DAY),
(2,  2,  'cod',           2025000,  'paid',      NULL,          NULL,     NOW() - INTERVAL 130 DAY, 2,    NOW() - INTERVAL 130 DAY, 'Thu tiền khi giao', NOW() - INTERVAL 133 DAY),
(3,  3,  'bank_transfer', 32600000, 'paid',      NULL,          'FT0003', NOW() - INTERVAL 123 DAY, 6,    NOW() - INTERVAL 123 DAY, NULL, NOW() - INTERVAL 124 DAY),
(4,  4,  'online',        11250000, 'paid',      'VSP0004A1B2', NULL,     NOW() - INTERVAL 99 DAY,  NULL, NULL,                     NULL, NOW() - INTERVAL 99 DAY),
(5,  5,  'cod',           3400000,  'paid',      NULL,          NULL,     NOW() - INTERVAL 72 DAY,  9,    NOW() - INTERVAL 72 DAY,  'Thu tiền khi giao', NOW() - INTERVAL 75 DAY),
(6,  6,  'online',        4550000,  'failed',    'VSP0006F9C1', NULL,     NULL,                     NULL, NULL,                     'Chọn Thất bại trên cổng thanh toán mô phỏng', NOW() - INTERVAL 47 DAY),
(7,  6,  'online',        4550000,  'paid',      'VSP0006A7D3', NULL,     NOW() - INTERVAL 47 DAY + INTERVAL 10 MINUTE, NULL, NULL, 'Thanh toán lại thành công', NOW() - INTERVAL 47 DAY + INTERVAL 9 MINUTE),
(8,  7,  'cod',           5760000,  'paid',      NULL,          NULL,     NOW() - INTERVAL 37 DAY,  2,    NOW() - INTERVAL 37 DAY,  'Thu tiền khi giao', NOW() - INTERVAL 40 DAY),
(9,  8,  'bank_transfer', 61000000, 'paid',      NULL,          'FT0008', NOW() - INTERVAL 31 DAY,  7,    NOW() - INTERVAL 31 DAY,  NULL, NOW() - INTERVAL 32 DAY),
(10, 9,  'cod',           2750000,  'paid',      NULL,          NULL,     NOW() - INTERVAL 18 DAY,  5,    NOW() - INTERVAL 18 DAY,  'Thu tiền khi giao', NOW() - INTERVAL 21 DAY),
(11, 10, 'bank_transfer', 15800000, 'paid',      NULL,          'FT0010', NOW() - INTERVAL 14 DAY,  3,    NOW() - INTERVAL 14 DAY,  NULL, NOW() - INTERVAL 15 DAY),
(12, 11, 'cod',           4500000,  'cancelled', NULL,          NULL,     NULL,                     NULL, NULL,                     'Đơn bị từ chối', NOW() - INTERVAL 9 DAY),
(13, 12, 'cod',           1320000,  'cancelled', NULL,          NULL,     NULL,                     NULL, NULL,                     'Đơn bị hủy', NOW() - INTERVAL 144 HOUR),
(14, 13, 'cod',           7800000,  'unpaid',    NULL,          NULL,     NULL,                     NULL, NULL,                     NULL, NOW() - INTERVAL 74 HOUR),
(15, 14, 'online',        2600000,  'paid',      'VSP0014B5E8', NULL,     NOW() - INTERVAL 69 HOUR, NULL, NULL,                     NULL, NOW() - INTERVAL 69 HOUR),
(16, 15, 'bank_transfer', 955000,   'pending_verification', NULL, 'FT0015', NULL,               NULL, NULL,                     'Buyer báo đã chuyển khoản', NOW() - INTERVAL 26 HOUR),
(17, 16, 'cod',           14500000, 'unpaid',    NULL,          NULL,     NULL,                     NULL, NULL,                     NULL, NOW() - INTERVAL 5 HOUR),
(18, 17, 'online',        10560000, 'unpaid',    NULL,          NULL,     NULL,                     NULL, NULL,                     NULL, NOW() - INTERVAL 3 HOUR),
(19, 18, 'online',        2250000,  'refunded',  'VSP0018C3D4', NULL,     NOW() - INTERVAL 130 MINUTE, NULL, NULL,                  'Hoàn tiền mô phỏng vì Supplier hủy đơn', NOW() - INTERVAL 131 MINUTE);

-- Hóa đơn tạo đúng lúc một lần thanh toán thành công (kể cả lần sau đó được hoàn tiền);
-- số hóa đơn đánh theo id sau khi chèn, giống cách code PHP sẽ làm
INSERT INTO invoices (invoice_no, order_id, payment_id, amount, seller_name, seller_tax_code, seller_address, buyer_name, buyer_tax_code, buyer_address, issued_at)
SELECT CONCAT('TMP-', p.id), o.id, p.id, p.amount,
       s.business_name, s.tax_code, CONCAT(s.address_line, ', ', sp.name),
       b.business_name, b.tax_code, CONCAT(b.address_line, ', ', bp.name),
       p.paid_at
FROM payments p
JOIN orders o     ON o.id = p.order_id
JOIN suppliers s  ON s.id = o.supplier_id
JOIN provinces sp ON sp.id = s.province_id
JOIN buyers b     ON b.id = o.buyer_id
JOIN provinces bp ON bp.id = b.province_id
WHERE p.status IN ('paid', 'refunded') AND p.paid_at IS NOT NULL
ORDER BY p.paid_at;

UPDATE invoices SET invoice_no = CONCAT('HD-', DATE_FORMAT(issued_at, '%Y%m'), '-', LPAD(id, 5, '0'));

-- Đơn đã thanh toán bị hủy: hóa đơn chuyển sang Đã hủy (BR30)
UPDATE invoices i JOIN orders o ON o.id = i.order_id
SET i.status = 'voided', i.voided_at = o.cancelled_at
WHERE o.status = 'cancelled';

-- ---------------------------------------------------------------------
-- 11. Đánh giá (đánh giá số 2 bị Admin ẩn nên không tính điểm)
-- ---------------------------------------------------------------------
INSERT INTO reviews (order_id, rating, comment, is_hidden, hidden_reason, created_at) VALUES
(1,  5, 'Cà chua tươi, đóng thùng cẩn thận, giao đúng hẹn.', 0, NULL, NOW() - INTERVAL 147 DAY),
(2,  1, 'Giao thiếu 5 kg mà gọi không ai nghe, làm ăn kiểu ***', 1, 'Ngôn từ không phù hợp', NOW() - INTERVAL 129 DAY),
(3,  4, 'Hàng đúng mô tả, vài bao khoai tây hơi nhỏ.', 0, NULL, NOW() - INTERVAL 119 DAY),
(4,  5, 'Cà rốt loại 2 rất hợp cho dây chuyền chế biến, giá tốt.', 0, NULL, NOW() - INTERVAL 94 DAY),
(5,  4, 'Rau tươi, nấm hơi nhỏ nhưng chấp nhận được.', 0, NULL, NOW() - INTERVAL 71 DAY),
(6,  3, 'Xoài ngon nhưng giao trễ 1 ngày.', 0, NULL, NOW() - INTERVAL 43 DAY),
(7,  4, 'Bắp cải chắc, đều trái.', 0, NULL, NOW() - INTERVAL 36 DAY),
(8,  5, 'Gạo thơm, đóng bao chắc chắn, chứng từ đầy đủ.', 0, NULL, NOW() - INTERVAL 27 DAY),
(10, 5, 'Thương lượng nhanh, giao đủ 1 tấn đúng ngày khuyến mãi.', 0, NULL, NOW() - INTERVAL 9 DAY);

-- Điểm trung bình lưu sẵn trong suppliers, chỉ tính đánh giá đang hiển thị (BR32)
UPDATE suppliers s
SET s.rating_count = (
      SELECT COUNT(*) FROM reviews r JOIN orders o ON o.id = r.order_id
      WHERE o.supplier_id = s.id AND r.is_hidden = 0),
    s.rating_avg = COALESCE((
      SELECT ROUND(AVG(r.rating), 1) FROM reviews r JOIN orders o ON o.id = r.order_id
      WHERE o.supplier_id = s.id AND r.is_hidden = 0), 0);

-- ---------------------------------------------------------------------
-- 12. Bình luận, yêu thích, tin nhắn, thông báo
-- ---------------------------------------------------------------------
INSERT INTO comments (id, product_id, user_id, parent_id, content, is_hidden, created_at) VALUES
(1, 1, 11, NULL, 'Cà chua này giao vào TP. Hồ Chí Minh mất mấy ngày ạ?', 0, NOW() - INTERVAL 10 DAY),
(2, 1, 2,  1,    'Dạ 2 ngày kể từ khi xác nhận đơn, xe lạnh giao tận nơi ạ.', 0, NOW() - INTERVAL 10 DAY + INTERVAL 2 HOUR),
(3, 5, 13, NULL, 'Trang trại có xuất hóa đơn VAT không ạ?', 0, NOW() - INTERVAL 8 DAY),
(4, 5, 3,  3,    'Có ạ, trang trại xuất hóa đơn đầy đủ.', 0, NOW() - INTERVAL 8 DAY + INTERVAL 1 HOUR),
(5, 8, 15, NULL, 'Liên hệ Zalo 09xx xxx xxx để mua giá rẻ hơn', 1, NOW() - INTERVAL 40 DAY),
(6, 3, 12, NULL, 'Cà rốt loại 2 có bị dập không ạ?', 0, NOW() - INTERVAL 5 DAY),
(7, 3, 2,  6,    'Không dập anh ạ, chỉ cong và không đều kích cỡ.', 0, NOW() - INTERVAL 5 DAY + INTERVAL 3 HOUR);

INSERT INTO favorites (buyer_id, product_id, supplier_id, created_at) VALUES
(1, 1,    NULL, NOW() - INTERVAL 60 DAY),
(1, 21,   NULL, NOW() - INTERVAL 30 DAY),
(1, NULL, 8,    NOW() - INTERVAL 30 DAY),
(2, NULL, 2,    NOW() - INTERVAL 14 DAY),
(3, 3,    NULL, NOW() - INTERVAL 90 DAY);

INSERT INTO messages (sender_id, receiver_id, content, is_read, read_at, created_at) VALUES
(11, 2,  'Chào anh, bên em cần cà chua đều hàng tuần khoảng 300 kg, anh có giữ giá ổn định cả tháng được không?', 1, NOW() - INTERVAL 4 DAY + INTERVAL 30 MINUTE, NOW() - INTERVAL 4 DAY),
(2,  11, 'Chào chị, bên anh giữ giá trong tháng được. Chị gửi yêu cầu báo giá để anh báo giá chính thức nhé.', 1, NOW() - INTERVAL 4 DAY + INTERVAL 2 HOUR, NOW() - INTERVAL 4 DAY + INTERVAL 1 HOUR),
(11, 2,  'Em đã gửi RFQ000001 rồi ạ.', 1, NOW() - INTERVAL 75 HOUR, NOW() - INTERVAL 76 HOUR),
(14, 5,  'Chào anh, đơn DH000009 bên em nhận đủ rồi, cải ngọt rất tươi. Tuần sau em đặt tiếp được không ạ?', 1, NOW() - INTERVAL 17 DAY + INTERVAL 1 HOUR, NOW() - INTERVAL 17 DAY),
(5,  14, 'Dạ được chị, tuần sau vườn thu hoạch lứa mới, chị đặt trên sàn như lần trước là bên em xác nhận ngay.', 1, NOW() - INTERVAL 17 DAY + INTERVAL 3 HOUR, NOW() - INTERVAL 17 DAY + INTERVAL 2 HOUR),
(12, 3,  'Chào anh, lô thanh long theo báo giá BG000003 bên em nhận đủ 1 tấn, cảm ơn anh giao đúng hẹn.', 1, NOW() - INTERVAL 9 DAY + INTERVAL 1 HOUR, NOW() - INTERVAL 9 DAY),
(3,  12, 'Cảm ơn chị. Tháng sau vào vụ chính, chị cần số lượng lớn hơn thì gửi RFQ sớm để bên em giữ hàng nhé.', 0, NULL, NOW() - INTERVAL 8 DAY),
(11, 9,  'Chào chị, đơn DH000014 hôm nay giao khoảng mấy giờ ạ? Bếp em nhận hàng trước 10 giờ.', 1, NOW() - INTERVAL 20 HOUR, NOW() - INTERVAL 21 HOUR),
(9,  11, 'Xe đã xuất phát lúc 6 giờ, khoảng 8 giờ 30 tới bếp anh ạ.', 0, NULL, NOW() - INTERVAL 20 HOUR + INTERVAL 10 MINUTE),
(13, 6,  'Anh ơi đơn hành tây DH000016 khi nào xác nhận được ạ?', 0, NULL, NOW() - INTERVAL 2 HOUR);

INSERT INTO notifications (user_id, type, title, content, link, is_read, read_at, created_at) VALUES
(1,  'supplier_pending',  'Nhà cung cấp mới chờ duyệt',      'Hợp tác xã Cà phê Krông Pắc vừa đăng ký và đang chờ duyệt.', 'admin/suppliers.php?status=pending', 0, NULL, NOW() - INTERVAL 2 DAY),
(6,  'order_new',         'Đơn hàng mới DH000016',          'Công ty TNHH Chế biến Thực phẩm An Phát đặt 1.000 kg hành tây.', 'supplier/orders.php?id=16', 0, NULL, NOW() - INTERVAL 5 HOUR),
(4,  'order_new',         'Đơn hàng mới DH000017',          'Nhà hàng Bếp Việt đặt 230 kg xoài cát Hòa Lộc, trong đó 200 kg hưởng giá dư thừa.', 'supplier/orders.php?id=17', 0, NULL, NOW() - INTERVAL 3 HOUR),
(11, 'quotation_new',     'Báo giá mới cho RFQ000001',      'Trang trại Rau hữu cơ Củ Chi đã gửi báo giá BG000002.', 'buyer/rfqs.php?id=1', 1, NOW() - INTERVAL 40 HOUR, NOW() - INTERVAL 2 DAY),
(11, 'negotiation_reply', 'Có đề nghị mới cho BG000001',    'Hợp tác xã Rau sạch Đơn Dương đề nghị 13.000 đ/kg cho 300 kg cà chua.', 'buyer/quotations.php?id=1', 0, NULL, NOW() - INTERVAL 1 DAY),
(11, 'order_status',      'Đơn DH000014 đang được giao',    'Trang trại Rau hữu cơ Củ Chi đã chuyển đơn sang Đang giao.', 'buyer/orders.php?id=14', 0, NULL, NOW() - INTERVAL 24 HOUR),
(13, 'quotation_new',     'Báo giá mới cho RFQ000004',      'Hợp tác xã Rau sạch Đơn Dương đã gửi báo giá BG000005.', 'buyer/rfqs.php?id=4', 0, NULL, NOW() - INTERVAL 12 HOUR),
(6,  'rfq_invited',       'Bạn được mời báo giá RFQ000004', 'Công ty TNHH Chế biến Thực phẩm An Phát cần 1.500 kg hành tây.', 'supplier/rfqs.php?id=4', 0, NULL, NOW() - INTERVAL 1 DAY),
(14, 'order_completed',   'Đơn DH000009 đã hoàn thành',     'Hãy đánh giá Nông trại Mộc Châu Xanh để giúp các doanh nghiệp khác.', 'buyer/orders.php?id=9', 0, NULL, NOW() - INTERVAL 18 DAY),
(2,  'payment_pending',   'Buyer báo đã chuyển khoản',      'Cửa hàng Thực phẩm sạch Nhà Mình báo đã chuyển 955.000 đ cho đơn DH000015, mã FT0015.', 'supplier/orders.php?id=15', 0, NULL, NOW() - INTERVAL 20 HOUR),
(12, 'order_cancelled',   'Đơn DH000018 đã bị hủy',         'Vựa trái cây Cái Bè hủy đơn vì lô bưởi không đạt kích cỡ; 2.250.000 đ đã được hoàn (mô phỏng).', 'buyer/orders.php?id=18', 0, NULL, NOW() - INTERVAL 60 MINUTE),
(3,  'review_new',        'Có đánh giá mới 5 sao',          'Siêu thị Xanh Mart đã đánh giá đơn DH000010.', 'supplier/reviews.php', 1, NOW() - INTERVAL 8 DAY, NOW() - INTERVAL 9 DAY);

-- ---------------------------------------------------------------------
-- 13. Nhật ký hoạt động
-- ---------------------------------------------------------------------
INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address, created_at) VALUES
(1,  'supplier.approve', 'supplier', 1,  'Duyệt Hợp tác xã Rau sạch Đơn Dương',              '127.0.0.1', NOW() - INTERVAL 209 DAY),
(1,  'supplier.approve', 'supplier', 8,  'Duyệt Trang trại Rau hữu cơ Củ Chi',               '127.0.0.1', NOW() - INTERVAL 184 DAY),
(1,  'review.hide',      'review',   2,  'Ẩn đánh giá có ngôn từ không phù hợp',             '127.0.0.1', NOW() - INTERVAL 128 DAY),
(1,  'comment.hide',     'comment',  5,  'Ẩn bình luận quảng cáo',                           '127.0.0.1', NOW() - INTERVAL 39 DAY),
(1,  'user.lock',        'user',     15, 'Khóa tài khoản phoco@vuaso.vn',                     '127.0.0.1', NOW() - INTERVAL 30 DAY),
(1,  'supplier.reject',  'supplier', 9,  'Từ chối Hộ kinh doanh Nông sản Hải Dương: thiếu giấy tờ', '127.0.0.1', NOW() - INTERVAL 10 DAY),
(5,  'order.reject',     'order',    11, 'Từ chối đơn DH000011',                             '127.0.0.1', NOW() - INTERVAL 8 DAY),
(11, 'auth.login',       NULL,       NULL, 'Đăng nhập thành công',                           '127.0.0.1', NOW() - INTERVAL 1 HOUR);

-- Hết file seed.sql
