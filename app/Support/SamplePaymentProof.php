<?php

namespace App\Support;

use App\Models\Order;

final class SamplePaymentProof
{
    public static function enabled(): bool
    {
        return app()->environment('local', 'testing')
            && (bool) (config('app.expo_quick_login') || config('app.demo_mode'));
    }

    public static function filename(Order $order, string $method): string
    {
        $slug = $method === 'cash' ? 'tunai' : 'transfer';

        return 'contoh-bukti-'.$slug.'-'.preg_replace('/[^A-Za-z0-9\-]/', '', $order->number).'.png';
    }

    public static function generatePng(Order $order, int $amount, string $method, ?string $reference = null): string
    {
        $w = 840;
        $h = 560;
        $img = imagecreatetruecolor($w, $h);
        imageantialias($img, true);

        $white = imagecolorallocate($img, 255, 255, 255);
        $bg = imagecolorallocate($img, 248, 250, 252);
        $navy = imagecolorallocate($img, 24, 42, 66);
        $slate = imagecolorallocate($img, 88, 108, 128);
        $muted = imagecolorallocate($img, 130, 145, 160);
        $line = imagecolorallocate($img, 218, 226, 234);
        $soft = imagecolorallocate($img, 239, 244, 250);
        $greenBg = imagecolorallocate($img, 234, 247, 239);
        $greenText = imagecolorallocate($img, 23, 99, 60);
        $warnBg = imagecolorallocate($img, 255, 244, 218);
        $warnText = imagecolorallocate($img, 128, 84, 0);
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
        imagefilledrectangle($img, 28, 28, $w - 29, $h - 29, $white);
        imagerectangle($img, 28, 28, $w - 29, $h - 29, $line);

        // Header bar
        imagefilledrectangle($img, 28, 28, $w - 29, 122, $navy);

        // Logo slot (uses official logo if placed at public/assets/logo-perusahaan.png)
        $logoFile = CompanyLogo::absolutePath();
        if ($logoFile) {
            $logo = @imagecreatefrompng($logoFile);
            if ($logo) {
                imagefilledrectangle($img, 54, 44, 118, 108, $white);
                imagecopyresampled($img, $logo, 56, 46, 0, 0, 60, 60, imagesx($logo), imagesy($logo));
                imagedestroy($logo);
            }
        } else {
            imagefilledrectangle($img, 54, 44, 118, 108, $soft);
            imagerectangle($img, 54, 44, 118, 108, $line);
            $draw(9, 69, 80, $navy, 'LOGO', true);
        }

        $companyName = Settings::get('company_name', 'CV Paperbag Abadi');
        $docTitle = $method === 'cash' ? 'KUITANSI PEMBAYARAN TUNAI' : 'BUKTI TRANSFER BANK';
        $draw(16, 138, 69, $white, $companyName, true);
        $draw(11, 138, 95, $line, $docTitle, false);

        // Simulation pill
        imagefilledrectangle($img, 576, 54, 784, 92, $warnBg);
        $draw(10, 605, 78, $warnText, 'CONTOH - SIMULASI', true);

        // Status banner
        imagefilledrectangle($img, 54, 146, $w - 55, 198, $greenBg);
        $draw(11, 74, 177, $greenText, $method === 'cash' ? 'Penerimaan tunai (simulasi)' : 'Transfer berhasil (simulasi)', true);
        $drawRight(16, $w - 74, 179, $greenText, Format::money($amount), true);

        // Receipt details table
        $ref = $reference ?: (($method === 'cash' ? 'SIM-KAS-' : 'SIM-TRF-').$order->number.'-'.now()->format('His'));
        $rows = [
            ['Nomor pesanan', $order->number],
            ['Nama pelanggan', $order->customer_name],
            ['Metode pembayaran', $method === 'cash' ? 'Tunai' : 'Transfer bank'],
            ['Tanggal pembayaran', now()->format('d/m/Y H:i').' WIB'],
            ['Nominal dibayar', Format::money($amount)],
            ['Nomor referensi (simulasi)', $ref],
        ];

        $y = 236;
        foreach ($rows as $i => [$label, $value]) {
            if ($i > 0) {
                imageline($img, 54, $y - 24, $w - 55, $y - 24, $line);
            }
            $draw(11, 58, $y, $slate, $label, false);
            $drawRight(11, $w - 58, $y, $navy, $value, true);
            $y += 44;
        }

        // Diagonal watermark
        if ($hasTtf) {
            imagettftext($img, 42, 24, 130, 440, $watermark, $fontBold, 'CONTOH - SIMULASI');
        } else {
            imagestring($img, 5, 310, 310, 'CONTOH - SIMULASI', $watermark);
        }

        // Footer
        imageline($img, 28, 488, $w - 29, 488, $line);
        $draw(9, 54, 513, $muted, 'Dokumen ini adalah contoh sintetis untuk pengujian dan demonstrasi Expo · Bukan bukti transaksi asli.', false);

        ob_start();
        imagepng($img, null, 6);
        $binary = (string) ob_get_clean();
        imagedestroy($img);

        return $binary;
    }
}
