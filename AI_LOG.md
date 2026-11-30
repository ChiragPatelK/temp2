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
- **Human Review & Corrections Applied**: *(Phase 1 completed and approved; development proceeded to Phase 2)*

---

## Phase 2 — Complete Frontend UI Development

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Built the complete Phase 2 frontend UI for TrueReward (HTML5, CSS3, ES6 JavaScript, Bootstrap 5, Chart.js, `html5-qrcode`) using static sample data only, without database connections, authentication, or backend persistence.
- **AI Output Summary**:
  - Created shared design system in `public/assets/css/truereward.css` (Inter typography, agreed color tokens `#0F5C4D`, `#F2A93B`, `#F6F7F4`, `#14201C`, `#5B6B65`, `#E3E8E4`, `#B3261E`, `#DDEBE6`, 16px card radius, 12px control radius, ~48px primary controls, >=44px touch targets) and shared interactions in `public/assets/js/truereward.js`.
  - Created reusable inline SVG icon registry (`app/Views/components/icons.php`), badge/QR preview helpers (`app/Views/components/ui.php`), sample dataset (`app/Views/sample_data.php`), layouts (`app/Views/layouts/{customer,admin,auth}_layout.php`), and front-controller demo router (`public/index.php`, `public/.htaccess`).
  - Implemented all 15 Customer & Auth screens (`auth/register`, `auth/login`, `customer/dashboard`, `customer/scan`, `customer/claim_manual`, `customer/claim_result` with 6 outcome previews, `customer/wallet`, `customer/rewards`, `customer/reward_redeem`, `customer/redemptions`, `customer/campaigns`, `customer/tiers`, `customer/badges_challenges`, `customer/feedback`, `customer/profile`).
  - Implemented all 13 Admin screens (`admin/login`, `admin/dashboard`, `admin/products`, `admin/batches`, `admin/codes`, `admin/codes_export`, `admin/rewards`, `admin/redemptions`, `admin/campaigns`, `admin/customers`, `admin/fraud`, `admin/feedback`, `admin/audit_log`).
- **Verification Performed**:
  - `php -l` syntax check across all 35 `.php` files in `public/` and `app/Views/` (`0` syntax errors).
  - `node --check public/assets/js/truereward.js` (`JS syntax check OK`).
  - Local PHP built-in server HTTP smoke test (`127.0.0.1:8088`) across all 33 route/state URLs plus `truereward.css` and `truereward.js`: `33 / 33` HTTP `200`, `0` PHP warnings/notices/fatal errors.
- **Mistakes / Gaps Found**:
  - Automated headless Chrome DevTools inspection could not run because `DevToolsActivePort` was unavailable on this host (`chrome_devtools` could not connect to Chrome). Visual viewport rendering (`390px` mobile, `820px` tablet, `1280px` desktop) and live browser console execution remain to be visually verified in a local browser.
  - Placed views under the Phase 1 `app/Views/` directory (plus `app/Views/components/`) and images under `public/assets/img/` rather than creating separate `views/` or `public/assets/images/` folders.
- **Human Review & Corrections Applied**: *(Superseded by Phase 2 Review Corrections below)*

### Phase 2 Review — QR Placeholder & Dashboard Gap Corrections

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Clarified decorative QR preview placeholders (`"Demo Placeholder — Not Scannable"`) and updated the customer dashboard Closest Eligible Rewards section to display closest affordable eligible rewards with `"Available to redeem"` when the customer already affords rewards.
- **AI Output Summary**:
  - Updated `tr_sample_qr_svg()` in `app/Views/components/ui.php` and `app/Views/admin/codes_export.php` to explicitly label all decorative QR graphics `"Demo Placeholder — Not Scannable"`, replace `"TrueReward Verify"` with `"TrueReward Label Preview"`, and state that placeholder labels cannot be scanned or verify real products.
  - Updated `app/Views/customer/dashboard.php` so when eligible active in-stock tier-qualified rewards exist with `cost <= available_points`, the top 2 closest affordable rewards render with `"Available to redeem"` and a `Preview & Redeem` link (falling back to `"X more points"` when none are yet affordable).
- **Verification Performed**:
  - `php -l` syntax check on `app/Views/components/ui.php`, `app/Views/admin/codes_export.php`, and `app/Views/customer/dashboard.php` (`0` syntax errors).
  - Local PHP built-in server HTTP render verification (`127.0.0.1:8088`) confirmed `customer/dashboard` renders `"Available to redeem"`, `"Eco-Friendly Microfiber Cleaning Kit"`, and `"Insulated Stainless Travel Mug"`, and `admin/codes-export` renders `"Demo Placeholder — Not Scannable"` without `"TrueReward Verify"`.
- **Mistakes / Gaps Found (Prior Draft)**:
  1. `tr_sample_qr_svg()` and `codes_export.php` previously lacked an explicit `"Demo Placeholder — Not Scannable"` warning and used `"TrueReward Verify"`.
  2. `customer/dashboard.php` previously filtered only `cost > available`, hiding rewards the customer could already afford (`300` and `400` pts with `420`-pt balance).
