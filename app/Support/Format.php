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

    public static function dateShort(?\Carbon\CarbonInterface $date, bool $withYear = false): string
    {
        if (! $date) {
            return '-';
        }

        return $date->copy()->locale('id')->translatedFormat($withYear ? 'j M Y' : 'j M');
    }

    public static function dateRange(?\Carbon\CarbonInterface $start, ?\Carbon\CarbonInterface $end, bool $withYear = false): string
    {
        if (! $start && ! $end) {
            return '-';
        }
        $start = $start ?? $end;
        $end = $end ?? $start;
        if ($start->isSameDay($end)) {
            return self::dateShort($start, $withYear);
        }
        if ($start->year === $end->year && $start->month === $end->month) {
            $month = $end->copy()->locale('id')->translatedFormat('M');
            $year = $withYear ? ' '.$end->year : '';

            return $start->day.'–'.$end->day.' '.$month.$year;
        }
        if ($start->year === $end->year) {
            $year = $withYear ? ' '.$end->year : '';

            return self::dateShort($start).' – '.self::dateShort($end).$year;
        }

        return self::dateShort($start, $withYear).' – '.self::dateShort($end, $withYear);
    }
}
