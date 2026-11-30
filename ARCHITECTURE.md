# System Architecture — TrueReward

**Smart Loyalty & Product Authenticity Management System**

---

## 1. System Scope & Technology Stack

TrueReward implements:
- **Core Capabilities**: Packaging-code purchase verification (proving possession of a valid factory-issued code; no retail POS/receipt integration), anti-fraud single-use protection, and admin management.
- **Eight Approved Enhancements**: Loyalty membership levels, smart bonus campaigns, product batch tracking, advanced fraud detection, achievement badges & monthly challenges, verified product feedback, rule-based reward recommendations, and product authenticity verification.
- **Four Additional Enhancements** *(distinct from the eight approved enhancements)*: Plain-language code failure messages, dashboard points-to-reward gap indicator, configurable points expiry nudges with auto-suggested redemption, and instant reward preview before redeem.

| Layer | Approved Technology | Rationale |
| :--- | :--- | :--- |
| **Frontend UI** | HTML5, CSS3, JavaScript (ES6), Bootstrap 5 | Fast, responsive mobile-first UI for camera QR scanning and admin tables without build-tool or SPA framework overhead. |
| **Backend** | PHP 8.2 (plain modular PHP, XAMPP) | Native to XAMPP on Windows; zero external framework lock-in; easy to explain and defend end-to-end. |
| **Database** | MySQL / MariaDB 10.4+ (InnoDB, `utf8mb4`) | ACID transactions, row-level `SELECT ... FOR UPDATE` locking, foreign-key integrity, and native XAMPP integration. |
| **Database Access** | PHP PDO with Prepared Statements | Parameterized queries (`PDO::ATTR_EMULATE_PREPARES => false`) prevent SQL injection and support explicit transactions. |
| **Analytics Charts** | Chart.js (frontend) | Lightweight canvas charting for admin dashboards (claims trends, batch activity, redemption volume, fraud signals). |
| **QR Generation** | Pure-PHP / SVG QR library (e.g., `chillerlan/php-qrcode` or `endroid/qr-code` SVG output) | Generates crisp vector QR labels for printing/reprinting without requiring the PHP `gd` extension (note: XAMPP PHP 8.2 CLI default lacks `gd` enabled out of the box; SVG output works immediately or PNG if `gd` is enabled in `php.ini`). |
| **QR Scanning** | JavaScript QR scanning library (e.g., `html5-qrcode`) | Browser camera scanning directly in customer mobile/desktop browsers with manual code fallback. |
| **Environment** | Apache + PHP + MariaDB via XAMPP on Windows | Matches target local development and demonstration environment (`C:\xampp\htdocs\TrueReward`). |

---

## 2. Modular MVC-Inspired Architecture

The application uses a lightweight, framework-free MVC-inspired layered architecture behind a single front controller (`public/index.php`).

```mermaid
flowchart TD
    Browser["Customer or Admin Browser (HTML, Bootstrap 5, JS, html5-qrcode, Chart.js)"]
    Apache["Apache (.htaccess) -> public/index.php"]
    Router["Core Router"]
    Middleware["Middleware Pipeline (Auth, Role, CSRF, RateLimit)"]
    CustomerCtrl["Customer Controllers"]
    AdminCtrl["Admin Controllers"]
    Services["Business Services (Claim, CryptoCode, Ledger, Campaign, Fraud, Reward, Recommendation)"]
    Models["Models / Repositories (PDO Prepared Statements)"]
    DB[("MariaDB / MySQL InnoDB (truereward)")]
    Views["PHP Views (Layouts, Customer, Admin)"]

    Browser -->|"HTTP/HTTPS Request"| Apache
    Apache --> Router
    Router --> Middleware
    Middleware -->|"Customer Role"| CustomerCtrl
    Middleware -->|"Admin Role"| AdminCtrl
    CustomerCtrl --> Services
    AdminCtrl --> Services
    Services --> Models
    Models -->|"ACID Transactions & Row Locks"| DB
    CustomerCtrl --> Views
    AdminCtrl --> Views
    Views -->|"Escaped HTML Response"| Browser
```

