<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Theme\ThemeCatalog;
use PHPUnit\Framework\TestCase;

final class ThemeUxTest extends TestCase
{
    public function testCatalogContainsAceAndThreeBrandNeutralThemes(): void
    {
        self::assertSame(['ace','horizon','meadow','nova'],array_keys(ThemeCatalog::all()));
        foreach (ThemeCatalog::all() as $theme) self::assertCount(5,$theme['colors']);
    }

    public function testAdminPickerAndTokenBasedPreviewArePresent(): void
    {
        $root=dirname(__DIR__,2);
        $view=(string)file_get_contents($root.'/resources/views/admin/theme/index.php');
        $tokens=(string)file_get_contents($root.'/public/assets/css/tokens.css');
        $layout=(string)file_get_contents($root.'/resources/views/layouts/app.php');
        self::assertStringContainsString('data-theme-picker',$view);
        self::assertStringContainsString('theme-palette',$view);
        self::assertStringContainsString('data-ui-theme="<?= $e($uiTheme) ?>"',$layout);
        foreach(['horizon','meadow','nova'] as $theme) self::assertStringContainsString('data-ui-theme="'.$theme.'"',$tokens);
        self::assertStringNotContainsString('<script>',$view);
    }
}
