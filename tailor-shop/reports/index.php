<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pdo = db();
$settings = get_settings();

$today = date('Y-m-d');
$from = is_valid_date((string)($_GET['from'] ?? '')) ? (string)$_GET['from'] : date('Y-m-01', strtotime('-5 months'));
$to = is_valid_date((string)($_GET['to'] ?? '')) ? (string)$_GET['to'] : $today;
$tab = in_array($_GET['tab'] ?? 'sales', ['sales', 'orders', 'customers', 'payments', 'outstanding'], true) ? $_GET['tab'] : 'sales';

// High-level sales KPIs
$dailySales = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status='completed' AND DATE(payment_date) = '{$today}'")->fetchColumn();
$monthlySales = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status='completed' AND DATE_FORMAT(payment_date,'%Y-%m') = '" . date('Y-m') . "'")->fetchColumn();
$yearlySales = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status='completed' AND YEAR(payment_date) = '" . date('Y') . "'")->fetchColumn();

$rangePayStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status='completed' AND DATE(payment_date) BETWEEN ? AND ?");
$rangePayStmt->execute([$from, $to]);
$rangeCollected = (float)$rangePayStmt->fetchColumn();

$rangeOrdStmt = $pdo->prepare(
    "SELECT COUNT(*) AS total,
            SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN status='in_progress' THEN 1 ELSE 0 END) AS in_progress,
            SUM(CASE WHEN status='ready' THEN 1 ELSE 0 END) AS ready,
            SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END) AS delivered,
            COALESCE(SUM(CASE WHEN status<>'cancelled' THEN total_amount ELSE 0 END), 0) AS billed,
            COALESCE(SUM(CASE WHEN status<>'cancelled' THEN balance_due ELSE 0 END), 0) AS outstanding
     FROM orders WHERE order_date BETWEEN ? AND ?"
);
$rangeOrdStmt->execute([$from, $to]);
$ordSummary = $rangeOrdStmt->fetch() ?: [];

// Method breakdown chart
$mStmt = $pdo->prepare(
    "SELECT payment_method, COALESCE(SUM(amount), 0) AS total, COUNT(*) AS cnt
     FROM payments WHERE status='completed' AND DATE(payment_date) BETWEEN ? AND ?
     GROUP BY payment_method ORDER BY total DESC"
);
$mStmt->execute([$from, $to]);
$byMethod = $mStmt->fetchAll();

// Monthly revenue series in date range
$tsStmt = $pdo->prepare(
    "SELECT DATE_FORMAT(payment_date, '%Y-%m') AS ym, COALESCE(SUM(amount), 0) AS total
     FROM payments WHERE status='completed' AND DATE(payment_date) BETWEEN ? AND ?
     GROUP BY ym ORDER BY ym ASC"
);
$tsStmt->execute([$from, $to]);
$series = $tsStmt->fetchAll();

// Tab data queries
$ordersReport = [];
$custReport = [];
$payReport = [];
$outReport = [];

if ($tab === 'orders') {
    $st = $pdo->prepare('SELECT o.*, c.full_name, c.customer_code, c.mobile_number FROM orders o JOIN customers c ON c.id = o.customer_id WHERE o.order_date BETWEEN ? AND ? ORDER BY o.order_date DESC, o.id DESC');
    $st->execute([$from, $to]);
    $ordersReport = $st->fetchAll();
} elseif ($tab === 'customers') {
    $custReport = $pdo->prepare(
        "SELECT c.*,
            (SELECT COUNT(*) FROM orders o WHERE o.customer_id=c.id AND o.order_date BETWEEN ? AND ?) AS period_orders,
            (SELECT COALESCE(SUM(o.total_amount),0) FROM orders o WHERE o.customer_id=c.id AND o.status<>'cancelled' AND o.order_date BETWEEN ? AND ?) AS period_billed,
            (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.customer_id=c.id AND p.status='completed' AND DATE(p.payment_date) BETWEEN ? AND ?) AS period_paid,
            (SELECT COALESCE(SUM(o.balance_due),0) FROM orders o WHERE o.customer_id=c.id AND o.status<>'cancelled') AS current_due
         FROM customers c ORDER BY period_billed DESC, c.full_name ASC"
    );
    $custReport->execute([$from, $to, $from, $to, $from, $to]);
    $custReport = $custReport->fetchAll();
} elseif ($tab === 'payments') {
    $st = $pdo->prepare('SELECT p.*, o.order_code, c.full_name FROM payments p JOIN orders o ON o.id=p.order_id JOIN customers c ON c.id=p.customer_id WHERE DATE(p.payment_date) BETWEEN ? AND ? ORDER BY p.payment_date DESC');
    $st->execute([$from, $to]);
    $payReport = $st->fetchAll();
} elseif ($tab === 'outstanding') {
    $outReport = $pdo->query("SELECT o.*, c.full_name, c.customer_code, c.mobile_number FROM orders o JOIN customers c ON c.id=o.customer_id WHERE o.status<>'cancelled' AND o.balance_due > 0 ORDER BY o.balance_due DESC, o.delivery_date ASC")->fetchAll();
}

