<section class="mb-3">
  <h1 class="h4 fw-bold mb-1">Enter Product Code</h1>
  <p class="small text-tr-muted mb-0">Type the 20-character scratch-off code printed inside your product box.</p>
</section>

<section class="tr-card p-3 p-sm-4 mb-3">
  <form id="manual-claim-form" data-tr-result-url="<?= e(tr_url('customer/claim-result')) ?>" novalidate>
    <div class="mb-3">
      <label for="manual-product-code" class="form-label fw-semibold small">20-Character Verification Code</label>
      <input type="text"
             id="manual-product-code"
             class="form-control tr-code-input"
             maxlength="24"
             autocomplete="off"
             spellcheck="false"
             required
             placeholder="7K9M-4P2Q-8X3N-6V5R-2T4W">
      <div class="form-text text-tr-muted">Characters automatically uppercase and format. Digits 0/1 and letters O/I are not used.</div>
      <div class="invalid-feedback">Please enter all 20 valid characters of your packaging code.</div>
    </div>

    <button type="submit" class="btn btn-tr-primary w-100 mb-2">
      <?= tr_icon('check-circle', 'tr-icon') ?>
      <span>Verify &amp; Claim Points</span>
    </button>
    <a href="<?= e(tr_url('customer/scan')) ?>" class="btn btn-tr-outline w-100">
      <?= tr_icon('camera', 'tr-icon') ?>
      <span>Switch to QR Camera Scanner</span>
    </a>
  </form>
</section>

<section class="tr-card p-3" aria-labelledby="sample-codes-heading">
  <h2 id="sample-codes-heading" class="h6 fw-bold mb-2">Sample Test Codes (UI Demo)</h2>
  <p class="small text-tr-muted mb-3">Tap a sample code to auto-fill and preview its plain-language claim outcome:</p>
  <div class="d-grid gap-2">
    <button type="button" class="btn btn-tr-outline btn-sm justify-content-between" data-tr-sample-code="7K9M-4P2Q-8X3N-6V5R-2T4W">
      <code>7K9M-4P2Q-8X3N-6V5R-2T4W</code>
      <span class="tr-badge tr-badge-success">Valid Claim</span>
    </button>
    <button type="button" class="btn btn-tr-outline btn-sm justify-content-between" data-tr-sample-code="9A2B-3C4D-5E6F-7G8H-9J2K">
      <code>9A2B-3C4D-5E6F-7G8H-9J2K</code>
      <span class="tr-badge tr-badge-warning">Redeemed (Own)</span>
    </button>
    <button type="button" class="btn btn-tr-outline btn-sm justify-content-between" data-tr-sample-code="4M5N-6P7Q-8R9S-2T3U-4V5W">
      <code>4M5N-6P7Q-8R9S-2T3U-4V5W</code>
      <span class="tr-badge tr-badge-neutral">Redeemed (Other)</span>
    </button>
    <button type="button" class="btn btn-tr-outline btn-sm justify-content-between" data-tr-sample-code="3X4Y-5Z6A-7B8C-9D2E-3F4G">
      <code>3X4Y-5Z6A-7B8C-9D2E-3F4G</code>
      <span class="tr-badge tr-badge-danger">Blocked / Recalled</span>
    </button>
    <button type="button" class="btn btn-tr-outline btn-sm justify-content-between" data-tr-sample-code="8H9J-2K3L-4M5N-6P7Q-8R9S">
      <code>8H9J-2K3L-4M5N-6P7Q-8R9S</code>
      <span class="tr-badge tr-badge-warning">Too Many Attempts</span>
    </button>
  </div>
</section>
