<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pemetaan nama tabel lama -> nama fisik baru berbasis ERD final.
     * Tabel infrastruktur Laravel (migrations, cache, cache_locks, jobs,
     * job_batches, failed_jobs, sessions, password_reset_tokens) dipertahankan.
     *
     * @var array<string, string>
     */
    private const TABLE_MAP = [
        'users' => 'pengguna',
        'customers' => 'pelanggan',
        'suppliers' => 'pemasok',
        'items' => 'barang',
        'boms' => 'standar_bahan_bom',
        'price_proposals' => 'riwayat_harga',
        'orders' => 'pesanan',
        'order_lines' => 'detail_pesanan',
        'agreements' => 'kesepakatan_custom',
        'order_revisions' => 'revisi_pesanan',
        'payments' => 'pembayaran',
        'reservations' => 'alokasi_stok',
        'shipments' => 'penyerahan',
        'shipment_lines' => 'detail_penyerahan',
        'production_requests' => 'kebutuhan_produksi',
        'work_orders' => 'spk_produksi',
        'schedule_slots' => 'jadwal_produksi',
        'schedule_resources' => 'lini_produksi',
        'schedule_allocations' => 'alokasi_jadwal_produksi',
        'stages' => 'tahap_produksi',
        'production_daily_logs' => 'log_produksi_harian',
        'production_log_allocations' => 'alokasi_log_produksi',
        'qc_submissions' => 'pengajuan_qc',
        'qc_inspections' => 'pemeriksaan_qc',
        'material_requirements' => 'kebutuhan_bahan_spk',
        'material_additions' => 'tambahan_bahan_spk',
        'material_deliveries' => 'pengiriman_bahan',
        'material_delivery_items' => 'detail_pengiriman_bahan',
        'material_transfers' => 'serah_bahan',
        'material_transfer_lines' => 'detail_serah_bahan',
        'material_transfer_receipts' => 'penerimaan_serah_bahan',
        'material_returns' => 'pengembalian_bahan',
        'material_return_lines' => 'detail_pengembalian_bahan',
        'material_return_receipts' => 'penerimaan_pengembalian_bahan',
        'output_handovers' => 'serah_hasil_produksi',
        'output_receipts' => 'penerimaan_hasil_produksi',
        'purchase_orders' => 'pesanan_pembelian',
        'purchase_lines' => 'detail_pembelian',
        'purchase_receipts' => 'penerimaan_pembelian',
        'stock_movements' => 'mutasi_persediaan',
        'settings' => 'pengaturan',
        'interdivision_notifications' => 'notifikasi_antardivisi',
        'audit_events' => 'jejak_audit',
        'operations' => 'token_operasi',
    ];

    public function up(): void
    {
        $this->renameTables(self::TABLE_MAP, toNew: true);
    }

    public function down(): void
    {
        $this->renameTables(array_flip(self::TABLE_MAP), toNew: false);
    }

    /**
     * @param  array<string, string>  $pairs
     */
    private function renameTables(array $pairs, bool $toNew): void
    {
        $collisions = [];
        $pending = [];

        foreach ($pairs as $from => $to) {
            $hasFrom = Schema::hasTable($from);
            $hasTo = Schema::hasTable($to);

            if ($hasFrom && $hasTo) {
                $collisions[] = "{$from} <-> {$to}";
                continue;
            }

            if ($hasFrom && ! $hasTo) {
                $pending[$from] = $to;
            }
        }

        if ($collisions !== []) {
            throw new \RuntimeException(
                'Benturan nama tabel terdeteksi (tabel lama dan baru sama-sama ada); perubahan dihentikan tanpa menimpa data: '
                .implode(', ', $collisions)
            );
        }

        if ($pending === []) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            DB::transaction(function () use ($pending, $toNew) {
                $itemsRenamed = array_key_exists('items', $pending) || array_key_exists('barang', $pending);
                if ($itemsRenamed) {
                    DB::unprepared('DROP TRIGGER IF EXISTS items_guard_insert');
                    DB::unprepared('DROP TRIGGER IF EXISTS items_guard_update');
                    DB::unprepared('DROP TRIGGER IF EXISTS barang_guard_insert');
                    DB::unprepared('DROP TRIGGER IF EXISTS barang_guard_update');
                }

                foreach ($pending as $from => $to) {
                    Schema::rename($from, $to);
                }

                $itemTable = $toNew ? 'barang' : 'items';
                $triggerPrefix = $toNew ? 'barang_guard_' : 'items_guard_';
                if (Schema::hasTable($itemTable)) {
                    foreach (['INSERT', 'UPDATE'] as $event) {
                        DB::unprepared(
                            'CREATE TRIGGER '.$triggerPrefix.strtolower($event)
                            ." BEFORE {$event} ON \"{$itemTable}\" WHEN NEW.stock < 0 OR NEW.reserved < 0 OR ROUND(NEW.stock - NEW.reserved,3) < 0 BEGIN SELECT RAISE(ABORT, 'Invalid physical stock or reservation'); END"
                        );
                    }
                }
            });

            return;
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $clauses = [];
            foreach ($pending as $from => $to) {
                $fromEsc = str_replace('`', '``', $from);
                $toEsc = str_replace('`', '``', $to);
                $clauses[] = "`{$fromEsc}` TO `{$toEsc}`";
            }

            // Atomic multi-table rename in MySQL/MariaDB prevents partial table rename state.
            DB::statement('RENAME TABLE '.implode(', ', $clauses));

            return;
        }

        DB::transaction(function () use ($pending) {
            foreach ($pending as $from => $to) {
                Schema::rename($from, $to);
            }
        });
    }
};
