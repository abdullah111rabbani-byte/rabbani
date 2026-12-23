<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pdo = db();
$settings = get_settings();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT o.*, c.customer_code, c.full_name, c.mobile_number, c.whatsapp_number, c.address, c.email, u.full_name AS creator_name
     FROM orders o
     JOIN customers c ON c.id = o.customer_id
     LEFT JOIN users u ON u.id = o.created_by
     WHERE o.id = ? LIMIT 1'
);
$stmt->execute([$id]);
$order = $stmt->fetch();
if (!$order) {
    flash('danger', 'Order not found.');
    redirect('orders/index.php');
}

$iStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC');
$iStmt->execute([$id]);
$items = $iStmt->fetchAll();

$pStmt = $pdo->prepare('SELECT p.*, u.full_name AS receiver_name FROM payments p LEFT JOIN users u ON u.id = p.received_by WHERE p.order_id = ? ORDER BY p.payment_date DESC, p.id DESC');
$pStmt->execute([$id]);
$payments = $pStmt->fetchAll();

$rStmt = $pdo->prepare('SELECT * FROM receipts WHERE order_id = ? ORDER BY id DESC');
$rStmt->execute([$id]);
$receipts = $rStmt->fetchAll();
$latestReceipt = $receipts[0] ?? null;

$omStmt = $pdo->prepare('SELECT * FROM order_measurements WHERE order_id = ? LIMIT 1');
$omStmt->execute([$id]);
$snapshot = $omStmt->fetch() ?: ($order['measurement_snapshot'] ? json_decode($order['measurement_snapshot'], true) : null);
$groups = measurement_fields();
$overdue = is_order_overdue($order);

$waMsg = $order['status'] === 'ready'
    ? "Assalam-o-Alaikum {$order['full_name']}, your suit order {$order['order_code']} at {$settings['business_name']} is ready for pickup!" . ((float)$order['balance_due'] > 0 ? ' Remaining balance: ' . money($order['balance_due']) . '.' : '')
    : "Assalam-o-Alaikum {$order['full_name']}, update regarding your order {$order['order_code']} at {$settings['business_name']} (Delivery: " . fmt_date($order['delivery_date']) . ', Status: ' . (order_statuses()[$order['status']]['label'] ?? $order['status']) . ').';
$wa = whatsapp_url($order['whatsapp_number'] ?: $order['mobile_number'], $waMsg);

