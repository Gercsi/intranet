<?php

declare (strict_types=1);
namespace Intranet\Modules\Booking\Policies;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionScope;
final class BookingPolicy
{
    public function __construct(private readonly Authorizer $authorizer, private readonly AuthContext $auth)
    {
    }
    public function can(string $permission, int $organization): bool
    {
        return $this->authorizer->can($permission, new PermissionScope(organizationalUnitId: $organization));
    }
    public function canAny(string $permission): bool
    {
        return $this->authorizer->canAny($permission);
    }
    /** @param array<string,mixed> $booking */
    public function owns(array $booking): bool
    {
        return $this->auth->id() !== null && (int) $booking['user_id'] === $this->auth->id();
    }
}