# TrueReward — Smart Loyalty & Product Authenticity Management System

A secure PHP & MySQL (XAMPP) web application enabling a physical-goods manufacturer to validate factory-issued codes inside sealed packaging, reward verified code claims, prevent code fraud, and manage loyalty operations through an admin portal.

> **Current Project Stage**: **Phase 2 — Complete Frontend UI** *(Completed — awaiting review and approval before starting Phase 3. The UI currently runs as a static sample-data demo; backend authentication, database queries, and persistence are not implemented yet.)*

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

## Development Setup & Current Frontend Preview

### 1. Previewing the Phase 2 Frontend UI (Sample Data Only)

The current repository includes a **frontend-only UI preview** (`public/index.php` and `app/Views/`). Form submissions, login/registration, QR scans, claims, reward redemptions, and admin modals operate strictly on static sample fixtures (`app/Views/sample_data.php`) and **do not** persist changes or connect to MySQL yet.

1. Place this repository inside your XAMPP web root:
   `C:\xampp\htdocs\TrueReward`
2. Start **Apache** in the XAMPP Control Panel (or run PHP's local dev server inside `public/` for preview).
3. Open `http://localhost/TrueReward/public/index.php` in your browser to navigate the customer portal, or `http://localhost/TrueReward/public/index.php?page=admin/dashboard` for the admin portal.

### 2. Preparing the Database & Environment (Phase 1 Foundation)

Backend database connectivity, `.env` loading, and cryptographic key usage will be implemented in **Phases 3–4**. To inspect or prepare the database schema locally now:

1. Copy `.env.example` to `.env` for future backend configuration:
   ```powershell
   Copy-Item .env.example .env
   ```
2. Start **MySQL** in the XAMPP Control Panel and import the schema and sample catalog seed data:
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root < database\schema.sql
   C:\xampp\mysql\bin\mysql.exe -u root < database\seed.sql
   ```
   *(See [database/README.md](database/README.md) for schema details and ledger reconciliation queries.)*

---

## Seven-Phase Development Plan

- **Phase 1 *(Completed)***: Project planning, architecture and database (`ARCHITECTURE.md`, `ASSUMPTIONS.md`, 21-table InnoDB schema, seed data, `tests/TEST_PLAN.md`).
- **Phase 2 *(Completed — Awaiting Review)***: Complete frontend UI (15 customer/auth screens, 13 admin screens, shared Bootstrap 5 design system, Chart.js & `html5-qrcode` integration using sample data only).
- **Phase 3 *(Next — Pending Approval)***: Backend foundation and authentication (configuration/env loader, PDO database layer, router, sessions, CSRF, role middleware, customer registration/login, one-time admin setup).
- **Phase 4**: Core loyalty functionality (products, batches, CSPRNG + HMAC-SHA-256 + AES-256-GCM code generation, QR rendering/reprinting, claims, authoritative `points_ledger`, and rewards/redemptions).
- **Phase 5**: Eight approved enhancements plus four additional enhancements (tiers, campaigns, batch tracking, fraud detection, badges & challenges, verified feedback, recommendations, code/batch verification, plain-language failure messages, dashboard reward-gap indicator, configurable expiry nudges/allocations, and instant reward preview).
- **Phase 6**: Admin analytics, testing and security (Chart.js reporting backed by real queries, fraud review actions, audit views, automated workflow/concurrency/security tests, and security hardening).
- **Phase 7**: Documentation and final release (completed `AI_LOG.md`, updated `README.md`/setup guide, final verification report, and release readiness).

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

### Planned Upcoming Milestones (Phases 3–7)
- **Phase 3**: `feat: implement backend core, authentication and role access`
- **Phase 4**: `feat: add products, batches, secure codes, claims, ledger and rewards`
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
