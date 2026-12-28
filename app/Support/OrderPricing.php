<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class OrderPricing
{
    // Rupiah must remain exact in the browser and on the server.
    public const MAX_TOTAL = 9_007_199_254_740_991;

    public static function tariff(): int
    {
        return (int) Settings::get('custom_price', 4000);
    }

    public static function minimum(int $tariff): int
    {
        $percent = 100 - (int) Settings::get('discount_percent', 5);

        return max(1, self::percentageRoundedUp($tariff, $percent));
    }

    public static function percentageRoundedUp(int $amount, int $percent): int
    {
        return intdiv($amount, 100) * $percent + intdiv(($amount % 100) * $percent + 99, 100);
    }

    public static function validatePrice(mixed $price, int $tariff): int
    {
        $minimum = self::minimum($tariff);
        $amount = is_int($price) || (is_string($price) && ctype_digit($price))
            ? filter_var($price, FILTER_VALIDATE_INT) : false;
        if ($amount === false || $amount < $minimum) {
            throw ValidationException::withMessages(['unit_price' => 'Harga satuan minimal '.Format::money($minimum).' per pcs sesuai batas diskon.']);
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
}
