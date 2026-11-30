# Test Plan — TrueReward

This document defines the verification strategy for **TrueReward**, clearly distinguishing:
1. **Completed Phase 1 Verification** (actually executed so far),
2. **Planned Automated Tests** (to be implemented and executed in PHP during Phases 3–7), and
3. **Manual / Browser Tests Still To Be Performed** (XAMPP UI, camera QR scanning, and end-to-end exploratory checks).

> **Integrity Rule**: Planned tests below have **not** been executed yet because application code has not been implemented in Phase 1. Do not mark a test as passed until implemented and observed passing.

---

## 1. Verification Status Overview

### Completed in Phase 1 (Executed)
- **MariaDB Clean Schema & Seed Import**: Imported `database/schema.sql` and `database/seed.sql` into XAMPP `10.4.32-MariaDB` (`truereward`), verifying tables, foreign keys (including composite FKs), unique constraints, indexes, and seed row counts.

### Completed Automated Suites (Phases 3–6)
- `tests/phase3_auth_test.php`: Authentication, CSRF, RBAC, lockout, and `setup_admin.php` security checks (`19/19` passed).
- `tests/phase4_loyalty_test.php`: Core loyalty, cryptographic keys, concurrency races (`FOR UPDATE`), tier eligibility, export/reprint locking, and batch generation locking (`18/18` passed).
- `tests/phase5_enhancements_test.php`: All 12 approved enhancements including campaign stacking limits & concurrency, tier progression, challenge/badge deduplication, challenge-reward clawbacks, concurrent points expiry & fail-closed behavior, standalone `Verify Authenticity Only`, and live HTTP routes (`16/16` passed).
- `tests/phase6_analytics_security_test.php`: Admin analytics KPIs, date filters, Chart.js JSON payloads, CSV formula-injection guard & audited KPI export, audit log pagination/filters, fraud filters, HTTP security headers, RBAC `403` guards, and transactional fraud-review integrity (audit failure rollback + concurrent review race + CSRF/RBAC) (`8/8` passed).

### Manual / Browser Tests Still To Be Performed (Phases 2–7)
- **Responsive Viewport Inspection (`375px`, `430px`, `768px`, `1366px`, `1920px`)**: Pending manual Chrome verification (automated Chrome DevTools MCP connection failed with `DevToolsActivePort` ENOENT because Chrome was not running with remote debugging).
- Mobile & desktop browser QR camera scanning via `html5-qrcode` + manual fallback.
- Admin batch QR label printing/reprinting visual check and live Chart.js canvas rendering.
- End-to-end XAMPP Apache + MariaDB smoke walkthrough.

### Phase 6 Test Cases Status
| Test ID | Type | Scenario / Edge Case | Status |
| :--- | :--- | :--- | :--- |
| **TC-P6-01** | Automated | `AdminAnalyticsService` KPIs & date range filters (`7d`/`30d`/`all`/`custom`) | Passed (`phase6_analytics_security_test.php`) |
| **TC-P6-02** | Automated | Chart.js JSON payload generation & CSV formula injection neutralization | Passed (`phase6_analytics_security_test.php`) |
| **TC-P6-03** | Automated | `AuditLogModel` pagination/filters & `FraudEventModel` filters | Passed (`phase6_analytics_security_test.php`) |
| **TC-P6-04** | Automated | Customer RBAC `403` on `admin/dashboard`, `admin/analytics/export`, `admin/audit-log` | Passed (`phase6_analytics_security_test.php`) |
| **TC-P6-05** | Automated | Live HTTP `200 OK` admin dashboard, CSV export (`analytics.export` audit), audit viewer, fraud filters, security headers | Passed (`phase6_analytics_security_test.php`) |
| **TC-P6-06** | Automated | `FraudReviewService` invalid ID/status rejection, audit-insert failure rollback, atomic commit | Passed (`phase6_analytics_security_test.php`) |
| **TC-P6-07** | Automated | Concurrent two-worker fraud review race (no silent overwrite, single audit entry) | Passed (`phase6_analytics_security_test.php`) |
| **TC-P6-08** | Automated | Unauthorized customer (`403`) & invalid CSRF (`403`) on `POST admin/fraud/review` | Passed (`phase6_analytics_security_test.php`) |
| **TC-P6-09** | Manual | Responsive browser inspection (`375px`, `430px`, `768px`, `1366px`, `1920px`) across customer & admin portals | Pending (Manual Browser) |

