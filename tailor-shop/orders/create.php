<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_auth();
$pdo = db();
$settings = get_settings();

$canOverridePayStatus = has_role(['super_admin', 'manager']);
$defaultUnit = $settings['measurement_unit'] === 'cm' ? 'cm' : 'in';

// Ensure all 5 required payment methods appear cleanly
$requiredMethods = ['Cash', 'Easypaisa', 'JazzCash', 'Bank Transfer', 'Other'];
$paymentMethods = $requiredMethods;
foreach ($settings['payment_methods_list'] as $pm) {
    if (!in_array($pm, $paymentMethods, true) && $pm !== 'JazzCash / EasyPaisa') {
        $paymentMethods[] = $pm;
    }
}
$methodIcons = [
    'Cash'          => 'bi-cash-stack',
    'Easypaisa'     => 'bi-phone',
    'JazzCash'      => 'bi-wallet2',
    'Bank Transfer' => 'bi-bank',
    'Other'         => 'bi-credit-card-2-front',
];

$categories = ['Shalwar Kameez', '2-Piece Suit', '3-Piece Suit', 'Kurta Pajama', 'Waistcoat', 'Sherwani', 'Prince Coat', 'Dress Shirt & Trouser', 'Custom'];
$measureKeys = ['length','shoulder','chest','waist','hip','sleeves','armhole','neck','collar','ban','upper_waist','lower_waist','shalwar','pancha'];

// ============================================================================
// SUCCESS SCREEN (PRG-safe — refresh never duplicates an order!)
// ============================================================================
if (!empty($_GET['success']) && !empty($_GET['order_id'])) {
    $successOrderId = (int)$_GET['order_id'];
    $sStmt = $pdo->prepare(
        'SELECT o.*, c.customer_code, c.full_name, c.mobile_number, c.whatsapp_number, c.address, c.city,
                (SELECT r.id FROM receipts r WHERE r.order_id = o.id ORDER BY r.id DESC LIMIT 1) AS receipt_id,
                (SELECT r.receipt_number FROM receipts r WHERE r.order_id = o.id ORDER BY r.id DESC LIMIT 1) AS receipt_number
         FROM orders o JOIN customers c ON c.id = o.customer_id
         WHERE o.id = ? LIMIT 1'
    );
    $sStmt->execute([$successOrderId]);
    $created = $sStmt->fetch();
    if (!$created) {
        redirect('orders/index.php');
    }
    $pageTitle = 'Order Created — ' . $created['order_code'];
    $extraStyles = ['assets/css/wizard.css'];
    require dirname(__DIR__) . '/includes/header.php';
    ?>
    <div class="gs-success-card gs-fade-in">
      <div class="gs-success-hero">
        <div class="gs-success-ring"><i class="bi bi-check-lg"></i></div>
        <div class="gs-eyebrow mb-1">Golden Stitch &amp; Fabric</div>
        <h1 class="gs-serif display-6 fw-bold text-white mb-2">Order Created Successfully</h1>
        <p class="mb-0" style="color:#c8c3b8;">Order, measurements snapshot, payment, and receipt have been securely saved to MySQL.</p>
      </div>
      <div class="p-4 p-md-5">
        <div class="row g-3 mb-4 text-center">
          <div class="col-6 col-md-3">
            <div class="gs-measure-tile">
              <div class="label">Order ID</div>
              <div class="val fs-6 text-break"><?= e($created['order_code']) ?></div>
            </div>
          </div>
          <div class="col-6 col-md-3">
            <div class="gs-measure-tile">
              <div class="label">Receipt #</div>
              <div class="val fs-6 text-break"><?= e($created['receipt_number'] ?: '—') ?></div>
            </div>
          </div>
          <div class="col-6 col-md-3">
            <div class="gs-measure-tile">
              <div class="label">Final Total</div>
              <div class="val fs-6"><?= e(money($created['total_amount'])) ?></div>
            </div>
          </div>
          <div class="col-6 col-md-3">
            <div class="gs-measure-tile">
              <div class="label">Remaining</div>
              <div class="val fs-6 <?= (float)$created['balance_due'] > 0 ? 'text-danger' : 'text-success' ?>"><?= e(money($created['balance_due'])) ?></div>
            </div>
          </div>
        </div>

        <div class="p-3 rounded-3 border mb-4 small" style="background:var(--gs-surface-alt);border-color:var(--gs-border)!important;">
          <div class="row g-2">
            <div class="col-md-6"><strong>Customer:</strong> <?= e($created['full_name']) ?> (<?= e($created['customer_code']) ?>)</div>
            <div class="col-md-6"><strong>Phone:</strong> <?= e($created['mobile_number']) ?></div>
            <div class="col-md-6"><strong>Suit Type:</strong> <?= e($created['suit_type']) ?> ×<?= (int)$created['quantity'] ?></div>
            <div class="col-md-6"><strong>Delivery Date:</strong> <?= e(fmt_date($created['delivery_date'])) ?></div>
            <div class="col-md-6"><strong>Advance / Paid:</strong> <span class="text-success fw-semibold"><?= e(money($created['amount_paid'])) ?></span></div>
            <div class="col-md-6"><strong>Status:</strong> <?= order_status_badge($created['status']) ?> <?= payment_status_badge($created['payment_status']) ?></div>
          </div>
        </div>

        <div class="d-flex flex-wrap justify-content-center gap-2">
          <a href="<?= e(url('orders/view.php?id=' . (int)$created['id'])) ?>" class="btn btn-gs-dark px-4">
            <i class="bi bi-eye me-1"></i>View Order
          </a>
          <?php if (!empty($created['receipt_id'])): ?>
            <a href="<?= e(url('receipts/print.php?id=' . (int)$created['receipt_id'])) ?>" target="_blank" class="btn btn-gs-gold px-4">
              <i class="bi bi-printer me-1"></i>Print Receipt
            </a>
            <a href="<?= e(url('receipts/print.php?id=' . (int)$created['receipt_id'] . '&format=thermal')) ?>" target="_blank" class="btn btn-gs-outline px-3">
              <i class="bi bi-receipt me-1"></i>80mm Thermal
            </a>
          <?php endif; ?>
          <a href="<?= e(url('orders/create.php')) ?>" class="btn btn-gs-outline px-4">
            <i class="bi bi-plus-circle me-1"></i>New Order
          </a>
        </div>
      </div>
    </div>
    <?php
    require dirname(__DIR__) . '/includes/footer.php';
    exit;
}

