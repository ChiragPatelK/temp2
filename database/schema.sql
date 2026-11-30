-- ============================================================================
-- Smart Loyalty & Product Authenticity Management System (TrueReward)
-- Database Schema (Compatible with MariaDB 10.4+ / MySQL 8.0+ on XAMPP)
-- Storage Engine: InnoDB | Charset: utf8mb4
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `truereward`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `truereward`;

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ----------------------------------------------------------------------------
-- 1. users (Exactly two application roles: customer, admin)
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role` ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(191) NOT NULL,
  `phone` VARCHAR(30) NULL DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `status` ENUM('active', 'suspended', 'locked') NOT NULL DEFAULT 'active',
  `failed_login_attempts` INT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` DATETIME NULL DEFAULT NULL,
  `last_login_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role_status` (`role`, `status`),
  KEY `idx_users_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. membership_tiers (Enhancement 1: Loyalty Membership Levels)
-- ----------------------------------------------------------------------------
CREATE TABLE `membership_tiers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(60) NOT NULL,
  `slug` VARCHAR(60) NOT NULL,
  `min_lifetime_points` INT UNSIGNED NOT NULL,
  `points_multiplier` DECIMAL(4,2) NOT NULL DEFAULT 1.00,
  `badge_color` VARCHAR(20) NOT NULL DEFAULT '#6c757d',
  `perks_summary` TEXT NULL,
  `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_membership_tiers_name` (`name`),
  UNIQUE KEY `uq_membership_tiers_slug` (`slug`),
  UNIQUE KEY `uq_membership_tiers_threshold` (`min_lifetime_points`),
  KEY `idx_membership_tiers_active_sort` (`is_active`, `sort_order`),
  CONSTRAINT `chk_membership_tiers_multiplier` CHECK (`points_multiplier` >= 1.00)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. customer_memberships (Tracks current tier & reconcilable lifetime cache)
-- ----------------------------------------------------------------------------
CREATE TABLE `customer_memberships` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `tier_id` INT UNSIGNED NOT NULL,
  `lifetime_points_cache` INT UNSIGNED NOT NULL DEFAULT 0,
  `tier_upgraded_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customer_memberships_user` (`user_id`),
  KEY `idx_customer_memberships_tier` (`tier_id`),
  CONSTRAINT `fk_customer_memberships_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_customer_memberships_tier`
    FOREIGN KEY (`tier_id`) REFERENCES `membership_tiers` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. products (Factory-manufactured physical products sold in boxes)
-- ----------------------------------------------------------------------------
CREATE TABLE `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sku` VARCHAR(64) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `category` VARCHAR(80) NOT NULL,
  `description` TEXT NULL,
  `base_points` INT UNSIGNED NOT NULL,
  `image_path` VARCHAR(255) NULL DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_sku` (`sku`),
  KEY `idx_products_category_active` (`category`, `is_active`),
  CONSTRAINT `chk_products_base_points` CHECK (`base_points` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. product_batches (Enhancement 3 & 8: Batch Tracking & Authenticity)
-- ----------------------------------------------------------------------------
CREATE TABLE `product_batches` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `batch_code` VARCHAR(64) NOT NULL,
  `manufactured_at` DATE NOT NULL,
  `expires_at` DATE NULL DEFAULT NULL,
  `quantity_planned` INT UNSIGNED NOT NULL DEFAULT 0,
  `factory_line` VARCHAR(64) NULL DEFAULT NULL,
  `status` ENUM('active', 'recalled', 'exhausted', 'inactive') NOT NULL DEFAULT 'active',
  `notes` TEXT NULL,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_product_batches_code` (`batch_code`),
  UNIQUE KEY `uq_product_batches_id_product` (`id`, `product_id`),
  KEY `idx_product_batches_product_status` (`product_id`, `status`),
  KEY `idx_product_batches_created_by` (`created_by`),
  CONSTRAINT `fk_product_batches_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_product_batches_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. product_codes (HMAC-SHA-256 lookup + AES-256-GCM recoverable ciphertext)
--    Plaintext scratch-off codes are NEVER stored in this table.
-- ----------------------------------------------------------------------------
CREATE TABLE `product_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_id` BIGINT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `serial_number` VARCHAR(40) NOT NULL,
  `code_hmac` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code_ciphertext` VARBINARY(255) NOT NULL,
  `code_iv` VARBINARY(16) NOT NULL,
  `code_tag` VARBINARY(16) NOT NULL,
  `key_version` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  `status` ENUM('generated', 'printed', 'redeemed', 'blocked', 'recalled') NOT NULL DEFAULT 'generated',
  `print_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_printed_at` DATETIME NULL DEFAULT NULL,
  `last_printed_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `redeemed_at` DATETIME NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_product_codes_serial` (`serial_number`),
  UNIQUE KEY `uq_product_codes_hmac` (`code_hmac`),
  UNIQUE KEY `uq_product_codes_id_batch_product` (`id`, `batch_id`, `product_id`),
  KEY `idx_product_codes_batch_product` (`batch_id`, `product_id`),
  KEY `idx_product_codes_batch_status` (`batch_id`, `status`),
  KEY `idx_product_codes_product_status` (`product_id`, `status`),
  KEY `idx_product_codes_status_created` (`status`, `created_at`),
  KEY `idx_product_codes_last_printed_by` (`last_printed_by`),
  KEY `idx_product_codes_created_by` (`created_by`),
  CONSTRAINT `fk_product_codes_batch`
    FOREIGN KEY (`batch_id`) REFERENCES `product_batches` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_product_codes_batch_product`
    FOREIGN KEY (`batch_id`, `product_id`) REFERENCES `product_batches` (`id`, `product_id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_product_codes_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_product_codes_last_printed_by`
    FOREIGN KEY (`last_printed_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_product_codes_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. campaigns (Enhancement 2: Smart Bonus Campaigns)
