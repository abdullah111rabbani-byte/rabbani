<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM customers WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$customer = $stmt->fetch();
if (!$customer) {
    flash('danger', 'Customer not found.');
    redirect('customers/index.php');
}

$errors = [];
$old = $customer;

if (is_post()) {
    require_csrf();
    foreach (['full_name', 'mobile_number', 'whatsapp_number', 'email', 'address', 'city', 'notes', 'registered_at'] as $k) {
        $old[$k] = trim((string)($_POST[$k] ?? ''));
    }

    if ($old['full_name'] === '' || strlen($old['full_name']) < 2) {
        $errors[] = 'Customer full name is required.';
    }
    if ($old['mobile_number'] === '' || strlen(preg_replace('/\D+/', '', $old['mobile_number'])) < 7) {
        $errors[] = 'A valid mobile number is required.';
    } elseif ($dup = find_customer_by_phone($pdo, $old['mobile_number'], $id)) {
        $errors[] = "Another customer already uses this phone number: {$dup['full_name']} ({$dup['customer_code']}).";
    }
    if ($old['email'] !== '' && !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email address format is invalid.';
    }
    if (!is_valid_date($old['registered_at'])) {
        $old['registered_at'] = $customer['registered_at'];
    }

    if (!$errors) {
        $upd = $pdo->prepare(
            'UPDATE customers SET full_name=?, mobile_number=?, whatsapp_number=?, email=?, address=?, city=?, notes=?, registered_at=? WHERE id=?'
        );
        $upd->execute([
            $old['full_name'],
            $old['mobile_number'],
            $old['whatsapp_number'] !== '' ? $old['whatsapp_number'] : null,
            $old['email'] !== '' ? $old['email'] : null,
            $old['address'] !== '' ? $old['address'] : null,
            $old['city'] !== '' ? $old['city'] : null,
            $old['notes'] !== '' ? $old['notes'] : null,
            $old['registered_at'],
            $id,
        ]);
        log_activity('customer_updated', "Updated customer {$customer['customer_code']} — {$old['full_name']}.", 'customer', $id);
        flash('success', 'Customer details updated.');
        redirect('customers/view.php?id=' . $id);
    }
}

$pageTitle = 'Edit Customer — ' . $customer['customer_code'];
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">Edit Customer</h1>
    <p class="gs-page-subtitle">Updating profile <strong><?= e($customer['customer_code']) ?></strong></p>
  </div>
  <a href="<?= e(url('customers/view.php?id=' . $id)) ?>" class="btn btn-gs-outline"><i class="bi bi-arrow-left me-1"></i>Back to Profile</a>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="gs-card">
  <div class="gs-card-body">
    <form method="post" data-guard-submit>
      <?= csrf_field() ?>
      <div class="row g-3">
        <div class="col-md-3">
          <label class="form-label">Customer ID</label>
          <input type="text" class="form-control" value="<?= e($customer['customer_code']) ?>" disabled>
        </div>
        <div class="col-md-5">
          <label class="form-label">Full Name *</label>
          <input type="text" name="full_name" class="form-control" value="<?= e($old['full_name']) ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Registration Date</label>
          <input type="date" name="registered_at" class="form-control" value="<?= e($old['registered_at']) ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label">Mobile Number *</label>
          <input type="text" name="mobile_number" class="form-control" value="<?= e($old['mobile_number']) ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">WhatsApp Number</label>
          <input type="text" name="whatsapp_number" class="form-control" value="<?= e($old['whatsapp_number'] ?? '') ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label">Email (optional)</label>
          <input type="email" name="email" class="form-control" value="<?= e($old['email'] ?? '') ?>">
        </div>
        <div class="col-md-8">
          <label class="form-label">Address</label>
          <input type="text" name="address" class="form-control" value="<?= e($old['address'] ?? '') ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label">City (optional)</label>
          <input type="text" name="city" class="form-control" value="<?= e($old['city'] ?? '') ?>">
        </div>
        <div class="col-md-12">
          <label class="form-label">Notes</label>
          <textarea name="notes" class="form-control" rows="2"><?= e($old['notes'] ?? '') ?></textarea>
        </div>
      </div>
      <div class="d-flex justify-content-end gap-2 mt-4">
        <a href="<?= e(url('customers/view.php?id=' . $id)) ?>" class="btn btn-gs-outline">Cancel</a>
        <button type="submit" class="btn btn-gs-gold"><i class="bi bi-check2 me-1"></i>Save Changes</button>
      </div>
    </form>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
