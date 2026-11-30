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
        <?php foreach ($rewards as $rw):
          $stock = (int)$rw['stock_quantity'];
          $stockState = ((int)$rw['is_active'] === 0) ? 'inactive' : ($stock === 0 ? 'exhausted' : ($stock <= 5 ? 'low_stock' : 'active'));
        ?>
        <tr data-tr-row data-tr-status="<?= e($stockState) ?>">
          <td><div class="fw-semibold"><?= e($rw['name']) ?></div></td>
          <td><?= e($rw['category']) ?></td>
          <td class="fw-bold text-tr-primary"><?= e(number_format((int)$rw['points_cost'])) ?> pts</td>
          <td><?= e($rw['min_tier_name'] ?? 'Bronze') ?></td>
          <td><?= e($stock) ?></td>
          <td><?= tr_status_badge($stockState) ?></td>
          <td class="text-end text-nowrap">
            <button type="button" class="btn btn-tr-outline btn-sm" data-bs-toggle="modal" data-bs-target="#editRewardModal<?= e($rw['id']) ?>">Edit</button>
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

<!-- Add Reward Modal -->
<div class="modal fade" id="rewardFormModal" tabindex="-1" aria-labelledby="rewardFormModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 16px;">
      <div class="modal-header">
        <h2 class="modal-title h5 fw-bold" id="rewardFormModalLabel">Add Reward</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="post" action="index.php?page=admin/rewards/save" data-tr-validate-form novalidate>
        <?= tr_csrf_field() ?>
        <input type="hidden" name="reward_id" value="0">
        <div class="modal-body">
          <div class="mb-3">
            <label for="rew-name" class="form-label small fw-semibold">Reward Title</label>
            <input type="text" name="name" id="rew-name" class="form-control" required>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label for="rew-cat" class="form-label small fw-semibold">Category</label>
              <input type="text" name="category" id="rew-cat" class="form-control" required value="Merchandise">
            </div>
            <div class="col-6">
              <label for="rew-cost" class="form-label small fw-semibold">Points Cost</label>
              <input type="number" name="points_cost" id="rew-cost" class="form-control" required min="1" value="300">
            </div>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label for="rew-stock" class="form-label small fw-semibold">Stock Quantity</label>
              <input type="number" name="stock_quantity" id="rew-stock" class="form-control" required min="0" value="25">
            </div>
            <div class="col-6">
              <label for="rew-active" class="form-label small fw-semibold">Active</label>
              <select name="is_active" id="rew-active" class="form-select">
                <option value="1">Active</option>
                <option value="0">Inactive</option>
              </select>
            </div>
          </div>
          <div>
            <label for="rew-desc" class="form-label small fw-semibold">Description</label>
            <textarea name="description" id="rew-desc" class="form-control" rows="2"></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-tr-primary btn-sm">Save Reward</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php foreach ($rewards as $rw): ?>
<div class="modal fade" id="editRewardModal<?= e($rw['id']) ?>" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 16px;">
      <div class="modal-header">
        <h2 class="modal-title h5 fw-bold">Edit Reward</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="post" action="index.php?page=admin/rewards/save" data-tr-validate-form novalidate>
        <?= tr_csrf_field() ?>
        <input type="hidden" name="reward_id" value="<?= e($rw['id']) ?>">
        <input type="hidden" name="min_tier_id" value="<?= e($rw['min_tier_id'] ?? 1) ?>">
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label small fw-semibold">Reward Title</label>
            <input type="text" name="name" class="form-control" required value="<?= e($rw['name']) ?>">
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label small fw-semibold">Category</label>
              <input type="text" name="category" class="form-control" required value="<?= e($rw['category']) ?>">
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Points Cost</label>
              <input type="number" name="points_cost" class="form-control" required min="1" value="<?= e($rw['points_cost']) ?>">
            </div>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label small fw-semibold">Stock Quantity</label>
              <input type="number" name="stock_quantity" class="form-control" required min="0" value="<?= e($rw['stock_quantity']) ?>">
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Active</label>
              <select name="is_active" class="form-select">
                <option value="1" <?= (int)$rw['is_active'] === 1 ? 'selected' : '' ?>>Active</option>
                <option value="0" <?= (int)$rw['is_active'] === 0 ? 'selected' : '' ?>>Inactive</option>
              </select>
            </div>
          </div>
          <div>
            <label class="form-label small fw-semibold">Description</label>
            <textarea name="description" class="form-control" rows="2"><?= e($rw['description'] ?? '') ?></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-tr-primary btn-sm">Update Reward</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endforeach; ?>