// ============================================================================
// POST SUBMISSION — ATOMIC TRANSACTION ACROSS ALL TABLES
// ============================================================================
$errors = [];
$idempotencyKey = (string)($_POST['idempotency_key'] ?? new_idempotency_key());

if (is_post()) {
    require_csrf();
    $actionMode = ($_POST['action_mode'] ?? 'save') === 'receipt' ? 'receipt' : 'save';

    // Duplicate guard via DB `orders.idempotency_key`
    $idemHash = hash('sha256', $idempotencyKey);
    $dupOrd = $pdo->prepare('SELECT id, order_code FROM orders WHERE idempotency_key = ? LIMIT 1');
    $dupOrd->execute([$idemHash]);
    if ($exOrd = $dupOrd->fetch()) {
        flash('info', "Duplicate order prevented — Order {$exOrd['order_code']} was already created.");
        redirect('orders/create.php?success=1&order_id=' . (int)$exOrd['id']);
    }

    // Step 1 fields
    $customerId = (int)($_POST['customer_id'] ?? 0);
    $fullName   = trim((string)($_POST['full_name'] ?? ''));
    $phone      = trim((string)($_POST['mobile_number'] ?? ''));
    $whatsapp   = trim((string)($_POST['whatsapp_number'] ?? ''));
    $address    = trim((string)($_POST['address'] ?? ''));
    $city       = trim((string)($_POST['city'] ?? ''));

    // Step 2 fields
    $unit = ($_POST['unit'] ?? $defaultUnit) === 'cm' ? 'cm' : 'in';
    $garmentCategory = trim((string)($_POST['garment_category'] ?? 'Shalwar Kameez')) ?: 'Shalwar Kameez';
    $sourceProfileId = (int)($_POST['source_profile_id'] ?? 0);
    $saveProfile = !empty($_POST['save_profile']);
    $profileName = trim((string)($_POST['profile_name'] ?? ''));
    $additionalMeasurements = trim((string)($_POST['additional_measurements'] ?? ''));
    $specialInstructions = trim((string)($_POST['special_instructions'] ?? ''));

    $measureVals = [];
    foreach ($measureKeys as $mk) {
        $raw = trim((string)($_POST[$mk] ?? ''));
        if ($raw !== '' && (!is_numeric($raw) || (float)$raw < 0 || (float)$raw > 500)) {
            $errors[] = "Measurement '" . ucwords(str_replace('_', ' ', $mk)) . "' must be between 0 and 500.";
        }
        $measureVals[$mk] = parse_decimal_nullable($raw);
    }

    // Step 3 fields
    $suitType = trim((string)($_POST['suit_type'] ?? ''));
    $quantity = max(1, min(100, (int)($_POST['quantity'] ?? 1)));
    $fabricDetails = trim((string)($_POST['fabric_details'] ?? ''));
    $orderDate = trim((string)($_POST['order_date'] ?? date('Y-m-d')));
    $deliveryDate = trim((string)($_POST['delivery_date'] ?? date('Y-m-d', strtotime('+7 days'))));
    $orderStatus = array_key_exists($_POST['status'] ?? 'pending', order_statuses()) ? $_POST['status'] : 'pending';

    $stitchingCharges = max(0.0, round((float)($_POST['stitching_charges'] ?? 0), 2));
    $additionalCharges = max(0.0, round((float)($_POST['additional_charges'] ?? 0), 2));
    $discount = max(0.0, round((float)($_POST['discount'] ?? 0), 2));
    $advancePayment = max(0.0, round((float)($_POST['advance_payment'] ?? 0), 2));
    $paymentMethod = trim((string)($_POST['payment_method'] ?? 'Cash'));
    $paymentRef = trim((string)($_POST['reference_number'] ?? ''));
    $overrideStatus = !empty($_POST['override_payment_status']) && $canOverridePayStatus;
    $manualPayStatus = in_array($_POST['payment_status'] ?? '', ['unpaid', 'partial', 'paid'], true) ? $_POST['payment_status'] : null;

    if (!in_array($paymentMethod, $paymentMethods, true)) {
        $paymentMethod = 'Cash';
    }

    $subtotal = round($stitchingCharges + $additionalCharges, 2);
    $finalTotal = max(0.0, round($subtotal - $discount, 2));

    // Validate
    if ($customerId <= 0 && ($fullName === '' || strlen(preg_replace('/\D+/', '', $phone)) < 7 || $address === '')) {
        $errors[] = 'Customer full name, valid phone number, and complete address are required.';
    }
    if ($suitType === '') $errors[] = 'Suit type is required in Step 3.';
    if (!is_valid_date($orderDate)) $errors[] = 'Invalid order date.';
    if (!is_valid_date($deliveryDate)) $errors[] = 'Invalid delivery date.';
    if ($discount > $subtotal && $subtotal > 0) $errors[] = 'Discount cannot exceed stitching + additional charges.';
    if ($advancePayment > $finalTotal + 0.01) $errors[] = 'Advance payment cannot exceed the final total amount.';

    if (!$errors) {
        $pdo->beginTransaction();
        try {
            // 1. Resolve or create customer inside transaction
            if ($customerId > 0) {
                $cStmt = $pdo->prepare('SELECT * FROM customers WHERE id = ? FOR UPDATE');
                $cStmt->execute([$customerId]);
                $customer = $cStmt->fetch();
                if (!$customer) {
                    throw new RuntimeException('Selected customer record could not be found.');
                }
                // Check duplicate phone only if changed
                if ($phone !== '' && normalize_phone($phone) !== normalize_phone($customer['mobile_number'])) {
                    if ($dup = find_customer_by_phone($pdo, $phone, $customerId)) {
                        throw new RuntimeException("Phone number already belongs to {$dup['full_name']} ({$dup['customer_code']}).");
                    }
                }
                if ($fullName !== '') {
                    $pdo->prepare('UPDATE customers SET full_name=?, mobile_number=?, whatsapp_number=?, address=?, city=? WHERE id=?')
                        ->execute([
                            $fullName,
                            $phone !== '' ? $phone : $customer['mobile_number'],
                            $whatsapp !== '' ? $whatsapp : null,
                            $address !== '' ? $address : $customer['address'],
                            $city !== '' ? $city : null,
                            $customerId,
                        ]);
                }
            } else {
                if ($dup = find_customer_by_phone($pdo, $phone)) {
                    throw new RuntimeException("A customer with this phone number already exists: {$dup['full_name']} ({$dup['customer_code']}).");
                }
                $custCode = next_code($pdo, 'customers', 'customer_code', $settings['customer_prefix']);
                $pdo->prepare('INSERT INTO customers (customer_code, full_name, mobile_number, whatsapp_number, address, city, registered_at, created_by) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$custCode, $fullName, $phone, $whatsapp !== '' ? $whatsapp : null, $address, $city !== '' ? $city : null, date('Y-m-d'), (int)$user['id']]);
                $customerId = (int)$pdo->lastInsertId();
            }

            $cNameFinal = $fullName !== '' ? $fullName : ($customer['full_name'] ?? 'Customer');

            // 2. Optionally save reusable measurement profile in `customer_measurements`
            $linkedProfileId = $sourceProfileId > 0 ? $sourceProfileId : null;
            $hasAnyMeasure = $additionalMeasurements !== '' || $specialInstructions !== '';
            foreach ($measureVals as $mv) {
                if ($mv !== null) { $hasAnyMeasure = true; break; }
            }

            if ($saveProfile && $hasAnyMeasure) {
                $pLabel = $profileName !== '' ? $profileName : ($garmentCategory . ' (' . date('M Y') . ')');
                $pmIns = $pdo->prepare(
                    'INSERT INTO customer_measurements (
                        customer_id, profile_name, garment_category, unit,
                        length, shoulder, chest, waist, hip, sleeves, armhole, neck, collar, ban,
                        upper_waist, lower_waist, shalwar, pancha,
                        additional_measurements, special_instructions, measured_by, measured_date
                    ) VALUES (?,?,?,?, ?,?,?,?,?,?,?,?,?,?, ?,?,?,?, ?,?,?,?)'
                );
                $pmIns->execute([
                    $customerId, $pLabel, $garmentCategory, $unit,
                    $measureVals['length'], $measureVals['shoulder'], $measureVals['chest'], $measureVals['waist'],
                    $measureVals['hip'], $measureVals['sleeves'], $measureVals['armhole'], $measureVals['neck'],
                    $measureVals['collar'], $measureVals['ban'], $measureVals['upper_waist'], $measureVals['lower_waist'],
                    $measureVals['shalwar'], $measureVals['pancha'],
                    $additionalMeasurements !== '' ? $additionalMeasurements : null,
                    $specialInstructions !== '' ? $specialInstructions : null,
                    (int)$user['id'], date('Y-m-d'),
                ]);
                $linkedProfileId = (int)$pdo->lastInsertId();
            }

            // Build measurement snapshot payload
            $snapshotPayload = array_merge($measureVals, [
                'profile_name'            => $profileName !== '' ? $profileName : ($garmentCategory . ' Snapshot'),
                'garment_category'        => $garmentCategory,
                'unit'                    => $unit,
                'additional_measurements' => $additionalMeasurements !== '' ? $additionalMeasurements : null,
                'special_instructions'    => $specialInstructions !== '' ? $specialInstructions : null,
            ]);

            // 3. Create Order record
            $orderCode = next_code($pdo, 'orders', 'order_code', $settings['order_prefix']);
            $deliveredAt = $orderStatus === 'delivered' ? date('Y-m-d H:i:s') : null;
            $oIns = $pdo->prepare(
                'INSERT INTO orders (
                    order_code, customer_id, measurement_id, measurement_snapshot,
                    order_date, delivery_date, suit_type, quantity, fabric_details,
                    stitching_charges, additional_charges, discount, total_amount,
                    amount_paid, balance_due, payment_status, status, special_instructions,
                    delivered_at, created_by, idempotency_key
                ) VALUES (?,?,?,?, ?,?,?,?,?, ?,?,?,?, 0,?,?,?, ?,?,?,?)'
            );
            $oIns->execute([
                $orderCode, $customerId, $linkedProfileId,
                $hasAnyMeasure ? json_encode($snapshotPayload) : null,
                $orderDate, $deliveryDate, $suitType, $quantity,
                $fabricDetails !== '' ? $fabricDetails : null,
                $stitchingCharges, $additionalCharges, $discount, $finalTotal,
                $finalTotal, $finalTotal <= 0 ? 'paid' : 'unpaid',
                $orderStatus,
                $specialInstructions !== '' ? $specialInstructions : null,
                $deliveredAt, (int)$user['id'], $idemHash,
            ]);
            $orderId = (int)$pdo->lastInsertId();

            // 4. Create Order Line Item
            $unitStitch = round($stitchingCharges / max(1, $quantity), 2);
            $pdo->prepare(
                'INSERT INTO order_items (order_id, suit_type, quantity, fabric_details, unit_stitching_charge, additional_charge, line_total, notes)
                 VALUES (?,?,?,?,?,?,?,?)'
            )->execute([
                $orderId, $suitType, $quantity,
                $fabricDetails !== '' ? $fabricDetails : null,
                $unitStitch, $additionalCharges, $subtotal,
                $specialInstructions !== '' ? substr($specialInstructions, 0, 240) : null,
            ]);

            // 5. Save relational order-specific measurement snapshot in `order_measurements`
            if ($hasAnyMeasure) {
                save_order_measurement_snapshot($pdo, $orderId, $customerId, $linkedProfileId, $snapshotPayload);
            }

            // 6. Save Advance Payment if > 0
            $paymentId = null;
            if ($advancePayment > 0.009) {
                $payCode = next_code($pdo, 'payments', 'payment_code', 'GS-PAY-');
                $payType = $advancePayment >= $finalTotal - 0.009 ? 'full' : 'advance';
                $pdo->prepare(
                    'INSERT INTO payments (
                        payment_code, order_id, customer_id, payment_type, amount,
                        payment_method, reference_number, payment_date, notes, status, idempotency_key, received_by
                    ) VALUES (?,?,?,?,?,?,?,?,?,"completed",?,?)'
                )->execute([
                    $payCode, $orderId, $customerId, $payType, $advancePayment,
                    $paymentMethod,
                    $paymentRef !== '' ? $paymentRef : null,
                    date('Y-m-d H:i:s'),
                    'Advance payment recorded during New Order wizard.',
                    hash('sha256', 'wiz-adv-' . $idempotencyKey),
                    (int)$user['id'],
                ]);
                $paymentId = (int)$pdo->lastInsertId();
            }

            // 7. Recompute verified order financials from actual payments
            $fin = sync_order_financials($pdo, $orderId);
            if ($overrideStatus && $manualPayStatus !== null) {
                $pdo->prepare('UPDATE orders SET payment_status = ? WHERE id = ?')->execute([$manualPayStatus, $orderId]);
                $fin['payment_status'] = $manualPayStatus;
            }

            // 8. Generate unique Receipt record
            $rcpNumber = next_code($pdo, 'receipts', 'receipt_number', $settings['receipt_prefix']);
            $pdo->prepare(
                'INSERT INTO receipts (
                    receipt_number, order_id, customer_id, payment_id, issued_at, return_date,
                    subtotal_amount, discount_amount, total_amount, advance_paid_snapshot, balance_snapshot,
                    payment_status_snapshot, notes, issued_by
                ) VALUES (?,?,?,?,NOW(),?,?,?,?,?,?,?,?,?)'
            )->execute([
                $rcpNumber, $orderId, $customerId, $paymentId, $deliveryDate,
                $subtotal, $discount, $fin['total_amount'], $fin['amount_paid'], $fin['balance_due'],
                $fin['payment_status'], "Official receipt issued via 3-Step New Order ({$paymentMethod}).",
                (int)$user['id'],
            ]);
            $receiptId = (int)$pdo->lastInsertId();

            $pdo->commit();
            log_activity('order_created', "Created order {$orderCode} for {$cNameFinal} (Total " . money($fin['total_amount']) . ", Receipt {$rcpNumber}).", 'order', $orderId);

            if ($actionMode === 'receipt') {
                flash('success', "Order {$orderCode} & Receipt {$rcpNumber} generated!");
                redirect('receipts/view.php?id=' . $receiptId);
            }
            redirect('orders/create.php?success=1&order_id=' . $orderId);
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ((string)$ex->getCode() === '23000') {
                flash('info', 'Duplicate order submission prevented.');
                redirect('orders/index.php');
            }
            error_log('[WizardOrderCreate] ' . $ex->getMessage());
            $errors[] = 'Database error while saving the order. Please try again.';
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $ex->getMessage();
        }
    }
}

