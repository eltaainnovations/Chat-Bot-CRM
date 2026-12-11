    <div class="flex-1 flex overflow-hidden h-full mobile-inbox-root" x-data="chatApp()" x-init="initChat({{ $activeConversationId ?? 'null' }});
    initBlur()"
        x-on:scroll-to-bottom.window="onChatReady()">
        {{-- ══════════════════════════════════════════════════════════ --}}
        {{-- GLOBAL SYNC LOADER — blocks entire UI during history sync   --}}
        {{-- ══════════════════════════════════════════════════════════ --}}
        <div wire:loading.flex wire:target="syncWhatsAppHistory" class="fixed inset-0 z-[999] items-center justify-center"
            style="background: rgba(0,0,0,0.55); backdrop-filter: blur(2px); display:none;">
            <div class="bg-white rounded-2xl shadow-2xl px-8 py-7 flex flex-col items-center gap-4 max-w-sm mx-4 w-full">
                <svg class="w-10 h-10 text-[#00A884] animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                        stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>

                <div class="text-center w-full">
                    <p class="font-semibold text-gray-800 text-sm">Syncing WhatsApp data</p>
                    <p class="text-xs text-gray-500 mt-1">
                        Please wait, chat history is being loaded…
                    </p>
                </div>

                <div class="w-full h-1.5 bg-gray-100 rounded-full overflow-hidden">
                    <div class="h-full w-1/3 bg-[#00A884] rounded-full animate-[loaderbar_1.2s_ease-in-out_infinite]">
                    </div>
                </div>
            </div>
        </div>

        <style>
            @keyframes loaderbar {
                0% {
                    margin-left: -33%;
                }

                100% {
                    margin-left: 100%;
                }
            }
        </style>
        {{-- ══════════════════════════════════════════════════════════ --}}
        {{-- LEFT SIDEBAR — Chat List                                   --}}
        {{-- ══════════════════════════════════════════════════════════ --}}

        {{-- modal-blur-target wraps all background content.            --}}
        {{-- initBlur() adds/removes .blur-active via x-effect          --}}

        <div class="modal-blur-target flex-1 flex overflow-hidden h-full w-full responsive-inbox-root"
            :class="{ 'chat-panel-active': $wire.activeConversationId }">

            <div
                class="w-[340px] flex-shrink-0 bg-white border-r border-gray-200 flex flex-col h-full responsive-sidebar">


                {{-- Header --}}
                @php
                    $gowaName = \App\Models\Setting::getEncrypted('GOWA_DISPLAY_NAME', '');
                    $gowaStatus = \App\Models\Setting::getEncrypted('GOWA_CONNECTION_STATUS', '');
                    $gowaAvatarUrl = \App\Models\Setting::getEncrypted('GOWA_MY_AVATAR_URL', '');
                    $isGowaConnected = $gowaStatus === 'connected' && $gowaName;
                    $displayName = $isGowaConnected ? $gowaName : 'Not connected';
                @endphp
                {{-- x-data makes myName/myAvatar reactive so profile changes reflect live --}}
                <div class="px-4 py-3 bg-[#075E54] text-white flex items-center justify-between flex-shrink-0"
                    x-data="{
                        myName: '{{ addslashes($displayName) }}',
                        myAvatar: '{{ addslashes($gowaAvatarUrl) }}'
                    }"
                    x-on:profile-updated.window="
                    if ($event.detail[0]?.name)   myName   = $event.detail[0].name;
                    if ($event.detail[0]?.avatar) myAvatar = $event.detail[0].avatar;
                ">
                    <div class="flex items-center space-x-3">
                        {{-- Avatar: show img when myAvatar is set, fallback to initial --}}
                        <template x-if="myAvatar">
                            <img :src="myAvatar" :alt="myName"
                                class="w-8 h-8 rounded-full object-cover ring-2 ring-white/30"
                                x-on:error="myAvatar = ''">
                        </template>
                        <template x-if="!myAvatar">
                            <div class="w-8 h-8 rounded-full bg-white/20 flex items-center justify-center font-bold text-sm"
                                x-text="myName.charAt(0).toUpperCase()"></div>
                        </template>
                        <span class="font-semibold text-sm" x-text="myName"></span>
                    </div>

                    <div class="flex items-center space-x-2" x-data="{ menuOpen: false }" @click.outside="menuOpen = false">

                        {{-- New Chat Button — stays standalone --}}
                        <button wire:click="openNewChatModal" title="Start new chat"
                            class="p-1.5 rounded-full hover:bg-white/10 transition-colors text-white">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 4v16m8-8H4" />
                            </svg>
                        </button>

                        {{-- Three-dot menu trigger --}}
                        <div class="relative">
                            <button @click="menuOpen = !menuOpen" title="More options"
                                class="p-1.5 rounded-full hover:bg-white/10 transition-colors text-white">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                    <path
                                        d="M10 6a2 2 0 110-4 2 2 0 010 4zm0 6a2 2 0 110-4 2 2 0 010 4zm0 6a2 2 0 110-4 2 2 0 010 4z" />
                                </svg>
                            </button>

                            {{-- Dropdown panel --}}
                            <div x-show="menuOpen" x-cloak x-transition:enter="transition ease-out duration-100"
                                x-transition:enter-start="opacity-0 scale-95"
                                x-transition:enter-end="opacity-100 scale-100"
                                x-transition:leave="transition ease-in duration-75"
                                x-transition:leave-start="opacity-100 scale-100"
                                x-transition:leave-end="opacity-0 scale-95"
                                class="absolute right-0 mt-2 w-56 bg-white rounded-xl shadow-xl border border-gray-100 overflow-hidden z-50"
                                style="display:none;">

                                {{-- Sync WhatsApp Contacts --}}
                                <button wire:click="getWhatsAppContacts" @click="menuOpen = false"
                                    wire:loading.attr="disabled" wire:target="getWhatsAppContacts"
                                    class="w-full flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50 text-left transition-colors disabled:opacity-50">
                                    <svg wire:loading.remove wire:target="getWhatsAppContacts"
                                        class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                    </svg>
                                    <svg wire:loading wire:target="getWhatsAppContacts"
                                        class="w-4 h-4 text-gray-400 flex-shrink-0 animate-spin" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                    </svg>
                                    Sync WhatsApp Contacts
                                </button>

                                {{-- Sync Old Chat History --}}
                                <button wire:click="syncWhatsAppHistory" @click="menuOpen = false"
                                    wire:loading.attr="disabled" wire:target="syncWhatsAppHistory"
                                    class="w-full flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50 text-left transition-colors border-t border-gray-100 disabled:opacity-50">
                                    <svg wire:loading.remove wire:target="syncWhatsAppHistory"
                                        class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z" />
                                    </svg>
                                    <svg wire:loading wire:target="syncWhatsAppHistory"
                                        class="w-4 h-4 text-gray-400 flex-shrink-0 animate-spin" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                    </svg>
                                    Sync Contacts &amp; Chat History
                                </button>

                                {{-- Export Chats --}}
                                <button x-on:click="$dispatch('openExportModal'); menuOpen = false"
                                    class="w-full flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50 text-left transition-colors border-t border-gray-100">
                                    <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                    </svg>
                                    Export Chats
                                </button>

                            </div>
                        </div>
                    </div>
                </div>

                {{-- Search --}}
                <div class="px-3 py-2 bg-[#F0F2F5] flex-shrink-0">
                    <div class="flex items-center gap-2">
                        <div class="relative flex-1 min-w-0">
                            <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none"
                                stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                            <input wire:model.live.debounce.300ms="search" type="text"
                                class="w-full pl-9 pr-4 py-1.5 bg-white rounded-full text-sm focus:outline-none border border-transparent focus:border-gray-300"
                                placeholder="Search or start new chat">
                        </div>
                        {{-- Live count of WA messages sent in the current rolling minute (all
                        users combined) — kept as its own tiny Livewire component with its
                        own poll so it never adds load to the conversation list/search above. --}}
                        <div class="responsive-hide-mobile sm:block">
                            @livewire('send-rate-counter', [], key('src-' . auth()->id()))
                        </div>
                    </div>
                </div>

                {{-- Status Tabs --}}
                <div class="flex border-b border-gray-200 flex-shrink-0 bg-white overflow-x-auto scrollbar-none">
                    <button wire:click="setStatusFilter('Open')"
                        class="flex-1 min-w-0 py-2 text-xs font-medium border-b-2 transition-colors whitespace-nowrap px-1
            {{ $statusFilter === 'Open' ? 'border-[#075E54] text-[#075E54]' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                        Open <span
                            class="ml-1 text-[10px] bg-green-100 text-green-700 px-1.5 py-0.5 rounded-full">{{ $stats['open'] }}</span>
                    </button>

                    {{-- NEW UNREAD TAB --}}
                    <button wire:click="setStatusFilter('Unread')"
                        class="flex-1 min-w-0 py-2 text-xs font-medium border-b-2 transition-colors whitespace-nowrap px-1
            {{ $statusFilter === 'Unread' ? 'border-[#25D366] text-[#25D366]' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                        Unread
                    </button>

                    <button wire:click="setStatusFilter('Closed')"
                        class="flex-1 min-w-0 py-2 text-xs font-medium border-b-2 transition-colors whitespace-nowrap px-1
            {{ $statusFilter === 'Closed' ? 'border-[#075E54] text-[#075E54]' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                        Closed <span
                            class="ml-1 text-[10px] bg-gray-100 text-gray-600 px-1.5 py-0.5 rounded-full">{{ $stats['closed'] }}</span>
                    </button>

                    <button wire:click="setStatusFilter('all')"
                        class="flex-1 min-w-0 py-2 text-xs font-medium border-b-2 transition-colors whitespace-nowrap px-1
            {{ $statusFilter === 'all' ? 'border-[#075E54] text-[#075E54]' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                        All
                    </button>

                    @if (!$isAdmin)
                        <button wire:click="setStatusFilter('tagged')"
                            class="flex-1 min-w-0 py-2 text-xs font-medium border-b-2 transition-colors whitespace-nowrap px-1
            {{ $statusFilter === 'tagged' ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                            Tagged
                            <span
                                class="ml-1 text-[10px] px-1.5 py-0.5 rounded-full {{ $statusFilter === 'tagged' ? 'bg-purple-100 text-purple-700' : 'bg-purple-50 text-purple-500' }}">
                                {{ $stats['tagged'] }}
                            </span>
                        </button>
                    @endif
                </div>

                {{-- Conversation List — wire:poll.30s fires as a FALLBACK when WebSocket is down --}}
                {{-- WebSocket handles real-time updates; polling is only a safety net.             --}}
                {{-- Reduced from 5s → 30s: the full render() runs on every poll tick,             --}}
                {{-- executing 4+ DB queries. At 5s that's 12+ queries/min per user regardless    --}}
                {{-- of whether anything changed. 30s staleness is imperceptible in chat.          --}}
                <div class="flex-1 overflow-y-auto" wire:poll.30s="$refresh" id="conv-list" x-data="{ loadingMore: false }"
                    @scroll="
                        if ($el.scrollTop + $el.clientHeight >= $el.scrollHeight - 50 && !loadingMore) {
                            loadingMore = true;
                            $wire.loadMoreConversations().then(() => loadingMore = false);
                        }
                    ">

                    @forelse($conversations as $conv)
                        <div wire:click="selectConversation({{ $conv->id }})"
                            wire:key="conv-{{ $conv->id }}"
                            @click="optimisticActiveId = {{ $conv->id }}; chatLoading = true"
                            :class="optimisticActiveId === {{ $conv->id }} ? 'bg-[#F0F2F5]' : 'hover:bg-[#F5F5F5]'"
                            class="group flex items-center px-3 py-3 cursor-pointer border-b border-gray-100 transition-colors relative">

                            {{-- Avatar --}}
                            <div class="relative flex-shrink-0">
                                {{-- Group conversations get a people-icon avatar; DMs get the initial --}}
                                @if ($conv->is_group)
                                    <div
                                        class="w-12 h-12 rounded-full bg-gradient-to-br from-purple-500 to-indigo-600 flex items-center justify-center text-white select-none">
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>
                                    </div>
                                @else
                                    @php
                                        try {
                                            $_avatarUrl = $conv->contact?->avatar_url ?? null;
                                        } catch (\Exception $e) {
                                            $_avatarUrl = null;
                                        }
                                        // Skip external WhatsApp CDN URLs (pps.whatsapp.net) — they expire and cause 404s
                                        // Force https for any stored http:// URLs (mixed content fix)
                                        if ($_avatarUrl) {
                                            if (
                                                str_contains($_avatarUrl, 'pps.whatsapp.net') ||
                                                str_contains($_avatarUrl, 'pps.fwh')
                                            ) {
                                                $_avatarUrl = null; // let fallback initial render instead
                                            } else {
                                                $_avatarUrl = str_replace('http://', 'https://', $_avatarUrl);
                                            }
                                        }
                                    @endphp
                                    @if ($_avatarUrl)
                                        <img src="{{ $_avatarUrl }}"
                                            alt="{{ substr($conv->contact?->name ?? '?', 0, 1) }}"
                                            class="w-12 h-12 rounded-full object-cover select-none"
                                            onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                        <div class="w-12 h-12 rounded-full bg-gradient-to-br from-green-400 to-teal-500 items-center justify-center text-white font-bold text-lg uppercase select-none"
                                            style="display:none;">
                                            {{ substr($conv->contact?->name ?? ($conv->contact?->phone ?? '?'), 0, 1) }}
                                        </div>
                                    @else
                                        <div
                                            class="w-12 h-12 rounded-full bg-gradient-to-br from-green-400 to-teal-500 flex items-center justify-center text-white font-bold text-lg uppercase select-none">
                                            {{ substr($conv->contact?->name ?? ($conv->contact?->phone ?? '?'), 0, 1) }}
                                        </div>
                                    @endif
                                @endif
                                @if ($conv->status === 'Open')
                                    <span
                                        class="absolute bottom-0 right-0 w-3 h-3 bg-green-500 border-2 border-white rounded-full"></span>
                                @endif
                            </div>

                            <div class="ml-3 flex-1 overflow-hidden min-w-0">
                                <div class="flex justify-between items-baseline">
                                    <span
                                        class="text-sm truncate {{ $conv->unread_count > 0 ? 'font-bold text-gray-900' : 'font-semibold text-gray-800' }}">
                                        @if ($conv->is_group)
                                            {{-- Group name, fall back to JID digits --}}
                                            {{ $conv->group_name ?? (preg_replace('/@.*$/', '', $conv->group_jid ?? '') ?: 'Group') }}
                                        @else
                                            @php
                                                $cName = $conv->contact?->name;
                                                $cPhone = $conv->contact?->phone;
                                                // If name is just the phone number, show phone formatted
                                                $displayName =
                                                    $cName &&
                                                    $cName !== $cPhone &&
                                                    !ctype_digit(preg_replace('/[^0-9]/', '', $cName))
                                                        ? $cName
                                                        : $cPhone ?? 'Unknown';
                                            @endphp
                                            {{ $displayName }}
                                        @endif
                                    </span>


                                </div>

                                <div class="flex justify-between items-center mt-0.5">
                                    <p class="text-xs text-gray-500 truncate">
                                        @if ($conv->is_group)
                                            {{-- Show group badge + group name (or JID fallback) --}}
                                            <span class="inline-flex items-center gap-1 text-purple-600 font-medium">
                                                <svg class="w-3 h-3 flex-shrink-0" fill="currentColor"
                                                    viewBox="0 0 20 20">
                                                    <path
                                                        d="M13 6a3 3 0 11-6 0 3 3 0 016 0zM18 8a2 2 0 11-4 0 2 2 0 014 0zM14 15a4 4 0 00-8 0v1h8v-1zM6 8a2 2 0 11-4 0 2 2 0 014 0zM16 18v-1a5.972 5.972 0 00-.75-2.906A3.005 3.005 0 0119 15v1h-3zM4.75 14.094A5.973 5.973 0 004 17v1H1v-1a3 3 0 013.75-2.906z" />
                                                </svg>
                                                {{ $conv->group_name ?: 'Group' }}
                                            </span>
                                        @elseif(
                                            $conv->contact?->name &&
                                                $conv->contact->name !== $conv->contact?->phone &&
                                                !ctype_digit(preg_replace('/[^0-9]/', '', $conv->contact->name ?? '')))
                                            {{-- Has a real name — show phone as subtitle --}}
                                            <span class="text-gray-400">{{ $conv->contact?->phone ?? '' }}</span>
                                        @else
                                            {{-- No real name — show last message snippet instead --}}
                                            @if ($conv->latestMessage)
                                                <span class="text-gray-400">
                                                    {{ Str::limit($conv->latestMessage->body ?: 'Media', 35) }}
                                                </span>
                                            @endif
                                        @endif
                                    </p>
                                    @php
                                        $displayUsers = $conv->assignedUsers ?? collect();
                                        if ($displayUsers->isEmpty() && $conv->claimedBy) {
                                            $displayUsers = collect([$conv->claimedBy]);
                                        }
                                        $limit = 3;
                                        $count = $displayUsers->count();
                                        $limitedUsers = $displayUsers->take($limit);
                                        $remaining = $count - $limit;
                                    @endphp
                                    @if ($count > 0)
                                        <div
                                            class="flex -space-x-1.5 overflow-hidden justify-end items-center max-w-[60%]">
                                            @foreach ($limitedUsers as $assignedUser)
                                                <div class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-gradient-to-br from-blue-500 to-indigo-600 text-blue text-[9px] font-extrabold border border-blue shadow-sm cursor-help hover:scale-110 hover:z-10 transition-all duration-150"
                                                    title="Assigned to {{ $assignedUser->name }}">
                                                    {{ strtoupper(substr($assignedUser->name, 0, 1)) }}
                                                </div>
                                            @endforeach
                                            @if ($remaining > 0)
                                                <div class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-gray-200 text-gray-700 text-[9px] font-extrabold border border-white shadow-sm cursor-help hover:scale-110 hover:z-10 transition-all duration-150"
                                                    title="{{ $remaining }} more assigned members">
                                                    +{{ $remaining }}
                                                </div>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                                @if ($conv->contact?->tags ?? null)
                                    <div class="flex flex-wrap gap-1 mt-0.5">
                                        @foreach (array_slice($conv->contact?->tags ?? [], 0, 2) as $tag)
                                            <span
                                                class="text-[8px] bg-green-50 text-green-700 px-1 rounded uppercase font-bold tracking-tighter">{{ $tag }}</span>
                                        @endforeach
                                    </div>
                                @endif
                                <p class="text-xs text-gray-400 truncate mt-0.5">
                                    @if ($conv->latestMessage)
                                        @if ($conv->latestMessage->sender_id !== null)
                                            <span class="text-gray-400">You: </span>
                                        @elseif(!empty($conv->latestMessage->meta_json['from_phone']))
                                            <span class="text-green-600">📱 You: </span>
                                        @elseif($conv->is_group && $conv->latestMessage->group_sender_name)
                                            <span
                                                class="text-purple-500 font-medium">{{ Str::limit($conv->latestMessage->group_sender_name, 12) }}:
                                            </span>
                                        @endif
                                        @php
                                            $latestBody = $conv->latestMessage->body ?? '';
                                            $isDoc = ($conv->latestMessage->type ?? '') === 'document';
                                            $isGeneratedDocName = false;
                                            if ($isDoc && $latestBody !== '') {
                                                $url = $conv->latestMessage->getPublicMediaUrl();
                                                if ($url && basename(parse_url($url, PHP_URL_PATH)) === $latestBody) {
                                                    $isGeneratedDocName = true;
                                                }
                                                if (
                                                    !empty($conv->latestMessage->meta_json['gowa_media_path']) &&
                                                    basename($conv->latestMessage->meta_json['gowa_media_path']) ===
                                                        $latestBody
                                                ) {
                                                    $isGeneratedDocName = true;
                                                }
                                                if (
                                                    preg_match(
                                                        '/^[0-9]+-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.[a-zA-Z0-9]+$/i',
                                                        $latestBody,
                                                    )
                                                ) {
                                                    $isGeneratedDocName = true;
                                                }
                                            }
                                        @endphp
                                        @if ($conv->latestMessage->is_internal)
                                            <span class="italic text-yellow-600">📝 Internal note</span>
                                        @elseif(strlen($latestBody) > 0 && !$isGeneratedDocName)
                                            {{ Str::limit($latestBody, 45) }}
                                        @else
                                            @php
                                                $msgType = $conv->latestMessage->type ?? 'text';
                                                $typeLabel = match ($msgType) {
                                                    'image' => '📷 Photo',
                                                    'video' => '🎥 Video',
                                                    'audio' => '🎵 Audio',
                                                    'document' => '📄 ' .
                                                        ($conv->latestMessage->meta_json['filename'] ?? 'Document'),
                                                    'sticker' => '🩻 Sticker',
                                                    'poll' => '📊 Poll',
                                                    'buttons' => '🔘 Button message',
                                                    'list' => '📋 List message',
                                                    'carousel' => '🖼️ Carousel',
                                                    'location' => '📍 Location',
                                                    'contact' => '👤 Contact',
                                                    // An empty-body 'text' message is a Phase-1 sync stub still
                                                    // awaiting its real content from GoWA — NOT an attachment.
                                                    // Without this case it fell through to the 'Attachment'
                                                    // default, which was misleading (no file was ever sent).
                                                    'text' => '…',
                                                    default => '📎 Attachment',
                                                };
                                            @endphp
                                            <span class="italic text-gray-400">{{ $typeLabel }}</span>
                                        @endif
                                    @else
                                        <span class="italic text-gray-300">No messages yet</span>
                                    @endif
                                </p>
                            </div>
                            {{-- ── Timestamp / unread badge — swaps to 3-dot menu on hover (WhatsApp Web style) ── --}}
                            <div class="flex items-center gap-1.5 flex-shrink-0 ml-2 relative" x-data="{ rowMenuOpen: false }"
                                @click.outside="rowMenuOpen = false">

                                <span class="text-[11px] text-gray-400 tz-conv-time group-hover:hidden"
                                    data-utc="{{ ($conv->last_message_at ?? $conv->updated_at)->utc()->toIso8601String() }}">
                                    {{ ($conv->last_message_at ?? $conv->updated_at)->utc()->format('g:i A') }}
                                </span>

                                @if ($conv->unread_count > 0)
                                    <span
                                        class="group-hover:hidden inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 bg-[#25D366] text-white text-[10px] font-bold rounded-full leading-none">
                                        {{ $conv->unread_count > 99 ? '99+' : $conv->unread_count }}
                                    </span>
                                @endif

                                {{-- Three-dot trigger — only visible on row hover --}}
                                <button type="button" @click.stop="rowMenuOpen = !rowMenuOpen"
                                    class="hidden group-hover:flex w-7 h-7 rounded-full items-center justify-center text-gray-500 hover:bg-gray-200 transition-colors flex-shrink-0"
                                    title="More options">
                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                                        <path
                                            d="M10 6a2 2 0 110-4 2 2 0 010 4zm0 6a2 2 0 110-4 2 2 0 010 4zm0 6a2 2 0 110-4 2 2 0 010 4z" />
                                    </svg>
                                </button>

                                {{-- Dropdown menu --}}
                                <div x-show="rowMenuOpen" x-cloak @click.stop
                                    x-transition:enter="transition ease-out duration-100"
                                    x-transition:enter-start="opacity-0 scale-95"
                                    x-transition:enter-end="opacity-100 scale-100"
                                    x-transition:leave="transition ease-in duration-75"
                                    x-transition:leave-start="opacity-100 scale-100"
                                    x-transition:leave-end="opacity-0 scale-95"
                                    class="absolute right-0 top-8 w-56 bg-white rounded-xl shadow-2xl border border-gray-100 overflow-hidden z-50 text-left"
                                    style="display:none;">



                                    {{-- Clear chat (deletes all messages, keeps conversation) --}}
                                    <button type="button"
                                        x-on:click="rowMenuOpen = false; $dispatch('open-clear-confirm', { id: {{ $conv->id }}, name: '{{ addslashes($conv->is_group ? $conv->group_name ?? 'this group' : $conv->contact?->name ?? ($conv->contact?->phone ?? 'this chat')) }}' })"
                                        class="w-full flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50 text-left transition-colors border-t border-gray-100">
                                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 13H5" />
                                        </svg>
                                        Clear chat
                                    </button>

                                    {{-- Delete chat (removes the conversation entirely) --}}
                                    <button type="button"
                                        x-on:click="rowMenuOpen = false; $dispatch('open-delete-confirm', { id: {{ $conv->id }}, name: '{{ addslashes($conv->is_group ? $conv->group_name ?? 'this group' : $conv->contact?->name ?? ($conv->contact?->phone ?? 'this chat')) }}' })"
                                        class="w-full flex items-center gap-3 px-4 py-2.5 text-sm text-red-600 hover:bg-red-50 text-left transition-colors border-t border-gray-100">
                                        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                        Delete chat
                                    </button>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="flex flex-col items-center justify-center h-40 text-gray-400">
                            <svg class="w-8 h-8 mb-2 text-gray-300" fill="none" stroke="currentColor"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                    d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
                            </svg>
                            <p class="text-sm">No conversations found</p>
                            @if ($search)
                                <p class="text-xs mt-1">No results for "{{ $search }}"</p>
                            @else
                                <p class="text-xs mt-1">Messages from customers will appear here</p>
                            @endif
                        </div>
                    @endforelse

                    @if (count($conversations) >= $conversationsCount)
                        <div class="py-3 flex justify-center text-[#00A884]">
                            <svg class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10"
                                    stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                        </div>
                    @endif
                </div>
            </div>

            {{-- ── DELETE CHAT CONFIRM MODAL ────────────────────────────── --}}
            <div x-data="{ open: false, convId: null, convName: '', deleting: false }"
                x-on:open-delete-confirm.window="open = true; convId = $event.detail.id; convName = $event.detail.name"
                x-show="open" x-transition style="display:none"
                class="fixed inset-0 z-[100] modal-fade-overlay flex items-center justify-center p-4">
                <div class="modal-glass-panel bg-[#202C33] rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden"
                    @click.outside="if (!deleting) open = false">

                    <div class="px-4 py-3 bg-[#075E54] text-white flex items-center justify-between">
                        <h3 class="font-bold text-sm flex items-center gap-2">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                            Delete Chat
                        </h3>
                        <button type="button" @click="if (!deleting) open = false" x-show="!deleting"
                            class="text-white/70 hover:text-white">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <div class="p-5">
                        <template x-if="!deleting">
                            <div>
                                <p class="text-sm text-[#E9EDEF] text-center leading-relaxed">
                                    Delete chat with <span class="font-bold text-red-400" x-text="convName"></span>?
                                    <br><span class="text-xs text-[#8696A0]">This removes the conversation from your
                                        inbox. This cant be undone.</span>
                                </p>
                                <div class="flex gap-2.5 mt-5">
                                    <button type="button" @click="open = false"
                                        class="flex-1 py-2.5 bg-[#2A3942] hover:bg-[#344049] text-[#E9EDEF] text-sm font-semibold rounded-xl transition-colors">
                                        Cancel
                                    </button>
                                    <button type="button"
                                        @click="deleting = true; $wire.deleteConversation(convId).then(() => { deleting = false; open = false; })"
                                        class="flex-1 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-bold rounded-xl transition-colors">
                                        Delete
                                    </button>
                                </div>
                            </div>
                        </template>
                        <template x-if="deleting">
                            <div class="flex flex-col items-center justify-center py-3 gap-3">
                                <svg class="w-8 h-8 animate-spin text-red-400" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10"
                                        stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                                </svg>
                                <p class="text-xs text-[#8696A0]">Deleting chat…</p>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            {{-- ── CLEAR CHAT CONFIRM MODAL ─────────────────────────────── --}}
            <div x-data="{ open: false, convId: null, convName: '', clearing: false }"
                x-on:open-clear-confirm.window="open = true; convId = $event.detail.id; convName = $event.detail.name"
                x-show="open" x-transition style="display:none"
                class="fixed inset-0 z-[100] modal-fade-overlay flex items-center justify-center p-4">
                <div class="modal-glass-panel bg-[#202C33] rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden"
                    @click.outside="if (!clearing) open = false">

                    <div class="px-4 py-3 bg-[#075E54] text-white flex items-center justify-between">
                        <h3 class="font-bold text-sm flex items-center gap-2">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 13H5" />
                            </svg>
                            Clear Chat
                        </h3>
                        <button type="button" @click="if (!clearing) open = false" x-show="!clearing"
                            class="text-white/70 hover:text-white">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <div class="p-5">
                        <template x-if="!clearing">
                            <div>
                                <p class="text-sm text-[#E9EDEF] text-center leading-relaxed">
                                    Clear all messages with <span class="font-bold text-red-400"
                                        x-text="convName"></span>?
                                    <br><span class="text-xs text-[#8696A0]">The chat stays in your inbox, but its
                                        messages will be permanently removed.</span>
                                </p>
                                <div class="flex gap-2.5 mt-5">
                                    <button type="button" @click="open = false"
                                        class="flex-1 py-2.5 bg-[#2A3942] hover:bg-[#344049] text-[#E9EDEF] text-sm font-semibold rounded-xl transition-colors">
                                        Cancel
                                    </button>
                                    <button type="button"
                                        @click="clearing = true; $wire.clearConversation(convId).then(() => { clearing = false; open = false; })"
                                        class="flex-1 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-bold rounded-xl transition-colors">
                                        Clear
                                    </button>
                                </div>
                            </div>
                        </template>
                        <template x-if="clearing">
                            <div class="flex flex-col items-center justify-center py-3 gap-3">
                                <svg class="w-8 h-8 animate-spin text-red-400" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10"
                                        stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                                </svg>
                                <p class="text-xs text-[#8696A0]">Clearing chat…</p>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
            {{-- ── DELETE MESSAGE FOR EVERYONE CONFIRM MODAL ───────────────
                Mirrors the Delete Chat / Clear Chat modals above: a fully
                self-contained Alpine component listening on a window event,
                so it works no matter where in the DOM the trigger button lives. --}}
            <div x-data="{ open: false, msgId: null, deleting: false }" x-on:open-delete-msg-confirm.window="open = true; msgId = $event.detail.id"
                x-show="open" x-transition style="display:none"
                class="fixed inset-0 z-[100] modal-fade-overlay flex items-center justify-center p-4">
                <div class="modal-glass-panel bg-[#202C33] rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden"
                    @click.outside="if (!deleting) open = false">

                    <div class="px-4 py-3 bg-[#075E54] text-white flex items-center justify-between">
                        <h3 class="font-bold text-sm flex items-center gap-2">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                            Delete Message
                        </h3>
                        <button type="button" @click="if (!deleting) open = false" x-show="!deleting"
                            class="text-white/70 hover:text-white">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <div class="p-5">
                        <template x-if="!deleting">
                            <div>
                                <p class="text-sm text-[#E9EDEF] text-center leading-relaxed">
                                    Delete this message <span class="font-bold text-red-400">for everyone</span>?
                                    <br><span class="text-xs text-[#8696A0]">It will be removed from the chat here and
                                        from the recipient's phone. This can't be undone.</span>
                                </p>
                                <div class="flex gap-2.5 mt-5">
                                    <button type="button" @click="open = false"
                                        class="flex-1 py-2.5 bg-[#2A3942] hover:bg-[#344049] text-[#E9EDEF] text-sm font-semibold rounded-xl transition-colors">
                                        Cancel
                                    </button>
                                    <button type="button"
                                        @click="deleting = true; $wire.deleteMessageForEveryone(msgId).then(() => { deleting = false; open = false; msgId = null; })"
                                        class="flex-1 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-bold rounded-xl transition-colors">
                                        Delete
                                    </button>
                                </div>
                            </div>
                        </template>
                        <template x-if="deleting">
                            <div class="flex flex-col items-center justify-center py-3 gap-3">
                                <svg class="w-8 h-8 animate-spin text-red-400" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10"
                                        stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                                </svg>
                                <p class="text-xs text-[#8696A0]">Deleting…</p>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            {{-- Skeleton loader — ALWAYS in DOM, shown purely by chatLoading, independent of server render --}}
            <div x-show="chatLoading" x-cloak class="flex-1 flex flex-col min-w-0 h-full relative bg-white">

                {{-- Fake green header --}}
                <div class="flex-shrink-0 h-[52px] bg-[#075E54] flex items-center px-4 gap-3">
                    <div class="w-9 h-9 rounded-full bg-white/20 animate-pulse"></div>
                    <div class="flex flex-col gap-1.5">
                        <div class="w-28 h-3 rounded bg-white/30 animate-pulse"></div>

                        <div class="w-16 h-2 rounded bg-white/20 animate-pulse"></div>
                    </div>
                </div>

                {{-- Fake messages --}}
                <div class="flex-1 bg-[#EAE6DF] px-4 py-4 flex flex-col justify-end gap-3 overflow-hidden">
                    <div class="flex items-end gap-2 max-w-[70%]">
                        <div class="w-48 h-9 rounded-lg rounded-bl-none bg-white animate-pulse shadow-sm"></div>
                    </div>
                    <div class="flex items-end gap-2 max-w-[70%] self-end">
                        <div class="w-56 h-9 rounded-lg rounded-br-none bg-[#D9FDD3] animate-pulse shadow-sm"></div>
                    </div>
                    <div class="flex items-end gap-2 max-w-[70%]">
                        <div class="w-36 h-9 rounded-lg rounded-bl-none bg-white animate-pulse shadow-sm"></div>
                    </div>
                    <div class="flex items-end gap-2 max-w-[70%] self-end">
                        <div class="w-44 h-16 rounded-lg rounded-br-none bg-[#D9FDD3] animate-pulse shadow-sm"></div>
                    </div>
                    <div class="flex items-end gap-2 max-w-[55%]">
                        <div class="w-32 h-9 rounded-lg rounded-bl-none bg-white animate-pulse shadow-sm"></div>
                    </div>
                    <div class="flex items-end gap-2 max-w-[65%] self-end">
                        <div class="w-52 h-9 rounded-lg rounded-br-none bg-[#D9FDD3] animate-pulse shadow-sm"></div>
                    </div>
                </div>

                {{-- Fake input bar --}}
                <div class="flex-shrink-0 h-14 bg-[#F0F2F5] flex items-center px-4 gap-3">
                    <div class="flex-1 h-9 rounded-full bg-white animate-pulse"></div>
                    <div class="w-9 h-9 rounded-full bg-[#00A884]/20 animate-pulse"></div>
                </div>
            </div>
            {{-- ══════════════════════════════════════════════════════════ --}}
            {{-- RIGHT PANEL — Active Chat                                  --}}
            {{-- ══════════════════════════════════════════════════════════ --}}
            @if ($activeConversation)
                <div class="flex-1 flex flex-row min-w-0 h-full relative" x-show="!chatLoading" wire:key="chat-panel"
                    x-data="{ isDragging: false, dragCounter: 0 }" @dragenter.prevent="dragCounter++; isDragging = true" @dragover.prevent
                    @dragleave.prevent="dragCounter--; if (dragCounter <= 0) { isDragging = false; dragCounter = 0 }"
                    @drop.prevent="isDragging = false; dragCounter = 0; routeDroppedFiles($event.dataTransfer.files)">
                    {{-- ── Drag-over overlay ── --}}
                    <div x-show="isDragging" x-cloak x-transition
                        class="absolute inset-0 z-[500] flex items-center justify-center pointer-events-none"
                        style="background: rgba(0,168,132,0.12); backdrop-filter: blur(1px);">
                        <div
                            class="border-2 border-dashed border-[#00A884] rounded-2xl bg-white/95 px-8 py-6 flex flex-col items-center gap-2 shadow-2xl">
                            <svg class="w-10 h-10 text-[#00A884]" fill="none" stroke="currentColor"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                    d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                            </svg>
                            <p class="text-sm font-bold text-gray-700">Drop files to send</p>
                            <p class="text-xs text-gray-400">Images, videos, audio & documents supported</p>
                        </div>
                    </div>

                    <div class="flex-1 flex flex-col min-w-0 h-full relative">

                        {{-- Chat Header --}}
                        <div
                            class="px-4 py-2.5 bg-[#075E54] text-white flex items-center justify-between flex-shrink-0 shadow-sm">
                            <div class="flex items-center space-x-3">
                                {{-- Mobile back button: visible only on small screens --}}
                                <button type="button"
                                    class="mobile-back-btn mr-1 p-1 rounded-full hover:bg-white/10 transition-colors md:hidden"
                                    aria-label="Back to conversations"
                                    @click="$wire.set('activeConversationId', null)">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M15 19l-7-7 7-7" />
                                    </svg>
                                </button>
                                {{-- Avatar: group icon vs contact initial --}}
                                @if ($activeConversation->is_group)
                                    <div
                                        class="w-9 h-9 rounded-full bg-white/20 flex items-center justify-center text-white">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>
                                    </div>
                                @else
                                    @php
                                        try {
                                            $_hdrAvatar = $activeConversation->contact?->avatar_url ?? null;
                                        } catch (\Exception $e) {
                                            $_hdrAvatar = null;
                                        }
                                        // Skip expired WhatsApp CDN URLs; force https for mixed-content fix
                                        if ($_hdrAvatar) {
                                            if (
                                                str_contains($_hdrAvatar, 'pps.whatsapp.net') ||
                                                str_contains($_hdrAvatar, 'pps.fwh')
                                            ) {
                                                $_hdrAvatar = null;
                                            } else {
                                                $_hdrAvatar = str_replace('http://', 'https://', $_hdrAvatar);
                                            }
                                        }
                                    @endphp
                                    @if ($_hdrAvatar)
                                        <img src="{{ $_hdrAvatar }}"
                                            alt="{{ substr($activeConversation->contact?->name ?? '?', 0, 1) }}"
                                            class="w-9 h-9 rounded-full object-cover"
                                            onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                        <div class="w-9 h-9 rounded-full bg-white/20 items-center justify-center font-bold uppercase text-sm"
                                            style="display:none;">
                                            {{ substr($activeConversation->contact?->name ?? ($activeConversation->contact?->phone ?? '?'), 0, 1) }}
                                        </div>
                                    @else
                                        <div
                                            class="w-9 h-9 rounded-full bg-white/20 flex items-center justify-center font-bold uppercase text-sm">
                                            {{ substr($activeConversation->contact?->name ?? ($activeConversation->contact?->phone ?? '?'), 0, 1) }}
                                        </div>
                                    @endif
                                @endif

                                <div>
                                    @if ($activeConversation->is_group)
                                        {{-- Group conversation header --}}
                                        <div class="font-semibold text-sm leading-tight flex items-center gap-1.5">
                                            {{ $activeConversation->group_name ?? preg_replace('/@.*$/', '', $activeConversation->group_jid ?? '') ?: 'Group' }}
                                            <span
                                                class="text-[9px] bg-white/20 px-1.5 py-0.5 rounded-full font-bold uppercase tracking-wider">Group</span>
                                        </div>
                                        <div class="text-[11px] text-green-200">
                                            {{ $activeConversation->group_jid ? preg_replace('/@.*$/', '', $activeConversation->group_jid) . '@g.us' : '' }}
                                            @if ($activeConversation->claimedBy)
                                                · Handled by {{ $activeConversation->claimedBy->name }}
                                            @endif
                                        </div>
                                    @else
                                        {{-- Individual conversation header --}}
                                        <div class="font-semibold text-sm leading-tight">
                                            {{ $activeConversation->contact?->name ?? 'Unknown' }}
                                        </div>
                                        <div class="text-[11px] text-green-200">
                                            {{ $activeConversation->contact?->phone ?? '' }}
                                            @if ($activeConversation->claimedBy)
                                                · Handled by {{ $activeConversation->claimedBy->name }}
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </div>

                            {{-- Action buttons --}}
                            <div class="flex items-center space-x-2">

                                {{-- Who else is viewing (presence) --}}
                                <div class="flex -space-x-1" title="Currently viewing">
                                    <template x-for="u in viewers" :key="u.id">
                                        <div class="w-6 h-6 rounded-full bg-blue-400 border-2 border-[#075E54] flex items-center justify-center text-[10px] text-white font-bold"
                                            :title="u.name" x-text="u.name.charAt(0)">
                                        </div>
                                    </template>
                                </div>

                                {{-- Typing --}}
                                <div x-show="typingText" x-transition class="text-xs text-green-200 italic"
                                    x-text="typingText" style="display:none"></div>

                                {{-- Internal note toggle --}}
                                <button type="button" @click="internalNote = !internalNote"
                                    title="Toggle internal note"
                                    :class="internalNote ? 'bg-yellow-400 text-gray-800' : 'hover:bg-white/10 text-white/70'"
                                    class="p-1.5 rounded-full transition-colors">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                    </svg>
                                </button>



                                {{-- Toggle Contact Details --}}
                                <button type="button" @click="showContactDetails = !showContactDetails"
                                    title="Contact Info"
                                    :class="showContactDetails ? 'bg-white/20' :
                                        'hover:bg-white/10 text-white/70 hover:text-white'"
                                    class="p-1.5 rounded-full transition-colors">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </button>


                            </div>
                        </div>

                        {{-- ── Message Thread ─────────────────────────────────────── --}}
                        <div id="chat-messages" wire:key="chat-thread-{{ $activeConversationId }}"
                            class="flex-1 overflow-y-auto p-4 space-y-1"
                            style="background: #efeae2 url('data:image/svg+xml,...') repeat"
                            x-on:scroll-to-bottom.window="$dispatch('_remove-optimistic'); scrollToBottom()">

                            @if (count($messages) >= $messagesCount)
                                <div class="flex justify-center my-4">
                                    <button wire:click="loadMoreMessages"
                                        class="bg-white/90 hover:bg-white text-gray-700 text-xs font-semibold px-4 py-1.5 rounded-full shadow-sm border border-gray-200 transition-colors">
                                        <span wire:loading.remove wire:target="loadMoreMessages">Load previous
                                            messages</span>
                                        <span wire:loading wire:target="loadMoreMessages">Loading...</span>
                                    </button>
                                </div>
                            @endif

                            @php
                                $prevDateUtc = null;

                                // Find the ID of the last inbound (customer) message so we know
                                // where to show the "mark unread" button.
                                $lastInboundId = collect($messages)->last(function ($m) {
                                    return $m->sender_id === null && empty(($m->meta_json ?? [])['from_phone']);
                                })?->id;

                                // Group consecutive image messages (same direction, no other message
                                // type interspersed) into WhatsApp-style albums. No media_group_id
                                // exists in the schema, so adjacency + direction is the grouping rule.
                                $renderItems = [];
                                $buffer = [];

                                $isMsgOutbound = function ($m) {
                                    return $m->sender_id !== null || !empty(($m->meta_json ?? [])['from_phone']);
                                };

                                $flushBuffer = function () use (&$buffer, &$renderItems) {
                                    if (empty($buffer)) {
                                        return;
                                    }
                                    if (count($buffer) === 1) {
                                        $renderItems[] = ['kind' => 'single', 'message' => $buffer[0]];
                                    } else {
                                        $renderItems[] = ['kind' => 'group', 'messages' => $buffer];
                                    }
                                    $buffer = [];
                                };

                                foreach ($messages as $m) {
                                    $groupable =
                                        $m->type === 'image' && $m->getPublicMediaUrl() && !$m->quoted_message_id;

                                    if ($groupable) {
                                        if (!empty($buffer) && $isMsgOutbound(end($buffer)) !== $isMsgOutbound($m)) {
                                            $flushBuffer();
                                        }
                                        $buffer[] = $m;
                                    } else {
                                        $flushBuffer();
                                        $renderItems[] = ['kind' => 'single', 'message' => $m];
                                    }
                                }
                                $flushBuffer();
                            @endphp

                            @forelse ($renderItems as $item)
                                @php
                                    $message = $item['kind'] === 'single' ? $item['message'] : end($item['messages']);
                                    $isOutbound = $isMsgOutbound($message);
                                    $currentDate = $message->created_at->format('Y-m-d');
                                @endphp

                                <div
                                    wire:key="item-{{ $activeConversationId }}-{{ $message->id }}-{{ $item['kind'] }}">
                                    {{-- Date Separator --}}
                                    @if ($currentDate !== $prevDateUtc)
                                        <div class="flex justify-center my-2">
                                            <span
                                                class="bg-[#e1f3fb] text-[#54656f] text-[10px] px-3 py-1 rounded-full uppercase shadow-sm font-bold">
                                                {{ $message->created_at->format('d M Y') }}
                                            </span>
                                        </div>
                                        @php $prevDateUtc = $currentDate; @endphp
                                    @endif

                                    @if ($item['kind'] === 'group')
                                        <div id="msg-{{ $message->id }}"
                                            wire:key="msg-group-{{ collect($item['messages'])->pluck('id')->implode('-') }}"
                                            class="flex {{ $isOutbound ? 'justify-end' : 'justify-start' }} my-1 items-end gap-1.5 group/msg msg-flash-target">
                                            @if ($isOutbound)
                                                <div
                                                    class="flex items-center gap-1 opacity-0 group-hover/msg:opacity-100 transition-opacity duration-150 mb-1">
                                                    <button type="button"
                                                        wire:click="startReply({{ $message->id }})" title="Reply"
                                                        class="flex-shrink-0 w-7 h-7 rounded-full flex items-center justify-center
                                                        text-gray-400 hover:text-[#00A884] hover:bg-white shadow-sm border border-transparent hover:border-gray-200">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                            viewBox="0 0 24 24" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                d="M9 5l-7 7 7 7M2 12h15a5 5 0 005-5V5" />
                                                        </svg>
                                                    </button>

                                                    {{-- Delete Menu --}}
                                                    <div x-data="{ menuOpen: false }" class="relative"
                                                        @click.outside="menuOpen = false">
                                                        <button type="button" @click="menuOpen = !menuOpen"
                                                            title="More options"
                                                            class="flex-shrink-0 w-7 h-7 rounded-full flex items-center justify-center text-gray-400 hover:text-gray-600 hover:bg-white shadow-sm border border-transparent hover:border-gray-200">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24" stroke-width="2">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    d="M19 9l-7 7-7-7" />
                                                            </svg>
                                                        </button>
                                                        <div x-show="menuOpen" x-cloak
                                                            class="absolute right-0 bottom-full mb-1 w-40 bg-white rounded-lg shadow-lg border border-gray-100 z-[60] text-sm overflow-hidden"
                                                            x-transition>
                                                            <button
                                                                wire:click="deleteMessageForMe({{ $message->id }})"
                                                                @click="menuOpen = false"
                                                                class="w-full text-left px-4 py-2 hover:bg-gray-50 text-gray-700">Delete
                                                                for me</button>
                                                            @if ($message->status !== 'revoked')
                                                                <button type="button"
                                                                    @click="menuOpen = false; $dispatch('open-delete-msg-confirm', { id: {{ $message->id }} })"
                                                                    class="w-full text-left px-4 py-2 hover:bg-gray-50 text-red-600">Delete
                                                                    for everyone</button>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                            @endif
                                            @include('livewire.partials.message-media-grid', [
                                                'messages' => $item['messages'],
                                                'isOutbound' => $isOutbound,
                                            ])

                                            @if (!$isOutbound)
                                                <div
                                                    class="flex items-center gap-1 opacity-0 group-hover/msg:opacity-100 transition-opacity duration-150 mb-1">
                                                    <button type="button"
                                                        wire:click="startReply({{ $message->id }})" title="Reply"
                                                        class="flex-shrink-0 w-7 h-7 rounded-full flex items-center justify-center
                                                        text-gray-400 hover:text-[#00A884] hover:bg-white shadow-sm border border-transparent hover:border-gray-200">
                                                        <svg class="w-4 h-4 scale-x-[-1]" fill="none"
                                                            stroke="currentColor" viewBox="0 0 24 24"
                                                            stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                d="M9 5l-7 7 7 7M2 12h15a5 5 0 005-5V5" />
                                                        </svg>
                                                    </button>

                                                    {{-- Delete Menu --}}
                                                    <div x-data="{ menuOpen: false }" class="relative"
                                                        @click.outside="menuOpen = false">
                                                        <button type="button" @click="menuOpen = !menuOpen"
                                                            title="More options"
                                                            class="flex-shrink-0 w-7 h-7 rounded-full flex items-center justify-center text-gray-400 hover:text-gray-600 hover:bg-white shadow-sm border border-transparent hover:border-gray-200">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24" stroke-width="2">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    d="M19 9l-7 7-7-7" />
                                                            </svg>
                                                        </button>
                                                        <div x-show="menuOpen" x-cloak
                                                            class="absolute left-0 bottom-full mb-1 w-40 bg-white rounded-lg shadow-lg border border-gray-100 z-[60] text-sm overflow-hidden"
                                                            x-transition>
                                                            <button
                                                                wire:click="deleteMessageForMe({{ $message->id }})"
                                                                @click="menuOpen = false"
                                                                class="w-full text-left px-4 py-2 hover:bg-gray-50 text-gray-700">Delete
                                                                for me</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                    @else
                                        {{-- Message Bubble Wrapper --}}
                                        {{-- justify-start = Left (Customer), justify-end = Right (You) --}}
                                        <div id="msg-{{ $message->id }}" wire:key="msg-{{ $message->id }}"
                                            class="flex {{ $isOutbound ? 'justify-end' : 'justify-start' }} my-1 group/msg items-end gap-1.5 msg-flash-target">

                                            {{-- Reply & Delete icons — appears on the LEFT of outbound (your) bubbles on hover --}}
                                            @if ($isOutbound && !$message->is_internal)
                                                <div
                                                    class="flex items-center gap-1 opacity-0 group-hover/msg:opacity-100 transition-opacity duration-150 mb-1">
                                                    <button type="button"
                                                        wire:click="startReply({{ $message->id }})" title="Reply"
                                                        class="flex-shrink-0 w-7 h-7 rounded-full flex items-center justify-center
                                                text-gray-400 hover:text-[#00A884] bg-white/0 hover:bg-white
                                                shadow-sm hover:shadow border border-transparent hover:border-gray-200">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                            viewBox="0 0 24 24" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                d="M9 5l-7 7 7 7M2 12h15a5 5 0 005-5V5" />
                                                        </svg>
                                                    </button>

                                                    {{-- Delete Menu --}}
                                                    <div x-data="{ menuOpen: false }" class="relative"
                                                        @click.outside="menuOpen = false">
                                                        <button type="button" @click="menuOpen = !menuOpen"
                                                            title="More options"
                                                            class="flex-shrink-0 w-7 h-7 rounded-full flex items-center justify-center text-gray-400 hover:text-gray-600 bg-white/0 hover:bg-white shadow-sm hover:shadow border border-transparent hover:border-gray-200">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24" stroke-width="2">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    d="M19 9l-7 7-7-7" />
                                                            </svg>
                                                        </button>
                                                        <div x-show="menuOpen" x-cloak
                                                            class="absolute right-0 bottom-full mb-1 w-40 bg-white rounded-lg shadow-lg border border-gray-100 z-[60] text-sm overflow-hidden"
                                                            x-transition>
                                                            <button
                                                                wire:click="deleteMessageForMe({{ $message->id }})"
                                                                @click="menuOpen = false"
                                                                class="w-full text-left px-4 py-2 hover:bg-gray-50 text-gray-700">Delete
                                                                for me</button>
                                                            @if ($message->status !== 'revoked')
                                                                <button type="button"
                                                                    @click="menuOpen = false; $dispatch('open-delete-msg-confirm', { id: {{ $message->id }} })"
                                                                    class="w-full text-left px-4 py-2 hover:bg-gray-50 text-red-600">Delete
                                                                    for everyone</button>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                            @endif

                                            <div
                                                class="max-w-[70%] {{ $isOutbound ? 'bg-[#d9fdd3] rounded-tr-none' : 'bg-white rounded-tl-none' }} rounded-lg px-3 py-2 shadow-sm relative">
                                                @if ($message->is_internal)
                                                    {{-- ── Internal note — centered system-style card ── --}}
                                                    <div class="flex justify-center my-2"
                                                        wire:key="msg-row-{{ $message->id }}">
                                                        <div
                                                            class="max-w-[80%] bg-amber-50 border border-amber-200 rounded-xl px-4 py-2.5 shadow-sm">
                                                            <div
                                                                class="flex items-center gap-1.5 text-[11px] font-bold text-amber-700 uppercase tracking-wide mb-1">
                                                                📝 Internal note
                                                            </div>
                                                            <p class="text-sm text-amber-900 whitespace-pre-wrap">
                                                                {{ $message->body }}</p>
                                                            <div class="flex items-center justify-end gap-1 mt-1">
                                                                @if ($message->sender)
                                                                    <span
                                                                        class="text-[10px] font-semibold text-amber-600">{{ $message->sender->name }}</span>
                                                                    <span class="text-amber-300">·</span>
                                                                @endif
                                                                <span class="text-[10px] text-amber-500 tz-msg-time"
                                                                    data-utc="{{ $message->created_at->utc()->toIso8601String() }}">
                                                                    {{ $message->created_at->utc()->format('g:i A') }}
                                                                </span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif
                                                {{-- Sender Name (For Groups) --}}
                                                @if ($activeConversation->is_group && !$isOutbound && $message->group_sender_name)
                                                    <p class="text-[10px] font-bold text-purple-600 mb-1">
                                                        {{ $message->group_sender_name }}</p>
                                                @endif

                                                {{-- Media --}}
                                                @if ($message->type !== 'text')
                                                    <div class="mb-1">@include('livewire.partials.message-media', [
                                                        'message' => $message,
                                                        'isOutbound' => $isOutbound,
                                                    ])</div>
                                                @endif

                                                {{-- Quoted message preview — shown when this message is a reply --}}

                                                @if ($message->quotedMessage)
                                                    <div onclick="jumpToMessage({{ $message->quotedMessage->id }})"
                                                        class="flex items-stretch gap-2 mb-1.5 rounded overflow-hidden cursor-pointer
                                                    {{ $isOutbound ? 'bg-black/[0.04]' : 'bg-black/[0.03]' }}">
                                                        <div
                                                            class="w-[3px] {{ $isOutbound ? 'bg-[#25D366]' : 'bg-[#53bdeb]' }} shrink-0">
                                                        </div>
                                                        <div class="py-1.5 pr-2.5 min-w-0 flex-1">
                                                            <p
                                                                class="text-[13px] font-medium {{ $isOutbound ? 'text-[#25D366]' : 'text-[#53bdeb]' }} leading-tight">
                                                                {{ $message->quotedMessage->sender_id ? $message->quotedMessage->sender?->name ?? 'You' : $activeConversation->contact?->name ?? 'Contact' }}
                                                            </p>
                                                            <p
                                                                class="text-[13px] text-gray-500 truncate leading-tight mt-0.5">
                                                                {{ $message->quotedMessage->type !== 'text' ? '📎 ' . ucfirst($message->quotedMessage->type) : \Illuminate\Support\Str::limit($message->quotedMessage->body, 60) }}
                                                            </p>
                                                        </div>
                                                    </div>
                                                @endif

                                                {{-- Body — skip for types that already render their own text inside message-media --}}
                                                @unless (in_array($message->type, ['document', 'location', 'contacts', 'poll', 'buttons', 'list', 'carousel']))
                                                    @if ($message->status === 'revoked')
                                                        <p
                                                            class="text-[13px] text-gray-500 italic flex items-center gap-1.5">
                                                            <svg class="w-4 h-4 opacity-75" fill="none"
                                                                stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                                                            </svg>
                                                            {{ str_replace('🚫 ', '', $message->body) }}
                                                        </p>
                                                    @else
                                                        <p class="text-sm text-gray-800">
                                                            {{ $message->body }}</p>
                                                    @endif
                                                @endunless

                                                {{-- Sender Name (For Groups)
                                    @if ($activeConversation->is_group && !$isOutbound && $message->group_sender_name)
                                        <p class="text-[10px] font-bold text-purple-600 mb-1">
                                            {{ $message->group_sender_name }}</p>
                                    @endif --}}

                                                {{-- Timestamp & Ticks --}}
                                                <div
                                                    class="text-[9px] text-gray-400 mt-1 flex items-center justify-end gap-1">
                                                    @if (!$isOutbound && $message->firstViewedBy)
                                                        <span class="text-[10px] text-gray-400">Seen by
                                                            {{ $message->firstViewedBy->name }} ·</span>
                                                    @endif

                                                    @if ($isOutbound)
                                                        <span class="text-[10px] font-bold text-green-700">
                                                            @if ($message->isSentFromPhone())
                                                                📱 Sent from phone
                                                            @elseif ($message->sender)
                                                                Sent by {{ $message->sender->name }}
                                                            @endif
                                                        </span>
                                                        <span class="text-gray-300">·</span>
                                                    @endif

                                                    <span class="text-[10px] text-gray-400 tz-msg-time"
                                                        data-utc="{{ $message->created_at->utc()->toIso8601String() }}">
                                                        {{ $message->created_at->utc()->format('g:i A') }}
                                                    </span>
                                                    @if ($isOutbound)
                                                        <span data-msg-tick="{{ $message->id }}">
                                                            @if ($message->status === 'read')
                                                                <span class="text-[#53bdeb]">✓✓</span>
                                                            @elseif($message->status === 'delivered')
                                                                <span class="text-gray-400">✓✓</span>
                                                            @else
                                                                <span class="text-gray-400">✓</span>
                                                            @endif
                                                        </span>
                                                    @endif
                                                </div>
                                            </div>

                                            {{-- Reply & Delete icons — appears on the RIGHT of inbound (customer) bubbles on hover --}}
                                            @if (!$isOutbound)
                                                <div
                                                    class="flex items-center gap-1 opacity-0 group-hover/msg:opacity-100 transition-opacity duration-150 mb-1">
                                                    <button type="button"
                                                        wire:click="startReply({{ $message->id }})" title="Reply"
                                                        class="flex-shrink-0 w-7 h-7 rounded-full flex items-center justify-center
                                                text-gray-400 hover:text-[#00A884] bg-white/0 hover:bg-white
                                                shadow-sm hover:shadow border border-transparent hover:border-gray-200">
                                                        <svg class="w-4 h-4 scale-x-[-1]" fill="none"
                                                            stroke="currentColor" viewBox="0 0 24 24"
                                                            stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                d="M9 5l-7 7 7 7M2 12h15a5 5 0 005-5V5" />
                                                        </svg>
                                                    </button>

                                                    {{-- Delete Menu --}}
                                                    <div x-data="{ menuOpen: false }" class="relative"
                                                        @click.outside="menuOpen = false">
                                                        <button type="button" @click="menuOpen = !menuOpen"
                                                            title="More options"
                                                            class="flex-shrink-0 w-7 h-7 rounded-full flex items-center justify-center text-gray-400 hover:text-gray-600 bg-white/0 hover:bg-white shadow-sm hover:shadow border border-transparent hover:border-gray-200">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24" stroke-width="2">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    d="M19 9l-7 7-7-7" />
                                                            </svg>
                                                        </button>
                                                        <div x-show="menuOpen" x-cloak
                                                            class="absolute left-0 bottom-full mb-1 w-40 bg-white rounded-lg shadow-lg border border-gray-100 z-[60] text-sm overflow-hidden"
                                                            x-transition>
                                                            <button
                                                                wire:click="deleteMessageForMe({{ $message->id }})"
                                                                @click="menuOpen = false"
                                                                class="w-full text-left px-4 py-2 hover:bg-gray-50 text-gray-700">Delete
                                                                for me</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endif

                                            {{-- ── Mark-as-unread button — only on the last received message ── --}}
                                            @if (!$isOutbound && $message->id === $lastInboundId)
                                                <button type="button"
                                                    wire:click="markConversationUnread({{ $activeConversation->id }})"
                                                    title="Mark this chat as unread"
                                                    class="opacity-0 group-hover/msg:opacity-100 transition-opacity duration-150
                                            flex-shrink-0 flex items-center gap-1 px-2.5 py-1 mb-0.5
                                            rounded-full bg-white shadow-md border border-gray-200
                                            text-[11px] font-semibold text-[#25D366] hover:bg-gray-50 hover:border-[#25D366]/40
                                            whitespace-nowrap">
                                                    <svg class="w-3 h-3 flex-shrink-0" fill="currentColor"
                                                        viewBox="0 0 20 20">
                                                        <circle cx="10" cy="10" r="6" />
                                                    </svg>
                                                    Mark unread
                                                </button>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @empty
                                <div class="text-center text-gray-400 pt-10">No messages yet.</div>
                            @endforelse
                        </div>
                        {{-- ── Edit Message Panel ─────────────────────────────────── --}}
                        <div x-data="{}" x-show="$wire.editingMessageId !== null" x-cloak
                            @edit-message-started.window="$nextTick(() => $refs.editTextarea?.focus())"
                            class="flex-shrink-0 border-t border-yellow-300 bg-yellow-50 px-4 py-3">
                            <div class="flex items-start gap-2">
                                <div class="flex-shrink-0 text-yellow-600 mt-1">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20"
                                        fill="currentColor">
                                        <path
                                            d="M13.586 3.586a2 2 0 112.828 2.828l-.793.793-2.828-2.828.793-.793zM11.379 5.793L3 14.172V17h2.828l8.38-8.379-2.83-2.828z" />
                                    </svg>
                                </div>
                                <div class="flex-1">
                                    <p class="text-xs font-semibold text-yellow-700 mb-1">Editing message</p>
                                    <textarea x-ref="editTextarea" wire:model="editingMessageBody" rows="2"
                                        class="w-full border border-yellow-400 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-yellow-400 resize-none"
                                        placeholder="Edit your message…" @keydown.meta.enter="$wire.saveEditMessage()"
                                        @keydown.ctrl.enter="$wire.saveEditMessage()" @keydown.escape="$wire.cancelEditMessage()"></textarea>
                                    <div class="flex justify-end gap-2 mt-2">
                                        <button wire:click="cancelEditMessage"
                                            class="px-3 py-1.5 text-xs rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-100 transition">
                                            Cancel <span class="text-gray-400 text-[10px]">(Esc)</span>
                                        </button>
                                        <button wire:click="saveEditMessage" wire:loading.attr="disabled"
                                            wire:target="saveEditMessage"
                                            class="px-3 py-1.5 text-xs rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 transition">
                                            <span wire:loading.remove wire:target="saveEditMessage">Save</span>
                                            <span wire:loading wire:target="saveEditMessage">Saving…</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- ── Message Input ──────────────────────────────────────── --}}
                        @if ($activeConversation->status === 'Open')
                            <div class="px-3 py-2 flex-shrink-0 relative"
                                :class="internalNote ? 'bg-yellow-50 border-t border-yellow-200' :
                                    'bg-[#202C33] border-t border-[#2A3942]'"
                                x-data="attachmentUI()" x-on:attachment-sent.window="clearAttachment()">

                                {{-- Internal note banner --}}
                                <div x-show="internalNote" x-cloak
                                    class="text-xs text-yellow-700 bg-yellow-100 rounded-t-lg px-3 py-1.5 -mb-1 border border-yellow-200 border-b-0 flex items-center gap-1.5">
                                    📝 <strong>Internal note</strong> — not sent to customer
                                </div>

                                {{-- ── ATTACHMENT POPUP MENU (opens upward like WhatsApp Web) ── --}}
                                <div x-show="attachMenuOpen" x-transition:enter="transition ease-out duration-200"
                                    x-transition:enter-start="opacity-0 translate-y-4 scale-95"
                                    x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                                    x-transition:leave="transition ease-in duration-150"
                                    x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                                    x-transition:leave-end="opacity-0 translate-y-4 scale-95"
                                    @click.outside="attachMenuOpen = false" x-ref="attachMenu"
                                    style="display:none; position:fixed; z-index:9999;" :style="attachMenuStyle">

                                    <div class="rounded-2xl shadow-2xl overflow-hidden border border-[#2A3942]/80"
                                        style="background:#1D282F; box-shadow:0 12px 48px rgba(0,0,0,0.7); width:220px;">

                                        {{-- Photos & Images --}}
                                        <button type="button"
                                            @click="triggerFileInput('gallery'); attachMenuOpen=false"
                                            class="w-full flex items-center gap-3 px-4 py-3 hover:bg-[#182229] transition-colors text-left border-b border-[#2A3942]/60">
                                            <div class="w-9 h-9 rounded-full flex-shrink-0 flex items-center justify-center"
                                                style="background:#7B68EE;">
                                                <svg style="width:18px;height:18px;color:#fff;" fill="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path
                                                        d="M21 19V5c0-1.1-.9-2-2-2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2zM8.5 13.5l2.5 3.01L14.5 12l4.5 6H5l3.5-4.5z" />
                                                </svg>
                                            </div>
                                            <div>
                                                <p class="text-[13px] font-semibold text-[#E9EDEF]">Photos & Images</p>
                                                <p class="text-[10px] text-[#8696A0] mt-0.5">JPG, PNG, WebP, GIF</p>
                                            </div>
                                        </button>

                                        {{-- Video --}}
                                        <button type="button"
                                            @click="triggerFileInput('video'); attachMenuOpen=false"
                                            class="w-full flex items-center gap-3 px-4 py-3 hover:bg-[#182229] transition-colors text-left border-b border-[#2A3942]/60">
                                            <div class="w-9 h-9 rounded-full flex-shrink-0 flex items-center justify-center"
                                                style="background:#E91E8C;">
                                                <svg style="width:18px;height:18px;color:#fff;" fill="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path
                                                        d="M17 10.5V7c0-.55-.45-1-1-1H4c-.55 0-1 .45-1 1v10c0 .55.45 1 1 1h12c.55 0 1-.45 1-1v-3.5l4 4v-11l-4 4z" />
                                                </svg>
                                            </div>
                                            <div>
                                                <p class="text-[13px] font-semibold text-[#E9EDEF]">Video</p>
                                                <p class="text-[10px] text-[#8696A0] mt-0.5">MP4, MOV, WebM</p>
                                            </div>
                                        </button>

                                        {{-- Audio --}}
                                        <button type="button"
                                            @click="triggerFileInput('audio'); attachMenuOpen=false"
                                            class="w-full flex items-center gap-3 px-4 py-3 hover:bg-[#182229] transition-colors text-left border-b border-[#2A3942]/60">
                                            <div class="w-9 h-9 rounded-full flex-shrink-0 flex items-center justify-center"
                                                style="background:#FF6B35;">
                                                <svg style="width:18px;height:18px;color:#fff;" fill="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path
                                                        d="M12 3v10.55c-.59-.34-1.27-.55-2-.55-2.21 0-4 1.79-4 4s1.79 4 4 4 4-1.79 4-4V7h4V3h-6z" />
                                                </svg>
                                            </div>
                                            <div>
                                                <p class="text-[13px] font-semibold text-[#E9EDEF]">Audio</p>
                                                <p class="text-[10px] text-[#8696A0] mt-0.5">MP3, OGG, AAC, WAV</p>
                                            </div>
                                        </button>

                                        {{-- Document --}}
                                        <button type="button"
                                            @click="triggerFileInput('document'); attachMenuOpen=false"
                                            class="w-full flex items-center gap-3 px-4 py-3 hover:bg-[#182229] transition-colors text-left border-b border-[#2A3942]/60">
                                            <div class="w-9 h-9 rounded-full flex-shrink-0 flex items-center justify-center"
                                                style="background:#0078D4;">
                                                <svg style="width:18px;height:18px;color:#fff;" fill="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path
                                                        d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z" />
                                                </svg>
                                            </div>
                                            <div>
                                                <p class="text-[13px] font-semibold text-[#E9EDEF]">Document</p>
                                                <p class="text-[10px] text-[#8696A0] mt-0.5">PDF, Word, Excel, ZIP</p>
                                            </div>
                                        </button>

                                        {{-- Camera --}}
                                        <button type="button"
                                            @click="triggerFileInput('camera'); attachMenuOpen=false"
                                            class="w-full flex items-center gap-3 px-4 py-3 hover:bg-[#182229] transition-colors text-left border-b border-[#2A3942]/60">
                                            <div class="w-9 h-9 rounded-full flex-shrink-0 flex items-center justify-center"
                                                style="background:#00A884;">
                                                <svg style="width:18px;height:18px;color:#fff;" fill="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path
                                                        d="M12 15.2c-1.77 0-3.2-1.43-3.2-3.2s1.43-3.2 3.2-3.2 3.2 1.43 3.2 3.2-1.43 3.2-3.2 3.2zM9 2L7.17 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2h-3.17L15 2H9z" />
                                                </svg>
                                            </div>
                                            <div>
                                                <p class="text-[13px] font-semibold text-[#E9EDEF]">Camera</p>
                                                <p class="text-[10px] text-[#8696A0] mt-0.5">Take a photo now</p>
                                            </div>
                                        </button>

                                        {{-- Contact --}}
                                        <button type="button" @click="openContactModal(); attachMenuOpen = false"
                                            class="w-full flex items-center gap-3 px-4 py-3 hover:bg-[#182229] transition-colors text-left border-b border-[#2A3942]/60">
                                            <div class="w-9 h-9 rounded-full flex-shrink-0 flex items-center justify-center"
                                                style="background:#25D366;">
                                                <svg style="width:18px;height:18px;color:#fff;" fill="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path
                                                        d="M20 0H4v2h16V0zm0 4H4v2h16V4zM0 8v16h24V8H0zm12 5a2 2 0 110-4 2 2 0 010 4zm4 6H8c0-2.21 1.79-4 4-4s4 1.79 4 4z" />
                                                </svg>
                                            </div>
                                            <div>
                                                <p class="text-[13px] font-semibold text-[#E9EDEF]">Contact</p>
                                                <p class="text-[10px] text-[#8696A0] mt-0.5">Share a contact card</p>
                                            </div>
                                        </button>

                                        {{-- Location --}}
                                        <button type="button"
                                            @click="locationModalOpen = true; attachMenuOpen = false"
                                            class="w-full flex items-center gap-3 px-4 py-3 hover:bg-[#182229] transition-colors text-left">
                                            <div class="w-9 h-9 rounded-full flex-shrink-0 flex items-center justify-center"
                                                style="background:#FF4757;">
                                                <svg style="width:18px;height:18px;color:#fff;" fill="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path
                                                        d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z" />
                                                </svg>
                                            </div>
                                            <div>
                                                <p class="text-[13px] font-semibold text-[#E9EDEF]">Location</p>
                                                <p class="text-[10px] text-[#8696A0] mt-0.5">Share your location</p>
                                            </div>
                                        </button>
                                    </div>

                                    {{-- Caret pointer --}}
                                    <div
                                        style="width:0;height:0;border-left:8px solid transparent;border-right:8px solid transparent;border-top:8px solid #1D282F;margin-left:16px;filter:drop-shadow(0 3px 3px rgba(0,0,0,0.4));">
                                    </div>
                                </div>



                                {{-- ── MEDIA PREVIEW MODAL ──────────────────────────────── --}}
                                <div x-show="previewOpen" x-cloak
                                    x-transition:enter="transition ease-out duration-300"
                                    x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                                    x-transition:leave="transition ease-in duration-200"
                                    x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                                    @keydown.escape.window="cancelPreview()"
                                    class="fixed inset-0 z-[200] modal-fade-overlay flex items-center justify-center p-5">
                                    <!-- Changed max-w-md to max-w-sm for a tighter look -->
                                    <div class="modal-glass-panel bg-[#202C33] rounded-2xl shadow-2xl overflow-hidden">
                                        {{-- Preview header (Reduced padding) --}}
                                        <div
                                            class="flex items-center justify-between px-3 py-2 bg-[#075E54] text-white rounded-t-2xl">
                                            <div class="flex items-center gap-2">
                                                <span x-text="previewFileIcon" class="text-lg"></span>
                                                <div>
                                                    <p class="text-xs font-semibold truncate max-w-[150px]"
                                                        x-text="previewFileName"></p>
                                                    <p class="text-[10px] text-green-200" x-text="previewFileSize">
                                                    </p>
                                                </div>
                                            </div>
                                            <button type="button" @click="cancelPreview()"
                                                class="text-white/70 hover:text-white p-1">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                </svg>
                                            </button>
                                        </div>
                                        {{-- Preview body --}}
                                        <div
                                            style="padding:1rem; max-height:320px; overflow-y:auto; display:flex; flex-direction:column; gap:10px; background:#202C33;">

                                            <template x-if="pendingFiles.length === 0">
                                                <p class="text-xs text-white/50 text-center py-6">No files selected</p>
                                            </template>

                                            <template x-for="f in pendingFiles" :key="f.id">
                                                <div class="relative rounded-xl overflow-hidden"
                                                    style="background:#2A3942; border:1px solid #3D5466;">

                                                    {{-- Remove button (top-right corner of every card) --}}
                                                    <button type="button" @click="removeQueuedFile(f.id)"
                                                        class="absolute top-1.5 right-1.5 z-10 w-6 h-6 rounded-full flex items-center justify-center text-white/70 hover:text-white transition-colors"
                                                        style="background:rgba(0,0,0,0.5);" title="Remove">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor"
                                                            viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                        </svg>
                                                    </button>

                                                    {{-- ── IMAGE preview ── --}}
                                                    <template x-if="f.type === 'image'">
                                                        <div
                                                            style="display:flex; align-items:center; gap:10px; padding:10px;">
                                                            <div
                                                                style="width:64px; height:64px; border-radius:10px; background:#1D282F; display:flex; align-items:center; justify-content:center; overflow:hidden; border:2px solid #3D5466; flex-shrink:0;">
                                                                <img :src="f.src"
                                                                    style="width:64px; height:64px; object-fit:cover;"
                                                                    alt="Preview">
                                                            </div>
                                                            <div class="flex-1 min-w-0">
                                                                <p class="text-sm font-semibold text-white truncate"
                                                                    x-text="f.name"></p>
                                                                <p class="text-[11px] text-[#8696A0] mt-0.5"
                                                                    x-text="f.sizeStr"></p>
                                                            </div>
                                                        </div>
                                                    </template>

                                                    {{-- ── VIDEO preview ── --}}
                                                    <template x-if="f.type === 'video'">
                                                        <div style="padding:10px;">
                                                            <div class="rounded-lg overflow-hidden w-full"
                                                                style="background:#000;">
                                                                <video :src="f.src" controls playsinline
                                                                    class="w-full block"
                                                                    style="max-height:140px; background:#000;"></video>
                                                            </div>
                                                            <div
                                                                class="flex items-center gap-2 text-[11px] text-white mt-1.5">
                                                                <span>🎬</span>
                                                                <span x-text="f.name"
                                                                    class="truncate max-w-[160px]"></span>
                                                                <span x-text="'· ' + f.sizeStr"
                                                                    class="flex-shrink-0 text-[#8696A0]"></span>
                                                            </div>
                                                        </div>
                                                    </template>

                                                    {{-- ── AUDIO preview ── --}}
                                                    <template x-if="f.type === 'audio'">
                                                        <div
                                                            style="padding:10px; display:flex; align-items:center; gap:10px;">
                                                            <div
                                                                class="w-10 h-10 rounded-full bg-[#1D282F] flex items-center justify-center flex-shrink-0">
                                                                <svg class="w-5 h-5 text-[#00A884]" fill="none"
                                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round"
                                                                        stroke-linejoin="round" stroke-width="2"
                                                                        d="M9 19V6l12-3v13M9 19c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zm12-3c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zM9 10l12-3" />
                                                                </svg>
                                                            </div>
                                                            <div class="flex-1 min-w-0">
                                                                <p class="text-sm font-semibold text-white truncate"
                                                                    x-text="f.name"></p>
                                                                <audio :src="f.src" controls
                                                                    class="w-full mt-1" style="height:32px;"></audio>
                                                            </div>
                                                        </div>
                                                    </template>

                                                    {{-- ── DOCUMENT preview ── --}}
                                                    <template x-if="f.type === 'document'">
                                                        <div class="flex items-center gap-3 px-3 py-3">
                                                            <div class="flex-shrink-0 relative"
                                                                style="width:36px; height:44px;">
                                                                <svg viewBox="0 0 40 48" fill="none"
                                                                    xmlns="http://www.w3.org/2000/svg"
                                                                    style="width:36px; height:44px;">
                                                                    <rect width="40" height="48"
                                                                        rx="6"
                                                                        :fill="f.icon === '📄' ? '#E53935' :
                                                                            f.icon === '📝' ? '#1565C0' :
                                                                            f.icon === '📊' ? '#2E7D32' :
                                                                            f.icon === '📑' ? '#E65100' :
                                                                            f.icon === '🗜️' ? '#6A1B9A' :
                                                                            f.icon === '📃' ? '#546E7A' :
                                                                            '#455A64'" />
                                                                    <path d="M28 0L40 12H28V0Z"
                                                                        fill="rgba(0,0,0,0.25)" />
                                                                    <rect x="8" y="20" width="24" height="2"
                                                                        rx="1" fill="rgba(255,255,255,0.5)" />
                                                                    <rect x="8" y="26" width="18" height="2"
                                                                        rx="1" fill="rgba(255,255,255,0.4)" />
                                                                    <rect x="8" y="32" width="20" height="2"
                                                                        rx="1" fill="rgba(255,255,255,0.3)" />
                                                                </svg>
                                                                <span
                                                                    class="absolute bottom-1 left-0 right-0 text-center text-white font-black leading-none"
                                                                    style="font-size:6.5px; letter-spacing:0.03em;"
                                                                    x-text="f.icon === '📄' ? 'PDF' :
                                    f.icon === '📝' ? 'DOC' :
                                    f.icon === '📊' ? 'XLS' :
                                    f.icon === '📑' ? 'PPT' :
                                    f.icon === '🗜️' ? 'ZIP' :
                                    f.icon === '📃' ? 'TXT' : 'FILE'"></span>
                                                            </div>
                                                            <div class="flex-1 min-w-0">
                                                                <p class="text-sm font-semibold text-white leading-snug"
                                                                    style="overflow:hidden; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; word-break:break-word;"
                                                                    x-text="f.name"></p>
                                                                <p class="text-[11px] text-[#8696A0] mt-0.5"
                                                                    x-text="f.sizeStr"></p>
                                                            </div>
                                                        </div>
                                                    </template>

                                                    {{-- ── Status footer (upload progress per file) ── --}}
                                                    <div class="flex items-center gap-1.5 px-3 pb-2.5 pt-0.5">
                                                        <span x-show="f.uploading"
                                                            class="flex items-center gap-1.5 text-[10px] font-semibold text-amber-300">
                                                            <svg class="w-3 h-3 animate-spin" fill="none"
                                                                viewBox="0 0 24 24">
                                                                <circle class="opacity-25" cx="12"
                                                                    cy="12" r="10" stroke="currentColor"
                                                                    stroke-width="4" />
                                                                <path class="opacity-75" fill="currentColor"
                                                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                                                            </svg>
                                                            Uploading…
                                                        </span>
                                                        <span x-show="f.ready"
                                                            class="flex items-center gap-1 text-[10px] font-semibold text-[#00A884]">
                                                            <svg class="w-3 h-3" fill="none" stroke="currentColor"
                                                                stroke-width="2.5" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    d="M5 13l4 4L19 7" />
                                                            </svg>
                                                            Ready
                                                        </span>
                                                        <span x-show="f.failed"
                                                            class="text-[10px] font-semibold text-red-400">Upload
                                                            failed</span>
                                                    </div>
                                                </div>
                                            </template>

                                            <p x-show="pendingFiles.length > 0"
                                                class="text-[11px] text-white/60 text-center pt-0.5">
                                                Add a caption below, then tap send — caption applies to the first file
                                                only.
                                            </p>
                                        </div>
                                        {{-- Caption input + send --}}
                                        <div
                                            style="padding: 0.875rem 1rem; background: #202C33; border-top: 1px solid #2A3942; border-radius: 0 0 1rem 1rem;">

                                            {{-- Status label row --}}
                                            <div class="flex items-center gap-1.5 mb-2.5 min-h-[18px]">

                                                {{-- Uploading --}}
                                                <div wire:loading wire:target="attachment"
                                                    class="flex items-center gap-1.5 text-[11px] font-semibold text-amber-300 bg-amber-400/10 border border-amber-400/20 rounded-full px-2.5 py-0.5">
                                                    <svg class="w-3 h-3 animate-spin" fill="none"
                                                        viewBox="0 0 24 24">
                                                        <circle class="opacity-25" cx="12" cy="12"
                                                            r="10" stroke="currentColor" stroke-width="4" />
                                                        <path class="opacity-75" fill="currentColor"
                                                            d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                                                    </svg>
                                                    Uploading file…
                                                </div>

                                                {{-- Preparing --}}
                                                <div x-show="pendingFile && !$wire.attachmentReady" x-cloak
                                                    class="flex items-center gap-1.5 text-[11px] font-semibold text-amber-300 bg-amber-400/10 border border-amber-400/20 rounded-full px-2.5 py-0.5"
                                                    style="display:none;">
                                                    <span
                                                        class="w-1.5 h-1.5 rounded-full bg-amber-300 animate-pulse"></span>
                                                    Preparing…
                                                </div>

                                                {{-- Ready --}}
                                                <div x-show="$wire.attachmentReady && pendingFile" x-cloak
                                                    class="flex items-center gap-1.5 text-[11px] font-semibold text-[#00A884] bg-[#00A884]/10 border border-[#00A884]/25 rounded-full px-2.5 py-0.5"
                                                    style="display:none;">
                                                    <svg class="w-3 h-3" fill="none" stroke="currentColor"
                                                        stroke-width="2.5" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            d="M5 13l4 4L19 7" />
                                                    </svg>
                                                    Ready — tap send
                                                </div>

                                                {{-- Sending --}}
                                                <div wire:loading wire:target="sendAttachment"
                                                    class="flex items-center gap-1.5 text-[11px] font-semibold text-blue-300 bg-blue-400/10 border border-blue-400/20 rounded-full px-2.5 py-0.5">
                                                    <svg class="w-3 h-3 animate-spin" fill="none"
                                                        viewBox="0 0 24 24">
                                                        <circle class="opacity-25" cx="12" cy="12"
                                                            r="10" stroke="currentColor" stroke-width="4" />
                                                        <path class="opacity-75" fill="currentColor"
                                                            d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                                                    </svg>
                                                    Sending…
                                                </div>

                                                {{-- Dot + label when idle --}}
                                                <div wire:loading.remove wire:target="attachment, sendAttachment"
                                                    x-show="!pendingFile || $wire.attachmentReady"
                                                    class="flex items-center gap-1.5 text-[11px] text-white font-semibold text-[#8696A0] uppercase tracking-wide">
                                                    <span class="w-1.5 h-1.5 rounded-full"
                                                        :class="$wire.attachmentReady ? 'bg-[#00A884]' : 'bg-[#3D5466]'"></span>
                                                    Caption (optional)
                                                </div>

                                            </div>

                                            {{-- Input row --}}
                                            <div class="flex items-end gap-2.5">

                                                {{-- Textarea --}}
                                                <div
                                                    class="flex-1 bg-[#2A3942] rounded-xl transition-all duration-200">
                                                    <textarea wire:model.defer="messageBody" rows="1"
                                                        @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); safeSendAttachment() }"
                                                        class="w-full bg-transparent text-sm resize-none max-h-20 text-white leading-5" placeholder="Add a caption…"
                                                        style="field-sizing: content; outline: 1px solid rgba(255,255,255,0.2) !important; box-shadow: none !important; border: none !important; border-radius: 10px; padding: 8px 12px;">
                            
                                                    </textarea>
                                                </div>

                                                {{-- Hidden Livewire file input --}}
                                                <input type="file" wire:model="attachment" class="hidden"
                                                    x-ref="livewireFileInput"
                                                    accept="image/jpeg,image/png,image/webp,video/mp4,video/3gpp,video/quicktime,video/webm,video/x-msvideo,audio/ogg,audio/mpeg,audio/aac,audio/mp4,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-powerpoint,application/vnd.openxmlformats-officedocument.presentationml.presentation,text/plain,application/zip,application/x-zip-compressed">

                                                {{-- Send button --}}
                                                <a href="javascript:void(0)" role="button"
                                                    @click.prevent="safeSendAttachment()"
                                                    wire:loading.attr="disabled"
                                                    wire:target="attachment, sendAttachment"
                                                    class="w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 transition-all duration-200 shadow-sm select-none cursor-pointer active:scale-95 relative z-50"
                                                    :class="{
                                                        'bg-[#00A884] hover:bg-[#06CF9C]': $wire.attachmentReady,
                                                        'bg-[#2A3942] cursor-not-allowed': !$wire.attachmentReady &&
                                                            pendingFile !== null,
                                                        'opacity-60 pointer-events-none': !$wire.attachmentReady &&
                                                            pendingFile !== null
                                                    }">

                                                    {{-- Spinner --}}
                                                    <span wire:loading wire:target="attachment, sendAttachment">
                                                        <svg class="w-5 h-5 text-[#8696A0] animate-spin"
                                                            fill="none" viewBox="0 0 24 24">
                                                            <circle class="opacity-25" cx="12"
                                                                cy="12" r="10" stroke="currentColor"
                                                                stroke-width="4" />
                                                            <path class="opacity-75" fill="currentColor"
                                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
                                                        </svg>
                                                    </span>

                                                    {{-- Send icon --}}
                                                    <span wire:loading.remove
                                                        wire:target="attachment, sendAttachment">
                                                        <svg class="w-5 h-5 rotate-90"
                                                            :class="$wire.attachmentReady ? 'text-white' : 'text-[#3D5466]'"
                                                            fill="none" stroke="currentColor" stroke-width="2"
                                                            viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                                                        </svg>
                                                    </span>

                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>


                                {{-- ── CONTACT SHARE MODAL ──────────────────────────────── --}}
                                {{-- ── CONTACT MODAL (tabbed: WA contacts + manual) ────────── --}}
                                <div x-show="contactModalOpen" x-transition style="display:none"
                                    class="fixed inset-0 z-[100] modal-fade-overlay flex items-center justify-center p-4">
                                    <div class="modal-glass-panel bg-[#202C33] rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden flex flex-col"
                                        style="max-height:90vh;">

                                        {{-- Header --}}
                                        <div
                                            class="px-4 py-3 bg-[#075E54] text-white flex items-center justify-between flex-shrink-0">
                                            <h3 class="font-bold text-sm flex items-center gap-2">
                                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                                                    <path
                                                        d="M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm-8 2.75c1.24 0 2.25 1.01 2.25 2.25S13.24 11.25 12 11.25 9.75 10.24 9.75 9 10.76 6.75 12 6.75zM17 17H7v-.75c0-1.67 3.33-2.5 5-2.5s5 .83 5 2.5V17z" />
                                                </svg>
                                                Share Contact
                                            </h3>
                                            <button type="button" @click="contactModalOpen=false"
                                                class="text-white/70 hover:text-white">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                </svg>
                                            </button>
                                        </div>

                                        {{-- Tabs --}}
                                        <div class="flex border-b border-[#2A3942] flex-shrink-0">
                                            <button type="button" @click="contactTab = 'wa'"
                                                :class="contactTab === 'wa'
                                                    ?
                                                    'border-b-2 border-[#00A884] text-[#00A884]' :
                                                    'text-[#8696A0] hover:text-[#E9EDEF]'"
                                                class="flex-1 py-2.5 text-xs font-bold uppercase tracking-wider transition-colors flex items-center justify-center gap-1.5">
                                                <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24">
                                                    <path
                                                        d="M17.498 14.382c-.301-.15-1.767-.867-2.04-.966-.273-.101-.473-.15-.673.15-.197.295-.771.964-.944 1.162-.175.195-.349.21-.646.075-.3-.15-1.263-.465-2.403-1.485-.888-.795-1.484-1.77-1.66-2.07-.174-.3-.019-.465.13-.615.136-.135.301-.345.451-.523.146-.181.194-.301.297-.496.1-.21.049-.375-.025-.524-.075-.15-.672-1.62-.922-2.206-.24-.584-.487-.51-.672-.51-.172-.015-.371-.015-.571-.015-.2 0-.523.074-.797.359-.273.3-1.045 1.02-1.045 2.475s1.07 2.865 1.219 3.075c.149.195 2.105 3.195 5.1 4.485.714.3 1.27.48 1.704.629.714.227 1.365.195 1.88.121.574-.091 1.767-.721 2.016-1.426.255-.705.255-1.29.18-1.425-.074-.135-.27-.21-.57-.345z" />
                                                    <path
                                                        d="M20.52 3.449C12.831-3.984.106 1.407.101 11.893c0 2.096.549 4.14 1.595 5.945L0 24l6.335-1.652c1.746.943 3.71 1.444 5.71 1.447h.006c9.677 0 15.85-10.626 11.469-18.346zM12.055 21.785h-.004c-1.774 0-3.513-.477-5.031-1.378l-.361-.214-3.741.975.998-3.648-.235-.374c-.99-1.574-1.512-3.393-1.511-5.26.002-5.45 4.436-9.884 9.889-9.884 2.64.001 5.122 1.03 6.988 2.898 1.866 1.867 2.893 4.35 2.892 6.993-.003 5.452-4.437 9.892-9.884 9.892z" />
                                                </svg>
                                                WA Contacts
                                            </button>
                                            <button type="button" @click="contactTab = 'manual'"
                                                :class="contactTab === 'manual'
                                                    ?
                                                    'border-b-2 border-[#00A884] text-[#00A884]' :
                                                    'text-[#8696A0] hover:text-[#E9EDEF]'"
                                                class="flex-1 py-2.5 text-xs font-bold uppercase tracking-wider transition-colors flex items-center justify-center gap-1.5">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                </svg>
                                                Manual Entry
                                            </button>
                                        </div>

                                        {{-- ── TAB: WhatsApp Contacts ── --}}
                                        <div x-show="contactTab === 'wa'" class="flex flex-col overflow-hidden"
                                            style="min-height:0;">

                                            {{-- Search + Refresh bar --}}
                                            <div class="px-3 pt-3 pb-2 flex gap-2 flex-shrink-0">
                                                <div
                                                    class="flex-1 flex items-center gap-2 px-3 py-1.5 bg-[#2A3942] rounded-xl border border-[#3D5466] focus-within:border-[#00A884] transition-all">
                                                    <svg class="w-3.5 h-3.5 text-[#8696A0] flex-shrink-0"
                                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2"
                                                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                                    </svg>
                                                    <input type="text" x-model="waContactSearch"
                                                        placeholder="Search contacts…"
                                                        class="flex-1 bg-transparent text-xs outline-none text-[#E9EDEF] placeholder-[#8696A0]">
                                                    <button x-show="waContactSearch" @click="waContactSearch=''"
                                                        type="button" class="text-[#8696A0] hover:text-[#E9EDEF]">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor"
                                                            viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                        </svg>
                                                    </button>
                                                </div>
                                                <button type="button" @click="loadWaContacts()"
                                                    :disabled="waContactsLoading"
                                                    class="px-2.5 py-1.5 bg-[#2A3942] rounded-xl border border-[#3D5466] hover:border-[#00A884] transition-all text-[#8696A0] hover:text-[#00A884] disabled:opacity-50"
                                                    title="Refresh contacts">
                                                    <svg class="w-3.5 h-3.5"
                                                        :class="waContactsLoading ? 'animate-spin' : ''"
                                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2"
                                                            d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                                    </svg>
                                                </button>
                                            </div>

                                            {{-- Contact list --}}
                                            <div class="overflow-y-auto flex-1 px-2 pb-2"
                                                style="min-height:0; max-height:320px;">

                                                {{-- Loading state --}}
                                                <div x-show="waContactsLoading"
                                                    class="flex flex-col items-center justify-center py-10 gap-2">
                                                    <svg class="w-6 h-6 text-[#00A884] animate-spin" fill="none"
                                                        viewBox="0 0 24 24">
                                                        <circle class="opacity-25" cx="12" cy="12"
                                                            r="10" stroke="currentColor" stroke-width="4" />
                                                        <path class="opacity-75" fill="currentColor"
                                                            d="M4 12a8 8 0 018-8v8H4z" />
                                                    </svg>
                                                    <p class="text-xs text-[#8696A0]">Loading contacts…</p>
                                                </div>

                                                {{-- Error state --}}
                                                <div x-show="!waContactsLoading && waContactsError"
                                                    class="flex flex-col items-center justify-center py-8 gap-2 px-4 text-center">
                                                    <svg class="w-8 h-8 text-red-400" fill="none"
                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="1.5"
                                                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                                    </svg>
                                                    <p class="text-xs text-red-400" x-text="waContactsError"></p>
                                                    <button @click="loadWaContacts()" type="button"
                                                        class="mt-1 text-xs text-[#00A884] hover:underline">Try
                                                        again</button>
                                                </div>

                                                {{-- Empty state --}}
                                                <div x-show="!waContactsLoading && !waContactsError && filteredWaContacts.length === 0"
                                                    class="flex flex-col items-center justify-center py-8 gap-2">
                                                    <svg class="w-8 h-8 text-[#3D5466]" fill="currentColor"
                                                        viewBox="0 0 24 24">
                                                        <path
                                                            d="M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm-8 2.75c1.24 0 2.25 1.01 2.25 2.25S13.24 11.25 12 11.25 9.75 10.24 9.75 9 10.76 6.75 12 6.75zM17 17H7v-.75c0-1.67 3.33-2.5 5-2.5s5 .83 5 2.5V17z" />
                                                    </svg>
                                                    <p class="text-xs text-[#8696A0]"
                                                        x-text="waContactSearch ? 'No contacts match your search' : 'No contacts found'">
                                                    </p>
                                                </div>

                                                {{-- Contacts list (chunked — 40 at a time, loads more on scroll) --}}
                                                <div x-ref="waContactList"
                                                    @scroll="waContactsLoadMore($refs.waContactList)"
                                                    style="max-height:320px;overflow-y:auto;">
                                                    <template x-for="c in waContactsVisible" :key="c.id">
                                                        <button type="button" @click="sendWaContact(c)"
                                                            class="w-full flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-[#2A3942] transition-colors text-left group">
                                                            {{-- Avatar --}}
                                                            <div class="w-9 h-9 rounded-full bg-[#075E54] flex items-center justify-center flex-shrink-0 text-white font-bold text-sm select-none"
                                                                x-text="(c.name || c.phone || '?')[0].toUpperCase()">
                                                            </div>
                                                            {{-- Info --}}
                                                            <div class="flex-1 min-w-0">
                                                                <p class="text-sm font-semibold text-[#E9EDEF] truncate leading-tight"
                                                                    x-text="c.name || 'Unknown'"></p>
                                                                <p class="text-[11px] text-[#8696A0] truncate mt-0.5"
                                                                    x-text="'+' + c.phone"></p>
                                                            </div>
                                                            {{-- Send arrow --}}
                                                            <svg class="w-4 h-4 text-[#3D5466] group-hover:text-[#00A884] transition-colors flex-shrink-0"
                                                                fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                                                            </svg>
                                                        </button>
                                                    </template>
                                                    {{-- Load-more hint --}}
                                                    <div x-show="waContactsVisible.length < filteredWaContacts.length"
                                                        class="py-2 text-center text-[10px] text-[#8696A0]">
                                                        Scroll for more…
                                                    </div>
                                                </div>
                                            </div>

                                            {{-- Footer count --}}
                                            <div x-show="!waContactsLoading && !waContactsError && waContacts.length > 0"
                                                class="px-4 py-2 border-t border-[#2A3942] flex-shrink-0">
                                                <p class="text-[10px] text-[#8696A0] text-center"
                                                    x-text="waContactsVisible.length + ' of ' + filteredWaContacts.length + (waContactSearch ? ' matching' : '') + ' contacts (' + waContacts.length + ' total)'">
                                                </p>
                                            </div>
                                        </div>

                                        {{-- ── TAB: Manual Entry ── --}}
                                        <div x-show="contactTab === 'manual'" class="p-5 space-y-3 overflow-y-auto">
                                            <div>
                                                <label
                                                    class="text-xs font-bold text-[#8696A0] uppercase tracking-wider mb-1.5 block">First
                                                    Name *</label>
                                                <input type="text" x-model="contactFirstName"
                                                    placeholder="First name"
                                                    class="w-full px-3 py-2 bg-[#2A3942] border border-[#3D5466] rounded-xl text-sm outline-none focus:border-[#00A884] transition-all text-[#E9EDEF] placeholder-[#8696A0]">
                                            </div>
                                            <div>
                                                <label
                                                    class="text-xs font-bold text-[#8696A0] uppercase tracking-wider mb-1.5 block">Last
                                                    Name</label>
                                                <input type="text" x-model="contactLastName"
                                                    placeholder="Last name (optional)"
                                                    class="w-full px-3 py-2 bg-[#2A3942] border border-[#3D5466] rounded-xl text-sm outline-none focus:border-[#00A884] transition-all text-[#E9EDEF] placeholder-[#8696A0]">
                                            </div>
                                            <div>
                                                <label
                                                    class="text-xs font-bold text-[#8696A0] uppercase tracking-wider mb-1.5 block">Phone
                                                    Number</label>
                                                <div
                                                    class="flex rounded-xl overflow-hidden border border-[#3D5466] bg-[#2A3942] focus-within:border-[#00A884] transition-all">
                                                    <div
                                                        class="flex items-center gap-0.5 pl-3 pr-1 border-r border-[#3D5466] flex-shrink-0">
                                                        <span class="text-sm text-[#8696A0] select-none">🇮🇳</span>
                                                        <input type="text" x-model="contactCode"
                                                            @input="syncContactPhone()"
                                                            @keydown="guardContactCode($event)" maxlength="5"
                                                            aria-label="Country code"
                                                            class="w-[44px] bg-transparent text-sm font-semibold text-[#E9EDEF] outline-none text-center py-2">
                                                    </div>
                                                    <input type="text" x-model="contactPhoneLocal"
                                                        @input="syncContactPhone()"
                                                        @paste="handleContactPaste($event)" maxlength="15"
                                                        placeholder="98765 43210" aria-label="Phone number"
                                                        class="flex-1 px-3 py-2 bg-transparent text-sm outline-none text-[#E9EDEF] placeholder-[#8696A0] min-w-0">
                                                </div>
                                            </div>
                                            <div>
                                                <label
                                                    class="text-xs font-bold text-[#8696A0] uppercase tracking-wider mb-1.5 block">Email</label>
                                                <input type="email" x-model="contactEmail"
                                                    placeholder="email@example.com (optional)"
                                                    class="w-full px-3 py-2 bg-[#2A3942] border border-[#3D5466] rounded-xl text-sm outline-none focus:border-[#00A884] transition-all text-[#E9EDEF] placeholder-[#8696A0]">
                                            </div>
                                            <button type="button" @click="sendContactCard()"
                                                class="w-full py-2.5 bg-[#00A884] hover:bg-[#06CF9C] text-white text-sm font-bold rounded-xl transition-colors mt-2">
                                                Send Contact Card
                                            </button>
                                        </div>

                                    </div>
                                </div>

                                {{-- ── LOCATION MODAL ──────────────────────────────────────── --}}
                                <div x-show="locationModalOpen" x-transition style="display:none"
                                    class="fixed inset-0 z-[100] modal-fade-overlay flex items-center justify-center p-4">
                                    <div
                                        class="modal-glass-panel bg-[#202C33] rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden">

                                        {{-- Header --}}
                                        <div
                                            class="px-4 py-3 bg-[#075E54] text-white flex items-center justify-between">
                                            <h3 class="font-bold text-sm flex items-center gap-2">
                                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                                                    <path
                                                        d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z" />
                                                </svg>
                                                Share Location
                                            </h3>
                                            <button type="button" @click="locationModalOpen=false"
                                                class="text-white/70 hover:text-white">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                </svg>
                                            </button>
                                        </div>

                                        <div class="p-4 space-y-3">

                                            {{-- GPS Button --}}
                                            <button type="button" @click="detectLocation()"
                                                class="w-full py-2.5 bg-[#00A884]/10 hover:bg-[#00A884]/20 border border-[#00A884]/30 text-[#00A884] text-sm font-semibold rounded-xl flex items-center justify-center gap-2 transition-colors">
                                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                                                    <path
                                                        d="M12 8c-2.21 0-4 1.79-4 4s1.79 4 4 4 4-1.79 4-4-1.79-4-4-4zm8.94 3A8.994 8.994 0 0013 3.06V1h-2v2.06A8.994 8.994 0 003.06 11H1v2h2.06A8.994 8.994 0 0011 20.94V23h2v-2.06A8.994 8.994 0 0020.94 13H23v-2h-2.06zM12 19c-3.87 0-7-3.13-7-7s3.13-7 7-7 7 3.13 7 7-3.13 7-7 7z" />
                                                </svg>
                                                <span
                                                    x-text="locationLat ? 'Re-detect My Location' : 'Use My Current Location'"></span>
                                            </button>

                                            {{-- Divider --}}
                                            <div class="flex items-center gap-2">
                                                <div class="flex-1 h-px bg-[#3D5466]"></div>
                                                <span class="text-[11px] text-[#8696A0]">or enter manually</span>
                                                <div class="flex-1 h-px bg-[#3D5466]"></div>
                                            </div>

                                            {{-- Manual lat/lng inputs --}}
                                            <div class="grid grid-cols-2 gap-2">
                                                <div>
                                                    <label
                                                        class="text-[10px] font-bold text-[#8696A0] uppercase tracking-wider mb-1 block">Latitude</label>
                                                    <input type="number" step="any" x-model="locationLat"
                                                        placeholder="e.g. 23.0225"
                                                        class="w-full px-3 py-2 bg-[#2A3942] border border-[#3D5466] rounded-xl text-sm outline-none focus:border-[#00A884] transition-all text-[#E9EDEF] placeholder-[#8696A0]">
                                                </div>
                                                <div>
                                                    <label
                                                        class="text-[10px] font-bold text-[#8696A0] uppercase tracking-wider mb-1 block">Longitude</label>
                                                    <input type="number" step="any" x-model="locationLng"
                                                        placeholder="e.g. 72.5714"
                                                        class="w-full px-3 py-2 bg-[#2A3942] border border-[#3D5466] rounded-xl text-sm outline-none focus:border-[#00A884] transition-all text-[#E9EDEF] placeholder-[#8696A0]">
                                                </div>
                                            </div>

                                            {{-- Name & Address --}}
                                            <div>
                                                <label
                                                    class="text-[10px] font-bold text-[#8696A0] uppercase tracking-wider mb-1 block">Place
                                                    Name <span
                                                        class="text-[#8696A0] font-normal">(optional)</span></label>
                                                <input type="text" x-model="locationName"
                                                    placeholder="e.g. Ahmedabad Office"
                                                    class="w-full px-3 py-2 bg-[#2A3942] border border-[#3D5466] rounded-xl text-sm outline-none focus:border-[#00A884] transition-all text-[#E9EDEF] placeholder-[#8696A0]">
                                            </div>
                                            <div>
                                                <label
                                                    class="text-[10px] font-bold text-[#8696A0] uppercase tracking-wider mb-1 block">Address
                                                    <span class="text-[#8696A0] font-normal">(optional)</span></label>
                                                <input type="text" x-model="locationAddress"
                                                    placeholder="e.g. SG Highway, Ahmedabad"
                                                    class="w-full px-3 py-2 bg-[#2A3942] border border-[#3D5466] rounded-xl text-sm outline-none focus:border-[#00A884] transition-all text-[#E9EDEF] placeholder-[#8696A0]">
                                            </div>

                                            {{-- Map preview --}}
                                            <div x-show="locationLat && locationLng"
                                                class="rounded-xl overflow-hidden border border-[#3D5466]"
                                                style="height:150px;">
                                                <iframe
                                                    x-bind:src="locationLat && locationLng ?
                                                        `https://maps.google.com/maps?q=${locationLat},${locationLng}&z=15&output=embed` :
                                                        ''"
                                                    width="100%" height="150" style="border:0;"
                                                    loading="lazy">
                                                </iframe>
                                            </div>

                                            {{-- Coords display --}}
                                            <p x-show="locationLat && locationLng"
                                                class="text-[11px] text-[#8696A0] text-center"
                                                x-text="'📍 ' + parseFloat(locationLat).toFixed(6) + ', ' + parseFloat(locationLng).toFixed(6)">
                                            </p>

                                            {{-- Send button --}}
                                            <button type="button" @click="sendLocationMessage()"
                                                :disabled="!locationLat || !locationLng"
                                                :class="locationLat && locationLng ?
                                                    'bg-[#00A884] hover:bg-[#06CF9C] text-white' :
                                                    'bg-[#2A3942] text-[#8696A0] cursor-not-allowed'"
                                                class="w-full py-2.5 text-sm font-bold rounded-xl transition-colors">
                                                Send Location
                                            </button>

                                        </div>
                                    </div>
                                </div>

                                {{-- ── POLL MODAL ───────────────────────────────────────── --}}
                                <div x-show="pollModalOpen" x-transition style="display:none"
                                    class="fixed inset-0 z-[100] modal-fade-overlay flex items-center justify-center p-4">
                                    <div
                                        class="modal-glass-panel bg-[#202C33] rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden">
                                        <div
                                            class="px-4 py-3 bg-[#075E54] text-white flex items-center justify-between">
                                            <h3 class="font-bold text-sm flex items-center gap-2">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                                </svg>
                                                Create Poll
                                            </h3>
                                            <button type="button" @click="pollModalOpen=false"
                                                class="text-white/70 hover:text-white">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                </svg>
                                            </button>
                                        </div>
                                        <div class="p-5 space-y-4">
                                            <div>
                                                <label
                                                    class="text-xs font-bold text-[#8696A0] uppercase tracking-wider mb-1.5 block">Question</label>
                                                <input type="text" x-model="pollQuestion"
                                                    placeholder="Ask a question..."
                                                    class="w-full px-3 py-2 bg-[#2A3942] border border-[#3D5466] rounded-xl text-sm outline-none focus:border-[#00A884] transition-all text-[#E9EDEF] placeholder-[#8696A0]">
                                            </div>
                                            <div>
                                                <label
                                                    class="text-xs font-bold text-[#8696A0] uppercase tracking-wider mb-1.5 block">Options</label>
                                                <div class="space-y-2">
                                                    <template x-for="(opt, idx) in pollOptions"
                                                        :key="idx">
                                                        <div class="flex items-center gap-2">
                                                            <input type="text" x-model="pollOptions[idx]"
                                                                :placeholder="'Option ' + (idx + 1)"
                                                                class="flex-1 px-3 py-2 bg-[#2A3942] border border-[#3D5466] rounded-xl text-sm outline-none focus:border-[#00A884] transition-all text-[#E9EDEF] placeholder-[#8696A0]">
                                                            <button type="button" x-show="pollOptions.length > 2"
                                                                @click="pollOptions.splice(idx,1)"
                                                                class="text-[#8696A0] hover:text-red-400 transition-colors">
                                                                <svg class="w-4 h-4" fill="none"
                                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round"
                                                                        stroke-linejoin="round" stroke-width="2"
                                                                        d="M6 18L18 6M6 6l12 12" />
                                                                </svg>
                                                            </button>
                                                        </div>
                                                    </template>
                                                </div>
                                                <button type="button" x-show="pollOptions.length < 5"
                                                    @click="pollOptions.push('')"
                                                    class="mt-2 w-full py-2 border border-dashed border-[#3D5466] text-[#8696A0] text-xs font-semibold rounded-xl hover:border-[#00A884] hover:text-[#00A884] transition-colors">
                                                    + Add Option
                                                </button>
                                            </div>
                                            <button type="button" @click="sendPollMessage()"
                                                class="w-full py-2.5 bg-[#00A884] hover:bg-[#06CF9C] text-white text-sm font-bold rounded-xl transition-colors">
                                                Send Poll
                                            </button>
                                        </div>
                                    </div>
                                </div>


                                {{-- ── AUDIO RECORDING UI ───────────────────────────────── --}}
                                {{-- Recording bar (shown when recording) --}}
                                <div x-show="isRecording" x-transition style="display:none"
                                    class="flex items-center gap-3 bg-[#2A3942] border border-[#3D5466] rounded-full px-4 py-2 mb-2">
                                    <button type="button" @click="cancelRecording()"
                                        class="w-8 h-8 rounded-full bg-red-500/20 hover:bg-red-500/30 text-red-400 flex items-center justify-center transition-colors flex-shrink-0">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                    <div class="flex items-center gap-2 flex-1">
                                        <span
                                            class="w-2 h-2 rounded-full bg-red-500 animate-pulse flex-shrink-0"></span>
                                        <div class="flex-1 h-1 bg-[#3D5466] rounded-full overflow-hidden">
                                            <div class="h-full bg-[#00A884] rounded-full transition-all duration-100"
                                                :style="'width:' + recordingProgress + '%'"></div>
                                        </div>
                                        <span class="text-xs text-[#8696A0] font-mono flex-shrink-0"
                                            x-text="recordingTime"></span>
                                    </div>
                                    <button type="button" @click="stopAndSendRecording()"
                                        class="w-8 h-8 rounded-full bg-[#00A884] hover:bg-[#06CF9C] text-white flex items-center justify-center transition-colors flex-shrink-0 shadow-lg">
                                        <svg class="w-4 h-4 rotate-90" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                                        </svg>
                                    </button>
                                </div>
                                {{-- ── REPLY PREVIEW — shown above input when replying to a message ── --}}
                                @if ($replyingToMessageId)
                                    @php $quoted = \App\Models\Message::find($replyingToMessageId); @endphp
                                    @if ($quoted)
                                        <div
                                            class="flex items-center gap-2.5 bg-[#2A3942] rounded-xl px-3 py-2 mb-2 border-l-4 border-[#00A884]">
                                            <svg class="w-4 h-4 text-[#00A884] flex-shrink-0" fill="none"
                                                stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    stroke-width="2" d="M9 5l-7 7 7 7M2 12h15a5 5 0 005-5V5" />
                                            </svg>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-[11px] font-bold text-[#00A884] leading-tight">
                                                    Replying to
                                                    {{ $quoted->sender_id ? $quoted->sender?->name ?? 'You' : $activeConversation->contact?->name ?? 'Contact' }}
                                                </p>
                                                <p class="text-xs text-[#8696A0] truncate leading-tight mt-0.5">
                                                    {{ $quoted->type !== 'text' ? '📎 ' . ucfirst($quoted->type) : \Illuminate\Support\Str::limit($quoted->body, 70) }}
                                                </p>
                                            </div>
                                            <button type="button" wire:click="cancelReply"
                                                class="p-1.5 text-[#8696A0] hover:text-white hover:bg-white/5 rounded-full transition-colors flex-shrink-0">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                </svg>
                                            </button>
                                        </div>
                                    @endif
                                @endif
                                {{-- ── INPUT ROW ─────────────────────────────────────────── --}}
                            <form wire:submit.prevent="sendMessage" class="flex items-end gap-2 px-1"
    x-show="!isRecording" @submit="optimisticSend($event)">

    {{-- Hidden file inputs (different types) --}}
    <input id="galleryInput" type="file" class="hidden" multiple
        accept="image/jpeg,image/png,image/webp,image/gif"
        @change="onFileSelected($event, 'gallery')">
    <input id="videoInput" type="file" class="hidden" multiple
        accept="video/mp4,video/3gpp,video/quicktime,video/webm,video/x-msvideo"
        @change="onFileSelected($event, 'video')">
    <input id="audioInput" type="file" class="hidden" multiple
        accept="audio/ogg,audio/mpeg,audio/aac,audio/mp4,audio/wav"
        @change="onFileSelected($event, 'audio')">
    <input id="documentInput" type="file" class="hidden" multiple
        accept="application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-powerpoint,application/vnd.openxmlformats-officedocument.presentationml.presentation,text/plain,application/zip,application/x-zip-compressed"
        @change="onFileSelected($event, 'document')">
    <input id="cameraInput" type="file" class="hidden" accept="image/*"
        multiple capture="environment" @change="onFileSelected($event, 'gallery')">

    {{-- Attachment (+) icon — OUTSIDE the pill --}}
    <button type="button"
        @click.stop="attachMenuOpen ? attachMenuOpen = false : openAttachMenu($el); emojiPickerOpen = false"
        class="flex-shrink-0 w-9 h-9 mb-1 rounded-full hover:bg-white/5 flex items-center justify-center cursor-pointer transition-colors"
        title="Attach file">
        <svg class="w-6 h-6" fill="none" stroke="#8696A0" viewBox="0 0 24 24" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
        </svg>
    </button>

    {{-- Emoji button — OUTSIDE the pill, relative wrapper anchors the picker --}}
    <div class="relative flex-shrink-0 mb-1">
        <button type="button"
            @click.stop="emojiPickerOpen = !emojiPickerOpen; attachMenuOpen = false"
            title="Emoji"
            class="w-9 h-9 rounded-full hover:bg-white/5 flex items-center justify-center transition-colors">
            <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="#8696A0" stroke-width="1.8">
                <circle cx="12" cy="12" r="9" />
                <path stroke-linecap="round" d="M9 10h.01M15 10h.01M8.5 14.5c1 1.2 2.2 1.8 3.5 1.8s2.5-.6 3.5-1.8" />
            </svg>
        </button>

        {{-- Emoji picker (unchanged) --}}
        <div x-show="emojiPickerOpen"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-y-4 scale-95"
            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0 scale-100"
            x-transition:leave-end="opacity-0 translate-y-4 scale-95"
            @click.outside="emojiPickerOpen = false"
            style="display:none; position:absolute; bottom:calc(100% + 14px); left:0; z-index:300;">

            <div style="width:340px; background:#1D282F; border:1px solid #2A3942; border-radius:16px; box-shadow:0 16px 60px rgba(0,0,0,0.7); overflow:hidden; display:flex; flex-direction:column;">
                <div style="padding:10px 12px 8px; border-bottom:1px solid #2A3942;">
                    <div style="display:flex; align-items:center; gap:8px; background:#2A3942; border-radius:8px; padding:6px 10px;">
                        <svg style="width:14px;height:14px;flex-shrink:0;color:#8696A0;" fill="none" stroke="#8696A0" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <input type="text" x-model="emojiSearch" placeholder="Search emoji..."
                            style="background:transparent;border:none;outline:none;font-size:12px;color:#E9EDEF;width:100%;" />
                        <button type="button" x-show="emojiSearch" @click="emojiSearch=''"
                            style="color:#8696A0;background:none;border:none;cursor:pointer;padding:0;line-height:1;">
                            <svg style="width:12px;height:12px;" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd"
                                    d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                                    clip-rule="evenodd" />
                            </svg>
                        </button>
                    </div>
                </div>

                <div style="height:220px;overflow-y:auto;padding:8px 10px;">
                    <template x-if="!emojiSearch && recentEmojis.length > 0">
                        <div>
                            <p style="font-size:10px;font-weight:700;color:#8696A0;text-transform:uppercase;letter-spacing:0.08em;margin-bottom:4px;padding:0 2px;">Recently Used</p>
                            <div style="display:grid;grid-template-columns:repeat(8,1fr);gap:2px;margin-bottom:10px;">
                                <template x-for="emoji in recentEmojis.slice(0,16)" :key="'r' + emoji">
                                    <button type="button" @click="insertEmoji(emoji)"
                                        style="font-size:20px;line-height:1;padding:4px;border-radius:6px;border:none;background:transparent;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:background 0.1s;"
                                        onmouseover="this.style.background='#2A3942'"
                                        onmouseout="this.style.background='transparent'"
                                        x-text="emoji">
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>

                    <p x-show="!emojiSearch" style="font-size:10px;font-weight:700;color:#8696A0;text-transform:uppercase;letter-spacing:0.08em;margin-bottom:4px;padding:0 2px;"
                        x-text="emojiCategories[activeEmojiCat]?.name ?? 'All'"></p>

                    <div style="display:grid;grid-template-columns:repeat(8,1fr);gap:2px;">
                        <template x-for="emoji in filteredEmojis" :key="emoji">
                            <button type="button" @click="insertEmoji(emoji)"
                                style="font-size:20px;line-height:1;padding:4px;border-radius:6px;border:none;background:transparent;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:background 0.1s;"
                                onmouseover="this.style.background='#2A3942'"
                                onmouseout="this.style.background='transparent'"
                                x-text="emoji">
                            </button>
                        </template>
                    </div>
                    <p x-show="filteredEmojis.length === 0" style="font-size:12px;color:#8696A0;text-align:center;padding:20px 0;">No emojis found</p>
                </div>

                <div style="display:flex;border-top:1px solid #2A3942;padding:4px 6px;gap:1px;overflow-x:auto;background:#1D282F;">
                    <button type="button" @click="activeEmojiCat = -1; emojiSearch=''"
                        :style="activeEmojiCat === -1 ? 'background:#2A3942;box-shadow:inset 0 -2px 0 #00A884;' : 'background:transparent;'"
                        style="flex-shrink:0;padding:5px 8px;border-radius:6px;border:none;cursor:pointer;font-size:15px;line-height:1;transition:background 0.1s;"
                        title="Recently Used">🕐</button>
                    <template x-for="(cat, idx) in emojiCategories" :key="idx">
                        <button type="button" @click="activeEmojiCat = idx; emojiSearch=''"
                            :style="activeEmojiCat === idx ? 'background:#2A3942;box-shadow:inset 0 -2px 0 #00A884;' : 'background:transparent;'"
                            style="flex-shrink:0;padding:5px 8px;border-radius:6px;border:none;cursor:pointer;font-size:15px;line-height:1;transition:background 0.1s;"
                            :title="cat.name" x-text="cat.icon">
                        </button>
                    </template>
                </div>
            </div>
            <div style="width:0;height:0;border-left:8px solid transparent;border-right:8px solid transparent;border-top:8px solid #1D282F;margin-left:14px;"></div>
        </div>
    </div>

    {{-- ── THE PILL: no border by default, blue ring only on focus ── --}}
    <div class="flex-1 rounded-full flex items-center min-h-[42px] px-4 py-2 transition-all duration-150 ring-2 ring-transparent focus-within:ring-blue-500"
        :class="internalNote ? 'bg-yellow-900/20' : 'bg-[#2A3942]'">

        <textarea wire:model.defer="messageBody"
            @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); $wire.sendMessage() }"
            @keydown="whisperTyping()"
            @keydown.escape="if ($wire.replyingToMessageId) $wire.cancelReply()"
            x-on:focus-message-input.window="$nextTick(() => $refs.messageInput?.focus())"
            x-init="$nextTick(() => $refs.messageInput?.focus())"
            rows="1"
            class="w-full bg-transparent text-[15px] resize-none leading-5 text-[#E9EDEF] placeholder-[#8696A0]"
            style="outline:none !important; border:none !important; box-shadow:none !important; field-sizing:content;"
            :placeholder="internalNote ? '📝 Write an internal note...' : 'Type a message'"
            x-ref="messageInput"
            x-on:livewire:update.window="$nextTick(() => { $refs.messageInput?.focus() })"
        ></textarea>
    </div>

    {{-- Mic ⇄ Send toggle — OUTSIDE the pill --}}
    <div class="flex-shrink-0 mb-1">
        <button type="submit"
            x-show="$wire.messageBody && $wire.messageBody.trim().length > 0"
            :class="internalNote ? 'bg-yellow-500 hover:bg-yellow-400' : 'bg-[#00A884] hover:bg-[#06CF9C]'"
            wire:loading.attr="disabled" wire:target="sendMessage"
            wire:loading.class="opacity-60 cursor-not-allowed pointer-events-none"
            class="text-white w-9 h-9 rounded-full flex items-center justify-center transition-colors shadow-sm">
            <svg wire:loading.remove wire:target="sendMessage" class="w-5 h-5 rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
            </svg>
            <svg wire:loading wire:target="sendMessage" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
        </button>

        <button type="button"
            x-show="!$wire.messageBody || !$wire.messageBody.trim().length"
            @click="startRecording()"
            class="w-9 h-9 rounded-full text-[#8696A0] hover:text-[#E9EDEF] hover:bg-white/5 flex items-center justify-center transition-colors"
            title="Record voice message">
            <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24">
                <path d="M12 15.2c1.77 0 3.2-1.43 3.2-3.2V6c0-1.77-1.43-3.2-3.2-3.2S8.8 4.23 8.8 6v6c0 1.77 1.43 3.2 3.2 3.2z"/>
                <path d="M17.3 12c0 3-2.54 5.1-5.3 5.1S6.7 15 6.7 12H5c0 3.41 2.72 6.23 6 6.72V21h2v-2.28c3.28-.49 6-3.31 6-6.72h-1.7z"/>
            </svg>
        </button>
    </div>
</form>

{{-- Validation errors --}}
@error('attachment')
    <p class="text-[11px] text-red-400 mt-1 flex items-center gap-1">
        <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
            <path fill-rule="evenodd"
                d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z"
                clip-rule="evenodd" />
        </svg>
        {{ $message }}
    </p>
@enderror
                        @else
                            <div class="bg-[#F0F2F5] border-t border-gray-200 px-4 py-3 text-center flex-shrink-0">
                                <p class="text-sm text-gray-500 mb-2">This conversation is closed.</p>
                                <button wire:click="reopenConversation({{ $activeConversation->id }})"
                                    class="text-sm px-4 py-1.5 bg-[#075E54] text-white rounded-full hover:bg-[#064e46]">
                                    Reopen Conversation
                                </button>
                            </div>
                        @endif
                    </div>

                    {{-- ── ASSIGN CONFIRM MODAL ─────────────────────────────────── --}}
                    <div x-show="assignConfirmOpen" x-transition style="display:none"
                        class="fixed inset-0 z-[100] modal-fade-overlay flex items-center justify-center p-4">
                        <div class="modal-glass-panel bg-[#202C33] rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden"
                            @click.outside="if (!assigningInFlight) assignConfirmOpen = false">

                            <div class="px-4 py-3 bg-[#075E54] text-white flex items-center justify-between">
                                <h3 class="font-bold text-sm flex items-center gap-2">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                    </svg>
                                    Assign Chat
                                </h3>
                                <button type="button" @click="assignConfirmOpen=false"
                                    x-show="!assigningInFlight" class="text-white/70 hover:text-white">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>

                            <div class="p-5">
                                {{-- Confirmation state --}}
                                <template x-if="!assigningInFlight">
                                    <div>
                                        <p class="text-sm text-[#E9EDEF] text-center leading-relaxed">
                                            Are you sure you want to assign this chat to
                                            <span class="font-bold text-[#00A884]"
                                                x-text="assignConfirmUserName"></span>?
                                        </p>
                                        <div class="flex gap-2.5 mt-5">
                                            <button type="button" @click="assignConfirmOpen=false"
                                                class="flex-1 py-2.5 bg-[#2A3942] hover:bg-[#344049] text-[#E9EDEF] text-sm font-semibold rounded-xl transition-colors">
                                                Cancel
                                            </button>
                                            <button type="button"
                                                @click="
                                        assigningInFlight = true;
                                        $wire.assignConversation(assignConfirmConvId, assignConfirmUserId).then(() => {
                                            assigningInFlight = false;
                                            assignConfirmOpen = false;
                                        });
                                    "
                                                class="flex-1 py-2.5 bg-[#00A884] hover:bg-[#06CF9C] text-white text-sm font-bold rounded-xl transition-colors">
                                                Assign
                                            </button>
                                        </div>
                                    </div>
                                </template>

                                {{-- Loading state --}}
                                <template x-if="assigningInFlight">
                                    <div class="flex flex-col items-center justify-center py-3 gap-3">
                                        <svg class="w-8 h-8 animate-spin text-[#00A884]" fill="none"
                                            viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10"
                                                stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z">
                                            </path>
                                        </svg>
                                        <p class="text-xs text-[#8696A0]">Assigning chat…</p>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- ── UNASSIGN CONFIRM MODAL ───────────────────────────────── --}}
                    <div x-show="unassignConfirmOpen" x-transition style="display:none"
                        class="fixed inset-0 z-[100] modal-fade-overlay flex items-center justify-center p-4">
                        <div class="modal-glass-panel bg-[#202C33] rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden"
                            @click.outside="if (!unassigningInFlight) unassignConfirmOpen = false">

                            <div class="px-4 py-3 bg-[#075E54] text-white flex items-center justify-between">
                                <h3 class="font-bold text-sm flex items-center gap-2">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7zM18 8l4 4m0-4l-4 4" />
                                    </svg>
                                    Unassign Chat
                                </h3>
                                <button type="button" @click="unassignConfirmOpen=false"
                                    x-show="!unassigningInFlight" class="text-white/70 hover:text-white">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>

                            <div class="p-5">
                                {{-- Confirmation state --}}
                                <template x-if="!unassigningInFlight">
                                    <div>
                                        <p class="text-sm text-[#E9EDEF] text-center leading-relaxed">
                                            Are you sure you want to unassign
                                            <span class="font-bold text-red-400"
                                                x-text="unassignConfirmUserName"></span>
                                            from this chat?
                                        </p>
                                        <div class="flex gap-2.5 mt-5">
                                            <button type="button" @click="unassignConfirmOpen=false"
                                                class="flex-1 py-2.5 bg-[#2A3942] hover:bg-[#344049] text-[#E9EDEF] text-sm font-semibold rounded-xl transition-colors">
                                                Cancel
                                            </button>
                                            <button type="button"
                                                @click="
                                        unassigningInFlight = true;
                                        $wire.removeAssignedUser(unassignConfirmConvId, unassignConfirmUserId).then(() => {
                                            unassigningInFlight = false;
                                            unassignConfirmOpen = false;
                                        });
                                    "
                                                class="flex-1 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-bold rounded-xl transition-colors">
                                                Unassign
                                            </button>
                                        </div>
                                    </div>
                                </template>

                                {{-- Loading state --}}
                                <template x-if="unassigningInFlight">
                                    <div class="flex flex-col items-center justify-center py-3 gap-3">
                                        <svg class="w-8 h-8 animate-spin text-red-400" fill="none"
                                            viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10"
                                                stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z">
                                            </path>
                                        </svg>
                                        <p class="text-xs text-[#8696A0]">Removing assignment…</p>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ══════════════════════════════════════════════════════════ --}}
                {{-- CONTACT INFO SIDEBAR                                       --}}
                {{-- ══════════════════════════════════════════════════════════ --}}
                <div x-show="showContactDetails" x-cloak
                    class="flex-shrink-0 bg-white border-l border-gray-200 flex flex-col h-full animate-in slide-in-from-right duration-300"
                    style="width: 330px;">
                    <button type="button" @click="showContactDetails = false" title="Close panel"
                        class="absolute top-3 right-3 z-10 p-1.5 rounded-full text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                    @if ($activeConversation->is_group)
                        {{-- Group conversation info panel --}}
                        <div class="p-6 flex flex-col items-center text-center border-b border-gray-100">
                            <div
                                class="w-24 h-24 rounded-full bg-gradient-to-br from-purple-500 to-indigo-600 flex items-center justify-center text-white mb-4 shadow-md">
                                <svg class="w-12 h-12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                        d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                            </div>
                            <h3 class="font-bold text-gray-900 text-lg leading-tight">
                                {{ $activeConversation->group_name ?? preg_replace('/\@.*$/', '', $activeConversation->group_jid ?? '') ?: 'Group' }}
                            </h3>
                            <p class="text-sm text-gray-500 mt-1">{{ $activeConversation->group_jid ?? '' }}</p>
                            <span
                                class="mt-2 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-700">
                                WhatsApp Group
                            </span>
                        </div>

                        {{-- Group: Assigned To + Actions --}}
                        <div class="flex-1 overflow-y-auto p-4 space-y-6">

                            {{-- ── Tag Members (groups) ──────────────────────────────── --}}
                            @php
                                $taggedIds = ($activeConversation->assignedUsers ?? collect())->pluck('id')->toArray();
                                $agentList = $agents
                                    ->map(fn($a) => ['id' => $a->id, 'name' => $a->name])
                                    ->values()
                                    ->toArray();
                            @endphp
                            <div x-data="{
                                search: '',
                                open: false,
                                taggedIds: {{ json_encode($taggedIds) }},
                                agents: {{ json_encode($agentList) }},
                                get filtered() {
                                    const q = this.search.trim().toLowerCase();
                                    return q === '' ?
                                        this.agents :
                                        this.agents.filter(a => a.name.toLowerCase().includes(q));
                                },
                                isTagged(id) { return this.taggedIds.includes(id); },
                                close() {
                                    this.open = false;
                                    this.search = '';
                                }
                            }" @click.outside="close()">
                                <h4
                                    class="text-xs font-bold text-gray-400 uppercase tracking-widest mb-3 flex items-center gap-2">
                                    <svg style="width:14px;height:14px;flex-shrink:0;" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                                    </svg>
                                    Tag Members
                                </h4>

                                {{-- Tagged member chips --}}
                                <div class="flex flex-wrap gap-1.5 mb-3">
                                    @forelse($activeConversation->assignedUsers ?? [] as $tagged)
                                        <span
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-100 text-purple-700 uppercase">
                                            <svg class="w-2.5 h-2.5 flex-shrink-0" fill="none"
                                                stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    stroke-width="2.5"
                                                    d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                            </svg>
                                            {{ $tagged->name }}
                                            @if ($isAdmin)
                                                <button type="button"
                                                    x-on:click="openUnassignConfirm({{ $activeConversation->id }}, {{ $tagged->id }}, '{{ addslashes($tagged->name) }}')"
                                                    class="ml-0.5 text-purple-500 hover:text-purple-900 focus:outline-none"
                                                    title="Remove tag">
                                                    <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                                                        <path fill-rule="evenodd"
                                                            d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                                                            clip-rule="evenodd" />
                                                    </svg>
                                                </button>
                                            @endif
                                        </span>
                                    @empty
                                        <p class="text-xs text-gray-400 italic">No members tagged</p>
                                    @endforelse
                                </div>

                                {{-- Search input + dropdown — Admin only --}}
                                @if ($isAdmin)
                                    <div class="relative">
                                        <div class="flex items-center gap-1.5 px-3 py-1.5 bg-gray-50 rounded-lg transition-all cursor-text"
                                            :class="open ?? 'border-purple-400 bg-white'"
                                            @click="open = true; $nextTick(() => $refs.tagSearchGroup.focus())">
                                            <svg class="w-3 h-3 text-gray-400 flex-shrink-0" fill="none"
                                                stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    stroke-width="2"
                                                    d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                            </svg>
                                            <input x-ref="tagSearchGroup" type="text" x-model="search"
                                                @focus="open = true" @keydown.escape="close()"
                                                @keydown.tab="close()" placeholder="Search team member..."
                                                autocomplete="off"
                                                class="flex-1 bg-transparent text-xs text-gray-700 placeholder-gray-400 min-w-0">
                                            <span x-show="search.length > 0"
                                                @click.stop="search = ''; $refs.tagSearchGroup.focus()"
                                                class="text-gray-300 hover:text-gray-500 cursor-pointer text-[10px] leading-none flex-shrink-0">✕</span>
                                            <svg x-show="search.length === 0"
                                                class="w-3 h-3 text-gray-300 flex-shrink-0 transition-transform"
                                                :class="open ? 'rotate-180' : ''" fill="none"
                                                stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    stroke-width="2" d="M19 9l-7 7-7-7" />
                                            </svg>
                                        </div>

                                        <div x-show="open" x-transition:enter="transition ease-out duration-100"
                                            x-transition:enter-start="opacity-0 scale-95"
                                            x-transition:enter-end="opacity-100 scale-100"
                                            x-transition:leave="transition ease-in duration-75"
                                            x-transition:leave-start="opacity-100 scale-100"
                                            x-transition:leave-end="opacity-0 scale-95"
                                            class="absolute left-0 right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-xl z-50 overflow-hidden"
                                            style="display:none">
                                            <div class="overflow-y-auto" style="max-height: 180px;">
                                                @foreach ($agents as $agent)
                                                    @php $alreadyTagged = in_array($agent->id, $taggedIds); @endphp
                                                    <button type="button"
                                                        x-show="filtered.some(a => a.id === {{ $agent->id }})"
                                                        @mousedown.prevent="
                                @if (!$alreadyTagged)
close();
                                $wire.assignConversation({{ $activeConversation->id }}, {{ $agent->id }});
@endif
                            "
                                                        class="w-full flex items-center gap-2.5 px-3 py-2 text-left text-xs transition-colors
                                {{ $alreadyTagged ? 'bg-purple-50 cursor-default' : 'hover:bg-purple-50 cursor-pointer' }}">
                                                        <span
                                                            class="w-7 h-7 rounded-full flex items-center justify-center font-bold text-[11px] flex-shrink-0 uppercase
                                {{ $alreadyTagged ? 'bg-purple-200 text-purple-700' : 'bg-gray-100 text-gray-600' }}">
                                                            {{ substr($agent->name, 0, 1) }}
                                                        </span>
                                                        <span
                                                            class="flex-1 truncate {{ $alreadyTagged ? 'text-purple-700 font-semibold' : 'text-gray-700' }}">
                                                            {{ $agent->name }}
                                                        </span>
                                                        @if ($alreadyTagged)
                                                            <span
                                                                class="inline-flex items-center gap-0.5 text-[9px] font-bold text-purple-500 uppercase tracking-wide flex-shrink-0">
                                                                <svg class="w-2.5 h-2.5" fill="currentColor"
                                                                    viewBox="0 0 20 20">
                                                                    <path fill-rule="evenodd"
                                                                        d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                                                        clip-rule="evenodd" />
                                                                </svg>
                                                                Tagged
                                                            </span>
                                                        @endif
                                                    </button>
                                                @endforeach

                                                <div x-show="filtered.length === 0"
                                                    class="px-3 py-3 text-xs text-gray-400 italic text-center"
                                                    style="display:none">
                                                    No team members found
                                                </div>
                                            </div>

                                            @if (count($agents) > 5)
                                                <div
                                                    class="px-3 py-1.5 border-t border-gray-100 bg-gray-50 flex items-center gap-1 text-[10px] text-gray-400">
                                                    <svg class="w-3 h-3" fill="none" stroke="currentColor"
                                                        viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2"
                                                            d="M7 16V4m0 0L3 8m4-4l4 4M17 8v12m0 0l4-4m-4 4l-4-4" />
                                                    </svg>
                                                    Scroll to see all {{ count($agents) }} members
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                @endif
                            </div>

                            {{-- Actions --}}
                            <div class="pt-4 border-t border-gray-100 space-y-2.5">
                                <h4
                                    class="text-xs font-bold text-gray-400 uppercase tracking-widest mb-3 flex items-center gap-2">
                                    <svg style="width:14px;height:14px;flex-shrink:0;" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                    Actions
                                </h4>
                                <button
                                    x-on:click="$dispatch('openExportModal', { conversationId: {{ $activeConversation->id }} })"
                                    class="group w-full flex items-center justify-center gap-2.5 px-4 py-2.5 rounded-xl bg-blue-50 border border-blue-100 text-blue-700 text-sm font-semibold hover:bg-blue-100 hover:border-blue-200 active:scale-[0.98] transition-all duration-150">
                                    <svg class="w-4 h-4 transition-transform group-hover:scale-110" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                    </svg>
                                    Export Chat
                                </button>
                                @if ($activeConversation->status === 'Open')
                                    <button wire:click="closeConversation({{ $activeConversation->id }})"
                                        class="group w-full flex items-center justify-center gap-2.5 px-4 py-2.5 rounded-xl bg-red-50 border border-red-100 text-red-600 text-sm font-semibold hover:bg-red-100 hover:border-red-200 active:scale-[0.98] transition-all duration-150">
                                        <svg class="w-4 h-4 transition-transform group-hover:scale-110"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                        Close Conversation
                                    </button>
                                @else
                                    <button wire:click="reopenConversation({{ $activeConversation->id }})"
                                        class="group w-full flex items-center justify-center gap-2.5 px-4 py-2.5 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-700 text-sm font-semibold hover:bg-emerald-100 hover:border-emerald-200 active:scale-[0.98] transition-all duration-150">
                                        <svg class="w-4 h-4 transition-transform group-hover:scale-110"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                        </svg>
                                        Reopen Conversation
                                    </button>
                                @endif
                            </div>

                        </div>
                    @elseif($activeConversation->contact)
                        @php
                            $contactName = $activeConversation->contact->name ?? null;
                            $contactPhone = $activeConversation->contact->phone ?? '';
                            $isUnknownContact =
                                !$contactName ||
                                $contactName === $contactPhone ||
                                (preg_replace('/[^0-9]/', '', $contactName) === $contactName && $contactName !== '');
                        @endphp
                        <div class="flex flex-col h-full">
                            {{-- Profile Header --}}
                            <div class="p-6 flex flex-col items-center text-center border-b border-gray-100">
                                <div
                                    class="w-20 h-20 rounded-full bg-gradient-to-br from-green-400 to-teal-500 flex items-center justify-center text-white font-bold text-3xl uppercase mb-4 shadow-md">
                                    {{ substr($contactName ?? ($contactPhone ?? '?'), 0, 1) }}
                                </div>

                                {{-- Display mode --}}
                                {{-- Use the property here: --}}
                                <div x-show="!$wire.editingContactName" class="w-full">
                                    <h3
                                        class="font-bold text-gray-900 text-base leading-tight flex items-center justify-center gap-2">
                                        {{ $isUnknownContact ? 'Unknown' : $contactName }}
                                        <button type="button" wire:click="startEditContactName"
                                            class="text-gray-400 hover:text-[#00A884] transition-colors flex-shrink-0"
                                            title="Edit name">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor"
                                                viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    stroke-width="2"
                                                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                            </svg>
                                        </button>
                                    </h3>
                                    <p class="text-sm text-gray-500 mt-0.5">{{ $contactPhone }}</p>
                                    @if ($isUnknownContact)
                                        <button type="button" wire:click="startEditContactName"
                                            class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-[#00A884] hover:underline">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor"
                                                viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    stroke-width="2" d="M12 4v16m8-8H4" />
                                            </svg>
                                            Add contact name
                                        </button>
                                    @endif
                                </div>

                                {{-- Edit mode --}}
                                {{-- Use the property here as well: --}}
                                <div x-show="$wire.editingContactName" x-cloak
                                    class="w-full text-left space-y-2 mt-1">
                                    <div>
                                        <label
                                            class="text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-1 block">
                                            First Name *
                                        </label>
                                        <input type="text" wire:model.defer="editContactFirstName"
                                            placeholder="First name"
                                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm outline-none focus:border-[#00A884] focus:ring-1 focus:ring-[#00A884]">
                                        @error('editContactFirstName')
                                            <p class="text-[11px] text-red-500 mt-0.5">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div>
                                        <label
                                            class="text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-1 block">
                                            Last Name
                                        </label>
                                        <input type="text" wire:model.defer="editContactLastName"
                                            placeholder="Last name (optional)"
                                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm outline-none focus:border-[#00A884] focus:ring-1 focus:ring-[#00A884]">
                                    </div>
                                    <div class="flex gap-2 pt-1">
                                        <button type="button" wire:click="cancelEditContactName"
                                            class="flex-1 py-2 text-xs font-semibold rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50">
                                            Cancel
                                        </button>
                                        <button type="button" wire:click="saveContactName"
                                            wire:loading.attr="disabled" wire:target="saveContactName"
                                            class="flex-1 py-2 text-xs font-semibold rounded-lg bg-[#00A884] text-white hover:bg-[#06CF9C] disabled:opacity-50">
                                            <span wire:loading.remove wire:target="saveContactName">Save</span>
                                            <span wire:loading wire:target="saveContactName">Saving…</span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            {{-- Scrollable Body --}}
                            <div class="flex-1 overflow-y-auto">
                                <div class="p-4 space-y-5">

                                    {{-- ── Tag Members ──────────────────────────────────────── --}}
                                    @php
                                        $taggedIds = ($activeConversation->assignedUsers ?? collect())
                                            ->pluck('id')
                                            ->toArray();
                                        $agentList = $agents
                                            ->map(fn($a) => ['id' => $a->id, 'name' => $a->name])
                                            ->values()
                                            ->toArray();
                                    @endphp

                                    <div x-data="{
                                        search: '',
                                        open: false,
                                        taggedIds: {{ json_encode($taggedIds) }},
                                        agents: {{ json_encode($agentList) }},
                                        get filtered() {
                                            const q = this.search.trim().toLowerCase();
                                            return q === '' ? this.agents : this.agents.filter(a => a.name.toLowerCase().includes(q));
                                        },
                                        isTagged(id) { return this.taggedIds.includes(id); },
                                        close() {
                                            this.open = false;
                                            this.search = '';
                                        }
                                    }" @click.outside="close()">

                                        {{-- Section Header --}}
                                        <h4
                                            class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-3 flex items-center gap-1.5">
                                            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none"
                                                stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    stroke-width="2"
                                                    d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                                            </svg>
                                            Tag Members
                                        </h4>

                                        {{-- Tagged member chips --}}
                                        <div class="flex flex-wrap gap-1.5 mb-3 min-h-[24px]">
                                            @forelse($activeConversation->assignedUsers ?? [] as $tagged)
                                                <span
                                                    class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-[10px] font-bold bg-purple-100 text-purple-700 uppercase leading-none">
                                                    <svg class="w-2.5 h-2.5 flex-shrink-0" fill="none"
                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2.5"
                                                            d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                                    </svg>
                                                    <span class="max-w-[80px] truncate">{{ $tagged->name }}</span>
                                                    @if ($isAdmin)
                                                        <button type="button"
                                                            x-on:click="openUnassignConfirm({{ $activeConversation->id }}, {{ $tagged->id }}, '{{ addslashes($tagged->name) }}')"
                                                            class="ml-0.5 text-purple-400 hover:text-purple-800 focus:outline-none transition-colors"
                                                            title="Remove tag">
                                                            <svg class="w-2.5 h-2.5" fill="currentColor"
                                                                viewBox="0 0 20 20">
                                                                <path fill-rule="evenodd"
                                                                    d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                                                                    clip-rule="evenodd" />
                                                            </svg>
                                                        </button>
                                                    @endif
                                                </span>
                                            @empty
                                                <p class="text-xs text-gray-400 italic">No members tagged</p>
                                            @endforelse
                                        </div>

                                        {{-- Search input + dropdown — Admin only --}}
                                        @if ($isAdmin)
                                            <div class="relative">
                                                {{-- Input trigger --}}
                                                <div class="flex items-center gap-1.5 px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg cursor-text transition-all"
                                                    :class="open ? 'border-purple-400 bg-white ring-1 ring-purple-100' :
                                                        'hover:border-gray-300'"
                                                    @click="open = true; $nextTick(() => $refs.tagSearch.focus())">
                                                    <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0"
                                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2"
                                                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                                    </svg>
                                                    <input x-ref="tagSearch" type="text" x-model="search"
                                                        @focus="open = true" @keydown.escape="close()"
                                                        @keydown.tab="close()" placeholder="Search team member..."
                                                        autocomplete="off"
                                                        class="flex-1 bg-transparent text-xs text-gray-700 placeholder-gray-400 outline-none min-w-0">
                                                    <span x-show="search.length > 0"
                                                        @click.stop="search = ''; $refs.tagSearch.focus()"
                                                        class="text-gray-300 hover:text-gray-500 cursor-pointer leading-none flex-shrink-0 text-sm">✕</span>
                                                    <svg x-show="search.length === 0"
                                                        class="w-3 h-3 text-gray-400 flex-shrink-0 transition-transform duration-200"
                                                        :class="open ? 'rotate-180' : ''" fill="none"
                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2" d="M19 9l-7 7-7-7" />
                                                    </svg>
                                                </div>

                                                {{-- Dropdown --}}
                                                <div x-show="open"
                                                    x-transition:enter="transition ease-out duration-100"
                                                    x-transition:enter-start="opacity-0 translate-y-1"
                                                    x-transition:enter-end="opacity-100 translate-y-0"
                                                    x-transition:leave="transition ease-in duration-75"
                                                    x-transition:leave-start="opacity-100 translate-y-0"
                                                    x-transition:leave-end="opacity-0 translate-y-1"
                                                    class="absolute left-0 right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-lg z-50 overflow-hidden"
                                                    style="display:none;">

                                                    <div class="overflow-y-auto" style="max-height: 200px;">
                                                        @foreach ($agents as $agent)
                                                            @php $alreadyTagged = in_array($agent->id, $taggedIds); @endphp
                                                            <button type="button"
                                                                x-show="filtered.some(a => a.id === {{ $agent->id }})"
                                                                @mousedown.prevent="
                                                @if (!$alreadyTagged)
close();
                                                    $wire.assignConversation({{ $activeConversation->id }}, {{ $agent->id }});
@endif
                                            "
                                                                class="w-full flex items-center gap-2.5 px-3 py-2.5 text-left text-xs transition-colors
                                                {{ $alreadyTagged ? 'bg-purple-50 cursor-default' : 'hover:bg-gray-50 cursor-pointer' }}">
                                                                {{-- Avatar --}}
                                                                <span
                                                                    class="w-7 h-7 rounded-full flex items-center justify-center font-bold text-[11px] flex-shrink-0 uppercase
                                                {{ $alreadyTagged ? 'bg-purple-200 text-purple-700' : 'bg-gray-100 text-gray-600' }}">
                                                                    {{ substr($agent->name, 0, 1) }}
                                                                </span>
                                                                {{-- Name --}}
                                                                <span
                                                                    class="flex-1 truncate {{ $alreadyTagged ? 'text-purple-700 font-semibold' : 'text-gray-700' }}">
                                                                    {{ $agent->name }}
                                                                </span>
                                                                {{-- Tagged badge --}}
                                                                @if ($alreadyTagged)
                                                                    <span
                                                                        class="inline-flex items-center gap-0.5 text-[9px] font-bold text-purple-500 uppercase tracking-wide flex-shrink-0">
                                                                        <svg class="w-2.5 h-2.5" fill="currentColor"
                                                                            viewBox="0 0 20 20">
                                                                            <path fill-rule="evenodd"
                                                                                d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                                                                clip-rule="evenodd" />
                                                                        </svg>
                                                                        Tagged
                                                                    </span>
                                                                @endif
                                                            </button>
                                                        @endforeach

                                                        {{-- Empty state --}}
                                                        <div x-show="filtered.length === 0"
                                                            class="px-3 py-4 text-xs text-gray-400 italic text-center"
                                                            style="display:none;">
                                                            No team members found
                                                        </div>
                                                    </div>

                                                    @if (count($agents) > 5)
                                                        <div
                                                            class="px-3 py-1.5 border-t border-gray-100 bg-gray-50 flex items-center gap-1 text-[10px] text-gray-400">
                                                            <svg class="w-3 h-3" fill="none"
                                                                stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M7 16V4m0 0L3 8m4-4l4 4M17 8v12m0 0l4-4m-4 4l-4-4" />
                                                            </svg>
                                                            Scroll to see all {{ count($agents) }} members
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        @endif
                                    </div>

                                    {{-- Divider --}}
                                    <div class="border-t border-gray-100"></div>

                                    {{-- ── Actions ───────────────────────────────────────────── --}}
                                    <div class="space-y-2.5">
                                        <h4
                                            class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-3 flex items-center gap-1.5">
                                            <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none"
                                                stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    stroke-width="2"
                                                    d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                            Actions
                                        </h4>

                                        {{-- Claim / Unclaim — Admins only --}}
                                        @if ($isAdmin)
                                            @if (!$activeConversation->claimed_by)
                                                <button
                                                    wire:click="claimConversation({{ $activeConversation->id }})"
                                                    class="group w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-[#075E54] text-white text-sm font-semibold shadow-sm hover:bg-[#064e46] active:scale-[0.98] transition-all duration-150">
                                                    <svg class="w-4 h-4 transition-transform group-hover:scale-110 flex-shrink-0"
                                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2"
                                                            d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                                    </svg>
                                                    Claim Conversation
                                                </button>
                                            @elseif($activeConversation->claimed_by == auth()->id())
                                                <button
                                                    wire:click="unclaimConversation({{ $activeConversation->id }})"
                                                    class="group w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-white border border-gray-200 text-gray-600 text-sm font-semibold hover:bg-gray-50 hover:border-gray-300 active:scale-[0.98] transition-all duration-150 shadow-sm">
                                                    <svg class="w-4 h-4 text-gray-400 transition-transform group-hover:scale-110 flex-shrink-0"
                                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2"
                                                            d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                                                    </svg>
                                                    Unclaim Conversation
                                                </button>
                                            @endif
                                        @endif

                                        {{-- Export Chat --}}
                                        <button
                                            x-on:click="$dispatch('openExportModal', { conversationId: {{ $activeConversation->id }} })"
                                            class="group w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-blue-50 border border-blue-100 text-blue-700 text-sm font-semibold hover:bg-blue-100 hover:border-blue-200 active:scale-[0.98] transition-all duration-150">
                                            <svg class="w-4 h-4 transition-transform group-hover:scale-110 flex-shrink-0"
                                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    stroke-width="2"
                                                    d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                            </svg>
                                            Export Chat
                                        </button>

                                        {{-- Close / Reopen --}}
                                        @if ($activeConversation->status === 'Open')
                                            <button wire:click="closeConversation({{ $activeConversation->id }})"
                                                class="group w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-red-50 border border-red-100 text-red-600 text-sm font-semibold hover:bg-red-100 hover:border-red-200 active:scale-[0.98] transition-all duration-150">
                                                <svg class="w-4 h-4 transition-transform group-hover:scale-110 flex-shrink-0"
                                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                </svg>
                                                Close Conversation
                                            </button>
                                        @else
                                            <button wire:click="reopenConversation({{ $activeConversation->id }})"
                                                class="group w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-700 text-sm font-semibold hover:bg-emerald-100 hover:border-emerald-200 active:scale-[0.98] transition-all duration-150">
                                                <svg class="w-4 h-4 transition-transform group-hover:scale-110 flex-shrink-0"
                                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                                </svg>
                                                Reopen Conversation
                                            </button>
                                        @endif
                                    </div>

                                </div>
                            </div>
                        </div>
                    @else
                        {{-- Contact has been deleted --}}
                        <div class="p-6 flex flex-col items-center text-center border-b border-gray-100">
                            <div
                                class="w-24 h-24 rounded-full bg-gray-200 flex items-center justify-center text-gray-400 font-bold text-3xl uppercase mb-4 shadow-md">
                                ?</div>
                            <h3 class="font-bold text-gray-500 text-lg leading-tight">Unknown Contact</h3>
                            <p class="text-sm text-gray-400">Contact data unavailable</p>
                        </div>
                    @endif
                </div>
            @else
                {{-- Empty state --}}
                <div class="flex-1 flex flex-col items-center justify-center bg-[#F0F2F5] select-none relative"
                    x-show="!chatLoading">


                    {{-- Loading overlay for first-time chat open (from empty/no-conversation state) --}}
                    <div wire:loading wire:target="selectConversation, finishConversationLoad"
                        class="absolute inset-0 z-50 flex items-center justify-center bg-[#F0F2F5]/70 backdrop-blur-sm pointer-events-none"
                        style="margin-top: 420px;">
                        <div class="flex flex-col items-center gap-3">
                            <svg class="w-7 h-7 animate-spin text-[#00A884]" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10"
                                    stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            <span class="text-xs text-gray-500 font-medium tracking-wide">Opening chat…</span>
                        </div>
                    </div>
                    <div class="w-24 h-24 rounded-full bg-white flex items-center justify-center shadow-sm mb-4">
                        <svg class="w-12 h-12 text-gray-300" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
                        </svg>
                    </div>
                    <h3 class="text-lg font-medium text-gray-500">WhatsApp CRM</h3>
                    <p class="text-sm text-gray-400 mt-1 max-w-xs text-center">
                        Select a conversation from the left to view messages.
                        New messages from customers appear automatically.
                    </p>
                    <div class="mt-4 flex items-center gap-2 text-xs text-gray-400">
                        <span class="w-2 h-2 rounded-full bg-green-400 animate-pulse"></span>
                        <span id="ws-status">Connecting to real-time...</span>
                    </div>


                </div>
            @endif

        </div>{{-- END .modal-blur-target (inner content) --}}
        <div id="wa-lightbox" onclick="waLbClose()">
            <div id="wa-lightbox-bg"></div>
            <div id="wa-lightbox-overlay"></div>

            {{-- Top-left: Download button --}}
            <button id="wa-lightbox-download" onclick="event.stopPropagation(); waLbDownload()"
                aria-label="Download image" title="Download image">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="white"
                    stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 3v13M7 11l5 5 5-5" />
                    <path d="M4 20h16" />
                </svg>
            </button>

            {{-- Top-left (next to download): Share button --}}
            <button id="wa-lightbox-share" onclick="event.stopPropagation(); waLbShare()" aria-label="Share image"
                title="Share image">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="white"
                    stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="18" cy="5" r="3" />
                    <circle cx="6" cy="12" r="3" />
                    <circle cx="18" cy="19" r="3" />
                    <line x1="8.59" y1="13.51" x2="15.42" y2="17.49" />
                    <line x1="15.41" y1="6.51" x2="8.59" y2="10.49" />
                </svg>
            </button>

            {{-- Top-right: Close button --}}
            <button id="wa-lightbox-close" onclick="waLbClose()" aria-label="Close" title="Close">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="white"
                    stroke-width="2.5" stroke-linecap="round">
                    <line x1="18" y1="6" x2="6" y2="18" />
                    <line x1="6" y1="6" x2="18" y2="18" />
                </svg>
            </button>

            <div id="wa-lightbox-wrap" onclick="event.stopPropagation()">
                <img id="wa-lightbox-img" src="" alt="">
            </div>
        </div>

        {{-- ══════════════════════════════════════════════════════════ --}}
        {{-- NEW CHAT MODAL                                             --}}
        {{-- ══════════════════════════════════════════════════════════ --}}
        @if ($showNewChatModal)
            <div class="fixed inset-0 z-[60] flex items-end sm:items-center justify-center sm:p-4 modal-fade-overlay"
                data-livewire-modal>
                <div
                    class="modal-glass-panel bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl w-full sm:max-w-md overflow-hidden max-h-[90dvh] overflow-y-auto">
                    <div class="px-6 py-4 bg-[#075E54] text-white flex items-center justify-between">
                        <h3 class="font-bold text-lg">Start New Chat</h3>
                        <button wire:click="closeNewChatModal" class="text-white/70 hover:text-white">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <form wire:submit.prevent="startNewChat" class="p-6 space-y-4">

                        {{-- ── Customer Name + live DB suggestions ──────────────── --}}
                        <div class="relative" x-data="{}"
                            @click.outside="$wire.showContactSuggestions = false">
                            <label
                                class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1">Customer
                                Name</label>

                            <div class="relative">
                                <input type="text" wire:model.live.debounce.300ms="newContactName"
                                    x-on:focus="if ($wire.newContactName.trim().length > 0) $wire.showContactSuggestions = true"
                                    autocomplete="off"
                                    class="w-full px-4 py-2 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-[#075E54]/20 focus:border-[#075E54] outline-none transition-all"
                                    placeholder="John Doe">

                                <div wire:loading.delay wire:target="newContactName"
                                    class="absolute right-3 top-1/2 -translate-y-1/2">
                                    <svg class="w-4 h-4 text-[#075E54] animate-spin" fill="none"
                                        viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10"
                                            stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor"
                                            d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                    </svg>
                                </div>
                            </div>

                            @if ($showContactSuggestions && count($contactSuggestions))
                                <div
                                    class="absolute left-0 right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-xl z-50 overflow-hidden">
                                    <div class="overflow-y-auto" style="max-height: 220px;">
                                        @foreach ($contactSuggestions as $sugg)
                                            <button type="button"
                                                wire:click="selectContactSuggestion('{{ $sugg['phone'] }}', '{{ addslashes($sugg['name']) }}')"
                                                class="w-full flex items-center gap-2.5 px-3 py-2.5 text-left hover:bg-gray-50 transition-colors">
                                                <span
                                                    class="w-7 h-7 rounded-full bg-[#075E54]/10 text-[#075E54] flex items-center justify-center font-bold text-[11px] flex-shrink-0 uppercase">
                                                    {{ strtoupper(substr($sugg['name'], 0, 1)) }}
                                                </span>
                                                <span class="flex-1 min-w-0">
                                                    <span
                                                        class="block text-sm font-semibold text-gray-800 truncate">{{ $sugg['name'] }}</span>
                                                    <span
                                                        class="block text-[11px] text-gray-400 truncate">+{{ $sugg['phone'] }}</span>
                                                </span>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            @error('newContactName')
                                <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span>
                            @enderror
                        </div>

                        {{-- ── Phone Number ──────────────────────────────────────── --}}
                        <div>
                            <label
                                class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1">Phone
                                Number</label>

                            <div x-data="phoneField()" x-init="init()"
                                class="flex rounded-xl overflow-hidden border border-gray-200 bg-gray-50 focus-within:ring-2 focus-within:ring-[#075E54]/20 focus-within:border-[#075E54] transition-all">
                                <div
                                    class="flex items-center gap-0.5 pl-3 pr-2 border-r border-gray-200 flex-shrink-0">
                                    <input type="text" x-model="code" @input="syncToWire()"
                                        @keydown="guardCode($event)" maxlength="5" aria-label="Country code"
                                        class="country-code-input w-[64px] bg-transparent text-sm font-semibold text-gray-700 outline-none text-center py-2">
                                </div>
                                <input type="text" x-model="number" @input="syncToWire()"
                                    @paste="handlePaste($event)" maxlength="15" placeholder="98765 43210"
                                    aria-label="Phone number"
                                    class="flex-1 px-3 py-2 bg-transparent text-sm outline-none text-gray-800 placeholder-gray-400 min-w-0">
                            </div>

                            <input type="hidden" id="newContactPhoneHidden" wire:model.defer="newContactPhone">

                            @error('newContactPhone')
                                <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span>
                            @enderror
                        </div>

                        <div>
                            <label
                                class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1">Message</label>
                            <textarea wire:model.defer="newChatMessage" rows="3"
                                class="w-full px-4 py-2 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-[#075E54]/20 focus:border-[#075E54] outline-none transition-all resize-none"
                                placeholder="Type the first message to send..."></textarea>
                            @error('newChatMessage')
                                <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="pt-2">
                            <button type="submit" wire:loading.attr="disabled"
                                class="w-full py-3 bg-[#075E54] hover:bg-[#064e46] text-white font-bold rounded-xl shadow-lg shadow-[#075E54]/20 transition-all flex items-center justify-center gap-2">
                                <span wire:loading.remove>Add Contact &amp; Send</span>
                                <span wire:loading>Sending...</span>
                                <svg wire:loading.remove class="w-4 h-4" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M13 10V3L4 14h7v7l9-11h-7z" />
                                </svg>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        @include('livewire.partials.template-picker-modal')
        @include('livewire.partials.media-bulk-share-modal')
        @include('livewire.partials.wa-contact-share-modal')
        {{-- ══════════════════════════════════════════════════════════════ --}}
        {{-- MODAL BLUR EFFECT — CSS                                        --}}
        {{-- ══════════════════════════════════════════════════════════════ --}}
        <style>
            /* ── Image Lightbox ── */
            /* ── WhatsApp-style Image Lightbox ── */
            #wa-lightbox {
                display: none;
                position: fixed;
                inset: 0;
                z-index: 999999;
            }

            #wa-lightbox.active {
                display: flex;
                align-items: center;
                justify-content: center;
            }

            /* Blurred background layer */
            #wa-lightbox-bg {
                position: absolute;
                inset: 0;
                background-size: cover;
                background-position: center;
                background-repeat: no-repeat;
                filter: blur(20px) brightness(0.35);
                transform: scale(1.08);
                transition: opacity 0.3s ease;
            }

            /* Dark overlay on top of blur */
            #wa-lightbox-overlay {
                position: absolute;
                inset: 0;
                background: rgba(0, 0, 0, 0.45);
            }

            /* Image wrapper — sizes itself around the image dynamically */
            #wa-lightbox-wrap {
                position: relative;
                z-index: 2;
                display: flex;
                align-items: center;
                justify-content: center;
                /* Constrain to viewport minus safe padding on all screen sizes */
                max-width: min(92vw, 1100px);
                max-height: 88vh;
                flex-shrink: 0;
                /* Prevent the wrapper itself from overflowing */
                overflow: hidden;
                border-radius: 12px;
            }

            /* The lightbox image — always fits, never crops, never stretches */
            #wa-lightbox-img {
                display: block;
                /* Use the image's intrinsic size but never exceed the wrapper */
                max-width: 100%;
                max-height: 88vh;
                width: auto;
                height: auto;
                object-fit: contain;
                border-radius: 12px;
                box-shadow: 0 12px 60px rgba(0, 0, 0, 0.7);
            }

            /* Close button */
            #wa-lightbox-close {
                position: fixed;
                top: 16px;
                right: 16px;
                width: 36px;
                height: 36px;
                border-radius: 50%;
                background: rgba(255, 255, 255, 0.15);
                border: 1.5px solid rgba(255, 255, 255, 0.3);
                display: flex;
                align-items: center;
                justify-content: center;
                cursor: pointer;
                z-index: 3;
                transition: background 0.15s, transform 0.15s;
            }

            #wa-lightbox-close:hover {
                background: rgba(255, 255, 255, 0.28);
                transform: scale(1.08);
            }

            /* Download button — mirrors close button, anchored top-left */
            #wa-lightbox-download {
                position: fixed;
                top: 16px;
                left: 16px;
                width: 36px;
                height: 36px;
                border-radius: 50%;
                background: rgba(255, 255, 255, 0.15);
                border: 1.5px solid rgba(255, 255, 255, 0.3);
                display: none;
                /* shown by JS once src is set */
                align-items: center;
                justify-content: center;
                cursor: pointer;
                z-index: 3;
                transition: background 0.15s, transform 0.15s;
            }

            #wa-lightbox-download:hover {
                background: rgba(255, 255, 255, 0.28);
                transform: scale(1.08);
            }

            #wa-lightbox-download.active {
                display: flex;
            }

            /* Share button — positioned to the right of Download */
            #wa-lightbox-share {
                position: fixed;
                top: 16px;
                left: 64px;
                /* download is at left:16px, 36px wide + 12px gap = 64px */
                width: 36px;
                height: 36px;
                border-radius: 50%;
                background: rgba(255, 255, 255, 0.15);
                border: 1.5px solid rgba(255, 255, 255, 0.3);
                display: none;
                /* shown by JS once src is set */
                align-items: center;
                justify-content: center;
                cursor: pointer;
                z-index: 3;
                transition: background 0.15s, transform 0.15s;
            }

            #wa-lightbox-share:hover {
                background: rgba(255, 255, 255, 0.28);
                transform: scale(1.08);
            }

            #wa-lightbox-share.active {
                display: flex;
            }

            /* Downloading spinner state */
            #wa-lightbox-download.downloading {
                pointer-events: none;
                opacity: 0.6;
            }

            #wa-lightbox-download.downloading svg {
                animation: waLbSpin 0.8s linear infinite;
            }

            @keyframes waLbSpin {
                to {
                    transform: rotate(360deg);
                }
            }

            /* Chat images */
            #chat-messages img {
                cursor: zoom-in;
            }

            /* ── Background content blur ──────────────────────────────────
        Applied to .modal-blur-target when any modal is open.
        Uses filter: blur() rather than backdrop-filter so it works
        on the content behind the overlay, not on the overlay glass.
        ─────────────────────────────────────────────────────────────── */
            // .modal-blur-target {
            //     transition: filter 0.3s cubic-bezier(0.4, 0, 0.2, 1),
            //                 opacity 0.3s cubic-bezier(0.4, 0, 0.2, 1),
            //                 transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            //     will-change: filter, opacity;
            // }

            // .modal-blur-target.blur-active {
            //     filter: blur(6px) brightness(0.85);
            //     opacity: 0.8;
            //     transform: scale(0.995);
            //     user-select: none;
            //     pointer-events: none;
            // }

            /* ── Modal overlay — semi-transparent dark scrim ─────────────
        Replaces the old bg-black/60 backdrop-blur-sm classes.
        We do the blur on the content layer, so the overlay itself
        stays clean for proper glassmorphism feel.
        ─────────────────────────────────────────────────────────────── */
            .modal-fade-overlay {
                background: rgba(0, 0, 0, 0.55);
                animation: modalOverlayIn 0.25s cubic-bezier(0.4, 0, 0.2, 1) both;
            }

            @keyframes modalOverlayIn {
                from {
                    opacity: 0;
                }

                to {
                    opacity: 1;
                }
            }

            /* ── Modal panel entrance animation ─────────────────────────── */
            .modal-glass-panel {
                animation: modalPanelIn 0.3s cubic-bezier(0.34, 1.56, 0.64, 1) both;
                transform-origin: center bottom;
            }

            @keyframes modalPanelIn {
                from {
                    opacity: 0;
                    transform: scale(0.92) translateY(12px);
                }

                to {
                    opacity: 1;
                    transform: scale(1) translateY(0);
                }
            }

            /* ── Alpine x-transition modal panels ───────────────────────── */
            [x-show="contactModalOpen"]>div,
            [x-show="locationModalOpen"]>div,
            [x-show="pollModalOpen"]>div {
                animation: modalPanelIn 0.3s cubic-bezier(0.34, 1.56, 0.64, 1) both;
                transform-origin: center center;
            }

            /* ── Media preview panel scale-in ───────────────────────────── */
            [x-show="previewOpen"]>div {
                animation: previewPanelIn 0.28s cubic-bezier(0.34, 1.4, 0.64, 1) both;
                transform-origin: center center;
            }

            @media (max-width: 767px) {

                /* Conversation list */
                .modal-blur-target>div:first-child {
                    width: 100% !important;
                }

                .modal-blur-target.chat-panel-active>div:first-child {
                    display: none;
                }

                /* Chat panel (the one right after the sidebar, wrapped in x-effect="initChat...") */
                .modal-blur-target:not(.chat-panel-active) [x-effect*="initChat"] {
                    display: none !important;
                }

                [x-show="showContactDetails"] {
                    position: fixed;
                    inset: 0;
                    z-index: 60;
                    width: 100% !important;
                }
            }

            @media (max-width: 480px) {
                [x-show="emojiPickerOpen"]>div {
                    width: min(340px, calc(100vw - 24px)) !important;
                    left: 50% !important;
                    transform: translateX(-50%);
                }

                #chat-messages .max-w-\[70\%\] {
                    max-width: 85%;
                }
            }

            @keyframes previewPanelIn {
                from {
                    opacity: 0;
                    transform: scale(0.88);
                }

                to {
                    opacity: 1;
                    transform: scale(1);
                }
            }

            /* ── Prevent scroll on body when modal is open ───────────────── */
            body:has(.modal-fade-overlay) {
                overflow: hidden;
            }

            /* ── Mobile: slide up on small screens ─────────────────────── */
            @media (max-width: 640px) {
                .modal-glass-panel {
                    animation: modalPanelSlideUp 0.3s cubic-bezier(0.34, 1.2, 0.64, 1) both;
                    transform-origin: center bottom;
                }

                @keyframes modalPanelSlideUp {
                    from {
                        opacity: 0;
                        transform: translateY(40px) scale(0.97);
                    }

                    to {
                        opacity: 1;
                        transform: translateY(0) scale(1);
                    }
                }
            }
        </style>

        <script>
            /**
             * ── Phone-number utilities ─────────────────────────────────────────────────
             *
             * normalisePhone(code, local)
             *   Combines an editable country-code string (e.g. "+91") with the local
             *   number (e.g. "98765 43210") into a clean E.164-style string.
             *   - Strips all non-digits from both parts before composing.
             *   - Prevents duplicate country-code prefix (e.g. "+91+91..." or "9191...").
             *   - If local already starts with the full digit sequence of code, don't prepend.
             *   - Returns e.g. "+919876543210".
             */
            function normalisePhone(code, local) {
                // Normalise code → digit string, e.g. "+91" → "91"
                const codeDigits = (code || '').replace(/\D/g, '');

                // Strip all non-digits from local
                let localDigits = (local || '').replace(/\D/g, '');

                // Deduplicate: if localDigits already starts with the country code, remove it
                if (codeDigits && localDigits.startsWith(codeDigits)) {
                    localDigits = localDigits.slice(codeDigits.length);
                }

                // If both are empty return empty so validation can fire
                if (!codeDigits && !localDigits) return '';

                return '+' + codeDigits + localDigits;
            }
            /**
             * splitPhoneDynamic(digits)
             * ─────────────────────────
             * Splits a raw digit string into { code, number } WITHOUT a hardcoded
             * country-code table. Heuristic: the last 10 digits are the local number,
             * anything before that is the country code. This covers the vast majority
             * of real-world numbers (India, US/CA, UK, etc.) and is fully dynamic per
             * contact — it does NOT assume +91 unless the number has 10 digits or fewer
             * (in which case there's no code info to extract, so +91 stays as a sane
             * default, matching the original UX).
             */
            /**
             * splitPhoneDynamic(raw)
             * Splits digits into { code, number } by treating the last 10 digits as the
             * local number and anything before that as the country code — dynamic per
             * contact, no hardcoded country table.
             */
            function splitPhoneDynamic(raw) {
                const digits = (raw || '').replace(/\D/g, '');
                if (digits.length > 10) {
                    return {
                        code: '+' + digits.slice(0, digits.length - 10),
                        number: digits.slice(-10)
                    };
                }
                return {
                    code: '+91',
                    number: digits
                };
            }

            /**
             * newChatForm()
             * ─────────────
             * Alpine component powering the "Start New Chat" modal:
             *   - live name search against synced WA contacts (from /wa/contacts)
             *   - click a suggestion → auto-fills name + phone (code split dynamically)
             *   - falls back to normal manual entry if nothing matches
             */
            // function newChatForm() {
            //     return {
            //         nameQuery: '',
            //         showSuggestions: false,

            //         contacts: [],
            //         contactsLoaded: false,
            //         contactsLoading: false,

            //         code: '+91',
            //         number: '',

            //         init() {
            //             this.nameQuery = this.$wire.newContactName || '';
            //             this.syncNameToWire();

            //             const existingPhone = this.$wire.newContactPhone || '';
            //             if (existingPhone) {
            //                 const parsed = splitPhoneDynamic(existingPhone);
            //                 this.code = parsed.code;
            //                 this.number = parsed.number;
            //             }
            //             this.syncPhoneToWire();

            //             this.loadContacts();
            //         },

            //         // retry=true means "we already tried a sync, don't loop forever"
            //         loadContacts(retry = false) {
            //             if (this.contactsLoading) return;
            //             this.contactsLoading = true;

            //             fetch('/wa/contacts', {
            //                     headers: {
            //                         'X-Requested-With': 'XMLHttpRequest',
            //                         'Accept': 'application/json'
            //                     },
            //                 })
            //                 .then(r => {
            //                     if (!r.ok) throw new Error('HTTP ' + r.status);
            //                     return r.json();
            //                 })
            //                 .then(data => {
            //                     const list = Array.isArray(data) ? data : (data.contacts || []);
            //                     console.log('[newChatForm] /wa/contacts returned', list.length, 'entries', list.slice(0,
            //                     3));

            //                     const named = list.filter(c => c && c.name && c.phone);
            //                     console.log('[newChatForm] named contacts:', named.length);

            //                     if (named.length > 0) {
            //                         this.contacts = named;
            //                         this.contactsLoaded = true;
            //                         this.contactsLoading = false;
            //                         return;
            //                     }

            //                     // Empty or unnamed — trigger a fresh sync once, then retry
            //                     if (!retry) {
            //                         console.log('[newChatForm] no named contacts yet — triggering sync');
            //                         this.$wire.getWhatsAppContacts();
            //                         setTimeout(() => this.loadContacts(true), 2000);
            //                     } else {
            //                         console.warn('[newChatForm] still no named contacts after sync retry');
            //                         this.contacts = [];
            //                         this.contactsLoading = false;
            //                     }
            //                 })
            //                 .catch(err => {
            //                     console.error('[newChatForm] /wa/contacts fetch failed:', err);
            //                     if (!retry) {
            //                         this.$wire.getWhatsAppContacts();
            //                         setTimeout(() => this.loadContacts(true), 2000);
            //                     } else {
            //                         this.contacts = [];
            //                         this.contactsLoading = false;
            //                     }
            //                 });
            //         },

            //         get filteredContacts() {
            //             const q = this.nameQuery.trim().toLowerCase();
            //             if (q.length < 1) return [];
            //             return this.contacts
            //                 .filter(c => (c.name || '').toLowerCase().includes(q))
            //                 .slice(0, 8);
            //         },

            //         onNameInput() {
            //             this.showSuggestions = this.nameQuery.trim().length >= 1;
            //             this.syncNameToWire();
            //         },

            //         selectContact(c) {
            //             this.nameQuery = c.name;
            //             this.showSuggestions = false;
            //             this.syncNameToWire();

            //             const parsed = splitPhoneDynamic(c.phone);
            //             this.code = parsed.code;
            //             this.number = parsed.number;
            //             this.syncPhoneToWire();
            //         },

            //         syncNameToWire() {
            //             const hidden = document.getElementById('newContactNameHidden');
            //             if (hidden) {
            //                 hidden.value = this.nameQuery;
            //                 hidden.dispatchEvent(new Event('input', {
            //                     bubbles: true
            //                 }));
            //             }
            //         },

            //         syncPhoneToWire() {
            //             const composed = normalisePhone(this.code, this.number);
            //             const hidden = document.getElementById('newContactPhoneHidden');
            //             if (hidden) {
            //                 hidden.value = composed;
            //                 hidden.dispatchEvent(new Event('input', {
            //                     bubbles: true
            //                 }));
            //             }
            //         },

            //         guardCode(evt) {
            //             if (evt.key.length === 1 && !/[+0-9]/.test(evt.key)) evt.preventDefault();
            //         },

            //         handlePaste(evt) {
            //             evt.preventDefault();
            //             const raw = (evt.clipboardData || window.clipboardData).getData('text');
            //             const codeDigits = (this.code || '').replace(/\D/g, '');
            //             let clean = raw.replace(/\D/g, '');
            //             if (codeDigits && clean.startsWith(codeDigits)) {
            //                 clean = clean.slice(codeDigits.length);
            //             }
            //             this.number = clean;
            //             this.syncPhoneToWire();
            //         },
            //     };
            // }
            /**
             * phoneField()
             * Alpine component for the New Chat modal's split country-code + number field.
             * Writes the normalised value into the hidden wire:model.defer input so
             * Livewire sees the clean number on form submit.
             */
            function phoneField() {
                return {
                    code: '+91',
                    number: '',

                    init() {
                        this.hydrateFromWire(this.$wire.newContactPhone);

                        this.$watch('$wire.newContactPhone', (value) => {
                            this.hydrateFromWire(value);
                        });
                    },

                    hydrateFromWire(value) {
                        if (!value) {
                            // Phone was cleared server-side (e.g. name input emptied) — reset UI too
                            this.code = '+91';
                            this.number = '';
                            return;
                        }
                        const parsed = splitPhoneDynamic(value);
                        this.code = parsed.code;
                        this.number = parsed.number;
                    },

                    syncToWire() {
                        const composed = normalisePhone(this.code, this.number);
                        const hidden = document.getElementById('newContactPhoneHidden');
                        if (hidden) {
                            hidden.value = composed;
                            hidden.dispatchEvent(new Event('input', {
                                bubbles: true
                            }));
                        }
                    },

                    guardCode(evt) {
                        if (evt.key.length === 1 && !/[+0-9]/.test(evt.key)) evt.preventDefault();
                    },

                    handlePaste(evt) {
                        evt.preventDefault();
                        const raw = (evt.clipboardData || window.clipboardData).getData('text');
                        const codeDigits = (this.code || '').replace(/\D/g, '');
                        let clean = raw.replace(/\D/g, '');
                        if (codeDigits && clean.startsWith(codeDigits)) clean = clean.slice(codeDigits.length);
                        this.number = clean;
                        this.syncToWire();
                    },
                };
            }

            // WhatsApp-style image lightbox — dynamic sizing based on actual image dimensions
            function waLbOpen(src) {
                const lb = document.getElementById('wa-lightbox');
                const img = document.getElementById('wa-lightbox-img');
                const wrap = document.getElementById('wa-lightbox-wrap');
                const bg = document.getElementById('wa-lightbox-bg');
                const dlBtn = document.getElementById('wa-lightbox-download');
                const shareBtn = document.getElementById('wa-lightbox-share');
                if (!lb || !img || !bg || !wrap) return;

                window._lbOpen = true;
                window._lbSrc = src; // store for waLbDownload() and waLbShare()

                // Set background blur image immediately
                bg.style.backgroundImage = `url('${src}')`;

                // Reset to a clean state before loading
                img.style.cssText = '';
                img.src = '';

                // Start hidden for smooth entrance animation
                wrap.style.opacity = '0';
                wrap.style.transform = 'scale(0.92)';
                wrap.style.transition = 'opacity 0.25s ease, transform 0.25s cubic-bezier(0.34,1.4,0.64,1)';

                // Show the lightbox container (invisible at first)
                lb.classList.add('active');
                document.body.style.overflow = 'hidden';

                // Show download button
                if (dlBtn) {
                    dlBtn.classList.remove('downloading');
                    dlBtn.classList.add('active');
                }
                // Show share button
                if (shareBtn) {
                    shareBtn.classList.add('active');
                }

                // Blur background content

                // Preload image to read natural dimensions, then size the wrapper
                const tempImg = new Image();
                tempImg.onload = function() {
                    const naturalW = tempImg.naturalWidth || 400;
                    const naturalH = tempImg.naturalHeight || 400;

                    // Available canvas: viewport minus safe padding (tighter on mobile)
                    const safePad = window.innerWidth < 640 ? 24 : 48;
                    const maxW = window.innerWidth - safePad * 2;
                    const maxH = window.innerHeight - safePad * 2;

                    // Scale to fit — never upscale beyond the image's natural size
                    const scaleW = Math.min(1, maxW / naturalW);
                    const scaleH = Math.min(1, maxH / naturalH);
                    const scale = Math.min(scaleW, scaleH);

                    let finalW = Math.round(naturalW * scale);
                    let finalH = Math.round(naturalH * scale);

                    // Enforce a minimum display size for very small images (e.g. icons, thumbnails)
                    const minPx = window.innerWidth < 640 ? 120 : 160;
                    if (finalW < minPx && naturalW >= minPx) {
                        const upscale = minPx / finalW;
                        finalW = minPx;
                        finalH = Math.round(finalH * upscale);
                    }

                    // Pin wrapper and image to the computed dimensions
                    wrap.style.width = finalW + 'px';
                    wrap.style.height = finalH + 'px';

                    img.style.cssText = `
                width: ${finalW}px !important;
                height: ${finalH}px !important;
                object-fit: contain !important;
                border-radius: 12px !important;
                display: block !important;
                box-shadow: 0 12px 60px rgba(0,0,0,0.7) !important;
            `;
                    img.src = src;

                    // Animate in
                    requestAnimationFrame(() => requestAnimationFrame(() => {
                        wrap.style.opacity = '1';
                        wrap.style.transform = 'scale(1)';
                    }));
                };

                tempImg.onerror = function() {
                    // Fallback: pure-CSS constraints if dimension preload fails
                    wrap.style.width = '';
                    wrap.style.height = '';
                    img.style.cssText = `
                max-width: min(92vw, 1100px) !important;
                max-height: 88vh !important;
                width: auto !important;
                height: auto !important;
                object-fit: contain !important;
                border-radius: 12px !important;
                display: block !important;
                box-shadow: 0 12px 60px rgba(0,0,0,0.7) !important;
            `;
                    img.src = src;
                    requestAnimationFrame(() => requestAnimationFrame(() => {
                        wrap.style.opacity = '1';
                        wrap.style.transform = 'scale(1)';
                    }));
                };

                tempImg.src = src;
            }

            function waLbClose() {
                const lb = document.getElementById('wa-lightbox');
                const img = document.getElementById('wa-lightbox-img');
                const wrap = document.getElementById('wa-lightbox-wrap');
                const dlBtn = document.getElementById('wa-lightbox-download');
                const shareBtn = document.getElementById('wa-lightbox-share');
                if (!lb || !img) return;

                window._lbOpen = false;
                window._lbSrc = null;

                if (wrap) {
                    wrap.style.opacity = '0';
                    wrap.style.transform = 'scale(0.92)';
                }

                setTimeout(() => {
                    lb.classList.remove('active');
                    img.style.cssText = '';
                    img.src = '';

                    if (wrap) {
                        wrap.style.width = '';
                        wrap.style.height = '';
                        wrap.style.opacity = '';
                        wrap.style.transform = '';
                        wrap.style.transition = '';
                    }

                    if (dlBtn) {
                        dlBtn.classList.remove('active', 'downloading');
                    }
                    if (shareBtn) {
                        shareBtn.classList.remove('active');
                    }

                    const bg = document.getElementById('wa-lightbox-bg');
                    if (bg) bg.style.backgroundImage = '';

                    document.body.style.overflow = '';
                }, 220);
            }
            if ('Notification' in window && Notification.permission === 'default') {
                Notification.requestPermission();
            }

            function notifyNewMessage(title, body, chatId) {
                console.log('[notifyNewMessage] called with:', title, body, chatId);
                console.log('[notifyNewMessage] visibilityState:', document.visibilityState, 'hasFocus:', document.hasFocus(),
                    'permission:', Notification.permission);

                if (document.visibilityState === 'visible' && document.hasFocus()) {
                    console.log('[notifyNewMessage] BLOCKED — tab is visible and focused');
                    return;
                }
                if (!('Notification' in window) || Notification.permission !== 'granted') {
                    console.log('[notifyNewMessage] BLOCKED — permission not granted');
                    return;
                }

                const n = new Notification(title, {
                    body: body,
                    icon: '/favicon.ico',
                    tag: `chat-${chatId}-${Date.now()}`, // reusing tag prevents duplicate stacking per chat
                });

                console.log('[notifyNewMessage] Notification object created:', n);

                n.onclick = () => {
                    window.focus();
                    // optional: navigate/switch to that chat
                    window.dispatchEvent(new CustomEvent('open-chat', {
                        detail: {
                            chatId
                        }
                    }));
                    n.close();
                };
            }
            /**
             * Download the currently previewed image.
             *
             * Strategy:
             *   1. Derive a clean filename from the URL (falls back to "image.jpg").
             *   2. Try fetch() + blob URL — works for same-origin and CORS-enabled URLs
             *      (most S3/CDN setups serving WhatsApp media include Access-Control-Allow-Origin).
             *   3. If fetch fails (e.g. opaque cross-origin), fall back to a plain <a download>
             *      click — the browser will still save the file (it just may not rename it).
             */
            function waLbDownload() {
                const src = window._lbSrc;
                const dlBtn = document.getElementById('wa-lightbox-download');
                if (!src) return;

                // Derive a sensible filename from the URL path
                let filename = 'image.jpg';
                try {
                    const u = new URL(src, window.location.href);
                    const parts = u.pathname.split('/').filter(Boolean);
                    const last = parts[parts.length - 1] || '';
                    // Strip query-string artifacts from filename
                    const clean = last.split('?')[0];
                    if (clean && /\.\w{2,5}$/.test(clean)) {
                        filename = decodeURIComponent(clean);
                    } else if (clean) {
                        filename = decodeURIComponent(clean) + '.jpg';
                    }
                } catch (_) {
                    /* keep default */
                }

                // Show spinner while downloading
                if (dlBtn) dlBtn.classList.add('downloading');

                fetch(src, {
                        mode: 'cors',
                        credentials: 'omit'
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('fetch failed');
                        return res.blob();
                    })
                    .then(blob => {
                        const blobUrl = URL.createObjectURL(blob);
                        const a = document.createElement('a');
                        a.href = blobUrl;
                        a.download = filename;
                        a.style.display = 'none';
                        document.body.appendChild(a);
                        a.click();
                        // Revoke after a tick to let the browser pick up the download
                        setTimeout(() => {
                            URL.revokeObjectURL(blobUrl);
                            a.remove();
                        }, 200);
                    })
                    .catch(() => {
                        // CORS fallback: plain anchor click — browser saves with server filename
                        const a = document.createElement('a');
                        a.href = src;
                        a.download = filename;
                        a.target = '_blank';
                        a.rel = 'noopener';
                        a.style.display = 'none';
                        document.body.appendChild(a);
                        a.click();
                        setTimeout(() => a.remove(), 200);
                    })
                    .finally(() => {
                        if (dlBtn) dlBtn.classList.remove('downloading');
                    });
            }
            /**
             * Convenience wrapper used by the Alpine-based lightbox in message-media.blade.php.
             * Accepts the URL directly rather than reading from window._lbSrc.
             */
            function waLbDownloadUrl(src) {
                const prev = window._lbSrc;
                window._lbSrc = src;
                waLbDownload();
                // Restore so the main lightbox state is unaffected if it's also open
                setTimeout(() => {
                    if (window._lbSrc === src) window._lbSrc = prev;
                }, 500);
            }

            /**
             * Share the currently-previewed image from the lightbox.
             *
             * Strategy:
             *   1. Use the native Web Share API (navigator.share) if available — shows OS share sheet.
             *   2. If the browser supports sharing files (canShare), fetch the image as a Blob and share it.
             *   3. Fall back to copying the URL to clipboard and showing a toast.
             */
            async function waLbShare() {
                const src = window._lbSrc;
                if (!src) return;

                // Derive a clean filename
                let filename = 'image.jpg';
                try {
                    const u = new URL(src, window.location.href);
                    const parts = u.pathname.split('/').filter(Boolean);
                    const last = (parts[parts.length - 1] || '').split('?')[0];
                    if (last) filename = decodeURIComponent(last);
                    if (!/\.\w{2,5}$/.test(filename)) filename += '.jpg';
                } catch (_) {}

                // Try native Web Share API with file
                if (navigator.share) {
                    try {
                        // Attempt to share as a file blob (supported on Chrome Android, Safari iOS)
                        const res = await fetch(src, {
                            mode: 'cors',
                            credentials: 'omit'
                        });
                        if (res.ok) {
                            const blob = await res.blob();
                            const file = new File([blob], filename, {
                                type: blob.type
                            });
                            if (navigator.canShare && navigator.canShare({
                                    files: [file]
                                })) {
                                await navigator.share({
                                    files: [file],
                                    title: filename
                                });
                                return;
                            }
                        }
                    } catch (_) {}

                    // Fall back to sharing just the URL via Web Share API
                    try {
                        await navigator.share({
                            url: src,
                            title: filename
                        });
                        return;
                    } catch (e) {
                        if (e.name === 'AbortError') return; // user cancelled — don't fall through
                    }
                }

                // Final fallback: copy URL to clipboard and show toast
                try {
                    await navigator.clipboard.writeText(src);
                    // Dispatch a toast if the toast helper is available
                    if (window.dispatchEvent) {
                        window.dispatchEvent(new CustomEvent('toast', {
                            detail: {
                                type: 'success',
                                message: 'Image link copied to clipboard!'
                            }
                        }));
                    }
                } catch (_) {
                    // Last resort: prompt with the URL
                    window.prompt('Copy image URL:', src);
                }
            }

            /**
             * waMediaDownload(src, type, triggerEl?)
             * ─────────────────────────────────────
             * Generic one-click download for images, videos, audio, and GIFs rendered in
             * message bubbles.  Shares the same fetch-blob → fallback-anchor strategy as
             * waLbDownload() but is self-contained and accepts the URL directly.
             *
             * @param {string}      src        — full URL to the media file
             * @param {string}      type       — 'image' | 'video' | 'audio'  (for fallback ext)
             * @param {HTMLElement} [triggerEl] — optional button element; shows a spinner while active
             */
            function waMediaDownload(src, type, triggerEl) {
                if (!src) return;
                // ── Derive filename ────────────────────────────────────────────
                const fallbackExts = {
                    image: '.jpg',
                    video: '.mp4',
                    audio: '.ogg'
                };
                let filename = 'media' + (fallbackExts[type] || '');
                try {
                    const u = new URL(src, window.location.href);
                    const parts = u.pathname.split('/').filter(Boolean);
                    const last = (parts[parts.length - 1] || '').split('?')[0];
                    if (last && /\.\w{2,5}$/.test(last)) {
                        filename = decodeURIComponent(last);
                    } else if (last) {
                        filename = decodeURIComponent(last) + (fallbackExts[type] || '');
                    }
                } catch (_) {
                    /* keep default */
                }

                // ── Spinner state ──────────────────────────────────────────────
                const svgIcon = triggerEl ? triggerEl.querySelector('svg') : null;
                const spinnerHTML = `<svg class="animate-spin" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
            <path stroke-linecap="round" d="M12 2a10 10 0 0 1 10 10" opacity="0.4"/>
            <path stroke-linecap="round" d="M12 2a10 10 0 0 0-10 10" opacity="0.85"/>
        <\/svg>`;
                const originalHTML = svgIcon ? svgIcon.outerHTML : null;
                if (triggerEl) {
                    triggerEl.disabled = true;
                    triggerEl.style.pointerEvents = 'none';
                    if (svgIcon) svgIcon.outerHTML = spinnerHTML;
                }

                const restore = () => {
                    if (!triggerEl) return;
                    triggerEl.disabled = false;
                    triggerEl.style.pointerEvents = '';
                    if (originalHTML) {
                        const spin = triggerEl.querySelector('svg');
                        if (spin) spin.outerHTML = originalHTML;
                    }
                };

                // ── Fetch + blob (handles same-origin & CORS-enabled CDNs) ─────
                fetch(src, {
                        mode: 'cors',
                        credentials: 'omit'
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('fetch ' + res.status);
                        return res.blob();
                    })
                    .then(blob => {
                        const blobUrl = URL.createObjectURL(blob);
                        const a = document.createElement('a');
                        a.href = blobUrl;
                        a.download = filename;
                        a.style.display = 'none';
                        document.body.appendChild(a);
                        a.click();
                        setTimeout(() => {
                            URL.revokeObjectURL(blobUrl);
                            a.remove();
                        }, 300);
                    })
                    .catch(() => {
                        // CORS fallback: plain anchor — browser saves the file
                        const a = document.createElement('a');
                        a.href = src;
                        a.download = filename;
                        a.target = '_blank';
                        a.rel = 'noopener';
                        a.style.display = 'none';
                        document.body.appendChild(a);
                        a.click();
                        setTimeout(() => a.remove(), 300);
                    })
                    .finally(restore);
            }

            function waLbAttach() {
                document.querySelectorAll('#chat-messages img:not([data-lb])').forEach(img => {
                    img.setAttribute('data-lb', '1');
                    img.addEventListener('click', function(e) {
                        e.stopPropagation();
                        waLbOpen(this.src);
                    });
                });
            }
            document.addEventListener('DOMContentLoaded', waLbAttach);
            document.addEventListener('livewire:init', () => {
                Livewire.hook('commit', ({
                    succeed
                }) => {
                    succeed(() => queueMicrotask(waLbAttach));
                });


                // Real-time: listen for message-status-updated dispatched by Livewire PHP handler.
                // This fires INSTANTLY (no page refresh) to update ticks in the DOM.
                //             Livewire.on('message-status-updated', (payload) => {
                //                 // Livewire 3 wraps dispatch payload in an array
                //                 const data = Array.isArray(payload) ? payload[0] : payload;
                //                 const id = data?.id;
                //                 const status = data?.status;
                //                 if (!id || !status) return;

                //                 const tickEl = document.querySelector(`[data-msg-tick="${id}"]`);
                //                 if (!tickEl) return;

                //                 const svgSent =
                //                     `<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 18 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 6l3.5 3.5L12 1"/><\/svg>`;
                //                 const svgDelivered =
                //                     `<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 18 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 6l3.5 3.5L12 1"/><path d="M5 6l3.5 3.5L16 1"/><\/svg>`;
                //                 const svgRead =
                //                     `<svg class="w-[14px] h-[14px] text-[#53bdeb] flex-shrink-0" viewBox="0 0 18 11" fill="currentColor"><path d="M1 6l3.5 3.5L12 1"/><path d="M5 6l3.5 3.5L16 1" opacity="0.9"/><\/svg>`;
                //                 const svgFailed =
                //                     `<svg class="w-[14px] h-[14px] text-red-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/><\/svg>`;
                //                 const svgSending =
                //                     `<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/><\/svg>`;

                //                 const map = {
                //                     sent: svgSent,
                //                     delivered: svgDelivered,
                //                     read: svgRead,
                //                     failed: svgFailed,
                //                     sending: svgSending
                //                 };
                //                 if (map[status]) tickEl.innerHTML = map[status];
                //             });

                // ── WA Contacts: receive signal from PHP, fetch data, update Alpine state ──────
                // PHP stores contacts in session then fires 'wa-contacts-fetch' (tiny signal, no payload).
                // We fetch /wa/contacts directly (bypasses Livewire size limits for 1000+ contacts).
                // On success/failure we fire 'wa-contacts-loaded' to update the Alpine chatApp state.
                window.addEventListener('wa-contacts-fetch', function() {
                    fetch('/wa/contacts', {
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json'
                            }
                        })
                        .then(function(r) {
                            if (!r.ok) throw new Error('HTTP ' + r.status);
                            return r.json();
                        })
                        .then(function(data) {
                            window.dispatchEvent(new CustomEvent('wa-contacts-loaded', {
                                detail: {
                                    contacts: data.contacts || [],
                                    error: null
                                }
                            }));
                        })
                        .catch(function(err) {
                            window.dispatchEvent(new CustomEvent('wa-contacts-loaded', {
                                detail: {
                                    contacts: [],
                                    error: 'Failed to load contacts: ' + err.message
                                }
                            }));
                        });
                });

                // ── WA Contacts: update chatApp Alpine state when contacts arrive ────────────
                window.addEventListener('wa-contacts-loaded', function(e) {
                    var detail = e.detail || {};
                    var contacts = detail.contacts || [];
                    var error = detail.error || null;

                    // Try Alpine v3 public API first (most reliable)
                    var rootEl = document.querySelector('[x-data]');
                    if (rootEl && window.Alpine && Alpine.$data) {
                        try {
                            var data = Alpine.$data(rootEl);
                            if ('waContacts' in data) {
                                data.waContactsLoading = false;
                                data.waContactsError = error || '';
                                if (!error) data.waContacts = contacts;
                                return;
                            }
                        } catch (e2) {}
                    }

                    // Fallback: walk _x_dataStack (works in Alpine 3.x)
                    if (rootEl && rootEl._x_dataStack) {
                        rootEl._x_dataStack.forEach(function(scope) {
                            if ('waContacts' in scope) {
                                scope.waContactsLoading = false;
                                scope.waContactsError = error || '';
                                if (!error) scope.waContacts = contacts;
                            }
                        });
                    }
                });
            });
            window.addEventListener('scroll-to-bottom', () => {
                setTimeout(() => {
                    const container = document.getElementById('chat-messages');
                    if (container) {
                        container.scrollTop = container.scrollHeight;
                    }
                }, 50);
            });

            /**
             * Real-time tick updater — listens for message-status-updated events dispatched
             * by Livewire's onMessageStatusUpdated() and directly mutates the SVG tick in
             * the DOM without waiting for a full Livewire re-render cycle.
             *
             * This gives instant WhatsApp-like tick feedback: single → double → blue ticks.
             */
            window.addEventListener('message-status-updated', (e) => {
                const {
                    id,
                    status
                } = e.detail || (e.detail?.[0]) || {};
                if (!id || !status) return;

                // The message wrapper has wire:key="msg-{id}" so its outer div has
                // a data-id attribute injected by Livewire. We also tag the tick container.
                const tickEl = document.querySelector(`[data-msg-tick="${id}"]`);
                if (!tickEl) return;

                const svgSent =
                    `<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 18 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 6l3.5 3.5L12 1"/><\/svg>`;
                const svgDelivered =
                    `<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 18 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 6l3.5 3.5L12 1"/><path d="M5 6l3.5 3.5L16 1"/><\/svg>`;
                const svgRead =
                    `<svg class="w-[14px] h-[14px] text-[#53bdeb] flex-shrink-0" viewBox="0 0 18 11" fill="currentColor"><path d="M1 6l3.5 3.5L12 1"/><path d="M5 6l3.5 3.5L16 1" opacity="0.9"/><\/svg>`;
                const svgFailed =
                    `<svg class="w-[14px] h-[14px] text-red-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/><\/svg>`;
                const svgSending =
                    `<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/><\/svg>`;

                const svgMap = {
                    sent: svgSent,
                    delivered: svgDelivered,
                    read: svgRead,
                    failed: svgFailed,
                    sending: svgSending
                };
                if (svgMap[status]) {
                    tickEl.innerHTML = svgMap[status];
                }
            });
            // Make initBlur available at root chatApp scope
            function initBlur() {
                const root = document.querySelector('[x-data="chatApp()"]');
                if (!root) return;
                const target = root.querySelector('.modal-blur-target');
                if (!target) return;

                // Watch for any modal overlay appearing in DOM
                const observer = new MutationObserver(() => {
                    const anyOpen = !!document.querySelector(
                        '[data-livewire-modal], .modal-fade-overlay'
                    );
                    // if (anyOpen) {
                    //     target.classList.add('blur-active');
                    //     target.style.pointerEvents = 'none';
                    // } else {
                    //     target.classList.remove('blur-active');
                    //     target.style.pointerEvents = '';
                    // }
                });
                observer.observe(document.body, {
                    childList: true,
                    subtree: false
                });
            }
            document.addEventListener('alpine:init', () => {

                // ── Audio Player Component (used by message-media.blade.php) ──
                Alpine.data('audioPlayer', () => ({
                    playing: false,
                    progress: 0,
                    currentTime: '0:00',
                    duration: '',
                    _audio: null,

                    init(audioEl) {
                        this._audio = audioEl;
                        if (!this._audio) return; // ← add this
                        this._audio.addEventListener('timeupdate', () => {
                            if (this._audio.duration) {
                                this.progress = (this._audio.currentTime / this._audio.duration) *
                                    100;
                                this.currentTime = this._fmt(this._audio.currentTime);
                            }
                        });
                        this._audio.addEventListener('loadedmetadata', () => {
                            this.duration = this._fmt(this._audio.duration);
                        });
                        this._audio.addEventListener('ended', () => {
                            this.playing = false;
                            this.progress = 0;
                        });
                    },

                    toggle() {
                        if (!this._audio) return;
                        if (this.playing) {
                            this._audio.pause();
                            this.playing = false;
                        } else {
                            this._audio.play();
                            this.playing = true;
                        }
                    },

                    seek(e) {
                        if (!this._audio || !this._audio.duration) return;
                        const rect = e.currentTarget.getBoundingClientRect();
                        const pct = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width));
                        this._audio.currentTime = pct * this._audio.duration;
                    },

                    _fmt(s) {
                        if (!s || isNaN(s)) return '0:00';
                        const m = Math.floor(s / 60);
                        const sec = Math.floor(s % 60).toString().padStart(2, '0');
                        return m + ':' + sec;
                    },
                }));

                // ── Video Player Component (used by message-media.blade.php) ──
                Alpine.data('videoPlayer', () => ({
                    playing: false,
                    progress: 0,
                    currentTime: '0:00',
                    duration: '',
                    buffering: false,
                    muted: false,
                    hasError: false,
                    ended: false,
                    _video: null,

                    init(videoEl) {
                        this._video = videoEl;
                        if (!this._video) return; // ← add this
                        this._video.addEventListener('timeupdate', () => {
                            if (this._video.duration) {
                                this.progress = (this._video.currentTime / this._video.duration) *
                                    100;
                                this.currentTime = this._fmt(this._video.currentTime);
                            }
                        });

                        this._video.addEventListener('loadedmetadata', () => {
                            if (this._video.duration && isFinite(this._video.duration)) {
                                this.duration = this._fmt(this._video.duration);
                            }
                        });

                        this._video.addEventListener('play', () => {
                            this.playing = true;
                            this.ended = false;
                        });
                        this._video.addEventListener('pause', () => {
                            this.playing = false;
                        });
                        this._video.addEventListener('waiting', () => {
                            this.buffering = true;
                        });
                        this._video.addEventListener('canplay', () => {
                            this.buffering = false;
                        });
                        this._video.addEventListener('error', () => {
                            this.hasError = true;
                            this.buffering = false;
                        });
                    },

                    onEnded() {
                        this.playing = false;
                        this.ended = true;
                        this.progress = 100;
                    },

                    onTimeUpdate() {
                        // handled in init listener
                    },

                    onMetadata() {
                        // handled in init listener
                    },

                    togglePlay() {
                        if (!this._video || this.hasError) return;
                        if (this.playing) {
                            this._video.pause();
                        } else {
                            this._video.play().catch(() => {
                                this.hasError = true;
                            });
                            this.ended = false;
                        }
                    },

                    toggleMute() {
                        if (!this._video) return;
                        this.muted = !this.muted;
                        this._video.muted = this.muted;
                    },

                    seekBar(e) {
                        if (!this._video || !this._video.duration) return;
                        const rect = e.currentTarget.getBoundingClientRect();
                        const pct = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width));
                        this._video.currentTime = pct * this._video.duration;
                    },

                    toggleFullscreen(container) {
                        if (!this._video) return;
                        const el = this._video; // use video element for fullscreen
                        try {
                            if (!document.fullscreenElement) {
                                (el.requestFullscreen || el.webkitRequestFullscreen || el
                                    .mozRequestFullScreen).call(el);
                            } else {
                                (document.exitFullscreen || document.webkitExitFullscreen || document
                                    .mozCancelFullScreen).call(document);
                            }
                        } catch (e) {
                            /* unsupported */
                        }
                    },

                    _fmt(s) {
                        if (!s || isNaN(s) || !isFinite(s)) return '0:00';
                        const m = Math.floor(s / 60);
                        const sec = Math.floor(s % 60).toString().padStart(2, '0');
                        return m + ':' + sec;
                    },
                }));

                Alpine.data('chatApp', () => ({
                    viewers: [],
                    typingText: '',
                    typingTimer: null,
                    currentChatId: null,
                    channel: null,
                    internalNote: @entangle('internalNote'),
                    showContactDetails: @entangle('showContactDetails').defer,
                    optimisticActiveId: null,
                    chatLoading: false,
                    _optimisticEl: null, // holds the injected optimistic bubble DOM node

                    init() {
                        this.$el.addEventListener('_remove-optimistic', () => this._removeOptimistic());
                        document.addEventListener('livewire:navigated', () => this._removeOptimistic());

                        // Fires on EVERY change to activeConversationId — including renderless
                        // selectConversation() calls, page-load restores, back/forward, everything.
                        // This no longer depends on the server having rendered the chat panel yet.
                        this.$watch('$wire.activeConversationId', (value) => this.initChat(value));

                        // Cover true first paint too
                        this.initChat(this.$wire.activeConversationId);
                    },

                    /* ── Optimistic send: inject a bubble instantly on submit ── */
                    optimisticSend(event) {
                        // Only for text messages (not attachments, not internal notes)
                        const textarea = event.target.querySelector(
                            'textarea[wire\\:model\\.defer="messageBody"], textarea[x-model="messageBody"], textarea'
                        );
                        const body = textarea ? textarea.value.trim() : (this.$wire.messageBody || '')
                            .trim();
                        if (!body || this.internalNote) return;

                        const container = document.getElementById('chat-messages');
                        if (!container) return;

                        // Remove any previous un-resolved optimistic bubble
                        this._removeOptimistic();

                        const now = new Date();
                        const timeStr = now.toLocaleTimeString([], {
                            hour: '2-digit',
                            minute: '2-digit'
                        });

                        // Build a bubble that matches the real outgoing bubble styling exactly
                        const bubble = document.createElement('div');
                        bubble.id = '__optimistic_msg';
                        bubble.className = 'flex justify-end';
                        bubble.innerHTML = `
                <div class="relative max-w-[75%]">
                    <div class="bg-[#d9fdd3] text-[#111b21] px-3 py-2 rounded-tl-2xl rounded-bl-2xl rounded-br-2xl shadow-sm" style="min-width:80px">
                        <p class="text-sm whitespace-pre-wrap break-words">${body.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')}<\/p>
                        <div class="flex items-center justify-end gap-1 mt-0.5">
                            <span class="text-[10px] text-[#667781]">${timeStr}<\/span>
                            <span id="__optimistic_tick">
                                <svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/><\/svg>
                            <\/span>
                        <\/div>
                    <\/div>
                    <div class="absolute top-0 -right-[6px] w-0 h-0 border-t-[8px] border-t-[#d9fdd3] border-r-[6px] border-r-transparent"><\/div>
                <\/div>`;

                        container.appendChild(bubble);
                        container.scrollTop = container.scrollHeight;
                        this._optimisticEl = bubble;
                    },

                    _removeOptimistic() {
                        if (this._optimisticEl) {
                            this._optimisticEl.remove();
                            this._optimisticEl = null;
                        }
                        const stale = document.getElementById('__optimistic_msg');
                        if (stale) stale.remove();
                    },
                    _loadSeq: 0,
                    // AFTER
                    initChat(chatId) {
                        if (!chatId) {
                            this.leaveChannel();
                            this.currentChatId = null;
                            this.chatLoading = false;
                            return;
                        }
                        if (chatId === this.currentChatId) return;

                        this.optimisticActiveId = chatId;

                        this._removeOptimistic();
                        this.leaveChannel();
                        this.currentChatId = chatId;
                        this.joinChannel(chatId);
                    },

                    // new helper, replaces the inline "chatLoading = false"
                    onChatReady() {
                        // scroll-to-bottom is our real "load finished" signal — always trust
                        // the LATEST one, since _loadSeq was already bumped by the newest initChat()
                        this.chatLoading = false;
                    },

                    joinChannel(chatId) {

                        if (!window.Echo || !chatId) return;

                        this.channel = window.Echo.join(
                                `${window.__broadcastTenant || 'app'}.chat.${chatId}`)
                            .here(users => {
                                this.viewers = users.filter(u => u.id != {{ auth()->id() }});
                            })
                            .joining(user => {
                                if (user.id != {{ auth()->id() }} && !this.viewers.find(u => u.id ===
                                        user.id)) {
                                    this.viewers.push(user);
                                }
                            })
                            .leaving(user => {
                                this.viewers = this.viewers.filter(u => u.id !== user.id);
                            })
                            .listenForWhisper('typing', e => {
                                this.typingText = `${e.name} is typing...`;
                                clearTimeout(this.typingTimer);
                                this.typingTimer = setTimeout(() => {
                                    this.typingText = '';
                                }, 2500);
                            })
                            // ── Belt-and-suspenders: also handle Echo events directly in JS ──
                            // Livewire's getListeners() handles the server-side re-render.
                            // These listeners provide the instant JS-side DOM update for ticks
                            // AND trigger Livewire refresh for new messages — both paths together
                            // give a smooth WhatsApp-like experience with no page refresh.
                            .listen('.message.status', (e) => {
                                // Instantly update the tick SVG in the DOM
                                const tickEl = document.querySelector(`[data-msg-tick="${e.id}"]`);
                                if (tickEl) {
                                    const svgSent =
                                        `<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 18 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 6l3.5 3.5L12 1"/><\/svg>`;
                                    const svgDelivered =
                                        `<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 18 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 6l3.5 3.5L12 1"/><path d="M5 6l3.5 3.5L16 1"/><\/svg>`;
                                    const svgRead =
                                        `<svg class="w-[14px] h-[14px] text-[#53bdeb] flex-shrink-0" viewBox="0 0 18 11" fill="currentColor"><path d="M1 6l3.5 3.5L12 1"/><path d="M5 6l3.5 3.5L16 1" opacity="0.9"/><\/svg>`;
                                    const svgFailed =
                                        `<svg class="w-[14px] h-[14px] text-red-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/><\/svg>`;
                                    const svgSending =
                                        `<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/><\/svg>`;
                                    const map = {
                                        sent: svgSent,
                                        delivered: svgDelivered,
                                        read: svgRead,
                                        failed: svgFailed,
                                        sending: svgSending
                                    };
                                    if (map[e.status]) tickEl.innerHTML = map[e.status];
                                }
                            })
                            //                     .listen('.message.received', (e) => {
                            //                     console.log('[Echo] message.received fired', e);
                            //                         // New inbound message — bust cache then re-render via onNewMessage()
                            //                         // which increments _refreshTick (forcing Livewire to re-render) and
                            //                         // busts the per-user message cache so fresh rows are fetched.
                            //                         // IMPORTANT: only call this on the inbox component itself — Livewire.all()
                            //                         // returns every mounted component on the page (notification widgets, etc.)
                            //                         // and calling onNewMessage() on a component that doesn't define it throws
                            //                         // a real server-side 500 (the JS try/catch only hides the client-side error,
                            //                         // not the failed network request).
                            //                         if (window.Livewire) {
                            //                             window.Livewire.all().forEach(c => {
                            //                                 if (c.name === 'inbox') {
                            //                                     try {
                            //                                         c.$wire.onNewMessage();
                            //                                     } catch (e) {}
                            //                                 }
                            //                             });
                            //                         }
                            //                    console.log('[Notify] permission:', Notification.permission,
                            //              'visible:', document.visibilityState);
                            //                     notifyNewMessage(
                            //     'New message', // no contact name in payload — hardcode for now, or look up from conversation_id
                            //     e.body ?? 'You have a new WhatsApp message',
                            //     e.conversation_id
                            // );
                            //                     })
                            .listen('.message.sent', (e) => {
                                // Outbound message sent by a team member — same refresh path.
                                if (window.Livewire) {
                                    window.Livewire.all().forEach(c => {
                                        if (c.name === 'inbox') {
                                            try {
                                                c.$wire.onNewMessage();
                                            } catch (e) {}
                                        }
                                    });
                                }
                            })
                            .listen('.media.shared', () => {
                                if (window.Livewire) {
                                    window.Livewire.all().forEach(c => {
                                        if (c.name === 'inbox') {
                                            try {
                                                c.$wire.onNewMessage();
                                            } catch (e) {}
                                        }
                                    });
                                }
                            }).error((error) => console.error('[Echo] channel join error:', error));

                        // Update WS status indicator
                        const el = document.getElementById('ws-status');
                        if (el) el.textContent = 'Real-time active ✓';
                    },

                    leaveChannel() {
                        if (this.channel && this.currentChatId) {
                            window.Echo.leave(`chat.${this.currentChatId}`);
                            this.channel = null;
                            this.viewers = [];
                            this.typingText = '';
                        }
                    },

                    whisperTyping() {
                        if (this.channel) {
                            this.channel.whisper('typing', {
                                name: '{{ addslashes(auth()->user()->name) }}'
                            });
                        }
                    },

                    scrollToBottom() {
                        this.$nextTick(() => {
                            const el = document.getElementById('chat-messages');
                            if (el) el.scrollTop = el.scrollHeight;
                        });
                    },

                    // ── Assign / Unassign confirmation modals ────────────────
                    assignConfirmOpen: false,
                    assignConfirmConvId: null,
                    assignConfirmUserId: null,
                    assignConfirmUserName: '',
                    assigningInFlight: false,

                    unassignConfirmOpen: false,
                    unassignConfirmConvId: null,
                    unassignConfirmUserId: null,
                    unassignConfirmUserName: '',
                    unassigningInFlight: false,

                    openAssignConfirm(convId, userId, userName, selectEl) {
                        if (!userId) return;
                        this.assignConfirmConvId = convId;
                        this.assignConfirmUserId = userId;
                        this.assignConfirmUserName = userName;
                        this.assignConfirmOpen = true;
                        if (selectEl) selectEl.value = '';
                    },

                    openUnassignConfirm(convId, userId, userName) {
                        this.unassignConfirmConvId = convId;
                        this.unassignConfirmUserId = userId;
                        this.unassignConfirmUserName = userName;
                        this.unassignConfirmOpen = true;
                    },
                }));

                // ── Attachment + Emoji + Audio Recording UI ──────────────────
                Alpine.data('attachmentUI', () => ({
                    // Attachment menu
                    attachMenuOpen: false,

                    attachMenuStyle: 'position:fixed; z-index:9999; transform-origin:bottom left;',

                    openAttachMenu(triggerEl) {
                        const rect = triggerEl.getBoundingClientRect();
                        const menuWidth = 240;
                        const menuHeight = 540; // approx height of all 7 menu items
                        const gap = 12;

                        let left = rect.left;
                        let bottom = window.innerHeight - rect.top + gap;

                        // Prevent clipping off right edge
                        if (left + menuWidth > window.innerWidth - 8) {
                            left = window.innerWidth - menuWidth - 8;
                        }
                        // Ensure left is never negative
                        if (left < 8) left = 8;

                        this.attachMenuStyle =
                            `position:fixed; z-index:9999; transform-origin:bottom left; left:${left}px; bottom:${bottom}px; width:${menuWidth}px;`;
                        this.attachMenuOpen = true;
                    },


                    // Preview modal
                    previewOpen: false,
                    previewSrc: '',
                    previewType: '',
                    previewFileName: '',
                    previewFileSize: '',
                    previewFileIcon: '📎',
                    pendingFile: null,
                    pendingFiles: [],

                    // Ensure the caption/preview modal is never shown on first mount.
                    // Without this, a race between Alpine init and Livewire hydration can
                    // leave previewOpen = true with no file, showing an empty caption modal
                    // on first login (disappears after a page refresh).
                    init() {
                        this.previewOpen = false;
                        this.pendingFile = null;
                        this.pendingFiles = [];
                        this.previewSrc = '';
                        this.previewType = '';
                    },

                    // Emoji picker
                    emojiPickerOpen: false,
                    emojiSearch: '',
                    activeEmojiCat: 0,
                    recentEmojis: JSON.parse(localStorage.getItem('wa_crm_recent_emojis') || '[]'),
                    emojiCategories: [{
                            name: 'Smileys',
                            icon: '😀',
                            emojis: ['😀', '😃', '😄', '😁', '😆', '😅', '🤣', '😂', '🙂', '🙃', '😉',
                                '😊', '😇', '🥰', '😍', '🤩', '😘', '😗', '😚', '😙', '🥲', '😋',
                                '😛', '😜', '🤪', '😝', '🤑', '🤗', '🤭', '🤫', '🤔', '🤐', '🤨',
                                '😐', '😑', '😶', '😏', '😒', '🙄', '😬', '🤥', '😌', '😔', '😪',
                                '🤤', '😴', '😷', '🤒', '🤕', '🤢', '🤮', '🤧', '🥵', '🥶', '🥴',
                                '😵', '🤯', '🤠', '🥳', '🥸', '😎', '🤓', '🧐', '😕', '😟', '🙁',
                                '☹️', '😮', '😯', '😲', '😳', '🥺', '😦', '😧', '😨', '😰', '😥',
                                '😢', '😭', '😱', '😖', '😣', '😞', '😓', '😩', '😫', '🥱', '😤',
                                '😡', '😠', '🤬', '😈', '👿'
                            ]
                        },
                        {
                            name: 'People',
                            icon: '👋',
                            emojis: ['👋', '🤚', '🖐️', '✋', '🖖', '👌', '🤌', '🤏', '✌️', '🤞', '🤟',
                                '🤘', '🤙', '👈', '👉', '👆', '🖕', '👇', '☝️', '👍', '👎', '✊',
                                '👊', '🤛', '🤜', '👏', '🙌', '👐', '🤲', '🤝', '🙏', '✍️', '💅',
                                '🤳', '💪', '🦾', '🦵', '🦶', '👂', '🦻', '👃', '🫀', '🫁', '🧠',
                                '🦷', '🦴', '👀', '👁️', '👅', '👄', '💋', '🩸', '👶', '🧒', '👦',
                                '👧', '🧑', '👱', '👨', '🧔', '👩', '🧓', '👴', '👵'
                            ]
                        },
                        {
                            name: 'Animals',
                            icon: '🐶',
                            emojis: ['🐶', '🐱', '🐭', '🐹', '🐰', '🦊', '🐻', '🐼', '🐨', '🐯', '🦁',
                                '🐮', '🐷', '🐸', '🐵', '🐔', '🐧', '🐦', '🐤', '🦆', '🦅', '🦉',
                                '🦇', '🐺', '🐗', '🐴', '🦄', '🐝', '🐛', '🦋', '🐌', '🐞', '🐜',
                                '🦟', '🦗', '🕷️', '🦂', '🐢', '🐍', '🦎', '🐙', '🦑', '🦐', '🦞',
                                '🦀', '🐡', '🐠', '🐟', '🐬', '🐳', '🐋', '🦈', '🐊', '🐅', '🐆',
                                '🦓', '🦍', '🐘', '🦛', '🦏', '🐪', '🐫', '🦒', '🦘', '🐃', '🐂',
                                '🐄', '🐎', '🐖', '🐏', '🐑', '🦙', '🐐', '🦌', '🐕', '🐩', '🐈',
                                '🐓', '🦃', '🦚', '🦜', '🦢', '🦩', '🕊️', '🐇', '🦝', '🦨', '🦡',
                                '🦦', '🦥', '🐁', '🐀', '🐿️', '🦔'
                            ]
                        },
                        {
                            name: 'Food',
                            icon: '🍎',
                            emojis: ['🍎', '🍊', '🍋', '🍇', '🍓', '🫐', '🍈', '🍒', '🍑', '🥭', '🍍',
                                '🥥', '🥝', '🍅', '🍆', '🥑', '🥦', '🥬', '🥒', '🌶️', '🧄', '🧅',
                                '🥔', '🍠', '🥐', '🥯', '🍞', '🥖', '🥨', '🧀', '🥚', '🍳', '🧈',
                                '🥞', '🧇', '🥓', '🥩', '🍗', '🍖', '🌭', '🍔', '🍟', '🍕', '🥙',
                                '🧆', '🍿', '🧂', '🥫', '🍱', '🍣', '🍜', '🍲', '🥘', '🍛', '🍝',
                                '🥟', '🦪', '🍤', '🍙', '🍚', '🍥', '🥮', '🍢', '🧁', '🍰', '🎂',
                                '🍮', '🍭', '🍬', '🍫', '🍩', '🍪', '🌰', '🥜', '🍯', '🧃', '🥤',
                                '🧋', '☕', '🫖', '🍵', '🍺', '🍻', '🥂', '🍷', '🥃', '🍸', '🍹',
                                '🍾'
                            ]
                        },
                        {
                            name: 'Travel',
                            icon: '✈️',
                            emojis: ['🚗', '🚕', '🚙', '🚌', '🚎', '🏎️', '🚓', '🚑', '🚒', '🚐', '🛻',
                                '🚚', '🚛', '🚜', '🏍️', '🛵', '🚲', '🛴', '🛹', '✈️', '🛩️', '🚁',
                                '🚀', '🛸', '⛺', '🏠', '🏡', '🏢', '🏥', '🏦', '🏨', '🏩', '🏪',
                                '🏫', '🏬', '🏭', '🏯', '🏰', '🗼', '🗽', '🗻', '🌋', '🏔️', '🏕️',
                                '🏖️', '🏜️', '🏝️', '🏞️', '🌅', '🌄', '🌠', '🎇', '🎆', '🌇',
                                '🌆', '🏙️', '🌃', '🌌', '🌉', '🌁'
                            ]
                        },
                        {
                            name: 'Activities',
                            icon: '⚽',
                            emojis: ['⚽', '🏀', '🏈', '⚾', '🥎', '🎾', '🏐', '🏉', '🎱', '🏓', '🏸',
                                '🏒', '🏑', '🏏', '⛳', '🎣', '🤿', '🥊', '🥋', '🎽', '🛹', '🛷',
                                '⛸️', '🤸', '🏋️', '🤼', '⛷️', '🏂', '🏄', '🚣', '🧗', '🚴', '🏊',
                                '🤽', '🏆', '🥇', '🥈', '🥉', '🏅', '🎖️', '🎪', '🎠', '🎡', '🎢',
                                '🎭', '🎨', '🎬', '🎤', '🎧', '🎼', '🎵', '🎶', '🎷', '🎺', '🎸',
                                '🎻', '🎹', '🎲', '♟️', '🎯', '🎳', '🎮', '🕹️'
                            ]
                        },
                        {
                            name: 'Objects',
                            icon: '💡',
                            emojis: ['⌚', '📱', '💻', '⌨️', '🖥️', '🖨️', '🖱️', '💾', '💿', '📷', '📸',
                                '📹', '📼', '📞', '☎️', '📺', '📻', '🧭', '⏱️', '⏰', '🕰️', '⌛',
                                '⏳', '📡', '🔋', '🔌', '💡', '🔦', '🕯️', '🧯', '💰', '💵', '💳',
                                '🪙', '💹', '📈', '📉', '📊', '📋', '📌', '📍', '📎', '📏', '📐',
                                '✂️', '🗃️', '🗄️', '🗑️', '🔒', '🔓', '🔑', '🗝️', '🔨', '⚒️',
                                '🛠️', '⚔️', '🔧', '🔩', '⚙️', '🧲', '🧪', '🔬', '🔭', '💉', '🩸',
                                '💊', '🩹', '🩺'
                            ]
                        },
                        {
                            name: 'Symbols',
                            icon: '❤️',
                            emojis: ['❤️', '🧡', '💛', '💚', '💙', '💜', '🖤', '🤍', '🤎', '💔', '❣️',
                                '💕', '💞', '💓', '💗', '💖', '💘', '💝', '💟', '☮️', '✝️', '☪️',
                                '🕉️', '☸️', '✡️', '🔯', '🛐', '⛎', '♈', '♉', '♊', '♋', '♌', '♍',
                                '♎', '♏', '♐', '♑', '♒', '♓', '⛔', '🚫', '❌', '⭕', '🛑', '📵', '🔞',
                                '✅', '✔️', '❎', '➕', '➖', '➗', '✖️', '💲', '🔀', '🔁', '🔂', '▶️',
                                '⏩', '⏭️', '◀️', '⏪', '⏮️', '🔼', '⏫', '🔽', '⏬', '⏸️', '⏹️', '⏺️'
                            ]
                        },
                    ],

                    get filteredEmojis() {
                        if (this.emojiSearch) {
                            const q = this.emojiSearch.toLowerCase();
                            const all = this.emojiCategories.flatMap(c => c.emojis);
                            return all.slice(0, 80);
                        }
                        if (this.activeEmojiCat === -1) {
                            return this.recentEmojis.slice(0, 48);
                        }
                        return this.emojiCategories[this.activeEmojiCat]?.emojis || [];
                    },

                    insertEmoji(emoji) {
                        const textarea = this.$refs.messageInput;
                        if (textarea) {
                            const start = textarea.selectionStart ?? textarea.value.length;
                            const end = textarea.selectionEnd ?? textarea.value.length;
                            const val = textarea.value;
                            const newVal = val.slice(0, start) + emoji + val.slice(end);
                            textarea.value = newVal;
                            textarea.dispatchEvent(new Event('input', {
                                bubbles: true
                            }));
                            this.$nextTick(() => {
                                const pos = start + [...emoji].length;
                                textarea.setSelectionRange(pos, pos);
                                textarea.focus();
                            });
                        }
                        // Track recently used
                        const idx = this.recentEmojis.indexOf(emoji);
                        if (idx > -1) this.recentEmojis.splice(idx, 1);
                        this.recentEmojis.unshift(emoji);
                        if (this.recentEmojis.length > 32) this.recentEmojis = this.recentEmojis.slice(0,
                            32);
                        try {
                            localStorage.setItem('wa_crm_recent_emojis', JSON.stringify(this.recentEmojis));
                        } catch (e) {}
                        // Keep picker open (WhatsApp behaviour — close on outside click instead)
                    },

                    // Location modal
                    locationModalOpen: false,
                    locationData: '',
                    locationLat: null,
                    locationLng: null,
                    locationName: '',
                    locationAddress: '',

                    // Contact modal
                    contactModalOpen: false,
                    contactTab: 'wa', // 'wa' | 'manual'
                    contactFirstName: '',
                    contactLastName: '',
                    contactPhone: '', // the final composed value sent to Livewire
                    contactCode: '+91', // editable country-code portion
                    contactPhoneLocal: '', // number-only portion (digits/spaces)
                    contactEmail: '',

                    // WA contacts (from Docker API)
                    waContacts: [],
                    waContactSearch: '',
                    waContactsLoading: false,
                    waContactsError: '',
                    waContactsVisible: [], // chunked slice rendered in DOM
                    waContactsPage: 1,
                    WA_CHUNK: 40,

                    get filteredWaContacts() {
                        const q = (this.waContactSearch || '').toLowerCase().trim();
                        const full = q ?
                            this.waContacts.filter(c =>
                                (c.name || '').toLowerCase().includes(q) ||
                                (c.phone || '').includes(q)) :
                            this.waContacts;
                        // Rebuild visible chunk whenever filter changes
                        this.waContactsPage = 1;
                        this.waContactsVisible = full.slice(0, this.WA_CHUNK);
                        return full;
                    },

                    waContactsLoadMore(el) {
                        if (!el) return;
                        const nearBottom = el.scrollTop + el.clientHeight >= el.scrollHeight - 100;
                        if (!nearBottom) return;
                        const q = (this.waContactSearch || '').toLowerCase().trim();
                        const full = q ?
                            this.waContacts.filter(c =>
                                (c.name || '').toLowerCase().includes(q) ||
                                (c.phone || '').includes(q)) :
                            this.waContacts;
                        if (this.waContactsVisible.length >= full.length) return;
                        this.waContactsPage++;
                        this.waContactsVisible = full.slice(0, this.waContactsPage * this.WA_CHUNK);
                    },

                    // Poll modal
                    pollModalOpen: false,
                    pollQuestion: '',
                    pollOptions: ['', ''],

                    // ── Blur / modal state tracking ─────────────────────────
                    // Tracks the Livewire showNewChatModal for Alpine reactivity
                    livewireModalOpen: false,

                    get isAnyModalOpen() {
                        return this.previewOpen ||
                            this.contactModalOpen ||
                            this.locationModalOpen ||
                            this.pollModalOpen ||
                            this.livewireModalOpen;
                    },

                    // Called via x-init — sets up blur via direct DOM class toggling
                    // Uses x-effect so it re-runs reactively whenever any modal state changes.
                    // This avoids cross-scope Alpine reference errors entirely.
                    initBlur() {
                        const self = this;
                        const root = this.$el;

                        // The blur target is the root element itself
                        root.classList.add('modal-blur-root');

                        // x-effect re-runs whenever reactive data it reads changes
                        this.$effect(() => {
                            const anyOpen = self.isAnyModalOpen;
                            // Toggle blur on inner content wrapper
                            const target = root.querySelector('.modal-blur-target');
                            if (target) {
                                if (anyOpen) {
                                    target.classList.add('blur-active');
                                    target.style.pointerEvents = 'none';
                                    target.style.userSelect = 'none';
                                } else {
                                    target.classList.remove('blur-active');
                                    target.style.pointerEvents = '';
                                    target.style.userSelect = '';
                                }
                            }
                        });

                        // Watch Livewire's showNewChatModal via $wire (Livewire v3)
                        try {
                            self.livewireModalOpen = !!self.$wire.showNewChatModal;
                            self.$watch('$wire.showNewChatModal', (val) => {
                                self.livewireModalOpen = !!val;
                            });
                        } catch (e) {
                            // Fallback: MutationObserver watching for the Livewire modal in DOM
                            const observer = new MutationObserver(() => {
                                self.livewireModalOpen = !!document.querySelector(
                                    '[data-livewire-modal]');
                            });
                            observer.observe(document.body, {
                                childList: true,
                                subtree: false
                            });
                        }
                    },

                    // Audio recording
                    isRecording: false,
                    mediaRecorder: null,
                    audioChunks: [],
                    recordingTimer: null,
                    recordingSeconds: 0,
                    recordingProgress: 0,
                    get recordingTime() {
                        const m = Math.floor(this.recordingSeconds / 60).toString().padStart(2, '0');
                        const s = (this.recordingSeconds % 60).toString().padStart(2, '0');
                        return `${m}:${s}`;
                    },

                    async startRecording() {
                        try {
                            const stream = await navigator.mediaDevices.getUserMedia({
                                audio: true
                            });
                            this.audioChunks = [];
                            this.mediaRecorder = new MediaRecorder(stream);
                            this.mediaRecorder.ondataavailable = e => {
                                if (e.data.size > 0) this.audioChunks.push(e.data);
                            };
                            this.mediaRecorder.start();
                            this.isRecording = true;
                            this.recordingSeconds = 0;
                            this.recordingProgress = 0;
                            this.recordingTimer = setInterval(() => {
                                this.recordingSeconds++;
                                this.recordingProgress = Math.min((this.recordingSeconds /
                                    120) * 100, 100);
                                if (this.recordingSeconds >= 120) this.stopAndSendRecording();
                            }, 1000);
                        } catch (e) {
                            alert('Microphone permission denied. Please allow microphone access.');
                        }
                    },

                    cancelRecording() {
                        if (this.mediaRecorder && this.mediaRecorder.state !== 'inactive') {
                            this.mediaRecorder.stream?.getTracks().forEach(t => t.stop());
                            this.mediaRecorder.stop();
                        }
                        clearInterval(this.recordingTimer);
                        this.isRecording = false;
                        this.audioChunks = [];
                        this.recordingSeconds = 0;
                        this.recordingProgress = 0;
                    },

                    stopAndSendRecording() {
                        if (!this.mediaRecorder || this.mediaRecorder.state === 'inactive') return;
                        clearInterval(this.recordingTimer);
                        this.mediaRecorder.onstop = async () => {
                            const blob = new Blob(this.audioChunks, {
                                type: 'audio/webm'
                            });
                            const file = new File([blob], `voice-${Date.now()}.webm`, {
                                type: 'audio/webm'
                            });
                            // Load into Livewire file input
                            const livewireInput = this.$refs.livewireFileInput;
                            if (livewireInput) {
                                const dt = new DataTransfer();
                                dt.items.add(file);
                                livewireInput.files = dt.files;
                                this.pendingFile = file;
                                livewireInput.dispatchEvent(new Event('change'));
                                // Wait for Livewire upload to complete before sending
                                this.$nextTick(() => {
                                    this.safeSendAttachment();
                                });
                            }
                            this.mediaRecorder.stream?.getTracks().forEach(t => t.stop());
                            this.isRecording = false;
                            this.audioChunks = [];
                            this.recordingSeconds = 0;
                            this.recordingProgress = 0;
                        };
                        this.mediaRecorder.stop();
                    },

                    // ── File type routing ──
                    triggerFileInput(type) {
                        const map = {
                            gallery: 'galleryInput',
                            video: 'videoInput',
                            audio: 'audioInput',
                            document: 'documentInput',
                            camera: 'cameraInput'
                        };
                        const el = document.getElementById(map[type]);
                        if (el) el.click();
                    },

                    openCamera() {
                        document.getElementById('cameraInput')?.click();
                    },

                    onFileSelected(event, sourceType) {
                        const files = Array.from(event.target.files || []);
                        if (!files.length) return;

                        files.forEach(file => this.queueFile(file, sourceType));
                        this.previewOpen = true;
                    },

                    queueFile(file, sourceType) {
                        const bytes = file.size;
                        const sizeStr = bytes > 1048576 ?
                            (bytes / 1048576).toFixed(1) + ' MB' :
                            (bytes / 1024).toFixed(0) + ' KB';

                        const mime = file.type || '';
                        let icon = '📎';
                        let previewType = 'document';

                        if (mime.startsWith('image/') || sourceType === 'gallery') {
                            icon = '🖼️';
                            previewType = 'image';
                        } else if (mime.startsWith('video/') || sourceType === 'video') {
                            icon = '🎥';
                            previewType = 'video';
                        } else if (mime.startsWith('audio/') || sourceType === 'audio') {
                            icon = '🎵';
                            previewType = 'audio';
                        } else if (mime.includes('pdf') || file.name.match(/\.pdf$/i)) {
                            icon = '📄';
                        } else if (mime.includes('word') || file.name.match(/\.docx?$/i)) {
                            icon = '📝';
                        } else if (mime.includes('sheet') || mime.includes('excel') || file.name.match(
                                /\.xlsx?$/i)) {
                            icon = '📊';
                        } else if (mime.includes('presentation') || mime.includes('powerpoint') || file.name
                            .match(/\.pptx?$/i)) {
                            icon = '📑';
                        } else if (mime.includes('zip') || mime.includes('x-zip') || file.name.match(
                                /\.(zip|rar|7z)$/i)) {
                            icon = '🗜️';
                        } else if (mime.includes('text/plain') || file.name.match(/\.txt$/i)) {
                            icon = '📃';
                        }

                        const entry = {
                            id: crypto.randomUUID(),
                            file,
                            name: file.name,
                            sizeStr,
                            icon,
                            type: previewType,
                            src: (previewType === 'image' || previewType === 'video') ? URL
                                .createObjectURL(file) : '',
                            uploading: true,
                            ready: false,
                            tmpPath: null,
                            mime,
                            size: bytes,
                        };
                        this.pendingFiles.push(entry);
                        const reactiveEntry = this.pendingFiles[this.pendingFiles.length - 1];
                        this.uploadQueuedFile(reactiveEntry);
                    },

                    async uploadQueuedFile(entry) {
                        const CHUNK_SIZE = 2 * 1024 * 1024;
                        const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
                        const uuid = crypto.randomUUID();
                        const totalChunks = Math.ceil(entry.file.size / CHUNK_SIZE);

                        try {
                            for (let i = 0; i < totalChunks; i++) {
                                const start = i * CHUNK_SIZE;
                                const end = Math.min(start + CHUNK_SIZE, entry.file.size);
                                const chunkBlob = entry.file.slice(start, end);

                                const formData = new FormData();
                                formData.append('file', chunkBlob, entry.file.name);
                                formData.append('_token', token);
                                formData.append('dzuuid', uuid);
                                formData.append('dzchunkindex', i);
                                formData.append('dztotalchunkcount', totalChunks);
                                formData.append('dzfilename', entry.file.name);
                                formData.append('dzmimetype', entry.file.type);

                                const resp = await fetch('/upload-attachment', {
                                    method: 'POST',
                                    body: formData,
                                    headers: {
                                        'X-CSRF-TOKEN': token
                                    },
                                });

                                if (!resp.ok) {
                                    const err = await resp.json().catch(() => ({}));
                                    this.$wire.addError('attachment', err.error ||
                                        `Upload failed for ${entry.name}`);
                                    entry.uploading = false;
                                    entry.failed = true;
                                    return;
                                }

                                const data = await resp.json();
                                if (i === totalChunks - 1) {
                                    entry.tmpPath = data.path;
                                    entry.mime = data.mime;
                                    entry.size = data.size;
                                    entry.uploading = false;
                                    entry.ready = true;
                                    // Register this file with the backend queue immediately
                                    await this.$wire.addToAttachmentQueue(data.path, data.name, data
                                        .mime, data.size);
                                }
                            }
                        } catch (e) {
                            this.$wire.addError('attachment', 'Upload failed: ' + e.message);
                            entry.uploading = false;
                            entry.failed = true;
                        }
                    },

                    removeQueuedFile(id) {
                        const idx = this.pendingFiles.findIndex(f => f.id === id);
                        if (idx > -1) this.pendingFiles.splice(idx, 1);
                    },

                    get allFilesReady() {
                        return this.pendingFiles.length > 0 && this.pendingFiles.every(f => f.ready);
                    },

                    cancelPreview() {
                        this.previewOpen = false;
                        this.pendingFiles.forEach(f => {
                            if (f.src) URL.revokeObjectURL(f.src);
                        });
                        this.pendingFiles = [];
                        window._previewLock = false;
                        ['galleryInput', 'videoInput', 'audioInput', 'documentInput', 'cameraInput'].forEach
                            (id => {
                                const el = document.getElementById(id);
                                if (el) el.value = '';
                            });
                    },

                    clearAttachment() {
                        this.cancelPreview();
                    },

                    // ── Safe send: waits for Livewire upload to finish ─────
                    // The race condition: onFileSelected() dispatches a change
                    // event on the Livewire file input, which triggers an async
                    // upload to the server. If the user taps Send immediately,
                    // $wire.attachment may still be null on the backend.
                    //
                    // Fix: poll $wire.attachmentReady (set by updatedAttachment()
                    // lifecycle hook on the backend) before calling sendAttachment.
                    safeSendAttachment() {
                        const maxWaitMs = 60000;
                        const pollMs = 200;
                        let waited = 0;

                        const doSend = () => {
                            if (this.allFilesReady) {
                                this.previewOpen = false;
                                this.$wire.sendAttachmentQueue();
                                return;
                            }
                            const anyFailed = this.pendingFiles.some(f => f.failed);
                            if (anyFailed) {
                                console.error('[Attachment] One or more uploads failed');
                                return;
                            }
                            waited += pollMs;
                            if (waited >= maxWaitMs) {
                                alert('Upload timed out. Please try again.');
                                return;
                            }
                            setTimeout(doSend, pollMs);
                        };
                        doSend();
                    },

                    // ── Location ──
                    shareLocation() {
                        this.locationModalOpen = true;
                        this.locationData = '';
                        this.locationLat = null;
                        this.locationLng = null;
                        this.locationName = '';
                        this.locationAddress = '';
                    },

                    detectLocation() {
                        if (!navigator.geolocation) {
                            this.locationData = 'Geolocation not supported';
                            return;
                        }
                        navigator.geolocation.getCurrentPosition(
                            pos => {
                                this.locationLat = pos.coords.latitude;
                                this.locationLng = pos.coords.longitude;
                                this.locationData =
                                    `${this.locationLat.toFixed(6)}, ${this.locationLng.toFixed(6)}`;
                            },
                            () => {
                                this.locationData = 'Permission denied or location unavailable';
                            }
                        );
                    },

                    sendLocationMessage() {
                        if (!this.locationLat || !this.locationLng) return;
                        this.locationModalOpen = false;
                        const lat = parseFloat(this.locationLat);
                        const lng = parseFloat(this.locationLng);
                        const name = this.locationName || '';
                        const address = this.locationAddress || '';
                        const wire = this.$wire;
                        this.$nextTick(() => {
                            wire.sendLocation(lat, lng, name, address);
                        });
                    },

                    // ── Contact sharing ──
                    openContactModal() {
                        this.contactModalOpen = true;
                        this.contactTab = 'wa';
                        this.contactFirstName = '';
                        this.contactLastName = '';
                        this.contactPhoneLocal = '';
                        this.contactCode = '+91';
                        this.contactPhone = '+91';
                        this.contactEmail = '';
                        // Auto-load WA contacts when opening
                        if (this.waContacts.length === 0 && !this.waContactsLoading) {
                            this.loadWaContacts();
                        }
                    },

                    shareContact() {
                        this.openContactModal();
                    },
                    loadWaContacts(retry) {
                        this.waContactsLoading = true;
                        this.waContactsError = '';
                        const self = this;
                        fetch('/wa/contacts', {
                                headers: {
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'Accept': 'application/json'
                                }
                            })
                            .then(r => r.ok ? r.json() : Promise.reject('HTTP ' + r.status))
                            .then(data => {
                                const list = Array.isArray(data) ? data : (data.contacts || []);
                                if (list.length > 0) {
                                    self.waContacts = list;
                                    self.waContactsVisible = list.slice(0, self.WA_CHUNK || 40);
                                    self.waContactsPage = 1;
                                    self.waContactsLoading = false;
                                    self.waContactsError = '';
                                } else if (!retry) {
                                    // Session empty — trigger Livewire to populate it, then retry once
                                    self.$wire.getWhatsAppContacts();
                                    setTimeout(() => self.loadWaContacts(true), 1800);
                                } else {
                                    self.waContactsLoading = false;
                                    self.waContactsError = 'No contacts found. Try refreshing.';
                                }
                            })
                            .catch(err => {
                                if (!retry) {
                                    self.$wire.getWhatsAppContacts();
                                    setTimeout(() => self.loadWaContacts(true), 1800);
                                } else {
                                    self.waContactsLoading = false;
                                    self.waContactsError = 'Could not load contacts: ' + String(err);
                                }
                            });
                    },

                    sendWaContact(c) {
                        // Split name into first/last
                        const parts = (c.name || '').trim().split(/\s+/);
                        const fn = parts[0] || c.phone;
                        const ln = parts.slice(1).join(' ');
                        const phone = '+' + c.phone;
                        this.contactModalOpen = false;
                        this.$nextTick(() => {
                            this.$wire.sendContactCard(fn, ln, phone, '');
                        });
                    },

                    // Compose contactPhone from code + local, deduplicating the country prefix
                    syncContactPhone() {
                        const code = (this.contactCode || '+91').trim();
                        const local = (this.contactPhoneLocal || '').trim();
                        this.contactPhone = normalisePhone(code, local);
                    },

                    // Prevent typing letters in the country-code box; allow +, digits, backspace etc.
                    guardContactCode(evt) {
                        if (evt.key.length === 1 && !/[+0-9]/.test(evt.key)) evt.preventDefault();
                    },

                    // Handle paste into the number field — strip the country code if pasted with it
                    handleContactPaste(evt) {
                        evt.preventDefault();
                        const raw = (evt.clipboardData || window.clipboardData).getData('text');
                        const code = (this.contactCode || '+91').replace('+', '');
                        // Strip leading +, country code, or duplicate prefix
                        let clean = raw.replace(/\D/g, '');
                        if (clean.startsWith(code)) clean = clean.slice(code.length);
                        this.contactPhoneLocal = clean;
                        this.syncContactPhone();
                    },

                    sendContactCard() {
                        if (!this.contactFirstName.trim()) {
                            alert('Please enter a first name.');
                            return;
                        }
                        this.syncContactPhone(); // ensure composed value is current
                        this.contactModalOpen = false;
                        const fn = this.contactFirstName.trim();
                        const ln = this.contactLastName.trim();
                        const ph = this.contactPhone.trim();
                        const em = this.contactEmail.trim();
                        this.$nextTick(() => {
                            this.$wire.sendContactCard(fn, ln, ph, em);
                        });
                    },

                    // ── Poll ──
                    createPoll() {
                        this.pollModalOpen = true;
                        this.pollQuestion = '';
                        this.pollOptions = ['', ''];
                    },

                    sendPollMessage() {
                        if (!this.pollQuestion.trim()) {
                            alert('Please enter a question.');
                            return;
                        }
                        const opts = this.pollOptions.filter(o => o.trim());
                        if (opts.length < 2) {
                            alert('Please enter at least 2 options.');
                            return;
                        }
                        this.pollModalOpen = false;
                        const body = `📊 Poll: ${this.pollQuestion}\n` + opts.map((o, i) => `${i+1}. ${o}`)
                            .join('\n');
                        const textarea = this.$refs.messageInput;
                        if (textarea) {
                            textarea.value = body;
                            textarea.dispatchEvent(new Event('input', {
                                bubbles: true
                            }));
                            this.$nextTick(() => {
                                window.Livewire?.find(document.querySelector('[wire\\:id]')
                                    ?.getAttribute('wire:id'))?.call('sendMessage');
                            });
                        }
                    },
                }));
            });
            // Smart poll — pauses when ANY modal/preview is open
            (function() {
                let pollTimer = null;

                // AFTER — also check lightbox
                function shouldPause() {
                    return window._previewLock ||
                        window._lbOpen // ← add this
                        ||
                        !!document.querySelector('[data-livewire-modal]');
                }

                function doPoll() {
                    if (!shouldPause()) {
                        // Trigger Livewire refresh only when no modal is open
                        const component = window.Livewire?.find(
                            document.querySelector('[wire\\:id]')?.getAttribute('wire:id')
                        );
                        if (component) component.$refresh();
                    }

                    pollTimer = setTimeout(doPoll, 2000);
                }

                // Start after Livewire boots
                document.addEventListener('livewire:init', () => {
                    setTimeout(doPoll, 2000);
                });
            })();
            // ══════════════════════════════════════════════════════════════
            // TIMEZONE UTILITY
            // Strategy:
            //   - PHP outputs raw UTC ISO strings in data-utc attributes only.
            //   - ALL display conversion happens here in JS using the browser's
            //     Intl API (automatically uses the user's system timezone).
            //   - We hook Livewire v3's post-commit callback (fires AFTER the DOM
            //     is fully patched) + a MutationObserver as a safety net so no
            //     wire:poll or real-time event can ever leave stale server times.
            // ══════════════════════════════════════════════════════════════
            (function() {
                'use strict';

                // ── Intl formatters (created once, reused) ──────────────────
                const fmtTime = new Intl.DateTimeFormat(undefined, {
                    hour: 'numeric',
                    minute: '2-digit',
                    hour12: true
                });
                const fmtDay = new Intl.DateTimeFormat(undefined, {
                    weekday: 'long'
                });
                const fmtDMY = new Intl.DateTimeFormat(undefined, {
                    day: '2-digit',
                    month: '2-digit',
                    year: '2-digit'
                });
                const fmtFull = new Intl.DateTimeFormat(undefined, {
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric'
                });

                // ── Helpers ─────────────────────────────────────────────────
                function localMidnight(d) {
                    return new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
                }

                function isToday(d) {
                    return localMidnight(d) === localMidnight(new Date());
                }

                function isYesterday(d) {
                    const y = new Date();
                    y.setDate(y.getDate() - 1);
                    return localMidnight(d) === localMidnight(y);
                }

                function daysAgo(d) {
                    return Math.round((localMidnight(new Date()) - localMidnight(d)) / 86400000);
                }

                // ── Formatters ───────────────────────────────────────────────
                function convTime(iso) {
                    const d = new Date(iso);
                    if (isNaN(d)) return '';
                    if (isToday(d)) return fmtTime.format(d);
                    if (isYesterday(d)) return 'Yesterday';
                    if (daysAgo(d) < 7) return fmtDay.format(d);
                    return fmtDMY.format(d);
                }

                function msgTime(iso) {
                    const d = new Date(iso);
                    return isNaN(d) ? '' : fmtTime.format(d);
                }

                function dateSep(iso) {
                    const d = new Date(iso);
                    if (isNaN(d)) return '';
                    if (isToday(d)) return 'TODAY';
                    if (isYesterday(d)) return 'YESTERDAY';
                    return fmtFull.format(d).toUpperCase();
                }

                // ── Core apply function ──────────────────────────────────────
                function applyAll() {
                    // 1. Conversation list timestamps
                    document.querySelectorAll('.tz-conv-time[data-utc]').forEach(el => {
                        el.textContent = convTime(el.dataset.utc);
                    });

                    // 2. Message bubble timestamps
                    //    - If data-utc-sender is present → outbound: "AgentName · HH:MM AM"
                    //    - Otherwise                     → inbound/internal: just "HH:MM AM"
                    document.querySelectorAll('.tz-msg-time[data-utc]').forEach(el => {
                        const time = msgTime(el.dataset.utc);
                        const sender = el.dataset.utcSender; // set in blade for outbound only
                        el.textContent = sender ? sender + ' · ' + time : time;
                    });

                    // 3. Date separators
                    let lastLabel = null;
                    document.querySelectorAll('.tz-date-separator[data-utc]').forEach(el => {
                        const label = dateSep(el.dataset.utc);
                        const span = el.querySelector('span');
                        if (span) span.textContent = label;
                        // Hide duplicate separators that fall on the same local day
                        // (server may split by UTC date which differs from local date)
                        if (label === lastLabel) {
                            el.style.display = 'none';
                        } else {
                            el.style.display = '';
                            lastLabel = label;
                        }
                    });
                }

                // ── Debounce to batch rapid-fire calls ───────────────────────
                let _raf = null;

                function scheduleApply() {
                    if (_raf) cancelAnimationFrame(_raf);
                    _raf = requestAnimationFrame(() => {
                        _raf = null;
                        applyAll();
                    });
                }

                // ── 1. Run immediately on DOMContentLoaded ───────────────────
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', applyAll);
                } else {
                    applyAll();
                }

                // ── 2. Livewire v3 post-commit hook (fires AFTER DOM is patched) ──
                // This is the definitive Livewire v3 way — fires once per network
                // round-trip including wire:poll, dispatched events, and real-time.
                document.addEventListener('livewire:init', () => {
                    Livewire.hook('commit', ({
                        component,
                        commit,
                        respond,
                        succeed,
                        fail
                    }) => {
                        succeed(({
                            snapshot,
                            effect
                        }) => {
                            // queueMicrotask ensures we run after Livewire finishes patching
                            queueMicrotask(scheduleApply);
                        });
                    });
                });

                // ── 3. MutationObserver safety net ───────────────────────────
                // Catches any DOM change that bypasses the Livewire hook (e.g.
                // Alpine re-renders, manual DOM updates, edge cases).
                const observer = new MutationObserver((mutations) => {
                    // Only react if a node with data-utc was added or its text changed
                    const relevant = mutations.some(m => {
                        if (m.type === 'characterData') {
                            return m.target.parentElement?.hasAttribute('data-utc');
                        }
                        if (m.type === 'childList') {
                            for (const node of m.addedNodes) {
                                if (node.nodeType === 1 &&
                                    (node.hasAttribute('data-utc') || node.querySelector('[data-utc]'))) {
                                    return true;
                                }
                            }
                        }
                        return false;
                    });
                    if (relevant) scheduleApply();
                });

                observer.observe(document.body, {
                    childList: true,
                    subtree: true,
                    characterData: true,
                });

            })(); // end timezone IIFE

            // Auto-scroll after Livewire re-renders
            document.addEventListener('livewire:navigated', () => {
                const el = document.getElementById('chat-messages');
                if (el) el.scrollTop = el.scrollHeight;
            });

            // Auto-scroll on initial load
            document.addEventListener('DOMContentLoaded', () => {
                setTimeout(() => {
                    const el = document.getElementById('chat-messages');
                    if (el) el.scrollTop = el.scrollHeight;
                }, 100);
            });

            // ── Per-user private inbox channel — real-time sidebar + chat panel refresh ──
            // Each user (admin or team member) listens on their OWN private channel.
            // MessageReceived (inbound from client) AND MessageSent (outbound by team member)
            // both broadcast to this channel, so every admin sees all activity in real time
            // regardless of which chat they currently have open.
            (function() {
                var _subscribed = false;
                var _userId = {{ auth()->id() ?? 'null' }};

                function refreshInbox(conversationId) {
                    if (!window.Livewire) return;

                    // Bust the per-conversation message cache so the next render fetches
                    // fresh messages from the DB instead of serving a 3-second stale entry.
                    // We call the Livewire method directly so the cache key (which includes
                    // the user ID) is computed server-side with the correct context.
                    window.Livewire.all().forEach(function(c) {
                        if (c.name !== 'inbox') return;
                        try {
                            // onNewMessage() busts caches and bumps _refreshTick in one call
                            c.$wire.onNewMessage();
                        } catch (e) {}
                    });

                    // Also dispatch the event so any component using #[On('inbox-refresh')]
                    // picks it up (belt-and-suspenders for Livewire v3 event routing).
                    window.Livewire.dispatch('inbox-refresh');
                }

                function subscribeUserInbox() {
                    if (_subscribed || !_userId) return;
                    _subscribed = true;

                    // Subscribe to the private per-user inbox channel.
                    // Authorization: routes/channels.php verifies (int)user->id === (int)userId.
                    window.Echo.private((window.__broadcastTenant || 'app') + '.user.' + _userId + '.inbox')
                        // Inbound message from client
                        .listen('.message.received', function(e) {
                            console.log('[Inbox] Received event: message.received', e);
                            refreshInbox(e.conversation_id);

                            let notifTitle;
                            let notifBody = e.body ?? 'You have a new WhatsApp message';

                            if (e.is_group) {
                                notifTitle = e.group_name ?? 'Group message';
                                if (e.group_sender_name) {
                                    notifBody = `${e.group_sender_name}: ${notifBody}`;
                                }
                            } else {
                                notifTitle = e.contact_name ?? 'New message';
                            }

                            notifyNewMessage(
                                notifTitle,
                                notifBody,
                                e.conversation_id
                            );
                        })
                        // Outbound message sent by a team member (including self)
                        .listen('.message.sent', function(e) {
                            refreshInbox(e.conversation_id);
                        })
                        // Status update (sent/delivered/read/failed) — update tick SVG instantly
                        // even when the admin is not currently inside that chat window.
                        .listen('.message.status', function(e) {
                            var tickEl = document.querySelector('[data-msg-tick="' + e.id + '"]');
                            if (tickEl) {
                                var svgSent =
                                    '<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 18 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 6l3.5 3.5L12 1"/><\/svg>';
                                var svgDelivered =
                                    '<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 18 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 6l3.5 3.5L12 1"/><path d="M5 6l3.5 3.5L16 1"/><\/svg>';
                                var svgRead =
                                    '<svg class="w-[14px] h-[14px] text-[#53bdeb] flex-shrink-0" viewBox="0 0 18 11" fill="currentColor"><path d="M1 6l3.5 3.5L12 1"/><path d="M5 6l3.5 3.5L16 1" opacity="0.9"/><\/svg>';
                                var svgFailed =
                                    '<svg class="w-[14px] h-[14px] text-red-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/><\/svg>';
                                var svgSending =
                                    '<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/><\/svg>';
                                var map = {
                                    sent: svgSent,
                                    delivered: svgDelivered,
                                    read: svgRead,
                                    failed: svgFailed,
                                    sending: svgSending
                                };
                                if (map[e.status]) tickEl.innerHTML = map[e.status];
                            }
                        });
                }

                function attachWhenReady() {
                    var pusherConn = window.Echo && window.Echo.connector && window.Echo.connector.pusher ?
                        window.Echo.connector.pusher.connection : null;
                    if (pusherConn && pusherConn.state === 'connected') {
                        subscribeUserInbox();
                    } else if (pusherConn) {
                        pusherConn.bind('connected', function onUserInboxReady() {
                            pusherConn.unbind('connected', onUserInboxReady);
                            subscribeUserInbox();
                        });
                    } else {
                        setTimeout(attachWhenReady, 100);
                    }
                }

                document.addEventListener('livewire:initialized', attachWhenReady);
            })();
        </script>
        <script>
            window.routeDroppedFiles = function(fileList) {
                const files = Array.from(fileList);
                if (files.length === 0) return;

                const buckets = {
                    gallery: [],
                    video: [],
                    audio: [],
                    document: []
                };

                files.forEach((file) => {
                    if (file.type.startsWith('image/')) buckets.gallery.push(file);
                    else if (file.type.startsWith('video/')) buckets.video.push(file);
                    else if (file.type.startsWith('audio/')) buckets.audio.push(file);
                    else buckets.document.push(file);
                });

                const inputIdMap = {
                    gallery: 'galleryInput',
                    video: 'videoInput',
                    audio: 'audioInput',
                    document: 'documentInput',
                };

                Object.entries(buckets).forEach(([type, bucketFiles]) => {
                    if (bucketFiles.length === 0) return;

                    const input = document.getElementById(inputIdMap[type]);
                    if (!input) return;

                    const dt = new DataTransfer();
                    bucketFiles.forEach((f) => dt.items.add(f));
                    input.files = dt.files;

                    // Fires the exact same @change="onFileSelected($event, '<type>')"
                    // handler your click-to-upload flow already uses.
                    input.dispatchEvent(new Event('change', {
                        bubbles: true
                    }));
                });
            };
            window.downloadAllMedia = function(urls) {
                urls.forEach((url, i) => {
                    setTimeout(() => {
                        const a = document.createElement('a');
                        a.href = url;
                        a.download = '';
                        a.target = '_blank';
                        document.body.appendChild(a);
                        a.click();
                        a.remove();
                    }, i * 400);
                });
            };
        </script>
        <script>
            function jumpToMessage(id) {
                const el = document.getElementById('msg-' + id);
                if (!el) return;
                el.scrollIntoView({
                    behavior: 'smooth',
                    block: 'center'
                });
                el.classList.add('msg-flash');
                setTimeout(() => el.classList.remove('msg-flash'), 1200);
            }
        </script>
        <script>
            window.downloadPendingMedia = function(messageId, buttonEl) {
                const icon = buttonEl.querySelector('.dl-icon');
                const spinner = buttonEl.querySelector('.dl-spinner');
                icon.classList.add('hidden');
                spinner.classList.remove('hidden');
                buttonEl.disabled = true;

                const token = document.querySelector('meta[name="csrf-token"]')?.content || '';

                fetch(`{{ url('/messages') }}/${messageId}/download-media`, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'X-CSRF-TOKEN': token,
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                        },
                    })
                    .then(async res => {
                        if (!res.ok) {
                            const data = await res.json().catch(() => ({}));
                            throw new Error(data.error || data.message || 'Download failed. Please try again.');
                        }
                        return res.json();
                    })
                    .then(data => {
                        if (!data.success) {
                            icon.classList.remove('hidden');
                            spinner.classList.add('hidden');
                            buttonEl.disabled = false;
                            window.Toast?.error?.(data.error || 'Download failed. Please try again.');
                            return;
                        }
                        // The backend re-broadcasts MessageReceived after a successful
                        // download, which triggers the existing Echo listener to refresh
                        // the conversation — the spinner/button will be replaced by the
                        // real file card automatically once that re-render lands.
                    })
                    .catch(err => {
                        icon.classList.remove('hidden');
                        spinner.classList.add('hidden');
                        buttonEl.disabled = false;
                        window.Toast?.error?.(err.message || 'Download failed. Please check your connection.', {
                            title: 'Download Error'
                        });
                    });
            };
        </script>
        <style>
            .msg-flash-target {
                transition: background-color 0.3s ease;
            }

            .msg-flash>div:nth-child(2) {
                animation: msgFlashPulse 1.1s ease;
            }

            @keyframes msgFlashPulse {
                0% {
                    background-color: rgba(0, 168, 132, 0.25);
                }

                100% {
                    background-color: transparent;
                }
            }
        </style>
    </div>{{-- END root Livewire component div --}}
