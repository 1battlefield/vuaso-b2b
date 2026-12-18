# VựaSố – Giai đoạn 4: Trang chủ và Marketplace

·

## Tóm tắt

Giai đoạn 4 hoàn thành ngày 10/12/2026: khách chưa đăng nhập đã tìm, lọc, xem chi tiết và tính giá nông sản, xem chợ dư thừa, lịch mùa vụ và hồ sơ nhà cung cấp, tất cả đọc dữ liệu thật trong database. Không đổi lược đồ database, nên website đang chạy chỉ cần tải đè file mới.

- 7 trang mới: marketplace/, marketplace/product.php, marketplace/price.php (JSON), surplus/, seasonal/, suppliers/ và suppliers/view.php; trang chủ có thêm 5 khối.
- Bộ lọc Marketplace đổi kết quả bằng AJAX, không tải lại trang; URL đổi theo nên chia sẻ link và nút Back đều đúng. Tắt JavaScript thì form vẫn chạy bằng GET.
- Giá tính ở server theo đúng mục 8.6 tài liệu Giai đoạn 1: bậc giá theo tổng số lượng, phần dư thừa tách dòng (BR10), gợi ý lên bậc kế tiếp khi tổng tiền không tăng.
- 25 ảnh minh họa nông sản dạng SVG hẹn từ Giai đoạn 2 đã có trong assets/images/samples.
- Thêm 104 kiểm tra trong tests/catalog_test.php, 21 kiểm tra HTTP trong web_test.php và 28 kiểm tra trên trình duyệt thật; mọi bộ kiểm thử cũ vẫn đạt trên MariaDB 10.11 và MySQL 8.0.46.

|  | Bộ kiểm thử | Kết quả
|  | catalog_test.php (mới) | 104/104 trên cả hai máy chủ database
|  | web_test.php | 74/74 khi có --write, 40/40 khi chỉ đọc; thư mục con, gốc tên miền, sau proxy, bản cài từ zip
|  | Kiểm tra AJAX trên Chromium | 28/28, gồm cả khi tắt JavaScript và trên điện thoại
|  | verify_db, constraints, auth_test, scenarios, verify_erd | 65, 25, 108, 83, 18: không đổi, đều đạt
|  | Cài từ vuaso-upload-hosting.zip | 19/19 (MariaDB), 12/12 (MySQL 8, tự tạo mã cài đặt)



## Xử lý góp ý ngày 10/12/2026

|  | Góp ý | Đã sửa
|  | Bộ lọc Số lượng cần mua mất khi chuyển trang, tải lại, gửi link, bấm Back: server ghi ?need=1.000 nhưng lại từ chối chính dạng đó và lặng lẽ bỏ điều kiện | Link và ô nhập dùng số thô qua hàm mới qty_raw() (1000, 3000.5); chip vẫn hiện "Đặt được 1.000". Gõ need=1.000 thì dòng kết quả báo ô số lượng chưa đúng, nhắc nhập 1000, thay vì bỏ điều kiện không báo
|  | Bộ kiểm thử không bắt được lỗi trên | catalog_test: 200 bộ lọc ngẫu nhiên đi qua link do server tạo rồi đọc lại phải ra đúng bộ lọc cũ. web_test: mở lại url và mọi link phân trang trong JSON của 5 bộ lọc, so tổng số. Trình duyệt: nhập 1000 rồi Back, F5, sang trang 2. Chạy lại với code cũ thì các kiểm tra này báo đúng 14 / 25 và 4 / 25 như góp ý
|  | Ô tính giá nhập "1.000" báo sai lý do và vẫn hiện giá của 1 kg | Lời báo: "Không dùng dấu chấm ngăn cách hàng nghìn, nhập 1000." Khi có lỗi, kết quả cũ bị ẩn; trong lúc gõ, kết quả cũ mờ đi cho tới khi server tính xong
|  | Chép đè cả zip làm thư mục install/ quay lại | Hướng dẫn cập nhật ở mục hosting và README ghi bỏ qua install/; lỡ chép thì xóa lại
|  | Danh sách file thiếu 6 file của phần phân biệt proxy; Tóm tắt ghi 6 trang nhưng liệt kê 7; auth_test tăng từ 104 lên 108 không giải thích | Bổ sung ở mục Danh sách file; sửa thành 7 trang

## Phạm vi

