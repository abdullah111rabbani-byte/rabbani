<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_auth();
$pdo = db();
$settings = get_settings();
$methods = $settings['payment_methods_list'];

$preOrderId = (int)($_GET['order_id'] ?? $_POST['order_id'] ?? 0);
$openOrders = $pdo->query(
    "SELECT o.id, o.order_code, o.total_amount, o.amount_paid, o.balance_due, o.customer_id, c.full_name, c.mobile_number
     FROM orders o JOIN customers c ON c.id = o.customer_id
     WHERE o.status <> 'cancelled' AND o.balance_due > 0
     ORDER BY o.delivery_date ASC, o.id DESC"
)->fetchAll();

$errors = [];
$idempotencyKey = (string)($_POST['idempotency_key'] ?? new_idempotency_key());
$old = [
    'order_id'         => $preOrderId,
    'amount'           => '',
    'payment_type'     => 'partial',
    'payment_method'   => $methods[0] ?? 'Cash',
    'reference_number' => '',
    'payment_date'     => date('Y-m-d\TH:i'),
    'notes'            => '',
];

if ($preOrderId > 0 && !is_post()) {
    foreach ($openOrders as $oo) {
        if ((int)$oo['id'] === $preOrderId) {
            $old['amount'] = (string)$oo['balance_due'];
            $old['payment_type'] = (float)$oo['amount_paid'] <= 0 ? 'advance' : 'remaining';
            break;
        }
    }
}

