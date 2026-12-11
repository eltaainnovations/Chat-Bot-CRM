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
        Schema::create('whatsapp_disconnect_log', function (Blueprint $table) {
            $table->id();
                $table->string('device_id')->nullable()->comment('The GoWA device JID that was disconnected');
                $table->string('connected_phone')->nullable()->comment('Human-readable phone number');
                $table->string('logout_http_status')->nullable()->comment('HTTP status from GoWA /app/logout');
                $table->string('delete_device_http_status')->nullable()->comment('HTTP status from GoWA DELETE /devices/{id}');
                $table->unsignedBigInteger('disconnected_by')->nullable()->comment('User ID who triggered the disconnect');
                $table->foreign('disconnected_by')->references('id')->on('users')->nullOnDelete();
                $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_disconnect_log');
    }
};
