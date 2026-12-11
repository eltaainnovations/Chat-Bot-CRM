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
            if (!Schema::hasColumn('whatsapp_status_records', 'status')) {
                $table->string('status', 32)->default('published')->after('is_recurring');
            }
            if (!Schema::hasColumn('whatsapp_status_records', 'scheduled_at')) {
                $table->timestamp('scheduled_at')->nullable()->after('status');
            }
            if (!Schema::hasColumn('whatsapp_status_records', 'error_message')) {
                $table->text('error_message')->nullable()->after('scheduled_at');
            }
        });

        if (!Schema::hasIndex('whatsapp_status_records', 'idx_status_scheduled_at')) {
            Schema::table('whatsapp_status_records', function (Blueprint $table) {
                $table->index(['status', 'scheduled_at'], 'idx_status_scheduled_at');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('whatsapp_status_records', function (Blueprint $table) {
            if (Schema::hasIndex('whatsapp_status_records', 'idx_status_scheduled_at')) {
                $table->dropIndex('idx_status_scheduled_at');
            }

            $columnsToDrop = [];
            foreach (['status', 'scheduled_at', 'error_message'] as $col) {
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
