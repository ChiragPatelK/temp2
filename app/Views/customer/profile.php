<?php $customer = $data['customer']; ?>
<section class="mb-3">
  <h1 class="h4 fw-bold mb-1">Profile &amp; Settings</h1>
  <p class="small text-tr-muted mb-0">Manage your account preferences and access loyalty sections.</p>
</section>

<section class="tr-card p-3 p-sm-4 mb-3">
  <h2 class="h6 fw-bold mb-3">Account Details</h2>
  <form data-tr-demo-form data-tr-demo-message="Profile settings validated (UI preview only — not persisted)." novalidate>
    <div class="mb-3">
      <label for="profile-name" class="form-label small fw-semibold">Full Name</label>
      <input type="text" id="profile-name" class="form-control" required value="<?= e($customer['full_name']) ?>">
      <div class="invalid-feedback">Full name is required.</div>
    </div>
    <div class="mb-3">
      <label for="profile-email" class="form-label small fw-semibold">Email Address</label>
      <input type="email" id="profile-email" class="form-control" required value="<?= e($customer['email']) ?>">
      <div class="invalid-feedback">Valid email is required.</div>
    </div>
    <div class="mb-3">
      <label for="profile-phone" class="form-label small fw-semibold">Phone Number</label>
      <input type="tel" id="profile-phone" class="form-control" value="<?= e($customer['phone']) ?>">
    </div>
    <button type="submit" class="btn btn-tr-primary w-100">Save Profile Preferences</button>
  </form>
</section>

<section class="tr-card-soft p-3 mb-3 small">
  <div class="fw-bold text-tr-primary mb-1 d-flex align-items-center gap-1">
    <?= tr_icon('shield', 'tr-icon') ?>
    <span>Location Privacy Commitment</span>
  </div>
  <p class="mb-0 text-tr-muted">TrueReward does not collect precise GPS or physical geolocation. Only keyed hashed IP metadata is used for rate limiting and abuse prevention.</p>
</section>

<section class="tr-card p-3 mb-3" aria-label="All customer portal sections">
  <h2 class="h6 fw-bold mb-2">More Loyalty Features</h2>
  <div class="d-grid gap-2">
    <a href="<?= e(tr_url('customer/wallet')) ?>" class="btn btn-tr-outline btn-sm justify-content-between">
      <span>Points Wallet &amp; Ledger</span><?= tr_icon('arrow-right', 'tr-icon') ?>
    </a>
    <a href="<?= e(tr_url('customer/redemptions')) ?>" class="btn btn-tr-outline btn-sm justify-content-between">
      <span>Redemption Status Tracking</span><?= tr_icon('arrow-right', 'tr-icon') ?>
    </a>
    <a href="<?= e(tr_url('customer/campaigns')) ?>" class="btn btn-tr-outline btn-sm justify-content-between">
      <span>Active Bonus Campaigns</span><?= tr_icon('arrow-right', 'tr-icon') ?>
    </a>
    <a href="<?= e(tr_url('customer/tiers')) ?>" class="btn btn-tr-outline btn-sm justify-content-between">
      <span>Membership Levels &amp; Progress</span><?= tr_icon('arrow-right', 'tr-icon') ?>
    </a>
    <a href="<?= e(tr_url('customer/badges-challenges')) ?>" class="btn btn-tr-outline btn-sm justify-content-between">
      <span>Badges &amp; Monthly Challenges</span><?= tr_icon('arrow-right', 'tr-icon') ?>
    </a>
    <a href="<?= e(tr_url('customer/feedback')) ?>" class="btn btn-tr-outline btn-sm justify-content-between">
      <span>Product Feedback &amp; Reviews</span><?= tr_icon('arrow-right', 'tr-icon') ?>
    </a>
    <form method="post" action="index.php?page=auth/logout" class="m-0">
      <?= tr_csrf_field() ?>
      <button type="submit" class="btn btn-tr-outline btn-sm text-tr-danger w-100">
        <span>Sign Out</span>
      </button>
    </form>
  </div>
</section>
