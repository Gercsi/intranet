<?php

declare(strict_types=1);

namespace Tests\Integration;

use Intranet\Core\Theme\ThemeService;
use InvalidArgumentException;
use Tests\Support\DatabaseTestCase;

final class ThemeServiceTest extends DatabaseTestCase
{
    public function testThemeCanBeActivatedFromAllowlist(): void
    {
        $userId=(int)self::$connection->pdo()->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
        $service=new ThemeService(self::$connection);
        $service->activate('horizon',$userId);
        self::assertSame('horizon',$service->active());
        $service->activate('ace',$userId);
    }

    public function testUnknownThemeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ThemeService(self::$connection))->activate('javascript:alert(1)',1);
    }

    public function testThemeManagementIsNotGrantedToRegularIntranetUsers(): void
    {
        $query=self::$connection->pdo()->query("SELECT r.code FROM role_permissions rp INNER JOIN roles r ON r.id=rp.role_id INNER JOIN permissions p ON p.id=rp.permission_id WHERE p.code='theme.manage' ORDER BY r.code");
        self::assertSame(['system_admin'],$query->fetchAll(\PDO::FETCH_COLUMN));
    }
}
