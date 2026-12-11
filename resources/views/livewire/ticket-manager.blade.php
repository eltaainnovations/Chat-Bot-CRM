<div class="flex-1 flex flex-col overflow-hidden bg-[#F8F9FA] crm-dash"
     x-data="{
        taskModalOpen: @entangle('showTaskModal'),
        statusBanner: {
            show: false,
            ticketNumber: '',
            status: '',
            statusLabel: '',
            message: '',
            timer: null
        },
        triggerStatusBanner(detail) {
            const data = Array.isArray(detail) ? (detail[0] || {}) : (detail || {});
            this.statusBanner.ticketNumber = data.ticket_number || '';
            this.statusBanner.status = data.status || 'open';
            this.statusBanner.statusLabel = data.status_label || (data.status ? data.status.charAt(0).toUpperCase() + data.status.slice(1) : 'Open');
            this.statusBanner.message = data.message || ('Ticket status changed to ' + this.statusBanner.statusLabel);
            this.statusBanner.show = true;
            
            if (this.statusBanner.timer) clearTimeout(this.statusBanner.timer);
            this.statusBanner.timer = setTimeout(() => {
                this.statusBanner.show = false;
            }, 4000);
        }
     }"
     @ticket-status-updated.window="triggerStatusBanner($event.detail)"
     @ticket-priority-updated.window="triggerStatusBanner($event.detail)"
     @task-created.window="taskModalOpen = false">

    <style>
    /* ══════════════════════════════════════════════════════════════════
       Tickets & Tasks Workspace — Styled Exactly Like Reports Page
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
        --shadow-hover: 0 6px 20px -2px rgba(0, 0, 0, 0.08), 0 2px 6px -1px rgba(0, 0, 0, 0.03);

        font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, system-ui, sans-serif;
        -webkit-font-smoothing: antialiased;
    }

    /* ── Stat Cards with Top-Right Corner Half-Round Cutout ───────────── */
    .crm-stat {
        position: relative;
        overflow: hidden;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius);
        box-shadow: var(--shadow);
        padding: 20px 22px;
        transition: transform .22s cubic-bezier(0.16, 1, 0.3, 1), box-shadow .22s cubic-bezier(0.16, 1, 0.3, 1), border-color .15s ease;
        text-align: left;
        width: 100%;
        display: block;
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
    .crm-stat--indigo  { --tone: #4F46E5; --tone-bg: #EEF2FF; --tone-hover: #E0E7FF; }
    .crm-stat--amber   { --tone: #D97706; --tone-bg: #FFFBEB; --tone-hover: #FEF3C7; }
    .crm-stat--rose    { --tone: #E11D48; --tone-bg: #FFF1F2; --tone-hover: #FFE4E6; }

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

    /* ── Badges & Pills from Reports Page ────────────────────────────── */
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
    .crm-pill--emerald{ background: #ECFDF5; color: #065F46; }
    .crm-pill--blue   { background: #EFF6FF; color: #1D4ED8; }
    .crm-pill--purple { background: #EEF2FF; color: #4338CA; }
    .crm-pill--indigo { background: #EEF2FF; color: #4338CA; }
    .crm-pill--amber  { background: #FFFBEB; color: #B45309; }
    .crm-pill--rose   { background: #FFF1F2; color: #9F1239; }
    .crm-pill--gray   { background: #F3F4F6; color: #4B5563; }

    /* ── Live Pulse ─────────────────────────────────────────────────── */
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

    {{-- Floating Success Popup Banner --}}
    <div x-cloak
         x-show="statusBanner.show"
         x-transition:enter="transition cubic-bezier(0.16, 1, 0.3, 1) duration-300"
         x-transition:enter-start="opacity-0 -translate-y-4 scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0 scale-100"
         x-transition:leave-end="opacity-0 -translate-y-2 scale-95"
         class="fixed top-5 left-1/2 -translate-x-1/2 z-[10000] flex items-center shadow-lg rounded-2xl border px-4 py-3 gap-3.5 max-w-md w-full bg-white/95 backdrop-blur-md border-gray-200 text-gray-800">

        <div class="w-9 h-9 rounded-xl flex items-center justify-center flex-shrink-0"
             :class="{
                 'bg-emerald-50 text-emerald-600 border border-emerald-200': statusBanner.status === 'resolved',
                 'bg-purple-50 text-purple-600 border border-purple-200': statusBanner.status === 'in_progress',
                 'bg-gray-100 text-gray-600 border border-gray-200': statusBanner.status === 'closed',
                 'bg-amber-50 text-amber-600 border border-amber-200': statusBanner.status === 'open' || !statusBanner.status
             }">
            <template x-if="statusBanner.status === 'resolved'">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </template>
            <template x-if="statusBanner.status === 'in_progress'">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
            </template>
            <template x-if="statusBanner.status === 'closed'">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            </template>
            <template x-if="statusBanner.status === 'open' || !statusBanner.status">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            </template>
        </div>

        <div class="flex-1 min-w-0">
            <div class="flex items-center gap-2 mb-0.5">
                <span class="text-xs font-mono font-bold text-gray-900" x-text="statusBanner.ticketNumber || 'Ticket'"></span>
                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full"
                      :class="{
                          'bg-emerald-50 text-emerald-700 border border-emerald-200': statusBanner.status === 'resolved',
                          'bg-purple-50 text-purple-700 border border-purple-200': statusBanner.status === 'in_progress',
                          'bg-gray-100 text-gray-700 border border-gray-200': statusBanner.status === 'closed',
                          'bg-amber-50 text-amber-700 border border-amber-200': statusBanner.status === 'open' || !statusBanner.status
                      }"
                      x-text="statusBanner.statusLabel"></span>
            </div>
            <p class="text-xs font-medium text-gray-600 truncate" x-text="statusBanner.message"></p>
        </div>

        <button type="button" 
                @click="statusBanner.show = false"
                class="p-1 rounded-lg hover:bg-gray-100 text-gray-400 hover:text-gray-600 transition-colors"
                title="Dismiss">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>

    {{-- ══════════════════════════════════════════════════════════
         PAGE HEADER & TOOLBAR (Matching Reports Page Style)
    ══════════════════════════════════════════════════════════ --}}
    <header class="bg-white border-b border-gray-200 flex-shrink-0 z-10 shadow-sm">
        <div class="w-full px-5 sm:px-7 lg:px-8 py-4">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                
                {{-- Title & Role Badge with Live Sync Indicator --}}
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-gradient-to-br from-[#16A34A] to-[#15803D] flex items-center justify-center text-white shadow-sm flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" />
                        </svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2.5">
                            <h1 class="text-xl font-extrabold text-gray-900 tracking-tight leading-tight">Tickets & Tasks Workspace</h1>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-100">
                                <span class="live-dot"></span>
                                {{ auth()->user()->hasRole('Super Admin') ? 'Super Admin' : 'Live Sync' }}
                            </span>
                        </div>
                        <p class="text-xs text-gray-500 mt-0.5">Support tickets linked to WhatsApp conversations & scheduled follow-up tasks</p>
                    </div>
                </div>

                {{-- Action controls: View Mode Tabs + Live Inbox Link --}}
                <div class="flex flex-wrap items-center gap-2.5">
                    {{-- View Mode Tabs --}}
                    <nav class="flex items-center gap-1 bg-gray-100 rounded-xl p-1 border border-gray-200/60 shadow-inner">
                        <button type="button"
                                wire:click="setViewMode('tickets')"
                                class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-all duration-150 cursor-pointer {{ $viewMode === 'tickets' ? 'bg-white text-[#16A34A] shadow-sm font-bold' : 'text-gray-600 hover:text-gray-900' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" />
                            </svg>
                            <span>Tickets Only</span>
                            @php
                                $ticketBadge = ($stats['active'] ?? 0) > 0 ? $stats['active'] : ($stats['total'] ?? 0);
                            @endphp
                            @if($ticketBadge > 0)
                            <span class="inline-flex items-center justify-center min-w-4.5 h-4.5 px-1.5 rounded-full text-[10px] font-extrabold transition-colors {{ $viewMode === 'tickets' ? 'bg-[#16A34A] text-white shadow-2xs' : 'bg-gray-200 text-gray-700' }}">
                                {{ $ticketBadge > 99 ? '99+' : $ticketBadge }}
                            </span>
                            @endif
                        </button>
                        <button type="button"
                                wire:click="setViewMode('split')"
                                class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-all duration-150 cursor-pointer {{ $viewMode === 'split' ? 'bg-white text-gray-900 shadow-sm font-bold' : 'text-gray-600 hover:text-gray-900' }}">
                            <svg class="w-3.5 h-3.5 {{ $viewMode === 'split' ? 'text-[#16A34A]' : 'text-gray-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2" />
                            </svg>
                            <span>Split View</span>
                        </button>
                        <button type="button"
                                wire:click="setViewMode('tasks')"
                                class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-all duration-150 cursor-pointer {{ $viewMode === 'tasks' ? 'bg-white text-[#16A34A] shadow-sm font-bold' : 'text-gray-600 hover:text-gray-900' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span>Tasks Only</span>
                            @php
                                $taskBadge = ($taskStats['pending'] ?? 0) > 0 ? $taskStats['pending'] : ($taskStats['total'] ?? 0);
                            @endphp
                            @if($taskBadge > 0)
                            <span class="inline-flex items-center justify-center min-w-4.5 h-4.5 px-1.5 rounded-full text-[10px] font-extrabold transition-colors {{ $viewMode === 'tasks' ? 'bg-[#16A34A] text-white shadow-2xs' : 'bg-gray-200 text-gray-700' }}">
                                {{ $taskBadge > 99 ? '99+' : $taskBadge }}
                            </span>
                            @endif
                        </button>
                    </nav>

                    {{-- Live Inbox Link Button --}}
                    <a href="{{ route('chat') }}"
                       class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-white border border-gray-200 text-gray-700 text-xs font-semibold hover:bg-gray-50 hover:border-gray-300 shadow-sm transition-all active:scale-[0.98]">
                        <svg class="w-4 h-4 text-[#16A34A]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                        </svg>
                        <span>Live Inbox</span>
                    </a>
                </div>
            </div>
        </div>
    </header>

    {{-- ══════════════════════════════════════════════════════════
         SCROLLABLE BODY
    ══════════════════════════════════════════════════════════ --}}
    <div class="flex-1 overflow-y-auto">
    <div class="w-full px-5 sm:px-7 lg:px-8 py-6 space-y-6">

        {{-- ── 1. KPI Cards with Top-Right Corner Half-Round Cutout (From Reports Page) ── --}}
        @if($viewMode === 'split')
        @php
            $splitCards = [
                [
                    'label'  => 'Total Tickets',
                    'value'  => number_format($stats['total']),
                    'tone'   => 'purple',
                    'badge'  => 'All Queue',
                    'sub'    => 'Customer inquiries',
                    'icon'   => 'M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z',
                ],
                [
                    'label'  => 'My Tickets',
                    'value'  => number_format($stats['my_tickets'] ?? 0),
                    'tone'   => 'emerald',
                    'badge'  => 'Assigned to You',
                    'sub'    => 'Active unresolved',
                    'icon'   => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z',
                ],
                [
                    'label'  => 'High Priority',
                    'value'  => number_format($stats['high']),
                    'tone'   => 'rose',
                    'badge'  => 'Critical',
                    'sub'    => 'Needs fast triage',
                    'icon'   => 'M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z',
                ],
                [
                    'label'  => 'Open Queue',
                    'value'  => number_format($stats['open']),
                    'tone'   => 'amber',
                    'badge'  => 'Pending Reply',
                    'sub'    => 'Awaiting action',
                    'icon'   => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
                ],
                [
                    'label'  => 'Tasks Pending',
                    'value'  => number_format($taskStats['pending']),
                    'tone'   => 'emerald',
                    'badge'  => 'Active To-Do',
                    'sub'    => 'Team follow-ups',
                    'icon'   => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
                ],
                [
                    'label'  => 'Due Today',
                    'value'  => number_format($taskStats['due_today']),
                    'tone'   => 'amber',
                    'badge'  => 'Today',
                    'sub'    => 'Scheduled for today',
                    'icon'   => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
                ],
                [
                    'label'  => 'Overdue Tasks',
                    'value'  => number_format($taskStats['overdue']),
                    'tone'   => 'rose',
                    'badge'  => 'Attention',
                    'sub'    => 'Past due date',
                    'icon'   => 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z',
                ],
            ];
        @endphp

        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-7 gap-4">
            @foreach($splitCards as $card)
            <div class="crm-stat crm-stat--{{ $card['tone'] }}">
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
                    <span class="crm-pill crm-pill--{{ $card['tone'] }}">
                        {{ $card['badge'] }}
                    </span>
                    <span class="text-xs text-gray-400 truncate">{{ $card['sub'] }}</span>
                </div>
            </div>
            @endforeach
        </div>

        @elseif($viewMode === 'tickets')
        @php
            $ticketCards = [
                ['label' => 'Total Tickets',   'value' => number_format($stats['total']),            'tone' => 'purple',  'badge' => 'All Time',  'sub' => 'Complete queue',       'filter_type' => '',           'filter_val' => '',        'icon' => 'M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z'],
                ['label' => 'Assigned to Me',  'value' => number_format($stats['my_tickets'] ?? 0), 'tone' => 'emerald', 'badge' => 'Active',    'sub' => 'Your workload',        'filter_type' => 'assigned',   'filter_val' => 'me',      'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
                ['label' => 'High Priority',   'value' => number_format($stats['high']),             'tone' => 'rose',    'badge' => 'Urgent',    'sub' => 'Critical issues',      'filter_type' => 'priority',   'filter_val' => 'high',    'icon' => 'M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z'],
                ['label' => 'Medium Priority', 'value' => number_format($stats['medium']),           'tone' => 'amber',   'badge' => 'Normal',    'sub' => 'Standard inquiries',   'filter_type' => 'priority',   'filter_val' => 'medium',  'icon' => 'M13 10V3L4 14h7v7l9-11h-7z'],
                ['label' => 'Low Priority',    'value' => number_format($stats['low']),              'tone' => 'green',   'badge' => 'Low',       'sub' => 'Low urgency',          'filter_type' => 'priority',   'filter_val' => 'low',     'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
                ['label' => 'Open Queue',      'value' => number_format($stats['open']),             'tone' => 'amber',   'badge' => 'Awaiting',  'sub' => 'Open requests',        'filter_type' => 'status',     'filter_val' => 'open',    'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
                ['label' => 'Resolved',        'value' => number_format($stats['resolved']),         'tone' => 'emerald', 'badge' => 'Completed', 'sub' => 'Successfully closed',  'filter_type' => 'status',     'filter_val' => 'resolved', 'icon' => 'M5 13l4 4L19 7'],
            ];
        @endphp

        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-7 gap-4">
            @foreach($ticketCards as $card)
            @php
                $isActive = ($card['filter_type'] === 'priority' && $priorityFilter === $card['filter_val'])
                         || ($card['filter_type'] === 'status'   && $statusFilter   === $card['filter_val'])
                         || ($card['filter_type'] === 'assigned' && $assignedFilter === $card['filter_val']);
            @endphp
            <div class="crm-stat crm-stat--{{ $card['tone'] }} {{ $card['filter_type'] ? 'cursor-pointer' : '' }} {{ $isActive ? 'ring-2 ring-offset-1 ring-current' : '' }}"
                 style="{{ $isActive ? 'border-color: var(--tone);' : '' }}"
                 @if($card['filter_type'] === 'priority')
                     wire:click="{{ $priorityFilter === $card['filter_val'] ? 'setPriorityFilter(\'all\')' : 'setPriorityFilter(\'' . $card['filter_val'] . '\')' }}"
                 @elseif($card['filter_type'] === 'status')
                     wire:click="{{ $statusFilter === $card['filter_val'] ? '$set(\'statusFilter\', \'all\')' : '$set(\'statusFilter\', \'' . $card['filter_val'] . '\')' }}"
                 @elseif($card['filter_type'] === 'assigned')
                     wire:click="{{ $assignedFilter === $card['filter_val'] ? '$set(\'assignedFilter\', \'all\')' : '$set(\'assignedFilter\', \'' . $card['filter_val'] . '\')' }}"
                 @endif
                 title="{{ $card['filter_type'] ? ($isActive ? 'Click to remove filter' : 'Click to filter by ' . strtolower($card['label'])) : '' }}">
                <div class="crm-stat__icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $card['icon'] }}"/></svg>
                </div>
                <div class="crm-stat__top"><p class="crm-stat__label">{{ $card['label'] }}</p></div>
                <div class="crm-stat__value">{{ $card['value'] }}</div>
                <div class="crm-stat__foot">
                    <span class="crm-pill crm-pill--{{ $card['tone'] }}">{{ $isActive ? '✓ Active' : $card['badge'] }}</span>
                    <span class="text-xs text-gray-400 truncate">{{ $card['sub'] }}</span>
                </div>
            </div>
            @endforeach
        </div>

        @else
        @php
            $taskCards = [
                ['label' => 'Total Tasks', 'value' => number_format($taskStats['total']), 'tone' => 'slate', 'badge' => 'All Tasks', 'sub' => 'Complete action items', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2'],
                ['label' => 'Pending Tasks', 'value' => number_format($taskStats['pending']), 'tone' => 'emerald', 'badge' => 'Active', 'sub' => 'Action items to-do', 'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
                ['label' => 'Due Today', 'value' => number_format($taskStats['due_today']), 'tone' => 'amber', 'badge' => 'Today', 'sub' => 'Scheduled today', 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
                ['label' => 'Overdue', 'value' => number_format($taskStats['overdue']), 'tone' => 'rose', 'badge' => 'Overdue', 'sub' => 'Past target time', 'icon' => 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z'],
                ['label' => 'Assigned to Me', 'value' => number_format($taskStats['my_tasks']), 'tone' => 'emerald', 'badge' => 'My Tasks', 'sub' => 'Your responsibilities', 'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
                ['label' => 'Completed', 'value' => number_format($taskStats['completed']), 'tone' => 'green', 'badge' => 'Archived', 'sub' => 'Done & resolved', 'icon' => 'M5 13l4 4L19 7'],
            ];
        @endphp

        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
            @foreach($taskCards as $card)
            <div class="crm-stat crm-stat--{{ $card['tone'] }}">
                <div class="crm-stat__icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $card['icon'] }}"/></svg>
                </div>
                <div class="crm-stat__top"><p class="crm-stat__label">{{ $card['label'] }}</p></div>
                <div class="crm-stat__value">{{ $card['value'] }}</div>
                <div class="crm-stat__foot">
                    <span class="crm-pill crm-pill--{{ $card['tone'] }}">{{ $card['badge'] }}</span>
                    <span class="text-xs text-gray-400 truncate">{{ $card['sub'] }}</span>
                </div>
            </div>
            @endforeach
        </div>
        @endif

        {{-- ── 2. Primary Workspace Split: Tickets Management & Tasks & Follow-ups ── --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            
            {{-- ══════════════════════════════════════════════════════════════ --}}
            {{-- LEFT COLUMN: TICKETS QUEUE                                     --}}
            {{-- ══════════════════════════════════════════════════════════════ --}}
            <div class="{{ $viewMode === 'split' ? 'lg:col-span-7 xl:col-span-7 2xl:col-span-8' : ($viewMode === 'tickets' ? 'lg:col-span-12' : 'hidden') }} {{ $viewMode === 'tasks' ? 'hidden' : 'block' }} space-y-6">
                
                {{-- Filter Toolbar (Styled Like Reports Chat Logs Toolbar) --}}
                <div class="bg-white rounded-2xl shadow-sm border border-gray-200/80 p-5">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-emerald-50 text-[#16A34A] flex items-center justify-center flex-shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/>
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900 tracking-tight">Support Tickets Queue</h3>
                                <p class="text-xs text-gray-500 font-medium">Customer requests and WhatsApp issue trackers</p>
                            </div>
                        </div>

                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                            {{ $tickets->total() }} Total Tickets
                        </span>
                    </div>

                    {{-- Toolbar Filters Row --}}
                    <div class="flex flex-wrap items-end gap-3 pt-3 border-t border-gray-100">
                        {{-- Keyword / Ticket Search --}}
                        <div class="flex-1 min-w-48">
                            <label class="block text-xs font-bold text-gray-600 mb-1.5">Search Tickets</label>
                            <div class="relative">
                                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                </svg>
                                <input
                                    wire:model.live.debounce.300ms="search"
                                    type="text"
                                    placeholder="Search ticket #, contact, phone…"
                                    class="w-full pl-9 pr-8 py-2 text-xs font-medium border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#16A34A]/30 focus:border-[#16A34A] transition-colors bg-white text-gray-800"
                                />
                                @if($search)
                                <button type="button" wire:click="$set('search', '')" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                                @endif
                            </div>
                        </div>

                        {{-- Status Filter --}}
                        <div>
                            <label class="block text-xs font-bold text-gray-600 mb-1.5">Status</label>
                            <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                                <button type="button"
                                        @click="open = !open"
                                        class="inline-flex items-center justify-between gap-2.5 px-3 py-2 text-xs font-medium border border-gray-200 rounded-xl bg-white text-gray-700 hover:border-gray-300 shadow-2xs transition-all min-w-[130px] cursor-pointer">
                                    <span>
                                        @switch($statusFilter)
                                            @case('open') Open @break
                                            @case('in_progress') In Progress @break
                                            @case('resolved') Resolved @break
                                            @case('closed') Closed @break
                                            @default All Statuses
                                        @endswitch
                                    </span>
                                    <svg class="w-3.5 h-3.5 text-gray-400 transition-transform duration-150 flex-shrink-0" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <div x-show="open"
                                     x-cloak
                                     x-transition:enter="transition ease-out duration-100"
                                     x-transition:enter-start="opacity-0 scale-95"
                                     x-transition:enter-end="opacity-100 scale-100"
                                     x-transition:leave="transition ease-in duration-75"
                                     x-transition:leave-start="opacity-100 scale-100"
                                     x-transition:leave-end="opacity-0 scale-95"
                                     class="absolute left-0 top-full mt-1.5 z-40 min-w-[140px] bg-white border border-gray-200/90 rounded-xl shadow-xl py-1 overflow-hidden"
                                     style="display: none;">
                                    @foreach(['all' => 'All Statuses', 'open' => 'Open', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed'] as $val => $lbl)
                                    <button type="button"
                                            wire:click="$set('statusFilter', '{{ $val }}')"
                                            @click="open = false"
                                            class="flex items-center w-full text-left px-3 py-2 text-xs font-semibold transition-colors {{ $statusFilter === $val ? 'bg-emerald-50 text-emerald-700 font-bold' : 'text-gray-700 hover:bg-gray-50' }}">
                                        {{ $lbl }}
                                        @if($statusFilter === $val)
                                        <svg class="ml-auto w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                        @endif
                                    </button>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        {{-- Agent Filter --}}
                        <div>
                            <label class="block text-xs font-bold text-gray-600 mb-1.5">Assignee</label>
                            @if ($isSuperAdmin)
                            <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                                <button type="button"
                                        @click="open = !open"
                                        class="inline-flex items-center justify-between gap-2.5 px-3 py-2 text-xs font-medium border border-gray-200 rounded-xl bg-white text-gray-700 hover:border-gray-300 shadow-2xs transition-all min-w-[145px] cursor-pointer">
                                    <span class="truncate max-w-[120px]">
                                        @if($assignedFilter === 'all')
                                            All Agents
                                        @elseif($assignedFilter === 'me')
                                            Assigned to Me
                                        @elseif($assignedFilter === 'unassigned')
                                            Unassigned
                                        @else
                                            {{ $agents->firstWhere('id', $assignedFilter)?->name ?? 'Agent' }}
                                        @endif
                                    </span>
                                    <svg class="w-3.5 h-3.5 text-gray-400 transition-transform duration-150 flex-shrink-0" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <div x-show="open"
                                     x-cloak
                                     x-transition:enter="transition ease-out duration-100"
                                     x-transition:enter-start="opacity-0 scale-95"
                                     x-transition:enter-end="opacity-100 scale-100"
                                     x-transition:leave="transition ease-in duration-75"
                                     x-transition:leave-start="opacity-100 scale-100"
                                     x-transition:leave-end="opacity-0 scale-95"
                                     class="absolute left-0 top-full mt-1.5 z-40 min-w-[170px] max-h-60 overflow-y-auto bg-white border border-gray-200/90 rounded-xl shadow-xl py-1"
                                     style="display: none;">
                                    <button type="button"
                                            wire:click="$set('assignedFilter', 'all')"
                                            @click="open = false"
                                            class="flex items-center w-full text-left px-3 py-2 text-xs font-semibold transition-colors {{ $assignedFilter === 'all' ? 'bg-emerald-50 text-emerald-700 font-bold' : 'text-gray-700 hover:bg-gray-50' }}">
                                        All Agents
                                        @if($assignedFilter === 'all')
                                        <svg class="ml-auto w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                        @endif
                                    </button>
                                    <button type="button"
                                            wire:click="$set('assignedFilter', 'me')"
                                            @click="open = false"
                                            class="flex items-center w-full text-left px-3 py-2 text-xs font-semibold transition-colors {{ $assignedFilter === 'me' ? 'bg-emerald-50 text-emerald-700 font-bold' : 'text-gray-700 hover:bg-gray-50' }}">
                                        Assigned to Me ({{ $stats['my_tickets'] ?? 0 }})
                                        @if($assignedFilter === 'me')
                                        <svg class="ml-auto w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                        @endif
                                    </button>
                                    <button type="button"
                                            wire:click="$set('assignedFilter', 'unassigned')"
                                            @click="open = false"
                                            class="flex items-center w-full text-left px-3 py-2 text-xs font-semibold transition-colors {{ $assignedFilter === 'unassigned' ? 'bg-emerald-50 text-emerald-700 font-bold' : 'text-gray-700 hover:bg-gray-50' }}">
                                        Unassigned
                                        @if($assignedFilter === 'unassigned')
                                        <svg class="ml-auto w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                        @endif
                                    </button>
                                    <div class="my-1 border-t border-gray-100"></div>
                                    @foreach($agents as $agent)
                                    <button type="button"
                                            wire:click="$set('assignedFilter', '{{ $agent->id }}')"
                                            @click="open = false"
                                            class="flex items-center w-full text-left px-3 py-2 text-xs font-semibold transition-colors {{ (string)$assignedFilter === (string)$agent->id ? 'bg-emerald-50 text-emerald-700 font-bold' : 'text-gray-700 hover:bg-gray-50' }}">
                                        {{ $agent->id === auth()->id() ? 'You (' . $agent->name . ')' : $agent->name }}
                                        @if((string)$assignedFilter === (string)$agent->id)
                                        <svg class="ml-auto w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                        @endif
                                    </button>
                                    @endforeach
                                </div>
                            </div>
                            @else
                            <div class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-xl bg-indigo-50 text-indigo-700 border border-indigo-200 shadow-2xs">
                                <svg class="w-3.5 h-3.5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                                👤 My Assigned Tickets ({{ $stats['total'] ?? 0 }})
                            </div>
                            @endif
                        </div>

                        {{-- Priority Pills --}}
                        <div>
                            <label class="block text-xs font-bold text-gray-600 mb-1.5">Priority</label>
                            <div class="inline-flex items-center bg-gray-100 p-1 rounded-xl border border-gray-200/60 shadow-inner">
                                <button type="button" wire:click="setPriorityFilter('all')" class="px-2.5 py-1 text-xs font-semibold rounded-lg transition-all {{ $priorityFilter === 'all' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-800' }}">All</button>
                                <button type="button" wire:click="setPriorityFilter('high')" class="px-2.5 py-1 text-xs font-semibold rounded-lg transition-all {{ $priorityFilter === 'high' ? 'bg-rose-600 text-white shadow-sm' : 'text-rose-700 hover:bg-rose-50' }}">High</button>
                                <button type="button" wire:click="setPriorityFilter('medium')" class="px-2.5 py-1 text-xs font-semibold rounded-lg transition-all {{ $priorityFilter === 'medium' ? 'bg-amber-500 text-white shadow-sm' : 'text-amber-700 hover:bg-amber-50' }}">Med</button>
                                <button type="button" wire:click="setPriorityFilter('low')" class="px-2.5 py-1 text-xs font-semibold rounded-lg transition-all {{ $priorityFilter === 'low' ? 'bg-emerald-600 text-white shadow-sm' : 'text-emerald-700 hover:bg-emerald-50' }}">Low</button>
                            </div>
                        </div>

                        @if($search || $priorityFilter !== 'all' || $statusFilter !== 'all' || $assignedFilter !== 'all')
                        <button type="button"
                                wire:click="$set('search', ''); $set('priorityFilter', 'all'); $set('statusFilter', 'all'); $set('assignedFilter', 'all')"
                                class="flex items-center gap-1.5 px-3 py-2 text-xs font-bold text-red-600 bg-red-50 border border-red-100 rounded-xl hover:bg-red-100 transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            <span>Clear</span>
                        </button>
                        @endif
                    </div>
                </div>

                {{-- Table Card (Exact Table Typography & Sizing from Reports Page) --}}
                <div class="bg-white rounded-2xl shadow-sm border border-gray-200/80">
                    @if($tickets->count() > 0)
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-100">
                            <thead>
                                <tr class="bg-gray-50/80 border-b border-gray-100">
                                    <th class="px-5 py-3 text-left text-xs font-bold text-gray-500 uppercase tracking-wider w-36 first:rounded-tl-2xl">Ticket ID</th>
                                    <th class="px-5 py-3 text-left text-xs font-bold text-gray-500 uppercase tracking-wider w-44">Client</th>
                                    <th class="px-5 py-3 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Subject & Message</th>
                                    <th class="px-5 py-3 text-center text-xs font-bold text-gray-500 uppercase tracking-wider w-24">Priority</th>
                                    <th class="px-5 py-3 text-center text-xs font-bold text-gray-500 uppercase tracking-wider w-32">Status</th>
                                    <th class="px-5 py-3 text-left text-xs font-bold text-gray-500 uppercase tracking-wider w-36">Assignee</th>
                                    <th class="px-5 py-3 text-right text-xs font-bold text-gray-500 uppercase tracking-wider w-24 last:rounded-tr-2xl">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                @foreach($tickets as $ticket)
                                @php
                                    $isMyTicket = ($ticket->assigned_to === auth()->id());
                                @endphp
                                <tr class="hover:bg-gray-50/80 transition-colors {{ $isMyTicket ? 'bg-emerald-50/25' : '' }}">
                                    
                                    {{-- Ticket ID --}}
                                    <td class="px-5 py-3.5 whitespace-nowrap">
                                        <div class="flex items-center gap-1.5">
                                            <span class="text-xs font-mono font-bold text-emerald-800 bg-emerald-50 border border-emerald-200/80 px-2 py-0.5 rounded-md">
                                                {{ $ticket->ticket_number }}
                                            </span>
                                            @if($isMyTicket)
                                            <span class="w-2 h-2 rounded-full bg-[#16A34A]" title="Assigned to you"></span>
                                            @endif
                                        </div>
                                        <div class="text-[11px] text-gray-400 mt-0.5">{{ $ticket->category ?: 'General Support' }}</div>
                                    </td>

                                    {{-- Client / Group --}}
                                    <td class="px-5 py-3.5 whitespace-nowrap">
                                        <div class="flex items-center gap-2.5">
                                            @if($ticket->conversation?->is_group)
                                                <div class="w-7 h-7 rounded-full bg-gradient-to-br from-indigo-500 to-purple-600 text-white flex items-center justify-center font-bold text-[10px] shadow-sm flex-shrink-0">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                                </div>
                                                <div class="min-w-0">
                                                    <div class="text-xs font-bold text-gray-800 truncate max-w-[130px]">
                                                        {{ $ticket->conversation->group_name ?? 'Group Chat' }}
                                                    </div>
                                                    <div class="text-[11px] text-indigo-600 truncate max-w-[130px] font-semibold">
                                                        Group Chat
                                                    </div>
                                                </div>
                                            @else
                                                <div class="w-7 h-7 rounded-full bg-gradient-to-br from-emerald-600 to-teal-700 text-white flex items-center justify-center font-bold text-[10px] shadow-sm flex-shrink-0">
                                                    {{ strtoupper(mb_substr($ticket->contact?->name ?? 'C', 0, 1)) }}
                                                </div>
                                                <div class="min-w-0">
                                                    <div class="text-xs font-bold text-gray-800 truncate max-w-[130px]">
                                                        {{ $ticket->contact?->name ?? 'WhatsApp User' }}
                                                    </div>
                                                    <div class="text-[11px] text-gray-400 truncate max-w-[130px] font-mono">
                                                        {{ $ticket->contact?->phone ?? '—' }}
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                    </td>

                                    {{-- Subject & Message Snippet --}}
                                    <td class="px-5 py-3.5 max-w-sm">
                                        <div class="text-xs font-bold text-gray-900 truncate">
                                            {{ $ticket->subject }}
                                        </div>
                                        <p class="text-xs text-gray-500 truncate mt-0.5 leading-relaxed">
                                            "{{ $ticket->description ?: ($ticket->message?->body ?? 'No message body stored') }}"
                                        </p>
                                    </td>

                                    {{-- Priority Badge --}}
                                    <td class="px-5 py-3.5 whitespace-nowrap text-center">
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $ticket->priority_badge_classes }}">
                                            <span class="w-1.5 h-1.5 rounded-full {{ $ticket->priority_dot_color }}"></span>
                                            <span>{{ $ticket->priority_label }}</span>
                                        </span>
                                    </td>

                                    {{-- Quick Change Status (Fixed Dropdown Attached Below Button, Never Clipped) --}}
                                    <td class="px-5 py-3.5 whitespace-nowrap text-center">
                                        <div class="inline-block"
                                             x-data="{
                                                 open: false,
                                                 dropPos: { top: 0, left: 0 },
                                                 toggle(e) {
                                                     if (this.open) {
                                                         this.open = false;
                                                         return;
                                                     }
                                                     const btn = e ? e.currentTarget : this.$el.querySelector('button');
                                                     const rect = btn.getBoundingClientRect();
                                                     if (window.innerHeight - rect.bottom < 170 && rect.top > 170) {
                                                         this.dropPos.top = Math.max(10, rect.top - 165);
                                                     } else {
                                                         this.dropPos.top = rect.bottom + 6;
                                                     }
                                                     this.dropPos.left = Math.max(10, Math.min(rect.left, window.innerWidth - 160));
                                                     this.open = true;
                                                 }
                                             }"
                                             @click.outside="open = false"
                                             @scroll.window.capture="open = false"
                                             @resize.window="open = false">
                                            <button type="button"
                                                    @click="toggle($event)"
                                                    wire:loading.class="opacity-50 cursor-wait"
                                                    wire:target="updateTicketStatus({{ $ticket->id }},'')"
                                                    class="inline-flex items-center gap-1.5 pl-2.5 pr-2 py-1 rounded-full text-xs font-bold border cursor-pointer transition-all select-none {{ $ticket->status_badge_classes }}"
                                                    title="Change ticket status">
                                                <span>{{ $ticket->status_label }}</span>
                                                <svg class="w-3 h-3 opacity-70 flex-shrink-0 transition-transform duration-150" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                            </button>
                                            <div x-show="open"
                                                 x-cloak
                                                 x-transition:enter="transition ease-out duration-100"
                                                 x-transition:enter-start="opacity-0 scale-95"
                                                 x-transition:enter-end="opacity-100 scale-100"
                                                 x-transition:leave="transition ease-in duration-75"
                                                 x-transition:leave-start="opacity-100 scale-100"
                                                 x-transition:leave-end="opacity-0 scale-95"
                                                 :style="`top: ${dropPos.top}px; left: ${dropPos.left}px;`"
                                                 class="fixed z-[9999] min-w-[135px] bg-white border border-gray-200/90 rounded-xl shadow-xl py-1 overflow-hidden text-left"
                                                 style="display: none;">
                                                @foreach(['open' => 'Open', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed'] as $val => $lbl)
                                                <button type="button"
                                                        wire:click="updateTicketStatus({{ $ticket->id }}, '{{ $val }}')"
                                                        @click="open = false"
                                                        class="flex items-center w-full text-left px-3 py-2 text-xs font-semibold transition-colors {{ $ticket->status === $val ? 'bg-gray-100 text-gray-900' : 'text-gray-700 hover:bg-gray-50' }}">
                                                    {{ $lbl }}
                                                    @if($ticket->status === $val)
                                                    <svg class="ml-auto w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                                    @endif
                                                </button>
                                                @endforeach
                                            </div>
                                        </div>
                                    </td>

                                    {{-- Assigned Agent --}}
                                    <td class="py-3.5 px-5 whitespace-nowrap text-left">
                                        @if ($isSuperAdmin)
                                        <div class="inline-block"
                                             x-data="{
                                                 open: false,
                                                 dropPos: { top: 0, left: 0 },
                                                 toggle(e) {
                                                     if (this.open) {
                                                         this.open = false;
                                                         return;
                                                     }
                                                     const btn = e ? e.currentTarget : this.$el.querySelector('button');
                                                     const rect = btn.getBoundingClientRect();
                                                     if (window.innerHeight - rect.bottom < 220 && rect.top > 220) {
                                                         this.dropPos.top = Math.max(10, rect.top - 215);
                                                     } else {
                                                         this.dropPos.top = rect.bottom + 6;
                                                     }
                                                     this.dropPos.left = Math.max(10, Math.min(rect.left, window.innerWidth - 190));
                                                     this.open = true;
                                                 }
                                             }"
                                             @click.outside="open = false"
                                             @scroll.window.capture="open = false"
                                             @resize.window="open = false">
                                            <button type="button"
                                                    @click="toggle($event)"
                                                    wire:loading.class="opacity-50 cursor-wait"
                                                    wire:target="updateTicketAssignee"
                                                    class="inline-flex items-center gap-1.5 pl-2.5 pr-2 py-1 rounded-full text-xs font-semibold border cursor-pointer transition-all select-none {{ $ticket->assigned_to ? ($isMyTicket ? 'bg-indigo-50 text-indigo-700 border-indigo-200 hover:bg-indigo-100 shadow-2xs font-bold' : 'bg-gray-50 text-gray-700 border-gray-200 hover:bg-gray-100') : 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100' }}"
                                                    title="Change assigned agent">
                                                <span class="w-1.5 h-1.5 rounded-full {{ $ticket->assigned_to ? ($isMyTicket ? 'bg-indigo-600' : 'bg-gray-500') : 'bg-amber-500' }}"></span>
                                                <span class="max-w-[100px] truncate">{{ $ticket->assigned_to ? ($ticket->assigned_to === auth()->id() ? 'You' : ($agents->firstWhere('id', $ticket->assigned_to)?->name ?? 'Agent')) : 'Unassigned' }}</span>
                                                <svg class="w-3 h-3 opacity-60 flex-shrink-0 transition-transform duration-150" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                            </button>
                                            <div x-show="open"
                                                 x-cloak
                                                 x-transition:enter="transition ease-out duration-100"
                                                 x-transition:enter-start="opacity-0 scale-95"
                                                 x-transition:enter-end="opacity-100 scale-100"
                                                 x-transition:leave="transition ease-in duration-75"
                                                 x-transition:leave-start="opacity-100 scale-100"
                                                 x-transition:leave-end="opacity-0 scale-95"
                                                 :style="`top: ${dropPos.top}px; left: ${dropPos.left}px;`"
                                                 class="fixed z-[9999] min-w-[190px] max-h-60 overflow-y-auto bg-white border border-gray-200/90 rounded-xl shadow-xl py-1 text-left"
                                                 style="display: none;">
                                                <button type="button"
                                                        wire:click="updateTicketAssignee({{ $ticket->id }}, '')"
                                                        @click="open = false"
                                                        class="flex items-center w-full text-left px-3 py-2 text-xs font-semibold transition-colors {{ !$ticket->assigned_to ? 'bg-gray-100 text-gray-900 font-bold' : 'text-gray-500 hover:bg-gray-50' }}">
                                                    <span>Unassigned</span>
                                                    @if(!$ticket->assigned_to)
                                                    <svg class="ml-auto w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                                    @endif
                                                </button>
                                                @foreach($agents as $agent)
                                                <button type="button"
                                                        wire:click="updateTicketAssignee({{ $ticket->id }}, '{{ $agent->id }}')"
                                                        @click="open = false"
                                                        class="flex items-center w-full text-left px-3 py-2 text-xs font-semibold transition-colors {{ $ticket->assigned_to === $agent->id ? 'bg-indigo-50 text-indigo-800 font-bold' : 'text-gray-700 hover:bg-gray-50' }}">
                                                    <span class="truncate">{{ $agent->id === auth()->id() ? 'You (' . $agent->name . ')' : $agent->name }}</span>
                                                    @if($ticket->assigned_to === $agent->id)
                                                    <svg class="ml-auto w-3.5 h-3.5 text-indigo-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                                    @endif
                                                </button>
                                                @endforeach
                                            </div>
                                        </div>
                                        @else
                                        <span class="inline-flex items-center gap-1.5 text-[11px] font-bold py-1 px-2.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200">
                                            <svg class="w-3 h-3 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                            </svg>
                                            <span>{{ $ticket->assigned_to ? ($ticket->assigned_to === auth()->id() ? 'Assigned to You' : ($agents->firstWhere('id', $ticket->assigned_to)?->name ?? 'Assigned')) : 'Unassigned' }}</span>
                                        </span>
                                        @endif
                                    </td>

                                    {{-- Actions --}}
                                    <td class="px-5 py-3.5 whitespace-nowrap text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <a href="{{ route('chat', ['conversation' => $ticket->conversation_id]) }}"
                                               title="Open WhatsApp Conversation"
                                               class="p-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 transition-colors">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                                </svg>
                                            </a>

                                            <button type="button"
                                                    wire:click="openTicketDetail({{ $ticket->id }})"
                                                    title="View or Edit Ticket Details"
                                                    class="p-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 transition-colors">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- Pagination Footer --}}
                    <div class="px-6 py-3 border-t border-gray-100 bg-gray-50/50 rounded-b-2xl flex items-center justify-between">
                        <span class="text-xs font-semibold text-gray-500">
                            Showing {{ $tickets->firstItem() ?? 0 }} to {{ $tickets->lastItem() ?? 0 }} of {{ $tickets->total() }} tickets
                        </span>
                        <div>
                            {{ $tickets->links() }}
                        </div>
                    </div>

                    @else
                    <div class="px-6 py-14 text-center">
                        <div class="w-12 h-12 rounded-2xl bg-emerald-50 text-[#16A34A] flex items-center justify-center mx-auto mb-3 shadow-sm">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" />
                            </svg>
                        </div>
                        <h4 class="text-sm font-bold text-gray-900 mb-1">No Tickets Found</h4>
                        <p class="text-xs text-gray-400 max-w-sm mx-auto">No tickets matched your search filters. Convert any customer chat message into a support ticket directly from the live inbox.</p>
                        @if($search || $priorityFilter !== 'all' || $statusFilter !== 'all' || $assignedFilter !== 'all')
                        <button type="button"
                                wire:click="$set('search', ''); $set('priorityFilter', 'all'); $set('statusFilter', 'all'); $set('assignedFilter', 'all')"
                                class="mt-4 px-3.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-semibold rounded-xl transition-colors">
                            Reset All Filters
                        </button>
                        @endif
                    </div>
                    @endif
                </div>
            </div>

            {{-- ══════════════════════════════════════════════════════════════ --}}
            {{-- RIGHT COLUMN: TASKS & FOLLOW-UPS                               --}}
            {{-- ══════════════════════════════════════════════════════════════ --}}
            <div class="{{ $viewMode === 'split' ? 'lg:col-span-5 xl:col-span-5 2xl:col-span-4' : ($viewMode === 'tasks' ? 'lg:col-span-12' : 'hidden') }} {{ $viewMode === 'tickets' ? 'hidden' : 'block' }} space-y-6">
                
                {{-- Tasks Header & Quick Filters Card --}}
                <div class="bg-white rounded-2xl shadow-sm border border-gray-200/80 p-5">
                    <div class="flex items-center justify-between gap-3 mb-4">
                        <div class="flex items-center gap-3">
                            @if($viewMode === 'tasks')
                            <button type="button"
                                    wire:click="setViewMode('split')"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-gray-200 bg-white hover:bg-gray-50 text-gray-700 text-xs font-bold transition-all shadow-2xs cursor-pointer hover:border-gray-300 active:scale-[0.98]"
                                    title="Switch back to Split View">
                                <svg class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
                                <span>Split View</span>
                            </button>
                            @endif

                            <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center flex-shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900 tracking-tight">
                                    {{ $viewMode === 'tasks' ? 'Tasks & Follow-ups Workspace' : 'Tasks & Follow-ups' }}
                                </h3>
                                <p class="text-xs text-gray-500 font-medium">
                                    {{ $viewMode === 'tasks' ? 'Full view of scheduled tasks, customer callbacks, and action items' : 'Action items, callbacks, and scheduled tasks' }}
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-100">
                                {{ $taskStats['pending'] }} Pending
                            </span>
                            <button type="button"
                                    @click="taskModalOpen = true; $wire.openCreateTaskModal()"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-[#16A34A] hover:bg-[#15803D] text-white shadow-sm transition-all active:scale-[0.98] cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                                <span>Add Task</span>
                            </button>
                        </div>
                    </div>

                    {{-- Navigation Tabs / Filters --}}
                    <div class="flex flex-wrap items-center gap-1.5 pt-3 border-t border-gray-100 text-xs font-semibold">
                        <button type="button"
                                wire:click="setTaskFilter('all')"
                                class="px-3 py-1.5 rounded-lg transition-all {{ $taskFilter === 'all' ? 'bg-gray-900 text-white shadow-sm' : 'bg-gray-100 text-gray-600 hover:text-gray-900' }}">
                            All ({{ $taskStats['total'] }})
                        </button>
                        <button type="button"
                                wire:click="setTaskFilter('today')"
                                class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg transition-all {{ $taskFilter === 'today' ? 'bg-amber-600 text-white shadow-sm' : 'bg-amber-50 text-amber-800 hover:bg-amber-100' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                            <span>Today ({{ $taskStats['due_today'] }})</span>
                        </button>
                        <button type="button"
                                wire:click="setTaskFilter('overdue')"
                                class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg transition-all {{ $taskFilter === 'overdue' ? 'bg-rose-600 text-white shadow-sm' : 'bg-rose-50 text-rose-800 hover:bg-rose-100' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            <span>Overdue ({{ $taskStats['overdue'] }})</span>
                        </button>
                        <button type="button"
                                wire:click="setTaskFilter('me')"
                                class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg transition-all {{ $taskFilter === 'me' ? 'bg-[#16A34A] text-white shadow-sm' : 'bg-emerald-50 text-emerald-800 hover:bg-emerald-100' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            <span>Mine ({{ $taskStats['my_tasks'] }})</span>
                        </button>
                        <button type="button"
                                wire:click="setTaskFilter('completed')"
                                class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg transition-all {{ $taskFilter === 'completed' ? 'bg-teal-600 text-white shadow-sm' : 'bg-gray-100 text-gray-600 hover:text-gray-900' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            <span>Done ({{ $taskStats['completed'] }})</span>
                        </button>
                    </div>
                </div>

                {{-- Task Items List --}}
                <div class="bg-white rounded-2xl shadow-sm border border-gray-200/80 p-5">
                    @php
                        $displayTasks = ($viewMode === 'split') ? $tasks->take(3) : $tasks;
                    @endphp

                    @if($displayTasks->count() > 0)
                    <div class="{{ $viewMode === 'tasks' ? 'grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3.5' : 'space-y-3' }} max-h-[calc(100vh-360px)] overflow-y-auto pr-1">
                        @foreach($displayTasks as $task)
                        @php
                            $isCompleted = ($task->status === 'completed');
                            $isMyTask = ($task->assigned_to === auth()->id());
                        @endphp
                        <div class="p-3.5 rounded-xl border border-gray-100 bg-gray-50/50 flex items-start gap-3.5 hover:bg-white hover:shadow-sm transition-all {{ $isCompleted ? 'opacity-60' : '' }}"
                             wire:key="task-card-{{ $task->id }}">
                            
                            {{-- Checkbox --}}
                            <button type="button"
                                    wire:click="toggleTaskComplete({{ $task->id }})"
                                    class="mt-0.5 w-5 h-5 rounded-md flex items-center justify-center transition-all flex-shrink-0 cursor-pointer border {{ $isCompleted ? 'bg-emerald-600 border-emerald-600 text-white' : 'border-gray-300 hover:border-emerald-500 bg-white hover:bg-emerald-50 text-transparent hover:text-emerald-500' }}"
                                    title="{{ $isCompleted ? 'Mark as to-do' : 'Mark as completed' }}">
                                <svg class="w-3.5 h-3.5 {{ $isCompleted ? 'text-white' : 'currentColor' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                </svg>
                            </button>

                            {{-- Task Details --}}
                            <div class="flex-1 min-w-0">
                                {{-- Badges Row --}}
                                <div class="flex flex-wrap items-center gap-1.5 mb-1.5 text-[11px]">
                                    <span class="px-2 py-0.5 rounded-md font-semibold bg-gray-100 text-gray-700">
                                        {{ $task->type_label }}
                                    </span>

                                    <span class="px-2 py-0.5 rounded-md font-bold border {{ $task->priority_badge_classes }}">
                                        {{ ucfirst($task->priority) }}
                                    </span>

                                    @if($task->due_at)
                                        @if($task->is_overdue)
                                             <span class="px-2 py-0.5 rounded-md font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                                 Overdue ({{ $task->due_at->diffForHumans() }})
                                             </span>
                                        @elseif($task->is_due_today)
                                             <span class="px-2 py-0.5 rounded-md font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                                 Today, {{ $task->due_at->format('h:i A') }}
                                             </span>
                                        @else
                                             <span class="px-2 py-0.5 rounded-md font-medium bg-gray-100 text-gray-600">
                                                 {{ $task->formatted_due }}
                                             </span>
                                        @endif
                                    @endif
                                </div>

                                {{-- Title --}}
                                <div class="text-xs font-bold {{ $isCompleted ? 'line-through text-gray-400' : 'text-gray-900' }} leading-snug">
                                    {{ $task->title }}
                                </div>

                                {{-- Sub-Info --}}
                                <div class="flex flex-wrap items-center justify-between gap-2 mt-2 pt-2 border-t border-gray-100 text-[11px] text-gray-500">
                                    <div class="flex items-center gap-2">
                                        @if($task->contact)
                                        <span class="font-bold text-gray-800 flex items-center gap-1">
                                            <span class="text-gray-400">Client:</span>
                                            <span class="truncate max-w-[120px]">{{ $task->contact->name }}</span>
                                        </span>
                                        <span class="text-gray-300">·</span>
                                        @elseif($task->conversation?->is_group)
                                        <span class="font-bold text-indigo-700 flex items-center gap-1">
                                            <span class="text-gray-400">Group:</span>
                                            <span class="truncate max-w-[120px]">{{ $task->conversation->group_name ?? 'Group Chat' }}</span>
                                        </span>
                                        <span class="text-gray-300">·</span>
                                        @endif

                                        <span class="font-semibold {{ $isMyTask ? 'text-[#16A34A] font-bold' : 'text-gray-500' }}">
                                            {{ $isMyTask ? 'Assigned to You' : ($task->assignedUser?->name ?? 'Unassigned') }}
                                        </span>
                                    </div>

                                    <div class="flex items-center gap-2">
                                        @if($task->conversation_id)
                                        <a href="{{ route('chat', ['conversation' => $task->conversation_id]) }}"
                                           class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-bold transition-colors">
                                            <span>Chat</span>
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                                        </a>
                                        @endif

                                        <button type="button"
                                                wire:click="deleteTask({{ $task->id }})"
                                                wire:confirm="Are you sure you want to remove this task?"
                                                class="text-gray-400 hover:text-rose-600 transition-colors p-0.5 cursor-pointer"
                                                title="Delete task">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @endforeach
                    </div>

                    {{-- Split View Footer: "View All Tasks" trigger --}}
                    @if($viewMode === 'split')
                    <div class="pt-3.5 mt-3 border-t border-gray-100 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-1.5 text-xs text-gray-500 font-medium">
                            <svg class="w-3.5 h-3.5 text-emerald-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                            <span>
                                @if($tasks->count() > 3)
                                    Showing <strong class="text-gray-800">3</strong> of <strong class="text-gray-800">{{ $tasks->count() }}</strong> tasks
                                @else
                                    Showing <strong class="text-gray-800">{{ $tasks->count() }}</strong> {{ Str::plural('task', $tasks->count()) }}
                                @endif
                            </span>
                        </div>

                        <button type="button"
                                wire:click="setViewMode('tasks')"
                                class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-xl text-xs font-bold bg-gray-900 hover:bg-gray-800 text-white shadow-xs hover:shadow-sm transition-all active:scale-[0.98] cursor-pointer group">
                            <span>View All Tasks</span>
                            @if($taskStats['total'] > 0)
                                <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-white/20 text-white font-mono font-bold group-hover:bg-white/30 transition-colors">
                                    {{ $taskStats['total'] }}
                                </span>
                            @endif
                            <svg class="w-3.5 h-3.5 text-gray-300 group-hover:translate-x-0.5 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                        </button>
                    </div>
                    @endif

                    @else
                    <div class="py-12 px-4 text-center">
                        <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-2.5">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <h4 class="text-xs font-bold text-gray-900 mb-0.5">No Tasks in This View</h4>
                        <p class="text-xs text-gray-400 max-w-xs mx-auto">Click "Add Task" to schedule client callbacks, follow-ups, or action items.</p>
                        <div class="flex items-center justify-center gap-2 mt-3.5">
                            <button type="button"
                                    @click="taskModalOpen = true; $wire.openCreateTaskModal()"
                                    class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl text-xs font-bold bg-[#16A34A] hover:bg-[#15803D] text-white shadow-sm transition-all active:scale-[0.98] cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                                <span>Create Task</span>
                            </button>
                            @if($taskFilter !== 'all')
                            <button type="button"
                                    wire:click="setTaskFilter('all')"
                                    class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-semibold rounded-xl transition-colors">
                                Show All
                            </button>
                            @endif
                        </div>
                    </div>
                    @endif
                </div>
            </div>

        </div>

    </div>
    </div>

    {{-- ══════════════════════════════════════════════════════════
         TICKET DETAIL MODAL (Matching Reports Dialogs)
    ══════════════════════════════════════════════════════════ --}}
    @if($showDetailModal && $selectedTicket)
    <div class="fixed inset-0 z-[130] flex items-center justify-center p-4 bg-gray-900/50 backdrop-blur-xs transition-opacity"
         @keydown.escape.window="$wire.closeTicketDetail()">
        
        <div class="fixed inset-0" wire:click="closeTicketDetail"></div>

        <div class="relative bg-white rounded-2xl shadow-xl border border-gray-200 w-full max-w-xl overflow-hidden z-10 flex flex-col max-h-[92vh]">
            {{-- Modal Header --}}
            <div class="px-6 py-4 bg-gray-900 text-white flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <span class="text-xs font-mono font-bold tracking-tight bg-white/10 px-2.5 py-1 rounded-lg">{{ $selectedTicket->ticket_number }}</span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $selectedTicket->priority_badge_classes }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ $selectedTicket->priority_dot_color }}"></span>
                        {{ $selectedTicket->priority_label }} Priority
                    </span>
                </div>
                <button type="button" wire:click="closeTicketDetail" class="text-gray-400 hover:text-white p-1 rounded-lg hover:bg-white/10 transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            {{-- Modal Body --}}
            <div class="p-6 overflow-y-auto space-y-5 flex-1">
                {{-- Subject & Customer Banner --}}
                <div class="bg-gray-50 rounded-xl p-4 border border-gray-200">
                    <h3 class="text-sm font-bold text-gray-900 mb-1">{{ $selectedTicket->subject }}</h3>
                    <div class="flex items-center flex-wrap gap-2 text-xs text-gray-600 mt-2">
                        @if($selectedTicket->conversation?->is_group)
                            <span class="font-bold text-gray-800 flex items-center gap-1">
                                <svg class="w-3.5 h-3.5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                {{ $selectedTicket->conversation->group_name ?? 'Group Chat' }}
                            </span>
                            <span class="text-gray-300">·</span>
                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700">Group Chat</span>
                        @else
                            <span class="font-bold text-gray-800">{{ $selectedTicket->contact?->name ?? 'WhatsApp User' }}</span>
                            <span class="text-gray-300">·</span>
                            <span class="font-mono text-gray-500">{{ $selectedTicket->contact?->phone ?? '—' }}</span>
                        @endif
                        <span class="text-gray-300">·</span>
                        <span class="text-gray-400">Created {{ $selectedTicket->created_at->diffForHumans() }}</span>
                    </div>
                </div>

                {{-- WhatsApp Message Context --}}
                <div>
                    <label class="block text-xs font-bold text-gray-600 mb-1.5">WhatsApp Message Context</label>
                    <div class="bg-emerald-50/50 border border-emerald-100 rounded-xl p-3.5 text-xs text-gray-800 leading-relaxed">
                        "{{ $selectedTicket->description ?: ($selectedTicket->message?->body ?? 'No message body stored') }}"
                    </div>
                </div>

                {{-- Priority and Status Dropdowns --}}
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1.5">Priority</label>
                        <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                            <button type="button"
                                    @click="open = !open"
                                    class="w-full flex items-center justify-between px-3 py-2 text-xs font-semibold rounded-xl border border-gray-200 bg-white text-gray-800 hover:border-gray-300 transition-all cursor-pointer">
                                <span>{{ match($detailPriority) { 'high' => 'High Priority', 'medium' => 'Medium Priority', 'low' => 'Low Priority', default => ucfirst($detailPriority) . ' Priority' } }}</span>
                                <svg class="w-3.5 h-3.5 text-gray-400 transition-transform duration-150 flex-shrink-0" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="open"
                                 x-cloak
                                 x-transition:enter="transition ease-out duration-100"
                                 x-transition:enter-start="opacity-0 scale-95"
                                 x-transition:enter-end="opacity-100 scale-100"
                                 x-transition:leave="transition ease-in duration-75"
                                 x-transition:leave-start="opacity-100 scale-100"
                                 x-transition:leave-end="opacity-0 scale-95"
                                 class="absolute left-0 top-full mt-1 z-30 w-full bg-white border border-gray-200/90 rounded-xl shadow-lg py-1"
                                 style="display: none;">
                                @foreach(['high' => 'High Priority', 'medium' => 'Medium Priority', 'low' => 'Low Priority'] as $dpval => $dplbl)
                                <button type="button"
                                        wire:click="$set('detailPriority', '{{ $dpval }}')"
                                        @click="open = false"
                                        class="flex items-center w-full text-left px-3 py-2 text-xs font-semibold transition-colors {{ $detailPriority === $dpval ? 'bg-emerald-50 text-emerald-700 font-bold' : 'text-gray-700 hover:bg-gray-50' }}">
                                    {{ $dplbl }}
                                    @if($detailPriority === $dpval)
                                    <svg class="ml-auto w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                    @endif
                                </button>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1.5">Status</label>
                        <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                            <button type="button"
                                    @click="open = !open"
                                    class="w-full flex items-center justify-between px-3 py-2 text-xs font-semibold rounded-xl border border-gray-200 bg-white text-gray-800 hover:border-gray-300 transition-all cursor-pointer">
                                <span>{{ match($detailStatus) { 'open' => 'Open', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed', default => ucfirst(str_replace('_', ' ', $detailStatus)) } }}</span>
                                <svg class="w-3.5 h-3.5 text-gray-400 transition-transform duration-150 flex-shrink-0" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="open"
                                 x-cloak
                                 x-transition:enter="transition ease-out duration-100"
                                 x-transition:enter-start="opacity-0 scale-95"
                                 x-transition:enter-end="opacity-100 scale-100"
                                 x-transition:leave="transition ease-in duration-75"
                                 x-transition:leave-start="opacity-100 scale-100"
                                 x-transition:leave-end="opacity-0 scale-95"
                                 class="absolute left-0 top-full mt-1 z-30 w-full bg-white border border-gray-200/90 rounded-xl shadow-lg py-1"
                                 style="display: none;">
                                @foreach(['open' => 'Open', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed'] as $dsval => $dslbl)
                                <button type="button"
                                        wire:click="$set('detailStatus', '{{ $dsval }}')"
                                        @click="open = false"
                                        class="flex items-center w-full text-left px-3 py-2 text-xs font-semibold transition-colors {{ $detailStatus === $dsval ? 'bg-emerald-50 text-emerald-700 font-bold' : 'text-gray-700 hover:bg-gray-50' }}">
                                    {{ $dslbl }}
                                    @if($detailStatus === $dsval)
                                    <svg class="ml-auto w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                    @endif
                                </button>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Assignee --}}
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">Assigned Agent</label>
                    @if ($isSuperAdmin)
                        <select wire:model="detailAssignedTo"
                                class="w-full px-3 py-2 text-xs font-medium rounded-xl border border-gray-300 bg-white outline-none focus:border-indigo-500">
                            <option value="">Unassigned</option>
                            @foreach($agents as $agent)
                                <option value="{{ $agent->id }}">{{ $agent->name }}</option>
                            @endforeach
                        </select>
                    @else
                        <div class="w-full px-3 py-2 text-xs font-semibold rounded-xl border border-gray-200 bg-gray-50 text-indigo-700 flex items-center justify-between">
                            <span class="flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                                👤 Assigned to You
                            </span>
                            <span class="text-[10px] text-gray-400 font-normal uppercase tracking-wider">Read-only</span>
                        </div>
                    @endif
                </div>

                {{-- Internal Notes --}}
                <div>
                    <label class="block text-xs font-bold text-gray-600 mb-1.5">Internal Team Notes</label>
                    <textarea wire:model="detailNotes"
                              rows="3"
                              placeholder="Notes visible only to team members…"
                              class="w-full px-3.5 py-2 text-xs rounded-xl border border-gray-200 focus:ring-2 focus:ring-[#16A34A]/30 focus:border-[#16A34A] outline-none resize-none"></textarea>
                </div>

                {{-- Resolution Notes --}}
                <div>
                    <label class="block text-xs font-bold text-gray-600 mb-1.5">Resolution Notes (When Closing)</label>
                    <textarea wire:model="detailResolution"
                              rows="2"
                              placeholder="How was this ticket resolved?…"
                              class="w-full px-3.5 py-2 text-xs rounded-xl border border-gray-200 focus:ring-2 focus:ring-[#16A34A]/30 focus:border-[#16A34A] outline-none resize-none"></textarea>
                </div>
            </div>

            {{-- Modal Footer --}}
            <div class="px-6 py-3.5 bg-gray-50 border-t border-gray-200 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <a href="{{ route('chat', ['conversation' => $selectedTicket->conversation_id]) }}"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-[#16A34A] hover:bg-[#15803D] text-white rounded-xl text-xs font-bold shadow-sm transition-all">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                        <span>Jump to Chat</span>
                    </a>
                    @if ($isSuperAdmin)
                    <button type="button"
                            @click="taskModalOpen = true; $wire.openCreateTaskForTicket({{ $selectedTicket->id }})"
                            class="inline-flex items-center gap-1.5 px-3 py-2 text-xs text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-xl transition-colors font-bold border border-emerald-200 cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                        <span>Add Task</span>
                    </button>
                    <button type="button"
                            wire:click="deleteTicket({{ $selectedTicket->id }})"
                            wire:confirm="Are you sure you want to delete this ticket?"
                            class="px-2.5 py-2 text-xs text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded-xl transition-colors font-medium cursor-pointer">
                        Delete
                    </button>
                    @endif
                </div>

                <div class="flex items-center gap-2">
                    <button type="button"
                            wire:click="closeTicketDetail"
                            class="px-4 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900 rounded-xl hover:bg-gray-100 transition-colors cursor-pointer">
                        Cancel
                    </button>
                    <button type="button"
                            wire:click="saveTicketDetail"
                            class="px-5 py-2 bg-[#16A34A] hover:bg-[#15803D] text-white text-xs font-bold rounded-xl shadow-sm transition-colors cursor-pointer">
                        Save Changes
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- ══════════════════════════════════════════════════════════
         CREATE NEW TASK POPUP / MODAL
    ══════════════════════════════════════════════════════════ --}}
    <div x-show="taskModalOpen"
         x-cloak
         style="display: none;"
         class="fixed inset-0 z-[140] flex items-center justify-center p-4 bg-gray-900/60 backdrop-blur-xs"
         x-transition:enter="transition ease-out duration-100"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-75"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @keydown.escape.window="if (taskModalOpen) { taskModalOpen = false; $wire.closeCreateTaskModal(); }">
        
        {{-- Backdrop dismiss --}}
        <div class="fixed inset-0" @click="taskModalOpen = false; $wire.closeCreateTaskModal()"></div>

        <div class="relative bg-white rounded-2xl shadow-2xl border border-gray-200/90 w-full max-w-lg overflow-hidden z-10 flex flex-col max-h-[92vh]"
             x-transition:enter="transition ease-out duration-100"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-75"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95">
            
            {{-- Modal Header --}}
            <div class="px-6 py-4 bg-gradient-to-r from-emerald-600 to-teal-600 text-white flex items-center justify-between shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-white/20 text-white flex items-center justify-center flex-shrink-0 backdrop-blur-xs shadow-2xs">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-white tracking-tight">Create New Task</h3>
                        <p class="text-xs text-emerald-100 font-medium">Schedule follow-up, client callback, or team action item</p>
                    </div>
                </div>
                <button type="button"
                        @click="taskModalOpen = false; $wire.closeCreateTaskModal()"
                        class="text-white/80 hover:text-white p-1.5 rounded-lg hover:bg-white/15 transition-colors cursor-pointer"
                        title="Close (Esc)">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            {{-- Modal Form Body --}}
            <form wire:submit.prevent="createTask" class="flex flex-col flex-1 overflow-hidden">
                <div class="p-6 overflow-y-auto space-y-4 flex-1 text-xs">
                    
                    {{-- Task Title --}}
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                            Task Title / Action Item <span class="text-rose-500">*</span>
                        </label>
                        <input type="text"
                               wire:model="taskTitle"
                               placeholder="e.g., Call customer regarding quotation discount, review contract..."
                               autofocus
                               class="w-full px-3.5 py-2.5 text-xs font-medium rounded-xl border {{ $errors->has('taskTitle') ? 'border-rose-400 focus:ring-rose-200' : 'border-gray-300 focus:ring-emerald-500/20 focus:border-[#16A34A]' }} outline-none focus:ring-2 bg-white text-gray-900 placeholder-gray-400 transition-all shadow-2xs" />
                        @error('taskTitle')
                            <p class="text-[11px] font-semibold text-rose-500 mt-1 flex items-center gap-1">
                                <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                <span>{{ $message }}</span>
                            </p>
                        @enderror
                    </div>

                    {{-- Type & Priority Grid --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        {{-- Task Type --}}
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                Task Type
                            </label>
                            <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                                <button type="button"
                                        @click="open = !open"
                                        class="w-full flex items-center justify-between px-3.5 py-2.5 text-xs font-semibold rounded-xl border border-gray-200 bg-white text-gray-800 hover:border-gray-300 transition-all cursor-pointer shadow-2xs">
                                    <span class="flex items-center gap-1.5">
                                        <span>{{ match($taskType) {
                                            'follow_up' => '💬 Follow-up',
                                            'call'      => '📞 Phone Call',
                                            'reminder'  => '⏰ Reminder',
                                            'payment'   => '💳 Payment Verification',
                                            'to_do'     => '📋 To-Do / Action Item',
                                            default     => ucfirst(str_replace('_', ' ', $taskType))
                                        } }}</span>
                                    </span>
                                    <svg class="w-3.5 h-3.5 text-gray-400 transition-transform duration-150 flex-shrink-0" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <div x-show="open"
                                     x-cloak
                                     x-transition:enter="transition ease-out duration-100"
                                     x-transition:enter-start="opacity-0 scale-95"
                                     x-transition:enter-end="opacity-100 scale-100"
                                     x-transition:leave="transition ease-in duration-75"
                                     x-transition:leave-start="opacity-100 scale-100"
                                     x-transition:leave-end="opacity-0 scale-95"
                                     class="absolute left-0 top-full mt-1 z-30 w-full bg-white border border-gray-200 rounded-xl shadow-xl py-1"
                                     style="display: none;">
                                    @php
                                        $types = [
                                            'follow_up' => ['💬', 'Follow-up'],
                                            'call'      => ['📞', 'Phone Call'],
                                            'reminder'  => ['⏰', 'Reminder'],
                                            'payment'   => ['💳', 'Payment Verification'],
                                            'to_do'     => ['📋', 'To-Do / Action Item'],
                                        ];
                                    @endphp
                                    @foreach($types as $tKey => $tMeta)
                                    <button type="button"
                                            wire:click="$set('taskType', '{{ $tKey }}')"
                                            @click="open = false"
                                            class="flex items-center w-full text-left px-3.5 py-2 text-xs font-semibold transition-colors {{ $taskType === $tKey ? 'bg-emerald-50 text-emerald-700 font-bold' : 'text-gray-700 hover:bg-gray-50' }}">
                                        <span class="mr-2">{{ $tMeta[0] }}</span>
                                        <span>{{ $tMeta[1] }}</span>
                                        @if($taskType === $tKey)
                                        <svg class="ml-auto w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                        @endif
                                    </button>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        {{-- Priority Level --}}
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                Priority Level
                            </label>
                            <div class="grid grid-cols-4 gap-1">
                                @php
                                    $priorities = [
                                        'urgent' => ['label' => 'Urgent', 'active' => 'bg-rose-50 text-rose-700 border-rose-300 ring-1 ring-rose-400 font-bold', 'dot' => 'bg-rose-500'],
                                        'high'   => ['label' => 'High',   'active' => 'bg-amber-50 text-amber-700 border-amber-300 ring-1 ring-amber-400 font-bold', 'dot' => 'bg-amber-500'],
                                        'medium' => ['label' => 'Medium', 'active' => 'bg-sky-50 text-sky-700 border-sky-300 ring-1 ring-sky-400 font-bold',       'dot' => 'bg-sky-500'],
                                        'low'    => ['label' => 'Low',    'active' => 'bg-emerald-50 text-emerald-700 border-emerald-300 ring-1 ring-emerald-400 font-bold', 'dot' => 'bg-emerald-500'],
                                    ];
                                @endphp
                                @foreach($priorities as $pKey => $pMeta)
                                <button type="button"
                                        wire:click="$set('taskPriority', '{{ $pKey }}')"
                                        class="flex items-center justify-center gap-1 py-2 px-1 rounded-xl text-[11px] font-semibold border transition-all cursor-pointer {{ $taskPriority === $pKey ? $pMeta['active'] : 'bg-gray-50 text-gray-600 border-gray-200 hover:bg-gray-100 hover:text-gray-900' }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $pMeta['dot'] }}"></span>
                                    <span>{{ $pMeta['label'] }}</span>
                                </button>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    {{-- Due Date & Time with Quick Presets --}}
                    <div class="p-3.5 rounded-xl bg-gray-50/80 border border-gray-200/90 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider">
                                Due Date & Time
                            </label>
                            
                            {{-- Quick Preset Buttons --}}
                            <div class="flex items-center gap-1">
                                <button type="button" wire:click="setTaskDueDatePreset('today')" class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-white hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 border border-gray-200 text-gray-700 transition-colors shadow-2xs cursor-pointer">Today</button>
                                <button type="button" wire:click="setTaskDueDatePreset('tomorrow')" class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-white hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 border border-gray-200 text-gray-700 transition-colors shadow-2xs cursor-pointer">Tomorrow</button>
                                <button type="button" wire:click="setTaskDueDatePreset('in_2_days')" class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-white hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 border border-gray-200 text-gray-700 transition-colors shadow-2xs cursor-pointer">+2 Days</button>
                                <button type="button" wire:click="setTaskDueDatePreset('next_monday')" class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-white hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 border border-gray-200 text-gray-700 transition-colors shadow-2xs cursor-pointer">Next Mon</button>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <span class="text-[10px] text-gray-500 font-medium mb-1 block">Scheduled Date</span>
                                <input type="date"
                                       wire:model="taskDueDate"
                                       class="w-full px-3 py-2 text-xs font-semibold rounded-xl border border-gray-300 bg-white text-gray-800 outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-[#16A34A] shadow-2xs" />
                            </div>
                            <div>
                                <span class="text-[10px] text-gray-500 font-medium mb-1 block">Scheduled Time</span>
                                <input type="time"
                                       wire:model="taskDueTime"
                                       class="w-full px-3 py-2 text-xs font-semibold rounded-xl border border-gray-300 bg-white text-gray-800 outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-[#16A34A] shadow-2xs" />
                            </div>
                        </div>
                    </div>

                    {{-- Assignee & Contact Association --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        {{-- Assignee --}}
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                Assigned Agent
                            </label>
                            <select wire:model="taskAssignedTo"
                                    class="w-full px-3.5 py-2.5 text-xs font-medium rounded-xl border border-gray-300 bg-white text-gray-800 outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-[#16A34A] shadow-2xs">
                                @foreach($agents as $agent)
                                    <option value="{{ $agent->id }}">
                                        {{ $agent->id === auth()->id() ? 'You (' . $agent->name . ')' : $agent->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Link Contact --}}
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                Link Client / Contact (Optional)
                            </label>
                            
                            @php
                                $selectedContact = $taskContactId ? \App\Models\Contact::find($taskContactId) : null;
                            @endphp

                            @if($selectedContact)
                                <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-xs">
                                    <div class="flex items-center gap-2 truncate">
                                        <div class="w-6 h-6 rounded-full bg-emerald-600 text-white flex items-center justify-center text-[10px] font-bold flex-shrink-0">
                                            {{ strtoupper(substr($selectedContact->name ?: $selectedContact->phone, 0, 1)) }}
                                        </div>
                                        <div class="truncate">
                                            <span class="font-bold text-emerald-900 block truncate">{{ $selectedContact->name ?: 'Customer' }}</span>
                                            <span class="text-[10px] text-emerald-700 font-mono block">{{ \App\Models\Contact::formatPhone($selectedContact->phone) }}</span>
                                        </div>
                                    </div>
                                    <button type="button"
                                            wire:click="selectTaskContact(null)"
                                            class="p-1 text-emerald-600 hover:text-rose-600 rounded-md transition-colors cursor-pointer"
                                            title="Unlink Contact">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                    </button>
                                </div>
                            @else
                                <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                                    <div class="relative">
                                        <input type="text"
                                               wire:model.live.debounce.250ms="taskContactSearch"
                                               @focus="open = true"
                                               placeholder="Search name or phone..."
                                               class="w-full pl-8 pr-3.5 py-2.5 text-xs font-medium rounded-xl border border-gray-300 bg-white text-gray-800 placeholder-gray-400 outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-[#16A34A] shadow-2xs" />
                                        <svg class="w-3.5 h-3.5 text-gray-400 absolute left-2.5 top-3.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    </div>

                                    <div x-show="open"
                                         x-cloak
                                         class="absolute left-0 top-full mt-1 z-30 w-full max-h-48 overflow-y-auto bg-white border border-gray-200 rounded-xl shadow-xl py-1 text-xs">
                                        @forelse($this->suggestedContacts as $contact)
                                        <button type="button"
                                                wire:click="selectTaskContact({{ $contact->id }})"
                                                @click="open = false"
                                                class="flex items-center justify-between w-full text-left px-3 py-1.5 hover:bg-emerald-50 transition-colors cursor-pointer">
                                            <span class="font-bold text-gray-900 truncate">{{ $contact->name ?: 'Customer' }}</span>
                                            <span class="text-[10px] text-gray-500 font-mono ml-2">{{ \App\Models\Contact::formatPhone($contact->phone) }}</span>
                                        </button>
                                        @empty
                                        <div class="px-3 py-2 text-center text-gray-400 text-[11px]">
                                            No matching contacts found
                                        </div>
                                        @endforelse
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>

                    {{-- Description / Notes --}}
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                            Notes & Details (Optional)
                        </label>
                        <textarea wire:model="taskDescription"
                                  rows="2"
                                  placeholder="Add context, instructions, ticket details, or specific things to follow-up on..."
                                  class="w-full px-3.5 py-2 text-xs rounded-xl border border-gray-300 focus:ring-2 focus:ring-emerald-500/20 focus:border-[#16A34A] outline-none resize-none bg-white text-gray-800 placeholder-gray-400 transition-all shadow-2xs"></textarea>
                    </div>

                </div>

                {{-- Modal Footer --}}
                <div class="px-6 py-3.5 bg-gray-50 border-t border-gray-200 flex items-center justify-between">
                    <span class="text-[11px] text-gray-400 font-medium">
                        * Required field
                    </span>

                    <div class="flex items-center gap-2">
                        <button type="button"
                                @click="taskModalOpen = false; $wire.closeCreateTaskModal()"
                                class="px-4 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900 rounded-xl hover:bg-gray-100 transition-colors cursor-pointer">
                            Cancel
                        </button>

                        <button type="submit"
                                wire:loading.attr="disabled"
                                class="inline-flex items-center gap-1.5 px-5 py-2 bg-[#16A34A] hover:bg-[#15803D] text-white text-xs font-bold rounded-xl shadow-sm transition-all active:scale-[0.98] cursor-pointer disabled:opacity-50">
                            <svg wire:loading.remove wire:target="createTask" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                            <svg wire:loading wire:target="createTask" class="animate-spin w-3.5 h-3.5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                            <span wire:loading.remove wire:target="createTask">Create Task</span>
                            <span wire:loading wire:target="createTask">Saving...</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
