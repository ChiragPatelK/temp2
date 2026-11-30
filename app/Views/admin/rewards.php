<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="d-flex gap-2">
    <a href="<?= e(tr_url('admin/rewards')) ?>" class="btn btn-tr-primary btn-sm">Rewards Catalogue</a>
    <a href="<?= e(tr_url('admin/redemptions')) ?>" class="btn btn-tr-outline btn-sm">Redemption Queue</a>
  </div>
  <button type="button" class="btn btn-tr-primary btn-sm" data-bs-toggle="modal" data-bs-target="#rewardFormModal">
    <?= tr_icon('plus', 'tr-icon') ?>
    <span>Add Reward</span>
  </button>
</div>

<section class="tr-card tr-table-card overflow-hidden" data-tr-filter-table="#admin-rewards-table">
  <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex flex-wrap gap-2 flex-grow-1">
      <div style="min-width: 220px;">
        <label for="admin-rew-search" class="visually-hidden">Search rewards</label>
        <input type="search" id="admin-rew-search" class="form-control form-control-sm" placeholder="Search reward name, category..." data-tr-search>
      </div>
      <div>
        <label for="admin-rew-filter" class="visually-hidden">Filter stock state</label>
        <select id="admin-rew-filter" class="form-select form-select-sm" data-tr-status-filter>
          <option value="all">All Rewards</option>
          <option value="active">In Stock</option>
          <option value="low_stock">Low Stock</option>
          <option value="exhausted">Out of Stock</option>
        </select>
      </div>
    </div>
    <span class="small text-tr-muted" data-tr-result-count></span>
  </div>

  <div class="table-responsive">
    <table class="table" id="admin-rewards-table">
      <thead>
        <tr>
          <th>Reward</th>
          <th>Category</th>
          <th>Points Cost</th>
          <th>Min Tier</th>
          <th>Stock</th>
          <th>Status</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($data['rewards'] as $rw):
          $stockState = $rw['stock'] === 0 ? 'exhausted' : ($rw['stock'] <= 5 ? 'low_stock' : 'active');
        ?>
        <tr data-tr-row data-tr-status="<?= e($stockState) ?>">
          <td><div class="fw-semibold"><?= e($rw['name']) ?></div><div class="small text-tr-muted">Target: <?= e($rw['target_category'] ?? 'All') ?></div></td>
          <td><?= e($rw['category']) ?></td>
          <td class="fw-bold text-tr-primary"><?= e(number_format($rw['cost'])) ?> pts</td>
          <td><?= e($rw['min_tier']) ?></td>
          <td><?= e($rw['stock']) ?></td>
          <td><?= tr_status_badge($stockState) ?></td>
          <td class="text-end text-nowrap">
            <button type="button" class="btn btn-tr-outline btn-sm" data-bs-toggle="modal" data-bs-target="#rewardFormModal">Edit</button>
          </td>
        </tr>
        <?php endforeach; ?>
        <tr data-tr-empty-row class="d-none">
          <td colspan="7" class="text-center py-4 text-tr-muted">No rewards match this filter.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>

<!-- Add/Edit Reward Modal -->
<div class="modal fade" id="rewardFormModal" tabindex="-1" aria-labelledby="rewardFormModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 16px;">
      <div class="modal-header">
        <h2 class="modal-title h5 fw-bold" id="rewardFormModalLabel">Manage Reward</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form data-tr-demo-form data-tr-demo-message="Reward form validated (Phase 2 preview only)." novalidate>
        <div class="modal-body">
          <div class="mb-3">
            <label for="rew-name" class="form-label small fw-semibold">Reward Title</label>
            <input type="text" id="rew-name" class="form-control" required placeholder="Insulated Stainless Travel Mug">
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label for="rew-cost" class="form-label small fw-semibold">Points Cost</label>
              <input type="number" id="rew-cost" class="form-control" required min="1" value="300">
            </div>
            <div class="col-6">
              <label for="rew-stock" class="form-label small fw-semibold">Stock Quantity</label>
              <input type="number" id="rew-stock" class="form-control" required min="0" value="50">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-tr-primary btn-sm">Save Reward Preview</button>
        </div>
      </form>
    </div>
  </div>
</div>
