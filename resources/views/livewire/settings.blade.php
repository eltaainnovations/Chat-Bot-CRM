@php
    $trialUser      = auth()->user();
    $isTrialExp     = \App\Services\TrialService::isExpired($trialUser);
    $trialDaysLeft  = \App\Services\TrialService::getDaysRemaining($trialUser);
    $trialRegDate   = \App\Services\TrialService::getRegistrationDate($trialUser);
    $trialExpDate   = \App\Services\TrialService::getExpirationDate($trialUser);
    $isPlanUpgraded = \App\Models\Setting::getEncrypted('IS_PLAN_UPGRADED') === 'true';

    $effectivePhone  = ($connectedPhone ?? null) ?: \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE', '');
    $avatarPhone     = \App\Models\Setting::getEncrypted('GOWA_AVATAR_PHONE', '');
    $rawAvatar       = ($connectedAvatar ?? null) ?: \App\Models\Setting::getEncrypted('GOWA_MY_AVATAR_URL', '');
    $effectiveAvatar = ($effectivePhone && $avatarPhone && $avatarPhone === $effectivePhone) ? $rawAvatar : null;
    if ($effectiveAvatar && str_contains($effectiveAvatar, 'storage/')) {
        $cleanPath = ltrim(substr($effectiveAvatar, strpos($effectiveAvatar, 'storage/')), '/');
        $effectiveAvatar = asset($cleanPath);
    }
    $effectiveName   = ($connectedName ?? null) ?: \App\Models\Setting::getEncrypted('GOWA_DISPLAY_NAME', '');
    if ($effectiveName && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', trim($effectiveName))) {
        $effectiveName = null;
    }
@endphp

<div class="flex-1 flex flex-col h-full bg-[#F8F9FA] overflow-hidden" x-data="{
    deviceTab: 'android',
    timeStr: '',
    dateStr: '',
    offsetStr: '',
    cityName: '',
    tz: '{{ $systemTimezone }}',
    updateClock() {
        try {
            const now = new Date();
            let currentTz = this.tz || '{{ $systemTimezone }}';
            if (currentTz === 'Asia/Calcutta') currentTz = 'Asia/Kolkata';

            this.timeStr = new Intl.DateTimeFormat('en-US', {
                timeZone: currentTz,
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: true
            }).format(now);

            this.dateStr = new Intl.DateTimeFormat('en-US', {
                timeZone: currentTz,
                weekday: 'short',
                day: '2-digit',
                month: 'short',
                year: 'numeric'
            }).format(now);

            let parts = currentTz.split('/');
            this.cityName = (parts[parts.length - 1] || currentTz).replace(/_/g, ' ');

            try {
                const tzParts = new Intl.DateTimeFormat('en-US', { timeZone: currentTz, timeZoneName: 'longOffset' }).formatToParts(now);
                const tzPart = tzParts.find(p => p.type === 'timeZoneName');
                this.offsetStr = tzPart ? tzPart.value : '';
            } catch (err) {
                this.offsetStr = '';
            }
        } catch(e) {
            console.warn('Clock format error for timezone:', this.tz, e);
        }
    }
}"
x-init="
    if (typeof $wire !== 'undefined') {
        try {
            let liveTz = $wire.get('systemTimezone');
            if (liveTz) { tz = liveTz; }
        } catch(e) {}
    }
    updateClock();
    setInterval(() => updateClock(), 1000);
    $watch('tz', () => updateClock());
    if (typeof $wire !== 'undefined') {
        $wire.$watch('systemTimezone', (val) => { if (val) { tz = val; updateClock(); } });
    }
