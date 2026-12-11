<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Auth;

class Conversation extends Model
{
    protected $fillable = [
        'contact_id',
        'status',
        'claimed_by',
        'unread_count',
        'visibility_mode',  // 'private' | 'shared'
        'is_group',         // bool — true for WhatsApp group conversations
        'group_jid',        // @g.us JID, e.g. "120363123456789@g.us"
        'group_name',       // human-readable group name
        'tags',             // array/json tags for groups, communities, and conversations
        'avatar_url',       // group avatar URL or stored local avatar path
        'connected_phone',  // phone number of the connected WA account
        'is_pinned',
        'is_favourite',
        'last_message_at',
    ];

    protected $casts = [
        'unread_count'    => 'integer',
        'is_group'        => 'boolean',
        'is_pinned'       => 'boolean',
        'is_favourite'    => 'boolean',
        'tags'            => 'array',
        'last_message_at' => 'datetime',
    ];

    /**
     * Get all tags for the conversation (merges group/conversation tags and contact tags).
     */
    public function getAllTagsAttribute(): array
    {
        $convTags = is_array($this->tags) ? $this->tags : [];
        $contactTags = ($this->contact && is_array($this->contact->tags)) ? $this->contact->tags : [];
        return array_values(array_unique(array_merge($convTags, $contactTags)));
    }

    protected static function booted()
    {
        static::created(function ($conversation) {
            if ($conversation->claimed_by) {
                $conversation->assignedUsers()->syncWithoutDetaching([$conversation->claimed_by]);
            }
        });

        static::updated(function ($conversation) {
            if ($conversation->wasChanged('claimed_by')) {
                if ($conversation->claimed_by) {
                    $conversation->assignedUsers()->syncWithoutDetaching([$conversation->claimed_by]);
                }
            }
        });
    }

    /* ─────────────────────────────────────────────────────────────
     |  Visibility constants
     |──────────────────────────────────────────────────────────── */
    const VISIBILITY_PRIVATE = 'private';
    const VISIBILITY_SHARED  = 'shared';

