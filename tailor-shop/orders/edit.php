<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_auth();
$pdo = db();
$settings = get_settings();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$order = $stmt->fetch();
if (!$order) {
    flash('danger', 'Order not found.');
    redirect('orders/index.php');
}

$customers = $pdo->query('SELECT id, customer_code, full_name, mobile_number FROM customers ORDER BY full_name ASC')->fetchAll();
$iStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC');
$iStmt->execute([$id]);
$items = $iStmt->fetchAll();
if (!$items) {
    $items = [[
        'suit_type' => $order['suit_type'], 'quantity' => $order['quantity'],
        'fabric_details' => $order['fabric_details'],
        'unit_stitching_charge' => round((float)$order['stitching_charges'] / max(1, (int)$order['quantity']), 2),
        'additional_charge' => $order['additional_charges'], 'notes' => '',
    ]];
}

$errors = [];
$old = $order;

if (is_post()) {
    require_csrf();
    $old['customer_id'] = (int)($_POST['customer_id'] ?? $order['customer_id']);
    $old['measurement_id'] = (int)($_POST['measurement_id'] ?? 0);
    $old['order_date'] = trim((string)($_POST['order_date'] ?? $order['order_date']));
    $old['delivery_date'] = trim((string)($_POST['delivery_date'] ?? $order['delivery_date']));
    $old['discount'] = max(0.0, round((float)($_POST['discount'] ?? 0), 2));
    $old['status'] = array_key_exists($_POST['status'] ?? '', order_statuses()) ? $_POST['status'] : $order['status'];
    $old['special_instructions'] = trim((string)($_POST['special_instructions'] ?? ''));

    $sTypes = $_POST['item_suit_type'] ?? [];
    $qtys   = $_POST['item_quantity'] ?? [];
    $fabs   = $_POST['item_fabric'] ?? [];
    $units  = $_POST['item_unit_charge'] ?? [];
    $adds   = $_POST['item_additional'] ?? [];
    $notes  = $_POST['item_notes'] ?? [];

    $newItems = [];
    $totalQty = 0; $totalStitch = 0.0; $totalAdd = 0.0;
    $summaryTypes = []; $summaryFabrics = [];
    if (is_array($sTypes)) {
        for ($i = 0; $i < count($sTypes); $i++) {
            $st = trim((string)($sTypes[$i] ?? ''));
            if ($st === '') continue;
            $q = max(1, (int)($qtys[$i] ?? 1));
            $uc = max(0.0, round((float)($units[$i] ?? 0), 2));
            $ac = max(0.0, round((float)($adds[$i] ?? 0), 2));
            $fb = trim((string)($fabs[$i] ?? ''));
            $nt = trim((string)($notes[$i] ?? ''));
            $newItems[] = [
                'suit_type' => $st, 'quantity' => $q, 'fabric_details' => $fb,
                'unit_stitching_charge' => $uc, 'additional_charge' => $ac,
                'line_total' => round($q * $uc + $ac, 2), 'notes' => $nt,
            ];
            $totalQty += $q;
            $totalStitch += ($q * $uc);
            $totalAdd += $ac;
            $summaryTypes[] = $st;
            if ($fb !== '') $summaryFabrics[] = $fb;
        }
    }

    if (!$newItems) $errors[] = 'At least one suit item is required.';
    if (!is_valid_date($old['order_date']) || !is_valid_date($old['delivery_date'])) $errors[] = 'Invalid order or delivery date.';
    if ($old['discount'] > ($totalStitch + $totalAdd) && ($totalStitch + $totalAdd) > 0) $errors[] = 'Discount cannot exceed subtotal.';

    if (!$errors) {
        $pdo->beginTransaction();
        try {
            $measurementId = null;
            $snapshotJson = $order['measurement_snapshot'];
            if ($old['measurement_id'] > 0) {
                $mStmt = $pdo->prepare('SELECT * FROM customer_measurements WHERE id = ? AND customer_id = ? LIMIT 1');
                $mStmt->execute([$old['measurement_id'], $old['customer_id']]);
                $mRow = $mStmt->fetch();
                if ($mRow) {
                    $measurementId = (int)$mRow['id'];
                    $snapshotJson = json_encode($mRow);
                }
            }

            $suitSummary = implode(', ', array_unique($summaryTypes));
            if (strlen($suitSummary) > 145) $suitSummary = substr($suitSummary, 0, 142) . '...';
            $fabricSummary = implode('; ', array_unique($summaryFabrics));
            $deliveredAt = $old['status'] === 'delivered' ? ($order['delivered_at'] ?: date('Y-m-d H:i:s')) : null;

            $upd = $pdo->prepare(
                'UPDATE orders SET
                    customer_id=?, measurement_id=?, measurement_snapshot=?,
                    order_date=?, delivery_date=?, suit_type=?, quantity=?, fabric_details=?,
                    stitching_charges=?, additional_charges=?, discount=?, status=?,
                    special_instructions=?, delivered_at=?
                 WHERE id=?'
            );
            $upd->execute([
                $old['customer_id'], $measurementId, $snapshotJson,
                $old['order_date'], $old['delivery_date'], $suitSummary, $totalQty,
                $fabricSummary !== '' ? $fabricSummary : null,
                $totalStitch, $totalAdd, $old['discount'], $old['status'],
                $old['special_instructions'] !== '' ? $old['special_instructions'] : null,
                $deliveredAt, $id,
            ]);

            $pdo->prepare('DELETE FROM order_items WHERE order_id = ?')->execute([$id]);
            $iIns = $pdo->prepare(
                'INSERT INTO order_items (order_id, suit_type, quantity, fabric_details, unit_stitching_charge, additional_charge, line_total, notes)
                 VALUES (?,?,?,?,?,?,?,?)'
            );
            foreach ($newItems as $it) {
                $iIns->execute([$id, $it['suit_type'], $it['quantity'], $it['fabric_details'] ?: null, $it['unit_stitching_charge'], $it['additional_charge'], $it['line_total'], $it['notes'] ?: null]);
            }

            sync_order_financials($pdo, $id);
            if ($snapshotJson) {
                $snapData = json_decode($snapshotJson, true);
                if (is_array($snapData)) {
                    save_order_measurement_snapshot($pdo, $id, $old['customer_id'], $measurementId, $snapData);
                }
            }
            $pdo->commit();
            log_activity('order_updated', "Updated order {$order['order_code']}.", 'order', $id);
            flash('success', "Order {$order['order_code']} updated and totals recalculated.");
            redirect('orders/view.php?id=' . $id);
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('[OrderEdit] ' . $e->getMessage());
            $errors[] = 'Failed to update order.';
        }
    }
    $items = $newItems ?: $items;
}

