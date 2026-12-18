<?php
/**
 * File: includes/admin.php
 *
 * Giai đoạn 9 – nghiệp vụ của Admin (UC-A02 đến UC-A10, UC-A13, UC-A15). Mọi hàm ghi tự kiểm tra người thao tác là Admin
 * đang hoạt động (admin_ctx(), vai trò đọc từ database theo user id của phiên), khóa dòng FOR UPDATE trước khi đọc rồi ghi,
 * ghi nhật ký activity_logs và gửi thông báo theo mục 8.8. Lý do bắt buộc ở các thao tác tài liệu yêu cầu (khóa tài khoản,
 * từ chối hồ sơ, ẩn nội dung, đóng RFQ, hủy đơn); để thống nhất, mở khóa và hiện lại cũng phải ghi lý do.
 * Hủy đơn và đối soát chuyển khoản dùng lại order_cancel() / payment_transfer_verify() của Giai đoạn 8 với vai trò admin.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

const ADMIN_PER_PAGE = 20;
const ADMIN_LOG_PER_PAGE = 30;
const ADMIN_CONTENT_SECTIONS = [
    'banner'       => 'Banner trang chủ',
    'benefit'      => 'Lợi ích',
    'process_step' => 'Quy trình hoạt động',
    'contact'      => 'Liên hệ (chân trang)',
    'about'        => 'Giới thiệu (chân trang)',
];

/** Admin đang hoạt động; khác thì BizError (hàm ghi không tin vai trò trong phiên cũ). */
function admin_ctx(PDO $pdo, int $userId): array
{
    $u = db_row($pdo, "SELECT u.* FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.code = 'admin' AND u.status = 'active'", [$userId]);
    if ($u === null) {
        throw new BizError('Chỉ quản trị viên đang hoạt động mới làm được thao tác này.');
    }
    return $u;
}

/** Lý do: bắt buộc, gọn khoảng trắng, tối đa 255 ký tự. */
function admin_reason(string $raw, string $what = 'lý do'): string
{
    $r = clean_text($raw);
    if ($r === '') {
        throw new BizError("Hãy nhập $what.");
    }
    if (mb_strlen($r, 'UTF-8') > 255) {
        throw new BizError(ucfirst($what) . ' tối đa 255 ký tự.');
    }
    return $r;
}

// ===================================================================== UC-A02 tài khoản

/**
 * Khóa / mở khóa tài khoản kèm lý do. Không tự khóa mình, không khóa Admin đang hoạt động cuối cùng.
 * Khóa thì phiên của người đó bị hủy ở request kế tiếp (auth_user() đọc lại trạng thái, BR03); Supplier bị khóa thì nông sản
 * tự ẩn khỏi Marketplace (catalog_visible_sql), đơn chờ của họ hiện ở admin/orders.php?status=stuck để Admin xử lý.
 */