- **Human Review & Corrections Applied**: *(Phase 1 completed; Phase 2 UI and review fixes completed — awaiting final Phase 2 approval before Phase 3)*

### Phase 2 Documentation Sync — README & Status Alignment

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Updated `README.md` and `AI_LOG.md` to reflect Phase 2 completion (awaiting final approval), align the seven-phase plan and upcoming commit milestones with the agreed sequence and existing Git history, and clearly distinguish the current static frontend demo from pending backend phases.
- **AI Output Summary**: Updated `README.md` stage banner, setup/preview separation, seven-phase plan, and commit history/milestones; updated `AI_LOG.md` phase status labels without altering historical logs.
- **Verification Performed**: Static review of `README.md`, `AI_LOG.md`, and `git log --oneline --reverse` to verify exact commit hashes and phase consistency.
- **Mistakes / Gaps Found (Prior Draft)**: `README.md` still listed Phase 1 as the current stage with an older phase breakdown and milestone list; `AI_LOG.md` still had a stale "Awaiting Phase 1 approval" note and older Phases 3–7 headings.
- **Human Review & Corrections Applied**: *(Phase 2 approved; proceeded to Phase 3)*

## Phase 3 — Backend Foundation and Authentication

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Implemented Phase 3 backend foundation (`Env`, `config/app.php`, `bootstrap.php`, `Database`, `Session`, `Request`, `Response`, `View`, `Router`), security middleware (`AuthMiddleware`, `GuestMiddleware`, `RoleMiddleware`, `CsrfMiddleware`), models (`UserModel`, `RateLimitModel`, `AuditLogModel`), `AuthService`, controllers (`AuthController`, `CustomerPortalController`, `AdminPortalController`), CLI-only `scripts/setup_admin.php`, and integrated the existing Phase 2 auth/portal views without modifying Phase 4+ loyalty logic or the DB schema.
- **AI Output Summary**:
  - Built modular PHP 8.2 MVC foundation using PDO prepared statements (`ATTR_EMULATE_PREPARES => false`).
  - Wired customer registration (server-side validation, duplicate email rejection, `password_hash`, hardcoded `customer` role), customer/admin login (uniform error messages, `session_regenerate_id(true)`, `rate_limit_buckets` + `users.failed_login_attempts`/`locked_until` throttling), CSRF-protected `POST` logout, and `403` role isolation.
  - Built CLI-only `scripts/setup_admin.php` requiring `.env` `ADMIN_SETUP_TOKEN` and refusing execution when any admin exists.
  - Authored `tests/phase3_auth_test.php` and ran full verification against local XAMPP MariaDB (`truereward`) and PHP HTTP server.
- **Verification Performed**:
  - `php -l` syntax check across all PHP files (`0` failures).
  - Executed `tests/phase3_auth_test.php` against XAMPP MariaDB `10.4.32` and live HTTP server (`127.0.0.1:8089`): `15 / 15` assertions passed (PDO connection, registration validation & role forcing, duplicate email rejection, CLI admin setup & second-run refusal, unauthenticated redirects, CSRF `403` rejection, uniform invalid-login errors, customer login + session ID regeneration, guest redirect while authenticated, customer->admin `403`, customer logout, admin login + dashboard + logout, and login rate limiting).
- **Mistakes / Gaps Found**:
  1. `AuthController::logout()` initially had an inline `require ... ? ... : ...` ternary precedence risk; replaced with explicit `$sessionConfig` dependency injection.
  2. Initial `tests/phase3_auth_test.php` called `Env::resetForTests()` before autoloading `Env.php`; fixed by requiring `Env.php` first.
  3. Initial HTTP test run caught `AuthMiddleware` using `urlencode('admin/login')` which produced `admin%2Flogin` in redirect `Location` headers (`3` test failures on initial run); updated to preserve clean `/` path separators (`index.php?page=admin/login`) and re-ran to `15 / 15` passing.
- **Human Review & Corrections Applied**: *(Superseded by Phase 3 Security Hardening below)*

### Phase 3 Review — Security Hardening Corrections

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Removed hardcoded `APP_IP_HASH_KEY` fallback, made `scripts/setup_admin.php` concurrency-safe with `GET_LOCK` + InnoDB transaction, replaced `--password` CLI flag recommendation with a hidden interactive prompt (`Read-Host -AsSecureString` / `stty -echo`) + `--password-stdin`, and enforced `SESSION_COOKIE_SECURE=true` when `APP_ENV=production`.
- **AI Output Summary**:
  - Updated `Request.php`, `AuthService.php`, and `public/index.php` to require a configured, non-placeholder `APP_IP_HASH_KEY` (`>= 32` chars) and fail safely (`HTTP 500 Configuration Error`) without logging any secret.
  - Updated `scripts/setup_admin.php` with `GET_LOCK('truereward_initial_admin_setup', 10)` + `SELECT ... FOR UPDATE` transaction, `--password` rejection, hidden interactive password prompt, and `--password-stdin`.
  - Updated `config/app.php`, `Session.php`, `.env.example`, and `README.md` to enforce `SESSION_COOKIE_SECURE=true` in production while keeping local XAMPP HTTP working (`APP_ENV=local`).
