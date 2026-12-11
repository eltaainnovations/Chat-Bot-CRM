<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * App\Models\MediaShare
 *
 * @property int         $id
 * @property int         $conversation_id
 * @property int         $sender_id
 * @property string|null $storage_path        — relative to storage/app/public
 * @property string      $original_filename
 * @property string      $mime_type
 * @property int         $file_size           — bytes
 * @property string|null $sha256_hash
 * @property string|null $original_media_url  — for forwarded WhatsApp media
 * @property string      $media_type          — image|video|audio|document
 * @property int|null    $message_id
 * @property int|null    $shared_from_message_id
 * @property string      $status              — uploading|sent|delivered|read|failed
 * @property string|null $status_error
 * @property \Carbon\Carbon|null $expires_at
 * @property bool        $is_deleted
 * @property int         $download_count
 * @property \Carbon\Carbon|null $last_downloaded_at
 * @property \Carbon\Carbon      $created_at
 * @property \Carbon\Carbon      $updated_at
 */
class MediaShare extends Model
{
    protected $fillable = [
        'conversation_id',
        'sender_id',
        'storage_path',
        'original_filename',
        'mime_type',
        'file_size',
        'sha256_hash',
        'original_media_url',
        'media_type',
        'message_id',
        'shared_from_message_id',
        'status',
        'status_error',
        'expires_at',
        'is_deleted',
        'download_count',
        'last_downloaded_at',
    ];

    protected $casts = [
        'expires_at'          => 'datetime',
        'last_downloaded_at'  => 'datetime',
        'is_deleted'          => 'boolean',
        'file_size'           => 'integer',
        'download_count'      => 'integer',
    ];

    /* ─────────────────────────────────────────────────────────────
     |  Relationships
     |──────────────────────────────────────────────────────────── */

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }

    public function sharedFromMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'shared_from_message_id');
    }

    /* ─────────────────────────────────────────────────────────────
     |  URL helpers
     |──────────────────────────────────────────────────────────── */

    /**
     * Public URL to the file — resolves both uploaded and forwarded media.
     * Routes through the authenticated stream controller so media renders
     * correctly regardless of nginx/symlink configuration.
     */
    public function getPublicUrl(): ?string
    {
        if ($this->is_deleted) {
            return null;
        }

        // Forwarded WhatsApp inbound media (external URL, not stored locally)
        if ($this->original_media_url && ! $this->storage_path) {
            return $this->original_media_url;
        }

        // If linked to a message, stream through the authenticated route.
        if ($this->message_id) {
            return route('media.stream', ['messageId' => $this->message_id]);
        }

        // Fallback: direct storage URL (e.g. during upload before message is linked).
        if ($this->storage_path) {
            return asset('storage/' . $this->storage_path);
        }

        return null;
    }

    /**
     * Absolute filesystem path for streaming / integrity checks.
     */
    public function getAbsolutePath(): ?string
    {
        if (! $this->storage_path) {
            return null;
        }

        return Storage::disk('public')->path($this->storage_path);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Status helpers
     |──────────────────────────────────────────────────────────── */

    public function markSent(): void
    {
        $this->update(['status' => 'sent']);
    }

    public function markFailed(string $error = ''): void
    {
        $this->update(['status' => 'failed', 'status_error' => $error]);
    }

    public function softDelete(): void
    {
        $this->update(['is_deleted' => true]);
        // Optionally remove the physical file here as well, depending on
        // whether other shares reference the same storage_path.
    }

    /* ─────────────────────────────────────────────────────────────
     |  Access checks
     |──────────────────────────────────────────────────────────── */

    /**
     * Returns true if this share is still accessible (not deleted, not expired).
     */
    public function isAccessible(): bool
    {
        if ($this->is_deleted) {
            return false;
        }

        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        return true;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Human-readable helpers
     |──────────────────────────────────────────────────────────── */

    /**
     * Returns a human-readable file size string (e.g. "4.2 MB").
     */
    public function getHumanFileSizeAttribute(): string
    {
        $bytes = $this->file_size;

        if ($bytes >= 1_073_741_824) {
            return number_format($bytes / 1_073_741_824, 1) . ' GB';
        }
        if ($bytes >= 1_048_576) {
            return number_format($bytes / 1_048_576, 1) . ' MB';
        }
        if ($bytes >= 1_024) {
            return number_format($bytes / 1_024, 0) . ' KB';
        }

        return $bytes . ' B';
    }

    /**
     * Derive the media type bucket from a MIME string.
     */
    public static function mediaTypeFromMime(string $mime): string
    {
        $mime = strtolower(explode(';', $mime)[0]);

        if (str_starts_with($mime, 'image/')) return 'image';
        if (str_starts_with($mime, 'audio/')) return 'audio';
        if (str_starts_with($mime, 'video/')) return 'video';

        return 'document';
    }
}