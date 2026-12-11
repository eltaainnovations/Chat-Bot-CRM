<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Insert AI_ENABLED with default '1' (enabled) if not yet present
        $exists = DB::table('settings')->where('key', 'AI_ENABLED')->orWhere('key', 'ai_enabled')->exists();
        if (!$exists) {
            DB::table('settings')->insert([
                'key'        => 'AI_ENABLED',
                'value'      => '1',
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
        DB::table('settings')->where('key', 'AI_ENABLED')->orWhere('key', 'ai_enabled')->delete();
    }
};
