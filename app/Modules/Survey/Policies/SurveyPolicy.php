<?php

declare(strict_types=1);

namespace Intranet\Modules\Survey\Policies;

use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionScope;

final class SurveyPolicy
{
    public function __construct(private readonly Authorizer $authorizer) {}
    public function can(string $permission, ?int $ownerOrgId=null): bool { return $this->authorizer->can($permission,new PermissionScope($ownerOrgId)); }
    public function canAny(string $permission): bool { return $this->authorizer->canAny($permission); }
}