$pageTitle = 'Edit Order — ' . $order['order_code'];
$extraScripts = ['assets/js/orders.js'];
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="gs-page-head">
  <div>
    <h1 class="gs-page-title">Edit Order <?= e($order['order_code']) ?></h1>
    <p class="gs-page-subtitle">Already paid: <strong><?= e(money($order['amount_paid'])) ?></strong> (preserved automatically from actual payment records).</p>
  </div>
  <a href="<?= e(url('orders/view.php?id=' . $id)) ?>" class="btn btn-gs-outline"><i class="bi bi-arrow-left me-1"></i>Back to Order</a>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" id="gsOrderForm"
      data-currency="<?= e($settings['currency_symbol']) ?>"
      data-measurements-url="<?= e(url('orders/customer_data.php')) ?>"
      data-existing-paid="<?= e($order['amount_paid']) ?>"
      data-guard-submit>
  <?= csrf_field() ?>
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="gs-card mb-4">
        <div class="gs-card-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Customer</label>
              <select name="customer_id" id="orderCustomerSelect" class="form-select" required>
                <?php foreach ($customers as $c): ?>
                  <option value="<?= (int)$c['id'] ?>" <?= (int)$old['customer_id'] === (int)$c['id'] ? 'selected' : '' ?>>
                    <?= e($c['full_name'] . ' — ' . $c['customer_code']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Measurement Profile</label>
              <select name="measurement_id" id="orderMeasurementSelect" class="form-select" data-selected="<?= (int)($old['measurement_id'] ?? 0) ?>"></select>
            </div>
            <div class="col-12"><div id="measurementPreviewBox" class="gs-measure-box small text-muted"></div></div>
            <div class="col-md-4"><label class="form-label">Order Date</label><input type="date" name="order_date" class="form-control" value="<?= e($old['order_date']) ?>" required></div>
            <div class="col-md-4"><label class="form-label">Delivery Date</label><input type="date" name="delivery_date" class="form-control" value="<?= e($old['delivery_date']) ?>" required></div>
            <div class="col-md-4">
              <label class="form-label">Status</label>
              <select name="status" class="form-select">
                <?php foreach (order_statuses() as $sk => $sm): ?>
                  <option value="<?= e($sk) ?>" <?= $old['status'] === $sk ? 'selected' : '' ?>><?= e($sm['label']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </div>
      </div>

      <div class="gs-card mb-4">
        <div class="gs-card-header">
          <h5 class="gs-card-title">Order Line Items</h5>
          <button type="button" class="btn btn-sm btn-gs-outline" id="addOrderItemBtn"><i class="bi bi-plus-lg me-1"></i>Add Row</button>
        </div>
        <div class="gs-card-body">
          <div id="orderItemsContainer" class="d-flex flex-column gap-3">
            <?php foreach ($items as $it): ?>
              <div class="order-item-row p-3 rounded-3 border" style="border-color:var(--gs-border-strong)!important;background:var(--gs-surface-alt);">
                <div class="row g-2 align-items-end">
                  <div class="col-md-4"><label class="form-label">Suit Type</label><input type="text" name="item_suit_type[]" class="form-control" value="<?= e($it['suit_type']) ?>" required></div>
                  <div class="col-4 col-md-2"><label class="form-label">Qty</label><input type="number" name="item_quantity[]" min="1" class="form-control item-qty tabular-nums" value="<?= (int)$it['quantity'] ?>" required></div>
                  <div class="col-4 col-md-3"><label class="form-label">Stitching / Unit</label><input type="number" step="0.01" min="0" name="item_unit_charge[]" class="form-control item-unit tabular-nums" value="<?= e($it['unit_stitching_charge']) ?>"></div>
                  <div class="col-4 col-md-3"><label class="form-label">Additional</label><input type="number" step="0.01" min="0" name="item_additional[]" class="form-control item-add tabular-nums" value="<?= e($it['additional_charge']) ?>"></div>
                  <div class="col-md-5"><label class="form-label">Fabric</label><input type="text" name="item_fabric[]" class="form-control" value="<?= e($it['fabric_details'] ?? '') ?>"></div>
                  <div class="col-md-5"><label class="form-label">Notes</label><input type="text" name="item_notes[]" class="form-control" value="<?= e($it['notes'] ?? '') ?>"></div>
                  <div class="col-md-2 text-end">
                    <div class="fw-bold item-line-total tabular-nums mb-1"><?= e(money($it['line_total'] ?? 0)) ?></div>
                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 remove-item-btn"><i class="bi bi-x-lg"></i></button>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <div class="gs-card">
        <div class="gs-card-body">
          <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Discount</label><input type="number" step="0.01" min="0" name="discount" id="orderDiscount" class="form-control tabular-nums" value="<?= e($old['discount']) ?>"></div>
            <div class="col-md-8"><label class="form-label">Special Instructions</label><textarea name="special_instructions" class="form-control" rows="2"><?= e($old['special_instructions'] ?? '') ?></textarea></div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="gs-summary-card">
        <div class="gs-eyebrow mb-1">Recalculated Total</div>
        <div class="gs-summary-row"><span>Quantity</span><strong id="sumQty" class="text-white">0</strong></div>
        <div class="gs-summary-row"><span>Stitching</span><span id="sumStitching" class="tabular-nums"></span></div>
        <div class="gs-summary-row"><span>Additional</span><span id="sumAdditional" class="tabular-nums"></span></div>
        <div class="gs-summary-row"><span>Discount</span><span id="sumDiscount" class="tabular-nums text-warning"></span></div>
        <div class="gs-summary-total"><span>Net Total</span><span id="sumTotal" class="tabular-nums"></span></div>
        <div class="gs-summary-row mt-2"><span>Recorded Payments</span><span id="sumPaid" class="tabular-nums text-success"></span></div>
        <div class="gs-summary-row"><span>Balance Due</span><strong id="sumBalance" class="tabular-nums text-white fs-5"></strong></div>
        <div class="d-grid gap-2 mt-4">
          <button type="submit" class="btn btn-gs-gold py-2"><i class="bi bi-check2 me-1"></i>Save Changes</button>
          <a href="<?= e(url('orders/view.php?id=' . $id)) ?>" class="btn btn-outline-light">Cancel</a>
        </div>
      </div>
    </div>
  </div>
</form>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
