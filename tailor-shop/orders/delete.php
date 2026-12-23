<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_role(['super_admin', 'manager']);

if (!is_post()) {
    redirect('orders/index.php');
}
require_csrf();

$id = (int)($_POST['id'] ?? 0);
$pdo = db();
$stmt = $pdo->prepare('SELECT id, order_code FROM orders WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$order = $stmt->fetch();
if (!$order) {
    flash('danger', 'Order not found.');
    redirect('orders/index.php');
}

// Cancel order safely instead of deleting billing/payment audit trail
$upd = $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?");
$upd->execute([$id]);
log_activity('order_cancelled', "Cancelled order {$order['order_code']}.", 'order', $id);
flash('warning', "Order {$order['order_code']} cancelled. Audit and payment history preserved.");
redirect('orders/view.php?id=' . $id);