Giai đoạn 4 làm đủ 6 use case dành cho mọi người truy cập (UC-C04 đến UC-C09) và use case hệ thống UC-X01 mà trang chi tiết gọi tới. Mọi trang đọc dữ liệu thật trong database; khách chưa đăng nhập xem được tất cả.

|  | Use case | Trang | Nội dung
|  | UC-C04 Xem trang chủ | index.php | Danh mục, nông sản nổi bật, đợt dư thừa, nguồn cung sắp thu hoạch, nhà cung cấp nổi bật, lợi ích, quy trình
|  | UC-C05 Tìm kiếm, lọc, sắp xếp | marketplace/ | Tìm theo tên (gõ không dấu vẫn ra), lọc 7 tiêu chí của đề bài, sắp xếp theo giá, mới nhất, đánh giá; 12 nông sản mỗi trang; cập nhật bằng AJAX
|  | UC-C06 Xem chi tiết nông sản | marketplace/product.php | Ảnh, mô tả, bảng bậc giá, MOQ, số lượng có thể đặt, ngày thu hoạch, nhà cung cấp, hỏi đáp; ô tính giá theo số lượng
|  | UC-X01 Tính đơn giá | marketplace/price.php | Trả JSON: giá bậc thang theo tổng số lượng, phần dư thừa tách dòng (BR10), cảnh báo MOQ và số lượng có thể đặt
|  | UC-C07 Chợ dư thừa | surplus/ | Đợt đang hiệu lực, % giảm, số dư có thể đặt, hạn ưu đãi; đợt sắp diễn ra; lọc danh mục, khu vực
|  | UC-C08 Nguồn cung mùa vụ | seasonal/ | Lịch thu hoạch theo tháng, lọc tháng, danh mục, khu vực
|  | UC-C09 Hồ sơ nhà cung cấp | suppliers/, suppliers/view.php | Danh bạ nhà cung cấp; hồ sơ: trang trại, nông sản đang bán, mùa vụ, điểm trung bình, nhận xét

Các quyết định khi làm:

- Một quy tắc hiển thị dùng chung cho mọi trang: nông sản đang bán, không bị Admin ẩn, của nhà cung cấp đã duyệt và tài khoản không bị khóa (BR03), thuộc danh mục đang bật. Nông sản hết hàng không hiện trong danh sách trừ khi người xem chọn hiện; mở thẳng trang chi tiết thì thấy nhãn "Hết hàng".
- Nút thêm vào giỏ, yêu cầu báo giá và yêu thích chưa hiện, vì trang đích thuộc Giai đoạn 6, 7, 8. Nút báo giá tự hiện khi có file buyer/rfq-create.php, giống cách menu tự hiện ở Giai đoạn 3.
- Trang công khai không in số điện thoại, email, mã số thuế, tài khoản ngân hàng của nhà cung cấp, để giao dịch diễn ra trên sàn; dữ liệu mẫu có một bình luận rủ mua ngoài sàn đã bị Admin ẩn vì lý do này.
- Nhà cung cấp chủ nông sản và Admin xem trước được trang của nông sản đang ẩn, có dòng báo lý do; người khác nhận lỗi 404.

## Trang chủ (UC-C04)

Trang chủ giữ phần giới thiệu và bảng giá sỉ của Giai đoạn 3, thêm 5 khối đọc từ database. Khối nào không có dữ liệu thì tự ẩn.

|  | Khối | Dữ liệu | Hàm
|  | Danh mục nông sản | 6 danh mục cấp 1 đang bật, kèm số nông sản đang hiện và còn hàng (gồm cả danh mục con) | catalog_categories()
|  | Nông sản được quan tâm | 8 nông sản còn hàng có lượt xem cao nhất | catalog_featured()
|  | Nông sản dư thừa | Tối đa 3 đợt đang hiệu lực còn số dư, sắp hết hạn trước; nút Xem chợ dư thừa | surplus_search()
|  | Sắp thu hoạch | 4 nguồn cung mùa vụ gần nhất | seasonal_search()
|  | Nhà cung cấp được đánh giá cao | 4 nhà cung cấp có điểm cao nhất trong số đang có hàng | suppliers_featured()

Bảng giá sỉ và dòng số liệu dưới tiêu đề giờ dùng chung quy tắc hiển thị của Marketplace, nên nông sản thuộc danh mục bị ẩn cũng không còn hiện ở đây. Nút Khám phá nông sản và Xem chợ dư thừa tự hiện vì trang đích đã có file.

