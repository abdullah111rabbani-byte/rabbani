<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM customers WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$customer = $stmt->fetch();
if (!$customer) {
    flash('danger', 'Customer not found.');
    redirect('customers/index.php');
}

// Summary stats
$statStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_orders,
        SUM(CASE WHEN status IN ('pending','in_progress') THEN 1 ELSE 0 END) AS active_orders,
        SUM(CASE WHEN status = 'ready' THEN 1 ELSE 0 END) AS ready_orders,
        SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) AS delivered_orders,
        COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total_amount ELSE 0 END), 0) AS total_spent,
        COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN balance_due ELSE 0 END), 0) AS total_due
     FROM orders WHERE customer_id = ?"
);
$statStmt->execute([$id]);
$stats = $statStmt->fetch() ?: [];

$mStmt = $pdo->prepare('SELECT * FROM customer_measurements WHERE customer_id = ? ORDER BY measured_date DESC, id DESC');
$mStmt->execute([$id]);
$measurements = $mStmt->fetchAll();

$oStmt = $pdo->prepare('SELECT * FROM orders WHERE customer_id = ? ORDER BY id DESC');
$oStmt->execute([$id]);
$orders = $oStmt->fetchAll();

$pStmt = $pdo->prepare(
    'SELECT p.*, o.order_code FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.customer_id = ? ORDER BY p.payment_date DESC, p.id DESC'
);
$pStmt->execute([$id]);
$payments = $pStmt->fetchAll();

$wa = whatsapp_url($customer['whatsapp_number'] ?: $customer['mobile_number'], "Assalam-o-Alaikum {$customer['full_name']}, greetings from " . get_settings()['business_name'] . '.');

$pageTitle = $customer['full_name'] . ' — Customer Profile';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div class="d-flex align-items-center gap-3">
    <div class="gs-avatar gs-avatar-lg"><?= e(initials($customer['full_name'])) ?></div>
    <div>
      <div class="gs-eyebrow"><?= e($customer['customer_code']) ?></div>
      <h1 class="gs-page-title"><?= e($customer['full_name']) ?></h1>
      <p class="gs-page-subtitle mb-0">Client since <?= e(fmt_date($customer['registered_at'])) ?></p>
    </div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($wa): ?>
      <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-gs-wa"><i class="bi bi-whatsapp me-1"></i>WhatsApp</a>
    <?php endif; ?>
    <a href="<?= e(url('measurements/create.php?customer_id=' . $id)) ?>" class="btn btn-gs-outline"><i class="bi bi-rulers me-1"></i>New Measurement</a>
    <a href="<?= e(url('orders/create.php?customer_id=' . $id)) ?>" class="btn btn-gs-gold"><i class="bi bi-plus-circle me-1"></i>New Suit Order</a>
    <a href="<?= e(url('customers/edit.php?id=' . $id)) ?>" class="btn btn-gs-dark"><i class="bi bi-pencil me-1"></i>Edit</a>
  </div>
</div>