---

## 2. Core & Eight-Enhancement Test Cases (Planned)

- **TC-CORE-01**: Registration, login, `session_regenerate_id`, password hashing, and lockout after `LOGIN_MAX_ATTEMPTS`.
- **TC-CORE-02**: Customer accessing `/admin/*` returns HTTP 403; unauthenticated user redirects to login; missing/invalid CSRF rejected.
- **TC-CORE-03**: Concurrent `POST /customer/claims` for the same `code_hmac` awards points exactly once and logs `duplicate_claim_attempt` for the second request.
- **TC-CORE-04**: Concurrent `POST /customer/rewards/{id}/redeem` on `stock_quantity = 1` succeeds for one customer and rejects the second without negative stock or negative balance.
- **TC-CORE-05**: Claim reversal (`claim_reversal`) deducts both spendable balance and `lifetime_points_cache` and re-evaluates `customer_memberships.tier_id`.
- **TC-ENH-01..08**: Campaign priority (single non-stacking), batch recall blocking, velocity fraud flagging (`review_status = 'flagged'`), monthly challenges & badges, verified-purchase-only product feedback (`UNIQUE product_claim_id`), rule-based recommendations, and audited admin code reprinting.

---

## 3. Edge Cases for the Four Additional Enhancements (Planned)

### Additional Enhancement 1: Why This Code Failed — Plain-Language Messages
| Test ID | Type | Scenario / Edge Case | Expected Result | Status |
| :--- | :--- | :--- | :--- | :--- |
| **TC-AE1-01** | Automated | Submitted code does not match any `code_hmac` | Returns plain-language "code not found / check characters" guidance; logs `invalid_code_attempt`; no SQL/HMAC leaked. | Executed & Passed (Phase 4/5) |
| **TC-AE1-02** | Automated | Submitted code belongs to inactive product or `inactive`/`exhausted` batch | Returns plain-language inactive product/batch message; zero points awarded. | Executed & Passed (Phase 4) |
| **TC-AE1-03** | Automated | Submitted code is `blocked` or belongs to `recalled` batch | Returns plain-language blocked/recalled notice; logs `blocked_code_attempt` or `recalled_batch_attempt`; hides internal fraud rules. | Executed & Passed (Phase 4) |
| **TC-AE1-04** | Automated | Code already redeemed by **current logged-in customer** | Returns plain-language already-claimed message including **their own** `claimed_at` date; zero extra points. | Executed & Passed (Phase 4) |
| **TC-AE1-05** | Automated | Code already redeemed by a **different customer** | Returns neutral "already used" message; **never** exposes other customer's name, email, ID, or exact timestamp. | Executed & Passed (Phase 4/5) |
| **TC-AE1-06** | Automated | Simulated DB/crypto exception or rapid invalid-code brute-force cooldown | Returns safe generic or rate-limit message; zero SQL stack traces, keys, ciphertexts, or threshold numbers exposed. | Executed & Passed (Phase 4/5) |
| **TC-AE1-07** | Manual | QR scan + manual hyphenated/lowercase entry of valid & failed codes in browser | Normalizes input consistently and renders clear Bootstrap alert states. | Pending (Manual Browser) |

