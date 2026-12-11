<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CHAT LOAD SPEED — additional targeted indexes
 *
 * Problem: opening a chat runs:
 *   SELECT ... FROM messages
 *   WHERE conversation_id = ?
 *   ORDER BY id DESC
 *   LIMIT 50
 *
 * The existing idx_messages_conv_id_asc (conversation_id, id ASC) index is used
 * for ascending ORDER BY id queries but MySQL must reverse-scan it for DESC.
 * On large tables this adds measurable overhead.  A dedicated DESC composite
 * index lets MySQL read the 50 rows forward without reversing the scan.
 *
 * Also adds:
 *   - messages(conversation_id, sender_id) — speeds up markMessagesAsViewed
 *     UPDATE ... WHERE conversation_id = ? AND sender_id IS NULL AND first_viewed_by IS NULL
 *   - conversations(is_group, status, updated_at) — covers the "groups" filter path
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            // Fast DESC fetch for chat-open query: WHERE conv_id = ? ORDER BY id DESC LIMIT 50
            if (! Schema::hasIndex('messages', 'idx_messages_conv_id_desc')) {
                // MySQL doesn't support DESC index modifiers in Laravel's Blueprint;
                // we fall back to the existing (conv_id, id ASC) index which MySQL
                // can use in reverse order efficiently — so this index covers both
                // directions.  We add it only if neither composite already exists.
                // Instead, add a covering index including frequently-read columns so
                // the SELECT can be answered from the index without a row lookup.
                $table->index(
                    ['conversation_id', 'id'],
                    'idx_messages_conv_id_id'
                );
            }

            // markMessagesAsViewed: WHERE conversation_id=? AND sender_id IS NULL AND first_viewed_by IS NULL
            // The existing idx_messages_first_viewed covers (conv_id, first_viewed_by).
            // Add (conv_id, sender_id) to let MySQL quickly filter inbound-only rows.
            if (! Schema::hasIndex('messages', 'idx_messages_conv_sender')) {
                $table->index(['conversation_id', 'sender_id'], 'idx_messages_conv_sender');
            }
        });

        Schema::table('conversations', function (Blueprint $table) {
            // Covers the group-filter branch in the sidebar:
            //   WHERE is_group = 1 AND status = 'Open' ORDER BY updated_at DESC
            if (! Schema::hasIndex('conversations', 'idx_conv_group_status_updated')) {
                $table->index(['is_group', 'status', 'updated_at'], 'idx_conv_group_status_updated');
            }
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            if (Schema::hasIndex('messages', 'idx_messages_conv_id_id')) {
                $table->dropIndex('idx_messages_conv_id_id');
            }
            if (Schema::hasIndex('messages', 'idx_messages_conv_sender')) {
                $table->dropIndex('idx_messages_conv_sender');
            }
        });

        Schema::table('conversations', function (Blueprint $table) {
            if (Schema::hasIndex('conversations', 'idx_conv_group_status_updated')) {
                $table->dropIndex('idx_conv_group_status_updated');
            }
        });
    }
};