<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('output_handovers', 'bukti_serah_path')) {
            Schema::table('output_handovers', function (Blueprint $table) {
                $table->string('bukti_serah_path')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('output_handovers', 'bukti_serah_path')) {
            Schema::table('output_handovers', function (Blueprint $table) {
                $table->dropColumn('bukti_serah_path');
            });
        }
    }
};
