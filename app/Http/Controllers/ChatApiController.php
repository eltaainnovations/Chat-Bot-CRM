<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ChatApiController extends Controller
{
    /* ─────────────────────────────────────────────────────────────
     |  GET /api/chats
     |  Returns conversations the authenticated user is allowed to see.
     |  Super Admin gets all. Team members get their own + unassigned + shared.
     |──────────────────────────────────────────────────────────── */
    public function index(Request $request): JsonResponse
    {
        $user  = Auth::user();
        $connectedPhone = \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE');

        $query = Conversation::with(['contact', 'latestMessage', 'claimedBy:id,name'])
            ->visibleTo($user)          // ← access control scope
            ->when($connectedPhone, function ($q) use ($connectedPhone) {
                return $q->where('connected_phone', $connectedPhone);
            })
            ->orderByDesc('is_pinned')
            ->orderByRaw('COALESCE(conversations.last_message_at, conversations.created_at) DESC');

        // Status filter
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Assignment filter (Admin / Super Admin only get the full set of options)
        if ($request->filled('assignment') && $this->isAdmin($user)) {
            match ($request->assignment) {
                'mine'       => $query->where('claimed_by', $user->id),
                'assigned'   => $query->whereNotNull('claimed_by'),
                'unassigned' => $query->whereNull('claimed_by'),
                default      => null,   // 'all' — no extra filter
            };
        } elseif ($request->filled('assignment')) {
            // Non-admins can only filter their own or unassigned
            match ($request->assignment) {
                'mine'       => $query->where('claimed_by', $user->id),
                'unassigned' => $query->whereNull('claimed_by'),
                default      => null,
            };
        }

        // Contact search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                // Individual conversations: match contact name / phone
                $q->whereHas('contact', fn($sub) =>
                    $sub->where('name',  'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                )
                // Group conversations: match group name or JID
                ->orWhere('group_name', 'like', "%{$search}%")
                ->orWhere('group_jid',  'like', "%{$search}%");
            });
        }

        $conversations = $query->paginate(30);

        $cleanStr = fn(?string $s): ?string => $s === null
            ? null
            : (mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'UTF-8'));

        $items = collect($conversations->items())->map(function ($conv) use ($cleanStr) {
            if ($conv->contact) {
                $conv->contact->setAttribute('name',  $cleanStr($conv->contact->getRawOriginal('name')));
                $conv->contact->setAttribute('phone', $cleanStr($conv->contact->getRawOriginal('phone')));
            }
            if ($conv->latestMessage) {
                $conv->latestMessage->setAttribute('body', $cleanStr($conv->latestMessage->getRawOriginal('body')));
            }
            return $conv;
        })->all();

        return response()->json([
            'success' => true,
            'data'    => $items,
            'meta'    => [
                'total'        => $conversations->total(),
                'current_page' => $conversations->currentPage(),
                'last_page'    => $conversations->lastPage(),
            ],
        ]);
    }

    /* ─────────────────────────────────────────────────────────────
     |  GET /api/chats/{id}/messages
     |  Access checked via middleware('conversation.access') in routes/api.php
     |──────────────────────────────────────────────────────────── */
    public function messages(int $id, Request $request): JsonResponse
    {
        // Middleware already verified access — safe to load
        // Use select() to avoid fetching unused columns on the conversation row.
        $conversation = Conversation::select('id', 'status', 'claimed_by', 'visibility_mode',
                                             'is_group', 'avatar_url', 'group_jid', 'group_name', 'contact_id')
            ->with('claimedBy:id,name')
            ->findOrFail($id);

        $clean = fn(?string $s): ?string => $s === null
            ? null
            : (mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'UTF-8'));

        // ── Paginated message fetch ───────────────────────────────────────
        // Default: last 50 messages (newest first via latest(), then reversed).
        // The caller may pass ?before_id=N to load older messages for
        // infinite-scroll / "load more" without re-fetching the whole history.
        $limit    = min((int) ($request->query('limit', 50)), 100);  // cap at 100
        $beforeId = $request->query('before_id');

        $query = Message::with('sender:id,name')
            ->where('conversation_id', $id)
            ->orderByDesc('id');          // id ordering is slightly faster than created_at

        if ($beforeId) {
            $query->where('id', '<', (int) $beforeId);
        }

        // Fetch only the columns actually rendered in the UI.
        $rawMessages = $query->select([
                'id', 'conversation_id', 'sender_id', 'body', 'type',
                'is_internal', 'whatsapp_id', 'media_url', 'meta_json',
                'status', 'first_viewed_by', 'created_at',
                'group_sender_phone', 'group_sender_name',
            ])
            ->limit($limit + 1)   // fetch one extra to know if there are more
            ->get();

        $hasMore  = $rawMessages->count() > $limit;
        $messages = $rawMessages->take($limit)->reverse()->values()
            ->map(fn($msg) => [
                'id'                 => $msg->id,
                'body'               => $clean($msg->getRawOriginal('body')),
                'type'               => $msg->type,
                'direction'          => $msg->sender_id === null ? 'inbound' : 'outbound',
                'sender'             => $clean($msg->sender?->name ?? 'Customer'),
                'is_internal'        => $msg->is_internal,
                'whatsapp_id'        => $msg->whatsapp_id,
                'media_url'          => $msg->media_url ? asset('storage/' . $msg->media_url) : null,
                'meta_json'          => $msg->meta_json,
                'created_at'         => $msg->created_at->toISOString(),
                'time'               => $msg->created_at->format('H:i'),
                // Group message sender attribution
                'group_sender_phone' => $clean($msg->getRawOriginal('group_sender_phone')),
                'group_sender_name'  => $clean($msg->getRawOriginal('group_sender_name')),
            ]);

        return response()->json([
            'success'      => true,
            'has_more'     => $hasMore,
            'oldest_id'    => $messages->first()['id'] ?? null,
            'conversation' => [
                'id'              => $conversation->id,
                'status'          => $conversation->status,
                'claimed_by'      => $conversation->claimed_by,
                'assigned_to'     => $conversation->claimedBy?->only('id', 'name'),
                'visibility_mode' => $conversation->visibility_mode,
                'is_group'        => (bool) $conversation->is_group,
                'group_jid'       => $conversation->group_jid,
                'group_name'      => $conversation->group_name,
                'display_name'    => $conversation->display_name,
            ],
            'messages'     => $messages,
        ]);
    }

    /* ─────────────────────────────────────────────────────────────
     |  POST /api/messages/send
     |  Access verified: user must be able to see the conversation to send.
     |──────────────────────────────────────────────────────────── */
    public function send(Request $request, WhatsAppService $waService): JsonResponse
    {
        $validated = $request->validate([
            'conversation_id' => 'required|integer|exists:conversations,id',
            'message'         => 'required|string|max:4096',
        ]);

        $conversation = Conversation::with('contact')->findOrFail($validated['conversation_id']);

        // Enforce access at the action level as well
        if (! $conversation->isAccessibleBy(Auth::user())) {
            abort(403, 'You do not have access to this conversation.');
        }

        $msg = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id'       => Auth::id(),
            'body'            => $validated['message'],
            'type'            => 'text',
            'is_internal'     => false,
        ]);

        $conversation->touch();

        try {
            $recipient = $conversation->is_group ? $conversation->group_jid : $conversation->contact->phone;
            $response = $waService->sendMessage($recipient, $validated['message']);
            $waId     = $response['messages'][0]['id'] ?? null;
            if ($waId) {
                $msg->update(['whatsapp_id' => $waId]);
            }
        } catch (\Exception $e) {
            Log::error('API send failed', ['error' => $e->getMessage()]);
        }

        try {
            event(new \App\Events\MessageSent($msg->load('sender')));
        } catch (\Exception $e) {
            Log::warning('MessageSent broadcast failed (non-fatal)', [
                'error'      => $e->getMessage(),
                'message_id' => $msg->id,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => [
                'id'          => $msg->id,
                'body'        => $msg->body,
                'direction'   => 'outbound',
                'whatsapp_id' => $msg->whatsapp_id,
                'created_at'  => $msg->created_at->toISOString(),
            ],
        ], 201);
    }

	public function update(Request $request, int $id, WhatsAppService $waService): JsonResponse
    {
        $validated = $request->validate([
            'message' => 'required|string|max:4096',
        ]);
 
        /** @var \App\Models\Message $message */
        $message = Message::findOrFail($id);
 
        // ── 1. Ownership / permission check ─────────────────────────────────
        /** @var \App\Models\User $user */
        $user = Auth::user();
 
        $isOwner = $message->sender_id === $user->id;
        $isAdmin = $this->isAdmin($user);
 
        if (! $isOwner && ! $isAdmin) {
            return response()->json([
                'success' => false,
                'message' => 'You can only edit your own messages.',
            ], 403);
        }
 
        // ── 2. Editability checks ────────────────────────────────────────────
        // Only outgoing, text-type messages that were actually delivered to WA
        if ($message->type !== 'text') {
            return response()->json([
                'success' => false,
                'message' => 'Only text messages can be edited.',
            ], 422);
        }
 
        if (empty($message->whatsapp_id)) {
            return response()->json([
                'success' => false,
                'message' => 'This message has not been delivered to WhatsApp yet and cannot be edited.',
            ], 422);
        }
 
        // Inbound messages (from customer) must never be edited
        if ($message->isIncoming()) {
            return response()->json([
                'success' => false,
                'message' => 'Incoming messages cannot be edited.',
            ], 422);
        }
 
        // ── 3. Conversation access check ─────────────────────────────────────
        $conversation = $message->conversation()->with('contact')->firstOrFail();
 
        if (! $conversation->isAccessibleBy($user)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this conversation.',
            ], 403);
        }
 
        $newBody = $validated['message'];
 
        // ── 4. Call WhatsApp API to edit the message on the recipient's phone ─
        $waSuccess = false;
        try {
            $recipient = $conversation->is_group
                ? $conversation->group_jid
                : $conversation->contact->phone;
 
            $waService->updateMessage($message->whatsapp_id, $recipient, $newBody);
            $waSuccess = true;
        } catch (\Exception $e) {
            Log::error('API updateMessage (WA call) failed', [
                'message_id' => $id,
                'error'      => $e->getMessage(),
            ]);
            // We still persist the edit locally even if WA call fails,
            // so the CRM stays consistent. The error is surfaced via the flag below.
        }
 
        // ── 5. Persist the edit locally ──────────────────────────────────────
        $message->update([
            'body'      => $newBody,
            // Store edit metadata in the existing meta_json column
            'meta_json' => array_merge($message->meta_json ?? [], [
                'edited'        => true,
                'edited_at'     => now()->toISOString(),
                'edited_by'     => $user->id,
                'edited_by_name'=> $user->name,
                'original_body' => $message->getRawOriginal('body'), // keep original for audit
            ]),
        ]);
 
        // ── 6. Broadcast so all open tabs/CRM clients see the update instantly ─
        try {
            event(new \App\Events\MessageSent($message->load('sender')));
        } catch (\Exception $e) {
            Log::warning('MessageSent broadcast after edit failed (non-fatal)', [
                'error'      => $e->getMessage(),
                'message_id' => $id,
            ]);
        }
 
        return response()->json([
            'success'    => true,
            'wa_updated' => $waSuccess,
            'message'    => [
                'id'         => $message->id,
                'body'       => $message->body,
                'direction'  => 'outbound',
                'edited'     => true,
                'edited_at'  => $message->meta_json['edited_at'],
                'created_at' => $message->created_at->toISOString(),
            ],
        ]);
    }
 

    /* ─────────────────────────────────────────────────────────────
     |  PATCH /api/chats/{id}/assign   (Admin / Super Admin only)
     |  Body: { user_id: int|null, visibility_mode: 'private'|'shared' }
     |──────────────────────────────────────────────────────────── */
    public function assign(Request $request, int $id): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        if (! $this->isAdmin($user)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to assign chats. Only Admins can do this.',
            ], 403);
        }

        $validated = $request->validate([
            'user_id'         => 'nullable|integer|exists:users,id',
            'visibility_mode' => 'sometimes|string|in:private,shared',
        ]);

        $conversation = Conversation::findOrFail($id);

        if (array_key_exists('user_id', $validated)) {
            $updates = ['claimed_by' => $validated['user_id']];
            if (!isset($validated['visibility_mode'])) {
                $updates['visibility_mode'] = $validated['user_id'] ? Conversation::VISIBILITY_PRIVATE : Conversation::VISIBILITY_SHARED;
            }
            $conversation->update($updates);
        }

        if (isset($validated['visibility_mode'])) {
            $conversation->update(['visibility_mode' => $validated['visibility_mode']]);
        }

        $conversation->load('claimedBy:id,name');

        return response()->json([
            'success'      => true,
            'conversation' => [
                'id'              => $conversation->id,
                'claimed_by'      => $conversation->claimed_by,
                'assigned_to'     => $conversation->claimedBy?->only('id', 'name'),
                'visibility_mode' => $conversation->visibility_mode,
            ],
        ]);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Private helpers
     |──────────────────────────────────────────────────────────── */
    private function isAdmin(\App\Models\User $user): bool
    {
        return $user->hasRole('Super Admin') || $user->hasRole('Admin');
    }
}