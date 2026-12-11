{{--
    message-media.blade.php
    Renders the media portion of a WhatsApp message bubble.
    Variables: $message (Message model), $isOutbound (bool)
--}}

@php
    $type = $message->type ?? 'text';
    $mediaUrl = $message->getPublicMediaUrl();
    $meta = $message->meta_json ?? [];
    $bubbleBg = $isOutbound ? '#d9fdd3' : '#FAF6EE';
@endphp

@if ($message->isDeletedFromStorage())
    @php
        $delInfo = $message->deleted_from_storage_info;
        $mediaLabel = match ($type) {
            'image' => 'Photo',
            'video' => 'Video',
            'audio', 'voice', 'ptt' => 'Audio',
            'document' => 'Document',
            'gif' => 'GIF',
            'sticker' => 'Sticker',
            default => 'Media',
        };
    @endphp
    <div class="flex items-start gap-2.5 px-3 py-2.5 rounded-xl border select-none {{ $isOutbound ? 'bg-black/[0.04] border-black/10' : 'bg-black/[0.03] border-black/10' }}"
         style="min-width: 220px; max-width: 290px;">
        <div class="w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 mt-0.5 bg-red-50 text-red-500 border border-red-200/80">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
            </svg>
        </div>
        <div class="min-w-0 flex-1">
            <p class="text-xs font-semibold italic text-gray-700 leading-snug">
                {{ $mediaLabel }} deleted from CRM
            </p>
            @if (!empty($delInfo['deleted_by']))
            <p class="text-[11px] text-gray-500 leading-snug mt-0.5 truncate">
                Deleted by <span class="font-semibold text-gray-700">{{ $delInfo['deleted_by'] }}</span>
            </p>
            @endif
            @if (!empty($delInfo['deleted_at']))
            <p class="text-[10.5px] text-gray-400 leading-snug mt-0.5">
                {{ $delInfo['deleted_at'] }}
            </p>
            @endif
        </div>
    </div>
