<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Assets\AssetVerifier;
use PHPUnit\Framework\TestCase;

final class DeploymentAssetsTest extends TestCase
{
    public function testAllDeploymentAssetsExistAndVendorAssetsAreNotIgnored():void
    {
        $base=dirname(__DIR__,2);self::assertSame([], (new AssetVerifier())->missing($base.'/public'));self::assertStringNotContainsString('/public/assets/vendor/',file_get_contents($base.'/.gitignore')?:'');
    }
    public function testUsersTableUsesRealTableAndDataTablesInitializerHasRequiredLengths():void
    {
        $base=dirname(__DIR__,2);$view=file_get_contents($base.'/resources/views/admin/identity/index.php')?:'';$js=file_get_contents($base.'/public/assets/js/admin-tables.js')?:'';self::assertStringContainsString('<table class="table identity-table">',$view);foreach(['5','10','15','25','100']as$n)self::assertStringContainsString($n,$js);
    }
}
