<div class="flex-1 flex flex-col overflow-hidden bg-gray-50">

    <!-- Header -->
    <header class="bg-white shadow-sm z-10 border-b border-gray-200">
        <div class="max-w-7xl mx-auto py-4 px-4 sm:px-6 lg:px-8 flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Team Management') }}
            </h2>
        </div>
    </header>

    <!-- Main Content -->
    <div class="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8">
        <div class="max-w-7xl mx-auto space-y-6">

            <div class="bg-white shadow-sm rounded-xl border border-gray-200">
                <div class="p-6 sm:p-8">
                    <section>

                        <!-- Section header -->
                        <header class="flex justify-between items-center">
                            <div>
                                <h2 class="text-lg font-semibold text-gray-900">Team Members</h2>
                                <p class="mt-1 text-sm text-gray-500">Manage your team's access and roles.</p>
                            </div>
                            @if(!$isAddingMember && !$isEditingMember)
                            <button wire:click="showAddMemberForm"
                                class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#075E54] text-white text-sm font-medium rounded-lg hover:bg-[#064e46] transition-colors shadow-sm">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                                </svg>
                                Add Member
                            </button>
                            @endif
                        </header>

                        <!-- Add / Edit Form -->
                        @if($isAddingMember || $isEditingMember)
                        <div class="mt-6 border border-gray-200 p-5 rounded-xl bg-gray-50" x-data="{ showPassword: false }">
                            <h3 class="text-sm font-semibold text-gray-700 mb-4 uppercase tracking-wide">
                                {{ $isAddingMember ? 'Add New Team Member' : 'Edit Team Member' }}
                            </h3>
                            <form wire:submit.prevent="saveMember" class="space-y-4">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Name</label>
                                        <input wire:model="memberName" type="text"
                                            class="w-full border-gray-300 rounded-lg shadow-sm text-sm focus:ring-[#075E54] focus:border-[#075E54]" required />
                                        @error('memberName') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                                        <input wire:model="memberEmail" type="email"
                                            class="w-full border-gray-300 rounded-lg shadow-sm text-sm focus:ring-[#075E54] focus:border-[#075E54]" required />
                                        @error('memberEmail') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Role</label>
                                        <select wire:model="memberRole"
                                            class="w-full border-gray-300 rounded-lg shadow-sm text-sm focus:ring-[#075E54] focus:border-[#075E54]">
                                            <option value="Team Member">Team Member</option>
                                            <option value="Super Admin">Super Admin</option>
                                        </select>
                                        @error('memberRole') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Password
                                            @if($isEditingMember)
                                            <span class="text-gray-400 font-normal">(current — edit to change)</span>
                                            @endif
                                        </label>
                                        <div class="relative">
                                            <input
                                                wire:model="memberPassword"
                                                :type="showPassword ? 'text' : 'password'"
                                                class="w-full border-gray-300 rounded-lg shadow-sm text-sm pr-10 focus:ring-[#075E54] focus:border-[#075E54]"
                                                autocomplete="new-password"
                                                {{ $isAddingMember ? 'required' : '' }} />
                                            <button
                                                type="button"
                                                x-on:click="showPassword = !showPassword"
                                                tabindex="-1"
                                                class="absolute inset-y-0 right-0 flex items-center px-3 text-gray-400 hover:text-gray-600 transition-colors">
                                                <!-- Eye (show) -->
                                                <svg x-show="!showPassword" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                </svg>
                                                <!-- Eye-off (hide) -->
                                                <svg x-show="showPassword" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" style="display: none;">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18M10.584 10.587a2 2 0 002.828 2.83M9.363 5.365A9.466 9.466 0 0112 5c4.478 0 8.268 2.943 9.542 7a10.025 10.025 0 01-4.132 5.411M6.423 6.423C4.444 7.69 2.94 9.61 2.458 12c.51 2.04 1.604 3.79 3.04 5.075M9.88 14.12a3 3 0 01-.001-4.241"/>
                                                </svg>
                                            </button>
                                        </div>
                                        @if($isEditingMember)
                                        <p class="text-xs text-gray-400 mt-1">Click the eye icon to reveal the current password, or type a new one to change it.</p>
                                        @if(empty($memberPassword))
                                        <p class="text-xs text-amber-600 mt-1">No saved copy of the original password exists for this account — set a new one if needed.</p>
                                        @endif
                                        @endif
                                        @error('memberPassword') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                                    </div>
                                </div>
                                <div class="flex items-center gap-3 pt-2">
                                    <button type="submit"
                                        wire:loading.attr="disabled"
                                        wire:target="saveMember"
                                        class="relative px-5 py-2 bg-[#075E54] text-white rounded-lg text-sm font-medium hover:bg-[#064e46] transition-colors disabled:opacity-70 disabled:cursor-not-allowed">
                                        <span wire:loading.remove wire:target="saveMember">Save Member</span>
                                        <span wire:loading.flex wire:target="saveMember" class="items-center justify-center gap-2">
                                            <svg class="w-4 h-4 text-white animate-spin" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                            </svg>
                                            Saving...
                                        </span>
                                    </button>
                                    <button type="button" wire:click="cancelMemberForm"
                                        wire:loading.attr="disabled"
                                        wire:target="saveMember"
                                        class="px-5 py-2 bg-white border border-gray-300 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                                        Cancel
                                    </button>
                                </div>
                            </form>
                        </div>

                        @else

                        <div wire:poll.15s>
                        <!-- ── Mobile list ── -->
                        <div class="mt-6 divide-y divide-gray-100 border border-gray-200 rounded-xl overflow-hidden lg:hidden">
                            @foreach($users as $user)
                            @php
                                $isSuperAdmin = $user->hasRole('Super Admin');
                                $isBlocked    = $user->is_blocked ?? false;
                                $isSelf       = $user->id === auth()->id();
                                $initials     = collect(explode(' ', $user->name))->map(fn($n) => mb_substr($n,0,1))->take(2)->implode('');
                                $userSessions = $sessionsByUser[$user->id] ?? [];
                                $sessCount    = count($userSessions);
                                $latestSess   = $userSessions[0] ?? null;
                            @endphp
                            <div class="flex items-center gap-3 px-4 py-3 bg-white {{ $isBlocked ? 'bg-red-50/50' : '' }}">
                                <!-- Avatar with live presence dot -->
                                <div class="shrink-0">
                                    <div class="w-9 h-9 rounded-full flex items-center justify-center text-xs font-semibold
                                        {{ $isSuperAdmin ? 'bg-purple-100 text-purple-700' : 'bg-[#075E54]/10 text-[#075E54]' }}">
                                        {{ strtoupper($initials) }}
                                    </div>
                                </div>
                                <!-- Info -->
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <p class="text-sm font-medium text-gray-900 truncate">{{ $user->name }}</p>
                                        @if($isSuperAdmin)
                                        <span class="px-1.5 py-0.5 text-[10px] font-semibold rounded-full bg-purple-100 text-purple-700">Super Admin</span>
                                        @else
                                        <span class="px-1.5 py-0.5 text-[10px] font-semibold rounded-full bg-blue-100 text-blue-700">Team Member</span>
                                        @endif
                                        @if($isBlocked)
                                        <span class="px-1.5 py-0.5 text-[10px] font-semibold rounded-full bg-red-100 text-red-600">Blocked</span>
                                        @endif
                                    </div>
                                    <p class="text-xs text-gray-400 truncate mt-0.5">{{ $user->email }}</p>
                                    <div class="flex items-center gap-2 flex-wrap mt-1">
                                        <p class="text-[11px]"
                                            :class="$store.presence.isOnline({{ $user->id }}) ? 'text-green-600 font-medium' : 'text-gray-400'"
                                            x-text="$store.presence.isOnline({{ $user->id }}) ? 'Online now' : 'Offline'">
                                        </p>
                                        <button type="button" wire:click="openSessionsModal({{ $user->id }})"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-semibold rounded-full border transition-colors
                                                {{ $sessCount > 0 ? 'bg-indigo-50 text-indigo-700 border-indigo-200 hover:bg-indigo-100' : 'bg-gray-50 text-gray-500 border-gray-200 hover:bg-gray-100' }}">
                                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                            </svg>
                                            <span>{{ $sessCount }} {{ $sessCount === 1 ? 'device' : 'devices' }}</span>
                                        </button>
                                        @if($latestSess)
                                        <span class="text-[10px] text-gray-400">{{ $latestSess['last_active_at'] }}</span>
                                        @endif
                                    </div>
                                </div>
                                <!-- Actions -->
                                @if(!$isSelf)
                                <div class="flex items-center gap-1 shrink-0">
                                    <button wire:click="editMember({{ $user->id }})" title="Edit"
                                        class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:text-indigo-600 hover:bg-indigo-50 transition-colors">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.5-9.5a2.121 2.121 0 013 3L12 13l-4 1 1-4 9.5-9.5z"/>
                                        </svg>
                                    </button>
                                    <button wire:click="openBlockModal({{ $user->id }})"
                                        title="{{ $isBlocked ? 'Unblock' : 'Block' }}"
                                        class="w-8 h-8 flex items-center justify-center rounded-lg transition-colors
                                            {{ $isBlocked ? 'text-green-500 hover:text-green-700 hover:bg-green-50' : 'text-gray-400 hover:text-red-500 hover:bg-red-50' }}">
                                        @if($isBlocked)
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/>
                                        </svg>
                                        @else
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zM10 9a2 2 0 114 0v1H10V9z"/>
                                        </svg>
                                        @endif
                                    </button>
                                    <button wire:click="openDeleteModal({{ $user->id }})" title="Delete"
                                        class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:text-red-600 hover:bg-red-50 transition-colors">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                        </svg>
                                    </button>
                                </div>
                                @else
                                <span class="text-xs text-gray-400 shrink-0 pr-1">You</span>
                                @endif
                            </div>
                            @endforeach
                        </div>

                        <!-- ── Desktop table ── -->
                        <div class="hidden lg:block mt-6 rounded-xl border border-gray-200 overflow-hidden">
                            <table class="min-w-full divide-y divide-gray-100">
                                <thead>
                                    <tr class="bg-gray-50">
                                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Member</th>
                                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Role</th>
                                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Status</th>
                                        <th class="px-5 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Login Status</th>
                                        <th class="px-5 py-3 text-right text-xs font-semibold text-gray-400 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-100">
                                    @foreach($users as $user)
                                    @php
                                        $isSuperAdmin = $user->hasRole('Super Admin');
                                        $isBlocked    = $user->is_blocked ?? false;
                                        $isSelf       = $user->id === auth()->id();
                                        $initials     = collect(explode(' ', $user->name))->map(fn($n) => mb_substr($n,0,1))->take(2)->implode('');
                                        $userSessions = $sessionsByUser[$user->id] ?? [];
                                        $sessCount    = count($userSessions);
                                        $latestSess   = $userSessions[0] ?? null;
                                    @endphp
                                    <tr class="hover:bg-gray-50/60 transition-colors {{ $isBlocked ? 'bg-red-50/30' : '' }}">
                                        <!-- Member cell: avatar + name + email -->
                                        <td class="px-5 py-4 whitespace-nowrap">
                                            <div class="flex items-center gap-3">
                                                <div class="shrink-0">
                                                    <div class="w-9 h-9 rounded-full flex items-center justify-center text-sm font-semibold
                                                        {{ $isSuperAdmin ? 'bg-purple-100 text-purple-700' : 'bg-[#075E54]/10 text-[#075E54]' }}">
                                                        {{ strtoupper($initials) }}
                                                    </div>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-semibold text-gray-900">
                                                        {{ $user->name }}
                                                        @if($isSelf)
                                                        <span class="ml-1 text-xs text-gray-400 font-normal">(You)</span>
                                                        @endif
                                                    </p>
                                                    <p class="text-xs text-gray-400 mt-0.5">{{ $user->email }}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <!-- Role -->
                                        <td class="px-5 py-4 whitespace-nowrap">
                                            @if($isSuperAdmin)
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-full bg-purple-100 text-purple-700">
                                                <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M9.664 1.319a.75.75 0 01.672 0 41.059 41.059 0 018.198 5.424.75.75 0 01-.254 1.285 31.372 31.372 0 00-7.86 3.83.75.75 0 01-.84 0 31.508 31.508 0 00-2.08-1.287V9.394c0-.244.116-.463.302-.592a35.504 35.504 0 013.305-2.033.75.75 0 00-.714-1.319 37 37 0 00-3.446 2.12A2.216 2.216 0 006 9.393v.38a31.293 31.293 0 00-4.28-1.746.75.75 0 01-.254-1.285 41.059 41.059 0 018.198-5.424zM6 11.459a29.848 29.848 0 00-2.455-1.158 41.029 41.029 0 00-.39 3.114.75.75 0 00.419.74c.528.256 1.046.53 1.554.82-.21.324-.455.63-.739.914a.75.75 0 101.06 1.06c.37-.369.69-.77.96-1.193a26.61 26.61 0 013.095 2.348.75.75 0 00.992 0 26.547 26.547 0 015.93-3.95.75.75 0 00.42-.739 41.053 41.053 0 00-.39-3.114 29.925 29.925 0 00-2.455 1.158 31.292 31.292 0 01-5.938 2.62 31.311 31.311 0 01-1.954-.702z" clip-rule="evenodd"/></svg>
                                                Super Admin
                                            </span>
                                            @else
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-700">
                                                <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path d="M10 9a3 3 0 100-6 3 3 0 000 6zM6 8a2 2 0 11-4 0 2 2 0 014 0zm8 0a2 2 0 11-4 0 2 2 0 014 0zM10 12c-2.667 0-8 1.333-8 4v1h16v-1c0-2.667-5.333-4-8-4zm-6 4c.24-.59 2.56-2 6-2s5.76 1.41 6 2H4zm10.5-5a4.5 4.5 0 10-9 0 4.5 4.5 0 009 0z"/></svg>
                                                Team Member
                                            </span>
                                            @endif
                                        </td>
                                        <!-- Status (account block/active) -->
                                        <td class="px-5 py-4 whitespace-nowrap">
                                            @if($isBlocked)
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-600">
                                                <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>
                                                Blocked
                                            </span>
                                            @else
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-full bg-emerald-100 text-emerald-700">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                Active
                                            </span>
                                            @endif
                                        </td>
                                        <!-- Online (live presence + active session count / device manager) -->
                                        <td class="px-5 py-4 whitespace-nowrap">
                                            <div class="flex flex-col items-start gap-1">
                                                <div class="flex items-center gap-2">
                                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-full"
                                                        :class="$store.presence.isOnline({{ $user->id }}) ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500'">
                                                        <span class="w-1.5 h-1.5 rounded-full"
                                                            :class="$store.presence.isOnline({{ $user->id }}) ? 'bg-emerald-500' : 'bg-gray-400'"></span>
                                                        <span x-text="$store.presence.isOnline({{ $user->id }}) ? 'Online now' : 'Offline'"></span>
                                                    </span>
                                                    <button type="button" wire:click="openSessionsModal({{ $user->id }})"
                                                        title="View active logins and manage devices"
                                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-full border transition-colors cursor-pointer
                                                            {{ $sessCount > 0
                                                                ? 'bg-indigo-50 text-indigo-700 border-indigo-200 hover:bg-indigo-100 hover:border-indigo-300'
                                                                : 'bg-gray-50 text-gray-500 border-gray-200 hover:bg-gray-100' }}">
                                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                                        </svg>
                                                        <span>{{ $sessCount }} {{ $sessCount === 1 ? 'device' : 'devices' }}</span>
                                                    </button>
                                                </div>
                                                @if($latestSess)
                                                <span class="text-[11px] text-gray-400 pl-0.5">
                                                    Active: {{ $latestSess['last_active_at'] }} ({{ $latestSess['last_active_ago'] }})
                                                </span>
                                                @endif
                                            </div>
                                        </td>
                                        <!-- Actions -->
                                        <td class="px-5 py-4 whitespace-nowrap">
                                            <div class="flex items-center justify-end gap-2">
                                                <!-- Edit -->
                                                <button wire:click="editMember({{ $user->id }})"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-200 text-gray-600 bg-white hover:bg-gray-50 hover:border-gray-300 transition-colors">
                                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.5-9.5a2.121 2.121 0 013 3L12 13l-4 1 1-4 9.5-9.5z"/>
                                                    </svg>
                                                    Edit
                                                </button>
                                                @if(!$isSelf)
                                                <!-- Block / Unblock -->
                                                <button
                                                    wire:click="openBlockModal({{ $user->id }})"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border transition-colors
                                                        {{ $isBlocked
                                                            ? 'border-emerald-200 text-emerald-700 bg-emerald-50 hover:bg-emerald-100 hover:border-emerald-300'
                                                            : 'border-red-200 text-red-600 bg-red-50 hover:bg-red-100 hover:border-red-300' }}">
                                                    @if($isBlocked)
                                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/>
                                                    </svg>
                                                    Unblock
                                                    @else
                                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zM10 9a2 2 0 114 0v1H10V9z"/>
                                                    </svg>
                                                    Block
                                                    @endif
                                                </button>
                                                <button wire:click="openDeleteModal({{ $user->id }})"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-red-200 text-red-600 bg-red-50 hover:bg-red-100 hover:border-red-300 transition-colors">
                                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                    </svg>
                                                    Delete
                                                </button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        </div>
                        @endif

                    </section>
                </div>
            </div>

        </div>
    </div>

    {{-- ══════════════════════════════════════════ --}}
    {{-- Block / Unblock Modal                      --}}
    {{-- ══════════════════════════════════════════ --}}
    @if($showBlockModal)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 backdrop-blur-sm px-4"
         x-data x-on:keydown.escape.window="$wire.closeBlockModal()">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden">

            <!-- Modal header -->
            <div class="px-6 pt-6 pb-4 flex flex-col items-center text-center">
                {{-- Icon changes based on block/unblock --}}
                @if($blockUserIsBlocked)
                <div class="w-14 h-14 rounded-full bg-emerald-100 flex items-center justify-center mb-4">
                    <svg class="w-7 h-7 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/>
                    </svg>
                </div>
                <h3 class="text-base font-semibold text-gray-900">Unblock Member</h3>
                <p class="mt-1.5 text-sm text-gray-500 leading-relaxed">
                    Are you sure you want to unblock
                    <span class="font-medium text-gray-700">{{ $blockUserName }}</span>?
                    They will be able to log in again immediately.
                </p>
                @else
                <div class="w-14 h-14 rounded-full bg-red-100 flex items-center justify-center mb-4">
                    <svg class="w-7 h-7 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zM10 9a2 2 0 114 0v1H10V9z"/>
                    </svg>
                </div>
                <h3 class="text-base font-semibold text-gray-900">Block Member</h3>
                <p class="mt-1.5 text-sm text-gray-500 leading-relaxed">
                    Are you sure you want to block
                    <span class="font-medium text-gray-700">{{ $blockUserName }}</span>?
                    They will be logged out and unable to log in until unblocked.
                </p>
                @endif

                <!-- User info pill -->
                <div class="mt-4 w-full flex items-center gap-3 px-4 py-3 bg-gray-50 rounded-xl border border-gray-100">
                    <div class="w-9 h-9 rounded-full bg-gray-200 flex items-center justify-center text-sm font-semibold text-gray-600 shrink-0">
                        {{ strtoupper(mb_substr($blockUserName, 0, 1)) }}
                    </div>
                    <div class="text-left min-w-0">
                        <p class="text-sm font-semibold text-gray-800 truncate">{{ $blockUserName }}</p>
                        <p class="text-xs text-gray-400 truncate">{{ $blockUserEmail }}</p>
                    </div>
                    <div class="ml-auto shrink-0">
                        @if($blockUserIsBlocked)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 text-xs font-semibold rounded-full bg-red-100 text-red-600">
                            <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>Blocked
                        </span>
                        @else
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 text-xs font-semibold rounded-full bg-emerald-100 text-emerald-700">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>Active
                        </span>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Modal footer -->
            <div class="px-6 pb-6 flex items-center gap-3">
                <button wire:click="closeBlockModal"
                    class="flex-1 px-4 py-2.5 text-sm font-medium text-gray-600 bg-white border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors">
                    Cancel
                </button>
                <button wire:click="confirmBlock" wire:loading.attr="disabled"
                    class="flex-1 inline-flex items-center justify-center gap-2 px-4 py-2.5 text-sm font-medium rounded-xl transition-colors disabled:opacity-60
                        {{ $blockUserIsBlocked
                            ? 'bg-emerald-600 hover:bg-emerald-700 text-white'
                            : 'bg-red-600 hover:bg-red-700 text-white' }}">
                    <svg wire:loading wire:target="confirmBlock" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    <span wire:loading.remove wire:target="confirmBlock">
                        {{ $blockUserIsBlocked ? 'Yes, Unblock' : 'Yes, Block' }}
                    </span>
                    <span wire:loading wire:target="confirmBlock">Processing…</span>
                </button>
            </div>

        </div>
    </div>
    @endif

    @if($showDeleteModal)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 backdrop-blur-sm px-4"
         x-data x-on:keydown.escape.window="$wire.closeDeleteModal()">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden">
            <div class="px-6 pt-6 pb-4 flex flex-col items-center text-center">
                <div class="w-14 h-14 rounded-full bg-red-100 flex items-center justify-center mb-4">
                    <svg class="w-7 h-7 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                </div>
                <h3 class="text-base font-semibold text-gray-900">Delete Member</h3>
                <p class="mt-1.5 text-sm text-gray-500 leading-relaxed">
                    Are you sure you want to permanently delete
                    <span class="font-medium text-gray-700">{{ $deleteUserName }}</span>?
                    This action cannot be undone.
                </p>

                <div class="mt-4 w-full flex items-center gap-3 px-4 py-3 bg-gray-50 rounded-xl border border-gray-100">
                    <div class="w-9 h-9 rounded-full bg-gray-200 flex items-center justify-center text-sm font-semibold text-gray-600 shrink-0">
                        {{ strtoupper(mb_substr($deleteUserName, 0, 1)) }}
                    </div>
                    <div class="text-left min-w-0">
                        <p class="text-sm font-semibold text-gray-800 truncate">{{ $deleteUserName }}</p>
                        <p class="text-xs text-gray-400 truncate">{{ $deleteUserEmail }}</p>
                    </div>
                </div>
            </div>

            <div class="px-6 pb-6 flex items-center gap-3">
                <button wire:click="closeDeleteModal"
                    class="flex-1 px-4 py-2.5 text-sm font-medium text-gray-600 bg-white border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors">
                    Cancel
                </button>
                <button wire:click="confirmDelete" wire:loading.attr="disabled"
                    class="flex-1 inline-flex items-center justify-center gap-2 px-4 py-2.5 text-sm font-medium rounded-xl transition-colors disabled:opacity-60 bg-red-600 hover:bg-red-700 text-white">
                    <svg wire:loading wire:target="confirmDelete" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    <span wire:loading.remove wire:target="confirmDelete">Yes, Delete</span>
                    <span wire:loading wire:target="confirmDelete">Processing…</span>
                </button>
            </div>
        </div>
    </div>
    @endif

    {{-- ══════════════════════════════════════════ --}}
    {{-- Active Sessions / Devices Modal            --}}
    {{-- ══════════════════════════════════════════ --}}
    @if($showSessionsModal)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/45 backdrop-blur-sm px-4 py-6"
         x-data x-on:keydown.escape.window="$wire.closeSessionsModal()">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl overflow-hidden flex flex-col max-h-[85vh]">

            <!-- Modal Header -->
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between gap-4 bg-gray-50/70">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-10 h-10 rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center text-sm font-bold shrink-0">
                        {{ strtoupper(mb_substr($sessionsUserName, 0, 1)) }}
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-base font-semibold text-gray-900 truncate">
                                {{ $sessionsUserName }}
                                @if($sessionsUserIsSelf)
                                <span class="text-xs text-gray-400 font-normal">(You)</span>
                                @endif
                            </h3>
                            <span class="px-2 py-0.5 text-[11px] font-semibold rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200">
                                {{ count($activeSessionsList) }} {{ count($activeSessionsList) === 1 ? 'Active Device' : 'Active Devices' }}
                            </span>
                        </div>
                        <p class="text-xs text-gray-500 truncate mt-0.5">{{ $sessionsUserEmail }} • {{ $sessionsUserRole }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" wire:click="refreshSessionsList" wire:loading.attr="disabled"
                        title="Refresh sessions"
                        class="p-2 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors">
                        <svg wire:loading.class="animate-spin" wire:target="refreshSessionsList" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                    </button>
                    <button type="button" wire:click="closeSessionsModal"
                        class="p-2 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Sessions List -->
            <div class="p-5 overflow-y-auto space-y-3 flex-1">
                @php
                    $hasRemovableSessions = collect($activeSessionsList)->contains(fn ($s) => !$s['is_current']);
                @endphp

                @if(empty($activeSessionsList))
                <div class="py-10 text-center">
                    <div class="w-12 h-12 rounded-full bg-gray-100 text-gray-400 flex items-center justify-center mx-auto mb-3">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                        </svg>
                    </div>
                    <p class="text-sm font-medium text-gray-700">No active sessions</p>
                    <p class="text-xs text-gray-400 mt-1">This member is currently not logged in on any device.</p>
                </div>
                @else
                    @foreach($activeSessionsList as $sess)
                    <div wire:key="sess-row-{{ $sess['session_id'] }}"
                        class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 rounded-xl border {{ $sess['is_current'] ? 'border-emerald-200 bg-emerald-50/40' : 'border-gray-200 bg-white' }}">
                        <div class="flex items-start gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 {{ $sess['is_current'] ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-600' }}">
                                @if($sess['device_type'] === 'mobile')
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                                </svg>
                                @elseif($sess['device_type'] === 'tablet')
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 18h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                                </svg>
                                @else
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                </svg>
                                @endif
                            </div>
                            <div class="min-w-0 space-y-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-sm font-semibold text-gray-900">{{ $sess['device_label'] }}</span>
                                    @if($sess['is_current'])
                                    <span class="px-2 py-0.5 text-[10px] font-semibold rounded-full bg-emerald-100 text-emerald-700">This device</span>
                                    @elseif($sess['is_recently_seen'])
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-semibold rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>Active recently
                                    </span>
                                    @endif
                                </div>
                                <div class="text-xs text-gray-500 space-y-0.5">
                                    <p>
                                        <span class="font-medium text-gray-600">IP:</span> {{ $sess['ip'] }}
                                    </p>
                                    <p>
                                        <span class="font-medium text-gray-600">Logged in:</span> {{ $sess['logged_in_at'] }}
                                        <span class="text-gray-400">({{ $sess['logged_in_ago'] }})</span>
                                    </p>
                                    <p>
                                        <span class="font-medium text-gray-600">Last active:</span> {{ $sess['last_active_at'] }}
                                        <span class="text-gray-400">({{ $sess['last_active_ago'] }})</span>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="shrink-0 flex sm:justify-end">
                            @if($sess['is_current'])
                            <span class="inline-flex items-center px-3 py-1.5 text-xs font-medium text-emerald-700 bg-emerald-100/70 rounded-lg">
                                Current Session
                            </span>
                            @else
                            <button type="button"
                                wire:click="logoutSession('{{ $sess['session_id'] }}')"
                                wire:loading.attr="disabled"
                                wire:target="logoutSession('{{ $sess['session_id'] }}'),logoutAllSessions"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg border border-red-200 text-red-600 bg-red-50 hover:bg-red-100 hover:border-red-300 transition-colors cursor-pointer disabled:opacity-60">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                                </svg>
                                <span>Log Out</span>
                            </button>
                            @endif
                        </div>
                    </div>
                    @endforeach
                @endif
            </div>

            <!-- Modal Footer -->
            <div class="px-6 py-4 border-t border-gray-100 bg-gray-50/70 flex items-center justify-between gap-3">
                <div>
                    @if($hasRemovableSessions)
                    <button type="button"
                        wire:click="logoutAllSessions"
                        wire:loading.attr="disabled"
                        wire:target="logoutAllSessions"
                        class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold rounded-xl bg-red-600 hover:bg-red-700 text-white transition-colors cursor-pointer disabled:opacity-60">
                        <svg wire:loading wire:target="logoutAllSessions" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>
                        <svg wire:loading.remove wire:target="logoutAllSessions" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                        </svg>
                        <span>{{ $sessionsUserIsSelf ? 'Log Out All Other Devices' : 'Log Out All Devices' }}</span>
                    </button>
                    @endif
                </div>
                <button type="button" wire:click="closeSessionsModal"
                    class="px-4 py-2 text-xs font-semibold text-gray-600 bg-white border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors cursor-pointer">
                    Close
                </button>
            </div>

        </div>
    </div>
    @endif

    <!-- Premium Glassmorphic Full-Screen Loader for Save Member (Email Sending) -->
    <div wire:loading.flex wire:target="saveMember" 
         class="fixed inset-0 z-[9999] flex-col items-center justify-center hidden"
         style="background: rgba(255, 255, 255, 0.4); backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px);">
        <div class="bg-white/80 border border-white shadow-[0_8px_30px_rgb(0,0,0,0.12)] rounded-3xl p-8 flex flex-col items-center max-w-sm w-full mx-4 relative overflow-hidden">
            <!-- Glass highlight effect -->
            <div class="absolute top-0 left-0 right-0 h-1/2 bg-gradient-to-b from-white/60 to-transparent pointer-events-none"></div>
            
            <div class="relative w-16 h-16 mb-6">
                <!-- Outer spinning track -->
                <svg class="absolute inset-0 w-full h-full text-emerald-100 animate-[spin_3s_linear_infinite]" viewBox="0 0 100 100">
                    <circle cx="50" cy="50" r="46" fill="none" stroke="currentColor" stroke-width="8" stroke-dasharray="80 20" stroke-linecap="round"></circle>
                </svg>
                <!-- Inner spinning element -->
                <svg class="absolute inset-0 w-full h-full text-emerald-500 animate-[spin_1s_ease-in-out_infinite]" viewBox="0 0 100 100">
                    <path fill="currentColor" d="M50 4A46 46 0 1 0 96 50A46.05 46.05 0 0 0 50 4ZM50 88A38 38 0 1 1 88 50A38.04 38.04 0 0 1 50 88Z"></path>
                    <path fill="currentColor" d="M50 12A38 38 0 0 0 12 50h8a30 30 0 0 1 30-30V12Z"></path>
                </svg>
                <!-- Center dot -->
                <div class="absolute inset-0 flex items-center justify-center">
                    <div class="w-3 h-3 bg-emerald-500 rounded-full animate-pulse"></div>
                </div>
            </div>
            
            <h3 class="text-xl font-bold text-gray-800 tracking-tight mb-2 text-center">Saving Member</h3>
            <p class="text-sm text-gray-500 text-center font-medium animate-pulse">
                Setting up account and sending email...
            </p>
        </div>
    </div>

</div>