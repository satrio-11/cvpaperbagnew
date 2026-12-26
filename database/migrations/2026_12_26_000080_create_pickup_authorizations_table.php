<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pickup_authorizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('number')->unique();
            $table->unsignedInteger('order_version');
            $table->string('recipient', 150);
            $table->string('location', 500);
            $table->json('lines');
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'order_version', 'voided_at']);
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->foreignId('pickup_authorization_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pickup_authorization_id');
        });
        Schema::dropIfExists('pickup_authorizations');
    }
};
