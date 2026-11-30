<?php
$rows = $auditResult['rows'] ?? [];
$total = (int)($auditResult['total'] ?? 0);
$curPage = (int)($auditResult['page'] ?? 1);
$totalPages = (int)($auditResult['total_pages'] ?? 1);
$f = $filters ?? ['role' => 'all', 'action' => 'all', 'date_from' => '', 'date_to' => '', 'search' => ''];
?>

<section class="tr-card-soft p-3 mb-4 small">
  <div class="fw-bold text-tr-primary mb-1 d-flex align-items-center gap-2">
    <?= tr_icon('shield', 'tr-icon') ?>
    <span>Immutable Audit &amp; Zero-Plaintext-Code Policy</span>
  </div>
  <p class="mb-0 text-tr-muted">Audit logs record product/batch updates, code generation/export/reprint/blocking, reward approvals/cancellations, points reversals, and fraud reviews using non-secret IDs and serial numbers only—never plaintext codes, passwords, or raw tokens.</p>
</section>

<section class="tr-card tr-table-card overflow-hidden">
  <form method="get" action="index.php" class="p-3 border-bottom row g-2 align-items-end">
    <input type="hidden" name="page" value="admin/audit-log">
    <div class="col-12 col-md-3">
      <label for="adm-audit-search" class="form-label small fw-semibold mb-1">Search</label>
      <input type="search" id="adm-audit-search" name="search" class="form-control form-control-sm" placeholder="Actor, action, resource..." value="<?= e($f['search']) ?>">
    </div>
    <div class="col-6 col-md-2">
      <label for="adm-audit-role" class="form-label small fw-semibold mb-1">Actor Role</label>
      <select id="adm-audit-role" name="role" class="form-select form-select-sm">
        <option value="all" <?= $f['role'] === 'all' ? 'selected' : '' ?>>All Roles</option>
        <option value="admin" <?= $f['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
        <option value="customer" <?= $f['role'] === 'customer' ? 'selected' : '' ?>>Customer</option>
        <option value="system" <?= $f['role'] === 'system' ? 'selected' : '' ?>>System</option>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label for="adm-audit-action" class="form-label small fw-semibold mb-1">Action</label>
      <select id="adm-audit-action" name="action" class="form-select form-select-sm">
        <option value="all">All Actions</option>
        <?php foreach ($distinctActions ?? [] as $act): ?>
          <option value="<?= e($act) ?>" <?= $f['action'] === $act ? 'selected' : '' ?>><?= e($act) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label for="adm-audit-from" class="form-label small fw-semibold mb-1">From</label>
      <input type="date" id="adm-audit-from" name="date_from" class="form-control form-control-sm" value="<?= e($f['date_from']) ?>">
    </div>
    <div class="col-6 col-md-2">
      <label for="adm-audit-to" class="form-label small fw-semibold mb-1">To</label>
      <input type="date" id="adm-audit-to" name="date_to" class="form-control form-control-sm" value="<?= e($f['date_to']) ?>">
    </div>
    <div class="col-12 col-md-1 d-grid">
      <button type="submit" class="btn btn-tr-primary btn-sm">Filter</button>
    </div>
  </form>

  <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center small text-tr-muted">
    <span><?= e(number_format($total)) ?> audit record<?= $total === 1 ? '' : 's' ?> found</span>
    <span>Page <?= e($curPage) ?> of <?= e($totalPages) ?></span>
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
          <th>Details</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
        <tr>
          <td colspan="6" class="text-center py-4 text-tr-muted">No audit log entries match these filters.</td>
        </tr>
        <?php else: ?>
        <?php foreach ($rows as $log): ?>
        <tr>
          <td class="small text-tr-muted text-nowrap"><?= e($log['created_at']) ?></td>
          <td class="small">
            <div class="fw-semibold"><?= e($log['actor_name'] ?: 'System') ?></div>
            <?php if (!empty($log['actor_email'])): ?>
              <div class="text-tr-muted"><?= e($log['actor_email']) ?></div>
            <?php endif; ?>
          </td>
          <td><span class="tr-badge tr-badge-neutral"><?= e(ucfirst((string)$log['actor_role'])) ?></span></td>
          <td><code><?= e($log['action']) ?></code></td>
          <td class="small"><code><?= e($log['resource_type']) ?><?= $log['resource_id'] ? '#' . e($log['resource_id']) : '' ?></code></td>
          <td class="small text-tr-muted" style="max-width: 320px; word-break: break-word;"><?= e($log['metadata_json'] ?: '—') ?></td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
  <div class="p-3 border-top d-flex justify-content-center">
    <nav aria-label="Audit log pagination">
      <ul class="pagination pagination-sm mb-0 flex-wrap">
        <?php for ($p = 1; $p <= $totalPages; $p++):
          $pUrl = tr_url('admin/audit-log', array_merge($f, ['p' => $p]));
        ?>
        <li class="page-item <?= $p === $curPage ? 'active' : '' ?>">
          <a class="page-link" href="<?= e($pUrl) ?>"><?= e($p) ?></a>
        </li>
        <?php endfor; ?>
      </ul>
    </nav>
  </div>
  <?php endif; ?>
</section>
