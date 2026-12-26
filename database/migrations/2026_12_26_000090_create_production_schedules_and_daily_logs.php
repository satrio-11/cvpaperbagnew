<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('work_order_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('production_request_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('title', 180);
            $t->string('schedule_type', 24)->default('custom');
            $t->string('status', 24)->default('planned')->index();
            $t->date('planned_start');
            $t->date('planned_end');
            $t->date('material_due_date')->nullable();
            $t->text('reschedule_reason')->nullable();
            $t->foreignId('updated_by')->constrained('users');
            $t->timestamps();
        });

        Schema::create('stage_daily_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stage_id')->constrained()->cascadeOnDelete();
            $t->foreignId('operator_id')->constrained('users');
            $t->date('log_date');
            $t->string('start_time', 8);
            $t->string('end_time', 8);
            $t->unsignedInteger('output_quantity');
            $t->text('obstacle')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_daily_logs');
        Schema::dropIfExists('production_schedules');
    }
};
