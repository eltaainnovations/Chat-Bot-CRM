@php
    $getAuthorColor = function ($name) {
        $colors = [
            'text-emerald-600',
            'text-indigo-600',
            'text-purple-600',
            'text-blue-600',
            'text-amber-600',
            'text-teal-600',
            'text-rose-600',
            'text-cyan-600',
        ];
        if (!$name) return 'text-emerald-600';
        $hash = abs(crc32($name));
        return $colors[$hash % count($colors)];
    };

    $getAvatarBg = function ($name) {
        $gradients = [
            'bg-gradient-to-br from-green-400 to-teal-500',
            'bg-gradient-to-br from-blue-500 to-indigo-600',
            'bg-gradient-to-br from-purple-500 to-pink-500',
            'bg-gradient-to-br from-amber-500 to-orange-500',
            'bg-gradient-to-br from-rose-500 to-red-600',
            'bg-gradient-to-br from-cyan-500 to-blue-600',
        ];
        if (!$name) return 'bg-gradient-to-br from-green-400 to-teal-500';
        $hash = abs(crc32($name));
        return $gradients[$hash % count($gradients)];
    };
@endphp

<div class="flex-1 flex overflow-hidden h-full min-h-0 bg-white relative"
     wire:poll.4s.visible="$refresh"
     x-data="teamDiscussionApp({
         allMembers: @js($allTeamArray),
         initialIsGeneral: @js($activeUserId === null),
         authId: {{ (int) auth()->id() }}
     })"
     x-init="initApp()"
     x-on:chat-switched.window="scrollToBottom(); mobileShowChat = true; $nextTick(() => { if ($refs.messageInput) { $refs.messageInput.value = ''; $refs.messageInput.focus(); } });"
     x-on:team-message-sent.window="scrollToBottom(); $nextTick(() => { if ($refs.messageInput) { $refs.messageInput.value = ''; $refs.messageInput.focus(); } });"
     x-on:team-message-received.window="scrollToBottom();">

    <style wire:ignore>
        .team-media-preview-container {
            position: absolute !important;
            inset: 0 !important;
            top: 0 !important;
            left: 0 !important;
            right: 0 !important;
            bottom: 0 !important;
            width: 100% !important;
            height: 100% !important;
            max-width: 100% !important;
            max-height: 100% !important;
            z-index: 100 !important;
            background: #ffffff !important;
            overflow: hidden !important;
            margin: 0 !important;
            padding: 0 !important;
            box-sizing: border-box !important;
        }
        .team-media-preview-container:not([x-cloak]):not([style*="display: none"]) {
            display: flex !important;
            flex-direction: column !important;
        }
        .team-media-preview-container[x-cloak],
        .team-media-preview-container[style*="display: none"] {
            display: none !important;
        }
    </style>

    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    {{-- LEFT SIDEBAR: EXACT WHATSAPP INBOX STYLING (340px)                    --}}
    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    <div class="w-full md:w-[340px] flex-shrink-0 bg-white border-r border-gray-200 flex flex-col h-full z-10 select-none transition-all duration-200"
         :class="mobileShowChat ? 'hidden md:flex' : 'flex'">

        {{-- Top Header --}}
        <div class="h-[60px] px-4 py-3 bg-white text-gray-900 flex items-center justify-between border-b border-gray-100 flex-shrink-0">
            <div class="flex items-center space-x-3">
                <div class="relative">
                    <div class="w-9 h-9 rounded-full bg-gradient-to-br from-[#00A884] to-[#008069] text-white flex items-center justify-center font-bold text-sm shadow-sm select-none">
                        {{ strtoupper(substr(auth()->user()->name ?? 'U', 0, 1)) }}
                    </div>
                    <span class="absolute bottom-0 right-0 w-2.5 h-2.5 bg-green-500 border-2 border-white rounded-full"></span>
                </div>
                <div class="flex flex-col">
                    <h2 class="font-bold text-sm text-gray-800 leading-tight">Team Discussion</h2>
                    <span class="text-[11px] text-gray-400 font-medium">{{ $totalMembersCount }} members</span>
                </div>
            </div>

            <div class="flex items-center space-x-1.5">
                <span class="bg-emerald-50 text-[#00A884] text-[11px] font-semibold px-2 py-0.5 rounded-full border border-emerald-100/80">
                    Internal
                </span>
            </div>
        </div>

        {{-- Search Bar --}}
        <div class="p-2.5 bg-white border-b border-gray-100 flex-shrink-0">
            <div class="relative bg-[#f0f2f5] rounded-xl flex items-center px-3 py-1.5 transition-all focus-within:ring-1 focus-within:ring-[#00A884] focus-within:bg-white focus-within:border focus-within:border-emerald-200">
                <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                <input type="text"
                       x-model="searchQuery"
                       placeholder="Search chats or members"
                       class="w-full bg-transparent border-none focus:ring-0 text-xs px-2.5 py-1 text-gray-700 placeholder-gray-400 outline-none">
                <button type="button"
                        x-show="searchQuery.length > 0"
                        @click="searchQuery = ''"
                        class="p-0.5 text-gray-400 hover:text-gray-600 rounded-full"
                        style="display:none;">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>
        </div>

        {{-- Status Filter Tabs (All / Groups / Direct) --}}
        <div class="flex border-b border-gray-200 flex-shrink-0 bg-white">
            <button type="button"
                    @click="tabFilter = 'all'; $wire.setTabFilter('all');"
                    class="flex-1 min-w-0 py-2.5 text-xs font-semibold border-b-2 transition-colors whitespace-nowrap text-center"
                    :class="tabFilter === 'all' ? 'border-[#075E54] text-[#075E54]' : 'border-transparent text-gray-500 hover:text-gray-700'">
                All <span class="ml-1 text-[10px] bg-gray-100 text-gray-600 px-1.5 py-0.5 rounded-full font-bold">{{ 1 + count($directConversations) }}</span>
            </button>

            <button type="button"
                    @click="tabFilter = 'groups'; $wire.setTabFilter('groups');"
                    class="flex-1 min-w-0 py-2.5 text-xs font-semibold border-b-2 transition-colors whitespace-nowrap text-center"
                    :class="tabFilter === 'groups' ? 'border-[#075E54] text-[#075E54]' : 'border-transparent text-gray-500 hover:text-gray-700'">
                Groups <span class="ml-1 text-[10px] bg-purple-50 text-purple-700 px-1.5 py-0.5 rounded-full font-bold">1</span>
            </button>

            <button type="button"
                    @click="tabFilter = 'direct'; $wire.setTabFilter('direct');"
                    class="flex-1 min-w-0 py-2.5 text-xs font-semibold border-b-2 transition-colors whitespace-nowrap text-center"
                    :class="tabFilter === 'direct' ? 'border-[#075E54] text-[#075E54]' : 'border-transparent text-gray-500 hover:text-gray-700'">
                Direct <span class="ml-1 text-[10px] bg-green-50 text-green-700 px-1.5 py-0.5 rounded-full font-bold">{{ count($directConversations) }}</span>
            </button>
        </div>

        {{-- Conversation List --}}
        <div class="flex-1 overflow-y-auto py-1" id="team-conv-list">

            {{-- 1. General Group Card --}}
            <div x-show="(tabFilter === 'all' || tabFilter === 'groups') && (searchQuery === '' || 'general group'.includes(searchQuery.toLowerCase()) || 'all team members'.includes(searchQuery.toLowerCase()))"
                 wire:click="selectChat(null, 'General Group')"
                 @click="mobileShowChat = true;"
                 class="group flex items-center px-3 py-3 cursor-pointer transition-all duration-200 relative mx-2 my-1 rounded-2xl {{ $activeUserId === null ? 'bg-white shadow-md border border-[#00A884]/30 -translate-y-0.5 z-10' : 'hover:bg-gray-50/80 border border-transparent' }}">
                
                {{-- Group Avatar --}}
                <div class="relative flex-shrink-0">
                    <div class="w-12 h-12 rounded-full bg-gradient-to-br from-purple-500 to-indigo-600 flex items-center justify-center text-white shadow-sm select-none">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </div>
                    <span class="absolute bottom-0 right-0 w-3.5 h-3.5 bg-emerald-500 border-2 border-white rounded-full shadow-2xs"></span>
                </div>

                {{-- Text column --}}
                <div class="ml-3 flex-1 overflow-hidden min-w-0">
                    <div class="flex justify-between items-baseline">
                        <span class="text-sm truncate font-semibold {{ ($activeUserId === null || (isset($generalUnreadCount) && $generalUnreadCount > 0)) ? 'text-gray-900 font-bold' : 'text-gray-800' }}">
                            General Group
                        </span>
                        @if($latestGeneralMessage)
                        <span class="text-[11px] font-medium flex-shrink-0 ml-1 {{ (isset($generalUnreadCount) && $generalUnreadCount > 0 && $activeUserId !== null) ? 'text-[#00A884] font-semibold' : 'text-gray-400' }}">
                            {{ $latestGeneralMessage->created_at->format('g:i A') }}
                        </span>
                        @endif
                    </div>
                    <div class="flex items-center justify-between mt-0.5">
                        <p class="text-xs text-gray-500 truncate flex items-center gap-1">
                            @if($latestGeneralMessage)
                                @if($latestGeneralMessage->user_id === auth()->id())
                                    <span class="text-[#53bdeb] text-xs font-bold leading-none">✓✓</span>
                                @else
                                    <span class="font-medium text-gray-700">{{ $latestGeneralMessage->user?->name ? explode(' ', $latestGeneralMessage->user->name)[0] . ':' : '' }}</span>
                                @endif
                                <span>
                                    @if($latestGeneralMessage->media_path && empty($latestGeneralMessage->body))
                                        📎 {{ ucfirst($latestGeneralMessage->media_type ?: 'Attachment') }}
                                    @else
                                        {{ \Illuminate\Support\Str::limit($latestGeneralMessage->body, 30) }}
                                    @endif
                                </span>
                            @else
                                <span class="text-gray-400">All team members</span>
                            @endif
                        </p>
                        <div class="flex items-center space-x-1.5 ml-1 flex-shrink-0">
                            @if(isset($generalUnreadCount) && $generalUnreadCount > 0 && $activeUserId !== null)
                                <span class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 bg-[#25D366] text-white text-[10px] font-bold rounded-full leading-none shadow-xs">
                                    {{ $generalUnreadCount > 99 ? '99+' : $generalUnreadCount }}
                                </span>
                            @endif
                            <span class="text-[10px] bg-purple-50 text-purple-700 px-1.5 py-0.5 rounded-full font-bold uppercase tracking-wider">
                                Team
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 2. Direct Conversations --}}
            @foreach($directConversations as $conv)
            @php
                $member = $conv['user'];
                $lastMsg = $conv['latestMessage'];
                $isActive = ($activeUserId === $member->id);
                $memberUnread = $conv['unreadCount'] ?? 0;
            @endphp
            <div x-show="(tabFilter === 'all' || tabFilter === 'direct') && (searchQuery === '' || '{{ strtolower(addslashes($member->name)) }}'.includes(searchQuery.toLowerCase()) || '{{ strtolower(addslashes($member->email)) }}'.includes(searchQuery.toLowerCase()))"
                 wire:click="selectChat({{ $member->id }}, '{{ addslashes($member->name) }}')"
                 @click="mobileShowChat = true;"
                 wire:key="direct-conv-{{ $member->id }}"
                 class="group flex items-center px-3 py-3 cursor-pointer transition-all duration-200 relative mx-2 my-1 rounded-2xl {{ $isActive ? 'bg-white shadow-md border border-[#00A884]/30 -translate-y-0.5 z-10' : 'hover:bg-gray-50/80 border border-transparent' }}">
                
                {{-- Member Avatar --}}
                <div class="relative flex-shrink-0">
                    <div class="w-12 h-12 rounded-full {{ $getAvatarBg($member->name) }} flex items-center justify-center text-white font-bold text-lg uppercase shadow-sm select-none">
                        {{ strtoupper(substr($member->name, 0, 1)) }}
                    </div>
                    {{-- Presence dot from Alpine store --}}
                    <span x-show="$store.presence && $store.presence.isOnline({{ $member->id }})"
                          class="absolute bottom-0 right-0 w-3.5 h-3.5 bg-green-500 border-2 border-white rounded-full shadow-2xs"
                          title="Online"></span>
                </div>

                {{-- Text column --}}
                <div class="ml-3 flex-1 overflow-hidden min-w-0">
                    <div class="flex justify-between items-baseline">
                        <span class="text-sm truncate font-semibold {{ ($isActive || $memberUnread > 0) ? 'text-gray-900 font-bold' : 'text-gray-800' }}">
                            {{ $member->name }}
                        </span>
                        @if($lastMsg)
                        <span class="text-[11px] font-medium flex-shrink-0 ml-1 {{ ($memberUnread > 0 && !$isActive) ? 'text-[#00A884] font-semibold' : 'text-gray-400' }}">
                            {{ $lastMsg->created_at->format('g:i A') }}
                        </span>
                        @endif
                    </div>
                    <div class="flex items-center justify-between mt-0.5">
                        <p class="text-xs text-gray-500 truncate flex items-center gap-1">
                            @if($lastMsg)
                                @if($lastMsg->user_id === auth()->id())
                                    <span class="{{ $lastMsg->read_at ? 'text-[#53bdeb]' : 'text-gray-400' }} text-xs font-bold leading-none">✓✓</span>
                                @endif
                                <span>
                                    @if($lastMsg->media_path && empty($lastMsg->body))
                                        📎 {{ ucfirst($lastMsg->media_type ?: 'Attachment') }}
                                    @else
                                        {{ \Illuminate\Support\Str::limit($lastMsg->body, 35) }}
                                    @endif
                                </span>
                            @else
                                <span class="text-gray-400 truncate">{{ $member->email }}</span>
                            @endif
                        </p>
                        @if($memberUnread > 0 && !$isActive)
                            <span class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 bg-[#25D366] text-white text-[10px] font-bold rounded-full leading-none ml-2 flex-shrink-0 shadow-xs">
                                {{ $memberUnread > 99 ? '99+' : $memberUnread }}
                            </span>
                        @endif
                    </div>
                </div>
            </div>
            @endforeach

        </div>
    </div>

    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    {{-- RIGHT MAIN CHAT AREA: EXACT WHATSAPP WALLPAPER & BUBBLES               --}}
    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    <div class="flex-1 flex flex-col bg-[#efeae2] relative overflow-hidden min-w-0 min-h-0 h-full transition-all duration-200"
         :class="!mobileShowChat ? 'hidden md:flex' : 'flex'"
         @dragenter.prevent="onDragEnter($event)"
         @dragover.prevent
         @dragleave.prevent="onDragLeave($event)"
         @drop.prevent="onDrop($event)"
         @paste="handleChatPaste($event)"
         @dragend.window="isDragging = false; dragCounter = 0"
         @drop.window="isDragging = false; dragCounter = 0">

        {{-- ── Drag-over Overlay (Matches Chat UI) ── --}}
        <div x-show="isDragging" x-cloak x-transition wire:ignore
             class="absolute inset-0 z-[500] flex items-center justify-center pointer-events-none"
             style="display: none; background: rgba(0,168,132,0.12); backdrop-filter: blur(1px);">
            <div class="border-2 border-dashed border-[#00A884] rounded-2xl bg-white/95 px-8 py-6 flex flex-col items-center gap-2 shadow-2xl">
                <svg class="w-10 h-10 text-[#00A884]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                          d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                </svg>
                <p class="text-sm font-bold text-gray-700">Drop files to send</p>
                <p class="text-xs text-gray-400">Images, videos, audio &amp; documents supported</p>
            </div>
        </div>

        {{-- ── Sending Media Overlay (Matches Chat UI) ── --}}
        <div x-show="isSendingMedia" x-cloak wire:ignore
             style="display: none;"
             class="absolute inset-0 z-[200] flex items-center justify-center bg-black/25 backdrop-blur-[1px]">
            <div class="bg-white rounded-2xl px-7 py-6 shadow-2xl border border-gray-100 max-w-xs w-full mx-4 text-center">
                <div class="w-12 h-12 mx-auto rounded-full bg-emerald-50 text-[#00A884] flex items-center justify-center mb-3">
                    <svg class="w-6 h-6 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3.5"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                </div>
                <p class="text-sm font-bold text-gray-800"
                   x-text="pendingFiles.length > 1 ? `Sending ${pendingFiles.length} files...` : 'Sending attachment...'"></p>
                <p class="text-xs text-gray-400 mt-1 truncate"
                   x-text="pendingFiles.length === 1 && pendingFiles[0] ? pendingFiles[0].name : 'Delivering to team discussion'"></p>
                <div class="mt-4 w-full bg-gray-100 rounded-full h-1.5 overflow-hidden">
                    <div class="h-full bg-gradient-to-r from-[#075E54] via-[#25D366] to-[#075E54] rounded-full w-full animate-pulse"></div>
                </div>
            </div>
        </div>

        {{-- ── Fast Multi-File Media Preview Modal (Scoped to Chat Panel) ── --}}
        <div x-show="previewOpen" x-cloak wire:ignore
             x-transition:enter="transition ease-out duration-150"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-100"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             @keydown.escape.window="if (previewOpen && !isSendingMedia) cancelPreview(true)"
             style="display: none;"
             class="team-media-preview-container">

            {{-- Top Bar: Close + File Info + Add Files --}}
            <div class="h-[56px] px-5 bg-white flex items-center justify-between flex-shrink-0 border-b border-gray-100 shadow-xs">
                <div class="flex items-center gap-3.5 min-w-0 flex-1">
                    <button type="button" @click="cancelPreview(true)"
                            class="w-9 h-9 rounded-full flex items-center justify-center text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors cursor-pointer flex-shrink-0"
                            title="Close (Esc)">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>

                    <div class="min-w-0 flex-1">
                        <p class="text-[14px] font-semibold text-gray-800 truncate leading-snug"
                           x-text="currentFile ? currentFile.name : 'Media Preview'"></p>
                        <p class="text-[11px] text-gray-400 font-medium flex items-center gap-1.5 mt-0.5">
                            <span x-show="pendingFiles.length > 1" x-text="(activeFileIndex + 1) + ' of ' + pendingFiles.length + ' · '"></span>
                            <span x-text="currentFile ? currentFile.sizeStr : ''"></span>
                            <span x-show="currentFile && currentFile.ready" class="text-emerald-600 font-semibold inline-flex items-center gap-0.5 ml-1">
                                ✓ Ready
                            </span>
                            <span x-show="currentFile && currentFile.uploading" class="text-amber-500 font-semibold inline-flex items-center gap-0.5 ml-1"
                                  x-text="'Uploading ' + (currentFile ? currentFile.progress : 0) + '%…'">
                            </span>
                            <span x-show="currentFile && currentFile.failed" class="text-rose-600 font-semibold inline-flex items-center gap-0.5 ml-1">
                                Failed
                            </span>
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 flex-shrink-0 ml-3">
                    <button type="button" @click="document.getElementById('teamAddMoreInput')?.click()"
                            class="px-3.5 py-1.5 text-xs font-semibold text-gray-700 hover:text-[#00A884] bg-gray-50 hover:bg-emerald-50 rounded-xl border border-gray-200 hover:border-emerald-200 transition-colors flex items-center gap-1.5 cursor-pointer shadow-xs"
                            title="Add more files">
                        <svg class="w-4 h-4 text-[#00A884]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>Add files</span>
                    </button>
                </div>
            </div>

            {{-- Slim Progress Bar when active file is still uploading --}}
            <div x-show="currentFile && currentFile.uploading" style="display: none;" class="h-0.5 w-full bg-gray-100 flex-shrink-0">
                <div class="h-full bg-[#00A884] transition-all duration-150"
                     :style="'width:' + (currentFile ? currentFile.progress : 0) + '%'"></div>
            </div>

            {{-- Central Media Canvas (Absolute inner stage guarantees image/video never pushes caption/send bar out) --}}
            <div class="flex-1 min-h-0 relative overflow-hidden" style="background: #f8fafc;">

                {{-- Previous Chevron --}}
                <button type="button" x-show="pendingFiles.length > 1 && activeFileIndex > 0" style="display: none;"
                        @click="selectFile(activeFileIndex - 1)"
                        class="absolute left-5 top-1/2 -translate-y-1/2 z-20 w-10 h-10 rounded-full bg-white/95 hover:bg-white text-gray-700 flex items-center justify-center shadow-md border border-gray-200 transition-transform hover:scale-110 cursor-pointer"
                        title="Previous file">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                    </svg>
                </button>

                {{-- Next Chevron --}}
                <button type="button" x-show="pendingFiles.length > 1 && activeFileIndex < pendingFiles.length - 1" style="display: none;"
                        @click="selectFile(activeFileIndex + 1)"
                        class="absolute right-5 top-1/2 -translate-y-1/2 z-20 w-10 h-10 rounded-full bg-white/95 hover:bg-white text-gray-700 flex items-center justify-center shadow-md border border-gray-200 transition-transform hover:scale-110 cursor-pointer"
                        title="Next file">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                    </svg>
                </button>

                {{-- 1. Image Preview --}}
                <div x-show="currentFile && currentFile.type === 'image'" style="display: none;"
                     class="absolute inset-4 flex items-center justify-center overflow-hidden">
                    <img :src="currentFile ? currentFile.src : ''"
                         class="max-h-full max-w-full w-auto h-auto rounded-2xl object-contain shadow-lg border border-gray-200/70 bg-white"
                         alt="Media Preview">
                </div>

                {{-- 2. Video Preview --}}
                <div x-show="currentFile && currentFile.type === 'video'" style="display: none;"
                     class="absolute inset-4 flex items-center justify-center overflow-hidden">
                    <video :src="currentFile ? currentFile.src : ''" controls playsinline
                           class="max-h-full max-w-full w-auto h-auto rounded-2xl object-contain shadow-lg bg-black">
                    </video>
                </div>

                {{-- 3. Audio Preview --}}
                <div x-show="currentFile && currentFile.type === 'audio'" style="display: none;"
                     class="absolute inset-4 flex items-center justify-center overflow-hidden">
                    <div class="flex flex-col items-center justify-center p-7 rounded-2xl bg-white border border-gray-200 max-w-md w-full shadow-lg text-center">
                        <div class="w-16 h-16 rounded-2xl bg-emerald-50 text-[#00A884] flex items-center justify-center mb-4 shadow-xs">
                            <svg class="w-8 h-8" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M12 3v10.55c-.59-.34-1.27-.55-2-.55-2.21 0-4 1.79-4 4s1.79 4 4 4 4-1.79 4-4V7h4V3h-6z"/>
                            </svg>
                        </div>
                        <p class="text-gray-800 font-semibold text-base truncate max-w-full mb-1"
                           x-text="currentFile ? currentFile.name : ''"></p>
                        <p class="text-gray-400 text-xs font-medium mb-4"
                           x-text="currentFile ? currentFile.sizeStr : ''"></p>
                        <audio :src="currentFile && currentFile.type === 'audio' ? currentFile.src : ''" controls class="w-full"></audio>
                    </div>
                </div>

                {{-- 4. Document Preview --}}
                <div x-show="currentFile && currentFile.type === 'document'" style="display: none;"
                     class="absolute inset-4 flex items-center justify-center overflow-hidden">
                    <div class="flex flex-col items-center justify-center p-7 rounded-2xl bg-white border border-gray-200 max-w-md w-full shadow-lg text-center">
                        <div class="w-16 h-16 rounded-2xl bg-emerald-50 text-[#00A884] flex flex-col items-center justify-center mb-4 shadow-xs">
                            <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                        </div>
                        <span class="inline-block px-2 py-0.5 mb-2 text-[10px] font-bold tracking-wider uppercase rounded-md bg-gray-100 text-gray-600"
                              x-text="currentFile ? currentFile.extLabel : 'FILE'"></span>
                        <p class="text-gray-800 font-semibold text-base truncate max-w-full mb-1"
                           x-text="currentFile ? currentFile.name : ''"></p>
                        <p class="text-gray-400 text-xs font-medium"
                           x-text="currentFile ? currentFile.sizeStr : ''"></p>
                    </div>
                </div>
            </div>

            {{-- Caption Input Bar --}}
            <div class="px-6 pt-3 pb-2 flex-shrink-0 flex items-center justify-center relative bg-white border-t border-gray-100">
                {{-- Floating Emoji Picker for Preview Modal --}}
                <div x-show="previewEmojiPickerOpen"
                     @click.outside="previewEmojiPickerOpen = false"
                     style="display:none; bottom: 100%;"
                     class="absolute mb-3 w-80 max-h-72 bg-white border border-gray-200 rounded-2xl shadow-2xl overflow-hidden z-50 flex flex-col">
                    <div class="p-2 border-b border-gray-100 flex items-center justify-between text-gray-500 text-xs font-semibold px-3">
                        <span>Emojis</span>
                        <button type="button" @click="previewEmojiPickerOpen = false" class="text-gray-400 hover:text-gray-700 cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <div class="p-2 overflow-y-auto grid grid-cols-8 gap-1 text-xl max-h-60">
                        <template x-for="(cat, cIdx) in emojiCategories" :key="cIdx">
                            <template x-for="(emoji, eIdx) in cat.emojis" :key="cIdx + '-' + eIdx">
                                <button type="button" @click="captionText = (captionText || '') + emoji"
                                        class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-100 transition-transform hover:scale-125 cursor-pointer"
                                        x-text="emoji">
                                </button>
                            </template>
                        </template>
                    </div>
                </div>

                <div class="w-full max-w-[620px] bg-gray-50 hover:bg-gray-100/80 focus-within:bg-white rounded-xl flex items-center px-4 py-2.5 gap-2.5 shadow-xs border border-gray-200 focus-within:border-[#00a884] focus-within:ring-2 focus-within:ring-[#00a884]/20 transition-all">
                    <input type="text"
                           x-model="captionText"
                           @keydown.enter.prevent="safeSendAttachment()"
                           placeholder="Add a caption…"
                           class="flex-1 bg-transparent border-none text-gray-800 placeholder-gray-400 text-[14px] focus:outline-none focus:ring-0 p-0 font-normal">

                    <button type="button"
                            @click.stop="previewEmojiPickerOpen = !previewEmojiPickerOpen"
                            class="text-gray-400 hover:text-[#00a884] transition-colors p-1 cursor-pointer flex-shrink-0"
                            title="Insert emoji">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.828 14.828a4 4 0 01-5.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </button>
                </div>
            </div>

            {{-- Bottom Thumbnails Strip + Circular Send Button --}}
            <div class="px-6 py-3 flex-shrink-0 relative flex items-center justify-between bg-white border-t border-gray-100">
                <div class="flex-1 flex items-center justify-center gap-2.5 overflow-x-auto py-2 px-4">
                    <template x-for="(item, idx) in pendingFiles" :key="item.id">
                        <div @click="selectFile(idx)"
                             class="relative w-11 h-11 flex-shrink-0 cursor-pointer transition-all group">
                            <div class="w-full h-full rounded-xl overflow-hidden bg-gray-100 transition-all relative"
                                 :class="activeFileIndex === idx
                                     ? 'ring-2 ring-[#00a884] border-transparent opacity-100 scale-105 shadow-sm'
                                     : 'border border-gray-200 opacity-65 group-hover:opacity-100'">
                                <template x-if="item.type === 'image'">
                                    <img :src="item.src" class="w-full h-full object-cover" alt="">
                                </template>
                                <template x-if="item.type === 'video'">
                                    <div class="w-full h-full bg-gray-100 flex items-center justify-center text-[#E91E8C]">
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M17 10.5V7c0-.55-.45-1-1-1H4c-.55 0-1 .45-1 1v10c0 .55.45 1 1 1h12c.55 0 1-.45 1-1v-3.5l4 4v-11l-4 4z"/></svg>
                                    </div>
                                </template>
                                <template x-if="item.type === 'audio'">
                                    <div class="w-full h-full bg-emerald-50 flex items-center justify-center text-[#00A884]">
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 3v10.55c-.59-.34-1.27-.55-2-.55-2.21 0-4 1.79-4 4s1.79 4 4 4 4-1.79 4-4V7h4V3h-6z"/></svg>
                                    </div>
                                </template>
                                <template x-if="item.type === 'document'">
                                    <div class="w-full h-full bg-emerald-50 flex items-center justify-center text-[#00A884]">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    </div>
                                </template>

                                <template x-if="item.uploading">
                                    <div class="absolute inset-0 bg-white/80 flex items-center justify-center">
                                        <svg class="w-4 h-4 animate-spin text-[#00a884]" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                                        </svg>
                                    </div>
                                </template>
                            </div>

                            <button type="button" @click.stop="removeQueuedFile(item.id)"
                                    class="absolute -top-1.5 -right-1.5 z-20 w-5 h-5 rounded-full bg-gray-900/90 hover:bg-rose-600 text-white flex items-center justify-center shadow-md border-2 border-white opacity-0 group-hover:opacity-100 transition-all cursor-pointer hover:scale-110"
                                    title="Remove file">
                                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>
                    </template>

                    <button type="button"
                            @click="document.getElementById('teamAddMoreInput')?.click()"
                            class="w-11 h-11 rounded-xl border-2 border-dashed border-gray-300 hover:border-[#00a884] bg-gray-50 hover:bg-emerald-50 text-gray-400 hover:text-[#00a884] flex items-center justify-center transition-colors cursor-pointer flex-shrink-0"
                            title="Add more files">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                        </svg>
                    </button>
                </div>

                <div class="flex-shrink-0">
                    <button type="button"
                            @click="safeSendAttachment()"
                            class="w-12 h-12 rounded-full flex items-center justify-center shadow-lg transition-all cursor-pointer hover:scale-105 active:scale-95"
                            style="background-color: #00a884; border-radius: 50% !important;"
                            title="Send (Enter)">
                        <template x-if="!allFilesReady && pendingFiles.some(f => f.uploading)">
                            <svg class="w-5 h-5 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                            </svg>
                        </template>
                        <template x-if="allFilesReady || !pendingFiles.some(f => f.uploading)">
                            <svg class="w-6 h-6 transform translate-x-0.5 text-white" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/>
                            </svg>
                        </template>
                    </button>
                </div>
            </div>
        </div>

        {{-- WhatsApp Doodle Wallpaper (Subtle low opacity matching WhatsApp inbox) --}}
        <div class="absolute inset-0 pointer-events-none z-0"
             style="
                 background-color: #efeae2;
                 background-image:
                     linear-gradient(rgba(255, 255, 255, 0.93), rgba(255, 255, 255, 0.93)),
                     url('{{ asset('images/whatsapp-bg-optimized.jpg') }}');
                 background-repeat: repeat;
                 background-size: 800px;
             ">
        </div>

        {{-- ── 1. Top Header Bar ── --}}
        <div class="h-[60px] px-4 flex items-center justify-between bg-[#f0f2f5] border-b border-gray-200 shrink-0 relative z-10 shadow-2xs">
            <div class="flex items-center space-x-3 min-w-0">
                {{-- Mobile Back Arrow --}}
                <button type="button"
                        @click="mobileShowChat = false"
                        class="md:hidden p-1.5 -ml-1 text-gray-600 hover:text-gray-900 rounded-full hover:bg-gray-200/60 transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                </button>

                {{-- Active Avatar --}}
                <div class="relative shrink-0">
                    @if($activeUserId === null)
                    <div class="w-10 h-10 rounded-full bg-gradient-to-br from-purple-500 to-indigo-600 flex items-center justify-center text-white shadow-2xs font-bold">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    </div>
                    @else
                    <div class="w-10 h-10 rounded-full {{ $getAvatarBg($activeChatName) }} flex items-center justify-center font-bold uppercase text-base text-white shadow-2xs">
                        {{ strtoupper(substr($activeChatName, 0, 1)) }}
                    </div>
                    @endif
                </div>

                {{-- Name & Status --}}
                <div class="flex flex-col min-w-0">
                    <div class="font-bold text-base leading-tight text-gray-900 flex items-center gap-2 truncate">
                        <span class="truncate">{{ $activeChatName }}</span>
                        @if($activeUserId === null)
                        <span class="text-[9px] bg-purple-100 text-purple-700 px-1.5 py-0.5 rounded-full font-bold uppercase tracking-wider flex-shrink-0">Group</span>
                        @endif
                    </div>
                    <div class="text-[11px] text-gray-500 font-medium truncate flex items-center gap-1.5">
                        @if($activeUserId === null)
                            <span>All team members ({{ $totalMembersCount }})</span>
                        @else
                            <template x-if="$store.presence && $store.presence.isOnline({{ $activeUserId }})">
                                <span class="text-emerald-600 font-semibold flex items-center gap-1">
                                    <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full"></span> online
                                </span>
                            </template>
                            <template x-if="!$store.presence || !$store.presence.isOnline({{ $activeUserId }})">
                                <span>Direct Discussion</span>
                            </template>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Header Action Icons --}}
            <div class="flex items-center space-x-1.5">
                {{-- Search In Chat Button --}}
                <button type="button"
                        wire:click="toggleInChatSearch"
                        title="Search in this discussion"
                        class="p-2 rounded-full transition-colors {{ $showSearchInChat ? 'bg-[#00A884]/15 text-[#00A884]' : 'text-gray-500 hover:text-gray-700 hover:bg-gray-200/60' }}">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </button>
            </div>
        </div>

        {{-- ── 2. In-Chat Search Bar (collapsible) ── --}}
        @if($showSearchInChat)
        <div class="bg-white/95 backdrop-blur-sm border-b border-gray-200 px-4 py-2 flex items-center gap-3 relative z-20 shadow-2xs animate-fadeIn">
            <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="text"
                   wire:model.live.debounce.250ms="inChatMessageSearch"
                   placeholder="Search messages in this chat..."
                   class="flex-1 bg-transparent border-none text-xs text-gray-800 placeholder-gray-400 focus:ring-0 outline-none p-0">
            @if(!empty($inChatMessageSearch))
            <span class="text-[11px] text-gray-500 font-medium">
                {{ $groupedMessages->flatten()->count() }} {{ \Illuminate\Support\Str::plural('result', $groupedMessages->flatten()->count()) }}
            </span>
            @endif
            <button type="button" wire:click="toggleInChatSearch" class="p-1 text-gray-400 hover:text-gray-600 rounded-full">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        @endif

        {{-- ── 3. Messages Stream Container ── --}}
        <div id="team-chat-messages"
             class="flex-1 overflow-y-auto px-4 md:px-8 py-4 space-y-3 relative z-10 flex flex-col scroll-smooth">
            
            {{-- System Announcement Pill --}}
            <div class="flex justify-center my-2 select-none">
                <span class="bg-[#e1f3fb] text-[#54656f] text-[11px] font-semibold px-4 py-1.5 rounded-full shadow-2xs flex items-center gap-1.5 border border-sky-100/70">
                    <svg class="w-3.5 h-3.5 text-[#00A884]" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-1 15h2v-6h-2v6zm0-8h2V7h-2v2z"/></svg>
                    {{ $activeUserId === null ? 'Team Discussion · Visible to all team members' : 'Direct Conversation with ' . $activeChatName }}
                </span>
            </div>

            @forelse($groupedMessages as $date => $messages)
                @php
                    $cDate = \Carbon\Carbon::parse($date);
                    if ($cDate->isToday()) {
                        $dateLabel = 'TODAY';
                    } elseif ($cDate->isYesterday()) {
                        $dateLabel = 'YESTERDAY';
                    } else {
                        $dateLabel = $cDate->format('d M Y');
                    }
                @endphp

                {{-- WhatsApp Date Separator Pill --}}
                <div class="flex justify-center my-3 select-none">
                    <span class="bg-white/90 backdrop-blur-xs text-gray-600 text-[10px] px-3.5 py-1 rounded-lg uppercase shadow-2xs font-bold border border-gray-200/60">
                        {{ $dateLabel }}
                    </span>
                </div>

                {{-- Messages within this date --}}
                @foreach($messages as $msg)
                    @php
                        $isOutbound = ($msg->user_id === auth()->id());
                        $hasMedia = !empty($msg->media_path);
                    @endphp

                    <div id="team-msg-{{ $msg->id }}"
                         wire:key="team-msg-{{ $msg->id }}"
                         class="flex {{ $isOutbound ? 'justify-end' : 'justify-start' }} my-1 group/msg items-end gap-1.5">

                        {{-- Outbound Hover Action (Delete) --}}
                        @if($isOutbound)
                        <div class="opacity-0 group-hover/msg:opacity-100 transition-opacity duration-150 mb-1 flex items-center">
                            <button type="button"
                                    wire:click="deleteMessage({{ $msg->id }})"
                                    wire:confirm="Delete this message?"
                                    title="Delete message"
                                    class="p-1 rounded-full text-gray-400 hover:text-red-500 hover:bg-white/80 transition-colors shadow-2xs">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                            </button>
                        </div>
                        @endif

                        {{-- Bubble Element --}}
                        <div class="max-w-[78%] md:max-w-[65%] {{ $isOutbound ? 'msg-bubble-outbound bg-[#d9fdd3] rounded-tr-xs' : 'msg-bubble-inbound bg-white rounded-tl-xs' }} rounded-2xl px-3.5 py-2 shadow-2xs border border-gray-100/60 relative msg-bubble"
                             style="background-color: {{ $isOutbound ? '#d9fdd3' : '#ffffff' }} !important;">
                            
                            {{-- Inbound Author Name (in General Group) --}}
                            @if(!$isOutbound && $activeUserId === null)
                            <p class="text-[11px] font-bold mb-1 {{ $getAuthorColor($msg->user?->name) }} select-none">
                                {{ $msg->user?->name ?? 'Team Member' }}
                            </p>
                            @endif

                            {{-- Media Rendering --}}
                            @if($hasMedia)
                                @php $mediaUrl = $msg->getMediaUrl(); @endphp
                                <div class="mb-1.5 rounded-xl overflow-hidden">
                                    @if($msg->media_type === 'image')
                                        {{-- Image thumbnail with lightbox zoom --}}
                                        <div class="relative group/media inline-block max-w-[280px] rounded-xl overflow-hidden cursor-zoom-in bg-black/5"
                                             @click="openLightbox('{{ $mediaUrl }}', '{{ addslashes($msg->body ?? '') }}')">
                                            <img src="{{ $mediaUrl }}"
                                                 alt="{{ $msg->media_name }}"
                                                 loading="lazy"
                                                 class="rounded-xl object-cover max-h-[300px] w-auto block hover:scale-[1.01] transition-transform">
                                            {{-- Download overlay button --}}
                                            <a href="{{ $mediaUrl }}"
                                               download="{{ $msg->media_name }}"
                                               @click.stop
                                               title="Download"
                                               class="absolute bottom-2 right-2 w-7 h-7 rounded-full bg-black/60 text-white flex items-center justify-center hover:bg-black/80 transition-colors shadow-md">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                            </a>
                                        </div>
                                    @elseif($msg->media_type === 'video')
                                        {{-- HTML5 Video Player --}}
                                        <div class="rounded-xl overflow-hidden bg-black max-w-[320px]">
                                            <video controls preload="metadata" class="w-full max-h-[280px] rounded-xl">
                                                <source src="{{ $mediaUrl }}">
                                                Your browser does not support the video tag.
                                            </video>
                                        </div>
                                    @elseif($msg->media_type === 'audio')
                                        {{-- Audio Player --}}
                                        <div class="p-1 min-w-[240px]">
                                            <audio controls preload="metadata" class="w-full">
                                                <source src="{{ $mediaUrl }}">
                                                Your browser does not support the audio element.
                                            </audio>
                                        </div>
                                    @else
                                        {{-- Document Card --}}
                                        <a href="{{ $mediaUrl }}"
                                           download="{{ $msg->media_name }}"
                                           target="_blank"
                                           class="flex items-center gap-3 p-2.5 rounded-xl bg-black/[0.04] hover:bg-black/[0.08] transition-colors border border-gray-200/60 max-w-[280px]">
                                            <div class="w-10 h-10 rounded-xl bg-[#0078D4] text-white flex items-center justify-center flex-shrink-0 font-bold text-xs uppercase shadow-2xs">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-xs font-semibold text-gray-800 truncate" title="{{ $msg->media_name }}">
                                                    {{ $msg->media_name ?: 'Document' }}
                                                </p>
                                                <p class="text-[10px] text-gray-500 mt-0.5">
                                                    {{ $msg->getFormattedSize() }}
                                                </p>
                                            </div>
                                            <div class="p-1.5 text-gray-500 hover:text-gray-800 flex-shrink-0">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                            </div>
                                        </a>
                                    @endif
                                </div>
                            @endif

                            {{-- Message Body with Mentions Highlighted --}}
                            @if(!empty($msg->body))
                            <p class="text-sm text-gray-800 text-left leading-relaxed select-text break-words [overflow-wrap:anywhere] [word-break:break-word]">{!! preg_replace('/(?<=^|\s)@([a-zA-Z0-9_]+)/', '<span class="inline-flex items-center px-1.5 py-0.5 rounded-md text-xs font-semibold bg-[#00A884]/15 text-[#008069]">@$1</span>', \App\Helpers\WhatsAppFormatter::toHtml($msg->body)) !!}</p>
                            @endif

                            {{-- Footer: Timestamp & Ticks --}}
                            <div class="text-[9px] text-gray-400 mt-1 flex items-center justify-end gap-1 select-none">
                                <span class="text-[10px] text-gray-400 font-medium">
                                    {{ $msg->created_at->format('g:i A') }}
                                </span>
                                @if($isOutbound)
                                <span class="{{ $msg->read_at ? 'text-[#53bdeb]' : 'text-gray-400' }} text-xs font-bold leading-none" title="{{ $msg->read_at ? 'Read' : 'Delivered' }}">✓✓</span>
                                @endif
                            </div>
                        </div>

                    </div>
                @endforeach
            @empty
                <div class="flex flex-col items-center justify-center flex-1 py-16 text-center opacity-70">
                    <div class="w-16 h-16 rounded-full bg-white/90 shadow-2xs flex items-center justify-center text-[#00A884] mb-3 border border-gray-100">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" /></svg>
                    </div>
                    <p class="text-sm font-semibold text-gray-700">No messages yet</p>
                    <p class="text-xs text-gray-500 mt-1">Start the conversation with your team!</p>
                </div>
            @endforelse

        </div>

        {{-- ── 4. Input Area / Composer: Exact WhatsApp Match with Attachment (+) & Emoji ── --}}
        <div wire:key="chat-input-{{ $activeUserId ?? 'general' }}"
             class="bg-[#f0f2f5] px-4 py-3.5 relative z-20 border-t border-gray-200 flex-shrink-0">

            {{-- ── Attachment Preview Banner (if file selected) ── --}}
            @if($attachment)
            <div class="mb-2 p-2.5 bg-white rounded-2xl border border-emerald-200 shadow-sm flex items-center justify-between gap-3 animate-fadeIn">
                <div class="flex items-center gap-3 min-w-0">
                    @php
                        $mime = $attachment->getMimeType() ?: '';
                        $isImg = str_starts_with($mime, 'image/');
                    @endphp
                    @if($isImg)
                        <div class="w-12 h-12 rounded-xl overflow-hidden bg-gray-100 flex-shrink-0 border border-gray-200">
                            <img src="{{ $attachment->temporaryUrl() }}" class="w-full h-full object-cover">
                        </div>
                    @else
                        <div class="w-12 h-12 rounded-xl bg-emerald-50 text-[#00A884] flex items-center justify-center flex-shrink-0 font-bold border border-emerald-100">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                        </div>
                    @endif
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-semibold text-gray-800 truncate">
                            {{ $attachment->getClientOriginalName() }}
                        </p>
                        <p class="text-[10px] text-gray-400 mt-0.5">
                            {{ round($attachment->getSize() / 1024, 1) }} KB · Ready to send
                        </p>
                    </div>
                </div>

                <button type="button"
                        wire:click="removeAttachment"
                        class="p-1.5 text-gray-400 hover:text-red-500 hover:bg-gray-100 rounded-full transition-colors flex-shrink-0"
                        title="Remove file">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            @endif

            {{-- Mentions Autocomplete Dropdown --}}
            <div x-show="showMentions"
                 x-cloak
                 @click.outside="showMentions = false"
                 x-transition:enter="transition ease-out duration-150"
                 x-transition:enter-start="opacity-0 translate-y-2 scale-95"
                 x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                 x-transition:leave="transition ease-in duration-100"
                 x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                 x-transition:leave-end="opacity-0 translate-y-2 scale-95"
                 class="absolute left-4 bottom-[calc(100%+8px)] w-[320px] max-w-[calc(100vw-32px)] bg-white rounded-2xl overflow-hidden z-50 border border-gray-200/90 shadow-[0_16px_45px_rgba(0,0,0,0.16)] flex flex-col">
                
                {{-- Mentions Header --}}
                <div class="px-3.5 py-2.5 bg-gradient-to-r from-gray-50 to-slate-50 border-b border-gray-100 flex items-center justify-between select-none">
                    <div class="flex items-center gap-2">
                        <span class="flex h-2 w-2 relative">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-[#00A884] opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-[#00A884]"></span>
                        </span>
                        <span class="text-xs font-bold uppercase tracking-wider text-gray-700">Mention Member</span>
                    </div>
                    <span class="text-[11px] font-medium text-gray-500 bg-white px-2 py-0.5 rounded-full border border-gray-200"
                          x-text="filteredMentions.length + (filteredMentions.length === 1 ? ' match' : ' matches')">
                    </span>
                </div>

                {{-- Mentions List --}}
                <ul class="max-h-[260px] overflow-y-auto p-1.5 list-none m-0 divide-y divide-gray-50">
                    <template x-for="(candidate, index) in filteredMentions" :key="candidate.id + '_' + index">
                        <li @click.prevent="insertMention(candidate)"
                            @mouseover="mentionIndex = index"
                            :class="mentionIndex === index ? 'bg-emerald-50/70 text-gray-900 ring-1 ring-emerald-400/40' : 'bg-white hover:bg-gray-50/80 text-gray-800'"
                            class="flex items-center gap-3 px-3 py-2 cursor-pointer rounded-xl transition-all duration-100 select-none">
                            
                            {{-- @all option --}}
                            <template x-if="candidate.isAll">
                                <div class="flex items-center gap-3 w-full min-w-0">
                                    <div class="w-8 h-8 rounded-full bg-gradient-to-br from-[#00A884] to-[#008069] flex items-center justify-center flex-shrink-0 text-white shadow-2xs">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5c-1.66 0-3 1.34-3 3s1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5C6.34 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></svg>
                                    </div>
                                    <div class="flex flex-col flex-1 min-w-0">
                                        <div class="flex items-center gap-2">
                                            <span class="font-bold text-[#00A884] text-[13px]">@all</span>
                                            <span class="text-[9px] font-bold uppercase tracking-wider bg-emerald-100 text-emerald-800 px-1.5 py-0.5 rounded-full">Everyone</span>
                                        </div>
                                        <span class="text-gray-400 text-xs truncate">Notify all team members</span>
                                    </div>
                                </div>
                            </template>

                            {{-- Specific member option --}}
                            <template x-if="!candidate.isAll">
                                <div class="flex items-center gap-3 w-full min-w-0">
                                    <div class="w-8 h-8 rounded-full bg-gradient-to-br from-teal-400 to-[#00A884] flex items-center justify-center text-white font-bold text-xs uppercase shadow-2xs flex-shrink-0">
                                        <span x-text="candidate.name ? candidate.name.trim().charAt(0).toUpperCase() : '?'"></span>
                                    </div>
                                    <div class="flex flex-col flex-1 justify-center min-w-0">
                                        <span class="text-gray-800 text-[13px] font-semibold truncate" x-text="candidate.name"></span>
                                        <span class="text-gray-400 text-[11px] truncate" x-text="candidate.email"></span>
                                    </div>
                                </div>
                            </template>
                        </li>
                    </template>
                </ul>

                {{-- Footer navigation tips --}}
                <div class="px-3.5 py-1.5 bg-gray-50/80 border-t border-gray-100 flex items-center justify-between text-[11px] text-gray-400 select-none">
                    <span class="flex items-center gap-1">
                        <kbd class="px-1 py-0.5 bg-white border border-gray-200 rounded text-[10px] font-mono shadow-2xs">↑</kbd>
                        <kbd class="px-1 py-0.5 bg-white border border-gray-200 rounded text-[10px] font-mono shadow-2xs">↓</kbd>
                        <span class="ml-0.5">navigate</span>
                    </span>
                    <span class="flex items-center gap-1">
                        <kbd class="px-1.5 py-0.5 bg-white border border-gray-200 rounded text-[10px] font-mono shadow-2xs">↵ Enter</kbd>
                        <span class="ml-0.5">select</span>
                    </span>
                </div>
            </div>

            {{-- ── Hidden Native File Inputs (Fast Multi-File Chunked Upload) ── --}}
            <input type="file" id="teamImageInput" multiple accept="image/*" @change="onFileSelected($event, 'gallery')" class="hidden">
            <input type="file" id="teamVideoInput" multiple accept="video/*" @change="onFileSelected($event, 'video')" class="hidden">
            <input type="file" id="teamAudioInput" multiple accept="audio/*" @change="onFileSelected($event, 'audio')" class="hidden">
            <input type="file" id="teamDocInput" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.zip,.rar,.7z" @change="onFileSelected($event, 'document')" class="hidden">
            <input type="file" id="teamAddMoreInput" multiple accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.zip,.rar,.7z" @change="onFileSelected($event)" class="hidden">

            {{-- ── Form Row: Exact WhatsApp Button Alignment ── --}}
            <form @submit.prevent="submitMessage()" class="flex items-end gap-1.5">
                
                {{-- 1. Attachment (+) Button & Popup Menu --}}
                <div class="relative flex-shrink-0 mb-1.5" @click.outside="attachMenuOpen = false">
                    <button type="button"
                            @click="attachMenuOpen = !attachMenuOpen; emojiPickerOpen = false;"
                            title="Attach media or document"
                            class="w-10 h-10 rounded-full hover:bg-gray-200/70 text-gray-500 hover:text-gray-700 flex items-center justify-center transition-colors">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                    </button>

                    {{-- WhatsApp Attachment Floating Menu --}}
                    <div x-show="attachMenuOpen"
                         x-cloak
                         x-transition:enter="transition ease-out duration-150"
                         x-transition:enter-start="opacity-0 translate-y-3 scale-95"
                         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                         x-transition:leave="transition ease-in duration-100"
                         x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                         x-transition:leave-end="opacity-0 translate-y-3 scale-95"
                         class="absolute left-0 bottom-[calc(100%+12px)] w-56 rounded-2xl shadow-2xl overflow-hidden border border-gray-100 bg-[#1D282F] z-50 text-white select-none">
                        
                        {{-- Photos & Images --}}
                        <button type="button"
                                @click="document.getElementById('teamImageInput').click(); attachMenuOpen = false;"
                                class="w-full flex items-center gap-3 px-4 py-3 hover:bg-[#182229] transition-colors text-left border-b border-[#2A3942]/60">
                            <div class="w-9 h-9 rounded-full flex-shrink-0 flex items-center justify-center bg-[#7B68EE] text-white">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M21 19V5c0-1.1-.9-2-2-2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2zM8.5 13.5l2.5 3.01L14.5 12l4.5 6H5l3.5-4.5z"/></svg>
                            </div>
                            <div>
                                <p class="text-[13px] font-semibold text-[#E9EDEF]">Photos & Images</p>
                                <p class="text-[10px] text-[#8696A0]">JPG, PNG, WebP, GIF</p>
                            </div>
                        </button>

                        {{-- Video --}}
                        <button type="button"
                                @click="document.getElementById('teamVideoInput').click(); attachMenuOpen = false;"
                                class="w-full flex items-center gap-3 px-4 py-3 hover:bg-[#182229] transition-colors text-left border-b border-[#2A3942]/60">
                            <div class="w-9 h-9 rounded-full flex-shrink-0 flex items-center justify-center bg-[#E91E8C] text-white">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M17 10.5V7c0-.55-.45-1-1-1H4c-.55 0-1 .45-1 1v10c0 .55.45 1 1 1h12c.55 0 1-.45 1-1v-3.5l4 4v-11l-4 4z"/></svg>
                            </div>
                            <div>
                                <p class="text-[13px] font-semibold text-[#E9EDEF]">Video</p>
                                <p class="text-[10px] text-[#8696A0]">MP4, MOV, WebM</p>
                            </div>
                        </button>

                        {{-- Audio --}}
                        <button type="button"
                                @click="document.getElementById('teamAudioInput').click(); attachMenuOpen = false;"
                                class="w-full flex items-center gap-3 px-4 py-3 hover:bg-[#182229] transition-colors text-left border-b border-[#2A3942]/60">
                            <div class="w-9 h-9 rounded-full flex-shrink-0 flex items-center justify-center bg-[#FF6B35] text-white">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 3v10.55c-.59-.34-1.27-.55-2-.55-2.21 0-4 1.79-4 4s1.79 4 4 4 4-1.79 4-4V7h4V3h-6z"/></svg>
                            </div>
                            <div>
                                <p class="text-[13px] font-semibold text-[#E9EDEF]">Audio</p>
                                <p class="text-[10px] text-[#8696A0]">MP3, WAV, OGG</p>
                            </div>
                        </button>

                        {{-- Document --}}
                        <button type="button"
                                @click="document.getElementById('teamDocInput').click(); attachMenuOpen = false;"
                                class="w-full flex items-center gap-3 px-4 py-3 hover:bg-[#182229] transition-colors text-left">
                            <div class="w-9 h-9 rounded-full flex-shrink-0 flex items-center justify-center bg-[#0078D4] text-white">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/></svg>
                            </div>
                            <div>
                                <p class="text-[13px] font-semibold text-[#E9EDEF]">Document</p>
                                <p class="text-[10px] text-[#8696A0]">PDF, Word, Excel, ZIP</p>
                            </div>
                        </button>
                    </div>
                </div>

                {{-- 2. Emoji Button & Picker --}}
                <div class="relative flex-shrink-0 mb-1.5" @click.outside="emojiPickerOpen = false">
                    <button type="button"
                            @click="emojiPickerOpen = !emojiPickerOpen; attachMenuOpen = false;"
                            title="Insert Emoji"
                            class="w-10 h-10 rounded-full hover:bg-gray-200/70 text-gray-500 hover:text-gray-700 flex items-center justify-center transition-colors">
                        <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <circle cx="12" cy="12" r="9" />
                            <path stroke-linecap="round" d="M9 10h.01M15 10h.01M8.5 14.5c1 1.2 2.2 1.8 3.5 1.8s2.5-.6 3.5-1.8" />
                        </svg>
                    </button>

                    {{-- Emoji Picker Popover --}}
                    <div x-show="emojiPickerOpen"
                         x-cloak
                         x-transition:enter="transition ease-out duration-150"
                         x-transition:enter-start="opacity-0 translate-y-3 scale-95"
                         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                         x-transition:leave="transition ease-in duration-100"
                         x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                         x-transition:leave-end="opacity-0 translate-y-3 scale-95"
                         class="absolute left-0 bottom-[calc(100%+12px)] w-80 bg-white rounded-2xl shadow-2xl border border-gray-200 z-50 overflow-hidden flex flex-col">
                        
                        {{-- Categories bar --}}
                        <div class="flex items-center border-b border-gray-100 bg-gray-50/80 px-2 py-1 gap-1">
                            <template x-for="(cat, idx) in emojiCategories" :key="idx">
                                <button type="button"
                                        @click="activeEmojiCat = idx"
                                        :class="activeEmojiCat === idx ? 'bg-white shadow-xs text-gray-800' : 'text-gray-400 hover:text-gray-600'"
                                        class="px-2.5 py-1 text-sm rounded-lg transition-colors flex items-center gap-1 font-medium">
                                    <span x-text="cat.icon"></span>
                                    <span class="text-xs" x-text="cat.name"></span>
                                </button>
                            </template>
                        </div>

                        {{-- Emojis Grid --}}
                        <div class="p-2.5 max-h-52 overflow-y-auto grid grid-cols-8 gap-1 select-none">
                            <template x-for="em in emojiCategories[activeEmojiCat]?.emojis || []" :key="em">
                                <button type="button"
                                        @click="insertEmoji(em)"
                                        class="text-xl p-1.5 hover:bg-gray-100 rounded-lg flex items-center justify-center transition-colors">
                                    <span x-text="em"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                {{-- 3. The Pill: Exact WhatsApp Text Box --}}
                <div class="relative flex-1 min-w-0 bg-white rounded-[26px] border border-transparent focus-within:border-[#00A884] focus-within:ring-1 focus-within:ring-[#00A884]/50 transition-all duration-200 flex items-center min-h-[54px] px-5 py-2 shadow-2xs"
                     wire:ignore>
                    <textarea x-ref="messageInput"
                              @input="checkMention($event)"
                              @keyup="checkMention($event)"
                              @click="checkMention($event)"
                              @keydown="handleKeydown($event)"
                              :placeholder="isGeneral ? 'Type a message... (Use @ to mention)' : 'Type a message...'"
                              rows="1"
                              class="w-full min-w-0 max-w-full bg-transparent text-[15px] resize-none leading-relaxed text-gray-800 placeholder-gray-400 py-2.5 outline-none border-none focus:ring-0 max-h-36"
                              style="outline:none !important; border:none !important; box-shadow:none !important; overflow-wrap:anywhere; word-break:break-word;"></textarea>
                </div>

                {{-- 4. Circular Send Button (Outside Pill) --}}
                <button type="submit"
                        wire:loading.attr="disabled"
                        wire:target="sendMessage"
                        title="Send Message"
                        class="w-11 h-11 rounded-full bg-[#00A884] hover:bg-[#06CF9C] active:scale-95 text-white flex items-center justify-center transition-all shadow-sm shrink-0 mb-1.5 ml-1 disabled:opacity-50">
                    <svg wire:loading.remove wire:target="sendMessage" class="w-5 h-5 ml-0.5" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/>
                    </svg>
                    <svg wire:loading wire:target="sendMessage" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                </button>
            </form>
        </div>

    </div>

    {{-- ── 5. Image Lightbox Modal ── --}}
    <div x-show="lightboxOpen"
         x-cloak
         style="display: none;"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @click.self="lightboxOpen = false"
         @keydown.escape.window="lightboxOpen = false"
         class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/90 p-4 select-none">
        
        {{-- Close button --}}
        <button type="button"
                @click="lightboxOpen = false"
                class="fixed top-4 right-4 z-10 w-10 h-10 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition-colors">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>

        {{-- Download button --}}
        <a :href="lightboxSrc"
           download
           class="fixed top-4 left-4 z-10 w-10 h-10 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition-colors"
           title="Download image">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
        </a>

        {{-- Lightbox Image --}}
        <div class="max-w-4xl max-h-[85vh] flex flex-col items-center">
            <img :src="lightboxSrc"
                 class="max-w-full max-h-[80vh] object-contain rounded-xl shadow-2xl">
            <p x-show="lightboxCaption"
               x-text="lightboxCaption"
               class="text-white/80 text-sm mt-3 text-center px-4"></p>
        </div>
    </div>

    <script wire:ignore>
        (function () {
            const registerTeamDiscussion = () => {
                if (!window.Alpine || window._teamDiscussionAlpineRegistered) return;
                window._teamDiscussionAlpineRegistered = true;

                window.Alpine.data('teamDiscussionApp', (cfg = {}) => ({
                    mobileShowChat: false,
                    searchQuery: '',
                    tabFilter: @entangle('tabFilter'),
                    showMentions: false,
                    mentionQuery: '',
                    mentionIndex: 0,
                    allMembers: cfg.allMembers || [],
                    isGeneral: !!cfg.initialIsGeneral,
                    authId: cfg.authId || 0,
                    attachMenuOpen: false,
                    emojiPickerOpen: false,
                    lightboxOpen: false,
                    lightboxSrc: '',
                    lightboxCaption: '',
                    _echoBound: false,

                    // Drag & Drop + Multi-File Fast Preview State
                    isDragging: false,
                    dragCounter: 0,
                    previewOpen: false,
                    previewEmojiPickerOpen: false,
                    isSendingMedia: false,
                    pendingFiles: [],
                    activeFileIndex: 0,
                    captionText: '',
                    maxFileBytes: 51200 * 1024, // 50 MB matches backend validation

                    get currentFile() {
                        return this.pendingFiles[this.activeFileIndex] || null;
                    },

                    get allFilesReady() {
                        return this.pendingFiles.length > 0 && this.pendingFiles.every(f => f.ready && !f.failed);
                    },

                    // Emojis
                    activeEmojiCat: 0,
                    emojiCategories: [
                        { name: 'Smileys', icon: '😊', emojis: ['😀','😃','😄','😁','😆','😅','😂','🤣','😊','😇','🙂','🙃','😉','😌','😍','🥰','😘','😗','😙','😚','😋','😛','😝','😜','🤪','🤨','🧐','🤓','😎','🥸','🤩','🥳','😏','😒','😞','😔','😟','😕','🙁','☹️','😣','😖','😫','😩','🥺','😢','😭','😤','😠','😡','🤬','🤯','😳','🥵','🥶','😱','😨','😰','😥','😓','🤗','🤔','🤭','🤫','🤥','😶','😐','😑','😬','🙄','😯','😦','😧','😮','😲','🥱','😴','🤤','😪','😵','🤐','🥴','🤢','🤮','🤧','😷','🤒','🤕','🤑','🤠'] },
                        { name: 'Gestures', icon: '👍', emojis: ['👍','👎','👌','🤌','🤏','✌️','🤞','🤟','🤘','🤙','👈','👉','👆','🖕','👇','☝️','👋','🤚','🖐️','✋','🖖','👏','🙌','👐','🤲','🤝','🙏','✍️','💅','🤳','💪','🦾','👂','🦻','👃','👀','👁️','👅','👄','💋','❤️','🧡','💛','💚','💙','💜','🖤','🤍','🤎','💔','❣️','💕','💞','💓','💗','💖','💘','💝'] },
                        { name: 'Objects', icon: '🎉', emojis: ['🎉','🎊','🎈','🎁','🏆','🥇','🥈','🥉','⚽','🏀','🏈','⚾','🎾','🏐','🏉','🎱','🏓','🏸','🥊','🎯','🎮','🎲','🎸','🎺','🥁','📱','💻','⌨️','🖥️','📷','🎥','📽️','📺','📻','⏰','⏱️','💡','🔦','📖','📚','💸','💵','💰','💳','💎','🔧','🔨','⚙️','🚀','✈️','🚗','🚲','🔥','✨','⭐','🌟'] }
                    ],

                    notify(type, message) {
                        if (window.Toast && typeof window.Toast[type] === 'function') {
                            window.Toast[type](message);
                            return;
                        }
                        document.dispatchEvent(new CustomEvent('toast', {
                            detail: { type: type, message: message }
                        }));
                    },

                    insertEmoji(emoji) {
                        const input = this.$refs.messageInput;
                        if (!input) return;
                        const start = input.selectionStart || 0;
                        const end = input.selectionEnd || 0;
                        const text = input.value || '';
                        input.value = text.substring(0, start) + emoji + text.substring(end);
                        this.$nextTick(() => {
                            input.focus();
                            input.setSelectionRange(start + emoji.length, start + emoji.length);
                        });
                    },

                    openLightbox(src, caption) {
                        this.lightboxSrc = src;
                        this.lightboxCaption = caption || '';
                        this.lightboxOpen = true;
                    },

                    get filteredMentions() {
                        let list = [];
                        if (this.isGeneral) {
                            list.push({ id: 0, name: 'all', email: 'Notify everyone', isAll: true });
                        }
                        let members = this.allMembers;
                        if (this.mentionQuery) {
                            const q = this.mentionQuery.toLowerCase();
                            members = members.filter(m => m.name.toLowerCase().includes(q) || m.email.toLowerCase().includes(q));
                        }
                        return [...list, ...members];
                    },

                    initApp() {
                        this.scrollToBottom();
                        this.$watch('$wire.activeUserId', () => {
                            this.isGeneral = (this.$wire?.activeUserId === null);
                            this.isDragging = false;
                            this.dragCounter = 0;
                            if (this.previewOpen || this.pendingFiles.length > 0) {
                                this.cancelPreview(false);
                            }
                            this.$nextTick(() => {
                                this.scrollToBottom();
                                if (this.$refs.messageInput) {
                                    this.$refs.messageInput.focus();
                                }
                            });
                        });
                        this.initEcho();
                    },

                    hasDraggedFiles(e) {
                        const types = e?.dataTransfer?.types;
                        return types ? Array.from(types).includes('Files') : false;
                    },

                    onDragEnter(e) {
                        if (!this.hasDraggedFiles(e)) return;
                        this.dragCounter++;
                        this.isDragging = true;
                    },

                    onDragLeave(e) {
                        if (!this.isDragging) return;
                        this.dragCounter--;
                        if (this.dragCounter <= 0) {
                            this.isDragging = false;
                            this.dragCounter = 0;
                        }
                    },

                    onDrop(e) {
                        this.isDragging = false;
                        this.dragCounter = 0;
                        const files = Array.from(e?.dataTransfer?.files || []);
                        if (files.length > 0) {
                            this.addFilesToPreview(files);
                        }
                    },

                    onFileSelected(event, sourceType = null) {
                        const files = Array.from(event?.target?.files || []);
                        if (event?.target) {
                            event.target.value = '';
                        }
                        if (files.length > 0) {
                            this.addFilesToPreview(files, sourceType);
                        }
                    },

                    handleChatPaste(event) {
                        const clipboardData = event.clipboardData || window.clipboardData;
                        if (!clipboardData) return;

                        const target = event.target;
                        if (target && target.tagName === 'INPUT' && target.getAttribute('x-model') !== 'captionText') {
                            return;
                        }
                        if (target && target.tagName === 'TEXTAREA' && target.getAttribute('x-ref') !== 'messageInput') {
                            return;
                        }
                        if (target && target.isContentEditable) {
                            return;
                        }

                        const files = [];
                        if (clipboardData.files && clipboardData.files.length > 0) {
                            for (let i = 0; i < clipboardData.files.length; i++) {
                                const f = clipboardData.files[i];
                                if (f && (f.size > 0 || f.name)) files.push(f);
                            }
                        }
                        if (files.length === 0 && clipboardData.items && clipboardData.items.length > 0) {
                            for (let i = 0; i < clipboardData.items.length; i++) {
                                const item = clipboardData.items[i];
                                if (item && item.kind === 'file') {
                                    const f = item.getAsFile();
                                    if (f && (f.size > 0 || f.name)) files.push(f);
                                }
                            }
                        }

                        if (files.length === 0) return;

                        event.preventDefault();
                        event.stopPropagation();

                        const normalized = files.map((file) => {
                            const mime = (file.type || '').toLowerCase();
                            const name = (file.name || '').toLowerCase();
                            if (!name || name === 'blob' || name === 'image.png' || name === 'image.jpg') {
                                const ext = mime.includes('png') ? 'png' : (mime.includes('jpeg') || mime.includes('jpg') ? 'jpg' : (mime.includes('webp') ? 'webp' : (mime.includes('gif') ? 'gif' : 'png')));
                                const d = new Date();
                                const pad = (n) => String(n).padStart(2, '0');
                                const stamp = `${d.getFullYear()}${pad(d.getMonth() + 1)}${pad(d.getDate())}_${pad(d.getHours())}${pad(d.getMinutes())}${pad(d.getSeconds())}`;
                                try {
                                    return new File([file], `image_${stamp}.${ext}`, { type: file.type || `image/${ext}` });
                                } catch (e) {
                                    return file;
                                }
                            }
                            return file;
                        });

                        this.addFilesToPreview(normalized);
                    },

                    addFilesToPreview(files, sourceType = null) {
                        const validFiles = [];
                        for (const file of files) {
                            if (!file) continue;
                            if (file.size > this.maxFileBytes) {
                                this.notify('error', `${file.name} exceeds the 50 MB size limit.`);
                                continue;
                            }
                            validFiles.push(file);
                        }

                        if (validFiles.length === 0) return;

                        // Carry over any draft message typed in composer into the preview caption
                        const draft = (this.$refs.messageInput?.value || '').trim();
                        if (draft && !this.captionText) {
                            this.captionText = draft;
                            if (this.$refs.messageInput) {
                                this.$refs.messageInput.value = '';
                            }
                        }

                        const startIdx = this.pendingFiles.length;
                        const wasOpen = this.previewOpen;

                        validFiles.forEach((file) => {
                            const bytes = file.size || 0;
                            const sizeStr = bytes >= 1048576
                                ? (bytes / 1048576).toFixed(1) + ' MB'
                                : Math.max(1, Math.round(bytes / 1024)) + ' KB';

                            const mime = (file.type || '').toLowerCase();
                            const name = file.name || 'file';
                            const extMatch = name.match(/\.([a-z0-9]+)$/i);
                            const extLabel = extMatch ? extMatch[1].toUpperCase() : 'FILE';

                            let previewType = 'document';
                            if (mime.startsWith('image/') || sourceType === 'gallery' || name.match(/\.(jpe?g|png|webp|gif|svg|bmp|ico|heic|heif)$/i)) {
                                previewType = 'image';
                            } else if (mime.startsWith('video/') || sourceType === 'video' || name.match(/\.(mp4|mov|webm|avi|mkv|3gp|m4v)$/i)) {
                                previewType = 'video';
                            } else if (mime.startsWith('audio/') || sourceType === 'audio' || name.match(/\.(mp3|wav|ogg|m4a|aac|opus|flac)$/i)) {
                                previewType = 'audio';
                            }

                            const entry = {
                                id: (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : ('f_' + Date.now() + '_' + Math.random().toString(36).slice(2)),
                                file,
                                name,
                                sizeStr,
                                extLabel,
                                type: previewType,
                                src: (previewType === 'image' || previewType === 'video' || previewType === 'audio') ? URL.createObjectURL(file) : '',
                                uploading: true,
                                progress: 5,
                                ready: false,
                                failed: false,
                                tmpPath: null,
                                mime: file.type || '',
                                size: bytes,
                                _uploadPromise: null,
                            };

                            this.pendingFiles.push(entry);
                            const reactiveEntry = this.pendingFiles[this.pendingFiles.length - 1];
                            reactiveEntry._uploadPromise = this.uploadQueuedFile(reactiveEntry);
                        });

                        this.activeFileIndex = wasOpen ? startIdx : 0;
                        this.attachMenuOpen = false;
                        this.emojiPickerOpen = false;
                        this.previewOpen = true;
                    },

                    async uploadQueuedFile(entry) {
                        const CHUNK_SIZE = 2 * 1024 * 1024;
                        const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
                        const uuid = (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : ('u_' + Date.now() + '_' + Math.random().toString(36).slice(2));
                        const totalChunks = Math.max(1, Math.ceil(entry.file.size / CHUNK_SIZE));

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
                                formData.append('dzmimetype', entry.file.type || '');

                                const resp = await fetch('/upload-attachment', {
                                    method: 'POST',
                                    body: formData,
                                    headers: { 'X-CSRF-TOKEN': token },
                                });

                                if (!resp.ok) {
                                    const err = await resp.json().catch(() => ({}));
                                    entry.uploading = false;
                                    entry.failed = true;
                                    this.notify('error', err.error || `Upload failed for ${entry.name}`);
                                    return;
                                }

                                const data = await resp.json();
                                entry.progress = Math.round(((i + 1) / totalChunks) * 100);

                                if (i === totalChunks - 1) {
                                    entry.tmpPath = data.path;
                                    entry.mime = data.mime || entry.mime;
                                    entry.size = data.size || entry.size;
                                    entry.uploading = false;
                                    entry.ready = true;
                                    entry.progress = 100;
                                }
                            }
                        } catch (e) {
                            entry.uploading = false;
                            entry.failed = true;
                            this.notify('error', `Upload failed for ${entry.name}: ${e.message || 'Network error'}`);
                        }
                    },

                    selectFile(idx) {
                        if (idx >= 0 && idx < this.pendingFiles.length) {
                            this.activeFileIndex = idx;
                        }
                    },

                    removeQueuedFile(id) {
                        const idx = this.pendingFiles.findIndex(f => f.id === id);
                        if (idx === -1) return;

                        const item = this.pendingFiles[idx];
                        if (item?.src) URL.revokeObjectURL(item.src);
                        if (item?.tmpPath && this.$wire) {
                            this.$wire.discardTempFiles([item.tmpPath]);
                        }

                        this.pendingFiles.splice(idx, 1);
                        if (this.pendingFiles.length === 0) {
                            this.cancelPreview(true);
                            return;
                        }

                        let nextIdx = this.activeFileIndex;
                        if (idx <= this.activeFileIndex) {
                            nextIdx = Math.max(0, this.activeFileIndex - 1);
                        }
                        this.activeFileIndex = Math.min(nextIdx, this.pendingFiles.length - 1);
                    },

                    cancelPreview(restoreCaption = true) {
                        const unusedPaths = this.pendingFiles
                            .map(f => f.tmpPath)
                            .filter(Boolean);

                        this.pendingFiles.forEach(f => {
                            if (f.src) URL.revokeObjectURL(f.src);
                        });

                        this.pendingFiles = [];
                        this.activeFileIndex = 0;
                        this.previewOpen = false;
                        this.previewEmojiPickerOpen = false;
                        this.isSendingMedia = false;

                        const savedCaption = this.captionText;
                        this.captionText = '';

                        if (unusedPaths.length > 0 && this.$wire) {
                            this.$wire.discardTempFiles(unusedPaths);
                        }

                        ['teamImageInput', 'teamVideoInput', 'teamAudioInput', 'teamDocInput', 'teamAddMoreInput'].forEach(id => {
                            const el = document.getElementById(id);
                            if (el) el.value = '';
                        });

                        if (restoreCaption && savedCaption && this.$refs.messageInput && !this.$refs.messageInput.value.trim()) {
                            this.$refs.messageInput.value = savedCaption;
                        }

                        if (restoreCaption) {
                            this.$nextTick(() => this.$refs.messageInput?.focus());
                        }
                    },

                    async safeSendAttachment() {
                        if (!this.pendingFiles.length || this.isSendingMedia) return;

                        if (this.pendingFiles.some(f => f.failed)) {
                            this.notify('error', 'One or more files failed to upload. Please remove them and try again.');
                            return;
                        }

                        this.isSendingMedia = true;
                        this.previewEmojiPickerOpen = false;

                        try {
                            await Promise.all(this.pendingFiles.map(f => f._uploadPromise).filter(Boolean));

                            if (this.pendingFiles.some(f => f.failed || !f.ready || !f.tmpPath)) {
                                this.isSendingMedia = false;
                                this.notify('error', 'Some files did not finish uploading. Please remove failed items and retry.');
                                return;
                            }

                            this.previewOpen = false;
                            const payload = this.pendingFiles.map(f => ({
                                tmpPath: f.tmpPath,
                                origName: f.name,
                                mime: f.mime,
                                size: f.size,
                            }));
                            const caption = (this.captionText || '').trim();

                            await this.$wire.sendUploadedMedia(payload, caption);

                            this.pendingFiles.forEach(f => {
                                if (f.src) URL.revokeObjectURL(f.src);
                            });
                            this.pendingFiles = [];
                            this.activeFileIndex = 0;
                            this.captionText = '';
                            this.isSendingMedia = false;
                            this.scrollToBottom();
                            this.$nextTick(() => this.$refs.messageInput?.focus());
                        } catch (err) {
                            console.error('[TeamDiscussion] Send media failed:', err);
                            this.isSendingMedia = false;
                            this.notify('error', 'Failed to send media. Please try again.');
                        }
                    },

                    initEcho() {
                        if (this._echoBound) return;
                        const setup = () => {
                            if (!window.Echo || typeof window.Echo.private !== 'function') {
                                setTimeout(setup, 200);
                                return;
                            }
                            if (this._echoBound) return;
                            this._echoBound = true;

                            const tenant = window.__broadcastTenant || 'app';
                            const teamChannel = tenant + '.team.discussion';
                            const userInboxChannel = tenant + '.user.' + this.authId + '.inbox';

                            window.Echo.private(teamChannel)
                                .listen('.team.message.sent', (data) => {
                                    this.handleIncomingMessage(data);
                                });

                            window.Echo.private(userInboxChannel)
                                .listen('.team.message.sent', (data) => {
                                    this.handleIncomingMessage(data);
                                });
                        };
                        setup();
                    },

                    handleIncomingMessage(data) {
                        if (!this.$wire) return;
                        this.$wire.$refresh().then(() => {
                            const currentActive = this.$wire.activeUserId;
                            const isCurrentChat = (currentActive === null && !data.recipient_id) ||
                                (currentActive !== null && (data.user_id === currentActive || data.recipient_id === currentActive));
                            if (isCurrentChat) {
                                this.scrollToBottom();
                            }
                        });
                    },

                    scrollToBottom() {
                        this.$nextTick(() => {
                            const container = document.getElementById('team-chat-messages');
                            if (container) {
                                container.scrollTop = container.scrollHeight;
                            }
                        });
                    },

                    submitMessage() {
                        if (this.showMentions) return;
                        const input = this.$refs.messageInput;
                        const text = input ? input.value.trim() : '';
                        if (!text && !this.$wire?.attachment) return;

                        this.$wire.set('newMessage', text);
                        this.$wire.sendMessage();

                        if (input) {
                            input.value = '';
                            input.focus();
                        }
                        this.scrollToBottom();
                    },

                    checkMention(e) {
                        const input = this.$refs.messageInput;
                        if (!input) return;
                        const cursorPosition = input.selectionStart;
                        const textBeforeCursor = input.value ? input.value.substring(0, cursorPosition) : '';
                        const match = textBeforeCursor.match(/@([a-zA-Z0-9_]*)$/);

                        if (match) {
                            this.showMentions = true;
                            this.mentionQuery = match[1];
                            this.mentionIndex = 0;
                        } else {
                            this.showMentions = false;
                        }
                    },

                    handleKeydown(e) {
                        if (this.showMentions) {
                            if (e.key === 'ArrowDown') {
                                e.preventDefault();
                                if (this.filteredMentions.length > 0) {
                                    this.mentionIndex = (this.mentionIndex + 1) % this.filteredMentions.length;
                                }
                            } else if (e.key === 'ArrowUp') {
                                e.preventDefault();
                                if (this.filteredMentions.length > 0) {
                                    this.mentionIndex = (this.mentionIndex - 1 + this.filteredMentions.length) % this.filteredMentions.length;
                                }
                            } else if (e.key === 'Enter' || e.key === 'Tab') {
                                e.preventDefault();
                                if (this.filteredMentions.length > 0 && this.filteredMentions[this.mentionIndex]) {
                                    this.insertMention(this.filteredMentions[this.mentionIndex]);
                                }
                            } else if (e.key === 'Escape') {
                                this.showMentions = false;
                            }
                        } else if (e.key === 'Enter' && !e.shiftKey) {
                            e.preventDefault();
                            this.submitMessage();
                        }
                    },

                    insertMention(target) {
                        const input = this.$refs.messageInput;
                        if (!input) return;
                        const tag = target.isAll ? 'all' : target.name.replace(/\s+/g, '');
                        const cursorPosition = input.selectionStart;
                        const textBeforeCursor = input.value.substring(0, cursorPosition);
                        const textAfterCursor = input.value.substring(cursorPosition);
                        const match = textBeforeCursor.match(/@([a-zA-Z0-9_]*)$/);

                        if (match) {
                            const newTextBefore = textBeforeCursor.substring(0, match.index) + '@' + tag + ' ';
                            input.value = newTextBefore + textAfterCursor;
                            this.showMentions = false;
                            this.$nextTick(() => {
                                input.focus();
                                const newCursor = newTextBefore.length;
                                input.setSelectionRange(newCursor, newCursor);
                            });
                        }
                    }
                }));
            };

            if (window.Alpine) {
                registerTeamDiscussion();
            } else {
                document.addEventListener('alpine:init', registerTeamDiscussion);
            }
        })();
    </script>
</div>
