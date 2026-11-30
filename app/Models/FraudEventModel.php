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

    public function getPdo(): PDO
    {
        return $this->pdo;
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

    public function allAdmin(int $limit = 100): array
    {
        return $this->queryAdmin([], $limit);
    }

    public function queryAdmin(array $filters = [], int $limit = 150): array
    {
        $where = [];
        $params = [];

        $eventType = trim((string)($filters['event_type'] ?? ''));
        if ($eventType !== '' && $eventType !== 'all') {
            $where[] = 'fe.event_type = :event_type';
            $params[':event_type'] = $eventType;
        }

        $reviewStatus = trim((string)($filters['review_status'] ?? ''));
        if ($reviewStatus !== '' && $reviewStatus !== 'all') {
            $where[] = 'fe.review_status = :review_status';
            $params[':review_status'] = $reviewStatus;
        }

        $dateFrom = trim((string)($filters['date_from'] ?? ''));
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $where[] = 'fe.created_at >= :date_from';
            $params[':date_from'] = $dateFrom . ' 00:00:00';
        }

        $dateTo = trim((string)($filters['date_to'] ?? ''));
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $where[] = 'fe.created_at <= :date_to';
            $params[':date_to'] = $dateTo . ' 23:59:59';
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $stmt = $this->pdo->prepare(
            "SELECT fe.*, u.full_name AS customer_name, u.email AS customer_email,
                    pc.serial_number AS code_serial
             FROM fraud_events fe
             LEFT JOIN users u ON u.id = fe.user_id
             LEFT JOIN product_codes pc ON pc.id = fe.product_code_id
             {$whereSql}
             ORDER BY fe.id DESC
             LIMIT :lim"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', max(1, min(300, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM fraud_events WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function findByIdForUpdate(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM fraud_events WHERE id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function updateReviewStatusIfCurrent(
        int $id,
        string $expectedStatus,
        string $targetStatus,
        int $reviewedBy,
        ?string $notes
    ): bool {
        $stmt = $this->pdo->prepare(
            'UPDATE fraud_events
             SET review_status = :target_status,
                 reviewed_by = :reviewed_by,
                 reviewed_at = NOW(),
                 resolution_notes = :notes
             WHERE id = :id AND review_status = :expected_status'
        );
        $stmt->execute([
            ':id' => $id,
            ':target_status' => $targetStatus,
            ':expected_status' => $expectedStatus,
            ':reviewed_by' => $reviewedBy,
            ':notes' => ($notes !== null && trim($notes) !== '') ? trim($notes) : null,
        ]);
        return $stmt->rowCount() === 1;
    }

    public function countDistinctUsersByIpInWindow(string $ipHash, int $hours = 24): int
    {
        if ($ipHash === '') {
            return 0;
        }
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(DISTINCT user_id)
             FROM product_claims
             WHERE ip_hash = :ip_hash
               AND claimed_at >= DATE_SUB(NOW(), INTERVAL :hrs HOUR)'
        );
        $stmt->bindValue(':ip_hash', $ipHash, PDO::PARAM_STR);
        $stmt->bindValue(':hrs', max(1, $hours), PDO::PARAM_INT);
        $stmt->execute();
        return (int)$stmt->fetchColumn();
    }
}
