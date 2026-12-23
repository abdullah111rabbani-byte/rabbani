<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_auth();
$pdo = db();
$settings = get_settings();
$today = date('Y-m-d');
$upcomingEnd = date('Y-m-d', strtotime('+7 days'));

// Live KPI statistics strictly from MySQL
$totalCustomers = (int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();

$orderStats = $pdo->query(
    "SELECT
        COUNT(*) AS total_orders,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_suits,
        SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS progress_suits,
        SUM(CASE WHEN status = 'ready' THEN 1 ELSE 0 END) AS ready_suits,
        SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) AS delivered_suits,
        SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_suits,
        SUM(CASE WHEN status <> 'cancelled' THEN balance_due ELSE 0 END) AS pending_payments,
        SUM(CASE WHEN status <> 'cancelled' THEN total_amount ELSE 0 END) AS total_billed
     FROM orders"
)->fetch() ?: [];

$totalRevenue = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'completed'")->fetchColumn();

$stmtToday = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE order_date = ? AND status <> 'cancelled'");
$stmtToday->execute([$today]);
$todaysOrders = (int)$stmtToday->fetchColumn();

$stmtUp = $pdo->prepare(
    "SELECT o.*, c.full_name, c.customer_code, c.mobile_number, c.whatsapp_number
     FROM orders o JOIN customers c ON c.id = o.customer_id
     WHERE o.status IN ('pending','in_progress','ready') AND o.delivery_date BETWEEN ? AND ?
     ORDER BY o.delivery_date ASC LIMIT 6"
);
$stmtUp->execute([$today, $upcomingEnd]);
$upcomingDeliveries = $stmtUp->fetchAll();

$stmtOverdueCount = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE status IN ('pending','in_progress','ready') AND delivery_date < ?");
$stmtOverdueCount->execute([$today]);
$overdueCount = (int)$stmtOverdueCount->fetchColumn();

// Monthly Revenue (last 6 months completed payments)
$months = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("-{$i} months"));
    $months[$ym] = ['label' => date('M Y', strtotime($ym . '-01')), 'collected' => 0.0, 'billed' => 0.0];
}
$sixMonthsAgo = date('Y-m-01', strtotime('-5 months'));

$revStmt = $pdo->prepare(
    "SELECT DATE_FORMAT(payment_date, '%Y-%m') AS ym, COALESCE(SUM(amount), 0) AS total
     FROM payments
     WHERE status = 'completed' AND payment_date >= ?
     GROUP BY ym"
);
$revStmt->execute([$sixMonthsAgo . ' 00:00:00']);
foreach ($revStmt->fetchAll() as $r) {
    if (isset($months[$r['ym']])) {
        $months[$r['ym']]['collected'] = round((float)$r['total'], 2);
    }
}

$bilStmt = $pdo->prepare(
    "SELECT DATE_FORMAT(order_date, '%Y-%m') AS ym, COALESCE(SUM(total_amount), 0) AS total
     FROM orders
     WHERE status <> 'cancelled' AND order_date >= ?
     GROUP BY ym"
);
$bilStmt->execute([$sixMonthsAgo]);
foreach ($bilStmt->fetchAll() as $r) {
    if (isset($months[$r['ym']])) {
        $months[$r['ym']]['billed'] = round((float)$r['total'], 2);
    }
}

// Recent tables
$recentCustomers = $pdo->query(
    "SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS order_count
     FROM customers c ORDER BY c.id DESC LIMIT 5"
)->fetchAll();

$recentOrders = $pdo->query(
    "SELECT o.*, c.full_name, c.customer_code
     FROM orders o JOIN customers c ON c.id = o.customer_id
     ORDER BY o.id DESC LIMIT 6"
)->fetchAll();

$pendingOrders = $pdo->query(
    "SELECT o.*, c.full_name, c.customer_code, c.mobile_number, c.whatsapp_number
     FROM orders o JOIN customers c ON c.id = o.customer_id
     WHERE o.status IN ('pending','in_progress')
     ORDER BY o.delivery_date ASC LIMIT 6"
)->fetchAll();

$readyOrders = $pdo->query(
    "SELECT o.*, c.full_name, c.customer_code, c.mobile_number, c.whatsapp_number
     FROM orders o JOIN customers c ON c.id = o.customer_id
     WHERE o.status = 'ready'
     ORDER BY o.delivery_date ASC LIMIT 6"
)->fetchAll();

