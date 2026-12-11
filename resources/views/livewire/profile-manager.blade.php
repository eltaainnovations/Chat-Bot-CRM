<div class="flex-1 flex flex-col overflow-hidden h-full bg-[#F8F9FA] crm-dash"
     x-data="{}"
     x-init="$wire.dispatch('load-account-info')">

    <style>
    /* ══════════════════════════════════════════════════════════════════
       Profile Management — Classic Minimalist Aesthetics
    ══════════════════════════════════════════════════════════════════ */
    [x-cloak] { display: none !important; }

    .crm-dash {
        --bg: #F8F9FA;
        --surface: #FFFFFF;
        --border: #E8EAED;
        --border-soft: #F1F3F5;
        --text: #111827;
        --text-2: #374151;
        --muted: #6B7280;
        --faint: #9CA3AF;
        --brand: #16A34A;
        --brand-dark: #15803D;
        --brand-soft: #ECFDF3;
        --radius: 16px;
        --shadow: 0 1px 3px rgba(0, 0, 0, 0.04), 0 4px 16px -2px rgba(0, 0, 0, 0.05);

        font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, system-ui, sans-serif;
        -webkit-font-smoothing: antialiased;
    }

    .crm-stat-card {
        position: relative;
        overflow: hidden;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius);
        box-shadow: var(--shadow);
        transition: border-color .15s ease, box-shadow .15s ease;
    }

    .live-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: #22C55E;
        box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.7);
        animation: live-pulse 2s infinite;
    }
    @keyframes live-pulse {
        0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.7); }
        70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(34, 197, 94, 0); }
        100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(34, 197, 94, 0); }
    }
    </style>

    @php
        $connectedCount = count(array_filter($deviceSlots, fn($d) => ($d['status'] ?? '') === 'connected'));
        $totalSlots = count($deviceSlots);
    @endphp

    {{-- ══════════════════════════════════════════════════════════
         PAGE HEADER
    ══════════════════════════════════════════════════════════ --}}
    <header class="bg-white border-b border-gray-200 flex-shrink-0 z-10 shadow-sm">
        <div class="w-full px-5 sm:px-7 lg:px-8 py-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-gradient-to-br from-[#16A34A] to-[#15803D] flex items-center justify-center text-white shadow-sm flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <h1 class="text-xl font-extrabold text-gray-900 tracking-tight leading-tight">Profile Management</h1>
                            @if($connectionStatus === 'connected')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-100">
                                    <span class="live-dot"></span>
                                    Device #{{ $selectedSlot }} Online
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-red-50 text-red-700 border border-red-200">
                                    <span class="w-2 h-2 rounded-full bg-red-500"></span>
                                    Device #{{ $selectedSlot }} Disconnected
                                </span>
                            @endif

                            <span class="text-xs text-gray-400 font-medium">({{ $connectedCount }} of {{ $totalSlots }} {{ Str::plural('device', $totalSlots) }} active)</span>
                        </div>
                        <p class="text-xs text-gray-500 mt-0.5">Manage identity, profile photo, and WhatsApp display name for each connected device</p>
                    </div>
                </div>

                {{-- Header Actions --}}
                <div class="flex items-center gap-3">
                    @if($connectionStatus === 'connected')
                        <button
                            wire:click="syncFromWhatsApp"
                            wire:loading.attr="disabled"
                            title="Sync latest name and profile photo from WhatsApp for Device #{{ $selectedSlot }}"
                            class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-gray-200 text-gray-700 text-xs font-semibold hover:bg-gray-50 hover:border-gray-300 shadow-sm transition-all active:scale-[0.98]">
                            <svg class="w-4 h-4 text-emerald-600 {{ $loadingAccount ? 'animate-spin' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                            </svg>
                            <span>Sync from WhatsApp</span>
                        </button>
                    @else
                        <a href="{{ route('settings') }}"
                           class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-amber-300 text-amber-800 text-xs font-semibold hover:bg-amber-50 shadow-sm transition-all">
                            <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
                            </svg>
                            <span>Pair in Settings</span>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </header>

    {{-- ══════════════════════════════════════════════════════════
         SCROLLABLE BODY
    ══════════════════════════════════════════════════════════ --}}
    <div class="flex-1 overflow-y-auto">
        <div class="w-full px-5 sm:px-7 lg:px-8 py-6 space-y-6 max-w-6xl mx-auto">

            {{-- ══════════════════════════════════════════
                 COMPACT DEVICE SWITCHER (ONLY SHOWN IF MULTIPLE SLOTS > 1)
            ══════════════════════════════════════════ --}}
            @if($totalSlots > 1)
                <div class="flex items-center justify-between flex-wrap gap-2.5 p-2 px-3.5 bg-white border border-gray-200/90 rounded-2xl shadow-2xs">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-gray-500 pl-0.5">Switch Line:</span>
                        <div class="flex items-center gap-1.5 flex-wrap">
                            @foreach($deviceSlots as $slotNum => $dev)
                                @php
                                    $isSelected = ($selectedSlot === $slotNum);
                                    $isDevConnected = (($dev['status'] ?? '') === 'connected');
                                    $rawName = $dev['display_name'] ?: '';
                                    if (empty($rawName) || preg_match('/^\+?\d{7,20}$/', trim($rawName)) || $rawName === 'WhatsApp User') {
                                        $labelName = !empty($dev['phone_number']) ? '+' . ltrim($dev['phone_number'], '+') : ($dev['label'] ?? "Device #{$slotNum}");
                                    } else {
                                        $labelName = $rawName;
                                    }
                                @endphp
                                <button
                                    type="button"
                                    wire:click="selectSlot({{ $slotNum }})"
                                    class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-semibold transition-all cursor-pointer {{ $isSelected ? 'bg-emerald-50 text-emerald-950 border border-emerald-300 shadow-2xs ring-2 ring-emerald-500/20 font-bold' : 'bg-gray-50 text-gray-600 hover:text-gray-900 hover:bg-gray-100 border border-gray-200/80' }}">

                                    {{-- Round Profile Avatar --}}
                                    <div class="relative w-6 h-6 rounded-full overflow-hidden shrink-0 border {{ $isSelected ? 'border-emerald-500 ring-1 ring-emerald-500/30' : 'border-gray-200' }}">
                                        @if($isDevConnected && !empty($dev['avatar_url']))
                                            <img src="{{ $dev['avatar_url'] }}?v={{ time() }}" alt="Device {{ $slotNum }}" class="w-full h-full object-cover rounded-full">
                                        @elseif($isDevConnected)
                                            <div class="w-full h-full bg-gradient-to-br from-emerald-600 to-teal-700 text-white flex items-center justify-center font-bold text-[10px] rounded-full">
                                                {{ mb_substr($dev['display_name'] ?? 'W', 0, 1, 'UTF-8') }}
                                            </div>
                                        @else
                                            <div class="w-full h-full bg-gray-200 text-gray-500 flex items-center justify-center text-[10px] font-bold rounded-full">
                                                #{{ $slotNum }}
                                            </div>
                                        @endif
                                        <span class="absolute bottom-0 right-0 w-1.5 h-1.5 rounded-full {{ $isDevConnected ? 'bg-emerald-500' : 'bg-gray-400' }}"></span>
                                    </div>

                                    {{-- Name --}}
                                    <span class="truncate max-w-[140px]">{{ $labelName }}</span>

                                    {{-- Active Indicator Dot --}}
                                    @if($isSelected)
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    </div>

                    @if($allowedDevicesCount < $maxDevicesLimit)
                        <a href="{{ route('settings') }}"
                           class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700 hover:text-emerald-800 bg-emerald-50/80 hover:bg-emerald-100 border border-emerald-200/80 px-3 py-1.5 rounded-xl transition">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/>
                            </svg>
                            <span>Add Line (Limit {{ $maxDevicesLimit }})</span>
                        </a>
                    @endif
                </div>
            @endif

            {{-- ══════════════════════════════════════════
                 1. SELECTED DEVICE HERO CARD
            ══════════════════════════════════════════ --}}
            <div class="crm-stat-card p-6 sm:p-7 {{ $connectionStatus !== 'connected' ? 'bg-gray-50/60 border-dashed border-gray-300' : '' }}">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-6">
                    <div class="flex items-center gap-5">
                        {{-- Round Profile Avatar with glow ring & online/offline dot --}}
                        <div class="relative flex-shrink-0 group">
                            @if($connectionStatus === 'connected' && ($accountInfo['avatar_url'] ?? null))
                                <img src="{{ $accountInfo['avatar_url'] }}?v={{ time() }}"
                                     alt="Avatar"
                                     class="w-20 h-20 sm:w-24 sm:h-24 rounded-full object-cover ring-4 ring-emerald-500/20 shadow-md border-2 border-white transition-all group-hover:ring-emerald-500/40"
                                     onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                                <div class="w-20 h-20 sm:w-24 sm:h-24 rounded-full bg-gradient-to-br from-emerald-600 to-teal-700 items-center justify-center text-white text-3xl font-extrabold shadow-md border-2 border-white" style="display:none">
                                    {{ mb_substr($accountInfo['name'] ?? 'W', 0, 1, 'UTF-8') }}
                                </div>
                            @elseif($connectionStatus === 'connected')
                                <div class="w-20 h-20 sm:w-24 sm:h-24 rounded-full bg-gradient-to-br from-emerald-600 to-teal-700 flex items-center justify-center text-white text-3xl font-extrabold shadow-md border-2 border-white">
                                    {{ mb_substr($accountInfo['name'] ?? 'W', 0, 1, 'UTF-8') }}
                                </div>
                            @else
                                <div class="w-20 h-20 sm:w-24 sm:h-24 rounded-full bg-gray-100 border-2 border-dashed border-gray-300 flex items-center justify-center text-gray-400 shadow-inner">
                                    <svg class="w-10 h-10 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                    </svg>
                                </div>
                            @endif

                            {{-- Status Indicator Dot --}}
                            @if($connectionStatus === 'connected')
                                <span class="absolute bottom-0 right-0 w-6 h-6 rounded-full bg-emerald-500 border-2 border-white flex items-center justify-center shadow" title="Online">
                                    <span class="w-2.5 h-2.5 rounded-full bg-white animate-pulse"></span>
                                </span>
                            @else
                                <span class="absolute bottom-0 right-0 w-6 h-6 rounded-full bg-red-500 border-2 border-white flex items-center justify-center shadow" title="Disconnected">
                                    <span class="w-2.5 h-2.5 rounded-full bg-white"></span>
                                </span>
                            @endif
                        </div>

                        {{-- Identity Info (Full Emoji & Name support) --}}
                        <div class="space-y-1">
                            <div class="flex items-center gap-2.5 flex-wrap">
                                @if($connectionStatus === 'connected')
                                    @php
                                        $cardDisplayName = $accountInfo['name'] ?? '';
                                        $isCardNameInvalid = empty($cardDisplayName)
                                            || preg_match('/^\+?\d{7,20}$/', trim($cardDisplayName))
                                            || trim($cardDisplayName) === trim($accountInfo['phone'] ?? '');
                                    @endphp
                                    <h2 class="text-2xl sm:text-3xl font-black text-gray-900 tracking-tight leading-tight">
                                        {{ $isCardNameInvalid ? 'WhatsApp User' : $cardDisplayName }}
                                    </h2>
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="live-dot"></span>
                                        Live
                                    </span>
                                @else
                                    <h2 class="text-2xl sm:text-3xl font-black text-gray-700 tracking-tight leading-tight">
                                        Device #{{ $selectedSlot }} Disconnected
                                    </h2>
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold bg-red-50 text-red-700 border border-red-200">
                                        <span class="w-2 h-2 rounded-full bg-red-500"></span>
                                        Disconnected
                                    </span>
                                @endif
                            </div>

                            @if($connectionStatus === 'connected' && !empty($accountInfo['phone']))
                                <p class="text-sm font-semibold text-gray-600 flex items-center gap-2">
                                    <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                                    </svg>
                                    <span>+{{ ltrim($accountInfo['phone'], '+') }}</span>
                                    <span class="text-xs font-medium text-gray-400">· {{ $accountInfo['label'] ?? "Device #{$selectedSlot}" }}</span>
                                </p>
                                <p class="text-xs text-gray-400 font-medium">
                                    Connected WhatsApp Web Instance · Managing Slot #{{ $selectedSlot }}
                                </p>
                            @else
                                <p class="text-xs text-gray-400 font-medium">
                                    This device slot is not connected. Pair your phone via QR code in Settings to activate.
                                </p>
                            @endif
                        </div>
                    </div>

                    {{-- Quick Action Card --}}
                    <div class="flex flex-col sm:items-end justify-center gap-2">
                        @if($connectionStatus === 'connected')
                            <button
                                wire:click="syncFromWhatsApp"
                                wire:loading.attr="disabled"
                                class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-gradient-to-r from-emerald-600 to-[#16A34A] text-white text-xs font-bold shadow-sm hover:from-emerald-700 hover:to-emerald-600 transition active:scale-[0.98]">
                                <svg class="w-4 h-4 {{ $loadingAccount ? 'animate-spin' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                </svg>
                                <span wire:loading.remove wire:target="syncFromWhatsApp">Sync Live from WhatsApp</span>
                                <span wire:loading wire:target="syncFromWhatsApp">Syncing from WhatsApp…</span>
                            </button>
                            <span class="text-[11px] text-gray-400">Pulls emoji name and latest avatar for Device #{{ $selectedSlot }}</span>
                        @else
                            <a href="{{ route('settings') }}"
                               class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-gradient-to-r from-emerald-600 to-[#16A34A] hover:from-emerald-700 hover:to-emerald-600 text-white text-xs font-bold shadow-sm transition active:scale-[0.98]">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/>
                                </svg>
                                <span>Connect Device #{{ $selectedSlot }} in Settings</span>
                            </a>
                            <span class="text-[11px] text-gray-400">Open Settings to pair WhatsApp via QR code</span>
                        @endif
                    </div>
                </div>

                {{-- Status Alert Messages --}}
                @if($avatarSuccess)
                    <div class="mt-4 p-3.5 bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold rounded-xl flex items-center gap-2">
                        <svg class="w-4 h-4 text-emerald-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                        </svg>
                        <span>{{ $avatarSuccess }}</span>
                    </div>
                @endif
                @if($avatarError)
                    <div class="mt-4 p-3.5 bg-red-50 border border-red-200 text-red-700 text-xs font-semibold rounded-xl flex items-center gap-2">
                        <svg class="w-4 h-4 text-red-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                        <span>{{ $avatarError }}</span>
                    </div>
                @endif
            </div>

            {{-- ══════════════════════════════════════════
                 2. TWO-COLUMN: PHOTO & DISPLAY NAME
            ══════════════════════════════════════════ --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

                {{-- Card: Change Profile Photo --}}
                <div class="crm-stat-card p-6 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center gap-3 mb-4">
                            <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center flex-shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900 tracking-tight">Update Profile Picture</h3>
                                <p class="text-xs text-gray-500 font-medium">Changes avatar for Device #{{ $selectedSlot }} {{ $accountInfo ? '(+' . ltrim($accountInfo['phone'], '+') . ')' : '' }}</p>
                            </div>
                        </div>

                        {{-- File Upload Area --}}
                        <div class="space-y-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1.5">Choose Image File</label>
                                <div class="border-2 border-dashed border-gray-200 hover:border-emerald-500 rounded-2xl p-4 text-center transition bg-gray-50/60 hover:bg-emerald-50/20 cursor-pointer relative">
                                    <input type="file" wire:model="newAvatarFile" accept="image/*"
                                           class="absolute inset-0 opacity-0 cursor-pointer w-full h-full">

                                    @if($newAvatarFile)
                                        <div class="flex items-center justify-center gap-3">
                                            <img src="{{ $newAvatarFile->temporaryUrl() }}" class="w-12 h-12 rounded-full object-cover shadow border border-gray-200">
                                            <div class="text-left">
                                                <p class="text-xs font-bold text-emerald-700">✓ Image ready to upload</p>
                                                <p class="text-[11px] text-gray-500">Click button below to set on WhatsApp</p>
                                            </div>
                                        </div>
                                    @else
                                        <div class="flex flex-col items-center">
                                            <svg class="w-8 h-8 text-gray-400 mb-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                                            </svg>
                                            <span class="text-xs font-semibold text-gray-700">Click or drag image file here</span>
                                            <span class="text-[11px] text-gray-400 mt-0.5">JPG, PNG or WEBP (Max 5MB)</span>
                                        </div>
                                    @endif
                                </div>
                                <div wire:loading wire:target="newAvatarFile" class="text-xs text-emerald-600 font-semibold mt-1">⏳ Processing image…</div>
                                @error('newAvatarFile')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                            </div>

                            <div class="flex items-center gap-3">
                                <div class="flex-1 border-t border-gray-200"></div>
                                <span class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">or image url</span>
                                <div class="flex-1 border-t border-gray-200"></div>
                            </div>

                            <div>
                                <input type="url" wire:model="newAvatarUrl" placeholder="https://example.com/photo.jpg"
                                       class="w-full text-xs font-medium border border-gray-200 rounded-xl px-3.5 py-2.5 focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500 bg-white shadow-sm">
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 pt-4 border-t border-gray-100">
                        <button wire:click="changeAvatar" wire:loading.attr="disabled"
                                @if($connectionStatus !== 'connected') disabled title="Device #{{ $selectedSlot }} is disconnected" @endif
                                class="w-full bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-bold py-2.5 rounded-xl shadow-sm transition active:scale-[0.98] flex items-center justify-center gap-2">
                            <svg class="w-4 h-4 {{ $avatarLoading ? 'animate-spin' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                            </svg>
                            <span wire:loading.remove wire:target="changeAvatar">Upload & Set WhatsApp Photo (Device #{{ $selectedSlot }})</span>
                            <span wire:loading wire:target="changeAvatar">Updating on WhatsApp…</span>
                        </button>
                        @if($connectionStatus !== 'connected')
                            <p class="text-[11px] text-center text-amber-600 font-medium mt-2">Pair Device #{{ $selectedSlot }} in Settings to change profile photo.</p>
                        @endif
                    </div>
                </div>

                {{-- Card: Change Display Name (Supports Emojis) --}}
                <div class="crm-stat-card p-6 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center gap-3 mb-4">
                            <div class="w-9 h-9 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center flex-shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900 tracking-tight">WhatsApp Display Name</h3>
                                <p class="text-xs text-gray-500 font-medium">Changes name for Device #{{ $selectedSlot }} (supports emojis)</p>
                            </div>
                        </div>

                        @if($pushNameSuccess)
                            <div class="mb-3 p-3 bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold rounded-xl flex items-center gap-2">
                                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                </svg>
                                <span>{{ $pushNameSuccess }}</span>
                            </div>
                        @endif
                        @if($pushNameError)
                            <div class="mb-3 p-3 bg-red-50 border border-red-200 text-red-700 text-xs font-semibold rounded-xl flex items-center gap-2">
                                <svg class="w-4 h-4 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                                <span>{{ $pushNameError }}</span>
                            </div>
                        @endif

                        <div class="space-y-3.5">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1.5">New Display / Push Name</label>
                                <input type="text" wire:model="newPushName" placeholder="Name"
                                       class="w-full text-sm font-semibold border border-gray-200 rounded-xl px-3.5 py-2.5 focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500 bg-white shadow-sm">
                                @error('newPushName')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                            </div>

                            {{-- Current Name & Emoji Quick Append Shortcuts --}}
                            <div class="p-3 bg-gray-50 rounded-xl border border-gray-100 space-y-2">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="text-gray-500 font-medium">Current Name for Device #{{ $selectedSlot }}:</span>
                                    <span class="font-extrabold text-gray-900 text-sm">
                                        @if($connectionStatus === 'connected')
                                            {{ $accountInfo['name'] ?? '—' }}
                                        @else
                                            <span class="text-gray-400 italic">Not Connected</span>
                                        @endif
                                    </span>
                                </div>
                                <div class="pt-2 border-t border-gray-200/60 flex items-center gap-2 flex-wrap">
                                    <span class="text-[11px] font-semibold text-gray-400">Quick Emojis:</span>
                                    @foreach(['🤴', '👑', '💼', '⭐', '🔥', '✨', '🚀', '🙏', '💯', '🦁'] as $em)
                                    <button type="button" wire:click="appendEmoji('{{ $em }}')"
                                            class="w-7 h-7 rounded-lg bg-white border border-gray-200 hover:border-emerald-500 hover:bg-emerald-50 flex items-center justify-center text-sm shadow-sm transition active:scale-90"
                                            title="Add {{ $em }}">
                                        {{ $em }}
                                    </button>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 pt-4 border-t border-gray-100">
                        <button wire:click="changePushName" wire:loading.attr="disabled"
                                @if($connectionStatus !== 'connected') disabled title="Device #{{ $selectedSlot }} is disconnected" @endif
                                class="w-full bg-purple-600 hover:bg-purple-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-bold py-2.5 rounded-xl shadow-sm transition active:scale-[0.98] flex items-center justify-center gap-2">
                            <svg class="w-4 h-4 {{ $pushNameLoading ? 'animate-spin' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                            </svg>
                            <span wire:loading.remove wire:target="changePushName">Update Display Name on WhatsApp (Device #{{ $selectedSlot }})</span>
                            <span wire:loading wire:target="changePushName">Updating Name…</span>
                        </button>
                        @if($connectionStatus !== 'connected')
                            <p class="text-[11px] text-center text-amber-600 font-medium mt-2">Pair Device #{{ $selectedSlot }} in Settings to update display name.</p>
                        @endif
                    </div>
                </div>

            </div>

            {{-- ══════════════════════════════════════════
                 3. SYNC CLIENT PROFILE PICTURES
            ══════════════════════════════════════════ --}}
            <div class="crm-stat-card p-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center flex-shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-gray-900 tracking-tight">Sync Client Profile Pictures</h3>
                            <p class="text-xs text-gray-500 font-medium">Batch fetch contact avatars from WhatsApp to display in conversations</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2.5 flex-shrink-0">
                        <span class="text-xs font-semibold text-gray-600 whitespace-nowrap">Batch Size:</span>
                        <input type="number" wire:model="avatarFetchLimit" min="1" max="100"
                               class="w-16 h-10 text-xs font-bold text-gray-900 bg-white border border-gray-200 rounded-xl text-center shadow-sm focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500">
                        <button wire:click="fetchContactAvatars" wire:loading.attr="disabled"
                                @if($connectionStatus !== 'connected') disabled title="Device #{{ $selectedSlot }} is disconnected" @endif
                                class="h-10 bg-teal-600 hover:bg-teal-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-bold px-4 rounded-xl shadow-sm transition active:scale-[0.98] flex items-center gap-2 whitespace-nowrap">
                            <svg class="w-4 h-4 {{ $avatarFetchRunning ? 'animate-spin' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                            </svg>
                            <span wire:loading.remove wire:target="fetchContactAvatars">Sync Contact Avatars</span>
                            <span wire:loading wire:target="fetchContactAvatars">Syncing…</span>
                        </button>
                    </div>
                </div>

                @if($avatarFetchStatus)
                    <div class="mt-4 p-3.5 bg-gray-50 border border-gray-200 rounded-xl flex items-center justify-between text-xs text-gray-700 font-medium">
                        <span>{{ $avatarFetchStatus }}</span>
                        @if($avatarFetchedCount > 0)
                            <span class="font-extrabold text-emerald-700">✓ {{ $avatarFetchedCount }} avatars synced this run</span>
                        @endif
                    </div>
                @endif
            </div>

        </div>
    </div>

</div>