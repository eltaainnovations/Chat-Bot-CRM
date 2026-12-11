<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\TemplateNotification;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    /**
     * Create a notification record and broadcast it.
     */
    protected function createNotificationForUser(int $userId, string $type, string $title, string $message, ?int $conversationId = null): TemplateNotification
    {
        $notification = TemplateNotification::create([
            'user_id'         => $userId,
            'type'            => $type,
            'title'           => $title,
            'message'         => $message,
            'conversation_id' => $conversationId,
            'is_read'         => false,
        ]);
		 Log::channel('webhook')->info('NOTIFICATION CREATED', [
        'app_url'         => config('app.url'),
        'app_env_label'   => env('APP_NAME'),
        'notification_id' => $notification->id,
        'user_id'         => $userId,
        'conversation_id' => $conversationId,
        'title'           => $title,
    ]);
        try {
            event(new \App\Events\NotificationCreated($notification));
        } catch (\Exception $e) {
            Log::error('Failed to broadcast notification', [
                'error' => $e->getMessage(),
                'notification_id' => $notification->id
            ]);
        }

        return $notification;
    }

    /**
     * Determine if a conversation belongs to an actively connected WhatsApp phone.
     */
    protected function isConversationPhoneConnected(Conversation $conversation): bool
    {
        $connectedPhones = \App\Models\WhatsAppDevice::where('status', 'connected')
            ->whereNotNull('phone_number')
            ->pluck('phone_number')
            ->filter()
            ->values()
            ->all();

        $primaryPhone = \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE');
        if ($primaryPhone && !in_array($primaryPhone, $connectedPhones)) {
            $connectedPhones[] = $primaryPhone;
        }

        if (empty($connectedPhones)) {
            return false;
        }

        if (!empty($conversation->connected_phone)) {
            $convPhoneDigits = preg_replace('/\D+/', '', (string) $conversation->connected_phone);
            $connectedDigits = array_map(fn($p) => preg_replace('/\D+/', '', (string) $p), $connectedPhones);
            return in_array($convPhoneDigits, $connectedDigits);
        }

        return count($connectedPhones) === 1;
    }

    /**
     * Notify about a new inbound client message.
     */
    public function notifyNewClientMessage(Message $message): void
    {
        $conversation = Conversation::with(['assignedUsers', 'contact'])->find($message->conversation_id);
        if (!$conversation || ! $this->isConversationPhoneConnected($conversation)) {
            return;
        }

        $snippet = Str::limit($message->body, 60);

        if ($conversation->is_group) {
            // ── Group message notification ──────────────────────────────
            $groupName  = $conversation->group_name
                       ?: preg_replace('/@.*$/', '', $conversation->group_jid ?? '')
                       ?: 'Group';
            $senderName = $message->group_sender_name
                       ?: $message->group_sender_phone
                       ?: 'Someone';

            $title    = "New Message in {$groupName}";
            $bodyText = $snippet
                ? "{$senderName}: {$snippet}"
                : "{$senderName} sent a media attachment ({$message->type})";
        } else {
            // ── Individual message notification ─────────────────────────
            $contactName = \App\Models\Contact::formatPhone($conversation->contact->name ?? null)
                        ?? \App\Models\Contact::formatPhone($conversation->contact->phone ?? null)
                        ?? 'Unknown';

            $title    = "New Message from {$contactName}";
            $bodyText = $snippet ?: "Sent a media attachment ({$message->type})";
        }

        $showNewToTeam = \App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false';

        // 1. Notify Super Admins (always receive notifications)
        $superAdmins = User::whereHas('roles', fn($q) => $q->where('name', 'Super Admin'))->get();
        foreach ($superAdmins as $sAdmin) {
            $this->createNotificationForUser($sAdmin->id, 'MESSAGE', $title, $bodyText, $conversation->id);
        }

        // 2. Notify assigned team members
        $assignedMemberIds = $conversation->assignedUsers
            ->filter(fn($u) => ! $u->hasRole('Super Admin'))
            ->pluck('id');

        // Also include claimed_by if it belongs to a non-superadmin team member
        if ($conversation->claimed_by) {
            $claimedUser = User::find($conversation->claimed_by);
            if ($claimedUser && ! $claimedUser->hasRole('Super Admin')) {
                $assignedMemberIds = $assignedMemberIds->push($claimedUser->id);
            }
        }

        // Include active ticket assignees
        $ticketAssignees = $conversation->tickets()
            ->whereIn('status', ['open', 'in_progress', 'pending'])
            ->whereNotNull('assigned_to')
            ->pluck('assigned_to');
        foreach ($ticketAssignees as $tUid) {
            $tUser = User::find($tUid);
            if ($tUser && ! $tUser->hasRole('Super Admin')) {
                $assignedMemberIds = $assignedMemberIds->push($tUid);
            }
        }

        // 3. If SHOW_NEW_MESSAGES_TO_TEAM is enabled:
        // Team members receive notifications for unassigned or shared non-private conversations
        $isPrivateClaimed = ($conversation->visibility_mode === Conversation::VISIBILITY_PRIVATE) && !empty($conversation->claimed_by);
        if ($showNewToTeam && ! $isPrivateClaimed) {
            $otherUsers = User::whereDoesntHave('roles', fn($q) => $q->where('name', 'Super Admin'))->pluck('id');
            foreach ($otherUsers as $ouId) {
                $assignedMemberIds = $assignedMemberIds->push($ouId);
            }
        }

        $superAdminIds = $superAdmins->pluck('id');
        foreach ($assignedMemberIds->unique() as $memberId) {
            if ($superAdminIds->contains($memberId)) {
                continue;
            }
            $this->createNotificationForUser($memberId, 'MESSAGE', $title, $bodyText, $conversation->id);
        }
    }

    /**
     * Notify about a new internal note left by a user.
     */
    public function notifyNewInternalNote(Message $message): void
    {
        $conversation = Conversation::with(['assignedUsers', 'contact'])->find($message->conversation_id);
        if (!$conversation || ! $this->isConversationPhoneConnected($conversation)) {
            return;
        }
        if ($conversation->is_group) {
            $contactName = $conversation->group_name
                ?: preg_replace('/@.*$/', '', $conversation->group_jid ?? '')
                ?: 'Group';
        } else {
            $contactName = \App\Models\Contact::formatPhone($conversation->contact->name ?? null)
                        ?? \App\Models\Contact::formatPhone($conversation->contact->phone ?? null)
                        ?? 'Unknown';
        }
        
        $author = $message->sender;
        $authorName = $author ? $author->name : 'Someone';
        $authorId = $message->sender_id;

        $title = "Internal Note on {$contactName}";
        $snippet = Str::limit($message->body, 60);
        $bodyText = "{$authorName}: {$snippet}";

        // 1. Notify all Super Admins (excluding the note author)
        $superAdmins = User::role('Super Admin')->get();
        foreach ($superAdmins as $admin) {
            if ($admin->id === $authorId) {
                continue;
            }
            $this->createNotificationForUser($admin->id, 'NOTE', $title, $bodyText, $conversation->id);
        }

        // 2. Notify only Team Members explicitly assigned to this conversation (excluding the note author).
        //    Unassigned conversations are admin-only — no team member notifications for those.
        $assignedMemberIds = $conversation->assignedUsers
            ->filter(fn($u) => ! $u->hasRole('Super Admin'))
            ->pluck('id');

        if ($conversation->claimed_by) {
            $claimedUser = User::find($conversation->claimed_by);
            if ($claimedUser && ! $claimedUser->hasRole('Super Admin')) {
                $assignedMemberIds = $assignedMemberIds->push($claimedUser->id)->unique();
            }
        }

        $superAdminIds = $superAdmins->pluck('id');
        foreach ($assignedMemberIds as $memberId) {
            if ($memberId === $authorId) {
                continue;
            }
            if ($superAdminIds->contains($memberId)) {
                continue; // already notified above
            }
            $this->createNotificationForUser($memberId, 'NOTE', $title, $bodyText, $conversation->id);
        }
    }

    /**
     * Notify about conversation assignment changes.
     */
    public function notifyChatAssigned(Conversation $conversation, int $assigneeId, int $byUserId): void
    {
        // Reload fresh conversation parameters
        $conversation = Conversation::with(['assignedUsers', 'contact'])->find($conversation->id);
        if (!$conversation || ! $this->isConversationPhoneConnected($conversation)) {
            return;
        }
        if ($conversation->is_group) {
            $contactName = $conversation->group_name
                ?: preg_replace('/@.*$/', '', $conversation->group_jid ?? '')
                ?: 'Group';
        } else {
            $contactName = \App\Models\Contact::formatPhone($conversation->contact->name ?? null)
                        ?? \App\Models\Contact::formatPhone($conversation->contact->phone ?? null)
                        ?? 'Unknown';
        }
        
        $assignee = User::find($assigneeId);
        $byUser = User::find($byUserId);
        if (!$assignee || !$byUser) {
            return;
        }

        $assigneeName = $assignee->name;
        $byName = $byUser->name;

        // 1. Handle self-claim scenario
        if ($assigneeId === $byUserId) {
            $superAdmins = User::role('Super Admin')->get();
            foreach ($superAdmins as $admin) {
                if ($admin->id === $byUserId) {
                    continue;
                }
                $title = "Chat Claimed";
                $message = "{$byName} claimed Customer {$contactName}.";
                $this->createNotificationForUser($admin->id, 'ASSIGNMENT', $title, $message, $conversation->id);
            }
            return;
        }

        // 2. Handle admin assigning a user
        // Notify the assigned user (if they are a Team Member)
        if (!$assignee->hasRole('Super Admin')) {
            $title = "Chat Assigned to You";
            $message = "Customer {$contactName} chat has been assigned to you by {$byName}.";
            $this->createNotificationForUser($assigneeId, 'ASSIGNMENT', $title, $message, $conversation->id);
        }

        // Notify other Super Admins
        $superAdmins = User::role('Super Admin')->get();
        foreach ($superAdmins as $admin) {
            if ($admin->id === $byUserId) {
                continue;
            }
            $title = "Chat Assigned";
            $message = "{$byName} assigned {$assigneeName} to Customer {$contactName}.";
            $this->createNotificationForUser($admin->id, 'ASSIGNMENT', $title, $message, $conversation->id);
        }
    }

    /**
     * Notify about conversation unassignment changes.
     */
    public function notifyChatUnassigned(Conversation $conversation, int $unassignedId, int $byUserId): void
    {
        // Reload fresh conversation parameters
        $conversation = Conversation::with(['assignedUsers', 'contact'])->find($conversation->id);
        if (!$conversation || ! $this->isConversationPhoneConnected($conversation)) {
            return;
        }
        if ($conversation->is_group) {
            $contactName = $conversation->group_name
                ?: preg_replace('/@.*$/', '', $conversation->group_jid ?? '')
                ?: 'Group';
        } else {
            $contactName = \App\Models\Contact::formatPhone($conversation->contact->name ?? null)
                        ?? \App\Models\Contact::formatPhone($conversation->contact->phone ?? null)
                        ?? 'Unknown';
        }
        
        $unassignedUser = User::find($unassignedId);
        $byUser = User::find($byUserId);
        if (!$unassignedUser || !$byUser) {
            return;
        }

        $unassignedName = $unassignedUser->name;
        $byName = $byUser->name;

        // 1. Notify all Super Admins (except the actor)
        $superAdmins = User::role('Super Admin')->get();
        $superAdminIds = $superAdmins->pluck('id');
        foreach ($superAdmins as $admin) {
            if ($admin->id === $byUserId) {
                continue;
            }
            $title = "Chat Unassigned";
            if ($unassignedId === $byUserId) {
                $message = "{$byName} unclaimed Customer {$contactName}.";
            } else {
                $message = "{$byName} removed {$unassignedName} from Customer {$contactName}.";
            }
            $this->createNotificationForUser($admin->id, 'ASSIGNMENT', $title, $message, $conversation->id);
        }

        // 2. Notify the team member who was removed (if they are not an admin and not the actor)
        if (
            $unassignedId !== $byUserId
            && ! $unassignedUser->hasRole('Super Admin')
            && ! $superAdminIds->contains($unassignedId)
        ) {
            $title = "Chat Unassigned";
            $message = "{$byName} removed you from Customer {$contactName}.";
            $this->createNotificationForUser($unassignedId, 'ASSIGNMENT', $title, $message, $conversation->id);
        }
    }

    /**
     * Notify about conversation closing.
     */
    public function notifyChatClosed(Conversation $conversation, int $byUserId): void
    {
        // Reload fresh conversation parameters
        $conversation = Conversation::with(['assignedUsers', 'contact'])->find($conversation->id);
        if (!$conversation || ! $this->isConversationPhoneConnected($conversation)) {
            return;
        }
        if ($conversation->is_group) {
            $contactName = $conversation->group_name
                ?: preg_replace('/@.*$/', '', $conversation->group_jid ?? '')
                ?: 'Group';
        } else {
            $contactName = \App\Models\Contact::formatPhone($conversation->contact->name ?? null)
                        ?? \App\Models\Contact::formatPhone($conversation->contact->phone ?? null)
                        ?? 'Unknown';
        }
        
        $byUser = User::find($byUserId);
        if (!$byUser) {
            return;
        }
        $byName = $byUser->name;

        // 1. Notify all Super Admins (except the person who closed it)
        $superAdmins = User::role('Super Admin')->get();
        $superAdminIds = $superAdmins->pluck('id');
        foreach ($superAdmins as $admin) {
            if ($admin->id === $byUserId) {
                continue;
            }
            $title = "Chat Closed";
            $message = "{$byName} closed Customer {$contactName} chat.";
            $this->createNotificationForUser($admin->id, 'CLOSE', $title, $message, $conversation->id);
        }

        // 2. Notify assigned team members (excluding the person who closed it and admins)
        $assignedMemberIds = $conversation->assignedUsers
            ->filter(fn($u) => ! $u->hasRole('Super Admin'))
            ->pluck('id');

        if ($conversation->claimed_by) {
            $claimedUser = User::find($conversation->claimed_by);
            if ($claimedUser && ! $claimedUser->hasRole('Super Admin')) {
                $assignedMemberIds = $assignedMemberIds->push($claimedUser->id)->unique();
            }
        }

        foreach ($assignedMemberIds as $memberId) {
            if ($memberId === $byUserId) {
                continue; // don't notify the person who performed the action
            }
            if ($superAdminIds->contains($memberId)) {
                continue; // already notified above
            }
            $title = "Chat Closed";
            $message = "{$byName} closed Customer {$contactName} chat.";
            $this->createNotificationForUser($memberId, 'CLOSE', $title, $message, $conversation->id);
        }
    }

    /**
     * Notify about an edited message.
     */
    public function notifyMessageEdited(Message $message, int $editorUserId): void
    {
        $conversation = Conversation::with(['assignedUsers', 'contact'])->find($message->conversation_id);
        if (!$conversation || ! $this->isConversationPhoneConnected($conversation)) {
            return;
        }

        $editor = User::find($editorUserId);
        $editorName = $editor ? $editor->name : 'Someone';
        $snippet = Str::limit($message->body, 60);

        if ($conversation->is_group) {
            $groupName  = $conversation->group_name
                       ?: preg_replace('/@.*$/', '', $conversation->group_jid ?? '')
                       ?: 'Group';
            $title    = "Message Edited in {$groupName}";
            $bodyText = "{$editorName} edited a message: \"{$snippet}\"";
        } else {
            $contactName = \App\Models\Contact::formatPhone($conversation->contact->name ?? null)
                        ?? \App\Models\Contact::formatPhone($conversation->contact->phone ?? null)
                        ?? 'Contact';
            $title    = "Message Edited ({$contactName})";
            $bodyText = "{$editorName} edited: \"{$snippet}\"";
        }

        // 1. Notify Admins (Super Admin & Admin), except editor
        $admins = User::whereHas('roles', fn($q) => $q->whereIn('name', ['Super Admin', 'Admin']))
            ->where('id', '!=', $editorUserId)
            ->get();
        foreach ($admins as $admin) {
            $this->createNotificationForUser($admin->id, 'MESSAGE', $title, $bodyText, $conversation->id);
        }

        // 2. Notify assigned team members (except editor and admins)
        $adminIds = $admins->pluck('id')->push($editorUserId);

        $assignedMemberIds = $conversation->assignedUsers
            ->pluck('id')
            ->filter(fn($id) => !$adminIds->contains($id));

        if ($conversation->claimed_by && !$adminIds->contains($conversation->claimed_by)) {
            $assignedMemberIds->push($conversation->claimed_by);
        }

        // Include active ticket assignees
        $ticketAssignees = $conversation->tickets()
            ->whereIn('status', ['open', 'in_progress', 'pending'])
            ->whereNotNull('assigned_to')
            ->pluck('assigned_to')
            ->filter(fn($id) => !$adminIds->contains($id));

        foreach ($ticketAssignees as $tUid) {
            $assignedMemberIds->push($tUid);
        }

        foreach ($assignedMemberIds->unique() as $memberId) {
            $this->createNotificationForUser($memberId, 'MESSAGE', $title, $bodyText, $conversation->id);
        }
    }
}