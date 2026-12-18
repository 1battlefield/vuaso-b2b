<?php
/**
 * File: buyer/rfq-create.php
 * UC-B08 Tạo RFQ và UC-B09 / UC-X03 gợi ý nhà cung cấp phù hợp.
 * - ?product=<id>: điền sẵn một dòng theo nông sản đang hiện công khai; ?seasonal=<id>: điền sẵn theo nguồn cung mùa vụ
 *   đang mở, lưu nguồn vào RFQ và chọn sẵn nhà cung cấp đó.
 * - Nút "Tìm nhà cung cấp phù hợp" chỉ tính gợi ý (không ghi gì); "Gửi RFQ" lưu RFQ, dòng, lời mời trong một transaction.
 * - Gửi theo lời mời: chỉ nhận nhà cung cấp nằm trong danh sách gợi ý tính lại lúc gửi. Gửi mở: mời mọi nhà cung cấp
 *   đang có hàng thuộc danh mục của RFQ (includes/rfq.php).
 * Địa chỉ nhận hàng chọn trong sổ địa chỉ; RFQ lưu bản sao tỉnh và địa chỉ lúc gửi.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

$me  = require_role(ROLE_BUYER);
$pdo = db();
$bid = (int)$me['buyer_id'];
$uid = (int)$me['id'];

$addresses = buyer_addresses($pdo, $bid);
$tz = new DateTimeZone('+07:00');
$blankItem = ['category_id' => '', 'product_name' => '', 'quantity' => '', 'unit' => 'kg', 'target_price' => '',
              'required_quality' => 'any', 'required_farming_standard' => 'any', 'specification' => ''];
$old = [
    'title'      => '',
    'needed_by'  => (new DateTime('+7 days', $tz))->format('Y-m-d'),
    'expires_at' => (new DateTime('+3 days', $tz))->format('Y-m-d') . 'T17:00',
    'address_id' => $addresses !== [] ? (string)$addresses[0]['id'] : '',
    'note'       => '',
    'seasonal'   => '',
    'send_mode'  => 'invited',
    'prefer'     => '',      // nhà cung cấp của nông sản / mùa vụ nguồn: chọn sẵn ở lần tìm đầu
    'form_key'   => bin2hex(random_bytes(8)),   // mã của lần điền form: gửi lại cùng mã thì không tạo RFQ thứ hai
    'items'      => [],
];
$checked = [];
$source = null;     // nguồn điền sẵn, chỉ để hiện thông tin

// Điền sẵn từ nông sản hoặc nguồn cung mùa vụ đang hiện công khai
if (!is_post()) {
    $pid = (int)query('product');
    $ssid = (int)query('seasonal');
    if ($pid > 0) {
        $p = db_row($pdo, 'SELECT p.id, p.name, p.category_id, p.unit, p.min_order_qty, p.supplier_id, s.business_name
                           FROM products p JOIN suppliers s ON s.id = p.supplier_id JOIN users u ON u.id = s.user_id
                           JOIN categories c ON c.id = p.category_id LEFT JOIN categories cp ON cp.id = c.parent_id
                           WHERE p.id = ? AND ' . catalog_visible_sql(), [$pid]);
        if ($p !== null) {
            $source = ['kind' => 'nông sản', 'name' => $p['name'], 'supplier' => $p['business_name']];
            $old['title'] = 'Mua ' . $p['name'];
            $old['items'][] = ['category_id' => (string)$p['category_id'], 'product_name' => $p['name'], 'quantity' => qty_raw((float)$p['min_order_qty']),
                               'unit' => $p['unit']] + $blankItem;
            $old['prefer'] = (string)$p['supplier_id'];
        }
    } elseif ($ssid > 0) {
        $ss = db_row($pdo, 'SELECT ss.id, ss.product_name, ss.category_id, ss.unit, ss.available_quantity, ss.supplier_id, ss.harvest_start, s.business_name'
            . seasonal_from_sql() . ' WHERE ss.id = ? AND ' . seasonal_visible_sql(), [$ssid]);
        if ($ss !== null) {
            $source = ['kind' => 'nguồn cung mùa vụ', 'name' => $ss['product_name'], 'supplier' => $ss['business_name']];
            $old['title'] = 'Đặt trước ' . $ss['product_name'];
            $old['seasonal'] = (string)$ss['id'];
            $start = max((string)$ss['harvest_start'], (new DateTime('now', $tz))->format('Y-m-d'));
            $old['needed_by'] = max($old['needed_by'], $start);
            $old['items'][] = ['category_id' => (string)$ss['category_id'], 'product_name' => $ss['product_name'],
                               'quantity' => qty_raw((float)$ss['available_quantity']), 'unit' => $ss['unit']] + $blankItem;
            $old['prefer'] = (string)$ss['supplier_id'];
        }
    }
}

$errors = [];
$suggestions = null;
$data = null;

if (is_post()) {
    csrf_verify();
    $action = input('action');
    $key = input('form_key');
    if (preg_match('/^[0-9a-f]{16}$/', $key)) {
        $old['form_key'] = $key;
    }
    foreach (['title', 'needed_by', 'expires_at', 'address_id', 'note', 'seasonal', 'send_mode', 'prefer'] as $f) {
        $old[$f] = $f === 'note' ? input_raw($f) : input($f);
    }
    $old['items'] = [];
    foreach (is_array($_POST['items'] ?? null) ? array_values($_POST['items']) : [] as $row) {
        $r = $blankItem;
        foreach (array_keys($blankItem) as $k) {
            $r[$k] = is_array($row) ? rfq_str($row[$k] ?? '') : '';
        }
        $old['items'][] = $r;
    }
    foreach (is_array($_POST['supplier_ids'] ?? null) ? $_POST['supplier_ids'] : [] as $v) {
        if (is_string($v) && ctype_digit($v)) {
            $checked[(int)$v] = true;
        }
    }
    if (!in_array($old['send_mode'], ['invited', 'open'], true)) {
        $old['send_mode'] = 'invited';
    }
    [$data, $errors] = rfq_validate($pdo, $_POST, $bid);
    if ($errors === []) {
        $suggestions = rfq_suggest($pdo, ['needed_by' => $data['needed_by'], 'province_id' => $data['province_id'], 'items' => $data['items']]);
        if ($action === 'suggest' && $checked === [] && !isset($_POST['shown'])) {
            // Lần tìm đầu: chọn sẵn nhà cung cấp nguồn nếu có trong gợi ý, không thì 3 nhà cung cấp điểm cao nhất
            $ids = array_column($suggestions, 'supplier_id');
            $prefer = (int)$old['prefer'];
            foreach (in_array($prefer, $ids, true) ? [$prefer] : array_slice($ids, 0, 3) as $sid) {
                $checked[$sid] = true;
            }
        }
        $sentId = (int)($_SESSION['rfq_sent'][$old['form_key']] ?? 0);
        if ($action === 'send' && $sentId > 0) {
            // Gửi lại cùng form (bấm lại khi tắt JS, F5): phiên PHP xếp hàng các request nên lần sau luôn thấy lần trước
            flash('info', 'Yêu cầu báo giá này đã được gửi trước đó, không tạo thêm RFQ.');
            redirect('buyer/rfqs.php', ['id' => $sentId]);
        }
        if ($action === 'send') {
            try {
                if ($old['send_mode'] === 'invited' && $checked === [] && $suggestions !== []) {
                    throw new BizError('Chọn ít nhất một nhà cung cấp để mời, hoặc chọn "Gửi mở".');
                }
                $id = rfq_create($pdo, $uid, $data, $old['send_mode'], array_keys($checked));
                $_SESSION['rfq_sent'] = array_slice(($_SESSION['rfq_sent'] ?? []) + [$old['form_key'] => $id], -20, null, true);
                $invited = (int)db_one($pdo, 'SELECT COUNT(*) FROM rfq_suppliers WHERE rfq_id = ?', [$id]);
                flash($invited > 0 ? 'success' : 'warning', $invited > 0
                    ? "Đã gửi yêu cầu báo giá tới $invited nhà cung cấp."
                    : 'Đã lưu yêu cầu báo giá nhưng hiện chưa có nhà cung cấp phù hợp. Bạn có thể mời thêm khi có nhà cung cấp mới.');
                redirect('buyer/rfqs.php', ['id' => $id]);
            } catch (BizError $e) {
                $errors['form'] = $e->getMessage();
            }
        } elseif ($suggestions === []) {
            $errors['form'] = 'Chưa tìm thấy nhà cung cấp đang có hàng phù hợp. Bạn vẫn có thể gửi RFQ, hệ thống lưu lại để mời thêm sau.';
        }
    }
}
if ($old['items'] === []) {
    $old['items'][] = $blankItem;
}

$categories = supplier_category_options($pdo);
$page_title   = 'Tạo yêu cầu báo giá';
$page_layout  = 'app';
$page_scripts = ['js/rfq.js'];
require APP_ROOT . '/includes/layout/header.php';

/** Một dòng nông sản của form; $i là chỉ số (hoặc __i__ trong mẫu thêm dòng) */
function rfq_item_row(string $i, array $v, array $errors, array $categories): string
{
    $n = static fn(string $f): string => "items[$i][$f]";
    $id = static fn(string $f): string => "it_{$i}_$f";
    $err = static fn(string $f): string => field_error($errors, "item.$i.$f");
    $inv = static fn(string $f): string => is_invalid($errors, "item.$i.$f");
    $opt = static function (array $opts, string $cur): string {
        $h = '';
        foreach ($opts as $k => $label) {
            if (is_array($label)) {
                $h .= '<optgroup label="' . e((string)$k) . '">';
                foreach ($label as $kk => $ll) {
                    $h .= '<option value="' . e((string)$kk) . '"' . selected($cur, $kk) . '>' . e((string)$ll) . '</option>';
                }
                $h .= '</optgroup>';
            } else {
                $h .= '<option value="' . e((string)$k) . '"' . selected($cur, $k) . '>' . e((string)$label) . '</option>';
            }
        }
        return $h;
    };
    ob_start(); ?>
    <fieldset class="rfq-item" data-rfq-item>
      <legend class="rfq-item__title">Dòng <span data-rfq-no><?= is_numeric($i) ? (int)$i + 1 : '' ?></span></legend>
      <div class="row g-2">
        <div class="col-md-4">
          <label class="form-label" for="<?= e($id('category_id')) ?>">Danh mục<span class="required-mark" aria-hidden="true">*</span></label>
          <select class="form-select<?= $inv('category_id') ?>" id="<?= e($id('category_id')) ?>" name="<?= e($n('category_id')) ?>">
            <option value="">Chọn…</option><?= $opt($categories, $v['category_id']) ?>
          </select><?= $err('category_id') ?>
        </div>
        <div class="col-md-8">
          <label class="form-label" for="<?= e($id('product_name')) ?>">Tên nông sản<span class="required-mark" aria-hidden="true">*</span></label>
          <input class="form-control<?= $inv('product_name') ?>" id="<?= e($id('product_name')) ?>" name="<?= e($n('product_name')) ?>" maxlength="150"
                 value="<?= e($v['product_name']) ?>"><?= $err('product_name') ?>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="<?= e($id('quantity')) ?>">Số lượng<span class="required-mark" aria-hidden="true">*</span></label>
          <input class="form-control<?= $inv('quantity') ?>" id="<?= e($id('quantity')) ?>" name="<?= e($n('quantity')) ?>" inputmode="decimal"
                 value="<?= e($v['quantity']) ?>" data-rfq-qty><?= $err('quantity') ?>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="<?= e($id('unit')) ?>">Đơn vị</label>
          <select class="form-select<?= $inv('unit') ?>" id="<?= e($id('unit')) ?>" name="<?= e($n('unit')) ?>"><?= $opt(UNIT_LABELS, $v['unit']) ?></select><?= $err('unit') ?>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="<?= e($id('target_price')) ?>">Giá mong muốn (đ/đơn vị, không bắt buộc)</label>
          <input class="form-control<?= $inv('target_price') ?>" id="<?= e($id('target_price')) ?>" name="<?= e($n('target_price')) ?>" inputmode="numeric"
                 value="<?= e($v['target_price']) ?>" placeholder="Ví dụ 13000" data-rfq-price><?= $err('target_price') ?>
          <div class="form-text" data-rfq-line-total></div>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="<?= e($id('required_quality')) ?>">Chất lượng</label>
          <select class="form-select<?= $inv('required_quality') ?>" id="<?= e($id('required_quality')) ?>" name="<?= e($n('required_quality')) ?>"><?= $opt(RFQ_QUALITY, $v['required_quality']) ?></select><?= $err('required_quality') ?>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="<?= e($id('required_farming_standard')) ?>">Tiêu chuẩn canh tác</label>
          <select class="form-select<?= $inv('required_farming_standard') ?>" id="<?= e($id('required_farming_standard')) ?>" name="<?= e($n('required_farming_standard')) ?>"><?= $opt(RFQ_FARMING, $v['required_farming_standard']) ?></select><?= $err('required_farming_standard') ?>
        </div>
        <div class="col-12">
          <label class="form-label" for="<?= e($id('specification')) ?>">Yêu cầu khác (quy cách, đóng gói…)</label>
          <textarea class="form-control<?= $inv('specification') ?>" id="<?= e($id('specification')) ?>" name="<?= e($n('specification')) ?>" rows="2" maxlength="1000"><?= e($v['specification']) ?></textarea><?= $err('specification') ?>
        </div>
      </div>
      <button type="button" class="btn btn-sm btn-outline-danger mt-2" data-rfq-remove>Bỏ dòng này</button>
    </fieldset>
    <?php
    return (string)ob_get_clean();
}
?>
<div class="container pb-5">
  <div class="page-head">
    <h1>Tạo yêu cầu báo giá (RFQ)</h1>
    <p>Gửi nhu cầu mua số lượng lớn để nhà cung cấp báo giá. Nội dung RFQ không sửa được sau khi gửi; bạn vẫn gia hạn, mời thêm hoặc đóng sớm được.</p>
  </div>

  <?php if ($addresses === []): ?>
    <?= render_empty('Bạn chưa có địa chỉ nhận hàng', 'RFQ cần địa chỉ nhận hàng để nhà cung cấp tính chi phí giao. Hãy thêm địa chỉ vào sổ địa chỉ trước.',
        ['Thêm địa chỉ nhận hàng' => url('buyer/addresses.php')]) ?>
  <?php else: ?>
  <?php if ($source !== null): ?>
    <div class="alert alert-info">Đã điền sẵn theo <?= e($source['kind']) ?> <strong><?= e($source['name']) ?></strong> của <?= e($source['supplier']) ?>. Hãy kiểm tra số lượng và ngày cần hàng.</div>
  <?php endif; ?>
  <?php if (isset($errors['form'])): ?><div class="alert alert-warning" role="alert"><?= e($errors['form']) ?></div><?php endif; ?>
  <?php if ($errors !== [] && !isset($errors['form'])): ?><div class="alert alert-danger" role="alert">Vui lòng kiểm tra các ô được đánh dấu.</div><?php endif; ?>

  <form method="post" action="<?= e(url('buyer/rfq-create.php')) ?>" novalidate data-rfq-form>
    <?= csrf_field() ?>
    <input type="hidden" name="seasonal" value="<?= e($old['seasonal']) ?>">
    <input type="hidden" name="prefer" value="<?= e($old['prefer']) ?>">
    <input type="hidden" name="form_key" value="<?= e($old['form_key']) ?>">
    <section class="panel mb-4" aria-labelledby="generalTitle">
      <h2 class="panel-title" id="generalTitle">Thông tin chung</h2>
      <div class="row g-3">
        <div class="col-12"><?= supplier_input('title', 'Tiêu đề', $old['title'], $errors, 'maxlength="200"', 'Ví dụ: Rau củ cho bếp ăn tháng 12', true) ?></div>
        <div class="col-md-6"><?= supplier_input('needed_by', 'Ngày cần hàng', $old['needed_by'], $errors, 'type="date"', '', true) ?></div>
        <div class="col-md-6"><?= supplier_input('expires_at', 'Hạn nhận báo giá', $old['expires_at'], $errors, 'type="datetime-local"', 'Giờ Việt Nam; không sau ngày cần hàng (BR14).', true) ?></div>
        <div class="col-12">
          <?php $addrOpts = [];
          foreach ($addresses as $a) {
              $addrOpts[$a['id']] = ($a['label'] ? $a['label'] . ': ' : '') . $a['receiver_name'] . ', ' . $a['address_line'] . ', ' . $a['province_name'] . ((int)$a['is_default'] === 1 ? ' (mặc định)' : '');
          } ?>
          <?= supplier_select('address_id', 'Địa chỉ nhận hàng', $addrOpts, $old['address_id'], $errors) ?>
          <div class="form-text"><a href="<?= e(url('buyer/addresses.php')) ?>">Quản lý sổ địa chỉ</a></div>
        </div>
        <div class="col-12"><?= supplier_input('note', 'Ghi chú cho nhà cung cấp', $old['note'], $errors, 'data-textarea rows="3" maxlength="2000"') ?></div>
      </div>
    </section>

    <section class="panel mb-4" aria-labelledby="itemsTitle">
      <h2 class="panel-title" id="itemsTitle">Nông sản cần mua (tối đa <?= RFQ_MAX_ITEMS ?> dòng)</h2>
      <?php if (isset($errors['items'])): ?><div class="alert alert-danger py-2"><?= e($errors['items']) ?></div><?php endif; ?>
      <div data-rfq-items data-max="<?= RFQ_MAX_ITEMS ?>">
        <?php foreach ($old['items'] as $i => $it): ?><?= rfq_item_row((string)$i, $it, $errors, $categories) ?><?php endforeach; ?>
      </div>
      <template data-rfq-template><?= rfq_item_row('__i__', $blankItem, [], $categories) ?></template>
      <button type="button" class="btn btn-outline-primary btn-sm" data-rfq-add hidden>+ Thêm dòng</button>
      <p class="form-text mb-0 mt-2" data-rfq-total></p>
    </section>

    <section class="panel mb-4" aria-labelledby="sendTitle">
      <h2 class="panel-title" id="sendTitle">Gửi tới nhà cung cấp</h2>
      <div class="form-check">
        <input class="form-check-input" type="radio" name="send_mode" id="mode_invited" value="invited"<?= $old['send_mode'] === 'invited' ? ' checked' : '' ?>>
        <label class="form-check-label" for="mode_invited">Gửi theo lời mời: chỉ những nhà cung cấp bạn chọn trong danh sách gợi ý</label>
      </div>
      <div class="form-check mb-3">
        <input class="form-check-input" type="radio" name="send_mode" id="mode_open" value="open"<?= $old['send_mode'] === 'open' ? ' checked' : '' ?>>
        <label class="form-check-label" for="mode_open">Gửi mở: mời mọi nhà cung cấp đang có hàng thuộc các danh mục của RFQ</label>
      </div>
      <button class="btn btn-outline-primary" type="submit" name="action" value="suggest">Tìm nhà cung cấp phù hợp</button>

      <?php if ($suggestions !== null && $suggestions !== []): ?>
        <h3 class="h6 mt-4">Gợi ý (<?= count($suggestions) ?> nhà cung cấp, điểm trên 100)</h3>
        <p class="form-text">Điểm tính lại mỗi lần tìm theo mục khớp nông sản, số lượng, giá, khu vực, thời gian và đánh giá. Đánh dấu những nhà cung cấp muốn mời.</p>
        <input type="hidden" name="shown" value="1">
        <ul class="suggest-list">
          <?php foreach ($suggestions as $s): ?>
            <li class="suggest-card">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="supplier_ids[]" value="<?= (int)$s['supplier_id'] ?>" id="sup_<?= (int)$s['supplier_id'] ?>"<?= isset($checked[(int)$s['supplier_id']]) ? ' checked' : '' ?>>
                <label class="form-check-label" for="sup_<?= (int)$s['supplier_id'] ?>">
                  <strong><?= e($s['business_name']) ?></strong> · <?= e($s['province_name']) ?>
                  <span class="badge text-bg-success ms-1"><?= e(number_vn((float)$s['score'], 1)) ?> điểm</span>
                </label>
                <a class="small ms-2" href="<?= e(url('suppliers/view.php', ['slug' => $s['slug']])) ?>" target="_blank" rel="noopener">Xem hồ sơ</a>
              </div>
              <details class="mt-1">
                <summary class="small">Vì sao gợi ý</summary>
                <?php foreach ($data['items'] as $i => $it): $line = $s['lines'][$i]; ?>
                  <div class="small mt-2"><strong><?= e($it['product_name']) ?></strong>:
                    <?php if ($line === null): ?>không có nguồn hàng phù hợp cho dòng này (0 điểm).
                    <?php else: ?><?= e(number_vn((float)$line['score'], 1)) ?> điểm theo <?= e($line['source']['kind'] === 'product' ? 'nông sản' : 'mùa vụ') ?> “<?= e($line['source']['source_name']) ?>”
                      <ul class="mb-0">
                        <?php foreach (rfq_explain($line, $it + ['needed_by' => $data['needed_by']]) as [$label, $pts, $w, $why]): ?>
                          <li><?= e($label) ?>: <?= e(number_vn((float)$pts, 1)) ?>/<?= e(number_vn((float)$w, 0)) ?>, <?= e($why) ?></li>
                        <?php endforeach; ?>
                      </ul>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </details>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <div class="d-flex gap-2 flex-wrap">
      <button class="btn btn-primary" type="submit" name="action" value="send" data-once>Gửi RFQ</button>
      <a class="btn btn-outline-secondary" href="<?= e(url('buyer/rfqs.php')) ?>">Hủy</a>
    </div>
  </form>
  <?php endif; ?>
</div>
<?php require APP_ROOT . '/includes/layout/footer.php'; ?>