### Layer Responsibilities

1. **Public Entry & Assets (`public/`)**:
   - `public/index.php` is the sole web-accessible PHP entry point (Apache DocumentRoot target or `public/.htaccess` rewrite target).
   - `public/assets/` serves static CSS, JavaScript, and images. Application source directories (`app/`, `config/`, `database/`, `scripts/`, `storage/`) remain outside direct URL routing.
2. **Configuration (`config/`)**:
   - Loads `.env` values via a minimal `Env` loader and exposes typed configuration arrays for database, cryptography keys, session security, rate-limit thresholds, and loyalty rules.
3. **Core Infrastructure (`app/Core/`)**:
   - `bootstrap.php` / `Env`: Autoloader (`App\`), `.env` loader, and `config/app.php` initialization.
   - `Database`: Singleton/shared PDO connection factory (`ERRMODE_EXCEPTION`, `EMULATE_PREPARES = false`, `utf8mb4`).
   - `Session`: Centralized session lifecycle (`use_strict_mode`, `HttpOnly`, `SameSite`, idle timeout, `session_regenerate_id`, flash/old input, CSRF token management).
   - `Router`: Maps `GET` and `POST` page routes to controller methods and attaches route middleware.
   - `Request` / `Response` / `View`: Encapsulates input access, HMAC-hashed IP metadata, redirects, safe HTTP error pages, and layout rendering with output escaping (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`).
4. **Middleware & Authorization (`app/Middleware/`)**:
   - `AuthMiddleware`: Verifies active authenticated session; redirects unauthenticated requests to customer or admin login.
   - `GuestMiddleware`: Redirects authenticated customers/admins away from their portal's login/register screens.
   - `RoleMiddleware`: Strictly enforces `customer` vs `admin` role boundaries on every protected route (server-side, never UI-only) and logs unauthorized route attempts.
   - `CsrfMiddleware`: Validates per-session cryptographic CSRF tokens on all state-changing `POST` requests.
   - `RateLimitMiddleware` / `RateLimitModel`: Enforces `rate_limit_buckets` throttling before sensitive operations (login in Phase 3, code claims in Phase 4+).
5. **Controllers (`app/Controllers/`)**:
   - Thin request coordinators separated into `Customer/`, `Admin/`, and `AuthController`.
   - Validate request format and required fields server-side, invoke the appropriate **Service**, flash status messages, and render a **View** or redirect (PRG pattern).
6. **Business Services (`app/Services/`)**:
   - Hold all domain rules, cryptographic operations, and multi-table database transactions:
     - `CryptoCodeService`: CSPRNG code generation, canonicalization, HMAC-SHA-256 digesting, AES-256-GCM encryption/decryption.
     - `ClaimService`: Atomic product claim verification, duplicate/fraud checks, campaign bonus calculation, challenge/badge/tier updates.
     - `LedgerService`: Append-only `points_ledger` writes and authoritative balance calculation/reconciliation.
     - `RewardService`: Stock-safe reward redemption, admin approval/fulfillment, cancellation & ledger refund.
     - `RecommendationService`: Rule-based personalized reward suggestions.
     - `FraudService`: Anomaly detection, `fraud_events` flagging, and admin review workflow.
     - `AuditService`: Records security-sensitive actions in `audit_logs`.
7. **Models / Repositories (`app/Models/`)**:
   - Focused data-access classes encapsulating SQL queries via PDO prepared statements. No raw SQL strings are concatenated with user input anywhere in the application.
8. **Views (`app/Views/`)**:
   - Pure presentation templates (`layouts/`, `auth/`, `customer/`, `admin/`). Every dynamic value is HTML-escaped via a shared helper `e()`.

---

## 3. Folder Structure

