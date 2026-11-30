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
- **Reconciliation check**: An admin reconciliation query or script compares `customer_memberships.lifetime_points_cache` against the `points_ledger` lifetime query above, confirms `customer_memberships.tier_id` matches the highest active tier `<= lifetime_points`, and verifies `SUM(points_delta) >= 0` for every customer.

## Optional Points Expiry & Allocation Model

Points expiry is **disabled by default** (`POINTS_EXPIRY_DAYS=0`). To support enabling expiry as a future policy without losing partial-spend accuracy:

- **`points_ledger.expires_at`** (`DATETIME NULL DEFAULT NULL`, indexed via `idx_points_ledger_user_expiry` on `(user_id, expires_at, created_at)`): Populated on eligible earning entries (`claim_base`, `campaign_bonus`, `challenge_reward`, and positive `admin_adjustment` when configured) only when `POINTS_EXPIRY_DAYS > 0`. Remains `NULL` when expiry is disabled.
- **`points_ledger.entry_type = 'points_expiry'`**: Append-only negative ledger entry recorded when unconsumed points from an expired credit batch are written off.
- **`points_ledger_allocations`**: Connects each outgoing/debit ledger entry (`debit_ledger_id` for `redemption_debit`, `claim_reversal`, `points_expiry`, negative `admin_adjustment`) to the positive earning entries (`credit_ledger_id`) it consumes, with `allocated_points > 0`, `debit_ledger_id <> credit_ledger_id`, and `UNIQUE (debit_ledger_id, credit_ledger_id)`.

### Partial-Consumption & Expiry Consistency

1. **FIFO Allocation Order**: When a customer redeems points (or a reversal/expiry occurs), debit points are allocated across open positive earning rows (`points_delta > 0`) ordered by `expires_at IS NULL ASC, expires_at ASC, created_at ASC, id ASC` (earliest-expiring points consumed first).
2. **Unconsumed Credit Remainder**: For any positive earning entry `c`, its remaining unconsumed points equal:
   ```sql
   c.points_delta - COALESCE((
     SELECT SUM(a.allocated_points)
     FROM points_ledger_allocations a
     WHERE a.credit_ledger_id = c.id
   ), 0)
   ```
3. **Nudge Window & Expiry Sweep**:
   - Expiring-soon points = sum of unconsumed remainders where `c.expires_at IS NOT NULL AND c.expires_at > NOW() AND c.expires_at <= DATE_ADD(NOW(), INTERVAL POINTS_EXPIRY_WARNING_DAYS DAY)`.
   - When `c.expires_at <= NOW()` and unconsumed remainder > 0, an expiry transaction inserts a `points_expiry` debit row (`points_delta = -remainder`) and a matching `points_ledger_allocations` row for `remainder`, ensuring `SUM(points_delta)` on `points_ledger` and allocation totals reconcile exactly.
4. **Refunds**: A `redemption_refund` inserts a new append-only positive credit row (never mutating past allocation rows), carrying `NULL` expiry when expiry is disabled or the restored/configured expiry window when enabled.
5. **Policy Activation on Existing Points**: Enabling `POINTS_EXPIRY_DAYS > 0` applies to newly earned entries by default; pre-activation rows keep `expires_at = NULL` (grandfathered) unless an explicit grace-period backfill is executed.
