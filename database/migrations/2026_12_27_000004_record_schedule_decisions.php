<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedule_slots', function (Blueprint $table) {
            $table->boolean('auto_proposed')->default(false);
            $table->timestamp('confirmed_at')->nullable();
            $table->date('preparation_date')->nullable();
        });
        Schema::table('work_orders', fn (Blueprint $table) => $table->timestamp('material_approved_at')->nullable());
        Schema::table('production_requests', fn (Blueprint $table) => $table->json('material_plan_draft')->nullable());
    }

    public function down(): void
    {
        Schema::table('production_requests', fn (Blueprint $table) => $table->dropColumn('material_plan_draft'));
        Schema::table('work_orders', fn (Blueprint $table) => $table->dropColumn('material_approved_at'));
        Schema::table('schedule_slots', fn (Blueprint $table) => $table->dropColumn(['auto_proposed', 'confirmed_at', 'preparation_date']));
    }
};
