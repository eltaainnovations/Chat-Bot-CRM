<?php

namespace App\Helpers;

use App\Models\Setting;
use Carbon\Carbon;
use DateTimeZone;
use Illuminate\Support\Facades\Log;

class TimezoneHelper
{
    /**
     * Common / Popular timezones for quick selection.
     */
    public const POPULAR_TIMEZONES = [
        'Asia/Kolkata'        => ['name' => 'India (IST)', 'flag' => '🇮🇳', 'label' => 'India Standard Time'],
        'America/New_York'    => ['name' => 'USA / New York (ET)', 'flag' => '🇺🇸', 'label' => 'Eastern Time'],
        'America/Chicago'     => ['name' => 'USA / Chicago (CT)', 'flag' => '🇺🇸', 'label' => 'Central Time'],
        'America/Denver'      => ['name' => 'USA / Denver (MT)', 'flag' => '🇺🇸', 'label' => 'Mountain Time'],
        'America/Los_Angeles' => ['name' => 'USA / Los Angeles (PT)', 'flag' => '🇺🇸', 'label' => 'Pacific Time'],
        'Europe/London'       => ['name' => 'UK / London (GMT/BST)', 'flag' => '🇬🇧', 'label' => 'British Time'],
        'Asia/Dubai'          => ['name' => 'UAE / Dubai (GST)', 'flag' => '🇦🇪', 'label' => 'Gulf Standard Time'],
        'Asia/Singapore'      => ['name' => 'Singapore (SGT)', 'flag' => '🇸🇬', 'label' => 'Singapore Time'],
        'Australia/Sydney'    => ['name' => 'Australia / Sydney (AEST)', 'flag' => '🇦🇺', 'label' => 'Australian Eastern Time'],
        'Europe/Berlin'       => ['name' => 'Germany / Berlin (CET)', 'flag' => '🇩🇪', 'label' => 'Central European Time'],
        'Europe/Paris'        => ['name' => 'France / Paris (CET)', 'flag' => '🇫🇷', 'label' => 'Central European Time'],
        'America/Toronto'     => ['name' => 'Canada / Toronto (EST)', 'flag' => '🇨🇦', 'label' => 'Eastern Time'],
        'Asia/Tokyo'          => ['name' => 'Japan / Tokyo (JST)', 'flag' => '🇯🇵', 'label' => 'Japan Standard Time'],
        'Asia/Riyadh'         => ['name' => 'Saudi Arabia / Riyadh (AST)', 'flag' => '🇸🇦', 'label' => 'Arabia Standard Time'],
        'Asia/Dhaka'          => ['name' => 'Bangladesh / Dhaka (BST)', 'flag' => '🇧🇩', 'label' => 'Bangladesh Standard Time'],
        'Asia/Karachi'        => ['name' => 'Pakistan / Karachi (PKT)', 'flag' => '🇵🇰', 'label' => 'Pakistan Standard Time'],
        'UTC'                 => ['name' => 'UTC (Coordinated Universal Time)', 'flag' => '🌐', 'label' => 'UTC'],
    ];

