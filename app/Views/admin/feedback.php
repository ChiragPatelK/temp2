<section class="tr-card tr-table-card overflow-hidden" data-tr-filter-table="#admin-feedback-table">
  <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="d-flex flex-wrap gap-2 flex-grow-1">
      <div style="min-width: 220px;">
        <label for="adm-fb-search" class="visually-hidden">Search reviews</label>
        <input type="search" id="adm-fb-search" class="form-control form-control-sm" placeholder="Search product, customer, comment..." data-tr-search>
      </div>
      <div>
        <label for="adm-fb-status" class="visually-hidden">Filter visibility</label>
        <select id="adm-fb-status" class="form-select form-select-sm" data-tr-status-filter>
          <option value="all">All Visibility</option>
          <option value="visible">Visible</option>
          <option value="hidden">Hidden</option>
        </select>
      </div>
    </div>
    <span class="small text-tr-muted" data-tr-result-count></span>
  </div>

  <div class="table-responsive">
    <table class="table" id="admin-feedback-table">
      <thead>
        <tr>
          <th>Product &amp; Verified Claim</th>
          <th>Customer</th>
          <th>Rating</th>
          <th>Review</th>
          <th>Date</th>
          <th>Visibility</th>
          <th class="text-end">Moderation</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($data['feedback'] as $fb): ?>
        <tr data-tr-row data-tr-status="<?= e($fb['status']) ?>">
          <td><div class="fw-semibold"><?= e($fb['product']) ?></div><code><?= e($fb['claim_ref']) ?></code></td>
          <td class="small"><?= e($fb['customer']) ?></td>
          <td><span class="tr-badge tr-badge-warning"><?= tr_icon('star', 'tr-icon') ?><span><?= e($fb['rating']) ?>/5</span></span></td>
          <td class="small"><div class="fw-semibold"><?= e($fb['title']) ?></div><div class="text-tr-muted"><?= e($fb['comment']) ?></div></td>
          <td class="small text-tr-muted"><?= e($fb['date']) ?></td>
          <td><?= tr_status_badge($fb['status']) ?></td>
          <td class="text-end text-nowrap">
            <button type="button" class="btn btn-tr-outline btn-sm" data-bs-toggle="modal" data-bs-target="#feedbackModModal">
              <?= $fb['status'] === 'visible' ? 'Hide' : 'Restore' ?>
            </button>
          </td>
        </tr>
        <?php endforeach; ?>
        <tr data-tr-empty-row class="d-none">
          <td colspan="7" class="text-center py-4 text-tr-muted">No product feedback matches this filter.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>

<!-- Moderation Modal -->
<div class="modal fade" id="feedbackModModal" tabindex="-1" aria-labelledby="feedbackModModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 16px;">
      <div class="modal-header">
        <h2 class="modal-title h5 fw-bold" id="feedbackModModalLabel">Toggle Review Visibility</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body small text-tr-muted">
        Admins can moderate abusive or off-topic reviews via <code>product_feedback.is_visible</code> while preserving the verified claim link.
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-tr-outline btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-tr-primary btn-sm" data-bs-dismiss="modal">Confirm Preview</button>
      </div>
    </div>
  </div>
</div>
