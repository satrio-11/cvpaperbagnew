<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('material_transfers', function (Blueprint $t) {
            $t->string('bukti_keluar_path')->nullable()->after('ttd_pengirim_path');
        });
    }

    public function down(): void
    {
        Schema::table('material_transfers', fn (Blueprint $t) => $t->dropColumn('bukti_keluar_path'));
    }
};
