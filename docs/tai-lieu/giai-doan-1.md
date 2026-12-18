# Giai đoạn 1 – Phân tích nghiệp vụ và Use Case

·

## 1. Tổng quan đề tài

Nền tảng là một sàn giao dịch nông sản B2B. Nhà sản xuất và nhà phân phối đăng sản phẩm lên sàn, doanh nghiệp thu mua đặt hàng trực tiếp hoặc gửi yêu cầu báo giá (RFQ). Ngoài việc mua bán, sàn có thêm 4 phần riêng: chợ nông sản dư thừa, nguồn cung theo mùa vụ, giá bậc thang theo số lượng và gợi ý nhà cung cấp phù hợp.

Tên thương hiệu đề xuất: VựaSố – Sàn nông sản B2B. Trong tiếng Việt, "vựa" là nơi gom và bán sỉ nông sản; "Số" thể hiện việc đưa vựa lên môi trường số. Logo, màu sắc và giao diện sẽ do nhóm tự thiết kế, không lấy từ Full Harvest.

### 1.1. Mục tiêu

- Giúp nhà sản xuất bán được sản lượng lớn, kể cả phần dư thừa và nông sản có ngoại hình không đồng đều, nhờ đó giảm lãng phí.
- Giúp doanh nghiệp thu mua tìm nguồn hàng theo khu vực, giá, số lượng và thời gian thu hoạch, so sánh nhiều báo giá rồi chọn bên phù hợp.
- Số hóa toàn bộ chu trình giao dịch, từ yêu cầu báo giá và thương lượng đến đơn hàng, thanh toán mô phỏng và đánh giá.
- Hoàn thành được trong khuôn khổ đồ án: dùng PHP thuần, MySQL, Bootstrap 5, AJAX và chạy trên XAMPP.

### 1.2. Phạm vi

|  | Nhóm | Trong phạm vi
|  | Tài khoản | Đăng ký, đăng nhập, 3 vai trò, admin duyệt nhà cung cấp, khóa và mở tài khoản
|  | Sản phẩm | Danh mục, nông sản, hình ảnh, giá bậc thang, phân loại chất lượng, tồn kho và giữ chỗ khi đặt hàng
|  | Nguồn cung | Nông sản dư thừa có thời hạn ưu đãi, nguồn cung mùa vụ dự kiến
|  | Giao dịch | Giỏ hàng, đặt hàng, RFQ, báo giá, thương lượng, đơn hàng, thanh toán mô phỏng, hóa đơn
|  | Tương tác | Đánh giá nhà cung cấp, bình luận sản phẩm, yêu thích, tin nhắn đơn giản, thông báo dùng AJAX
|  | Quản trị | Dashboard, kiểm duyệt nội dung, quản lý nội dung trang chủ, thống kê, nhật ký hoạt động

### 1.3. Ngoài phạm vi

Đồ án không làm các phần sau: điều phối vận chuyển, phương tiện và GPS; truy xuất nguồn gốc bằng QR; hợp đồng điện tử và chữ ký số; tích hợp cổng thanh toán hay ngân hàng thật; quản lý kho nhiều địa điểm; AI hay Machine Learning. Trạng thái "Đang giao" chỉ là một bước trong vòng đời đơn hàng, hệ thống không theo dõi vận chuyển thực tế.

## 2. Phân tích nghiệp vụ

VựaSố giải quyết 6 vấn đề trong mua bán nông sản số lượng lớn thông qua 8 quy trình nghiệp vụ. Trong đó, quy trình RFQ (QT4) là trọng tâm, còn các quy trình QT5, QT6 và giá bậc thang trong QT2 tạo nên điểm khác biệt so với một trang bán hàng thông thường.

### 2.1. Vấn đề và giải pháp

|  | Đối tượng | Vấn đề hiện nay | Giải pháp trên VựaSố
|  | Nhà sản xuất | Bán qua nhiều tầng thương lái, dễ bị ép giá khi vào vụ | Bán trực tiếp cho doanh nghiệp, tự đặt giá niêm yết và bảng giá theo số lượng
|  | Nhà sản xuất | Sản lượng dư hoặc hàng có ngoại hình không đồng đều khó bán, dễ bị bỏ | Chợ dư thừa có thời hạn ưu đãi; phân loại chất lượng được tách riêng khỏi tình trạng dư
|  | Nhà sản xuất | Không có kênh báo trước cho sản lượng sắp thu hoạch | Đăng nguồn cung mùa vụ và nhận RFQ ngay từ trước khi thu hoạch
|  | Doanh nghiệp thu mua | Phải gọi điện hỏi giá từng nơi, khó so sánh | Một RFQ gửi được cho nhiều nhà cung cấp, có bảng so sánh báo giá
|  | Doanh nghiệp thu mua | Khó tìm nguồn đủ số lượng, đúng khu vực, đúng thời điểm | Bộ lọc nâng cao kèm thuật toán chấm điểm gợi ý nhà cung cấp
|  | Cả hai bên | Thiếu thông tin về uy tín, giao dịch được ghi chép thủ công | Đánh giá sau mỗi đơn hoàn thành; lưu đầy đủ lịch sử đơn hàng, thanh toán và hóa đơn

### 2.2. Quy trình nghiệp vụ chính

QT1. Đăng ký và duyệt nhà cung cấp

- Khách chọn loại tài khoản khi đăng ký: Nhà cung cấp hoặc Doanh nghiệp thu mua.
- Tài khoản Buyer được kích hoạt ngay sau khi đăng ký.
- Tài khoản Supplier ở trạng thái "Chờ duyệt". Trong thời gian này Supplier vẫn đăng nhập được để hoàn thiện hồ sơ trang trại, nhưng chưa được đăng bán.
- Admin xem hồ sơ rồi duyệt hoặc từ chối, khi từ chối phải ghi lý do. Supplier bị từ chối được sửa hồ sơ và gửi duyệt lại.
- Hệ thống gửi thông báo kết quả duyệt cho Supplier.

QT2. Đăng bán nông sản

- Supplier đã được duyệt tạo nông sản với các thông tin: danh mục (do Admin quản lý), tên, mô tả, đơn vị tính, giá niêm yết, số lượng tồn, số lượng đặt tối thiểu (MOQ), tỉnh/thành, ngày thu hoạch, phân loại chất lượng, tiêu chuẩn canh tác và hình ảnh.
- Supplier có thể thêm các bậc giá theo số lượng (không bắt buộc).
- Nông sản xuất hiện trên Marketplace khi ở trạng thái "Đang bán" và còn tồn. Khi tồn về 0, hệ thống tự hiển thị "Hết hàng".

QT3. Mua trực tiếp qua giỏ hàng

- Buyer thêm nông sản vào giỏ. Giỏ chỉ lưu ý định mua: không giữ chỗ, không trừ tồn kho, nên số lượng trong giỏ không được đảm bảo còn hàng lúc đặt.
- Mỗi lần Buyer đổi số lượng, hệ thống tính lại đơn giá và tổng tiền bằng AJAX, đồng thời so với MOQ và số lượng có thể đặt lúc đó để cảnh báo sớm. Với hàng dư thừa, phần nằm trong số dư hưởng giá ưu đãi, phần vượt tính giá bậc thang (BR10).
- Khi đặt hàng, Buyer chọn địa chỉ nhận hàng, phương thức thanh toán và ghi chú. Server khóa dòng nông sản, kiểm tra lại MOQ và số lượng có thể đặt, tính lại giá rồi mới lưu (BR07, BR08).
- Nếu giỏ có hàng của nhiều nhà cung cấp, hệ thống tách thành nhiều đơn, mỗi đơn thuộc một nhà cung cấp.
- Đơn mới ở trạng thái "Chờ xác nhận" và giữ chỗ số lượng đã đặt: tồn kho chưa bị trừ, nhưng Buyer khác chỉ còn đặt được phần còn lại.
- Supplier xác nhận đơn: tồn kho bị trừ và phần giữ chỗ được gỡ ra (BR24). Supplier từ chối hoặc Buyer hủy đơn chờ xác nhận: chỗ giữ được trả lại ngay, tồn kho không đổi. Sau khi xác nhận, Supplier lần lượt cập nhật: Đang chuẩn bị → Đang giao → Hoàn thành.
- Buyer thanh toán theo phương thức đã chọn. Khi đơn hoàn thành, Buyer được đánh giá nhà cung cấp.

QT4. Yêu cầu báo giá, thương lượng và chốt đơn (RFQ)

- Buyer tạo RFQ gồm một hoặc nhiều dòng nông sản. Mỗi dòng có: danh mục, tên, số lượng, đơn vị, giá mong muốn và yêu cầu chất lượng. RFQ có thêm ngày cần hàng, tỉnh nhận hàng và hạn nhận báo giá.
- Hệ thống gợi ý nhà cung cấp phù hợp, có kèm điểm. Buyer chọn một trong hai cách gửi: gửi cho những nhà cung cấp mình chọn, hoặc gửi mở cho mọi nhà cung cấp đang có hàng thuộc các danh mục đó.
- Supplier nhận được RFQ có thể từ chối lời mời, hoặc gửi báo giá gồm: đơn giá, số lượng có thể cung cấp (được phép báo giá một phần: chỉ một số dòng, hoặc ít hơn số lượng yêu cầu), ngày giao và ghi chú.
- Buyer so sánh các báo giá trên một bảng và có thể trả giá. Supplier đáp lại bằng cách đồng ý, đưa đề nghị mới hoặc rút báo giá. Mỗi lần thay đổi điều khoản tạo thành một vòng thương lượng mới và được lưu lại.
- Buyer chấp nhận báo giá. Hệ thống tạo đơn hàng ở trạng thái "Đã xác nhận" theo điều khoản của vòng cuối cùng. Buyer chấp nhận cả báo giá; muốn lấy một phần thì trả giá bằng một vòng mới bỏ bớt dòng hoặc giảm số lượng.
- Nếu vẫn còn thiếu số lượng, Buyer có thể chấp nhận thêm báo giá khác. RFQ kết thúc khi đã chốt đủ số lượng, khi Buyer đóng, hoặc khi hết hạn (cách kiểm tra hạn ở mục 7.3). Ví dụ một RFQ ba dòng chốt với hai nhà cung cấp nằm ở mục 8.3.

QT5. Chợ nông sản dư thừa

- Supplier chọn một nông sản đang bán và tạo đợt ưu đãi dư thừa, gồm: số lượng dư, giá ưu đãi, thời gian bắt đầu và kết thúc, lý do dư (được mùa, đối tác hủy đơn, vượt kế hoạch...).
- Số lượng dư được lấy từ tồn kho hiện có của nông sản đó, không cộng thêm tồn kho mới, và không vượt số lượng có thể đặt lúc tạo đợt.
- Trong thời hạn ưu đãi, nông sản xuất hiện ở chợ dư thừa với nhãn "Dư thừa" và mức giảm (%) so với giá niêm yết.
- Phần Buyer mua nằm trong số dư có thể đặt hưởng giá ưu đãi; phần vượt tính giá bậc thang theo tổng số lượng, và đơn lưu thành hai dòng chi tiết (BR10, mục 8.6). Đơn chờ xác nhận giữ chỗ cả trên số dư.
- Khi hết hạn, hết số dư hoặc Supplier kết thúc sớm, đợt ưu đãi kết thúc và nông sản quay về giá thường.
- Nhãn dư thừa và phân loại chất lượng là hai thuộc tính độc lập với nhau, nên một đợt dư thừa hoàn toàn có thể là hàng loại tiêu chuẩn.

QT6. Nguồn cung theo mùa vụ

- Supplier đăng nguồn cung sắp có, gồm: nông sản, danh mục, khoảng thời gian dự kiến thu hoạch, sản lượng dự kiến, sản lượng có thể cung cấp, đơn vị, tỉnh và giá dự kiến.
- Buyer xem lịch nguồn cung theo tháng, có lọc theo danh mục và khu vực.
- Buyer có thể tạo RFQ ngay từ một nguồn cung; thông tin được điền sẵn và RFQ được gửi đúng đến nhà cung cấp đó.
- Khi bắt đầu thu hoạch, Supplier chuyển nguồn cung thành nông sản đang bán, thông tin cũng được điền sẵn.

QT7. Thanh toán mô phỏng

- Thanh toán khi nhận hàng (COD): khi đặt hàng, hệ thống tạo bản ghi thanh toán "Chưa thanh toán". Bản ghi chuyển sang "Đã thanh toán" khi Supplier đánh dấu đơn hoàn thành và xác nhận đã thu tiền.
- Chuyển khoản mô phỏng: sau khi đơn được xác nhận, Buyer xem tài khoản ngân hàng giả lập và nội dung chuyển khoản (chứa mã đơn), nhập mã giao dịch rồi bấm "Đã chuyển khoản". Supplier hoặc Admin đối chiếu và xác nhận đã nhận tiền.
- Trực tuyến mô phỏng: sau khi đơn được xác nhận, Buyer được chuyển sang cổng thanh toán giả lập và chọn kết quả Thành công hoặc Thất bại. Nếu thất bại, Buyer được thanh toán lại.
- Mỗi đơn có tối đa một hóa đơn, tạo ngay khi thanh toán thành công: trực tuyến – khi cổng mô phỏng trả kết quả Thành công; chuyển khoản – khi Supplier hoặc Admin xác nhận đã nhận tiền; COD – khi Supplier chuyển đơn sang Hoàn thành và xác nhận đã thu tiền. Buyer xem và in được hóa đơn.
- Đơn đã thanh toán mà bị hủy: thanh toán chuyển "Đã hoàn tiền (mô phỏng)", hóa đơn chuyển "Đã hủy" chứ không bị xóa (BR27, BR30).

