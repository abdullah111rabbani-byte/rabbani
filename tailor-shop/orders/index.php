<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$fixedStatus = null;
$pageHeading = 'All Suit Orders';
$pageSubheading = 'Complete order pipeline, delivery dates, overdue tracking, and payment status';
require __DIR__ . '/_list_partial.php';
