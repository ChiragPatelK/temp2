<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLogModel;
use App\Models\BadgeChallengeModel;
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

    public function expireDuePoints(int $userId, int $expiryDays): int
    {
        return $this->expireDuePointsForUser($this->ledger->getPdo(), $userId, $expiryDays);
    }

    /**
     * Expires unconsumed points whose `expires_at <= NOW()`. No-op when $expiryDays <= 0.
     * Supports both standalone calls and calls inside an existing transaction (never commits/rolls back caller's tx).
     * Fails closed by re-throwing any DB, locking, or allocation exception.
     */
    public function expireDuePointsForUser(PDO $pdo, int $userId, int $expiryDays): int
    {
        if ($expiryDays <= 0 || $userId <= 0) {
            return 0;
        }

        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1 FOR UPDATE')->execute([':id' => $userId]);
            $due = $this->ledger->getExpiredUnconsumedTotal($userId);
            if ($due <= 0) {
                if ($startedTx) {
                    $pdo->commit();
                }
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
            $allocated = $this->ledger->allocateFifoDebit($userId, $debitId, $due, date('Y-m-d H:i:s'));
            if ($allocated !== $due) {
                throw new \RuntimeException("Points expiry allocation mismatch: expected {$due}, allocated {$allocated}.");
            }
            if ($startedTx) {
                $pdo->commit();
            }
            return $due;
        } catch (\Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[TrueReward Expiry] Failed closed: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Reverses an invalidated product claim, allocating only against that claim's exact credits,
     * recording any already-spent deficit in `unallocated_deficit`, and clawing back any challenge
     * reward that is no longer justified after recalculating challenge progress.
     *
     * @return array{ok: bool, error?: string, allocated?: int, unallocated_deficit?: int, challenge_clawback?: int, new_balance?: int}
     */
    public function reverseClaim(
        PDO $pdo,
        ClaimModel $claims,
        MembershipService $memberships,
        AuditLogModel $audit,
        int $claimId,
        int $adminUserId,
        string $reason,
        string $ipHash,
        ?BadgeChallengeModel $badgeChallenges = null
    ): array {
        $badgeChallenges = $badgeChallenges ?? new BadgeChallengeModel($pdo);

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

            // Recalculate rewarded challenges; claw back any challenge reward no longer met
            $totalChallengeClawback = 0;
            $totalChallengeAllocated = 0;
            $totalChallengeDeficit = 0;
            foreach ($badgeChallenges->getRewardedChallengesForUpdate($userId) as $ch) {
                $cid = (int)$ch['challenge_id'];
                $newProgress = $badgeChallenges->computeChallengeProgress($userId, $ch);
                if ($newProgress < (int)$ch['target_count']) {
                    $badgeChallenges->revertChallengeToInProgress($userId, $cid, $newProgress);
                    $chBonus = (int)$ch['bonus_points'];
                    if ($chBonus > 0) {
                        $newBal -= $chBonus;
                        $clawbackId = $this->ledger->insertEntry(
                            $userId,
                            'admin_adjustment',
                            -$chBonus,
                            $newBal,
                            'challenge',
                            $cid,
                            'Challenge reward reversed: ' . $ch['title'] . ' (claim #' . $claimId . ' reversed)',
                            $adminUserId,
                            0,
                            null
                        );
                        $chAllocated = $this->ledger->allocateTargetedCredit($clawbackId, 'challenge', $cid, $userId, $chBonus);
                        $chDeficit = $chBonus - $chAllocated;
                        if ($chDeficit > 0) {
                            $this->ledger->updateUnallocatedDeficit($clawbackId, $chDeficit);
                        }
                        $totalChallengeClawback += $chBonus;
                        $totalChallengeAllocated += $chAllocated;
                        $totalChallengeDeficit += $chDeficit;
                    }
                }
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
                    'challenge_clawback' => $totalChallengeClawback,
                    'challenge_allocated' => $totalChallengeAllocated,
                    'challenge_unallocated_deficit' => $totalChallengeDeficit,
                    'new_balance' => $newBal,
                ],
                $ipHash
            );

            $pdo->commit();
            return [
                'ok' => true,
                'allocated' => $alloc['allocated'],
                'unallocated_deficit' => $alloc['unallocated_deficit'],
                'challenge_clawback' => $totalChallengeClawback,
                'challenge_allocated' => $totalChallengeAllocated,
                'challenge_unallocated_deficit' => $totalChallengeDeficit,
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
