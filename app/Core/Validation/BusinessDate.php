<?php

declare(strict_types=1);

namespace Intranet\Core\Validation;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class BusinessDate
{
    public const MIN_YEAR = 1900;
    public const MAX_YEAR = 2100;

    public static function date(string $value): string
    {
        $value=trim($value);
        if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',$value,$parts)||!checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])){throw new InvalidArgumentException('Érvénytelen dátum.');}
        self::year((int)$parts[1]);
        return$value;
    }

    public static function utcDateTime(string $value,string $timezone): string
    {
        $value=trim($value);
        if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?$/',$value,$parts)
            ||!checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])||(int)$parts[4]>23||(int)$parts[5]>59||(isset($parts[6])&&(int)$parts[6]>59)){
            throw new InvalidArgumentException('Érvénytelen dátum.');
        }
        self::year((int)$parts[1]);
        $normalized=sprintf('%04d-%02d-%02d %02d:%02d:%02d',(int)$parts[1],(int)$parts[2],(int)$parts[3],(int)$parts[4],(int)$parts[5],(int)($parts[6]??0));
        $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$normalized,new DateTimeZone($timezone));
        if($date===false){throw new InvalidArgumentException('Érvénytelen dátum.');}
        return$date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private static function year(int $year): void
    {
        if($year<self::MIN_YEAR||$year>self::MAX_YEAR){throw new InvalidArgumentException('A dátum éve 1900 és 2100 közé essen.');}
    }
}
