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
    private array $loyaltyConfig;

    public function __construct(
        PDO $pdo,
        RewardModel $rewards,
        RedemptionModel $redemptions,
        LedgerModel $ledger,
        AuditLogModel $audit,
        array $loyaltyConfig = []
    ) {
        $this->pdo = $pdo;
        $this->rewards = $rewards;
        $this->redemptions = $redemptions;
        $this->ledger = $ledger;
        $this->audit = $audit;
        $this->loyaltyConfig = $loyaltyConfig;
    }

    /**
     * Resolves the customer's authoritative membership tier from DB (never trusts browser input).
     *
     * @return array{tier_id: int, tier_name: string, tier_sort_order: int}
     */
    public function getCustomerTier(int $userId, bool $forUpdate = false): array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $stmt = $this->pdo->prepare(
            "SELECT mt.id AS tier_id, mt.name AS tier_name, mt.sort_order AS tier_sort_order
             FROM customer_memberships cm
             INNER JOIN membership_tiers mt ON mt.id = cm.tier_id
             WHERE cm.user_id = :uid
             LIMIT 1{$lock}"
        );
        $stmt->execute([':uid' => $userId]);
        $row = $stmt->fetch();
        if ($row !== false) {
            return [
                'tier_id' => (int)$row['tier_id'],
                'tier_name' => (string)$row['tier_name'],
                'tier_sort_order' => (int)$row['tier_sort_order'],
            ];
        }

        $fallback = $this->pdo->query(
            'SELECT id AS tier_id, name AS tier_name, sort_order AS tier_sort_order
             FROM membership_tiers
             WHERE is_active = 1
             ORDER BY sort_order ASC, id ASC
             LIMIT 1'
        )->fetch();
        if ($fallback !== false) {
            return [
                'tier_id' => (int)$fallback['tier_id'],
                'tier_name' => (string)$fallback['tier_name'],
                'tier_sort_order' => (int)$fallback['tier_sort_order'],
            ];
        }

        return ['tier_id' => 1, 'tier_name' => 'Bronze', 'tier_sort_order' => 1];
    }

    /**
     * @return array{tier_id: int, tier_name: string, tier_sort_order: int}
     */
    private function resolveRequiredTier(?int $minTierId): array
    {
        if ($minTierId === null || $minTierId <= 0) {
            return ['tier_id' => 1, 'tier_name' => 'Bronze', 'tier_sort_order' => 1];
        }
        $stmt = $this->pdo->prepare(
            'SELECT id AS tier_id, name AS tier_name, sort_order AS tier_sort_order
             FROM membership_tiers
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $minTierId]);
        $row = $stmt->fetch();
        if ($row !== false) {
            return [
                'tier_id' => (int)$row['tier_id'],
                'tier_name' => (string)$row['tier_name'],
                'tier_sort_order' => (int)$row['tier_sort_order'],
            ];
        }
        return ['tier_id' => $minTierId, 'tier_name' => 'Required Tier', 'tier_sort_order' => PHP_INT_MAX];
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

        $customerTier = $this->getCustomerTier($userId, false);
        $minTierId = $reward['min_tier_id'] !== null ? (int)$reward['min_tier_id'] : null;
        $requiredSort = (int)($reward['effective_min_tier_sort_order'] ?? 1);
        $requiredName = (string)($reward['min_tier_name'] ?? 'Bronze');
        $tierEligible = $minTierId === null || $customerTier['tier_sort_order'] >= $requiredSort;
        $tierMessage = $tierEligible
            ? null
            : "Requires {$requiredName} tier or higher (your current tier is {$customerTier['tier_name']}).";

        $nextReward = null;
        foreach ($this->rewards->allActive() as $candidate) {
            if ((int)$candidate['id'] === $rewardId || (int)$candidate['stock_quantity'] <= 0) {
                continue;
            }
            if ((int)($candidate['effective_min_tier_sort_order'] ?? 1) > $customerTier['tier_sort_order']) {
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
            'customer_tier' => $customerTier,
            'tier_eligible' => $tierEligible,
            'required_tier_name' => $requiredName,
            'tier_message' => $tierMessage,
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

        $expiryDays = max(0, (int)($this->loyaltyConfig['points_expiry_days'] ?? 0));
        if ($expiryDays > 0) {
            try {
                // Settle any due expired points in their own committed transaction first; fail closed on error
                (new LedgerService($this->ledger))->expireDuePointsForUser($this->pdo, $userId, $expiryDays);
            } catch (\Throwable $e) {
                error_log('[TrueReward Redeem] Pre-redeem expiry check failed: ' . $e->getMessage());
                return ['ok' => false, 'error' => 'Unable to verify points expiry status right now. Please try again.'];
            }
        }

        $this->pdo->beginTransaction();
        try {
            // Lock customer user + membership tier row first, then reward row
            $uStmt = $this->pdo->prepare('SELECT id, status FROM users WHERE id = :id LIMIT 1 FOR UPDATE');
            $uStmt->execute([':id' => $userId]);
            $userRow = $uStmt->fetch();
            if ($userRow === false || $userRow['status'] !== 'active') {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'Your account is not eligible to redeem rewards right now.'];
            }

            $customerTier = $this->getCustomerTier($userId, true);

            if ($expiryDays > 0) {
                (new LedgerService($this->ledger))->expireDuePointsForUser($this->pdo, $userId, $expiryDays);
            }

            $reward = $this->rewards->findByIdForUpdate($rewardId);
            if ($reward === null || (int)$reward['is_active'] !== 1) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'This reward is no longer active.'];
            }

            if ($reward['min_tier_id'] !== null) {
                $requiredTier = $this->resolveRequiredTier((int)$reward['min_tier_id']);
                if ($customerTier['tier_sort_order'] < $requiredTier['tier_sort_order']) {
                    $this->pdo->rollBack();
                    return [
                        'ok' => false,
                        'error' => "This reward requires {$requiredTier['tier_name']} tier or higher (your current tier is {$customerTier['tier_name']}).",
                    ];
                }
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
            $debitLedgerId = $this->ledger->insertEntry(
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
            $this->ledger->allocateFifoDebit($userId, $debitLedgerId, $totalCost);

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
