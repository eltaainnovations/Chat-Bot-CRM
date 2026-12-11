<div wire:poll.30s="loadAccounts" class="w-full flex flex-col items-center">
    @php
        $selectedDigits = preg_replace('/\D/', '', $selectedPhone ?? '');
        $isAllChatsSelected = empty($selectedPhone) || $selectedPhone === 'all';
        $totalUnreadCount = (int) ($totalUnreadCount ?? 0);
    @endphp

    @if(count($connectedDevices) <= 1)
        {{-- Single standalone Chat button when 0 or 1 device is connected --}}
        <div class="relative group">
            <a href="{{ route('chat') }}" aria-label="Chats" data-nav="chat"
               class="relative w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 focus:outline-none
                   {{ $isChatRoute ? 'sidebar-nav-active' : 'text-gray-400 hover:bg-white/10 hover:text-white' }}">
                @if($isChatRoute)
                    <span class="sidebar-active-indicator"></span>
                @endif
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/>
                </svg>
                @if($totalUnreadCount > 0)
                    <span class="absolute -top-1 -right-1 flex items-center justify-center min-w-[18px] h-[18px] px-1 bg-[#25D366] text-white text-[10px] font-bold rounded-full border border-gray-900 shadow-sm leading-none pointer-events-none">
                        {{ $totalUnreadCount > 99 ? '99+' : $totalUnreadCount }}
                    </span>
                @endif
            </a>
            <div class="sidebar-tooltip">
                <span>Chats</span>
                @if($isChatRoute)
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                @endif
            </div>
        </div>
    @else
        {{-- Unified Chat Navigation with Multiple Connected Devices --}}
        <div class="relative w-11 py-1.5 px-0.5 rounded-2xl bg-gray-950/80 border border-white/10 shadow-lg flex flex-col items-center" data-nav="chat"
             style="width: 44px; background-color: rgba(3, 7, 18, 0.85); border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 16px;"
             x-data="{
                 activePhone: '{{ $isAllChatsSelected ? 'all' : $selectedDigits }}',
                 isSwitching: false,
                 init() {
                     window.addEventListener('active-phone-filter-changed', (e) => {
                         const p = (e.detail && e.detail.phone) ? e.detail.phone : 'all';
                         this.activePhone = (p === 'all') ? 'all' : String(p).replace(/\D/g, '');
                         this.isSwitching = false;
                     });
                 },
                 isOnChatPage() {
                     return /(^|\/)chat(\/|$|\?)/.test(window.location.pathname);
                 },
                 isAll() {
                     return this.isOnChatPage() && (!this.activePhone || this.activePhone === 'all');
                 },
                 isDevice(digits) {
                     if (!this.isOnChatPage()) return false;
                     if (!this.activePhone || this.activePhone === 'all') return false;
                     return String(this.activePhone).replace(/\D/g, '') === String(digits).replace(/\D/g, '');
                 },
                 select(phone, account) {
                     const onChat = this.isOnChatPage();

                     // If not on chat page, ALWAYS redirect to chat page!
                     if (!onChat) {
                         window.location.href = (phone === 'all')
                             ? '{{ route('chat', ['phone' => 'all']) }}'
                             : '{{ route('chat') }}?phone=' + encodeURIComponent(phone);
                         return;
                     }

                     const targetDigits = (phone === 'all') ? 'all' : String(phone).replace(/\D/g, '');
                     const currentDigits = (!this.activePhone || this.activePhone === 'all') ? 'all' : String(this.activePhone).replace(/\D/g, '');
                     if (targetDigits === currentDigits && !this.isSwitching) {
                         return; // Already selected on chat page, skip redundant server calls
                     }
                     this.activePhone = targetDigits;
                     this.isSwitching = true;
                     setTimeout(() => { this.isSwitching = false; }, 800);

                     $dispatch('filter-by-connected-phone', { phone: phone, account: account });
                     try {
                         const u = new URL(window.location.href);
                         u.searchParams.set('phone', phone);
                         window.history.replaceState({}, '', u.toString());
                     } catch(e) {}
                 }
             }">

            {{-- 1. All Chats Button --}}
            <div class="relative group">
                <button type="button"
                   @click="select('all', {
                       is_all_mode: true,
                       name: 'All Chats',
                       slot_number: null,
                       phone: null,
                       subtitle: 'Combined View ({{ count($connectedDevices) }} Lines)',
                       avatar_url: null,
                       total_devices: {{ count($connectedDevices) }},
                       is_filtered: false
                   })"
                   aria-label="All Chats (Combined View)"
                   class="relative w-8 h-8 rounded-xl flex items-center justify-center transition-all duration-150 cursor-pointer select-none focus:outline-none"
                   style="width: 32px; height: 32px; border-radius: 12px;"
                   :class="isAll()
                       ? 'bg-gradient-to-br from-emerald-500 to-teal-700 text-white ring-2 ring-emerald-400 ring-offset-1 ring-offset-gray-950 shadow-md shadow-emerald-500/40 z-10'
                       : 'text-gray-400 hover:text-white hover:bg-white/10'">

                    <svg class="w-4.5 h-4.5" style="width: 18px; height: 18px;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/>
                    </svg>

                    @if($totalUnreadCount > 0)
                        <span class="absolute -top-1 -right-1 min-w-[15px] h-[15px] px-0.5 bg-[#25D366] text-white text-[7.5px] font-black rounded-full flex items-center justify-center shadow-lg ring-1 ring-gray-900 leading-none pointer-events-none z-20"
                              style="min-width: 15px; height: 15px; font-size: 7.5px; line-height: 1; background-color: #25D366; border-radius: 9999px;">
                            {{ $totalUnreadCount > 99 ? '99+' : $totalUnreadCount }}
                        </span>
                    @endif
                </button>
                <div class="sidebar-tooltip">
                    <span>All Chats (Combined)</span>
                </div>
            </div>

            {{-- 2. Subtle Divider --}}
            <div class="relative w-full flex items-center justify-center my-1">
                <div class="w-3.5 h-[1px] bg-white/10" style="width: 14px; height: 1px; background-color: rgba(255, 255, 255, 0.1);"></div>
            </div>

            {{-- 3. Connected Devices Vertical Branch --}}
            <div class="relative flex flex-col items-center gap-2 w-full">
                @foreach($connectedDevices as $index => $dev)
                    @php
                        $devRawPhone = (string) $dev['phone_number'];
                        $devDigits   = preg_replace('/\D/', '', $devRawPhone);
                        $slotNum     = $dev['slot_number'];
                        $name        = trim($dev['display_name'] ?? '');
                        $firstChar   = mb_substr($name, 0, 1);
                        $isEmoji     = preg_match('/[\x{1F300}-\x{1F9FF}\x{2600}-\x{26FF}]/u', $firstChar);
                        $initial     = $isEmoji ? $firstChar : (mb_strtoupper($firstChar) ?: (string)$slotNum);
                    @endphp

                    <div class="relative group flex items-center justify-center">
                        {{-- Active Left Pip indicator --}}
                        <span x-show="isDevice('{{ $devDigits }}')" x-cloak
                              class="absolute -left-1.5 top-1/2 -translate-y-1/2 w-1 h-3.5 bg-[#00a884] rounded-r-full shadow-[0_0_8px_#00a884] z-30"></span>

                        <button type="button"
                           @click="select('{{ $devRawPhone }}', {
                               is_all_mode: false,
                               name: @js($name),
                               slot_number: {{ $slotNum }},
                               phone: @js($devRawPhone),
                               subtitle: null,
                               avatar_url: @js($dev['avatar_url'] ?? ''),
                               total_devices: {{ count($connectedDevices) }},
                               is_filtered: true
                           })"
                           aria-label="Device #{{ $slotNum }}: {{ $name }}"
                           class="relative w-8 h-8 rounded-full flex items-center justify-center transition-all duration-150 cursor-pointer select-none focus:outline-none"
                           style="width: 32px; height: 32px; border-radius: 9999px;"
                           :class="isDevice('{{ $devDigits }}')
                               ? 'ring-[2.5px] ring-[#00a884] ring-offset-2 ring-offset-[#111b21] scale-105 z-20 shadow-[0_0_12px_rgba(0,168,132,0.7)] opacity-100'
                               : 'opacity-75 hover:opacity-100 hover:scale-105'">

                            {{-- Avatar Container with border --}}
                            <div class="w-full h-full rounded-full overflow-hidden flex items-center justify-center bg-gray-900 border transition-colors"
                                 style="width: 32px; height: 32px; border-radius: 9999px;"
                                 :class="isDevice('{{ $devDigits }}') ? 'border-[#00a884]' : 'border-white/10'">
                                @if(!empty($dev['avatar_url']))
                                    <img src="{{ $dev['avatar_url'] }}" alt="{{ $name }}" class="w-full h-full object-cover" />
                                @else
                                    <div class="w-full h-full rounded-full bg-gradient-to-br from-emerald-600 to-teal-800 text-white flex items-center justify-center font-bold text-xs select-none"
                                         style="width: 100%; height: 100%; border-radius: 9999px;">
                                        {{ $initial }}
                                    </div>
                                @endif
                            </div>

                            {{-- Active Online Dot --}}
                            <span class="absolute -bottom-0.5 -right-0.5 flex h-2 w-2 z-10 pointer-events-none" style="width: 8px; height: 8px;">
                                <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500 border border-gray-900" style="width: 8px; height: 8px; background-color: #10b981; border-radius: 9999px;"></span>
                            </span>

                            {{-- Unread Badge --}}
                            @if($dev['unread_count'] > 0)
                                <span class="absolute -top-1 -right-1 min-w-[14px] h-[14px] px-0.5 bg-rose-500 text-white text-[7px] font-black rounded-full flex items-center justify-center shadow-lg ring-1 ring-gray-900 leading-none pointer-events-none z-20"
                                      style="min-width: 14px; height: 14px; font-size: 7px; line-height: 1; background-color: #f43f5e; border-radius: 9999px;">
                                    {{ $dev['unread_count'] > 99 ? '99+' : $dev['unread_count'] }}
                                </span>
                            @endif
                        </button>

                        {{-- Tooltip --}}
                        <div class="sidebar-tooltip">
                            <span class="px-1 py-0.5 rounded text-[9px] font-mono font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">#{{ $slotNum }}</span>
                            <span>{{ $name }}</span>
                            @if($dev['unread_count'] > 0)
                                <span class="sidebar-tooltip-badge">{{ $dev['unread_count'] }} unread</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
