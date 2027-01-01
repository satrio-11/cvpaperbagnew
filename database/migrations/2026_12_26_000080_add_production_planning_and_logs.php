<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->boolean('requires_schedule')->default(false));
        Schema::create('schedule_resources', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->text('notes');
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        DB::table('schedule_resources')->insert(['name' => 'Antrean produksi utama',
            'notes' => 'Perencanaan manual satu antrean eksklusif. Kepala Produksi perlu memvalidasi slot dan kapasitas aktual; bukan kapasitas mesin terukur.',
            'created_at' => now(), 'updated_at' => now()]);
        Schema::create('schedule_slots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('schedule_resource_id')->constrained();
            $t->foreignId('order_id')->nullable()->constrained();
            $t->unsignedInteger('order_version')->nullable();
            $t->foreignId('production_request_id')->nullable()->constrained();
            $t->foreignId('work_order_id')->nullable()->unique()->constrained();
            $t->date('start_date');
            $t->date('end_date');
            $t->date('material_due_date');
            $t->string('status')->default('tentative');
            $t->timestamp('expires_at')->nullable();
            $t->foreignId('created_by')->constrained('users');
            $t->foreignId('confirmed_by')->nullable()->constrained('users');
            $t->text('reason');
            $t->timestamps();
            $t->index(['schedule_resource_id', 'start_date', 'end_date']);
        });
        Schema::create('production_daily_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stage_id')->constrained();
            $t->foreignId('operator_id')->constrained('users');
            $t->date('work_date');
            $t->unsignedInteger('target');
            $t->unsignedInteger('quantity');
            $t->timestamp('started_at');
            $t->timestamp('finished_at');
            $t->text('notes');
            $t->timestamps();
        });
        Schema::create('production_log_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('production_daily_log_id')->constrained();
            $t->foreignId('qc_submission_id')->constrained();
            $t->unsignedInteger('quantity');
            $t->unique(['production_daily_log_id', 'qc_submission_id'], 'prod_log_alloc_log_qc_uniq');
        });
        Schema::create('output_handovers', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('work_order_id')->constrained();
            $t->unsignedInteger('quantity');
            $t->foreignId('created_by')->constrained('users');
            $t->text('notes');
            $t->timestamps();
        });
        Schema::create('output_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('output_handover_id')->constrained();
            $t->unsignedInteger('quantity');
            $t->foreignId('received_by')->constrained('users');
            $t->text('notes');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['output_receipts', 'output_handovers', 'production_log_allocations', 'production_daily_logs', 'schedule_slots', 'schedule_resources'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('requires_schedule'));
    }
};
