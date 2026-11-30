<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="tr-badge tr-badge-success"><?= tr_icon('megaphone', 'tr-icon') ?><span>Non-Stacking Default (1 Eligible Campaign / Claim)</span></div>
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
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($data['campaigns'] as $c): ?>
        <tr data-tr-row data-tr-status="<?= e($c['status']) ?>">
          <td><span class="tr-badge tr-badge-neutral">#<?= e($c['priority']) ?></span></td>
          <td><div class="fw-semibold"><?= e($c['name']) ?></div><div class="small text-tr-muted">Cap: <?= e($c['cap']) ?></div></td>
          <td class="fw-bold text-tr-primary"><?= e($c['value']) ?></td>
          <td class="small"><?= e($c['products']) ?></td>
          <td class="small text-tr-muted"><?= e($c['window']) ?></td>
          <td><?= tr_status_badge($c['status']) ?></td>
          <td class="text-end"><button type="button" class="btn btn-tr-outline btn-sm" data-bs-toggle="modal" data-bs-target="#campaignModal">Edit</button></td>
        </tr>
        <?php endforeach; ?>
        <tr data-tr-empty-row class="d-none">
          <td colspan="7" class="text-center py-4 text-tr-muted">No campaigns match this filter.</td>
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
        <h2 class="modal-title h5 fw-bold" id="campaignModalLabel">Configure Bonus Campaign</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form data-tr-demo-form data-tr-demo-message="Campaign settings validated (Phase 2 preview only)." novalidate>
        <div class="modal-body">
          <div class="mb-3">
            <label for="camp-name" class="form-label small fw-semibold">Campaign Name</label>
            <input type="text" id="camp-name" class="form-control" required placeholder="Spring Coffee Multiplier">
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label for="camp-type" class="form-label small fw-semibold">Type</label>
              <select id="camp-type" class="form-select">
                <option value="multiplier">Multiplier</option>
                <option value="bonus_points">Fixed Bonus Points</option>
              </select>
            </div>
            <div class="col-6">
              <label for="camp-val" class="form-label small fw-semibold">Bonus Value</label>
              <input type="number" step="0.1" id="camp-val" class="form-control" required value="2.0">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-tr-primary btn-sm">Save Campaign Preview</button>
        </div>
      </form>
    </div>
  </div>
</div>
