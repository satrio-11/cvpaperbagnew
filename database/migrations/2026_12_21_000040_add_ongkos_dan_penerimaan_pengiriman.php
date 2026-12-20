<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('ongkos_kirim')->default(0);
            $table->json('ketentuan_pengiriman')->nullable();
        });
        Schema::table('shipments', function (Blueprint $table) {
            $table->string('nama_ekspedisi', 150)->nullable();
            $table->timestamp('waktu_kirim')->nullable();
            $table->timestamp('waktu_diterima')->nullable();
            $table->string('diterima_oleh', 150)->nullable();
            $table->foreignId('dikonfirmasi_oleh')->nullable()->constrained('users');
            $table->text('catatan_penerimaan')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dikonfirmasi_oleh');
            $table->dropColumn(['nama_ekspedisi', 'waktu_kirim', 'waktu_diterima', 'diterima_oleh', 'catatan_penerimaan']);
        });
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['ongkos_kirim', 'ketentuan_pengiriman']));
    }
};
