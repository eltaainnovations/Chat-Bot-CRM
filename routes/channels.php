<?php

use App\Models\Conversation;
use App\Support\BroadcastChannel;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Presence channel: individual chat conversation
|--------------------------------------------------------------------------
| Channel names are prefixed with a per-deployment tenant tag (see
| App\Support\BroadcastChannel) so that separate deployments sharing a
| server/Reverb instance can never leak channels into one another.
*/
Broadcast::channel(BroadcastChannel::name('chat.{conversationId}'), function ($user, $conversationId) {
    $conversation = Conversation::find($conversationId);
    if (! $conversation) return false;
    if (! $conversation->isAccessibleBy($user)) return false;
    return ['id' => $user->id, 'name' => $user->name];
});

/*
|--------------------------------------------------------------------------
| Global inbox channel – sidebar refresh for new inbound messages
|--------------------------------------------------------------------------
*/
Broadcast::channel(BroadcastChannel::name('global.inbox'), function ($user) {
    return auth()->check();
});

/*
|--------------------------------------------------------------------------
| Private user channel – template status change notifications
|--------------------------------------------------------------------------
| Used by TemplateStatusChanged event to push real-time in-app notifications
| to each admin when a template is approved, rejected, paused, or disabled.
|
| Client-side (app.js):
|   window.Echo.private('user.' + userId)
|       .listen('.template.status.changed', (data) => { ... });
*/
Broadcast::channel(BroadcastChannel::name('user.{userId}'), function ($user, $userId) {
    return (int) $user->id === (int) $userId;
});

/*
|--------------------------------------------------------------------------
| Per-user inbox channel – assignment-scoped sidebar refresh
|--------------------------------------------------------------------------
| Team members subscribe to this channel to receive sidebar-refresh pings
| ONLY for conversations they are assigned to.
| Admins also subscribe here (MessageReceived broadcasts to their channel too).
|
| Authorization: a user can only subscribe to their OWN inbox channel.
*/
Broadcast::channel(BroadcastChannel::name('user.{userId}.inbox'), function ($user, $userId) {
    return (int) $user->id === (int) $userId;
});
/*
|--------------------------------------------------------------------------
| Presence channel — who's currently online (dashboard indicator)
|--------------------------------------------------------------------------
| Any authenticated user can join; presence channels automatically track
| who's subscribed via here()/joining()/leaving() on the frontend.
*/
Broadcast::channel(BroadcastChannel::name('presence.online'), function ($user) {
    return ['id' => $user->id, 'name' => $user->name];
});

/*
|--------------------------------------------------------------------------
| Team discussion channel — real-time messages & unread counts
|--------------------------------------------------------------------------
*/
Broadcast::channel(BroadcastChannel::name('team.discussion'), function ($user) {
    return auth()->check();
});

Broadcast::channel('App.Models.User.{id}', function ($user, $id) { return (int) $user->id === (int) $id; });
