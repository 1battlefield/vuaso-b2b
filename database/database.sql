-- =====================================================================
--  VựaSố – Sàn nông sản B2B
--  File: database/database.sql  (Giai đoạn 2 – Lược đồ cơ sở dữ liệu)
--
--  32 bảng, InnoDB, utf8mb4_unicode_ci.
--  Yêu cầu máy chủ database thực thi ràng buộc CHECK:
--    - MariaDB 10.4 trở lên (XAMPP 7.4 và 8.x dùng MariaDB 10.4)
--    - MySQL 8.0.16 trở lên
--  KHÔNG hỗ trợ MySQL 5.7 và MySQL 8.0 trước 8.0.16: các bản này đọc CHECK
--  nhưng bỏ qua, nên dữ liệu sai (tồn kho âm, đơn RFQ thiếu báo giá...) sẽ
--  không bị chặn. Câu SELECT kiểm tra phiên bản ngay dưới dừng việc import
--  trên các máy chủ đó. Đã chạy thử trên MariaDB 10.11 và MySQL 8.0.46.
--
--  CÁCH DÙNG (3 file, đúng thứ tự)
--    1. Tạo database trống (utf8mb4_unicode_ci):
--         - XAMPP: phpMyAdmin > New > tên "agri_b2b"
--         - Hosting: tạo trong bảng điều khiển (tên thường có tiền tố,
--           ví dụ if0_12345678_agri_b2b)
--    2. Chọn database vừa tạo > Import > file này.
--    3. Import database/init.sql: dữ liệu khởi tạo bắt buộc (vai trò, 34 tỉnh,
--       danh mục, nội dung trang chủ, tài khoản admin).
--    4. (Tùy chọn) Import database/seed.sql: dữ liệu demo.
--
--  File cố ý KHÔNG có CREATE DATABASE / USE, không dùng trigger,
--  stored procedure, event hay view, vì nhiều hosting dùng chung
--  không cấp các quyền đó. Toàn bộ nghiệp vụ nằm trong PHP.
--  Import lại file này sẽ XÓA và tạo lại toàn bộ bảng.
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- Kiểm tra phiên bản trước khi tạo bảng. Bảng information_schema.CHECK_CONSTRAINTS chỉ có
-- trên máy chủ thực thi CHECK (MySQL 8.0.16+, MariaDB 10.2.22+). Nếu import dừng ở câu này
-- với lỗi #1109 "Unknown table 'CHECK_CONSTRAINTS'", hãy dùng MySQL 8.0.16+ hoặc MariaDB 10.4+.
SELECT 'Can MySQL 8.0.16+ hoac MariaDB 10.4+' AS yeu_cau_phien_ban, COUNT(*) AS so_rang_buoc_check
FROM information_schema.CHECK_CONSTRAINTS;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS site_contents;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS messages;
DROP TABLE IF EXISTS favorites;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS comments;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS invoices;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS order_status_histories;
DROP TABLE IF EXISTS order_details;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS cart_items;
DROP TABLE IF EXISTS carts;
DROP TABLE IF EXISTS quotation_items;
DROP TABLE IF EXISTS negotiation_histories;
DROP TABLE IF EXISTS quotations;
DROP TABLE IF EXISTS rfq_suppliers;
DROP TABLE IF EXISTS rfq_items;
DROP TABLE IF EXISTS rfqs;
DROP TABLE IF EXISTS seasonal_supplies;
DROP TABLE IF EXISTS surplus_products;
DROP TABLE IF EXISTS bulk_prices;
DROP TABLE IF EXISTS product_images;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS buyer_addresses;
DROP TABLE IF EXISTS buyers;
DROP TABLE IF EXISTS suppliers;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS provinces;
DROP TABLE IF EXISTS roles;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- NHÓM 1. TÀI KHOẢN VÀ ĐỊA LÝ
-- =====================================================================

