<section class="tr-card-soft p-3 mb-4 small">
  <div class="fw-bold text-tr-primary mb-1 d-flex align-items-center gap-2">
    <?= tr_icon('shield', 'tr-icon') ?>
    <span>Zero-Plaintext-Code Logging Policy</span>
  </div>
  <p class="mb-0 text-tr-muted">Audit logs record code generation, export, reprinting, blocking, redemption, and fraud review metadata using non-secret serial numbers and batch IDs only—never plaintext scratch-off codes or passwords.</p>
</section>

<section class="tr-card tr-table-card overflow-hidden" data-tr-filter-table="#admin-audit-table">
  <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex flex-wrap gap-2 flex-grow-1">
      <div style="min-width: 220px;">
        <label for="adm-audit-search" class="visually-hidden">Search audit log</label>
        <input type="search" id="adm-audit-search" class="form-control form-control-sm" placeholder="Search action, actor, resource..." data-tr-search>
      </div>
      <div>
        <label for="adm-audit-role" class="visually-hidden">Filter actor role</label>
        <select id="adm-audit-role" class="form-select form-select-sm" data-tr-status-filter>
          <option value="all">All Actor Roles</option>
          <option value="admin">Admin</option>
          <option value="customer">Customer</option>
          <option value="system">System</option>
        </select>
      </div>
    </div>
    <span class="small text-tr-muted" data-tr-result-count></span>
  </div>

  <div class="table-responsive">
    <table class="table" id="admin-audit-table">
      <thead>
        <tr>
          <th>Timestamp</th>
          <th>Actor</th>
          <th>Role</th>
          <th>Action</th>
          <th>Resource</th>
          <th>Summary</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($data['audit_logs'] as $log): ?>
        <tr data-tr-row data-tr-status="<?= e($log['role']) ?>">
          <td class="small text-tr-muted text-nowrap"><?= e($log['timestamp']) ?></td>
          <td class="small fw-semibold"><?= e($log['actor']) ?></td>
          <td><span class="tr-badge tr-badge-neutral"><?= e(ucfirst($log['role'])) ?></span></td>
          <td><code><?= e($log['action']) ?></code></td>
          <td class="small"><code><?= e($log['resource']) ?></code></td>
          <td class="small text-tr-muted"><?= e($log['summary']) ?></td>
        </tr>
        <?php endforeach; ?>
        <tr data-tr-empty-row class="d-none">
          <td colspan="6" class="text-center py-4 text-tr-muted">No audit log entries match this filter.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>
