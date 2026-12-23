<?php
declare(strict_types=1);

/**
 * Compute live dashboard & header notifications directly from MySQL.
 */
function get_live_notifications(): array
{
    static $result = null;
    if ($result !== null) {
        return $result;
    }

    $items = [];
    $today = date('Y-m-d');
    $soon = date('Y-m-d', strtotime('+3 days'));

    try {
        $pdo = db();

        // 1. Overdue orders
        $stmt = $pdo->prepare(
            "SELECT o.id, o.order_code, o.delivery_date, c.full_name, c.whatsapp_number, c.mobile_number
             FROM orders o JOIN customers c ON c.id = o.customer_id
             WHERE o.status IN ('pending','in_progress','ready') AND o.delivery_date < ?
             ORDER BY o.delivery_date ASC LIMIT 5"
        );
        $stmt->execute([$today]);
        foreach ($stmt->fetchAll() as $r) {
            $items[] = [
                'type'     => 'overdue',
                'severity' => 'danger',
                'icon'     => 'bi-exclamation-triangle-fill',
                'title'    => 'Overdue: ' . $r['order_code'],
                'text'     => $r['full_name'] . ' — Due ' . fmt_date($r['delivery_date']),
                'link'     => url('orders/view.php?id=' . (int)$r['id']),
                'phone'    => $r['whatsapp_number'] ?: $r['mobile_number'],
                'wa_text'  => "Assalam-o-Alaikum {$r['full_name']}, update from " . get_settings()['business_name'] . " regarding your order {$r['order_code']}.",
            ];
        }

        // 2. Upcoming deliveries (today through +3 days)
        $stmt = $pdo->prepare(
            "SELECT o.id, o.order_code, o.delivery_date, o.status, c.full_name, c.whatsapp_number, c.mobile_number
             FROM orders o JOIN customers c ON c.id = o.customer_id
             WHERE o.status IN ('pending','in_progress') AND o.delivery_date BETWEEN ? AND ?
             ORDER BY o.delivery_date ASC LIMIT 5"
        );
        $stmt->execute([$today, $soon]);
        foreach ($stmt->fetchAll() as $r) {
            $items[] = [
                'type'     => 'upcoming',
                'severity' => 'warning',
                'icon'     => 'bi-calendar-event-fill',
                'title'    => ($r['delivery_date'] === $today ? 'Due Today: ' : 'Upcoming: ') . $r['order_code'],
                'text'     => $r['full_name'] . ' — ' . fmt_date($r['delivery_date']),
                'link'     => url('orders/view.php?id=' . (int)$r['id']),
                'phone'    => $r['whatsapp_number'] ?: $r['mobile_number'],
                'wa_text'  => "Assalam-o-Alaikum {$r['full_name']}, your order {$r['order_code']} at " . get_settings()['business_name'] . ' is scheduled for delivery on ' . fmt_date($r['delivery_date']) . '.',
            ];
        }

        // 3. Ready suits waiting pickup
        $stmt = $pdo->query(
            "SELECT o.id, o.order_code, o.balance_due, c.full_name, c.whatsapp_number, c.mobile_number
             FROM orders o JOIN customers c ON c.id = o.customer_id
             WHERE o.status = 'ready'
             ORDER BY o.updated_at DESC LIMIT 5"
        );
        foreach ($stmt->fetchAll() as $r) {
            $balNote = (float)$r['balance_due'] > 0 ? ' · Due ' . money_short($r['balance_due']) : ' · Paid';
            $items[] = [
                'type'     => 'ready',
                'severity' => 'success',
                'icon'     => 'bi-check2-circle',
                'title'    => 'Ready Suit: ' . $r['order_code'],
                'text'     => $r['full_name'] . $balNote,
                'link'     => url('orders/view.php?id=' . (int)$r['id']),
                'phone'    => $r['whatsapp_number'] ?: $r['mobile_number'],
                'wa_text'  => "Assalam-o-Alaikum {$r['full_name']}, your suit (Order {$r['order_code']}) is ready for pickup at " . get_settings()['business_name'] . ((float)$r['balance_due'] > 0 ? '. Remaining balance: ' . money($r['balance_due']) . '.' : '.'),
            ];
        }

        // 4. Today's new orders
        $stmt = $pdo->prepare(
            "SELECT o.id, o.order_code, c.full_name, o.suit_type
             FROM orders o JOIN customers c ON c.id = o.customer_id
             WHERE o.order_date = ? AND o.status <> 'cancelled'
             ORDER BY o.id DESC LIMIT 4"
        );
        $stmt->execute([$today]);
        foreach ($stmt->fetchAll() as $r) {
            $items[] = [
                'type'     => 'new_order',
                'severity' => 'gold',
                'icon'     => 'bi-bag-plus-fill',
                'title'    => 'New Order: ' . $r['order_code'],
                'text'     => $r['full_name'] . ' — ' . $r['suit_type'],
                'link'     => url('orders/view.php?id=' . (int)$r['id']),
                'phone'    => null,
                'wa_text'  => '',
            ];
        }

        // 5. Pending payments summary
        $stmt = $pdo->query(
            "SELECT o.id, o.order_code, o.balance_due, c.full_name, c.whatsapp_number, c.mobile_number
             FROM orders o JOIN customers c ON c.id = o.customer_id
             WHERE o.status <> 'cancelled' AND o.balance_due > 0
             ORDER BY o.delivery_date ASC LIMIT 4"
        );
        foreach ($stmt->fetchAll() as $r) {
            $items[] = [
                'type'     => 'payment',
                'severity' => 'info',
                'icon'     => 'bi-cash-stack',
                'title'    => 'Pending Balance: ' . money_short($r['balance_due']),
                'text'     => $r['full_name'] . ' (' . $r['order_code'] . ')',
                'link'     => url('payments/create.php?order_id=' . (int)$r['id']),
                'phone'    => $r['whatsapp_number'] ?: $r['mobile_number'],
                'wa_text'  => "Assalam-o-Alaikum {$r['full_name']}, friendly reminder regarding your remaining balance of " . money($r['balance_due']) . " for order {$r['order_code']} at " . get_settings()['business_name'] . '.',
            ];
        }

        // Total counts for badge
        $counts = [
            'overdue'  => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('pending','in_progress','ready') AND delivery_date < '{$today}'")->fetchColumn(),
            'upcoming' => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('pending','in_progress') AND delivery_date BETWEEN '{$today}' AND '{$soon}'")->fetchColumn(),
            'ready'    => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'ready'")->fetchColumn(),
            'new'      => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_date = '{$today}' AND status <> 'cancelled'")->fetchColumn(),
            'payments' => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status <> 'cancelled' AND balance_due > 0")->fetchColumn(),
        ];
    } catch (Throwable $e) {
        error_log('[Notifications] ' . $e->getMessage());
        $counts = ['overdue' => 0, 'upcoming' => 0, 'ready' => 0, 'new' => 0, 'payments' => 0];
    }

    $result = [
        'items'  => $items,
        'counts' => $counts,
        'badge'  => $counts['overdue'] + $counts['upcoming'] + $counts['ready'],
    ];
    return $result;
}
