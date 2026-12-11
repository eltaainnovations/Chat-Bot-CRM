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
        Schema::table('team_messages', function (Blueprint $table) {
            $table->index(['user_id', 'created_at'], 'idx_team_msg_user_created');
            $table->index(['recipient_id', 'created_at'], 'idx_team_msg_recip_created');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('team_messages', function (Blueprint $table) {
            $table->dropIndex('idx_team_msg_user_created');
            $table->dropIndex('idx_team_msg_recip_created');
        });
    }
};