if (is_post()) {
    require_csrf();
    $old['order_id'] = (int)($_POST['order_id'] ?? 0);
    $old['amount'] = trim((string)($_POST['amount'] ?? ''));
    $old['payment_type'] = in_array($_POST['payment_type'] ?? 'partial', ['advance', 'partial', 'remaining', 'full'], true) ? $_POST['payment_type'] : 'partial';
    $old['payment_method'] = trim((string)($_POST['payment_method'] ?? ($methods[0] ?? 'Cash')));
    $old['reference_number'] = trim((string)($_POST['reference_number'] ?? ''));
    $old['payment_date'] = trim((string)($_POST['payment_date'] ?? date('Y-m-d\TH:i')));
    $old['notes'] = trim((string)($_POST['notes'] ?? ''));

    $amount = round((float)$old['amount'], 2);
    if ($old['order_id'] <= 0) $errors[] = 'Please select an order.';
    if ($amount <= 0) $errors[] = 'Payment amount must be greater than zero.';
    if (!in_array($old['payment_method'], $methods, true)) $old['payment_method'] = $methods[0] ?? 'Cash';

    // Validate timestamp
    $dt = DateTime::createFromFormat('Y-m-d\TH:i', $old['payment_date']) ?: new DateTime();
    $mysqlDate = $dt->format('Y-m-d H:i:s');

    if (!$errors) {
        // Check idempotency BEFORE starting transaction (fast path for duplicate clicks/reloads)
        $idemChk = $pdo->prepare('SELECT id, payment_code, order_id FROM payments WHERE idempotency_key = ? LIMIT 1');
        $idemChk->execute([hash('sha256', $idempotencyKey)]);
        if ($existing = $idemChk->fetch()) {
            flash('info', "Duplicate submission prevented! Payment {$existing['payment_code']} was already recorded.");
            redirect('orders/view.php?id=' . (int)$existing['order_id']);
        }

        $pdo->beginTransaction();
        try {
            // Lock the order row so concurrent submissions cannot overpay!
            $oStmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
            $oStmt->execute([$old['order_id']]);
            $order = $oStmt->fetch();
            if (!$order) {
                throw new RuntimeException('Order not found.');
            }
            if ($order['status'] === 'cancelled') {
                throw new RuntimeException('Cannot record a payment on a cancelled order.');
            }

            $finBefore = sync_order_financials($pdo, (int)$order['id']);
            if ($amount > $finBefore['balance_due'] + 0.01) {
                $pdo->rollBack();
                $errors[] = 'Amount exceeds the remaining balance of ' . money($finBefore['balance_due']) . '.';
            } else {
                // Clamp floating epsilon
                if ($amount > $finBefore['balance_due']) {
                    $amount = $finBefore['balance_due'];
                }

                $payCode = next_code($pdo, 'payments', 'payment_code', 'GS-PAY-');
                $ins = $pdo->prepare(
                    'INSERT INTO payments (
                        payment_code, order_id, customer_id, payment_type, amount,
                        payment_method, reference_number, payment_date, notes, status, idempotency_key, received_by
                    ) VALUES (?,?,?,?,?,?,?,?,?,"completed",?,?)'
                );
                $ins->execute([
                    $payCode, (int)$order['id'], (int)$order['customer_id'], $old['payment_type'],
                    $amount, $old['payment_method'],
                    $old['reference_number'] !== '' ? $old['reference_number'] : null,
                    $mysqlDate,
                    $old['notes'] !== '' ? $old['notes'] : null,
                    hash('sha256', $idempotencyKey),
                    (int)$user['id'],
                ]);
                $paymentId = (int)$pdo->lastInsertId();
                $finAfter = sync_order_financials($pdo, (int)$order['id']);

                // Create/issue receipt snapshot for this payment if requested
                $receiptId = null;
                if (!empty($_POST['issue_receipt'])) {
                    $rcpNum = next_code($pdo, 'receipts', 'receipt_number', $settings['receipt_prefix']);
                    $rIns = $pdo->prepare(
                        'INSERT INTO receipts (
                            receipt_number, order_id, customer_id, payment_id, issued_at, return_date,
                            subtotal_amount, discount_amount, total_amount, advance_paid_snapshot, balance_snapshot,
                            payment_status_snapshot, notes, issued_by
                        ) VALUES (?,?,?,?,NOW(),?,?,?,?,?,?,?,?,?)'
                    );
                    $subtotal = (float)$order['stitching_charges'] + (float)$order['additional_charges'];
                    $rIns->execute([
                        $rcpNum, (int)$order['id'], (int)$order['customer_id'], $paymentId,
                        $order['delivery_date'], $subtotal, (float)$order['discount'],
                        $finAfter['total_amount'], $finAfter['amount_paid'], $finAfter['balance_due'],
                        $finAfter['payment_status'], "Payment receipt for {$payCode} (" . money($amount) . ').',
                        (int)$user['id'],
                    ]);
                    $receiptId = (int)$pdo->lastInsertId();
                }

                $pdo->commit();
                log_activity('payment_recorded', "Recorded {$payCode} of " . money($amount) . " ({$old['payment_method']}) for order {$order['order_code']}.", 'payment', $paymentId);
                flash('success', "Payment {$payCode} of " . money($amount) . " recorded! Remaining balance: " . money($finAfter['balance_due']) . '.');

                if ($receiptId) {
                    redirect('receipts/view.php?id=' . $receiptId);
                }
                redirect('orders/view.php?id=' . (int)$order['id']);
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            // SQLSTATE 23000 duplicate idempotency_key safeguard
            if ((string)$ex->getCode() === '23000') {
                flash('info', 'Duplicate payment prevented automatically.');
                redirect('orders/view.php?id=' . $old['order_id']);
            }
            error_log('[PaymentCreate] ' . $ex->getMessage());
            $errors[] = 'Database error while recording payment.';
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $ex->getMessage();
        }
    }
}

