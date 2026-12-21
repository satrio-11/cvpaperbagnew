<?php

namespace App\Support;

class Format
{
    public static function money($value): string
    {
        return 'Rp'.number_format((float) $value, 0, ',', '.');
    }

    public static function qty($value, int $precision = 3): string
    {
        $formatted = number_format((float) $value, $precision, ',', '.');

        return $precision > 0 ? rtrim(rtrim($formatted, '0'), ',') : $formatted;
    }

    public static function short($value): string
    {
        if ($value >= 1000000) {
            return 'Rp'.str_replace('.', ',', round($value / 1000000, 1)).' jt';
        }

        return self::money($value);
    }
}
