<?php

declare(strict_types=1);

namespace Intranet\Core\Auth;

final class LocalAuthenticationProvider implements AuthenticationProviderInterface
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly LoginRateLimiter $rateLimiter,
    ) {
    }

    public function name(): string
    {
        return 'local';
    }

    public function authenticate(AuthenticationCredentials $credentials): AuthenticationResult
    {
        if (!$credentials instanceof LocalCredentials) {
            return AuthenticationResult::failure('unsupported_credentials');
        }
        if ($this->rateLimiter->tooManyAttempts($credentials->identifier, $credentials->ipAddress)) {
            return AuthenticationResult::failure('rate_limited');
        }

        $row = $this->users->findActiveLocalByIdentifier($credentials->identifier);
        $valid = $row !== null && password_verify($credentials->password, (string) $row['password_hash']);
        $this->rateLimiter->record($credentials->identifier, $credentials->ipAddress, $valid);
        if ($row === null) {
            password_verify($credentials->password, '$2y$12$wH0w8Xj.q9YbjpZz4Qz4ye5SnyVCIB91pxVigD6K5uGZL6PxA0x5a');
        }
        if (!$valid || $row === null) {
            return AuthenticationResult::failure();
        }

        if (password_needs_rehash((string) $row['password_hash'], PASSWORD_ARGON2ID)) {
            $this->users->updatePasswordHash((int) $row['id'], password_hash($credentials->password, PASSWORD_ARGON2ID));
        }
        $this->users->updateLastLogin((int) $row['id']);
        return AuthenticationResult::success($this->users->identity($row));
    }
}
