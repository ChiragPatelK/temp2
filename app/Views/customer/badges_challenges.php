<section class="mb-3">
  <h1 class="h4 fw-bold mb-1">Badges &amp; Monthly Challenges</h1>
  <p class="small text-tr-muted mb-0">Complete monthly goals and unlock achievement badges.</p>
</section>

<ul class="nav nav-pills mb-3 gap-2" id="gamificationTabs" role="tablist">
  <li class="nav-item" role="presentation">
    <button class="btn btn-tr-primary btn-sm active" id="challenges-tab" data-bs-toggle="tab" data-bs-target="#challenges-pane" type="button" role="tab" aria-selected="true">
      Monthly Challenges
    </button>
  </li>
  <li class="nav-item" role="presentation">
    <button class="btn btn-tr-outline btn-sm" id="badges-tab" data-bs-toggle="tab" data-bs-target="#badges-pane" type="button" role="tab" aria-selected="false">
      Achievement Badges
    </button>
  </li>
</ul>

<?php
$challengesList = $overview['challenges'] ?? [];
$badgesList = $overview['badges'] ?? [];
?>
<div class="tab-content">
  <div class="tab-pane fade show active" id="challenges-pane" role="tabpanel" aria-labelledby="challenges-tab">
    <?php if (empty($challengesList)): ?>
      <section class="tr-card p-4 text-center small text-tr-muted">No active monthly challenges right now.</section>
    <?php else: ?>
      <?php foreach ($challengesList as $ch):
        $pct = $ch['target'] > 0 ? (int)min(100, round(($ch['progress'] / $ch['target']) * 100)) : 0;
      ?>
      <article class="tr-card p-3 mb-3">
        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
          <div>
            <span class="tr-badge tr-badge-neutral mb-1"><?= e($ch['period']) ?></span>
            <?php if ($ch['status'] === 'rewarded'): ?>
              <span class="tr-badge tr-badge-success mb-1">Completed</span>
            <?php endif; ?>
            <h2 class="h6 fw-bold mb-1"><?= e($ch['title']) ?></h2>
          </div>
          <span class="tr-badge tr-badge-warning">+<?= e($ch['bonus']) ?> pts</span>
        </div>
        <p class="small text-tr-muted mb-2"><?= e($ch['description']) ?></p>
        <div class="d-flex justify-content-between small mb-1">
          <span class="text-tr-muted">Progress</span>
          <span class="fw-semibold"><?= e($ch['progress']) ?> / <?= e($ch['target']) ?></span>
        </div>
        <div class="tr-progress" role="progressbar" aria-valuenow="<?= e($pct) ?>" aria-valuemin="0" aria-valuemax="100">
          <div class="tr-progress-bar" style="width: <?= e($pct) ?>%;"></div>
        </div>
      </article>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <div class="tab-pane fade" id="badges-pane" role="tabpanel" aria-labelledby="badges-tab">
    <?php foreach ($badgesList as $b): ?>
    <article class="tr-card p-3 mb-2 d-flex align-items-start gap-3">
      <div class="tr-brand-icon flex-shrink-0 <?= $b['earned'] ? '' : 'bg-secondary bg-opacity-25 text-dark' ?>">
        <?= tr_icon('award', 'tr-icon') ?>
      </div>
      <div class="flex-grow-1">
        <div class="d-flex justify-content-between align-items-center gap-2">
          <h2 class="h6 fw-bold mb-0"><?= e($b['name']) ?></h2>
          <?php if ($b['earned']): ?>
            <span class="tr-badge tr-badge-success"><?= tr_icon('check', 'tr-icon') ?><span>Earned</span></span>
          <?php else: ?>
            <span class="tr-badge tr-badge-neutral"><?= e($b['progress']) ?></span>
          <?php endif; ?>
        </div>
        <p class="small text-tr-muted mb-0 mt-1"><?= e($b['description']) ?></p>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
</div>
