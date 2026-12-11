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
        if (!Schema::hasColumn('conversations', 'tags')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->json('tags')->nullable()->after('group_name');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('conversations', 'tags')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->dropColumn('tags');
            });
        }
    }
};
