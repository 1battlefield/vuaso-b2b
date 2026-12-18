# VựaSố – Giai đoạn 7: RFQ, báo giá, thương lượng

11/12/2026

## Tóm tắt

Giai đoạn 7 hoàn thành ngày 11/12/2026. Doanh nghiệp thu mua gửi yêu cầu báo giá (RFQ) kèm gợi ý nhà cung cấp phù hợp, so sánh báo giá, trả giá, chấp nhận để tạo đơn; nhà cung cấp xem RFQ được mời, từ chối hoặc gửi báo giá, thương lượng nhiều vòng. **Không đổi lược đồ database**: website đang chạy chỉ cần tải đè file mới.

- 1 file nghiệp vụ mới `includes/rfq.php`, 3 trang Buyer (`buyer/rfq-create.php`, `rfqs.php`, `quotations.php`), 2 trang Supplier (`supplier/rfqs.php`, `quotations.php`), `assets/js/rfq.js`.
- Mỗi hàm ghi tự kiểm tra vai trò và chủ sở hữu (lấy từ phiên), chạy trong một transaction, khóa RFQ trước rồi mới tới báo giá, so hạn bằng `NOW()` của database ngay trong transaction.
- Nút "Yêu cầu báo giá" ở trang chi tiết nông sản và "Tạo yêu cầu báo giá" ở thẻ mùa vụ tự hiện (`rfq_link()` chờ sẵn file `buyer/rfq-create.php` từ Giai đoạn 4).
- Thêm `tests/rfq_test.php` (121 kiểm tra, có 9 ca chạy song song bằng tiến trình con) và 21 kiểm tra HTTP trong `web_test.php` (phần 12).
- 27 lần đưa code sai trở lại (21 ở nghiệp vụ, 6 ở trang) đều làm test FAIL (bảng ở mục Kiểm thử).

| Bộ kiểm thử | Kết quả trên MariaDB 10.4.32 |
| --- | --- |
| rfq_test.php (mới) | 121/121 |
| web_test.php | 134/134 khi có `--write` (113 cũ + 21 mới), 40/40 khi chỉ đọc |
| verify_db, constraints, auth_test, catalog_test, supplier_test, buyer_test, scenarios, verify_erd | 65, 25, 108, 104, 129, 51, 83, 18: không đổi, đều đạt |

## Các điểm đã thống nhất trước khi làm

1. Địa chỉ nhận hàng của RFQ chọn trong sổ địa chỉ; kiểm tra địa chỉ thuộc đúng Buyer cả lúc tạo RFQ lẫn lúc chấp nhận. RFQ và đơn lưu bản sao (tỉnh, địa chỉ, người nhận).
2. Không sửa nội dung RFQ sau khi gửi. Còn mở thì gia hạn, mời thêm, đóng sớm được.
3. Buyer từ chối được báo giá ở cả hai trạng thái mở (chờ Buyer, chờ Supplier); Supplier rút được ở cả hai.
4. Buyer trả giá chỉ sửa hoặc bỏ dòng của vòng hiện hành, không thêm dòng, không đổi nông sản liên kết. Supplier đưa điều khoản mới thì báo giá lại được bất kỳ dòng nào; mỗi vòng kiểm tra lại BR16 (không vượt phần còn thiếu tại thời điểm đó).
5. Nông sản liên kết: của chính Supplier, cùng đơn vị với dòng RFQ, chưa ngừng kinh doanh. Tiêu chuẩn canh tác phải đúng loại yêu cầu (chấm điểm).
6. Gửi mở (theo tài liệu): mời mọi nhà cung cấp hiện công khai có nông sản hiện công khai còn hàng, hoặc mùa vụ đang mở, thuộc danh mục của ít nhất một dòng. Không lọc theo điểm hay đơn vị. Vẫn lưu `rfq_suppliers` như RFQ000004. Tối đa 20 dòng mỗi RFQ.
7. Sau khi chấp nhận, đơn chỉ xem được (khối "Đơn hàng đã tạo"); quản lý đơn thuộc Giai đoạn 8. Thông báo cho Supplier trỏ tới `supplier/quotations.php?id=`.
8. `doc_code()` ở `includes/helpers.php`, khóa `rfq` ở `config/config.php`. Website đã cài có config cũ chưa có khóa `rfq` vẫn chạy với mặc định (10 vòng, trọng số 25/25/20/10/10/10), có test.
9. **Nông sản liên kết bị tạm ngừng bán (paused) vẫn cho chốt; bị Admin ẩn (`is_hidden = 1`) hoặc ngừng kinh doanh (archived) thì chặn**, báo rõ dòng nào, rollback toàn bộ. Lý do: tạm ngừng là Supplier tự dừng bán lẻ trên Marketplace, còn báo giá là cam kết riêng với Buyer; ẩn là quyết định của quản trị viên. Có test cho cả ba.

## Trạng thái

RFQ (`rfqs.status`):

