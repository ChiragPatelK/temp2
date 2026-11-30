<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * PDO repository for `rate_limit_buckets` login throttling.
 */
final class RateLimitModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function isBlocked(string $scopeKey): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1
             FROM rate_limit_buckets
             WHERE scope_key = :scope_key
               AND blocked_until IS NOT NULL
               AND blocked_until > NOW()
             LIMIT 1'
        );
        $stmt->execute([':scope_key' => $scopeKey]);
        return $stmt->fetchColumn() !== false;
    }

    public function hit(string $scopeKey, int $windowSeconds, int $maxAttempts, int $lockoutSeconds): bool
    {
        $startedTx = false;
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $stmt = $this->pdo->prepare(
                'SELECT id, attempt_count, TIMESTAMPDIFF(SECOND, window_started_at, NOW()) AS elapsed_seconds,
                        (blocked_until IS NOT NULL AND blocked_until > NOW()) AS is_currently_blocked
                 FROM rate_limit_buckets
                 WHERE scope_key = :scope_key
                 FOR UPDATE'
            );
            $stmt->execute([':scope_key' => $scopeKey]);
            $row = $stmt->fetch();

            if ($row === false) {
                $blocked = $maxAttempts <= 1;
                $ins = $this->pdo->prepare(
                    'INSERT INTO rate_limit_buckets (scope_key, attempt_count, window_started_at, blocked_until)
                     VALUES (:scope_key, 1, NOW(), ' . ($blocked ? 'DATE_ADD(NOW(), INTERVAL :lockout SECOND)' : 'NULL') . ')'
                );
                $ins->bindValue(':scope_key', $scopeKey, PDO::PARAM_STR);
                if ($blocked) {
                    $ins->bindValue(':lockout', $lockoutSeconds, PDO::PARAM_INT);
                }
                $ins->execute();
                if ($startedTx) {
                    $this->pdo->commit();
                }
                return $blocked;
            }

            $elapsed = (int)$row['elapsed_seconds'];
            $currentlyBlocked = (bool)$row['is_currently_blocked'];

            if ($currentlyBlocked) {
                if ($startedTx) {
                    $this->pdo->commit();
                }
                return true;
            }

            if ($elapsed >= $windowSeconds) {
                $newCount = 1;
                $shouldBlock = $newCount >= $maxAttempts;
                $upd = $this->pdo->prepare(
                    'UPDATE rate_limit_buckets
                     SET attempt_count = 1,
                         window_started_at = NOW(),
                         blocked_until = ' . ($shouldBlock ? 'DATE_ADD(NOW(), INTERVAL :lockout SECOND)' : 'NULL') . '
                     WHERE id = :id'
                );
                if ($shouldBlock) {
                    $upd->bindValue(':lockout', $lockoutSeconds, PDO::PARAM_INT);
                }
                $upd->bindValue(':id', (int)$row['id'], PDO::PARAM_INT);
                $upd->execute();
                if ($startedTx) {
                    $this->pdo->commit();
                }
                return $shouldBlock;
            }

            $newCount = (int)$row['attempt_count'] + 1;
            $shouldBlock = $newCount >= $maxAttempts;
            $upd = $this->pdo->prepare(
                'UPDATE rate_limit_buckets
                 SET attempt_count = :count,
                     blocked_until = ' . ($shouldBlock ? 'DATE_ADD(NOW(), INTERVAL :lockout SECOND)' : 'blocked_until') . '
                 WHERE id = :id'
            );
            $upd->bindValue(':count', $newCount, PDO::PARAM_INT);
            if ($shouldBlock) {
                $upd->bindValue(':lockout', $lockoutSeconds, PDO::PARAM_INT);
            }
            $upd->bindValue(':id', (int)$row['id'], PDO::PARAM_INT);
            $upd->execute();

            if ($startedTx) {
                $this->pdo->commit();
            }
            return $shouldBlock;
        } catch (\Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function clear(string $scopeKey): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM rate_limit_buckets WHERE scope_key = :scope_key');
        $stmt->execute([':scope_key' => $scopeKey]);
    }
}
