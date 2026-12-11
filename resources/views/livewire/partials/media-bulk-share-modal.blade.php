{{--
    ═══════════════════════════════════════════════════════════════════════════════
    resources/views/livewire/partials/media-bulk-share-modal.blade.php
    ═══════════════════════════════════════════════════════════════════════════════
    Clean, modern WhatsApp/CRM-style "Forward Message" modal with support for:
      1. Recent Chats (existing conversations)
      2. Contact List (all CRM contacts from contact book)
      3. Direct New Number input (forward directly to any phone number)
--}}

@if($showBulkShareModal)
<div
    x-data="bulkShareModal()"
    x-init="init()"
    x-on:bulk-share-done.window="onDone()"
    class="fixed inset-0 z-[600] flex items-center justify-center p-3 sm:p-4 bg-slate-900/60 backdrop-blur-xs transition-opacity"
    @keydown.escape.window="$wire.closeBulkShareModal()"
>
    {{-- Backdrop click --}}
    <div class="fixed inset-0" @click="$wire.closeBulkShareModal()"></div>

    
    {{-- ── Dialog Card ──────────────────────────────────────────── --}}
    <div
        class="relative w-full sm:max-w-md bg-white rounded-2xl shadow-2xl border border-slate-100 overflow-hidden flex flex-col z-10 max-h-[88vh]"
        @click.stop
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100"
    >
        {{-- ══ Header ══════════════════════════════════════════════════ --}}
        <div class="flex-shrink-0 px-5 py-3.5 bg-white border-b border-slate-100 flex items-center justify-between">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 rounded-xl bg-emerald-50 text-[#16A34A] border border-emerald-100/80 flex items-center justify-center flex-shrink-0 shadow-2xs">
                    {{-- Minimal SVG Forward Arrow --}}
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 10H11a5 5 0 00-5 5v2m15-7l-4-4m4 4l-4 4"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <h3 class="text-sm font-bold text-slate-800 tracking-tight">Forward Message</h3>
                    <p class="text-[11px] text-slate-500 truncate">
                        {{ count($bulkShareMessageIds) }} item{{ count($bulkShareMessageIds) !== 1 ? 's' : '' }} · Select recipients to forward
                    </p>
                </div>
            </div>
            <button type="button"
                    wire:click="closeBulkShareModal"
                    class="p-1.5 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                    title="Close">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- ══ Sending Device Selector (when 2+ WhatsApp numbers connected) ══ --}}
        @php $connectedDevices = $this->connectedDevicesList ?? []; @endphp
        @if(!empty($connectedDevices) && count($connectedDevices) > 1)
        @php
            $activeForwardDigits = preg_replace('/\D/', '', (string) ($forwardFromPhone ?? ''));
        @endphp
        <div class="flex-shrink-0 px-4 py-2 bg-emerald-50/60 border-b border-emerald-100 flex items-center justify-between gap-2 flex-wrap">
            <span class="text-[11px] font-semibold text-emerald-900 flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5 text-[#00A884]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                </svg>
                Send from:
            </span>
            <div class="flex items-center gap-1.5 flex-wrap">
                @foreach($connectedDevices as $dev)
                @php
                    $devPhone = $dev['phone_number'] ?? '';
                    $devDigits = preg_replace('/\D/', '', (string) $devPhone);
                    $isDevSelected = $activeForwardDigits !== '' && $devDigits === $activeForwardDigits;
                @endphp
                <button type="button"
                    wire:click="setForwardFromPhone('{{ $devPhone }}')"
                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-semibold border transition-colors cursor-pointer
                        {{ $isDevSelected
                            ? 'bg-[#00A884] text-white border-[#00A884] shadow-2xs'
                            : 'bg-white text-slate-700 border-slate-200 hover:border-[#00A884] hover:text-[#00A884]' }}">
                    <span>Slot {{ $dev['slot_number'] ?? 1 }}</span>
                    <span class="opacity-80 font-mono">+{{ $devDigits }}</span>
                </button>
                @endforeach
            </div>
        </div>
        @endif

        {{-- ══ Message Preview Strip ══════════════════════════════════════ --}}
        @if($bulkShareSourceMessages->isNotEmpty())
        <div class="flex-shrink-0 px-4 py-2 bg-slate-50 border-b border-slate-100 overflow-x-auto">
            <div class="flex gap-2 min-w-max items-center">
                @foreach($bulkShareSourceMessages as $msg)
                @php
                    $meta     = $msg->meta_json ?? [];
                    $mime     = $meta['mime_type'] ?? '';
                    $fname    = $meta['filename'] ?? basename($msg->media_url ?? '');
                    $mtype    = $msg->media_url ? ($msg->type ?: \App\Models\MediaShare::mediaTypeFromMime($mime ?: 'application/octet-stream')) : 'text';
                    $url      = $msg->media_url
                        ? (str_starts_with($msg->media_url, 'http') ? $msg->media_url : asset('storage/'.$msg->media_url))
                        : null;
                    $fsize    = isset($meta['file_size'])
                        ? (($meta['file_size'] >= 1048576)
                            ? number_format($meta['file_size']/1048576, 1).' MB'
                            : number_format($meta['file_size']/1024, 0).' KB')
                        : '';
                @endphp

                @if($mtype === 'image' && $url)
                    <div class="relative flex-shrink-0 w-12 h-12 rounded-xl overflow-hidden border border-slate-200 bg-white shadow-2xs">
                        <img src="{{ $url }}" alt="{{ $fname }}" class="w-full h-full object-cover">
                    </div>
                @elseif($mtype === 'video' && $url)
                    <div class="relative flex-shrink-0 w-12 h-12 rounded-xl overflow-hidden border border-slate-200 bg-slate-900 shadow-2xs">
                        <video src="{{ $url }}" class="w-full h-full object-cover" muted></video>
                        <div class="absolute inset-0 flex items-center justify-center bg-black/30">
                            <svg class="w-4 h-4 text-white drop-shadow" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                        </div>
                    </div>
                @elseif($mtype === 'audio')
                    <div class="flex-shrink-0 h-11 max-w-[180px] rounded-xl border border-slate-200 bg-white px-2.5 flex items-center gap-2 shadow-2xs">
                        <div class="w-6 h-6 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center flex-shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 19V6l12-3v13M9 19c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zm12-3c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zM9 10l12-3"/>
                            </svg>
                        </div>
                        <span class="text-[11px] font-medium text-slate-700 truncate">{{ $fname ?: 'Audio clip' }}</span>
                    </div>
                @elseif($mtype === 'text')
                    <div class="flex-shrink-0 h-11 max-w-[240px] rounded-xl border border-slate-200 bg-white px-3 flex items-center gap-2 shadow-2xs">
                        <svg class="w-3.5 h-3.5 text-slate-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/>
                        </svg>
                        <span class="text-xs text-slate-700 truncate italic">"{{ Str::limit($msg->body, 45) }}"</span>
                    </div>
                @else
                    {{-- Document --}}
                    <div class="flex-shrink-0 h-11 max-w-[190px] rounded-xl border border-slate-200 bg-white px-2.5 flex items-center gap-2 shadow-2xs">
                        <div class="w-6 h-6 rounded-lg bg-sky-50 text-sky-600 flex items-center justify-center flex-shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <p class="text-[11px] font-medium text-slate-700 truncate leading-tight">{{ $fname }}</p>
                            @if($fsize)<p class="text-[9px] text-slate-400 leading-tight">{{ $fsize }}</p>@endif
                        </div>
                    </div>
                @endif
                @endforeach
            </div>
        </div>
        @endif

        {{-- ══ Forward Destination Segmented Tabs ═════════════════════════ --}}
        <div class="flex-shrink-0 px-4 pt-3 pb-2 bg-white border-b border-slate-100">
            <div class="flex p-0.5 bg-slate-100 rounded-xl">
                {{-- Recent Chats Tab --}}
                <button
                    type="button"
                    wire:click="setForwardTab('chats')"
                    class="flex-1 py-1.5 px-3 rounded-lg text-xs font-semibold flex items-center justify-center gap-1.5 transition-all cursor-pointer
                           {{ ($forwardTab ?? 'chats') === 'chats' ? 'bg-white text-slate-800 shadow-2xs font-bold' : 'text-slate-500 hover:text-slate-800' }}"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                    </svg>
                    <span>Chats</span>
                </button>

                {{-- Contact List Tab --}}
                <button
                    type="button"
                    wire:click="setForwardTab('contacts')"
                    class="flex-1 py-1.5 px-3 rounded-lg text-xs font-semibold flex items-center justify-center gap-1.5 transition-all cursor-pointer
                           {{ ($forwardTab ?? 'chats') === 'contacts' ? 'bg-white text-slate-800 shadow-2xs font-bold' : 'text-slate-500 hover:text-slate-800' }}"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                    </svg>
                    <span>Contact List</span>
                </button>

                {{-- New Number Tab --}}
                <button
                    type="button"
                    wire:click="setForwardTab('new_number')"
                    class="flex-1 py-1.5 px-3 rounded-lg text-xs font-semibold flex items-center justify-center gap-1.5 transition-all cursor-pointer
                           {{ ($forwardTab ?? 'chats') === 'new_number' ? 'bg-white text-slate-800 shadow-2xs font-bold' : 'text-slate-500 hover:text-slate-800' }}"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                    </svg>
                    <span>New Number</span>
                </button>
            </div>
        </div>

        {{-- ══ Search Bar (For Chats & Contacts) ════════════════════════ --}}
        @if(($forwardTab ?? 'chats') !== 'new_number')
        <div class="flex-shrink-0 px-4 py-2.5 bg-white border-b border-slate-100">
            <div class="relative">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400"
                     fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input
                    wire:model.live.debounce.250ms="forwardSearch"
                    type="text"
                    placeholder="{{ ($forwardTab ?? 'chats') === 'contacts' ? 'Search contacts by name or phone…' : 'Search recent chats by name or phone…' }}"
                    autocomplete="off"
                    class="w-full pl-9 pr-8 py-2 bg-slate-100 hover:bg-slate-100/80 focus:bg-white text-xs font-medium text-slate-800 placeholder-slate-400 rounded-xl border border-slate-200/80 focus:border-[#16A34A] focus:ring-2 focus:ring-[#16A34A]/20 transition-all outline-none"
                >
                @if(!empty($forwardSearch))
                <button type="button"
                        wire:click="$set('forwardSearch', '')"
                        class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 p-0.5 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
                @endif
            </div>

            {{-- Quick action: Forward to number if user typed a phone number in search --}}
            @php
                $cleanSearchPhone = preg_replace('/[^0-9]/', '', (string)$forwardSearch);
            @endphp
            @if(strlen($cleanSearchPhone) >= 10 && strlen($cleanSearchPhone) <= 15)
            <div class="mt-2 p-2 rounded-xl bg-emerald-50 border border-emerald-200/70 flex items-center justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                    <div class="w-6 h-6 rounded-full bg-emerald-600 text-white flex items-center justify-center flex-shrink-0">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <p class="text-[11px] font-bold text-emerald-900 truncate">
                            Forward to +{{ $cleanSearchPhone }}
                        </p>
                        <p class="text-[10px] text-emerald-700">Direct WhatsApp number</p>
                    </div>
                </div>
                <button
                    type="button"
                    wire:click="quickAddForwardNumber('{{ $cleanSearchPhone }}')"
                    class="flex-shrink-0 px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold shadow-2xs transition-colors cursor-pointer"
                >
                    + Select
                </button>
            </div>
            @endif
        </div>
        @endif

        {{-- ══ Tab 1: Recent Conversations List ═════════════════════════ --}}
        @if(($forwardTab ?? 'chats') === 'chats')
        <div class="flex-1 overflow-y-auto overscroll-contain divide-y divide-slate-100 min-h-0">
            @forelse($forwardableConversations as $conv)
            @php
                $isGroup    = (bool)$conv->is_group;
                $cname      = $isGroup ? ($conv->group_name ?: 'WhatsApp Group') : ($conv->contact?->name ?: ($conv->contact?->phone ?: 'Customer'));
                $cphone     = $isGroup ? '' : ($conv->contact?->phone ?? '');
                $init       = strtoupper(substr($cname ?: ($cphone ?: 'G'), 0, 1));
                $isSelected = in_array($conv->id, $bulkShareTargetIds, true);
                $result     = $bulkShareResults[$conv->id] ?? null;
                $avatar     = $conv->avatar_url ?: ($conv->contact?->avatar_url ?: null);
            @endphp
            <button
                type="button"
                wire:click="toggleBulkShareTarget({{ $conv->id }})"
                :disabled="sending"
                class="w-full flex items-center gap-3 px-4 py-2.5 transition-colors text-left cursor-pointer select-none group
                       {{ $isSelected ? 'bg-emerald-50/70 hover:bg-emerald-50' : 'hover:bg-slate-50' }}"
            >
                {{-- Avatar --}}
                <div class="relative flex-shrink-0">
                    @if($avatar)
                        <img src="{{ $avatar }}" alt="{{ $cname }}" class="w-10 h-10 rounded-full object-cover border border-slate-200">
                    @elseif($isGroup)
                        <div class="w-10 h-10 rounded-full bg-emerald-100 text-[#16A34A] flex items-center justify-center font-bold text-xs border border-emerald-200/60 shadow-2xs">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                        </div>
                    @else
                        <div class="w-10 h-10 rounded-full bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center text-sm font-bold uppercase shadow-2xs">
                            {{ $init }}
                        </div>
                    @endif
                </div>

                {{-- Name & phone/group subtitle --}}
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-1.5">
                        <p class="text-xs font-bold text-slate-800 truncate {{ $isSelected ? 'text-emerald-900' : '' }}">
                            {{ $cname }}
                        </p>
                        @if($conv->id === ($activeConversationId ?? null))
                            <span class="px-1.5 py-0.5 rounded text-[9px] font-semibold bg-slate-100 text-slate-600">Current</span>
                        @endif
                        @if(!empty($connectedDevices) && count($connectedDevices) > 1 && !empty($conv->connected_phone))
                            <span class="px-1.5 py-0.5 rounded text-[9px] font-mono font-semibold bg-slate-100 text-slate-500">
                                +{{ preg_replace('/\D/', '', (string) $conv->connected_phone) }}
                            </span>
                        @endif
                    </div>
                    <p class="text-[11px] text-slate-400 truncate font-mono">
                        {{ $isGroup ? 'Group Chat' : (\App\Models\Contact::formatPhone($cphone) ?: 'Direct Message') }}
                    </p>
                </div>

                {{-- Status / Checkbox Indicator --}}
                <div class="flex-shrink-0 flex items-center justify-center">
                    @if($result === 'sent')
                        {{-- Sent Checkmark --}}
                        <div class="inline-flex items-center gap-1 text-[11px] font-bold text-[#16A34A] bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                            </svg>
                            <span>Sent</span>
                        </div>
                    @elseif($result === 'failed')
                        <div class="inline-flex items-center gap-1 text-[11px] font-bold text-rose-600 bg-rose-50 px-2 py-0.5 rounded-full border border-rose-200">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                            <span>Failed</span>
                        </div>
                    @elseif($isSelected)
                        {{-- Checked --}}
                        <div class="w-5 h-5 rounded-full bg-[#16A34A] text-white flex items-center justify-center shadow-xs transition-transform scale-105">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                            </svg>
                        </div>
                    @else
                        {{-- Unchecked circle --}}
                        <div class="w-5 h-5 rounded-full border-2 border-slate-300 group-hover:border-slate-400 transition-colors"></div>
                    @endif
                </div>
            </button>
            @empty
            <div class="flex flex-col items-center justify-center py-12 text-slate-400">
                <div class="w-12 h-12 rounded-2xl bg-slate-100 flex items-center justify-center mb-2.5 text-slate-400">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                              d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                    </svg>
                </div>
                <p class="text-xs font-bold text-slate-700">No chats found</p>
                <p class="text-[11px] text-slate-400 mt-0.5">Try searching or switch to Contact List tab</p>
            </div>
            @endforelse
        </div>
        @endif

        {{-- ══ Tab 2: All Contacts List ═════════════════════════════════ --}}
        @if(($forwardTab ?? 'chats') === 'contacts')
        <div class="flex-1 overflow-y-auto overscroll-contain divide-y divide-slate-100 min-h-0">
            @forelse($forwardableContacts as $contact)
            @php
                $cname      = $contact->name ?: $contact->phone;
                $cphone     = $contact->phone ?? '';
                $init       = strtoupper(substr($cname ?: 'C', 0, 1));
                $isSelected = in_array($contact->id, $selectedContactIds ?? [], true);
                $avatar     = $contact->avatar_url ?? null;
            @endphp
            <button
                type="button"
                wire:click="toggleForwardContact({{ $contact->id }})"
                :disabled="sending"
                class="w-full flex items-center gap-3 px-4 py-2.5 transition-colors text-left cursor-pointer select-none group
                       {{ $isSelected ? 'bg-emerald-50/70 hover:bg-emerald-50' : 'hover:bg-slate-50' }}"
            >
                {{-- Avatar --}}
                <div class="relative flex-shrink-0">
                    @if($avatar)
                        <img src="{{ $avatar }}" alt="{{ $cname }}" class="w-10 h-10 rounded-full object-cover border border-slate-200">
                    @else
                        <div class="w-10 h-10 rounded-full bg-gradient-to-br from-teal-500 to-emerald-600 text-white flex items-center justify-center text-sm font-bold uppercase shadow-2xs">
                            {{ $init }}
                        </div>
                    @endif
                </div>

                {{-- Name & phone subtitle --}}
                <div class="flex-1 min-w-0">
                    <p class="text-xs font-bold text-slate-800 truncate {{ $isSelected ? 'text-emerald-900' : '' }}">
                        {{ $cname }}
                    </p>
                    <p class="text-[11px] text-slate-400 truncate font-mono">
                        {{ \App\Models\Contact::formatPhone($cphone) }}
                    </p>
                </div>

                {{-- Status / Checkbox Indicator --}}
                <div class="flex-shrink-0 flex items-center justify-center">
                    @if($isSelected)
                        {{-- Checked --}}
                        <div class="w-5 h-5 rounded-full bg-[#16A34A] text-white flex items-center justify-center shadow-xs transition-transform scale-105">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                            </svg>
                        </div>
                    @else
                        {{-- Unchecked circle --}}
                        <div class="w-5 h-5 rounded-full border-2 border-slate-300 group-hover:border-slate-400 transition-colors"></div>
                    @endif
                </div>
            </button>
            @empty
            <div class="flex flex-col items-center justify-center py-12 text-slate-400">
                <div class="w-12 h-12 rounded-2xl bg-slate-100 flex items-center justify-center mb-2.5 text-slate-400">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                              d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                    </svg>
                </div>
                <p class="text-xs font-bold text-slate-700">No contacts found</p>
                <p class="text-[11px] text-slate-400 mt-0.5">Try searching another name or switch to New Number tab</p>
            </div>
            @endforelse
        </div>
        @endif

        {{-- ══ Tab 3: Direct New Number Input ═══════════════════════════ --}}
        @if(($forwardTab ?? 'chats') === 'new_number')
        <div class="flex-1 overflow-y-auto overscroll-contain p-5 min-h-0 bg-slate-50/50">
            <div class="max-w-sm mx-auto space-y-4">
                <div class="p-3.5 bg-emerald-50/80 rounded-xl border border-emerald-100 flex items-start gap-2.5">
                    <div class="w-7 h-7 rounded-lg bg-emerald-600 text-white flex items-center justify-center flex-shrink-0 mt-0.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                        </svg>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-emerald-950">Forward to New WhatsApp Number</p>
                        <p class="text-[11px] text-emerald-800 leading-relaxed mt-0.5">
                            Enter any phone number. A conversation thread will be established and the message will be delivered immediately.
                        </p>
                    </div>
                </div>

                {{-- Phone input --}}
                <div class="space-y-1.5">
                    <label class="block text-xs font-bold text-slate-700">
                        Phone Number <span class="text-rose-500">*</span>
                    </label>
                    <div class="relative">
                        <input
                            wire:model.defer="forwardNewPhone"
                            type="tel"
                            placeholder="e.g. 919876543210 or 9876543210"
                            class="w-full px-3.5 py-2.5 bg-white text-xs font-mono font-medium text-slate-800 placeholder-slate-400 rounded-xl border border-slate-200 focus:border-[#16A34A] focus:ring-2 focus:ring-[#16A34A]/20 transition-all outline-none"
                            @keydown.enter.prevent="$wire.addForwardNewNumber()"
                        >
                    </div>
                    <p class="text-[10px] text-slate-400">Include country code (e.g. 91 for India, or enter 10 digits directly).</p>
                </div>

                {{-- Name input --}}
                <div class="space-y-1.5">
                    <label class="block text-xs font-bold text-slate-700">
                        Contact Name <span class="text-slate-400 font-normal">(Optional)</span>
                    </label>
                    <input
                        wire:model.defer="forwardNewName"
                        type="text"
                        placeholder="e.g. John Doe / Company Name"
                        class="w-full px-3.5 py-2.5 bg-white text-xs font-medium text-slate-800 placeholder-slate-400 rounded-xl border border-slate-200 focus:border-[#16A34A] focus:ring-2 focus:ring-[#16A34A]/20 transition-all outline-none"
                        @keydown.enter.prevent="$wire.addForwardNewNumber()"
                    >
                </div>

                <button
                    type="button"
                    wire:click="addForwardNewNumber"
                    class="w-full py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 active:scale-[0.98] text-white text-xs font-bold shadow-xs transition-all flex items-center justify-center gap-2 cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                    </svg>
                    <span>Add to Forward Recipients</span>
                </button>

                {{-- Display added direct numbers --}}
                @if(!empty($bulkShareTargetPhones))
                <div class="pt-2 border-t border-slate-200/80 space-y-2">
                    <p class="text-[11px] font-bold text-slate-700">Added Recipients ({{ count($bulkShareTargetPhones) }}):</p>
                    <div class="space-y-1.5 max-h-32 overflow-y-auto">
                        @foreach($bulkShareTargetPhones as $phone => $name)
                        <div class="flex items-center justify-between px-3 py-1.5 rounded-xl bg-white border border-slate-200 shadow-2xs text-xs">
                            <div class="flex items-center gap-2 min-w-0">
                                <div class="w-5 h-5 rounded-full bg-emerald-100 text-[#16A34A] flex items-center justify-center text-[10px] font-bold">
                                    +
                                </div>
                                <span class="font-bold text-slate-800 font-mono text-[11px]">+{{ $phone }}</span>
                                @if($name && $name !== '+' . $phone)
                                    <span class="text-slate-500 truncate text-[11px]">({{ $name }})</span>
                                @endif
                            </div>
                            <button type="button"
                                    wire:click="removeForwardPhone('{{ $phone }}')"
                                    class="text-rose-500 hover:text-rose-700 p-1 rounded-lg hover:bg-rose-50 transition-colors cursor-pointer"
                                    title="Remove">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>
                        @endforeach
                    </div>
                </div>
                @endif
            </div>
        </div>
        @endif

        @php
            $totalSelectedCount = count($bulkShareTargetIds) + count($bulkShareTargetContactIds ?? []) + count($bulkShareTargetPhones ?? []);
        @endphp

        {{-- ══ Selected Summary Strip ════════════════════════════════════ --}}
        @if($totalSelectedCount > 0)
        <div class="flex-shrink-0 px-4 py-2 bg-emerald-50/90 border-t border-emerald-100 text-xs font-semibold text-emerald-800 flex items-center justify-between">
            <div class="flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                <span>{{ $totalSelectedCount }} recipient{{ $totalSelectedCount !== 1 ? 's' : '' }} selected</span>
            </div>
            <button type="button"
                    wire:click="clearAllForwardTargets"
                    class="text-[11px] text-emerald-700 hover:text-emerald-900 font-bold hover:underline cursor-pointer">
                Clear all
            </button>
        </div>
        @endif

        {{-- ══ Footer ════════════════════════════════════════════════════ --}}
        <div class="flex-shrink-0 px-4 py-3 bg-slate-50 border-t border-slate-100 flex items-center justify-between gap-3">
            <button
                type="button"
                wire:click="closeBulkShareModal"
                :disabled="sending"
                class="px-4 py-2 text-xs font-semibold rounded-xl text-slate-600 hover:text-slate-800 hover:bg-slate-200/60 transition-colors disabled:opacity-40 cursor-pointer"
            >
                Cancel
            </button>

            <button
                type="button"
                wire:click="sendBulkShare"
                wire:loading.attr="disabled"
                wire:target="sendBulkShare"
                :disabled="{{ $totalSelectedCount === 0 ? 'true' : 'false' }} || sending"
                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-xs font-bold transition-all shadow-xs
                       {{ $totalSelectedCount > 0
                            ? 'bg-[#16A34A] hover:bg-[#15803d] text-white active:scale-95 cursor-pointer'
                            : 'bg-slate-200 text-slate-400 cursor-not-allowed' }}"
            >
                {{-- Spinner --}}
                <span wire:loading wire:target="sendBulkShare">
                    <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                    </svg>
                </span>
                {{-- Forward / Send icon --}}
                <span wire:loading.remove wire:target="sendBulkShare">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                    </svg>
                </span>
                <span wire:loading.remove wire:target="sendBulkShare">
                    Forward
                    @if($totalSelectedCount > 0)
                        <span>({{ $totalSelectedCount }})</span>
                    @endif
                </span>
                <span wire:loading wire:target="sendBulkShare">Forwarding…</span>
            </button>
        </div>
    </div>
</div>
@endif

<script>
if (typeof window.bulkShareModal === 'undefined') {
    window.bulkShareModal = function bulkShareModal() {
        return {
            sending: false,

            init() {
                this.$watch('$wire.bulkShareResults', () => {
                    this.sending = false;
                });
            },

            onDone() {
                this.sending = false;
                if (this.$wire) this.$wire.closeBulkShareModal();
            },
        };
    };
}
</script>