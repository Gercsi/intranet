<?php

declare(strict_types=1);

namespace Intranet\Core\Authorization;

use Intranet\Core\Auth\AuthContext;

final class Authorizer
{
    public function __construct(
        private readonly AuthContext $auth,
        private readonly PermissionGrantRepositoryInterface $grants,
    ) {
    }

    public function can(string $permission, ?PermissionScope $scope = null): bool
    {
        $userId = $this->auth->id();
        if ($userId === null) {
            return false;
        }
        if ($scope?->ownerUserId !== null && $scope->ownerUserId === $userId && str_ends_with($permission, '.view_own')) {
            return $this->grants->userHasPermission($userId, $permission, null);
        }
        return $this->grants->userHasPermission($userId, $permission, $scope?->organizationalUnitId);
    }

    public function canAny(string $permission): bool
    {
        $userId = $this->auth->id();
        return $userId !== null && $this->grants->userHasAnyPermission($userId, $permission);
    }
}
