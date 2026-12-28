<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('material_requirements', function (Blueprint $t) {
            $t->decimal('transit_loss', 14, 3)->default(0);
        });

        Schema::table('material_transfer_lines', function (Blueprint $t) {
            $t->decimal('discrepancy_quantity', 14, 3)->default(0);
            $t->string('discrepancy_disposition', 32)->nullable();
            $t->text('discrepancy_reason')->nullable();
            $t->string('discrepancy_proof_path')->nullable();
            $t->foreignId('discrepancy_resolved_by')->nullable()->constrained('users');
            $t->timestamp('discrepancy_resolved_at')->nullable();
        });

        Schema::create('material_returns', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('work_order_id')->constrained();
            $t->text('notes');
            $t->foreignId('created_by')->constrained('users');
            $t->timestamp('cancelled_at')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('material_return_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('material_return_id')->constrained();
            $t->foreignId('material_requirement_id')->constrained();
            $t->decimal('quantity', 14, 3);
            $t->decimal('received', 14, 3)->default(0);
            $t->timestamps();
        });

        Schema::create('material_return_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('material_return_line_id')->constrained();
            $t->decimal('quantity', 14, 3);
            $t->text('notes');
            $t->foreignId('received_by')->constrained('users');
            $t->timestamps();
        });

        Schema::table('schedule_slots', function (Blueprint $t) {
            $t->foreignId('rescheduled_by')->nullable()->constrained('users');
            $t->timestamp('rescheduled_at')->nullable();
            $t->unsignedInteger('reschedule_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('schedule_slots', function (Blueprint $t) {
            $t->dropConstrainedForeignId('rescheduled_by');
            $t->dropColumn(['rescheduled_at', 'reschedule_count']);
        });
        Schema::dropIfExists('material_return_receipts');
        Schema::dropIfExists('material_return_lines');
        Schema::dropIfExists('material_returns');
        Schema::table('material_transfer_lines', function (Blueprint $t) {
            $t->dropConstrainedForeignId('discrepancy_resolved_by');
            $t->dropColumn([
                'discrepancy_quantity',
                'discrepancy_disposition',
                'discrepancy_reason',
                'discrepancy_proof_path',
                'discrepancy_resolved_at',
            ]);
        });
        Schema::table('material_requirements', function (Blueprint $t) {
            $t->dropColumn('transit_loss');
        });
    }
};
