<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class TicketAdminViewTest extends TestCase
{
    public function testFieldTypeLoopDoesNotShadowTranslationHelper(): void
    {
        $root = dirname(__DIR__, 2);
        $view = file_get_contents($root . '/resources/views/admin/tickets/index.php');

        self::assertIsString($view);
        self::assertStringContainsString('as $fieldType', $view);
        self::assertDoesNotMatchRegularExpression('/\bas\s+\$t\s*\)/', $view);
    }
}
