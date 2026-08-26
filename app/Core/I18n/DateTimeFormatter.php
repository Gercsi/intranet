<?php

declare(strict_types=1);

namespace Intranet\Core\I18n;

use DateTimeImmutable;
use DateTimeZone;

final class DateTimeFormatter
{
    private readonly DateTimeZone $displayTimezone;
    private readonly DateTimeZone $storageTimezone;

    public function __construct(string $displayTimezone = 'Europe/Budapest')
    {
        $this->displayTimezone = new DateTimeZone($displayTimezone);
        $this->storageTimezone = new DateTimeZone('UTC');
    }

    public function dateTime(?string $value): string
    {
        return $this->format($value, 'Y-m-d H:i:s');
    }

    public function date(?string $value): string
    {
        return $this->format($value, 'Y-m-d');
    }

    public function time(?string $value): string
    {
        return $this->format($value, 'H:i');
    }

    public function input(?string $value): string
    {
        return $this->format($value, 'Y-m-d\TH:i');
    }

    private function format(?string $value, string $format): string
    {
        if ($value === null || trim($value) === '') {
            return '';
        }

        return (new DateTimeImmutable($value, $this->storageTimezone))
            ->setTimezone($this->displayTimezone)
            ->format($format);
    }
}
