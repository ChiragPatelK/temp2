<!-- KPI Metric Cards -->
<section class="row g-3 mb-4" aria-label="Key operations metrics">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="tr-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-start mb-2">
        <span class="small fw-semibold text-tr-muted">Verified Code Claims</span>
        <span class="tr-badge tr-badge-success"><?= tr_icon('check-circle', 'tr-icon') ?><span>+14% wk</span></span>
      </div>
      <div class="h2 fw-bold text-tr-primary mb-1">443</div>
      <div class="small text-tr-muted">Past 7 days across 5 active SKUs</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="tr-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-start mb-2">
        <span class="small fw-semibold text-tr-muted">Active Unredeemed Codes</span>
        <span class="tr-badge tr-badge-neutral"><?= tr_icon('qr', 'tr-icon') ?><span>5 Batches</span></span>
      </div>
      <div class="h2 fw-bold mb-1">1,548</div>
      <div class="small text-tr-muted">Encrypted recoverable inventory</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="tr-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-start mb-2">
        <span class="small fw-semibold text-tr-muted">Pending Redemptions</span>
        <span class="tr-badge tr-badge-warning"><?= tr_icon('clock', 'tr-icon') ?><span>Needs Review</span></span>
      </div>
      <div class="h2 fw-bold mb-1">7</div>
      <div class="small text-tr-muted"><a href="<?= e(tr_url('admin/redemptions')) ?>" class="text-tr-primary fw-semibold">Open redemption queue &rarr;</a></div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="tr-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-start mb-2">
        <span class="small fw-semibold text-tr-muted">Flagged Fraud Events</span>
        <span class="tr-badge tr-badge-danger"><?= tr_icon('alert', 'tr-icon') ?><span>2 High</span></span>
      </div>
      <div class="h2 fw-bold text-tr-danger mb-1">3</div>
      <div class="small text-tr-muted"><a href="<?= e(tr_url('admin/fraud')) ?>" class="text-tr-primary fw-semibold">Inspect flagged events &rarr;</a></div>
    </div>
  </div>
</section>

<!-- Chart.js Visualizations -->
<section class="row g-3 mb-4" aria-label="Analytics charts">
  <div class="col-12 col-xl-8">
    <div class="tr-card p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
          <h2 class="h6 fw-bold mb-0">Weekly Claims &amp; Reward Redemptions</h2>
          <p class="small text-tr-muted mb-0">Sample 7-day operational volume</p>
        </div>
        <span class="tr-badge tr-badge-neutral">Last 7 Days</span>
      </div>
      <div style="height: 270px; position: relative;">
        <canvas id="chart-weekly-claims" aria-label="Bar chart of weekly verified code claims and reward redemptions"></canvas>
      </div>
      <div class="small text-tr-muted mt-2 d-none" data-tr-chart-fallback>Chart.js library unavailable offline; numerical summaries remain available in tables below.</div>
    </div>
  </div>
  <div class="col-12 col-xl-4">
    <div class="tr-card p-4 h-100">
      <div class="mb-3">
        <h2 class="h6 fw-bold mb-0">Claims by Category</h2>
        <p class="small text-tr-muted mb-0">Share of validated product codes</p>
      </div>
      <div style="height: 270px; position: relative;">
        <canvas id="chart-category-share" aria-label="Doughnut chart of claims by product category"></canvas>
      </div>
      <div class="small text-tr-muted mt-2 d-none" data-tr-chart-fallback>Chart.js library unavailable offline.</div>
    </div>
  </div>
</section>

<!-- Recent Activity & Suspicious Activity Summary -->
<section class="row g-3">
  <div class="col-12 col-xl-7">
    <div class="tr-card tr-table-card overflow-hidden h-100">
      <div class="p-3 px-4 border-bottom d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-bold mb-0">Recent Audit &amp; Operational Activity</h2>
        <a href="<?= e(tr_url('admin/audit-log')) ?>" class="small fw-semibold text-tr-primary text-decoration-none">Full Audit Log</a>
      </div>
      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th>Action</th>
              <th>Actor</th>
              <th>Summary</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach (array_slice($data['audit_logs'], 0, 4) as $log): ?>
            <tr>
              <td><code><?= e($log['action']) ?></code><div class="small text-tr-muted"><?= e($log['timestamp']) ?></div></td>
              <td class="small"><?= e($log['actor']) ?></td>
              <td class="small text-tr-muted"><?= e($log['summary']) ?></td>
            </tr>
            <?php endforeach; ?>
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
      <?php foreach (array_slice($data['fraud_events'], 0, 3) as $ev): ?>
      <div class="border rounded-3 p-3 mb-2" style="border-color: var(--tr-border) !important;">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
          <code class="small"><?= e($ev['type']) ?></code>
          <?= tr_status_badge($ev['status']) ?>
        </div>
        <div class="small text-tr-muted mb-1"><?= e($ev['summary']) ?></div>
        <div class="small text-tr-muted"><?= e($ev['customer']) ?> &middot; <?= e($ev['created_at']) ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