| Từ | Sang | Khi nào |
| --- | --- | --- |
| (mới) | open | Buyer gửi RFQ |
| open | completed | Chấp nhận báo giá làm mọi dòng đủ số lượng (BR20) |
| open | closed | Buyer đóng sớm (Admin đóng ở Giai đoạn 9) |
| open | expired | `rfq_expire_due()` thấy `NOW() ≥ expires_at`; thời điểm kết thúc = `expires_at` |

RFQ đã kết thúc không mở lại. Khi RFQ kết thúc, báo giá còn mở chuyển `not_selected` và Supplier được thông báo (BR21).

Báo giá (`quotations.status`), mỗi lần đưa điều khoản là một vòng mới (tối đa 10, BR17):

| Từ | Thao tác | Sang |
| --- | --- | --- |
| (mới) | Supplier gửi báo giá (vòng 1) | waiting_buyer |
| waiting_buyer | Supplier sửa (revise, vòng mới) | waiting_buyer |
| waiting_buyer | Buyer trả giá (counter, vòng mới) | waiting_supplier |
| waiting_supplier | Supplier đồng ý (agree, vòng mới chép điều khoản Buyer) hoặc đề nghị mới (counter) | waiting_buyer |
| waiting_buyer | Buyer chấp nhận | accepted (tạo đơn) |
| waiting_buyer, waiting_supplier | Buyer từ chối | rejected |
| waiting_buyer, waiting_supplier | Supplier rút | withdrawn |
| waiting_buyer, waiting_supplier | RFQ hoàn tất, đóng, hết hạn | not_selected |

Chấp nhận, từ chối, rút ghi một dòng lịch sử không có số vòng (`round_no = NULL`). Mọi cặp khác bị từ chối và không đổi dữ liệu (16 cặp có test riêng).

Lời mời (`rfq_suppliers.status`): invited → viewed (lần đầu Supplier mở RFQ) → quoted (gửi báo giá) hoặc declined (từ chối kèm lý do 5–255 ký tự, chỉ khi chưa báo giá).

## Nghiệp vụ – `includes/rfq.php`

| Hàm | Use case | Ghi chú |
| --- | --- | --- |
| `rfq_validate()`, `rfq_create()` | UC-B08 | BR14: ít nhất 1 dòng, hạn nhận báo giá sau hiện tại và không sau ngày cần hàng; số lượng theo BR08 (đơn vị đếm không nhận số lẻ, "1.000" bị từ chối), giá không nhận "12.000". Gửi theo lời mời chỉ nhận nhà cung cấp có trong gợi ý tính lại lúc gửi. Không có ai để mời vẫn lưu RFQ |
| `rfq_suggest()`, `rfq_match_score()`, `rfq_explain()` | UC-B09, UC-X03 | Công thức mục 8.7, trọng số trong config; diễn giải từng tiêu chí, không in liên hệ nhà cung cấp |
| `rfq_extend()`, `rfq_close()`, `rfq_invite_more()` | UC-B13 | Chỉ khi RFQ còn mở và chưa tới hạn |
| `rfq_mark_viewed()`, `rfq_decline()` | UC-S06 | |
| `quote_submit()` | UC-S07 | Báo giá một phần được; mỗi Supplier một báo giá cho mỗi RFQ (BR15) |
| `quote_counter_buyer()` | UC-B11 | |
| `quote_supplier_offer()`, `quote_agree()`, `quote_withdraw()` | UC-S08 | |
| `quote_reject()` | UC-B11 | |
| `quote_accept()` | UC-B12 | Tạo đơn, xem dưới |
| `rfq_expire_due()` | UC-X05 | Gọi đầu mọi trang RFQ/báo giá và hai bảng điều khiển |
| `rfq_order_line_errors()` | | Kiểm tra dòng đơn khớp đúng vòng được chấp nhận (chạy trong transaction chấp nhận) |

Chấm điểm gợi ý (mục 8.7): D = 25·Ssp + 25·Ssl + 20·Sgiá + 10·Skv + 10·Stg + 10·Sđg.

- Ứng viên: nhà cung cấp hiện công khai; nông sản hiện công khai còn số lượng có thể đặt, hoặc mùa vụ đang mở; cùng danh mục; cùng đơn vị (kg và tấn quy đổi ×1000).
- Ssp = 1 nếu tên nguồn chứa tên dòng RFQ (không phân biệt hoa thường, dấu), 0,6 nếu chỉ cùng danh mục; nhân 0,5 nếu chưa đạt chất lượng hoặc tiêu chuẩn canh tác yêu cầu.
- Ssl = min(1, có thể cung cấp / cần). Sgiá theo bậc giá tại min(cần, có thể cung cấp) hoặc giá dự kiến của mùa vụ: có giá mong muốn T thì 1 nếu P ≤ T, ngược lại max(0, 1 − (P − T)/T); không có T thì Pmin/P.
- Skv: cùng tỉnh 1, cùng miền 0,5. Stg: có hàng kịp ngày 1, trễ ≤ 7 ngày 0,5. Sđg: điểm trung bình/5, chưa có đánh giá 0,6.
- Mỗi dòng lấy nguồn tốt nhất, điểm nhà cung cấp là trung bình các dòng; hòa thì xét đánh giá rồi số đơn hoàn tất; hiện 10 nhà cung cấp đầu. Ví dụ của tài liệu cho A = 88,4 và B = 76,0 (có test).

