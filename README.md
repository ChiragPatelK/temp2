# TrueReward — Smart Loyalty & Product Authenticity Management System

A secure PHP & MySQL (XAMPP) web application enabling a physical-goods manufacturer to validate factory-issued codes inside sealed packaging, reward verified code claims, prevent code fraud, and manage loyalty operations through an admin portal.

> **Current Project Stage**: **Phase 6 — Admin Analytics, Monitoring, Security, Testing & Responsive UI** *(Completed — awaiting review and approval before starting Phase 7. All admin analytics, Chart.js reporting, audit log viewer, fraud monitoring filters, responsive UI improvements, and automated Phase 3–6 test suites are complete.)*

---

## Key Features

### Core Requirements
1. **Packaging-Code Purchase Verification**: Customers scan a QR code or manually enter a concealed, factory-issued scratch-off code inside product boxes to prove possession of a valid factory-issued code and earn loyalty points.
2. **Anti-Fraud & Single-Use Protection**: Cryptographic code storage (HMAC-SHA-256 + AES-256-GCM), database row-level locking (`FOR UPDATE`), rate limiting, and anomaly flagging prevent reuse and brute-force attacks.
3. **Factory Owner Management**: Protected admin portal to manage products, batches, code generation/secure reprinting, rewards, redemptions, campaigns, customers, suspicious activity reviews, and analytics reports.

### Purchase-Verification Scope & Limitations
- A concealed, factory-issued code inside product packaging is used as the system's purchase-verification mechanism.
- A successful code claim proves **possession of a valid factory-issued code**.
- It does **not** independently prove a retail transaction or guarantee that the product was purchased from an authorised retailer.
- The project does **not** currently integrate receipts, retailers, or point-of-sale (POS) systems.

### Eight Approved Enhancements
1. **Loyalty Membership Levels** (`Bronze`, `Silver`, `Gold`, `Platinum`)
2. **Smart Bonus Campaigns** (date-windowed bonus points or multipliers)
3. **Product Batch Tracking** (batch codes, factory lines, manufacture/expiry dates, recalls)
4. **Advanced Fraud Detection** (velocity/invalid-attempt flagging for human review)
5. **Achievement Badges & Monthly Challenges**
6. **Product Feedback & Reviews** (verified-purchase only)
7. **Personalized Reward Recommendations** (rule-based matching on purchase history & balance)
8. **Product Authenticity Verification** (validates a factory-issued code and its associated product/batch status; does not independently certify physical retail provenance)

### Four Additional Enhancements
*(Integrated alongside—and kept distinct from—the eight approved enhancements above)*
1. **Why This Code Failed — Plain-Language Messages**: Controlled, user-friendly claim outcomes (not found, inactive, already redeemed, blocked/recalled, or verified) that protect other customers' privacy and never leak SQL, cryptographic, or fraud-rule internals.
2. **Points-to-Reward Gap Indicator**: Customer dashboard widget showing the 1–2 closest eligible rewards (`"X more points"` needed and progress bar), excluding inactive, out-of-stock, and tier-restricted rewards.
3. **Points Expiry Nudges with Auto-Suggested Redemption**: Disabled by default (`POINTS_EXPIRY_DAYS=0`); configurable future expiry policy backed by `points_ledger.expires_at`, `'points_expiry'`, and `points_ledger_allocations`, displaying expiry nudges and suggesting—never auto-redeeming—the highest-cost eligible affordable reward.
4. **Instant Reward Preview Before Redeem**: Read-only pre-confirmation preview showing current balance, reward cost, resulting balance, and remaining points needed for the next eligible reward, with full transactional re-verification on final submit.

---

## Technology Stack

- **Frontend**: HTML5, CSS3, JavaScript, Bootstrap 5, Chart.js, JS QR Scanner (`html5-qrcode`)
- **Backend**: PHP 8.2+ (modular MVC-inspired architecture, PDO prepared statements)
- **Database**: MySQL / MariaDB 10.4+ (InnoDB, `utf8mb4`)
- **QR Generation**: PHP QR library (SVG-capable)
- **Environment**: XAMPP on Windows (`Apache` + `MySQL/MariaDB` + `PHP`)

---

## Development Setup & Running Locally (XAMPP)

