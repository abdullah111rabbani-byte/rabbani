<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_auth();
$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT m.*, c.full_name, c.customer_code FROM customer_measurements m JOIN customers c ON c.id = m.customer_id WHERE m.id = ? LIMIT 1');
$stmt->execute([$id]);
$m = $stmt->fetch();
if (!$m) {
    flash('danger', 'Measurement profile not found.');
    redirect('measurements/index.php');
}

$groups = measurement_fields();
$allKeys = array_merge(array_keys($groups['upper']['fields']), array_keys($groups['lower']['fields']));
$categories = ['Shalwar Kameez', '2-Piece Suit', '3-Piece Suit', 'Kurta Pajama', 'Waistcoat', 'Sherwani', 'Prince Coat', 'Dress Shirt & Trouser', 'Custom'];

$old = $m;
if (is_post()) {
    require_csrf();
    $old['profile_name'] = trim((string)($_POST['profile_name'] ?? $m['profile_name'])) ?: $m['profile_name'];
    $old['garment_category'] = trim((string)($_POST['garment_category'] ?? $m['garment_category']));
    $old['unit'] = ($_POST['unit'] ?? 'in') === 'cm' ? 'cm' : 'in';
    $old['measured_date'] = is_valid_date((string)($_POST['measured_date'] ?? '')) ? (string)$_POST['measured_date'] : date('Y-m-d');
    $old['additional_measurements'] = trim((string)($_POST['additional_measurements'] ?? ''));
    $old['special_instructions'] = trim((string)($_POST['special_instructions'] ?? ''));

    $vals = [];
    foreach ($allKeys as $k) {
        $old[$k] = trim((string)($_POST[$k] ?? ''));
        $vals[$k] = parse_decimal_nullable($old[$k]);
    }

    if (!empty($_POST['save_as_new'])) {
        // Preserve history by inserting a new measurement profile!
        $ins = $pdo->prepare(
            'INSERT INTO customer_measurements (
                customer_id, profile_name, garment_category, unit,
                length, shoulder, chest, waist, hip, sleeves, armhole, neck, collar, ban,
                upper_waist, lower_waist, shalwar, pancha,
                additional_measurements, special_instructions, measured_by, measured_date
            ) VALUES (?,?,?,?, ?,?,?,?,?,?,?,?,?,?, ?,?,?,?, ?,?,?,?)'
        );
        $ins->execute([
            (int)$m['customer_id'], $old['profile_name'], $old['garment_category'], $old['unit'],
            $vals['length'], $vals['shoulder'], $vals['chest'], $vals['waist'], $vals['hip'],
            $vals['sleeves'], $vals['armhole'], $vals['neck'], $vals['collar'], $vals['ban'],
            $vals['upper_waist'], $vals['lower_waist'], $vals['shalwar'], $vals['pancha'],
            $old['additional_measurements'] !== '' ? $old['additional_measurements'] : null,
            $old['special_instructions'] !== '' ? $old['special_instructions'] : null,
            (int)$user['id'], $old['measured_date'],
        ]);
        $newId = (int)$pdo->lastInsertId();
        log_activity('measurement_duplicated', "Saved new version '{$old['profile_name']}' for {$m['full_name']}.", 'measurement', $newId);
        flash('success', "Saved as a new measurement profile while preserving previous history.");
        redirect('measurements/history.php?customer_id=' . (int)$m['customer_id']);
    } else {
        $upd = $pdo->prepare(
            'UPDATE customer_measurements SET
                profile_name=?, garment_category=?, unit=?,
                length=?, shoulder=?, chest=?, waist=?, hip=?, sleeves=?, armhole=?, neck=?, collar=?, ban=?,
                upper_waist=?, lower_waist=?, shalwar=?, pancha=?,
                additional_measurements=?, special_instructions=?, measured_date=?
             WHERE id=?'
        );
        $upd->execute([
            $old['profile_name'], $old['garment_category'], $old['unit'],
            $vals['length'], $vals['shoulder'], $vals['chest'], $vals['waist'], $vals['hip'],
            $vals['sleeves'], $vals['armhole'], $vals['neck'], $vals['collar'], $vals['ban'],
            $vals['upper_waist'], $vals['lower_waist'], $vals['shalwar'], $vals['pancha'],
            $old['additional_measurements'] !== '' ? $old['additional_measurements'] : null,
            $old['special_instructions'] !== '' ? $old['special_instructions'] : null,
            $old['measured_date'], $id,
        ]);
        log_activity('measurement_updated', "Updated measurement profile '{$old['profile_name']}' for {$m['full_name']}.", 'measurement', $id);
        flash('success', 'Measurement profile updated.');
        redirect('measurements/history.php?customer_id=' . (int)$m['customer_id']);
    }
}

