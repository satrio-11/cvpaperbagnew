<?php

namespace App\Support;

use App\Models\Order;

final class SampleAgreementProof
{
    public static function enabled(): bool
    {
        return SamplePaymentProof::enabled();
    }

    public static function filename(Order $order): string
    {
        return 'contoh-kesepakatan-v'.$order->version.'-'.preg_replace('/[^A-Za-z0-9\-]/', '', $order->number).'.png';
    }

    public static function generatePng(Order $order): string
    {
        $scale = 3; // 3x ultra-sharp resolution (2640px wide, ~300 DPI A4 width)
        $w = 880;
        $h = 620;
        $img = imagecreatetruecolor($w * $scale, $h * $scale);
        imagealphablending($img, true);
        imageantialias($img, true);

        $white = imagecolorallocate($img, 255, 255, 255);
        $canvas = imagecolorallocate($img, 245, 244, 239);
        $green = imagecolorallocate($img, 36, 84, 67);
        $ink = imagecolorallocate($img, 35, 58, 49);
        $slate = imagecolorallocate($img, 82, 99, 90);
        $muted = imagecolorallocate($img, 102, 120, 110);
        $line = imagecolorallocate($img, 220, 227, 221);
        $headLine = imagecolorallocate($img, 201, 213, 205);
        $sage = imagecolorallocate($img, 239, 243, 235);
        $noteBg = imagecolorallocate($img, 244, 247, 242);
        $inkSig = imagecolorallocate($img, 36, 84, 67);
        $watermark = imagecolorallocatealpha($img, 148, 42, 48, 109);

        $fontRegular = 'C:/Windows/Fonts/segoeui.ttf';
        $fontBold = 'C:/Windows/Fonts/segoeuib.ttf';
        $hasTtf = is_file($fontRegular) && is_file($fontBold);

        $rect = fn (int $x1, int $y1, int $x2, int $y2, int $c) => imagefilledrectangle($img, $x1 * $scale, $y1 * $scale, $x2 * $scale, $y2 * $scale, $c);
        $box = function (int $x1, int $y1, int $x2, int $y2, int $c) use ($img, $scale): void {
            imagesetthickness($img, $scale);
            imagerectangle($img, $x1 * $scale, $y1 * $scale, $x2 * $scale, $y2 * $scale, $c);
            imagesetthickness($img, 1);
        };
        $hline = function (int $x1, int $y, int $x2, int $c) use ($img, $scale): void {
            imagesetthickness($img, $scale);
            imageline($img, $x1 * $scale, $y * $scale, $x2 * $scale, $y * $scale, $c);
            imagesetthickness($img, 1);
        };
        $draw = function (float $size, int $x, int $y, int $color, string $text, bool $bold = false) use ($img, $hasTtf, $fontRegular, $fontBold, $scale): void {
            if ($hasTtf) {
                imagettftext($img, $size * $scale, 0, $x * $scale, $y * $scale, $color, $bold ? $fontBold : $fontRegular, $text);
            } else {
                imagestring($img, $bold ? 5 : 4, $x * $scale, ($y - 12) * $scale, $text, $color);
            }
        };
        $drawRight = function (float $size, int $rightX, int $y, int $color, string $text, bool $bold = false) use ($img, $hasTtf, $fontRegular, $fontBold, $scale): void {
            if ($hasTtf) {
                $bbox = imagettfbbox($size * $scale, 0, $bold ? $fontBold : $fontRegular, $text);
                $tw = abs($bbox[4] - $bbox[0]);
                imagettftext($img, $size * $scale, 0, ($rightX * $scale) - $tw, $y * $scale, $color, $bold ? $fontBold : $fontRegular, $text);
            } else {
                imagestring($img, $bold ? 5 : 4, ($rightX - strlen($text) * 8) * $scale, ($y - 12) * $scale, $text, $color);
            }
        };

        $rect(0, 0, $w, $h, $canvas);
        $rect(20, 20, $w - 20, $h - 20, $white);
        $box(20, 20, $w - 20, $h - 20, $line);

        $companyName = Settings::get('company_name', 'CV Paperbag Abadi');
        $companyAddress = trim((string) Settings::get('company_address', ''));
        $companyPhone = trim((string) Settings::get('company_phone', ''));
        $textX = 48;
        $logoFile = CompanyLogo::absolutePath();
        if ($logoFile) {
            $logo = @imagecreatefrompng($logoFile);
            if ($logo) {
                $srcW = imagesx($logo);
                $srcH = imagesy($logo);
                $dstH = 58 * $scale;
                $dstW = (int) round($srcW * ($dstH / max(1, $srcH)));
                imagecopyresampled($img, $logo, 48 * $scale, 42 * $scale, 0, 0, $dstW, $dstH, $srcW, $srcH);
                imagedestroy($logo);
                $textX = 48 + (int) round($dstW / $scale) + 14;
            }
        }
        $draw(16, $textX, 66, $green, $companyName, true);
        if ($companyAddress !== '') {
            $draw(9.5, $textX, 84, $slate, mb_strimwidth($companyAddress, 0, 62, '...'), false);
        }
        if ($companyPhone !== '') {
            $draw(9.5, $textX, 99, $slate, $companyPhone, false);
        }

        $drawRight(13, $w - 48, 66, $ink, 'PERSETUJUAN DESAIN CUSTOM', true);
        $drawRight(10, $w - 48, 86, $slate, 'SPD-'.$order->number.'-V'.$order->version, true);
        $drawRight(9, $w - 48, 102, $muted, now()->format('d/m/Y H:i').' WIB', false);

        $rect(48, 118, $w - 48, 120, $green);

        $rect(48, 134, $w - 48, 168, $noteBg);
        $rect(48, 134, 51, 168, $green);
        $draw(10, 62, 155, $green, 'Disetujui pelanggan (simulasi) · '.$order->number.' · Versi '.$order->version, true);

        $spec = $order->specification ?? [];
        $rows = [
            ['Pelanggan', $order->customer_name],
            ['Pesanan', mb_strimwidth($order->title, 0, 56, '...')],
            ['Bahan & gramatur', trim(($spec['material'] ?? '-').' '.(! empty($spec['grammage']) ? $spec['grammage'].' gsm' : ''))],
            ['Ukuran', (string) ($spec['dimensions'] ?? '-')],
            ['Cetakan & tali', trim(($spec['print'] ?? '-').' · '.($spec['handle'] ?? '-'))],
            ['Finishing', (string) ($spec['finishing'] ?? '-')],
            ['Jumlah & harga', Format::qty($order->lines->sum('quantity')).' pcs · '.Format::money((int) ($order->lines->first()?->unit_price ?? 0)).'/pcs'],
            ['Total & DP minimum', Format::money($order->total).' (DP '.Format::money($order->confirmation_amount).')'],
            ['Target selesai', $order->due_date?->format('d/m/Y') ?? 'Belum ditentukan'],
        ];

        $y = 190;
        foreach ($rows as $i => [$label, $value]) {
            if ($i % 2 === 0) {
                $rect(48, $y - 16, $w - 48, $y + 12, $sage);
            }
            $hline(48, $y + 12, $w - 48, $line);
            $draw(9.2, 60, $y + 2, $slate, $label, false);
            $drawRight(9.2, $w - 60, $y + 2, $ink, $value, true);
            $y += 28;
        }

        $sy = 452;
        $halfW = (int) (($w - 96) / 2);
        $sigBlocks = [
            ['Admin Penjualan', auth()->user()?->name ?? 'Admin Penjualan'],
            ['Pelanggan yang menyepakati', $order->customer_name],
        ];
        foreach ($sigBlocks as $idx => [$role, $name]) {
            $bx = 48 + $idx * $halfW;
            $bw = $idx === 1 ? ($w - 48 - $bx) : $halfW;
            $rect($bx, $sy, $bx + $bw, $sy + 26, $sage);
            $box($bx, $sy, $bx + $bw, $sy + 26, $line);
            $box($bx, $sy + 26, $bx + $bw, $sy + 104, $line);
            $draw(9.2, $bx + 14, $sy + 17, $ink, $role, true);
            imagesetthickness($img, 2 * $scale);
            $sx = $bx + (int) ($bw * 0.25);
            $pts = [
                [$sx, $sy + 62], [$sx + 18, $sy + 42], [$sx + 34, $sy + 64],
                [$sx + 56, $sy + 46], [$sx + 78, $sy + 60], [$sx + 102, $sy + 48],
            ];
            for ($i = 0; $i < count($pts) - 1; $i++) {
                imageline($img, $pts[$i][0] * $scale, $pts[$i][1] * $scale, $pts[$i + 1][0] * $scale, $pts[$i + 1][1] * $scale, $inkSig);
            }
            imagesetthickness($img, 1);
            $draw(8, $bx + 14, $sy + 76, $muted, '(tanda tangan fiktif)', false);
            $hline($bx + 14, $sy + 82, $bx + $bw - 14, $headLine);
            $draw(9.2, $bx + 14, $sy + 96, $ink, mb_strimwidth($name, 0, 34, '...'), true);
        }

        if ($hasTtf) {
            imagettftext($img, 38 * $scale, 20, 185 * $scale, 375 * $scale, $watermark, $fontBold, 'CONTOH - SIMULASI');
        }

        $fy = $h - 52;
        $hline(48, $fy, $w - 48, $line);
        $draw(9, 48, $fy + 20, $muted, 'Dokumen simulasi untuk pengujian.', false);
        $drawRight(9, $w - 48, $fy + 20, $muted, $companyName.' · ISCP', false);

        ob_start();
        imagepng($img, null, 4);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return $png;
    }
}
