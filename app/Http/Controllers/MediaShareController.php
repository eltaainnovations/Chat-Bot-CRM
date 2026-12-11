<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\MediaShare;
use App\Models\Message;
use App\Services\MediaShareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage; 
/**
 * MediaShareController
 * ─────────────────────────────────────────────────────────────────────────────
 * Handles:
 *   GET  /media/stream/{messageId}    — authenticated inline stream for chat rendering
 *   GET  /media/share/{id}/download  — authenticated, quality-preserving download
 *   GET  /api/conversations/{id}/media — paginated media history (JSON)
 *   DELETE /api/media-shares/{id}    — soft-delete a share (sender or admin)
 */
class MediaShareController extends Controller
{
    public function __construct(private MediaShareService $mediaShareService) {}

    /* ─────────────────────────────────────────────────────────────
     |  Stream (inline — for rendering media directly in the chat UI)
     |──────────────────────────────────────────────────────────── */

    /**
     * GET /media/stream/{messageId}
     *
     * Streams the stored media file inline so the browser can render it
     * (img src, video src, audio src) without relying on the storage symlink
     * or any nginx static-file serving configuration.
     *
     * Security: user must be authenticated and have access to the conversation.
     */
    public function stream(Request $request, int $messageId): \Symfony\Component\HttpFoundation\Response
    {
        $message = \App\Models\Message::with('conversation')->findOrFail($messageId);

        // Access control via conversation membership.
        $conversation = $message->conversation;
        if (! $conversation || ! $conversation->isAccessibleBy(Auth::user())) {
            abort(403, 'You do not have access to this media.');
        }

        if ($message->isDeletedFromStorage()) {
            return response()->noContent();
        }

        if (! $message->media_url && ! $message->media_id && empty($message->meta_json['gowa_media_path'])) {
            abort(404, 'No media attached to this message.');
        }

        // External URL (e.g. original WhatsApp CDN link not yet downloaded) — redirect.
        if ($message->media_url && str_starts_with($message->media_url, 'http')) {
            return redirect()->away($message->media_url);
        }

        $absolutePath = $message->media_url ? Storage::disk('public')->path($message->media_url) : null;

        // Auto-fetch if file is not on disk yet or initial download didn't finish
        if (! $absolutePath || ! file_exists($absolutePath)) {
            $recoveredPath = $this->tryAutoDownloadMedia($message);
            if ($recoveredPath) {
                $absolutePath = Storage::disk('public')->path($recoveredPath);
                $message->refresh();
            }
        }

        if (! $absolutePath || ! file_exists($absolutePath)) {
            // File has not been downloaded from WhatsApp yet (or download failed).
            // Return 204 No Content instead of 404 so the browser does NOT retry
            // repeatedly, which causes the console flood you see when opening chat.
            Log::warning('media.stream: file missing on disk', [
                'message_id' => $messageId,
                'media_url'  => $message->media_url,
                'media_id'   => $message->media_id,
                'path'       => $absolutePath,
            ]);
            return response()->noContent(); // 204 — browser shows nothing, no retry
        }

        $mimeType = mime_content_type($absolutePath)
            ?: ($message->meta_json['mime_type'] ?? 'application/octet-stream');

        $filename = $message->meta_json['filename'] ?? basename($message->media_url);

        return response()->file($absolutePath, [
            'Content-Type'           => $mimeType,
            'Content-Disposition'    => 'inline; filename="' . addslashes($filename) . '"',
            'Content-Length'         => filesize($absolutePath),
            'Cache-Control'          => 'private, no-transform, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Accept-Ranges'          => 'bytes',
        ]);
    }

