<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\ClaimModel;
use App\Models\LedgerModel;
use App\Models\RewardModel;

/**
 * Transparent rule-based Personalized Recommendations (Enhancement 7),
 * Points-to-Reward Gap calculations (Enhancement 10), and Expiry Nudges (Enhancement 11).
 * Never uses ML/AI and never auto-redeems rewards.
 */
final class RecommendationService
{
    private RewardModel $rewards;
    private ClaimModel $claims;
    private LedgerModel $ledger;

    public function __construct(RewardModel $rewards, ClaimModel $claims, LedgerModel $ledger)
    {
        $this->rewards = $rewards;
        $this->claims = $claims;
        $this->ledger = $ledger;
    }

    /**
     * Returns up to $limit active, in-stock, tier-eligible rewards ranked by transparent rules.
     */
    public function getPersonalizedRecommendations(
        int $userId,
        int $availablePoints,
        int $customerTierSortOrder,
        int $limit = 3
    ): array {
        $claimedCats = $this->claims->getClaimedProductCategories($userId);
        $candidates = [];

        foreach ($this->rewards->allActive() as $r) {
            $stock = (int)$r['stock_quantity'];
            $reqSort = (int)($r['effective_min_tier_sort_order'] ?? 1);
            if ($stock <= 0 || $reqSort > $customerTierSortOrder) {
                continue;
            }

            $cost = (int)$r['points_cost'];
            $affordable = $availablePoints >= $cost;
            $targetCat = (string)($r['target_product_category'] ?? '');
            $catMatch = $targetCat !== '' && in_array($targetCat, $claimedCats, true);

            $score = 0;
            if ($affordable) {
                $score += 1000;
            }
            if ($catMatch) {
                $score += 200;
            }
            $gap = max(0, $cost - $availablePoints);

            if ($affordable && $catMatch) {
                $reason = "Matches your {$targetCat} claims and current balance";
            } elseif ($affordable) {
                $reason = 'Affordable now within your current tier';
            } elseif ($catMatch) {
                $reason = "Matches your {$targetCat} claims ({$gap} more points needed)";
            } else {
                $reason = "{$gap} more points needed within your tier";
            }

            $r['_score'] = $score;
            $r['_gap'] = $gap;
            $r['_affordable'] = $affordable;
            $r['match_reason'] = $reason;
            $candidates[] = $r;
        }

        usort($candidates, static function (array $a, array $b): int {
            if ($a['_score'] !== $b['_score']) {
                return $b['_score'] <=> $a['_score'];
            }
            if ($a['_affordable'] && $b['_affordable']) {
                if ((int)$a['points_cost'] !== (int)$b['points_cost']) {
                    return (int)$b['points_cost'] <=> (int)$a['points_cost'];
                }
            } elseif ($a['_gap'] !== $b['_gap']) {
                return $a['_gap'] <=> $b['_gap'];
            }
            return (int)$a['id'] <=> (int)$b['id'];
        });

        return array_slice($candidates, 0, max(1, $limit));
    }

    /**
     * Returns non-blocking expiry nudge + highest-cost eligible affordable reward suggestion
     * ONLY when POINTS_EXPIRY_DAYS > 0 and unconsumed points expire within warning window.
     */
    public function getExpiryNudge(
        int $userId,
        int $availablePoints,
        int $customerTierSortOrder,
        int $expiryDays,
        int $warningDays
    ): ?array {
        if ($expiryDays <= 0) {
            return null;
        }

        $summary = $this->ledger->getExpiringPointsSummary($userId, $warningDays);
        if ($summary['expiring_points'] <= 0) {
            return null;
        }

        $bestAffordable = null;
        foreach ($this->rewards->allActive() as $r) {
            $stock = (int)$r['stock_quantity'];
            $cost = (int)$r['points_cost'];
            $reqSort = (int)($r['effective_min_tier_sort_order'] ?? 1);
            if ($stock <= 0 || $reqSort > $customerTierSortOrder || $cost > $availablePoints) {
                continue;
            }
            if (
                $bestAffordable === null
                || $cost > (int)$bestAffordable['points_cost']
                || ($cost === (int)$bestAffordable['points_cost'] && $stock > (int)$bestAffordable['stock_quantity'])
            ) {
                $bestAffordable = $r;
            }
        }

        return [
            'expiring_points' => $summary['expiring_points'],
            'earliest_expires_at' => $summary['earliest_expires_at'],
            'suggested_reward' => $bestAffordable,
        ];
    }
}
