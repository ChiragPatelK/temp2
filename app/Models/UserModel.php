<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * PDO repository for the `users` table.
 */
final class UserModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, role, full_name, email, phone, password_hash, status, failed_login_attempts, locked_until, last_login_at, created_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function findByEmail(string $email): ?array
    {
        $normalized = mb_strtolower(trim($email));
        $stmt = $this->pdo->prepare(
            'SELECT id, role, full_name, email, phone, password_hash, status, failed_login_attempts, locked_until, last_login_at, created_at
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute([':email' => $normalized]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function emailExists(string $email): bool
    {
        $normalized = mb_strtolower(trim($email));
        $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $normalized]);
        return $stmt->fetchColumn() !== false;
    }

    public function adminExists(): bool
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM users WHERE role = 'admin' LIMIT 1");
        $stmt->execute();
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Inserts a new customer account. Role is strictly hardcoded to 'customer'.
     */
    public function createCustomer(string $fullName, string $email, ?string $phone, string $passwordHash): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO users (role, full_name, email, phone, password_hash, status)
             VALUES ('customer', :full_name, :email, :phone, :password_hash, 'active')"
        );
        $stmt->execute([
            ':full_name' => trim($fullName),
            ':email' => mb_strtolower(trim($email)),
            ':phone' => ($phone !== null && trim($phone) !== '') ? trim($phone) : null,
            ':password_hash' => $passwordHash,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Inserts the initial admin account (called strictly by scripts/setup_admin.php).
     */
    public function createAdmin(string $fullName, string $email, ?string $phone, string $passwordHash): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO users (role, full_name, email, phone, password_hash, status)
             VALUES ('admin', :full_name, :email, :phone, :password_hash, 'active')"
        );
        $stmt->execute([
            ':full_name' => trim($fullName),
            ':email' => mb_strtolower(trim($email)),
            ':phone' => ($phone !== null && trim($phone) !== '') ? trim($phone) : null,
            ':password_hash' => $passwordHash,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function recordLoginSuccess(int $userId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users
             SET failed_login_attempts = 0, locked_until = NULL, last_login_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([':id' => $userId]);
    }

    public function recordLoginFailure(int $userId, int $maxAttempts, int $lockoutSeconds): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users
             SET failed_login_attempts = failed_login_attempts + 1,
                 locked_until = CASE
                   WHEN failed_login_attempts + 1 >= :max_attempts
                   THEN DATE_ADD(NOW(), INTERVAL :lockout_seconds SECOND)
                   ELSE locked_until
                 END
             WHERE id = :id'
        );
        $stmt->bindValue(':max_attempts', $maxAttempts, PDO::PARAM_INT);
        $stmt->bindValue(':lockout_seconds', $lockoutSeconds, PDO::PARAM_INT);
        $stmt->bindValue(':id', $userId, PDO::PARAM_INT);
        $stmt->execute();
    }

    public function allCustomersWithStats(): array
    {
        $sql = "SELECT u.id, u.full_name, u.email, u.status, u.created_at,
                       COALESCE(mt.name, 'Bronze') AS tier_name,
                       COALESCE(SUM(pl.points_delta), 0) AS available_points,
                       GREATEST(COALESCE(SUM(CASE WHEN pl.entry_type IN ('claim_base','campaign_bonus','challenge_reward','claim_reversal') THEN pl.points_delta ELSE 0 END), 0), 0) AS lifetime_points,
                       (SELECT COUNT(*) FROM product_claims pc WHERE pc.user_id = u.id AND pc.claim_status <> 'reversed') AS claims_count
                FROM users u
                LEFT JOIN customer_memberships cm ON cm.user_id = u.id
                LEFT JOIN membership_tiers mt ON mt.id = cm.tier_id
                LEFT JOIN points_ledger pl ON pl.user_id = u.id
                WHERE u.role = 'customer'
                GROUP BY u.id
                ORDER BY u.id DESC";
        return $this->pdo->query($sql)->fetchAll();
    }
}
