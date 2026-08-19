<?php

declare(strict_types=1);

namespace Intranet\Core\Session;

use Intranet\Core\Database\Connection;
use PDO;
use SessionHandlerInterface;

final class DatabaseSessionHandler implements SessionHandlerInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly int $lifetimeSeconds,
        private readonly string $appKey,
        private readonly string $ipAddress,
        private readonly string $userAgent,
    ) {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $query = $this->connection->pdo()->prepare(
            'SELECT payload FROM user_sessions WHERE id_hash = :id_hash AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP(6)',
        );
        $query->execute(['id_hash' => $this->hash($id)]);
        $payload = $query->fetchColumn();
        return is_string($payload) ? $payload : '';
    }

    public function write(string $id, string $data): bool
    {
        $userId = isset($_SESSION['auth_user_id']) ? (int) $_SESSION['auth_user_id'] : null;
        $query = $this->connection->pdo()->prepare(
            'INSERT INTO user_sessions '
            . '(id_hash, user_id, payload, ip_hash, user_agent_hash, last_activity_at, expires_at, created_at) '
            . 'VALUES (:id_hash, :user_id, :payload, :ip_hash, :ua_hash, UTC_TIMESTAMP(6), '
            . 'DATE_ADD(UTC_TIMESTAMP(6), INTERVAL :lifetime SECOND), UTC_TIMESTAMP(6)) '
            . 'ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), payload = VALUES(payload), '
            . 'ip_hash = VALUES(ip_hash), user_agent_hash = VALUES(user_agent_hash), '
            . 'last_activity_at = VALUES(last_activity_at), expires_at = VALUES(expires_at)',
        );
        return $query->execute([
            'id_hash' => $this->hash($id),
            'user_id' => $userId,
            'payload' => $data,
            'ip_hash' => $this->ipAddress === '' ? null : $this->hash($this->ipAddress),
            'ua_hash' => $this->userAgent === '' ? null : $this->hash($this->userAgent),
            'lifetime' => $this->lifetimeSeconds,
        ]);
    }

    public function destroy(string $id): bool
    {
        $query = $this->connection->pdo()->prepare('DELETE FROM user_sessions WHERE id_hash = :id_hash');
        return $query->execute(['id_hash' => $this->hash($id)]);
    }

    public function gc(int $max_lifetime): int|false
    {
        return $this->connection->pdo()->exec('DELETE FROM user_sessions WHERE expires_at <= UTC_TIMESTAMP(6) OR revoked_at IS NOT NULL');
    }

    private function hash(string $value): string
    {
        return hash_hmac('sha256', $value, $this->appKey);
    }
}
