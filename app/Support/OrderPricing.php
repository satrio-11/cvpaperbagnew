<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class OrderPricing
{
    // Keep rupiah exact in both PHP and the browser's order preview.
    private const MAX_TOTAL = 9_007_199_254_740_991;

    public static function validateCustomPrice(mixed $price, int $tariff): int
    {
        $minimum = max(1, self::percentageRoundedUp($tariff, 100 - (int) Settings::get('discount_percent', 5)));
        $valid = is_int($price) || (is_string($price) && ctype_digit($price));
        $amount = $valid ? filter_var($price, FILTER_VALIDATE_INT) : false;
        if ($amount === false || $amount < $minimum) {
            throw ValidationException::withMessages(['unit_price' => 'Isi harga satuan dalam rupiah bulat, minimal '.Format::money($minimum).'.']);
        }

        return $amount;
    }

    public static function total(int $price, int $quantity, int $shipping = 0): int
    {
        if ($quantity < 1 || $shipping < 0 || $shipping > self::MAX_TOTAL
            || $price < 1 || $price > intdiv(self::MAX_TOTAL - $shipping, $quantity)) {
            throw ValidationException::withMessages(['unit_price' => 'Harga, jumlah, dan ongkos kirim melebihi rentang perhitungan rupiah.']);
        }

        return $price * $quantity + $shipping;
    }

    public static function percentageRoundedUp(int $amount, int $percent): int
    {
        return intdiv($amount, 100) * $percent + intdiv(($amount % 100) * $percent + 99, 100);
    }
}
