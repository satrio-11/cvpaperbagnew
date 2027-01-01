<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lini_produksi')) {
            return;
        }

        $rows = DB::table('lini_produksi')->get(['id', 'daily_capacity', 'category_capacities']);
        foreach ($rows as $row) {
            $updates = [];
            if ((int) $row->daily_capacity === 1000) {
                $updates['daily_capacity'] = 2000;
            }
            $caps = is_string($row->category_capacities)
                ? json_decode($row->category_capacities, true)
                : (is_array($row->category_capacities) ? $row->category_capacities : []);
            if (! is_array($caps)) {
                $caps = [];
            }
            if (! isset($caps['paperbag']) || (int) $caps['paperbag'] === 1000) {
                $caps['paperbag'] = 2000;
                $caps['box'] ??= 600;
                $caps['spunbond'] ??= 800;
                $updates['category_capacities'] = json_encode($caps);
            }
            if ($updates !== []) {
                DB::table('lini_produksi')->where('id', $row->id)->update($updates);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('lini_produksi')) {
            return;
        }

        $rows = DB::table('lini_produksi')->get(['id', 'daily_capacity', 'category_capacities']);
        foreach ($rows as $row) {
            $updates = [];
            if ((int) $row->daily_capacity === 2000) {
                $updates['daily_capacity'] = 1000;
            }
            $caps = is_string($row->category_capacities)
                ? json_decode($row->category_capacities, true)
                : [];
            if (is_array($caps) && (int) ($caps['paperbag'] ?? 0) === 2000) {
                $caps['paperbag'] = 1000;
                $updates['category_capacities'] = json_encode($caps);
            }
            if ($updates !== []) {
                DB::table('lini_produksi')->where('id', $row->id)->update($updates);
            }
        }
    }
};
