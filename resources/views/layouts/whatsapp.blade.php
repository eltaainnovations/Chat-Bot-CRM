<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @auth
    <meta name="session-hash" content="{{ session()->getId() ? hash('sha256', session()->getId()) : '' }}">
    @endauth
    <title>{{ config('app.name', 'Laravel') }}</title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}?v=2">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}?v=2">
    <link rel="icon" type="image/png" href="{{ asset('images/fav.png') }}?v=2">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}?v=2">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}?v=2">
    
    <!-- Flatpickr for Date Range Picker -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

    @include('partials.broadcast-init')
    @auth
<script>
    // Guard against this inline script re-running on every Livewire
    // wire:navigate transition (Livewire re-executes inline <script>
    // tags on SPA navigation, but Alpine's `alpine:init` event only
    // ever fires once on the very first real page load — so a second
    // listener attached here would never fire, and the store would
    // stay permanently undefined on subsequent in-app navigations).
    if (!window.__presenceInitDone) {
        window.__presenceInitDone = true;

        function registerPresenceStore() {
            if (!Alpine.store('presence')) {
                Alpine.store('presence', {
                    onlineUserIds: [],
                    isOnline(id) { return this.onlineUserIds.includes(id); },
                });
            }
        }

        if (window.Alpine) {
            registerPresenceStore();
        } else {
            document.addEventListener('alpine:init', registerPresenceStore);
        }

        (function joinPresenceWhenReady() {
            function tryJoin() {
                if (!window.Echo || typeof window.Echo.join !== 'function' || !window.Alpine || !Alpine.store('presence')) {
                    setTimeout(tryJoin, 200);
                    return;
                }
                window.Echo.join((window.__broadcastTenant || 'app') + '.presence.online')
                    .here(users => {
                        Alpine.store('presence').onlineUserIds = users.map(u => u.id);
                    })
                    .joining(user => {
                        const store = Alpine.store('presence');
                        if (!store.onlineUserIds.includes(user.id)) {
                            store.onlineUserIds = [...store.onlineUserIds, user.id];
                        }
                    })
                    .leaving(user => {
                        const store = Alpine.store('presence');
                        store.onlineUserIds = store.onlineUserIds.filter(id => id !== user.id);
                    });

                // Listen for global connection status updates
                window.Echo.private((window.__broadcastTenant || 'app') + '.global.inbox')
                    .listen('.WhatsAppConnectionStatusChanged', function(e) {
                        window.dispatchEvent(new CustomEvent('wa-connection-changed', { detail: { status: e.status } }));
                        if (e.status === 'connected') {
                            window.dispatchEvent(new CustomEvent('wa-connected'));
                        } else if (e.status === 'disconnected') {
                            window.dispatchEvent(new CustomEvent('wa-disconnected'));
                        }
                        if (typeof window.Livewire !== 'undefined') {
                            window.Livewire.dispatch('wa-connection-changed', { status: e.status });
                        }
                    });
            }
            tryJoin();
        })();

        // Team Notifications
        (function joinNotificationsWhenReady() {
            function tryJoinNotifications() {
                if (!window.Echo || typeof window.Echo.private !== 'function') {
                    setTimeout(tryJoinNotifications, 200);
                    return;
                }

                window.Echo.private('App.Models.User.' + {{ auth()->id() }})
                    .listen('.user.force.logout', (e) => {
                        const myHash = document.querySelector('meta[name="session-hash"]')?.content || '';
                        if (!e?.target_session_hash || (myHash && e.target_session_hash === myHash)) {
                            window.location.reload();
                        }
                    })
                    .listen('.Illuminate\\Notifications\\Events\\BroadcastNotificationCreated', (notification) => {
                        let title = 'New Team Message';
                        let bodyText = notification.sender_name + ' sent you a message.';
                        if (notification.type === 'mention') {
                            bodyText = notification.sender_name + ' mentioned you in General Group.';
                        } else {
                            bodyText = notification.sender_name + ': ' + notification.message;
                        }
                        
                        // Toast Notification
                        if (window.Toast) {
                            window.Toast.info(bodyText, { title: title });
                        } else if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                toast: true,
                                position: 'top-end',
                                icon: 'info',
                                title: title,
                                text: bodyText,
                                showConfirmButton: false,
                                timer: 5000,
                                timerProgressBar: true
                            });
                        }

                        // Browser Push Notification
                        if ("Notification" in window && Notification.permission === "granted") {
                            new Notification(title, {
                                body: bodyText,
                            });
                        }
                    });
            }
            tryJoinNotifications();
        })();
    }
