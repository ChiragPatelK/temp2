<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="d-flex gap-2">
    <a href="<?= e(tr_url('admin/codes')) ?>" class="btn btn-tr-primary btn-sm">Code Inventory</a>
    <a href="<?= e(tr_url('admin/codes-export')) ?>" class="btn btn-tr-outline btn-sm">
      <?= tr_icon('printer', 'tr-icon') ?>
      <span>CSV Export &amp; Print QR Sheet</span>
    </a>
  </div>
</div>

<!-- Cryptographic Code Generation Form -->
<section class="tr-card p-3 p-md-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
      <h2 class="h6 fw-bold mb-1">Generate Cryptographic Batch Codes</h2>
      <p class="small text-tr-muted mb-0">Codes are generated via <code>random_int()</code> (100-bit CSPRNG entropy), indexed via <code>HMAC-SHA-256</code>, and encrypted via <code>AES-256-GCM</code>. Plaintext codes are never stored in the database or logs.</p>
    </div>
    <span class="tr-badge tr-badge-success"><?= tr_icon('lock', 'tr-icon') ?><span>AES-256-GCM</span></span>
  </div>

  <form method="post" action="index.php?page=admin/codes/generate" class="row g-3 align-items-end" data-tr-validate-form novalidate>
    <?= tr_csrf_field() ?>
    <div class="col-12 col-md-5">
      <label for="gen-batch" class="form-label small fw-semibold">Active Production Batch</label>
      <select name="batch_id" id="gen-batch" class="form-select" required>
        <?php foreach ($activeBatches as $b): ?>
          <option value="<?= e($b['id']) ?>" <?= ((int)$selectedBatchId === (int)$b['id']) ? 'selected' : '' ?>>
            <?= e($b['batch_code'] . ' (' . $b['product_sku'] . ')') ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-sm-6 col-md-3">
      <label for="gen-qty" class="form-label small fw-semibold">Quantity to Generate</label>
      <input type="number" name="quantity" id="gen-qty" class="form-control" min="1" max="1000" value="10" required>
    </div>
    <div class="col-12 col-sm-6 col-md-4">
      <button type="submit" class="btn btn-tr-primary w-100">
        <?= tr_icon('plus', 'tr-icon') ?>
        <span>Generate Encrypted Batch Codes</span>
      </button>
    </div>
  </form>
</section>

<!-- Code Inventory Table (Serial Number & HMAC Prefix Only) -->
<section class="tr-card tr-table-card overflow-hidden" data-tr-filter-table="#admin-codes-table">
  <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex flex-wrap gap-2 flex-grow-1">
      <div style="min-width: 220px;">
        <label for="admin-code-search" class="visually-hidden">Search serial or batch</label>
        <input type="search" id="admin-code-search" class="form-control form-control-sm" placeholder="Search serial number, batch, SKU..." data-tr-search>
      </div>
      <div>
        <label for="admin-code-status" class="visually-hidden">Filter status</label>
        <select id="admin-code-status" class="form-select form-select-sm" data-tr-status-filter>
          <option value="all">All Statuses</option>
          <option value="generated">Generated</option>
          <option value="printed">Printed</option>
          <option value="redeemed">Redeemed</option>
          <option value="blocked">Blocked</option>
          <option value="recalled">Recalled</option>
        </select>
      </div>
    </div>
    <span class="small text-tr-muted" data-tr-result-count></span>
  </div>

  <div class="table-responsive">
    <table class="table" id="admin-codes-table">
      <thead>
        <tr>
          <th>Serial Number</th>
          <th>Batch / SKU</th>
          <th>HMAC Digest Prefix</th>
          <th>Print Count</th>
          <th>Last Printed</th>
          <th>Status</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($codes as $c): ?>
        <tr data-tr-row data-tr-status="<?= e($c['status']) ?>">
          <td><code><?= e($c['serial_number']) ?></code></td>
          <td><div class="small fw-semibold"><?= e($c['batch_code']) ?></div><div class="small text-tr-muted"><?= e($c['sku']) ?></div></td>
          <td><code><?= e(substr($c['code_hmac'], 0, 12) . '...') ?></code></td>
          <td><?= e($c['print_count']) ?></td>
          <td class="small text-tr-muted"><?= e($c['last_printed_at'] ?: 'Never') ?></td>
          <td><?= tr_status_badge($c['status']) ?></td>
          <td class="text-end text-nowrap">
            <a href="<?= e(tr_url('admin/codes-export', ['batch_id' => $c['batch_id']])) ?>" class="btn btn-tr-outline btn-sm">Reprint</a>
            <?php if ($c['status'] === 'generated' || $c['status'] === 'printed'): ?>
              <form method="post" action="index.php?page=admin/codes/block" class="d-inline">
                <?= tr_csrf_field() ?>
                <input type="hidden" name="code_id" value="<?= e($c['id']) ?>">
                <input type="hidden" name="action_mode" value="block">
                <button type="submit" class="btn btn-tr-danger btn-sm">Block</button>
              </form>
            <?php elseif ($c['status'] === 'blocked'): ?>
              <form method="post" action="index.php?page=admin/codes/block" class="d-inline">
                <?= tr_csrf_field() ?>
                <input type="hidden" name="code_id" value="<?= e($c['id']) ?>">
                <input type="hidden" name="action_mode" value="unblock">
                <button type="submit" class="btn btn-tr-outline btn-sm">Unblock</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <tr data-tr-empty-row class="d-none">
          <td colspan="7" class="text-center py-4 text-tr-muted">No product codes found. Generate codes for an active batch above.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>