QT8. Đánh giá sau giao dịch

- Khi đơn ở trạng thái "Hoàn thành", Buyer được đánh giá nhà cung cấp một lần cho đơn đó, gồm số sao từ 1 đến 5 và nhận xét.
- Hệ thống cập nhật điểm trung bình của nhà cung cấp. Admin có thể ẩn đánh giá vi phạm; khi đó điểm trung bình được tính lại.

### 2.3. Thuật ngữ dùng thống nhất

|  | Thuật ngữ | Ý nghĩa trong hệ thống
|  | Tồn kho | Số lượng Supplier thực có để bán. Bị trừ khi đơn chuyển "Đã xác nhận", được cộng lại khi một đơn đã xác nhận bị hủy; Supplier sửa khi nhập thêm hàng
|  | Đang giữ chỗ | Tổng số lượng nằm trong các đơn "Chờ xác nhận". Tăng khi Buyer đặt hàng; giảm khi đơn được xác nhận, bị từ chối hoặc bị hủy
|  | Có thể đặt | Tồn kho trừ số đang giữ chỗ. Đây là con số hiển thị cho Buyer và dùng để kiểm tra khi đặt hàng, khi chấp nhận báo giá
|  | Số dư có thể đặt | Với đợt dư thừa: số dư còn lại trừ số dư đang giữ chỗ, và không vượt số lượng có thể đặt của nông sản
|  | Giỏ hàng | Nơi lưu ý định mua. Giỏ không giữ chỗ nên không đảm bảo còn hàng khi đặt
|  | MOQ | Số lượng tối thiểu cho mỗi lần đặt mua một nông sản
|  | Giá niêm yết | Đơn giá áp dụng khi số lượng mua chưa đạt bậc giá nào
|  | Bậc giá | Đơn giá áp dụng khi số lượng mua đạt từ một ngưỡng trở lên
|  | Phân loại chất lượng | "Tiêu chuẩn" hoặc "Ngoại hình không đồng đều". Loại thứ hai khác về kích cỡ, hình dáng hoặc màu sắc nhưng vẫn đảm bảo chất lượng sử dụng
|  | Tiêu chuẩn canh tác | Thông thường, VietGAP, GlobalGAP hoặc Hữu cơ; do nhà cung cấp tự khai báo, hệ thống không kiểm chứng
|  | Đợt dư thừa | Khoảng thời gian bán một phần tồn kho với giá ưu đãi
|  | RFQ | Yêu cầu báo giá của Buyer, có hạn nhận báo giá
|  | Vòng thương lượng | Một lần một bên đưa ra hoặc thay đổi điều khoản của báo giá
|  | Trạng thái đơn, trạng thái thanh toán | Hai trạng thái độc lập của một đơn; các cặp giá trị hợp lệ nằm ở bảng của mục 7.1

## 3. Tác nhân (Actor)

Hệ thống có 4 tác nhân chính và 2 tác nhân phụ. Mỗi tài khoản chỉ mang một vai trò. Trên sơ đồ UML, Buyer và Supplier nối với Khách bằng quan hệ tổng quát hóa (generalization): đường liền, đầu mũi tên tam giác rỗng, chỉ từ tác nhân con về tác nhân cha là Khách. Nhờ vậy hai tác nhân này dùng được các use case của Khách (UC-C04 đến UC-C09) mà không phải vẽ lại đường nối. Admin không kế thừa Khách vì chỉ làm việc trong khu quản trị.

### 3.1. Tác nhân chính

|  | Tác nhân | Là ai | Được làm gì | Giới hạn dữ liệu
|  | Khách | Người truy cập chưa đăng nhập | Xem trang chủ, Marketplace, chợ dư thừa, nguồn cung mùa vụ, chi tiết nông sản, hồ sơ nhà cung cấp; đăng ký, đăng nhập | Không xem được RFQ; không đặt hàng, không bình luận
|  | Buyer (doanh nghiệp thu mua) | Nhà hàng, siêu thị, cửa hàng thực phẩm, doanh nghiệp chế biến | Mọi quyền của Khách, cộng thêm: giỏ hàng, đặt hàng, thanh toán, RFQ, thương lượng, đánh giá, yêu thích, bình luận, tin nhắn, thống kê mua hàng | Chỉ xem và thao tác trên giỏ, đơn, RFQ, địa chỉ, thanh toán, đánh giá của mình, cùng các báo giá gửi vào RFQ của mình
|  | Supplier (nhà cung cấp) | Nhà sản xuất (nông hộ, hợp tác xã, trang trại) và nhà phân phối. Hai loại này có quyền như nhau, chỉ khác trường "loại nhà cung cấp" | Mọi quyền của Khách, cộng thêm: quản lý nông sản, bậc giá, đợt dư thừa, nguồn cung mùa vụ; phản hồi RFQ; xử lý đơn; xác nhận thu tiền; bình luận, tin nhắn; thống kê bán hàng | Chỉ thao tác trên nông sản, báo giá, đơn hàng của mình; chỉ thấy những RFQ mình được mời. Khi chưa được duyệt thì không được đăng bán và không được báo giá
|  | Admin (quản trị viên) | Người vận hành nền tảng | Quản trị toàn hệ thống: tài khoản, duyệt nhà cung cấp, danh mục, kiểm duyệt nội dung, giám sát RFQ, đơn hàng và thanh toán, nội dung website, thống kê, nhật ký | Không đặt hàng hay báo giá thay người dùng. Mọi thao tác có thay đổi dữ liệu đều được ghi nhật ký

### 3.2. Tác nhân phụ

|  | Tác nhân | Bản chất | Vai trò
|  | Hệ thống (tác vụ tự động) | Các xử lý chạy kèm theo thao tác của người dùng | Tính giá bậc thang, chấm điểm gợi ý, gửi thông báo, tạo hóa đơn. Chuyển RFQ quá hạn sang Hết hạn ở request đầu tiên sau hạn (UC-X05, mục 7.3), vì XAMPP và hosting miễn phí không có cron. Trạng thái đợt dư thừa được suy ra từ thời gian nên không cần chuyển
|  | Cổng thanh toán mô phỏng | Một trang giả lập nằm ngay trong website | Nhận yêu cầu thanh toán trực tuyến và trả về kết quả thành công hoặc thất bại

## 4. Sơ đồ use case

Sơ đồ tổng quát gom 61 use case thành 18 nhóm. Buyer và Supplier cùng tham gia 4 nhóm; trong đó báo giá và thương lượng là nghiệp vụ trung tâm của nền tảng. Danh mục đầy đủ từng use case nằm ở phần 5.



Mỗi đường nối là một quan hệ liên kết giữa tác nhân và nhóm use case. Admin cũng dùng use case đăng nhập, nhưng đường nối này được lược đi để sơ đồ dễ đọc. Khi đưa vào báo cáo, có thể vẽ lại bằng StarUML hoặc draw.io, mỗi tác nhân một sơ đồ, dựa trên bảng ở phần 5.

### 4.1. Quan hệ «include» và «extend»

Quy ước vẽ: cả hai quan hệ là mũi tên nét đứt kèm nhãn. «include» chỉ từ use case cơ sở tới use case được gọi, vì use case cơ sở luôn cần nó. «extend» chỉ ngược lại, từ use case mở rộng về use case cơ sở, vì phần mở rộng chỉ chạy khi người dùng chọn. Cột thứ tư ghi đúng chiều cần vẽ.

|  | Use case cơ sở | Quan hệ | Use case được gọi hoặc use case mở rộng | Chiều mũi tên trên sơ đồ | Ý nghĩa
|  | UC-C06 Xem chi tiết nông sản, UC-B04 Quản lý giỏ hàng, UC-B05 Đặt hàng | «include» | UC-X01 Tính đơn giá | UC-C06, UC-B04, UC-B05 → UC-X01 | Tính lại giá khi đổi số lượng và khi đặt hàng
|  | UC-B04, UC-B05, UC-B12, UC-S10 | «include» | UC-X02 Kiểm tra số lượng có thể đặt | UC-B04, UC-B05, UC-B12, UC-S10 → UC-X02 | Giỏ: cảnh báo. Đặt hàng, chấp nhận báo giá: chặn khi thiếu. Xác nhận đơn: trừ kho
|  | UC-B08 Tạo và gửi RFQ | «extend» | UC-B09 Xem gợi ý nhà cung cấp | UC-B09 → UC-B08 | Buyer có thể bỏ qua gợi ý và gửi mở
|  | UC-B09 Xem gợi ý nhà cung cấp | «include» | UC-X03 Chấm điểm gợi ý | UC-B09 → UC-X03 | Mỗi lần mở danh sách gợi ý đều tính lại điểm
|  | UC-B10 So sánh báo giá | «extend» | UC-B11 Thương lượng, UC-B12 Chấp nhận báo giá | UC-B11 → UC-B10, UC-B12 → UC-B10 | Hai nút thao tác ngay trên bảng so sánh
|  | UC-C06 Xem chi tiết nông sản | «extend» | UC-B04 Thêm vào giỏ, UC-B08 Yêu cầu báo giá | UC-B04 → UC-C06, UC-B08 → UC-C06 | Hai nút trên trang chi tiết
|  | UC-C08 Xem nguồn cung mùa vụ | «extend» | UC-B08 Tạo RFQ | UC-B08 → UC-C08 | Tạo RFQ ngay từ một nguồn cung
|  | UC-B07, UC-S10, UC-S11 | «include» | UC-X06 Tạo hóa đơn | UC-B07, UC-S10, UC-S11 → UC-X06 | Khi thanh toán chuyển sang Đã thanh toán
|  | UC-S06 đến UC-S09, UC-B10 đến UC-B13, UC-A08 | «include» | UC-X05 Cập nhật trạng thái hết hạn | Từng use case đó → UC-X05 | Chạy đầu mỗi request có RFQ hoặc báo giá (mục 7.3)
|  | Mọi use case làm đổi trạng thái | «include» | UC-X04 Gửi thông báo | Từng use case đó → UC-X04 | Danh sách sự kiện ở mục 8.8

## 5. Danh mục use case chi tiết

Toàn hệ thống có 61 use case: 12 use case chung, 13 của Supplier, 15 của Buyer, 15 của Admin và 6 use case hệ thống được gọi qua quan hệ «include». Tất cả đều nằm trong phạm vi đã thống nhất. Số use case đã được đếm lại theo từng bảng: 12 + 13 + 15 + 15 + 6 = 61. Mức ưu tiên của từng use case nằm ở mục 5.6. Cột GĐ là giai đoạn triển khai theo lộ trình 13 giai đoạn.

### 5.1. Use case chung

|  | Mã | Use case | Tác nhân | Nội dung chính | GĐ
|  | UC-C01 | Đăng ký tài khoản | Khách | Chọn vai trò Buyer hoặc Supplier; nhập email, mật khẩu, tên doanh nghiệp hoặc trang trại, số điện thoại, tỉnh | 3
|  | UC-C02 | Đăng nhập, đăng xuất | Khách, cả 3 vai trò | Chuyển về dashboard theo vai trò; tài khoản bị khóa không vào được; Supplier chờ duyệt hoặc bị từ chối chỉ vào được trang hồ sơ | 3
|  | UC-C03 | Cập nhật thông tin cá nhân | Buyer, Supplier, Admin | Họ tên, số điện thoại, ảnh đại diện, đổi mật khẩu | 3
|  | UC-C04 | Xem trang chủ | Tất cả | Banner, danh mục, nông sản nổi bật, dư thừa, nhà cung cấp nổi bật, nguồn cung mùa vụ, quy trình | 4
|  | UC-C05 | Tìm kiếm, lọc, sắp xếp nông sản | Tất cả | Tìm theo tên; lọc theo danh mục, khoảng giá, tỉnh hoặc vùng, số lượng có thể đặt, thời gian thu hoạch, phân loại chất lượng, tiêu chuẩn canh tác; sắp xếp theo giá, mới nhất, đánh giá | 4
|  | UC-C06 | Xem chi tiết nông sản | Tất cả | Ảnh, mô tả, bảng bậc giá, MOQ, số lượng có thể đặt, ngày thu hoạch, nhà cung cấp, bình luận; nút thêm vào giỏ và yêu cầu báo giá | 4
|  | UC-C07 | Xem chợ nông sản dư thừa | Tất cả | Danh sách đợt đang hiệu lực, nhãn dư thừa, % giảm, số lượng còn, hạn ưu đãi; lọc danh mục, khu vực | 4
|  | UC-C08 | Xem nguồn cung mùa vụ | Tất cả | Danh sách nguồn cung sắp có, lọc theo tháng thu hoạch, danh mục, khu vực | 4
|  | UC-C09 | Xem hồ sơ nhà cung cấp | Tất cả | Thông tin trang trại, nông sản đang bán, nguồn cung mùa vụ, điểm trung bình và các nhận xét | 4
|  | UC-C10 | Xem thông báo | Buyer, Supplier, Admin | Chuông thông báo cập nhật số chưa đọc bằng AJAX; đánh dấu đã đọc; bấm vào để mở đúng trang liên quan | 10
|  | UC-C11 | Bình luận, hỏi đáp trên nông sản | Buyer, Supplier | Buyer đặt câu hỏi công khai, Supplier chủ nông sản trả lời | 10
|  | UC-C12 | Nhắn tin | Buyer, Supplier | Trao đổi riêng theo từng cặp Buyer và Supplier, AJAX tải tin mới khi đang mở hội thoại | 10

