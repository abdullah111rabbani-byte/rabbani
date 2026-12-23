<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_auth();
$pdo = db();
$settings = get_settings();

$errors = [];
$old = [
    'full_name'       => '',
    'mobile_number'   => '',
    'whatsapp_number' => '',
    'email'           => '',
    'address'         => '',
    'city'            => '',
    'notes'           => '',
    'registered_at'   => date('Y-m-d'),
];

if (is_post()) {
    require_csrf();
    foreach ($old as $k => $_) {
        $old[$k] = trim((string)($_POST[$k] ?? ''));
    }

    if ($old['full_name'] === '' || strlen($old['full_name']) < 2) {
        $errors[] = 'Customer full name is required.';
    }
    if ($old['mobile_number'] === '' || strlen(preg_replace('/\D+/', '', $old['mobile_number'])) < 7) {
        $errors[] = 'A valid mobile number is required.';
    } elseif ($dup = find_customer_by_phone($pdo, $old['mobile_number'])) {
        $errors[] = "A customer with this phone number already exists: {$dup['full_name']} ({$dup['customer_code']}).";
    }
    if ($old['email'] !== '' && !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email address format is invalid.';
    }
    if (!is_valid_date($old['registered_at'])) {
        $old['registered_at'] = date('Y-m-d');
    }

    if (!$errors) {
        $pdo->beginTransaction();
        try {
            $code = next_code($pdo, 'customers', 'customer_code', $settings['customer_prefix']);
            $stmt = $pdo->prepare(
                'INSERT INTO customers (customer_code, full_name, mobile_number, whatsapp_number, address, city, email, notes, registered_at, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $code,
                $old['full_name'],
                $old['mobile_number'],
                $old['whatsapp_number'] !== '' ? $old['whatsapp_number'] : null,
                $old['address'] !== '' ? $old['address'] : null,
                $old['city'] !== '' ? $old['city'] : null,
                $old['email'] !== '' ? $old['email'] : null,
                $old['notes'] !== '' ? $old['notes'] : null,
                $old['registered_at'],
                (int)$user['id'],
            ]);
            $newId = (int)$pdo->lastInsertId();
            $pdo->commit();
            log_activity('customer_created', "Registered customer {$code} — {$old['full_name']}.", 'customer', $newId);
            flash('success', "Customer {$old['full_name']} ({$code}) added successfully.");

            if (!empty($_POST['save_and_measure'])) {
                redirect('measurements/create.php?customer_id=' . $newId);
            }
            redirect('customers/view.php?id=' . $newId);
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('[CustomerCreate] ' . $e->getMessage());
            $errors[] = 'Could not save customer record. Please try again.';
        }
    }
}

$pageTitle = 'Add Customer';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">Add New Customer</h1>
    <p class="gs-page-subtitle">A unique Customer ID will be generated automatically using prefix <code><?= e($settings['customer_prefix']) ?></code>.</p>
  </div>
  <a href="<?= e(url('customers/index.php')) ?>" class="btn btn-gs-outline"><i class="bi bi-arrow-left me-1"></i>Back to Customers</a>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="gs-card">
  <div class="gs-card-body">
    <form method="post" data-guard-submit>
      <?= csrf_field() ?>
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label">Full Name *</label>
          <input type="text" name="full_name" class="form-control" value="<?= e($old['full_name']) ?>" required placeholder="e.g. Ali Hassan">
        </div>
        <div class="col-md-3">
          <label class="form-label">Mobile Number *</label>
          <input type="text" name="mobile_number" class="form-control" value="<?= e($old['mobile_number']) ?>" required placeholder="0300-1234567">
        </div>
        <div class="col-md-3">
          <label class="form-label">WhatsApp Number</label>
          <input type="text" name="whatsapp_number" class="form-control" value="<?= e($old['whatsapp_number']) ?>" placeholder="923001234567">
        </div>
        <div class="col-md-4">
          <label class="form-label">Email (optional)</label>
          <input type="email" name="email" class="form-control" value="<?= e($old['email']) ?>" placeholder="client@example.com">
        </div>
        <div class="col-md-4">
          <label class="form-label">Registration Date</label>
          <input type="date" name="registered_at" class="form-control" value="<?= e($old['registered_at']) ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label">City (optional)</label>
          <input type="text" name="city" class="form-control" value="<?= e($old['city']) ?>" placeholder="e.g. Islamabad">
        </div>
        <div class="col-md-12">
          <label class="form-label">Address</label>
          <textarea name="address" class="form-control" rows="2" placeholder="Street, area, sector..."><?= e($old['address']) ?></textarea>
        </div>
        <div class="col-md-12">
          <label class="form-label">Notes &amp; Style Preferences</label>
          <textarea name="notes" class="form-control" rows="2" placeholder="Preferred collar style, fitting preferences, referral notes..."><?= e($old['notes']) ?></textarea>
        </div>
      </div>

      <div class="d-flex flex-wrap justify-content-end gap-2 mt-4">
        <a href="<?= e(url('customers/index.php')) ?>" class="btn btn-gs-outline">Cancel</a>
        <button type="submit" name="save_and_measure" value="1" class="btn btn-gs-dark"><i class="bi bi-rulers me-1"></i>Save &amp; Add Measurements</button>
        <button type="submit" class="btn btn-gs-gold"><i class="bi bi-check2 me-1"></i>Save Customer</button>
      </div>
    </form>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