    /* ─────────────────────────────────────────────────────────────
     |  Canonical Conversation Lookup / Creation (prevents duplicates)
     |──────────────────────────────────────────────────────────── */
    public static function normalizeConnectedPhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }
        $clean = trim($phone);
        if ($clean === '' || strtolower($clean) === 'all') {
            return null;
        }
        // Strip JID / device suffix (e.g. "918758381881:4@s.whatsapp.net" -> "918758381881")
        $clean = preg_replace('/[@:].*$/', '', $clean);
        $digits = preg_replace('/\D+/', '', (string) $clean);
        return $digits !== '' ? $digits : null;
    }

    /**
     * Check whether a group name is missing or just a raw JID / "Group <id>" placeholder.
     */
    public static function isPlaceholderGroupName(?string $name, ?string $groupJid = null): bool
    {
        $trimmed = trim((string) $name);
        if ($trimmed === '' || $trimmed === '?' || strcasecmp($trimmed, 'Group') === 0) {
            return true;
        }
        if ($groupJid !== null && $groupJid !== '') {
            $bareJid = preg_replace('/@.*$/', '', trim($groupJid));
            if ($trimmed === trim($groupJid) || ($bareJid !== '' && $trimmed === $bareJid)) {
                return true;
            }
        }
        return (bool) preg_match('/^(?:Group\s+)?\d+(?:-\d+)?(?:@g\.us)?$/i', $trimmed);
    }

    /**
     * Atomically find or create the single canonical Conversation row for a
     * WhatsApp group JID + connected phone number.
     *
     * Prevents duplicate group conversations caused by:
     *  - Closed groups receiving a new message (reopens instead of duplicating)
     *  - Legacy / ReconnectSyncJob rows with NULL or '+'-prefixed connected_phone
     *  - Concurrent webhooks arriving simultaneously for the same group
     */
    public static function findOrCreateGroup(
        string $groupJid,
        ?string $connectedPhone = null,
        ?string $groupName = null,
        ?int $fallbackContactId = null,
        bool $reopenIfClosed = true
    ): self {
        $groupJid = trim($groupJid);
        $normalizedPhone = self::normalizeConnectedPhone($connectedPhone)
            ?? self::normalizeConnectedPhone(\App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE'));

        $resolver = function () use ($groupJid, $normalizedPhone, $groupName, $fallbackContactId, $reopenIfClosed): self {
            $query = self::where('group_jid', $groupJid);

            if ($normalizedPhone !== null) {
                $query->where(function ($q) use ($normalizedPhone) {
                    $q->where('connected_phone', $normalizedPhone)
                      ->orWhere('connected_phone', '+' . $normalizedPhone)
                      ->orWhereNull('connected_phone')
                      ->orWhere('connected_phone', '');
                });
            }

            $conversation = $query
                ->orderByRaw('CASE WHEN connected_phone = ? THEN 0 WHEN connected_phone = ? THEN 1 ELSE 2 END', [
                    $normalizedPhone ?? '',
                    '+' . ($normalizedPhone ?? ''),
                ])
                ->orderByRaw("CASE WHEN status = 'Open' THEN 0 ELSE 1 END")
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->first();

            if (!$conversation) {
                return self::create([
                    'contact_id'      => $fallbackContactId,
                    'status'          => 'Open',
                    'claimed_by'      => null,
                    'unread_count'    => 0,
                    'visibility_mode' => self::VISIBILITY_SHARED,
                    'is_group'        => true,
                    'group_jid'       => $groupJid,
                    'group_name'      => ($groupName && trim($groupName) !== '') ? trim($groupName) : $groupJid,
                    'connected_phone' => $normalizedPhone,
                ]);
            }

            $dirty = false;
            if (!$conversation->is_group) {
                $conversation->is_group = true;
                $dirty = true;
            }
            if ($normalizedPhone !== null && $conversation->connected_phone !== $normalizedPhone) {
                $conversation->connected_phone = $normalizedPhone;
                $dirty = true;
            }
            if ($reopenIfClosed && $conversation->status !== 'Open') {
                $conversation->status = 'Open';
                $dirty = true;
            }
            // Auto-heal unassigned private groups: ensure unassigned chats are shared so team can see incoming messages
            if ($conversation->visibility_mode === self::VISIBILITY_PRIVATE && empty($conversation->claimed_by)) {
                if ($conversation->assignedUsers()->count() === 0) {
                    $conversation->visibility_mode = self::VISIBILITY_SHARED;
                    $dirty = true;
                }
            }
            if ($groupName && !self::isPlaceholderGroupName($groupName, $groupJid) && $conversation->group_name !== trim($groupName)) {
                $conversation->group_name = trim($groupName);
                $dirty = true;
            }
            if ($dirty) {
                $conversation->save();
            }

            return $conversation;
        };

        $lockKey = 'conv_group_lock_' . md5(strtolower($groupJid) . '|' . ($normalizedPhone ?? 'default'));
        try {
            return \Illuminate\Support\Facades\Cache::lock($lockKey, 10)->block(5, $resolver);
        } catch (\Throwable $e) {
            return $resolver();
        }
    }

    /**
     * Atomically find or create the single canonical Conversation row for an
     * individual (1-on-1 DM) contact + connected phone number.
     * Reopens a closed DM when a new message arrives instead of creating duplicates.
     */
    public static function findOrCreateIndividual(
        int $contactId,
        ?string $connectedPhone = null,
        bool $reopenIfClosed = true
    ): self {
        $normalizedPhone = self::normalizeConnectedPhone($connectedPhone)
            ?? self::normalizeConnectedPhone(\App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE'));

        $resolver = function () use ($contactId, $normalizedPhone, $reopenIfClosed): self {
            $query = self::where('contact_id', $contactId)
                ->where('is_group', false);

            if ($normalizedPhone !== null) {
                $query->where(function ($q) use ($normalizedPhone) {
                    $q->where('connected_phone', $normalizedPhone)
                      ->orWhere('connected_phone', '+' . $normalizedPhone)
                      ->orWhereNull('connected_phone')
                      ->orWhere('connected_phone', '');
                });
            }

            $conversation = $query
                ->orderByRaw('CASE WHEN connected_phone = ? THEN 0 WHEN connected_phone = ? THEN 1 ELSE 2 END', [
                    $normalizedPhone ?? '',
                    '+' . ($normalizedPhone ?? ''),
                ])
                ->orderByRaw("CASE WHEN status = 'Open' THEN 0 ELSE 1 END")
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->first();

            if (!$conversation) {
                return self::create([
                    'contact_id'      => $contactId,
                    'status'          => 'Open',
                    'claimed_by'      => null,
                    'unread_count'    => 0,
                    'visibility_mode' => self::VISIBILITY_SHARED,
                    'is_group'        => false,
                    'connected_phone' => $normalizedPhone,
                ]);
            }

            $dirty = false;
            if ($normalizedPhone !== null && $conversation->connected_phone !== $normalizedPhone) {
                $conversation->connected_phone = $normalizedPhone;
                $dirty = true;
            }
            if ($reopenIfClosed && $conversation->status !== 'Open') {
                $conversation->status = 'Open';
                $dirty = true;
            }
            // Auto-heal unassigned private groups: ensure unassigned chats are shared so team can see incoming messages
            if ($conversation->visibility_mode === self::VISIBILITY_PRIVATE && empty($conversation->claimed_by)) {
                if ($conversation->assignedUsers()->count() === 0) {
                    $conversation->visibility_mode = self::VISIBILITY_SHARED;
                    $dirty = true;
                }
            }
            if ($dirty) {
                $conversation->save();
            }

            return $conversation;
        };

        $lockKey = 'conv_dm_lock_' . md5($contactId . '|' . ($normalizedPhone ?? 'default'));
        try {
            return \Illuminate\Support\Facades\Cache::lock($lockKey, 10)->block(5, $resolver);
        } catch (\Throwable $e) {
            return $resolver();
        }
    }

    /* ─────────────────────────────────────────────────────────────
     |  Role helper — true if the user has admin-level access
     |──────────────────────────────────────────────────────────── */
    public static function isAdmin(?\App\Models\User $user = null): bool
    {
        return $user ? ($user->hasRole('Super Admin') || $user->hasRole('Admin')) : false;
    }

    public static function isSuperAdmin(?\App\Models\User $user = null): bool
    {
        return $user ? $user->hasRole('Super Admin') : false;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Global / local access-control scope
     |──────────────────────────────────────────────────────────── */
    public function scopeVisibleTo(Builder $query, ?\App\Models\User $user = null): Builder
    {
        $user ??= Auth::user();

        if (!$user) {
            return $query->whereRaw('0 = 1');
        }

        // Super Admin ALWAYS sees all conversations
        if (self::isSuperAdmin($user)) {
            return $query;
        }

        $showNewToTeam = \App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false';

        if (!$showNewToTeam) {
            // When "Show New Inquiries to Team" is OFF:
            // ONLY Super Admin and assigned users can see chats!
            // No other team member or non-superadmin can see unassigned conversations.
            return $query->where(function ($q) use ($user) {
                $q->where('claimed_by', $user->id)
                  ->orWhereHas('assignedUsers', fn($sub) => $sub->where('users.id', $user->id))
                  ->orWhereHas('tickets', fn($sub) => $sub->where('assigned_to', $user->id)->whereIn('status', ['open', 'in_progress', 'pending']));
            });
        }

        // When "Show New Inquiries to Team" is ON:
        // Admin sees all
        if (self::isAdmin($user)) {
            return $query;
        }

        // Team members see non-private chats, or private chats assigned to them
        return $query->where(function ($q) use ($user) {
            $q->where(function ($sub) {
                $sub->where('visibility_mode', '!=', self::VISIBILITY_PRIVATE)
                    ->orWhereNull('visibility_mode');
            })
            ->orWhere('claimed_by', $user->id)
            ->orWhereHas('assignedUsers', fn($sub) => $sub->where('users.id', $user->id))
            ->orWhereHas('tickets', fn($sub) => $sub->where('assigned_to', $user->id)->whereIn('status', ['open', 'in_progress', 'pending']));
        });
    }

    /* ─────────────────────────────────────────────────────────────
     |  Helper: is this conversation assigned to a given user?
     |──────────────────────────────────────────────────────────── */
    public function isAssignedTo(?\App\Models\User $user): bool
    {
        if (!$user) {
            return false;
        }

        if (!empty($this->claimed_by) && (int)$this->claimed_by === (int)$user->id) {
            return true;
        }

        if ($this->relationLoaded('assignedUsers')) {
            if ($this->assignedUsers->contains('id', $user->id)) {
                return true;
            }
        } else {
            if ($this->assignedUsers()->where('users.id', $user->id)->exists()) {
                return true;
            }
        }

        if ($this->relationLoaded('tickets')) {
            if ($this->tickets->where('assigned_to', $user->id)->whereIn('status', ['open', 'in_progress', 'pending'])->isNotEmpty()) {
                return true;
            }
        } else {
            if ($this->tickets()->where('assigned_to', $user->id)->whereIn('status', ['open', 'in_progress', 'pending'])->exists()) {
                return true;
            }
        }

        return false;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Helper: can a given user access this specific conversation?
     |──────────────────────────────────────────────────────────── */
    public function isAccessibleBy(\App\Models\User $user): bool
    {
        // Super Admin can always access any conversation
        if (self::isSuperAdmin($user)) {
            return true;
        }

        $isAssigned = $this->isAssignedTo($user);

        $showNewToTeam = \App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false';

        if (!$showNewToTeam) {
            // When OFF: ONLY Super Admin and assigned users can access
            return $isAssigned;
        }

        if (self::isAdmin($user)) {
            return true;
        }

        if ($this->visibility_mode === self::VISIBILITY_PRIVATE) {
            return $isAssigned;
        }

        return true;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Group helpers
     |──────────────────────────────────────────────────────────── */

    /**
     * Return the display name shown in the conversation list / header.
     * For groups: group_name (falls back to the group JID stripped of @g.us).
     * For individual chats: contact name or phone.
     */
    public function getDisplayNameAttribute(): string
    {
        if ($this->is_group) {
            $gn = trim($this->group_name ?? '');
            if ($gn !== '') {
                return $gn;
            }
            return $this->group_jid ? (preg_replace('/@.*$/', '', $this->group_jid) ?: 'Group') : 'Group';
        }

        $val = $this->contact?->name ?? $this->contact?->phone ?? 'Unknown';
        if ($val !== 'Unknown' && !str_starts_with($val, '+') && preg_match('/^[0-9]{7,15}$/', $val)) {
            return '+' . $val;
        }
        return $val;
    }

    /**
     * Return avatar URL for group (own avatar_url) or individual (contact avatar_url).
     */
    public function getAvatarUrlAttribute(?string $value): ?string
    {
        if ($this->is_group) {
            if ($value === null || $value === '') {
                return null;
            }
            if (str_contains($value, 'storage/')) {
                return '/' . ltrim(substr($value, strpos($value, 'storage/')), '/');
            }
            if (request()->isSecure() && !str_contains($value, 'localhost') && !str_contains($value, '127.0.0.1')) {
                return str_replace('http://', 'https://', $value);
            }
            return $value;
        }

        return $this->contact?->avatar_url;
    }

    /**
     * Scope: only group conversations.
     */
    public function scopeGroups(Builder $query): Builder
    {
        return $query->where('is_group', true);
    }

    /**
     * Scope: only individual (non-group) conversations.
     */
    public function scopeIndividual(Builder $query): Builder
    {
        return $query->where('is_group', false);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Relationships
     |──────────────────────────────────────────────────────────── */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('created_at');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->ofMany(
            ['id' => 'max'],
            function ($query) {
                $user = auth()->user();
                if ($user && !self::isSuperAdmin($user)) {
                    $showNewToTeam = \App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false';
                    $query->where(function ($sub) use ($user, $showNewToTeam) {
                        if ($showNewToTeam) {
                            $sub->where('messages.is_approved_for_team', true);
                        }
                        $sub->orWhereExists(function ($cQ) use ($user) {
                            $cQ->select(\Illuminate\Support\Facades\DB::raw(1))
                                ->from('conversations')
                                ->whereColumn('conversations.id', 'messages.conversation_id')
                                ->where(function ($assignedQ) use ($user) {
                                    $assignedQ->where('conversations.claimed_by', $user->id)
                                        ->orWhereExists(function ($auQ) use ($user) {
                                            $auQ->select(\Illuminate\Support\Facades\DB::raw(1))
                                                ->from('conversation_user')
                                                ->whereColumn('conversation_user.conversation_id', 'conversations.id')
                                                ->where('conversation_user.user_id', $user->id);
                                        })
                                        ->orWhereExists(function ($tQ) use ($user) {
                                            $tQ->select(\Illuminate\Support\Facades\DB::raw(1))
                                                ->from('tickets')
                                                ->whereColumn('tickets.conversation_id', 'conversations.id')
                                                ->where('tickets.assigned_to', $user->id)
                                                ->whereIn('tickets.status', ['open', 'in_progress', 'pending']);
                                        });
                                });
                        });
                    });
                }
            }
        );
    }

    public function claimedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by');
    }

    public function assignedUsers()
    {
        return $this->belongsToMany(User::class, 'conversation_user')->withTimestamps();
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Unread / read helpers
     |──────────────────────────────────────────────────────────── */
    public function incrementUnread(): void
    {
        $this->timestamps = false;
        \Illuminate\Support\Facades\DB::table('conversations')
            ->where('id', $this->id)
            ->increment('unread_count');
        $this->unread_count++;
        $this->timestamps = true;
    }

    public function markRead(): void
    {
        $user = auth()->user();
        if ($user && !self::isAdmin($user)) {
            $isAssigned = $this->isAssignedTo($user);
            if (!$isAssigned) {
                $unapprovedCount = $this->messages()->where('is_approved_for_team', false)->count();
                if ($unapprovedCount > 0) {
                    // Leave the unread count equal to the number of unapproved messages
                    // so the admin still sees the badge.
                    $this->timestamps = false;
                    $this->update(['unread_count' => $unapprovedCount]);
                    $this->timestamps = true;
                    return;
                }
            }
        }
        $this->timestamps = false;
        $this->update(['unread_count' => 0]);
        $this->timestamps = true;
    }

    public function getMessageCountAttribute(): int
    {
        return $this->messages()->count();
    }
}