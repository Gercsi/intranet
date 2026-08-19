<?php

declare(strict_types=1);

namespace Intranet\Core\Security;

use Intranet\Core\Session\SessionStoreInterface;

final class CsrfTokenManager
{
    private const SESSION_KEY = '_csrf_token';

    public function __construct(private readonly SessionStoreInterface $session)
    {
    }

    public function token(): string
    {
        $token = $this->session->get(self::SESSION_KEY);
        if (!is_string($token) || strlen($token) < 32) {
            $token = bin2hex(random_bytes(32));
            $this->session->put(self::SESSION_KEY, $token);
        }
        return $token;
    }

    public function isValid(?string $token): bool
    {
        $expected = $this->session->get(self::SESSION_KEY);
        return is_string($expected) && is_string($token) && hash_equals($expected, $token);
    }

    public function rotate(): string
    {
        $this->session->remove(self::SESSION_KEY);
        return $this->token();
    }
}
