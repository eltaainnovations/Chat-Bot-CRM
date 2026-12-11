<?php

namespace App\Console\Commands;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\WhatsAppService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * BackfillMessages — recover content for Phase-1 stub messages
 * and fix contact names that were saved as phone numbers.
 *
 * Background
 * ──────────
 * GoWA sometimes fires two webhooks for one message:
 *   Phase 1 (immediate)  — only {id, from, chat_id, timestamp}   → stored as empty stub
 *   Phase 2 (~seconds later) — full {body, image, from_name, …}  → previously dropped as "duplicate"
 *
 * This command:
 *   1. Finds all inbound messages with empty body + no media_url (stubs)
 *   2. For each stub, calls GoWA's /chat/messages to re-fetch the conversation history
 *   3. Matches on whatsapp_id and patches the stub row with real content + media
 *   4. Also fixes every contact whose name is still their phone number
 *
 * Usage
 * ──────
 *   php artisan messages:backfill
 *   php artisan messages:backfill --dry-run          # preview, no DB writes
 *   php artisan messages:backfill --limit=100        # process at most 100 stubs
 *   php artisan messages:backfill --fix-names-only   # skip message patching, only fix names
 *   php artisan messages:backfill --days=30          # only stubs from last N days (default 90)
 */
class BackfillMessages extends Command
{
    protected $signature = 'messages:backfill
                            {--dry-run        : Preview without saving}
                            {--limit=500      : Max stubs to process}
                            {--days=90        : Only look at messages from last N days}
                            {--fix-names-only : Skip message patching, only fix contact names}';

    protected $description = 'Backfill empty stub messages and fix phone-number contact names';

    private WhatsAppService $wa;
    private bool $dryRun = false;

    // GoWA /chat/messages cache per conversation  phone → [waId => payload]
    private array $chatCache = [];

