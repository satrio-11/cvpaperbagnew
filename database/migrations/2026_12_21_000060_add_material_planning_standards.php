<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', fn (Blueprint $table) => $table->json('spesifikasi_bom')->nullable());
        Schema::table('boms', function (Blueprint $table) {
            $table->decimal('cadangan_persen', 5, 2)->default(0);
            $table->text('catatan')->nullable();
        });
        Schema::table('orders', fn (Blueprint $table) => $table->foreignId('produk_acuan_id')->nullable()->constrained('items'));
        Schema::table('material_requirements', fn (Blueprint $table) => $table->json('dasar_perhitungan')->nullable());
    }

    public function down(): void
    {
        Schema::table('material_requirements', fn (Blueprint $table) => $table->dropColumn('dasar_perhitungan'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('produk_acuan_id'));
        Schema::table('boms', fn (Blueprint $table) => $table->dropColumn(['cadangan_persen', 'catatan']));
        Schema::table('items', fn (Blueprint $table) => $table->dropColumn('spesifikasi_bom'));
    }
};
