<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLogModel;
use App\Models\LedgerModel;
use App\Models\RedemptionModel;
use App\Models\RewardModel;
use PDO;

/**
 * Transactional reward preview, stock-safe redemption, fulfillment, and refund service.
 */
final class RewardService
{
    private PDO $pdo;
    private RewardModel $rewards;
    private RedemptionModel $redemptions;
    private LedgerModel $ledger;
    private AuditLogModel $audit;

    public function __construct(
        PDO $pdo,
        RewardModel $rewards,
        RedemptionModel $redemptions,
        LedgerModel $ledger,
        AuditLogModel $audit
    ) {
        $this->pdo = $pdo;
        $this->rewards = $rewards;
        $this->redemptions = $redemptions;
        $this->ledger = $ledger;
        $this->audit = $audit;
    }

    /**
     * Read-only informational preview. Never reserves stock or deducts points.
     */
    public function buildPreview(int $userId, int $rewardId, int $quantity = 1): ?array
    {
        $reward = $this->rewards->findById($rewardId);
        if ($reward === null) {
            return null;
        }

        $qty = max(1, $quantity);
        $available = $this->ledger->getAvailableBalance($userId);
        $unitCost = (int)$reward['points_cost'];
        $totalCost = $unitCost * $qty;
        $resulting = $available - $totalCost;

        $nextReward = null;
        foreach ($this->rewards->allActive() as $candidate) {
            if ((int)$candidate['id'] === $rewardId || (int)$candidate['stock_quantity'] <= 0) {
                continue;
            }
            if ((int)$candidate['points_cost'] > $resulting) {
                $nextReward = $candidate;
                break;
            }
        }

        return [
            'reward' => $reward,
            'quantity' => $qty,
            'available_points' => $available,
            'unit_cost' => $unitCost,
            'total_cost' => $totalCost,
            'resulting_balance' => $resulting,
            'next_reward' => $nextReward,
        ];
    }

    /**
     * @return array{ok: bool, error?: string, redemption_code?: string, new_balance?: int}
     */
    public function redeem(
        int $userId,
        int $rewardId,
        int $quantity,
        ?string $deliveryNotes,
        string $ipHash
    ): array {
        if ($quantity < 1 || $quantity > 20) {
            return ['ok' => false, 'error' => 'Quantity must be between 1 and 20.'];
        }

        $this->pdo->beginTransaction();
        try {
            // Lock customer row first, then reward row
            $uStmt = $this->pdo->prepare('SELECT id, status FROM users WHERE id = :id LIMIT 1 FOR UPDATE');
            $uStmt->execute([':id' => $userId]);
            $userRow = $uStmt->fetch();
            if ($userRow === false || $userRow['status'] !== 'active') {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'Your account is not eligible to redeem rewards right now.'];
            }

            $reward = $this->rewards->findByIdForUpdate($rewardId);
            if ($reward === null || (int)$reward['is_active'] !== 1) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'This reward is no longer active.'];
            }

            $stock = (int)$reward['stock_quantity'];
            if ($stock < $quantity) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'Insufficient reward stock available (only ' . $stock . ' left).'];
            }

            $available = $this->ledger->getAvailableBalance($userId);
            $totalCost = (int)$reward['points_cost'] * $quantity;
            if ($available < 0 || $available < $totalCost) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'Insufficient available points for this redemption.'];
            }

            if (!$this->rewards->decrementStock($rewardId, $quantity)) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'Reward stock changed before confirmation. Please review and try again.'];
            }

            $code = 'TR-RED-' . date('ym') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $redemptionId = $this->redemptions->create($userId, $rewardId, $code, $quantity, $totalCost, $deliveryNotes);

            $newBalance = $available - $totalCost;
            $this->ledger->insertEntry(
                $userId,
                'redemption_debit',
                -$totalCost,
                $newBalance,
                'reward_redemption',
                $redemptionId,
                'Redemption ' . $code . ' (' . $reward['name'] . ')',
                $userId,
                0,
                null
            );

            $this->audit->record(
                $userId,
                'customer',
                'reward.redeem',
                'reward_redemptions',
                $redemptionId,
                ['reward_id' => $rewardId, 'quantity' => $quantity, 'points_spent' => $totalCost],
                $ipHash
            );

            $this->pdo->commit();
            return ['ok' => true, 'redemption_code' => $code, 'new_balance' => $newBalance];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[TrueReward Redeem] Failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Unable to complete reward redemption right now.'];
        }
    }

    /**
     * Transitions pending -> approved -> fulfilled, or pending|approved -> cancelled (with refund).
     *
     * @return array{ok: bool, error?: string}
     */
    public function transitionStatus(
        int $redemptionId,
        string $targetStatus,
        int $adminUserId,
        ?string $adminNotes,
        string $ipHash
    ): array {
        $this->pdo->beginTransaction();
        try {
            $red = $this->redemptions->findByIdForUpdate($redemptionId);
            if ($red === null) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'Redemption record not found.'];
            }

            $current = (string)$red['status'];
            $allowed = match ($targetStatus) {
                'approved'  => $current === 'pending',
                'fulfilled' => $current === 'approved',
                'cancelled' => in_array($current, ['pending', 'approved'], true),
                default     => false,
            };

            if (!$allowed) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => "Invalid status transition from {$current} to {$targetStatus}."];
            }

            $userId = (int)$red['user_id'];
            $rewardId = (int)$red['reward_id'];
            $qty = (int)$red['quantity'];
            $pointsSpent = (int)$red['points_spent'];

            if ($targetStatus === 'cancelled') {
                // Lock user and reward before restoring stock and refunding points
                $this->pdo->prepare('SELECT id FROM users WHERE id = :id FOR UPDATE')->execute([':id' => $userId]);
                $this->rewards->findByIdForUpdate($rewardId);
                $this->rewards->incrementStock($rewardId, $qty);

                $currentBal = $this->ledger->getAvailableBalance($userId);
                $this->ledger->insertEntry(
                    $userId,
                    'redemption_refund',
                    $pointsSpent,
                    $currentBal + $pointsSpent,
                    'reward_redemption',
                    $redemptionId,
                    'Refund for cancelled redemption ' . $red['redemption_code'],
                    $adminUserId,
                    0,
                    null
                );
            }

            $this->redemptions->updateStatus($redemptionId, $targetStatus, $adminUserId, $adminNotes);

            $this->audit->record(
                $adminUserId,
                'admin',
                $targetStatus === 'cancelled' ? 'reward.cancel_refund' : 'reward.status_' . $targetStatus,
                'reward_redemptions',
                $redemptionId,
                ['from' => $current, 'to' => $targetStatus],
                $ipHash
            );

            $this->pdo->commit();
            return ['ok' => true];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[TrueReward RedemptionStatus] Failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Unable to update redemption status.'];
        }
    }
}
