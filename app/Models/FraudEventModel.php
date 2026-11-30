<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * PDO repository for `fraud_events` (flagged for review, never auto-banned).
 */
final class FraudEventModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function record(
        ?int $userId,
        ?int $productCodeId,
        string $eventType,
        string $severity,
        array $details,
        ?string $ipHash
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO fraud_events (user_id, product_code_id, event_type, severity, review_status, details_json, ip_hash)
             VALUES (:user_id, :code_id, :event_type, :severity, "flagged", :details_json, :ip_hash)'
        );
        $stmt->bindValue(':user_id', $userId, $userId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':code_id', $productCodeId, $productCodeId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':event_type', $eventType, PDO::PARAM_STR);
        $stmt->bindValue(':severity', $severity, PDO::PARAM_STR);
        $stmt->bindValue(':details_json', json_encode($details, JSON_UNESCAPED_SLASHES), PDO::PARAM_STR);
        $stmt->bindValue(':ip_hash', $ipHash, $ipHash === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->execute();
    }
}
