<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use IntlDateFormatter;

class PersianDate
{
    public static function display(DateTimeInterface|string|null $value): ?string
    {
        if (! $value) {
            return null;
        }
        static $formatter;
        $formatter ??= new IntlDateFormatter('fa_IR@calendar=persian', IntlDateFormatter::NONE,
            IntlDateFormatter::NONE, 'Asia/Tehran', IntlDateFormatter::TRADITIONAL, 'yyyy/MM/dd HH:mm:ss');

        return $formatter->format(CarbonImmutable::parse($value, 'UTC'));
    }
}
