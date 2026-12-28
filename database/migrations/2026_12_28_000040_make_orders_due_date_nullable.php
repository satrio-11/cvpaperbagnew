<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->date('due_date')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('orders')->whereNull('due_date')->update(['due_date' => DB::raw('DATE(created_at)')]);
        Schema::table('orders', function (Blueprint $table) {
            $table->date('due_date')->nullable(false)->change();
        });
    }
};