-- ----------------------------------------------------------------------------
CREATE TABLE `campaigns` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `description` TEXT NULL,
  `campaign_type` ENUM('bonus_points', 'multiplier') NOT NULL,
  `bonus_value` DECIMAL(8,2) NOT NULL,
  `applies_to_all_products` TINYINT(1) NOT NULL DEFAULT 0,
  `starts_at` DATETIME NOT NULL,
  `ends_at` DATETIME NOT NULL,
  `priority` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  `min_tier_id` INT UNSIGNED NULL DEFAULT NULL,
  `max_claims_per_user` INT UNSIGNED NULL DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_campaigns_active_window` (`is_active`, `starts_at`, `ends_at`, `priority`),
  KEY `idx_campaigns_min_tier` (`min_tier_id`),
  KEY `idx_campaigns_created_by` (`created_by`),
  CONSTRAINT `fk_campaigns_min_tier`
    FOREIGN KEY (`min_tier_id`) REFERENCES `membership_tiers` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_campaigns_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `chk_campaigns_dates` CHECK (`ends_at` > `starts_at`),
  CONSTRAINT `chk_campaigns_bonus_value` CHECK (`bonus_value` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. campaign_products (Maps targeted products to campaigns)
-- ----------------------------------------------------------------------------
CREATE TABLE `campaign_products` (
  `campaign_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`campaign_id`, `product_id`),
  KEY `idx_campaign_products_product` (`product_id`),
  CONSTRAINT `fk_campaign_products_campaign`
    FOREIGN KEY (`campaign_id`) REFERENCES `campaigns` (`id`)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_campaign_products_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. product_claims (Authoritative record of verified product code claims)
