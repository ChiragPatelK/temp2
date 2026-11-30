<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\LedgerModel;
use App\Models\MembershipModel;

/**
 * Loyalty Membership Levels service (Enhancement 1).
 * Evaluates Bronze, Silver, Gold, and Platinum tiers from net lifetime earned points.
 */
final class MembershipService
{
    private MembershipModel $memberships;
    private LedgerModel $ledger;

    public function __construct(MembershipModel $memberships, LedgerModel $ledger)
    {
        $this->memberships = $memberships;
        $this->ledger = $ledger;
    }

    /**
     * Re-evaluates and persists the customer's tier inside an active transaction (after user row lock).
     */
    public function recalculateCustomerTier(int $userId): array
    {
        $lifetime = $this->ledger->getLifetimePoints($userId);
        $tiers = $this->memberships->allActiveTiers();
        if (empty($tiers)) {
            return $this->buildProgressPayload($lifetime, [
                'id' => 1, 'name' => 'Bronze', 'min_lifetime_points' => 0, 'points_multiplier' => '1.00', 'sort_order' => 1,
            ], null, []);
        }

        $current = $tiers[0];
        $next = null;
        foreach ($tiers as $idx => $t) {
            if ($lifetime >= (int)$t['min_lifetime_points']) {
                $current = $t;
                $next = $tiers[$idx + 1] ?? null;
            }
        }

        $existing = $this->memberships->getCustomerMembership($userId, true);
        $upgraded = $existing === null || (int)$existing['tier_id'] !== (int)$current['id'];
        $this->memberships->upsertCustomerTier($userId, (int)$current['id'], $lifetime, $upgraded);

        return $this->buildProgressPayload($lifetime, $current, $next, $tiers);
    }

    public function getCustomerTierProgress(int $userId): array
    {
        $lifetime = $this->ledger->getLifetimePoints($userId);
        $tiers = $this->memberships->allActiveTiers();
        if (empty($tiers)) {
            return $this->buildProgressPayload($lifetime, [
                'id' => 1, 'name' => 'Bronze', 'min_lifetime_points' => 0, 'points_multiplier' => '1.00', 'sort_order' => 1,
            ], null, []);
        }

        $existing = $this->memberships->getCustomerMembership($userId, false);
        $current = $tiers[0];
        $next = $tiers[1] ?? null;
        foreach ($tiers as $idx => $t) {
            $matchesExisting = $existing !== null && (int)$existing['tier_id'] === (int)$t['id'];
            if ($matchesExisting || ($existing === null && $lifetime >= (int)$t['min_lifetime_points'])) {
                $current = $t;
                $next = $tiers[$idx + 1] ?? null;
            }
        }

        return $this->buildProgressPayload($lifetime, $current, $next, $tiers);
    }

    private function buildProgressPayload(int $lifetime, array $current, ?array $next, array $allTiers): array
    {
        $pointsToNext = 0;
        $progressPct = 100;
        if ($next !== null) {
            $curFloor = (int)$current['min_lifetime_points'];
            $nextTarget = (int)$next['min_lifetime_points'];
            $pointsToNext = max(0, $nextTarget - $lifetime);
            $span = max(1, $nextTarget - $curFloor);
            $progressPct = (int)min(100, max(0, floor((($lifetime - $curFloor) / $span) * 100)));
        }

        return [
            'tier_id' => (int)$current['id'],
            'tier_name' => (string)$current['name'],
            'tier_sort_order' => (int)$current['sort_order'],
            'points_multiplier' => (float)($current['points_multiplier'] ?? 1.00),
            'lifetime_points' => $lifetime,
            'next_tier_name' => $next !== null ? (string)$next['name'] : null,
            'points_to_next' => $pointsToNext,
            'progress_pct' => $progressPct,
            'all_tiers' => $allTiers,
        ];
    }
}
