<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin {email} {--name=Admin Sistem}';

    protected $description = 'Buat akun Admin Sistem awal dengan kata sandi yang ditentukan sendiri';

    public function handle(): int
    {
        $email = $this->argument('email');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || User::where('email', $email)->exists()) {
            $this->error('Gunakan alamat email yang valid dan belum terdaftar.');

            return self::FAILURE;
        }
        if (User::where('role', 'admin')->where('active', true)->exists()) {
            $this->error('Admin Sistem aktif sudah tersedia. Kelola akun melalui Pengaturan.');

            return self::FAILURE;
        }
        $password = $this->secret('Kata sandi baru (minimal 12 karakter)');
        if (mb_strlen($password ?? '') < 12) {
            $this->error('Minimal 12 karakter.');

            return self::FAILURE;
        }
        User::create(['name' => $this->option('name'), 'email' => $email, 'password' => $password, 'role' => 'admin', 'active' => true]);
        $this->info('Akun Admin Sistem dibuat. Masuk untuk mengelola pengguna dan pengaturan.');

        return self::SUCCESS;
    }
}