$pageTitle = 'Admin Dashboard';
require __DIR__ . '/includes/header.php';
?>

<!-- Atelier Hero Banner -->
<div class="gs-atelier-banner mb-4 gs-fade-in">
  <div>
    <div class="gs-eyebrow mb-1"><?= e(date('l, d F Y')) ?></div>
    <h1 class="gs-serif fs-2 fw-bold text-white mb-1">Welcome back, <?= e(explode(' ', $user['full_name'])[0]) ?></h1>
    <p class="mb-0 small" style="color:#d6d1c6;max-width:540px;">
      <?= e($settings['business_name']) ?> live overview —
      <strong class="text-warning"><?= (int)($orderStats['pending_suits'] ?? 0) ?></strong> pending,
      <strong class="text-success"><?= (int)($orderStats['ready_suits'] ?? 0) ?></strong> ready for collection<?php if ($overdueCount > 0): ?>,
      and <strong class="text-danger"><?= $overdueCount ?></strong> overdue<?php endif; ?>.
    </p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= e(url('orders/create.php')) ?>" class="btn btn-gs-gold"><i class="bi bi-plus-circle me-1"></i>New Order</a>
    <a href="<?= e(url('customers/create.php')) ?>" class="btn btn-gs-dark"><i class="bi bi-person-plus me-1"></i>Add Customer</a>
    <a href="<?= e(url('measurements/create.php')) ?>" class="btn btn-outline-light rounded-3"><i class="bi bi-rulers me-1"></i>Measure</a>
    <a href="<?= e(url('payments/create.php')) ?>" class="btn btn-outline-warning rounded-3"><i class="bi bi-cash-stack me-1"></i>Receive Payment</a>
  </div>
</div>

<!-- KPI Row 1 -->
<div class="row g-3 mb-3">
  <div class="col-6 col-md-4 col-xl-3">
    <a href="<?= e(url('customers/index.php')) ?>" class="text-decoration-none">
      <div class="gs-kpi">
        <div class="d-flex justify-content-between align-items-start gap-2">
          <div>
            <div class="gs-kpi-label">Total Customers</div>
            <div class="gs-kpi-value"><?= number_format($totalCustomers) ?></div>
          </div>
          <span class="gs-kpi-icon gold"><i class="bi bi-people-fill"></i></span>
        </div>
        <div class="small text-muted mt-2">Active client profiles</div>
      </div>
    </a>
  </div>

  <div class="col-6 col-md-4 col-xl-3">
    <a href="<?= e(url('orders/index.php')) ?>" class="text-decoration-none">
      <div class="gs-kpi">
        <div class="d-flex justify-content-between align-items-start gap-2">
          <div>
            <div class="gs-kpi-label">Total Orders</div>
            <div class="gs-kpi-value"><?= number_format((int)($orderStats['total_orders'] ?? 0)) ?></div>
          </div>
          <span class="gs-kpi-icon slate"><i class="bi bi-bag-fill"></i></span>
        </div>
        <div class="small text-muted mt-2"><strong><?= $todaysOrders ?></strong> placed today</div>
      </div>
    </a>
  </div>

  <div class="col-6 col-md-4 col-xl-3">
    <a href="<?= e(url('payments/index.php')) ?>" class="text-decoration-none">
      <div class="gs-kpi">
        <div class="d-flex justify-content-between align-items-start gap-2">
          <div>
            <div class="gs-kpi-label">Total Revenue</div>
            <div class="gs-kpi-value"><?= e(money_short($totalRevenue)) ?></div>
          </div>
          <span class="gs-kpi-icon green"><i class="bi bi-wallet2"></i></span>
        </div>
        <div class="small text-muted mt-2">Billed: <?= e(money_short($orderStats['total_billed'] ?? 0)) ?></div>
      </div>
    </a>
  </div>

  <div class="col-6 col-md-4 col-xl-3">
    <a href="<?= e(url('payments/outstanding.php')) ?>" class="text-decoration-none">
      <div class="gs-kpi">
        <div class="d-flex justify-content-between align-items-start gap-2">
          <div>
            <div class="gs-kpi-label">Pending Payments</div>
            <div class="gs-kpi-value"><?= e(money_short($orderStats['pending_payments'] ?? 0)) ?></div>
          </div>
          <span class="gs-kpi-icon red"><i class="bi bi-hourglass-split"></i></span>
        </div>
        <div class="small text-muted mt-2">Outstanding balances</div>
      </div>
    </a>
  </div>