$nextCustomerCode = next_code($pdo, 'customers', 'customer_code', $settings['customer_prefix']);
$nextOrderCode = next_code($pdo, 'orders', 'order_code', $settings['order_prefix']);
$preloadCustomerId = (int)($_GET['customer_id'] ?? 0);
$preloadMeasurementId = (int)($_GET['measurement_id'] ?? 0);
$groups = measurement_fields();

$pageTitle = 'New Order — 3-Step Workflow';
$extraStyles = ['assets/css/wizard.css'];
$extraScripts = ['assets/js/order_wizard.js'];
require dirname(__DIR__) . '/includes/header.php';
?>

<div class="gs-page-head mb-3">
  <div>
    <div class="gs-eyebrow">Golden Stitch &amp; Fabric</div>
    <h1 class="gs-page-title">Create New Order</h1>
    <p class="gs-page-subtitle">Complete customer details, suit measurements, and payment confirmation in three guided steps.</p>
  </div>
  <a href="<?= e(url('orders/index.php')) ?>" class="btn btn-gs-outline"><i class="bi bi-arrow-left me-1"></i>All Orders</a>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger alert-dismissible fade show">
    <strong>Please fix the following:</strong>
    <ul class="mb-0 mt-1 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<div id="wizardInlineAlert" class="d-none" role="alert"></div>

