<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\MediaShare;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * MediaShareService
 * ─────────────────────────────────────────────────────────────────────────────
 * All business logic for the CRM media-sharing feature:
 *
 *   • storeUploadedMedia()   — validate, deduplicate, store, create DB record
 *   • forwardMedia()         — clone a share into another conversation
 *   • recordDownload()       — increment counter, update last_downloaded_at
 *   • purgeExpired()         — called by the scheduled command; removes expired files
 *   • getSharesForConversation() — paginated media history
 *
 * No WhatsApp API calls are made here — this service is purely CRM-internal.
 * WhatsApp delivery is handled by the Inbox Livewire component which calls
 * WhatsAppService after a successful share is created.
 */
class MediaShareService
{
    /* ─────────────────────────────────────────────────────────────
     |  Allowed MIME types and per-type size limits
     |──────────────────────────────────────────────────────────── */

    /** @var array<string, list<string>> */
    public const ALLOWED_MIMES = [
        'image'    => [
            'image/jpeg', 'image/png', 'image/webp', 'image/gif',
        ],
        'video'    => [
            'video/mp4', 'video/3gpp', 'video/quicktime',
            'video/webm', 'video/x-msvideo',
        ],
        'audio'    => [
            'audio/aac', 'audio/mp4', 'audio/mpeg',
            'audio/ogg', 'audio/wav', 'audio/amr',
            'audio/webm', 'audio/opus', 'audio/x-m4a', 'audio/x-wav',
        ],
        'document' => [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.ms-powerpoint',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'text/plain',
            'application/zip',
            'application/x-zip-compressed',
            'application/x-rar-compressed',
            'application/vnd.rar',
            'application/x-rar',
            'application/x-7z-compressed',
        ],
    ];

    /** @var array<string, int> max bytes per type */
    public const MAX_SIZE = [
        'image'    =>   10 * 1_048_576,   // 10 MB
        'video'    =>  100 * 1_048_576,   // 100 MB
        'audio'    =>   16 * 1_048_576,   // 16 MB
        'document' =>  100 * 1_048_576,   // 100 MB
    ];

    /* ─────────────────────────────────────────────────────────────
     |  Upload + store
     |──────────────────────────────────────────────────────────── */

