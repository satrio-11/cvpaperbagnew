<?php

namespace App\Support;

use App\Models\OutputHandover;
use App\Models\User;
use App\Models\WorkOrder;

final class SampleHandoverProof
{
    public static function enabled(): bool
    {
        return SampleQcProof::enabled();
    }

    public static function filename(string $kind, WorkOrder $work): string
    {
        $clean = preg_replace('/[^A-Za-z0-9\-]/', '', $work->number);

        return match ($kind) {
            'pickup' => 'contoh-serah-hasil-'.$clean.'.png',
            default => 'contoh-terima-hasil-'.$clean.'.png',
        };
    }

    public static function forPickupRequest(WorkOrder $work, int $quantity, string $notes, string $senderName): string
    {
        $work->loadMissing(['productionRequest.item', 'stages.submissions', 'outputHandovers']);
        $need = $work->productionRequest;
        $product = $need?->item?->name ?? 'Produk';
        $available = $work->handover_available;
        if ($available <= 0) {
            $submitted = (int) $work->outputHandovers->sum('quantity');
            $available = max(0, $work->final_passed - max($submitted, $work->received));
        }
        $qty = $quantity > 0 ? min($quantity, max(1, $available)) : max(1, $available);
        $cleanNotes = trim($notes) !== '' ? trim($notes) : 'Hasil lolos QC final dikemas rapi di area Produksi, siap dijemput Gudang.';
        $warehouseName = User::where('role', 'clerk')->where('active', true)->orderBy('id')->value('name')
            ?? User::where('role', 'warehouse')->where('active', true)->orderBy('id')->value('name')
            ?? 'Petugas Gudang';

        return self::render(
            title: 'SERAH TERIMA HASIL PRODUKSI (STH)',
            docNo: 'CONTOH-STH-'.$work->number,
            statusBanner: 'Kesepakatan serah terima Produksi & Gudang · '.Format::qty($qty).' pcs siap dijemput',
            rows: [
                ['Nomor SPK', $work->number.' ('.($need?->type === 'custom' ? 'Custom' : 'Restock').')'],
                ['Nama produk', mb_strimwidth($product, 0, 54, '...')],
                ['Lolos QC final', Format::qty($work->final_passed).' / '.Format::qty($work->quantity).' pcs'],
                ['Jumlah diserahkan & dijemput', Format::qty($qty).' pcs'],
                ['Penyerah (Pihak Produksi)', $senderName],
                ['Penerima / Penjemput (Pihak Gudang)', $warehouseName],
                ['Tanggal kesepakatan', now()->format('d/m/Y H:i').' WIB'],
                ['Lokasi & kondisi kemasan', mb_strimwidth($cleanNotes, 0, 54, '...')],
                ['Status kesepakatan', 'Disepakati bersama Produksi & Gudang untuk penjemputan'],
            ],
            sigBlocks: [
                ['Penyerah Produksi', $senderName],
                ['Penerima / Persetujuan Gudang', $warehouseName],
            ],
            footerNote: 'Bukti simulasi kesepakatan serah terima hasil produksi antara Pihak Produksi dan Pihak Gudang.',
        );
    }

