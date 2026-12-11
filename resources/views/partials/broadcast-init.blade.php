{{-- resources/views/partials/broadcast-init.blade.php --}}
<script>
    window.__broadcastTenant = @json(\App\Support\BroadcastChannel::tenant());
</script>
<script>
(function () {
    // This inline script re-runs on every Livewire wire:navigate transition
    // (Livewire can only dedupe scripts with a src attribute, not inline
    // ones). If a REAL Echo instance is already connected from a previous
    // page load, do NOT overwrite it with a fresh stub — that silently
    // breaks every already-joined channel (presence, chat, notifications)
    // until a full page reload.
    if (window.__echoRealReady === true) {
        return;
    }

    var _queue = [];
    var _real  = null;

    function makeQueuedChannel(type, channelName) {
        var entry = { type: type, channel: channelName, listeners: [], whisperListeners: [], hereCallbacks: [], joiningCallbacks: [], leavingCallbacks: [] };
        _queue.push(entry);
        var ch = {
            listen:           function (ev, cb) { entry.listeners.push([ev, cb]); return ch; },
            listenForWhisper: function (ev, cb) { entry.whisperListeners.push([ev, cb]); return ch; },
            here:             function (cb) { entry.hereCallbacks.push(cb); return ch; },
            joining:          function (cb) { entry.joiningCallbacks.push(cb); return ch; },
            leaving:          function (cb) { entry.leavingCallbacks.push(cb); return ch; },
            stopListening:    function () { return ch; },
            whisper:          function () { return ch; },
            subscribed:       function () { return ch; },
            error:            function () { return ch; },
        };
        return ch;
    }

    window.Echo = {
        join:             function (c) { return makeQueuedChannel('join', c); },
        private:          function (c) { return makeQueuedChannel('private', c); },
        channel:          function (c) { return makeQueuedChannel('channel', c); },
        leave:            function () {},
        leaveChannel:     function () {},
        leaveAllChannels: function () {},
        socketId:         function () { return null; },
        connector: { pusher: { connection: { state: 'connecting', bind: function () {} } } },
    };

    window.__echoReady = function (realEcho) {
        _real = realEcho;
        window.__echoRealReady = true;
        _queue.forEach(function (entry) {
            var realChannel;
            if      (entry.type === 'join')    realChannel = realEcho.join(entry.channel);
            else if (entry.type === 'private') realChannel = realEcho.private(entry.channel);
            else                                realChannel = realEcho.channel(entry.channel);

            entry.hereCallbacks.forEach(function (cb)      { realChannel.here(cb); });
            entry.joiningCallbacks.forEach(function (cb)   { realChannel.joining(cb); });
            entry.leavingCallbacks.forEach(function (cb)   { realChannel.leaving(cb); });
            entry.listeners.forEach(function (pair)        { realChannel.listen(pair[0], pair[1]); });
            entry.whisperListeners.forEach(function (pair) { realChannel.listenForWhisper(pair[0], pair[1]); });
        });
        _queue = [];
        window.Echo = realEcho;
    };
})();
</script>
