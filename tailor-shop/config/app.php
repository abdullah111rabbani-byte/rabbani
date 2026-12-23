<?php
declare(strict_types=1);

// Application root and logging setup
define('APP_ROOT', dirname(__DIR__));
define('LOG_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'logs');
define('UPLOAD_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'uploads');
define('LOGO_UPLOAD_DIR', UPLOAD_DIR . DIRECTORY_SEPARATOR . 'logos');

if (!is_dir(LOG_DIR)) {
    @mkdir(LOG_DIR, 0750, true);
}
if (!is_dir(LOGO_UPLOAD_DIR)) {
    @mkdir(LOGO_UPLOAD_DIR, 0755, true);
}

date_default_timezone_set('Asia/Karachi');

ini_set('log_errors', '1');
ini_set('error_log', LOG_DIR . DIRECTORY_SEPARATOR . 'php_errors.log');
ini_set('display_errors', '0');
error_reporting(E_ALL);

define('APP_NAME', 'Golden Stitch & Fabric');
define('APP_VERSION', '1.0.0');

// Dynamically determine BASE_URL relative to document root so app works in any subfolder or built-in server
$docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
$appReal = realpath(APP_ROOT);
$baseUrl = '';
if ($docRoot !== false && $appReal !== false) {
    $normDoc = str_replace('\\', '/', rtrim($docRoot, '\\/'));
    $normApp = str_replace('\\', '/', rtrim($appReal, '\\/'));
    if (stripos($normApp, $normDoc) === 0) {
        $rel = substr($normApp, strlen($normDoc));
        $baseUrl = rtrim($rel, '/');
        if ($baseUrl !== '' && $baseUrl[0] !== '/') {
            $baseUrl = '/' . $baseUrl;
        }
    }
}
define('BASE_URL', $baseUrl);

// Database configuration (supports environment variables override)
define('DB_HOST', getenv('GS_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('GS_DB_PORT') ?: '3306');
define('DB_NAME', getenv('GS_DB_NAME') ?: 'golden_stitch_db');
define('DB_USER', getenv('GS_DB_USER') ?: 'root');
define('DB_PASS', getenv('GS_DB_PASS') !== false ? (string)getenv('GS_DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');