<!-- KPIs -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><div class="gs-kpi"><div class="gs-kpi-label">Total Orders</div><div class="gs-kpi-value"><?= (int)($stats['total_orders'] ?? 0) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="gs-kpi"><div class="gs-kpi-label">Pending / Active</div><div class="gs-kpi-value"><?= (int)($stats['active_orders'] ?? 0) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="gs-kpi"><div class="gs-kpi-label">Delivered</div><div class="gs-kpi-value"><?= (int)($stats['delivered_orders'] ?? 0) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="gs-kpi"><div class="gs-kpi-label">Pending Balance</div><div class="gs-kpi-value <?= (float)($stats['total_due'] ?? 0) > 0 ? 'text-danger' : 'text-success' ?>"><?= e(money_short($stats['total_due'] ?? 0)) ?></div></div></div>
</div>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="gs-card mb-4">
      <div class="gs-card-header"><h5 class="gs-card-title">Contact Details</h5></div>
      <div class="gs-card-body small">
        <div class="mb-2"><span class="text-muted d-block">Mobile</span><strong class="fs-6"><?= e($customer['mobile_number']) ?></strong></div>
        <div class="mb-2"><span class="text-muted d-block">WhatsApp</span><strong><?= e($customer['whatsapp_number'] ?: '—') ?></strong></div>
        <div class="mb-2"><span class="text-muted d-block">Email</span><strong><?= e($customer['email'] ?: '—') ?></strong></div>
        <div class="mb-2"><span class="text-muted d-block">Address</span><span><?= nl2br(e($customer['address'] ?: '—')) ?></span></div>
        <div class="mb-2"><span class="text-muted d-block">City</span><strong><?= e($customer['city'] ?: '—') ?></strong></div>
        <div class="mb-0"><span class="text-muted d-block">Notes / Preferences</span><span><?= nl2br(e($customer['notes'] ?: '—')) ?></span></div>
      </div>
    </div>

    <div class="gs-card">
      <div class="gs-card-header">
        <h5 class="gs-card-title">Measurement Profiles (<?= count($measurements) ?>)</h5>
        <a href="<?= e(url('measurements/history.php?customer_id=' . $id)) ?>" class="small fw-semibold">Compare →</a>
      </div>
      <div class="gs-card-body d-flex flex-column gap-2">
        <?php if (!$measurements): ?>
          <div class="text-muted small text-center py-3">No measurement profiles saved yet.</div>
        <?php else: foreach ($measurements as $m): ?>
          <div class="gs-measure-box">
            <div class="d-flex justify-content-between align-items-start gap-2">
              <div>
                <div class="fw-semibold"><?= e($m['profile_name']) ?></div>
                <div class="small text-muted"><?= e($m['garment_category']) ?> · <?= e(fmt_date($m['measured_date'])) ?> (<?= e($m['unit']) ?>)</div>
              </div>
              <div class="d-flex gap-1">
                <a href="<?= e(url('measurements/print.php?id=' . (int)$m['id'])) ?>" target="_blank" class="btn btn-sm btn-gs-outline py-0 px-2" title="Print Sheet"><i class="bi bi-printer"></i></a>
                <a href="<?= e(url('measurements/edit.php?id=' . (int)$m['id'])) ?>" class="btn btn-sm btn-gs-outline py-0 px-2" title="Edit"><i class="bi bi-pencil"></i></a>
              </div>
            </div>
            <div class="mt-2 small text-muted">
              L: <strong><?= e($m['length'] ?? '—') ?></strong> · Sh: <strong><?= e($m['shoulder'] ?? '—') ?></strong> · Ch: <strong><?= e($m['chest'] ?? '—') ?></strong> · Slv: <strong><?= e($m['sleeves'] ?? '—') ?></strong>
            </div>
            <div class="mt-2">
              <a href="<?= e(url('orders/create.php?customer_id=' . $id . '&measurement_id=' . (int)$m['id'])) ?>" class="btn btn-sm btn-gs-gold py-1 px-2">Reuse for New Order</a>
            </div>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="gs-card mb-4">
      <div class="gs-card-header"><h5 class="gs-card-title">Order History</h5></div>
      <div class="table-responsive">
        <table class="gs-table">
          <thead><tr><th>Order</th><th>Suit Type</th><th>Delivery</th><th class="text-end">Total</th><th class="text-end">Balance</th><th>Status</th></tr></thead>
          <tbody>
            <?php if (!$orders): ?>
              <tr><td colspan="6" class="text-center text-muted py-4">No orders placed by this customer yet.</td></tr>
            <?php else: foreach ($orders as $o): ?>
              <tr>
                <td><a href="<?= e(url('orders/view.php?id=' . (int)$o['id'])) ?>" class="fw-semibold"><?= e($o['order_code']) ?></a><div class="small text-muted"><?= e(fmt_date($o['order_date'])) ?></div></td>
                <td><?= e($o['suit_type']) ?> ×<?= (int)$o['quantity'] ?></td>
                <td class="small text-nowrap"><?= e(fmt_date($o['delivery_date'])) ?></td>
                <td class="text-end tabular-nums"><?= e(money_short($o['total_amount'])) ?></td>
                <td class="text-end tabular-nums fw-semibold <?= (float)$o['balance_due'] > 0 ? 'text-danger' : 'text-success' ?>"><?= e(money_short($o['balance_due'])) ?></td>
                <td><?= order_status_badge($o['status'], is_order_overdue($o)) ?></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="gs-card">
      <div class="gs-card-header"><h5 class="gs-card-title">Payment History</h5></div>
      <div class="table-responsive">
        <table class="gs-table">
          <thead><tr><th>Payment</th><th>Order</th><th>Method</th><th>Date</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
          <tbody>
            <?php if (!$payments): ?>
              <tr><td colspan="6" class="text-center text-muted py-4">No payments recorded yet.</td></tr>
            <?php else: foreach ($payments as $p): ?>
              <tr>
                <td class="fw-semibold small"><?= e($p['payment_code']) ?></td>
                <td><a href="<?= e(url('orders/view.php?id=' . (int)$p['order_id'])) ?>"><?= e($p['order_code']) ?></a></td>
                <td class="small"><?= e($p['payment_method']) ?></td>
                <td class="small text-muted text-nowrap"><?= e(fmt_datetime($p['payment_date'])) ?></td>
                <td class="text-end tabular-nums fw-semibold <?= $p['status'] === 'voided' ? 'text-decoration-line-through text-muted' : '' ?>"><?= e(money($p['amount'])) ?></td>
                <td><span class="gs-badge <?= $p['status'] === 'completed' ? 'badge-pay-paid' : 'badge-status-cancelled' ?>"><?= e(ucfirst($p['status'])) ?></span></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
