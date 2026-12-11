<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stores in-app notifications for template status changes.
 * Used by the notification bell in the CRM header.
 * Admins see alerts like "Template 'Order Confirmation' was approved."
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('template_notifications', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('user_id');                  // recipient (admin/super admin)
            $table->bigInteger('template_id')->nullable();  // related template
            $table->string('type');                         // APPROVED | REJECTED | PAUSED | DISABLED | PENDING | QUALITY_CHANGE
            $table->string('title');                        // short heading
            $table->text('message');                        // full notification body
            $table->string('old_status')->nullable();
            $table->string('new_status')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_read', 'created_at']);
            $table->index(['template_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('template_notifications');
    }
};