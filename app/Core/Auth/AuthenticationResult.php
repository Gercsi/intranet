<?php

declare(strict_types=1);

namespace Intranet\Core\Auth;

final class AuthenticationResult
{
    private function __construct(
        public readonly bool $succeeded,
        public readonly ?UserIdentity $identity,
        public readonly string $reason,
    ) {
    }

    public static function success(UserIdentity $identity): self
    {
        return new self(true, $identity, 'success');
    }

    public static function failure(string $reason = 'invalid_credentials'): self
    {
        return new self(false, null, $reason);
    }
}