</div>

<!-- KPI Row 2 (Suit Status Breakdown) -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <a href="<?= e(url('orders/pending.php')) ?>" class="text-decoration-none">
      <div class="gs-kpi">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="gs-kpi-label">Pending Suits</div>
            <div class="gs-kpi-value"><?= number_format((int)($orderStats['pending_suits'] ?? 0)) ?></div>
          </div>
          <span class="gs-kpi-icon amber"><i class="bi bi-clock-history"></i></span>
        </div>
      </div>
    </a>
  </div>
  <div class="col-6 col-md-3">
    <a href="<?= e(url('orders/ready.php')) ?>" class="text-decoration-none">
      <div class="gs-kpi">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="gs-kpi-label">Ready Suits</div>
            <div class="gs-kpi-value"><?= number_format((int)($orderStats['ready_suits'] ?? 0)) ?></div>
          </div>
          <span class="gs-kpi-icon green"><i class="bi bi-check2-circle"></i></span>
        </div>
      </div>
    </a>
  </div>
  <div class="col-6 col-md-3">
    <a href="<?= e(url('orders/delivered.php')) ?>" class="text-decoration-none">
      <div class="gs-kpi">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="gs-kpi-label">Delivered Suits</div>
            <div class="gs-kpi-value"><?= number_format((int)($orderStats['delivered_suits'] ?? 0)) ?></div>
          </div>
          <span class="gs-kpi-icon gold"><i class="bi bi-bag-check-fill"></i></span>
        </div>
      </div>
    </a>
  </div>
  <div class="col-6 col-md-3">
    <a href="<?= e(url('orders/index.php?filter=upcoming')) ?>" class="text-decoration-none">
      <div class="gs-kpi">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="gs-kpi-label">Due Next 7 Days</div>
            <div class="gs-kpi-value"><?= count($upcomingDeliveries) ?></div>
          </div>
          <span class="gs-kpi-icon blue"><i class="bi bi-calendar-check"></i></span>
        </div>
      </div>
    </a>
  </div>
</div>

<!-- Charts Row -->
<div class="row g-4 mb-4">
  <div class="col-lg-8">
    <div class="gs-card h-100">
      <div class="gs-card-header">
        <div>
          <h5 class="gs-card-title">Monthly Revenue &amp; Billing</h5>
          <div class="text-muted small">Collected payments vs. order value (last 6 months)</div>
        </div>
        <a href="<?= e(url('reports/index.php')) ?>" class="btn btn-sm btn-gs-outline">Full Reports</a>
      </div>
      <div class="gs-card-body">
        <div style="height:280px;position:relative;">
          <canvas id="revenueChart"></canvas>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="gs-card h-100">
      <div class="gs-card-header">
        <div>
          <h5 class="gs-card-title">Order Pipeline</h5>
          <div class="text-muted small">Live distribution by status</div>
        </div>
      </div>
      <div class="gs-card-body d-flex flex-column justify-content-center">
        <div style="height:215px;position:relative;">
          <canvas id="statusChart"></canvas>
        </div>
        <div class="row g-2 text-center mt-3 small">
          <div class="col-6"><span class="text-muted">In Progress:</span> <strong><?= (int)($orderStats['progress_suits'] ?? 0) ?></strong></div>
          <div class="col-6"><span class="text-muted">Overdue:</span> <strong class="text-danger"><?= $overdueCount ?></strong></div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Pending & Ready Orders Tables -->
