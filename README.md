# TrueReward — Smart Loyalty & Product Authenticity Management System

A secure PHP & MySQL (XAMPP) web application enabling a physical-goods manufacturer to validate factory-issued codes inside sealed packaging, reward verified code claims, prevent code fraud, and manage loyalty operations through an admin portal.

> **Current Project Stage**: **Phase 1 — Project Discovery, Architecture and Database Design** (Documentation, architecture, folder structure, `.env.example`, and MySQL/MariaDB schema & seed deliverables).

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

## Initial Development Setup (Phase 1)

1. Place this repository inside your XAMPP web root:
   `C:\xampp\htdocs\TrueReward`
2. Copy `.env.example` to `.env` and configure your database credentials and fresh 256-bit cryptographic keys (generated in later setup):
   ```powershell
   Copy-Item .env.example .env
   ```
3. Start **Apache** and **MySQL** in the XAMPP Control Panel.
4. Import the database schema and demonstration seed data:
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root < database\schema.sql
   C:\xampp\mysql\bin\mysql.exe -u root < database\seed.sql
   ```
   *(See [database/README.md](database/README.md) for details.)*

---

## Seven-Phase Development Plan & Planned Modules

- **Phase 1 (Current)**: Discovery, modular architecture, security design, 21-table InnoDB schema (including optional expiry allocation design), seed data, test plan, and documentation.
- **Phase 2**: Core bootstrap, configuration/env loader, PDO database wrapper, front-controller router, and responsive Bootstrap 5 layouts.
- **Phase 3**: Authentication (`users`, registration, login, lockout, CSRF, role middleware, one-time admin setup script).
- **Phase 4**: Product & batch management, CSPRNG + HMAC-SHA-256 + AES-256-GCM code generation, QR rendering, and audited admin reprinting.
- **Phase 5**: Customer code claiming (QR & manual) with plain-language failure messages, authoritative `points_ledger` (plus optional expiry/FIFO allocation hooks), reward catalog, instant reward preview, points-to-reward gap dashboard widget, stock-safe redemptions, cancellations, and admin fulfillment.
- **Phase 6**: Campaigns, membership tiers, badges, monthly challenges, verified product feedback, rule-based recommendations, expiry nudges (when enabled), fraud monitoring, and Chart.js reporting.
- **Phase 7**: Automated workflow & security test suite, edge-case verification against the documented test plan, and final documentation polish.

---

## Planned Git Commit Milestones (8 Checkpoints)

1. `chore: establish project structure and database architecture` *(Phase 1 — Current)*
2. `feat: implement core framework and responsive UI layouts` *(Phase 2)*
3. `feat: implement authentication and role-based access` *(Phase 3)*
4. `feat: add secure product code generation, QR and audited reprinting` *(Phase 4)*
5. `feat: implement product claims, points ledger and reward redemptions` *(Phase 5)*
6. `feat: add tiers, campaigns, challenges, badges and recommendations` *(Phase 6a)*
7. `feat: add product feedback, fraud monitoring and admin analytics` *(Phase 6b)*
8. `test: add core workflow, security tests and final documentation` *(Phase 7)*

---

## Documentation Index

- [ARCHITECTURE.md](ARCHITECTURE.md) — System layers, ER diagram, cryptography, security controls, and transaction workflows.
- [ASSUMPTIONS.md](ASSUMPTIONS.md) — Business rules, configurable defaults, and open decisions.
- [database/README.md](database/README.md) — Schema import, allocation model, and ledger reconciliation guide.
- [tests/TEST_PLAN.md](tests/TEST_PLAN.md) — Planned automated and manual test cases including edge cases.
- [AI_LOG.md](AI_LOG.md) — Record of AI-assisted work, review findings, and verification outcomes.
