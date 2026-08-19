<?php

declare(strict_types=1);

namespace Intranet\Core\Auth;

interface AuthenticationProviderInterface
{
    public function name(): string;
    public function authenticate(AuthenticationCredentials $credentials): AuthenticationResult;
}
