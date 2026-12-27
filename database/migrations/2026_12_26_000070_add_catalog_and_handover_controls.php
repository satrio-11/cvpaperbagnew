<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $t) {
            $t->string('catalog_source_id')->nullable()->unique();
            $t->json('catalog_metadata')->nullable();
            $t->unsignedBigInteger('catalog_price')->nullable();
            $t->timestamp('stock_verified_at')->nullable();
            $t->timestamp('price_verified_at')->nullable();
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->string('draft_design_path')->nullable();
        });
        Schema::table('shipments', function (Blueprint $t) {
            // Historical handovers retain their recorded facts; no fabricated evidence.
            $t->boolean('requires_receipt')->default(false);
        });
        Schema::table('work_orders', function (Blueprint $t) {
            // New work orders opt in explicitly. Legacy records require separate review.
            $t->boolean('requires_material_receipt')->default(false);
        });
        Schema::create('material_transfers', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('work_order_id')->constrained();
            $t->foreignId('created_by')->constrained('users');
            $t->foreignId('issued_by')->nullable()->constrained('users');
            $t->timestamp('issued_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('material_transfer_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('material_transfer_id')->constrained();
            $t->foreignId('material_requirement_id')->constrained();
            $t->foreignId('material_addition_id')->nullable()->constrained();
            $t->decimal('quantity', 14, 3);
            $t->timestamps();
        });
        Schema::create('material_transfer_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('material_transfer_line_id')->constrained();
            $t->decimal('quantity', 14, 3);
            $t->foreignId('received_by')->constrained('users');
            $t->text('notes');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_transfer_receipts');
        Schema::dropIfExists('material_transfer_lines');
        Schema::dropIfExists('material_transfers');
        Schema::table('work_orders', fn (Blueprint $t) => $t->dropColumn('requires_material_receipt'));
        Schema::table('shipments', fn (Blueprint $t) => $t->dropColumn('requires_receipt'));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('draft_design_path'));
        Schema::table('items', function (Blueprint $t) {
            $t->dropUnique(['catalog_source_id']);
            $t->dropColumn(['catalog_source_id', 'catalog_metadata', 'catalog_price', 'stock_verified_at', 'price_verified_at']);
        });
    }
};
