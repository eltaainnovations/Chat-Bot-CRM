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
        if (Schema::hasTable('team_messages') && !Schema::hasColumn('team_messages', 'read_at')) {
            Schema::table('team_messages', function (Blueprint $table) {
                $table->timestamp('read_at')->nullable()->after('media_size');
                $table->index(['recipient_id', 'read_at'], 'idx_team_msg_recip_read');
                $table->index(['user_id', 'recipient_id', 'read_at'], 'idx_team_msg_pair_read');
            });
        }

        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'last_read_team_group_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('last_read_team_group_at')->nullable()->after('updated_at');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('team_messages') && Schema::hasColumn('team_messages', 'read_at')) {
            Schema::table('team_messages', function (Blueprint $table) {
                $table->dropIndex('idx_team_msg_recip_read');
                $table->dropIndex('idx_team_msg_pair_read');
                $table->dropColumn('read_at');
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'last_read_team_group_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('last_read_team_group_at');
            });
        }
    }
};
