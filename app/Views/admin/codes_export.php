<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 tr-no-print">
  <div class="d-flex gap-2">
    <a href="<?= e(tr_url('admin/codes')) ?>" class="btn btn-tr-outline btn-sm">Code Inventory</a>
    <a href="<?= e(tr_url('admin/codes-export')) ?>" class="btn btn-tr-primary btn-sm">CSV Export &amp; Print QR Sheet</a>
  </div>
  <div class="d-flex gap-2">
    <button type="button" class="btn btn-tr-outline btn-sm" data-bs-toggle="modal" data-bs-target="#csvExportModal">
      <?= tr_icon('download', 'tr-icon') ?>
      <span>Preview CSV Export</span>
    </button>
    <button type="button" id="btn-print-qr-sheet" class="btn btn-tr-primary btn-sm">
      <?= tr_icon('printer', 'tr-icon') ?>
      <span>Print QR Label Sheet</span>
    </button>
  </div>
</div>

<!-- Export & Reprint Audit Options -->
<section class="tr-card p-3 p-md-4 mb-4 tr-no-print">
  <h2 class="h6 fw-bold mb-2">Audited Reprint &amp; Export Controls</h2>
  <p class="small text-tr-muted mb-3">In Phase 4, decrypting <code>code_ciphertext</code> (AES-256-GCM) for label printing requires Admin authorization, updates <code>print_count</code>, and writes an entry to <code>audit_logs</code>.</p>
  <form class="row g-3 align-items-end" data-tr-demo-form data-tr-demo-message="Reprint sheet filter updated (sample preview labels shown below)." novalidate>
    <div class="col-12 col-md-4">
      <label for="export-batch" class="form-label small fw-semibold">Batch</label>
      <select id="export-batch" class="form-select">
        <option>BATCH-2026-11-COF01 (PureRoast Coffee)</option>
        <option>BATCH-2026-11-TEA01 (Ceylon Green Tea)</option>
      </select>
    </div>
    <div class="col-12 col-md-4">
      <label for="export-reason" class="form-label small fw-semibold">Audit Reason</label>
      <input type="text" id="export-reason" class="form-control" required value="Damaged packaging roll #3 reprint">
    </div>
    <div class="col-12 col-md-4">
      <div class="form-check mb-2">
        <input class="form-check-input" type="checkbox" id="skip-redeemed" checked style="width: 20px; height: 20px;">
        <label class="form-check-label small ms-2" for="skip-redeemed">Skip redeemed &amp; blocked codes</label>
      </div>
      <button type="submit" class="btn btn-tr-outline btn-sm w-100">Apply Print Filter</button>
    </div>
  </form>
</section>

<!-- Print-Ready QR Label Sheet -->
<section class="tr-card p-3 p-md-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 tr-no-print">
    <h2 class="h6 fw-bold mb-0">QR Sheet Layout Preview (6 Sample Labels)</h2>
    <span class="tr-badge tr-badge-warning"><?= tr_icon('alert', 'tr-icon') ?><span>Demo Placeholder — Not Scannable</span></span>
  </div>
  <p class="small text-tr-muted mb-3 tr-no-print">
    These graphics are decorative layout placeholders only and cannot be scanned or used to verify a real product. Scannable cryptographic QR codes are generated in Phase 4.
  </p>

  <div class="tr-qr-sheet-grid">
    <?php
    $sampleLabels = [
        ['serial' => 'TRCOF01-000101', 'code' => '7K9M-4P2Q-8X3N-6V5R-2T4W', 'batch' => 'BATCH-2026-11-COF01', 'sku' => 'TR-BEV-001'],
        ['serial' => 'TRCOF01-000103', 'code' => '2D4F-6H8J-9K3L-5M7N-4P2Q', 'batch' => 'BATCH-2026-11-COF01', 'sku' => 'TR-BEV-001'],
        ['serial' => 'TRCOF01-000104', 'code' => '5R7T-9V2W-3X4Y-6Z8A-7B9C', 'batch' => 'BATCH-2026-11-COF01', 'sku' => 'TR-BEV-001'],
        ['serial' => 'TRCOF01-000105', 'code' => '8C2D-4E6F-7G9H-2J3K-5L7M', 'batch' => 'BATCH-2026-11-COF01', 'sku' => 'TR-BEV-001'],
        ['serial' => 'TRCOF01-000106', 'code' => '9N3P-5Q7R-8S2T-4U6V-8W3X', 'batch' => 'BATCH-2026-11-COF01', 'sku' => 'TR-BEV-001'],
        ['serial' => 'TRCOF01-000107', 'code' => '4Y6Z-8A2B-3C5D-7E9F-2G4H', 'batch' => 'BATCH-2026-11-COF01', 'sku' => 'TR-BEV-001'],
    ];
    foreach ($sampleLabels as $lbl):
    ?>
    <div class="tr-qr-label-card">
      <div class="small fw-bold text-tr-primary mb-1">TrueReward Label Preview</div>
      <div class="my-2 d-flex justify-content-center"><?= tr_sample_qr_svg($lbl['serial'], 108) ?></div>
      <div class="fw-bold mt-1" style="font-family: monospace; font-size: 0.72rem;"><?= e($lbl['code']) ?></div>
      <div class="text-tr-muted mt-1" style="font-size: 0.7rem;">Serial: <?= e($lbl['serial']) ?> &middot; <?= e($lbl['sku']) ?></div>
      <div class="text-tr-muted" style="font-size: 0.68rem;"><?= e($lbl['batch']) ?></div>
    </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- CSV Export Preview Modal -->
<div class="modal fade" id="csvExportModal" tabindex="-1" aria-labelledby="csvExportModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content" style="border-radius: 16px;">
      <div class="modal-header">
        <h2 class="modal-title h5 fw-bold" id="csvExportModalLabel">Audited CSV Export Preview</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="small text-tr-muted">Sample CSV structure generated strictly in memory on authorized Admin export:</p>
        <pre class="p-3 rounded-3 small mb-0" style="background-color: #F6F7F4; border: 1px solid var(--tr-border);">serial_number,batch_code,product_sku,verification_code,status
TRCOF01-000101,BATCH-2026-11-COF01,TR-BEV-001,7K9M-4P2Q-8X3N-6V5R-2T4W,printed
TRCOF01-000103,BATCH-2026-11-COF01,TR-BEV-001,2D4F-6H8J-9K3L-5M7N-4P2Q,generated</pre>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
