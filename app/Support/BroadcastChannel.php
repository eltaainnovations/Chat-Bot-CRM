<?php

namespace App\Support;

/**
 * BroadcastChannel
 * ─────────────────
 * Prefixes every websocket channel name with a per-deployment "tenant" tag
 * (BROADCAST_TENANT in .env, falling back to APP_NAME) so that two separate
 * deployments of this app (e.g. "dev" and "client") can never collide on the
 * same channel name — even if they accidentally end up pointed at the same
 * Reverb app key/id, and even if a user ID happens to match between the two
 * separate databases.
 *
 * Usage:
 *   new PrivateChannel(BroadcastChannel::name('user.' . $id))
 *   Broadcast::channel(BroadcastChannel::name('user.{userId}'), fn ($user, $userId) => ...);
 *
 * On the frontend, the same tag is exposed as window.__broadcastTenant
 * (see resources/views/layouts/whatsapp.blade.php and app.blade.php) and
 * MUST be prepended the same way when subscribing via Echo, e.g.:
 *   window.Echo.private(window.__broadcastTenant + '.user.' + userId)
 */
class BroadcastChannel
{
    public static function tenant(): string
    {
        $raw = config('broadcasting.tenant') ?: config('app.name') ?: 'app';

        // Keep channel names safe: letters, numbers, dash, underscore only.
        $slug = preg_replace('/[^A-Za-z0-9\-_]+/', '-', (string) $raw);
        $slug = trim($slug, '-');

        return $slug !== '' ? $slug : 'app';
    }

    public static function name(string $suffix): string
    {
        return static::tenant() . '.' . $suffix;
    }
}
