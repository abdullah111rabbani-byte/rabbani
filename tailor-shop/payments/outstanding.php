<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pdo = db();
$settings = get_settings();

$rows = $pdo->query(
    "SELECT o.*, c.customer_code, c.full_name, c.mobile_number, c.whatsapp_number
     FROM orders o JOIN customers c ON c.id = o.customer_id
     WHERE o.status <> 'cancelled' AND o.balance_due > 0
     ORDER BY o.delivery_date ASC, o.balance_due DESC"
)->fetchAll();

$totalDue = 0.0;
foreach ($rows as $r) $totalDue += (float)$r['balance_due'];

$pageTitle = 'Outstanding Balances';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">Pending Payments &amp; Balances</h1>
    <p class="gs-page-subtitle"><?= count($rows) ?> orders with remaining balance totaling <strong class="text-danger"><?= e(money($totalDue)) ?></strong>.</p>
  </div>
  <a href="<?= e(url('payments/create.php')) ?>" class="btn btn-gs-gold"><i class="bi bi-cash-stack me-1"></i>Record Payment</a>
</div>

<div class="gs-card">
  <div class="table-responsive">
    <table class="gs-table">
      <thead><tr><th>Order</th><th>Customer</th><th>Delivery</th><th>Status</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Balance Due</th><th class="text-end">Actions</th></tr></thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="8"><div class="gs-empty"><i class="bi bi-check2-circle text-success"></i><div class="fw-semibold">No outstanding balances!</div></div></td></tr>
        <?php else: foreach ($rows as $o):
          $od = is_order_overdue($o);
          $wa = whatsapp_url($o['whatsapp_number'] ?: $o['mobile_number'], "Assalam-o-Alaikum {$o['full_name']}, friendly reminder from {$settings['business_name']}: remaining balance for order {$o['order_code']} is " . money($o['balance_due']) . '. Thank you!');
        ?>
          <tr class="<?= $od ? 'row-overdue' : '' ?>">
            <td><a href="<?= e(url('orders/view.php?id=' . (int)$o['id'])) ?>" class="fw-semibold"><?= e($o['order_code']) ?></a></td>
            <td><a href="<?= e(url('customers/view.php?id=' . (int)$o['customer_id'])) ?>"><?= e($o['full_name']) ?></a><div class="small text-muted"><?= e($o['mobile_number']) ?></div></td>
            <td class="small text-nowrap <?= $od ? 'text-danger fw-bold' : '' ?>"><?= e(fmt_date($o['delivery_date'])) ?></td>
            <td><?= order_status_badge($o['status'], $od) ?></td>
            <td class="text-end tabular-nums"><?= e(money($o['total_amount'])) ?></td>
            <td class="text-end tabular-nums text-success"><?= e(money($o['amount_paid'])) ?></td>
            <td class="text-end tabular-nums fw-bold text-danger"><?= e(money($o['balance_due'])) ?></td>
            <td class="text-end text-nowrap">
              <?php if ($wa): ?>
                <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-gs-wa py-1 px-2" title="WhatsApp reminder"><i class="bi bi-whatsapp"></i></a>
              <?php endif; ?>
              <a href="<?= e(url('payments/create.php?order_id=' . (int)$o['id'])) ?>" class="btn btn-sm btn-gs-gold py-1 px-2">Pay Now</a>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
