<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Heal unassigned conversations stuck in 'private' mode: set them to 'shared'
        DB::table('conversations')
            ->where('visibility_mode', 'private')
            ->whereNull('claimed_by')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('conversation_user')
                    ->whereColumn('conversation_user.conversation_id', 'conversations.id');
            })
            ->update(['visibility_mode' => 'shared']);

        // 2. Set currently assigned conversations with 'shared' mode to 'private'
        DB::table('conversations')
            ->where('visibility_mode', 'shared')
            ->whereNotNull('claimed_by')
            ->update(['visibility_mode' => 'private']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No destructive reversal needed
    }
};
