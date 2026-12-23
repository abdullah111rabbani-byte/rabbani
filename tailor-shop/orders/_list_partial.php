<?php
declare(strict_types=1);
/**
 * Shared order list renderer used by index, pending, in_progress, ready, and delivered pages.
 * Expects: $fixedStatus (string|null), $pageHeading, $pageSubheading
 */
$pdo = db();
$settings = get_settings();
$today = date('Y-m-d');

$q = trim((string)($_GET['q'] ?? ''));
$filter = trim((string)($_GET['filter'] ?? ''));
$statusFilter = $fixedStatus !== null ? $fixedStatus : trim((string)($_GET['status'] ?? ''));
$from = trim((string)($_GET['from'] ?? ''));
$to = trim((string)($_GET['to'] ?? ''));

$where = [];
$params = [];

if ($statusFilter !== '' && array_key_exists($statusFilter, order_statuses())) {
    $where[] = 'o.status = ?';
    $params[] = $statusFilter;
}
if ($filter === 'overdue') {
    $where[] = "o.status IN ('pending','in_progress','ready') AND o.delivery_date < ?";
    $params[] = $today;
} elseif ($filter === 'upcoming') {
    $where[] = "o.status IN ('pending','in_progress','ready') AND o.delivery_date BETWEEN ? AND ?";
    $params[] = $today;
    $params[] = date('Y-m-d', strtotime('+7 days'));
} elseif ($filter === 'today') {
    $where[] = 'o.order_date = ?';
    $params[] = $today;
}
if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(o.order_code LIKE ? OR c.full_name LIKE ? OR c.mobile_number LIKE ? OR c.customer_code LIKE ? OR o.suit_type LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($from !== '' && is_valid_date($from)) {
    $where[] = 'o.order_date >= ?';
    $params[] = $from;
}
if ($to !== '' && is_valid_date($to)) {
    $where[] = 'o.order_date <= ?';
    $params[] = $to;
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare(
    "SELECT o.*, c.customer_code, c.full_name, c.mobile_number, c.whatsapp_number,
        (SELECT r.id FROM receipts r WHERE r.order_id = o.id ORDER BY r.id DESC LIMIT 1) AS receipt_id
     FROM orders o
     JOIN customers c ON c.id = o.customer_id
     {$whereSql}
     ORDER BY
        CASE WHEN o.status IN ('pending','in_progress','ready') AND o.delivery_date < ? THEN 0 ELSE 1 END,
        o.delivery_date ASC, o.id DESC"
);
$stmt->execute(array_merge($params, [$today]));
$orders = $stmt->fetchAll();

// Tab counters
$cntRow = $pdo->prepare(
    "SELECT
        COUNT(*) AS all_cnt,
        SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN status='in_progress' THEN 1 ELSE 0 END) AS in_progress,
        SUM(CASE WHEN status='ready' THEN 1 ELSE 0 END) AS ready,
        SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END) AS delivered,
        SUM(CASE WHEN status IN ('pending','in_progress','ready') AND delivery_date < ? THEN 1 ELSE 0 END) AS overdue
     FROM orders"
);
$cntRow->execute([$today]);
$cnt = $cntRow->fetch() ?: [];

$pageTitle = $pageHeading;
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title"><?= e($pageHeading) ?></h1>
    <p class="gs-page-subtitle"><?= e($pageSubheading) ?> (<?= count($orders) ?> orders shown).</p>
  </div>
  <a href="<?= e(url('orders/create.php')) ?>" class="btn btn-gs-gold"><i class="bi bi-plus-circle me-1"></i>New Suit Order</a>
</div>

<!-- Navigation Tabs -->
<div class="gs-tabs mb-3">
  <a href="<?= e(url('orders/index.php')) ?>" class="gs-tab <?= ($fixedStatus === null && $filter === '' && $statusFilter === '') ? 'active' : '' ?>">All <span class="tab-count"><?= (int)($cnt['all_cnt'] ?? 0) ?></span></a>
  <a href="<?= e(url('orders/pending.php')) ?>" class="gs-tab <?= $fixedStatus === 'pending' ? 'active' : '' ?>">Pending <span class="tab-count"><?= (int)($cnt['pending'] ?? 0) ?></span></a>
  <a href="<?= e(url('orders/in_progress.php')) ?>" class="gs-tab <?= $fixedStatus === 'in_progress' ? 'active' : '' ?>">In Progress <span class="tab-count"><?= (int)($cnt['in_progress'] ?? 0) ?></span></a>
  <a href="<?= e(url('orders/ready.php')) ?>" class="gs-tab <?= $fixedStatus === 'ready' ? 'active' : '' ?>">Ready <span class="tab-count"><?= (int)($cnt['ready'] ?? 0) ?></span></a>
  <a href="<?= e(url('orders/delivered.php')) ?>" class="gs-tab <?= $fixedStatus === 'delivered' ? 'active' : '' ?>">Delivered <span class="tab-count"><?= (int)($cnt['delivered'] ?? 0) ?></span></a>
  <a href="<?= e(url('orders/index.php?filter=overdue')) ?>" class="gs-tab <?= $filter === 'overdue' ? 'active' : '' ?> text-danger"><i class="bi bi-exclamation-triangle"></i> Overdue <span class="tab-count"><?= (int)($cnt['overdue'] ?? 0) ?></span></a>
</div>

