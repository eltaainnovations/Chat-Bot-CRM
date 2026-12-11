<?php

namespace App\Support;

use App\Events\UserForceLogout;
use App\Helpers\TimezoneHelper;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class UserSessionManager
{
    /**
     * Invalidate all active sessions, remember tokens, and API tokens for a user
     * across every device/browser, and optionally notify active tabs to reload.
     */
    public static function invalidateAllSessions(
        User $user,
        ?string $exceptSessionId = null,
        bool $broadcast = true,
        string $reason = 'Your password was changed. Please log in again.'
    ): void {
        // 1. Clear remember_token so "Remember Me" cookies stop working everywhere.
        $user->forceFill(['remember_token' => null])->saveQuietly();

        // 2. Store a global cutoff timestamp checked on every authenticated web request
        //    (covers all session drivers: file, database, redis, array, cookie).
        Cache::forever(self::invalidationCacheKey($user->id), microtime(true));

        // 3. Immediately purge existing persisted sessions so even idle browsers lose state.
        $driver = config('session.driver', 'file');
        if ($driver === 'database') {
            self::purgeDatabaseSessions($user->id, $exceptSessionId);
        } elseif ($driver === 'file') {
            self::purgeFileSessions($user->id, $exceptSessionId);
        }

        // 4. Revoke Sanctum API tokens if present.
        try {
            if (Schema::hasTable('personal_access_tokens')) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_id', $user->id)
                    ->where('tokenable_type', $user->getMorphClass())
                    ->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('Failed revoking user API tokens', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }

        // 5. Real-time push to open browser tabs (non-blocking if Reverb is offline).
        if ($broadcast && self::isReverbReachable()) {
            try {
                broadcast(new UserForceLogout($user->id, $reason));
            } catch (\Throwable $e) {
                Log::debug('UserForceLogout broadcast skipped', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Force-logout one specific browser/device session of a user.
     */
    public static function invalidateSingleSession(
        User $user,
        string $sessionId,
        bool $broadcast = true,
        string $reason = 'You were logged out from this device by an administrator.'
    ): bool {
        $sessionId = trim($sessionId);
        if ($sessionId === '') {
            return false;
        }

        $ttlMinutes = max(60, (int) config('session.lifetime', 120) + 60);
        Cache::put(self::revokedSessionCacheKey($sessionId), true, now()->addMinutes($ttlMinutes));

        $deleted = false;
        $driver = config('session.driver', 'file');
        if ($driver === 'database') {
            try {
                $affected = DB::connection(config('session.connection'))
                    ->table(config('session.table', 'sessions'))
                    ->where('id', $sessionId)
                    ->where('user_id', $user->id)
                    ->delete();
                $deleted = $affected > 0;
            } catch (\Throwable $e) {
                Log::warning('Failed deleting single database session', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        } elseif ($driver === 'file') {
            // Prevent directory traversal
            $safeId = basename($sessionId);
            $path = rtrim((string) config('session.files', storage_path('framework/sessions')), DIRECTORY_SEPARATOR)
                . DIRECTORY_SEPARATOR . $safeId;

            if ($safeId === $sessionId && is_file($path)) {
                $raw = @file_get_contents($path);
                $loginKey = Auth::guard('web')->getName();
                $data = is_string($raw) ? @unserialize($raw, ['allowed_classes' => false]) : null;
                if (is_array($data) && isset($data[$loginKey]) && (int) $data[$loginKey] === (int) $user->id) {
                    $deleted = @unlink($path);
                }
            }
        }

        if ($broadcast && self::isReverbReachable()) {
            try {
                broadcast(new UserForceLogout($user->id, $reason, hash('sha256', $sessionId)));
            } catch (\Throwable $e) {
                Log::debug('Single UserForceLogout broadcast skipped', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }

        return $deleted;
    }

    /**
     * List all active sessions for a single user with parsed device info and formatted timestamps.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getActiveSessionsForUser(int $userId, ?string $currentSessionId = null): array
    {
        $byUser = self::getActiveSessionsByUser([$userId], $currentSessionId);
        return $byUser[$userId] ?? [];
    }

    /**
     * Load active sessions grouped by user ID in a single pass.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public static function getActiveSessionsByUser(array $userIds, ?string $currentSessionId = null): array
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        $grouped = array_fill_keys($userIds, []);
        if (empty($userIds)) {
            return $grouped;
        }

        $targetSet = array_flip($userIds);
        $driver = config('session.driver', 'file');
        $lifetimeSeconds = max(60, (int) config('session.lifetime', 120) * 60);
        $cutoffExpiry = time() - $lifetimeSeconds;
        $tz = TimezoneHelper::getSystemTimezone() ?: config('app.timezone', 'UTC');
        $loginKey = Auth::guard('web')->getName();

        $invalidatedCache = [];
        foreach ($userIds as $uid) {
            $invalidatedCache[$uid] = Cache::get(self::invalidationCacheKey($uid));
        }

        if ($driver === 'database') {
            try {
                $rows = DB::connection(config('session.connection'))
                    ->table(config('session.table', 'sessions'))
                    ->whereIn('user_id', $userIds)
                    ->where('last_activity', '>=', $cutoffExpiry)
                    ->orderByDesc('last_activity')
                    ->get();

                foreach ($rows as $row) {
                    $uid = (int) $row->user_id;
                    if (!isset($targetSet[$uid])) {
                        continue;
                    }
                    $sid = (string) $row->id;
                    if (Cache::has(self::revokedSessionCacheKey($sid))) {
                        continue;
                    }
                    $data = @unserialize(base64_decode((string) $row->payload), ['allowed_classes' => false]);
                    $data = is_array($data) ? $data : [];
                    $issuedAt = $data['auth_session_issued_at'] ?? null;
                    if ($invalidatedCache[$uid] !== null && ($issuedAt === null || (float) $issuedAt < (float) $invalidatedCache[$uid])) {
                        continue;
                    }
                    $meta = is_array($data['auth_session_meta'] ?? null) ? $data['auth_session_meta'] : [];
                    $grouped[$uid][] = self::formatSessionRecord(
                        sessionId: $sid,
                        isCurrent: $currentSessionId !== null && $sid === $currentSessionId,
                        ip: (string) ($meta['ip'] ?? $row->ip_address ?? 'Unknown IP'),
                        userAgent: (string) ($meta['user_agent'] ?? $row->user_agent ?? ''),
                        loggedInTs: (int) ($meta['logged_in_at'] ?? $row->last_activity),
                        lastActiveTs: (int) max((int) ($meta['last_activity_at'] ?? 0), (int) $row->last_activity),
                        timezone: $tz
                    );
                }
            } catch (\Throwable $e) {
                Log::warning('Failed reading database active sessions', ['error' => $e->getMessage()]);
            }
        } elseif ($driver === 'file') {
            $path = config('session.files', storage_path('framework/sessions'));
            $files = is_string($path) && is_dir($path)
                ? @glob(rtrim($path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*')
                : [];

            if (is_array($files)) {
                foreach ($files as $file) {
                    if (!is_file($file)) {
                        continue;
                    }
                    $sid = basename($file);
                    if ($sid === '.gitignore') {
                        continue;
                    }
                    $mtime = @filemtime($file) ?: 0;
                    if ($mtime < $cutoffExpiry) {
                        continue;
                    }
                    if (Cache::has(self::revokedSessionCacheKey($sid))) {
                        continue;
                    }
                    $raw = @file_get_contents($file);
                    if (!is_string($raw) || $raw === '' || !str_contains($raw, $loginKey)) {
                        continue;
                    }
                    $data = @unserialize($raw, ['allowed_classes' => false]);
                    if (!is_array($data) || !isset($data[$loginKey])) {
                        continue;
                    }
                    $uid = (int) $data[$loginKey];
                    if (!isset($targetSet[$uid])) {
                        continue;
                    }
                    $issuedAt = $data['auth_session_issued_at'] ?? null;
                    if ($invalidatedCache[$uid] !== null && ($issuedAt === null || (float) $issuedAt < (float) $invalidatedCache[$uid])) {
                        continue;
                    }
                    $meta = is_array($data['auth_session_meta'] ?? null) ? $data['auth_session_meta'] : [];
                    $grouped[$uid][] = self::formatSessionRecord(
                        sessionId: $sid,
                        isCurrent: $currentSessionId !== null && $sid === $currentSessionId,
                        ip: (string) ($meta['ip'] ?? 'Unknown IP'),
                        userAgent: (string) ($meta['user_agent'] ?? ''),
                        loggedInTs: (int) ($meta['logged_in_at'] ?? $mtime),
                        lastActiveTs: (int) max((int) ($meta['last_activity_at'] ?? 0), $mtime),
                        timezone: $tz
                    );
                }
            }
        }

        foreach ($grouped as $uid => $items) {
            usort($items, function (array $a, array $b) {
                if ($a['is_current'] !== $b['is_current']) {
                    return $a['is_current'] ? -1 : 1;
                }
                return $b['last_active_ts'] <=> $a['last_active_ts'];
            });
            $grouped[$uid] = $items;
        }

        return $grouped;
    }

    public static function invalidationCacheKey(int $userId): string
    {
        return 'user_session_invalidated_at_' . $userId;
    }

    public static function revokedSessionCacheKey(string $sessionId): string
    {
        return 'user_session_revoked_' . sha1($sessionId);
    }

    /**
     * @return array<string, mixed>
     */
    private static function formatSessionRecord(
        string $sessionId,
        bool $isCurrent,
        string $ip,
        string $userAgent,
        int $loggedInTs,
        int $lastActiveTs,
        string $timezone
    ): array {
        $parsed = self::parseUserAgent($userAgent);
        $loggedInCarbon = Carbon::createFromTimestamp($loggedInTs ?: time(), $timezone);
        $lastActiveCarbon = Carbon::createFromTimestamp($lastActiveTs ?: time(), $timezone);

        return [
            'session_id'       => $sessionId,
            'is_current'       => $isCurrent,
            'ip'               => $ip !== '' ? $ip : 'Unknown IP',
            'user_agent'       => $userAgent,
            'device_type'      => $parsed['device_type'],
            'browser'          => $parsed['browser'],
            'platform'         => $parsed['platform'],
            'device_label'     => $parsed['label'],
            'logged_in_ts'     => $loggedInTs,
            'last_active_ts'   => $lastActiveTs,
            'logged_in_at'     => $loggedInCarbon->format('d M Y, h:i A'),
            'logged_in_ago'    => $loggedInCarbon->diffForHumans(),
            'last_active_at'   => $lastActiveCarbon->format('d M Y, h:i A'),
            'last_active_ago'  => $lastActiveCarbon->diffForHumans(),
            'is_recently_seen' => (time() - $lastActiveTs) <= 300,
        ];
    }

    /**
     * Parse browser, OS, and device category cleanly from User-Agent.
     *
     * @return array{device_type: string, browser: string, platform: string, label: string}
     */
    private static function parseUserAgent(string $ua): array
    {
        if ($ua === '') {
            return [
                'device_type' => 'desktop',
                'browser'     => 'Web Browser',
                'platform'    => 'Unknown OS',
                'label'       => 'Web Session',
            ];
        }

        $deviceType = 'desktop';
        if (preg_match('/iPad|Tablet|PlayBook|Silk|(?:Android(?!.*Mobile))/i', $ua)) {
            $deviceType = 'tablet';
        } elseif (preg_match('/Mobile|iPhone|iPod|Android.*Mobile|BlackBerry|IEMobile|Opera Mini/i', $ua)) {
            $deviceType = 'mobile';
        }

        $platform = 'Unknown OS';
        if (preg_match('/iPhone|iPad|iPod/i', $ua)) {
            $platform = str_contains($ua, 'iPad') ? 'iPadOS' : 'iOS';
        } elseif (preg_match('/Android/i', $ua)) {
            $platform = 'Android';
        } elseif (preg_match('/Windows NT/i', $ua)) {
            $platform = 'Windows';
        } elseif (preg_match('/Macintosh|Mac OS X/i', $ua)) {
            $platform = 'macOS';
        } elseif (preg_match('/CrOS/i', $ua)) {
            $platform = 'ChromeOS';
        } elseif (preg_match('/Linux/i', $ua)) {
            $platform = 'Linux';
        }

        $browser = 'Browser';
        if (preg_match('/Edg(?:A|iOS)?\//i', $ua)) {
            $browser = 'Edge';
        } elseif (preg_match('/OPR\/|Opera/i', $ua)) {
            $browser = 'Opera';
        } elseif (preg_match('/Brave/i', $ua)) {
            $browser = 'Brave';
        } elseif (preg_match('/Firefox\/|FxiOS/i', $ua)) {
            $browser = 'Firefox';
        } elseif (preg_match('/Chrome\/|CriOS/i', $ua)) {
            $browser = 'Chrome';
        } elseif (preg_match('/Safari\//i', $ua)) {
            $browser = 'Safari';
        }

        return [
            'device_type' => $deviceType,
            'browser'     => $browser,
            'platform'    => $platform,
            'label'       => "{$browser} on {$platform}",
        ];
    }

    private static function purgeDatabaseSessions(int $userId, ?string $exceptSessionId = null): void
    {
        try {
            $connection = config('session.connection');
            $table = config('session.table', 'sessions');
            DB::connection($connection)
                ->table($table)
                ->where('user_id', $userId)
                ->when($exceptSessionId, fn ($q) => $q->where('id', '!=', $exceptSessionId))
                ->delete();
        } catch (\Throwable $e) {
            Log::warning('Failed purging database sessions', ['user_id' => $userId, 'error' => $e->getMessage()]);
        }
    }

    private static function purgeFileSessions(int $userId, ?string $exceptSessionId = null): void
    {
        $path = config('session.files', storage_path('framework/sessions'));
        if (!is_string($path) || !is_dir($path)) {
            return;
        }

        $loginKey = Auth::guard('web')->getName();
        $files = @glob(rtrim($path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*');
        if (!is_array($files)) {
            return;
        }

        foreach ($files as $file) {
            if (!is_file($file)) {
                continue;
            }
            $basename = basename($file);
            if ($basename === '.gitignore' || ($exceptSessionId !== null && $basename === $exceptSessionId)) {
                continue;
            }

            $raw = @file_get_contents($file);
            if (!is_string($raw) || $raw === '' || !str_contains($raw, $loginKey)) {
                continue;
            }

            $data = @unserialize($raw, ['allowed_classes' => false]);
            if (is_array($data) && isset($data[$loginKey]) && (int) $data[$loginKey] === $userId) {
                @unlink($file);
            }
        }
    }

    private static function isReverbReachable(): bool
    {
        if (config('broadcasting.default') !== 'reverb') {
            return false;
        }
        $host = config('broadcasting.connections.reverb.options.host', '127.0.0.1');
        $port = (int) config('broadcasting.connections.reverb.options.port', 8080);
        if (!$host || $port <= 0) {
            return false;
        }
        $fp = @fsockopen($host, $port, $errno, $errstr, 0.05);
        if (is_resource($fp)) {
            fclose($fp);
            return true;
        }
        return false;
    }
}
