<section class="tr-card p-4 p-sm-4">
  <div class="text-center mb-4">
    <div class="tr-brand-icon mx-auto mb-3" style="width: 48px; height: 48px;">
      <?= tr_icon('shield', 'tr-icon-lg') ?>
    </div>
    <h1 class="h4 fw-bold mb-1">Welcome Back</h1>
    <p class="small text-tr-muted mb-0">Sign in to validate product codes, track your points, and claim rewards.</p>
  </div>

  <form data-tr-demo-form data-tr-demo-message="Sample login form validated. Session authentication will be implemented in Phase 3." novalidate>
    <div class="mb-3">
      <label for="login-email" class="form-label fw-semibold small">Email Address</label>
      <input type="email" class="form-control" id="login-email" required value="amina.patel@example.com" placeholder="you@example.com">
      <div class="invalid-feedback">Please enter a valid email address.</div>
    </div>

    <div class="mb-3">
      <label for="login-password" class="form-label fw-semibold small">Password</label>
      <div class="input-group">
        <input type="password" class="form-control" id="login-password" required minlength="6" placeholder="Enter your password">
        <button class="btn btn-tr-outline" type="button" data-tr-toggle-password="#login-password" aria-pressed="false">Show</button>
      </div>
      <div class="invalid-feedback">Please enter your password.</div>
    </div>

    <button type="submit" class="btn btn-tr-primary w-100 mb-3">Sign In</button>

    <a href="<?= e(tr_url('customer/dashboard')) ?>" class="btn btn-tr-outline w-100 mb-3">
      <?= tr_icon('arrow-right', 'tr-icon') ?>
      <span>Continue to Customer Dashboard Preview</span>
    </a>
  </form>

  <div class="d-flex justify-content-between align-items-center border-top pt-3 small">
    <a href="<?= e(tr_url('auth/register')) ?>" class="fw-semibold text-tr-primary">Create account</a>
    <a href="<?= e(tr_url('admin/login')) ?>" class="text-tr-muted">Admin Portal Login</a>
  </div>
</section>
