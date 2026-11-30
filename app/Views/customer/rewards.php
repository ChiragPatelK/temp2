<?php
$customer = $data['customer'];
$available = (int)$customer['available_points'];
$tierId = (int)$customer['tier']['id'];
$rewardsList = $liveRewards ?? [];
?>

<section class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <h1 class="h4 fw-bold mb-1">Rewards Catalogue</h1>
    <p class="small text-tr-muted mb-0">Available to spend: <strong class="text-tr-primary"><?= e(number_format($available)) ?> pts</strong></p>
  </div>
  <a href="<?= e(tr_url('customer/redemptions')) ?>" class="btn btn-tr-outline btn-sm">My Redemptions</a>
</section>

<?php $recList = $recommendations ?? []; ?>
<?php if (!empty($recList)): ?>
<!-- Rule-Based Personalized Recommendations (Enhancement 7) -->
<section class="mb-3" aria-labelledby="rec-heading">
  <h2 id="rec-heading" class="h6 fw-bold mb-2">Recommended For You</h2>
  <p class="small text-tr-muted mb-2">Transparent rule-based match from your claimed product categories, current balance, and tier.</p>
  <?php foreach ($recList as $rw):
    $recCost = (int)$rw['points_cost'];
    $recStock = (int)$rw['stock_quantity'];
    $affordable = $available >= $recCost;
  ?>
  <article class="tr-card-soft p-3 mb-2">
    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
      <div>
        <span class="tr-badge tr-badge-success mb-1"><?= tr_icon('star', 'tr-icon') ?><span>Recommended</span></span>
        <h3 class="h6 fw-bold mb-0"><?= e($rw['name']) ?></h3>
        <div class="small text-tr-muted"><?= e($rw['category']) ?> &middot; <?= e($recStock) ?> in stock</div>
      </div>
      <div class="text-end fw-bold text-tr-primary text-nowrap"><?= e(number_format($recCost)) ?> pts</div>
    </div>
    <p class="small text-tr-muted mb-2"><?= e($rw['match_reason'] ?? $rw['description'] ?? '') ?></p>
    <a href="<?= e(tr_url('customer/reward-redeem', ['reward_id' => $rw['id']])) ?>" class="btn <?= $affordable ? 'btn-tr-primary' : 'btn-tr-outline' ?> btn-sm w-100">
      <?= $affordable ? 'Preview &amp; Redeem' : 'View Reward Preview' ?>
    </a>
  </article>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<!-- Full Rewards Catalogue with Search & Filter -->
<section data-tr-filter-table="#rewards-catalog-list">
  <div class="tr-card p-3 mb-3">
    <div class="row g-2">
      <div class="col-7">
        <label for="reward-search" class="visually-hidden">Search rewards</label>
        <input type="search" id="reward-search" class="form-control form-control-sm" placeholder="Search rewards..." data-tr-search>
      </div>
      <div class="col-5">
        <label for="reward-filter" class="visually-hidden">Filter availability</label>
        <select id="reward-filter" class="form-select form-select-sm" data-tr-status-filter>
          <option value="all">All Rewards</option>
          <option value="eligible">Can Redeem Now</option>
          <option value="locked">Tier / Points Needed</option>
          <option value="out">Out of Stock</option>
        </select>
      </div>
    </div>
    <div class="small text-tr-muted mt-2" data-tr-result-count></div>
  </div>

  <table class="table table-borderless w-100" id="rewards-catalog-list">
    <thead class="visually-hidden"><tr><th>Reward</th></tr></thead>
    <tbody>
      <?php if (empty($rewardsList)): ?>
      <tr>
        <td class="tr-card p-4 text-center small text-tr-muted">No active rewards are currently available in the catalogue.</td>
      </tr>
      <?php else: ?>
      <?php foreach ($rewardsList as $rw):
        $cost = (int)$rw['points_cost'];
        $stock = (int)$rw['stock_quantity'];
        $minTierId = (int)($rw['effective_min_tier_id'] ?? $rw['min_tier_id'] ?? 1);
        $minTierName = $rw['min_tier_name'] ?? 'Bronze';
        $tierOk = $tierId >= $minTierId;
        $stockOk = $stock > 0;
        $ptsOk = $available >= $cost;
        $stateKey = !$stockOk ? 'out' : (($tierOk && $ptsOk) ? 'eligible' : 'locked');
      ?>
      <tr data-tr-row data-tr-status="<?= e($stateKey) ?>">
        <td class="p-0 pb-2">
          <article class="tr-card p-3">
            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
              <div>
                <h3 class="h6 fw-bold mb-1"><?= e($rw['name']) ?></h3>
                <div class="d-flex flex-wrap gap-1 mb-2">
                  <span class="tr-badge tr-badge-neutral"><?= e($rw['category']) ?></span>
                  <?php if (!$stockOk): ?>
                    <?= tr_status_badge('exhausted') ?>
                  <?php elseif (!$tierOk): ?>
                    <span class="tr-badge tr-badge-warning"><?= tr_icon('lock', 'tr-icon') ?><span>Requires <?= e($minTierName) ?></span></span>
                  <?php elseif ($ptsOk): ?>
                    <span class="tr-badge tr-badge-success"><?= tr_icon('check-circle', 'tr-icon') ?><span>Ready to Redeem</span></span>
                  <?php else: ?>
                    <span class="tr-badge tr-badge-warning"><?= tr_icon('clock', 'tr-icon') ?><span><?= e(number_format($cost - $available)) ?> more points</span></span>
                  <?php endif; ?>
                </div>
              </div>
              <div class="text-end fw-bold text-tr-primary text-nowrap"><?= e(number_format($cost)) ?> pts</div>
            </div>
            <p class="small text-tr-muted mb-2"><?= e($rw['description'] ?? '') ?></p>
            <div class="d-flex justify-content-between align-items-center">
              <span class="small text-tr-muted">Stock: <?= e($stock) ?></span>
              <?php if ($stockOk): ?>
                <a href="<?= e(tr_url('customer/reward-redeem', ['reward_id' => $rw['id']])) ?>" class="btn <?= ($tierOk && $ptsOk) ? 'btn-tr-primary' : 'btn-tr-outline' ?> btn-sm">
                  Preview Reward
                </a>
              <?php else: ?>
                <button type="button" class="btn btn-tr-outline btn-sm" disabled>Out of Stock</button>
              <?php endif; ?>
            </div>
          </article>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php endif; ?>
      <tr data-tr-empty-row class="d-none">
        <td class="tr-card p-4 text-center small text-tr-muted">No rewards match your current filter.</td>
      </tr>
    </tbody>
  </table>
</section>
