<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds reconnect-sync tracking columns to whatsapp_disconnect_log.
 *
 * last_synced_message_id  — the DB primary-key id of the last Message row
 *                           that was stored before this disconnect.  Used as
 *                           the primary checkpoint on reconnect.
 *
 * last_synced_whatsapp_id — the GoWA whatsapp_id string of that same message.
 *                           Used to filter the /chat/messages response so we
 *                           only import messages that arrived after it.
 *
 * last_synced_at          — created_at of that message, kept as a human-
 *                           readable timestamp and as a fallback window when
 *                           whatsapp_id comparison is not available.
 *
 * reconnect_synced_at     — filled in once the post-reconnect import job
 *                           completes successfully.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_disconnect_log', function (Blueprint $table) {
            $table->unsignedBigInteger('last_synced_message_id')
                  ->nullable()
                  ->after('connected_phone')
                  ->comment('DB id of the last Message row stored before disconnect');

            $table->string('last_synced_whatsapp_id')
                  ->nullable()
                  ->after('last_synced_message_id')
                  ->comment('GoWA whatsapp_id of the last stored message before disconnect');

            $table->timestamp('last_synced_at')
                  ->nullable()
                  ->after('last_synced_whatsapp_id')
                  ->comment('created_at of the last stored message before disconnect');

            $table->timestamp('reconnect_synced_at')
                  ->nullable()
                  ->after('last_synced_at')
                  ->comment('When the post-reconnect gap-fill job finished');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_disconnect_log', function (Blueprint $table) {
            $table->dropColumn([
                'last_synced_message_id',
                'last_synced_whatsapp_id',
                'last_synced_at',
                'reconnect_synced_at',
            ]);
        });
    }
};