    /**
     * Attempts on-demand recovery/download of media from GoWA if media_url is missing
     * or the local file is not present on disk.
     */
    protected function tryAutoDownloadMedia(\App\Models\Message $message): ?string
    {
        if ($message->isDeletedFromStorage()) {
            return null;
        }

        try {
            $meta = $message->meta_json ?? [];
            $mediaPath = $meta['gowa_media_path'] ?? $message->media_id ?? null;
            $waService = app(\App\Services\WhatsAppService::class);

            if (!$mediaPath && $message->whatsapp_id) {
                $conv = $message->conversation;
                $phone = $conv?->is_group
                    ? $conv->group_jid
                    : ($conv?->contact?->phone ?? null);

                if ($phone) {
                    $info = $waService->getMessageMediaInfo($phone, $message->whatsapp_id);
                    $mediaPath = $info['url'] ?? null;
                }
            }

            if (!$mediaPath) {
                return null;
            }

            $mime = $meta['mime_type'] ?? null;
            if (!$mime) {
                $pathNoQuery = parse_url($mediaPath, PHP_URL_PATH) ?? $mediaPath;
                $ext = strtolower(pathinfo($pathNoQuery, PATHINFO_EXTENSION));
                $mime = match ($ext) {
                    'jpg', 'jpeg', 'jfif', 'jpe' => 'image/jpeg',
                    'png'         => 'image/png',
                    'gif'         => 'image/gif',
                    'webp'        => 'image/webp',
                    'heic', 'heif'=> 'image/heif',
                    'mp4', 'mov'  => 'video/mp4',
                    'mp3'         => 'audio/mpeg',
                    'ogg', 'opus' => 'audio/ogg',
                    'wav'         => 'audio/wav',
                    'pdf'         => 'application/pdf',
                    default       => 'application/octet-stream',
                };
            }

            $extension = \App\Services\WhatsAppService::mimeToExtension($mime);
            $storedPath = $waService->downloadAndStoreMedia($mediaPath, $extension);

            if ($storedPath) {
                $meta['mime_type']       = $mime;
                $meta['gowa_media_path'] = $mediaPath;
                unset($meta['pending_manual_download']);

                $message->update([
                    'media_url' => $storedPath,
                    'meta_json' => $meta,
                ]);

                \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $message->conversation_id);
                return $storedPath;
            }
        } catch (\Throwable $e) {
            Log::warning('tryAutoDownloadMedia failed', [
                'message_id' => $message->id,
                'error'      => $e->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * GET /media/thumbnail/{messageId}
     *
     * Returns a JPEG thumbnail of a video message for use as a video poster
     * or media gallery preview, avoiding blank/black video boxes.
     */
    public function thumbnail(Request $request, int $messageId): \Symfony\Component\HttpFoundation\Response
    {
        $message = \App\Models\Message::with('conversation')->findOrFail($messageId);

        // Access control via conversation membership.
        $conversation = $message->conversation;
        if (! $conversation || ! $conversation->isAccessibleBy(Auth::user())) {
            abort(403, 'You do not have access to this media.');
        }

        if ($message->isDeletedFromStorage()) {
            return response()->noContent();
        }

        if (! $message->media_url) {
            $recoveredPath = $this->tryAutoDownloadMedia($message);
            if ($recoveredPath) {
                $message->refresh();
            } else {
                abort(404, 'No media attached to this message.');
            }
        }

        $relativeThumb = 'whatsapp-media/thumbnails/' . $messageId . '.jpg';
        $thumbPath     = Storage::disk('public')->path($relativeThumb);

        // 1. Serve cached thumbnail if it already exists
        if (file_exists($thumbPath) && filesize($thumbPath) > 0) {
            return response()->file($thumbPath, [
                'Content-Type'  => 'image/jpeg',
                'Cache-Control' => 'public, max-age=604800, immutable',
            ]);
        }

        // 2. Generate thumbnail using FFmpeg if original video exists on disk
        $videoPath = Storage::disk('public')->path($message->media_url);
        if (file_exists($videoPath)) {
            $ffmpeg = self::findFfmpegBinary();
            if ($ffmpeg) {
                Storage::disk('public')->makeDirectory('whatsapp-media/thumbnails');
                $cmd = escapeshellcmd($ffmpeg) . ' -ss 00:00:00.5 -i ' . escapeshellarg($videoPath) . ' -vframes 1 -q:v 2 ' . escapeshellarg($thumbPath) . ' -y 2>&1';
                @exec($cmd, $out, $ret);

                // Fallback for videos with non-standard color space headers (e.g. mobile recordings)
                if (($ret !== 0 || ! file_exists($thumbPath) || filesize($thumbPath) === 0)) {
                    $tempFixed = storage_path('app/temp_fix_' . $messageId . '.mp4');
                    $cmdFix = escapeshellcmd($ffmpeg) . ' -i ' . escapeshellarg($videoPath) . ' -c:v copy -bsf:v "h264_metadata=colour_primaries=1:transfer_characteristics=1:matrix_coefficients=1" -an -f mp4 ' . escapeshellarg($tempFixed) . ' -y 2>&1';
                    @exec($cmdFix);
                    if (file_exists($tempFixed)) {
                        $cmd2 = escapeshellcmd($ffmpeg) . ' -ss 00:00:00.5 -i ' . escapeshellarg($tempFixed) . ' -vframes 1 -q:v 2 ' . escapeshellarg($thumbPath) . ' -y 2>&1';
                        @exec($cmd2);
                        @unlink($tempFixed);
                    }
                }

                if (file_exists($thumbPath) && filesize($thumbPath) > 0) {
                    return response()->file($thumbPath, [
                        'Content-Type'  => 'image/jpeg',
                        'Cache-Control' => 'public, max-age=604800, immutable',
                    ]);
                }
            }
        }

        // 3. Fallback SVG poster if thumbnail could not be extracted
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="320" height="180" viewBox="0 0 320 180">'
            . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#1e293b"/><stop offset="100%" stop-color="#0f172a"/></linearGradient></defs>'
            . '<rect width="320" height="180" fill="url(#g)"/>'
            . '<circle cx="160" cy="90" r="24" fill="rgba(255,255,255,0.18)"/>'
            . '<polygon points="154,78 172,90 154,102" fill="#ffffff"/>'
            . '</svg>';

        return response($svg, 200, [
            'Content-Type'  => 'image/svg+xml',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Locate the ffmpeg binary on the server across standard search locations.
     */
    public static function findFfmpegBinary(): ?string
    {
        $commonPaths = [
            '/usr/local/bin/ffmpeg',
            '/usr/bin/ffmpeg',
            '/bin/ffmpeg',
            '/opt/homebrew/bin/ffmpeg',
            'C:\\ffmpeg\\bin\\ffmpeg.exe',
        ];

        foreach ($commonPaths as $path) {
            if (@file_exists($path) && @is_executable($path)) {
                return $path;
            }
        }

        $which = @trim(shell_exec('which ffmpeg 2>/dev/null') ?: '');
        if ($which && @file_exists($which)) {
            return $which;
        }

        return null;
    }

    /**
     * GET /media/audio/mp3/{messageId}
     *
     * Transcodes audio/voice messages (e.g. WhatsApp OGG/Opus or bin files)
     * into standard MP3 format using FFmpeg and caches the converted file on disk.
     * Streams the result as an MP3 attachment so the user can easily play it
     * on any OS, media player, or device.
     */
    public function downloadMp3(Request $request, int $messageId): \Symfony\Component\HttpFoundation\Response
    {
        $message = Message::with('conversation')->findOrFail($messageId);

        // Access control via conversation membership.
        $conversation = $message->conversation;
        if (! $conversation || ! $conversation->isAccessibleBy(Auth::user())) {
            abort(403, 'You do not have access to this audio.');
        }

        if ($message->isDeletedFromStorage()) {
            return response()->noContent();
        }

        if (! $message->media_url) {
            abort(404, 'No audio file attached to this message.');
        }

        $sourcePath = Storage::disk('public')->path($message->media_url);
        $tempSource = null;

        // If not on local disk but is an external URL, fetch it to a temp local file
        if (! file_exists($sourcePath) && str_starts_with($message->media_url, 'http')) {
            try {
                $tempSource = tempnam(sys_get_temp_dir(), 'wa_audio_');
                $resp = Http::timeout(30)->get($message->media_url);
                if ($resp->successful()) {
                    file_put_contents($tempSource, $resp->body());
                    $sourcePath = $tempSource;
                }
            } catch (\Throwable $e) {
                Log::warning('downloadMp3: failed to fetch external audio', [
                    'url'   => $message->media_url,
                    'error' => $e->getMessage()
                ]);
            }
        }

        if (! file_exists($sourcePath) || filesize($sourcePath) === 0) {
            abort(404, 'Audio file not found on disk.');
        }

        $cacheDir = Storage::disk('public')->path('whatsapp-media/mp3');
        if (! is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }

        $mp3Filename = 'audio_' . $messageId . '.mp3';
        $mp3Path     = $cacheDir . '/' . $mp3Filename;

        // 1. Serve cached MP3 if exists
        if (file_exists($mp3Path) && filesize($mp3Path) > 0) {
            if ($tempSource && file_exists($tempSource)) {
                @unlink($tempSource);
            }
            return response()->download($mp3Path, $mp3Filename, [
                'Content-Type'           => 'audio/mpeg',
                'Cache-Control'          => 'private, max-age=604800',
                'Accept-Ranges'          => 'bytes',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        // 2. Check if source is already MP3
        $mime = @mime_content_type($sourcePath);
        if ($mime === 'audio/mpeg' || strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION)) === 'mp3') {
            return response()->download($sourcePath, $mp3Filename, [
                'Content-Type'           => 'audio/mpeg',
                'Cache-Control'          => 'private, max-age=604800',
                'Accept-Ranges'          => 'bytes',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        // 3. Convert with FFmpeg
        $ffmpeg = self::findFfmpegBinary();
        if ($ffmpeg) {
            $cmd = escapeshellcmd($ffmpeg) . ' -i ' . escapeshellarg($sourcePath)
                . ' -vn -codec:a libmp3lame -b:a 128k -ar 44100 ' . escapeshellarg($mp3Path) . ' -y 2>&1';
            @exec($cmd, $out, $ret);

            if ($tempSource && file_exists($tempSource)) {
                @unlink($tempSource);
            }

            if ($ret === 0 && file_exists($mp3Path) && filesize($mp3Path) > 0) {
                return response()->download($mp3Path, $mp3Filename, [
                    'Content-Type'           => 'audio/mpeg',
                    'Cache-Control'          => 'private, max-age=604800',
                    'Accept-Ranges'          => 'bytes',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            } else {
                Log::warning('downloadMp3: FFmpeg conversion failed', [
                    'message_id' => $messageId,
                    'cmd'        => $cmd,
                    'output'     => implode("\n", (array) $out),
                    'ret'        => $ret,
                ]);
            }
        }

        if ($tempSource && file_exists($tempSource)) {
            @unlink($tempSource);
        }

        // 4. Fallback: download source
        return response()->download($sourcePath, $mp3Filename, [
            'Content-Type'  => 'audio/mpeg',
            'Accept-Ranges' => 'bytes',
        ]);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Download
     |──────────────────────────────────────────────────────────── */

    /**
     * Stream the original-quality file with headers that prevent any proxy or
     * CDN from re-encoding or compressing the response body.
     *
     * Security:
     *   - User must be authenticated and have access to the conversation.
     *   - Share must not be deleted or expired.
     *   - Records the download in media_shares.download_count.
     */
    public function download(Request $request, int $id): \Symfony\Component\HttpFoundation\Response
    {
        $share = MediaShare::findOrFail($id);

        // ── Access control ─────────────────────────────────────────
        $this->authorizeShareAccess($share);

        if (! $share->isAccessible()) {
            abort(410, 'This media has expired or been deleted.');
        }

        // ── Forwarded / external URL ───────────────────────────────
        if ($share->original_media_url && ! $share->storage_path) {
            // File is not stored locally — redirect to the external URL.
            // The browser will still download it; we just can't set headers.
            $this->mediaShareService->recordDownload($share);
            return redirect()->away($share->original_media_url);
        }

        // ── Local file ─────────────────────────────────────────────
        $absolutePath = $share->getAbsolutePath();

        if (! $absolutePath || ! file_exists($absolutePath)) {
            abort(404, 'Media file not found on disk.');
        }

        $this->mediaShareService->recordDownload($share);

        // Detect MIME from actual bytes, not just the stored string.
        $mimeType = mime_content_type($absolutePath) ?: ($share->mime_type ?: 'application/octet-stream');

        // If audio, convert to standard MP3 for universal playback
        if ($share->media_type === 'audio' || str_starts_with($mimeType, 'audio/') || $mimeType === 'application/ogg') {
            if ($mimeType !== 'audio/mpeg' && strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION)) !== 'mp3') {
                $ffmpeg = self::findFfmpegBinary();
                if ($ffmpeg) {
                    $cacheDir = Storage::disk('public')->path('whatsapp-media/mp3');
                    if (! is_dir($cacheDir)) {
                        @mkdir($cacheDir, 0755, true);
                    }
                    $baseName = pathinfo($share->original_filename, PATHINFO_FILENAME) ?: ('share_' . $share->id);
                    $mp3Filename = $baseName . '.mp3';
                    $mp3Path = $cacheDir . '/share_' . $share->id . '.mp3';

                    if (! file_exists($mp3Path) || filesize($mp3Path) === 0) {
                        $cmd = escapeshellcmd($ffmpeg) . ' -i ' . escapeshellarg($absolutePath)
                            . ' -vn -codec:a libmp3lame -b:a 128k -ar 44100 ' . escapeshellarg($mp3Path) . ' -y 2>&1';
                        @exec($cmd, $out, $ret);
                    }

                    if (file_exists($mp3Path) && filesize($mp3Path) > 0) {
                        return response()->download($mp3Path, $mp3Filename, [
                            'Content-Type'           => 'audio/mpeg',
                            'Cache-Control'          => 'private, max-age=604800',
                            'Accept-Ranges'          => 'bytes',
                            'X-Content-Type-Options' => 'nosniff',
                        ]);
                    }
                }
            }
        }

        return response()->file($absolutePath, [
            // Force Save-As dialog — never inline render (which can lower quality).
            'Content-Disposition'    => 'attachment; filename="' . addslashes($share->original_filename) . '"',
            'Content-Type'           => $mimeType,
            'Content-Length'         => filesize($absolutePath),
            // Critical: no proxy/CDN re-encoding.
            'Cache-Control'          => 'private, no-transform',
            'X-Content-Type-Options' => 'nosniff',
            // Resumable downloads.
            'Accept-Ranges'          => 'bytes',
        ]);
    }

    /**
     * GET /media/download-audio-mp3?url=...&name=...
     *
     * Converts any audio format (WebM, OGG, Opus, WAV) to genuine MP3 on-the-fly using
     * FFmpeg, caching the resulting MP3 for instant subsequent downloads, and returns it
     * with Content-Type: audio/mpeg and an .mp3 filename.
     */
    public function downloadAudioMp3(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $url = $request->query('url', '');
        $requestedName = $request->query('name', '');

        if (!$url) {
            abort(400, 'Missing audio URL parameter.');
        }

        // Determine base filename
        $baseName = $requestedName ? pathinfo($requestedName, PATHINFO_FILENAME) : 'audio';
        $downloadFilename = $baseName . '.mp3';

        // 1. Resolve local file path from url
        $localPath = null;

        // Pattern A: /media/stream/{messageId}
        if (preg_match('#/media/stream/(\d+)#', $url, $matches)) {
            $message = \App\Models\Message::with('conversation')->find((int) $matches[1]);
            if ($message) {
                if ($message->conversation && !$message->conversation->isAccessibleBy(Auth::user())) {
                    abort(403, 'Unauthorized conversation access.');
                }
                if ($message->media_url) {
                    $localPath = Storage::disk('public')->path($message->media_url);
                }
            }
        }

        // Pattern B: /storage/... or public relative path
        if (!$localPath) {
            if (str_contains($url, '/storage/')) {
                $sub = explode('/storage/', $url, 2)[1] ?? '';
                $sub = explode('?', $sub, 2)[0];
                $candidate = Storage::disk('public')->path($sub);
                if (file_exists($candidate)) {
                    $localPath = $candidate;
                }
            } elseif (str_contains($url, 'shared-media/')) {
                $sub = 'shared-media/' . (explode('shared-media/', $url, 2)[1] ?? '');
                $sub = explode('?', $sub, 2)[0];
                $candidate = Storage::disk('public')->path($sub);
                if (file_exists($candidate)) {
                    $localPath = $candidate;
                }
            }
        }

        // Pattern C: find by filename or sha256 in MediaShare
        if (!$localPath) {
            $parsedPath = parse_url($url, PHP_URL_PATH) ?? '';
            $fileBasename = basename($parsedPath);
            if ($fileBasename) {
                $share = MediaShare::where('storage_path', 'like', "%{$fileBasename}%")->first();
                if ($share && $share->isAccessible()) {
                    $this->authorizeShareAccess($share);
                    $localPath = Storage::disk('public')->path($share->storage_path);
                }
            }
        }

        if (!$localPath || !file_exists($localPath)) {
            // If external URL that couldn't be resolved locally, redirect as fallback
            if (filter_var($url, FILTER_VALIDATE_URL)) {
                return redirect()->away($url);
            }
            abort(404, 'Audio file not found on server.');
        }

        // Check if file is already MPEG MP3
        $mime = mime_content_type($localPath) ?: '';
        if ($mime === 'audio/mpeg' || str_ends_with(strtolower($localPath), '.mp3')) {
            return response()->download($localPath, $downloadFilename, [
                'Content-Type' => 'audio/mpeg',
                'Cache-Control' => 'private, no-transform, max-age=3600',
            ]);
        }

        // Transcode to MP3 using audio cache
        $cacheDir = storage_path('app/public/audio-mp3-cache');
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }

        $hash = hash_file('sha256', $localPath);
        $cachedMp3 = $cacheDir . '/' . $hash . '.mp3';

        if (!file_exists($cachedMp3) || filesize($cachedMp3) === 0) {
            $converted = $this->transcodeToMp3($localPath, $cachedMp3);
            if (!$converted || !file_exists($cachedMp3) || filesize($cachedMp3) === 0) {
                // Fallback: serve original file with .mp3 filename and audio/mpeg header
                return response()->download($localPath, $downloadFilename, [
                    'Content-Type' => 'audio/mpeg',
                ]);
            }
        }

        return response()->download($cachedMp3, $downloadFilename, [
            'Content-Type' => 'audio/mpeg',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * Transcode an audio file to MP3 (128kbps stereo/mono) using local FFmpeg or Docker GoWA FFmpeg.
     */
    protected function transcodeToMp3(string $sourcePath, string $targetMp3Path): bool
    {
        // 1. Try host ffmpeg if installed
        $ffmpeg = self::findFfmpegBinary();
        if ($ffmpeg) {
            $cmd = escapeshellcmd($ffmpeg) . ' -i ' . escapeshellarg($sourcePath) . ' -c:a libmp3lame -b:a 128k -f mp3 ' . escapeshellarg($targetMp3Path) . ' -y 2>&1';
            @exec($cmd, $out, $ret);
            if ($ret === 0 && file_exists($targetMp3Path) && filesize($targetMp3Path) > 0) {
                return true;
            }
        }

        // 2. Try Docker container whatsapp-dev (has ffmpeg + libmp3lame pre-installed)
        try {
            $cmd = 'docker exec -i whatsapp-dev ffmpeg -i pipe:0 -c:a libmp3lame -b:a 128k -f mp3 pipe:1';
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $process = @proc_open($cmd, $descriptors, $pipes);
            if (is_resource($process)) {
                fwrite($pipes[0], file_get_contents($sourcePath));
                fclose($pipes[0]);
                $mp3Bytes = stream_get_contents($pipes[1]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                $status = proc_close($process);
                if ($status === 0 && strlen($mp3Bytes) > 0) {
                    file_put_contents($targetMp3Path, $mp3Bytes);
                    return true;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Docker ffmpeg mp3 transcoding error: ' . $e->getMessage());
        }

        return false;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Media history for a conversation (JSON API)
     |──────────────────────────────────────────────────────────── */

    /**
     * GET /api/conversations/{id}/media?type=image&page=1
     *
     * Returns paginated list of all non-deleted, non-expired shares in the
     * conversation. The caller must be authorised to see the conversation.
     */
    public function index(Request $request, int $conversationId): JsonResponse
    {
        $conversation = Conversation::findOrFail($conversationId);

        if (! $conversation->isAccessibleBy(Auth::user())) {
            abort(403, 'You do not have access to this conversation.');
        }

        $type   = $request->query('type'); // image|video|audio|document|null
        $shares = $this->mediaShareService->getSharesForConversation($conversation, $type);

        $items = $shares->getCollection()->map(fn(MediaShare $s) => [
            'id'                => $s->id,
            'media_type'        => $s->media_type,
            'original_filename' => $s->original_filename,
            'mime_type'         => $s->mime_type,
            'file_size'         => $s->file_size,
            'human_file_size'   => $s->human_file_size,
            'public_url'        => $s->getPublicUrl(),
            'download_url'      => route('media.share.download', $s->id),
            'status'            => $s->status,
            'download_count'    => $s->download_count,
            'expires_at'        => $s->expires_at?->toISOString(),
            'created_at'        => $s->created_at->toISOString(),
            'sender'            => $s->sender ? ['id' => $s->sender->id, 'name' => $s->sender->name] : null,
            'is_forward'        => ! is_null($s->shared_from_message_id),
        ]);

        return response()->json([
            'success' => true,
            'data'    => $items,
            'meta'    => [
                'total'        => $shares->total(),
                'current_page' => $shares->currentPage(),
                'last_page'    => $shares->lastPage(),
                'per_page'     => $shares->perPage(),
            ],
        ]);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Soft-delete a share
     |──────────────────────────────────────────────────────────── */

    /**
     * DELETE /api/media-shares/{id}
     *
     * Only the sender or an Admin / Super Admin can delete a share.
     */
    public function destroy(int $id): JsonResponse
    {
        $share = MediaShare::findOrFail($id);
        $user  = Auth::user();

        $isOwner = $share->sender_id === $user->id;
        $isAdmin = $user->hasRole('Super Admin') || $user->hasRole('Admin');

        if (! $isOwner && ! $isAdmin) {
            abort(403, 'You do not have permission to delete this share.');
        }

        $share->softDelete();

        return response()->json(['success' => true, 'message' => 'Media share deleted.']);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Private helpers
     |──────────────────────────────────────────────────────────── */

    private function authorizeShareAccess(MediaShare $share): void
    {
        $conversation = Conversation::findOrFail($share->conversation_id);

        if (! $conversation->isAccessibleBy(Auth::user())) {
            abort(403, 'You do not have access to this media.');
        }
    }
}