- **Verification Performed**:
  - `php -l` syntax check across all 7 modified PHP files (`0` errors).
  - Executed updated `tests/phase3_auth_test.php` against XAMPP MariaDB `10.4.32` and live HTTP server (`127.0.0.1:8089`): `18 / 18` passed, `0` failed (including missing/placeholder `APP_IP_HASH_KEY` rejection, `APP_ENV=production` + `SESSION_COOKIE_SECURE=false` rejection, `--password` CLI flag rejection, and simultaneous two-process `setup_admin.php` concurrency test `codes=(0,1), adminCount=1`).
- **Mistakes / Gaps Found**:
  - Prior Phase 3 draft included a hardcoded IP-hash fallback string (`truereward-local-fallback-ip-key`), lacked a mutex around `setup_admin.php`, and showed `--password="..."` in CLI usage examples.
  - Interactive TTY hidden password prompt (`Read-Host -AsSecureString`) was statically reviewed; automated tests exercised `--password-stdin` pipe mode and `--password` rejection.
- **Human Review & Corrections Applied**: *(Superseded by Final Phase 3 Setup Prompt Fix below)*

### Final Phase 3 Security Fix — Remove Visible Password Fallback

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Removed the visible-input fallback in `scripts/setup_admin.php` when hidden interactive input is unavailable; enforced failing safely with clear guidance to use a supported hidden prompt terminal or `--password-stdin`.
- **AI Output Summary**:
  - Removed the visible `fgets(STDIN)` fallback from `$readHiddenInput` in `scripts/setup_admin.php`; verified `exec` exit codes for PowerShell `Read-Host -AsSecureString` and POSIX `stty -echo`, failing with exit code `1` if hidden input cannot be established or if non-TTY runs omit `--password-stdin`.
  - Kept `--password` rejection, `GET_LOCK('truereward_initial_admin_setup', 10)`, and `SELECT ... FOR UPDATE` transaction intact.
  - Added non-TTY refusal test (without `--password-stdin`) to `tests/phase3_auth_test.php`.
- **Verification Performed**:
  - `php -l` syntax check on `scripts/setup_admin.php` and `tests/phase3_auth_test.php` (`0` syntax errors).
  - Re-ran full `tests/phase3_auth_test.php` against XAMPP MariaDB (`10.4.32`) and live HTTP server (`127.0.0.1:8089`): `19 / 19` passed, `0` failed.
- **Mistakes / Gaps Found (Prior Draft)**:
  - Prior `scripts/setup_admin.php` fell back to prompting visibly (`input will be visible`) if hidden input failed, and `@system('stty -echo')` did not check whether `stty` succeeded.
  - Interactive PowerShell TTY prompt remains statically reviewed; automated tests exercised non-TTY refusal, `--password` rejection, `--password-stdin`, and concurrent execution.
- **Human Review & Corrections Applied**: Approved by human reviewer; Phase 4 started.

## Phase 4 — Core Loyalty Functionality *(Completed — Awaiting Review)*

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Implemented Phase 4 core loyalty functionality only (admin products & batches CRUD, CSPRNG + HMAC-SHA-256 + AES-256-GCM code generation, pure-PHP QR SVG rendering, audited CSV export & reprinting, customer QR & manual claims with concurrency row locks & rate limits, authoritative `points_ledger`, and stock-safe rewards/redemptions).
- **AI Output Summary**:
  - Updated `config/app.php` and `public/index.php` with `CODE_HMAC_KEY` / `CODE_ENCRYPTION_KEY` validation (fails safely with HTTP 500 Configuration Error if missing/placeholder) and wired all Phase 4 GET/POST routes with `AuthMiddleware`, `RoleMiddleware`, and `CsrfMiddleware`.
  - Added models: `ProductModel`, `BatchModel`, `ProductCodeModel`, `ClaimModel`, `LedgerModel`, `RewardModel`, `RedemptionModel`, and `FraudEventModel`.
  - Added services: `CryptoCodeService`, `QrCodeSvgService` (ISO/IEC 18004 pure-PHP SVG generator, no `gd` dependency), `BatchCodeService`, `ClaimService`, `LedgerService`, and `RewardService`.
  - Added controllers: `AdminLoyaltyController` and `CustomerLoyaltyController`.
  - Wired Admin views (`products`, `batches`, `codes`, `codes_export`, `rewards`, `redemptions`), Customer views (`dashboard`, `scan`, `claim_manual`, `claim_result`, `wallet`, `rewards`, `reward_redeem`, `redemptions`), `customer_layout.php`, and `public/assets/js/truereward.js` (`initManualCodeInput` & `initQrScanner` submitting real `POST` forms).
  - Created `tests/phase4_loyalty_test.php`.
