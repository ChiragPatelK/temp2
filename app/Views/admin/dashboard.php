<?php
$dr = $analytics['date_range'];
$k = $analytics['kpis'];
$charts = $analytics['charts'];
$recentAudit = $analytics['recent_audit'];
$recentFraud = $analytics['recent_fraud'];
$curRange = $dr['range'];
?>

<!-- Date Range Filter & CSV Export Bar -->
<section class="tr-card p-3 mb-4" aria-label="Analytics date range filter">
  <form method="get" action="index.php" class="row g-2 align-items-end">
    <input type="hidden" name="page" value="admin/dashboard">
    <div class="col-12 col-sm-6 col-md-3">
      <label for="analytics-range" class="form-label small fw-semibold mb-1">Time Range</label>
      <select id="analytics-range" name="range" class="form-select form-select-sm">
        <option value="7d" <?= $curRange === '7d' ? 'selected' : '' ?>>Last 7 Days</option>
        <option value="30d" <?= $curRange === '30d' ? 'selected' : '' ?>>Last 30 Days</option>
        <option value="90d" <?= $curRange === '90d' ? 'selected' : '' ?>>Last 90 Days</option>
        <option value="all" <?= $curRange === 'all' ? 'selected' : '' ?>>All Time</option>
        <option value="custom" <?= $curRange === 'custom' ? 'selected' : '' ?>>Custom Range</option>
      </select>
    </div>
    <div class="col-6 col-sm-3 col-md-2">
      <label for="analytics-from" class="form-label small fw-semibold mb-1">From</label>
      <input type="date" id="analytics-from" name="from" class="form-control form-control-sm" value="<?= e($dr['from_date'] ?? '') ?>">
    </div>
    <div class="col-6 col-sm-3 col-md-2">
      <label for="analytics-to" class="form-label small fw-semibold mb-1">To</label>
      <input type="date" id="analytics-to" name="to" class="form-control form-control-sm" value="<?= e($dr['to_date'] ?? '') ?>">
    </div>
    <div class="col-12 col-md-5 d-flex flex-wrap gap-2 justify-content-md-end">
      <button type="submit" class="btn btn-tr-primary btn-sm">Apply Filter</button>
      <a href="<?= e(tr_url('admin/analytics/export', ['range' => $curRange, 'from' => $dr['from_date'] ?? '', 'to' => $dr['to_date'] ?? ''])) ?>" class="btn btn-tr-outline btn-sm">
        <?= tr_icon('file-text', 'tr-icon') ?>
        <span>Export KPI CSV</span>
      </a>
    </div>
  </form>
</section>

<!-- Primary KPI Metric Cards -->
<section class="row g-3 mb-4" aria-label="Key operations metrics">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="tr-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
        <span class="small fw-semibold text-tr-muted">Customers &amp; Engagement</span>
        <span class="tr-badge tr-badge-success"><?= tr_icon('users', 'tr-icon') ?><span><?= e(number_format($k['active_customers'])) ?> Active</span></span>
      </div>
      <div class="h2 fw-bold text-tr-primary mb-1"><?= e(number_format($k['total_customers'])) ?></div>
      <div class="small text-tr-muted"><?= e(number_format($k['engaged_customers'])) ?> claiming customer<?= $k['engaged_customers'] === 1 ? '' : 's' ?> (<?= e($dr['label']) ?>)</div>
    </div>
  </div>

  <div class="col-12 col-sm-6 col-xl-3">
    <div class="tr-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
        <span class="small fw-semibold text-tr-muted">Product Codes Inventory</span>
        <span class="tr-badge tr-badge-neutral"><?= tr_icon('qr', 'tr-icon') ?><span><?= e($k['active_batches']) ?>/<?= e($k['total_batches']) ?> Batches</span></span>
      </div>
      <div class="h2 fw-bold mb-1"><?= e(number_format($k['total_codes'])) ?></div>
      <div class="small text-tr-muted">
        <?= e(number_format($k['redeemed_codes'])) ?> claimed &middot;
        <?= e(number_format($k['unused_codes'])) ?> unused &middot;
        <?= e(number_format($k['blocked_codes'] + $k['recalled_codes'])) ?> blocked/recalled
      </div>
    </div>
  </div>

  <div class="col-12 col-sm-6 col-xl-3">
    <div class="tr-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
        <span class="small fw-semibold text-tr-muted">Outstanding Points Liability</span>
        <span class="tr-badge tr-badge-warning"><?= tr_icon('wallet', 'tr-icon') ?><span>Authoritative</span></span>
      </div>
      <div class="h2 fw-bold text-tr-primary mb-1"><?= e(number_format($k['outstanding_liability'])) ?> <span class="fs-6 fw-semibold">pts</span></div>
      <div class="small text-tr-muted">
        +<?= e(number_format($k['points_earned'])) ?> earned / -<?= e(number_format($k['points_redeemed'])) ?> redeemed (<?= e($dr['label']) ?>)
      </div>
    </div>
  </div>

  <div class="col-12 col-sm-6 col-xl-3">
    <div class="tr-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
        <span class="small fw-semibold text-tr-muted">Redemptions &amp; Fraud Queue</span>
        <span class="tr-badge <?= $k['high_fraud'] > 0 ? 'tr-badge-danger' : 'tr-badge-neutral' ?>"><?= tr_icon('alert', 'tr-icon') ?><span><?= e($k['open_fraud']) ?> Flagged</span></span>
      </div>
      <div class="h2 fw-bold mb-1"><?= e(number_format($k['redemptions_total'])) ?></div>
      <div class="small text-tr-muted">
        <?= e($k['redemptions_pending']) ?> pending &middot;
        <?= e($k['redemptions_approved']) ?> approved &middot;
        <?= e($k['redemptions_fulfilled']) ?> fulfilled
      </div>
    </div>
  </div>
