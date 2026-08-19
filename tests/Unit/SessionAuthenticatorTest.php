<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\SessionAuthenticator;
use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Security\CsrfTokenManager;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArraySessionStore;
use Tests\Support\InMemoryUserRepository;

final class SessionAuthenticatorTest extends TestCase
{
    public function testLoginRegeneratesSessionAndStoresOnlyUserId(): void
    {
        $store = new ArraySessionStore();
        $context = new AuthContext();
        $auth = new SessionAuthenticator($store, new InMemoryUserRepository(), $context, new CsrfTokenManager($store));
        $identity = new UserIdentity(42, 'anna', 'Anna User', 'anna@example.com', 'hu');
        $auth->login($identity);
        self::assertSame(1, $store->regenerations);
        self::assertSame(42, $store->get('auth_user_id'));
        self::assertSame(42, $context->id());
    }

    public function testRestoreRejectsMissingUser(): void
    {
        $store = new ArraySessionStore();
        $store->put('auth_user_id', 999);
        $context = new AuthContext();
        (new SessionAuthenticator($store, new InMemoryUserRepository(), $context, new CsrfTokenManager($store)))->restore();
        self::assertFalse($context->check());
        self::assertNull($store->get('auth_user_id'));
    }
}
