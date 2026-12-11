<?php

// config/gowa.php

return [
    /**
     * GoWA Docker API Base URL
     */
    'api_url' => env('GOWA_API_URL', 'http://127.0.0.1:3001'),
	'user'     => env('GOWA_USER',     'admin'),
	'password' => env('GOWA_PASSWORD', 'admin'),
    /**
     * Webhook verification token (for handshake)
     * Generated during webhook setup
     */
    'webhook_verify_token' => env('GOWA_WEBHOOK_VERIFY_TOKEN', ''),

    /**
     * Webhook secret token (for signature verification)
     * Used to verify that webhook payloads come from GoWA
     */
    'webhook_secret' => env('GOWA_WEBHOOK_SECRET', ''),

    /**
     * API Key / Auth Token (if required by GoWA)
     */
    'api_key' => env('GOWA_API_KEY', ''),

    /**
     * Media storage configuration
     */
    'media' => [
        'storage_path' => env('MEDIA_STORAGE_PATH', 'public/media'),
        'max_size' => 100 * 1024 * 1024, // 100MB
        'allowed_types' => ['image', 'video', 'audio', 'document'],
        'cleanup_days' => 90, // Delete media older than 90 days
    ],

    /**
     * Webhook retry settings
     */
    'webhook' => [
        'max_retries' => 3,
        'timeout' => 30,
        'log_channel' => 'webhook',
    ],

    /**
     * Message retention
     */
    'retention' => [
        'days' => 365,
        'delete_media_only' => true, // Only delete media, keep records
    ],

    /**
     * Outbound send rate limit & Anti-Ban Protection
     *
     * Unofficial GoWA instances get banned/blocked if too many messages are
     * sent too quickly. This caps total outbound messages (text + media,
     * from ANY user — admin or team member) per rolling 60-second window.
     * Enforced at 20 msgs/min to ensure physical human-like traffic.
     */
    'rate_limit' => [
        'per_minute'        => (int) env('GOWA_RATE_LIMIT_PER_MINUTE', 20),
        'min_delay_ms'      => (int) env('GOWA_MIN_DELAY_MS', 1500),
        'max_cold_messages' => (int) env('GOWA_MAX_COLD_MESSAGES', 3),
    ],
'max_auto_download_bytes' => env('GOWA_MAX_AUTO_DOWNLOAD_MB', 100) * 1024 * 1024,
];
