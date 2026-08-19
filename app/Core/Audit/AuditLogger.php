<?php

declare(strict_types=1);

namespace Intranet\Core\Audit;

use Intranet\Core\Database\Connection;

final class AuditLogger
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @param array<string, mixed>|null $oldValues @param array<string, mixed>|null $newValues @param array<string, mixed> $metadata */
    public function record(
        string $eventType,
        ?int $actorUserId,
        ?string $entityType = null,
        ?string $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        array $metadata = [],
        ?string $requestId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $query = $this->connection->pdo()->prepare(
            'INSERT INTO audit_logs (request_id, actor_user_id, event_type, entity_type, entity_id, old_values, new_values, metadata, ip_address, user_agent, occurred_at) '
            . 'VALUES (:request_id, :actor, :event_type, :entity_type, :entity_id, :old_values, :new_values, :metadata, :ip, :user_agent, UTC_TIMESTAMP(6))',
        );
        $query->execute([
            'request_id' => $requestId,
            'actor' => $actorUserId,
            'event_type' => $eventType,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $oldValues === null ? null : json_encode($oldValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'new_values' => $newValues === null ? null : json_encode($newValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'ip' => $ipAddress,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 500),
        ]);
    }
}
