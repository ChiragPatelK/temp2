# AI Usage & Engineering Log — TrueReward

This log records genuine prompts, AI-generated outputs, architectural/code reviews, mistakes identified, and human or follow-up corrections across all seven phases of development.

> **Integrity Policy**: Only genuine interactions, verified observations, and actual issues encountered are recorded here. Do not fabricate errors or claim unexecuted tests have passed.

---

## How to Record Each Entry

For every phase or significant task, append an entry using the structure below:

- **Date / Phase**:
- **Prompt / Task Summary**:
- **AI Output Summary**:
- **Verification Performed**: (e.g., static review, SQL execution, PHP syntax check, manual browser test, automated test)
- **Mistakes / Gaps Found**: (or *None observed during this step*)
- **Human Review & Corrections Applied**:

---

## Phase 1 — Project Discovery, Architecture and Database Design

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Phase 1 discovery, environment inspection, modular PHP architecture design, 20-table InnoDB schema, secure product-code cryptography design, transaction workflows, and baseline documentation (`ARCHITECTURE.md`, `ASSUMPTIONS.md`, `README.md`, `database/schema.sql`, `database/seed.sql`, `.env.example`).
- **AI Output Summary**:
  - Inspected local XAMPP environment (`PHP 8.2.12` and `MariaDB 10.4.32`).
  - Created initial directory skeleton (`app/`, `config/`, `public/`, `database/`, `scripts/`, `storage/`, `tests/`).
  - Designed HMAC-SHA-256 + AES-256-GCM product-code architecture with `.env` key separation and audit logging.
  - Authored `database/schema.sql`, `database/seed.sql`, `database/README.md`, `ARCHITECTURE.md`, `ASSUMPTIONS.md`, `README.md`, and `.env.example`.
- **Verification Performed**:
  - Verified local workspace was empty prior to scaffolding.
  - Verified XAMPP binary versions and enabled PHP extensions (`pdo_mysql`, `openssl`, `mbstring`, `json`; noted `gd` is not enabled by default in CLI output).
  - Static review of SQL table creation order, foreign-key references, unique constraints, and `utf8mb4` index lengths.
- **Mistakes / Gaps Found (Phase 1 Review)**:
  1. `README.md` / `ASSUMPTIONS.md` needed clearer wording on the purchase-verification limitation (proves possession of a factory-issued packaging code, not a retail/POS transaction).
  2. `database/schema.sql` relied on single-column FKs for `product_codes`, `product_claims`, and `product_feedback`, which allowed mismatched `product_id`, `batch_id`, or `user_id` combinations across linked records.
  3. The lifetime earned points formula omitted `claim_reversal`, which would leave membership tier points inflated if a claim were reversed.
  4. `database/schema.sql` and `database/seed.sql` had not yet been executed against live XAMPP MariaDB.
- **Human Review & Corrections Applied (2026-11-30)**:
  - Clarified purchase-verification scope and limitations in `README.md` and `ASSUMPTIONS.md`.
  - Added composite unique keys and composite foreign keys in `database/schema.sql`:
    - `product_codes (batch_id, product_id)` -> `product_batches (id, product_id)` (`fk_product_codes_batch_product`)
    - `product_claims (product_code_id, batch_id, product_id)` -> `product_codes (id, batch_id, product_id)` (`fk_product_claims_code_batch_product`)
    - `product_feedback (product_claim_id, user_id, product_id)` -> `product_claims (id, user_id, product_id)` (`fk_product_feedback_claim_user_product`)
  - Updated `ARCHITECTURE.md`, `ASSUMPTIONS.md`, and `database/README.md` so lifetime tier points sum `('claim_base', 'campaign_bonus', 'challenge_reward', 'claim_reversal')` floored at `0`, excluding reward redemptions/refunds and re-evaluating tier on claim reversal.
  - Executed `SOURCE database/schema.sql; SOURCE database/seed.sql;` against local XAMPP `10.4.32-MariaDB` (`truereward` created clean; exit code `0`, zero SQL errors).
  - Verified via `information_schema` and row-count queries: `20` tables created, all single-column and composite foreign keys/unique indexes present, and seed rows loaded (`membership_tiers=4`, `products=5`, `product_batches=5`, `rewards=6`, `campaigns=2`, `campaign_products=4`, `badges=6`, `challenges=2`).

### Phase 1 Addendum — Four Additional Enhancements Integration

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Integrated four additional enhancements (plain-language code failure messages, points-to-reward gap indicator, configurable points expiry nudges with auto-suggested redemption, and instant reward preview before redeem) into `README.md`, `ARCHITECTURE.md`, `ASSUMPTIONS.md`, `.env.example`, `database/schema.sql`, `database/README.md`, and `tests/TEST_PLAN.md`, kept explicitly separate from the eight approved enhancements.
- **AI Output Summary**:
  - Updated `database/schema.sql` with `points_ledger.expires_at`, `points_ledger.entry_type = 'points_expiry'`, `idx_points_ledger_user_expiry`, and new table `points_ledger_allocations`.
  - Documented FIFO allocation, partial-spend consistency, privacy-safe failure responses, dashboard reward gap ranking (`"X more points"`), instant preview, and policy-activation grandfathering across `ARCHITECTURE.md`, `ASSUMPTIONS.md`, and `database/README.md`.
  - Created `tests/TEST_PLAN.md` separating executed Phase 1 DB verification from planned Phase 7 automated tests and manual browser checks.
