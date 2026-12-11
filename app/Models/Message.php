<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Message extends Model
{
    use \App\Traits\SanitizesUtf8;

    protected $fillable = [
        'conversation_id',
        'sender_id',
        'body',
        'whatsapp_id',
        'webhook_event_id',
        'media_id',
        'media_url',
        'meta_json',
        'type',
        'is_internal',
        'status',
        'first_viewed_by',
        'delivered_at',
        'read_at',
        // Group-message sender attribution
        'group_sender_phone',
        'group_sender_name',
    'quoted_message_id',
    'is_pinned',
    'pinned_until',
    'is_approved_for_team',
    'is_starred',
    ];

    protected $casts = [
        'meta_json'    => 'array',
        'is_internal'  => 'boolean',
        'is_approved_for_team' => 'boolean',
        'delivered_at' => 'datetime',
        'read_at'      => 'datetime',
        'pinned_until' => 'datetime',
    ];

    /* ─────────────────────────────────────────────────────────────
     |  Group sender helpers
     |──────────────────────────────────────────────────────────── */

    /**
     * For group messages, returns the display label for the sender.
     * Prefers the stored pushname; falls back to the phone number.
     */
    public function getGroupSenderLabelAttribute(): ?string
    {
        if (!$this->group_sender_phone) {
            return null;
        }

        return $this->group_sender_name ?: $this->group_sender_phone;
    }

    /**
     * True when this message came from a WhatsApp group (has group sender info).
     */
    public function isGroupMessage(): bool
    {
        return !empty($this->group_sender_phone);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Status helpers
     |──────────────────────────────────────────────────────────── */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'sent'      => '✓ Sent',
            'delivered' => '✓✓ Delivered',
            'read'      => '✓✓ Read',
            'failed'    => '✗ Failed',
            'sending'   => '⏳ Sending',
            'received'  => '',           // inbound — no label needed
            default     => '',
        };
    }

    public function getStatusIconAttribute(): string
    {
        return match ($this->status) {
            'sent'      => '<span class="text-gray-400">✓</span>',
            'delivered' => '<span class="text-gray-500">✓✓</span>',
            'read'      => '<span class="text-blue-500">✓✓</span>',
            'failed'    => '<span class="text-red-500">✗</span>',
            'sending'   => '<span class="text-gray-300">⏳</span>',
            'received'  => '',           // inbound — no icon needed
            default     => '',
        };
    }

    public function isDelivered(): bool
    {
        return in_array($this->status, ['delivered', 'read']);
    }

    public function isRead(): bool
    {
        return $this->status === 'read';
    }

    public function isIncoming(): bool
    {
        // A message is incoming if sender_id is null AND it was NOT sent from our phone
        return $this->sender_id === null && empty($this->meta_json['from_phone']);
    }

    public function isOutgoing(): bool
    {
        // Outgoing = sent by a CRM agent (sender_id set) OR sent from our phone
        return $this->sender_id !== null || !empty($this->meta_json['from_phone']);
    }

    public function isSentFromPhone(): bool
    {
        return !empty($this->meta_json['from_phone']);
    }

    public function isDeletedFromStorage(): bool
    {
        return !empty($this->meta_json['deleted_from_storage']);
    }

    /**
     * Metadata describing when and by whom a gallery-deleted media file was removed in CRM.
     *
     * @return array{deleted_by: string, deleted_at: string, deleted_at_iso: string}|null
     */
    public function getDeletedFromStorageInfoAttribute(): ?array
    {
        if (!$this->isDeletedFromStorage()) {
            return null;
        }

        $meta = $this->meta_json ?? [];
        $deletedBy = trim((string) ($meta['storage_deleted_by_name'] ?? ''));
        $rawAt = $meta['storage_deleted_at'] ?? null;
        $tz = \App\Helpers\TimezoneHelper::getSystemTimezone() ?: config('app.timezone', 'UTC');

        $formattedAt = '';
        $isoAt = '';
        if (!empty($rawAt)) {
            try {
                $dt = Carbon::parse($rawAt)->setTimezone($tz);
                $formattedAt = $dt->format('d M Y, h:i A');
                $isoAt = $dt->utc()->toIso8601String();
            } catch (\Throwable $e) {
                $formattedAt = (string) $rawAt;
            }
        }

        return [
            'deleted_by'     => $deletedBy !== '' ? $deletedBy : 'Admin',
            'deleted_at'     => $formattedAt,
            'deleted_at_iso' => $isoAt,
        ];
    }

    /**
     * Resolve display label, source type, and hover tooltip for an outgoing bubble.
     *
     * @return array{source: string, label: string, tooltip: string}|null
     */
    public function getOutboundAttributionAttribute(): ?array
    {
        if ($this->is_internal || !$this->isOutgoing()) {
            return null;
        }

        if ($this->isSentFromPhone() || !$this->sender_id) {
            return [
                'source'  => 'phone',
                'label'   => '📱 Sent from phone',
                'tooltip' => 'Sent directly from WhatsApp on phone',
            ];
        }

        $sender = $this->sender;
        $name = $sender
            ? ($sender->trashed() ? 'Deleted User (' . $sender->name . ')' : $sender->name)
            : 'Team Member';

        if ($sender && ($sender->hasRole('Super Admin') || $sender->hasRole('Admin'))) {
            return [
                'source'  => 'super_admin',
                'label'   => 'Sent by Super Admin',
                'tooltip' => 'Sent by ' . $name . ' (Super Admin)',
            ];
        }

        return [
            'source'  => 'member',
            'label'   => 'Sent by ' . $name,
            'tooltip' => 'Sent by ' . $name,
        ];
    }

    /* ─────────────────────────────────────────────────────────────
     |  Accessors
     |──────────────────────────────────────────────────────────── */
    public function getBodyAttribute(?string $value): string
{
    $v = $value ?? '';
    return mb_check_encoding($v, 'UTF-8') ? $v : mb_convert_encoding($v, 'UTF-8', 'UTF-8');
}

    public function getPublicMediaUrl(): ?string
    {
        if ($this->isDeletedFromStorage()) {
            return null;
        }

        if (!$this->media_url && !$this->media_id && empty($this->meta_json['gowa_media_path'])) {
            return null;
        }

        // External URL already stored (e.g. WhatsApp CDN before local download) — use as-is.
        if ($this->media_url && str_starts_with($this->media_url, 'http')) {
            return $this->media_url;
        }

        // Route through the authenticated stream controller so media is served
        // by Laravel regardless of whether the storage symlink exists or nginx
        // is configured to allow direct /storage/ access.
        if ($this->id) {
            return route('media.stream', ['messageId' => $this->id]);
        }

        // Fallback for unsaved/in-memory instances.
        return $this->media_url ? asset('storage/' . $this->media_url) : null;
    }

    public function getVideoThumbnailUrl(): ?string
    {
        if ($this->isDeletedFromStorage()) {
            return null;
        }

        if ($this->type !== 'video' || (!$this->media_url && !$this->media_id && empty($this->meta_json['gowa_media_path']))) {
            return null;
        }

        if ($this->id) {
            return route('media.thumbnail', ['messageId' => $this->id]);
        }

        return null;
    }

    public function getAudioMp3Url(): ?string
    {
        if ($this->isDeletedFromStorage()) {
            return null;
        }

        if (!in_array($this->type, ['audio', 'voice', 'ptt']) || (!$this->media_url && !$this->media_id && empty($this->meta_json['gowa_media_path']))) {
            return null;
        }

        if ($this->id) {
            return route('media.audio.mp3', ['messageId' => $this->id]);
        }

        return $this->getPublicMediaUrl();
    }

    public function getFormattedTimeAttribute(): string
    {
        return $this->created_at?->format('H:i') ?? '';
    }

    public function getRelativeTimeAttribute(): string
    {
        return $this->created_at?->diffForHumans() ?? '';
    }

    /* ─────────────────────────────────────────────────────────────
     |  Relationships
     |──────────────────────────────────────────────────────────── */
    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id')->withTrashed();
    }

    public function firstViewedBy()
{
    return $this->belongsTo(User::class, 'first_viewed_by')->withTrashed();
}
public function quotedMessage()
{
    return $this->belongsTo(Message::class, 'quoted_message_id');
}

public function ticket()
{
    return $this->hasOne(Ticket::class, 'message_id');
}
protected static function booted(): void
{
    static::created(function (Message $message) {
        // Keep conversations sorted by actual last-message time, not by
        // unrelated updates (read status, assignment, tags, etc).
        // Query-builder update() — does NOT touch conversations.updated_at.
        \App\Models\Conversation::where('id', $message->conversation_id)
            ->where(function ($q) use ($message) {
                $q->whereNull('last_message_at')
                  ->orWhere('last_message_at', '<=', $message->created_at);
            })
            ->update(['last_message_at' => $message->created_at]);
    });
}
}