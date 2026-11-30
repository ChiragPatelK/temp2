<section class="mb-3">
  <h1 class="h4 fw-bold mb-1">Smart Bonus Campaigns</h1>
  <p class="small text-tr-muted mb-0">Earn extra points on eligible products during promotional windows.</p>
</section>

<section class="tr-card-soft p-3 mb-3 small">
  <div class="fw-bold text-tr-primary mb-1 d-flex align-items-center gap-1">
    <?= tr_icon('megaphone', 'tr-icon') ?>
    <span><?= !empty($stackingEnabled) ? 'Campaign Stacking Enabled' : 'Single-Campaign Policy' ?></span>
  </div>
  <p class="mb-0 text-tr-muted">
    <?= !empty($stackingEnabled)
      ? 'All eligible active campaigns matching your claimed product are stacked together.'
      : 'By default, at most one eligible campaign applies per product code claim (selected by highest campaign priority).' ?>
  </p>
</section>

<?php $campaignsList = $liveCampaigns ?? []; ?>
<?php if (empty($campaignsList)): ?>
  <section class="tr-card p-4 text-center small text-tr-muted">No active bonus campaigns are running right now.</section>
<?php else: ?>
  <?php foreach ($campaignsList as $camp):
    $valLabel = $camp['campaign_type'] === 'multiplier'
      ? number_format((float)$camp['bonus_value'], 2) . 'x Base Points'
      : '+' . number_format((int)$camp['bonus_value']) . ' Bonus Pts';
    $productsLabel = !empty($camp['applies_to_all_products']) ? 'All Active Products' : ($camp['product_names'] ?: 'Selected Products');
    $capLabel = $camp['max_claims_per_user'] !== null ? ($camp['max_claims_per_user'] . ' claims/user') : 'Unlimited';
    $isRunning = strtotime((string)$camp['starts_at']) <= time();
  ?>
  <article class="tr-card p-3 mb-3">
    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
      <div>
        <h2 class="h6 fw-bold mb-1"><?= e($camp['name']) ?></h2>
        <span class="tr-badge tr-badge-warning"><?= tr_icon('star', 'tr-icon') ?><span><?= e($valLabel) ?></span></span>
      </div>
      <?= tr_status_badge($isRunning ? 'active' : 'pending') ?>
    </div>
    <?php if (!empty($camp['description'])): ?>
      <p class="small text-tr-muted mb-2"><?= e($camp['description']) ?></p>
    <?php endif; ?>
    <p class="small text-tr-muted mb-2"><strong>Eligible Products:</strong> <?= e($productsLabel) ?><?= !empty($camp['min_tier_name']) ? ' &middot; <strong>Min Tier:</strong> ' . e($camp['min_tier_name']) : '' ?></p>
    <div class="d-flex justify-content-between small text-tr-muted border-top pt-2">
      <span><?= e(substr((string)$camp['starts_at'], 0, 10)) ?> to <?= e(substr((string)$camp['ends_at'], 0, 10)) ?></span>
      <span>Cap: <?= e($capLabel) ?></span>
    </div>
  </article>
  <?php endforeach; ?>
<?php endif; ?>
