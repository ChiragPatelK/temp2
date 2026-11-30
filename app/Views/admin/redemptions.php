<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="d-flex gap-2">
    <a href="<?= e(tr_url('admin/rewards')) ?>" class="btn btn-tr-outline btn-sm">Rewards Catalogue</a>
    <a href="<?= e(tr_url('admin/redemptions')) ?>" class="btn btn-tr-primary btn-sm">Redemption Queue</a>
  </div>
</div>

<section class="tr-card tr-table-card overflow-hidden" data-tr-filter-table="#admin-redemptions-table">
  <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex flex-wrap gap-2 flex-grow-1">
      <div style="min-width: 220px;">
        <label for="adm-red-search" class="visually-hidden">Search redemptions</label>
        <input type="search" id="adm-red-search" class="form-control form-control-sm" placeholder="Search redemption code, customer, reward..." data-tr-search>
      </div>
      <div>
        <label for="adm-red-status" class="visually-hidden">Filter status</label>
        <select id="adm-red-status" class="form-select form-select-sm" data-tr-status-filter>
          <option value="all">All Statuses</option>
          <option value="pending">Pending</option>
          <option value="approved">Approved</option>
          <option value="fulfilled">Fulfilled</option>
          <option value="cancelled">Cancelled</option>
        </select>
      </div>
    </div>
    <span class="small text-tr-muted" data-tr-result-count></span>
  </div>

  <div class="table-responsive">
    <table class="table" id="admin-redemptions-table">
      <thead>
        <tr>
          <th>Code</th>
          <th>Customer</th>
          <th>Reward</th>
          <th>Points</th>
          <th>Requested</th>
          <th>Status</th>
          <th class="text-end">Workflow Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($data['redemptions'] as $r): ?>
        <tr data-tr-row data-tr-status="<?= e($r['status']) ?>">
          <td><code><?= e($r['code']) ?></code></td>
          <td class="fw-semibold"><?= e($r['customer']) ?></td>
          <td><div><?= e($r['reward']) ?></div><div class="small text-tr-muted">Qty: <?= e($r['qty']) ?></div></td>
          <td class="fw-bold"><?= e($r['points']) ?> pts</td>
          <td class="small text-tr-muted"><?= e($r['created_at']) ?></td>
          <td><?= tr_status_badge($r['status']) ?></td>
          <td class="text-end text-nowrap">
            <?php if ($r['status'] === 'pending'): ?>
              <button type="button" class="btn btn-tr-primary btn-sm" data-bs-toggle="modal" data-bs-target="#redemptionActionModal">Approve</button>
              <button type="button" class="btn btn-tr-danger btn-sm" data-bs-toggle="modal" data-bs-target="#redemptionCancelModal">Cancel &amp; Refund</button>
            <?php elseif ($r['status'] === 'approved'): ?>
              <button type="button" class="btn btn-tr-primary btn-sm" data-bs-toggle="modal" data-bs-target="#redemptionActionModal">Mark Fulfilled</button>
              <button type="button" class="btn btn-tr-danger btn-sm" data-bs-toggle="modal" data-bs-target="#redemptionCancelModal">Cancel &amp; Refund</button>
            <?php else: ?>
              <button type="button" class="btn btn-tr-outline btn-sm" data-bs-toggle="modal" data-bs-target="#redemptionActionModal">Details</button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <tr data-tr-empty-row class="d-none">
          <td colspan="7" class="text-center py-4 text-tr-muted">No redemption requests match this filter.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>

<!-- Approve / Fulfill Modal -->
<div class="modal fade" id="redemptionActionModal" tabindex="-1" aria-labelledby="redemptionActionModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 16px;">
      <div class="modal-header">
        <h2 class="modal-title h5 fw-bold" id="redemptionActionModalLabel">Update Redemption Status</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body small text-tr-muted">
        Status transitions follow <code>Pending &rarr; Approved &rarr; Fulfilled</code> and are recorded in <code>audit_logs</code> (Phase 5).
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-tr-primary btn-sm" data-bs-dismiss="modal">Confirm Preview</button>
      </div>
    </div>
  </div>
</div>

<!-- Cancel & Refund Modal -->
<div class="modal fade" id="redemptionCancelModal" tabindex="-1" aria-labelledby="redemptionCancelModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 16px;">
      <div class="modal-header">
        <h2 class="modal-title h5 fw-bold text-tr-danger" id="redemptionCancelModalLabel">Cancel Redemption &amp; Refund Points</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body small text-tr-muted">
        Cancelling a <code>pending</code> or <code>approved</code> redemption atomically restores <code>rewards.stock_quantity</code> and inserts a compensating <code>redemption_refund</code> entry into <code>points_ledger</code>.
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Keep Request</button>
        <button type="button" class="btn btn-tr-danger btn-sm" data-bs-dismiss="modal">Confirm Refund Preview</button>
      </div>
    </div>
  </div>
</div>