1. Place this repository inside your XAMPP web root:
   `C:\xampp\htdocs\TrueReward`
2. Create your local environment file **at the project root** (`C:\xampp\htdocs\TrueReward\.env`, **not** inside `public/`):
   ```powershell
   cd C:\xampp\htdocs\TrueReward
   Copy-Item .env.example .env
   ```
   Generate three **independent** cryptographically secure 256-bit (64-character hex) keys in Windows PowerShell and set them in `.env` for `APP_IP_HASH_KEY`, `CODE_HMAC_KEY`, and `CODE_ENCRYPTION_KEY` (plus a strong one-time `ADMIN_SETUP_TOKEN` of at least 16 characters):
   ```powershell
   $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
   $bytes = New-Object byte[] 32
   1..3 | ForEach-Object { $rng.GetBytes($bytes); ([System.BitConverter]::ToString($bytes) -replace '-', '').ToLowerInvariant() }
   ```
   - **Database**: Verify `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_NAME=truereward`, `DB_USER=root`, `DB_PASS=` (or your MySQL password), and `DB_CHARSET=utf8mb4` in `.env`.
   - **Local XAMPP HTTP**: Keep `APP_ENV=local` and `SESSION_COOKIE_SECURE=false`.
   - **Production HTTPS**: Set `APP_ENV=production` and `SESSION_COOKIE_SECURE=true` (required; the application fails safely if `APP_ENV=production` is paired with `SESSION_COOKIE_SECURE=false`).
3. Start **Apache** and **MySQL** in the XAMPP Control Panel and import the schema and catalog seed data:
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root < database\schema.sql
   C:\xampp\mysql\bin\mysql.exe -u root < database\seed.sql
   ```
   *(See [database/README.md](database/README.md) for schema details and ledger reconciliation queries.)*
4. **Create the First Admin Account (One-Time Interactive CLI Setup)**:
   `scripts/setup_admin.php` is CLI-only (outside `public/`), protects against concurrent setup runs with a database lock and transaction, uses a hidden interactive password prompt (never pass passwords as CLI arguments), and refuses to run if an admin already exists:
   ```powershell
   C:\xampp\php\php.exe scripts\setup_admin.php
   ```
   After creating the initial admin:
   - Clear or remove `ADMIN_SETUP_TOKEN` in your `.env` file.
   - Delete or restrict access to `scripts/setup_admin.php` (never expose `scripts/` over HTTP).
5. Open the application in your browser:
   - Project Root (auto-redirects to `public/`): `http://localhost/TrueReward/`
   - Public Entry Point: `http://localhost/TrueReward/public/`
   - Customer Sign In / Registration: `http://localhost/TrueReward/public/index.php?page=auth/login`
   - Admin Sign In: `http://localhost/TrueReward/public/index.php?page=admin/login`
   - *Optional (Production-Style Apache VirtualHost)*: Point Apache `DocumentRoot` directly to `C:\xampp\htdocs\TrueReward\public` with `AllowOverride All` and update `APP_URL` in `.env` accordingly so internal directories (`app/`, `config/`, `database/`, `storage/`, `tests/`) remain completely outside the web root.
   - *Note*: Authentication, core loyalty workflows, all 12 approved enhancements, admin analytics/reporting, fraud monitoring, and the audit log viewer are live against MySQL/MariaDB.

### Troubleshooting Local Startup
- **HTTP 500 Configuration Error**: Ensure `C:\xampp\htdocs\TrueReward\.env` exists at the project root (not inside `public/`), `APP_IP_HASH_KEY`, `CODE_HMAC_KEY`, and `CODE_ENCRYPTION_KEY` are replaced with real 64-character hex keys (placeholder values are rejected), and `SESSION_COOKIE_SECURE=false` when `APP_ENV=local` over HTTP.
- **HTTP 503 Service Unavailable**: Ensure MySQL/MariaDB is running in XAMPP, `database\schema.sql` has been imported, and `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` are set in `.env`.
- **Directory Listing (`Index of /truereward`)**: Ensure `.htaccess` and `public\.htaccess` are present and `AllowOverride All` + `mod_rewrite` are enabled in `C:\xampp\apache\conf\httpd.conf` (enabled by default in XAMPP).

---

## Seven-Phase Development Plan

