<?php
/**
 * File: includes/site.php
 *
 * Dữ liệu và thành phần dùng chung của giao diện: nội dung trang chủ (bảng site_contents),
 * menu theo vai trò, ảnh đại diện. Menu chỉ hiện những trang đã có file, nên mỗi giai đoạn
 * thêm trang mới (ví dụ supplier/orders.php ở Giai đoạn 8) thì link tự xuất hiện, không có
 * link chết tới chức năng chưa làm.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

/** Các khối nội dung trang chủ đang bật của một mục (banner, benefit, process_step, contact, about). */
function site_contents(string $section): array
{
    static $cache = [];
    if (!isset($cache[$section])) {
        $cache[$section] = db_all(
            db(),
            'SELECT id, title, content, image, icon, link_url, link_text FROM site_contents
             WHERE section = ? AND is_active = 1 ORDER BY sort_order, id',
            [$section]
        );
    }
    return $cache[$section];
}

/** Tên lớp icon Bootstrap Icons an toàn (chỉ chữ thường, số, gạch ngang). */
function icon_class(?string $icon, string $fallback = 'bi-check2'): string
{
    return ($icon !== null && preg_match('/^bi-[a-z0-9-]+$/', $icon)) ? $icon : $fallback;
}

/** Trang đang mở, tương đối với gốc website, ví dụ admin/index.php */
function current_script(): string
{
    $name = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $base = base_path();
    if ($base !== '' && str_starts_with($name, $base . '/')) {
        $name = substr($name, strlen($base));
    }
    return ltrim($name, '/');
}

/** Menu chính (khách và mọi vai trò): chỉ trả về trang đã có. */
function public_nav(): array
{
    $items = [
        'index.php'    => 'Trang chủ',
        'marketplace/' => 'Nông sản',
        'surplus/'     => 'Chợ dư thừa',
        'seasonal/'    => 'Mùa vụ',
        'suppliers/'   => 'Nhà cung cấp',
    ];
    return array_filter($items, 'app_page_exists', ARRAY_FILTER_USE_KEY);
}

/** Menu phụ theo vai trò. Supplier chưa được duyệt chỉ có trang hồ sơ (UC-C02). */
function role_nav(array $user): array
{
    switch ($user['role']) {
        case ROLE_ADMIN:
            $items = [
                'admin/index.php'      => 'Tổng quan',
                'admin/suppliers.php'  => 'Duyệt nhà cung cấp',
                'admin/users.php'      => 'Người dùng',
                'admin/categories.php' => 'Danh mục',
                'admin/products.php'   => 'Nông sản',
                'admin/orders.php'     => 'Đơn hàng',
                'admin/payments.php'   => 'Thanh toán',
                'admin/rfqs.php'       => 'RFQ',
                'admin/reviews.php'    => 'Đánh giá',
                'admin/contents.php'   => 'Nội dung trang chủ',
                'admin/logs.php'       => 'Nhật ký',
            ];
            break;
        case ROLE_SUPPLIER:
            $items = ($user['approval_status'] ?? '') === 'approved'
                ? [
                    'supplier/index.php'      => 'Tổng quan',
                    'supplier/products.php'   => 'Nông sản',
                    'supplier/surplus.php'    => 'Dư thừa',
                    'supplier/seasonal.php'   => 'Mùa vụ',
                    'supplier/rfqs.php'       => 'RFQ được mời',
                    'supplier/quotations.php' => 'Báo giá',
                    'supplier/orders.php'     => 'Đơn hàng',
                    'supplier/reviews.php'    => 'Đánh giá',
                    'account/messages.php'    => 'Tin nhắn',
                    'supplier/profile.php'    => 'Hồ sơ nhà cung cấp',
                ]
                : ['supplier/profile.php' => 'Hồ sơ nhà cung cấp'];
            break;
        default:
            $items = [
                'buyer/index.php'      => 'Tổng quan',
                'buyer/cart.php'       => 'Giỏ hàng',
                'buyer/orders.php'     => 'Đơn hàng',
                'buyer/rfqs.php'       => 'Yêu cầu báo giá',
                'buyer/quotations.php' => 'Báo giá nhận được',
                'buyer/favorites.php'  => 'Yêu thích',
                'buyer/reviews.php'    => 'Đánh giá',
                'account/messages.php' => 'Tin nhắn',
                'buyer/addresses.php'  => 'Sổ địa chỉ',
                'buyer/profile.php'    => 'Hồ sơ doanh nghiệp',
            ];
    }
    $items['account/profile.php'] = 'Tài khoản';
    return array_filter($items, 'app_page_exists', ARRAY_FILTER_USE_KEY);
}

/** Ảnh đại diện: ảnh đã tải lên, không có thì chữ cái đầu của tên. */
function avatar_html(array $user, string $extraClass = ''): string
{
    $src = file_url($user['avatar'] ?? null);
    $class = trim('avatar ' . $extraClass);
    if ($src !== null && is_file(APP_ROOT . '/' . $user['avatar'])) {
        return '<img class="' . e($class) . '" src="' . e($src) . '" alt="">';
    }
    return '<span class="' . e($class) . ' avatar-initials" aria-hidden="true">' . e(initials((string)$user['full_name'])) . '</span>';
}
