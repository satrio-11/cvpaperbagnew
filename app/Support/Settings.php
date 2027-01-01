<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class Settings
{
    public static function get(string $key, mixed $default = null): mixed
    {
        return DB::table('pengaturan')->where('key', $key)->value('value') ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        DB::table('pengaturan')->updateOrInsert(['key' => $key], ['value' => (string) $value]);
    }
}
