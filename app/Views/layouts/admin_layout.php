<?php
$adminNav = [
    ['id' => 'dashboard', 'page' => 'admin/dashboard', 'icon' => 'chart',     'label' => 'Dashboard'],
    ['id' => 'products',  'page' => 'admin/products',  'icon' => 'box',       'label' => 'Products & Batches'],
    ['id' => 'codes',     'page' => 'admin/codes',     'icon' => 'qr',        'label' => 'Codes'],
    ['id' => 'rewards',   'page' => 'admin/rewards',   'icon' => 'gift',      'label' => 'Rewards'],
    ['id' => 'campaigns', 'page' => 'admin/campaigns', 'icon' => 'megaphone', 'label' => 'Campaigns'],
    ['id' => 'customers', 'page' => 'admin/customers', 'icon' => 'users',     'label' => 'Customers'],
    ['id' => 'fraud',     'page' => 'admin/fraud',     'icon' => 'alert',     'label' => 'Fraud Queue'],
    ['id' => 'feedback',  'page' => 'admin/feedback',  'icon' => 'chat',      'label' => 'Feedback'],
    ['id' => 'audit',     'page' => 'admin/audit-log', 'icon' => 'file-text', 'label' => 'Audit Log'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle ?? 'Admin Portal') ?> — TrueReward Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="assets/css/truereward.css" rel="stylesheet">
</head>
<body>
  <a class="tr-skip-link" href="#main-content">Skip to main content</a>

  <div class="tr-demo-banner d-flex justify-content-between align-items-center px-3">
    <span>Authenticated Admin Session &middot; Operational tables &amp; charts use Phase 2 sample data until Phases 4&ndash;6</span>
    <form method="post" action="index.php?page=auth/logout" class="m-0">
      <?= tr_csrf_field() ?>
      <button type="submit" class="btn btn-link btn-sm p-0 text-warning fw-semibold text-decoration-none" style="min-height: 24px; font-size: 0.78rem;">Sign Out</button>
    </form>
  </div>

  <div class="tr-admin-wrapper">
    <!-- Persistent Desktop Sidebar -->
    <aside class="tr-admin-sidebar d-none d-lg-flex" aria-label="Admin sidebar navigation">
      <a class="tr-brand-mark mb-4 px-2" href="<?= e(tr_url('admin/dashboard')) ?>">
        <span class="tr-brand-icon"><?= tr_icon('shield', 'tr-icon') ?></span>
        <div>
          <div class="lh-1">TrueReward</div>
          <small class="text-tr-muted fw-medium" style="font-size: 0.72rem;">Factory Owner Portal</small>
        </div>
      </a>

      <nav class="flex-grow-1" aria-label="Admin primary navigation">
        <?php foreach ($adminNav as $item):
          $isActive = ($activeNav ?? 'dashboard') === $item['id'];
        ?>
          <a href="<?= e(tr_url($item['page'])) ?>"
             class="tr-admin-nav-link <?= $isActive ? 'active' : '' ?>"
             <?= $isActive ? 'aria-current="page"' : '' ?>>
            <?= tr_icon($item['icon'], 'tr-icon') ?>
            <span><?= e($item['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </nav>

      <div class="border-top pt-3 mt-3 px-2">
        <div class="small fw-semibold"><?= e($authUser['full_name'] ?? 'Factory Owner') ?></div>
        <div class="small text-tr-muted mb-2"><?= e($authUser['email'] ?? 'admin@truereward.local') ?></div>
        <form method="post" action="index.php?page=auth/logout" class="m-0">
          <?= tr_csrf_field() ?>
          <button type="submit" class="btn btn-tr-outline btn-sm w-100">
            <?= tr_icon('lock', 'tr-icon') ?>
            <span>Sign Out</span>
          </button>
        </form>
      </div>
    </aside>

    <!-- Tablet/Mobile Offcanvas Sidebar -->
    <div class="offcanvas offcanvas-start d-lg-none" tabindex="-1" id="adminOffcanvas" aria-labelledby="adminOffcanvasLabel">
      <div class="offcanvas-header border-bottom">
        <h2 class="offcanvas-title h6 fw-bold mb-0" id="adminOffcanvasLabel">TrueReward Admin</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close navigation menu"></button>
      </div>
      <div class="offcanvas-body">
        <nav aria-label="Admin tablet navigation">
          <?php foreach ($adminNav as $item):
            $isActive = ($activeNav ?? 'dashboard') === $item['id'];
          ?>
            <a href="<?= e(tr_url($item['page'])) ?>"
               class="tr-admin-nav-link <?= $isActive ? 'active' : '' ?>"
               <?= $isActive ? 'aria-current="page"' : '' ?>>
              <?= tr_icon($item['icon'], 'tr-icon') ?>
              <span><?= e($item['label']) ?></span>
            </a>
          <?php endforeach; ?>
        </nav>
      </div>
    </div>

    <div class="tr-admin-main">
      <header class="tr-admin-topbar">
        <div class="d-flex align-items-center gap-3">
          <button class="btn btn-tr-outline btn-sm d-lg-none" type="button"
                  data-bs-toggle="offcanvas" data-bs-target="#adminOffcanvas"
                  aria-controls="adminOffcanvas" aria-label="Open admin navigation">
            <?= tr_icon('menu', 'tr-icon') ?>
            <span>Menu</span>
          </button>
          <div>
            <h1 class="h5 fw-bold mb-0"><?= e($pageTitle ?? 'Dashboard') ?></h1>
            <?php if (!empty($pageSubtitle)): ?>
              <p class="small text-tr-muted mb-0"><?= e($pageSubtitle) ?></p>
            <?php endif; ?>
          </div>
        </div>
        <div class="d-flex align-items-center gap-2">
          <span class="tr-badge tr-badge-success d-none d-sm-inline-flex">
            <?= tr_icon('shield', 'tr-icon') ?>
            <span>Role: Admin</span>
          </span>
        </div>
      </header>

      <main id="main-content" class="tr-admin-content" tabindex="-1">
        <div id="tr-toast-region" aria-live="polite"></div>
        <?php require TR_BASE_PATH . '/app/Views/components/flash_alerts.php'; ?>
        <?= $content ?? '' ?>
      </main>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <?php if (!empty($loadCharts)): ?>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
  <?php endif; ?>
  <script src="assets/js/truereward.js"></script>
</body>
</html>
