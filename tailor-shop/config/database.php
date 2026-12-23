<?php
declare(strict_types=1);

/**
 * Returns a singleton PDO database connection configured for safety and integrity.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $pdo->exec("SET sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
    } catch (PDOException $ex) {
        error_log('[GoldenStitch DB Error] ' . $ex->getMessage());
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "Database connection failed. Please verify MySQL is running and database exists.\n");
            exit(1);
        }
        http_response_code(503);
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Database Unavailable</title>'
            . '<style>body{font-family:system-ui,sans-serif;background:#0b0d10;color:#f5f2ea;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;}'
            . '.box{max-width:520px;border:1px solid rgba(212,175,55,.35);background:#14171d;border-radius:16px;padding:32px;text-align:center;}'
            . 'h1{color:#d4af37;margin:0 0 12px;font-size:1.5rem;}p{color:#c9c5ba;line-height:1.6;}code{background:#0b0d10;padding:2px 6px;border-radius:4px;color:#f3d678;}</style></head>'
            . '<body><div class="box"><h1>Database Connection Required</h1>'
            . '<p>Golden Stitch &amp; Fabric could not connect to the MySQL database. Make sure MySQL is started in XAMPP and run the database setup migration (<code>database/schema.sql</code> or <code>php database/migrate.php</code>).</p></div></body></html>';
        exit;
    }

    return $pdo;
}
