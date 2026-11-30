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
}
