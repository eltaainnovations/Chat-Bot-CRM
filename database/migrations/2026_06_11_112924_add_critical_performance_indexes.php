<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRITICAL PERFORMANCE INDEXES
 *
 * Without these, every chat open does a full table scan on messages.
 * With 10k+ messages this takes seconds. With indexes it takes <5ms.
 *
 * messages.conversation_id        — used on EVERY chat open (WHERE conversation_id = ?)
 * messages.conversation_id+id     — composite for ordered fetch (WHERE ... ORDER BY id)
 * messages.first_viewed_by        — used in markMessagesAsViewed UPDATE
 * conversations.updated_at        — used for ORDER BY updated_at DESC on sidebar list
 * conversations.status            — used for WHERE status = 'Open' filter
 * conversations.contact_id        — used for eager-loaded contact relation + search
 * conversations.claimed_by        — used in assignment filter WHERE claimed_by = ?
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            // The single most important index — every chat open queries this
            if (!Schema::hasIndex('messages', 'idx_messages_conv_id'))
                $table->index('conversation_id', 'idx_messages_conv_id');

            // Composite for ORDER BY id (fetching messages in order)
            if (!Schema::hasIndex('messages', 'idx_messages_conv_id_asc'))
                $table->index(['conversation_id', 'id'], 'idx_messages_conv_id_asc');

            // Used in markMessagesAsViewed UPDATE query
            if (!Schema::hasIndex('messages', 'idx_messages_first_viewed'))
                $table->index(['conversation_id', 'first_viewed_by'], 'idx_messages_first_viewed');
        });

        Schema::table('conversations', function (Blueprint $table) {
            // Sidebar list ORDER BY updated_at DESC
            if (!Schema::hasIndex('conversations', 'idx_conv_updated_at'))
                $table->index('updated_at', 'idx_conv_updated_at');

            // Status filter (Open/Closed tabs)
            if (!Schema::hasIndex('conversations', 'idx_conv_status'))
                $table->index('status', 'idx_conv_status');

            // Contact relation + search by contact
            if (!Schema::hasIndex('conversations', 'idx_conv_contact_id'))
                $table->index('contact_id', 'idx_conv_contact_id');

            // Assignment filter WHERE claimed_by = ?
            if (!Schema::hasIndex('conversations', 'idx_conv_claimed_by'))
                $table->index('claimed_by', 'idx_conv_claimed_by');

            // Composite for the common sidebar query pattern
            if (!Schema::hasIndex('conversations', 'idx_conv_status_updated'))
                $table->index(['status', 'updated_at'], 'idx_conv_status_updated');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            if (Schema::hasIndex('messages', 'idx_messages_conv_id'))
                $table->dropIndex('idx_messages_conv_id');
            if (Schema::hasIndex('messages', 'idx_messages_conv_id_asc'))
                $table->dropIndex('idx_messages_conv_id_asc');
            if (Schema::hasIndex('messages', 'idx_messages_first_viewed'))
                $table->dropIndex('idx_messages_first_viewed');
        });

        Schema::table('conversations', function (Blueprint $table) {
            if (Schema::hasIndex('conversations', 'idx_conv_updated_at'))
                $table->dropIndex('idx_conv_updated_at');
            if (Schema::hasIndex('conversations', 'idx_conv_status'))
                $table->dropIndex('idx_conv_status');
            if (Schema::hasIndex('conversations', 'idx_conv_contact_id'))
                $table->dropIndex('idx_conv_contact_id');
            if (Schema::hasIndex('conversations', 'idx_conv_claimed_by'))
                $table->dropIndex('idx_conv_claimed_by');
            if (Schema::hasIndex('conversations', 'idx_conv_status_updated'))
                $table->dropIndex('idx_conv_status_updated');
        });
    }
};