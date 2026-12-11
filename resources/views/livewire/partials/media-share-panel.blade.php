{{--
    ═══════════════════════════════════════════════════════════════════════════════
    resources/views/livewire/partials/media-share-panel.blade.php
    ═══════════════════════════════════════════════════════════════════════════════

    Complete media-sharing UI. Included inside inbox.blade.php at two points:

      1. Inside the chat panel, near the message input:
         @include('livewire.partials.media-share-panel', ['activeConversation' => $activeConversation, ...])

      2. Standalone forward modal (controlled by Livewire props).

    Alpine.js components used:
      • mediaShareUI()   — drag-drop, preview, expiry picker
      • mediaHistoryUI() — filter tabs, infinite scroll stub
      • forwardModalUI() — conversation search + forward

    All Livewire calls go through wire:click / $wire. No direct fetch() calls
    for upload — Livewires WithFileUploads handles chunked streaming.
    ═══════════════════════════════════════════════════════════════════════════════
--}}

{{-- ══════════════════════════════════════════════════════════════════════════
     DRAG-AND-DROP UPLOAD ZONE
     ══════════════════════════════════════════════════════════════════════════ --}}
<div
    x-data="mediaShareUI()"
    x-on:dragover.prevent="onDragOver($event)"
    x-on:dragleave.prevent="onDragLeave()"
    x-on:drop.prevent="onDrop($event)"
    x-on:attachment-sent.window="resetShare()"
    class="relative"
>

    {{-- ── Drag overlay (appears when file is dragged over the chat pane) ── --}}
    <div
        x-show="isDragging"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 z-[300] flex items-center justify-center pointer-events-none"
        style="display:none;"
    >
        <div class="absolute inset-4 rounded-2xl border-2 border-dashed border-[#00A884] bg-[#00A884]/10
                    flex flex-col items-center justify-center gap-3 backdrop-blur-sm">
            <div class="w-16 h-16 rounded-full bg-[#00A884]/20 flex items-center justify-center">
                <svg class="w-8 h-8 text-[#00A884]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                </svg>
            </div>
            <p class="text-lg font-semibold text-[#00A884]">Drop to share media</p>
            <p class="text-sm text-[#00A884]/70">Images, Videos, Audio, Documents</p>
        </div>
    </div>

   

</div>

{{-- ══════════════════════════════════════════════════════════════════════════
     MEDIA HISTORY PANEL
     Slides in from the right, overlaying the conversation.
     ══════════════════════════════════════════════════════════════════════════ --}}
@if($showMediaHistory && $activeConversation)
<div
    x-data="mediaHistoryUI()"
    class="absolute inset-y-0 right-0 w-80 flex flex-col bg-[#111B21] border-l border-[#2A3942] z-40 shadow-2xl"
    x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="translate-x-full opacity-0"
    x-transition:enter-end="translate-x-0 opacity-100"
