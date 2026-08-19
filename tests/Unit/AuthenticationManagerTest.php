<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Auth\AuthenticationCredentials;
use Intranet\Core\Auth\AuthenticationManager;
use Intranet\Core\Auth\AuthenticationProviderInterface;
use Intranet\Core\Auth\AuthenticationResult;
use Intranet\Core\Auth\LocalCredentials;
use Intranet\Core\Auth\UserIdentity;
use PHPUnit\Framework\TestCase;

final class AuthenticationManagerTest extends TestCase
{
    public function testDelegatesToSelectedProvider(): void
    {
        $provider = new class implements AuthenticationProviderInterface {
            public function name(): string { return 'fake'; }
            public function authenticate(AuthenticationCredentials $credentials): AuthenticationResult
            {
                return AuthenticationResult::success(new UserIdentity(1, 'test', 'Test User', 'test@example.com', 'hu'));
            }
        };
        $result = (new AuthenticationManager([$provider]))->authenticate('fake', new LocalCredentials('a', 'b', '127.0.0.1'));
        self::assertTrue($result->succeeded);
        self::assertSame(1, $result->identity?->id);
    }
}
