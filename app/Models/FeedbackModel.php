<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * PDO repository for `product_feedback` (verified-claim reviews, no bonus points).
 */
final class FeedbackModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function getEligibleUnreviewedClaims(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT pc.id AS claim_id, pc.product_id, pc.claimed_at, p.name AS product_name, p.sku
             FROM product_claims pc
             INNER JOIN products p ON p.id = pc.product_id
             LEFT JOIN product_feedback pf ON pf.product_claim_id = pc.id
             WHERE pc.user_id = :uid
               AND pc.claim_status <> 'reversed'
               AND pf.id IS NULL
             ORDER BY pc.claimed_at DESC, pc.id DESC"
        );
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll();
    }

    public function findVerifiedClaimForFeedback(int $claimId, int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT pc.id, pc.user_id, pc.product_id, pc.claim_status, pf.id AS existing_feedback_id
             FROM product_claims pc
             LEFT JOIN product_feedback pf ON pf.product_claim_id = pc.id
             WHERE pc.id = :cid AND pc.user_id = :uid
             LIMIT 1"
        );
        $stmt->execute([':cid' => $claimId, ':uid' => $userId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function create(
        int $userId,
        int $productId,
        int $claimId,
        int $rating,
        ?string $title,
        ?string $comment
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO product_feedback (user_id, product_id, product_claim_id, rating, title, comment, is_visible)
             VALUES (:uid, :pid, :cid, :rating, :title, :comment, 1)'
        );
        $stmt->execute([
            ':uid' => $userId,
            ':pid' => $productId,
            ':cid' => $claimId,
            ':rating' => $rating,
            ':title' => ($title !== null && trim($title) !== '') ? trim($title) : null,
            ':comment' => ($comment !== null && trim($comment) !== '') ? trim($comment) : null,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function allVisibleCommunity(int $limit = 20): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT pf.*, p.name AS product_name, u.full_name AS customer_name
             FROM product_feedback pf
             INNER JOIN products p ON p.id = pf.product_id
             INNER JOIN users u ON u.id = pf.user_id
             WHERE pf.is_visible = 1
             ORDER BY pf.created_at DESC, pf.id DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':lim', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function allAdmin(): array
    {
        return $this->pdo->query(
            'SELECT pf.*, p.name AS product_name, u.full_name AS customer_name
             FROM product_feedback pf
             INNER JOIN products p ON p.id = pf.product_id
             INNER JOIN users u ON u.id = pf.user_id
             ORDER BY pf.created_at DESC, pf.id DESC'
        )->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM product_feedback WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function setVisibility(int $id, bool $visible): void
    {
        $stmt = $this->pdo->prepare('UPDATE product_feedback SET is_visible = :vis WHERE id = :id');
        $stmt->execute([':vis' => $visible ? 1 : 0, ':id' => $id]);
    }
}
