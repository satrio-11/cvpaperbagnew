<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class BackupDemo extends Command
{
    protected $signature = 'demo:backup';

    protected $description = 'Backup SQLite demo dengan snapshot konsisten beserta lampiran privat';

    public function handle(): int
    {
        $source = realpath(database_path('demo.sqlite'));
        if (! $source) {
            $this->error('Database demo belum tersedia.');

            return self::FAILURE;
        }
        $dir = storage_path('app/backups/demo-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(2)));
        File::ensureDirectoryExists($dir);
        $pdo = new \PDO('sqlite:'.$source);
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $stmt = $pdo->prepare('VACUUM INTO ?');
        $stmt->execute([$dir.'/demo.sqlite']);
        if (is_dir(storage_path('app/private'))) {
            File::copyDirectory(storage_path('app/private'), $dir.'/private');
        }
        File::put($dir.'/manifest.json', json_encode(['created_at' => now()->toIso8601String(), 'database' => 'demo.sqlite',
            'sha256' => hash_file('sha256', $dir.'/demo.sqlite'), 'attachments' => 'private', 'note' => 'Snapshot SQLite konsisten. Hentikan input saat backup agar berkas lampiran sesuai snapshot.'], JSON_PRETTY_PRINT));
        $this->info('Backup dibuat: '.$dir);

        return self::SUCCESS;
    }
}
