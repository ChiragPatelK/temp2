-- ============================================================================
-- Smart Loyalty & Product Authenticity Management System (TrueReward)
-- Demonstration Seed Data (Run AFTER schema.sql)
--
-- SECURITY NOTE:
--   * No real passwords, API keys, or cryptographic secrets are included here.
--   * The first Admin account must be created using the one-time setup script
--     planned in Phase 3 (scripts/setup_admin.php).
--   * Encrypted product codes (product_codes) must be generated via the
--     application using environment-configured CODE_HMAC_KEY and
--     CODE_ENCRYPTION_KEY (Phase 4).
-- ============================================================================

USE `truereward`;

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Membership Tiers (Configurable demo defaults)
-- ----------------------------------------------------------------------------
INSERT INTO `membership_tiers`
  (`id`, `name`, `slug`, `min_lifetime_points`, `points_multiplier`, `badge_color`, `perks_summary`, `sort_order`, `is_active`)
VALUES
  (1, 'Bronze',   'bronze',   0,    1.00, '#8d5524', 'Standard base points on every verified product claim and access to starter rewards.', 1, 1),
  (2, 'Silver',   'silver',   500,  1.10, '#6c757d', '10% tier bonus multiplier (when enabled) and priority Silver-tier reward access.', 2, 1),
  (3, 'Gold',     'gold',     1500, 1.25, '#d4a017', '25% tier bonus multiplier (when enabled) and access to premium merchandise.', 3, 1),
  (4, 'Platinum', 'platinum', 3500, 1.50, '#0dcaf0', '50% tier bonus multiplier (when enabled) and exclusive limited-edition rewards.', 4, 1);

-- ----------------------------------------------------------------------------
-- 2. Sample Factory Products
-- ----------------------------------------------------------------------------
INSERT INTO `products`
  (`id`, `sku`, `name`, `category`, `description`, `base_points`, `image_path`, `is_active`)
VALUES
  (1, 'TR-BEV-001', 'PureRoast Heritage Coffee 250g', 'Beverages',
      'Small-batch roasted Arabica coffee sealed in tamper-evident factory box packaging.', 100, NULL, 1),
  (2, 'TR-BEV-002', 'Ceylon Reserve Green Tea Box (50 Bags)', 'Beverages',
      'Single-origin loose-leaf tea sachets with concealed inner scratch-off verification code.', 80, NULL, 1),
  (3, 'TR-CARE-001', 'BotaniShield Herbal Moisturizer 150ml', 'Personal Care',
      'Dermatologist-tested daily hydrating cream packaged with batch-tracked security code.', 150, NULL, 1),
  (4, 'TR-CARE-002', 'VitalGlow Vitamin C Serum 30ml', 'Personal Care',
      'Concentrated antioxidant facial serum in UV-protected boxed glass dropper bottle.', 200, NULL, 1),
  (5, 'TR-HOME-001', 'EcoClean Multi-Surface Concentrate 1L', 'Home Care',
      'Plant-derived household cleaning concentrate with recyclable factory carton.', 120, NULL, 1);

-- ----------------------------------------------------------------------------
-- 3. Sample Production Batches
-- ----------------------------------------------------------------------------
INSERT INTO `product_batches`
  (`id`, `product_id`, `batch_code`, `manufactured_at`, `expires_at`, `quantity_planned`, `factory_line`, `status`, `notes`, `created_by`)
VALUES
  (1, 1, 'BATCH-2026-11-COF01', '2026-11-01', '2027-11-01', 500, 'Line-A1', 'active', 'Initial Q4 2026 coffee production run.', NULL),
  (2, 2, 'BATCH-2026-11-TEA01', '2026-11-05', '2028-05-05', 400, 'Line-A2', 'active', 'Reserve green tea export & retail run.', NULL),
  (3, 3, 'BATCH-2026-11-MOI01', '2026-11-10', '2028-11-10', 300, 'Line-B1', 'active', 'Standard retail moisturizer batch.', NULL),
  (4, 4, 'BATCH-2026-11-SER01', '2026-11-12', '2028-05-12', 250, 'Line-B2', 'active', 'Vitamin C serum batch with inner flap QR seal.', NULL),
  (5, 5, 'BATCH-2026-10-CLN01', '2026-10-15', '2028-10-15', 600, 'Line-C1', 'active', 'Home care concentrate Q4 batch.', NULL);

-- ----------------------------------------------------------------------------
-- 4. Sample Rewards Catalog (Admin-managed, supports rule-based recommendations)
-- ----------------------------------------------------------------------------
INSERT INTO `rewards`
  (`id`, `name`, `category`, `description`, `points_cost`, `stock_quantity`, `min_tier_id`, `target_product_category`, `image_path`, `is_active`, `created_by`)