>
    {{-- Header --}}
    <div class="px-4 py-3 bg-[#202C33] border-b border-[#2A3942] flex items-center justify-between flex-shrink-0">
        <div>
            <h3 class="text-sm font-semibold text-[#E9EDEF]">Shared Media</h3>
            <p class="text-[11px] text-[#8696A0] mt-0.5">{{ $activeConversation->contact->name ?? 'Contact' }}</p>
        </div>
        <button wire:click="toggleMediaHistory" class="p-1.5 rounded-full hover:bg-white/10 text-[#8696A0] hover:text-white transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
        </button>
    </div>

    {{-- Type filter tabs --}}
    <div class="flex border-b border-[#2A3942] bg-[#202C33] flex-shrink-0 overflow-x-auto">
        @foreach([
            ['all',      '🗂️',  'All',   null],
            ['image',    '🖼️',  'Images', $mediaShareCounts['image'] ?? 0],
            ['video',    '🎬',  'Videos', $mediaShareCounts['video'] ?? 0],
            ['audio',    '🎵',  'Audio',  $mediaShareCounts['audio'] ?? 0],
            ['document', '📄',  'Docs',   $mediaShareCounts['document'] ?? 0],
        ] as [$key, $icon, $label, $count])
        <button
            wire:click="setMediaHistoryFilter('{{ $key }}')"
            class="flex-1 min-w-0 flex flex-col items-center py-2 px-1 text-[10px] font-semibold transition-colors border-b-2
                {{ $mediaHistoryFilter === $key
                    ? 'border-[#00A884] text-[#00A884]'
                    : 'border-transparent text-[#8696A0] hover:text-[#E9EDEF]' }}"
        >
            <span class="text-base leading-none mb-0.5">{{ $icon }}</span>
            <span>{{ $label }}</span>
            @if($count)
            <span class="text-[9px] text-[#8696A0]">{{ $count }}</span>
            @endif
        </button>
        @endforeach
    </div>

    {{-- Media grid / list --}}
    <div class="flex-1 overflow-y-auto p-3">

        @if($mediaShares->isEmpty())
        <div class="flex flex-col items-center justify-center h-40 text-[#8696A0]">
            <svg class="w-10 h-10 mb-3 text-[#3D5466]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                      d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01
                         M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
            <p class="text-sm">No media shared yet</p>
            <p class="text-xs mt-1">Send a file to see it here</p>
        </div>
        @else

        {{-- Image/video grid --}}
        @if(in_array($mediaHistoryFilter, ['all', 'image', 'video']))
        @php
            $gridItems = $mediaShares->filter(fn($s) => in_array($s->media_type, ['image', 'video']));
        @endphp
        @if($gridItems->isNotEmpty())
        <div class="mb-4">
            <p class="text-[10px] font-semibold text-[#8696A0] uppercase tracking-wide mb-2">Photos & Videos</p>
            <div class="grid grid-cols-3 gap-1.5">
                @foreach($gridItems as $share)
                @php $url = $share->getPublicUrl(); @endphp
                <div class="relative group aspect-square rounded-lg overflow-hidden bg-[#2A3942] cursor-pointer"
                     wire:key="share-{{ $share->id }}">

                    @if($share->media_type === 'image' && $url)
                    <img src="{{ $url }}" alt="{{ $share->original_filename }}"
                         class="w-full h-full object-cover transition-transform duration-200 group-hover:scale-105"
                         loading="lazy">
                    @elseif($share->media_type === 'video' && $url)
                    <div class="w-full h-full flex items-center justify-center bg-[#1A2530]">
                        <video src="{{ $url }}" class="w-full h-full object-cover" preload="none"
                               x-on:click.stop=""></video>
                        <div class="absolute inset-0 flex items-center justify-center">
                            <div class="w-9 h-9 rounded-full bg-black/60 flex items-center justify-center">
                                <svg class="w-5 h-5 text-white ml-0.5" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M8 5v14l11-7L8 5z"/>
                                </svg>
                            </div>
                        </div>
                    </div>
                    @else
                    <div class="w-full h-full flex items-center justify-center text-2xl">🚫</div>
                    @endif

                    {{-- Hover overlay with actions --}}
                    <div class="absolute inset-0 bg-black/60 opacity-0 group-hover:opacity-100 transition-opacity
                                flex flex-col items-center justify-center gap-2 p-2">

                        {{-- Download --}}
                        <a href="{{ route('media.share.download', $share->id) }}"
                           class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center hover:bg-white/30 transition-colors"
                           title="Download" download>
                            <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                            </svg>
                        </a>

                        {{-- Forward --}}
                        <button type="button"
                                wire:click="openForwardModal({{ $share->message_id ?? 0 }})"
                                class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center hover:bg-white/30 transition-colors"
                                title="Forward">
                            <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                            </svg>
                        </button>

                        {{-- Delete --}}
                        <button type="button"
                                wire:click="deleteShare({{ $share->id }})"
                                wire:confirm="Remove this media?"
                                class="w-7 h-7 rounded-full bg-red-500/20 flex items-center justify-center hover:bg-red-500/40 transition-colors"
                                title="Delete">
                            <svg class="w-3.5 h-3.5 text-red-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                            </svg>
                        </button>

                    </div>

                    {{-- Status badge --}}
                    @if($share->status === 'failed')
                    <div class="absolute top-1 left-1 w-4 h-4 rounded-full bg-red-500 flex items-center justify-center" title="Failed">
                        <span class="text-[8px] text-white font-bold">!</span>
                    </div>
                    @endif

                    {{-- Expiry badge --}}
                    @if($share->expires_at)
                    <div class="absolute top-1 right-1 bg-amber-500/90 rounded-full px-1 py-0.5">
                        <span class="text-[8px] text-white font-semibold">⏰</span>
                    </div>
                    @endif

                    {{-- Forward badge --}}
                    @if($share->shared_from_message_id)
                    <div class="absolute bottom-1 left-1 bg-black/60 rounded-full px-1.5 py-0.5">
                        <span class="text-[8px] text-white">↩ Fwd</span>
                    </div>
                    @endif

                    {{-- Download count --}}
                    @if($share->download_count > 0)
                    <div class="absolute bottom-1 right-1 bg-black/60 rounded-full px-1.5 py-0.5 flex items-center gap-0.5">
                        <svg class="w-2 h-2 text-white" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/>
                        </svg>
                        <span class="text-[8px] text-white">{{ $share->download_count }}</span>
                    </div>
                    @endif
                </div>
                @endforeach
            </div>
        </div>
        @endif
        @endif

        {{-- Audio & Documents list --}}
        @if(in_array($mediaHistoryFilter, ['all', 'audio', 'document']))
        @php
            $listItems = $mediaShares->filter(fn($s) => in_array($s->media_type, ['audio', 'document']));
        @endphp
        @if($listItems->isNotEmpty())
        <div>
            <p class="text-[10px] font-semibold text-[#8696A0] uppercase tracking-wide mb-2">Audio & Documents</p>
            <div class="space-y-2">
                @foreach($listItems as $share)
                @php
                    $ext = strtolower(pathinfo($share->original_filename, PATHINFO_EXTENSION));
                    $iconColor = match(true) {
                        str_contains($share->mime_type, 'pdf')   => '#E53935',
                        str_contains($share->mime_type, 'word')  => '#1565C0',
                        str_contains($share->mime_type, 'sheet') => '#2E7D32',
                        str_contains($share->mime_type, 'pres')  => '#E65100',
                        str_contains($share->mime_type, 'zip')   => '#6A1B9A',
                        str_starts_with($share->mime_type, 'audio/') => '#FF6B35',
                        default => '#455A64',
                    };
                    $iconLabel = strtoupper($ext) ?: 'FILE';
                @endphp
                <div class="flex items-center gap-3 px-3 py-2.5 rounded-xl bg-[#202C33] border border-[#2A3942]/60 group"
                     wire:key="share-doc-{{ $share->id }}">

                    {{-- Icon --}}
                    <div class="flex-shrink-0 relative" style="width:36px; height:44px;">
                        <svg viewBox="0 0 40 48" fill="none" xmlns="http://www.w3.org/2000/svg" style="width:36px; height:44px;">
                            <rect width="40" height="48" rx="6" fill="{{ $iconColor }}"/>
                            <path d="M28 0L40 12H28V0Z" fill="rgba(0,0,0,0.25)"/>
                            <rect x="8" y="20" width="24" height="2" rx="1" fill="rgba(255,255,255,0.5)"/>
                            <rect x="8" y="26" width="18" height="2" rx="1" fill="rgba(255,255,255,0.4)"/>
                            <rect x="8" y="32" width="20" height="2" rx="1" fill="rgba(255,255,255,0.3)"/>
                        </svg>
                        <span class="absolute bottom-1 left-0 right-0 text-center text-white font-black leading-none"
                              style="font-size:7px;">{{ $iconLabel }}</span>
                    </div>

                    {{-- Info --}}
                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-semibold text-[#E9EDEF] truncate" title="{{ $share->original_filename }}">
                            {{ $share->original_filename }}
                        </p>
                        <div class="flex items-center gap-1.5 mt-0.5 flex-wrap">
                            <span class="text-[10px] text-[#8696A0]">{{ $share->human_file_size }}</span>
                            <span class="text-[10px] text-[#3D5466]">·</span>
                            <span class="text-[10px] text-[#8696A0]">{{ $share->sender?->name ?? 'You' }}</span>
                            <span class="text-[10px] text-[#3D5466]">·</span>
                            <span class="text-[10px] text-[#8696A0]">{{ $share->created_at->diffForHumans() }}</span>
                            @if($share->download_count > 0)
                            <span class="text-[10px] text-[#3D5466]">·</span>
                            <span class="text-[10px] text-[#8696A0]">↓ {{ $share->download_count }}</span>
                            @endif
                        </div>
                        {{-- Status indicator --}}
                        <div class="flex items-center gap-1 mt-0.5">
                            @if($share->status === 'sent')
                                <svg class="w-3 h-3 text-[#8696A0]" fill="currentColor" viewBox="0 0 24 24"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41L9 16.17z"/></svg>
                                <span class="text-[9px] text-[#8696A0]">Sent</span>
                            @elseif($share->status === 'delivered')
                                <svg class="w-3 h-3 text-[#8696A0]" fill="currentColor" viewBox="0 0 24 24"><path d="M0.41 13.41L6 19l1.41-1.42L1.83 12 0.41 13.41zm5.15 2.17L6 16l12-12-1.41-1.42-12 12zM18 7l-1.41-1.42-6.35 6.35 1.42 1.41L18 7z"/></svg>
                                <span class="text-[9px] text-[#8696A0]">Delivered</span>
                            @elseif($share->status === 'read')
                                <svg class="w-3 h-3 text-[#53BDEB]" fill="currentColor" viewBox="0 0 24 24"><path d="M0.41 13.41L6 19l1.41-1.42L1.83 12 0.41 13.41zm5.15 2.17L6 16l12-12-1.41-1.42-12 12zM18 7l-1.41-1.42-6.35 6.35 1.42 1.41L18 7z"/></svg>
                                <span class="text-[9px] text-[#53BDEB]">Read</span>
                            @elseif($share->status === 'failed')
                                <svg class="w-3 h-3 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                                <span class="text-[9px] text-red-400">Failed</span>
                            @else
                                <svg class="w-3 h-3 text-amber-400 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                                <span class="text-[9px] text-amber-400">Uploading</span>
                            @endif
                            @if($share->expires_at)
                                <span class="text-[9px] text-amber-400 ml-1">· ⏰ {{ $share->expires_at->diffForHumans() }}</span>
                            @endif
                        </div>
                    </div>

                    {{-- Actions --}}
                    <div class="flex flex-col gap-1.5 flex-shrink-0 opacity-0 group-hover:opacity-100 transition-opacity">
                        <a href="{{ route('media.share.download', $share->id) }}"
                           class="w-7 h-7 rounded-full bg-[#2A3942] flex items-center justify-center hover:bg-[#3D5466] transition-colors"
                           title="Download" download>
                            <svg class="w-3.5 h-3.5 text-[#00A884]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                            </svg>
                        </a>
                        @if($share->message_id)
                        <button type="button"
                                wire:click="openForwardModal({{ $share->message_id }})"
                                class="w-7 h-7 rounded-full bg-[#2A3942] flex items-center justify-center hover:bg-[#3D5466] transition-colors"
                                title="Forward">
                            <svg class="w-3.5 h-3.5 text-[#8696A0]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                            </svg>
                        </button>
                        @endif
                        <button type="button"
                                wire:click="deleteShare({{ $share->id }})"
                                wire:confirm="Remove this media?"
                                class="w-7 h-7 rounded-full bg-[#2A3942] flex items-center justify-center hover:bg-red-900/40 transition-colors"
                                title="Delete">
                            <svg class="w-3.5 h-3.5 text-[#8696A0] hover:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                            </svg>
                        </button>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
        @endif
        @endif

        {{-- Pagination --}}
        @if($mediaShares->hasPages())
        <div class="mt-4 flex justify-center">
            {{ $mediaShares->links() }}
        </div>
        @endif

        @endif {{-- end @if($mediaShares->isEmpty()) --}}
    </div>
</div>
@endif

{{-- ══════════════════════════════════════════════════════════════════════════
     FORWARD MODAL
     ══════════════════════════════════════════════════════════════════════════ --}}
@if($showForwardModal)
<div
    x-data="forwardModalUI()"
    class="fixed inset-0 z-[500] flex items-center justify-center p-4"
    style="background: rgba(0,0,0,0.7); backdrop-filter: blur(4px);"
    @keydown.escape.window="$wire.closeForwardModal()"
>
    <div class="w-full max-w-md rounded-2xl overflow-hidden shadow-2xl"
         style="background: #1D282F; border: 1px solid #2A3942;"
         @click.stop>

        {{-- Header --}}
        <div class="px-5 py-4 bg-[#075E54] flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-full bg-white/20 flex items-center justify-center">
                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-white">Forward Media</h3>
                    <p class="text-[11px] text-green-200">Select a conversation</p>
                </div>
            </div>
            <button wire:click="closeForwardModal" class="p-1.5 rounded-full hover:bg-white/10 text-white/70 hover:text-white transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- Search conversations --}}
        <div class="px-4 py-3 border-b border-[#2A3942]">
            <div class="relative">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[#8696A0]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input
                    type="text"
                    wire:model.live="forwardSearch"
                    placeholder="Search conversations…"
                    class="w-full pl-9 pr-4 py-2 bg-[#2A3942] rounded-full text-sm text-[#E9EDEF]
                           placeholder-[#8696A0] focus:outline-none focus:ring-1 focus:ring-[#00A884]"
                >
            </div>
        </div>

        {{-- Conversation list --}}
        <div class="max-h-72 overflow-y-auto">
            <div wire:loading.flex wire:target="forwardSearch" class="h-24 w-full flex-col items-center justify-center text-[#8696A0] gap-2 hidden">
                <svg class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
            </div>
            <div wire:loading.remove wire:target="forwardSearch">
                @forelse($forwardableConversations ?? [] as $conv)
                <button
                    type="button"
                    wire:click="$set('forwardToConvId', {{ $conv->id }})"
                    class="w-full flex items-center gap-3 px-4 py-3 hover:bg-[#202C33] transition-colors text-left border-b border-[#2A3942]/40"
                    :class="{ 'bg-[#182229]': {{ $forwardToConvId ?? 'null' }} === {{ $conv->id }} }"
                >
                <div class="w-10 h-10 rounded-full bg-gradient-to-br from-green-400 to-teal-500 flex items-center justify-center text-white font-bold uppercase flex-shrink-0">
                    {{ substr($conv->contact->name ?? $conv->contact->phone, 0, 1) }}
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-semibold text-[#E9EDEF] truncate">
                        {{ \App\Models\Contact::formatPhone($conv->contact->name ?? null) ?? 'Unknown' }}
                    </p>
                    <p class="text-xs text-[#8696A0] truncate">{{ \App\Models\Contact::formatPhone($conv->contact->phone ?? null) ?? '' }}</p>
                </div>
                @if($forwardToConvId === $conv->id)
                <svg class="w-5 h-5 text-[#00A884] flex-shrink-0" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41L9 16.17z"/>
                </svg>
                @endif
            </button>
            @empty
            <div class="flex flex-col items-center justify-center h-24 text-[#8696A0]">
                <p class="text-sm">No other conversations</p>
            </div>
            @endforelse
            </div>
        </div>

        {{-- Footer --}}
        <div class="px-4 py-3 bg-[#202C33] border-t border-[#2A3942] flex items-center justify-between">
            <button wire:click="closeForwardModal"
                    class="px-4 py-2 text-sm text-[#8696A0] hover:text-[#E9EDEF] transition-colors rounded-lg hover:bg-[#2A3942]">
                Cancel
            </button>
            <button
                wire:click="forwardMedia"
                wire:loading.attr="disabled"
                wire:target="forwardMedia"
                :disabled="{{ $forwardToConvId ? 'false' : 'true' }}"
                class="px-5 py-2 rounded-full text-sm font-semibold transition-all
                       {{ $forwardToConvId
                            ? 'bg-[#00A884] hover:bg-[#06CF9C] text-white active:scale-95'
                            : 'bg-[#2A3942] text-[#3D5466] cursor-not-allowed' }}"
            >
                <span wire:loading.remove wire:target="forwardMedia">Forward ↩</span>
                <span wire:loading wire:target="forwardMedia" class="flex items-center gap-1.5">
                    <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                    </svg>
                    Forwarding…
                </span>
            </button>
        </div>
    </div>
</div>
@endif

{{-- ══════════════════════════════════════════════════════════════════════════
     FORWARD BUTTON on each media message bubble
     (Insert this inside message-media.blade.php for image/video/audio/document types)
     ══════════════════════════════════════════════════════════════════════════ --}}
{{--
    Add this button snippet inside each media case in message-media.blade.php,
    alongside the existing download button. Example for the image case:

    <button type="button"
            wire:click="openForwardModal({{ $message->id }})"
            class="absolute bottom-2 left-2 w-7 h-7 rounded-full flex items-center justify-center
                   opacity-0 group-hover/img:opacity-100 focus:opacity-100
                   transition-opacity duration-150 shadow-md"
            style="background:rgba(0,0,0,0.55); backdrop-filter:blur(2px);"
            aria-label="Forward media" title="Forward media">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2.5"
             stroke-linecap="round" stroke-linejoin="round">
            <path d="M13 7l5 5m0 0l-5 5m5-5H6"/>
        </svg>
    </button>
--}}

{{-- ══════════════════════════════════════════════════════════════════════════
     ALPINE.JS COMPONENTS  (add to the <script> block in inbox.blade.php)
     ══════════════════════════════════════════════════════════════════════════ --}}
<script>
/**
 * mediaShareUI()
 * Handles drag-and-drop upload zone.
 */
function mediaShareUI() {
    return {
        isDragging:      false,

        resetShare() {
            this.isDragging = false;
        },

        // ── Drag & drop ────────────────────────────────────────────
        onDragOver(event) {
            // Only activate for file drags
            if (event.dataTransfer.types.includes('Files')) {
                this.isDragging = true;
            }
        },

        onDragLeave() {
            this.isDragging = false;
        },

        onDrop(event) {
            this.isDragging = false;
            const files = event.dataTransfer.files;
            if (!files || files.length === 0) return;

            const file = files[0];

            // Validate client-side before handing to Livewire
            const allowedMimes = [
                'image/jpeg','image/png','image/webp','image/gif',
                'video/mp4','video/3gpp','video/quicktime','video/webm','video/x-msvideo',
                'audio/aac','audio/mp4','audio/mpeg','audio/ogg','audio/wav',
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.ms-powerpoint',
                'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'text/plain','application/zip','application/x-zip-compressed',
            ];

            const mimeBase = file.type.split(';')[0].toLowerCase();
            if (!allowedMimes.includes(mimeBase)) {
                window.dispatchEvent(new CustomEvent('toast', {
                    detail: { type: 'error', message: `Unsupported file type: ${mimeBase}` }
                }));
                return;
            }

            // Trigger the Livewire file input programmatically
            const input = document.querySelector('[x-ref="livewireFileInput"]');
            if (!input) return;

            // Create a DataTransfer to set files on the hidden input
            const dt = new DataTransfer();
            dt.items.add(file);
            input.files = dt.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));

            // Show preview via the existing attachmentUI()
            const previewFn = window._attachmentUIShowPreview;
            if (previewFn) previewFn(file);
        },
    };
}

/**
 * mediaHistoryUI()
 * Conversation search for the forward modal.
 */
function mediaHistoryUI() {
    return {};
}

/**
 * forwardModalUI()
 * Conversation search inside the forward modal.
 */
function forwardModalUI() {
    return {
        convSearch: '',
    };
}
</script>