    public static function forWarehouseReceipt(
        WorkOrder $work,
        int $quantity,
        string $notes,
        string $receiverName,
        ?OutputHandover $handover = null
    ): string {
        $work->loadMissing(['productionRequest.item', 'stages.submissions', 'outputHandovers.receipts', 'outputHandovers.creator', 'operator']);
        $need = $work->productionRequest;
        $product = $need?->item?->name ?? 'Produk';
        $sthRem = (int) $work->outputHandovers->sum('remaining');
        $maxRec = $sthRem > 0 ? min($sthRem, max(0, $work->final_passed - $work->received)) : max(0, $work->final_passed - $work->received);
        $qty = $quantity > 0 ? min($quantity, max(1, $maxRec)) : max(1, $maxRec);
        $cleanNotes = trim($notes) !== '' ? trim($notes) : 'Jumlah dan kondisi fisik hasil produksi sesuai STH, diterima baik di Gudang.';
        $senderName = $handover?->creator?->name ?? ($work->operator?->name ?? 'Produksi');

        return self::render(
            title: 'BUKTI TERIMA FISIK HASIL PRODUKSI (STH)',
            docNo: $handover?->number ?? ('CONTOH-TERIMA-'.$work->number),
            statusBanner: 'Kesepakatan Produksi & Gudang · '.Format::qty($qty).' pcs masuk persediaan',
            rows: [
                ['Nomor SPK & Referensi STH', $work->number.($handover ? ' · '.$handover->number : '')],
                ['Nama produk', mb_strimwidth($product, 0, 54, '...')],
                ['Jenis alokasi', $need?->type === 'custom' ? 'Custom (alokasi pesanan)' : 'Restock (Ready Stock)'],
                ['Jumlah dijemput & diterima', Format::qty($qty).' pcs'],
                ['Penyerah (Pihak Produksi)', $senderName],
                ['Penerima (Pihak Gudang)', $receiverName],
                ['Tanggal penerimaan', now()->format('d/m/Y H:i').' WIB'],
                ['Pemeriksaan fisik Gudang', mb_strimwidth($cleanNotes, 0, 54, '...')],
            ],
            sigBlocks: [
                ['Penyerah Produksi', $senderName],
                ['Penerima Petugas Gudang', $receiverName],
            ],
            footerNote: 'Bukti simulasi kesepakatan penjemputan dan penerimaan fisik hasil produksi antara Produksi dan Gudang.',
        );
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $rows
     * @param  array<int, array{0: string, 1: string}>  $sigBlocks
     */
    private static function render(
        string $title,
        string $docNo,
        string $statusBanner,
        array $rows,
        array $sigBlocks,
        string $footerNote
    ): string {
        $scale = 3;
        $w = 880;
        $rowH = 28;
        $tableStartY = 184;
        $tableEndY = $tableStartY + (count($rows) * $rowH);
        $noteY = $tableEndY + 14;
        $sigY = $noteY + 50;
        $h = $sigY + 132 + 54;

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
        $inkSig = imagecolorallocate($img, 32, 74, 59);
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

        $drawRight(12, $w - 48, 66, $ink, $title, true);
        $drawRight(10, $w - 48, 86, $slate, $docNo, true);
        $drawRight(9, $w - 48, 102, $muted, now()->format('d/m/Y H:i').' WIB', false);

        $rect(48, 118, $w - 48, 120, $green);

        $rect(48, 134, $w - 48, 168, $noteBg);
        $rect(48, 134, 51, 168, $green);
        $draw(10, 62, 155, $green, $statusBanner, true);

        $y = $tableStartY;
        foreach ($rows as $i => [$label, $value]) {
            if ($i % 2 === 0) {
                $rect(48, $y - 16, $w - 48, $y + 12, $sage);
            }
            $hline(48, $y + 12, $w - 48, $line);
            $draw(9.2, 60, $y + 2, $slate, $label, false);
            $drawRight(9.2, $w - 60, $y + 2, $ink, $value, true);
            $y += $rowH;
        }

        $rect(48, $noteY, $w - 48, $noteY + 34, $noteBg);
        $rect(48, $noteY, 51, $noteY + 34, $green);
        $draw(9, 64, $noteY + 21, $slate, $footerNote, false);

        $count = max(1, count($sigBlocks));
        $gap = 20;
        $totalW = $w - 96;
        $bw = (int) floor(($totalW - ($gap * ($count - 1))) / $count);
        foreach ($sigBlocks as $idx => [$signerTitle, $signerName]) {
            $bx = 48 + $idx * ($bw + $gap);
            if ($idx === $count - 1) {
                $bw = ($w - 48) - $bx;
            }
            $rect($bx, $sigY, $bx + $bw, $sigY + 26, $sage);
            $box($bx, $sigY, $bx + $bw, $sigY + 26, $line);
            $box($bx, $sigY + 26, $bx + $bw, $sigY + 114, $line);
            $draw(9.2, $bx + 14, $sigY + 17, $ink, $signerTitle, true);

            imagesetthickness($img, 2 * $scale);
            $sx = $bx + (int) (($bw - 108) / 2);
            $pts = $idx % 2 === 0
                ? [
                    [$sx, $sigY + 66], [$sx + 18, $sigY + 46], [$sx + 36, $sigY + 68],
                    [$sx + 58, $sigY + 48], [$sx + 80, $sigY + 64], [$sx + 108, $sigY + 50],
                ]
                : [
                    [$sx, $sigY + 54], [$sx + 20, $sigY + 70], [$sx + 42, $sigY + 46],
                    [$sx + 66, $sigY + 66], [$sx + 86, $sigY + 48], [$sx + 108, $sigY + 62],
                ];
            for ($i = 0; $i < count($pts) - 1; $i++) {
                imageline($img, $pts[$i][0] * $scale, $pts[$i][1] * $scale, $pts[$i + 1][0] * $scale, $pts[$i + 1][1] * $scale, $inkSig);
            }
            imagesetthickness($img, 1);
            $draw(7.8, $bx + 14, $sigY + 84, $muted, '(tanda tangan simulasi)', false);
            $hline($bx + 14, $sigY + 90, $bx + $bw - 14, $headLine);
            $draw(9.2, $bx + 14, $sigY + 106, $ink, mb_strimwidth($signerName, 0, 34, '...'), true);
        }

        if ($hasTtf) {
            imagettftext($img, 38 * $scale, 20, 185 * $scale, (int) ($h * 0.56) * $scale, $watermark, $fontBold, 'CONTOH - SIMULASI');
        } else {
            imagestring($img, 5, 320 * $scale, (int) ($h * 0.52) * $scale, 'CONTOH - SIMULASI', $watermark);
        }

        $fy = $h - 46;
        $hline(48, $fy, $w - 48, $line);
        $draw(9, 48, $fy + 19, $muted, 'Contoh bukti simulasi · bukan dokumen transaksi nyata.', false);
        $drawRight(9, $w - 48, $fy + 19, $muted, $companyName.' · ISCP', false);

        ob_start();
        imagepng($img, null, 4);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return $png;
    }
}
