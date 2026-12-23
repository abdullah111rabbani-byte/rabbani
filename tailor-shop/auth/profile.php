<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_auth();
$pdo = db();

$errors = [];

if (is_post()) {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'update_profile') {
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));

        if ($fullName === '' || strlen($fullName) < 2) {
            $errors[] = 'Full name is required (at least 2 characters).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please provide a valid email address.';
        } else {
            $chk = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
            $chk->execute([$email, (int)$user['id']]);
            if ($chk->fetchColumn()) {
                $errors[] = 'That email address is already used by another account.';
            }
        }

        if (!$errors) {
            $upd = $pdo->prepare('UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?');
            $upd->execute([$fullName, $email, $phone ?: null, (int)$user['id']]);
            $_SESSION['user_name'] = $fullName;
            log_activity('profile_updated', 'Updated own profile details.', 'user', (int)$user['id']);
            flash('success', 'Profile updated successfully.');
            redirect('auth/profile.php');
        }
    } elseif ($action === 'change_password') {
        $current = (string)($_POST['current_password'] ?? '');
        $newPwd = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([(int)$user['id']]);
        $hash = (string)$stmt->fetchColumn();

        if (!password_verify($current, $hash)) {
            $errors[] = 'Current password is incorrect.';
        }
        if (strlen($newPwd) < 8) {
            $errors[] = 'New password must be at least 8 characters long.';
        }
        if ($newPwd !== $confirm) {
            $errors[] = 'New password and confirmation do not match.';
        }

        if (!$errors) {
            $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $upd->execute([password_hash($newPwd, PASSWORD_DEFAULT), (int)$user['id']]);
            session_regenerate_id(true);
            log_activity('password_changed', 'Changed account password.', 'user', (int)$user['id']);
            flash('success', 'Your password has been updated securely.');
            redirect('auth/profile.php');
        }
    }
}

// Refresh user
$uStmt = $pdo->prepare('SELECT id, full_name, username, email, phone, role, last_login_at, created_at FROM users WHERE id = ? LIMIT 1');
$uStmt->execute([(int)$user['id']]);
$profile = $uStmt->fetch() ?: $user;

// Recent activity for this user
$lStmt = $pdo->prepare('SELECT action, description, ip_address, created_at FROM activity_logs WHERE user_id = ? ORDER BY id DESC LIMIT 12');
$lStmt->execute([(int)$user['id']]);
$logs = $lStmt->fetchAll();

$pageTitle = 'My Profile & Password';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">My Profile</h1>
    <p class="gs-page-subtitle">Manage your personal details, security password, and recent activity.</p>
  </div>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger">
    <ul class="mb-0 ps-3">
      <?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="gs-card mb-4">
      <div class="gs-card-body text-center py-4">
        <div class="gs-avatar gs-avatar-lg mx-auto mb-3"><?= e(initials($profile['full_name'])) ?></div>
        <h4 class="gs-serif mb-1"><?= e($profile['full_name']) ?></h4>
        <div class="text-muted small mb-2">@<?= e($profile['username']) ?></div>
        <span class="gs-badge badge-status-delivered"><?= e(role_label($profile['role'])) ?></span>
        <hr class="my-3">
        <div class="text-start small">
          <div class="d-flex justify-content-between py-1"><span class="text-muted">Email</span><span class="fw-medium"><?= e($profile['email']) ?></span></div>
          <div class="d-flex justify-content-between py-1"><span class="text-muted">Phone</span><span class="fw-medium"><?= e($profile['phone'] ?: '—') ?></span></div>
          <div class="d-flex justify-content-between py-1"><span class="text-muted">Last Login</span><span class="fw-medium"><?= e(fmt_datetime($profile['last_login_at'] ?? null)) ?></span></div>
          <div class="d-flex justify-content-between py-1"><span class="text-muted">Member Since</span><span class="fw-medium"><?= e(fmt_date($profile['created_at'] ?? null)) ?></span></div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="gs-card mb-4">
      <div class="gs-card-header"><h5 class="gs-card-title">Profile Information</h5></div>
      <div class="gs-card-body">
        <form method="post" data-guard-submit>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_profile">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Full Name *</label>
              <input type="text" name="full_name" class="form-control" value="<?= e($profile['full_name']) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Username</label>
              <input type="text" class="form-control" value="<?= e($profile['username']) ?>" disabled>
            </div>
            <div class="col-md-6">
              <label class="form-label">Email Address *</label>
              <input type="email" name="email" class="form-control" value="<?= e($profile['email']) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Phone Number</label>
              <input type="text" name="phone" class="form-control" value="<?= e($profile['phone'] ?? '') ?>">
            </div>
          </div>
          <div class="mt-3 text-end">
            <button type="submit" class="btn btn-gs-gold"><i class="bi bi-check2 me-1"></i>Save Profile</button>
          </div>
        </form>
      </div>
    </div>

    <div class="gs-card mb-4">
      <div class="gs-card-header"><h5 class="gs-card-title">Change Password</h5></div>
      <div class="gs-card-body">
        <form method="post" data-guard-submit>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="change_password">
          <div class="row g-3">
            <div class="col-md-12">
              <label class="form-label">Current Password *</label>
              <input type="password" name="current_password" class="form-control" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">New Password * (min 8 chars)</label>
              <input type="password" name="new_password" class="form-control" minlength="8" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Confirm New Password *</label>
              <input type="password" name="confirm_password" class="form-control" minlength="8" required>
            </div>
          </div>
          <div class="mt-3 text-end">
            <button type="submit" class="btn btn-gs-dark"><i class="bi bi-shield-lock me-1"></i>Update Password</button>
          </div>
        </form>
      </div>
    </div>

    <div class="gs-card">
      <div class="gs-card-header"><h5 class="gs-card-title">Recent Activity</h5></div>
      <div class="table-responsive">
        <table class="gs-table">
          <thead><tr><th>Action</th><th>Details</th><th>Date</th></tr></thead>
          <tbody>
            <?php if (!$logs): ?>
              <tr><td colspan="3" class="text-center text-muted py-4">No activity recorded yet.</td></tr>
            <?php else: foreach ($logs as $lg): ?>
              <tr>
                <td><span class="gs-badge badge-status-delivered"><?= e($lg['action']) ?></span></td>
                <td><?= e($lg['description']) ?></td>
                <td class="text-muted small text-nowrap"><?= e(fmt_datetime($lg['created_at'])) ?></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