Lượt xem tăng khi khách mở trang chi tiết, mỗi phiên một lần cho mỗi nông sản. Câu UPDATE gán updated_at = updated_at để cột này không tự đổi, vì bảng giá sỉ xếp theo thời điểm nhà cung cấp sửa nông sản.

## Marketplace (UC-C05)

marketplace/ hiện 12 nông sản mỗi trang, lọc theo đủ 7 tiêu chí của đề bài và sắp xếp theo 5 cách. Mọi điều kiện ghép thành một câu SQL có tham số trong catalog_search() (includes/catalog.php).

|  | Tiêu chí | Tham số URL | Cách lọc
|  | Tên | q | Mỗi từ phải có trong tên, tối đa 6 từ, 80 ký tự. Gõ không dấu vẫn ra ("da lat" tìm được "Đà Lạt"): collation utf8mb4_unicode_ci bỏ qua dấu, riêng đ được đổi thành d ở cả hai phía
|  | Danh mục | cat (slug) | Chọn danh mục cấp 1 thì gồm mọi danh mục con đang bật
|  | Tỉnh hoặc vùng | area | north, central, south hoặc id tỉnh; một ô chọn gom tỉnh theo miền
|  | Giá | price_min, price_max | Theo giá đang áp dụng ở mức đặt tối thiểu: giá dư thừa nếu đợt còn số dư, không thì giá niêm yết. Giá trên thẻ và thứ tự sắp xếp dùng cùng con số này
|  | Số lượng có thể đặt | need | Chỉ hiện nông sản đặt được đủ số lượng này trong một đơn: tồn − giữ chỗ ≥ need và MOQ ≤ need. URL ghi số thô (need=1000, need=3000.5); gõ 1.000 thì được nhắc nhập 1000
|  | Thời gian thu hoạch | harvest | Thu hoạch trong 3, 7 hoặc 30 ngày qua
|  | Chất lượng | quality | Tiêu chuẩn hoặc Ngoại hình không đồng đều
|  | Tiêu chuẩn canh tác | std[] | Chọn nhiều: Thông thường, VietGAP, GlobalGAP, Hữu cơ
|  | Thêm | deal, stock | Chỉ hàng đang có giá dư thừa; hiện cả hàng đã hết (xếp cuối, có nhãn Hết hàng)

Sắp xếp: mới nhất (mặc định), giá thấp đến cao, giá cao đến thấp, đánh giá của nhà cung cấp, xem nhiều. Mỗi cách đều có id làm khóa phụ nên thứ tự không đổi giữa các trang.

Cách AJAX chạy:

- Đổi ô chọn hoặc ô đánh dấu là gửi ngay; gõ chữ thì đợi 0,45 giây sau phím cuối.
- assets/js/catalog.js gọi marketplace/?…&format=json; cùng file PHP trả JSON gồm thẻ đã định dạng sẵn (giá, số lượng kiểu Việt Nam), tổng số, phân trang, các chip điều kiện.
- JavaScript nhân bản thẻ mẫu <template> do chính hàm PHP vẽ thẻ in ra, rồi gán từng ô bằng textContent. Thẻ do PHP và do AJAX vẽ vì thế giống hệt nhau, và không có chỗ nào dùng innerHTML với dữ liệu.
- URL đổi bằng history.pushState; bấm Back thì ô lọc và kết quả trở lại bước trước. Bấm số trang hoặc bỏ một chip cũng tải bằng AJAX.
- Lỗi mạng thì chuyển sang tải trang thường với cùng điều kiện.

Trên điện thoại, cột bộ lọc thu vào ngăn kéo (offcanvas của Bootstrap); nút Bộ lọc ghi số điều kiện đang bật. Trên máy tính, cột lọc đứng yên khi cuộn và tự cuộn bên trong khi cao hơn màn hình.

## Chi tiết nông sản và tính giá (UC-C06, UC-X01)

marketplace/product.php?id= hiện ảnh (bấm ảnh nhỏ để đổi ảnh lớn), danh mục, tiêu chuẩn canh tác, phân loại chất lượng, tỉnh, giá đang áp dụng, bảng bậc giá, MOQ, số lượng có thể đặt, ngày thu hoạch, mô tả, hỏi đáp, hộp nhà cung cấp và 4 nông sản khác của cùng nhà cung cấp.

