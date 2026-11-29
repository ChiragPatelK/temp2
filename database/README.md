# Database Documentation (`database/`)

This directory contains the MySQL/MariaDB relational schema and demonstration seed data for the **Smart Loyalty & Product Authenticity Management System (TrueReward)**.

## Files

- `schema.sql` — Creates the `truereward` database and all 20 InnoDB tables, foreign keys, unique constraints, indexes, and check constraints.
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
