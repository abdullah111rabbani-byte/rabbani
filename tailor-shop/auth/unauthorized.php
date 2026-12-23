<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pageTitle = 'Access Denied';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-card mx-auto my-5 text-center" style="max-width:520px;">
  <div class="gs-card-body py-5 px-4">
    <i class="bi bi-shield-exclamation display-3 text-danger"></i>
    <h2 class="gs-serif mt-3 mb-2">Restricted Access</h2>
    <p class="text-muted mb-4">Your current account role does not have permission to view this module. Please contact a Super Admin if you require access.</p>
    <a href="<?= e(url('dashboard.php')) ?>" class="btn btn-gs-gold"><i class="bi bi-arrow-left me-1"></i>Return to Dashboard</a>
  </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
