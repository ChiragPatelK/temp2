<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * PDO repository for `products`.
 */
final class ProductModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function allWithStats(): array
    {
        $sql = 'SELECT p.*,
                       (SELECT COUNT(*) FROM product_batches b WHERE b.product_id = p.id) AS batches_count,
                       (SELECT COUNT(*) FROM product_claims c WHERE c.product_id = p.id) AS claims_count
                FROM products p
                ORDER BY p.id DESC';
        return $this->pdo->query($sql)->fetchAll();
    }

    public function allActive(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM products WHERE is_active = 1 ORDER BY name ASC');
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function skuExists(string $sku, ?int $excludeId = null): bool
    {
        $normalized = strtoupper(trim($sku));
        if ($excludeId !== null) {
            $stmt = $this->pdo->prepare('SELECT 1 FROM products WHERE sku = :sku AND id <> :id LIMIT 1');
            $stmt->execute([':sku' => $normalized, ':id' => $excludeId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT 1 FROM products WHERE sku = :sku LIMIT 1');
            $stmt->execute([':sku' => $normalized]);
        }
        return $stmt->fetchColumn() !== false;
    }

    public function create(string $sku, string $name, string $category, ?string $description, int $basePoints, bool $isActive): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO products (sku, name, category, description, base_points, is_active)
             VALUES (:sku, :name, :category, :description, :base_points, :is_active)'
        );
        $stmt->execute([
            ':sku' => strtoupper(trim($sku)),
            ':name' => trim($name),
            ':category' => trim($category),
            ':description' => ($description !== null && trim($description) !== '') ? trim($description) : null,
            ':base_points' => $basePoints,
            ':is_active' => $isActive ? 1 : 0,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function update(int $id, string $sku, string $name, string $category, ?string $description, int $basePoints, bool $isActive): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE products
             SET sku = :sku, name = :name, category = :category, description = :description,
                 base_points = :base_points, is_active = :is_active
             WHERE id = :id'
        );
        $stmt->execute([
            ':id' => $id,
            ':sku' => strtoupper(trim($sku)),
            ':name' => trim($name),
            ':category' => trim($category),
            ':description' => ($description !== null && trim($description) !== '') ? trim($description) : null,
            ':base_points' => $basePoints,
            ':is_active' => $isActive ? 1 : 0,
        ]);
    }
}
