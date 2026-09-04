<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class EnterpriseUiRedesignTest extends TestCase
{
    public function testEmployeeAndAdministrationUseDistinctPermissionAwareShells(): void
    {
        $layout = file_get_contents(dirname(__DIR__, 2) . '/resources/views/layouts/app.php');

        self::assertIsString($layout);
        self::assertStringContainsString("\$isAdmin ? 'admin-shell' : 'employee-shell'", $layout);
        self::assertStringContainsString('class="employee-header"', $layout);
        self::assertStringContainsString('class="offcanvas-lg offcanvas-start admin-sidebar"', $layout);
        self::assertStringContainsString('class="admin-nav-group"', $layout);
        self::assertStringContainsString('$hasAdminAccess', $layout);
        self::assertStringContainsString('class="skip-link"', $layout);
    }

    public function testAdministrationNavigationKeepsRequestedSectionOrderWithoutHighlightedOverview(): void
    {
        $layout = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/views/layouts/app.php');
        $navigation = substr($layout, strpos($layout, '<nav class="admin-navigation">'));
        $positions = array_map(
            static fn(string $label): int => (int) strpos($navigation, $label),
            ["'Overview' : 'Áttekintés'", "'Content' : 'Tartalom'", '<summary>Ticketing</summary>', "'Learning' : 'Oktatás'", "'Bookings' : 'Foglalások'", '<summary>Identity &amp; Organization</summary>', "'System' : 'Rendszer'"]
        );

        self::assertNotContains(0, $positions);
        self::assertCount(7, array_unique($positions));
        self::assertTrue($positions[0] < $positions[1] && $positions[1] < $positions[2] && $positions[2] < $positions[3] && $positions[3] < $positions[4] && $positions[4] < $positions[5] && $positions[5] < $positions[6]);
        self::assertStringContainsString('<a class="admin-nav-link" href="<?= $e($url(\'/admin/identity\')) ?>">', $navigation);
        self::assertStringNotContainsString('admin-nav-link<?= $e($isActive(\'/admin/identity\')) ?>', $navigation);
    }

    public function testStylesUseCentralTokensAndContainNoDecorativeGradient(): void
    {
        $root = dirname(__DIR__, 2) . '/public/assets/css/';
        $entry = file_get_contents($root . 'app.css');
        $tokens = file_get_contents($root . 'tokens.css');
        $customCss = '';
        foreach (['tokens.css', 'base.css', 'layout.css', 'components.css', 'employee.css', 'admin.css', 'responsive.css'] as $file) {
            $contents = file_get_contents($root . $file);
            self::assertIsString($contents);
            $customCss .= $contents;
        }

        self::assertIsString($entry);
        self::assertIsString($tokens);
        self::assertStringContainsString('@import url("tokens.css?v=20260903-themes")', $entry);
        self::assertStringContainsString('--color-primary:', $tokens);
        self::assertStringContainsString('--color-admin-nav-text:', $tokens);
        self::assertStringContainsString('--color-admin-nav-muted:', $tokens);
        self::assertStringContainsString('--radius-md:', $tokens);
        self::assertStringNotContainsString('linear-gradient', $customCss);
        self::assertStringNotContainsString('radial-gradient', $customCss);
        self::assertStringNotContainsString('.dashboard-hero', $customCss);
    }

    public function testHomepageUsesRealContentHierarchyInsteadOfFeatureCardGrid(): void
    {
        $view = file_get_contents(dirname(__DIR__, 2) . '/resources/views/dashboard/index.php');

        self::assertIsString($view);
        self::assertStringContainsString('class="portal-search"', $view);
        self::assertStringContainsString('class="portal-grid"', $view);
        self::assertStringContainsString('class="featured-story"', $view);
        self::assertStringContainsString('class="news-list"', $view);
        self::assertStringContainsString('class="quick-links"', $view);
        self::assertStringNotContainsString('dashboard-card', $view);
    }

    public function testSurveyOnlyManagerCanEnterAdministrationAndSeesContentNavigation(): void
    {
        $layout = file_get_contents(dirname(__DIR__, 2) . '/resources/views/layouts/app.php');

        self::assertIsString($layout);
        self::assertStringContainsString("\$adminHomeUrl = \$hasIdentityAdmin", $layout);
        self::assertStringContainsString("\$hasSurveyAdmin ? '/admin/surveys' : '/admin/events'", $layout);
        self::assertSame(2, substr_count($layout, '$url($adminHomeUrl)'));
        self::assertStringContainsString('$hasNewsAdmin || $hasEventAdmin || $hasSurveyAdmin', $layout);
        self::assertStringContainsString("str_contains(\$requestPath, '/admin/surveys')", $layout);
        self::assertStringContainsString('$url(\'/admin/surveys\')', $layout);
    }
}