### 5.2. Use case của Supplier

|  | Mã | Use case | Nội dung chính | GĐ
|  | UC-S01 | Cập nhật hồ sơ trang trại, doanh nghiệp | Loại nhà cung cấp, tên, mã số thuế, tỉnh, địa chỉ, diện tích, mô tả, logo, thông tin liên hệ; gửi duyệt lại khi bị từ chối | 5
|  | UC-S02 | Quản lý nông sản | Thêm, sửa, xóa; tải nhiều ảnh; chọn danh mục; mô tả, giá niêm yết, tồn kho, đơn vị, MOQ, ngày thu hoạch, phân loại chất lượng, tiêu chuẩn canh tác; bật hoặc tắt trạng thái bán; không giảm được tồn kho xuống dưới số đang giữ chỗ cộng phần dành cho đợt dư thừa (BR35) | 5
|  | UC-S03 | Thiết lập bậc giá | Thêm, sửa, xóa các bậc “từ X đơn vị, giá Y”; xem trước bảng giá hiển thị cho Buyer | 5
|  | UC-S04 | Quản lý đợt dư thừa | Tạo đợt trên một nông sản đang bán, sửa khi chưa có đơn, kết thúc sớm | 5
|  | UC-S05 | Quản lý nguồn cung mùa vụ | Đăng, sửa, hủy nguồn cung; chuyển thành nông sản đang bán khi thu hoạch | 5
|  | UC-S06 | Xem RFQ được mời | Danh sách và chi tiết RFQ; từ chối lời mời kèm lý do | 7
|  | UC-S07 | Gửi báo giá | Báo giá cho từng dòng mình cung cấp được: đơn giá, số lượng, ngày giao, liên kết với nông sản của mình nếu có; được báo giá một phần các dòng | 7
|  | UC-S08 | Thương lượng báo giá | Sửa báo giá khi chưa được chấp nhận, đồng ý đề nghị của Buyer, đưa đề nghị mới, rút báo giá | 7
|  | UC-S09 | Xem lịch sử báo giá | Tất cả báo giá đã gửi, trạng thái, các vòng thương lượng | 7
|  | UC-S10 | Xử lý đơn hàng | Xác nhận hoặc từ chối đơn mới; cập nhật Đang chuẩn bị, Đang giao, Hoàn thành; hủy đơn đã xác nhận hoặc đang chuẩn bị, kèm lý do | 8
|  | UC-S11 | Xác nhận đã nhận thanh toán | Đối chiếu mã giao dịch chuyển khoản mô phỏng; xác nhận đã thu tiền COD khi hoàn thành đơn | 8
|  | UC-S12 | Xem lịch sử bán hàng và đánh giá | Đơn đã hoàn thành, hủy, từ chối; các đánh giá nhận được | 8
|  | UC-S13 | Xem dashboard bán hàng | Tổng nông sản, tổng đơn, sản lượng bán, doanh thu, nông sản bán chạy, biểu đồ doanh thu theo tháng (Chart.js) | 11

### 5.3. Use case của Buyer

|  | Mã | Use case | Nội dung chính | GĐ
|  | UC-B01 | Cập nhật hồ sơ doanh nghiệp | Loại hình (nhà hàng, siêu thị, cửa hàng thực phẩm, chế biến, khác), tên, mã số thuế, người liên hệ, điện thoại | 6
|  | UC-B02 | Quản lý địa chỉ nhận hàng | Thêm, sửa, xóa, đặt địa chỉ mặc định; Buyer có địa chỉ thì luôn có đúng một địa chỉ mặc định: địa chỉ đầu tiên tự thành mặc định, xóa địa chỉ mặc định thì địa chỉ thêm gần nhất còn lại thành mặc định | 6
|  | UC-B03 | Lưu yêu thích | Lưu hoặc bỏ lưu nông sản, nhà cung cấp (mỗi lượt lưu đúng một đối tượng); xem danh sách đã lưu | 6
|  | UC-B04 | Quản lý giỏ hàng | Thêm, đổi số lượng, xóa; tự tính đơn giá bậc thang và tổng tiền; cảnh báo khi vượt số lượng có thể đặt hoặc dưới MOQ; giỏ không giữ chỗ | 8
|  | UC-B05 | Đặt hàng | Chọn địa chỉ, phương thức thanh toán, ghi chú; tách đơn theo nhà cung cấp; đơn mới giữ chỗ số lượng đã đặt | 8
|  | UC-B06 | Theo dõi và hủy đơn | Xem trạng thái và dòng thời gian của đơn; hủy đơn theo bảng quyền hủy ở mục 7.1; xem lịch sử mua hàng | 8
|  | UC-B07 | Thanh toán và xem hóa đơn | Chuyển khoản mô phỏng hoặc trực tuyến mô phỏng; xem kết quả; xem và in hóa đơn | 8
|  | UC-B08 | Tạo và gửi RFQ | Nhập các dòng nông sản, yêu cầu chất lượng, ngày cần hàng, hạn nhận báo giá; chọn cách gửi | 7
|  | UC-B09 | Xem gợi ý nhà cung cấp | Danh sách nhà cung cấp xếp theo điểm phù hợp, có diễn giải điểm từng tiêu chí | 7
|  | UC-B10 | So sánh báo giá | Bảng so sánh đơn giá, số lượng, ngày giao, thành tiền, đánh giá nhà cung cấp; đánh dấu giá thấp nhất | 7
|  | UC-B11 | Thương lượng báo giá | Trả giá (đề nghị đơn giá, số lượng, ngày giao kèm lời nhắn; có thể bỏ bớt dòng) hoặc từ chối báo giá | 7
|  | UC-B12 | Chấp nhận báo giá | Chốt cả báo giá theo vòng cuối; hệ thống tự tạo đơn hàng "Đã xác nhận" | 7
|  | UC-B13 | Quản lý RFQ | Xem danh sách RFQ và tiến độ chốt số lượng; gia hạn khi còn mở; đóng sớm | 7
|  | UC-B14 | Đánh giá nhà cung cấp | Chấm 1–5 sao và viết nhận xét cho đơn đã hoàn thành; xem lịch sử đánh giá đã viết | 10
|  | UC-B15 | Xem dashboard mua hàng | Tổng đơn, tổng tiền đã mua, nhà cung cấp mua thường xuyên, chi tiêu theo tháng, lịch sử mua hàng | 11

### 5.4. Use case của Admin

|  | Mã | Use case | Nội dung chính | GĐ
|  | UC-A01 | Xem dashboard tổng quan | Số người dùng, số nhà cung cấp chờ duyệt, đơn và RFQ mới, giá trị giao dịch theo tháng | 9, 11
|  | UC-A02 | Quản lý tài khoản | Tìm, lọc theo vai trò và trạng thái; khóa, mở khóa kèm lý do | 9
|  | UC-A03 | Phê duyệt nhà cung cấp | Xem hồ sơ chờ duyệt; duyệt hoặc từ chối kèm lý do | 9
|  | UC-A04 | Quản lý doanh nghiệp thu mua | Xem hồ sơ, địa chỉ, lịch sử giao dịch của Buyer | 9
|  | UC-A05 | Quản lý danh mục | Thêm, sửa, ẩn danh mục hai cấp; không xóa danh mục đang có nông sản | 9
|  | UC-A06 | Quản lý sản phẩm | Xem mọi nông sản; ẩn hoặc hiện lại nông sản vi phạm, kèm lý do | 9
|  | UC-A07 | Quản lý dư thừa và mùa vụ | Xem, ẩn đợt dư thừa và nguồn cung mùa vụ có thông tin sai | 9
|  | UC-A08 | Quản lý RFQ và báo giá | Xem mọi RFQ, báo giá, vòng thương lượng; đóng RFQ vi phạm | 9
|  | UC-A09 | Quản lý đơn hàng | Xem, lọc mọi đơn; hủy đơn khi có khiếu nại, theo bảng quyền hủy ở mục 7.1 | 9
|  | UC-A10 | Quản lý thanh toán | Xem lịch sử thanh toán; xác nhận chuyển khoản thay Supplier; đánh dấu hoàn tiền mô phỏng | 9
|  | UC-A11 | Quản lý bình luận | Ẩn hoặc xóa bình luận không phù hợp | 10
|  | UC-A12 | Quản lý đánh giá | Ẩn hoặc hiện lại đánh giá; điểm trung bình tự tính lại | 10
|  | UC-A13 | Quản lý nội dung website | Banner trang chủ, khối giới thiệu lợi ích, quy trình hoạt động, thông tin liên hệ ở footer | 9
|  | UC-A14 | Thống kê, báo cáo | Giá trị giao dịch theo tháng, số giao dịch theo trạng thái, nông sản và danh mục phổ biến, top nhà cung cấp | 11
|  | UC-A15 | Xem nhật ký hoạt động | Lọc theo người dùng, hành động, thời gian | 9

### 5.5. Use case hệ thống (được «include»)

|  | Mã | Use case | Được gọi từ
|  | UC-X01 | Tính đơn giá theo số lượng | UC-C06, UC-B04, UC-B05
|  | UC-X02 | Kiểm tra số lượng có thể đặt | UC-B04 (cảnh báo); UC-B05, UC-B12 (chặn khi thiếu); UC-S10 (trừ kho khi xác nhận); UC-S02, UC-S04 (BR35, BR09)
|  | UC-X03 | Chấm điểm gợi ý nhà cung cấp | UC-B09
|  | UC-X04 | Gửi thông báo | Mọi use case làm thay đổi trạng thái của đơn, RFQ, báo giá, thanh toán, đánh giá, tài khoản
|  | UC-X05 | Cập nhật trạng thái hết hạn | Đầu mỗi request vào trang có RFQ hoặc báo giá; UC-S07, UC-B11, UC-S08, UC-B12 kiểm tra lại hạn trong transaction (mục 7.3)
|  | UC-X06 | Tạo hóa đơn | UC-B07, UC-S10, UC-S11 (khi thanh toán chuyển sang Đã thanh toán)

### 5.6. Mức ưu tiên triển khai

Phạm vi chia thành 3 mức để luôn có một bản chạy được sớm. Mức ưu tiên chỉ quyết định thứ tự làm và mức hoàn thiện, không bỏ use case nào. Các điểm khác biệt (RFQ, giá bậc thang, chợ dư thừa, mùa vụ, gợi ý nhà cung cấp) không nằm ở mức thấp nhất; RFQ, báo giá và thương lượng thuộc mức Bắt buộc.

|  | Mức | Số UC | Use case | Nội dung
|  | Bắt buộc | 33 | UC-C01 đến C06, C09; UC-S01, S02, S06 đến S10; UC-B01, B02, B04, B05, B06, B08, B10 đến B13; UC-A02 đến A06, A08, A09; UC-X02, X05 | Đăng nhập, phân quyền, quản lý nhà cung cấp, nông sản, Marketplace, giỏ hàng, đơn hàng (COD), RFQ, báo giá, thương lượng
|  | Nên có | 22 | UC-C07, C08, C10; UC-S03, S04, S05, S11, S12, S13; UC-B07, B09, B14, B15; UC-A01, A07, A10, A12, A14; UC-X01, X03, X04, X06 | Giá bậc thang, chợ dư thừa, mùa vụ, gợi ý nhà cung cấp, thanh toán mô phỏng và hóa đơn, đánh giá, thông báo, dashboard
|  | Làm sau cùng | 6 | UC-C11, C12; UC-B03; UC-A11, A13, A15 | Bình luận, nhắn tin, yêu thích, quản lý bình luận, nội dung trang chủ, nhật ký hoạt động
|  | Tổng | 61 |  |

Ở mức Bắt buộc, UC-X01 chỉ trả về giá niêm yết; bậc giá và giá dư thừa được bật khi làm UC-S03 và UC-S04. Trong mỗi giai đoạn, use case Bắt buộc làm trước, chạy được rồi mới làm Nên có. Ví dụ Giai đoạn 8 làm giỏ hàng, đặt hàng và xử lý đơn với COD trước, sau đó mới thêm chuyển khoản và trực tuyến mô phỏng.

## 6. Đặc tả các use case quan trọng

Phần này đặc tả 10 use case có nghiệp vụ phức tạp nhất. Đây cũng là những chỗ dễ sinh lỗi khi viết code. Các mã BR tham chiếu đến quy tắc nghiệp vụ ở phần 8.

### 6.1. UC-B08 · Tạo và gửi RFQ

|  | Mục | Nội dung
|  | Tác nhân | Buyer
|  | Tiền điều kiện | Buyer đã đăng nhập và tài khoản đang hoạt động
|  | Hậu điều kiện | RFQ ở trạng thái "Đang nhận báo giá"; danh sách nhà cung cấp được mời đã được lưu; mỗi nhà cung cấp được mời nhận một thông báo
|  | Quy tắc | BR14, BR15

Luồng chính