<!-- 3-STEP PROGRESS INDICATOR -->
<div class="gs-wizard-stepper" aria-label="Order Creation Progress">
  <div class="gs-wizard-steps">
    <button type="button" class="gs-wizard-step is-active" data-step="1">
      <span class="gs-wizard-step-num">1</span>
      <span class="gs-wizard-step-meta">
        <span class="gs-wizard-step-tag">Step 1 of 3</span>
        <span class="gs-wizard-step-title">Customer Details</span>
      </span>
    </button>
    <button type="button" class="gs-wizard-step" data-step="2" disabled>
      <span class="gs-wizard-step-num">2</span>
      <span class="gs-wizard-step-meta">
        <span class="gs-wizard-step-tag">Step 2 of 3</span>
        <span class="gs-wizard-step-title">Suit Measurements</span>
      </span>
    </button>
    <button type="button" class="gs-wizard-step" data-step="3" disabled>
      <span class="gs-wizard-step-num">3</span>
      <span class="gs-wizard-step-meta">
        <span class="gs-wizard-step-tag">Step 3 of 3</span>
        <span class="gs-wizard-step-title">Payment &amp; Confirmation</span>
      </span>
    </button>
  </div>
  <div class="gs-wizard-progress-track">
    <div class="gs-wizard-progress-fill" id="wizardProgressFill" style="width:33.33%;"></div>
  </div>
