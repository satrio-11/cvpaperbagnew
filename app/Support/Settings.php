<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class Settings
{
    public static function get(string $key, mixed $default = null): mixed
    {
        return DB::table('settings')->where('key', $key)->value('value') ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => (string) $value]);
    }
}
