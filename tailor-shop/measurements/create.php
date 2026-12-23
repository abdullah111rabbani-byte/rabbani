<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_auth();
$pdo = db();
$settings = get_settings();

$customers = $pdo->query('SELECT id, customer_code, full_name, mobile_number FROM customers ORDER BY full_name ASC')->fetchAll();
$groups = measurement_fields();
$categories = ['Shalwar Kameez', '2-Piece Suit', '3-Piece Suit', 'Kurta Pajama', 'Waistcoat', 'Sherwani', 'Prince Coat', 'Dress Shirt & Trouser', 'Custom'];

$errors = [];
$old = [
    'customer_id'             => (int)($_GET['customer_id'] ?? 0),
    'profile_name'            => '',
    'garment_category'        => 'Shalwar Kameez',
    'unit'                    => $settings['measurement_unit'] === 'cm' ? 'cm' : 'in',
    'measured_date'           => date('Y-m-d'),
    'additional_measurements' => '',
    'special_instructions'    => '',
];
$allKeys = array_merge(array_keys($groups['upper']['fields']), array_keys($groups['lower']['fields']));
foreach ($allKeys as $k) {
    $old[$k] = '';
}

if (is_post()) {
    require_csrf();
    $old['customer_id'] = (int)($_POST['customer_id'] ?? 0);
    $old['profile_name'] = trim((string)($_POST['profile_name'] ?? ''));
    $old['garment_category'] = trim((string)($_POST['garment_category'] ?? 'Shalwar Kameez'));
    $old['unit'] = ($_POST['unit'] ?? 'in') === 'cm' ? 'cm' : 'in';
    $old['measured_date'] = trim((string)($_POST['measured_date'] ?? date('Y-m-d')));
    $old['additional_measurements'] = trim((string)($_POST['additional_measurements'] ?? ''));
    $old['special_instructions'] = trim((string)($_POST['special_instructions'] ?? ''));

    $numericValues = [];
    foreach ($allKeys as $k) {
        $old[$k] = trim((string)($_POST[$k] ?? ''));
        $numericValues[$k] = parse_decimal_nullable($old[$k]);
    }

    if ($old['customer_id'] <= 0) {
        $errors[] = 'Please select a customer.';
    } else {
        $chk = $pdo->prepare('SELECT id, full_name FROM customers WHERE id = ? LIMIT 1');
        $chk->execute([$old['customer_id']]);
        $custRow = $chk->fetch();
        if (!$custRow) {
            $errors[] = 'Selected customer does not exist.';
        }
    }
    if ($old['profile_name'] === '') {
        $old['profile_name'] = $old['garment_category'] . ' (' . date('M Y') . ')';
    }
    if (!is_valid_date($old['measured_date'])) {
        $old['measured_date'] = date('Y-m-d');
    }

    if (!$errors) {
        $stmt = $pdo->prepare(
            'INSERT INTO customer_measurements (
                customer_id, profile_name, garment_category, unit,
                length, shoulder, chest, waist, hip, sleeves, armhole, neck, collar, ban,
                upper_waist, lower_waist, shalwar, pancha,
                additional_measurements, special_instructions, measured_by, measured_date
            ) VALUES (?,?,?,?, ?,?,?,?,?,?,?,?,?,?, ?,?,?,?, ?,?,?,?)'
        );
        $stmt->execute([
            $old['customer_id'],
            $old['profile_name'],
            $old['garment_category'],
            $old['unit'],
            $numericValues['length'],
            $numericValues['shoulder'],
            $numericValues['chest'],
            $numericValues['waist'],
            $numericValues['hip'],
            $numericValues['sleeves'],
            $numericValues['armhole'],
            $numericValues['neck'],
            $numericValues['collar'],
            $numericValues['ban'],
            $numericValues['upper_waist'],
            $numericValues['lower_waist'],
            $numericValues['shalwar'],
            $numericValues['pancha'],
            $old['additional_measurements'] !== '' ? $old['additional_measurements'] : null,
            $old['special_instructions'] !== '' ? $old['special_instructions'] : null,
            (int)$user['id'],
            $old['measured_date'],
        ]);
        $newId = (int)$pdo->lastInsertId();
        log_activity('measurement_created', "Saved measurement profile '{$old['profile_name']}' for {$custRow['full_name']}.", 'measurement', $newId);
        flash('success', "Measurement profile '{$old['profile_name']}' saved.");

        if (!empty($_POST['save_and_order'])) {
            redirect('orders/create.php?customer_id=' . $old['customer_id'] . '&measurement_id=' . $newId);
        }
        if (!empty($_POST['save_and_print'])) {
            redirect('measurements/print.php?id=' . $newId);
        }
        redirect('measurements/history.php?customer_id=' . $old['customer_id']);
    }
}

