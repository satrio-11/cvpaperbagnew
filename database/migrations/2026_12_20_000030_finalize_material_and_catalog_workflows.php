<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->boolean('active')->default(true);
            $table->string('photo_path')->nullable();
            $table->timestamp('bom_updated_at')->nullable();
        });
        Schema::table('work_orders', function (Blueprint $table) {
            $table->foreignId('bom_item_id')->nullable()->constrained('items');
            $table->unsignedInteger('replacement_quantity')->default(0);
        });
        Schema::table('material_requirements', function (Blueprint $table) {
            $table->decimal('initial_quantity', 14, 3)->nullable();
            $table->decimal('standard_quantity', 14, 3)->nullable();
        });
        Schema::create('material_additions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_requirement_id')->constrained();
            $table->foreignId('stage_id')->constrained();
            $table->foreignId('qc_submission_id')->nullable()->constrained();
            $table->decimal('quantity', 14, 3);
            $table->decimal('issued', 14, 3)->default(0);
            $table->string('reason', 40);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });
        Schema::table('purchase_receipts', function (Blueprint $table) {
            $table->string('reference')->nullable()->change();
            $table->text('notes')->nullable()->change();
            $table->text('rejection_reason')->nullable();
            $table->string('proof_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_receipts', function (Blueprint $table) {
            $table->dropColumn(['rejection_reason', 'proof_path']);
        });
        DB::table('purchase_receipts')->whereNull('reference')->update(['reference' => '']);
        DB::table('purchase_receipts')->whereNull('notes')->update(['notes' => '']);
        Schema::table('purchase_receipts', function (Blueprint $table) {
            $table->string('reference')->nullable(false)->change();
            $table->text('notes')->nullable(false)->change();
        });
        Schema::dropIfExists('material_additions');
        Schema::table('material_requirements', fn (Blueprint $table) => $table->dropColumn(['initial_quantity', 'standard_quantity']));
        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bom_item_id');
            $table->dropColumn('replacement_quantity');
        });
        Schema::table('items', fn (Blueprint $table) => $table->dropColumn(['active', 'photo_path', 'bom_updated_at']));
    }
};