    /**
     * Validate, deduplicate and store an uploaded file.
     *
     * Returns a newly-created MediaShare (status = 'uploading'; caller must
     * call markSent() after the WhatsApp delivery is confirmed).
     *
     * Throws \InvalidArgumentException on validation failure.
     * Throws \RuntimeException on storage failure.
     *
     * @param  UploadedFile  $file
     * @param  Conversation  $conversation
     * @param  User          $sender
     * @param  array{expires_in_hours?: int|null, media_type?: string}  $options
     */
    public function storeUploadedMedia(
        UploadedFile  $file,
        Conversation  $conversation,
        User          $sender,
        array         $options = []
    ): MediaShare {
        $origName  = $file->getClientOriginalName();
        $mime      = $file->getMimeType() ?? 'application/octet-stream';
        $mimeBase  = explode(';', strtolower($mime))[0];

        // Voice recordings recorded in browser often arrive as WebM audio but are sniffed
        // by PHP fileinfo as video/webm (Matroska container) or application/octet-stream.
        $origLower = strtolower($origName);
        if (
            str_starts_with($origLower, 'voice-') ||
            str_starts_with($origLower, 'recording-') ||
            str_ends_with($origLower, '.opus') ||
            ($options['media_type'] ?? '') === 'audio'
        ) {
            if ($mimeBase === 'video/webm' || $mimeBase === 'application/octet-stream') {
                $mimeBase = 'audio/webm';
                $mime     = 'audio/webm';
            }
        }

        $mediaType = $options['media_type'] ?? MediaShare::mediaTypeFromMime($mimeBase);
        $sizeBytes = $file->getSize();

        // ── Validation ────────────────────────────────────────────────
        $this->validateMime($mimeBase, $mediaType);
        $this->validateSize($sizeBytes, $mediaType);

        // ── Deduplication via SHA-256 ─────────────────────────────────
        // If we already have this exact file stored, reuse the path instead
        // of writing a duplicate to disk.
        $hash         = hash_file('sha256', $file->getRealPath());
        $existingPath = $this->findDuplicateStoragePath($hash);

        if ($existingPath) {
            $storedPath = $existingPath;
        } else {
            // Store preserving original quality — no transcoding, no compression.
            // Files go into shared-media/YYYY/MM/ for easy date-based cleanup.
            $subDir = 'shared-media/' . now()->format('Y/m');
            $storedPath = $file->storePublicly($subDir, 'public');

            if (! $storedPath) {
                throw new \RuntimeException('Failed to store uploaded file to disk.');
            }
        }

        // ── Expiry ────────────────────────────────────────────────────
        $expiresAt = null;
        if (! empty($options['expires_in_hours']) && $options['expires_in_hours'] > 0) {
            $expiresAt = now()->addHours((int) $options['expires_in_hours']);
        }

        // ── Create DB record ──────────────────────────────────────────
        $share = MediaShare::create([
            'conversation_id' => $conversation->id,
            'sender_id'       => $sender->id,
            'storage_path'    => $storedPath,
            'original_filename' => $origName,
            'mime_type'       => $mime,
            'file_size'       => $sizeBytes,
            'sha256_hash'     => $hash,
            'media_type'      => $mediaType,
            'status'          => 'uploading',
            'expires_at'      => $expiresAt,
        ]);

        Log::info('MediaShareService: file stored', [
            'share_id'   => $share->id,
            'path'       => $storedPath,
            'mime'       => $mime,
            'size'       => $sizeBytes,
            'hash'       => $hash,
            'reused'     => (bool) $existingPath,
            'conv'       => $conversation->id,
            'sender'     => $sender->id,
        ]);

        return $share;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Forward existing media into a different conversation
     |──────────────────────────────────────────────────────────── */

    /**
     * Forward an existing message's media into $targetConversation.
     *
     * Creates a new MediaShare (and linked Message) without duplicating the
     * file on disk — both rows point at the same storage_path / original_media_url.
     *
     * @param  Message      $sourceMessage   — the message whose media is forwarded
     * @param  Conversation $targetConversation
     * @param  User         $sender
     */
    public function forwardMedia(
        Message      $sourceMessage,
        Conversation $targetConversation,
        User         $sender
    ): MediaShare {
        if (! $sourceMessage->media_url) {
            throw new \InvalidArgumentException('Source message has no media to forward.');
        }

        $meta      = $sourceMessage->meta_json ?? [];
        $mime      = $meta['mime_type'] ?? 'application/octet-stream';
        $mimeBase  = explode(';', strtolower($mime))[0];
        $mediaType = MediaShare::mediaTypeFromMime($mimeBase);
        $fileSize  = $meta['file_size'] ?? 0;
        $origName  = $meta['filename'] ?? basename($sourceMessage->media_url);

        // Determine whether the source is a locally-stored file or an external URL
        $isLocal = ! str_starts_with($sourceMessage->media_url, 'http');

        $share = MediaShare::create([
            'conversation_id'        => $targetConversation->id,
            'sender_id'              => $sender->id,
            'storage_path'           => $isLocal ? $sourceMessage->media_url : null,
            'original_media_url'     => $isLocal ? null : $sourceMessage->media_url,
            'original_filename'      => $origName,
            'mime_type'              => $mime,
            'file_size'              => $fileSize,
            'media_type'             => $mediaType,
            'shared_from_message_id' => $sourceMessage->id,
            'status'                 => 'uploading',
        ]);

        Log::info('MediaShareService: media forwarded', [
            'share_id'         => $share->id,
            'source_message'   => $sourceMessage->id,
            'target_conv'      => $targetConversation->id,
            'sender'           => $sender->id,
        ]);

        return $share;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Link a Message record back to a share
     |──────────────────────────────────────────────────────────── */

    public function linkMessage(MediaShare $share, Message $message): void
    {
        $share->update(['message_id' => $message->id]);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Download tracking
     |──────────────────────────────────────────────────────────── */

    public function recordDownload(MediaShare $share): void
    {
        $share->increment('download_count');
        $share->update(['last_downloaded_at' => now()]);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Expiry / purge
     |──────────────────────────────────────────────────────────── */

    /**
     * Find all expired shares, soft-delete them, and remove orphaned files.
     * Intended to be called from a scheduled Artisan command (e.g. hourly).
     *
     * Returns the count of purged shares.
     */
    public function purgeExpired(): int
    {
        $expired = MediaShare::query()
            ->where('is_deleted', false)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->get();

        $purged = 0;

        foreach ($expired as $share) {
            // Remove physical file only if no other non-deleted share references it
            if ($share->storage_path) {
                $refCount = MediaShare::where('storage_path', $share->storage_path)
                    ->where('is_deleted', false)
                    ->where('id', '!=', $share->id)
                    ->count();

                if ($refCount === 0) {
                    try {
                        Storage::disk('public')->delete($share->storage_path);
                    } catch (\Exception $e) {
                        Log::warning('MediaShareService: could not delete file', [
                            'path'  => $share->storage_path,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            }

            $share->update(['is_deleted' => true]);
            $purged++;
        }

        if ($purged > 0) {
            Log::info("MediaShareService: purged {$purged} expired shares.");
        }

        return $purged;
    }

    /* ─────────────────────────────────────────────────────────────
     |  History queries
     |──────────────────────────────────────────────────────────── */

    /**
     * Returns paginated, access-controlled media shares for a conversation,
     * optionally filtered by media type.
     *
     * @param  string|null $type  image|video|audio|document|null (all)
     */
    public function getSharesForConversation(
        Conversation $conversation,
        ?string      $type = null,
        int          $perPage = 20
    ) {
        $query = MediaShare::with('sender:id,name')
            ->where('conversation_id', $conversation->id)
            ->where('is_deleted', false)
            ->where(fn($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByDesc('created_at');

        if ($type) {
            $query->where('media_type', $type);
        }

        return $query->paginate($perPage);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Private helpers
     |──────────────────────────────────────────────────────────── */

    private function validateMime(string $mimeBase, string $mediaType): void
    {
        $allowed = array_merge(...array_values(self::ALLOWED_MIMES));
        if (! in_array($mimeBase, $allowed, true)) {
            throw new \InvalidArgumentException(
                "Unsupported file type '{$mimeBase}'. Allowed: images, videos, audio, and documents."
            );
        }
    }

    private function validateSize(int $bytes, string $mediaType): void
    {
        $max = self::MAX_SIZE[$mediaType] ?? (100 * 1_048_576);
        if ($bytes > $max) {
            $maxMb  = number_format($max / 1_048_576, 0);
            $fileMb = number_format($bytes / 1_048_576, 1);
            throw new \InvalidArgumentException(
                "File too large ({$fileMb} MB). Maximum for {$mediaType} is {$maxMb} MB."
            );
        }
    }

    /**
     * Returns the storage_path of a previously stored file with the same SHA-256,
     * or null if no duplicate exists.
     */
    private function findDuplicateStoragePath(string $hash): ?string
    {
        return MediaShare::where('sha256_hash', $hash)
            ->whereNotNull('storage_path')
            ->where('is_deleted', false)
            ->value('storage_path');
    }
}