$pageTitle = 'New Suit Measurement';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">Suit Measurement Sheet</h1>
    <p class="gs-page-subtitle">Record detailed men's clothing measurements. Customers can hold multiple saved profiles.</p>
  </div>
  <a href="<?= e(url('measurements/index.php')) ?>" class="btn btn-gs-outline"><i class="bi bi-arrow-left me-1"></i>Back</a>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" data-guard-submit>
  <?= csrf_field() ?>
  <div class="gs-card mb-4">
    <div class="gs-card-header"><h5 class="gs-card-title">Profile &amp; Customer Details</h5></div>
    <div class="gs-card-body">
      <div class="row g-3">
        <div class="col-md-5">
          <label class="form-label">Customer *</label>
          <select name="customer_id" class="form-select" required>
            <option value="">— Select Customer —</option>
            <?php foreach ($customers as $c): ?>
              <option value="<?= (int)$c['id'] ?>" <?= $old['customer_id'] === (int)$c['id'] ? 'selected' : '' ?>>
                <?= e($c['full_name'] . ' — ' . $c['customer_code'] . ' (' . $c['mobile_number'] . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label">Profile Label</label>
          <input type="text" name="profile_name" class="form-control" value="<?= e($old['profile_name']) ?>" placeholder="e.g. Eid Shalwar Kameez">
        </div>
        <div class="col-md-2">
          <label class="form-label">Garment Category</label>
          <select name="garment_category" class="form-select">
            <?php foreach ($categories as $cat): ?>
              <option value="<?= e($cat) ?>" <?= $old['garment_category'] === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-1">
          <label class="form-label">Unit</label>
          <select name="unit" class="form-select">
            <option value="in" <?= $old['unit'] === 'in' ? 'selected' : '' ?>>in</option>
            <option value="cm" <?= $old['unit'] === 'cm' ? 'selected' : '' ?>>cm</option>
          </select>
        </div>
        <div class="col-6 col-md-1" style="min-width:140px;">
          <label class="form-label">Date</label>
          <input type="date" name="measured_date" class="form-control" value="<?= e($old['measured_date']) ?>">
        </div>
      </div>
    </div>
  </div>

  <div class="row g-4 mb-4">
    <?php foreach ($groups as $gKey => $group): ?>
      <div class="<?= $gKey === 'upper' ? 'col-lg-7' : 'col-lg-5' ?>">
        <div class="gs-card h-100">
          <div class="gs-card-header"><h5 class="gs-card-title"><i class="bi bi-rulers text-warning me-2"></i><?= e($group['title']) ?></h5></div>
          <div class="gs-card-body">
            <div class="row g-3">
              <?php foreach ($group['fields'] as $fieldKey => $fieldLabel): ?>
                <div class="col-6 col-sm-4">
                  <label class="form-label" for="m_<?= e($fieldKey) ?>"><?= e($fieldLabel) ?></label>
                  <input type="number" step="0.01" min="0" max="999" id="m_<?= e($fieldKey) ?>" name="<?= e($fieldKey) ?>" class="form-control tabular-nums" value="<?= e($old[$fieldKey]) ?>" placeholder="0.0">
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="gs-card mb-4">
    <div class="gs-card-header"><h5 class="gs-card-title">Additional Notes &amp; Tailoring Instructions</h5></div>
    <div class="gs-card-body">
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label">Additional Measurements</label>
          <textarea name="additional_measurements" class="form-control" rows="3" placeholder="e.g. Cuff: 9.5, Daman: Straight, Cross Back: 17.5, Inseam: 31, Thigh: 24, Button Stance: 18..."><?= e($old['additional_measurements']) ?></textarea>
        </div>
        <div class="col-md-6">
          <label class="form-label">Special Instructions</label>
          <textarea name="special_instructions" class="form-control" rows="3" placeholder="e.g. Double stitch, concealed zip side pocket, soft collar fusing, loose fit..."><?= e($old['special_instructions']) ?></textarea>
        </div>
      </div>
    </div>
  </div>

  <div class="d-flex flex-wrap justify-content-end gap-2">
    <a href="<?= e(url('measurements/index.php')) ?>" class="btn btn-gs-outline">Cancel</a>
    <button type="submit" name="save_and_print" value="1" class="btn btn-gs-outline"><i class="bi bi-printer me-1"></i>Save &amp; Print Sheet</button>
    <button type="submit" name="save_and_order" value="1" class="btn btn-gs-dark"><i class="bi bi-bag-plus me-1"></i>Save &amp; Create Order</button>
    <button type="submit" class="btn btn-gs-gold"><i class="bi bi-check2 me-1"></i>Save Measurement</button>
  </div>
</form>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
