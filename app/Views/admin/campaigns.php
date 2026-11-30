<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="tr-badge tr-badge-success"><?= tr_icon('megaphone', 'tr-icon') ?><span><?= !empty($stackingEnabled) ? 'Campaign Stacking Enabled' : 'Non-Stacking Default (1 Eligible Campaign / Claim)' ?></span></div>
  <button type="button" class="btn btn-tr-primary btn-sm" data-bs-toggle="modal" data-bs-target="#campaignModal">
    <?= tr_icon('plus', 'tr-icon') ?>
    <span>Create Campaign</span>
  </button>
</div>

<section class="tr-card tr-table-card overflow-hidden" data-tr-filter-table="#admin-campaigns-table">
  <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex flex-wrap gap-2 flex-grow-1">
      <div style="min-width: 220px;">
        <label for="adm-camp-search" class="visually-hidden">Search campaigns</label>
        <input type="search" id="adm-camp-search" class="form-control form-control-sm" placeholder="Search campaign or product..." data-tr-search>
      </div>
      <div>
        <label for="adm-camp-status" class="visually-hidden">Filter status</label>
        <select id="adm-camp-status" class="form-select form-select-sm" data-tr-status-filter>
          <option value="all">All Statuses</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </select>
      </div>
    </div>
    <span class="small text-tr-muted" data-tr-result-count></span>
  </div>

  <div class="table-responsive">
    <table class="table" id="admin-campaigns-table">
      <thead>
        <tr>
          <th>Priority</th>
          <th>Campaign</th>
          <th>Bonus Rule</th>
          <th>Targeted Products</th>
          <th>Active Window</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($campaigns as $c):
          $st = !empty($c['is_active']) ? 'active' : 'inactive';
          $val = $c['campaign_type'] === 'multiplier' ? number_format((float)$c['bonus_value'], 2) . 'x' : '+' . number_format((int)$c['bonus_value']) . ' pts';
          $prods = !empty($c['applies_to_all_products']) ? 'All Products' : ($c['product_names'] ?: 'None');
          $cap = $c['max_claims_per_user'] !== null ? ($c['max_claims_per_user'] . ' claims/user') : 'Unlimited';
        ?>
        <tr data-tr-row data-tr-status="<?= e($st) ?>">
          <td><span class="tr-badge tr-badge-neutral">#<?= e($c['priority']) ?></span></td>
          <td>
            <div class="fw-semibold"><?= e($c['name']) ?></div>
            <div class="small text-tr-muted">Cap: <?= e($cap) ?><?= !empty($c['min_tier_name']) ? ' &middot; Min: ' . e($c['min_tier_name']) : '' ?></div>
          </td>
          <td class="fw-bold text-tr-primary"><?= e($val) ?></td>
          <td class="small"><?= e($prods) ?></td>
          <td class="small text-tr-muted"><?= e(substr((string)$c['starts_at'], 0, 10)) ?> to <?= e(substr((string)$c['ends_at'], 0, 10)) ?></td>
          <td><?= tr_status_badge($st) ?></td>
        </tr>
        <?php endforeach; ?>
        <tr data-tr-empty-row class="d-none">
          <td colspan="6" class="text-center py-4 text-tr-muted">No campaigns match this filter.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>

<!-- Campaign Modal -->
<div class="modal fade" id="campaignModal" tabindex="-1" aria-labelledby="campaignModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 16px;">
      <div class="modal-header">
        <h2 class="modal-title h5 fw-bold" id="campaignModalLabel">Create Bonus Campaign</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="post" action="index.php?page=admin/campaigns/save">
        <?= tr_csrf_field() ?>
        <input type="hidden" name="campaign_id" value="0">
        <div class="modal-body">
          <div class="mb-2">
            <label for="camp-name" class="form-label small fw-semibold">Campaign Name</label>
            <input type="text" id="camp-name" name="name" class="form-control" required placeholder="Spring Coffee Multiplier">
          </div>
          <div class="mb-2">
            <label for="camp-desc" class="form-label small fw-semibold">Description</label>
            <input type="text" id="camp-desc" name="description" class="form-control" placeholder="Optional details">
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label for="camp-type" class="form-label small fw-semibold">Type</label>
              <select id="camp-type" name="campaign_type" class="form-select">
                <option value="multiplier">Multiplier</option>
                <option value="bonus_points">Fixed Bonus Points</option>
              </select>
            </div>
            <div class="col-6">
              <label for="camp-val" class="form-label small fw-semibold">Bonus Value</label>
              <input type="number" step="0.1" id="camp-val" name="bonus_value" class="form-control" required value="2.0">
            </div>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label for="camp-starts" class="form-label small fw-semibold">Starts At</label>
              <input type="datetime-local" id="camp-starts" name="starts_at" class="form-control" required value="<?= e(date('Y-m-d\T00:00')) ?>">
            </div>
            <div class="col-6">
              <label for="camp-ends" class="form-label small fw-semibold">Ends At</label>
              <input type="datetime-local" id="camp-ends" name="ends_at" class="form-control" required value="<?= e(date('Y-m-d\T23:59', strtotime('+30 days'))) ?>">
            </div>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-4">
              <label for="camp-prio" class="form-label small fw-semibold">Priority</label>
              <input type="number" id="camp-prio" name="priority" class="form-control" min="1" value="10">
            </div>
            <div class="col-4">
              <label for="camp-tier" class="form-label small fw-semibold">Min Tier</label>
              <select id="camp-tier" name="min_tier_id" class="form-select">
                <option value="">Any Tier</option>
                <?php foreach ($tiers as $t): ?>
                  <option value="<?= e($t['id']) ?>"><?= e($t['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-4">
              <label for="camp-cap" class="form-label small fw-semibold">Max Claims/User</label>
              <input type="number" id="camp-cap" name="max_claims_per_user" class="form-control" min="1" placeholder="Unlimited">
            </div>
          </div>
          <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" id="camp-all-prods" name="applies_to_all" value="1" checked>
            <label class="form-check-label small" for="camp-all-prods">Applies to all active products</label>
          </div>
          <div class="mb-2">
            <label for="camp-products" class="form-label small fw-semibold">Or Select Target Products</label>
            <select id="camp-products" name="product_ids[]" class="form-select form-select-sm" multiple size="3">
              <?php foreach ($products as $p): ?>
                <option value="<?= e($p['id']) ?>"><?= e($p['name']) ?> (<?= e($p['sku']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="camp-active" name="is_active" value="1" checked>
            <label class="form-check-label small" for="camp-active">Campaign Active</label>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-tr-primary btn-sm">Save Campaign</button>
        </div>
      </form>
    </div>
  </div>
</div>
