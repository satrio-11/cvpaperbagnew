<?php

namespace App\Support;

final class DesignReferenceSamples
{
    public const ITEMS = [
        'logo-kedai-kopi' => [
            'label' => 'Contoh logo kedai kopi',
            'description' => 'Logo fiktif untuk sablon atau cetak 1–2 warna.',
            'file' => 'assets/samples/design-references/logo-kedai-kopi.png',
            'filename' => 'contoh-logo-kedai-kopi.png',
            'mime' => 'image/png',
        ],
        'desain-paperbag-logo' => [
            'label' => 'Contoh desain paperbag dengan logo',
            'description' => 'Tata letak logo dan ukuran pada paperbag kraft.',
            'file' => 'assets/samples/design-references/desain-paperbag-logo.png',
            'filename' => 'contoh-desain-paperbag-logo.png',
            'mime' => 'image/png',
        ],
        'desain-kemasan-makanan' => [
            'label' => 'Contoh desain kemasan makanan',
            'description' => 'Referensi visual kotak makanan & garis lipat.',
            'file' => 'assets/samples/design-references/desain-kemasan-makanan.png',
            'filename' => 'contoh-desain-kemasan-makanan.png',
            'mime' => 'image/png',
        ],
        'motif-kemasan' => [
            'label' => 'Contoh motif kemasan',
            'description' => 'Pola geometris berulang dan palet warna acuan.',
            'file' => 'assets/samples/design-references/motif-kemasan.png',
            'filename' => 'contoh-motif-kemasan.png',
            'mime' => 'image/png',
        ],
    ];

    public static function enabled(): bool
    {
        return app()->environment('local', 'testing')
            && (bool) (config('app.expo_quick_login') || config('app.demo_mode'));
    }

    public static function all(): array
    {
        return self::ITEMS;
    }

    public static function keys(): array
    {
        return array_keys(self::ITEMS);
    }

    public static function find(string $key): ?array
    {
        return self::ITEMS[$key] ?? null;
    }

    public static function diskPath(string $key): ?string
    {
        $item = self::find($key);
        if (! $item) {
            return null;
        }
        $path = public_path($item['file']);

        return is_file($path) ? $path : null;
    }
}
