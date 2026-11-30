<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle ?? 'Sign In') ?> — TrueReward</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="assets/css/truereward.css" rel="stylesheet">
</head>
<body>
  <a class="tr-skip-link" href="#main-content">Skip to main content</a>

  <div class="tr-demo-banner text-center">
    <span>TrueReward &mdash; Secure Authentication (Phase 3)</span>
    <span class="mx-2">|</span>
    <a href="<?= e(tr_url('auth/login')) ?>">Customer Sign In</a>
    <span class="mx-1">&middot;</span>
    <a href="<?= e(tr_url('admin/login')) ?>">Admin Sign In</a>
  </div>

  <main id="main-content" class="tr-auth-shell" tabindex="-1">
    <div class="tr-auth-card">
      <div id="tr-toast-region" aria-live="polite"></div>
      <?php require TR_BASE_PATH . '/app/Views/components/flash_alerts.php'; ?>
      <?= $content ?? '' ?>
    </div>
  </main>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="assets/js/truereward.js"></script>
</body>
</html>
