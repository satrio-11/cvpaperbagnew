<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_deliveries', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->date('scheduled_date');
            $t->string('scheduled_time', 10)->default('08:00');
            $t->boolean('is_additional')->default(false);
            $t->text('additional_reason')->nullable();
            $t->foreignId('assigned_to')->constrained('users');
            $t->foreignId('created_by')->constrained('users');
            $t->foreignId('dispatched_by')->nullable()->constrained('users');
            $t->timestamp('dispatched_at')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users');
            $t->timestamp('cancelled_at')->nullable();
            $t->text('cancel_reason')->nullable();
            $t->text('notes')->nullable();
            $t->string('bukti_keluar_path')->nullable();
            $t->string('ttd_pengirim_path')->nullable();
            $t->timestamps();
        });

        Schema::create('material_delivery_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('material_delivery_id')->constrained('material_deliveries')->cascadeOnDelete();
            $t->foreignId('work_order_id')->constrained('work_orders');
            $t->foreignId('material_requirement_id')->constrained('material_requirements');
            $t->foreignId('material_addition_id')->nullable()->constrained('material_additions');
            $t->decimal('planned_quantity', 14, 3);
            $t->decimal('dispatched_quantity', 14, 3)->nullable();
            $t->timestamps();
        });

        Schema::table('material_transfers', function (Blueprint $t) {
            $t->foreignId('material_delivery_id')->nullable()->after('work_order_id')->constrained('material_deliveries');
        });
    }

    public function down(): void
    {
        Schema::table('material_transfers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('material_delivery_id');
        });
        Schema::dropIfExists('material_delivery_items');
        Schema::dropIfExists('material_deliveries');
    }
};
