<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
$currentUser = require_role(['super_admin']);
$pdo = db();

$errors = [];

if (is_post()) {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $username = strtolower(trim((string)($_POST['username'] ?? '')));
        $email = trim((string)($_POST['email'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $role = in_array($_POST['role'] ?? 'staff', ['super_admin', 'manager', 'staff'], true) ? $_POST['role'] : 'staff';
        $password = (string)($_POST['password'] ?? '');

        if ($fullName === '' || !preg_match('/^[a-z0-9._-]{3,40}$/', $username)) {
            $errors[] = 'Valid full name and username (3-40 letters/numbers) are required.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Valid email address is required.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        }

        if (!$errors) {
            $chk = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
            $chk->execute([$username, $email]);
            if ($chk->fetchColumn()) {
                $errors[] = 'Username or email already exists.';
            } else {
                $ins = $pdo->prepare('INSERT INTO users (full_name, username, email, phone, password_hash, role, is_active) VALUES (?,?,?,?,?,?,1)');
                $ins->execute([$fullName, $username, $email, $phone ?: null, password_hash($password, PASSWORD_DEFAULT), $role]);
                $nid = (int)$pdo->lastInsertId();
                log_activity('user_created', "Created user {$username} ({$role}).", 'user', $nid);
                flash('success', "User {$username} created with role " . role_label($role) . '.');
                redirect('admin/users.php');
            }
        }
    } elseif ($action === 'toggle_active') {
        $uid = (int)($_POST['user_id'] ?? 0);
        if ($uid === (int)$currentUser['id']) {
            flash('warning', 'You cannot deactivate your own active Super Admin account.');
        } else {
            $pdo->prepare('UPDATE users SET is_active = IF(is_active=1, 0, 1) WHERE id = ?')->execute([$uid]);
            log_activity('user_toggled', "Toggled active status for user ID {$uid}.", 'user', $uid);
            flash('success', 'User account status updated.');
        }
        redirect('admin/users.php');
    } elseif ($action === 'change_role') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $role = in_array($_POST['role'] ?? 'staff', ['super_admin', 'manager', 'staff'], true) ? $_POST['role'] : 'staff';
        if ($uid === (int)$currentUser['id'] && $role !== 'super_admin') {
            flash('warning', 'You cannot demote yourself from Super Admin.');
        } else {
            $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $uid]);
            log_activity('user_role_changed', "Changed role for user ID {$uid} to {$role}.", 'user', $uid);
            flash('success', 'User role updated.');
        }
        redirect('admin/users.php');
    } elseif ($action === 'reset_password') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $newPwd = (string)($_POST['new_password'] ?? '');
        if (strlen($newPwd) < 8) {
            flash('danger', 'Password must be at least 8 characters.');
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($newPwd, PASSWORD_DEFAULT), $uid]);
            log_activity('user_password_reset', "Reset password for user ID {$uid}.", 'user', $uid);
            flash('success', 'Password reset successfully.');
        }
        redirect('admin/users.php');
    }
}

$users = $pdo->query('SELECT id, full_name, username, email, phone, role, is_active, last_login_at, created_at FROM users ORDER BY id ASC')->fetchAll();

$pageTitle = 'Users & Roles';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">Users &amp; Role Management</h1>
    <p class="gs-page-subtitle">Manage Super Admin, Manager, and Staff accounts with bcrypt password security.</p>
  </div>
  <button type="button" class="btn btn-gs-gold" data-bs-toggle="modal" data-bs-target="#newUserModal"><i class="bi bi-person-plus me-1"></i>Add User</button>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<div class="gs-card">
  <div class="table-responsive">
    <table class="gs-table">
      <thead><tr><th>User</th><th>Contact</th><th>Role</th><th>Status</th><th>Last Login</th><th class="text-end">Actions</th></tr></thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td>
              <div class="d-flex align-items-center gap-2">
                <span class="gs-avatar" style="width:34px;height:34px;font-size:.72rem;"><?= e(initials($u['full_name'])) ?></span>
                <div>
                  <div class="fw-semibold"><?= e($u['full_name']) ?></div>
                  <div class="small text-muted">@<?= e($u['username']) ?></div>
                </div>
              </div>
            </td>
            <td class="small"><div><?= e($u['email']) ?></div><div class="text-muted"><?= e($u['phone'] ?: '—') ?></div></td>
            <td>
              <form method="post" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_role">
                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                <select name="role" class="form-select form-select-sm" style="width:140px;" onchange="this.form.submit()" <?= (int)$u['id'] === (int)$currentUser['id'] ? 'disabled' : '' ?>>
                  <option value="super_admin" <?= $u['role']==='super_admin'?'selected':'' ?>>Super Admin</option>
                  <option value="manager" <?= $u['role']==='manager'?'selected':'' ?>>Manager</option>
                  <option value="staff" <?= $u['role']==='staff'?'selected':'' ?>>Staff</option>
                </select>
              </form>
            </td>
            <td><span class="gs-badge <?= (int)$u['is_active'] ? 'badge-pay-paid' : 'badge-status-cancelled' ?>"><?= (int)$u['is_active'] ? 'Active' : 'Inactive' ?></span></td>
            <td class="small text-muted text-nowrap"><?= e(fmt_datetime($u['last_login_at'])) ?></td>
            <td class="text-end text-nowrap">
              <button type="button" class="btn btn-sm btn-gs-outline py-1 px-2" data-bs-toggle="modal" data-bs-target="#pwdModal<?= (int)$u['id'] ?>" title="Reset Password"><i class="bi bi-key"></i></button>
              <?php if ((int)$u['id'] !== (int)$currentUser['id']): ?>
                <form method="post" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_active">
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                  <button type="submit" class="btn btn-sm <?= (int)$u['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?> py-1 px-2">
                    <?= (int)$u['is_active'] ? 'Deactivate' : 'Activate' ?>
                  </button>
                </form>
              <?php endif; ?>
            </td>
          </tr>

          <div class="modal fade" id="pwdModal<?= (int)$u['id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
              <form method="post" class="modal-content">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                <div class="modal-header"><h5 class="modal-title gs-serif">Reset Password — @<?= e($u['username']) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                  <label class="form-label">New Password (min 8 characters)</label>
                  <input type="password" name="new_password" class="form-control" minlength="8" required>
                </div>
                <div class="modal-footer">
                  <button type="button" class="btn btn-gs-outline" data-bs-dismiss="modal">Cancel</button>
                  <button type="submit" class="btn btn-gs-gold">Update Password</button>
                </div>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add User Modal -->
<div class="modal fade" id="newUserModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" class="modal-content" data-guard-submit>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header"><h5 class="modal-title gs-serif">Create Team Account</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label">Full Name *</label><input type="text" name="full_name" class="form-control" required></div>
        <div class="row g-2 mb-2">
          <div class="col-6"><label class="form-label">Username *</label><input type="text" name="username" class="form-control" required placeholder="e.g. ali_tailor"></div>
          <div class="col-6"><label class="form-label">Role *</label>
            <select name="role" class="form-select"><option value="staff">Staff</option><option value="manager">Manager</option><option value="super_admin">Super Admin</option></select>
          </div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-6"><label class="form-label">Email *</label><input type="email" name="email" class="form-control" required></div>
          <div class="col-6"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control"></div>
        </div>
        <div class="mb-1"><label class="form-label">Temporary Password * (min 8 chars)</label><input type="password" name="password" class="form-control" minlength="8" required></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-gs-outline" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-gs-gold">Create Account</button>
      </div>
    </form>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
