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
        <?php foreach ($data['batches'] as $b): ?>
        <tr data-tr-row data-tr-status="<?= e($b['status']) ?>">
          <td><code><?= e($b['batch_code']) ?></code></td>
          <td><div class="fw-semibold"><?= e($b['product']) ?></div><div class="small text-tr-muted"><?= e($b['sku']) ?></div></td>
          <td><?= e($b['line']) ?></td>
          <td class="small"><?= e($b['mfg']) ?><div class="text-tr-muted">Exp: <?= e($b['exp']) ?></div></td>
          <td><?= e($b['redeemed']) ?> / <?= e($b['generated']) ?></td>
          <td><?= tr_status_badge($b['status']) ?></td>
          <td class="text-end text-nowrap">
            <a href="<?= e(tr_url('admin/codes')) ?>" class="btn btn-tr-outline btn-sm">Codes</a>
            <?php if ($b['status'] === 'active'): ?>
              <button type="button" class="btn btn-tr-danger btn-sm" data-bs-toggle="modal" data-bs-target="#recallBatchModal">Recall</button>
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
      <form data-tr-demo-form data-tr-demo-message="Batch creation validated (Phase 2 preview only)." novalidate>
        <div class="modal-body">
          <div class="mb-3">
            <label for="batch-product" class="form-label small fw-semibold">Product</label>
            <select id="batch-product" class="form-select" required>
              <?php foreach ($data['products'] as $p): ?>
                <option value="<?= e($p['id']) ?>"><?= e($p['sku'] . ' — ' . $p['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label for="batch-code" class="form-label small fw-semibold">Batch Code</label>
            <input type="text" id="batch-code" class="form-control" required placeholder="BATCH-2026-12-COF02">
            <div class="invalid-feedback">Batch code is required.</div>
          </div>
          <div class="row g-2">
            <div class="col-6">
              <label for="batch-mfg" class="form-label small fw-semibold">Manufactured Date</label>
              <input type="date" id="batch-mfg" class="form-control" required value="2026-11-30">
            </div>
            <div class="col-6">
              <label for="batch-qty" class="form-label small fw-semibold">Planned Quantity</label>
              <input type="number" id="batch-qty" class="form-control" required min="1" value="500">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-tr-primary btn-sm">Save Batch Preview</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Recall Confirmation Modal -->
<div class="modal fade" id="recallBatchModal" tabindex="-1" aria-labelledby="recallBatchModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 16px;">
      <div class="modal-header">
        <h2 class="modal-title h5 fw-bold text-tr-danger" id="recallBatchModalLabel">Confirm Batch Recall</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body small text-tr-muted">
        Recalling a batch immediately blocks unredeemed codes in that batch from awarding points and surfaces a recall warning to customers. In Phase 4, this action is recorded in <code>audit_logs</code>.
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-tr-danger btn-sm" data-bs-dismiss="modal">Confirm Recall Preview</button>
      </div>
    </div>
  </div>
</div>