- **Verification Performed**:
  - Re-ran clean `DROP DATABASE IF EXISTS truereward; SOURCE database/schema.sql; SOURCE database/seed.sql;` on XAMPP `10.4.32-MariaDB` (exit code `0`).
  - Confirmed `21` tables created, `points_ledger.expires_at` / `'points_expiry'`, `points_ledger_allocations` FKs & indexes (`fk_points_alloc_debit`, `fk_points_alloc_credit`, `uq_points_alloc_debit_credit`), and `seed.sql` row counts intact.
- **Mistakes / Gaps Found**: *None observed during clean schema re-import; application runtime tests remain unexecuted until implementation phases.*
- **Human Review & Corrections Applied**: *(Superseded by Final Phase 1 Review below)*

### Final Phase 1 Review — Allocation Integrity & Wording Corrections

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Corrected claim-reversal allocation semantics, strengthened ledger sign & allocation integrity rules, replaced overclaiming physical-authenticity wording with "valid factory-issued code" + product/batch status validation, and added allocation/reversal test cases to `tests/TEST_PLAN.md`.
- **AI Output Summary**:
  - Updated `ARCHITECTURE.md`, `database/README.md`, and `ASSUMPTIONS.md` so `claim_reversal` targets only the invalidated claim's exact earning entries (`reference_type`/`reference_id`) instead of generic FIFO across unrelated claims, with consistent handling for partial reversals, multi-entry claims, and already-spent credits.
  - Added DB check constraint `chk_points_ledger_sign` in `database/schema.sql` and documented server-side transactional sign/allocation/concurrency invariants.
  - Updated authenticity wording across `README.md`, `ARCHITECTURE.md`, `ASSUMPTIONS.md`, and `database/seed.sql`.
  - Added `TC-ALLOC-01`..`TC-ALLOC-06` to `tests/TEST_PLAN.md`.
- **Verification Performed**:
  - Re-ran clean `DROP DATABASE IF EXISTS truereward; SOURCE database/schema.sql; SOURCE database/seed.sql;` on XAMPP `10.4.32-MariaDB` (exit code `0`).
  - Verified `21` tables created, `chk_points_ledger_nonzero` and `chk_points_ledger_sign` present on `points_ledger`, and `badges` seed count = `6`.
- **Mistakes / Gaps Found (Prior Draft)**:
  1. Earlier docs grouped `claim_reversal` with FIFO-allocated debits, which would risk consuming unrelated earning credits.
  2. `README.md`, `ARCHITECTURE.md`, `ASSUMPTIONS.md`, and `database/seed.sql` contained phrasing implying physical product certification rather than factory-issued code and product/batch status validation.
- **Human Review & Corrections Applied**: *(Superseded by Spent-Deficit & Negative-Balance Correction below)*

### Final Phase 1 Correction — Claim-Reversal Spent Deficit & Negative Balance Policy

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Resolved contradiction between `claim_reversal` allocation equality and already-spent credits (150 earned / 120 spent / 30 unconsumed / 150 reversed), explicitly defined temporary negative account balance policy, preserved FIFO for normal redemptions, and added exact scenario test cases.
- **AI Output Summary**:
  - Added `points_ledger.unallocated_deficit` (`INT UNSIGNED NOT NULL DEFAULT 0`) and `chk_points_ledger_deficit` in `database/schema.sql`.
  - Scoped allocation equality so normal debits (`redemption_debit`, `points_expiry`, negative `admin_adjustment`) satisfy `SUM(allocated_points) = ABS(points_delta)` with `unallocated_deficit = 0`, while `claim_reversal` allocates only its allocatable unconsumed portion against the invalidated claim's exact credits and records any already-spent portion in `unallocated_deficit` (`SUM(allocated_points) + unallocated_deficit = ABS(points_delta)`), never touching unrelated claims.
  - Explicitly documented negative-balance policy (blocked during normal redemptions; permitted temporarily on `claim_reversal` / negative adjustment, blocking redemptions and repaid by future earnings).
  - Updated `TC-ALLOC-03` (150/120/30/150 scenario) and added `TC-ALLOC-07` (negative balance & repayment) in `tests/TEST_PLAN.md`.
- **Verification Performed**:
  - Re-ran clean `DROP DATABASE IF EXISTS truereward; SOURCE database/schema.sql; SOURCE database/seed.sql;` on XAMPP `10.4.32-MariaDB` (`exit code 0`).
  - Verified `21` tables created, `points_ledger` columns (`points_delta`, signed `balance_after`, `unallocated_deficit`, `expires_at`), all 3 `CHECK` constraints (`chk_points_ledger_deficit`, `chk_points_ledger_nonzero`, `chk_points_ledger_sign`), and `rewards` seed count = `6`.
- **Mistakes / Gaps Found (Prior Draft)**:
  1. Requiring `SUM(allocated_points) = ABS(debit.points_delta)` on all `claim_reversal` rows conflicted with capping allocations at unconsumed credit remainders when credits were partially/fully spent.
  2. Temporary negative-balance behavior after a spent-credit reversal was previously left implicit.
- **Human Review & Corrections Applied**: *(Awaiting Phase 1 approval before Phase 2)*

---

## Phase 2 — Core Bootstrap & UI Layouts *(Pending)*

- *To be recorded when Phase 2 begins.*

## Phase 3 — Authentication & Authorization *(Pending)*

- *To be recorded when Phase 3 begins.*

## Phase 4 — Products, Batches & Secure Product Codes *(Pending)*

- *To be recorded when Phase 4 begins.*

## Phase 5 — Product Claims, Points Ledger & Reward Redemptions *(Pending)*

- *To be recorded when Phase 5 begins.*

## Phase 6 — Enhancements, Fraud Monitoring & Reporting *(Pending)*

- *To be recorded when Phase 6 begins.*

## Phase 7 — Testing & Final Documentation *(Pending)*

- *To be recorded when Phase 7 begins.*
