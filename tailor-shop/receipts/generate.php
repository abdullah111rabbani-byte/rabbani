<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_auth();
$pdo = db();
$settings = get_settings();

$orderId = (int)($_GET['order_id'] ?? 0);
$paymentId = (int)($_GET['payment_id'] ?? 0);
$force = !empty($_GET['force']);

if ($orderId <= 0) {
    redirect('receipts/index.php');
}

// Check if an existing receipt already exists unless force=1
if (!$force) {
    if ($paymentId > 0) {
        $chk = $pdo->prepare('SELECT id FROM receipts WHERE order_id = ? AND payment_id = ? ORDER BY id DESC LIMIT 1');
        $chk->execute([$orderId, $paymentId]);
        if ($rid = $chk->fetchColumn()) {
            redirect('receipts/view.php?id=' . (int)$rid);
        }
    }
    $chk = $pdo->prepare('SELECT id FROM receipts WHERE order_id = ? ORDER BY id DESC LIMIT 1');
    $chk->execute([$orderId]);
    if ($rid = $chk->fetchColumn()) {
        redirect('receipts/view.php?id=' . (int)$rid);
    }
}

$pdo->beginTransaction();
try {
    $oStmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
    $oStmt->execute([$orderId]);
    $order = $oStmt->fetch();
    if (!$order) {
        $pdo->rollBack();
        flash('danger', 'Order not found.');
        redirect('orders/index.php');
    }

    $fin = sync_order_financials($pdo, $orderId);
    $subtotal = (float)$order['stitching_charges'] + (float)$order['additional_charges'];
    $rcpNumber = next_code($pdo, 'receipts', 'receipt_number', $settings['receipt_prefix']);

    $ins = $pdo->prepare(
        'INSERT INTO receipts (
            receipt_number, order_id, customer_id, payment_id, issued_at, return_date,
            subtotal_amount, discount_amount, total_amount, advance_paid_snapshot, balance_snapshot,
            payment_status_snapshot, notes, issued_by
        ) VALUES (?,?,?,?,NOW(),?,?,?,?,?,?,?,?,?)'
    );
    $ins->execute([
        $rcpNumber, $orderId, (int)$order['customer_id'], $paymentId > 0 ? $paymentId : null,
        $order['delivery_date'], $subtotal, (float)$order['discount'],
        $fin['total_amount'], $fin['amount_paid'], $fin['balance_due'],
        $fin['payment_status'], 'Generated from live order & payment ledger.', (int)$user['id'],
    ]);
    $newId = (int)$pdo->lastInsertId();
    $pdo->commit();

    log_activity('receipt_generated', "Generated receipt {$rcpNumber} for order {$order['order_code']}.", 'receipt', $newId);
    flash('success', "Receipt {$rcpNumber} generated.");
    redirect('receipts/view.php?id=' . $newId);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[ReceiptGenerate] ' . $e->getMessage());
    flash('danger', 'Could not generate receipt.');
    redirect('orders/view.php?id=' . $orderId);
}
