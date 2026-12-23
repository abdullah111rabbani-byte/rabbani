<?php
declare(strict_types=1);
$pageTitle = $pageTitle ?? 'Dashboard';
$settings = get_settings();
$user = current_user();
$notif = get_live_notifications();
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> — <?= e($settings['business_name']) ?></title>
  <link rel="icon" href="<?= e(url('assets/images/favicon.svg')) ?>" type="image/svg+xml">
  <script>
    (function(){try{var t=localStorage.getItem('gs_theme');if(t==='dark'||t==='light'){document.documentElement.setAttribute('data-theme',t);}}catch(e){}})();
  </script>
  <link href="<?= e(url('assets/vendor/bootstrap/bootstrap.min.css')) ?>" rel="stylesheet">
  <link href="<?= e(url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>" rel="stylesheet">
  <link href="<?= e(url('assets/css/app.css')) ?>" rel="stylesheet">
  <?php if (!empty($extraStyles) && is_array($extraStyles)): ?>
    <?php foreach ($extraStyles as $cssHref): ?>
      <link href="<?= e(url($cssHref)) ?>" rel="stylesheet">
    <?php endforeach; ?>
  <?php endif; ?>
</head>
<body>
<div class="gs-shell">
  <?php require __DIR__ . '/sidebar.php'; ?>

  <div class="gs-main">
    <header class="gs-topbar no-print">
      <div class="gs-topbar-left">
        <button type="button" class="gs-icon-btn" data-toggle-sidebar aria-label="Toggle navigation">
          <i class="bi bi-list fs-5"></i>
        </button>
        <form action="<?= e(url('customers/records.php')) ?>" method="get" class="gs-search-wrap m-0">
          <i class="bi bi-search"></i>
          <input type="text" name="q" placeholder="Search customer, phone, order ID..." value="<?= e($_GET['q'] ?? '') ?>" aria-label="Global search">
        </form>
      </div>

      <div class="gs-topbar-right">
        <a href="<?= e(url('orders/create.php')) ?>" class="btn btn-gs-gold btn-sm d-none d-sm-inline-flex align-items-center gap-1">
          <i class="bi bi-plus-lg"></i><span>New Order</span>
        </a>

        <button type="button" class="gs-icon-btn" data-toggle-theme aria-label="Toggle dark or light theme" title="Toggle theme">
          <i class="bi bi-moon-stars-fill" data-theme-icon></i>
        </button>

        <!-- Notifications Dropdown -->
        <div class="dropdown">
          <button type="button" class="gs-icon-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
            <i class="bi bi-bell-fill"></i>
            <?php if ($notif['badge'] > 0): ?>
              <span class="gs-notif-dot"><?= $notif['badge'] > 99 ? '99+' : $notif['badge'] ?></span>
            <?php endif; ?>
          </button>
          <div class="dropdown-menu dropdown-menu-end gs-notif-menu">
            <div class="px-3 py-2 d-flex justify-content-between align-items-center border-bottom" style="border-color:var(--gs-border)!important;">
              <strong class="small text-uppercase" style="letter-spacing:.08em;">Notifications</strong>
              <span class="gs-badge badge-status-overdue"><?= $notif['counts']['overdue'] ?> overdue</span>
            </div>
            <div class="gs-notif-list">
              <?php if (empty($notif['items'])): ?>
                <div class="p-4 text-center text-muted small">
                  <i class="bi bi-check2-all fs-4 d-block mb-1 text-success"></i>
                  All clear! No pending alerts.
                </div>
              <?php else: ?>
                <?php foreach (array_slice($notif['items'], 0, 10) as $ni): ?>
                  <div class="gs-notif-item">
                    <div class="gs-notif-icon <?= e($ni['severity']) ?>">
                      <i class="bi <?= e($ni['icon']) ?>"></i>
                    </div>
                    <div class="flex-grow-1 min-w-0">
                      <a href="<?= e($ni['link']) ?>" class="d-block fw-semibold small text-reset text-truncate"><?= e($ni['title']) ?></a>
                      <div class="text-muted text-truncate" style="font-size:.76rem;"><?= e($ni['text']) ?></div>
                    </div>
                    <?php $wa = !empty($ni['phone']) ? whatsapp_url($ni['phone'], $ni['wa_text']) : null; ?>
                    <?php if ($wa): ?>
                      <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-gs-wa px-2 py-1 align-self-center" title="Send WhatsApp reminder (opens WhatsApp)">
                        <i class="bi bi-whatsapp"></i>
                      </a>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
            <div class="p-2 text-center border-top" style="border-color:var(--gs-border)!important;">
              <a href="<?= e(url('orders/index.php?filter=overdue')) ?>" class="small fw-semibold">View Overdue &amp; Orders →</a>
            </div>
          </div>
        </div>

        <!-- User Menu -->
        <div class="dropdown">
          <button type="button" class="btn p-0 border-0 bg-transparent d-flex align-items-center gap-2" data-bs-toggle="dropdown" aria-expanded="false">
            <span class="gs-avatar"><?= e(initials($user['full_name'] ?? 'GS')) ?></span>
            <span class="d-none d-md-flex flex-column text-start lh-sm">
              <span class="small fw-semibold" style="color:var(--gs-text);"><?= e($user['full_name'] ?? '') ?></span>
              <span style="font-size:.7rem;color:var(--gs-gold);"><?= e(role_label($user['role'] ?? 'staff')) ?></span>
            </span>
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="<?= e(url('auth/profile.php')) ?>"><i class="bi bi-person-circle me-2"></i>My Profile &amp; Password</a></li>
            <?php if (has_role(['super_admin', 'manager'])): ?>
              <li><a class="dropdown-item" href="<?= e(url('admin/settings.php')) ?>"><i class="bi bi-gear me-2"></i>Business Settings</a></li>
            <?php endif; ?>
            <li><hr class="dropdown-divider"></li>
            <li>
              <form method="post" action="<?= e(url('auth/logout.php')) ?>" class="m-0">
                <?= csrf_field() ?>
                <button type="submit" class="dropdown-item text-danger"><i class="bi bi-box-arrow-left me-2"></i>Sign Out</button>
              </form>
            </li>
          </ul>
        </div>
      </div>
    </header>

    <main class="gs-content">
