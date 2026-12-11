<?php

namespace App\Events;

use App\Support\BroadcastChannel;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

// Broadcasts immediately (no queue hop) — consistent with MessageSent /
// MessageReceived / MessageStatusUpdated. Typing indicators are low-volume
// and time-sensitive, so they shouldn't wait behind whatever else is on the
// queue (or stall entirely if the queue worker isn't running/healthy).
class TypingIndicator implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int    $conversationId;
    public string $phone;
    public bool   $isTyping;

    public function __construct(int $conversationId, string $phone, bool $isTyping)
    {
        $this->conversationId = $conversationId;
        $this->phone          = $phone;
        $this->isTyping       = $isTyping;
    }

    public function broadcastOn(): array
    {
        return [new PresenceChannel(BroadcastChannel::name("chat.{$this->conversationId}"))];
    }

    public function broadcastAs(): string
    {
        return 'typing';
    }

    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversationId,
            'phone'           => $this->phone,
            'is_typing'       => $this->isTyping,
        ];
    }
}