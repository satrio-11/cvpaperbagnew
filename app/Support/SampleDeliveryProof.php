<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Shipment;

final class SampleDeliveryProof
{
    public static function enabled(): bool
    {
        return app()->environment('local', 'testing')
            && (bool) (config('app.expo_quick_login') || config('app.demo_mode'));
    }

    public static function filename(string $kind, string $docNumber): string
    {
        $clean = preg_replace('/[^A-Za-z0-9\-]/', '', $docNumber);

        return match ($kind) {
            'pickup' => 'contoh-pengambilan-'.$clean.'.png',
            'courier' => 'contoh-serah-kurir-'.$clean.'.png',
            default => 'contoh-penerimaan-'.$clean.'.png',
        };
    }

    public static function forOrderDispatch(Order $order, string $recipient, ?string $courier, array $lines, string $officerName): string
    {
        $isDelivery = $order->delivery_method === 'delivery';
        $title = $isDelivery ? 'SURAT JALAN · SERAH KE KURIR' : 'SURAT JALAN · PENGAMBILAN PELANGGAN';
        $docNumber = 'SJ-CONTOH-'.$order->number;
        $sigBlocks = $isDelivery
            ? [
                ['Petugas Gudang', $officerName, 'signed'],
                ['Kurir perusahaan', $courier ?: 'Kurir Simulasi', 'signed'],
                ['Pelanggan / penerima', $recipient ?: $order->customer_name, 'blank'],
            ]
            : [
                ['Petugas Gudang', $officerName, 'signed'],
                ['Pelanggan / perwakilan', $recipient ?: $order->customer_name, 'signed'],
            ];

        return self::render($title, $docNumber, $order, $recipient ?: $order->customer_name, $courier, $lines, $sigBlocks);
    }

    public static function forShipmentReceipt(Shipment $shipment, string $actualReceiver): string
    {
        $order = $shipment->order;
        $lines = $shipment->lines->map(fn ($sl) => [
            'name' => $sl->orderLine->name,
            'qty' => (int) $sl->quantity,
        ])->all();
        $sigBlocks = $order->delivery_method === 'delivery'
            ? [
                ['Petugas Gudang', $shipment->creator?->name ?? 'Petugas Gudang', 'signed'],
                ['Kurir perusahaan', $shipment->nama_kurir ?: 'Kurir Simulasi', 'signed'],
                ['Pelanggan / penerima', $actualReceiver ?: $shipment->recipient, 'signed'],
            ]
            : [
                ['Petugas Gudang', $shipment->creator?->name ?? 'Petugas Gudang', 'signed'],
                ['Pelanggan / perwakilan', $actualReceiver ?: $shipment->recipient, 'signed'],
            ];

        return self::render('SURAT JALAN · BUKTI PENERIMAAN', $shipment->number, $order, $actualReceiver ?: $shipment->recipient, $shipment->nama_kurir, $lines, $sigBlocks);
    }

    /**
     * @param  array<int, array{name: string, qty: int}>  $lines
     * @param  array<int, array{0: string, 1: string, 2: string}>  $sigBlocks
     */
    private static function render(string $title, string $docNumber, Order $order, string $recipient, ?string $courier, array $lines, array $sigBlocks): string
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
        $line = imagecolorallocate($img, 214, 223, 232);
        $soft = imagecolorallocate($img, 241, 245, 249);
        $warnBg = imagecolorallocate($img, 255, 244, 218);
        $warnText = imagecolorallocate($img, 128, 84, 0);
        $inkSig = imagecolorallocate($img, 28, 56, 94);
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

        imagefilledrectangle($img, 0, 0, $w, $h, $bg);
        imagefilledrectangle($img, 24, 24, $w - 25, $h - 25, $white);
        imagerectangle($img, 24, 24, $w - 25, $h - 25, $line);

        // Header
        imagefilledrectangle($img, 24, 24, $w - 25, 118, $navy);
        $logoFile = CompanyLogo::absolutePath();
        if ($logoFile) {
            $logo = @imagecreatefrompng($logoFile);
            if ($logo) {
                imagefilledrectangle($img, 48, 40, 112, 104, $white);
                imagecopyresampled($img, $logo, 50, 42, 0, 0, 60, 60, imagesx($logo), imagesy($logo));
                imagedestroy($logo);
            }
        }
        $draw(16, 130, 64, $white, Settings::get('company_name', 'CV Paperbag Abadi'), true);
        $draw(11, 130, 90, $line, $title, false);

