<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class CreateLeader extends Command
{
    protected $signature = 'app:create-leader {email} {--name=Pimpinan}';

    protected $description = 'Buat akun Pimpinan awal pada database operasional tanpa kredensial bawaan';

    public function handle(): int
    {
        if (! filter_var($this->argument('email'), FILTER_VALIDATE_EMAIL)) {
            $this->error('Email tidak valid.');

            return self::FAILURE;
        }
        if (User::where('role', 'leader')->exists()) {
            $this->error('Pimpinan sudah tersedia. Kelola akun melalui Pengaturan.');

            return self::FAILURE;
        }
        $password = $this->secret('Kata sandi baru (minimal 12 karakter)');
        if (mb_strlen($password ?? '') < 12) {
            $this->error('Minimal 12 karakter.');

            return self::FAILURE;
        }
        User::create(['name' => $this->option('name'), 'email' => $this->argument('email'), 'password' => $password, 'role' => 'leader', 'active' => true]);
        $this->info('Akun Pimpinan dibuat. Masuk untuk mengisi master dan kebijakan.');

        return self::SUCCESS;
    }
}