$qsExport = 'from=' . urlencode($from) . '&to=' . urlencode($to);
$pageTitle = 'Reports & Analytics';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head no-print">
  <div>
    <h1 class="gs-page-title">Reports &amp; Analytics</h1>
    <p class="gs-page-subtitle">Daily, monthly, and yearly sales reports with live filtering, CSV exports, and print/PDF support.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= e(url('reports/export.php?type=' . $tab . '&' . $qsExport)) ?>" class="btn btn-gs-outline"><i class="bi bi-filetype-csv me-1"></i>Export CSV</a>
    <button type="button" onclick="window.print()" class="btn btn-gs-gold"><i class="bi bi-printer me-1"></i>Print / Save PDF</button>
  </div>
</div>

<!-- Sales Period KPIs -->
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3"><div class="gs-kpi"><div class="gs-kpi-label">Daily Sales (Today)</div><div class="gs-kpi-value"><?= e(money_short($dailySales)) ?></div></div></div>
  <div class="col-6 col-xl-3"><div class="gs-kpi"><div class="gs-kpi-label">Monthly Sales (<?= e(date('M')) ?>)</div><div class="gs-kpi-value"><?= e(money_short($monthlySales)) ?></div></div></div>
  <div class="col-6 col-xl-3"><div class="gs-kpi"><div class="gs-kpi-label">Yearly Sales (<?= e(date('Y')) ?>)</div><div class="gs-kpi-value"><?= e(money_short($yearlySales)) ?></div></div></div>
  <div class="col-6 col-xl-3"><div class="gs-kpi"><div class="gs-kpi-label">Outstanding Balances</div><div class="gs-kpi-value text-danger"><?= e(money_short($ordSummary['outstanding'] ?? 0)) ?></div></div></div>
</div>

<!-- Date Filter -->
<div class="gs-card mb-3 no-print">
  <div class="gs-card-body py-3">
    <form method="get" class="row g-2 align-items-end">
      <input type="hidden" name="tab" value="<?= e($tab) ?>">
      <div class="col-6 col-md-3"><label class="form-label">From Date</label><input type="date" name="from" class="form-control" value="<?= e($from) ?>"></div>
      <div class="col-6 col-md-3"><label class="form-label">To Date</label><input type="date" name="to" class="form-control" value="<?= e($to) ?>"></div>
      <div class="col-auto">
        <button type="submit" class="btn btn-gs-dark"><i class="bi bi-funnel me-1"></i>Apply Range</button>
        <a href="<?= e(url('reports/index.php?tab=' . $tab . '&from=' . date('Y-m-d') . '&to=' . date('Y-m-d'))) ?>" class="btn btn-gs-outline">Today</a>
        <a href="<?= e(url('reports/index.php?tab=' . $tab . '&from=' . date('Y-m-01') . '&to=' . date('Y-m-d'))) ?>" class="btn btn-gs-outline">This Month</a>
        <a href="<?= e(url('reports/index.php?tab=' . $tab . '&from=' . date('Y-01-01') . '&to=' . date('Y-m-d'))) ?>" class="btn btn-gs-outline">This Year</a>
      </div>
    </form>
  </div>
</div>

<!-- Tabs -->
<div class="gs-tabs mb-4 no-print">
  <a href="<?= e(url('reports/index.php?tab=sales&' . $qsExport)) ?>" class="gs-tab <?= $tab === 'sales' ? 'active' : '' ?>">Sales Summary</a>
  <a href="<?= e(url('reports/index.php?tab=orders&' . $qsExport)) ?>" class="gs-tab <?= $tab === 'orders' ? 'active' : '' ?>">Orders Report</a>
  <a href="<?= e(url('reports/index.php?tab=customers&' . $qsExport)) ?>" class="gs-tab <?= $tab === 'customers' ? 'active' : '' ?>">Customer Report</a>
  <a href="<?= e(url('reports/index.php?tab=payments&' . $qsExport)) ?>" class="gs-tab <?= $tab === 'payments' ? 'active' : '' ?>">Payment Report</a>
  <a href="<?= e(url('reports/index.php?tab=outstanding&' . $qsExport)) ?>" class="gs-tab <?= $tab === 'outstanding' ? 'active' : '' ?>">Outstanding Balances</a>
