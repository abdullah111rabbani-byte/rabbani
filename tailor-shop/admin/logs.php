<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_role(['super_admin']);
$pdo = db();

$q = trim((string)($_GET['q'] ?? ''));
$where = '';
$params = [];
if ($q !== '') {
    $like = '%' . $q . '%';
    $where = 'WHERE l.action LIKE ? OR l.description LIKE ? OR u.username LIKE ? OR u.full_name LIKE ?';
    $params = [$like, $like, $like, $like];
}

$stmt = $pdo->prepare(
    "SELECT l.*, u.username, u.full_name
     FROM activity_logs l
     LEFT JOIN users u ON u.id = l.user_id
     {$where}
     ORDER BY l.id DESC LIMIT 150"
);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$pageTitle = 'Activity Logs';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">Activity &amp; Audit Logs</h1>
    <p class="gs-page-subtitle">Security trail of logins, orders, payments, voids, receipts, and settings changes (latest 150 events).</p>
  </div>
</div>

<div class="gs-card mb-3">
  <div class="gs-card-body py-3">
    <form method="get" class="row g-2 align-items-center">
      <div class="col-md-6"><input type="text" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Search action, description, or user..."></div>
      <div class="col-auto">
        <button type="submit" class="btn btn-gs-dark">Filter</button>
        <?php if ($q !== ''): ?><a href="<?= e(url('admin/logs.php')) ?>" class="btn btn-gs-outline">Clear</a><?php endif; ?>
      </div>
    </form>
  </div>
</div>

<div class="gs-card">
  <div class="table-responsive">
    <table class="gs-table">
      <thead><tr><th>Timestamp</th><th>User</th><th>Action</th><th>Description</th><th>IP</th></tr></thead>
      <tbody>
        <?php if (!$logs): ?>
          <tr><td colspan="5" class="text-center text-muted py-4">No audit entries found.</td></tr>
        <?php else: foreach ($logs as $lg): ?>
          <tr>
            <td class="small text-muted text-nowrap"><?= e(fmt_datetime($lg['created_at'])) ?></td>
            <td class="small fw-semibold"><?= e($lg['full_name'] ? $lg['full_name'] . ' (@' . $lg['username'] . ')' : 'System') ?></td>
            <td><span class="gs-badge badge-status-delivered"><?= e($lg['action']) ?></span></td>
            <td class="small"><?= e($lg['description']) ?></td>
            <td class="small text-muted"><?= e($lg['ip_address'] ?: '—') ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
