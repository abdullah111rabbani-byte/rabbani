<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_role(['super_admin', 'manager']);

if (!is_post()) {
    redirect('measurements/index.php');
}
require_csrf();

$id = (int)($_POST['id'] ?? 0);
$pdo = db();
$stmt = $pdo->prepare('SELECT m.id, m.profile_name, m.customer_id, c.full_name FROM customer_measurements m JOIN customers c ON c.id = m.customer_id WHERE m.id = ? LIMIT 1');
$stmt->execute([$id]);
$m = $stmt->fetch();
if (!$m) {
    flash('danger', 'Measurement profile not found.');
    redirect('measurements/index.php');
}

// Orders store measurement_snapshot JSON and FK is ON DELETE SET NULL, so historical orders remain intact
$del = $pdo->prepare('DELETE FROM customer_measurements WHERE id = ?');
$del->execute([$id]);
log_activity('measurement_deleted', "Deleted measurement profile '{$m['profile_name']}' for {$m['full_name']}.", 'measurement', $id);
flash('success', "Measurement profile '{$m['profile_name']}' deleted.");
redirect('measurements/history.php?customer_id=' . (int)$m['customer_id']);
