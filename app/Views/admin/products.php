<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="d-flex gap-2">
    <a href="<?= e(tr_url('admin/products')) ?>" class="btn btn-tr-primary btn-sm">Products</a>
    <a href="<?= e(tr_url('admin/batches')) ?>" class="btn btn-tr-outline btn-sm">Product Batches</a>
  </div>
  <button type="button" class="btn btn-tr-primary btn-sm" data-bs-toggle="modal" data-bs-target="#productModal">
    <?= tr_icon('plus', 'tr-icon') ?>
    <span>Add Product</span>
  </button>
</div>

<section class="tr-card tr-table-card overflow-hidden" data-tr-filter-table="#admin-products-table">
  <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex flex-wrap gap-2 flex-grow-1">
      <div style="min-width: 220px;">
        <label for="admin-prod-search" class="visually-hidden">Search products</label>
        <input type="search" id="admin-prod-search" class="form-control form-control-sm" placeholder="Search SKU, product, category..." data-tr-search>
      </div>
      <div>
        <label for="admin-prod-status" class="visually-hidden">Filter status</label>
        <select id="admin-prod-status" class="form-select form-select-sm" data-tr-status-filter>
          <option value="all">All Statuses</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </select>
      </div>
    </div>
    <span class="small text-tr-muted" data-tr-result-count></span>
  </div>

  <div class="table-responsive">
    <table class="table" id="admin-products-table">
      <thead>
        <tr>
          <th>SKU</th>
          <th>Product Name</th>
          <th>Category</th>
          <th>Base Points</th>
          <th>Batches</th>
          <th>Verified Claims</th>
          <th>Status</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($data['products'] as $p): ?>
        <tr data-tr-row data-tr-status="<?= e($p['status']) ?>">
          <td><code><?= e($p['sku']) ?></code></td>
          <td class="fw-semibold"><?= e($p['name']) ?></td>
          <td><?= e($p['category']) ?></td>
          <td class="fw-bold text-tr-primary"><?= e($p['base_points']) ?> pts</td>
          <td><?= e($p['batches_count']) ?></td>
          <td><?= e($p['claims_count']) ?></td>
          <td><?= tr_status_badge($p['status']) ?></td>
          <td class="text-end text-nowrap">
            <button type="button" class="btn btn-tr-outline btn-sm" data-bs-toggle="modal" data-bs-target="#productModal">Edit</button>
          </td>
        </tr>
        <?php endforeach; ?>
        <tr data-tr-empty-row class="d-none">
          <td colspan="8" class="text-center py-4 text-tr-muted">No products match your search criteria.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>

<!-- Add/Edit Product Modal -->
<div class="modal fade" id="productModal" tabindex="-1" aria-labelledby="productModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 16px;">
      <div class="modal-header">
        <h2 class="modal-title h5 fw-bold" id="productModalLabel">Configure Factory Product</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form data-tr-demo-form data-tr-demo-message="Product form validated (Phase 2 UI preview only)." novalidate>
        <div class="modal-body">
          <div class="mb-3">
            <label for="prod-sku" class="form-label small fw-semibold">SKU Code</label>
            <input type="text" id="prod-sku" class="form-control" required placeholder="TR-BEV-003">
            <div class="invalid-feedback">Unique SKU is required.</div>
          </div>
          <div class="mb-3">
            <label for="prod-name" class="form-label small fw-semibold">Product Name</label>
            <input type="text" id="prod-name" class="form-control" required placeholder="PureRoast Espresso Blend 500g">
            <div class="invalid-feedback">Product name is required.</div>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label for="prod-cat" class="form-label small fw-semibold">Category</label>
              <input type="text" id="prod-cat" class="form-control" required value="Beverages">
            </div>
            <div class="col-6">
              <label for="prod-pts" class="form-label small fw-semibold">Base Points</label>
              <input type="number" id="prod-pts" class="form-control" required min="1" value="100">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-tr-primary btn-sm">Save Product Preview</button>
        </div>
      </form>
    </div>
  </div>
</div>
