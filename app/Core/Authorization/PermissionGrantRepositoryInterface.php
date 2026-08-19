<?php

declare(strict_types=1);

namespace Intranet\Core\Authorization;

interface PermissionGrantRepositoryInterface
{
    public function userHasPermission(int $userId, string $permission, ?int $organizationalUnitId): bool;
    public function userHasAnyPermission(int $userId, string $permission): bool;
}
