<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppDevice extends Model
{
    protected $table = 'whatsapp_devices';

    protected $fillable = [
        'slot_number',
        'device_id',
        'label',
        'phone_number',
        'display_name',
        'avatar_url',
        'status',
        'last_active_at',
    ];

    protected $casts = [
        'slot_number'    => 'integer',
        'last_active_at' => 'datetime',
    ];

    public function isConnected(): bool
    {
        return $this->status === 'connected';
    }

    /**
     * Check if any WhatsApp device is actively connected.
     * 1. Fast local database check (0.1ms).
     * 2. If DB says disconnected and $allowLiveSync is true, queries GoWA directly (throttled to 3s).
     */
    public static function isAnyDeviceConnected(bool $allowLiveSync = true): bool
    {
        // 1. Fast local database check
        if (self::where('status', 'connected')->whereNotNull('phone_number')->exists()) {
            return true;
        }

        if (\App\Models\Setting::getEncrypted('GOWA_CONNECTION_STATUS', '') === 'connected') {
            return true;
        }

        // 2. If DB says disconnected, verify directly against GoWA API
        if ($allowLiveSync) {
            $lockKey = 'gowa_sync_conn_status_lock';
            if (!\Illuminate\Support\Facades\Cache::has($lockKey)) {
                \Illuminate\Support\Facades\Cache::put($lockKey, true, now()->addSeconds(3));

                try {
                    $wa = app(\App\Services\WhatsAppService::class);
                    $check = $wa->checkConnection();

                    if (!empty($check['success']) && !empty($check['data']['results'])) {
                        foreach ($check['data']['results'] as $gowaDevice) {
                            $jid   = $gowaDevice['jid'] ?? '';
                            $phone = !empty($jid) ? preg_replace('/[@:].*$/', '', $jid) : null;
                            $devId = $gowaDevice['device'] ?? '';
                            $name  = $gowaDevice['name'] ?? null;

                            if ($phone && $devId) {
                                $matched = self::where('device_id', $devId)->orWhere('phone_number', $phone)->first();
                                if ($matched) {
                                    $matched->update([
                                        'status'         => 'connected',
                                        'phone_number'   => $phone,
                                        'display_name'   => $name ?: $matched->display_name,
                                        'last_active_at' => now(),
                                    ]);
                                } else {
                                    self::updateOrInsert(
                                        ['slot_number' => 1],
                                        [
                                            'device_id'      => $devId,
                                            'phone_number'   => $phone,
                                            'display_name'   => $name,
                                            'status'         => 'connected',
                                            'label'          => 'Device #1 (Primary)',
                                            'last_active_at' => now(),
                                        ]
                                    );
                                }

                                \App\Models\Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'connected');
                                \App\Models\Setting::setEncrypted('GOWA_CONNECTED_PHONE', $phone);
                                if ($name) {
                                    \App\Models\Setting::setEncrypted('GOWA_DISPLAY_NAME', $name);
                                }
                                \Illuminate\Support\Facades\Cache::put('gowa_connected', true, now()->addMinutes(10));
                                return true;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    // GoWA offline or unreachable, fall through to false
                }
            }
        }

        return false;
    }

    public function getFormattedPhoneAttribute(): string
    {
        if (empty($this->phone_number)) {
            return '';
        }
        return '+' . ltrim($this->phone_number, '+');
    }
}
