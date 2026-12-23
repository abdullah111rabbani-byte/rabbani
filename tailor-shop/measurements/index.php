<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pdo = db();

$q = trim((string)($_GET['q'] ?? ''));
$where = '';
$params = [];
if ($q !== '') {
    $like = '%' . $q . '%';
    $where = 'WHERE c.full_name LIKE ? OR c.mobile_number LIKE ? OR c.customer_code LIKE ? OR m.profile_name LIKE ? OR m.garment_category LIKE ?';
    $params = [$like, $like, $like, $like, $like];
}

$stmt = $pdo->prepare(
    "SELECT m.*, c.customer_code, c.full_name, c.mobile_number
     FROM customer_measurements m
     JOIN customers c ON c.id = m.customer_id
     {$where}
     ORDER BY m.measured_date DESC, m.id DESC"
);
$stmt->execute($params);
$measurements = $stmt->fetchAll();

$pageTitle = 'Suit Measurements';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">Suit Measurements</h1>
    <p class="gs-page-subtitle">Manage men's clothing measurement profiles, history, and printable cutting sheets (<?= count($measurements) ?> saved).</p>
  </div>
  <a href="<?= e(url('measurements/create.php')) ?>" class="btn btn-gs-gold"><i class="bi bi-rulers me-1"></i>Add Measurement</a>
</div>

<div class="gs-card mb-3">
  <div class="gs-card-body py-3">
    <form method="get" class="row g-2 align-items-center">
      <div class="col-md-8 col-lg-6">
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-search"></i></span>
          <input type="text" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Search by customer name, ID, phone, profile name, or garment...">
        </div>
      </div>
      <div class="col-auto">
        <button type="submit" class="btn btn-gs-dark">Search</button>
        <?php if ($q !== ''): ?><a href="<?= e(url('measurements/index.php')) ?>" class="btn btn-gs-outline">Clear</a><?php endif; ?>
      </div>
    </form>
  </div>
</div>

<div class="gs-card">
  <div class="table-responsive">
    <table class="gs-table">
      <thead>
        <tr>
          <th>Customer</th>
          <th>Profile &amp; Category</th>
          <th>Key Specs</th>
          <th>Unit</th>
          <th>Date</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$measurements): ?>
          <tr><td colspan="6"><div class="gs-empty"><i class="bi bi-rulers"></i><div class="fw-semibold">No measurement profiles yet</div><div class="small">Record your first customer suit measurement to reuse it on orders.</div></div></td></tr>
        <?php else: foreach ($measurements as $m): ?>
          <tr>
            <td>
              <a href="<?= e(url('customers/view.php?id=' . (int)$m['customer_id'])) ?>" class="fw-semibold d-block"><?= e($m['full_name']) ?></a>
              <span class="small text-muted"><?= e($m['customer_code']) ?> · <?= e($m['mobile_number']) ?></span>
            </td>
            <td>
              <div class="fw-semibold"><?= e($m['profile_name']) ?></div>
              <span class="gs-badge badge-status-delivered"><?= e($m['garment_category']) ?></span>
            </td>
            <td class="small">
              L: <strong><?= e($m['length'] ?? '—') ?></strong> ·
              Sh: <strong><?= e($m['shoulder'] ?? '—') ?></strong> ·
              Ch: <strong><?= e($m['chest'] ?? '—') ?></strong> ·
              W: <strong><?= e($m['waist'] ?? '—') ?></strong> ·
              Slv: <strong><?= e($m['sleeves'] ?? '—') ?></strong>
            </td>
            <td><span class="badge bg-transparent border text-reset"><?= e($m['unit'] === 'cm' ? 'cm' : 'inches') ?></span></td>
            <td class="small text-muted text-nowrap"><?= e(fmt_date($m['measured_date'])) ?></td>
            <td class="text-end text-nowrap">
              <a href="<?= e(url('orders/create.php?customer_id=' . (int)$m['customer_id'] . '&measurement_id=' . (int)$m['id'])) ?>" class="btn btn-sm btn-gs-gold py-1 px-2" title="Reuse for New Order"><i class="bi bi-plus-circle"></i> Order</a>
              <a href="<?= e(url('measurements/history.php?customer_id=' . (int)$m['customer_id'])) ?>" class="btn btn-sm btn-gs-outline py-1 px-2" title="Customer History"><i class="bi bi-clock-history"></i></a>
              <a href="<?= e(url('measurements/print.php?id=' . (int)$m['id'])) ?>" target="_blank" class="btn btn-sm btn-gs-outline py-1 px-2" title="Print Sheet"><i class="bi bi-printer"></i></a>
              <a href="<?= e(url('measurements/edit.php?id=' . (int)$m['id'])) ?>" class="btn btn-sm btn-gs-outline py-1 px-2" title="Edit"><i class="bi bi-pencil"></i></a>
              <?php if (has_role(['super_admin', 'manager'])): ?>
                <button type="button" class="btn btn-sm btn-outline-danger rounded-3 py-1 px-2"
                        data-confirm-action="<?= e(url('measurements/delete.php')) ?>"
                        data-confirm-id="<?= (int)$m['id'] ?>"
                        data-confirm-title="Delete Measurement Profile"
                        data-confirm-message="Delete measurement profile '<?= e($m['profile_name']) ?>' for <?= e($m['full_name']) ?>? Existing orders keep their saved snapshot."
                        data-confirm-btn="Delete">
                  <i class="bi bi-trash"></i>
                </button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
