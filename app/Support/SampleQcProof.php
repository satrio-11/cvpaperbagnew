<?php

namespace App\Support;

use App\Models\QcSubmission;

final class SampleQcProof
{
    public static function enabled(): bool
    {
        return app()->environment('local', 'testing')
            && (bool) (config('app.expo_quick_login') || config('app.demo_mode'));
    }

    public static function filename(QcSubmission $submission): string
    {
        $submission->loadMissing('stage.workOrder');
        $clean = preg_replace('/[^A-Za-z0-9\-]/', '', $submission->stage?->workOrder?->number ?? 'QC');

        return 'contoh-bukti-qc-'.$clean.'-s'.$submission->id.'.png';
    }

    public static function generatePng(QcSubmission $submission, array $data = []): string
    {
        $submission->loadMissing([
            'stage.workOrder.productionRequest.item',
            'stage.workOrder.operator',
            'submitter',
        ]);
        $stage = $submission->stage;
        $work = $stage->workOrder;
        $need = $work->productionRequest;
        $product = $need?->item?->name ?? 'Produk';
        $inspector = auth()->user()?->name ?? 'Staf QC';
        $operatorName = $submission->submitter?->name ?? $work->operator?->name ?? 'Operator Produksi';

        $submittedTotal = (int) $submission->quantity;
        $alreadyReviewed = (int) $submission->reviewed;
        $remainingBefore = max(0, $submittedTotal - $alreadyReviewed);

        $checked = (int) ($data['checked_qty'] ?? (($data['passed'] ?? 0) + ($data['failed'] ?? 0)));
        if ($checked <= 0) {
            $checked = $remainingBefore;
        }
        $checked = min(max(0, $checked), max(1, $remainingBefore));
        $failed = max(0, min($checked, (int) ($data['failed'] ?? 0)));
        $passed = max(0, $checked - $failed);
        $remainingAfter = max(0, $remainingBefore - $checked);
        $passRate = $checked > 0 ? number_format(($passed / $checked) * 100, 1, ',', '.').'%' : '0,0%';
        $scrapProposed = max(0, min($failed, (int) ($data['propose_scrap_qty'] ?? 0)));
        $reworkQty = max(0, $failed - $scrapProposed);

        $detailRows = [
            ['Nomor SPK', $work->number.' ('.($need?->type === 'custom' ? 'Custom' : 'Restock').')'],
            ['Nama produk', mb_strimwidth($product, 0, 54, '...')],
            ['Tahap pemeriksaan', $stage->name.($stage->is_final ? ' (QC Final)' : '')],
            ['Jenis pemeriksaan', $submission->parent_id ? 'QC ulang / Rework (setoran #'.$submission->parent_id.')' : 'Pemeriksaan awal'],
            ['Operator pengaju', $operatorName],
            ['Staf QC pemeriksa', $inspector],
            ['Tanggal pemeriksaan', now()->format('d/m/Y H:i').' WIB'],
            ['Jumlah diajukan', Format::qty($submittedTotal).' pcs'.($alreadyReviewed > 0 ? ' (sisa awal '.Format::qty($remainingBefore).' pcs)' : '')],
            ['Jumlah diperiksa', Format::qty($checked).' pcs'],
            ['Jumlah lolos', Format::qty($passed).' pcs'],
            ['Jumlah tidak lolos', Format::qty($failed).' pcs'],
            ['Tingkat kelulusan', $passRate],
        ];
        if ($remainingAfter > 0) {
            $detailRows[] = ['Sisa belum diperiksa', Format::qty($remainingAfter).' pcs'];
        }
        if ($failed > 0) {
            $defectText = trim((string) ($data['defect'] ?? '')) ?: 'Perlu perbaikan';
            $causeText = QcTemplates::causeLabel($data['cause'] ?? '');
            $detailRows[] = ['Jumlah perlu diperbaiki', Format::qty($reworkQty).' pcs'];
            $detailRows[] = ['Jumlah usulan rusak permanen', Format::qty($scrapProposed).' pcs'];
            $detailRows[] = ['Jenis cacat', mb_strimwidth($defectText, 0, 52, '...')];
            $detailRows[] = ['Dugaan penyebab', mb_strimwidth($causeText, 0, 52, '...')];
            if ($reworkQty > 0 && trim((string) ($data['notes'] ?? '')) !== '') {
                $detailRows[] = ['Instruksi perbaikan', mb_strimwidth(trim((string) $data['notes']), 0, 54, '...')];
            }
            if ($scrapProposed > 0 && trim((string) ($data['scrap_reason'] ?? '')) !== '' && trim((string) $data['scrap_reason']) !== trim((string) ($data['defect'] ?? ''))) {
                $detailRows[] = ['Alasan rusak permanen', mb_strimwidth(trim((string) $data['scrap_reason']), 0, 54, '...')];
            }
        }

        $scale = 3;
        $w = 880;
        $rowH = 28;
        $tableStartY = 184;
        $tableEndY = $tableStartY + (count($detailRows) * $rowH);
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
        $red = imagecolorallocate($img, 180, 35, 24);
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

        // Shared official letterhead (white background + official logo + dark green accent)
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

        $drawRight(13, $w - 48, 66, $ink, 'LEMBAR HASIL PEMERIKSAAN QC', true);
        $drawRight(10, $w - 48, 86, $slate, 'CONTOH-QC-'.$work->number.'-S'.$submission->id, true);
        $drawRight(9, $w - 48, 102, $muted, now()->format('d/m/Y H:i').' WIB', false);

        $rect(48, 118, $w - 48, 120, $green);

        $statusText = $failed > 0
            ? 'Hasil pemeriksaan: '.Format::qty($passed).' pcs lolos · '.Format::qty($failed).' pcs tidak lolos ('.$passRate.')'
            : 'Hasil pemeriksaan: '.Format::qty($passed).' pcs lolos seluruhnya ('.$passRate.')';
        $rect(48, 134, $w - 48, 168, $noteBg);
        $rect(48, 134, 51, 168, $failed > 0 ? $red : $green);
        $draw(10, 62, 155, $failed > 0 ? $red : $green, $statusText, true);

        $y = $tableStartY;
        foreach ($detailRows as $i => [$label, $value]) {
            if ($i % 2 === 0) {
                $rect(48, $y - 16, $w - 48, $y + 12, $sage);
            }
            $hline(48, $y + 12, $w - 48, $line);
            $draw(9.2, 60, $y + 2, $slate, $label, false);
            $valColor = ($label === 'Jumlah tidak lolos' && $failed > 0) ? $red : ($label === 'Tingkat kelulusan' ? $green : $ink);
            $drawRight(9.2, $w - 60, $y + 2, $valColor, $value, true);
            $y += $rowH;
        }

        $rect(48, $noteY, $w - 48, $noteY + 34, $noteBg);
        $rect(48, $noteY, 51, $noteY + 34, $green);
        $draw(9, 64, $noteY + 21, $slate, 'Dokumen ini adalah contoh bukti QC bertanda tangan simulasi untuk demonstrasi operasional.', false);

        // Single Staf QC signature block (no Kepala Produksi signature required for routine QC)
        $bx = $w - 380;
        $bw = 332;
        $rect($bx, $sigY, $bx + $bw, $sigY + 26, $sage);
        $box($bx, $sigY, $bx + $bw, $sigY + 26, $line);
        $box($bx, $sigY + 26, $bx + $bw, $sigY + 114, $line);
        $draw(9.2, $bx + 14, $sigY + 17, $ink, 'Staf QC Pemeriksa', true);

        imagesetthickness($img, 2 * $scale);
        $sx = $bx + 90;
        $pts = [
            [$sx, $sigY + 66], [$sx + 18, $sigY + 46], [$sx + 36, $sigY + 68],
            [$sx + 58, $sigY + 48], [$sx + 80, $sigY + 64], [$sx + 108, $sigY + 50],
        ];
        for ($i = 0; $i < count($pts) - 1; $i++) {
            imageline($img, $pts[$i][0] * $scale, $pts[$i][1] * $scale, $pts[$i + 1][0] * $scale, $pts[$i + 1][1] * $scale, $inkSig);
        }
        imagesetthickness($img, 1);
        $draw(7.8, $bx + 14, $sigY + 84, $muted, '(tanda tangan simulasi)', false);
        $hline($bx + 14, $sigY + 90, $bx + $bw - 14, $headLine);
        $draw(9.2, $bx + 14, $sigY + 106, $ink, mb_strimwidth($inspector, 0, 34, '...'), true);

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
