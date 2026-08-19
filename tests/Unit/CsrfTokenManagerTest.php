<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Security\CsrfTokenManager;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArraySessionStore;

final class CsrfTokenManagerTest extends TestCase
{
    public function testTokenIsStableAndValid(): void
    {
        $manager = new CsrfTokenManager(new ArraySessionStore());
        $token = $manager->token();
        self::assertSame($token, $manager->token());
        self::assertTrue($manager->isValid($token));
        self::assertFalse($manager->isValid('wrong'));
    }

    public function testRotationInvalidatesOldToken(): void
    {
        $manager = new CsrfTokenManager(new ArraySessionStore());
        $old = $manager->token();
        $new = $manager->rotate();
        self::assertNotSame($old, $new);
        self::assertFalse($manager->isValid($old));
        self::assertTrue($manager->isValid($new));
    }
}
