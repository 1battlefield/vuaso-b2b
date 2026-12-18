# Giai đoạn 2 – Thiết kế cơ sở dữ liệu VựaSố

·

Cơ sở dữ liệu gồm 32 bảng, 357 cột, 65 khóa ngoại và 34 ràng buộc CHECK. Ba file database.sql, init.sql và seed.sql đã được import thành công trên MariaDB 10.11 và MySQL 8.0, bằng một tài khoản chỉ có quyền trên đúng một database giống tài khoản hosting; 65 phép kiểm tra dữ liệu, 25 phép kiểm tra ràng buộc, 11 kịch bản nghiệp vụ (83 phép kiểm tra) và 18 phép đối chiếu ERD với database đều đạt. Database dựa vào ràng buộc CHECK nên cần MariaDB 10.4 trở lên hoặc MySQL 8.0.16 trở lên; MySQL 5.7 không được hỗ trợ. Từ điển dữ liệu đầy đủ nằm ở tab Từ điển dữ liệu; ERD tổng thể và file draw.io chỉnh sửa được nằm ở mục 2.

## Cập nhật theo góp ý hoàn thiện Giai đoạn 2 (05/12/2026)

Cấu trúc 32 bảng giữ nguyên; database thêm 1 ràng buộc CHECK và chỉ còn hỗ trợ máy chủ thực thi CHECK. Quy tắc dòng đơn thuộc đúng báo giá được ghi rõ là do PHP bảo đảm (mục 1.3) và có kiểm thử riêng.

