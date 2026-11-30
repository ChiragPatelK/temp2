-- Phase 5 Review Migration: Track all campaigns applied per claim (for stacked campaign limits)
USE `truereward`;

CREATE TABLE IF NOT EXISTS `product_claim_campaigns` (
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