    /**
     * Map country calling codes to default/primary timezones.
     */
    public const COUNTRY_CALLING_CODES = [
        '971' => ['timezone' => 'Asia/Dubai',          'country' => 'United Arab Emirates', 'flag' => '🇦🇪', 'label' => 'Gulf Standard Time (GST)'],
        '966' => ['timezone' => 'Asia/Riyadh',         'country' => 'Saudi Arabia',          'flag' => '🇸🇦', 'label' => 'Arabia Standard Time (AST)'],
        '974' => ['timezone' => 'Asia/Qatar',          'country' => 'Qatar',                 'flag' => '🇶🇦', 'label' => 'Arabia Standard Time (AST)'],
        '968' => ['timezone' => 'Asia/Muscat',         'country' => 'Oman',                  'flag' => '🇴🇲', 'label' => 'Gulf Standard Time (GST)'],
        '965' => ['timezone' => 'Asia/Kuwait',         'country' => 'Kuwait',                'flag' => '🇰🇼', 'label' => 'Arabia Standard Time (AST)'],
        '973' => ['timezone' => 'Asia/Bahrain',        'country' => 'Bahrain',               'flag' => '🇧🇭', 'label' => 'Arabia Standard Time (AST)'],
        '880' => ['timezone' => 'Asia/Dhaka',          'country' => 'Bangladesh',            'flag' => '🇧🇩', 'label' => 'Bangladesh Standard Time (BST)'],
        '977' => ['timezone' => 'Asia/Kathmandu',      'country' => 'Nepal',                 'flag' => '🇳🇵', 'label' => 'Nepal Time (NPT)'],
        '94'  => ['timezone' => 'Asia/Colombo',        'country' => 'Sri Lanka',             'flag' => '🇱🇰', 'label' => 'Sri Lanka Time (SLST)'],
        '92'  => ['timezone' => 'Asia/Karachi',        'country' => 'Pakistan',              'flag' => '🇵🇰', 'label' => 'Pakistan Standard Time (PKT)'],
        '91'  => ['timezone' => 'Asia/Kolkata',        'country' => 'India',                 'flag' => '🇮🇳', 'label' => 'India Standard Time (IST)'],
        '65'  => ['timezone' => 'Asia/Singapore',      'country' => 'Singapore',             'flag' => '🇸🇬', 'label' => 'Singapore Time (SGT)'],
        '60'  => ['timezone' => 'Asia/Kuala_Lumpur',   'country' => 'Malaysia',              'flag' => '🇲🇾', 'label' => 'Malaysia Time (MYT)'],
        '62'  => ['timezone' => 'Asia/Jakarta',        'country' => 'Indonesia',             'flag' => '🇮🇩', 'label' => 'Western Indonesia Time (WIB)'],
        '63'  => ['timezone' => 'Asia/Manila',         'country' => 'Philippines',           'flag' => '🇵🇭', 'label' => 'Philippine Time (PHT)'],
        '81'  => ['timezone' => 'Asia/Tokyo',          'country' => 'Japan',                 'flag' => '🇯🇵', 'label' => 'Japan Standard Time (JST)'],
        '82'  => ['timezone' => 'Asia/Seoul',          'country' => 'South Korea',           'flag' => '🇰🇷', 'label' => 'Korea Standard Time (KST)'],
        '86'  => ['timezone' => 'Asia/Shanghai',       'country' => 'China',                 'flag' => '🇨🇳', 'label' => 'China Standard Time (CST)'],
        '44'  => ['timezone' => 'Europe/London',       'country' => 'United Kingdom',        'flag' => '🇬🇧', 'label' => 'British Time (GMT/BST)'],
        '49'  => ['timezone' => 'Europe/Berlin',       'country' => 'Germany',               'flag' => '🇩🇪', 'label' => 'Central European Time (CET)'],
        '33'  => ['timezone' => 'Europe/Paris',        'country' => 'France',                'flag' => '🇫🇷', 'label' => 'Central European Time (CET)'],
        '39'  => ['timezone' => 'Europe/Rome',         'country' => 'Italy',                 'flag' => '🇮🇹', 'label' => 'Central European Time (CET)'],
        '34'  => ['timezone' => 'Europe/Madrid',       'country' => 'Spain',                 'flag' => '🇪🇸', 'label' => 'Central European Time (CET)'],
        '31'  => ['timezone' => 'Europe/Amsterdam',    'country' => 'Netherlands',           'flag' => '🇳🇱', 'label' => 'Central European Time (CET)'],
        '41'  => ['timezone' => 'Europe/Zurich',       'country' => 'Switzerland',           'flag' => '🇨🇭', 'label' => 'Central European Time (CET)'],
        '46'  => ['timezone' => 'Europe/Stockholm',    'country' => 'Sweden',                'flag' => '🇸🇪', 'label' => 'Central European Time (CET)'],
        '61'  => ['timezone' => 'Australia/Sydney',    'country' => 'Australia',             'flag' => '🇦🇺', 'label' => 'Australian Eastern Time (AEST)'],
        '64'  => ['timezone' => 'Pacific/Auckland',    'country' => 'New Zealand',           'flag' => '🇳🇿', 'label' => 'New Zealand Time (NZST)'],
        '27'  => ['timezone' => 'Africa/Johannesburg', 'country' => 'South Africa',          'flag' => '🇿🇦', 'label' => 'South Africa Time (SAST)'],
        '234' => ['timezone' => 'Africa/Lagos',        'country' => 'Nigeria',               'flag' => '🇳🇬', 'label' => 'West Africa Time (WAT)'],
        '254' => ['timezone' => 'Africa/Nairobi',      'country' => 'Kenya',                 'flag' => '🇰🇪', 'label' => 'East Africa Time (EAT)'],
        '20'  => ['timezone' => 'Africa/Cairo',        'country' => 'Egypt',                 'flag' => '🇪🇬', 'label' => 'Eastern European Time (EET)'],
        '55'  => ['timezone' => 'America/Sao_Paulo',   'country' => 'Brazil',                'flag' => '🇧🇷', 'label' => 'Brasilia Time (BRT)'],
        '52'  => ['timezone' => 'America/Mexico_City', 'country' => 'Mexico',                'flag' => '🇲🇽', 'label' => 'Central Time (CT)'],
        '1'   => ['timezone' => 'America/New_York',    'country' => 'United States / Canada','flag' => '🇺🇸', 'label' => 'Eastern Time (ET)'],
    ];