"
@timezone-changed.window="if($event.detail) { tz = $event.detail; updateClock(); }">

    <style>
        [x-cloak] { display: none !important; }
    </style>

    {{-- ══════════════════════════════════════════════════════════════════
         FULL-WIDTH HEADER (Like Reports Page)
    ══════════════════════════════════════════════════════════════════ --}}
    <header class="bg-white border-b border-gray-200/80 px-5 sm:px-7 lg:px-8 py-4 flex-shrink-0 z-10 shadow-2xs">
        <div class="w-full flex flex-col md:flex-row md:items-center justify-between gap-4">
            
            {{-- Title & Subtitle --}}
            <div class="flex items-center gap-3.5">
                <div class="w-11 h-11 rounded-2xl bg-[#00A884]/10 text-[#00A884] flex items-center justify-center shrink-0 border border-[#00A884]/20 shadow-2xs">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <circle cx="12" cy="12" r="3"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-2 2 2 2 0 01-2-2v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83 0 2 2 0 010-2.83l.06-.06a1.65 1.65 0 00.33-1.82 1.65 1.65 0 00-1.51-1H3a2 2 0 01-2-2 2 2 0 012-2h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 010-2.83 2 2 0 012.83 0l.06.06a1.65 1.65 0 001.82.33H9a1.65 1.65 0 001-1.51V3a2 2 0 012-2 2 2 0 012 2v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 0 2 2 0 010 2.83l-.06.06a1.65 1.65 0 00-.33 1.82V9a1.65 1.65 0 001.51 1H21a2 2 0 012 2 2 2 0 01-2 2h-.09a1.65 1.65 0 00-1.51 1z"/>
                    </svg>
                </div>
                <div>
                    <div class="flex items-center gap-2.5">
                        <h1 class="text-xl font-extrabold text-gray-900 tracking-tight leading-tight">Settings & Administration</h1>
                        @if ($isTrialExp)
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-300 shadow-2xs">
                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                                Trial Expired · Disconnected
                            </span>
                        @elseif ($connectionStatus === 'connected')
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                <span class="w-1.5 h-1.5 rounded-full bg-[#00A884] animate-pulse"></span>
                                Gateway Active
                            </span>
                        @elseif($connectionStatus === 'waiting')
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                Scanning QR
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-gray-100 text-gray-600 border border-gray-200">
                                <span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span>
                                Offline
                            </span>
                        @endif
                    </div>
                    <p class="text-xs text-gray-500 mt-0.5">Configure your WhatsApp gateway, step-by-step pairing, company timezone, and team privacy.</p>
                </div>
            </div>

            {{-- Right Status Badges & Live Clock --}}
            <div class="flex items-center gap-3 flex-wrap md:flex-nowrap">
                {{-- Live Time Badge --}}
                <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-gray-50 border border-gray-200/80 text-gray-700 text-xs shadow-2xs">
                    <svg class="w-3.5 h-3.5 text-[#00A884]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    <span class="font-mono font-bold text-gray-900" x-text="timeStr">{{ \Carbon\Carbon::now($systemTimezone)->format('h:i:s A') }}</span>
                    <span class="text-gray-300">|</span>
                    <span class="text-gray-500 font-medium truncate max-w-[130px]" x-text="cityName || '{{ str_replace('_', ' ', explode('/', $systemTimezone)[1] ?? $systemTimezone) }}'">{{ str_replace('_', ' ', explode('/', $systemTimezone)[1] ?? $systemTimezone) }}</span>
                </div>

                {{-- Phone Pill with Mini Avatar or Upgrade Button when trial is expired --}}
                @if ($isTrialExp)
                    <button type="button"
                            @click="$dispatch('open-upgrade-modal')"
                            onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-gradient-to-r from-amber-500 to-rose-600 hover:from-amber-600 hover:to-rose-700 text-white text-xs font-bold shadow-xs transition-all hover:scale-105 active:scale-95 cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                        <span>Upgrade Plan</span>
                    </button>
                @elseif ($connectionStatus === 'connected' && $effectivePhone)
                    <div class="inline-flex items-center gap-2 px-2.5 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold shadow-2xs">
                        @if ($effectiveAvatar)
                            <img src="{{ $effectiveAvatar }}" alt="Profile" class="w-5 h-5 rounded-full object-cover border border-emerald-300 shrink-0" />
                        @else
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        @endif
                        @if ($effectiveName)
                            <span class="font-bold text-gray-900">{{ $effectiveName }}</span>
                            <span class="text-emerald-700 font-mono text-[11px]">(+{{ $effectivePhone }})</span>
                        @else
                            <span class="font-mono font-bold">+{{ $effectivePhone }}</span>
                        @endif
                    </div>
                @endif
            </div>

        </div>
    </header>

    {{-- ══════════════════════════════════════════════════════════════════
         FULL-WIDTH SCROLLABLE BODY (Side-by-Side 2-Column Grid)
    ══════════════════════════════════════════════════════════════════ --}}
    <div class="flex-1 overflow-y-auto">
        <div class="w-full px-5 sm:px-7 lg:px-8 py-6">

            {{-- ── TRIAL STATUS & UPGRADE HERO BANNER ──
            <div class="mb-6 rounded-2xl p-5 border shadow-sm transition-all {{ $isPlanUpgraded ? 'bg-gradient-to-r from-emerald-50 via-teal-50 to-white border-emerald-200' : ($isTrialExp ? 'bg-gradient-to-r from-rose-50 via-amber-50 to-white border-rose-300' : 'bg-gradient-to-r from-amber-50/70 via-emerald-50/30 to-white border-amber-200') }}">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="flex items-start sm:items-center gap-3.5">
                        <div class="w-12 h-12 rounded-2xl flex items-center justify-center shrink-0 shadow-sm {{ $isPlanUpgraded ? 'bg-emerald-600 text-white' : ($isTrialExp ? 'bg-rose-600 text-white animate-pulse' : 'bg-amber-500 text-white') }}">
                            @if($isPlanUpgraded)
                                <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                            @elseif($isTrialExp)
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            @else
                                <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                            @endif
                        </div>
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3 class="text-base font-extrabold text-gray-900 leading-tight">
                                    @if($isPlanUpgraded)
                                        Professional Plan Active
                                    @elseif($isTrialExp)
                                        14-Day Registration Free Trial Has Expired
                                    @else
                                        14-Day Registration Free Trial Active
                                    @endif
                                </h3>
                                @if($isPlanUpgraded)
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">ACTIVE PRO</span>
                                @elseif($isTrialExp)
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800 border border-rose-300">EXPIRED</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800 border border-amber-300">{{ $trialDaysLeft }} Days Remaining</span>
                                @endif
                            </div>
                            <p class="text-xs text-gray-600 mt-1">
                                @if($isPlanUpgraded)
                                    Your organization has full unlimited access to WhatsApp messaging, multi-device routing, and team collaboration.
                                @elseif($isTrialExp)
                                    14 days have passed since registration ({{ $trialRegDate->format('M d, Y') }}). WhatsApp has been automatically disconnected and other CRM pages are locked.
                                @else
                                    Registered on {{ $trialRegDate->format('M d, Y') }}. Free trial ends on {{ $trialExpDate->format('M d, Y') }}.
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2.5 shrink-0 self-end sm:self-center">
                        @if(!$isPlanUpgraded)
                            <button type="button"
                                @click="$dispatch('open-upgrade-modal')"
                                onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
                                class="px-5 py-2.5 rounded-xl text-xs font-extrabold bg-gradient-to-r from-emerald-600 via-[#00A884] to-teal-700 hover:from-emerald-700 hover:to-teal-800 text-white shadow-md shadow-emerald-600/30 transition-all cursor-pointer flex items-center gap-2 hover:scale-[1.02] active:scale-95">
                                <svg class="w-4 h-4 text-amber-300" fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                                <span>Upgrade Plan Now</span>
                            </button>
                        @else
                            <button type="button"
                                @click="$dispatch('open-upgrade-modal')"
                                onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
                                class="px-4 py-2 rounded-xl text-xs font-bold bg-white text-gray-700 border border-gray-300 hover:bg-gray-50 transition-colors shadow-2xs cursor-pointer active:scale-95">
                                <span>Manage Subscription</span>
                            </button>
                        @endif
                    </div>
                </div>
            </div>
            --}}

            <style>
                .settings-main-grid {
                    display: grid !important;
                    grid-template-columns: 1fr !important;
                    gap: 1.5rem !important;
                    align-items: start !important;
                    width: 100% !important;
                }
                @media (min-width: 1024px) {
                    .settings-main-grid {
                        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) !important;
                    }
                }
                .settings-col {
                    min-width: 0 !important;
                    width: 100% !important;
                }
            </style>

            <div class="settings-main-grid">
                
                {{-- ══════════════════════════════════════════════════════
                     LEFT COLUMN: WHATSAPP CONNECTION & TEAM PRIVACY (Col 6)
                ══════════════════════════════════════════════════════ --}}
                <div class="settings-col space-y-6">

                    {{-- ── CARD 1: WHATSAPP GATEWAY CONNECTION ── --}}
                    <div class="bg-white rounded-2xl border border-gray-200/90 shadow-sm overflow-hidden">
                        
                        {{-- Card Header with Multi-Device Count Dropdown --}}
                        <div class="px-5 py-4 border-b border-gray-100 bg-gradient-to-r from-emerald-50/40 via-white to-transparent flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 rounded-xl bg-[#00A884]/10 text-[#00A884] flex items-center justify-center shrink-0 border border-[#00A884]/20 shadow-2xs">
                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.816 9.816 0 0012.04 2m.01 1.67c4.56 0 8.25 3.69 8.25 8.24 0 2.2-.86 4.28-2.42 5.83a8.213 8.213 0 01-5.83 2.41c-1.45 0-2.88-.38-4.14-1.11l-.3-.18-3.08.81.82-3-.2-.31a8.19 8.19 0 01-1.25-4.45c0-4.55 3.7-8.24 8.25-8.24z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h2 class="text-base font-bold text-gray-900 leading-tight">WhatsApp Gateway Status</h2>
                                    <p class="text-xs text-gray-500 mt-0.5">Multi-Device Web Session & Live Messaging Gateway</p>
                                </div>
                            </div>

                            {{-- Device Counter & Add Button --}}
                            <div class="flex items-center gap-2.5">
                                <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-gray-50/90 border border-gray-200/90 text-xs text-gray-600 shadow-2xs">
                                    <svg class="w-3.5 h-3.5 text-[#00A884]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                                    </svg>
                                    <span class="font-bold text-gray-800">{{ $allowedDevicesCount }} of {{ $maxDevicesLimit }}</span>
                                    <span class="text-gray-500">{{ Str::plural('Device', $maxDevicesLimit) }}</span>
                                </div>

                                @php
                                    $canAddSlot = $canAddSlot ?? false;
                                    $unconnectedSlot = $unconnectedSlot ?? null;
                                    $unconnectedLabel = $unconnectedSlot === 1 ? 'Device #1 (Primary)' : 'Device #' . $unconnectedSlot;
                                @endphp

                                @if ($allowedDevicesCount < $maxDevicesLimit)
                                    @if ($canAddSlot)
                                        <button wire:click="addDeviceSlot"
                                                wire:loading.attr="disabled"
                                                type="button"
                                                class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-[#00A884] hover:bg-[#008f6f] text-white text-xs font-semibold shadow-xs hover:shadow transition-all cursor-pointer active:scale-95">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                                            </svg>
                                            <span>Add Device</span>
                                        </button>
                                    @else
                                        <div class="relative group">
                                            <button wire:click="addDeviceSlot"
                                                    type="button"
                                                    class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-gray-100 text-gray-400 hover:text-gray-600 hover:bg-gray-200/70 text-xs font-semibold border border-gray-200 cursor-pointer transition-all"
                                                    title="Connect {{ $unconnectedLabel }} first to unlock Slot #{{ $allowedDevicesCount + 1 }}">
                                                <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                                </svg>
                                                <span>Add Device</span>
                                            </button>
                                            <div class="absolute right-0 top-full mt-1.5 hidden group-hover:flex items-center gap-1.5 px-2.5 py-1.5 bg-gray-900 text-white text-[11px] font-medium rounded-lg shadow-lg whitespace-nowrap z-20 pointer-events-none">
                                                <span>Connect {{ $unconnectedLabel }} first to unlock Slot #{{ $allowedDevicesCount + 1 }}</span>
                                            </div>
                                        </div>
                                    @endif
                                @else
                                    <span class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-gray-100 text-gray-500 text-xs font-semibold border border-gray-200">
                                        <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                        </svg>
                                        <span>Max ({{ $maxDevicesLimit }}/{{ $maxDevicesLimit }})</span>
                                    </span>
                                @endif
                            </div>
                        </div>

                        {{-- Card Body --}}
                        <div class="p-5 space-y-5">
                            
                            @foreach ($deviceSlots as $slotNum => $slot)
                                @php
                                    $isSlotConnected = ($slot['status'] ?? '') === 'connected';
                                    $isSlotPendingQr = ($slotQrPending[$slotNum] ?? false) && !$isSlotConnected;
                                    $slotQrImg      = $slotQrImages[$slotNum] ?? null;
                                    $slotErr        = $slotQrErrors[$slotNum] ?? null;
                                    $slotPhone      = $slot['phone_number'] ?? null;
                                    $slotName       = $slot['display_name'] ?? null;
                                    $slotAvatar     = $slot['avatar_url'] ?? null;
                                    $qrTimestamp    = $slotQrGeneratedAt[$slotNum] ?? 0;
                                    $autoCount      = $slotQrAutoRefreshCount[$slotNum] ?? 0;
                                    $isAutoPaused   = $autoCount >= 8;
                                    if ($slotNum === 1) {
                                        $slotPhone  = $slotPhone ?: $effectivePhone;
                                        $slotName   = $slotName ?: $effectiveName;
                                        if (!$slotAvatar && $slotPhone && $slotPhone === $effectivePhone) {
                                            $slotAvatar = $effectiveAvatar;
                                        }
                                    }
                                @endphp

                                <div class="rounded-2xl border {{ $isSlotConnected ? 'border-emerald-500/30 bg-white shadow-xs' : 'border-gray-200 bg-gray-50/50' }} p-4 transition-all"
                                     wire:key="device-slot-{{ $slotNum }}">

                                    {{-- Slot Header Bar --}}
                                    <div class="flex items-center justify-between pb-3 border-b border-gray-100 mb-3.5">
                                        <div class="flex items-center gap-2">
                                            <span class="px-2.5 py-0.5 rounded-md text-[11px] font-bold {{ $slotNum === 1 ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-blue-100 text-blue-800 border border-blue-200' }}">
                                                Slot #{{ $slotNum }}{{ $slotNum === 1 ? ' • Primary' : '' }}
                                            </span>
                                            <span class="text-xs font-semibold text-gray-700">
                                                {{ $slot['label'] ?? "Device #{$slotNum}" }}
                                            </span>
                                        </div>

                                        <div class="flex items-center gap-2">
                                            @if ($isTrialExp)
                                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800 border border-rose-300 flex items-center gap-1.5 shadow-2xs">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                                                    Trial Expired · Disconnected
                                                </span>
                                            @elseif ($isSlotConnected)
                                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 flex items-center gap-1.5 shadow-2xs">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-[#00A884] animate-pulse"></span>
                                                    Connected
                                                </span>
                                            @elseif ($isSlotPendingQr)
                                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800 flex items-center gap-1.5 shadow-2xs">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                                    Waiting for QR Scan
                                                </span>
                                            @else
                                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-gray-200 text-gray-600">
                                                    Not Connected
                                                </span>
                                            @endif

                                            @if ($slotNum > 1)
                                                <button wire:click="removeDeviceSlot({{ $slotNum }})"
                                                        wire:confirm="Remove Device Slot #{{ $slotNum }}? Any active connection for this slot will be disconnected."
                                                        wire:loading.attr="disabled"
                                                        type="button"
                                                        title="Remove Slot #{{ $slotNum }}"
                                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-medium text-gray-400 hover:text-red-600 hover:bg-red-50 border border-transparent hover:border-red-200 transition-colors cursor-pointer ml-1">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                    </svg>
                                                    <span>Remove</span>
                                                </button>
                                            @endif
                                        </div>
                                    </div>

                                    {{-- ── CASE 0: TRIAL EXPIRED — UPGRADE REQUIRED FOR MAIN & SECONDARY ACCOUNTS ── --}}
                                    @if ($isTrialExp)
                                        <div class="p-4 rounded-xl bg-gradient-to-r from-rose-50/70 via-amber-50/40 to-white border border-rose-200/90 flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-2xs">
                                            <div class="flex items-start sm:items-center gap-3.5">
                                                <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-amber-500 to-rose-600 text-white flex items-center justify-center shrink-0 shadow-sm">
                                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                                    </svg>
                                                </div>
                                                <div class="space-y-1">
                                                    <div class="flex items-center gap-2 flex-wrap">
                                                        <h4 class="text-sm font-extrabold text-gray-900 leading-tight">
                                                            {{ $slotNum === 1 ? 'Primary WhatsApp Number (Main Account)' : "Secondary WhatsApp Number (Slot #{$slotNum})" }}
                                                        </h4>
                                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-300">
                                                            14-DAY LIMIT REACHED
                                                        </span>
                                                    </div>
                                                    <p class="text-xs text-gray-600">
                                                        Your 14-day free registration trial has expired. WhatsApp session has been automatically disconnected and logged out.
                                                    </p>
                                                </div>
                                            </div>

                                            <button type="button"
                                                @click="$dispatch('open-upgrade-modal')"
                                                onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
                                                class="inline-flex items-center gap-2 px-5 py-2.5 bg-gradient-to-r from-emerald-600 via-[#00A884] to-teal-700 hover:from-emerald-700 hover:to-teal-800 text-white text-xs font-extrabold rounded-xl shadow-md shadow-emerald-600/30 transition-all cursor-pointer shrink-0 hover:scale-[1.02] active:scale-95">
                                                <svg class="w-4 h-4 text-amber-300" fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                                                <span>Upgrade Plan to Connect {{ $slotNum === 1 ? 'Main Account' : "Slot #{$slotNum}" }}</span>
                                            </button>
                                        </div>

                                    {{-- ── CASE 1: SLOT IS CONNECTED ── --}}
                                    @elseif ($isSlotConnected)
                                        <div class="p-3 sm:p-4 rounded-xl bg-gradient-to-br from-emerald-500/10 via-teal-500/5 to-emerald-500/15 border border-emerald-500/20 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                            <div class="flex items-center gap-3.5">
                                                <div class="relative shrink-0">
                                                    @if ($slotAvatar)
                                                        <div class="w-12 h-12 rounded-xl overflow-hidden ring-2 ring-emerald-500/30 shadow-xs bg-white shrink-0">
                                                            <img src="{{ $slotAvatar }}"
                                                                 alt="{{ $slotName ?? $slotPhone }}"
                                                                 class="w-full h-full object-cover"
                                                                 onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';" />
                                                            <div class="w-full h-full bg-gradient-to-br from-[#00A884] to-[#008f6f] text-white hidden items-center justify-center font-bold text-lg select-none">
                                                                {{ strtoupper(substr($slotName ?? $slotPhone ?? 'W', 0, 1)) }}
                                                            </div>
                                                        </div>
                                                    @else
                                                        <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-[#00A884] to-[#008f6f] text-white flex items-center justify-center font-bold text-lg shadow-xs shrink-0 select-none">
                                                            {{ strtoupper(substr($slotName ?? $slotPhone ?? 'W', 0, 1)) }}
                                                        </div>
                                                    @endif
                                                    <span class="absolute -bottom-1 -right-1 w-3.5 h-3.5 rounded-full bg-emerald-500 border-2 border-white flex items-center justify-center shadow-2xs">
                                                        <svg class="w-2 h-2 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                                    </span>
                                                </div>

                                                <div>
                                                    <div class="flex items-center gap-2 flex-wrap">
                                                        <span class="text-base font-extrabold text-gray-900 leading-tight">
                                                            {{ $slotName ?: 'WhatsApp Account' }}
                                                        </span>
                                                        @if ($slotPhone)
                                                            <span class="text-xs px-2 py-0.5 rounded-full bg-emerald-100 font-mono font-bold text-emerald-800 border border-emerald-200">
                                                                +{{ $slotPhone }}
                                                            </span>
                                                        @endif
                                                    </div>
                                                    <div class="flex items-center gap-2 text-[11px] text-emerald-800 font-medium mt-0.5">
                                                        <span class="inline-flex items-center gap-1">
                                                            <span class="w-1.5 h-1.5 rounded-full bg-[#00A884]"></span>
                                                            Gateway Active
                                                        </span>
                                                        <span class="text-gray-300">•</span>
                                                        <span>Slot ID: {{ substr($slot['device_id'] ?? 'auto', 0, 12) }}...</span>
                                                    </div>
                                                </div>
                                            </div>

                                            {{-- Slot Actions --}}
                                            <div class="flex items-center gap-2 shrink-0">
                                                <button wire:click="syncSlot({{ $slotNum }})"
                                                    wire:loading.attr="disabled"
                                                    class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-white text-gray-700 hover:text-gray-900 border border-gray-200 shadow-2xs hover:border-gray-300 transition-all cursor-pointer flex items-center gap-1.5">
                                                    <svg wire:loading.remove wire:target="syncSlot({{ $slotNum }})" class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                                    </svg>
                                                    <svg wire:loading wire:target="syncSlot({{ $slotNum }})" class="w-3.5 h-3.5 animate-spin text-[#00A884]" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                                                    <span>Sync</span>
                                                </button>

                                                <button type="button"
                                                    wire:click="disconnectSlot({{ $slotNum }})"
                                                    wire:confirm="Are you sure you want to disconnect Device Slot #{{ $slotNum }}?"
                                                    wire:loading.attr="disabled"
                                                    class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-white text-red-600 hover:bg-red-50 hover:text-red-700 border border-red-200 shadow-2xs transition-all cursor-pointer flex items-center gap-1.5">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                                                    </svg>
                                                    <span>Disconnect</span>
                                                </button>
                                            </div>
                                        </div>

                                    {{-- ── CASE 2: SCANNING QR ACTIVE FOR THIS SLOT ── --}}
                                    @elseif ($isSlotPendingQr)
                                        <div class="p-4 bg-gradient-to-br from-emerald-50/30 via-white to-gray-50 rounded-xl border-2 border-emerald-500/40"
                                            wire:key="slot-qr-panel-{{ $slotNum }}-{{ $qrTimestamp }}"
                                            x-data="{
                                                pollTimer: null,
                                                qrAgeTimer: null,
                                                qrAge: 0,
                                                maxAge: 30,
                                                isExpired: false,
                                                isConnected: false,
                                                startTime: null,
                                                init() {
                                                    this.clearTimers();
                                                    this.qrAge = 0;
                                                    this.isExpired = false;
                                                    this.isConnected = false;
                                                    this.startTime = Date.now();

                                                    // Start polling loop
                                                    this.scheduleNextPoll(1500);

                                                    // Accurate 1-second countdown using clock time
                                                    this.qrAgeTimer = setInterval(() => {
                                                        if (!this.$el || !this.$el.isConnected || this.isConnected) {
                                                            this.clearTimers();
                                                            return;
                                                        }
                                                        const elapsed = Math.floor((Date.now() - this.startTime) / 1000);
                                                        this.qrAge = Math.min(this.maxAge, Math.max(0, elapsed));
                                                        if (this.qrAge >= this.maxAge) {
                                                            this.handleExpiry();
                                                        }
                                                    }, 500);
                                                },
                                                clearTimers() {
                                                    if (this.pollTimer) {
                                                        clearTimeout(this.pollTimer);
                                                        this.pollTimer = null;
                                                    }
                                                    if (this.qrAgeTimer) {
                                                        clearInterval(this.qrAgeTimer);
                                                        this.qrAgeTimer = null;
                                                    }
                                                },
                                                scheduleNextPoll(delay) {
                                                    if (this.pollTimer) clearTimeout(this.pollTimer);
                                                    this.pollTimer = setTimeout(async () => {
                                                        if (!this.$el || !this.$el.isConnected || this.isConnected || this.isExpired) {
                                                            this.clearTimers();
                                                            return;
                                                        }

                                                        try {
                                                            const connected = await $wire.pollSlotStatus({{ $slotNum }});
                                                            if (connected) {
                                                                this.isConnected = true;
                                                                this.clearTimers();
                                                                return;
                                                            }
                                                        } catch (err) {
                                                            // Network or Livewire abort
                                                        }

                                                        if (this.$el && this.$el.isConnected && !this.isConnected && !this.isExpired) {
                                                            this.scheduleNextPoll(1500);
                                                        }
                                                    }, delay);
                                                },
                                                handleExpiry() {
                                                    if (this.isExpired || this.isConnected) return;
                                                    this.isExpired = true;
                                                    this.clearTimers();
                                                    @if (!$isAutoPaused)
                                                        $wire.autoRefreshSlotQr({{ $slotNum }});
                                                    @endif
                                                }
                                            }">

                                            <div class="flex flex-col sm:flex-row items-center gap-5">
                                                {{-- QR Container --}}
                                                <div class="flex flex-col items-center bg-white p-3 rounded-xl border border-gray-200 shadow-xs shrink-0 relative">
                                                    <div class="w-48 h-48 flex items-center justify-center relative overflow-hidden bg-white rounded-lg">
                                                        {{-- Loading State Spinner --}}
                                                        <div wire:loading wire:target="generateQrForSlot({{ $slotNum }}), autoRefreshSlotQr({{ $slotNum }})" class="absolute inset-0 bg-white/95 flex flex-col items-center justify-center gap-2 z-20">
                                                            <svg class="w-7 h-7 text-[#00A884] animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                                                            <span class="text-xs font-semibold text-gray-800">Refreshing QR Code...</span>
                                                        </div>

                                                        {{-- Paused / Timeout Overlay (Only when auto-refresh is paused) --}}
                                                        <div x-show="qrAge >= maxAge && {{ $isAutoPaused ? 'true' : 'false' }}" x-cloak class="absolute inset-0 bg-white/95 backdrop-blur-2xs flex flex-col items-center justify-center p-3 text-center z-10 transition-opacity">
                                                            <div class="w-9 h-9 rounded-full bg-gray-100 text-gray-600 flex items-center justify-center mb-1.5 shadow-2xs">
                                                                <svg class="w-5 h-5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                                                </svg>
                                                            </div>
                                                            <p class="text-xs font-bold text-gray-900">QR Code Timed Out</p>
                                                            <p class="text-[11px] text-gray-500 mt-0.5 mb-2.5">
                                                                Click below when you are ready to scan
                                                            </p>
                                                            <button type="button"
                                                                wire:click="generateQrForSlot({{ $slotNum }})"
                                                                wire:loading.attr="disabled"
                                                                class="px-3 py-1.5 bg-[#00A884] hover:bg-[#008f6f] text-white text-[11px] font-semibold rounded-lg shadow-xs flex items-center gap-1.5 cursor-pointer">
                                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                                                <span>Get New QR Code</span>
                                                            </button>
                                                        </div>

                                                        @if ($slotErr)
                                                            <div class="p-2 text-center text-xs text-red-600">
                                                                <p class="font-bold">Failed to load QR</p>
                                                                <p class="text-[10px] mt-1">{{ $slotErr }}</p>
                                                                <button type="button" wire:click="generateQrForSlot({{ $slotNum }})" class="mt-2 px-2.5 py-1 text-[11px] bg-red-100 text-red-800 rounded font-semibold">Retry</button>
                                                            </div>
                                                        @elseif ($slotQrImg && $slotQrImg !== '__raw__')
                                                            <img src="{{ $slotQrImg }}" alt="Scan QR Code" class="w-full h-full object-contain p-1" />
                                                        @else
                                                            <div class="text-xs text-gray-500 flex flex-col items-center gap-2">
                                                                <svg class="w-6 h-6 animate-spin text-[#00A884]" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                                                                <span>Generating QR Session...</span>
                                                            </div>
                                                        @endif
                                                    </div>

                                                    {{-- Live Freshness Countdown Timer --}}
                                                    <div class="mt-2.5 w-full text-center">
                                                        <div class="flex items-center justify-between text-[11px] mb-1">
                                                            <span class="font-medium flex items-center gap-1.5 text-gray-600">
                                                                <span class="w-1.5 h-1.5 rounded-full"
                                                                      :class="qrAge < maxAge ? 'bg-[#00A884] animate-pulse' : 'bg-gray-400'"></span>
                                                                <span x-text="qrAge < maxAge ? 'Ready to Scan' : 'Updating Code...'"></span>
                                                            </span>
                                                            <span class="font-mono text-gray-700 font-semibold text-[11px]" x-text="Math.max(0, maxAge - qrAge) + 's left'"></span>
                                                        </div>
                                                        <div class="w-full bg-gray-100 rounded-full h-1.5 overflow-hidden">
                                                            <div class="h-1.5 rounded-full bg-[#00A884] transition-all duration-500 ease-linear"
                                                                 :style="'width: ' + Math.min(100, Math.max(0, 100 - (qrAge / maxAge * 100))) + '%'"></div>
                                                        </div>
                                                        <div class="mt-1 text-[10.5px]">
                                                            <div x-show="qrAge < maxAge" class="text-gray-500">
                                                                Auto-refreshes in <span class="font-semibold text-gray-700" x-text="Math.max(0, maxAge - qrAge)"></span>s
                                                            </div>
                                                            <div x-show="qrAge >= maxAge" class="text-gray-500 flex items-center justify-center gap-1">
                                                                <svg class="w-3 h-3 text-[#00A884] animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                                                                <span>
                                                                    @if ($isAutoPaused)
                                                                        Session timed out. Click "Refresh QR" below.
                                                                    @else
                                                                        Generating fresh QR code...
                                                                    @endif
                                                                </span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                {{-- QR Guide Steps --}}
                                                <div class="flex-1 space-y-2.5">
                                                    <div class="flex items-center gap-2">
                                                        <span class="text-xs font-bold uppercase tracking-wider text-[#00A884]">Pairing Slot #{{ $slotNum }}</span>
                                                        <span class="text-[10px] font-mono bg-white px-2 py-0.5 rounded border border-gray-200 text-gray-600 flex items-center gap-1.5 shadow-2xs">
                                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                                            <span>Awaiting Scan...</span>
                                                        </span>
                                                    </div>
                                                    <h3 class="text-sm font-bold text-gray-900">Scan this QR Code with WhatsApp Phone #{{ $slotNum }}</h3>
                                                    <ol class="text-xs text-gray-600 space-y-1 list-decimal list-inside">
                                                        <li>Open WhatsApp on the <strong>{{ $slotNum === 1 ? '1st' : ($slotNum === 2 ? '2nd' : '3rd') }} phone</strong></li>
                                                        <li>Go to <strong>Settings</strong> / <strong>Menu (⋮)</strong> &rarr; <strong>Linked Devices</strong></li>
                                                        <li>Tap <strong>Link a device</strong> and point camera here</li>
                                                    </ol>

                                                    {{-- Troubleshooting note for "Try again later" --}}
                                                    <div class="p-2 bg-blue-50/70 border border-blue-200/60 rounded-lg text-[11px] text-blue-900 leading-tight">
                                                        <div class="font-bold flex items-center gap-1 text-blue-800">
                                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                            <span>If phone shows "Try again later":</span>
                                                        </div>
                                                        <ul class="list-disc list-inside mt-1 space-y-0.5 text-blue-800/90 text-[10.5px]">
                                                            <li>Scan within <strong>30 seconds</strong> while the code is active.</li>
                                                            <li>Phone must have fewer than 4 linked devices in WhatsApp Settings &rarr; Linked Devices.</li>
                                                            <li>Ensure this is your <strong>second phone</strong> (not the same number already in Slot 1).</li>
                                                        </ul>
                                                    </div>

                                                    <div class="pt-1 flex items-center gap-2">
                                                        <button wire:click="generateQrForSlot({{ $slotNum }})"
                                                            wire:loading.attr="disabled"
                                                            class="text-xs px-3 py-1.5 rounded-xl bg-[#00A884] hover:bg-[#075E54] text-white font-semibold shadow-2xs cursor-pointer flex items-center gap-1.5">
                                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                                            <span>Refresh QR</span>
                                                        </button>
                                                        <button wire:click="pollSlotStatus({{ $slotNum }})"
                                                            wire:loading.attr="disabled"
                                                            class="text-xs px-3 py-1.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 font-semibold cursor-pointer">
                                                            <span>Check Status</span>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                    {{-- ── CASE 3: DISCONNECTED / READY TO CONNECT ── --}}
                                    @else
                                        <div class="p-3.5 rounded-xl bg-white border border-gray-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-2xs">
                                            <div class="space-y-0.5">
                                                <h4 class="text-xs font-bold text-gray-800">
                                                    {{ $slotNum === 1 ? 'Primary WhatsApp Number' : "Connect 2nd/Secondary WhatsApp Number" }}
                                                </h4>
                                                <p class="text-[11px] text-gray-500">
                                                    {{ $slotNum === 1 ? 'Main WhatsApp account for messages and client routing.' : "Connect phone #{$slotNum} to run parallel messaging without conflicts." }}
                                                </p>
                                            </div>

                                            @if ($isTrialExp)
                                                <button type="button"
                                                    @click="$dispatch('open-upgrade-modal')"
                                                    onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
                                                    class="inline-flex items-center gap-1.5 px-4 py-2 bg-gradient-to-r from-amber-500 to-rose-600 hover:from-amber-600 hover:to-rose-700 text-white text-xs font-bold rounded-xl shadow-xs transition-all cursor-pointer shrink-0 hover:scale-[1.02] active:scale-95">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                                    </svg>
                                                    <span>Upgrade Plan to Connect</span>
                                                </button>
                                            @else
                                                <button wire:click="generateQrForSlot({{ $slotNum }})"
                                                    wire:loading.attr="disabled"
                                                    class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#00A884] hover:bg-[#075E54] active:scale-[0.98] text-white text-xs font-bold rounded-xl shadow-xs transition-all cursor-pointer shrink-0 disabled:opacity-50">
                                                    <svg wire:loading.remove wire:target="generateQrForSlot({{ $slotNum }})" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                                                    </svg>
                                                    <svg wire:loading wire:target="generateQrForSlot({{ $slotNum }})" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                                                    <span wire:loading.remove wire:target="generateQrForSlot({{ $slotNum }})">
                                                        Connect Device #{{ $slotNum }} (Scan QR)
                                                    </span>
                                                    <span wire:loading wire:target="generateQrForSlot({{ $slotNum }})">
                                                        Generating QR...
                                                    </span>
                                                </button>
                                            @endif
                                        </div>
                                    @endif

                                    {{-- Slot Error Banner --}}
                                    @if ($slotErr && !$isSlotPendingQr)
                                        <div class="mt-2.5 rounded-lg bg-red-50 border border-red-200 p-2.5 text-xs text-red-700 flex items-start gap-2">
                                            <svg class="w-4 h-4 text-red-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            <div class="flex-1">
                                                <strong>Error for Slot #{{ $slotNum }}:</strong> {{ $slotErr }}
                                                <button wire:click="generateQrForSlot({{ $slotNum }})" wire:loading.attr="disabled" class="underline font-bold ml-1 text-red-800 hover:text-red-900 inline-flex items-center gap-1 cursor-pointer">
                                                    <span wire:loading.remove wire:target="generateQrForSlot({{ $slotNum }})">Retry</span>
                                                    <span wire:loading wire:target="generateQrForSlot({{ $slotNum }})">Connecting...</span>
                                                </button>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        {{-- Highlights Footer --}}
                        <div class="px-5 py-3 bg-gray-50/70 border-t border-gray-100 flex items-center justify-between text-[11px] text-gray-500 gap-2 flex-wrap rounded-b-2xl">
                            <span class="flex items-center gap-1.5 font-medium text-gray-600">
                                <svg class="w-3.5 h-3.5 text-[#00A884] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                Phone doesn't need to stay 24/7 online
                            </span>
                            <span class="flex items-center gap-1.5 font-medium text-gray-600">
                                <svg class="w-3.5 h-3.5 text-[#00A884] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                No Meta API fees
                            </span>
                            <span class="flex items-center gap-1.5 font-medium text-gray-600">
                                <svg class="w-3.5 h-3.5 text-[#00A884] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                End-to-End Encrypted
                            </span>
                        </div>
                    </div>

                    {{-- ── CARD 2: PRIVACY, SECURITY & TEAM ACCESS ── --}}
                    <div class="bg-white rounded-2xl border border-gray-200/90 shadow-sm overflow-hidden relative z-10"
                         x-data="{
                             privacyModalOpen: false,
                             modalType: '',
                             openConfirm(type) {
                                 this.modalType = type;
                                 this.privacyModalOpen = true;
                             },
                             confirmAction() {
                                 this.privacyModalOpen = false;
                                 if (this.modalType.startsWith('hide_numbers')) {
                                     $wire.toggleHideNumbers();
                                 } else if (this.modalType.startsWith('show_inquiries')) {
                                     $wire.toggleShowInquiries();
                                 }
                             }
                         }">
                        
                        {{-- Header --}}
                        <div class="px-5 py-4 border-b border-gray-100 bg-gradient-to-r from-indigo-50/40 via-white to-transparent flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 rounded-xl bg-indigo-500/10 text-indigo-600 flex items-center justify-center shrink-0 border border-indigo-500/20 shadow-2xs">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0110 0v4"/>
                                    </svg>
                                </div>
                                <div>
                                    <h2 class="text-base font-bold text-gray-900 leading-tight">Privacy & Team Access</h2>
                                    <p class="text-xs text-gray-500 mt-0.5">Data Masking Rules and Teammate Permissions</p>
                                </div>
                            </div>
                        </div>

                        {{-- Body --}}
                        <div class="p-5 space-y-4">
                            
                            {{-- Toggle 1: Hide Customer Phone Numbers --}}
                            <div class="flex items-start justify-between p-3.5 bg-gray-50/80 hover:bg-gray-50 rounded-xl border border-gray-200/80 gap-3 transition-colors">
                                <div class="flex-1 pr-2">
                                    <div class="flex items-center gap-2">
                                        <h3 class="text-xs font-bold text-gray-900">Hide Customer Phone Numbers</h3>
                                        <span class="text-[9px] uppercase font-bold px-1.5 py-0.5 rounded bg-blue-100 text-blue-800 border border-blue-200/60">Privacy</span>
                                    </div>
                                    <p class="text-[11px] text-gray-500 mt-0.5 leading-relaxed">
                                        Masks phone numbers for team agents (e.g., <code class="font-mono bg-white px-1 py-0.5 rounded border border-gray-200">+91 98*****330</code>). Raw numbers visible only to Super Admins.
                                    </p>
                                </div>
                                <div class="shrink-0 pt-0.5">
                                    <button type="button"
                                            role="switch"
                                            :aria-checked="@js($hideNumbersFromTeammates)"
                                            @click="openConfirm(@js($hideNumbersFromTeammates) ? 'hide_numbers_off' : 'hide_numbers_on')"
                                            class="wbc-toggle-track focus:outline-none focus:ring-2 focus:ring-[#00A884] focus:ring-offset-2 {{ $hideNumbersFromTeammates ? 'is-active' : 'is-inactive' }}"
                                            style="background-color: {{ $hideNumbersFromTeammates ? '#00A884' : '#E5E7EB' }} !important;">
                                        <span class="sr-only">Toggle Hide Customer Phone Numbers</span>
                                        <span class="wbc-toggle-knob {{ $hideNumbersFromTeammates ? 'is-active' : '' }}"
                                              style="transform: translateX({{ $hideNumbersFromTeammates ? '20px' : '0px' }}) !important;"></span>
                                    </button>
                                </div>
                            </div>

                            {{-- Toggle 2: Show New Messages to Team --}}
                            <div class="flex items-start justify-between p-3.5 bg-gray-50/80 hover:bg-gray-50 rounded-xl border border-gray-200/80 gap-3 transition-colors">
                                <div class="flex-1 pr-2">
                                    <div class="flex items-center gap-2">
                                        <h3 class="text-xs font-bold text-gray-900">Show New Inquiries to Team</h3>
                                        <span class="text-[9px] uppercase font-bold px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 border border-amber-200/60">Inbox</span>
                                    </div>
                                    <p class="text-[11px] text-gray-500 mt-0.5 leading-relaxed">
                                        When enabled, new unassigned conversations appear for all agents immediately. When off, only Super Admins can see them until assigned.
                                    </p>
                                </div>
                                <div class="shrink-0 pt-0.5">
                                    <button type="button"
                                            role="switch"
                                            :aria-checked="@js($showNewMessagesToTeam)"
                                            @click="openConfirm(@js($showNewMessagesToTeam) ? 'show_inquiries_off' : 'show_inquiries_on')"
                                            class="wbc-toggle-track focus:outline-none focus:ring-2 focus:ring-[#00A884] focus:ring-offset-2 {{ $showNewMessagesToTeam ? 'is-active' : 'is-inactive' }}"
                                            style="background-color: {{ $showNewMessagesToTeam ? '#00A884' : '#E5E7EB' }} !important;">
                                        <span class="sr-only">Toggle Show New Inquiries to Team</span>
                                        <span class="wbc-toggle-knob {{ $showNewMessagesToTeam ? 'is-active' : '' }}"
                                              style="transform: translateX({{ $showNewMessagesToTeam ? '20px' : '0px' }}) !important;"></span>
                                    </button>
                                </div>
                            </div>

                        </div>

                        {{-- Privacy & Team Access Confirmation Modal --}}
                        <template x-teleport="body">
                            <div x-show="privacyModalOpen"
                                 x-transition:enter="transition ease-out duration-200"
                                 x-transition:enter-start="opacity-0"
                                 x-transition:enter-end="opacity-100"
                                 x-transition:leave="transition ease-in duration-150"
                                 x-transition:leave-start="opacity-100"
                                 x-transition:leave-end="opacity-0"
                                 @keydown.escape.window="privacyModalOpen = false"
                                 x-cloak
                                 class="fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">

                                <div @click.outside="privacyModalOpen = false"
                                     class="bg-white rounded-3xl shadow-2xl max-w-md w-full p-6 text-gray-900 border border-gray-150 relative transform transition-all animate-in fade-in zoom-in-95">

                                    {{-- Close Button --}}
                                    <button type="button"
                                            @click="privacyModalOpen = false"
                                            class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 p-1.5 rounded-full hover:bg-gray-100 transition-colors cursor-pointer">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                        </svg>
                                    </button>

                                    {{-- Header with Dynamic Icon --}}
                                    <div class="flex items-start gap-4">
                                        {{-- Icon for Hiding Numbers (ON) --}}
                                        <template x-if="modalType === 'hide_numbers_on'">
                                            <div class="w-12 h-12 rounded-2xl bg-indigo-50 border border-indigo-100 text-indigo-600 flex items-center justify-center shrink-0 shadow-xs">
                                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                                                    <rect x="9" y="11" width="6" height="5" rx="1"/><path d="M10 11V9a2 2 0 114 0v2"/>
                                                </svg>
                                            </div>
                                        </template>

                                        {{-- Icon for Unhiding Numbers (OFF) --}}
                                        <template x-if="modalType === 'hide_numbers_off'">
                                            <div class="w-12 h-12 rounded-2xl bg-amber-50 border border-amber-100 text-amber-600 flex items-center justify-center shrink-0 shadow-xs">
                                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                                </svg>
                                            </div>
                                        </template>

                                        {{-- Icon for Inquiries ON --}}
                                        <template x-if="modalType === 'show_inquiries_on'">
                                            <div class="w-12 h-12 rounded-2xl bg-emerald-50 border border-emerald-100 text-[#00A884] flex items-center justify-center shrink-0 shadow-xs">
                                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                                                </svg>
                                            </div>
                                        </template>

                                        {{-- Icon for Inquiries OFF --}}
                                        <template x-if="modalType === 'show_inquiries_off'">
                                            <div class="w-12 h-12 rounded-2xl bg-amber-50 border border-amber-100 text-amber-600 flex items-center justify-center shrink-0 shadow-xs">
                                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                                </svg>
                                            </div>
                                        </template>

                                        <div class="flex-1 pr-6">
                                            <div class="flex items-center gap-2">
                                                <template x-if="modalType.startsWith('hide_numbers')">
                                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700 uppercase tracking-wider">Privacy & Security</span>
                                                </template>
                                                <template x-if="modalType.startsWith('show_inquiries')">
                                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 uppercase tracking-wider">Team Inbox Rule</span>
                                                </template>
                                            </div>

                                            {{-- Title --}}
                                            <h3 class="text-base font-bold text-gray-900 mt-1 leading-snug">
                                                <span x-show="modalType === 'hide_numbers_on'">Hide Customer Phone Numbers?</span>
                                                <span x-show="modalType === 'hide_numbers_off'">Unhide Customer Phone Numbers?</span>
                                                <span x-show="modalType === 'show_inquiries_on'">Show New Inquiries to All Agents?</span>
                                                <span x-show="modalType === 'show_inquiries_off'">Restrict New Inquiries to Super Admin?</span>
                                            </h3>
                                            <p class="text-xs text-gray-500 mt-0.5">Are you sure you want to change this permission?</p>
                                        </div>
                                    </div>

                                    {{-- Feature Breakdown Box (What this does) --}}
                                    <div class="mt-4 p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2.5">
                                        
                                        {{-- Points for Hiding Numbers (ON) --}}
                                        <template x-if="modalType === 'hide_numbers_on'">
                                            <div class="space-y-2.5">
                                                <div class="flex items-start gap-2.5 text-xs text-gray-700 leading-relaxed">
                                                    <div class="w-5 h-5 rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center shrink-0 mt-0.5">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                                                    </div>
                                                    <div>
                                                        <strong class="font-bold text-gray-900">Masked for Team Agents:</strong>
                                                        <span> Phone numbers are replaced with masked format (<code class="font-mono bg-white px-1 py-0.5 rounded border border-gray-200 text-indigo-700 font-semibold">+91 98*****330</code>) across inbox, chat list, contacts, and export files.</span>
                                                    </div>
                                                </div>
                                                <div class="flex items-start gap-2.5 text-xs text-gray-700 leading-relaxed">
                                                    <div class="w-5 h-5 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0 mt-0.5">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                                                    </div>
                                                    <div>
                                                        <strong class="font-bold text-gray-900">Client Data Leak Protection:</strong>
                                                        <span> Prevents employees from saving, copying, or exporting client contact lists to personal devices.</span>
                                                    </div>
                                                </div>
                                                <div class="flex items-start gap-2.5 text-xs text-gray-700 leading-relaxed">
                                                    <div class="w-5 h-5 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center shrink-0 mt-0.5">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                                                    </div>
                                                    <div>
                                                        <strong class="font-bold text-gray-900">Super Admin Access:</strong>
                                                        <span> Super Admins retain full, unhindered access to view and copy complete customer numbers at any time.</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </template>

                                        {{-- Points for Unhiding Numbers (OFF) --}}
                                        <template x-if="modalType === 'hide_numbers_off'">
                                            <div class="space-y-2.5">
                                                <div class="flex items-start gap-2.5 text-xs text-gray-700 leading-relaxed">
                                                    <div class="w-5 h-5 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center shrink-0 mt-0.5">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                                                    </div>
                                                    <div>
                                                        <strong class="font-bold text-gray-900">Full Visibility for All:</strong>
                                                        <span> All team members and agents will see full, unmasked customer phone numbers in conversations and contacts.</span>
                                                    </div>
                                                </div>
                                                <div class="flex items-start gap-2.5 text-xs text-gray-700 leading-relaxed">
                                                    <div class="w-5 h-5 rounded-full bg-slate-200 text-slate-700 flex items-center justify-center shrink-0 mt-0.5">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                                                    </div>
                                                    <div>
                                                        <strong class="font-bold text-gray-900">Export Unlocked:</strong>
                                                        <span> Export files downloaded by team agents will contain unmasked phone numbers.</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </template>

                                        {{-- Points for Inquiries (ON) --}}
                                        <template x-if="modalType === 'show_inquiries_on'">
                                            <div class="space-y-2.5">
                                                <div class="flex items-start gap-2.5 text-xs text-gray-700 leading-relaxed">
                                                    <div class="w-5 h-5 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0 mt-0.5">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                                                    </div>
                                                    <div>
                                                        <strong class="font-bold text-gray-900">Instant Team Visibility:</strong>
                                                        <span> Any new incoming message from new clients will immediately appear in all team agents' inbox feeds for faster replies.</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </template>

                                        {{-- Points for Inquiries (OFF) --}}
                                        <template x-if="modalType === 'show_inquiries_off'">
                                            <div class="space-y-2.5">
                                                <div class="flex items-start gap-2.5 text-xs text-gray-700 leading-relaxed">
                                                    <div class="w-5 h-5 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center shrink-0 mt-0.5">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                                                    </div>
                                                    <div>
                                                        <strong class="font-bold text-gray-900">Restricted to Super Admin:</strong>
                                                        <span> Unassigned new customer messages will only be seen by Super Admins until explicitly assigned to an agent.</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </template>

                                    </div>

                                    {{-- Action Buttons --}}
                                    <div class="mt-6 flex items-center justify-end gap-3 pt-2">
                                        <button type="button"
                                                @click="privacyModalOpen = false"
                                                class="px-4 py-2.5 rounded-xl border border-gray-300 text-gray-700 hover:bg-gray-50 text-xs font-bold transition-colors cursor-pointer">
                                            Cancel
                                        </button>

                                        <button type="button"
                                                @click="confirmAction()"
                                                :class="modalType.includes('off') ? 'bg-amber-600 hover:bg-amber-700' : 'bg-[#00A884] hover:bg-[#009677]'"
                                                class="px-5 py-2.5 rounded-xl text-white text-xs font-bold shadow-md transition-all cursor-pointer flex items-center gap-2 hover:scale-[1.02]">
                                            <span x-show="modalType === 'hide_numbers_on'">Yes, Hide Phone Numbers</span>
                                            <span x-show="modalType === 'hide_numbers_off'">Yes, Unhide Phone Numbers</span>
                                            <span x-show="modalType === 'show_inquiries_on'">Yes, Show to Team</span>
                                            <span x-show="modalType === 'show_inquiries_off'">Yes, Restrict Inquiries</span>
                                        </button>
                                    </div>

                                </div>
                            </div>
                        </template>

                    </div>

                    

                </div>

                {{-- ══════════════════════════════════════════════════════
                     RIGHT COLUMN: TIMEZONE & SYSTEM DIAGNOSTICS (Col 6)
                ══════════════════════════════════════════════════════ --}}
                <div class="settings-col space-y-6">

                    {{-- ── CARD 3: SYSTEM TIMEZONE & SCHEDULING ── --}}
                    <div class="bg-white rounded-2xl border border-gray-200/90 shadow-sm relative z-30">
                        
                        {{-- Header --}}
                        <div class="px-5 py-4 border-b border-gray-100 bg-gradient-to-r from-emerald-50/40 via-white to-transparent rounded-t-2xl flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 rounded-xl bg-emerald-500/10 text-[#00A884] flex items-center justify-center shrink-0 border border-[#00A884]/20 shadow-2xs">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                        <circle cx="12" cy="12" r="10"/><path d="M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/><path d="M2 12h20"/>
                                    </svg>
                                </div>
                                <div>
                                    <h2 class="text-base font-bold text-gray-900 leading-tight">System Timezone & Scheduling</h2>
                                    <p class="text-xs text-gray-500 mt-0.5">Company Master Clock & Message Dispatch Timers</p>
                                </div>
                            </div>

                            <button type="button"
                                x-data=""
                                @click="
                                    let detected = Intl.DateTimeFormat().resolvedOptions().timeZone;
                                    if (detected === 'Asia/Calcutta') detected = 'Asia/Kolkata';
                                    if (detected) {
                                        $dispatch('timezone-changed', detected);
                                        $wire.applyDetectedTimezone(detected);
                                    } else {
                                        alert('Could not detect browser timezone.');
                                    }
                                "
                                title="Auto-detect timezone from browser"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-emerald-50 text-[#00A884] border border-emerald-200 hover:bg-emerald-100 transition-all cursor-pointer shadow-2xs">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                <span>Auto-Detect</span>
                            </button>
                        </div>

                        {{-- Body --}}
                        <div class="p-5 space-y-4">
                            
                            {{-- Live Digital Clock Strip --}}
                            <div class="p-4 rounded-xl bg-gradient-to-r from-emerald-500/10 via-teal-500/5 to-blue-500/10 border border-emerald-500/20 flex items-center justify-between gap-3">
                                <div>
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-[#00A884]">Master Timezone</span>
                                        <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-white text-gray-800 border border-gray-200" x-text="offsetStr || '{{ \App\Helpers\TimezoneHelper::getGmtOffset($systemTimezone) }}'">
                                            {{ \App\Helpers\TimezoneHelper::getGmtOffset($systemTimezone) }}
                                        </span>
                                    </div>
                                    <div class="text-sm font-bold text-gray-900 mt-0.5 truncate max-w-[180px]" x-text="tz || '{{ $systemTimezone }}'">
                                        {{ $systemTimezone }}
                                    </div>
                                </div>

                                <div class="text-right shrink-0">
                                    <div class="text-lg font-black font-mono text-gray-900 tracking-tight" x-text="timeStr">
                                        {{ \Carbon\Carbon::now($systemTimezone)->format('h:i:s A') }}
                                    </div>
                                    <div class="text-[11px] text-gray-500 font-medium" x-text="dateStr">
                                        {{ \Carbon\Carbon::now($systemTimezone)->format('D, d M Y') }}
                                    </div>
                                </div>
                            </div>

                            {{-- Combobox --}}
                            <div class="space-y-1.5">
                                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    Select Master Timezone
                                </label>
                                <div class="w-full">
                                    @include('livewire.partials.timezone-select', ['wireModel' => 'systemTimezone', 'themeColor' => 'emerald'])
                                </div>
                                <p class="text-[11px] text-gray-400">All chat scheduling and broadcast timers will reference this timezone.</p>
                            </div>

                            {{-- Save Button --}}
                            <div class="pt-1 flex items-center gap-2.5">
                                <button type="button" wire:click="saveSystemTimezone"
                                    wire:loading.attr="disabled"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#00A884] hover:bg-[#075E54] active:scale-[0.98] text-white text-xs font-bold rounded-xl shadow-xs transition-all cursor-pointer disabled:opacity-50">
                                    <svg wire:loading.remove wire:target="saveSystemTimezone" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                    </svg>
                                    <svg wire:loading wire:target="saveSystemTimezone" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                                    <span>Save Timezone</span>
                                </button>

                                @if($timezoneSaved)
                                <span class="text-xs font-bold text-emerald-600 flex items-center gap-1 animate-fade-in">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    Saved!
                                </span>
                                @endif
                            </div>

                        </div>
                    </div>

                    {{-- ── CARD 4: AI SMART ASSISTANT (GEMINI & GROQ) ── --}}
                    @if(\App\Models\Setting::isAiEnabled())
                    <div class="bg-white rounded-2xl border border-gray-200/90 shadow-sm overflow-hidden relative">
                        {{-- Header --}}
                        <div class="px-5 py-4 border-b border-gray-100 bg-gradient-to-r from-emerald-50/40 via-white to-transparent flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 rounded-xl bg-[#00A884]/10 text-[#00A884] flex items-center justify-center shrink-0 border border-[#00A884]/20 shadow-2xs">
                                    <svg class="w-5 h-5 text-[#00A884]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456zM16.894 20.567L16.5 21.75l-.394-1.183a2.25 2.25 0 00-1.423-1.423L13.5 18.75l1.183-.394a2.25 2.25 0 001.423-1.423l.394-1.183.394 1.183a2.25 2.25 0 001.423 1.423l1.183.394-1.183.394a2.25 2.25 0 00-1.423 1.423z" />
                                    </svg>
                                </div>
                                <div>
                                    <h2 class="text-base font-bold text-gray-900 leading-tight">AI Smart Assistant</h2>
                                    <p class="text-xs text-gray-500 mt-0.5">Google Gemini & Groq APIs for Typing Autocomplete & Smart Reply Generation</p>
                                </div>
                            </div>
                        </div>

                        {{-- Body --}}
                        <div class="p-5 space-y-4">
                            <div class="space-y-4">

                                {{-- AI Mode / Engine Selector (3-Card Strategy with SVG Icons & Zero Emojis) --}}
                                <div>
                                    <label class="block text-xs font-bold text-gray-900 mb-2">AI Engine Strategy</label>
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                        {{-- Option 1: Hybrid --}}
                                        <button type="button"
                                            wire:click="$set('aiProvider', 'auto')"
                                            class="relative text-left p-3.5 rounded-xl transition-all duration-150 cursor-pointer select-none flex flex-col justify-between {{ $aiProvider === 'auto' ? 'bg-emerald-50/70 border-2 border-[#00A884] shadow-xs ring-1 ring-[#00A884]/20' : 'bg-white border border-gray-200/90 hover:border-gray-300 hover:bg-gray-50/50' }}">
                                            <div>
                                                <div class="flex items-center justify-between mb-2">
                                                    <div class="w-8 h-8 rounded-lg {{ $aiProvider === 'auto' ? 'bg-[#00A884] text-white' : 'bg-emerald-50 text-[#00A884]' }} flex items-center justify-center transition-colors shadow-2xs">
                                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                                        </svg>
                                                    </div>
                                                    @if($aiProvider === 'auto')
                                                    <span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-[#00A884] text-white shadow-2xs">
                                                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                        </svg>
                                                    </span>
                                                    @else
                                                    <span class="w-4 h-4 rounded-full border border-gray-300"></span>
                                                    @endif
                                                </div>
                                                <h4 class="text-xs font-bold text-gray-900">Hybrid Engine</h4>
                                                <p class="text-[11px] text-gray-600 mt-1 leading-snug font-normal">
                                                    Groq for instant typing autocomplete + Gemini for smart replies.
                                                </p>
                                            </div>
                                            <span class="mt-2.5 inline-block text-[10px] font-bold text-[#00A884]">Recommended</span>
                                        </button>

                                        {{-- Option 2: Google Gemini --}}
                                        <button type="button"
                                            wire:click="$set('aiProvider', 'gemini')"
                                            class="relative text-left p-3.5 rounded-xl transition-all duration-150 cursor-pointer select-none flex flex-col justify-between {{ $aiProvider === 'gemini' ? 'bg-emerald-50/70 border-2 border-[#00A884] shadow-xs ring-1 ring-[#00A884]/20' : 'bg-white border border-gray-200/90 hover:border-gray-300 hover:bg-gray-50/50' }}">
                                            <div>
                                                <div class="flex items-center justify-between mb-2">
                                                    <div class="w-8 h-8 rounded-lg {{ $aiProvider === 'gemini' ? 'bg-[#00A884] text-white' : 'bg-emerald-50 text-[#00A884]' }} flex items-center justify-center transition-colors shadow-2xs">
                                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456zM16.894 20.567L16.5 21.75l-.394-1.183a2.25 2.25 0 00-1.423-1.423L13.5 18.75l1.183-.394a2.25 2.25 0 001.423-1.423l.394-1.183.394 1.183a2.25 2.25 0 001.423 1.423l1.183.394-1.183.394a2.25 2.25 0 00-1.423 1.423z" />
                                                        </svg>
                                                    </div>
                                                    @if($aiProvider === 'gemini')
                                                    <span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-[#00A884] text-white shadow-2xs">
                                                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                        </svg>
                                                    </span>
                                                    @else
                                                    <span class="w-4 h-4 rounded-full border border-gray-300"></span>
                                                    @endif
                                                </div>
                                                <h4 class="text-xs font-bold text-gray-900">Google Gemini</h4>
                                                <p class="text-[11px] text-gray-600 mt-1 leading-snug font-normal">
                                                    Deep conversation understanding & high quality responses.
                                                </p>
                                            </div>
                                            <span class="mt-2.5 inline-block text-[10px] font-semibold text-gray-500">Context Focused</span>
                                        </button>

                                        {{-- Option 3: Groq Cloud --}}
                                        <button type="button"
                                            wire:click="$set('aiProvider', 'groq')"
                                            class="relative text-left p-3.5 rounded-xl transition-all duration-150 cursor-pointer select-none flex flex-col justify-between {{ $aiProvider === 'groq' ? 'bg-emerald-50/70 border-2 border-[#00A884] shadow-xs ring-1 ring-[#00A884]/20' : 'bg-white border border-gray-200/90 hover:border-gray-300 hover:bg-gray-50/50' }}">
                                            <div>
                                                <div class="flex items-center justify-between mb-2">
                                                    <div class="w-8 h-8 rounded-lg {{ $aiProvider === 'groq' ? 'bg-[#00A884] text-white' : 'bg-emerald-50 text-[#00A884]' }} flex items-center justify-center transition-colors shadow-2xs">
                                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.59 14.37a6 6 0 01-5.84 7.38v-4.8m5.84-2.58a14.98 14.98 0 006.16-12.12A14.98 14.98 0 009.631 8.41m5.96 5.96a14.926 14.926 0 01-5.841 2.58m-.119-8.54a6 6 0 00-7.381 5.84h4.8m2.581-5.84a14.927 14.927 0 00-2.58 5.84m2.699 2.7c-.103.021-.207.041-.311.06a15.09 15.09 0 01-2.448-2.448 14.9 14.9 0 01.06-.312m0 0L8.41 9.631m0 0a14.98 14.98 0 0112.12-6.16 14.98 14.98 0 01-6.16 12.12" />
                                                        </svg>
                                                    </div>
                                                    @if($aiProvider === 'groq')
                                                    <span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-[#00A884] text-white shadow-2xs">
                                                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                        </svg>
                                                    </span>
                                                    @else
                                                    <span class="w-4 h-4 rounded-full border border-gray-300"></span>
                                                    @endif
                                                </div>
                                                <h4 class="text-xs font-bold text-gray-900">Groq Cloud</h4>
                                                <p class="text-[11px] text-gray-600 mt-1 leading-snug font-normal">
                                                    Sub-second ultra-fast speed for immediate completions.
                                                </p>
                                            </div>
                                            <span class="mt-2.5 inline-block text-[10px] font-semibold text-gray-500">Fastest Speed</span>
                                        </button>
                                    </div>
                                    <input type="hidden" wire:model.defer="aiProvider">
                                </div>

                                {{-- API Keys Grid --}}
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    {{-- Gemini API Key --}}
                                    <div class="p-3.5 bg-gray-50/80 rounded-xl border border-gray-200/80 space-y-2">
                                        <div class="flex items-center justify-between">
                                            <span class="text-xs font-bold text-gray-900 flex items-center gap-1.5">
                                                <span class="w-2 h-2 rounded-full bg-[#00A884]"></span>
                                                Google Gemini API Key
                                            </span>
                                            <a href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener noreferrer"
                                                class="text-[11px] font-semibold text-[#00A884] hover:text-[#008f6f] hover:underline flex items-center gap-0.5">
                                                <span>Get API Key</span>
                                                <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                            </a>
                                        </div>
                                        <div class="relative" x-data="{ showKey: false }">
                                            <input type="text"
                                                wire:model.defer="geminiApiKey"
                                                id="gemini_api_key_field"
                                                name="gemini_api_key_field"
                                                autocomplete="off"
                                                autocorrect="off"
                                                autocapitalize="off"
                                                spellcheck="false"
                                                data-lpignore="true"
                                                data-1p-ignore="true"
                                                data-bwignore="true"
                                                placeholder="AIzaSy..."
                                                :style="showKey ? '-webkit-text-security: none;' : '-webkit-text-security: disc;'"
                                                class="w-full text-xs sm:text-sm font-mono rounded-lg border border-gray-200 bg-white pl-3 pr-10 py-2 text-gray-900 placeholder-gray-400 focus:border-[#00A884] focus:ring-1 focus:ring-[#00A884] outline-none">
                                            <button type="button"
                                                @click="showKey = !showKey"
                                                tabindex="-1"
                                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-700 p-1 cursor-pointer transition-colors"
                                                :title="showKey ? 'Hide key' : 'Show key'">
                                                <svg x-show="!showKey" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                </svg>
                                                <svg x-show="showKey" x-cloak class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                                </svg>
                                            </button>
                                        </div>
                                        <p class="text-xs text-gray-800 font-semibold flex items-center gap-1.5">
                                            <span class="text-gray-500 font-normal">Usage:</span>
                                            <span>Used: {{ $geminiUsageText }}</span>
                                        </p>
                                    </div>

                                    {{-- Groq API Key --}}
                                    <div class="p-3.5 bg-gray-50/80 rounded-xl border border-gray-200/80 space-y-2">
                                        <div class="flex items-center justify-between">
                                            <span class="text-xs font-bold text-gray-900 flex items-center gap-1.5">
                                                <span class="w-2 h-2 rounded-full bg-[#00A884]"></span>
                                                Groq Cloud API Key
                                            </span>
                                            <a href="https://console.groq.com/keys" target="_blank" rel="noopener noreferrer"
                                                class="text-[11px] font-semibold text-[#00A884] hover:text-[#008f6f] hover:underline flex items-center gap-0.5">
                                                <span>Get API Key</span>
                                                <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                            </a>
                                        </div>
                                        <div class="relative" x-data="{ showKey: false }">
                                            <input type="text"
                                                wire:model.defer="groqApiKey"
                                                id="groq_api_key_field"
                                                name="groq_api_key_field"
                                                autocomplete="off"
                                                autocorrect="off"
                                                autocapitalize="off"
                                                spellcheck="false"
                                                data-lpignore="true"
                                                data-1p-ignore="true"
                                                data-bwignore="true"
                                                placeholder="gsk_..."
                                                :style="showKey ? '-webkit-text-security: none;' : '-webkit-text-security: disc;'"
                                                class="w-full text-xs sm:text-sm font-mono rounded-lg border border-gray-200 bg-white pl-3 pr-10 py-2 text-gray-900 placeholder-gray-400 focus:border-[#00A884] focus:ring-1 focus:ring-[#00A884] outline-none">
                                            <button type="button"
                                                @click="showKey = !showKey"
                                                tabindex="-1"
                                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-700 p-1 cursor-pointer transition-colors"
                                                :title="showKey ? 'Hide key' : 'Show key'">
                                                <svg x-show="!showKey" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                </svg>
                                                <svg x-show="showKey" x-cloak class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                                </svg>
                                            </button>
                                        </div>
                                        <p class="text-xs text-gray-800 font-semibold flex items-center gap-1.5">
                                            <span class="text-gray-500 font-normal">Remaining:</span>
                                            <span>Tokens Left: {{ $groqTokensText }}</span>
                                        </p>
                                    </div>
                                </div>

                                {{-- Save Button --}}
                                <div class="pt-2 flex items-center justify-end">
                                    <button type="button"
                                        wire:click="saveAiSettings"
                                        wire:loading.attr="disabled"
                                        wire:target="saveAiSettings"
                                        class="px-5 py-2.5 rounded-xl bg-[#00A884] hover:bg-[#008f6f] text-white font-semibold text-xs shadow-xs hover:shadow transition-all flex items-center gap-2 cursor-pointer active:scale-95">
                                        <svg wire:loading.remove wire:target="saveAiSettings" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                        </svg>
                                        <svg wire:loading wire:target="saveAiSettings" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                        </svg>
                                        <span wire:loading.remove wire:target="saveAiSettings">Save AI Settings</span>
                                        <span wire:loading wire:target="saveAiSettings">Saving...</span>
                                    </button>
                                </div>

                            </div>
                        </div>
                    </div>
                    @endif

                    {{-- ── CARD 5: SERVER STORAGE & SYSTEM CACHE ── --}}
                    <div class="bg-white rounded-2xl border border-gray-200/90 shadow-sm overflow-hidden relative">
                        
                        {{-- Header --}}
                        <div class="px-5 py-4 border-b border-gray-100 bg-gradient-to-r from-violet-50/40 via-white to-transparent flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 rounded-xl bg-violet-500/10 text-violet-600 flex items-center justify-center shrink-0 border border-violet-500/20 shadow-2xs">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                        <rect x="2" y="2" width="20" height="8" rx="2" ry="2"/>
                                        <rect x="2" y="14" width="20" height="8" rx="2" ry="2"/>
                                        <line x1="6" y1="6" x2="6.01" y2="6"/>
                                        <line x1="6" y1="18" x2="6.01" y2="18"/>
                                    </svg>
                                </div>
                                <div>
                                    <h2 class="text-base font-bold text-gray-900 leading-tight">Server Storage & System Cache</h2>
                                    <p class="text-xs text-gray-500 mt-0.5">Disk Space Usage, Media Storage & Cache Optimization</p>
                                </div>
                            </div>

                            <button type="button"
                                wire:click="refreshStorageStats"
                                wire:loading.attr="disabled"
                                title="Refresh server storage metrics"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-violet-50 text-violet-700 border border-violet-200 hover:bg-violet-100 transition-all cursor-pointer shadow-2xs">
                                <svg wire:loading.remove wire:target="refreshStorageStats" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                </svg>
                                <svg wire:loading wire:target="refreshStorageStats" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                                <span>Refresh</span>
                            </button>
                        </div>

                        {{-- Body --}}
                        <div class="p-5 space-y-4">
                            
                            {{-- Storage Capacity Gauge --}}
                            <div class="p-4 rounded-xl bg-gray-50/80 border border-gray-200/80 space-y-3">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <div>
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">Total Disk Space</span>
                                        <div class="flex items-baseline gap-1.5 mt-0.5">
                                            <span class="text-base font-extrabold text-gray-900">{{ $storageStats['free'] ?? 'N/A' }}</span>
                                            <span class="text-xs font-medium text-gray-500">Free of {{ $storageStats['total'] ?? 'N/A' }}</span>
                                        </div>
                                    </div>

                                    <div>
                                        @if($storageStats['is_low'] ?? false)
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700 border border-rose-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                                                Low Disk Space
                                            </span>
                                        @elseif($storageStats['is_warning'] ?? false)
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                                Moderate Usage
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                Healthy Storage
                                            </span>
                                        @endif
                                    </div>
                                </div>

                                {{-- Progress Bar --}}
                                <div class="space-y-1.5">
                                    <div class="h-3 rounded-full bg-gray-200/90 overflow-hidden p-0.5 border border-gray-300/40">
                                        <div class="h-full rounded-full transition-all duration-700 ease-out {{ ($storageStats['is_low'] ?? false) ? 'bg-gradient-to-r from-rose-500 to-red-600' : (($storageStats['is_warning'] ?? false) ? 'bg-gradient-to-r from-amber-500 to-amber-600' : 'bg-gradient-to-r from-emerald-500 via-[#00A884] to-teal-500') }}"
                                             style="width: {{ min(100, max(2, $storageStats['used_percent'] ?? 0)) }}%"></div>
                                    </div>
                                    <div class="flex items-center justify-between text-[11px] text-gray-500 font-medium">
                                        <span>Used: <strong class="text-gray-700">{{ $storageStats['used'] ?? '0 B' }}</strong> ({{ $storageStats['used_percent'] ?? 0 }}%)</span>
                                        <span>Free: <strong class="text-gray-700">{{ $storageStats['free'] ?? '0 B' }}</strong> ({{ $storageStats['free_percent'] ?? 0 }}%)</span>
                                    </div>
                                </div>
                            </div>

                            {{-- Mini Metric Cards Grid --}}
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 text-xs">
                                
                                {{-- Free Space Card --}}
                                <div class="p-3 rounded-xl bg-gray-50 border border-gray-200/70 hover:bg-white transition-colors">
                                    <div class="flex items-center justify-between mb-1">
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Available</span>
                                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                    </div>
                                    <div class="text-sm font-extrabold text-gray-900">{{ $storageStats['free'] ?? 'N/A' }}</div>
                                    <div class="text-[11px] text-gray-500 mt-0.5">Free disk space</div>
                                </div>

                                {{-- WhatsApp Media Card --}}
                                <div class="p-3 rounded-xl bg-gray-50 border border-gray-200/70 hover:bg-white transition-colors">
                                    <div class="flex items-center justify-between mb-1">
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Media Files</span>
                                        <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-blue-100 text-blue-800">WhatsApp</span>
                                    </div>
                                    <div class="text-sm font-extrabold text-gray-900">{{ $storageStats['media'] ?? '0 B' }}</div>
                                    <div class="text-[11px] text-gray-500 mt-0.5">Photos, audio, docs</div>
                                </div>

                                {{-- System Cache Card --}}
                                <div class="p-3 rounded-xl bg-gray-50 border border-gray-200/70 hover:bg-white transition-colors">
                                    <div class="flex items-center justify-between mb-1">
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400">System Cache</span>
                                        <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">Cleanable</span>
                                    </div>
                                    <div class="text-sm font-extrabold text-gray-900">{{ $storageStats['cache'] ?? '0 B' }}</div>
                                    <div class="text-[11px] text-gray-500 mt-0.5">Compiled views & cache</div>
                                </div>

                            </div>

                            {{-- Action Box: Clear System Cache --}}
                            <div class="p-3.5 rounded-xl bg-gradient-to-r from-violet-50/50 via-slate-50 to-emerald-50/40 border border-gray-200/80 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                                <div>
                                    <h4 class="text-xs font-bold text-gray-900 flex items-center gap-1.5">
                                        <svg class="w-3.5 h-3.5 text-violet-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/>
                                        </svg>
                                        System Cache & Optimization
                                    </h4>
                                    <p class="text-[11px] text-gray-500 mt-0.5">Flush compiled views, application cache, and routes to apply updates immediately.</p>
                                </div>

                                <div class="flex items-center shrink-0 w-full sm:w-auto">
                                    {{-- Clear Cache Button --}}
                                    <button type="button"
                                        wire:click="clearSystemCache"
                                        wire:loading.attr="disabled"
                                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 bg-[#00A884] hover:bg-[#075E54] active:scale-[0.98] text-white text-xs font-bold rounded-xl shadow-xs transition-all cursor-pointer disabled:opacity-50">
                                        <svg wire:loading.remove wire:target="clearSystemCache" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                        </svg>
                                        <svg wire:loading wire:target="clearSystemCache" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                                        <span wire:loading.remove wire:target="clearSystemCache">Clear Cache</span>
                                        <span wire:loading wire:target="clearSystemCache">Clearing...</span>
                                    </button>
                                </div>
                            </div>

                        </div>
                    </div>

                </div>

            </div>

        </div>
    </div>

    {{-- ══════════════════════════════════════════════════════════════════
         DISCONNECT CONFIRMATION MODAL
    ══════════════════════════════════════════════════════════════════ --}}
    <x-modal name="confirm-whatsapp-disconnect" focusable>
        <div class="p-6">
            <div class="w-12 h-12 rounded-2xl bg-red-100 text-red-600 flex items-center justify-center mb-4">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
            </div>

            <h2 class="text-lg font-bold text-gray-900">
                Disconnect WhatsApp Gateway?
            </h2>

            <p class="mt-2 text-xs sm:text-sm text-gray-600 leading-relaxed">
                Disconnecting will terminate the current Multi-Device session:
            </p>
            <ul class="mt-2 text-xs text-gray-600 list-disc list-inside space-y-1">
                <li>Logs out the active WhatsApp Web session from this server</li>
                <li>Stops receiving real-time incoming messages until reconnected</li>
                <li>You can re-link the same or a new phone number anytime</li>
            </ul>

            <div class="mt-6 flex justify-end gap-3">
                <x-secondary-button x-on:click="$dispatch('close')">
                    {{ __('Cancel') }}
                </x-secondary-button>

                <x-danger-button
                    wire:click="disconnect"
                    wire:loading.attr="disabled"
                    wire:target="disconnect"
                    x-on:click="$dispatch('close')">
                    <span wire:loading.remove wire:target="disconnect">Disconnect Now</span>
                    <span wire:loading wire:target="disconnect">Disconnecting...</span>
                </x-danger-button>
            </div>
        </div>
    </x-modal>

</div>