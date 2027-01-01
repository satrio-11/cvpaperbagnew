<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderLine;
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

    private static function salesIssuerName(Order $order): string
    {
        $order->loadMissing('creator');

        return $order->pickupAuthorization()?->data['issuer_name']
            ?? $order->creator?->name
            ?? 'Admin Penjualan';
    }

    public static function forOrderDispatch(Order $order, string $recipient, ?string $courier, array $lines, string $officerName): string
    {
        $isDelivery = $order->delivery_method === 'delivery';
        $title = $isDelivery ? 'SURAT JALAN' : 'BUKTI PENGAMBILAN';
        $subtitle = $isDelivery ? 'Serah ke kurir perusahaan' : 'Pengambilan pelanggan';
        $docNumber = 'SJ-CONTOH-'.$order->number;
        $courierName = trim((string) $courier);
        $sigBlocks = $isDelivery
            ? [
                ['Petugas Gudang', $officerName, 'signed'],
                ['Kurir perusahaan', $courierName !== '' ? $courierName : 'Belum diisi', $courierName !== '' ? 'signed' : 'blank'],
                ['Pelanggan / penerima', $recipient ?: $order->customer_name, 'blank'],
            ]
            : [
                ['Admin Penjualan', self::salesIssuerName($order), 'signed'],
                ['Petugas Gudang', $officerName, 'signed'],
                ['Pelanggan / perwakilan', $recipient ?: $order->customer_name, 'signed'],
            ];

        return self::render($title, $subtitle, $docNumber, $order, $recipient ?: $order->customer_name, $courierName !== '' ? $courierName : null, $lines, $sigBlocks);
    }

    /**
     * Structured label => value pairs for neat stacked display (never splits mid-measurement).
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public static function lineSpecPairs(Order $order, ?OrderLine $line): array
    {
        $item = $line?->item;
        $spec = $order->type === 'custom' && is_array($order->specification) ? $order->specification : [];

        $material = trim((string) ($spec['material'] ?? $item?->material ?? ''));
        $grammage = trim((string) ($spec['grammage'] ?? $item?->grammage ?? ''));
        if ($grammage !== '' && ! str_contains(mb_strtolower($grammage), 'gsm')) {
            $grammage .= ' gsm';
        }
        $dimensions = trim((string) ($spec['dimensions'] ?? $item?->dimensions ?? ''));
        $print = trim((string) ($spec['print'] ?? ''));
        $color = trim((string) ($item?->color ?? ''));
        $handle = trim((string) ($spec['handle'] ?? $item?->handle ?? ''));
        $finishing = trim((string) ($spec['finishing'] ?? $item?->finishing ?? ''));
        $category = trim((string) ($item?->catalog_group ?? ''));

        $pairs = [];
        if ($item?->code) {
            $pairs[] = ['Kode', trim((string) $item->code)];
        }
        $pairs[] = ['Jenis', $order->type === 'custom' ? 'Custom' : 'Ready Stock'];
        if ($category !== '' && $order->type !== 'custom') {
            $pairs[] = ['Kategori', $category];
        }
        if ($material !== '' || $grammage !== '') {
            $pairs[] = ['Bahan', trim($material.($grammage !== '' ? ' '.$grammage : ''))];
        }
        if ($dimensions !== '') {
            $pairs[] = ['Ukuran', $dimensions];
        }
        if ($print !== '') {
            $pairs[] = ['Cetakan', $print];
        }
        if ($color !== '') {
            $pairs[] = ['Warna', $color];
        }
        if ($handle !== '') {
            $pairs[] = ['Jenis tali', $handle];
        }
        if ($finishing !== '') {
            $pairs[] = ['Finishing', $finishing];
        }

        return $pairs;
    }

    public static function formatLineDetail(Order $order, ?OrderLine $line): string
    {
        return implode(' · ', array_map(fn ($pair) => $pair[0].': '.$pair[1], self::lineSpecPairs($order, $line)));
    }

    public static function forShipmentReceipt(Shipment $shipment, string $actualReceiver): string
    {
        $order = $shipment->order;
        $shipment->loadMissing('lines.orderLine.item');
        $lines = $shipment->lines->map(fn ($sl) => [
            'name' => $sl->orderLine->name,
            'specs' => self::lineSpecPairs($order, $sl->orderLine),
            'qty' => (int) $sl->quantity,
            'unit' => $sl->orderLine->item?->unit ?: 'pcs',
        ])->all();
        $courierName = trim((string) ($shipment->nama_kurir ?? ''));
        $isDelivery = $order->delivery_method === 'delivery';
        $sigBlocks = $isDelivery
            ? [
                ['Petugas Gudang', $shipment->creator?->name ?? 'Petugas Gudang', 'signed'],
                ['Kurir perusahaan', $courierName !== '' ? $courierName : 'Kurir', 'signed'],
                ['Pelanggan / penerima', $actualReceiver ?: $shipment->recipient, 'signed'],
            ]
            : [
                ['Admin Penjualan', self::salesIssuerName($order), 'signed'],
                ['Petugas Gudang', $shipment->creator?->name ?? 'Petugas Gudang', 'signed'],
                ['Pelanggan / perwakilan', $actualReceiver ?: $shipment->recipient, 'signed'],
            ];

        return self::render(
            $isDelivery ? 'SURAT JALAN' : 'BUKTI PENERIMAAN',
            $isDelivery ? 'Bukti penerimaan bertanda tangan' : 'Pengambilan pelanggan',
            $shipment->number,
            $order,
            $actualReceiver ?: $shipment->recipient,
            $courierName !== '' ? $courierName : null,
            $lines,
            $sigBlocks
        );
    }

    /**
     * Parse either explicit specs[] array or fallback detail string into label => value pairs.
     *
     * @param  array<string, mixed>  $item
     * @return array<int, array{0: string, 1: string}>
     */
    private static function extractSpecs(array $item): array
    {
        if (! empty($item['specs']) && is_array($item['specs'])) {
            return array_values($item['specs']);
        }
        $detail = trim((string) ($item['detail'] ?? ''));
        if ($detail === '') {
            return [];
        }
        $pairs = [];
        foreach (explode(' · ', $detail) as $segment) {
            if (str_contains($segment, ': ')) {
                [$k, $v] = explode(': ', $segment, 2);
                $pairs[] = [trim($k), trim($v)];
            } else {
                $pairs[] = ['Info', trim($segment)];
            }
        }

        return $pairs;
    }

    /**
     * Draw a smooth anti-aliased cursive ink signature using cubic Bézier curves.
     */
    private static function drawSmoothSignature($img, int $cx, int $cy, int $color, int $scale, int $seed = 0): void
    {
        $curves = $seed % 2 === 0
            ? [
                [[0, 12], [6, -24], [18, -22], [16, 4]],
                [[16, 4], [14, 18], [26, 20], [34, -4]],
                [[34, -4], [40, -18], [46, 12], [58, 6]],
                [[58, 6], [70, -2], [86, -4], [108, -2]],
            ]
            : [
                [[0, 6], [10, -26], [20, 22], [28, -2]],
                [[28, -2], [36, -18], [46, 16], [56, 2]],
                [[56, 2], [66, -10], [82, 4], [106, -4]],
            ];

        $prevX = null;
        $prevY = null;
        $radius = max(1, (int) round(1.15 * $scale));
        foreach ($curves as [$p0, $p1, $p2, $p3]) {
            $steps = 90;
            for ($i = 0; $i <= $steps; $i++) {
                $t = $i / $steps;
                $mt = 1 - $t;
                $x = ($mt ** 3) * $p0[0] + 3 * ($mt ** 2) * $t * $p1[0] + 3 * $mt * ($t ** 2) * $p2[0] + ($t ** 3) * $p3[0];
                $y = ($mt ** 3) * $p0[1] + 3 * ($mt ** 2) * $t * $p1[1] + 3 * $mt * ($t ** 2) * $p2[1] + ($t ** 3) * $p3[1];
                $px = (int) round(($cx + $x) * $scale);
                $py = (int) round(($cy + $y) * $scale);
                imagefilledellipse($img, $px, $py, $radius * 2, $radius * 2, $color);
            }
        }
        imagesetthickness($img, 1);
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @param  array<int, array{0: string, 1: string, 2: string}>  $sigBlocks
     */
    private static function render(string $title, string $subtitle, string $docNumber, Order $order, string $recipient, ?string $courier, array $lines, array $sigBlocks): string
    {
        $scale = 3; // 3x ultra-sharp resolution (2640px wide, ~300 DPI A4 width)
        $specLineH = 20;
        $totalRowHeight = 0;
        $totalQty = 0;
        $preparedLines = [];
        foreach ($lines as $item) {
            $specs = self::extractSpecs($item);
            $specRows = (int) ceil(count($specs) / 2);
            $rowH = 40 + ($specRows > 0 ? ($specRows * $specLineH) + 12 : 0);
            $totalRowHeight += $rowH;
            $totalQty += (int) ($item['qty'] ?? 0);
            $preparedLines[] = $item + ['specs' => $specs, 'specRows' => $specRows, 'rowH' => $rowH];
        }
        $totalRowHeight = max(44, $totalRowHeight);
        $w = 880;
        $ty = 240;
        $h = $ty + 34 + $totalRowHeight + 34 + 18 + 34 + 22 + 132 + 34 + 54;

        $img = imagecreatetruecolor($w * $scale, $h * $scale);
        imagealphablending($img, true);
        imageantialias($img, true);

        $white = imagecolorallocate($img, 255, 255, 255);
        $canvas = imagecolorallocate($img, 244, 246, 243);
        $green = imagecolorallocate($img, 36, 84, 67);
        $ink = imagecolorallocate($img, 28, 49, 41);
        $slate = imagecolorallocate($img, 78, 95, 86);
        $muted = imagecolorallocate($img, 108, 124, 115);
        $line = imagecolorallocate($img, 219, 227, 221);
        $headLine = imagecolorallocate($img, 194, 208, 199);
        $sage = imagecolorallocate($img, 238, 243, 235);
        $specBg = imagecolorallocate($img, 248, 250, 247);
        $noteBg = imagecolorallocate($img, 243, 247, 241);
        $inkSig = imagecolorallocate($img, 32, 74, 59);
        $watermark = imagecolorallocatealpha($img, 155, 58, 62, 115);

        $fontRegular = 'C:/Windows/Fonts/segoeui.ttf';
        $fontBold = 'C:/Windows/Fonts/segoeuib.ttf';
        $hasTtf = is_file($fontRegular) && is_file($fontBold);

        $rect = fn (int $x1, int $y1, int $x2, int $y2, int $c) => imagefilledrectangle($img, $x1 * $scale, $y1 * $scale, $x2 * $scale, $y2 * $scale, $c);
        $box = function (int $x1, int $y1, int $x2, int $y2, int $c, int $thick = 1) use ($img, $scale): void {
            imagesetthickness($img, $thick * $scale);
            imagerectangle($img, $x1 * $scale, $y1 * $scale, $x2 * $scale, $y2 * $scale, $c);
            imagesetthickness($img, 1);
        };
        $hline = function (int $x1, int $y, int $x2, int $c, int $thick = 1) use ($img, $scale): void {
            imagesetthickness($img, $thick * $scale);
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

        // White sheet matching official Surat Jalan
        $rect(0, 0, $w, $h, $canvas);
        $rect(20, 20, $w - 20, $h - 20, $white);
        $box(20, 20, $w - 20, $h - 20, $line, 1);

        // Shared letterhead (crisp enlarged official logo + company info left, title + number right)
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
        $draw(16.5, $textX, 66, $green, $companyName, true);
        if ($companyAddress !== '') {
            $draw(9.5, $textX, 85, $slate, mb_strimwidth($companyAddress, 0, 62, '...'), false);
        }
        if ($companyPhone !== '') {
            $draw(9.5, $textX, 100, $slate, $companyPhone, false);
        }

        $drawRight(15.5, $w - 48, 66, $ink, $title, true);
        $drawRight(10, $w - 48, 86, $slate, $docNumber, true);
        $drawRight(9, $w - 48, 102, $muted, $subtitle, false);

        // Thin dark-green divider
        $rect(48, 120, $w - 48, 122, $green);

        // Meta grid
        $y = 152;
        $draw(8.5, 48, $y, $muted, 'PELANGGAN', true);
        $draw(11.5, 48, $y + 20, $ink, $order->customer_name, true);
        $draw(9.2, 48, $y + 39, $slate, 'Penerima: '.$recipient, false);
        if ($order->delivery_method === 'delivery' && $order->address) {
            $draw(9.2, 48, $y + 56, $slate, mb_strimwidth($order->address, 0, 64, '...'), false);
        }

        $drawRight(8.5, $w - 48, $y, $muted, 'NOMOR PESANAN', true);
        $drawRight(11.5, $w - 48, $y + 20, $ink, $order->number, true);
        $drawRight(9.2, $w - 48, $y + 39, $slate, $order->delivery_label.' · '.now()->format('d/m/Y H:i').' WIB', false);
        if ($order->delivery_method === 'delivery' && $courier) {
            $drawRight(9.2, $w - 48, $y + 56, $slate, 'Kurir perusahaan: '.$courier, false);
        }

        // Products table (sage header, clean 2-column stacked spec grid below product name, NO prices)
        $rect(48, $ty, $w - 48, $ty + 34, $sage);
        $hline(48, $ty + 34, $w - 48, $headLine);
        $draw(9, 62, $ty + 21, $ink, 'PRODUK & SPESIFIKASI', true);
        $drawRight(9, 738, $ty + 21, $ink, 'JUMLAH', true);
        $draw(9, 766, $ty + 21, $ink, 'SATUAN', true);

        $ry = $ty + 34;
        foreach ($preparedLines as $item) {
            $specs = $item['specs'];
            $unit = trim((string) ($item['unit'] ?? 'pcs')) ?: 'pcs';
            $rh = $item['rowH'];
            $rect(48, $ry, $w - 48, $ry + $rh, $white);
            $hline(48, $ry + $rh, $w - 48, $line);

            // Product title
            $draw(10.5, 62, $ry + 24, $ink, mb_strimwidth((string) $item['name'], 0, 68, '...'), true);

            // Qty & Unit aligned with title line
            $drawRight(11, 738, $ry + 24, $ink, Format::qty((int) $item['qty']), true);
            $draw(9.5, 766, $ry + 24, $slate, $unit, false);

            // Neat 2-column specification sub-card right underneath product name
            if (count($specs) > 0) {
                $boxY1 = $ry + 34;
                $boxY2 = $ry + $rh - 10;
                $rect(62, $boxY1, 692, $boxY2, $specBg);
                $box(62, $boxY1, 692, $boxY2, $line);
                $colOffsets = [74, 384];
                foreach ($specs as $sIdx => [$sk, $sv]) {
                    $col = $sIdx % 2;
                    $row = intdiv($sIdx, 2);
                    $sx = $colOffsets[$col];
                    $syText = $boxY1 + 15 + ($row * $specLineH);
                    $draw(8.3, $sx, $syText, $muted, $sk, false);
                    $draw(8.5, $sx + 74, $syText, $ink, mb_strimwidth($sv, 0, 29, '...'), true);
                }
            }

            $ry += $rh;
        }

        // Total row (quantities only)
        $rect(48, $ry, $w - 48, $ry + 34, $sage);
        $hline(48, $ry + 34, $w - 48, $headLine);
        $draw(9.5, 62, $ry + 21, $ink, 'Total · '.count($lines).' jenis produk', true);
        $drawRight(10.5, 738, $ry + 21, $green, Format::qty($totalQty), true);
        $draw(9.2, 766, $ry + 21, $slate, 'pcs', false);
        $ry += 34;

        // Concise note bar
        $ny = $ry + 18;
        $rect(48, $ny, $w - 48, $ny + 34, $noteBg);
        $rect(48, $ny, 51, $ny + 34, $green);
        $draw(9.2, 64, $ny + 21, $slate, 'Mohon periksa jumlah dan kondisi barang saat serah terima.', false);

        // Aligned signature table with smooth Bézier ink signatures
        $sy = $ny + 56;
        $count = count($sigBlocks);
        $colW = (int) (($w - 96) / $count);
        foreach ($sigBlocks as $idx => [$role, $name, $status]) {
            $bx = 48 + $idx * $colW;
            $bw = ($idx === $count - 1) ? ($w - 48 - $bx) : $colW;
            $rect($bx, $sy, $bx + $bw, $sy + 28, $sage);
            $box($bx, $sy, $bx + $bw, $sy + 28, $line);
            $box($bx, $sy + 28, $bx + $bw, $sy + 128, $line);
            $draw(9.2, $bx + 14, $sy + 18, $ink, $role, true);
            if ($status === 'signed') {
                imagesetthickness($img, $scale);
                $sx = $bx + (int) (($bw - 110) / 2);
                $pts = [
                    [$sx, $sy + 72], [$sx + 18, $sy + 48], [$sx + 34, $sy + 74],
                    [$sx + 56, $sy + 52], [$sx + 78, $sy + 68], [$sx + 106, $sy + 56],
                ];
                for ($i = 0; $i < count($pts) - 1; $i++) {
                    imageline($img, $pts[$i][0] * $scale, $pts[$i][1] * $scale, $pts[$i + 1][0] * $scale, $pts[$i + 1][1] * $scale, $inkSig);
                }
                imagesetthickness($img, 1);
                $draw(7.8, $bx + 14, $sy + 94, $muted, '(tanda tangan fiktif)', false);
            } else {
                $draw(8.2, $bx + 14, $sy + 72, $muted, '(belum ditandatangani)', false);
            }
            $hline($bx + 14, $sy + 101, $bx + $bw - 14, $headLine);
            $draw(9.2, $bx + 14, $sy + 118, $ink, mb_strimwidth($name, 0, 28, '...'), true);
        }

        // Subtle clean diagonal watermark (doesn't obscure text)
        if ($hasTtf) {
            imagettftext($img, 36 * $scale, 19, 200 * $scale, (int) ($h * 0.65) * $scale, $watermark, $fontBold, 'CONTOH - SIMULASI');
        }

        // Clean footer
        $fy = $h - 54;
        $hline(48, $fy, $w - 48, $line);
        $draw(9, 48, $fy + 21, $muted, 'Dokumen simulasi untuk pengujian.', false);
        $drawRight(9, $w - 48, $fy + 21, $muted, $companyName.' · ISCP', false);

        ob_start();
        imagepng($img, null, 3);
        $binary = (string) ob_get_clean();
        imagedestroy($img);

        return $binary;
    }
}