function admin_user_set_status(PDO $pdo, int $adminId, int $targetId, string $action, string $reasonRaw): void
{
    if (!in_array($action, ['lock', 'unlock'], true)) {
        throw new BizError('Thao tác không hợp lệ.');
    }
    $reason = admin_reason($reasonRaw, $action === 'lock' ? 'lý do khóa' : 'lý do mở khóa');
    tx($pdo, function () use ($pdo, $adminId, $targetId, $action, $reason): void {
        admin_ctx($pdo, $adminId);
        // Mục tiêu là Admin: khóa các dòng Admin theo id tăng dần TRƯỚC dòng mục tiêu. Hai Admin khóa nhau cùng lúc thì người sau
        // chờ rồi thấy đúng số Admin còn hoạt động (không deadlock vì cùng thứ tự khóa)
        $isAdmin = db_one($pdo, 'SELECT r.code FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$targetId]) === ROLE_ADMIN;
        $admins = $isAdmin ? db_all($pdo, "SELECT u.id, u.status FROM users u WHERE u.role_id = (SELECT id FROM roles WHERE code = 'admin') ORDER BY u.id FOR UPDATE") : [];
        $u = db_row($pdo, 'SELECT * FROM users WHERE id = ? FOR UPDATE', [$targetId]);   // không JOIN roles: khóa X dòng vai trò dùng chung
        if ($u === null) {
            throw new BizError('Không tìm thấy tài khoản.');
        }
        $u['role'] = (string)db_one($pdo, 'SELECT code FROM roles WHERE id = ?', [(int)$u['role_id']]);
        if ($action === 'lock') {
            if ($targetId === $adminId) {
                throw new BizError('Không tự khóa tài khoản của chính mình.');
            }
            if ($u['status'] === 'locked') {
                throw new BizError('Tài khoản đã bị khóa.');
            }
            if ($u['role'] === ROLE_ADMIN) {
                if (count(array_filter($admins, static fn(array $a): bool => $a['status'] === 'active')) <= 1) {
                    throw new BizError('Không khóa được quản trị viên đang hoạt động cuối cùng.');
                }
            }
            db_exec($pdo, "UPDATE users SET status = 'locked', lock_reason = ? WHERE id = ?", [$reason, $targetId]);
            activity_log($pdo, $adminId, 'user.lock', 'user', $targetId, "Khóa {$u['email']}: $reason");
        } else {
            if ($u['status'] !== 'locked') {
                throw new BizError('Tài khoản đang hoạt động.');
            }
            db_exec($pdo, "UPDATE users SET status = 'active', lock_reason = NULL, failed_login_count = 0, login_locked_until = NULL WHERE id = ?", [$targetId]);
            activity_log($pdo, $adminId, 'user.unlock', 'user', $targetId, "Mở khóa {$u['email']}: $reason");
            notify($pdo, $targetId, 'account_unlocked', 'Tài khoản đã được mở khóa', $reason, 'account/profile.php');
        }
    });
}

/** Danh sách tài khoản: lọc vai trò, trạng thái, tìm theo email/họ tên/tên doanh nghiệp. */
function admin_users(PDO $pdo, string $role, string $status, string $q, int $page): array
{
    $where = ['1 = 1'];
    $params = [];
    if (isset(ROLE_LABELS[$role])) {
        $where[] = 'r.code = ?';
        $params[] = $role;
    }
    if (isset(USER_STATUS_LABELS[$status])) {
        $where[] = 'u.status = ?';
        $params[] = $status;
    }
    if ($q !== '') {
        $where[] = "(u.email LIKE ? ESCAPE '!' OR u.full_name LIKE ? ESCAPE '!' OR b.business_name LIKE ? ESCAPE '!' OR s.business_name LIKE ? ESCAPE '!')";
        $like = '%' . like_escape($q) . '%';
        array_push($params, $like, $like, $like, $like);
    }
    $from = 'FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN buyers b ON b.user_id = u.id LEFT JOIN suppliers s ON s.user_id = u.id
             WHERE ' . implode(' AND ', $where);
    $total = (int)db_one($pdo, "SELECT COUNT(*) $from", $params);
    $pages = max(1, (int)ceil($total / ADMIN_PER_PAGE));
    $page = min(max(1, $page), $pages);
    $rows = db_all($pdo, "SELECT u.id, u.email, u.full_name, u.status, u.lock_reason, u.last_login_at, u.created_at, r.code AS role,
                                 b.id AS buyer_id, b.business_name AS buyer_name, s.id AS supplier_id, s.business_name AS supplier_name, s.approval_status
                          $from ORDER BY u.id DESC LIMIT " . ADMIN_PER_PAGE . ' OFFSET ' . (($page - 1) * ADMIN_PER_PAGE), $params);
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
}

// ===================================================================== UC-A03 nhà cung cấp

/** Số hồ sơ chờ duyệt, hiện trên menu Admin (UC-A03) */
function admin_pending_count(): int
{
    return (int)db_one(db(), "SELECT COUNT(*) FROM suppliers WHERE approval_status = 'pending'");
}

/** Duyệt / từ chối hồ sơ đang chờ duyệt (mục 6.10, 7.5); từ chối bắt buộc lý do. */
function admin_supplier_review(PDO $pdo, int $adminId, int $supplierId, string $action, string $reasonRaw): void
{
    if (!in_array($action, ['approve', 'reject'], true)) {
        throw new BizError('Thao tác không hợp lệ.');
    }
    $reason = $action === 'reject' ? admin_reason($reasonRaw, 'lý do từ chối') : clean_text($reasonRaw);
    tx($pdo, function () use ($pdo, $adminId, $supplierId, $action, $reason): void {
        admin_ctx($pdo, $adminId);
        $s = db_row($pdo, 'SELECT * FROM suppliers WHERE id = ? FOR UPDATE', [$supplierId]);
        if ($s === null) {
            throw new BizError('Không tìm thấy nhà cung cấp.');
        }
        if ($s['approval_status'] !== 'pending') {
            throw new BizError('Hồ sơ không ở trạng thái chờ duyệt (' . label_text(APPROVAL_LABELS, $s['approval_status']) . ').');
        }
        if ($action === 'approve') {
            db_exec($pdo, "UPDATE suppliers SET approval_status = 'approved', rejection_reason = NULL, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?", [$adminId, $supplierId]);
            activity_log($pdo, $adminId, 'supplier.approve', 'supplier', $supplierId, "Duyệt {$s['business_name']}" . ($reason !== '' ? ": $reason" : ''));
            notify($pdo, (int)$s['user_id'], 'supplier_approved', 'Hồ sơ nhà cung cấp đã được duyệt',
                'Bạn đã có thể đăng bán nông sản, báo giá và nhận đơn.', 'supplier/index.php');
        } else {
            db_exec($pdo, "UPDATE suppliers SET approval_status = 'rejected', rejection_reason = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?", [$reason, $adminId, $supplierId]);
            activity_log($pdo, $adminId, 'supplier.reject', 'supplier', $supplierId, "Từ chối {$s['business_name']}: $reason");
            notify($pdo, (int)$s['user_id'], 'supplier_rejected', 'Hồ sơ nhà cung cấp bị từ chối', $reason, 'supplier/profile.php');
        }
    });
}

function admin_suppliers(PDO $pdo, string $status, string $q, int $page): array
{
    $where = ['1 = 1'];
    $params = [];
    if (isset(APPROVAL_LABELS[$status])) {
        $where[] = 's.approval_status = ?';
        $params[] = $status;
    }
    if ($q !== '') {
        $where[] = "(s.business_name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!' OR s.tax_code LIKE ? ESCAPE '!')";
        $like = '%' . like_escape($q) . '%';
        array_push($params, $like, $like, $like);
    }
    $from = 'FROM suppliers s JOIN users u ON u.id = s.user_id JOIN provinces p ON p.id = s.province_id WHERE ' . implode(' AND ', $where);
    $total = (int)db_one($pdo, "SELECT COUNT(*) $from", $params);
    $pages = max(1, (int)ceil($total / ADMIN_PER_PAGE));
    $page = min(max(1, $page), $pages);
    // Chờ duyệt: hồ sơ gửi trước xếp trước; còn lại mới nhất trước
    $order = $status === 'pending' ? 's.updated_at, s.id' : 's.id DESC';
    $rows = db_all($pdo, "SELECT s.id, s.business_name, s.supplier_type, s.approval_status, s.rating_avg, s.rating_count, s.created_at, s.updated_at,
                                 u.email, u.status AS user_status, p.name AS province,
                                 (SELECT COUNT(*) FROM activity_logs l WHERE l.action = 'supplier.update_bank' AND l.entity_type = 'supplier' AND l.entity_id = s.id) AS bank_changes
                          $from ORDER BY $order LIMIT " . ADMIN_PER_PAGE . ' OFFSET ' . (($page - 1) * ADMIN_PER_PAGE), $params);
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
}

/** Nhật ký đổi tài khoản ngân hàng của nhà cung cấp (Giai đoạn 5 ghi action supplier.update_bank, chỉ 4 số cuối) */
function admin_bank_changes(PDO $pdo, ?int $supplierId = null, int $limit = 20): array
{
    return db_all($pdo, "SELECT l.*, s.business_name, s.id AS supplier_id FROM activity_logs l JOIN suppliers s ON s.id = l.entity_id
                         WHERE l.action = 'supplier.update_bank' AND l.entity_type = 'supplier'" . ($supplierId !== null ? ' AND s.id = ' . $supplierId : '')
        . ' ORDER BY l.id DESC LIMIT ' . max(1, $limit));
}

// ===================================================================== UC-A05 danh mục hai cấp

/** Thêm / sửa danh mục. Cấp 2 chỉ nhận cha là danh mục cấp 1; danh mục đang có danh mục con không chuyển xuống cấp 2. */
function admin_category_save(PDO $pdo, int $adminId, ?int $id, array $in): int
{
    $name = clean_text((string)($in['name'] ?? ''));
    $desc = clean_text((string)($in['description'] ?? ''));
    $icon = trim((string)($in['icon'] ?? ''));
    $parent = (int)($in['parent_id'] ?? 0) ?: null;
    $sort = (string)($in['sort_order'] ?? '0');
    if ($name === '' || mb_strlen($name, 'UTF-8') > 100) {
        throw new BizError('Tên danh mục từ 1 đến 100 ký tự.');
    }
    if (mb_strlen($desc, 'UTF-8') > 500) {
        throw new BizError('Mô tả tối đa 500 ký tự.');
    }
    if ($icon !== '' && !preg_match('/^bi-[a-z0-9-]{1,40}$/', $icon)) {
        throw new BizError('Biểu tượng là tên Bootstrap Icons dạng bi-ten-bieu-tuong.');
    }
    if (!preg_match('/^\d{1,3}$/', $sort)) {
        throw new BizError('Thứ tự là số nguyên từ 0 đến 999.');
    }
    return tx($pdo, function () use ($pdo, $adminId, $id, $name, $desc, $icon, $parent, $sort): int {
        admin_ctx($pdo, $adminId);
        if ($parent !== null) {
            $p = db_row($pdo, 'SELECT id, parent_id FROM categories WHERE id = ? FOR UPDATE', [$parent]);
            if ($p === null || $p['parent_id'] !== null) {
                throw new BizError('Danh mục cha phải là danh mục cấp 1 (chỉ có hai cấp).');
            }
        }
        if ($id !== null) {
            $c = db_row($pdo, 'SELECT * FROM categories WHERE id = ? FOR UPDATE', [$id]);
            if ($c === null) {
                throw new BizError('Không tìm thấy danh mục.');
            }
            if ($parent === $id) {
                throw new BizError('Danh mục không làm cha của chính nó.');
            }
            if ($parent !== null && (int)db_one($pdo, 'SELECT COUNT(*) FROM categories WHERE parent_id = ?', [$id]) > 0) {
                throw new BizError('Danh mục đang có danh mục con nên phải ở cấp 1.');
            }
            db_exec($pdo, 'UPDATE categories SET parent_id = ?, name = ?, description = ?, icon = ?, sort_order = ? WHERE id = ?',
                [$parent, $name, $desc !== '' ? $desc : null, $icon !== '' ? $icon : null, (int)$sort, $id]);
            activity_log($pdo, $adminId, 'category.update', 'category', $id, "Sửa danh mục $name");
            return $id;
        }
        $base = slugify($name, 100) ?: 'danh-muc';
        $slug = $base;
        for ($i = 2; db_one($pdo, 'SELECT id FROM categories WHERE slug = ?', [$slug]) !== false; $i++) {
            $slug = "$base-$i";
        }
        $newId = db_insert($pdo, 'INSERT INTO categories (parent_id, name, slug, description, icon, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)',
            [$parent, $name, $slug, $desc !== '' ? $desc : null, $icon !== '' ? $icon : null, (int)$sort]);
        activity_log($pdo, $adminId, 'category.create', 'category', $newId, "Thêm danh mục $name");
        return $newId;
    });
}

/** Ẩn / hiện danh mục. Nông sản đang dùng danh mục bị ẩn vẫn sửa được (Giai đoạn 5), chỉ chặn chọn mới. */
function admin_category_toggle(PDO $pdo, int $adminId, int $id, bool $active): void
{
    tx($pdo, function () use ($pdo, $adminId, $id, $active): void {
        admin_ctx($pdo, $adminId);
        $c = db_row($pdo, 'SELECT * FROM categories WHERE id = ? FOR UPDATE', [$id]);
        if ($c === null) {
            throw new BizError('Không tìm thấy danh mục.');
        }
        db_exec($pdo, 'UPDATE categories SET is_active = ? WHERE id = ?', [$active ? 1 : 0, $id]);
        activity_log($pdo, $adminId, $active ? 'category.show' : 'category.hide', 'category', $id, ($active ? 'Hiện' : 'Ẩn') . " danh mục {$c['name']}");
    });
}

/** Số chỗ đang dùng danh mục: nông sản, mùa vụ, danh mục con, dòng RFQ, dòng đơn (khóa ngoại RESTRICT) */
function admin_category_usage(PDO $pdo, int $id): array
{
    return [
        'products' => (int)db_one($pdo, 'SELECT COUNT(*) FROM products WHERE category_id = ?', [$id]),
        'seasonal' => (int)db_one($pdo, 'SELECT COUNT(*) FROM seasonal_supplies WHERE category_id = ?', [$id]),
        'children' => (int)db_one($pdo, 'SELECT COUNT(*) FROM categories WHERE parent_id = ?', [$id]),
        'rfq'      => (int)db_one($pdo, 'SELECT COUNT(*) FROM rfq_items WHERE category_id = ?', [$id]),
        'orders'   => (int)db_one($pdo, 'SELECT COUNT(*) FROM order_details WHERE category_id = ?', [$id]),
    ];
}

/** Xóa danh mục chưa từng được dùng; đang có nông sản (hay dữ liệu khác) thì chỉ ẩn được. Khóa dòng trước khi đếm:
 *  Supplier thêm nông sản cùng lúc phải chờ (khóa ngoại lấy khóa S trên dòng danh mục). */
function admin_category_delete(PDO $pdo, int $adminId, int $id): void
{
    tx($pdo, function () use ($pdo, $adminId, $id): void {
        admin_ctx($pdo, $adminId);
        $c = db_row($pdo, 'SELECT * FROM categories WHERE id = ? FOR UPDATE', [$id]);
        if ($c === null) {
            throw new BizError('Không tìm thấy danh mục.');
        }
        $u = admin_category_usage($pdo, $id);
        if (array_sum($u) > 0) {
            throw new BizError("Danh mục {$c['name']} đang được dùng ({$u['products']} nông sản, {$u['seasonal']} mùa vụ, {$u['children']} danh mục con, "
                . "{$u['rfq']} dòng RFQ, {$u['orders']} dòng đơn) nên không xóa được, chỉ ẩn được (UC-A05).");
        }
        db_exec($pdo, 'DELETE FROM categories WHERE id = ?', [$id]);
        activity_log($pdo, $adminId, 'category.delete', 'category', $id, "Xóa danh mục {$c['name']}");
    });
}

// ===================================================================== UC-A06, UC-A07 ẩn / hiện nội dung của Supplier

/**
 * Ẩn hoặc hiện lại nông sản, đợt dư thừa, nguồn cung mùa vụ kèm lý do; thông báo Supplier. Nông sản bị ẩn: Supplier không xác nhận
 * được đơn chờ (chỉ từ chối), báo giá không chốt được (Giai đoạn 7, 8); đợt bị ẩn giữ riêng số dư (stock_position).
 */
function admin_set_hidden(PDO $pdo, int $adminId, string $type, int $id, bool $hide, string $reasonRaw): void
{
    $map = [
        'product'  => ['products', 'product', 'nông sản', 'supplier/products.php'],
        'surplus'  => ['surplus_products', 'surplus', 'đợt dư thừa', 'supplier/surplus.php'],
        'seasonal' => ['seasonal_supplies', 'seasonal', 'nguồn cung mùa vụ', 'supplier/seasonal.php'],
    ];
    if (!isset($map[$type])) {
        throw new BizError('Thao tác không hợp lệ.');
    }
    [$table, $entity, $label, $link] = $map[$type];
    $reason = admin_reason($reasonRaw, $hide ? 'lý do ẩn' : 'lý do hiện lại');
    tx($pdo, function () use ($pdo, $adminId, $type, $id, $hide, $reason, $table, $entity, $label, $link): void {
        admin_ctx($pdo, $adminId);
        if ($type === 'surplus') {   // thứ tự khóa chung: nông sản trước, đợt sau
            $pid = db_one($pdo, 'SELECT product_id FROM surplus_products WHERE id = ?', [$id]);
            if ($pid !== false) {
                db_one($pdo, 'SELECT id FROM products WHERE id = ? FOR UPDATE', [(int)$pid]);
            }
        }
        // Chỉ khóa dòng chính (không JOIN suppliers ... FOR UPDATE: khóa X dòng nhà cung cấp, deadlock với đặt hàng)
        $row = db_row($pdo, "SELECT * FROM $table WHERE id = ? FOR UPDATE", [$id]);
        if ($row === null) {
            throw new BizError("Không tìm thấy $label.");
        }
        [$row['title'], $row['owner']] = array_values(db_row($pdo, match ($type) {
            'product'  => 'SELECT p.name, s.user_id FROM products p JOIN suppliers s ON s.id = p.supplier_id WHERE p.id = ?',
            'surplus'  => 'SELECT p.name, s.user_id FROM surplus_products t JOIN products p ON p.id = t.product_id JOIN suppliers s ON s.id = p.supplier_id WHERE t.id = ?',
            default    => 'SELECT t.product_name, s.user_id FROM seasonal_supplies t JOIN suppliers s ON s.id = t.supplier_id WHERE t.id = ?',
        }, [$id]));
        if ((int)$row['is_hidden'] === ($hide ? 1 : 0)) {
            throw new BizError(ucfirst($label) . ($hide ? ' đang bị ẩn.' : ' đang hiển thị.'));
        }
        db_exec($pdo, "UPDATE $table SET is_hidden = ?, hidden_reason = ? WHERE id = ?", [$hide ? 1 : 0, $hide ? $reason : null, $id]);
        activity_log($pdo, $adminId, "$entity." . ($hide ? 'hide' : 'unhide'), $entity, $id, ($hide ? 'Ẩn ' : 'Hiện lại ') . "$label {$row['title']}: $reason");
        notify($pdo, (int)$row['owner'], $hide ? 'content_hidden' : 'content_unhidden',
            ($hide ? 'Quản trị viên đã ẩn ' : 'Quản trị viên đã hiện lại ') . "$label {$row['title']}", $reason, $link);
    });
}

// ===================================================================== UC-A08 RFQ

/** Admin đóng RFQ vi phạm (đang mở) kèm lý do; báo giá còn mở chuyển "Không được chọn" (BR21); thông báo Buyer. */
function admin_rfq_close(PDO $pdo, int $adminId, int $rfqId, string $reasonRaw): void
{
    $reason = admin_reason($reasonRaw, 'lý do đóng');
    tx($pdo, function () use ($pdo, $adminId, $rfqId, $reason): void {
        admin_ctx($pdo, $adminId);
        $r = rfq_lock($pdo, $rfqId);
        rfq_assert_open($r);
        db_exec($pdo, "UPDATE rfqs SET status = 'closed', closed_by = ?, closed_at = NOW(), closed_reason = ? WHERE id = ?", [$adminId, $reason, $rfqId]);
        rfq_close_open_quotes($pdo, $r, "đã bị quản trị viên đóng ($reason)");
        notify($pdo, (int)db_one($pdo, 'SELECT user_id FROM buyers WHERE id = ?', [(int)$r['buyer_id']]), 'rfq_closed',
            "RFQ {$r['code']} đã bị quản trị viên đóng", $reason, "buyer/rfqs.php?id=$rfqId");
        activity_log($pdo, $adminId, 'rfq.admin_close', 'rfq', $rfqId, "Đóng {$r['code']}: $reason");
    });
}

function admin_rfqs(PDO $pdo, string $status, string $q, int $page): array
{
    $where = ['1 = 1'];
    $params = [];
    if (isset(RFQ_STATUS_LABELS[$status])) {
        $where[] = 'r.status = ?';
        $params[] = $status;
    }
    if ($q !== '') {
        $where[] = "(r.code LIKE ? ESCAPE '!' OR r.title LIKE ? ESCAPE '!' OR b.business_name LIKE ? ESCAPE '!')";
        $like = '%' . like_escape($q) . '%';
        array_push($params, $like, $like, $like);
    }
    $from = 'FROM rfqs r JOIN buyers b ON b.id = r.buyer_id WHERE ' . implode(' AND ', $where);
    $total = (int)db_one($pdo, "SELECT COUNT(*) $from", $params);
    $pages = max(1, (int)ceil($total / ADMIN_PER_PAGE));
    $page = min(max(1, $page), $pages);
    $rows = db_all($pdo, "SELECT r.id, r.code, r.title, r.status, r.send_mode, r.expires_at, r.created_at, b.business_name AS buyer_name,
                                 (SELECT COUNT(*) FROM quotations q WHERE q.rfq_id = r.id) AS quotes
                          $from ORDER BY r.id DESC LIMIT " . ADMIN_PER_PAGE . ' OFFSET ' . (($page - 1) * ADMIN_PER_PAGE), $params);
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
}

// ===================================================================== UC-A09, UC-A10 đơn và thanh toán

/** Đơn chờ xác nhận của Supplier bị khóa hoặc không còn được duyệt: đang giữ chỗ tồn kho, Supplier không xử lý được. */
function admin_stuck_orders(PDO $pdo): array
{
    return db_all($pdo, "SELECT o.*, s.business_name AS supplier_name, b.business_name AS buyer_name, u.status AS supplier_user_status, s.approval_status
                         FROM orders o JOIN suppliers s ON s.id = o.supplier_id JOIN users u ON u.id = s.user_id JOIN buyers b ON b.id = o.buyer_id
                         WHERE o.status = 'pending' AND (u.status <> 'active' OR s.approval_status <> 'approved')
                         ORDER BY o.created_at, o.id");
}

function admin_payments(PDO $pdo, string $status, string $method, int $page): array
{
    $where = ['1 = 1'];
    $params = [];
    if (isset(PAYMENT_STATUS_LABELS[$status])) {
        $where[] = 'p.status = ?';
        $params[] = $status;
    }
    if (isset(order_methods()[$method])) {
        $where[] = 'p.method = ?';
        $params[] = $method;
    }
    $from = 'FROM payments p JOIN orders o ON o.id = p.order_id JOIN buyers b ON b.id = o.buyer_id JOIN suppliers s ON s.id = o.supplier_id
             WHERE ' . implode(' AND ', $where);
    $total = (int)db_one($pdo, "SELECT COUNT(*) $from", $params);
    $pages = max(1, (int)ceil($total / ADMIN_PER_PAGE));
    $page = min(max(1, $page), $pages);
    $rows = db_all($pdo, "SELECT p.*, o.code AS order_code, o.status AS order_status, b.business_name AS buyer_name, s.business_name AS supplier_name
                          $from ORDER BY p.id DESC LIMIT " . ADMIN_PER_PAGE . ' OFFSET ' . (($page - 1) * ADMIN_PER_PAGE), $params);
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
}

// ===================================================================== UC-A13 nội dung trang chủ

/**
 * Thêm / sửa một khối nội dung. Đường dẫn nút chỉ nhận đường dẫn nội bộ tương đối (ví dụ surplus/index.php), không nhận
 * http://, //, javascript:. Ảnh đã tải lên bằng upload_image() (vẽ lại bằng GD); ảnh cũ chỉ xóa sau khi lưu xong.
 */
function admin_content_save(PDO $pdo, int $adminId, ?int $id, array $in, ?string $newImage, bool $removeImage = false): int
{
    $section = (string)($in['section'] ?? '');
    $title = clean_text((string)($in['title'] ?? ''));
    $content = trim(str_replace("\r\n", "\n", (string)($in['content'] ?? '')));
    $icon = trim((string)($in['icon'] ?? ''));
    $linkUrl = trim((string)($in['link_url'] ?? ''));
    $linkText = clean_text((string)($in['link_text'] ?? ''));
    $sort = (string)($in['sort_order'] ?? '0');
    $active = !empty($in['is_active']) ? 1 : 0;
    if (!isset(ADMIN_CONTENT_SECTIONS[$section])) {
        throw new BizError('Chọn mục nội dung.');
    }
    if ($title === '' || mb_strlen($title, 'UTF-8') > 200) {
        throw new BizError('Tiêu đề từ 1 đến 200 ký tự.');
    }
    if (mb_strlen($content, 'UTF-8') > 2000) {
        throw new BizError('Nội dung tối đa 2.000 ký tự.');
    }
    if ($icon !== '' && !preg_match('/^bi-[a-z0-9-]{1,40}$/', $icon)) {
        throw new BizError('Biểu tượng là tên Bootstrap Icons dạng bi-ten-bieu-tuong.');
    }
    if ($linkUrl !== '' && !preg_match('#^[a-z0-9][a-z0-9/_.-]*(\?[a-z0-9=&_.%-]*)?(\#[a-z0-9_-]*)?$#i', $linkUrl)) {
        throw new BizError('Đường dẫn nút là đường dẫn nội bộ, ví dụ surplus/index.php hoặc index.php#quy-trinh.');
    }
    if ($linkUrl !== '' && str_contains($linkUrl, '..')) {
        throw new BizError('Đường dẫn nút không được chứa "..".');
    }
    if (mb_strlen($linkText, 'UTF-8') > 100) {
        throw new BizError('Chữ trên nút tối đa 100 ký tự.');
    }
    if (!preg_match('/^\d{1,3}$/', $sort)) {
        throw new BizError('Thứ tự là số nguyên từ 0 đến 999.');
    }
    $old = null;
    $savedId = tx($pdo, function () use ($pdo, $adminId, $id, $section, $title, $content, $icon, $linkUrl, $linkText, $sort, $active, $newImage, $removeImage, &$old): int {
        $old = null;   // tx() có thể chạy lại
        admin_ctx($pdo, $adminId);
        $vals = [$section, $title, $content !== '' ? $content : null, $icon !== '' ? $icon : null, $linkUrl !== '' ? $linkUrl : null,
                 $linkText !== '' ? $linkText : null, (int)$sort, $active, $adminId];
        if ($id !== null) {
            $row = db_row($pdo, 'SELECT * FROM site_contents WHERE id = ? FOR UPDATE', [$id]);
            if ($row === null) {
                throw new BizError('Không tìm thấy khối nội dung.');
            }
            $image = $row['image'];
            if ($newImage !== null || $removeImage) {
                $old = $row['image'];
                $image = $newImage;
            }
            db_exec($pdo, 'UPDATE site_contents SET section = ?, title = ?, content = ?, icon = ?, link_url = ?, link_text = ?, sort_order = ?, is_active = ?,
                           updated_by = ?, image = ? WHERE id = ?', array_merge($vals, [$image, $id]));
            activity_log($pdo, $adminId, 'content.update', 'site_content', $id, 'Sửa nội dung "' . $title . '"');
            return $id;
        }
        $newId = db_insert($pdo, 'INSERT INTO site_contents (section, title, content, icon, link_url, link_text, sort_order, is_active, updated_by, image)
                                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', array_merge($vals, [$newImage]));
        activity_log($pdo, $adminId, 'content.create', 'site_content', $newId, 'Thêm nội dung "' . $title . '"');
        return $newId;
    });
    if ($old !== null) {
        upload_delete($old);
    }
    return $savedId;
}

function admin_content_delete(PDO $pdo, int $adminId, int $id): void
{
    $img = tx($pdo, function () use ($pdo, $adminId, $id): ?string {
        admin_ctx($pdo, $adminId);
        $row = db_row($pdo, 'SELECT * FROM site_contents WHERE id = ? FOR UPDATE', [$id]);
        if ($row === null) {
            throw new BizError('Không tìm thấy khối nội dung.');
        }
        db_exec($pdo, 'DELETE FROM site_contents WHERE id = ?', [$id]);
        activity_log($pdo, $adminId, 'content.delete', 'site_content', $id, 'Xóa nội dung "' . $row['title'] . '"');
        return $row['image'];
    });
    upload_delete($img);
}

// ===================================================================== UC-A15 nhật ký

/** Nhật ký lọc theo người dùng (email / họ tên), mã hành động, khoảng ngày (Y-m-d), phân trang. */
function admin_logs(PDO $pdo, string $user, string $action, string $from, string $to, int $page): array
{
    $where = ['1 = 1'];
    $params = [];
    if ($user !== '') {
        $where[] = "(u.email LIKE ? ESCAPE '!' OR u.full_name LIKE ? ESCAPE '!')";
        $like = '%' . like_escape($user) . '%';
        array_push($params, $like, $like);
    }
    if ($action !== '' && preg_match('/^[a-z_]+(\.[a-z_]*)?$/', $action)) {
        // "order." lọc cả nhóm, "order.cancel" lọc đúng một hành động
        $where[] = str_ends_with($action, '.') ? "l.action LIKE ? ESCAPE '!'" : 'l.action = ?';
        $params[] = str_ends_with($action, '.') ? like_escape($action) . '%' : $action;
    }
    foreach ([[$from, '>='], [$to, '<']] as [$d, $op]) {
        $dt = DateTime::createFromFormat('!Y-m-d', $d);
        if ($dt !== false && $dt->format('Y-m-d') === $d) {
            $where[] = "l.created_at $op ?";
            $params[] = $op === '<' ? $dt->modify('+1 day')->format('Y-m-d') : $d;
        }
    }
    $sqlFrom = 'FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id WHERE ' . implode(' AND ', $where);
    $total = (int)db_one($pdo, "SELECT COUNT(*) $sqlFrom", $params);
    $pages = max(1, (int)ceil($total / ADMIN_LOG_PER_PAGE));
    $page = min(max(1, $page), $pages);
    $rows = db_all($pdo, "SELECT l.*, u.email, u.full_name $sqlFrom ORDER BY l.id DESC LIMIT " . ADMIN_LOG_PER_PAGE . ' OFFSET ' . (($page - 1) * ADMIN_LOG_PER_PAGE), $params);
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
}
