<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\WhatsAppService;
use Illuminate\Support\Facades\Cache;

/**
 * WebhookController — GoWA Docker Edition (Group-Aware)
 *
 * Handles incoming WhatsApp messages and status updates from GoWA via webhook.
 *
 * GoWA payload format (individual):
 * {
 *   "event":     "message",
 *   "device_id": "917..@s.whatsapp.net",
 *   "payload": {
 *     "id":        "MSGID",
 *     "from":      "917xxx@s.whatsapp.net",   ← individual sender JID
 *     "chat_id":   "917xxx@s.whatsapp.net",   ← same as from for DMs
 *     "body":      "Hello"
 *   }
 * }
 *
 * GoWA payload format (group):
 * {
 *   "event":     "message",
 *   "device_id": "917...@s.whatsapp.net",
 *   "payload": {
 *     "id":          "MSGID",
 *     "from":        "917xxx@s.whatsapp.net",        ← individual sender's JID
 *     "chat_id":     "120363123456789@g.us",         ← group JID  ← KEY DIFFERENTIATOR
 *     "group_name":  "My Team Chat",                 ← group display name (GoWA v7+)
 *     "from_name":   "John Doe",                     ← sender's pushname
 *     "body":        "Hello group"
 *   }
 * }
 *
 * The critical distinction: when chat_id ends in @g.us the message came from a group.
 * `from` is always the individual sender; `chat_id` is the group's JID.
 */
class WebhookController extends Controller
{
    private const MAX_RETRIES     = 3;
    private const WEBHOOK_TIMEOUT = 30;

