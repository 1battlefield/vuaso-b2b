<?php
/**
 * File: admin/contents.php
 * UC-A13 Quản lý nội dung trang chủ: banner, lợi ích, quy trình, liên hệ và giới thiệu ở chân trang (bảng site_contents).
 * Ảnh qua upload_image() (vẽ lại bằng GD, xóa EXIF); mọi chữ in ra bằng e(); đường dẫn nút chỉ nhận đường dẫn nội bộ.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_ADMIN);
$pdo = db();
$uid = (int)$me['id'];

$section = array_key_exists(query('section'), ADMIN_CONTENT_SECTIONS) ? query('section') : 'banner';
$editId = (int)query('edit');
$edit = null;
if ($editId > 0) {
    $edit = db_row($pdo, 'SELECT * FROM site_contents WHERE id = ?', [$editId]);
    if ($edit === null) {
        abort(404, 'Không tìm thấy khối nội dung.');
    }
    $section = $edit['section'];
}
$errors = [];
$form = $edit ?? ['section' => $section, 'title' => '', 'content' => '', 'icon' => '', 'link_url' => '', 'link_text' => '', 'sort_order' => '0', 'is_active' => 1, 'image' => null];

if (is_post()) {
    csrf_verify();
    $action = input('action');
    $id = (int)input('id');
    if ($action === 'delete') {
        try {
            admin_content_delete($pdo, $uid, $id);
            flash('success', 'Đã xóa khối nội dung.');
        } catch (BizError $e) {
            flash('danger', $e->getMessage());
        }
        redirect('admin/contents.php', ['section' => $section]);
    }
    $form = array_merge($form, array_intersect_key($_POST, array_flip(['section', 'title', 'content', 'icon', 'link_url', 'link_text', 'sort_order'])));
    $form['is_active'] = input('is_active') === '1' ? 1 : 0;
    $new = null;
    try {
        if (($file = uploaded_file('image')) !== null) {
            $new = upload_image($file, 'contents', ['max_dim' => 1600]);
        }
        $saved = admin_content_save($pdo, $uid, $id > 0 ? $id : null, $_POST + ['is_active' => ''], $new, input('remove_image') === '1');
        flash('success', $id > 0 ? 'Đã lưu nội dung.' : 'Đã thêm nội dung.');
        redirect('admin/contents.php', ['section' => (string)$form['section']]);
    } catch (BizError $e) {
        upload_delete($new);   // ảnh mới chưa được dùng
        $errors['form'] = $e->getMessage();
    } catch (Throwable $e) {
        upload_delete($new);
        throw $e;
    }
}

$rows = db_all($pdo, 'SELECT c.*, u.full_name AS editor FROM site_contents c LEFT JOIN users u ON u.id = c.updated_by WHERE c.section = ? ORDER BY c.sort_order, c.id', [$section]);
$imgUrl = file_url($form['image'] ?? null);

$page_title = 'Nội dung trang chủ';
$page_layout = 'app';
$page_scripts = ['js/order.js'];
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Nội dung trang chủ</h1>
    <p>Banner đầu tiên là phần giới thiệu đầu trang (ảnh tải lên hiện bên cạnh), banner thứ hai là khối chợ dư thừa. Khối bị ẩn không hiện ở trang chủ.</p>
  </div>
  <ul class="nav nav-tabs mb-3 flex-nowrap overflow-auto">
    <?php foreach (ADMIN_CONTENT_SECTIONS as $k => $label): ?>
      <li class="nav-item"><a class="nav-link text-nowrap<?= $k === $section ? ' active' : '' ?>" href="<?= e(url('admin/contents.php', ['section' => $k])) ?>"><?= e($label) ?></a></li>
    <?php endforeach; ?>
  </ul>
  <div class="row g-4">
    <div class="col-lg-7">
      <?php if ($rows === []): ?><?= render_empty('Chưa có nội dung', 'Thêm khối đầu tiên ở biểu mẫu bên cạnh.') ?><?php endif; ?>
      <?php foreach ($rows as $r): $u = file_url($r['image']); ?>
        <article class="panel mb-3">
          <div class="d-flex gap-3">
            <?php if ($u !== null): ?><img class="content-thumb" src="<?= e($u) ?>" alt="" width="96" height="64"><?php endif; ?>
            <div class="flex-grow-1 text-break">
              <h2 class="h6 mb-1"><?php if ($r['icon']): ?><i class="bi <?= e(icon_class($r['icon'])) ?> me-1" aria-hidden="true"></i><?php endif; ?><?= e($r['title']) ?>
                <?= (int)$r['is_active'] === 1 ? '' : '<span class="badge text-bg-secondary">Đang ẩn</span>' ?></h2>
              <?php if ($r['content']): ?><p class="small mb-1"><?= nl2br(e($r['content'])) ?></p><?php endif; ?>
              <div class="small text-body-secondary">Thứ tự <?= (int)$r['sort_order'] ?><?= $r['link_url'] ? ' · nút "' . e($r['link_text'] ?? 'Xem thêm') . '" → ' . e($r['link_url']) : '' ?>
                <?= $r['editor'] ? ' · sửa bởi ' . e($r['editor']) : '' ?> · <?= e(date_vn($r['updated_at'], true)) ?></div>
              <div class="mt-2 d-flex gap-2">
                <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('admin/contents.php', ['edit' => (int)$r['id']])) ?>">Sửa</a>
                <form method="post" data-confirm="Xóa khối &quot;<?= e($r['title']) ?>&quot;?"><?= csrf_field() ?><input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-danger" type="submit" data-once>Xóa</button></form>
              </div>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <div class="col-lg-5">
      <section class="panel" aria-labelledby="fTitle">
        <h2 class="panel-title" id="fTitle"><?= $edit !== null ? 'Sửa khối nội dung' : 'Thêm khối nội dung' ?></h2>
        <?php if (isset($errors['form'])): ?><div class="alert alert-danger" role="alert"><?= e($errors['form']) ?></div><?php endif; ?>
        <form method="post" enctype="multipart/form-data" novalidate><?= csrf_field() ?>
          <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= $edit !== null ? (int)$edit['id'] : 0 ?>">
          <div class="mb-2"><label class="form-label" for="section">Mục</label>
            <select class="form-select" id="section" name="section">
              <?php foreach (ADMIN_CONTENT_SECTIONS as $k => $label): ?><option value="<?= e($k) ?>"<?= $k === $form['section'] ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select></div>
          <div class="mb-2"><label class="form-label" for="title">Tiêu đề (với Liên hệ: nhãn, ví dụ Hotline)</label>
            <input class="form-control" id="title" name="title" value="<?= e((string)$form['title']) ?>" maxlength="200" required></div>
          <div class="mb-2"><label class="form-label" for="content">Nội dung (với Liên hệ: giá trị)</label>
            <textarea class="form-control" id="content" name="content" rows="3" maxlength="2000"><?= e((string)$form['content']) ?></textarea></div>
          <div class="row g-2 mb-2">
            <div class="col-sm-6"><label class="form-label" for="icon">Biểu tượng</label>
              <input class="form-control" id="icon" name="icon" value="<?= e((string)$form['icon']) ?>" maxlength="44" placeholder="bi-truck"></div>
            <div class="col-sm-6"><label class="form-label" for="sort_order">Thứ tự</label>
              <input class="form-control" id="sort_order" name="sort_order" value="<?= e((string)$form['sort_order']) ?>" inputmode="numeric" maxlength="3"></div>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-sm-6"><label class="form-label" for="link_url">Đường dẫn nút (nội bộ)</label>
              <input class="form-control" id="link_url" name="link_url" value="<?= e((string)$form['link_url']) ?>" maxlength="255" placeholder="surplus/"></div>
            <div class="col-sm-6"><label class="form-label" for="link_text">Chữ trên nút</label>
              <input class="form-control" id="link_text" name="link_text" value="<?= e((string)$form['link_text']) ?>" maxlength="100"></div>
          </div>
          <div class="mb-2"><label class="form-label" for="image">Ảnh (JPG, PNG, WebP)</label>
            <input class="form-control" type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp">
            <?php if ($imgUrl !== null): ?>
              <div class="d-flex align-items-center gap-2 mt-2"><img class="content-thumb" src="<?= e($imgUrl) ?>" alt="Ảnh hiện tại" width="96" height="64">
                <div class="form-check"><input class="form-check-input" type="checkbox" id="remove_image" name="remove_image" value="1">
                  <label class="form-check-label" for="remove_image">Bỏ ảnh</label></div></div>
            <?php endif; ?></div>
          <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1"<?= (int)$form['is_active'] === 1 ? ' checked' : '' ?>>
            <label class="form-check-label" for="is_active">Hiện trên trang chủ</label></div>
          <button class="btn btn-primary" type="submit" data-once><?= $edit !== null ? 'Lưu' : 'Thêm' ?></button>
          <?php if ($edit !== null): ?><a class="btn btn-link" href="<?= e(url('admin/contents.php', ['section' => $section])) ?>">Thêm mới</a><?php endif; ?>
        </form>
      </section>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