    public function handle(WhatsAppService $wa): int
    {
        $this->wa      = $wa;
        $this->dryRun  = (bool) $this->option('dry-run');
        $limit         = (int)  $this->option('limit');
        $days          = (int)  $this->option('days');
        $fixNamesOnly  = (bool) $this->option('fix-names-only');

        if ($this->dryRun) {
            $this->warn('DRY RUN — no changes will be saved.');
        }

        if (!$fixNamesOnly) {
            $this->backfillStubs($limit, $days);
        }

        $this->fixContactNames();

        return self::SUCCESS;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Step 1 — Patch empty stub messages
     |──────────────────────────────────────────────────────────── */
    private function backfillStubs(int $limit, int $days): void
    {
        $this->info('');
        $this->info('━━━ Step 1: Backfill empty stub messages ━━━');

        $cutoff = now()->subDays($days);

        // Stubs = inbound (sender_id null) + empty body + no media + has a whatsapp_id
        $stubs = Message::query()
            ->whereNull('sender_id')             // inbound only
            ->whereNotNull('whatsapp_id')        // must have a WA id to look up
            ->where(function ($q) {
                $q->whereNull('body')->orWhere('body', '');
            })
            ->whereNull('media_url')
            ->where('created_at', '>=', $cutoff)
            ->with('conversation.contact')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        $total   = $stubs->count();
        $patched = 0;
        $failed  = 0;

        if ($total === 0) {
            $this->info('  No stub messages found — nothing to backfill.');
            return;
        }

        $this->info("  Found {$total} stub message(s) to backfill.");
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        foreach ($stubs as $stub) {
            try {
                $result = $this->patchStub($stub);
                if ($result) {
                    $patched++;
                } else {
                    $failed++;
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::warning('BackfillMessages: exception patching stub', [
                    'message_id' => $stub->id,
                    'error'      => $e->getMessage(),
                ]);
            }
            $bar->advance();
        }

        $bar->finish();
        $this->line('');
        $this->info("  Patched: {$patched}  |  Could not resolve: {$failed}");
    }

    private function patchStub(Message $stub): bool
    {
        $conv    = $stub->conversation;
        $contact = $conv?->contact;
        if (!$conv || !$contact) {
            return false;
        }

        // Determine the phone to query GoWA with
        // For group messages, use group_jid; for DMs, use contact phone
        $isGroup   = (bool) $conv->is_group;
        $queryPhone = $isGroup
            ? ($conv->group_jid ?? $contact->getRawOriginal('phone'))
            : $contact->getRawOriginal('phone');

        if (!$queryPhone) {
            return false;
        }

        // Fetch (and cache) the conversation history from GoWA
        $history = $this->fetchChatHistory($queryPhone);
        if (empty($history)) {
            return false;
        }

        // Match the stub's whatsapp_id in the fetched history
        $waPayload = $history[$stub->whatsapp_id] ?? null;
        if (!$waPayload) {
            return false;
        }

        // Parse the retrieved payload the same way the webhook does
        [$type, $body, $mediaPath, $metaJson] = $this->parseGowaPayload($waPayload);

        $hasNewContent = ($type !== 'text' || $body !== '' || $mediaPath !== null);
        if (!$hasNewContent) {
            return false;  // GoWA also has no content for this message
        }

        // Extract sender name if present in the GoWA payload
        $senderName = $this->extractName($waPayload);

        $this->line('');
        $this->line(sprintf(
            '  ✅ msg#%d [%s] type=%s body=%s%s',
            $stub->id,
            $stub->whatsapp_id,
            $type,
            substr($body, 0, 40),
            ($body && strlen($body) > 40 ? '…' : '') . ($mediaPath ? ' [media]' : '')
        ));

        if (!$this->dryRun) {
            $patch = ['type' => $type];
            if ($body !== '')       $patch['body']      = $body;
            if ($mediaPath)         $patch['media_id']  = $mediaPath;
            if (!empty($metaJson))  $patch['meta_json'] = $metaJson;

            // Preserve group sender attribution if payload has it
            if ($isGroup) {
                $from = $waPayload['from'] ?? null;
                if ($from) {
                    $senderPhone = preg_replace('/@.*$/', '', $from);
                    if ($stub->group_sender_phone === null || $stub->group_sender_phone === '') {
                        $patch['group_sender_phone'] = $senderPhone;
                    }
                    if ($senderName && ($stub->group_sender_name === null || $stub->group_sender_name === '')) {
                        $patch['group_sender_name'] = $senderName;
                    }
                }
            }

            $stub->update($patch);

            // Trigger media download if applicable
            if ($mediaPath && in_array($type, ['image', 'video', 'audio', 'document', 'sticker', 'voice'])) {
                $this->downloadMedia($stub->fresh(), $mediaPath, $type);
            }

            // Update contact name if it's still a phone number placeholder
            if ($senderName && !$isGroup) {
                $this->maybeUpdateContactName($contact, $senderName);
            }
        }

        return true;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Step 2 — Fix phone-number contact names
     |──────────────────────────────────────────────────────────── */
    private function fixContactNames(): void
    {
        $this->info('');
        $this->info('━━━ Step 2: Fix phone-number contact names ━━━');

        // Contacts whose name looks like a phone number (all digits, 7+ chars)
        // or is blank/Unknown
        $contacts = Contact::all()->filter(function (Contact $c) {
            $raw = $c->getRawOriginal('name') ?? '';
            if (empty($raw) || $raw === 'Unknown') return true;
            $digits = preg_replace('/[^0-9]/', '', $raw);
            return (ctype_digit($digits ?: '_') && strlen($digits) >= 7);
        });

        $total   = $contacts->count();
        $fixed   = 0;
        $skipped = 0;

        if ($total === 0) {
            $this->info('  All contact names look good — nothing to fix.');
            return;
        }

        $this->info("  Found {$total} contact(s) with placeholder names.");
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        // Pre-fetch bulk contact list from GoWA (one call = much faster)
        $bulkNames = $this->fetchBulkContactNames();

        foreach ($contacts as $contact) {
            $phone   = $contact->getRawOriginal('phone');
            $oldName = $contact->getRawOriginal('name');
            $newName = $bulkNames[$phone] ?? null;

            // Fallback: individual /user/info
            if (!$newName) {
                $newName = $this->resolveNameForPhone($phone);
            }

            if ($newName && trim($newName) !== '') {
                $this->line('');
                $this->line("  ✅ {$phone}: " . ($oldName ?: '(empty)') . " → {$newName}" . ($this->dryRun ? ' [DRY]' : ''));
                if (!$this->dryRun) {
                    Contact::where('id', $contact->id)->update(['name' => $newName]);
                }
                $fixed++;
            } else {
                $skipped++;
            }

            $bar->advance();
        }

        $bar->finish();
        $this->line('');
        $this->info("  Fixed: {$fixed}  |  Could not resolve: {$skipped}");
    }

    /* ─────────────────────────────────────────────────────────────
     |  Helpers
     |──────────────────────────────────────────────────────────── */

    /** Fetch and cache /chat/messages for a phone, indexed by WA message ID. */
    private function fetchChatHistory(string $phone): array
    {
        if (isset($this->chatCache[$phone])) {
            return $this->chatCache[$phone];
        }

        try {
            // Fetch a generous window; most stubs are recent
            $resp    = $this->wa->getChatMessages($phone, 100);
            $list    = $resp['results'] ?? $resp['data'] ?? $resp ?? [];
            $indexed = [];

            foreach ((array) $list as $msg) {
                $id = $msg['id'] ?? null;
                if ($id) {
                    $indexed[$id] = $msg;
                }
            }

            $this->chatCache[$phone] = $indexed;
            return $indexed;
        } catch (\Throwable $e) {
            Log::warning('BackfillMessages: getChatMessages failed', [
                'phone' => $phone,
                'error' => $e->getMessage(),
            ]);
            $this->chatCache[$phone] = [];
            return [];
        }
    }

    /** Parse a raw GoWA message payload into [type, body, mediaPath, metaJson]. */
    private function parseGowaPayload(array $p): array
    {
        $body = $mediaPath = null;
        $type = 'text';
        $meta = [];

        if ($this->hasMediaContent($p['image'] ?? null)) {
            $type      = 'image';
            $mediaPath = $this->extractMediaPath($p['image']);
            $body      = $p['caption'] ?? $p['body'] ?? (is_array($p['image']) ? ($p['image']['caption'] ?? null) : null) ?? '';
            $meta      = ['mime_type' => 'image/jpeg', 'caption' => $body];
        } elseif ($this->hasMediaContent($p['video'] ?? null)) {
            $type      = 'video';
            $mediaPath = $this->extractMediaPath($p['video']);
            $body      = $p['caption'] ?? $p['body'] ?? (is_array($p['video']) ? ($p['video']['caption'] ?? null) : null) ?? '';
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
            $filename  = $p['filename'] ?? (is_array($p['document']) ? ($p['document']['filename'] ?? null) : null) ?? basename((string)$mediaPath) ?: 'file';
            $body      = $p['caption'] ?? $filename;
            $meta      = ['filename' => $filename, 'mime_type' => 'application/octet-stream'];
        } elseif ($this->hasMediaContent($p['sticker'] ?? null)) {
            $type      = 'sticker';
            $mediaPath = $this->extractMediaPath($p['sticker']);
        } else {
            $body = $p['body'] ?? $p['Body'] ?? $p['conversation'] ?? $p['text']
                 ?? $p['caption'] ?? $p['content'] ?? '';
        }

        return [$type, $body ?? '', $mediaPath, $meta];
    }

    /**
     * Mirrors WebhookController::hasMediaContent() — see that method's
     * docblock for the full explanation. GoWA's history endpoints can return
     * content-less wrapper objects (e.g. {"document": {"caption": null}})
     * for plain text messages. A bare !empty() check treats any non-empty
     * array as "has media", misclassifying text as an attachment. This
     * requires an actual path/url instead.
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

    private function extractMediaPath(mixed $field): ?string
    {
        if (is_string($field) && $field !== '') return $field;
        if (is_array($field)) return $field['url'] ?? $field['direct_path'] ?? $field['path'] ?? null;
        return null;
    }

    private function extractName(array $p): ?string
    {
        $name = $p['from_name'] ?? $p['pushname'] ?? $p['push_name'] ?? $p['notify']
             ?? $p['sender_name'] ?? $p['display_name'] ?? $p['verifiedName'] ?? $p['notifyName']
             ?? (is_array($p['sender'] ?? null) ? ($p['sender']['name'] ?? null) : null)
             ?? null;
        return ($name !== null && trim((string)$name) !== '') ? trim((string)$name) : null;
    }

    private function downloadMedia(Message $message, string $mediaPath, string $type): void
    {
        try {
            $gowaBase   = rtrim(config('gowa.api_url', env('GOWA_API_URL', 'http://127.0.0.1:3001')), '/');
            $gowaBase   = preg_replace('#^http(s)?://localhost(:|/|$)#i', 'http$1://127.0.0.1$2', $gowaBase);
            $url        = str_starts_with($mediaPath, 'http') ? $mediaPath : $gowaBase . '/' . ltrim($mediaPath, '/');
            $ext        = pathinfo($url, PATHINFO_EXTENSION) ?: 'bin';
            $storedPath = $this->wa->downloadAndStoreMedia($url, $ext);
            if ($storedPath) {
                $message->update(['media_url' => $storedPath]);
            }
        } catch (\Throwable $e) {
            Log::warning('BackfillMessages: media download failed', [
                'message_id' => $message->id,
                'error'      => $e->getMessage(),
            ]);
        }
    }

    private function maybeUpdateContactName(Contact $contact, string $name): void
    {
        $raw    = $contact->getRawOriginal('name') ?? '';
        $digits = preg_replace('/[^0-9]/', '', $raw);
        $isPlaceholder = empty($raw) || $raw === 'Unknown'
            || $raw === $contact->getRawOriginal('phone')
            || (ctype_digit($digits ?: '_') && strlen($digits) >= 7);

        if ($isPlaceholder && trim($name) !== '') {
            Contact::where('id', $contact->id)->update(['name' => trim($name)]);
        }
    }

    private function fetchBulkContactNames(): array
    {
        try {
            $resp = $this->wa->getMyContacts();
            $list = $resp['results'] ?? $resp['data'] ?? $resp ?? [];
            $map  = [];
            foreach ((array) $list as $c) {
                $jid  = $c['id'] ?? $c['jid'] ?? $c['phone'] ?? null;
                $name = $c['name'] ?? $c['notify'] ?? $c['push_name'] ?? $c['pushname'] ?? null;
                if ($jid && $name) {
                    $phone = preg_replace('/@.*$/', '', $jid);
                    $map[$phone] = trim($name);
                }
            }
            $this->info("  → Got " . count($map) . " named contacts from GoWA bulk list.");
            return $map;
        } catch (\Throwable $e) {
            $this->warn("  Could not fetch bulk contacts: " . $e->getMessage() . " — will use per-contact lookups.");
            return [];
        }
    }

    private function resolveNameForPhone(string $phone): ?string
    {
        // Try getUserInfo first
        try {
            $info = $this->wa->getUserInfo($phone);
            $data = $info['results'] ?? $info['data'] ?? $info;
            $name = $data['name'] ?? $data['push_name'] ?? $data['pushname']
                 ?? $data['verified_name'] ?? $data['notify'] ?? $data['verifiedName'] ?? null;
            if ($name && trim($name) !== '') return trim($name);
        } catch (\Throwable) {}

        // Try getBusinessProfile (WhatsApp Business accounts)
        try {
            $biz  = $this->wa->getBusinessProfile($phone);
            $data = $biz['results'] ?? $biz['data'] ?? $biz;
            $name = $data['verified_name'] ?? $data['verifiedName']
                 ?? $data['business_name'] ?? $data['businessName'] ?? $data['name'] ?? null;
            if ($name && trim($name) !== '') return trim($name);
        } catch (\Throwable) {}

        return null;
    }
}