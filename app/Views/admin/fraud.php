<section class="tr-card-amber p-3 mb-4 small">
  <div class="fw-bold mb-1 d-flex align-items-center gap-2">
    <?= tr_icon('alert', 'tr-icon') ?>
    <span>Human-in-the-Loop Review Policy</span>
  </div>
  <p class="mb-0 text-tr-muted">Suspicious velocity, repeated invalid guesses, and duplicate attempts are logged as <strong>Flagged</strong> for admin review—never automatically labelled as confirmed fraud.</p>
</section>

<?php $f = $filters ?? ['event_type' => 'all', 'review_status' => 'all', 'date_from' => '', 'date_to' => '']; ?>
<section class="tr-card tr-table-card overflow-hidden" data-tr-filter-table="#admin-fraud-table">
  <form method="get" action="index.php" class="p-3 border-bottom row g-2 align-items-end">
    <input type="hidden" name="page" value="admin/fraud">
    <div class="col-12 col-sm-6 col-md-3">
      <label for="adm-fraud-type" class="form-label small fw-semibold mb-1">Event Type</label>
      <select id="adm-fraud-type" name="event_type" class="form-select form-select-sm">
        <option value="all" <?= $f['event_type'] === 'all' ? 'selected' : '' ?>>All Event Types</option>
        <?php foreach (['invalid_code_attempt','duplicate_claim_attempt','rate_limit_exceeded','blocked_code_attempt','recalled_batch_attempt','velocity_anomaly','multi_account_pattern'] as $et): ?>
          <option value="<?= e($et) ?>" <?= $f['event_type'] === $et ? 'selected' : '' ?>><?= e($et) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-sm-6 col-md-2">
      <label for="adm-fraud-status" class="form-label small fw-semibold mb-1">Review Status</label>
      <select id="adm-fraud-status" name="review_status" class="form-select form-select-sm" data-tr-status-filter>
        <option value="all" <?= $f['review_status'] === 'all' ? 'selected' : '' ?>>All Statuses</option>
        <option value="flagged" <?= $f['review_status'] === 'flagged' ? 'selected' : '' ?>>Flagged</option>
        <option value="under_review" <?= $f['review_status'] === 'under_review' ? 'selected' : '' ?>>Under Review</option>
        <option value="dismissed" <?= $f['review_status'] === 'dismissed' ? 'selected' : '' ?>>Dismissed</option>
        <option value="confirmed_abuse" <?= $f['review_status'] === 'confirmed_abuse' ? 'selected' : '' ?>>Confirmed Abuse</option>
      </select>
    </div>
    <div class="col-6 col-sm-4 col-md-2">
      <label for="adm-fraud-from" class="form-label small fw-semibold mb-1">From</label>
      <input type="date" id="adm-fraud-from" name="date_from" class="form-control form-control-sm" value="<?= e($f['date_from']) ?>">
    </div>
    <div class="col-6 col-sm-4 col-md-2">
      <label for="adm-fraud-to" class="form-label small fw-semibold mb-1">To</label>
      <input type="date" id="adm-fraud-to" name="date_to" class="form-control form-control-sm" value="<?= e($f['date_to']) ?>">
    </div>
    <div class="col-6 col-sm-4 col-md-3 d-flex gap-2 align-items-center">
      <button type="submit" class="btn btn-tr-primary btn-sm flex-grow-1">Apply</button>
      <input type="search" id="adm-fraud-search" class="form-control form-control-sm" placeholder="Quick filter..." data-tr-search aria-label="Quick search fraud events">
    </div>
  </form>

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
          <td class="text-end">
            <form method="post" action="index.php?page=admin/fraud/review" class="d-flex flex-wrap gap-1 justify-content-end align-items-center">
              <?= tr_csrf_field() ?>
              <input type="hidden" name="event_id" value="<?= e($ev['id']) ?>">
              <select name="review_status" class="form-select form-select-sm" style="width: auto; min-width: 130px;" aria-label="Review decision">
                <option value="under_review" <?= $ev['review_status'] === 'under_review' ? 'selected' : '' ?>>Under Review</option>
                <option value="dismissed" <?= $ev['review_status'] === 'dismissed' ? 'selected' : '' ?>>Dismiss</option>
                <option value="confirmed_abuse" <?= $ev['review_status'] === 'confirmed_abuse' ? 'selected' : '' ?>>Confirm Abuse</option>
              </select>
              <input type="text" name="resolution_notes" class="form-control form-control-sm" style="min-width: 140px; max-width: 190px;" required placeholder="Review notes..." value="<?= e($ev['resolution_notes'] ?? '') ?>">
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