    /**
     * Map common legacy/browser aliases to standard IANA timezone identifiers.
     */
    public const TIMEZONE_ALIASES = [
        'Asia/Calcutta'      => 'Asia/Kolkata',
        'Asia/Katmandu'      => 'Asia/Kathmandu',
        'Asia/Saigon'        => 'Asia/Ho_Chi_Minh',
        'Asia/Rangoon'       => 'Asia/Yangon',
        'Asia/Ulan_Bator'    => 'Asia/Ulaanbaatar',
        'Asia/Thimbu'        => 'Asia/Thimphu',
        'Asia/Macao'         => 'Asia/Macau',
        'Asia/Dacca'         => 'Asia/Dhaka',
        'US/Eastern'         => 'America/New_York',
        'US/Central'         => 'America/Chicago',
        'US/Mountain'        => 'America/Denver',
        'US/Pacific'         => 'America/Los_Angeles',
        'US/Alaska'          => 'America/Anchorage',
        'US/Hawaii'          => 'Pacific/Honolulu',
        'US/Arizona'         => 'America/Phoenix',
        'Canada/Eastern'     => 'America/Toronto',
        'Canada/Central'     => 'America/Winnipeg',
        'Canada/Mountain'    => 'America/Edmonton',
        'Canada/Pacific'     => 'America/Vancouver',
        'Canada/Atlantic'    => 'America/Halifax',
        'Europe/Belfast'     => 'Europe/London',
        'Australia/ACT'      => 'Australia/Sydney',
        'Australia/NSW'      => 'Australia/Sydney',
        'Australia/Victoria' => 'Australia/Melbourne',
        'Australia/Queensland' => 'Australia/Brisbane',
        'Australia/South'    => 'Australia/Adelaide',
        'Australia/West'     => 'Australia/Perth',
        'Australia/North'    => 'Australia/Darwin',
        'Brazil/East'        => 'America/Sao_Paulo',
        'Brazil/West'        => 'America/Manaus',
        'Chile/Continental'  => 'America/Santiago',
        'Cuba'               => 'America/Havana',
        'Egypt'              => 'Africa/Cairo',
        'Eire'               => 'Europe/Dublin',
        'GB'                 => 'Europe/London',
        'Greenwich'          => 'GMT',
        'Hongkong'           => 'Asia/Hong_Kong',
        'Iceland'            => 'Atlantic/Reykjavik',
        'Iran'               => 'Asia/Tehran',
        'Israel'             => 'Asia/Jerusalem',
        'Jamaica'            => 'America/Jamaica',
        'Japan'              => 'Asia/Tokyo',
        'Kwajalein'          => 'Pacific/Kwajalein',
        'Libya'              => 'Africa/Tripoli',
        'Navajo'             => 'America/Denver',
        'NZ'                 => 'Pacific/Auckland',
        'Poland'             => 'Europe/Warsaw',
        'Portugal'           => 'Europe/Lisbon',
        'PRC'                => 'Asia/Shanghai',
        'ROC'                => 'Asia/Taipei',
        'ROK'                => 'Asia/Seoul',
        'Singapore'          => 'Asia/Singapore',
        'Turkey'             => 'Europe/Istanbul',
        'UCT'                => 'UTC',
        'Universal'          => 'UTC',
        'W-SU'               => 'Europe/Moscow',
        'Zulu'               => 'UTC',
    ];

