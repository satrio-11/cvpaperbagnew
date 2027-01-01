<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedule_resources', function (Blueprint $t) {
            if (! Schema::hasColumn('schedule_resources', 'daily_capacity')) {
                $t->unsignedInteger('daily_capacity')->default(1000)->after('notes');
            }
            if (! Schema::hasColumn('schedule_resources', 'overtime_limit')) {
                $t->unsignedInteger('overtime_limit')->default(200)->after('daily_capacity');
            }
            if (! Schema::hasColumn('schedule_resources', 'work_days')) {
                $t->json('work_days')->nullable()->after('overtime_limit');
            }
            if (! Schema::hasColumn('schedule_resources', 'category_capacities')) {
                $t->json('category_capacities')->nullable()->after('work_days');
            }
        });

        DB::table('schedule_resources')->whereNull('work_days')->update([
            'work_days' => json_encode([1, 2, 3, 4, 5, 6]),
            'category_capacities' => json_encode([
                'paperbag' => 1000,
                'box' => 600,
                'spunbond' => 800,
            ]),
        ]);

        if (! Schema::hasTable('schedule_allocations')) {
            Schema::create('schedule_allocations', function (Blueprint $t) {
                $t->id();
                $t->foreignId('schedule_slot_id')->constrained('schedule_slots')->cascadeOnDelete();
                $t->foreignId('work_order_id')->nullable()->constrained('work_orders')->nullOnDelete();
                $t->date('work_date');
                $t->string('category', 32)->default('paperbag');
                $t->unsignedInteger('normal_qty')->default(0);
                $t->unsignedInteger('overtime_qty')->default(0);
                $t->unsignedInteger('quantity')->default(0);
                $t->unsignedInteger('completed_qty')->default(0);
                $t->string('notes', 255)->nullable();
                $t->timestamps();
                $t->unique(['schedule_slot_id', 'work_date']);
                $t->index(['work_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_allocations');

        Schema::table('schedule_resources', function (Blueprint $t) {
            foreach (['category_capacities', 'work_days', 'overtime_limit', 'daily_capacity'] as $col) {
                if (Schema::hasColumn('schedule_resources', $col)) {
                    $t->dropColumn($col);
                }
            }
        });
    }
};
