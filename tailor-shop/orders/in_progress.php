<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$fixedStatus = 'in_progress';
$pageHeading = 'In Progress Suits';
$pageSubheading = 'Suits currently being cut, stitched, or fitted in the workshop';
require __DIR__ . '/_list_partial.php';
