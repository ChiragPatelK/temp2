<?php
$customer = $data['customer'];
$tier = $customer['tier'];
$available = (int)$customer['available_points'];

$sourceRewards = isset($liveRewards) ? array_map(static function ($r) {
    return [
        'id'          => (int)$r['id'],
        'name'        => $r['name'],
        'cost'        => (int)$r['points_cost'],
        'stock'       => (int)$r['stock_quantity'],
        'min_tier_id' => (int)($r['effective_min_tier_id'] ?? $r['min_tier_id'] ?? 1),
        'status'      => !empty($r['is_active']) ? 'active' : 'inactive',
    ];
}, $liveRewards) : $data['rewards'];

// Eligible rewards: active, in stock, and tier-eligible
$eligibleRewards = array_values(array_filter($sourceRewards, static function ($r) use ($tier) {
    return $r['status'] === 'active'
        && $r['stock'] > 0
        && $r['min_tier_id'] <= $tier['id'];
}));

$affordableRewards = array_values(array_filter($eligibleRewards, static fn($r) => $r['cost'] <= $available));
usort($affordableRewards, static function ($a, $b) use ($available) {
    $diffA = $available - $a['cost'];
    $diffB = $available - $b['cost'];
    if ($diffA !== $diffB) return $diffA <=> $diffB;
    if ($a['cost'] !== $b['cost']) return $b['cost'] <=> $a['cost'];
    return $a['id'] <=> $b['id'];
});

$upcomingRewards = array_values(array_filter($eligibleRewards, static fn($r) => $r['cost'] > $available));
usort($upcomingRewards, static function ($a, $b) use ($available) {
    $gapA = $a['cost'] - $available;
    $gapB = $b['cost'] - $available;
    if ($gapA !== $gapB) return $gapA <=> $gapB;
    if ($a['cost'] !== $b['cost']) return $a['cost'] <=> $b['cost'];
    return $a['id'] <=> $b['id'];
});

$hasAffordable = count($affordableRewards) > 0;
$closestRewards = $hasAffordable
    ? array_slice($affordableRewards, 0, 2)
    : array_slice($upcomingRewards, 0, 2);
?>

<section class="mb-3">
  <p class="small text-tr-muted mb-1">Welcome back,</p>
  <h1 class="h4 fw-bold mb-0"><?= e($customer['full_name']) ?></h1>
</section>

<!-- Wallet Balance & Scan CTA Card -->
<section class="tr-card p-3 p-sm-4 mb-3" aria-label="Points wallet summary">
  <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
    <div>
      <span class="small text-tr-muted fw-medium">Available Balance</span>
      <div class="display-6 fw-bold text-tr-primary lh-sm"><?= e(number_format($available)) ?> <span class="fs-6 fw-semibold">pts</span></div>
      <div class="small text-tr-muted mt-1">Lifetime earned: <?= e(number_format($customer['lifetime_points'])) ?> pts</div>
    </div>
    <a href="<?= e(tr_url('customer/tiers')) ?>" class="tr-badge tr-badge-warning text-decoration-none">
      <?= tr_icon('award', 'tr-icon') ?>
      <span><?= e($tier['name']) ?> Tier</span>
    </a>
  </div>

  <div class="mb-3">
    <div class="d-flex justify-content-between small mb-1">
      <span class="text-tr-muted">Progress to <?= e($tier['next_name']) ?></span>
      <span class="fw-semibold"><?= e(number_format($tier['points_to_next'])) ?> pts left</span>
    </div>
    <div class="tr-progress" role="progressbar" aria-valuenow="<?= e($tier['progress_pct']) ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Membership progress to Gold">
      <div class="tr-progress-bar" style="width: <?= e($tier['progress_pct']) ?>%;"></div>
    </div>
  </div>

  <div class="d-grid gap-2">
    <a href="<?= e(tr_url('customer/scan')) ?>" class="btn btn-tr-primary">
      <?= tr_icon('qr', 'tr-icon') ?>
      <span>Scan or Enter Product Code</span>
    </a>
    <div class="row g-2">
      <div class="col-6">
        <a href="<?= e(tr_url('customer/wallet')) ?>" class="btn btn-tr-outline w-100 btn-sm">
          <?= tr_icon('wallet', 'tr-icon') ?>
          <span>Wallet History</span>
        </a>
      </div>
      <div class="col-6">
        <a href="<?= e(tr_url('customer/rewards')) ?>" class="btn btn-tr-outline w-100 btn-sm">
          <?= tr_icon('gift', 'tr-icon') ?>
          <span>Browse Rewards</span>
        </a>
      </div>
    </div>
  </div>
