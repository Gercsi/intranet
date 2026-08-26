<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class AdminUxAssetsTest extends TestCase
{
    public function testAdminTablesUseTheRequiredSharedEnterpriseDefaults(): void
    {
        $script = $this->asset('public/assets/js/admin-tables.js');

        self::assertStringContainsString('pageLength: 5', $script);
        self::assertStringContainsString('lengthMenu: [5, 10, 15, 25, 100]', $script);
        self::assertStringContainsString('responsive: true', $script);
        self::assertStringContainsString("search: 'Keresés:'", $script);
        self::assertStringContainsString("bottomEnd: 'paging'", $script);
        self::assertStringContainsString("document.querySelectorAll('.admin-content table, table[data-data-table]')", $script);
    }

    public function testDependentSubcategoryFilterClearsStaleValuesAndHasEmptyStates(): void
    {
        $script = $this->asset('public/assets/js/app.js');

        self::assertStringContainsString("select[name=\"category_id\"]", $script);
        self::assertStringContainsString("select[name=\"subcategory_id\"]", $script);
        self::assertStringContainsString("category.addEventListener('change', () => refresh(true))", $script);
        self::assertStringContainsString("if (clearSelection) subcategory.value = ''", $script);
        self::assertStringContainsString('Válassz előbb kategóriát', $script);
        self::assertStringContainsString('Nincs elérhető alkategória', $script);
    }

    public function testEqualHeightAdminCardsRemainNaturalOnMobile(): void
    {
        $css = $this->asset('public/assets/css/admin.css');

        self::assertStringContainsString('.admin-content .row.g-3 > [class*="col-"]', $css);
        self::assertStringContainsString('height: 100%', $css);
        self::assertMatchesRegularExpression('/@media\s*\(max-width:\s*991\.98px\)[\s\S]*height:\s*auto/', $css);
    }

    public function testSelectFieldOptionsEditorIsVisibleOnlyForSelectTypes(): void
    {
        $script = $this->asset('public/assets/js/app.js');
        $labels = $this->asset('public/assets/js/form-labels.js');
        $view = $this->asset('resources/views/admin/tickets/index.php');

        self::assertStringContainsString('[data-admin-form="field"]', $script);
        self::assertStringContainsString("['single_select', 'multi_select'].includes(type.value)", $script);
        self::assertStringContainsString('optionsInput.required = selectType', $script);
        self::assertStringContainsString('name="options_json"', $view);
        self::assertStringContainsString('Választható opciók (JSON)', $view);
        self::assertStringContainsString('.admin-content input', $labels);
    }

    public function testOrganizationHierarchyHasRootGroupsAndVisibleDepthLevels(): void
    {
        $view = $this->asset('resources/views/admin/identity/index.php');
        $css = $this->asset('public/assets/css/admin.css');

        self::assertStringContainsString('organization-root-group', $view);
        self::assertStringContainsString('organization-depth-', $view);
        self::assertStringContainsString('.organization-depth-1 { padding-left: 2.25rem; }', $css);
        self::assertStringContainsString('.organization-depth-2 { padding-left: 3.75rem; }', $css);
    }

    public function testDashboardStretchedEventLinksStayInsideTheirOwnCard(): void
    {
        $css = $this->asset('public/assets/css/employee.css');

        self::assertMatchesRegularExpression('/\.compact-event\s*\{[^}]*position:\s*relative;/', $css);
    }

    private function asset(string $path): string
    {
        $content = file_get_contents(dirname(__DIR__, 2) . '/' . $path);
        self::assertIsString($content);
        return $content;
    }
}
