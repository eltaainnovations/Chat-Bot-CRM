<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            if (!Schema::hasIndex('conversations', 'conversations_status_updated_at_index'))
                $table->index(['status', 'updated_at']);
            if (!Schema::hasIndex('conversations', 'conversations_claimed_by_status_index'))
                $table->index(['claimed_by', 'status']);
            if (!Schema::hasIndex('conversations', 'conversations_visibility_mode_index'))
                $table->index('visibility_mode');
            if (!Schema::hasIndex('conversations', 'conversations_contact_id_index'))
                $table->index('contact_id');
        });

        Schema::table('messages', function (Blueprint $table) {
            if (!Schema::hasIndex('messages', 'messages_conversation_id_created_at_index'))
                $table->index(['conversation_id', 'created_at']);
            if (!Schema::hasIndex('messages', 'messages_sender_id_index'))
                $table->index('sender_id');
            if (!Schema::hasIndex('messages', 'messages_status_index'))
                $table->index('status');
        });

        Schema::table('contacts', function (Blueprint $table) {
            if (!Schema::hasIndex('contacts', 'contacts_phone_index'))
                $table->index('phone');
            if (!Schema::hasIndex('contacts', 'contacts_name_index'))
                $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            if (Schema::hasIndex('conversations', 'conversations_status_updated_at_index'))
                $table->dropIndex('conversations_status_updated_at_index');
            if (Schema::hasIndex('conversations', 'conversations_claimed_by_status_index'))
                $table->dropIndex('conversations_claimed_by_status_index');
            if (Schema::hasIndex('conversations', 'conversations_visibility_mode_index'))
                $table->dropIndex('conversations_visibility_mode_index');
            if (Schema::hasIndex('conversations', 'conversations_contact_id_index'))
                $table->dropIndex('conversations_contact_id_index');
        });

        Schema::table('messages', function (Blueprint $table) {
            if (Schema::hasIndex('messages', 'messages_conversation_id_created_at_index'))
                $table->dropIndex('messages_conversation_id_created_at_index');
            if (Schema::hasIndex('messages', 'messages_sender_id_index'))
                $table->dropIndex('messages_sender_id_index');
            if (Schema::hasIndex('messages', 'messages_status_index'))
                $table->dropIndex('messages_status_index');
        });

        Schema::table('contacts', function (Blueprint $table) {
            if (Schema::hasIndex('contacts', 'contacts_phone_index'))
                $table->dropIndex('contacts_phone_index');
            if (Schema::hasIndex('contacts', 'contacts_name_index'))
                $table->dropIndex('contacts_name_index');
        });
    }
};