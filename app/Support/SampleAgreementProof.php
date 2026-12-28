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
        $w = 880;
        $h = 620;
        $img = imagecreatetruecolor($w, $h);
        imageantialias($img, true);

        $white = imagecolorallocate($img, 255, 255, 255);
        $bg = imagecolorallocate($img, 248, 250, 252);
        $navy = imagecolorallocate($img, 24, 42, 66);
        $slate = imagecolorallocate($img, 88, 108, 128);
        $muted = imagecolorallocate($img, 130, 145, 160);
        $line = imagecolorallocate($img, 218, 226, 234);
        $soft = imagecolorallocate($img, 241, 245, 249);
        $warnBg = imagecolorallocate($img, 255, 244, 218);
        $warnText = imagecolorallocate($img, 128, 84, 0);
        $greenBg = imagecolorallocate($img, 234, 247, 239);
        $greenText = imagecolorallocate($img, 23, 99, 60);
        $watermark = imagecolorallocatealpha($img, 165, 29, 45, 106);

        $fontRegular = 'C:/Windows/Fonts/segoeui.ttf';
        $fontBold = 'C:/Windows/Fonts/segoeuib.ttf';
        $hasTtf = is_file($fontRegular) && is_file($fontBold);

        $draw = function (int $size, int $x, int $y, int $color, string $text, bool $bold = false) use ($img, $hasTtf, $fontRegular, $fontBold): void {
            if ($hasTtf) {
                imagettftext($img, $size, 0, $x, $y, $color, $bold ? $fontBold : $fontRegular, $text);
            } else {
                imagestring($img, $bold ? 5 : 4, $x, $y - 12, $text, $color);
            }
        };

        $drawRight = function (int $size, int $rightX, int $y, int $color, string $text, bool $bold = false) use ($img, $hasTtf, $fontRegular, $fontBold): void {
            if ($hasTtf) {
                $box = imagettfbbox($size, 0, $bold ? $fontBold : $fontRegular, $text);
                $tw = abs($box[4] - $box[0]);
                imagettftext($img, $size, 0, $rightX - $tw, $y, $color, $bold ? $fontBold : $fontRegular, $text);
            } else {
                imagestring($img, $bold ? 5 : 4, $rightX - strlen($text) * 8, $y - 12, $text, $color);
            }
        };

        imagefilledrectangle($img, 0, 0, $w, $h, $bg);
        imagefilledrectangle($img, 26, 26, $w - 27, $h - 27, $white);
        imagerectangle($img, 26, 26, $w - 27, $h - 27, $line);

        // Header bar
        imagefilledrectangle($img, 26, 26, $w - 27, 118, $navy);
        $logoFile = CompanyLogo::absolutePath();
        if ($logoFile) {
            $logo = @imagecreatefrompng($logoFile);
            if ($logo) {
                imagefilledrectangle($img, 52, 42, 116, 106, $white);
                imagecopyresampled($img, $logo, 54, 44, 0, 0, 60, 60, imagesx($logo), imagesy($logo));
                imagedestroy($logo);
            }
        }
        $companyName = Settings::get('company_name', 'CV Paperbag Abadi');
        $draw(16, 134, 67, $white, $companyName, true);
        $draw(11, 134, 92, $line, 'LEMBAR PERSETUJUAN DESAIN & SPESIFIKASI CUSTOM', false);

        imagefilledrectangle($img, 616, 52, 824, 90, $warnBg);
        $draw(10, 645, 76, $warnText, 'CONTOH - SIMULASI', true);

        // Approved status strip
        imagefilledrectangle($img, 52, 140, $w - 53, 184, $greenBg);
        $draw(10, 70, 167, $greenText, 'Disetujui pelanggan (simulasi) · '.$order->number.' · Versi '.$order->version, true);
        $drawRight(10, $w - 70, 167, $greenText, now()->format('d/m/Y H:i').' WIB', true);

        // Spec rows
        $spec = $order->specification ?? [];
        $rows = [
            ['Pelanggan', $order->customer_name],
            ['Pesanan', mb_strimwidth($order->title, 0, 52, '...')],
            ['Bahan & gramatur', trim(($spec['material'] ?? '-').' '.(! empty($spec['grammage']) ? $spec['grammage'].' gsm' : ''))],
            ['Ukuran', (string) ($spec['dimensions'] ?? '-')],
            ['Cetakan & tali', trim(($spec['print'] ?? '-').' · '.($spec['handle'] ?? '-'))],
            ['Finishing', (string) ($spec['finishing'] ?? '-')],
            ['Jumlah & harga', Format::qty($order->lines->sum('quantity')).' pcs · '.Format::money((int) ($order->lines->first()?->unit_price ?? 0)).'/pcs'],
            ['Total & DP minimum', Format::money($order->total).' (DP '.Format::money($order->confirmation_amount).')'],
            ['Target selesai', $order->due_date?->format('d/m/Y') ?? 'Belum ditentukan'],
        ];

        $y = 216;
        foreach ($rows as $i => [$label, $value]) {
            if ($i > 0) {
                imageline($img, 52, $y - 20, $w - 53, $y - 20, $line);
            }
            $draw(10, 56, $y, $slate, $label, false);
            $drawRight(10, $w - 56, $y, $navy, $value, true);
            $y += 33;
        }

        // Fictional signature boxes
        $sigTop = 508;
        imagefilledrectangle($img, 52, $sigTop, 426, 580, $soft);
        imagerectangle($img, 52, $sigTop, 426, 580, $line);
        $draw(9, 68, $sigTop + 20, $slate, 'Admin Penjualan (Simulasi)', true);
        $draw(9, 68, $sigTop + 60, $navy, 'Nadia Putri — ttd simulasi', false);

        imagefilledrectangle($img, 452, $sigTop, $w - 53, 580, $soft);
        imagerectangle($img, 452, $sigTop, $w - 53, 580, $line);
        $draw(9, 468, $sigTop + 20, $slate, 'Pelanggan yang Menyetujui (Simulasi)', true);
        $draw(9, 468, $sigTop + 60, $navy, mb_strimwidth($order->customer_name, 0, 28, '...').' — ttd simulasi', false);

        // Diagonal watermark
        if ($hasTtf) {
            imagettftext($img, 36, 20, 170, 395, $watermark, $fontBold, 'CONTOH - SIMULASI');
        }

        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return $png;
    }
}
