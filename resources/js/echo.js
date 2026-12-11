// ─────────────────────────────────────────────────────────────────────────────
// Echo — Real-time via Laravel Reverb (WebSocket).
// Falls back gracefully to the wire:poll.2s stub if Reverb is unreachable.
// ─────────────────────────────────────────────────────────────────────────────

import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

/**
 * Minimal no-op stub. Returned when Reverb can't connect so Livewire
 * and Alpine don't crash. wire:poll.2s takes over as the real-time fallback.
 * NOTE: We keep window.Echo pointing at the REAL instance even in failed state
 * so Livewire's echo-presence: listeners can re-subscribe when the socket
 * reconnects. Only set the stub if Echo itself threw during construction.
 */
function makeEchoStub() {
    const stub = {
        socketId:         () => null,
        leave:            () => {},
        leaveChannel:     () => {},
        leaveAllChannels: () => {},
        connector: { pusher: { connection: { bind: () => {} } } },
        join(channel) {
            const ch = {
                here:             (cb) => { cb([]); return ch; },
                joining:          ()   => ch,
                leaving:          ()   => ch,
                listenForWhisper: ()   => ch,
                whisper:          ()   => ch,
                listen:           ()   => ch,
                stopListening:    ()   => ch,
                subscribed:       ()   => ch,
                error:            ()   => ch,
            };
            return ch;
        },
    };
    stub.private = (c) => stub.join(c);
    stub.channel = (c) => stub.join(c);
    return stub;
}

/** Update the WS status indicator shown in the empty-state panel */
function setWsStatus(text) {
    const el = document.getElementById('ws-status');
    if (el) el.textContent = text;
}

try {
    const isHttps = window.location.protocol === 'https:';
    const isLocalhost = ['localhost', '127.0.0.1', '::1'].includes(window.location.hostname);

    // If running on a live domain but VITE_REVERB_HOST was baked as 127.0.0.1,
    // dynamically fallback to window.location.hostname so client browsers don't hit localhost.
    const configuredHost = import.meta.env.VITE_REVERB_HOST;
    const wsHost = (!configuredHost || (!isLocalhost && (configuredHost === '127.0.0.1' || configuredHost === 'localhost')))
        ? window.location.hostname
        : configuredHost;

    const forceTLS = isHttps || (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https';
    const wsPort = import.meta.env.VITE_REVERB_PORT ? Number(import.meta.env.VITE_REVERB_PORT) : (isHttps ? 443 : 80);
    const wssPort = import.meta.env.VITE_REVERB_PORT ? Number(import.meta.env.VITE_REVERB_PORT) : 443;

    const echoInstance = new Echo({
        broadcaster: 'reverb',
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: wsHost,
        wsPort: wsPort,
        wssPort: wssPort,
        forceTLS: forceTLS,
        enabledTransports: ['ws', 'wss'],
        disableStats: true,
    cluster: 'mt1',
    authEndpoint: '/broadcasting/auth',
    auth: {
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '',
        },
    },
    authorizer: (channel, options) => {
        return {
            authorize: (socketId, callback) => {
                fetch('/broadcasting/auth', {
                    method: 'POST',
                    credentials: 'same-origin', // ← ensures session cookie is sent
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        socket_id: socketId,
                        channel_name: channel.name,
                    }),
                })
                .then(res => res.ok ? res.json() : Promise.reject(res))
                .then(data => callback(false, data))
                .catch(err => callback(true, err));
            },
        };
    },
});

    echoInstance.connector.pusher.connection.bind('connected', () => {
        setWsStatus('Real-time active ✓');
        console.info('[Echo] Connected to Reverb.');
    });

    echoInstance.connector.pusher.connection.bind('failed', () => {
        setWsStatus('Polling mode (WebSocket unavailable)');
        console.warn('[Echo] Reverb connection failed — falling back to polling.');
        // IMPORTANT: do NOT replace window.Echo here.
        // Keeping the real Echo instance means Livewire can retry listeners
        // on the next page interaction or poll cycle.
    });

    echoInstance.connector.pusher.connection.bind('unavailable', () => {
        setWsStatus('Polling mode (WebSocket unavailable)');
        console.warn('[Echo] Reverb unavailable — falling back to polling.');
        // Same: do NOT replace window.Echo with stub.
    });

    echoInstance.connector.pusher.connection.bind('error', (err) => {
        console.warn('[Echo] Connection error:', err);
        // Pusher-js will handle reconnect internally — don't interfere.
    });

    // Always assign the real Echo instance, even before connected.
    // Livewire registers its echo-presence: listeners on page load,
    // so window.Echo must be the real object from the start.
    window.Echo = echoInstance;

    window.__echoRealReady = true;

    // Notify the queuing proxy (defined in whatsapp.blade.php) that the
    // real Echo is ready so it can replay every subscription that was
    // registered before this module executed.
    if (typeof window.__echoReady === 'function') {
       window.__echoReady(echoInstance);
}

} catch (err) {
    console.warn('[Echo] Init error — falling back to polling stub:', err.message);
    window.Echo = makeEchoStub();
    setWsStatus('Polling mode (WebSocket unavailable)');
}