<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pdo = db();

$type = in_array($_GET['type'] ?? 'orders', ['sales', 'orders', 'customers', 'payments', 'outstanding'], true) ? $_GET['type'] : 'orders';
$from = is_valid_date((string)($_GET['from'] ?? '')) ? (string)$_GET['from'] : date('Y-m-01', strtotime('-5 months'));
$to = is_valid_date((string)($_GET['to'] ?? '')) ? (string)$_GET['to'] : date('Y-m-d');

$filename = "golden-stitch-{$type}-{$from}-to-{$to}.csv";
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');
// UTF-8 BOM for clean Excel compatibility
fwrite($out, "\xEF\xBB\xBF");

$writeRow = function (array $row) use ($out): void {
    fputcsv($out, array_map('csv_safe', $row));
};

if ($type === 'orders') {
    $writeRow(['Order Code', 'Customer ID', 'Customer Name', 'Mobile', 'Order Date', 'Delivery Date', 'Suit Type', 'Qty', 'Stitching', 'Additional', 'Discount', 'Total', 'Paid', 'Balance', 'Payment Status', 'Order Status']);
    $st = $pdo->prepare('SELECT o.*, c.customer_code, c.full_name, c.mobile_number FROM orders o JOIN customers c ON c.id=o.customer_id WHERE o.order_date BETWEEN ? AND ? ORDER BY o.order_date DESC');
    $st->execute([$from, $to]);
    foreach ($st->fetchAll() as $r) {
        $writeRow([$r['order_code'], $r['customer_code'], $r['full_name'], $r['mobile_number'], $r['order_date'], $r['delivery_date'], $r['suit_type'], $r['quantity'], $r['stitching_charges'], $r['additional_charges'], $r['discount'], $r['total_amount'], $r['amount_paid'], $r['balance_due'], $r['payment_status'], $r['status']]);
    }
} elseif ($type === 'customers') {
    $writeRow(['Customer ID', 'Full Name', 'Mobile', 'WhatsApp', 'Email', 'Registered Date', 'Total Orders', 'Current Balance Due']);
    $st = $pdo->query("SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.customer_id=c.id) AS ord_cnt, (SELECT COALESCE(SUM(o.balance_due),0) FROM orders o WHERE o.customer_id=c.id AND o.status<>'cancelled') AS due FROM customers c ORDER BY c.full_name ASC");
    foreach ($st->fetchAll() as $r) {
        $writeRow([$r['customer_code'], $r['full_name'], $r['mobile_number'], $r['whatsapp_number'], $r['email'], $r['registered_at'], $r['ord_cnt'], $r['due']]);
    }
} elseif ($type === 'payments' || $type === 'sales') {
    $writeRow(['Payment Code', 'Order Code', 'Customer Name', 'Type', 'Method', 'Reference', 'Date', 'Amount', 'Status', 'Void Reason']);
    $st = $pdo->prepare('SELECT p.*, o.order_code, c.full_name FROM payments p JOIN orders o ON o.id=p.order_id JOIN customers c ON c.id=p.customer_id WHERE DATE(p.payment_date) BETWEEN ? AND ? ORDER BY p.payment_date DESC');
    $st->execute([$from, $to]);
    foreach ($st->fetchAll() as $r) {
        $writeRow([$r['payment_code'], $r['order_code'], $r['full_name'], $r['payment_type'], $r['payment_method'], $r['reference_number'], $r['payment_date'], $r['amount'], $r['status'], $r['void_reason']]);
    }
} elseif ($type === 'outstanding') {
    $writeRow(['Order Code', 'Customer Name', 'Mobile', 'Delivery Date', 'Status', 'Total', 'Paid', 'Balance Due']);
    $st = $pdo->query("SELECT o.*, c.full_name, c.mobile_number FROM orders o JOIN customers c ON c.id=o.customer_id WHERE o.status<>'cancelled' AND o.balance_due > 0 ORDER BY o.balance_due DESC");
    foreach ($st->fetchAll() as $r) {
        $writeRow([$r['order_code'], $r['full_name'], $r['mobile_number'], $r['delivery_date'], $r['status'], $r['total_amount'], $r['amount_paid'], $r['balance_due']]);
    }
}

log_activity('report_exported', "Exported {$type} CSV report ({$from} to {$to}).", 'report', null);
fclose($out);
exit;
