<?php
/**
 * File: includes/labels.php
 *
 * Database lưu trạng thái bằng mã tiếng Anh (pending, approved...); nhãn tiếng Việt
 * và màu hiển thị nằm ở đây (quy ước chung từ Giai đoạn 2). Các giai đoạn sau bổ sung
 * thêm nhãn cho đơn hàng, RFQ, báo giá vào cùng file.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

const ROLE_ADMIN    = 'admin';
const ROLE_SUPPLIER = 'supplier';
const ROLE_BUYER    = 'buyer';

const ROLE_LABELS = [
    'admin'    => 'Quản trị viên',
    'supplier' => 'Nhà cung cấp',
    'buyer'    => 'Doanh nghiệp thu mua',
];

const SUPPLIER_TYPES = [
    'producer'    => 'Nhà sản xuất (trang trại, hợp tác xã)',
    'distributor' => 'Nhà phân phối',
];

const BUYER_TYPES = [
    'restaurant'  => 'Nhà hàng',
    'supermarket' => 'Siêu thị',
    'food_store'  => 'Cửa hàng thực phẩm',
    'processor'   => 'Cơ sở chế biến',
    'other'       => 'Khác',
];

/** Đơn vị tính của nông sản (products.unit) */
const UNIT_LABELS = [
    'kg'    => 'kg',
    'tan'   => 'tấn',
    'thung' => 'thùng',
    'bao'   => 'bao',
    'bo'    => 'bó',
    'trai'  => 'trái',
];

/** Trạng thái duyệt hồ sơ Supplier (mục 7.5): nhãn và màu badge Bootstrap */
const APPROVAL_LABELS = [
    'pending'  => ['Chờ duyệt', 'warning'],
    'approved' => ['Đã duyệt', 'success'],
    'rejected' => ['Bị từ chối', 'danger'],
];

const USER_STATUS_LABELS = [
    'active' => ['Đang hoạt động', 'success'],
    'locked' => ['Bị khóa', 'secondary'],
];

const ORDER_STATUS_LABELS = [
    'pending'   => ['Chờ xác nhận', 'warning'],
    'confirmed' => ['Đã xác nhận', 'primary'],
    'preparing' => ['Đang chuẩn bị', 'info'],
    'shipping'  => ['Đang giao', 'info'],
    'completed' => ['Hoàn thành', 'success'],
    'rejected'  => ['Bị từ chối', 'danger'],
    'cancelled' => ['Đã hủy', 'secondary'],
];

const RFQ_STATUS_LABELS = [
    'open'      => ['Đang nhận báo giá', 'primary'],
    'completed' => ['Đã chốt đủ', 'success'],
    'closed'    => ['Đã đóng', 'secondary'],
    'expired'   => ['Hết hạn', 'secondary'],
];

const QUOTATION_STATUS_LABELS = [
    'waiting_buyer'    => ['Chờ Buyer phản hồi', 'warning'],
    'waiting_supplier' => ['Chờ nhà cung cấp phản hồi', 'info'],
    'accepted'         => ['Đã chấp nhận', 'success'],
    'rejected'         => ['Bị từ chối', 'danger'],
    'withdrawn'        => ['Đã rút', 'secondary'],
    'not_selected'     => ['Không được chọn', 'secondary'],
];

const INVITATION_STATUS_LABELS = [
    'invited'  => ['Chưa xem', 'primary'],
    'viewed'   => ['Đã xem', 'info'],
    'declined' => ['Đã từ chối', 'secondary'],
    'quoted'   => ['Đã báo giá', 'success'],
];

const NEGOTIATION_ACTION_LABELS = [
    'submit' => 'Gửi báo giá', 'revise' => 'Nhà cung cấp sửa báo giá', 'counter' => 'Đề nghị mới', 'agree' => 'Đồng ý đề nghị',
    'accept' => 'Chấp nhận', 'reject' => 'Từ chối', 'withdraw' => 'Rút báo giá',
];

const PAYMENT_STATUS_LABELS = [
    'unpaid' => ['Chưa thanh toán', 'warning'], 'processing' => ['Đang xử lý', 'info'], 'pending_verification' => ['Chờ đối soát', 'info'],
    'paid' => ['Đã thanh toán', 'success'], 'failed' => ['Thất bại', 'danger'], 'refunded' => ['Đã hoàn tiền', 'secondary'], 'cancelled' => ['Đã hủy', 'secondary'],
];

