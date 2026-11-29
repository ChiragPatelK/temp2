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
