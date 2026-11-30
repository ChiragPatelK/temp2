<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * PDO repository for `rewards`.
 */
final class RewardModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function allAdmin(): array
    {
        $sql = 'SELECT r.*, mt.name AS min_tier_name
                FROM rewards r
                LEFT JOIN membership_tiers mt ON mt.id = r.min_tier_id
                ORDER BY r.id DESC';
        return $this->pdo->query($sql)->fetchAll();
    }

    public function allActive(): array
    {
        $sql = 'SELECT r.*, COALESCE(mt.name, "Bronze") AS min_tier_name,
                       COALESCE(mt.id, 1) AS effective_min_tier_id,
                       COALESCE(mt.sort_order, 1) AS effective_min_tier_sort_order
                FROM rewards r
                LEFT JOIN membership_tiers mt ON mt.id = r.min_tier_id
                WHERE r.is_active = 1
                ORDER BY r.points_cost ASC, r.id ASC';
        return $this->pdo->query($sql)->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*, COALESCE(mt.name, "Bronze") AS min_tier_name,
                    COALESCE(mt.id, 1) AS effective_min_tier_id,
                    COALESCE(mt.sort_order, 1) AS effective_min_tier_sort_order
             FROM rewards r
             LEFT JOIN membership_tiers mt ON mt.id = r.min_tier_id
             WHERE r.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function findByIdForUpdate(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM rewards WHERE id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function create(
        string $name,
        string $category,
        ?string $description,
        int $pointsCost,
        int $stockQuantity,
        ?int $minTierId,
        bool $isActive,
        ?int $createdBy
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO rewards (name, category, description, points_cost, stock_quantity, min_tier_id, is_active, created_by)
             VALUES (:name, :category, :description, :cost, :stock, :min_tier_id, :active, :created_by)'
        );
        $stmt->execute([
            ':name' => trim($name),
            ':category' => trim($category),
            ':description' => ($description !== null && trim($description) !== '') ? trim($description) : null,
            ':cost' => $pointsCost,
            ':stock' => $stockQuantity,
            ':min_tier_id' => $minTierId,
            ':active' => $isActive ? 1 : 0,
            ':created_by' => $createdBy,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function update(
        int $id,
        string $name,
        string $category,
        ?string $description,
        int $pointsCost,
        int $stockQuantity,
        ?int $minTierId,
        bool $isActive
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE rewards
             SET name = :name, category = :category, description = :description,
                 points_cost = :cost, stock_quantity = :stock, min_tier_id = :min_tier_id, is_active = :active
             WHERE id = :id'
        );
        $stmt->execute([
            ':id' => $id,
            ':name' => trim($name),
            ':category' => trim($category),
            ':description' => ($description !== null && trim($description) !== '') ? trim($description) : null,
            ':cost' => $pointsCost,
            ':stock' => $stockQuantity,
            ':min_tier_id' => $minTierId,
            ':active' => $isActive ? 1 : 0,
        ]);
    }

    public function decrementStock(int $id, int $qty): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE rewards SET stock_quantity = stock_quantity - :qty WHERE id = :id AND stock_quantity >= :qty_check'
        );
        $stmt->execute([':qty' => $qty, ':id' => $id, ':qty_check' => $qty]);
        return $stmt->rowCount() === 1;
    }

    public function incrementStock(int $id, int $qty): void
    {
        $stmt = $this->pdo->prepare('UPDATE rewards SET stock_quantity = stock_quantity + :qty WHERE id = :id');
        $stmt->execute([':qty' => $qty, ':id' => $id]);
    }
}
