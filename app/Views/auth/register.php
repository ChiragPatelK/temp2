<?php $fieldErrors = $fieldErrors ?? []; ?>
<section class="tr-card p-4 p-sm-4">
  <div class="text-center mb-4">
    <div class="tr-brand-icon mx-auto mb-3" style="width: 48px; height: 48px;">
      <?= tr_icon('shield', 'tr-icon-lg') ?>
    </div>
    <h1 class="h4 fw-bold mb-1">Create Customer Account</h1>
    <p class="small text-tr-muted mb-0">Register to claim factory-issued packaging codes and redeem rewards.</p>
  </div>

  <form method="post" action="index.php?page=auth/register" data-tr-validate-form novalidate>
    <?= tr_csrf_field() ?>

    <div class="mb-3">
      <label for="reg-name" class="form-label fw-semibold small">Full Name</label>
      <input type="text" name="full_name" class="form-control <?= !empty($fieldErrors['full_name']) ? 'is-invalid' : '' ?>" id="reg-name" required minlength="2" maxlength="120" value="<?= e(tr_old('full_name')) ?>" placeholder="Amina Patel">
      <div class="invalid-feedback"><?= e($fieldErrors['full_name'] ?? 'Please enter your full name (at least 2 characters).') ?></div>
    </div>

    <div class="mb-3">
      <label for="reg-email" class="form-label fw-semibold small">Email Address</label>
      <input type="email" name="email" class="form-control <?= !empty($fieldErrors['email']) ? 'is-invalid' : '' ?>" id="reg-email" required maxlength="191" value="<?= e(tr_old('email')) ?>" placeholder="amina.patel@example.com">
      <div class="invalid-feedback"><?= e($fieldErrors['email'] ?? 'Please enter a valid email address.') ?></div>
    </div>

    <div class="mb-3">
      <label for="reg-phone" class="form-label fw-semibold small">Phone Number <span class="text-tr-muted fw-normal">(Optional)</span></label>
      <input type="tel" name="phone" class="form-control <?= !empty($fieldErrors['phone']) ? 'is-invalid' : '' ?>" id="reg-phone" maxlength="30" value="<?= e(tr_old('phone')) ?>" placeholder="+1 555-0148">
      <?php if (!empty($fieldErrors['phone'])): ?>
        <div class="invalid-feedback d-block"><?= e($fieldErrors['phone']) ?></div>
      <?php endif; ?>
    </div>

    <div class="mb-3">
      <label for="reg-password" class="form-label fw-semibold small">Password</label>
      <div class="input-group">
        <input type="password" name="password" class="form-control <?= !empty($fieldErrors['password']) ? 'is-invalid' : '' ?>" id="reg-password" required minlength="8" placeholder="Minimum 8 characters">
        <button class="btn btn-tr-outline" type="button" data-tr-toggle-password="#reg-password" aria-pressed="false">Show</button>
        <div class="invalid-feedback"><?= e($fieldErrors['password'] ?? 'Password must be at least 8 characters with letters and numbers.') ?></div>
      </div>
      <div class="form-text text-tr-muted">Use at least 8 characters with at least one letter and one number.</div>
    </div>

    <div class="mb-3">
      <label for="reg-password-confirm" class="form-label fw-semibold small">Confirm Password</label>
      <input type="password" name="password_confirm" class="form-control <?= !empty($fieldErrors['password_confirm']) ? 'is-invalid' : '' ?>" id="reg-password-confirm" required placeholder="Re-enter password">
      <div class="invalid-feedback"><?= e($fieldErrors['password_confirm'] ?? 'Passwords must match.') ?></div>
    </div>

    <div class="form-check mb-4">
      <input class="form-check-input <?= !empty($fieldErrors['terms']) ? 'is-invalid' : '' ?>" type="checkbox" name="terms" value="1" id="reg-terms" required style="width: 20px; height: 20px;">
      <label class="form-check-label small text-tr-muted ms-2" for="reg-terms">
        I agree to the TrueReward loyalty terms and understand no precise GPS location is collected.
      </label>
      <div class="invalid-feedback"><?= e($fieldErrors['terms'] ?? 'You must agree before registering.') ?></div>
    </div>

    <button type="submit" class="btn btn-tr-primary w-100 mb-3">Create Account</button>
  </form>

  <div class="text-center border-top pt-3">
    <span class="small text-tr-muted">Already registered?</span>
    <a href="<?= e(tr_url('auth/login')) ?>" class="small fw-semibold text-tr-primary ms-1">Sign in</a>
  </div>
</section>
