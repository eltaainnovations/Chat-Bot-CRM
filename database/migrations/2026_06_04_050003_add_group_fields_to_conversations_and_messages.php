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
        // ── conversations ──────────────────────────────────────────────
        Schema::table('conversations', function (Blueprint $table) {
            $table->boolean('is_group')
                  ->default(false)
                  ->after('visibility_mode')
                  ->comment('true = WhatsApp group conversation');
 
            $table->string('group_jid')
                  ->nullable()
                  ->after('is_group')
                  ->comment('Full @g.us JID for the group, e.g. 120363123456789@g.us');
 
            $table->string('group_name')
                  ->nullable()
                  ->after('group_jid')
                  ->comment('Human-readable WhatsApp group name');
 
            // Allow quick lookup of a group conversation by its JID
            $table->index('group_jid', 'idx_conversations_group_jid');
        });
        // ── messages ───────────────────────────────────────────────────
        Schema::table('messages', function (Blueprint $table) {
            $table->string('group_sender_phone')
                  ->nullable()
                  ->after('is_internal')
                  ->comment('Phone of the individual who sent this group message');
 
            $table->string('group_sender_name')
                  ->nullable()
                  ->after('group_sender_phone')
                  ->comment('Display name of the individual group message sender');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['group_sender_phone', 'group_sender_name']);
        });
 
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropIndex('idx_conversations_group_jid');
            $table->dropColumn(['is_group', 'group_jid', 'group_name']);
        });
    }
};
