<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PERFORMANCE: Index on conversation_user.user_id
 *
 * The visibleTo() scope for team members runs:
 *   WHERE EXISTS (SELECT 1 FROM conversation_user WHERE user_id = ? AND conversation_id = conversations.id)
 *
 * The existing unique(['conversation_id','user_id']) index is a (conv_id, user_id) composite —
 * MySQL can use it for lookups by conv_id but NOT efficiently for lookups by user_id alone.
 * Every conversation list load for a team member was doing a near-full scan of this table.
 *
 * Adding a plain index on user_id makes the subquery instant (<1ms).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversation_user', function (Blueprint $table) {
            if (! Schema::hasIndex('conversation_user', 'idx_conv_user_user_id')) {
                $table->index('user_id', 'idx_conv_user_user_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('conversation_user', function (Blueprint $table) {
            if (Schema::hasIndex('conversation_user', 'idx_conv_user_user_id')) {
                $table->dropIndex('idx_conv_user_user_id');
            }
        });
    }
};