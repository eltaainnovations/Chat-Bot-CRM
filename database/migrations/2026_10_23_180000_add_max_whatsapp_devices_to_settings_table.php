<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use App\Models\Setting;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Insert MAX_WHATSAPP_DEVICES with default '3' if not yet present
        $exists = DB::table('settings')->where('key', 'MAX_WHATSAPP_DEVICES')->exists();
        if (!$exists) {
            DB::table('settings')->insert([
                'key'        => 'MAX_WHATSAPP_DEVICES',
                'value'      => '3',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('settings')->where('key', 'MAX_WHATSAPP_DEVICES')->delete();
    }
};