    /**
     * Normalize aliases to standard IANA timezone names (e.g. Asia/Calcutta -> Asia/Kolkata).
     */
    public static function normalizeTimezone(string $timezone): string
    {
        $trimmed = trim($timezone);
        if ($trimmed === '') {
            return 'UTC';
        }

        if (isset(self::TIMEZONE_ALIASES[$trimmed])) {
            return self::TIMEZONE_ALIASES[$trimmed];
        }

        // Check if DateTimeZone recognizes it or provides a canonical name
        try {
            $tz = new DateTimeZone($trimmed);
            $name = $tz->getName();
            return self::TIMEZONE_ALIASES[$name] ?? $name;
        } catch (\Throwable $e) {
            return $trimmed;
        }
    }

    /**
     * Check if a timezone is valid in PHP.
     */
    public static function isValid(string $timezone): bool
    {
        $timezone = trim($timezone);
        if ($timezone === '') {
            return false;
        }

        if (isset(self::TIMEZONE_ALIASES[$timezone])) {
            return true;
        }

        if (in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            return true;
        }

        if (in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            return true;
        }

        try {
            new DateTimeZone($timezone);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Get the active system / default timezone.
     */
    public static function getSystemTimezone(): string
    {
        try {
            $saved = Setting::getEncrypted('APP_TIMEZONE');
            if ($saved && self::isValid($saved)) {
                return self::normalizeTimezone($saved);
            }
        } catch (\Throwable $e) {}

        return config('app.timezone') ?: env('APP_TIMEZONE', 'Asia/Kolkata');
    }

    /**
     * Set the system timezone in Settings and update .env if possible.
     */
    public static function setSystemTimezone(string $timezone): bool
    {
        $timezone = self::normalizeTimezone($timezone);

        if (!self::isValid($timezone)) {
            return false;
        }

        try {
            Setting::setEncrypted('APP_TIMEZONE', $timezone);
            config(['app.timezone' => $timezone]);
            date_default_timezone_set($timezone);

            return true;
        } catch (\Throwable $e) {
            Log::error('TimezoneHelper::setSystemTimezone failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Detect country and likely timezone from phone number.
     */
    public static function detectTimezoneFromPhone(?string $phone): ?array
    {
        if (!$phone) {
            return null;
        }

        // Clean phone (digits only)
        $clean = preg_replace('/\D+/', '', $phone);
        // Remove leading 0s
        $clean = ltrim($clean, '0');

        if (strlen($clean) < 7) {
            return null;
        }

        // Check 3-digit, 2-digit, then 1-digit prefixes
        foreach ([3, 2, 1] as $len) {
            $prefix = substr($clean, 0, $len);
            if (isset(self::COUNTRY_CALLING_CODES[$prefix])) {
                $info = self::COUNTRY_CALLING_CODES[$prefix];
                $tz = $info['timezone'];
                $info['offset'] = self::getGmtOffset($tz);
                $info['current_time'] = Carbon::now($tz)->format('h:i A');
                return $info;
            }
        }

        return null;
    }

    /**
     * Get formatted GMT/UTC offset string, e.g. "GMT+05:30".
     */
    public static function getGmtOffset(string $timezone): string
    {
        try {
            $now = Carbon::now($timezone);
            $offsetSeconds = $now->getOffset();
            $hours = intdiv($offsetSeconds, 3600);
            $minutes = abs(intdiv($offsetSeconds % 3600, 60));
            $sign = $hours >= 0 ? '+' : '-';
            return sprintf('GMT%s%02d:%02d', $sign, abs($hours), $minutes);
        } catch (\Throwable $e) {
            return 'GMT+00:00';
        }
    }

    /**
     * Get rich metadata (name, city, flag, offset) for a timezone.
     */
    public static function getTimezoneInfo(?string $timezone): array
    {
        $tz = self::normalizeTimezone($timezone ?: self::getSystemTimezone());
        $offset = self::getGmtOffset($tz);

        if (isset(self::POPULAR_TIMEZONES[$tz])) {
            $meta = self::POPULAR_TIMEZONES[$tz];
            return [
                'tz'     => $tz,
                'name'   => $meta['name'],
                'city'   => explode('/', $tz)[1] ?? $tz,
                'flag'   => $meta['flag'],
                'offset' => $offset,
            ];
        }

        $parts = explode('/', $tz, 2);
        $region = $parts[0] ?? 'Global';
        $city = str_replace('_', ' ', $parts[1] ?? $tz);

        $flag = match($region) {
            'Asia' => '🌏',
            'America' => '🌎',
            'Europe' => '🌍',
            'Australia', 'Pacific' => '🌏',
            'Africa' => '🌍',
            default => '🌐',
        };

        return [
            'tz'     => $tz,
            'name'   => "{$city} ({$region})",
            'city'   => $city,
            'flag'   => $flag,
            'offset' => $offset,
        ];
    }

    /**
     * In-memory cache for search list.
     */
    protected static ?array $cachedSearchList = null;

    /**
     * Get a rich structured list of all timezones for modern searchable comboboxes.
     */
    public static function getTimezoneSearchList(): array
    {
        if (self::$cachedSearchList !== null) {
            return self::$cachedSearchList;
        }

        $items = [];
        $seen = [];

        // 1. Popular timezones first
        foreach (self::POPULAR_TIMEZONES as $tz => $meta) {
            $offset = self::getGmtOffset($tz);
            $items[] = [
                'tz'     => $tz,
                'name'   => $meta['name'],
                'city'   => explode('/', $tz)[1] ?? $tz,
                'flag'   => $meta['flag'],
                'region' => 'Popular',
                'offset' => $offset,
            ];
            $seen[$tz] = true;
        }

        // 2. All standard IANA timezones (skip duplicates)
        foreach (DateTimeZone::listIdentifiers() as $tz) {
            if (isset($seen[$tz])) continue;
            $parts = explode('/', $tz, 2);
            $region = $parts[0] ?? 'Other';
            if (!in_array($region, ['Asia', 'America', 'Europe', 'Australia', 'Africa', 'Pacific', 'Atlantic', 'Indian', 'UTC'], true)) {
                continue;
            }
            $city = str_replace('_', ' ', $parts[1] ?? $tz);

            $flag = match($region) {
                'Asia' => '🌏',
                'America' => '🌎',
                'Europe' => '🌍',
                'Australia', 'Pacific' => '🌏',
                'Africa' => '🌍',
                default => '🌐',
            };

            $offset = self::getGmtOffset($tz);

            $items[] = [
                'tz'     => $tz,
                'name'   => "{$city} ({$region})",
                'city'   => $city,
                'flag'   => $flag,
                'region' => $region,
                'offset' => $offset,
            ];
        }

        self::$cachedSearchList = $items;
        return $items;
    }

    /**
     * Get all curated and grouped timezones for select dropdowns.
     */
    public static function getTimezonesGrouped(): array
    {
        $popular = [];
        foreach (self::POPULAR_TIMEZONES as $tz => $meta) {
            $offset = self::getGmtOffset($tz);
            $now = Carbon::now($tz)->format('h:i A');
            $popular[$tz] = "{$meta['flag']} {$meta['name']} • {$offset} ({$now})";
        }

        $allRegions = [
            'Popular'   => $popular,
            'Asia'      => [],
            'America'   => [],
            'Europe'    => [],
            'Australia' => [],
            'Africa'    => [],
            'Pacific'   => [],
            'UTC'       => ['UTC' => '🌐 UTC • GMT+00:00 (' . Carbon::now('UTC')->format('h:i A') . ')'],
        ];

        foreach (DateTimeZone::listIdentifiers() as $tz) {
            $parts = explode('/', $tz, 2);
            $region = $parts[0] ?? '';
            if (isset($allRegions[$region])) {
                $offset = self::getGmtOffset($tz);
                $now = Carbon::now($tz)->format('h:i A');
                $name = str_replace('_', ' ', $parts[1] ?? $tz);
                $allRegions[$region][$tz] = "{$name} • {$offset} ({$now})";
            }
        }

        return $allRegions;
    }

    /**
     * Helper to write a key to .env file safely.
     */
    protected static function updateEnv(string $key, string $value): void
    {
        $envPath = base_path('.env');
        if (!file_exists($envPath) || !is_writable($envPath)) {
            return;
        }

        $content = file_get_contents($envPath);
        if (preg_match("/^{$key}=/m", $content)) {
            $content = preg_replace("/^{$key}=.*/m", "{$key}={$value}", $content);
        } else {
            $content .= "\n{$key}={$value}\n";
        }

        @file_put_contents($envPath, $content);
    }
}
