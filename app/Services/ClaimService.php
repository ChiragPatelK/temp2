<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\CampaignModel;
use App\Models\ClaimModel;
use App\Models\FraudEventModel;
use App\Models\LedgerModel;
use App\Models\MembershipModel;
use App\Models\BadgeChallengeModel;
use App\Models\ProductCodeModel;
use App\Models\RateLimitModel;
use PDO;

/**
 * Atomic product-code verification and claim service.
 * Enforces single-use claims, concurrency row locking, rate limiting, campaign bonuses,
 * membership tier progression, challenge/badge awards, and privacy-safe outcomes.
 */
final class ClaimService
{
    private PDO $pdo;
    private ProductCodeModel $codes;
    private ClaimModel $claims;
    private LedgerModel $ledger;
    private RateLimitModel $rateLimits;
    private FraudEventModel $fraudEvents;
    private CryptoCodeService $crypto;
    private array $securityConfig;
    private array $loyaltyConfig;
    private CampaignModel $campaigns;
    private MembershipService $memberships;
    private GamificationService $gamification;

    public function __construct(
        PDO $pdo,
        ProductCodeModel $codes,
        ClaimModel $claims,
        LedgerModel $ledger,
        RateLimitModel $rateLimits,
        FraudEventModel $fraudEvents,
        CryptoCodeService $crypto,
        array $securityConfig,
        array $loyaltyConfig = [],
        ?CampaignModel $campaigns = null,
        ?MembershipService $memberships = null,
        ?GamificationService $gamification = null
    ) {
        $this->pdo = $pdo;
        $this->codes = $codes;
        $this->claims = $claims;
        $this->ledger = $ledger;
        $this->rateLimits = $rateLimits;
        $this->fraudEvents = $fraudEvents;
        $this->crypto = $crypto;
        $this->securityConfig = $securityConfig;
        $this->loyaltyConfig = $loyaltyConfig;
        $this->campaigns = $campaigns ?? new CampaignModel($pdo);
        $this->memberships = $memberships ?? new MembershipService(new MembershipModel($pdo), $ledger);
        $this->gamification = $gamification ?? new GamificationService(new BadgeChallengeModel($pdo), $ledger);
    }

