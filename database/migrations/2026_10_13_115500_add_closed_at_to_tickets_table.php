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
        if (Schema::hasTable('tickets') && !Schema::hasColumn('tickets', 'closed_at')) {
            Schema::table('tickets', function (Blueprint $table) {
                $table->dateTime('closed_at')->nullable()->after('resolved_at');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('tickets') && Schema::hasColumn('tickets', 'closed_at')) {
            Schema::table('tickets', function (Blueprint $table) {
                $table->dropColumn('closed_at');
            });
        }
    }
};
