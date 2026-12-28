<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\CatalogImport;
use Illuminate\Console\Command;

class ImportCatalog extends Command
{
    protected $signature = 'catalog:import {file? : Snapshot JSON; default docs/katalog/taskainmurah-catalog.snapshot.json} {--apply : Simpan metadata katalog tanpa mengubah saldo/harga resmi} {--actor= : ID Admin Sistem yang menjalankan impor}';

    protected $description = 'Validasi/preview katalog publik; dry-run kecuali --apply';

    public function handle(CatalogImport $importer): int
    {
        $data = $importer->read($this->argument('file') ?? base_path('docs/katalog/taskainmurah-catalog.snapshot.json'));
        $this->info(count($data['products']).' produk valid; stok/harga resmi tetap memerlukan verifikasi.');
        if ($this->option('apply')) {
            $actor = User::where('role', 'admin')->where('active', true)->find($this->option('actor'));
            if (! $actor) {
                $this->error('Gunakan --actor=ID Admin Sistem aktif untuk audit impor.');

                return self::FAILURE;
            }
            $this->table(['Dibuat', 'Diperbarui'], [array_values($importer->apply($data, $actor))]);
        } else {
            $this->comment('DRY RUN: tidak ada perubahan database. Gunakan --apply untuk menyimpan.');
        }

        return self::SUCCESS;
    }
}
