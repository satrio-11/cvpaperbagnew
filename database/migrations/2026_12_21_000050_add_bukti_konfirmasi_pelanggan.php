<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->string('sumber_konfirmasi', 24)->nullable();
            $table->string('bukti_penerimaan_path')->nullable();
            $table->timestamp('dikonfirmasi_pada')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', fn (Blueprint $table) => $table->dropColumn(['sumber_konfirmasi', 'bukti_penerimaan_path', 'dikonfirmasi_pada']));
    }
};
