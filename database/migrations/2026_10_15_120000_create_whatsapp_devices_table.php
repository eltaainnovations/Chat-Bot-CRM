<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('whatsapp_devices')) {
            Schema::create('whatsapp_devices', function (Blueprint $table) {
                $table->id();
                $table->unsignedTinyInteger('slot_number')->default(1)->index();
                $table->string('device_id')->nullable()->unique();
                $table->string('label')->default('Device #1');
                $table->string('phone_number')->nullable()->index();
                $table->string('display_name')->nullable();
                $table->string('avatar_url')->nullable();
                $table->string('status')->default('disconnected'); // 'connected', 'disconnected', 'waiting_qr'
                $table->timestamp('last_active_at')->nullable();
                $table->timestamps();
            });
        }

        // Initialize slot 1 with current active device from settings if present
        $existingDeviceId = \App\Models\Setting::getEncrypted('GOWA_DEVICE_ID', '');
        $existingPhone    = \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE', '');
        $existingName     = \App\Models\Setting::getEncrypted('GOWA_DISPLAY_NAME', '');
        $existingStatus   = \App\Models\Setting::getEncrypted('GOWA_CONNECTION_STATUS', 'disconnected');

        if ($existingDeviceId) {
            DB::table('whatsapp_devices')->updateOrInsert(
                ['device_id' => $existingDeviceId],
                [
                    'slot_number'    => 1,
                    'label'          => 'Device #1 (Primary)',
                    'phone_number'   => $existingPhone ?: null,
                    'display_name'   => $existingName ?: null,
                    'status'         => $existingStatus === 'connected' ? 'connected' : 'disconnected',
                    'last_active_at' => now(),
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ]
            );
        }

        // Set default allowed devices count to 2 if not set
        if (!\App\Models\Setting::getEncrypted('ALLOWED_WHATSAPP_DEVICES')) {
            \App\Models\Setting::setEncrypted('ALLOWED_WHATSAPP_DEVICES', '2');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_devices');
    }
};
