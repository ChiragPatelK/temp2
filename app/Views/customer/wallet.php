<?php $customer = $data['customer']; ?>
<section class="mb-3">
  <h1 class="h4 fw-bold mb-1">Points Wallet</h1>
  <p class="small text-tr-muted mb-0">Authoritative append-only points ledger showing every credit, bonus, debit, and refund.</p>
</section>

<section class="tr-card p-3 mb-3">
  <div class="row text-center g-2">
    <div class="col-4">
      <div class="small text-tr-muted">Available</div>
      <div class="h5 fw-bold text-tr-primary mb-0"><?= e(number_format($customer['available_points'])) ?></div>
    </div>
    <div class="col-4 border-start border-end" style="border-color: var(--tr-border) !important;">
      <div class="small text-tr-muted">Lifetime</div>
      <div class="h5 fw-bold mb-0"><?= e(number_format($customer['lifetime_points'])) ?></div>
    </div>
    <div class="col-4">
      <div class="small text-tr-muted">Redeemed</div>
      <div class="h5 fw-bold text-tr-muted mb-0"><?= e(number_format($customer['redeemed_points'])) ?></div>
    </div>
  </div>
</section>

<section class="tr-card p-3" data-tr-filter-table="#wallet-ledger-table">
  <div class="row g-2 mb-3">
    <div class="col-7">
      <label for="wallet-search" class="visually-hidden">Search transactions</label>
      <input type="search" id="wallet-search" class="form-control form-control-sm" placeholder="Search activity..." data-tr-search>
    </div>
    <div class="col-5">
      <label for="wallet-filter" class="visually-hidden">Filter transaction type</label>
      <select id="wallet-filter" class="form-select form-select-sm" data-tr-status-filter>
        <option value="all">All Types</option>
        <option value="credit">Credits</option>
        <option value="debit">Debits</option>
      </select>
    </div>
  </div>

  <div class="small text-tr-muted mb-2" data-tr-result-count></div>

  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0" id="wallet-ledger-table">
      <thead>
        <tr>
          <th scope="col">Activity</th>
          <th scope="col" class="text-end">Change</th>
        </tr>
      </thead>
      <tbody>
        <?php
        $typeLabels = [
            'claim_credit'      => 'Product Claim',
            'campaign_bonus'    => 'Campaign Bonus',
            'redemption_debit'  => 'Reward Redemption',
            'redemption_refund' => 'Redemption Refund',
            'claim_reversal'    => 'Claim Reversal',
            'admin_adjustment'  => 'Admin Adjustment',
        ];
        $rows = $ledgerRows ?? [];
        if (empty($rows)):
        ?>
        <tr>
          <td colspan="2" class="text-center py-4 small text-tr-muted">No wallet transactions yet. Scan or enter a product code to earn points.</td>
        </tr>
        <?php else: ?>
        <?php foreach ($rows as $row):
          $delta = (int)$row['points_delta'];
          $kind = $delta > 0 ? 'credit' : 'debit';
          $label = $typeLabels[$row['entry_type']] ?? ucfirst(str_replace('_', ' ', (string)$row['entry_type']));
        ?>
        <tr data-tr-row data-tr-status="<?= e($kind) ?>">
          <td>
            <div class="fw-semibold small"><?= e($label) ?></div>
            <div class="small text-tr-muted"><?= e($row['description']) ?></div>
            <div class="text-tr-muted" style="font-size: 0.72rem;"><?= e($row['created_at']) ?> &middot; Bal: <?= e(number_format((int)$row['balance_after'])) ?> pts</div>
          </td>
          <td class="text-end text-nowrap">
            <span class="fw-bold small <?= $delta > 0 ? 'text-tr-primary' : 'text-tr-danger' ?>">
              <?= $delta > 0 ? '+' : '' ?><?= e(number_format($delta)) ?> pts
            </span>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
        <tr data-tr-empty-row class="d-none">
          <td colspan="2" class="text-center py-4 small text-tr-muted">No matching wallet transactions found.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>
