<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            // Only add avatar_url if it doesn't exist
            if (!Schema::hasColumn('contacts', 'avatar_url')) {
                $table->string('avatar_url', 1000)->nullable()->after('name');
            }
            
            // Only add avatar_fetched_at if it doesn't exist
            if (!Schema::hasColumn('contacts', 'avatar_fetched_at')) {
                $table->timestamp('avatar_fetched_at')->nullable()->after('avatar_url');
            }
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $columns = [];
            if (Schema::hasColumn('contacts', 'avatar_url')) $columns[] = 'avatar_url';
            if (Schema::hasColumn('contacts', 'avatar_fetched_at')) $columns[] = 'avatar_fetched_at';
            
            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};