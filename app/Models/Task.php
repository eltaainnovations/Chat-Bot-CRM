<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Carbon\Carbon;

class Task extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'title',
        'description',
        'conversation_id',
        'contact_id',
        'created_by',
        'assigned_to',
        'priority',
        'status',
        'type',
        'due_at',
        'completed_at',
        'completed_by',
        'subtasks',
    ];

    protected $casts = [
        'due_at'       => 'datetime',
        'completed_at' => 'datetime',
        'subtasks'     => 'array',
    ];

    /* ─────────────────────────────────────────────────────────────
     |  Relationships
     |──────────────────────────────────────────────────────────── */

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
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

    public function completedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by')->withTrashed();
    }

    /* ─────────────────────────────────────────────────────────────
     |  Accessors & Computed Helpers
     |──────────────────────────────────────────────────────────── */

    public function getIsOverdueAttribute(): bool
    {
        return !in_array($this->status, ['completed', 'cancelled'])
            && $this->due_at !== null
            && $this->due_at->isPast();
    }

    public function getIsDueTodayAttribute(): bool
    {
        return !in_array($this->status, ['completed', 'cancelled'])
            && $this->due_at !== null
            && $this->due_at->isToday();
    }

    public function getFormattedDueAttribute(): string
    {
        if (!$this->due_at) {
            return 'No due date';
        }

        if ($this->due_at->isToday()) {
            return 'Today, ' . $this->due_at->format('h:i A');
        }

        if ($this->due_at->isTomorrow()) {
            return 'Tomorrow, ' . $this->due_at->format('h:i A');
        }

        if ($this->due_at->isYesterday()) {
            return 'Yesterday, ' . $this->due_at->format('h:i A');
        }

        if ($this->due_at->isCurrentYear()) {
            return $this->due_at->format('M d, h:i A');
        }

        return $this->due_at->format('M d, Y');
    }

    public function getPriorityBadgeClassesAttribute(): string
    {
        return match ($this->priority) {
            'urgent'           => 'bg-rose-100 text-rose-800 border-rose-300',
            'high'             => 'bg-amber-100 text-amber-800 border-amber-300',
            'medium', 'normal' => 'bg-sky-100 text-sky-800 border-sky-300',
            'low'              => 'bg-emerald-100 text-emerald-800 border-emerald-300',
            default            => 'bg-gray-100 text-gray-700 border-gray-300',
        };
    }

    public function getPriorityDotColorAttribute(): string
    {
        return match ($this->priority) {
            'urgent'           => 'bg-rose-500',
            'high'             => 'bg-amber-500',
            'medium', 'normal' => 'bg-sky-500',
            'low'              => 'bg-emerald-500',
            default            => 'bg-gray-400',
        };
    }

    public function getStatusBadgeClassesAttribute(): string
    {
        return match ($this->status) {
            'completed'   => 'bg-emerald-100 text-emerald-800 border-emerald-300',
            'in_progress' => 'bg-purple-100 text-purple-800 border-purple-300',
            'cancelled'   => 'bg-gray-100 text-gray-500 border-gray-300 line-through',
            default       => 'bg-amber-100 text-amber-800 border-amber-300',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'completed'   => 'Completed',
            'in_progress' => 'In Progress',
            'cancelled'   => 'Cancelled',
            default       => 'To Do',
        };
    }

    public function getTypeLabelAttribute(): string
    {
        return match (strtolower((string)$this->type)) {
            'call'          => 'Phone Call',
            'follow_up'     => 'Follow-up',
            'reminder'      => 'Reminder',
            'payment'       => 'Payment',
            'to_do', 'todo' => 'To-Do',
            default         => ucfirst(str_replace('_', ' ', (string)($this->type ?: 'Task'))),
        };
    }

    public function getTypeIconAttribute(): string
    {
        return match (strtolower((string)$this->type)) {
            'call'          => '📞',
            'follow_up'     => '💬',
            'reminder'      => '⏰',
            'payment'       => '💳',
            'to_do', 'todo' => '📋',
            default         => '✓',
        };
    }

    public function getCompletedSubtasksCountAttribute(): int
    {
        if (empty($this->subtasks) || !is_array($this->subtasks)) {
            return 0;
        }

        return count(array_filter($this->subtasks, fn($item) => !empty($item['done']) || !empty($item['completed'])));
    }

    public function getTotalSubtasksCountAttribute(): int
    {
        return is_array($this->subtasks) ? count($this->subtasks) : 0;
    }
}
