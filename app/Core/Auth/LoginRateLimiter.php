<?php

declare(strict_types=1);

namespace Intranet\Core\Auth;

use Intranet\Core\Database\Connection;

final class LoginRateLimiter
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $appKey,
        private readonly int $maxAttempts,
        private readonly int $windowSeconds,
    ) {
    }

    public function tooManyAttempts(string $identifier, string $ipAddress): bool
    {
        $query = $this->connection->pdo()->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE succeeded = 0 '
            . 'AND attempted_at >= :cutoff '
            . 'AND (identifier_hash = :identifier OR ip_hash = :ip)',
        );
        $query->execute([
            'cutoff' => gmdate('Y-m-d H:i:s.u', time() - $this->windowSeconds),
            'identifier' => $this->hash(mb_strtolower(trim($identifier))),
            'ip' => $this->hash($ipAddress),
        ]);
        return (int) $query->fetchColumn() >= $this->maxAttempts;
    }

    public function record(string $identifier, string $ipAddress, bool $succeeded): void
    {
        $query = $this->connection->pdo()->prepare(
            'INSERT INTO login_attempts (identifier_hash, ip_hash, succeeded, attempted_at) '
            . 'VALUES (:identifier, :ip, :succeeded, UTC_TIMESTAMP(6))',
        );
        $query->execute([
            'identifier' => $this->hash(mb_strtolower(trim($identifier))),
            'ip' => $this->hash($ipAddress),
            'succeeded' => $succeeded ? 1 : 0,
        ]);
    }

    private function hash(string $value): string
    {
        return hash_hmac('sha256', $value, $this->appKey);
    }
}