- Buyer chọn "Tạo yêu cầu báo giá". Có thể bắt đầu từ dashboard, từ trang một nông sản hoặc từ một nguồn cung mùa vụ; hai cách sau sẽ điền sẵn thông tin.
- Buyer nhập tiêu đề, ngày cần hàng, tỉnh và địa chỉ nhận hàng, hạn nhận báo giá, ghi chú.
- Buyer thêm từng dòng nông sản: danh mục, tên, số lượng, đơn vị, giá mong muốn (không bắt buộc), phân loại chất lượng tối thiểu, tiêu chuẩn canh tác, yêu cầu khác.
- Buyer bấm "Tìm nhà cung cấp phù hợp". Hệ thống chạy UC-X03 rồi hiện danh sách xếp theo điểm.
- Buyer chọn một trong hai cách: gửi cho các nhà cung cấp đã đánh dấu trong danh sách, hoặc gửi mở cho mọi nhà cung cấp đang có hàng thuộc các danh mục của RFQ.
- Hệ thống kiểm tra dữ liệu. Sau đó, trong một transaction, hệ thống lưu RFQ, các dòng và danh sách mời, rồi gửi thông báo (UC-X04).

Luồng thay thế và ngoại lệ

- 2a. Hạn nhận báo giá nằm trong quá khứ hoặc sau ngày cần hàng: báo lỗi ngay tại trường nhập.
- 3a. RFQ không có dòng nào, hoặc có dòng với số lượng nhỏ hơn hoặc bằng 0: báo lỗi ngay tại trường nhập.
- 4a. Không tìm được nhà cung cấp phù hợp: RFQ vẫn được lưu. Buyer có thể mời thêm nhà cung cấp sau, trong UC-B13.

### 6.2. UC-S07 · Gửi báo giá

|  | Mục | Nội dung
|  | Tác nhân | Supplier
|  | Tiền điều kiện | Supplier đã được duyệt và được mời vào RFQ; RFQ đang nhận báo giá; Supplier chưa có báo giá nào cho RFQ này
|  | Hậu điều kiện | Có một báo giá kèm vòng 1, trạng thái "Chờ Buyer phản hồi"; Buyer được thông báo
|  | Quy tắc | BR15, BR16, BR19

Luồng chính

- Supplier mở RFQ từ thông báo hoặc từ mục "RFQ được mời".
- Hệ thống hiển thị các dòng, số lượng còn thiếu, yêu cầu chất lượng, ngày cần hàng và hạn báo giá. Supplier không thấy giá của các nhà cung cấp khác.
- Với mỗi dòng muốn cung cấp, Supplier nhập đơn giá và số lượng có thể cung cấp, có thể liên kết với một nông sản của mình. Supplier nhập thêm ngày giao dự kiến và ghi chú chung.
- Hệ thống kiểm tra theo BR16. Với dòng có liên kết nông sản, số lượng không được vượt số lượng có thể đặt.
- Hệ thống lưu báo giá, vòng 1 và các dòng giá của vòng 1; đánh dấu lời mời là "Đã báo giá"; gửi thông báo cho Buyer.

Luồng thay thế và ngoại lệ

- 3a. Supplier không cung cấp được dòng nào: dùng chức năng "Từ chối lời mời" (UC-S06) và nhập lý do.
- 3b. Báo giá một phần: Supplier chỉ nhập những dòng mình có, với số lượng mình có (lớn hơn 0 và không vượt phần còn thiếu). Dòng để trống không được lưu. Trên bảng so sánh của Buyer, ô của dòng thiếu để trống và tổng tiền chỉ tính các dòng đã báo giá. Ví dụ ở mục 8.3.
- 4a. Dòng có liên kết nông sản mà số lượng vượt số lượng có thể đặt của nông sản đó: báo lỗi tại dòng. Đây chỉ là kiểm tra sớm; khi Buyer chấp nhận, hệ thống kiểm tra lại (UC-B12, 3c).
- 5a. RFQ hết hạn hoặc bị đóng trong lúc Supplier đang nhập: không lưu, báo "RFQ không còn nhận báo giá". Hạn được kiểm tra lại ngay trong transaction lưu báo giá (mục 7.3).

### 6.3. UC-B11 và UC-S08 · Thương lượng báo giá

|  | Mục | Nội dung
|  | Tác nhân | Buyer, Supplier
|  | Tiền điều kiện | Báo giá đang mở; RFQ đang nhận báo giá; báo giá chưa vượt quá 10 vòng
|  | Hậu điều kiện | Mỗi lần thay đổi điều khoản được lưu thành một vòng mới, gồm: người đưa ra, thời điểm, điều khoản từng dòng, lời nhắn
|  | Quy tắc | BR17, BR18, BR19

Luồng chính

- Buyer mở một báo giá đang "Chờ Buyer phản hồi" và chọn "Trả giá". Buyer nhập đơn giá đề nghị cho từng dòng (có thể kèm số lượng, ngày giao; có thể bỏ bớt dòng để chỉ lấy một phần báo giá) và một lời nhắn.
- Hệ thống lưu vòng mới do Buyer đưa ra, chuyển báo giá sang "Chờ Supplier phản hồi" và thông báo cho Supplier.
- Supplier chọn một trong ba cách: (a) Đồng ý: hệ thống tạo vòng mới của Supplier, chép nguyên điều khoản Buyer đã đề nghị; (b) Đề nghị mới: Supplier nhập điều khoản khác; (c) Rút báo giá.
- Sau (a) hoặc (b), báo giá trở lại "Chờ Buyer phản hồi" và Buyer được thông báo. Buyer có thể chấp nhận (UC-B12), trả giá tiếp hoặc từ chối.

Luồng thay thế và ngoại lệ

- 1a. Supplier tự sửa báo giá khi đang "Chờ Buyer phản hồi": hệ thống tạo vòng mới của Supplier và không ghi đè vòng cũ.
- 1b. Buyer từ chối: báo giá chuyển "Bị từ chối" và không thương lượng tiếp được nữa.
- 3a. Báo giá đã đủ 10 vòng: chỉ còn các lựa chọn chấp nhận, từ chối hoặc rút.

### 6.4. UC-B12 · Chấp nhận báo giá và tạo đơn hàng

|  | Mục | Nội dung
|  | Tác nhân | Buyer
|  | Tiền điều kiện | Báo giá đang "Chờ Buyer phản hồi" (vòng cuối do Supplier đưa ra); RFQ đang nhận báo giá và chưa hết hạn
|  | Hậu điều kiện | Có một đơn hàng "Đã xác nhận" gắn với báo giá; báo giá chuyển "Đã chấp nhận"; số lượng đã chốt của các dòng RFQ được cập nhật
|  | Quy tắc | BR18, BR19, BR20, BR21, BR22

Luồng chính

- Buyer mở bảng so sánh báo giá (UC-B10) và bấm "Chấp nhận" ở một báo giá.
- Hệ thống tóm tắt điều khoản của vòng cuối và tổng tiền. Buyer chọn địa chỉ nhận hàng, phương thức thanh toán rồi xác nhận.
- Trong một transaction, hệ thống: khóa RFQ rồi kiểm tra lại hạn và trạng thái; kiểm tra số lượng còn thiếu của từng dòng; trừ tồn kho cho các dòng có liên kết nông sản, nhưng chỉ trong phần có thể đặt (không lấn phần đang giữ chỗ cho đơn khác và phần số dư dành cho đợt dư thừa); tạo đơn "Đã xác nhận" có nguồn là RFQ, chi tiết lấy từ vòng cuối và được kiểm tra lại trước khi lưu (mỗi dòng đơn trỏ tới đúng dòng điều khoản của vòng được chấp nhận); tạo bản ghi thanh toán; chuyển báo giá sang "Đã chấp nhận"; cộng số lượng đã chốt vào từng dòng RFQ.
- Nếu mọi dòng đã đủ số lượng, RFQ chuyển "Đã chốt đủ" và các báo giá còn mở chuyển "Không được chọn".
- Hệ thống thông báo cho Supplier được chọn, cùng các Supplier không được chọn nếu có, rồi chuyển Buyer đến trang chi tiết đơn hàng.

Luồng thay thế và ngoại lệ

- 3a. RFQ vừa hết hạn: rollback và báo "RFQ đã hết hạn, không thể chấp nhận báo giá", kể cả khi RFQ chưa kịp chuyển sang "Hết hạn" (mục 7.3).
- 3b. Số lượng báo giá vượt phần còn thiếu, do Buyer vừa chốt một báo giá khác: rollback, Buyer cần trả giá lại với số lượng phù hợp.
- 3c. Dòng có liên kết nông sản nhưng không đủ số lượng có thể đặt: rollback, hệ thống thông báo cho Supplier cập nhật tồn kho.
- 3d. Báo giá chỉ có một số dòng: vẫn chấp nhận được. RFQ chỉ chuyển "Đã chốt đủ" khi mọi dòng đủ số lượng; Buyer chấp nhận thêm báo giá khác cho các dòng còn thiếu.

### 6.5. UC-B05 · Đặt hàng từ giỏ

|  | Mục | Nội dung
|  | Tác nhân | Buyer
|  | Tiền điều kiện | Buyer đã đăng nhập; giỏ hàng có hàng; Buyer có ít nhất một địa chỉ nhận hàng
|  | Hậu điều kiện | Mỗi nhà cung cấp trong giỏ có một đơn "Chờ xác nhận" kèm một bản ghi thanh toán "Chưa thanh toán"; các dòng đã đặt được xóa khỏi giỏ; số lượng đã đặt được giữ chỗ
|  | Quy tắc | BR07, BR08, BR10, BR23

Luồng chính

- Buyer mở giỏ hàng và bấm "Tiến hành đặt hàng".
- Hệ thống nhóm hàng theo nhà cung cấp, hiện đơn giá (UC-X01), tạm tính của từng nhóm và tổng tiền.
- Buyer chọn địa chỉ nhận hàng và phương thức thanh toán (COD, chuyển khoản mô phỏng hoặc trực tuyến mô phỏng), có thể ghi chú riêng cho từng nhà cung cấp.
- Buyer bấm xác nhận. Server kiểm tra CSRF token rồi mở transaction. Với từng nông sản theo id tăng dần, hệ thống khóa dòng nông sản (SELECT … FOR UPDATE), kiểm tra trạng thái nông sản và nhà cung cấp, MOQ, số lượng có thể đặt (UC-X02), rồi tính lại giá.
- Trong cùng transaction, hệ thống tạo cho mỗi nhà cung cấp một đơn "Chờ xác nhận" có mã đơn riêng. Mỗi dòng chi tiết lưu bản chụp tên, đơn vị, đơn giá và loại giá; dòng hưởng giá dư thừa một phần được tách làm hai (BR10). Hệ thống giữ chỗ bằng câu lệnh UPDATE có điều kiện "tồn kho − giữ chỗ ≥ số lượng", tạo bản ghi thanh toán cho từng đơn rồi xóa các dòng đã đặt khỏi giỏ.
- Hệ thống thông báo cho từng Supplier và hiện trang kết quả với danh sách mã đơn.

Luồng thay thế và ngoại lệ

- 4a. Có dòng vượt số lượng có thể đặt (ví dụ Buyer khác vừa đặt trước), hoặc nông sản đã ngừng bán: rollback, không tạo đơn nào. Hệ thống đánh dấu dòng lỗi kèm số lượng còn có thể đặt và yêu cầu Buyer sửa lại giỏ.
- 4b. Giá đã thay đổi so với lúc thêm vào giỏ (Supplier sửa giá, đợt dư thừa hết hạn, hoặc số dư vừa được người khác giữ chỗ): hệ thống hiện giá mới và yêu cầu Buyer xác nhận lại.
- 4c. Hai Buyer bấm đặt cùng lúc cho cùng một nông sản: request đến sau phải chờ request trước commit rồi mới tính số lượng có thể đặt, nên không thể cùng đặt vượt tồn kho (ví dụ ở mục 8.4).

### 6.6. UC-S10 · Xử lý đơn hàng

|  | Mục | Nội dung
|  | Tác nhân | Supplier
|  | Tiền điều kiện | Supplier đã đăng nhập và đơn hàng thuộc về Supplier này
|  | Hậu điều kiện | Trạng thái đơn đổi đúng theo sơ đồ ở phần 7; tồn kho được cập nhật; mỗi lần đổi trạng thái được ghi lịch sử và gửi thông báo cho Buyer
|  | Quy tắc | BR24, BR25, BR26, BR27, BR28

Luồng chính

- Supplier mở một đơn "Chờ xác nhận", xem chi tiết đơn và tồn kho hiện tại của từng dòng.
- Supplier chọn "Xác nhận". Trong một transaction, hệ thống trừ tồn kho và gỡ phần giữ chỗ của từng nông sản bằng một câu lệnh có điều kiện, làm tương tự với số dư của đợt dư thừa nếu đơn có dòng giá dư thừa, rồi đổi trạng thái sang "Đã xác nhận". Hệ thống ghi lịch sử và thông báo cho Buyer.
- Supplier lần lượt chuyển đơn sang "Đang chuẩn bị", "Đang giao" rồi "Hoàn thành". Với đơn COD, khi bấm "Hoàn thành" Supplier xác nhận luôn là đã thu tiền; thanh toán chuyển "Đã thanh toán" và hệ thống tạo hóa đơn.

Luồng thay thế và ngoại lệ

