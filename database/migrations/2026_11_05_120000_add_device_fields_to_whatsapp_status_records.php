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
            if (!Schema::hasColumn('whatsapp_status_records', 'device_id')) {
                $table->string('device_id')->nullable()->after('whatsapp_id')->index();
            }
            if (!Schema::hasColumn('whatsapp_status_records', 'connected_phone')) {
                $table->string('connected_phone')->nullable()->after('device_id')->index();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('whatsapp_status_records', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('whatsapp_status_records', 'device_id')) {
                $cols[] = 'device_id';
            }
            if (Schema::hasColumn('whatsapp_status_records', 'connected_phone')) {
                $cols[] = 'connected_phone';
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};

