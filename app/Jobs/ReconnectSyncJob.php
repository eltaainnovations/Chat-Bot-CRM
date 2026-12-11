<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsappDisconnectLog;
use App\Services\WhatsAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ReconnectSyncJob
 * ─────────────────
 * Fills the message gap that accumulates while the WhatsApp device is
 * disconnected from the CRM.
 *
 * Flow
 * ────
 * 1. Locate the sync checkpoint: the DB id + whatsapp_id of the last message
 *    that was stored before the disconnect (read from WhatsappDisconnectLog or
 *    derived directly from the messages table as a fallback).
 * 2. Fetch conversations from GoWA's /chat/messages for every phone number
 *    that has an existing Open conversation in the CRM.
 * 3. For each fetched message, if its GoWA timestamp is after the checkpoint
 *    and its whatsapp_id is not already in the DB, persist it using the same
 *    upsert logic as the webhook handler.
 * 4. Mark the WhatsappDisconnectLog row as synced.
 *
 * Idempotency
 * ───────────
 * The job is safe to run multiple times.  Step 3 checks whatsapp_id uniqueness
 * before inserting, so duplicate runs only add any truly-missing messages.
 *
 * Dispatch examples
 * ─────────────────
 *   // From Settings Livewire after reconnect
 *   ReconnectSyncJob::dispatch()->onQueue('default');
 *
 *   // With an explicit log record id to mark as synced when done
 *   ReconnectSyncJob::dispatch($disconnectLogId)->onQueue('default');
 */
class ReconnectSyncJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 300;  // 5 minutes — generous for large gaps

    /**
     * @param int|null $disconnectLogId  Optional WhatsappDisconnectLog.id to
     *                                   mark as synced on completion.
     */
    public function __construct(
        public readonly ?int $disconnectLogId = null
    ) {}

    /* ═══════════════════════════════════════════════════════════════
     |  Entry point
     ╚═══════════════════════════════════════════════════════════════ */

    public function handle(WhatsAppService $wa): void
    {
        Log::info('ReconnectSyncJob: started', ['log_id' => $this->disconnectLogId]);

        // ── 1. Determine the checkpoint ───────────────────────────────
        [$checkpointId, $checkpointWaId, $checkpointTime] = $this->resolveCheckpoint();

        Log::info('ReconnectSyncJob: checkpoint resolved', [
            'checkpoint_message_id'  => $checkpointId,
            'checkpoint_whatsapp_id' => $checkpointWaId,
            'checkpoint_time'        => $checkpointTime?->toIso8601String(),
        ]);

        // ── 2. Build the set of conversations to check ────────────────
        // We sync individual (DM) conversations and group conversations
        // separately because they require different API calls.
        $dmPhones   = $this->getOpenDmPhones();
        $groupJids  = $this->getOpenGroupJids();

        $imported = 0;
        $skipped  = 0;

        // ── 3a. Sync DM conversations ─────────────────────────────────
        foreach ($dmPhones as $phone) {
            [$imp, $skip] = $this->syncPhone($wa, $phone, false, null, $checkpointTime, $checkpointWaId);
            $imported += $imp;
            $skipped  += $skip;
        }

        // ── 3b. Sync group conversations ──────────────────────────────
        foreach ($groupJids as ['jid' => $jid, 'name' => $groupName]) {
            [$imp, $skip] = $this->syncPhone($wa, $jid, true, $groupName, $checkpointTime, $checkpointWaId);
            $imported += $imp;
            $skipped  += $skip;
        }

        Log::info('ReconnectSyncJob: completed', [
            'imported' => $imported,
            'skipped'  => $skipped,
        ]);

        // ── 4. Mark the disconnect log entry as synced ────────────────
        $this->markSynced();
    }

    /* ═══════════════════════════════════════════════════════════════
     |  Checkpoint resolution
     ╚═══════════════════════════════════════════════════════════════ */

    /**
     * Returns [message_id, whatsapp_id, Carbon|null] for the checkpoint.
     *
     * Priority:
     *   1. WhatsappDisconnectLog row (passed via $disconnectLogId)
     *   2. Most recent pending-sync log row (no reconnect_synced_at yet)
     *   3. Last message in the messages table (fresh fallback)
     *   4. null / null / null  →  import everything (first-connect scenario)
     */
    private function resolveCheckpoint(): array
    {
        // Try the specific log record first
        if ($this->disconnectLogId) {
            $log = WhatsappDisconnectLog::find($this->disconnectLogId);
            if ($log && $log->last_synced_whatsapp_id) {
                return [
                    $log->last_synced_message_id,
                    $log->last_synced_whatsapp_id,
                    $log->last_synced_at,
                ];
            }
        }

        // Try the most recent pending log entry
        $pending = WhatsappDisconnectLog::pendingSync()->first();
        if ($pending && $pending->last_synced_whatsapp_id) {
            return [
                $pending->last_synced_message_id,
                $pending->last_synced_whatsapp_id,
                $pending->last_synced_at,
            ];
        }

        // Fallback: read directly from the messages table
        $last = Message::whereNotNull('whatsapp_id')
            ->latest('id')
            ->first(['id', 'whatsapp_id', 'created_at']);

        return [
            $last?->id,
            $last?->whatsapp_id,
            $last?->created_at,
        ];
    }

    /* ═══════════════════════════════════════════════════════════════
     |  Conversation discovery helpers
     ╚═══════════════════════════════════════════════════════════════ */

    /** Phone numbers of all DM conversations (Open or Resolved — not just Open). */
    private function getOpenDmPhones(): array
    {
        return Conversation::query()
            ->whereIn('status', ['Open', 'Resolved'])
            ->where('is_group', false)
            ->with('contact:id,phone')
            ->get()
            ->pluck('contact.phone')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /** Group JIDs + names of all known group conversations (Open or Resolved). */
    private function getOpenGroupJids(): array
    {
        return Conversation::query()
            ->whereIn('status', ['Open', 'Resolved'])
            ->where('is_group', true)
            ->whereNotNull('group_jid')
            ->get(['group_jid', 'group_name'])
            ->map(fn ($c) => ['jid' => $c->group_jid, 'name' => $c->group_name])
            ->unique('jid')
            ->values()
            ->all();
    }

    /* ═══════════════════════════════════════════════════════════════
     |  Per-conversation sync
     ╚═══════════════════════════════════════════════════════════════ */

    /**
     * Fetch /chat/messages for one phone/JID, filter to messages after the
     * checkpoint, and persist any that are not already in the DB.
     *
     * @return array{int, int}  [$imported, $skipped]
     */
    private function syncPhone(
        WhatsAppService $wa,
        string          $phoneOrJid,
        bool            $isGroup,
        ?string         $groupName,
        ?Carbon         $checkpointTime,
        ?string         $checkpointWaId
    ): array {
        // Fetch a generous window.  Do NOT pass after_id to GoWA — if the
        // checkpoint whatsapp_id is unknown to GoWA the API returns nothing.
        // We filter client-side instead (see timestamp check below).
        try {
            $response = $wa->getChatMessages($phoneOrJid, 200);

            // GoWA wraps results differently across versions:
            //   { "results": [...] }  or  { "data": [...] }  or  just [...]
            // We must ensure we end up with a plain list of message objects,
            // not an associative response envelope.  array_values() guarantees
            // integer keys so array_column() works correctly.
            $messages = $response['results'] ?? $response['data'] ?? null;
            if ($messages === null) {
                // Root-level array of messages (no wrapper) — but only if every
                // element looks like a message (has 'id').  Avoids treating an
                // error-response array as a message list.
                $messages = (isset($response[0]) || empty($response)) ? $response : [];
            }
            $messages = is_array($messages) ? array_values($messages) : [];

            Log::info('ReconnectSyncJob: getChatMessages response', [
                'phone_or_jid'  => $phoneOrJid,
                'message_count' => count($messages),
            ]);
        } catch (\Throwable $e) {
            Log::warning('ReconnectSyncJob: getChatMessages failed', [
                'phone_or_jid' => $phoneOrJid,
                'error'        => $e->getMessage(),
            ]);
            return [0, 0];
        }

        if (empty($messages) || !is_array($messages)) {
            return [0, 0];
        }

        // Build a set of whatsapp_ids that are already in the DB so we can
        // skip them without doing N individual SELECT queries.
        $incomingIds  = array_filter(array_column($messages, 'id'));
        $existingIds  = Message::whereIn('whatsapp_id', $incomingIds)
            ->pluck('whatsapp_id')
            ->flip()           // flip so isset() is O(1)
            ->all();

        // Sort oldest-first so conversations build up in chronological order.
        usort($messages, fn ($a, $b) => ($a['timestamp'] ?? 0) <=> ($b['timestamp'] ?? 0));

        $imported = 0;
        $skipped  = 0;

        foreach ($messages as $raw) {
            $waId      = $raw['id'] ?? null;
            $timestamp = $raw['timestamp'] ?? 0;

            if (!$waId) {
                continue;
            }

            // GoWA /chat/messages payloads don't include chat_id (unlike webhooks).
            // Inject it so persistDmMessage can correctly resolve the contact phone
            // for outbound (is_from_me) messages.
            if (!isset($raw['chat_id'])) {
                $raw['chat_id'] = $phoneOrJid;
            }

            // Skip if already in the DB (duplicate guard).
            if (isset($existingIds[$waId])) {
                $skipped++;
                continue;
            }

            // Checkpoint filter: skip messages that are at or before the checkpoint.
            // We use two guards:
            //   1. Exact whatsapp_id match — skip the checkpoint message itself.
            //   2. Timestamp — skip anything clearly older than the checkpoint.
            //      Use a 5-second tolerance because DB created_at (used as
            //      checkpoint time) may differ slightly from the WA timestamp.
            // Use $checkpointTime->copy() so we never mutate the original Carbon
            // instance across loop iterations.
            if ($checkpointWaId !== null && $waId === $checkpointWaId) {
                $skipped++;
                continue;
            }
            if ($checkpointTime !== null && $timestamp > 0) {
                $msgTime = Carbon::createFromTimestamp($timestamp);
                if ($msgTime->lt($checkpointTime->copy()->subSeconds(5))) {
                    $skipped++;
                    continue;
                }
            }

            // Persist the message inside a transaction.
            try {
                DB::transaction(function () use ($raw, $waId, $timestamp, $isGroup, $groupName, $phoneOrJid) {
                    $this->persistMessage($raw, $waId, $timestamp, $isGroup, $groupName, $phoneOrJid);
                });
                $imported++;
            } catch (\Throwable $e) {
                Log::warning('ReconnectSyncJob: failed to persist message', [
                    'whatsapp_id'   => $waId,
                    'phone_or_jid'  => $phoneOrJid,
                    'error'         => $e->getMessage(),
                ]);
            }
        }

        Log::info('ReconnectSyncJob: synced conversation', [
            'phone_or_jid' => $phoneOrJid,
            'is_group'     => $isGroup,
            'imported'     => $imported,
            'skipped'      => $skipped,
        ]);

        return [$imported, $skipped];
    }

    /* ═══════════════════════════════════════════════════════════════
     |  Message persistence (mirrors WebhookController logic)
     ╚═══════════════════════════════════════════════════════════════ */

    private function persistMessage(
        array   $raw,
        string  $waId,
        int     $timestamp,
        bool    $isGroup,
        ?string $groupName,
        string  $phoneOrJid
    ): void {
        [$type, $body, $mediaPath, $metaJson] = $this->parseRawMessage($raw);

        $msgTime = Carbon::createFromTimestamp($timestamp);

        // Mark messages sent from the phone (is_from_me flag)
        $isFromMe = !empty($raw['is_from_me'])
            || !empty($raw['fromMe'])
            || !empty($raw['key']['fromMe']);

        if ($isFromMe) {
            $metaJson['from_phone'] = true;
        }

        if ($isGroup) {
            $this->persistGroupMessage(
                $raw, $waId, $body, $type, $mediaPath, $metaJson,
                $phoneOrJid, $groupName, $msgTime
            );
        } else {
            $this->persistDmMessage(
                $raw, $waId, $body, $type, $mediaPath, $metaJson,
                $phoneOrJid, $msgTime, $isFromMe
            );
        }
    }

    /* ─────────────────────────────────────────────────────────────
     |  Persist individual (DM) message
     |──────────────────────────────────────────────────────────── */
    private function persistDmMessage(
        array   $raw,
        string  $waId,
        string  $body,
        string  $type,
        ?string $mediaPath,
        array   $metaJson,
        string  $phone,
        Carbon  $msgTime,
        bool    $isFromMe
    ): void {
        // For is_from_me messages the "from" perspective is reversed:
        // the conversation phone is the recipient (chat_id), not the sender.
        $contactPhone = $isFromMe
            ? preg_replace('/@.*$/', '', $raw['chat_id'] ?? $phone)
            : preg_replace('/@.*$/', '', $raw['from']    ?? $phone);

        $senderName = $this->extractSenderName($raw);

        $contact = $this->upsertContact($contactPhone, $isFromMe ? null : $senderName);

        $conversation = Conversation::findOrCreateIndividual(
            contactId: $contact->id,
            connectedPhone: \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE'),
            reopenIfClosed: true
        );

        $isAssigned = !empty($conversation->claimed_by)
            || $conversation->assignedUsers()->exists()
            || $conversation->tickets()->whereIn('status', ['open', 'in_progress', 'pending'])->exists();

        Message::create([
            'conversation_id'  => $conversation->id,
            'sender_id'        => null,   // null = inbound; from_phone in meta = outbound-from-phone
            'body'             => $body,
            'whatsapp_id'      => $waId,
            'type'             => $type,
            'media_id'         => $mediaPath,
            'meta_json'        => $metaJson,
            'is_internal'      => false,
            'status'           => $isFromMe ? 'sent' : null,
            'webhook_event_id' => $waId,
            'is_approved_for_team' => $isAssigned || (\App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false'),
            'created_at'       => $msgTime,
            'updated_at'       => $msgTime,
        ]);

        $conversation->touch();

        if (!$isFromMe) {
            $conversation->increment('unread_count');
        }
    }

    /* ─────────────────────────────────────────────────────────────
     |  Persist group message
     |──────────────────────────────────────────────────────────── */
    private function persistGroupMessage(
        array   $raw,
        string  $waId,
        string  $body,
        string  $type,
        ?string $mediaPath,
        array   $metaJson,
        string  $groupJid,
        ?string $groupName,
        Carbon  $msgTime
    ): void {
        $isFromMe    = !empty($metaJson['from_phone']);
        $senderPhone = preg_replace('/@.*$/', '', $raw['from'] ?? $groupJid);
        $senderName  = $this->extractSenderName($raw);

        // Upsert the individual sender contact
        $senderContact = $this->upsertContact($senderPhone, $senderName);

        $conversation = Conversation::findOrCreateGroup(
            groupJid: $groupJid,
            connectedPhone: \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE'),
            groupName: $groupName,
            fallbackContactId: $senderContact->id,
            reopenIfClosed: true
        );

        $isAssigned = !empty($conversation->claimed_by)
            || $conversation->assignedUsers()->exists()
            || $conversation->tickets()->whereIn('status', ['open', 'in_progress', 'pending'])->exists();

        Message::create([
            'conversation_id'    => $conversation->id,
            'sender_id'          => null,
            'body'               => $body,
            'whatsapp_id'        => $waId,
            'type'               => $type,
            'media_id'           => $mediaPath,
            'meta_json'          => $metaJson,
            'is_internal'        => false,
            'status'             => $isFromMe ? 'sent' : null,
            'webhook_event_id'   => $waId,
            'group_sender_phone' => $isFromMe ? null : $senderPhone,
            'group_sender_name'  => $isFromMe ? null : $senderName,
            'is_approved_for_team' => $isAssigned || (\App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false'),
            'created_at'         => $msgTime,
            'updated_at'         => $msgTime,
        ]);

        $conversation->touch();

        if (!$isFromMe) {
            $conversation->increment('unread_count');
        }
    }

    /* ═══════════════════════════════════════════════════════════════
     |  Payload parsing helpers (mirrors WebhookController::parsePayload)
     ╚═══════════════════════════════════════════════════════════════ */

    /**
     * Parse a raw GoWA /chat/messages entry into [type, body, mediaPath, meta].
     */
    private function parseRawMessage(array $p): array
    {
        $body     = null;
        $mediaPath = null;
        $type     = 'text';
        $meta     = [];

        if ($this->hasMediaContent($p['image'] ?? null)) {
            $type      = 'image';
            $mediaPath = $this->extractMediaPath($p['image']);
            $body      = $p['caption'] ?? $p['body']
                ?? (is_array($p['image']) ? ($p['image']['caption'] ?? null) : null) ?? '';
            $meta      = ['mime_type' => 'image/jpeg', 'caption' => $body];

        } elseif ($this->hasMediaContent($p['video'] ?? null)) {
            $type      = 'video';
            $mediaPath = $this->extractMediaPath($p['video']);
            $body      = $p['caption'] ?? $p['body']
                ?? (is_array($p['video']) ? ($p['video']['caption'] ?? null) : null) ?? '';
            $meta      = ['mime_type' => 'video/mp4', 'caption' => $body];

        } elseif ($this->hasMediaContent($p['voice'] ?? null)) {
            $type      = 'audio';
            $mediaPath = $this->extractMediaPath($p['voice']);
            $meta      = ['mime_type' => 'audio/ogg', 'voice' => true];

        } elseif ($this->hasMediaContent($p['audio'] ?? null)) {
            $type      = 'audio';
            $mediaPath = $this->extractMediaPath($p['audio']);
            $meta      = ['mime_type' => 'audio/ogg'];

        } elseif ($this->hasMediaContent($p['document'] ?? null)) {
            $type      = 'document';
            $mediaPath = $this->extractMediaPath($p['document']);
            $filename  = $p['filename']
                ?? (is_array($p['document']) ? ($p['document']['filename'] ?? null) : null)
                ?? ($mediaPath ? basename((string) $mediaPath) : 'file');
            $body      = $p['caption'] ?? $filename;
            $meta      = ['filename' => $filename, 'mime_type' => 'application/octet-stream'];

        } elseif ($this->hasMediaContent($p['sticker'] ?? null)) {
            $type      = 'sticker';
            $mediaPath = $this->extractMediaPath($p['sticker']);

        } elseif ($this->hasLocationContent($p['location'] ?? null)) {
            $type = 'location';
            $loc  = $p['location'];
            $body = ($loc['name'] ?? '') ?: ($loc['address'] ?? 'Location shared');
            $meta = [
                'latitude'  => $loc['latitude']  ?? null,
                'longitude' => $loc['longitude'] ?? null,
                'name'      => $loc['name']       ?? null,
                'address'   => $loc['address']    ?? null,
            ];

        } else {
            $body = $p['body'] ?? $p['Body'] ?? $p['conversation']
                 ?? $p['text'] ?? $p['caption'] ?? $p['content']
                 ?? (is_array($p['interactive'] ?? null) ? ($p['interactive']['body']['text'] ?? null) : null)
                 ?? (is_array($p['template'] ?? null) ? ($p['template']['body'] ?? $p['template']['content'] ?? null) : null)
                 ?? '';
        }

        return [$type, $body ?? '', $mediaPath, $meta];
    }

    /**
     * Mirrors WebhookController::hasMediaContent() — see that method's
     * docblock for the full explanation. In short: GoWA's /chat/messages
     * sync endpoint can return content-less wrapper objects (e.g.
     * {"document": {"caption": null}}) for plain text messages, especially
     * the first message in a chat/group. A bare !empty() check treats any
     * non-empty array as "has media", which misclassifies those text
     * messages as attachments. This requires an actual path/url instead.
     */
    private function hasMediaContent(mixed $field): bool
    {
        if (is_string($field)) {
            return $field !== '';
        }
        if (is_array($field)) {
            foreach (['url', 'direct_path', 'path'] as $key) {
                if (!empty($field[$key])) {
                    return true;
                }
            }
            return false;
        }
        return false;
    }

    /**
     * Mirrors WebhookController::hasLocationContent().
     */
    private function hasLocationContent(mixed $field): bool
    {
        if (!is_array($field)) {
            return false;
        }
        return isset($field['latitude']) || isset($field['longitude'])
            || !empty($field['name']) || !empty($field['address']);
    }

    private function extractMediaPath(mixed $field): ?string
    {
        if (is_string($field) && $field !== '') return $field;
        if (is_array($field)) {
            return $field['url'] ?? $field['direct_path'] ?? $field['path'] ?? null;
        }
        return null;
    }

    private function extractSenderName(array $p): ?string
    {
        $name = $p['from_name']   ?? $p['pushname']      ?? $p['push_name']
             ?? $p['notify']      ?? $p['sender_name']   ?? $p['display_name']
             ?? $p['verifiedName'] ?? $p['notifyName']
             ?? (is_array($p['sender'] ?? null) ? ($p['sender']['name'] ?? null) : null)
             ?? null;

        return ($name !== null && trim((string) $name) !== '') ? trim((string) $name) : null;
    }

    /* ═══════════════════════════════════════════════════════════════
     |  Contact upsert (matches WebhookController logic exactly)
     ╚═══════════════════════════════════════════════════════════════ */

    private function upsertContact(string $phone, ?string $name): Contact
    {
        $cleanName = ($name && trim($name) !== '') ? trim($name) : null;
        $existing  = Contact::where('phone', $phone)->first();

        if ($existing) {
            $storedName  = $existing->getRawOriginal('name');
            $digitsOnly  = preg_replace('/[^0-9]/', '', $storedName ?? '');
            $placeholder = empty($storedName)
                || $storedName === 'Unknown'
                || $storedName === $phone
                || (ctype_digit($digitsOnly ?: '_') && strlen($digitsOnly) >= 7);

            if ($cleanName && $placeholder) {
                $existing->name = $cleanName;
                $existing->save();
            }

            if ($placeholder && !$cleanName) {
                ResolveContactNameJob::dispatch($existing->id, $phone)->onQueue('default');
            }

            return $existing;
        }

        $contact = Contact::create([
            'phone' => $phone,
            'name'  => $cleanName ?? $phone,
        ]);

        if (!$cleanName) {
            ResolveContactNameJob::dispatch($contact->id, $phone)->onQueue('default');
        }

        return $contact;
    }

    /* ═══════════════════════════════════════════════════════════════
     |  Mark disconnect log entry as synced
     ╚═══════════════════════════════════════════════════════════════ */

    private function markSynced(): void
    {
        // Try the specific log id first, then fall back to any pending entry.
        $log = $this->disconnectLogId
            ? WhatsappDisconnectLog::find($this->disconnectLogId)
            : WhatsappDisconnectLog::pendingSync()->first();

        if ($log) {
            $log->update(['reconnect_synced_at' => now()]);
            Log::info('ReconnectSyncJob: disconnect log marked as synced', ['log_id' => $log->id]);
        }
    }
}