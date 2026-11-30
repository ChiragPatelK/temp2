<?php
$state = $_GET['state'] ?? 'success';
$submittedCode = $_GET['code'] ?? '7K9M-4P2Q-8X3N-6V5R-2T4W';
$validStates = ['success', 'invalid', 'redeemed_self', 'redeemed_other', 'blocked', 'rate_limited'];
if (!in_array($state, $validStates, true)) {
    $state = 'invalid';
}
?>

<section class="mb-3">
  <div class="d-flex flex-wrap gap-2 mb-3" role="navigation" aria-label="Preview different claim result states">
    <?php
    $stateTabs = [
        'success'        => 'Success',
        'invalid'        => 'Invalid',
        'redeemed_self'  => 'Redeemed (Own)',
        'redeemed_other' => 'Redeemed (Other)',
        'blocked'        => 'Inactive / Blocked',
        'rate_limited'   => 'Too Many Attempts',
    ];
    foreach ($stateTabs as $k => $lbl):
    ?>
      <a href="<?= e(tr_url('customer/claim-result', ['state' => $k])) ?>"
         class="btn btn-sm <?= $state === $k ? 'btn-tr-primary' : 'btn-tr-outline' ?>">
        <?= e($lbl) ?>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<?php if ($state === 'success'): ?>
<section class="tr-card p-4 mb-3" role="status">
  <div class="text-center mb-3">
    <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2" style="width: 56px; height: 56px; background-color: var(--tr-soft-green); color: var(--tr-primary);">
      <?= tr_icon('check-circle', 'tr-icon-xl') ?>
    </div>
    <h1 class="h4 fw-bold mb-1">Valid Factory-Issued Code Claimed</h1>
    <p class="small text-tr-muted mb-0">Points have been added to your preview wallet.</p>
  </div>

  <div class="tr-card-soft p-3 mb-3">
    <div class="small text-tr-muted">Product Verified</div>
    <div class="fw-bold">PureRoast Heritage Coffee 250g</div>
    <div class="small text-tr-muted">SKU: TR-BEV-001 &middot; Batch: BATCH-2026-11-COF01</div>
  </div>

  <div class="border rounded-3 p-3 mb-3" style="border-color: var(--tr-border) !important;">
    <div class="d-flex justify-content-between small mb-2">
      <span class="text-tr-muted">Base Product Points</span>
      <span class="fw-semibold">+100 pts</span>
    </div>
    <div class="d-flex justify-content-between small mb-2">
      <span class="text-tr-muted">Campaign Bonus (Winter Warmth 2x)</span>
      <span class="fw-semibold text-tr-primary">+100 pts</span>
    </div>
    <div class="d-flex justify-content-between border-top pt-2 fw-bold">
      <span>Updated Balance (Sample)</span>
      <span class="text-tr-primary">620 pts</span>
    </div>
  </div>

  <!-- Explicit Authenticity-Verification Limitation Notice -->
  <div class="alert border-0 p-3 small mb-3" style="background-color: #F6F7F4; border: 1px solid var(--tr-border) !important; border-radius: 12px;">
    <div class="fw-semibold mb-1 d-flex align-items-center gap-1">
      <?= tr_icon('shield', 'tr-icon text-tr-primary') ?>
      <span>Verification Scope Notice</span>
    </div>
    <p class="mb-0 text-tr-muted">This confirmation verifies possession of a valid factory-issued packaging code and its active product/batch status. It does not independently certify retail transactions or guarantee purchase from an authorised retailer.</p>
  </div>

  <div class="d-grid gap-2">
    <a href="<?= e(tr_url('customer/feedback')) ?>" class="btn btn-tr-primary">Leave Optional Product Feedback</a>
    <a href="<?= e(tr_url('customer/dashboard')) ?>" class="btn btn-tr-outline">Return to Home Dashboard</a>
  </div>
</section>

<?php elseif ($state === 'invalid'): ?>
<section class="tr-card p-4 mb-3" role="alert">
  <div class="text-center mb-3">
    <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2" style="width: 56px; height: 56px; background-color: var(--tr-danger-soft); color: var(--tr-danger);">
      <?= tr_icon('x-circle', 'tr-icon-xl') ?>
    </div>
    <h1 class="h4 fw-bold mb-1">Code Not Found</h1>
    <span class="tr-badge tr-badge-danger mb-2"><?= tr_icon('alert', 'tr-icon') ?><span>Not Recognized</span></span>
  </div>
  <p class="small text-tr-muted text-center mb-3">
    We could not match the code you entered (<code><?= e($submittedCode) ?></code>). Please double-check the scratch-off panel for similar characters (such as <code>8</code> and <code>B</code>, or <code>2</code> and <code>Z</code>) and try again.
  </p>
  <div class="d-grid gap-2">
    <a href="<?= e(tr_url('customer/claim-manual')) ?>" class="btn btn-tr-primary">Re-enter Code</a>
    <a href="<?= e(tr_url('customer/scan')) ?>" class="btn btn-tr-outline">Scan QR Instead</a>
  </div>
