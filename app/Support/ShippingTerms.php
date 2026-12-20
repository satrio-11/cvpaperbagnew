<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class ShippingTerms
{
    public const SETTING = 'kebijakan_pengiriman';

    public const METHODS = ['pickup' => 'Diambil sendiri', 'delivery' => 'Diantar perusahaan', 'expedition' => 'Jasa ekspedisi'];

    public const DEFAULTS = [
        'antar_aktif' => true,
        'ekspedisi_aktif' => true,
        'minimum_antar' => 0,
        'gratis_ongkir' => false,
        'minimum_belanja_gratis' => 0,
        'boleh_bayar_langsung' => true,
    ];

    public static function policy(): array
    {
        $stored = json_decode(Settings::get(self::SETTING, '{}'), true);

        return array_replace(self::DEFAULTS, is_array($stored) ? $stored : []);
    }

    public static function forOrder(array $data, int $subtotal, string $address): array
    {
        $policy = self::policy();
        $method = $data['delivery_method'];
        $fee = (int) ($data['ongkos_kirim'] ?? 0);
        if (! isset(self::METHODS[$method])) {
            throw ValidationException::withMessages(['delivery_method' => 'Pilih metode penyerahan yang tersedia.']);
        }
        if ($fee < 0) {
            throw ValidationException::withMessages(['ongkos_kirim' => 'Ongkos kirim minimal Rp0.']);
        }
        if ($method === 'pickup') {
            $payment = 'ambil_sendiri';
            $fee = 0;
        } else {
            if (! $policy[$method === 'delivery' ? 'antar_aktif' : 'ekspedisi_aktif']) {
                throw ValidationException::withMessages(['delivery_method' => 'Layanan pengiriman ini sedang nonaktif.']);
            }
            if (trim($address) === '') {
                throw ValidationException::withMessages(['address' => 'Isi alamat tujuan pengiriman.']);
            }
            $direct = $method === 'expedition' && ! empty($data['bayar_ekspedisi_langsung']);
            if ($direct && ! $policy['boleh_bayar_langsung']) {
                throw ValidationException::withMessages(['bayar_ekspedisi_langsung' => 'Ongkir ekspedisi harus dibayar melalui perusahaan.']);
            }
            $free = $policy['gratis_ongkir'] && $subtotal >= $policy['minimum_belanja_gratis'];
            $payment = $direct ? 'langsung_ekspedisi' : ($free ? 'gratis' : 'bersama_pelunasan');
            if ($direct || $free) {
                $fee = 0;
            } elseif ($method === 'delivery' && $fee < $policy['minimum_antar']) {
                throw ValidationException::withMessages(['ongkos_kirim' => 'Ongkos antar perusahaan minimal '.Format::money($policy['minimum_antar']).'.']);
            }
        }

        return ['delivery_method' => $method, 'address' => $address, 'ongkos_kirim' => $fee,
            'ketentuan_pengiriman' => ['pembayaran' => $payment, 'kebijakan' => $policy]];
    }
}
