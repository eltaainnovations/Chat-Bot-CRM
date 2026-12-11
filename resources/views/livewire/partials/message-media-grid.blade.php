{{-- resources/views/livewire/partials/message-media-grid.blade.php --}}
@php
    $total = count($messages);
    $visible = array_slice($messages, 0, 4);
    $extraCount = $total - 4;
    $lastMsg = end($messages) ?: $messages[0];
@endphp

<div class="relative inline-block group/album"
     x-data="{
        total: {{ $total }},
        mediaList: {{ Js::from(collect($messages)->map(function($m) {
            return [
                'id' => $m->id,
                'url' => $m->getPublicMediaUrl(),
                'time' => $m->created_at->format('d M Y \a\t g:i A'),
                'caption' => $m->body ?? '',
            ];
        })->values()) }},
        openAt(idx) {
            const item = this.mediaList[idx];
            if (item) {
                window.dispatchEvent(new CustomEvent('open-image-lightbox', {
                    detail: { id: item.id, url: item.url, caption: item.caption, time: item.time }
                }));
            }
        },
        downloadAll() {
            const urls = this.mediaList.map(m => m.url).filter(Boolean);
            if (typeof window.downloadAllMedia === 'function') {
                window.downloadAllMedia(urls);
            }
        }
     }">

    {{-- Grid Layouts --}}
    @if ($total === 1)
        {{-- Single image fallback --}}
        <div class="rounded-[10px] overflow-hidden" style="width: 290px; min-height: 160px;">
            @php $url = $visible[0]->getPublicMediaUrl(); @endphp
            <div class="relative w-full block cursor-pointer" @click="openAt(0)">
                <img src="{{ $url }}" loading="lazy" decoding="async"
                     class="w-full h-auto object-cover object-center block rounded-[10px]"
                     alt="Photo">
                <div class="absolute bottom-1.5 right-2 flex items-center gap-1 px-1.5 py-0.5 rounded-full bg-black/40 backdrop-blur-[2px] text-white text-[11px] font-medium leading-none z-10 pointer-events-none select-none shadow-sm">
                    <span>{{ $visible[0]->created_at->format('g:i A') }}</span>
                    @if ($isOutbound)
                        <span data-msg-tick="{{ $visible[0]->id }}">
                            @if ($visible[0]->status === 'read')
                                <span class="text-[#53bdeb] font-bold">✓✓</span>
                            @elseif ($visible[0]->status === 'delivered')
                                <span class="text-white/80 font-bold">✓✓</span>
                            @else
                                <span class="text-white/80 font-bold">✓</span>
                            @endif
                        </span>
                    @endif
                </div>
            </div>
        </div>

    @elseif ($total === 3)
        {{-- 3 images: WhatsApp collage (2 on top, 1 full-width on bottom) --}}
        <div class="grid grid-cols-2 gap-[2px] rounded-[10px] overflow-hidden" style="width: 290px;">
            @foreach ($visible as $idx => $msg)
                @php
                    $url = $msg->getPublicMediaUrl();
                    $isWideTile = ($idx === 2);
                    $isLastTile = ($idx === 2);
                @endphp
                <button type="button" @click="openAt({{ $idx }})"
                    class="relative overflow-hidden focus:outline-none p-0 m-0 border-0 cursor-pointer group/tile {{ $isWideTile ? 'col-span-2 aspect-[2/1]' : 'col-span-1 aspect-square' }}"
                    style="background:#1f2428;">
                    <img src="{{ $url }}" loading="lazy" decoding="async"
                         class="w-full h-full object-cover group-hover/tile:scale-[1.02] transition-transform duration-150"
                         alt="Photo {{ $idx + 1 }}">
                    @if ($isLastTile)
                    <div class="absolute bottom-1.5 right-2 flex items-center gap-1 px-1.5 py-0.5 rounded-full bg-black/40 backdrop-blur-[2px] text-white text-[11px] font-medium leading-none z-10 pointer-events-none select-none shadow-sm">
                        <span>{{ $lastMsg->created_at->format('g:i A') }}</span>
                        @if ($isOutbound)
                            <span data-msg-tick="{{ $lastMsg->id }}">
                                @if ($lastMsg->status === 'read')
                                    <span class="text-[#53bdeb] font-bold">✓✓</span>
                                @elseif ($lastMsg->status === 'delivered')
                                    <span class="text-white/80 font-bold">✓✓</span>
                                @else
                                    <span class="text-white/80 font-bold">✓</span>
                                @endif
                            </span>
                        @endif
                    </div>
                    @endif
                </button>
            @endforeach
        </div>

    @else
        {{-- 2 or 4+ images: 2-column balanced grid (2x2 grid for 4 images, with +N if > 4) --}}
        <div class="grid grid-cols-2 gap-[2px] rounded-[10px] overflow-hidden" style="width: 290px;">
            @foreach ($visible as $idx => $msg)
                @php
                    $url = $msg->getPublicMediaUrl();
                    $isOverlayTile = ($idx === 3 && $total > 4);
                    $isLastTile = ($idx === count($visible) - 1);
                @endphp
                <button type="button" @click="openAt({{ $idx }})"
                    class="relative aspect-square overflow-hidden focus:outline-none col-span-1 p-0 m-0 border-0 cursor-pointer group/tile"
                    style="background:#1f2428;">
                    <img src="{{ $url }}" loading="lazy" decoding="async"
                         class="w-full h-full object-cover group-hover/tile:scale-[1.02] transition-transform duration-150"
                         style="{{ $isOverlayTile ? 'filter: brightness(0.42);' : '' }}"
                         alt="Photo {{ $idx + 1 }}">
                    
                    @if ($isOverlayTile)
                        <div class="absolute inset-0 flex items-center justify-center bg-black/40 backdrop-blur-[1px]">
                            <span class="text-white font-bold text-3xl tracking-tight select-none drop-shadow-md">
                                +{{ $extraCount }}
                            </span>
                        </div>
                    @endif

                    @if ($isLastTile)
                    <div class="absolute bottom-1.5 right-2 flex items-center gap-1 px-1.5 py-0.5 rounded-full bg-black/40 backdrop-blur-[2px] text-white text-[11px] font-medium leading-none z-10 pointer-events-none select-none shadow-sm">
                        <span>{{ $lastMsg->created_at->format('g:i A') }}</span>
                        @if ($isOutbound)
                            <span data-msg-tick="{{ $lastMsg->id }}">
                                @if ($lastMsg->status === 'read')
                                    <span class="text-[#53bdeb] font-bold">✓✓</span>
                                @elseif ($lastMsg->status === 'delivered')
                                    <span class="text-white/80 font-bold">✓✓</span>
                                @else
                                    <span class="text-white/80 font-bold">✓</span>
                                @endif
                            </span>
                        @endif
                    </div>
                    @endif
                </button>
            @endforeach
        </div>
    @endif

    {{-- Album hover dock for Forward All and Download All --}}
    <div class="absolute top-2 {{ $isOutbound ? 'left-2' : 'right-2' }} flex items-center gap-1.5 p-1 rounded-full bg-black/60 backdrop-blur-md shadow-md border border-white/10 z-20 opacity-0 group-hover/album:opacity-100 transition-all duration-150">
        {{-- Forward all --}}
        <button type="button" title="Forward all ({{ $total }})"
            @click.stop="$wire.openBulkShareModal([{{ collect($messages)->pluck('id')->implode(',') }}])"
            class="w-7 h-7 rounded-full bg-white/15 hover:bg-white/30 active:scale-95 flex items-center justify-center text-white transition-all cursor-pointer"
            aria-label="Forward all">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4 12h13M13 6l6 6-6 6"/>
            </svg>
        </button>

        {{-- Download all --}}
        <button type="button" title="Download all ({{ $total }})"
            @click.stop="downloadAll()"
            class="w-7 h-7 rounded-full bg-[#00A884] hover:bg-[#06CF9C] active:scale-95 flex items-center justify-center text-white transition-all shadow-sm cursor-pointer"
            aria-label="Download all">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 3v13M7 11l5 5 5-5"/>
                <path d="M4 20h16"/>
            </svg>
        </button>
    </div>
</div>