VALUES
  (1, 'Insulated Stainless Travel Mug', 'Merchandise',
      'Double-walled 400ml branded travel mug ideal for coffee and tea lovers.', 300, 50, 1, 'Beverages', NULL, 1, NULL),
  (2, '$10 Official Store Voucher', 'Vouchers',
      'Redeemable discount voucher code for any TrueReward partner retail purchase.', 500, 100, 1, NULL, NULL, 1, NULL),
  (3, 'Botanical Travel Skincare Pouch', 'Lifestyle',
      'Compact waterproof toiletry kit tailored for Personal Care customers.', 650, 30, 2, 'Personal Care', NULL, 1, NULL),
  (4, 'Eco-Friendly Microfiber Cleaning Kit', 'Home & Living',
      'Reusable 5-piece microfiber cloth and spray bottle bundle.', 400, 40, 1, 'Home Care', NULL, 1, NULL),
  (5, 'Artisan Ceramic Pour-Over Set', 'Merchandise',
      'Limited-edition ceramic coffee dripper and carafe for Gold and Platinum members.', 1200, 15, 3, 'Beverages', NULL, 1, NULL),
  (6, 'VIP Factory Tasting & Gift Hamper', 'Experiences',
      'Curated full-size assortment box reserved for Platinum members.', 2500, 10, 4, NULL, NULL, 1, NULL);

-- ----------------------------------------------------------------------------
-- 5. Sample Smart Bonus Campaigns (Default: non-stacking, priority-selected)
-- ----------------------------------------------------------------------------
INSERT INTO `campaigns`
  (`id`, `name`, `description`, `campaign_type`, `bonus_value`, `applies_to_all_products`, `starts_at`, `ends_at`, `priority`, `min_tier_id`, `max_claims_per_user`, `is_active`, `created_by`)
VALUES
  (1, 'Winter Warmth Double Beverages', 'Earn 2x base points on eligible Beverage boxes during the seasonal campaign.',
      'multiplier', 2.00, 0, '2026-11-01 00:00:00', '2027-01-31 23:59:59', 10, 1, 5, 1, NULL),
  (2, 'Skincare Welcome Bonus (+50 Pts)', 'Flat +50 bonus points on verified Personal Care product claims.',
      'bonus_points', 50.00, 0, '2026-11-01 00:00:00', '2027-02-28 23:59:59', 20, 1, 3, 1, NULL);

INSERT INTO `campaign_products` (`campaign_id`, `product_id`) VALUES
  (1, 1),
  (1, 2),
  (2, 3),
  (2, 4);

-- ----------------------------------------------------------------------------
-- 6. Sample Achievement Badges
-- ----------------------------------------------------------------------------
INSERT INTO `badges`
  (`id`, `code`, `name`, `description`, `rule_type`, `rule_threshold`, `icon_name`, `is_active`)
VALUES
  (1, 'FIRST_SCAN',      'First Validated Code',   'Successfully claim your first valid factory-issued product code.', 'total_claims',          1,    'bi-patch-check', 1),
  (2, 'COLLECTOR_5',     'Brand Collector',        'Complete 5 verified product code claims.',                        'total_claims',          5,    'bi-collection',  1),
  (3, 'EXPLORER_3',      'Product Explorer',       'Claim valid factory-issued codes across 3 different products.',   'distinct_products',     3,    'bi-compass',     1),
  (4, 'POINTS_1000',     'Millennium Earner',      'Accumulate 1,000 lifetime loyalty points.',                       'lifetime_points',       1000, 'bi-gem',         1),
  (5, 'REVIEWER_3',      'Trusted Reviewer',       'Submit verified feedback on 3 claimed products.',                 'feedback_count',        3,    'bi-chat-heart',  1),
  (6, 'CHALLENGE_HERO',  'Challenge Finisher',     'Complete your first monthly loyalty challenge.',                  'challenge_completions', 1,    'bi-trophy',      1);

-- ----------------------------------------------------------------------------
-- 7. Sample Monthly Challenges
-- ----------------------------------------------------------------------------
INSERT INTO `challenges`
  (`id`, `title`, `description`, `target_type`, `target_product_category`, `target_count`, `bonus_points`, `period_month`, `starts_at`, `ends_at`, `is_active`, `created_by`)
VALUES
  (1, 'December Beverage Trio',
      'Verify 3 Beverage product boxes this month to earn 150 bonus points.',
      'category_claims', 'Beverages', 3, 150, '2026-12', '2026-12-01 00:00:00', '2026-12-31 23:59:59', 1, NULL),
  (2, 'Variety Discovery Challenge',
      'Claim valid factory-issued codes from 2 distinct products in the same month for 120 bonus points.',
      'distinct_products', NULL, 2, 120, '2026-12', '2026-12-01 00:00:00', '2026-12-31 23:59:59', 1, NULL);