Chấp nhận báo giá (UC-B12), toàn bộ trong một transaction:

1. Khóa RFQ, rồi báo giá; báo giá phải của RFQ thuộc Buyer (khác thì "Không tìm thấy").
2. Kiểm tra lại: RFQ đang mở và `NOW() < expires_at` (BR19, kể cả khi UC-X05 chưa kịp chạy); báo giá đang chờ Buyer (BR18) và đúng vòng Buyer đang xem (Supplier vừa sửa thì báo "vừa được cập nhật"); phương thức thanh toán thuộc `cod`, `bank_transfer`, `online`; địa chỉ thuộc Buyer; nhà cung cấp còn hoạt động (BR03) và còn được duyệt (BR02).
3. Khóa các dòng RFQ; mỗi dòng không vượt phần còn thiếu (BR20).
4. Khóa nông sản liên kết theo id tăng dần; chặn nông sản ngừng kinh doanh, bị Admin ẩn, đổi đơn vị; trừ kho bằng `UPDATE … WHERE stock − reserved − phần đợt dư thừa ≥ số lượng` (BR22). Thiếu hàng thì rollback rồi thông báo Supplier cập nhật tồn kho.
5. Tạo đơn `confirmed` (nguồn `rfq`, `confirmed_at`), dòng đơn giá `quotation` với bản sao tên và đơn vị, thanh toán `unpaid`, lịch sử trạng thái NULL → confirmed; cộng số lượng đã chốt; thành tiền và tổng tiền luôn tính lại ở server (BR23).
6. Báo giá `accepted`; đủ mọi dòng thì RFQ `completed` và báo giá còn mở `not_selected` (BR21).

Thứ tự khóa trong mọi hàm: rfqs → quotations → rfq_items → products → surplus_products (nhiều dòng cùng bảng theo id tăng dần), nên không có deadlock với các hàm Giai đoạn 5 (chỉ khóa products → surplus_products).

## Các trang

| Trang | Nội dung |
| --- | --- |
| `buyer/rfq-create.php` | Form RFQ nhiều dòng (thêm/bỏ dòng bằng JS; không có JS vẫn gửi được một dòng), điền sẵn từ `?product=` hoặc `?seasonal=` (lưu nguồn mùa vụ, chọn sẵn nhà cung cấp đó). Nút "Tìm nhà cung cấp phù hợp" chỉ tính gợi ý, không ghi gì; "Gửi RFQ" mới lưu |
| `buyer/rfqs.php` | Danh sách lọc theo trạng thái; `?id=` chi tiết: tiến độ chốt từng dòng, bảng so sánh báo giá (UC-B10: giá, số lượng, thành tiền vòng mới nhất, nhãn "Giá thấp nhất", ngày giao, tổng, đánh giá), lời mời, mời thêm, gia hạn, đóng sớm, khối "Đơn hàng đã tạo" (chỉ xem) |
| `buyer/quotations.php` | Danh sách; `?id=` điều khoản hiện hành, lịch sử các vòng, trả giá, từ chối, chấp nhận hai bước ("Xem lại và chấp nhận" hiện tóm tắt tổng tiền, địa chỉ, phương thức; "Xác nhận chấp nhận" mới tạo đơn) |
| `supplier/rfqs.php` | RFQ được mời; `?id=` chỉ khi được mời (khác thì 404), gửi báo giá (từng dòng: số lượng, đơn giá, nông sản liên kết), từ chối kèm lý do |
| `supplier/quotations.php` | Báo giá của mình; sửa, đồng ý, đề nghị mới, rút; đơn đã tạo (chỉ xem) |

Supplier không thấy báo giá, giá hay tên của Supplier khác ở bất kỳ trang hay thông báo nào (BR15). Nút gửi có `data-once`: `rfq.js` chặn gửi form lần hai (không vô hiệu nút để giữ giá trị `action` của nút); server cũng từ chối lần chấp nhận thứ hai vì báo giá đã kết thúc, và `orders.quotation_id` là UNIQUE.

## Bảo mật

- BR04: Buyer chỉ thấy RFQ và báo giá của mình, Supplier chỉ thấy RFQ được mời và báo giá của mình; id của người khác trả 404 ở trang và "Không tìm thấy" ở hàm, không lộ trạng thái. Hàm kiểm tra chủ sở hữu trước trạng thái.
- CSRF cho mọi form POST. GET kèm `action` không đổi dữ liệu. Supplier mở trang Buyer và ngược lại: 403.
- XSS: tiêu đề, tên dòng, yêu cầu khác, ghi chú, lời nhắn thương lượng, lý do từ chối, nội dung thông báo đều lưu nguyên văn và in bằng `e()`.
- Tiền và số lượng không nhận dấu chấm ngăn cách nghìn; đơn vị đếm không nhận số lẻ; mọi thành tiền tính lại ở server.