- Đợt dư thừa đang mở: giá dư thừa, giá niêm yết gạch ngang, phần trăm giảm, số dư còn lại và hạn ưu đãi. Đợt có số dư đã được giữ chỗ hết thì ghi rõ và áp giá bậc. Đợt sắp mở thì báo trước giờ mở.
- Hết hàng: nhãn Hết hàng trên ảnh và ở ô Có thể đặt; trang vẫn mở được.
- Hỏi đáp chỉ đọc (viết bình luận là UC-C11 của Giai đoạn 10). Người viết hiện bằng tên doanh nghiệp, câu trả lời của chính người bán có nhãn Người bán; bình luận bị Admin ẩn và trả lời của nó không hiện.

Ô tính giá nhận số lượng rồi gọi marketplace/price.php?id=&qty= bằng AJAX; tắt JavaScript thì gửi form GET và trang tự tính. Cả hai đường đều gọi pricing_quote() trong includes/pricing.php, hàm mà giỏ hàng và đặt hàng ở Giai đoạn 8 sẽ dùng lại.

|  | Số lượng (cà chua beef, bảng giá đề bài, không có đợt dư thừa) | Tổng tiền
|  | 80 kg | 1.200.000 đ
|  | 100 kg | 1.350.000 đ
|  | 499 kg (kèm gợi ý mua thêm 1 kg để trả ít hơn 736.500 đ) | 6.736.500 đ
|  | 500 kg | 6.000.000 đ
|  | 150 kg khi có 100 kg dư thừa giá 10.000 đ (BR10) | 1.675.000 đ = 100 × 10.000 + 50 × 13.500

Quy tắc đọc số lượng (BR08): kg, tấn nhận tối đa 2 chữ số thập phân, dấu phẩy hoặc dấu chấm; thùng, bao, bó, trái chỉ nhận số nguyên. Chuỗi "1.000" không bị hiểu thành 1: trang báo "Không dùng dấu chấm ngăn cách hàng nghìn, nhập 1000" và ẩn kết quả cũ. Dưới MOQ hoặc vượt số lượng có thể đặt thì giá vẫn hiện, kèm dòng cảnh báo. Số lượng sai trả mã 422 kèm thông báo; price.php chỉ nhận GET vì không ghi gì vào database.

Nút Yêu cầu báo giá đã viết sẵn và tự hiện khi Giai đoạn 7 có file buyer/rfq-create.php: Buyer thấy nút, khách thấy Đăng nhập để yêu cầu báo giá, Supplier và Admin không thấy. Nút Thêm vào giỏ và Yêu thích thêm ở Giai đoạn 8 và 6. Trong lúc chờ, khách thấy dòng mời đăng ký hoặc đăng nhập.

## Chợ dư thừa và nguồn cung mùa vụ (UC-C07, UC-C08)

surplus/ liệt kê các đợt đang hiệu lực: chưa đóng, không bị Admin ẩn, còn số lượng (BR11), đang trong thời gian ưu đãi, nông sản của đợt đang hiện công khai. Mỗi thẻ có phần trăm giảm, lý do dư thừa, thanh tiến độ đã đặt trên tổng số dư, số dư còn đặt được và hạn ưu đãi kèm thời gian còn lại.

- Lọc theo danh mục và khu vực; sắp xếp sắp hết hạn (mặc định), giảm nhiều nhất, mới mở.
- Đợt có số dư đã được giữ chỗ hết vẫn hiện, xếp sau, ghi rõ sẽ mở lại nếu đơn chờ xác nhận bị từ chối hoặc hủy. Dữ liệu mẫu có đúng trường hợp này: 200 kg xoài đang được đơn DH000017 giữ.
- Đợt sắp diễn ra nằm ở mục Sắp mở bán (đợt cà rốt loại 2 mở sau 2 ngày).
- Chữ trên thẻ không dùng từ hàm ý kém chất lượng (BR12); kiểm thử dò các từ này trên thẻ.

seasonal/ hiện nguồn cung đang mở, không bị ẩn, chưa qua ngày kết thúc thu hoạch (BR13), xếp theo ngày bắt đầu. Phần đầu là lịch thu hoạch 6 tháng: mỗi nguồn cung là một thanh từ ngày bắt đầu đến ngày kết thúc, vạch vàng đánh dấu hôm nay. Trên điện thoại lịch tự cuộn ngang trong khung.

