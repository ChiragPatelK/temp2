<section class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <h1 class="h4 fw-bold mb-1">Redemption Tracking</h1>
    <p class="small text-tr-muted mb-0">Track manual admin review from Pending to Approved and Fulfilled.</p>
  </div>
  <a href="<?= e(tr_url('customer/rewards')) ?>" class="btn btn-tr-outline btn-sm">Catalogue</a>
</section>

<section class="tr-card p-3" data-tr-filter-table="#customer-redemptions-table">
  <div class="row g-2 mb-3">
    <div class="col-7">
      <label for="redemption-search" class="visually-hidden">Search redemptions</label>
      <input type="search" id="redemption-search" class="form-control form-control-sm" placeholder="Search code or reward..." data-tr-search>
    </div>
    <div class="col-5">
      <label for="redemption-status-filter" class="visually-hidden">Filter status</label>
      <select id="redemption-status-filter" class="form-select form-select-sm" data-tr-status-filter>
        <option value="all">All Statuses</option>
        <option value="pending">Pending</option>
        <option value="approved">Approved</option>
        <option value="fulfilled">Fulfilled</option>
        <option value="cancelled">Cancelled</option>
      </select>
    </div>
  </div>

  <div class="small text-tr-muted mb-2" data-tr-result-count></div>

  <table class="table table-borderless w-100 mb-0" id="customer-redemptions-table">
    <thead class="visually-hidden"><tr><th>Redemption</th></tr></thead>
    <tbody>
      <?php if (empty($redemptions)): ?>
      <tr>
        <td class="text-center py-4 small text-tr-muted">You have not submitted any reward redemptions yet.</td>
      </tr>
      <?php else: ?>
      <?php foreach ($redemptions as $red): ?>
      <tr data-tr-row data-tr-status="<?= e($red['status']) ?>">
        <td class="px-0 py-2 border-bottom" style="border-color: var(--tr-border) !important;">
          <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
            <div>
              <div class="fw-bold small"><?= e($red['reward_name']) ?> &times; <?= e($red['quantity']) ?></div>
              <div class="small text-tr-muted"><code><?= e($red['redemption_code']) ?></code> &middot; <?= e($red['created_at']) ?></div>
            </div>
            <?= tr_status_badge($red['status']) ?>
          </div>
          <div class="d-flex justify-content-between align-items-center small mt-1">
            <span class="text-tr-muted"><?= e($red['delivery_notes'] ?: ($red['admin_notes'] ?: 'Awaiting fulfillment update')) ?></span>
            <span class="fw-bold text-nowrap ms-2"><?= e(number_format((int)$red['points_spent'])) ?> pts</span>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php endif; ?>
      <tr data-tr-empty-row class="d-none">
        <td class="text-center py-4 small text-tr-muted">No redemptions match this filter.</td>
      </tr>
    </tbody>
  </table>
</section>
