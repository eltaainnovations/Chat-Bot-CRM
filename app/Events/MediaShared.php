<?php

namespace App\Events;

use App\Models\MediaShare;
use App\Support\BroadcastChannel;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * MediaShared — fired whenever a media file is successfully shared inside the CRM.
 *
 * Broadcasts on two channels:
 *   1. PresenceChannel('chat.<conversation_id>')
 *      — gives the per-conversation real-time notification.
 *        Only agents authorised in routes/channels.php receive it.
 *
 *   2. Channel('global.inbox')
 *      — causes all agents' sidebars to refresh their conversation list
 *        so the "latest message" preview updates immediately.
 *
 * The payload is intentionally minimal — the Livewire component re-fetches
 * the full message list on receipt so there is no risk of stale data.
 */
class MediaShared implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public MediaShare $share)
    {
        $this->share->load('sender:id,name');
    }

    public function broadcastOn(): array
    {
        return [
            new PresenceChannel(BroadcastChannel::name('chat.' . $this->share->conversation_id)),
            new Channel(BroadcastChannel::name('global.inbox')),
        ];
    }

    public function broadcastAs(): string
    {
        return 'media.shared';
    }

    public function broadcastWith(): array
    {
        return [
            'share_id'          => $this->share->id,
            'conversation_id'   => $this->share->conversation_id,
            'media_type'        => $this->share->media_type,
            'original_filename' => $this->share->original_filename,
            'file_size'         => $this->share->file_size,
            'status'            => $this->share->status,
            'sender'            => $this->share->sender
                                    ? ['id' => $this->share->sender->id, 'name' => $this->share->sender->name]
                                    : null,
            'created_at'        => $this->share->created_at->toISOString(),
            'message_id'        => $this->share->message_id,
        ];
    }
}