- Lọc theo tháng thu hoạch (tháng này và 11 tháng sau): nguồn cung hiện khi khoảng thu hoạch giao với tháng đã chọn, và lịch bắt đầu từ tháng đó.
- Lọc theo danh mục và khu vực như chợ dư thừa.
- Mỗi thẻ có sản lượng dự kiến, số lượng nhận đặt trước, giá dự kiến. Nút Tạo yêu cầu báo giá (UC-B08) tự hiện khi có buyer/rfq-create.php, gửi kèm ?seasonal=<id>.



Cả hai trang là form GET; có JavaScript thì đổi ô chọn là tự gửi form.

## Hồ sơ nhà cung cấp (UC-C09)

suppliers/ là danh bạ nhà cung cấp đã duyệt và không bị khóa: tìm theo tên (gõ không dấu được), lọc khu vực và loại hình, sắp xếp theo đánh giá, số nông sản, mới tham gia. Mỗi thẻ có khu vực, điểm, số nông sản đang bán, diện tích, tối đa 3 nhóm danh mục chính.

suppliers/view.php?slug= là hồ sơ công khai:

- Thông tin trang trại: loại hình, tỉnh và miền, diện tích canh tác, thời điểm tham gia, số đơn đã hoàn thành, giới thiệu. Ảnh bìa hiện khi nhà cung cấp đã tải lên (Giai đoạn 5).
- Nông sản đang bán: gồm cả nông sản hết hàng, xếp cuối, có nhãn Hết hàng; nhiều hơn 12 thì có link sang Marketplace đã lọc theo nhà cung cấp.
- Nguồn cung mùa vụ của nhà cung cấp.
- Điểm trung bình, phân bố số sao và nhận xét, 10 nhận xét mỗi trang. Nhận xét bị Admin ẩn không hiện và không tính điểm (BR32). Mỗi nhận xét ghi tên doanh nghiệp, loại hình, ngày và các nông sản trong đơn.

Trang công khai không in số điện thoại, email, mã số thuế, tài khoản ngân hàng hay địa chỉ chi tiết, để giao dịch diễn ra trên sàn. Hồ sơ chờ duyệt, bị từ chối hoặc bị khóa trả 404 với khách; chính nhà cung cấp và Admin vẫn mở được, có dòng báo vì sao khách chưa thấy. Giai đoạn 5 có thể đặt nút Xem trang công khai ở trang hồ sơ của nhà cung cấp.

## Bảo mật và hiệu năng

Mọi trang công khai lấy dữ liệu qua cùng một quy tắc hiển thị, nên một nông sản bị ẩn ở đâu thì ẩn ở mọi nơi.

|  | Đối tượng | Hiện công khai khi | Hàm
|  | Nông sản | Đang bán, không bị Admin ẩn; nhà cung cấp đã duyệt và tài khoản không bị khóa (BR03); danh mục và danh mục cha đang bật. Danh sách thêm điều kiện còn hàng | catalog_visible_sql()
|  | Đợt dư thừa | Chưa đóng, không bị ẩn, còn số lượng, trong thời gian ưu đãi, nông sản hiện công khai | surplus_base_where()
|  | Nguồn cung mùa vụ | Đang mở, không bị ẩn, chưa qua ngày kết thúc (BR13), nhà cung cấp và danh mục đang hiện | seasonal_visible_sql()
|  | Nhà cung cấp | Đã duyệt, tài khoản không bị khóa | supplier_visible_sql()
|  | Nhận xét, bình luận | Không bị Admin ẩn; trả lời của bình luận bị ẩn cũng ẩn | supplier_reviews(), product_comments()

Các lớp chặn theo yêu cầu bảo mật của đề bài:

