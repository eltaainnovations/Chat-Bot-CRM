<?php

namespace App\Jobs;

use App\Models\Conversation;
use App\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * SendAssignmentNotificationJob
 *
 * notifyChatAssigned()/notifyChatUnassigned() loop over every Super Admin,
 * writing a notification row + dispatching a broadcast event per admin.
 * Doing that synchronously inside claimConversation()/unclaimConversation()/
 * assignConversation()/removeAssignedUser() made those Livewire actions feel
 * slow, since the request had to wait for every insert + broadcast dispatch
 * before the UI could update.
 *
 * Dispatched (queued) instead, so the assign/unassign action returns to the
 * UI immediately and the notifications are sent moments later in the
 * background.
 */
class SendAssignmentNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 60;

    public function __construct(
        private readonly string $action,       // 'assigned' | 'unassigned'
        private readonly int    $conversationId,
        private readonly int    $targetUserId,  // assignee (assigned) or removed user (unassigned)
        private readonly int    $byUserId
    ) {}

    public function handle(NotificationService $notifications): void
    {
        $conversation = Conversation::find($this->conversationId);
        if (! $conversation) {
            return;
        }

        try {
            if ($this->action === 'assigned') {
                $notifications->notifyChatAssigned($conversation, $this->targetUserId, $this->byUserId);
            } else {
                $notifications->notifyChatUnassigned($conversation, $this->targetUserId, $this->byUserId);
            }
        } catch (\Throwable $e) {
            Log::error('SendAssignmentNotificationJob failed', [
                'action'          => $this->action,
                'conversation_id' => $this->conversationId,
                'error'           => $e->getMessage(),
            ]);
        }
    }
}