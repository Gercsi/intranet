<?php

declare(strict_types=1);

namespace Intranet\Core\Auth;

use Intranet\Core\Security\CsrfTokenManager;
use Intranet\Core\Session\SessionStoreInterface;

final class SessionAuthenticator
{
    private const USER_KEY = 'auth_user_id';

    public function __construct(
        private readonly SessionStoreInterface $session,
        private readonly UserRepositoryInterface $users,
        private readonly AuthContext $context,
        private readonly CsrfTokenManager $csrf,
    ) {
    }

    public function restore(): void
    {
        $id = $this->session->get(self::USER_KEY);
        if (!is_int($id) && !ctype_digit((string) $id)) {
            $this->context->setUser(null);
            return;
        }
        $user = $this->users->findActiveIdentity((int) $id);
        if ($user === null) {
            $this->session->remove(self::USER_KEY);
        }
        $this->context->setUser($user);
    }

    public function login(UserIdentity $identity): void
    {
        $this->session->regenerate();
        $this->session->put(self::USER_KEY, $identity->id);
        $this->context->setUser($identity);
        $this->csrf->rotate();
    }

    public function logout(): void
    {
        $this->context->setUser(null);
        $this->session->invalidate();
    }
}
