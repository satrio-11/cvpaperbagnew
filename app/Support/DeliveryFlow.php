<?php

namespace App\Support;

use App\Models\MaterialDelivery;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Ringkasan siapa mengerjakan apa pada satu pengiriman bahan, dari jadwal sampai SPK siap produksi.
 */
class DeliveryFlow
{
    /**
     * @param  Collection  $spkGroups  Kelompok SPK yang boleh dilihat pengguna (work, items, transfer).
     * @return array<int, array{label: string, role: string, person: string, state: string, status: string, detail: string}>
     */
    public static function steps(MaterialDelivery $delivery, Collection $spkGroups): array
    {
        $cancelled = (bool) $delivery->cancelled_at;
        $sent = (bool) $delivery->dispatched_at;
        $overdue = ! $sent && ! $cancelled && self::isOverdue($delivery);

        $lines = $spkGroups->pluck('transfer')->filter()->flatMap->lines;
        $receipts = $lines->flatMap->receipts;
        $complete = $lines->filter(fn ($line) => $line->remaining <= 0)->count();
        $allReceived = $sent && $lines->isNotEmpty() && $complete === $lines->count();
        $discrepancy = $lines->contains(fn ($line) => (float) $line->discrepancy_quantity > 0);

        $works = $spkGroups->pluck('work');
        $readyWorks = $works->filter(fn ($work) => $work->status !== 'materials')->count();
        $allReady = $works->isNotEmpty() && $readyWorks === $works->count();
        $operators = self::operatorNames($spkGroups);

        return [
            [
                'label' => 'Dijadwalkan',
                'role' => Access::ROLES['warehouse'],
                'person' => $delivery->creator?->name ?? '—',
                'state' => $cancelled ? 'blocked' : 'done',
                'status' => $cancelled ? 'Dibatalkan' : 'Selesai',
                'detail' => $delivery->created_at?->translatedFormat('d M Y, H:i') ?? '—',
            ],
            [
                'label' => 'Dikirim',
                'role' => Access::ROLES['clerk'],
                'person' => $delivery->dispatcher?->name ?? $delivery->assignee?->name ?? 'Belum ditugaskan',
                'state' => match (true) {
                    $sent => 'done', $cancelled => 'na', $overdue => 'blocked', default => 'active',
                },
                'status' => match (true) {
                    $sent => 'Selesai', $cancelled => 'Dibatalkan', $overdue => 'Lewat jadwal', default => 'Perlu dikirim',
                },
                'detail' => $sent ? $delivery->dispatched_at->translatedFormat('d M Y, H:i') : $delivery->time_remaining_label,
            ],
            [
                'label' => 'Diterima',
                'role' => Access::ROLES['operator'],
                'person' => $operators,
                'state' => match (true) {
                    $discrepancy => 'blocked', $allReceived => 'done', $sent => 'active', default => 'na',
                },
                'status' => match (true) {
                    $discrepancy => 'Ada selisih', $allReceived => 'Selesai', $sent => 'Perlu diterima', default => 'Menunggu',
                },
                'detail' => match (true) {
                    $allReceived && $receipts->isNotEmpty() => $receipts->max('created_at')->translatedFormat('d M Y, H:i'),
                    $sent => $complete.' dari '.$lines->count().' bahan lengkap',
                    default => 'Setelah bahan dikirim',
                },
            ],
            [
                'label' => 'Produksi',
                'role' => '',
                'person' => $works->pluck('number')->join(', ') ?: '—',
                'state' => $allReady ? 'done' : ($allReceived ? 'active' : 'na'),
                'status' => $allReady ? 'Siap' : ($allReceived ? 'Bahan belum cukup' : 'Menunggu'),
                'detail' => $readyWorks.' dari '.$works->count().' SPK siap',
            ],
        ];
    }

    /**
     * Peran pengguna pada pengiriman ini: memantau atau punya tugas yang harus dikerjakan.
     *
     * @return array{mode: string, label: string, text: string}
     */
    public static function viewer(MaterialDelivery $delivery, User $user, Collection $spkGroups, bool $hasPendingReceipt): array
    {
        $clerk = $delivery->dispatcher?->name ?? $delivery->assignee?->name ?? 'Petugas Gudang';

        if ($user->can('warehouse.manage') || $user->can('production.manage')) {
            return [
                'mode' => 'watch',
                'label' => 'Pantauan',
                'text' => $clerk.' mengirim bahan, '.self::operatorNames($spkGroups).' mengonfirmasi penerimaan.',
            ];
        }

        $mine = $user->can('warehouse.execute')
            ? ! $delivery->dispatched_at && ! $delivery->cancelled_at && (int) $delivery->assigned_to === (int) $user->id
            : $hasPendingReceipt;

        if ($mine) {
            return [
                'mode' => 'task',
                'label' => 'Tugas Anda',
                'text' => $user->can('warehouse.execute')
                    ? 'Siapkan bahan, periksa jumlahnya, lalu konfirmasi pengiriman.'
                    : 'Hitung bahan yang datang, lalu konfirmasi penerimaan.',
            ];
        }

        return [
            'mode' => 'idle',
            'label' => 'Tidak ada tugas',
            'text' => match (true) {
                (bool) $delivery->cancelled_at => 'Jadwal pengiriman ini dibatalkan.',
                ! $delivery->dispatched_at => 'Menunggu '.$clerk.' mengirim bahan.',
                $user->can('warehouse.execute') && $delivery->status_code !== 'completed' => 'Bahan sudah dikirim. Menunggu Operator Produksi mengonfirmasi.',
                default => 'Bagian Anda pada pengiriman ini sudah selesai.',
            },
        ];
    }