    /**
     * @return array{
     *   state: string,
     *   product_name?: string,
     *   sku?: string,
     *   batch_code?: string,
     *   base_points?: int,
     *   bonus_points?: int,
     *   campaign_name?: string|null,
     *   updated_balance?: int,
     *   claimed_at?: string,
     *   display_code?: string
     * }
     */
    public function claimCode(
        int $userId,
        string $rawInput,
        string $channel,
        string $ipHash,
        string $userAgent
    ): array {
        $userBucket = 'claim:user:' . $userId;
        $invalidUserBucket = 'claim:invalid_user:' . $userId;
        $ipBucket = 'claim:ip:' . substr($ipHash, 0, 48);

        $maxUserAttempts = max(1, (int)($this->securityConfig['claim_max_attempts_per_user_15m'] ?? 15));
        $maxInvalidUser = max(1, (int)($this->securityConfig['claim_max_invalid_per_user_15m'] ?? 5));
        $maxIpAttempts = max(1, (int)($this->securityConfig['claim_max_attempts_per_ip_15m'] ?? 30));

        if (
            $this->rateLimits->isBlocked($userBucket) ||
            $this->rateLimits->isBlocked($invalidUserBucket) ||
            $this->rateLimits->isBlocked($ipBucket)
        ) {
            $this->fraudEvents->record($userId, null, 'rate_limit_exceeded', 'medium', ['channel' => $channel], $ipHash);
            return ['state' => 'rate_limited'];
        }

        $this->rateLimits->hit($userBucket, 900, $maxUserAttempts, 900);
        $this->rateLimits->hit($ipBucket, 900, $maxIpAttempts, 900);

        $canonical = CryptoCodeService::canonicalize($rawInput);
        if (strlen($canonical) !== CryptoCodeService::CODE_LENGTH) {
            $this->rateLimits->hit($invalidUserBucket, 900, $maxInvalidUser, 900);
            $this->fraudEvents->record($userId, null, 'invalid_code_attempt', 'low', ['reason' => 'malformed_length'], $ipHash);
            return ['state' => 'invalid', 'display_code' => CryptoCodeService::formatDisplayCode($canonical)];
        }

        $hmac = $this->crypto->computeHmac($canonical);
        $displayCode = CryptoCodeService::formatDisplayCode($canonical);

        $this->pdo->beginTransaction();
        try {
            // Serialize point-affecting transactions for this customer
            $userLock = $this->pdo->prepare('SELECT id, status FROM users WHERE id = :id LIMIT 1 FOR UPDATE');
            $userLock->execute([':id' => $userId]);
            $userRow = $userLock->fetch();
            if ($userRow === false || $userRow['status'] !== 'active') {
                $this->pdo->rollBack();
                return ['state' => 'blocked'];
            }

            $expiryDays = max(0, (int)($this->loyaltyConfig['points_expiry_days'] ?? 0));
            if ($expiryDays > 0) {
                (new LedgerService($this->ledger))->expireDuePointsForUser($this->pdo, $userId, $expiryDays);
            }
            if ($userRow === false || $userRow['status'] !== 'active') {
                $this->pdo->rollBack();
                return ['state' => 'blocked'];
            }

            $codeRow = $this->codes->findByHmacForUpdate($hmac);
            if ($codeRow === null) {
                $this->pdo->rollBack();
                $this->rateLimits->hit($invalidUserBucket, 900, $maxInvalidUser, 900);
                $this->fraudEvents->record($userId, null, 'invalid_code_attempt', 'low', ['channel' => $channel], $ipHash);
                return ['state' => 'invalid', 'display_code' => $displayCode];
            }

            $codeId = (int)$codeRow['id'];
            $batchId = (int)$codeRow['batch_id'];
            $productId = (int)$codeRow['product_id'];
            $codeStatus = (string)$codeRow['status'];
            $batchStatus = (string)$codeRow['batch_status'];
            $productActive = (int)$codeRow['product_active'] === 1;

            if ($codeStatus === 'redeemed') {
                $existingClaim = $this->claims->findByCodeId($codeId);
                $this->pdo->rollBack();
                $this->fraudEvents->record($userId, $codeId, 'duplicate_claim_attempt', 'medium', ['channel' => $channel], $ipHash);

                if ($existingClaim !== null && (int)$existingClaim['user_id'] === $userId) {
                    return [
                        'state' => 'redeemed_self',
                        'claimed_at' => (string)$existingClaim['claimed_at'],
                    ];
                }
                return ['state' => 'redeemed_other'];
            }

            if ($codeStatus === 'blocked' || $codeStatus === 'recalled' || $batchStatus === 'recalled') {
                $this->pdo->rollBack();
                $eventType = $batchStatus === 'recalled' ? 'recalled_batch_attempt' : 'blocked_code_attempt';
                $this->fraudEvents->record($userId, $codeId, $eventType, 'high', ['batch_code' => $codeRow['batch_code']], $ipHash);
                return ['state' => 'blocked'];
            }

            if (!$productActive || $batchStatus !== 'active') {
                $this->pdo->rollBack();
                return ['state' => 'inactive'];
            }

            if (!$this->codes->markRedeemed($codeId)) {
                $this->pdo->rollBack();
                return ['state' => 'redeemed_other'];
            }

            $basePoints = (int)$codeRow['base_points'];
            $tierProgress = $this->memberships->getCustomerTierProgress($userId);
            $eligibleCampaigns = $this->campaigns->findEligibleForClaim(
                $userId,
                $productId,
                (int)$tierProgress['tier_sort_order']
            );

            $stacking = !empty($this->loyaltyConfig['campaign_stacking_enabled']);
            $selectedCampaigns = $this->selectCampaignsForClaim($eligibleCampaigns, $basePoints, $stacking);

            $primaryCampaignId = !empty($selectedCampaigns) ? (int)$selectedCampaigns[0]['campaign']['id'] : null;
            $campaignName = !empty($selectedCampaigns)
                ? implode(' + ', array_map(static fn($s) => (string)$s['campaign']['name'], $selectedCampaigns))
                : null;
            $bonusPoints = 0;
            foreach ($selectedCampaigns as $sel) {
                $bonusPoints += $sel['bonus'];
            }

            $expiryDays = max(0, (int)($this->loyaltyConfig['points_expiry_days'] ?? 0));
            $expiresAt = $expiryDays > 0 ? date('Y-m-d H:i:s', time() + ($expiryDays * 86400)) : null;

            $safeChannel = $channel === 'qr_scan' ? 'qr_scan' : 'manual_entry';
            $claimId = $this->claims->insertClaim(
                $userId,
                $codeId,
                $batchId,
                $productId,
                $primaryCampaignId,
                $basePoints,
                $bonusPoints,
                $safeChannel,
                'completed',
                $ipHash,
                $userAgent
            );

            foreach ($selectedCampaigns as $sel) {
                $this->claims->insertClaimCampaign($claimId, (int)$sel['campaign']['id'], (int)$sel['bonus']);
            }

            $currentBalance = $this->ledger->getAvailableBalance($userId);
            $afterBase = $currentBalance + $basePoints;
            $this->ledger->insertEntry(
                $userId,
                'claim_base',
                $basePoints,
                $afterBase,
                'product_claim',
                $claimId,
                $codeRow['product_name'] . ' (' . $codeRow['serial_number'] . ')',
                $userId,
                0,
                $expiresAt
            );

            $finalBalance = $afterBase;
            foreach ($selectedCampaigns as $sel) {
                $cBonus = (int)$sel['bonus'];
                if ($cBonus <= 0) {
                    continue;
                }
                $finalBalance += $cBonus;
                $this->ledger->insertEntry(
                    $userId,
                    'campaign_bonus',
                    $cBonus,
                    $finalBalance,
                    'product_claim',
                    $claimId,
                    $sel['campaign']['name'] . ' (' . $codeRow['product_name'] . ')',
                    $userId,
                    0,
                    $expiresAt
                );
            }

            // Phase 5: Challenge & Badge progression (synchronous & idempotent)
            $gamificationRes = $this->gamification->evaluateAfterClaim($userId, $expiresAt);
            $finalBalance += (int)$gamificationRes['challenge_bonus_points'];

            // Phase 5: Membership tier progression from net lifetime points
            $updatedTier = $this->memberships->recalculateCustomerTier($userId);

            // Velocity anomaly & multi-account IP pattern checks (flagged for review, never auto-banned)
            $velocityLimit = max(1, (int)($this->securityConfig['velocity_flag_claims_per_hour'] ?? 10));
            $hourlyClaims = $this->claims->countUserClaimsInLastHour($userId);
            if ($hourlyClaims >= $velocityLimit) {
                $this->fraudEvents->record(
                    $userId,
                    $codeId,
                    'velocity_anomaly',
                    'high',
                    ['hourly_claims' => $hourlyClaims, 'threshold' => $velocityLimit],
                    $ipHash
                );
            }
            $distinctUsersIp = $this->fraudEvents->countDistinctUsersByIpInWindow($ipHash, 24);
            if ($distinctUsersIp >= 3) {
                $this->fraudEvents->record(
                    $userId,
                    $codeId,
                    'multi_account_pattern',
                    'medium',
                    ['distinct_accounts_24h' => $distinctUsersIp],
                    $ipHash
                );
            }

            $this->pdo->commit();

            return [
                'state' => 'success',
                'product_name' => (string)$codeRow['product_name'],
                'sku' => (string)$codeRow['sku'],
                'batch_code' => (string)$codeRow['batch_code'],
                'base_points' => $basePoints,
                'bonus_points' => $bonusPoints,
                'campaign_name' => $campaignName,
                'challenge_bonus' => (int)$gamificationRes['challenge_bonus_points'],
                'completed_challenges' => $gamificationRes['completed_challenges'],
                'newly_awarded_badges' => $gamificationRes['newly_awarded_badges'],
                'tier_name' => $updatedTier['tier_name'],
                'updated_balance' => $finalBalance,
            ];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[TrueReward Claim] Transaction failed: ' . $e->getMessage());
            return ['state' => 'invalid', 'display_code' => $displayCode];
        }
    }

