<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * WhatsappDisconnectLog
 *
 * Tracks every time the WhatsApp device is disconnected from the CRM.
 * Stores a sync checkpoint (the last message seen before disconnect) so
 * that ReconnectSyncJob can fill the gap when the device reconnects.
 *
 * @property int         $id
 * @property string|null $device_id
 * @property string|null $connected_phone
 * @property int|null    $last_synced_message_id   DB PK of the last Message before disconnect
 * @property string|null $last_synced_whatsapp_id  GoWA whatsapp_id of that message
 * @property \Carbon\Carbon|null $last_synced_at   created_at of that message
 * @property \Carbon\Carbon|null $reconnect_synced_at  filled once gap-fill job completes
 * @property string|null $logout_http_status
 * @property string|null $delete_device_http_status
 * @property int|null    $disconnected_by
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class WhatsappDisconnectLog extends Model
{
    protected $table = 'whatsapp_disconnect_log';

    protected $fillable = [
        'device_id',
        'connected_phone',
        'last_synced_message_id',
        'last_synced_whatsapp_id',
        'last_synced_at',
        'reconnect_synced_at',
        'logout_http_status',
        'delete_device_http_status',
        'disconnected_by',
    ];

    protected $casts = [
        'last_synced_at'      => 'datetime',
        'reconnect_synced_at' => 'datetime',
    ];

    /* ─────────────────────────────────────────────────────────────
     |  Relationships
     |──────────────────────────────────────────────────────────── */

    public function disconnectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disconnected_by');
    }

    /* ─────────────────────────────────────────────────────────────
     |  Factory helper — snapshot the current sync checkpoint
     |──────────────────────────────────────────────────────────── */

    /**
     * Build the checkpoint data from the current state of the messages table.
     * Call this immediately before recording a disconnect so the snapshot is
     * as fresh as possible.
     *
     * @return array{last_synced_message_id: int|null, last_synced_whatsapp_id: string|null, last_synced_at: \Carbon\Carbon|null}
     */
    public static function buildCheckpoint(): array
    {
        $last = Message::whereNotNull('whatsapp_id')
            ->latest('id')          // DB insert order is more reliable than created_at
            ->first(['id', 'whatsapp_id', 'created_at']);

        return [
            'last_synced_message_id'  => $last?->id,
            'last_synced_whatsapp_id' => $last?->whatsapp_id,
            'last_synced_at'          => $last?->created_at,
        ];
    }

    /* ─────────────────────────────────────────────────────────────
     |  Query scopes
     |──────────────────────────────────────────────────────────── */

    /**
     * The most recent disconnect entry that has a checkpoint but has NOT yet
     * had its gap filled.  This is the record the ReconnectSyncJob targets.
     */
    public function scopePendingSync($query)
    {
        return $query
            ->whereNotNull('last_synced_whatsapp_id')
            ->whereNull('reconnect_synced_at')
            ->latest('id');
    }
}