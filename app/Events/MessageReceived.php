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

class MessageReceived implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Message $message)
    {
        $this->message->load(['sender', 'conversation', 'conversation.contact', 'conversation.assignedUsers', 'conversation.tickets']);
    }

    public function broadcastOn(): array
    {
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

        // 1. Explicitly assigned team members always receive broadcast for their conversations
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

        // 2. If SHOW_NEW_MESSAGES_TO_TEAM is enabled (default is true):
        // Team members receive notifications for unassigned or shared non-private conversations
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
        return 'message.received';
    }

    public function broadcastWith(): array
    {
        $conversation = $this->message->conversation;
        $contact = $conversation?->contact;
        $connectedPhone = $conversation?->connected_phone;

        return [
            'id'                  => $this->message->id,
            'conversation_id'     => $this->message->conversation_id,
            'body'                => $this->message->body,
            'type'                => $this->message->type,
            'status'              => $this->message->status,
            'media_id'            => $this->message->media_id ?? null,
            'sender_id'           => $this->message->sender_id,
            'is_internal'         => $this->message->is_internal,
            'created_at'          => $this->message->created_at->toISOString(),
            'sender'              => $this->message->sender,
            'group_sender_phone'  => $this->message->group_sender_phone ?? null,
            'group_sender_name'   => $this->message->group_sender_name  ?? null,
            'is_group'            => (bool) ($conversation?->is_group ?? false),
            'group_name'          => $conversation?->group_name ?? null,
            'contact_name'        => \App\Models\Contact::formatPhone($contact->name ?? null) ?? \App\Models\Contact::formatPhone($contact->phone ?? null),
            'filename'            => $this->message->meta_json['filename'] ?? null,
            'unread_count'        => $conversation?->unread_count ?? 0,
            'connected_phone'     => $connectedPhone,
        ];
    }
}
