<?php

declare(strict_types=1);

namespace Intranet\Core\Authorization;

use Intranet\Core\Auth\UserIdentity;

interface PolicyInterface
{
    public function resourceType(): string;
    public function allows(UserIdentity $user, string $action, object $resource): bool;
}
