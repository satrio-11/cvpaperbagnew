<?php

namespace App\Console\Commands;

use Database\Seeders\AccessDemoSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ExceptionDemoSeeder;
use Database\Seeders\CatalogDemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DemoSetup extends Command
{
    protected $signature = 'demo:setup';

    protected $description = 'Siapkan demo.sqlite terpisah tanpa mengubah database operasional';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Perintah demo hanya untuk lingkungan lokal.');

            return self::FAILURE;
        }
        $path = database_path('demo.sqlite');
        if (! is_file($path)) {
            touch($path);
        }
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $path, 'database.connections.sqlite.url' => null]);
        DB::purge('sqlite');
        if ($this->call('migrate', ['--force' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }
        foreach ([DemoSeeder::class, AccessDemoSeeder::class, ExceptionDemoSeeder::class, CatalogDemoSeeder::class] as $seeder) {
            if ($this->call('db:seed', ['--class' => $seeder, '--force' => true]) !== self::SUCCESS) {
                return self::FAILURE;
            }
        }
        $this->info('Database demo: '.$path);
        $this->info('Akun: sales@paperbag.test | Kata sandi: PaperbagDemo!2026');

        return self::SUCCESS;
    }
}
