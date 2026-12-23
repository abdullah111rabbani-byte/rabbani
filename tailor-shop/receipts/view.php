<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pdo = db();
$settings = get_settings();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT r.*, o.order_code, o.order_date, o.delivery_date, o.suit_type, o.quantity,
            o.stitching_charges, o.additional_charges, o.discount, o.measurement_snapshot, o.special_instructions,
            o.total_amount AS live_total, o.amount_paid AS live_paid, o.balance_due AS live_balance, o.payment_status AS live_pay_status,
            c.customer_code, c.full_name, c.mobile_number, c.whatsapp_number, c.address, c.email,
            u.full_name AS issued_by_name
     FROM receipts r
     JOIN orders o ON o.id = r.order_id
     JOIN customers c ON c.id = r.customer_id
     LEFT JOIN users u ON u.id = r.issued_by
     WHERE r.id = ? LIMIT 1'
);
$stmt->execute([$id]);
$r = $stmt->fetch();
if (!$r) {
    flash('danger', 'Receipt not found.');
    redirect('receipts/index.php');
}

$iStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC');
$iStmt->execute([(int)$r['order_id']]);
$items = $iStmt->fetchAll();

// Live completed payments for authoritative receipt calculation
$pStmt = $pdo->prepare("SELECT * FROM payments WHERE order_id = ? AND status = 'completed' ORDER BY payment_date ASC, id ASC");
$pStmt->execute([(int)$r['order_id']]);
$payments = $pStmt->fetchAll();

$livePaid = 0.0;
foreach ($payments as $pay) $livePaid += (float)$pay['amount'];
$subtotal = (float)$r['stitching_charges'] + (float)$r['additional_charges'];
$discount = (float)$r['discount'];
$netTotal = max(0.0, round($subtotal - $discount, 2));
$balance = max(0.0, round($netTotal - $livePaid, 2));
$payStatus = ($netTotal <= 0.001 || $livePaid >= $netTotal - 0.001) ? 'paid' : ($livePaid > 0.001 ? 'partial' : 'unpaid');

$snapshot = $r['measurement_snapshot'] ? json_decode($r['measurement_snapshot'], true) : null;
$wa = whatsapp_url($r['whatsapp_number'] ?: $r['mobile_number'], "Assalam-o-Alaikum {$r['full_name']}, receipt {$r['receipt_number']} for order {$r['order_code']} at {$settings['business_name']}. Total: " . money($netTotal) . ', Paid: ' . money($livePaid) . ', Balance: ' . money($balance) . ', Return Date: ' . fmt_date($r['delivery_date']) . '.');

$pageTitle = 'Receipt ' . $r['receipt_number'];
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head no-print">
  <div>
    <div class="gs-eyebrow">Official Receipt</div>
    <h1 class="gs-page-title"><?= e($r['receipt_number']) ?></h1>
    <p class="gs-page-subtitle">Order <?= e($r['order_code']) ?> · Issued <?= e(fmt_datetime($r['issued_at'])) ?><?php if ((int)$r['reprint_count'] > 0): ?> · Printed <?= (int)$r['reprint_count'] ?>×<?php endif; ?></p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($wa): ?>
      <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-gs-wa"><i class="bi bi-whatsapp me-1"></i>Share via WhatsApp</a>
    <?php endif; ?>
    <a href="<?= e(url('receipts/print.php?id=' . $id . '&format=thermal')) ?>" target="_blank" class="btn btn-gs-outline"><i class="bi bi-receipt me-1"></i>Thermal 80mm</a>
    <a href="<?= e(url('receipts/print.php?id=' . $id . '&autoprint=1')) ?>" target="_blank" class="btn btn-gs-dark"><i class="bi bi-file-earmark-pdf me-1"></i>Download PDF</a>
    <a href="<?= e(url('receipts/print.php?id=' . $id)) ?>" target="_blank" class="btn btn-gs-gold"><i class="bi bi-printer me-1"></i>Print Receipt</a>
  </div>
</div>

