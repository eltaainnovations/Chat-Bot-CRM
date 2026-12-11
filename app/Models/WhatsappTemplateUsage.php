<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappTemplateUsage extends Model
{
    use \App\Traits\SanitizesUtf8;

    protected $fillable = [
        'template_id',
        'user_id',
        'conversation_id',
        'recipient_phone',
        'wa_message_id',
        'delivery_status',
        'variable_values',
        'sent_at',
        'delivered_at',
        'read_at',
    ];

    protected $casts = [
        'variable_values' => 'array',
        'sent_at'         => 'datetime',
        'delivered_at'    => 'datetime',
        'read_at'         => 'datetime',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(WhatsappTemplate::class, 'template_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
