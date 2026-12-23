<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pdo = db();

$q = trim((string)($_GET['q'] ?? ''));
$where = '';
$params = [];
if ($q !== '') {
    $where = 'WHERE c.full_name LIKE ? OR c.mobile_number LIKE ? OR c.whatsapp_number LIKE ? OR c.customer_code LIKE ?';
    $like = '%' . $q . '%';
    $params = [$like, $like, $like, $like];
}

$stmt = $pdo->prepare(
    "SELECT c.*,
        (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS total_orders,
        (SELECT COUNT(*) FROM customer_measurements m WHERE m.customer_id = c.id) AS measure_count,
        (SELECT COALESCE(SUM(o.balance_due), 0) FROM orders o WHERE o.customer_id = c.id AND o.status <> 'cancelled') AS balance_due
     FROM customers c
     {$where}
     ORDER BY c.id DESC"
);
$stmt->execute($params);
$customers = $stmt->fetchAll();

$pageTitle = 'Customers';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">Customer Directory</h1>
    <p class="gs-page-subtitle">Manage client profiles, contacts, measurements, and order history (<?= count($customers) ?> found).</p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(url('customers/records.php')) ?>" class="btn btn-gs-outline"><i class="bi bi-folder2-open me-1"></i>Search &amp; Records</a>
    <a href="<?= e(url('customers/create.php')) ?>" class="btn btn-gs-gold"><i class="bi bi-person-plus me-1"></i>Add Customer</a>
  </div>
</div>

<div class="gs-card mb-3">
  <div class="gs-card-body py-3">
    <form method="get" class="row g-2 align-items-center">
      <div class="col-md-8 col-lg-6">
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-search"></i></span>
          <input type="text" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Search by name, mobile/WhatsApp number, or customer ID (e.g. GS-C-0001)...">
        </div>
      </div>
      <div class="col-auto">
        <button type="submit" class="btn btn-gs-dark">Search</button>
        <?php if ($q !== ''): ?>
          <a href="<?= e(url('customers/index.php')) ?>" class="btn btn-gs-outline">Clear</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<div class="gs-card">
  <div class="table-responsive">
    <table class="gs-table">
      <thead>
        <tr>
          <th>Customer ID</th>
          <th>Full Name</th>
          <th>Contact</th>
          <th>Registered</th>
          <th class="text-center">Profiles</th>
          <th class="text-center">Orders</th>
          <th class="text-end">Balance Due</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$customers): ?>
          <tr><td colspan="8"><div class="gs-empty"><i class="bi bi-people"></i><div class="fw-semibold">No customers found</div><div class="small">Try adjusting your search or add a new customer.</div></div></td></tr>
        <?php else: foreach ($customers as $c):
          $wa = whatsapp_url($c['whatsapp_number'] ?: $c['mobile_number'], "Assalam-o-Alaikum {$c['full_name']}, greetings from " . get_settings()['business_name'] . '.');
        ?>
          <tr>
            <td><span class="fw-semibold small text-nowrap"><?= e($c['customer_code']) ?></span></td>
            <td>
              <div class="d-flex align-items-center gap-2">
                <span class="gs-avatar" style="width:34px;height:34px;font-size:.72rem;"><?= e(initials($c['full_name'])) ?></span>
                <div>
                  <a href="<?= e(url('customers/view.php?id=' . (int)$c['id'])) ?>" class="fw-semibold d-block lh-sm"><?= e($c['full_name']) ?></a>
                  <?php if ($c['email']): ?><span class="small text-muted"><?= e($c['email']) ?></span><?php endif; ?>
                </div>
              </div>
            </td>
            <td class="small text-nowrap">
              <div><i class="bi bi-telephone me-1 text-muted"></i><?= e($c['mobile_number']) ?></div>
              <?php if ($c['whatsapp_number']): ?><div class="text-success"><i class="bi bi-whatsapp me-1"></i><?= e($c['whatsapp_number']) ?></div><?php endif; ?>
            </td>
            <td class="small text-muted text-nowrap"><?= e(fmt_date($c['registered_at'])) ?></td>
            <td class="text-center"><a href="<?= e(url('measurements/history.php?customer_id=' . (int)$c['id'])) ?>" class="gs-badge badge-status-progress"><?= (int)$c['measure_count'] ?></a></td>
            <td class="text-center"><span class="gs-badge badge-status-delivered"><?= (int)$c['total_orders'] ?></span></td>
            <td class="text-end tabular-nums fw-semibold <?= (float)$c['balance_due'] > 0 ? 'text-danger' : 'text-success' ?>">
              <?= (float)$c['balance_due'] > 0 ? e(money_short($c['balance_due'])) : 'Clear' ?>
            </td>
            <td class="text-end text-nowrap">
              <?php if ($wa): ?>
                <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-gs-wa py-1 px-2" title="WhatsApp"><i class="bi bi-whatsapp"></i></a>
              <?php endif; ?>
              <a href="<?= e(url('customers/view.php?id=' . (int)$c['id'])) ?>" class="btn btn-sm btn-gs-outline py-1 px-2" title="View Profile"><i class="bi bi-eye"></i></a>
              <a href="<?= e(url('measurements/create.php?customer_id=' . (int)$c['id'])) ?>" class="btn btn-sm btn-gs-outline py-1 px-2" title="Add Measurement"><i class="bi bi-rulers"></i></a>
              <a href="<?= e(url('customers/edit.php?id=' . (int)$c['id'])) ?>" class="btn btn-sm btn-gs-outline py-1 px-2" title="Edit"><i class="bi bi-pencil"></i></a>
              <?php if (has_role(['super_admin', 'manager'])): ?>
                <button type="button" class="btn btn-sm btn-outline-danger rounded-3 py-1 px-2"
                        data-confirm-action="<?= e(url('customers/delete.php')) ?>"
                        data-confirm-id="<?= (int)$c['id'] ?>"
                        data-confirm-title="Delete Customer"
                        data-confirm-message="Delete <?= e($c['full_name']) ?> (<?= e($c['customer_code']) ?>)? Customers with existing orders or payments cannot be deleted to preserve billing integrity."
                        data-confirm-btn="Delete Customer">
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
