<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$fixedStatus = 'ready';
$pageHeading = 'Ready Suits';
$pageSubheading = 'Finished suits pressed and ready for customer pickup';
require __DIR__ . '/_list_partial.php';