|  | Góp ý | Cách xử lý | Kiểm chứng
|  | 2.1 MySQL 5.7 không thực thi CHECK | Yêu cầu MariaDB 10.4+ (XAMPP) hoặc MySQL 8.0.16+, bỏ MySQL 5.7 khỏi README và database.sql. Câu SELECT đầu database.sql đọc information_schema.CHECK_CONSTRAINTS, bảng chỉ có trên máy chủ thực thi CHECK, nên trên MySQL 5.7 việc import dừng ngay (lỗi #1109) trước khi tạo bảng nào | Giả lập máy chủ thiếu bảng đó trên MariaDB và MySQL 8: import dừng ở dòng kiểm tra, 32 bảng cũ còn nguyên. verify_db.php kiểm tra phiên bản và đủ 34 CHECK
|  | 2.2 Đơn và dòng đơn chưa ràng buộc cùng báo giá | Chọn hướng 2, PHP bảo đảm: accept_quotation() gọi order_quotation_line_errors() trong cùng transaction tạo đơn. Mỗi dòng đơn phải trỏ tới dòng báo giá của đúng báo giá, đúng vòng được chấp nhận, cùng số lượng và đơn giá; sai thì rollback. Không thêm khóa ngoại kép vì nó chỉ bảo đảm "cùng báo giá", không bảo đảm "đúng vòng" | Kịch bản 10: database nhận dòng đơn trỏ sang vòng 1 hoặc sang báo giá khác, hàm kiểm tra của PHP phát hiện cả hai. verify_db.php kiểm tra lại mọi đơn RFQ
|  | 2.3 round_no và UNIQUE | Giữ UNIQUE (quotation_id, round_no). Thêm CHECK: round_no là NULL khi và chỉ khi sự kiện là chấp nhận, từ chối hoặc rút, nên sự kiện kết thúc không thể thành vòng mới. PHP đổi current_round cùng transaction với vòng mới | Database chặn 2 thao tác sai; verify_db.php kiểm tra các vòng liên tục từ 1 đến current_round, mỗi vòng có điều khoản, sự kiện kết thúc khớp trạng thái báo giá
|  | 2.4 Địa chỉ mặc định | Thêm add_address() và delete_address(); mọi thao tác địa chỉ khóa dòng buyers trước. Địa chỉ đầu tiên tự thành mặc định; xóa địa chỉ mặc định thì địa chỉ thêm gần nhất còn lại thành mặc định | Kịch bản 11: đủ 5 tình huống trong góp ý, gồm hai tiến trình PHP đổi mặc định cùng lúc
|  | 2.5 Số lượng tồn kho và dư thừa | Giữ nguyên cấu trúc như đề xuất | Kịch bản 8
|  | 3 ERD draw.io | ERD tổng thể và ERD nhóm là hai cách trình bày cùng một database (mục 2). tests/verify_erd.php đối chiếu từng đường nối và bội số của cả ba dạng file với database | 18/18; thử cài 7 lỗi cố ý vào bản sao ERD, script bắt đủ 7

## Cập nhật theo góp ý ERD (05/12/2026)

Mọi điểm của góp ý ERD đã được xử lý trước khi viết code: database có thêm 8 ràng buộc (4 khóa ngoại kép, 4 CHECK), phần còn lại do PHP kiểm tra trong transaction. Mỗi điểm có phép kiểm thử tự động ở cột cuối, đều đạt trên MariaDB 10.11 và MySQL 8.0.

|  | Góp ý | Cách xử lý | Kiểm chứng
|  | 1.1 Báo giá, vòng thương lượng, dòng báo giá cùng một RFQ | quotations giữ UNIQUE (rfq_id, supplier_id). negotiation_histories và quotation_items lưu thêm rfq_id; ba khóa ngoại kép (quotation_id, rfq_id), (negotiation_id, rfq_id), (rfq_item_id, rfq_id) trỏ tới UNIQUE (id, rfq_id) của bảng cha | Database chặn 3 thao tác lệch RFQ (lỗi 1452)
|  | 1.2 Đơn từ giỏ hàng không có báo giá | orders.quotation_id và order_details.quotation_item_id được NULL, giữ các cột bản chụp. CHECK: đơn nguồn rfq phải có quotation_id, đơn từ giỏ thì không; dòng giá quotation phải có quotation_item_id, dòng giá surplus phải có surplus_id | Database chặn 4 thao tác sai
|  | 1.3 Nhiều lần thanh toán, tối đa một hóa đơn | payments 1 – n với orders; invoices có UNIQUE order_id và UNIQUE payment_id; khóa ngoại kép (payment_id, order_id) buộc hóa đơn gắn với lần thanh toán của chính đơn đó | Database chặn hóa đơn dùng lần thanh toán của đơn khác
|  | 1.4 Ý nghĩa cột số dư, số dư không vượt tồn kho | Bảng ý nghĩa ở mục 4.1. Phần số dư chưa bán của đợt chưa kết thúc được dành riêng: báo giá RFQ và việc giảm tồn kho không lấn vào. Hai cột reserved_quantity luôn đổi trong cùng transaction | Kịch bản 8; kiểm tra dữ liệu: số dư chưa bán ≤ số có thể đặt
|  | 2.1 Mỗi tài khoản một vai trò | suppliers.user_id và buyers.user_id là UNIQUE; PHP chỉ tạo hồ sơ đúng với users.role_id | Kiểm tra dữ liệu: hồ sơ khớp vai trò, không tài khoản nào có cả hai
|  | 2.2 Một địa chỉ mặc định | PHP đổi địa chỉ mặc định trong một transaction có khóa dòng Buyer | Kịch bản 9; kiểm tra dữ liệu: mỗi Buyer đúng một địa chỉ mặc định
|  | 2.3 Tồn kho, giữ chỗ, MOQ | Lưu stock_quantity và reserved_quantity; số có thể đặt là hiệu hai cột, không lưu. min_order_qty là MOQ của nông sản, min_quantity là ngưỡng của bậc giá | Kiểm tra dữ liệu giữ chỗ và MOQ
|  | 2.4 Bậc giá không trùng ngưỡng | UNIQUE (product_id, min_quantity) | Kiểm tra ràng buộc có từ trước
|  | 2.5 Yêu thích đúng một đối tượng | CHECK: đúng một trong product_id, supplier_id khác NULL | Database chặn 2 thao tác sai
|  | 2.6 Chỉ Buyer của đơn được đánh giá | reviews không lưu buyer_id; PHP chỉ cho Buyer của đơn đánh giá đơn đã hoàn thành, rồi tính lại điểm nhà cung cấp | Kịch bản 9
|  | 2.7 Tin nhắn | Giữ nguyên | –
|  | 3 Cách vẽ ERD | Thêm ERD tổng thể, mỗi bảng một lần. Ở ERD nhóm, bảng tham chiếu vẽ nét đứt, ghi "tham chiếu, nhóm N". Sơ đồ chuỗi RFQ có tiêu đề "Sơ đồ rút gọn" | Mục 2 và 3.1; script sinh sơ đồ dừng nếu sơ đồ rút gọn lệch lược đồ
|  | 4 Các điểm nhỏ | converted_product_id và source_seasonal_supply_id được NULL; rfq_suppliers và cart_items có UNIQUE. orders.payment_method là phương thức Buyer chọn khi đặt, payments.method luôn bằng nó. Trạng thái Đang giao do Supplier cập nhật thủ công | Kiểm tra dữ liệu: payments.method = orders.payment_method
|  | 5 Chia 6 nhóm | Nhóm 5 gồm reviews, favorites, comments, messages, notifications; nhóm 6 gồm activity_logs, site_contents | Mục 1 và 2
|  | 6 Sửa ERD trước khi viết SQL | ERD, SQL, dữ liệu mẫu và tài liệu sửa cùng lúc; file erd-tong-the.drawio trong database/erd mở bằng draw.io để chỉnh trực tiếp | Import lại 3 file, chạy lại toàn bộ kiểm thử

## Cập nhật theo góp ý (04/12/2026)

Bản này sửa lược đồ, dữ liệu mẫu và tài liệu theo góp ý trước khi sang ERD. Tài liệu Giai đoạn 1 được cập nhật cùng lúc, nên hai tài liệu khớp nhau.

|  | Góp ý | Thay đổi trong cơ sở dữ liệu | Kiểm chứng
|  | 2.1 Tồn kho và số lượng có thể đặt | Thêm products.reserved_quantity, surplus_products.reserved_quantity và 2 ràng buộc CHECK: giữ chỗ ≤ tồn kho, giữ chỗ ≤ số dư còn lại | Kịch bản 1 và 2, gồm hai tiến trình PHP đặt cùng lúc
|  | 2.2 Trạng thái đơn và thanh toán | Không đổi ENUM; bảng cặp trạng thái hợp lệ nằm ở mục 7.1 tài liệu Giai đoạn 1 | verify_db.php kiểm tra mọi đơn theo bảng này
|  | 2.3 Quyền hủy đơn | Dữ liệu mẫu thêm DH000018: Supplier hủy khi đang chuẩn bị, sau khi Buyer đã thanh toán | Kịch bản 5: 11 trường hợp × 3 vai trò
|  | 2.4 Giá dư thừa và giá bậc thang | Không đổi bảng: một dòng giỏ được lưu thành 2 dòng order_details; DH000017 là ví dụ tách dòng | Kịch bản 3
|  | 2.5 RFQ nhiều dòng, nhiều nhà cung cấp | Thêm sơ đồ chuỗi RFQ → báo giá → đơn hàng và ví dụ dữ liệu (mục 3.1) | Kịch bản 4
|  | 2.6 Hóa đơn | Thêm invoices.status (issued, voided) và voided_at | Kịch bản 5; ràng buộc UNIQUE order_id
|  | Tỉnh/thành và địa chỉ | Tách init.sql cho dữ liệu khởi tạo; cột địa chỉ thống nhất là address_line (suppliers, buyers, buyer_addresses) và delivery_address_line (rfqs, orders) | Import init.sql riêng; seed.sql import lại nhiều lần vẫn đúng
|  | Phạm vi | Bảng chức năng và mức ưu tiên của 32 bảng ở mục 1.2 |

## 1. Tổng quan lược đồ

32 bảng được chia thành 6 nhóm theo nghiệp vụ. Nhóm RFQ và nhóm đơn hàng là nơi tập trung phần lớn quy tắc nghiệp vụ.

|  | Nhóm | Bảng | Số bảng
|  | 1. Tài khoản và địa lý | roles, provinces, users, suppliers, buyers, buyer_addresses | 6
|  | 2. Danh mục, nông sản, nguồn cung | categories, products, product_images, bulk_prices, surplus_products, seasonal_supplies | 6
|  | 3. RFQ, báo giá, thương lượng | rfqs, rfq_items, rfq_suppliers, quotations, negotiation_histories, quotation_items | 6
|  | 4. Giỏ hàng, đơn hàng, thanh toán | carts, cart_items, orders, order_details, order_status_histories, payments, invoices | 7
|  | 5. Tương tác | reviews, favorites, comments, messages, notifications | 5
|  | 6. Quản trị | activity_logs, site_contents | 2

### 1.1. Quy ước thiết kế

- Bảng mã: engine InnoDB, utf8mb4 với collation utf8mb4_unicode_ci. Collation này dùng được trên cả MariaDB lẫn MySQL. Lược đồ không dùng utf8mb4_0900_ai_ci vì collation đó chỉ có trên MySQL 8.
- Phiên bản database: MariaDB 10.4 trở lên (XAMPP) hoặc MySQL 8.0.16 trở lên, vì nhiều quy tắc dựa vào CHECK; MySQL 5.7 đọc nhưng bỏ qua CHECK nên không được hỗ trợ. Câu kiểm tra đầu database.sql dừng việc import trên máy chủ không đạt; ở Giai đoạn 3, file kết nối database kiểm tra lại phiên bản mỗi khi kết nối.
- Tên gọi: tên bảng và tên cột viết tiếng Anh, chữ thường, dạng snake_case, tên bảng ở số nhiều. Khóa chính là id kiểu INT UNSIGNED tự tăng. Khóa ngoại đặt tên <bảng>_id. Ràng buộc có tiền tố fk_, chk_, uq_, idx_.
- Kiểu dữ liệu: tiền dùng DECIMAL(15,2) và được làm tròn đến đồng khi tính thành tiền; số lượng dùng DECIMAL(12,2); thời gian dùng DATETIME theo giờ Việt Nam, vì PDO đặt time_zone +07:00 cho mỗi kết nối.
- Trạng thái và phân loại: lưu bằng ENUM với mã tiếng Anh (pending, approved…). Nhãn tiếng Việt nằm trong PHP, nên muốn đổi cách hiển thị thì không phải sửa dữ liệu.
- Mô tả: mỗi bảng và mỗi cột đều có COMMENT tiếng Việt. Tab Từ điển dữ liệu được sinh tự động từ các COMMENT này.
- Hành vi khi xóa: RESTRICT cho dữ liệu nghiệp vụ chính (36 khóa ngoại); CASCADE cho bảng chi tiết chỉ tồn tại cùng bảng cha (17); SET NULL cho cột ghi người thao tác và các liên kết phụ (12). Tài khoản, nông sản đã có đơn, RFQ và đơn hàng không bao giờ bị xóa hẳn mà chỉ bị khóa, ẩn hoặc chuyển trạng thái.
- Khóa ngoại kép: khi hai bảng con phải thuộc cùng một RFQ hoặc cùng một đơn, bảng con lưu thêm rfq_id hoặc order_id, và khóa ngoại hai cột trỏ tới UNIQUE (id, rfq_id) hoặc (id, order_id) của bảng cha. Database tự chặn mọi dòng lệch; PHP chỉ cần chép đúng giá trị từ bảng cha.
- Khóa ngoại có CHECK: 5 khóa ngoại có cột nằm trong CHECK (orders.quotation_id, order_details.quotation_item_id, order_details.surplus_id, favorites.product_id, favorites.supplier_id) dùng RESTRICT cả khi xóa lẫn khi sửa. MySQL 8 không cho cột vừa nằm trong CHECK vừa thuộc khóa ngoại có hành động CASCADE hay SET NULL, và MariaDB cũng từ chối ON UPDATE CASCADE trong trường hợp này. Nếu cho xóa hẳn một nông sản chưa có đơn, PHP xóa lượt yêu thích của nó trước, trong cùng transaction.
- Địa chỉ: mọi bảng có địa chỉ lưu khóa ngoại tới provinces cộng một cột address_line (số nhà, đường, xã/phường); riêng rfqs và orders dùng delivery_province_id và delivery_address_line. Hóa đơn lưu địa chỉ đầy đủ đã ghép sẵn vì là bản chụp.
- Ba file SQL: database.sql tạo bảng; init.sql nạp dữ liệu khởi tạo bắt buộc (3 vai trò, 34 tỉnh/thành, 17 danh mục, 14 khối nội dung trang chủ, 1 tài khoản admin); seed.sql nạp dữ liệu demo và import lại được bất cứ lúc nào mà không đụng tới dữ liệu khởi tạo.
- Không dùng trigger, stored procedure, event hay view. Hosting dùng chung thường không cấp các quyền này, và để toàn bộ nghiệp vụ trong PHP thì dễ đọc, dễ chấm hơn.

### 1.2. Bảng, chức năng và mức ưu tiên

Mỗi bảng gắn với use case và mức ưu tiên ở mục 5.6 tài liệu Giai đoạn 1: 21 bảng Bắt buộc, 6 bảng Nên có, 5 bảng Làm sau cùng.

|  | Bảng | Phục vụ chức năng | Mức ưu tiên
|  | roles, users | Đăng ký, đăng nhập, phân quyền, khóa tài khoản | Bắt buộc
|  | provinces | Địa chỉ, lọc theo khu vực, điểm khu vực khi gợi ý | Bắt buộc
|  | suppliers, buyers | Hồ sơ doanh nghiệp; duyệt nhà cung cấp | Bắt buộc
|  | buyer_addresses | Địa chỉ nhận hàng khi đặt hàng và tạo RFQ | Bắt buộc
|  | categories | Danh mục hai cấp, lọc Marketplace | Bắt buộc
|  | products, product_images | Nông sản, ảnh, tồn kho và giữ chỗ | Bắt buộc
|  | bulk_prices | Giá bậc thang | Nên có
|  | surplus_products | Chợ dư thừa | Nên có
|  | seasonal_supplies | Nguồn cung mùa vụ | Nên có
|  | rfqs, rfq_items, rfq_suppliers | RFQ, dòng RFQ, lời mời báo giá | Bắt buộc
|  | quotations, negotiation_histories, quotation_items | Báo giá và thương lượng | Bắt buộc
|  | carts, cart_items | Giỏ hàng | Bắt buộc
|  | orders, order_details, order_status_histories | Đơn hàng và dòng thời gian của đơn | Bắt buộc
|  | payments | Thanh toán: COD ở mức Bắt buộc, chuyển khoản và trực tuyến mô phỏng ở mức Nên có | Bắt buộc
|  | invoices | Hóa đơn | Nên có
|  | reviews | Đánh giá nhà cung cấp | Nên có
|  | notifications | Thông báo | Nên có
|  | comments, favorites, messages | Bình luận, yêu thích, nhắn tin | Làm sau cùng
|  | activity_logs | Nhật ký hoạt động: ghi từ Giai đoạn 3, trang xem nhật ký làm sau cùng | Làm sau cùng
|  | site_contents | Nội dung trang chủ: trước khi có trang quản trị, trang chủ đọc nội dung do init.sql nạp | Làm sau cùng

Không bảng nào được thêm chỉ để phục vụ một chức năng phụ. 5 bảng ở mức Làm sau cùng đều là bảng lá: không bảng nào khác có khóa ngoại trỏ tới chúng, nên làm các chức năng này muộn cũng không phải sửa lược đồ. Lược đồ vẫn tạo đủ 32 bảng ngay từ đầu để ERD và từ điển dữ liệu không phải đổi về sau.

### 1.3. Quy tắc do PHP bảo đảm

Database tự chặn mọi quy tắc viết được bằng khóa ngoại, UNIQUE hoặc CHECK. Các quy tắc dưới đây cần đọc nhiều dòng hoặc nhiều bảng nên do PHP bảo đảm trong transaction; mỗi quy tắc có hàm mẫu trong tests/lib/nghiep_vu.php và phép kiểm thử tự động.

|  | Quy tắc | Vì sao database không tự chặn | Hàm PHP | Kiểm thử
|  | Dòng đơn RFQ trỏ tới dòng báo giá của đúng báo giá, đúng vòng được chấp nhận, cùng số lượng và đơn giá | Khóa ngoại kép chỉ bảo đảm "cùng báo giá", không bảo đảm "đúng vòng" | accept_quotation() gọi order_quotation_line_errors() trước khi commit | Kịch bản 10, verify_db.php
|  | current_round là vòng có điều khoản mới nhất; các vòng liên tục từ 1 | Cần so sánh nhiều dòng | negotiate() ghi vòng mới và đổi current_round trong cùng transaction | Kịch bản 10, verify_db.php
|  | Buyer có địa chỉ thì có đúng một địa chỉ mặc định | UNIQUE không đếm được "đúng một" | add_address(), set_default_address(), delete_address() khóa dòng buyers trước | Kịch bản 9, 11, verify_db.php
|  | Tối đa một đợt dư thừa chưa kết thúc; số dư chưa bán dành riêng cho đợt | Phụ thuộc thời gian và nhiều bảng | create_surplus(), supplier_set_stock(), accept_quotation() | Kịch bản 3, 8, verify_db.php
|  | Mỗi tài khoản có đúng một hồ sơ theo vai trò | Hồ sơ nằm ở hai bảng khác nhau | Đăng ký tạo users và hồ sơ trong một transaction (Giai đoạn 3) | verify_db.php
|  | Mọi lần thanh toán dùng phương thức chọn khi đặt hàng | So sánh hai bảng | payment_for_attempt() | verify_db.php
|  | Chỉ Buyer của đơn đã hoàn thành được đánh giá | Người viết và trạng thái nằm ở bảng orders | create_review() | Kịch bản 9

## 2. ERD tổng thể và ERD theo nhóm

ERD tổng thể dưới đây vẽ cả 32 bảng, mỗi bảng đúng một lần, cùng đủ 65 khóa ngoại; để vừa một trang, mỗi bảng chỉ hiện khóa chính và các cột khóa ngoại. Sáu ERD nhóm ở mục 2.1 đến 2.6 hiện đủ cột; bảng của nhóm khác được vẽ nét đứt, tên ghi "tham chiếu, nhóm N" và chỉ giữ khóa chính. Cột chú thích của ERD nhóm ghi khóa ngoại kép (FK kép), cột khóa ngoại được NULL, các UNIQUE nhiều cột, và đích của khóa ngoại tới users hoặc provinces khi sơ đồ không vẽ đường đó.

Ký hiệu chân chim: hai gạch là đúng một, vòng tròn kèm gạch là không hoặc một, vòng tròn kèm chân chim là không hoặc nhiều; ERD tổng thể vẽ khóa ngoại được NULL bằng nét đứt, có chú giải ngay trong hình. Mọi sơ đồ được sinh tự động từ lược đồ đã import, nên khớp từng cột với database.sql. Thư mục database/erd có ảnh PNG, mã Mermaid (.mmd) và file erd-tong-the.drawio đủ mọi cột, mở bằng draw.io (diagrams.net) để chỉnh sửa trực tiếp.

ERD tổng thể và các ERD nhóm là hai cách trình bày của cùng một database, cùng sinh từ database.sql: bản tổng thể có mỗi bảng đúng một lần, bản nhóm thêm các bảng tham chiếu rút gọn để dễ đọc. tests/verify_erd.php đối chiếu cả ba dạng file (draw.io, Graphviz, Mermaid) với database: từng bảng, từng cột, từng đường nối và ký hiệu bội số.



### 2.1. Nhóm 1 – Tài khoản và địa lý

users là gốc của mọi tài khoản. suppliers và buyers nối 1–1 với users, nên mỗi tài khoản chỉ mang một vai trò. Việc duyệt hồ sơ nằm ở suppliers, còn việc khóa tài khoản nằm ở users.



### 2.2. Nhóm 2 – Danh mục, nông sản, nguồn cung

products là trung tâm của nhóm: ảnh, bậc giá và các đợt dư thừa đều là bảng con của nó. Nguồn cung mùa vụ đứng riêng vì chưa có hàng, và chỉ nối sang products khi đã thu hoạch, qua cột converted_product_id. products và surplus_products có thêm cột reserved_quantity lưu số đang giữ chỗ cho đơn chờ xác nhận.



### 2.3. Nhóm 3 – RFQ, báo giá, thương lượng

Mỗi báo giá có nhiều vòng trong negotiation_histories, và điều khoản từng dòng của mỗi vòng nằm trong quotation_items. Hai bảng này lưu thêm rfq_id: ba khóa ngoại kép buộc vòng thương lượng, dòng báo giá và dòng RFQ thuộc cùng một RFQ. rfq_suppliers vừa là danh sách lời mời, vừa là điều kiện để Supplier được xem RFQ.



### 2.4. Nhóm 4 – Giỏ hàng, đơn hàng, thanh toán

orders nối với quotations theo quan hệ 0..1 – 0..1: CHECK buộc đơn tạo từ RFQ có quotation_id và đơn từ giỏ hàng để trống cột này; dòng đơn cũng vậy với quotation_item_id và surplus_id, theo price_type. Một đơn có nhiều lần thanh toán nhưng tối đa một hóa đơn, gắn với lần thanh toán thành công; khóa ngoại kép (payment_id, order_id) bảo đảm lần thanh toán đó thuộc chính đơn này. Hóa đơn của đơn bị hủy chuyển sang trạng thái voided chứ không bị xóa.



### 2.5. Nhóm 5 – Tương tác

reviews gắn 1–1 với orders nên mỗi đơn tối đa một đánh giá; PHP chỉ cho Buyer của đơn đánh giá khi đơn đã hoàn thành, và reviews không lưu buyer_id vì suy ra được từ đơn. favorites có CHECK buộc mỗi lượt yêu thích trỏ tới đúng một nông sản hoặc một nhà cung cấp. Thông báo và tin nhắn trỏ về users.



### 2.6. Nhóm 6 – Quản trị

activity_logs ghi thao tác của người dùng; user_id được NULL khi người thực hiện là khách hoặc hệ thống. site_contents chứa nội dung trang chủ do Admin quản lý, updated_by ghi Admin sửa gần nhất. Hai bảng chỉ trỏ tới users và không bảng nào trỏ tới chúng.



## 3. Các quan hệ quan trọng

Trong 65 khóa ngoại có 7 quan hệ 1–1 và 58 quan hệ 1–n; 19 khóa ngoại cho phép NULL, tức là liên kết không bắt buộc; 4 khóa ngoại là khóa ngoại kép hai cột. Bảng dưới đây chỉ gồm những quan hệ chi phối nghiệp vụ; danh sách đầy đủ nằm ở cuối tab Từ điển dữ liệu.

|  | Quan hệ | Bản số | Quy tắc được bảo đảm
|  | users – suppliers, users – buyers | 1 – 1 (UNIQUE user_id) | Mỗi tài khoản mang một vai trò (BR01)
|  | suppliers – products | 1 – n | Supplier chỉ quản lý nông sản của mình (BR04)
|  | products – bulk_prices | 1 – n, UNIQUE (product_id, min_quantity) | Không có hai bậc cùng ngưỡng (BR06)
|  | products – surplus_products | 1 – n | Nhiều đợt theo thời gian, tối đa một đợt chưa kết thúc, kiểm tra trong PHP (BR09)
|  | rfqs – rfq_items | 1 – n | Một RFQ nhiều dòng; fulfilled_quantity theo dõi phần đã chốt, CHECK không vượt quantity (BR20)
|  | rfqs – suppliers qua rfq_suppliers | n – n, UNIQUE (rfq_id, supplier_id) | Chỉ Supplier được mời mới xem và báo giá (BR15)
|  | rfqs – quotations | 1 – n, UNIQUE (rfq_id, supplier_id) | Nhiều báo giá cho một RFQ, mỗi Supplier một báo giá (BR15)
|  | quotations – negotiation_histories – quotation_items | 1 – n – n, UNIQUE (quotation_id, round_no) | Mỗi vòng là một dòng lịch sử, không ghi đè (BR17); CHECK: sự kiện kết thúc (chấp nhận, từ chối, rút) không có số vòng
|  | negotiation_histories, rfq_items – quotation_items | Khóa ngoại kép (negotiation_id, rfq_id) và (rfq_item_id, rfq_id) | Dòng báo giá chỉ trỏ tới dòng RFQ của chính RFQ đang thương lượng
|  | quotations – orders | 0..1 – 0..1 (UNIQUE quotation_id) | Một báo giá được chấp nhận tạo đúng một đơn (BR20); CHECK: chỉ đơn nguồn rfq có quotation_id
|  | quotation_items – order_details | 0..1 – n (quotation_item_id cho phép NULL) | Dòng đơn từ RFQ trỏ về điều khoản của vòng được chấp nhận (mục 3.1); CHECK theo price_type; PHP kiểm tra dòng báo giá thuộc đúng báo giá và đúng vòng được chấp nhận của đơn (mục 1.3)
|  | orders – order_details | 1 – n | Dòng đơn giữ bản chụp tên, đơn vị, giá (BR23); một nông sản có thể có hai dòng khi tách giá dư thừa (BR10)
|  | orders – payments – invoices | 1 – n và 1 – 0..1 | Nhiều lần thanh toán, tối đa một hóa đơn; khóa ngoại kép (payment_id, order_id) buộc hóa đơn gắn với lần thanh toán của chính đơn; hóa đơn của đơn bị hủy chuyển voided (BR30)
|  | orders – reviews | 1 – 0..1 (UNIQUE order_id) | Mỗi đơn tối đa một đánh giá, do chính Buyer của đơn viết (BR31)
|  | products, suppliers – favorites | 0..1 – n (hai cột được NULL) | CHECK: mỗi lượt yêu thích trỏ tới đúng một nông sản hoặc một nhà cung cấp
|  | categories – categories | 1 – n, tự tham chiếu | Danh mục hai cấp
|  | comments – comments | 1 – n, tự tham chiếu | Trả lời bình luận

### 3.1. Chuỗi RFQ → báo giá → đơn hàng

Sơ đồ dưới là sơ đồ rút gọn, tiêu đề ghi rõ điều đó: chỉ giữ các cột tạo nên chuỗi liên kết, đủ cột xem ở ERD nhóm 3 và 4. Sơ đồ được sinh từ cùng lược đồ với các ERD khác, và script sinh sơ đồ dừng lại nếu một cột trong đó không còn trong database, nên hai bản không thể lệch nhau. Đường quotation_items – products không vẽ cho sơ đồ khỏi cắt nhau; cột product_id ghi "→ products".

Đọc từ trên xuống: một RFQ có nhiều dòng (rfq_items) và nhiều báo giá; mỗi báo giá có nhiều vòng (negotiation_histories); mỗi vòng có các dòng điều khoản (quotation_items), mỗi dòng trỏ về một dòng RFQ của cùng RFQ nhờ khóa ngoại kép. Khi Buyer chấp nhận, vòng cuối sinh ra một đơn (orders.quotation_id) với các dòng đơn trỏ về đúng dòng điều khoản (order_details.quotation_item_id).



Ví dụ trong góp ý, đã chạy thật bằng tests/scenarios.php (kịch bản 4): RFQ cần 500 kg cà chua, 300 kg khoai tây, 200 kg hành tây; A báo giá cà chua và khoai tây, B báo giá khoai tây và hành tây.

|  | Dòng RFQ | Cần | Báo giá A, vòng 1 | Báo giá B, vòng 3 | Dòng đơn sinh ra | fulfilled_quantity
|  | Cà chua | 500 kg | 500 kg × 12.500 đ, liên kết nông sản cà chua beef |  | Đơn của A, trừ kho 500 kg | 500
|  | Khoai tây | 300 kg | 200 kg × 9.000 đ, không liên kết | 100 kg × 8.800 đ, liên kết khoai tây | Đơn của A (200 kg) và đơn của B (100 kg) | 300
|  | Hành tây | 200 kg |  | 200 kg × 10.800 đ, liên kết hành tây | Đơn của B, trừ kho 200 kg | 200

Vòng 1 và 2 của B (150 kg khoai tây, rồi Buyer trả giá còn 100 kg) vẫn được giữ trong quotation_items để xem lại lịch sử, nhưng không dòng đơn nào trỏ tới; chỉ vòng cuối được chấp nhận mới sinh dòng đơn. Khi chấp nhận, transaction khóa các dòng RFQ, kiểm tra quantity − fulfilled_quantity rồi cộng fulfilled_quantity; ràng buộc CHECK fulfilled_quantity ≤ quantity là lớp chặn cuối. Khi hủy một đơn từ RFQ, hệ thống trừ lại fulfilled_quantity theo quotation_item_id của từng dòng đơn.

## 4. Chuẩn hóa

Lược đồ đạt dạng chuẩn 3 (3NF): mỗi bảng có khóa chính đơn, không có nhóm lặp, và mọi cột phụ thuộc trực tiếp vào khóa chính. Một vài ví dụ:

- reviews không lưu buyer_id hay supplier_id, vì hai giá trị này suy ra được từ đơn hàng.
- bulk_prices không lưu ngưỡng kết thúc của bậc, vì ngưỡng này suy ra từ bậc kế tiếp.
- quotations không chép điều khoản hiện hành; điều khoản được đọc từ vòng có số vòng bằng current_round.
- Trạng thái "sắp diễn ra, đang hiệu lực, đã kết thúc" của đợt dư thừa không được lưu mà suy ra từ thời gian và số lượng còn lại.

Có 6 nhóm cột được lưu sẵn một cách có chủ đích. Nhóm nào cũng có lý do nghiệp vụ, và luôn được cập nhật trong cùng transaction với dữ liệu gốc.

|  | Cột lưu sẵn | Vì sao lưu | Cách giữ đúng
|  | order_details: product_name, unit, unit_price, category_id; orders: receiver_name, receiver_phone, delivery_address_line | Đơn hàng là chứng từ, phải giữ đúng như lúc đặt dù nông sản hay địa chỉ thay đổi về sau | Chỉ ghi lúc tạo đơn, không bao giờ cập nhật theo bảng gốc
|  | invoices: các cột seller_ và buyer_ | Hóa đơn đã xuất không được thay đổi | Ghi một lần khi thanh toán thành công; khi đơn bị hủy chỉ đổi status sang voided
|  | orders.total_amount | Là số tiền cần thanh toán và là cơ sở của thống kê doanh thu | Bằng tổng line_total, tính trong transaction tạo đơn
|  | orders.payment_status | Lọc và hiển thị nhanh trên danh sách đơn | Cập nhật cùng lúc với bản ghi payments mới nhất
|  | suppliers.rating_avg, rating_count | Dùng để hiển thị, sắp xếp Marketplace và trong thuật toán gợi ý | Tính lại khi thêm, ẩn hoặc hiện lại đánh giá (BR32)
|  | products.stock_quantity, reserved_quantity; surplus_products.remaining_quantity, reserved_quantity; rfq_items.fulfilled_quantity | Kiểm tra "còn đặt được, còn chốt được bao nhiêu" ngay trong câu lệnh UPDATE có điều kiện, và để ràng buộc CHECK chặn ở tầng database | Cập nhật trong transaction đặt hàng, xác nhận, hủy đơn hoặc chấp nhận báo giá; tests/verify_db.php đối chiếu reserved_quantity với tổng các đơn chờ xác nhận

### 4.1. Cột số lượng và phương thức thanh toán

Số có thể đặt không được lưu mà tính từ hai cột của products; mỗi đợt dư thừa có ba cột số lượng với ý nghĩa riêng.

|  | Cột | Ý nghĩa | Thay đổi khi
|  | products.stock_quantity | Tồn kho thực tế, đã trừ các đơn đã xác nhận | Supplier sửa; xác nhận đơn từ giỏ hàng hoặc chấp nhận báo giá có liên kết nông sản (trừ); hủy đơn đã trừ kho (cộng lại)
|  | products.reserved_quantity | Tổng số lượng của các đơn Chờ xác nhận, gồm cả phần giá dư thừa | Đặt hàng (cộng); xác nhận, từ chối hoặc hủy đơn chờ xác nhận (trừ)
|  | Số có thể đặt (không lưu) | stock_quantity − reserved_quantity | Tính lại mỗi lần đọc
|  | surplus_products.surplus_quantity | Số lượng Supplier đưa vào đợt lúc tạo, không vượt số có thể đặt lúc đó | Không đổi sau khi tạo
|  | surplus_products.remaining_quantity | Phần của đợt chưa bán qua đơn đã xác nhận | Xác nhận đơn có dòng giá dư thừa (trừ); hủy đơn đã trừ kho (cộng lại)
|  | surplus_products.reserved_quantity | Phần của đợt đang giữ chỗ cho đơn Chờ xác nhận, luôn nằm trong products.reserved_quantity | Đổi cùng transaction với products.reserved_quantity

Số dư chưa bán (remaining_quantity − reserved_quantity) của đợt chưa kết thúc được dành riêng cho đợt: báo giá RFQ và việc Supplier giảm tồn kho không được lấn vào, nên số dư không bao giờ vượt tồn kho thực tế. Khi đợt hết hạn hoặc Supplier kết thúc sớm, phần chưa bán trở về tồn kho bán giá thường. Kịch bản 8 chạy thật trường hợp này.

orders.payment_method là phương thức Buyer chọn khi đặt hàng và không đổi sau đó. Mỗi bản ghi payments là một lần thanh toán, cột method của nó luôn bằng orders.payment_method; verify_db.php kiểm tra điều này.

## 5. Điều chỉnh so với Giai đoạn 1

Khi viết SQL, mình chỉnh 5 điểm so với mục 9.3 của tài liệu Giai đoạn 1 để lược đồ gọn và chặt chẽ hơn. Các quy tắc nghiệp vụ đã thống nhất không thay đổi. Sau góp ý ngày 04/12/2026, tài liệu Giai đoạn 1 đã được cập nhật theo đúng 5 điểm này (mục 7.5 và 9.3 của tài liệu đó).

|  | Điểm | Giai đoạn 1 | Giai đoạn 2 | Lý do
|  | Trạng thái tài khoản | Một trường gồm Chờ duyệt, Đang hoạt động, Bị từ chối, Bị khóa | users.status (active, locked) và suppliers.approval_status (pending, approved, rejected) | Duyệt là việc của hồ sơ, khóa là việc của tài khoản. Tách ra thì Admin khóa một Supplier đã duyệt mà không mất kết quả duyệt
|  | Điều khoản từng vòng | quotation_items có cột số vòng | quotation_items trỏ tới negotiation_histories.id | Mỗi dòng điều khoản gắn đúng một vòng bằng khóa ngoại, không cần khóa ghép (quotation_id, round_no)
|  | Người duyệt | approved_by | reviewed_by, reviewed_at | Ghi cả người từ chối, không chỉ người duyệt
|  | Tên cột MOQ | moq | min_order_qty | Rõ nghĩa hơn khi đọc code
|  | Trạng thái đợt dư thừa | Ba trạng thái ở mục 7.5, chưa chốt cách lưu | Không lưu; suy ra từ start_at, end_at, remaining_quantity, is_closed | Không cần cập nhật định kỳ, phù hợp vì XAMPP không có cron

## 6. Dữ liệu mẫu

init.sql chèn 69 dòng dữ liệu khởi tạo (3 vai trò, 34 tỉnh/thành, 17 danh mục, 14 khối nội dung trang chủ, 1 tài khoản admin). seed.sql chèn thêm 363 dòng demo, đủ 32 bảng, và import lại được nhiều lần: file chỉ xóa dữ liệu demo cũ, giữ nguyên dữ liệu khởi tạo. Mọi ngày giờ được tính tương đối theo lúc import, nên bất cứ khi nào demo cũng có đợt dư thừa đang chạy, RFQ còn hạn và đơn hàng trải trên 5 tháng gần nhất cho biểu đồ doanh thu. Danh sách tỉnh/thành là 34 đơn vị hành chính cấp tỉnh hiện hành, kèm miền Bắc, Trung, Nam.

### 6.1. Tài khoản demo

Mật khẩu chung của mọi tài khoản là Vuaso@123.

|  | Vai trò | Email | Dùng để thử
|  | Admin | admin@vuaso.vn | Toàn bộ chức năng quản trị; tài khoản này nằm trong init.sql. Bắt buộc đổi mật khẩu ngay khi đưa lên hosting
|  | Supplier | dongduong@vuaso.vn | Báo giá BG000001 đã qua 3 vòng; đơn DH000015 chờ đối soát chuyển khoản
|  | Supplier | hamthuan@vuaso.vn | Đơn DH000013 đang chuẩn bị; báo giá đã được chấp nhận ở RFQ000002
|  | Supplier | caibe@vuaso.vn | Đơn mới DH000017: 230 kg xoài tách thành 200 kg giá dư thừa và 30 kg giá bậc thang; đơn DH000018 bị hủy khi đang chuẩn bị, đã hoàn tiền và hủy hóa đơn
|  | Supplier | nongsanmienbac@vuaso.vn | Đơn mới DH000016 chờ xác nhận; lời mời báo giá RFQ000004
|  | Supplier | rauhuucocuchi@vuaso.vn | Đơn DH000014 đang giao; báo giá BG000002
|  | Supplier | mocchau@vuaso.vn | Đã từ chối đơn DH000011 và từ chối lời mời RFQ000001
|  | Supplier | gaost25@vuaso.vn | Có nguồn cung mùa vụ gạo ST25
|  | Supplier | caphekrongpac@vuaso.vn | Đang chờ duyệt, dùng để thử UC-A03
|  | Supplier | nongsanhaiduong@vuaso.vn | Đã bị từ chối kèm lý do
|  | Buyer | bepviet@vuaso.vn | RFQ000001 có 2 báo giá; giỏ hàng có sẵn cà chua giá dư thừa
|  | Buyer | xanhmart@vuaso.vn | Đơn DH000010 tạo từ RFQ000002, đã hoàn thành; đơn DH000018 đã thanh toán rồi bị nhà cung cấp hủy
|  | Buyer | anphat@vuaso.vn | RFQ000004 gửi mở, chấp nhận hàng loại 2
|  | Buyer | nhaminh@vuaso.vn | Đơn DH000009 hoàn thành nhưng chưa đánh giá
|  | Buyer | phoco@vuaso.vn | Bị khóa, dùng để thử BR03

### 6.2. Tình huống có sẵn để thử

- RFQ000001 của Nhà hàng Bếp Việt cần 500 kg cà chua và 200 kg rau muống. HTX Đơn Dương báo 300 kg cà chua, đã qua 3 vòng thương lượng. Trang trại Củ Chi báo 200 kg cà chua và 200 kg rau muống. Chấp nhận cả hai báo giá sẽ chốt đủ RFQ (BR20).
- Cà chua beef Đà Lạt dùng đúng bảng giá trong đề bài (15.000, 13.500, 12.000 đ/kg) và đang có đợt dư thừa giá 10.500 đ/kg, dù là hàng loại tiêu chuẩn.
- Cà rốt Đà Lạt loại 2 là hàng ngoại hình không đồng đều, có một đợt dư thừa sẽ bắt đầu sau 2 ngày.
- 18 đơn hàng trải đủ 7 trạng thái. Trong 10 đơn hoàn thành có 9 đánh giá, một đánh giá đã bị Admin ẩn nên không tính vào điểm.
- Hai đơn chờ xác nhận đang giữ chỗ: 1.000 kg hành tây (DH000016) và 230 kg xoài (DH000017). Vì vậy số lượng có thể đặt nhỏ hơn tồn kho: hành tây 3.000/4.000 kg, xoài 570/800 kg, và 200 kg của đợt dư thừa xoài đã được giữ chỗ hết.
- Đơn DH000017 tách 230 kg xoài thành 200 kg giá dư thừa 45.000 đ và 30 kg giá bậc 52.000 đ (BR10).
- Đơn DH000018: Buyer thanh toán trực tuyến, Supplier hủy khi đang chuẩn bị; thanh toán chuyển Đã hoàn tiền, hóa đơn chuyển Đã hủy.
- Đơn DH000006 có một lần thanh toán trực tuyến thất bại, sau đó thanh toán lại thành công.
- Dưa leo baby đã hết hàng; Ớt chuông Đà Lạt đang tạm ngừng bán.
- Ảnh nông sản trỏ tới thư mục assets/images/samples. Các file ảnh minh họa sẽ được thêm ở Giai đoạn 4; trước đó giao diện dùng ảnh thay thế.

## 7. Kiểm thử đã chạy

Cả ba file đã được import và kiểm tra trên hai hệ quản trị, bằng một tài khoản chỉ có quyền trên đúng một database như tài khoản hosting. Các phép kiểm tra dữ liệu chạy qua PDO, đúng cách website sẽ kết nối.

|  | Môi trường | Import 3 file SQL | Kiểm tra dữ liệu | Kiểm tra ràng buộc | 11 kịch bản nghiệp vụ | Kiểm tra dữ liệu sau kịch bản | Đối chiếu ERD
|  | MariaDB 10.11 | Đạt, kể cả import lại seed.sql lần hai | 65/65 | 25/25 | 83/83 | 65/65 | 18/18
|  | MySQL 8.0.46 | Đạt, kể cả import lại seed.sql lần hai | 65/65 | 25/25 | 83/83 | 65/65 | 18/18

XAMPP dùng MariaDB 10.4, đúng mức tối thiểu được hỗ trợ. Lược đồ và các script kiểm thử chỉ dùng tính năng có từ MariaDB 10.3 trở về trước; bộ kiểm thử đã chạy trên MariaDB 10.11 và MySQL 8.0.46 nhưng chưa chạy trên đúng MariaDB 10.4, nên chạy 4 script kiểm thử trên XAMPP là bước xác nhận cuối cùng.

Các phép kiểm tra tiêu biểu:

- password_verify() trả về đúng với mật khẩu demo và sai với mật khẩu khác; tiếng Việt đọc ra đúng qua PDO.
- Đơn giá của mọi dòng đơn khớp với thuật toán bậc giá ở mục 8.6 của Giai đoạn 1, tính theo tổng số lượng của nông sản trong đơn. Ví dụ trong đề bài cho kết quả: 80 kg → 15.000 đ, 100 kg → 13.500 đ, 500 kg → 12.000 đ.
- Phần dư thừa của dòng đơn bằng min(giá ưu đãi, giá bậc thang); phần vượt số dư tính giá bậc thang; số dư còn lại khớp lượng đã bán.
- reserved_quantity của nông sản và của đợt dư thừa bằng đúng tổng số lượng các đơn chờ xác nhận, và không vượt tồn kho hay số dư.
- Tổng đơn bằng tổng các dòng; số tiền thanh toán bằng tổng đơn; mỗi lần thanh toán thành công có đúng một hóa đơn; hóa đơn của đơn bị hủy ở trạng thái Đã hủy.
- Cặp trạng thái đơn – thanh toán của mọi đơn nằm trong bảng thống nhất ở mục 7.1 của Giai đoạn 1.
- Trạng thái báo giá khớp với bên đang được chờ phản hồi; số lượng đã chốt của mọi dòng RFQ khớp với các báo giá đã chấp nhận, trừ các đơn đã hủy.
- Trạng thái cuối trong lịch sử đơn bằng trạng thái đơn; cờ đã trừ kho khớp với trạng thái.
- Vòng thương lượng, dòng báo giá và dòng RFQ luôn cùng một RFQ; hóa đơn gắn với lần thanh toán của chính đơn; mọi lần thanh toán dùng đúng phương thức Buyer chọn khi đặt hàng.
- Hồ sơ Supplier, Buyer khớp vai trò của tài khoản; Buyer có địa chỉ thì có đúng một địa chỉ mặc định; số dư chưa bán của đợt chưa kết thúc không vượt số có thể đặt của nông sản.
- Máy chủ là MariaDB 10.4+ hoặc MySQL 8.0.16+ và database có đủ 34 ràng buộc CHECK.
- Các vòng của mỗi báo giá liên tục từ 1 đến current_round, mỗi vòng có điều khoản; sự kiện kết thúc không có điều khoản và khớp trạng thái báo giá.
- Dòng đơn RFQ trỏ tới dòng báo giá của đúng báo giá, đúng vòng được chấp nhận, cùng số lượng và đơn giá; mỗi dòng điều khoản của vòng đó có đúng một dòng đơn.
- Database tự chặn 23 thao tác sai. 11 thao tác có từ trước: đánh giá 6 sao, tồn kho âm, xóa danh mục đang có nông sản, đánh giá lần hai cho cùng đơn, email trùng, hai báo giá của cùng nhà cung cấp cho một RFQ, giữ chỗ vượt tồn kho, giảm tồn kho xuống dưới số đang giữ chỗ, giữ chỗ số dư vượt số dư còn lại, số lượng đã chốt vượt yêu cầu, hóa đơn thứ hai cho cùng đơn. 10 thao tác mới theo góp ý ERD: dòng báo giá trỏ tới dòng RFQ khác, dòng báo giá hoặc vòng thương lượng khai sai RFQ (2 trường hợp), đơn từ giỏ hàng gắn báo giá, đơn từ RFQ thiếu báo giá, dòng giá báo giá thiếu dòng báo giá, dòng giá dư thừa thiếu đợt dư thừa, hóa đơn dùng lần thanh toán của đơn khác, lượt yêu thích có cả hai đối tượng hoặc không có đối tượng nào (2 trường hợp). 2 thao tác theo góp ý hoàn thiện: sự kiện chấp nhận mang số vòng, vòng trả giá không có số vòng.
- Câu lệnh giữ chỗ và trừ kho có điều kiện cập nhật 1 dòng khi đủ hàng và 0 dòng khi thiếu hàng, đúng ý đồ của BR08 và BR24.

Mười một kịch bản nghiệp vụ trong tests/scenarios.php chạy trên database thật, mỗi kịch bản ứng với một điểm góp ý (kịch bản 8, 9 theo góp ý ERD; 10, 11 theo góp ý hoàn thiện):

|  | Kịch bản | Góp ý | Kết quả chính
|  | 1. Giữ chỗ tồn kho | 2.1 | Tồn 100 kg: A đặt 80 kg; B đặt 80 kg bị chặn, chỉ đặt được 20 kg; số liệu sau xác nhận, từ chối, hủy đúng từng bước
|  | 2. Hai Buyer đặt cùng lúc | 2.1 | Hai tiến trình PHP thật: đúng một đơn 80 kg, tiến trình sau chờ khóa rồi nhận "chỉ còn có thể đặt 20 kg"; cách làm sai (đọc rồi mới ghi) bị ràng buộc CHECK chặn
|  | 3. Giá dư thừa | 2.4 | Mua 150 kg: 100 kg × 10.000 + 50 kg × 12.000 = 1.600.000 đ, đơn lưu 2 dòng
|  | 4. RFQ 3 dòng, 2 nhà cung cấp | 2.5 | Chốt A rồi B được 500/300/200 và RFQ Đã chốt đủ; B 150 kg bị chặn; hủy đơn B trừ lại số đã chốt
|  | 5. Hủy đơn, thanh toán, hóa đơn | 2.2, 2.3, 2.6 | Bảng quyền hủy 11 trường hợp × 3 vai trò; mỗi đơn tối đa một hóa đơn; hủy đơn đã thanh toán thì hoàn tiền và hủy hóa đơn
|  | 6. RFQ hết hạn | Mục 7 | Chấp nhận và trả giá bị chặn ngay sau hạn; request kế tiếp chuyển RFQ sang Hết hạn đúng một lần
|  | 7. Chấm điểm gợi ý | Mục 8 | A = 88,43, làm tròn 88,4; B = 76,0
|  | 8. Số dư không vượt tồn kho | ERD 1.4 | Đợt 100 kg trên tồn 500 kg: báo giá 450 kg bị chặn, 400 kg được chấp nhận; Supplier không giảm được tồn kho xuống 50 kg; Buyer mua 100 kg đều ở giá dư thừa, Buyer khác hết hàng; kết thúc đợt sớm thì giảm được tồn kho
|  | 9. Địa chỉ mặc định, quyền đánh giá | ERD 2.2, 2.6 | Luôn đúng một địa chỉ mặc định, không chọn được địa chỉ của Buyer khác; Buyer khác và đơn chưa hoàn thành không đánh giá được; Admin ẩn đánh giá thì điểm tính lại về 4,7 từ 3 đánh giá
|  | 10. Dòng đơn đúng báo giá và vòng | 2.2, 2.3 | Ba vòng rồi chấp nhận: đơn có 2 dòng cùng trỏ tới vòng 3; sự kiện chấp nhận không có số vòng; trả giá sau khi chấp nhận bị chặn; database nhận dòng đơn trỏ sang vòng 1 hoặc sang báo giá khác, hàm kiểm tra của PHP phát hiện cả hai
|  | 11. Địa chỉ mặc định | 2.4 | Địa chỉ đầu tiên tự thành mặc định; đổi và xóa mặc định luôn còn đúng một mặc định; hai tiến trình PHP đổi mặc định cùng lúc: cách sai để lại 2 mặc định, set_default_address() để lại đúng 1 vì request sau chờ request trước commit

Sau 11 kịch bản, verify_db.php vẫn đạt 65/65, tức các hàm nghiệp vụ mẫu giữ đúng mọi bất biến của dữ liệu. Các hàm này nằm trong tests/lib/nghiep_vu.php và sẽ được chuyển vào includes/ ở Giai đoạn 7 và 8.

tests/verify_erd.php đối chiếu ERD với database: file draw.io (32 bảng, 357 dòng cột, 65 đường nối), file Graphviz của ảnh ERD tổng thể và 7 sơ đồ Mermaid, kết quả 18/18. Khi cài 7 lỗi cố ý vào bản sao ERD (đổi ký hiệu bội số, xóa đường nối, bỏ ký hiệu UK), script báo đủ cả 7.

Năm điểm cần nhớ khi viết code ở các giai đoạn sau:

- MySQL 8 báo vi phạm CHECK bằng mã lỗi 3819 (SQLSTATE HY000), còn MariaDB dùng mã 4025 (SQLSTATE 23000). PHP sẽ xử lý cả hai.
- MySQL 8 bật ONLY_FULL_GROUP_BY, nên mọi truy vấn GROUP BY phải liệt kê đủ các cột không tổng hợp. Các truy vấn thống kê mẫu đã chạy được ở chế độ này.
- Mọi transaction ghi nhiều bảng khóa dòng theo cùng một thứ tự: RFQ → báo giá → dòng RFQ → đơn → nông sản → đợt dư thừa, để hai request không chờ nhau vòng tròn (deadlock).
- Khóa ngoại kép báo lỗi 1452 nếu rfq_id hoặc order_id bị chép sai. PHP luôn lấy hai giá trị này từ dòng cha đã khóa trong cùng transaction, nên lỗi chỉ xuất hiện khi code sai.
- Các quy tắc ở mục 1.3 do PHP bảo đảm: hàm ghi dữ liệu liên quan phải gọi đúng hàm kiểm tra trong cùng transaction, ví dụ accept_quotation() gọi order_quotation_line_errors() trước khi commit.

## 8. Cài đặt database trên XAMPP

Cả quá trình mất khoảng 2 phút và chỉ dùng phpMyAdmin có sẵn trong XAMPP.

- Mở XAMPP Control Panel, bấm Start cho Apache và MySQL.
- Vào http://localhost/phpmyadmin, chọn New, đặt tên database là agri_b2b, chọn collation utf8mb4_unicode_ci rồi bấm Create.
- Chọn database agri_b2b, mở tab Import, chọn file database/database.sql và bấm Import. Kết quả đúng là có 32 bảng.
- Vẫn ở database agri_b2b, import file database/init.sql: dữ liệu khởi tạo bắt buộc gồm vai trò, 34 tỉnh/thành, danh mục, nội dung trang chủ và tài khoản admin.
- Import tiếp file database/seed.sql nếu muốn có dữ liệu demo.
- Kiểm tra nhanh: mở tab SQL và chạy SELECT email FROM users;. Kết quả đúng là 15 tài khoản, hoặc chỉ 1 tài khoản admin nếu bỏ qua seed.sql.
- Muốn xem ERD ngay trong phpMyAdmin: chọn database, mở menu More, chọn Designer.
- Muốn đưa dữ liệu demo về ban đầu: import lại seed.sql; file tự xóa dữ liệu demo cũ và giữ dữ liệu khởi tạo. Muốn tạo lại toàn bộ: import lại database.sql, init.sql rồi seed.sql.
- (Tùy chọn) Chạy kiểm thử bằng PHP của XAMPP, trong thư mục dự án: C:\xampp\php\php.exe tests\verify_db.php "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root "". Làm tương tự với tests\constraints.php, tests\scenarios.php và tests\verify_erd.php; scenarios.php ghi thêm dữ liệu thử, nên import lại seed.sql sau khi chạy.

Nếu bước 3 báo lỗi "#1046 No database selected", tức là bạn đang import khi chưa chọn database: hãy bấm vào agri_b2b ở cột bên trái rồi import lại.

## 9. Yêu cầu đưa website lên tên miền

Yêu cầu mới là website phải chạy được trên một tên miền thật, không chỉ trên localhost. Lộ trình có thêm Giai đoạn 13 – Triển khai. Từ giờ, mọi phần mã đều được viết sao cho cùng một bộ code chạy được cả trên XAMPP lẫn trên hosting.

### 9.1. Đã áp dụng trong Giai đoạn 2

- File SQL không chứa CREATE DATABASE, USE, trigger, procedure, event, view hay DEFINER. Nhờ đó import được bằng phpMyAdmin của hosting, nơi tên database thường có tiền tố do hosting đặt.
- Máy chủ database phải là MariaDB 10.4+ hoặc MySQL 8.0.16+. Câu SELECT đầu database.sql đọc information_schema.CHECK_CONSTRAINTS, nên trên MySQL 5.7 việc import dừng ngay với lỗi #1109 trước khi tạo bảng nào; trường hợp này đã được giả lập trên MariaDB và MySQL 8.
- Collation utf8mb4_unicode_ci dùng được trên cả MySQL và MariaDB, nên dữ liệu chuyển qua lại giữa XAMPP và hosting mà không lỗi.
- Đã import thử bằng tài khoản chỉ có quyền trên một database, giống tài khoản hosting.
- Giờ Việt Nam được đặt theo từng kết nối, không phụ thuộc múi giờ của máy chủ hosting.

### 9.2. Sẽ áp dụng từ Giai đoạn 3

|  | Khác biệt giữa localhost và hosting | Cách xử lý trong code
|  | Địa chỉ gốc khác nhau: http://localhost/agri-b2b/ và https://tên-miền/ | Hằng BASE_URL trong cấu hình; mọi link, ảnh, form và lời gọi AJAX đều được tạo qua một hàm url()
|  | Thông tin kết nối database khác nhau | config/config.php đọc file config.local.php riêng của từng máy; có kèm file mẫu config.sample.php
|  | Lỗi PHP có thể lộ ra người xem | Chế độ production tắt display_errors và ghi lỗi vào file log riêng
|  | Hosting chạy Linux nên phân biệt chữ hoa, chữ thường trong tên file | Mọi tên file và thư mục viết thường, nối bằng dấu gạch ngang
|  | Website chạy qua HTTPS | Cookie phiên bật Secure khi có HTTPS; .htaccess chuyển http sang https ở production
|  | Thư mục uploads | Kiểm tra quyền ghi; .htaccess chặn chạy file PHP bên trong uploads
|  | Phiên bản PHP khác nhau | Bản XAMPP mới nhất dùng PHP 8.2 (Apache Friends), còn hosting miễn phí có thể đã lên PHP 8.4; code chỉ dùng cú pháp chạy được từ PHP 8.0
|  | Mật khẩu demo đã công khai trong tài liệu | Đổi mật khẩu admin ngay sau khi import trên hosting; Giai đoạn 13 có bước kiểm tra việc này

### 9.3. Phương án hosting và tên miền

|  | Phương án | Chi phí | Điểm cần biết
|  | Hosting miễn phí InfinityFree, dùng tên miền con miễn phí của họ | 0 đ | Có PHP, MySQL, .htaccess, SSL miễn phí và cho trỏ tên miền riêng; không có email; tài nguyên có giới hạn; tài khoản mới có thể mất tới 72 giờ để chạy ổn định (TechRadar). Máy chủ miễn phí đã lên PHP 8.4 (diễn đàn InfinityFree). Cơ sở dữ liệu là MariaDB 10.4, đúng mức tối thiểu của đồ án (diễn đàn InfinityFree, 07/2024); cần xem lại phiên bản trong phpMyAdmin khi tạo tài khoản
|  | Tên miền .id.vn, trỏ về hosting ở trên | Miễn phí nếu đủ điều kiện | Dành cho công dân Việt Nam từ đủ 18 đến 23 tuổi, xác thực eKYC bằng CCCD gắn chip, mỗi CCCD được một tên miền miễn phí (Quasa). Thời gian miễn phí tăng từ 2 lên 3 năm, áp dụng từ 01/01/2027 (Việt Nam News)
|  | Hosting trả phí trong nước kèm tên miền .vn hoặc .com | Theo bảng giá nhà cung cấp | Ổn định và nhanh hơn khi demo trước hội đồng; hỏi rõ phiên bản database trước khi mua vì máy chủ cũ có thể vẫn chạy MySQL 5.7 (tài liệu cPanel)

Đề xuất: dùng InfinityFree với tên miền con miễn phí để sớm có đường dẫn nộp bài mà không tốn chi phí. Nếu trong nhóm có thành viên đủ điều kiện, đăng ký thêm một tên miền .id.vn và trỏ về cùng hosting. Phần mã không phụ thuộc vào lựa chọn này.

### 9.4. Giai đoạn 13 – Triển khai

- Tạo tài khoản hosting và database; ghi lại host, tên database, user và mật khẩu. Bạn tự đăng ký và nhập mật khẩu; mình hướng dẫn từng bước.
- Import database.sql rồi init.sql bằng phpMyAdmin của hosting; seed.sql chỉ import khi muốn có dữ liệu demo để chấm. Không tải thư mục tests lên hosting.
- Tải mã nguồn lên thư mục gốc website (htdocs hoặc public_html) qua File Manager hoặc FTP.
- Tạo config.local.php với thông tin database và BASE_URL theo tên miền, đặt chế độ production.
- Bật SSL và kiểm tra trang tự chuyển sang https.
- Đăng nhập admin và đổi mật khẩu.
- Chạy danh sách kiểm tra trên tên miền: đăng ký, đăng nhập 3 vai trò, đặt hàng, RFQ, thanh toán mô phỏng, tải ảnh lên, thông báo.

Theo góp ý về phạm vi, các bước 1 đến 6 được chạy thử một lần ngay sau Giai đoạn 8, khi luồng mua bán đã chạy trọn, để phát hiện sớm lỗi riêng của hosting.

Câu hỏi mở: nhóm đã có hosting hoặc tên miền chưa, hay dùng phương án đề xuất ở trên?

## Nguồn tham khảo

- Chi tiết 34 đơn vị hành chính cấp tỉnh từ 12/6/2025 – Thư viện Nhà đất, dùng cho bảng provinces
- New XAMPP release 8.2.12, 8.1.25 and 8.0.30 – Apache Friends
- InfinityFree web hosting review – TechRadar, cập nhật 11/5/2026
- How can I check my PHP version and Laravel 13 compatibility? – diễn đàn InfinityFree, 24/10/2026
- Tên miền .id.vn miễn phí 2 năm – Quasa, 3/11/2026
- Việt Nam extends free .id.vn, .biz.vn domain fees to three years – Việt Nam News, 17/10/2026
- MariaDB 10.6+ Or MySQL 8.0+ Required. Your current version is MariaDB 10.4 – diễn đàn InfinityFree
- Supported MySQL/MariaDB Versions – cPanel