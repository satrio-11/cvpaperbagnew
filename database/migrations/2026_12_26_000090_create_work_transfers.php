<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', fn (Blueprint $table) => $table->boolean('two_party_handover')->default(false));
        Schema::create('work_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('work_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('material_requirement_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('material_addition_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('kind', 12);
            $table->decimal('quantity', 14, 3);
            $table->decimal('received', 14, 3)->default(0);
            $table->decimal('resolved', 14, 3)->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['work_order_id', 'kind']);
        });

        Schema::create('work_transfer_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_transfer_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 16);
            $table->decimal('quantity', 14, 3);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_transfer_events');
        Schema::dropIfExists('work_transfers');
        Schema::table('work_orders', fn (Blueprint $table) => $table->dropColumn('two_party_handover'));
    }
};
