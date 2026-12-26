<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $t) {
            $t->string('category', 60)->nullable()->index();
            $t->decimal('weight_kg', 8, 3)->nullable();
            $t->unsignedBigInteger('cost_price')->default(0);
            $t->string('verification_status', 24)->default('verified')->index();
            $t->string('source_url', 255)->nullable();
        });

        Schema::table('orders', function (Blueprint $t) {
            $t->string('pickup_code', 40)->nullable()->unique();
            $t->foreignId('pickup_authorized_by')->nullable()->constrained('users');
            $t->timestamp('pickup_authorized_at')->nullable();
            $t->string('pickup_delegate_name', 150)->nullable();
            $t->string('pickup_delegate_contact', 100)->nullable();
            $t->text('pickup_notes')->nullable();
        });

        Schema::table('shipments', function (Blueprint $t) {
            $t->string('pickup_collector_name', 150)->nullable();
            $t->string('pickup_collector_contact', 100)->nullable();
            $t->timestamp('pickup_handover_at')->nullable();
            $t->string('pickup_proof_path', 255)->nullable();
            $t->text('pickup_handover_notes')->nullable();
            $t->foreignId('pickup_confirmed_by')->nullable()->constrained('users');
            $t->timestamp('failed_at')->nullable();
            $t->text('failure_reason')->nullable();
            $t->foreignId('failed_by')->nullable()->constrained('users');
        });

        Schema::table('agreements', function (Blueprint $t) {
            $t->string('document_number', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agreements', function (Blueprint $t) {
            $t->dropColumn('document_number');
        });

        Schema::table('shipments', function (Blueprint $t) {
            $t->dropForeign(['pickup_confirmed_by']);
            $t->dropForeign(['failed_by']);
            $t->dropColumn([
                'pickup_collector_name', 'pickup_collector_contact', 'pickup_handover_at',
                'pickup_proof_path', 'pickup_handover_notes', 'pickup_confirmed_by',
                'failed_at', 'failure_reason', 'failed_by',
            ]);
        });

        Schema::table('orders', function (Blueprint $t) {
            $t->dropForeign(['pickup_authorized_by']);
            $t->dropColumn([
                'pickup_code', 'pickup_authorized_by', 'pickup_authorized_at',
                'pickup_delegate_name', 'pickup_delegate_contact', 'pickup_notes',
            ]);
        });

        Schema::table('items', function (Blueprint $t) {
            $t->dropColumn(['category', 'weight_kg', 'cost_price', 'verification_status', 'source_url']);
        });
    }
};
