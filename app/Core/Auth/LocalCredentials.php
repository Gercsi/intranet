<?php

declare(strict_types=1);

namespace Intranet\Core\Auth;

final class LocalCredentials implements AuthenticationCredentials
{
    public function __construct(
        public readonly string $identifier,
        public readonly string $password,
        public readonly string $ipAddress,
    ) {
    }
}
