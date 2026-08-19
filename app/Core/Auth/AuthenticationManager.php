<?php

declare(strict_types=1);

namespace Intranet\Core\Auth;

use InvalidArgumentException;

final class AuthenticationManager
{
    /** @var array<string, AuthenticationProviderInterface> */
    private array $providers = [];

    /** @param iterable<AuthenticationProviderInterface> $providers */
    public function __construct(iterable $providers = [])
    {
        foreach ($providers as $provider) {
            $this->providers[$provider->name()] = $provider;
        }
    }

    public function authenticate(string $provider, AuthenticationCredentials $credentials): AuthenticationResult
    {
        if (!isset($this->providers[$provider])) {
            throw new InvalidArgumentException("Unknown authentication provider: {$provider}");
        }
        return $this->providers[$provider]->authenticate($credentials);
    }
}