- Chống SQL Injection: mọi giá trị người dùng gửi đi vào SQL bằng tham số của Prepared Statement. Tên cột sắp xếp, số ngày thu hoạch, miền, tiêu chuẩn lấy từ danh sách cho phép; giá trị lạ bị bỏ qua thay vì báo lỗi. Ký tự % và _ trong từ khóa được escape (LIKE … ESCAPE '!') nên tìm "%" không trả về mọi nông sản.
- Kiểm tra đầu vào: tham số dạng mảng, chuỗi UTF-8 hỏng, số quá lớn, trang âm đều được chuẩn hóa; trang vượt quá số trang về trang cuối.
- Chống XSS: HTML in qua e(); JSON của AJAX được gán bằng textContent; không có script viết trong trang nên CSP script-src 'self' vẫn giữ nguyên.
- Quyền truy cập dữ liệu: nông sản hoặc hồ sơ đang ẩn trả 404; chỉ chính nhà cung cấp và Admin xem trước được, nhà cung cấp khác và Buyer không.
- CSRF: Giai đoạn 4 không có form ghi dữ liệu; price.php chỉ nhận GET, POST trả 405.

Hiệu năng đo trên MariaDB 10.11 với 27.027 nông sản (nhân bản dữ liệu mẫu): trang Marketplace mỗi lần lọc mất 0,1–0,22 giây, cây danh mục 0,04 giây. Bộ lọc "đang có giá dư thừa" ban đầu mất 0,42 giây; thêm điều kiện IN dùng chỉ mục idx_surplus_period thì còn 0,004 giây. Trang chỉ nạp chi tiết, ảnh và bậc giá cho 12 nông sản của trang đang xem. Không cần thêm chỉ mục mới.

## Chạy thử trên XAMPP và cập nhật lên hosting

Giai đoạn 4 không đổi database. Máy đã chạy Giai đoạn 3 chỉ cần chép đè mã nguồn.

Trên XAMPP:

- Giải nén agri-b2b-giai-doan-4.zip, chép đè vào C:\xampp\htdocs\agri-b2b. File config/config.local.php cũ không có trong zip nên được giữ.
- Mở http://localhost/agri-b2b/ và thử theo bảng dưới. Chưa có database thì cài như Giai đoạn 3 (install/ hoặc import 3 file SQL).

|  | Chức năng | Thao tác | Kết quả đúng
|  | Trang chủ | Mở trang chủ | 5 khối mới; thẻ cà chua beef ghi 10.500 đ/kg, giá cũ 15.000 đ, −30%
|  | Tìm không dấu | Marketplace, gõ da lat | 3 nông sản Đà Lạt; trang không tải lại, URL có q=da+lat
|  | Lọc và Back | Chọn Trái cây, sắp xếp giá thấp đến cao, rồi bấm Back | 7 nông sản xếp theo giá; Back trả về bước trước
|  | Số lượng cần mua | Nhập 3000 | 6 nông sản đặt được đủ 3.000 đơn vị
|  | Tính giá | Chi tiết Xà lách thủy canh, nhập 199 | 5.970.000 đ và gợi ý mua thêm 1 kg để trả ít hơn 370.000 đ
|  | Tách dòng BR10 | Chi tiết Cà chua beef, nhập 900 | 770 kg giá dư thừa và 130 kg giá 12.000 đ
|  | Hết hàng | Mở hồ sơ Trang trại Rau hữu cơ Củ Chi | Dưa leo baby nằm cuối, nhãn Hết hàng
|  | Giữ chỗ hết | Mở Chợ dư thừa | Thẻ xoài ghi số dư đang được giữ cho đơn chờ xác nhận
|  | Lịch mùa vụ | Mùa vụ, chọn tháng 2/2027 | 3 nguồn cung có khoảng thu hoạch chạm tháng 2
|  | Ẩn với khách | Mở suppliers/view.php?slug=htx-ca-phe-krong-pac | 404, vì hồ sơ đang chờ duyệt

Lên hosting: tải đè nội dung vuaso-upload-hosting.zip qua File Manager hoặc FTP, bỏ qua thư mục install/, giữ nguyên config/config.local.php, storage/ và uploads/ trên hosting. Lỡ chép cả install/ thì trình cài đặt vẫn tự khóa, nhưng trang quản trị sẽ nhắc lại: xóa thư mục đó lần nữa. Nếu chỉ muốn tải phần thay đổi: 4 thư mục marketplace/, surplus/, seasonal/, suppliers/; assets/images/samples/ và placeholder-product.svg; assets/css/app.css, assets/js/catalog.js; index.php; includes/ (5 file mới, bootstrap.php, labels.php, helpers.php, layout/header.php, layout/footer.php); admin/index.php; config/config.php và config.sample.php. Không chép đè config/config.local.php. Không cần chạy lại install/ hay import SQL. Kiểm tra từ máy cá nhân bằng php tests/web_test.php https://ten-mien (chỉ đọc, 40 kiểm tra) nếu hosting không có lớp chống bot; InfinityFree thì thử bằng trình duyệt theo bảng trên.

