{{--
    resources/views/livewire/export-chat.blade.php
    Export Chat Modal — instant 0ms open with smooth fade & scale transition.
    - Export Scope selector is hidden; scope is auto-set by how the modal is opened.
    - CSV and Plain Text format options are hidden; only PDF and Excel are shown.
--}}

<div
    x-data="{
        open: false,
        scope: 'single',
        format: 'pdf',
        convId: null,
        convName: '',
        convPhone: '',
        convStatus: 'Open',
        freshOpen: false,
        _lastOpenAt: 0,
        init() {
            window.addEventListener('openExportModal', (e) => {
                this.handleOpen(e.detail);
            });
            window.addEventListener('close-export-modal', () => {
                this.open = false;
            });
            if (window.Livewire) {
                Livewire.on('openExportModal', (payload) => {
                    this.handleOpen(payload);
                });
            }
        },
        handleOpen(raw) {
            const now = Date.now();
            if (this.open && (now - this._lastOpenAt) < 120) return;
            this._lastOpenAt = now;

            let detail = raw;
            if (Array.isArray(detail)) {
                detail = detail[0] ?? {};
            }
            if (typeof detail === 'number' || typeof detail === 'string') {
                detail = { conversationId: Number(detail) || null };
            }
            detail = detail || {};

            const id = detail.conversationId ? Number(detail.conversationId) : null;
            this.convId     = id;
            this.scope      = id ? 'single' : 'all';
            this.format     = 'pdf';
            this.convName   = detail.name || '';
            this.convPhone  = detail.phone || '';
            this.convStatus = detail.status || 'Open';
            this.freshOpen  = true;
            this.open       = true;
        },
        close() {
            if (!this.open) return;
            this.open = false;
            $wire.closeModal();
        },
        setFormat(fmt) {
            this.format = fmt;
            $wire.set('exportFormat', fmt, false);
        },
        startExport() {
            this.freshOpen = false;
            $wire.triggerExport(this.scope, this.format, this.convId);
        }
    }"
    x-on:trigger-download.window="
        const url = $event.detail.url;
        const a   = document.createElement('a');
        a.href    = url;
        a.target  = '_blank';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
    "
    x-on:keydown.escape.window="close()"
>
<div
    x-show="open"
    x-cloak
    style="display: none;"
    class="fixed inset-0 z-[9999] flex items-center justify-center p-4"
