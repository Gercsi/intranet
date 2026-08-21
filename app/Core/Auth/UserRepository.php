<?php

declare(strict_types=1);

namespace Intranet\Core\Auth;

use Intranet\Core\Database\Connection;

final class UserRepository implements UserRepositoryInterface
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return array<string, mixed>|null */
    public function findActiveLocalByIdentifier(string $identifier): ?array
    {
        $query = $this->connection->pdo()->prepare(
            "SELECT u.id, u.username, u.email, u.display_name, u.locale, lc.password_hash, lc.must_change_password "
            . "FROM users u INNER JOIN local_credentials lc ON lc.user_id = u.id "
            . "WHERE u.status = 'active' AND (u.username = :username OR u.email = :email) LIMIT 1",
        );
        $normalized = mb_strtolower(trim($identifier));
        $query->execute(['username' => $normalized, 'email' => $normalized]);
        $row = $query->fetch();
        return is_array($row) ? $row : null;
    }

    public function findActiveIdentity(int $id): ?UserIdentity
    {
        $query = $this->connection->pdo()->prepare(
            "SELECT u.id, u.username, u.email, u.display_name, u.locale, COALESCE(lc.must_change_password, 0) AS must_change_password "
            . "FROM users u LEFT JOIN local_credentials lc ON lc.user_id = u.id "
            . "WHERE u.id = :id AND u.status = 'active' LIMIT 1",
        );
        $query->execute(['id' => $id]);
        $row = $query->fetch();
        return is_array($row) ? $this->identity($row) : null;
    }

    public function updateLastLogin(int $id): void
    {
        $query = $this->connection->pdo()->prepare('UPDATE users SET last_login_at = UTC_TIMESTAMP(6) WHERE id = :id');
        $query->execute(['id' => $id]);
    }

    public function updatePasswordHash(int $id, string $hash): void
    {
        $query = $this->connection->pdo()->prepare(
            'UPDATE local_credentials SET password_hash = :hash, password_changed_at = UTC_TIMESTAMP(6) WHERE user_id = :id',
        );
        $query->execute(['id' => $id, 'hash' => $hash]);
    }

    public function completeForcedPasswordChange(int $id, string $hash): void
    {
        $query = $this->connection->pdo()->prepare(
            'UPDATE local_credentials SET password_hash = :hash, must_change_password = 0, '
            . 'password_changed_at = UTC_TIMESTAMP(6), failed_attempts = 0, locked_until = NULL WHERE user_id = :id',
        );
        $query->execute(['id' => $id, 'hash' => $hash]);
    }

    /** @param array<string, mixed> $row */
    public function identity(array $row): UserIdentity
    {
        return new UserIdentity(
            (int) $row['id'],
            (string) $row['username'],
            (string) $row['display_name'],
            (string) $row['email'],
            (string) $row['locale'],
            (bool) ($row['must_change_password'] ?? false),
        );
    }
}
