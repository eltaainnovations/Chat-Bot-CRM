<div class="flex-1 flex flex-col overflow-hidden bg-[#F8F9FA] crm-dash relative"
     x-data="{
         isDeviceConnected: @entangle('isDeviceConnected').live,
         autoCheckTimer: null,
         startAutoCheck() {
             if (this.autoCheckTimer) return;
             this.autoCheckTimer = setInterval(() => {
                 if (this.isDeviceConnected) {
                     this.stopAutoCheck();
                     return;
                 }
                 if (window.navigator && !window.navigator.onLine) return;
                 if (this.$wire && this.$wire.checkConnectionStatus) {
                     this.$wire.checkConnectionStatus(true);
                 }
             }, 3500);
         },
         stopAutoCheck() {
             if (this.autoCheckTimer) {
                 clearInterval(this.autoCheckTimer);
                 this.autoCheckTimer = null;
             }
         },
         init() {
             document.addEventListener('livewire:navigated', () => {
                 this.stopAutoCheck();
             });
             this.$watch('isDeviceConnected', (val) => {
                 if (!val) {
                     this.startAutoCheck();
                 } else {
                     this.stopAutoCheck();
                 }
             });
             if (!this.isDeviceConnected) {
                 this.startAutoCheck();
             }
             window.addEventListener('wa-connection-changed', (e) => {
                 const status = e?.detail?.status || (typeof e?.detail === 'string' ? e.detail : null);
                 if (status === 'connected') {
                     this.isDeviceConnected = true;
                     this.stopAutoCheck();
                 } else if (status === 'disconnected') {
                     @this.call('handleConnectionStatusChanged', 'disconnected');
                 }
             });
             window.addEventListener('wa-disconnected', () => {
                 @this.call('handleConnectionStatusChanged', 'disconnected');
             });
             window.addEventListener('wa-connected', () => {
                 this.isDeviceConnected = true;
                 this.stopAutoCheck();
             });
             window.addEventListener('filter-by-connected-phone', (e) => {
                 const phone = e?.detail?.phone || (typeof e?.detail === 'string' ? e.detail : null);
                 @this.call('handleFilterByConnectedPhone', phone);
             });
             window.addEventListener('active-phone-filter-changed', (e) => {
                 const phone = e?.detail?.phone || (typeof e?.detail === 'string' ? e.detail : null);
                 @this.call('handleFilterByConnectedPhone', phone);
             });
         }
     }">

    <style>
    /* ══════════════════════════════════════════════════════════════════
       Reports & Analytics — Premium Dashboard Aesthetics
    ══════════════════════════════════════════════════════════════════ */
    [x-cloak] { display: none !important; }

    /* ── Disconnected Locked State: softly blurred, visible & read-only ── */
    .reports-disconnected-locked {
        filter: blur(2px) !important;
        opacity: 0.75 !important;
        pointer-events: none !important;
        user-select: none !important;
        cursor: not-allowed !important;
        transition: all 0.3s ease !important;
    }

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
        --shadow-hover: 0 6px 20px -2px rgba(0, 0, 0, 0.08), 0 2px 6px -1px rgba(0, 0, 0, 0.03);

        font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, system-ui, sans-serif;
        -webkit-font-smoothing: antialiased;
    }

    /* ── Stat Cards ──────────────────────────────────────────────────── */
    .crm-stat {
        position: relative;
        overflow: hidden;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius);
        box-shadow: var(--shadow);
        padding: 20px 22px;
        transition: transform .22s cubic-bezier(0.16, 1, 0.3, 1), box-shadow .22s cubic-bezier(0.16, 1, 0.3, 1), border-color .15s ease;
    }
    .crm-stat:hover {
        transform: translateY(-3px);
        box-shadow: var(--shadow-hover);
        border-color: #D1D5DB;
    }

    .crm-stat--green   { --tone: #16A34A; --tone-bg: #ECFDF3; --tone-hover: #DCFCE7; }
    .crm-stat--emerald { --tone: #059669; --tone-bg: #ECFDF5; --tone-hover: #D1FAE5; }
    .crm-stat--slate   { --tone: #475569; --tone-bg: #F1F5F9; --tone-hover: #E2E8F0; }
    .crm-stat--blue    { --tone: #2563EB; --tone-bg: #EFF6FF; --tone-hover: #DBEAFE; }
    .crm-stat--purple  { --tone: #7C3AED; --tone-bg: #F5F3FF; --tone-hover: #EDE9FE; }
    .crm-stat--amber   { --tone: #D97706; --tone-bg: #FFFBEB; --tone-hover: #FEF3C7; }

    .crm-stat__top {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        padding-right: 50px;
    }
    .crm-stat__label {
        font-size: 13px;
        font-weight: 600;
        color: var(--muted);
        margin: 0;
        letter-spacing: -0.1px;
    }
    .crm-stat__icon {
        position: absolute;
        top: 0;
        right: 0;
        width: 60px;
        height: 60px;
        border-bottom-left-radius: 52px;
        border-top-right-radius: 16px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: var(--tone-bg);
        color: var(--tone);
        padding-left: 10px;
        padding-bottom: 10px;
        transition: transform .25s cubic-bezier(0.16, 1, 0.3, 1), background .2s ease;
    }
    .crm-stat:hover .crm-stat__icon {
        background: var(--tone-hover, var(--tone-bg));
        transform: scale(1.08);
    }
    .crm-stat__value {
        margin: 10px 0 6px;
        font-size: 28px;
        font-weight: 800;
        letter-spacing: -0.8px;
        line-height: 1.1;
        color: #111827;
    }
    .crm-stat__foot {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 6px;
        font-size: 12px;
        color: var(--muted);
    }

    /* ── Badges & Pills ──────────────────────────────────────────────── */
    .crm-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 9px;
        border-radius: 99px;
        font-size: 11px;
        font-weight: 600;
        line-height: 1.4;
        white-space: nowrap;
    }
    .crm-pill--green  { background: #ECFDF3; color: #166534; }
    .crm-pill--blue   { background: #EFF6FF; color: #1D4ED8; }
    .crm-pill--purple { background: #EEF2FF; color: #4338CA; }
    .crm-pill--amber  { background: #FFFBEB; color: #B45309; }
    .crm-pill--gray   { background: #F3F4F6; color: #4B5563; }

    /* ── Pulse animation ─────────────────────────────────────────────── */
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

    {{-- ══════════════════════════════════════════════════════════
         MAIN CONTENT (Locked & Faded when disconnected)
    ══════════════════════════════════════════════════════════ --}}
    <div class="flex-1 flex flex-col overflow-hidden transition-all duration-300 {{ !$isDeviceConnected ? 'reports-disconnected-locked' : '' }}"
         :class="{ 'reports-disconnected-locked': !isDeviceConnected }">

    {{-- ══════════════════════════════════════════════════════════
         PAGE HEADER & TOOLBAR
    ══════════════════════════════════════════════════════════ --}}
    <header class="bg-white border-b border-gray-200 flex-shrink-0 z-10 shadow-sm">
        <div class="w-full px-5 sm:px-7 lg:px-8 py-4">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                {{-- Title & Live indicator --}}
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-gradient-to-br from-[#16A34A] to-[#15803D] flex items-center justify-center text-white shadow-sm flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2.5">
                            <h1 class="text-xl font-extrabold text-gray-900 tracking-tight leading-tight">Reports & Analytics</h1>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-100">
                                <span class="live-dot"></span>
                                Live Sync
                            </span>
                        </div>
                        <p class="text-xs text-gray-500 mt-0.5">Comprehensive performance intelligence for WhatsApp CRM</p>
                    </div>
                </div>

                {{-- Action controls: Date Range Filter + CSV Export + Tabs --}}
                <div class="flex flex-wrap items-center gap-2.5">
                    {{-- Time range pills --}}
                    @if($activeTab === 'overview')
                    <div class="inline-flex items-center bg-gray-100/90 p-1 rounded-xl border border-gray-200/60 shadow-inner">
                        @foreach([
                            'today' => 'Today',
                            '7d'    => '7 Days',
                            '30d'   => '30 Days',
                            'month' => 'This Month',
                            'all'   => 'All Time',
                        ] as $rangeKey => $rangeLabel)
                        <button
                            wire:click="setDateRange('{{ $rangeKey }}')"
                            class="px-3 py-1 text-xs font-semibold rounded-lg transition-all duration-150 {{ $dateRange === $rangeKey ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-800' }}">
                            {{ $rangeLabel }}
                        </button>
                        @endforeach
                    </div>
                    @endif

                    {{-- Export CSV button --}}
                    <button
                        wire:click="exportCsv"
                        title="Download complete chat log report as CSV"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-white border border-gray-200 text-gray-700 text-xs font-semibold hover:bg-gray-50 hover:border-gray-300 shadow-sm transition-all active:scale-[0.98]">
                        <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <span>Export CSV</span>
                    </button>

                    {{-- Navigation Tabs --}}
                    <nav class="flex items-center gap-1 bg-gray-100 rounded-xl p-1 border border-gray-200/60">
                        @php
                            $tabs = [
                                ['id' => 'overview', 'label' => 'Overview', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
                                ['id' => 'agents',   'label' => 'Agents',   'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
                                ['id' => 'chatlogs', 'label' => 'Chat Logs', 'icon' => 'M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z'],
                            ];
                        @endphp
                        @foreach($tabs as $tab)
                        <button
                            wire:click="setTab('{{ $tab['id'] }}')"
                            class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-all duration-150 {{ $activeTab === $tab['id'] ? 'bg-white text-[#16A34A] shadow-sm' : 'text-gray-500 hover:text-gray-800' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $tab['icon'] }}"/>
                            </svg>
                            <span>{{ $tab['label'] }}</span>
                        </button>
                        @endforeach
                    </nav>
                </div>
            </div>
        </div>
    </header>

    {{-- ══════════════════════════════════════════════════════════
         SCROLLABLE BODY
    ══════════════════════════════════════════════════════════ --}}
    <div class="flex-1 overflow-y-auto">
    <div class="w-full px-5 sm:px-7 lg:px-8 py-6 space-y-6">

    {{-- ───────── Line / Device Switcher (when multiple connected devices > 1) ───────── --}}
    @if(isset($connectedDevices) && count($connectedDevices) > 1)
        <div class="flex items-center justify-between flex-wrap gap-2.5 p-2 px-3.5 bg-white border border-gray-200/90 rounded-2xl shadow-2xs">
            <div class="flex items-center gap-2 flex-wrap">
                <span class="text-[11px] font-bold uppercase tracking-wider text-gray-500 pl-0.5">Switch Line:</span>
                <div class="flex items-center gap-1.5 flex-wrap">
                    {{-- All Lines Combined --}}
                    <button
                        type="button"
                        wire:click="selectPhoneFilter('all')"
                        class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-semibold transition-all cursor-pointer {{ ($activePhoneFilter === 'all' || empty($activePhoneFilter)) ? 'bg-emerald-50 text-emerald-950 border border-emerald-300 shadow-2xs ring-2 ring-emerald-500/20 font-bold' : 'bg-gray-50 text-gray-600 hover:text-gray-900 hover:bg-gray-100 border border-gray-200/80' }}">
                        <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                        <span>All Lines</span>
                    </button>

                    @foreach($connectedDevices as $dev)
                        @php
                            $isSelected = ($activePhoneFilter === $dev->phone_number);
                            $slotNum    = $dev->slot_number;
                            $rawName    = $dev->display_name ?: '';
                            if (empty($rawName) || preg_match('/^\+?\d{7,20}$/', trim($rawName)) || $rawName === 'WhatsApp User') {
                                $labelName = !empty($dev->phone_number) ? '+' . ltrim($dev->phone_number, '+') : "Device #{$slotNum}";
                            } else {
                                $labelName = $rawName;
                            }
                        @endphp
                        <button
                            type="button"
                            wire:click="selectPhoneFilter('{{ $dev->phone_number }}')"
                            class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-semibold transition-all cursor-pointer {{ $isSelected ? 'bg-emerald-50 text-emerald-950 border border-emerald-300 shadow-2xs ring-2 ring-emerald-500/20 font-bold' : 'bg-gray-50 text-gray-600 hover:text-gray-900 hover:bg-gray-100 border border-gray-200/80' }}">

                            {{-- Round Profile Avatar --}}
                            <div class="relative w-5 h-5 rounded-full overflow-hidden shrink-0 border {{ $isSelected ? 'border-emerald-500 ring-1 ring-emerald-500/30' : 'border-gray-200' }}">
                                @if(!empty($dev->avatar_url))
                                    <img src="{{ $dev->avatar_url }}" alt="Device {{ $slotNum }}" class="w-full h-full object-cover rounded-full">
                                @else
                                    <div class="w-full h-full bg-gradient-to-br from-emerald-600 to-teal-700 text-white flex items-center justify-center font-bold text-[9px] rounded-full">
                                        {{ mb_substr($dev->display_name ?? 'W', 0, 1, 'UTF-8') }}
                                    </div>
                                @endif
                                <span class="absolute bottom-0 right-0 w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                            </div>

                            <span>{{ $labelName }}</span>
                            @if(!empty($dev->phone_number))
                                <span class="text-[10px] font-mono opacity-60">(+{{ ltrim($dev->phone_number, '+') }})</span>
                            @endif
                        </button>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    {{-- ══════════════════════════════════════════════════════════
         TAB: OVERVIEW
    ══════════════════════════════════════════════════════════ --}}
    @if($activeTab === 'overview')

        {{-- ── 1. 6 KPI Cards with Top-Right Corner Half-Round Cutout ── --}}
        @php
            $resolutionRate = $totalConversations ? round(($closedConversations / $totalConversations) * 100) : 0;
            $kpiCards = [
                [
                    'label' => 'Total Conversations',
                    'value' => number_format($totalConversations),
                    'tone'  => 'green',
                    'badge' => $thisWeekConvs . ' this week',
                    'sub'   => $lastWeekConvs ? 'vs ' . $lastWeekConvs . ' last week' : 'Active chats',
                    'icon'  => 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z',
                ],
                [
                    'label' => 'Open Conversations',
                    'value' => number_format($openConversations),
                    'tone'  => 'emerald',
                    'badge' => 'Active',
                    'sub'   => 'Awaiting agent response',
                    'icon'  => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
                ],
                [
                    'label' => 'Closed Conversations',
                    'value' => number_format($closedConversations),
                    'tone'  => 'slate',
                    'badge' => $resolutionRate . '% Rate',
                    'sub'   => 'Resolved successfully',
                    'icon'  => 'M5 13l4 4L19 7',
                ],
                [
                    'label' => 'Total Messages',
                    'value' => number_format($totalMessages),
                    'tone'  => 'blue',
                    'badge' => '+' . number_format($todayMessages) . ' today',
                    'sub'   => 'Across all conversations',
                    'icon'  => 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
                ],
                [
                    'label' => 'Total Contacts',
                    'value' => number_format($totalContacts),
                    'tone'  => 'purple',
                    'badge' => 'Customers',
                    'sub'   => 'Saved client profiles',
                    'icon'  => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z',
                ],
                [
                    'label' => 'Inbound Messages',
                    'value' => number_format($inboundMessages),
                    'tone'  => 'amber',
                    'badge' => number_format($outboundMessages) . ' sent',
                    'sub'   => number_format($internalNotes) . ' internal notes',
                    'icon'  => 'M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4',
                ],
            ];
        @endphp

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
            @foreach($kpiCards as $card)
            <div class="crm-stat crm-stat--{{ $card['tone'] }}">
                {{-- Half-round top-right corner icon cutout --}}
                <div class="crm-stat__icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $card['icon'] }}"/>
                    </svg>
                </div>
                <div class="crm-stat__top">
                    <p class="crm-stat__label">{{ $card['label'] }}</p>
                </div>
                <div class="crm-stat__value">{{ $card['value'] }}</div>
                <div class="crm-stat__foot">
                    <span class="crm-pill crm-pill--{{ $card['tone'] === 'emerald' ? 'green' : ($card['tone'] === 'slate' ? 'gray' : $card['tone']) }}">
                        {{ $card['badge'] }}
                    </span>
                    <span class="text-xs text-gray-400 truncate">{{ $card['sub'] }}</span>
                </div>
            </div>
            @endforeach
        </div>

        {{-- ── 2. Primary Analytics Split: 7-Day Activity Trend & Message Breakdown ── --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            {{-- 7-Day Activity Trend (Curved Area Line Chart + Bar Chart Toggle) --}}
            <div x-data="{ chartType: 'line', hoveredIdx: null }" class="lg:col-span-2 bg-white rounded-2xl shadow-sm border border-gray-200/80 p-6 flex flex-col justify-between">
                <div>
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center flex-shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900 tracking-tight">Activity Trend</h3>
                                <p class="text-xs text-gray-500 font-medium">Daily conversations and message volume comparison</p>
                            </div>
                        </div>

                        <div class="flex items-center gap-3">
                            {{-- Chart Type Selector (Line vs Bar) --}}
                            <div class="flex items-center bg-gray-100 p-1 rounded-xl border border-gray-200/60 shadow-inner">
                                <button type="button" @click="chartType = 'line'"
                                    :class="chartType === 'line' ? 'bg-white text-gray-900 shadow-sm font-bold' : 'text-gray-500 hover:text-gray-800 font-medium'"
                                    class="flex items-center gap-1.5 px-3 py-1 text-xs rounded-lg transition-all duration-150">
                                    <svg class="w-3.5 h-3.5 text-[#16A34A]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                                    </svg>
                                    <span>Line</span>
                                </button>
                                <button type="button" @click="chartType = 'bar'"
                                    :class="chartType === 'bar' ? 'bg-white text-gray-900 shadow-sm font-bold' : 'text-gray-500 hover:text-gray-800 font-medium'"
                                    class="flex items-center gap-1.5 px-3 py-1 text-xs rounded-lg transition-all duration-150">
                                    <svg class="w-3.5 h-3.5 text-[#2563EB]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                                    </svg>
                                    <span>Bar</span>
                                </button>
                            </div>

                            {{-- Legend --}}
                            <div class="hidden sm:flex items-center gap-3.5 text-xs font-semibold text-gray-600 bg-gray-50 px-3.5 py-1.5 rounded-xl border border-gray-100">
                                <div class="flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-full bg-[#16A34A]"></span>
                                    <span>Conversations</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-full bg-[#2563EB]"></span>
                                    <span>Messages</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    @php
                        $nDays = count($trendDays);
                        $maxMsgs = $trendDays->max('msgs') ?: 1;
                        $maxConvs = $trendDays->max('count') ?: 1;
                        $maxChartVal = max($maxMsgs, $maxConvs, 5);

                        // Geometry for SVG line chart (viewBox: 0 0 800 200)
                        $svgW = 800;
                        $svgH = 200;
                        $padX = 40;
                        $topY = 30;
                        $botY = 165;
                        $availW = $svgW - ($padX * 2);
                        $availH = $botY - $topY;

                        $convPts = [];
                        $msgPts = [];

                        foreach ($trendDays as $idx => $d) {
                            $x = $nDays > 1 ? round($padX + ($idx * ($availW / ($nDays - 1))), 1) : round($svgW / 2, 1);
                            $yConv = round($botY - (($d['count'] / $maxChartVal) * $availH), 1);
                            $yMsg  = round($botY - (($d['msgs'] / $maxChartVal) * $availH), 1);

                            $convPts[] = ['x' => $x, 'y' => $yConv, 'val' => $d['count'], 'label' => $d['label'], 'date' => $d['date']];
                            $msgPts[]  = ['x' => $x, 'y' => $yMsg,  'val' => $d['msgs'],  'label' => $d['label'], 'date' => $d['date']];
                        }

                        $buildSpline = function($pts) {
                            if (empty($pts)) return '';
                            $str = 'M ' . $pts[0]['x'] . ' ' . $pts[0]['y'];
                            for ($i = 0; $i < count($pts) - 1; $i++) {
                                $p0 = $pts[$i];
                                $p1 = $pts[$i + 1];
                                $cpx = round($p0['x'] + ($p1['x'] - $p0['x']) / 2, 1);
                                $str .= ' C ' . $cpx . ' ' . $p0['y'] . ', ' . $cpx . ' ' . $p1['y'] . ', ' . $p1['x'] . ' ' . $p1['y'];
                            }
                            return $str;
                        };

                        $convPath = $buildSpline($convPts);
                        $msgPath  = $buildSpline($msgPts);

                        $lastIdx = count($convPts) - 1;
                        $convArea = $convPath . ' L ' . $convPts[$lastIdx]['x'] . ' ' . $botY . ' L ' . $convPts[0]['x'] . ' ' . $botY . ' Z';
                        $msgArea  = $msgPath  . ' L ' . $msgPts[$lastIdx]['x']  . ' ' . $botY . ' L ' . $msgPts[0]['x']  . ' ' . $botY . ' Z';
                    @endphp

                    {{-- ── 1. SMOOTH CURVED AREA LINE CHART (Default) ── --}}
                    <div x-show="chartType === 'line'" x-cloak class="relative pt-2">
                        <svg viewBox="0 0 {{ $svgW }} {{ $svgH }}" class="w-full h-52 overflow-visible select-none">
                            <defs>
                                {{-- Area Gradients --}}
                                <linearGradient id="areaGradGreen" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stop-color="#16A34A" stop-opacity="0.25"/>
                                    <stop offset="100%" stop-color="#16A34A" stop-opacity="0.0"/>
                                </linearGradient>
                                <linearGradient id="areaGradBlue" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stop-color="#2563EB" stop-opacity="0.22"/>
                                    <stop offset="100%" stop-color="#2563EB" stop-opacity="0.0"/>
                                </linearGradient>

                                {{-- Soft Drop Shadow for Lines --}}
                                <filter id="glowGreen" x="-10%" y="-10%" width="120%" height="120%">
                                    <feDropShadow dx="0" dy="3" stdDeviation="3" flood-color="#16A34A" flood-opacity="0.25"/>
                                </filter>
                                <filter id="glowBlue" x="-10%" y="-10%" width="120%" height="120%">
                                    <feDropShadow dx="0" dy="3" stdDeviation="3" flood-color="#2563EB" flood-opacity="0.25"/>
                                </filter>
                            </defs>

                            {{-- Horizontal Grid Lines --}}
                            @for($g = 0; $g <= 3; $g++)
                                @php
                                    $gy = round($botY - ($g * ($availH / 3)), 1);
                                    $gVal = round(($g / 3) * $maxChartVal);
                                @endphp
                                <line x1="{{ $padX }}" y1="{{ $gy }}" x2="{{ $svgW - $padX }}" y2="{{ $gy }}" stroke="#E5E7EB" stroke-dasharray="4 4" stroke-width="1" />
                                <text x="{{ $padX - 8 }}" y="{{ $gy + 4 }}" font-size="10" fill="#9CA3AF" font-weight="600" text-anchor="end">{{ $gVal }}</text>
                            @endfor

                            {{-- Area Fills --}}
                            <path d="{{ $msgArea }}" fill="url(#areaGradBlue)"/>
                            <path d="{{ $convArea }}" fill="url(#areaGradGreen)"/>

                            {{-- Spline Line Strokes --}}
                            <path d="{{ $msgPath }}" fill="none" stroke="#2563EB" stroke-width="3" stroke-linecap="round" filter="url(#glowBlue)"/>
                            <path d="{{ $convPath }}" fill="none" stroke="#16A34A" stroke-width="3" stroke-linecap="round" filter="url(#glowGreen)"/>

                            {{-- Interactive Data Point Markers & Hover Columns --}}
                            @foreach($trendDays as $idx => $dayItem)
                                @php
                                    $cp = $convPts[$idx];
                                    $mp = $msgPts[$idx];
                                @endphp
                                {{-- Vertical guide indicator line --}}
                                <line x1="{{ $cp['x'] }}" y1="{{ $topY }}" x2="{{ $cp['x'] }}" y2="{{ $botY }}"
                                      :stroke="hoveredIdx === {{ $idx }} ? '#9CA3AF' : '#E5E7EB'"
                                      :stroke-width="hoveredIdx === {{ $idx }} ? 1.5 : 1"
                                      :opacity="hoveredIdx === {{ $idx }} ? 1 : 0.4"
                                      stroke-dasharray="3 3"
                                      class="transition-all duration-150 pointer-events-none"/>

                                {{-- Blue Point (Messages) - Fills on hover --}}
                                <circle cx="{{ $mp['x'] }}" cy="{{ $mp['y'] }}"
                                        :r="hoveredIdx === {{ $idx }} ? 7 : 4.5"
                                        :fill="hoveredIdx === {{ $idx }} ? '#2563EB' : '#FFFFFF'"
                                        stroke="#2563EB"
                                        :stroke-width="hoveredIdx === {{ $idx }} ? 3.5 : 2.5"
                                        class="transition-all duration-200"
                                        filter="url(#glowBlue)"/>

                                {{-- Green Point (Conversations) - Fills on hover --}}
                                <circle cx="{{ $cp['x'] }}" cy="{{ $cp['y'] }}"
                                        :r="hoveredIdx === {{ $idx }} ? 7 : 4.5"
                                        :fill="hoveredIdx === {{ $idx }} ? '#16A34A' : '#FFFFFF'"
                                        stroke="#16A34A"
                                        :stroke-width="hoveredIdx === {{ $idx }} ? 3.5 : 2.5"
                                        class="transition-all duration-200"
                                        filter="url(#glowGreen)"/>

                                {{-- Day Label below axis --}}
                                <text x="{{ $cp['x'] }}" y="{{ $botY + 16 }}"
                                      font-size="11"
                                      :fill="hoveredIdx === {{ $idx }} ? '#111827' : '#374151'"
                                      :font-weight="hoveredIdx === {{ $idx }} ? '800' : '700'"
                                      text-anchor="middle"
                                      class="transition-all duration-150">
                                    {{ $dayItem['label'] }}
                                </text>
                                <text x="{{ $cp['x'] }}" y="{{ $botY + 28 }}" font-size="9" fill="#9CA3AF" font-weight="500" text-anchor="middle">{{ $dayItem['date'] }}</text>
                            @endforeach
                        </svg>

                        {{-- Floating Interactive Hover Overlay Columns for exact tooltips --}}
                        <div class="absolute inset-x-0 top-2 bottom-8 flex">
                            @foreach($trendDays as $idx => $dayItem)
                            <div class="flex-1 h-full relative flex items-center justify-center cursor-pointer"
                                 @mouseenter="hoveredIdx = {{ $idx }}"
                                 @mouseleave="hoveredIdx = null">
                                {{-- Tooltip --}}
                                <div x-show="hoveredIdx === {{ $idx }}"
                                     x-transition:enter="transition ease-out duration-150"
                                     x-transition:enter-start="opacity-0 -translate-y-1"
                                     x-transition:enter-end="opacity-100 translate-y-0"
                                     x-transition:leave="transition ease-in duration-100"
                                     x-transition:leave-start="opacity-100 translate-y-0"
                                     x-transition:leave-end="opacity-0 -translate-y-1"
                                     class="absolute -top-7 left-1/2 -translate-x-1/2 bg-gray-900 text-white text-[11px] font-semibold rounded-lg px-3 py-1.5 whitespace-nowrap pointer-events-none z-30 shadow-xl flex items-center gap-2.5">
                                    <span class="text-gray-300 font-bold">{{ $dayItem['label'] }} ({{ $dayItem['date'] }}):</span>
                                    <span class="flex items-center gap-1 text-emerald-400 font-bold">
                                        <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                                        {{ $dayItem['count'] }} chats
                                    </span>
                                    <span class="text-gray-600">|</span>
                                    <span class="flex items-center gap-1 text-blue-400 font-bold">
                                        <span class="w-2 h-2 rounded-full bg-blue-400"></span>
                                        {{ $dayItem['msgs'] }} msgs
                                    </span>
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- ── 2. DUAL-BAR CHART VIEW (Accessible via Toggle) ── --}}
                    <div x-show="chartType === 'bar'" x-cloak class="flex items-end gap-3 sm:gap-6 h-52 px-2 relative pt-8 pb-2">
                        @foreach($trendDays as $day)
                        <div class="flex-1 flex flex-col items-center h-full justify-end group relative">
                            {{-- Tooltip --}}
                            <div class="absolute -top-6 left-1/2 -translate-x-1/2 bg-gray-900 text-white text-[11px] font-semibold rounded-lg px-2.5 py-1 whitespace-nowrap opacity-0 group-hover:opacity-100 transition-all duration-150 pointer-events-none z-30 shadow-lg flex items-center gap-2">
                                <span class="flex items-center gap-1 text-emerald-400">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                                    {{ $day['count'] }} chats
                                </span>
                                <span class="text-gray-600">|</span>
                                <span class="flex items-center gap-1 text-blue-400">
                                    <span class="w-1.5 h-1.5 rounded-full bg-blue-400"></span>
                                    {{ $day['msgs'] }} msgs
                                </span>
                            </div>

                            {{-- Bars --}}
                            <div class="w-full flex items-end justify-center gap-1.5 h-36 relative mb-3 px-1">
                                {{-- Track Background --}}
                                <div class="absolute inset-x-1 bottom-0 top-0 bg-gray-50/80 rounded-t-xl z-0 border border-dashed border-gray-200/60 pointer-events-none"></div>

                                {{-- Conversations Bar --}}
                                <div class="w-4 sm:w-5 rounded-t-lg bg-gradient-to-t from-[#15803D] to-[#16A34A] transition-all duration-300 ease-out group-hover:brightness-110 shadow-sm z-10"
                                     style="height: {{ $day['count'] > 0 ? max(12, round(($day['count'] / $maxConvs) * 100)) : 0 }}%">
                                </div>

                                {{-- Messages Bar --}}
                                <div class="w-4 sm:w-5 rounded-t-lg bg-gradient-to-t from-[#1D4ED8] to-[#2563EB] transition-all duration-300 ease-out group-hover:brightness-110 shadow-sm z-10"
                                     style="height: {{ $day['msgs'] > 0 ? max(12, round(($day['msgs'] / $maxMsgs) * 100)) : 0 }}%">
                                </div>
                            </div>

                            {{-- Labels --}}
                            <div class="flex flex-col items-center leading-normal">
                                <span class="text-xs font-bold text-gray-800 group-hover:text-emerald-700 transition-colors">{{ $day['label'] }}</span>
                                <span class="text-[10px] font-medium text-gray-400 uppercase mt-0.5">{{ $day['date'] }}</span>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>

                {{-- Chart Footer Summary --}}
                <div class="mt-6 pt-4 border-t border-gray-100 flex flex-wrap items-center justify-between gap-3 text-xs text-gray-500">
                    <div class="flex items-center gap-4">
                        <span>Average: <strong class="text-gray-800 font-semibold">{{ round($trendDays->avg('msgs')) }} msgs / day</strong></span>
                        <span class="text-gray-300">·</span>
                        <span>Peak Day: <strong class="text-gray-800 font-semibold">{{ $trendDays->sortByDesc('msgs')->first()['label'] ?? '—' }} ({{ $trendDays->max('msgs') }} msgs)</strong></span>
                    </div>
                    <span class="text-gray-400 text-[11px]">Toggle between Smooth Line and Bar views anytime</span>
                </div>
            </div>

            {{-- Communication Breakdown & Flow --}}
            <div class="bg-white rounded-2xl shadow-sm border border-gray-200/80 p-6 flex flex-col justify-between">
                <div>
                    <div class="flex items-center gap-3 mb-5">
                        <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center flex-shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-gray-900 tracking-tight">Message Flow</h3>
                            <p class="text-xs text-gray-500 font-medium">Inbound vs Outbound breakdown</p>
                        </div>
                    </div>

                    @php
                        $msgTotal = $inboundMessages + $outboundMessages + $internalNotes ?: 1;
                        $inboundPct = round(($inboundMessages / $msgTotal) * 100);
                        $outboundPct = round(($outboundMessages / $msgTotal) * 100);
                        $notesPct = round(($internalNotes / $msgTotal) * 100);
                    @endphp

                    {{-- Multi-colored Segmented Progress Bar --}}
                    <div class="w-full h-3 bg-gray-100 rounded-full overflow-hidden flex shadow-inner mb-6">
                        <div style="width: {{ $inboundPct }}%" class="bg-[#2563EB] h-full" title="Inbound: {{ $inboundPct }}%"></div>
                        <div style="width: {{ $outboundPct }}%" class="bg-[#16A34A] h-full" title="Outbound: {{ $outboundPct }}%"></div>
                        <div style="width: {{ $notesPct }}%" class="bg-[#F59E0B] h-full" title="Notes: {{ $notesPct }}%"></div>
                    </div>

                    {{-- Direction Cards --}}
                    <div class="space-y-3">
                        {{-- Inbound --}}
                        <div class="p-3.5 rounded-xl border border-gray-100 bg-gray-50/50 flex items-center justify-between hover:bg-white hover:shadow-sm transition-all">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-lg bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-xs">
                                    IN
                                </div>
                                <div>
                                    <div class="text-xs font-bold text-gray-800">Inbound Messages</div>
                                    <div class="text-[11px] text-gray-500">From WhatsApp contacts</div>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-extrabold text-blue-600">{{ number_format($inboundMessages) }}</div>
                                <div class="text-[11px] font-semibold text-gray-400">{{ $inboundPct }}%</div>
                            </div>
                        </div>

                        {{-- Outbound --}}
                        <div class="p-3.5 rounded-xl border border-gray-100 bg-gray-50/50 flex items-center justify-between hover:bg-white hover:shadow-sm transition-all">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold text-xs">
                                    OUT
                                </div>
                                <div>
                                    <div class="text-xs font-bold text-gray-800">Outbound Replies</div>
                                    <div class="text-[11px] text-gray-500">Sent by your team</div>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-extrabold text-emerald-600">{{ number_format($outboundMessages) }}</div>
                                <div class="text-[11px] font-semibold text-gray-400">{{ $outboundPct }}%</div>
                            </div>
                        </div>

                        {{-- Internal Notes --}}
                        <div class="p-3.5 rounded-xl border border-gray-100 bg-gray-50/50 flex items-center justify-between hover:bg-white hover:shadow-sm transition-all">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center font-bold text-xs">
                                    NOTE
                                </div>
                                <div>
                                    <div class="text-xs font-bold text-gray-800">Internal Team Notes</div>
                                    <div class="text-[11px] text-gray-500">Agent coordination</div>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-extrabold text-amber-600">{{ number_format($internalNotes) }}</div>
                                <div class="text-[11px] font-semibold text-gray-400">{{ $notesPct }}%</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-6 pt-4 border-t border-gray-100 text-xs text-gray-500 flex items-center justify-between">
                    <span>Total Activity:</span>
                    <strong class="text-gray-900 font-bold">{{ number_format($msgTotal) }} Total Records</strong>
                </div>
            </div>

        </div>

        {{-- ── 3. Advanced Features Section: 24-Hour Peak Heatmap & Message Media Types ── --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

            {{-- 24-Hour Peak Hours Activity Heatmap (NEW FEATURE) --}}
            <div class="bg-white rounded-2xl shadow-sm border border-gray-200/80 p-6 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-5">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-orange-50 text-orange-600 flex items-center justify-center flex-shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900 tracking-tight">Hourly Peak Traffic</h3>
                                <p class="text-xs text-gray-500 font-medium">Busiest customer messaging hours throughout the day</p>
                            </div>
                        </div>

                        @if($peakHour !== null && $maxHourCount > 0)
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-orange-50 text-orange-700 border border-orange-200">
                            🔥 Peak: {{ \Carbon\Carbon::createFromTime($peakHour, 0)->format('g:i A') }} ({{ $maxHourCount }} msgs)
                        </span>
                        @endif
                    </div>

                    {{-- 24 Hour Mini Bar Grid --}}
                    <div class="h-32 flex items-end gap-1.5 pt-4 pb-2 px-1 relative">
                        @for($h = 0; $h < 24; $h++)
                            @php
                                $val = $hourlyData[$h] ?? 0;
                                $isPeak = ($peakHour !== null && $h === $peakHour && $val > 0);
                                $heightPct = $maxHourCount > 0 ? round(($val / $maxHourCount) * 100) : 0;
                                $hourFormatted = \Carbon\Carbon::createFromTime($h, 0)->format('g:i A');
                            @endphp
                            <div class="flex-1 flex flex-col items-center h-full justify-end group relative">
                                {{-- Tooltip --}}
                                <div class="absolute -top-7 left-1/2 -translate-x-1/2 bg-gray-900 text-white text-[10px] font-semibold rounded px-2 py-0.5 whitespace-nowrap opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none z-30 shadow">
                                    {{ $hourFormatted }}: {{ $val }} messages
                                </div>
                                {{-- Bar --}}
                                <div class="w-full rounded-t-md transition-all duration-200 {{ $isPeak ? 'bg-orange-500 shadow-sm' : ($val > 0 ? 'bg-blue-500 hover:bg-blue-600' : 'bg-gray-100') }}"
                                     style="height: {{ $val > 0 ? max(10, $heightPct) : 4 }}%"></div>
                                {{-- Hour ticks for major intervals --}}
                                @if(in_array($h, [0, 6, 12, 18, 23]))
                                <span class="text-[9px] font-semibold text-gray-400 mt-1">{{ \Carbon\Carbon::createFromTime($h, 0)->format('g A') }}</span>
                                @else
                                <span class="text-[9px] text-transparent mt-1">.</span>
                                @endif
                            </div>
                        @endfor
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-gray-100 text-xs text-gray-500 flex items-center justify-between">
                    <span>Timeline: <strong>12:00 AM (Midnight) – 11:59 PM (Night)</strong></span>
                    <span class="text-orange-600 font-semibold">Organize agent shifts around peak hours</span>
                </div>
            </div>

            {{-- Message Media Types Distribution (NEW FEATURE) --}}
            <div class="bg-white rounded-2xl shadow-sm border border-gray-200/80 p-6 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-5">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center flex-shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900 tracking-tight">Content Formats</h3>
                                <p class="text-xs text-gray-500 font-medium">Text, media, and document breakdown</p>
                            </div>
                        </div>
                        <span class="text-xs font-semibold text-gray-400">{{ count($messageTypes) }} Formats</span>
                    </div>

                    {{-- Media progress items --}}
                    <div class="space-y-3.5">
                        @foreach($messageTypes->take(5) as $typeItem)
                        <div>
                            <div class="flex items-center justify-between text-xs mb-1.5">
                                <div class="flex items-center gap-2">
                                    <span class="w-2.5 h-2.5 rounded-full" style="background-color: {{ $typeItem['color'] }}"></span>
                                    <span class="font-bold text-gray-800">{{ $typeItem['label'] }}</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="text-gray-500 font-medium">{{ number_format($typeItem['count']) }}</span>
                                    <span class="font-extrabold text-gray-900 w-10 text-right">{{ $typeItem['percentage'] }}%</span>
                                </div>
                            </div>
                            <div class="w-full h-2 bg-gray-100 rounded-full overflow-hidden">
                                <div class="h-full rounded-full transition-all duration-300"
                                     style="width: {{ $typeItem['percentage'] }}%; background-color: {{ $typeItem['color'] }}"></div>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-gray-100 text-xs text-gray-500 flex items-center justify-between">
                    <span>Highest Category: <strong class="text-gray-800 font-semibold">{{ $messageTypes->first()['label'] ?? 'Text' }}</strong></span>
                    <span class="text-emerald-600 font-semibold">Rich Media Enabled</span>
                </div>
            </div>

        </div>

        {{-- ── 4. Bottom Grid: Top Active Conversations & Agent Leaderboard ── --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

            {{-- Top 5 Most Active Conversations (NEW FEATURE) --}}
            <div class="bg-white rounded-2xl shadow-sm border border-gray-200/80 p-6 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-5">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center flex-shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a1.994 1.994 0 01-1.414-.586m0 0L11 14h4a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l.586-.586z"/>
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900 tracking-tight">Most Active Conversations</h3>
                                <p class="text-xs text-gray-500 font-medium">Clients with highest engagement volume</p>
                            </div>
                        </div>
                        <a href="{{ route('chat') }}" class="text-xs font-bold text-emerald-600 hover:text-emerald-700 flex items-center gap-1">
                            Go to Inbox &rarr;
                        </a>
                    </div>

                    <div class="divide-y divide-gray-100">
                        @forelse($topConversations as $idx => $tConv)
                        @php
                            $tName = $tConv->is_group
                                ? ($tConv->group_name ?: 'Group')
                                : ($tConv->contact?->masked_name ?: $tConv->contact?->masked_phone ?: 'Contact');
                            $tAvatar = $tConv->is_group ? $tConv->avatar_url : ($tConv->contact?->avatar_url ?? null);
                        @endphp
                        <div class="py-3 flex items-center justify-between gap-3 hover:bg-gray-50/60 rounded-xl px-2 transition-colors">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="text-xs font-extrabold text-gray-300 w-4 text-center">#{{ $idx + 1 }}</span>
                                <div class="relative flex-shrink-0">
                                    @if($tAvatar)
                                    <img src="{{ $tAvatar }}" alt="" class="w-9 h-9 rounded-full object-cover border border-gray-100 shadow-sm">
                                    @else
                                    <div class="w-9 h-9 rounded-full bg-gradient-to-br from-emerald-500 to-teal-600 flex items-center justify-center text-white text-xs font-bold shadow-sm">
                                        {{ strtoupper(substr($tName, 0, 1)) }}
                                    </div>
                                    @endif
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-gray-800 truncate">{{ $tName }}</div>
                                    <div class="text-[11px] text-gray-400 truncate">
                                        {{ $tConv->is_group ? 'WhatsApp Group' : ($tConv->contact?->masked_phone ?? 'Direct Chat') }}
                                    </div>
                                </div>
                            </div>

                            <div class="flex items-center gap-2.5 flex-shrink-0">
                                <span class="px-2.5 py-1 rounded-full text-xs font-extrabold bg-blue-50 text-blue-700 border border-blue-100">
                                    {{ $tConv->messages_count }} msgs
                                </span>
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold {{ $tConv->status === 'Open' ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-600' }}">
                                    {{ $tConv->status }}
                                </span>
                            </div>
                        </div>
                        @empty
                        <div class="py-8 text-center text-xs text-gray-400">No conversations recorded yet.</div>
                        @endforelse
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-gray-100 text-xs text-gray-500 flex items-center justify-between">
                    <span>Ranked by cumulative message exchange</span>
                    <span class="text-gray-400">Updated in real-time</span>
                </div>
            </div>

            {{-- Top Performing Agents Mini-Leaderboard (NEW FEATURE) --}}
            <div class="bg-white rounded-2xl shadow-sm border border-gray-200/80 p-6 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-5">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center flex-shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/>
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900 tracking-tight">Agent Leaderboard</h3>
                                <p class="text-xs text-gray-500 font-medium">Top representatives by reply volume</p>
                            </div>
                        </div>
                        <button wire:click="setTab('agents')" class="text-xs font-bold text-indigo-600 hover:text-indigo-700 flex items-center gap-1">
                            View All ({{ $agents->count() }}) &rarr;
                        </button>
                    </div>

                    <div class="space-y-3">
                        @forelse($topAgents as $idx => $tAgent)
                        <div class="p-3.5 rounded-xl border border-gray-100 bg-gray-50/50 flex items-center justify-between hover:bg-white hover:shadow-sm transition-all">
                            <div class="flex items-center gap-3">
                                <div class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold {{ $idx === 0 ? 'bg-amber-100 text-amber-700' : ($idx === 1 ? 'bg-gray-200 text-gray-700' : 'bg-orange-100 text-orange-700') }}">
                                    {{ $idx + 1 }}
                                </div>
                                <div class="w-9 h-9 rounded-full bg-gradient-to-br from-indigo-500 to-purple-600 flex items-center justify-center text-white text-xs font-bold shadow-sm">
                                    {{ strtoupper(substr($tAgent->name, 0, 1)) }}
                                </div>
                                <div>
                                    <div class="text-xs font-bold text-gray-800">{{ $tAgent->name }}</div>
                                    <div class="text-[11px] text-gray-400">{{ $tAgent->email }}</div>
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <span class="px-2.5 py-1 rounded-full text-xs font-extrabold bg-indigo-50 text-indigo-700 border border-indigo-100">
                                    {{ number_format($tAgent->total_messages_count) }} replies
                                </span>
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-emerald-50 text-emerald-700">
                                    {{ $tAgent->open_conversations }} active
                                </span>
                            </div>
                        </div>
                        @empty
                        <div class="py-8 text-center text-xs text-gray-400">No agents registered yet.</div>
                        @endforelse
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-gray-100 text-xs text-gray-500 flex items-center justify-between">
                    <span>Performance based on outbound customer replies</span>
                    <button wire:click="setTab('agents')" class="text-indigo-600 font-semibold hover:underline">Full breakdown</button>
                </div>
            </div>

        </div>

    @endif

    {{-- ══════════════════════════════════════════════════════════
         TAB: AGENTS
    ══════════════════════════════════════════════════════════ --}}
    @if($activeTab === 'agents')

        <div class="bg-white rounded-2xl shadow-sm border border-gray-200/80 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-gray-900">Agent Performance Roster</h3>
                        <p class="text-xs text-gray-400">Total customer responses and current conversation loads</p>
                    </div>
                </div>
                <span class="text-xs font-bold text-gray-500 bg-gray-100 px-3 py-1 rounded-full">{{ $agents->count() }} Team Member{{ $agents->count() !== 1 ? 's' : '' }}</span>
            </div>

            @php $topCount = $agents->max('total_messages_count') ?: 1; @endphp

            <div class="divide-y divide-gray-100">
                @forelse($agents as $i => $agent)
                <div class="px-4 sm:px-6 py-4 flex flex-wrap sm:flex-nowrap items-center gap-3 sm:gap-6 hover:bg-gray-50/60 transition-colors">

                    {{-- Rank + avatar + name --}}
                    <div class="flex items-center gap-3 w-full sm:w-56 flex-shrink-0">
                        <span class="text-xs font-extrabold text-gray-300 w-5 text-center">#{{ $i + 1 }}</span>
                        <div class="w-10 h-10 rounded-full flex items-center justify-center font-bold text-sm text-white shadow-sm flex-shrink-0"
                             style="background: hsl({{ ($i * 53) % 360 }}, 65%, 45%)">
                            {{ strtoupper(substr($agent->name, 0, 1)) }}
                        </div>
                        <div class="min-w-0">
                            <div class="text-sm font-bold text-gray-800 truncate">{{ $agent->name }}</div>
                            <div class="text-xs text-gray-400 truncate">{{ $agent->email }}</div>
                        </div>
                    </div>

                    {{-- Volume progress bar --}}
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="text-xs font-semibold text-gray-500">Outbound Customer Replies</span>
                            <span class="text-xs font-extrabold text-gray-900">{{ number_format($agent->total_messages_count) }} msgs</span>
                        </div>
                        <div class="h-2.5 bg-gray-100 rounded-full overflow-hidden">
                            <div class="h-full bg-gradient-to-r from-emerald-500 to-[#16A34A] rounded-full transition-all duration-300"
                                 style="width: {{ round(($agent->total_messages_count / $topCount) * 100) }}%"></div>
                        </div>
                    </div>

                    {{-- Chips --}}
                    <div class="flex items-center gap-2 flex-shrink-0 flex-wrap">
                        <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-amber-50 text-amber-700 text-xs font-semibold border border-amber-100">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                            {{ number_format($agent->internal_notes_count) }} notes
                        </span>
                        <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-semibold border border-blue-100">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                            </svg>
                            {{ $agent->open_conversations }} active
                        </span>
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-100">
                            Active
                        </span>
                    </div>

                </div>
                @empty
                <div class="px-6 py-12 text-center text-gray-400 text-sm">No agents registered.</div>
                @endforelse
            </div>
        </div>

    @endif

    {{-- ══════════════════════════════════════════════════════════
         TAB: CHAT LOGS
    ══════════════════════════════════════════════════════════ --}}
    @if($activeTab === 'chatlogs')

        {{-- Filter toolbar --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200/80 px-5 py-4">
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label class="block text-xs font-bold text-gray-600 mb-1.5">Date</label>
                    <input
                        wire:model.live="searchDate"
                        type="date"
                        class="px-3 py-2 text-xs font-medium border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#16A34A]/30 focus:border-[#16A34A] transition-colors"
                    />
                </div>
                <div class="flex-1 min-w-48">
                    <label class="block text-xs font-bold text-gray-600 mb-1.5">Keyword Search</label>
                    <div class="relative">
                        <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <input
                            wire:model.live.debounce.300ms="searchKeyword"
                            type="text"
                            placeholder="Search messages by content or phrase…"
                            class="w-full pl-9 pr-3 py-2 text-xs font-medium border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#16A34A]/30 focus:border-[#16A34A] transition-colors"
                        />
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-600 mb-1.5">Sender Agent</label>
                    <select
                        wire:model.live="searchAgentId"
                        class="px-3 py-2 text-xs font-medium border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#16A34A]/30 focus:border-[#16A34A] transition-colors bg-white"
                    >
                        <option value="">All Senders</option>
                        @foreach(\App\Models\User::orderBy('name')->get() as $agent)
                        <option value="{{ $agent->id }}">{{ $agent->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-600 mb-1.5">Type</label>
                    <select
                        wire:model.live="searchType"
                        class="px-3 py-2 text-xs font-medium border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#16A34A]/30 focus:border-[#16A34A] transition-colors bg-white"
                    >
                        <option value="">All Types</option>
                        <option value="text">Text</option>
                        <option value="image">Image</option>
                        <option value="video">Video</option>
                        <option value="document">Document</option>
                        <option value="audio">Audio</option>
                    </select>
                </div>

                @if($searchDate || $searchKeyword || $searchAgentId || $searchType)
                <button
                    wire:click="$set('searchDate', ''); $set('searchKeyword', ''); $set('searchAgentId', ''); $set('searchType', '')"
                    class="flex items-center gap-1.5 px-3 py-2 text-xs font-bold text-red-600 bg-red-50 border border-red-100 rounded-xl hover:bg-red-100 transition-colors"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                    Clear Filters
                </button>
                @endif

                <div class="ml-auto text-xs font-semibold text-gray-400 self-end pb-2">
                    {{ $chatLogs->total() }} Log{{ $chatLogs->total() !== 1 ? 's' : '' }} Found
                </div>
            </div>
        </div>

        {{-- Log table --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200/80 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-100">
                    <thead>
                        <tr class="bg-gray-50/80 border-b border-gray-100">
                            <th class="px-5 py-3 text-left text-xs font-bold text-gray-500 uppercase tracking-wider w-36">Timestamp</th>
                            <th class="px-5 py-3 text-left text-xs font-bold text-gray-500 uppercase tracking-wider w-36">Sender</th>
                            <th class="px-5 py-3 text-left text-xs font-bold text-gray-500 uppercase tracking-wider w-40">Client / Chat</th>
                            <th class="px-5 py-3 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Message Content</th>
                            <th class="px-5 py-3 text-center text-xs font-bold text-gray-500 uppercase tracking-wider w-24">Direction</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @forelse($chatLogs as $log)
                        <tr class="hover:bg-gray-50/80 transition-colors {{ $log->is_internal ? 'bg-amber-50/30' : '' }}">
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <div class="text-xs font-bold text-gray-800">{{ $log->created_at->format('M j, Y') }}</div>
                                <div class="text-[11px] text-gray-400">{{ $log->created_at->format('g:i A') }}</div>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                @if($log->sender)
                                <div class="flex items-center gap-2">
                                    <div class="w-6 h-6 rounded-full bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold text-[10px]">
                                        {{ strtoupper(substr($log->sender->name, 0, 1)) }}
                                    </div>
                                    <span class="text-xs font-semibold text-gray-800">{{ $log->sender->name }}</span>
                                </div>
                                @else
                                <div class="flex items-center gap-2">
                                    <div class="w-6 h-6 rounded-full bg-gray-100 text-gray-500 flex items-center justify-center">
                                        <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                        </svg>
                                    </div>
                                    <span class="text-xs font-medium text-gray-600">Client</span>
                                </div>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                @php
                                    $logConv = $log->conversation;
                                    $logName = $logConv?->is_group ? ($logConv->group_name ?: 'Group') : ($logConv?->contact?->masked_name ?: $logConv?->contact?->masked_phone ?: '—');
                                    $logPhone = $logConv?->contact?->masked_phone ?? '';
                                @endphp
                                <div class="text-xs font-bold text-gray-800 truncate max-w-[140px]">{{ $logName }}</div>
                                @if($logPhone)
                                <div class="text-[11px] text-gray-400 truncate max-w-[140px]">{{ $logPhone }}</div>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 max-w-sm">
                                <p class="text-xs text-gray-700 truncate leading-relaxed">
                                    @if($log->type && $log->type !== 'text')
                                    <span class="font-semibold text-purple-600">[{{ ucfirst($log->type) }}]</span>
                                    @endif
                                    {{ $log->body ?: '(Media / No text)' }}
                                </p>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-center">
                                @if($log->is_internal)
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                                    Note
                                </span>
                                @elseif($log->sender_id)
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">
                                    Outbound
                                </span>
                                @else
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-800">
                                    Inbound
                                </span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center text-xs text-gray-400">
                                No chat logs matched your search filters.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($chatLogs->hasPages())
            <div class="px-6 py-3 border-t border-gray-100 bg-gray-50/50">
                {{ $chatLogs->links() }}
            </div>
            @endif
        </div>

    @endif

    </div>
    </div>
    </div>{{-- END MAIN CONTENT --}}

    {{-- ══════════════════════════════════════════════════════════ --}}
    {{-- DEVICE DISCONNECTED OVERLAY                                --}}
    {{-- ══════════════════════════════════════════════════════════ --}}
    <div x-show="!isDeviceConnected"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @if($isDeviceConnected) style="display: none;" @endif
         wire:key="reports-device-disconnected-overlay"
         class="absolute inset-0 z-50 flex items-center justify-center p-4 bg-black/20 backdrop-blur-[2px] select-none">

        <div class="relative w-full max-w-md bg-white rounded-3xl shadow-2xl border border-gray-100 p-7 sm:p-8 text-center pointer-events-auto transform transition-all"
             style="filter: none !important; opacity: 1 !important;"
             x-transition:enter="transition ease-out duration-200 transform"
             x-transition:enter-start="scale-95 opacity-0"
             x-transition:enter-end="scale-100 opacity-100"
             x-transition:leave="transition ease-in duration-150 transform"
             x-transition:leave-start="scale-100 opacity-100"
             x-transition:leave-end="scale-95 opacity-0">

            {{-- Floating Pulsing Offline Icon Badge --}}
            <div class="relative w-16 h-16 rounded-2xl bg-gradient-to-br from-amber-50 to-orange-50 border border-amber-200/80 flex items-center justify-center mx-auto mb-4 shadow-sm">
                <span class="absolute -top-1 -right-1 flex h-3.5 w-3.5">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-3.5 w-3.5 bg-rose-500 border-2 border-white"></span>
                </span>
                <svg class="w-8 h-8 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                </svg>
            </div>

            {{-- Offline Tag --}}
            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-50 border border-amber-200/80 text-[11px] font-bold text-amber-800 mb-2.5">
                <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                WhatsApp Offline
            </div>

            {{-- Title --}}
            <h3 class="text-lg sm:text-xl font-extrabold text-gray-900 tracking-tight mb-2">
                WhatsApp Disconnected
            </h3>

            {{-- Description --}}
            <p class="text-xs sm:text-sm text-gray-500 leading-relaxed mb-6">
                Your WhatsApp device is currently offline. Connect your device in Settings to sync live messaging metrics and chat analytics.
            </p>

            {{-- Action Buttons --}}
            <div class="flex items-center justify-center gap-2.5 w-full">
                @if ($isAdmin)
                    <a href="{{ route('settings') }}" wire:navigate
                       class="flex-1 inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-gradient-to-r from-emerald-600 via-[#00A884] to-teal-700 hover:from-emerald-700 hover:to-[#008f6f] text-white font-bold text-xs sm:text-sm transition-all shadow-md shadow-emerald-600/25 hover:shadow-lg hover:shadow-emerald-600/35 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                        </svg>
                        <span>Connect in Settings</span>
                    </a>
                @else
                    <p class="text-xs text-gray-400 font-medium">Contact your administrator to connect the WhatsApp device.</p>
                @endif

                <button wire:click="checkConnectionStatus"
                        type="button"
                        class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold text-xs sm:text-sm transition-colors cursor-pointer">
                    <svg wire:loading.remove wire:target="checkConnectionStatus" class="w-4 h-4 text-gray-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    <svg wire:loading wire:target="checkConnectionStatus" class="w-4 h-4 text-gray-600 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    <span>Retry</span>
                </button>
            </div>

            {{-- Subtle Reconnection Hint --}}
            <div class="mt-5 pt-3.5 border-t border-gray-100 flex items-center justify-center gap-1.5 text-[11px] text-gray-400">
                <svg class="w-3.5 h-3.5 text-emerald-500 animate-pulse" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                </svg>
                <span>Auto-reconnects when your device is linked</span>
            </div>
        </div>
    </div>

</div>