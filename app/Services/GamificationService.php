<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\BadgeChallengeModel;
use App\Models\LedgerModel;

/**
 * Achievement Badges & Monthly Challenges engine (Enhancement 5).
 * Prevents duplicate badge awards and duplicate challenge bonus credits.
 */
final class GamificationService
{
    private BadgeChallengeModel $model;
    private LedgerModel $ledger;

    public function __construct(BadgeChallengeModel $model, LedgerModel $ledger)
    {
        $this->model = $model;
        $this->ledger = $ledger;
    }

    /**
     * Evaluates monthly challenges and achievement badges inside an active claim transaction.
     *
     * @return array{challenge_bonus_points: int, completed_challenges: array, newly_awarded_badges: array}
     */
    public function evaluateAfterClaim(int $userId, ?string $expiresAt = null): array
    {
        $totalChallengeBonus = 0;
        $completedChallenges = [];

        foreach ($this->model->allActiveInWindowChallenges() as $challenge) {
            $cid = (int)$challenge['id'];
            $targetCount = (int)$challenge['target_count'];
            $bonusPoints = (int)$challenge['bonus_points'];

            $existing = $this->model->getCustomerChallengeForUpdate($userId, $cid);
            if ($existing !== null && (string)$existing['status'] === 'rewarded') {
                continue;
            }

            $progress = $this->model->computeChallengeProgress($userId, $challenge);
            $cappedProgress = min($progress, $targetCount);

            if ($progress >= $targetCount) {
                $this->model->saveChallengeProgress($userId, $cid, $cappedProgress, 'rewarded', true, true);
                $currentBal = $this->ledger->getAvailableBalance($userId);
                $this->ledger->insertEntry(
                    $userId,
                    'challenge_reward',
                    $bonusPoints,
                    $currentBal + $bonusPoints,
                    'challenge',
                    $cid,
                    'Challenge completed: ' . $challenge['title'],
                    $userId,
                    0,
                    $expiresAt
                );
                $totalChallengeBonus += $bonusPoints;
                $completedChallenges[] = (string)$challenge['title'];
            } else {
                $this->model->saveChallengeProgress($userId, $cid, $cappedProgress, 'in_progress', false, false);
            }
        }

        $newBadges = $this->evaluateBadges($userId);

        return [
            'challenge_bonus_points' => $totalChallengeBonus,
            'completed_challenges' => $completedChallenges,
            'newly_awarded_badges' => $newBadges,
        ];
    }

    public function evaluateBadges(int $userId): array
    {
        $metrics = $this->model->getCustomerMetricCounts($userId);
        $lifetimePoints = $this->ledger->getLifetimePoints($userId);
        $metrics['lifetime_points'] = $lifetimePoints;

        $awarded = [];
        foreach ($this->model->allActiveBadges() as $badge) {
            $ruleType = (string)$badge['rule_type'];
            $threshold = (int)$badge['rule_threshold'];
            $value = (int)($metrics[$ruleType] ?? 0);
            if ($value >= $threshold) {
                if ($this->model->awardBadgeOnce($userId, (int)$badge['id'])) {
                    $awarded[] = (string)$badge['name'];
                }
            }
        }
        return $awarded;
    }

    public function getCustomerOverview(int $userId): array
    {
        $challenges = $this->model->allActiveChallenges();
        $chMap = $this->model->getCustomerChallengesMap($userId);
        $challengeRows = [];
        foreach ($challenges as $ch) {
            $cid = (int)$ch['id'];
            $cust = $chMap[$cid] ?? null;
            $progress = $cust !== null
                ? (int)$cust['progress_count']
                : min((int)$ch['target_count'], $this->model->computeChallengeProgress($userId, $ch));
            $status = $cust !== null ? (string)$cust['status'] : 'in_progress';
            $challengeRows[] = [
                'id' => $cid,
                'title' => (string)$ch['title'],
                'description' => (string)($ch['description'] ?? ''),
                'period' => (string)$ch['period_month'],
                'target' => (int)$ch['target_count'],
                'bonus' => (int)$ch['bonus_points'],
                'progress' => $progress,
                'status' => $status,
            ];
        }

        $badges = $this->model->allActiveBadges();
        $earnedMap = $this->model->getEarnedBadgesForUser($userId);
        $metrics = $this->model->getCustomerMetricCounts($userId);
        $metrics['lifetime_points'] = $this->ledger->getLifetimePoints($userId);

        $badgeRows = [];
        foreach ($badges as $b) {
            $bid = (int)$b['id'];
            $earnedAt = $earnedMap[$bid] ?? null;
            $threshold = (int)$b['rule_threshold'];
            $cur = min($threshold, (int)($metrics[(string)$b['rule_type']] ?? 0));
            $badgeRows[] = [
                'id' => $bid,
                'name' => (string)$b['name'],
                'description' => (string)$b['description'],
                'earned' => $earnedAt !== null,
                'earned_at' => $earnedAt,
                'progress' => $earnedAt !== null ? 'Earned' : "{$cur} / {$threshold}",
            ];
        }

        return ['challenges' => $challengeRows, 'badges' => $badgeRows];
    }
}
