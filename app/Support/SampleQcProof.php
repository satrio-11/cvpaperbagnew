<?php

namespace App\Support;

use App\Models\QcSubmission;
use App\Models\Stage;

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
            ['Jumlah tidak lolos', Format::qty($failed).' pcs', $failed > 0 ? 'red' : ''],
            ['Tingkat kelulusan', $passRate, 'green'],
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

        $statusText = $failed > 0
            ? 'Hasil pemeriksaan: '.Format::qty($passed).' pcs lolos · '.Format::qty($failed).' pcs tidak lolos ('.$passRate.')'
            : 'Hasil pemeriksaan: '.Format::qty($passed).' pcs lolos seluruhnya ('.$passRate.')';

        return ProofSheet::render(
            title: 'LEMBAR HASIL PEMERIKSAAN QC',
            docNo: 'CONTOH-QC-'.$work->number.'-S'.$submission->id,
            statusBanner: $statusText,
            rows: $detailRows,
            sigBlocks: [
                ['Operator Pengaju', $operatorName],
                ['Staf QC Pemeriksa', $inspector],
            ],
            footerNote: 'Contoh bukti QC bertanda tangan simulasi Operator pengaju dan Staf QC pemeriksa.',
            alert: $failed > 0,
        );
    }

    public static function submissionFilename(Stage $stage): string
    {
        $stage->loadMissing('workOrder');

        return 'contoh-pengajuan-qc-'.preg_replace('/[^A-Za-z0-9\-]/', '', $stage->workOrder->number).'-t'.$stage->position.'.png';
    }

    /** Lembar pengajuan hasil dari Operator ke Staf QC; hanya Operator yang bertanda tangan. */
    public static function forSubmission(Stage $stage, int $quantity, ?int $parentId, string $notes, string $operatorName): string
    {
        $stage->loadMissing(['workOrder.productionRequest.item']);
        $work = $stage->workOrder;
        $need = $work->productionRequest;

        return ProofSheet::render(
            title: 'LEMBAR PENGAJUAN PEMERIKSAAN QC',
            docNo: 'CONTOH-AJU-'.$work->number.'-T'.$stage->position,
            statusBanner: Format::qty($quantity).' pcs selesai dikerjakan dan diajukan ke Staf QC',
            rows: [
                ['Nomor SPK', $work->number.' ('.($need?->type === 'custom' ? 'Custom' : 'Restock').')'],
                ['Nama produk', mb_strimwidth($need?->item?->name ?? 'Produk', 0, 54, '...')],
                ['Tahap pekerjaan', $stage->position.'. '.$stage->name.($stage->is_final ? ' (QC Final)' : '')],
                ['Jenis pengajuan', $parentId ? 'Hasil perbaikan (setoran #'.$parentId.')' : 'Hasil baru'],
                ['Jumlah diajukan', Format::qty($quantity).' pcs'],
                ['Operator pengaju', $operatorName],
                ['Tanggal pengajuan', now()->format('d/m/Y H:i').' WIB'],
                ['Catatan Operator', mb_strimwidth(trim($notes) ?: '—', 0, 54, '...')],
            ],
            sigBlocks: [['Operator Produksi', $operatorName]],
            footerNote: 'Contoh bukti pengajuan bertanda tangan simulasi Operator. Hasil pemeriksaan dicatat terpisah oleh Staf QC.',
        );
    }
}
