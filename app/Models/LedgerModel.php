<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * PDO repository for authoritative append-only `points_ledger`.
 */
final class LedgerModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function getAvailableBalance(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(points_delta), 0) FROM points_ledger WHERE user_id = :user_id');
        $stmt->execute([':user_id' => $userId]);
        return (int)$stmt->fetchColumn();
    }

    public function getLifetimePoints(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT GREATEST(COALESCE(SUM(points_delta), 0), 0)
             FROM points_ledger
             WHERE user_id = :user_id
               AND entry_type IN ('claim_base', 'campaign_bonus', 'challenge_reward', 'claim_reversal')"
        );
        $stmt->execute([':user_id' => $userId]);
        return (int)$stmt->fetchColumn();
    }

    public function getRedeemedTotal(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(ABS(points_delta)), 0)
             FROM points_ledger
             WHERE user_id = :user_id AND entry_type = 'redemption_debit'"
        );
        $stmt->execute([':user_id' => $userId]);
        return (int)$stmt->fetchColumn();
    }

    public function getHistoryByUser(int $userId, int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM points_ledger WHERE user_id = :user_id ORDER BY id DESC LIMIT :lim'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function insertEntry(
        int $userId,
        string $entryType,
        int $pointsDelta,
        int $balanceAfter,
        string $referenceType,
        ?int $referenceId,
        string $description,
        ?int $createdBy = null,
        int $unallocatedDeficit = 0,
        ?string $expiresAt = null
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO points_ledger
             (user_id, entry_type, points_delta, balance_after, unallocated_deficit, expires_at,
              reference_type, reference_id, description, created_by)
             VALUES
             (:user_id, :entry_type, :points_delta, :balance_after, :unallocated_deficit, :expires_at,
              :reference_type, :reference_id, :description, :created_by)'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':entry_type', $entryType, PDO::PARAM_STR);
        $stmt->bindValue(':points_delta', $pointsDelta, PDO::PARAM_INT);
        $stmt->bindValue(':balance_after', $balanceAfter, PDO::PARAM_INT);
        $stmt->bindValue(':unallocated_deficit', $unallocatedDeficit, PDO::PARAM_INT);
        $stmt->bindValue(':expires_at', $expiresAt, $expiresAt === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':reference_type', $referenceType, PDO::PARAM_STR);
        $stmt->bindValue(':reference_id', $referenceId, $referenceId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':description', mb_substr($description, 0, 255), PDO::PARAM_STR);
        $stmt->bindValue(':created_by', $createdBy, $createdBy === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->execute();
        return (int)$this->pdo->lastInsertId();
    }
}
