<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pdo = db();
$settings = get_settings();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT m.*, c.customer_code, c.full_name, c.mobile_number, c.address, u.full_name AS tailor_name
     FROM customer_measurements m
     JOIN customers c ON c.id = m.customer_id
     LEFT JOIN users u ON u.id = m.measured_by
     WHERE m.id = ? LIMIT 1'
);
$stmt->execute([$id]);
$m = $stmt->fetch();
if (!$m) {
    flash('danger', 'Measurement sheet not found.');
    redirect('measurements/index.php');
}
$groups = measurement_fields();
$unitLabel = $m['unit'] === 'cm' ? 'cm' : 'inches';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Measurement Sheet — <?= e($m['full_name']) ?> (<?= e($m['profile_name']) ?>)</title>
  <link href="<?= e(url('assets/vendor/bootstrap/bootstrap.min.css')) ?>" rel="stylesheet">
  <link href="<?= e(url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>" rel="stylesheet">
  <link href="<?= e(url('assets/css/print.css')) ?>" rel="stylesheet">
</head>
<body class="print-body">
<div class="print-toolbar no-print">
  <div>
    <strong>Measurement Sheet</strong> · <?= e($m['full_name']) ?> (<?= e($m['customer_code']) ?>)
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(url('measurements/history.php?customer_id=' . (int)$m['customer_id'])) ?>" class="btn btn-sm btn-outline-light">Back</a>
    <button type="button" onclick="window.print()" class="btn btn-sm btn-warning fw-semibold"><i class="bi bi-printer me-1"></i>Print / Save PDF</button>
  </div>
</div>

<div class="print-sheet">
  <div class="print-header">
    <div class="d-flex align-items-center gap-3">
      <?= render_brand_logo(56) ?>
      <div>
        <h1 class="print-brand-title"><?= e($settings['business_name']) ?></h1>
        <div class="small text-muted"><?= e($settings['tagline']) ?></div>
        <div class="small text-muted"><?= e($settings['address']) ?> · <?= e($settings['phone']) ?></div>
      </div>
    </div>
    <div>
      <h2 class="print-meta-title">Measurement Sheet</h2>
      <div class="text-end small mt-1">
        <div><strong>Unit:</strong> <?= e($unitLabel) ?></div>
        <div><strong>Date:</strong> <?= e(fmt_date($m['measured_date'])) ?></div>
      </div>
    </div>
  </div>

  <div class="row g-3 mb-4 p-3 rounded" style="background:#faf7ee;border:1px solid #e5dec9;">
    <div class="col-4"><div class="small text-muted text-uppercase">Customer Name</div><div class="fw-bold fs-6"><?= e($m['full_name']) ?></div></div>
    <div class="col-4"><div class="small text-muted text-uppercase">Customer ID</div><div class="fw-bold"><?= e($m['customer_code']) ?></div></div>
    <div class="col-4"><div class="small text-muted text-uppercase">Mobile</div><div class="fw-bold"><?= e($m['mobile_number']) ?></div></div>
    <div class="col-6"><div class="small text-muted text-uppercase">Profile Label</div><div class="fw-semibold"><?= e($m['profile_name']) ?></div></div>
    <div class="col-6"><div class="small text-muted text-uppercase">Garment Category</div><div class="fw-semibold"><?= e($m['garment_category']) ?></div></div>
  </div>

  <?php foreach ($groups as $grp): ?>
    <h5 style="font-family:'Playfair Display',serif;border-bottom:1px solid #d9d4c7;padding-bottom:6px;margin:18px 0 12px;color:#101318;">
      <?= e($grp['title']) ?>
    </h5>
    <div class="print-measure-grid">
      <?php foreach ($grp['fields'] as $fk => $fl): ?>
        <div class="print-measure-row">
          <span><?= e($fl) ?></span>
          <span><?= $m[$fk] !== null ? e($m[$fk]) . ' ' . e($m['unit']) : '________' ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>

  <div class="row g-3 mt-3">
    <div class="col-6">
      <div class="p-3 border rounded" style="min-height:92px;">
        <div class="small text-uppercase fw-bold text-muted mb-1">Additional Measurements</div>
        <div class="small"><?= nl2br(e($m['additional_measurements'] ?: 'None specified.')) ?></div>
      </div>
    </div>
    <div class="col-6">
      <div class="p-3 border rounded" style="min-height:92px;">
        <div class="small text-uppercase fw-bold text-muted mb-1">Special Instructions</div>
        <div class="small"><?= nl2br(e($m['special_instructions'] ?: 'Standard atelier finish.')) ?></div>
      </div>
    </div>
  </div>

  <div class="d-flex justify-content-between align-items-end mt-5 pt-3">
    <div class="sig-line">Master Cutter: <?= e($m['tailor_name'] ?: '________________') ?></div>
    <div class="sig-line">Customer Confirmation</div>
  </div>

  <div class="print-footer">
    Printed from <?= e($settings['business_name']) ?> on <?= e(date('d M Y, h:i A')) ?>
  </div>
</div>
</body>
</html>
