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
         DB::table('conversations')
            ->where('is_group', true)
            ->where(function ($q) {
                $q->where('visibility_mode', 'private')
                  ->orWhereNull('visibility_mode');
            })
            ->update(['visibility_mode' => 'shared']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
