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
        if (!Schema::hasTable('tickets')) {
            Schema::create('tickets', function (Blueprint $table) {
                $table->id();
                $table->string('ticket_number', 50)->unique();
                $table->string('subject', 255);
                $table->text('description')->nullable();

                $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
                $table->foreignId('message_id')->nullable()->constrained('messages')->nullOnDelete();
                $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();

                $table->enum('priority', ['high', 'medium', 'low'])->default('medium');
                $table->enum('status', ['open', 'in_progress', 'resolved', 'closed'])->default('open');
                $table->string('category', 100)->default('Support');
                $table->text('internal_notes')->nullable();
                $table->text('resolution_notes')->nullable();

                $table->dateTime('due_at')->nullable();
                $table->dateTime('resolved_at')->nullable();
                $table->dateTime('closed_at')->nullable();

                $table->timestamps();
                $table->softDeletes();

                $table->index(['status', 'priority']);
                $table->index('assigned_to');
                $table->index('conversation_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
