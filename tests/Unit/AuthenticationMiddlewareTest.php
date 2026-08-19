<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Http\Middleware\AuthenticationMiddleware;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\UrlGenerator;
use PHPUnit\Framework\TestCase;
use Tests\Support\CallbackHandler;

final class AuthenticationMiddlewareTest extends TestCase
{
    public function testAnonymousAccessIsRedirected(): void
    {
        $handler = new CallbackHandler();
        $response = (new AuthenticationMiddleware(new AuthContext(), new UrlGenerator('/intranet/public')))->process(new Request('GET', '/'), $handler);
        self::assertSame(303, $response->status());
        self::assertSame('/intranet/public/login', $response->headers()['Location']);
        self::assertFalse($handler->called);
    }

    public function testAuthenticatedAccessContinues(): void
    {
        $auth = new AuthContext();
        $auth->setUser(new UserIdentity(1, 'user', 'User', 'user@example.com', 'hu'));
        $handler = new CallbackHandler();
        $response = (new AuthenticationMiddleware($auth, new UrlGenerator('')))->process(new Request('GET', '/'), $handler);
        self::assertSame(200, $response->status());
        self::assertTrue($handler->called);
    }
}
