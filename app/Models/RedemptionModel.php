<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * PDO repository for `reward_redemptions`.
 */
final class RedemptionModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function allWithDetails(): array
    {
        $sql = 'SELECT rr.*, r.name AS reward_name, u.full_name AS customer_name, u.email AS customer_email
                FROM reward_redemptions rr
                INNER JOIN rewards r ON r.id = rr.reward_id
                INNER JOIN users u ON u.id = rr.user_id
                ORDER BY rr.id DESC';
        return $this->pdo->query($sql)->fetchAll();
    }

    public function findByUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT rr.*, r.name AS reward_name
             FROM reward_redemptions rr
             INNER JOIN rewards r ON r.id = rr.reward_id
             WHERE rr.user_id = :user_id
             ORDER BY rr.id DESC'
        );
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll();
    }

    public function findByIdForUpdate(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM reward_redemptions WHERE id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function create(
        int $userId,
        int $rewardId,
        string $redemptionCode,
        int $quantity,
        int $pointsSpent,
        ?string $deliveryNotes
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO reward_redemptions
             (user_id, reward_id, redemption_code, quantity, points_spent, status, delivery_notes)
             VALUES (:user_id, :reward_id, :code, :qty, :points_spent, "pending", :notes)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':reward_id' => $rewardId,
            ':code' => $redemptionCode,
            ':qty' => $quantity,
            ':points_spent' => $pointsSpent,
            ':notes' => ($deliveryNotes !== null && trim($deliveryNotes) !== '') ? mb_substr(trim($deliveryNotes), 0, 255) : null,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function updateStatus(int $id, string $newStatus, int $adminUserId, ?string $adminNotes = null): void
    {
        $extraCol = match ($newStatus) {
            'fulfilled' => ', fulfilled_at = NOW()',
            'cancelled' => ', cancelled_at = NOW()',
            default => '',
        };
        $stmt = $this->pdo->prepare(
            "UPDATE reward_redemptions
             SET status = :status, reviewed_by = :admin_id, reviewed_at = NOW(), admin_notes = COALESCE(:notes, admin_notes) {$extraCol}
             WHERE id = :id"
        );
        $stmt->execute([
            ':status' => $newStatus,
            ':admin_id' => $adminUserId,
            ':notes' => ($adminNotes !== null && trim($adminNotes) !== '') ? trim($adminNotes) : null,
            ':id' => $id,
        ]);
    }
}
