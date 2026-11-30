<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 tr-no-print">
  <div class="d-flex gap-2">
    <a href="<?= e(tr_url('admin/codes')) ?>" class="btn btn-tr-outline btn-sm">Code Inventory</a>
    <a href="<?= e(tr_url('admin/codes-export')) ?>" class="btn btn-tr-primary btn-sm">CSV Export &amp; Print QR Sheet</a>
  </div>
  <?php if (!empty($qrRows)): ?>
  <button type="button" id="btn-print-qr-sheet" class="btn btn-tr-primary btn-sm">
    <?= tr_icon('printer', 'tr-icon') ?>
    <span>Print QR Label Sheet</span>
  </button>
  <?php endif; ?>
</div>

<section class="tr-card p-3 p-md-4 mb-4 tr-no-print">
  <h2 class="h6 fw-bold mb-2">Audited Reprint &amp; CSV Export Controls</h2>
  <p class="small text-tr-muted mb-3">Decrypting <code>code_ciphertext</code> (AES-256-GCM) increments <code>print_count</code>, updates status from <code>generated</code> to <code>printed</code>, and writes an entry to <code>audit_logs</code> (zero plaintext codes logged).</p>

  <form method="post" action="index.php?page=admin/codes-export" class="row g-3 align-items-end" data-tr-validate-form novalidate>
    <?= tr_csrf_field() ?>
    <div class="col-12 col-md-4">
      <label for="export-batch" class="form-label small fw-semibold">Production Batch</label>
      <select name="batch_id" id="export-batch" class="form-select" required>
        <?php foreach ($batches as $b): ?>
          <option value="<?= e($b['id']) ?>" <?= ((int)$selectedBatchId === (int)$b['id']) ? 'selected' : '' ?>>
            <?= e($b['batch_code'] . ' (' . $b['generated_count'] . ' codes)') ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-4">
      <label for="export-reason" class="form-label small fw-semibold">Audit Reason</label>
      <input type="text" name="reason" id="export-reason" class="form-control" required minlength="3" placeholder="Factory box label run #1">
    </div>
    <div class="col-6 col-md-2">
      <label for="export-limit" class="form-label small fw-semibold">Max Labels</label>
      <input type="number" name="limit" id="export-limit" class="form-control" min="1" max="200" value="24">
    </div>
    <div class="col-6 col-md-2">
      <div class="form-check mb-2">
        <input class="form-check-input" type="checkbox" name="skip_redeemed" value="1" id="skip-redeemed" checked style="width: 20px; height: 20px;">
        <label class="form-check-label small ms-2" for="skip-redeemed">Skip redeemed/blocked</label>
      </div>
    </div>
    <div class="col-12 d-flex flex-wrap gap-2">
      <button type="submit" name="export_mode" value="qr_sheet" class="btn btn-tr-primary btn-sm">
        <?= tr_icon('qr', 'tr-icon') ?>
        <span>Generate Scannable QR Sheet</span>
      </button>
      <button type="submit" name="export_mode" value="csv" class="btn btn-tr-outline btn-sm">
        <?= tr_icon('download', 'tr-icon') ?>
        <span>Download Audited CSV</span>
      </button>
    </div>
  </form>
</section>

<?php if (!empty($qrRows)): ?>
<section class="tr-card p-3 p-md-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 tr-no-print">
    <h2 class="h6 fw-bold mb-0">Real Scannable QR Label Sheet (<?= e(count($qrRows)) ?> Labels)</h2>
    <span class="tr-badge tr-badge-success"><?= tr_icon('check-circle', 'tr-icon') ?><span>Real Scannable QR Code (ISO/IEC 18004)</span></span>
  </div>

  <div class="tr-qr-sheet-grid">
    <?php foreach ($qrRows as $lbl): ?>
    <div class="tr-qr-label-card">
      <div class="small fw-bold text-tr-primary mb-1">TrueReward Official Label</div>
      <div class="my-2 d-flex justify-content-center">
        <?= $qrSvg->renderSvg($lbl['verification_code'], 116, 'Scannable QR code for ' . $lbl['serial_number']) ?>
      </div>
      <div class="fw-bold mt-1" style="font-family: monospace; font-size: 0.72rem;"><?= e($lbl['verification_code']) ?></div>
      <div class="text-tr-muted mt-1" style="font-size: 0.7rem;">Serial: <?= e($lbl['serial_number']) ?> &middot; <?= e($lbl['sku']) ?></div>
      <div class="text-tr-muted" style="font-size: 0.68rem;"><?= e($lbl['batch_code']) ?> &middot; Print #<?= e($lbl['print_count']) ?></div>
    </div>
    <?php endforeach; ?>
  </div>
</section>
<?php else: ?>
<section class="tr-card p-4 text-center small text-tr-muted tr-no-print">
  Select a batch with generated codes above and click <strong>Generate Scannable QR Sheet</strong> or <strong>Download Audited CSV</strong>.
</section>
<?php endif; ?>
