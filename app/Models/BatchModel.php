<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * PDO repository for `product_batches`.
 */
final class BatchModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function allWithProductAndStats(): array
    {
        $sql = 'SELECT b.*, p.name AS product_name, p.sku AS product_sku,
                       (SELECT COUNT(*) FROM product_codes pc WHERE pc.batch_id = b.id) AS generated_count,
                       (SELECT COUNT(*) FROM product_codes pc WHERE pc.batch_id = b.id AND pc.status = "redeemed") AS redeemed_count
                FROM product_batches b
                INNER JOIN products p ON p.id = b.product_id
                ORDER BY b.id DESC';
        return $this->pdo->query($sql)->fetchAll();
    }

    public function allActive(): array
    {
        $sql = 'SELECT b.*, p.name AS product_name, p.sku AS product_sku
                FROM product_batches b
                INNER JOIN products p ON p.id = b.product_id
                WHERE b.status = "active" AND p.is_active = 1
                ORDER BY b.id DESC';
        return $this->pdo->query($sql)->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT b.*, p.name AS product_name, p.sku AS product_sku, p.is_active AS product_active
             FROM product_batches b
             INNER JOIN products p ON p.id = b.product_id
             WHERE b.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function findByIdForUpdate(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT b.*, p.name AS product_name, p.sku AS product_sku, p.is_active AS product_active
             FROM product_batches b
             INNER JOIN products p ON p.id = b.product_id
             WHERE b.id = :id
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function batchCodeExists(string $batchCode): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM product_batches WHERE batch_code = :code LIMIT 1');
        $stmt->execute([':code' => strtoupper(trim($batchCode))]);
        return $stmt->fetchColumn() !== false;
    }

    public function create(
        int $productId,
        string $batchCode,
        string $manufacturedAt,
        ?string $expiresAt,
        int $quantityPlanned,
        ?string $factoryLine,
        string $status,
        ?string $notes,
        ?int $createdBy
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO product_batches
             (product_id, batch_code, manufactured_at, expires_at, quantity_planned, factory_line, status, notes, created_by)
             VALUES (:product_id, :batch_code, :manufactured_at, :expires_at, :quantity_planned, :factory_line, :status, :notes, :created_by)'
        );
        $stmt->execute([
            ':product_id' => $productId,
            ':batch_code' => strtoupper(trim($batchCode)),
            ':manufactured_at' => $manufacturedAt,
            ':expires_at' => ($expiresAt !== null && trim($expiresAt) !== '') ? trim($expiresAt) : null,
            ':quantity_planned' => $quantityPlanned,
            ':factory_line' => ($factoryLine !== null && trim($factoryLine) !== '') ? trim($factoryLine) : null,
            ':status' => $status,
            ':notes' => ($notes !== null && trim($notes) !== '') ? trim($notes) : null,
            ':created_by' => $createdBy,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function updateStatus(int $id, string $status): void
    {
        $stmt = $this->pdo->prepare('UPDATE product_batches SET status = :status WHERE id = :id');
        $stmt->execute([':status' => $status, ':id' => $id]);
    }
}
