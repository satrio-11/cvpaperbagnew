<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pengajuan_qc', 'bukti_pengajuan_path')) {
            Schema::table('pengajuan_qc', function (Blueprint $table) {
                $table->string('bukti_pengajuan_path')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pengajuan_qc', 'bukti_pengajuan_path')) {
            Schema::table('pengajuan_qc', function (Blueprint $table) {
                $table->dropColumn('bukti_pengajuan_path');
            });
        }
    }
};