## Ranh giới với Giai đoạn 8

Chấp nhận báo giá tạo đơn `confirmed` cùng thanh toán `unpaid`, trừ kho các dòng có liên kết nông sản. Chưa có trang quản lý đơn (`buyer/orders.php`, `supplier/orders.php`), hủy đơn hay thanh toán: thuộc Giai đoạn 8. Thông báo đã lưu vào bảng `notifications`; trang xem thông báo thuộc Giai đoạn 10.

## Chạy thử trên XAMPP

Đăng nhập `bepviet@vuaso.vn` (Buyer), `dongduong@vuaso.vn` (Supplier), mật khẩu `Vuaso@123`:

1. Buyer → **Tạo RFQ**: thêm 2 dòng (cà chua 500 kg, rau muống 200 kg), bấm "Tìm nhà cung cấp phù hợp", mở "Vì sao gợi ý", chọn nhà cung cấp, "Gửi RFQ".
2. Supplier `dongduong` → **RFQ được mời** → mở RFQ vừa gửi (lời mời chuyển "Đã xem") → nhập số lượng, đơn giá, liên kết nông sản → "Gửi báo giá".
3. Buyer → RFQ → bảng so sánh → "Chấp nhận / trả giá" → "Trả giá" sửa đơn giá → Supplier "Đồng ý" hoặc đưa đề nghị mới.
4. Buyer → "Xem lại và chấp nhận" → kiểm tra tóm tắt → "Xác nhận chấp nhận": quay về RFQ, thấy "Đơn hàng đã tạo", tiến độ dòng tăng, tồn kho nông sản liên kết giảm.
5. Seed có sẵn RFQ000001 (2 báo giá chờ Buyer) và RFQ000004 (gửi mở) để thử ngay.
6. Hết hạn: tạo RFQ hạn nhận báo giá vài phút tới, chờ quá hạn rồi mở lại trang: RFQ tự chuyển "Hết hạn".

Cập nhật hosting: tải đè các file mới từ `vuaso-upload-hosting.zip` (bỏ qua thư mục `install/`, giữ `config/config.local.php`, `storage/`, `uploads/`). Không có câu ALTER nào. Không cần thêm khóa `rfq` vào `config.local.php`.

## Kiểm thử

```
php tests/rfq_test.php "mysql:host=127.0.0.1;port=3307;dbname=agri_b2b;charset=utf8mb4" root ""
php tests/web_test.php http://localhost/agri-b2b --write
```

`rfq_test.php` gọi thẳng các hàm trong `includes/rfq.php`.

- Script tạo một danh mục thử riêng, 3 Buyer, 5 Supplier (email `@kiemthu.vuaso.test`) cùng nông sản, mùa vụ; gợi ý và gửi mở chỉ xét danh mục thử nên không đụng dữ liệu demo. Chạy xong xóa hết (RFQ, báo giá, đơn, thông báo, danh mục).
- Phần chạy song song gọi lại chính file đó bằng `--child=` với giờ bắt đầu chung.

| Nhóm | Số kiểm tra | Nội dung chính |
| --- | --- | --- |
| 1. Chấm điểm | 7 | Ví dụ 8.7 (88,4 và 76,0), config cũ không có khóa `rfq`, ứng viên (tấn quy đổi kg, mùa vụ, loại chờ duyệt và hết hàng), thứ hạng, tiêu chuẩn sai nhân 0,5, diễn giải không lộ liên hệ |
| 2. Form RFQ | 10 | BR14, địa chỉ của người khác, "1.000"/"12.000", số lẻ với thùng, 21 dòng, ENUM, dòng trống, kiểm tra lại địa chỉ trong transaction |
| 3. Tạo RFQ | 8 | Mời ngoài gợi ý bị chặn, mã RFQ, bản sao địa chỉ, lời mời và thông báo, gửi mở đúng tập nhà cung cấp, không ai để mời vẫn lưu, mời thêm không trùng |
| 4. Báo giá | 16 | Đã xem, từ chối, BR02, BR15, BR16, nông sản của người khác, khác đơn vị, vượt số có thể đặt, báo giá một phần, tổng tiền |
| 5. Phân quyền | 6 | Buyer B / Supplier S2 thao tác trên dữ liệu của A / S1, sai vai trò, BR03 |
| 6. Thương lượng | 9 | Trả giá thêm dòng, vòng cũ, giữ liên kết, BR18, đồng ý chép đúng, revise, đủ 10 vòng, vòng 11 bị chặn |
| 7. Chuyển trạng thái | 16 | 12 cặp từ rejected/withdrawn và 4 cặp từ trạng thái mở, mỗi cặp một dòng |
| 8. Chấp nhận | 23 | ENUM thanh toán, địa chỉ, NCC bị khóa / hết duyệt, nông sản bị ẩn, thiếu hàng rollback + thông báo, tạm ngừng vẫn chốt, đơn, tổng tiền, bản sao, dòng đơn, trừ kho, thanh toán, lịch sử, BR35 sau khi trừ kho, BR20, hoàn tất, BR21 |
| 9. Ngừng kinh doanh | 3 | Xóa nông sản có báo giá mở → archived, chấp nhận bị chặn nêu rõ dòng, đề nghị mới bị chặn |
| 10. Hạn, gia hạn, đóng | 10 | BR14 khi gia hạn, múi giờ +07:00, BR19 khi `expires_at` đã qua nhưng trạng thái còn open, UC-X05 chạy lại không thông báo trùng, đóng sớm |
| 11. Đồng thời | 9 | Kết nối khác giữ khóa RFQ thì chấp nhận và đề nghị mới phải chờ; hai lần chấp nhận cùng báo giá; hai báo giá vượt tổng; hai Buyer cùng nông sản; Supplier sửa lúc Buyer chấp nhận; giảm tồn kho / ngừng kinh doanh lúc chấp nhận; gia hạn lúc UC-X05 chạy; 3 tiến trình UC-X05 |
| 12. Toàn vẹn | 3 | Không dòng chốt vượt, mọi đơn khớp vòng, không tồn kho âm |

