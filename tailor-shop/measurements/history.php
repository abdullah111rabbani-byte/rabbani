<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pdo = db();

$customerId = (int)($_GET['customer_id'] ?? 0);
$cStmt = $pdo->prepare('SELECT * FROM customers WHERE id = ? LIMIT 1');
$cStmt->execute([$customerId]);
$customer = $cStmt->fetch();
if (!$customer) {
    flash('danger', 'Customer not found.');
    redirect('measurements/index.php');
}

$mStmt = $pdo->prepare('SELECT m.*, u.full_name AS tailor_name FROM customer_measurements m LEFT JOIN users u ON u.id = m.measured_by WHERE m.customer_id = ? ORDER BY m.measured_date DESC, m.id DESC');
$mStmt->execute([$customerId]);
$profiles = $mStmt->fetchAll();

$groups = measurement_fields();

$pageTitle = 'Measurement History — ' . $customer['full_name'];
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <div class="gs-eyebrow"><?= e($customer['customer_code']) ?></div>
    <h1 class="gs-page-title"><?= e($customer['full_name']) ?> — Measurement History</h1>
    <p class="gs-page-subtitle">Compare all saved suit measurement profiles chronologically (<?= count($profiles) ?> profiles).</p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(url('customers/view.php?id=' . $customerId)) ?>" class="btn btn-gs-outline"><i class="bi bi-person me-1"></i>Customer Profile</a>
    <a href="<?= e(url('measurements/create.php?customer_id=' . $customerId)) ?>" class="btn btn-gs-gold"><i class="bi bi-plus-circle me-1"></i>Add New Profile</a>
  </div>
</div>

<?php if (!$profiles): ?>
  <div class="gs-card"><div class="gs-empty"><i class="bi bi-rulers"></i><div class="fw-semibold">No measurements saved for this customer</div><a href="<?= e(url('measurements/create.php?customer_id=' . $customerId)) ?>" class="btn btn-gs-gold mt-3">Take First Measurement</a></div></div>
<?php else: foreach ($profiles as $p): ?>
  <div class="gs-card mb-4">
    <div class="gs-card-header">
      <div>
        <h5 class="gs-card-title d-inline me-2"><?= e($p['profile_name']) ?></h5>
        <span class="gs-badge badge-status-delivered"><?= e($p['garment_category']) ?></span>
        <div class="small text-muted mt-1">Measured <?= e(fmt_date($p['measured_date'])) ?> · Unit: <strong><?= e($p['unit']) ?></strong><?php if ($p['tailor_name']): ?> · By <?= e($p['tailor_name']) ?><?php endif; ?></div>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('orders/create.php?customer_id=' . $customerId . '&measurement_id=' . (int)$p['id'])) ?>" class="btn btn-sm btn-gs-gold"><i class="bi bi-bag-plus me-1"></i>Reuse for Order</a>
        <a href="<?= e(url('measurements/print.php?id=' . (int)$p['id'])) ?>" target="_blank" class="btn btn-sm btn-gs-outline"><i class="bi bi-printer me-1"></i>Print Sheet</a>
        <a href="<?= e(url('measurements/edit.php?id=' . (int)$p['id'])) ?>" class="btn btn-sm btn-gs-outline"><i class="bi bi-pencil"></i></a>
      </div>
    </div>
    <div class="gs-card-body">
      <div class="row g-2 mb-3">
        <?php foreach ($groups as $grp): foreach ($grp['fields'] as $fk => $fl): ?>
          <div class="col-4 col-sm-3 col-md-2">
            <div class="gs-measure-tile">
              <div class="label"><?= e($fl) ?></div>
              <div class="val"><?= $p[$fk] !== null ? e($p[$fk]) : '<span class="text-muted fw-normal">—</span>' ?></div>
            </div>
          </div>
        <?php endforeach; endforeach; ?>
      </div>
      <?php if ($p['additional_measurements'] || $p['special_instructions']): ?>
        <div class="row g-3 small pt-2 border-top" style="border-color:var(--gs-border)!important;">
          <?php if ($p['additional_measurements']): ?>
            <div class="col-md-6"><strong class="text-muted d-block">Additional Measurements</strong><?= nl2br(e($p['additional_measurements'])) ?></div>
          <?php endif; ?>
          <?php if ($p['special_instructions']): ?>
            <div class="col-md-6"><strong class="text-muted d-block">Special Instructions</strong><?= nl2br(e($p['special_instructions'])) ?></div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endforeach; endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
