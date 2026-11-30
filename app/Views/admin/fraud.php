<section class="tr-card-amber p-3 mb-4 small">
  <div class="fw-bold mb-1 d-flex align-items-center gap-2">
    <?= tr_icon('alert', 'tr-icon') ?>
    <span>Human-in-the-Loop Review Policy</span>
  </div>
  <p class="mb-0 text-tr-muted">Suspicious velocity, repeated invalid guesses, and duplicate attempts are logged as <strong>Flagged</strong> for admin review—never automatically labelled as confirmed fraud.</p>
</section>

<section class="tr-card tr-table-card overflow-hidden" data-tr-filter-table="#admin-fraud-table">
  <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex flex-wrap gap-2 flex-grow-1">
      <div style="min-width: 220px;">
        <label for="adm-fraud-search" class="visually-hidden">Search fraud events</label>
        <input type="search" id="adm-fraud-search" class="form-control form-control-sm" placeholder="Search event type, customer, serial..." data-tr-search>
      </div>
      <div>
        <label for="adm-fraud-status" class="visually-hidden">Filter review status</label>
        <select id="adm-fraud-status" class="form-select form-select-sm" data-tr-status-filter>
          <option value="all">All Review Statuses</option>
          <option value="flagged">Flagged</option>
          <option value="under_review">Under Review</option>
          <option value="dismissed">Dismissed</option>
          <option value="confirmed_abuse">Confirmed Abuse</option>
        </select>
      </div>
    </div>
    <span class="small text-tr-muted" data-tr-result-count></span>
  </div>

  <div class="table-responsive">
    <table class="table" id="admin-fraud-table">
      <thead>
        <tr>
          <th>Event Type</th>
          <th>Severity</th>
          <th>Customer / Serial</th>
          <th>Details</th>
          <th>IP Hash</th>
          <th>Review Status</th>
          <th class="text-end">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($fraudEvents)): ?>
        <tr>
          <td colspan="7" class="text-center py-4 text-tr-muted">No suspicious activity events recorded yet.</td>
        </tr>
        <?php else: ?>
        <?php foreach ($fraudEvents as $ev): ?>
        <tr data-tr-row data-tr-status="<?= e($ev['review_status']) ?>">
          <td><code><?= e($ev['event_type']) ?></code><div class="small text-tr-muted"><?= e($ev['created_at']) ?></div></td>
          <td>
            <span class="tr-badge <?= $ev['severity'] === 'high' ? 'tr-badge-danger' : ($ev['severity'] === 'medium' ? 'tr-badge-warning' : 'tr-badge-neutral') ?>">
              <?= e(ucfirst((string)$ev['severity'])) ?>
            </span>
          </td>
          <td class="small">
            <div><?= e($ev['customer_name'] ?: 'Guest / Unknown') ?></div>
            <code><?= e($ev['code_serial'] ?: '—') ?></code>
          </td>
          <td class="small text-tr-muted"><?= e($ev['details_json'] ?: '—') ?></td>
          <td><code><?= e(substr((string)($ev['ip_hash'] ?? ''), 0, 12)) ?></code></td>
          <td><?= tr_status_badge($ev['review_status']) ?></td>
          <td class="text-end text-nowrap">
            <form method="post" action="index.php?page=admin/fraud/review" class="d-inline-flex gap-1 align-items-center">
              <?= tr_csrf_field() ?>
              <input type="hidden" name="event_id" value="<?= e($ev['id']) ?>">
              <select name="review_status" class="form-select form-select-sm" style="width: auto;" aria-label="Review decision">
                <option value="under_review" <?= $ev['review_status'] === 'under_review' ? 'selected' : '' ?>>Under Review</option>
                <option value="dismissed" <?= $ev['review_status'] === 'dismissed' ? 'selected' : '' ?>>Dismiss</option>
                <option value="confirmed_abuse" <?= $ev['review_status'] === 'confirmed_abuse' ? 'selected' : '' ?>>Confirm Abuse</option>
              </select>
              <input type="text" name="resolution_notes" class="form-control form-control-sm" style="width: 140px;" required placeholder="Review notes..." value="<?= e($ev['resolution_notes'] ?? '') ?>">
              <button type="submit" class="btn btn-tr-primary btn-sm">Save</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
        <tr data-tr-empty-row class="d-none">
          <td colspan="7" class="text-center py-4 text-tr-muted">No suspicious activity events match this filter.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>
