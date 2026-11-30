<section class="mb-3">
  <h1 class="h4 fw-bold mb-1">Smart Bonus Campaigns</h1>
  <p class="small text-tr-muted mb-0">Earn extra points on eligible products during promotional windows.</p>
</section>

<section class="tr-card-soft p-3 mb-3 small">
  <div class="fw-bold text-tr-primary mb-1 d-flex align-items-center gap-1">
    <?= tr_icon('megaphone', 'tr-icon') ?>
    <span>Single-Campaign Policy</span>
  </div>
  <p class="mb-0 text-tr-muted">By default, at most one eligible campaign applies per product code claim (selected by highest campaign priority).</p>
</section>

<?php foreach ($data['campaigns'] as $camp): ?>
<article class="tr-card p-3 mb-3">
  <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
    <div>
      <h2 class="h6 fw-bold mb-1"><?= e($camp['name']) ?></h2>
      <span class="tr-badge tr-badge-warning"><?= tr_icon('star', 'tr-icon') ?><span><?= e($camp['value']) ?></span></span>
    </div>
    <?= tr_status_badge($camp['status']) ?>
  </div>
  <p class="small text-tr-muted mb-2"><strong>Eligible Products:</strong> <?= e($camp['products']) ?></p>
  <div class="d-flex justify-content-between small text-tr-muted border-top pt-2">
    <span><?= e($camp['window']) ?></span>
    <span>Cap: <?= e($camp['cap']) ?></span>
  </div>
</article>
<?php endforeach; ?>
