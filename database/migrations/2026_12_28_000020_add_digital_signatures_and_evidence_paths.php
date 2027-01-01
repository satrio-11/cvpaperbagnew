<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $t) {
            $t->string('ttd_gudang_path')->nullable();
            $t->string('ttd_penerima_path')->nullable();
        });

        Schema::table('material_transfers', function (Blueprint $t) {
            $t->string('ttd_pengirim_path')->nullable();
        });

        Schema::table('material_transfer_receipts', function (Blueprint $t) {
            $t->string('ttd_penerima_path')->nullable();
            $t->string('bukti_terima_path')->nullable();
        });

        Schema::table('output_handovers', function (Blueprint $t) {
            $t->string('ttd_pengirim_path')->nullable();
        });

        Schema::table('output_receipts', function (Blueprint $t) {
            $t->string('ttd_penerima_path')->nullable();
            $t->string('bukti_terima_path')->nullable();
        });

        Schema::table('material_returns', function (Blueprint $t) {
            $t->string('ttd_pengirim_path')->nullable();
        });

        Schema::table('material_return_receipts', function (Blueprint $t) {
            $t->string('ttd_penerima_path')->nullable();
            $t->string('bukti_terima_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('material_return_receipts', fn (Blueprint $t) => $t->dropColumn(['ttd_penerima_path', 'bukti_terima_path']));
        Schema::table('material_returns', fn (Blueprint $t) => $t->dropColumn('ttd_pengirim_path'));
        Schema::table('output_receipts', fn (Blueprint $t) => $t->dropColumn(['ttd_penerima_path', 'bukti_terima_path']));
        Schema::table('output_handovers', fn (Blueprint $t) => $t->dropColumn('ttd_pengirim_path'));
        Schema::table('material_transfer_receipts', fn (Blueprint $t) => $t->dropColumn(['ttd_penerima_path', 'bukti_terima_path']));
        Schema::table('material_transfers', fn (Blueprint $t) => $t->dropColumn('ttd_pengirim_path'));
        Schema::table('shipments', fn (Blueprint $t) => $t->dropColumn(['ttd_gudang_path', 'ttd_penerima_path']));
    }
};
