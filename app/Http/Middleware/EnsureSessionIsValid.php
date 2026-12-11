<?php

namespace App\Http\Middleware;

use App\Support\UserSessionManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class EnsureSessionIsValid
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::guard('web')->check()) {
            return $next($request);
        }

        $user = Auth::guard('web')->user();
        $session = $request->session();
        $currentPasswordHash = (string) $user->getAuthPassword();
        $invalidatedAt = Cache::get(UserSessionManager::invalidationCacheKey($user->id));

        $issuedAt = $session->get('auth_session_issued_at');
        $storedPasswordHash = $session->get('auth_password_hash');

        $revokedSingleSession = Cache::has(UserSessionManager::revokedSessionCacheKey((string) $session->getId()));

        $invalidByTimestamp = $invalidatedAt !== null
            && ($issuedAt === null || (float) $issuedAt < (float) $invalidatedAt);

        $invalidByPasswordHash = $storedPasswordHash !== null
            && !hash_equals((string) $storedPasswordHash, $currentPasswordHash);

        if ($revokedSingleSession || $invalidByTimestamp || $invalidByPasswordHash) {
            Auth::guard('web')->logout();
            $session->invalidate();
            $session->regenerateToken();

            if ($request->expectsJson() && !$request->header('X-Livewire')) {
                return response()->json(['message' => 'Session expired. Please log in again.'], 401);
            }

            return redirect()->route('login')
                ->withErrors([
                    'email' => $revokedSingleSession
                        ? 'Your session was signed out by an administrator. Please log in again.'
                        : 'Your password was changed. Please log in again.',
                ]);
        }

        // Backfill markers & device metadata for sessions active before this middleware was added.
        if ($issuedAt === null) {
            $session->put('auth_session_issued_at', microtime(true));
        }
        if ($storedPasswordHash === null) {
            $session->put('auth_password_hash', $currentPasswordHash);
        }

        $nowTs = time();
        $meta = $session->get('auth_session_meta');
        if (!is_array($meta)) {
            $session->put('auth_session_meta', [
                'ip'               => (string) $request->ip(),
                'user_agent'       => (string) $request->userAgent(),
                'logged_in_at'     => $nowTs,
                'last_activity_at' => $nowTs,
            ]);
        } elseif (($nowTs - (int) ($meta['last_activity_at'] ?? 0)) >= 30) {
            $meta['ip'] = (string) ($request->ip() ?: ($meta['ip'] ?? ''));
            if ($request->userAgent()) {
                $meta['user_agent'] = (string) $request->userAgent();
            }
            $meta['last_activity_at'] = $nowTs;
            $session->put('auth_session_meta', $meta);
        }

        return $next($request);
    }
}