</script>
@endauth
    @vite(['resources/css/app.css', 'resources/js/app.js'])


    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

   
    {{--
        Echo Queuing Proxy
        ──────────────────
        Livewire 3 registers echo:/echo-presence: listeners during component
        initialisation, which happens synchronously while the page loads —
        BEFORE the Vite bundle (type="module", deferred) has run and set
        the real window.Echo instance.

        Without this proxy every echo: subscription Livewire tries to register
        is silently dropped because window.Echo is undefined at that moment.
        Alpine's joinChannel() suffers the same fate on the initial render.

        The proxy:
          1. Looks like a real Echo instance so Livewire & Alpine don't skip.
          2. Records every .join()/.private()/.channel() call made before
             the real Echo is ready.
          3. When echo.js (loaded via Vite) calls window.__echoReady(realEcho),
             the proxy replays every queued subscription against the live instance.
    --}}
    {{-- <script>
    (function () {
        var _queue   = [];   // [{type, channel, listeners[], whisperListeners[]}]
        var _real    = null; // set once echo.js calls window.__echoReady()

        // Build a fake channel object that records .listen() / .listenForWhisper() calls
        function makeQueuedChannel(type, channelName) {
            var entry = { type: type, channel: channelName, listeners: [], whisperListeners: [], hereCallbacks: [], joiningCallbacks: [], leavingCallbacks: [] };
            _queue.push(entry);
            var ch = {
                listen:            function (ev, cb)  { entry.listeners.push([ev, cb]);        return ch; },
                listenForWhisper:  function (ev, cb)  { entry.whisperListeners.push([ev, cb]); return ch; },
                here:              function (cb)       { entry.hereCallbacks.push(cb);          return ch; },
                joining:           function (cb)       { entry.joiningCallbacks.push(cb);       return ch; },
                leaving:           function (cb)       { entry.leavingCallbacks.push(cb);       return ch; },
                stopListening:     function ()         { return ch; },
                whisper:           function ()         { return ch; },
                subscribed:        function ()         { return ch; },
                error:             function ()         { return ch; },
            };
            return ch;
        }

        // Proxy that Livewire and Alpine see before real Echo is ready
        window.Echo = {
            join:             function (c) { return makeQueuedChannel('join',    c); },
            private:          function (c) { return makeQueuedChannel('private', c); },
            channel:          function (c) { return makeQueuedChannel('channel', c); },
            leave:            function ()  {},
            leaveChannel:     function ()  {},
            leaveAllChannels: function ()  {},
            socketId:         function ()  { return null; },
            connector: { pusher: { connection: { state: 'connecting', bind: function () {} } } },
        };

        // Called by echo.js once the real Echo instance is constructed
        window.__echoReady = function (realEcho) {
            _real = realEcho;

            // Replay every queued subscription against the real Echo instance
            _queue.forEach(function (entry) {
                var realChannel;
                if      (entry.type === 'join')    realChannel = realEcho.join(entry.channel);
                else if (entry.type === 'private')  realChannel = realEcho.private(entry.channel);
                else                                realChannel = realEcho.channel(entry.channel);

                entry.hereCallbacks.forEach(function (cb)        { realChannel.here(cb); });
                entry.joiningCallbacks.forEach(function (cb)     { realChannel.joining(cb); });
                entry.leavingCallbacks.forEach(function (cb)     { realChannel.leaving(cb); });
                entry.listeners.forEach(function (pair)          { realChannel.listen(pair[0], pair[1]); });
                entry.whisperListeners.forEach(function (pair)   { realChannel.listenForWhisper(pair[0], pair[1]); });
            });

            _queue = []; // free memory

            // Replace the proxy with the real instance so future calls go direct
            window.Echo = realEcho;
        };
    })();
    </script> --}}


    <style>

        /* ═══════════════════════════════════════════════════════════════════
           ACTIVE SIDEBAR TAB INDICATORS (WhatsApp Emerald Style)
           Prominent left indicator bar + vibrant emerald glow on active tab
           ═══════════════════════════════════════════════════════════════════ */
        .sidebar-active-indicator {
            position: absolute;
            left: -12px;
            top: 50%;
            transform: translateY(-50%);
            width: 4px;
            height: 24px;
            background: #25d366;
            border-radius: 0 4px 4px 0;
            box-shadow: 0 0 10px rgba(37, 211, 102, 0.85), 0 0 4px rgba(37, 211, 102, 0.6);
            pointer-events: none;
            z-index: 30;
        }

        .sidebar-nav-active {
            background-color: rgba(37, 211, 102, 0.16) !important;
            color: #25d366 !important;
            box-shadow: 0 0 0 1px rgba(37, 211, 102, 0.35), 0 4px 14px -2px rgba(0, 0, 0, 0.45) !important;
        }

        .sidebar-nav-active svg {
            color: #25d366 !important;
            filter: drop-shadow(0 0 6px rgba(37, 211, 102, 0.45));
        }

        .sidebar-nav-active:hover {
            background-color: rgba(37, 211, 102, 0.22) !important;
            color: #25d366 !important;
        }

        /* ═══════════════════════════════════════════════════════════════════
           PREMIUM SIDEBAR TOOLTIPS (WhatsApp Style)
           Positioned completely to the right of the dark sidebar,
           with a sharp arrow pointing left back to the icon.
           ═══════════════════════════════════════════════════════════════════ */
        .sidebar-nav-container,
        body > .w-16 {
            overflow: visible !important;
            z-index: 70 !important;
        }

        /* ── Keyboard & Focus Management: Suppress Browser Outlines ── */
        .sidebar-nav-container a,
        .sidebar-nav-container button,
        .sidebar-nav-container a:focus,
        .sidebar-nav-container button:focus,
        .sidebar-nav-container a:focus-visible,
        .sidebar-nav-container button:focus-visible {
            outline: none !important;
            -webkit-tap-highlight-color: transparent !important;
        }

        /* Clean WhatsApp-emerald keyboard focus indicator (only on Tab) */
        .sidebar-nav-container a:focus-visible,
        .sidebar-nav-container button:focus-visible {
            outline: none !important;
            box-shadow: 0 0 0 2px #111827, 0 0 0 4px #00a884 !important;
            background-color: rgba(255, 255, 255, 0.18) !important;
            color: #ffffff !important;
        }

        /* Logout button keyboard focus (Rose/Red accent) */
        .sidebar-nav-container form button:focus-visible {
            box-shadow: 0 0 0 2px #111827, 0 0 0 4px #f43f5e !important;
            background-color: rgba(244, 63, 94, 0.15) !important;
            color: #fda4af !important;
        }

        /* Prevent mouse click from leaving any ring */
        .sidebar-nav-container a:focus:not(:focus-visible),
        .sidebar-nav-container button:focus:not(:focus-visible) {
            outline: none !important;
            box-shadow: none !important;
        }

        .sidebar-tooltip {
            position: absolute;
            left: calc(100% + 20px);
            top: 50%;
            transform: translateY(-50%) translateX(-6px);
            z-index: 99999 !important;
            pointer-events: none;
            opacity: 0;
            visibility: hidden;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            background: #111b21 !important;
            color: #e9edef !important;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.25;
            letter-spacing: 0.015em;
            border-radius: 8px;
            border: 1px solid rgba(255, 255, 255, 0.12);
            box-shadow: 0 10px 25px -3px rgba(0, 0, 0, 0.55), 0 4px 6px -2px rgba(0, 0, 0, 0.35);
            outline: none !important;
            user-select: none;
            transition: opacity 140ms cubic-bezier(0.16, 1, 0.3, 1),
                        transform 140ms cubic-bezier(0.16, 1, 0.3, 1),
                        visibility 140ms ease;
        }

        /* Arrow pointer on the left edge pointing to the sidebar icon */
        .sidebar-tooltip::before {
            content: '';
            position: absolute;
            left: -5px;
            top: 50%;
            transform: translateY(-50%) rotate(45deg);
            width: 8px;
            height: 8px;
            background: #111b21;
            border-left: 1px solid rgba(255, 255, 255, 0.12);
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
            border-top: none;
            border-right: none;
            box-sizing: border-box;
            z-index: 1;
            outline: none !important;
        }

        /* Ensure no child elements inside tooltip ever get browser outlines */
        .sidebar-tooltip,
        .sidebar-tooltip *,
        .sidebar-tooltip::before {
            outline: none !important;
            -webkit-focus-ring-color: transparent !important;
        }

        /* Show on hover of parent item OR keyboard tab focus */
        .group:hover > .sidebar-tooltip,
        .group:hover .sidebar-tooltip,
        .group:focus-visible > .sidebar-tooltip,
        .group:focus-visible .sidebar-tooltip,
        a:focus-visible > .sidebar-tooltip,
        button:focus-visible > .sidebar-tooltip {
            opacity: 1 !important;
            visibility: visible !important;
            transform: translateY(-50%) translateX(0) !important;
        }

        /* Badge inside tooltip (e.g. active count, unread count) */
        .sidebar-tooltip-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 1px 6px;
            font-size: 10px;
            font-weight: 700;
            line-height: 1.2;
            border-radius: 6px;
            background: rgba(37, 211, 102, 0.18);
            color: #25d366;
            border: 1px solid rgba(37, 211, 102, 0.35);
        }

        .sidebar-tooltip-badge-red {
            background: rgba(239, 68, 68, 0.2);
            color: #f87171;
            border-color: rgba(239, 68, 68, 0.35);
        }

        .sidebar-tooltip-badge-amber {
            background: rgba(245, 158, 11, 0.2);
            color: #fbbf24;
            border-color: rgba(245, 158, 11, 0.35);
        }

        /* Logout variant */
        .sidebar-tooltip-danger {
            color: #fda4af;
            border-color: rgba(244, 63, 94, 0.25);
        }
        .sidebar-tooltip-danger::before {
            border-color: rgba(244, 63, 94, 0.25);
        }

        @media (max-width: 768px), (pointer: coarse) {
            .sidebar-tooltip {
                display: none !important;
            }
        }

        /* Sleek modern slim scrollbars across desktop & mobile */
        ::-webkit-scrollbar {
            width: 5px;
            height: 5px;
        }
        ::-webkit-scrollbar-track {
            background: transparent;
        }
        ::-webkit-scrollbar-thumb {
            background: rgba(0, 0, 0, 0.2);
            border-radius: 9999px;
            transition: background 0.2s ease;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: rgba(0, 0, 0, 0.35);
        }
        * {
            scrollbar-width: thin;
            scrollbar-color: rgba(0, 0, 0, 0.2) transparent;
        }
    </style>

    {{-- Flatpickr --}}
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

    {{-- Global WBC Timezones list for comboboxes (loaded once in layout, outside Livewire DOM diffing) --}}
    <script>
        window._WBC_TZ_LIST = @json(\App\Helpers\TimezoneHelper::getTimezoneSearchList());
    </script>