$pageTitle = 'Record Payment';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">Record Payment</h1>
    <p class="gs-page-subtitle">Protected with a unique idempotency token so double-clicks or refreshes never create duplicate entries.</p>
  </div>
  <a href="<?= e(url('payments/index.php')) ?>" class="btn btn-gs-outline"><i class="bi bi-arrow-left me-1"></i>Payment Ledger</a>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="gs-card" style="max-width:780px;">
  <div class="gs-card-body">
    <?php if (!$openOrders): ?>
      <div class="gs-empty"><i class="bi bi-check2-all text-success"></i><div class="fw-semibold">All active orders are fully paid!</div><div class="small">There are no outstanding balances waiting to be collected.</div></div>
    <?php else: ?>
      <form method="post" data-guard-submit>
        <?= csrf_field() ?>
        <input type="hidden" name="idempotency_key" value="<?= e($idempotencyKey) ?>">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label">Select Order with Pending Balance *</label>
            <select name="order_id" id="payOrderSelect" class="form-select" required>
              <option value="">— Choose Order —</option>
              <?php foreach ($openOrders as $oo): ?>
                <option value="<?= (int)$oo['id'] ?>"
                        data-balance="<?= e($oo['balance_due']) ?>"
                        data-paid="<?= e($oo['amount_paid']) ?>"
                        data-total="<?= e($oo['total_amount']) ?>"
                        <?= $old['order_id'] === (int)$oo['id'] ? 'selected' : '' ?>>
                  <?= e($oo['order_code'] . ' — ' . $oo['full_name'] . ' | Balance: ' . money($oo['balance_due']) . ' (Total: ' . money($oo['total_amount']) . ')') ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="small text-muted mt-1" id="orderBalanceHint"></div>
          </div>

          <div class="col-md-4">
            <label class="form-label">Payment Amount *</label>
            <div class="input-group">
              <span class="input-group-text"><?= e($settings['currency_symbol']) ?></span>
              <input type="number" step="0.01" min="0.01" name="amount" id="payAmountInput" class="form-control tabular-nums fw-bold" value="<?= e($old['amount']) ?>" required>
            </div>
          </div>
          <div class="col-md-4">
            <label class="form-label">Payment Type</label>
            <select name="payment_type" class="form-select">
              <option value="advance" <?= $old['payment_type'] === 'advance' ? 'selected' : '' ?>>Advance Payment</option>
              <option value="partial" <?= $old['payment_type'] === 'partial' ? 'selected' : '' ?>>Partial Payment</option>
              <option value="remaining" <?= $old['payment_type'] === 'remaining' ? 'selected' : '' ?>>Remaining Settlement</option>
              <option value="full" <?= $old['payment_type'] === 'full' ? 'selected' : '' ?>>Full Payment</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Payment Method</label>
            <select name="payment_method" class="form-select">
              <?php foreach ($methods as $pm): ?>
                <option value="<?= e($pm) ?>" <?= $old['payment_method'] === $pm ? 'selected' : '' ?>><?= e($pm) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Payment Date &amp; Time</label>
            <input type="datetime-local" name="payment_date" class="form-control" value="<?= e($old['payment_date']) ?>" required>
          </div>
          <div class="col-md-6">
            <label class="form-label">Bank / Transaction Reference (optional)</label>
            <input type="text" name="reference_number" class="form-control" value="<?= e($old['reference_number']) ?>" placeholder="e.g. TXN-88421">
          </div>
          <div class="col-12">
            <label class="form-label">Notes</label>
            <textarea name="notes" class="form-control" rows="2" placeholder="Optional payment notes..."><?= e($old['notes']) ?></textarea>
          </div>
          <div class="col-12">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="issue_receipt" value="1" id="issueReceiptChk" checked>
              <label class="form-check-label small" for="issueReceiptChk">Generate &amp; open printable receipt right after saving</label>
            </div>
          </div>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-4">
          <a href="<?= e(url('payments/index.php')) ?>" class="btn btn-gs-outline">Cancel</a>
          <button type="submit" class="btn btn-gs-gold"><i class="bi bi-check2-circle me-1"></i>Record Payment</button>
        </div>
      </form>
      <script>
      document.addEventListener('DOMContentLoaded', function () {
        const sel = document.getElementById('payOrderSelect');
        const amt = document.getElementById('payAmountInput');
        const hint = document.getElementById('orderBalanceHint');
        const sym = <?= json_encode($settings['currency_symbol']) ?>;
        function update() {
          const opt = sel.options[sel.selectedIndex];
          if (!opt || !opt.dataset.balance) { hint.textContent = ''; return; }
          hint.innerHTML = 'Total: <strong>' + sym + Number(opt.dataset.total).toLocaleString() + '</strong> · Paid: <strong class="text-success">' + sym + Number(opt.dataset.paid).toLocaleString() + '</strong> · Max Due: <strong class="text-danger">' + sym + Number(opt.dataset.balance).toLocaleString() + '</strong>';
          if (!amt.dataset.edited) amt.value = opt.dataset.balance;
        }
        amt.addEventListener('input', () => { amt.dataset.edited = '1'; });
        sel.addEventListener('change', () => { delete amt.dataset.edited; update(); });
        update();
      });
      </script>
    <?php endif; ?>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
