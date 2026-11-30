<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * PDO repository for `badges`, `customer_badges`, `challenges`, and `customer_challenges`.
 */
final class BadgeChallengeModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function allActiveBadges(): array
    {
        return $this->pdo->query('SELECT * FROM badges WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
    }

    public function getEarnedBadgesForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT badge_id, awarded_at FROM customer_badges WHERE user_id = :uid'
        );
        $stmt->execute([':uid' => $userId]);
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int)$row['badge_id']] = (string)$row['awarded_at'];
        }
        return $map;
    }

    /**
     * Atomically awards a badge once using INSERT IGNORE + UNIQUE(user_id, badge_id).
     */
    public function awardBadgeOnce(int $userId, int $badgeId): bool
    {
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO customer_badges (user_id, badge_id) VALUES (:uid, :bid)'
        );
        $stmt->execute([':uid' => $userId, ':bid' => $badgeId]);
        return $stmt->rowCount() === 1;
    }

    public function allActiveChallenges(): array
    {
        return $this->pdo->query(
            'SELECT * FROM challenges WHERE is_active = 1 ORDER BY ends_at DESC, id ASC'
        )->fetchAll();
    }

    public function allActiveInWindowChallenges(): array
    {
        return $this->pdo->query(
            'SELECT * FROM challenges
             WHERE is_active = 1 AND starts_at <= NOW() AND ends_at >= NOW()
             ORDER BY id ASC'
        )->fetchAll();
    }

    public function getCustomerChallengesMap(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM customer_challenges WHERE user_id = :uid');
        $stmt->execute([':uid' => $userId]);
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int)$row['challenge_id']] = $row;
        }
        return $map;
    }

    public function getCustomerChallengeForUpdate(int $userId, int $challengeId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM customer_challenges WHERE user_id = :uid AND challenge_id = :cid LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([':uid' => $userId, ':cid' => $challengeId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function getRewardedChallengesForUpdate(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT cc.challenge_id, cc.progress_count, c.title, c.target_type, c.target_product_category,
                    c.target_count, c.bonus_points, c.starts_at, c.ends_at
             FROM customer_challenges cc
             INNER JOIN challenges c ON c.id = cc.challenge_id
             WHERE cc.user_id = :uid AND cc.status = 'rewarded'
             FOR UPDATE"
        );
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll();
    }

    public function revertChallengeToInProgress(int $userId, int $challengeId, int $newProgress): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE customer_challenges
             SET progress_count = :prog,
                 status = 'in_progress',
                 completed_at = NULL,
                 rewarded_at = NULL
             WHERE user_id = :uid AND challenge_id = :cid"
        );
        $stmt->execute([
            ':prog' => max(0, $newProgress),
            ':uid' => $userId,
            ':cid' => $challengeId,
        ]);
    }

    public function saveChallengeProgress(
        int $userId,
        int $challengeId,
        int $progressCount,
        string $status,
        bool $markCompleted,
        bool $markRewarded
    ): void {
        $completedSql = $markCompleted ? 'COALESCE(completed_at, NOW())' : 'completed_at';
        $rewardedSql = $markRewarded ? 'COALESCE(rewarded_at, NOW())' : 'rewarded_at';
        $stmt = $this->pdo->prepare(
            "INSERT INTO customer_challenges
             (user_id, challenge_id, progress_count, status, completed_at, rewarded_at)
             VALUES
             (:uid, :cid, :prog, :status, " . ($markCompleted ? 'NOW()' : 'NULL') . ", " . ($markRewarded ? 'NOW()' : 'NULL') . ")
             ON DUPLICATE KEY UPDATE
               progress_count = VALUES(progress_count),
               status = VALUES(status),
               completed_at = {$completedSql},
               rewarded_at = {$rewardedSql}"
        );
        $stmt->execute([
            ':uid' => $userId,
            ':cid' => $challengeId,
            ':prog' => $progressCount,
            ':status' => $status,
        ]);
    }

    public function computeChallengeProgress(int $userId, array $challenge): int
    {
        $targetType = (string)$challenge['target_type'];
        $startsAt = (string)$challenge['starts_at'];
        $endsAt = (string)$challenge['ends_at'];

        if ($targetType === 'distinct_products') {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(DISTINCT product_id) FROM product_claims
                 WHERE user_id = :uid AND claim_status <> 'reversed'
                   AND claimed_at BETWEEN :s AND :e"
            );
            $stmt->execute([':uid' => $userId, ':s' => $startsAt, ':e' => $endsAt]);
            return (int)$stmt->fetchColumn();
        }

        if ($targetType === 'category_claims') {
            $cat = (string)($challenge['target_product_category'] ?? '');
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM product_claims pc
                 INNER JOIN products p ON p.id = pc.product_id
                 WHERE pc.user_id = :uid AND pc.claim_status <> 'reversed'
                   AND p.category = :cat
                   AND pc.claimed_at BETWEEN :s AND :e"
            );
            $stmt->execute([':uid' => $userId, ':cat' => $cat, ':s' => $startsAt, ':e' => $endsAt]);
            return (int)$stmt->fetchColumn();
        }

        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM product_claims
             WHERE user_id = :uid AND claim_status <> 'reversed'
               AND claimed_at BETWEEN :s AND :e"
        );
        $stmt->execute([':uid' => $userId, ':s' => $startsAt, ':e' => $endsAt]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * @return array{total_claims: int, distinct_products: int, challenge_completions: int, feedback_count: int}
     */
    public function getCustomerMetricCounts(int $userId): array
    {
        $claimsStmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS total_claims, COUNT(DISTINCT product_id) AS distinct_products
             FROM product_claims
             WHERE user_id = :uid AND claim_status <> 'reversed'"
        );
        $claimsStmt->execute([':uid' => $userId]);
        $cRow = $claimsStmt->fetch() ?: ['total_claims' => 0, 'distinct_products' => 0];

        $chStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM customer_challenges WHERE user_id = :uid AND status IN ('completed', 'rewarded')"
        );
        $chStmt->execute([':uid' => $userId]);

        $fbStmt = $this->pdo->prepare('SELECT COUNT(*) FROM product_feedback WHERE user_id = :uid');
        $fbStmt->execute([':uid' => $userId]);

        return [
            'total_claims' => (int)$cRow['total_claims'],
            'distinct_products' => (int)$cRow['distinct_products'],
            'challenge_completions' => (int)$chStmt->fetchColumn(),
            'feedback_count' => (int)$fbStmt->fetchColumn(),
        ];
    }
}