- **Verification Performed**:
  - `php -l` syntax check across all PHP files in `app/`, `config/`, `public/`, and `scripts/` (`0` syntax errors) and `node --check public/assets/js/truereward.js` (`0` errors).
  - Executed `tests/phase4_loyalty_test.php` against XAMPP MariaDB `10.4.32` and live PHP HTTP server (`127.0.0.1:8089`): `12 / 12` passed, `0` failed (missing/placeholder crypto keys rejection, product/batch CRUD, CSPRNG + HMAC + AES-256-GCM code generation/export/reprint/QR SVG with zero plaintext in `audit_logs`, HTTP login + `403` RBAC, HTTP valid claim with base + campaign bonus points, claim edge cases `redeemed_self`/`redeemed_other`/`invalid`/`inactive`/`recalled`/`blocked`, true two-worker concurrent claim race, claim rate-limit cooldown, read-only reward preview + insufficient-points rejection, true two-worker concurrent `stock_quantity = 1` redemption race, and `Pending -> Approved -> Fulfilled` + `Cancelled` refund).
- **Mistakes / Gaps Found**:
  - Initial `tests/phase4_loyalty_test.php` draft referenced mismatched column/method names (`UserModel::create`, `rate_limits`, `audit_logs.metadata`, `campaigns.multiplier`, `csrf_token`) which were caught on first test runs and corrected.
  - Physical camera QR scanning in `html5-qrcode` was not exercised in the automated CLI suite; the `POST index.php?page=customer/claims` endpoint and JS form submission wiring were verified.
- **Human Review & Corrections Applied**: *(Superseded by Phase 4 Review corrections below)*

### Phase 4 Review — Security & Tier-Eligibility Corrections

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Fixed product-code block/unblock concurrency and status protection in `BatchCodeService.php`, and enforced authoritative membership-tier eligibility in `RewardService.php` (both preview and transactional redemption).
- **AI Output Summary**:
  - Updated `ProductCodeModel.php` with `findByIdForUpdate()` (`SELECT ... FOR UPDATE`) and `updateStatusIfIn()` (conditional `WHERE id = ? AND status IN (...)`).
  - Updated `BatchCodeService::setBlockStatus()` to look up and lock the code row inside the transaction, reject `redeemed` and `recalled` codes after acquiring the lock, and perform a conditional status update so a concurrent claim cannot be overwritten while preserving audit logging and rollback.
  - Updated `RewardModel.php`, `RewardService.php`, `CustomerLoyaltyController.php`, and `app/Views/customer/reward_redeem.php` to resolve the customer's authoritative membership tier from `customer_memberships` / `membership_tiers` (locked with `FOR UPDATE` during `redeem()`, never trusting browser tier data), enforce `min_tier_id` in both `buildPreview()` and `redeem()`, and display tier ineligibility in the preview UI.
  - Added tests in `tests/phase4_loyalty_test.php` for redeemed/recalled code protection, concurrent claim-vs-block race, and eligible vs ineligible tier preview & redemption.
- **Verification Performed**:
  - `php -l` syntax check across all 7 modified PHP files (`0` errors).
  - Re-ran `tests/phase4_loyalty_test.php` against XAMPP MariaDB `10.4.32` and live PHP HTTP server (`127.0.0.1:8089`): `15 / 15` passed, `0` failed.
- **Mistakes / Gaps Found (Prior Phase 4 Draft)**:
  - Prior `BatchCodeService::setBlockStatus()` queried `product_codes` outside the transaction without `FOR UPDATE`, allowed `recalled` codes to be unblocked back to `generated`/`printed`, and used an unconditional `UPDATE`.
  - Prior `RewardService::redeem()` and `buildPreview()` did not check `customer_memberships` against `rewards.min_tier_id`.
  - Physical camera QR scanning via `html5-qrcode` in a live browser remains outside the CLI automated test suite.
- **Human Review & Corrections Applied**: *(Superseded by Final Phase 4 Corrections below)*

### Final Phase 4 Corrections — Export & Batch Generation Concurrency

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Fixed two remaining concurrency issues in Phase 4: (1) row locking (`SELECT ... FOR UPDATE`) and status rechecking during secure code export/reprinting, and (2) batch row locking (`SELECT ... FOR UPDATE`) plus serial-number `MAX`-based sequence calculation during concurrent code generation for the same batch.
- **AI Output Summary**:
  - Updated `BatchModel.php` with `findByIdForUpdate()` (`SELECT ... FOR UPDATE`) so `BatchCodeService::generateForBatch()` locks the batch row before rechecking batch/product active status and computing the starting sequence.
  - Updated `ProductCodeModel.php`: replaced `COUNT(*)` in `maxSequenceForBatch()` with `COALESCE(MAX(CAST(SUBSTRING_INDEX(serial_number, '-', -1) AS UNSIGNED)), 0)` and added `FOR UPDATE` to `findForExport()`.
  - Updated `BatchCodeService.php`: `generateForBatch()` now locks and rechecks the batch inside the transaction; `prepareExportOrReprint()` rechecks each locked code row's status before decryption, skipping `redeemed`, `blocked`, and `recalled` codes when `skipRedeemedAndBlocked` is enabled and rolling back if no eligible codes remain.
  - Added tests in `tests/phase4_loyalty_test.php` for skipping `redeemed`/`blocked`/`recalled` codes during export, concurrent export-versus-claim race, and two-process concurrent code generation on the same batch.
