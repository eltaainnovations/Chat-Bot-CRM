<?php

// database/migrations/2026_05_27_000000_add_webhook_tracking_to_messages.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            // Track webhook event ID for idempotency (prevent duplicate processing)
            $table->string('webhook_event_id')->nullable()->unique()->after('whatsapp_id');

            // Timestamps for delivery and read receipts
            $table->timestamp('delivered_at')->nullable()->after('status');
            $table->timestamp('read_at')->nullable()->after('delivered_at');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropUnique(['webhook_event_id']);
            $table->dropColumn(['webhook_event_id', 'delivered_at', 'read_at']);
        });
    }
};