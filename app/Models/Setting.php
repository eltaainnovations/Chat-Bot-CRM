<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    /**
     * Get setting value with automatic decryption.
     * Supports both encrypted strings and plain text values entered directly via phpMyAdmin / SQL.
     */
    public static function getEncrypted(string $key, $default = null)
    {
        $cacheKey = 'setting_' . md5($key);

        return cache()->remember($cacheKey, now()->addMinutes(60), function () use ($key, $default) {
            $setting = self::where('key', $key)->first();
            if (!$setting || $setting->value === null || $setting->value === '') {
                return $default;
            }
            try {
                return Crypt::decryptString($setting->value);
            } catch (\Throwable $e) {
                // If it's an encrypted string that failed decryption (e.g. copied from another server with different APP_KEY), do not return garbage ciphertext
                if (is_string($setting->value) && str_starts_with($setting->value, 'eyJ')) {
                    if ($key === 'GOWA_CONNECTION_STATUS') {
                        return \App\Models\WhatsAppDevice::where('status', 'connected')->exists() ? 'connected' : $default;
                    }
                    return $default;
                }
                // If value was entered as plain text directly in MySQL/phpMyAdmin, return it as-is
                return $setting->value ?? $default;
            }
        });
    }

    /**
     * Set encrypted setting value.
     */
    public static function setEncrypted(string $key, string $value)
    {
        cache()->forget('setting_' . md5($key));
        if ($key === 'MAX_WHATSAPP_DEVICES') {
            cache()->forget('max_whatsapp_devices_limit');
        }
        if ($key === 'AI_ENABLED' || $key === 'ai_enabled') {
            cache()->forget('ai_master_enabled');
        }
        if ($key === 'ALLOCATED_STORAGE_GB' || $key === 'allocated_storage_gb') {
            cache()->forget('subdomain_allocated_storage_gb');
        }

        return self::updateOrCreate(
            ['key' => $key],
            ['value' => Crypt::encryptString($value)]
        );
    }

    /**
     * Determine whether AI features are globally enabled via the database settings table.
     * Controlled strictly via backend database (settings table: key 'AI_ENABLED' or 'ai_enabled', value '1' or '0').
     */
    public static function isAiEnabled(): bool
    {
        $cacheKey = 'ai_master_enabled';

        return (bool) cache()->remember($cacheKey, now()->addSeconds(5), function () {
            $setting = self::where('key', 'AI_ENABLED')->first();
            if (!$setting) {
                $setting = self::where('key', 'ai_enabled')->first();
            }

            if (!$setting || $setting->value === null || $setting->value === '') {
                return false; // Default disabled if not present
            }

            $val = $setting->value;
            if (is_string($val) && str_starts_with($val, 'eyJ')) {
                try {
                    $val = Crypt::decryptString($val);
                } catch (\Throwable $e) {}
            }

            $clean = strtolower(trim((string) $val));
            return in_array($clean, ['1', 'true', 'yes', 'on', 'enabled'], true);
        });
    }

    /**
     * Set AI enabled setting value.
     */
    public static function setAiEnabled(bool $enabled): void
    {
        cache()->forget('ai_master_enabled');
        self::updateOrCreate(
            ['key' => 'AI_ENABLED'],
            ['value' => $enabled ? '1' : '0']
        );
    }

    /**
     * Get allocated storage limit for this subdomain (in GB).
     * Controlled via settings table: ALLOCATED_STORAGE_GB (e.g. '3', '5', '10').
     * If not configured or empty, returns null (falls back to server disk space).
     */
    public static function getAllocatedStorageGb(): ?float
    {
        $cacheKey = 'subdomain_allocated_storage_gb';

        return cache()->remember($cacheKey, now()->addSeconds(10), function () {
            try {
                $setting = self::where('key', 'ALLOCATED_STORAGE_GB')->first();
                if (!$setting) {
                    $setting = self::where('key', 'allocated_storage_gb')->first();
                }
                if (!$setting || $setting->value === null || $setting->value === '') {
                    return null;
                }

                $val = $setting->value;
                if (is_string($val) && str_starts_with($val, 'eyJ')) {
                    try {
                        $val = Crypt::decryptString($val);
                    } catch (\Throwable $e) {}
                }

                return is_numeric($val) && (float)$val > 0 ? (float)$val : null;
            } catch (\Throwable $e) {
                return null;
            }
        });
    }

    /**
     * Get maximum WhatsApp devices limit configured in the database.
     * Controlled strictly via backend database (settings table: MAX_WHATSAPP_DEVICES).
     * Enforces a minimum of 1 device.
     */
    public static function getMaxDevicesLimit(): int
    {
        $cacheKey = 'max_whatsapp_devices_limit';

        return (int) cache()->remember($cacheKey, now()->addMinutes(60), function () {
            $setting = self::where('key', 'MAX_WHATSAPP_DEVICES')->first();
            if (!$setting || $setting->value === null || $setting->value === '') {
                return 3; // Default 3 if not yet configured
            }

            $val = $setting->value;
            try {
                $val = Crypt::decryptString($val);
            } catch (\Throwable $e) {
                // Plain text value entered directly in DB/phpMyAdmin
            }

            $limit = (int) $val;
            return max(1, $limit); // Minimum 1 device
        });
    }
}
