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
        <?php if (empty($feedbackRows)): ?>
        <tr>
          <td colspan="7" class="text-center py-4 text-tr-muted">No verified product feedback submitted yet.</td>
        </tr>
        <?php else: ?>
        <?php foreach ($feedbackRows as $fb):
          $visKey = !empty($fb['is_visible']) ? 'visible' : 'hidden';
        ?>
        <tr data-tr-row data-tr-status="<?= e($visKey) ?>">
          <td><div class="fw-semibold"><?= e($fb['product_name']) ?></div><code>Claim #<?= e($fb['product_claim_id']) ?></code></td>
          <td class="small"><?= e($fb['customer_name']) ?></td>
          <td><span class="tr-badge tr-badge-warning"><?= tr_icon('star', 'tr-icon') ?><span><?= e($fb['rating']) ?>/5</span></span></td>
          <td class="small"><div class="fw-semibold"><?= e($fb['title'] ?: '—') ?></div><div class="text-tr-muted"><?= e($fb['comment'] ?: '') ?></div></td>
          <td class="small text-tr-muted"><?= e(substr((string)$fb['created_at'], 0, 10)) ?></td>
          <td><?= tr_status_badge($visKey) ?></td>
          <td class="text-end text-nowrap">
            <form method="post" action="index.php?page=admin/feedback/toggle" class="d-inline">
              <?= tr_csrf_field() ?>
              <input type="hidden" name="feedback_id" value="<?= e($fb['id']) ?>">
              <button type="submit" class="btn btn-tr-outline btn-sm">
                <?= $visKey === 'visible' ? 'Hide' : 'Restore' ?>
              </button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
        <tr data-tr-empty-row class="d-none">
          <td colspan="7" class="text-center py-4 text-tr-muted">No product feedback matches this filter.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>
