<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pdo = db();
$settings = get_settings();

$id = (int)($_GET['id'] ?? 0);
$format = ($_GET['format'] ?? 'a4') === 'thermal' ? 'thermal' : 'a4';
$autoPrint = !empty($_GET['autoprint']);

$stmt = $pdo->prepare(
    'SELECT r.*, o.order_code, o.order_date, o.delivery_date, o.stitching_charges, o.additional_charges,
            o.discount, o.measurement_snapshot, o.special_instructions,
            c.customer_code, c.full_name, c.mobile_number, c.address
     FROM receipts r
     JOIN orders o ON o.id = r.order_id
     JOIN customers c ON c.id = r.customer_id
     WHERE r.id = ? LIMIT 1'
);
$stmt->execute([$id]);
$r = $stmt->fetch();
if (!$r) {
    flash('danger', 'Receipt not found.');
    redirect('receipts/index.php');
}

// Track reprint count safely
$pdo->prepare('UPDATE receipts SET reprint_count = reprint_count + 1, last_printed_at = NOW() WHERE id = ?')->execute([$id]);
log_activity('receipt_printed', "Printed receipt {$r['receipt_number']} ({$format}).", 'receipt', $id);

$iStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC');
$iStmt->execute([(int)$r['order_id']]);
$items = $iStmt->fetchAll();

$pStmt = $pdo->prepare("SELECT * FROM payments WHERE order_id = ? AND status = 'completed' ORDER BY payment_date ASC, id ASC");
$pStmt->execute([(int)$r['order_id']]);
$payments = $pStmt->fetchAll();

$livePaid = 0.0;
foreach ($payments as $p) $livePaid += (float)$p['amount'];
$subtotal = (float)$r['stitching_charges'] + (float)$r['additional_charges'];
$discount = (float)$r['discount'];
$netTotal = max(0.0, round($subtotal - $discount, 2));
$balance = max(0.0, round($netTotal - $livePaid, 2));
$payStatus = ($netTotal <= 0.001 || $livePaid >= $netTotal - 0.001) ? 'PAID' : ($livePaid > 0.001 ? 'PARTIAL' : 'UNPAID');
$snapshot = $r['measurement_snapshot'] ? json_decode($r['measurement_snapshot'], true) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Receipt <?= e($r['receipt_number']) ?> — <?= e($settings['business_name']) ?></title>
  <link href="<?= e(url('assets/vendor/bootstrap/bootstrap.min.css')) ?>" rel="stylesheet">
  <link href="<?= e(url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>" rel="stylesheet">
  <link href="<?= e(url('assets/css/print.css')) ?>" rel="stylesheet">
</head>
<body class="print-body">
<div class="print-toolbar no-print">
  <div><strong><?= e($r['receipt_number']) ?></strong> · <?= strtoupper($format) ?> Layout</div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="<?= e(url('receipts/view.php?id=' . $id)) ?>" class="btn btn-sm btn-outline-light">Back</a>
    <a href="<?= e(url('receipts/print.php?id=' . $id . '&format=' . ($format === 'a4' ? 'thermal' : 'a4'))) ?>" class="btn btn-sm btn-outline-warning">
      Switch to <?= $format === 'a4' ? '80mm Thermal' : 'A4 Invoice' ?>
    </a>
    <button type="button" onclick="window.print()" class="btn btn-sm btn-warning fw-semibold"><i class="bi bi-printer me-1"></i>Print / Save PDF</button>
  </div>
</div>

