<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_template_usages', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('template_id');
            $table->bigInteger('user_id');
            $table->bigInteger('conversation_id')->nullable()->nullOnDelete();
            $table->string('recipient_phone')->nullable();
            $table->string('wa_message_id')->nullable();       // WhatsApp message ID
            $table->enum('delivery_status', ['sent', 'delivered', 'read', 'failed'])->default('sent');
            $table->json('variable_values')->nullable();       // actual values used for variables
            $table->timestamp('sent_at')->useCurrent();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['template_id', 'sent_at']);
            $table->index(['user_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_template_usages');
    }
};