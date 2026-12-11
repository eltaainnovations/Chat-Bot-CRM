@php
    $wireModel = $wireModel ?? 'scheduleTimezone';
    $currentVal = (isset($this) && is_object($this) ? ($this->{$wireModel} ?? null) : null) ?? ($$wireModel ?? null) ?? ($wireModel === 'systemTimezone' ? \App\Helpers\TimezoneHelper::getSystemTimezone() : 'Asia/Kolkata');
    $currentInfo = \App\Helpers\TimezoneHelper::getTimezoneInfo($currentVal);
@endphp

<div wire:key="tz-combobox-{{ $wireModel }}-{{ md5($currentVal) }}"
     x-data="{
        open: false,
        search: '',
        tab: 'Popular',
        wireProperty: '{{ $wireModel }}',
        selectedTz: '{{ $currentVal }}',
        init() {
            this.syncFromLivewire();
            if (this.wireProperty && typeof $wire !== 'undefined') {
                this.$watch('$wire.' + this.wireProperty, (newVal) => {
                    if (newVal) {
                        this.selectedTz = newVal;
                    }
                });
            }
        },
        syncFromLivewire() {
            if (this.wireProperty && typeof $wire !== 'undefined') {
                try {
                    let liveVal = $wire.get(this.wireProperty);
                    if (liveVal) {
                        this.selectedTz = liveVal;
                    }
                } catch(e) {}
            }
        },
        get items() {
            return window._WBC_TZ_LIST || [];
        },
        get selectedItem() {
            let cur = this.selectedTz || (typeof $wire !== 'undefined' ? $wire.get(this.wireProperty) : null) || '{{ $currentVal }}';
            let found = this.items.find(i => i.tz === cur);
            if (found) return found;
            return {
                tz: cur,
                name: (cur || 'UTC').replace(/_/g, ' '),
                city: (cur || 'UTC').split('/')[1] || cur || 'UTC',
                flag: '{{ $currentInfo['flag'] }}' || '🌐',
                region: 'Global',
                offset: '{{ $currentInfo['offset'] }}' || ''
            };
        },
        filteredItems() {
            let q = this.search.trim().toLowerCase();
            return this.items.filter(item => {
                let matchesTab = true;
                if (this.tab === 'Popular') {
                    matchesTab = item.region === 'Popular';
                } else if (this.tab !== 'All') {
                    if (this.tab === 'Other') {
                        matchesTab = !['Popular', 'Asia', 'America', 'Europe'].includes(item.region);
                    } else {
                        matchesTab = item.region === this.tab;
                    }
                }

                if (q) {
                    let searchStr = (item.name + ' ' + item.tz + ' ' + item.offset).toLowerCase();
                    return searchStr.includes(q);
                }
                return matchesTab;
            });
        },
        selectTimezone(tz) {
            this.selectedTz = tz;
            if (this.wireProperty && typeof $wire !== 'undefined') {
                try {
                    $wire.set(this.wireProperty, tz);
                } catch(e) {}
            }
            this.open = false;
            this.search = '';
            this.$dispatch('timezone-changed', tz);
        }
    }"
    class="relative w-full"
    @timezone-changed.window="if($event.detail && wireProperty === 'systemTimezone') { selectedTz = $event.detail; }"
    @click.outside="open = false"
    @keydown.escape.stop="open = false">

    {{-- ── Compact Single-Line Trigger Button ── --}}
    <button type="button"
        @click="open = !open; if(open) $nextTick(() => $refs.tzSearchInput?.focus())"
        class="w-full h-10 flex items-center justify-between gap-2 px-3 rounded-xl border transition-all text-left group cursor-pointer shadow-2xs {{ $themeColor === 'amber' ? 'bg-amber-50/40 hover:bg-white border-amber-200/80 hover:border-amber-400 focus:ring-2 focus:ring-amber-500/20' : 'bg-gray-50/70 hover:bg-white border-gray-200 hover:border-[#00A884] focus:ring-2 focus:ring-[#00A884]/20' }}"
        :class="open ? '{{ $themeColor === 'amber' ? 'ring-2 ring-amber-500/30 border-amber-500 bg-white' : 'ring-2 ring-[#00A884]/30 border-[#00A884] bg-white' }}' : ''"
        aria-haspopup="listbox"
        :aria-expanded="open">

        {{-- Left: Flag + City Name + Offset --}}
        <div class="flex items-center gap-2 min-w-0 flex-1">
            <span class="text-base leading-none shrink-0" x-text="selectedItem.flag">{{ $currentInfo['flag'] }}</span>
            <span class="text-xs font-semibold text-gray-900 truncate" x-text="selectedItem.city || selectedItem.name">{{ $currentInfo['city'] ?? $currentInfo['name'] }}</span>
            <span class="text-[11px] text-gray-400 font-mono truncate" x-text="'(' + selectedItem.offset + ')'">({{ $currentInfo['offset'] }})</span>
        </div>

        {{-- Right: Chevron arrow --}}
        <div class="w-5 h-5 rounded-md flex items-center justify-center text-gray-400 group-hover:text-gray-700 transition-colors shrink-0">
            <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="open ? 'rotate-180 text-{{ $themeColor === 'amber' ? 'amber-600' : '[#00A884]' }}' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
            </svg>
        </div>
    </button>

    {{-- ── Compact Searchable Dropdown Popup ── --}}
    <div x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-120 transform"
        x-transition:enter-start="opacity-0 translate-y-1 scale-98"
        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition ease-in duration-80 transform"
        x-transition:leave-start="opacity-100 translate-y-0 scale-100"
        x-transition:leave-end="opacity-0 translate-y-1 scale-98"
        class="absolute left-0 right-0 top-full mt-1.5 z-[80] bg-white rounded-xl shadow-2xl border border-gray-200 overflow-hidden flex flex-col"
        style="display: none; max-height: 330px; box-shadow: 0 20px 45px -10px rgba(0, 0, 0, 0.25), 0 0 0 1px rgba(0, 0, 0, 0.08);"
        @click.stop>

        {{-- Top Search Bar Header --}}
        <div class="p-2 border-b border-gray-100 bg-gray-50/90">
            <div class="relative">
                <svg class="w-3.5 h-3.5 text-gray-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input type="text"
                    x-ref="tzSearchInput"
                    x-model="search"
                    placeholder="Search city or offset (e.g., Dubai, London, +4)..."
                    class="w-full pl-8 pr-7 py-1.5 text-xs text-gray-900 bg-white border border-gray-200 rounded-lg focus:outline-none focus:ring-1 focus:ring-{{ $themeColor === 'amber' ? 'amber-500 border-amber-500' : '[#00A884] border-[#00A884]' }} transition-all placeholder-gray-400">
                
                {{-- Clear button --}}
                <button type="button"
                    x-show="search.length > 0"
                    x-cloak
                    style="display: none;"
                    @click="search = ''; $refs.tzSearchInput.focus()"
                    class="absolute right-2 top-1/2 -translate-y-1/2 p-0.5 rounded-full text-gray-400 hover:text-gray-600">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            {{-- Category Filter Chips --}}
            <div class="flex items-center gap-1 overflow-x-auto pt-1.5 scrollbar-none text-[10px] font-semibold">
                <button type="button"
                    @click="tab = 'Popular'; search = ''"
                    class="px-2 py-0.5 rounded-md shrink-0 transition-all cursor-pointer"
                    :class="tab === 'Popular' && !search ? 'bg-{{ $themeColor === 'amber' ? 'amber-500 text-white' : '[#00A884] text-white' }}' : 'bg-white text-gray-600 hover:bg-gray-100 border border-gray-200/80'">
                    Popular
                </button>
                <button type="button"
                    @click="tab = 'Asia'; search = ''"
                    class="px-2 py-0.5 rounded-md shrink-0 transition-all cursor-pointer"
                    :class="tab === 'Asia' && !search ? 'bg-{{ $themeColor === 'amber' ? 'amber-500 text-white' : '[#00A884] text-white' }}' : 'bg-white text-gray-600 hover:bg-gray-100 border border-gray-200/80'">
                    Asia
                </button>
                <button type="button"
                    @click="tab = 'America'; search = ''"
                    class="px-2 py-0.5 rounded-md shrink-0 transition-all cursor-pointer"
                    :class="tab === 'America' && !search ? 'bg-{{ $themeColor === 'amber' ? 'amber-500 text-white' : '[#00A884] text-white' }}' : 'bg-white text-gray-600 hover:bg-gray-100 border border-gray-200/80'">
                    Americas
                </button>
                <button type="button"
                    @click="tab = 'Europe'; search = ''"
                    class="px-2 py-0.5 rounded-md shrink-0 transition-all cursor-pointer"
                    :class="tab === 'Europe' && !search ? 'bg-{{ $themeColor === 'amber' ? 'amber-500 text-white' : '[#00A884] text-white' }}' : 'bg-white text-gray-600 hover:bg-gray-100 border border-gray-200/80'">
                    Europe
                </button>
                <button type="button"
                    @click="tab = 'Other'; search = ''"
                    class="px-2 py-0.5 rounded-md shrink-0 transition-all cursor-pointer"
                    :class="tab === 'Other' && !search ? 'bg-{{ $themeColor === 'amber' ? 'amber-500 text-white' : '[#00A884] text-white' }}' : 'bg-white text-gray-600 hover:bg-gray-100 border border-gray-200/80'">
                    Other
                </button>
                <button type="button"
                    @click="tab = 'All'; search = ''"
                    class="px-2 py-0.5 rounded-md shrink-0 transition-all cursor-pointer"
                    :class="tab === 'All' && !search ? 'bg-{{ $themeColor === 'amber' ? 'amber-500 text-white' : '[#00A884] text-white' }}' : 'bg-white text-gray-600 hover:bg-gray-100 border border-gray-200/80'">
                    All
                </button>
            </div>
        </div>

        {{-- Items List --}}
        <div class="overflow-y-auto flex-1 p-1 space-y-0.5" style="max-height: 220px;">
            <template x-for="item in filteredItems()" :key="item.tz + '_' + item.region">
                <button type="button"
                    @click="selectTimezone(item.tz)"
                    class="w-full flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg text-left text-xs transition-all cursor-pointer group"
                    :class="selectedTz === item.tz ? '{{ $themeColor === 'amber' ? 'bg-amber-50 text-amber-950 font-semibold' : 'bg-emerald-50 text-emerald-950 font-semibold' }}' : 'hover:bg-gray-50 text-gray-700'">
                    
                    {{-- Left item info --}}
                    <div class="flex items-center gap-2 min-w-0 flex-1">
                        <span class="text-sm shrink-0" x-text="item.flag"></span>
                        <div class="min-w-0 truncate">
                            <span class="font-medium truncate text-gray-800" x-text="item.name"></span>
                        </div>
                    </div>

                    {{-- Right offset badge & check --}}
                    <div class="flex items-center gap-1.5 shrink-0">
                        <span class="text-[9px] font-mono font-medium px-1.5 py-0.5 rounded bg-gray-100 text-gray-500" x-text="item.offset"></span>
                        
                        {{-- Active Checkmark --}}
                        <div class="w-3.5 h-3.5 flex items-center justify-center shrink-0">
                            <svg x-show="selectedTz === item.tz" x-cloak style="display: none;" class="w-3.5 h-3.5 {{ $themeColor === 'amber' ? 'text-amber-600' : 'text-[#00A884]' }}" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                            </svg>
                        </div>
                    </div>
                </button>
            </template>

            {{-- Empty search result --}}
            <div x-show="filteredItems().length === 0" x-cloak style="display: none;" class="py-4 text-center text-gray-400">
                <p class="text-xs font-semibold text-gray-500">No timezones found</p>
                <button type="button" @click="search = ''; tab = 'All'" class="mt-1 text-[11px] font-semibold text-[#00A884] hover:underline cursor-pointer">
                    Clear filter
                </button>
            </div>
        </div>
    </div>
</div>