        imagefilledrectangle($img, 622, 50, 832, 88, $warnBg);
        $draw(10, 654, 74, $warnText, 'CONTOH - SIMULASI', true);

        // Meta grid
        $y = 152;
        $draw(10, 48, $y, $slate, 'No. Surat Jalan', false);
        $draw(11, 48, $y + 20, $navy, $docNumber, true);
        $draw(10, 320, $y, $slate, 'No. Pesanan', false);
        $draw(11, 320, $y + 20, $navy, $order->number, true);
        $draw(10, 580, $y, $slate, 'Tanggal', false);
        $draw(11, 580, $y + 20, $navy, now()->format('d/m/Y H:i').' WIB', true);

        $y = 212;
        $draw(10, 48, $y, $slate, 'Pelanggan / Penerima', false);
        $draw(11, 48, $y + 20, $navy, $order->customer_name.' ('.$recipient.')', true);
        $draw(10, 580, $y, $slate, 'Metode', false);
        $draw(11, 580, $y + 20, $navy, $order->delivery_label.($courier ? ' · '.$courier : ''), true);

        if ($order->delivery_method === 'delivery' && $order->address) {
            $draw(10, 48, 256, $slate, 'Alamat: '.mb_substr($order->address, 0, 85), false);
        }

        // Products table (no prices!)
        $ty = 282;
        imagefilledrectangle($img, 48, $ty, $w - 49, $ty + 32, $soft);
        imagerectangle($img, 48, $ty, $w - 49, $ty + 32, $line);
        $draw(10, 62, $ty + 21, $navy, 'PRODUK', true);
        $draw(10, 660, $ty + 21, $navy, 'JUMLAH', true);
        $draw(10, 760, $ty + 21, $navy, 'SATUAN', true);
        $ry = $ty + 32;
        foreach (array_slice($lines, 0, 4) as $item) {
            imagefilledrectangle($img, 48, $ry, $w - 49, $ry + 34, $white);
            imagerectangle($img, 48, $ry, $w - 49, $ry + 34, $line);
            $draw(10, 62, $ry + 22, $navy, mb_substr($item['name'], 0, 64), false);
            $draw(10, 668, $ry + 22, $navy, (string) $item['qty'], true);
            $draw(10, 764, $ry + 22, $slate, 'pcs', false);
            $ry += 34;
        }

        // Signature boxes
        $sy = 430;
        $count = count($sigBlocks);
        $gap = 18;
        $boxW = (int) (($w - 96 - $gap * ($count - 1)) / $count);
        foreach ($sigBlocks as $idx => [$role, $name, $status]) {
            $bx = 48 + $idx * ($boxW + $gap);
            imagefilledrectangle($img, $bx, $sy, $bx + $boxW, $sy + 114, $soft);
            imagerectangle($img, $bx, $sy, $bx + $boxW, $sy + 114, $line);
            $draw(9, $bx + 12, $sy + 20, $navy, $role, true);
            if ($status === 'signed') {
                // Draw simple synthetic cursive squiggle (fictional signature)
                imagesetthickness($img, 2);
                $pts = [
                    [$bx + 26, $sy + 68], [$bx + 46, $sy + 44], [$bx + 62, $sy + 72],
                    [$bx + 86, $sy + 48], [$bx + 108, $sy + 64], [$bx + 138, $sy + 52],
                ];
                for ($i = 0; $i < count($pts) - 1; $i++) {
                    imageline($img, $pts[$i][0], $pts[$i][1], $pts[$i + 1][0], $pts[$i + 1][1], $inkSig);
                }
                imagesetthickness($img, 1);
                $draw(8, $bx + 12, $sy + 86, $muted, '(tanda tangan fiktif)', false);
            } else {
                $draw(8, $bx + 12, $sy + 66, $muted, '(belum ditandatangani)', false);
            }
            $draw(9, $bx + 12, $sy + 104, $navy, mb_substr($name, 0, 28), true);
        }

        // Diagonal watermark
        if ($hasTtf) {
            imagettftext($img, 42, 22, 165, 450, $watermark, $fontBold, 'CONTOH - SIMULASI');
        }

        imageline($img, 24, 566, $w - 25, 566, $line);
        $draw(9, 48, 586, $muted, 'Dokumen sintetis untuk pengujian dan demonstrasi Expo · Bukan surat jalan resmi bertanda tangan asli.', false);

        ob_start();
        imagepng($img, null, 6);
        $binary = (string) ob_get_clean();
        imagedestroy($img);

        return $binary;
    }
}