Phần 12 mới của `web_test.php` (chỉ chạy với `--write`, 21 kiểm tra): tạo RFQ gửi mở; `<script>` ở tiêu đề, ghi chú, quy cách, lời nhắn in dạng chữ; POST không token 403; GET `?action=send` và `?action=accept` không ghi; địa chỉ của người khác; nhà cung cấp không được mời và Buyer khác: 404; sai vai trò 403; "1.000"/"12.000"; chấp nhận hai bước, số vòng cũ, gửi lại bước 2 không tạo đơn thứ hai; Supplier thấy đơn chỉ xem; mở trang sau hạn thì RFQ tự chuyển "Hết hạn" (script chờ khoảng 2 phút).

### Chứng minh test bắt được lỗi (đưa code sai trở lại rồi chạy)

| # | Code sai đưa vào (`includes/rfq.php` trừ khi ghi khác) | Test FAIL |
| --- | --- | --- |
| M1 | Bỏ BR16 (số lượng vượt phần còn thiếu) | 4 ca, gồm "Số lượng vượt phần còn thiếu 500 kg bị từ chối (BR16)" |
| M2 | Bỏ BR20 khi chấp nhận | CHECK `chk_rfq_items_fulfilled` của database chặn, test báo lỗi ngoài dự kiến |
| M3 | Bỏ so hạn bằng `NOW()` (BR19) | 3 ca quá hạn nhưng trạng thái còn open |
| M4 | Không so số vòng đang xem | "Trả giá với số vòng cũ bị từ chối" |
| M5 | `quote_lock()` không kiểm tra chủ sở hữu | 4 ca Buyer B / Supplier S2 thao tác dữ liệu người khác |
| M6 | Trừ kho không điều kiện | CHECK `chk_products_stock` chặn ở ca thiếu hàng (test báo lỗi ngoài dự kiến) |
| M7 | Cho chốt nông sản ngừng kinh doanh | 3 ca mục 9 |
| M8 | Cho chốt khi nhà cung cấp bị khóa | 2 ca nhà cung cấp bị khóa / hết duyệt và các ca sau |
| M9 | UC-X05 không kiểm tra lại trạng thái trong khóa | "Ba tiến trình UC-X05 cùng lúc … thông báo đúng một lần" (Buyer nhận 3 thông báo) |
| M10 | Địa chỉ khi chấp nhận không lọc `buyer_id` | "Địa chỉ không thuộc Buyer bị từ chối" |
| M11 | Bỏ kiểm tra phương thức thanh toán | Database báo lỗi ENUM, test báo lỗi ngoài dự kiến |
| M12 | Buyer trả giá thêm được dòng mới | "Buyer trả giá thêm dòng mới … bị từ chối" |
| M13 | Chốt đủ không đóng báo giá còn lại (BR21) | "Báo giá còn mở chuyển Không được chọn …" |
| M14 | Gửi mở mời cả nhà cung cấp hết hàng | "Gửi mở: mời S1, S2, S3 …" |
| M15 | Không quy đổi giá tấn → kg | "Nguồn tính theo tấn quy về kg" |
| M16 | Không giảm điểm khi chưa đạt tiêu chuẩn | "Yêu cầu hữu cơ mà nguồn là VietGAP …" |
| M17 | Cho chốt nông sản bị Admin ẩn | "Nông sản liên kết bị Admin ẩn …" |
| M18 | Không cộng số lượng đã chốt | 3 ca, gồm "Đã chốt 300/500 và 100/200" và BR20 |
| M19 | Mời nhà cung cấp ngoài gợi ý | "Mời nhà cung cấp chờ duyệt … bị từ chối" |
| M20 | `rfq_create()` không kiểm tra lại địa chỉ | "rfq_create kiểm tra lại địa chỉ trong transaction" |
| M21 | `quote_lock()` không khóa RFQ và báo giá | "RFQ đang bị khóa ở kết nối khác: chấp nhận và đề nghị mới đều chờ khóa RFQ" (lần chạy đầu không ca nào FAIL vì UNIQUE và khóa dòng RFQ che lỗi, nên đã thêm ca này) |
| W1 | buyer/quotations.php in lời nhắn thương lượng không qua `e()` | web_test "lời nhắn chứa <script> in dạng chữ" |
| W2 | buyer/rfqs.php chi tiết RFQ không lọc `buyer_id` | "Buyer khác (bepviet) mở RFQ và báo giá của Buyer này: 404" |
| W3 | buyer/quotations.php bỏ `csrf_verify()` | 3 ca, gồm "Bước 2 không có token CSRF: 403" |
| W4 | supplier/rfqs.php không bắt buộc có lời mời (LEFT JOIN) | "Nhà cung cấp không được mời mở RFQ: 404" |
| W5 | buyer/rfqs.php không gọi `rfq_expire_due()` | "Mở trang sau hạn: RFQ tự chuyển Hết hạn (UC-X05)" |
| W6 | Bước "Xem lại" tạo đơn luôn (chấp nhận một bước) | 3 ca, gồm "Bước 1 Xem lại … chưa tạo đơn" |

