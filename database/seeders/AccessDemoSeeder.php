<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Database\Seeder;

class AccessDemoSeeder extends Seeder
{
    public function run(): void
    {
        $sqliteDemo = config('database.default') === 'sqlite'
            && basename(config('database.connections.sqlite.database')) === 'demo.sqlite';

        if (! app()->environment('local', 'testing') || (! $sqliteDemo && ! config('app.demo_mode'))
            || ! Settings::get('demo_seeded') || ! User::where('email', 'leader@paperbag.test')->where('role', 'leader')->exists()) {
            throw new \RuntimeException('Akun demo hanya dapat ditambahkan ke database demo yang sudah disiapkan.');
        }

        foreach (['assistant' => 'Maya Lestari', 'admin' => 'Admin Sistem'] as $role => $name) {
            User::firstOrCreate(['email' => $role.'@paperbag.test'], [
                'name' => $name, 'role' => $role, 'password' => 'PaperbagDemo!2026', 'active' => true,
            ]);
        }
    }
}
