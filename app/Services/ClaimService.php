<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\ClaimModel;
use App\Models\FraudEventModel;
use App\Models\LedgerModel;
use App\Models\ProductCodeModel;
use App\Models\RateLimitModel;
use PDO;

/**
 * Atomic product-code verification and claim service.
 * Enforces single-use claims, concurrency row locking, rate limiting, and privacy-safe outcomes.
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

    public function __construct(
        PDO $pdo,
        ProductCodeModel $codes,
        ClaimModel $claims,
        LedgerModel $ledger,
        RateLimitModel $rateLimits,
        FraudEventModel $fraudEvents,
        CryptoCodeService $crypto,
        array $securityConfig
    ) {
        $this->pdo = $pdo;
        $this->codes = $codes;
        $this->claims = $claims;
        $this->ledger = $ledger;
        $this->rateLimits = $rateLimits;
        $this->fraudEvents = $fraudEvents;
        $this->crypto = $crypto;
        $this->securityConfig = $securityConfig;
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
            $campaign = $this->findEligibleSingleCampaign($userId, $productId);
            $campaignId = null;
            $campaignName = null;
            $bonusPoints = 0;

            if ($campaign !== null) {
                $campaignId = (int)$campaign['id'];
                $campaignName = (string)$campaign['name'];
                if ($campaign['campaign_type'] === 'multiplier') {
                    $mult = (float)$campaign['bonus_value'];
                    $bonusPoints = max(0, (int)round($basePoints * ($mult - 1.0)));
                } else {
                    $bonusPoints = max(0, (int)round((float)$campaign['bonus_value']));
                }
            }

            $safeChannel = $channel === 'qr_scan' ? 'qr_scan' : 'manual_entry';
            $claimId = $this->claims->insertClaim(
                $userId,
                $codeId,
                $batchId,
                $productId,
                $campaignId,
                $basePoints,
                $bonusPoints,
                $safeChannel,
                'completed',
                $ipHash,
                $userAgent
            );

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
                null
            );

            $finalBalance = $afterBase;
            if ($bonusPoints > 0 && $campaignName !== null) {
                $finalBalance = $afterBase + $bonusPoints;
                $this->ledger->insertEntry(
                    $userId,
                    'campaign_bonus',
                    $bonusPoints,
                    $finalBalance,
                    'product_claim',
                    $claimId,
                    $campaignName . ' (' . $codeRow['product_name'] . ')',
                    $userId,
                    0,
                    null
                );
            }

            // Velocity anomaly check (flagged for review, never auto-banned)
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

            $this->pdo->commit();

            return [
                'state' => 'success',
                'product_name' => (string)$codeRow['product_name'],
                'sku' => (string)$codeRow['sku'],
                'batch_code' => (string)$codeRow['batch_code'],
                'base_points' => $basePoints,
                'bonus_points' => $bonusPoints,
                'campaign_name' => $campaignName,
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

    private function findEligibleSingleCampaign(int $userId, int $productId): ?array
    {
        $sql = 'SELECT c.*
                FROM campaigns c
                LEFT JOIN campaign_products cp ON cp.campaign_id = c.id AND cp.product_id = :pid
                WHERE c.is_active = 1
                  AND c.starts_at <= NOW()
                  AND c.ends_at >= NOW()
                  AND (c.applies_to_all_products = 1 OR cp.product_id IS NOT NULL)
                  AND (
                    c.max_claims_per_user IS NULL OR
                    (SELECT COUNT(*) FROM product_claims pc WHERE pc.user_id = :uid AND pc.campaign_id = c.id) < c.max_claims_per_user
                  )
                ORDER BY c.priority ASC, c.id DESC
                LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':pid' => $productId, ':uid' => $userId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }
}
