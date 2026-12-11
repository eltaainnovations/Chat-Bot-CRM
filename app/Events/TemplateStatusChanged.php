<?php

namespace App\Events;

use App\Models\User;
use App\Models\WhatsappTemplate;
use App\Support\BroadcastChannel;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TemplateStatusChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public WhatsappTemplate $template,
        public User             $user,
        public string           $message,
        public string           $newStatus,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(BroadcastChannel::name('user.' . $this->user->id)),
        ];
    }

    public function broadcastAs(): string
    {
        return 'template.status.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'template_id'   => $this->template->id,
            'template_name' => $this->template->display_name ?: $this->template->name,
            'message'       => $this->message,
            'new_status'    => $this->newStatus,
            'timestamp'     => now()->toISOString(),
        ];
    }
}