>
    {{-- Dimmed overlay with smooth fade --}}
    <div
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        x-on:click="close()"
        class="absolute inset-0 bg-gray-900/60 backdrop-blur-sm"
    ></div>

    {{-- ── Modal Panel with smooth scale & slide transition ── --}}
    <div
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 scale-95 translate-y-3"
        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
        x-transition:leave-end="opacity-0 scale-95 translate-y-2"
        class="relative w-full max-w-sm bg-white rounded-2xl shadow-2xl ring-1 ring-gray-200 flex flex-col max-h-[88vh] overflow-hidden"
    >

        {{-- ── Header ── --}}
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 bg-gradient-to-r from-[#075E54] to-[#128C7E] flex-shrink-0" style="background-color: rgb(7 94 84 / var(--tw-bg-opacity, 1));">
            <div class="flex items-center gap-2.5">
                <div class="w-7 h-7 rounded-lg bg-white/20 flex items-center justify-center">
                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                    </svg>
                </div>
                <div>
                    <h2 class="text-sm font-bold text-white leading-tight">Export Chat</h2>
                    <p class="text-[11px] text-white/75" x-text="scope === 'all' ? 'Download all conversations' : 'Download conversation history'"></p>
                </div>
            </div>
            <button
                type="button"
                x-on:click="close()"
                class="w-7 h-7 rounded-lg flex items-center justify-center text-white/70 hover:text-white hover:bg-white/20 transition-colors cursor-pointer"
                aria-label="Close"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- ── Body ── --}}
        <div class="flex-1 overflow-y-auto px-4 py-4 space-y-4">

            {{-- Error alert --}}
            @if($exportError)
            <div x-show="!freshOpen" class="flex items-start gap-2.5 p-3 rounded-xl bg-red-50 border border-red-100 text-red-700 text-xs">
                <svg class="w-4 h-4 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span>{{ $exportError }}</span>
            </div>
            @endif

            {{-- ── Active Conversation Info (single scope — renders instantly at 0ms) ── --}}
            <div x-show="scope === 'single' && (convId || {{ $activeConversation ? 'true' : 'false' }})"
                 class="flex items-center gap-2.5 p-2.5 rounded-xl bg-gray-50 border border-gray-100">
                <div class="w-8 h-8 rounded-full bg-[#075E54]/10 flex items-center justify-center flex-shrink-0">
                    <span class="text-xs font-bold text-[#075E54]"
                          x-text="(convName || {{ Js::from($activeConversation?->is_group ? ($activeConversation->group_name ?: ($activeConversation->contact?->name ?? 'G')) : ($activeConversation?->contact?->name ?? 'C')) }} || 'C').trim().charAt(0).toUpperCase()">
                    </span>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-semibold text-gray-800 truncate"
                       x-text="convName || {{ Js::from($activeConversation?->is_group ? ($activeConversation->group_name ?: ($activeConversation->contact?->name ?? 'Group Chat')) : (\App\Models\Contact::formatPhone($activeConversation?->contact?->name ?? null) ?? 'Selected Conversation')) }}">
                    </p>
                    <p class="text-[11px] text-gray-400 truncate">
                        <span x-show="convPhone" x-text="convPhone + ' · '"></span>
                        <span x-show="!convPhone && {{ $activeConversation?->contact?->phone ? 'true' : 'false' }}">{{ \App\Models\Contact::formatPhone($activeConversation?->contact?->phone ?? null) ?? '' }} · </span>
                        Conv #<span x-text="convId || {{ (int) ($activeConversation?->id ?? 0) }}"></span>
                    </p>
                </div>
                <span class="flex-shrink-0 inline-flex items-center px-1.5 py-0.5 rounded-full text-[10px] font-semibold"
                      :class="(convStatus || {{ Js::from($activeConversation?->status ?? 'Open') }}) === 'Open' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600'"
                      x-text="convStatus || {{ Js::from($activeConversation?->status ?? 'Open') }}">
                </span>
            </div>

            {{-- ── Filters (all scope only) ── --}}
            <div x-show="scope === 'all'" class="space-y-3">
                <label class="block text-[11px] font-semibold text-gray-400 uppercase tracking-wider">
                    Filters <span class="normal-case font-normal text-gray-400">(optional)</span>
                </label>

                <div class="relative">
                    <div class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                        </svg>
                    </div>
                    <input
                        type="text"
                        wire:model.live.debounce.300ms="contactSearch"
                        placeholder="Filter by contact name or phone…"
                        class="w-full pl-8 pr-8 py-2 text-xs border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#075E54]/30 focus:border-[#075E54] transition-colors"
                    />
                    @if($contactId)
                    <button
                        type="button"
                        wire:click="clearContact"
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 cursor-pointer"
                        title="Clear contact filter"
                    >
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                    @endif

                    @if(count($contactResults) > 0)
                    <div class="absolute top-full left-0 right-0 mt-1 bg-white rounded-xl border border-gray-200 shadow-lg z-10 overflow-hidden">
                        @foreach($contactResults as $result)
                        <button
                            type="button"
                            wire:click="selectContact({{ $result['id'] }}, {{ Js::from($result['name'] ?? $result['phone']) }})"
                            class="w-full flex items-center gap-2.5 px-3 py-2 hover:bg-gray-50 text-left transition-colors cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-full bg-[#075E54]/10 flex items-center justify-center flex-shrink-0">
                                <span class="text-[10px] font-bold text-[#075E54]">
                                    {{ strtoupper(substr($result['name'] ?? $result['phone'] ?? 'C', 0, 1)) }}
                                </span>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-medium text-gray-800 truncate">{{ $result['name'] ?? 'Unknown' }}</p>
                                <p class="text-[11px] text-gray-500">{{ $result['phone'] ?? '' }}</p>
                            </div>
                        </button>
                        @endforeach
                    </div>
                    @endif
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-[11px] text-gray-500 mb-1 font-medium">From date</label>
                        <input type="date" wire:model.live="dateFrom"
                               class="w-full px-2.5 py-2 text-xs border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#075E54]/30 focus:border-[#075E54] transition-colors"/>
                    </div>
                    <div>
                        <label class="block text-[11px] text-gray-500 mb-1 font-medium">To date</label>
                        <input type="date" wire:model.live="dateTo"
                               class="w-full px-2.5 py-2 text-xs border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-[#075E54]/30 focus:border-[#075E54] transition-colors"/>
                    </div>
                </div>

                @error('dateTo')
                <p class="text-[11px] text-red-500">{{ $message }}</p>
                @enderror
            </div>

            {{-- ── Export Format (PDF and Excel only — instant Alpine selection) ── --}}
            <div>
                <label class="block text-[11px] font-semibold text-gray-400 uppercase tracking-wider mb-2">
                    Export Format
                </label>
                @php
                    $formats = [
                        ['id' => 'pdf',   'label' => 'PDF',   'desc' => 'Printable report',    'icon' => 'M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z'],
                        ['id' => 'excel', 'label' => 'Excel', 'desc' => 'Spreadsheet (.xlsx)', 'icon' => 'M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z'],
                    ];
                @endphp
                <div class="grid grid-cols-2 gap-1.5">
                    @foreach($formats as $fmt)
                    <button
                        type="button"
                        x-on:click="setFormat('{{ $fmt['id'] }}')"
                        :class="format === '{{ $fmt['id'] }}' ? 'border-[#075E54] bg-[#075E54]/5' : 'border-gray-200 hover:border-gray-300'"
                        class="flex items-center gap-2 px-3 py-2.5 rounded-xl border-2 text-left transition-all duration-150 cursor-pointer active:scale-[0.98]"
                    >
                        <svg class="w-3.5 h-3.5 flex-shrink-0 transition-colors"
                             :class="format === '{{ $fmt['id'] }}' ? 'text-[#075E54]' : 'text-gray-400'"
                             fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $fmt['icon'] }}"/>
                        </svg>
                        <div>
                            <span class="block text-xs font-semibold transition-colors"
                                  :class="format === '{{ $fmt['id'] }}' ? 'text-[#075E54]' : 'text-gray-700'">
                                {{ $fmt['label'] }}
                            </span>
                            <span class="block text-[10px] text-gray-400 leading-tight mt-0.5">{{ $fmt['desc'] }}</span>
                        </div>
                    </button>
                    @endforeach
                </div>
            </div>

            {{-- ── Success / Queued State ── --}}
            @if($exportComplete)
            <div x-show="!freshOpen" class="flex items-start gap-2.5 p-3 rounded-xl bg-emerald-50 border border-emerald-100">
                <svg class="w-4 h-4 text-emerald-600 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <div>
                    @if($exportJobId)
                        <p class="text-xs font-semibold text-emerald-800">Export Queued</p>
                        <p class="text-[11px] text-emerald-700 mt-0.5">Large export — we'll email you the download link when ready.</p>
                    @else
                        <p class="text-xs font-semibold text-emerald-800">Download Started</p>
                        <p class="text-[11px] text-emerald-700 mt-0.5">Check your browser's download folder.</p>
                    @endif
                </div>
            </div>
            @endif

        </div>{{-- end scrollable body --}}

        {{-- ── Footer ── --}}
        <div class="px-4 py-3 border-t border-gray-100 bg-gray-50/80 flex items-center justify-between gap-3 flex-shrink-0">
            <p class="text-[11px] text-gray-400"
               x-text="scope === 'all' ? 'Exports all accessible conversations' : 'Exports the selected conversation'"></p>
            <div class="flex gap-1.5">
                <button
                    type="button"
                    x-on:click="close()"
                    class="px-3 py-1.5 text-xs font-medium text-gray-600 bg-white border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors cursor-pointer"
                >
                    <span x-text="(!freshOpen && {{ $exportComplete ? 'true' : 'false' }}) ? 'Close' : 'Cancel'"></span>
                </button>

                <button
                    type="button"
                    x-show="freshOpen || {{ $exportComplete ? 'false' : 'true' }}"
                    x-on:click="startExport()"
                    wire:loading.attr="disabled"
                    wire:target="triggerExport"
                    class="flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold text-white bg-[#075E54] rounded-xl hover:bg-[#064e46] active:scale-[0.98] transition-all duration-150 disabled:opacity-60 disabled:cursor-not-allowed shadow-sm cursor-pointer"
                >
                    <span wire:loading.remove wire:target="triggerExport">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                        </svg>
                    </span>
                    <span wire:loading wire:target="triggerExport">
                        <svg class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                        </svg>
                    </span>
                    <span wire:loading.remove wire:target="triggerExport">Export</span>
                    <span wire:loading wire:target="triggerExport">Generating…</span>
                </button>
            </div>
        </div>

    </div>{{-- end modal panel --}}
</div>{{-- end backdrop --}}
</div>{{-- end permanent Livewire root --}}
