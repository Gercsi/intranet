<?php

declare(strict_types=1);

namespace Intranet\Core\Authorization;

final class PermissionScope
{
    public function __construct(
        public readonly ?int $organizationalUnitId = null,
        public readonly ?int $ownerUserId = null,
    ) {
    }
}
