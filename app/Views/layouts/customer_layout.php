<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle ?? 'TrueReward') ?> — TrueReward</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="assets/css/truereward.css" rel="stylesheet">
</head>
<body class="tr-customer-body">
  <a class="tr-skip-link" href="#main-content">Skip to main content</a>

  <div class="tr-demo-banner d-flex justify-content-between align-items-center px-3">
    <span>Signed in as <?= e($authUser['full_name'] ?? 'Customer') ?> &middot; Loyalty metrics below are Phase 2 sample data</span>
    <form method="post" action="index.php?page=auth/logout" class="m-0">
      <?= tr_csrf_field() ?>
      <button type="submit" class="btn btn-link btn-sm p-0 text-warning fw-semibold text-decoration-none" style="min-height: 24px; font-size: 0.78rem;">Sign Out</button>
    </form>
  </div>

  <header class="tr-customer-topbar">
    <div class="tr-customer-topbar-inner">
      <a class="tr-brand-mark" href="<?= e(tr_url('customer/dashboard')) ?>">
        <span class="tr-brand-icon"><?= tr_icon('shield', 'tr-icon') ?></span>
        <span>TrueReward</span>
      </a>
      <div class="d-flex align-items-center gap-2">
        <a href="<?= e(tr_url('customer/wallet')) ?>" class="tr-badge tr-badge-success text-decoration-none" aria-label="Available points balance: <?= e($data['customer']['available_points']) ?> points">
          <?= tr_icon('wallet', 'tr-icon') ?>
          <span><?= e(number_format($data['customer']['available_points'])) ?> pts</span>
        </a>
        <a href="<?= e(tr_url('customer/tiers')) ?>" class="tr-badge tr-badge-warning text-decoration-none">
          <?= tr_icon('award', 'tr-icon') ?>
          <span><?= e($data['customer']['tier']['name']) ?></span>
        </a>
      </div>
    </div>
  </header>

  <main id="main-content" class="tr-customer-container" tabindex="-1">
    <div id="tr-toast-region" aria-live="polite"></div>
    <?php require TR_BASE_PATH . '/app/Views/components/flash_alerts.php'; ?>
    <?= $content ?? '' ?>
  </main>

  <nav class="tr-bottom-nav" aria-label="Customer primary navigation">
    <div class="tr-bottom-nav-inner">
      <?php
      $navItems = [
          ['id' => 'home',    'page' => 'customer/dashboard', 'icon' => 'home', 'label' => 'Home'],
          ['id' => 'scan',    'page' => 'customer/scan',      'icon' => 'qr',   'label' => 'Scan'],
          ['id' => 'rewards', 'page' => 'customer/rewards',   'icon' => 'gift', 'label' => 'Rewards'],
          ['id' => 'profile', 'page' => 'customer/profile',   'icon' => 'user', 'label' => 'Profile'],
      ];
      foreach ($navItems as $item):
          $isActive = ($activeNav ?? 'home') === $item['id'];
      ?>
      <a href="<?= e(tr_url($item['page'])) ?>"
         class="tr-bottom-nav-link <?= $isActive ? 'active' : '' ?>"
         <?= $isActive ? 'aria-current="page"' : '' ?>>
        <?= tr_icon($item['icon'], 'tr-icon-lg') ?>
        <span><?= e($item['label']) ?></span>
      </a>
      <?php endforeach; ?>
    </div>
  </nav>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <?php if (!empty($loadQrScanner)): ?>
  <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
  <?php endif; ?>
  <script src="assets/js/truereward.js"></script>
</body>
</html>
