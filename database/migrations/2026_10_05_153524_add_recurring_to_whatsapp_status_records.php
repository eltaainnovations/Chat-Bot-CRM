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
        Schema::table('whatsapp_status_records', function (Blueprint $table) {
            $table->boolean('is_recurring')->default(false);
            $table->timestamp('last_reposted_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('whatsapp_status_records', function (Blueprint $table) {
            $table->dropColumn(['is_recurring', 'last_reposted_at']);
        });
    }
};