<div class="gs-card mx-auto" style="max-width:860px;">
  <div class="gs-card-body p-4 p-md-5">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 pb-4 mb-4 border-bottom" style="border-color:var(--gs-gold-border)!important;">
      <div class="d-flex align-items-center gap-3">
        <?= render_brand_logo(58) ?>
        <div>
          <h2 class="gs-serif fw-bold mb-0"><?= e($settings['business_name']) ?></h2>
          <div class="small text-muted"><?= e($settings['tagline']) ?></div>
          <div class="small text-muted"><?= e($settings['address']) ?> · <?= e($settings['phone']) ?></div>
        </div>
      </div>
      <div class="text-md-end">
        <div class="gs-eyebrow fs-6">Tailoring Receipt</div>
        <div class="fw-bold fs-5"><?= e($r['receipt_number']) ?></div>
        <div class="small text-muted">Date: <?= e(fmt_date($r['issued_at'])) ?></div>
        <div class="mt-1"><?= payment_status_badge($payStatus) ?></div>
      </div>
    </div>

    <div class="row g-3 mb-4 p-3 rounded-3" style="background:var(--gs-surface-alt);border:1px solid var(--gs-border);">
      <div class="col-md-4"><div class="small text-muted text-uppercase">Billed To</div><div class="fw-bold fs-6"><?= e($r['full_name']) ?></div><div class="small text-muted"><?= e($r['customer_code']) ?></div></div>
      <div class="col-md-4"><div class="small text-muted text-uppercase">Contact</div><div class="small fw-semibold"><?= e($r['mobile_number']) ?></div><div class="small text-muted"><?= e($r['address'] ?: '—') ?></div></div>
      <div class="col-md-4 text-md-end"><div class="small text-muted text-uppercase">Order &amp; Return Date</div><div class="fw-bold"><a href="<?= e(url('orders/view.php?id=' . (int)$r['order_id'])) ?>"><?= e($r['order_code']) ?></a></div><div class="small">Return: <strong><?= e(fmt_date($r['delivery_date'])) ?></strong></div></div>
    </div>

    <div class="table-responsive mb-3">
      <table class="gs-table">
        <thead><tr><th>Suit Description</th><th>Fabric</th><th class="text-center">Qty</th><th class="text-end">Unit</th><th class="text-end">Extra</th><th class="text-end">Amount</th></tr></thead>
        <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td class="fw-semibold"><?= e($it['suit_type']) ?></td>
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

    <?php if ($snapshot): ?>
      <div class="p-3 rounded-3 mb-4 small" style="background:var(--gs-surface-alt);border:1px dashed var(--gs-gold-border);">
        <strong class="text-uppercase d-block mb-1" style="color:var(--gs-gold);">Measurement Reference (<?= e($snapshot['profile_name'] ?? 'Saved') ?> · <?= e($snapshot['unit'] ?? 'in') ?>)</strong>
        <div class="d-flex flex-wrap gap-3">
          <?php foreach (['length'=>'L','shoulder'=>'Sh','chest'=>'Ch','waist'=>'W','hip'=>'H','sleeves'=>'Slv','collar'=>'Col','ban'=>'Ban','shalwar'=>'Shl','pancha'=>'Pan'] as $k => $lbl):
            if (isset($snapshot[$k]) && $snapshot[$k] !== null && $snapshot[$k] !== ''): ?>
              <span><?= $lbl ?>: <strong><?= e($snapshot[$k]) ?></strong></span>
          <?php endif; endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="row g-4 align-items-start">
      <div class="col-md-6">
        <div class="small text-uppercase fw-bold text-muted mb-2">Verified Payment Records</div>
        <?php if (!$payments): ?>
          <div class="small text-muted">No completed payments yet.</div>
        <?php else: foreach ($payments as $p): ?>
          <div class="d-flex justify-content-between small py-1 border-bottom" style="border-color:var(--gs-border)!important;">
            <span><?= e($p['payment_code']) ?> · <?= e($p['payment_method']) ?> (<?= e(fmt_date($p['payment_date'])) ?>)</span>
            <strong class="tabular-nums"><?= e(money($p['amount'])) ?></strong>
          </div>
        <?php endforeach; endif; ?>
      </div>
      <div class="col-md-6">
        <div class="p-3 rounded-3 border" style="border-color:var(--gs-gold-border)!important;">
          <div class="d-flex justify-content-between py-1 small"><span class="text-muted">Subtotal</span><span class="tabular-nums"><?= e(money($subtotal)) ?></span></div>
          <div class="d-flex justify-content-between py-1 small"><span class="text-muted">Discount</span><span class="tabular-nums">- <?= e(money($discount)) ?></span></div>
          <div class="d-flex justify-content-between py-2 border-top border-bottom my-1 fw-bold fs-5" style="border-color:var(--gs-border-strong)!important;">
            <span>Total Amount</span><span class="tabular-nums"><?= e(money($netTotal)) ?></span>
          </div>
          <div class="d-flex justify-content-between py-1 small"><span class="text-muted">Total Paid / Advance</span><strong class="tabular-nums text-success"><?= e(money($livePaid)) ?></strong></div>
          <div class="d-flex justify-content-between py-1"><span class="fw-semibold">Remaining Balance</span><strong class="tabular-nums fs-5 <?= $balance > 0 ? 'text-danger' : 'text-success' ?>"><?= e(money($balance)) ?></strong></div>
        </div>
      </div>
    </div>

    <div class="text-center small text-muted mt-4 pt-3 border-top" style="border-color:var(--gs-border)!important;">
      <?= e($settings['receipt_footer']) ?>
    </div>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
