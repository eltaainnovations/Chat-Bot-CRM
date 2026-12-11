<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');                          // template name (snake_case)
            $table->string('display_name')->nullable();      // human-readable name
            $table->enum('category', ['MARKETING', 'UTILITY', 'AUTHENTICATION'])->default('UTILITY');
            $table->string('language', 10)->default('en_US');

            // Status from Meta: DRAFT, PENDING, APPROVED, REJECTED, PAUSED, DISABLED
            $table->string('status')->default('DRAFT');
            $table->string('meta_template_id')->nullable();  // ID returned by Meta after submission
            $table->string('quality_score')->nullable();     // GREEN, YELLOW, RED

            // Template components stored as JSON
            $table->json('header')->nullable();              // {type, text|url, example}
            $table->longText('body');                        // body text with {{1}} variables
            $table->json('body_examples')->nullable();       // sample values for variables
            $table->string('footer')->nullable();            // footer text
            $table->json('buttons')->nullable();             // array of button objects

            // Rejection info
            $table->text('rejection_reason')->nullable();

            // Audit
            $table->bigInteger('created_by');
            $table->bigInteger('submitted_by')->nullable()->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();

            $table->softDeletes();
            $table->timestamps();

            $table->index(['status']);
            $table->index(['category']);
            $table->unique(['name', 'language']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_templates');
    }
};