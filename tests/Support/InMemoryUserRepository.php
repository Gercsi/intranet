<?php

declare(strict_types=1);

namespace Tests\Support;

use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Auth\UserRepositoryInterface;

final class InMemoryUserRepository implements UserRepositoryInterface
{
    /** @var array<int, UserIdentity> */
    public array $users = [];
    public function findActiveLocalByIdentifier(string $identifier): ?array { return null; }
    public function findActiveIdentity(int $id): ?UserIdentity { return $this->users[$id] ?? null; }
    public function updateLastLogin(int $id): void {}
    public function updatePasswordHash(int $id, string $hash): void {}
    public function identity(array $row): UserIdentity { return $this->users[(int) $row['id']]; }
}