</section>

<!-- Additional Enhancement 2: Points-to-Reward Gap Indicator -->
<section class="tr-card p-3 mb-3" aria-labelledby="gap-heading">
  <div class="d-flex justify-content-between align-items-center mb-2">
    <h2 id="gap-heading" class="h6 fw-bold mb-0">Closest Eligible Rewards</h2>
    <a href="<?= e(tr_url('customer/rewards')) ?>" class="small fw-semibold text-tr-primary text-decoration-none">See all</a>
  </div>
  <p class="small text-tr-muted mb-3">
    <?= $hasAffordable
      ? 'Rewards you can redeem right now with your current balance and tier:'
      : 'Based on your current available balance and tier eligibility.' ?>
  </p>

  <?php if (empty($closestRewards)): ?>
    <div class="small text-tr-muted py-2">No active in-stock rewards match your tier right now.</div>
  <?php else: ?>
    <?php foreach ($closestRewards as $rw):
      $isAffordable = $rw['cost'] <= $available;
      $gap = max(0, $rw['cost'] - $available);
      $pct = $isAffordable ? 100 : (int)floor(($available / $rw['cost']) * 100);
    ?>
    <div class="border rounded-3 p-3 mb-2" style="border-color: var(--tr-border) !important;">
      <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
        <div>
          <div class="fw-semibold small"><?= e($rw['name']) ?></div>
          <div class="small text-tr-muted"><?= e(number_format($rw['cost'])) ?> pts required &middot; <?= e($rw['stock']) ?> in stock</div>
        </div>
        <?php if ($isAffordable): ?>
          <span class="tr-badge tr-badge-success"><?= tr_icon('check-circle', 'tr-icon') ?><span>Available to redeem</span></span>
        <?php else: ?>
          <span class="tr-badge tr-badge-warning"><?= tr_icon('clock', 'tr-icon') ?><span><?= e(number_format($gap)) ?> more points</span></span>
        <?php endif; ?>
      </div>
      <div class="tr-progress mt-2" role="progressbar" aria-valuenow="<?= e($pct) ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Progress toward <?= e($rw['name']) ?>">
        <div class="tr-progress-bar <?= $isAffordable ? '' : 'tr-progress-bar-amber' ?>" style="width: <?= e($pct) ?>%;"></div>
      </div>
      <?php if ($isAffordable): ?>
      <div class="mt-2 text-end">
        <a href="<?= e(tr_url('customer/reward-redeem', ['reward_id' => $rw['id']])) ?>" class="small fw-semibold text-tr-primary text-decoration-none">Preview &amp; Redeem &rarr;</a>
      </div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php if ($hasAffordable && !empty($upcomingRewards)):
      $nextUp = $upcomingRewards[0];
    ?>
      <div class="small text-tr-muted mt-2">
        Next goal: <strong><?= e($nextUp['name']) ?></strong> (<?= e(number_format($nextUp['cost'] - $available)) ?> more points).
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>

<!-- Additional Enhancement 3: Optional Expiry Nudge Policy Preview (Disabled by Default) -->
<section class="tr-card p-3 mb-3" aria-labelledby="expiry-heading">
  <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
    <h2 id="expiry-heading" class="h6 fw-bold mb-0">Points Expiry Policy</h2>
    <div class="form-check form-switch m-0">
      <input class="form-check-input" type="checkbox" role="switch" id="toggle-expiry-preview" aria-label="Preview optional points expiry nudge">
      <label class="form-check-label small text-tr-muted" for="toggle-expiry-preview">Preview Nudge</label>
    </div>
  </div>

  <div id="expiry-disabled-state" class="tr-card-soft p-3 small">
    <div class="fw-semibold text-tr-primary mb-1 d-flex align-items-center gap-1">
      <?= tr_icon('check-circle', 'tr-icon') ?>
      <span>No Points Expiry Active (Default Policy)</span>
    </div>
    <p class="mb-0 text-tr-muted">Your points do not expire under the default configuration (<code>POINTS_EXPIRY_DAYS=0</code>). Toggle preview above to inspect the optional nudge UI.</p>
  </div>

  <div id="expiry-active-nudge" class="tr-card-amber p-3 small d-none" role="status">
    <div class="fw-bold mb-1 d-flex align-items-center gap-1">
      <?= tr_icon('alert', 'tr-icon') ?>
      <span>120 pts expiring within 18 days (Policy Preview)</span>
    </div>
    <p class="mb-2 text-tr-muted">Highest-cost eligible reward you can afford right now (never auto-redeemed):</p>
    <div class="d-flex justify-content-between align-items-center bg-white rounded-3 p-2 border" style="border-color: var(--tr-border) !important;">
      <div>
        <div class="fw-semibold">Eco-Friendly Microfiber Cleaning Kit</div>
        <div class="text-tr-muted">400 pts &middot; 4 left in stock</div>
      </div>
      <a href="<?= e(tr_url('customer/reward-redeem', ['reward_id' => 4])) ?>" class="btn btn-tr-primary btn-sm">Preview</a>
    </div>
  </div>