- **Phase 1 *(Completed)***: Project planning, architecture and database (`ARCHITECTURE.md`, `ASSUMPTIONS.md`, 21-table InnoDB schema, seed data, `tests/TEST_PLAN.md`).
- **Phase 2 *(Completed)***: Complete frontend UI (15 customer/auth screens, 13 admin screens, shared Bootstrap 5 design system, Chart.js & `html5-qrcode` integration).
- **Phase 3 *(Completed)***: Backend foundation and authentication (`Env`, `Database`, `Session`, `Router`, `Request`, `Response`, `View`, `AuthMiddleware`, `GuestMiddleware`, `RoleMiddleware`, `CsrfMiddleware`, `UserModel`, `RateLimitModel`, `AuditLogModel`, `AuthService`, `AuthController`, and CLI `scripts/setup_admin.php`).
- **Phase 4 *(Completed)***: Core loyalty functionality (admin products/batches CRUD, CSPRNG + HMAC-SHA-256 + AES-256-GCM code generation, pure-PHP ISO/IEC 18004 QR SVG rendering, audited CSV export & reprinting, customer QR/manual claims with row locking and rate limiting, authoritative `points_ledger`, and stock-safe rewards/redemptions).
- **Phase 5 *(Completed)***: Eight approved enhancements plus four additional enhancements (tiers, campaigns, batch tracking, fraud detection, badges & challenges, verified feedback, recommendations, code/batch verification, plain-language failure messages, dashboard reward-gap indicator, configurable expiry nudges/allocations, and instant reward preview).
- **Phase 6 *(Completed — Awaiting Review)***: Admin analytics, testing and security (Chart.js reporting backed by real queries, fraud review actions & filters, paginated audit viewer, automated workflow/concurrency/security tests, security headers/CSV hardening, and responsive UI improvements).
- **Phase 7 *(Next — Pending Approval)***: Documentation and final release (completed `AI_LOG.md`, updated `README.md`/setup guide, final verification report, and release readiness).

---

## Git Commit History & Upcoming Milestones

### Completed Checkpoints
- **Phase 1 (Planning, Architecture & Database)**:
  - `df71f67` — `chore: establish project structure and database architecture`
  - `9ad5e18` — `docs(phase-1): strengthen schema integrity, ledger rules and DB verification`
  - `5e2f66c` — `docs(phase-1): integrate four additional enhancements into blueprint`
  - `b781803` — `docs(phase-1): refine claim reversal allocations, integrity checks and wording`
  - `145a77c` — `docs(phase-1): resolve claim-reversal deficit and negative-balance rules`
- **Phase 2 (Complete Frontend UI)**:
  - `0017a0f` — `feat: build responsive customer and admin interfaces`
  - `7798c39` — `fix(phase-2): clarify QR placeholders and affordable reward gap display`
  - `aca71ab` — `docs(phase-2): sync README and AI_LOG phase plan and status`
- **Phase 3 (Backend Foundation & Authentication)**:
  - `5cd5d9c` — `feat: implement backend core, authentication and role access`
  - `35877b7` — `fix(phase-3): enforce IP hash key requirement, setup concurrency lock and prod cookies`
  - `6a90fb0` — `fix(phase-3): remove visible password fallback in setup_admin`
- **Phase 4 (Core Loyalty Functionality)**:
  - `feat: add products, batches, secure codes, claims, ledger and rewards` *(Current Phase 4 commit)*

### Planned Upcoming Milestones (Phases 5–7)
- **Phase 5**: `feat: implement loyalty enhancements and customer guidance features`
- **Phase 6**: `test: add admin analytics, security hardening and automated tests`
- **Phase 7**: `docs: finalize project documentation and release verification`

---

## Documentation Index

- [ARCHITECTURE.md](ARCHITECTURE.md) — System layers, ER diagram, cryptography, security controls, and transaction workflows.
- [ASSUMPTIONS.md](ASSUMPTIONS.md) — Business rules, configurable defaults, and open decisions.
- [database/README.md](database/README.md) — Schema import, allocation model, and ledger reconciliation guide.
- [tests/TEST_PLAN.md](tests/TEST_PLAN.md) — Planned automated and manual test cases including edge cases.
- [AI_LOG.md](AI_LOG.md) — Record of AI-assisted work, review findings, and verification outcomes.