/** Nhãn cho mã hành động trong activity_logs (cùng quy ước với dữ liệu demo seed.sql) */
const ACTIVITY_LABELS = [
    'auth.register'           => 'Đăng ký tài khoản',
    'auth.login'              => 'Đăng nhập',
    'auth.login_failed'       => 'Đăng nhập sai',
    'auth.login_locked'       => 'Chặn đăng nhập theo IP (sai 5 lần)',
    'auth.account_locked'     => 'Khóa tài khoản 15 phút (sai nhiều lần từ nhiều nơi)',
    'auth.login_blocked'      => 'Tài khoản bị khóa cố đăng nhập',
    'auth.logout'             => 'Đăng xuất',
    'account.update_profile'  => 'Cập nhật thông tin cá nhân',
    'account.change_password' => 'Đổi mật khẩu',
    'account.password_locked' => 'Đăng xuất do nhập sai mật khẩu hiện tại nhiều lần',
    'system.install'          => 'Cài đặt website',
    'supplier.approve'        => 'Duyệt nhà cung cấp',
    'supplier.reject'         => 'Từ chối nhà cung cấp',
    'user.lock'               => 'Khóa tài khoản',
    'user.unlock'             => 'Mở khóa tài khoản',
    'order.reject'            => 'Từ chối đơn hàng',
    'order.create'            => 'Đặt đơn hàng',
    'order.confirm'           => 'Xác nhận đơn hàng',
    'order.prepare'           => 'Chuyển đơn sang Đang chuẩn bị',
    'order.ship'              => 'Chuyển đơn sang Đang giao',
    'order.complete'          => 'Hoàn thành đơn hàng',
    'order.cancel'            => 'Hủy đơn hàng',
    'payment.report'          => 'Báo đã chuyển khoản',
    'payment.verify'          => 'Xác nhận đã nhận chuyển khoản',
    'payment.paid'            => 'Thanh toán trực tuyến thành công',
    'payment.failed'          => 'Thanh toán thất bại',
    'comment.hide'            => 'Ẩn bình luận',
    'review.hide'             => 'Ẩn đánh giá',
    'supplier.update_profile' => 'Cập nhật hồ sơ trang trại',
    'supplier.resubmit'       => 'Gửi duyệt lại hồ sơ nhà cung cấp',
    'supplier.update_bank'    => 'Đổi tài khoản ngân hàng',
    'buyer.update_profile'    => 'Cập nhật hồ sơ doanh nghiệp',
    'buyer.address_create'    => 'Thêm địa chỉ nhận hàng',
    'buyer.address_update'    => 'Sửa địa chỉ nhận hàng',
    'buyer.address_delete'    => 'Xóa địa chỉ nhận hàng',
    'rfq.create'              => 'Tạo yêu cầu báo giá',
    'rfq.extend'              => 'Gia hạn yêu cầu báo giá',
    'rfq.close'               => 'Đóng sớm yêu cầu báo giá',
    'rfq.invite'              => 'Mời thêm nhà cung cấp',
    'rfq.decline'             => 'Từ chối lời mời báo giá',
    'quotation.submit'        => 'Gửi báo giá',
    'quotation.revise'        => 'Sửa báo giá',
    'quotation.counter'       => 'Đề nghị mới cho báo giá',
    'quotation.agree'         => 'Đồng ý đề nghị của Buyer',
    'quotation.reject'        => 'Từ chối báo giá',
    'quotation.withdraw'      => 'Rút báo giá',
    'quotation.accept'        => 'Chấp nhận báo giá',
    'product.create'          => 'Thêm nông sản',
    'product.update'          => 'Sửa nông sản',
    'product.update_prices'   => 'Cập nhật bậc giá',
    'product.activate'        => 'Bật bán nông sản',
    'product.pause'           => 'Tạm ngừng bán nông sản',
    'product.archive'         => 'Ngừng kinh doanh nông sản',
    'product.delete'          => 'Xóa nông sản',
    'surplus.create'          => 'Tạo đợt dư thừa',
    'surplus.update'          => 'Sửa đợt dư thừa',
    'surplus.close'           => 'Kết thúc sớm đợt dư thừa',
    'seasonal.create'         => 'Đăng nguồn cung mùa vụ',
    'seasonal.update'         => 'Sửa nguồn cung mùa vụ',
    'seasonal.cancel'         => 'Hủy nguồn cung mùa vụ',
    'seasonal.convert'        => 'Chuyển mùa vụ thành nông sản',
    'category.create'         => 'Thêm danh mục',
    'category.update'         => 'Sửa danh mục',
    'category.hide'           => 'Ẩn danh mục',
    'category.show'           => 'Hiện danh mục',
    'category.delete'         => 'Xóa danh mục',
    'product.hide'            => 'Admin ẩn nông sản',
    'product.unhide'          => 'Admin hiện lại nông sản',
    'surplus.hide'            => 'Admin ẩn đợt dư thừa',
    'surplus.unhide'          => 'Admin hiện lại đợt dư thừa',
    'seasonal.hide'           => 'Admin ẩn nguồn cung mùa vụ',
    'seasonal.unhide'         => 'Admin hiện lại nguồn cung mùa vụ',
    'rfq.admin_close'         => 'Admin đóng yêu cầu báo giá',
    'content.create'          => 'Thêm nội dung trang chủ',
    'content.update'          => 'Sửa nội dung trang chủ',
    'content.delete'          => 'Xóa nội dung trang chủ',
    'comment.create'          => 'Đặt câu hỏi trên nông sản',
    'comment.reply'           => 'Trả lời câu hỏi',
    'comment.hide'            => 'Ẩn bình luận',
    'comment.unhide'          => 'Hiện lại bình luận',
    'comment.delete'          => 'Xóa bình luận',
    'review.create'           => 'Đánh giá nhà cung cấp',
    'review.hide'             => 'Ẩn đánh giá',
    'review.unhide'           => 'Hiện lại đánh giá',
];

