<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * SendRateLimiter
 *
 * WhatsApp Anti-Ban Protection Suite for Shared Team Numbers.
 *
 * Tracks and controls outbound WhatsApp traffic to protect the single linked
 * device from being restricted or banned by Meta:
 *
 * 1. Global Minute Rate Limiting (Caps total messages per rolling 60s window across all agents).
 * 2. Socket Anti-Collision Pacing (Ensures concurrent sends from different agents are staggered
 *    with a natural 1.2s - 2.0s human buffer instead of bursting at 0ms).
 * 3. Per-Recipient Frequency Tracking (Helps avoid spamming a single contact).
 */
class SendRateLimiter
{
    /** Seconds in the rolling window this counter tracks. */
    protected const WINDOW_SECONDS = 60;

    /** Cache entries live a little past the window so reads never race a reset. */
    protected const TTL_SECONDS = 65;

    /** Cache key for rolling minute counter. */
    protected function cacheKey(?int $forTimestamp = null): string
    {
        $minuteBucket = floor(($forTimestamp ?? time()) / self::WINDOW_SECONDS);

        return 'wa_send_rate:' . $minuteBucket;
    }

    /**
     * Record one outbound message and return the new count for this minute.
     * Optionally tracks recipient phone number for recipient-level rate safety.
     */
    public function recordSend(?string $recipient = null): int
    {
        try {
            $key = $this->cacheKey();
            Cache::add($key, 0, self::TTL_SECONDS);
            $newCount = (int) Cache::increment($key);

            // Update last send timestamp for anti-collision pacing
            Cache::put('wa_last_send_microtime', microtime(true), 15);

            // Track per-recipient hourly count
            if ($recipient) {
                $cleanPhone = preg_replace('/\D/', '', $recipient);
                if ($cleanPhone) {
                    $recpKey = 'wa_recp_rate:' . $cleanPhone . ':' . floor(time() / 3600);
                    Cache::add($recpKey, 0, 3700);
                    Cache::increment($recpKey);
                }
            }

            return $newCount;
        } catch (\Throwable $e) {
            Log::warning('SendRateLimiter recordSend failed silently', ['error' => $e->getMessage()]);
            return 1;
        }
    }

    /**
     * Stagger concurrent outgoing sends with natural human pacing.
     * Prevents 2+ agents from firing socket packets at the exact same millisecond.
     */
    public function paceSend(): void
    {
        try {
            $minDelayMs = (int) config('gowa.rate_limit.min_delay_ms', 1500); // 1.5s
            if ($minDelayMs <= 0) {
                return;
            }

            $minDelaySec = $minDelayMs / 1000.0;
            $lastSend    = (float) Cache::get('wa_last_send_microtime', 0);
            $now         = microtime(true);
            $elapsed     = $now - $lastSend;

            if ($lastSend > 0 && $elapsed < $minDelaySec) {
                // Sleep the remaining time + random human jitter (100ms - 300ms)
                $sleepMicros = (int) (($minDelaySec - $elapsed + (rand(100, 300) / 1000.0)) * 1000000);
                if ($sleepMicros > 0 && $sleepMicros < 4000000) { // Safety ceiling: max 4s sleep
                    usleep($sleepMicros);
                }
            }

            // Immediately mark this thread's execution time
            Cache::put('wa_last_send_microtime', microtime(true), 15);
        } catch (\Throwable $e) {
            // Never break outgoing messages if cache or timing throws
            Log::warning('SendRateLimiter paceSend bypassed', ['error' => $e->getMessage()]);
        }
    }

    /** How many messages have gone out in the current rolling minute. */
    public function currentCount(): int
    {
        try {
            return (int) Cache::get($this->cacheKey(), 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** The configured safety cap for the current rolling minute. */
    public function limit(): int
    {
        return (int) config('gowa.rate_limit.per_minute', 20);
    }

    /** Whether sending right now would exceed the configured limit. */
    public function isAtLimit(): bool
    {
        return $this->currentCount() >= $this->limit();
    }

    /**
     * Seconds remaining until the current minute bucket resets to 0/limit.
     */
    public function secondsUntilReset(): int
    {
        $remaining = self::WINDOW_SECONDS - (time() % self::WINDOW_SECONDS);
        return max(1, $remaining);
    }

    /**
     * Number of messages sent to a specific contact in the current hour.
     */
    public function recipientHourlyCount(string $recipient): int
    {
        try {
            $cleanPhone = preg_replace('/\D/', '', $recipient);
            if (!$cleanPhone) return 0;

            $recpKey = 'wa_recp_rate:' . $cleanPhone . ':' . floor(time() / 3600);
            return (int) Cache::get($recpKey, 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
