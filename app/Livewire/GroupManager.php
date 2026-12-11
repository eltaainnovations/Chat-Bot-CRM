<?php

namespace App\Livewire;

use App\Models\Conversation;
use App\Models\User;
use App\Services\WhatsAppService;
use Livewire\Component;
use Illuminate\Support\Facades\Log;

class GroupManager extends Component
{
    /* ── State ──────────────────────────────────────────────────────── */
    public array   $groups           = [];
    public ?array  $activeGroup      = null;
    public ?string $activeGroupId    = null;
    public ?array  $groupInfo        = null;
    public string  $inviteLink       = '';
    public bool    $loadingGroups    = false;

    // Create group form
    public string $newGroupName         = '';
    public string $newGroupParticipants = '';
    public bool   $showCreateModal      = false;

    // Join group
    public string $joinLink     = '';
    public bool   $showJoinModal = false;

    // Participant management
    public string $participantPhone  = '';
    public string $participantAction = 'add';

    // Group settings form
    public string $editGroupName  = '';
    public string $editGroupTopic = '';
    public bool   $groupLocked    = false;
    public bool   $groupAnnounce  = false;

    // DB conversation for this group (for assignment)
    public ?int $activeConversationId = null;

    // Feedback
    public ?string $successMsg = null;
    public ?string $errorMsg   = null;

    /* ── Lifecycle ──────────────────────────────────────────────────── */
    public function mount(): void
    {
        $this->loadGroups();
    }

    /* ── Group list ─────────────────────────────────────────────────── */
    public function loadGroups(WhatsAppService $waService = null): void
    {
        $waService = $waService ?? app(WhatsAppService::class);
        $this->loadingGroups = true;
        $this->clearMsg();
        try {
            $result = $waService->listGroups();
            $this->groups = $result['results'] ?? $result['data'] ?? $result['groups'] ?? [];
        } catch (\Exception $e) {
            $this->errorMsg = 'Could not load groups: ' . $e->getMessage();
            Log::error('GroupManager listGroups', ['error' => $e->getMessage()]);
        }
        $this->loadingGroups = false;
    }

    /* ── Select group ───────────────────────────────────────────────── */
    public function selectGroup(string $groupId, WhatsAppService $waService = null): void
    {
        $waService           = $waService ?? app(WhatsAppService::class);
        $this->activeGroupId = $groupId;
        $this->clearMsg();
        try {
            $info              = $waService->getGroupInfo($groupId);
            $this->groupInfo   = $info['results'] ?? $info['data'] ?? $info;
            $this->activeGroup = $this->groupInfo;

            $this->editGroupName  = $this->groupInfo['name']   ?? '';
            $this->editGroupTopic = $this->groupInfo['topic']  ?? '';
            $this->groupLocked    = $this->groupInfo['locked'] ?? false;
            $this->groupAnnounce  = $this->groupInfo['announce'] ?? false;

            $linkResp         = $waService->getGroupInviteLink($groupId);
            $this->inviteLink = $linkResp['results']['link'] ?? $linkResp['link'] ?? '';
        } catch (\Exception $e) {
            $this->errorMsg = 'Could not load group info: ' . $e->getMessage();
        }

        // Load DB conversation record for assignment.
        // Try exact match first, then strip @g.us suffix for a loose match
        // (some API responses may omit the suffix).
        $jidBase = preg_replace('/@.*$/', '', $groupId);
        $conv = Conversation::where('group_jid', $groupId)->first()
            ?? Conversation::where('group_jid', 'like', $jidBase . '%')
                           ->where('is_group', true)
                           ->first();
        $this->activeConversationId = $conv?->id;
    }

    /* ── Create group ───────────────────────────────────────────────── */
    public function openCreateModal(): void { $this->showCreateModal = true; $this->clearMsg(); }
    public function closeCreateModal(): void { $this->showCreateModal = false; $this->newGroupName = ''; $this->newGroupParticipants = ''; }

    public function createGroup(WhatsAppService $waService = null): void
    {
        $this->validate([
            'newGroupName'         => 'required|string|min:1|max:100',
            'newGroupParticipants' => 'required|string',
        ]);
        $waService    = $waService ?? app(WhatsAppService::class);
        $participants = array_values(array_filter(array_map('trim', explode(',', $this->newGroupParticipants))));
        if (empty($participants)) {
            $this->addError('newGroupParticipants', 'Enter at least one phone number.');
            return;
        }
        try {
            $waService->createGroup($this->newGroupName, $participants);
            $this->successMsg = 'Group "' . $this->newGroupName . '" created!';
            $this->closeCreateModal();
            $this->loadGroups($waService);
        } catch (\Exception $e) {
            $this->errorMsg = 'Create failed: ' . $e->getMessage();
        }
    }

    /* ── Join group ─────────────────────────────────────────────────── */
    public function openJoinModal(): void { $this->showJoinModal = true; $this->clearMsg(); }
    public function closeJoinModal(): void { $this->showJoinModal = false; $this->joinLink = ''; }