</div>

<?php if ($tab === 'sales'): ?>
  <div class="row g-4 mb-4">
    <div class="col-lg-8">
      <div class="gs-card h-100">
        <div class="gs-card-header"><h5 class="gs-card-title">Sales Trend (<?= e(fmt_date($from)) ?> — <?= e(fmt_date($to)) ?>)</h5></div>
        <div class="gs-card-body">
          <div style="height:280px;"><canvas id="reportSalesChart"></canvas></div>
        </div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="gs-card h-100">
        <div class="gs-card-header"><h5 class="gs-card-title">Period Breakdown</h5></div>
        <div class="gs-card-body small">
          <div class="d-flex justify-content-between py-2 border-bottom" style="border-color:var(--gs-border)!important;"><span>Total Orders</span><strong><?= (int)($ordSummary['total'] ?? 0) ?></strong></div>
          <div class="d-flex justify-content-between py-2 border-bottom" style="border-color:var(--gs-border)!important;"><span>Pending / In Progress</span><strong><?= (int)($ordSummary['pending'] ?? 0) ?> / <?= (int)($ordSummary['in_progress'] ?? 0) ?></strong></div>
          <div class="d-flex justify-content-between py-2 border-bottom" style="border-color:var(--gs-border)!important;"><span>Ready / Delivered</span><strong><?= (int)($ordSummary['ready'] ?? 0) ?> / <?= (int)($ordSummary['delivered'] ?? 0) ?></strong></div>
          <div class="d-flex justify-content-between py-2 border-bottom" style="border-color:var(--gs-border)!important;"><span>Total Billed</span><strong><?= e(money($ordSummary['billed'] ?? 0)) ?></strong></div>
          <div class="d-flex justify-content-between py-2 border-bottom" style="border-color:var(--gs-border)!important;"><span>Total Collected</span><strong class="text-success"><?= e(money($rangeCollected)) ?></strong></div>
          <h6 class="mt-3 mb-2 text-uppercase text-muted" style="font-size:.7rem;letter-spacing:.08em;">By Payment Method</h6>
          <?php if (!$byMethod): ?>
            <div class="text-muted">No payments in selected range.</div>
          <?php else: foreach ($byMethod as $bm): ?>
            <div class="d-flex justify-content-between py-1"><span><?= e($bm['payment_method']) ?> (<?= (int)$bm['cnt'] ?>)</span><strong class="tabular-nums"><?= e(money($bm['total'])) ?></strong></div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </div>
  </div>
  <script>
  document.addEventListener('DOMContentLoaded', function () {
    const el = document.getElementById('reportSalesChart');
    if (!el || !window.Chart) return;
    const labels = <?= json_encode(array_map(fn($r) => date('M Y', strtotime($r['ym'] . '-01')), $series)) ?>;
    const data = <?= json_encode(array_map(fn($r) => round((float)$r['total'], 2), $series)) ?>;
    const dark = document.documentElement.getAttribute('data-theme') === 'dark';
    new Chart(el, {
      type: 'bar',
      data: { labels, datasets: [{ label: 'Collected Revenue', data, backgroundColor: 'rgba(212,175,55,.85)', borderRadius: 7 }] },
      options: {
        responsive: true, maintainAspectRatio: false,
        scales: {
          x: { ticks: { color: dark ? '#b8b3a6' : '#5b616e' }, grid: { display: false } },
          y: { beginAtZero: true, ticks: { color: dark ? '#b8b3a6' : '#5b616e' } }
        },
        plugins: { legend: { labels: { color: dark ? '#b8b3a6' : '#5b616e' } } }
      }
    });
  });
  </script>

