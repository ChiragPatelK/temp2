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
  - *Note*: `database/schema.sql` and `database/seed.sql` have not yet been executed against a live MariaDB instance in Phase 1.
- **Mistakes / Gaps Found**: *(To be filled after owner review / live MySQL import check)*
- **Human Review & Corrections Applied**: *(Pending Phase 1 review)*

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