```text
TrueReward/
├── .env.example              # Environment variable template (no real secrets)
├── .gitignore                # Excludes .env, logs, vendor/, IDE files
├── README.md                 # Project overview, setup, modules & commit plan
├── ARCHITECTURE.md           # Technical architecture, DB & security design
├── ASSUMPTIONS.md            # Explicit business rules, defaults & open decisions
├── AI_LOG.md                 # Chronological log of AI usage & corrections
├── config/                   # Typed PHP configuration loaders (Phase 2+)
├── app/
│   ├── Core/                 # Router, PDO Database, Request, Response, View (Phase 2+)
│   ├── Controllers/
│   │   ├── Customer/         # Customer portal controllers (Phase 3-6)
│   │   └── Admin/            # Admin portal controllers (Phase 3-6)
│   ├── Models/               # PDO repository classes (Phase 3-6)
│   ├── Services/             # Domain logic & ACID transactions (Phase 3-6)
│   ├── Middleware/           # Auth, Role, CSRF & RateLimit guards (Phase 3)
│   └── Views/
│       ├── layouts/          # Shared Bootstrap 5 templates (Phase 2+)
│       ├── auth/             # Login & registration templates (Phase 3)
│       ├── customer/         # Customer views (Phase 2-6)
│       └── admin/            # Admin views (Phase 2-6)
├── public/                   # Apache DocumentRoot / front controller (Phase 2+)
│   └── assets/
│       ├── css/
│       ├── js/
│       └── img/
├── database/
│   ├── schema.sql            # Complete InnoDB schema (21 tables)
│   ├── seed.sql              # Non-sensitive demonstration seed data
│   └── README.md             # DB import, allocation & reconciliation instructions
├── scripts/                  # One-time protected setup scripts (Phase 3)
├── storage/
│   └── logs/                 # Application error logs (never plaintext codes)
└── tests/                    # Automated verification tests & TEST_PLAN.md (Phase 1 / 7)
```

---

## 4. Database Architecture & Entity-Relationship Diagram

The database (`truereward`) uses **21 InnoDB tables** supporting all core workflows, the **8 approved enhancements**, and the **4 additional enhancements**:

1. **Core Identity & Access**: `users`, `audit_logs`, `rate_limit_buckets`
2. **Product & Batch Authenticity (Enhancements #3 & #8)**: `products`, `product_batches`, `product_codes`, `product_claims`
3. **Authoritative Points Wallet & Expiry Allocation**: `points_ledger`, `points_ledger_allocations`
4. **Membership Levels (Enhancement #1)**: `membership_tiers`, `customer_memberships`
5. **Smart Bonus Campaigns (Enhancement #2)**: `campaigns`, `campaign_products`
6. **Rewards & Recommendations (Core + Enhancement #7)**: `rewards`, `reward_redemptions`
7. **Badges & Monthly Challenges (Enhancement #5)**: `badges`, `customer_badges`, `challenges`, `customer_challenges`
8. **Verified Product Feedback (Enhancement #6)**: `product_feedback`
9. **Suspicious Activity & Fraud Review (Enhancement #4)**: `fraud_events`

```mermaid
erDiagram
    users ||--o| customer_memberships : "has"
    membership_tiers ||--o{ customer_memberships : "assigns"
    users ||--o{ product_claims : "submits"
    users ||--o{ points_ledger : "owns"
    points_ledger ||--o{ points_ledger_allocations : "allocates_debit_to_credit"
    users ||--o{ reward_redemptions : "requests"
    users ||--o{ customer_badges : "earns"
    users ||--o{ customer_challenges : "tracks"
    users ||--o{ product_feedback : "writes"
    users ||--o{ fraud_events : "triggers"
    users ||--o{ audit_logs : "performs"

    products ||--o{ product_batches : "manufactured_in"
    products ||--o{ product_codes : "assigned_to"
    products ||--o{ campaign_products : "targeted_by"
    products ||--o{ product_feedback : "receives"

    product_batches ||--o{ product_codes : "contains (id, product_id)"
    product_batches ||--o{ product_claims : "recorded_on"
    product_codes ||--o| product_claims : "redeemed_by_one (id, batch_id, product_id)"

    campaigns ||--o{ campaign_products : "includes"
    campaigns ||--o{ product_claims : "bonuses"

    product_claims ||--o| product_feedback : "verifies (id, user_id, product_id)"

    rewards ||--o{ reward_redemptions : "fulfilled_via"
    membership_tiers ||--o{ rewards : "gates"

    badges ||--o{ customer_badges : "awarded_as"
    challenges ||--o{ customer_challenges : "enrolled_in"
```

### Composite Relational Integrity Constraints

Beyond single-column foreign keys, `database/schema.sql` enforces cross-table structural consistency at the database level:
- **Code-to-Batch-to-Product Consistency**: `product_codes (batch_id, product_id)` references `product_batches (id, product_id)` via `uq_product_batches_id_product`, preventing a product code from referencing a batch that belongs to a different product.
- **Claim-to-Code-to-Batch-to-Product Consistency**: `product_claims (product_code_id, batch_id, product_id)` references `product_codes (id, batch_id, product_id)` via `uq_product_codes_id_batch_product`, preventing a claim from mixing mismatched code, batch, and product IDs.
- **Feedback-to-Claim-to-Customer-to-Product Consistency**: `product_feedback (product_claim_id, user_id, product_id)` references `product_claims (id, user_id, product_id)` via `uq_product_claims_id_user_product`, ensuring feedback cannot reference another customer's claim or a different product.

### Authoritative Points Ledger & Balance Reconciliation

- `points_ledger` is **append-only**. Corrections or cancellations never `UPDATE` or `DELETE` historical ledger rows; instead, compensating entries (`redemption_refund`, `claim_reversal`, `admin_adjustment`) are inserted.
- **Available Balance & Negative Balance Policy**: Calculated inside transactions as `COALESCE(SUM(points_delta), 0)` for `user_id` while holding `SELECT id FROM users WHERE id = ? FOR UPDATE`. During normal customer operations, `RewardService::redeem` strictly prevents `available_balance < 0`. However, a customer account **can temporarily have a negative balance** (e.g., `30 - 150 = -120`, stored in signed `balance_after`) **only** when an administrative `claim_reversal` (or negative `admin_adjustment`) reverses points that were already redeemed. While `available_balance < 0`: (a) all reward redemptions are blocked, (b) subsequent valid earnings automatically pay down the negative balance before becoming redeemable, (c) the event is flagged in `fraud_events` and `audit_logs`, and (d) `customer_memberships.lifetime_points_cache` is floored at `0` (`Bronze` tier) rather than storing a negative unsigned value.
- **Lifetime Earned Points (Tier Calculation)**: Calculated as `GREATEST(COALESCE(SUM(points_delta), 0), 0)` across `entry_type IN ('claim_base', 'campaign_bonus', 'challenge_reward', 'claim_reversal')`. Redemption debits (`redemption_debit`), refunds (`redemption_refund`), `points_expiry`, and `admin_adjustment` never reduce or inflate lifetime tier points by default, whereas a `claim_reversal` (negative `points_delta`) deducts the reversed points from `customer_memberships.lifetime_points_cache` and re-evaluates `customer_memberships.tier_id` so invalidated claims cannot leave tier status inflated.
- **Optional Expiry & Partial-Spend Allocation (`points_ledger_allocations`)**: Expiry is **disabled by default** (`POINTS_EXPIRY_DAYS=0`, leaving `expires_at = NULL`). Normal `redemption_debit` (and `points_expiry` when enabled) allocates consumed points unchanged in FIFO order (`expires_at IS NULL ASC, expires_at ASC, created_at ASC, id ASC`) via `points_ledger_allocations`.
- **Targeted Claim Reversal & Spent Deficit (`claim_reversal`)**: Unlike normal redemptions, a `claim_reversal` **must never** consume unrelated earning credits via generic FIFO. Instead, `LedgerService` queries the exact original earning rows for the invalidated claim via `reference_type = 'product_claim' AND reference_id = ?` (`claim_base`, `campaign_bonus`, plus any `customer_challenge` reward explicitly tied to that claim) and allocates **only the allocatable unconsumed portion** (`LEAST(ABS(reversal), unconsumed_on_claim_credits)`) against those specific `credit_ledger_id` rows. Any remaining already-spent portion (e.g., `150` reversed when `120` were already spent and `30` remained unconsumed) is recorded directly on the `claim_reversal` row in `points_ledger.unallocated_deficit` (`120`), logged in `audit_logs`, and flagged in `fraud_events` without touching unrelated claims.
- **Transactional Sign & Allocation Integrity**: Database constraints `chk_points_ledger_sign` and `chk_points_ledger_deficit` plus `LedgerService` enforce positive `points_delta` for credits, negative `points_delta` for debits, and `unallocated_deficit = 0` on non-reversal entries. Inside transactions holding `SELECT id FROM users WHERE id = ? FOR UPDATE` and locking target `points_ledger` credit rows (`FOR UPDATE`), `LedgerService` guarantees: (1) total allocations against any credit never exceed its original `points_delta`, (2) for `redemption_debit`, `points_expiry`, and negative `admin_adjustment`, `SUM(allocated_points) == ABS(points_delta)`, and (3) for `claim_reversal`, `SUM(allocated_points) == allocatable_portion` and `SUM(allocated_points) + unallocated_deficit == ABS(points_delta)`.
- `balance_after` on each ledger row provides an immutable running audit snapshot.
- `customer_memberships.lifetime_points_cache` caches net lifetime earned points for fast UI display and is always reconcilable against `points_ledger`.

---

## 5. Secure Product-Code Architecture

Because scratch-off codes represent direct monetary/reward value and the factory requires **secure reprinting** of previously generated codes, plaintext codes are **never stored** in the database or written to application logs.

### Key Separation (`.env`)

- `CODE_HMAC_KEY`: 256-bit secret dedicated to computing lookup digests.
- `CODE_ENCRYPTION_KEY`: 256-bit secret dedicated to AES-256-GCM authenticated encryption.
- `CODE_KEY_VERSION`: Integer tag stored per row (`key_version`) to enable future key rotation.
- Keys are loaded strictly from `.env` at runtime and never committed to PHP source or SQL files.

### Cryptographic Design

1. **Generation**:
   - Each unit receives a unique non-secret `serial_number` (e.g., `TRB001-000042`) for outer/admin label identification, plus a secret scratch-off code generated using PHP `random_bytes()`.
   - Secret code format: 20 characters from a 32-character unambiguous uppercase alphabet (`23456789ABCDEFGHJKLMNPQRSTUVWXYZ`, excluding `0, O, 1, I`), formatted as `XXXX-XXXX-XXXX-XXXX-XXXX` (**100 bits of CSPRNG entropy**).
   - Before hashing or encrypting, codes are canonicalized (trimmed, uppercased, hyphens/spaces stripped).
2. **Lookup Digest (`code_hmac`)**:
   - Computed as `hash_hmac('sha256', $canonicalCode, $hmacKey)` and stored as `CHAR(64)` with a `UNIQUE` index (`uq_product_codes_hmac`).
   - Customer verification hashes the submitted code and queries by `code_hmac` — no decryption occurs during customer claims.
3. **Recoverable Encrypted Storage (`code_ciphertext`, `code_iv`, `code_tag`)**:
   - Encrypted using `openssl_encrypt($canonicalCode, 'aes-256-gcm', $encKey, OPENSSL_RAW_DATA, $iv, $tag, $aad, 16)`.
   - Uses a fresh 12-byte (`96-bit`) `random_bytes(12)` IV per code.
   - Binds Additional Authenticated Data (`$aad = "{$batchId}|{$productId}|{$serialNumber}"`) so ciphertext cannot be transplanted across batches or products without failing tag verification.
4. **Workflows**:
   - **Batch Generation**: Admin specifies batch + quantity -> `CryptoCodeService` generates codes in a DB transaction -> inserts `product_codes` -> records `code.generate` in `audit_logs` (logging batch ID and count only, never code values) -> returns generated QR/label stream once or marks status `generated`.
   - **Verification (Customer Claim / Code & Batch Status Check)**: Canonicalize input -> compute `code_hmac` -> look up `product_codes` + `product_batches` + `products`.
   - **Admin Export & Reprinting**: Restricted strictly to authenticated `admin` role + valid CSRF token -> only eligible codes (e.g., status `generated` or `printed`, unless explicitly audited emergency batch reprint) are decrypted in memory -> `print_count` incremented, `last_printed_at` / `last_printed_by` updated, `status` set to `printed` (if `generated`) -> `code.reprint` or `code.export` written to `audit_logs` with `serial_number` range/count (never plaintext codes in logs).

---

## 6. Transaction-Critical Workflows

All critical state changes execute inside `PDO::beginTransaction()` ... `PDO::commit()` with `try/catch` calling `PDO::rollBack()` on any error.

### A. Product Claim Workflow (`ClaimService::claimCode`)

```mermaid
flowchart TD
    Start["POST /customer/claims (Authenticated Customer + CSRF)"]
    Rate["Check rate_limit_buckets (user + ip_hash)"]
    Hash["Canonicalize input & compute code_hmac"]
    TxStart["BEGIN TRANSACTION"]
    LockUser["Lock customer row: SELECT id FROM users WHERE id = ? FOR UPDATE"]
    LockCode["Lock code row: SELECT * FROM product_codes WHERE code_hmac = ? FOR UPDATE"]
    Found{"Code exists?"}
    InvalidLog["COMMIT/Log invalid attempt -> increment rate limit -> flag fraud_events if threshold exceeded"]
    StatusCheck{"Code status = generated/printed AND batch = active AND product = active?"}
    BlockLog["Log duplicate/blocked/recalled attempt in fraud_events -> ROLLBACK & return safe message"]
    MarkUsed["UPDATE product_codes SET status='redeemed', redeemed_at=NOW() WHERE id=? AND status IN ('generated','printed')"]
    Campaign["Select at most 1 highest-priority active eligible campaign"]
    InsertClaim["INSERT INTO product_claims (UNIQUE product_code_id)"]
    InsertLedger["INSERT INTO points_ledger (claim_base, plus optional campaign_bonus)"]
    Progression["Update customer_memberships, customer_challenges (+ challenge_reward ledger if completed), customer_badges"]
    Velocity["Check post-claim velocity rules -> flag fraud_events (review_status='flagged') if anomalous"]
    Commit["COMMIT TRANSACTION"]

    Start --> Rate --> Hash --> TxStart --> LockUser --> LockCode --> Found
    Found -->|"No"| InvalidLog
    Found -->|"Yes"| StatusCheck
    StatusCheck -->|"No"| BlockLog
    StatusCheck -->|"Yes"| MarkUsed --> Campaign --> InsertClaim --> InsertLedger --> Progression --> Velocity --> Commit
```

**Why two simultaneous requests cannot double-award**:
1. Request A and Request B both attempt `SELECT ... FROM product_codes WHERE code_hmac = ? FOR UPDATE`.
2. InnoDB grants the exclusive row lock to Request A first; Request B blocks until Request A commits or rolls back.
3. Request A marks `status = 'redeemed'`, inserts `product_claims` (also guarded by `UNIQUE KEY uq_product_claims_code`), credits `points_ledger`, and commits.
4. Request B resumes, reads `status = 'redeemed'`, rolls back without crediting points, and records a `duplicate_claim_attempt` in `fraud_events`.

#### Safe Customer-Facing Code Failure Responses (Additional Enhancement 1)

`ClaimService` maps every verification outcome to a controlled, plain-language customer message using `product_codes`, `product_claims`, `product_batches`, `products`, and `fraud_events` without exposing SQL errors, cryptographic digests/ciphertexts, fraud-threshold rules, or another customer's identity:

| Outcome State | Condition Checked | Customer-Facing Guidance | Privacy & Security Guard |
| :--- | :--- | :--- | :--- |
| **Code Not Found** | No matching `code_hmac` in `product_codes` | Plain-language prompt to check characters for typos (excluding `0/O`, `1/I`) and verify the scratch-off panel. | Logs `invalid_code_attempt`; never exposes expected format hints or internal lookup details. |
| **Inactive Product / Batch** | `products.is_active = 0` or `product_batches.status IN ('inactive','exhausted')` | Explains the product or batch is not currently active for points claims and advises contacting support. | Never discloses internal batch metrics or admin notes. |
| **Blocked / Recalled** | `product_codes.status IN ('blocked','recalled')` or `product_batches.status = 'recalled'` | Explains the code or batch has been blocked/recalled and directs the customer to official safety/support guidance. | Flags `blocked_code_attempt` or `recalled_batch_attempt`; omits internal fraud scoring. |
| **Already Redeemed (Own Claim)** | `product_codes.status = 'redeemed'` and `product_claims.user_id = current_user_id` | Confirms the code was already claimed by the customer's own account and shows their own `product_claims.claimed_at` date. | Permitted only when `product_claims.user_id` matches the authenticated customer. |
| **Already Redeemed (Other Account)** | `product_codes.status = 'redeemed'` and `product_claims.user_id <> current_user_id` | States only that the code has already been redeemed and cannot be claimed again. | Never reveals the other customer's name, email, ID, claim history, or exact redemption timestamp. |
| **Rate-Limited** | `rate_limit_buckets` threshold exceeded | Plain-language temporary cooldown notice. | Never exposes exact sliding-window thresholds or IP-hash internals. |
| **Successful Claim** | Active product & batch, eligible unclaimed code | Displays valid factory-issued code confirmation, product and batch status, base points, any applied campaign bonus, and new balance. | Records claim + ledger entries atomically; does not certify physical retail provenance. |

### B. Reward Redemption & Cancellation Workflow (`RewardService`)

1. **Instant Reward Preview Before Redeem (Additional Enhancement 4)**:
   - Before final confirmation, the customer UI displays a **read-only informational preview** computed from `points_ledger`, `rewards`, `customer_memberships`, and `membership_tiers`:
     - Current available balance (`SUM(points_delta)`),
     - Selected reward cost (`points_cost * quantity`),
     - Resulting points balance (`available_balance - selected_cost`),
     - Remaining points needed for the next eligible unaffordable reward (`next_reward.points_cost - resulting_balance`).
   - Preview **never** deducts points, inserts ledger rows, or reserves `rewards.stock_quantity`.
2. **Redemption (`RewardService::redeem`)**:
   - Validate authenticated `customer`, CSRF token, positive integer `quantity`, and active reward.
   - `BEGIN TRANSACTION`.
   - Lock customer row: `SELECT id FROM users WHERE id = ? FOR UPDATE` (prevents concurrent redemptions by the same customer from racing on balance).
   - Lock reward row: `SELECT * FROM rewards WHERE id = ? FOR UPDATE` (prevents concurrent customers from overselling `stock_quantity`).
   - **Re-verify** `rewards.is_active = 1`, `stock_quantity >= quantity`, and customer tier meets `min_tier_id` (if set) — gracefully aborting with a clear message if stock, active status, or balance changed since preview.
   - Compute authoritative available balance: `SELECT COALESCE(SUM(points_delta), 0) FROM points_ledger WHERE user_id = ?`.
   - Verify `available_balance >= (points_cost * quantity)`.
   - Decrement stock: `UPDATE rewards SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= ?`.
   - Insert `reward_redemptions` with `status = 'pending'` and unique `redemption_code`.
   - Insert `points_ledger` entry with `entry_type = 'redemption_debit'`, `points_delta = -(points_cost * quantity)`, `balance_after = available_balance - total_cost`.
   - If expiry/allocation tracking is active, allocate `total_cost` FIFO against unconsumed positive `points_ledger` credits in `points_ledger_allocations`.
   - Write `audit_logs` (`reward.redeem`) and `COMMIT`.
3. **Admin Approval & Fulfillment**:
   - `pending -> approved` (admin verifies eligibility/availability; logged to `audit_logs`).
   - `approved -> fulfilled` (admin marks shipped/delivered/issued; sets `fulfilled_at`; logged to `audit_logs`).
4. **Cancellation & Refund (`RewardService::cancel`)**:
   - Allowed only while `status IN ('pending', 'approved')` (never after `fulfilled`).
   - `BEGIN TRANSACTION`: lock `reward_redemptions` row (`FOR UPDATE`), `users` row (`FOR UPDATE`), and `rewards` row (`FOR UPDATE`).
   - Update `reward_redemptions.status = 'cancelled'`, `cancelled_at = NOW()`.
   - Restore reward inventory: `UPDATE rewards SET stock_quantity = stock_quantity + ? WHERE id = ?`.
   - Compute current balance from `points_ledger` and insert compensating `redemption_refund` entry (`points_delta = +points_spent`).
   - Record `reward.cancel_refund` in `audit_logs` and `COMMIT`.

### C. Customer Dashboard Guidance Workflows

1. **Points-to-Reward Gap Indicator (Additional Enhancement 2)**:
   - Uses `points_ledger`, `rewards`, `customer_memberships`, and `membership_tiers`.
   - Filters `rewards` where `is_active = 1`, `stock_quantity > 0`, `min_tier_id` is satisfied by the customer's current tier, and `points_cost > available_balance`.
   - Ranks by `(points_cost - available_balance) ASC, points_cost ASC, id ASC` and shows the top **1–2** rewards with progress percentage and exact `"X more points"` label (avoiding estimated scan counts because product `base_points` and campaign bonuses vary).
2. **Points Expiry Nudges & Auto-Suggested Redemption (Additional Enhancement 3)**:
   - Inactive when `POINTS_EXPIRY_DAYS = 0` (default).
   - When `POINTS_EXPIRY_DAYS > 0`, sums unconsumed credit remainders (`points_delta - allocated_points`) with `expires_at` within `POINTS_EXPIRY_WARNING_DAYS`.
   - If expiring points > 0, renders an informational warning banner and suggests the **highest-cost eligible affordable reward** (`is_active = 1`, `stock_quantity > 0`, tier-eligible, `points_cost <= available_balance`, ordered by `points_cost DESC, stock_quantity DESC, id ASC`) with a link to the instant preview page—never auto-redeeming.

---

## 7. Security Architecture Summary

| Threat | Defense Controls |
| :--- | :--- |
| **SQL Injection** | 100% PDO prepared statements with `PDO::ATTR_EMULATE_PREPARES => false` and strict type binding. |
| **Cross-Site Scripting (XSS)** | Context-aware output encoding (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`) on all rendered views; `HttpOnly` session cookies; Content-Security-Policy headers where compatible with Bootstrap/Chart.js. |
| **CSRF** | Per-session cryptographically random CSRF token (`random_bytes(32)`) verified with `hash_equals()` on every `POST` action. |
| **Password Attacks** | `password_hash($password, PASSWORD_DEFAULT)` (bcrypt/Argon2); `password_verify()`; account lockout after configurable failed attempts (`LOGIN_MAX_ATTEMPTS`). |
| **Session Hijacking** | `session_regenerate_id(true)` on login and privilege/state transitions; `HttpOnly`, `SameSite=Lax`, strict session mode (`session.use_strict_mode=1`), and inactivity timeout. |
| **Unauthorized Admin Access** | Server-side `RoleMiddleware` checks `$_SESSION['user_role'] === 'admin'` on every admin controller action; first admin created only via protected one-time setup script (`ADMIN_SETUP_TOKEN`). |
| **Code Guessing / Brute Force** | 100-bit CSPRNG code entropy + per-user and per-IP-hash `rate_limit_buckets` throttling + `fraud_events` flagging on repeated invalid attempts. |
| **Duplicate & Concurrent Claims** | `SELECT ... FOR UPDATE` row locks on `product_codes` + `UNIQUE` constraint on `product_claims.product_code_id` + `status` guard on `UPDATE`. |
| **Points Manipulation** | Append-only `points_ledger` as sole source of truth; no user-submitted point amounts; server-side calculation from DB `products.base_points` and `campaigns`. |
| **Unauthorized Code Exports** | Admin-only routes + CSRF + fresh re-authentication/confirmation + `audit_logs` recording of every generation, export, reprint, and block action; zero plaintext codes in logs. |
| **Concurrent Reward Redemption** | `SELECT ... FOR UPDATE` locks on both `users` and `rewards` rows before checking `SUM(points_delta)` and `stock_quantity`. |
