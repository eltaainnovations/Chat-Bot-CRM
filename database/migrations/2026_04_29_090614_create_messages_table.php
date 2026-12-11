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
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
        	$table->bigInteger('conversation_id');
        	$table->bigInteger('sender_id');
        	$table->text('body')->nullable();
        	$table->string('whatsapp_id')->nullable()->unique(); 
        	$table->string('media_id')->nullable();
        	$table->string('type')->default('text');
        	$table->boolean('is_internal')->default(false);
        	$table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