</section>

<!-- Active Challenge & Campaign Quick Links -->
<section class="tr-card p-3 mb-3" aria-labelledby="explore-heading">
  <h2 id="explore-heading" class="h6 fw-bold mb-3">Challenges &amp; Campaigns</h2>
  <div class="d-grid gap-2">
    <a href="<?= e(tr_url('customer/campaigns')) ?>" class="btn btn-tr-outline justify-content-between">
      <span class="d-inline-flex align-items-center gap-2"><?= tr_icon('megaphone', 'tr-icon text-tr-primary') ?> 2 Active Bonus Campaigns</span>
      <?= tr_icon('arrow-right', 'tr-icon') ?>
    </a>
    <a href="<?= e(tr_url('customer/badges-challenges')) ?>" class="btn btn-tr-outline justify-content-between">
      <span class="d-inline-flex align-items-center gap-2"><?= tr_icon('award', 'tr-icon text-tr-primary') ?> Monthly Challenge: 2/3 Beverage Claims</span>
      <?= tr_icon('arrow-right', 'tr-icon') ?>
    </a>
    <a href="<?= e(tr_url('customer/feedback')) ?>" class="btn btn-tr-outline justify-content-between">
      <span class="d-inline-flex align-items-center gap-2"><?= tr_icon('chat', 'tr-icon text-tr-primary') ?> Rate Your Claimed Products</span>
      <?= tr_icon('arrow-right', 'tr-icon') ?>
    </a>
  </div>
</section>

<!-- Recent Wallet Activity -->
<section class="tr-card p-3" aria-labelledby="recent-heading">
  <div class="d-flex justify-content-between align-items-center mb-2">
    <h2 id="recent-heading" class="h6 fw-bold mb-0">Recent Activity</h2>
    <a href="<?= e(tr_url('customer/wallet')) ?>" class="small fw-semibold text-tr-primary text-decoration-none">Full ledger</a>
  </div>
  <?php
  $typeLabels = [
      'claim_credit'      => 'Product Claim',
      'campaign_bonus'    => 'Campaign Bonus',
      'redemption_debit'  => 'Reward Redemption',
      'redemption_refund' => 'Redemption Refund',
      'claim_reversal'    => 'Claim Reversal',
      'admin_adjustment'  => 'Admin Adjustment',
  ];
  $activityRows = isset($recentLedger) ? $recentLedger : array_slice($data['ledger'], 0, 3);
  ?>
  <?php if (empty($activityRows)): ?>
    <div class="small text-tr-muted py-2">No points activity yet. Scan or enter a product code to earn points.</div>
  <?php else: ?>
    <div class="list-group list-group-flush">
      <?php foreach ($activityRows as $entry):
        $delta = (int)($entry['points_delta'] ?? $entry['delta'] ?? 0);
        $label = isset($entry['entry_type']) ? ($typeLabels[$entry['entry_type']] ?? ucfirst(str_replace('_', ' ', $entry['entry_type']))) : ($entry['label'] ?? 'Activity');
      ?>
      <div class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center gap-2">
        <div class="min-w-0">
          <div class="small fw-semibold text-truncate"><?= e($label) ?></div>
          <div class="small text-tr-muted text-truncate"><?= e($entry['description'] ?? '') ?></div>
        </div>
        <div class="fw-bold small text-nowrap <?= $delta > 0 ? 'text-tr-primary' : 'text-tr-danger' ?>">
          <?= $delta > 0 ? '+' : '' ?><?= e($delta) ?> pts
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
