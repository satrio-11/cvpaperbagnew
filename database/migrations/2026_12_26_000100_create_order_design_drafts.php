<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_design_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('path');
            $table->string('origin', 20);
            $table->date('estimated_start')->nullable();
            $table->date('estimated_end')->nullable();
            $table->text('materials_note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['order_id', 'version']);
        });
        Schema::table('agreements', function (Blueprint $table) {
            $table->timestamp('proof_reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agreements', fn (Blueprint $table) => $table->dropColumn('proof_reviewed_at'));
        Schema::dropIfExists('order_design_drafts');
    }
};
