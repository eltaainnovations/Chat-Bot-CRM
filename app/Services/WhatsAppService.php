<?php

namespace App\Services;

use App\Services\SendRateLimiter;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * WhatsAppService — GoWA Docker Edition (Full API)
 *
 * Sends device_id both as X-Device-Id header AND ?device_id= query param.
 */
class WhatsAppService
{
    protected string $apiUrl;
    protected string $basicAuth;
    public    string $deviceId;
    protected SendRateLimiter $rateLimiter;

    public function __construct()
    {
        $rawUrl            = Setting::getEncrypted('GOWA_API_URL') ?: rtrim(config('gowa.api_url', env('GOWA_API_URL', 'http://127.0.0.1:3001')), '/');
        $this->apiUrl      = preg_replace('#^http(s)?://localhost(:|/|$)#i', 'http$1://127.0.0.1$2', $rawUrl);
        $user              = Setting::getEncrypted('GOWA_USER') ?: config('gowa.user', env('GOWA_USER', 'admin'));
        $pass              = Setting::getEncrypted('GOWA_PASSWORD') ?: config('gowa.password', env('GOWA_PASSWORD', 'admin'));
        $this->basicAuth   = base64_encode("{$user}:{$pass}");
        $this->deviceId    = Setting::getEncrypted('GOWA_DEVICE_ID') ?: env('GOWA_DEVICE_ID', '');
        $this->rateLimiter = new SendRateLimiter();
    }

    /**
     * Scope this service instance to a specific WhatsApp device.
     */
    public function forDevice(string $deviceId): self
    {
        $clone = clone $this;
        $clone->deviceId = $deviceId;
        return $clone;
    }

    /**
     * Scope this service instance to a specific WhatsApp device by connected phone number.
     */
    public function forPhone(?string $phone): self
    {
        if (empty($phone)) {
            return $this;
        }
        $digits = preg_replace('/\D/', '', $phone);
        if (!$digits) {
            return $this;
        }
        $device = \App\Models\WhatsAppDevice::whereRaw(
            "REPLACE(REPLACE(REPLACE(REPLACE(phone_number, '+', ''), ' ', ''), '-', ''), '(', '') = ?",
            [$digits]
        )
            ->orderByRaw("CASE WHEN status = 'connected' THEN 0 ELSE 1 END")
            ->first();
        if ($device && !empty($device->device_id)) {
            return $this->forDevice($device->device_id);
        }
        return $this;
    }

    /**
     * Build a multipart-ready PendingRequest carrying Basic Auth + X-Device-Id.
     */
    protected function multipartHttp(int $timeout = 60): \Illuminate\Http\Client\PendingRequest
    {
        $headers = [
            'Authorization' => 'Basic ' . $this->basicAuth,
            'Accept'        => 'application/json',
        ];
        if ($this->deviceId) {
            $headers['X-Device-Id'] = $this->deviceId;
        }
        return Http::withHeaders($headers)->timeout($timeout);
    }

    /* ── URL builder ────────────────────────────────────────────────────── */
    protected function url(string $path): string
    {
        $base = $this->apiUrl . $path;
        if ($this->deviceId) {
            $sep = str_contains($path, '?') ? '&' : '?';
            return $base . $sep . 'device_id=' . urlencode($this->deviceId);
        }
        return $base;
    }

    /* ── HTTP client ────────────────────────────────────────────────────── */
    protected function http(): \Illuminate\Http\Client\PendingRequest
    {
        $headers = [
            'Authorization' => 'Basic ' . $this->basicAuth,
            'Accept'        => 'application/json',
            'Content-Type'  => 'application/json',
        ];
        if ($this->deviceId) {
            $headers['X-Device-Id'] = $this->deviceId;
        }
        return Http::withHeaders($headers)->timeout(30);
    }

    /* ════════════════════════════════════════════════════════════════════
     |  SEND — Text / Media
     ╚════════════════════════════════════════════════════════════════════ */

    public function sendMessage(string $to, string $messageBody, ?string $replyMessageId = null, array $mentions = [], bool $isForwarded = false): array
    {
        $to      = $this->normalizePhone($to);
        $payload = [
            'phone'   => $to,
            'message' => $messageBody,
        ];
        if ($replyMessageId) {
            $payload['reply_message_id'] = $replyMessageId;
        }
        if ($isForwarded) {
            $payload['is_forwarded'] = true;
        }
        if (!empty($mentions)) {
            // GOWA requires full WhatsApp JIDs (phone@s.whatsapp.net) for mentions
            // so the recipient gets the native "Mentioned you" notification.
            $payload['mentions'] = array_values(array_unique(array_map(
                function ($p) {
                    $digits = preg_replace('/\D/', '', (string) $p);
                    // Already a full JID? leave it, otherwise append @s.whatsapp.net
                    return str_contains((string) $p, '@') ? (string) $p : $digits . '@s.whatsapp.net';
                },
                $mentions
            )));
        }

        $this->rateLimiter->paceSend();
        $response = $this->http()->post($this->url('/send/message'), $payload);
        $this->rateLimiter->recordSend($to);
        Log::info('GoWA sendMessage', ['to' => $to, 'mentions' => $mentions, 'forwarded' => $isForwarded, 'status' => $response->status()]);
        return $this->normalizeResponse($response->json() ?? [], $response->status());
    }

    /**
     * Forward an existing WhatsApp message natively via GoWA (`/message/{id}/forward`)
     * so WhatsApp sets the native Forwarded header cleanly across all message types.
     */
    public function forwardMessage(string $to, string $sourceWaMessageId, bool $forceReupload = true): array
    {
        $to = $this->resolveJid($to);
        $this->rateLimiter->paceSend();
        $response = $this->http()->post($this->url('/message/' . rawurlencode($sourceWaMessageId) . '/forward'), [
            'phone'          => $to,
            'force_reupload' => $forceReupload,
        ]);
        $this->rateLimiter->recordSend($to);
        Log::info('GoWA forwardMessage', [
            'to'       => $to,
            'sourceId' => $sourceWaMessageId,
            'status'   => $response->status(),
            'response' => $response->json(),
        ]);
        return $this->normalizeResponse($response->json() ?? [], $response->status());
    }
    /** Resolve a group's participants into mention candidates: [{phone, name}]. */
public function getGroupParticipants(string $groupId): array
{
    $info = $this->getGroupInfo($groupId);
    return $info['results']['Participants'] ?? [];
}

    /**
     * Send an image via URL (uses multipart/form-data with image_url field).
     * GoWA requires multipart even for URL-based sends.
     */
    public function sendImage(string $to, string $imageUrl, string $caption = '', bool $isForwarded = false): array
    {
        $to       = $this->resolveJid($to);
        $payload  = [
            'phone'     => $to,
            'image_url' => $imageUrl,
            'caption'   => $caption,
            'compress'  => false,
        ];
        if ($isForwarded) {
            $payload['is_forwarded'] = true;
        }

        $this->rateLimiter->paceSend();
        $response = $this->multipartHttp(60)
            ->post($this->url('/send/image'), $payload);

        Log::info('GoWA sendImage (url)', [
            'to'     => $to,
            'status' => $response->status(),
            'response' => $response->json(),
        ]);

        $this->rateLimiter->recordSend($to);
        return $this->normalizeResponse($response->json() ?? []);
    }

    /**
     * Send an image from a local file path using multipart/form-data upload.
     *
     * GoWA's /send/image endpoint ONLY accepts multipart/form-data — NOT JSON.
     * The image must be attached as a file field named "image".
     *
     * curl equivalent:
     *   curl -X POST http://localhost:3000/send/image \
     *        --form "phone=91XXXXXXXXXX@s.whatsapp.net" \
     *        --form "caption=Hello" \
     *        --form "image=@/path/to/file.jpg"
     */
    public function sendImageFile(string $to, string $localPath, string $caption = '', bool $isForwarded = false): array
    {
        if (!file_exists($localPath) || !is_readable($localPath)) {
            Log::error('GoWA sendImageFile: file not found or unreadable', ['path' => $localPath]);
            return ['messages' => [], '_gowa' => ['error' => 'File not found: ' . $localPath]];
        }

        $to       = $this->resolveJid($to);
        $mime     = mime_content_type($localPath) ?: 'image/jpeg';
        $filename = basename($localPath);

        $form = [
            'phone'    => $to,
            'caption'  => $caption,
            'compress' => false,
        ];
        if ($isForwarded) {
            $form['is_forwarded'] = 'true';
        }

        $this->rateLimiter->paceSend();
        $response = $this->multipartHttp(60)
            ->attach('image', fopen($localPath, 'r'), $filename, ['Content-Type' => $mime])
            ->post($this->url('/send/image'), $form);

        Log::info('GoWA sendImageFile', [
            'to'       => $to,
            'file'     => $filename,
            'mime'     => $mime,
            'status'   => $response->status(),
            'response' => $response->json(),
        ]);

        $this->rateLimiter->recordSend($to);
        return $this->normalizeResponse($response->json() ?? [], $response->status());
    }

