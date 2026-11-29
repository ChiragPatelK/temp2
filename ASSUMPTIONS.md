# Business Rules & Assumptions — TrueReward

This document records all approved business rules, inferred design assumptions where the original assignment left details open, configurable demo defaults, and remaining unresolved decisions awaiting project owner confirmation before Phase 2+ implementation.

---

## 1. Explicitly Approved Decisions

1. **Roles**: Exactly two application roles exist: `customer` and `admin`.
2. **Authentication Before Claiming**: Customers must register and log in before claiming product codes.
3. **Single-Use Packaging Codes**: Each product code is concealed under a scratch-off layer inside product packaging and can be successfully claimed at most once.
4. **Configurable Base Points**: Each product has configurable `base_points` defined by the admin.
5. **Secure Code Reprinting**: The admin can securely reprint previously generated codes (via AES-256-GCM recovery, admin-only access, and mandatory audit logging).
6. **Manual Reward Management**: Rewards and redemption fulfillment are managed manually by the admin.
7. **Redemption Status Lifecycle**: Primary statuses are `Pending`, `Approved`, and `Fulfilled` (with `Cancelled` supported for pre-fulfillment cancellation & points refund).
8. **First Admin Provisioning**: The first admin account is created via a secure one-time setup script (`scripts/setup_admin.php`), not hardcoded in SQL seeds or public registration.
9. **No Points Expiry by Default**: Earned loyalty points do not expire by default (`POINTS_EXPIRY_DAYS=0`).
10. **Campaign Non-Stacking Default**: At most one eligible active campaign applies per product claim by default (`CAMPAIGN_STACKING_ENABLED=false`).
11. **Rule-Based Recommendations**: Personalized reward recommendations use transparent rule-based logic (matching customer purchase categories, available points, and membership tier), not opaque ML.
12. **Flagging vs. Auto-Banning**: Suspicious activities are logged in `fraud_events` with `review_status = 'flagged'` for admin review rather than automatically labelling a customer as fraudulent or permanently banning them.
13. **Privacy / Location**: Precise customer geolocation (GPS/lat-long) is **not** collected. Only keyed HMAC-SHA-256 hashed IP addresses (`ip_hash`) and short user-agent summaries are stored for security and anomaly detection.

### Purchase-Verification Scope & Limitations

- A concealed, factory-issued code inside product packaging is used as the system's purchase-verification mechanism.
- A successful code claim proves **possession of a valid factory-issued code**.
- It does **not** independently prove a retail transaction or guarantee that the product was purchased from an authorised retailer.
- The project does **not** currently integrate receipts, retailers, or point-of-sale (POS) systems.

---

## 2. Documented Assumptions (Missing Rules Filled Explicitly)

