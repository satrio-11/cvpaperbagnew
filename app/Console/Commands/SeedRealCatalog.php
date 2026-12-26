<?php

namespace App\Console\Commands;

use Database\Seeders\TaskainMurahSeeder;
use Illuminate\Console\Command;

class SeedRealCatalog extends Command
{
    protected $signature = 'app:seed-real {--replace-demo : Nonaktifkan produk simulasi lama (selain TKM-*)}';

    protected $description = 'Isi profil perusahaan, bahan baku, BOM dasar, dan 107 produk nyata TasKainMurah.com secara idempoten';

    public function handle(): int
    {
        TaskainMurahSeeder::$replaceDemoProducts = (bool) $this->option('replace-demo');
        $this->call('migrate', ['--force' => true]);
        $seeder = new TaskainMurahSeeder;
        $seeder->setContainer($this->laravel);
        $seeder->setCommand($this);
        $seeder->run();
        TaskainMurahSeeder::$replaceDemoProducts = false;

        $this->info('Sinkronisasi data katalog nyata selesai.');

        return self::SUCCESS;
    }
}