Sau mỗi lần chạy, file được ghi lại bản gốc và so byte (`cmp`) trùng khớp.

Sau mỗi lần, file được ghi lại nội dung gốc và so khớp từng byte với bản sao.

### Kết quả trên database mới import (MariaDB 10.4.32, PHP 8.0.30, Apache 2.4.58)

| Script | Kết quả |
| --- | --- |
| verify_db.php | 65/65 (65/65 lại sau cùng) |
| constraints.php | 25/25 |
| auth_test.php | 108/108 |
| catalog_test.php | 104/104 |
| supplier_test.php | 132/132 (129 trước góp ý 12/12) |
| buyer_test.php | 51/51 |
| rfq_test.php | 121/121 |
| scenarios.php | 83/83 |
| verify_erd.php | 18/18 |
| web_test.php --write | 138/138 (134 trước góp ý 12/12) |
| web_test.php (chỉ đọc) | 40/40 |

### Độ rộng trang (scrollWidth / clientWidth)

Đo bằng iframe cùng nguồn ở từng độ rộng, đăng nhập `bepviet` (Buyer) và `dongduong` (Supplier):

| Trang | 360 | 390 | 768 | 1366 |
| --- | --- | --- | --- | --- |
| buyer/index.php, rfq-create.php (và `?seasonal=1`) | 345/345 | 375/375 | 753/753 | 1351/1351 |
| buyer/rfqs.php | 345/345 | 375/375 | 753/753 | 1366/1366 |
| buyer/rfqs.php?id=1 (bảng so sánh), ?id=5 | 345/345 | 375/375 | 753/753 | 1351/1351 |
| buyer/quotations.php | 345/345 | 375/375 | 753/753 | 1366/1366 |
| buyer/quotations.php?id=1, ?id=2 | 345/345 | 375/375 | 753/753 | 1351/1351 |
| supplier/index.php, rfqs.php, rfqs.php?id=1, ?id=4 | 345/345 | 375/375 | 753/753 | 1351/1351 |
| supplier/quotations.php, ?id=1, ?id=7 | 345/345 | 375/375 | 753/753 | 1351/1351 |

Không trang nào tràn ngang (chênh 15 px là thanh cuộn dọc). Bảng so sánh rộng nằm trong khung cuộn ngang riêng (`.table-responsive`).

Thử JavaScript trong trình duyệt tích hợp, không có lỗi console:

- thêm 2 dòng, bỏ 1 dòng: số thứ tự đánh lại 1, 2, tên ô `items[0]`, `items[1]`; thành tiền tạm tính và tổng đúng;
- "Tìm nhà cung cấp phù hợp" hiện gợi ý và "Vì sao gợi ý"; bấm "Gửi RFQ" hai lần liên tiếp: chỉ một lần gửi đi, tạo đúng RFQ000005;
- Supplier gửi báo giá qua form, thành tiền tạm tính 500 × 12.500 = 6.250.000 đ;
- Buyer "Xem lại và chấp nhận" hiện tóm tắt; bấm "Xác nhận chấp nhận" hai lần: một đơn DH000019, quay về RFQ có khối "Đơn hàng đã tạo".