    /* ─────────────────────────────────────────────────────────────
     |  Verify endpoint (GET)
     |──────────────────────────────────────────────────────────── */
    public function verify(Request $request)
    {
        $token       = config('gowa.webhook_verify_token');
        $verifyToken = $request->query('hub_verify_token');
        $challenge   = $request->query('hub_challenge');

        if ($verifyToken === $token) {
            return response($challenge, 200);
        }

        Log::channel('webhook')->warning('Invalid verify token', [
            'provided' => $verifyToken,
            'expected' => $token,
        ]);

        return response('Invalid token', 403);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Main handler (POST)
     |──────────────────────────────────────────────────────────── */
    public function handle(Request $request)
    {
        $payload = $request->all();
        // Full payload logging removed — was writing entire media payloads to disk on every webhook
        Log::channel('webhook')->debug('GoWA Webhook Received', [
            'event'     => $payload['event'] ?? 'unknown',
            'device_id' => $payload['device_id'] ?? null,
        ]);

        if (!$this->verifyWebhookSignature($request)) {
            Log::channel('webhook')->warning('Invalid webhook signature');
            return response('Invalid signature', 403);
        }

        try {
            $event = $payload['event'] ?? 'unknown';

            switch ($event) {
                case 'message.ack':
                    $this->handleAck($payload);
                    break;
                case 'reaction':
                case 'message.reaction':
                case 'reactionMessage':
                    $this->handleReaction($payload);
                    break;
                case 'chat.presence':
                case 'presence':
                    $this->handleTyping($payload);
                    break;
                case 'message':
                    $this->handleIncomingMessage($payload);
                    break;

                // ── NEW: Handle QR scan / connection events from GoWA ──
                case 'connection.update':
                case 'open':
                case 'authenticated':
                case 'login':
                case 'close':
                case 'closed':
                case 'logout':
                case 'logged_out':
                case 'disconnected':
                case 'connection.close':
                    $this->handleConnectionUpdate($payload);
                    break;

                case 'message.revoke':
                case 'message.revoked':
                case 'messages.revoke':
                case 'messages.revoked':
                case 'messages.delete':
                case 'message.delete':
                case 'messages.deleted':
                case 'message.deleted':
                case 'revoke':
                case 'revoked':
                    $this->handleRevoke($payload);
                    break;

                default:
                    Log::channel('webhook')->info('Unhandled event', ['event' => $event]);
            }

            return response('EVENT_RECEIVED', 200);
        } catch (\Throwable $e) {
            Log::channel('webhook')->error('Webhook handler exception', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response('EVENT_RECEIVED', 200);
        }
    }

    /* ─────────────────────────────────────────────────────────────
     |  Incoming message handler
     |──────────────────────────────────────────────────────────── */
    private function handleIncomingMessage(array $payload): void
    {
        $p = $payload['payload'] ?? [];

        Log::channel('webhook')->debug('handleIncomingMessage: raw $payload', [
            'payload' => $payload,
        ]);

        // ── Intercept Reactions ────────────────────────────────────────
        // Some GoWA versions send reactions as event="message" with type="reaction"
        // This prevents them from being incorrectly saved as empty text messages.
        if (
            ($p['type'] ?? '') === 'reaction'
            || !empty($p['reaction'])
            || !empty($p['reactionMessage'])
            || !empty($p['message']['reactionMessage'])
        ) {
            $this->handleReaction($payload);
            return;
        }

        // ── Intercept Revokes ──────────────────────────────────────────
        // Intercept message deletion/revoke events coming in as protocol messages
        $isRevoke = false;
        if (($p['type'] ?? '') === 'revoke' || ($p['type'] ?? '') === 'revoked' || ($p['type'] ?? '') === 'protocol' || !empty($p['revoke'])) {
            $isRevoke = true;
        } elseif (!empty($p['protocolMessage'])) {
            $t = $p['protocolMessage']['type'] ?? null;
            if ($t === 0 || $t === 'REVOKE' || $t === '0') $isRevoke = true;
        } elseif (!empty($p['message']['protocolMessage'])) {
            $t = $p['message']['protocolMessage']['type'] ?? null;
            if ($t === 0 || $t === 'REVOKE' || $t === '0') $isRevoke = true;
        }

        if ($isRevoke) {
            $this->handleRevoke($payload);
            return;
        }

        // ── Intercept Poll Votes ───────────────────────────────────────
        $pollPayload = $p['poll'] ?? $p['pollUpdateMessage'] ?? $p['poll_update_message'] ?? null;
        if (
            ($p['type'] ?? '') === 'poll_vote'
            || ($pollPayload && (
                ($pollPayload['type'] ?? '') === 'vote'
                || !empty($pollPayload['selected_options'])
                || !empty($pollPayload['selected_option_hashes'])
            ))
        ) {
            $this->handlePollVote($payload);
            return;
        }

        $sessionId = $payload['session_id'] 
            ?? $payload['sessionId'] 
            ?? ($p['session_id'] ?? null);

        $deviceId = $payload['device_id'] 
            ?? $payload['deviceId'] 
            ?? ($p['device_id'] ?? null) 
            ?? $sessionId;

        $matchedDev = null;
        $ownPhone = null;

        // 1. Primary: match by session_id UUID against whatsapp_devices table (multi-device GoWA)
        if ($sessionId) {
            $matchedDev = \App\Models\WhatsAppDevice::where('device_id', $sessionId)->first();
            if ($matchedDev && !empty($matchedDev->phone_number)) {
                $ownPhone = $matchedDev->phone_number;
            }
        }

        // 2. Second: match by device_id if it's a UUID
        if (!$matchedDev && $deviceId && !str_contains((string)$deviceId, '@')) {
            $matchedDev = \App\Models\WhatsAppDevice::where('device_id', $deviceId)->first();
            if ($matchedDev && !empty($matchedDev->phone_number)) {
                $ownPhone = $matchedDev->phone_number;
            }
        }

        // 3. Third: if device_id has JID (e.g. "918128505330@s.whatsapp.net")
        if ($deviceId && str_contains((string)$deviceId, '@')) {
            $parsed = preg_replace('/[@:].*$/', '', (string)$deviceId);
            if (preg_match('/^\d{7,20}$/', $parsed)) {
                $devByPhone = \App\Models\WhatsAppDevice::where('phone_number', $parsed)->first();
                if ($devByPhone) {
                    $matchedDev = $devByPhone;
                    $ownPhone = $parsed;
                } elseif (!$ownPhone) {
                    $ownPhone = $parsed;
                }
            }
        }

        // 4. Fallback from matchedDev
        if ($matchedDev && !empty($matchedDev->phone_number) && !$ownPhone) {
            $ownPhone = $matchedDev->phone_number;
        }

        // If we found the device, keep its status active
        if ($matchedDev) {
            $updateData = [
                'status'         => 'connected',
                'last_active_at' => now(),
            ];
            if ($ownPhone && empty($matchedDev->phone_number)) {
                $updateData['phone_number'] = $ownPhone;
            }
            $matchedDev->update($updateData);

            $isPrimary = $matchedDev->slot_number === 1;
            if ($isPrimary && $ownPhone) {
                $saved = \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE', '');
                if ($saved !== $ownPhone) {
                    \App\Models\Setting::setEncrypted('GOWA_CONNECTED_PHONE', $ownPhone);
                    \App\Models\Setting::setEncrypted('GOWA_LAST_KNOWN_PHONE', $ownPhone);
                    $wa = app(\App\Services\WhatsAppService::class);
                    $wa->resolveOwnName($ownPhone);
                    $wa->resolveOwnAvatar($ownPhone);
                    Log::channel('webhook')->info('GoWA own phone captured from message device_id', ['phone' => $ownPhone]);
                }
            }
        }

        // ── Detect messages WE sent from the phone ─────────────────────
        // GoWA signals outbound messages in several ways depending on version:
        //   1. payload.is_from_me = true  (most common)
        //   2. payload.fromMe = true      (camelCase variant)
        //   3. payload.key.fromMe = true  (nested key object)
        //   4. payload.from == device_id  (from JID matches our own device JID / phone)
        //      — this is the most reliable fallback when the flag is missing
        $fromJid  = $p['from'] ?? null;
        $isFromMe = !empty($p['is_from_me'])
            || !empty($p['fromMe'])
            || !empty($p['key']['fromMe'])
            || ($ownPhone && $fromJid && str_starts_with((string)$fromJid, $ownPhone))
            || ($deviceId && $fromJid && $deviceId === $fromJid);

        Log::channel('webhook')->debug('GoWA from_me detection', [
            'is_from_me_field' => $p['is_from_me'] ?? null,
            'fromMe_field'     => $p['fromMe'] ?? null,
            'key_fromMe'       => $p['key']['fromMe'] ?? null,
            'from_jid'         => $fromJid,
            'device_id'        => $deviceId,
            'detected_from_me' => $isFromMe,
        ]);

        if ($isFromMe) {
            $this->handlePhoneOutboundMessage($p, $deviceId, $ownPhone);
            return;
        }

        // ── Extract core identifiers ───────────────────────────────────
        $waMessageId = $p['id']   ?? null;
        $from        = $p['from'] ?? null;

        // chat_id is the critical field:
        //   • Individual DM  → "917xxx@s.whatsapp.net"  (same as `from`)
        //   • Group message  → "120363123456789@g.us"   (the group JID)
        $chatId    = $p['chat_id'] ?? $from;
        $timestamp = $p['timestamp'] ?? time();

        if (!$waMessageId || !$from) {
            Log::channel('webhook')->warning('GoWA: missing id or from in payload');
            return;
        }

        // DEBUG: log raw payload unconditionally, before the duplicate/two-phase
        // guard below can short-circuit and return early. Without this, any
        // webhook that gets dropped as a "duplicate" never has its payload
        // recorded anywhere, making it impossible to see what content (e.g.
        // media) was actually dropped.
        Log::channel('webhook')->debug('GoWA raw payload (pre-dedup)', [
            'whatsapp_id' => $waMessageId,
            'keys'        => array_keys($p),
            'payload'     => $p,
        ]);

        // ── Ignore WhatsApp Channels / Newsletters ────────────────────
        // Channel JIDs arrive as 120363XXXXXXXXX@newsletter.
        // Group JIDs also start with 120363 but end in @g.us — do NOT skip those.
        $rawFrom = (string)($p['from'] ?? '');
        $rawChatId = (string)($p['chat_id'] ?? $rawFrom);
        $isNewsletterFrom   = str_starts_with(preg_replace('/@.*$/', '', $rawFrom), '120363')
            && !str_contains($rawFrom, '@g.us');
        $isNewsletterChatId = str_contains($rawChatId, '@newsletter');
        if ($isNewsletterFrom || $isNewsletterChatId) {
            Log::channel('webhook')->info('GoWA: skipping WhatsApp Channel/Newsletter message', [
                'from'    => $rawFrom,
                'chat_id' => $rawChatId,
            ]);
            return;
        }

        // ── Duplicate / two-phase delivery guard ─────────────────────
        // GoWA sometimes fires two webhooks for the same message:
        //   Phase 1: stub with only {id, from, chat_id, timestamp} — no body/media
        //   Phase 2: same id with full {body, image/document/video, from_name, …}
        //
        // Strategy:
        //   • If the stored message already has content (body or media_url) and is
        //     NOT an empty stub or dummy notification placeholder → true duplicate, ignore.
        //   • If the stored message is an empty stub or dummy placeholder → this is Phase 2;
        //     patch it with the real content and continue so media and text are saved.
        $existingMessage = Message::where('whatsapp_id', $waMessageId)->first();
        if ($existingMessage) {
            $isStub = empty($existingMessage->media_id)
                && empty($existingMessage->media_url)
                && (
                    trim((string) $existingMessage->body) === ''
                    || str_starts_with((string) $existingMessage->body, 'Notification from ')
                    || str_starts_with((string) $existingMessage->body, '📋 [')
                    || !empty($existingMessage->meta_json['is_business_notification'])
                );

            if (!$isStub) {
                Log::channel('webhook')->debug('GoWA: duplicate message ignored', [
                    'whatsapp_id' => $waMessageId,
                ]);
                return;
            }

            // Phase-2 content ping — parse & patch the empty stub
            Log::channel('webhook')->debug('GoWA: Phase-2 content ping, patching stub message', [
                'whatsapp_id' => $waMessageId,
                'message_id'  => $existingMessage->id,
            ]);

            [$type2, $body2, $mediaPath2, $meta2] = $this->parsePayload($p);

            // Only update fields that are actually populated in this payload
            $patch = [];
            if ($type2 !== 'text' || $body2 !== '')    $patch['type']     = $type2;
            if ($body2 !== '' || str_starts_with((string) $existingMessage->body, 'Notification from ')) {
                $patch['body'] = $body2;
            }
            if ($mediaPath2 !== null)                    $patch['media_id'] = $mediaPath2;

            // ── Resolve reply/quote context ──────────────────────────
            // parsePayload() puts the stanzaId of a quoted message into
            // meta2['quoted_wa_id']. This must be resolved to a local
            // quoted_message_id here too — otherwise a reply that only
            // shows up on the Phase-2 payload (common for DMs) never gets
            // its quoted bubble linked and renders as a plain message.
            if (!empty($meta2['quoted_wa_id'])) {
                $quotedMsg2 = \App\Models\Message::where('whatsapp_id', $meta2['quoted_wa_id'])->first();
                if ($quotedMsg2) {
                    $patch['quoted_message_id'] = $quotedMsg2->id;
                }
                unset($meta2['quoted_wa_id']);
            }

            if (!empty($meta2) || !empty($existingMessage->meta_json['is_business_notification'])) {
                $cleanMeta = $existingMessage->meta_json ?? [];
                unset($cleanMeta['is_business_notification'], $cleanMeta['business_sender']);
                $patch['meta_json'] = array_merge($cleanMeta, $meta2);
            }

            // FIX: Phase-1 group stubs often arrive without from_name (sender name).
            // If the stub was saved with a blank group_sender_name, patch it now
            // from Phase-2 so the sender attribution shows in the chat UI.
            $senderName2 = $p['sender_display_name']
                ?? $p['from_name'] ?? $p['pushname'] ?? $p['push_name']
                ?? $p['notify'] ?? $p['sender_name'] ?? $p['display_name']
                ?? $p['verifiedName'] ?? $p['verified_name'] ?? $p['business_name'] ?? $p['notifyName']
                ?? (is_array($p['sender'] ?? null) ? ($p['sender']['name'] ?? $p['sender']['pushname'] ?? null) : null)
                ?? (is_array($p['participant_details'] ?? null) ? ($p['participant_details']['name'] ?? null) : null)
                ?? null;
            $senderName2 = ($senderName2 !== null && trim((string)$senderName2) !== '')
                ? trim((string)$senderName2) : null;

            $senderPhone2 = preg_replace('/@.*$/', '', $from);

            // Patch group_sender_phone if the stub was saved without it
            if ($senderPhone2 && empty($existingMessage->group_sender_phone)) {
                $patch['group_sender_phone'] = $senderPhone2;
            }
            // Patch group_sender_name if Phase-2 now has the name and the stub didn't
            if ($senderName2 && empty($existingMessage->group_sender_name)) {
                $patch['group_sender_name'] = $senderName2;
            }

            if (!$existingMessage->is_approved_for_team) {
                $conv = $existingMessage->conversation;
                if ($conv && (!empty($conv->claimed_by) || $conv->assignedUsers()->exists() || $conv->tickets()->whereIn('status', ['open', 'in_progress', 'pending'])->exists())) {
                    $patch['is_approved_for_team'] = true;
                }
            }

            if (!empty($patch)) {
                $existingMessage->update($patch);
            }

            // Patch contact name if Phase 1 saved only the phone number
            if ($senderName2) {
                $this->upsertContact($senderPhone2, $senderName2);
            }

            // Trigger media download if this phase brought a media path
            if ($mediaPath2 && in_array($type2, ['image', 'video', 'audio', 'document', 'sticker', 'voice'])) {
                try {
                    $this->fetchAndStoreMedia($existingMessage->fresh(), $mediaPath2, $type2);
                } catch (\Throwable $e) {
                    Log::channel('webhook')->error('Phase-2 media storage failed', [
                        'message_id' => $existingMessage->id,
                        'error'      => $e->getMessage(),
                    ]);
                }
            }

            // Re-broadcast so the UI refreshes with the real content.
            // CRITICAL: bust the message cache first so Livewire re-renders
            // with fresh DB data instead of the stale Phase-1 empty stub.
            try {
                \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $existingMessage->conversation_id);
                // Also bust the per-user message caches for ALL users who might
                // have this conversation open (we don't know which user, so bust
                // the conversation-level cache and let per-user caches expire naturally).
                // The key pattern is: msgs_{userId}_conv_{convId}
                // We bust via the conversation cache which is the shared lock.
                $this->bustAdminConvListCaches();
            } catch (\Throwable $e) {
                Log::channel('webhook')->warning('Phase-2 cache bust failed', ['error' => $e->getMessage()]);
            }

            try {
                event(new \App\Events\MessageReceived($existingMessage->fresh()));
            } catch (\Exception $e) {
                Log::channel('webhook')->error('Phase-2 broadcast failed', ['error' => $e->getMessage()]);
            }

            return;
        }

        // ── Detect group vs individual ─────────────────────────────────
        $isGroup  = str_contains((string) $chatId, '@g.us');
        $groupJid = $isGroup ? $chatId : null;

        // Log full payload so we can see exactly what field names GoWA sends
        Log::channel('webhook')->info($isGroup ? 'GoWA GROUP payload' : 'GoWA DM payload', [
            'chat_id' => $chatId,
            'keys'    => array_keys($p),
            'payload' => $p,
        ]);

        // ── Extract sender (the individual who typed the message) ──────
        // For a DM: `from` is the contact.
        // For a group: `from` is the individual member who sent the message.
        $senderPhone = preg_replace('/@.*$/', '', $from);

        // GoWA delivers the sender name in several possible fields.
        $senderName = $p['sender_display_name']    // GoWA company/business verified sender name (e.g. Amazon, Zepto, JioMart)
            ?? $p['from_name']                     // GoWA confirmed field
            ?? $p['pushname']                      // GoWA v7 flat field
            ?? $p['push_name']
            ?? $p['notify']
            ?? $p['sender_name']
            ?? $p['display_name']                  // FIX: additional GoWA field variants
            ?? $p['verifiedName']                  // FIX: WhatsApp Business verified name
            ?? $p['verified_name']
            ?? $p['business_name']
            ?? $p['notifyName']                    // FIX: another common variant
            ?? (is_array($p['sender'] ?? null) ? ($p['sender']['name'] ?? $p['sender']['pushname'] ?? null) : null)
            ?? (is_array($p['participant_details'] ?? null) ? ($p['participant_details']['name'] ?? null) : null)
            ?? null;
        // Strip empty strings — treat them the same as missing
        $senderName = ($senderName !== null && trim((string)$senderName) !== '') ? trim((string)$senderName) : null;

        // ── Extract group name ─────────────────────────────────────────
        // GoWA includes the group subject in several possible fields.
        $groupName = null;
        if ($isGroup) {
            $groupName = $p['group_name']
                ?? $p['group_subject']
                ?? $p['subject']
                ?? (is_array($p['group'] ?? null) ? ($p['group']['name'] ?? $p['group']['subject'] ?? null) : null)
                ?? null;

            // If GoWA didn't include the name in the payload, fetch it via
            // /group/info. Only cache successes — never cache null, so a failed
            // lookup is retried on the next message instead of being stuck for 6h.
            if (!$groupName && $chatId) {
                $cacheKey = 'gowa_group_name_' . md5($chatId);
                $cached   = Cache::get($cacheKey);
                if ($cached) {
                    $groupName = $cached;
                } else {
                    try {
                        $info    = app(WhatsAppService::class)->forPhone($ownPhone)->getGroupInfo($chatId);
                        $entry   = $info['results'] ?? $info['data'] ?? $info;
                        $fetched = $entry['Name']
                            ?? $entry['subject']
                            ?? $entry['name']
                            ?? $entry['title']
                            ?? null;
                        if ($fetched) {
                            $groupName = $fetched;
                            Cache::put($cacheKey, $groupName, now()->addHours(6));
                        } else {
                            Log::channel('webhook')->warning('GoWA getGroupInfo returned no name', [
                                'group_jid' => $chatId,
                                'response'  => $info,
                            ]);
                        }
                    } catch (\Throwable $e) {
                        Log::channel('webhook')->warning('Could not fetch group name from GoWA', [
                            'group_jid' => $chatId,
                            'error'     => $e->getMessage(),
                        ]);
                    }
                }
            }
        }

        // ── Parse message content ──────────────────────────────────────
        [$type, $body, $mediaLocalPath, $metaJson] = $this->parsePayload($p);

        // ── Skip empty protocol / system packets in groups ───────────────
        // WhatsApp groups never have empty text messages or business templates.
        // Packets with no body, no media, and no content are group membership/
        // protocol notifications (e.g. participant join/leave, ephemeral sync)
        // that do not represent chat messages.
        if ($isGroup && trim((string)$body) === '' && $mediaLocalPath === null && $type === 'text' && empty($metaJson)) {
            Log::channel('webhook')->info('GoWA: skipping empty group protocol/system packet (no message content)', [
                'whatsapp_id' => $waMessageId,
                'chat_id'     => $chatId,
                'from'        => $from,
                'from_name'   => $senderName,
            ]);
            return;
        }

        // ── Business / Brand Message handling for Individual DMs ─────────
        // For individual chats from verified businesses (BookMyShow, Lenskart, JioMart, etc.),
        // if GoWA delivers a stub with no body or media, keep the body empty as-is.
        if (!$isGroup && trim((string)$body) === '' && $mediaLocalPath === null) {
            $brand = $senderName
                ?? ($p['sender_display_name'] ?? null)
                ?? ($p['verifiedName'] ?? null)
                ?? ($p['verified_name'] ?? null)
                ?? ($p['business_name'] ?? null)
                ?? null;

            if ($brand) {
                $metaJson['is_business_notification'] = true;
                $metaJson['business_sender'] = $brand;
            }
        }

        // ── Persist (atomic transaction) ───────────────────────────────
        try {
            $message = DB::transaction(function () use (
                $senderPhone,
                $senderName,
                $body,
                $waMessageId,
                $type,
                $mediaLocalPath,
                $metaJson,
                $isGroup,
                $groupJid,
                $groupName,
                $timestamp,
                $ownPhone
            ) {
                if ($isGroup) {
                    return $this->persistGroupMessage(
                        $senderPhone,
                        $senderName,
                        $body,
                        $waMessageId,
                        $type,
                        $mediaLocalPath,
                        $metaJson,
                        $groupJid,
                        $groupName,
                        $ownPhone
                    );
                } else {
                    return $this->persistIndividualMessage(
                        $senderPhone,
                        $senderName,
                        $body,
                        $waMessageId,
                        $type,
                        $mediaLocalPath,
                        $metaJson,
                        $ownPhone
                    );
                }
            });
        } catch (\Illuminate\Database\QueryException $e) {
            // Race condition: two near-simultaneous GoWA webhooks for the same
            // whatsapp_id both passed the "does it exist" check before either
            // insert committed. The loser hits our unique constraint here.
            // Instead of losing this payload's content, patch the winner's row.
            if ($e->getCode() === '23000' && str_contains($e->getMessage(), 'whatsapp_id')) {
                Log::channel('webhook')->warning('GoWA: race condition on whatsapp_id insert, patching existing row', [
                    'whatsapp_id' => $waMessageId,
                ]);

                $existingMessage = Message::where('whatsapp_id', $waMessageId)->first();
                if (!$existingMessage) {
                    Log::channel('webhook')->error('GoWA: race condition but existing row not found', [
                        'whatsapp_id' => $waMessageId,
                    ]);
                    return;
                }

                $hasContent = ($existingMessage->media_url !== null)
                    || (trim((string) $existingMessage->body) !== '');

                if (!$hasContent) {
                    $patch = [];
                    if ($type !== 'text' || $body !== '')  $patch['type']     = $type;
                    if ($body !== '')                        $patch['body']     = $body;
                    if ($mediaLocalPath !== null)             $patch['media_id'] = $mediaLocalPath;

                    // ── Resolve reply/quote context ──────────────────────────
                    // Same gap as the Phase-2 stub patch above: without this, a
                    // reply that loses the insert race never gets quoted_message_id
                    // set and renders as a plain message.
                    if (!empty($metaJson['quoted_wa_id'])) {
                        $quotedMsgRace = \App\Models\Message::where('whatsapp_id', $metaJson['quoted_wa_id'])->first();
                        if ($quotedMsgRace) {
                            $patch['quoted_message_id'] = $quotedMsgRace->id;
                        }
                        unset($metaJson['quoted_wa_id']);
                    }

                    if (!empty($metaJson))                    $patch['meta_json'] = $metaJson;

                    if ($senderName && empty($existingMessage->group_sender_name)) {
                        $patch['group_sender_name'] = $senderName;
                    }

                    if (!$existingMessage->is_approved_for_team) {
                        $conv = $existingMessage->conversation;
                        if ($conv && (!empty($conv->claimed_by) || $conv->assignedUsers()->exists() || $conv->tickets()->whereIn('status', ['open', 'in_progress', 'pending'])->exists())) {
                            $patch['is_approved_for_team'] = true;
                        }
                    }

                    if (!empty($patch)) {
                        $existingMessage->update($patch);
                        Log::channel('webhook')->debug('GoWA: patched race-condition stub', [
                            'message_id' => $existingMessage->id,
                            'patch_keys' => array_keys($patch),
                        ]);
                    }

                    if ($mediaLocalPath && in_array($type, ['image', 'video', 'audio', 'document', 'sticker', 'voice'])) {
                        try {
                            $this->fetchAndStoreMedia($existingMessage->fresh(), $mediaLocalPath, $type);
                        } catch (\Throwable $mediaEx) {
                            Log::channel('webhook')->error('Race-condition media storage failed', [
                                'message_id' => $existingMessage->id,
                                'error'      => $mediaEx->getMessage(),
                            ]);
                        }
                    }

                    try {
                        \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $existingMessage->conversation_id);
                        $this->bustAdminConvListCaches();
                    } catch (\Throwable $cacheEx) {
                    }

                    try {
                        event(new \App\Events\MessageReceived($existingMessage->fresh()));
                    } catch (\Exception $broadcastEx) {
                        Log::channel('webhook')->error('Race-condition broadcast failed', ['error' => $broadcastEx->getMessage()]);
                    }
                }

                return;
            }

            // Not a whatsapp_id race — rethrow so the outer handler logs it as before.
            throw $e;
        }

        Log::channel('webhook')->debug('Incoming message stored', [
            'message_id'  => $message->id,
            'whatsapp_id' => $waMessageId,
            'type'        => $type,
            'phone'       => $senderPhone,
            'is_group'    => $isGroup,
            'group_jid'   => $groupJid,
            'group_name'  => $groupName,
        ]);

        // ── Download media asynchronously ──────────────────────────────
        if ($mediaLocalPath && in_array($type, ['image', 'video', 'audio', 'document', 'sticker', 'voice'])) {
            try {
                $this->fetchAndStoreMedia($message, $mediaLocalPath, $type);
            } catch (\Throwable $e) {
                Log::channel('webhook')->error('Media storage failed', [
                    'message_id' => $message->id,
                    'error'      => $e->getMessage(),
                ]);
            }
        }

        // ── Broadcast real-time event ──────────────────────────────────
        // Bust the per-conversation message cache BEFORE broadcasting so that
        // when Livewire re-renders in response to the Echo event it reads
        // fresh data from the DB instead of the 3-second stale cache.
        try {
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $message->conversation_id);
        } catch (\Throwable $e) {
        }

        // Bust the Super Admin / Admin sidebar caches so the conversation list
        // updates instantly when the Echo event triggers their Livewire re-render.
        // Without this, admins wait up to 15 s for the conv_list cache to expire.
        $this->bustAdminConvListCaches();

         try {
            event(new \App\Events\MessageReceived($message->fresh()));
        } catch (\Exception $e) {
            Log::channel('webhook')->error('MessageReceived broadcast failed', [
                'error' => $e->getMessage(),
            ]);
        }

