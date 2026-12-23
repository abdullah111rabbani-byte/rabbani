<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$settings = get_settings();
$error = '';
$identifier = '';

if (is_post()) {
    if (!verify_csrf()) {
        $error = 'Security token mismatch. Please refresh and try again.';
    } else {
        $identifier = trim((string)($_POST['identifier'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $res = attempt_login($identifier, $password);
        if ($res['ok']) {
            flash('success', 'Welcome back, ' . $res['user']['full_name'] . '!');
            redirect('dashboard.php');
        }
        $error = $res['error'] ?? 'Login failed.';
    }
}
$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign In — <?= e($settings['business_name']) ?></title>
  <link rel="icon" href="<?= e(url('assets/images/favicon.svg')) ?>" type="image/svg+xml">
  <link href="<?= e(url('assets/vendor/bootstrap/bootstrap.min.css')) ?>" rel="stylesheet">
  <link href="<?= e(url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>" rel="stylesheet">
  <link href="<?= e(url('assets/css/app.css')) ?>" rel="stylesheet">
</head>
<body class="bg-dark">
<div class="gs-auth-page">
  <section class="gs-auth-visual">
    <div class="d-flex align-items-center gap-3">
      <?= render_brand_logo(48) ?>
      <div>
        <div class="gs-serif fs-4 fw-bold text-white lh-1"><?= e($settings['business_name']) ?></div>
        <div class="gs-eyebrow mt-1"><?= e($settings['tagline']) ?></div>
      </div>
    </div>

    <div class="my-4 my-lg-0" style="max-width:520px;">
      <div class="gs-eyebrow mb-2">Bespoke Atelier Management</div>
      <h1 class="display-5 fw-bold text-white mb-3">Precision Tailoring,<br><span style="color:#e9c964;">Effortlessly Managed.</span></h1>
      <p class="mb-0" style="color:#d6d2c8;font-size:1rem;line-height:1.65;">
        Manage client profiles, multi-garment measurements, stitching orders, partial payments, printable receipts, and revenue analytics in one refined workspace.
      </p>
    </div>

    <div class="d-flex flex-wrap gap-4 small" style="color:#cfc9bc;">
      <span><i class="bi bi-shield-check text-warning me-1"></i>Role-Based Security</span>
      <span><i class="bi bi-rulers text-warning me-1"></i>Saved Measurements</span>
      <span><i class="bi bi-receipt text-warning me-1"></i>Instant Print Receipts</span>
    </div>
  </section>

  <section class="gs-auth-panel">
    <div class="gs-auth-card gs-fade-in">
      <div class="mb-4">
        <span class="gs-eyebrow">Staff &amp; Admin Portal</span>
        <h2 class="gs-serif text-white mt-1 mb-1">Welcome Back</h2>
        <p class="small mb-0" style="color:#9e9a8e;">Sign in with your username or email to access the atelier dashboard.</p>
      </div>

      <?php foreach ($flashes as $f): ?>
        <div class="alert alert-<?= e($f['type'] === 'danger' ? 'danger' : ($f['type'] === 'warning' ? 'warning' : 'success')) ?> py-2 small">
          <?= e($f['message']) ?>
        </div>
      <?php endforeach; ?>

      <?php if ($error !== ''): ?>
        <div class="alert alert-danger py-2 small d-flex align-items-center gap-2">
          <i class="bi bi-exclamation-circle-fill"></i>
          <span><?= e($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= e(url('auth/login.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3">
          <label for="identifier" class="form-label">Username or Email</label>
          <div class="input-group">
            <span class="input-group-text" style="background:#171c25;border-color:rgba(255,255,255,.12);color:#d4af37;"><i class="bi bi-person"></i></span>
            <input type="text" class="form-control" id="identifier" name="identifier" value="<?= e($identifier) ?>" placeholder="e.g. admin" required autofocus autocomplete="username">
          </div>
        </div>

        <div class="mb-4">
          <label for="password" class="form-label">Password</label>
          <div class="input-group">
            <span class="input-group-text" style="background:#171c25;border-color:rgba(255,255,255,.12);color:#d4af37;"><i class="bi bi-lock"></i></span>
            <input type="password" class="form-control" id="password" name="password" placeholder="Enter your password" required autocomplete="current-password">
            <button type="button" class="btn" id="togglePwd" style="background:#171c25;border:1px solid rgba(255,255,255,.12);color:#beb9ad;" aria-label="Show password">
              <i class="bi bi-eye"></i>
            </button>
          </div>
        </div>

        <button type="submit" class="btn btn-gs-gold w-100 py-2 fs-6">
          <i class="bi bi-box-arrow-in-right me-2"></i>Sign In to Dashboard
        </button>
      </form>

      <div class="mt-4 p-3 rounded-3 small" style="background:#141820;border:1px solid rgba(212,175,55,.18);color:#c2bdb0;">
        <div class="d-flex align-items-center justify-content-between mb-1">
          <span class="fw-semibold" style="color:#e9c964;"><i class="bi bi-key me-1"></i>Initial Setup Accounts</span>
          <span class="badge bg-dark border border-warning text-warning" style="font-size:.65rem;">Change after login</span>
        </div>
        <div class="row g-1" style="font-size:.77rem;">
          <div class="col-12">Super Admin: <code class="text-warning">admin</code> / <code class="text-light">Admin@12345</code></div>
          <div class="col-12">Manager: <code class="text-warning">manager</code> / <code class="text-light">Manager@12345</code></div>
          <div class="col-12">Staff: <code class="text-warning">staff</code> / <code class="text-light">Staff@12345</code></div>
        </div>
      </div>

      <div class="text-center mt-4 small" style="color:#78756d;">
        <?= e($settings['address'] ?? '') ?> · <?= e($settings['phone'] ?? '') ?>
      </div>
    </div>
  </section>
</div>
<script>
document.getElementById('togglePwd').addEventListener('click', function () {
  var p = document.getElementById('password');
  var isPwd = p.type === 'password';
  p.type = isPwd ? 'text' : 'password';
  this.innerHTML = isPwd ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
});
</script>
</body>
</html>
