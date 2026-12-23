<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$fixedStatus = 'delivered';
$pageHeading = 'Delivered Suits';
$pageSubheading = 'Completed and handed-over suit orders';
require __DIR__ . '/_list_partial.php';