### Additional Enhancement 2: Points-to-Reward Gap Indicator
| Test ID | Type | Scenario / Edge Case | Expected Result | Status |
| :--- | :--- | :--- | :--- | :--- |
| **TC-AE2-01** | Automated | Customer balance is `220`, active eligible rewards cost `300`, `400`, `1200` | Displays top 2 closest rewards (`300` -> `"80 more points"`, `400` -> `"180 more points"`) with accurate progress percentages. | Pending (Phase 5/7) |
| **TC-AE2-02** | Automated | Closest reward has `is_active = 0`, `stock_quantity = 0`, or higher `min_tier_id` than customer | Excluded from gap indicator; next eligible reward is shown instead. | Pending (Phase 5/7) |
| **TC-AE2-03** | Automated | Tie in remaining points gap between two eligible rewards | Deterministic tie-breaker (`points_cost ASC, id ASC`) selects consistent order. | Pending (Phase 5/7) |
| **TC-AE2-04** | Automated | Customer already affords all eligible rewards (no reward with `points_cost > balance`) | Widget renders clean "Ready to redeem!" state without negative gap values. | Pending (Phase 5/7) |
| **TC-AE2-05** | Manual | Dashboard widget copy inspection | Uses `"X more points"` wording (never misleading scan-count estimates). | Pending (Phase 5/7) |

### Additional Enhancement 3: Points Expiry Nudges with Auto-Suggested Redemption
| Test ID | Type | Scenario / Edge Case | Expected Result | Status |
| :--- | :--- | :--- | :--- | :--- |
| **TC-AE3-01** | Automated | Default config (`POINTS_EXPIRY_DAYS=0`) | Earning entries have `expires_at = NULL`; no expiry nudges shown; no `points_expiry` entries created. | Executed & Passed (Phase 5) |
| **TC-AE3-02** | Automated | Expiry enabled: two earning entries (`+100` expiring in 10 days, `+200` expiring in 60 days), customer redeems `150` points | `points_ledger_allocations` consumes `100` from earliest-expiring entry first and `50` from second (leaving `150` expiring in 60 days). | Executed & Passed (Phase 5 FIFO) |
| **TC-AE3-03** | Automated | Unconsumed points exist within `POINTS_EXPIRY_WARNING_DAYS` (e.g., `<= 30` days) | Dashboard displays nudge banner with exact expiring points count and suggests **highest-cost eligible affordable reward** (excluding inactive, zero-stock, tier-restricted). | Executed & Passed (Phase 5) |
| **TC-AE3-04** | Automated | Customer has expiring points but cannot afford any eligible active in-stock reward | Shows expiry nudge warning without invalid reward suggestion; never auto-redeems. | Pending (Phase 6/7) |
| **TC-AE3-05** | Automated | Expiring credit passes `expires_at <= NOW()` with `50` unconsumed points | Expiry job writes `-50` (`points_expiry`) + matching `points_ledger_allocations` row; `SUM(points_delta)` matches remaining unexpired credits; `lifetime_points_cache` unchanged. | Executed & Passed (Phase 5) |
| **TC-AE3-06** | Automated | Enabling expiry when pre-existing `expires_at IS NULL` rows exist | Pre-existing grandfathered rows are not prematurely expired; only newly policy-governed rows expire unless explicit backfill runs. | Executed & Passed (Phase 5) |

### Additional Enhancement 4: Instant Reward Preview Before Redeem
| Test ID | Type | Scenario / Edge Case | Expected Result | Status |
| :--- | :--- | :--- | :--- | :--- |
| **TC-AE4-01** | Automated | Customer (`500` pts) previews reward (`300` pts), next eligible reward costs `400` pts | Preview shows current `500`, cost `300`, resulting `200`, and `"200 more points"` for the `400`-pt reward. | Executed & Passed (Phase 4/5) |
| **TC-AE4-02** | Automated | Customer opens preview and abandons/cancels without confirming | Zero rows added to `points_ledger` or `reward_redemptions`; `rewards.stock_quantity` unchanged. | Executed & Passed (Phase 4) |
| **TC-AE4-03** | Automated | Stock drops to `0` or reward becomes `is_active = 0` between preview and confirm POST | Final `RewardService::redeem` transaction aborts safely, rolls back, leaves balance unchanged, and displays updated availability error. | Executed & Passed (Phase 4) |
| **TC-AE4-04** | Automated | Balance decreases (e.g., concurrent tab redeems another reward) between preview and confirm | Final `RewardService::redeem` under `users` `FOR UPDATE` lock rejects insufficient balance cleanly without negative ledger balance. | Executed & Passed (Phase 4) |
| **TC-AE4-05** | Manual | Preview UI -> confirm redemption in browser | Responsive modal/page updates clearly and shows refreshed state on race-condition rejection. | Pending (Manual Browser) |