-- ----------------------------------------------------------------------------
CREATE TABLE `product_claims` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `product_code_id` BIGINT UNSIGNED NOT NULL,
  `batch_id` BIGINT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `campaign_id` INT UNSIGNED NULL DEFAULT NULL,
  `base_points_awarded` INT UNSIGNED NOT NULL,
  `bonus_points_awarded` INT UNSIGNED NOT NULL DEFAULT 0,
  `total_points_awarded` INT UNSIGNED NOT NULL,
  `claim_channel` ENUM('qr_scan', 'manual_entry') NOT NULL DEFAULT 'manual_entry',
  `claim_status` ENUM('completed', 'flagged', 'reversed') NOT NULL DEFAULT 'completed',
  `ip_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `user_agent_summary` VARCHAR(255) NULL DEFAULT NULL,
  `claimed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_product_claims_code` (`product_code_id`),
  UNIQUE KEY `uq_product_claims_id_user_product` (`id`, `user_id`, `product_id`),
  KEY `idx_product_claims_code_batch_product` (`product_code_id`, `batch_id`, `product_id`),
  KEY `idx_product_claims_user_date` (`user_id`, `claimed_at`),
  KEY `idx_product_claims_product_date` (`product_id`, `claimed_at`),
  KEY `idx_product_claims_batch` (`batch_id`),
  KEY `idx_product_claims_campaign` (`campaign_id`),
  KEY `idx_product_claims_status` (`claim_status`),
  CONSTRAINT `fk_product_claims_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_product_claims_code`
    FOREIGN KEY (`product_code_id`) REFERENCES `product_codes` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_product_claims_code_batch_product`
    FOREIGN KEY (`product_code_id`, `batch_id`, `product_id`) REFERENCES `product_codes` (`id`, `batch_id`, `product_id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_product_claims_batch`
    FOREIGN KEY (`batch_id`) REFERENCES `product_batches` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_product_claims_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_product_claims_campaign`
    FOREIGN KEY (`campaign_id`) REFERENCES `campaigns` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9b. product_claim_campaigns (Tracks every campaign applied per claim, including stacked)
-- ----------------------------------------------------------------------------
CREATE TABLE `product_claim_campaigns` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_claim_id` BIGINT UNSIGNED NOT NULL,
  `campaign_id` INT UNSIGNED NOT NULL,
  `bonus_points_awarded` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_claim_campaign` (`product_claim_id`, `campaign_id`),
  KEY `idx_pcc_campaign` (`campaign_id`),
  CONSTRAINT `fk_pcc_claim`
    FOREIGN KEY (`product_claim_id`) REFERENCES `product_claims` (`id`)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_pcc_campaign`
    FOREIGN KEY (`campaign_id`) REFERENCES `campaigns` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. rewards (Admin-managed reward catalog; supports rule-based recs)
-- ----------------------------------------------------------------------------
CREATE TABLE `rewards` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `category` VARCHAR(80) NOT NULL,
  `description` TEXT NULL,
  `points_cost` INT UNSIGNED NOT NULL,
  `stock_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  `min_tier_id` INT UNSIGNED NULL DEFAULT NULL,
  `target_product_category` VARCHAR(80) NULL DEFAULT NULL,
  `image_path` VARCHAR(255) NULL DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rewards_active_points` (`is_active`, `points_cost`),
  KEY `idx_rewards_target_category` (`target_product_category`),
  KEY `idx_rewards_min_tier` (`min_tier_id`),
  KEY `idx_rewards_created_by` (`created_by`),
  CONSTRAINT `fk_rewards_min_tier`
    FOREIGN KEY (`min_tier_id`) REFERENCES `membership_tiers` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_rewards_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `chk_rewards_points_cost` CHECK (`points_cost` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. reward_redemptions (Lifecycle: pending -> approved -> fulfilled | cancelled)
-- ----------------------------------------------------------------------------
CREATE TABLE `reward_redemptions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `reward_id` INT UNSIGNED NOT NULL,
  `redemption_code` VARCHAR(32) NOT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `points_spent` INT UNSIGNED NOT NULL,
  `status` ENUM('pending', 'approved', 'fulfilled', 'cancelled') NOT NULL DEFAULT 'pending',
  `delivery_notes` VARCHAR(255) NULL DEFAULT NULL,
  `admin_notes` TEXT NULL,
  `reviewed_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `reviewed_at` DATETIME NULL DEFAULT NULL,
  `fulfilled_at` DATETIME NULL DEFAULT NULL,
  `cancelled_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reward_redemptions_code` (`redemption_code`),
  KEY `idx_reward_redemptions_user_date` (`user_id`, `created_at`),
  KEY `idx_reward_redemptions_status` (`status`, `created_at`),
  KEY `idx_reward_redemptions_reward` (`reward_id`),
  KEY `idx_reward_redemptions_reviewed_by` (`reviewed_by`),
  CONSTRAINT `fk_reward_redemptions_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_reward_redemptions_reward`
    FOREIGN KEY (`reward_id`) REFERENCES `rewards` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_reward_redemptions_reviewed_by`
    FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `chk_reward_redemptions_qty` CHECK (`quantity` > 0),
  CONSTRAINT `chk_reward_redemptions_points` CHECK (`points_spent` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. points_ledger (Authoritative append-only source of truth for points)
--     Available balance = SUM(points_delta) WHERE user_id = ?
-- ----------------------------------------------------------------------------
CREATE TABLE `points_ledger` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `entry_type` ENUM(
    'claim_base',
    'campaign_bonus',
    'challenge_reward',
    'redemption_debit',
    'redemption_refund',
    'admin_adjustment',
    'claim_reversal',
    'points_expiry'
  ) NOT NULL,
  `points_delta` INT NOT NULL,
  `balance_after` INT NOT NULL,
  `unallocated_deficit` INT UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` DATETIME NULL DEFAULT NULL,
  `reference_type` VARCHAR(40) NOT NULL,
  `reference_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `description` VARCHAR(255) NOT NULL,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_points_ledger_user_created` (`user_id`, `created_at`),
  KEY `idx_points_ledger_user_expiry` (`user_id`, `expires_at`, `created_at`),
  KEY `idx_points_ledger_reference` (`reference_type`, `reference_id`),
  KEY `idx_points_ledger_created_by` (`created_by`),
  CONSTRAINT `fk_points_ledger_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_points_ledger_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `chk_points_ledger_nonzero` CHECK (`points_delta` <> 0),
  CONSTRAINT `chk_points_ledger_sign` CHECK (
    (`entry_type` IN ('claim_base', 'campaign_bonus', 'challenge_reward', 'redemption_refund') AND `points_delta` > 0)
    OR (`entry_type` IN ('redemption_debit', 'claim_reversal', 'points_expiry') AND `points_delta` < 0)
    OR (`entry_type` = 'admin_adjustment' AND `points_delta` <> 0)
  ),
  CONSTRAINT `chk_points_ledger_deficit` CHECK (
    ((`entry_type` = 'claim_reversal' OR (`entry_type` = 'admin_adjustment' AND `points_delta` < 0)) AND `unallocated_deficit` <= ABS(`points_delta`))
    OR (`unallocated_deficit` = 0)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. points_ledger_allocations (Tracks FIFO consumption of earning entries)
--     Supports optional configurable points expiry (disabled by default).
-- ----------------------------------------------------------------------------
CREATE TABLE `points_ledger_allocations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `debit_ledger_id` BIGINT UNSIGNED NOT NULL,
  `credit_ledger_id` BIGINT UNSIGNED NOT NULL,
  `allocated_points` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_points_alloc_debit_credit` (`debit_ledger_id`, `credit_ledger_id`),
  KEY `idx_points_alloc_credit` (`credit_ledger_id`),
  CONSTRAINT `fk_points_alloc_debit`
    FOREIGN KEY (`debit_ledger_id`) REFERENCES `points_ledger` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_points_alloc_credit`
    FOREIGN KEY (`credit_ledger_id`) REFERENCES `points_ledger` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `chk_points_alloc_positive` CHECK (`allocated_points` > 0),
  CONSTRAINT `chk_points_alloc_distinct` CHECK (`debit_ledger_id` <> `credit_ledger_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. badges (Enhancement 5: Achievement Badges)
-- ----------------------------------------------------------------------------
CREATE TABLE `badges` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(50) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `rule_type` ENUM(
    'total_claims',
    'distinct_products',
    'lifetime_points',
    'challenge_completions',
    'feedback_count'
  ) NOT NULL,
  `rule_threshold` INT UNSIGNED NOT NULL,
  `icon_name` VARCHAR(64) NOT NULL DEFAULT 'bi-award',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_badges_code` (`code`),
  KEY `idx_badges_active_rule` (`is_active`, `rule_type`),
  CONSTRAINT `chk_badges_threshold` CHECK (`rule_threshold` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. customer_badges (Earned badges per customer)
-- ----------------------------------------------------------------------------
CREATE TABLE `customer_badges` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `badge_id` INT UNSIGNED NOT NULL,
  `awarded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customer_badges_user_badge` (`user_id`, `badge_id`),
  KEY `idx_customer_badges_badge` (`badge_id`),
  CONSTRAINT `fk_customer_badges_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_customer_badges_badge`
    FOREIGN KEY (`badge_id`) REFERENCES `badges` (`id`)
    ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 15. challenges (Enhancement 5: Monthly Challenges)
-- ----------------------------------------------------------------------------
CREATE TABLE `challenges` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(150) NOT NULL,
  `description` TEXT NULL,
  `target_type` ENUM('claims_count', 'distinct_products', 'category_claims') NOT NULL,
  `target_product_category` VARCHAR(80) NULL DEFAULT NULL,
  `target_count` INT UNSIGNED NOT NULL,
  `bonus_points` INT UNSIGNED NOT NULL,
  `period_month` CHAR(7) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `starts_at` DATETIME NOT NULL,
  `ends_at` DATETIME NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_challenges_active_period` (`is_active`, `period_month`, `starts_at`, `ends_at`),
  KEY `idx_challenges_created_by` (`created_by`),
  CONSTRAINT `fk_challenges_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `chk_challenges_target` CHECK (`target_count` > 0),
  CONSTRAINT `chk_challenges_bonus` CHECK (`bonus_points` > 0),
  CONSTRAINT `chk_challenges_dates` CHECK (`ends_at` > `starts_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 16. customer_challenges (Progress & completion per customer per challenge)
-- ----------------------------------------------------------------------------
CREATE TABLE `customer_challenges` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `challenge_id` INT UNSIGNED NOT NULL,
  `progress_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('in_progress', 'completed', 'rewarded') NOT NULL DEFAULT 'in_progress',
  `completed_at` DATETIME NULL DEFAULT NULL,
  `rewarded_at` DATETIME NULL DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customer_challenges_user_challenge` (`user_id`, `challenge_id`),
  KEY `idx_customer_challenges_challenge_status` (`challenge_id`, `status`),
  CONSTRAINT `fk_customer_challenges_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `fk_customer_challenges_challenge`
    FOREIGN KEY (`challenge_id`) REFERENCES `challenges` (`id`)
    ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 17. product_feedback (Enhancement 6: Verified-purchase optional feedback)
-- ----------------------------------------------------------------------------
CREATE TABLE `product_feedback` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `product_claim_id` BIGINT UNSIGNED NOT NULL,
  `rating` TINYINT UNSIGNED NOT NULL,
  `title` VARCHAR(120) NULL DEFAULT NULL,
  `comment` TEXT NULL,
  `is_visible` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_product_feedback_claim` (`product_claim_id`),
  KEY `idx_product_feedback_claim_user_product` (`product_claim_id`, `user_id`, `product_id`),
  KEY `idx_product_feedback_product_visible` (`product_id`, `is_visible`, `created_at`),
  KEY `idx_product_feedback_user` (`user_id`),
  CONSTRAINT `fk_product_feedback_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_product_feedback_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_product_feedback_claim`
    FOREIGN KEY (`product_claim_id`) REFERENCES `product_claims` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_product_feedback_claim_user_product`
    FOREIGN KEY (`product_claim_id`, `user_id`, `product_id`) REFERENCES `product_claims` (`id`, `user_id`, `product_id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `chk_product_feedback_rating` CHECK (`rating` BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 18. fraud_events (Enhancement 4: Suspicious activities flagged for review)
-- ----------------------------------------------------------------------------
CREATE TABLE `fraud_events` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `product_code_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `event_type` ENUM(
    'invalid_code_attempt',
    'duplicate_claim_attempt',
    'rate_limit_exceeded',
    'blocked_code_attempt',
    'recalled_batch_attempt',
    'velocity_anomaly',
    'multi_account_pattern'
  ) NOT NULL,
  `severity` ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
  `review_status` ENUM('flagged', 'under_review', 'dismissed', 'confirmed_abuse') NOT NULL DEFAULT 'flagged',
  `details_json` TEXT NULL,
  `ip_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `reviewed_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `reviewed_at` DATETIME NULL DEFAULT NULL,
  `resolution_notes` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_fraud_events_review_created` (`review_status`, `severity`, `created_at`),
  KEY `idx_fraud_events_user` (`user_id`, `created_at`),
  KEY `idx_fraud_events_code` (`product_code_id`),
  KEY `idx_fraud_events_reviewed_by` (`reviewed_by`),
  CONSTRAINT `fk_fraud_events_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_fraud_events_code`
    FOREIGN KEY (`product_code_id`) REFERENCES `product_codes` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT `fk_fraud_events_reviewed_by`
    FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 19. rate_limit_buckets (Server-side brute-force & request throttling)
-- ----------------------------------------------------------------------------
CREATE TABLE `rate_limit_buckets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scope_key` VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `attempt_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `window_started_at` DATETIME NOT NULL,
  `blocked_until` DATETIME NULL DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rate_limit_scope` (`scope_key`),
  KEY `idx_rate_limit_blocked` (`blocked_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 20. audit_logs (Immutable security & administrative action audit trail)
--     Never store plaintext product codes or passwords in metadata_json.
-- ----------------------------------------------------------------------------
CREATE TABLE `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `actor_role` ENUM('customer', 'admin', 'system') NOT NULL DEFAULT 'system',
  `action` VARCHAR(80) NOT NULL,
  `resource_type` VARCHAR(50) NOT NULL,
  `resource_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `metadata_json` TEXT NULL,
  `ip_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_logs_actor` (`actor_user_id`, `created_at`),
  KEY `idx_audit_logs_action` (`action`, `created_at`),
  KEY `idx_audit_logs_resource` (`resource_type`, `resource_id`),
  CONSTRAINT `fk_audit_logs_actor`
    FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
