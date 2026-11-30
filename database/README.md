# Database Documentation (`database/`)

This directory contains the MySQL/MariaDB relational schema and demonstration seed data for the **Smart Loyalty & Product Authenticity Management System (TrueReward)**.

## Files

- `schema.sql` — Creates the `truereward` database and all 21 InnoDB tables, foreign keys, unique constraints, indexes, and check constraints.
- `seed.sql` — Inserts non-sensitive demonstration data: membership tiers, factory products, production batches, rewards, smart bonus campaigns, achievement badges, and monthly challenges.

## Environment Compatibility

Designed and verified against the XAMPP Windows database target:
- **Engine**: InnoDB
- **Character Set / Collation**: `utf8mb4` / `utf8mb4_unicode_ci` (with `ascii_bin` on hexadecimal HMAC digests and ASCII scope keys)
- **Target DBMS**: MariaDB 10.4+ (XAMPP default) and MySQL 8.0+

## Import Instructions (XAMPP)

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Import `schema.sql` first, then `seed.sql`:

   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root < database\schema.sql
   C:\xampp\mysql\bin\mysql.exe -u root < database\seed.sql
   ```

   Alternatively, use **phpMyAdmin** (`http://localhost/phpmyadmin`) to import `database/schema.sql` followed by `database/seed.sql`.

## Security & Seeding Policy

- **No hardcoded credentials or secrets**: `seed.sql` intentionally omits `users` and `product_codes` rows.
- **First Admin User**: Created via the secure one-time setup script planned for Phase 3 (`scripts/setup_admin.php`), which hashes the password with `password_hash(..., PASSWORD_DEFAULT)` and validates `ADMIN_SETUP_TOKEN` from `.env`.
- **Product Codes**: Generated via the Phase 4 admin batch generator using environment keys (`CODE_HMAC_KEY` and `CODE_ENCRYPTION_KEY`) so every stored `code_hmac` and `code_ciphertext` matches the active `.env` secrets.

## Points Ledger & Balance Reconciliation

`points_ledger` is the **authoritative append-only source of truth** for customer loyalty points. There is no independently editable customer wallet balance column.

- **Available points balance**:
  ```sql
  SELECT COALESCE(SUM(points_delta), 0) AS available_balance
  FROM points_ledger
  WHERE user_id = ?;
  ```
- **Lifetime points earned** (used to compute membership tier progression and reconcile `customer_memberships.lifetime_points_cache`):
  ```sql
  SELECT GREATEST(COALESCE(SUM(points_delta), 0), 0) AS lifetime_points
  FROM points_ledger
  WHERE user_id = ?
    AND entry_type IN ('claim_base', 'campaign_bonus', 'challenge_reward', 'claim_reversal');
  ```
  - `redemption_debit` and `redemption_refund` entries are excluded so spending points on rewards never demotes a customer's membership tier.
  - `claim_reversal` entries (negative `points_delta`) are included so reversed or invalidated claims deduct from lifetime tier points and trigger tier re-evaluation rather than leaving tier points inflated.
  - `admin_adjustment` entries are excluded from tier-qualifying lifetime points by default (affecting spendable wallet balance only).
- **Reconciliation check**: An admin reconciliation query or script compares `customer_memberships.lifetime_points_cache` against the `points_ledger` lifetime query above and confirms `customer_memberships.tier_id` matches the highest active tier `<= lifetime_points`.
- **Negative Balance Policy**: Normal customer actions (`RewardService::redeem`) can never push `SUM(points_delta)` below `0`. However, an administrative `claim_reversal` (or negative `admin_adjustment`) **can** place an account into a temporary negative balance (e.g., `30 - 150 = -120`) if the invalidated claim's points were already spent. While `SUM(points_delta) < 0`, redemptions are blocked, subsequent valid earnings pay down the negative balance first, `lifetime_points_cache` floors at `0`, and the event is flagged in `fraud_events` and `audit_logs`.

## Optional Points Expiry & Allocation Model

Points expiry is **disabled by default** (`POINTS_EXPIRY_DAYS=0`). To support enabling expiry as a future policy without losing partial-spend accuracy:

- **`points_ledger.expires_at`** (`DATETIME NULL DEFAULT NULL`, indexed via `idx_points_ledger_user_expiry` on `(user_id, expires_at, created_at)`): Populated on eligible earning entries (`claim_base`, `campaign_bonus`, `challenge_reward`, and positive `admin_adjustment` when configured) only when `POINTS_EXPIRY_DAYS > 0`. Remains `NULL` when expiry is disabled.
- **`points_ledger.entry_type = 'points_expiry'`**: Append-only negative ledger entry recorded when unconsumed points from an expired credit batch are written off.
- **`points_ledger_allocations`**: Connects each outgoing/debit ledger entry (`debit_ledger_id` for `redemption_debit`, `claim_reversal`, `points_expiry`, or negative `admin_adjustment`) to the positive earning entries (`credit_ledger_id`) it consumes, with `allocated_points > 0`, `debit_ledger_id <> credit_ledger_id`, and `UNIQUE (debit_ledger_id, credit_ledger_id)`.

