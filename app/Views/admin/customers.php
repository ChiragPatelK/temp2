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
        <?php if (empty($customers)): ?>
        <tr>
          <td colspan="7" class="text-center py-4 text-tr-muted">No registered customers yet.</td>
        </tr>
        <?php else: ?>
        <?php foreach ($customers as $cu):
          $avail = (int)$cu['available_points'];
        ?>
        <tr data-tr-row data-tr-status="<?= e($cu['status']) ?>">
          <td><div class="fw-semibold"><?= e($cu['full_name']) ?></div><div class="small text-tr-muted"><?= e($cu['email']) ?></div></td>
          <td><span class="tr-badge tr-badge-warning"><?= e($cu['tier_name']) ?></span></td>
          <td class="fw-bold <?= $avail < 0 ? 'text-tr-danger' : 'text-tr-primary' ?>"><?= e(number_format($avail)) ?> pts</td>
          <td><?= e(number_format((int)$cu['lifetime_points'])) ?> pts</td>
          <td><?= e($cu['claims_count']) ?></td>
          <td><?= tr_status_badge($cu['status']) ?></td>
          <td class="text-end text-nowrap">
            <span class="small text-tr-muted">Joined <?= e(substr((string)$cu['created_at'], 0, 10)) ?></span>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
        <tr data-tr-empty-row class="d-none">
          <td colspan="7" class="text-center py-4 text-tr-muted">No customers match this filter.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>
