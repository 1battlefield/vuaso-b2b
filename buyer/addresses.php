<?php
/**
 * File: buyer/addresses.php
 * UC-B02 Sổ địa chỉ nhận hàng: thêm, sửa (?edit=id), xóa, đặt mặc định. Buyer có địa chỉ thì luôn có đúng một
 * địa chỉ mặc định: địa chỉ đầu tiên tự thành mặc định, xóa địa chỉ mặc định thì địa chỉ thêm gần nhất còn lại
 * thành mặc định. Form sửa không đổi mặc định; đổi bằng nút "Đặt mặc định".
 * Mọi thao tác chỉ trên địa chỉ của Buyer trong phiên (BR04, includes/buyer.php). Sổ địa chỉ không khóa với tài
 * khoản demo vì cần cho đặt hàng; import lại seed.sql trước buổi chấm.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_BUYER);
$pdo = db();
$bid = (int)$me['buyer_id'];
$uid = (int)$me['id'];

$editId = (int)query('edit');
$target = null;
if ($editId > 0) {
    $target = db_row($pdo, 'SELECT * FROM buyer_addresses WHERE id = ? AND buyer_id = ?', [$editId, $bid]);
    if ($target === null) {
        abort(404, 'Không tìm thấy địa chỉ của bạn.');
    }
}
$fields = ['label', 'receiver_name', 'receiver_phone', 'province_id', 'address_line'];
$old = array_fill_keys($fields, '');
if ($target !== null) {
    foreach ($fields as $f) {
        $old[$f] = (string)($target[$f] ?? '');
    }
} else {
    // Gợi ý sẵn người nhận và tỉnh theo hồ sơ doanh nghiệp
    $prof = db_row($pdo, 'SELECT contact_name, contact_phone, province_id FROM buyers WHERE id = ?', [$bid]);
    $old = array_merge($old, ['receiver_name' => (string)$prof['contact_name'], 'receiver_phone' => (string)$prof['contact_phone'],
                              'province_id' => (string)$prof['province_id']]);
}
$errors = [];

if (is_post()) {
    csrf_verify();
    $action = input('action');
    try {
        if ($action === 'save') {
            foreach ($fields as $f) {
                $old[$f] = input($f);
            }
            $v = buyer_address_validate($_POST);
            $errors = $v->errors();
            if ($errors === []) {
                buyer_address_save($pdo, $uid, $target ? $editId : null, $v->data(), $target === null && input('make_default') === '1');
                flash('success', $target ? 'Đã lưu địa chỉ.' : 'Đã thêm địa chỉ.');
                redirect('buyer/addresses.php');
            }
        } elseif ($action === 'default') {
            buyer_address_set_default($pdo, $uid, (int)input('id'));
            flash('success', 'Đã đổi địa chỉ mặc định.');
            redirect('buyer/addresses.php');
        } elseif ($action === 'delete') {
            buyer_address_delete($pdo, $uid, (int)input('id'));
            flash('success', 'Đã xóa địa chỉ.');
            redirect('buyer/addresses.php');
        } else {
            throw new BizError('Thao tác không hợp lệ.');
        }
    } catch (BizError $e) {
        if ($action === 'save') {
            $errors['form'] = $e->getMessage();
        } else {
            flash('danger', $e->getMessage());
            redirect('buyer/addresses.php');
        }
    }
}

$addresses = buyer_addresses($pdo, $bid);
$full = count($addresses) >= BUYER_MAX_ADDRESSES;
$provinces = supplier_province_options($pdo);
$page_title  = 'Sổ địa chỉ';
$page_layout = 'app';
require APP_ROOT . '/includes/layout/header.php';
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Sổ địa chỉ nhận hàng</h1>
    <p>Địa chỉ mặc định được chọn sẵn khi đặt hàng và gửi yêu cầu báo giá. Đơn đã đặt giữ nguyên địa chỉ lúc đặt dù bạn sửa hay xóa địa chỉ ở đây.</p>
  </div>

  <div class="row g-4">
    <div class="col-lg-7">
      <section class="panel" aria-labelledby="listTitle">
        <h2 class="panel-title" id="listTitle">Địa chỉ đã lưu (<?= count($addresses) ?>/<?= BUYER_MAX_ADDRESSES ?>)</h2>
        <?php if ($addresses === []): ?>
          <p class="text-body-secondary mb-0">Bạn chưa có địa chỉ nhận hàng nào. Địa chỉ đầu tiên sẽ tự thành địa chỉ mặc định.</p>
        <?php else: ?>
          <ul class="address-list">
            <?php foreach ($addresses as $a): ?>
              <li class="address-card<?= (int)$a['is_default'] === 1 ? ' is-default' : '' ?><?= (int)$a['id'] === $editId ? ' is-editing' : '' ?>">
                <div class="address-card__head">
                  <strong><?= e($a['label'] !== null && $a['label'] !== '' ? $a['label'] : 'Địa chỉ') ?></strong>
                  <?php if ((int)$a['is_default'] === 1): ?><span class="badge text-bg-success">Mặc định</span><?php endif; ?>
                </div>
                <div><?= e($a['receiver_name']) ?> · <?= e($a['receiver_phone']) ?></div>
                <div class="text-body-secondary"><?= e($a['address_line']) ?>, <?= e($a['province_name']) ?></div>
                <div class="address-card__actions">
                  <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('buyer/addresses.php', ['edit' => (int)$a['id']])) ?>">Sửa</a>
                  <?php if ((int)$a['is_default'] !== 1): ?>
                    <form method="post" action="<?= e(url('buyer/addresses.php')) ?>">
                      <?= csrf_field() ?><input type="hidden" name="action" value="default"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                      <button class="btn btn-sm btn-outline-primary" type="submit">Đặt mặc định</button>
                    </form>
                  <?php endif; ?>
                  <form method="post" action="<?= e(url('buyer/addresses.php')) ?>" data-confirm="Xóa địa chỉ này?">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger" type="submit">Xóa</button>
                  </form>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>
    </div>

    <div class="col-lg-5">
      <?php if ($target === null && $full): ?>
        <div class="status-callout">Sổ địa chỉ đã đủ <?= BUYER_MAX_ADDRESSES ?> địa chỉ. Xóa bớt địa chỉ không dùng để thêm địa chỉ mới.</div>
      <?php else: ?>
        <form class="panel" method="post" action="<?= e(url('buyer/addresses.php', $target ? ['edit' => $editId] : [])) ?>" novalidate>
          <?= csrf_field() ?><input type="hidden" name="action" value="save">
          <h2 class="panel-title"><?= $target ? 'Sửa địa chỉ' : 'Thêm địa chỉ' ?></h2>
          <?php if (isset($errors['form'])): ?>
            <div class="alert alert-danger" role="alert"><?= e($errors['form']) ?></div>
          <?php elseif ($errors): ?>
            <div class="alert alert-danger" role="alert">Vui lòng kiểm tra lại các ô được đánh dấu.</div>
          <?php endif; ?>
          <div class="row g-3">
            <div class="col-12"><?= supplier_input('label', 'Tên gợi nhớ', $old['label'], $errors, 'maxlength="50"', 'Ví dụ Kho trung tâm, Chi nhánh Quận 3') ?></div>
            <div class="col-sm-6"><?= supplier_input('receiver_name', 'Người nhận', $old['receiver_name'], $errors, 'maxlength="100" autocomplete="name"', '', true) ?></div>
            <div class="col-sm-6"><?= supplier_input('receiver_phone', 'Điện thoại người nhận', $old['receiver_phone'], $errors, 'type="tel" maxlength="20" autocomplete="tel"', '', true) ?></div>
            <div class="col-12"><?= supplier_select('province_id', 'Tỉnh/thành', $provinces, $old['province_id'], $errors) ?></div>
            <div class="col-12"><?= supplier_input('address_line', 'Địa chỉ chi tiết', $old['address_line'], $errors, 'maxlength="255" autocomplete="street-address"', 'Số nhà, đường, xã/phường', true) ?></div>
            <?php if ($target === null && $addresses !== []): ?>
              <div class="col-12 form-check ms-1">
                <input class="form-check-input" type="checkbox" id="make_default" name="make_default" value="1">
                <label class="form-check-label" for="make_default">Đặt làm địa chỉ mặc định</label>
              </div>
            <?php endif; ?>
          </div>
          <div class="d-flex flex-wrap gap-2 mt-4">
            <button class="btn btn-primary" type="submit"><?= $target ? 'Lưu địa chỉ' : 'Thêm địa chỉ' ?></button>
            <?php if ($target): ?><a class="btn btn-link" href="<?= e(url('buyer/addresses.php')) ?>">Hủy</a><?php endif; ?>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
