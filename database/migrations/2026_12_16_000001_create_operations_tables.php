<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role')->default('sales')->index();
            $t->boolean('active')->default(true);
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value');
        });
        foreach (['customers', 'suppliers'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->string('name');
                $t->string('phone')->nullable();
                $t->text('address')->nullable();
                $t->text('notes')->nullable();
                $t->timestamps();
            });
        }
        Schema::create('items', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name');
            $t->string('kind')->index();
            $t->string('unit')->default('pcs');
            $t->string('material')->nullable();
            $t->string('dimensions')->nullable();
            $t->string('color')->default('kraft');
            $t->unsignedBigInteger('price')->default(0);
            $t->decimal('stock', 14, 3)->default(0);
            $t->decimal('reserved', 14, 3)->default(0);
            $t->decimal('minimum', 14, 3)->default(0);
            $t->decimal('target', 14, 3)->default(0);
            $t->string('location')->default('Gudang utama');
            $t->foreignId('supplier_id')->nullable()->constrained();
            $t->timestamps();
        });
        Schema::create('boms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained();
            $t->foreignId('material_id')->constrained('items');
            $t->decimal('per_unit', 12, 5);
            $t->unique(['item_id', 'material_id']);
        });
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->string('type')->index();
            $t->foreignId('customer_id')->constrained();
            $t->string('customer_name');
            $t->text('address');
            $t->string('delivery_method');
            $t->string('title');
            $t->string('status')->default('draft')->index();
            $t->date('due_date');
            $t->unsignedBigInteger('total');
            $t->unsignedTinyInteger('deposit_percent')->default(50);
            $t->json('specification')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->text('notes')->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps();
        });
        Schema::create('order_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained();
            $t->foreignId('item_id')->constrained();
            $t->string('name');
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_price');
            $t->unsignedInteger('delivered')->default(0);
            $t->timestamps();
        });
        Schema::create('agreements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained();
            $t->unsignedInteger('version');
            $t->json('snapshot');
            $t->string('channel');
            $t->string('contact');
            $t->timestamp('agreed_at');
            $t->string('proof_path');
            $t->string('design_path');
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps();
            $t->unique(['order_id', 'version']);
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained();
            $t->string('kind')->default('receipt');
            $t->unsignedBigInteger('amount');
            $t->string('method');
            $t->string('reference');
            $t->string('proof_path')->nullable();
            $t->string('status')->default('pending')->index();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->constrained('users');
            $t->foreignId('verified_by')->nullable()->constrained('users');
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
        });
        Schema::create('reservations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_line_id')->unique()->constrained();
            $t->foreignId('item_id')->constrained();
            $t->decimal('quantity', 14, 3);
            $t->timestamps();
        });
        Schema::create('production_requests', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->string('type');
            $t->foreignId('order_line_id')->nullable()->unique()->constrained();
            $t->foreignId('item_id')->constrained();
            $t->unsignedInteger('quantity');
            $t->date('due_date');
            $t->text('reason')->nullable();
            $t->timestamps();
        });
        Schema::create('work_orders', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('production_request_id')->constrained();
            $t->foreignId('agreement_id')->nullable()->constrained();
            $t->unsignedInteger('quantity');
            $t->foreignId('operator_id')->constrained('users');
            $t->date('start_date');
            $t->date('due_date');
            $t->string('status')->default('materials')->index();
            $t->string('priority')->default('normal');
            $t->text('quality_standard');
            $t->unsignedInteger('received')->default(0);
            $t->text('closing_reason')->nullable();
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps();
        });
        Schema::create('material_requirements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('work_order_id')->constrained();
            $t->foreignId('item_id')->constrained();
            $t->decimal('quantity', 14, 3);
            $t->decimal('issued', 14, 3)->default(0);
            $t->decimal('returned', 14, 3)->default(0);
            $t->decimal('consumed', 14, 3)->default(0);
            $t->decimal('waste', 14, 3)->default(0);
            $t->timestamps();
            $t->unique(['work_order_id', 'item_id']);
        });
        Schema::create('stages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('work_order_id')->constrained();
            $t->string('name');
            $t->unsignedInteger('position');
            $t->boolean('is_final')->default(false);
            $t->timestamp('started_at')->nullable();
            $t->text('obstacle')->nullable();
            $t->timestamps();
            $t->unique(['work_order_id', 'position']);
        });
        Schema::create('qc_submissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stage_id')->constrained();
            $t->foreignId('parent_id')->nullable()->constrained('qc_submissions');
            $t->unsignedInteger('quantity');
            $t->unsignedInteger('reviewed')->default(0);
            $t->unsignedInteger('passed')->default(0);
            $t->unsignedInteger('failed')->default(0);
            $t->unsignedInteger('scrapped')->default(0);
            $t->unsignedInteger('scrap_proposed')->default(0);
            $t->text('notes')->nullable();
            $t->foreignId('submitted_by')->constrained('users');
            $t->timestamps();
        });
        Schema::create('qc_inspections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('qc_submission_id')->constrained();
            $t->unsignedInteger('passed');
            $t->unsignedInteger('failed');
            $t->string('defect')->nullable();
            $t->string('cause')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('inspected_by')->constrained('users');
            $t->timestamps();
        });
        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('supplier_id')->constrained();
            $t->foreignId('work_order_id')->nullable()->constrained();
            $t->date('expected_date');
            $t->string('status')->default('ordered');
            $t->unsignedBigInteger('total');
            $t->text('reason');
            $t->text('closing_reason')->nullable();
            $t->string('channel')->default('WhatsApp');
            $t->timestamp('sent_at')->nullable();
            $t->foreignId('created_by')->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('purchase_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained();
            $t->foreignId('item_id')->constrained();
            $t->decimal('quantity', 14, 3);
            $t->unsignedBigInteger('unit_price');
            $t->decimal('accepted', 14, 3)->default(0);
            $t->timestamps();
        });
        Schema::create('purchase_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_line_id')->constrained();
            $t->string('reference');
            $t->decimal('accepted', 14, 3);
            $t->decimal('rejected', 14, 3);
            $t->decimal('returned', 14, 3)->default(0);
            $t->text('notes');
            $t->foreignId('received_by')->constrained('users');
            $t->timestamps();
        });
        Schema::create('shipments', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('order_id')->constrained();
            $t->string('recipient');
            $t->string('reference')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps();
        });
        Schema::create('shipment_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shipment_id')->constrained();
            $t->foreignId('order_line_id')->constrained();
            $t->unsignedInteger('quantity');
            $t->unsignedInteger('returned')->default(0);
        });
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained();
            $t->decimal('quantity', 14, 3);
            $t->decimal('balance_after', 14, 3);
            $t->string('type')->index();
            $t->string('reference');
            $t->string('operation_key')->unique();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps();
        });
        Schema::create('operations', function (Blueprint $t) {
            $t->uuid('token')->primary();
            $t->string('scope');
            $t->foreignId('user_id')->constrained();
            $t->unsignedBigInteger('result_id')->nullable();
            $t->timestamps();
        });
        Schema::create('audit_events', function (Blueprint $t) {
            $t->id();
            $t->string('subject_type');
            $t->unsignedBigInteger('subject_id');
            $t->string('action');
            $t->json('data')->nullable();
            $t->foreignId('user_id')->constrained();
            $t->timestamps();
            $t->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_events', 'operations', 'stock_movements', 'shipment_lines', 'shipments', 'purchase_receipts', 'purchase_lines', 'purchase_orders', 'qc_inspections', 'qc_submissions', 'stages', 'material_requirements', 'work_orders', 'production_requests', 'reservations', 'payments', 'agreements', 'order_lines', 'orders', 'boms', 'items', 'suppliers', 'customers', 'settings'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['role', 'active']));
    }
};
