<?php

namespace App\Services;

use App\Events\MessageSent;
use App\Events\MessageStatusUpdated;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ScheduledMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ScheduledMessageService
{
    public function __construct(
        protected WhatsAppService $waService
    ) {}

    /**
     * Send a single scheduled message.
     */
    public function send(ScheduledMessage $scheduledMessage): bool
    {
        if ($scheduledMessage->status !== 'pending') {
            return false;
        }

        $conversation = $scheduledMessage->conversation;
        if (!$conversation) {
            $scheduledMessage->update([
                'status'        => 'failed',
                'error_message' => 'Associated conversation does not exist.',
            ]);
            return false;
        }

        $recipient = $conversation->is_group
            ? ($conversation->group_jid ?: $conversation->contact?->phone)
            : $conversation->contact?->phone;

        if (!$recipient) {
            $scheduledMessage->update([
                'status'        => 'failed',
                'error_message' => 'Recipient phone or group JID not found.',
            ]);
            return false;
        }

        // Create the message row in the chat history
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id'       => $scheduledMessage->user_id,
            'body'            => $scheduledMessage->message_body,
            'type'            => 'text',
            'is_internal'     => false,
            'status'          => 'sending',
        ]);

        $conversation->touch();

        try {
            event(new MessageSent($message->load('sender')));
        } catch (\Exception $e) {
            Log::error('ScheduledMessage broadcast MessageSent failed: ' . $e->getMessage());
        }

        // Clear user inbox caches
        if ($scheduledMessage->user_id) {
            Cache::forget('msgs_' . $scheduledMessage->user_id . '_conv_' . $conversation->id);
        }

        try {
            $response = $this->waService->sendMessage($recipient, $scheduledMessage->message_body);
            $waId = $response['messages'][0]['id'] ?? null;

            if ($waId) {
                $message->update([
                    'whatsapp_id' => $waId,
                    'status'      => 'sent',
                ]);
            } else {
                $message->update(['status' => 'sent']);
            }

            $scheduledMessage->update([
                'status'  => 'sent',
                'sent_at' => now(),
            ]);

            Cache::forget('conv_meta_' . $conversation->id . '_admin');
            Cache::forget('conv_meta_' . $conversation->id . '_agent');

            try {
                event(new MessageStatusUpdated($message->fresh()));
            } catch (\Exception $e) {
                Log::error('ScheduledMessage broadcast MessageStatusUpdated failed: ' . $e->getMessage());
            }

            Log::info("Scheduled message #{$scheduledMessage->id} sent successfully to {$recipient}");
            return true;
        } catch (\Exception $e) {
            Log::error("Failed to send scheduled message #{$scheduledMessage->id}: " . $e->getMessage());

            $message->update(['status' => 'failed']);
            $scheduledMessage->update([
                'status'        => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Send all due pending scheduled messages.
     */
    public function sendDueMessages(): int
    {
        $due = ScheduledMessage::due()->with('conversation')->get();
        $sentCount = 0;

        foreach ($due as $item) {
            if ($this->send($item)) {
                $sentCount++;
            }
        }

        return $sentCount;
    }
}
