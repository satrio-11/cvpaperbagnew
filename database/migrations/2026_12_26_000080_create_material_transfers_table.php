<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_requests', function (Blueprint $t) {
            $t->date('material_due_date')->nullable();
            $t->date('scheduled_start')->nullable();
            $t->date('scheduled_end')->nullable();
        });

        Schema::table('work_orders', function (Blueprint $t) {
            $t->boolean('require_material_handover')->default(false);
            $t->date('material_due_date')->nullable();
        });

        Schema::create('material_transfers', function (Blueprint $t) {
            $t->id();
            $t->string('number', 40)->unique();
            $t->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('material_requirement_id')->constrained()->cascadeOnDelete();
            $t->foreignId('material_addition_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('item_id')->constrained();
            $t->decimal('issued_quantity', 14, 3);
            $t->decimal('received_quantity', 14, 3)->nullable();
            $t->decimal('discrepancy_quantity', 14, 3)->default(0);
            $t->string('status', 24)->default('pending')->index();
            $t->foreignId('issued_by')->constrained('users');
            $t->timestamp('issued_at');
            $t->foreignId('received_by')->nullable()->constrained('users');
            $t->timestamp('received_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_transfers');

        Schema::table('work_orders', function (Blueprint $t) {
            $t->dropColumn(['require_material_handover', 'material_due_date']);
        });

        Schema::table('production_requests', function (Blueprint $t) {
            $t->dropColumn(['material_due_date', 'scheduled_start', 'scheduled_end']);
        });
    }
};
