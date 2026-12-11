<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add visibility_mode to conversations.
     *
     * 'private' (default) → only assigned agent + Super Admin can see/access.
     * 'shared'            → any authenticated team member can still view.
     *
     * When claimed_by is NULL the conversation is unassigned and visible to all
     * team members regardless of visibility_mode (there is nobody to restrict to).
     */
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('visibility_mode')
                  ->default('private')
                  ->after('claimed_by')
                  ->comment('private = assigned-only + super admin | shared = all team members');
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            if (Schema::hasColumn('conversations', 'visibility_mode')) {
                $table->dropColumn('visibility_mode');
            }
        });
    }
};