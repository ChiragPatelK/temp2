<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="d-flex gap-2">
    <a href="<?= e(tr_url('admin/products')) ?>" class="btn btn-tr-outline btn-sm">Products</a>
    <a href="<?= e(tr_url('admin/batches')) ?>" class="btn btn-tr-primary btn-sm">Product Batches</a>
  </div>
  <button type="button" class="btn btn-tr-primary btn-sm" data-bs-toggle="modal" data-bs-target="#batchModal">
    <?= tr_icon('plus', 'tr-icon') ?>
    <span>Create Production Batch</span>
  </button>
</div>

<section class="tr-card tr-table-card overflow-hidden" data-tr-filter-table="#admin-batches-table">
  <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex flex-wrap gap-2 flex-grow-1">
      <div style="min-width: 220px;">
        <label for="admin-batch-search" class="visually-hidden">Search batches</label>
        <input type="search" id="admin-batch-search" class="form-control form-control-sm" placeholder="Search batch code, product, line..." data-tr-search>
      </div>
      <div>
        <label for="admin-batch-status" class="visually-hidden">Filter status</label>
        <select id="admin-batch-status" class="form-select form-select-sm" data-tr-status-filter>
          <option value="all">All Statuses</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
          <option value="recalled">Recalled</option>
          <option value="exhausted">Exhausted</option>
        </select>
      </div>
    </div>
    <span class="small text-tr-muted" data-tr-result-count></span>
  </div>

  <div class="table-responsive">
    <table class="table" id="admin-batches-table">
      <thead>
        <tr>
          <th>Batch Code</th>
          <th>Product</th>
          <th>Factory Line</th>
          <th>Manufactured / Exp</th>
          <th>Codes (Redeemed / Gen)</th>
          <th>Status</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($batches as $b): ?>
        <tr data-tr-row data-tr-status="<?= e($b['status']) ?>">
          <td><code><?= e($b['batch_code']) ?></code></td>
          <td><div class="fw-semibold"><?= e($b['product_name']) ?></div><div class="small text-tr-muted"><?= e($b['product_sku']) ?></div></td>
          <td><?= e($b['factory_line'] ?: '—') ?></td>
          <td class="small"><?= e($b['manufactured_at']) ?><div class="text-tr-muted">Exp: <?= e($b['expires_at'] ?: 'None') ?></div></td>
          <td><?= e($b['redeemed_count']) ?> / <?= e($b['generated_count']) ?></td>
          <td><?= tr_status_badge($b['status']) ?></td>
          <td class="text-end text-nowrap">
            <a href="<?= e(tr_url('admin/codes', ['batch_id' => $b['id']])) ?>" class="btn btn-tr-outline btn-sm">Codes</a>
            <?php if ($b['status'] === 'active'): ?>
              <form method="post" action="index.php?page=admin/batches/status" class="d-inline">
                <?= tr_csrf_field() ?>
                <input type="hidden" name="batch_id" value="<?= e($b['id']) ?>">
                <input type="hidden" name="status" value="inactive">
                <button type="submit" class="btn btn-tr-outline btn-sm">Deactivate</button>
              </form>
              <form method="post" action="index.php?page=admin/batches/status" class="d-inline">
                <?= tr_csrf_field() ?>
                <input type="hidden" name="batch_id" value="<?= e($b['id']) ?>">
                <input type="hidden" name="status" value="recalled">
                <button type="submit" class="btn btn-tr-danger btn-sm">Recall</button>
              </form>
            <?php elseif ($b['status'] === 'inactive'): ?>
              <form method="post" action="index.php?page=admin/batches/status" class="d-inline">
                <?= tr_csrf_field() ?>
                <input type="hidden" name="batch_id" value="<?= e($b['id']) ?>">
                <input type="hidden" name="status" value="active">
                <button type="submit" class="btn btn-tr-primary btn-sm">Activate</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <tr data-tr-empty-row class="d-none">
          <td colspan="7" class="text-center py-4 text-tr-muted">No production batches match this filter.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>

<!-- Create Batch Modal -->
<div class="modal fade" id="batchModal" tabindex="-1" aria-labelledby="batchModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 16px;">
      <div class="modal-header">
        <h2 class="modal-title h5 fw-bold" id="batchModalLabel">New Production Batch</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="post" action="index.php?page=admin/batches/create" data-tr-validate-form novalidate>
        <?= tr_csrf_field() ?>
        <div class="modal-body">
          <div class="mb-3">
            <label for="batch-product" class="form-label small fw-semibold">Active Product</label>
            <select name="product_id" id="batch-product" class="form-select" required>
              <?php foreach ($products as $p): ?>
                <option value="<?= e($p['id']) ?>"><?= e($p['sku'] . ' — ' . $p['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label for="batch-code" class="form-label small fw-semibold">Batch Code</label>
            <input type="text" name="batch_code" id="batch-code" class="form-control" required placeholder="BATCH-2026-12-COF02">
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label for="batch-mfg" class="form-label small fw-semibold">Manufactured Date</label>
              <input type="date" name="manufactured_at" id="batch-mfg" class="form-control" required value="<?= e(date('Y-m-d')) ?>">
            </div>
            <div class="col-6">
              <label for="batch-exp" class="form-label small fw-semibold">Expiry Date (Optional)</label>
              <input type="date" name="expires_at" id="batch-exp" class="form-control">
            </div>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label for="batch-qty" class="form-label small fw-semibold">Planned Quantity</label>
              <input type="number" name="quantity_planned" id="batch-qty" class="form-control" required min="1" value="500">
            </div>
            <div class="col-6">
              <label for="batch-line" class="form-label small fw-semibold">Factory Line</label>
              <input type="text" name="factory_line" id="batch-line" class="form-control" placeholder="Line-A1">
            </div>
          </div>
          <div>
            <label for="batch-status" class="form-label small fw-semibold">Initial Status</label>
            <select name="status" id="batch-status" class="form-select">
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
            </select>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-tr-primary btn-sm">Create Batch</button>
        </div>
      </form>
    </div>
  </div>
</div>