    /** Beban kirim tiap Petugas Gudang, untuk Kepala Gudang. */
    public static function clerkBoard(Collection $activeDeliveries): Collection
    {
        return User::where('role', 'clerk')->where('active', true)->orderBy('name')->get()->map(function (User $clerk) use ($activeDeliveries) {
            $mine = $activeDeliveries->filter(fn ($delivery) => (int) $delivery->assigned_to === (int) $clerk->id);
            $toSend = $mine->where('status_code', 'scheduled');
            $inTransit = $mine->where('status_code', '!=', 'scheduled');
            $current = $toSend->first() ?? $inTransit->first();
            $overdue = $toSend->contains(fn ($delivery) => self::isOverdue($delivery));

            return [
                'name' => $clerk->name,
                'status' => match (true) {
                    $overdue => 'Lewat jadwal', $toSend->isNotEmpty() => 'Perlu mengirim',
                    $inTransit->isNotEmpty() => 'Menunggu diterima', default => 'Tidak ada kiriman',
                },
                'tone' => match (true) {
                    $overdue => 'red', $toSend->isNotEmpty() => 'yellow', $inTransit->isNotEmpty() => 'blue', default => 'gray',
                },
                'detail' => $current
                    ? $current->number.' · '.$current->scheduled_date->translatedFormat('d M').' '.$current->scheduled_time.' WIB'
                    : 'Siap menerima jadwal baru',
                'counts' => $toSend->count().' perlu dikirim · '.$inTransit->count().' dalam perjalanan',
                'href' => $current ? route('warehouse.deliveries.show', $current) : null,
            ];
        });
    }

    /** Pekerjaan tiap Operator, untuk Kepala Produksi. */
    public static function operatorBoard(Collection $works, Collection $activeDeliveries): Collection
    {
        return User::where('role', 'operator')->where('active', true)->orderBy('name')->get()->map(function (User $operator) use ($works, $activeDeliveries) {
            $mine = $works->filter(fn ($work) => (int) $work->operator_id === (int) $operator->id);
            $incoming = $activeDeliveries->filter(fn ($delivery) => $delivery->dispatched_at
                && $delivery->transfers->contains(fn ($transfer) => ! $transfer->cancelled_at
                    && (int) $transfer->workOrder?->operator_id === (int) $operator->id
                    && $transfer->lines->contains(fn ($line) => $line->remaining > 0)));
            $running = $mine->where('status', 'running');
            $ready = $mine->where('status', 'ready');
            $current = $running->first() ?? $ready->first() ?? $mine->first();
            $delivery = $incoming->first();

            return [
                'name' => $operator->name,
                'status' => match (true) {
                    $delivery !== null => 'Perlu menerima bahan', $running->isNotEmpty() => 'Sedang produksi',
                    $ready->isNotEmpty() => 'Siap mulai', $mine->isNotEmpty() => 'Menunggu bahan', default => 'Tidak ada SPK',
                },
                'tone' => match (true) {
                    $delivery !== null => 'yellow', $running->isNotEmpty() => 'blue', $ready->isNotEmpty() => 'green', default => 'gray',
                },
                'detail' => $delivery?->number.($delivery ? ' · dikirim '.$delivery->dispatched_at->translatedFormat('d M H:i') : ($current
                    ? $current->number.' · '.($current->productionRequest?->item?->name ?? 'Produksi')
                    : 'Siap menerima SPK baru')),
                'counts' => $mine->count().' SPK aktif · '.$incoming->count().' kiriman belum diterima',
                'href' => $delivery ? route('transfers.delivery', $delivery) : ($current ? route('production.show', $current) : null),
            ];
        });
    }

    private static function isOverdue(MaterialDelivery $delivery): bool
    {
        return $delivery->scheduled_date->copy()->setTimeFromTimeString($delivery->scheduled_time ?: '08:00')->isPast();
    }

    private static function operatorNames(Collection $spkGroups): string
    {
        return $spkGroups->map(fn ($group) => $group['work']->operator?->name)->filter()->unique()->join(', ', ' dan ')
            ?: 'Operator Produksi';
    }
}
