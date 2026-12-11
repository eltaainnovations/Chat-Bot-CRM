<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @include('partials.broadcast-init')

        <title>{{ config('app.name', 'Laravel') }}</title>

        {{-- Favicon --}}
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}?v=2">
        <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}?v=2">
        <link rel="icon" type="image/png" href="{{ asset('images/fav.png') }}?v=2">
        <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}?v=2">
        <link rel="shortcut icon" href="{{ asset('favicon.ico') }}?v=2">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div class="min-h-screen bg-gray-100">
            <livewire:layout.navigation />

            @if (isset($header))
                <header class="bg-white shadow">
                    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endif

            <main>
                {{ $slot }}
            </main>
        </div>
        <x-toast-container />
        @livewire('export-chat')
@include('partials.global-notifications')
        {{-- ══════════════════════════════════════════════════════════
             GLOBAL WHATSAPP NOTIFICATIONS — runs on every authenticated
             page (Dashboard, Settings, Reports, Inbox, everywhere).
             Subscribes to the private per-user channel that fires for
             ALL new messages, regardless of which conversation is open.
        ══════════════════════════════════════════════════════════ --}}
        @auth
        <script>
            function notifyNewMessage(title, body, chatId) {
                if (document.visibilityState === 'visible' && document.hasFocus()) return;
                if (!('Notification' in window)) return;
                if (Notification.permission !== 'granted') return;

                try {
                    const n = new Notification(title, {
                        body: body,
                        icon: '/images/fav.png',
                        tag: `chat-${chatId}-${Date.now()}`,
                    });
                    n.onclick = () => {
                        window.focus();
                        window.dispatchEvent(new CustomEvent('open-chat', { detail: { chatId } }));
                        n.close();
                    };
                } catch (err) {
                    console.error('[notifyNewMessage] FATAL ERROR:', err);
                }
            }
function waStripMarkdown(text) {
    if (!text) return text;
    text = text.replace(/```([^`\n]+?)```/g, '$1');
    text = text.replace(/(?<!\*)\*(?!\s)([^\*\n]+?)(?<!\s)\*(?!\*)/g, '$1');
    text = text.replace(/(?<!_)_(?!\s)([^_\n]+?)(?<!\s)_(?!_)/g, '$1');
    text = text.replace(/(?<!~)~(?!\s)([^~\n]+?)(?<!\s)~(?!~)/g, '$1');
    return text;
}
            function buildNotificationBody(e) {
                const typeLabels = {
                    image: '📷 Photo', video: '🎥 Video', audio: '🎵 Audio',
                    document: '📄 Document', sticker: '💟 Sticker', poll: '📊 Poll',
                    buttons: '🔘 Button message', list: '📋 List message',
                    carousel: '🖼️ Carousel', location: '📍 Location', contact: '👤 Contact',
                };
                if (e.type === 'document' && e.filename) return '📄 ' + e.filename;
                if (e.type && e.type !== 'text' && typeLabels[e.type]) return typeLabels[e.type];
                return waStripMarkdown(e.body ?? 'You have a new WhatsApp message');
            }

            // Clicking a notification navigates to that chat IF the inbox component
            // happens to be mounted on the current page; otherwise it just focuses
            // the tab (user can click the WhatsApp CRM link from wherever they are).
            window.addEventListener('open-chat', (e) => {
                const chatId = e.detail?.chatId;
                if (!chatId || !window.Livewire) return;
                window.Livewire.all().forEach(c => {
                    if (c.name === 'inbox') {
                        try { c.$wire.selectConversation(chatId); } catch (err) {}
                    }
                });
            });

            (function() {
                var _subscribed = false;
                var _userId = {{ auth()->id() ?? 'null' }};

                function refreshInbox(conversationId) {
                    if (!window.Livewire) return;
                    window.Livewire.all().forEach(function(c) {
                        if (c.name !== 'inbox') return;
                        try {
                            var activeId = c.$wire.activeConversationId;
                            if (conversationId && activeId && parseInt(activeId, 10) === parseInt(conversationId, 10)) {
                                c.$wire.onNewMessage();
                            } else {
                                c.$wire.onBackgroundMessage(conversationId);
                            }
                        } catch (e) {}
                    });
                }

                function subscribeUserInbox() {
                    if (_subscribed || !_userId) return;
                    _subscribed = true;

                    var channelName = (window.__broadcastTenant || 'app') + '.user.' + _userId + '.inbox';
                    console.log('[UserInbox] Subscribing to private channel:', channelName);

                    var channel = window.Echo.private(channelName);
                    channel.subscribed(function() {
                        console.log('[UserInbox] ✅ Subscribed successfully to', channelName);
                    });
                    channel.error(function(err) {
                        console.error('[UserInbox] ❌ Subscription/auth error on', channelName, err);
                    });

                    channel
                        .listen('.message.received', function(e) {
                            refreshInbox(e.conversation_id);
                            if (e.sender_id) return; // outbound, skip notify

                            let notifTitle;
                            let notifBody = buildNotificationBody(e);
                            if (e.is_group) {
                                notifTitle = e.group_name ?? 'Group message';
                                if (e.group_sender_name) notifBody = `${e.group_sender_name}: ${notifBody}`;
                            } else {
                                notifTitle = e.contact_name ?? 'New message';
                            }
                            notifyNewMessage(notifTitle, notifBody, e.conversation_id);
                        })
                        .listen('.message.sent', function(e) {
                            refreshInbox(e.conversation_id);
                        })
                        .listen('.message.status', function(e) {
                            var tickEl = document.querySelector('[data-msg-tick="' + e.id + '"]');
                            if (!tickEl) return;
                            var svgSent = '<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 18 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 6l3.5 3.5L12 1"/></svg>';
                            var svgDelivered = '<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 18 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 6l3.5 3.5L12 1"/><path d="M5 6l3.5 3.5L16 1"/></svg>';
                            var svgRead = '<svg class="w-[14px] h-[14px] text-[#53bdeb] flex-shrink-0" viewBox="0 0 18 11" fill="currentColor"><path d="M1 6l3.5 3.5L12 1"/><path d="M5 6l3.5 3.5L16 1" opacity="0.9"/></svg>';
                            var svgFailed = '<svg class="w-[14px] h-[14px] text-red-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>';
                            var svgSending = '<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
                            var map = { sent: svgSent, delivered: svgDelivered, read: svgRead, failed: svgFailed, sending: svgSending };
                            if (map[e.status]) tickEl.innerHTML = map[e.status];
                        });
                }

                function attachWhenReady() {
                    if (!_userId) return;
                    if (!window.Echo) { setTimeout(attachWhenReady, 100); return; }

                    var pusherConn = window.Echo.connector && window.Echo.connector.pusher
                        ? window.Echo.connector.pusher.connection : null;

                    if (!pusherConn) { setTimeout(attachWhenReady, 100); return; }

                    if (pusherConn.state === 'connected') {
                        subscribeUserInbox();
                    } else {
                        pusherConn.bind('connected', function onReady() {
                            pusherConn.unbind('connected', onReady);
                            subscribeUserInbox();
                        });
                    }
                }

                document.addEventListener('livewire:init', attachWhenReady);
                if (window.Livewire) attachWhenReady();
            })();
        </script>
        @endauth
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
    </body>
</html>
