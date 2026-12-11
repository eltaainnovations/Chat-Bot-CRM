<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use App\Services\TrialService;

class CheckTrialExpiration
{
    /**
     * Handle an incoming request.
     * Enforces the 14-day registration trial restriction.
     * Disables all pages except dashboard and settings when expired,
     * disconnecting and logging out WhatsApp automatically.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::check()) {
            return $next($request);
        }

        $user = Auth::user();

        if (TrialService::isExpired($user)) {
            // Automatically disconnect & log out WhatsApp session
            TrialService::disconnectAndLogoutWhatsApp();

            // Allowed route names during expired trial
            $allowedRoutes = [
                'dashboard',
                'logout',
                'login',
                'privacy-policy',
                'terms-of-service',
                'ping',
            ];

            if ($user->hasRole('Super Admin')) {
                $allowedRoutes[] = 'settings';
            }

            $routeName = $request->route()?->getName();

            // Allow Livewire AJAX updates if user is operating on settings or dashboard
            if ($request->routeIs('livewire.update') || str_contains($request->path(), 'livewire/update')) {
                $referer = $request->header('referer', '');
                $onSettings = str_contains($referer, '/settings') && $user->hasRole('Super Admin');
                $onDashboard = str_contains($referer, '/dashboard');

                if ($onSettings || $onDashboard) {
                    return $next($request);
                }

                $targetRoute = $user->hasRole('Super Admin') ? 'settings' : 'dashboard';
                return redirect()->route($targetRoute)->with('trial_expired', true);
            }

            // Allow specific permitted routes or paths
            if ($routeName && in_array($routeName, $allowedRoutes, true)) {
                return $next($request);
            }

            if ($request->is('settings*') && $user->hasRole('Super Admin')) {
                return $next($request);
            }

            if ($request->is('dashboard*', 'logout', 'login', 'privacy-policy', 'terms-of-service', 'ping')) {
                return $next($request);
            }

            // Allow dev routes in local/staging
            if ($routeName && str_starts_with($routeName, 'dev.')) {
                return $next($request);
            }

            // Redirect all other disabled pages to settings (or dashboard for non-admins)
            $targetRoute = $user->hasRole('Super Admin') ? 'settings' : 'dashboard';
            return redirect()->route($targetRoute)->with('trial_expired', true);
        }

        return $next($request);
    }
}
