<?php

namespace App\Services;

use App\Models\User;
use App\Models\Setting;
use App\Models\WhatsAppDevice;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TrialService
{
    /**
     * Static trial duration in days after user registration.
     */
    public const TRIAL_DAYS = 14;

    /**
     * Get trial days limit (supports static setting or fallback to TRIAL_DAYS).
     */
    public static function getTrialDays(): int
    {
        $override = Setting::getEncrypted('TRIAL_DAYS');
        if ($override !== null && is_numeric($override) && (int)$override > 0) {
            return (int) $override;
        }

        return self::TRIAL_DAYS;
    }

    /**
     * Get the registration date used for trial calculation.
     */
    public static function getRegistrationDate(?User $user = null): Carbon
    {
        $user = $user ?: Auth::user() ?: User::role('Super Admin')->oldest()->first() ?: User::oldest()->first();
        if (!$user) {
            return now();
        }

        // Custom trial start date override in Settings (allows testing / manual reset)
        $customStart = Setting::getEncrypted('TRIAL_START_DATE');
        if ($customStart) {
            try {
                return Carbon::parse($customStart);
            } catch (\Throwable $e) {}
        }

        // If team member, use company/Super Admin registration date
        if (!$user->hasRole('Super Admin')) {
            $admin = User::role('Super Admin')->oldest()->first();
            if ($admin && $admin->created_at) {
                return Carbon::parse($admin->created_at);
            }
        }

        return $user->created_at ? Carbon::parse($user->created_at) : now();
    }

    /**
     * Check if 14 days have passed since registration.
     */
    public static function isExpired(?User $user = null): bool
    {
        $user = $user ?: Auth::user() ?: User::role('Super Admin')->oldest()->first() ?: User::oldest()->first();
        if (!$user) {
            return false;
        }

        // Check if plan has been upgraded
        if (Setting::getEncrypted('IS_PLAN_UPGRADED') === 'true') {
            return false;
        }

        $regDate = static::getRegistrationDate($user);
        $trialDays = static::getTrialDays();
        $expirationDate = $regDate->copy()->addDays($trialDays);

        return now()->greaterThanOrEqualTo($expirationDate);
    }

    /**
     * Get number of days remaining on the trial (0 if expired).
     */
    public static function getDaysRemaining(?User $user = null): int
    {
        $user = $user ?: Auth::user() ?: User::role('Super Admin')->oldest()->first() ?: User::oldest()->first();
        if (!$user) {
            return 0;
        }

        if (Setting::getEncrypted('IS_PLAN_UPGRADED') === 'true') {
            return 999;
        }

        $regDate = static::getRegistrationDate($user);
        $trialDays = static::getTrialDays();
        $expirationDate = $regDate->copy()->addDays($trialDays);

        if (now()->greaterThanOrEqualTo($expirationDate)) {
            return 0;
        }

        return (int) ceil(now()->diffInSeconds($expirationDate, false) / 86400);
    }

    /**
     * Get exact expiration timestamp.
     */
    public static function getExpirationDate(?User $user = null): Carbon
    {
        $regDate = static::getRegistrationDate($user);
        return $regDate->copy()->addDays(static::getTrialDays());
    }

    /**
     * Automatically disconnect and log out WhatsApp from WhatsApp servers.
     */
    /**
     * Automatically disconnect and log out WhatsApp from WhatsApp servers.
     */
    public static function disconnectAndLogoutWhatsApp(): void
    {
        try {
            $rawApiUrl = rtrim(Setting::getEncrypted('GOWA_API_URL') ?: env('GOWA_API_URL', 'http://127.0.0.1:3001'), '/');
            $apiUrl    = preg_replace('#^http(s)?://localhost(:|/|$)#i', 'http$1://127.0.0.1$2', $rawApiUrl);
            $user     = Setting::getEncrypted('GOWA_USER') ?: env('GOWA_USER', 'admin');
            $password = Setting::getEncrypted('GOWA_PASSWORD') ?: env('GOWA_PASSWORD', 'admin');
            $auth     = 'Basic ' . base64_encode("{$user}:{$password}");

            $http = Http::withHeaders([
                'Authorization' => $auth,
                'Accept'        => 'application/json',
                'Content-Type'  => 'application/json',
            ])->timeout(5);

            // Fetch and terminate all devices on GoWA directly
            try {
                $resp = $http->get("{$apiUrl}/devices");
                if ($resp->successful()) {
                    $gowaDevices = $resp->json('results') ?? $resp->json('data') ?? [];
                    foreach ((array) $gowaDevices as $d) {
                        $devId = $d['id'] ?? null;
                        if ($devId) {
                            try {
                                $http->withHeaders(['X-Device-Id' => $devId])
                                    ->get("{$apiUrl}/app/logout?device_id=" . urlencode($devId));
                            } catch (\Throwable $e) {}

                            try {
                                $http->delete("{$apiUrl}/devices/" . urlencode($devId));
                            } catch (\Throwable $e) {}
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('TrialService GoWA devices query failed: ' . $e->getMessage());
            }

            // Also check and clean all DB devices
            $devices = WhatsAppDevice::all();
            foreach ($devices as $dev) {
                $deviceId = $dev->device_id;
                if ($deviceId) {
                    try {
                        $http->withHeaders(['X-Device-Id' => $deviceId])
                            ->get("{$apiUrl}/app/logout?device_id=" . urlencode($deviceId));
                    } catch (\Throwable $e) {}

                    try {
                        $http->delete("{$apiUrl}/devices/" . urlencode($deviceId));
                    } catch (\Throwable $e) {}
                }

                $dev->update([
                    'status'         => 'disconnected',
                    'phone_number'   => null,
                    'display_name'   => null,
                    'avatar_url'     => null,
                    'last_active_at' => now(),
                ]);
            }

            Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'disconnected');
            Setting::setEncrypted('GOWA_CONNECTED_PHONE', '');
            Setting::setEncrypted('GOWA_DISPLAY_NAME', '');
            Setting::setEncrypted('GOWA_MY_AVATAR_URL', '');
            Setting::setEncrypted('GOWA_AVATAR_PHONE', '');
            Setting::setEncrypted('TRIAL_AUTO_DISCONNECTED_AT', now()->toIso8601String());

            Log::info('Trial expired: WhatsApp automatically disconnected and logged out.');
        } catch (\Throwable $e) {
            Log::warning('TrialService disconnect error: ' . $e->getMessage());
        }
    }

    /**
     * Upgrade plan (sets plan upgraded flag).
     */
    public static function upgradePlan(): void
    {
        Setting::setEncrypted('IS_PLAN_UPGRADED', 'true');
        Setting::setEncrypted('PLAN_UPGRADED_AT', now()->toIso8601String());
        Setting::setEncrypted('TRIAL_AUTO_DISCONNECTED_AT', '');
    }

    /**
     * Reset trial (sets trial start date to now).
     */
    public static function resetTrial(int $days = 14): void
    {
        Setting::setEncrypted('IS_PLAN_UPGRADED', 'false');
        Setting::setEncrypted('TRIAL_START_DATE', now()->toIso8601String());
        Setting::setEncrypted('TRIAL_DAYS', (string)$days);
        Setting::setEncrypted('TRIAL_AUTO_DISCONNECTED_AT', '');
    }

    /**
     * Expire trial immediately for testing (sets registration/start date to 15 days ago).
     */
    public static function expireTrialForTesting(): void
    {
        Setting::setEncrypted('IS_PLAN_UPGRADED', 'false');
        Setting::setEncrypted('TRIAL_START_DATE', now()->subDays(15)->toIso8601String());
        Setting::setEncrypted('TRIAL_DAYS', '14');
        static::disconnectAndLogoutWhatsApp();
    }
}