    /**
     * @deprecated Use sendImageFile() instead — base64 not accepted by GoWA.
     */
    public function sendImageBase64(string $to, string $localPath, string $caption = ''): array
    {
        return $this->sendImageFile($to, $localPath, $caption);
    }

    /**
     * Send a video from a local file path.
     *
     * GoWA /send/video requires multipart/form-data with field: video=@file
     *
     * curl equivalent:
     *   curl -X POST http://localhost:3000/send/video \
     *        --form "phone=91XXXXXXXXXX@s.whatsapp.net" \
     *        --form "caption=Hello" \
     *        --form "video=@/path/to/video.mp4"
     */
    public function sendVideoFile(string $to, string $localPath, string $caption = '', bool $isForwarded = false): array
    {
        if (!file_exists($localPath) || !is_readable($localPath)) {
            Log::error('GoWA sendVideoFile: file not found', ['path' => $localPath]);
            return ['messages' => [], '_gowa' => ['error' => 'File not found: ' . $localPath]];
        }

        $to       = $this->resolveJid($to);
        $mime     = mime_content_type($localPath) ?: 'video/mp4';
        $filename = basename($localPath);

        // Videos can be large — override PHP's default max_execution_time so the
        // HTTP upload to GoWA doesn't get killed mid-transfer by the PHP watchdog.
        set_time_limit(300);

        $form = [
            'phone'    => $to,
            'caption'  => $caption,
            'compress' => false,
        ];
        if ($isForwarded) {
            $form['is_forwarded'] = 'true';
        }

        $this->rateLimiter->paceSend();
        $response = $this->multipartHttp(120)
            ->attach('video', fopen($localPath, 'r'), $filename, ['Content-Type' => $mime])
            ->post($this->url('/send/video'), $form);

        Log::info('GoWA sendVideoFile', [
            'to'       => $to,
            'file'     => $filename,
            'mime'     => $mime,
            'status'   => $response->status(),
            'response' => $response->json(),
        ]);

        $this->rateLimiter->recordSend($to);
        return $this->normalizeResponse($response->json() ?? [], $response->status());
    }

