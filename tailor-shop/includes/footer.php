<?php
declare(strict_types=1);
$settings = get_settings();
$flashes = get_flashes();
?>
    </main>

    <footer class="gs-footer no-print">
      <span>&copy; <?= date('Y') ?> <strong><?= e($settings['business_name']) ?></strong> — <?= e($settings['tagline']) ?></span>
      <span>System v<?= e(APP_VERSION) ?> · <?= e(date('d M Y')) ?></span>
    </footer>
  </div>
</div>

<!-- Reusable Confirmation Modal -->
<div class="modal fade" id="gsConfirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" id="gsConfirmForm" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="id" id="gsConfirmId" value="">
      <div class="modal-header">
        <h5 class="modal-title gs-serif" id="gsConfirmTitle">Confirm Action</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="mb-0" id="gsConfirmMessage">Are you sure you want to proceed?</p>
        <div class="mt-3 d-none" id="gsConfirmReasonWrap">
          <label for="gsConfirmReason" class="form-label">Reason (required for audit log)</label>
          <input type="text" class="form-control" name="reason" id="gsConfirmReason" maxlength="240" placeholder="Enter reason...">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-gs-outline" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-danger" id="gsConfirmBtn">Confirm</button>
      </div>
    </form>
  </div>
</div>

<!-- Toast Container -->
<div class="toast-container position-fixed bottom-0 end-0 p-3 no-print" id="gsToastContainer">
  <?php foreach ($flashes as $f): ?>
    <?php
      $ftype = $f['type'] ?? 'info';
      $icon = $ftype === 'success' ? 'bi-check-circle-fill text-success'
        : ($ftype === 'danger' ? 'bi-x-circle-fill text-danger'
        : ($ftype === 'warning' ? 'bi-exclamation-triangle-fill text-warning' : 'bi-info-circle-fill text-info'));
    ?>
    <div class="toast gs-toast align-items-center border-0 mb-2" role="alert" aria-live="polite">
      <div class="d-flex">
        <div class="toast-body d-flex align-items-center gap-2">
          <i class="bi <?= $icon ?> fs-5"></i>
          <span><?= e($f['message']) ?></span>
        </div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<script src="<?= e(url('assets/vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(url('assets/vendor/chartjs/chart.umd.min.js')) ?>"></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
<?php if (!empty($extraScripts) && is_array($extraScripts)): ?>
  <?php foreach ($extraScripts as $src): ?>
    <script src="<?= e(url($src)) ?>"></script>
  <?php endforeach; ?>
<?php endif; ?>
</body>
</html>