- **Verification Performed**:
  - `php -l` syntax check across `BatchModel.php`, `ProductCodeModel.php`, `BatchCodeService.php`, and `tests/phase4_loyalty_test.php` (`0` errors).
  - Executed `tests/phase4_loyalty_test.php` against XAMPP MariaDB `10.4.32` and live PHP HTTP server (`127.0.0.1:8089`): `18 / 18` passed, `0` failed.
- **Mistakes / Gaps Found (Prior Phase 4 Draft)**:
  - Prior `ProductCodeModel::findForExport()` did not lock selected `product_codes` rows with `FOR UPDATE`, and `BatchCodeService::prepareExportOrReprint()` did not recheck status inside the locked loop before decrypting.
  - Prior `BatchCodeService::generateForBatch()` read the batch outside the transaction without `FOR UPDATE`, and `ProductCodeModel::maxSequenceForBatch()` used `COUNT(*)` instead of parsing the maximum existing serial sequence.
  - Physical camera QR scanning via `html5-qrcode` in a live browser remains outside the CLI automated test suite.
- **Human Review & Corrections Applied**: Approved by human reviewer; Phase 5 started.

## Phase 5 — Eight Approved Enhancements Plus Four Additional Enhancements *(Completed — Awaiting Review)*

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Implemented all 12 approved enhancements (8 core blueprint enhancements + 4 additional enhancements) using the existing Phase 1–4 schema and MVC architecture, without starting Phase 6 analytics or committing.
- **AI Output Summary**:
  - Updated `config/app.php` with `loyalty` config (`CAMPAIGN_STACKING_ENABLED=false`, `POINTS_EXPIRY_DAYS=0`, `POINTS_EXPIRY_WARNING_DAYS=30`).
  - Added models: `MembershipModel`, `CampaignModel`, `BadgeChallengeModel`, `FeedbackModel`; extended `FraudEventModel` (`allAdmin`, `updateReviewStatus`, `countDistinctUsersByIpInWindow`), `LedgerModel` (`allocateFifoDebit`, `allocateClaimReversal`, `getExpiringPointsSummary`, `getExpiredUnconsumedTotal`), `ClaimModel` (`getClaimedProductCategories`, `findByIdForUpdate`, `markReversed`), and `UserModel` (`allCustomersWithStats`).
  - Added services: `MembershipService`, `GamificationService`, `FeedbackService`, `RecommendationService`, and `FraudReviewService`.
  - Updated `ClaimService`, `RewardService`, and `LedgerService` to integrate non-stacking/stacking campaigns, `min_tier_id` + `max_claims_per_user`, `multi_account_pattern` fraud flagging, synchronous challenge/badge awards, tier progression, FIFO `points_ledger_allocations`, optional expiry, and targeted `claim_reversal` deficit handling.
  - Added `CustomerEnhancementsController` & `AdminEnhancementsController`, updated `CustomerLoyaltyController` and `public/index.php` routes, and wired customer (`dashboard`, `claim_result`, `rewards`, `tiers`, `campaigns`, `badges_challenges`, `feedback`) and admin (`campaigns`, `fraud`, `feedback`, `customers`) views.
  - Created `tests/phase5_enhancements_test.php` and updated `tests/phase4_loyalty_test.php` cleanup for `points_ledger_allocations` / `customer_badges` / `customer_challenges` FKs.
- **Verification Performed**:
  - `php -l` syntax check across all PHP files in `app/`, `config/`, `public/`, `scripts/`, and `tests/` (`ALL_PHP_SYNTAX_OK`, `0` errors).
  - Executed `tests/phase5_enhancements_test.php` against XAMPP MariaDB `10.4.32` and live PHP HTTP server (`127.0.0.1:8089`): `9 / 9` passed, `0` failed.
  - Executed Phase 4 regression (`tests/phase4_loyalty_test.php`): `18 / 18` passed, `0` failed.
  - Executed Phase 3 regression (`tests/phase3_auth_test.php`): `18 / 19` passed, `1` failed (`CLI setup_admin.php fails safely on non-TTY without --password-stdin` — refused earlier with `Refused: Initial admin account already exists` because an admin user already existed in the local DB).
- **Mistakes / Gaps Found**:
  - `tests/phase4_loyalty_test.php` cleanup initially lacked `DELETE FROM points_ledger_allocations` before deleting `points_ledger`; updated `tests/phase4_loyalty_test.php` so regression cleanup respects foreign keys.
  - `membership_tiers.points_multiplier` values remain informational only (`1.00x` applied to claims) pending project-owner confirmation of Unresolved Decision #1 in `ASSUMPTIONS.md`.
  - Physical browser camera QR scanning (`html5-qrcode`) and manual UI visual layout remain outside CLI automated tests.
- **Human Review & Corrections Applied**: *(Superseded by Phase 5 Review Corrections below)*

