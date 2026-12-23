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
    $where = 'WHERE r.receipt_number LIKE ? OR o.order_code LIKE ? OR c.full_name LIKE ? OR c.mobile_number LIKE ?';
    $params = [$like, $like, $like, $like];
}

$stmt = $pdo->prepare(
    "SELECT r.*, o.order_code, o.total_amount AS live_total, o.amount_paid AS live_paid, o.balance_due AS live_balance, o.payment_status AS live_pay_status,
            c.full_name, c.customer_code, c.mobile_number
     FROM receipts r
     JOIN orders o ON o.id = r.order_id
     JOIN customers c ON c.id = r.customer_id
     {$where}
     ORDER BY r.id DESC"
);
$stmt->execute($params);
$receipts = $stmt->fetchAll();

$pageTitle = 'Billing & Receipts';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">Receipts &amp; Billing</h1>
    <p class="gs-page-subtitle">View, print (A4 or 80mm thermal), download PDF, and reprint previous receipts (<?= count($receipts) ?> issued).</p>
  </div>
  <a href="<?= e(url('orders/create.php')) ?>" class="btn btn-gs-gold"><i class="bi bi-plus-circle me-1"></i>New Order &amp; Receipt</a>
</div>

<div class="gs-card mb-3">
  <div class="gs-card-body py-3">
    <form method="get" class="row g-2 align-items-center">
      <div class="col-md-7 col-lg-5">
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-search"></i></span>
          <input type="text" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Receipt #, order #, customer name, or phone...">
        </div>
      </div>
      <div class="col-auto">
        <button type="submit" class="btn btn-gs-dark">Search</button>
        <?php if ($q !== ''): ?><a href="<?= e(url('receipts/index.php')) ?>" class="btn btn-gs-outline">Clear</a><?php endif; ?>
      </div>
    </form>
  </div>
</div>

<div class="gs-card">
  <div class="table-responsive">
    <table class="gs-table">
      <thead><tr><th>Receipt #</th><th>Order</th><th>Customer</th><th>Issued</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
      <tbody>
        <?php if (!$receipts): ?>
          <tr><td colspan="9" class="text-center text-muted py-4">No receipts found.</td></tr>
        <?php else: foreach ($receipts as $r): ?>
          <tr>
            <td>
              <a href="<?= e(url('receipts/view.php?id=' . (int)$r['id'])) ?>" class="fw-semibold text-nowrap"><?= e($r['receipt_number']) ?></a>
              <?php if ((int)$r['reprint_count'] > 0): ?><div class="small text-muted">Reprinted <?= (int)$r['reprint_count'] ?>×</div><?php endif; ?>
            </td>
            <td><a href="<?= e(url('orders/view.php?id=' . (int)$r['order_id'])) ?>"><?= e($r['order_code']) ?></a></td>
            <td><a href="<?= e(url('customers/view.php?id=' . (int)$r['customer_id'])) ?>"><?= e($r['full_name']) ?></a><div class="small text-muted"><?= e($r['mobile_number']) ?></div></td>
            <td class="small text-muted text-nowrap"><?= e(fmt_datetime($r['issued_at'])) ?></td>
            <td class="text-end tabular-nums"><?= e(money_short($r['live_total'])) ?></td>
            <td class="text-end tabular-nums text-success"><?= e(money_short($r['live_paid'])) ?></td>
            <td class="text-end tabular-nums fw-semibold <?= (float)$r['live_balance'] > 0 ? 'text-danger' : 'text-success' ?>"><?= e(money_short($r['live_balance'])) ?></td>
            <td><?= payment_status_badge($r['live_pay_status']) ?></td>
            <td class="text-end text-nowrap">
              <a href="<?= e(url('receipts/view.php?id=' . (int)$r['id'])) ?>" class="btn btn-sm btn-gs-outline py-1 px-2">View</a>
              <a href="<?= e(url('receipts/print.php?id=' . (int)$r['id'])) ?>" target="_blank" class="btn btn-sm btn-gs-gold py-1 px-2" title="Print / PDF"><i class="bi bi-printer"></i> A4</a>
              <a href="<?= e(url('receipts/print.php?id=' . (int)$r['id'] . '&format=thermal')) ?>" target="_blank" class="btn btn-sm btn-gs-dark py-1 px-2" title="Thermal 80mm"><i class="bi bi-receipt"></i></a>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
