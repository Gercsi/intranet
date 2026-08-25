<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class AceBrandingAssetsTest extends TestCase
{
    public function testOfficialAceTokensAndAccessibleTypographyAreCentralized(): void
    {
        $tokens = $this->asset('public/assets/css/tokens.css');
        $base = $this->asset('public/assets/css/base.css');

        foreach (['#00567c', '#8a8d8e', '#bcbbba', '#ffbf3b', '#e2231a', '#9f3122'] as $color) {
            self::assertStringContainsString($color, strtolower($tokens));
        }

        self::assertStringContainsString('Arial, Helvetica, "Helvetica Neue", sans-serif', $base);
        self::assertStringContainsString('var(--color-primary)', $base);
        self::assertStringNotContainsString('a:not(.btn):visited', $base);
        self::assertStringNotContainsString('gradient', strtolower($this->ownCss()));
    }

    public function testAllSuppliedBrandAssetsExistAndShellsReferenceTheCorrectVariants(): void
    {
        foreach (['ace-logo-positive.png', 'ace-logo-negative.jpg', 'ace-mark-black.png'] as $filename) {
            $path = dirname(__DIR__, 2) . '/public/assets/brand/' . $filename;
            self::assertFileExists($path);
            self::assertGreaterThan(1_000, filesize($path));
        }

        $app = $this->asset('resources/views/layouts/app.php');
        $login = $this->asset('resources/views/auth/login.php');
        $password = $this->asset('resources/views/auth/change-password.php');

        self::assertStringContainsString('/assets/brand/ace-logo-negative.jpg', $app);
        self::assertStringContainsString('/assets/brand/ace-mark-black.png', $app);
        self::assertStringContainsString('/assets/brand/ace-logo-negative.jpg', $login);
        self::assertStringContainsString('/assets/brand/ace-logo-negative.jpg', $password);
    }

    public function testResponsiveLogoStrategyAndAceAnalyticsPaletteAreConfigured(): void
    {
        $responsive = $this->asset('public/assets/css/responsive.css');
        $analytics = $this->asset('public/assets/js/ticket-analytics.js');

        self::assertMatchesRegularExpression('/@media\s*\(max-width:\s*767\.98px\)[\s\S]*\.brand-logo-full\s*\{\s*display:\s*none/', $responsive);
        self::assertMatchesRegularExpression('/@media\s*\(max-width:\s*767\.98px\)[\s\S]*\.brand-logo-mark\s*\{\s*display:\s*block/', $responsive);
        self::assertMatchesRegularExpression('/@media\s*\(min-width:\s*992px\)[\s\S]*\.admin-sidebar\s*\{[^}]*background:\s*var\(--color-admin-sidebar\)\s*!important/', $responsive);
        self::assertStringContainsString("['#00567C', '#8A8D8E', '#FFBF3B', '#E2231A', '#9F3122', '#BCBBBA'", $analytics);
        self::assertStringContainsString('Arial, Helvetica, "Helvetica Neue", sans-serif', $analytics);
    }

    private function ownCss(): string
    {
        $content = '';
        foreach (glob(dirname(__DIR__, 2) . '/public/assets/css/*.css') ?: [] as $path) {
            $css = file_get_contents($path);
            self::assertIsString($css);
            $content .= $css;
        }

        return $content;
    }

    private function asset(string $path): string
    {
        $content = file_get_contents(dirname(__DIR__, 2) . '/' . $path);
        self::assertIsString($content);
        return $content;
    }
}
