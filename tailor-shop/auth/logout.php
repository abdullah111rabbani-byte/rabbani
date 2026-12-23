<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (is_post()) {
    if (verify_csrf()) {
        logout_user(true);
    }
    session_start();
    flash('success', 'You have been signed out safely.');
    redirect('auth/login.php');
}

// Graceful redirect if visited via GET
redirect('dashboard.php');