/** Trạng thái nông sản (products.status) */
const PRODUCT_STATUS_LABELS = [
    'active'   => ['Đang bán', 'success'],
    'paused'   => ['Tạm ngừng', 'warning'],
    'archived' => ['Ngừng kinh doanh', 'secondary'],
];

/** Trạng thái đợt dư thừa, suy ra mỗi lần đọc (mục 7.5) */
const SURPLUS_STATE_LABELS = [
    'upcoming' => ['Sắp diễn ra', 'info'],
    'active'   => ['Đang hiệu lực', 'success'],
    'ended'    => ['Đã kết thúc', 'secondary'],
];

/** Trạng thái nguồn cung mùa vụ (seasonal_supplies.status) */
const SEASONAL_STATUS_LABELS = [
    'open'      => ['Đang đăng', 'success'],
    'cancelled' => ['Đã hủy', 'secondary'],
    'converted' => ['Đã chuyển thành nông sản', 'primary'],
];

/** In badge trạng thái: label_badge(APPROVAL_LABELS, 'pending') */
function label_badge(array $labels, ?string $code): string
{
    if ($code === null || !isset($labels[$code])) {
        return '<span class="badge text-bg-light">' . e($code ?? '') . '</span>';
    }
    [$text, $color] = $labels[$code];
    return '<span class="badge text-bg-' . e($color) . '">' . e($text) . '</span>';
}

function label_text(array $labels, ?string $code): string
{
    if ($code === null || !isset($labels[$code])) {
        return (string)$code;
    }
    $v = $labels[$code];
    return is_array($v) ? (string)$v[0] : (string)$v;
}

/** Phân loại chất lượng (products.quality_grade). BR12: không dùng từ hàm ý kém chất lượng. */
const QUALITY_LABELS = [
    'standard' => 'Tiêu chuẩn',
    'uneven'   => 'Ngoại hình không đồng đều',
];

/** Tiêu chuẩn canh tác (products.farming_standard) */
const FARMING_LABELS = [
    'conventional' => 'Thông thường',
    'vietgap'      => 'VietGAP',
    'globalgap'    => 'GlobalGAP',
    'organic'      => 'Hữu cơ',
];

/** Miền của tỉnh/thành (provinces.region) */
const REGION_LABELS = [
    'north'   => 'Miền Bắc',
    'central' => 'Miền Trung',
    'south'   => 'Miền Nam',
];

/** Lý do có hàng dư thừa (surplus_products.reason) */
const SURPLUS_REASON_LABELS = [
    'bumper_crop'     => 'Được mùa',
    'cancelled_order' => 'Đối tác hủy đơn',
    'over_plan'       => 'Thu hoạch vượt kế hoạch',
    'other'           => 'Lý do khác',
];

/** Nguồn của đơn giá (order_details.price_type), dùng khi hiện kết quả tính giá */
const PRICE_TYPE_LABELS = [
    'base'      => 'Giá niêm yết',
    'bulk'      => 'Giá theo số lượng',
    'surplus'   => 'Giá dư thừa',
    'quotation' => 'Giá báo giá',
];