<?php elseif ($tab === 'orders'): ?>
  <div class="gs-card">
    <div class="gs-card-header"><h5 class="gs-card-title">Orders Report (<?= count($ordersReport) ?>)</h5></div>
    <div class="table-responsive"><table class="gs-table">
      <thead><tr><th>Order</th><th>Customer</th><th>Order Date</th><th>Delivery</th><th>Suit</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($ordersReport as $o): ?>
          <tr>
            <td class="fw-semibold"><?= e($o['order_code']) ?></td>
            <td><?= e($o['full_name']) ?></td>
            <td class="small text-nowrap"><?= e(fmt_date($o['order_date'])) ?></td>
            <td class="small text-nowrap"><?= e(fmt_date($o['delivery_date'])) ?></td>
            <td class="small"><?= e($o['suit_type']) ?> ×<?= (int)$o['quantity'] ?></td>
            <td class="text-end tabular-nums"><?= e(money($o['total_amount'])) ?></td>
            <td class="text-end tabular-nums text-success"><?= e(money($o['amount_paid'])) ?></td>
            <td class="text-end tabular-nums text-danger"><?= e(money($o['balance_due'])) ?></td>
            <td><?= order_status_badge($o['status'], is_order_overdue($o)) ?></td>
          </tr>
        <?php endforeach; if (!$ordersReport): ?><tr><td colspan="9" class="text-center text-muted py-4">No orders in selected date range.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>

<?php elseif ($tab === 'customers'): ?>
  <div class="gs-card">
    <div class="gs-card-header"><h5 class="gs-card-title">Customer Report (<?= count($custReport) ?>)</h5></div>
    <div class="table-responsive"><table class="gs-table">
      <thead><tr><th>ID</th><th>Customer</th><th>Phone</th><th class="text-center">Orders (Range)</th><th class="text-end">Billed (Range)</th><th class="text-end">Paid (Range)</th><th class="text-end">Current Due</th></tr></thead>
      <tbody>
        <?php foreach ($custReport as $c): ?>
          <tr>
            <td class="small fw-semibold"><?= e($c['customer_code']) ?></td>
            <td><a href="<?= e(url('customers/view.php?id=' . (int)$c['id'])) ?>"><?= e($c['full_name']) ?></a></td>
            <td class="small"><?= e($c['mobile_number']) ?></td>
            <td class="text-center"><?= (int)$c['period_orders'] ?></td>
            <td class="text-end tabular-nums"><?= e(money($c['period_billed'])) ?></td>
            <td class="text-end tabular-nums text-success"><?= e(money($c['period_paid'])) ?></td>
            <td class="text-end tabular-nums <?= (float)$c['current_due'] > 0 ? 'text-danger fw-semibold' : 'text-muted' ?>"><?= e(money($c['current_due'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

<?php elseif ($tab === 'payments'): ?>
  <div class="gs-card">
    <div class="gs-card-header"><h5 class="gs-card-title">Payment Report (<?= count($payReport) ?>)</h5></div>
    <div class="table-responsive"><table class="gs-table">
      <thead><tr><th>Payment #</th><th>Order</th><th>Customer</th><th>Method</th><th>Date</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($payReport as $p): ?>
          <tr>
            <td class="small fw-semibold"><?= e($p['payment_code']) ?></td>
            <td><?= e($p['order_code']) ?></td>
            <td><?= e($p['full_name']) ?></td>
            <td class="small"><?= e($p['payment_method']) ?></td>
            <td class="small text-nowrap"><?= e(fmt_datetime($p['payment_date'])) ?></td>
            <td class="text-end tabular-nums fw-semibold"><?= e(money($p['amount'])) ?></td>
            <td><span class="gs-badge <?= $p['status']==='completed' ? 'badge-pay-paid' : 'badge-status-cancelled' ?>"><?= e(ucfirst($p['status'])) ?></span></td>
          </tr>
        <?php endforeach; if (!$payReport): ?><tr><td colspan="7" class="text-center text-muted py-4">No payments in selected date range.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>

<?php else: ?>
  <div class="gs-card">
    <div class="gs-card-header"><h5 class="gs-card-title">Outstanding Balances (<?= count($outReport) ?>)</h5></div>
    <div class="table-responsive"><table class="gs-table">
      <thead><tr><th>Order</th><th>Customer</th><th>Phone</th><th>Delivery</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Balance Due</th></tr></thead>
      <tbody>
        <?php foreach ($outReport as $o): ?>
          <tr>
            <td class="fw-semibold"><?= e($o['order_code']) ?></td>
            <td><?= e($o['full_name']) ?></td>
            <td class="small"><?= e($o['mobile_number']) ?></td>
            <td class="small text-nowrap"><?= e(fmt_date($o['delivery_date'])) ?></td>
            <td class="text-end tabular-nums"><?= e(money($o['total_amount'])) ?></td>
            <td class="text-end tabular-nums text-success"><?= e(money($o['amount_paid'])) ?></td>
            <td class="text-end tabular-nums fw-bold text-danger"><?= e(money($o['balance_due'])) ?></td>
          </tr>
        <?php endforeach; if (!$outReport): ?><tr><td colspan="7" class="text-center text-muted py-4">Zero outstanding balances.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
