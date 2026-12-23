<?php
declare(strict_types=1);

/**
 * Safe Idempotent Database Migration & Seeder Runner.
 * Usage (CLI): php database/migrate.php [--with-demo]
 */

require_once dirname(__DIR__) . '/config/app.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: Run migrations via CLI or phpMyAdmin.\n");
}

$withDemo = in_array('--with-demo', $argv ?? [], true);

echo "=== Golden Stitch & Fabric — Database Migration ===\n";

try {
    // 1. Ensure database exists without touching any other database
    $serverDsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
    $serverPdo = new PDO($serverDsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $dbNameSafe = preg_replace('/[^a-zA-Z0-9_]/', '', DB_NAME);
    $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbNameSafe}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "[OK] Database `{$dbNameSafe}` ensured.\n";

    // 2. Connect to target DB
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', DB_HOST, DB_PORT, $dbNameSafe, DB_CHARSET);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    // 3. Apply SQL migration files in order (idempotent!)
    $migDir = __DIR__ . DIRECTORY_SEPARATOR . 'migrations';
    $files = glob($migDir . DIRECTORY_SEPARATOR . '*.sql') ?: [];
    sort($files);

    // Ensure schema_migrations exists first
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `schema_migrations` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `migration_name` VARCHAR(120) NOT NULL,
          `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_schema_migrations_name` (`migration_name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    foreach ($files as $file) {
        $name = basename($file);
        $chk = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE migration_name = ? LIMIT 1');
        $chk->execute([$name]);
        if ($chk->fetchColumn()) {
            echo "[SKIP] {$name} already applied.\n";
            continue;
        }
        $sql = (string)file_get_contents($file);
        $pdo->exec($sql);
        $ins = $pdo->prepare('INSERT INTO schema_migrations (migration_name) VALUES (?)');
        $ins->execute([$name]);
        echo "[APPLIED] {$name}\n";
    }

    // 4. Seed default accounts if not present (using strong bcrypt hashes)
    $defaultUsers = [
        [
            'full_name' => 'Muhammad Usman',
            'username'  => 'admin',
            'email'     => 'admin@goldenstitch.local',
            'phone'     => '+92 300 1000001',
            'password'  => 'Admin@12345',
            'role'      => 'super_admin',
        ],
        [
            'full_name' => 'Kamran Qureshi',
            'username'  => 'manager',
            'email'     => 'manager@goldenstitch.local',
            'phone'     => '+92 300 1000002',
            'password'  => 'Manager@12345',
            'role'      => 'manager',
        ],
        [
            'full_name' => 'Bilal Ahmed',
            'username'  => 'staff',
            'email'     => 'staff@goldenstitch.local',
            'phone'     => '+92 300 1000003',
            'password'  => 'Staff@12345',
            'role'      => 'staff',
        ],
    ];

    $chkUser = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
    $insUser = $pdo->prepare('INSERT INTO users (full_name, username, email, phone, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)');

    foreach ($defaultUsers as $u) {
        $chkUser->execute([$u['username'], $u['email']]);
        if (!$chkUser->fetchColumn()) {
            $insUser->execute([
                $u['full_name'],
                $u['username'],
                $u['email'],
                $u['phone'],
                password_hash($u['password'], PASSWORD_DEFAULT),
                $u['role'],
            ]);
            echo "[SEED USER] {$u['username']} ({$u['role']})\n";
        }
    }

    // 5. Optional realistic demo tailoring data (only if requested AND customers table is empty)
    if ($withDemo) {
        $custCount = (int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
        if ($custCount > 0) {
            echo "[SKIP DEMO] Existing customers detected ({$custCount}); refusing to overwrite.\n";
        } else {
            seed_demo_data($pdo);
            echo "[SEED DEMO] Sample customers, measurements, orders, payments, receipts, and logs created.\n";
        }
    }

    echo "=== Migration Complete ===\n";
} catch (Throwable $e) {
    fwrite(STDERR, '[ERROR] ' . $e->getMessage() . "\n");
    exit(1);
}

function seed_demo_data(PDO $pdo): void
{
    require_once dirname(__DIR__) . '/includes/functions.php';

    $adminId = (int)$pdo->query("SELECT id FROM users WHERE username = 'admin' LIMIT 1")->fetchColumn() ?: null;
    $today = date('Y-m-d');

    $customers = [
        ['GS-C-0001', 'Tariq Mehmood',    '0301-4452101', '923014452101', 'Gulberg III, Lahore',       'tariq.m@example.com',    'Prefers crisp Italian collar & tailored slim fit.',      date('Y-m-d', strtotime('-45 days'))],
        ['GS-C-0002', 'Salman Raza',      '0321-8891204', '923218891204', 'DHA Phase 5, Lahore',       'salman.raza@example.com','Regular wedding & formal suit client.',                  date('Y-m-d', strtotime('-38 days'))],
        ['GS-C-0003', 'Imran Siddiqui',   '0333-7745612', '923337745612', 'Model Town Block K',        null,                     'Likes loose shalwar with embroidered cuff.',             date('Y-m-d', strtotime('-30 days'))],
        ['GS-C-0004', 'Hamza Farooq',     '0300-6632098', '923006632098', 'Johar Town, Lahore',        'hamza.f@example.com',    'Corporate executive — urgent weekday deliveries.',       date('Y-m-d', strtotime('-21 days'))],
        ['GS-C-0005', 'Zain-ul-Abideen',  '0345-9910423', '923459910423', 'Cavalry Ground, Lahore',    null,                     'Prefers ban collar and side pockets with concealed zip.',date('Y-m-d', strtotime('-14 days'))],
        ['GS-C-0006', 'Noman Tariq',      '0312-5587019', '923125587019', 'Bahria Town Sector C',      'noman.t@example.com',    'Groom party bespoke order referral.',                    date('Y-m-d', strtotime('-6 days'))],
        ['GS-C-0007', 'Faisal Mahmood',   '0302-1198734', '923021198734', 'Faisal Town, Lahore',       null,                     'Prefers double stitch finish on kameez.',                date('Y-m-d', strtotime('-2 days'))],
    ];

    $pdo->beginTransaction();
    try {
        $cStmt = $pdo->prepare('INSERT INTO customers (customer_code, full_name, mobile_number, whatsapp_number, address, email, notes, registered_at, created_by) VALUES (?,?,?,?,?,?,?,?,?)');
        $cIds = [];
        foreach ($customers as $c) {
            $cStmt->execute([$c[0], $c[1], $c[2], $c[3], $c[4], $c[5], $c[6], $c[7], $adminId]);
            $cIds[$c[0]] = (int)$pdo->lastInsertId();
        }

        // Measurements (multiple profiles for first two clients to show multi-profile feature!)
        $mData = [
            ['GS-C-0001', 'Classic Shalwar Kameez', 'Shalwar Kameez', 41.5, 18.5, 42.0, 38.0, 42.5, 24.5, 19.0, 16.5, 16.5, 16.0, 35.5, 36.0, 40.5, 16.5, 'Cuff: 9.5 in, Daman: Straight, Front Pocket: Yes', 'Keep sleeves half inch relaxed for watch.', date('Y-m-d', strtotime('-44 days'))],
            ['GS-C-0001', '2-Piece Charcoal Suit',  '2-Piece Suit',   29.5, 18.5, 42.0, 37.0, 41.5, 24.8, 19.5, 16.5, 16.5, null, 35.0, 35.5, null, 15.0, 'Jacket Vent: Double, Lapel: Peak 3.5 in, Inseam: 31 in', 'Full canvas construction with gold paisley lining.', date('Y-m-d', strtotime('-15 days'))],
            ['GS-C-0002', '3-Piece Bespoke Tuxedo', '3-Piece Suit',   30.0, 19.0, 44.0, 39.5, 43.5, 25.0, 20.0, 17.0, 17.0, null, 36.5, 37.0, null, 15.5, 'Waistcoat Back: Silk satin, Trouser Rise: Mid', 'Black satin shawl lapel.', date('Y-m-d', strtotime('-35 days'))],
            ['GS-C-0003', 'Eid Festive Kurta',      'Kurta Pajama',   43.0, 19.5, 45.0, 42.0, 45.5, 25.5, 20.5, 17.5, null, 17.5, 39.0, 40.0, 42.0, 17.5, 'Chalk: 12 in, Placket: 13 in with brass buttons', 'Rounded daman with fine golden edge stitch.', date('Y-m-d', strtotime('-28 days'))],
            ['GS-C-0004', 'Executive Navy Suit',    '2-Piece Suit',   29.0, 18.0, 40.0, 34.5, 39.5, 24.0, 18.5, 16.0, 16.0, null, 33.5, 34.0, null, 14.5, 'Half break trouser, Notch lapel 3 in', 'Slim tapered trouser.', date('Y-m-d', strtotime('-20 days'))],
            ['GS-C-0005', 'Winter Boski Suit',      'Shalwar Kameez', 42.0, 18.2, 41.0, 37.5, 41.0, 24.5, 19.0, 16.2, null, 16.2, 34.5, 35.0, 41.0, 16.0, 'Hard collar fusing, Side pocket zip left', 'No front pocket.', date('Y-m-d', strtotime('-13 days'))],
            ['GS-C-0006', 'Groom Sherwani Gold',    'Sherwani',       44.0, 19.2, 43.0, 38.5, 43.0, 25.2, 19.8, 16.8, null, 16.8, 35.5, 36.0, 41.5, 15.0, 'Ban height: 1.75 in, Antique gold buttons', 'Trial fitting 3 days prior to delivery.', date('Y-m-d', strtotime('-5 days'))],
            ['GS-C-0007', 'Everyday Cotton Kameez', 'Shalwar Kameez', 40.5, 17.8, 39.5, 35.5, 40.0, 23.8, 18.2, 15.8, 15.8, null, 33.0, 34.0, 39.5, 16.0, 'Simple single cuff, double stitch seams', 'Standard comfortable cut.', date('Y-m-d', strtotime('-1 day'))],
        ];
        $mStmt = $pdo->prepare('INSERT INTO customer_measurements (customer_id, profile_name, garment_category, unit, length, shoulder, chest, waist, hip, sleeves, armhole, neck, collar, ban, upper_waist, lower_waist, shalwar, pancha, additional_measurements, special_instructions, measured_by, measured_date) VALUES (?,?,?,"in",?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $mIds = [];
        foreach ($mData as $idx => $m) {
            $cid = $cIds[$m[0]];
            $mStmt->execute([$cid, $m[1], $m[2], $m[3], $m[4], $m[5], $m[6], $m[7], $m[8], $m[9], $m[10], $m[11], $m[12], $m[13], $m[14], $m[15], $m[16], $m[17], $m[18], $adminId, $m[19]]);
            $mIds[$idx] = (int)$pdo->lastInsertId();
        }

        // Orders spanning past months (for Revenue Chart) & current statuses (Delivered, Ready, In Progress, Pending, Overdue)
        $ordersDef = [
            // Historical delivered orders (great for Monthly Revenue chart!)
            ['GS-ORD-0001', 'GS-C-0001', 0, date('Y-m-d', strtotime('-135 days')), date('Y-m-d', strtotime('-125 days')), 'Shalwar Kameez',     2, 'Egyptian Cotton Ivory',        5000,  500,  300, 'delivered',   'Full paid on delivery.', [5200]],
            ['GS-ORD-0002', 'GS-C-0002', 2, date('Y-m-d', strtotime('-105 days')), date('Y-m-d', strtotime('-92 days')),  '3-Piece Tuxedo',     1, 'Italian Merino Wool Black',   18500, 1500,  500, 'delivered',   'Wedding reception tux.', [10000, 9500]],
            ['GS-ORD-0003', 'GS-C-0003', 3, date('Y-m-d', strtotime('-72 days')),  date('Y-m-d', strtotime('-60 days')),  'Kurta Pajama',       3, 'Linen Olive & Navy',           7500, 1200,  400, 'delivered',   'Three festive kurtas.',  [8300]],
            ['GS-ORD-0004', 'GS-C-0004', 4, date('Y-m-d', strtotime('-42 days')),  date('Y-m-d', strtotime('-32 days')),  '2-Piece Suit',       1, 'Super 120s Navy Worsted',     14000,  800,    0, 'delivered',   'Slim executive fit.',    [7000, 7800]],
            ['GS-ORD-0005', 'GS-C-0001', 1, date('Y-m-d', strtotime('-18 days')),  date('Y-m-d', strtotime('-8 days')),   '2-Piece Suit',       1, 'Charcoal Herringbone Wool',   15500, 1000,  500, 'delivered',   'Double vent, peak lapel.', [10000, 6000]],
            // Ready suits waiting collection
            ['GS-ORD-0006', 'GS-C-0002', 2, date('Y-m-d', strtotime('-12 days')),  date('Y-m-d', strtotime('+1 day')),    'Waistcoat & Shirt',  1, 'Velvet Charcoal / Crisp White',9500,  500,    0, 'ready',       'Pressed and hung in showroom rack A.', [5000]],
            ['GS-ORD-0007', 'GS-C-0005', 5, date('Y-m-d', strtotime('-10 days')),  date('Y-m-d', strtotime('+2 days')),   'Shalwar Kameez',     2, 'Pure Boski Off-White',         7000,  600,  200, 'ready',       'Customer confirmed pickup tomorrow.', [3000]],
            // Overdue order (creates real live overdue notification!)
            ['GS-ORD-0008', 'GS-C-0003', 3, date('Y-m-d', strtotime('-14 days')),  date('Y-m-d', strtotime('-2 days')),   'Shalwar Kameez',     1, 'Embroidered Raw Silk Black',   6000, 1500,    0, 'in_progress', 'Embroidery delay — prioritize today.', [3500]],
            // In Progress
            ['GS-ORD-0009', 'GS-C-0006', 6, date('Y-m-d', strtotime('-5 days')),   date('Y-m-d', strtotime('+5 days')),   'Sherwani',           1, 'Antique Gold Jamawar',        28000, 3500, 1500, 'in_progress', 'Handwork trial scheduled.', [15000]],
            // Pending (including today's order!)
            ['GS-ORD-0010', 'GS-C-0004', 4, $today,                                date('Y-m-d', strtotime('+7 days')),   '2-Piece Suit',       1, 'Graphite Flannel Wool',       15000,  500,    0, 'pending',     'Cutting scheduled tomorrow morning.', [5000]],
            ['GS-ORD-0011', 'GS-C-0007', 7, $today,                                date('Y-m-d', strtotime('+3 days')),   'Shalwar Kameez',     2, 'Wash & Wear Slate / Sand',     5200,    0,  200, 'pending',     'Double stitch finish.', [2000]],
        ];

        $oStmt = $pdo->prepare(
            'INSERT INTO orders (order_code, customer_id, measurement_id, measurement_snapshot, order_date, delivery_date, suit_type, quantity, fabric_details, stitching_charges, additional_charges, discount, total_amount, amount_paid, balance_due, payment_status, status, special_instructions, delivered_at, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        );
        $iStmt = $pdo->prepare(
            'INSERT INTO order_items (order_id, suit_type, quantity, fabric_details, unit_stitching_charge, additional_charge, line_total, notes) VALUES (?,?,?,?,?,?,?,?)'
        );
        $pStmt = $pdo->prepare(
            'INSERT INTO payments (payment_code, order_id, customer_id, payment_type, amount, payment_method, reference_number, payment_date, notes, status, idempotency_key, received_by)
             VALUES (?,?,?,?,?,?,?,?,?,"completed",?,?)'
        );
        $rStmt = $pdo->prepare(
            'INSERT INTO receipts (receipt_number, order_id, customer_id, payment_id, issued_at, return_date, subtotal_amount, discount_amount, total_amount, advance_paid_snapshot, balance_snapshot, payment_status_snapshot, notes, issued_by)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        );

        $paySeq = 1;
        $rcpSeq = 1;
        $methods = ['Cash', 'Bank Transfer', 'Card', 'JazzCash / EasyPaisa'];

        foreach ($ordersDef as $oIdx => $od) {
            $cid = $cIds[$od[1]];
            $mid = $mIds[$od[2]];
            $mRow = $pdo->query("SELECT * FROM customer_measurements WHERE id = {$mid}")->fetch();
            $snapshot = $mRow ? json_encode($mRow) : null;
            $subtotal = $od[8] + $od[9];
            $total = max(0, $subtotal - $od[10]);
            $deliveredAt = $od[11] === 'delivered' ? $od[4] . ' 17:30:00' : null;

            $oStmt->execute([
                $od[0], $cid, $mid, $snapshot, $od[3], $od[4], $od[5], $od[6], $od[7],
                $od[8], $od[9], $od[10], $total, 0, $total, 'unpaid', $od[11], $od[12], $deliveredAt, $adminId
            ]);
            $orderId = (int)$pdo->lastInsertId();

            $unitStitch = round($od[8] / max(1, $od[6]), 2);
            $iStmt->execute([$orderId, $od[5], $od[6], $od[7], $unitStitch, $od[9], $subtotal, $od[12]]);

            $lastPayId = null;
            $runningPaid = 0;
            foreach ($od[13] as $pIdx => $amt) {
                $runningPaid += $amt;
                $pType = count($od[13]) === 1
                    ? ($runningPaid >= $total ? 'full' : 'advance')
                    : ($pIdx === 0 ? 'advance' : ($runningPaid >= $total ? 'remaining' : 'partial'));
                $pDate = $pIdx === 0 ? $od[3] . ' 11:30:00' : $od[4] . ' 16:45:00';
                $pCode = 'GS-PAY-' . str_pad((string)$paySeq, 4, '0', STR_PAD_LEFT);
                $method = $methods[($paySeq - 1) % count($methods)];
                $pStmt->execute([
                    $pCode, $orderId, $cid, $pType, $amt, $method,
                    $method === 'Bank Transfer' ? 'TXN-' . (88400 + $paySeq) : null,
                    $pDate,
                    $pIdx === 0 ? 'Order advance recorded.' : 'Balance settlement payment.',
                    hash('sha256', "demo-payment-{$paySeq}-{$orderId}"),
                    $adminId
                ]);
                $lastPayId = (int)$pdo->lastInsertId();
                $paySeq++;
            }

            $fin = sync_order_financials($pdo, $orderId);

            // Generate a unique receipt for each order
            $rNum = 'GS-RCP-' . str_pad((string)$rcpSeq, 4, '0', STR_PAD_LEFT);
            $rStmt->execute([
                $rNum, $orderId, $cid, $lastPayId, $od[3] . ' 12:00:00', $od[4],
                $subtotal, $od[10], $fin['total_amount'], $fin['amount_paid'], $fin['balance_due'], $fin['payment_status'],
                'Official stitching order receipt.', $adminId
            ]);
            $rcpSeq++;
        }

        // Activity log seed entries
        $lStmt = $pdo->prepare('INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address, created_at) VALUES (?,?,?,?,?,"127.0.0.1",?)');
        $lStmt->execute([$adminId, 'system_init', 'system', 1, 'Golden Stitch & Fabric initialized with sample atelier records.', date('Y-m-d H:i:s', strtotime('-5 minutes'))]);
        $lStmt->execute([$adminId, 'order_created', 'order', 10, 'Created order GS-ORD-0010 for Hamza Farooq (2-Piece Suit).', date('Y-m-d H:i:s', strtotime('-2 hours'))]);
        $lStmt->execute([$adminId, 'order_created', 'order', 11, 'Created order GS-ORD-0011 for Faisal Mahmood (Shalwar Kameez x2).', date('Y-m-d H:i:s', strtotime('-45 minutes'))]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
