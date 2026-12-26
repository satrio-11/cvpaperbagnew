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
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $path]);
        DB::purge('sqlite');
        $this->call('migrate', ['--force' => true]);
        $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
        $this->call('db:seed', ['--class' => AccessDemoSeeder::class, '--force' => true]);
        $this->call('db:seed', ['--class' => ExceptionDemoSeeder::class, '--force' => true]);
        $this->call('db:seed', ['--class' => CatalogDemoSeeder::class, '--force' => true]);
        $this->info('Database demo: '.$path);
        $this->info('Akun: sales@paperbag.test | Kata sandi: PaperbagDemo!2026');

        return self::SUCCESS;
    }
}
