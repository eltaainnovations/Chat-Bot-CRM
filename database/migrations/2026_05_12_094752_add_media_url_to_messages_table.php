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
        Schema::table('messages', function (Blueprint $table) {
            $table->string('media_url', 1000)->nullable()->after('media_id');
        	$table->json('meta_json')->nullable()->after('media_url');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            if (Schema::hasColumn('messages', 'media_url')) {
            	$table->dropColumn('media_url');
            }
        	if (Schema::hasColumn('messages', 'meta_json')) {
            	$table->dropColumn('meta_json');
            }
        });
    }
};