@else
@switch($type)

    {{-- ── IMAGE ───────────────────────────────────────────────── --}}
    @case('image')
        @if ($mediaUrl)
            {{-- Lightbox trigger (Alpine.js) --}}
            <div x-data="{ failed: false }">
                <div x-show="!failed" class="relative group/img inline-block overflow-hidden rounded-xl bg-black/[0.04]" style="max-width:280px; width:fit-content;">
                    <button @click="$dispatch('open-image-lightbox', { id: {{ $message->id }}, url: {{ Js::from($mediaUrl) }}, caption: {{ Js::from($message->body ?? '') }}, time: {{ Js::from($message->created_at?->format('d M Y \a\t g:i A') ?? '') }} })" class="block w-full focus:outline-none cursor-pointer" type="button">
                        <div x-data="{ loaded: false }"
                             x-init="$nextTick(() => { if ($refs.imgEl && $refs.imgEl.complete && $refs.imgEl.naturalWidth > 0) loaded = true; })"
                             class="relative overflow-hidden rounded-xl">
                            {{-- Shimmer skeleton: only visible while image is truly loading --}}
                            <div x-show="!loaded"
                                 class="rounded-xl"
                                 style="width:260px; height:180px; background: linear-gradient(90deg, #e8e8e8 25%, #f5f5f5 50%, #e8e8e8 75%); background-size: 200% 100%; animation: shimmer 1.2s infinite;"></div>
                            <img x-ref="imgEl"
                                src="{{ $mediaUrl }}" alt="{{ $message->body ?? '' }}"
                                loading="eager" decoding="async" fetchpriority="high"
                                class="rounded-xl cursor-zoom-in object-cover block transition-all duration-200"
                                style="max-width:280px; max-height:320px; width:auto; height:auto; min-width:140px; display:block;"
                                :class="loaded ? 'opacity-100' : 'opacity-0 absolute top-0 left-0 w-0 h-0 pointer-events-none'"
                                @load="loaded = true"
                                onerror="failed = true"
                            >
                        </div>
                    </button>
                    {{-- Download button overlay (bottom-right of thumbnail) --}}
                    <button type="button" @click.stop="waMediaDownload({{ Js::from($mediaUrl) }}, 'image')"
                        class="absolute bottom-2 right-2 w-7 h-7 rounded-full flex items-center justify-center opacity-90 sm:opacity-0 sm:group-hover/img:opacity-100 hover:scale-105 active:scale-95 transition-all duration-150 shadow-md z-10"
                        style="background:rgba(0,0,0,0.6); backdrop-filter:blur(3px);" aria-label="Download image"
                        title="Download image">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2.5"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 3v13M7 11l5 5 5-5" />
                            <path d="M4 20h16" />
                        </svg>
                    </button>
                    {{-- Share button overlay (bottom-left of thumbnail) --}}
                    <button type="button" @click.stop="$wire.openBulkShareModal({{ $message->id }})"
                        class="absolute bottom-2 left-2 w-7 h-7 rounded-full flex items-center justify-center opacity-90 sm:opacity-0 sm:group-hover/img:opacity-100 hover:scale-105 active:scale-95 transition-all duration-150 shadow-md z-10"
                        style="background:rgba(0,168,132,0.85); backdrop-filter:blur(3px);" aria-label="Share media"
                        title="Share to conversations">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2.5"
                            stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="18" cy="5" r="3" />
                            <circle cx="6" cy="12" r="3" />
                            <circle cx="18" cy="19" r="3" />
                            <line x1="8.59" y1="13.51" x2="15.42" y2="17.49" />
                            <line x1="15.41" y1="6.51" x2="8.59" y2="10.49" />
                        </svg>
                    </button>
                </div>

                {{-- Fallback retry card when stream/file fails --}}
                <div x-show="failed" style="display:none;">
                    <div x-data="{ downloading: false }"
                         class="pending-media-card flex items-center justify-between gap-3 px-3 py-2.5 rounded-xl transition-all"
                         style="background: {{ $isOutbound ? 'rgba(7,94,84,0.08)' : 'rgba(0,0,0,0.04)' }}; border: 1px solid {{ $isOutbound ? 'rgba(7,94,84,0.18)' : 'rgba(0,0,0,0.08)' }}; min-width: 220px; max-width: 280px;">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="w-9 h-9 rounded-full flex items-center justify-center flex-shrink-0"
                                 style="background: {{ $isOutbound ? 'rgba(7,94,84,0.15)' : 'rgba(0,168,132,0.12)' }};">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: #00A884;">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                        d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-semibold text-gray-800 dark:text-gray-200 truncate">Photo</p>
                                <p class="text-[11px] text-gray-500 truncate" x-text="downloading ? 'Downloading…' : 'Tap to retry'">Tap to retry</p>
                            </div>
                        </div>
                        <button type="button"
                            @click.stop="downloading = true; window.downloadPendingMedia({{ $message->id }}, $el)"
                            class="flex-shrink-0 w-8 h-8 rounded-full flex items-center justify-center transition-all hover:scale-105 active:scale-95 shadow-sm"
                            style="background: #00A884; color: #ffffff;"
                            title="Retry download">
                            <svg class="dl-icon w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2"
                                    d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                            </svg>
                            <svg class="dl-spinner w-4 h-4 animate-spin hidden" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>
        @else
            @php
                $hasSource = !empty($message->media_id) || !empty($meta['gowa_media_path']) || !empty($message->whatsapp_id);
            @endphp
            <div x-data="{ downloading: false }"
                 x-init="if ({{ $hasSource ? 'true' : 'false' }}) { $nextTick(() => { window.downloadPendingMedia && window.downloadPendingMedia({{ $message->id }}, $refs.dlBtn); }); }"
                 class="pending-media-card flex items-center justify-between gap-3 px-3 py-2.5 rounded-xl transition-all"
                 style="background: {{ $isOutbound ? 'rgba(7,94,84,0.08)' : 'rgba(0,0,0,0.04)' }}; border: 1px solid {{ $isOutbound ? 'rgba(7,94,84,0.18)' : 'rgba(0,0,0,0.08)' }}; min-width: 220px; max-width: 280px;">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-9 h-9 rounded-full flex items-center justify-center flex-shrink-0"
                         style="background: {{ $isOutbound ? 'rgba(7,94,84,0.15)' : 'rgba(0,168,132,0.12)' }};">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: #00A884;">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-gray-800 dark:text-gray-200 truncate">Photo</p>
                        <p class="text-[11px] text-gray-500 truncate" x-text="downloading ? 'Downloading…' : 'Tap to download'">Tap to download</p>
                    </div>
                </div>
                <button type="button" x-ref="dlBtn"
                    @click.stop="downloading = true; window.downloadPendingMedia({{ $message->id }}, $el)"
                    class="flex-shrink-0 w-8 h-8 rounded-full flex items-center justify-center transition-all hover:scale-105 active:scale-95 shadow-sm"
                    style="background: #00A884; color: #ffffff;"
                    title="Download Photo">
                    <svg class="dl-icon w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2"
                            d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                    </svg>
                    <svg class="dl-spinner w-4 h-4 animate-spin hidden" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                    </svg>
                </button>
            </div>
        @endif
    @break

    {{-- ── GIF ─────────────────────────────────────────────────── --}}
    @case('gif')
        @if ($mediaUrl)
            @php $gifExt = strtolower(pathinfo($mediaUrl, PATHINFO_EXTENSION)); @endphp
            <div class="block rounded-lg overflow-hidden relative group/gif" style="max-width:280px;">
                @if (in_array($gifExt, ['mp4', 'webm']))
                    {{-- WhatsApp sends GIFs as looping silent videos --}}
                    <video autoplay loop muted playsinline class="w-full object-contain rounded-lg"
                        style="max-height:280px; background:#000;"
                        onerror="this.onerror=null; this.style.display='none'; this.insertAdjacentHTML('afterend','<span class=\'text-xs text-gray-400\'>GIF unavailable</span>')">
                        <source src="{{ $mediaUrl }}">
                    </video>
                @else
                    <img src="{{ $mediaUrl }}" alt="GIF" loading="lazy" class="w-full object-contain rounded-lg"
                        style="max-height:280px; background:#000;"
                        onerror="this.outerHTML='<span class=\'text-xs text-gray-400\'>GIF unavailable</span>'">
                @endif
                <div class="absolute bottom-1 left-1">
                    <span
                        class="text-[9px] font-black text-white bg-black/60 rounded px-1.5 py-0.5 leading-none tracking-wide">GIF</span>
                </div>
                {{-- Download overlay (bottom-right) --}}
                <button type="button"
                    onclick="event.stopPropagation(); waMediaDownload({{ Js::from($mediaUrl) }}, 'video')"
                    class="absolute bottom-1 right-1 w-7 h-7 rounded-full flex items-center justify-center
                           transition-opacity duration-150 shadow-md"
                    style="background:rgba(0,0,0,0.55);" aria-label="Download GIF" title="Download GIF">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="white"
                        stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3v13M7 11l5 5 5-5" />
                        <path d="M4 20h16" />
                    </svg>
                </button>
            </div>
        @else
            @php
                $hasSource = !empty($message->media_id) || !empty($meta['gowa_media_path']) || !empty($message->whatsapp_id);
            @endphp
            <div x-data="{ downloading: false }"
                 x-init="if ({{ $hasSource ? 'true' : 'false' }}) { $nextTick(() => { window.downloadPendingMedia && window.downloadPendingMedia({{ $message->id }}, $refs.dlBtn); }); }"
                 class="pending-media-card flex items-center justify-between gap-3 px-3 py-2 rounded-xl transition-all"
                 style="background: {{ $isOutbound ? 'rgba(7,94,84,0.08)' : 'rgba(0,0,0,0.04)' }}; border: 1px solid {{ $isOutbound ? 'rgba(7,94,84,0.18)' : 'rgba(0,0,0,0.08)' }}; min-width: 200px; max-width: 260px;">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="text-base">🎞️</span>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-gray-800 dark:text-gray-200 truncate">GIF</p>
                        <p class="text-[10px] text-gray-500 truncate" x-text="downloading ? 'Downloading…' : 'Tap to download'">Tap to download</p>
                    </div>
                </div>
                <button type="button" x-ref="dlBtn"
                    @click.stop="downloading = true; window.downloadPendingMedia({{ $message->id }}, $el)"
                    class="flex-shrink-0 w-7 h-7 rounded-full flex items-center justify-center transition-all hover:scale-105 active:scale-95 shadow-sm"
                    style="background: #00A884; color: #ffffff;" title="Download GIF">
                    <svg class="dl-icon w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                    </svg>
                    <svg class="dl-spinner w-3.5 h-3.5 animate-spin hidden" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                    </svg>
                </button>
            </div>
        @endif
    @break

    {{-- ── STICKER ──────────────────────────────────────────────── --}}
    @case('sticker')
        @if ($mediaUrl)
            <img src="{{ $mediaUrl }}" alt="Sticker" loading="lazy" class="w-[160px] h-[160px] object-contain"
                onerror="this.outerHTML='<span class=\'text-5xl\'>🎭</span>'">
        @else
            <span class="text-5xl">🎭</span>
        @endif
    @break

    {{-- ── VIDEO ────────────────────────────────────────────────── --}}
    @case('video')
        @php
            $videoMeta = $message->meta_json ?? [];
            $videoCaption = $videoMeta['caption'] ?? ($message->body ?? '');
            $videoMime = $videoMeta['mime_type'] ?? 'video/mp4';
            $videoFileSize = $videoMeta['file_size'] ?? null;
            $videoSizeStr = $videoFileSize
                ? ($videoFileSize >= 1048576
                    ? number_format($videoFileSize / 1048576, 1) . ' MB'
                    : number_format($videoFileSize / 1024, 0) . ' KB')
                : null;
            $videoPoster = $message->getVideoThumbnailUrl();
        @endphp
        @if ($mediaUrl)
            {{-- WhatsApp-style video player with Alpine.js --}}
            <div x-data="videoPlayer()" x-init="init($refs.videoEl)"
                class="rounded-xl overflow-hidden relative select-none group"
                style="max-width:330px; width:100%; background:#0f172a; cursor:pointer;" x-on:click="togglePlay()"
                x-on:dblclick.prevent="toggleFullscreen($el)">

                {{-- The actual video element --}}
                <video x-ref="videoEl" preload="metadata" playsinline class="w-full block object-cover"
                    @if($videoPoster) poster="{{ $videoPoster }}" @endif
                    style="max-height:320px; min-height:160px; width:100%; aspect-ratio:16/9; background:#0f172a; display:block; object-fit:cover;"
                    x-on:ended="onEnded()" x-on:timeupdate="onTimeUpdate()" x-on:loadedmetadata="onMetadata()"
                    x-on:waiting="buffering = true" x-on:canplay="buffering = false" x-on:error="hasError = true">
                    <source src="{{ $mediaUrl }}#t=0.001" type="{{ $videoMime }}">
                </video>

                {{-- Buffering spinner (shown while loading) --}}
                <div x-show="buffering && !hasError && !ended"
                    class="absolute inset-0 flex items-center justify-center pointer-events-none" style="display:none;">
                    <div class="w-12 h-12 rounded-full bg-black/60 flex items-center justify-center">
                        <svg class="w-6 h-6 text-white animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                stroke-width="4" />
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                        </svg>
                    </div>
                </div>

                {{-- Error state --}}
                <div x-show="hasError"
                    class="absolute inset-0 flex flex-col items-center justify-center bg-black/80 rounded-xl"
                    style="display:none;">
                    <svg class="w-10 h-10 text-red-400 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                    </svg>
                    <p class="text-white/80 text-xs text-center px-4">Video couldn't be played.<br>
                        <a href="{{ $mediaUrl }}" download target="_blank"
                            class="underline text-[#00A884] mt-1 inline-block" x-on:click.stop>Download instead</a>
                    </p>
                </div>

                {{-- Big play overlay — shown before first play --}}
                <div x-show="!playing && !hasError" x-transition:enter="transition ease-out duration-100"
                    x-transition:enter-start="opacity-0 scale-90" x-transition:enter-end="opacity-100 scale-100"
                    x-transition:leave="transition ease-in duration-75" x-transition:leave-start="opacity-100 scale-100"
                    x-transition:leave-end="opacity-0 scale-90"
                    class="absolute inset-0 flex items-center justify-center pointer-events-none"
                    style="background: rgba(0,0,0,0.22);">
                    <div class="w-14 h-14 rounded-full flex items-center justify-center shadow-lg"
                        style="background: rgba(0,0,0,0.55); backdrop-filter:blur(2px);">
                        <svg class="w-7 h-7 text-white" style="margin-left:3px;" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M8 5v14l11-7L8 5z" />
                        </svg>
                    </div>
                </div>

                {{-- Duration badge (top-right, shown before playing) --}}
                <div x-show="duration && !playing" x-text="duration"
                    class="absolute top-2 right-2 text-white text-[10px] font-semibold px-1.5 py-0.5 rounded"
                    style="background:rgba(0,0,0,0.55); display:none;"></div>

                {{-- Bottom controls bar --}}
                <div class="absolute bottom-0 left-0 right-0 flex flex-col gap-0"
                    style="background: linear-gradient(to top, rgba(0,0,0,0.7) 0%, transparent 100%); padding: 16px 10px 8px; pointer-events:none;"
                    x-show="playing || ended">

                    {{-- Progress bar (clickable) --}}
                    <div class="w-full h-1.5 rounded-full mb-1.5 cursor-pointer relative overflow-hidden"
                        style="background:rgba(255,255,255,0.3); pointer-events:auto;" x-on:click.stop="seekBar($event)">
                        <div class="h-full rounded-full transition-none" style="background:#00A884;"
                            :style="{ width: progress + '%' }"></div>
                    </div>

                    {{-- Time + controls row --}}
                    <div class="flex items-center gap-2" style="pointer-events:auto;">
                        {{-- Play/Pause mini button --}}
                        <button x-on:click.stop="togglePlay()"
                            class="flex-shrink-0 text-white hover:text-[#00A884] transition-colors" type="button">
                            <svg x-show="!playing" class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M8 5v14l11-7L8 5z" />
                            </svg>
                            <svg x-show="playing" class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"
                                style="display:none;">
                                <path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z" />
                            </svg>
                        </button>

                        {{-- Time display --}}
                        <span class="text-white text-[10px] font-medium flex-1"
                            x-text="currentTime + (duration ? ' / ' + duration : '')">0:00</span>

                        {{-- Mute button --}}
                        <button x-on:click.stop="toggleMute()"
                            class="flex-shrink-0 text-white hover:text-[#00A884] transition-colors" type="button">
                            <svg x-show="!muted" class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                                <path
                                    d="M3 9v6h4l5 5V4L7 9H3zm13.5 3c0-1.77-1.02-3.29-2.5-4.03v8.05c1.48-.73 2.5-2.25 2.5-4.02zM14 3.23v2.06c2.89.86 5 3.54 5 6.71s-2.11 5.85-5 6.71v2.06c4.01-.91 7-4.49 7-8.77s-2.99-7.86-7-8.77z" />
                            </svg>
                            <svg x-show="muted" class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"
                                style="display:none;">
                                <path
                                    d="M16.5 12c0-1.77-1.02-3.29-2.5-4.03v2.21l2.45 2.45c.03-.2.05-.41.05-.63zm2.5 0c0 .94-.2 1.82-.54 2.64l1.51 1.51C20.63 14.91 21 13.5 21 12c0-4.28-2.99-7.86-7-8.77v2.06c2.89.86 5 3.54 5 6.71zM4.27 3L3 4.27 7.73 9H3v6h4l5 5v-6.73l4.25 4.25c-.67.52-1.42.93-2.25 1.18v2.06c1.38-.31 2.63-.95 3.69-1.81L19.73 21 21 19.73l-9-9L4.27 3zM12 4L9.91 6.09 12 8.18V4z" />
                            </svg>
                        </button>

                        {{-- Fullscreen button --}}
                        <button x-on:click.stop="toggleFullscreen($el.closest('.rounded-xl'))"
                            class="flex-shrink-0 text-white hover:text-[#00A884] transition-colors" type="button"
                            title="Fullscreen">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                            </svg>
                        </button>

                        {{-- Download button --}}
                        <button x-on:click.stop="waMediaDownload({{ Js::from($mediaUrl) }}, 'video', $el)"
                            class="flex-shrink-0 text-white hover:text-[#00A884] transition-colors" type="button"
                            title="Download video" x-data="{ dlLoading: false }">
                            {{-- default icon --}}
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2"
                                    d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                            </svg>
                        </button>

                        {{-- Share button --}}
                        <button @click.stop="$wire.openBulkShareModal({{ $message->id }})"
                            class="flex-shrink-0 text-white hover:text-[#00A884] transition-colors" type="button"
                            title="Share to conversations">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <circle cx="18" cy="5" r="3" />
                                <circle cx="6" cy="12" r="3" />
                                <circle cx="18" cy="19" r="3" />
                                <line x1="8.59" y1="13.51" x2="15.42" y2="17.49" />
                                <line x1="15.41" y1="6.51" x2="8.59" y2="10.49" />
                            </svg>
                        </button>
                    </div>
                </div>

                {{-- Share button overlay (top-left, always visible on hover) --}}
                <button type="button" @click.stop="$wire.openBulkShareModal({{ $message->id }})"
                    class="absolute top-2 left-2 w-7 h-7 rounded-full flex items-center justify-center
                           transition-opacity duration-150 shadow-md z-10"
                    style="background:rgba(0,168,132,0.75); backdrop-filter:blur(2px);" aria-label="Share video"
                    title="Share to conversations">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="white"
                        stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="18" cy="5" r="3" />
                        <circle cx="6" cy="12" r="3" />
                        <circle cx="18" cy="19" r="3" />
                        <line x1="8.59" y1="13.51" x2="15.42" y2="17.49" />
                        <line x1="15.41" y1="6.51" x2="8.59" y2="10.49" />
                    </svg>
                </button>

                {{-- File size badge (bottom-right of poster, before play) --}}
                @if ($videoSizeStr)
                    <div x-show="!playing && !ended"
                        class="absolute bottom-2 right-2 text-white text-[10px] font-medium px-1.5 py-0.5 rounded pointer-events-none"
                        style="background:rgba(0,0,0,0.55);">
                        {{ $videoSizeStr }}
                    </div>
                @endif

            </div>
        @else
            @php
                $hasSource = !empty($message->media_id) || !empty($meta['gowa_media_path']) || !empty($message->whatsapp_id);
            @endphp
            <div x-data="{ downloading: false }"
                 x-init="if ({{ $hasSource ? 'true' : 'false' }}) { $nextTick(() => { window.downloadPendingMedia && window.downloadPendingMedia({{ $message->id }}, $refs.dlBtn); }); }"
                 class="pending-media-card flex items-center justify-between gap-3 px-3 py-2.5 rounded-xl transition-all"
                 style="background: {{ $bubbleBg }}; border: 1px solid {{ $isOutbound ? '#b5e7a0' : '#E4DFD3' }}; min-width: 220px; max-width: 280px;">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-10 h-10 rounded-full flex items-center justify-center flex-shrink-0"
                        style="background: rgba(0,168,132,0.12);">
                        <svg class="w-5 h-5 text-[#00A884]" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M17 10.5V7c0-.55-.45-1-1-1H4c-.55 0-1 .45-1 1v10c0 .55.45 1 1 1h12c.55 0 1-.45 1-1v-3.5l4 4v-11l-4 4z" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-gray-800 dark:text-gray-200 truncate">Video</p>
                        <p class="text-[11px] text-gray-500 truncate" x-text="downloading ? 'Downloading…' : 'Tap to download'">Tap to download</p>
                    </div>
                </div>
                <button type="button" x-ref="dlBtn"
                    @click.stop="downloading = true; window.downloadPendingMedia({{ $message->id }}, $el)"
                    class="flex-shrink-0 w-8 h-8 rounded-full flex items-center justify-center transition-all hover:scale-105 active:scale-95 shadow-sm"
                    style="background: #00A884; color: #ffffff;" title="Download Video">
                    <svg class="dl-icon w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                    </svg>
                    <svg class="dl-spinner w-4 h-4 animate-spin hidden" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                    </svg>
                </button>
            </div>
        @endif
    @break

    {{-- ── AUDIO / VOICE ───────────────────────────────────────── --}}
    @case('audio')
    @case('voice')
    @case('ptt')

        @php
            $isVoice = ($type === 'voice' || $type === 'ptt') || ($meta['voice'] ?? false);
            $barBg = $isOutbound ? '#075E54' : '#54656f';
            $bubbleBg2 = $isOutbound ? '#c2f2a4' : '#EFEAE2';
            $btnBg = $isOutbound ? '#075E54' : '#54656f';
            $barHeights = [
                3,
                5,
                8,
                6,
                10,
                7,
                12,
                9,
                14,
                11,
                16,
                13,
                16,
                14,
                12,
                10,
                15,
                11,
                9,
                13,
                8,
                6,
                10,
                5,
                3,
                3,
                5,
                8,
                6,
                10,
            ];
            $mp3DownloadUrl = $message->getAudioMp3Url() ?: $mediaUrl;
        @endphp
        @if ($mediaUrl)
            <div x-data="audioPlayer()" x-init="init($refs.audioEl)"
                class="flex items-center gap-2.5 rounded-full px-3 py-2.5 min-w-[240px] max-w-[300px]"
                style="background: {{ $bubbleBg2 }};">
                <audio x-ref="audioEl" preload="none" class="hidden">
                    <source src="{{ $mediaUrl }}">
                </audio>

                {{-- Play/Pause button --}}
                <button @click="toggle()"
                    class="w-10 h-10 rounded-full flex-shrink-0 flex items-center justify-center transition-colors flex-shrink-0"
                    style="background: {{ $btnBg }};" type="button">
                    <svg x-show="!playing" class="w-5 h-5 text-white ml-0.5" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd"
                            d="M10 18a8 8 0 100-16 8 8 0 000 16zM9.555 7.168A1 1 0 008 8v4a1 1 0 001.555.832l3-2a1 1 0 000-1.664l-3-2z"
                            clip-rule="evenodd" />
                    </svg>
                    <svg x-show="playing" class="w-5 h-5 text-white" fill="currentColor" viewBox="0 0 20 20"
                        style="display:none">
                        <path fill-rule="evenodd"
                            d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zM7 8a1 1 0 012 0v4a1 1 0 11-2 0V8zm5-1a1 1 0 00-1 1v4a1 1 0 102 0V8a1 1 0 00-1-1z"
                            clip-rule="evenodd" />
                    </svg>
                </button>

                {{-- Waveform + progress --}}
                <div class="flex-1 min-w-0">
                    {{-- Clickable progress bar --}}
                    <div class="relative h-7 flex items-center cursor-pointer" @click="seek($event)">
                        <div class="flex items-center gap-px w-full h-full">
                            @foreach ($barHeights as $barIdx => $barH)
                                <div class="rounded-full flex-1 transition-opacity"
                                    style="height: {{ $barH }}px; background: {{ $barBg }};"
                                    :style="{ opacity: ({{ $barIdx }} / 30) < (progress / 100) ? '1' : '0.3' }"></div>
                            @endforeach
                        </div>
                    </div>
                    <div class="flex justify-between mt-0.5" style="color: {{ $barBg }}; opacity:0.75;">
                        <span class="text-[10px]" x-text="currentTime">0:00</span>
                        @php $audioLabel = $isVoice ? 'Voice' : 'Audio'; @endphp
                        <span class="text-[10px]" x-text="duration ? duration : '{{ $audioLabel }}'"></span>
                    </div>
                </div>

                {{-- Audio download button (downloads as MP3) --}}
                <button type="button"
                    onclick="event.stopPropagation(); waMediaDownload({{ Js::from($mp3DownloadUrl) }}, 'audio', this)"
                    class="flex-shrink-0 w-7 h-7 rounded-full flex items-center justify-center
                           transition-all hover:scale-110 active:scale-95"
                    style="background: {{ $isOutbound ? 'rgba(7,94,84,0.15)' : 'rgba(0,0,0,0.08)' }};"
                    aria-label="Download audio as MP3" title="Download audio (MP3)">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="{{ $barBg }}"
                        stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3v13M7 11l5 5 5-5" />
                        <path d="M4 20h16" />
                    </svg>
                </button>
                {{-- Audio share button --}}
                <button @click.stop="$wire.openBulkShareModal({{ $message->id }})"
                    class="flex-shrink-0 w-7 h-7 rounded-full flex items-center justify-center
                           transition-all hover:scale-110 active:scale-95"
                    style="background: rgba(0,168,132,0.15);" aria-label="Share audio" title="Share to conversations">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="{{ $barBg }}"
                        stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="18" cy="5" r="3" />
                        <circle cx="6" cy="12" r="3" />
                        <circle cx="18" cy="19" r="3" />
                        <line x1="8.59" y1="13.51" x2="15.42" y2="17.49" />
                        <line x1="15.41" y1="6.51" x2="8.59" y2="10.49" />
                    </svg>
                </button>
            </div>
        @else
            @php
                $hasSource = !empty($message->media_id) || !empty($meta['gowa_media_path']) || !empty($message->whatsapp_id);
            @endphp
            <div x-data="{ downloading: false }"
                 x-init="if ({{ $hasSource ? 'true' : 'false' }}) { $nextTick(() => { window.downloadPendingMedia && window.downloadPendingMedia({{ $message->id }}, $refs.dlBtn); }); }"
                 class="pending-media-card flex items-center justify-between gap-3 px-3 py-2 rounded-full transition-all"
                 style="background: {{ $bubbleBg2 }}; min-width: 220px; max-width: 280px;">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-9 h-9 rounded-full flex items-center justify-center flex-shrink-0"
                         style="background: rgba(0,168,132,0.12);">
                        <svg class="w-4 h-4 text-[#00A884]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6a3 3 0 01-3 3z" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-gray-800 dark:text-gray-200 truncate">{{ $isVoice ? 'Voice message' : 'Audio' }}</p>
                        <p class="text-[10px] text-gray-500 truncate" x-text="downloading ? 'Downloading…' : 'Tap to download'">Tap to download</p>
                    </div>
                </div>
                <button type="button" x-ref="dlBtn"
                    @click.stop="downloading = true; window.downloadPendingMedia({{ $message->id }}, $el)"
                    class="flex-shrink-0 w-7 h-7 rounded-full flex items-center justify-center transition-all hover:scale-105 active:scale-95 shadow-sm"
                    style="background: #00A884; color: #ffffff;" title="Download Audio">
                    <svg class="dl-icon w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                    </svg>
                    <svg class="dl-spinner w-3.5 h-3.5 animate-spin hidden" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                    </svg>
                </button>
            </div>
        @endif
    @break

    {{-- ── DOCUMENT ─────────────────────────────────────────────── --}}
    @case('document')
        @php
            $filename = $meta['filename'] ?? ($message->body ?: 'Document');
            $mimeType = $meta['mime_type'] ?? '';
            $fileSize = $meta['file_size'] ?? null;
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

            // Fallback: derive extension from MIME if filename has none
            if (!$ext && $mimeType) {
                $ext = \App\Services\WhatsAppService::mimeToExtension($mimeType);
            }

            $sizeStr = null;
            if ($fileSize) {
                if ($fileSize >= 1048576) {
                    $sizeStr = number_format($fileSize / 1048576, 1) . ' MB';
                } elseif ($fileSize >= 1024) {
                    $sizeStr = number_format($fileSize / 1024, 0) . ' KB';
                } else {
                    $sizeStr = $fileSize . ' B';
                }
            }

            // Rich icon config per file type
            $iconConfig = match (true) {
                str_contains($mimeType, 'pdf') || $ext === 'pdf' => [
                    'bg' => '#E53935',
                    'label' => 'PDF',
                    'icon' => 'pdf',
                ],
                str_contains($mimeType, 'word') || in_array($ext, ['doc', 'docx']) => [
                    'bg' => '#1565C0',
                    'label' => 'DOC',
                    'icon' => 'doc',
                ],
                str_contains($mimeType, 'sheet') || in_array($ext, ['xls', 'xlsx']) => [
                    'bg' => '#2E7D32',
                    'label' => 'XLS',
                    'icon' => 'xls',
                ],
                str_contains($mimeType, 'pres') || in_array($ext, ['ppt', 'pptx']) => [
                    'bg' => '#E65100',
                    'label' => 'PPT',
                    'icon' => 'ppt',
                ],
                str_contains($mimeType, 'zip') || in_array($ext, ['zip', 'rar', '7z']) => [
                    'bg' => '#6A1B9A',
                    'label' => 'ZIP',
                    'icon' => 'zip',
                ],
                str_contains($mimeType, 'text') || $ext === 'txt' => [
                    'bg' => '#546E7A',
                    'label' => 'TXT',
                    'icon' => 'txt',
                ],
                default => ['bg' => '#455A64', 'label' => strtoupper($ext) ?: 'FILE', 'icon' => 'file'],
            };

            $cardBg = $isOutbound ? '#d9fdd3' : '#FAF6EE';
            $borderCol = $isOutbound ? '#b5e7a0' : '#E4DFD3';
            $metaColor = '#8696A0';
        @endphp

        {{-- Document card — WhatsApp Web style --}}
        <div class="rounded-xl overflow-hidden shadow-sm"
            style="min-width:240px; max-width:320px; background:{{ $cardBg }}; border:1px solid {{ $borderCol }};">

            {{-- Top section: icon + file info + download --}}
            <div class="flex items-center gap-3 px-3 py-2.5">

                {{-- File type icon badge (document-shaped) --}}
                <div class="flex-shrink-0 relative" style="width:40px; height:48px;">
                    <svg viewBox="0 0 40 48" fill="none" xmlns="http://www.w3.org/2000/svg"
                        style="width:40px; height:48px;">
                        <rect width="40" height="48" rx="6" fill="{{ $iconConfig['bg'] }}" />
                        {{-- Folded corner --}}
                        <path d="M28 0L40 12H28V0Z" fill="rgba(0,0,0,0.25)" />
                        <rect x="28" y="0" width="12" height="12" rx="0" fill="{{ $iconConfig['bg'] }}"
                            opacity="0.4" />
                        {{-- Line decorations on icon --}}
                        <rect x="8" y="20" width="24" height="2" rx="1" fill="rgba(255,255,255,0.5)" />
                        <rect x="8" y="26" width="18" height="2" rx="1" fill="rgba(255,255,255,0.4)" />
                        <rect x="8" y="32" width="20" height="2" rx="1" fill="rgba(255,255,255,0.3)" />
                    </svg>
                    <span class="absolute bottom-1 left-0 right-0 text-center text-white font-black leading-none"
                        style="font-size:8px; letter-spacing:0.03em;">{{ $iconConfig['label'] }}</span>
                </div>

                {{-- File name + metadata --}}
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-semibold text-gray-800 leading-snug"
                        style="overflow:hidden; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; word-break:break-word;">
                        {{ $filename }}</p>
                    <p class="text-[11px] mt-0.5 font-medium uppercase tracking-wide" style="color:{{ $metaColor }};">
                        {{ strtoupper($ext) ?: 'File' }}{{ $sizeStr ? ' · ' . $sizeStr : '' }}
                        @if (!empty($meta['pending_manual_download']))
                            <span style="color:#00A884; text-transform:none; letter-spacing:normal;"> · Tap to download</span>
                        @endif
                    </p>
                </div>

                {{-- Download / open button --}}
                {{-- Download / open button --}}
                @if ($mediaUrl)
                    <div class="flex items-center gap-1.5">
                        <a href="{{ $mediaUrl }}" download="{{ $filename }}" target="_blank"
                            class="flex-shrink-0 flex items-center justify-center rounded-full transition-all hover:scale-110 active:scale-95"
                            style="width:34px; height:34px; background:{{ $isOutbound ? 'rgba(7,94,84,0.12)' : 'rgba(0,0,0,0.06)' }};"
                            title="Download {{ $filename }}">
                            <svg class="w-[17px] h-[17px] text-gray-600" fill="none" stroke="currentColor"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2"
                                    d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                            </svg>
                        </a>
                        {{-- Share button --}}
                        <button type="button" wire:click="openBulkShareModal({{ $message->id }})"
                            onclick="event.stopPropagation()"
                            class="flex-shrink-0 flex items-center justify-center rounded-full
                   transition-all hover:scale-110 active:scale-95"
                            style="width:34px; height:34px; background: rgba(0,168,132,0.12);" title="Share to conversations">
                            <svg class="w-[15px] h-[15px]" fill="none" stroke="currentColor" stroke-width="2.2"
                                stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" style="color: #00A884;">
                                <circle cx="18" cy="5" r="3" />
                                <circle cx="6" cy="12" r="3" />
                                <circle cx="18" cy="19" r="3" />
                                <line x1="8.59" y1="13.51" x2="15.42" y2="17.49" />
                                <line x1="15.41" y1="6.51" x2="8.59" y2="10.49" />
                            </svg>
                        </button>
                    </div>
                @elseif (!empty($meta['pending_manual_download']))
                    {{-- Large file — deferred at receive time, user must tap to fetch --}}
                    <button type="button" onclick="event.stopPropagation(); downloadPendingMedia({{ $message->id }}, this)"
                        class="flex-shrink-0 flex items-center justify-center rounded-full transition-all hover:scale-110 active:scale-95"
                        style="width:34px; height:34px; background:{{ $isOutbound ? 'rgba(7,94,84,0.12)' : 'rgba(0,0,0,0.06)' }};"
                        title="Download {{ $filename }} ({{ $sizeStr }})">
                        <svg class="dl-icon w-[17px] h-[17px] text-gray-600" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2"
                                d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                        </svg>
                        <svg class="dl-spinner w-4 h-4 text-gray-400 animate-spin hidden" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                stroke-width="4" />
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                        </svg>
                    </button>
                @else
                    {{-- Download / retry button for pending documents --}}
                    <button type="button" onclick="event.stopPropagation(); downloadPendingMedia({{ $message->id }}, this)"
                        class="flex-shrink-0 flex items-center justify-center rounded-full transition-all hover:scale-110 active:scale-95"
                        style="width:34px; height:34px; background:{{ $isOutbound ? 'rgba(7,94,84,0.12)' : 'rgba(0,0,0,0.06)' }};"
                        title="Download {{ $filename }}">
                        <svg class="dl-icon w-[17px] h-[17px] text-gray-600" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2"
                                d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                        </svg>
                        <svg class="dl-spinner w-4 h-4 text-gray-400 animate-spin hidden" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                        </svg>
                    </button>
                @endif
            </div>

            {{-- Divider + caption (if body exists) --}}
            @php
                $displayBody = $message->body ?? '';
                if ($displayBody !== '') {
                    if ($mediaUrl && basename(parse_url($mediaUrl, PHP_URL_PATH)) === $displayBody) {
                        $displayBody = '';
                    } elseif (!empty($meta['gowa_media_path']) && basename($meta['gowa_media_path']) === $displayBody) {
                        $displayBody = '';
                    } elseif (
                        preg_match(
                            '/^[0-9]+-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.[a-zA-Z0-9]+$/i',
                            $displayBody,
                        )
                    ) {
                        $displayBody = '';
                    }
                }
            @endphp
            @php
                $filenameNoExt = strtolower(trim(pathinfo($filename, PATHINFO_FILENAME)));
                $bodyNoExt = strtolower(trim(pathinfo($displayBody, PATHINFO_FILENAME)));
                $isDuplicateOfFilename =
                    $displayBody !== '' &&
                    ($bodyNoExt === $filenameNoExt ||
                        str_contains($filenameNoExt, $bodyNoExt) ||
                        str_contains($bodyNoExt, $filenameNoExt));
            @endphp
            @if (!empty($displayBody) && !$isDuplicateOfFilename)
                <div style="border-top:1px solid {{ $borderCol }}; padding:6px 12px;">
                    <p class="text-xs text-gray-600 leading-snug break-words [overflow-wrap:anywhere] [word-break:break-word]">{!! \App\Helpers\WhatsAppFormatter::toHtml($displayBody) !!}</p>
                </div>
            @endif

        </div>
    @break

    {{-- ── LOCATION ──────────────────────────────────────────────── --}}
    @case('location')
        @php
            $lat = $meta['latitude'] ?? null;
            $lng = $meta['longitude'] ?? null;
            $name = $meta['name'] ?? null;
            $addr = $meta['address'] ?? null;
            $mapsUrl = $lat && $lng ? "https://www.google.com/maps?q={$lat},{$lng}" : null;
        @endphp
        <a href="{{ $mapsUrl ?? '#' }}" target="{{ $mapsUrl ? '_blank' : '_self' }}"
            class="block rounded-xl overflow-hidden border hover:opacity-90 transition-opacity"
            style="min-width:220px; max-width:280px; border-color: {{ $isOutbound ? '#b5e7a0' : '#e5e7eb' }};">
            {{-- Map thumbnail --}}
            @if ($lat && $lng)
                <div class="relative" style="height:120px;">
                    <div
                        style="height:120px; background:linear-gradient(135deg,#c8e6c9,#a5d6a7); display:flex; flex-direction:column; align-items:center; justify-content:center; gap:6px;">
                        <svg style="width:32px;height:32px;color:#e53e3e;filter:drop-shadow(0 2px 3px rgba(0,0,0,0.3));"
                            fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd"
                                d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z"
                                clip-rule="evenodd" />
                        </svg>
                        <span style="font-size:11px;color:#2d6a4f;font-weight:600;">{{ number_format($lat, 5) }},
                            {{ number_format($lng, 5) }}</span>
                    </div>
                </div>
            @else
                <div
                    style="height:80px; background:linear-gradient(135deg,#c8e6c9,#a5d6a7); display:flex; align-items:center; justify-content:center; font-size:2.5rem;">
                    🗺️</div>
            @endif

            <div class="px-3 py-2" style="background: {{ $isOutbound ? '#d9fdd3' : '#FAF6EE' }};">
                <div class="flex items-start gap-1.5">
                    <span class="text-base flex-shrink-0 mt-0.5">📍</span>
                    <div class="min-w-0">
                        @if ($name)
                            <p class="text-sm font-semibold text-gray-800 truncate">{{ $name }}</p>
                        @endif
                        @if ($addr)
                            <p class="text-xs text-gray-500 truncate">{{ $addr }}</p>
                        @elseif($lat && $lng)
                            <p class="text-xs text-gray-400">{{ number_format($lat, 5) }}, {{ number_format($lng, 5) }}</p>
                        @endif
                        @if ($mapsUrl)
                            <p class="text-[10px] text-blue-500 mt-0.5 font-medium">Tap to open in Maps ↗</p>
                        @endif
                    </div>
                </div>
            </div>
        </a>
    @break

    {{-- ── CONTACTS ──────────────────────────────────────────────── --}}
    @case('contact')
    @case('contacts')
        @php
            $cards = [];
            if (isset($meta['cards']) && is_array($meta['cards'])) {
                $cards = $meta['cards'];
            } elseif (is_array($meta)) {
                foreach ($meta as $k => $v) {
                    if (is_int($k) && is_array($v)) {
                        $cards[] = $v;
                    }
                }
                if (empty($cards) && (!empty($meta['name']) || !empty($meta['displayName']) || !empty($meta['phones']) || !empty($meta['phone_number']) || !empty($meta['vcard']))) {
                    $cards[] = $meta;
                }
            }
            if (empty($cards) && !empty($message->body)) {
                $cards[] = ['name' => $message->body, 'phones' => []];
            }
        @endphp
        <div class="space-y-2" style="min-width:240px; max-width:300px;">
            @foreach ($cards as $card)
                @php
                    if (!is_array($card)) continue;
                    $cardName = $card['name'] ?? $card['displayName'] ?? $card['formatted_name'] ?? ($message->body ?: 'Contact');
                    $cardPhones = $card['phones'] ?? [];
                    $firstPhone = null;
                    if (!empty($cardPhones) && is_array($cardPhones)) {
                        $p = reset($cardPhones);
                        $firstPhone = is_array($p) ? ($p['phone'] ?? $p['value'] ?? null) : (is_string($p) ? $p : null);
                    }
                    if (!$firstPhone && !empty($card['phone_number'])) {
                        $firstPhone = $card['phone_number'];
                    }
                    if (!$firstPhone && !empty($card['phone'])) {
                        $firstPhone = $card['phone'];
                    }
                    $cleanPhone = $firstPhone ? preg_replace('/[^\d]/', '', (string)$firstPhone) : null;
                    $cardEmails = $card['emails'] ?? [];
                    $firstEmail = null;
                    if (!empty($cardEmails) && is_array($cardEmails)) {
                        $e = reset($cardEmails);
                        $firstEmail = is_array($e) ? ($e['email'] ?? $e['value'] ?? null) : (is_string($e) ? $e : null);
                    }
                    $cardOrg = $card['org'] ?? null;
                    $initials = strtoupper(mb_substr(trim($cardName ?: 'C'), 0, 1));
                @endphp
                <div class="rounded-2xl border overflow-hidden transition-shadow"
                    style="background: {{ $isOutbound ? 'rgba(255,255,255,0.7)' : '#ffffff' }}; border-color: {{ $isOutbound ? 'rgba(0,0,0,0.08)' : 'rgba(0,0,0,0.08)' }};">
                    {{-- Contact Profile Header --}}
                    <div class="flex items-center gap-3 p-3">
                        <div class="w-11 h-11 rounded-full flex items-center justify-center text-white font-bold text-base flex-shrink-0 shadow-2xs"
                            style="background: linear-gradient(135deg, #10b981, #059669);">
                            @if (!empty($initials) && preg_match('/^[A-Z0-9]$/i', $initials))
                                {{ $initials }}
                            @else
                                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                            @endif
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-semibold text-gray-900 truncate leading-tight">{{ $cardName }}</p>
                            @if ($firstPhone)
                                <p class="text-xs text-gray-600 font-mono mt-0.5 truncate">{{ \App\Models\Contact::formatPhone($firstPhone) }}</p>
                            @endif
                            @if ($cardOrg)
                                <p class="text-[11px] text-gray-500 truncate mt-0.5">{{ $cardOrg }}</p>
                            @elseif ($firstEmail)
                                <p class="text-[11px] text-gray-500 truncate mt-0.5">{{ $firstEmail }}</p>
                            @endif
                        </div>
                    </div>

                    {{-- WhatsApp-Style Action Footer --}}
                    @if ($cleanPhone)
                        <div class="border-t border-black/5 bg-black/[0.02] px-3 py-2 flex items-center justify-between gap-1 text-xs"
                            x-data="{ copied: false }">
                            <a href="https://wa.me/{{ $cleanPhone }}" target="_blank" rel="noopener noreferrer"
                                onclick="event.stopPropagation();"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg font-medium text-emerald-700 hover:text-emerald-800 hover:bg-emerald-50 transition-colors"
                                title="Chat on WhatsApp">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.582 2.128 2.182-.573c.978.58 1.911.928 3.145.929 3.178 0 5.767-2.587 5.768-5.766.001-3.187-2.575-5.77-5.764-5.771zm3.392 8.244c-.144.405-.837.774-1.17.824-.312.045-.698.074-2.146-.525-1.745-.722-2.87-2.49-2.958-2.605-.088-.116-.715-.951-.715-1.815 0-.864.453-1.288.614-1.464.161-.176.353-.221.471-.221.118 0 .236.002.339.006.109.005.253-.041.396.302.147.353.501 1.222.545 1.312.044.09.074.195.015.313-.06.117-.09.19-.177.293-.089.103-.186.23-.266.309-.09.088-.184.184-.079.364.106.18.47.775 1.011 1.258.697.621 1.285.814 1.468.904.184.09.292.076.4-.049.108-.124.464-.541.588-.727.124-.185.247-.155.413-.093.167.062 1.059.499 1.241.59.182.091.303.136.348.212.045.076.045.438-.099.843z"/>
                                </svg>
                                <span>Message</span>
                            </a>

                            <div class="flex items-center gap-1">
                                <button type="button"
                                    @click="navigator.clipboard.writeText('{{ $firstPhone }}'); copied = true; setTimeout(() => copied = false, 2000)"
                                    class="inline-flex items-center gap-1 px-2 py-1.5 rounded-lg text-gray-600 hover:text-gray-900 hover:bg-black/5 transition-colors"
                                    :title="copied ? 'Copied!' : 'Copy phone number'">
                                    <template x-if="!copied">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                        </svg>
                                    </template>
                                    <template x-if="copied">
                                        <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                        </svg>
                                    </template>
                                    <span class="text-[11px]" x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                                </button>

                                <a href="tel:{{ $firstPhone }}"
                                    onclick="event.stopPropagation();"
                                    class="inline-flex items-center justify-center w-7 h-7 rounded-lg text-gray-600 hover:text-emerald-700 hover:bg-emerald-50 transition-colors"
                                    title="Call {{ $firstPhone }}">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                                    </svg>
                                </a>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @break

    {{-- ── POLL ──────────────────────────────────────────────────── --}}
    @case('poll')
        @php
            $pollQuestion = $meta['question'] ?? ($message->body ?? 'Poll');
            $rawPollOptions = $meta['options'] ?? [];
            $voters = $meta['voters'] ?? [];

            // Normalize options
            $pollOptions = [];
            foreach ($rawPollOptions as $po) {
                if (is_string($po)) {
                    $pollOptions[] = ['name' => $po, 'votes' => 0];
                } else {
                    $pollOptions[] = [
                        'name'  => $po['name'] ?? $po['optionName'] ?? '',
                        'votes' => (int) ($po['votes'] ?? 0),
                    ];
                }
            }

            $totalVotes = $meta['total_votes'] ?? array_sum(array_map(fn($o) => $o['votes'] ?? 0, $pollOptions));

            // Check if current user or business voted
            $myUserId = 'user_' . (auth()->id() ?: 1);
            $mySelected = $voters[$myUserId]['selected'] ?? ($voters['business_self']['selected'] ?? []);
        @endphp
        <div class="rounded-2xl overflow-hidden shadow-2xs border transition-all"
            style="min-width:270px; max-width:340px; background: {{ $isOutbound ? '#e7fce3' : '#FAF6EE' }}; border-color: {{ $isOutbound ? '#b5e7a0' : '#E4DFD3' }};">
            
            {{-- Poll Header --}}
            <div class="px-3.5 pt-3 pb-2 flex items-start gap-2.5">
                <span class="text-xl flex-shrink-0 select-none">📊</span>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-semibold text-gray-900 leading-snug break-words">{{ $pollQuestion }}</p>
                    <p class="text-[10px] text-gray-400 mt-0.5">
                        {{ !empty($meta['allow_multiple']) ? 'Select one or more' : 'Select one option' }}
                    </p>
                </div>
            </div>

            {{-- Poll Options List --}}
            <div class="px-3 pb-2.5 space-y-1.5">
                @foreach ($pollOptions as $opt)
                    @php
                        $optName = $opt['name'] ?? '';
                        $optVotes = $opt['votes'] ?? 0;
                        $pct = $totalVotes > 0 ? round(($optVotes / $totalVotes) * 100) : 0;
                        $hasMyVote = in_array($optName, $mySelected);
                    @endphp
                    <div wire:click.stop="votePoll({{ $message->id }}, '{{ addslashes($optName) }}')"
                        wire:loading.class="opacity-70 pointer-events-none"
                        wire:target="votePoll({{ $message->id }}, '{{ addslashes($optName) }}')"
                        class="relative rounded-xl overflow-hidden border cursor-pointer select-none transition-all active:scale-[0.99] group {{ $hasMyVote ? 'border-[#00A884] ring-1 ring-[#00A884] bg-emerald-50/20' : 'border-gray-200 hover:border-gray-300 bg-white/70 hover:bg-white' }}"
                        title="Click to vote for: {{ $optName }}">
                        
                        {{-- Percentage progress fill bar --}}
                        <div class="absolute inset-y-0 left-0 transition-all duration-300 ease-out"
                            style="width:{{ $pct }}%; background: {{ $hasMyVote ? 'rgba(0,168,132,0.20)' : ($isOutbound ? 'rgba(7,94,84,0.12)' : 'rgba(0,168,132,0.10)') }};">
                        </div>

                        <div class="relative flex items-center justify-between px-3 py-2 gap-2">
                            <div class="flex items-center gap-2.5 min-w-0">
                                {{-- Checkbox / Radio Circle --}}
                                <div class="w-4 h-4 rounded-full border flex items-center justify-center flex-shrink-0 transition-colors {{ $hasMyVote ? 'border-[#00A884] bg-[#00A884] text-white shadow-2xs' : 'border-gray-300 group-hover:border-[#00A884] bg-white' }}">
                                    @if($hasMyVote)
                                        <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3.5">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                        </svg>
                                    @endif
                                </div>
                                <span class="text-xs {{ $hasMyVote ? 'font-bold text-gray-900' : 'text-gray-800' }} leading-tight break-words">
                                    {{ $optName }}
                                </span>
                            </div>

                            <div class="flex items-center gap-1.5 flex-shrink-0 ml-1">
                                @if($optVotes > 0)
                                    <span class="text-[11px] text-gray-500 font-medium tabular-nums">{{ $optVotes }}</span>
                                @endif
                                <span class="text-[11px] font-bold {{ $hasMyVote ? 'text-[#00A884]' : 'text-gray-400' }} tabular-nums">{{ $pct }}%</span>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Footer info --}}
            <div class="px-3.5 pb-2 pt-1.5 flex items-center justify-between text-[11px] text-gray-400 border-t {{ $isOutbound ? 'border-emerald-100' : 'border-gray-100' }}">
                <span class="font-medium text-gray-500">{{ $totalVotes }} {{ $totalVotes === 1 ? 'vote' : 'votes' }}</span>
                @if(!empty($voters))
                <span class="text-[10px] text-gray-400 truncate max-w-[170px]" title="Voters: {{ implode(', ', array_map(fn($v) => $v['name'] ?? 'User', $voters)) }}">
                    {{ count($voters) }} participant{{ count($voters) === 1 ? '' : 's' }}
                </span>
                @endif
            </div>
        </div>
    @break

    {{-- ── TEMPLATE & INTERACTIVE (WhatsApp Template card header) ──────────────── --}}
    @case('template')
    @case('interactive')
        @php
            $header = $meta['header'] ?? null;
            $headerType = is_array($header) ? ($header['type'] ?? '') : '';
            $headerImg = $mediaUrl ?: (is_array($header) && $headerType === 'image' ? ($header['example_url'] ?? $header['url'] ?? null) : null);
            $headerText = is_string($header) ? $header : ($headerType === 'text' ? ($header['text'] ?? null) : null);
        @endphp

        @if ($headerImg)
            <div class="-mx-4 -mt-2.5 mb-2.5 overflow-hidden rounded-t-2xl bg-black/[0.04]">
                <button type="button"
                    @click="$dispatch('open-image-lightbox', { id: {{ $message->id }}, url: {{ Js::from($headerImg) }}, caption: {{ Js::from($message->body ?? '') }}, time: {{ Js::from($message->created_at?->format('d M Y \a\t g:i A') ?? '') }} })"
                    class="block w-full focus:outline-none cursor-pointer">
                    <img src="{{ $headerImg }}" alt="Template header" loading="lazy"
                        class="w-full max-h-[240px] object-cover hover:opacity-95 transition-opacity"
                        onerror="this.parentElement.parentElement.remove();">
                </button>
            </div>
        @elseif (is_array($header) && $headerType === 'video' && !empty($header['example_url'] ?? $header['url']))
            @php $vUrl = $header['example_url'] ?? $header['url']; @endphp
            <div class="-mx-4 -mt-2.5 mb-2.5 overflow-hidden rounded-t-2xl bg-black">
                <video src="{{ $vUrl }}" controls class="w-full max-h-[240px] object-cover"></video>
            </div>
        @elseif (is_array($header) && $headerType === 'document' && !empty($header['example_url'] ?? $header['url']))
            @php $dUrl = $header['example_url'] ?? $header['url']; @endphp
            <a href="{{ $dUrl }}" target="_blank" class="flex items-center gap-2 p-2.5 mb-2 rounded-xl bg-black/[0.04] hover:bg-black/[0.08] transition-colors no-underline">
                <svg class="w-6 h-6 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                <span class="text-xs font-semibold text-gray-800 truncate">Document Attachment</span>
            </a>
        @endif

        @if ($headerText)
            <div class="text-[14.5px] font-bold text-[#111827] dark:text-[#e9edef] leading-snug tracking-tight mb-0.5 select-text">
                {{ $headerText }}
            </div>
        @endif
    @break

    {{-- ── BUTTONS (interactive reply buttons) ───────────────────── --}}
    @case('buttons')
        @php
            $btnList = $meta['buttons'] ?? [];
            $btnBody = $meta['body'] ?? $message->body ?? '';
            $firstBodyUrl = \App\Helpers\UrlPreviewHelper::extractFirstUrl($btnBody);
        @endphp
        <div class="w-full">
            @if (!empty($meta['header']))
                <p class="text-xs font-bold text-gray-700 mb-1 leading-snug">{{ $meta['header'] }}</p>
            @endif
            @if (!empty(trim((string)$btnBody)))
                <div class="text-[14.5px] font-[450] text-[#111827] break-words [overflow-wrap:anywhere] [word-break:break-word] text-left leading-[1.45] tracking-[0.005em]">
                    {!! \App\Helpers\WhatsAppFormatter::toHtml($btnBody) !!}
                </div>
            @endif
            @if (!empty($meta['footer']))
                <p class="text-[11px] text-gray-500 mt-1 leading-tight">{{ $meta['footer'] }}</p>
            @endif
            @if (!empty($btnList))
            <div class="-mx-4 -mb-2.5 mt-2.5 divide-y divide-[#000000]/10 border-t border-[#000000]/10">
                @foreach ($btnList as $btn)
                    @php
                        $btnText = is_string($btn) ? $btn : ($btn['text'] ?? $btn['displayText'] ?? $btn['title'] ?? ($btn['buttonText'] ?? 'Action'));
                        $btnId = is_array($btn) ? ($btn['id'] ?? $btn['buttonId'] ?? '') : '';

                        // Resolve URL if available
                        $btnUrl = is_array($btn) ? ($btn['url'] ?? $btn['link'] ?? null) : null;
                        if (!$btnUrl && filter_var($btnId, FILTER_VALIDATE_URL)) {
                            $btnUrl = $btnId;
                        }
                        if (!$btnUrl && $firstBodyUrl) {
                            $btnUrl = $firstBodyUrl;
                        }

                        // Detect phone number button
                        $btnPhone = is_array($btn) ? ($btn['phone'] ?? $btn['phoneNumber'] ?? null) : null;
                        $isCallBtn = !empty($btnPhone) || preg_match('/^(call|contact)\b/i', $btnText);
                    @endphp

                    @if ($btnUrl)
                        <a href="{{ $btnUrl }}" target="_blank" rel="noopener noreferrer"
                           onclick="event.stopPropagation();"
                           class="w-full py-2.5 px-3 flex items-center justify-center gap-1.5 text-[13.5px] font-semibold text-[#00A884] hover:text-[#008f6f] hover:bg-black/[0.04] active:bg-black/[0.07] transition-colors cursor-pointer no-underline select-none">
                            <svg class="w-3.5 h-3.5 text-[#00A884] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                            </svg>
                            <span>{{ $btnText }}</span>
                        </a>
                    @elseif ($isCallBtn)
                        <a href="tel:{{ preg_replace('/[^\d+]/', '', $btnPhone ?: $btnText) }}"
                           onclick="event.stopPropagation();"
                           class="w-full py-2.5 px-3 flex items-center justify-center gap-1.5 text-[13.5px] font-semibold text-[#00A884] hover:text-[#008f6f] hover:bg-black/[0.04] active:bg-black/[0.07] transition-colors cursor-pointer no-underline select-none">
                            <svg class="w-3.5 h-3.5 text-[#00A884] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                            </svg>
                            <span>{{ $btnText }}</span>
                        </a>
                    @else
                        <button type="button"
                                @click.stop="$dispatch('fill-chat-input', { text: {{ Js::from($btnText) }} })"
                                class="w-full py-2.5 px-3 flex items-center justify-center gap-1.5 text-[13.5px] font-semibold text-[#00A884] hover:text-[#008f6f] hover:bg-black/[0.04] active:bg-black/[0.07] transition-colors cursor-pointer select-none">
                            <svg class="w-3.5 h-3.5 text-[#00A884] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                            </svg>
                            <span>{{ $btnText }}</span>
                        </button>
                    @endif
                @endforeach
            </div>
            @endif
        </div>
    @break

    {{-- ── LIST (sectioned menu) ─────────────────────────────────── --}}
    @case('list')
        @php
            $listBody = $meta['body'] ?? $message->body ?? '';
        @endphp
        <div class="w-full">
            @if (!empty(trim((string)$listBody)))
                <div class="text-[14.5px] font-[450] text-[#111827] break-words [overflow-wrap:anywhere] [word-break:break-word] text-left leading-[1.45] tracking-[0.005em]">
                    {!! \App\Helpers\WhatsAppFormatter::toHtml($listBody) !!}
                </div>
            @endif
            @if (!empty($meta['sections']))
            <div class="mt-2 space-y-1.5">
                @foreach ($meta['sections'] ?? [] as $section)
                    @if (!empty($section['title']))
                        <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider pt-1">{{ $section['title'] }}</p>
                    @endif
                    @foreach ($section['rows'] ?? [] as $row)
                        <div class="p-2 rounded-lg bg-black/[0.03] border border-black/5 hover:bg-black/[0.05] transition-colors">
                            <p class="text-sm font-semibold text-gray-800">{{ $row['title'] ?? '' }}</p>
                            @if (!empty($row['description']))
                                <p class="text-xs text-gray-500 mt-0.5">{{ $row['description'] }}</p>
                            @endif
                        </div>
                    @endforeach
                @endforeach
            </div>
            @endif
            <div class="-mx-4 -mb-2.5 mt-2.5 border-t border-[#000000]/10 py-2.5 px-3 flex items-center justify-center gap-1.5 text-[13.5px] font-semibold text-[#00A884]">
                <svg class="w-3.5 h-3.5 text-[#00A884] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h7" />
                </svg>
                <span>{{ $meta['button_text'] ?? 'View options' }}</span>
            </div>
        </div>
    @break

    {{-- ── CAROUSEL / SLIDER (swipeable cards) ───────────────────── --}}
    @case('carousel')
        @php $cards = $meta['cards'] ?? []; @endphp
        <div class="flex gap-2 overflow-x-auto pb-1" style="max-width:320px; scroll-snap-type:x mandatory;">
            @foreach ($cards as $card)
                <div class="flex-shrink-0 rounded-xl overflow-hidden"
                    style="width:200px; scroll-snap-align:start; background: {{ $isOutbound ? '#d9fdd3' : '#FAF6EE' }}; border:1px solid {{ $isOutbound ? '#b5e7a0' : '#E4DFD3' }};">
                    @if (!empty($card['image']))
                        <img src="{{ $card['image'] }}" alt="{{ $card['title'] ?? '' }}" loading="lazy"
                            class="w-full object-cover" style="height:110px;">
                    @endif
                    <div class="px-2.5 py-2">
                        @if (!empty($card['title']))
                            <p class="text-sm font-semibold text-gray-800 leading-snug">{{ $card['title'] }}</p>
                        @endif
                        @if (!empty($card['body']))
                            <p class="text-xs text-gray-500 mt-0.5 leading-snug">{{ $card['body'] }}</p>
                        @endif
                    </div>
                    @foreach ($card['buttons'] ?? [] as $cbtn)
                        <div class="px-2.5 py-1.5 text-center text-xs font-medium"
                            style="color:#00A884; border-top:1px solid {{ $isOutbound ? '#b5e7a0' : '#E4DFD3' }};">
                            {{ $cbtn['text'] ?? '' }}
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    @break

    {{-- ── TEXT / DEFAULT ───────────────────────────────────────── --}}

    @default
        {{-- text messages: body rendered by the parent blade --}}
    @break

@endswitch
@endif
