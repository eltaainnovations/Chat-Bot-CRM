<?php

namespace App\Events;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Support\BroadcastChannel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class MessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Message $message)
    {
        $this->message->load(['sender', 'conversation', 'conversation.assignedUsers', 'conversation.tickets', 'quotedMessage']);
    }

    public function broadcastOn(): array
    {
        // Always broadcast on the per-conversation presence channel so any
        // agent who currently has this chat open receives the event instantly.
        $channels = [
            new PresenceChannel(BroadcastChannel::name('chat.' . $this->message->conversation_id)),
        ];

        $conversation = $this->message->conversation;
        if (! $conversation) {
            return $channels;
        }

        $showNewToTeam = \App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false';

        // Super Admin ALWAYS receives real-time broadcasts
        $superAdminIds = Cache::remember('broadcast_superadmin_ids', 60, function () {
            return User::whereHas('roles', function ($q) {
                $q->where('name', 'Super Admin');
            })->pluck('id');
        });

        foreach ($superAdminIds as $sId) {
            $channels[] = new PrivateChannel(BroadcastChannel::name('user.' . $sId . '.inbox'));
        }

        $targetUserIds = collect();

        // 1. Explicitly assigned team members always receive broadcast
        if ($conversation->claimed_by) {
            $targetUserIds->push($conversation->claimed_by);
        }

        foreach ($conversation->assignedUsers as $assignedUser) {
            $targetUserIds->push($assignedUser->id);
        }

        if ($conversation->relationLoaded('tickets')) {
            foreach ($conversation->tickets as $ticket) {
                if ($ticket->assigned_to && in_array($ticket->status, ['open', 'in_progress', 'pending'])) {
                    $targetUserIds->push($ticket->assigned_to);
                }
            }
        } else {
            $ticketAssignees = $conversation->tickets()
                ->whereIn('status', ['open', 'in_progress', 'pending'])
                ->whereNotNull('assigned_to')
                ->pluck('assigned_to');
            foreach ($ticketAssignees as $tUserId) {
                $targetUserIds->push($tUserId);
            }
        }

        // 2. If SHOW_NEW_MESSAGES_TO_TEAM is enabled, all team members see shared/unassigned updates
        if ($showNewToTeam) {
            $isPrivateClaimed = ($conversation->visibility_mode === Conversation::VISIBILITY_PRIVATE) && !empty($conversation->claimed_by);
            if (! $isPrivateClaimed) {
                $allUserIds = Cache::remember('broadcast_all_user_ids', 60, function () {
                    return User::pluck('id');
                });
                foreach ($allUserIds as $uId) {
                    $targetUserIds->push($uId);
                }
            }
        }

        foreach ($targetUserIds->unique() as $userId) {
            if ($superAdminIds->contains($userId)) {
                continue;
            }
            $channels[] = new PrivateChannel(BroadcastChannel::name('user.' . $userId . '.inbox'));
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    public function broadcastWith(): array
{
    return [
        'id'              => $this->message->id,
        'conversation_id' => $this->message->conversation_id,
        'body'            => $this->message->body,
        'type'            => $this->message->type,
        'sender_id'       => $this->message->sender_id,
        'is_internal'     => $this->message->is_internal,
        'status'          => $this->message->status,
        'created_at'      => $this->message->created_at->toISOString(),
        'sender'          => $this->message->sender,
        'is_group'        => $this->message->conversation->is_group  ?? false,
        'group_name'      => $this->message->conversation->group_name ?? null,
        'is_edited'       => (bool) ($this->message->meta_json['edited'] ?? false),
        'meta_json'       => $this->message->meta_json,

        // NEW — reply context
        'quoted_message_id' => $this->message->quoted_message_id,
        'quoted_message'    => $this->message->quotedMessage ? [
            'id'                => $this->message->quotedMessage->id,
            'type'              => $this->message->quotedMessage->type,
            'body'              => $this->message->quotedMessage->body,
            'sender_id'         => $this->message->quotedMessage->sender_id,
            'group_sender_name' => $this->message->quotedMessage->group_sender_name,
        ] : null,
    ];
}

}