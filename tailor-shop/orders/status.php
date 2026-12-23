<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();

if (!is_post()) {
    redirect('orders/index.php');
}
require_csrf();

$orderId = (int)($_POST['order_id'] ?? 0);
$newStatus = trim((string)($_POST['status'] ?? ''));
$redir = trim((string)($_POST['redirect'] ?? ''));

if (!array_key_exists($newStatus, order_statuses())) {
    flash('danger', 'Invalid order status.');
    redirect('orders/index.php');
}

$pdo = db();
$stmt = $pdo->prepare('SELECT id, order_code, status FROM orders WHERE id = ? LIMIT 1');
$stmt->execute([$orderId]);
$order = $stmt->fetch();
if (!$order) {
    flash('danger', 'Order not found.');
    redirect('orders/index.php');
}

$deliveredAtSql = $newStatus === 'delivered' ? 'COALESCE(delivered_at, NOW())' : ($newStatus === 'cancelled' ? 'delivered_at' : 'NULL');
$upd = $pdo->prepare("UPDATE orders SET status = ?, delivered_at = {$deliveredAtSql} WHERE id = ?");
$upd->execute([$newStatus, $orderId]);

$label = order_statuses()[$newStatus]['label'];
log_activity('order_status_changed', "Order {$order['order_code']} status changed from {$order['status']} to {$newStatus}.", 'order', $orderId);
flash('success', "Order {$order['order_code']} marked as {$label}.");

if ($redir !== '' && str_starts_with($redir, '/') && !str_starts_with($redir, '//')) {
    header('Location: ' . $redir);
    exit;
}
redirect('orders/view.php?id=' . $orderId);
