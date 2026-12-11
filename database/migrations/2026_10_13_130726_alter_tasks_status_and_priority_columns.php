<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->string('priority', 50)->default('medium')->change();
            $table->string('status', 50)->default('pending')->change();
            $table->string('type', 100)->default('follow_up')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->enum('priority', ['urgent', 'high', 'normal', 'low'])->default('normal')->change();
            $table->enum('status', ['todo', 'in_progress', 'completed', 'cancelled'])->default('todo')->change();
        });
    }
};