$pageTitle = 'Order ' . $order['order_code'];
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <div class="gs-eyebrow">Suit Order Details</div>
    <h1 class="gs-page-title d-flex align-items-center gap-2 flex-wrap">
      <span><?= e($order['order_code']) ?></span>
      <?= order_status_badge($order['status'], $overdue) ?>
      <?= payment_status_badge($order['payment_status']) ?>
    </h1>
    <p class="gs-page-subtitle">Ordered <?= e(fmt_date($order['order_date'])) ?> · Delivery Due <strong class="<?= $overdue ? 'text-danger' : '' ?>"><?= e(fmt_date($order['delivery_date'])) ?></strong></p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($wa): ?>
      <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-gs-wa"><i class="bi bi-whatsapp me-1"></i>WhatsApp</a>
    <?php endif; ?>
    <?php if ((float)$order['balance_due'] > 0 && $order['status'] !== 'cancelled'): ?>
      <a href="<?= e(url('payments/create.php?order_id=' . $id)) ?>" class="btn btn-gs-gold"><i class="bi bi-cash-stack me-1"></i>Record Payment</a>
    <?php endif; ?>
    <?php if ($latestReceipt): ?>
      <a href="<?= e(url('receipts/view.php?id=' . (int)$latestReceipt['id'])) ?>" class="btn btn-gs-dark"><i class="bi bi-printer me-1"></i>Receipt</a>
    <?php else: ?>
      <a href="<?= e(url('receipts/generate.php?order_id=' . $id)) ?>" class="btn btn-gs-dark"><i class="bi bi-receipt me-1"></i>Generate Receipt</a>
    <?php endif; ?>
    <a href="<?= e(url('orders/edit.php?id=' . $id)) ?>" class="btn btn-gs-outline"><i class="bi bi-pencil me-1"></i>Edit</a>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <!-- Status Pipeline Updater -->
    <div class="gs-card mb-4">
      <div class="gs-card-header"><h5 class="gs-card-title">Update Order Status</h5></div>
      <div class="gs-card-body">
        <div class="d-flex flex-wrap gap-2">
          <?php foreach (order_statuses() as $sk => $sm): ?>
            <form method="post" action="<?= e(url('orders/status.php')) ?>" class="m-0">
              <?= csrf_field() ?>
              <input type="hidden" name="order_id" value="<?= $id ?>">
              <input type="hidden" name="status" value="<?= e($sk) ?>">
              <input type="hidden" name="redirect" value="<?= e(url('orders/view.php?id=' . $id)) ?>">
              <button type="submit" class="btn btn-sm <?= $order['status'] === $sk ? 'btn-gs-gold' : 'btn-gs-outline' ?>">
                <i class="bi <?= e($sm['icon']) ?> me-1"></i><?= e($sm['label']) ?>
              </button>
            </form>
          <?php endforeach; ?>
        </div>
        <?php if ($order['delivered_at']): ?>
          <div class="small text-muted mt-2"><i class="bi bi-check2-all text-success me-1"></i>Delivered on <?= e(fmt_datetime($order['delivered_at'])) ?></div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Order Line Items -->
    <div class="gs-card mb-4">
      <div class="gs-card-header"><h5 class="gs-card-title">Suit Line Items</h5></div>
      <div class="table-responsive">
        <table class="gs-table">
          <thead><tr><th>Suit Type</th><th>Fabric</th><th class="text-center">Qty</th><th class="text-end">Unit</th><th class="text-end">Extra</th><th class="text-end">Subtotal</th></tr></thead>
          <tbody>
            <?php foreach ($items as $it): ?>
              <tr>
                <td>
                  <strong><?= e($it['suit_type']) ?></strong>
                  <?php if ($it['notes']): ?><div class="small text-muted"><?= e($it['notes']) ?></div><?php endif; ?>
                </td>
                <td class="small"><?= e($it['fabric_details'] ?: '—') ?></td>
                <td class="text-center"><?= (int)$it['quantity'] ?></td>
                <td class="text-end tabular-nums"><?= e(money($it['unit_stitching_charge'])) ?></td>
                <td class="text-end tabular-nums"><?= e(money($it['additional_charge'])) ?></td>
                <td class="text-end tabular-nums fw-semibold"><?= e(money($it['line_total'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($order['special_instructions']): ?>
        <div class="px-4 py-3 border-top small" style="border-color:var(--gs-border)!important;background:var(--gs-surface-alt);">
          <strong class="text-muted text-uppercase d-block mb-1">Special Instructions</strong>
          <?= nl2br(e($order['special_instructions'])) ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Linked Measurement Snapshot -->
    <div class="gs-card mb-4">
      <div class="gs-card-header">
        <h5 class="gs-card-title"><i class="bi bi-rulers text-warning me-2"></i>Measurement Reference</h5>
        <?php if (!empty($order['measurement_id'])): ?>
          <a href="<?= e(url('measurements/print.php?id=' . (int)$order['measurement_id'])) ?>" target="_blank" class="btn btn-sm btn-gs-outline"><i class="bi bi-printer me-1"></i>Print Sheet</a>
        <?php endif; ?>
      </div>
      <div class="gs-card-body">
        <?php if (!$snapshot): ?>
          <div class="text-muted small">No measurement profile attached to this order.</div>
        <?php else: ?>
          <div class="mb-2 small text-muted">
            Snapshot: <strong class="text-reset"><?= e($snapshot['profile_name'] ?? 'Saved Profile') ?></strong>
            (<?= e($snapshot['garment_category'] ?? '') ?>, unit: <?= e($snapshot['unit'] ?? 'in') ?>)
          </div>
          <div class="row g-2">
            <?php foreach ($groups as $grp): foreach ($grp['fields'] as $fk => $fl): if (isset($snapshot[$fk]) && $snapshot[$fk] !== null && $snapshot[$fk] !== ''): ?>
              <div class="col-4 col-sm-3 col-md-2">
                <div class="gs-measure-tile">
                  <div class="label"><?= e($fl) ?></div>
                  <div class="val fs-6"><?= e($snapshot[$fk]) ?></div>
                </div>
              </div>
            <?php endif; endforeach; endforeach; ?>
          </div>
          <?php if (!empty($snapshot['additional_measurements'])): ?>
            <div class="small mt-2"><strong>Additional:</strong> <?= e($snapshot['additional_measurements']) ?></div>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- Payments Ledger -->
    <div class="gs-card">
      <div class="gs-card-header">
        <h5 class="gs-card-title">Payment History</h5>
        <?php if ((float)$order['balance_due'] > 0 && $order['status'] !== 'cancelled'): ?>
          <a href="<?= e(url('payments/create.php?order_id=' . $id)) ?>" class="btn btn-sm btn-gs-gold">+ Record Payment</a>
        <?php endif; ?>
      </div>
      <div class="table-responsive">
        <table class="gs-table">
          <thead><tr><th>Payment #</th><th>Type</th><th>Method</th><th>Date</th><th class="text-end">Amount</th><th>Status</th><th class="text-end">Action</th></tr></thead>
          <tbody>
            <?php if (!$payments): ?>
              <tr><td colspan="7" class="text-center text-muted py-4">No payments recorded yet.</td></tr>
            <?php else: foreach ($payments as $p): ?>
              <tr>
                <td class="small fw-semibold"><?= e($p['payment_code']) ?><?php if ($p['reference_number']): ?><div class="text-muted fw-normal">Ref: <?= e($p['reference_number']) ?></div><?php endif; ?></td>
                <td class="small text-capitalize"><?= e($p['payment_type']) ?></td>
                <td class="small"><?= e($p['payment_method']) ?></td>
                <td class="small text-muted text-nowrap"><?= e(fmt_datetime($p['payment_date'])) ?></td>
                <td class="text-end tabular-nums fw-semibold <?= $p['status'] === 'voided' ? 'text-decoration-line-through text-muted' : '' ?>"><?= e(money($p['amount'])) ?></td>
                <td><span class="gs-badge <?= $p['status'] === 'completed' ? 'badge-pay-paid' : 'badge-status-cancelled' ?>"><?= e(ucfirst($p['status'])) ?></span></td>
                <td class="text-end">
                  <?php if ($p['status'] === 'completed' && has_role(['super_admin'])): ?>
                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2"
                            data-confirm-action="<?= e(url('payments/void.php')) ?>"
                            data-confirm-id="<?= (int)$p['id'] ?>"
                            data-confirm-title="Void Payment"
                            data-confirm-message="Void payment <?= e($p['payment_code']) ?> (<?= e(money($p['amount'])) ?>)? This keeps the audit record and recalculates order balance."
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
  </div>

  <!-- Right Column: Customer + Financial Summary + Receipts -->
  <div class="col-lg-4">
    <div class="gs-summary-card mb-4">
      <div class="gs-eyebrow mb-1">Financial Summary</div>
      <div class="gs-summary-row"><span>Stitching Charges</span><span class="tabular-nums"><?= e(money($order['stitching_charges'])) ?></span></div>
      <div class="gs-summary-row"><span>Additional Charges</span><span class="tabular-nums"><?= e(money($order['additional_charges'])) ?></span></div>
      <div class="gs-summary-row"><span>Discount</span><span class="tabular-nums text-warning">- <?= e(money($order['discount'])) ?></span></div>
      <div class="gs-summary-total"><span>Total Amount</span><span class="tabular-nums"><?= e(money($order['total_amount'])) ?></span></div>
      <div class="gs-summary-row mt-2"><span>Paid (Verified)</span><span class="tabular-nums text-success"><?= e(money($order['amount_paid'])) ?></span></div>
      <div class="gs-summary-row"><span>Remaining Balance</span><strong class="tabular-nums fs-5 <?= (float)$order['balance_due'] > 0 ? 'text-danger' : 'text-success' ?>"><?= e(money($order['balance_due'])) ?></strong></div>
    </div>

    <div class="gs-card mb-4">
      <div class="gs-card-header"><h5 class="gs-card-title">Customer</h5></div>
      <div class="gs-card-body small">
        <div class="d-flex align-items-center gap-2 mb-3">
          <span class="gs-avatar"><?= e(initials($order['full_name'])) ?></span>
          <div>
            <a href="<?= e(url('customers/view.php?id=' . (int)$order['customer_id'])) ?>" class="fw-bold fs-6 d-block"><?= e($order['full_name']) ?></a>
            <span class="text-muted"><?= e($order['customer_code']) ?></span>
          </div>
        </div>
        <div class="mb-1"><i class="bi bi-telephone me-2 text-muted"></i><?= e($order['mobile_number']) ?></div>
        <?php if ($order['whatsapp_number']): ?><div class="mb-1 text-success"><i class="bi bi-whatsapp me-2"></i><?= e($order['whatsapp_number']) ?></div><?php endif; ?>
        <?php if ($order['address']): ?><div class="text-muted mt-2"><?= e($order['address']) ?></div><?php endif; ?>
      </div>
    </div>

    <div class="gs-card">
      <div class="gs-card-header">
        <h5 class="gs-card-title">Receipts (<?= count($receipts) ?>)</h5>
        <a href="<?= e(url('receipts/generate.php?order_id=' . $id . '&force=1')) ?>" class="small fw-semibold">+ New Receipt</a>
      </div>
      <div class="gs-card-body d-flex flex-column gap-2">
        <?php if (!$receipts): ?>
          <div class="small text-muted">No receipt issued yet.</div>
        <?php else: foreach ($receipts as $rc): ?>
          <div class="d-flex justify-content-between align-items-center p-2 rounded-3 border" style="border-color:var(--gs-border)!important;">
            <div>
              <div class="fw-semibold small"><?= e($rc['receipt_number']) ?></div>
              <div class="text-muted" style="font-size:.73rem;"><?= e(fmt_datetime($rc['issued_at'])) ?> · Printed <?= (int)$rc['reprint_count'] ?>×</div>
            </div>
            <div class="d-flex gap-1">
              <a href="<?= e(url('receipts/view.php?id=' . (int)$rc['id'])) ?>" class="btn btn-sm btn-gs-outline py-1 px-2">View</a>
              <a href="<?= e(url('receipts/print.php?id=' . (int)$rc['id'])) ?>" target="_blank" class="btn btn-sm btn-gs-gold py-1 px-2"><i class="bi bi-printer"></i></a>
            </div>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </div>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