        // ── Notify assigned team members ───────────────────────────────
        try {
            app(\App\Services\NotificationService::class)->notifyNewClientMessage($message);
        } catch (\Exception $e) {
            Log::channel('webhook')->error('Notification service failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /* ─────────────────────────────────────────────────────────────
     |  Handle a message WE sent from the phone (is_from_me = true)
     |
     |  These are synced into the CRM so the conversation history
     |  stays complete. They render as outbound green bubbles with
     |  a "📱 Phone" label so agents can distinguish them from
     |  messages sent via the CRM.
     |──────────────────────────────────────────────────────────── */
    private function handlePhoneOutboundMessage(array $p, ?string $deviceId = null, ?string $resolvedOwnPhone = null): void
    {
        $waMessageId = $p['id']   ?? null;
        $from        = $p['from'] ?? $deviceId;   // our own JID
        $chatId      = $p['chat_id'] ?? $from;

        if (!$waMessageId || !$chatId) {
            Log::channel('webhook')->warning('GoWA phone-outbound: missing id or chat_id');
            return;
        }

        // ── Duplicate / two-phase delivery guard ─────────────────────
        // GoWA fires two webhooks for phone-sent messages too:
        //   Phase 1: stub with only {id, from, chat_id, timestamp} — no body/media
        //   Phase 2: same id with full {body, image/document/video, …}
        //
        // BUG THIS FIXES: this method used to just check existence and bail
        // out on Phase 2, which left the Phase-1 stub (empty body, type='text')
        // in the DB forever. An empty-body text message then displayed as
        // "📎 Attachment" in the conversation list (see inbox.blade.php's
        // type-label fallback) and showed nothing in the open conversation —
        // exactly the "first message not showing" symptom. We now patch the
        // stub with the real content instead of dropping Phase 2, mirroring
        // the logic already used for received (non-phone) messages above.
        $existingMessage = Message::where('whatsapp_id', $waMessageId)->first();
        if ($existingMessage) {
            $hasContent = ($existingMessage->media_url !== null)
                || (trim((string) $existingMessage->body) !== '');

            if ($hasContent) {
                Log::channel('webhook')->info('GoWA phone-outbound: duplicate skipped', [
                    'whatsapp_id' => $waMessageId,
                ]);
                return;
            }

            // Phase-2 content ping — parse & patch the empty stub
            Log::channel('webhook')->debug('GoWA phone-outbound: Phase-2 content ping, patching stub message', [
                'whatsapp_id' => $waMessageId,
                'message_id'  => $existingMessage->id,
            ]);

            [$type2, $body2, $mediaPath2, $meta2] = $this->parsePayload($p);

            // Preserve the from_phone flag set when the stub was first created
            $meta2['from_phone'] = true;

            $patch = [];
            if ($type2 !== 'text' || $body2 !== '')    $patch['type']     = $type2;
            if ($body2 !== '')                           $patch['body']     = $body2;
            if ($mediaPath2 !== null)                    $patch['media_id'] = $mediaPath2;

            // ── Resolve reply/quote context (phone-outbound Phase 2) ──
            if (!empty($meta2['quoted_wa_id'])) {
                $quotedMsg2 = \App\Models\Message::where('whatsapp_id', $meta2['quoted_wa_id'])->first();
                if ($quotedMsg2) {
                    $patch['quoted_message_id'] = $quotedMsg2->id;
                }
                unset($meta2['quoted_wa_id']);
            }

            if (!empty($meta2))                          $patch['meta_json'] = array_merge($existingMessage->meta_json ?? [], $meta2);

            if (!$existingMessage->is_approved_for_team) {
                $conv = $existingMessage->conversation;
                if ($conv && (!empty($conv->claimed_by) || $conv->assignedUsers()->exists() || $conv->tickets()->whereIn('status', ['open', 'in_progress', 'pending'])->exists())) {
                    $patch['is_approved_for_team'] = true;
                }
            }

            if (!empty($patch)) {
                $existingMessage->update($patch);
            }

            // Trigger media download if this phase brought a media path
            if ($mediaPath2 && in_array($type2, ['image', 'video', 'audio', 'document', 'sticker', 'voice'])) {
                try {
                    $this->fetchAndStoreMedia($existingMessage->fresh(), $mediaPath2, $type2);
                } catch (\Throwable $e) {
                    Log::channel('webhook')->error('Phone-outbound Phase-2 media storage failed', [
                        'message_id' => $existingMessage->id,
                        'error'      => $e->getMessage(),
                    ]);
                }
            }

            // Re-broadcast so the UI refreshes with the real content.
            try {
                \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $existingMessage->conversation_id);
                $this->bustAdminConvListCaches();
            } catch (\Throwable $e) {
                Log::channel('webhook')->warning('Phone-outbound Phase-2 cache bust failed', ['error' => $e->getMessage()]);
            }

            try {
                event(new \App\Events\MessageReceived($existingMessage->fresh()));
            } catch (\Exception $e) {
                Log::channel('webhook')->error('Phone-outbound Phase-2 broadcast failed', ['error' => $e->getMessage()]);
            }

            return;
        }

        // Skip newsletters / channels only — group JIDs (@g.us) also start
        // with 120363 but must NOT be filtered out.
        $rawChatId = (string) $chatId;
        if (
            str_contains($rawChatId, '@newsletter') ||
            (str_starts_with(preg_replace('/@.*$/', '', $rawChatId), '120363')
                && !str_contains($rawChatId, '@g.us'))
        ) {
            return;
        }

        $isGroup  = str_contains($rawChatId, '@g.us');
        $groupJid = $isGroup ? $rawChatId : null;

        // For DMs the recipient is the chat_id. For groups it's the group JID.
        $recipientPhone = $isGroup ? null : preg_replace('/@.*$/', '', $rawChatId);

        // Group name from payload, or fetch from GoWA
        $groupName = null;
        if ($isGroup) {
            $groupName = $p['group_name'] ?? $p['group_subject'] ?? $p['subject'] ?? null;
            if (!$groupName) {
                $cacheKey = 'gowa_group_name_' . md5($rawChatId);
                $groupName = Cache::get($cacheKey);
                if (!$groupName) {
                    try {
                        $info      = app(WhatsAppService::class)->getGroupInfo($rawChatId);
                        $entry     = $info['results'] ?? $info['data'] ?? $info;
                        $fetched   = $entry['Name'] ?? $entry['subject'] ?? $entry['name'] ?? null;
                        if ($fetched) {
                            $groupName = $fetched;
                            Cache::put($cacheKey, $groupName, now()->addHours(6));
                        }
                    } catch (\Throwable $e) {
                        Log::channel('webhook')->warning('Phone-outbound: could not fetch group name', [
                            'group_jid' => $rawChatId,
                            'error'     => $e->getMessage(),
                        ]);
                    }
                }
            }
        }

        [$type, $body, $mediaLocalPath, $metaJson] = $this->parsePayload($p);

        // Mark as sent from phone so the UI renders it as an outbound bubble
        // with a "📱 Sent from phone" label
        $metaJson['from_phone'] = true;

        $connectedPhone = $resolvedOwnPhone;

        if (!$connectedPhone) {
            $sessionId = $p['session_id'] ?? null;
            if ($sessionId) {
                $connectedPhone = \App\Models\WhatsAppDevice::where('device_id', $sessionId)->value('phone_number');
            }
        }
        if (!$connectedPhone && $deviceId && !str_contains((string)$deviceId, '@')) {
            $connectedPhone = \App\Models\WhatsAppDevice::where('device_id', $deviceId)->value('phone_number');
        }
        if (!$connectedPhone && $deviceId && str_contains((string)$deviceId, '@')) {
            $parsed = preg_replace('/[@:].*$/', '', (string)$deviceId);
            $devByPhone = \App\Models\WhatsAppDevice::where('phone_number', $parsed)->first();
            if ($devByPhone) {
                $connectedPhone = $devByPhone->phone_number;
            } elseif (preg_match('/^\d{7,20}$/', $parsed)) {
                $connectedPhone = $parsed;
            }
        }
        if (!$connectedPhone && $from) {
            $connectedPhone = preg_replace('/[@:].*$/', '', (string)$from);
        }
        $connectedPhone = $connectedPhone ?: \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE');

        $matchedExistingCrm = false;
        $message = DB::transaction(function () use (
            $recipientPhone,
            $body,
            $waMessageId,
            $type,
            $mediaLocalPath,
            $metaJson,
            $isGroup,
            $groupJid,
            $groupName,
            $from,
            $connectedPhone,
            &$matchedExistingCrm
        ) {
            if ($isGroup) {
                // ── Group conversation (canonical lookup/create — reopens if Closed) ──
                $conversation = Conversation::findOrCreateGroup(
                    groupJid: $groupJid,
                    connectedPhone: $connectedPhone,
                    groupName: $groupName,
                    fallbackContactId: null,
                    reopenIfClosed: true
                );

                if (empty($conversation->avatar_url)) {
                    \App\Jobs\ResolveGroupAvatarJob::dispatchAfterResponse($conversation->id, $groupJid);
                }
            } else {
                // ── Individual (DM) conversation (reopens if Closed) ──
                $contact = $this->upsertContact($recipientPhone, null);

                $conversation = Conversation::findOrCreateIndividual(
                    contactId: $contact->id,
                    connectedPhone: $connectedPhone,
                    reopenIfClosed: true
                );
            }

            // Race guard: if a CRM user just sent this exact message seconds ago and
            // GoWA's webhook arrived before terminating() wrote whatsapp_id, link the
            // CRM message instead of creating a duplicate "Sent from phone" row.
            $pendingCrmMatch = Message::where('conversation_id', $conversation->id)
                ->whereNotNull('sender_id')
                ->where('is_internal', false)
                ->whereNull('whatsapp_id')
                ->where('created_at', '>=', now()->subSeconds(25))
                ->when(
                    $type === 'text' && trim((string) $body) !== '',
                    fn ($q) => $q->where('type', 'text')->where('body', $body),
                    fn ($q) => $q->where('type', $type)
                )
                ->orderBy('id')
                ->first();

            if ($pendingCrmMatch) {
                $pendingCrmMatch->update([
                    'whatsapp_id' => $waMessageId,
                    'status'      => $pendingCrmMatch->status === 'sending' ? 'sent' : $pendingCrmMatch->status,
                ]);
                $matchedExistingCrm = true;
                return $pendingCrmMatch;
            }

            // sender_id = null, but meta_json['from_phone'] = true tells the
            // model and UI this is an outbound phone-sent message.
            // Does NOT increment unread_count.
            $quotedMessageId = null;
            if (!empty($metaJson['quoted_wa_id'])) {
                $quotedMsg = \App\Models\Message::where('whatsapp_id', $metaJson['quoted_wa_id'])->first();
                if ($quotedMsg) {
                    $quotedMessageId = $quotedMsg->id;
                }
                unset($metaJson['quoted_wa_id']);
            }

            $isAssignedConversation = !empty($conversation->claimed_by)
                || $conversation->assignedUsers()->exists()
                || $conversation->tickets()->whereIn('status', ['open', 'in_progress', 'pending'])->exists();
            $isApprovedForTeam = $isAssignedConversation || (\App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false');

            $message = Message::create([
                'conversation_id'  => $conversation->id,
                'sender_id'        => null,
                'body'             => $body,
                'whatsapp_id'      => $waMessageId,
                'type'             => $type,
                'media_id'         => $mediaLocalPath,
                'meta_json'        => $metaJson,
                'is_internal'      => false,
                'status'           => 'sent',
                'webhook_event_id' => $waMessageId,
                'quoted_message_id' => $quotedMessageId,
                'is_approved_for_team' => $isApprovedForTeam,
                'created_at'       => now(),
            ]);

            $conversation->touch();

            return $message;
        });

        if (!$message || $matchedExistingCrm) return;

        Log::channel('webhook')->debug('Phone-outbound message synced to CRM', [
            'message_id'  => $message->id,
            'whatsapp_id' => $waMessageId,
            'type'        => $type,
            'chat_id'     => $isGroup ? $groupJid : $recipientPhone,
        ]);

        // Download media if any
        if ($mediaLocalPath && in_array($type, ['image', 'video', 'audio', 'document', 'sticker', 'voice'])) {
            try {
                $this->fetchAndStoreMedia($message, $mediaLocalPath, $type);
            } catch (\Throwable $e) {
                Log::channel('webhook')->error('Phone-outbound media storage failed', [
                    'message_id' => $message->id,
                    'error'      => $e->getMessage(),
                ]);
            }
        }

        // Broadcast so the open Inbox updates in real-time
        try {
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $message->conversation_id);
        } catch (\Throwable $e) {
        }

        // Bust the Super Admin / Admin sidebar caches so the conversation list
        // updates instantly when the Echo event triggers their Livewire re-render.
        $this->bustAdminConvListCaches();

        try {
            event(new \App\Events\MessageSent($message));
        } catch (\Exception $e) {
            Log::channel('webhook')->error('Phone-outbound broadcast failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /* ─────────────────────────────────────────────────────────────
     |  Persist an INDIVIDUAL (one-on-one) message
     |──────────────────────────────────────────────────────────── */
    private function persistIndividualMessage(
        string  $phone,
        ?string $name,
        string  $body,
        string  $waMessageId,
        string  $type,
        ?string $mediaLocalPath,
        array   $metaJson,
        ?string $connectedPhone = null
    ): Message {
        // Create or update the contact
        $contact = $this->upsertContact($phone, $name);

        // Find or create the canonical individual conversation for this contact + connected phone.
        // Reopens Closed DMs and adopts NULL connected_phone rows instead of duplicating.
        $conversation = Conversation::findOrCreateIndividual(
            contactId: $contact->id,
            connectedPhone: $connectedPhone,
            reopenIfClosed: true
        );

        return $this->createMessage($conversation, $waMessageId, $body, $type, $mediaLocalPath, $metaJson);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Persist a GROUP message
     |──────────────────────────────────────────────────────────── */
    private function persistGroupMessage(
        string  $senderPhone,
        ?string $senderName,
        string  $body,
        string  $waMessageId,
        string  $type,
        ?string $mediaLocalPath,
        array   $metaJson,
        string  $groupJid,
        ?string $groupName,
        ?string $connectedPhone = null
    ): Message {
        // Also upsert the sender as an individual contact (for reference / linking).
        $senderContact = $this->upsertContact($senderPhone, $senderName);

        // Find or create the canonical conversation keyed on group_jid + connected_phone.
        // Reopens Closed groups and adopts NULL connected_phone rows instead of duplicating.
        $conversation = Conversation::findOrCreateGroup(
            groupJid: $groupJid,
            connectedPhone: $connectedPhone,
            groupName: $groupName,
            fallbackContactId: $senderContact->id,
            reopenIfClosed: true
        );

        if (empty($conversation->avatar_url) && $groupJid) {
            \App\Jobs\ResolveGroupAvatarJob::dispatchAfterResponse($conversation->id, $groupJid);
        }

        $quotedMessageId = null;
        if (!empty($metaJson['quoted_wa_id'])) {
            $quotedMsg = \App\Models\Message::where('whatsapp_id', $metaJson['quoted_wa_id'])->first();
            if ($quotedMsg) {
                $quotedMessageId = $quotedMsg->id;
            }
            unset($metaJson['quoted_wa_id']);
        }

        $isAssignedConversation = !empty($conversation->claimed_by)
            || $conversation->assignedUsers()->exists()
            || $conversation->tickets()->whereIn('status', ['open', 'in_progress', 'pending'])->exists();
        $isApprovedForTeam = $isAssignedConversation || (\App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false');

        // Create the message and record individual sender attribution
        $message = Message::create([
            'conversation_id'   => $conversation->id,
            'sender_id'         => null,   // NULL = inbound from customer / group member
            'body'              => $body,
            'whatsapp_id'       => $waMessageId,
            'type'              => $type,
            'media_id'          => $mediaLocalPath,
            'meta_json'         => $metaJson,
            'is_internal'       => false,
            'status'            => 'received', // inbound group message — no tick shown
            'webhook_event_id'  => $waMessageId,
            'quoted_message_id' => $quotedMessageId,
            'group_sender_phone' => $senderPhone,
            'group_sender_name'  => $senderName,
            'is_approved_for_team' => $isApprovedForTeam,
            'created_at'        => now(),
        ]);

        $conversation->touch();
        $conversation->increment('unread_count');
        return $message;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Contact upsert helper
     |
     |  Fast path: use the name from the webhook payload if present.
     |  If no name is available, save the contact immediately with the
     |  phone number as a placeholder and dispatch a background job to
     |  resolve the real name via getUserInfo / getBusinessProfile.
     |  This keeps the webhook handler non-blocking.
     |──────────────────────────────────────────────────────────── */
    private function upsertContact(string $phone, ?string $name): Contact
    {
        $cleanName = ($name && trim($name) !== '') ? trim($name) : null;
        if ($cleanName && strcasecmp($cleanName, 'Our WhatsApp') === 0) {
            $cleanName = null;
        }

        $existing = Contact::where('phone', $phone)->first();

        if ($existing) {
            $storedName = $existing->getRawOriginal('name');
            $digitsOnly = preg_replace('/[^0-9]/', '', $storedName ?? '');
            $nameIsPlaceholder = empty($storedName)
                || $storedName === 'Unknown'
                || strcasecmp((string)$storedName, 'Our WhatsApp') === 0
                || $storedName === $phone
                || (ctype_digit($digitsOnly ?: '_') && strlen($digitsOnly) >= 7);

            // Update immediately if the webhook gave us a real name
            if ($cleanName && ($nameIsPlaceholder || strcasecmp((string)$storedName, 'Our WhatsApp') === 0)) {
                $existing->name = $cleanName;
                $existing->save();
            }

            // If placeholder name OR missing/stale avatar, resolve in background after response
            $needsAvatar = empty($existing->avatar_url)
                || empty($existing->avatar_fetched_at)
                || str_contains($existing->avatar_url, 'pps.whatsapp.net');

            if ($nameIsPlaceholder || $needsAvatar) {
                \App\Jobs\ResolveContactNameJob::dispatchAfterResponse($existing->id, $phone);
            }

            return $existing;
        }

        // New contact — create instantly, resolve name and avatar in background after response
        $contact = Contact::create([
            'phone' => $phone,
            'name'  => $cleanName ?? $phone,
        ]);

        \App\Jobs\ResolveContactNameJob::dispatchAfterResponse($contact->id, $phone);

        return $contact;
    }


    /* ─────────────────────────────────────────────────────────────
     |  Message create helper (individual conversations)
     |──────────────────────────────────────────────────────────── */
    private function createMessage(
        Conversation $conversation,
        string       $waMessageId,
        string       $body,
        string       $type,
        ?string      $mediaLocalPath,
        array        $metaJson
    ): Message {
        // ── Resolve reply/quote context ──────────────────────────────
        // FIX: this was previously missing here (unlike persistGroupMessage()
        // and handlePhoneOutboundMessage()), which is why replies inside
        // 1-on-1 DM conversations rendered as plain messages instead of
        // showing the quoted-message preview. parsePayload() already puts
        // the stanzaId of a quoted message into $metaJson['quoted_wa_id'];
        // we resolve it to a local message id here, same as the other paths.
        $quotedMessageId = null;
        if (!empty($metaJson['quoted_wa_id'])) {
            $quotedMsg = \App\Models\Message::where('whatsapp_id', $metaJson['quoted_wa_id'])->first();
            if ($quotedMsg) {
                $quotedMessageId = $quotedMsg->id;
            }
            unset($metaJson['quoted_wa_id']);
        }

        $isAssignedConversation = !empty($conversation->claimed_by)
            || $conversation->assignedUsers()->exists()
            || $conversation->tickets()->whereIn('status', ['open', 'in_progress', 'pending'])->exists();
        $isApprovedForTeam = $isAssignedConversation || (\App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false');

        $message = Message::create([
            'conversation_id'   => $conversation->id,
            'sender_id'         => null,
            'body'              => $body,
            'whatsapp_id'       => $waMessageId,
            'type'              => $type,
            'media_id'          => $mediaLocalPath,
            'meta_json'         => $metaJson,
            'is_internal'       => false,
            'status'            => 'received', // inbound — no tick shown in UI
            'webhook_event_id'  => $waMessageId,
            'quoted_message_id' => $quotedMessageId,
            'is_approved_for_team' => $isApprovedForTeam,
            'created_at'        => now(),
        ]);

        $conversation->touch();
        $conversation->increment('unread_count');

        return $message;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Parse GoWA message payload → [type, body, mediaPath, meta]
     |──────────────────────────────────────────────────────────── */
    private function parsePayload(array $p): array
    {
        $body      = $mediaPath = null;
        $type      = 'text';
        $metaJson  = [];

        if ($this->hasMediaContent($p['image'] ?? null)) {
            $type      = 'image';
            $mediaPath = $this->extractMediaPath($p['image']);
            // GoWA sends caption in several places depending on version/account type:
            //   - top-level 'caption' (most common)
            //   - top-level 'body'    (business/channel messages, some GoWA builds)
            //   - nested inside the image array as image['caption']
            $body = $p['caption']
                ?? $p['body']
                ?? (is_array($p['image']) ? ($p['image']['caption'] ?? null) : null)
                ?? '';
            $metaJson  = [
                'mime_type' => $this->extractMime($p['image'], 'image/jpeg'),
                'caption'   => $body,
                'width'     => $p['image_width']  ?? (is_array($p['image']) ? ($p['image']['width']  ?? null) : null),
                'height'    => $p['image_height'] ?? (is_array($p['image']) ? ($p['image']['height'] ?? null) : null),
            ];
        } elseif ($this->hasMediaContent($p['video'] ?? null)) {
            $type      = 'video';
            $mediaPath = $this->extractMediaPath($p['video']);
            $body = $p['caption']
                ?? $p['body']
                ?? (is_array($p['video']) ? ($p['video']['caption'] ?? null) : null)
                ?? '';
            $metaJson  = [
                'mime_type' => $this->extractMime($p['video'], 'video/mp4'),
                'caption'   => $body,
                'duration'  => $p['video_duration'] ?? (is_array($p['video']) ? ($p['video']['seconds'] ?? null) : null),
            ];
        } elseif ($this->hasMediaContent($p['voice'] ?? null)) {
            $type      = 'audio';
            $mediaPath = $this->extractMediaPath($p['voice']);
            $metaJson  = [
                'mime_type' => $this->extractMime($p['voice'], 'audio/ogg'),
                'voice'     => true,
                'duration'  => $p['voice_duration'] ?? (is_array($p['voice']) ? ($p['voice']['seconds'] ?? null) : null),
            ];
        } elseif ($this->hasMediaContent($p['audio'] ?? null)) {
            $type      = 'audio';
            $mediaPath = $this->extractMediaPath($p['audio']);
            $metaJson  = [
                'mime_type' => $this->extractMime($p['audio'], 'audio/ogg'),
                'duration'  => $p['audio_duration'] ?? (is_array($p['audio']) ? ($p['audio']['seconds'] ?? null) : null),
            ];
        } elseif ($this->hasMediaContent($p['document'] ?? null)) {
            $type      = 'document';
            $mediaPath = $this->extractMediaPath($p['document']);
            $filename  = $p['filename']
                ?? (is_array($p['document']) ? ($p['document']['filename'] ?? null) : null)
                ?? ($mediaPath ? basename($mediaPath) : 'file');
            $body = $p['caption']
                ?? $p['body']
                ?? (is_array($p['document']) ? ($p['document']['caption'] ?? null) : null)
                ?? '';
            $metaJson  = [
                'filename'  => $filename,
                'caption'   => $body,
                'mime_type' => $this->extractMime($p['document'], 'application/octet-stream'),
            ];
        } elseif ($this->hasMediaContent($p['sticker'] ?? null)) {
            $type      = 'sticker';
            $mediaPath = $this->extractMediaPath($p['sticker']);
            $metaJson  = [
                'animated' => $p['animated'] ?? (is_array($p['sticker']) ? ($p['sticker']['is_animated'] ?? false) : false),
            ];
        } elseif ($this->hasLocationContent($p['location'] ?? null)) {
            $type = 'location';
            $loc  = $p['location'];
            $body = ($loc['name'] ?? '') ?: ($loc['address'] ?? 'Location shared');
            $metaJson = [
                'latitude'  => $loc['latitude']  ?? null,
                'longitude' => $loc['longitude'] ?? null,
                'name'      => $loc['name']      ?? null,
                'address'   => $loc['address']   ?? null,
            ];
        } elseif ($this->hasContactContent($rawContact = ($p['contact'] ?? $p['contacts'] ?? $p['contactMessage'] ?? $p['contactsArrayMessage'] ?? ($p['message']['contactMessage'] ?? ($p['message']['contactsArrayMessage'] ?? ($p['vcard'] ?? null)))))) {
            $type = 'contacts';
            $cards = [];

            if (is_string($rawContact)) {
                $parsed = $this->parseVcard($rawContact);
                if ($parsed) {
                    $cards[] = $parsed;
                }
            } elseif (is_array($rawContact)) {
                if (isset($rawContact[0]) && is_array($rawContact[0])) {
                    foreach ($rawContact as $item) {
                        if (is_array($item)) {
                            $parsed = $this->extractContactCard($item);
                            if ($parsed) $cards[] = $parsed;
                        }
                    }
                } elseif (isset($rawContact['contacts']) && is_array($rawContact['contacts'])) {
                    foreach ($rawContact['contacts'] as $item) {
                        if (is_array($item)) {
                            $parsed = $this->extractContactCard($item);
                            if ($parsed) $cards[] = $parsed;
                        }
                    }
                } else {
                    $parsed = $this->extractContactCard($rawContact);
                    if ($parsed) {
                        $cards[] = $parsed;
                    }
                }
            }

            if (empty($cards)) {
                $cards[] = [
                    'name'   => 'Contact',
                    'phones' => [],
                    'emails' => [],
                    'org'    => null,
                ];
            }

            $body     = $cards[0]['name'] ?? 'Contact';
            $metaJson = ['cards' => $cards];
        } elseif ($this->hasPollContent($poll = ($p['poll'] ?? $p['pollCreationMessage'] ?? $p['poll_creation_message'] ?? null))) {
            // ── POLL ─────────────────────────────────────────────────
            // GoWA / WhatsApp variants: poll.name|question, poll.options[]
            // each option may be a string or {name|optionName, votes}.
            $type    = 'poll';
            $question = $poll['name'] ?? $poll['question'] ?? $poll['title'] ?? 'Poll';
            $rawOptions = $poll['options'] ?? $poll['choices'] ?? [];
            $options = [];
            foreach ($rawOptions as $opt) {
                if (is_string($opt)) {
                    $options[] = ['name' => $opt, 'votes' => 0];
                } else {
                    $options[] = [
                        'name'  => $opt['name'] ?? $opt['optionName'] ?? $opt['option'] ?? '',
                        'votes' => (int) ($opt['votes'] ?? $opt['voteCount'] ?? 0),
                    ];
                }
            }
            $body     = $question;
            $metaJson = [
                'poll_id'         => $poll['poll_id'] ?? $p['id'] ?? null,
                'question'        => $question,
                'options'         => $options,
                'voters'          => [],
                'total_votes'     => 0,
                'allow_multiple'  => (bool) ($poll['selectableCount'] ?? $poll['allow_multiple_answers'] ?? false),
            ];
        } elseif ($this->hasButtonsContent($buttons = ($p['buttons'] ?? $p['buttonsMessage'] ?? $p['buttons_message'] ?? $p['templateButtons'] ?? ($p['template']['buttons'] ?? null) ?? ($p['interactive']['action']['buttons'] ?? null) ?? null))) {
            // ── BUTTONS (interactive reply buttons) ────────────────────
            $type      = 'buttons';
            $btnHeader = $p['header'] ?? (is_array($p['buttonsMessage'] ?? null) ? ($p['buttonsMessage']['header'] ?? null) : null) ?? ($p['template']['header'] ?? null) ?? ($p['interactive']['header']['text'] ?? null);
            $btnBody   = $p['body'] ?? $p['caption'] ?? $p['text']
                ?? (is_array($p['buttonsMessage'] ?? null) ? ($p['buttonsMessage']['body'] ?? null) : null)
                ?? ($p['template']['body'] ?? null)
                ?? ($p['interactive']['body']['text'] ?? null)
                ?? '';
            $btnFooter = $p['footer'] ?? (is_array($p['buttonsMessage'] ?? null) ? ($p['buttonsMessage']['footer'] ?? null) : null) ?? ($p['template']['footer'] ?? null) ?? ($p['interactive']['footer']['text'] ?? null);
            $btnList = [];
            $btnItems = isset($buttons['buttons']) && is_array($buttons['buttons']) ? $buttons['buttons'] : $buttons;
            foreach ($btnItems as $btn) {
                if (is_string($btn)) {
                    $btnList[] = ['id' => $btn, 'text' => $btn];
                } else {
                    $bUrl = $btn['url'] ?? $btn['urlButton']['url'] ?? $btn['link'] ?? null;
                    $bPhone = $btn['phone'] ?? $btn['phoneNumber'] ?? $btn['callButton']['phoneNumber'] ?? null;
                    $btnList[] = [
                        'id'    => $btn['id'] ?? $btn['buttonId'] ?? ($btn['reply']['id'] ?? ''),
                        'text'  => $btn['text'] ?? $btn['buttonText']['displayText'] ?? $btn['displayText'] ?? ($btn['reply']['title'] ?? ($btn['buttonText'] ?? '')),
                        'url'   => $bUrl,
                        'phone' => $bPhone,
                    ];
                }
            }
            $body     = $btnBody;
            $metaJson = [
                'header'  => $btnHeader,
                'body'    => $btnBody,
                'footer'  => $btnFooter,
                'buttons' => $btnList,
            ];
        } elseif (!empty($p['template']) || !empty($p['templateMessage']) || !empty($p['hydratedTemplate']) || !empty($p['message']['templateMessage']) || !empty($p['message']['viewOnceMessage']['message']['templateMessage'])) {
            // ── TEMPLATE (WhatsApp Business HSM / Cloud API Template) ───
            $rawTmpl    = $p['template'] ?? $p['templateMessage'] ?? $p['hydratedTemplate'] ?? $p['message']['templateMessage'] ?? ($p['message']['viewOnceMessage']['message']['templateMessage'] ?? []);
            $tmpl       = $rawTmpl['hydratedTemplate'] ?? $rawTmpl['hydratedFourRowTemplate'] ?? $rawTmpl;

            // Extract media attachment if present in template header
            $tmplMedia = $tmpl['imageMessage']
                ?? $tmpl['documentMessage']
                ?? $tmpl['videoMessage']
                ?? ($tmpl['header']['imageMessage'] ?? null)
                ?? ($tmpl['header']['documentMessage'] ?? null)
                ?? ($tmpl['header']['videoMessage'] ?? null)
                ?? ($p['image'] ?? null);

            if ($this->hasMediaContent($tmplMedia)) {
                $mediaPath = $this->extractMediaPath($tmplMedia);
            }

            $tmplTitle  = $tmpl['title'] ?? ($tmpl['header']['text'] ?? ($tmpl['header']['title'] ?? ($tmpl['hydratedTitleText'] ?? null)));
            $tmplBody   = $tmpl['body'] ?? $tmpl['content'] ?? $tmpl['hydratedContentText'] ?? ($p['body'] ?? '');
            $tmplFooter = $tmpl['footer'] ?? ($tmpl['footer']['text'] ?? ($tmpl['hydratedFooterText'] ?? null));
            $tmplButtons = $tmpl['buttons'] ?? $tmpl['hydratedButtons'] ?? [];

            $btnList = [];
            if (is_array($tmplButtons)) {
                foreach ($tmplButtons as $b) {
                    if (is_string($b)) {
                        $btnList[] = ['id' => $b, 'text' => $b];
                    } elseif (is_array($b)) {
                        if (isset($b['urlButton'])) {
                            $btnList[] = [
                                'id'    => $b['urlButton']['id'] ?? ($b['urlButton']['url'] ?? ''),
                                'text'  => $b['urlButton']['displayText'] ?? ($b['urlButton']['title'] ?? 'Open Link'),
                                'url'   => $b['urlButton']['url'] ?? null,
                                'phone' => null,
                            ];
                        } elseif (isset($b['callButton'])) {
                            $btnList[] = [
                                'id'    => $b['callButton']['id'] ?? ($b['callButton']['phoneNumber'] ?? ''),
                                'text'  => $b['callButton']['displayText'] ?? ($b['callButton']['title'] ?? 'Call'),
                                'url'   => null,
                                'phone' => $b['callButton']['phoneNumber'] ?? null,
                            ];
                        } elseif (isset($b['quickReplyButton'])) {
                            $btnList[] = [
                                'id'    => $b['quickReplyButton']['id'] ?? '',
                                'text'  => $b['quickReplyButton']['displayText'] ?? '',
                                'url'   => null,
                                'phone' => null,
                            ];
                        } else {
                            $bUrl = $b['url'] ?? $b['urlButton']['url'] ?? $b['link'] ?? null;
                            $bPhone = $b['phone'] ?? $b['phoneNumber'] ?? $b['callButton']['phoneNumber'] ?? null;
                            $btnList[] = [
                                'id'    => $b['id'] ?? $b['buttonId'] ?? '',
                                'text'  => $b['text'] ?? $b['displayText'] ?? $b['title'] ?? ($b['buttonText'] ?? ''),
                                'url'   => $bUrl,
                                'phone' => $bPhone,
                            ];
                        }
                    }
                }
            }

            $type     = !empty($btnList) ? 'buttons' : ($mediaPath ? 'image' : 'template');
            $body     = !empty($p['body']) ? $p['body'] : ($tmplBody ?: ($tmplTitle ?: ($tmplFooter ?: 'Template business message')));
            $metaJson = [
                'header'       => $tmplTitle,
                'body'         => $tmplBody,
                'footer'       => $tmplFooter,
                'buttons'      => $btnList,
                'template_raw' => $tmpl,
                'is_business_notification' => true,
            ];
        } elseif (!empty($p['interactive']) || !empty($p['interactiveMessage']) || !empty($p['message']['interactiveMessage']) || !empty($p['message']['viewOnceMessage']['message']['interactiveMessage'])) {
            // ── INTERACTIVE (WhatsApp Business Flows / Native CTA) ─────
            $rawInter     = $p['interactive'] ?? $p['interactiveMessage'] ?? $p['message']['interactiveMessage'] ?? ($p['message']['viewOnceMessage']['message']['interactiveMessage'] ?? []);
            $inter        = $rawInter['interactiveMessage'] ?? $rawInter;

            // Extract media header if present (e.g. concert tour banner, product image)
            $interMedia = $inter['header']['imageMessage']
                ?? $inter['header']['videoMessage']
                ?? $inter['header']['documentMessage']
                ?? ($inter['header']['image'] ?? null)
                ?? ($inter['image'] ?? null)
                ?? ($p['image'] ?? null);

            if ($this->hasMediaContent($interMedia)) {
                $mediaPath = $this->extractMediaPath($interMedia);
            }

            $interHeader  = $inter['header']['text'] ?? $inter['header']['title'] ?? (is_string($inter['header'] ?? null) ? $inter['header'] : null);
            $interBody    = $inter['body']['text'] ?? (is_string($inter['body'] ?? null) ? $inter['body'] : ($p['body'] ?? ''));
            $interFooter  = $inter['footer']['text'] ?? (is_string($inter['footer'] ?? null) ? $inter['footer'] : null);

            // Check both action.buttons AND nativeFlowMessage.buttons (WhatsApp CTA / Flow)
            $interButtons = $inter['action']['buttons']
                ?? $inter['nativeFlowMessage']['buttons']
                ?? ($inter['action']['nativeFlowMessage']['buttons'] ?? []);

            $btnList = [];
            if (is_array($interButtons)) {
                foreach ($interButtons as $b) {
                    if (is_string($b)) {
                        $btnList[] = ['id' => $b, 'text' => $b];
                    } elseif (is_array($b)) {
                        $bUrl = $b['url'] ?? $b['urlButton']['url'] ?? $b['link'] ?? null;
                        $bPhone = $b['phone'] ?? $b['phoneNumber'] ?? $b['callButton']['phoneNumber'] ?? null;
                        $bText = $b['text'] ?? $b['displayText'] ?? ($b['reply']['title'] ?? '');
                        $bId = $b['id'] ?? $b['buttonId'] ?? ($b['reply']['id'] ?? '');

                        if (!empty($b['name']) && !empty($b['buttonParamsJson'])) {
                            $params = is_string($b['buttonParamsJson']) ? json_decode($b['buttonParamsJson'], true) : $b['buttonParamsJson'];
                            if (is_array($params)) {
                                if (!empty($params['url'])) $bUrl = $params['url'];
                                if (!empty($params['display_text'])) $bText = $params['display_text'];
                                if (!empty($params['title'])) $bText = $params['title'];
                                if (!empty($params['id'])) $bId = $params['id'];
                                if (!empty($params['phone_number'])) $bPhone = $params['phone_number'];
                            }
                        }

                        if (empty($bText) && $bUrl) {
                            $bText = 'Book / View Now';
                        }

                        $btnList[] = [
                            'id'    => $bId,
                            'text'  => $bText ?: 'Action',
                            'url'   => $bUrl,
                            'phone' => $bPhone,
                        ];
                    }
                }
            }

            $type     = !empty($btnList) ? 'buttons' : ($mediaPath ? 'image' : 'interactive');
            $body     = !empty($p['body']) ? $p['body'] : ($interBody ?: ($interHeader ?: ($interFooter ?: '')));
            if (empty($body) && !empty($btnList)) {
                $firstBtn = reset($btnList);
                $body = 'Interactive message: ' . ($firstBtn['text'] ?? 'Action');
            }
            if (empty($body)) {
                $body = 'Interactive business message';
            }

            $metaJson = [
                'header'          => $interHeader,
                'body'            => $interBody,
                'footer'          => $interFooter,
                'buttons'         => $btnList,
                'interactive_raw' => $inter,
                'is_business_notification' => true,
            ];
        } elseif ($this->hasListContent($list = ($p['list'] ?? $p['listMessage'] ?? $p['list_message'] ?? null))) {
            // ── LIST (sectioned menu message) ──────────────────────────
            $type     = 'list';
            $listBody = $p['body'] ?? $list['description'] ?? $list['body'] ?? '';
            $sections = [];
            foreach (($list['sections'] ?? []) as $section) {
                $rows = [];
                foreach (($section['rows'] ?? []) as $row) {
                    $rows[] = [
                        'id'          => $row['id'] ?? $row['rowId'] ?? '',
                        'title'       => $row['title'] ?? '',
                        'description' => $row['description'] ?? '',
                    ];
                }
                $sections[] = [
                    'title' => $section['title'] ?? '',
                    'rows'  => $rows,
                ];
            }
            $body     = $listBody;
            $metaJson = [
                'body'        => $listBody,
                'button_text' => $list['buttonText'] ?? $list['button_text'] ?? 'View options',
                'sections'    => $sections,
            ];
        } elseif ($this->hasCarouselContent($carousel = ($p['carousel'] ?? $p['carouselMessage'] ?? $p['carousel_message'] ?? $p['templateMessage']['carousel'] ?? null))) {
            // ── CAROUSEL / SLIDER (multiple swipeable cards) ───────────
            $type  = 'carousel';
            $cards = [];
            foreach (($carousel['cards'] ?? $carousel ?? []) as $card) {
                if (!is_array($card)) continue;
                $cardButtons = [];
                foreach (($card['buttons'] ?? []) as $cbtn) {
                    $cardButtons[] = [
                        'text' => $cbtn['text'] ?? $cbtn['displayText'] ?? '',
                        'url'  => $cbtn['url'] ?? null,
                        'id'   => $cbtn['id'] ?? null,
                    ];
                }
                $cards[] = [
                    'image'   => $this->extractMediaPath($card['image'] ?? $card['header'] ?? null),
                    'title'   => $card['title'] ?? '',
                    'body'    => $card['body'] ?? $card['description'] ?? '',
                    'footer'  => $card['footer'] ?? '',
                    'buttons' => $cardButtons,
                ];
            }
            $body     = $cards[0]['title'] ?? 'Carousel message';
            $metaJson = ['cards' => $cards];
        } else {
            // GoWA versions differ on the text field name — try all known variants.
            // IMPORTANT: check top-level 'body' FIRST — it is the most reliable field.
            // Some GoWA builds send BOTH a top-level 'body' and a content-less media
            // field (e.g. image={}, or document={"caption": null} on the first message
            // of a chat/group sync handshake). The hasMediaContent()/hasLocationContent()/
            // hasContactContent() checks above require an actual path/url or meaningful
            // sub-field, so those content-less placeholder objects correctly fall through
            // to here and the message is kept as plain text.
            $possibleTexts = [
                $p['body'] ?? null,
                $p['Body'] ?? null,
                $p['conversation'] ?? null,
                $p['Conversation'] ?? null,
                is_array($p['text'] ?? null) ? ($p['text']['body'] ?? $p['text']['text'] ?? null) : ($p['text'] ?? null),
                $p['Text'] ?? null,
                $p['caption'] ?? null,
                $p['Caption'] ?? null,
                $p['content'] ?? null,
                $p['Content'] ?? null,
                is_array($p['template'] ?? null) ? ($p['template']['body'] ?? $p['template']['content'] ?? $p['template']['title'] ?? null) : null,
                is_array($p['interactive'] ?? null) ? ($p['interactive']['body']['text'] ?? $p['interactive']['header']['text'] ?? null) : null,
                is_array($p['product'] ?? null) ? ($p['product']['title'] ?? $p['product']['description'] ?? null) : null,
                is_array($p['selection'] ?? null) ? ($p['selection']['title'] ?? $p['selection']['description'] ?? null) : null,
                is_array($p['message'] ?? null) ? (
                    $p['message']['conversation'] ??
                    $p['message']['extendedTextMessage']['text'] ??
                    $p['message']['text'] ??
                    $p['message']['body'] ??
                    $p['message']['imageMessage']['caption'] ??
                    $p['message']['videoMessage']['caption'] ??
                    $p['message']['documentMessage']['caption'] ??
                    $p['message']['templateMessage']['hydratedTemplate']['hydratedContentText'] ??
                    $p['message']['templateMessage']['hydratedFourRowTemplate']['hydratedContentText'] ??
                    $p['message']['interactiveMessage']['body']['text'] ??
                    $p['message']['interactiveMessage']['header']['text'] ??
                    $p['message']['buttonsResponseMessage']['selectedDisplayText'] ??
                    $p['message']['templateButtonReplyMessage']['selectedDisplayText'] ??
                    $p['message']['listResponseMessage']['title'] ??
                    null
                ) : null,
                is_array($p['extendedTextMessage'] ?? null) ? ($p['extendedTextMessage']['text'] ?? null) : null,
                is_array($p['ephemeralMessage']['message'] ?? null) ? (
                    $p['ephemeralMessage']['message']['conversation'] ??
                    $p['ephemeralMessage']['message']['extendedTextMessage']['text'] ??
                    null
                ) : null,
                is_array($p['message']['ephemeralMessage']['message'] ?? null) ? (
                    $p['message']['ephemeralMessage']['message']['conversation'] ??
                    $p['message']['ephemeralMessage']['message']['extendedTextMessage']['text'] ??
                    null
                ) : null,
            ];

            $body = '';
            foreach ($possibleTexts as $pt) {
                if (is_string($pt) && $pt !== '') {
                    $body = $pt;
                    break;
                }
            }

            // Empty body on a text message = Phase-1 stub (GoWA two-phase delivery).
            // Keep type as 'text' and body empty so Phase-2 can patch it if full payload arrives.
            if ($body === '' && $mediaPath === null) {
                $bizSender = $p['sender_display_name']
                    ?? ($p['verifiedName'] ?? null)
                    ?? ($p['verified_name'] ?? null)
                    ?? ($p['business_name'] ?? null)
                    ?? null;

                if ($bizSender) {
                    $metaJson['is_business_notification'] = true;
                    $metaJson['business_sender'] = $bizSender;
                }
            }
        }

        // GoWA's flat payload format (confirmed via live webhook logs) sends the
        // quoted-message reference as a top-level 'replied_to_id' field, plus a
        // 'quoted_body' preview string — e.g.:
        //   {"body":"Gigi", ..., "quoted_body":"sdfghj", "replied_to_id":"3EB0B6B1576B7EBE6331B9"}
        // This is NOT the nested Baileys/whatsmeow contextInfo.stanzaId shape that
        // the fallbacks below check — GoWA doesn't send that raw shape at all, which
        // is why replies never resolved to a quoted_message_id before this fix.
        $stanzaId = $p['replied_to_id']
            ?? $p['repliedToId']
            ?? $p['reply_to_id']
            ?? $p['contextInfo']['stanzaId']
            ?? $p['extendedTextMessage']['contextInfo']['stanzaId']
            ?? $p['imageMessage']['contextInfo']['stanzaId']
            ?? $p['videoMessage']['contextInfo']['stanzaId']
            ?? $p['documentMessage']['contextInfo']['stanzaId']
            ?? $p['audioMessage']['contextInfo']['stanzaId']
            ?? (is_array($p['message'] ?? null) ? (
                $p['message']['extendedTextMessage']['contextInfo']['stanzaId'] ??
                $p['message']['imageMessage']['contextInfo']['stanzaId'] ??
                $p['message']['videoMessage']['contextInfo']['stanzaId'] ??
                $p['message']['documentMessage']['contextInfo']['stanzaId'] ??
                $p['message']['audioMessage']['contextInfo']['stanzaId'] ?? null
            ) : null)
            ?? null;

        if ($stanzaId) {
            $metaJson['quoted_wa_id'] = $stanzaId;
        }

        // Stash the quoted preview text GoWA already gives us. This is used as a
        // fallback in the resolvers below so the reply preview can still render
        // (with the quoted text) even in the rare case the original quoted
        // message isn't found in our DB by whatsapp_id (e.g. it arrived before
        // this contact's history was synced).
        if (!empty($p['quoted_body']) && is_string($p['quoted_body'])) {
            $metaJson['quoted_body_fallback'] = $p['quoted_body'];
        }

        // Detect forwarded WhatsApp messages across all GoWA / Baileys / Cloud API payload shapes
        if ($this->detectIsForwarded($p)) {
            $metaJson['is_forwarded'] = true;
        }

        return [$type, $body ?? '', $mediaPath, $metaJson];
    }

    /**
     * Detect whether an incoming or phone-outbound webhook payload is forwarded.
     */
    private function detectIsForwarded(array $p): bool
    {
        if (
            !empty($p['forwarded'])
            || !empty($p['is_forwarded'])
            || !empty($p['isForwarded'])
            || !empty($p['is_forward'])
            || ((int) ($p['forwarding_score'] ?? $p['forwardingScore'] ?? 0) > 0)
        ) {
            return true;
        }

        $ctxCandidates = [];
        if (is_array($p['contextInfo'] ?? null)) {
            $ctxCandidates[] = $p['contextInfo'];
        }
        if (is_array($p['context_info'] ?? null)) {
            $ctxCandidates[] = $p['context_info'];
        }

        foreach (['image', 'video', 'document', 'audio', 'voice', 'sticker', 'location', 'contact'] as $mediaKey) {
            $node = $p[$mediaKey] ?? null;
            if (!is_array($node)) {
                continue;
            }
            if (!empty($node['forwarded']) || !empty($node['is_forwarded']) || !empty($node['isForwarded'])) {
                return true;
            }
            if (is_array($node['contextInfo'] ?? null)) {
                $ctxCandidates[] = $node['contextInfo'];
            }
        }

        $msgRoots = [$p];
        if (is_array($p['message'] ?? null)) {
            $msgRoots[] = $p['message'];
        }
        foreach ($msgRoots as $root) {
            foreach ([
                'extendedTextMessage',
                'imageMessage',
                'videoMessage',
                'documentMessage',
                'audioMessage',
                'stickerMessage',
                'locationMessage',
                'contactMessage',
                'contactsArrayMessage',
                'listMessage',
                'buttonsMessage',
            ] as $protoKey) {
                $ctx = $root[$protoKey]['contextInfo'] ?? null;
                if (is_array($ctx)) {
                    $ctxCandidates[] = $ctx;
                }
            }
        }

        foreach ($ctxCandidates as $ctx) {
            if (
                !empty($ctx['isForwarded'])
                || !empty($ctx['is_forwarded'])
                || !empty($ctx['forwarded'])
                || ((int) ($ctx['forwardingScore'] ?? $ctx['forwarding_score'] ?? 0) > 0)
            ) {
                return true;
            }
        }

        return false;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Media helpers
     |──────────────────────────────────────────────────────────── */

    /**
     * Decide whether a media-type field (image/video/audio/voice/document/sticker)
     * actually carries usable media, as opposed to being an empty placeholder
     * envelope.
     *
     * BUG THIS FIXES: GoWA sometimes attaches a non-empty-but-content-less
     * object for these keys — e.g. {"document": {"caption": null}} or
     * {"image": {}} with extra wrapper keys — typically on the very FIRST
     * message of a new chat/group (sync handshake) or on phone-sent
     * messages. PHP's empty() only checks "is this an empty array/falsy
     * value", NOT "does this array contain real data". So `!empty($p['document'])`
     * was true for `{"caption": null}` even though there is no actual file,
     * which made plain text messages get classified as attachments.
     *
     * A field only counts as real media if it resolves to a non-empty
     * path/string (string field) OR contains one of the known path keys
     * with a non-empty value (array field).
     */
    private function hasMediaContent(mixed $field): bool
    {
        if (is_string($field)) {
            return $field !== '';
        }
        if (is_array($field)) {
            foreach (['url', 'direct_path', 'path', 'media_url', 'link', 'file_path', 'mime_type', 'filename', 'caption', 'name'] as $key) {
                if (!empty($field[$key])) {
                    return true;
                }
            }
            return false;
        }
        return false;
    }

    /**
     * Same idea as hasMediaContent(), but for the 'location' field, which
     * carries coordinates instead of a media path. Only treat it as a real
     * location if it actually has latitude/longitude (or a name/address).
     */
    private function hasLocationContent(mixed $field): bool
    {
        if (!is_array($field)) {
            return false;
        }
        return isset($field['latitude']) || isset($field['longitude'])
            || !empty($field['name']) || !empty($field['address']);
    }

    /**
     * Check if a field contains contact data (single contact, contacts array, or raw vCard).
     */
    private function hasContactContent(mixed $field): bool
    {
        if (empty($field)) {
            return false;
        }
        if (is_string($field)) {
            return str_contains($field, 'BEGIN:VCARD');
        }
        if (!is_array($field)) {
            return false;
        }
        if (isset($field[0]) && is_array($field[0])) {
            return $this->hasContactContent($field[0]);
        }
        if (isset($field['contacts']) && is_array($field['contacts'])) {
            return $this->hasContactContent($field['contacts']);
        }
        return !empty($field['display_name'])
            || !empty($field['displayName'])
            || !empty($field['name'])
            || !empty($field['phones'])
            || !empty($field['phone'])
            || !empty($field['phone_number'])
            || !empty($field['phoneNumber'])
            || !empty($field['vcard'])
            || !empty($field['vCard']);
    }

    /**
     * Parse raw vCard string into structured name, phones, emails, and org.
     */
    private function parseVcard(string $vcard): array
    {
        $name   = null;
        $phones = [];
        $emails = [];
        $org    = null;

        // Extract FN (Formatted Name)
        if (preg_match('/^FN:(.*?)$/m', $vcard, $m)) {
            $name = trim($m[1]);
        } elseif (preg_match('/^N:(.*?)$/m', $vcard, $m)) {
            $parts = array_filter(array_map('trim', explode(';', $m[1])));
            if (!empty($parts)) {
                $name = implode(' ', array_reverse($parts));
            }
        }

        // Extract TEL (Phone numbers)
        if (preg_match_all('/^TEL[^:]*:(.*?)$/m', $vcard, $matches)) {
            foreach ($matches[1] as $tel) {
                $cleanTel = trim(preg_replace('/[^\d+]/', '', $tel));
                if (!empty($cleanTel)) {
                    $phones[] = ['phone' => $cleanTel, 'type' => 'CELL'];
                }
            }
        }

        // Extract EMAIL
        if (preg_match_all('/^EMAIL[^:]*:(.*?)$/m', $vcard, $matches)) {
            foreach ($matches[1] as $em) {
                $cleanEm = trim($em);
                if (!empty($cleanEm)) {
                    $emails[] = ['email' => $cleanEm];
                }
            }
        }

        // Extract ORG
        if (preg_match('/^ORG:(.*?)$/m', $vcard, $m)) {
            $org = trim(str_replace(';', ' ', $m[1]));
        }

        return [
            'name'   => $name,
            'phones' => $phones,
            'emails' => $emails,
            'org'    => $org,
        ];
    }

    /**
     * Normalize GoWA contact data into a standardized card structure.
     */
    private function extractContactCard(mixed $c): ?array
    {
        if (!is_array($c)) {
            return null;
        }

        $vcardData = (!empty($c['vcard']) || !empty($c['vCard']))
            ? $this->parseVcard((string)($c['vcard'] ?? $c['vCard']))
            : [];

        $name = $c['display_name']
            ?? $c['displayName']
            ?? $c['name']
            ?? ($vcardData['name'] ?? null);

        $phones = [];
        if (!empty($c['phones']) && is_array($c['phones'])) {
            foreach ($c['phones'] as $pItem) {
                if (is_string($pItem) && trim($pItem) !== '') {
                    $phones[] = ['phone' => trim($pItem), 'type' => 'CELL'];
                } elseif (is_array($pItem) && !empty($pItem['phone'])) {
                    $phones[] = ['phone' => trim((string)$pItem['phone']), 'type' => $pItem['type'] ?? 'CELL'];
                }
            }
        }
        if (empty($phones) && !empty($vcardData['phones'])) {
            $phones = $vcardData['phones'];
        }
        if (empty($phones) && (!empty($c['phone_number']) || !empty($c['phone']) || !empty($c['phoneNumber']))) {
            $rawP = $c['phone_number'] ?? $c['phone'] ?? $c['phoneNumber'];
            $cleanP = trim(preg_replace('/[^\d+]/', '', (string)$rawP));
            if ($cleanP !== '') {
                $phones[] = ['phone' => $cleanP, 'type' => 'CELL'];
            }
        }

        $emails = [];
        if (!empty($c['emails']) && is_array($c['emails'])) {
            foreach ($c['emails'] as $eItem) {
                if (is_string($eItem) && trim($eItem) !== '') {
                    $emails[] = ['email' => trim($eItem)];
                } elseif (is_array($eItem) && !empty($eItem['email'])) {
                    $emails[] = ['email' => trim((string)$eItem['email'])];
                }
            }
        }
        if (empty($emails) && !empty($vcardData['emails'])) {
            $emails = $vcardData['emails'];
        }

        $org = $c['org'] ?? ($vcardData['org'] ?? null);

        if (!$name && empty($phones)) {
            return null;
        }

        return [
            'name'   => $name ?: ($phones[0]['phone'] ?? 'Contact'),
            'phones' => $phones,
            'emails' => $emails,
            'org'    => $org,
        ];
    }

    /** Poll messages: needs at least a question/name and a non-empty options array. */
    private function hasPollContent(mixed $field): bool
    {
        if (!is_array($field)) {
            return false;
        }
        $hasOptions = !empty($field['options']) || !empty($field['choices']);
        return $hasOptions;
    }

    /** Interactive button messages: needs a non-empty array of buttons. */
    private function hasButtonsContent(mixed $field): bool
    {
        return is_array($field) && !empty($field) && (isset($field[0]) || isset($field['buttons']));
    }

    /** Sectioned list messages: needs a non-empty sections array with rows. */
    private function hasListContent(mixed $field): bool
    {
        if (!is_array($field)) {
            return false;
        }
        return !empty($field['sections']);
    }

    /** Carousel/slider messages: needs a non-empty cards array. */
    private function hasCarouselContent(mixed $field): bool
    {
        if (!is_array($field)) {
            return false;
        }
        $cards = $field['cards'] ?? $field;
        return is_array($cards) && !empty($cards) && is_array(reset($cards));
    }

    private function extractMediaPath(mixed $field): ?string
    {
        if (is_string($field) && $field !== '') {
            return $field;
        }
        if (is_array($field)) {
            return $field['url'] ?? $field['direct_path'] ?? $field['path'] ?? $field['media_url'] ?? $field['link'] ?? $field['file_path'] ?? null;
        }
        return null;
    }

    private function extractMime(mixed $field, string $fallback = 'application/octet-stream'): string
    {
        if (is_array($field) && !empty($field['mime_type'])) {
            return $field['mime_type'];
        }
        $path = $this->extractMediaPath($field);
        return $path ? $this->guessMime($path) : $fallback;
    }

    private function fetchAndStoreMedia(Message $message, string $mediaLocalPath, string $type): void
    {
        try {
            $waService = app(WhatsAppService::class);

            // For documents, look up the real filename AND true file size up
            // front — before attempting any download. Large files (GoWA sends
            // some WhatsApp documents well over 100MB) can hang the webhook
            // request or fail silently if we try to proxy-download them inline.
            if ($type === 'document') {
                $phone = $message->conversation->is_group
                    ? $message->conversation->group_jid
                    : ($message->conversation->contact->phone ?? null);

                if ($phone) {
                    $info     = $waService->getMessageMediaInfo($phone, $message->whatsapp_id);
                    $fileSize = $info['file_size'] ?? null;
                    $maxBytes = config('gowa.max_auto_download_bytes', 100 * 1024 * 1024);

                    if ($fileSize && $fileSize > $maxBytes) {
                        // Too large to auto-download inline. Store metadata only —
                        // the user can tap to fetch it on demand via a dedicated
                        // download route instead of the server proxying a huge
                        // file synchronously during webhook processing.
                        $meta = array_merge($message->meta_json ?? [], [
                            'filename'                => $info['filename'] ?: basename($mediaLocalPath),
                            'file_size'               => $fileSize,
                            'pending_manual_download' => true,
                            'gowa_media_path'         => $mediaLocalPath,
                        ]);

                        $message->update(['meta_json' => $meta]);

                        Log::channel('webhook')->info('Document too large for auto-download, deferred', [
                            'message_id' => $message->id,
                            'file_size'  => $fileSize,
                            'max_bytes'  => $maxBytes,
                        ]);

                        return; // skip the download entirely
                    }

                    if ($info['filename']) {
                        // Small enough to auto-download — but we already have the
                        // real filename, so stash it now to save a second lookup.
                        $message->update([
                            'meta_json' => array_merge($message->meta_json ?? [], [
                                'filename' => $info['filename'],
                            ]),
                        ]);
                    }
                }
            }

            $gowaBase = rtrim(config('gowa.api_url', env('GOWA_API_URL', 'http://127.0.0.1:3001')), '/');
            $gowaBase = preg_replace('#^http(s)?://localhost(:|/|$)#i', 'http$1://127.0.0.1$2', $gowaBase);

            $downloadUrl = str_starts_with($mediaLocalPath, 'http')
                ? $mediaLocalPath
                : $gowaBase . '/' . ltrim($mediaLocalPath, '/');
            $downloadUrl = preg_replace('#^http(s)?://localhost(:|/|$)#i', 'http$1://127.0.0.1$2', $downloadUrl);

            $mime       = $this->guessMime($mediaLocalPath);
            $extension  = WhatsAppService::mimeToExtension($mime);
            $storedPath = $waService->downloadAndStoreMedia($downloadUrl, $extension);

            // GoWA may take a moment to write newly received media to disk.
            // If the initial download attempt failed, give it a 600ms grace period and retry once.
            if (!$storedPath) {
                usleep(600000);
                $storedPath = $waService->downloadAndStoreMedia($downloadUrl, $extension);
            }

            $meta = array_merge($message->meta_json ?? [], [
                'gowa_media_path' => $mediaLocalPath,
                'mime_type'       => $mime,
            ]);

            if ($storedPath) {
                if ($message->type === 'document' && empty($meta['filename'])) {
                    // Fallback if the media-info lookup above didn't find a match
                    // (e.g. message aged out of the 50-message history window).
                    $meta['filename'] = basename($mediaLocalPath);
                }

                $message->update([
                    'media_url' => $storedPath,
                    'meta_json' => $meta,
                ]);
            } else {
                // Keep source path in meta_json so stream/retry can fetch on demand
                $message->update(['meta_json' => $meta]);
            }
        } catch (\Throwable $e) {
            Log::channel('webhook')->error('Media download/storage failed', [
                'message_id' => $message->id,
                'media_path' => $mediaLocalPath,
                'error'      => $e->getMessage(),
                'type'       => $type,
            ]);
        }
    }
    /**
     * Triggered by the user tapping "Download" / "Retry" on any media that was
     * deferred or failed at receive time. Runs the download logic and updates
     * the message with the stored media.
     */
    public function downloadPendingMedia(Message $message)
    {
        if ($message->isDeletedFromStorage()) {
            return response()->json(['error' => 'This media was deleted from CRM storage.'], 410);
        }

        $meta = $message->meta_json ?? [];
        $mediaPath = $meta['gowa_media_path'] ?? $message->media_id ?? null;
        $waService = app(WhatsAppService::class);

        // If media path isn't stored, query GoWA message info
        if (!$mediaPath && $message->whatsapp_id) {
            $conv = $message->conversation;
            $phone = $conv?->is_group
                ? $conv->group_jid
                : ($conv?->contact?->phone ?? null);

            if ($phone) {
                $info = $waService->getMessageMediaInfo($phone, $message->whatsapp_id);
                $mediaPath = $info['url'] ?? null;
            }
        }

        if (!$mediaPath) {
            return response()->json(['error' => 'No media source found for this message.'], 400);
        }

        try {
            $gowaBase = rtrim(config('gowa.api_url', env('GOWA_API_URL', 'http://127.0.0.1:3001')), '/');
            $gowaBase = preg_replace('#^http(s)?://localhost(:|/|$)#i', 'http$1://127.0.0.1$2', $gowaBase);

            $downloadUrl = str_starts_with($mediaPath, 'http')
                ? $mediaPath
                : $gowaBase . '/' . ltrim($mediaPath, '/');
            $downloadUrl = preg_replace('#^http(s)?://localhost(:|/|$)#i', 'http$1://127.0.0.1$2', $downloadUrl);

            $mime       = $meta['mime_type'] ?? $this->guessMime($mediaPath);
            $extension  = WhatsAppService::mimeToExtension($mime);
            $storedPath = $waService->downloadAndStoreMedia($downloadUrl, $extension);

            if (!$storedPath) {
                return response()->json(['error' => 'Download failed. Please try again.'], 500);
            }

            unset($meta['pending_manual_download']);
            $meta['mime_type']       = $mime;
            $meta['gowa_media_path'] = $mediaPath;

            $message->update([
                'media_url' => $storedPath,
                'meta_json' => $meta,
            ]);

            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $message->conversation_id);
            event(new \App\Events\MessageReceived($message->fresh()));

            return response()->json([
                'success'    => true,
                'media_url'  => $storedPath,
                'public_url' => $message->getPublicMediaUrl(),
            ]);
        } catch (\Throwable $e) {
            Log::channel('webhook')->error('Manual media download failed', [
                'message_id' => $message->id,
                'error'      => $e->getMessage(),
            ]);
            return response()->json(['error' => 'Download failed: ' . $e->getMessage()], 500);
        }
    }

    /* ─────────────────────────────────────────────────────────────
     |  ACK handler
     |──────────────────────────────────────────────────────────── */
    private function handleAck(array $payload): void
    {
        $p   = $payload['payload'] ?? [];
        $ids = $p['ids'] ?? (isset($p['id']) ? [$p['id']] : []);

        if (empty($ids)) {
            Log::channel('webhook')->warning('GoWA ACK: missing message IDs');
            return;
        }

        $receiptType = $p['receipt_type'] ?? $p['ack_type'] ?? $p['status'] ?? null;
        $status = match (strtolower((string) $receiptType)) {
            'delivered'     => 'delivered',
            'read', 'played' => 'read',
            default         => 'sent',
        };

        foreach ((array) $ids as $waId) {
            try {
                $affected = Message::where('whatsapp_id', $waId)->update([
                    'status'       => $status,
                    'delivered_at' => $status === 'delivered' ? now() : null,
                    'read_at'      => $status === 'read'      ? now() : null,
                ]);

                if ($affected > 0) {
                    $message = Message::where('whatsapp_id', $waId)->first();
                    if ($message) {
                        try {
                            defer(fn() => event(new \App\Events\MessageStatusUpdated($message)));
                        } catch (\Exception $e) {
                            Log::channel('webhook')->error('Status broadcast failed', [
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::channel('webhook')->error('ACK handler exception', [
                    'whatsapp_id' => $waId,
                    'error'       => $e->getMessage(),
                ]);
            }
        }
    }
/* ─────────────────────────────────────────────────────────────
 |  Reaction handler
 |──────────────────────────────────────────────────────────── */
private function handleReaction(array $payload): void
{
    $p = $payload['payload'] ?? [];

    Log::channel('webhook')->debug('GoWA reaction raw payload', ['payload' => $payload]);

    $waId  = $p['reacted_message_id']
        ?? ($p['reaction']['message_id'] ?? null)
        ?? ($p['reactionMessage']['key']['id'] ?? null)
        ?? ($p['message']['reactionMessage']['key']['id'] ?? null)
        ?? ($p['context']['key']['id'] ?? null);

    $emoji = is_string($p['reaction'] ?? null)
        ? $p['reaction']
        : ($p['reaction']['emoji'] ?? $p['reaction']['text'] ?? $p['reactionMessage']['text'] ?? $p['message']['reactionMessage']['text'] ?? $p['emoji'] ?? $p['text'] ?? '');

    $from     = $p['from'] ?? null;
    $isFromMe = !empty($p['is_from_me']);

    if (!$waId) {
        Log::channel('webhook')->warning('GoWA reaction: no message id found', ['top_keys' => array_keys($p)]);
        return;
    }

    $message = Message::where('whatsapp_id', $waId)->first();
    if (!$message) {
        Log::channel('webhook')->warning('GoWA reaction: no matching message', ['whatsapp_id' => $waId]);
        return;
    }

    try {
        // UNIFIED KEY: matches toggleReaction() exactly. A reaction sent
        // from the CRM echoes back here — writing to the same key means
        // it overwrites instead of duplicating.
        $reactorKey = $isFromMe
            ? 'business_self'
            : ($from ? preg_replace('/@.*$/', '', $from) : 'unknown');

        $meta      = $message->meta_json ?? [];
        $reactions = $meta['reactions'] ?? [];

        if ($emoji) {
            $reactions[$reactorKey] = $emoji;
        } else {
            unset($reactions[$reactorKey]);
        }

        $meta['reactions'] = $reactions;
        $message->update(['meta_json' => $meta]);

        Log::channel('webhook')->info('GoWA reaction applied', [
            'message_id' => $message->id, 'reactor' => $reactorKey, 'emoji' => $emoji,
        ]);

        try {
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $message->conversation_id);
            $this->bustAdminConvListCaches();
        } catch (\Throwable $e) {
            Log::channel('webhook')->warning('Reaction cache bust failed', ['error' => $e->getMessage()]);
        }

        try {
            defer(fn() => event(new \App\Events\MessageStatusUpdated($message->fresh())));
        } catch (\Exception $e) {
            Log::channel('webhook')->error('Reaction broadcast failed', ['error' => $e->getMessage()]);
        }
    } catch (\Throwable $e) {
        Log::channel('webhook')->error('Reaction handler exception', ['error' => $e->getMessage()]);
    }
}

    /* ─────────────────────────────────────────────────────────────
     |  Poll Vote handler
     |──────────────────────────────────────────────────────────── */
    private function handlePollVote(array $payload): void
    {
        $p = $payload['payload'] ?? [];
        Log::channel('webhook')->info('GoWA Poll vote received', ['payload' => $p]);

        $chatId      = $p['chat_id'] ?? $p['from'] ?? null;
        $pollData    = $p['poll'] ?? $p['pollUpdateMessage'] ?? $p['poll_update_message'] ?? [];
        $pollId      = $pollData['poll_id'] ?? null;
        $question    = $pollData['question'] ?? null;
        $waMessageId = $p['id'] ?? null;

        if (!$chatId) {
            Log::channel('webhook')->warning('GoWA Poll vote: missing chat_id');
            return;
        }

        $isGroup = str_contains((string) $chatId, '@g.us');
        $conversation = null;
        if ($isGroup) {
            $conversation = \App\Models\Conversation::where('group_jid', $chatId)->first();
        } else {
            $phone = preg_replace('/@.*$/', '', (string)$chatId);
            $contact = \App\Models\Contact::where('phone', $phone)->first();
            $conversation = $contact ? \App\Models\Conversation::where('contact_id', $contact->id)->where('is_group', false)->first() : null;
        }

        if (!$conversation) {
            Log::channel('webhook')->warning('GoWA Poll vote: could not find conversation for chat', ['chat_id' => $chatId]);
            return;
        }

        // Find existing poll message
        $pollMessage = null;
        if ($pollId) {
            $pollMessage = \App\Models\Message::where('conversation_id', $conversation->id)
                ->where('type', 'poll')
                ->where(function ($q) use ($pollId) {
                    $q->where('whatsapp_id', $pollId)
                      ->orWhere('meta_json->poll_id', $pollId);
                })
                ->orderBy('id', 'asc')
                ->first();
        }

        if (!$pollMessage && $question) {
            $pollMessage = \App\Models\Message::where('conversation_id', $conversation->id)
                ->where('type', 'poll')
                ->where(function ($q) use ($question) {
                    $q->where('meta_json->question', $question)
                      ->orWhere('body', 'like', '%' . mb_substr($question, 0, 30) . '%');
                })
                ->orderBy('id', 'asc')
                ->first();
        }

        // Fallback: earliest poll message in conversation
        if (!$pollMessage) {
            $pollMessage = \App\Models\Message::where('conversation_id', $conversation->id)
                ->where('type', 'poll')
                ->orderBy('id', 'asc')
                ->first();
        }

        $voterName = $p['sender_display_name'] ?? $p['from_name'] ?? $p['from'] ?? 'Participant';
        $fromJid   = $p['from_lid'] ?? $p['from'] ?? $voterName;
        $voterKey  = !empty($p['is_from_me']) ? 'business_self' : preg_replace('/@.*$/', '', (string)$fromJid);
        $selectedOptions = $pollData['selected_options'] ?? [];

        if (!$pollMessage) {
            // First time seeing this poll — create it
            $rawOptions = $pollData['options'] ?? [];
            $options = [];
            foreach ($rawOptions as $optItem) {
                $options[] = [
                    'name'  => is_string($optItem) ? $optItem : ($optItem['name'] ?? ''),
                    'votes' => 0,
                ];
            }

            $voters = [];
            if (!empty($selectedOptions)) {
                $voters[$voterKey] = [
                    'name'     => $voterName,
                    'selected' => array_values($selectedOptions),
                    'time'     => $p['timestamp'] ?? now()->toIso8601String(),
                ];
            }

            foreach ($options as &$opt) {
                $opt['votes'] = in_array($opt['name'], $selectedOptions) ? 1 : 0;
            }
            unset($opt);

            $metaJson = [
                'poll_id'         => $pollId ?: $waMessageId,
                'question'        => $question ?: 'Poll',
                'options'         => $options,
                'voters'          => $voters,
                'total_votes'     => count($selectedOptions),
                'allow_multiple'  => true,
            ];

            $isAssignedConversation = !empty($conversation->claimed_by)
                || $conversation->assignedUsers()->exists()
                || $conversation->tickets()->whereIn('status', ['open', 'in_progress', 'pending'])->exists();
            $isApprovedForTeam = $isAssignedConversation || (\App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false');

            $pollMessage = \App\Models\Message::create([
                'conversation_id'   => $conversation->id,
                'whatsapp_id'       => $pollId ?: $waMessageId,
                'sender_id'         => null,
                'body'              => $question ?: 'Poll',
                'type'              => 'poll',
                'status'            => 'delivered',
                'group_sender_name' => $voterName,
                'meta_json'         => $metaJson,
                'is_approved_for_team' => $isApprovedForTeam,
            ]);

            $conversation->touch();
            try {
                \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $conversation->id);
                $this->bustAdminConvListCaches();
                event(new \App\Events\MessageReceived($pollMessage->fresh()));
            } catch (\Throwable $e) {}

            return;
        }

        // We found existing poll message — update it!
        $meta    = $pollMessage->meta_json ?? [];
        $options = $meta['options'] ?? [];
        $voters  = $meta['voters'] ?? [];

        // If options in message are empty or non-array, populate from webhook options
        if (empty($options) && !empty($pollData['options'])) {
            foreach ($pollData['options'] as $optItem) {
                $options[] = [
                    'name'  => is_string($optItem) ? $optItem : ($optItem['name'] ?? ''),
                    'votes' => 0,
                ];
            }
        } else {
            // Normalize existing options structure
            $norm = [];
            foreach ($options as $optItem) {
                if (is_string($optItem)) {
                    $norm[] = ['name' => $optItem, 'votes' => 0];
                } else {
                    $norm[] = [
                        'name'  => $optItem['name'] ?? $optItem['optionName'] ?? '',
                        'votes' => (int) ($optItem['votes'] ?? 0),
                    ];
                }
            }
            $options = $norm;
        }

        // Record or update this voter's choice
        if (!empty($selectedOptions)) {
            $voters[$voterKey] = [
                'name'     => $voterName,
                'selected' => array_values($selectedOptions),
                'time'     => $p['timestamp'] ?? now()->toIso8601String(),
            ];
        } else {
            unset($voters[$voterKey]);
        }

        // Recalculate vote counts for each option
        foreach ($options as &$opt) {
            $optName = $opt['name'] ?? '';
            $cnt = 0;
            foreach ($voters as $v) {
                if (in_array($optName, $v['selected'] ?? [])) {
                    $cnt++;
                }
            }
            $opt['votes'] = $cnt;
        }
        unset($opt);

        if ($pollId) {
            $meta['poll_id'] = $pollId;
        }
        $meta['voters']      = $voters;
        $meta['options']     = $options;
        $meta['total_votes'] = array_sum(array_column($options, 'votes'));

        $pollMessage->update([
            'meta_json' => $meta,
        ]);

        $conversation->touch();

        // Clear cache & broadcast update
        try {
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $conversation->id);
            $this->bustAdminConvListCaches();
            event(new \App\Events\MessageStatusUpdated($pollMessage->fresh()));
            event(new \App\Events\MessageReceived($pollMessage->fresh()));
        } catch (\Throwable $e) {
            Log::channel('webhook')->warning('GoWA Poll vote broadcast failed: ' . $e->getMessage());
        }

        Log::channel('webhook')->info('GoWA Poll vote applied successfully', [
            'poll_message_id' => $pollMessage->id,
            'voter'           => $voterName,
            'selected'        => $selectedOptions,
            'total_votes'     => $meta['total_votes'],
        ]);
    }
    /* ─────────────────────────────────────────────────────────────
     |  Revoke / Delete handler
     |──────────────────────────────────────────────────────────── */
    private function handleRevoke(array $payload): void
    {
        $p = $payload['payload'] ?? $payload['data'] ?? [];

        // GoWA sends the revoked message ID in various places depending on version
        $waId = $p['deleted_message_id']
            ?? $payload['deleted_message_id']
            ?? ($p['revoke']['key']['id'] ?? null)
            ?? ($payload['revoke']['key']['id'] ?? null)
            ?? ($p['message']['protocolMessage']['key']['id'] ?? null)
            ?? ($payload['message']['protocolMessage']['key']['id'] ?? null)
            ?? ($p['protocolMessage']['key']['id'] ?? null)
            ?? ($payload['protocolMessage']['key']['id'] ?? null)
            ?? ($p['id'] ?? null)
            ?? ($payload['id'] ?? null)
            ?? ($p['message_id'] ?? null)
            ?? ($payload['message_id'] ?? null)
            ?? ($p['key']['id'] ?? null)
            ?? ($payload['key']['id'] ?? null);

        $waId = is_string($waId) ? trim($waId) : null;

        Log::channel('webhook')->info('GoWA message.revoked webhook received', [
            'extracted_wa_id' => $waId,
            'event'           => $payload['event'] ?? null,
            'device_id'       => $payload['device_id'] ?? null,
        ]);

        if (!$waId) {
            Log::channel('webhook')->warning('GoWA message.revoked: Could not extract target message ID', [
                'payload' => $payload,
            ]);
            return;
        }

        try {
            $message = Message::where('whatsapp_id', $waId)->first();
            if (!$message) {
                Log::channel('webhook')->warning('GoWA message.revoked: Target message not found in DB', [
                    'whatsapp_id' => $waId,
                ]);
                return;
            }

            $meta = $message->meta_json ?? [];
            unset($meta['clean_body'], $meta['caption'], $meta['body'], $meta['header']);
            $meta['revoked'] = true;

            $message->update([
                'body'      => 'This message was deleted.',
                'status'    => 'revoked',
                'type'      => 'text',
                'media_url' => null, // Remove media reference
                'meta_json' => $meta,
            ]);

            Log::channel('webhook')->info('GoWA message revoked successfully in DB', [
                'message_id'      => $message->id,
                'whatsapp_id'     => $waId,
                'conversation_id' => $message->conversation_id,
            ]);

            // Bust cache so the UI shows the updated text
            try {
                \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $message->conversation_id);
                $allUserIds = \Illuminate\Support\Facades\Cache::remember(
                    'broadcast_all_user_ids',
                    60,
                    fn() => \App\Models\User::pluck('id')
                );
                foreach ($allUserIds as $uid) {
                    \Illuminate\Support\Facades\Cache::forget('msgs_' . $uid . '_conv_' . $message->conversation_id);
                    \Illuminate\Support\Facades\Cache::forget('active_conv_' . $message->conversation_id . '_' . $uid);
                    \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $uid);
                }
                $this->bustAdminConvListCaches();
            } catch (\Throwable $e) {
                Log::channel('webhook')->warning('Revoke cache bust failed', ['error' => $e->getMessage()]);
            }

            try {
                // We use MessageReceived so that the UI re-renders the conversation
                event(new \App\Events\MessageReceived($message->fresh()));
            } catch (\Exception $e) {
                Log::channel('webhook')->error('Revoke broadcast failed', ['error' => $e->getMessage()]);
            }
        } catch (\Throwable $e) {
            Log::channel('webhook')->error('Revoke handler exception', ['error' => $e->getMessage()]);
        }
    }

    /* ─────────────────────────────────────────────────────────────
     |  Typing / presence handler
     |──────────────────────────────────────────────────────────── */
    private function handleTyping(array $payload): void
    {
        $p     = $payload['payload'] ?? [];
        $from  = $p['from'] ?? $p['jid'] ?? null;
        $state = $p['state'] ?? $p['presence'] ?? 'paused';

        if (!$from) return;

        try {
            $phone     = preg_replace('/@.*$/', '', $from);
            $isTyping  = strtolower($state) === 'composing';
            $contact   = Contact::where('phone', $phone)->first();

            if ($contact) {
                $conversation = Conversation::where('contact_id', $contact->id)
                    ->where('status', 'Open')
                    ->first();

                if ($conversation) {
                    event(new \App\Events\TypingIndicator(
                        $conversation->id,
                        $phone,
                        $isTyping
                    ));
                }
            }
        } catch (\Exception $e) {
            Log::channel('webhook')->error('Typing handler exception', ['error' => $e->getMessage()]);
        }
    }
    private function handleConnectionUpdate(array $payload): void
    {
        $p      = $payload['payload'] ?? $payload;
        $status = strtolower($p['status'] ?? $p['state'] ?? $payload['event'] ?? '');
        // AFTER — check more payload fields GoWA uses
        $jid = $p['jid']    ?? $p['JID']
            ?? $p['id']     ?? $p['phone']
            ?? $p['Phone']  ?? $p['number']
            ?? $payload['device_id'] ?? null;

        // Also scan the raw payload body for any JID-shaped string
        $phone = null;
        if ($jid) {
            $phone = preg_replace('/@.*$/', '', (string) $jid);
            // Discard if it looks like a UUID (contains hyphens) not a phone number
            if (!preg_match('/^\d{7,20}$/', $phone)) {
                $phone = null;
            }
        }

        // Last resort: scan entire payload JSON for a JID
        if (!$phone) {
            $raw = json_encode($payload);
            if (preg_match('/(\d{7,20})@s\.whatsapp\.net/', $raw, $m)) {
                $phone = $m[1];
            }
        }

        Log::channel('webhook')->info('GoWA connection update', [
            'event'  => $payload['event'] ?? '?',
            'status' => $status,
            'jid'    => $jid,
        ]);

        $connected = in_array($status, ['open', 'connected', 'authenticated', 'online', 'login', '']);
        $disconnected = in_array($status, ['close', 'closed', 'logout', 'logged_out', 'disconnected', 'offline']);

        $matchedDev = null;
        if ($phone || !empty($payload['device_id'])) {
            $matchedDev = \App\Models\WhatsAppDevice::where(function ($q) use ($phone, $payload) {
                if ($phone) $q->where('phone_number', $phone);
                if (!empty($payload['device_id'])) $q->orWhere('device_id', $payload['device_id']);
            })->first();
        }

        if ($connected) {
            if ($matchedDev) {
                $updateData = [
                    'status'         => 'connected',
                    'phone_number'   => $phone ?: $matchedDev->phone_number,
                    'last_active_at' => now(),
                ];
                if ($phone && $matchedDev->phone_number && $matchedDev->phone_number !== $phone) {
                    $updateData['avatar_url'] = null;
                }
                $matchedDev->update($updateData);
            }

            $isPrimary = !$matchedDev || $matchedDev->slot_number === 1;
            if ($isPrimary) {
                \App\Models\Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'connected');
                if ($phone) {
                    $lastPhone = \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE', '');
                    \App\Models\Setting::setEncrypted('GOWA_CONNECTED_PHONE', $phone);
                    \App\Models\Setting::setEncrypted('GOWA_LAST_KNOWN_PHONE', $phone);
                    if ($phone !== $lastPhone || empty(\App\Models\Setting::getEncrypted('GOWA_MY_AVATAR_URL', ''))) {
                        $wa = app(\App\Services\WhatsAppService::class);
                        $wa->resolveOwnName($phone);
                        $wa->resolveOwnAvatar($phone);
                    }
                }
                \Illuminate\Support\Facades\Cache::put('gowa_connected', true, now()->addMinutes(10));
                event(new \App\Events\WhatsAppConnectionStatusChanged('connected'));
            }
            Log::channel('webhook')->info('GoWA device marked as connected via webhook', ['phone' => $phone, 'slot' => $matchedDev?->slot_number ?? 1]);
        } elseif ($disconnected) {
            if ($matchedDev) {
                $matchedDev->update([
                    'status'         => 'disconnected',
                    'phone_number'   => null,
                    'display_name'   => null,
                    'avatar_url'     => null,
                    'last_active_at' => now(),
                ]);
            }

            $otherDev = \App\Models\WhatsAppDevice::where('status', 'connected')
                ->whereNotNull('phone_number')
                ->orderBy('slot_number')
                ->first();

            $isPrimary = !$matchedDev || $matchedDev->slot_number === 1;
            if ($isPrimary) {
                if ($otherDev) {
                    \App\Models\Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'connected');
                    \App\Models\Setting::setEncrypted('GOWA_CONNECTED_PHONE', $otherDev->phone_number);
                    \App\Models\Setting::setEncrypted('GOWA_DISPLAY_NAME', $otherDev->display_name ?? '');
                    \App\Models\Setting::setEncrypted('GOWA_MY_AVATAR_URL', $otherDev->avatar_url ?? '');
                    \App\Models\Setting::setEncrypted('GOWA_AVATAR_PHONE', $otherDev->phone_number);
                    \App\Models\Setting::setEncrypted('GOWA_DEVICE_ID', $otherDev->device_id ?? '');
                    \Illuminate\Support\Facades\Cache::put('gowa_connected', true, now()->addMinutes(10));
                    event(new \App\Events\WhatsAppConnectionStatusChanged('connected'));
                } else {
                    \App\Models\Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'disconnected');
                    \App\Models\Setting::setEncrypted('GOWA_CONNECTED_PHONE', '');
                    \App\Models\Setting::setEncrypted('GOWA_DISPLAY_NAME', '');
                    \App\Models\Setting::setEncrypted('GOWA_MY_AVATAR_URL', '');
                    \App\Models\Setting::setEncrypted('GOWA_AVATAR_PHONE', '');
                    \Illuminate\Support\Facades\Cache::forget('gowa_connected');
                    event(new \App\Events\WhatsAppConnectionStatusChanged('disconnected'));
                }
            } else {
                if (!$otherDev) {
                    \App\Models\Setting::setEncrypted('GOWA_CONNECTION_STATUS', 'disconnected');
                    \App\Models\Setting::setEncrypted('GOWA_CONNECTED_PHONE', '');
                    \App\Models\Setting::setEncrypted('GOWA_DISPLAY_NAME', '');
                    \App\Models\Setting::setEncrypted('GOWA_MY_AVATAR_URL', '');
                    \App\Models\Setting::setEncrypted('GOWA_AVATAR_PHONE', '');
                    \Illuminate\Support\Facades\Cache::forget('gowa_connected');
                    event(new \App\Events\WhatsAppConnectionStatusChanged('disconnected'));
                }
            }
            Log::channel('webhook')->info('GoWA device marked as disconnected via webhook', ['phone' => $phone, 'slot' => $matchedDev?->slot_number ?? 1]);
        }
    }
    /* ─────────────────────────────────────────────────────────────
     |  Signature verification
     |──────────────────────────────────────────────────────────── */
    private function verifyWebhookSignature(Request $request): bool
    {
        return true;
    }


    /* ─────────────────────────────────────────────────────────────
     |  Cache helpers
     |──────────────────────────────────────────────────────────── */

    /**
     * Bust the conversation-list and inbox-stats caches for every Super Admin
     * and Admin so their sidebar refreshes the moment a new message arrives.
     *
     * Background: Inbox::render() caches the conversation list under
     *   conv_list_{userId}_{statusFilter}_{assignmentFilter}_{md5search}
     * and badge counts under inbox_stats_{userId} with a 15 s / 30 s TTL.
     *
     * When a webhook fires MessageReceived, team members' onNewMessage() handler
     * is triggered via Echo and already calls Cache::forget() on their own keys.
     * Admins receive the same Echo event — but the cache key varies by filter
     * state, so we must bust ALL known filter combinations for each admin.
     * Using the cached admin ID list (same 60 s cache the events use) keeps
     * this helper fast even with many admins.
     */
    private function bustAdminConvListCaches(): void
    {
        try {
            // Bust caches for ALL users (admins + team members) — shared conversations
            // are visible to everyone, so any user could have the inbox open.
            $allUserIds = \Illuminate\Support\Facades\Cache::remember(
                'broadcast_all_user_ids',
                60,
                fn() => \App\Models\User::pluck('id')
            );

            $statusFilters     = ['Open', 'Closed', 'all', 'tagged'];
            $assignmentFilters = ['all', 'mine', 'assigned', 'unassigned'];
            $searchHash        = md5(''); // default — users with active search get
            // fresh data on next keystroke anyway

            foreach ($allUserIds as $userId) {
                // Fix: inbox_stats_ key includes assignmentFilter suffix — must match
                // the key built in Inbox::render(): inbox_stats_{userId}_{assignmentFilter}
                foreach ($assignmentFilters as $af) {
                    \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $userId . '_' . $af);
                }
                foreach ($statusFilters as $sf) {
                    foreach ($assignmentFilters as $af) {
                        \Illuminate\Support\Facades\Cache::forget(
                            'conv_list_' . $userId . '_' . $sf . '_' . $af . '_' . $searchHash
                        );
                    }
                }
            }

            // Also bust the shared channel-contacts exclusion cache
            \Illuminate\Support\Facades\Cache::forget('inbox_channel_contact_ids');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('bustAdminConvListCaches failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /* ─────────────────────────────────────────────────────────────
     |  MIME guesser
     |──────────────────────────────────────────────────────────── */
    private function guessMime(string $path): string
    {
        $pathNoQuery = parse_url($path, PHP_URL_PATH) ?? $path;
        $ext = strtolower(pathinfo($pathNoQuery, PATHINFO_EXTENSION));

        return match ($ext) {
            'jpg', 'jpeg', 'jfif', 'jpe' => 'image/jpeg',
            'png'         => 'image/png',
            'gif'         => 'image/gif',
            'webp'        => 'image/webp',
            'svg'         => 'image/svg+xml',
            'heic', 'heif'=> 'image/heif',
            'bmp'         => 'image/bmp',
            'mp4', 'mov', 'avi' => 'video/mp4',
            'mp3'         => 'audio/mpeg',
            'ogg', 'opus' => 'audio/ogg',
            'wav'         => 'audio/wav',
            'pdf'         => 'application/pdf',
            'doc', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'zip'         => 'application/zip',
            'txt'         => 'text/plain',
            'csv'         => 'text/csv',
            'json'        => 'application/json',
            default       => 'application/octet-stream',
        };
    }
}
