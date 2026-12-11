<div class="flex flex-col sm:flex-row h-screen bg-gray-50 dark:bg-gray-900 overflow-hidden" x-data="{ sidebarOpen: true }">

    {{-- ── SIDEBAR: Group List ─────────────────────────────────────────── --}}
    <div class="w-full sm:w-72 md:w-80 flex-shrink-0 border-b sm:border-b-0 sm:border-r border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 flex flex-col" style="max-height: 220px; sm:max-height: none;">

        {{-- Header --}}
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-200 dark:border-gray-700">
            <h1 class="text-lg font-bold text-gray-800 dark:text-white">WhatsApp Groups</h1>
            <div class="flex items-center gap-2">
                <button wire:click="loadGroups"
                        class="p-2 rounded-full hover:bg-gray-100 dark:hover:bg-gray-700 transition"
                        title="Refresh">
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                </button>
                <button wire:click="openJoinModal"
                        class="p-2 rounded-full hover:bg-gray-100 dark:hover:bg-gray-700 transition"
                        title="Join group by link">
                    <svg class="w-4 h-4 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
                    </svg>
                </button>
                <button wire:click="openCreateModal"
                        class="px-3 py-1.5 text-xs bg-green-500 hover:bg-green-600 text-white rounded-lg transition font-medium">
                    + New
                </button>
            </div>
        </div>

        {{-- Alerts --}}
        @if($successMsg)
            <div class="mx-3 mt-2 px-3 py-2 bg-green-100 text-green-800 rounded text-xs">{{ $successMsg }}</div>
        @endif
        @if($errorMsg)
            <div class="mx-3 mt-2 px-3 py-2 bg-red-100 text-red-800 rounded text-xs">{{ $errorMsg }}</div>
        @endif

        {{-- Group list --}}
        <div class="flex-1 overflow-y-auto">
            @if($loadingGroups)
                <div class="flex items-center justify-center h-32 text-gray-400 text-sm">Loading…</div>
            @elseif(empty($groups))
                <div class="flex flex-col items-center justify-center h-40 text-gray-400 text-sm gap-2">
                    <svg class="w-10 h-10 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                              d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0"/>
                    </svg>
                    <p>No groups found</p>
                    <button wire:click="loadGroups" class="text-blue-500 text-xs underline">Refresh</button>
                </div>
            @else
                @foreach($groups as $group)
                    @php $gid = $group['id'] ?? $group['jid'] ?? ''; @endphp
                    <button wire:click="selectGroup('{{ $gid }}')"
                            class="w-full flex items-center gap-3 px-4 py-3 hover:bg-gray-50 dark:hover:bg-gray-700 transition border-b border-gray-100 dark:border-gray-700 text-left
                                   {{ $activeGroupId === $gid ? 'bg-green-50 dark:bg-green-900/20' : '' }}">
                        <div class="w-10 h-10 rounded-full bg-green-500 flex items-center justify-center text-white font-bold text-sm flex-shrink-0">
                            {{ strtoupper(substr($group['name'] ?? 'G', 0, 1)) }}
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="font-medium text-gray-800 dark:text-white text-sm truncate">{{ $group['name'] ?? 'Unknown Group' }}</p>
                            <p class="text-xs text-gray-500 truncate">
                                {{ count($group['participants'] ?? []) }} members
                                @if(!empty($group['announce'])) · <span class="text-orange-500">Announcement</span> @endif
                            </p>
                        </div>
                    </button>
                @endforeach
            @endif
        </div>
    </div>

    {{-- ── MAIN PANEL: Group Details ────────────────────────────────────── --}}
    <div class="flex-1 flex flex-col overflow-hidden">
        @if(!$activeGroup)
            <div class="flex-1 flex flex-col items-center justify-center text-gray-400">
                <svg class="w-16 h-16 text-gray-300 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1"
                          d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0"/>
                </svg>
                <p class="text-lg font-medium">Select a group to manage</p>
                <p class="text-sm mt-1">Or create a new group with the + New button</p>
            </div>
        @else
            {{-- Group header --}}
            <div class="flex items-center gap-4 px-6 py-4 bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700">
                <div class="w-12 h-12 rounded-full bg-green-500 flex items-center justify-center text-white font-bold text-lg">
                    {{ strtoupper(substr($activeGroup['name'] ?? 'G', 0, 1)) }}
                </div>
                <div class="flex-1">
                    <h2 class="text-lg font-bold text-gray-800 dark:text-white">{{ $activeGroup['name'] ?? 'Group' }}</h2>
                    <p class="text-sm text-gray-500">{{ $activeGroupId }}</p>
                </div>
                @if($inviteLink)
                    <div class="flex items-center gap-2">
                        <span class="text-xs text-gray-500 truncate max-w-xs">{{ $inviteLink }}</span>
                        <button onclick="navigator.clipboard.writeText('{{ $inviteLink }}')"
                                class="px-2 py-1 text-xs bg-gray-100 hover:bg-gray-200 rounded transition" title="Copy invite link">
                            Copy
                        </button>
                    </div>
                @endif
            </div>

            {{-- Body: cards + right sidebar --}}
            <div class="flex-1 flex overflow-hidden">

            {{-- Left: scrollable cards --}}
            <div class="flex-1 overflow-y-auto p-6 grid grid-cols-1 lg:grid-cols-2 gap-6 content-start">

                {{-- Settings Card --}}
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-5 space-y-4">
                    <h3 class="font-semibold text-gray-700 dark:text-white">Group Settings</h3>

                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Group Name</label>
                        <input wire:model="editGroupName" type="text"
                               class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-800 dark:text-white focus:ring-2 focus:ring-green-500 outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Topic / Description</label>
                        <textarea wire:model="editGroupTopic" rows="2"
                                  class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-800 dark:text-white focus:ring-2 focus:ring-green-500 outline-none resize-none"></textarea>
                    </div>

                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-700 dark:text-white">Locked</p>
                            <p class="text-xs text-gray-500">Only admins can edit group info</p>
                        </div>
                        <button wire:click="$toggle('groupLocked')"
                                class="relative inline-flex h-6 w-11 items-center rounded-full transition {{ $groupLocked ? 'bg-green-500' : 'bg-gray-300' }}">
                            <span class="inline-block h-4 w-4 transform rounded-full bg-white transition {{ $groupLocked ? 'translate-x-6' : 'translate-x-1' }}"></span>
                        </button>
                    </div>

                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-700 dark:text-white">Announcement Mode</p>
                            <p class="text-xs text-gray-500">Only admins can send messages</p>
                        </div>
                        <button wire:click="$toggle('groupAnnounce')"
                                class="relative inline-flex h-6 w-11 items-center rounded-full transition {{ $groupAnnounce ? 'bg-green-500' : 'bg-gray-300' }}">
                            <span class="inline-block h-4 w-4 transform rounded-full bg-white transition {{ $groupAnnounce ? 'translate-x-6' : 'translate-x-1' }}"></span>
                        </button>
                    </div>

                    <button wire:click="saveGroupSettings"
                            class="w-full py-2 bg-green-500 hover:bg-green-600 text-white text-sm font-medium rounded-lg transition">
                        Save Settings
                    </button>
                </div>

                {{-- Participant Management Card --}}
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-5 space-y-4">
                    <h3 class="font-semibold text-gray-700 dark:text-white">Participants
                        <span class="text-gray-400 font-normal text-sm ml-1">({{ count($activeGroup['participants'] ?? []) }})</span>
                    </h3>

                    {{-- Add/Remove form --}}
                    <div class="space-y-2">
                        <input wire:model="participantPhone" type="text" placeholder="Phone (e.g. 919876543210)"
                               class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-800 dark:text-white focus:ring-2 focus:ring-green-500 outline-none">
                        <select wire:model="participantAction"
                                class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-800 dark:text-white">
                            <option value="add">Add</option>
                            <option value="remove">Remove</option>
                            <option value="promote">Promote to Admin</option>
                            <option value="demote">Demote from Admin</option>
                        </select>
                        <button wire:click="manageParticipant"
                                class="w-full py-2 bg-blue-500 hover:bg-blue-600 text-white text-sm font-medium rounded-lg transition">
                            Apply
                        </button>
                        @error('participantPhone')<p class="text-red-500 text-xs">{{ $message }}</p>@enderror
                    </div>

                    {{-- Participant list --}}
                    <div class="space-y-1 max-h-64 overflow-y-auto">
                        @foreach($activeGroup['participants'] ?? [] as $p)
                            @php $pPhone = preg_replace('/@.*$/', '', $p['id'] ?? $p['phone'] ?? $p['jid'] ?? ''); @endphp
                            <div class="flex items-center gap-2 py-1.5 px-2 rounded hover:bg-gray-50 dark:hover:bg-gray-700">
                                <div class="w-7 h-7 rounded-full bg-gray-300 dark:bg-gray-600 flex items-center justify-center text-xs text-gray-600 dark:text-white font-medium">
                                    {{ strtoupper(substr($pPhone, 0, 2)) }}
                                </div>
                                <span class="text-sm text-gray-700 dark:text-white flex-1">{{ \App\Models\Contact::formatPhone($pPhone) }}</span>
                                @if(!empty($p['is_admin']))
                                    <span class="text-xs bg-yellow-100 text-yellow-800 px-1.5 py-0.5 rounded-full">Admin</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>

            </div>{{-- /left cards --}}

            {{-- Right sidebar: Assignment (Super Admin only) --}}
            @if($isSuperAdmin)
            <div class="w-72 flex-shrink-0 border-l border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 overflow-y-auto p-5 space-y-6">

                {{-- Assigned To --}}
                <div>
                    <h4 class="text-xs font-bold text-gray-400 uppercase tracking-widest mb-3 flex items-center gap-2">
                        <svg style="width:14px;height:14px;flex-shrink:0;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                        Assigned To
                    </h4>

                    {{-- Assigned chips --}}
                    <div class="flex flex-wrap gap-1.5 mb-3">
                        @forelse($assignedUsers as $assignedUser)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-700 uppercase">
                            {{ $assignedUser->name }}
                            <button wire:click="removeAssignedUser({{ $assignedUser->id }})" class="ml-1 text-blue-600 hover:text-blue-900 focus:outline-none">
                                <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
                            </button>
                        </span>
                        @empty
                        <p class="text-xs text-gray-400 italic">Unassigned</p>
                        @endforelse
                    </div>

                    {{-- Dropdown to assign --}}
                    <select
                        wire:change="assignUser($event.target.value); $event.target.value = ''"
                        class="w-full px-3 py-1.5 bg-gray-50 border border-gray-200 rounded-lg text-xs outline-none focus:border-green-400 transition-all dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        <option value="">+ Assign team member...</option>
                        @foreach($agents as $agent)
                            @if(! $assignedUsers->contains('id', $agent->id))
                            <option value="{{ $agent->id }}">{{ $agent->name }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>

            </div>
            @endif

            </div>{{-- /body flex --}}

        @endif
    </div>

    {{-- ─────────────────────────────────────────────────────────────────── --}}
    {{-- CREATE GROUP MODAL --}}
    @if($showCreateModal)
        <div class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-md p-6 space-y-4">
                <h2 class="text-lg font-bold text-gray-800 dark:text-white">Create WhatsApp Group</h2>

                <div>
                    <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Group Name *</label>
                    <input wire:model="newGroupName" type="text" placeholder="My CRM Group"
                           class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-green-500 outline-none bg-white dark:bg-gray-700 text-gray-800 dark:text-white">
                    @error('newGroupName')<p class="text-red-500 text-xs mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Participants (comma-separated phones) *</label>
                    <textarea wire:model="newGroupParticipants" rows="3"
                              placeholder="919876543210, 918765432109"
                              class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-green-500 outline-none bg-white dark:bg-gray-700 text-gray-800 dark:text-white resize-none"></textarea>
                    @error('newGroupParticipants')<p class="text-red-500 text-xs mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div class="flex gap-3 justify-end pt-2">
                    <button wire:click="closeCreateModal"
                            class="px-4 py-2 text-sm text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg transition">Cancel</button>
                    <button wire:click="createGroup"
                            class="px-4 py-2 text-sm text-white bg-green-500 hover:bg-green-600 rounded-lg transition font-medium">Create</button>
                </div>
            </div>
        </div>
    @endif

    {{-- JOIN MODAL --}}
    @if($showJoinModal)
        <div class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-md p-6 space-y-4">
                <h2 class="text-lg font-bold text-gray-800 dark:text-white">Join Group via Invite Link</h2>

                <div>
                    <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Invite Link *</label>
                    <input wire:model="joinLink" type="url" placeholder="https://chat.whatsapp.com/..."
                           class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none bg-white dark:bg-gray-700 text-gray-800 dark:text-white">
                    @error('joinLink')<p class="text-red-500 text-xs mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div class="flex gap-3 justify-end pt-2">
                    <button wire:click="closeJoinModal"
                            class="px-4 py-2 text-sm text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg transition">Cancel</button>
                    <button wire:click="joinGroup"
                            class="px-4 py-2 text-sm text-white bg-blue-500 hover:bg-blue-600 rounded-lg transition font-medium">Join</button>
                </div>
            </div>
        </div>
    @endif

</div>
