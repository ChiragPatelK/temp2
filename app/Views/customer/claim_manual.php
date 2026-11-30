<section class="mb-3">
  <h1 class="h4 fw-bold mb-1">Enter Product Code</h1>
  <p class="small text-tr-muted mb-0">Type the 20-character scratch-off code printed inside your product box.</p>
</section>

<section class="tr-card p-3 p-sm-4 mb-3">
  <form id="manual-claim-form" method="post" action="index.php?page=customer/claims" novalidate>
    <?= tr_csrf_field() ?>
    <input type="hidden" name="channel" value="manual_entry">
    <div class="mb-3">
      <label for="manual-product-code" class="form-label fw-semibold small">20-Character Verification Code</label>
      <input type="text"
             id="manual-product-code"
             name="code"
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
    <button type="submit" formaction="index.php?page=customer/verify" class="btn btn-tr-outline w-100 mb-2">
      <?= tr_icon('shield', 'tr-icon') ?>
      <span>Verify Authenticity Only (Do Not Claim)</span>
    </button>
    <a href="<?= e(tr_url('customer/scan')) ?>" class="btn btn-tr-outline w-100">
      <?= tr_icon('camera', 'tr-icon') ?>
      <span>Switch to QR Camera Scanner</span>
    </a>
  </form>
</section>

<section class="tr-card p-3" aria-labelledby="manual-tips-heading">
  <h2 id="manual-tips-heading" class="h6 fw-bold mb-2">Code Entry Guidelines</h2>
  <p class="small text-tr-muted mb-0">Hyphens are added automatically as you type. Each code is verified server-side against active products and production batches, and points are credited immediately to your wallet.</p>
</section>
