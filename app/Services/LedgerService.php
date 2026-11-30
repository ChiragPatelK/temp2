<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLogModel;
use App\Models\ClaimModel;
use App\Models\LedgerModel;
use PDO;

/**
 * Authoritative points ledger service (append-only, FIFO allocations, targeted claim reversals, and optional expiry).
 */
final class LedgerService
{
    private LedgerModel $ledger;

    public function __construct(LedgerModel $ledger)
    {
        $this->ledger = $ledger;
    }

    /**
     * @return array{available_points: int, lifetime_points: int, redeemed_points: int}
     */
    public function getSummary(int $userId): array
    {
        return [
            'available_points' => $this->ledger->getAvailableBalance($userId),
            'lifetime_points' => $this->ledger->getLifetimePoints($userId),
            'redeemed_points' => $this->ledger->getRedeemedTotal($userId),
        ];
    }

    public function getHistory(int $userId, int $limit = 50): array
    {
        return $this->ledger->getHistoryByUser($userId, $limit);
    }

    /**
     * Expires unconsumed points whose `expires_at <= NOW()`. No-op when $expiryDays <= 0.
     */
    public function expireDuePointsForUser(PDO $pdo, int $userId, int $expiryDays): int
    {
        if ($expiryDays <= 0) {
            return 0;
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1 FOR UPDATE')->execute([':id' => $userId]);
            $due = $this->ledger->getExpiredUnconsumedTotal($userId);
            if ($due <= 0) {
                $pdo->rollBack();
                return 0;
            }

            $currentBal = $this->ledger->getAvailableBalance($userId);
            $newBal = $currentBal - $due;
            $debitId = $this->ledger->insertEntry(
                $userId,
                'points_expiry',
                -$due,
                $newBal,
                'points_expiry',
                null,
                'Expired unconsumed loyalty points',
                null,
                0,
                null
            );
            $this->ledger->allocateFifoDebit($userId, $debitId, $due, date('Y-m-d H:i:s'));
            $pdo->commit();
            return $due;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return 0;
        }
    }

    /**
     * Reverses an invalidated product claim, allocating only against that claim's exact credits
     * and recording any already-spent deficit in `unallocated_deficit`.
     *
     * @return array{ok: bool, error?: string, allocated?: int, unallocated_deficit?: int, new_balance?: int}
     */
    public function reverseClaim(
        PDO $pdo,
        ClaimModel $claims,
        MembershipService $memberships,
        AuditLogModel $audit,
        int $claimId,
        int $adminUserId,
        string $reason,
        string $ipHash
    ): array {
        $pdo->beginTransaction();
        try {
            $claim = $claims->findByIdForUpdate($claimId);
            if ($claim === null) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Product claim not found.'];
            }
            if ((string)$claim['claim_status'] === 'reversed') {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'This claim has already been reversed.'];
            }

            $userId = (int)$claim['user_id'];
            $totalAwarded = (int)$claim['total_points_awarded'];

            $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1 FOR UPDATE')->execute([':id' => $userId]);
            if (!$claims->markReversed($claimId)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Claim status changed concurrently.'];
            }

            $currentBal = $this->ledger->getAvailableBalance($userId);
            $newBal = $currentBal - $totalAwarded;
            $revLedgerId = $this->ledger->insertEntry(
                $userId,
                'claim_reversal',
                -$totalAwarded,
                $newBal,
                'product_claim',
                $claimId,
                'Claim reversal: ' . mb_substr(trim($reason), 0, 180),
                $adminUserId,
                0,
                null
            );

            $alloc = $this->ledger->allocateClaimReversal($claimId, $revLedgerId, $totalAwarded);
            if ($alloc['unallocated_deficit'] > 0) {
                $this->ledger->updateUnallocatedDeficit($revLedgerId, $alloc['unallocated_deficit']);
            }

            $memberships->recalculateCustomerTier($userId);

            $audit->record(
                $adminUserId,
                'admin',
                'claim.reverse',
                'product_claims',
                $claimId,
                [
                    'user_id' => $userId,
                    'points_reversed' => $totalAwarded,
                    'allocated' => $alloc['allocated'],
                    'unallocated_deficit' => $alloc['unallocated_deficit'],
                    'new_balance' => $newBal,
                ],
                $ipHash
            );

            $pdo->commit();
            return [
                'ok' => true,
                'allocated' => $alloc['allocated'],
                'unallocated_deficit' => $alloc['unallocated_deficit'],
                'new_balance' => $newBal,
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[TrueReward ClaimReversal] Failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Unable to reverse claim right now.'];
        }
    }
}
