<?php
$res = $claimResult ?? ['state' => 'invalid', 'display_code' => ''];
$state = $res['state'] ?? 'invalid';
$submittedCode = $res['display_code'] ?? '';
?>

<?php if ($state === 'success'): ?>
<section class="tr-card p-4 mb-3" role="status">
  <div class="text-center mb-3">
    <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2" style="width: 56px; height: 56px; background-color: var(--tr-soft-green); color: var(--tr-primary);">
      <?= tr_icon('check-circle', 'tr-icon-xl') ?>
    </div>
    <h1 class="h4 fw-bold mb-1">Valid Factory-Issued Code Claimed</h1>
    <p class="small text-tr-muted mb-0">Points have been added to your wallet.</p>
  </div>

  <div class="tr-card-soft p-3 mb-3">
    <div class="small text-tr-muted">Product Verified</div>
    <div class="fw-bold"><?= e($res['product_name'] ?? 'Product') ?></div>
    <div class="small text-tr-muted">SKU: <?= e($res['sku'] ?? '') ?> &middot; Batch: <?= e($res['batch_code'] ?? '') ?></div>
  </div>

  <div class="border rounded-3 p-3 mb-3" style="border-color: var(--tr-border) !important;">
    <div class="d-flex justify-content-between small mb-2">
      <span class="text-tr-muted">Base Product Points</span>
      <span class="fw-semibold">+<?= e(number_format((int)($res['base_points'] ?? 0))) ?> pts</span>
    </div>
    <?php if ((int)($res['bonus_points'] ?? 0) > 0): ?>
    <div class="d-flex justify-content-between small mb-2">
      <span class="text-tr-muted">Campaign Bonus (<?= e($res['campaign_name'] ?? 'Active Campaign') ?>)</span>
      <span class="fw-semibold text-tr-primary">+<?= e(number_format((int)$res['bonus_points'])) ?> pts</span>
    </div>
    <?php endif; ?>
    <?php if ((int)($res['challenge_bonus'] ?? 0) > 0): ?>
    <div class="d-flex justify-content-between small mb-2">
      <span class="text-tr-muted">Challenge Bonus (<?= e(implode(', ', $res['completed_challenges'] ?? [])) ?>)</span>
      <span class="fw-semibold text-tr-primary">+<?= e(number_format((int)$res['challenge_bonus'])) ?> pts</span>
    </div>
    <?php endif; ?>
    <div class="d-flex justify-content-between border-top pt-2 fw-bold">
      <span>Updated Balance<?= !empty($res['tier_name']) ? ' (' . e($res['tier_name']) . ' Tier)' : '' ?></span>
      <span class="text-tr-primary"><?= e(number_format((int)($res['updated_balance'] ?? 0))) ?> pts</span>
    </div>
    <?php if (!empty($res['newly_awarded_badges'])): ?>
    <div class="small text-tr-primary border-top pt-2 mt-2 fw-semibold">
      Badge Unlocked: <?= e(implode(', ', $res['newly_awarded_badges'])) ?>
    </div>
    <?php endif; ?>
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

<?php elseif ($state === 'verified_unclaimed'): ?>
<section class="tr-card p-4 mb-3" role="status">
  <div class="text-center mb-3">
    <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2" style="width: 56px; height: 56px; background-color: var(--tr-soft-green); color: var(--tr-primary);">
      <?= tr_icon('shield', 'tr-icon-xl') ?>
    </div>
    <h1 class="h4 fw-bold mb-1">Valid Factory-Issued Code (Unclaimed)</h1>
    <p class="small text-tr-muted mb-0">No points were awarded because you chose read-only authenticity verification.</p>
  </div>

  <div class="tr-card-soft p-3 mb-3">
    <div class="small text-tr-muted">Product &amp; Batch Status</div>
    <div class="fw-bold"><?= e($res['product_name'] ?? 'Product') ?></div>
    <div class="small text-tr-muted">SKU: <?= e($res['sku'] ?? '') ?> &middot; Batch: <?= e($res['batch_code'] ?? '') ?> (<?= e(ucfirst((string)($res['batch_status'] ?? 'active'))) ?>)</div>
    <div class="small text-tr-primary fw-semibold mt-1">Eligible for +<?= e(number_format((int)($res['base_points'] ?? 0))) ?> base points when claimed</div>
  </div>

  <div class="alert border-0 p-3 small mb-3" style="background-color: #F6F7F4; border: 1px solid var(--tr-border) !important; border-radius: 12px;">
    <div class="fw-semibold mb-1 d-flex align-items-center gap-1">
      <?= tr_icon('shield', 'tr-icon text-tr-primary') ?>
      <span>Verification Scope Notice</span>
    </div>
    <p class="mb-0 text-tr-muted">This check confirms the code exists in TrueReward's factory-issued records and is currently unclaimed under an active product and batch. It does not prove retail purchase, physical packaging integrity, or that a physical product has not been copied or tampered with.</p>
  </div>

  <div class="d-grid gap-2">
    <form method="post" action="index.php?page=customer/claims" class="m-0">
      <?= tr_csrf_field() ?>
      <input type="hidden" name="channel" value="manual_entry">
      <input type="hidden" name="code" value="<?= e($res['display_code'] ?? '') ?>">
      <button type="submit" class="btn btn-tr-primary w-100">Claim Points for This Code Now</button>
    </form>
    <a href="<?= e(tr_url('customer/claim-manual')) ?>" class="btn btn-tr-outline">Check Another Code</a>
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
    Each packaging code can only be claimed once. Your account already claimed this code<?= !empty($res['claimed_at']) ? ' on <strong>' . e($res['claimed_at']) . '</strong>' : '' ?>.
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

<?php elseif ($state === 'blocked' || $state === 'inactive'): ?>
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
