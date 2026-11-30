<?php
$tp = $tierProgress ?? null;
$tierName = $tp ? $tp['tier_name'] : $data['customer']['tier']['name'];
$tierId = $tp ? $tp['tier_id'] : $data['customer']['tier']['id'];
$lifetime = $tp ? $tp['lifetime_points'] : $data['customer']['lifetime_points'];
$nextName = $tp ? $tp['next_tier_name'] : $data['customer']['tier']['next_name'];
$pointsToNext = $tp ? $tp['points_to_next'] : $data['customer']['tier']['points_to_next'];
$progressPct = $tp ? $tp['progress_pct'] : $data['customer']['tier']['progress_pct'];
$allTiers = $tp && !empty($tp['all_tiers']) ? $tp['all_tiers'] : [];
?>
<section class="mb-3">
  <h1 class="h4 fw-bold mb-1">Membership Levels</h1>
  <p class="small text-tr-muted mb-0">Progress is calculated from net lifetime earned points and never reduced by redeeming rewards.</p>
</section>

<section class="tr-card p-3 p-sm-4 mb-3">
  <div class="d-flex justify-content-between align-items-center mb-2">
    <div>
      <div class="small text-tr-muted">Current Membership Tier</div>
      <div class="h4 fw-bold text-tr-primary mb-0"><?= e($tierName) ?></div>
    </div>
    <span class="tr-badge tr-badge-warning"><?= tr_icon('award', 'tr-icon') ?><span><?= e(number_format($lifetime)) ?> lifetime pts</span></span>
  </div>
  <div class="tr-progress my-2" role="progressbar" aria-valuenow="<?= e($progressPct) ?>" aria-valuemin="0" aria-valuemax="100">
    <div class="tr-progress-bar" style="width: <?= e($progressPct) ?>%;"></div>
  </div>
  <?php if ($nextName !== null): ?>
    <p class="small text-tr-muted mb-0">Earn <strong><?= e(number_format($pointsToNext)) ?></strong> more net lifetime points to reach <strong><?= e($nextName) ?></strong>.</p>
  <?php else: ?>
    <p class="small text-tr-primary fw-semibold mb-0">You have reached the highest membership tier.</p>
  <?php endif; ?>
</section>

<?php foreach ($allTiers as $t):
  $isCurrent = (int)$t['id'] === (int)$tierId;
?>
<article class="tr-card p-3 mb-2 <?= $isCurrent ? 'border-2' : '' ?>" <?= $isCurrent ? 'style="border-color: var(--tr-primary) !important;"' : '' ?>>
  <div class="d-flex justify-content-between align-items-center mb-1">
    <div class="fw-bold">
      <?= e($t['name']) ?>
      <?php if ($isCurrent): ?>
        <span class="tr-badge tr-badge-success ms-1"><?= tr_icon('check', 'tr-icon') ?><span>Current</span></span>
      <?php endif; ?>
    </div>
    <span class="small fw-semibold text-tr-primary"><?= e(number_format((int)$t['min_lifetime_points'])) ?>+ pts &middot; <?= e(number_format((float)$t['points_multiplier'], 2)) ?>x configured</span>
  </div>
  <p class="small text-tr-muted mb-0"><?= e($t['perks_summary'] ?? '') ?></p>
</article>
<?php endforeach; ?>
