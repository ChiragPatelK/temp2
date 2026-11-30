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

    public function getPdo(): PDO
    {
        return $this->pdo;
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
               AND (entry_type IN ('claim_base', 'campaign_bonus', 'challenge_reward', 'claim_reversal')
                    OR (entry_type = 'admin_adjustment' AND reference_type = 'challenge'))"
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

    /**
     * Allocates a normal debit (redemption_debit or points_expiry) FIFO against unconsumed positive credits.
     * Must be called inside an active DB transaction after locking the user row.
     */
    public function allocateFifoDebit(int $userId, int $debitLedgerId, int $debitAmount, ?string $maxExpiresAt = null): int
    {
        if ($debitAmount <= 0) {
            return 0;
        }

        $expiryClause = $maxExpiresAt !== null ? 'AND pl.expires_at IS NOT NULL AND pl.expires_at <= :max_exp' : '';
        $sql = "SELECT pl.id, pl.points_delta,
                       COALESCE((SELECT SUM(pla.allocated_points) FROM points_ledger_allocations pla WHERE pla.credit_ledger_id = pl.id), 0) AS already_allocated
                FROM points_ledger pl
                WHERE pl.user_id = :uid
                  AND pl.points_delta > 0
                  {$expiryClause}
                ORDER BY (pl.expires_at IS NULL) ASC, pl.expires_at ASC, pl.created_at ASC, pl.id ASC
                FOR UPDATE";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        if ($maxExpiresAt !== null) {
            $stmt->bindValue(':max_exp', $maxExpiresAt, PDO::PARAM_STR);
        }
        $stmt->execute();

        $remainingToAllocate = $debitAmount;
        $totalAllocated = 0;
        $ins = $this->pdo->prepare(
            'INSERT INTO points_ledger_allocations (debit_ledger_id, credit_ledger_id, allocated_points)
             VALUES (:debit_id, :credit_id, :pts)'
        );

        foreach ($stmt->fetchAll() as $credit) {
            if ($remainingToAllocate <= 0) {
                break;
            }
            $unconsumed = (int)$credit['points_delta'] - (int)$credit['already_allocated'];
            if ($unconsumed <= 0) {
                continue;
            }
            $take = min($remainingToAllocate, $unconsumed);
            $ins->execute([
                ':debit_id' => $debitLedgerId,
                ':credit_id' => (int)$credit['id'],
                ':pts' => $take,
            ]);
            $remainingToAllocate -= $take;
            $totalAllocated += $take;
        }

        return $totalAllocated;
    }

    /**
     * Allocates a claim_reversal ONLY against the exact earning entries of the invalidated product_claim.
     * Never consumes unrelated credits; returns ['allocated' => int, 'unallocated_deficit' => int].
     */
    public function allocateClaimReversal(int $claimId, int $reversalLedgerId, int $reversalAmount): array
    {
        if ($reversalAmount <= 0) {
            return ['allocated' => 0, 'unallocated_deficit' => 0];
        }

        $stmt = $this->pdo->prepare(
            "SELECT pl.id, pl.points_delta,
                    COALESCE((SELECT SUM(pla.allocated_points) FROM points_ledger_allocations pla WHERE pla.credit_ledger_id = pl.id), 0) AS already_allocated
             FROM points_ledger pl
             WHERE pl.reference_type = 'product_claim'
               AND pl.reference_id = :claim_id
               AND pl.points_delta > 0
             ORDER BY pl.id ASC
             FOR UPDATE"
        );
        $stmt->execute([':claim_id' => $claimId]);

        $remaining = $reversalAmount;
        $allocated = 0;
        $ins = $this->pdo->prepare(
            'INSERT INTO points_ledger_allocations (debit_ledger_id, credit_ledger_id, allocated_points)
             VALUES (:debit_id, :credit_id, :pts)'
        );

        foreach ($stmt->fetchAll() as $credit) {
            if ($remaining <= 0) {
                break;
            }
            $unconsumed = (int)$credit['points_delta'] - (int)$credit['already_allocated'];
            if ($unconsumed <= 0) {
                continue;
            }
            $take = min($remaining, $unconsumed);
            $ins->execute([
                ':debit_id' => $reversalLedgerId,
                ':credit_id' => (int)$credit['id'],
                ':pts' => $take,
            ]);
            $remaining -= $take;
            $allocated += $take;
        }

        return [
            'allocated' => $allocated,
            'unallocated_deficit' => $reversalAmount - $allocated,
        ];
    }

    public function updateUnallocatedDeficit(int $ledgerId, int $deficit): void
    {
        $stmt = $this->pdo->prepare('UPDATE points_ledger SET unallocated_deficit = :def WHERE id = :id');
        $stmt->execute([':def' => max(0, $deficit), ':id' => $ledgerId]);
    }

    /**
     * Allocates a compensating debit (e.g. challenge clawback) against unconsumed credits for a specific reference.
     */
    public function allocateTargetedCredit(int $debitLedgerId, string $referenceType, int $referenceId, int $userId, int $amount): int
    {
        if ($amount <= 0) {
            return 0;
        }

        $stmt = $this->pdo->prepare(
            "SELECT pl.id, pl.points_delta,
                    COALESCE((SELECT SUM(pla.allocated_points) FROM points_ledger_allocations pla WHERE pla.credit_ledger_id = pl.id), 0) AS already_allocated
             FROM points_ledger pl
             WHERE pl.user_id = :uid
               AND pl.reference_type = :rtype
               AND pl.reference_id = :rid
               AND pl.points_delta > 0
             ORDER BY pl.id DESC
             FOR UPDATE"
        );
        $stmt->execute([':uid' => $userId, ':rtype' => $referenceType, ':rid' => $referenceId]);

        $remaining = $amount;
        $allocated = 0;
        $ins = $this->pdo->prepare(
            'INSERT INTO points_ledger_allocations (debit_ledger_id, credit_ledger_id, allocated_points)
             VALUES (:debit_id, :credit_id, :pts)'
        );

        foreach ($stmt->fetchAll() as $credit) {
            if ($remaining <= 0) {
                break;
            }
            $unconsumed = (int)$credit['points_delta'] - (int)$credit['already_allocated'];
            if ($unconsumed <= 0) {
                continue;
            }
            $take = min($remaining, $unconsumed);
            $ins->execute([
                ':debit_id' => $debitLedgerId,
                ':credit_id' => (int)$credit['id'],
                ':pts' => $take,
            ]);
            $remaining -= $take;
            $allocated += $take;
        }

        return $allocated;
    }

    /**
     * @return array{expiring_points: int, earliest_expires_at: ?string}
     */
    public function getExpiringPointsSummary(int $userId, int $warningDays): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT pl.points_delta, pl.expires_at,
                    COALESCE((SELECT SUM(pla.allocated_points) FROM points_ledger_allocations pla WHERE pla.credit_ledger_id = pl.id), 0) AS already_allocated
             FROM points_ledger pl
             WHERE pl.user_id = :uid
               AND pl.points_delta > 0
               AND pl.expires_at IS NOT NULL
               AND pl.expires_at > NOW()
               AND pl.expires_at <= DATE_ADD(NOW(), INTERVAL :days DAY)
             ORDER BY pl.expires_at ASC"
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':days', max(1, $warningDays), PDO::PARAM_INT);
        $stmt->execute();

        $totalExpiring = 0;
        $earliest = null;
        foreach ($stmt->fetchAll() as $row) {
            $rem = (int)$row['points_delta'] - (int)$row['already_allocated'];
            if ($rem > 0) {
                $totalExpiring += $rem;
                if ($earliest === null) {
                    $earliest = (string)$row['expires_at'];
                }
            }
        }

        return ['expiring_points' => $totalExpiring, 'earliest_expires_at' => $earliest];
    }

    public function getExpiredUnconsumedTotal(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT pl.points_delta,
                    COALESCE((SELECT SUM(pla.allocated_points) FROM points_ledger_allocations pla WHERE pla.credit_ledger_id = pl.id), 0) AS already_allocated
             FROM points_ledger pl
             WHERE pl.user_id = :uid
               AND pl.points_delta > 0
               AND pl.expires_at IS NOT NULL
               AND pl.expires_at <= NOW()
             FOR UPDATE"
        );
        $stmt->execute([':uid' => $userId]);
        $due = 0;
        foreach ($stmt->fetchAll() as $row) {
            $rem = (int)$row['points_delta'] - (int)$row['already_allocated'];
            if ($rem > 0) {
                $due += $rem;
            }
        }
        return $due;
    }
}
