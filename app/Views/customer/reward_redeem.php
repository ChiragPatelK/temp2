<?php
$customer = $data['customer'];
$available = $customer['available_points'];
$rewardId = (int)($_GET['reward_id'] ?? 1);
$selected = $data['rewards'][0];
foreach ($data['rewards'] as $rw) {
    if ($rw['id'] === $rewardId) {
        $selected = $rw;
        break;
    }
}

$nextReward = null;
foreach ($data['rewards'] as $rw) {
    if ($rw['status'] === 'active' && $rw['stock'] > 0 && $rw['min_tier_id'] <= $customer['tier']['id'] && $rw['id'] !== $selected['id']) {
        if ($nextReward === null || $rw['cost'] < $nextReward['cost']) {
            $nextReward = $rw;
        }
    }
}
?>

<section class="mb-3">
  <a href="<?= e(tr_url('customer/rewards')) ?>" class="small fw-semibold text-tr-primary text-decoration-none">&larr; Back to Rewards Catalogue</a>
  <h1 class="h4 fw-bold mt-2 mb-1">Reward Redemption Preview</h1>
  <p class="small text-tr-muted mb-0">Review your resulting points balance before confirming. Preview does not reserve stock or deduct points.</p>
</section>

<section class="tr-card p-3 p-sm-4 mb-3"
         id="tr-reward-preview-root"
         data-unit-cost="<?= e($selected['cost']) ?>"
         data-available-points="<?= e($available) ?>"
         data-max-stock="<?= e(max(1, $selected['stock'])) ?>"
         data-next-reward-cost="<?= e($nextReward['cost'] ?? 0) ?>"
         data-next-reward-name="<?= e($nextReward['name'] ?? '') ?>">

  <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
    <div>
      <span class="tr-badge tr-badge-neutral mb-1"><?= e($selected['category']) ?></span>
      <h2 class="h5 fw-bold mb-1"><?= e($selected['name']) ?></h2>
      <p class="small text-tr-muted mb-0"><?= e($selected['description']) ?></p>
    </div>
  </div>

  <form data-tr-demo-form data-tr-success-modal="#redeemSuccessModal" data-tr-demo-message="Preview redemption confirmed (sample UI only — not persisted)." novalidate>
    <div class="row g-3 mb-3">
      <div class="col-6">
        <label for="preview-quantity" class="form-label small fw-semibold">Quantity</label>
        <input type="number" class="form-control" id="preview-quantity" min="1" max="<?= e(max(1, $selected['stock'])) ?>" value="1" required>
      </div>
      <div class="col-6">
        <label class="form-label small fw-semibold">Available Stock</label>
        <div class="form-control d-flex align-items-center bg-light"><?= e($selected['stock']) ?> units</div>
      </div>
    </div>

    <div class="mb-3">
      <label for="redeem-delivery-notes" class="form-label small fw-semibold">Delivery or Voucher Notes <span class="text-tr-muted fw-normal">(Optional)</span></label>
      <input type="text" class="form-control" id="redeem-delivery-notes" maxlength="200" placeholder="e.g., Leave parcel at reception">
    </div>

    <!-- Additional Enhancement 4: Instant Reward Preview Summary -->
    <div class="tr-card-soft p-3 mb-3" aria-live="polite">
      <div class="small fw-bold text-tr-primary mb-2">Instant Balance Preview (Informational Only)</div>
      <div class="d-flex justify-content-between small mb-1">
        <span class="text-tr-muted">Current Available Points</span>
        <span class="fw-semibold"><?= e(number_format($available)) ?> pts</span>
      </div>
      <div class="d-flex justify-content-between small mb-1">
        <span class="text-tr-muted">Selected Reward Cost</span>
        <span class="fw-semibold" id="preview-total-cost"><?= e(number_format($selected['cost'])) ?> pts</span>
      </div>
      <div class="d-flex justify-content-between border-top pt-2 mt-2 mb-2">
        <span class="fw-bold small">Resulting Points Balance</span>
        <span class="fw-bold text-tr-primary" id="preview-resulting-balance"><?= e(number_format($available - $selected['cost'])) ?> pts</span>
      </div>
      <div class="small text-tr-muted border-top pt-2">
        <strong>Next Eligible Reward Gap:</strong> <span id="preview-next-reward-gap">Calculating...</span>
      </div>
    </div>

    <div id="preview-insufficient-warning" class="alert border-0 p-3 small mb-3 d-none" style="background-color: var(--tr-danger-soft); color: var(--tr-danger); border-radius: 12px;" role="alert">
      Insufficient available points for this quantity. Reduce quantity or claim more product codes.
    </div>

    <p class="small text-tr-muted mb-3">
      <?= tr_icon('shield', 'tr-icon text-tr-primary') ?>
      Stock, tier eligibility, and balance are re-checked inside a database lock when you confirm.
    </p>

    <button type="submit" id="btn-confirm-redeem" class="btn btn-tr-primary w-100">Confirm Redemption Request</button>
  </form>
</section>

<!-- Confirmation Demo Modal -->
<div class="modal fade" id="redeemSuccessModal" tabindex="-1" aria-labelledby="redeemSuccessModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 16px;">
      <div class="modal-header border-0 pb-0">
        <h2 class="modal-title h5 fw-bold" id="redeemSuccessModalLabel">Redemption Request Preview</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body small text-tr-muted">
        In Phase 5, this action will atomically decrement stock, create a <strong>Pending</strong> redemption record (<code>TR-RED-...</code>), and append a <code>redemption_debit</code> ledger entry. No data was modified in this Phase 2 preview.
      </div>
      <div class="modal-footer border-0 pt-0">
        <a href="<?= e(tr_url('customer/redemptions')) ?>" class="btn btn-tr-primary btn-sm">View Redemption Tracking</a>
        <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
