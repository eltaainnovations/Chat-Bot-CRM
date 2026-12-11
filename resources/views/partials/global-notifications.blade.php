{{-- resources/views/partials/global-notifications.blade.php --}}
@auth
<script>
    if ('Notification' in window && Notification.permission === 'default') {
        var requestNotificationPermission = function() {
            Notification.requestPermission();
            document.removeEventListener('click', requestNotificationPermission);
        };
        document.addEventListener('click', requestNotificationPermission);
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
        var typeLabels = {
            image: '📷 Photo',
            video: '🎥 Video',
            audio: '🎵 Audio',
            document: '📄 Document',
            sticker: '💟 Sticker',
            poll: '📊 Poll',
            buttons: '🔘 Button message',
            list: '📋 List message',
            carousel: '🖼️ Carousel',
            location: '📍 Location',
            contact: '👤 Contact',
            contacts: '👤 Contact',
        };
        if (e.type === 'document' && e.filename) return '📄 ' + e.filename;
        if (e.type && e.type !== 'text' && typeLabels[e.type]) return typeLabels[e.type];
        return waStripMarkdown(e.body ?? 'You have a new WhatsApp message');
    }

    function openConversation(chatId, connectedPhone) {
        var inbox = window.Livewire && window.Livewire.all().find(c => c.name === 'inbox');
        if (inbox) {
            try {
                if (connectedPhone && inbox.$wire.activePhoneFilter !== 'all' && inbox.$wire.activePhoneFilter !== connectedPhone) {
                    inbox.$wire.filterByConnectedPhone(connectedPhone);
                }
                inbox.$wire.selectConversation(chatId);
                return;
            } catch (err) {}
        }
        var url = '/chat?open=' + chatId;
        if (connectedPhone) {
            url += '&phone=' + encodeURIComponent(connectedPhone);
        }
        window.location.href = url;
    }

    function notifyNewMessage(title, body, chatId, options) {
        options = options || {};
        var connectedPhone = options.connectedPhone || null;

        // Never show Chrome desktop notification when the user is actively on the website
        if (document.visibilityState === 'visible' && document.hasFocus()) {
            return;
        }

        if (!('Notification' in window) || Notification.permission !== 'granted') return;
        try {
            var n = new Notification(title, {
                body: body,
                icon: '/images/fav.png',
                tag: 'chat-' + chatId + '-' + Date.now()
            });
            n.onclick = function() {
                window.focus();
                openConversation(chatId, connectedPhone);
                n.close();
            };
        } catch (err) {
            console.error('[notifyNewMessage] error:', err);
        }
    }

    window.addEventListener('open-chat', function(e) {
        var chatId = e.detail?.chatId;
        var phone = e.detail?.connectedPhone || e.detail?.phone;
        if (!chatId) return;
        openConversation(chatId, phone);
    });

    (function() {
        var _subscribed = false;
        var _userId = {{ auth()->id() }};

        function updateInboxBadgeDOM(conversationId, unreadCount, previewText) {
            if (!conversationId) return;

            var item = document.querySelector('[wire\\:key="conv-' + conversationId + '"]');
            if (!item) return;

            var badge = item.querySelector('[data-unread-badge]');

            if (unreadCount && unreadCount > 0) {
                var label = unreadCount > 99 ? '99+' : unreadCount;
                if (badge) {
                    badge.textContent = label;
                    badge.classList.remove('hidden');
                } else {
                    badge = document.createElement('span');
                    badge.setAttribute('data-unread-badge', '');
                    badge.className = 'group-hover:hidden inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 bg-[#25D366] text-white text-[10px] font-bold rounded-full leading-none';
                    badge.textContent = label;
                    var metaDiv = item.querySelector('[data-conv-meta]');
                    if (!metaDiv) {
                        metaDiv = item.querySelector('.tz-conv-time')?.parentElement;
                    }
                    if (metaDiv) {
                        var btn = metaDiv.querySelector('button');
                        btn ? metaDiv.insertBefore(badge, btn) : metaDiv.appendChild(badge);
                    }
                }

                var previewEl = item.querySelector('[data-conv-preview]');
                if (previewEl) {
                    previewEl.classList.add('font-bold', 'text-gray-900');
                    previewEl.classList.remove('text-gray-400');
                }

            } else if (badge) {
                badge.classList.add('hidden');
            }

            if (previewText) {
                var previewTextEl = item.querySelector('[data-conv-preview]');
                if (previewTextEl) {
                    previewTextEl.textContent = previewText;
                }
            }

            var list = item.parentElement;
            if (list && list.firstElementChild !== item) {
                list.prepend(item);
            }
        }

        function refreshInbox(conversationId, unreadCount, previewText) {
            updateInboxBadgeDOM(conversationId, unreadCount, previewText);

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
            var channel = window.Echo.private(channelName);

            channel
                .listen('.message.received', function(e) {
                    var inbox = window.Livewire && window.Livewire.all().find(c => c.name === 'inbox');
                    var isActiveChat = inbox && inbox.$wire.activeConversationId && parseInt(inbox.$wire.activeConversationId, 10) === parseInt(e.conversation_id, 10);
                    var unread = isActiveChat ? 0 : e.unread_count;

                    refreshInbox(e.conversation_id, unread, buildNotificationBody(e));

                    try {
                        window.Livewire?.dispatch?.('message-received', e);
                    } catch (err) {}

                    if (e.sender_id) return;

                    var notifTitle = e.is_group ? (e.group_name ?? 'Group message') : (e.contact_name ?? 'New message');
                    var notifBody = buildNotificationBody(e);
                    if (e.is_group && e.group_sender_name) notifBody = e.group_sender_name + ': ' + notifBody;

                    var isUserOnWebsite = (document.visibilityState === 'visible' && document.hasFocus());

                    if (isUserOnWebsite) {
                        // User is ON website: Show Toast notification (unless user is actively viewing that exact chat)
                        if (!isActiveChat) {
                            window.Toast?.info?.(notifBody, {
                                title: notifTitle,
                                onClick: () => openConversation(e.conversation_id, e.connected_phone)
                            });
                        }
                    } else {
                        // User is NOT on website: Show Chrome desktop notification
                        notifyNewMessage(notifTitle, notifBody, e.conversation_id, { connectedPhone: e.connected_phone });
                    }
                })
                .listen('.message.sent', function(e) {
                    refreshInbox(e.conversation_id, undefined, e.body);
                    if (e.is_edited && e.sender_id != _userId) {
                        var notifTitle = e.is_group ? (e.group_name ?? 'Group message') : (e.sender ? e.sender.name : 'Message');
                        var notifBody = 'Edited: ' + waStripMarkdown(e.body ?? '');
                        var isUserOnWebsite = (document.visibilityState === 'visible' && document.hasFocus());
                        if (isUserOnWebsite) {
                            window.Toast?.info?.(notifBody, {
                                title: notifTitle + ' (Edited)',
                                onClick: () => openConversation(e.conversation_id, e.connected_phone)
                            });
                        } else {
                            notifyNewMessage(notifTitle + ' (Edited)', notifBody, e.conversation_id, { connectedPhone: e.connected_phone });
                        }
                    }
                })
                .listen('.message.status', function(e) {
                    var tickEl = document.querySelector('[data-msg-tick="' + e.id + '"]');
                    if (tickEl) {
                        var svgSent = '<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 18 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 6l3.5 3.5L12 1"/></svg>';
                        var svgDelivered = '<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 18 11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 6l3.5 3.5L12 1"/><path d="M5 6l3.5 3.5L16 1"/></svg>';
                        var svgRead = '<svg class="w-[14px] h-[14px] text-[#53bdeb] flex-shrink-0" viewBox="0 0 18 11" fill="currentColor"><path d="M1 6l3.5 3.5L12 1"/><path d="M5 6l3.5 3.5L16 1" opacity="0.9"/></svg>';
                        var svgFailed = '<svg class="w-[14px] h-[14px] text-red-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>';
                        var svgSending = '<svg class="w-[14px] h-[14px] text-gray-400 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
                        var map = {
                            sent: svgSent,
                            delivered: svgDelivered,
                            read: svgRead,
                            failed: svgFailed,
                            sending: svgSending
                        };
                        if (map[e.status]) tickEl.innerHTML = map[e.status];
                    }

                    if (e.reactions || e.reaction_emoji) {
                        if (window.Livewire) {
                            window.Livewire.all().forEach(c => {
                                if (c.name === 'inbox') {
                                    try {
                                        c.$wire.onNewMessage();
                                    } catch (err) {}
                                }
                            });
                        }
                        window.Toast?.info?.(`${e.reaction_from_name} reacted ${e.reaction_emoji} to a message`, { title: 'New Reaction' });
                    }
                })
                .error(function(err) {
                    console.error('[UserInbox] auth error:', err);
                });
        }

        function attachWhenReady() {
            if (!_userId || !window.Echo) {
                setTimeout(attachWhenReady, 100);
                return;
            }
            var pusherConn = window.Echo.connector?.pusher?.connection;
            if (!pusherConn) {
                setTimeout(attachWhenReady, 100);
                return;
            }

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
