<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ticket extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'ticket_number',
        'subject',
        'description',
        'conversation_id',
        'message_id',
        'contact_id',
        'created_by',
        'assigned_to',
        'priority',
        'status',
        'category',
        'internal_notes',
        'resolution_notes',
        'due_at',
        'resolved_at',
        'closed_at',
    ];

    protected $casts = [
        'due_at'      => 'datetime',
        'resolved_at' => 'datetime',
        'closed_at'   => 'datetime',
    ];

    /* ─────────────────────────────────────────────────────────────
     |  Relationships
     |──────────────────────────────────────────────────────────── */

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    /* ─────────────────────────────────────────────────────────────
     |  Accessors & Presentation Helpers
     |──────────────────────────────────────────────────────────── */

    public function getPriorityLabelAttribute(): string
    {
        return match ($this->priority) {
            'high'   => 'High',
            'low'    => 'Low',
            default  => 'Medium',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'in_progress' => 'In Progress',
            'resolved'    => 'Resolved',
            'closed'      => 'Closed',
            default       => 'Open',
        };
    }

    public function getPriorityBadgeClassesAttribute(): string
    {
        return match ($this->priority) {
            'high' => 'bg-rose-50 text-rose-700 border-rose-200 ring-rose-500/20',
            'low'  => 'bg-emerald-50 text-emerald-700 border-emerald-200 ring-emerald-500/20',
            default => 'bg-amber-50 text-amber-700 border-amber-200 ring-amber-500/20',
        };
    }

    public function getPriorityDotColorAttribute(): string
    {
        return match ($this->priority) {
            'high'  => 'bg-rose-500',
            'low'   => 'bg-emerald-500',
            default => 'bg-amber-500',
        };
    }

    public function getStatusBadgeClassesAttribute(): string
    {
        return match ($this->status) {
            'in_progress' => 'bg-purple-50 text-purple-700 border-purple-200',
            'resolved'    => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'closed'      => 'bg-gray-100 text-gray-600 border-gray-200',
            default       => 'bg-amber-50 text-amber-700 border-amber-200',
        };
    }

    /**
     * Generate sequential unique ticket identifier: TKT-00001
     */
    public static function generateTicketNumber(): string
    {
        $nextId = (static::withTrashed()->max('id') ?? 0) + 1;
        return 'TKT-' . str_pad((string)$nextId, 5, '0', STR_PAD_LEFT);
    }
}