    /**
     * Send a video via URL by downloading it first, then uploading to GoWA.
     *
     * GoWA's /send/video endpoint ONLY accepts multipart/form-data file uploads —
     * it cannot fetch a URL on its own (especially when APP_URL is localhost and
     * GoWA runs inside Docker). We therefore download the file to a temp path and
     * delegate to sendVideoFile().
     *
     * This method is kept for backward compatibility (sendGif, sendMediaById).
     */
    public function sendVideo(string $to, string $videoUrl, string $caption = '', bool $isForwarded = false): array
    {
        // If the caller already has a local path, use it directly.
        if (file_exists($videoUrl)) {
            return $this->sendVideoFile($to, $videoUrl, $caption, $isForwarded);
        }

        // Download the remote URL to a temp file, then upload via multipart.
        try {
            $ext      = pathinfo(parse_url($videoUrl, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'mp4';
            $tmpPath  = sys_get_temp_dir() . '/gowa_video_' . uniqid('', true) . '.' . $ext;
            $bytes    = Http::withHeaders(['Authorization' => 'Basic ' . $this->basicAuth])
                ->timeout(120)
                ->get($videoUrl)
                ->body();
            file_put_contents($tmpPath, $bytes);
            $result = $this->sendVideoFile($to, $tmpPath, $caption, $isForwarded);
        } finally {
            if (isset($tmpPath) && file_exists($tmpPath)) {
                @unlink($tmpPath);
            }
        }

        return $result;
    }

    /**
     * Send a document/file from a local file path.
     *
     * GoWA /send/file requires multipart/form-data with field: file=@file
     *
     * curl equivalent:
     *   curl -X POST http://localhost:3000/send/file \
     *        --form "phone=91XXXXXXXXXX@s.whatsapp.net" \
     *        --form "caption=Invoice" \
     *        --form "file=@/path/to/document.pdf"
     */
    public function sendDocumentFile(string $to, string $localPath, string $origFilename = '', string $caption = '', bool $isForwarded = false): array
    {
        if (!file_exists($localPath) || !is_readable($localPath)) {
            Log::error('GoWA sendDocumentFile: file not found', ['path' => $localPath]);
            return ['messages' => [], '_gowa' => ['error' => 'File not found: ' . $localPath]];
        }

        $to       = $this->resolveJid($to);
        $mime     = mime_content_type($localPath) ?: 'application/octet-stream';
        $filename = $origFilename ?: basename($localPath);

        // Large documents can exceed PHP's default max_execution_time — override it.
        set_time_limit(300);

        $form = [
            'phone'   => $to,
            'caption' => $caption,
        ];
        if ($isForwarded) {
            $form['is_forwarded'] = 'true';
        }

        $this->rateLimiter->paceSend();
        $response = $this->multipartHttp(120)
            ->attach('file', fopen($localPath, 'r'), $filename, ['Content-Type' => $mime])
            ->post($this->url('/send/file'), $form);

        Log::info('GoWA sendDocumentFile', [
            'to'       => $to,
            'file'     => $filename,
            'mime'     => $mime,
            'status'   => $response->status(),
            'response' => $response->json(),
        ]);

        $this->rateLimiter->recordSend($to);
        return $this->normalizeResponse($response->json() ?? []);
    }

    /** @deprecated Use sendDocumentFile() — kept for backward compatibility */
    public function sendDocument(string $to, string $docUrl, string $filename = 'file', string $caption = ''): array
    {
        return $this->normalizeResponse([]);
    }

    /**
     * Send audio from a local file path.
     *
     * GoWA /send/audio requires multipart/form-data with field: audio=@file
     *
     * curl equivalent:
     *   curl -X POST http://localhost:3000/send/audio \
     *        --form "phone=91XXXXXXXXXX@s.whatsapp.net" \
     *        --form "audio=@/path/to/audio.ogg"
     */
    public function sendAudioFile(string $to, string $localPath, bool $isForwarded = false): array
    {
        if (!file_exists($localPath) || !is_readable($localPath)) {
            Log::error('GoWA sendAudioFile: file not found', ['path' => $localPath]);
            return ['messages' => [], '_gowa' => ['error' => 'File not found: ' . $localPath]];
        }

        $to       = $this->resolveJid($to);
        $mime     = mime_content_type($localPath) ?: 'audio/ogg';
        $filename = basename($localPath);
        
        // GoWA strictly validates audio MIME types and rejects "video/webm", "audio/webm",
        // and "audio/mp4" with HTTP 400.
        // Crucially, if we send "audio/ogg", GoWA assumes the file is ALREADY an OGG Opus
        // container and skips FFmpeg conversion (isAlreadyOgg = true). This causes raw WebM
        // bytes to be sent to WhatsApp, which mobile WhatsApp clients cannot decode, showing:
        // "This audio is not available because something is wrong with the audio file".
        //
        // By presenting in-browser WebM recordings as "audio/mp3" with a ".mp3" filename:
        // 1. GoWA's validation passes (audio/mp3 is an allowed type).
        // 2. GoWA detects it is not an OGG container (isAlreadyOgg = false).
        // 3. GoWA automatically runs its internal FFmpeg:
        //    ffmpeg -i input -c:a libopus -b:a 64k -vbr on -application voip -ar 48000 -ac 1 output.ogg
        //    which converts the WebM audio into a true, standard WhatsApp PTT OGG Opus file with waveform.
        if (
            str_contains($mime, 'webm') ||
            str_contains($mime, 'mp4') ||
            str_ends_with(strtolower($filename), '.webm') ||
            str_ends_with(strtolower($filename), '.mp4')
        ) {
            $mime     = 'audio/mp3';
            $filename = pathinfo($filename, PATHINFO_FILENAME) . '.mp3';
        }

        $headers = [
            'Authorization' => 'Basic ' . $this->basicAuth,
            'Accept'        => 'application/json',
        ];
        if ($this->deviceId) {
            $headers['X-Device-Id'] = $this->deviceId;
        }

        $form = [
            'phone' => $to,
            'ptt'   => true, // Send as Push-To-Talk / Voice Note
        ];
        if ($isForwarded) {
            $form['is_forwarded'] = 'true';
        }

        $this->rateLimiter->paceSend();
        $response = $this->multipartHttp(60)
            ->attach('audio', fopen($localPath, 'r'), $filename, ['Content-Type' => $mime])
            ->post($this->url('/send/audio'), $form);

        Log::info('GoWA sendAudioFile', [
            'to'       => $to,
            'file'     => $filename,
            'mime'     => $mime,
            'status'   => $response->status(),
            'response' => $response->json(),
        ]);

        $this->rateLimiter->recordSend($to);
        return $this->normalizeResponse($response->json() ?? [], $response->status());
    }

    /** @deprecated Use sendAudioFile() — kept for backward compatibility */
    public function sendAudio(string $to, string $audioUrl): array
    {
        return $this->normalizeResponse([]);
    }

    public function sendSticker(string $to, string $stickerUrl): array
    {
        $to       = $this->normalizePhone($to);
        $response = $this->http()->post($this->url('/send/sticker'), [
            'phone'   => $to,
            'sticker' => $stickerUrl,
        ]);
        $this->rateLimiter->recordSend();
        Log::info('GoWA sendSticker', ['to' => $to, 'status' => $response->status()]);
        return $this->normalizeResponse($response->json() ?? []);
    }

    public function sendContact(string $to, string $firstName, string $lastName = '', string $phone = '', string $email = ''): array
    {
        $to       = $this->normalizePhone($to);
        $response = $this->http()->post($this->url('/send/contact'), [
            'phone'         => $to,
            'contact_phone' => $phone ?: $to,
            'contact_name'  => trim("$firstName $lastName"),
        ]);
        $this->rateLimiter->recordSend($to);
        return $this->normalizeResponse($response->json() ?? []);
    }

    public function sendLocation(string $to, float $lat, float $lng, string $name = '', string $address = ''): array
    {
        $to       = $this->normalizePhone($to);
        $response = $this->http()->post($this->url('/send/location'), [
            'phone'     => $to,
            'latitude'  => (string) $lat,
            'longitude' => (string) $lng,
            'name'      => $name,
            'address'   => $address,
        ]);
        Log::info('GoWA sendLocation', [
            'to'       => $to,
            'lat'      => $lat,
            'lng'      => $lng,
            'status'   => $response->status(),
            'response' => $response->json(),
        ]);
        $this->rateLimiter->recordSend($to);
        return $this->normalizeResponse($response->json() ?? []);
    }

    /**
     * Send a poll message.
     * @param  array<string>  $options  Up to 12 options
     */
    public function sendPoll(string $to, string $question, array $options, bool $multiAnswer = false): array
    {
        $to       = $this->normalizePhone($to);
        $response = $this->http()->post($this->url('/send/poll'), [
            'phone'         => $to,
            'question'      => $question,
            'options'       => $options,
            'multi_answer'  => $multiAnswer,
        ]);
        $this->rateLimiter->recordSend();
        Log::info('GoWA sendPoll', ['to' => $to, 'status' => $response->status()]);
        return $this->normalizeResponse($response->json() ?? []);
    }

    /**
     * Send a link with preview.
     */
    public function sendLink(string $to, string $url, string $caption = ''): array
    {
        $to       = $this->normalizePhone($to);
        $response = $this->http()->post($this->url('/send/link'), [
            'phone'   => $to,
            'link'    => $url,
            'caption' => $caption,
        ]);
        $this->rateLimiter->recordSend();
        Log::info('GoWA sendLink', ['to' => $to, 'status' => $response->status()]);
        return $this->normalizeResponse($response->json() ?? []);
    }

    /**
     * Set your own presence (available / unavailable).
     * @param  string  $presence  'available' | 'unavailable'
     */
    public function sendPresence(string $presence = 'available'): array
    {
        $response = $this->http()->post($this->url('/send/presence'), [
            'presence' => $presence,
        ]);
        Log::info('GoWA sendPresence', ['presence' => $presence, 'status' => $response->status()]);
        return $response->json() ?? [];
    }

    /**
     * Send typing / paused indicator to a specific chat.
     * @param  string  $presence  'composing' | 'paused'
     */
    public function sendChatPresence(string $to, string $presence = 'composing'): array
    {
        $to       = $this->normalizePhone($to);
        $response = $this->http()->post($this->url('/send/chat-presence'), [
            'phone'    => $to,
            'presence' => $presence,
        ]);
        Log::info('GoWA sendChatPresence', ['to' => $to, 'presence' => $presence]);
        return $response->json() ?? [];
    }

    public function sendGif(string $to, string $gifUrl, string $caption = ''): array
    {
        return $this->sendVideo($to, $gifUrl, $caption);
    }

    /* ════════════════════════════════════════════════════════════════════
     |  MESSAGE MANAGEMENT
     ╚════════════════════════════════════════════════════════════════════ */

    /**
     * Delete a message from your own device (only removes from your view).
     */
    public function deleteMessage(string $waMessageId, string $phone): array
    {
        $phone    = $this->resolveJid($phone);
        $response = $this->http()->post($this->url("/message/{$waMessageId}/delete"), [
            'phone'      => $phone,
        ]);
        if (!$response->successful()) {
            throw new \Exception("GoWA Error {$response->status()}: " . $response->body());
        }
        return $response->json() ?? [];
    }

    /**
     * Revoke (unsend) a message for everyone.
     */
    public function revokeMessage(string $waMessageId, string $phone): array
    {
        $phone    = $this->resolveJid($phone);
        $response = $this->http()->post($this->url("/message/{$waMessageId}/revoke"), [
            'phone'      => $phone,
        ]);
        if (!$response->successful()) {
            throw new \Exception("GoWA Error {$response->status()}: " . $response->body());
        }
        return $response->json() ?? [];
    }

    /**
     * React to a message with an emoji.
     * @param  string  $emoji  e.g. '👍', '❤️', '' (empty string = remove reaction)
     */
    public function reactToMessage(string $waMessageId, string $phone, string $emoji): array
    {
        $phone = $this->resolveJid($phone);

        // Confirmed via manual curl test: POST /message/{message_id}/reaction
        // body: {"phone": "...", "emoji": "..."} — empty emoji clears the reaction.
        $response = $this->http()->post($this->url("/message/{$waMessageId}/reaction"), [
            'phone' => $phone,
            'emoji' => $emoji,
        ]);

        Log::info('GoWA reactToMessage', [
            'id' => $waMessageId,
            'emoji' => $emoji,
            'status' => $response->status(),
            'body' => $response->body(),
        ]);

        return $response->json() ?? [];
    }
    /**
     * Edit/update a sent text message.
     */
    public function updateMessage(string $waMessageId, string $phone, string $newText): array
    {
        $phone    = $this->normalizePhone($phone);
        $response = $this->http()->post($this->url('/message/' . $waMessageId . '/update'), [
            'phone'   => $phone,
            'message' => $newText,
        ]);
        Log::info('GoWA updateMessage', ['id' => $waMessageId, 'status' => $response->status(), 'body' => $response->body()]);

        $json = $response->json() ?? [];
        // GoWA only confirmed the edit if the HTTP call itself succeeded (2xx).
        // Previously this was ignored entirely, so a rejected edit (e.g. message
        // too old / not editable) looked identical to a successful one.
        $json['_http_ok'] = $response->successful();

        return $json;
    }

    /**
     * Mark a message as read — triggers blue double tick on the sender's phone.
     * Primary GoWA endpoint: POST /message/:message_id/read
     */
    public function markMessageRead(string $waMessageId, string $phone = ''): array
    {
        $cleanId = trim($waMessageId);
        if (empty($cleanId)) {
            return [];
        }

        $payload = [];
        if (!empty($phone)) {
            $payload['phone'] = $this->normalizePhone($phone);
        }

        $response = $this->http()->post($this->url("/message/{$cleanId}/read"), $payload);
        Log::info('GoWA markMessageRead', [
            'id'     => $cleanId,
            'phone'  => $phone,
            'status' => $response->status(),
            'body'   => $response->body()
        ]);

        if (!$response->successful() && in_array($response->status(), [404, 405])) {
            $fallback = $this->http()->post($this->url('/message/mark-read'), array_merge($payload, [
                'message_id' => $cleanId,
            ]));
            if ($fallback->successful()) {
                return $fallback->json() ?? [];
            }
        }

        return $response->json() ?? [];
    }

    /**
     * Mark an audio message or voice note as played — turns microphone icon blue.
     * GoWA endpoint: POST /message/:message_id/played
     */
    public function markMessagePlayed(string $waMessageId, string $phone = ''): array
    {
        $cleanId = trim($waMessageId);
        if (empty($cleanId)) {
            return [];
        }

        $payload = [];
        if (!empty($phone)) {
            $payload['phone'] = $this->normalizePhone($phone);
        }

        $response = $this->http()->post($this->url("/message/{$cleanId}/played"), $payload);
        Log::info('GoWA markMessagePlayed', [
            'id'     => $cleanId,
            'phone'  => $phone,
            'status' => $response->status(),
        ]);
        return $response->json() ?? [];
    }

    /* ════════════════════════════════════════════════════════════════════
     |  GROUP MANAGEMENT
     ╚════════════════════════════════════════════════════════════════════ */

    /** List all groups the device is a member of.
     *  GoWA uses GET /group/list (not GET /group which returns 405).
     *  Falls back to /group/joined if /group/list also fails.
     */
    public function listGroups(): array
    {
        // Try /group/list first
        $response = $this->http()->get($this->url('/group/list'));
        Log::info('GoWA listGroups /group/list', ['status' => $response->status()]);
        if ($response->successful()) {
            return $response->json() ?? [];
        }

        // Fallback: /group/joined
        $response = $this->http()->get($this->url('/group/joined'));
        Log::info('GoWA listGroups /group/joined fallback', ['status' => $response->status()]);
        return $response->json() ?? [];
    }

    /**
     * Create a new group.
     * @param  array<string>  $participants  Phone numbers to add
     */
    public function createGroup(string $name, array $participants): array
    {
        $participants = array_map([$this, 'normalizePhone'], $participants);
        $response = $this->http()->post($this->url('/group'), [
            'name'         => $name,
            'participants' => $participants,
        ]);
        Log::info('GoWA createGroup', ['name' => $name, 'status' => $response->status()]);
        return $response->json() ?? [];
    }

    /** Join a group using an invite link. */
    public function joinGroupWithLink(string $inviteLink): array
    {
        $response = $this->http()->post($this->url('/group/join-with-link'), [
            'link' => $inviteLink,
        ]);
        Log::info('GoWA joinGroup', ['status' => $response->status()]);
        return $response->json() ?? [];
    }

    /** Preview group info from an invite link (no need to join). */
    public function getGroupPreview(string $inviteLink): array
    {
        $response = $this->http()->get($this->url('/group/preview'), ['link' => $inviteLink]);
        return $response->json() ?? [];
    }

    /**
     * Manage participants in a group.
     * @param  string  $action  'add' | 'remove' | 'promote' | 'demote'
     * @param  array<string>  $participants
     */
    public function manageGroupParticipants(string $groupId, string $action, array $participants): array
    {
        $participants = array_map([$this, 'normalizePhone'], $participants);
        $response = $this->http()->post($this->url('/group/participants'), [
            'group_id'     => $groupId,
            'action'       => $action,
            'participants' => $participants,
        ]);
        Log::info('GoWA groupParticipants', ['group' => $groupId, 'action' => $action, 'status' => $response->status()]);
        return $response->json() ?? [];
    }

    /** Set group profile photo (URL or local path accessible by GoWA). */
    public function setGroupPhoto(string $groupId, string $photoUrl): array
    {
        $response = $this->http()->post($this->url('/group/photo'), [
            'group_id' => $groupId,
            'photo'    => $photoUrl,
        ]);
        Log::info('GoWA setGroupPhoto', ['group' => $groupId, 'status' => $response->status()]);
        return $response->json() ?? [];
    }

    /** Rename a group. */
    public function setGroupName(string $groupId, string $name): array
    {
        $response = $this->http()->post($this->url('/group/name'), [
            'group_id' => $groupId,
            'name'     => $name,
        ]);
        Log::info('GoWA setGroupName', ['group' => $groupId, 'name' => $name, 'status' => $response->status()]);
        return $response->json() ?? [];
    }

    /** Lock or unlock a group (restrict who can edit group info). */
    public function setGroupLocked(string $groupId, bool $locked): array
    {
        $response = $this->http()->post($this->url('/group/locked'), [
            'group_id' => $groupId,
            'locked'   => $locked,
        ]);
        Log::info('GoWA setGroupLocked', ['group' => $groupId, 'locked' => $locked, 'status' => $response->status()]);
        return $response->json() ?? [];
    }

    /** Enable/disable announcement mode (only admins can send). */
    public function setGroupAnnouncement(string $groupId, bool $announce): array
    {
        $response = $this->http()->post($this->url('/group/announcement'), [
            'group_id'     => $groupId,
            'announcement' => $announce,
        ]);
        Log::info('GoWA setGroupAnnouncement', ['group' => $groupId, 'announce' => $announce, 'status' => $response->status()]);
        return $response->json() ?? [];
    }

    /** Set or clear the group description/topic. */
    public function setGroupTopic(string $groupId, string $topic): array
    {
        $response = $this->http()->post($this->url('/group/topic'), [
            'group_id' => $groupId,
            'topic'    => $topic,
        ]);
        Log::info('GoWA setGroupTopic', ['group' => $groupId, 'status' => $response->status()]);
        return $response->json() ?? [];
    }

    /** Get the invite link for a group. */
    public function getGroupInviteLink(string $groupId): array
    {
        $response = $this->http()->get($this->url('/group/invite-link'), ['group_id' => $groupId]);
        return $response->json() ?? [];
    }

    /** Get detailed info about a group by its JID. */
    public function getGroupInfo(string $groupId): array
    {
        $response = $this->http()->get($this->url('/group/info'), ['group_id' => $groupId]);
        return $response->json() ?? [];
    }

    /* ════════════════════════════════════════════════════════════════════
     |  ACCOUNT
     ╚════════════════════════════════════════════════════════════════════ */

    /** Look up a user's profile photo by phone number. */
    public function getUserAvatar(string $phone, bool $isForce = false): array
    {
        // resolveJid appends @s.whatsapp.net for plain phone numbers so GoWA
        // can look up the correct JID. normalizePhone only strips non-digits,
        // leaving bare numbers that GoWA cannot match — causing empty results.
        $phone  = $this->resolveJid($phone);
        $params = ['phone' => $phone];
        if ($isForce) {
            $params['is_force'] = 'true';
        }
        $response = $this->http()->get($this->url('/user/avatar'), $params);
        return $response->json() ?? [];
    }

    /**
     * Fetch own avatar with is_force=true to bypass GoWA internal cache.
     * Picks up profile picture changes made directly from the phone.
     */
    public function getMyAvatar(string $phone): array
    {
        $phone    = $this->resolveJid($phone);
        $response = $this->http()->get($this->url('/user/avatar'), [
            'phone'    => $phone,
            'is_force' => 'true',
        ]);
        Log::info('GoWA getMyAvatar', ['phone' => $phone, 'status' => $response->status(), 'body' => $response->body()]);
        return $response->json() ?? [];
    }

    /** Look up a WhatsApp Community profile photo. */
    public function getCommunityAvatar(string $communityJid): array
    {
        $communityJid = $this->resolveJid($communityJid);
        $response = $this->http()->get($this->url('/user/avatar'), [
            'phone'        => $communityJid,
            'is_community' => 'true',
        ]);
        return $response->json() ?? [];
    }

    /**
     * Look up group or community avatar, and if empty, check if it is part of a
     * parent Community and fetch the Community avatar.
     * Always stores the avatar locally and returns a root-relative path (/storage/avatars/...).
     */
    public function resolveGroupOrCommunityAvatar(string $groupJid): ?string
    {
        // 1. Try group direct avatar
        $av = $this->getUserAvatar($groupJid);
        $url = $av['results']['url'] ?? $av['url'] ?? null;
        if ($url && filter_var($url, FILTER_VALIDATE_URL)) {
            $path = $this->downloadAndStoreMedia($url, 'jpg', 'avatars');
            if ($path) {
                $storedUrl = \Illuminate\Support\Facades\Storage::disk('public')->url($path);
                return preg_replace('#^https?://[^/]+#', '', $storedUrl) ?: $storedUrl;
            }
            return $url;
        }

        // 2. Try community avatar directly if group is a community
        $cAv = $this->getCommunityAvatar($groupJid);
        $cUrl = $cAv['results']['url'] ?? $cAv['url'] ?? null;
        if ($cUrl && filter_var($cUrl, FILTER_VALIDATE_URL)) {
            $cPath = $this->downloadAndStoreMedia($cUrl, 'jpg', 'avatars');
            if ($cPath) {
                $storedUrl = \Illuminate\Support\Facades\Storage::disk('public')->url($cPath);
                return preg_replace('#^https?://[^/]+#', '', $storedUrl) ?: $storedUrl;
            }
            return $cUrl;
        }

        // 3. Check if linked to a parent Community (subgroup / announcement)
        try {
            $info = $this->getGroupInfo($groupJid);
            $parentJid = $info['results']['LinkedParentJID'] ?? $info['LinkedParentJID'] ?? null;
            if ($parentJid) {
                $pAv = $this->getCommunityAvatar($parentJid);
                $pUrl = $pAv['results']['url'] ?? $pAv['url'] ?? null;
                if (!$pUrl) {
                    $pAv2 = $this->getUserAvatar($parentJid);
                    $pUrl = $pAv2['results']['url'] ?? $pAv2['url'] ?? null;
                }
                if ($pUrl && filter_var($pUrl, FILTER_VALIDATE_URL)) {
                    $pPath = $this->downloadAndStoreMedia($pUrl, 'jpg', 'avatars');
                    if ($pPath) {
                        $storedUrl = \Illuminate\Support\Facades\Storage::disk('public')->url($pPath);
                        return preg_replace('#^https?://[^/]+#', '', $storedUrl) ?: $storedUrl;
                    }
                    return $pUrl;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('resolveGroupOrCommunityAvatar error: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Look up an individual user/contact profile photo by phone.
     * Always stores the avatar locally and returns a root-relative path (/storage/avatars/...).
     */
    public function resolveContactAvatar(string $phone, bool $isForce = false): ?string
    {
        $av = $this->getUserAvatar($phone, $isForce);
        $url = $av['results']['url'] ?? $av['url'] ?? null;
        if ($url && filter_var($url, FILTER_VALIDATE_URL)) {
            $path = $this->downloadAndStoreMedia($url, 'jpg', 'avatars');
            if ($path) {
                $storedUrl = \Illuminate\Support\Facades\Storage::disk('public')->url($path);
                return preg_replace('#^https?://[^/]+#', '', $storedUrl) ?: $storedUrl;
            }
            return $url;
        }
        return null;
    }

    /**
     * Look up and download own profile photo for connected WhatsApp device.
     */
    public function resolveOwnAvatar(string $phone): ?string
    {
        try {
            $av = $this->getMyAvatar($phone);
            $remoteUrl = $av['results']['url'] ?? $av['url'] ?? null;
            if ($remoteUrl && filter_var($remoteUrl, FILTER_VALIDATE_URL)) {
                $storedPath = $this->downloadAndStoreMedia($remoteUrl, 'jpg', 'avatars');
                if ($storedPath) {
                    $storedUrl = \Illuminate\Support\Facades\Storage::disk('public')->url($storedPath);
                    $path = preg_replace('#^https?://[^/]+#', '', $storedUrl) ?: $storedUrl;
                    \App\Models\Setting::setEncrypted('GOWA_MY_AVATAR_URL', $path);
                    \App\Models\Setting::setEncrypted('GOWA_AVATAR_PHONE', $phone);
                    return $path;
                }
            } else {
                \App\Models\Setting::setEncrypted('GOWA_MY_AVATAR_URL', '');
                \App\Models\Setting::setEncrypted('GOWA_AVATAR_PHONE', $phone);
            }
        } catch (\Throwable $e) {
            Log::warning('WhatsAppService resolveOwnAvatar error: ' . $e->getMessage());
        }
        return null;
    }

    /**
     * Resolve own display name directly from WhatsApp for connected device.
     */
    public function resolveOwnName(string $phone): ?string
    {
        try {
            // 1. First check /app/devices — GoWA stores the real push/display name here!
            $response = $this->http()->get($this->url('/app/devices'));
            $data     = $response->json() ?? [];
            $devices  = $data['results'] ?? $data['data'] ?? $data ?? [];
            if (isset($devices['device_id']) || isset($devices['ID']) || isset($devices['device'])) {
                $devices = [$devices];
            }

            foreach ((array) $devices as $device) {
                $dName = trim((string) ($device['name'] ?? $device['display_name'] ?? ''));
                if (empty($dName)) continue;
                $isUuid    = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $dName);
                $isNumeric = preg_match('/^\+?\d{7,20}$/', $dName);
                if (!$isUuid && !$isNumeric && $dName !== $phone && $dName !== 'WhatsApp User' && $dName !== 'WhatsApp') {
                    \App\Models\Setting::setEncrypted('GOWA_DISPLAY_NAME', $dName);
                    return $dName;
                }
            }

            // 2. Fallback: check /user/info
            $info = $this->getUserInfo($phone);
            $name = trim((string) ($info['results']['data'][0]['name'] ?? $info['name'] ?? ''));
            if (!empty($name)) {
                $isUuid    = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $name);
                $isNumeric = preg_match('/^\+?\d{7,20}$/', $name);
                if (!$isUuid && !$isNumeric && $name !== $phone && $name !== 'WhatsApp User' && $name !== 'WhatsApp') {
                    \App\Models\Setting::setEncrypted('GOWA_DISPLAY_NAME', $name);
                    return $name;
                }
            }

            // 3. Fallback: check CRM contact name for this number
            $contactName = \App\Models\Contact::where('phone', $phone)->value('name');
            if (!empty($contactName)) {
                $contactName = trim($contactName);
                $isNumeric   = preg_match('/^\+?\d{7,20}$/', $contactName);
                if (!$isNumeric && $contactName !== $phone && $contactName !== 'WhatsApp User' && $contactName !== 'WhatsApp') {
                    \App\Models\Setting::setEncrypted('GOWA_DISPLAY_NAME', $contactName);
                    return $contactName;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('WhatsAppService resolveOwnName error: ' . $e->getMessage());
        }
        return null;
    }

    /**
     * Clear all cached profile info for disconnected device.
     */
    public function clearOwnProfile(): void
    {
        \App\Models\Setting::setEncrypted('GOWA_DISPLAY_NAME', '');
        \App\Models\Setting::setEncrypted('GOWA_MY_AVATAR_URL', '');
        \App\Models\Setting::setEncrypted('GOWA_AVATAR_PHONE', '');
    }

    /**
     * Call /app/devices with the UUID device_id and extract the real
     * WhatsApp phone number. Saves it to GOWA_CONNECTED_PHONE for future use.
     */
    public function getPhoneFromDevices(string $deviceId): string
    {
        try {
            $response = $this->http()->get($this->url('/app/devices'), ['device_id' => $deviceId]);
            $data     = $response->json() ?? [];
            $devices  = $data['results'] ?? $data['data'] ?? $data ?? [];
            if (isset($devices['device_id']) || isset($devices['ID'])) {
                $devices = [$devices];
            }
            foreach ((array) $devices as $device) {
                $jid   = $device['device_id'] ?? $device['ID'] ?? $device['jid'] ?? null;
                $phone = $device['phone'] ?? $device['Phone']
                    ?? ($jid ? preg_replace('/@.*$/', '', $jid) : null);
                if (preg_match('/^\d{7,20}$/', $fromJid)) {
                    return $phone;
                }
                if ($jid && str_contains($jid, '@')) {
                    $fromJid = preg_replace('/@.*$/', '', $jid);
                    if (preg_match('/^\d{7,20}$/', $fromJid)) {
                        return $fromJid;
                    }
                }
            }
        } catch (\Exception $e) {
            Log::warning('WhatsAppService getPhoneFromDevices failed', ['error' => $e->getMessage()]);
        }
        return '';
    }

    /**
     * Update profile photo from a local file path (e.g. Livewire temp upload).
     * Uses multipart/form-data with a real file stream — bypasses http() which
     * sets Content-Type: application/json and would corrupt the boundary.
     */
    public function setMyAvatarFile(string $localPath, string $mime = 'image/jpeg'): array
    {
        $ext      = match ($mime) {
            'image/png'  => 'png',
            'image/gif'  => 'gif',
            'image/webp' => 'webp',
            default      => 'jpg',
        };
        $filename = 'avatar.' . $ext;

        // Copy to a guaranteed-readable system temp path.
        // Livewire's TemporaryUploadedFile lives in a symlinked directory that
        // may not be directly streamable via fopen on all server configs.
        $tmpPath = sys_get_temp_dir() . '/' . uniqid('avatar_', true) . '.' . $ext;
        copy($localPath, $tmpPath);

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Basic ' . $this->basicAuth,
                'Accept'        => 'application/json',
            ])
                ->timeout(30)
                ->attach('avatar', fopen($tmpPath, 'r'), $filename, ['Content-Type' => $mime])
                ->post($this->url('/user/avatar'));
        } finally {
            @unlink($tmpPath);
        }

        Log::info('GoWA setMyAvatarFile', ['status' => $response->status(), 'body' => $response->body()]);
        return $response->json() ?? [];
    }

    /** Update profile photo from a public URL. */
    public function setMyAvatar(string $imageUrl): array
    {
        // GoWA's /user/avatar endpoint accepts a form field named "url" when
        // the caller supplies a remote image URL. Previously ->attach('image', $url, 'url')
        // sent the URL string as raw file bytes under the 'image' field, which GoWA
        // rejected. Sending it as a plain form field 'url' is the correct approach.
        $response = Http::withHeaders([
            'Authorization' => 'Basic ' . $this->basicAuth,
            'Accept'        => 'application/json',
        ])
            ->timeout(30)
            ->asForm()
            ->post($this->url('/user/avatar'), ['url' => $imageUrl]);

        Log::info('GoWA setMyAvatar', ['status' => $response->status(), 'body' => $response->body()]);
        return $response->json() ?? [];
    }

    /** Change my WhatsApp display name. */
    public function setPushName(string $name): array
    {
        // GoWA's /user/pushname endpoint expects the field "push_name",
        // not "name". Sending the wrong key meant GoWA silently ignored
        // the request while still returning a 200/success-shaped body,
        // so the UI reported success without the name ever changing.
        $response = $this->http()->post($this->url('/user/pushname'), [
            'push_name' => $name,
        ]);
        Log::info('GoWA setPushName', ['push_name' => $name, 'status' => $response->status(), 'body' => $response->body()]);
        return $response->json() ?? [];
    }

    /** Get user info (name, status, avatar) by phone. */
    public function getUserInfo(string $phone): array
    {
        $phone    = $this->normalizePhone($phone);
        $response = $this->http()->get($this->url('/user/info'), ['phone' => $phone]);
        return $response->json() ?? [];
    }

    /** Get business profile of a phone number. */
    public function getBusinessProfile(string $phone): array
    {
        $phone    = $this->normalizePhone($phone);
        $response = $this->http()->get($this->url('/user/business-profile'), ['phone' => $phone]);
        return $response->json() ?? [];
    }

    /** Get my own privacy settings. */
    public function getMyPrivacySettings(): array
    {
        $response = $this->http()->get($this->url('/user/my/privacy'));
        return $response->json() ?? [];
    }

    /** Get my WhatsApp contact list. */
    public function getMyContacts(): array
    {
        $response = $this->http()->get($this->url('/user/my/contacts'));
        return $response->json() ?? [];
    }

    /**
     * Check if a phone number is registered on WhatsApp.
     * @param  string|array  $phones  Single phone or array of phones
     */
    public function checkUserOnWhatsApp(string|array $phones): array
    {
        $phones = array_map(
            [$this, 'normalizePhone'],
            is_array($phones) ? $phones : [$phones]
        );
        $response = $this->http()->get($this->url('/user/check'), ['phones' => implode(',', $phones)]);
        Log::info('GoWA checkUser', ['phones' => $phones, 'status' => $response->status()]);
        return $response->json() ?? [];
    }

    /* ════════════════════════════════════════════════════════════════════
     |  CHAT MANAGEMENT
     ╚════════════════════════════════════════════════════════════════════ */

    /**
     * Pin or unpin a chat.
     * @param  bool  $pinned  true = pin, false = unpin
     */
    public function pinChat(string $phone, bool $pinned): array
    {
        $phone    = $this->normalizePhone($phone);
        $response = $this->http()->post($this->url('/chat/pin'), [
            'phone'  => $phone,
            'pinned' => $pinned,
        ]);
        Log::info('GoWA pinChat', ['phone' => $phone, 'pinned' => $pinned, 'status' => $response->status()]);
        return $response->json() ?? [];
    }

    /**
     * Set auto-delete timer for disappearing messages.
     * @param  int  $duration  0 = off, 86400 = 24h, 604800 = 7d, 7776000 = 90d
     */
    public function setDisappearingMessages(string $phone, int $duration): array
    {
        $phone    = $this->normalizePhone($phone);
        $response = $this->http()->post($this->url('/chat/disappearing-message'), [
            'phone'    => $phone,
            'duration' => $duration,
        ]);
        Log::info('GoWA setDisappearing', ['phone' => $phone, 'duration' => $duration, 'status' => $response->status()]);
        return $response->json() ?? [];
    }

    /**
     * Get chat list with optional search and pagination.
     */
    public function getChatList(string $search = '', int $page = 1, int $limit = 25): array
    {
        $offset = ($page - 1) * $limit;
        $params = ['limit' => $limit, 'offset' => $offset];
        if ($search) {
            $params['search'] = $search;
        }

        $response = $this->http()->get($this->url('/chats'), $params);

        Log::info('GoWA getChatList', [
            'status' => $response->status(),
            'body'   => substr($response->body(), 0, 1000),
        ]);

        return $response->json() ?? [];
    }
    /**
     * Get messages from a specific chat with advanced filtering.
     */
    /**
     * Get locally-stored messages for a specific chat JID.
     * $phone must be a full JID (e.g. 91xxxxxxxxxx@s.whatsapp.net or xxx@g.us).
     */
    public function getChatMessages(string $phone, int $limit = 50, ?int $offset = 0): array
    {
        // GoWA API rejects limit > 99 with a VALIDATION_ERROR 400.
        // Cap to 50 per page to stay within the safe range on all GoWA versions.
        $limit = min($limit, 50);

        $jid = $this->resolveJid($phone);

        $response = $this->http()->get(
            $this->url('/chat/' . $jid . '/messages'),
            ['limit' => $limit, 'offset' => $offset]
        );

        Log::info('GoWA getChatMessages', [
            'requested_phone' => $phone,
            'resolved_jid'    => $jid,
            'limit'           => $limit,
            'offset'          => $offset,
            'status'          => $response->status(),
            'body'            => substr($response->body(), 0, 500),
        ]);

        if (!$response->successful()) {
            Log::warning('GoWA getChatMessages: API error, returning empty data', [
                'jid'    => $jid,
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);
            return ['results' => ['data' => [], 'pagination' => ['total' => 0]]];
        }

        $body = $response->json() ?? [];
        $data = $body['results']['data'] ?? [];

        // STRICT GUARD: drop any message whose chat_jid doesn't match the jid
        // we actually requested. If resolveJid() or GoWA itself mismatches,
        // this stops wrong-number messages from ever reaching the DB.
        $filtered = [];
        $rejected = 0;
        foreach ($data as $m) {
            $msgChatJid = $m['chat_jid'] ?? null;
            if ($msgChatJid !== null && $msgChatJid !== $jid) {
                $rejected++;
                Log::warning('getChatMessages: chat_jid mismatch, dropping message', [
                    'requested_jid'    => $jid,
                    'message_chat_jid' => $msgChatJid,
                    'message_id'       => $m['id'] ?? null,
                ]);
                continue;
            }
            $filtered[] = $m;
        }

        if ($rejected > 0) {
            Log::warning('getChatMessages: mismatch count', ['jid' => $jid, 'rejected' => $rejected, 'kept' => count($filtered)]);
        }

        $body['results']['data'] = $filtered;
        return $body;
    }
    /**
     * Resolve a document's original filename and true file size from GoWA's
     * chat-history API. The webhook payload for documents is often just a bare
     * storage path with no filename/size, so we look the message up by its
     * whatsapp_id in chat history, which does include both.
     *
     * Returns ['filename' => string|null, 'file_size' => int|null] — never throws.
     */
    public function getMessageMediaInfo(string $phone, string $whatsappId): array
    {
        try {
            $history = $this->getChatMessages($phone, 50, 0);
            $data    = $history['results']['data'] ?? [];
            $match   = collect($data)->firstWhere('id', $whatsappId);

            if ($match) {
                return [
                    'filename'  => $match['filename']    ?: null,
                    'file_size' => $match['file_length']  ?? null,
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('getMessageMediaInfo lookup failed', [
                'phone'       => $phone,
                'whatsapp_id' => $whatsappId,
                'error'       => $e->getMessage(),
            ]);
        }

        return ['filename' => null, 'file_size' => null];
    }
    /* ════════════════════════════════════════════════════════════════════
     |  APP / CONNECTION MANAGEMENT
     ╚════════════════════════════════════════════════════════════════════ */

    /** Reconnect to WhatsApp if session dropped (no QR needed if session exists). */
    public function reconnect(): array
    {
        $response = $this->http()->get($this->url('/app/reconnect'));
        Log::info('GoWA reconnect', ['status' => $response->status(), 'body' => substr($response->body(), 0, 200)]);
        return $response->json() ?? [];
    }

    /** Logout / disconnect this device from WhatsApp. */
    public function logout(): array
    {
        $response = $this->http()->get($this->url('/app/logout'));
        Log::info('GoWA logout', ['status' => $response->status(), 'body' => substr($response->body(), 0, 200)]);
        return $response->json() ?? [];
    }
    public function deleteDevice(string $deviceId = ''): array
    {
        $id = $deviceId ?: $this->deviceId;
        if (empty($id)) {
            return ['success' => false, 'message' => 'No device ID provided'];
        }

        try {
            $response = $this->http()->delete(
                rtrim($this->apiUrl, '/') . '/devices/' . urlencode($id)
            );
            Log::info('GoWA deleteDevice', [
                'device_id' => $id,
                'status'    => $response->status(),
                'body'      => substr($response->body(), 0, 200),
            ]);
            return array_merge(['http_status' => $response->status()], $response->json() ?? []);
        } catch (\Exception $e) {
            Log::error('GoWA deleteDevice error', ['error' => $e->getMessage()]);
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function fullDisconnect(string $deviceId = ''): array
    {
        $id = $deviceId ?: $this->deviceId;
        Log::info('GoWA fullDisconnect starting', ['device_id' => $id]);

        $results = [];

        // Step 1: Logout the WA session
        try {
            $results['logout'] = $this->logout();
        } catch (\Exception $e) {
            Log::warning('GoWA fullDisconnect — logout failed (continuing)', ['error' => $e->getMessage()]);
            $results['logout'] = ['error' => $e->getMessage()];
        }

        // Step 2: Delete the device record so next QR is clean
        if ($id) {
            try {
                $results['delete_device'] = $this->deleteDevice($id);
            } catch (\Exception $e) {
                Log::warning('GoWA fullDisconnect — deleteDevice failed', ['error' => $e->getMessage()]);
                $results['delete_device'] = ['error' => $e->getMessage()];
            }
        }

        Log::info('GoWA fullDisconnect complete', ['results' => $results]);
        return $results;
    }
    /**
     * Request a pairing code to link without scanning a QR.
     * The user enters this code in WhatsApp → Settings → Linked Devices → Link with phone number.
     */
    public function loginWithCode(string $phone): array
    {
        $phone    = $this->normalizePhone($phone);
        $response = $this->http()->post($this->url('/app/login-with-code'), [
            'phone' => $phone,
        ]);
        Log::info('GoWA loginWithCode', ['phone' => $phone, 'status' => $response->status()]);
        return $response->json() ?? [];
    }

    /**
     * Get the real connection/login status for the current device, including
     * the actual WhatsApp JID (e.g. "91xxxxxxxxxx@s.whatsapp.net").
     *
     * Use this instead of parsing GOWA_DEVICE_ID directly — in GoWA v8+,
     * device IDs are often arbitrary slot identifiers (UUIDs) rather than
     * the phone number, so GOWA_DEVICE_ID alone is not a reliable source
     * of the account's real phone number.
     */
    public function getAppStatus(): array
    {
        $response = $this->http()->get($this->url('/app/status'));
        Log::info('GoWA getAppStatus', ['status' => $response->status(), 'body' => $response->body()]);
        return $response->json() ?? [];
    }

    /** Check device connection status. */
    public function checkConnection(): array
    {
        try {
            $response = $this->http()->get($this->url('/app/devices'));
            return [
                'success' => $response->successful(),
                'status'  => $response->status(),
                'data'    => $response->json(),
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /* ════════════════════════════════════════════════════════════════════
     |  MEDIA HELPERS
     ╚════════════════════════════════════════════════════════════════════ */

    public function uploadMedia(string $filePath, string $mimeType): ?string
    {
        return file_exists($filePath) ? $filePath : null;
    }

    public function sendMediaById(
        string $to,
        string $mediaType,
        string $mediaId,
        string $caption  = '',
        string $filename = '',
        string $mimeType = ''
    ): array {
        // resolveJid handles both plain phone numbers (appends @s.whatsapp.net)
        // and group JIDs (@g.us) — normalizePhone was used here before, which
        // left plain numbers without a JID suffix and caused delivery failures.
        $to        = $this->resolveJid($to);
        $localPath = Storage::disk('public')->path($mediaId);

        // Prefer local file upload — GoWA Docker cannot reach back to APP_URL
        // (localhost is unreachable from inside the container).
        if (file_exists($localPath)) {
            return match ($mediaType) {
                'image'    => $this->sendImageFile($to, $localPath, $caption),
                'video'    => $this->sendVideoFile($to, $localPath, $caption),
                'audio'    => $this->sendAudioFile($to, $localPath),
                'document' => $this->sendDocumentFile($to, $localPath, $filename ?: basename($localPath), $caption),
                'sticker'  => $this->sendSticker($to, Storage::disk('public')->url($mediaId)),
                default    => $this->sendDocumentFile($to, $localPath, $filename ?: basename($localPath), $caption),
            };
        }

        // Fallback: send by public URL (works only if GoWA can reach APP_URL).
        $publicUrl = Storage::disk('public')->url($mediaId);
        return match ($mediaType) {
            'image'    => $this->sendImage($to, $publicUrl, $caption),
            'video'    => $this->sendVideo($to, $publicUrl, $caption),
            'audio'    => $this->sendAudio($to, $publicUrl),
            'document' => $this->sendDocument($to, $publicUrl, $filename, $caption),
            'sticker'  => $this->sendSticker($to, $publicUrl),
            default    => $this->sendDocument($to, $publicUrl, $filename, $caption),
        };
    }

    public function downloadAndStoreMedia(string $downloadUrl, string $extension, string $subDir = 'whatsapp-media'): ?string
    {
        try {
            if (!str_starts_with($downloadUrl, 'http')) {
                $downloadUrl = $this->apiUrl . '/' . ltrim($downloadUrl, '/');
            }
            // Always normalize localhost to 127.0.0.1 to avoid macOS cURL name lookup timeouts
            $downloadUrl = preg_replace('#^http(s)?://localhost(:|/|$)#i', 'http$1://127.0.0.1$2', $downloadUrl);

            // If extension is generic or missing, infer from download URL path
            $urlPath = parse_url($downloadUrl, PHP_URL_PATH) ?? '';
            $urlExt  = strtolower(pathinfo($urlPath, PATHINFO_EXTENSION));
            if (empty($extension) || $extension === 'bin') {
                if (in_array($urlExt, ['jpg', 'jpeg', 'jfif', 'jpe', 'png', 'webp', 'gif', 'mp4', 'mov', 'pdf', 'mp3', 'ogg', 'opus', 'wav'])) {
                    $extension = in_array($urlExt, ['jfif', 'jpe', 'jpeg']) ? 'jpg' : $urlExt;
                }
            }

            $filename = $subDir . '/' . uniqid('gowa_', true) . '.' . $extension;

            // Ensure the directory exists
            \Illuminate\Support\Facades\Storage::disk('public')->makeDirectory($subDir);
            $fullPath = \Illuminate\Support\Facades\Storage::disk('public')->path($filename);

            // Stream the download directly to the file to avoid out-of-memory errors on large files
            $response = \Illuminate\Support\Facades\Http::withHeaders(['Authorization' => 'Basic ' . $this->basicAuth])
                ->timeout(30)
                ->sink($fullPath)
                ->get($downloadUrl);

            if ($response->successful()) {
                // If saved with .bin, detect true MIME from file content and rename to real extension
                if ($extension === 'bin' && file_exists($fullPath)) {
                    $detectedMime = @mime_content_type($fullPath);
                    if ($detectedMime) {
                        $betterExt = self::mimeToExtension($detectedMime);
                        if ($betterExt !== 'bin') {
                            $newFilename = preg_replace('/\.bin$/i', '.' . $betterExt, $filename);
                            $newFullPath = \Illuminate\Support\Facades\Storage::disk('public')->path($newFilename);
                            if (@rename($fullPath, $newFullPath)) {
                                $filename = $newFilename;
                            }
                        }
                    }
                }
                return $filename;
            }

            // Cleanup if failed
            @unlink($fullPath);
            \Illuminate\Support\Facades\Log::error('GoWA downloadAndStoreMedia failed with status ' . $response->status(), ['url' => $downloadUrl]);
            return null;
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('GoWA downloadAndStoreMedia failed', ['url' => $downloadUrl, 'error' => $e->getMessage()]);
            return null;
        }
    }

    public function getMediaInfo(string $mediaId): array
    {
        return ['url' => $mediaId, 'mime_type' => $this->guessMimeFromPath($mediaId)];
    }

    /* ════════════════════════════════════════════════════════════════════
     |  INTERNAL HELPERS
     ╚════════════════════════════════════════════════════════════════════ */

    public function sendTemplate(string $to, string $templateName, string $languageCode = 'en_US', array $components = []): array
    {
        Log::warning('GoWA: sendTemplate not supported natively, sending as plain text.', ['to' => $to]);
        $bodyText = $templateName;
        foreach ($components as $component) {
            if (($component['type'] ?? '') === 'body') {
                foreach ($component['parameters'] ?? [] as $param) {
                    if (($param['type'] ?? '') === 'text') {
                        $bodyText = $param['text'] ?? $templateName;
                        break 2;
                    }
                }
            }
        }
        return $this->sendMessage($to, "[Template: {$bodyText}]");
    }

    protected function normalizePhone(string $phone): string
    {
        // If the value already contains a WhatsApp JID suffix (@g.us for groups,
        // @s.whatsapp.net for individuals), return it untouched so callers that
        // append '@s.whatsapp.net' can detect and skip that step.
        if (str_contains($phone, '@')) {
            return $phone;
        }
        return preg_replace('/[^0-9]/', '', $phone);
    }

    /**
     * Resolve any phone/JID string into a fully-qualified WhatsApp JID.
     * • Group JIDs (already contain @g.us)  → returned as-is.
     * • Individual JIDs (@s.whatsapp.net)    → returned as-is.
     * • Plain phone numbers                  → digits stripped, @s.whatsapp.net appended.
     */
    protected function resolveJid(string $to): string
    {
        $normalized = $this->normalizePhone($to);
        // Already has a JID suffix — pass through unchanged.
        if (str_contains($normalized, '@')) {
            return $normalized;
        }
        return $normalized . '@s.whatsapp.net';
    }

    protected function normalizeResponse(array $data, int $httpStatus = 200): array
    {
        $messageId = $data['results']['message_id']
            ?? $data['result']['message_id']
            ?? $data['message_id']
            ?? null;

        // Merge the HTTP status into the _gowa envelope so callers can
        // detect 4xx / 5xx failures even when the JSON body is ambiguous.
        $gowaEnvelope = array_merge($data, ['http_status' => $httpStatus]);

        return [
            'messages' => $messageId ? [['id' => $messageId]] : [],
            '_gowa'    => $gowaEnvelope,
        ];
    }

    protected function guessMimeFromPath(string $path): string
    {
        $pathNoQuery = parse_url($path, PHP_URL_PATH) ?? $path;
        $ext = strtolower(pathinfo($pathNoQuery, PATHINFO_EXTENSION));
        return match ($ext) {
            'jpg', 'jpeg', 'jfif', 'jpe' => 'image/jpeg',
            'png'         => 'image/png',
            'gif'         => 'image/gif',
            'webp'        => 'image/webp',
            'heic', 'heif'=> 'image/heif',
            'mp4', 'mov', 'avi' => 'video/mp4',
            'mp3'         => 'audio/mpeg',
            'ogg'         => 'audio/ogg',
            'opus'        => 'audio/opus',
            'wav'         => 'audio/wav',
            'pdf'         => 'application/pdf',
            default       => 'application/octet-stream',
        };
    }
    /**
     * Fetch ALL messages for a chat strictly within [$from, $to] (IST).
     * Filters ONLY on each message's own `timestamp` — never on chat-list
     * metadata like last_message_time, which has been proven unreliable.
     * Does not assume GoWA returns messages in timestamp order, so it pages
     * through fully rather than stopping at the first out-of-window message.
     */
    public function getAllChatMessages(string $jid, int $pageSize, \Carbon\Carbon $from, \Carbon\Carbon $to): array
    {
        $matched  = [];
        $offset   = 0;
        $maxPages = 30; // safety cap: 30 * pageSize messages max per chat

        for ($page = 0; $page < $maxPages; $page++) {
            $resp = $this->getChatMessages($jid, $pageSize, $offset);
            $data = $resp['results']['data'] ?? [];

            if (empty($data)) {
                break;
            }

            foreach ($data as $m) {
                $ts = $m['timestamp'] ?? null;
                if (!$ts) continue; // can't verify window membership, skip

                try {
                    $msgTime = \Carbon\Carbon::parse($ts)->setTimezone('Asia/Kolkata');
                } catch (\Exception $e) {
                    continue;
                }

                // STRICT window check: must be >= from AND <= to.
                if ($msgTime->gte($from) && $msgTime->lte($to)) {
                    $matched[] = $m;
                }
                // No break here — order from GoWA isn't reliable.
            }

            $total  = $resp['results']['pagination']['total'] ?? null;
            $offset += $pageSize;

            if (count($data) < $pageSize || ($total !== null && $offset >= $total)) {
                break; // last page reached
            }
        }

        // De-dupe by message id defensively
        $seen = [];
        return array_values(array_filter($matched, function ($m) use (&$seen) {
            $id = $m['id'] ?? null;
            if ($id === null) return true;
            if (isset($seen[$id])) return false;
            $seen[$id] = true;
            return true;
        }));
    }
    public static function mimeToExtension(string $mime): string
    {
        return match (true) {
            str_contains($mime, 'jpeg') || str_contains($mime, 'jpg') || str_contains($mime, 'jfif') => 'jpg',
            str_contains($mime, 'png')  => 'png',
            str_contains($mime, 'webp') => 'webp',
            str_contains($mime, 'gif')  => 'gif',
            str_contains($mime, 'heic') || str_contains($mime, 'heif') => 'heic',
            str_contains($mime, 'mp4')  => 'mp4',
            str_contains($mime, 'quicktime') || str_contains($mime, 'mov') => 'mov',
            str_contains($mime, 'webm') => 'webm',
            str_contains($mime, 'ogg')  => 'ogg',
            str_contains($mime, 'opus') => 'opus',
            str_contains($mime, 'wav')  => 'wav',
            str_contains($mime, 'mpeg') || str_contains($mime, 'mp3') => 'mp3',
            str_contains($mime, 'pdf')  => 'pdf',
            str_contains($mime, 'msword') || str_contains($mime, 'wordprocessingml') => 'docx',
            str_contains($mime, 'spreadsheetml') => 'xlsx',
            default => 'bin',
        };
    }
}
/**
 * WhatsAppService — GoWA Docker Edition
 *
 * Sends device_id both as X-Device-Id header AND ?device_id= query param
 * for full GoWA compatibility.
 */
