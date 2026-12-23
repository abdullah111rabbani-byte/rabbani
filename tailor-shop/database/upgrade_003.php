<?php
declare(strict_types=1);

/**
 * Safe incremental upgrade runner for Migration 003 (New Order 3-Step Wizard):
 * - Ensures `order_measurements` table exists
 * - Safely adds `customers.city` (if missing)
 * - Safely adds `orders.idempotency_key` UNIQUE (if missing)
 * - Updates default `business_settings.payment_methods` to include Cash, Easypaisa, JazzCash, Bank Transfer, Other
 * - Backfills existing `orders.measurement_snapshot` JSON rows into `order_measurements` safely
 */

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/functions.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: Run upgrade via CLI.\n");
}

$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', DB_HOST, DB_PORT, DB_NAME, DB_CHARSET);
$pdo = new PDO($dsn, DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
]);

function col_exists(PDO $pdo, string $table, string $column): bool {
    $st = $pdo->prepare(
        'SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1'
    );
    $st->execute([DB_NAME, $table, $column]);
    return (bool)$st->fetchColumn();
}

echo "=== Upgrade 003: 3-Step New Order Wizard ===\n";

// 1. Apply 003_new_order_wizard.sql
$sql = (string)file_get_contents(__DIR__ . '/migrations/003_new_order_wizard.sql');
$pdo->exec($sql);
echo "[OK] Table `order_measurements` ensured.\n";

// 2. Add `customers.city` if missing
if (!col_exists($pdo, 'customers', 'city')) {
    $pdo->exec('ALTER TABLE `customers` ADD COLUMN `city` VARCHAR(100) DEFAULT NULL AFTER `address`');
    echo "[OK] Added column `customers.city`.\n";
} else {
    echo "[SKIP] `customers.city` already exists.\n";
}

// 3. Add `orders.idempotency_key` if missing
if (!col_exists($pdo, 'orders', 'idempotency_key')) {
    $pdo->exec('ALTER TABLE `orders` ADD COLUMN `idempotency_key` VARCHAR(64) DEFAULT NULL AFTER `created_by`');
    $pdo->exec('ALTER TABLE `orders` ADD UNIQUE KEY `uq_orders_idempotency` (`idempotency_key`)');
    echo "[OK] Added column `orders.idempotency_key` (UNIQUE).\n";
} else {
    echo "[SKIP] `orders.idempotency_key` already exists.\n";
}

// 4. Update payment methods to include Cash, Easypaisa, JazzCash, Bank Transfer, Other (if still default)
$pmRaw = (string)$pdo->query('SELECT payment_methods FROM business_settings WHERE id = 1')->fetchColumn();
$pmList = json_decode($pmRaw, true) ?: [];
$desired = ['Cash', 'Easypaisa', 'JazzCash', 'Bank Transfer', 'Other'];
if (in_array('JazzCash / EasyPaisa', $pmList, true) || count(array_diff($desired, $pmList)) > 0) {
    $upd = $pdo->prepare('UPDATE business_settings SET payment_methods = ? WHERE id = 1');
    $upd->execute([json_encode($desired)]);
    echo "[OK] Updated `business_settings.payment_methods` to Cash, Easypaisa, JazzCash, Bank Transfer, Other.\n";
} else {
    echo "[SKIP] Payment methods already include all required options.\n";
}

// 5. Record migration in schema_migrations
$chk = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE migration_name = ? LIMIT 1');
$chk->execute(['003_new_order_wizard.sql']);
if (!$chk->fetchColumn()) {
    $pdo->prepare('INSERT INTO schema_migrations (migration_name) VALUES (?)')->execute(['003_new_order_wizard.sql']);
}

// 6. Backfill existing order measurement snapshots into `order_measurements`
$rows = $pdo->query('SELECT id, customer_id, measurement_id, measurement_snapshot FROM orders WHERE measurement_snapshot IS NOT NULL AND measurement_snapshot <> ""')->fetchAll();
$ins = $pdo->prepare(
    'INSERT IGNORE INTO order_measurements (
        order_id, customer_id, source_profile_id, profile_name, garment_category, unit,
        length, shoulder, chest, waist, hip, sleeves, armhole, neck, collar, ban,
        upper_waist, lower_waist, shalwar, pancha, additional_measurements, special_instructions
    ) VALUES (?,?,?,?,?,?, ?,?,?,?,?,?,?,?,?,?, ?,?,?,?, ?,?)'
);
$backfilled = 0;
foreach ($rows as $row) {
    $snap = json_decode((string)$row['measurement_snapshot'], true);
    if (!is_array($snap)) continue;
    $ins->execute([
        (int)$row['id'],
        (int)$row['customer_id'],
        !empty($row['measurement_id']) ? (int)$row['measurement_id'] : null,
        $snap['profile_name'] ?? null,
        $snap['garment_category'] ?? null,
        ($snap['unit'] ?? 'in') === 'cm' ? 'cm' : 'in',
        isset($snap['length']) && $snap['length'] !== '' ? $snap['length'] : null,
        isset($snap['shoulder']) && $snap['shoulder'] !== '' ? $snap['shoulder'] : null,
        isset($snap['chest']) && $snap['chest'] !== '' ? $snap['chest'] : null,
        isset($snap['waist']) && $snap['waist'] !== '' ? $snap['waist'] : null,
        isset($snap['hip']) && $snap['hip'] !== '' ? $snap['hip'] : null,
        isset($snap['sleeves']) && $snap['sleeves'] !== '' ? $snap['sleeves'] : null,
        isset($snap['armhole']) && $snap['armhole'] !== '' ? $snap['armhole'] : null,
        isset($snap['neck']) && $snap['neck'] !== '' ? $snap['neck'] : null,
        isset($snap['collar']) && $snap['collar'] !== '' ? $snap['collar'] : null,
        isset($snap['ban']) && $snap['ban'] !== '' ? $snap['ban'] : null,
        isset($snap['upper_waist']) && $snap['upper_waist'] !== '' ? $snap['upper_waist'] : null,
        isset($snap['lower_waist']) && $snap['lower_waist'] !== '' ? $snap['lower_waist'] : null,
        isset($snap['shalwar']) && $snap['shalwar'] !== '' ? $snap['shalwar'] : null,
        isset($snap['pancha']) && $snap['pancha'] !== '' ? $snap['pancha'] : null,
        $snap['additional_measurements'] ?? null,
        $snap['special_instructions'] ?? null,
    ]);
    $backfilled += $ins->rowCount();
}
echo "[OK] Backfilled {$backfilled} existing order measurement snapshot(s).\n";
echo "=== Upgrade Complete ===\n";
