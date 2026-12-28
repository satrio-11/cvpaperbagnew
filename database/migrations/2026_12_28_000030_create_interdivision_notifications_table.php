<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interdivision_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('event_key', 60);
            $t->string('title', 160);
            $t->string('message', 500);
            $t->string('url', 255);
            $t->string('subject_type', 40);
            $t->unsignedBigInteger('subject_id');
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'read_at', 'id'], 'interdiv_notif_user_read_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interdivision_notifications');
    }
};
