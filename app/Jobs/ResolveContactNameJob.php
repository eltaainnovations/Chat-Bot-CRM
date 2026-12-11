<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Services\WhatsAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * ResolveContactNameJob
 *
 * Resolves a contact's display name in the background via GoWA API calls
 * (getUserInfo + getBusinessProfile) so the webhook handler can return
 * instantly without blocking on slow API responses.
 *
 * Dispatched by WebhookController::upsertContact() whenever a contact
 * is created or found with a placeholder name (empty / phone number / 'Unknown').
 */
class ResolveContactNameJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Number of times the job may be attempted.
     * GoWA may be temporarily busy, so give it a couple of retries.
     */
    public int $tries = 3;

    /**
     * Seconds to wait before retrying.
     */
    public int $backoff = 10;

    /**
     * Maximum seconds the job is allowed to run.
     * Two API calls × up to 30s each + margin.
     */
    public int $timeout = 90;

    public function __construct(
        private readonly int    $contactId,
        private readonly string $phone
    ) {}

    public function handle(WhatsAppService $waService): void
    {
        $contact = Contact::find($this->contactId);
        if (!$contact) {
            return; // contact was deleted — nothing to do
        }

        // ── Step 1: Resolve name if placeholder ───────────────────────────
        $storedName    = $contact->getRawOriginal('name');
        $digitsOnly    = preg_replace('/[^0-9]/', '', $storedName ?? '');
        $isPlaceholder = empty($storedName)
            || $storedName === 'Unknown'
            || strcasecmp((string)$storedName, 'Our WhatsApp') === 0
            || $storedName === $this->phone
            || (ctype_digit($digitsOnly ?: '_') && strlen($digitsOnly) >= 7);

        if ($isPlaceholder) {
            $name = null;

            // 1a: Check address book contacts (/user/my/contacts) FIRST
            // This contains the exact saved name in the connected phone's address book!
            try {
                $raw = $waService->getMyContacts();
                $list = $raw['results'] ?? $raw['contacts'] ?? $raw['data'] ?? $raw ?? [];
                if (isset($list['data']) && is_array($list['data'])) {
                    $list = $list['data'];
                }
                if (isset($list['contacts']) && is_array($list['contacts'])) {
                    $list = $list['contacts'];
                }
                $cleanTargetPhone = preg_replace('/[^0-9]/', '', $this->phone);
                foreach ((array) $list as $cItem) {
                    if (!is_array($cItem)) continue;
                    $cJid = (string) ($cItem['jid'] ?? $cItem['JID'] ?? $cItem['id'] ?? $cItem['phone'] ?? '');
                    $cPhone = preg_replace('/[^0-9]/', '', preg_replace('/@.*$/', '', $cJid));
                    if ($cPhone === $cleanTargetPhone && !empty($cItem['name']) && trim((string)$cItem['name']) !== '') {
                        $candidate = trim((string)$cItem['name']);
                        if (strcasecmp($candidate, 'Our WhatsApp') !== 0) {
                            $name = $candidate;
                            break;
                        }
                    }
                }
            } catch (\Throwable $e) {}

            // 1b: getUserInfo (push_name / verified_name) if not found in address book
            if (!$name || trim($name) === '') {
                try {
                    $info    = $waService->getUserInfo($this->phone);
                    $results = $info['results'] ?? $info['data'] ?? $info;
                    $row     = isset($results['data'][0]) && is_array($results['data'][0])
                        ? $results['data'][0]
                        : $results;

                    $candidate = $row['verified_name']
                        ?? $row['verifiedName']
                        ?? $row['push_name']
                        ?? $row['pushname']
                        ?? $row['name']
                        ?? $row['notify']
                        ?? null;

                    if ($candidate !== null) {
                        $candidate = trim((string) $candidate);
                        $cDigits   = preg_replace('/[^0-9]/', '', $candidate);
                        // Use candidate if not just phone digits and not 'Our WhatsApp'
                        if ($candidate !== '' && strcasecmp($candidate, 'Our WhatsApp') !== 0 && (!ctype_digit($cDigits) || strlen($cDigits) < 7)) {
                            $name = $candidate;
                        }
                    }

                    // If still no real name, check status for company name (e.g. "JioMart")
                    if (!$name && !empty($row['status'])) {
                        $statusCandidate = trim((string) $row['status']);
                        $genericStatuses = [
                            'hey there! i am using whatsapp.',
                            'busy',
                            'at work',
                            'in a meeting',
                            'at school',
                            'at the movies',
                            'battery about to die',
                            'can\'t talk, whatsapp only',
                            'sleeping',
                            'urgent calls only',
                        ];
                        if ($statusCandidate !== '' && !in_array(strtolower($statusCandidate), $genericStatuses, true) && mb_strlen($statusCandidate) <= 60) {
                            $name = $statusCandidate;
                        }
                    }
                } catch (\Throwable $e) {
                    Log::channel('webhook')->debug('ResolveContactNameJob: getUserInfo failed', [
                        'phone' => $this->phone,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // 1c: getBusinessProfile (if still no company name)
            if (!$name || trim($name) === '') {
                try {
                    $bizInfo    = $waService->getBusinessProfile($this->phone);
                    $bizResults = $bizInfo['results'] ?? $bizInfo['data'] ?? $bizInfo;
                    $bizRow     = isset($bizResults['data'][0]) && is_array($bizResults['data'][0])
                        ? $bizResults['data'][0]
                        : $bizResults;

                    $bizName = $bizRow['verified_name']
                        ?? $bizRow['verifiedName']
                        ?? $bizRow['business_name']
                        ?? $bizRow['businessName']
                        ?? $bizRow['name']
                        ?? null;

                    if ($bizName && trim((string) $bizName) !== '') {
                        $candidate = trim((string) $bizName);
                        $cDigits   = preg_replace('/[^0-9]/', '', $candidate);
                        if (!ctype_digit($cDigits) || strlen($cDigits) < 7) {
                            $name = $candidate;
                        }
                    }
                } catch (\Throwable $e) {
                    Log::channel('webhook')->debug('ResolveContactNameJob: getBusinessProfile failed', [
                        'phone' => $this->phone,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // 1d: Check chat_info from GoWA (/chat/{jid}/messages) - resolves verified company names (Amazon, Zepto, Acko India, etc.)
            if (!$name || trim($name) === '') {
                try {
                    $cleanTargetPhone = preg_replace('/[^0-9]/', '', $this->phone);
                    $chatRes = $waService->getChatMessages($cleanTargetPhone . '@s.whatsapp.net', 1);
                    $chatName = $chatRes['results']['chat_info']['name'] ?? null;
                    if ($chatName && trim((string)$chatName) !== '') {
                        $candidate = trim((string)$chatName);
                        $cDigits   = preg_replace('/[^0-9]/', '', $candidate);
                        if (!ctype_digit($cDigits) || strlen($cDigits) < 7) {
                            $name = $candidate;
                        }
                    }
                } catch (\Throwable $e) {
                    // silently continue
                }
            }

            // Save resolved name
            if ($name && trim($name) !== '') {
                $contact->refresh();
                $contact->name = $name;
                $contact->save();

                Log::channel('webhook')->info('ResolveContactNameJob: name resolved', [
                    'contact_id' => $this->contactId,
                    'phone'      => $this->phone,
                    'name'       => $name,
                ]);
            }
        }

        // ── Step 2: Fetch and store avatar locally ───────────────────────
        $needsAvatar = is_null($contact->avatar_url)
            || is_null($contact->avatar_fetched_at)
            || str_contains($contact->avatar_url, 'pps.whatsapp.net')
            || $contact->avatar_fetched_at->lt(now()->subDays(7));

        if ($needsAvatar) {
            try {
                $avatarUrl = $waService->resolveContactAvatar($this->phone);
                if ($avatarUrl) {
                    $contact->avatar_url = $avatarUrl;
                }
                $contact->avatar_fetched_at = now();
                $contact->save();

                Log::channel('webhook')->info('ResolveContactNameJob: avatar stored', [
                    'contact_id' => $this->contactId,
                    'phone'      => $this->phone,
                    'has_avatar' => !is_null($contact->avatar_url),
                ]);
            } catch (\Throwable $e) {
                Log::channel('webhook')->debug('ResolveContactNameJob: avatar fetch failed', [
                    'phone' => $this->phone,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}