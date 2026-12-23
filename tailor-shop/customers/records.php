<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pdo = db();

$q = trim((string)($_GET['q'] ?? ''));
$customerId = (int)($_GET['customer_id'] ?? 0);
$status = trim((string)($_GET['status'] ?? ''));
$from = trim((string)($_GET['from'] ?? ''));
$to = trim((string)($_GET['to'] ?? ''));

$allCustomers = $pdo->query('SELECT id, customer_code, full_name, mobile_number FROM customers ORDER BY full_name ASC')->fetchAll();

// Filtered Customer Records summary
$cWhere = [];
$cParams = [];
if ($q !== '') {
    $like = '%' . $q . '%';
    $cWhere[] = '(c.full_name LIKE ? OR c.mobile_number LIKE ? OR c.customer_code LIKE ? OR EXISTS (SELECT 1 FROM orders ox WHERE ox.customer_id = c.id AND ox.order_code LIKE ?))';
    array_push($cParams, $like, $like, $like, $like);
}
if ($customerId > 0) {
    $cWhere[] = 'c.id = ?';
    $cParams[] = $customerId;
}
if ($status !== '' && array_key_exists($status, order_statuses())) {
    $cWhere[] = 'EXISTS (SELECT 1 FROM orders os WHERE os.customer_id = c.id AND os.status = ?)';
    $cParams[] = $status;
}
if ($from !== '' && is_valid_date($from)) {
    $cWhere[] = 'EXISTS (SELECT 1 FROM orders ofr WHERE ofr.customer_id = c.id AND ofr.order_date >= ?)';
    $cParams[] = $from;
}
if ($to !== '' && is_valid_date($to)) {
    $cWhere[] = 'EXISTS (SELECT 1 FROM orders oto WHERE oto.customer_id = c.id AND oto.order_date <= ?)';
    $cParams[] = $to;
}
$whereSql = $cWhere ? 'WHERE ' . implode(' AND ', $cWhere) : '';