Lỗi tìm thấy khi thử giao diện: mở form từ `?product=1` rồi bấm "Tìm" thì nhà cung cấp của nông sản đó không được chọn sẵn (danh sách gợi ý chưa hiện nên trình duyệt không gửi lựa chọn). Đã sửa: trang giữ nhà cung cấp nguồn trong ô ẩn `prefer`; lần tìm đầu chọn sẵn nhà cung cấp đó nếu có trong gợi ý, không thì chọn sẵn 3 nhà cung cấp điểm cao nhất. Thử lại: chọn sẵn đúng "Hợp tác xã Rau sạch Đơn Dương".

## Xử lý góp ý kiểm thử ngày 12/12/2026

Báo cáo kiểm thử độc lập trên commit 40dfa95 (PHP 8.3, MariaDB 10.11, MySQL 8.0) kết luận phần RFQ, báo giá, thương lượng **đạt**, còn 2 lỗi mức trung bình và 1 góp ý. Đã sửa cả ba trên cấu trúc hiện tại, không đổi lược đồ.

| Lỗi | Đã sửa | File | Kiểm chứng |
| --- | --- | --- | --- |
| 1. Lưu form sửa nông sản ghi đè tồn kho đã bị đơn RFQ trừ, sinh hàng ảo (lỗi của Giai đoạn 5, lộ ra khi chấp nhận báo giá tự trừ kho) | Form sửa gửi kèm ô ẩn `stock_seen` = tồn kho lúc mở form. `supplier_product_save` khóa dòng nông sản (FOR UPDATE) rồi so: tồn kho hiện tại khác `stock_seen` thì báo "Tồn kho vừa thay đổi từ 2.500 kg thành 500 kg, có thể do đơn vừa trừ kho…", không lưu. Trang giữ nguyên các ô khác, ô tồn kho và `stock_seen` chuyển sang số mới để Supplier nhập lại. Request không có `stock_seen` (form cũ) coi như đã thấy đúng số gửi lên, nên gửi tồn kho khác số hiện tại cũng bị chặn. Lỗi kiểm tra đầu vào thì giữ `stock_seen` cũ, không lặng lẽ lấy số mới. Giai đoạn 8 trừ kho khi xác nhận đơn giỏ hàng cũng được bảo vệ bởi cùng kiểm tra này | includes/supplier.php, supplier/product-edit.php | supplier_test: 3 ca mới (đổi thì chặn, nhập lại theo số mới thì lưu được, không đổi thì sửa ô khác vẫn lưu được). web_test: 3 ca mới theo đúng cách tái hiện (mở form nông sản 1, Buyer chấp nhận báo giá liên kết 50 kg, lưu form: bị chặn; form cũ không có `stock_seen`: bị chặn; lưu lại với số mới: được). Code cũ: X1 |
| 2. `tests/rfq_test.php` FAIL trên PHP 8.1 trở lên: `new DateTime("+$d days")` với `$d = -1` thành `"+-1 days"`, PHP mới hiểu là ngày mai | `new DateTime(sprintf('%+d days', $d), …)` cho ra `"-1 days"` | tests/rfq_test.php | Đã tìm cùng kiểu viết trong cả dự án: chỉ còn `"+$i month"` ở includes/supply.php và seasonal/index.php với `$i ≥ 0`, `"-{$f['harvest']} day"` ở catalog_test với số dương; không bị ảnh hưởng. Máy phát triển chỉ có PHP 8.0.30, phiên bản này hiểu `"+-1 days"` là hôm qua nên không tái hiện được lỗi ở đây; theo báo cáo, bản sửa đã chạy 121/121 trên PHP 8.3 |
| Góp ý: tắt JavaScript, gửi 2 POST "Gửi RFQ" giống nhau thì tạo 2 RFQ | Form tạo RFQ có ô ẩn `form_key` (16 ký tự hex ngẫu nhiên, giữ qua các lần "Tìm"). Gửi thành công thì lưu `form_key → id RFQ` trong phiên (tối đa 20 mã gần nhất). Gửi lại cùng mã thì không tạo thêm, chuyển tới RFQ đã tạo kèm thông báo. Hai request cùng phiên được PHP xếp hàng (khóa file phiên), nên request sau luôn thấy kết quả của request trước. Request không có `form_key` vẫn tạo được như cũ | buyer/rfq-create.php | web_test: 1 ca mới (gửi lại đúng form: 302 tới RFQ đã tạo, số RFQ không tăng). Code cũ: X3 |

Đưa code cũ trở lại rồi chạy (file được ghi lại bản sửa và so byte trùng khớp sau khi chạy):