## Kiểm thử tự động

Tất cả đạt trên MariaDB 10.11.14 và MySQL 8.0.46 với PHP 8.3, Apache 2.4.58. Quét cú pháp cho PHP 8.0: 0 vấn đề; nhật ký lỗi PHP và console của Chromium: 0 lỗi.

|  | Bộ kiểm thử | Kiểm tra | Kết quả
|  | tests/catalog_test.php (mới) | 25 bộ lọc mẫu và 120 tổ hợp ngẫu nhiên đối chiếu với một cách tính độc lập bằng PHP; phân trang; 27 kiểu đầu vào độc hại; quy tắc hiển thị với dữ liệu thử (tạm ngừng, ngừng kinh doanh, bị ẩn, hết hàng, NCC chờ duyệt và bị từ chối, khóa tài khoản, ẩn danh mục cha); xem trước của chủ nông sản, Admin, NCC khác, Buyer; escape HTML; lượt xem; tính giá theo bảng của đề bài và BR10; 200 bộ lọc ngẫu nhiên đi qua link do server tạo rồi đọc lại phải ra đúng bộ lọc cũ; chợ dư thừa; lọc mùa vụ theo 12 tháng; nhận xét, bình luận bị ẩn; không lộ điện thoại, mã số thuế, số tài khoản | 104/104
|  | tests/web_test.php, phần 3b (mới) | 5 trang trả 200, không script trong trang, menu tự hiện, JSON của AJAX khớp trang HTML, tìm kiếm, trang chi tiết, tính giá (200, 422, 405, 404), 7 đường dẫn 404, XSS phản xạ, 10 đường dẫn có tham số độc hại, hồ sơ nhà cung cấp; thêm assets/images/samples/ vào danh sách thư mục không được liệt kê | 74/74 có --write; 40/40 chỉ đọc ở thư mục con, gốc tên miền, sau proxy và hai bản cài từ zip
|  | Kiểm tra trên Chromium (Playwright) | Đổi danh mục, sắp xếp, gõ tìm, Back, xóa chip, trang 2, không có kết quả, XSS qua AJAX; ô tính giá (gợi ý, lỗi, vượt số lượng, tách dòng); tắt JavaScript; ngăn bộ lọc trên điện thoại; số lượng cần mua 1000 rồi Back, F5, sang trang 2; ô tính giá nhập 1.000 | 28/28
|  | Đo tràn ngang | 7 trang ở 360, 390 và 1366 px | 0 trang bị kéo ngang
|  | Bộ kiểm thử cũ | verify_db, constraints, auth_test, scenarios, verify_erd | 65, 25, 108, 83, 18: đều đạt

Bộ kiểm thử đã được thử ngược: bỏ điều kiện "không bị Admin ẩn" thì 2 kiểm tra báo lỗi; bỏ phần escape ký tự % thì 1 kiểm tra báo lỗi; ghi lại need kiểu 1.000 vào URL như bản trước thì 3 kiểm tra của catalog_test và 1 kiểm tra của web_test báo lỗi, đúng con số 14 / 25 và 4 / 25 của góp ý.

catalog_test.php chèn dữ liệu thử trong transaction rồi ROLLBACK, nên dữ liệu không đổi, nhưng bộ đếm AUTO_INCREMENT có thể nhảy số. Như các script khác trong tests/, không chạy trên database của website đã triển khai.