CREATE TABLE roles (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  code        VARCHAR(20)  NOT NULL COMMENT 'Mã vai trò dùng trong code: admin, supplier, buyer',
  name        VARCHAR(50)  NOT NULL COMMENT 'Tên vai trò hiển thị',
  PRIMARY KEY (id),
  UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Vai trò người dùng (3 dòng cố định)';

CREATE TABLE provinces (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  name        VARCHAR(100) NOT NULL COMMENT 'Tên tỉnh/thành theo sắp xếp hành chính 2025',
  type        ENUM('province','city') NOT NULL DEFAULT 'province' COMMENT 'province: tỉnh; city: thành phố trực thuộc trung ương',
  region      ENUM('north','central','south') NOT NULL COMMENT 'Miền Bắc / Trung / Nam, dùng để lọc và chấm điểm khu vực',
  sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Thứ tự hiển thị',
  PRIMARY KEY (id),
  UNIQUE KEY uq_provinces_name (name),
  KEY idx_provinces_region (region)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Danh mục 34 tỉnh/thành';

CREATE TABLE users (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  role_id             INT UNSIGNED NOT NULL COMMENT 'FK roles: vai trò của tài khoản',
  email               VARCHAR(191) NOT NULL COMMENT 'Email đăng nhập, duy nhất',
  password_hash       VARCHAR(255) NOT NULL COMMENT 'Mật khẩu đã băm bằng password_hash()',
  full_name           VARCHAR(100) NOT NULL COMMENT 'Họ tên người dùng',
  phone               VARCHAR(20)  NULL COMMENT 'Số điện thoại',
  avatar              VARCHAR(255) NULL COMMENT 'Đường dẫn ảnh đại diện (thư mục uploads)',
  status              ENUM('active','locked') NOT NULL DEFAULT 'active' COMMENT 'active: hoạt động; locked: bị Admin khóa',
  lock_reason         VARCHAR(255) NULL COMMENT 'Lý do khóa tài khoản',
  failed_login_count  TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Số lần đăng nhập sai trong 15 phút gần nhất, tính trên mọi địa chỉ IP',
  login_locked_until  DATETIME NULL COMMENT 'Khóa cả tài khoản đến thời điểm này (sau 20 lần sai trong 15 phút từ mọi IP); chặn theo IP đọc từ activity_logs',
  last_login_at       DATETIME NULL COMMENT 'Lần đăng nhập gần nhất',
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role_status (role_id, status),
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Tài khoản đăng nhập của cả 3 vai trò';

CREATE TABLE suppliers (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  user_id              INT UNSIGNED NOT NULL COMMENT 'FK users (1-1): tài khoản của nhà cung cấp',
  supplier_type        ENUM('producer','distributor') NOT NULL DEFAULT 'producer' COMMENT 'producer: nhà sản xuất; distributor: nhà phân phối',
  business_name        VARCHAR(150) NOT NULL COMMENT 'Tên trang trại / hợp tác xã / doanh nghiệp',
  slug                 VARCHAR(170) NOT NULL COMMENT 'Chuỗi URL của trang hồ sơ',
  tax_code             VARCHAR(20)  NULL COMMENT 'Mã số thuế (nếu có)',
  province_id          INT UNSIGNED NOT NULL COMMENT 'FK provinces: tỉnh/thành của trang trại',
  address_line         VARCHAR(255) NOT NULL COMMENT 'Địa chỉ chi tiết: số nhà, đường/thôn, xã/phường (tỉnh lưu ở province_id)',
  farm_area            DECIMAL(10,2) NULL COMMENT 'Diện tích canh tác (ha)',
  description          TEXT NULL COMMENT 'Giới thiệu',
  logo                 VARCHAR(255) NULL COMMENT 'Đường dẫn logo',
  cover_image          VARCHAR(255) NULL COMMENT 'Đường dẫn ảnh bìa',
  contact_name         VARCHAR(100) NOT NULL COMMENT 'Người liên hệ',
  contact_phone        VARCHAR(20)  NOT NULL COMMENT 'Điện thoại liên hệ',
  contact_email        VARCHAR(191) NULL COMMENT 'Email liên hệ',
  bank_name            VARCHAR(100) NULL COMMENT 'Ngân hàng nhận chuyển khoản (mô phỏng)',
  bank_account_number  VARCHAR(30)  NULL COMMENT 'Số tài khoản nhận chuyển khoản (mô phỏng)',
  bank_account_holder  VARCHAR(100) NULL COMMENT 'Chủ tài khoản',
  approval_status      ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending' COMMENT 'Trạng thái duyệt của Admin',
  rejection_reason     VARCHAR(255) NULL COMMENT 'Lý do từ chối duyệt',
  reviewed_by          INT UNSIGNED NULL COMMENT 'FK users: Admin đã duyệt hoặc từ chối hồ sơ',
  reviewed_at          DATETIME NULL COMMENT 'Thời điểm duyệt hoặc từ chối',
  rating_avg           DECIMAL(2,1) NOT NULL DEFAULT 0.0 COMMENT 'Điểm đánh giá trung bình (lưu sẵn, tính lại khi có thay đổi đánh giá)',
  rating_count         INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Số đánh giá đang hiển thị',
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
  updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  UNIQUE KEY uq_suppliers_user (user_id),
  UNIQUE KEY uq_suppliers_slug (slug),
  KEY idx_suppliers_province (province_id),
  KEY idx_suppliers_approval (approval_status),
  CONSTRAINT fk_suppliers_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_suppliers_province FOREIGN KEY (province_id) REFERENCES provinces (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_suppliers_reviewed_by FOREIGN KEY (reviewed_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT chk_suppliers_rating CHECK (rating_avg >= 0 AND rating_avg <= 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Hồ sơ nhà cung cấp (nhà sản xuất, nhà phân phối)';

CREATE TABLE buyers (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  user_id        INT UNSIGNED NOT NULL COMMENT 'FK users (1-1): tài khoản của doanh nghiệp thu mua',
  business_type  ENUM('restaurant','supermarket','food_store','processor','other') NOT NULL DEFAULT 'restaurant' COMMENT 'Loại hình: nhà hàng, siêu thị, cửa hàng thực phẩm, chế biến, khác',
  business_name  VARCHAR(150) NOT NULL COMMENT 'Tên doanh nghiệp',
  tax_code       VARCHAR(20)  NULL COMMENT 'Mã số thuế',
  province_id    INT UNSIGNED NOT NULL COMMENT 'FK provinces: tỉnh/thành trụ sở',
  address_line   VARCHAR(255) NOT NULL COMMENT 'Địa chỉ trụ sở: số nhà, đường, xã/phường (tỉnh lưu ở province_id)',
  contact_name   VARCHAR(100) NOT NULL COMMENT 'Người liên hệ',
  contact_phone  VARCHAR(20)  NOT NULL COMMENT 'Điện thoại liên hệ',
  description    TEXT NULL COMMENT 'Giới thiệu',
  logo           VARCHAR(255) NULL COMMENT 'Đường dẫn logo',
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  UNIQUE KEY uq_buyers_user (user_id),
  KEY idx_buyers_province (province_id),
  CONSTRAINT fk_buyers_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_buyers_province FOREIGN KEY (province_id) REFERENCES provinces (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Hồ sơ doanh nghiệp thu mua';

CREATE TABLE buyer_addresses (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  buyer_id        INT UNSIGNED NOT NULL COMMENT 'FK buyers',
  label           VARCHAR(50)  NULL COMMENT 'Tên gợi nhớ, ví dụ Kho trung tâm',
  receiver_name   VARCHAR(100) NOT NULL COMMENT 'Người nhận hàng',
  receiver_phone  VARCHAR(20)  NOT NULL COMMENT 'Điện thoại người nhận',
  province_id     INT UNSIGNED NOT NULL COMMENT 'FK provinces',
  address_line    VARCHAR(255) NOT NULL COMMENT 'Địa chỉ chi tiết: số nhà, đường, xã/phường (tỉnh lưu ở province_id)',
  is_default      TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: địa chỉ mặc định; mỗi Buyer đúng một địa chỉ mặc định (PHP đổi trong một transaction)',
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  KEY idx_buyer_addresses_buyer (buyer_id),
  KEY idx_buyer_addresses_province (province_id),
  CONSTRAINT fk_buyer_addresses_buyer FOREIGN KEY (buyer_id) REFERENCES buyers (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_buyer_addresses_province FOREIGN KEY (province_id) REFERENCES provinces (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Sổ địa chỉ nhận hàng của Buyer';

-- =====================================================================
-- NHÓM 2. DANH MỤC, NÔNG SẢN VÀ NGUỒN CUNG
-- =====================================================================

CREATE TABLE categories (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  parent_id    INT UNSIGNED NULL COMMENT 'FK categories: danh mục cha (NULL nếu là cấp 1)',
  name         VARCHAR(100) NOT NULL COMMENT 'Tên danh mục',
  slug         VARCHAR(120) NOT NULL COMMENT 'Chuỗi URL',
  description  VARCHAR(500) NULL COMMENT 'Mô tả ngắn',
  icon         VARCHAR(50)  NULL COMMENT 'Tên icon Bootstrap Icons, ví dụ bi-basket2',
  image        VARCHAR(255) NULL COMMENT 'Ảnh đại diện danh mục',
  sort_order   SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Thứ tự hiển thị',
  is_active    TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0: ẩn danh mục',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  UNIQUE KEY uq_categories_slug (slug),
  KEY idx_categories_parent (parent_id),
  CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Danh mục nông sản 2 cấp';

CREATE TABLE products (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  supplier_id       INT UNSIGNED NOT NULL COMMENT 'FK suppliers: chủ sở hữu nông sản',
  category_id       INT UNSIGNED NOT NULL COMMENT 'FK categories: danh mục cấp 2',
  province_id       INT UNSIGNED NOT NULL COMMENT 'FK provinces: khu vực cung cấp',
  name              VARCHAR(150) NOT NULL COMMENT 'Tên nông sản',
  slug              VARCHAR(191) NOT NULL COMMENT 'Chuỗi URL (tên + id)',
  description       TEXT NULL COMMENT 'Mô tả chi tiết',
  unit              ENUM('kg','tan','thung','bao','bo','trai') NOT NULL DEFAULT 'kg' COMMENT 'Đơn vị tính: kg, tấn, thùng, bao, bó, trái',
  base_price        DECIMAL(15,2) NOT NULL COMMENT 'Giá niêm yết (đồng/đơn vị) khi chưa đạt bậc giá nào',
  stock_quantity    DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'Tồn kho: đã trừ các đơn đã xác nhận',
  reserved_quantity DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'Đang giữ chỗ: tổng số lượng trong các đơn Chờ xác nhận. Có thể đặt = stock_quantity - reserved_quantity',
  min_order_qty     DECIMAL(12,2) NOT NULL DEFAULT 1 COMMENT 'Số lượng đặt tối thiểu (MOQ)',
  harvest_date      DATE NULL COMMENT 'Ngày thu hoạch của lô hàng',
  quality_grade     ENUM('standard','uneven') NOT NULL DEFAULT 'standard' COMMENT 'standard: tiêu chuẩn; uneven: ngoại hình không đồng đều, vẫn đảm bảo chất lượng sử dụng',
  quality_note      VARCHAR(255) NULL COMMENT 'Mô tả thêm về chất lượng, ngoại hình',
  farming_standard  ENUM('conventional','vietgap','globalgap','organic') NOT NULL DEFAULT 'conventional' COMMENT 'Tiêu chuẩn canh tác do nhà cung cấp tự khai báo',
  status            ENUM('active','paused','archived') NOT NULL DEFAULT 'active' COMMENT 'active: đang bán; paused: tạm ngừng; archived: đã xóa mềm',
  is_hidden         TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: bị Admin ẩn',
  hidden_reason     VARCHAR(255) NULL COMMENT 'Lý do Admin ẩn',
  view_count        INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Số lượt xem trang chi tiết',
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  UNIQUE KEY uq_products_slug (slug),
  KEY idx_products_supplier (supplier_id),
  KEY idx_products_category (category_id),
  KEY idx_products_province (province_id),
  KEY idx_products_listing (status, is_hidden),
  KEY idx_products_price (base_price),
  KEY idx_products_harvest (harvest_date),
  CONSTRAINT fk_products_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_products_province FOREIGN KEY (province_id) REFERENCES provinces (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT chk_products_price CHECK (base_price > 0),
  CONSTRAINT chk_products_stock CHECK (stock_quantity >= 0),
  CONSTRAINT chk_products_reserved CHECK (reserved_quantity >= 0 AND reserved_quantity <= stock_quantity),
  CONSTRAINT chk_products_moq CHECK (min_order_qty > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Nông sản đang đăng bán';

CREATE TABLE product_images (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  product_id  INT UNSIGNED NOT NULL COMMENT 'FK products',
  image_path  VARCHAR(255) NOT NULL COMMENT 'Đường dẫn ảnh tương đối từ thư mục gốc website',
  is_primary  TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: ảnh đại diện',
  sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Thứ tự hiển thị',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tải lên',
  PRIMARY KEY (id),
  KEY idx_product_images_product (product_id),
  CONSTRAINT fk_product_images_product FOREIGN KEY (product_id) REFERENCES products (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Ảnh của nông sản';

CREATE TABLE bulk_prices (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  product_id    INT UNSIGNED NOT NULL COMMENT 'FK products',
  min_quantity  DECIMAL(12,2) NOT NULL COMMENT 'Ngưỡng bắt đầu của bậc; ngưỡng kết thúc suy ra từ bậc kế tiếp',
  unit_price    DECIMAL(15,2) NOT NULL COMMENT 'Đơn giá áp dụng từ ngưỡng này trở lên',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  UNIQUE KEY uq_bulk_prices_product_qty (product_id, min_quantity),
  CONSTRAINT fk_bulk_prices_product FOREIGN KEY (product_id) REFERENCES products (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT chk_bulk_prices_qty CHECK (min_quantity > 0),
  CONSTRAINT chk_bulk_prices_price CHECK (unit_price > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Bậc giá theo số lượng do nhà cung cấp cấu hình';

CREATE TABLE surplus_products (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  product_id          INT UNSIGNED NOT NULL COMMENT 'FK products: đợt dư thừa thuộc nông sản này',
  surplus_quantity    DECIMAL(12,2) NOT NULL COMMENT 'Số lượng dư đưa vào đợt (một phần tồn kho, không cộng thêm tồn)',
  remaining_quantity  DECIMAL(12,2) NOT NULL COMMENT 'Số dư còn lại: đã trừ các đơn đã xác nhận',
  reserved_quantity   DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'Số dư đang giữ chỗ bởi các đơn Chờ xác nhận. Số dư có thể đặt = remaining_quantity - reserved_quantity',
  discount_price      DECIMAL(15,2) NOT NULL COMMENT 'Giá ưu đãi (đồng/đơn vị)',
  start_at            DATETIME NOT NULL COMMENT 'Bắt đầu ưu đãi',
  end_at              DATETIME NOT NULL COMMENT 'Kết thúc ưu đãi',
  reason              ENUM('bumper_crop','cancelled_order','over_plan','other') NOT NULL DEFAULT 'bumper_crop' COMMENT 'Lý do dư: được mùa, đối tác hủy đơn, vượt kế hoạch, khác',
  note                VARCHAR(500) NULL COMMENT 'Ghi chú cho người mua',
  is_closed           TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: nhà cung cấp kết thúc sớm',
  closed_at           DATETIME NULL COMMENT 'Thời điểm kết thúc sớm',
  is_hidden           TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: bị Admin ẩn',
  hidden_reason       VARCHAR(255) NULL COMMENT 'Lý do Admin ẩn',
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  KEY idx_surplus_product (product_id),
  KEY idx_surplus_period (start_at, end_at),
  CONSTRAINT fk_surplus_product FOREIGN KEY (product_id) REFERENCES products (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT chk_surplus_qty CHECK (surplus_quantity > 0),
  CONSTRAINT chk_surplus_remaining CHECK (remaining_quantity >= 0 AND remaining_quantity <= surplus_quantity),
  CONSTRAINT chk_surplus_reserved CHECK (reserved_quantity >= 0 AND reserved_quantity <= remaining_quantity),
  CONSTRAINT chk_surplus_price CHECK (discount_price > 0),
  CONSTRAINT chk_surplus_period CHECK (end_at > start_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Đợt bán nông sản dư thừa với giá ưu đãi có thời hạn';

CREATE TABLE seasonal_supplies (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  supplier_id           INT UNSIGNED NOT NULL COMMENT 'FK suppliers',
  category_id           INT UNSIGNED NOT NULL COMMENT 'FK categories',
  province_id           INT UNSIGNED NOT NULL COMMENT 'FK provinces: khu vực sản xuất',
  product_name          VARCHAR(150) NOT NULL COMMENT 'Tên nông sản sắp thu hoạch',
  description           TEXT NULL COMMENT 'Mô tả vụ mùa',
  harvest_start         DATE NOT NULL COMMENT 'Ngày dự kiến bắt đầu thu hoạch',
  harvest_end           DATE NOT NULL COMMENT 'Ngày dự kiến kết thúc thu hoạch',
  expected_yield        DECIMAL(12,2) NOT NULL COMMENT 'Sản lượng dự kiến',
  available_quantity    DECIMAL(12,2) NOT NULL COMMENT 'Sản lượng có thể cung cấp qua sàn',
  unit                  ENUM('kg','tan','thung','bao','bo','trai') NOT NULL DEFAULT 'kg' COMMENT 'Đơn vị tính',
  expected_price        DECIMAL(15,2) NOT NULL COMMENT 'Giá dự kiến (đồng/đơn vị)',
  quality_grade         ENUM('standard','uneven') NOT NULL DEFAULT 'standard' COMMENT 'Phân loại chất lượng dự kiến',
  farming_standard      ENUM('conventional','vietgap','globalgap','organic') NOT NULL DEFAULT 'conventional' COMMENT 'Tiêu chuẩn canh tác',
  image                 VARCHAR(255) NULL COMMENT 'Ảnh minh họa',
  status                ENUM('open','cancelled','converted') NOT NULL DEFAULT 'open' COMMENT 'open: đang đăng; cancelled: đã hủy; converted: đã chuyển thành nông sản đang bán',
  converted_product_id  INT UNSIGNED NULL COMMENT 'FK products: nông sản được tạo khi thu hoạch',
  is_hidden             TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: bị Admin ẩn',
  hidden_reason         VARCHAR(255) NULL COMMENT 'Lý do Admin ẩn',
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  KEY idx_seasonal_supplier (supplier_id),
  KEY idx_seasonal_category (category_id),
  KEY idx_seasonal_province (province_id),
  KEY idx_seasonal_harvest (harvest_start, harvest_end),
  KEY idx_seasonal_converted (converted_product_id),
  CONSTRAINT fk_seasonal_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_seasonal_category FOREIGN KEY (category_id) REFERENCES categories (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_seasonal_province FOREIGN KEY (province_id) REFERENCES provinces (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_seasonal_converted FOREIGN KEY (converted_product_id) REFERENCES products (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT chk_seasonal_period CHECK (harvest_end >= harvest_start),
  CONSTRAINT chk_seasonal_qty CHECK (available_quantity > 0 AND available_quantity <= expected_yield),
  CONSTRAINT chk_seasonal_price CHECK (expected_price > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Nguồn cung sắp thu hoạch theo mùa vụ';

-- =====================================================================
-- NHÓM 3. YÊU CẦU BÁO GIÁ (RFQ), BÁO GIÁ, THƯƠNG LƯỢNG
-- =====================================================================

CREATE TABLE rfqs (
  id                         INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  code                       VARCHAR(20)  NOT NULL COMMENT 'Mã RFQ hiển thị, ví dụ RFQ000001',
  buyer_id                   INT UNSIGNED NOT NULL COMMENT 'FK buyers: người tạo RFQ',
  title                      VARCHAR(200) NOT NULL COMMENT 'Tiêu đề nhu cầu',
  needed_by                  DATE NOT NULL COMMENT 'Ngày cần hàng',
  delivery_province_id       INT UNSIGNED NOT NULL COMMENT 'FK provinces: nơi nhận hàng',
  delivery_address_line      VARCHAR(255) NOT NULL COMMENT 'Địa chỉ nhận hàng chi tiết (tỉnh lưu ở delivery_province_id)',
  expires_at                 DATETIME NOT NULL COMMENT 'Hạn nhận báo giá',
  send_mode                  ENUM('invited','open') NOT NULL DEFAULT 'invited' COMMENT 'invited: gửi cho NCC được chọn; open: gửi mở theo danh mục',
  note                       TEXT NULL COMMENT 'Ghi chú chung',
  status                     ENUM('open','completed','closed','expired') NOT NULL DEFAULT 'open' COMMENT 'open: đang nhận báo giá; completed: đã chốt đủ; closed: đã đóng; expired: hết hạn',
  closed_reason              VARCHAR(255) NULL COMMENT 'Lý do đóng (bắt buộc khi Admin đóng)',
  closed_by                  INT UNSIGNED NULL COMMENT 'FK users: người đóng RFQ',
  closed_at                  DATETIME NULL COMMENT 'Thời điểm kết thúc (chốt đủ, đóng, hết hạn)',
  source_seasonal_supply_id  INT UNSIGNED NULL COMMENT 'FK seasonal_supplies: RFQ tạo từ nguồn cung mùa vụ (nếu có)',
  created_at                 DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
  updated_at                 DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  UNIQUE KEY uq_rfqs_code (code),
  KEY idx_rfqs_buyer_status (buyer_id, status),
  KEY idx_rfqs_status_expires (status, expires_at),
  KEY idx_rfqs_province (delivery_province_id),
  KEY idx_rfqs_closed_by (closed_by),
  KEY idx_rfqs_seasonal (source_seasonal_supply_id),
  CONSTRAINT fk_rfqs_buyer FOREIGN KEY (buyer_id) REFERENCES buyers (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_rfqs_province FOREIGN KEY (delivery_province_id) REFERENCES provinces (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_rfqs_closed_by FOREIGN KEY (closed_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_rfqs_seasonal FOREIGN KEY (source_seasonal_supply_id) REFERENCES seasonal_supplies (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Yêu cầu báo giá của Buyer';

CREATE TABLE rfq_items (
  id                         INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  rfq_id                     INT UNSIGNED NOT NULL COMMENT 'FK rfqs',
  category_id                INT UNSIGNED NOT NULL COMMENT 'FK categories: loại nông sản cần mua',
  product_name               VARCHAR(150) NOT NULL COMMENT 'Tên nông sản cần mua',
  quantity                   DECIMAL(12,2) NOT NULL COMMENT 'Số lượng cần mua',
  unit                       ENUM('kg','tan','thung','bao','bo','trai') NOT NULL DEFAULT 'kg' COMMENT 'Đơn vị tính',
  target_price               DECIMAL(15,2) NULL COMMENT 'Giá mong muốn (đồng/đơn vị), không bắt buộc',
  required_quality           ENUM('any','standard') NOT NULL DEFAULT 'any' COMMENT 'any: chấp nhận cả hàng ngoại hình không đồng đều; standard: chỉ hàng tiêu chuẩn',
  required_farming_standard  ENUM('any','vietgap','globalgap','organic') NOT NULL DEFAULT 'any' COMMENT 'Tiêu chuẩn canh tác yêu cầu',
  specification              VARCHAR(1000) NULL COMMENT 'Yêu cầu chất lượng khác (kích cỡ, độ chín, đóng gói...)',
  fulfilled_quantity         DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'Tổng số lượng đã chốt qua các báo giá được chấp nhận, trừ các đơn RFQ đã hủy',
  sort_order                 SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Thứ tự dòng',
  PRIMARY KEY (id),
  UNIQUE KEY uq_rfq_items_id_rfq (id, rfq_id),
  KEY idx_rfq_items_rfq (rfq_id),
  KEY idx_rfq_items_category (category_id),
  CONSTRAINT fk_rfq_items_rfq FOREIGN KEY (rfq_id) REFERENCES rfqs (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_rfq_items_category FOREIGN KEY (category_id) REFERENCES categories (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT chk_rfq_items_qty CHECK (quantity > 0),
  CONSTRAINT chk_rfq_items_fulfilled CHECK (fulfilled_quantity >= 0 AND fulfilled_quantity <= quantity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Các dòng nông sản trong một RFQ';

CREATE TABLE rfq_suppliers (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  rfq_id          INT UNSIGNED NOT NULL COMMENT 'FK rfqs',
  supplier_id     INT UNSIGNED NOT NULL COMMENT 'FK suppliers: nhà cung cấp được mời',
  status          ENUM('invited','viewed','declined','quoted') NOT NULL DEFAULT 'invited' COMMENT 'Trạng thái lời mời',
  match_score     DECIMAL(5,2) NULL COMMENT 'Điểm gợi ý (0-100) tại thời điểm mời',
  decline_reason  VARCHAR(255) NULL COMMENT 'Lý do từ chối lời mời',
  invited_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm mời',
  responded_at    DATETIME NULL COMMENT 'Thời điểm phản hồi',
  PRIMARY KEY (id),
  UNIQUE KEY uq_rfq_suppliers (rfq_id, supplier_id),
  KEY idx_rfq_suppliers_supplier (supplier_id, status),
  CONSTRAINT fk_rfq_suppliers_rfq FOREIGN KEY (rfq_id) REFERENCES rfqs (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_rfq_suppliers_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lời mời báo giá; là điều kiện để Supplier được xem RFQ';

CREATE TABLE quotations (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  code           VARCHAR(20)  NOT NULL COMMENT 'Mã báo giá hiển thị, ví dụ BG000001',
  rfq_id         INT UNSIGNED NOT NULL COMMENT 'FK rfqs',
  supplier_id    INT UNSIGNED NOT NULL COMMENT 'FK suppliers: người báo giá',
  status         ENUM('waiting_buyer','waiting_supplier','accepted','rejected','withdrawn','not_selected') NOT NULL DEFAULT 'waiting_buyer' COMMENT 'Trạng thái báo giá (xem máy trạng thái 7.2)',
  current_round  TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Số vòng hiện hành; điều khoản hiện hành nằm ở negotiation_histories cùng số vòng',
  accepted_at    DATETIME NULL COMMENT 'Thời điểm Buyer chấp nhận',
  closed_at      DATETIME NULL COMMENT 'Thời điểm kết thúc (từ chối, rút, không được chọn)',
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  UNIQUE KEY uq_quotations_code (code),
  UNIQUE KEY uq_quotations_rfq_supplier (rfq_id, supplier_id),
  UNIQUE KEY uq_quotations_id_rfq (id, rfq_id),
  KEY idx_quotations_supplier_status (supplier_id, status),
  CONSTRAINT fk_quotations_rfq FOREIGN KEY (rfq_id) REFERENCES rfqs (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_quotations_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT chk_quotations_round CHECK (current_round BETWEEN 1 AND 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Báo giá của một Supplier cho một RFQ (tối đa 1 báo giá/RFQ/Supplier)';

CREATE TABLE negotiation_histories (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  quotation_id   INT UNSIGNED NOT NULL COMMENT 'FK quotations',
  rfq_id        INT UNSIGNED NOT NULL COMMENT 'RFQ của báo giá, chép từ quotations.rfq_id; cùng quotation_id tạo khóa ngoại kép tới quotations (id, rfq_id)',
  round_no       TINYINT UNSIGNED NULL COMMENT 'Số vòng (1-10) khi sự kiện đưa ra điều khoản; NULL khi và chỉ khi là sự kiện kết thúc (chấp nhận, từ chối, rút), CHECK bảo đảm',
  actor          ENUM('supplier','buyer') NOT NULL COMMENT 'Bên thực hiện',
  action         ENUM('submit','revise','counter','agree','accept','reject','withdraw') NOT NULL COMMENT 'submit: gửi lần đầu; revise: Supplier tự sửa; counter: trả giá/đề nghị mới; agree: Supplier đồng ý đề nghị; accept/reject/withdraw: kết thúc',
  delivery_date  DATE NULL COMMENT 'Ngày giao đề xuất ở vòng này',
  message        TEXT NULL COMMENT 'Lời nhắn kèm theo',
  created_by     INT UNSIGNED NOT NULL COMMENT 'FK users: người thao tác',
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm thao tác',
  PRIMARY KEY (id),
  UNIQUE KEY uq_negotiation_round (quotation_id, round_no),
  UNIQUE KEY uq_negotiation_id_rfq (id, rfq_id),
  KEY idx_negotiation_quotation_rfq (quotation_id, rfq_id),
  KEY idx_negotiation_quotation_time (quotation_id, created_at),
  KEY idx_negotiation_created_by (created_by),
  CONSTRAINT fk_negotiation_quotation FOREIGN KEY (quotation_id, rfq_id) REFERENCES quotations (id, rfq_id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_negotiation_created_by FOREIGN KEY (created_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT chk_negotiation_round CHECK (round_no IS NULL OR round_no BETWEEN 1 AND 10),
  CONSTRAINT chk_negotiation_round_action CHECK ((action IN ('accept','reject','withdraw')) = (round_no IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Lịch sử thương lượng: mỗi dòng là một vòng hoặc một sự kiện kết thúc';

CREATE TABLE quotation_items (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  negotiation_id  INT UNSIGNED NOT NULL COMMENT 'FK negotiation_histories: vòng chứa điều khoản này',
  rfq_id         INT UNSIGNED NOT NULL COMMENT 'RFQ chung của vòng thương lượng và dòng RFQ; hai khóa ngoại kép (negotiation_id, rfq_id) và (rfq_item_id, rfq_id) bảo đảm cùng một RFQ',
  rfq_item_id     INT UNSIGNED NOT NULL COMMENT 'FK rfq_items: dòng RFQ được báo giá',
  product_id      INT UNSIGNED NULL COMMENT 'FK products: nông sản đang bán được liên kết (nếu có)',
  unit_price      DECIMAL(15,2) NOT NULL COMMENT 'Đơn giá đề xuất',
  quantity        DECIMAL(12,2) NOT NULL COMMENT 'Số lượng có thể cung cấp',
  PRIMARY KEY (id),
  UNIQUE KEY uq_quotation_items_round_item (negotiation_id, rfq_item_id),
  KEY idx_quotation_items_rfq_item (rfq_item_id, rfq_id),
  KEY idx_quotation_items_negotiation_rfq (negotiation_id, rfq_id),
  KEY idx_quotation_items_product (product_id),
  CONSTRAINT fk_quotation_items_negotiation FOREIGN KEY (negotiation_id, rfq_id) REFERENCES negotiation_histories (id, rfq_id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_quotation_items_rfq_item FOREIGN KEY (rfq_item_id, rfq_id) REFERENCES rfq_items (id, rfq_id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_quotation_items_product FOREIGN KEY (product_id) REFERENCES products (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT chk_quotation_items_price CHECK (unit_price > 0),
  CONSTRAINT chk_quotation_items_qty CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Điều khoản từng dòng của một vòng báo giá';

-- =====================================================================
-- NHÓM 4. GIỎ HÀNG, ĐƠN HÀNG, THANH TOÁN, HÓA ĐƠN
-- =====================================================================

CREATE TABLE carts (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  buyer_id    INT UNSIGNED NOT NULL COMMENT 'FK buyers (1-1): mỗi Buyer có một giỏ',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  UNIQUE KEY uq_carts_buyer (buyer_id),
  CONSTRAINT fk_carts_buyer FOREIGN KEY (buyer_id) REFERENCES buyers (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Giỏ hàng của Buyer';

CREATE TABLE cart_items (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  cart_id           INT UNSIGNED NOT NULL COMMENT 'FK carts',
  product_id        INT UNSIGNED NOT NULL COMMENT 'FK products',
  quantity          DECIMAL(12,2) NOT NULL COMMENT 'Số lượng muốn mua',
  added_unit_price  DECIMAL(15,2) NOT NULL COMMENT 'Đơn giá tại lúc thêm/sửa, dùng để báo khi giá thay đổi',
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm thêm',
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  UNIQUE KEY uq_cart_items_cart_product (cart_id, product_id),
  KEY idx_cart_items_product (product_id),
  CONSTRAINT fk_cart_items_cart FOREIGN KEY (cart_id) REFERENCES carts (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_cart_items_product FOREIGN KEY (product_id) REFERENCES products (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT chk_cart_items_qty CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Dòng hàng trong giỏ';

CREATE TABLE orders (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  code                  VARCHAR(20)  NOT NULL COMMENT 'Mã đơn hiển thị, ví dụ DH000001',
  buyer_id              INT UNSIGNED NOT NULL COMMENT 'FK buyers',
  supplier_id           INT UNSIGNED NOT NULL COMMENT 'FK suppliers (mỗi đơn thuộc đúng một NCC)',
  source                ENUM('cart','rfq') NOT NULL DEFAULT 'cart' COMMENT 'cart: đặt từ giỏ; rfq: tạo từ báo giá được chấp nhận',
  quotation_id          INT UNSIGNED NULL COMMENT 'FK quotations (1-1): báo giá tạo ra đơn',
  status                ENUM('pending','confirmed','preparing','shipping','completed','rejected','cancelled') NOT NULL DEFAULT 'pending' COMMENT 'Trạng thái đơn (xem máy trạng thái 7.1)',
  payment_method        ENUM('cod','bank_transfer','online') NOT NULL DEFAULT 'cod' COMMENT 'Phương thức Buyer chọn khi đặt hàng, không đổi sau đó; mọi bản ghi payments của đơn dùng đúng phương thức này',
  payment_status        ENUM('unpaid','processing','pending_verification','paid','failed','refunded','cancelled') NOT NULL DEFAULT 'unpaid' COMMENT 'Bản sao trạng thái của lần thanh toán mới nhất',
  receiver_name         VARCHAR(100) NOT NULL COMMENT 'Người nhận (bản chụp)',
  receiver_phone        VARCHAR(20)  NOT NULL COMMENT 'Điện thoại người nhận (bản chụp)',
  delivery_province_id  INT UNSIGNED NOT NULL COMMENT 'FK provinces: tỉnh nhận hàng',
  delivery_address_line VARCHAR(255) NOT NULL COMMENT 'Địa chỉ nhận hàng chi tiết (bản chụp; tỉnh lưu ở delivery_province_id)',
  total_amount          DECIMAL(15,2) NOT NULL DEFAULT 0 COMMENT 'Tổng tiền = tổng line_total',
  buyer_note            VARCHAR(1000) NULL COMMENT 'Ghi chú của Buyer',
  cancel_reason         VARCHAR(255) NULL COMMENT 'Lý do từ chối hoặc hủy',
  cancelled_by          INT UNSIGNED NULL COMMENT 'FK users: người từ chối hoặc hủy',
  confirmed_at          DATETIME NULL COMMENT 'Thời điểm xác nhận (trừ tồn kho)',
  shipped_at            DATETIME NULL COMMENT 'Thời điểm chuyển sang đang giao',
  completed_at          DATETIME NULL COMMENT 'Thời điểm hoàn thành (dùng cho thống kê doanh thu)',
  cancelled_at          DATETIME NULL COMMENT 'Thời điểm bị từ chối hoặc bị hủy',
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm đặt',
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_code (code),
  UNIQUE KEY uq_orders_quotation (quotation_id),
  KEY idx_orders_buyer_status (buyer_id, status),
  KEY idx_orders_supplier_status (supplier_id, status),
  KEY idx_orders_status_completed (status, completed_at),
  KEY idx_orders_province (delivery_province_id),
  KEY idx_orders_cancelled_by (cancelled_by),
  CONSTRAINT fk_orders_buyer FOREIGN KEY (buyer_id) REFERENCES buyers (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_orders_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_orders_quotation FOREIGN KEY (quotation_id) REFERENCES quotations (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT fk_orders_province FOREIGN KEY (delivery_province_id) REFERENCES provinces (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_orders_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT chk_orders_total CHECK (total_amount >= 0),
  CONSTRAINT chk_orders_source CHECK ((source = 'rfq') = (quotation_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Đơn hàng giữa một Buyer và một Supplier';

CREATE TABLE order_details (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  order_id           INT UNSIGNED NOT NULL COMMENT 'FK orders',
  product_id         INT UNSIGNED NULL COMMENT 'FK products (NULL nếu dòng RFQ không liên kết nông sản)',
  category_id        INT UNSIGNED NULL COMMENT 'FK categories: danh mục tại thời điểm đặt (phục vụ thống kê)',
  quotation_item_id  INT UNSIGNED NULL COMMENT 'FK quotation_items: dòng báo giá đã chốt (đơn RFQ); PHP bảo đảm dòng này thuộc vòng được chấp nhận của orders.quotation_id',
  surplus_id         INT UNSIGNED NULL COMMENT 'FK surplus_products: đợt dư thừa áp giá (nếu có)',
  product_name       VARCHAR(150) NOT NULL COMMENT 'Tên nông sản (bản chụp)',
  unit               ENUM('kg','tan','thung','bao','bo','trai') NOT NULL DEFAULT 'kg' COMMENT 'Đơn vị (bản chụp)',
  quantity           DECIMAL(12,2) NOT NULL COMMENT 'Số lượng',
  unit_price         DECIMAL(15,2) NOT NULL COMMENT 'Đơn giá đã chốt lúc đặt',
  price_type         ENUM('base','bulk','surplus','quotation') NOT NULL DEFAULT 'base' COMMENT 'Nguồn của đơn giá: niêm yết, bậc giá, dư thừa, báo giá',
  line_total         DECIMAL(15,2) NOT NULL COMMENT 'Thành tiền = đơn giá x số lượng, làm tròn đến đồng',
  stock_deducted     TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: dòng đang trừ tồn kho; về 0 khi đơn bị hủy và đã hoàn kho',
  PRIMARY KEY (id),
  KEY idx_order_details_order (order_id),
  KEY idx_order_details_product (product_id),
  KEY idx_order_details_category (category_id),
  KEY idx_order_details_quotation_item (quotation_item_id),
  KEY idx_order_details_surplus (surplus_id),
  CONSTRAINT fk_order_details_order FOREIGN KEY (order_id) REFERENCES orders (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_order_details_product FOREIGN KEY (product_id) REFERENCES products (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_order_details_category FOREIGN KEY (category_id) REFERENCES categories (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_order_details_quotation_item FOREIGN KEY (quotation_item_id) REFERENCES quotation_items (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT fk_order_details_surplus FOREIGN KEY (surplus_id) REFERENCES surplus_products (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT chk_order_details_qty CHECK (quantity > 0),
  CONSTRAINT chk_order_details_price CHECK (unit_price > 0),
  CONSTRAINT chk_order_details_total CHECK (line_total >= 0),
  CONSTRAINT chk_order_details_quotation CHECK ((price_type = 'quotation') = (quotation_item_id IS NOT NULL)),
  CONSTRAINT chk_order_details_surplus CHECK ((price_type = 'surplus') = (surplus_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Chi tiết đơn hàng (lưu bản chụp tên, đơn vị, giá)';

CREATE TABLE order_status_histories (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  order_id     INT UNSIGNED NOT NULL COMMENT 'FK orders',
  from_status  ENUM('pending','confirmed','preparing','shipping','completed','rejected','cancelled') NULL COMMENT 'Trạng thái trước (NULL khi đơn mới tạo)',
  to_status    ENUM('pending','confirmed','preparing','shipping','completed','rejected','cancelled') NOT NULL COMMENT 'Trạng thái sau',
  changed_by   INT UNSIGNED NULL COMMENT 'FK users: người thực hiện (NULL = hệ thống)',
  note         VARCHAR(255) NULL COMMENT 'Ghi chú, lý do',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm chuyển',
  PRIMARY KEY (id),
  KEY idx_order_histories_order (order_id, created_at),
  KEY idx_order_histories_changed_by (changed_by),
  CONSTRAINT fk_order_histories_order FOREIGN KEY (order_id) REFERENCES orders (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_order_histories_changed_by FOREIGN KEY (changed_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Nhật ký chuyển trạng thái đơn hàng (dòng thời gian)';

CREATE TABLE payments (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  order_id          INT UNSIGNED NOT NULL COMMENT 'FK orders',
  method            ENUM('cod','bank_transfer','online') NOT NULL COMMENT 'Phương thức của lần thanh toán, luôn bằng orders.payment_method',
  amount            DECIMAL(15,2) NOT NULL COMMENT 'Số tiền (bằng tổng đơn)',
  status            ENUM('unpaid','processing','pending_verification','paid','failed','refunded','cancelled') NOT NULL DEFAULT 'unpaid' COMMENT 'Trạng thái lần thanh toán (xem 7.4)',
  transaction_code  VARCHAR(50) NULL COMMENT 'Mã giao dịch do cổng mô phỏng sinh ra',
  bank_reference    VARCHAR(50) NULL COMMENT 'Mã giao dịch ngân hàng do Buyer nhập (chuyển khoản mô phỏng)',
  paid_at           DATETIME NULL COMMENT 'Thời điểm thanh toán thành công',
  verified_by       INT UNSIGNED NULL COMMENT 'FK users: người xác nhận đã nhận tiền',
  verified_at       DATETIME NULL COMMENT 'Thời điểm xác nhận',
  note              VARCHAR(255) NULL COMMENT 'Ghi chú',
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  UNIQUE KEY uq_payments_transaction (transaction_code),
  UNIQUE KEY uq_payments_id_order (id, order_id),
  KEY idx_payments_order (order_id),
  KEY idx_payments_status (status),
  KEY idx_payments_verified_by (verified_by),
  CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_payments_verified_by FOREIGN KEY (verified_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT chk_payments_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Các lần thanh toán (mô phỏng) của đơn hàng';

CREATE TABLE invoices (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  invoice_no       VARCHAR(30)  NOT NULL COMMENT 'Số hóa đơn dạng HD-YYYYMM-00001',
  order_id         INT UNSIGNED NOT NULL COMMENT 'FK orders (1-1)',
  payment_id       INT UNSIGNED NOT NULL COMMENT 'FK payments (1-1): lần thanh toán thành công',
  amount           DECIMAL(15,2) NOT NULL COMMENT 'Số tiền trên hóa đơn',
  seller_name      VARCHAR(150) NOT NULL COMMENT 'Tên bên bán (bản chụp)',
  seller_tax_code  VARCHAR(20)  NULL COMMENT 'MST bên bán (bản chụp)',
  seller_address   VARCHAR(255) NOT NULL COMMENT 'Địa chỉ đầy đủ bên bán, đã ghép tỉnh (bản chụp)',
  buyer_name       VARCHAR(150) NOT NULL COMMENT 'Tên bên mua (bản chụp)',
  buyer_tax_code   VARCHAR(20)  NULL COMMENT 'MST bên mua (bản chụp)',
  buyer_address    VARCHAR(255) NOT NULL COMMENT 'Địa chỉ đầy đủ bên mua, đã ghép tỉnh (bản chụp)',
  status           ENUM('issued','voided') NOT NULL DEFAULT 'issued' COMMENT 'issued: hiệu lực; voided: đã hủy vì đơn đã thanh toán bị hủy',
  issued_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Ngày xuất hóa đơn',
  voided_at        DATETIME NULL COMMENT 'Thời điểm hủy hóa đơn',
  PRIMARY KEY (id),
  UNIQUE KEY uq_invoices_no (invoice_no),
  UNIQUE KEY uq_invoices_order (order_id),
  UNIQUE KEY uq_invoices_payment (payment_id),
  KEY idx_invoices_payment_order (payment_id, order_id),
  CONSTRAINT fk_invoices_order FOREIGN KEY (order_id) REFERENCES orders (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_invoices_payment FOREIGN KEY (payment_id, order_id) REFERENCES payments (id, order_id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT chk_invoices_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Hóa đơn tạo khi thanh toán thành công';

-- =====================================================================
-- NHÓM 5. TƯƠNG TÁC
-- =====================================================================

CREATE TABLE reviews (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  order_id       INT UNSIGNED NOT NULL COMMENT 'FK orders (1-1): người đánh giá luôn là orders.buyer_id, nhà cung cấp là orders.supplier_id',
  rating         TINYINT UNSIGNED NOT NULL COMMENT 'Số sao 1-5',
  comment        VARCHAR(1000) NULL COMMENT 'Nhận xét',
  is_hidden      TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: bị Admin ẩn (không tính vào điểm trung bình)',
  hidden_reason  VARCHAR(255) NULL COMMENT 'Lý do ẩn',
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm đánh giá',
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  UNIQUE KEY uq_reviews_order (order_id),
  CONSTRAINT fk_reviews_order FOREIGN KEY (order_id) REFERENCES orders (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Đánh giá nhà cung cấp sau đơn hoàn thành (1 đơn tối đa 1 đánh giá)';

CREATE TABLE comments (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  product_id  INT UNSIGNED NOT NULL COMMENT 'FK products',
  user_id     INT UNSIGNED NOT NULL COMMENT 'FK users: người viết',
  parent_id   INT UNSIGNED NULL COMMENT 'FK comments: bình luận được trả lời (NULL nếu là câu hỏi gốc)',
  content     VARCHAR(1000) NOT NULL COMMENT 'Nội dung',
  is_hidden   TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: bị Admin ẩn',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm viết',
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  KEY idx_comments_product_time (product_id, created_at),
  KEY idx_comments_user (user_id),
  KEY idx_comments_parent (parent_id),
  CONSTRAINT fk_comments_product FOREIGN KEY (product_id) REFERENCES products (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_comments_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_comments_parent FOREIGN KEY (parent_id) REFERENCES comments (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Bình luận hỏi đáp trên nông sản';

CREATE TABLE notifications (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  user_id     INT UNSIGNED NOT NULL COMMENT 'FK users: người nhận',
  type        VARCHAR(50)  NOT NULL COMMENT 'Loại sự kiện, ví dụ order_new, quotation_new',
  title       VARCHAR(200) NOT NULL COMMENT 'Tiêu đề',
  content     VARCHAR(500) NULL COMMENT 'Nội dung',
  link        VARCHAR(255) NULL COMMENT 'Đường dẫn tương đối khi bấm vào',
  is_read     TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: đã đọc',
  read_at     DATETIME NULL COMMENT 'Thời điểm đọc',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
  PRIMARY KEY (id),
  KEY idx_notifications_user (user_id, is_read, created_at),
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Thông báo trong hệ thống';

CREATE TABLE favorites (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  buyer_id     INT UNSIGNED NOT NULL COMMENT 'FK buyers',
  product_id   INT UNSIGNED NULL COMMENT 'FK products (điền đúng một trong hai: product_id hoặc supplier_id)',
  supplier_id  INT UNSIGNED NULL COMMENT 'FK suppliers',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm lưu',
  PRIMARY KEY (id),
  UNIQUE KEY uq_favorites_product (buyer_id, product_id),
  UNIQUE KEY uq_favorites_supplier (buyer_id, supplier_id),
  KEY idx_favorites_product (product_id),
  KEY idx_favorites_supplier (supplier_id),
  CONSTRAINT fk_favorites_buyer FOREIGN KEY (buyer_id) REFERENCES buyers (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_favorites_product FOREIGN KEY (product_id) REFERENCES products (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT fk_favorites_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT chk_favorites_target CHECK ((product_id IS NULL) <> (supplier_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Nông sản và nhà cung cấp Buyer đã lưu';

CREATE TABLE messages (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  sender_id    INT UNSIGNED NOT NULL COMMENT 'FK users: người gửi',
  receiver_id  INT UNSIGNED NOT NULL COMMENT 'FK users: người nhận',
  content      VARCHAR(2000) NOT NULL COMMENT 'Nội dung tin nhắn',
  is_read      TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: người nhận đã đọc',
  read_at      DATETIME NULL COMMENT 'Thời điểm đọc',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm gửi',
  PRIMARY KEY (id),
  KEY idx_messages_pair (sender_id, receiver_id, created_at),
  KEY idx_messages_receiver (receiver_id, is_read),
  CONSTRAINT fk_messages_sender FOREIGN KEY (sender_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_messages_receiver FOREIGN KEY (receiver_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Tin nhắn trực tiếp giữa Buyer và Supplier';

-- =====================================================================
-- NHÓM 6. QUẢN TRỊ
-- =====================================================================

CREATE TABLE activity_logs (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  user_id      INT UNSIGNED NULL COMMENT 'FK users: người thực hiện (NULL = khách hoặc hệ thống)',
  action       VARCHAR(100) NOT NULL COMMENT 'Mã hành động, ví dụ supplier.approve, order.confirm',
  entity_type  VARCHAR(50)  NULL COMMENT 'Loại đối tượng, ví dụ order, rfq',
  entity_id    INT UNSIGNED NULL COMMENT 'Id đối tượng',
  description  VARCHAR(500) NULL COMMENT 'Mô tả',
  ip_address   VARCHAR(45)  NULL COMMENT 'Địa chỉ IP (IPv4/IPv6)',
  user_agent   VARCHAR(255) NULL COMMENT 'Trình duyệt',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm',
  PRIMARY KEY (id),
  -- Đếm số lần đăng nhập sai theo tài khoản và hành động (includes/auth.php); user_id đứng đầu nên chỉ mục
  -- này cũng phục vụ khóa ngoại fk_activity_user
  KEY idx_activity_user_action (user_id, action, id),
  KEY idx_activity_entity (entity_type, entity_id),
  KEY idx_activity_time (created_at),
  CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Nhật ký hoạt động';

CREATE TABLE site_contents (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Khóa chính',
  section     ENUM('banner','benefit','process_step','contact','about') NOT NULL COMMENT 'Khối nội dung trên trang chủ',
  title       VARCHAR(200) NOT NULL COMMENT 'Tiêu đề (với contact: nhãn, ví dụ Hotline)',
  content     TEXT NULL COMMENT 'Nội dung (với contact: giá trị)',
  image       VARCHAR(255) NULL COMMENT 'Ảnh',
  icon        VARCHAR(50)  NULL COMMENT 'Icon Bootstrap Icons',
  link_url    VARCHAR(255) NULL COMMENT 'Đường dẫn nút bấm',
  link_text   VARCHAR(100) NULL COMMENT 'Chữ trên nút bấm',
  sort_order  SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Thứ tự',
  is_active   TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0: ẩn',
  updated_by  INT UNSIGNED NULL COMMENT 'FK users: Admin cập nhật gần nhất',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo',
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Thời điểm cập nhật',
  PRIMARY KEY (id),
  KEY idx_site_contents_section (section, is_active, sort_order),
  KEY idx_site_contents_updated_by (updated_by),
  CONSTRAINT fk_site_contents_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Nội dung trang chủ do Admin quản lý';

-- Hết file database.sql
