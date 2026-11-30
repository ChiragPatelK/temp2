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
        <?php foreach ($redemptions as $r): ?>
        <tr data-tr-row data-tr-status="<?= e($r['status']) ?>">
          <td><code><?= e($r['redemption_code']) ?></code></td>
          <td><div class="fw-semibold"><?= e($r['customer_name']) ?></div><div class="small text-tr-muted"><?= e($r['customer_email']) ?></div></td>
          <td><div><?= e($r['reward_name']) ?></div><div class="small text-tr-muted">Qty: <?= e($r['quantity']) ?></div></td>
          <td class="fw-bold"><?= e(number_format((int)$r['points_spent'])) ?> pts</td>
          <td class="small text-tr-muted"><?= e($r['created_at']) ?></td>
          <td><?= tr_status_badge($r['status']) ?></td>
          <td class="text-end text-nowrap">
            <?php if ($r['status'] === 'pending'): ?>
              <form method="post" action="index.php?page=admin/redemptions/status" class="d-inline">
                <?= tr_csrf_field() ?>
                <input type="hidden" name="redemption_id" value="<?= e($r['id']) ?>">
                <input type="hidden" name="target_status" value="approved">
                <button type="submit" class="btn btn-tr-primary btn-sm">Approve</button>
              </form>
              <form method="post" action="index.php?page=admin/redemptions/status" class="d-inline">
                <?= tr_csrf_field() ?>
                <input type="hidden" name="redemption_id" value="<?= e($r['id']) ?>">
                <input type="hidden" name="target_status" value="cancelled">
                <button type="submit" class="btn btn-tr-danger btn-sm">Cancel &amp; Refund</button>
              </form>
            <?php elseif ($r['status'] === 'approved'): ?>
              <form method="post" action="index.php?page=admin/redemptions/status" class="d-inline">
                <?= tr_csrf_field() ?>
                <input type="hidden" name="redemption_id" value="<?= e($r['id']) ?>">
                <input type="hidden" name="target_status" value="fulfilled">
                <button type="submit" class="btn btn-tr-primary btn-sm">Mark Fulfilled</button>
              </form>
              <form method="post" action="index.php?page=admin/redemptions/status" class="d-inline">
                <?= tr_csrf_field() ?>
                <input type="hidden" name="redemption_id" value="<?= e($r['id']) ?>">
                <input type="hidden" name="target_status" value="cancelled">
                <button type="submit" class="btn btn-tr-danger btn-sm">Cancel &amp; Refund</button>
              </form>
            <?php else: ?>
              <span class="small text-tr-muted">Finalized</span>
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