<![CDATA[php tests/catalog_test.php "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/web_test.php http://localhost/agri-b2b --write]]>

## Danh sách file và giai đoạn tiếp theo

Giai đoạn 4 thêm 15 file mã nguồn, 26 ảnh SVG và 1 file index.html rỗng, sửa 14 file (8 file của Giai đoạn 4 và 6 file của góp ý về proxy cuối Giai đoạn 3, ghi ở bảng thứ hai). Có hai bản nén:

- agri-b2b-giai-doan-4.zip: đầy đủ, dùng để nộp bài và chạy trên XAMPP.
- vuaso-upload-hosting.zip: chỉ gồm file cần tải lên hosting.

|  | File | Vai trò
|  | marketplace/index.php | Marketplace: tìm, lọc, sắp xếp, phân trang; trả JSON cho AJAX (UC-C05)
|  | marketplace/product.php | Chi tiết nông sản, ô tính giá, hỏi đáp, xem trước cho chủ nông sản và Admin (UC-C06)
|  | marketplace/price.php | Tính giá theo số lượng, trả JSON (UC-X01)
|  | surplus/index.php | Chợ dư thừa: đợt đang mở và sắp mở (UC-C07)
|  | seasonal/index.php | Lịch thu hoạch 6 tháng và danh sách nguồn cung (UC-C08)
|  | suppliers/index.php, view.php | Danh bạ và hồ sơ công khai của nhà cung cấp (UC-C09)
|  | includes/catalog.php | Quy tắc hiển thị, bộ lọc, tìm không dấu, phân trang, chi tiết, hỏi đáp, lượt xem
|  | includes/pricing.php | Bậc giá, giá dư thừa tách dòng, gợi ý lên bậc, đọc số lượng
|  | includes/supply.php, directory.php | Chợ dư thừa, mùa vụ; danh bạ, hồ sơ, nhận xét nhà cung cấp
|  | includes/views.php | Thẻ nông sản dùng chung cho PHP và AJAX, thẻ dư thừa, mùa vụ, nhà cung cấp, phân trang, ô chọn danh mục và khu vực
|  | assets/js/catalog.js | AJAX của Marketplace, ô tính giá, đổi ảnh, form tự gửi
|  | assets/images/samples/*.svg, placeholder-product.svg | 25 ảnh minh họa nông sản mà seed.sql đã trỏ tới; ảnh thay thế khi nông sản chưa có ảnh
|  | tests/catalog_test.php | 104 kiểm tra Giai đoạn 4
|  | Sửa: index.php | 5 khối mới; bảng giá sỉ dùng chung quy tắc hiển thị của Marketplace
|  | Sửa: includes/bootstrap.php, labels.php | Nạp 5 file mới; nhãn chất lượng, tiêu chuẩn canh tác, miền, lý do dư thừa, nguồn đơn giá
|  | Sửa: includes/layout/header.php, footer.php | Biến vòng lặp thông báo đổi từ $f thành $flashItem để không đè biến của trang; footer gắn file JavaScript riêng của trang qua $page_scripts
|  | Sửa: assets/css/app.css | Giao diện thẻ, bộ lọc, chi tiết, lịch mùa vụ, hồ sơ, phân trang
|  | Sửa: tests/web_test.php, README.md | Phần 3b và thư mục samples/; tiến độ, kiểm thử, cây thư mục, quy ước mới

Bản zip còn mang 6 file sửa theo góp ý cuối Giai đoạn 3: chỉ bật trusted_proxies khi IP trên trang quản trị khác IP thật, và phân biệt proxy của hosting với proxy của mạng người dùng. Các file này chưa có trong zip Giai đoạn 3 đã gửi.

|  | File | Thay đổi
|  | includes/helpers.php | Thêm connection_source() (cloudflare, internal, public) và proxy_warning_level() (strong, check, không cảnh báo)
|  | admin/index.php | Hai mức cảnh báo: đỏ khi kết nối đến từ proxy của hosting (kèm dòng cấu hình), vàng khi chỉ có header do mạng người dùng thêm (ghi không cần làm gì nếu IP đúng)
|  | install/index.php | Chỉ điền sẵn giá trị proxy và báo ở trang cuối khi cảnh báo ở mức đỏ
|  | config/config.php, config.sample.php | Chú thích quy tắc: chỉ bỏ dấu // ở dòng trusted_proxies khi IP trên trang quản trị khác IP thật
|  | tests/auth_test.php | 4 kiểm tra mới cho phân loại nguồn kết nối và mức cảnh báo (giải thích việc tăng từ 104 lên 108)

Giai đoạn 5 làm chức năng Supplier: hồ sơ trang trại (logo, ảnh bìa; kiểm tra demo_account_locked()), quản lý nông sản và ảnh, bậc giá (BR05, BR06), đợt dư thừa (BR09), nguồn cung mùa vụ (BR13). Các trang công khai của Giai đoạn 4 tự hiện dữ liệu Supplier nhập mà không phải sửa; trang quản lý nông sản có thể đặt link Xem trên sàn tới marketplace/product.php?id=, vì chủ nông sản xem trước được cả nông sản đang ẩn.