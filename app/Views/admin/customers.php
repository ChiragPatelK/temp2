<section class="tr-card tr-table-card overflow-hidden" data-tr-filter-table="#admin-customers-table">
  <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex flex-wrap gap-2 flex-grow-1">
      <div style="min-width: 220px;">
        <label for="adm-cust-search" class="visually-hidden">Search customers</label>
        <input type="search" id="adm-cust-search" class="form-control form-control-sm" placeholder="Search name, email, tier..." data-tr-search>
      </div>
      <div>
        <label for="adm-cust-status" class="visually-hidden">Filter status</label>
        <select id="adm-cust-status" class="form-select form-select-sm" data-tr-status-filter>
          <option value="all">All Statuses</option>
          <option value="active">Active</option>
          <option value="suspended">Suspended</option>
        </select>
      </div>
    </div>
    <span class="small text-tr-muted" data-tr-result-count></span>
  </div>

  <div class="table-responsive">
    <table class="table" id="admin-customers-table">
      <thead>
        <tr>
          <th>Customer</th>
          <th>Tier</th>
          <th>Available Balance</th>
          <th>Net Lifetime</th>
          <th>Claims</th>
          <th>Status</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($data['customers'] as $cu): ?>
        <tr data-tr-row data-tr-status="<?= e($cu['status']) ?>">
          <td><div class="fw-semibold"><?= e($cu['name']) ?></div><div class="small text-tr-muted"><?= e($cu['email']) ?></div></td>
          <td><span class="tr-badge tr-badge-warning"><?= e($cu['tier']) ?></span></td>
          <td class="fw-bold <?= $cu['available'] < 0 ? 'text-tr-danger' : 'text-tr-primary' ?>"><?= e(number_format($cu['available'])) ?> pts</td>
          <td><?= e(number_format($cu['lifetime'])) ?> pts</td>
          <td><?= e($cu['claims']) ?></td>
          <td><?= tr_status_badge($cu['status']) ?></td>
          <td class="text-end text-nowrap">
            <button type="button" class="btn btn-tr-outline btn-sm" data-bs-toggle="modal" data-bs-target="#customerInspectModal">Inspect Ledger</button>
          </td>
        </tr>
        <?php endforeach; ?>
        <tr data-tr-empty-row class="d-none">
          <td colspan="7" class="text-center py-4 text-tr-muted">No customers match this filter.</td>
        </tr>
      </tbody>
    </table>
  </div>

  <div class="p-3 border-top d-flex justify-content-between align-items-center">
    <span class="small text-tr-muted">Showing page 1 of 1 (sample fixtures)</span>
    <nav aria-label="Customer table pagination">
      <ul class="pagination pagination-sm mb-0">
        <li class="page-item active"><a class="page-link" href="#admin-customers-table">1</a></li>
      </ul>
    </nav>
  </div>
</section>

<!-- Customer Ledger & Adjustment Preview Modal -->
<div class="modal fade" id="customerInspectModal" tabindex="-1" aria-labelledby="customerInspectModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 16px;">
      <div class="modal-header">
        <h2 class="modal-title h5 fw-bold" id="customerInspectModalLabel">Customer Ledger Inspection</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body small text-tr-muted">
        <p class="mb-2">Balances are computed directly from append-only <code>points_ledger</code> rows. Note that accounts with an administrative <code>claim_reversal</code> spent deficit can temporarily hold a negative balance (e.g., <code>-120 pts</code>) until repaid or resolved.</p>
        <p class="mb-0">In Phases 5–6, admins can reverse invalidated claims or append audited <code>admin_adjustment</code> entries from this view.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
