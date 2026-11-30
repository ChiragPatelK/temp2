<?php
$selected = $preview['reward'];
$available = (int)$preview['available_points'];
$unitCost = (int)$selected['points_cost'];
$stock = (int)$selected['stock_quantity'];
$nextReward = $preview['next_reward'];
?>

<section class="mb-3">
  <a href="<?= e(tr_url('customer/rewards')) ?>" class="small fw-semibold text-tr-primary text-decoration-none">&larr; Back to Rewards Catalogue</a>
  <h1 class="h4 fw-bold mt-2 mb-1">Reward Redemption Preview</h1>
  <p class="small text-tr-muted mb-0">Review your resulting points balance before confirming. Preview does not reserve stock or deduct points.</p>
</section>

<section class="tr-card p-3 p-sm-4 mb-3"
         id="tr-reward-preview-root"
         data-unit-cost="<?= e($unitCost) ?>"
         data-available-points="<?= e($available) ?>"
         data-max-stock="<?= e(max(1, $stock)) ?>"
         data-next-reward-cost="<?= e((int)($nextReward['points_cost'] ?? 0)) ?>"
         data-next-reward-name="<?= e($nextReward['name'] ?? '') ?>">

  <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
    <div>
      <span class="tr-badge tr-badge-neutral mb-1"><?= e($selected['category']) ?></span>
      <h2 class="h5 fw-bold mb-1"><?= e($selected['name']) ?></h2>
      <p class="small text-tr-muted mb-0"><?= e($selected['description'] ?? '') ?></p>
    </div>
  </div>

  <form method="post" action="index.php?page=customer/rewards/redeem">
    <?= tr_csrf_field() ?>
    <input type="hidden" name="reward_id" value="<?= e($selected['id']) ?>">
    <div class="row g-3 mb-3">
      <div class="col-6">
        <label for="preview-quantity" class="form-label small fw-semibold">Quantity</label>
        <input type="number" class="form-control" id="preview-quantity" name="quantity" min="1" max="<?= e(max(1, $stock)) ?>" value="<?= e($preview['quantity'] ?? 1) ?>" required>
      </div>
      <div class="col-6">
        <label class="form-label small fw-semibold">Available Stock</label>
        <div class="form-control d-flex align-items-center bg-light"><?= e($stock) ?> units</div>
      </div>
    </div>

    <div class="mb-3">
      <label for="redeem-delivery-notes" class="form-label small fw-semibold">Delivery or Voucher Notes <span class="text-tr-muted fw-normal">(Optional)</span></label>
      <input type="text" class="form-control" id="redeem-delivery-notes" name="delivery_notes" maxlength="200" placeholder="e.g., Leave parcel at reception">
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
        <span class="fw-semibold" id="preview-total-cost"><?= e(number_format($unitCost)) ?> pts</span>
      </div>
      <div class="d-flex justify-content-between border-top pt-2 mt-2 mb-2">
        <span class="fw-bold small">Resulting Points Balance</span>
        <span class="fw-bold text-tr-primary" id="preview-resulting-balance"><?= e(number_format($available - $unitCost)) ?> pts</span>
      </div>
      <div class="small text-tr-muted border-top pt-2">
        <strong>Next Eligible Reward Gap:</strong> <span id="preview-next-reward-gap">Calculating...</span>
      </div>
    </div>

    <div id="preview-insufficient-warning" class="alert border-0 p-3 small mb-3 d-none" style="background-color: var(--tr-danger-soft); color: var(--tr-danger); border-radius: 12px;" role="alert">
      Insufficient available points for this quantity. Reduce quantity or claim more product codes.
    </div>

    <?php if (empty($preview['tier_eligible'])): ?>
    <div class="alert border-0 p-3 small mb-3" style="background-color: var(--tr-danger-soft); color: var(--tr-danger); border-radius: 12px;" role="alert">
      <?= e($preview['tier_message'] ?? 'Your current membership tier is below the minimum tier required for this reward.') ?>
    </div>
    <?php endif; ?>

    <p class="small text-tr-muted mb-3">
      <?= tr_icon('shield', 'tr-icon text-tr-primary') ?>
      Stock, tier eligibility, and balance are re-checked inside a database lock when you confirm.
    </p>

    <button type="submit" id="btn-confirm-redeem" class="btn btn-tr-primary w-100" <?= ($stock <= 0 || empty($preview['tier_eligible'])) ? 'disabled' : '' ?>>Confirm Redemption Request</button>
  </form>
</section>
