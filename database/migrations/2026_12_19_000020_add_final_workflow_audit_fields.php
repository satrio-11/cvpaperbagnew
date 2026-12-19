<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->text('decision_note')->nullable());
        Schema::table('orders', fn (Blueprint $table) => $table->unsignedBigInteger('official_unit_price')->nullable());
        Schema::table('price_proposals', function (Blueprint $table) {
            $table->foreignId('source_proposal_id')->nullable()->constrained('price_proposals');
        });
    }

    public function down(): void
    {
        Schema::table('price_proposals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_proposal_id');
        });
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('decision_note'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('official_unit_price'));
    }
};
