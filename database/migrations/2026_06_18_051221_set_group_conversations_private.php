<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Groups are now private by default — only Super Admin sees them until
     * explicitly assigned to a team member. Reset any existing group conversations
     * that were previously set to 'shared' so the new access control applies.
     */
    public function up(): void
    {
        DB::table('conversations')
            ->where('is_group', true)
            ->where('visibility_mode', 'shared')
            ->update(['visibility_mode' => 'private']);
    }

    public function down(): void
    {
        DB::table('conversations')
            ->where('is_group', true)
            ->where('visibility_mode', 'private')
            ->update(['visibility_mode' => 'shared']);
    }
};
