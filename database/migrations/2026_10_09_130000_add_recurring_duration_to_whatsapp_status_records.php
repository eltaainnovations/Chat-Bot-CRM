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
        Schema::table('whatsapp_status_records', function (Blueprint $table) {
            if (!Schema::hasColumn('whatsapp_status_records', 'recurring_days')) {
                $table->unsignedInteger('recurring_days')->default(3)->after('is_recurring');
            }
            if (!Schema::hasColumn('whatsapp_status_records', 'repost_count')) {
                $table->unsignedInteger('repost_count')->default(1)->after('recurring_days');
            }
            if (!Schema::hasColumn('whatsapp_status_records', 'recurring_until')) {
                $table->timestamp('recurring_until')->nullable()->after('repost_count');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('whatsapp_status_records', function (Blueprint $table) {
            $columnsToDrop = [];
            foreach (['recurring_days', 'repost_count', 'recurring_until'] as $col) {
                if (Schema::hasColumn('whatsapp_status_records', $col)) {
                    $columnsToDrop[] = $col;
                }
            }
            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};
