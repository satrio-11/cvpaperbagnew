<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_lines', fn (Blueprint $t) => $t->boolean('active')->default(true)->index());
        Schema::create('order_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained();
            $t->json('proposal');
            $t->text('reason');
            $t->string('status')->default('pending');
            $t->text('decision_reason')->nullable();
            $t->foreignId('requested_by')->constrained('users');
            $t->foreignId('decided_by')->nullable()->constrained('users');
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });
        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $event) {
                DB::unprepared('CREATE TRIGGER items_guard_'.strtolower($event)." BEFORE $event ON items WHEN NEW.stock < 0 OR NEW.reserved < 0 OR ROUND(NEW.stock - NEW.reserved,3) < 0 BEGIN SELECT RAISE(ABORT, 'Invalid physical stock or reservation'); END");
            }
        } else {
            DB::statement('ALTER TABLE items ADD CONSTRAINT items_stock_guard CHECK (stock >= 0 AND reserved >= 0 AND stock >= reserved)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS items_guard_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS items_guard_update');
        }
        Schema::dropIfExists('order_revisions');
        Schema::table('order_lines', fn (Blueprint $t) => $t->dropColumn('active'));
    }
};