<?php if ($format === 'thermal'): ?>
  <div class="print-sheet thermal">
    <div class="text-center pb-2 mb-2" style="border-bottom:1px dashed #333;">
      <div class="mb-1"><?= render_brand_logo(38) ?></div>
      <div class="fw-bold fs-6"><?= e($settings['business_name']) ?></div>
      <div style="font-size:.7rem;"><?= e($settings['address']) ?></div>
      <div style="font-size:.7rem;"><?= e($settings['phone']) ?></div>
    </div>
    <div class="mb-2" style="font-size:.74rem;">
      <div class="d-flex justify-content-between"><span>Receipt:</span><strong><?= e($r['receipt_number']) ?></strong></div>
      <div class="d-flex justify-content-between"><span>Order:</span><span><?= e($r['order_code']) ?></span></div>
      <div class="d-flex justify-content-between"><span>Date:</span><span><?= e(fmt_datetime($r['issued_at'])) ?></span></div>
      <div class="d-flex justify-content-between"><span>Return Date:</span><strong><?= e(fmt_date($r['delivery_date'])) ?></strong></div>
      <div class="d-flex justify-content-between"><span>Customer:</span><strong><?= e($r['full_name']) ?></strong></div>
      <div class="d-flex justify-content-between"><span>Mobile:</span><span><?= e($r['mobile_number']) ?></span></div>
    </div>
    <table style="width:100%;border-top:1px dashed #333;border-bottom:1px dashed #333;font-size:.73rem;margin:8px 0;">
      <tbody>
        <?php foreach ($items as $it): ?>
          <tr>
            <td style="padding:4px 0;"><?= e($it['suit_type']) ?> ×<?= (int)$it['quantity'] ?></td>
            <td style="text-align:right;padding:4px 0;"><?= e(money($it['line_total'], false)) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div style="font-size:.76rem;">
      <div class="d-flex justify-content-between"><span>Subtotal:</span><span><?= e(money($subtotal)) ?></span></div>
      <div class="d-flex justify-content-between"><span>Discount:</span><span>- <?= e(money($discount)) ?></span></div>
      <div class="d-flex justify-content-between fw-bold fs-6 mt-1"><span>TOTAL:</span><span><?= e(money($netTotal)) ?></span></div>
      <div class="d-flex justify-content-between"><span>Paid:</span><span><?= e(money($livePaid)) ?></span></div>
      <div class="d-flex justify-content-between fw-bold"><span>Balance:</span><span><?= e(money($balance)) ?></span></div>
      <div class="text-center mt-2 fw-bold">STATUS: <?= $payStatus ?></div>
    </div>
    <div class="text-center mt-3 pt-2" style="border-top:1px dashed #333;font-size:.68rem;">
      <?= e($settings['receipt_footer']) ?>
    </div>
  </div>