<div class="row g-4 mb-4">
  <div class="col-xl-6">
    <div class="gs-card h-100">
      <div class="gs-card-header">
        <h5 class="gs-card-title"><i class="bi bi-clock-history text-warning me-2"></i>Pending &amp; In Progress</h5>
        <a href="<?= e(url('orders/pending.php')) ?>" class="small fw-semibold">View All →</a>
      </div>
      <div class="table-responsive">
        <table class="gs-table">
          <thead><tr><th>Order</th><th>Customer</th><th>Delivery</th><th>Status</th></tr></thead>
          <tbody>
            <?php if (!$pendingOrders): ?>
              <tr><td colspan="4" class="text-center text-muted py-4">No pending orders right now.</td></tr>
            <?php else: foreach ($pendingOrders as $po): $od = is_order_overdue($po); ?>
              <tr class="<?= $od ? 'row-overdue' : '' ?>">
                <td>
                  <a href="<?= e(url('orders/view.php?id=' . (int)$po['id'])) ?>" class="fw-semibold"><?= e($po['order_code']) ?></a>
                  <div class="small text-muted"><?= e($po['suit_type']) ?> ×<?= (int)$po['quantity'] ?></div>
                </td>
                <td><?= e($po['full_name']) ?></td>
                <td class="text-nowrap small <?= $od ? 'text-danger fw-semibold' : '' ?>"><?= e(fmt_date($po['delivery_date'])) ?></td>
                <td><?= order_status_badge($po['status'], $od) ?></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-xl-6">
    <div class="gs-card h-100">
      <div class="gs-card-header">
        <h5 class="gs-card-title"><i class="bi bi-check2-circle text-success me-2"></i>Ready Suits</h5>
        <a href="<?= e(url('orders/ready.php')) ?>" class="small fw-semibold">View All →</a>
      </div>
      <div class="table-responsive">
        <table class="gs-table">
          <thead><tr><th>Order</th><th>Customer</th><th class="text-end">Balance</th><th class="text-end">Action</th></tr></thead>
          <tbody>
            <?php if (!$readyOrders): ?>
              <tr><td colspan="4" class="text-center text-muted py-4">No suits awaiting pickup.</td></tr>
            <?php else: foreach ($readyOrders as $ro):
              $wa = whatsapp_url($ro['whatsapp_number'] ?: $ro['mobile_number'], "Assalam-o-Alaikum {$ro['full_name']}, your suit order {$ro['order_code']} at {$settings['business_name']} is ready for collection." . ((float)$ro['balance_due'] > 0 ? ' Remaining balance: ' . money($ro['balance_due']) . '.' : ''));
            ?>
              <tr>
                <td>
                  <a href="<?= e(url('orders/view.php?id=' . (int)$ro['id'])) ?>" class="fw-semibold"><?= e($ro['order_code']) ?></a>
                  <div class="small text-muted"><?= e($ro['suit_type']) ?></div>
                </td>
                <td><?= e($ro['full_name']) ?></td>
                <td class="text-end tabular-nums fw-semibold <?= (float)$ro['balance_due'] > 0 ? 'text-danger' : 'text-success' ?>">
                  <?= (float)$ro['balance_due'] > 0 ? e(money_short($ro['balance_due'])) : 'Paid' ?>
                </td>
                <td class="text-end text-nowrap">
                  <?php if ($wa): ?>
                    <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-gs-wa py-1 px-2" title="Notify via WhatsApp"><i class="bi bi-whatsapp"></i></a>
                  <?php endif; ?>
                  <a href="<?= e(url('orders/view.php?id=' . (int)$ro['id'])) ?>" class="btn btn-sm btn-gs-outline py-1 px-2">Open</a>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Recent Orders, Upcoming Deliveries & Recent Customers -->
