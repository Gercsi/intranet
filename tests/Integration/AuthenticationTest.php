<?php

declare(strict_types=1);

namespace Tests\Integration;

use Intranet\Core\Auth\LocalAuthenticationProvider;
use Intranet\Core\Auth\LocalCredentials;
use Intranet\Core\Auth\LoginRateLimiter;
use Intranet\Core\Auth\UserRepository;
use Intranet\Core\Database\AdminSeeder;
use Tests\Support\DatabaseTestCase;

final class AuthenticationTest extends DatabaseTestCase
{
    public function testValidAndInvalidLocalAuthentication(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $password = 'Secure-Test!Pass9-' . $suffix;
        $username = 'auth_' . $suffix;
        $userId = (new AdminSeeder(self::$connection))->run($username, $username . '@example.test', 'Auth Test', $password);
        $provider = new LocalAuthenticationProvider(
            new UserRepository(self::$connection),
            new LoginRateLimiter(self::$connection, self::$config->requireString('app.key'), 5, 900),
        );
        $success = $provider->authenticate(new LocalCredentials($username, $password, '127.0.0.10'));
        self::assertTrue($success->succeeded);
        self::assertSame($userId, $success->identity?->id);

        $failure = $provider->authenticate(new LocalCredentials($username, 'wrong-password', '127.0.0.11'));
        self::assertFalse($failure->succeeded);
        self::assertNull($failure->identity);
    }

    public function testRateLimiterBlocksAfterConfiguredFailures(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $octets = array_map('ord', str_split(random_bytes(3)));
        $ip = sprintf('10.%d.%d.%d', $octets[0], $octets[1], $octets[2]);
        $limiter = new LoginRateLimiter(self::$connection, self::$config->requireString('app.key'), 2, 900);
        self::assertFalse($limiter->tooManyAttempts($suffix, $ip));
        $limiter->record($suffix, $ip, false);
        $limiter->record($suffix, $ip, false);
        self::assertTrue($limiter->tooManyAttempts($suffix, $ip));
    }
}
