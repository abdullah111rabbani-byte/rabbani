<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role(['super_admin']);

if (!is_post()) {
    redirect('payments/index.php');
}
require_csrf();

$id = (int)($_POST['id'] ?? 0);
$reason = trim((string)($_POST['reason'] ?? ''));
if ($reason === '') {
    flash('danger', 'A reason is required to void a payment.');
    redirect('payments/index.php');
}

$pdo = db();
$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare('SELECT * FROM payments WHERE id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $payment = $stmt->fetch();
    if (!$payment) {
        $pdo->rollBack();
        flash('danger', 'Payment record not found.');
        redirect('payments/index.php');
    }
    if ($payment['status'] === 'voided') {
        $pdo->rollBack();
        flash('warning', 'This payment is already voided.');
        redirect('payments/index.php');
    }

    $upd = $pdo->prepare("UPDATE payments SET status = 'voided', void_reason = ?, voided_by = ?, voided_at = NOW() WHERE id = ?");
    $upd->execute([$reason, (int)$user['id'], $id]);

    $fin = sync_order_financials($pdo, (int)$payment['order_id']);
    $pdo->commit();

    log_activity('payment_voided', "Voided payment {$payment['payment_code']} (" . money($payment['amount']) . "). Reason: {$reason}", 'payment', $id);
    flash('warning', "Payment {$payment['payment_code']} voided. Order balance updated to " . money($fin['balance_due']) . '.');
    redirect('orders/view.php?id=' . (int)$payment['order_id']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[PaymentVoid] ' . $e->getMessage());
    flash('danger', 'Failed to void payment.');
    redirect('payments/index.php');
}
