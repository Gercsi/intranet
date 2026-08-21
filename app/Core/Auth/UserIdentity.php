<?php

declare(strict_types=1);

namespace Intranet\Core\Auth;

final class UserIdentity
{
    public function __construct(
        public readonly int $id,
        public readonly string $username,
        public readonly string $displayName,
        public readonly string $email,
        public readonly string $locale,
        public readonly bool $mustChangePassword = false,
    ) {
    }
}
