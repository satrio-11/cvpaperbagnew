<?php

namespace App\Support;

use App\Models\Stage;
use App\Models\WorkOrder;

final class QcTemplates
{
    public const CAUSES = [
        'proses' => 'Kesalahan proses pengerjaan',
        'bahan' => 'Kondisi bahan baku',
        'mesin' => 'Kendala mesin atau peralatan',
        'pengukuran' => 'Kesalahan pengukuran',
        'pencetakan' => 'Kesalahan pencetakan',
        'perakitan' => 'Kesalahan pemasangan atau perakitan',
        'penanganan' => 'Penanganan produk',
        'belum_diketahui' => 'Belum diketahui',
        'lainnya' => 'Lainnya',
    ];

    public const REPAIR_TEMPLATES = [
        'Rapikan kembali lipatan sesuai ukuran dan bentuk produk.',
        'Lakukan pengeleman ulang dan pastikan sambungan melekat kuat.',
        'Perbaiki pemasangan tali dan pastikan terpasang dengan kuat.',
        'Sesuaikan kembali panjang dan posisi tali.',
        'Lakukan penjahitan ulang pada bagian yang bermasalah.',
        'Bersihkan produk tanpa merusak permukaan.',
        'Perbaiki bagian yang tidak sesuai standar mutu, kemudian ajukan QC ulang.',
        'Instruksi lainnya (isi manual).',
    ];

    public const SCRAP_TEMPLATES = [
        'Material sobek dan tidak dapat diperbaiki.',
        'Hasil cetak tidak sesuai desain dan tidak dapat diperbaiki.',
        'Ukuran produk tidak sesuai spesifikasi dan tidak dapat dikoreksi.',
        'Material mengalami kerusakan sehingga tidak layak digunakan.',
        'Kerusakan pada struktur produk tidak dapat dipulihkan.',
        'Produk tetap tidak memenuhi standar mutu setelah diperbaiki.',
        'Perbaikan berisiko menyebabkan penurunan kualitas produk.',
        'Alasan lainnya (isi manual).',
    ];

    public const DEFECTS_PELIPAT = [
        'Lipatan tidak rapi.',
        'Lem kurang kuat atau terlepas.',
        'Bentuk produk tidak sesuai.',
        'Ukuran tidak sesuai.',
        'Kertas sobek.',
        'Hasil cetak tidak sesuai.',
        'Produk kotor atau bernoda.',
        'Lainnya.',
    ];

    public const DEFECTS_PENALI = [
        'Tali longgar.',
        'Tali terlepas.',
        'Panjang tali tidak sesuai.',
        'Posisi tali tidak sesuai.',
        'Lubang tali rusak.',
        'Tali putus.',
        'Lainnya.',
    ];

    public const DEFECTS_SPUNBOND = [
        'Jahitan tidak rapi.',
        'Jahitan terlepas.',
        'Pegangan kurang kuat.',
        'Ukuran tidak sesuai.',
        'Kain sobek.',
        'Lainnya.',
    ];

    public const DEFECTS_FINAL = [
        'Produk kotor atau bernoda.',
        'Bentuk tidak sesuai.',
        'Warna atau cetakan tidak sesuai.',
        'Sambungan atau pegangan kurang kuat.',
        'Produk rusak.',
        'Spesifikasi tidak sesuai.',
        'Lainnya.',
    ];

    public static function isFabricOrSpunbond(WorkOrder $work): bool
    {
        $need = $work->productionRequest;
        $order = $need?->orderLine?->order;
        $item = $need?->item;
        $haystack = mb_strtolower(trim(implode(' ', array_filter([
            $item?->category,
            $item?->material,
            $item?->name,
            $order?->specification['material'] ?? null,
        ]))));

        return str_contains($haystack, 'spunbond') || str_contains($haystack, 'kain');
    }

    /**
     * @return list<string>
     */
    public static function defectsFor(Stage $stage, WorkOrder $work): array
    {
        if (self::isFabricOrSpunbond($work) && ! $stage->is_final) {
            return self::DEFECTS_SPUNBOND;
        }
        if ($stage->is_final) {
            return self::DEFECTS_FINAL;
        }
        $stageName = mb_strtolower($stage->name);
        if (str_contains($stageName, 'penali')) {
            return self::DEFECTS_PENALI;
        }

        return self::DEFECTS_PELIPAT;
    }

    public static function causeLabel(?string $code): string
    {
        $key = trim((string) $code);
        if ($key === '') {
            return '—';
        }

        return self::CAUSES[$key] ?? ucfirst($key);
    }

    public static function repairRecommendationMap(): array
    {
        return [
            'Lipatan tidak rapi.' => 'Rapikan kembali lipatan sesuai ukuran dan bentuk produk.',
            'Bentuk produk tidak sesuai.' => 'Rapikan kembali lipatan sesuai ukuran dan bentuk produk.',
            'Bentuk tidak sesuai.' => 'Rapikan kembali lipatan sesuai ukuran dan bentuk produk.',
            'Lem kurang kuat atau terlepas.' => 'Lakukan pengeleman ulang dan pastikan sambungan melekat kuat.',
            'Tali longgar.' => 'Perbaiki pemasangan tali dan pastikan terpasang dengan kuat.',
            'Tali terlepas.' => 'Perbaiki pemasangan tali dan pastikan terpasang dengan kuat.',
            'Lubang tali rusak.' => 'Perbaiki pemasangan tali dan pastikan terpasang dengan kuat.',
            'Tali putus.' => 'Perbaiki pemasangan tali dan pastikan terpasang dengan kuat.',
            'Panjang tali tidak sesuai.' => 'Sesuaikan kembali panjang dan posisi tali.',
            'Posisi tali tidak sesuai.' => 'Sesuaikan kembali panjang dan posisi tali.',
            'Jahitan tidak rapi.' => 'Lakukan penjahitan ulang pada bagian yang bermasalah.',
            'Jahitan terlepas.' => 'Lakukan penjahitan ulang pada bagian yang bermasalah.',
            'Pegangan kurang kuat.' => 'Perbaiki pemasangan tali dan pastikan terpasang dengan kuat.',
            'Sambungan atau pegangan kurang kuat.' => 'Lakukan pengeleman ulang dan pastikan sambungan melekat kuat.',
            'Produk kotor atau bernoda.' => 'Bersihkan produk tanpa merusak permukaan.',
            'Lainnya.' => 'Instruksi lainnya (isi manual).',
        ];
    }

    public static function recommendRepairFor(array $defects): string
    {
        $map = self::repairRecommendationMap();
        foreach ($defects as $d) {
            $clean = trim((string) $d);
            if ($clean !== '' && isset($map[$clean]) && $clean !== 'Lainnya.') {
                return $map[$clean];
            }
        }
        if (in_array('Lainnya.', $defects, true) && count($defects) === 1) {
            return 'Instruksi lainnya (isi manual).';
        }

        return 'Perbaiki bagian yang tidak sesuai standar mutu, kemudian ajukan QC ulang.';
    }
}
