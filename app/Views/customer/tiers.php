<?php
$customer = $data['customer'];
$tier = $customer['tier'];
?>
<section class="mb-3">
  <h1 class="h4 fw-bold mb-1">Membership Levels</h1>
  <p class="small text-tr-muted mb-0">Progress is calculated from net lifetime earned points and never reduced by redeeming rewards.</p>
</section>

<section class="tr-card p-3 p-sm-4 mb-3">
  <div class="d-flex justify-content-between align-items-center mb-2">
    <div>
      <div class="small text-tr-muted">Current Membership Tier</div>
      <div class="h4 fw-bold text-tr-primary mb-0"><?= e($tier['name']) ?></div>
    </div>
    <span class="tr-badge tr-badge-warning"><?= tr_icon('award', 'tr-icon') ?><span><?= e(number_format($customer['lifetime_points'])) ?> lifetime pts</span></span>
  </div>
  <div class="tr-progress my-2" role="progressbar" aria-valuenow="<?= e($tier['progress_pct']) ?>" aria-valuemin="0" aria-valuemax="100">
    <div class="tr-progress-bar" style="width: <?= e($tier['progress_pct']) ?>%;"></div>
  </div>
  <p class="small text-tr-muted mb-0">Earn <strong><?= e(number_format($tier['points_to_next'])) ?></strong> more net lifetime points to reach <strong><?= e($tier['next_name']) ?></strong>.</p>
</section>

<?php foreach ($data['tiers'] as $t):
  $isCurrent = $t['id'] === $tier['id'];
?>
<article class="tr-card p-3 mb-2 <?= $isCurrent ? 'border-2' : '' ?>" <?= $isCurrent ? 'style="border-color: var(--tr-primary) !important;"' : '' ?>>
  <div class="d-flex justify-content-between align-items-center mb-1">
    <div class="fw-bold">
      <?= e($t['name']) ?>
      <?php if ($isCurrent): ?>
        <span class="tr-badge tr-badge-success ms-1"><?= tr_icon('check', 'tr-icon') ?><span>Current</span></span>
      <?php endif; ?>
    </div>
    <span class="small fw-semibold text-tr-primary"><?= e(number_format($t['min_points'])) ?>+ pts &middot; <?= e($t['multiplier']) ?></span>
  </div>
  <p class="small text-tr-muted mb-0"><?= e($t['perks']) ?></p>
</article>
<?php endforeach; ?>
