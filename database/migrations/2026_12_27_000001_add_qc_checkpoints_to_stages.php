<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stages', function (Blueprint $table) {
            // Existing SPKs retain the inspection plan under which they were issued.
            $table->boolean('requires_qc')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('stages', fn (Blueprint $table) => $table->dropColumn('requires_qc'));
    }
};
