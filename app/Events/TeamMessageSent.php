<?php

namespace App\Events;

use App\Models\TeamMessage;
use App\Support\BroadcastChannel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TeamMessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public TeamMessage $message)
    {
        $this->message->loadMissing('user:id,name,email');
    }

    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel(BroadcastChannel::name('team.discussion')),
        ];

        if ($this->message->recipient_id) {
            $channels[] = new PrivateChannel(BroadcastChannel::name('user.' . $this->message->recipient_id . '.inbox'));
            $channels[] = new PrivateChannel(BroadcastChannel::name('user.' . $this->message->user_id . '.inbox'));
        } else {
            $channels[] = new PrivateChannel(BroadcastChannel::name('global.inbox'));
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'team.message.sent';
    }

    public function broadcastWith(): array
    {
        return [
            'id'             => $this->message->id,
            'user_id'        => $this->message->user_id,
            'user_name'      => $this->message->user?->name,
            'recipient_id'   => $this->message->recipient_id,
            'body'           => $this->message->body,
            'media_type'     => $this->message->media_type,
            'media_name'     => $this->message->media_name,
            'created_at'     => $this->message->created_at ? $this->message->created_at->toIso8601String() : now()->toIso8601String(),
            'formatted_time' => $this->message->created_at ? $this->message->created_at->format('g:i A') : now()->format('g:i A'),
        ];
    }
}
