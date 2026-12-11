<?php

namespace App\Http\Middleware;

use App\Models\Conversation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * EnforceConversationAccess
 *
 * Validates that the authenticated user is allowed to access a specific
 * conversation identified by a route parameter (default: 'id' or 'conversation').
 *
 * Usage in routes:
 *   Route::get('/chats/{id}/messages', ...)->middleware('conversation.access');
 *   Route::get('/chats/{conversation}', ...)->middleware('conversation.access:conversation');
 */
class EnforceConversationAccess
{
    public function handle(Request $request, Closure $next, string $param = 'id'): Response
    {
        $conversationId = $request->route($param);

        if (! $conversationId) {
            // No conversation param on this route — let it through
            return $next($request);
        }

        $user = Auth::user();

        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $conversation = Conversation::find($conversationId);

        if (! $conversation) {
            abort(404, 'Conversation not found.');
        }

        if (! $conversation->isAccessibleBy($user)) {
            abort(403, 'You do not have access to this conversation.');
        }

        return $next($request);
    }
}