</div>

<form method="post" id="gsWizardForm" novalidate
      data-search-url="<?= e(url('orders/customer_data.php')) ?>"
      data-save-customer-url="<?= e(url('orders/customer_save.php')) ?>"
      data-currency="<?= e($settings['currency_symbol']) ?>"
      data-next-customer-code="<?= e($nextCustomerCode) ?>"
      data-next-order-code="<?= e($nextOrderCode) ?>"
      data-can-override-pay-status="<?= $canOverridePayStatus ? '1' : '0' ?>"
      data-preload-customer-id="<?= $preloadCustomerId ?>"
      data-preload-measurement-id="<?= $preloadMeasurementId ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="idempotency_key" value="<?= e($idempotencyKey) ?>">
  <input type="hidden" name="action_mode" id="wizActionMode" value="save">
  <input type="hidden" name="customer_id" id="wizCustomerId" value="">
  <input type="hidden" name="source_profile_id" id="wizSourceProfileId" value="">

  <!-- ======================================================================
       STEP 1 — CUSTOMER DETAILS
       ====================================================================== -->
  <section class="gs-wizard-panel is-active" data-step="1">
    <div class="gs-card mb-3">
      <div class="gs-card-header">
        <div>
          <h5 class="gs-card-title"><i class="bi bi-search text-warning me-2"></i>Find Existing Customer</h5>
          <div class="small text-muted">Search by full name, Customer ID, or phone number to load saved details and measurements.</div>
        </div>
        <button type="button" class="btn btn-sm btn-gs-outline" id="wizNewCustomerModeBtn">
          <i class="bi bi-person-plus me-1"></i>Add New Customer
        </button>
      </div>
      <div class="gs-card-body">
        <div class="gs-cust-search-box">
          <div class="input-group input-group-lg">
            <span class="input-group-text"><i class="bi bi-search text-warning"></i></span>
            <input type="text" id="wizCustomerSearch" class="form-control fs-6" autocomplete="off"
                   placeholder="Type customer name, ID (e.g. GS-C-0001), or phone number...">
          </div>
          <div class="gs-cust-results" id="wizCustomerResults"></div>
        </div>

        <div id="wizCustomerPreview" class="gs-cust-preview mt-3 d-none"></div>
      </div>
    </div>

    <div class="gs-card">
      <div class="gs-card-header">
        <h5 class="gs-card-title"><i class="bi bi-person-vcard text-warning me-2"></i>Customer Information</h5>
        <span class="gs-badge badge-status-delivered">Duplicate Phone Protected</span>
      </div>
      <div class="gs-card-body">
        <div id="wizDuplicateBanner" class="alert alert-warning d-none mb-3"></div>

        <div class="row g-3">
          <div class="col-md-3">
            <label for="wizCustomerCode" class="form-label">Customer ID</label>
            <input type="text" id="wizCustomerCode" class="form-control fw-bold" value="<?= e($nextCustomerCode) ?>" readonly>
            <div class="form-text small">Auto-generated for new clients</div>
          </div>
          <div class="col-md-5">
            <label for="wizFullName" class="form-label">Full Name *</label>
            <input type="text" name="full_name" id="wizFullName" class="form-control" placeholder="Test Customer" required>
            <div class="invalid-feedback">Please enter the customer's full name.</div>
          </div>
          <div class="col-md-4">
            <label for="wizPhone" class="form-label">Phone Number *</label>
            <input type="text" name="mobile_number" id="wizPhone" class="form-control" placeholder="0300-1234567" required>
            <div class="invalid-feedback">Enter a valid phone number (at least 7 digits).</div>
          </div>
          <div class="col-md-4">
            <label for="wizWhatsapp" class="form-label">WhatsApp Number <span class="text-muted fw-normal">(optional)</span></label>
            <input type="text" name="whatsapp_number" id="wizWhatsapp" class="form-control" placeholder="923001234567">
          </div>
          <div class="col-md-4">
            <label for="wizCity" class="form-label">City <span class="text-muted fw-normal">(optional)</span></label>
            <input type="text" name="city" id="wizCity" class="form-control" placeholder="Islamabad">
          </div>
          <div class="col-md-12">
            <label for="wizAddress" class="form-label">Complete Address *</label>
            <textarea name="address" id="wizAddress" class="form-control" rows="2" placeholder="House No. 123, I-9/4, Islamabad" required></textarea>
            <div class="invalid-feedback">Please enter the complete customer address.</div>
          </div>
        </div>
      </div>
    </div>

    <div class="gs-wizard-actions">
      <a href="<?= e(url('orders/index.php')) ?>" class="btn btn-gs-outline" id="wizCancelLink">
        <i class="bi bi-x-lg me-1"></i>Cancel
      </a>
      <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-gs-dark" id="wizSaveCustomerBtn">
          <i class="bi bi-person-check me-1"></i>Save Customer
        </button>
        <button type="button" class="btn btn-gs-gold px-4" id="wizStep1Next">
          Next: Suit Measurements <i class="bi bi-arrow-right ms-1"></i>
        </button>
      </div>
    </div>
  </section>

  <!-- ======================================================================
       STEP 2 — SUIT MEASUREMENTS
       ====================================================================== -->
  <section class="gs-wizard-panel" data-step="2">
    <!-- Customer Strip + Returning Profile Loader + Unit Toggle -->
    <div class="gs-card mb-4">
      <div class="gs-card-body py-3">
        <div class="row g-3 align-items-center">
          <div class="col-lg-4">
            <div class="small text-muted text-uppercase" style="letter-spacing:.08em;font-size:.68rem;">Selected Customer</div>
            <div class="d-flex align-items-center gap-2 mt-1">
              <span class="badge bg-dark border border-warning text-warning" id="step2CustId"><?= e($nextCustomerCode) ?></span>
              <strong id="step2CustName">—</strong>
              <span class="small text-muted" id="step2CustPhone"></span>
            </div>
          </div>

          <div class="col-lg-5">
            <label for="wizProfileSelect" class="form-label mb-1 small">Load Saved Measurement Profile</label>
            <div class="input-group input-group-sm">
              <select id="wizProfileSelect" class="form-select">
                <option value="">— No saved profiles yet —</option>
              </select>
              <button type="button" class="btn btn-gs-dark" id="wizLoadProfileBtn" disabled>Load Profile</button>
            </div>
          </div>

          <div class="col-lg-3 text-lg-end">
            <div class="small text-muted mb-1">Measurement Unit</div>
            <div class="gs-unit-toggle">
              <input type="radio" name="unit" id="unitIn" value="in" <?= $defaultUnit === 'in' ? 'checked' : '' ?>>
              <label for="unitIn">Inches (in)</label>
              <input type="radio" name="unit" id="unitCm" value="cm" <?= $defaultUnit === 'cm' ? 'checked' : '' ?>>
              <label for="unitCm">Centimeters (cm)</label>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="row g-4">
      <!-- Left: Measurement Fields -->
      <div class="col-lg-8">
        <!-- Upper Body -->
        <div class="gs-card mb-4">
          <div class="gs-card-header">
            <h5 class="gs-card-title"><i class="bi bi-rulers text-warning me-2"></i>Body &amp; Suit Measurements</h5>
            <span class="small text-muted">Decimal values supported (e.g. 17.5)</span>
          </div>
          <div class="gs-card-body">
            <div class="row g-3">
              <?php
              $upperPlaceholders = [
                'length'=>'41.5', 'shoulder'=>'18.5', 'chest'=>'42.0', 'waist'=>'37.5', 'hip'=>'42.0',
                'sleeves'=>'24.5', 'armhole'=>'19.0', 'neck'=>'16.5', 'collar'=>'16.5', 'ban'=>'16.0',
              ];
              foreach ($groups['upper']['fields'] as $fk => $fl): ?>
                <div class="col-6 col-sm-4 col-md-3 gs-measure-field" data-field="<?= e($fk) ?>">
                  <label for="m_<?= e($fk) ?>" class="form-label"><?= e($fl) ?></label>
                  <div class="input-group">
                    <input type="number" step="0.01" min="0" max="500" name="<?= e($fk) ?>" id="m_<?= e($fk) ?>"
                           class="form-control tabular-nums" placeholder="<?= e($upperPlaceholders[$fk] ?? '0.0') ?>">
                    <span class="input-group-text gs-unit-label"><?= e($defaultUnit) ?></span>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <!-- Lower Body -->
        <div class="gs-card mb-4">
          <div class="gs-card-header">
            <h5 class="gs-card-title"><i class="bi bi-arrows-vertical text-warning me-2"></i>Upper Waist, Trouser / Shalwar &amp; Pancha</h5>
          </div>
          <div class="gs-card-body">
            <div class="row g-3">
              <?php
              $lowerPlaceholders = [
                'upper_waist'=>'35.0', 'lower_waist'=>'35.5', 'shalwar'=>'40.5', 'pancha'=>'16.0',
              ];
              foreach ($groups['lower']['fields'] as $fk => $fl): ?>
                <div class="col-6 col-md-3 gs-measure-field" data-field="<?= e($fk) ?>">
                  <label for="m_<?= e($fk) ?>" class="form-label"><?= e($fl) ?></label>
                  <div class="input-group">
                    <input type="number" step="0.01" min="0" max="500" name="<?= e($fk) ?>" id="m_<?= e($fk) ?>"
                           class="form-control tabular-nums" placeholder="<?= e($lowerPlaceholders[$fk] ?? '0.0') ?>">
                    <span class="input-group-text gs-unit-label"><?= e($defaultUnit) ?></span>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <!-- Additional Information & Reusable Profile Save -->
        <div class="gs-card">
          <div class="gs-card-header">
            <h5 class="gs-card-title"><i class="bi bi-journal-text text-warning me-2"></i>Additional Information</h5>
          </div>
          <div class="gs-card-body">
            <div class="row g-3 mb-3">
              <div class="col-md-6">
                <label for="wizAdditionalMeasurements" class="form-label">Additional Measurements</label>
                <textarea name="additional_measurements" id="wizAdditionalMeasurements" class="form-control" rows="4"
                          placeholder="e.g. Cuff: 9.5, Daman: Straight, Cross Back: 17.5, Inseam: 31, Thigh: 24, Button Stance: 18..."></textarea>
              </div>
              <div class="col-md-6">
                <label for="wizSpecialInstructions" class="form-label">Special Instructions</label>
                <textarea name="special_instructions" id="wizSpecialInstructions" class="form-control" rows="4"
                          placeholder="e.g. Double stitch, concealed zip side pocket, slim fit lapel, soft collar fusing..."></textarea>
              </div>
            </div>

            <div class="p-3 rounded-3 border" style="background:var(--gs-surface-alt);border-color:var(--gs-gold-border)!important;">
              <div class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" id="wizSaveProfileChk" name="save_profile" value="1" checked>
                <label class="form-check-label fw-semibold small" for="wizSaveProfileChk">
                  Save as a reusable measurement profile for this customer
                  <span class="text-muted fw-normal">(order always keeps its own locked snapshot)</span>
                </label>
              </div>
              <div class="row g-2 mt-2" id="wizProfileMetaWrap">
                <div class="col-md-6">
                  <label for="wizProfileName" class="form-label small mb-1">Profile Label</label>
                  <input type="text" name="profile_name" id="wizProfileName" class="form-control form-control-sm" placeholder="e.g. Standard Shalwar Kameez">
                </div>
                <div class="col-md-6">
                  <label for="wizGarmentCategory" class="form-label small mb-1">Garment Category</label>
                  <select name="garment_category" id="wizGarmentCategory" class="form-select form-select-sm">
                    <?php foreach ($categories as $cat): ?>
                      <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Right: Interactive Visual Men's Suit Reference Diagram -->
      <div class="col-lg-4">
        <?php require dirname(__DIR__) . '/includes/suit_diagram.php'; ?>
      </div>
    </div>

    <div class="gs-wizard-actions">
      <button type="button" class="btn btn-gs-outline" id="wizStep2Back">
        <i class="bi bi-arrow-left me-1"></i>Back: Customer Details
      </button>
      <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-outline-danger rounded-3" id="wizResetMeasuresBtn">
          <i class="bi bi-arrow-counterclockwise me-1"></i>Reset Measurements
        </button>
        <button type="button" class="btn btn-gs-gold px-4" id="wizStep2Next">
          Next: Payment &amp; Confirmation <i class="bi bi-arrow-right ms-1"></i>
        </button>
      </div>
    </div>
  </section>

  <!-- ======================================================================
       STEP 3 — PAYMENT & CONFIRMATION
       ====================================================================== -->
  <section class="gs-wizard-panel" data-step="3">
    <div class="row g-4">
      <!-- Left: Order Info + Payment Details -->
      <div class="col-lg-7">
        <div class="gs-card mb-4">
          <div class="gs-card-header">
            <h5 class="gs-card-title"><i class="bi bi-bag-check text-warning me-2"></i>Order Information</h5>
            <span class="badge bg-dark border border-warning text-warning"><?= e($nextOrderCode) ?></span>
          </div>
          <div class="gs-card-body">
            <div class="row g-3">
              <div class="col-md-5">
                <label for="wizSuitType" class="form-label">Suit Type *</label>
                <input type="text" name="suit_type" id="wizSuitType" list="wizSuitTypeList" class="form-control" value="Shalwar Kameez" required>
                <datalist id="wizSuitTypeList">
                  <?php foreach ($categories as $cat): ?><option value="<?= e($cat) ?>"><?php endforeach; ?>
                </datalist>
              </div>
              <div class="col-4 col-md-2">
                <label for="wizQuantity" class="form-label">Qty *</label>
                <input type="number" name="quantity" id="wizQuantity" min="1" max="100" class="form-control tabular-nums" value="1" required>
              </div>
              <div class="col-8 col-md-5">
                <label for="wizFabricDetails" class="form-label">Fabric Details <span class="text-muted fw-normal">(optional)</span></label>
                <input type="text" name="fabric_details" id="wizFabricDetails" class="form-control" placeholder="e.g. Italian Merino Wool Charcoal">
              </div>
              <div class="col-6 col-md-4">
                <label for="wizOrderDate" class="form-label">Order Date *</label>
                <input type="date" name="order_date" id="wizOrderDate" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
              </div>
              <div class="col-6 col-md-4">
                <label for="wizDeliveryDate" class="form-label">Delivery Date *</label>
                <input type="date" name="delivery_date" id="wizDeliveryDate" class="form-control" value="<?= e(date('Y-m-d', strtotime('+7 days'))) ?>" required>
              </div>
              <div class="col-md-4">
                <label for="wizOrderStatus" class="form-label">Initial Order Status</label>
                <select name="status" id="wizOrderStatus" class="form-select">
                  <?php foreach (order_statuses() as $sk => $sm): ?>
                    <option value="<?= e($sk) ?>"><?= e($sm['label']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
          </div>
        </div>

        <div class="gs-card">
          <div class="gs-card-header">
            <h5 class="gs-card-title"><i class="bi bi-credit-card-2-front text-warning me-2"></i>Payment Details</h5>
            <span id="calcPayStatusBadge" class="gs-badge badge-pay-unpaid">Unpaid</span>
          </div>
          <div class="gs-card-body">
            <div class="row g-3 mb-4">
              <div class="col-6 col-md-4">
                <label for="wizStitchingCharges" class="form-label">Total Stitching Charges *</label>
                <div class="input-group">
                  <span class="input-group-text"><?= e($settings['currency_symbol']) ?></span>
                  <input type="number" step="0.01" min="0" name="stitching_charges" id="wizStitchingCharges" class="form-control tabular-nums fw-semibold" value="0" required>
                </div>
              </div>
              <div class="col-6 col-md-4">
                <label for="wizAdditionalCharges" class="form-label">Additional Charges</label>
                <div class="input-group">
                  <span class="input-group-text"><?= e($settings['currency_symbol']) ?></span>
                  <input type="number" step="0.01" min="0" name="additional_charges" id="wizAdditionalCharges" class="form-control tabular-nums" value="0">
                </div>
              </div>
              <div class="col-6 col-md-4">
                <label for="wizDiscount" class="form-label">Discount</label>
                <div class="input-group">
                  <span class="input-group-text"><?= e($settings['currency_symbol']) ?></span>
                  <input type="number" step="0.01" min="0" name="discount" id="wizDiscount" class="form-control tabular-nums" value="0">
                </div>
              </div>
              <div class="col-6 col-md-6">
                <label for="wizAdvancePayment" class="form-label">Advance Payment</label>
                <div class="input-group">
                  <span class="input-group-text"><?= e($settings['currency_symbol']) ?></span>
                  <input type="number" step="0.01" min="0" name="advance_payment" id="wizAdvancePayment" class="form-control tabular-nums fw-semibold" value="0">
                </div>
              </div>
              <div class="col-md-6">
                <label for="wizPaymentReference" class="form-label">Transaction / Ref # <span class="text-muted fw-normal">(optional)</span></label>
                <input type="text" name="reference_number" id="wizPaymentReference" class="form-control" placeholder="e.g. TXN-88421">
              </div>
            </div>

            <!-- Live Calculation Strip -->
            <div class="p-3 rounded-3 mb-4 border" style="background:var(--gs-surface-alt);border-color:var(--gs-gold-border)!important;">
              <div class="row g-2 text-center">
                <div class="col-4">
                  <div class="small text-muted">Subtotal</div>
                  <div class="fw-semibold tabular-nums" id="calcSubtotal"><?= e(money(0)) ?></div>
                </div>
                <div class="col-4">
                  <div class="small text-muted">Discount</div>
                  <div class="fw-semibold text-warning tabular-nums" id="calcDiscount">- <?= e(money(0)) ?></div>
                </div>
                <div class="col-4">
                  <div class="small text-muted">Final Total</div>
                  <div class="fw-bold fs-5 tabular-nums" id="calcFinalTotal"><?= e(money(0)) ?></div>
                </div>
              </div>
              <hr class="my-2">
              <div class="d-flex justify-content-between align-items-center px-2">
                <div><span class="small text-muted">Advance Paid: </span><strong class="text-success tabular-nums" id="calcAdvance"><?= e(money(0)) ?></strong></div>
                <div class="text-end"><span class="small text-muted d-block lh-1">Remaining Balance</span><span class="tabular-nums fw-bold fs-4 text-success" id="calcRemainingBalance"><?= e(money(0)) ?></span></div>
              </div>
            </div>

            <!-- Payment Methods -->
            <div class="mb-4">
              <label class="form-label d-block mb-2">Payment Method</label>
              <div class="gs-pay-methods">
                <?php foreach ($paymentMethods as $idx => $pm):
                  $icon = $methodIcons[$pm] ?? 'bi-wallet';
                  $mid = 'pm_' . $idx;
                ?>
                  <div class="gs-pay-method">
                    <input type="radio" name="payment_method" id="<?= e($mid) ?>" value="<?= e($pm) ?>" <?= $idx === 0 ? 'checked' : '' ?>>
                    <label for="<?= e($mid) ?>">
                      <i class="bi <?= e($icon) ?>"></i>
                      <span><?= e($pm) ?></span>
                    </label>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>

            <!-- Payment Status -->
            <div class="row g-2 align-items-center">
              <div class="col-md-6">
                <label for="wizPaymentStatus" class="form-label mb-1">Payment Status</label>
                <select name="payment_status" id="wizPaymentStatus" class="form-select" disabled>
                  <option value="unpaid">Unpaid</option>
                  <option value="partial">Partially Paid</option>
                  <option value="paid">Paid</option>
                </select>
              </div>
              <div class="col-md-6 pt-md-3">
                <?php if ($canOverridePayStatus): ?>
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="wizOverridePayStatus" name="override_payment_status" value="1">
                    <label class="form-check-label small text-muted" for="wizOverridePayStatus">Authorized admin adjustment</label>
                  </div>
                <?php else: ?>
                  <div class="small text-muted"><i class="bi bi-lock me-1"></i>Auto-calculated from payment amounts.</div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Right: Complete Final Order Summary -->
      <div class="col-lg-5">
        <div class="gs-summary-card">
          <div class="gs-eyebrow mb-1">Final Confirmation</div>
          <h4 class="gs-serif text-white mb-3">Complete Order Summary</h4>
          <div id="wizFinalSummary"></div>
        </div>
      </div>
    </div>

    <div class="gs-wizard-actions">
      <button type="button" class="btn btn-gs-outline" id="wizStep3Back">
        <i class="bi bi-arrow-left me-1"></i>Back: Measurements
      </button>
      <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-gs-dark px-4" id="wizSaveOrderBtn">
          <i class="bi bi-check2-circle me-1"></i>Save Order
        </button>
        <button type="button" class="btn btn-gs-gold px-4" id="wizConfirmReceiptBtn">
          <i class="bi bi-printer me-1"></i>Confirm &amp; Generate Receipt
        </button>
      </div>
    </div>
  </section>
</form>

<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