| # | Area | Selected Assumption | Rationale | Configurable? |
| :--- | :--- | :--- | :--- | :--- |
| A1 | **Campaign Selection When Multiple Match** | When multiple active campaigns match a product claim and stacking is disabled, select the single eligible campaign with the lowest `priority` number (tie-broken by highest calculated bonus points, then newest ID). | Guarantees deterministic, predictable bonus calculation without arbitrary SQL ordering. | Yes — via `campaigns.priority` and `CAMPAIGN_STACKING_ENABLED` in `.env`. |
| A2 | **Membership Tier Progression & Claim Reversals** | Membership tiers (`Bronze`, `Silver`, `Gold`, `Platinum`) are evaluated from net lifetime earned points (`GREATEST(COALESCE(SUM(points_delta), 0), 0)` across `claim_base`, `campaign_bonus`, `challenge_reward`, and `claim_reversal`). Redemption debits (`redemption_debit`), `redemption_refund`, and `admin_adjustment` do not alter lifetime tier points; reversed/invalidated claims (`claim_reversal`) reduce `lifetime_points_cache` and re-evaluate `tier_id`. | Spending earned points on rewards should not demote a loyal customer, while reversing an invalid/fraudulent claim must prevent artificially inflated tier status. | Yes — thresholds & multipliers in `membership_tiers` table. |
| A3 | **Tier Multiplier Behavior** | Seeded `membership_tiers.points_multiplier` defaults to `1.00`, `1.10`, `1.25`, `1.50` as configurable demo values; exact application (whether tier multiplier stacks with campaigns or applies to base points only) is a configurable policy. | Supports tier perks cleanly while remaining easy to toggle or adjust before Phase 5. | Yes — `membership_tiers.points_multiplier` & Phase 5 config flag. |
| A4 | **Redemption Cancellation & Refund** | Only `pending` or `approved` redemptions may be cancelled (not `fulfilled`). Cancellation atomically restores `rewards.stock_quantity` and appends a `redemption_refund` credit entry in `points_ledger`. | Prevents lost points on out-of-stock/admin-rejected claims while protecting fulfilled physical/digital dispatches. | Yes — admin permission & customer self-cancel window (see Unresolved Decisions). |
| A5 | **Product Authenticity Verification Access** | Logged-in customers verify product authenticity during the claim flow (or via a dedicated authenticated authenticity check view that inspects code + batch status without consuming an unclaimed code unless claimed). | Aligns with "Customers must log in before claiming points" and prevents unauthenticated anonymous code enumeration/oracle attacks. | Yes — confirm in Unresolved Decisions. |
| A6 | **Recalled or Expired Batches** | Codes belonging to a `recalled` or `inactive` batch cannot earn points; claiming one returns a clear authenticity/recall notice and logs a `recalled_batch_attempt` in `fraud_events` if unexpected. | Protects customers and factory reputation during product recalls. | Yes — `product_batches.status`. |
| A7 | **Product Feedback Eligibility** | Customers may submit at most one optional rating (`1–5`) and comment per verified `product_claim` (`UNIQUE product_claim_id` on `product_feedback`). | Prevents fake/spam reviews from unverified users (Enhancement #6). | Yes — optional `is_visible` moderation flag for admins. |
| A8 | **Code Entropy & Format** | Product codes use 20 characters from a 32-char unambiguous uppercase alphabet (`XXXX-XXXX-XXXX-XXXX-XXXX`, 100-bit CSPRNG entropy) alongside a non-secret `serial_number` for box/reprint tracking. | Eliminates `0/O` and `1/I` manual-entry confusion while keeping guessing computationally infeasible. | Yes — format constants in `CryptoCodeService` (before Phase 4 generation). |
| A9 | **Rate-Limit & Fraud Demo Thresholds** | Demo defaults: 5 failed logins -> 15-min lockout; max 15 claim attempts / 5 invalid attempts per user per 15 min; max 30 claim attempts per IP-hash per 15 min; >= 10 claims/hour triggers a `velocity_anomaly` flag. | Protects XAMPP PHP/MySQL against brute force without blocking normal family/retail usage. | Yes — `.env` variables (`LOGIN_MAX_ATTEMPTS`, `CLAIM_MAX_*`, `VELOCITY_FLAG_*`). |
| A10 | **QR Library Extension Support** | Use a pure-PHP QR generator capable of SVG output (e.g., `chillerlan/php-qrcode`) so QR generation works on default XAMPP PHP 8.2 even when `php_gd` is disabled in `php.ini`. | Local XAMPP PHP 8.2.12 check showed `gd` is not enabled by default. | Yes — SVG default, or enable `extension=gd` in `php.ini` for PNG. |
| A11 | **Challenge & Badge Evaluation Timing** | Monthly challenges and achievement badges are evaluated synchronously at the end of a successful `ProductClaim` (and `Feedback` submission for review badges) inside or immediately chained to the transaction. | Eliminates background worker/cron complexity on XAMPP Windows. | Yes — configurable in `challenges` & `badges` tables. |
| A12 | **Seed Data Security** | `database/seed.sql` seeds catalog, tiers, campaigns, badges, and challenges only; it excludes hardcoded admin passwords and encrypted `product_codes` so no secrets ever reside in SQL files. | Satisfies strict secret-management and one-time admin setup requirements. | Fixed security rule. |

---

## 3. Unresolved Decisions for Project Owner Confirmation

Before implementing Phases 3–6, please confirm the following open questions:

1. **Tier Multiplier vs. Base Points**: Should `membership_tiers.points_multiplier` automatically boost `base_points` on every claim (e.g., Gold gets `1.25x` base points), or should tier levels unlock higher-tier rewards/campaigns only (`1.00x` base points)?
2. **Customer Self-Cancellation of Redemptions**: Can a customer cancel their own `pending` redemption before admin approval, or should only the admin be able to cancel & refund redemptions?
3. **Standalone Authenticity Lookup**: Should logged-in customers have a "Check Authenticity Only" button that reports product/batch info and whether a code is valid/already-redeemed *without* claiming it, or should authenticity verification happen strictly as part of the claim submission?
4. **Reprinting Redeemed Codes**: When an admin reprints a batch, should already `redeemed` or `blocked` codes be automatically skipped (recommended default), or viewable with a watermark/warning?
5. **Points Award on Product Feedback**: Should submitting verified product feedback remain purely optional with no extra points (recommended default to avoid review-farming), or award a small fixed bonus?