- 2a. Từ chối đơn: Supplier bắt buộc nhập lý do. Đơn chuyển "Bị từ chối", chỗ giữ được trả lại, tồn kho không đổi, bản ghi thanh toán chuyển "Đã hủy".
- 2b. Có dòng không đủ tồn kho: rollback. Nhờ giữ chỗ (BR08, BR35), trường hợp này chỉ xảy ra khi dữ liệu bị sửa ngoài hệ thống; câu lệnh có điều kiện và ràng buộc CHECK của database là lớp chặn cuối.
- 3a. Supplier hủy đơn khi đơn đang "Đã xác nhận" hoặc "Đang chuẩn bị": bắt buộc nhập lý do. Hệ thống hoàn lại tồn kho và số dư; nếu đơn đã thanh toán thì thanh toán chuyển "Đã hoàn tiền (mô phỏng)" và hóa đơn chuyển "Đã hủy"; đơn từ RFQ được trừ lại số lượng đã chốt.
- 3b. Đơn trả trước chưa thanh toán: nút "Đang giao" bị khóa và có dòng giải thích lý do.
- 3c. Thanh toán đang "Đang xử lý" hoặc "Chờ đối soát": chưa từ chối hay hủy được; Supplier đối soát xong rồi mới hủy.

### 6.7. UC-B07 · Thanh toán mô phỏng

|  | Mục | Nội dung
|  | Tác nhân | Buyer; Supplier hoặc Admin (đối soát chuyển khoản); Cổng thanh toán mô phỏng
|  | Tiền điều kiện | Đơn thuộc về Buyer, đã được xác nhận và chưa giao; phương thức là chuyển khoản hoặc trực tuyến; đơn chưa có lần thanh toán thành công nào
|  | Hậu điều kiện | Có một lần thanh toán mới với kết quả rõ ràng. Nếu thành công, đơn có hóa đơn
|  | Quy tắc | BR29, BR30

Luồng chính A: trực tuyến mô phỏng

- Buyer bấm "Thanh toán ngay" ở trang chi tiết đơn.
- Hệ thống tạo một lần thanh toán "Đang xử lý" với mã giao dịch ngẫu nhiên, rồi chuyển Buyer đến trang cổng giả lập, nơi hiển thị mã đơn và số tiền.
- Buyer chọn "Thanh toán thành công" hoặc "Thanh toán thất bại".
- Nếu thành công: thanh toán chuyển "Đã thanh toán", lưu thời điểm, tạo hóa đơn (UC-X06), thông báo cho cả hai bên. Nếu thất bại: thanh toán chuyển "Thất bại" và trang kết quả có nút thanh toán lại.

Luồng chính B: chuyển khoản mô phỏng

- Buyer xem thông tin tài khoản giả lập, số tiền và nội dung chuyển khoản "VUASO <mã đơn>".
- Buyer nhập mã giao dịch ngân hàng và bấm "Tôi đã chuyển khoản". Thanh toán chuyển "Chờ đối soát" và Supplier được thông báo.
- Supplier (hoặc Admin) xác nhận đã nhận tiền: thanh toán chuyển "Đã thanh toán" và hệ thống tạo hóa đơn. Nếu chưa nhận được tiền, Supplier đánh dấu "Thất bại" và Buyer gửi lại.

Luồng thay thế và ngoại lệ

- Đơn đã thanh toán: nút thanh toán được ẩn.
- Mở lại trang kết quả của một lần thanh toán đã xử lý (bấm hai lần, bấm Back): hệ thống báo "Giao dịch đã được xử lý" và không cập nhật lại.

### 6.8. UC-S04 · Tạo đợt nông sản dư thừa

|  | Mục | Nội dung
|  | Tác nhân | Supplier
|  | Tiền điều kiện | Supplier đã được duyệt; nông sản đang bán, còn số lượng có thể đặt và chưa có đợt dư thừa nào đang hiệu lực
|  | Hậu điều kiện | Có một đợt dư thừa. Trong thời hạn, nông sản xuất hiện ở chợ dư thừa với nhãn và mức giảm giá
|  | Quy tắc | BR09, BR10, BR11, BR12

Luồng chính

- Supplier chọn một nông sản và bấm "Đăng bán dư thừa".
- Supplier nhập số lượng dư, giá ưu đãi, thời gian bắt đầu và kết thúc, lý do dư, mô tả thêm.
- Hệ thống kiểm tra theo BR09, tính mức giảm = (giá niêm yết − giá ưu đãi) / giá niêm yết, và hiện bản xem trước thẻ nông sản dư thừa.
- Supplier xác nhận. Hệ thống lưu đợt dư thừa; từ thời điểm bắt đầu, nông sản xuất hiện ở chợ dư thừa.

Luồng thay thế và ngoại lệ

- 3a. Giá ưu đãi lớn hơn hoặc bằng giá niêm yết, số lượng dư lớn hơn số lượng có thể đặt, ngày kết thúc không sau ngày bắt đầu, hoặc nông sản đã có đợt đang hiệu lực: báo lỗi và không lưu.
- Supplier có thể kết thúc đợt sớm bất cứ lúc nào. Các đơn đã đặt vẫn giữ giá ưu đãi đã ghi trong đơn; đơn còn chờ xác nhận vẫn giữ chỗ trên số dư cho tới khi được xử lý.

### 6.9. UC-B14 · Đánh giá nhà cung cấp

|  | Mục | Nội dung
|  | Tác nhân | Buyer
|  | Tiền điều kiện | Đơn thuộc về Buyer, đang "Hoàn thành" và chưa có đánh giá
|  | Hậu điều kiện | Có một đánh giá gắn với đơn; điểm trung bình của Supplier được tính lại; Supplier được thông báo
|  | Quy tắc | BR31, BR32

Luồng chính

- Ở trang một đơn đã hoàn thành, Buyer bấm "Đánh giá nhà cung cấp".
- Buyer chọn từ 1 đến 5 sao và viết nhận xét.
- Hệ thống kiểm tra theo BR31, lưu đánh giá, tính lại điểm trung bình (BR32) và thông báo cho Supplier.

Luồng thay thế và ngoại lệ

- 1a. Đơn chưa hoàn thành hoặc đã được đánh giá: nút đánh giá không hiển thị. Nếu có request gửi thẳng lên server, server vẫn kiểm tra lại và từ chối.

### 6.10. UC-A03 · Phê duyệt nhà cung cấp

|  | Mục | Nội dung
|  | Tác nhân | Admin
|  | Tiền điều kiện | Admin đã đăng nhập; tài khoản Supplier đang "Chờ duyệt"
|  | Hậu điều kiện | Supplier chuyển "Đang hoạt động" hoặc "Bị từ chối" (kèm lý do); hệ thống ghi nhật ký và gửi thông báo
|  | Quy tắc | BR02

Luồng chính

- Admin mở danh sách chờ duyệt. Số hồ sơ chờ duyệt hiện thành nhãn đếm trên sidebar.
- Admin xem hồ sơ: thông tin trang trại hoặc doanh nghiệp, mã số thuế, địa chỉ, người liên hệ.
- Admin chọn "Duyệt": tài khoản chuyển "Đang hoạt động", hệ thống lưu thời điểm và người duyệt. Hoặc Admin chọn "Từ chối" và bắt buộc nhập lý do: tài khoản chuyển "Bị từ chối".
- Hệ thống ghi nhật ký và thông báo kết quả cho Supplier.

Luồng thay thế và ngoại lệ

- 3a. Supplier bị từ chối sửa hồ sơ và gửi duyệt lại: tài khoản quay về "Chờ duyệt", Admin nhận thông báo.

## 7. Máy trạng thái

Năm đối tượng có vòng đời riêng: đơn hàng, báo giá, RFQ, thanh toán và tài khoản. Mọi lần chuyển trạng thái không có trong các sơ đồ và bảng dưới đây đều bị server từ chối (BR25).

### 7.1. Đơn hàng



Đơn có hai trường trạng thái độc lập: trạng thái đơn (vòng đời giao hàng) và trạng thái thanh toán (lấy theo lần thanh toán mới nhất, mục 7.4). Bảng dưới là bảng trạng thái thống nhất, dùng chung cho tài liệu, code và dữ liệu mẫu; cột cuối giới hạn các cặp giá trị được phép.

|  | Trạng thái đơn | Ý nghĩa | Ai chuyển đến | Tồn kho | Trạng thái thanh toán được phép
|  | Chờ xác nhận | Buyer vừa đặt từ giỏ, chờ Supplier quyết định | Buyer đặt hàng (UC-B05) | Giữ chỗ, chưa trừ | Chưa thanh toán (chưa được trả trước, BR29)
|  | Đã xác nhận | Supplier đã nhận đơn từ giỏ, hoặc đơn tạo từ báo giá được chấp nhận | Supplier (UC-S10) hoặc hệ thống (UC-B12) | Đã trừ | Chưa thanh toán, Đang xử lý, Chờ đối soát, Thất bại, Đã thanh toán
|  | Đang chuẩn bị | Supplier đang gom và đóng gói hàng | Supplier | Đã trừ | Như Đã xác nhận
|  | Đang giao | Hàng đã rời chỗ Supplier | Supplier | Đã trừ | COD: Chưa thanh toán. Trả trước: Đã thanh toán (BR28)
|  | Hoàn thành | Buyer đã nhận hàng, tiền đã thu | Supplier | Đã trừ | Đã thanh toán
|  | Bị từ chối | Supplier không nhận một đơn đang chờ xác nhận | Supplier | Trả chỗ giữ, tồn kho không đổi | Đã hủy
|  | Đã hủy | Đơn bị hủy theo bảng quyền hủy bên dưới | Buyer, Supplier hoặc Admin | Từ Chờ xác nhận: trả chỗ giữ. Từ Đã xác nhận, Đang chuẩn bị: hoàn lại tồn kho | Đã hủy (chưa thu tiền) hoặc Đã hoàn tiền (mô phỏng)

"Bị từ chối" và "Đã hủy" được giữ riêng: "Bị từ chối" chỉ do Supplier, chỉ từ "Chờ xác nhận", để thống kê được tỉ lệ đơn bị nhà cung cấp từ chối. Đơn COD không bao giờ ở "Đang xử lý", "Chờ đối soát" hay "Thất bại". Code kiểm tra cặp trạng thái mỗi khi đổi một trong hai trường, và tests/verify_db.php kiểm tra lại toàn bộ dữ liệu theo bảng này.

Quyền hủy đơn ở từng trạng thái như sau (đã chạy thử đủ 11 trường hợp với 3 vai trò):

|  | Trạng thái lúc hủy | Thanh toán lúc đó | Buyer | Supplier | Admin | Tồn kho | Thanh toán và hóa đơn sau khi hủy
|  | Chờ xác nhận | Chưa thanh toán | Được, không bắt buộc nhập lý do | Dùng "Từ chối", bắt buộc lý do | Được, bắt buộc lý do | Trả chỗ giữ | Thanh toán chuyển Đã hủy; chưa có hóa đơn
|  | Đã xác nhận | Chưa thanh toán hoặc Thất bại | Được, bắt buộc lý do | Được, bắt buộc lý do | Được, bắt buộc lý do | Hoàn lại tồn kho và số dư | Thanh toán chuyển Đã hủy
|  | Đã xác nhận | Đã thanh toán | Không, liên hệ Supplier hoặc Admin | Được, bắt buộc lý do | Được, bắt buộc lý do | Hoàn lại tồn kho và số dư | Thanh toán chuyển Đã hoàn tiền (mô phỏng); hóa đơn chuyển Đã hủy
|  | Đang chuẩn bị | Chưa thanh toán, Thất bại hoặc Đã thanh toán | Không | Được, bắt buộc lý do | Được, bắt buộc lý do | Hoàn lại tồn kho và số dư | Như hai dòng trên, tùy đã thu tiền hay chưa
|  | Đã xác nhận, Đang chuẩn bị | Đang xử lý hoặc Chờ đối soát | Không | Không | Không | Không đổi | Chờ giao dịch có kết quả hoặc đối soát xong rồi mới hủy
|  | Đang giao, Hoàn thành, Bị từ chối, Đã hủy | Bất kỳ | Không | Không | Không | Không đổi | Không đổi

Đơn từ RFQ bị hủy: số lượng đã chốt của các dòng RFQ được trừ lại. RFQ còn mở thì Buyer chấp nhận báo giá khác cho phần thiếu; RFQ đã kết thúc thì không mở lại, Buyer tạo RFQ mới cho phần còn thiếu.

### 7.2. Báo giá



Báo giá chỉ có hai trạng thái mở, nên danh sách báo giá của cả hai bên luôn cho biết đang chờ ai phản hồi. "Không được chọn" xảy ra khi RFQ chốt đủ, bị đóng hoặc hết hạn (BR21).

### 7.3. RFQ

|  | Từ | Sang | Ai hoặc sự kiện | Điều kiện
|  | (mới) | Đang nhận báo giá | Buyer gửi RFQ | BR14
|  | Đang nhận báo giá | Đã chốt đủ | Buyer chấp nhận báo giá | Mọi dòng đã đủ số lượng (BR20)
|  | Đang nhận báo giá | Đã đóng | Buyer đóng sớm, hoặc Admin đóng RFQ vi phạm | Admin phải ghi lý do
|  | Đang nhận báo giá | Hết hạn | Hệ thống (UC-X05), ở request đầu tiên sau hạn | Thời điểm hiện tại ≥ hạn nhận báo giá

