<?php
declare(strict_types=1);
$counts = sidebar_counts();
$currentUser = current_user();
$settings = get_settings();
$reqPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

function nav_active(string $needle): string {
    global $reqPath;
    return str_ends_with($reqPath, $needle) ? 'active' : '';
}
function nav_active_any(array $needles): string {
    global $reqPath;
    foreach ($needles as $n) {
        if (str_contains($reqPath, $n)) {
            return 'active';
        }
    }
    return '';
}
?>
<aside class="gs-sidebar no-print" id="gsSidebar" aria-label="Primary Navigation">
  <a href="<?= e(url('dashboard.php')) ?>" class="gs-sidebar-brand">
    <?= render_brand_logo(40) ?>
    <div class="gs-brand-text">
      <span class="gs-brand-name"><?= e($settings['business_name']) ?></span>
      <span class="gs-brand-sub">Bespoke Atelier</span>
    </div>
  </a>

  <nav class="gs-sidebar-nav">
    <div class="gs-nav-section">Overview</div>
    <a href="<?= e(url('dashboard.php')) ?>" class="gs-nav-link <?= nav_active('/dashboard.php') ?>">
      <i class="bi bi-grid-1x2-fill"></i>
      <span class="gs-nav-label">Dashboard</span>
    </a>

    <div class="gs-nav-section">Clients &amp; Fit</div>
    <a href="<?= e(url('customers/index.php')) ?>" class="gs-nav-link <?= nav_active_any(['/customers/index.php','/customers/create.php','/customers/edit.php','/customers/view.php']) ?>">
      <i class="bi bi-people-fill"></i>
      <span class="gs-nav-label">Customers</span>
    </a>
    <a href="<?= e(url('customers/records.php')) ?>" class="gs-nav-link <?= nav_active('/customers/records.php') ?>">
      <i class="bi bi-folder2-open"></i>
      <span class="gs-nav-label">Search &amp; Records</span>
    </a>
    <a href="<?= e(url('measurements/index.php')) ?>" class="gs-nav-link <?= nav_active_any(['/measurements/']) ?>">
      <i class="bi bi-rulers"></i>
      <span class="gs-nav-label">Measurements</span>
    </a>

    <div class="gs-nav-section">Tailoring Orders</div>
    <a href="<?= e(url('orders/create.php')) ?>" class="gs-nav-link <?= nav_active('/orders/create.php') ?>">
      <i class="bi bi-plus-circle-fill"></i>
      <span class="gs-nav-label">New Order</span>
    </a>
    <a href="<?= e(url('orders/index.php')) ?>" class="gs-nav-link <?= nav_active_any(['/orders/index.php','/orders/view.php','/orders/edit.php']) ?>">
      <i class="bi bi-bag-fill"></i>
      <span class="gs-nav-label">All Orders</span>
      <?php if ($counts['overdue'] > 0): ?>
        <span class="gs-nav-badge badge-danger" title="Overdue orders"><?= $counts['overdue'] ?></span>
      <?php endif; ?>
    </a>
    <a href="<?= e(url('orders/pending.php')) ?>" class="gs-nav-link <?= nav_active('/orders/pending.php') ?>">
      <i class="bi bi-clock-history"></i>
      <span class="gs-nav-label">Pending Suits</span>
      <?php if ($counts['pending'] > 0): ?>
        <span class="gs-nav-badge"><?= $counts['pending'] ?></span>
      <?php endif; ?>
    </a>
    <a href="<?= e(url('orders/in_progress.php')) ?>" class="gs-nav-link <?= nav_active('/orders/in_progress.php') ?>">
      <i class="bi bi-scissors"></i>
      <span class="gs-nav-label">In Progress</span>
      <?php if ($counts['in_progress'] > 0): ?>
        <span class="gs-nav-badge"><?= $counts['in_progress'] ?></span>
      <?php endif; ?>
    </a>
    <a href="<?= e(url('orders/ready.php')) ?>" class="gs-nav-link <?= nav_active('/orders/ready.php') ?>">
      <i class="bi bi-check2-circle"></i>
      <span class="gs-nav-label">Ready Suits</span>
      <?php if ($counts['ready'] > 0): ?>
        <span class="gs-nav-badge badge-success"><?= $counts['ready'] ?></span>
      <?php endif; ?>
    </a>
    <a href="<?= e(url('orders/delivered.php')) ?>" class="gs-nav-link <?= nav_active('/orders/delivered.php') ?>">
      <i class="bi bi-bag-check-fill"></i>
      <span class="gs-nav-label">Delivered Suits</span>
    </a>

    <div class="gs-nav-section">Billing &amp; Finance</div>
    <a href="<?= e(url('payments/index.php')) ?>" class="gs-nav-link <?= nav_active_any(['/payments/index.php','/payments/create.php']) ?>">
      <i class="bi bi-cash-stack"></i>
      <span class="gs-nav-label">Payments</span>
    </a>
    <a href="<?= e(url('payments/outstanding.php')) ?>" class="gs-nav-link <?= nav_active('/payments/outstanding.php') ?>">
      <i class="bi bi-hourglass-split"></i>
      <span class="gs-nav-label">Pending Balances</span>
      <?php if ($counts['outstanding'] > 0): ?>
        <span class="gs-nav-badge badge-danger"><?= $counts['outstanding'] ?></span>
      <?php endif; ?>
    </a>
    <a href="<?= e(url('receipts/index.php')) ?>" class="gs-nav-link <?= nav_active_any(['/receipts/']) ?>">
      <i class="bi bi-receipt-cutoff"></i>
      <span class="gs-nav-label">Receipts</span>
    </a>
    <a href="<?= e(url('reports/index.php')) ?>" class="gs-nav-link <?= nav_active_any(['/reports/']) ?>">
      <i class="bi bi-bar-chart-line-fill"></i>
      <span class="gs-nav-label">Reports &amp; Exports</span>
    </a>

    <?php if (has_role(['super_admin', 'manager'])): ?>
      <div class="gs-nav-section">Administration</div>
      <a href="<?= e(url('admin/settings.php')) ?>" class="gs-nav-link <?= nav_active('/admin/settings.php') ?>">
        <i class="bi bi-gear-fill"></i>
        <span class="gs-nav-label">Business Settings</span>
      </a>
    <?php endif; ?>
    <?php if (has_role(['super_admin'])): ?>
      <a href="<?= e(url('admin/users.php')) ?>" class="gs-nav-link <?= nav_active('/admin/users.php') ?>">
        <i class="bi bi-shield-lock-fill"></i>
        <span class="gs-nav-label">Users &amp; Roles</span>
      </a>
      <a href="<?= e(url('admin/logs.php')) ?>" class="gs-nav-link <?= nav_active('/admin/logs.php') ?>">
        <i class="bi bi-journal-text"></i>
        <span class="gs-nav-label">Activity Logs</span>
      </a>
    <?php endif; ?>
  </nav>

  <div class="gs-sidebar-footer">
    <a href="<?= e(url('auth/profile.php')) ?>" class="gs-nav-link mb-1 <?= nav_active('/auth/profile.php') ?>">
      <span class="gs-avatar" style="width:28px;height:28px;font-size:.68rem;"><?= e(initials($currentUser['full_name'] ?? 'GS')) ?></span>
      <span class="gs-sidebar-footer-text text-truncate">
        <span class="d-block small text-white lh-sm"><?= e($currentUser['full_name'] ?? '') ?></span>
        <span class="d-block" style="font-size:.68rem;color:#d4af37;"><?= e(role_label($currentUser['role'] ?? 'staff')) ?></span>
      </span>
    </a>
    <form method="post" action="<?= e(url('auth/logout.php')) ?>" class="m-0">
      <?= csrf_field() ?>
      <button type="submit" class="gs-nav-link w-100 border-0 bg-transparent text-start">
        <i class="bi bi-box-arrow-left text-danger"></i>
        <span class="gs-nav-label text-danger">Sign Out</span>
      </button>
    </form>
  </div>
</aside>
<div class="gs-backdrop no-print" id="gsSidebarBackdrop"></div>
