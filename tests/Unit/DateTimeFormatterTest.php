<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\I18n\DateTimeFormatter;
use PHPUnit\Framework\TestCase;

final class DateTimeFormatterTest extends TestCase
{
    public function testSummerUtcValueUsesBudapestDaylightSavingTime(): void
    {
        self::assertSame('2026-08-25 13:47:59', (new DateTimeFormatter())->dateTime('2026-08-25 11:47:59.950875'));
    }

    public function testWinterUtcValueUsesBudapestStandardTime(): void
    {
        self::assertSame('2026-01-15 12:47:59', (new DateTimeFormatter())->dateTime('2026-01-15 11:47:59.950875'));
    }
}