### Phase 5 Review — Expiry, Stacked Campaigns, Challenge Reversal & Verification Scope Corrections

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Addressed Phase 5 review findings: wired actual points expiry execution into customer read/claim/redeem paths, added `product_claim_campaigns` to enforce stacked `max_claims_per_user` limits per campaign, reversed unjustified challenge rewards on claim reversal via compensating ledger entries, added standalone `Verify Authenticity Only` (`POST customer/verify`), expanded Phase 5 tests, and re-ran Phase 5, 4, and 3 regression suites.
- **AI Output Summary**:
  - Added migration `database/migrations/2026_11_30_phase5_review.sql` and updated `database/schema.sql` with `product_claim_campaigns` (`UNIQUE(product_claim_id, campaign_id)`).
  - Updated `LedgerService::expireDuePointsForUser()` / `expireDuePoints()` and wired expiry settlement into `RewardService::redeem()` (before transaction + re-checked in-tx), `ClaimService::claimCode()`, `CustomerLoyaltyController::baseViewVars()`, and `CustomerEnhancementsController::baseVars()`.
  - Updated `ClaimModel::insertClaimCampaign()`, `ClaimService::claimCode()`, and `CampaignModel::findEligibleForClaim()` to track and enforce `max_claims_per_user` across every stacked campaign.
  - Updated `BadgeChallengeModel::getRewardedChallengesForUpdate()` / `revertChallengeToInProgress()`, `LedgerModel::allocateTargetedCredit()` / `getLifetimePoints()`, and `LedgerService::reverseClaim()` to recalculate rewarded challenges on claim reversal and append a compensating negative `admin_adjustment` (`reference_type='challenge'`) without deleting historical `challenge_reward` entries.
  - Added `ClaimService::verifyCodeOnly()`, `CustomerLoyaltyController::verifyOnly()`, `POST customer/verify`, and updated `claim_manual.php` / `claim_result.php` with `"Verify Authenticity Only (Do Not Claim)"`.
  - Expanded `tests/phase5_enhancements_test.php` (`14` tests) and cleaned up two leftover test admin rows (`id 9, 12`) before running Phase 3 regression.
- **Verification Performed**:
  - `php -l` syntax check across all PHP files in `app/`, `config/`, `public/`, `scripts/`, and `tests/` (`ALL_PHP_SYNTAX_OK`, `0` errors).
  - Executed `tests/phase5_enhancements_test.php` against XAMPP MariaDB `10.4.32` and live PHP HTTP server (`127.0.0.1:8089`): `14 / 14` passed, `0` failed.
  - Executed `tests/phase4_loyalty_test.php`: `18 / 18` passed, `0` failed.
  - Executed `tests/phase3_auth_test.php` on clean DB state: `19 / 19` passed, `0` failed.
- **Mistakes / Gaps Found (Prior Phase 5 Draft)**:
  - Calling `expireDuePointsForUser()` only inside `RewardService::redeem()`'s transaction caused `points_expiry` to roll back when `redeem()` aborted for insufficient points; moved pre-settlement before `beginTransaction()` plus in-tx re-check.
  - `ClaimModel::findByCodeId()` did not select `total_points_awarded`, caught by the new challenge-reversal test.
  - Physical camera QR scanning (`html5-qrcode`) and live browser visual checks remain outside automated CLI tests.
- **Human Review & Corrections Applied**: *(Superseded by Phase 5 Final Review Corrections below)*

### Phase 5 Final Review Corrections — Fail-Closed Expiry & Challenge Clawback Allocation

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Fixed two remaining ledger-integrity issues in Phase 5: (1) made `LedgerService::expireDuePointsForUser()` fail closed without swallowing exceptions or touching caller-owned transactions, and (2) reconciled challenge-reward clawback allocations and spent deficits (`allocated + unallocated_deficit = ABS(points_delta)`).
- **AI Output Summary**:
  - Updated `LedgerService::expireDuePointsForUser()` to re-throw any DB/locking/allocation exception, verify `$allocated === $due`, and never commit/rollback a caller-owned transaction; updated `RewardService::redeem()` to catch pre-redeem expiry errors and abort safely so expired points cannot be spent.
  - Added `database/migrations/2026_11_30_phase5_final_review.sql` and updated `database/schema.sql` (`chk_points_ledger_deficit`) to allow `unallocated_deficit <= ABS(points_delta)` on negative `admin_adjustment` challenge clawbacks.
  - Updated `LedgerService::reverseClaim()` to use the exact return value of `allocateTargetedCredit()`, record `chBonus - chAllocated` in `unallocated_deficit`, and report `challenge_allocated` and `challenge_unallocated_deficit` in `audit_logs` and return payloads while preserving append-only history.
  - Added tests in `tests/phase5_enhancements_test.php` for simulated expiry DB failure (fail-closed redeem & claim, caller transaction ownership) and challenge clawback across unspent (`150/0`), partially spent (`50/100`), and entirely spent (`0/150`) scenarios plus duplicate reversal rejection.
  - Reconciled `tests/TEST_PLAN.md` statuses with tests actually executed.
