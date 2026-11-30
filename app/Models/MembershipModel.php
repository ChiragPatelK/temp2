<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * PDO repository for `membership_tiers` and `customer_memberships`.
 */
final class MembershipModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function allActiveTiers(): array
    {
        $stmt = $this->pdo->query(
            'SELECT * FROM membership_tiers WHERE is_active = 1 ORDER BY min_lifetime_points ASC, sort_order ASC, id ASC'
        );
        return $stmt->fetchAll();
    }

    public function getCustomerMembership(int $userId, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $stmt = $this->pdo->prepare(
            "SELECT cm.*, mt.name AS tier_name, mt.slug AS tier_slug, mt.min_lifetime_points,
                    mt.points_multiplier, mt.sort_order AS tier_sort_order
             FROM customer_memberships cm
             INNER JOIN membership_tiers mt ON mt.id = cm.tier_id
             WHERE cm.user_id = :uid
             LIMIT 1{$lock}"
        );
        $stmt->execute([':uid' => $userId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function upsertCustomerTier(int $userId, int $tierId, int $lifetimePointsCache, bool $upgraded): void
    {
        $upgradedExpr = $upgraded ? 'NOW()' : 'NULL';
        $stmt = $this->pdo->prepare(
            "INSERT INTO customer_memberships (user_id, tier_id, lifetime_points_cache, tier_upgraded_at)
             VALUES (:uid, :tier_id, :lt_pts, {$upgradedExpr})
             ON DUPLICATE KEY UPDATE
               tier_id = VALUES(tier_id),
               lifetime_points_cache = VALUES(lifetime_points_cache),
               tier_upgraded_at = CASE WHEN VALUES(tier_id) <> tier_id THEN NOW() ELSE tier_upgraded_at END"
        );
        $stmt->execute([
            ':uid' => $userId,
            ':tier_id' => $tierId,
            ':lt_pts' => max(0, $lifetimePointsCache),
        ]);
    }
}
