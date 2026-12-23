<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();

header('Content-Type: application/json; charset=utf-8');
$pdo = db();
$action = trim((string)($_GET['action'] ?? 'measurements'));

if ($action === 'search') {
    $q = trim((string)($_GET['q'] ?? ''));
    if ($q === '') {
        $stmt = $pdo->query(
            'SELECT c.id, c.customer_code, c.full_name, c.mobile_number, c.whatsapp_number, c.address, c.city, c.email,
                    (SELECT COUNT(*) FROM customer_measurements m WHERE m.customer_id = c.id) AS profile_count,
                    (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS order_count
             FROM customers c ORDER BY c.id DESC LIMIT 12'
        );
        echo json_encode(['customers' => $stmt->fetchAll()]);
        exit;
    }

    $like = '%' . $q . '%';
    $digits = preg_replace('/\D+/', '', $q);
    $digitLike = $digits !== '' ? '%' . $digits . '%' : $like;
    $stmt = $pdo->prepare(
        "SELECT c.id, c.customer_code, c.full_name, c.mobile_number, c.whatsapp_number, c.address, c.city, c.email,
                (SELECT COUNT(*) FROM customer_measurements m WHERE m.customer_id = c.id) AS profile_count,
                (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS order_count
         FROM customers c
         WHERE c.full_name LIKE ?
            OR c.customer_code LIKE ?
            OR c.mobile_number LIKE ?
            OR c.whatsapp_number LIKE ?
            OR REPLACE(REPLACE(REPLACE(c.mobile_number, '-', ''), ' ', ''), '+', '') LIKE ?
         ORDER BY c.full_name ASC
         LIMIT 20"
    );
    $stmt->execute([$like, $like, $like, $like, $digitLike]);
    echo json_encode(['customers' => $stmt->fetchAll()]);
    exit;
}

if ($action === 'check_phone') {
    $phone = trim((string)($_GET['phone'] ?? ''));
    $excludeId = (int)($_GET['exclude_id'] ?? 0);
    $existing = find_customer_by_phone($pdo, $phone, $excludeId);
    echo json_encode(['duplicate' => (bool)$existing, 'customer' => $existing]);
    exit;
}

// Default: return customer details + saved measurement profiles
$customerId = (int)($_GET['customer_id'] ?? 0);
if ($customerId <= 0) {
    echo json_encode(['customer' => null, 'measurements' => []]);
    exit;
}

$cStmt = $pdo->prepare(
    'SELECT id, customer_code, full_name, mobile_number, whatsapp_number, address, city, email, notes,
            (SELECT COUNT(*) FROM orders o WHERE o.customer_id = customers.id) AS order_count
     FROM customers WHERE id = ? LIMIT 1'
);
$cStmt->execute([$customerId]);
$customer = $cStmt->fetch() ?: null;

$stmt = $pdo->prepare(
    'SELECT id, profile_name, garment_category, unit, length, shoulder, chest, waist, hip,
            sleeves, armhole, neck, collar, ban, upper_waist, lower_waist, shalwar, pancha,
            additional_measurements, special_instructions, measured_date
     FROM customer_measurements
     WHERE customer_id = ?
     ORDER BY measured_date DESC, id DESC'
);
$stmt->execute([$customerId]);
$profiles = $stmt->fetchAll();

echo json_encode([
    'customer'            => $customer,
    'measurements'        => $profiles,
    'new_measurement_url' => url('measurements/create.php?customer_id=' . $customerId),
]);
