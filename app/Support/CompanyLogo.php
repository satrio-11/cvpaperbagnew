<?php

namespace App\Support;

final class CompanyLogo
{
    public const PATH = 'assets/logo-perusahaan.png';

    public static function absolutePath(): ?string
    {
        $png = public_path(self::PATH);
        if (is_file($png)) {
            return $png;
        }

        return null;
    }

    public static function dataUri(): string
    {
        $png = self::absolutePath();
        if ($png) {
            return 'data:image/png;base64,'.base64_encode((string) file_get_contents($png));
        }

        $svg = public_path('favicon.svg');

        return 'data:image/svg+xml;base64,'.base64_encode((string) file_get_contents($svg));
    }
}