Thời điểm kiểm tra hạn và cách chuyển trạng thái:

- RFQ hết hạn khi thời điểm hiện tại ≥ hạn nhận báo giá (expires_at, lưu đến phút, giờ Việt Nam). Thời điểm hết hạn ghi nhận là chính expires_at, không phải lúc hệ thống phát hiện.
- Đầu mỗi request vào trang có RFQ hoặc báo giá (danh sách, chi tiết, bảng so sánh, dashboard), hệ thống chạy UC-X05: chuyển mọi RFQ "Đang nhận báo giá" đã quá hạn sang "Hết hạn", ghi thời điểm đóng bằng expires_at, chuyển các báo giá còn mở sang "Không được chọn" và gửi thông báo. Câu lệnh chỉ đụng RFQ quá hạn còn mở nên chạy lại nhiều lần vẫn đúng.
- Mọi thao tác ghi vào RFQ (gửi báo giá, trả giá, đồng ý, chấp nhận) khóa dòng RFQ (SELECT … FOR UPDATE) rồi so sánh lại NOW() với expires_at ngay trong transaction. Quá hạn thì rollback và báo "RFQ đã hết hạn", kể cả khi bước 2 chưa kịp chạy.
- Không dùng cron vì XAMPP và hosting miễn phí không có sẵn. Đợt dư thừa không cần bước này: trạng thái của đợt được suy ra từ thời gian mỗi lần đọc (mục 7.5).

Đã chạy thử: sau khi đặt hạn về quá khứ, chấp nhận và trả giá đều bị chặn dù RFQ vẫn còn lưu "Đang nhận báo giá"; request kế tiếp chuyển RFQ sang "Hết hạn" đúng một lần.

### 7.4. Thanh toán

Mỗi lần thanh toán là một bản ghi riêng; trạng thái thanh toán của đơn lấy theo lần mới nhất. Thanh toán là trạng thái độc lập với trạng thái đơn; các cặp hợp lệ nằm ở bảng của mục 7.1.

|  | Từ | Sang | Ai hoặc sự kiện | Điều kiện
|  | (mới) | Chưa thanh toán | Hệ thống, khi tạo đơn | 
|  | Chưa thanh toán | Đang xử lý | Buyer mở cổng trực tuyến mô phỏng | Đơn đã được xác nhận (BR29)
|  | Đang xử lý | Đã thanh toán hoặc Thất bại | Cổng mô phỏng trả kết quả | Mỗi giao dịch chỉ xử lý một lần; thành công thì tạo hóa đơn
|  | Chưa thanh toán | Chờ đối soát | Buyer báo đã chuyển khoản | Đơn đã được xác nhận; có mã giao dịch
|  | Chờ đối soát | Đã thanh toán hoặc Thất bại | Supplier hoặc Admin đối soát | Đã thanh toán thì tạo hóa đơn
|  | Chưa thanh toán (COD) | Đã thanh toán | Supplier hoàn tất đơn COD | Đơn chuyển sang Hoàn thành, kèm xác nhận đã thu tiền; tạo hóa đơn
|  | Thất bại | (lần mới) | Buyer thanh toán lại | Tạo bản ghi thanh toán mới
|  | Chưa thanh toán hoặc Thất bại | Đã hủy | Đơn bị từ chối hoặc bị hủy | 
|  | Đã thanh toán | Đã hoàn tiền (mô phỏng) | Đơn bị hủy | BR27; hóa đơn chuyển Đã hủy

Hóa đơn có hai trạng thái: Đã xuất và Đã hủy. Mỗi đơn có tối đa một hóa đơn (BR30); hóa đơn đã hủy vẫn được giữ để tra cứu.

### 7.5. Tài khoản và đợt dư thừa

|  | Từ | Sang | Ai hoặc sự kiện | Điều kiện
|  | (mới) | Đang hoạt động | Buyer đăng ký | 
|  | (mới) | Chờ duyệt | Supplier đăng ký | 
|  | Chờ duyệt | Đang hoạt động hoặc Bị từ chối | Admin duyệt hoặc từ chối | Từ chối phải có lý do
|  | Bị từ chối | Chờ duyệt | Supplier sửa hồ sơ và gửi lại | 
|  | Đang hoạt động | Bị khóa | Admin khóa | Phải có lý do
|  | Bị khóa | Đang hoạt động | Admin mở khóa |

Đợt dư thừa có ba trạng thái, suy ra mỗi lần đọc chứ không lưu thành cột: Sắp diễn ra (chưa tới giờ bắt đầu) → Đang hiệu lực → Đã kết thúc (hết hạn, Supplier kết thúc sớm, hoặc số dư còn lại về 0) (BR11). Khi một đơn đã xác nhận bị hủy, số dư được hoàn lại; đợt còn trong thời hạn và chưa bị kết thúc sớm thì hiệu lực trở lại.

## 8. Quy tắc nghiệp vụ và thuật toán

Hệ thống có 35 quy tắc nghiệp vụ. Mỗi quy tắc đều phải được kiểm tra ở phía server, không chỉ ở giao diện. Phần này cũng đặc tả hai thuật toán (giá bậc thang, gợi ý nhà cung cấp) và bảng sự kiện thông báo.

### 8.1. Tài khoản và quyền

|  | Mã | Quy tắc
|  | BR01 | Email là duy nhất; mỗi tài khoản mang đúng một vai trò; mật khẩu dài từ 8 ký tự và được lưu bằng password_hash()
|  | BR02 | Supplier chỉ được đăng bán, báo giá và nhận đơn khi đang hoạt động (đã duyệt). Supplier đang chờ duyệt vẫn đăng nhập được để hoàn thiện hồ sơ
|  | BR03 | Tài khoản bị khóa không đăng nhập được; nếu đang đăng nhập, phiên bị hủy ở request kế tiếp. Khi Supplier bị khóa, nông sản của họ bị ẩn khỏi Marketplace; các đơn đang xử lý vẫn được giữ để Admin xử lý
|  | BR04 | Người dùng chỉ đọc và sửa dữ liệu của mình. Server luôn kiểm tra chủ sở hữu theo id trong session, không tin id gửi lên từ form hay URL

### 8.2. Nông sản, giá, dư thừa và mùa vụ

|  | Mã | Quy tắc
|  | BR05 | Danh mục do Admin quản lý, Supplier chỉ được chọn. Nông sản đã có đơn hàng không bị xóa hẳn khỏi cơ sở dữ liệu, chỉ chuyển sang "Ngừng bán"
|  | BR06 | Ngưỡng của bậc giá phải lớn hơn MOQ và không trùng nhau. Ngưỡng càng cao thì đơn giá càng thấp, và mọi bậc đều thấp hơn giá niêm yết
|  | BR07 | Server tính lại đơn giá mỗi khi thêm vào giỏ, đổi số lượng hoặc đặt hàng. Mọi giá gửi lên từ trình duyệt đều bị bỏ qua
|  | BR08 | Số lượng đặt phải từ MOQ trở lên và không vượt số lượng có thể đặt (tồn kho − đang giữ chỗ). Khi đặt hàng, server khóa dòng nông sản và giữ chỗ bằng câu lệnh UPDATE có điều kiện; giỏ hàng không giữ chỗ. Đơn vị đếm (thùng, bao, bó, trái) chỉ nhận số nguyên; kg và tấn nhận tối đa 2 chữ số thập phân
|  | BR09 | Mỗi nông sản có tối đa một đợt dư thừa chưa kết thúc (sắp diễn ra hoặc đang hiệu lực). Số lượng dư không vượt số lượng có thể đặt lúc tạo đợt; phần số dư chưa bán được dành riêng cho đợt tới khi đợt kết thúc, nên báo giá RFQ và việc Supplier giảm tồn kho không lấn vào phần này. Giá ưu đãi thấp hơn giá niêm yết, thời gian kết thúc sau thời gian bắt đầu
|  | BR10 | Mua nông sản đang có đợt dư thừa: phần nằm trong số dư có thể đặt hưởng min(giá ưu đãi, giá bậc thang); phần vượt tính giá bậc thang. Bậc giá tính theo tổng số lượng của nông sản trong đơn. Đơn lưu thành hai dòng chi tiết và giỏ hiển thị rõ cách tách trước khi đặt (mục 8.6)
|  | BR11 | Đợt dư thừa kết thúc khi hết hạn, Supplier kết thúc sớm hoặc số dư còn lại về 0. Số dư có thể đặt = min(số dư còn lại − số dư đang giữ chỗ, số lượng có thể đặt của nông sản)
|  | BR12 | Nhãn "Dư thừa" và phân loại chất lượng là hai trường độc lập. Giao diện không dùng từ ngữ hàm ý kém chất lượng ("hàng lỗi", "hàng xấu") cho hàng dư thừa hay hàng có ngoại hình không đồng đều
|  | BR13 | Nguồn cung mùa vụ không đặt mua trực tiếp được, chỉ dùng để tạo RFQ. Sản lượng có thể cung cấp không vượt sản lượng dự kiến; ngày kết thúc thu hoạch dự kiến không được nằm trong quá khứ

### 8.3. RFQ và báo giá

|  | Mã | Quy tắc
|  | BR14 | RFQ có ít nhất một dòng. Hạn nhận báo giá phải sau thời điểm tạo và không sau ngày cần hàng. Buyer chỉ được gia hạn khi RFQ còn mở
|  | BR15 | Supplier chỉ xem và báo giá những RFQ mình được mời, tối đa một báo giá cho mỗi RFQ, và không thấy báo giá của Supplier khác
|  | BR16 | Số lượng báo giá của mỗi dòng phải lớn hơn 0 và không vượt số lượng còn thiếu của dòng đó. Supplier được báo giá một phần: chỉ một số dòng, hoặc ít hơn số lượng còn thiếu
|  | BR17 | Mỗi lần thay đổi điều khoản tạo một vòng mới và không ghi đè vòng cũ. Mỗi báo giá có tối đa 10 vòng; con số này là hằng số trong file config. Chấp nhận, từ chối và rút là sự kiện kết thúc: được ghi vào lịch sử nhưng không tạo vòng mới, nên số vòng hiện hành luôn là vòng có điều khoản mới nhất
|  | BR18 | Chỉ Buyer được chốt báo giá, và chỉ chốt được vòng do Supplier đưa ra
|  | BR19 | RFQ đã hết hạn, đã đóng hoặc đã chốt đủ thì không nhận báo giá mới, không thương lượng và không chấp nhận báo giá. Mọi thao tác ghi khóa dòng RFQ và so sánh lại thời điểm hiện tại với hạn ngay trong transaction (mục 7.3)
|  | BR20 | Một báo giá được chấp nhận tạo đúng một đơn hàng; Buyer chấp nhận cả báo giá theo vòng cuối. Một RFQ có thể chốt nhiều báo giá, nhưng tổng số lượng đã chốt của mỗi dòng không vượt số lượng yêu cầu (database có ràng buộc CHECK chặn thêm). Khi một đơn từ RFQ bị hủy, số lượng đã chốt được trừ lại; RFQ đã kết thúc không mở lại
|  | BR21 | Khi RFQ kết thúc, mọi báo giá còn mở chuyển sang "Không được chọn" và Supplier liên quan được thông báo
|  | BR22 | Dòng báo giá có liên kết nông sản: khi chấp nhận, hệ thống trừ tồn kho ngay vì đơn từ RFQ được tạo ở trạng thái đã xác nhận, và chỉ trừ trong phần có thể đặt, không lấn phần đang giữ chỗ cho đơn khác và phần số dư dành cho đợt dư thừa (BR09); không đủ thì không cho chấp nhận. Dòng không liên kết (hàng sắp thu hoạch) không ảnh hưởng tồn kho

Ví dụ RFQ nhiều dòng, nhiều nhà cung cấp theo góp ý (đã chạy thử, tests/scenarios.php kịch bản 4). Buyer cần 500 kg cà chua, 300 kg khoai tây và 200 kg hành tây. A báo giá cà chua 500 kg và khoai tây 200 kg; B báo giá khoai tây 150 kg và hành tây 200 kg; C chỉ báo giá hành tây.

|  | Bước | Sự kiện | Cà chua | Khoai tây | Hành tây | RFQ
|  | 1 | Ba báo giá đã gửi | 0/500 | 0/300 | 0/200 | Đang nhận báo giá
|  | 2 | Buyer chấp nhận A, hệ thống tạo đơn của A gồm 2 dòng | 500/500 | 200/300 | 0/200 | Đang nhận báo giá
|  | 3 | Buyer bấm chấp nhận B: khoai tây 150 kg vượt phần còn thiếu 100 kg nên bị chặn | 500/500 | 200/300 | 0/200 | Đang nhận báo giá
|  | 4 | Buyer trả giá B: khoai tây 100 kg; B đồng ý (vòng 3) | 500/500 | 200/300 | 0/200 | Đang nhận báo giá
|  | 5 | Buyer chấp nhận B, hệ thống tạo đơn của B gồm 2 dòng | 500/500 | 300/300 | 200/200 | Đã chốt đủ; báo giá C chuyển Không được chọn

Mỗi dòng của đơn trỏ về dòng báo giá của vòng cuối (order_details.quotation_item_id), dòng báo giá trỏ về dòng RFQ (quotation_items.rfq_item_id), và đơn trỏ về báo giá (orders.quotation_id). Sơ đồ quan hệ của chuỗi này nằm ở mục 3.1 tài liệu Giai đoạn 2. Nếu sau đó Buyer hủy đơn của B, số lượng đã chốt trở về 500/200/0 và RFQ vẫn giữ trạng thái Đã chốt đủ.

