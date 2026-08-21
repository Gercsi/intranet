<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Validation\BusinessDate;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BusinessDateTest extends TestCase
{
    public function testSupportedDatesAreAccepted():void{self::assertSame('1900-01-01',BusinessDate::date('1900-01-01'));self::assertSame('2100-12-31',BusinessDate::date('2100-12-31'));self::assertSame('2026-08-19 08:00:00',BusinessDate::utcDateTime('2026-08-19T10:00','Europe/Budapest'));}
    #[DataProvider('invalidDates')]public function testInvalidOrUnreasonableDatesAreRejected(string$value):void{$this->expectException(InvalidArgumentException::class);BusinessDate::date($value);}
    /** @return array<string,array{string}> */public static function invalidDates():array{return['six-digit year'=>['123456-01-01'],'too early'=>['1899-12-31'],'too late'=>['2101-01-01'],'invalid day'=>['2026-02-30'],'ambiguous'=>['next monday']];}
}
