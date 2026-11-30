<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\LedgerModel;

/**
 * Authoritative points ledger service (append-only, no points expiry in Phase 4).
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
}
