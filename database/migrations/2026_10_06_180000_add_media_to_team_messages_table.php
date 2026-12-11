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
            $table->text('body')->nullable()->change();
            $table->string('media_path')->nullable()->after('body');
            $table->string('media_type', 50)->nullable()->after('media_path');
            $table->string('media_name')->nullable()->after('media_type');
            $table->unsignedBigInteger('media_size')->nullable()->after('media_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('team_messages', function (Blueprint $table) {
            $table->dropColumn(['media_path', 'media_type', 'media_name', 'media_size']);
            $table->text('body')->nullable(false)->change();
        });
    }
};
