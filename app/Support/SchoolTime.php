<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

final class SchoolTime
{
    public const ZONE = 'Asia/Jakarta';

    public static function input(string $dateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($dateTime, self::ZONE)->utc();
    }

    public static function display(?DateTimeInterface $value): string
    {
        return $value ? CarbonImmutable::instance($value)->timezone(self::ZONE)->format('d/m/Y H:i').' WIB' : '—';
    }
}
