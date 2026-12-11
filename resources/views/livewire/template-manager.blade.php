{{--
    WhatsApp Template Manager
    ─────────────────────────
    Full template management UI with ready-made CRUD, contact multi-selector, and instant sending.
    Accessible at /templates
--}}
<div class="flex-1 flex flex-col h-full bg-[#F0F2F5] overflow-hidden" x-data="templateManager()">

    {{-- ══════════════════════════════════════════════════
         HEADER BAR
    ══════════════════════════════════════════════════ --}}
    <div class="bg-white border-b border-gray-200 px-4 sm:px-6 py-4 flex-shrink-0">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-gray-900 flex items-center gap-2">
                    <svg class="w-6 h-6 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    WhatsApp Templates
                </h1>
                <p class="text-xs sm:text-sm text-gray-500 mt-0.5">Create ready-made templates, send to selected contacts or detailed chats instantly</p>
            </div>
            <div class="flex items-center gap-2.5">
                <button wire:click="openCreate"
                        class="flex items-center gap-2 px-4 py-2 text-sm bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl shadow-xs transition-all font-semibold active:scale-95 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/>
                    </svg>
                    New Template
                </button>
                <button wire:click="syncFromMeta"
                        wire:loading.attr="disabled"
                        title="Sync approved templates from Meta Cloud API (if configured)"
                        class="flex items-center gap-1.5 px-3 py-2 text-xs border border-gray-300 rounded-xl text-gray-600 hover:bg-gray-50 transition-colors disabled:opacity-50">
                    <svg wire:loading.remove wire:target="syncFromMeta" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                    <svg wire:loading wire:target="syncFromMeta" class="w-3.5 h-3.5 animate-spin text-emerald-600" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                    </svg>
                    Sync Meta
                </button>
            </div>
        </div>

        {{-- Stats Row --}}
        <div class="flex items-center gap-4 sm:gap-6 mt-4 overflow-x-auto pb-1 scrollbar-none flex-nowrap">
            <div class="flex items-center gap-1.5 text-xs font-medium">
                <span class="w-2 h-2 rounded-full bg-gray-400"></span>
                <span class="text-gray-600">Total: <strong class="text-gray-900">{{ $stats['total'] }}</strong></span>
            </div>
            <div class="flex items-center gap-1.5 text-xs font-medium">
                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                <span class="text-gray-600">Ready / Active: <strong class="text-emerald-700">{{ $stats['approved'] }}</strong></span>
            </div>
            <div class="flex items-center gap-1.5 text-xs font-medium">
                <span class="w-2 h-2 rounded-full bg-blue-500"></span>
                <span class="text-gray-600">Draft: <strong class="text-blue-700">{{ $stats['draft'] }}</strong></span>
            </div>
            @if($stats['pending'] > 0)
            <div class="flex items-center gap-1.5 text-xs font-medium">
                <span class="w-2 h-2 rounded-full bg-yellow-500 animate-pulse"></span>
                <span class="text-gray-600">Meta Review: <strong class="text-yellow-700">{{ $stats['pending'] }}</strong></span>
            </div>
            @endif
            @if($stats['rejected'] > 0)
            <div class="flex items-center gap-1.5 text-xs font-medium">
                <span class="w-2 h-2 rounded-full bg-red-500"></span>
                <span class="text-gray-600">Rejected: <strong class="text-red-700">{{ $stats['rejected'] }}</strong></span>
            </div>
            @endif
        </div>
    </div>

    {{-- ══════════════════════════════════════════════════
         FILTER & SEARCH BAR
    ══════════════════════════════════════════════════ --}}
    <div class="bg-white border-b border-gray-200 px-4 sm:px-6 py-3 flex-shrink-0">
        <div class="flex flex-wrap items-center gap-2 sm:gap-3">
            <div class="relative flex-1 min-w-0 max-w-xs w-full sm:w-auto">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input wire:model.live.debounce.300ms="search"
                       type="text"
                       placeholder="Search templates by name or text..."
                       class="w-full pl-9 pr-3 py-2 text-sm border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 bg-gray-50/50">
            </div>
            <select wire:model.live="filterStatus"
                    class="text-xs sm:text-sm border border-gray-200 rounded-xl px-3 py-2 bg-gray-50/50 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                <option value="">All Statuses</option>
                <option value="APPROVED">Ready / Active</option>
                <option value="DRAFT">Draft</option>
                <option value="PENDING">Under Review</option>
                <option value="REJECTED">Rejected</option>
            </select>
            <select wire:model.live="filterCategory"
                    class="text-xs sm:text-sm border border-gray-200 rounded-xl px-3 py-2 bg-gray-50/50 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                <option value="">All Categories</option>
                <option value="MARKETING">Marketing</option>
                <option value="UTILITY">Utility</option>
                <option value="AUTHENTICATION">Authentication</option>
            </select>
        </div>
    </div>

    {{-- ══════════════════════════════════════════════════
         TEMPLATE CARDS GRID
    ══════════════════════════════════════════════════ --}}
    <div class="flex-1 overflow-y-auto p-4 sm:p-6">
        @if($templates->isEmpty())
            <div class="flex flex-col items-center justify-center h-80 text-gray-400 text-center px-4">
                <div class="w-16 h-16 rounded-2xl bg-emerald-50 flex items-center justify-center text-emerald-600 mb-4 shadow-xs">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                              d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                </div>
                <h3 class="text-base font-bold text-gray-800">No message templates found</h3>
                <p class="text-xs text-gray-500 mt-1 max-w-sm">Create pre-written canned messages or rich templates to send quickly to any contact.</p>
                <button wire:click="openCreate"
                        class="mt-4 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-xl shadow-xs transition-all cursor-pointer">
                    + Create Your First Template
                </button>
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
                @foreach($templates as $template)
                    <div class="bg-white rounded-2xl border border-gray-200 hover:border-emerald-300 hover:shadow-md transition-all flex flex-col overflow-hidden group">
                        
                        {{-- Card Header --}}
                        <div class="px-5 pt-4 pb-3 border-b border-gray-100 flex items-start justify-between gap-3 bg-gray-50/40">
                            <div class="flex-1 min-w-0">
                                <h3 class="font-bold text-gray-900 text-sm truncate group-hover:text-emerald-700 transition-colors">
                                    {{ $template->display_name ?: $template->name }}
                                </h3>
                                <div class="flex items-center gap-2 mt-1">
                                    <span class="text-[10px] px-2 py-0.5 rounded-full font-bold uppercase tracking-wider
                                        {{ $template->category === 'MARKETING' ? 'bg-purple-100 text-purple-700' : ($template->category === 'UTILITY' ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-700') }}">
                                        {{ $template->category }}
                                    </span>
                                    <span class="text-[11px] text-gray-400">
                                        {{ $template->usages_count ?? 0 }} sent
                                    </span>
                                </div>
                            </div>
                            
                            {{-- Status Badge --}}
                            <div class="flex flex-col items-end gap-1 flex-shrink-0">
                                <button type="button"
                                        wire:click="toggleStatus({{ $template->id }})"
                                        title="Click to toggle status"
                                        class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold cursor-pointer transition-all hover:scale-105 {{ $template->getStatusBadgeClass() }}">
                                    @if($template->status === 'APPROVED')
                                        <span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>
                                        Ready
                                    @elseif($template->status === 'DRAFT')
                                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>
                                        Draft
                                    @elseif($template->status === 'PENDING')
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                        Review
                                    @else
                                        {{ $template->status }}
                                    @endif
                                </button>
                            </div>
                        </div>

                        {{-- Body Preview --}}
                        <div class="px-5 py-4 flex-1 flex flex-col justify-between">
                            <div>
                                {{-- Header Preview --}}
                                @if(!empty($template->header))
                                    @if(($template->header['type'] ?? '') === 'text' && !empty($template->header['text']))
                                        <p class="text-xs font-bold text-gray-900 mb-1.5">{{ $template->header['text'] }}</p>
                                    @elseif(($template->header['type'] ?? '') === 'image')
                                        <div class="mb-2 flex items-center gap-1.5 text-[11px] font-semibold text-purple-600 bg-purple-50 px-2.5 py-1 rounded-lg">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            Image Header Attached
                                        </div>
                                    @endif
                                @endif

                                {{-- Text Preview --}}
                                <p class="text-xs text-gray-700 line-clamp-3 leading-relaxed whitespace-pre-line">
                                    {!! $template->getPreviewBody() !!}
                                </p>

                                {{-- Footer Preview --}}
                                @if(!empty($template->footer))
                                    <p class="text-[11px] text-gray-400 mt-2 italic border-t border-gray-100 pt-1.5">
                                        {{ $template->footer }}
                                    </p>
                                @endif

                                {{-- Buttons Preview --}}
                                @if(!empty($template->buttons))
                                    <div class="flex flex-wrap gap-1.5 mt-2.5 pt-2 border-t border-gray-100">
                                        @foreach($template->buttons as $btn)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg border border-blue-200 bg-blue-50/70 text-blue-700 text-[10px] font-semibold">
                                                @if(($btn['type'] ?? '') === 'URL')
                                                    🔗
                                                @elseif(($btn['type'] ?? '') === 'PHONE_NUMBER')
                                                    📞
                                                @else
                                                    ▶
                                                @endif
                                                {{ $btn['text'] ?? 'Button' }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                            <span class="text-[11px] text-gray-400 mt-3 block">
                                Updated {{ $template->updated_at->diffForHumans() }}
                            </span>
                        </div>

                        {{-- Card Actions Footer --}}
                        <div class="px-5 py-3 border-t border-gray-100 bg-gray-50/60 flex items-center justify-between gap-2">
                            {{-- Send to Contacts Button (Primary Action) --}}
                            <button wire:click="openSendModal({{ $template->id }})"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-xs transition-all cursor-pointer active:scale-95">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                </svg>
                                Send to Contacts
                            </button>

                            <div class="flex items-center gap-1">
                                {{-- Preview --}}
                                <button wire:click="openPreview({{ $template->id }})"
                                        class="p-1.5 text-gray-400 hover:text-gray-700 hover:bg-white rounded-lg transition-colors cursor-pointer"
                                        title="Preview Full Template">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                </button>

                                {{-- Edit (Full CRUD) --}}
                                <button wire:click="openEdit({{ $template->id }})"
                                        class="p-1.5 text-gray-400 hover:text-blue-600 hover:bg-white rounded-lg transition-colors cursor-pointer"
                                        title="Edit Template">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                </button>

                                {{-- Delete (Full CRUD) --}}
                                <button wire:click="confirmDelete({{ $template->id }})"
                                        class="p-1.5 text-gray-400 hover:text-red-600 hover:bg-white rounded-lg transition-colors cursor-pointer"
                                        title="Delete Template">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                </button>
                            </div>
                        </div>

                    </div>
                @endforeach
            </div>

            {{-- Pagination --}}
            <div class="mt-6">
                {{ $templates->links() }}
            </div>
        @endif
    </div>


    {{-- ══════════════════════════════════════════════════
         BUILDER MODAL (ADD / EDIT TEMPLATE)
    ══════════════════════════════════════════════════ --}}
    @if($showBuilder)
        <div class="fixed inset-0 bg-black/60 backdrop-blur-xs z-50 flex items-stretch justify-end animate-fade-in"
             x-on:keydown.escape.window="$wire.closeBuilder()">
            <div class="w-full max-w-4xl bg-white flex flex-col h-full shadow-2xl" @click.stop>

                {{-- Builder Header --}}
                <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between flex-shrink-0 bg-gray-50/60">
                    <div>
                        <h2 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                            {{ $editingId ? 'Edit Template' : 'Create Ready-Made Template' }}
                        </h2>
                        <p class="text-xs text-gray-500 mt-0.5">Custom canned messages and rich templates ready for instant sending</p>
                    </div>
                    <button wire:click="closeBuilder" class="p-2 text-gray-400 hover:text-gray-700 hover:bg-gray-100 rounded-xl transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                {{-- Builder Body (Two Columns: Form + WhatsApp Preview) --}}
                <div class="flex-1 flex overflow-hidden">

                    {{-- LEFT: Form --}}
                    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-6">

                        {{-- Basic Info --}}
                        <section class="space-y-4">
                            <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider">Template Information</h3>
                            <div class="grid grid-cols-2 gap-4">
                                <div class="col-span-2">
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Display Name <span class="text-red-500">*</span></label>
                                    <input wire:model.live="displayName"
                                           type="text"
                                           placeholder="e.g. Welcome Greeting, Order Notification"
                                           class="w-full border border-gray-300 rounded-xl px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 @error('displayName') border-red-400 @enderror">
                                    @error('displayName') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Category <span class="text-red-500">*</span></label>
                                    <select wire:model="category" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                        <option value="UTILITY">Utility</option>
                                        <option value="MARKETING">Marketing</option>
                                        <option value="AUTHENTICATION">Authentication</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1">Language <span class="text-red-500">*</span></label>
                                    <select wire:model="language" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                        <option value="en_US">English (US)</option>
                                        <option value="hi">Hindi</option>
                                        <option value="gu">Gujarati</option>
                                        <option value="mr">Marathi</option>
                                        <option value="ta">Tamil</option>
                                        <option value="te">Telugu</option>
                                        <option value="bn">Bengali</option>
                                        <option value="es">Spanish</option>
                                        <option value="ar">Arabic</option>
                                    </select>
                                </div>
                            </div>
                        </section>

                        {{-- Header (Optional) --}}
                        <section class="border border-gray-200 rounded-2xl p-4 bg-gray-50/40 space-y-3">
                            <h3 class="text-xs font-bold text-gray-700 uppercase tracking-wider">Header <span class="text-gray-400 font-normal">(optional)</span></h3>
                            <div class="flex items-center gap-4 flex-wrap">
                                @foreach(['none' => 'None', 'text' => 'Text', 'image' => 'Image (URL)'] as $val => $label)
                                    <label class="flex items-center gap-1.5 cursor-pointer text-xs font-semibold text-gray-700">
                                        <input type="radio" wire:model.live="headerType" value="{{ $val }}" class="text-emerald-600 focus:ring-emerald-500">
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>

                            @if($headerType === 'text')
                                <input wire:model.live="headerText"
                                       type="text"
                                       maxlength="100"
                                       placeholder="Header title (e.g. Important Announcement)"
                                       class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 bg-white">
                            @elseif($headerType === 'image')
                                <input wire:model.live="headerMediaUrl"
                                       type="url"
                                       placeholder="Header Image URL (https://example.com/banner.jpg)"
                                       class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 bg-white">
                            @endif
                        </section>

                        {{-- Body Text --}}
                        <section class="border border-gray-200 rounded-2xl p-4 space-y-3">
                            <div class="flex items-center justify-between">
                                <h3 class="text-xs font-bold text-gray-700 uppercase tracking-wider">Message Body <span class="text-red-500">*</span></h3>
                                <div class="flex items-center gap-1.5">
                                    <button wire:click="insertNameVariable" type="button"
                                            class="text-xs text-emerald-800 bg-emerald-100 hover:bg-emerald-200 px-2.5 py-1 rounded-lg font-bold transition-all cursor-pointer">
                                        + {name}
                                    </button>
                                    <button wire:click="insertVariable" type="button"
                                            class="text-xs text-blue-800 bg-blue-100 hover:bg-blue-200 px-2.5 py-1 rounded-lg font-bold transition-all cursor-pointer">
                                        + Variable @{{1}}
                                    </button>
                                </div>
                            </div>
                            <textarea wire:model.live="bodyText"
                                      wire:input="updateBodyExampleCount"
                                      rows="5"
                                      placeholder="Type your message here. Insert {name} or {{1}} for personalized recipient variables..."
                                      class="w-full border border-gray-300 rounded-xl px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 resize-none @error('bodyText') border-red-400 @enderror"></textarea>
                            @error('bodyText') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror

                            <div class="flex justify-between items-center text-[11px] text-gray-400">
                                <span>Tip: WhatsApp formatting like *bold*, _italic_, ~strike~ is supported.</span>
                                <span>{{ strlen($bodyText) }}/4096</span>
                            </div>

                            {{-- Variable Default Hints --}}
                            @if(count($bodyExamples) > 0)
                                <div class="mt-2 space-y-2 pt-2 border-t border-gray-100">
                                    <p class="text-xs font-semibold text-gray-600">Sample values for preview:</p>
                                    @foreach($bodyExamples as $i => $example)
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs text-blue-700 bg-blue-50 px-2 py-1 rounded-md font-mono font-bold flex-shrink-0">@{{ {{ $i+1 }} }}</span>
                                            <input wire:model.live="bodyExamples.{{ $i }}"
                                                   type="text"
                                                   placeholder="Sample value for variable {{ $i+1 }}"
                                                   class="flex-1 border border-gray-300 rounded-lg px-2.5 py-1 text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </section>

                        {{-- Footer (Optional) --}}
                        <section class="border border-gray-200 rounded-2xl p-4 space-y-2">
                            <h3 class="text-xs font-bold text-gray-700 uppercase tracking-wider">Footer <span class="text-gray-400 font-normal">(optional)</span></h3>
                            <input wire:model.live="footerText"
                                   type="text"
                                   maxlength="100"
                                   placeholder="Footer note (e.g. Reply STOP to unsubscribe)"
                                   class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        </section>

                        {{-- Quick Action Buttons --}}
                        <section class="border border-gray-200 rounded-2xl p-4 space-y-3">
                            <div class="flex items-center justify-between">
                                <h3 class="text-xs font-bold text-gray-700 uppercase tracking-wider">Buttons <span class="text-gray-400 font-normal">(optional, max 3)</span></h3>
                                @if(count($buttons) < 3)
                                    <div class="flex items-center gap-1.5">
                                        <button wire:click="addButton('QUICK_REPLY')" type="button" class="text-xs px-2.5 py-1 bg-gray-100 hover:bg-gray-200 rounded-lg text-gray-700 font-medium transition-colors cursor-pointer">+ Quick Reply</button>
                                        <button wire:click="addButton('URL')" type="button" class="text-xs px-2.5 py-1 bg-gray-100 hover:bg-gray-200 rounded-lg text-gray-700 font-medium transition-colors cursor-pointer">+ Website URL</button>
                                        <button wire:click="addButton('PHONE_NUMBER')" type="button" class="text-xs px-2.5 py-1 bg-gray-100 hover:bg-gray-200 rounded-lg text-gray-700 font-medium transition-colors cursor-pointer">+ Phone Call</button>
                                    </div>
                                @endif
                            </div>

                            <div class="space-y-3">
                                @foreach($buttons as $i => $btn)
                                    <div class="bg-gray-50 rounded-xl p-3 border border-gray-200 space-y-2">
                                        <div class="flex items-center justify-between">
                                            <span class="text-[11px] font-bold text-gray-600 uppercase">{{ str_replace('_', ' ', $btn['type'] ?? '') }}</span>
                                            <button wire:click="removeButton({{ $i }})" type="button" class="text-red-500 hover:text-red-700 text-xs font-medium cursor-pointer">Remove</button>
                                        </div>
                                        <input wire:model.live="buttons.{{ $i }}.text"
                                               type="text"
                                               placeholder="Button label"
                                               maxlength="30"
                                               class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                        @if(($btn['type'] ?? '') === 'URL')
                                            <input wire:model.live="buttons.{{ $i }}.url"
                                                   type="url"
                                                   placeholder="https://yourwebsite.com"
                                                   class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                        @elseif(($btn['type'] ?? '') === 'PHONE_NUMBER')
                                            <input wire:model.live="buttons.{{ $i }}.phone_number"
                                                   type="tel"
                                                   placeholder="+91..."
                                                   class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    </div>

                    {{-- RIGHT: WhatsApp Live Chat Bubble Preview --}}
                    <div class="w-80 flex-shrink-0 bg-[#E5DDD5] border-l border-gray-200 flex flex-col p-4 overflow-y-auto"
                         style="background-image: url('https://user-images.githubusercontent.com/15075759/28719144-86dc0f70-73b1-11e7-911d-60d70fcded21.png'); background-size: contain;">
                        <div class="mb-3">
                            <span class="text-[10px] font-bold uppercase tracking-widest text-gray-600 bg-white/80 px-2 py-0.5 rounded-md">Live WhatsApp Preview</span>
                        </div>

                        {{-- Bubble --}}
                        <div class="bg-white rounded-2xl shadow-md p-4 space-y-2 border-t-[3px] border-emerald-500 max-w-full">
                            @if($headerType === 'image')
                                <div class="h-32 bg-gray-100 rounded-xl overflow-hidden flex items-center justify-center border border-gray-100">
                                    @if($headerMediaUrl)
                                        <img src="{{ $headerMediaUrl }}" class="w-full h-full object-cover" onerror="this.style.display='none'">
                                    @else
                                        <span class="text-xs text-gray-400">🖼️ Image Header Preview</span>
                                    @endif
                                </div>
                            @elseif($headerType === 'text' && $headerText)
                                <div class="text-sm font-bold text-gray-900 border-b border-gray-50 pb-1">
                                    {{ $headerText }}
                                </div>
                            @endif

                            {{-- Body with replacements --}}
                            @php
                                $pv = $bodyText;
                                foreach($bodyExamples as $i => $exVal) {
                                    $num = $i + 1;
                                    $pv = str_replace('{{'.$num.'}}', '<strong class="text-emerald-700">'.htmlspecialchars($exVal ?: "{{$num}}").'</strong>', $pv);
                                }
                                $pv = str_ireplace(['{name}', '{{name}}'], '<strong class="text-emerald-700">John Doe</strong>', $pv);
                                $pv = str_ireplace(['{phone}', '{{phone}}'], '<strong class="text-emerald-700">+91 9876543210</strong>', $pv);
                            @endphp
                            <div class="text-xs text-gray-800 whitespace-pre-line leading-relaxed">
                                {!! $pv ?: '<span class="text-gray-400 italic">Type message text on the left...</span>' !!}
                            </div>

                            @if($footerText)
                                <div class="text-[10px] text-gray-400 pt-1 border-t border-gray-100">
                                    {{ $footerText }}
                                </div>
                            @endif

                            @if(!empty($buttons))
                                <div class="border-t border-gray-100 pt-2 flex flex-col gap-1">
                                    @foreach($buttons as $btn)
                                        <div class="text-xs text-center text-blue-600 font-bold py-1.5 bg-gray-50 rounded-lg border border-gray-100">
                                            {{ $btn['text'] ?: 'Button' }}
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            <div class="text-[10px] text-gray-400 text-right">
                                {{ now()->format('g:i A') }} ✓✓
                            </div>
                        </div>
                    </div>

                </div>

                {{-- Builder Actions Footer --}}
                <div class="px-6 py-4 border-t border-gray-200 flex items-center justify-between flex-shrink-0 bg-white">
                    <button wire:click="closeBuilder" type="button"
                            class="px-4 py-2 text-sm text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded-xl transition-colors font-medium cursor-pointer">
                        Cancel
                    </button>
                    <div class="flex items-center gap-2.5">
                        <button wire:click="saveDraft" type="button"
                                wire:loading.attr="disabled"
                                class="px-4 py-2 text-sm text-gray-700 border border-gray-300 rounded-xl hover:bg-gray-50 transition-colors font-semibold cursor-pointer disabled:opacity-50">
                            Save as Draft
                        </button>
                        <button wire:click="saveActive" type="button"
                                wire:loading.attr="disabled"
                                class="px-5 py-2 text-sm bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl shadow-xs transition-all font-bold cursor-pointer disabled:opacity-50">
                            <span wire:loading.remove wire:target="saveActive">Save Template (Ready to Send)</span>
                            <span wire:loading wire:target="saveActive">Saving...</span>
                        </button>
                    </div>
                </div>

            </div>
        </div>
    @endif


    {{-- ══════════════════════════════════════════════════
         SEND TEMPLATE TO CONTACTS MODAL
    ══════════════════════════════════════════════════ --}}
    @if($showSendToContactsModal && $sendTemplate)
        <div class="fixed inset-0 bg-black/60 backdrop-blur-xs z-50 flex items-center justify-center p-3 sm:p-4 animate-fade-in"
             x-on:keydown.escape.window="$wire.closeSendToContactsModal()">
            <div class="bg-white rounded-2xl w-full max-w-3xl max-h-[90vh] flex flex-col shadow-2xl overflow-hidden" @click.stop>
                
                {{-- Header --}}
                <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50/50">
                    <div>
                        <h3 class="text-base font-bold text-gray-900 flex items-center gap-2">
                            <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                            </svg>
                            Send Template: <span class="text-emerald-700">{{ $sendTemplate->display_name }}</span>
                        </h3>
                        <p class="text-xs text-gray-500 mt-0.5">Select one or multiple contacts to dispatch this template immediately</p>
                    </div>
                    <button wire:click="closeSendToContactsModal" class="p-2 text-gray-400 hover:text-gray-600 rounded-xl hover:bg-gray-200 transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                {{-- Connected Device Selector (if multiple lines connected) --}}
                @if(isset($connectedDevices) && $connectedDevices->count() > 1)
                    <div class="px-6 py-2.5 bg-emerald-50/50 border-b border-emerald-100 flex items-center justify-between gap-3">
                        <span class="text-xs font-bold text-emerald-800 uppercase tracking-wider">Send From Line:</span>
                        <div class="flex items-center gap-2 overflow-x-auto">
                            <label class="cursor-pointer">
                                <input type="radio" wire:model.live="targetDevice" value="default" class="hidden">
                                <span class="px-2.5 py-1 rounded-lg text-xs font-semibold transition-all border {{ $targetDevice === 'default' ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs' : 'bg-white text-gray-700 border-gray-200' }}">
                                    Default Active Device
                                </span>
                            </label>
                            @foreach($connectedDevices as $dev)
                                <label class="cursor-pointer">
                                    <input type="radio" wire:model.live="targetDevice" value="{{ $dev->device_id }}" class="hidden">
                                    <span class="px-2.5 py-1 rounded-lg text-xs font-semibold transition-all border flex items-center gap-1.5 {{ $targetDevice === $dev->device_id ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs' : 'bg-white text-gray-700 border-gray-200' }}">
                                        <span class="w-2 h-2 rounded-full bg-emerald-400 inline-block"></span>
                                        {{ $dev->display_name ?: ('Slot #' . $dev->slot_number) }} ({{ $dev->phone_number }})
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Mode Switcher Tabs --}}
                <div class="px-6 pt-3 border-b border-gray-100 flex items-center gap-4">
                    <button type="button"
                            wire:click="$set('sendMode', 'contacts')"
                            class="pb-2 text-xs font-bold uppercase tracking-wider border-b-2 transition-all {{ $sendMode === 'contacts' ? 'border-emerald-600 text-emerald-700' : 'border-transparent text-gray-400 hover:text-gray-600' }}">
                        👥 Select from Contacts ({{ count($selectedContactIds) }} selected)
                    </button>
                    <button type="button"
                            wire:click="$set('sendMode', 'manual')"
                            class="pb-2 text-xs font-bold uppercase tracking-wider border-b-2 transition-all {{ $sendMode === 'manual' ? 'border-emerald-600 text-emerald-700' : 'border-transparent text-gray-400 hover:text-gray-600' }}">
                        📱 Single Phone Number
                    </button>
                </div>

                {{-- Content Area --}}
                <div class="flex-1 overflow-y-auto p-6 space-y-5">
                    
                    @if($sendMode === 'contacts')
                        {{-- Contacts Search & Select --}}
                        <div class="space-y-3">
                            <div class="flex items-center justify-between gap-3">
                                <div class="relative flex-1">
                                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                    </svg>
                                    <input wire:model.live.debounce.250ms="contactSearch"
                                           type="text"
                                           placeholder="Search contact by name or phone..."
                                           class="w-full pl-9 pr-3 py-2 text-xs border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                </div>
                                <label class="flex items-center gap-2 cursor-pointer select-none text-xs font-bold text-gray-700 px-3 py-2 bg-gray-50 hover:bg-gray-100 rounded-xl border border-gray-200">
                                    <input type="checkbox"
                                           wire:model.live="selectAllContacts"
                                           wire:change="toggleSelectAllContacts"
                                           class="rounded text-emerald-600 focus:ring-emerald-500">
                                    <span>Select All ({{ $contacts->count() }})</span>
                                </label>
                            </div>

                            {{-- Scrollable Contacts List --}}
                            <div class="border border-gray-200 rounded-2xl max-h-56 overflow-y-auto divide-y divide-gray-100 bg-white">
                                @forelse($contacts as $contact)
                                    <label class="flex items-center justify-between px-4 py-2.5 hover:bg-emerald-50/50 cursor-pointer transition-colors group select-none">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <input type="checkbox"
                                                   wire:model.live="selectedContactIds"
                                                   value="{{ (string)$contact->id }}"
                                                   class="rounded text-emerald-600 focus:ring-emerald-500 w-4 h-4">
                                            <div class="w-8 h-8 rounded-full bg-emerald-100 text-emerald-800 font-bold flex items-center justify-center text-xs flex-shrink-0">
                                                {{ strtoupper(substr($contact->name ?: 'C', 0, 1)) }}
                                            </div>
                                            <div class="min-w-0">
                                                <p class="text-xs font-bold text-gray-800 truncate group-hover:text-emerald-700">
                                                    {{ $contact->name ?: 'Customer' }}
                                                </p>
                                                <p class="text-[11px] text-gray-400 font-mono">
                                                    {{ $contact->formatted_phone ?: $contact->phone }}
                                                </p>
                                            </div>
                                        </div>
                                        @if(in_array((string)$contact->id, $selectedContactIds))
                                            <span class="text-[10px] font-bold text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded-full">Selected</span>
                                        @endif
                                    </label>
                                @empty
                                    <div class="py-8 text-center text-gray-400 text-xs">
                                        No contacts match your search.
                                    </div>
                                @endforelse
                            </div>
                        </div>
                    @else
                        {{-- Manual Phone Input --}}
                        <div class="grid grid-cols-2 gap-4 bg-gray-50/50 p-4 rounded-2xl border border-gray-200">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Phone Number (with Country Code) <span class="text-red-500">*</span></label>
                                <input wire:model.live="manualPhone"
                                       type="tel"
                                       placeholder="e.g. 918128505330"
                                       class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 bg-white">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Customer Name <span class="text-gray-400 font-normal">(optional)</span></label>
                                <input wire:model.live="manualName"
                                       type="text"
                                       placeholder="e.g. Krish"
                                       class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 bg-white">
                            </div>
                        </div>
                    @endif

                    {{-- Variables Mapping (if template has positional {{1}}, {{2}}) --}}
                    @if($sendTemplate->getVariableCount() > 0)
                        <div class="border border-gray-200 rounded-2xl p-4 bg-gray-50/40 space-y-3">
                            <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider">Dynamic Variables:</h4>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                @for($i = 0; $i < $sendTemplate->getVariableCount(); $i++)
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600 mb-1">
                                            Variable @{{ {{ $i+1 }} }}
                                            @if($i === 0)
                                                <span class="text-emerald-600 font-semibold">(defaults to contact name if blank)</span>
                                            @endif
                                        </label>
                                        <input wire:model.live="sendVariableValues.{{ $i }}"
                                               type="text"
                                               placeholder="Value for variable {{ $i+1 }}"
                                               class="w-full border border-gray-200 rounded-xl px-3 py-1.5 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                    </div>
                                @endfor
                            </div>
                        </div>
                    @endif

                    {{-- Message Preview Box --}}
                    <div class="border border-gray-200 rounded-2xl p-4 bg-gray-50 space-y-2">
                        <span class="text-[10px] font-bold text-gray-500 uppercase tracking-wider">Message Content to Send:</span>
                        <div class="bg-white rounded-xl p-3 border border-gray-200 text-xs text-gray-800 whitespace-pre-line leading-relaxed shadow-2xs">
                            {!! $sendTemplate->renderText($sendVariableValues) !!}
                        </div>
                    </div>

                </div>

                {{-- Footer Actions --}}
                <div class="px-6 py-4 border-t border-gray-100 flex items-center justify-between bg-gray-50/50">
                    <button wire:click="closeSendToContactsModal"
                            class="px-4 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900 rounded-xl hover:bg-gray-100 transition-colors cursor-pointer">
                        Cancel
                    </button>

                    @php
                        $targetCount = $sendMode === 'manual' ? 1 : count($selectedContactIds);
                    @endphp

                    <button wire:click="sendTemplateToContacts"
                            wire:loading.attr="disabled"
                            @if($sendMode === 'contacts' && empty($selectedContactIds)) disabled @endif
                            class="flex items-center gap-2 px-6 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-xs transition-all cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed active:scale-95">
                        <span wire:loading.remove wire:target="sendTemplateToContacts" class="flex items-center gap-1.5">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                            </svg>
                            <span>Send to {{ $targetCount }} Contact{{ $targetCount === 1 ? '' : 's' }}</span>
                        </span>
                        <span wire:loading wire:target="sendTemplateToContacts" class="flex items-center gap-1.5">
                            <svg class="w-4 h-4 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                            </svg>
                            <span>Sending Messages...</span>
                        </span>
                    </button>
                </div>

            </div>
        </div>
    @endif


    {{-- ══════════════════════════════════════════════════
         PREVIEW MODAL
    ══════════════════════════════════════════════════ --}}
    @if($showPreview && $previewTemplate)
        <div class="fixed inset-0 bg-black/60 backdrop-blur-xs z-50 flex items-center justify-center p-4"
             x-on:keydown.escape.window="$wire.closePreview()">
            <div class="bg-white rounded-2xl w-full max-w-lg shadow-2xl overflow-hidden" @click.stop>
                <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50/50">
                    <div>
                        <h3 class="font-bold text-gray-900 text-sm">{{ $previewTemplate->display_name }}</h3>
                        <span class="text-xs text-gray-400 font-mono">{{ $previewTemplate->name }}</span>
                    </div>
                    <button wire:click="closePreview" class="p-2 text-gray-400 hover:text-gray-700 rounded-xl hover:bg-gray-100">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div class="p-6 space-y-4">
                    <div class="rounded-2xl p-4 bg-[#efeae2] border border-gray-200"
                         style="background-image: url('https://user-images.githubusercontent.com/15075759/28719144-86dc0f70-73b1-11e7-911d-60d70fcded21.png'); background-size: contain;">
                        <div class="bg-white rounded-xl shadow-md p-4 space-y-2 border-t-[3px] border-emerald-500">
                            @if(!empty($previewTemplate->header))
                                @if(($previewTemplate->header['type'] ?? '') === 'text')
                                    <div class="text-xs font-bold text-gray-900 border-b pb-1">
                                        {{ $previewTemplate->header['text'] }}
                                    </div>
                                @elseif(($previewTemplate->header['type'] ?? '') === 'image' && !empty($previewTemplate->header['example_url']))
                                    <img src="{{ $previewTemplate->header['example_url'] }}" class="w-full h-32 object-cover rounded-lg">
                                @endif
                            @endif
                            <div class="text-xs text-gray-800 whitespace-pre-line leading-relaxed">
                                {!! $previewTemplate->getPreviewBody() !!}
                            </div>
                            @if($previewTemplate->footer)
                                <div class="text-[10px] text-gray-400 border-t pt-1">
                                    {{ $previewTemplate->footer }}
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="px-6 py-3 border-t border-gray-100 flex justify-end bg-gray-50/50">
                    <button wire:click="closePreview" class="px-4 py-2 text-xs font-semibold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 transition-colors">
                        Close
                    </button>
                </div>
            </div>
        </div>
    @endif


    {{-- ══════════════════════════════════════════════════
         DELETE CONFIRMATION MODAL
    ══════════════════════════════════════════════════ --}}
    @if($showDelete && $deleteTemplate)
        <div class="fixed inset-0 bg-black/60 backdrop-blur-xs z-50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl w-full max-w-sm shadow-2xl p-6" @click.stop>
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-10 h-10 rounded-full bg-red-100 flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </div>
                    <div>
                        <h3 class="font-bold text-gray-900 text-sm">Delete Template</h3>
                        <p class="text-xs text-gray-500">This template will be permanently removed.</p>
                    </div>
                </div>
                <p class="text-xs text-gray-700 mb-5">
                    Are you sure you want to delete <strong>{{ $deleteTemplate->display_name }}</strong>?
                </p>
                <div class="flex gap-3">
                    <button wire:click="$set('showDelete', false)" class="flex-1 px-4 py-2 text-xs font-semibold border border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-colors">
                        Cancel
                    </button>
                    <button wire:click="deleteTemplate" class="flex-1 px-4 py-2 text-xs font-bold bg-red-600 text-white rounded-xl hover:bg-red-700 transition-colors">
                        Delete
                    </button>
                </div>
            </div>
        </div>
    @endif

</div>

<script>
function templateManager() {
    return {};
}
</script>
