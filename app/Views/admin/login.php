<section class="tr-card p-4">
  <div class="text-center mb-4">
    <div class="tr-brand-icon mx-auto mb-3" style="width: 48px; height: 48px;">
      <?= tr_icon('lock', 'tr-icon-lg') ?>
    </div>
    <span class="tr-badge tr-badge-warning mb-2"><?= tr_icon('shield', 'tr-icon') ?><span>Protected Factory Portal</span></span>
    <h1 class="h4 fw-bold mb-1">Admin Sign In</h1>
    <p class="small text-tr-muted mb-0">Authorized factory owner access only. First admin provisioned via one-time CLI setup script.</p>
  </div>

  <form method="post" action="index.php?page=admin/login" data-tr-validate-form novalidate>
    <?= tr_csrf_field() ?>

    <div class="mb-3">
      <label for="admin-email" class="form-label small fw-semibold">Admin Email</label>
      <input type="email" name="email" id="admin-email" class="form-control" required value="<?= e(tr_old('email')) ?>" placeholder="admin@truereward.local">
      <div class="invalid-feedback">Please enter your admin email address.</div>
    </div>

    <div class="mb-3">
      <label for="admin-password" class="form-label small fw-semibold">Password</label>
      <div class="input-group">
        <input type="password" name="password" id="admin-password" class="form-control" required placeholder="Enter admin password">
        <button class="btn btn-tr-outline" type="button" data-tr-toggle-password="#admin-password" aria-pressed="false">Show</button>
        <div class="invalid-feedback">Admin password is required.</div>
      </div>
    </div>

    <button type="submit" class="btn btn-tr-primary w-100 mb-3">Sign In to Admin Portal</button>
  </form>

  <div class="text-center border-top pt-3 small">
    <a href="<?= e(tr_url('auth/login')) ?>" class="text-tr-muted">Switch to Customer Sign In</a>
  </div>
</section>