<?php else: ?>
  <div class="print-sheet">
    <div class="print-header">
      <div class="d-flex align-items-center gap-3">
        <?= render_brand_logo(58) ?>
        <div>
          <h1 class="print-brand-title"><?= e($settings['business_name']) ?></h1>
          <div class="small text-muted"><?= e($settings['tagline']) ?></div>
          <div class="small text-muted"><?= e($settings['address']) ?></div>
          <div class="small text-muted">Tel: <?= e($settings['phone']) ?><?php if ($settings['email']): ?> · <?= e($settings['email']) ?><?php endif; ?></div>
        </div>
      </div>
      <div class="text-end">
        <h2 class="print-meta-title">Receipt</h2>
        <div class="small mt-1">
          <div><strong># <?= e($r['receipt_number']) ?></strong></div>
          <div>Order: <?= e($r['order_code']) ?></div>
          <div>Date: <?= e(fmt_date($r['issued_at'])) ?></div>
          <div>Return Date: <strong><?= e(fmt_date($r['delivery_date'])) ?></strong></div>
        </div>
      </div>
    </div>

    <div class="row g-3 mb-3 p-3 rounded" style="background:#faf7ee;border:1px solid #e5dec9;">
      <div class="col-6">
        <div class="small text-uppercase text-muted">Customer Information</div>
        <div class="fw-bold fs-6"><?= e($r['full_name']) ?> (<?= e($r['customer_code']) ?>)</div>
        <div class="small"><?= e($r['mobile_number']) ?></div>
        <?php if ($r['address']): ?><div class="small text-muted"><?= e($r['address']) ?></div><?php endif; ?>
      </div>
      <div class="col-6 text-end">
        <div class="small text-uppercase text-muted">Payment Status</div>
        <div class="fw-bold fs-5" style="color:<?= $payStatus === 'PAID' ? '#047857' : ($payStatus === 'PARTIAL' ? '#b45309' : '#b91c1c') ?>;"><?= $payStatus ?></div>
        <div class="small text-muted">Order Date: <?= e(fmt_date($r['order_date'])) ?></div>
      </div>
    </div>

    <table class="print-table">
      <thead><tr><th>Suit Item</th><th>Fabric Details</th><th style="text-align:center;">Qty</th><th style="text-align:right;">Unit Charge</th><th style="text-align:right;">Additional</th><th style="text-align:right;">Line Total</th></tr></thead>
      <tbody>
        <?php foreach ($items as $it): ?>
          <tr>
            <td class="fw-semibold"><?= e($it['suit_type']) ?></td>
            <td><?= e($it['fabric_details'] ?: '—') ?></td>
            <td style="text-align:center;"><?= (int)$it['quantity'] ?></td>
            <td style="text-align:right;"><?= e(money($it['unit_stitching_charge'])) ?></td>
            <td style="text-align:right;"><?= e(money($it['additional_charge'])) ?></td>
            <td style="text-align:right;font-weight:600;"><?= e(money($it['line_total'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <?php if ($snapshot): ?>
      <div class="p-2 px-3 mb-3 small rounded" style="border:1px dashed #c8c0ab;">
        <strong>Measurements (<?= e($snapshot['profile_name'] ?? 'Ref') ?>, <?= e($snapshot['unit'] ?? 'in') ?>):</strong>
        <?php $parts = []; foreach (['length'=>'L','shoulder'=>'Sh','chest'=>'Ch','waist'=>'W','hip'=>'H','sleeves'=>'Slv','collar'=>'Col','ban'=>'Ban','shalwar'=>'Shl','pancha'=>'Pan'] as $k => $lbl) {
          if (isset($snapshot[$k]) && $snapshot[$k] !== null && $snapshot[$k] !== '') $parts[] = "{$lbl}: {$snapshot[$k]}";
        } echo e(implode(' | ', $parts)); ?>
      </div>
    <?php endif; ?>

    <div class="row g-3 mt-2">
      <div class="col-6 small">
        <div class="fw-bold text-uppercase text-muted mb-1">Payments Received</div>
        <?php if (!$payments): ?>
          <div class="text-muted">No payments recorded yet.</div>
        <?php else: foreach ($payments as $p): ?>
          <div class="d-flex justify-content-between py-1 border-bottom">
            <span><?= e($p['payment_code']) ?> (<?= e($p['payment_method']) ?>)</span>
            <strong><?= e(money($p['amount'])) ?></strong>
          </div>
        <?php endforeach; endif; ?>
      </div>
      <div class="col-6">
        <table class="print-totals">
          <tr><td>Subtotal</td><td style="text-align:right;"><?= e(money($subtotal)) ?></td></tr>
          <tr><td>Discount</td><td style="text-align:right;">- <?= e(money($discount)) ?></td></tr>
          <tr class="grand"><td>Total Amount</td><td style="text-align:right;"><?= e(money($netTotal)) ?></td></tr>
          <tr><td>Advance / Paid</td><td style="text-align:right;color:#047857;font-weight:600;"><?= e(money($livePaid)) ?></td></tr>
          <tr><td><strong>Remaining Balance</strong></td><td style="text-align:right;font-weight:700;color:<?= $balance > 0 ? '#b91c1c' : '#047857' ?>;"><?= e(money($balance)) ?></td></tr>
        </table>
      </div>
    </div>

    <div class="d-flex justify-content-between align-items-end mt-5 pt-3">
      <div class="sig-line">Authorized Signature</div>
      <div class="sig-line">Customer Signature</div>
    </div>

    <div class="print-footer">
      <?= e($settings['receipt_footer']) ?><br>
      <span style="font-size:.7rem;">Tip: Choose "Save as PDF" as the destination in the print dialog to download a PDF copy.</span>
    </div>
  </div>
<?php endif; ?>

<?php if ($autoPrint): ?>
  <script>window.addEventListener('load', () => setTimeout(() => window.print(), 350));</script>
<?php endif; ?>
</body>
</html>
