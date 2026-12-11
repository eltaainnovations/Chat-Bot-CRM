<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Shared contacts + chat-history sync logic, extracted so it can be called
 * SYNCHRONOUSLY from anywhere (Settings.php right after QR scan, or the
 * chat component's manual "Sync" button) without needing a queue worker.
 *
 * $onProgress is an optional callback: function(string $message): void
 * Pass $component->stream(...) wrapped in a closure if calling from a
 * Livewire component that wants live UI updates; pass null (or omit) to
 * */
class WhatsAppSyncService
{
    public function __construct(private WhatsAppService $waService) {}

    public function forService(WhatsAppService $waService): self
    {
        $clone = clone $this;
        $clone->waService = $waService;
        return $clone;
    }

    /**
     * @return array{0:int,1:int} [created, updated]
     */
    public function syncContacts(?callable $onProgress = null): array
    {
        $onProgress && $onProgress('Syncing contacts…');

        $raw = $this->waService->getMyContacts();

        Log::info('WA contacts raw response', [
            'top_level_keys' => is_array($raw) ? array_keys($raw) : gettype($raw),
        ]);

        $list = $raw['results'] ?? $raw['contacts'] ?? $raw['data'] ?? $raw ?? [];
        if (isset($list['data']) && is_array($list['data'])) {
            $list = $list['data'];
        }
        if (isset($list['contacts']) && is_array($list['contacts'])) {
            $list = $list['contacts'];
        }

        if (empty($list) || !is_array($list)) {
            Log::warning('syncContacts: list empty after unwrap', ['raw' => $raw]);
            return [0, 0];
        }

        $contacts = collect($list)
            ->map(function ($c) {
                if (!is_array($c)) return null;

                $jid = $c['jid'] ?? $c['JID'] ?? $c['Jid'] ?? $c['id'] ?? $c['ID']
                    ?? $c['phone'] ?? $c['Phone'] ?? '';

                $name = $c['name'] ?? $c['Name'] ?? $c['fullName'] ?? $c['FullName']
                    ?? $c['pushname'] ?? $c['PushName'] ?? $c['Pushname']
                    ?? $c['notify'] ?? $c['Notify'] ?? $c['first_name'] ?? '';

                $phone = preg_replace('/[^0-9]/', '', preg_replace('/@.*/', '', (string) $jid));

                return ['phone' => $phone, 'name' => trim((string) $name)];
            })
            ->filter(fn ($c) => $c && strlen($c['phone']) >= 10)
            ->unique('phone')
            ->values()
            ->toArray();

        if (empty($contacts)) {
            return [0, 0];
        }

        $created = 0;
        $updated = 0;

        foreach ($contacts as $c) {
            if ($c['name'] === '' || strcasecmp($c['name'], 'Our WhatsApp') === 0) continue;

            $contact = Contact::firstOrNew(['phone' => $c['phone']]);
            $isNew = !$contact->exists;

            $storedName = $contact->getRawOriginal('name');
            $digitsOnly = preg_replace('/[^0-9]/', '', $storedName ?? '');
            $shouldUpdate = $isNew
                || empty($storedName)
                || $storedName === $c['phone']
                || $storedName === 'Unknown'
                || strcasecmp((string)$storedName, 'Our WhatsApp') === 0
                || (ctype_digit($digitsOnly ?: '_') && strlen($digitsOnly) >= 7);

            if ($shouldUpdate) {
                $contact->name = $c['name'];
            }

            $contact->save();

            $isNew ? $created++ : $updated++;
        }

        return [$created, $updated];
    }

    /**
     * @return array{convCount:int,msgCount:int,skipped:int}
     */
    public function syncHistory(int $sinceHours = 24, ?callable $onProgress = null): array
    {
        $onProgress && $onProgress('Fetching chat list…');

        $to   = now('Asia/Kolkata');
        $from = $to->copy()->subHours($sinceHours);

        Log::info('syncHistory: window', [
            'from' => $from->format('d-m-Y H:i:s'),
            'to'   => $to->format('d-m-Y H:i:s'),
        ]);

        $chats = [];
        $page  = 1;
        $pageSize = 100;
        while (true) {
            $resp = $this->waService->getChatList('', $page, $pageSize);
            $pageData = $resp['results']['data'] ?? [];
            if (empty($pageData)) break;
            $chats = array_merge($chats, $pageData);
            if (count($pageData) < $pageSize) break;
            $page++;
            if ($page > 20) break;
        }

        if (empty($chats)) {
            Log::warning('syncHistory: empty chat list');
            return ['convCount' => 0, 'msgCount' => 0, 'skipped' => 0];
        }

        $totalChats = count($chats);
        $convCount = 0;
        $msgCount  = 0;
        $skipped   = 0;
        $loggedSample = false;

        foreach ($chats as $index => $chat) {
            $jid  = $chat['jid'] ?? null;
            $name = $chat['name'] ?? null;
            if (!$jid) continue;

            $onProgress && $onProgress(
                'Syncing "' . ($name ?: $jid) . '" (' . ($index + 1) . "/{$totalChats})"
            );

            if (str_contains($jid, '@newsletter') || $jid === 'status@broadcast') {
                $skipped++;
                continue;
            }

            $isGroup = str_contains($jid, '@g.us');

            $messages = $this->waService->getAllChatMessages($jid, 100, $from, $to);

            if (!$loggedSample && !empty($messages)) {
                Log::info('syncHistory: RAW SAMPLE MESSAGE', ['sample' => $messages[0]]);
                $loggedSample = true;
            }

            if (empty($messages)) {
                $skipped++;
                continue;
            }

            usort($messages, function ($a, $b) {
                $tsA = $a['timestamp'] ?? null;
                $tsB = $b['timestamp'] ?? null;
                if (!$tsA || !$tsB) return 0;
                try {
                    $tA = \Carbon\Carbon::parse($tsA)->getPreciseTimestamp(6);
                    $tB = \Carbon\Carbon::parse($tsB)->getPreciseTimestamp(6);
                    return $tA <=> $tB;
                } catch (\Exception $e) {
                    return 0;
                }
            });

            $phone = preg_replace('/@.*$/', '', $jid);

            $connectedPhone = null;
            if (!empty($this->waService->deviceId)) {
                $connectedPhone = \App\Models\WhatsAppDevice::where('device_id', $this->waService->deviceId)->value('phone_number');
            }
            if (!$connectedPhone) {
                $connectedPhone = \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE');
            }

            if ($isGroup) {
                if (Conversation::isPlaceholderGroupName($name, $jid)) {
                    try {
                        $gInfo = $this->waService->getGroupInfo($jid);
                        $gEntry = $gInfo['results'] ?? $gInfo['data'] ?? $gInfo;
                        $fetchedName = $gEntry['Name'] ?? $gEntry['subject'] ?? $gEntry['name'] ?? $gEntry['title'] ?? null;
                        if ($fetchedName && !Conversation::isPlaceholderGroupName((string) $fetchedName, $jid)) {
                            $name = trim((string) $fetchedName);
                        }
                    } catch (\Throwable $e) {
                        // ResolveGroupAvatarJob will retry in background
                    }
                }
                $conversation = Conversation::findOrCreateGroup(
                    groupJid: $jid,
                    connectedPhone: $connectedPhone,
                    groupName: $name,
                    fallbackContactId: null,
                    reopenIfClosed: false
                );
            } else {
                $contact = Contact::firstOrCreate(
                    ['phone' => $phone],
                    ['name' => $name ?: $phone]
                );
                if ($name && (empty($contact->name) || $contact->name === $phone)) {
                    $contact->update(['name' => $name]);
                }
                $conversation = Conversation::findOrCreateIndividual(
                    contactId: $contact->id,
                    connectedPhone: $connectedPhone,
                    reopenIfClosed: false
                );
            }
            $convCount++;

            $storedForThisChat = 0;
            $latestMsgTime = null;

            foreach ($messages as $m) {
                $waId = $m['id'] ?? null;
                if (!$waId) continue;
                if (Message::where('whatsapp_id', $waId)->exists()) continue;

                $msgChatJid = $m['chat_jid'] ?? null;
                if ($msgChatJid !== null && $msgChatJid !== $jid) continue;

                $fromMe = $m['is_from_me'] ?? $m['IsFromMe'] ?? $m['from_me'] ?? $m['FromMe'] ?? false;
                $fromMe = filter_var($fromMe, FILTER_VALIDATE_BOOLEAN);

                if (!$isGroup && !$fromMe) {
                    $senderJid = $m['sender_jid'] ?? null;
                    if ($senderJid && $senderJid !== $jid) continue;
                }

                $ts = $m['timestamp'] ?? null;
                if (!$ts) continue;

                try {
                    $msgTime = \Carbon\Carbon::parse($ts)->setTimezone('Asia/Kolkata');
                } catch (\Exception $e) {
                    continue;
                }

                if ($msgTime->lt($from) || $msgTime->gt($to)) continue;

                $metaJson = ['history_sync' => true];
                if ($fromMe) {
                    $metaJson['from_phone'] = true;
                }

                $isAssigned = !empty($conversation->claimed_by)
                    || $conversation->assignedUsers()->exists()
                    || $conversation->tickets()->whereIn('status', ['open', 'in_progress', 'pending'])->exists();

                Message::create([
                    'conversation_id' => $conversation->id,
                    'sender_id'       => null,
                    'body'            => $m['content'] ?? '',
                    'type'            => !empty($m['media_type']) ? $m['media_type'] : 'text',
                    'whatsapp_id'     => $waId,
                    'status'          => $fromMe ? 'sent' : 'received',
                    'is_internal'     => false,
                    'meta_json'       => $metaJson,
                    'is_approved_for_team' => $isAssigned || (\App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false'),
                    'created_at'      => $msgTime,
                    'updated_at'      => $msgTime,
                ]);
                $msgCount++;
                $storedForThisChat++;

                if (!$latestMsgTime || $msgTime->gt($latestMsgTime)) {
                    $latestMsgTime = $msgTime;
                }
            }

            if ($storedForThisChat > 0 && $latestMsgTime) {
                $conversation->updated_at = $latestMsgTime;
                $conversation->save();
            }
        }

        return ['convCount' => $convCount, 'msgCount' => $msgCount, 'skipped' => $skipped];
    }

    /**
     * Convenience: run both, in order, synchronously. Safe to call from
     * anywhere — no queue, no Livewire dependency.
     */
    public function syncAll(int $sinceHours = 24, ?callable $onProgress = null): array
    {
        [$created, $updated] = $this->syncContacts($onProgress);
        $history = $this->syncHistory($sinceHours, $onProgress);

        return [
            'contactsCreated' => $created,
            'contactsUpdated' => $updated,
            'convCount'       => $history['convCount'],
            'msgCount'        => $history['msgCount'],
            'skipped'         => $history['skipped'],
        ];
    }
}