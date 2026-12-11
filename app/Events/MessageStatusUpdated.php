<?php

// app/Events/MessageStatusUpdated.php

namespace App\Events;

use App\Models\Message;
use App\Models\User;
use App\Support\BroadcastChannel;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageStatusUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Message $message
    ) {}

    public function broadcastOn(): array
    {
        $channels = [
            new PresenceChannel(BroadcastChannel::name('chat.' . $this->message->conversation_id)),
        ];

        $conversation = $this->message->conversation;

        // Everyone with access: assigned users + claimant + all admins/super admins
        $userIds = collect();
        if ($conversation) {
            $userIds = $userIds
                ->merge($conversation->assignedUsers()->pluck('users.id'))
                ->push($conversation->claimed_by);
        }
        $userIds = $userIds
            ->merge(User::role(['Super Admin'])->pluck('id'))
            ->filter()
            ->unique();

        foreach ($userIds as $uid) {
            $channels[] = new PrivateChannel(BroadcastChannel::name('user.' . $uid . '.inbox'));
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        // Keep 'message.status' — matches the JS .listen('.message.status') in joinChannel()
        return 'message.status';
    }

    public function broadcastWith(): array
    {
        $meta = $this->message->meta_json ?? [];
        $reactions = $meta['reactions'] ?? [];

        $payload = [
            'id'           => $this->message->id,
            'whatsapp_id'  => $this->message->whatsapp_id,
            'status'       => $this->message->status,
            'delivered_at' => $this->message->delivered_at?->toIso8601String(),
            'read_at'      => $this->message->read_at?->toIso8601String(),
            'status_label' => $this->message->getStatusLabelAttribute(),
            'status_icon'  => $this->message->getStatusIconAttribute(),
            'conversation_id' => $this->message->conversation_id,
        ];

        if (!empty($reactions)) {
            $lastKey = array_key_last($reactions);
            $emoji = $reactions[$lastKey];

            $fromName = match (true) {
                $lastKey === 'business_self' => auth()->user()?->name ?? 'You',
                str_starts_with($lastKey, 'user_') =>
                User::find((int) str_replace('user_', '', $lastKey))?->name ?? 'Someone',
                default => $this->resolveReactorName($lastKey),
            };

            $payload['reactions'] = $reactions;
            $payload['reaction_emoji'] = $emoji;
            $payload['reaction_from_name'] = $fromName;
        }

        return $payload;
    }

    /**
     * Resolve a raw phone-digit reactor key (e.g. "918128505330") into a
     * human-readable name. Tries, in order:
     *   1. A synced Contact record matching the phone.
     *   2. The conversation's own contact name (covers 1-on-1 chats where
     *      the contact record might be linked but the phone format differs
     *      slightly, e.g. leading zero / country code quirks).
     *   3. Falls back to the raw phone digits if nothing matches.
     */
    private function resolveReactorName(string $phoneDigits): string
    {
        $contact = \App\Models\Contact::where('phone', $phoneDigits)->first();
        if ($contact && $contact->name && $contact->name !== $contact->phone) {
            return $contact->name;
        }

        $conversation = $this->message->conversation;
        if ($conversation && !$conversation->is_group) {
            $convContact = $conversation->contact;
            if ($convContact && $convContact->name && $convContact->name !== $convContact->phone) {
                return $convContact->name;
            }
        }

        return $phoneDigits;
    }
}