    /**
     * Computes bonus per eligible campaign and applies non-stacking (default) or stacking policy.
     *
     * @return array<int, array{campaign: array, bonus: int}>
     */
    private function selectCampaignsForClaim(array $eligibleCampaigns, int $basePoints, bool $stacking): array
    {
        if (empty($eligibleCampaigns)) {
            return [];
        }

        $scored = [];
        foreach ($eligibleCampaigns as $camp) {
            if ((string)$camp['campaign_type'] === 'multiplier') {
                $mult = (float)$camp['bonus_value'];
                $bonus = max(0, (int)round($basePoints * ($mult - 1.0)));
            } else {
                $bonus = max(0, (int)round((float)$camp['bonus_value']));
            }
            if ($bonus > 0) {
                $scored[] = ['campaign' => $camp, 'bonus' => $bonus];
            }
        }

        if (empty($scored)) {
            return [];
        }

        usort($scored, static function (array $a, array $b): int {
            $pa = (int)$a['campaign']['priority'];
            $pb = (int)$b['campaign']['priority'];
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }
            if ($a['bonus'] !== $b['bonus']) {
                return $b['bonus'] <=> $a['bonus'];
            }
            return (int)$b['campaign']['id'] <=> (int)$a['campaign']['id'];
        });

        return $stacking ? $scored : [$scored[0]];
    }

    /**
     * Standalone read-only authenticity check: verifies factory-issued code & product/batch status
     * WITHOUT consuming the code or awarding points.
     */
    public function verifyCodeOnly(int $userId, string $rawInput, string $ipHash): array
    {
        $userBucket = 'claim:user:' . $userId;
        $invalidUserBucket = 'claim:invalid_user:' . $userId;
        $ipBucket = 'claim:ip:' . substr($ipHash, 0, 48);

        $maxUserAttempts = max(1, (int)($this->securityConfig['claim_max_attempts_per_user_15m'] ?? 15));
        $maxInvalidUser = max(1, (int)($this->securityConfig['claim_max_invalid_per_user_15m'] ?? 5));
        $maxIpAttempts = max(1, (int)($this->securityConfig['claim_max_attempts_per_ip_15m'] ?? 30));

        if (
            $this->rateLimits->isBlocked($userBucket) ||
            $this->rateLimits->isBlocked($invalidUserBucket) ||
            $this->rateLimits->isBlocked($ipBucket)
        ) {
            $this->fraudEvents->record($userId, null, 'rate_limit_exceeded', 'medium', ['channel' => 'verify_only'], $ipHash);
            return ['state' => 'rate_limited'];
        }

        $this->rateLimits->hit($userBucket, 900, $maxUserAttempts, 900);
        $this->rateLimits->hit($ipBucket, 900, $maxIpAttempts, 900);

        $canonical = CryptoCodeService::canonicalize($rawInput);
        $displayCode = CryptoCodeService::formatDisplayCode($canonical);
        if (strlen($canonical) !== CryptoCodeService::CODE_LENGTH) {
            $this->rateLimits->hit($invalidUserBucket, 900, $maxInvalidUser, 900);
            $this->fraudEvents->record($userId, null, 'invalid_code_attempt', 'low', ['reason' => 'malformed_length', 'channel' => 'verify_only'], $ipHash);
            return ['state' => 'invalid', 'display_code' => $displayCode];
        }

        $hmac = $this->crypto->computeHmac($canonical);
        $codeRow = $this->codes->findByHmacForUpdate($hmac);
        if ($codeRow === null) {
            $this->rateLimits->hit($invalidUserBucket, 900, $maxInvalidUser, 900);
            $this->fraudEvents->record($userId, null, 'invalid_code_attempt', 'medium', ['reason' => 'not_found', 'channel' => 'verify_only'], $ipHash);
            return ['state' => 'invalid', 'display_code' => $displayCode];
        }

        $codeId = (int)$codeRow['id'];
        $codeStatus = (string)$codeRow['status'];
        $batchStatus = (string)$codeRow['batch_status'];
        $productActive = (int)$codeRow['product_active'] === 1;

        if ($codeStatus === 'redeemed') {
            $existingClaim = $this->claims->findByCodeId($codeId);
            if ($existingClaim !== null && (int)$existingClaim['user_id'] === $userId) {
                return [
                    'state' => 'redeemed_self',
                    'claimed_at' => date('F j, Y', strtotime((string)$existingClaim['claimed_at'])),
                ];
            }
            return ['state' => 'redeemed_other'];
        }

        if ($codeStatus === 'blocked' || $codeStatus === 'recalled' || $batchStatus === 'recalled') {
            return ['state' => 'blocked'];
        }

        if (!$productActive || $batchStatus !== 'active') {
            return ['state' => 'inactive'];
        }

        return [
            'state' => 'verified_unclaimed',
            'display_code' => $displayCode,
            'product_name' => (string)$codeRow['product_name'],
            'sku' => (string)$codeRow['sku'],
            'batch_code' => (string)$codeRow['batch_code'],
            'batch_status' => $batchStatus,
            'base_points' => (int)$codeRow['base_points'],
        ];
    }
}
