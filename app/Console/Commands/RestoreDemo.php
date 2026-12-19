<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class RestoreDemo extends Command
{
    protected $signature = 'demo:restore {backup : Nama folder backup di storage/app/backups}';

    protected $description = 'Pulihkan backup sebagai database dan lampiran BARU tanpa menimpa data aktif';

    public function handle(): int
    {
        $root = realpath(storage_path('app/backups'));
        $source = realpath(storage_path('app/backups/'.$this->argument('backup')));
        if (! $root || ! $source || ! str_starts_with(strtolower($source), strtolower($root.DIRECTORY_SEPARATOR)) || ! is_file($source.'/manifest.json')) {
            $this->error('Pilih folder backup yang valid di storage/app/backups.');

            return self::FAILURE;
        }
        $manifest = json_decode(File::get($source.'/manifest.json'), true);
        if (! is_file($source.'/demo.sqlite') || ! hash_equals($manifest['sha256'] ?? '', hash_file('sha256', $source.'/demo.sqlite'))) {
            $this->error('Checksum backup tidak cocok.');

            return self::FAILURE;
        }
        $stamp = now()->format('Ymd-His').'-'.bin2hex(random_bytes(2));
        $db = database_path('restore-'.$stamp.'.sqlite');
        $attachments = storage_path('app/restores/'.$stamp.'/private');
        File::copy($source.'/demo.sqlite', $db);
        File::ensureDirectoryExists($attachments);
        if (is_dir($source.'/private')) {
            File::copyDirectory($source.'/private', $attachments);
        }
        $pdo = new \PDO('sqlite:'.$db);
        $integrity = $pdo->query('PRAGMA integrity_check')->fetchColumn();
        if ($integrity !== 'ok') {
            $this->error('Integritas database gagal: '.$integrity);

            return self::FAILURE;
        }
        $this->info('Pemulihan terpisah berhasil; database aktif tidak diganti.');
        $this->line('DB_DATABASE='.$db);
        $this->line('PRIVATE_STORAGE_PATH='.$attachments);
        $this->line('Untuk memakai hasil ini: hentikan server, atur kedua nilai pada .env, jalankan config:clear dan serve. Jangan jalankan Start-Demo.ps1 karena skrip itu memilih demo.sqlite.');

        return self::SUCCESS;
    }
}
