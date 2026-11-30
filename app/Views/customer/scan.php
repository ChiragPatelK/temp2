<section class="mb-3">
  <h1 class="h4 fw-bold mb-1">Scan Product QR Code</h1>
  <p class="small text-tr-muted mb-0">Reveal the scratch-off QR code inside your product packaging and align it inside the frame.</p>
</section>

<section class="tr-card p-3 p-sm-4 mb-3">
  <div class="tr-qr-frame mb-3" id="tr-qr-reader" data-tr-result-url="<?= e(tr_url('customer/claim-result')) ?>">
    <div id="qr-idle-state" class="text-center">
      <div class="tr-brand-icon mx-auto mb-2" style="width: 48px; height: 48px;">
        <?= tr_icon('camera', 'tr-icon-lg') ?>
      </div>
      <p class="fw-semibold small mb-1">Camera Scanner Ready</p>
      <p class="small text-tr-muted mb-0" id="qr-scanner-status">Tap Start Camera Scanner below or use manual code entry.</p>
    </div>
  </div>

  <!-- Explicit Camera Permission Denied Fallback State -->
  <div id="qr-permission-denied" class="alert border-0 p-3 mb-3 d-none" style="background-color: var(--tr-danger-soft); color: var(--tr-danger); border-radius: 12px;" role="alert">
    <div class="fw-bold small d-flex align-items-center gap-2 mb-1">
      <?= tr_icon('alert', 'tr-icon') ?>
      <span>Camera Permission Denied or Unavailable</span>
    </div>
    <p class="small mb-2">Allow camera access in your browser site settings and retry, or enter the 20-character scratch-off code manually.</p>
    <a href="<?= e(tr_url('customer/claim-manual')) ?>" class="btn btn-tr-danger btn-sm">
      <?= tr_icon('keyboard', 'tr-icon') ?>
      <span>Use Manual Code Entry</span>
    </a>
  </div>

  <div class="d-grid gap-2">
    <button type="button" id="btn-start-camera" class="btn btn-tr-primary">
      <?= tr_icon('camera', 'tr-icon') ?>
      <span>Start Camera Scanner</span>
    </button>
    <button type="button" id="btn-stop-camera" class="btn btn-tr-outline d-none">
      <?= tr_icon('x-circle', 'tr-icon') ?>
      <span>Stop Camera</span>
    </button>
    <a href="<?= e(tr_url('customer/claim-manual')) ?>" class="btn btn-tr-outline">
      <?= tr_icon('keyboard', 'tr-icon') ?>
      <span>Enter Code Manually Instead</span>
    </a>
    <button type="button" id="btn-simulate-camera-denied" class="btn btn-tr-outline btn-sm text-tr-muted">
      Simulate Camera Permission Denied
    </button>
  </div>
</section>

<!-- Demo Outcomes Quick Preview -->
<section class="tr-card p-3" aria-labelledby="demo-scan-outcomes">
  <h2 id="demo-scan-outcomes" class="h6 fw-bold mb-2">Sample Scan Outcome Previews</h2>
  <p class="small text-tr-muted mb-3">Preview every Phase 2 verification outcome without a physical camera:</p>
  <div class="d-grid gap-2">
    <a href="<?= e(tr_url('customer/claim-result', ['state' => 'success'])) ?>" class="btn btn-tr-outline btn-sm justify-content-between">
      <span>Valid Code + Campaign Bonus</span>
      <span class="tr-badge tr-badge-success">Success</span>
    </a>
    <a href="<?= e(tr_url('customer/claim-result', ['state' => 'invalid'])) ?>" class="btn btn-tr-outline btn-sm justify-content-between">
      <span>Code Not Found</span>
      <span class="tr-badge tr-badge-danger">Invalid</span>
    </a>
    <a href="<?= e(tr_url('customer/claim-result', ['state' => 'redeemed_self'])) ?>" class="btn btn-tr-outline btn-sm justify-content-between">
      <span>Already Redeemed (Your Account)</span>
      <span class="tr-badge tr-badge-warning">Own Claim</span>
    </a>
    <a href="<?= e(tr_url('customer/claim-result', ['state' => 'redeemed_other'])) ?>" class="btn btn-tr-outline btn-sm justify-content-between">
      <span>Already Redeemed (Another Account)</span>
      <span class="tr-badge tr-badge-neutral">Private</span>
    </a>
    <a href="<?= e(tr_url('customer/claim-result', ['state' => 'blocked'])) ?>" class="btn btn-tr-outline btn-sm justify-content-between">
      <span>Inactive, Blocked or Recalled</span>
      <span class="tr-badge tr-badge-danger">Blocked</span>
    </a>
    <a href="<?= e(tr_url('customer/claim-result', ['state' => 'rate_limited'])) ?>" class="btn btn-tr-outline btn-sm justify-content-between">
      <span>Too Many Attempts</span>
      <span class="tr-badge tr-badge-warning">Cooldown</span>
    </a>
  </div>
</section>
