<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TemplateNotification extends Model
{
    protected $fillable = [
        'user_id',
        'template_id',
        'conversation_id',
        'type',
        'title',
        'message',
        'old_status',
        'new_status',
        'is_read',
        'read_at',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'read_at' => 'datetime',
    ];

    // ─── Notification type constants ──────────────────────────────
    const TYPE_APPROVED       = 'APPROVED';
    const TYPE_REJECTED       = 'REJECTED';
    const TYPE_PAUSED         = 'PAUSED';
    const TYPE_DISABLED       = 'DISABLED';
    const TYPE_PENDING        = 'PENDING';
    const TYPE_QUALITY_CHANGE = 'QUALITY_CHANGE';
    const TYPE_MESSAGE        = 'MESSAGE';
    const TYPE_NOTE           = 'NOTE';
    const TYPE_ASSIGNMENT     = 'ASSIGNMENT';
    const TYPE_CLOSE          = 'CLOSE';

    // ─── Relationships ─────────────────────────────────────────────
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(WhatsappTemplate::class, 'template_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    // ─── Scopes ────────────────────────────────────────────────────
    public function scopeUnread($query)
    {
        return $query->where('is_read', false);
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope: notifications visible to a user, respecting conversation assignment and connected phone.
     *
     * - If NO WhatsApp device is connected, message-related notifications are completely hidden.
     * - If a specific phone is active/selected (or based on connected phones), only show message
     *   notifications tied to conversations for that connected phone.
     * - Team members also require conversation assignment.
     */
    public function scopeAccessibleToUser($query, \App\Models\User $user, ?string $selectedPhone = null)
    {
        // Always filter to this user's own notifications first
        $query->where('user_id', $user->id);

        // Resolve all actively connected phone numbers
        $connectedPhones = \App\Models\WhatsAppDevice::where('status', 'connected')
            ->whereNotNull('phone_number')
            ->pluck('phone_number')
            ->filter()
            ->values()
            ->all();

        $primaryPhone = \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE');
        if ($primaryPhone && !in_array($primaryPhone, $connectedPhones)) {
            $connectedPhones[] = $primaryPhone;
        }

        // If NO phone is connected at all, DO NOT show any notification messages
        if (empty($connectedPhones)) {
            return $query->whereNull('conversation_id')
                ->whereNotIn('type', [
                    self::TYPE_MESSAGE,
                    self::TYPE_NOTE,
                    self::TYPE_ASSIGNMENT,
                    self::TYPE_CLOSE,
                    'TASK',
                ]);
        }

        // Determine the target connected phone filter
        $activePhone = $selectedPhone ?? session('active_connected_phone') ?? request()->query('phone');

        $connectedDigits = array_map(fn($p) => preg_replace('/\D+/', '', (string) $p), $connectedPhones);
        $activePhoneDigits = (!empty($activePhone) && $activePhone !== 'all')
            ? preg_replace('/\D+/', '', (string) $activePhone)
            : null;

        // If an active phone is specified and matches a connected device, scope to it; otherwise scope to all connected phones
        $targetPhones = [];
        if ($activePhoneDigits && in_array($activePhoneDigits, $connectedDigits)) {
            $targetPhones = [$activePhone];
        } else {
            $targetPhones = $connectedPhones;
        }

        // Build phone variants (with/without '+', raw strings)
        $phoneVariants = [];
        foreach ($targetPhones as $tp) {
            $tpStr = (string)$tp;
            $phoneVariants[] = $tpStr;
            $digits = preg_replace('/\D+/', '', $tpStr);
            if ($digits !== '') {
                $phoneVariants[] = $digits;
                $phoneVariants[] = '+' . $digits;
            }
        }
        $phoneVariants = array_values(array_unique($phoneVariants));

        $isAdmin = $user->hasRole('Super Admin') || $user->hasRole('Admin');

        return $query->where(function ($q) use ($user, $phoneVariants, $connectedPhones, $isAdmin) {
            // Non-conversation notifications (e.g. WhatsApp template status notifications)
            $q->where(function ($nonConvQ) {
                $nonConvQ->whereNull('conversation_id')
                         ->whereNotIn('type', [
                             self::TYPE_MESSAGE,
                             self::TYPE_NOTE,
                             self::TYPE_ASSIGNMENT,
                             self::TYPE_CLOSE,
                             'TASK',
                         ]);
            });

            // Conversation-linked notifications must belong to an active connected phone
            $q->orWhereHas('conversation', function ($convQ) use ($user, $phoneVariants, $connectedPhones, $isAdmin) {
                $convQ->where(function ($cq) use ($phoneVariants, $connectedPhones) {
                    $cq->whereIn('connected_phone', $phoneVariants);
                    if (count($connectedPhones) === 1) {
                        $cq->orWhereNull('connected_phone')
                           ->orWhere('connected_phone', '');
                    }
                });

                // Team members: also verify they are still assigned to the conversation
                if (! $isAdmin) {
                    $convQ->where(function ($inner) use ($user) {
                        $inner->where('claimed_by', $user->id)
                              ->orWhereHas('assignedUsers', function ($pivot) use ($user) {
                                  $pivot->where('users.id', $user->id);
                              });
                    });
                }
            });
        });
    }

    // ─── Helpers ───────────────────────────────────────────────────
    public function markAsRead(): void
    {
        $this->update(['is_read' => true, 'read_at' => now()]);
    }

    /**
     * Icon & color for each notification type.
     */
    public function getIconClass(): string
    {
        return match($this->type) {
            self::TYPE_APPROVED       => 'text-green-500',
            self::TYPE_REJECTED       => 'text-red-500',
            self::TYPE_PAUSED         => 'text-orange-500',
            self::TYPE_DISABLED       => 'text-gray-500',
            self::TYPE_PENDING        => 'text-yellow-500',
            self::TYPE_QUALITY_CHANGE => 'text-blue-500',
            default                   => 'text-gray-400',
        };
    }

    public function getIcon(): string
    {
        return match($this->type) {
            self::TYPE_APPROVED       => '✅',
            self::TYPE_REJECTED       => '❌',
            self::TYPE_PAUSED         => '⏸',
            self::TYPE_DISABLED       => '🚫',
            self::TYPE_PENDING        => '⏳',
            self::TYPE_QUALITY_CHANGE => '📊',
            default                   => 'ℹ️',
        };
    }
}