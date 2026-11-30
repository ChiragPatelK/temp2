<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * PDO repository for `campaigns` and `campaign_products`.
 */
final class CampaignModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function allAdmin(): array
    {
        $sql = 'SELECT c.*,
                       mt.name AS min_tier_name,
                       GROUP_CONCAT(p.name ORDER BY p.name SEPARATOR ", ") AS product_names,
                       GROUP_CONCAT(p.id ORDER BY p.id SEPARATOR ",") AS product_ids
                FROM campaigns c
                LEFT JOIN membership_tiers mt ON mt.id = c.min_tier_id
                LEFT JOIN campaign_products cp ON cp.campaign_id = c.id
                LEFT JOIN products p ON p.id = cp.product_id
                GROUP BY c.id
                ORDER BY c.is_active DESC, c.priority ASC, c.id DESC';
        return $this->pdo->query($sql)->fetchAll();
    }

    public function allActiveVisible(): array
    {
        $sql = 'SELECT c.*,
                       mt.name AS min_tier_name,
                       GROUP_CONCAT(p.name ORDER BY p.name SEPARATOR ", ") AS product_names
                FROM campaigns c
                LEFT JOIN membership_tiers mt ON mt.id = c.min_tier_id
                LEFT JOIN campaign_products cp ON cp.campaign_id = c.id
                LEFT JOIN products p ON p.id = cp.product_id
                WHERE c.is_active = 1 AND c.ends_at >= NOW()
                GROUP BY c.id
                ORDER BY c.priority ASC, c.starts_at ASC, c.id DESC';
        return $this->pdo->query($sql)->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM campaigns WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function create(
        string $name,
        ?string $description,
        string $campaignType,
        float $bonusValue,
        bool $appliesToAll,
        string $startsAt,
        string $endsAt,
        int $priority,
        ?int $minTierId,
        ?int $maxClaimsPerUser,
        bool $isActive,
        int $createdBy,
        array $productIds
    ): int {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO campaigns
                 (name, description, campaign_type, bonus_value, applies_to_all_products, starts_at, ends_at,
                  priority, min_tier_id, max_claims_per_user, is_active, created_by)
                 VALUES
                 (:name, :description, :type, :bonus_value, :all_products, :starts_at, :ends_at,
                  :priority, :min_tier_id, :max_claims, :is_active, :created_by)'
            );
            $stmt->execute([
                ':name' => trim($name),
                ':description' => ($description !== null && trim($description) !== '') ? trim($description) : null,
                ':type' => $campaignType,
                ':bonus_value' => $bonusValue,
                ':all_products' => $appliesToAll ? 1 : 0,
                ':starts_at' => $startsAt,
                ':ends_at' => $endsAt,
                ':priority' => $priority,
                ':min_tier_id' => $minTierId,
                ':max_claims' => $maxClaimsPerUser,
                ':is_active' => $isActive ? 1 : 0,
                ':created_by' => $createdBy,
            ]);
            $campaignId = (int)$this->pdo->lastInsertId();
            $this->syncProducts($campaignId, $appliesToAll ? [] : $productIds);
            $this->pdo->commit();
            return $campaignId;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function update(
        int $id,
        string $name,
        ?string $description,
        string $campaignType,
        float $bonusValue,
        bool $appliesToAll,
        string $startsAt,
        string $endsAt,
        int $priority,
        ?int $minTierId,
        ?int $maxClaimsPerUser,
        bool $isActive,
        array $productIds
    ): void {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE campaigns
                 SET name = :name, description = :description, campaign_type = :type,
                     bonus_value = :bonus_value, applies_to_all_products = :all_products,
                     starts_at = :starts_at, ends_at = :ends_at, priority = :priority,
                     min_tier_id = :min_tier_id, max_claims_per_user = :max_claims, is_active = :is_active
                 WHERE id = :id'
            );
            $stmt->execute([
                ':id' => $id,
                ':name' => trim($name),
                ':description' => ($description !== null && trim($description) !== '') ? trim($description) : null,
                ':type' => $campaignType,
                ':bonus_value' => $bonusValue,
                ':all_products' => $appliesToAll ? 1 : 0,
                ':starts_at' => $startsAt,
                ':ends_at' => $endsAt,
                ':priority' => $priority,
                ':min_tier_id' => $minTierId,
                ':max_claims' => $maxClaimsPerUser,
                ':is_active' => $isActive ? 1 : 0,
            ]);
            $this->syncProducts($id, $appliesToAll ? [] : $productIds);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function syncProducts(int $campaignId, array $productIds): void
    {
        $del = $this->pdo->prepare('DELETE FROM campaign_products WHERE campaign_id = :cid');
        $del->execute([':cid' => $campaignId]);
        if (empty($productIds)) {
            return;
        }
        $ins = $this->pdo->prepare('INSERT IGNORE INTO campaign_products (campaign_id, product_id) VALUES (:cid, :pid)');
        foreach (array_unique(array_map('intval', $productIds)) as $pid) {
            if ($pid > 0) {
                $ins->execute([':cid' => $campaignId, ':pid' => $pid]);
            }
        }
    }

    /**
     * Returns all active, in-window, tier-eligible, under-cap campaigns matching this product & user.
     */
    public function findEligibleForClaim(int $userId, int $productId, int $customerTierSortOrder): array
    {
        $sql = 'SELECT c.*
                FROM campaigns c
                LEFT JOIN campaign_products cp ON cp.campaign_id = c.id AND cp.product_id = :pid
                LEFT JOIN membership_tiers mt ON mt.id = c.min_tier_id
                WHERE c.is_active = 1
                  AND c.starts_at <= NOW()
                  AND c.ends_at >= NOW()
                  AND (c.applies_to_all_products = 1 OR cp.product_id IS NOT NULL)
                  AND (c.min_tier_id IS NULL OR COALESCE(mt.sort_order, 1) <= :tier_sort)
                  AND (
                    c.max_claims_per_user IS NULL OR
                    (SELECT COUNT(DISTINCT pc.id)
                     FROM product_claims pc
                     LEFT JOIN product_claim_campaigns pcc ON pcc.product_claim_id = pc.id
                     WHERE pc.user_id = :uid
                       AND pc.claim_status <> "reversed"
                       AND (pcc.campaign_id = c.id OR pc.campaign_id = c.id)) < c.max_claims_per_user
                  )
                ORDER BY c.priority ASC, c.id DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':pid' => $productId,
            ':uid' => $userId,
            ':tier_sort' => $customerTierSortOrder,
        ]);
        return $stmt->fetchAll();
    }
}
