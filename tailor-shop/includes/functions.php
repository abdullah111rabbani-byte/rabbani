<?php
declare(strict_types=1);

/**
 * HTML-escape output safely.
 */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Build an application URL relative to BASE_URL.
 */
function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    $base = BASE_URL;
    if ($clean === '') {
        return $base !== '' ? $base . '/' : '/';
    }
    return ($base !== '' ? $base : '') . '/' . $clean;
}

/**
 * Safe redirect helper.
 */
function redirect(string $path): void
{
    $target = preg_match('#^https?://#i', $path) ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

/**
 * Set or retrieve flash messages.
 */
function flash(string $type, string $message): void
{
    if (!isset($_SESSION['_flashes'])) {
        $_SESSION['_flashes'] = [];
    }
    $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return is_array($flashes) ? $flashes : [];
}

/**
 * CSRF token generation and verification.
 */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $token = null): bool
{
    $provided = $token ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = $_SESSION['_csrf_token'] ?? '';
    return is_string($provided) && is_string($expected) && $expected !== '' && hash_equals($expected, $provided);
}

function require_csrf(): void
{
    if (!verify_csrf()) {
        flash('danger', 'Your session security token expired. Please try again.');
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        if ($ref !== '' && str_starts_with($ref, (is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? ''))) {
            header('Location: ' . $ref);
            exit;
        }
        redirect('dashboard.php');
    }
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/**
 * Generate a fresh one-time idempotency key for payment / billing forms.
 */
function new_idempotency_key(): string
{
    return bin2hex(random_bytes(24));
}

/**
 * Load business settings (cached per request).
 */
function get_settings(bool $refresh = false): array
{
    static $settings = null;
    if ($settings !== null && !$refresh) {
        return $settings;
    }

    $defaults = [
        'id'               => 1,
        'business_name'    => 'Golden Stitch & Fabric',
        'tagline'          => "Men's Bespoke Tailoring & Stitching",
        'logo_path'        => null,
        'address'          => 'Suite 14, Main Boulevard Commercial Area, Lahore',
        'phone'            => '+92 300 0000000',
        'whatsapp'         => '923000000000',
        'email'            => 'atelier@goldenstitch.local',
        'currency_symbol'  => 'Rs. ',
        'measurement_unit' => 'in',
        'order_prefix'     => 'GS-ORD-',
        'customer_prefix'  => 'GS-C-',
        'receipt_prefix'   => 'GS-RCP-',
        'payment_methods'  => '["Cash","Bank Transfer","Card","JazzCash / EasyPaisa"]',
        'receipt_footer'   => 'Thank you for choosing Golden Stitch & Fabric.',
    ];

    try {
        $stmt = db()->query('SELECT * FROM business_settings WHERE id = 1 LIMIT 1');
        $row = $stmt->fetch();
        $settings = $row ? array_merge($defaults, $row) : $defaults;
    } catch (Throwable $ex) {
        error_log('[Settings Load] ' . $ex->getMessage());
        $settings = $defaults;
    }

    $methods = json_decode((string)$settings['payment_methods'], true);
    if (!is_array($methods) || count($methods) === 0) {
        $methods = ['Cash', 'Bank Transfer', 'Card'];
    }
    $settings['payment_methods_list'] = array_values(array_filter(array_map('trim', $methods)));

    return $settings;
}

/**
 * Currency formatting helper.
 */
function money($amount, bool $withSymbol = true): string
{
    $num = (float)($amount ?? 0);
    $formatted = number_format($num, 2);
    // Trim .00 cleanly for crisp dashboard readability if integer? Keep 2 decimals in receipts, helper option handles both
    if (!$withSymbol) {
        return $formatted;
    }
    $symbol = get_settings()['currency_symbol'] ?? 'Rs. ';
    return $symbol . $formatted;
}

function money_short($amount): string
{
    $num = (float)($amount ?? 0);
    $symbol = get_settings()['currency_symbol'] ?? 'Rs. ';
    return $symbol . number_format($num, 0);
}

/**
 * Date formatting helpers.
 */
function fmt_date(?string $date, string $format = 'd M Y'): string
{
    if (!$date || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') {
        return '—';
    }
    try {
        return (new DateTime($date))->format($format);
    } catch (Throwable $e) {
        return '—';
    }
}

function fmt_datetime(?string $dt): string
{
    return fmt_date($dt, 'd M Y, h:i A');
}

function is_valid_date(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

function is_order_overdue(array $order): bool
{
    $status = $order['status'] ?? '';
    $delivery = $order['delivery_date'] ?? '';
    if (in_array($status, ['delivered', 'cancelled'], true) || !$delivery) {
        return false;
    }
    return $delivery < date('Y-m-d');
}

/**
 * Order & payment status metadata helpers.
 */
function order_statuses(): array
{
    return [
        'pending'     => ['label' => 'Pending',     'class' => 'badge-status-pending',     'icon' => 'bi-clock-history'],
        'in_progress' => ['label' => 'In Progress', 'class' => 'badge-status-progress',    'icon' => 'bi-scissors'],
        'ready'       => ['label' => 'Ready',       'class' => 'badge-status-ready',       'icon' => 'bi-check2-circle'],
        'delivered'   => ['label' => 'Delivered',   'class' => 'badge-status-delivered',   'icon' => 'bi-bag-check'],
        'cancelled'   => ['label' => 'Cancelled',   'class' => 'badge-status-cancelled',   'icon' => 'bi-x-circle'],
    ];
}

function order_status_badge(string $status, bool $overdue = false): string
{
    $map = order_statuses();
    $meta = $map[$status] ?? ['label' => ucfirst($status), 'class' => 'badge-status-cancelled', 'icon' => 'bi-circle'];
    $html = '<span class="gs-badge ' . e($meta['class']) . '"><i class="bi ' . e($meta['icon']) . ' me-1"></i>' . e($meta['label']) . '</span>';
    if ($overdue) {
        $html .= ' <span class="gs-badge badge-status-overdue"><i class="bi bi-exclamation-triangle me-1"></i>Overdue</span>';
    }
    return $html;
}

function payment_status_badge(string $status): string
{
    $map = [
        'paid'    => ['label' => 'Paid',    'class' => 'badge-pay-paid',    'icon' => 'bi-check-circle-fill'],
        'partial' => ['label' => 'Partial', 'class' => 'badge-pay-partial', 'icon' => 'bi-pie-chart-fill'],
        'unpaid'  => ['label' => 'Unpaid',  'class' => 'badge-pay-unpaid',  'icon' => 'bi-exclamation-circle-fill'],
    ];
    $meta = $map[$status] ?? $map['unpaid'];
    return '<span class="gs-badge ' . e($meta['class']) . '"><i class="bi ' . e($meta['icon']) . ' me-1"></i>' . e($meta['label']) . '</span>';
}

function role_label(string $role): string
{
    $map = [
        'super_admin' => 'Super Admin',
        'manager'     => 'Manager',
        'staff'       => 'Staff',
    ];
    return $map[$role] ?? ucfirst($role);
}

/**
 * Generates sequential unique codes safely inside transactions.
 */
function next_code(PDO $pdo, string $table, string $column, string $prefix, int $pad = 4): string
{
    $allowedTables = [
        'customers' => 'customer_code',
        'orders'    => 'order_code',
        'payments'  => 'payment_code',
        'receipts'  => 'receipt_number',
    ];
    if (!isset($allowedTables[$table]) || $allowedTables[$table] !== $column) {
        throw new InvalidArgumentException('Invalid table or column for code generation.');
    }

    $stmt = $pdo->query("SELECT COALESCE(MAX(id), 0) AS max_id FROM `{$table}`");
    $next = ((int)$stmt->fetchColumn()) + 1;
    $check = $pdo->prepare("SELECT 1 FROM `{$table}` WHERE `{$column}` = ? LIMIT 1");
    do {
        $code = $prefix . str_pad((string)$next, $pad, '0', STR_PAD_LEFT);
        $check->execute([$code]);
        $exists = (bool)$check->fetchColumn();
        $next++;
    } while ($exists);

    return $code;
}

/**
 * Recompute an order's authoritative payment totals from actual completed payments.
 * Always call inside an active transaction when mutating orders or payments.
 */
function sync_order_financials(PDO $pdo, int $orderId): array
{
    $oStmt = $pdo->prepare('SELECT id, stitching_charges, additional_charges, discount, total_amount, status FROM orders WHERE id = ? FOR UPDATE');
    $oStmt->execute([$orderId]);
    $order = $oStmt->fetch();
    if (!$order) {
        throw new RuntimeException('Order not found during financial sync.');
    }

    $total = max(0.0, round((float)$order['stitching_charges'] + (float)$order['additional_charges'] - (float)$order['discount'], 2));

    $pStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE order_id = ? AND status = 'completed'");
    $pStmt->execute([$orderId]);
    $paid = round((float)$pStmt->fetchColumn(), 2);

    $balance = max(0.0, round($total - $paid, 2));
    if ($total <= 0.001 || $paid >= $total - 0.001) {
        $payStatus = $paid > 0.001 || $total <= 0.001 ? 'paid' : 'unpaid';
    } elseif ($paid > 0.001) {
        $payStatus = 'partial';
    } else {
        $payStatus = 'unpaid';
    }

    $upd = $pdo->prepare('UPDATE orders SET total_amount = ?, amount_paid = ?, balance_due = ?, payment_status = ? WHERE id = ?');
    $upd->execute([$total, $paid, $balance, $payStatus, $orderId]);

    return [
        'total_amount'   => $total,
        'amount_paid'    => $paid,
        'balance_due'    => $balance,
        'payment_status' => $payStatus,
    ];
}

/**
 * Activity audit logger.
 */
function log_activity(string $action, string $description, ?string $entityType = null, ?int $entityId = null, ?int $userId = null): void
{
    try {
        $uid = $userId ?? ($_SESSION['user_id'] ?? null);
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
        $stmt = db()->prepare(
            'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$uid ? (int)$uid : null, $action, $entityType, $entityId, $description, $ip]);
    } catch (Throwable $ex) {
        error_log('[ActivityLog] ' . $ex->getMessage());
    }
}

/**
 * Build a WhatsApp click-to-chat URL (never sends automatic messages).
 */
function whatsapp_url(?string $rawPhone, string $message = ''): ?string
{
    $digits = preg_replace('/\D+/', '', (string)($rawPhone ?? ''));
    if ($digits === '') {
        return null;
    }
    // Local 03xx Pakistan normalization fallback if 11 digits starting with 0
    if (strlen($digits) === 11 && $digits[0] === '0') {
        $digits = '92' . substr($digits, 1);
    }
    $url = 'https://wa.me/' . $digits;
    if ($message !== '') {
        $url .= '?text=' . rawurlencode($message);
    }
    return $url;
}

/**
 * CSV formula-injection neutralization.
 */
function csv_safe($value): string
{
    $str = (string)($value ?? '');
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}

/**
 * Measurement field catalog (single source of truth for forms, snapshots, and print views).
 */
function measurement_fields(): array
{
    return [
        'upper' => [
            'title' => 'Upper Body & Jacket / Kameez',
            'fields' => [
                'length'      => 'Length',
                'shoulder'    => 'Shoulder',
                'chest'       => 'Chest',
                'waist'       => 'Waist (Suit)',
                'hip'         => 'Hip',
                'sleeves'     => 'Sleeves',
                'armhole'     => 'Armhole',
                'neck'        => 'Neck',
                'collar'      => 'Collar',
                'ban'         => 'Ban',
            ],
        ],
        'lower' => [
            'title' => 'Shalwar / Trouser & Fit',
            'fields' => [
                'upper_waist' => 'Upper Waist',
                'lower_waist' => 'Waist (Trouser/Shalwar)',
                'shalwar'     => 'Shalwar',
                'pancha'      => 'Pancha',
            ],
        ],
    ];
}

/**
 * Parse nullable decimal input cleanly.
 */
function parse_decimal_nullable($value): ?float
{
    if ($value === null) {
        return null;
    }
    $trimmed = trim((string)$value);
    if ($trimmed === '') {
        return null;
    }
    if (!is_numeric($trimmed)) {
        return null;
    }
    $num = (float)$trimmed;
    if ($num < 0 || $num > 9999.99) {
        return null;
    }
    return round($num, 2);
}

/**
 * Normalize a phone number to comparable digits (handles spaces, dashes, +92/0 prefixes).
 */
function normalize_phone(?string $phone): string
{
    $digits = preg_replace('/\D+/', '', (string)($phone ?? ''));
    if (strlen($digits) === 12 && str_starts_with($digits, '92')) {
        $digits = '0' . substr($digits, 2);
    }
    return $digits;
}

/**
 * Find an existing customer matching a phone number (normalized digits), excluding optional ID.
 */
function find_customer_by_phone(PDO $pdo, string $phone, int $excludeId = 0): ?array
{
    $norm = normalize_phone($phone);
    if (strlen($norm) < 7) {
        return null;
    }
    $stmt = $pdo->prepare(
        "SELECT id, customer_code, full_name, mobile_number, whatsapp_number, address, city
         FROM customers
         WHERE id <> ?
           AND (
             REPLACE(REPLACE(REPLACE(REPLACE(mobile_number, '-', ''), ' ', ''), '+', ''), '(', '') LIKE ?
             OR mobile_number = ?
           )
         LIMIT 5"
    );
    $tail = '%' . substr($norm, -10);
    $stmt->execute([$excludeId, $tail, $phone]);
    foreach ($stmt->fetchAll() as $row) {
        if (normalize_phone($row['mobile_number']) === $norm) {
            return $row;
        }
    }
    return null;
}

/**
 * Save or update an order's relational `order_measurements` snapshot row.
 */
function save_order_measurement_snapshot(PDO $pdo, int $orderId, int $customerId, ?int $sourceProfileId, array $data): void
{
    $unit = ($data['unit'] ?? 'in') === 'cm' ? 'cm' : 'in';
    $fields = ['length','shoulder','chest','waist','hip','sleeves','armhole','neck','collar','ban','upper_waist','lower_waist','shalwar','pancha'];
    $nums = [];
    foreach ($fields as $f) {
        $nums[$f] = parse_decimal_nullable($data[$f] ?? null);
    }
    $stmt = $pdo->prepare(
        'INSERT INTO order_measurements (
            order_id, customer_id, source_profile_id, profile_name, garment_category, unit,
            length, shoulder, chest, waist, hip, sleeves, armhole, neck, collar, ban,
            upper_waist, lower_waist, shalwar, pancha, additional_measurements, special_instructions
        ) VALUES (?,?,?,?,?,?, ?,?,?,?,?,?,?,?,?,?, ?,?,?,?, ?,?)
        ON DUPLICATE KEY UPDATE
            customer_id = VALUES(customer_id),
            source_profile_id = VALUES(source_profile_id),
            profile_name = VALUES(profile_name),
            garment_category = VALUES(garment_category),
            unit = VALUES(unit),
            length = VALUES(length), shoulder = VALUES(shoulder), chest = VALUES(chest),
            waist = VALUES(waist), hip = VALUES(hip), sleeves = VALUES(sleeves),
            armhole = VALUES(armhole), neck = VALUES(neck), collar = VALUES(collar),
            ban = VALUES(ban), upper_waist = VALUES(upper_waist), lower_waist = VALUES(lower_waist),
            shalwar = VALUES(shalwar), pancha = VALUES(pancha),
            additional_measurements = VALUES(additional_measurements),
            special_instructions = VALUES(special_instructions)'
    );
    $stmt->execute([
        $orderId,
        $customerId,
        $sourceProfileId ?: null,
        trim((string)($data['profile_name'] ?? '')) ?: null,
        trim((string)($data['garment_category'] ?? '')) ?: null,
        $unit,
        $nums['length'], $nums['shoulder'], $nums['chest'], $nums['waist'], $nums['hip'],
        $nums['sleeves'], $nums['armhole'], $nums['neck'], $nums['collar'], $nums['ban'],
        $nums['upper_waist'], $nums['lower_waist'], $nums['shalwar'], $nums['pancha'],
        trim((string)($data['additional_measurements'] ?? '')) ?: null,
        trim((string)($data['special_instructions'] ?? '')) ?: null,
    ]);
}

/**
 * Simple helper to extract initials for avatar circles.
 */
function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    if (!$parts || $parts[0] === '') {
        return 'GS';
    }
    $first = strtoupper(substr($parts[0], 0, 1));
    $second = count($parts) > 1 ? strtoupper(substr($parts[count($parts) - 1], 0, 1)) : '';
    return $first . $second;
}

/**
 * Live sidebar counters (cached per request).
 */
function sidebar_counts(): array
{
    static $counts = null;
    if ($counts !== null) {
        return $counts;
    }
    $defaults = ['pending' => 0, 'in_progress' => 0, 'ready' => 0, 'overdue' => 0, 'outstanding' => 0];
    try {
        $today = date('Y-m-d');
        $stmt = db()->prepare(
            "SELECT
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress,
                SUM(CASE WHEN status = 'ready' THEN 1 ELSE 0 END) AS ready,
                SUM(CASE WHEN status IN ('pending','in_progress','ready') AND delivery_date < ? THEN 1 ELSE 0 END) AS overdue,
                SUM(CASE WHEN status <> 'cancelled' AND balance_due > 0 THEN 1 ELSE 0 END) AS outstanding
             FROM orders"
        );
        $stmt->execute([$today]);
        $row = $stmt->fetch() ?: [];
        $counts = [
            'pending'     => (int)($row['pending'] ?? 0),
            'in_progress' => (int)($row['in_progress'] ?? 0),
            'ready'       => (int)($row['ready'] ?? 0),
            'overdue'     => (int)($row['overdue'] ?? 0),
            'outstanding' => (int)($row['outstanding'] ?? 0),
        ];
    } catch (Throwable $e) {
        $counts = $defaults;
    }
    return $counts;
}
