<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * PDO repository for immutable `audit_logs` security entries.
 */
final class AuditLogModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function record(
        ?int $actorUserId,
        string $actorRole,
        string $action,
        string $resourceType,
        ?int $resourceId = null,
        array $metadata = [],
        ?string $ipHash = null
    ): void {
        if (!in_array($actorRole, ['customer', 'admin', 'system'], true)) {
            $actorRole = 'system';
        }

        $json = !empty($metadata) ? json_encode($metadata, JSON_UNESCAPED_SLASHES) : null;

        $stmt = $this->pdo->prepare(
            'INSERT INTO audit_logs (actor_user_id, actor_role, action, resource_type, resource_id, metadata_json, ip_hash)
             VALUES (:actor_user_id, :actor_role, :action, :resource_type, :resource_id, :metadata_json, :ip_hash)'
        );
        $stmt->bindValue(':actor_user_id', $actorUserId, $actorUserId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':actor_role', $actorRole, PDO::PARAM_STR);
        $stmt->bindValue(':action', $action, PDO::PARAM_STR);
        $stmt->bindValue(':resource_type', $resourceType, PDO::PARAM_STR);
        $stmt->bindValue(':resource_id', $resourceId, $resourceId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':metadata_json', $json, $json === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':ip_hash', $ipHash, $ipHash === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->execute();
    }

    /**
     * Paginated admin audit log query with date, role, action, and search filters.
     * Never exposes passwords, raw tokens, or plaintext product codes.
     *
     * @return array{rows: array, total: int, page: int, per_page: int, total_pages: int}
     */
    public function queryAdmin(array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $where = [];
        $params = [];

        $role = trim((string)($filters['role'] ?? ''));
        if (in_array($role, ['admin', 'customer', 'system'], true)) {
            $where[] = 'al.actor_role = :role';
            $params[':role'] = $role;
        }

        $action = trim((string)($filters['action'] ?? ''));
        if ($action !== '' && $action !== 'all') {
            $where[] = 'al.action = :action';
            $params[':action'] = $action;
        }

        $dateFrom = trim((string)($filters['date_from'] ?? ''));
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $where[] = 'al.created_at >= :date_from';
            $params[':date_from'] = $dateFrom . ' 00:00:00';
        }

        $dateTo = trim((string)($filters['date_to'] ?? ''));
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $where[] = 'al.created_at <= :date_to';
            $params[':date_to'] = $dateTo . ' 23:59:59';
        }

        $search = trim((string)($filters['search'] ?? ''));
        if ($search !== '') {
            $where[] = '(al.action LIKE :q OR al.resource_type LIKE :q OR al.metadata_json LIKE :q OR u.full_name LIKE :q OR u.email LIKE :q)';
            $params[':q'] = '%' . $search . '%';
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $countSql = "SELECT COUNT(*)
                     FROM audit_logs al
                     LEFT JOIN users u ON u.id = al.actor_user_id
                     {$whereSql}";
        $countStmt = $this->pdo->prepare($countSql);
        foreach ($params as $k => $v) {
            $countStmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int)$countStmt->fetchColumn();

        $perPage = max(5, min(100, $perPage));
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($totalPages, $page));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT al.id, al.actor_user_id, al.actor_role, al.action, al.resource_type,
                       al.resource_id, al.metadata_json, al.ip_hash, al.created_at,
                       u.full_name AS actor_name, u.email AS actor_email
                FROM audit_logs al
                LEFT JOIN users u ON u.id = al.actor_user_id
                {$whereSql}
                ORDER BY al.id DESC
                LIMIT :lim OFFSET :off";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'rows' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    public function distinctActions(): array
    {
        $stmt = $this->pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action ASC');
        return array_column($stmt->fetchAll(), 'action');
    }
}
