<div class="flex-1 flex flex-col h-full bg-[#F0F2F5] overflow-hidden select-none relative"
     wire:poll.60s.visible="checkDueScheduledStatuses"
     x-data="{
        previewModalOpen: false,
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
        },
        activeTab: @entangle('statusType'),
        textColors: [
            { bg: '#00A884', name: 'WhatsApp Teal' },
            { bg: '#7042a3', name: 'Royal Purple' },
            { bg: '#2b4d82', name: 'Deep Sapphire' },
            { bg: '#d65342', name: 'Coral Sunset' },
            { bg: '#121b22', name: 'Midnight Dark' },
            { bg: '#e67e22', name: 'Amber Glow' }
        ],
        selectedColor: @entangle('textBgColor'),
        showDeleteConfirm: false,
        deleteTargetId: null,

        confirmDelete(id) {
            this.deleteTargetId = id;
            this.showDeleteConfirm = true;
        },
        executeDelete() {
            if (this.deleteTargetId) {
                $wire.deleteStatus(this.deleteTargetId);
                this.showDeleteConfirm = false;
                this.deleteTargetId = null;
            }
        }
     }">

    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    {{-- MAIN STATUS CONTENT (Faded & Locked when disconnected)                 --}}
    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    <div class="flex-1 flex flex-col h-full overflow-hidden transition-all duration-300 {{ !$isDeviceConnected ? 'status-disconnected-locked' : '' }}"
         :class="{ 'status-disconnected-locked': !isDeviceConnected }">

    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    {{-- 1. HEADER BAR & STATS                                                  --}}
    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    <div class="bg-white border-b border-gray-200 px-4 sm:px-6 py-4 flex-shrink-0">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center space-x-3">
                <div class="w-10 h-10 rounded-full bg-emerald-50 border border-emerald-200/70 flex items-center justify-center text-[#00A884] flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="9" stroke-linecap="round" stroke-dasharray="4 3"/>
                        <circle cx="12" cy="12" r="2.5" fill="currentColor"/>
                    </svg>
                </div>
                <div>
                    <h1 class="text-xl font-semibold text-gray-900">WhatsApp Status Updates</h1>
                    <p class="text-sm text-gray-500 mt-0.5">Broadcast photos, videos, scheduled posts, and text stories to your contacts</p>
                </div>
            </div>

            <div class="flex items-center gap-2.5">
                {{-- 3-DAY STORIES BUTTON (FEATURE #2) --}}
                <button type="button"
                        wire:click="openThreeDayStories"
                        wire:loading.attr="disabled"
                        title="Watch all status stories published in the last 3 days in an interactive slideshow"
                        class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-gradient-to-r from-[#00A884] to-[#008f6f] hover:from-[#008f6f] hover:to-[#007a5e] text-white shadow-sm transition-all duration-150 cursor-pointer active:scale-95 group">
                    <div class="relative flex items-center justify-center">
                        <span class="w-4 h-4 rounded-full border-2 border-white/80 border-t-transparent animate-spin" wire:loading wire:target="openThreeDayStories"></span>
                        <svg wire:loading.remove wire:target="openThreeDayStories" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <span>Watch 3-Day Stories</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[11px] font-bold bg-white/20 text-white">
                        {{ $stats['three_days'] }}
                    </span>
                </button>

                {{-- Status active pill --}}
                @if(isset($connectedDevices) && $connectedDevices->isNotEmpty())
                    @foreach($connectedDevices as $cDev)
                        <span class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 shadow-2xs" title="{{ $cDev->label }}: {{ $cDev->display_name }}">
                            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                            <span>Slot #{{ $cDev->slot_number }}: +{{ $cDev->phone_number }}</span>
                        </span>
                    @endforeach
                @else
                    <span class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        Broadcast Active
                    </span>
                @endif
            </div>
        </div>

    {{-- Custom Scoped Layout Styles for Guaranteed Grid Rendering and Hover Glow --}}
    <style>
        /* Disconnected Locked State: background status page looks softly blurred, visible & read-only */
        .status-disconnected-locked {
            filter: blur(2px) !important;
            opacity: 0.75 !important;
            pointer-events: none !important;
            user-select: none !important;
            cursor: not-allowed !important;
            transition: all 0.3s ease !important;
        }

        .status-stats-grid {
            display: grid !important;
            grid-template-columns: repeat(5, minmax(0, 1fr)) !important;
            gap: 0.75rem !important;
        }
        @media (max-width: 1080px) {
            .status-stats-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
            }
        }
        @media (max-width: 640px) {
            .status-stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            }
        }
        .status-cards-grid {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 1rem !important;
        }
        @media (max-width: 768px) {
            .status-cards-grid {
                grid-template-columns: 1fr !important;
            }
        }

        /* Ambient Glow & Smooth Lift on Hover */
        .stat-card-glow {
            background: #ffffff !important;
            border: 1px solid #e5e7eb !important;
            border-radius: 0.75rem !important;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.04) !important;
            transition: transform 0.2s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.2s cubic-bezier(0.16, 1, 0.3, 1), border-color 0.2s ease !important;
        }
        .stat-card-glow:hover {
            transform: translateY(-2px) !important;
        }
        .stat-card-blue:hover {
            border-color: #93c5fd !important;
            box-shadow: 0 8px 24px -4px rgba(59, 130, 246, 0.22), 0 0 14px 0 rgba(59, 130, 246, 0.12) !important;
        }
        .stat-card-emerald:hover {
            border-color: #86efac !important;
            box-shadow: 0 8px 24px -4px rgba(16, 185, 129, 0.22), 0 0 14px 0 rgba(16, 185, 129, 0.12) !important;
        }
        .stat-card-teal:hover {
            border-color: #5eead4 !important;
            box-shadow: 0 8px 24px -4px rgba(20, 184, 166, 0.22), 0 0 14px 0 rgba(20, 184, 166, 0.12) !important;
        }
        .stat-card-amber:hover {
            border-color: #fcd34d !important;
            box-shadow: 0 8px 24px -4px rgba(245, 158, 11, 0.22), 0 0 14px 0 rgba(245, 158, 11, 0.12) !important;
        }
        .stat-card-purple:hover {
            border-color: #d8b4fe !important;
            box-shadow: 0 8px 24px -4px rgba(168, 85, 247, 0.22), 0 0 14px 0 rgba(168, 85, 247, 0.12) !important;
        }
    </style>

    {{-- Stats Cards Row (5 Columns) --}}
    <div class="status-stats-grid mt-4 pt-3.5 border-t border-gray-100">
        {{-- Total Posted --}}
        <div class="stat-card-glow stat-card-blue px-3.5 py-2.5 flex items-center justify-between cursor-pointer group"
             wire:click="setFilter('all')"
             title="View all status updates">
            <div class="min-w-0 pr-2">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 truncate">Total Posted</p>
                <p class="text-xl font-bold text-gray-900 mt-0.5 leading-none">{{ $stats['total'] }}</p>
            </div>
            <div class="w-9 h-9 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center flex-shrink-0 border border-blue-100 group-hover:bg-blue-100/70 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M18 20V10M12 20V4M6 20v-6"/>
                </svg>
            </div>
        </div>

        {{-- Active (24h) --}}
        <div class="stat-card-glow stat-card-emerald px-3.5 py-2.5 flex items-center justify-between cursor-pointer group"
             wire:click="setFilter('active')"
             title="Filter statuses active in the last 24h">
            <div class="min-w-0 pr-2">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-emerald-700 truncate">Active (24h)</p>
                <p class="text-xl font-bold text-emerald-800 mt-0.5 leading-none">{{ $stats['active'] }}</p>
            </div>
            <div class="w-9 h-9 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center flex-shrink-0 border border-emerald-100 group-hover:bg-emerald-100/70 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="9"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2"/>
                </svg>
            </div>
        </div>

        {{-- 3-Day Stories --}}
        <div class="stat-card-glow stat-card-teal px-3.5 py-2.5 flex items-center justify-between cursor-pointer group"
             wire:click="setFilter('three_days')"
             title="Filter statuses from the last 3 days">
            <div class="min-w-0 pr-2">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-teal-700 truncate">3-Day Stories</p>
                <p class="text-xl font-bold text-teal-800 mt-0.5 leading-none">{{ $stats['three_days'] }}</p>
            </div>
            <div class="w-9 h-9 rounded-lg bg-teal-50 text-[#00A884] flex items-center justify-center flex-shrink-0 border border-teal-100 group-hover:bg-teal-100/70 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25"/>
                </svg>
            </div>
        </div>

        {{-- Scheduled Queue --}}
        <div class="stat-card-glow stat-card-amber px-3.5 py-2.5 flex items-center justify-between cursor-pointer group"
             wire:click="setFilter('scheduled')"
             title="Filter scheduled status broadcasts">
            <div class="min-w-0 pr-2">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-amber-700 truncate">Scheduled</p>
                <p class="text-xl font-bold text-amber-800 mt-0.5 leading-none">{{ $stats['scheduled'] }}</p>
            </div>
            <div class="w-9 h-9 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center flex-shrink-0 border border-amber-100 group-hover:bg-amber-100/70 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/>
                </svg>
            </div>
        </div>

        {{-- Repeat for 3 Days --}}
        <div class="stat-card-glow stat-card-purple px-3.5 py-2.5 flex items-center justify-between cursor-pointer group"
             wire:click="setFilter('recurring')"
             title="Filter statuses set to auto-repeat for 3 days">
            <div class="min-w-0 pr-2">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-purple-700 truncate">Repeat 3 Days</p>
                <p class="text-xl font-bold text-purple-800 mt-0.5 leading-none">{{ $stats['recurring'] }}</p>
            </div>
            <div class="w-9 h-9 rounded-lg bg-purple-50 text-purple-600 flex items-center justify-center flex-shrink-0 border border-purple-100 group-hover:bg-purple-100/70 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99"/>
                </svg>
            </div>
        </div>
    </div>
    </div>

    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    {{-- 2. MAIN WORKSPACE (2-COLUMN BALANCED LAYOUT)                           --}}
    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    <div class="flex-1 overflow-y-auto p-4 sm:p-6">
        <div class="max-w-7xl mx-auto grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

            {{-- ───────────────────────────────────────────────────────────── --}}
            {{-- LEFT PANEL (5 COLS): STATUS COMPOSER                          --}}
            {{-- ───────────────────────────────────────────────────────────── --}}
            <div class="lg:col-span-5 space-y-4">

                {{-- ───────── Line / Device Switcher (when multiple connected devices > 1) ───────── --}}
                @if(isset($connectedDevices) && count($connectedDevices) > 1)
                    <div class="p-2.5 px-4 bg-white border border-gray-200/90 rounded-2xl shadow-2xs flex items-center justify-between flex-wrap gap-2.5">
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-gray-500 pl-0.5">Switch Line:</span>
                            <div class="flex items-center gap-1.5 flex-wrap">
                                @foreach($connectedDevices as $cDev)
                                    @php
                                        $isSelected = ($targetLine === (string)$cDev->phone_number || $targetLine === (string)$cDev->device_id || ($targetLine === '' && $loop->first));
                                        $rawName = $cDev->display_name ?: '';
                                        if (empty($rawName) || preg_match('/^\+?\d{7,20}$/', trim($rawName)) || $rawName === 'WhatsApp User') {
                                            $labelName = !empty($cDev->phone_number) ? '+' . ltrim($cDev->phone_number, '+') : ($cDev->label ?? "Slot #{$cDev->slot_number}");
                                        } else {
                                            $labelName = $rawName;
                                        }
                                    @endphp
                                    <button
                                        type="button"
                                        wire:click="selectTargetLine('{{ $cDev->phone_number ?: $cDev->device_id }}')"
                                        class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-semibold transition-all cursor-pointer {{ $isSelected ? 'bg-emerald-50 text-emerald-950 border border-emerald-400 shadow-2xs ring-2 ring-emerald-500/20 font-bold' : 'bg-gray-50 text-gray-600 hover:text-gray-900 hover:bg-gray-100 border border-gray-200/80' }}">

                                        {{-- Round Profile Avatar --}}
                                        <div class="relative w-6 h-6 rounded-full overflow-hidden shrink-0 border {{ $isSelected ? 'border-emerald-500 ring-1 ring-emerald-500/30' : 'border-gray-200' }}">
                                            @if(!empty($cDev->avatar_url))
                                                <img src="{{ $cDev->avatar_url }}" alt="{{ $labelName }}" class="w-full h-full object-cover rounded-full">
                                            @else
                                                <div class="w-full h-full bg-gradient-to-br from-emerald-600 to-teal-700 text-white flex items-center justify-center font-bold text-[10px] rounded-full">
                                                    {{ mb_substr($cDev->display_name ?? 'W', 0, 1, 'UTF-8') }}
                                                </div>
                                            @endif
                                            <span class="absolute bottom-0 right-0 w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        </div>

                                        {{-- Name --}}
                                        <span class="truncate max-w-[120px]">{{ $labelName }}</span>

                                        {{-- Active Indicator Dot --}}
                                        @if($isSelected)
                                            <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                                        @endif
                                    </button>
                                @endforeach

                                {{-- All Lines (Both) --}}
                                <button
                                    type="button"
                                    wire:click="selectTargetLine('all')"
                                    title="Broadcast status to all connected numbers simultaneously"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold transition-all cursor-pointer {{ $targetLine === 'all' ? 'bg-emerald-50 text-emerald-950 border border-emerald-400 shadow-2xs ring-2 ring-emerald-500/20 font-bold' : 'bg-gray-50 text-gray-600 hover:text-gray-900 hover:bg-gray-100 border border-gray-200/80' }}">
                                    <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                                    <span>All Lines (Both)</span>
                                    @if($targetLine === 'all')
                                        <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                                    @endif
                                </button>
                            </div>
                        </div>
                    </div>
                @endif

                <div class="bg-white rounded-xl shadow-xs border border-gray-200 overflow-hidden">
                    
                    {{-- Card Header --}}
                    <div class="px-5 py-3.5 bg-gray-50/70 border-b border-gray-200 flex items-center justify-between flex-wrap gap-2">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-sm font-semibold text-gray-800">New Status Update</h2>
                            @if(isset($connectedDevices) && count($connectedDevices) > 1)
                                @php
                                    $activeDev = $connectedDevices->first(fn($d) => (string)$d->phone_number === (string)$targetLine || (string)$d->device_id === (string)$targetLine);
                                @endphp
                                @if($targetLine === 'all')
                                    <span class="text-[11px] font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-md flex items-center gap-1">
                                        <svg class="w-3 h-3 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                                        Broadcasting on All Lines
                                    </span>
                                @elseif($activeDev)
                                    <span class="text-[11px] font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-md flex items-center gap-1">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Line: {{ $activeDev->display_name ?: ('Slot #' . $activeDev->slot_number) }}
                                    </span>
                                @endif
                            @endif
                        </div>
                        <span class="text-xs text-gray-500 font-medium bg-white border border-gray-200 px-2.5 py-0.5 rounded-full">
                            All Contacts
                        </span>
                    </div>

                    <form wire:submit="uploadStatus" class="p-5 space-y-4">
                        
                        {{-- 1. Status Type Selector Tabs --}}
                        <div class="flex p-1 bg-gray-100 rounded-lg">
                            <button type="button"
                                    wire:click="setStatusType('text')"
                                    @click="activeTab = 'text'"
                                    :class="activeTab === 'text' ? 'bg-white text-gray-900 shadow-xs font-semibold' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                    class="flex-1 py-2 text-xs sm:text-sm rounded-md transition-all flex items-center justify-center gap-1.5 cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                </svg>
                                <span>Text Story</span>
                            </button>

                            <button type="button"
                                    wire:click="setStatusType('image')"
                                    @click="activeTab = 'image'"
                                    :class="activeTab === 'image' ? 'bg-white text-gray-900 shadow-xs font-semibold' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                    class="flex-1 py-2 text-xs sm:text-sm rounded-md transition-all flex items-center justify-center gap-1.5 cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                                <span>Photo</span>
                            </button>

                            <button type="button"
                                    wire:click="setStatusType('video')"
                                    @click="activeTab = 'video'"
                                    :class="activeTab === 'video' ? 'bg-white text-gray-900 shadow-xs font-semibold' : 'text-gray-600 hover:text-gray-900 font-medium'"
                                    class="flex-1 py-2 text-xs sm:text-sm rounded-md transition-all flex items-center justify-center gap-1.5 cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                                </svg>
                                <span>Video</span>
                            </button>
                        </div>

                        {{-- ── TAB A: TEXT STATUS COMPOSER ── --}}
                        <div x-show="activeTab === 'text'" x-cloak class="space-y-3.5">
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-gray-700 mb-1.5">Story Message</label>
                                <div class="relative rounded-lg overflow-hidden border border-gray-300 transition-all focus-within:ring-2 focus-within:ring-[#00A884] focus-within:border-transparent">
                                    <textarea wire:model.live.debounce.150ms="textContent"
                                              rows="4"
                                              maxlength="1000"
                                              placeholder="Type status message to broadcast..."
                                              class="w-full p-3 text-sm resize-none outline-none border-none focus:ring-0 text-gray-800 placeholder-gray-400 leading-relaxed"></textarea>
                                    <div class="px-3 py-1.5 bg-gray-50 border-t border-gray-200 flex items-center justify-between text-xs text-gray-500">
                                        <span>Visible for 24 hours</span>
                                        <span class="font-medium text-gray-600" x-text="($wire.textContent ? $wire.textContent.length : 0) + ' / 1000'"></span>
                                    </div>
                                </div>
                                @error('textContent') <span class="text-red-500 text-xs mt-1 block font-medium">{{ $message }}</span> @enderror
                            </div>

                            {{-- WhatsApp Status Color Picker --}}
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-gray-700 mb-1.5">Background Theme</label>
                                <div class="flex items-center gap-2.5">
                                    <template x-for="c in textColors" :key="c.bg">
                                        <button type="button"
                                                @click="selectedColor = c.bg; $wire.setBgColor(c.bg)"
                                                :style="'background-color: ' + c.bg"
                                                :title="c.name"
                                                class="w-8 h-8 rounded-full transition-transform hover:scale-105 flex items-center justify-center shadow-xs cursor-pointer relative"
                                                :class="selectedColor === c.bg ? 'ring-2 ring-offset-2 ring-gray-900 scale-105' : ''">
                                            <svg x-show="selectedColor === c.bg" class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                            </svg>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>

                        {{-- ── TAB B & C: MEDIA (IMAGE / VIDEO) COMPOSER ── --}}
                        <div x-show="activeTab === 'image' || activeTab === 'video'" x-cloak class="space-y-3.5">
                            <label class="block text-xs font-semibold uppercase tracking-wider text-gray-700 mb-1"
                                   x-text="activeTab === 'image' ? 'Select Photo / Graphic' : 'Select Video File'"></label>
                            
                            {{-- Dropzone / Upload Box --}}
                            <div class="border-2 border-dashed border-gray-300 hover:border-[#00A884] rounded-xl p-5 text-center transition-colors bg-gray-50/60 hover:bg-gray-50 relative group">
                                @if($mediaFile)
                                    <div class="flex flex-col items-center">
                                        @if($statusType === 'image')
                                            <div class="w-24 h-24 rounded-lg overflow-hidden shadow-xs border border-emerald-500 mb-2 relative">
                                                <img src="{{ $mediaFile->temporaryUrl() }}" class="w-full h-full object-cover">
                                            </div>
                                        @else
                                            <div class="w-24 h-24 rounded-lg bg-purple-50 text-purple-600 flex items-center justify-center border border-purple-300 mb-2">
                                                <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                                                </svg>
                                            </div>
                                        @endif
                                        <p class="text-xs font-semibold text-gray-900 truncate max-w-xs">{{ $mediaFile->getClientOriginalName() }}</p>
                                        <p class="text-[11px] text-gray-500 mt-0.5">{{ round($mediaFile->getSize() / 1024, 1) }} KB</p>
                                        <button type="button"
                                                wire:click="$set('mediaFile', null)"
                                                class="mt-2 px-2.5 py-1 bg-red-50 text-red-600 hover:bg-red-100 rounded-md text-xs font-medium transition-colors cursor-pointer">
                                            Remove file
                                        </button>
                                    </div>
                                @else
                                    <div class="space-y-2 flex flex-col items-center">
                                        <div class="w-10 h-10 rounded-full bg-emerald-50 text-[#00A884] flex items-center justify-center">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                                            </svg>
                                        </div>
                                        <div>
                                            <label for="status-file-upload" class="cursor-pointer text-xs sm:text-sm font-semibold text-[#00A884] hover:underline">
                                                Click to upload
                                                <input id="status-file-upload" wire:model="mediaFile" type="file" class="sr-only" :accept="activeTab === 'image' ? 'image/*' : 'video/mp4,video/mkv,video/avi,video/quicktime,video/webm'">
                                            </label>
                                            <span class="text-xs sm:text-sm text-gray-500"> or drag and drop</span>
                                        </div>
                                        <p class="text-xs text-gray-400"
                                           x-text="activeTab === 'image' ? 'JPG, PNG, WebP up to 25MB' : 'MP4, MOV, WebM up to 25MB'"></p>
                                    </div>
                                @endif

                                {{-- Upload Progress Indicator --}}
                                <div wire:loading wire:target="mediaFile" class="absolute inset-0 bg-white/95 rounded-xl flex items-center justify-center backdrop-blur-xs">
                                    <div class="flex items-center gap-2 text-xs font-semibold text-[#00A884]">
                                        <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                                        </svg>
                                        Uploading media...
                                    </div>
                                </div>
                            </div>
                            @error('mediaFile') <span class="text-red-500 text-xs mt-1 block font-medium">{{ $message }}</span> @enderror

                            {{-- Caption Input --}}
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-gray-700 mb-1">Caption (Optional)</label>
                                <input type="text"
                                       wire:model="caption"
                                       maxlength="500"
                                       placeholder="Add a caption..."
                                       class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 outline-none focus:ring-2 focus:ring-[#00A884] focus:border-transparent text-gray-800 placeholder-gray-400">
                                @error('caption') <span class="text-red-500 text-xs mt-1 block font-medium">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        {{-- ── 2. SCHEDULE FOR LATER OPTION (FEATURE #1) ── --}}
                        <div class="p-3 bg-amber-50/60 border border-amber-200/80 rounded-xl space-y-2.5 transition-all">
                            <div class="flex items-start gap-2.5">
                                <input id="is-scheduled-check"
                                       wire:model.live="isScheduled"
                                       type="checkbox"
                                       class="mt-0.5 h-4 w-4 text-amber-600 focus:ring-amber-500 border-gray-300 rounded cursor-pointer">
                                <label for="is-scheduled-check" class="cursor-pointer text-xs select-none flex-1">
                                    <span class="font-semibold text-gray-900 flex items-center gap-1.5">
                                        Schedule for Later
                                        <span class="text-[10px] bg-amber-100 text-amber-800 px-1.5 py-0.5 rounded font-medium">Auto-Broadcast</span>
                                    </span>
                                    <span class="text-gray-500 block mt-0.5 leading-normal">
                                        Set a date & time to automatically publish this status update.
                                    </span>
                                </label>
                            </div>

                            @if($isScheduled)
                                <div class="pt-2 border-t border-amber-200/60 space-y-2.5 animate-fadeIn">
                                    <div>
                                        <label class="block text-[11px] font-semibold uppercase tracking-wider text-amber-900 mb-1">
                                            Select Broadcast Date & Time
                                        </label>
                                        <input type="datetime-local"
                                               wire:model="scheduledAt"
                                               class="w-full px-3 py-2 text-xs sm:text-sm rounded-lg border border-amber-300 bg-white outline-none focus:ring-2 focus:ring-amber-500 focus:border-transparent text-gray-800 shadow-2xs font-mono">
                                        @error('scheduledAt')
                                            <span class="text-red-600 text-xs mt-1 block font-medium">{{ $message }}</span>
                                        @enderror
                                    </div>

                                    {{-- Quick Preset Chips --}}
                                    <div>
                                        <p class="text-[11px] font-medium text-gray-500 mb-1.5">Quick Presets:</p>
                                        <div class="flex flex-wrap gap-1.5">
                                            <button type="button"
                                                    wire:click="setSchedulePreset('+1h')"
                                                    class="px-2 py-1 bg-white hover:bg-amber-100 border border-amber-200 rounded text-[11px] font-medium text-amber-900 transition-colors cursor-pointer">
                                                +1 Hour
                                            </button>
                                            <button type="button"
                                                    wire:click="setSchedulePreset('tonight')"
                                                    class="px-2 py-1 bg-white hover:bg-amber-100 border border-amber-200 rounded text-[11px] font-medium text-amber-900 transition-colors cursor-pointer">
                                                Tonight 8 PM
                                            </button>
                                            <button type="button"
                                                    wire:click="setSchedulePreset('tomorrow_morning')"
                                                    class="px-2 py-1 bg-white hover:bg-amber-100 border border-amber-200 rounded text-[11px] font-medium text-amber-900 transition-colors cursor-pointer">
                                                Tomorrow 9 AM
                                            </button>
                                            <button type="button"
                                                    wire:click="setSchedulePreset('tomorrow_evening')"
                                                    class="px-2 py-1 bg-white hover:bg-amber-100 border border-amber-200 rounded text-[11px] font-medium text-amber-900 transition-colors cursor-pointer">
                                                Tomorrow 6 PM
                                            </button>
                                        </div>
                                    </div>

                                    @if(!empty($scheduledAt))
                                        <div class="flex items-center gap-1.5 text-[11px] text-amber-800 bg-amber-100/70 px-2.5 py-1.5 rounded-md">
                                            <svg class="w-3.5 h-3.5 flex-shrink-0 text-amber-600" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                            </svg>
                                            <span>Will broadcast automatically on <strong>{{ \Carbon\Carbon::parse($scheduledAt)->format('M d, Y \a\t h:i A') }}</strong></span>
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>

                        {{-- ── 3. AUTO-REPEAT FOR 3 DAYS OPTION ── --}}
                        <div class="p-3 bg-purple-50/50 border border-purple-200/70 rounded-xl flex items-start gap-2.5">
                            <input id="is-recurring-check"
                                   wire:model="isRecurring"
                                   type="checkbox"
                                   class="mt-0.5 h-4 w-4 text-[#00A884] focus:ring-[#00A884] border-gray-300 rounded cursor-pointer">
                            <label for="is-recurring-check" class="cursor-pointer text-xs select-none">
                                <span class="font-semibold text-gray-900 flex items-center gap-1.5">
                                    Auto-repeat for 3 days
                                    <span class="text-[10px] bg-purple-100 text-purple-700 px-1.5 py-0.5 rounded font-medium">3 Days Active</span>
                                </span>
                                <span class="text-gray-500 block mt-0.5 leading-normal">
                                    Keeps your status active and showing for 3 full days by automatically re-posting every 24 hours.
                                </span>
                            </label>
                        </div>

                        {{-- ── 4. POST / SCHEDULE BUTTON ── --}}
                        <div class="pt-1">
                            @if($isScheduled)
                                <button type="submit"
                                        wire:loading.attr="disabled"
                                        wire:target="uploadStatus,mediaFile"
                                        class="w-full py-2.5 px-4 bg-amber-600 hover:bg-amber-700 active:bg-amber-800 text-white rounded-lg font-medium text-sm shadow-xs transition-colors flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50">
                                    <svg wire:loading.remove wire:target="uploadStatus" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/>
                                    </svg>
                                    <svg wire:loading wire:target="uploadStatus" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                                    </svg>
                                    <span wire:loading.remove wire:target="uploadStatus">Schedule Status Broadcast</span>
                                    <span wire:loading wire:target="uploadStatus">Scheduling Status...</span>
                                </button>
                            @else
                                <button type="submit"
                                        wire:loading.attr="disabled"
                                        wire:target="uploadStatus,mediaFile"
                                        class="w-full py-2.5 px-4 bg-[#00A884] hover:bg-[#008f6f] active:bg-[#007a5e] text-white rounded-lg font-medium text-sm shadow-xs transition-colors flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50">
                                    <svg wire:loading.remove wire:target="uploadStatus" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                    </svg>
                                    <svg wire:loading wire:target="uploadStatus" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                                    </svg>
                                    <span wire:loading.remove wire:target="uploadStatus">Publish Status Update</span>
                                    <span wire:loading wire:target="uploadStatus">Publishing to WhatsApp...</span>
                                </button>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            {{-- ───────────────────────────────────────────────────────────── --}}
            {{-- RIGHT PANEL (7 COLS): RECENT STATUSES & STORY MANAGEMENT       --}}
            {{-- ───────────────────────────────────────────────────────────── --}}
            <div class="lg:col-span-7 space-y-4">
                
                {{-- Search & Filter Toolbar --}}
                <div class="bg-white p-3.5 rounded-xl shadow-xs border border-gray-200 space-y-3">
                    <div class="flex flex-col sm:flex-row gap-3 items-center justify-between">
                        
                        {{-- Search Input with Clean SVG --}}
                        <div class="relative w-full sm:w-72">
                            <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                            <input type="text"
                                   wire:model.live.debounce.300ms="search"
                                   placeholder="Search status updates..."
                                   class="w-full pl-9 pr-3 py-1.5 text-sm bg-gray-50 rounded-lg border border-gray-300 outline-none focus:ring-2 focus:ring-[#00A884] focus:bg-white text-gray-800">
                        </div>

                        {{-- Counter --}}
                        <div class="text-xs text-gray-500 font-medium flex items-center gap-2">
                            <span>Showing <span class="font-semibold text-gray-800">{{ $statuses->total() }}</span> {{ \Illuminate\Support\Str::plural('story', $statuses->total()) }}</span>
                        </div>
                    </div>

                    {{-- Filter Category Pills with Clean Icons --}}
                    <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5 scrollbar-none text-xs">
                        <button type="button"
                                wire:click="setFilter('all')"
                                class="px-3 py-1.5 rounded-lg font-medium transition-colors shrink-0 cursor-pointer flex items-center gap-1.5 {{ $filterType === 'all' ? 'bg-gray-900 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h16M4 18h16"/>
                            </svg>
                            All Updates
                        </button>
                        <button type="button"
                                wire:click="setFilter('active')"
                                class="px-3 py-1.5 rounded-lg font-medium transition-colors shrink-0 cursor-pointer flex items-center gap-1.5 {{ $filterType === 'active' ? 'bg-emerald-600 text-white' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }}">
                            <span class="w-1.5 h-1.5 rounded-full {{ $filterType === 'active' ? 'bg-white' : 'bg-emerald-500' }}"></span>
                            Active (24h)
                        </button>
                        <button type="button"
                                wire:click="setFilter('three_days')"
                                class="px-3 py-1.5 rounded-lg font-medium transition-colors shrink-0 cursor-pointer flex items-center gap-1.5 {{ $filterType === 'three_days' ? 'bg-teal-700 text-white' : 'bg-teal-50 text-teal-800 hover:bg-teal-100' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25"/>
                            </svg>
                            3-Day Stories
                        </button>
                        <button type="button"
                                wire:click="setFilter('scheduled')"
                                class="px-3 py-1.5 rounded-lg font-medium transition-colors shrink-0 cursor-pointer flex items-center gap-1.5 {{ $filterType === 'scheduled' ? 'bg-amber-600 text-white' : 'bg-amber-50 text-amber-700 hover:bg-amber-100' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/>
                            </svg>
                            Scheduled ({{ $stats['scheduled'] }})
                        </button>
                        <button type="button"
                                wire:click="setFilter('text')"
                                class="px-3 py-1.5 rounded-lg font-medium transition-colors shrink-0 cursor-pointer flex items-center gap-1.5 {{ $filterType === 'text' ? 'bg-blue-600 text-white' : 'bg-blue-50 text-blue-700 hover:bg-blue-100' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                            Text
                        </button>
                        <button type="button"
                                wire:click="setFilter('image')"
                                class="px-3 py-1.5 rounded-lg font-medium transition-colors shrink-0 cursor-pointer flex items-center gap-1.5 {{ $filterType === 'image' ? 'bg-purple-600 text-white' : 'bg-purple-50 text-purple-700 hover:bg-purple-100' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            Photos
                        </button>
                        <button type="button"
                                wire:click="setFilter('video')"
                                class="px-3 py-1.5 rounded-lg font-medium transition-colors shrink-0 cursor-pointer flex items-center gap-1.5 {{ $filterType === 'video' ? 'bg-pink-600 text-white' : 'bg-pink-50 text-pink-700 hover:bg-pink-100' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                            </svg>
                            Videos
                        </button>
                        <button type="button"
                                wire:click="setFilter('recurring')"
                                class="px-3 py-1.5 rounded-lg font-medium transition-colors shrink-0 cursor-pointer flex items-center gap-1.5 {{ $filterType === 'recurring' ? 'bg-purple-600 text-white' : 'bg-purple-50 text-purple-700 hover:bg-purple-100' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                            </svg>
                            Repeat for 3 Days
                        </button>
                    </div>
                </div>

                {{-- Statuses Grid --}}
                @if($statuses->isEmpty())
                    <div class="bg-white rounded-xl p-10 text-center border border-gray-200 shadow-xs">
                        <div class="w-12 h-12 rounded-full bg-gray-100 text-gray-400 mx-auto flex items-center justify-center mb-3">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <circle cx="12" cy="12" r="9" stroke-linecap="round" stroke-dasharray="4 3"/>
                                <circle cx="12" cy="12" r="3" fill="currentColor"/>
                            </svg>
                        </div>
                        <h3 class="text-sm font-semibold text-gray-800">No Status Updates Found</h3>
                        <p class="text-xs text-gray-500 max-w-sm mx-auto mt-1">
                            @if(!empty($search))
                                No status updates matched "{{ $search }}". Try clearing your search keyword.
                            @elseif($filterType === 'active')
                                No active status updates in the last 24 hours. Broadcast a new story on the left, or click <button type="button" wire:click="setFilter('all')" class="underline font-semibold text-emerald-600 hover:text-emerald-700 cursor-pointer">All Updates</button> to view history.
                            @elseif($filterType !== 'all')
                                Try clearing your search keyword or switching filters.
                            @else
                                Broadcast your first status story using the composer on the left to reach your contacts.
                            @endif
                        </p>
                    </div>
                @else
                    <div class="status-cards-grid">
                        @foreach($statuses as $item)
                            @php
                                $isScheduledItem = $item->status === 'scheduled';
                                $isActive = !$isScheduledItem && $item->created_at && $item->created_at->diffInHours(now()) < 24;
                                $mediaUrl = $item->type !== 'text' ? Storage::url($item->content) : null;
                            @endphp

                            <div wire:key="status-card-{{ $item->id }}"
                                 class="bg-white rounded-xl border {{ $isScheduledItem ? 'border-amber-300 ring-1 ring-amber-100' : 'border-gray-200 hover:border-gray-300' }} shadow-xs hover:shadow-sm transition-all duration-150 overflow-hidden flex flex-col group">
                                
                                {{-- Card Header --}}
                                <div class="px-3.5 py-2.5 flex items-center justify-between border-b {{ $isScheduledItem ? 'border-amber-100 bg-amber-50/40' : 'border-gray-100 bg-gray-50/50' }}">
                                    <div class="flex items-center space-x-2.5 min-w-0">
                                        {{-- Story Ring Indicator --}}
                                        <div class="relative flex-shrink-0">
                                            @if($isScheduledItem)
                                                <div class="w-8 h-8 rounded-full bg-amber-100 border border-amber-300 text-amber-800 flex items-center justify-center font-bold text-xs uppercase">
                                                    {{ strtoupper(substr($item->user?->name ?? 'A', 0, 1)) }}
                                                </div>
                                            @else
                                                <div class="w-8 h-8 rounded-full bg-gradient-to-br from-[#00A884] to-[#008069] text-white flex items-center justify-center font-bold text-xs uppercase p-0.5 {{ $isActive ? 'ring-2 ring-emerald-500 ring-offset-1' : 'ring-1 ring-gray-300' }}">
                                                    {{ strtoupper(substr($item->user?->name ?? 'A', 0, 1)) }}
                                                </div>
                                            @endif
                                        </div>
                                        <div class="min-w-0">
                                            <p class="text-xs font-semibold text-gray-900 truncate">
                                                {{ $item->user_id === auth()->id() ? 'You' : ($item->user->name ?? 'Team Member') }}
                                            </p>
                                            <p class="text-[11px] text-gray-500">
                                                @if($isScheduledItem)
                                                    {{ $item->scheduled_at ? $item->scheduled_at->format('M d, h:i A') : 'Scheduled' }}
                                                @else
                                                    {{ $item->created_at ? $item->created_at->diffForHumans() : 'Just now' }}
                                                @endif
                                            </p>
                                            @if(!empty($item->connected_phone) || !empty($item->device?->display_name))
                                                <p class="text-[10px] text-emerald-700 font-semibold flex items-center gap-1 mt-0.5" title="Line: {{ $item->device?->display_name ?: ('+' . ltrim($item->connected_phone, '+')) }}">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                    <span class="truncate max-w-[110px]">{{ $item->device?->display_name ?: ('+' . ltrim($item->connected_phone, '+')) }}</span>
                                                </p>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-1.5">
                                        @if($item->is_recurring)
                                            <span class="inline-flex items-center gap-1 text-[10px] font-semibold bg-purple-100 text-purple-800 px-2 py-0.5 rounded-full border border-purple-200"
                                                  title="Keeps status active for 3 days">
                                                <svg class="w-2.5 h-2.5 text-purple-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99"/>
                                                </svg>
                                                <span>3 Days Active</span>
                                            </span>
                                        @endif

                                        {{-- Scheduled / Active / Expired Badge --}}
                                        @if($isScheduledItem)
                                            <span class="inline-flex items-center gap-1 text-[11px] font-semibold bg-amber-100 text-amber-800 px-2 py-0.5 rounded-full border border-amber-300">
                                                <svg class="w-3 h-3 text-amber-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                                </svg>
                                                <span>Scheduled</span>
                                            </span>
                                        @elseif($isActive)
                                            <span class="inline-flex items-center gap-1 text-[11px] font-medium bg-emerald-50 text-emerald-700 px-2 py-0.5 rounded-full border border-emerald-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Active
                                            </span>
                                        @else
                                            <span class="inline-flex items-center text-[11px] font-medium bg-gray-100 text-gray-500 px-2 py-0.5 rounded-full">
                                                Expired
                                            </span>
                                        @endif
                                    </div>
                                </div>

                                {{-- Card Visual Preview --}}
                                <div class="relative cursor-pointer overflow-hidden aspect-[16/10] bg-gray-900 flex items-center justify-center"
                                     wire:click="openViewer({{ $item->id }})">
                                    
                                    @if($item->type === 'image')
                                        <img src="{{ $mediaUrl }}"
                                             class="w-full h-full object-cover group-hover:scale-103 transition-transform duration-200"
                                             loading="lazy">
                                        <div class="absolute inset-0 bg-gradient-to-t from-black/50 via-transparent to-transparent opacity-80"></div>
                                        <div class="absolute bottom-2 left-2 right-2 flex items-center justify-between text-white">
                                            <span class="font-medium flex items-center gap-1 bg-black/60 backdrop-blur-xs px-2 py-0.5 rounded text-[11px]">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                                </svg>
                                                Photo
                                            </span>
                                        </div>
                                    @elseif($item->type === 'video')
                                        <video src="{{ $mediaUrl }}#t=0.5" class="w-full h-full object-cover"></video>
                                        <div class="absolute inset-0 bg-black/40 flex items-center justify-center group-hover:bg-black/20 transition-colors">
                                            <div class="w-10 h-10 rounded-full bg-white/90 text-gray-900 flex items-center justify-center shadow-md">
                                                <svg class="w-5 h-5 ml-0.5 text-gray-800" fill="currentColor" viewBox="0 0 24 24">
                                                    <path d="M8 5v14l11-7z"/>
                                                </svg>
                                            </div>
                                        </div>
                                        <div class="absolute bottom-2 left-2 flex items-center gap-1 text-white text-[11px] font-medium bg-black/60 px-2 py-0.5 rounded">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                                            </svg>
                                            Video
                                        </div>
                                    @else
                                        {{-- Text Status Card Preview --}}
                                        <div class="w-full h-full p-4 flex items-center justify-center text-center text-white font-medium select-text leading-relaxed text-sm overflow-hidden"
                                             style="background-color: {{ $item->caption && str_starts_with($item->caption, '#') ? $item->caption : '#00A884' }}">
                                            <p class="line-clamp-4">
                                                {{ $item->content }}
                                            </p>
                                        </div>
                                    @endif

                                    {{-- Hover Overlay to View Story --}}
                                    <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center text-white text-xs font-semibold gap-1.5 pointer-events-none">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                        </svg>
                                        <span>View Story</span>
                                    </div>
                                </div>

                                {{-- Caption Row (if any) --}}
                                @if($item->type !== 'text' && !empty($item->caption))
                                    <div class="px-3.5 py-2 text-xs text-gray-700 bg-gray-50 border-b border-gray-100 truncate font-medium" title="{{ $item->caption }}">
                                        {{ $item->caption }}
                                    </div>
                                @endif

                                {{-- Scheduled Time Banner on Card --}}
                                @if($isScheduledItem)
                                    <div class="px-3 py-1.5 bg-amber-50/70 border-b border-amber-100 flex items-center justify-between text-[11px] text-amber-800 font-medium">
                                        <span class="flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                            </svg>
                                            Due: {{ $item->scheduled_at ? $item->scheduled_at->diffForHumans() : 'Pending' }}
                                        </span>
                                        <span class="font-mono text-amber-700">{{ $item->scheduled_at ? $item->scheduled_at->format('M d, H:i') : '' }}</span>
                                    </div>
                                @endif

                                {{-- Card Footer & Actions --}}
                                <div class="px-3.5 py-2.5 bg-white flex items-center justify-between text-xs mt-auto">
                                    @if($isScheduledItem)
                                        {{-- Actions for Scheduled Status --}}
                                        <div class="flex items-center gap-1.5">
                                            <span class="text-[11px] font-medium text-gray-400">Scheduled Queue</span>
                                        </div>

                                        <div class="flex items-center space-x-1.5">
                                            {{-- Send Immediately Button --}}
                                            <button type="button"
                                                    wire:click="sendScheduledNow({{ $item->id }})"
                                                    wire:loading.attr="disabled"
                                                    title="Send to WhatsApp broadcast now immediately without waiting"
                                                    class="px-2.5 py-1 bg-emerald-50 hover:bg-emerald-100 text-[#00A884] rounded-md font-semibold text-xs transition-colors flex items-center gap-1 cursor-pointer">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                                </svg>
                                                <span>Send Now</span>
                                            </button>

                                            {{-- Delete Button --}}
                                            <button type="button"
                                                    @click="confirmDelete({{ $item->id }})"
                                                    title="Cancel and remove scheduled status"
                                                    class="p-1 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-md transition-colors cursor-pointer">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                </svg>
                                            </button>
                                        </div>
                                    @else
                                        {{-- Auto-repeat for 3 days toggle button --}}
                                        <button type="button"
                                                wire:click="toggleRecurring({{ $item->id }})"
                                                title="Toggle auto-repeat to show status for 3 days"
                                                class="inline-flex items-center gap-1 text-[11px] font-medium px-2 py-1 rounded-md transition-colors cursor-pointer {{ $item->is_recurring ? 'bg-purple-100 text-purple-800' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                            </svg>
                                            <span>{{ $item->is_recurring ? 'Active for 3 Days' : 'Repeat for 3 Days' }}</span>
                                        </button>

                                        <div class="flex items-center space-x-1.5">
                                            {{-- Repost Button with Clean SVG --}}
                                            <button type="button"
                                                    wire:click="repostStatus({{ $item->id }})"
                                                    wire:loading.attr="disabled"
                                                    title="Repost this status to WhatsApp"
                                                    class="px-2.5 py-1 bg-emerald-50 hover:bg-emerald-100 text-[#00A884] rounded-md font-medium text-xs transition-colors flex items-center gap-1 cursor-pointer">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                                </svg>
                                                <span>Repost</span>
                                            </button>

                                            {{-- Delete Button with Clean SVG --}}
                                            <button type="button"
                                                    @click="confirmDelete({{ $item->id }})"
                                                    title="Delete status update"
                                                    class="p-1 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-md transition-colors cursor-pointer">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                </svg>
                                            </button>
                                        </div>
                                    @endif
                                </div>

                            </div>
                        @endforeach
                    </div>

                    {{-- Pagination Links --}}
                    <div class="mt-4">
                        {{ $statuses->links() }}
                    </div>
                @endif

                {{-- Helpful Tips Card (Right Section Bottom) --}}
                <div class="bg-white rounded-xl p-4 border border-gray-200 shadow-xs space-y-2 mt-4">
                    <div class="flex items-center gap-1.5 text-xs font-semibold text-gray-800">
                        <svg class="w-4 h-4 text-[#00A884]" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span>WhatsApp Status Broadcast Tips</span>
                    </div>
                    <ul class="text-xs text-gray-500 grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1.5 list-disc pl-4 leading-normal">
                        <li>Visible to all contacts who saved your business phone number.</li>
                        <li>Recommended format for photos and videos is <strong>9:16 vertical</strong>.</li>
                        <li>Scheduled updates run automatically via system scheduler every minute.</li>
                        <li>Statuses stay active for <strong>24 hours</strong> before expiring.</li>
                    </ul>
                </div>

            </div>

        </div>
    </div>
    </div>{{-- END MAIN STATUS CONTENT --}}

    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    {{-- DEVICE DISCONNECTED OVERLAY (Expert UI Design)                         --}}
    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    {{-- DEVICE DISCONNECTED OVERLAY (Frosted Glass Premium Modal)              --}}
    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    <div x-show="!isDeviceConnected"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @if($isDeviceConnected) style="display: none;" @endif
         wire:key="status-device-disconnected-overlay"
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
                Your WhatsApp device is currently offline. Connect your device in Settings to post, schedule, and view status broadcasts.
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

    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    {{-- 3. 3-DAY STORY VIEWER MODAL (FEATURE #2 - SLIDESHOW / CAROUSEL)        --}}
    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    @if($showThreeDayModal && count($threeDayStories) > 0)
        <div x-data="{
                stories: @js($threeDayStories),
                currentIndex: 0,
                progress: 0,
                isPlaying: true,
                isMuted: false,
                isFinished: false,
                timerInterval: null,
                duration: 5000, // 5 seconds per slide

                init() {
                    this.startStory();
                },

                currentStory() {
                    return this.stories[this.currentIndex] || null;
                },

                startStory() {
                    this.progress = 0;
                    this.isFinished = false;
                    clearInterval(this.timerInterval);

                    const story = this.currentStory();
                    if (!story) return;

                    // Text / Image: 5 seconds. Video: duration determined by video element or 10s default
                    this.duration = story.type === 'video' ? 10000 : 5000;

                    this.timerInterval = setInterval(() => {
                        if (!this.isPlaying) return;

                        this.progress += (50 / this.duration) * 100;
                        if (this.progress >= 100) {
                            this.nextStory();
                        }
                    }, 50);
                },

                nextStory() {
                    if (this.currentIndex < this.stories.length - 1) {
                        this.currentIndex++;
                        this.startStory();
                    } else {
                        // Reached end of 3-day stories playlist
                        clearInterval(this.timerInterval);
                        this.isFinished = true;
                        this.progress = 100;
                    }
                },

                prevStory() {
                    if (this.progress > 25) {
                        // Restart current story
                        this.startStory();
                    } else if (this.currentIndex > 0) {
                        this.currentIndex--;
                        this.startStory();
                    } else {
                        this.startStory();
                    }
                },

                togglePlayPause() {
                    this.isPlaying = !this.isPlaying;
                    const vid = this.$refs.videoPlayer;
                    if (vid) {
                        if (this.isPlaying) { vid.play(); } else { vid.pause(); }
                    }
                },

                toggleMute() {
                    this.isMuted = !this.isMuted;
                    const vid = this.$refs.videoPlayer;
                    if (vid) {
                        vid.muted = this.isMuted;
                    }
                },

                replay() {
                    this.currentIndex = 0;
                    this.isFinished = false;
                    this.startStory();
                },

                destroy() {
                    clearInterval(this.timerInterval);
                }
             }"
             x-init="init()"
             @keydown.escape.window="$wire.closeThreeDayStories()"
             @keydown.space.window.prevent="togglePlayPause()"
             @keydown.arrow-left.window.prevent="prevStory()"
             @keydown.arrow-right.window.prevent="nextStory()"
             class="fixed inset-0 z-[9999] bg-black/95 backdrop-blur-md flex items-center justify-center p-3 select-none">

            {{-- Close Button --}}
            <button type="button"
                    wire:click="closeThreeDayStories"
                    title="Close 3-day stories (Esc)"
                    class="fixed top-5 right-5 z-50 w-10 h-10 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition-all cursor-pointer backdrop-blur-xs">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>

            {{-- Story Player Frame (Mobile Vertical Story Aspect Ratio) --}}
            <div class="w-full max-w-sm h-[88vh] max-h-[760px] bg-black rounded-2xl overflow-hidden shadow-2xl flex flex-col relative border border-white/10">

                {{-- When ALL STORIES FINISHED: "All Caught Up" Card --}}
                <div x-show="isFinished"
                     x-cloak
                     class="absolute inset-0 z-40 bg-gray-950 flex flex-col items-center justify-center p-6 text-center text-white">
                    <div class="w-16 h-16 rounded-full bg-emerald-500/20 text-[#00A884] flex items-center justify-center mb-4 ring-2 ring-[#00A884]/40">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                        </svg>
                    </div>
                    <h3 class="text-xl font-bold">You're All Caught Up!</h3>
                    <p class="text-xs text-white/70 max-w-xs mt-1.5 leading-relaxed">
                        You've viewed all <span class="font-semibold text-white" x-text="stories.length"></span> status stories published over the last 3 days.
                    </p>
                    <div class="flex items-center gap-2.5 mt-6 w-full max-w-xs">
                        <button type="button"
                                @click="replay()"
                                class="flex-1 py-2.5 px-4 bg-white/15 hover:bg-white/25 text-white rounded-xl text-xs font-semibold transition-colors flex items-center justify-center gap-1.5 cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                            </svg>
                            <span>Replay Stories</span>
                        </button>
                        <button type="button"
                                wire:click="closeThreeDayStories"
                                class="flex-1 py-2.5 px-4 bg-[#00A884] hover:bg-[#008f6f] text-white rounded-xl text-xs font-semibold transition-colors shadow-xs cursor-pointer">
                            Done
                        </button>
                    </div>
                </div>

                {{-- TOP MULTI-SEGMENT PROGRESS BAR --}}
                <div class="px-3 pt-3 flex items-center gap-1 z-30">
                    <template x-for="(s, idx) in stories" :key="s.id">
                        <div class="h-1 flex-1 bg-white/30 rounded-full overflow-hidden">
                            <div class="h-full bg-white rounded-full transition-all duration-75"
                                 :style="idx < currentIndex ? 'width: 100%' : (idx === currentIndex ? 'width: ' + progress + '%' : 'width: 0%')">
                            </div>
                        </div>
                    </template>
                </div>

                {{-- STORY HEADER (User info, counter, controls) --}}
                <div class="px-4 py-2.5 flex items-center justify-between z-30">
                    <div class="flex items-center space-x-2.5">
                        <div class="w-8 h-8 rounded-full bg-gradient-to-br from-[#00A884] to-[#008069] text-white flex items-center justify-center font-bold text-xs ring-2 ring-emerald-400">
                            <span x-text="currentStory() ? currentStory().user_initial : 'U'"></span>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-white leading-tight flex items-center gap-1.5">
                                <span x-text="currentStory() ? currentStory().user_name : ''"></span>
                                <span class="text-[10px] bg-white/20 px-1.5 py-0.5 rounded font-normal text-white/90"
                                      x-text="'Story ' + (currentIndex + 1) + ' of ' + stories.length"></span>
                            </p>
                            <p class="text-[11px] text-white/70" x-text="currentStory() ? currentStory().created_ago : ''"></p>
                        </div>
                    </div>

                    {{-- Top Action Controls (Pause/Play, Mute) --}}
                    <div class="flex items-center gap-1 text-white">
                        {{-- Mute button for videos --}}
                        <button type="button"
                                x-show="currentStory() && currentStory().type === 'video'"
                                @click="toggleMute()"
                                class="w-7 h-7 rounded-full bg-black/40 hover:bg-black/60 flex items-center justify-center text-white/90 hover:text-white transition-colors cursor-pointer">
                            <svg x-show="!isMuted" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.114 5.636a9 9 0 010 12.728M16.463 8.288a5.25 5.25 0 010 7.424M6.75 8.25l4.72-4.72a.75.75 0 011.28.53v15.88a.75.75 0 01-1.28.53l-4.72-4.72H4.5A2.25 2.25 0 012.25 13.5v-3a2.25 2.25 0 012.25-2.25h2.25z"/>
                            </svg>
                            <svg x-show="isMuted" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.25 9.75L19.5 12m0 0l2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25m-10.5-3.75l4.72-4.72a.75.75 0 011.28.53v15.88a.75.75 0 01-1.28.53l-4.72-4.72H4.5A2.25 2.25 0 012.25 13.5v-3a2.25 2.25 0 012.25-2.25h2.25z"/>
                            </svg>
                        </button>

                        {{-- Pause / Resume button --}}
                        <button type="button"
                                @click="togglePlayPause()"
                                class="w-7 h-7 rounded-full bg-black/40 hover:bg-black/60 flex items-center justify-center text-white/90 hover:text-white transition-colors cursor-pointer">
                            <svg x-show="isPlaying" class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/>
                            </svg>
                            <svg x-show="!isPlaying" class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M8 5v14l11-7z"/>
                            </svg>
                        </button>
                    </div>
                </div>

                {{-- STORY CONTENT CONTAINER & TAP NAVIGATION ZONES --}}
                <div class="flex-1 relative flex items-center justify-center overflow-hidden bg-black"
                     @mousedown="isPlaying = false"
                     @mouseup="isPlaying = true"
                     @touchstart.passive="isPlaying = false"
                     @touchend.passive="isPlaying = true">

                    {{-- Left Tap Zone (Previous Story) --}}
                    <div @click="prevStory()"
                         class="absolute left-0 top-0 bottom-0 w-1/3 z-20 cursor-pointer"
                         title="Previous story"></div>

                    {{-- Right Tap Zone (Next Story) --}}
                    <div @click="nextStory()"
                         class="absolute right-0 top-0 bottom-0 w-2/3 z-20 cursor-pointer"
                         title="Next story"></div>

                    {{-- Dynamic Slide Display based on type --}}
                    <template x-if="currentStory() && currentStory().type === 'image'">
                        <div class="w-full h-full flex items-center justify-center relative">
                            {{-- Ambient blurred backdrop --}}
                            <img :src="currentStory().media_url" class="absolute inset-0 w-full h-full object-cover filter blur-lg opacity-40 scale-110">
                            <img :src="currentStory().media_url" class="w-full h-full object-contain relative z-10">
                        </div>
                    </template>

                    <template x-if="currentStory() && currentStory().type === 'video'">
                        <video x-ref="videoPlayer"
                               :src="currentStory().media_url"
                               autoplay
                               playsinline
                               :muted="isMuted"
                               @ended="nextStory()"
                               class="w-full h-full object-contain relative z-10"></video>
                    </template>

                    <template x-if="currentStory() && currentStory().type === 'text'">
                        <div class="w-full h-full flex items-center justify-center p-6 text-center text-white text-xl font-semibold leading-relaxed whitespace-pre-wrap select-text relative z-10"
                             :style="'background-color: ' + (currentStory().caption && currentStory().caption.startsWith('#') ? currentStory().caption : '#00A884')">
                            <p x-text="currentStory().content"></p>
                        </div>
                    </template>
                </div>

                {{-- STORY BOTTOM CAPTION & TIPS --}}
                <div class="p-3.5 bg-gradient-to-t from-black/90 via-black/60 to-transparent z-30 space-y-2">
                    <template x-if="currentStory() && currentStory().type !== 'text' && currentStory().caption">
                        <div class="bg-black/50 backdrop-blur-xs rounded-xl px-3 py-1.5 text-center text-white text-xs leading-relaxed max-h-20 overflow-y-auto">
                            <span x-text="currentStory().caption"></span>
                        </div>
                    </template>

                    <div class="flex items-center justify-between text-[10px] text-white/50 pt-0.5 px-1">
                        <span>Tap left/right to navigate</span>
                        <span>Space to pause</span>
                    </div>
                </div>

            </div>

        </div>
    @endif

    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    {{-- 4. SINGLE STORY VIEWER MODAL (INDIVIDUAL CLICK)                        --}}
    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    @if($viewingStatus)
        @php
            $isViewingActive = $viewingStatus->status === 'published' && $viewingStatus->created_at && $viewingStatus->created_at->diffInHours(now()) < 24;
            $viewingMediaUrl = $viewingStatus->type !== 'text' ? Storage::url($viewingStatus->content) : null;
        @endphp

        <div class="fixed inset-0 z-[9999] bg-black/90 flex items-center justify-center p-4 select-none"
             @keydown.escape.window="$wire.closeViewer()">
            
            {{-- Close Button --}}
            <button type="button"
                    wire:click="closeViewer"
                    class="fixed top-5 right-5 z-50 w-9 h-9 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition-colors cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>

            {{-- Mobile Story Frame --}}
            <div class="w-full max-w-sm h-[85vh] max-h-[720px] bg-gray-900 rounded-2xl overflow-hidden shadow-2xl flex flex-col relative border border-white/10">
                
                {{-- Top Story Progress Bar --}}
                <div class="px-4 pt-3 flex items-center gap-1 z-30">
                    <div class="h-1 flex-1 bg-white/40 rounded-full overflow-hidden">
                        <div class="h-full bg-white rounded-full w-full"></div>
                    </div>
                </div>

                {{-- Story Top Header --}}
                <div class="px-4 py-3 flex items-center justify-between z-30">
                    <div class="flex items-center space-x-2.5">
                        <div class="w-8 h-8 rounded-full bg-gradient-to-br from-[#00A884] to-[#008069] text-white flex items-center justify-center font-bold text-xs ring-2 ring-emerald-500">
                            {{ strtoupper(substr($viewingStatus->user?->name ?? 'A', 0, 1)) }}
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-white leading-tight">
                                {{ $viewingStatus->user?->name ?? 'Team Member' }}
                            </p>
                            <p class="text-[11px] text-white/70">
                                @if($viewingStatus->status === 'scheduled')
                                    Scheduled for {{ $viewingStatus->scheduled_at ? $viewingStatus->scheduled_at->format('M d, h:i A') : 'later' }}
                                @else
                                    {{ $viewingStatus->created_at ? $viewingStatus->created_at->diffForHumans() : 'Recently' }}
                                @endif
                            </p>
                        </div>
                    </div>

                    @if($viewingStatus->status === 'scheduled')
                        <span class="text-[10px] font-semibold uppercase bg-amber-500 text-white px-2 py-0.5 rounded-full">
                            Scheduled
                        </span>
                    @elseif($isViewingActive)
                        <span class="text-[10px] font-semibold uppercase bg-emerald-500 text-white px-2 py-0.5 rounded-full">
                            Active
                        </span>
                    @endif
                </div>

                {{-- Story Content Body --}}
                <div class="flex-1 relative flex items-center justify-center overflow-hidden">
                    @if($viewingStatus->type === 'image')
                        <img src="{{ $viewingMediaUrl }}" class="w-full h-full object-contain">
                    @elseif($viewingStatus->type === 'video')
                        <video controls autoplay playsinline class="w-full h-full object-contain">
                            <source src="{{ $viewingMediaUrl }}">
                        </video>
                    @else
                        {{-- Text Status Story --}}
                        <div class="w-full h-full flex items-center justify-center p-6 text-center text-white text-xl font-semibold leading-relaxed whitespace-pre-wrap"
                             style="background-color: {{ $viewingStatus->caption && str_starts_with($viewingStatus->caption, '#') ? $viewingStatus->caption : '#00A884' }}">
                            {{ $viewingStatus->content }}
                        </div>
                    @endif
                </div>

                {{-- Story Bottom Caption & Action Footer --}}
                <div class="p-3.5 bg-gradient-to-t from-black/90 via-black/50 to-transparent z-30 space-y-2.5">
                    @if($viewingStatus->type !== 'text' && !empty($viewingStatus->caption))
                        <p class="text-white text-xs leading-relaxed text-center px-2">
                            {{ $viewingStatus->caption }}
                        </p>
                    @endif

                    <div class="flex items-center justify-center gap-2 pt-1">
                        @if($viewingStatus->status === 'scheduled')
                            <button type="button"
                                    wire:click="sendScheduledNow({{ $viewingStatus->id }})"
                                    class="px-3.5 py-1.5 bg-[#00A884] hover:bg-[#008f6f] text-white rounded-lg text-xs font-medium flex items-center gap-1.5 shadow-sm transition-colors cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                </svg>
                                <span>Send Now</span>
                            </button>
                        @else
                            <button type="button"
                                    wire:click="repostStatus({{ $viewingStatus->id }})"
                                    class="px-3.5 py-1.5 bg-[#00A884] hover:bg-[#008f6f] text-white rounded-lg text-xs font-medium flex items-center gap-1.5 shadow-sm transition-colors cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                </svg>
                                <span>Repost</span>
                            </button>
                        @endif

                        <button type="button"
                                @click="confirmDelete({{ $viewingStatus->id }})"
                                class="px-3 py-1.5 bg-white/15 hover:bg-red-600/80 text-white rounded-lg text-xs font-medium transition-colors cursor-pointer flex items-center gap-1">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                            </svg>
                            <span>Delete</span>
                        </button>
                    </div>
                </div>

            </div>

        </div>
    @endif

    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    {{-- 5. DELETE CONFIRMATION MODAL                                           --}}
    {{-- ══════════════════════════════════════════════════════════════════════ --}}
    <div x-show="showDeleteConfirm"
         x-cloak
         class="fixed inset-0 z-[10000] bg-black/50 flex items-center justify-center p-4 backdrop-blur-2xs">
        <div class="bg-white rounded-xl max-w-sm w-full p-5 text-center shadow-xl border border-gray-150">
            <div class="w-11 h-11 rounded-full bg-red-50 text-red-600 mx-auto flex items-center justify-center mb-3">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
            </div>
            <h3 class="text-base font-semibold text-gray-900">Delete Status Update?</h3>
            <p class="text-xs text-gray-500 mt-1 leading-normal">
                This will delete the status from WhatsApp broadcast and remove it from your records.
            </p>
            <div class="flex items-center justify-center gap-2.5 mt-5">
                <button type="button"
                        @click="showDeleteConfirm = false"
                        class="flex-1 py-2 px-3 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-xs font-medium transition-colors cursor-pointer">
                    Cancel
                </button>
                <button type="button"
                        @click="executeDelete()"
                        class="flex-1 py-2 px-3 bg-red-600 hover:bg-red-700 text-white rounded-lg text-xs font-medium transition-colors shadow-xs cursor-pointer">
                    Yes, Delete
                </button>
            </div>
        </div>
    </div>

</div>
