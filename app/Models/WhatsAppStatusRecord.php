<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppStatusRecord extends Model
{
    protected $table = 'whatsapp_status_records';

    protected $fillable = [
        'whatsapp_id',
        'device_id',
        'connected_phone',
        'type',
        'content',
        'caption',
        'user_id',
        'is_recurring',
        'recurring_days',
        'repost_count',
        'recurring_until',
        'status',
        'scheduled_at',
        'error_message',
        'last_reposted_at'
    ];

    protected $casts = [
        'is_recurring'     => 'boolean',
        'scheduled_at'     => 'datetime',
        'last_reposted_at' => 'datetime',
        'recurring_until'  => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function device()
    {
        return $this->belongsTo(WhatsAppDevice::class, 'device_id', 'device_id');
    }

    public function isScheduled(): bool
    {
        return $this->status === 'scheduled';
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function scopeScheduled($query)
    {
        return $query->where('status', 'scheduled');
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    public function scopeLast3Days($query)
    {
        return $query->where('status', 'published')
                     ->where('created_at', '>=', now()->subDays(3));
    }
}
