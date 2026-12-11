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
        if (!Schema::hasTable('tasks')) {
            Schema::create('tasks', function (Blueprint $table) {
                $table->id();
                $table->string('title', 255);
                $table->text('description')->nullable();

                // Links
                $table->foreignId('conversation_id')->nullable()->constrained('conversations')->cascadeOnDelete();
                $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();

                // Attributes
                $table->enum('priority', ['urgent', 'high', 'normal', 'low'])->default('normal');
                $table->enum('status', ['todo', 'in_progress', 'completed', 'cancelled'])->default('todo');
                $table->string('type', 100)->default('Follow-up'); // 'Follow-up', 'Call', 'Quotation', 'Meeting', 'General'

                // Scheduling & Completion
                $table->dateTime('due_at')->nullable();
                $table->dateTime('completed_at')->nullable();
                $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();

                // Checklist / Subtasks
                $table->json('subtasks')->nullable();

                $table->timestamps();
                $table->softDeletes();

                // Indexes for performance
                $table->index(['status', 'priority']);
                $table->index('assigned_to');
                $table->index('due_at');
                $table->index('conversation_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
