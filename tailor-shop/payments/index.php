<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pdo = db();
$settings = get_settings();

$today = date('Y-m-d');
$monthStart = date('Y-m-01');

// Live collection KPIs strictly from completed payments
$dailyStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'completed' AND DATE(payment_date) = ?");
$dailyStmt->execute([$today]);
$dailyCollection = (float)$dailyStmt->fetchColumn();

$monthlyStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'completed' AND DATE(payment_date) >= ?");
$monthlyStmt->execute([$monthStart]);
$monthlyCollection = (float)$monthlyStmt->fetchColumn();

$totalCollected = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'completed'")->fetchColumn();
$totalOutstanding = (float)$pdo->query("SELECT COALESCE(SUM(balance_due), 0) FROM orders WHERE status <> 'cancelled'")->fetchColumn();

// Filters
$q = trim((string)($_GET['q'] ?? ''));
$method = trim((string)($_GET['method'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));
$from = trim((string)($_GET['from'] ?? ''));
$to = trim((string)($_GET['to'] ?? ''));

$where = [];
$params = [];
if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(p.payment_code LIKE ? OR o.order_code LIKE ? OR c.full_name LIKE ? OR c.mobile_number LIKE ? OR p.reference_number LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($method !== '') {
    $where[] = 'p.payment_method = ?';
    $params[] = $method;
}
if (in_array($status, ['completed', 'voided'], true)) {
    $where[] = 'p.status = ?';
    $params[] = $status;
}
if ($from !== '' && is_valid_date($from)) {
    $where[] = 'DATE(p.payment_date) >= ?';
    $params[] = $from;
}
if ($to !== '' && is_valid_date($to)) {
    $where[] = 'DATE(p.payment_date) <= ?';
    $params[] = $to;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare(
    "SELECT p.*, o.order_code, c.full_name, c.customer_code, u.full_name AS receiver_name
     FROM payments p
     JOIN orders o ON o.id = p.order_id
     JOIN customers c ON c.id = p.customer_id
     LEFT JOIN users u ON u.id = p.received_by
     {$whereSql}
     ORDER BY p.payment_date DESC, p.id DESC"
);
$stmt->execute($params);
$payments = $stmt->fetchAll();

$filteredTotal = 0.0;
foreach ($payments as $row) {
    if ($row['status'] === 'completed') $filteredTotal += (float)$row['amount'];
}

$pageTitle = 'Payments & Collections';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">Payments &amp; Collections</h1>
    <p class="gs-page-subtitle">Track advance, partial, and remaining payments with duplicate-submission protection.</p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(url('payments/outstanding.php')) ?>" class="btn btn-gs-outline"><i class="bi bi-hourglass-split me-1"></i>Outstanding Balances</a>
    <a href="<?= e(url('payments/create.php')) ?>" class="btn btn-gs-gold"><i class="bi bi-cash-stack me-1"></i>Record Payment</a>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3"><div class="gs-kpi"><div class="d-flex justify-content-between"><div><div class="gs-kpi-label">Daily Collection</div><div class="gs-kpi-value"><?= e(money_short($dailyCollection)) ?></div></div><span class="gs-kpi-icon gold"><i class="bi bi-calendar-day"></i></span></div></div></div>
  <div class="col-6 col-xl-3"><div class="gs-kpi"><div class="d-flex justify-content-between"><div><div class="gs-kpi-label">Monthly Collection</div><div class="gs-kpi-value"><?= e(money_short($monthlyCollection)) ?></div></div><span class="gs-kpi-icon green"><i class="bi bi-calendar-month"></i></span></div></div></div>
  <div class="col-6 col-xl-3"><div class="gs-kpi"><div class="d-flex justify-content-between"><div><div class="gs-kpi-label">Total Collected</div><div class="gs-kpi-value"><?= e(money_short($totalCollected)) ?></div></div><span class="gs-kpi-icon blue"><i class="bi bi-wallet2"></i></span></div></div></div>
  <div class="col-6 col-xl-3"><div class="gs-kpi"><div class="d-flex justify-content-between"><div><div class="gs-kpi-label">Pending Balances</div><div class="gs-kpi-value text-danger"><?= e(money_short($totalOutstanding)) ?></div></div><span class="gs-kpi-icon red"><i class="bi bi-exclamation-circle"></i></span></div></div></div>
</div>

<div class="gs-card mb-3">
  <div class="gs-card-body py-3">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-md-3">
        <label class="form-label">Search</label>
        <input type="text" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Pay #, order #, customer, ref...">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label">Method</label>
        <select name="method" class="form-select">
          <option value="">All Methods</option>
          <?php foreach ($settings['payment_methods_list'] as $pm): ?>
            <option value="<?= e($pm) ?>" <?= $method === $pm ? 'selected' : '' ?>><?= e($pm) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label">Status</label>
        <select name="status" class="form-select">
          <option value="">All</option>
          <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Completed</option>
          <option value="voided" <?= $status === 'voided' ? 'selected' : '' ?>>Voided</option>
        </select>
      </div>
      <div class="col-6 col-md-2"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="<?= e($from) ?>"></div>
      <div class="col-6 col-md-2"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="<?= e($to) ?>"></div>
      <div class="col-auto">
        <button type="submit" class="btn btn-gs-dark">Filter</button>
        <a href="<?= e(url('payments/index.php')) ?>" class="btn btn-gs-outline">Reset</a>
      </div>
    </form>
  </div>
</div>

<div class="gs-card">
  <div class="gs-card-header">
    <h5 class="gs-card-title">Payment Ledger (<?= count($payments) ?> records)</h5>
    <span class="small">Filtered Valid Total: <strong class="text-success tabular-nums"><?= e(money($filteredTotal)) ?></strong></span>
  </div>
  <div class="table-responsive">
    <table class="gs-table">
      <thead><tr><th>Payment #</th><th>Order</th><th>Customer</th><th>Type</th><th>Method</th><th>Date</th><th class="text-end">Amount</th><th>Status</th><th class="text-end">Action</th></tr></thead>
      <tbody>
        <?php if (!$payments): ?>
          <tr><td colspan="9" class="text-center text-muted py-4">No payments found matching filters.</td></tr>
        <?php else: foreach ($payments as $p): ?>
          <tr>
            <td class="fw-semibold small text-nowrap"><?= e($p['payment_code']) ?><?php if ($p['reference_number']): ?><div class="text-muted fw-normal">Ref: <?= e($p['reference_number']) ?></div><?php endif; ?></td>
            <td><a href="<?= e(url('orders/view.php?id=' . (int)$p['order_id'])) ?>" class="fw-semibold"><?= e($p['order_code']) ?></a></td>
            <td><a href="<?= e(url('customers/view.php?id=' . (int)$p['customer_id'])) ?>"><?= e($p['full_name']) ?></a></td>
            <td class="small text-capitalize"><?= e($p['payment_type']) ?></td>
            <td class="small"><?= e($p['payment_method']) ?></td>
            <td class="small text-muted text-nowrap"><?= e(fmt_datetime($p['payment_date'])) ?></td>
            <td class="text-end tabular-nums fw-semibold <?= $p['status'] === 'voided' ? 'text-decoration-line-through text-muted' : '' ?>"><?= e(money($p['amount'])) ?></td>
            <td>
              <span class="gs-badge <?= $p['status'] === 'completed' ? 'badge-pay-paid' : 'badge-status-cancelled' ?>"><?= e(ucfirst($p['status'])) ?></span>
              <?php if ($p['void_reason']): ?><div class="small text-muted"><?= e($p['void_reason']) ?></div><?php endif; ?>
            </td>
            <td class="text-end text-nowrap">
              <a href="<?= e(url('receipts/generate.php?order_id=' . (int)$p['order_id'] . '&payment_id=' . (int)$p['id'])) ?>" class="btn btn-sm btn-gs-outline py-1 px-2" title="View Receipt"><i class="bi bi-receipt"></i></a>
              <?php if ($p['status'] === 'completed' && has_role(['super_admin'])): ?>
                <button type="button" class="btn btn-sm btn-outline-danger py-1 px-2"
                        data-confirm-action="<?= e(url('payments/void.php')) ?>"
                        data-confirm-id="<?= (int)$p['id'] ?>"
                        data-confirm-title="Void Payment"
                        data-confirm-message="Void <?= e($p['payment_code']) ?> (<?= e(money($p['amount'])) ?>)? This keeps the record for auditing and updates the order balance."
                        data-confirm-require-reason="1"
                        data-confirm-btn="Void Payment">Void</button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
