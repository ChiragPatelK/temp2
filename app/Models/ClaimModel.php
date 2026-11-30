<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * PDO repository for `product_claims`.
 */
final class ClaimModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function findByCodeId(int $productCodeId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, user_id, product_code_id, claimed_at, claim_status
             FROM product_claims
             WHERE product_code_id = :code_id
             LIMIT 1'
        );
        $stmt->execute([':code_id' => $productCodeId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function countUserClaimsInLastHour(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM product_claims
             WHERE user_id = :user_id AND claimed_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)'
        );
        $stmt->execute([':user_id' => $userId]);
        return (int)$stmt->fetchColumn();
    }

    public function insertClaim(
        int $userId,
        int $productCodeId,
        int $batchId,
        int $productId,
        ?int $campaignId,
        int $basePoints,
        int $bonusPoints,
        string $channel,
        string $status,
        string $ipHash,
        string $userAgentSummary
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO product_claims
             (user_id, product_code_id, batch_id, product_id, campaign_id, base_points_awarded,
              bonus_points_awarded, total_points_awarded, claim_channel, claim_status, ip_hash, user_agent_summary)
             VALUES
             (:user_id, :code_id, :batch_id, :product_id, :campaign_id, :base_pts,
              :bonus_pts, :total_pts, :channel, :status, :ip_hash, :ua)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':code_id' => $productCodeId,
            ':batch_id' => $batchId,
            ':product_id' => $productId,
            ':campaign_id' => $campaignId,
            ':base_pts' => $basePoints,
            ':bonus_pts' => $bonusPoints,
            ':total_pts' => $basePoints + $bonusPoints,
            ':channel' => $channel,
            ':status' => $status,
            ':ip_hash' => $ipHash,
            ':ua' => mb_substr($userAgentSummary, 0, 255),
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function insertClaimCampaign(int $claimId, int $campaignId, int $bonusPoints): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO product_claim_campaigns (product_claim_id, campaign_id, bonus_points_awarded)
             VALUES (:claim_id, :campaign_id, :bonus)'
        );
        $stmt->execute([
            ':claim_id' => $claimId,
            ':campaign_id' => $campaignId,
            ':bonus' => max(0, $bonusPoints),
        ]);
    }

    /**
     * Returns distinct product categories claimed by the customer (most recent first).
     */
    public function getClaimedProductCategories(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.category, COUNT(*) AS cnt, MAX(pc.claimed_at) AS last_claimed
             FROM product_claims pc
             INNER JOIN products p ON p.id = pc.product_id
             WHERE pc.user_id = :uid AND pc.claim_status <> 'reversed'
             GROUP BY p.category
             ORDER BY cnt DESC, last_claimed DESC"
        );
        $stmt->execute([':uid' => $userId]);
        return array_column($stmt->fetchAll(), 'category');
    }

    public function findByIdForUpdate(int $claimId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM product_claims WHERE id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $claimId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function markReversed(int $claimId): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE product_claims SET claim_status = 'reversed' WHERE id = :id AND claim_status <> 'reversed'"
        );
        $stmt->execute([':id' => $claimId]);
        return $stmt->rowCount() === 1;
    }
}
