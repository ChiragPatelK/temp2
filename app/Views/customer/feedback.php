<?php
$claimsList = $eligibleClaims ?? [];
$reviewsList = $communityReviews ?? [];
?>
<section class="mb-3">
  <h1 class="h4 fw-bold mb-1">Product Feedback &amp; Reviews</h1>
  <p class="small text-tr-muted mb-0">Optional feedback is unlocked only for your verified product code claims (1 review per claim, no bonus points awarded).</p>
</section>

<section class="tr-card p-3 p-sm-4 mb-3">
  <h2 class="h6 fw-bold mb-3">Submit Verified Feedback</h2>
  <?php if (empty($claimsList)): ?>
    <p class="small text-tr-muted mb-0">You have no unreviewed verified product claims available. Claim a product code first to leave feedback.</p>
  <?php else: ?>
  <form method="post" action="index.php?page=customer/feedback">
    <?= tr_csrf_field() ?>
    <div class="mb-3">
      <label for="feedback-claim-select" class="form-label small fw-semibold">Select Verified Claim</label>
      <select id="feedback-claim-select" name="claim_id" class="form-select" required>
        <option value="">Choose a claimed product...</option>
        <?php foreach ($claimsList as $cl): ?>
          <option value="<?= e($cl['claim_id']) ?>"><?= e($cl['product_name']) ?> (Claim #<?= e($cl['claim_id']) ?> &middot; <?= e(substr((string)$cl['claimed_at'], 0, 10)) ?>)</option>
        <?php endforeach; ?>
      </select>
      <div class="invalid-feedback">Please select one of your verified product claims.</div>
    </div>

    <div class="mb-3">
      <span class="form-label small fw-semibold d-block">Rating</span>
      <input type="hidden" id="feedback-rating-value" name="rating" value="5">
      <div id="tr-rating-picker" class="d-flex gap-2 mb-1" role="group" aria-label="Select star rating">
        <?php for ($i = 1; $i <= 5; $i++): ?>
          <button type="button" class="btn btn-tr-amber btn-sm" data-rating="<?= $i ?>" aria-label="<?= $i ?> star<?= $i > 1 ? 's' : '' ?>">
            <?= tr_icon('star', 'tr-icon') ?>
          </button>
        <?php endfor; ?>
      </div>
      <div class="small text-tr-muted" id="feedback-rating-label">5 out of 5 stars selected</div>
    </div>

    <div class="mb-3">
      <label for="feedback-title" class="form-label small fw-semibold">Headline <span class="text-tr-muted fw-normal">(Optional)</span></label>
      <input type="text" id="feedback-title" name="title" class="form-control" maxlength="120" placeholder="Short summary of your experience">
    </div>

    <div class="mb-3">
      <label for="feedback-comment" class="form-label small fw-semibold">Review Comment <span class="text-tr-muted fw-normal">(Optional)</span></label>
      <textarea id="feedback-comment" name="comment" class="form-control" maxlength="1000" placeholder="Share product quality or packaging notes..."></textarea>
    </div>

    <button type="submit" class="btn btn-tr-primary w-100">Submit Optional Feedback</button>
  </form>
  <?php endif; ?>
</section>

<section aria-labelledby="community-reviews-heading">
  <h2 id="community-reviews-heading" class="h6 fw-bold mb-2">Recent Verified Reviews</h2>
  <?php if (empty($reviewsList)): ?>
    <section class="tr-card p-3 small text-tr-muted">No verified product reviews yet.</section>
  <?php else: ?>
    <?php foreach ($reviewsList as $fb): ?>
    <article class="tr-card p-3 mb-2">
      <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
        <div class="fw-bold small"><?= e($fb['product_name']) ?></div>
        <span class="tr-badge tr-badge-warning"><?= tr_icon('star', 'tr-icon') ?><span><?= e($fb['rating']) ?>/5</span></span>
      </div>
      <?php if (!empty($fb['title'])): ?>
        <div class="fw-semibold small mb-1"><?= e($fb['title']) ?></div>
      <?php endif; ?>
      <?php if (!empty($fb['comment'])): ?>
        <p class="small text-tr-muted mb-2"><?= e($fb['comment']) ?></p>
      <?php endif; ?>
      <div class="small text-tr-muted"><?= e($fb['customer_name']) ?> &middot; <?= e(substr((string)$fb['created_at'], 0, 10)) ?></div>
    </article>
    <?php endforeach; ?>
  <?php endif; ?>
</section>