$stmt = $pdo->prepare(
    "SELECT c.*,
        (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS total_orders,
        (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.status IN ('pending','in_progress','ready')) AS pending_orders,
        (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.status = 'delivered') AS delivered_orders,
        (SELECT COUNT(*) FROM customer_measurements m WHERE m.customer_id = c.id) AS total_measurements,
        (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.customer_id = c.id AND p.status = 'completed') AS total_paid,
        (SELECT COALESCE(SUM(o.balance_due), 0) FROM orders o WHERE o.customer_id = c.id AND o.status <> 'cancelled') AS balance_due
     FROM customers c
     {$whereSql}
     ORDER BY c.full_name ASC"
);
$stmt->execute($cParams);
$records = $stmt->fetchAll();

// Matching orders ledger below
$oWhere = [];
$oParams = [];
if ($q !== '') {
    $like = '%' . $q . '%';
    $oWhere[] = '(c.full_name LIKE ? OR c.mobile_number LIKE ? OR c.customer_code LIKE ? OR o.order_code LIKE ? OR o.suit_type LIKE ?)';
    array_push($oParams, $like, $like, $like, $like, $like);
}
if ($customerId > 0) { $oWhere[] = 'o.customer_id = ?'; $oParams[] = $customerId; }
if ($status !== '' && array_key_exists($status, order_statuses())) { $oWhere[] = 'o.status = ?'; $oParams[] = $status; }
if ($from !== '' && is_valid_date($from)) { $oWhere[] = 'o.order_date >= ?'; $oParams[] = $from; }
if ($to !== '' && is_valid_date($to)) { $oWhere[] = 'o.order_date <= ?'; $oParams[] = $to; }
$oWhereSql = $oWhere ? 'WHERE ' . implode(' AND ', $oWhere) : '';

$oStmt = $pdo->prepare(
    "SELECT o.*, c.customer_code, c.full_name, c.mobile_number
     FROM orders o JOIN customers c ON c.id = o.customer_id
     {$oWhereSql}
     ORDER BY o.order_date DESC, o.id DESC LIMIT 60"
);
$oStmt->execute($oParams);
$matchedOrders = $oStmt->fetchAll();

$pageTitle = 'Customer Search & Records';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">Customer Search &amp; Records</h1>
    <p class="gs-page-subtitle">Unified history lookup across customers, measurements, orders, and payments.</p>
  </div>
  <a href="<?= e(url('customers/create.php')) ?>" class="btn btn-gs-gold"><i class="bi bi-person-plus me-1"></i>Add Customer</a>
</div>

<div class="gs-card mb-4">
  <div class="gs-card-body">
    <form method="get" class="row g-3 align-items-end">
      <div class="col-md-4">
        <label class="form-label">Search Keyword</label>
        <input type="text" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Name, phone, customer ID, or order ID...">
      </div>
      <div class="col-md-3">
        <label class="form-label">Customer</label>
        <select name="customer_id" class="form-select">
          <option value="0">All Customers</option>
          <?php foreach ($allCustomers as $ac): ?>
            <option value="<?= (int)$ac['id'] ?>" <?= $customerId === (int)$ac['id'] ? 'selected' : '' ?>>
              <?= e($ac['full_name'] . ' (' . $ac['customer_code'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label">Order Status</label>
        <select name="status" class="form-select">
          <option value="">All Statuses</option>
          <?php foreach (order_statuses() as $sk => $sm): ?>
            <option value="<?= e($sk) ?>" <?= $status === $sk ? 'selected' : '' ?>><?= e($sm['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-1.5" style="flex:0 0 auto;width:155px;">
        <label class="form-label">From Date</label>
        <input type="date" name="from" class="form-control" value="<?= e($from) ?>">
      </div>
      <div class="col-6 col-md-1.5" style="flex:0 0 auto;width:155px;">
        <label class="form-label">To Date</label>
        <input type="date" name="to" class="form-control" value="<?= e($to) ?>">
      </div>
      <div class="col-auto">
        <button type="submit" class="btn btn-gs-dark"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="<?= e(url('customers/records.php')) ?>" class="btn btn-gs-outline">Reset</a>
      </div>
    </form>
  </div>
</div>

<div class="gs-card mb-4">
  <div class="gs-card-header">
    <h5 class="gs-card-title">Customer Summary Records (<?= count($records) ?>)</h5>
  </div>
  <div class="table-responsive">
    <table class="gs-table">
      <thead>
        <tr>
          <th>Customer</th>
          <th>Contact</th>
          <th class="text-center">Total Orders</th>
          <th class="text-center">Pending</th>
          <th class="text-center">Delivered</th>
          <th class="text-center">Measurements</th>
          <th class="text-end">Total Paid</th>
          <th class="text-end">Balance</th>
          <th class="text-end">Open</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$records): ?>
          <tr><td colspan="9" class="text-center text-muted py-4">No matching customer records found.</td></tr>
        <?php else: foreach ($records as $r): ?>
          <tr>
            <td>
              <a href="<?= e(url('customers/view.php?id=' . (int)$r['id'])) ?>" class="fw-semibold d-block"><?= e($r['full_name']) ?></a>
              <span class="small text-muted"><?= e($r['customer_code']) ?></span>
            </td>
            <td class="small text-nowrap"><?= e($r['mobile_number']) ?></td>
            <td class="text-center fw-semibold"><?= (int)$r['total_orders'] ?></td>
            <td class="text-center"><span class="gs-badge badge-status-pending"><?= (int)$r['pending_orders'] ?></span></td>
            <td class="text-center"><span class="gs-badge badge-status-delivered"><?= (int)$r['delivered_orders'] ?></span></td>
            <td class="text-center"><a href="<?= e(url('measurements/history.php?customer_id=' . (int)$r['id'])) ?>"><?= (int)$r['total_measurements'] ?> profiles</a></td>
            <td class="text-end tabular-nums text-success"><?= e(money_short($r['total_paid'])) ?></td>
            <td class="text-end tabular-nums fw-semibold <?= (float)$r['balance_due'] > 0 ? 'text-danger' : 'text-muted' ?>"><?= e(money_short($r['balance_due'])) ?></td>
            <td class="text-end text-nowrap">
              <a href="<?= e(url('customers/view.php?id=' . (int)$r['id'])) ?>" class="btn btn-sm btn-gs-outline py-1 px-2">Profile</a>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="gs-card">
  <div class="gs-card-header"><h5 class="gs-card-title">Matching Orders (<?= count($matchedOrders) ?>)</h5></div>
  <div class="table-responsive">
    <table class="gs-table">
      <thead><tr><th>Order</th><th>Customer</th><th>Suit Type</th><th>Order Date</th><th>Delivery</th><th class="text-end">Total</th><th>Payment</th><th>Status</th></tr></thead>
      <tbody>
        <?php if (!$matchedOrders): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">No orders match these filters.</td></tr>
        <?php else: foreach ($matchedOrders as $mo): ?>
          <tr>
            <td><a href="<?= e(url('orders/view.php?id=' . (int)$mo['id'])) ?>" class="fw-semibold"><?= e($mo['order_code']) ?></a></td>
            <td><?= e($mo['full_name']) ?><div class="small text-muted"><?= e($mo['mobile_number']) ?></div></td>
            <td><?= e($mo['suit_type']) ?> ×<?= (int)$mo['quantity'] ?></td>
            <td class="small text-nowrap"><?= e(fmt_date($mo['order_date'])) ?></td>
            <td class="small text-nowrap"><?= e(fmt_date($mo['delivery_date'])) ?></td>
            <td class="text-end tabular-nums"><?= e(money_short($mo['total_amount'])) ?></td>
            <td><?= payment_status_badge($mo['payment_status']) ?></td>
            <td><?= order_status_badge($mo['status'], is_order_overdue($mo)) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
