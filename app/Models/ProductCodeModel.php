<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * PDO repository for `product_codes`.
 */
final class ProductCodeModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function listRecent(int $limit = 100, ?int $batchId = null, ?string $status = null): array
    {
        $where = [];
        $params = [];
        if ($batchId !== null && $batchId > 0) {
            $where[] = 'pc.batch_id = :batch_id';
            $params[':batch_id'] = $batchId;
        }
        if ($status !== null && $status !== '' && $status !== 'all') {
            $where[] = 'pc.status = :status';
            $params[':status'] = $status;
        }
        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $sql = "SELECT pc.id, pc.batch_id, pc.product_id, pc.serial_number, pc.code_hmac, pc.key_version,
                       pc.status, pc.print_count, pc.last_printed_at, pc.redeemed_at, pc.created_at,
                       b.batch_code, p.sku, p.name AS product_name
                FROM product_codes pc
                INNER JOIN product_batches b ON b.id = pc.batch_id
                INNER JOIN products p ON p.id = pc.product_id
                {$whereSql}
                ORDER BY pc.id DESC
                LIMIT :lim";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', max(1, min(500, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM product_codes WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function findByIdForUpdate(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM product_codes WHERE id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function findByHmacForUpdate(string $hmac): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT pc.*, b.batch_code, b.status AS batch_status, b.expires_at AS batch_expires_at,
                    p.sku, p.name AS product_name, p.base_points, p.is_active AS product_active
             FROM product_codes pc
             INNER JOIN product_batches b ON b.id = pc.batch_id AND b.product_id = pc.product_id
             INNER JOIN products p ON p.id = pc.product_id
             WHERE pc.code_hmac = :hmac
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute([':hmac' => $hmac]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function maxSequenceForBatch(int $batchId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(serial_number, '-', -1) AS UNSIGNED)), 0)
             FROM product_codes
             WHERE batch_id = :batch_id"
        );
        $stmt->execute([':batch_id' => $batchId]);
        return (int)$stmt->fetchColumn();
    }

    public function insertCode(
        int $batchId,
        int $productId,
        string $serialNumber,
        string $codeHmac,
        string $ciphertext,
        string $iv,
        string $tag,
        int $keyVersion,
        ?int $createdBy
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO product_codes
             (batch_id, product_id, serial_number, code_hmac, code_ciphertext, code_iv, code_tag, key_version, status, created_by)
             VALUES (:batch_id, :product_id, :serial_number, :code_hmac, :code_ciphertext, :code_iv, :code_tag, :key_version, "generated", :created_by)'
        );
        $stmt->bindValue(':batch_id', $batchId, PDO::PARAM_INT);
        $stmt->bindValue(':product_id', $productId, PDO::PARAM_INT);
        $stmt->bindValue(':serial_number', $serialNumber, PDO::PARAM_STR);
        $stmt->bindValue(':code_hmac', $codeHmac, PDO::PARAM_STR);
        $stmt->bindValue(':code_ciphertext', $ciphertext, PDO::PARAM_LOB);
        $stmt->bindValue(':code_iv', $iv, PDO::PARAM_LOB);
        $stmt->bindValue(':code_tag', $tag, PDO::PARAM_LOB);
        $stmt->bindValue(':key_version', $keyVersion, PDO::PARAM_INT);
        $stmt->bindValue(':created_by', $createdBy, $createdBy === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->execute();
        return (int)$this->pdo->lastInsertId();
    }

    public function findForExport(int $batchId, bool $skipRedeemedAndBlocked = true, int $limit = 100): array
    {
        $statusFilter = $skipRedeemedAndBlocked
            ? "AND pc.status IN ('generated', 'printed')"
            : '';

        $sql = "SELECT pc.*, b.batch_code, p.sku, p.name AS product_name
                FROM product_codes pc
                INNER JOIN product_batches b ON b.id = pc.batch_id
                INNER JOIN products p ON p.id = pc.product_id
                WHERE pc.batch_id = :batch_id {$statusFilter}
                ORDER BY pc.id ASC
                LIMIT :lim
                FOR UPDATE";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':batch_id', $batchId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, min(1000, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function markPrinted(array $codeIds, int $adminUserId): void
    {
        if (empty($codeIds)) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($codeIds), '?'));
        $sql = "UPDATE product_codes
                SET print_count = print_count + 1,
                    last_printed_at = NOW(),
                    last_printed_by = ?,
                    status = CASE WHEN status = 'generated' THEN 'printed' ELSE status END
                WHERE id IN ({$placeholders})";
        $stmt = $this->pdo->prepare($sql);
        $params = array_merge([$adminUserId], array_map('intval', $codeIds));
        $stmt->execute($params);
    }

    public function markRedeemed(int $codeId): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE product_codes
             SET status = 'redeemed', redeemed_at = NOW()
             WHERE id = :id AND status IN ('generated', 'printed')"
        );
        $stmt->execute([':id' => $codeId]);
        return $stmt->rowCount() === 1;
    }

    public function updateStatusIfIn(int $codeId, string $targetStatus, array $allowedCurrentStatuses): bool
    {
        if (empty($allowedCurrentStatuses)) {
            return false;
        }
        $placeholders = implode(',', array_fill(0, count($allowedCurrentStatuses), '?'));
        $sql = "UPDATE product_codes SET status = ? WHERE id = ? AND status IN ({$placeholders})";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([$targetStatus, $codeId], array_values($allowedCurrentStatuses)));
        return $stmt->rowCount() === 1;
    }
}
