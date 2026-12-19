<?php

namespace App\Support;

class Format
{
    public static function money($value): string
    {
        return 'Rp'.number_format((float) $value, 0, ',', '.');
    }

    public static function qty($value): string
    {
        return rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
    }

    public static function short($value): string
    {
        if ($value >= 1000000) {
            return 'Rp'.str_replace('.', ',', round($value / 1000000, 1)).' jt';
        }

        return self::money($value);
    }
}
