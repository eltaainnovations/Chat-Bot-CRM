<?php

namespace App\Events;

use App\Models\TemplateNotification;
use App\Support\BroadcastChannel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NotificationCreated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public TemplateNotification $notification
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(BroadcastChannel::name('user.' . $this->notification->user_id)),
        ];
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    public function broadcastWith(): array
    {
        return [
            'id'              => $this->notification->id,
            'user_id'         => $this->notification->user_id,
            'template_id'     => $this->notification->template_id,
            'conversation_id' => $this->notification->conversation_id,
            'type'            => $this->notification->type,
            'title'           => $this->notification->title,
            'message'         => $this->notification->message,
            'is_read'         => $this->notification->is_read,
            'timestamp'       => $this->notification->created_at ? $this->notification->created_at->toISOString() : now()->toISOString(),
        ];
    }
}