### 8.4. Đơn hàng

|  | Mã | Quy tắc
|  | BR23 | Mỗi đơn thuộc đúng một Buyer và một Supplier; giỏ có hàng của nhiều Supplier được tách thành nhiều đơn. Tên nông sản, đơn vị, đơn giá và địa chỉ nhận hàng được lưu bản chụp trong đơn, không đổi theo dữ liệu gốc
|  | BR24 | Đơn "Chờ xác nhận" giữ chỗ nhưng chưa trừ tồn kho. Tồn kho bị trừ khi đơn chuyển sang "Đã xác nhận", bằng câu lệnh UPDATE có điều kiện "tồn kho ≥ số lượng" chạy trong transaction, đồng thời gỡ phần giữ chỗ. Nhờ BR08 và BR35, việc thiếu hàng lúc xác nhận chỉ xảy ra khi dữ liệu bị sửa ngoài hệ thống
|  | BR25 | Đơn chỉ đổi trạng thái theo sơ đồ ở phần 7 và chỉ do đúng người được phép. Mỗi lần đổi lưu lại người thực hiện, thời điểm và ghi chú
|  | BR26 | Hủy hoặc từ chối đơn "Chờ xác nhận": trả chỗ giữ, tồn kho không đổi. Hủy từ "Đã xác nhận" hoặc "Đang chuẩn bị": hoàn lại tồn kho và số dư của đợt dư thừa (đợt đã hết hạn hoặc đã kết thúc sớm thì vẫn kết thúc). Từ "Đang giao" trở đi không hủy được
|  | BR27 | Quyền hủy theo bảng ở mục 7.1: Buyer tự hủy đơn "Chờ xác nhận", và đơn "Đã xác nhận" khi chưa trả tiền (Chưa thanh toán hoặc Thất bại); Supplier và Admin hủy từ "Chờ xác nhận" đến "Đang chuẩn bị". Không ai hủy được khi thanh toán đang "Đang xử lý" hoặc "Chờ đối soát". Đơn đã thanh toán bị hủy: thanh toán chuyển "Đã hoàn tiền (mô phỏng)", hóa đơn chuyển "Đã hủy". Mọi lần hủy đều có lý do; Buyer hủy đơn chờ xác nhận không cần nhập, hệ thống ghi lý do mặc định
|  | BR28 | Đơn trả trước chỉ được chuyển "Đang giao" sau khi đã thanh toán. Đơn COD chuyển "Hoàn thành" kèm xác nhận đã thu tiền
|  | BR35 | Supplier không được giảm tồn kho xuống dưới số đang giữ chỗ cộng phần số dư chưa bán của đợt dư thừa chưa kết thúc (BR09); muốn giảm thì từ chối bớt đơn chờ xác nhận hoặc kết thúc đợt sớm trước. Database có ràng buộc CHECK (giữ chỗ ≤ tồn kho) chặn cả khi dữ liệu bị sửa ngoài hệ thống

Ví dụ giữ chỗ theo góp ý (đã chạy thử, kịch bản 1): tồn kho 100 kg.

|  | Bước | Sự kiện | Tồn kho | Đang giữ chỗ | Có thể đặt
|  | 1 | Ban đầu | 100 | 0 | 100
|  | 2 | Buyer A đặt 80 kg, đơn Chờ xác nhận | 100 | 80 | 20
|  | 3 | Buyer B đặt 80 kg: bị chặn, "chỉ còn có thể đặt 20 kg" | 100 | 80 | 20
|  | 4 | Buyer B đặt 20 kg | 100 | 100 | 0
|  | 5 | Supplier xác nhận đơn A | 20 | 20 | 0
|  | 6 | Supplier từ chối đơn B | 20 | 0 | 20
|  | 7 | Buyer A hủy đơn đã xác nhận, chưa thanh toán | 100 | 0 | 100

Khi hai Buyer bấm đặt 80 kg cùng lúc, request đến sau phải chờ request trước commit rồi mới đọc số liệu, nên chỉ một đơn được tạo (kịch bản 2, chạy bằng hai tiến trình PHP thật trên MariaDB 10.11 và MySQL 8.0). Nếu code quên điều kiện, ràng buộc CHECK của database vẫn chặn tiến trình thứ hai.

### 8.5. Thanh toán, đánh giá, thống kê

|  | Mã | Quy tắc
|  | BR29 | Buyer chỉ thanh toán trước (chuyển khoản, trực tuyến) khi đơn đã được xác nhận, để không phát sinh hoàn tiền cho đơn bị từ chối
|  | BR30 | Một đơn có thể có nhiều lần thanh toán nhưng chỉ một lần "Đã thanh toán", với số tiền bằng tổng đơn. Mọi lần thanh toán dùng đúng phương thức Buyer chọn khi đặt hàng; phương thức này không đổi sau đó. Mỗi đơn có tối đa một hóa đơn, tạo ngay khi thanh toán thành công: trực tuyến – khi cổng mô phỏng trả "Thành công"; chuyển khoản – khi Supplier hoặc Admin xác nhận đã nhận tiền; COD – khi Supplier chuyển đơn sang "Hoàn thành" và xác nhận đã thu tiền. Số hóa đơn có dạng HD-202612-00001. Đơn đã có hóa đơn mà bị hủy thì hóa đơn chuyển "Đã hủy", không xóa
|  | BR31 | Chỉ đơn "Hoàn thành" được đánh giá. Mỗi đơn tối đa một đánh giá, do chính Buyer của đơn viết; từ 1 đến 5 sao; nhận xét tối đa 1.000 ký tự
|  | BR32 | Điểm trung bình của Supplier là trung bình số sao của các đánh giá đang hiển thị, làm tròn 1 chữ số thập phân, được tính lại khi thêm, ẩn hoặc hiện lại đánh giá
|  | BR33 | Phải đăng nhập mới bình luận được. Supplier chỉ trả lời bình luận trên nông sản của mình. Admin được ẩn hoặc xóa bình luận
|  | BR34 | Doanh thu và giá trị giao dịch chỉ tính đơn "Hoàn thành", theo ngày hoàn thành. Sản lượng được thống kê riêng theo từng đơn vị; tấn được quy đổi sang kg

### 8.6. Thuật toán tính giá bậc thang (UC-X01)

Giá bậc thang P_b(q) là đơn giá của bậc có ngưỡng lớn nhất nhưng không vượt số lượng mua q. Nếu q chưa đạt bậc nào, P_b(q) là giá niêm yết. Bảng bulk_prices chỉ lưu ngưỡng bắt đầu của mỗi bậc; ngưỡng kết thúc được suy ra từ bậc kế tiếp, nhờ đó các bậc không thể chồng lên nhau hoặc bị hở.

<![CDATA[q_{dt} = \min\left(q,\; Q_{dt}\right) \qquad \text{Thành tiền} = q_{dt} \cdot \min\left(P_{dt},\, P_b(q)\right) + \left(q - q_{dt}\right) \cdot P_b(q)]]>

Trong đó P_dt là giá ưu đãi và Q_dt là số dư có thể đặt của đợt (bằng 0 khi không có đợt hiệu lực, lúc đó thành tiền chỉ còn P_b(q) × q). Bậc giá P_b(q) luôn tính theo tổng số lượng q. Ví dụ đầu dùng bảng giá trong đề bài: giá niêm yết 15.000 đ/kg, MOQ 1 kg, bậc từ 100 kg giá 13.500 đ, bậc từ 500 kg giá 12.000 đ.

|  | Số lượng | Bậc áp dụng | Đơn giá (đ/kg) | Thành tiền (đ)
|  | 80 kg | Giá niêm yết | 15.000 | 1.200.000
|  | 100 kg | Từ 100 kg | 13.500 | 1.350.000
|  | 499 kg | Từ 100 kg | 13.500 | 6.736.500
|  | 500 kg | Từ 500 kg | 12.000 | 6.000.000

Trong ví dụ, mua 500 kg rẻ hơn mua 499 kg tới 736.500 đ. Vì vậy giỏ hàng sẽ có thêm một gợi ý nhỏ: khi lên ngưỡng kế tiếp mà tổng tiền không tăng, hệ thống nhắc Buyer, ví dụ "Mua thêm 1 kg để được giá 12.000 đ/kg và tiết kiệm 736.500 đ".

Ví dụ dư thừa theo góp ý: giá bậc thang áp dụng cho số lượng mua là 12.000 đ/kg, giá dư thừa 10.000 đ/kg, đợt còn 100 kg, Buyer mua 150 kg.

|  | Cách tính | Dòng trong đơn | Thành tiền
|  | Tách dòng (áp dụng) | 100 kg × 10.000 đ (dư thừa) + 50 kg × 12.000 đ (bậc thang) | 1.600.000 đ
|  | Cả dòng theo giá bậc thang (cách cũ, đã bỏ) | 150 kg × 12.000 đ | 1.800.000 đ

Với cách cũ, 50 kg mua thêm làm tổng tiền tăng 800.000 đ so với mua 100 kg, tức 16.000 đ/kg, đắt hơn cả giá bậc thang, nên cách tách dòng được chọn. Đã chạy thử (kịch bản 3): khi đơn này còn chờ xác nhận, Buyer khác mua 150 kg chỉ còn giá bậc thang vì số dư đã được giữ chỗ. Dữ liệu mẫu có đơn DH000017 mua 230 kg xoài, gồm 200 kg giá dư thừa 45.000 đ và 30 kg giá bậc 52.000 đ.

### 8.7. Thuật toán gợi ý nhà cung cấp (UC-X03)

Mỗi nhà cung cấp được chấm điểm phù hợp từ 0 đến 100 theo 6 tiêu chí của đề bài, không dùng AI. Các trọng số được lưu trong file config, nên có thể điều chỉnh mà không phải sửa thuật toán.

<![CDATA[D = 25\,S_{sp} + 25\,S_{sl} + 20\,S_{gia} + 10\,S_{kv} + 10\,S_{tg} + 10\,S_{dg}]]>

|  | Tiêu chí | Cách tính (giá trị từ 0 đến 1) | Trọng số
|  | S_sp · Mức khớp nông sản | 1 nếu cùng danh mục và tên chứa từ khóa của dòng RFQ; 0,6 nếu chỉ cùng danh mục. Nhân 0,5 nếu không đạt phân loại chất lượng hoặc tiêu chuẩn canh tác mà RFQ yêu cầu | 25
|  | S_sl · Số lượng | min(1, có thể đặt / yêu cầu). "Có thể đặt" là tồn kho trừ số đang giữ chỗ của nông sản, hoặc sản lượng có thể cung cấp nếu là nguồn cung mùa vụ | 25
|  | S_gia · Giá | P là giá bậc thang tại min(yêu cầu, có thể đặt), hoặc giá dự kiến nếu là mùa vụ. Nếu Buyer có giá mong muốn T: bằng 1 khi P ≤ T, ngược lại bằng max(0, 1 − (P − T) / T). Nếu không có T: bằng P_min / P, với P_min là giá thấp nhất trong các ứng viên | 20
|  | S_kv · Khu vực | 1 nếu cùng tỉnh nhận hàng; 0,5 nếu cùng miền (Bắc, Trung, Nam); 0 nếu khác miền | 10
|  | S_tg · Thời gian cung ứng | So ngày có hàng với ngày cần hàng. Ngày có hàng là hôm nay nếu còn tồn, hoặc ngày bắt đầu thu hoạch nếu là mùa vụ. Bằng 1 nếu kịp; 0,5 nếu trễ không quá 7 ngày; 0 nếu trễ hơn | 10
|  | S_dg · Đánh giá | Điểm trung bình chia 5. Nhà cung cấp chưa có đánh giá nhận 0,6 (tương đương 3 sao) để không bị loại | 10

Thuật toán chạy theo 4 bước:

- Lọc ứng viên: Supplier đang hoạt động, có ít nhất một nông sản đang bán còn số lượng có thể đặt, hoặc một nguồn cung mùa vụ chưa kết thúc, thuộc danh mục của dòng RFQ và có cùng đơn vị tính (kg và tấn được quy đổi).
- Với mỗi ứng viên và mỗi dòng RFQ, tính điểm cho từng nguồn hàng phù hợp và giữ điểm cao nhất.
- Điểm của nhà cung cấp là trung bình điểm của các dòng RFQ. Dòng mà nhà cung cấp không đáp ứng được tính 0 điểm.
- Sắp xếp giảm dần theo điểm. Nếu bằng điểm, ưu tiên điểm đánh giá cao hơn, rồi đến số đơn hoàn thành nhiều hơn. Hiển thị 10 nhà cung cấp đầu, kèm điểm của từng tiêu chí để Buyer hiểu lý do xếp hạng.

Ví dụ: một nhà hàng cần 500 kg cà chua, giá mong muốn 13.000 đ/kg.

|  | Tiêu chí | Nhà cung cấp A | Nhà cung cấp B
|  | Nguồn hàng | Đang bán, tồn 300 kg, giá bậc từ 100 kg là 13.500 đ | Mùa vụ, có thể cung cấp 800 kg, giá dự kiến 11.500 đ, thu hoạch trễ 10 ngày
|  | S_sp | 1 | 1
|  | S_sl | 0,6 | 1
|  | S_gia | 0,96 | 1
|  | S_kv | 1 (cùng tỉnh) | 0 (khác miền)
|  | S_tg | 1 | 0
|  | S_dg | 0,92 (4,6 sao) | 0,6 (chưa có đánh giá)
|  | Điểm D | 88,4 | 76,0