</section>

<!-- Catalog & Claims Summary Strip -->
<section class="row g-3 mb-4" aria-label="Catalog and claims summary">
  <div class="col-6 col-md-3">
    <div class="tr-card-soft p-3 h-100">
      <div class="small text-tr-muted">Products (Active / Total)</div>
      <div class="h5 fw-bold text-tr-primary mb-0"><?= e($k['active_products']) ?> / <?= e($k['total_products']) ?></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="tr-card-soft p-3 h-100">
      <div class="small text-tr-muted">Claims (<?= e($dr['label']) ?>)</div>
      <div class="h5 fw-bold text-tr-primary mb-0"><?= e(number_format($k['claims_in_range'])) ?></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="tr-card-soft p-3 h-100">
      <div class="small text-tr-muted">Recalled Batches</div>
      <div class="h5 fw-bold <?= $k['recalled_batches'] > 0 ? 'text-tr-danger' : 'text-tr-primary' ?> mb-0"><?= e($k['recalled_batches']) ?></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="tr-card-soft p-3 h-100">
      <div class="small text-tr-muted">Cancelled Redemptions</div>
      <div class="h5 fw-bold mb-0"><?= e($k['redemptions_cancelled']) ?></div>
    </div>
  </div>
</section>

<!-- Embedded JSON Chart Payloads -->
<script type="application/json" id="tr-analytics-data"><?= json_encode($charts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

<!-- Chart.js Visualizations (Row 1: Claims/Engagement & Points Economy) -->
<section class="row g-3 mb-4" aria-label="Primary analytics charts">
  <div class="col-12 col-xl-6">
    <div class="tr-card p-3 p-md-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3 gap-2">
        <div>
          <h2 class="h6 fw-bold mb-0">Claims, Engagement &amp; Registrations</h2>
          <p class="small text-tr-muted mb-0">Daily activity (<?= e($dr['label']) ?>)</p>
        </div>
        <span class="tr-badge tr-badge-neutral"><?= e($dr['label']) ?></span>
      </div>
      <div class="tr-chart-box">
        <canvas id="chart-claims-trends" aria-label="Claims, registrations, and engaged customers chart"></canvas>
      </div>
      <div class="small text-tr-muted mt-2 d-none" data-tr-chart-empty="trends">No claim or registration activity recorded for this period.</div>
      <div class="small text-tr-muted mt-2 d-none" data-tr-chart-fallback>Chart.js library unavailable offline.</div>
    </div>
  </div>

  <div class="col-12 col-xl-6">
    <div class="tr-card p-3 p-md-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3 gap-2">
        <div>
          <h2 class="h6 fw-bold mb-0">Points Earned vs. Redeemed</h2>
          <p class="small text-tr-muted mb-0">Authoritative ledger credit vs. debit volume</p>
        </div>
        <span class="tr-badge tr-badge-success">Ledger</span>
      </div>
      <div class="tr-chart-box">
        <canvas id="chart-points-economy" aria-label="Points earned versus redeemed chart"></canvas>
      </div>
      <div class="small text-tr-muted mt-2 d-none" data-tr-chart-empty="points">No points earned or redeemed in this period.</div>
      <div class="small text-tr-muted mt-2 d-none" data-tr-chart-fallback>Chart.js library unavailable offline.</div>
    </div>
  </div>
</section>

<!-- Chart.js Visualizations (Row 2: Campaign Performance & Membership Tiers & Categories) -->
<section class="row g-3 mb-4" aria-label="Breakdown analytics charts">
  <div class="col-12 col-lg-5">
    <div class="tr-card p-3 p-md-4 h-100">
      <div class="mb-3">
        <h2 class="h6 fw-bold mb-0">Campaign Performance</h2>
        <p class="small text-tr-muted mb-0">Claim count and bonus points awarded</p>
      </div>
      <div class="tr-chart-box">
        <canvas id="chart-campaigns" aria-label="Campaign performance bar chart"></canvas>
      </div>
      <div class="small text-tr-muted mt-2 d-none" data-tr-chart-empty="campaigns">No campaign claims recorded yet.</div>
      <div class="small text-tr-muted mt-2 d-none" data-tr-chart-fallback>Chart.js library unavailable offline.</div>
    </div>
  </div>

  <div class="col-12 col-md-6 col-lg-3">
    <div class="tr-card p-3 p-md-4 h-100">
      <div class="mb-3">
        <h2 class="h6 fw-bold mb-0">Membership Tiers</h2>
        <p class="small text-tr-muted mb-0">Customer tier distribution</p>
      </div>
      <div class="tr-chart-box">
        <canvas id="chart-tiers" aria-label="Membership tier distribution chart"></canvas>
      </div>
      <div class="small text-tr-muted mt-2 d-none" data-tr-chart-empty="tiers">No customer tier records yet.</div>
      <div class="small text-tr-muted mt-2 d-none" data-tr-chart-fallback>Chart.js library unavailable offline.</div>
    </div>
  </div>

  <div class="col-12 col-md-6 col-lg-4">
    <div class="tr-card p-3 p-md-4 h-100">
      <div class="mb-3">
        <h2 class="h6 fw-bold mb-0">Redemption Trends &amp; Categories</h2>
        <p class="small text-tr-muted mb-0">Claims by product category</p>
      </div>
      <div class="tr-chart-box">
        <canvas id="chart-category-share" aria-label="Claims by product category chart"></canvas>
      </div>
      <div class="small text-tr-muted mt-2 d-none" data-tr-chart-empty="categories">No category claims in this period.</div>
      <div class="small text-tr-muted mt-2 d-none" data-tr-chart-fallback>Chart.js library unavailable offline.</div>
    </div>
  </div>
</section>

<!-- Product Performance + Recent Audit & Fraud Queue -->
<section class="row g-3">
  <div class="col-12 col-xl-7">
    <div class="tr-card tr-table-card overflow-hidden mb-3">
      <div class="p-3 px-4 border-bottom d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-bold mb-0">Top Product Performance (<?= e($dr['label']) ?>)</h2>
        <a href="<?= e(tr_url('admin/products')) ?>" class="small fw-semibold text-tr-primary text-decoration-none">Manage Products</a>
      </div>
      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th>Product</th>
              <th>SKU</th>
              <th>Claims</th>
              <th class="text-end">Points Awarded</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($charts['products'])): ?>
              <tr><td colspan="4" class="text-center py-3 text-tr-muted small">No products found.</td></tr>
            <?php else: ?>
              <?php foreach ($charts['products'] as $pr): ?>
              <tr>
                <td class="fw-semibold small"><?= e($pr['name']) ?></td>
                <td><code><?= e($pr['sku']) ?></code></td>
                <td class="small"><?= e(number_format((int)$pr['claim_count'])) ?></td>
                <td class="text-end small fw-bold text-tr-primary"><?= e(number_format((int)$pr['points_awarded'])) ?> pts</td>
              </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="tr-card tr-table-card overflow-hidden">
      <div class="p-3 px-4 border-bottom d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-bold mb-0">Recent Audit Activity</h2>
        <a href="<?= e(tr_url('admin/audit-log')) ?>" class="small fw-semibold text-tr-primary text-decoration-none">Full Audit Log</a>
      </div>
      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th>Action</th>
              <th>Actor</th>
              <th>Resource</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($recentAudit)): ?>
              <tr><td colspan="3" class="text-center py-3 text-tr-muted small">No audit entries recorded yet.</td></tr>
            <?php else: ?>
              <?php foreach ($recentAudit as $log): ?>
              <tr>
                <td><code><?= e($log['action']) ?></code><div class="small text-tr-muted"><?= e($log['created_at']) ?></div></td>
                <td class="small"><?= e($log['actor_name'] ?: ucfirst((string)$log['actor_role'])) ?></td>
                <td class="small text-tr-muted"><code><?= e($log['resource_type']) ?><?= $log['resource_id'] ? '#' . e($log['resource_id']) : '' ?></code></td>
              </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-12 col-xl-5">
    <div class="tr-card p-3 px-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h6 fw-bold mb-0">Suspicious Activity Queue</h2>
        <a href="<?= e(tr_url('admin/fraud')) ?>" class="small fw-semibold text-tr-primary text-decoration-none">Review Queue</a>
      </div>
      <p class="small text-tr-muted mb-3">Anomalies are flagged for human inspection—never auto-labelled as confirmed fraud.</p>
      <?php if (empty($recentFraud)): ?>
        <div class="small text-tr-muted py-3">No suspicious activity events recorded.</div>
      <?php else: ?>
        <?php foreach ($recentFraud as $ev): ?>
        <div class="border rounded-3 p-3 mb-2" style="border-color: var(--tr-border) !important;">
          <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
            <code class="small"><?= e($ev['event_type']) ?></code>
            <?= tr_status_badge($ev['review_status']) ?>
          </div>
          <div class="small text-tr-muted mb-1"><?= e($ev['customer_name'] ?: 'Unknown') ?><?= !empty($ev['code_serial']) ? ' &middot; ' . e($ev['code_serial']) : '' ?></div>
          <div class="small text-tr-muted"><?= e($ev['created_at']) ?></div>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</section>
