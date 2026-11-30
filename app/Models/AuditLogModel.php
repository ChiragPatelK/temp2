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
}
