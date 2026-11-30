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
  <form id="qr-claim-form" method="post" action="index.php?page=customer/claims" class="d-none">
    <?= tr_csrf_field() ?>
    <input type="hidden" name="channel" value="qr_scan">
    <input type="hidden" name="code" id="qr-claim-code" value="">
  </form>
</section>

<section class="tr-card p-3" aria-labelledby="scan-help-heading">
  <h2 id="scan-help-heading" class="h6 fw-bold mb-2">Verification Tips</h2>
  <ul class="small text-tr-muted mb-0 ps-3">
    <li class="mb-1">Hold your camera steady 10–15 cm above the printed QR code in good lighting.</li>
    <li class="mb-1">Each factory-issued packaging code can only be claimed once.</li>
    <li>If your device does not have a camera or permission is blocked, use <a href="<?= e(tr_url('customer/claim-manual')) ?>" class="fw-semibold text-tr-primary">Manual Code Entry</a>.</li>
  </ul>
</section>