</section>

<?php elseif ($state === 'redeemed_self'): ?>
<section class="tr-card p-4 mb-3" role="status">
  <div class="text-center mb-3">
    <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2" style="width: 56px; height: 56px; background-color: var(--tr-accent-soft); color: #7A4F04;">
      <?= tr_icon('clock', 'tr-icon-xl') ?>
    </div>
    <h1 class="h4 fw-bold mb-1">Already Redeemed by You</h1>
    <span class="tr-badge tr-badge-warning mb-2"><?= tr_icon('check', 'tr-icon') ?><span>Previously Claimed</span></span>
  </div>
  <p class="small text-tr-muted text-center mb-3">
    Each packaging code can only be claimed once. Your account already claimed this code on <strong>November 18, 2026</strong>.
  </p>
  <div class="d-grid gap-2">
    <a href="<?= e(tr_url('customer/wallet')) ?>" class="btn btn-tr-primary">View Points Wallet</a>
    <a href="<?= e(tr_url('customer/scan')) ?>" class="btn btn-tr-outline">Scan Another Product</a>
  </div>
</section>

<?php elseif ($state === 'redeemed_other'): ?>
<section class="tr-card p-4 mb-3" role="alert">
  <div class="text-center mb-3">
    <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2" style="width: 56px; height: 56px; background-color: #ECEFEA; color: #36453F;">
      <?= tr_icon('lock', 'tr-icon-xl') ?>
    </div>
    <h1 class="h4 fw-bold mb-1">Code Already Redeemed</h1>
    <span class="tr-badge tr-badge-neutral mb-2"><?= tr_icon('lock', 'tr-icon') ?><span>Single-Use Limit Reached</span></span>
  </div>
  <p class="small text-tr-muted text-center mb-3">
    This code has already been redeemed and cannot be claimed again. For customer privacy, no account details or claim history are displayed. If the scratch-off layer appeared tampered with before opening, please contact customer support.
  </p>
  <div class="d-grid gap-2">
    <a href="<?= e(tr_url('customer/scan')) ?>" class="btn btn-tr-primary">Try Another Code</a>
    <a href="<?= e(tr_url('customer/dashboard')) ?>" class="btn btn-tr-outline">Back to Home</a>
  </div>
</section>

<?php elseif ($state === 'blocked'): ?>
<section class="tr-card p-4 mb-3" role="alert">
  <div class="text-center mb-3">
    <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2" style="width: 56px; height: 56px; background-color: var(--tr-danger-soft); color: var(--tr-danger);">
      <?= tr_icon('alert', 'tr-icon-xl') ?>
    </div>
    <h1 class="h4 fw-bold mb-1">Code Inactive or Blocked</h1>
    <span class="tr-badge tr-badge-danger mb-2"><?= tr_icon('alert', 'tr-icon') ?><span>Unavailable for Points</span></span>
  </div>
  <p class="small text-tr-muted text-center mb-3">
    This code or its production batch is currently inactive, blocked, or under a factory recall notice and cannot award loyalty points. Please check official product guidance or contact support with your packaging batch label.
  </p>
  <div class="d-grid gap-2">
    <a href="<?= e(tr_url('customer/dashboard')) ?>" class="btn btn-tr-primary">Return to Home</a>
  </div>
</section>

<?php else: ?>
<section class="tr-card p-4 mb-3" role="alert">
  <div class="text-center mb-3">
    <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2" style="width: 56px; height: 56px; background-color: var(--tr-accent-soft); color: #7A4F04;">
      <?= tr_icon('clock', 'tr-icon-xl') ?>
    </div>
    <h1 class="h4 fw-bold mb-1">Too Many Verification Attempts</h1>
    <span class="tr-badge tr-badge-warning mb-2"><?= tr_icon('clock', 'tr-icon') ?><span>Temporary Cooldown</span></span>
  </div>
  <p class="small text-tr-muted text-center mb-3">
    You have made several quick verification attempts in a short period. Please wait a few minutes before submitting another code.
  </p>
  <div class="d-grid gap-2">
    <a href="<?= e(tr_url('customer/dashboard')) ?>" class="btn btn-tr-primary">Return to Home</a>
  </div>
</section>
<?php endif; ?>