</head>
<body class="font-sans antialiased text-gray-900 bg-gray-100 overflow-hidden h-screen flex" x-data>



    @php
        $isDashboardActive      = request()->routeIs('dashboard*') || request()->is('dashboard*');
        $isChatActive           = request()->routeIs('chat*') || request()->is('chat*');
        $isTeamDiscussionActive = request()->routeIs('team.discussion*') || request()->is('team-discussion*');
        $isTicketsActive        = request()->routeIs('tickets*') || request()->routeIs('tasks*') || request()->is('tickets*') || request()->is('tasks*');
        $isMediaActive          = request()->routeIs('media*') || request()->is('media*');
        $isStatusActive         = request()->routeIs('status*') || request()->is('status*');
        $isTemplatesActive      = request()->routeIs('templates*') || request()->is('templates*');
        $isReportsActive        = request()->routeIs('reports*') || request()->is('reports*');
        $isSettingsActive       = request()->routeIs('settings*') || request()->routeIs('groups*') || request()->is('settings*') || request()->is('groups*');
        $isTeamActive           = request()->routeIs('team-management*') || request()->is('team-management*');
        $isProfileActive        = request()->routeIs('profile*') || request()->routeIs('profile-management*') || request()->is('profile*') || request()->is('profile-management*');
        $isTrialExpired         = \App\Services\TrialService::isExpired();
    @endphp

   
    <div class="w-16 bg-gray-900 text-white flex flex-col items-center py-4 flex-shrink-0 relative z-[70] select-none overflow-visible sidebar-nav-container">

    <div class="flex flex-col items-center space-y-2 overflow-visible">
        {{-- Dashboard --}}
        <a href="{{ route('dashboard') }}" aria-label="Dashboard" data-nav="dashboard"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 focus:outline-none
               {{ $isDashboardActive ? 'sidebar-nav-active' : 'text-gray-400 hover:bg-white/10 hover:text-white' }}">
            @if($isDashboardActive)
                <span class="sidebar-active-indicator"></span>
            @endif
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                    d="M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zm0 8a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6zm12 0a1 1 0 011-1h2a1 1 0 011 1v6a1 1 0 01-1 1h-2a1 1 0 01-1-1v-6z"/>
            </svg>
            <div class="sidebar-tooltip">
                <span>Dashboard</span>
                @if($isDashboardActive)
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                @endif
            </div>
        </a>

        {{-- Chats --}}
        @if($isTrialExpired)
        <button type="button"
           @click="$dispatch('open-upgrade-modal')"
           onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
           aria-label="Chats (Locked · Trial Expired)"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 cursor-pointer text-gray-400 hover:text-amber-300 hover:bg-amber-500/10 focus:outline-none">
            <svg class="w-6 h-6 opacity-60 group-hover:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/>
            </svg>
            <span class="absolute -top-1 -right-1 w-4 h-4 bg-amber-500 text-gray-950 rounded-full flex items-center justify-center shadow-xs border border-gray-900 pointer-events-none z-10" title="Locked · 14-Day Trial Expired">
                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            </span>
            <div class="sidebar-tooltip">
                <span>Chats</span>
                <span class="sidebar-tooltip-badge sidebar-tooltip-badge-amber">Locked</span>
            </div>
        </button>
        @else
        @livewire('sidebar-connected-accounts')
        @endif

        {{-- Team Discussion --}}
        @if($isTrialExpired)
        <button type="button"
           @click="$dispatch('open-upgrade-modal')"
           onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
           aria-label="Team Discussion (Locked · Trial Expired)"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 cursor-pointer text-gray-400 hover:text-amber-300 hover:bg-amber-500/10 focus:outline-none">
            <svg class="w-6 h-6 opacity-60 group-hover:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            <span class="absolute -top-1 -right-1 w-4 h-4 bg-amber-500 text-gray-950 rounded-full flex items-center justify-center shadow-xs border border-gray-900 pointer-events-none z-10" title="Locked · 14-Day Trial Expired">
                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            </span>
            <div class="sidebar-tooltip">
                <span>Team Discussion</span>
                <span class="sidebar-tooltip-badge sidebar-tooltip-badge-amber">Locked</span>
            </div>
        </button>
        @else
        <a href="{{ route('team.discussion') }}" aria-label="Team Internal Discussion" data-nav="team.discussion"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 focus:outline-none
               {{ $isTeamDiscussionActive ? 'sidebar-nav-active' : 'text-gray-400 hover:bg-white/10 hover:text-white' }}">
            @if($isTeamDiscussionActive)
                <span class="sidebar-active-indicator"></span>
            @endif
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            @php
                $teamNavUnread = auth()->check() ? \App\Models\TeamMessage::where('recipient_id', auth()->id())
                    ->whereNull('read_at')
                    ->count() : 0;
            @endphp
            @if($teamNavUnread > 0 && !$isTeamDiscussionActive)
                <span class="absolute -top-1 -right-1 flex items-center justify-center min-w-[18px] h-[18px] px-1 bg-[#25D366] text-white text-[10px] font-bold rounded-full border border-gray-900 shadow-sm leading-none pointer-events-none">
                    {{ $teamNavUnread > 99 ? '99+' : $teamNavUnread }}
                </span>
            @endif
            <div class="sidebar-tooltip">
                <span>Team Discussion</span>
                @if($isTeamDiscussionActive)
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                @endif
            </div>
        </a>
        @endif

        {{-- Tickets & Tasks Management --}}
        @if($isTrialExpired)
        <button type="button"
           @click="$dispatch('open-upgrade-modal')"
           onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
           aria-label="Tickets & Tasks Workspace (Locked · Trial Expired)"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 cursor-pointer text-gray-400 hover:text-amber-300 hover:bg-amber-500/10 focus:outline-none">
            <svg class="w-6 h-6 opacity-60 group-hover:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/>
            </svg>
            <span class="absolute -top-1 -right-1 w-4 h-4 bg-amber-500 text-gray-950 rounded-full flex items-center justify-center shadow-xs border border-gray-900 pointer-events-none z-10" title="Locked · 14-Day Trial Expired">
                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            </span>
            <div class="sidebar-tooltip">
                <span>Tickets & Tasks</span>
                <span class="sidebar-tooltip-badge sidebar-tooltip-badge-amber">Locked</span>
            </div>
        </button>
        @else
        <a href="{{ route('tickets') }}" aria-label="Tickets & Tasks Workspace" data-nav="tickets"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 focus:outline-none
               {{ $isTicketsActive ? 'sidebar-nav-active' : 'text-gray-400 hover:bg-white/10 hover:text-white' }}">
            @if($isTicketsActive)
                <span class="sidebar-active-indicator"></span>
            @endif
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/>
            </svg>
            @php
                $myAssignedOpenCount = \Illuminate\Support\Facades\Cache::remember('my_assigned_open_tickets_' . auth()->id(), 20, function() {
                    return \App\Models\Ticket::where('assigned_to', auth()->id())
                        ->whereNotIn('status', ['resolved', 'closed'])
                        ->count();
                });
                $myPendingTasksCount = \Illuminate\Support\Facades\Cache::remember('my_tasks_count_' . auth()->id(), 20, function() {
                    return \App\Models\Task::where('assigned_to', auth()->id())
                        ->whereNotIn('status', ['completed', 'cancelled'])
                        ->count();
                });
                $totalActiveItems = $myAssignedOpenCount + $myPendingTasksCount;
                $openTicketsCount = \Illuminate\Support\Facades\Cache::remember('open_tickets_count', 30, fn() => \App\Models\Ticket::where('status', 'open')->count());
            @endphp
            @if($totalActiveItems > 0)
            <span class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 bg-[#25D366] text-white text-[10px] font-bold rounded-full border border-gray-900 shadow-sm leading-none flex items-center justify-center pointer-events-none">
                {{ $totalActiveItems > 99 ? '99+' : $totalActiveItems }}
            </span>
            @elseif($openTicketsCount > 0)
            <span class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 bg-[#25D366] text-white text-[10px] font-bold rounded-full border border-gray-900 shadow-sm leading-none flex items-center justify-center pointer-events-none">
                {{ $openTicketsCount > 99 ? '99+' : $openTicketsCount }}
            </span>
            @endif

            <div class="sidebar-tooltip">
                <span>Tickets & Tasks</span>
                @if($isTicketsActive)
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                @endif
                @if($totalActiveItems > 0)
                    <span class="sidebar-tooltip-badge">{{ $totalActiveItems }} active</span>
                @endif
            </div>
        </a>
        @endif

        {{-- Media --}}
        @if($isTrialExpired)
        <button type="button"
           @click="$dispatch('open-upgrade-modal')"
           onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
           aria-label="Media Gallery (Locked · Trial Expired)"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 cursor-pointer text-gray-400 hover:text-amber-300 hover:bg-amber-500/10 focus:outline-none">
            <svg class="w-6 h-6 opacity-60 group-hover:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
            <span class="absolute -top-1 -right-1 w-4 h-4 bg-amber-500 text-gray-950 rounded-full flex items-center justify-center shadow-xs border border-gray-900 pointer-events-none z-10" title="Locked · 14-Day Trial Expired">
                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            </span>
            <div class="sidebar-tooltip">
                <span>Media Gallery</span>
                <span class="sidebar-tooltip-badge sidebar-tooltip-badge-amber">Locked</span>
            </div>
        </button>
        @else
        <a href="{{ route('media.index') }}" aria-label="Media" data-nav="media"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 focus:outline-none
               {{ $isMediaActive ? 'sidebar-nav-active' : 'text-gray-400 hover:bg-white/10 hover:text-white' }}">
            @if($isMediaActive)
                <span class="sidebar-active-indicator"></span>
            @endif
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
            <div class="sidebar-tooltip">
                <span>Media Gallery</span>
                @if($isMediaActive)
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                @endif
            </div>
        </a>
        @endif

        @role('Super Admin')
        
        {{-- Status --}}
        @if($isTrialExpired)
        <button type="button"
           @click="$dispatch('open-upgrade-modal')"
           onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
           aria-label="Status Broadcast (Locked · Trial Expired)"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 cursor-pointer text-gray-400 hover:text-amber-300 hover:bg-amber-500/10 focus:outline-none">
            <svg class="w-6 h-6 opacity-60 group-hover:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                <circle cx="12" cy="12" r="9" />
            </svg>
            <span class="absolute -top-1 -right-1 w-4 h-4 bg-amber-500 text-gray-950 rounded-full flex items-center justify-center shadow-xs border border-gray-900 pointer-events-none z-10" title="Locked · 14-Day Trial Expired">
                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            </span>
            <div class="sidebar-tooltip">
                <span>Status Broadcast</span>
                <span class="sidebar-tooltip-badge sidebar-tooltip-badge-amber">Locked</span>
            </div>
        </button>
        @else
        <a href="{{ route('status') }}" aria-label="Status" data-nav="status"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 focus:outline-none
               {{ $isStatusActive ? 'sidebar-nav-active' : 'text-gray-400 hover:bg-white/10 hover:text-white' }}">
            @if($isStatusActive)
                <span class="sidebar-active-indicator"></span>
            @endif
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                <circle cx="12" cy="12" r="9" />
            </svg>
            <div class="sidebar-tooltip">
                <span>Status Broadcast</span>
                @if($isStatusActive)
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                @endif
            </div>
        </a>
        @endif

        {{-- Templates --}}
        @if($isTrialExpired)
        <button type="button"
           @click="$dispatch('open-upgrade-modal')"
           onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
           aria-label="Message Templates (Locked · Trial Expired)"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 cursor-pointer text-gray-400 hover:text-amber-300 hover:bg-amber-500/10 focus:outline-none">
            <svg class="w-6 h-6 opacity-60 group-hover:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
            <span class="absolute -top-1 -right-1 w-4 h-4 bg-amber-500 text-gray-950 rounded-full flex items-center justify-center shadow-xs border border-gray-900 pointer-events-none z-10" title="Locked · 14-Day Trial Expired">
                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            </span>
            <div class="sidebar-tooltip">
                <span>Templates</span>
                <span class="sidebar-tooltip-badge sidebar-tooltip-badge-amber">Locked</span>
            </div>
        </button>
        @else
        <a href="{{ route('templates') }}" aria-label="Templates" data-nav="templates"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 focus:outline-none
               {{ $isTemplatesActive ? 'sidebar-nav-active' : 'text-gray-400 hover:bg-white/10 hover:text-white' }}">
            @if($isTemplatesActive)
                <span class="sidebar-active-indicator"></span>
            @endif
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
            <div class="sidebar-tooltip">
                <span>Templates</span>
                @if($isTemplatesActive)
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                @endif
            </div>
        </a>
        @endif

        {{-- Reports --}}
        @if($isTrialExpired)
        <button type="button"
           @click="$dispatch('open-upgrade-modal')"
           onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
           aria-label="Reports & Analytics (Locked · Trial Expired)"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 cursor-pointer text-gray-400 hover:text-amber-300 hover:bg-amber-500/10 focus:outline-none">
            <svg class="w-6 h-6 opacity-60 group-hover:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
            </svg>
            <span class="absolute -top-1 -right-1 w-4 h-4 bg-amber-500 text-gray-950 rounded-full flex items-center justify-center shadow-xs border border-gray-900 pointer-events-none z-10" title="Locked · 14-Day Trial Expired">
                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            </span>
            <div class="sidebar-tooltip">
                <span>Reports & Analytics</span>
                <span class="sidebar-tooltip-badge sidebar-tooltip-badge-amber">Locked</span>
            </div>
        </button>
        @else
        <a href="{{ route('reports') }}" aria-label="Reports" data-nav="reports"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 focus:outline-none
               {{ $isReportsActive ? 'sidebar-nav-active' : 'text-gray-400 hover:bg-white/10 hover:text-white' }}">
            @if($isReportsActive)
                <span class="sidebar-active-indicator"></span>
            @endif
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
            </svg>
            <div class="sidebar-tooltip">
                <span>Reports & Analytics</span>
                @if($isReportsActive)
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                @endif
            </div>
        </a>
        @endif

        {{-- Settings --}}
        <a href="{{ route('settings') }}" aria-label="Settings" data-nav="settings"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 focus:outline-none
               {{ $isSettingsActive ? 'sidebar-nav-active' : 'text-gray-400 hover:bg-white/10 hover:text-white' }}">
            @if($isSettingsActive)
                <span class="sidebar-active-indicator"></span>
            @endif
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
            </svg>
            <div class="sidebar-tooltip">
                <span>Settings</span>
                @if($isSettingsActive)
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                @endif
            </div>
        </a>

        {{-- Team Management --}}
        @if($isTrialExpired)
        <button type="button"
           @click="$dispatch('open-upgrade-modal')"
           onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
           aria-label="Team Management (Locked · Trial Expired)"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 cursor-pointer text-gray-400 hover:text-amber-300 hover:bg-amber-500/10 focus:outline-none">
            <svg class="w-6 h-6 opacity-60 group-hover:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
            </svg>
            <span class="absolute -top-1 -right-1 w-4 h-4 bg-amber-500 text-gray-950 rounded-full flex items-center justify-center shadow-xs border border-gray-900 pointer-events-none z-10" title="Locked · 14-Day Trial Expired">
                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            </span>
            <div class="sidebar-tooltip">
                <span>Team Management</span>
                <span class="sidebar-tooltip-badge sidebar-tooltip-badge-amber">Locked</span>
            </div>
        </button>
        @else
        <a href="{{ route('team-management') }}" aria-label="Team Management" data-nav="team-management"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 focus:outline-none
               {{ $isTeamActive ? 'sidebar-nav-active' : 'text-gray-400 hover:bg-white/10 hover:text-white' }}">
            @if($isTeamActive)
                <span class="sidebar-active-indicator"></span>
            @endif
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
            </svg>
            <div class="sidebar-tooltip">
                <span>Team Management</span>
                @if($isTeamActive)
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                @endif
            </div>
        </a>
        @endif
        
        {{-- Profile Management --}}
        @if($isTrialExpired)
        <button type="button"
           @click="$dispatch('open-upgrade-modal')"
           onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
           aria-label="Profile Management (Locked · Trial Expired)"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 cursor-pointer text-gray-400 hover:text-amber-300 hover:bg-amber-500/10 focus:outline-none">
            <svg class="w-6 h-6 opacity-60 group-hover:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <span class="absolute -top-1 -right-1 w-4 h-4 bg-amber-500 text-gray-950 rounded-full flex items-center justify-center shadow-xs border border-gray-900 pointer-events-none z-10" title="Locked · 14-Day Trial Expired">
                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            </span>
            <div class="sidebar-tooltip">
                <span>Profile Management</span>
                <span class="sidebar-tooltip-badge sidebar-tooltip-badge-amber">Locked</span>
            </div>
        </button>
        @else
        <a href="{{ route('profile-management') }}" aria-label="Profile Management" data-nav="profile-management"
           class="relative group w-10 h-10 flex items-center justify-center rounded-xl transition-all duration-200 focus:outline-none
               {{ $isProfileActive ? 'sidebar-nav-active' : 'text-gray-400 hover:bg-white/10 hover:text-white' }}">
            @if($isProfileActive)
                <span class="sidebar-active-indicator"></span>
            @endif
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <div class="sidebar-tooltip">
                <span>Profile Management</span>
                @if($isProfileActive)
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                @endif
            </div>
        </a>
        @endif

        @endrole
    
    </div>{{-- end top nav group --}}

        <div class="mt-auto flex flex-col items-center space-y-3 pb-2 overflow-visible">
            
            {{-- Upgrade Plan Button (Commented out) --}}
            {{--
            <button type="button"
                @click="$dispatch('open-upgrade-modal')"
                title="{{ $isTrialExpired ? 'Trial Expired — Click to Upgrade Plan' : 'Upgrade Plan' }}"
                class="relative w-10 h-10 flex flex-col items-center justify-center rounded-xl transition-all duration-200 cursor-pointer shadow-md select-none group {{ $isTrialExpired ? 'bg-gradient-to-tr from-amber-500 via-rose-500 to-amber-600 text-white ring-2 ring-amber-400 ring-offset-2 ring-offset-gray-900 animate-pulse hover:scale-105' : 'bg-gradient-to-tr from-emerald-600 to-teal-600 text-white hover:scale-105' }}">
                <svg class="w-4 h-4 group-hover:rotate-12 transition-transform" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                </svg>
                <span class="text-[7.5px] font-black uppercase tracking-tighter leading-none mt-0.5">PRO</span>
            </button>
            --}}

            @livewire('notification-bell', [], key('nb-' . auth()->id()))

            {{-- Logout --}}
            <form method="POST" action="{{ route('logout') }}" class="relative group">
                @csrf
                <button type="submit" aria-label="Logout"
                        class="w-10 h-10 flex items-center justify-center rounded-xl transition-colors text-gray-400 hover:bg-rose-500/10 hover:text-rose-400 cursor-pointer focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                    </svg>
                </button>
                <div class="sidebar-tooltip sidebar-tooltip-danger">
                    <svg class="w-3.5 h-3.5 text-rose-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                    </svg>
                    <span>Logout</span>
                </div>
            </form>
        </div>
    </div>

    {{-- Main Content Area with Optional Top Trial Banner --}}
    <div class="flex-1 flex flex-col overflow-hidden min-h-0">
        @if($isTrialExpired)
            <div class="w-full bg-gradient-to-r from-amber-600 via-rose-600 to-amber-700 text-white px-4 py-2.5 flex flex-wrap items-center justify-between text-xs font-semibold shadow-md shrink-0 z-20">
                <div class="flex items-center gap-2">
                    <span class="px-2 py-0.5 rounded-full bg-black/25 text-[10px] font-black uppercase tracking-wider text-amber-200 border border-white/20 shrink-0">14-Day Trial Expired</span>
                    <span class="text-white/95">WhatsApp has been automatically disconnected and other CRM pages are locked. Upgrade now to restore full access.</span>
                </div>
                <div class="flex items-center gap-2 mt-1 sm:mt-0">
                    <button type="button"
                            @click="$dispatch('open-upgrade-modal')"
                            onclick="window.dispatchEvent(new CustomEvent('open-upgrade-modal'))"
                            class="px-3.5 py-1.5 rounded-lg bg-white text-gray-900 font-bold hover:bg-amber-50 hover:shadow-md transition-all shadow-xs cursor-pointer flex items-center gap-1.5 active:scale-95">
                        <svg class="w-3.5 h-3.5 text-amber-500" fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                        <span>Upgrade Plan</span>
                    </button>
                </div>
            </div>
        @endif

        <main class="flex-1 flex overflow-hidden min-h-0" id="inbox-main">
            {{ $slot ?? '' }}
            @yield('content')
        </main>
    </div>

    <x-toast-container />

    {{-- Export Chat Modal --}}
    @livewire('export-chat')

    {{-- Upgrade Plan Modal --}}
    @livewire('upgrade-modal')

    {{-- ── Mobile inbox: sidebar ↔ chat toggle ── --}}
    <script>
    (function () {
        function setupMobileInbox() {
            var root = document.querySelector('.modal-blur-target');
            if (!root) return;
            // Add helper class so CSS can target it
            var mRoot = root.closest('[x-data]');
            if (mRoot) {
                mRoot.classList.add('mobile-inbox-root');
                // If the page loaded directly into a conversation (e.g. via URL),
                // jump straight to the chat view on mobile/tablet instead of
                // showing the list first.
                if (mRoot.dataset.hasActiveConversation === 'true' && window.innerWidth <= 1023) {
                    mRoot.classList.add('mobile-chat-open');
                }
            }

            // Listen for conversation selection → add .mobile-chat-open
            // NOTE: Inbox::selectConversation() dispatches 'finish-conversation-load',
            // not 'conversationSelected' — that event name never existed, which is
            // why the sidebar never used to switch to the chat view on mobile/tablet.
            window.addEventListener('finish-conversation-load', function() {
                var mRoot = document.querySelector('.mobile-inbox-root');
                if (mRoot && window.innerWidth <= 1023) {
                    mRoot.classList.add('mobile-chat-open');
                }
            });
            window.addEventListener('scroll-to-bottom', function() {
                var mRoot = document.querySelector('.mobile-inbox-root');
                if (mRoot && window.innerWidth <= 1023) {
                    var chatPanel = document.querySelector('[wire\\:key="chat-panel"]');
                    if (chatPanel) {
                        mRoot.classList.add('mobile-chat-open');
                    }
                }
            });

            // Back button: remove .mobile-chat-open
            document.addEventListener('click', function(e) {
                var backBtn = e.target.closest('.mobile-back-btn');
                if (!backBtn) return;
                var mRoot = document.querySelector('.mobile-inbox-root');
                if (mRoot) mRoot.classList.remove('mobile-chat-open');
            });

            // On resize: remove mobile class if desktop
            window.addEventListener('resize', function() {
                if (window.innerWidth > 1023) {
                    var mRoot = document.querySelector('.mobile-inbox-root');
                    if (mRoot) mRoot.classList.remove('mobile-chat-open');
                }
            });
        }

        // Run after Livewire hydrates
        document.addEventListener('DOMContentLoaded', setupMobileInbox);
        document.addEventListener('livewire:navigated', setupMobileInbox);
    })();
    </script>

    {{-- Global External Link Handler (Stop event propagation so bubble isn't selected, let browser natively open 1 tab) --}}
    <script>
    (function() {
        window.handleWaLinkClick = function(event) {
            if (event) {
                event.stopPropagation();
            }
            return true;
        };

        if (!window.__waLinkHandlerAttached) {
            window.__waLinkHandlerAttached = true;
            document.addEventListener('click', function(e) {
                var link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
                if (!link) return;
                if (link.closest('#chat-messages') || link.closest('.msg-bubble') || link.classList.contains('wa-external-link')) {
                    e.stopPropagation();
                }
            }, false);
        }
    })();
    </script>

    {{-- Global Email Action Popover (Gmail / Mailbox / Copy) --}}
    <script>
    (function() {
        window.handleWaEmailClick = function(event, email) {
            if (!email) return true;
            if (event) {
                event.preventDefault();
                event.stopPropagation();
            }

            var existing = document.getElementById('wa-email-action-popover');
            if (existing) existing.remove();

            var triggerEl = (event && event.currentTarget) ? event.currentTarget : null;
            var rect = triggerEl ? triggerEl.getBoundingClientRect() : null;

            var popover = document.createElement('div');
            popover.id = 'wa-email-action-popover';
            popover.setAttribute('role', 'dialog');
            popover.setAttribute('aria-label', 'Email options for ' + email);
            popover.style.cssText = [
                'position: fixed',
                'z-index: 999999',
                'width: 320px',
                'background: #ffffff',
                'border: 1px solid #e2e8f0',
                'border-radius: 14px',
                'box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.15), 0 8px 10px -6px rgba(0, 0, 0, 0.1)',
                'font-family: inherit',
                'overflow: hidden',
                'opacity: 0',
                'transform: translateY(6px) scale(0.98)',
                'transition: opacity 0.12s ease-out, transform 0.12s ease-out'
            ].join(';');

            popover.innerHTML = `
                <div style="padding: 12px 14px; background: #f8fafc; border-bottom: 1px solid #f1f5f9; display: flex; align-items: center; justify-content: space-between;">
                    <div style="display: flex; align-items: center; gap: 8px; min-width: 0;">
                        <div style="width: 26px; height: 26px; border-radius: 7px; background: #00A884; color: #ffffff; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <svg style="width: 14px; height: 14px;" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <div style="min-width: 0;">
                            <div style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; line-height: 1;">Email Address</div>
                            <div style="font-size: 12px; font-weight: 600; color: #0f172a; margin-top: 3px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="${email}">${email}</div>
                        </div>
                    </div>
                    <button type="button" id="wa-email-close-btn" style="padding: 4px; border-radius: 6px; border: none; background: transparent; color: #94a3b8; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: background 0.15s;" onmouseover="this.style.background='#e2e8f0';this.style.color='#475569'" onmouseout="this.style.background='transparent';this.style.color='#94a3b8'">
                        <svg style="width: 14px; height: 14px;" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
                <div style="padding: 6px;">
                    <!-- Open in Gmail -->
                    <button type="button" id="wa-btn-gmail" style="width: 100%; display: flex; align-items: center; gap: 10px; padding: 9px 12px; border: none; background: transparent; border-radius: 9px; cursor: pointer; text-align: left; transition: background 0.15s;" onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='transparent'">
                        <div style="width: 32px; height: 32px; border-radius: 8px; background: #fee2e2; color: #dc2626; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <svg style="width: 17px; height: 17px;" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z"/>
                            </svg>
                        </div>
                        <div style="min-width: 0; flex: 1;">
                            <div style="font-size: 13px; font-weight: 600; color: #0f172a; line-height: 1.2;">Open in Gmail</div>
                            <div style="font-size: 11px; color: #64748b; margin-top: 1px;">Compose in web browser (mail.google.com)</div>
                        </div>
                    </button>
                    <!-- Open in Mailbox / Default Client -->
                    <button type="button" id="wa-btn-mailbox" style="width: 100%; display: flex; align-items: center; gap: 10px; padding: 9px 12px; border: none; background: transparent; border-radius: 9px; cursor: pointer; text-align: left; transition: background 0.15s;" onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='transparent'">
                        <div style="width: 32px; height: 32px; border-radius: 8px; background: #e0f2fe; color: #0284c7; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <svg style="width: 17px; height: 17px;" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <div style="min-width: 0; flex: 1;">
                            <div style="font-size: 13px; font-weight: 600; color: #0f172a; line-height: 1.2;">Open Default Mail App</div>
                            <div style="font-size: 11px; color: #64748b; margin-top: 1px;">Outlook, Apple Mail, or system mailbox</div>
                        </div>
                    </button>
                    <!-- Copy email address -->
                    <button type="button" id="wa-btn-copy" style="width: 100%; display: flex; align-items: center; gap: 10px; padding: 9px 12px; border: none; background: transparent; border-radius: 9px; cursor: pointer; text-align: left; transition: background 0.15s;" onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='transparent'">
                        <div id="wa-copy-icon-box" style="width: 32px; height: 32px; border-radius: 8px; background: #f3f4f6; color: #475569; display: flex; align-items: center; justify-content: center; flex-shrink: 0; transition: all 0.15s;">
                            <svg id="wa-copy-svg" style="width: 16px; height: 16px;" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <div style="min-width: 0; flex: 1;">
                            <div id="wa-copy-label" style="font-size: 13px; font-weight: 600; color: #0f172a; line-height: 1.2;">Copy Email Address</div>
                            <div id="wa-copy-sub" style="font-size: 11px; color: #64748b; margin-top: 1px;">Copy text to your clipboard</div>
                        </div>
                    </button>
                </div>
            `;

            document.body.appendChild(popover);

            var popW = 320;
            var popH = 210;
            var top = 100;
            var left = 100;

            if (rect) {
                top = rect.bottom + 6;
                left = rect.left;

                if (top + popH > window.innerHeight - 10 && rect.top > popH + 10) {
                    top = rect.top - popH - 6;
                }
                if (left + popW > window.innerWidth - 10) {
                    left = Math.max(10, window.innerWidth - popW - 10);
                }
                if (left < 10) left = 10;
            } else if (event) {
                top = Math.min(window.innerHeight - popH - 10, event.clientY + 6);
                left = Math.min(window.innerWidth - popW - 10, event.clientX);
            }

            popover.style.top = top + 'px';
            popover.style.left = left + 'px';

            requestAnimationFrame(function() {
                popover.style.opacity = '1';
                popover.style.transform = 'translateY(0) scale(1)';
            });

            function closePopover() {
                popover.style.opacity = '0';
                popover.style.transform = 'translateY(4px) scale(0.98)';
                setTimeout(function() {
                    if (popover && popover.parentNode) popover.parentNode.removeChild(popover);
                }, 120);
                document.removeEventListener('click', outsideClick);
                document.removeEventListener('keydown', escKey);
            }

            function outsideClick(e) {
                if (!popover.contains(e.target) && e.target !== triggerEl) {
                    closePopover();
                }
            }

            function escKey(e) {
                if (e.key === 'Escape') closePopover();
            }

            setTimeout(function() {
                document.addEventListener('click', outsideClick);
                document.addEventListener('keydown', escKey);
            }, 10);

            var closeBtn = popover.querySelector('#wa-email-close-btn');
            if (closeBtn) closeBtn.onclick = closePopover;

            var btnGmail = popover.querySelector('#wa-btn-gmail');
            if (btnGmail) {
                btnGmail.onclick = function() {
                    var gmailUrl = 'https://mail.google.com/mail/?view=cm&fs=1&to=' + encodeURIComponent(email);
                    window.open(gmailUrl, '_blank', 'noopener,noreferrer');
                    closePopover();
                };
            }

            var btnMailbox = popover.querySelector('#wa-btn-mailbox');
            if (btnMailbox) {
                btnMailbox.onclick = function() {
                    window.location.href = 'mailto:' + encodeURIComponent(email);
                    closePopover();
                };
            }

            var btnCopy = popover.querySelector('#wa-btn-copy');
            if (btnCopy) {
                btnCopy.onclick = function() {
                    var copyText = email;
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(copyText);
                    } else {
                        var ta = document.createElement('textarea');
                        ta.value = copyText;
                        ta.style.position = 'fixed';
                        ta.style.opacity = '0';
                        document.body.appendChild(ta);
                        ta.select();
                        document.execCommand('copy');
                        document.body.removeChild(ta);
                    }

                    var label = popover.querySelector('#wa-copy-label');
                    var sub = popover.querySelector('#wa-copy-sub');
                    var iconBox = popover.querySelector('#wa-copy-icon-box');

                    if (label) label.innerText = 'Copied to Clipboard!';
                    if (sub) sub.innerText = 'Email address copied';
                    if (iconBox) {
                        iconBox.style.background = '#dcfce7';
                        iconBox.style.color = '#15803d';
                        iconBox.innerHTML = '<svg style="width: 16px; height: 16px;" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>';
                    }

                    setTimeout(closePopover, 900);
                };
            }

            return false;
        };
    })();
    </script>
    {{-- Active Sidebar Tab Navigation Synchronizer --}}
    <script>
    (function() {
        function syncActiveSidebarTab() {
            var path = window.location.pathname;
            var navMap = {
                'dashboard': /(^|\/)dashboard(\/|$)/,
                'chat': /(^|\/)chat(\/|$)/,
                'team.discussion': /(^|\/)team-discussion(\/|$)/,
                'tickets': /(^|\/)(tickets|tasks)(\/|$)/,
                'media': /(^|\/)media(\/|$)/,
                'status': /(^|\/)status(\/|$)/,
                'templates': /(^|\/)templates(\/|$)/,
                'reports': /(^|\/)reports(\/|$)/,
                'settings': /(^|\/)(settings|groups)(\/|$)/,
                'team-management': /(^|\/)team-management(\/|$)/,
                'profile-management': /(^|\/)(profile|profile-management)(\/|$)/
            };

            var matchedNav = null;
            for (var key in navMap) {
                if (navMap[key].test(path)) {
                    matchedNav = key;
                    break;
                }
            }

            if (!matchedNav) return;

            var items = document.querySelectorAll('.sidebar-nav-container [data-nav]');
            items.forEach(function(el) {
                var itemNav = el.getAttribute('data-nav');
                if (itemNav === matchedNav) {
                    el.classList.add('sidebar-nav-active');
                    el.classList.remove('text-gray-400');
                    if (!el.querySelector('.sidebar-active-indicator')) {
                        var span = document.createElement('span');
                        span.className = 'sidebar-active-indicator' + (el.classList.contains('rounded-2xl') ? ' !left-[-14px]' : '');
                        el.prepend(span);
                    }
                } else {
                    el.classList.remove('sidebar-nav-active');
                    el.classList.add('text-gray-400');
                    el.querySelectorAll('.sidebar-active-indicator').forEach(function(ind) {
                        ind.remove();
                    });
                }
            });
        }

        document.addEventListener('DOMContentLoaded', syncActiveSidebarTab);
        document.addEventListener('livewire:navigated', syncActiveSidebarTab);
        window.addEventListener('popstate', syncActiveSidebarTab);
        window.addEventListener('pageshow', syncActiveSidebarTab);

        // Keep sidebar mutually exclusive across Livewire morph/commit updates
        document.addEventListener('livewire:initialized', function() {
            if (window.Livewire && typeof window.Livewire.hook === 'function') {
                window.Livewire.hook('morph.updated', function({ el }) {
                    if (el && (el.matches && (el.matches('.sidebar-nav-container, .sidebar-nav-container *') || (el.closest && el.closest('.sidebar-nav-container'))))) {
                        syncActiveSidebarTab();
                    }
                });
                window.Livewire.hook('commit', function({ component, succeed }) {
                    if (succeed) {
                        succeed(() => {
                            if (component && component.name === 'sidebar-connected-accounts') {
                                syncActiveSidebarTab();
                            }
                        });
                    }
                });
            }
        });

        if (document.readyState === 'interactive' || document.readyState === 'complete') {
            syncActiveSidebarTab();
        }
    })();
    </script>
@include('partials.global-notifications')
</body>
</html>