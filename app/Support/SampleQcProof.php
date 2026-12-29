<?php

namespace App\Support;

use App\Models\QcSubmission;

class SampleQcProof
{
    public static function enabled(): bool
    {
        return (bool) config('app.expo_mode', true);
    }

    public static function generatePng(QcSubmission $submission, array $data = []): string
    {
        $submission->loadMissing(['stage.workOrder.productionRequest.item', 'stage.workOrder.operator']);
        $stage = $submission->stage;
        $work = $stage->workOrder;
        $product = $work->productionRequest?->item?->name ?? 'Produk';
        $inspector = auth()->user()?->name ?? 'Staf QC';

        $checked = (int) ($data['checked_qty'] ?? (($data['passed'] ?? 0) + ($data['failed'] ?? 0)));
        if ($checked <= 0) {
            $checked = max(0, (int) $submission->quantity - (int) $submission->reviewed);
        }
        $failed = (int) ($data['failed'] ?? 0);
        $passed = (int) ($data['passed'] ?? max(0, $checked - $failed));

        $w = 1200;
        $h = 760;
        $img = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($img, 255, 255, 255);
        $ink = imagecolorallocate($img, 24, 42, 66);
        $muted = imagecolorallocate($img, 88, 108, 128);
        $green = imagecolorallocate($img, 36, 84, 67);
        $greenSoft = imagecolorallocate($img, 238, 245, 241);
        $line = imagecolorallocate($img, 208, 217, 228);
        $red = imagecolorallocate($img, 180, 35, 24);
        $watermark = imagecolorallocatealpha($img, 180, 35, 24, 112);

        imagefill($img, 0, 0, $white);
        imagerectangle($img, 24, 24, $w - 24, $h - 24, $line);

        // Header Kop CV Paperbag Abadi
        imagefilledrectangle($img, 24, 24, $w - 24, 130, $greenSoft);
        imagefilledrectangle($img, 24, 128, $w - 24, 131, $green);
        $ascii = fn (string $t) => iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t) ?: $t;

        imagestring($img, 5, 56, 52, $ascii('CV PAPERBAG ABADI'), $green);
        imagestring($img, 3, 56, 80, $ascii('Jl. Industri Kemasan No. 18, Jakarta Timur'), $muted);
        imagestring($img, 5, $w - 390, 52, $ascii('BUKTI PEMERIKSAAN QC'), $ink);
        imagestring($img, 3, $w - 390, 80, $ascii($work->number.'  |  Setoran #'.$submission->id), $muted);

        // Detail table
        $rows = [
            ['Produk', mb_strimwidth($product, 0, 58, '...')],
            ['Tahap Pemeriksaan', $stage->name.($stage->is_final ? ' (QC Final)' : '')],
            ['Operator Produksi', $work->operator?->name ?? '-'],
            ['Tanggal Pemeriksaan', now()->format('d/m/Y H:i').' WIB'],
            ['Pemeriksa (Staf QC)', $inspector],
            ['Jumlah Diperiksa', $checked.' pcs'],
            ['Jumlah Lolos', $passed.' pcs'],
            ['Jumlah Tidak Lolos', $failed.' pcs'],
        ];
        if ($failed > 0) {
            $rows[] = ['Jenis Cacat', trim((string) ($data['defect'] ?? 'Perlu perbaikan'))];
            $rows[] = ['Dugaan Penyebab', ucfirst((string) ($data['cause'] ?? 'proses'))];
        }

        $y = 172;
        foreach ($rows as $idx => [$label, $val]) {
            if ($idx % 2 === 0) {
                imagefilledrectangle($img, 56, $y - 10, $w - 56, $y + 34, $greenSoft);
            }
            imagestring($img, 4, 72, $y + 2, $ascii($label), $muted);
            $valColor = ($label === 'Jumlah Tidak Lolos' && $failed > 0) ? $red : $ink;
            imagestring($img, 5, 340, $y + 1, $ascii($val), $valColor);
            $y += 46;
        }

        // Footer note + gentle simulation watermark
        imageline($img, 56, $h - 104, $w - 56, $h - 104, $line);
        imagestring($img, 3, 56, $h - 82, $ascii('Dokumen contoh simulasi untuk demonstrasi operasional - '.$inspector), $muted);
        imagestring($img, 5, $w - 280, $h - 84, $ascii($failed > 0 ? 'STATUS: ADA CACAT' : 'STATUS: LOLOS QC'), $failed > 0 ? $red : $green);
        imagestring($img, 5, 440, (int) ($h / 2) - 10, 'CONTOH - SIMULASI', $watermark);

        ob_start();
        imagepng($img);
        $bytes = ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }
}