### Partial-Consumption, Reversal & Allocation Integrity

1. **FIFO Allocation for Normal Redemptions & Expiry (Unchanged)**:
   - When a customer redeems points (`redemption_debit`) or an expiry sweep writes off expired points (`points_expiry`), debit points are allocated across open positive earning rows (`points_delta > 0`) ordered by `expires_at IS NULL ASC, expires_at ASC, created_at ASC, id ASC` (earliest-expiring points consumed first).
2. **Targeted Allocation & Spent Deficit for `claim_reversal` (No Generic FIFO)**:
   - A `claim_reversal` **must never** consume unrelated earning credits through generic FIFO allocation.
   - Instead, `LedgerService` locates the exact original earning rows generated by the invalidated claim using `reference_type = 'product_claim'` AND `reference_id = :claim_id` (matching `entry_type IN ('claim_base', 'campaign_bonus')`, and if a claim-triggered challenge reward is also invalidated, `reference_type = 'customer_challenge'` AND `reference_id = :customer_challenge_id`).
   - **Allocatable Portion vs. Spent Deficit (`points_ledger.unallocated_deficit`)**: For each targeted original credit `c`, only its remaining unconsumed balance (`unconsumed = c.points_delta - allocated`) is allocatable (`points_ledger_allocations`). Example: if a claim earned `150` points, `120` were already spent (`redemption_debit`), and `30` remain unconsumed, a `-150` `claim_reversal` allocates **only `30`** against the original claim credit and records **`unallocated_deficit = 120`** directly on the `claim_reversal` row (`30 + 120 = 150`). If pending/approved unfulfilled redemptions exist, cancelling them first avoids or reduces the deficit; otherwise, the `120`-point deficit is flagged in `fraud_events` and `audit_logs` for admin review.
   - **Multiple Earning Entries & Partial Reversals**: Whether reversing all earning entries from one claim (`claim_base` + `campaign_bonus`) or performing a partial reversal (e.g., reversing only `campaign_bonus` or `N` points of a credit), each reversal targets only those specific `credit_ledger_id` rows up to each credit's remaining unconsumed balance.
3. **Server-Side Transactional Validation & Concurrency Control**:
   - **Sign & Deficit Rules**: Enforced by DB constraints (`chk_points_ledger_sign`, `chk_points_ledger_deficit`) and `LedgerService`: credit types (`claim_base`, `campaign_bonus`, `challenge_reward`, `redemption_refund`) strictly require `points_delta > 0`; debit types (`redemption_debit`, `claim_reversal`, `points_expiry`) strictly require `points_delta < 0`; `admin_adjustment` requires `points_delta <> 0`; and `unallocated_deficit = 0` on all non-reversal rows.
   - **Allocation Bounds**: Inside a transaction holding `SELECT id FROM users WHERE id = ? FOR UPDATE` and locking target `points_ledger` credit rows (`FOR UPDATE`), `LedgerService` verifies before `COMMIT`:
     - Total `allocated_points` against any `credit_ledger_id` never exceeds `credit.points_delta`.
     - For normal consumption debits (`redemption_debit`, `points_expiry`, negative `admin_adjustment`), total `allocated_points` equals `ABS(debit.points_delta)` (`unallocated_deficit = 0`).
     - For `claim_reversal`, total `allocated_points` equals the allocatable unconsumed portion on that claim's original credits, and `SUM(allocated_points) + unallocated_deficit == ABS(debit.points_delta)`.
   - Locking `users` + candidate `points_ledger` rows (`FOR UPDATE`) prevents concurrent redemptions, expiries, or reversals from over-consuming the same credit.
4. **Unconsumed Credit Remainder**: For any positive earning entry `c`, its remaining unconsumed points equal:
   ```sql
   c.points_delta - COALESCE((
     SELECT SUM(a.allocated_points)
     FROM points_ledger_allocations a
     WHERE a.credit_ledger_id = c.id
   ), 0)
   ```
5. **Nudge Window & Expiry Sweep**:
   - Expiring-soon points = sum of unconsumed remainders where `c.expires_at IS NOT NULL AND c.expires_at > NOW() AND c.expires_at <= DATE_ADD(NOW(), INTERVAL POINTS_EXPIRY_WARNING_DAYS DAY)`.
   - When `c.expires_at <= NOW()` and unconsumed remainder > 0, an expiry transaction inserts a `points_expiry` debit row (`points_delta = -remainder`) and a matching `points_ledger_allocations` row for `remainder`, ensuring `SUM(points_delta)` on `points_ledger` and allocation totals reconcile exactly.
6. **Refunds**: A `redemption_refund` inserts a new append-only positive credit row (never mutating past allocation rows), carrying `NULL` expiry when expiry is disabled or the restored/configured expiry window when enabled.
7. **Policy Activation on Existing Points**: Enabling `POINTS_EXPIRY_DAYS > 0` applies to newly earned entries by default; pre-activation rows keep `expires_at = NULL` (grandfathered) unless an explicit grace-period backfill is executed.
