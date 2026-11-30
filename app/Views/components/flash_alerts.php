<?php if (!empty($flashSuccess)): ?>
  <div class="tr-card-soft p-3 mb-3 small d-flex align-items-start gap-2" role="status" aria-live="polite">
    <?= tr_icon('check-circle', 'tr-icon text-tr-primary') ?>
    <div class="fw-medium text-tr-primary"><?= e($flashSuccess) ?></div>
  </div>
<?php endif; ?>

<?php if (!empty($flashError)): ?>
  <div class="alert border-0 p-3 mb-3 small d-flex align-items-start gap-2" style="background-color: var(--tr-danger-soft); color: var(--tr-danger); border-radius: 12px;" role="alert" aria-live="assertive">
    <?= tr_icon('alert', 'tr-icon') ?>
    <div class="fw-medium"><?= e($flashError) ?></div>
  </div>
<?php endif; ?>