| # | Code cũ đưa vào | Test FAIL |
| --- | --- | --- |
| X1 | `supplier_product_save` bỏ so `stock_seen` (code cũ) | supplier_test: "Tồn kho đổi từ lúc mở form (50 → 30) thì lưu bị chặn…"; web_test: 3 ca, gồm "Lưu form sửa nông sản mở trước khi đơn RFQ trừ kho: bị chặn…" (code cũ lưu được, trả 302) |
| X2 | Trang không dùng số gửi lên khi thiếu `stock_seen` | web_test "Form cũ không có stock_seen, gửi tồn kho khác số hiện tại: cũng bị chặn" |
| X3 | buyer/rfq-create.php bỏ kiểm tra `form_key` đã gửi (code cũ) | web_test "Gửi lại đúng form tạo RFQ (không JS): không tạo RFQ thứ hai…" (code cũ tạo RFQ000007) |

`supplier_test.php` tăng từ 129 lên 132 kiểm tra, `web_test.php --write` từ 134 lên 138.

### Kiểm thử hồi quy (commit b8eb03c)

Báo cáo hồi quy ngày 12/12/2026 (PHP 8.3, MariaDB 10.11, MySQL 8.0, env production) kết luận **đạt, Giai đoạn 7 có thể chốt**:

- rfq_test 121/121 trên PHP 8.3 với cả hai database (lần trước 36/121); đây là xác nhận cho lỗi 2 mà máy phát triển (PHP 8.0) không tái hiện được. Các script khác: 65, 25, 108, 104, 132, 51, 83, 18; web_test 138/138 và 40/40.
- Lỗi 1: đạt 11/11, gồm đúng các bước tái hiện cũ và 8 lần chạy song song (lưu form đúng lúc chấp nhận): tồn kho luôn khớp kho thật.
- Chống gửi trùng RFQ: gửi lại 2 lần hoặc 4 lần song song chỉ tạo 1 RFQ; hai form khác nhau tạo 2 RFQ; Buyer khác dùng lại `form_key` không bị chuyển sang RFQ của người khác; `form_key` chứa ký tự lạ không lỗi, không phản chiếu ra trang.
- Kiểm thử độc lập Giai đoạn 5, 6, 7 chạy lại đều đạt; trang sửa nông sản và tạo RFQ không tràn ngang ở 360 và 1366 px; cài mới bằng zip hosting đạt 19/19.

Góp ý chữ nghĩa (không bắt buộc, để lại cho Giai đoạn 8): request tự dựng không có `stock_seen` nhận câu báo "Tồn kho vừa thay đổi từ 800 kg thành 2.000 kg", trong đó 800 là số vừa nhập chứ không phải số cũ. Người dùng đi qua form không gặp trường hợp này. Hướng sửa: khi thiếu `stock_seen` thì báo "Tồn kho hiện là 2.000 kg, hãy mở lại form rồi lưu."

## Danh sách file và giai đoạn tiếp theo

| File | Thay đổi |
| --- | --- |
| includes/rfq.php | Mới: nghiệp vụ UC-B08 đến B13, UC-S06 đến S09, UC-X03, UC-X05 |
| buyer/rfq-create.php, buyer/rfqs.php, buyer/quotations.php | Mới |
| supplier/rfqs.php, supplier/quotations.php | Mới |
| assets/js/rfq.js | Mới: thêm/bỏ dòng, thành tiền tạm tính, chống gửi hai lần |
| tests/rfq_test.php | Mới: 121 kiểm tra |
| includes/helpers.php | `doc_code()` |
| includes/labels.php | Nhãn trạng thái báo giá, lời mời, thao tác thương lượng, thanh toán; 13 mã nhật ký |
| includes/bootstrap.php | Nạp rfq.php |
| config/config.php, config.sample.php | Khóa `rfq` (số vòng, trọng số); bản mẫu ghi chú tùy chọn |
| buyer/index.php, supplier/index.php | Chạy UC-X05; lối tắt Tạo RFQ, Báo giá; số báo giá chờ Supplier |
| assets/css/app.css | Dòng RFQ, thẻ gợi ý, bảng so sánh, lịch sử thương lượng |
| tests/web_test.php | Phần 12 (21 kiểm tra, thêm 4 sau góp ý 12/12) |
| includes/supplier.php, supplier/product-edit.php | Góp ý 12/12: chặn ghi đè tồn kho đã thay đổi (`stock_seen`) |
| tests/supplier_test.php | Góp ý 12/12: 3 kiểm tra |
| README.md, CLAUDE.md | Tiến độ, lệnh và kết quả kiểm thử |

Chưa làm trong giai đoạn này, theo đúng phạm vi đã thống nhất:

- quản lý đơn, hủy đơn, thanh toán (Giai đoạn 8); Admin đóng RFQ, `admin/rfqs.php` (Giai đoạn 9); trang thông báo (Giai đoạn 10);
- `tests/scenarios.php` vẫn dùng bản mẫu `tests/lib/nghiep_vu.php` cho kịch bản RFQ (không sửa); các quy tắc tương ứng có test riêng gọi code thật trong `rfq_test.php`;
- kiểm thử tự động cho JavaScript: thử tay trong trình duyệt.

**Giai đoạn tiếp theo: Giai đoạn 8 – Giỏ hàng, đặt hàng, quản lý đơn.**
