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
        Schema::table('template_notifications', function (Blueprint $table) {
             $table->unsignedBigInteger('conversation_id')->nullable()->after('template_id');
            $table->index(['conversation_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('template_notifications', function (Blueprint $table) {
             $table->dropIndex(['conversation_id']);
            $table->dropColumn('conversation_id');
        });
    }
};