    public function joinGroup(WhatsAppService $waService = null): void
    {
        $this->validate(['joinLink' => 'required|url']);
        $waService = $waService ?? app(WhatsAppService::class);
        try {
            $waService->joinGroupWithLink($this->joinLink);
            $this->successMsg = 'Joined group!';
            $this->closeJoinModal();
            $this->loadGroups($waService);
        } catch (\Exception $e) {
            $this->errorMsg = 'Join failed: ' . $e->getMessage();
        }
    }

    /* ── Participant management ──────────────────────────────────────── */
    public function manageParticipant(WhatsAppService $waService = null): void
    {
        $this->validate([
            'participantPhone'  => 'required|string|min:7|max:20',
            'participantAction' => 'required|in:add,remove,promote,demote',
        ]);
        if (!$this->activeGroupId) return;
        $waService = $waService ?? app(WhatsAppService::class);
        try {
            $waService->manageGroupParticipants($this->activeGroupId, $this->participantAction, [$this->participantPhone]);
            $this->successMsg   = ucfirst($this->participantAction) . 'd ' . $this->participantPhone;
            $this->participantPhone = '';
            $this->selectGroup($this->activeGroupId, $waService);
        } catch (\Exception $e) {
            $this->errorMsg = 'Participant action failed: ' . $e->getMessage();
        }
    }

    /* ── Group settings save ────────────────────────────────────────── */
    public function saveGroupSettings(WhatsAppService $waService = null): void
    {
        if (!$this->activeGroupId) return;
        $waService = $waService ?? app(WhatsAppService::class);
        $this->clearMsg();
        try {
            if ($this->editGroupName !== ($this->activeGroup['name'] ?? '')) {
                $waService->setGroupName($this->activeGroupId, $this->editGroupName);
            }
            if ($this->editGroupTopic !== ($this->activeGroup['topic'] ?? '')) {
                $waService->setGroupTopic($this->activeGroupId, $this->editGroupTopic);
            }
            $waService->setGroupLocked($this->activeGroupId, $this->groupLocked);
            $waService->setGroupAnnouncement($this->activeGroupId, $this->groupAnnounce);
            $this->successMsg = 'Group settings saved.';
            $this->selectGroup($this->activeGroupId, $waService);
        } catch (\Exception $e) {
            $this->errorMsg = 'Save failed: ' . $e->getMessage();
        }
    }

    /* ── Assignment (Super Admin only) ──────────────────────────────── */

    public function assignUser(int $userId): void
    {
        if (! auth()->user()?->hasRole('Super Admin')) return;
        if (! $userId) return;

        // If no conversation record exists yet, create a placeholder so we can
        // store assignment. It will be hydrated with real messages when the
        // webhook receives a message for this group.
        if (! $this->activeConversationId && $this->activeGroupId) {
            $groupName = $this->activeGroup['name'] ?? $this->activeGroupId;
            $system = \App\Models\Contact::firstOrCreate(
                ['phone' => 'system'],
                ['name'  => 'System']
            );
            $conv = Conversation::findOrCreateGroup(
                groupJid: $this->activeGroupId,
                connectedPhone: \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE'),
                groupName: $groupName,
                fallbackContactId: $system->id,
                reopenIfClosed: false
            );
            $this->activeConversationId = $conv->id;
        }

        if (! $this->activeConversationId) return;

        $conversation = Conversation::findOrFail($this->activeConversationId);
        $conversation->assignedUsers()->syncWithoutDetaching([$userId]);

        // Keep private so only assigned users + Super Admin see it
        if ($conversation->visibility_mode !== Conversation::VISIBILITY_PRIVATE) {
            $conversation->update(['visibility_mode' => Conversation::VISIBILITY_PRIVATE]);
        }

        $this->clearMsg();
        $this->successMsg = 'Team member assigned to this group.';
    }

    public function removeAssignedUser(int $userId): void
    {
        if (! auth()->user()?->hasRole('Super Admin')) return;
        if (! $this->activeConversationId) return;

        $conversation = Conversation::findOrFail($this->activeConversationId);
        $conversation->assignedUsers()->detach($userId);

        $this->clearMsg();
        $this->successMsg = 'Team member removed from this group.';
    }

    /* ── Helpers ────────────────────────────────────────────────────── */
    private function clearMsg(): void { $this->successMsg = null; $this->errorMsg = null; }

    public function render()
    {
        $isSuperAdmin = auth()->user()?->hasRole('Super Admin');

        $agents = $isSuperAdmin
            ? User::orderBy('name')->get(['id', 'name'])
            : collect();

        $assignedUsers = collect();
        if ($this->activeConversationId) {
            $conv = Conversation::with('assignedUsers:id,name')->find($this->activeConversationId);
            $assignedUsers = $conv?->assignedUsers ?? collect();
        }

        return view('livewire.group-manager', compact('isSuperAdmin', 'agents', 'assignedUsers'))
            ->layout('layouts.whatsapp');
    }
}
