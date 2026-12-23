<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_auth();

header('Content-Type: application/json; charset=utf-8');

if (!is_post()) {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

if (!verify_csrf()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Security token expired. Please refresh the page.']);
    exit;
}

$pdo = db();
$settings = get_settings();

$customerId = (int)($_POST['customer_id'] ?? 0);
$fullName   = trim((string)($_POST['full_name'] ?? ''));
$phone      = trim((string)($_POST['mobile_number'] ?? ''));
$whatsapp   = trim((string)($_POST['whatsapp_number'] ?? ''));
$address    = trim((string)($_POST['address'] ?? ''));
$city       = trim((string)($_POST['city'] ?? ''));

if ($fullName === '' || mb_strlen($fullName) < 2) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Customer full name is required (at least 2 characters).']);
    exit;
}
if ($phone === '' || strlen(preg_replace('/\D+/', '', $phone)) < 7) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Please enter a valid phone number.']);
    exit;
}
if ($address === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Complete address is required.']);
    exit;
}

// Prevent duplicate customers via normalized phone match
$dup = find_customer_by_phone($pdo, $phone, $customerId);
if ($dup) {
    http_response_code(409);
    echo json_encode([
        'ok'        => false,
        'duplicate' => true,
        'customer'  => $dup,
        'error'     => "A customer with this phone number already exists: {$dup['full_name']} ({$dup['customer_code']}). Select them instead to avoid duplicates.",
    ]);
    exit;
}

try {
    if ($customerId > 0) {
        $chk = $pdo->prepare('SELECT id, customer_code FROM customers WHERE id = ? LIMIT 1');
        $chk->execute([$customerId]);
        $existing = $chk->fetch();
        if (!$existing) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Customer record not found.']);
            exit;
        }
        $upd = $pdo->prepare(
            'UPDATE customers SET full_name = ?, mobile_number = ?, whatsapp_number = ?, address = ?, city = ? WHERE id = ?'
        );
        $upd->execute([
            $fullName,
            $phone,
            $whatsapp !== '' ? $whatsapp : null,
            $address,
            $city !== '' ? $city : null,
            $customerId,
        ]);
        log_activity('customer_updated', "Updated customer {$existing['customer_code']} — {$fullName} from New Order wizard.", 'customer', $customerId);
        $savedId = $customerId;
        $message = "Customer {$fullName} updated successfully.";
    } else {
        $pdo->beginTransaction();
        $code = next_code($pdo, 'customers', 'customer_code', $settings['customer_prefix']);
        $ins = $pdo->prepare(
            'INSERT INTO customers (customer_code, full_name, mobile_number, whatsapp_number, address, city, registered_at, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $code,
            $fullName,
            $phone,
            $whatsapp !== '' ? $whatsapp : null,
            $address,
            $city !== '' ? $city : null,
            date('Y-m-d'),
            (int)$user['id'],
        ]);
        $savedId = (int)$pdo->lastInsertId();
        $pdo->commit();
        log_activity('customer_created', "Created customer {$code} — {$fullName} from New Order wizard.", 'customer', $savedId);
        $message = "Customer {$fullName} ({$code}) saved successfully.";
    }

    $fetch = $pdo->prepare(
        'SELECT id, customer_code, full_name, mobile_number, whatsapp_number, address, city,
                (SELECT COUNT(*) FROM customer_measurements m WHERE m.customer_id = customers.id) AS profile_count,
                (SELECT COUNT(*) FROM orders o WHERE o.customer_id = customers.id) AS order_count
         FROM customers WHERE id = ? LIMIT 1'
    );
    $fetch->execute([$savedId]);
    $customer = $fetch->fetch();

    $nextCode = next_code($pdo, 'customers', 'customer_code', $settings['customer_prefix']);
    echo json_encode([
        'ok'                 => true,
        'message'            => $message,
        'customer'           => $customer,
        'next_customer_code' => $nextCode,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[WizardCustomerSave] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database error while saving customer. Please try again.']);
}