$pageTitle = 'Edit Measurement — ' . $m['full_name'];
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">Edit Measurement Profile</h1>
    <p class="gs-page-subtitle">Customer: <strong><?= e($m['full_name']) ?></strong> (<?= e($m['customer_code']) ?>)</p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(url('measurements/print.php?id=' . $id)) ?>" target="_blank" class="btn btn-gs-outline"><i class="bi bi-printer me-1"></i>Print Sheet</a>
    <a href="<?= e(url('measurements/history.php?customer_id=' . (int)$m['customer_id'])) ?>" class="btn btn-gs-outline"><i class="bi bi-arrow-left me-1"></i>History</a>
  </div>
</div>

<form method="post" data-guard-submit>
  <?= csrf_field() ?>
  <div class="gs-card mb-4">
    <div class="gs-card-body">
      <div class="row g-3">
        <div class="col-md-4">
          <label class="form-label">Profile Label</label>
          <input type="text" name="profile_name" class="form-control" value="<?= e($old['profile_name']) ?>" required>
        </div>
        <div class="col-md-3">
          <label class="form-label">Garment Category</label>
          <select name="garment_category" class="form-select">
            <?php foreach ($categories as $cat): ?>
              <option value="<?= e($cat) ?>" <?= $old['garment_category'] === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label">Unit</label>
          <select name="unit" class="form-select">
            <option value="in" <?= $old['unit'] === 'in' ? 'selected' : '' ?>>Inches (in)</option>
            <option value="cm" <?= $old['unit'] === 'cm' ? 'selected' : '' ?>>Centimeters (cm)</option>
          </select>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label">Measured Date</label>
          <input type="date" name="measured_date" class="form-control" value="<?= e($old['measured_date']) ?>">
        </div>
      </div>
    </div>
  </div>

  <div class="row g-4 mb-4">
    <?php foreach ($groups as $gKey => $group): ?>
      <div class="<?= $gKey === 'upper' ? 'col-lg-7' : 'col-lg-5' ?>">
        <div class="gs-card h-100">
          <div class="gs-card-header"><h5 class="gs-card-title"><?= e($group['title']) ?></h5></div>
          <div class="gs-card-body">
            <div class="row g-3">
              <?php foreach ($group['fields'] as $fk => $fl): ?>
                <div class="col-6 col-sm-4">
                  <label class="form-label"><?= e($fl) ?></label>
                  <input type="number" step="0.01" min="0" max="999" name="<?= e($fk) ?>" class="form-control tabular-nums" value="<?= e($old[$fk] ?? '') ?>">
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="gs-card mb-4">
    <div class="gs-card-body">
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label">Additional Measurements</label>
          <textarea name="additional_measurements" class="form-control" rows="3"><?= e($old['additional_measurements'] ?? '') ?></textarea>
        </div>
        <div class="col-md-6">
          <label class="form-label">Special Instructions</label>
          <textarea name="special_instructions" class="form-control" rows="3"><?= e($old['special_instructions'] ?? '') ?></textarea>
        </div>
      </div>
    </div>
  </div>

  <div class="d-flex flex-wrap justify-content-end gap-2">
    <button type="submit" name="save_as_new" value="1" class="btn btn-gs-dark"><i class="bi bi-files me-1"></i>Save as New Profile (Keep History)</button>
    <button type="submit" class="btn btn-gs-gold"><i class="bi bi-check2 me-1"></i>Update Existing Profile</button>
  </div>
</form>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
