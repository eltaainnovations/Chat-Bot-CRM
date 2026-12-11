<div>
    <div class="relative group" x-data="{ open: false }" @click.outside="open = false" @close-notification-dropdown.window="open = false">
        {{-- Bell Button --}}
        <button @click="open = !open; if(open) $wire.refreshNotifications()"
                class="relative w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 text-gray-400 hover:bg-white/10 hover:text-white cursor-pointer focus:outline-none"
                aria-label="Notifications">
            {{-- Modern Bell Icon --}}
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
            </svg>
            
            @if($unreadCount > 0)
                <span class="absolute top-1 right-1 w-4 h-4 bg-red-500 text-white text-[9px] font-extrabold rounded-full flex items-center justify-center leading-none shadow-sm animate-pulse">
                    {{ $unreadCount > 9 ? '9+' : $unreadCount }}
                </span>
            @endif
        </button>

        {{-- Tooltip Toolbar --}}
        <div x-show="!open" class="sidebar-tooltip">
            <span>Notifications</span>
            @if($unreadCount > 0)
                <span class="sidebar-tooltip-badge sidebar-tooltip-badge-red">
                    {{ $unreadCount }}
                </span>
            @endif
        </div>

   
        <div x-show="open"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 translate-y-2 scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 scale-100"
             x-transition:leave-end="opacity-0 translate-y-2 scale-95"
             class="absolute z-50 bg-white rounded-2xl shadow-[0_12px_42px_rgba(0,0,0,0.18)] border border-gray-200 overflow-hidden"
             style="display: none; width: 380px !important; min-width: 0 !important; max-width: calc(100vw - 88px) !important; left: 72px; bottom: 0;">

            {{-- Header --}}
            <div class="flex items-center justify-between px-6 py-4 bg-gray-50 border-b border-gray-150">
                <div class="flex items-center gap-2">
                    <span class="text-sm font-extrabold text-gray-900 tracking-tight">Notifications</span>
                    @if($unreadCount > 0)
                        <span class="px-2.5 py-0.5 text-[11px] font-extrabold bg-indigo-100 text-indigo-700 rounded-full flex-shrink-0">
                            {{ $unreadCount }} new
                        </span>
                    @endif
                </div>
                @if($unreadCount > 0)
                    <button wire:click="markAllAsRead"
                            class="text-xs font-bold text-indigo-600 hover:text-indigo-800 transition-colors flex-shrink-0">
                        Mark all read
                    </button>
                @endif
            </div>

           
            <div class="overflow-y-auto max-h-[380px] divide-y divide-gray-100">
                @forelse($notifications as $notif)
                    <div wire:key="notif-{{ $notif->id }}"
                         wire:click="markAsReadAndRedirect({{ $notif->id }})"
                         class="flex items-start gap-4 px-6 py-4 cursor-pointer transition-all duration-200 border-l-4
                                {{ $notif->is_read ? 'bg-white border-l-transparent hover:bg-gray-50' : 'bg-indigo-50/40 border-l-indigo-600 hover:bg-indigo-50/70' }}">

                       
                        @switch($notif->type)
                            @case('MESSAGE')
                                <div class="bg-emerald-100 text-emerald-700 w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 shadow-sm border border-emerald-200/50">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                                    </svg>
                                </div>
                                @break
                            @case('NOTE')
                                <div class="bg-amber-100 text-amber-750 w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 shadow-sm border border-amber-200/50">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                    </svg>
                                </div>
                                @break
                            @case('ASSIGNMENT')
                                <div class="bg-indigo-100 text-indigo-700 w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 shadow-sm border border-indigo-200/50">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
                                    </svg>
                                </div>
                                @break
                            @case('CLOSE')
                                <div class="bg-rose-100 text-rose-700 w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 shadow-sm border border-rose-200/50">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                    </svg>
                                </div>
                                @break
                            @case('APPROVED')
                                <div class="bg-emerald-100 text-emerald-700 w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 shadow-sm border border-emerald-200/50">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                </div>
                                @break
                            @case('REJECTED')
                                <div class="bg-rose-100 text-rose-700 w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 shadow-sm border border-rose-200/50">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                </div>
                                @break
                            @default
                                <div class="bg-blue-100 text-blue-700 w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 shadow-sm border border-blue-200/50">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                </div>
                        @endswitch

                        {{-- Body & Meta --}}
                        <div class="flex-1 min-w-0">
                            <h4 class="text-[13px] font-bold text-gray-900 leading-snug tracking-tight">{{ $notif->title }}</h4>
                            <p class="text-[12px] text-gray-700 mt-1 leading-relaxed break-words font-medium">{{ $notif->message }}</p>
                            <span class="text-[11px] text-gray-500 mt-1.5 flex items-center gap-1 font-medium">
                                <svg class="text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="width: 14px; height: 14px;">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                                <span>{{ $notif->created_at->diffForHumans() }}</span>
                            </span>
                        </div>
                    </div>
                @empty
                    <div class="flex flex-col items-center justify-center py-12 text-center px-6">
                        <div class="w-12 h-12 bg-gray-50 rounded-full flex items-center justify-center mb-3">
                            <svg class="w-6 h-6 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                      d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                            </svg>
                        </div>
                        <p class="text-xs font-bold text-gray-500">All caught up!</p>
                        <p class="text-[11px] text-gray-450 mt-0.5 px-4 leading-normal">New alerts, client messages, and note assignments will appear here in real-time.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
    <script>
    (function () {
        /**
         * Subscribe to private user channel for template status + notification events.
         *
         * IMPORTANT: This <script> block lives inside a Livewire component view and
         * is therefore re-executed on every Livewire re-render (e.g. refreshNotifications,
         * markAllAsRead, etc.).  Without a guard, each re-render stacks another
         * .listen() callback on the same Echo channel, causing toasts to fire
         * multiple times (once per re-render that has occurred so far).
         *
         * The window.__notifBellSubscribed flag ensures we only ever subscribe once,
         * no matter how many times Livewire re-renders this component.
         */
        function subscribeEchoChannels() {
            if (!window.Echo || !{{ auth()->id() }}) return;

            // Guard: only register listeners once for this user session
            var guardKey = '__notifBellSubscribed_{{ auth()->id() }}';
            if (window[guardKey]) return;
            window[guardKey] = true;

            // ── Private user channel: template & notification events ──────────
            var __tenant = window.__broadcastTenant || 'app';
            window.Echo.private(__tenant + '.user.{{ auth()->id() }}')
                .listen('.template.status.changed', function (data) {
                    Livewire.dispatch('templateStatusChanged');
                })
                .listen('.notification.created', function (data) {
                    Livewire.dispatch('notificationCreated');
                });
        }

        document.addEventListener('livewire:initialized', function () {
            @auth
            subscribeEchoChannels();
            @endauth
        });
    })();
    </script>
</div>