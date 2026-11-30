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
        <?php foreach ($data['fraud_events'] as $ev): ?>
        <tr data-tr-row data-tr-status="<?= e($ev['status']) ?>">
          <td><code><?= e($ev['type']) ?></code><div class="small text-tr-muted"><?= e($ev['created_at']) ?></div></td>
          <td>
            <span class="tr-badge <?= $ev['severity'] === 'high' ? 'tr-badge-danger' : ($ev['severity'] === 'medium' ? 'tr-badge-warning' : 'tr-badge-neutral') ?>">
              <?= e(ucfirst($ev['severity'])) ?>
            </span>
          </td>
          <td class="small"><div><?= e($ev['customer']) ?></div><code><?= e($ev['serial']) ?></code></td>
          <td class="small text-tr-muted"><?= e($ev['summary']) ?></td>
          <td><code><?= e($ev['ip_hash']) ?></code></td>
          <td><?= tr_status_badge($ev['status']) ?></td>
          <td class="text-end text-nowrap">
            <button type="button" class="btn btn-tr-primary btn-sm" data-bs-toggle="modal" data-bs-target="#fraudReviewModal">Review</button>
          </td>
        </tr>
        <?php endforeach; ?>
        <tr data-tr-empty-row class="d-none">
          <td colspan="7" class="text-center py-4 text-tr-muted">No suspicious activity events match this filter.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>

<!-- Fraud Review Modal -->
<div class="modal fade" id="fraudReviewModal" tabindex="-1" aria-labelledby="fraudReviewModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 16px;">
      <div class="modal-header">
        <h2 class="modal-title h5 fw-bold" id="fraudReviewModalLabel">Review Flagged Activity</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form data-tr-demo-form data-tr-demo-message="Fraud review decision validated (Phase 2 preview only)." novalidate>
        <div class="modal-body">
          <div class="mb-3">
            <label for="fraud-decision" class="form-label small fw-semibold">Resolution Status</label>
            <select id="fraud-decision" class="form-select" required>
              <option value="under_review">Mark Under Review</option>
              <option value="dismissed">Dismiss (False Positive)</option>
              <option value="confirmed_abuse">Confirm Abuse &amp; Reverse / Suspend</option>
            </select>
          </div>
          <div class="mb-3">
            <label for="fraud-notes" class="form-label small fw-semibold">Resolution Notes</label>
            <textarea id="fraud-notes" class="form-control" required placeholder="Document review findings for audit_logs..."></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-tr-primary btn-sm">Save Review Preview</button>
        </div>
      </form>
    </div>
  </div>
</div>