<div class="row g-4">
  <div class="col-xl-7">
    <div class="gs-card h-100">
      <div class="gs-card-header">
        <h5 class="gs-card-title">Recent Orders</h5>
        <a href="<?= e(url('orders/index.php')) ?>" class="small fw-semibold">All Orders →</a>
      </div>
      <div class="table-responsive">
        <table class="gs-table">
          <thead><tr><th>Order ID</th><th>Customer</th><th class="text-end">Total</th><th>Payment</th><th>Status</th></tr></thead>
          <tbody>
            <?php if (!$recentOrders): ?>
              <tr><td colspan="5" class="text-center text-muted py-4">No orders created yet.</td></tr>
            <?php else: foreach ($recentOrders as $ord): ?>
              <tr>
                <td><a href="<?= e(url('orders/view.php?id=' . (int)$ord['id'])) ?>" class="fw-semibold"><?= e($ord['order_code']) ?></a></td>
                <td><?= e($ord['full_name']) ?></td>
                <td class="text-end tabular-nums"><?= e(money_short($ord['total_amount'])) ?></td>
                <td><?= payment_status_badge($ord['payment_status']) ?></td>
                <td><?= order_status_badge($ord['status'], is_order_overdue($ord)) ?></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-xl-5">
    <div class="gs-card h-100">
      <div class="gs-card-header">
        <h5 class="gs-card-title">Recent Customers</h5>
        <a href="<?= e(url('customers/index.php')) ?>" class="small fw-semibold">All Customers →</a>
      </div>
      <div class="table-responsive">
        <table class="gs-table">
          <thead><tr><th>Customer</th><th>Phone</th><th class="text-end">Orders</th></tr></thead>
          <tbody>
            <?php if (!$recentCustomers): ?>
              <tr><td colspan="3" class="text-center text-muted py-4">No customers registered yet.</td></tr>
            <?php else: foreach ($recentCustomers as $cust): ?>
              <tr>
                <td>
                  <div class="d-flex align-items-center gap-2">
                    <span class="gs-avatar" style="width:32px;height:32px;font-size:.7rem;"><?= e(initials($cust['full_name'])) ?></span>
                    <div>
                      <a href="<?= e(url('customers/view.php?id=' . (int)$cust['id'])) ?>" class="fw-semibold d-block lh-sm"><?= e($cust['full_name']) ?></a>
                      <span class="small text-muted"><?= e($cust['customer_code']) ?></span>
                    </div>
                  </div>
                </td>
                <td class="small"><?= e($cust['mobile_number']) ?></td>
                <td class="text-end"><span class="gs-badge badge-status-delivered"><?= (int)$cust['order_count'] ?></span></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const monthLabels = <?= json_encode(array_values(array_column($months, 'label'))) ?>;
  const collectedData = <?= json_encode(array_values(array_column($months, 'collected'))) ?>;
  const billedData = <?= json_encode(array_values(array_column($months, 'billed'))) ?>;
  const statusCounts = [
    <?= (int)($orderStats['pending_suits'] ?? 0) ?>,
    <?= (int)($orderStats['progress_suits'] ?? 0) ?>,
    <?= (int)($orderStats['ready_suits'] ?? 0) ?>,
    <?= (int)($orderStats['delivered_suits'] ?? 0) ?>,
    <?= (int)($orderStats['cancelled_suits'] ?? 0) ?>
  ];

  function chartColors() {
    const dark = document.documentElement.getAttribute('data-theme') === 'dark';
    return {
      text: dark ? '#b8b3a6' : '#5b616e',
      grid: dark ? 'rgba(255,255,255,0.07)' : 'rgba(18,22,29,0.07)',
      currency: <?= json_encode($settings['currency_symbol']) ?>
    };
  }

  let revChart, stChart;
  function buildCharts() {
    const c = chartColors();
    if (revChart) revChart.destroy();
    if (stChart) stChart.destroy();

    const rCtx = document.getElementById('revenueChart');
    if (rCtx && window.Chart) {
      revChart = new Chart(rCtx, {
        type: 'bar',
        data: {
          labels: monthLabels,
          datasets: [
            {
              label: 'Collected Payments',
              data: collectedData,
              backgroundColor: 'rgba(212, 175, 55, 0.85)',
              borderColor: '#b8911f',
              borderWidth: 1,
              borderRadius: 7,
              barPercentage: 0.65
            },
            {
              label: 'Billed Orders',
              data: billedData,
              type: 'line',
              borderColor: '#1e293b',
              backgroundColor: 'rgba(30, 41, 59, 0.08)',
              borderWidth: 2,
              tension: 0.35,
              pointRadius: 4,
              pointBackgroundColor: '#d4af37',
              fill: false
            }
          ]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: { labels: { color: c.text, boxWidth: 12 } },
            tooltip: {
              callbacks: {
                label: ctx => ctx.dataset.label + ': ' + c.currency + Number(ctx.parsed.y || 0).toLocaleString()
              }
            }
          },
          scales: {
            x: { ticks: { color: c.text }, grid: { display: false } },
            y: {
              beginAtZero: true,
              ticks: { color: c.text, callback: v => c.currency + Number(v).toLocaleString() },
              grid: { color: c.grid }
            }
          }
        }
      });
    }

    const sCtx = document.getElementById('statusChart');
    if (sCtx && window.Chart) {
      stChart = new Chart(sCtx, {
        type: 'doughnut',
        data: {
          labels: ['Pending', 'In Progress', 'Ready', 'Delivered', 'Cancelled'],
          datasets: [{
            data: statusCounts,
            backgroundColor: ['#d97706', '#2563eb', '#10b981', '#d4af37', '#64748b'],
            borderWidth: 0
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          cutout: '66%',
          plugins: {
            legend: { position: 'bottom', labels: { color: c.text, boxWidth: 10, padding: 12, font: { size: 11 } } }
          }
        }
      });
    }
  }

  buildCharts();
  window.addEventListener('gs:theme-change', buildCharts);
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
