<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class UserForceLogout implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int $userId;
    public string $reason;
    public ?string $targetSessionHash;

    public function __construct(
        int $userId,
        string $reason = 'Your password was changed. Please log in again.',
        ?string $targetSessionHash = null
    ) {
        $this->userId = $userId;
        $this->reason = $reason;
        $this->targetSessionHash = $targetSessionHash;
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('App.Models.User.' . $this->userId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'user.force.logout';
    }

    public function broadcastWith(): array
    {
        return [
            'reason'              => $this->reason,
            'target_session_hash' => $this->targetSessionHash,
        ];
    }
}