- **Verification Performed**:
  - `php -l` syntax check on `LedgerService.php`, `RewardService.php`, and `tests/phase5_enhancements_test.php` (`0` errors).
  - Executed `tests/phase5_enhancements_test.php` against XAMPP MariaDB `10.4.32` and live PHP HTTP server (`127.0.0.1:8089`): `16 / 16` passed, `0` failed.
  - Executed `tests/phase4_loyalty_test.php`: `18 / 18` passed, `0` failed.
  - Executed `tests/phase3_auth_test.php`: `19 / 19` passed, `0` failed.
- **Mistakes / Gaps Found (Prior Phase 5 Draft)**:
  - Prior `LedgerService::expireDuePointsForUser()` caught `\Throwable` and returned `0`, allowing redemptions or claims to proceed if expiry settlement failed.
  - Prior `LedgerService::reverseClaim()` ignored the integer returned by `allocateTargetedCredit()`, and `chk_points_ledger_deficit` blocked recording spent challenge-reward deficits on negative `admin_adjustment` rows.
  - Physical camera QR scanning (`html5-qrcode`) and live browser visual checks remain outside CLI automated tests.
- **Human Review & Corrections Applied**: Approved by human reviewer; Phase 6 started.

## Phase 6 — Admin Analytics, Monitoring, Security, Testing & Responsive UI *(Completed — Awaiting Review)*

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Connected admin analytics dashboard and Chart.js visualizations to real database queries, implemented paginated/filtered audit log viewer and fraud event filters, performed application security review & hardening, improved responsive CSS across mobile/tablet/laptop/desktop, and ran Phase 6 + regression test suites.
- **AI Output Summary**:
  - Added `AdminAnalyticsService` (`app/Services/AdminAnalyticsService.php`) and `AdminAnalyticsController` (`app/Controllers/Admin/AdminAnalyticsController.php`) computing real DB KPIs, date-range filters (`7d`/`30d`/`90d`/`all`/`custom`), 5 Chart.js datasets, top product performance, recent audit/fraud feeds, and audited KPI CSV export (`analytics.export`).
  - Extended `AuditLogModel` (`queryAdmin`, `distinctActions`) and `FraudEventModel` (`queryAdmin` with `event_type`, `review_status`, `date_from`, `date_to`).
  - Updated `Response::sendSecurityHeaders()` (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`), `Response::csvCell()` (CSV formula injection guard applied in both batch code export and analytics KPI export), `public/index.php`, `admin_layout.php`, `admin/dashboard.php`, `admin/audit_log.php`, and `admin/fraud.php`.
  - Updated `public/assets/css/truereward.css` (`overflow-x: clip`, responsive `.tr-customer-container` up to `960px` on desktop, `.tr-chart-box` responsive heights, mobile modal margins, active/disabled button states, wrapping topbar/banner) and `public/assets/js/truereward.js` (live Chart.js rendering from `#tr-analytics-data` with empty-state handling).
  - Created `tests/phase6_analytics_security_test.php` and updated `tests/TEST_PLAN.md`, `README.md`, and `AI_LOG.md`.
- **Verification Performed**:
  - `php -l` across all PHP files and `node --check public/assets/js/truereward.js`: `ALL_SYNTAX_OK` (`0` errors).
  - Executed `tests/phase6_analytics_security_test.php`: `5 / 5` passed, `0` failed.
  - Executed `tests/phase5_enhancements_test.php`: `16 / 16` passed, `0` failed.
  - Executed `tests/phase4_loyalty_test.php`: `18 / 18` passed, `0` failed.
  - Executed `tests/phase3_auth_test.php`: `19 / 19` passed, `0` failed.
- **Mistakes / Gaps Found**:
  - Security audit identified missing HTTP security headers (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`) and unescaped CSV formula characters (`=`, `+`, `-`, `@`) in CSV exports; both were fixed.
  - Attempted live browser viewport inspection (`375px`, `430px`, `768px`, `1366px`, `1920px`) via Chrome DevTools MCP subagent, which could not connect because Chrome was not running with remote debugging (`DevToolsActivePort` ENOENT). Visual browser inspection remains pending manual Chrome verification.
- **Human Review & Corrections Applied**: *(Superseded by Phase 6 Final Review Corrections below)*

### Phase 6 Final Review Corrections — Fraud Review Transaction Integrity & Test Reconciliation

- **Date**: 2026-11-30
- **Prompt / Task Summary**: Hardened `FraudReviewService::reviewEvent()` with a DB transaction, `SELECT ... FOR UPDATE` row locking, valid state-transition enforcement, conditional status update, and atomic `audit_logs` insertion; added fraud-review integrity/concurrency tests; reconciled `tests/TEST_PLAN.md`; updated `tests/phase3_auth_test.php` temp `.env` for Phase 4+ crypto key startup checks; and re-ran all test suites.
- **AI Output Summary**:
  - Updated `FraudEventModel.php` with `getPdo()`, `findByIdForUpdate()`, and `updateReviewStatusIfCurrent()`.
  - Updated `FraudReviewService.php` (`__construct` accepts `?PDO $pdo = null`) and `public/index.php` so `reviewEvent()` runs inside a transaction, locks the target `fraud_events` row with `FOR UPDATE`, validates transitions (`flagged -> under_review|dismissed|confirmed_abuse`, `under_review -> dismissed|confirmed_abuse`, terminal `dismissed`/`confirmed_abuse` locked against overwrite), updates conditionally, inserts `audit_logs` atomically, and rolls back safely on any error without leaking DB details.
  - Added 3 fraud-review integrity tests to `tests/phase6_analytics_security_test.php` (invalid ID/status + audit-insert trigger failure rollback + atomic commit, two-process concurrent fraud review race, and customer/CSRF `403` enforcement).
  - Updated `tests/phase3_auth_test.php` temporary `.env` template to include `CODE_HMAC_KEY` and `CODE_ENCRYPTION_KEY` (required by `public/index.php` since Phase 4).
  - Reconciled `tests/TEST_PLAN.md` to distinguish executed automated tests from pending manual browser checks.
- **Verification Performed**:
  - `php -l` on `FraudEventModel.php`, `FraudReviewService.php`, `public/index.php`, `tests/phase6_analytics_security_test.php`, `tests/phase3_auth_test.php` and `node --check public/assets/js/truereward.js`: `0` errors.
  - `tests/phase6_analytics_security_test.php`: `8 / 8` passed, `0` failed.
  - `tests/phase5_enhancements_test.php`: `16 / 16` passed, `0` failed.
  - `tests/phase4_loyalty_test.php`: `18 / 18` passed, `0` failed.
  - `tests/phase3_auth_test.php` (on clean DB after removing leftover `p6.browser.*@test.local` test rows): `19 / 19` passed, `0` failed.
- **Mistakes / Gaps Found**:
  - Prior `FraudReviewService::reviewEvent()` ran `updateReviewStatus()` and `audit->record()` outside a transaction without `FOR UPDATE` or transition guards, allowing partial writes or silent overwrites.
  - `tests/phase3_auth_test.php` initially failed HTTP checks when run without `.env` because its temporary `.env` lacked `CODE_HMAC_KEY` and `CODE_ENCRYPTION_KEY` required by `public/index.php` since Phase 4.
  - Responsive browser viewport inspection (`375px`, `430px`, `768px`, `1366px`, `1920px`) remains Pending manual Chrome verification (DevTools remote debugging not active).
- **Human Review & Corrections Applied**: *(Awaiting Phase 6 final review approval before starting Phase 7)*
- **XAMPP Local Startup & Apache Routing Fixes**:
  - **Root Causes Identified**:
    1. `HTTP 500 Configuration Error` on `http://localhost/TrueReward/public/`: No `.env` file existed at project root (`C:\xampp\htdocs\TrueReward\.env`), so `APP_IP_HASH_KEY`, `CODE_HMAC_KEY`, and `CODE_ENCRYPTION_KEY` evaluated to empty strings and failed strict startup validation in `public/index.php`.
    2. `Index of /truereward` directory listing on `http://localhost/TrueReward/`: Neither project root nor `public/` had an `.htaccess` file, and XAMPP Apache's `DocumentRoot` (`C:\xampp\htdocs`) has `Options Indexes` enabled.
  - **Changes Made**:
    - Added `.htaccess` at project root (`Options -Indexes`, `mod_rewrite` redirect from `/` to `public/` preserving URL prefix, and `403` denial for `.env*`, `app/`, `config/`, `database/`, `scripts/`, `storage/`, `tests/`, `*.md`, `*.sql`, and dotfiles).
    - Added `public/.htaccess` (`Options -Indexes`, `DirectoryIndex index.php`, blocks dotfiles and directory browsing under `public/` such as `assets/`, routes clean paths to `index.php`).
    - Updated `app/Core/Database.php` to validate required DB config keys (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`) without exposing `DB_PASS` or credentials.
    - Updated `public/index.php` to preserve strict validation while giving non-secret `APP_ENV=local` setup hints when `.env` is missing or DB config is incomplete, while keeping generic error messages in non-local environments.
    - Clarified `.env.example` and updated `README.md` with PowerShell 256-bit key generation commands, `.env` project-root placement, DB configuration, local HTTP vs production HTTPS cookie settings, optional Apache `DocumentRoot` guidance, and troubleshooting.
  - **Verification**:
    - `php -l` passed on `app/Core/Database.php` and `public/index.php`; `node --check public/assets/js/truereward.js` passed.
    - Live XAMPP Apache + MariaDB HTTP checks verified: missing `.env` returns HTTP 500 with local setup hint; `APP_ENV=production` + `SESSION_COOKIE_SECURE=false` fails closed with HTTP 500 generic message; missing `DB_NAME` returns HTTP 503 without leaking `DB_PASS`; `http://localhost/TrueReward/` returns `302` -> `/TrueReward/public/`; `.env`, `.env.example`, `app/`, `config/app.php`, `database/schema.sql`, `storage/`, `tests/`, `README.md`, and `public/assets/` all return `403`; with valid temporary `.env`, `/TrueReward/`, `/TrueReward/public/`, `auth/login`, `admin/login`, and `truereward.css` all return `HTTP 200`. Temporary `.env` was removed after testing.

## Phase 7 — Documentation and Final Release *(Pending)*

- *To be recorded when Phase 7 begins.*