---

## 4. Claim Reversal & Allocation Integrity Edge Cases (Planned)

| Test ID | Type | Scenario / Edge Case | Expected Result | Status |
| :--- | :--- | :--- | :--- | :--- |
| **TC-ALLOC-01** | Automated | Customer has older Claim A (`+100`) and newer Claim B (`+100` base + `+50` bonus). Claim B is reversed (`claim_reversal`). | `claim_reversal` targets **only** Claim B's `reference_type='product_claim', reference_id=Claim B` earning entries; Claim A's credit remains 100% unallocated (no generic FIFO). | Pending (Phase 5/7) |
| **TC-ALLOC-02** | Automated | Partial reversal of Claim B (e.g., reversing only the `+50` `campaign_bonus` entry, leaving `+100` `claim_base` intact) | `claim_reversal` (`-50`) allocates exclusively to the `campaign_bonus` `credit_ledger_id`; `claim_base` stays unconsumed and `lifetime_points_cache` drops by `50`. | Pending (Phase 5/7) |
| **TC-ALLOC-03** | Automated | **Exact 150/120/30/150 Spent-Deficit Scenario**: Claim X earns `150` pts (while unrelated Claim Y has `100` unspent pts), `120` pts from Claim X are spent via `redemption_debit`, leaving `30` unconsumed; Claim X is then reversed (`-150`) | `claim_reversal` has `points_delta = -150`, `unallocated_deficit = 120`; `points_ledger_allocations` allocates **only `30`** against Claim X's credit (`30 + 120 = 150`); Claim X total credit allocations = `150` (never exceeded); Claim Y remains untouched (`0` allocations); `fraud_events` & `audit_logs` record the `120`-pt spent deficit. | Executed & Passed (Phase 5) |
| **TC-ALLOC-04** | Automated | Attempt to insert a credit entry (`claim_base`, `campaign_bonus`, `challenge_reward`, `redemption_refund`) with `points_delta <= 0`, or a debit entry (`redemption_debit`, `claim_reversal`, `points_expiry`) with `points_delta >= 0`, or non-zero `unallocated_deficit` on a non-reversal row | Rejected by both `LedgerService` validation and DB `chk_points_ledger_sign` / `chk_points_ledger_deficit` check constraints. | Executed & Passed (Phase 1/5) |
| **TC-ALLOC-05** | Automated | Allocation bounds check across `points_ledger_allocations` after multiple redemptions, expiries, and reversals | For every credit `c`, `SUM(allocated_points) <= c.points_delta`; for normal debits (`redemption_debit`, `points_expiry`), `SUM(allocated_points) = ABS(d.points_delta)` and `unallocated_deficit = 0`; for `claim_reversal` and challenge clawback `admin_adjustment`, `SUM(allocated_points) + d.unallocated_deficit = ABS(d.points_delta)`. | Executed & Passed (Phase 5) |
| **TC-ALLOC-06** | Automated | Two concurrent redemptions or a concurrent redemption + expiry sweep attempt to consume the same remaining credit balance | `SELECT id FROM users WHERE id = ? FOR UPDATE` + credit row locks serialize the requests; second request sees updated unconsumed remainder and never over-consumes the credit. | Executed & Passed (Phase 4/5) |
| **TC-ALLOC-07** | Automated | **Negative Balance & Repayment After Reversal**: Standalone customer earns `150` pts, redeems `120` pts (balance `30`), then claim is reversed `-150` | Available balance (`SUM(points_delta)`) and `balance_after` become `-120`; `unallocated_deficit = 120`; `lifetime_points_cache = 0` (`Bronze` tier); reward redemption is blocked while balance `< 0`; a subsequent valid `+200` claim brings balance to `+80`. | Executed & Passed (Phase 5) |