<!-- Filter Bar -->
<div class="gs-card mb-3">
  <div class="gs-card-body py-3">
    <form method="get" class="row g-2 align-items-end">
      <?php if ($filter !== ''): ?><input type="hidden" name="filter" value="<?= e($filter) ?>"><?php endif; ?>
      <div class="col-md-5">
        <label class="form-label">Search</label>
        <input type="text" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Order ID, customer name, phone, or suit type...">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label">From</label>
        <input type="date" name="from" class="form-control" value="<?= e($from) ?>">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label">To</label>
        <input type="date" name="to" class="form-control" value="<?= e($to) ?>">
      </div>
      <div class="col-auto">
        <button type="submit" class="btn btn-gs-dark">Filter</button>
        <a href="<?= e($_SERVER['SCRIPT_NAME'] ?? url('orders/index.php')) ?>" class="btn btn-gs-outline">Reset</a>
      </div>
    </form>
  </div>
</div>

<!-- Orders Table -->
<div class="gs-card">
  <div class="table-responsive">
    <table class="gs-table">
      <thead>
        <tr>
          <th>Order ID</th>
          <th>Customer</th>
          <th>Suit &amp; Qty</th>
          <th>Delivery Date</th>
          <th class="text-end">Total</th>
          <th class="text-end">Balance</th>
          <th>Status</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$orders): ?>
          <tr><td colspan="8"><div class="gs-empty"><i class="bi bi-bag"></i><div class="fw-semibold">No orders found</div><div class="small">Create a new suit order or adjust your filter criteria.</div></div></td></tr>
        <?php else: foreach ($orders as $o):
          $overdue = is_order_overdue($o);
          $msgText = $o['status'] === 'ready'
            ? "Assalam-o-Alaikum {$o['full_name']}, your suit order {$o['order_code']} at {$settings['business_name']} is ready for pickup." . ((float)$o['balance_due'] > 0 ? ' Remaining balance: ' . money($o['balance_due']) . '.' : '')
            : "Assalam-o-Alaikum {$o['full_name']}, update from {$settings['business_name']} regarding order {$o['order_code']} (due " . fmt_date($o['delivery_date']) . ').';
          $wa = whatsapp_url($o['whatsapp_number'] ?: $o['mobile_number'], $msgText);
        ?>
          <tr class="<?= $overdue ? 'row-overdue' : '' ?>">
            <td>
              <a href="<?= e(url('orders/view.php?id=' . (int)$o['id'])) ?>" class="fw-semibold text-nowrap"><?= e($o['order_code']) ?></a>
              <div class="small text-muted"><?= e(fmt_date($o['order_date'])) ?></div>
            </td>
            <td>
              <a href="<?= e(url('customers/view.php?id=' . (int)$o['customer_id'])) ?>" class="fw-medium d-block"><?= e($o['full_name']) ?></a>
              <span class="small text-muted"><?= e($o['mobile_number']) ?></span>
            </td>
            <td>
              <div class="fw-medium"><?= e($o['suit_type']) ?></div>
              <div class="small text-muted">Qty: <?= (int)$o['quantity'] ?></div>
            </td>
            <td class="text-nowrap small <?= $overdue ? 'text-danger fw-bold' : '' ?>">
              <?= e(fmt_date($o['delivery_date'])) ?>
              <?php if ($overdue): ?>
                <div class="small"><i class="bi bi-exclamation-triangle-fill"></i> <?= (int)((strtotime($today) - strtotime($o['delivery_date'])) / 86400) ?>d late</div>
              <?php endif; ?>
            </td>
            <td class="text-end tabular-nums">
              <?= e(money_short($o['total_amount'])) ?>
              <div class="mt-1"><?= payment_status_badge($o['payment_status']) ?></div>
            </td>
            <td class="text-end tabular-nums fw-semibold <?= (float)$o['balance_due'] > 0 ? 'text-danger' : 'text-success' ?>">
              <?= (float)$o['balance_due'] > 0 ? e(money_short($o['balance_due'])) : 'Paid' ?>
            </td>
            <td>
              <?= order_status_badge($o['status'], $overdue) ?>
              <?php if ($o['status'] !== 'cancelled'): ?>
                <form method="post" action="<?= e(url('orders/status.php')) ?>" class="mt-1">
                  <?= csrf_field() ?>
                  <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                  <input type="hidden" name="redirect" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
                  <select name="status" class="form-select form-select-sm py-0" style="width:128px;font-size:.74rem;" onchange="this.form.submit()" aria-label="Change order status">
                    <?php foreach (order_statuses() as $sk => $sm): ?>
                      <option value="<?= e($sk) ?>" <?= $o['status'] === $sk ? 'selected' : '' ?>><?= e($sm['label']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>
              <?php endif; ?>
            </td>
            <td class="text-end text-nowrap">
              <?php if ($wa): ?>
                <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-gs-wa py-1 px-2" title="WhatsApp Reminder"><i class="bi bi-whatsapp"></i></a>
              <?php endif; ?>
              <?php if ((float)$o['balance_due'] > 0 && $o['status'] !== 'cancelled'): ?>
                <a href="<?= e(url('payments/create.php?order_id=' . (int)$o['id'])) ?>" class="btn btn-sm btn-gs-gold py-1 px-2" title="Record Payment"><i class="bi bi-cash"></i></a>
              <?php endif; ?>
              <?php if (!empty($o['receipt_id'])): ?>
                <a href="<?= e(url('receipts/view.php?id=' . (int)$o['receipt_id'])) ?>" class="btn btn-sm btn-gs-outline py-1 px-2" title="View Receipt"><i class="bi bi-receipt"></i></a>
              <?php endif; ?>
              <a href="<?= e(url('orders/view.php?id=' . (int)$o['id'])) ?>" class="btn btn-sm btn-gs-outline py-1 px-2" title="Open Order"><i class="bi bi-eye"></i></a>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
