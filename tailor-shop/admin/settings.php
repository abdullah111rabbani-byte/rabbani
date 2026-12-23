<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_role(['super_admin', 'manager']);
$pdo = db();
$settings = get_settings(true);

$errors = [];

if (is_post()) {
    require_csrf();
    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'remove_logo') {
        if (!empty($settings['logo_path']) && !str_contains($settings['logo_path'], '..')) {
            $oldFull = APP_ROOT . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $settings['logo_path']), DIRECTORY_SEPARATOR);
            if (is_file($oldFull)) @unlink($oldFull);
        }
        $pdo->exec('UPDATE business_settings SET logo_path = NULL WHERE id = 1');
        log_activity('settings_logo_removed', 'Removed custom business logo; reverted to default GS monogram.', 'settings', 1);
        flash('success', 'Custom logo removed. Default GS logo restored.');
        redirect('admin/settings.php');
    }

    $businessName = trim((string)($_POST['business_name'] ?? ''));
    $tagline = trim((string)($_POST['tagline'] ?? ''));
    $address = trim((string)($_POST['address'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $whatsapp = trim((string)($_POST['whatsapp'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $currency = trim((string)($_POST['currency_symbol'] ?? 'Rs. '));
    $unit = ($_POST['measurement_unit'] ?? 'in') === 'cm' ? 'cm' : 'in';
    $ordPrefix = trim((string)($_POST['order_prefix'] ?? 'GS-ORD-'));
    $custPrefix = trim((string)($_POST['customer_prefix'] ?? 'GS-C-'));
    $rcpPrefix = trim((string)($_POST['receipt_prefix'] ?? 'GS-RCP-'));
    $footer = trim((string)($_POST['receipt_footer'] ?? ''));
    $methodsRaw = trim((string)($_POST['payment_methods'] ?? 'Cash, Bank Transfer'));

    $methodsArr = array_values(array_unique(array_filter(array_map('trim', preg_split('/[,\r\n]+/', $methodsRaw) ?: []))));
    if (!$methodsArr) $methodsArr = ['Cash', 'Bank Transfer'];

    if ($businessName === '') $errors[] = 'Business name is required.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid business email address.';

    // Preserve existing logo unless a valid replacement is uploaded
    $newLogoPath = $settings['logo_path'];

    if (!empty($_FILES['logo']['name'])) {
        $file = $_FILES['logo'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Logo upload failed (error code ' . (int)$file['error'] . ').';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $errors[] = 'Logo image must be 2 MB or smaller.';
        } else {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            $allowedMimes = [
                'image/png'  => 'png',
                'image/jpeg' => 'jpg',
                'image/webp' => 'webp',
            ];
            $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
            if (!isset($allowedMimes[$mime]) || !in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                $errors[] = 'Only PNG, JPG, and WebP logo images are allowed.';
            } elseif (!@getimagesize($file['tmp_name'])) {
                $errors[] = 'Uploaded file is not a valid image.';
            } else {
                $filename = 'logo-' . bin2hex(random_bytes(8)) . '.' . $allowedMimes[$mime];
                $dest = LOGO_UPLOAD_DIR . DIRECTORY_SEPARATOR . $filename;
                if (move_uploaded_file($file['tmp_name'], $dest)) {
                    // Remove previous uploaded logo
                    if (!empty($settings['logo_path']) && !str_contains($settings['logo_path'], '..')) {
                        $oldFull = APP_ROOT . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $settings['logo_path']), DIRECTORY_SEPARATOR);
                        if (is_file($oldFull)) @unlink($oldFull);
                    }
                    $newLogoPath = 'uploads/logos/' . $filename;
                } else {
                    $errors[] = 'Failed to store uploaded logo file.';
                }
            }
        }
    }

    if (!$errors) {
        $stmt = $pdo->prepare(
            'UPDATE business_settings SET
                business_name=?, tagline=?, logo_path=?, address=?, phone=?, whatsapp=?, email=?,
                currency_symbol=?, measurement_unit=?, order_prefix=?, customer_prefix=?, receipt_prefix=?,
                payment_methods=?, receipt_footer=?
             WHERE id = 1'
        );
        $stmt->execute([
            $businessName, $tagline, $newLogoPath, $address, $phone, $whatsapp, $email ?: null,
            $currency !== '' ? $currency : 'Rs. ', $unit,
            $ordPrefix !== '' ? $ordPrefix : 'GS-ORD-',
            $custPrefix !== '' ? $custPrefix : 'GS-C-',
            $rcpPrefix !== '' ? $rcpPrefix : 'GS-RCP-',
            json_encode($methodsArr),
            $footer,
        ]);
        get_settings(true);
        log_activity('settings_updated', "Updated business settings ({$businessName}).", 'settings', 1);
        flash('success', 'Business settings saved and applied across the system.');
        redirect('admin/settings.php');
    }
}

$pageTitle = 'Admin Settings & Branding';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">Business Settings &amp; Branding</h1>
    <p class="gs-page-subtitle">Edit business name, GS logo, contact info, receipt footer, default measurement unit, and payment methods.</p>
  </div>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="gs-card">
      <div class="gs-card-header"><h5 class="gs-card-title">Branding, Contact &amp; Preferences</h5></div>
      <div class="gs-card-body">
        <form method="post" enctype="multipart/form-data" data-guard-submit>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Business Name *</label>
              <input type="text" name="business_name" class="form-control" value="<?= e($settings['business_name']) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Tagline / Category</label>
              <input type="text" name="tagline" class="form-control" value="<?= e($settings['tagline']) ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">Phone Number</label>
              <input type="text" name="phone" class="form-control" value="<?= e($settings['phone'] ?? '') ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">WhatsApp Number</label>
              <input type="text" name="whatsapp" class="form-control" value="<?= e($settings['whatsapp'] ?? '') ?>" placeholder="923001234567">
            </div>
            <div class="col-md-4">
              <label class="form-label">Email Address</label>
              <input type="email" name="email" class="form-control" value="<?= e($settings['email'] ?? '') ?>">
            </div>
            <div class="col-12">
              <label class="form-label">Shop Address</label>
              <textarea name="address" class="form-control" rows="2"><?= e($settings['address'] ?? '') ?></textarea>
            </div>

            <div class="col-md-3">
              <label class="form-label">Currency Symbol</label>
              <input type="text" name="currency_symbol" class="form-control" value="<?= e($settings['currency_symbol']) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label">Default Measure Unit</label>
              <select name="measurement_unit" class="form-select">
                <option value="in" <?= $settings['measurement_unit'] === 'in' ? 'selected' : '' ?>>Inches (in)</option>
                <option value="cm" <?= $settings['measurement_unit'] === 'cm' ? 'selected' : '' ?>>Centimeters (cm)</option>
              </select>
            </div>
            <div class="col-md-2">
              <label class="form-label">Customer Prefix</label>
              <input type="text" name="customer_prefix" class="form-control" value="<?= e($settings['customer_prefix']) ?>">
            </div>
            <div class="col-md-2">
              <label class="form-label">Order Prefix</label>
              <input type="text" name="order_prefix" class="form-control" value="<?= e($settings['order_prefix']) ?>">
            </div>
            <div class="col-md-2">
              <label class="form-label">Receipt Prefix</label>
              <input type="text" name="receipt_prefix" class="form-control" value="<?= e($settings['receipt_prefix']) ?>">
            </div>

            <div class="col-12">
              <label class="form-label">Configurable Payment Methods (comma or newline separated)</label>
              <textarea name="payment_methods" class="form-control" rows="2"><?= e(implode(', ', $settings['payment_methods_list'])) ?></textarea>
            </div>
            <div class="col-12">
              <label class="form-label">Receipt Footer Message</label>
              <textarea name="receipt_footer" class="form-control" rows="2"><?= e($settings['receipt_footer'] ?? '') ?></textarea>
            </div>
            <div class="col-12">
              <label class="form-label">Upload Custom Logo (PNG, JPG, WebP — max 2 MB)</label>
              <input type="file" name="logo" class="form-control" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp">
            </div>
          </div>
          <div class="mt-4 text-end">
            <button type="submit" class="btn btn-gs-gold"><i class="bi bi-check2 me-1"></i>Save Settings</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="gs-card">
      <div class="gs-card-header"><h5 class="gs-card-title">Live Logo Preview</h5></div>
      <div class="gs-card-body text-center py-4">
        <div class="mb-3 d-inline-block p-3 rounded-4" style="background:#0c0e12;border:1px solid rgba(212,175,55,.35);">
          <?= render_brand_logo(84) ?>
        </div>
        <h5 class="gs-serif mb-1"><?= e($settings['business_name']) ?></h5>
        <div class="small text-muted mb-3"><?= e($settings['tagline']) ?></div>
        <?php if (!empty($settings['logo_path'])): ?>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="remove_logo">
            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1"></i>Revert to Default GS Monogram</button>
          </form>
        <?php else: ?>
          <span class="gs-badge badge-status-delivered">Using Built-In Vector GS Logo</span>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
