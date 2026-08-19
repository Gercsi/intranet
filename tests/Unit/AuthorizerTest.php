<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionGrantRepositoryInterface;
use Intranet\Core\Authorization\PermissionScope;
use PHPUnit\Framework\TestCase;

final class AuthorizerTest extends TestCase
{
    public function testAnonymousUserIsDenied(): void
    {
        $grants = new class implements PermissionGrantRepositoryInterface {
            public function userHasPermission(int $userId, string $permission, ?int $organizationalUnitId): bool { return true; }
            public function userHasAnyPermission(int $userId, string $permission): bool { return true; }
        };
        self::assertFalse((new Authorizer(new AuthContext(), $grants))->can('system.admin'));
    }

    public function testScopeIsPassedToGrantRepository(): void
    {
        $context = new AuthContext();
        $context->setUser(new UserIdentity(7, 'u', 'User', 'u@example.com', 'hu'));
        $grants = new class implements PermissionGrantRepositoryInterface {
            public ?int $scope = null;
            public function userHasPermission(int $userId, string $permission, ?int $organizationalUnitId): bool { $this->scope = $organizationalUnitId; return $userId === 7; }
            public function userHasAnyPermission(int $userId, string $permission): bool { return $userId === 7; }
        };
        self::assertTrue((new Authorizer($context, $grants))->can('ticket.manage', new PermissionScope(12)));
        self::assertSame(12, $grants->scope);
    }

    public function testCanAnyUsesCrossScopeGrantLookup(): void
    {
        $context = new AuthContext();
        $context->setUser(new UserIdentity(7, 'u', 'User', 'u@example.com', 'hu'));
        $grants = new class implements PermissionGrantRepositoryInterface {
            public function userHasPermission(int $userId, string $permission, ?int $organizationalUnitId): bool { return false; }
            public function userHasAnyPermission(int $userId, string $permission): bool { return $userId === 7 && $permission === 'news.edit'; }
        };

        self::assertTrue((new Authorizer($context, $grants))->canAny('news.edit'));
    }
}
