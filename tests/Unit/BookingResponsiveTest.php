<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class BookingResponsiveTest extends TestCase
{
    public function testBookingLayoutHasNarrowScreenFallbacksAndAccessibleSlotFocus(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/employee.css');
        self::assertStringContainsString('.booking-flow-grid', $css);
        self::assertStringContainsString('@media (max-width: 767.98px)', $css);
        self::assertStringContainsString('.booking-slot input:focus-visible + span', $css);
        self::assertStringContainsString('grid-template-columns: minmax(0, 1fr)', $css);
    }
}