A đứng đầu nhưng chỉ đủ 300 kg. Buyer có thể chốt báo giá của A cho 300 kg, sau đó chốt thêm 200 kg từ nhà cung cấp khác (BR20). Kiểm tra lại theo góp ý: A = 25 × 1 + 25 × 0,6 + 20 × 0,9615 + 10 × 1 + 10 × 1 + 10 × 0,92 = 88,43, làm tròn 88,4; B = 25 + 25 + 20 + 0 + 0 + 6 = 76,0. Hàm chấm điểm viết bằng PHP cho ra đúng hai số này (kịch bản 7).

### 8.8. Sự kiện thông báo (UC-X04)

|  | Sự kiện | Người nhận
|  | Supplier đăng ký mới hoặc gửi duyệt lại | Admin
|  | Hồ sơ Supplier được duyệt hoặc bị từ chối | Supplier
|  | Có đơn hàng mới; Buyer hủy đơn | Supplier
|  | Đơn được xác nhận, bị từ chối, đổi trạng thái hoặc bị Supplier hay Admin hủy | Buyer
|  | Được mời vào một RFQ | Supplier được mời
|  | Có báo giá mới; Supplier sửa báo giá hoặc đồng ý đề nghị; Supplier rút báo giá hoặc từ chối lời mời | Buyer
|  | Buyer trả giá; báo giá được chấp nhận, bị từ chối hoặc không được chọn | Supplier
|  | Buyer báo đã chuyển khoản | Supplier
|  | Thanh toán thành công | Buyer và Supplier
|  | Có đánh giá mới | Supplier
|  | Có bình luận mới trên nông sản; bình luận được trả lời | Supplier chủ nông sản; người đã hỏi
|  | RFQ hết hạn | Buyer; các Supplier có báo giá còn mở (báo giá chuyển Không được chọn)

## 9. Yêu cầu phi chức năng, bảo mật và đầu vào cho Giai đoạn 2

Giai đoạn 2 (ERD) sẽ giữ 28 bảng dự kiến trong đề bài, thêm 4 bảng (tổng 32 bảng) và làm rõ vai trò của 5 bảng. Các thay đổi này xuất phát từ phân tích ở phần 2 đến phần 8.

### 9.1. Yêu cầu phi chức năng

|  | Nhóm | Yêu cầu
|  | Môi trường | XAMPP với PHP 8.x và MariaDB (hệ quản trị đi kèm XAMPP, tương thích MySQL). Câu lệnh SQL chỉ dùng cú pháp chung để chạy được trên cả MySQL và MariaDB. Yêu cầu MariaDB 10.4 trở lên hoặc MySQL 8.0.16 trở lên vì cơ sở dữ liệu dựa vào ràng buộc CHECK; MySQL 5.7 bỏ qua CHECK nên không được hỗ trợ
|  | Ký tự và thời gian | utf8mb4 cho toàn bộ cơ sở dữ liệu và kết nối PDO; múi giờ Asia/Ho_Chi_Minh ở cả PHP lẫn MySQL
|  | Giao diện | Bootstrap 5, responsive từ 375 px (điện thoại) trở lên; tiền hiển thị dạng 12.000 đ, ngày dạng dd/mm/yyyy
|  | Hiệu năng | Phân trang 12 nông sản mỗi trang ở Marketplace và 20 dòng mỗi trang ở bảng quản trị; đánh chỉ mục cho các cột dùng để lọc; AJAX hỏi thông báo mới mỗi 30 giây
|  | Toàn vẹn dữ liệu | InnoDB có khóa ngoại. Các thao tác ghi vào nhiều bảng (đặt hàng, xác nhận đơn, chấp nhận báo giá, thanh toán) chạy trong transaction của PDO, khóa dòng theo một thứ tự cố định (RFQ → báo giá → dòng RFQ → đơn → nông sản → đợt dư thừa) để tránh deadlock; ràng buộc CHECK là lớp chặn cuối cho tồn kho, giữ chỗ và số lượng đã chốt
|  | Bảo trì | Thư mục chia theo module như mục 12 của đề bài; các helper dùng chung (db, auth, csrf, validate, pricing, matching, notify); các hằng số (trọng số gợi ý, số vòng thương lượng tối đa, giới hạn upload) nằm trong config
|  | Nhật ký | Ghi activity_logs khi đăng nhập, khi Admin thao tác, khi đơn, RFQ hoặc thanh toán đổi trạng thái

Yêu cầu bổ sung ngày 04/12/2026 – triển khai lên tên miền: website phải chạy được cả trên XAMPP lẫn trên hosting có tên miền thật. Lộ trình có thêm Giai đoạn 13 – Triển khai. Cách đáp ứng nằm ở mục 9 của tài liệu Giai đoạn 2 – Thiết kế cơ sở dữ liệu VựaSố.

Theo góp ý về phạm vi, website được đưa thử lên tên miền một lần ngay sau Giai đoạn 8, khi luồng mua bán đã chạy trọn, để phát hiện sớm lỗi riêng của hosting; Giai đoạn 13 là lần triển khai chính thức.

### 9.2. Bảo mật

|  | Rủi ro | Biện pháp
|  | Lộ mật khẩu | Lưu bằng password_hash() và kiểm tra bằng password_verify(); không bao giờ lưu mật khẩu gốc
|  | Dò mật khẩu | Sai 5 lần liên tiếp từ cùng một địa chỉ IP thì IP đó bị chặn đăng nhập vào tài khoản này 15 phút; người ở IP khác vẫn vào được, nên không ai khóa được tài khoản của người khác chỉ bằng cách cố tình nhập sai, miễn là máy chủ nhận đúng IP từng người (website đứng sau proxy thì khai báo proxy tin cậy để đọc IP thật từ header của proxy). Sai 20 lần trong 15 phút tính trên mọi IP thì khóa cả tài khoản 15 phút
|  | Chiếm phiên | Gọi session_regenerate_id(true) sau khi đăng nhập; cookie đặt HttpOnly và SameSite=Lax; phiên hết hạn sau 2 giờ không hoạt động; đăng xuất thì hủy toàn bộ session
|  | SQL Injection | Chỉ dùng prepared statement của PDO, tắt chế độ mô phỏng prepare; tên cột dùng để sắp xếp phải nằm trong danh sách cho phép
|  | XSS | Mọi dữ liệu in ra trang đều qua hàm e() (htmlspecialchars với ENT_QUOTES, UTF-8). AJAX trả về JSON, và JavaScript gán nội dung bằng textContent
|  | CSRF | Mỗi phiên có một token, bắt buộc cho mọi form POST và mọi request AJAX làm thay đổi dữ liệu; thao tác thay đổi dữ liệu chỉ nhận phương thức POST
|  | Truy cập trái phép | Mỗi trang gọi hàm kiểm tra vai trò; mỗi truy vấn dữ liệu riêng đều có điều kiện chủ sở hữu (BR04); trạng thái tài khoản được kiểm tra lại ở mỗi request (BR03)
|  | File upload độc hại | Chỉ nhận JPG, PNG, WEBP, tối đa 2 MB; kiểm tra MIME bằng finfo và getimagesize; đổi tên file ngẫu nhiên; luôn vẽ lại ảnh bằng GD để bỏ mã chèn và EXIF (kể cả vị trí GPS), không vẽ lại được thì từ chối; chặn thực thi PHP trong thư mục uploads bằng .htaccess
|  | Dữ liệu sai | Kiểm tra kiểu, độ dài và khoảng giá trị ở server. Kiểm tra ở trình duyệt chỉ để trải nghiệm tốt hơn
|  | Tài khoản demo bị đổi trên website công khai | Ở chế độ production, tài khoản Supplier, Buyer còn dùng mật khẩu demo đã công bố không đổi được thông tin, ảnh và mật khẩu; trước buổi chấm import lại dữ liệu demo
|  | Người lạ chạy trình cài đặt | Trình cài đặt đòi mã ngẫu nhiên lưu trong thư mục storage/ (bị chặn truy cập qua web), không nhận email Admin mặc định đã công bố và tự khóa sau khi cài

### 9.3. Điều chỉnh danh sách bảng cho Giai đoạn 2

|  | Thay đổi | Bảng | Lý do
|  | Thêm | provinces | Danh mục 34 tỉnh, thành theo sắp xếp hành chính năm 2025, kèm miền Bắc, Trung, Nam để lọc khu vực và tính S_kv. Địa chỉ gồm tỉnh/thành cộng với phần chi tiết dạng chữ (xã/phường, số nhà), phù hợp với mô hình chính quyền hai cấp không còn cấp huyện. Mọi bảng có địa chỉ lưu theo một cách: province_id cộng address_line; hóa đơn lưu địa chỉ đầy đủ đã ghép sẵn vì là bản chụp. Dữ liệu 34 tỉnh nằm trong file init.sql riêng, import một lần trên cả XAMPP lẫn hosting
|  | Thêm | buyer_addresses | Buyer có nhiều địa chỉ nhận hàng (UC-B02)
|  | Thêm | order_status_histories | Lưu từng lần đơn đổi trạng thái (BR25), dùng cho dòng thời gian của đơn
|  | Thêm | site_contents | Nội dung trang chủ do Admin quản lý: banner, lợi ích, quy trình, liên hệ (UC-A13)
|  | Thêm cột | products, surplus_products (reserved_quantity) | Lưu số đang giữ chỗ để giữ chỗ bằng một câu lệnh UPDATE có điều kiện, và để database chặn được bằng ràng buộc CHECK (mục 8.4)
|  | Thêm cột | invoices (status, voided_at) | Hóa đơn của đơn bị hủy chuyển Đã hủy, không xóa (BR30)
|  | Làm rõ | negotiation_histories | Mỗi dòng là một vòng: số vòng, người đưa ra, hành động, lời nhắn, thời điểm
|  | Làm rõ | quotation_items | Lưu điều khoản của từng dòng theo từng vòng (mỗi dòng gắn với một vòng thương lượng). Nhờ đó lịch sử thương lượng đầy đủ và chuẩn hóa, không cần lưu JSON
|  | Làm rõ | surplus_products | Là đợt dư thừa gắn với một dòng products, không có tồn kho riêng (QT5)
|  | Làm rõ | rfq_suppliers | Danh sách lời mời, đồng thời là điều kiện để Supplier được xem RFQ (BR15)
|  | Làm rõ | bulk_prices | Chỉ lưu ngưỡng bắt đầu và đơn giá; ngưỡng kết thúc được suy ra (mục 8.6)

Các cột mới đã xác định: products (min_order_qty, reserved_quantity, quality_grade, farming_standard, status), surplus_products (reserved_quantity), suppliers (supplier_type, approval_status, rating_avg, rating_count), users (failed_login_count, login_locked_until), orders (source, quotation_id, payment_method, payment_status), rfq_items (fulfilled_quantity), invoices (status, voided_at). Tên cột cuối cùng theo từ điển dữ liệu của Giai đoạn 2.

Kiểm tra lại 32 bảng theo góp ý: không có bảng nào được tạo chỉ để phục vụ một chức năng phụ. Ba trong bốn bảng thêm mới phục vụ chức năng Bắt buộc (provinces: lọc khu vực và chấm điểm; buyer_addresses: đặt hàng; order_status_histories: dòng thời gian của đơn). Năm bảng gắn với chức năng Làm sau cùng (site_contents, comments, favorites, messages, activity_logs) đều là bảng lá: không bảng nào khác tham chiếu tới chúng, nên làm các chức năng này muộn cũng không phải sửa các bảng còn lại. Bốn bảng comments, favorites, messages, activity_logs vốn nằm trong danh sách 28 bảng của đề bài.

### 9.4. Các giả định cần bạn xác nhận

Tài liệu đã áp dụng các giả định dưới đây. Nếu bạn muốn đổi điều nào, hãy báo trước khi bắt đầu Giai đoạn 2.

- Tên thương hiệu là VựaSố.
- Nền tảng không thu phí sàn. "Doanh thu" trên dashboard Admin là tổng giá trị giao dịch của các đơn hoàn thành.
- Buyer được kích hoạt ngay khi đăng ký, chỉ Supplier cần Admin duyệt.
- Đơn tạo từ báo giá được chấp nhận vào thẳng trạng thái "Đã xác nhận", vì hai bên đã thống nhất điều khoản.
- Tồn kho được trừ khi Supplier xác nhận đơn, không phải khi Buyer đặt hàng, theo đúng quy tắc trong đề bài; đơn chờ xác nhận giữ chỗ để hai Buyer không đặt vượt tồn kho (mục 8.4).
- Giá dư thừa tách dòng: phần trong số dư có thể đặt hưởng giá ưu đãi, phần vượt tính giá bậc thang (mục 8.6).
- Buyer chấp nhận cả báo giá; muốn lấy một phần thì trả giá bằng một vòng mới. RFQ đã chốt đủ không mở lại khi một đơn của nó bị hủy.
- Buyer không tự hủy đơn đã thanh toán; Supplier hoặc Admin hủy và hoàn tiền mô phỏng (mục 7.1).