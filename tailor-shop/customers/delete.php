<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_role(['super_admin', 'manager']);

if (!is_post()) {
    redirect('customers/index.php');
}
require_csrf();

$id = (int)($_POST['id'] ?? 0);
$pdo = db();

$stmt = $pdo->prepare('SELECT id, customer_code, full_name FROM customers WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$cust = $stmt->fetch();
if (!$cust) {
    flash('danger', 'Customer not found.');
    redirect('customers/index.php');
}

// Never cascade-delete customers with historical orders or payments
$oCount = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE customer_id = ?');
$oCount->execute([$id]);
if ((int)$oCount->fetchColumn() > 0) {
    flash('warning', "Cannot delete {$cust['full_name']} because they have existing orders/receipts in the database.");
    redirect('customers/view.php?id=' . $id);
}

$del = $pdo->prepare('DELETE FROM customers WHERE id = ?');
$del->execute([$id]);
log_activity('customer_deleted', "Deleted customer {$cust['customer_code']} — {$cust['full_name']}.", 'customer', $id);
flash('success', "Customer {$cust['full_name']} deleted.");
redirect('customers/index.php');
