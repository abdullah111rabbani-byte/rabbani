<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$fixedStatus = 'pending';
$pageHeading = 'Pending Suits';
$pageSubheading = 'Newly booked suits awaiting cutting and stitching';
require __DIR__ . '/_list_partial.php';
