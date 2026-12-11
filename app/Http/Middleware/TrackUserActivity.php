<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackUserActivity
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (auth()->check()) {
            $user = auth()->user();
            
            // Only update if it's been more than 5 minutes to avoid excessive DB writes
            if (!$user->last_active_at || $user->last_active_at->diffInMinutes(now()) >= 5) {
                // Avoid firing events (which could update the updated_at column unnecessarily)
                $user->timestamps = false;
                $user->last_active_at = now();
                $user->save();
            }
        }

        return $next($request);
    }
}
