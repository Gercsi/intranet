<?php

declare(strict_types=1);

namespace Intranet\Core\Auth;

interface UserRepositoryInterface
{
    /** @return array<string, mixed>|null */
    public function findActiveLocalByIdentifier(string $identifier): ?array;
    public function findActiveIdentity(int $id): ?UserIdentity;
    public function updateLastLogin(int $id): void;
    public function updatePasswordHash(int $id, string $hash): void;
    /** @param array<string, mixed> $row */
    public function identity(array $row): UserIdentity;
}
