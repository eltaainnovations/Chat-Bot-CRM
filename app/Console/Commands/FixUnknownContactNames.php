<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Contact;
use App\Services\WhatsAppService;
use Illuminate\Support\Facades\Log;

/**
 * Fix all contacts whose name is 'Unknown' or empty by fetching
 * the real WhatsApp display name from GoWA.
 *
 * Usage:
 *   php artisan contacts:fix-names
 *   php artisan contacts:fix-names --dry-run      (preview without saving)
 *   php artisan contacts:fix-names --force         (also re-fetch non-Unknown names)
 */
class FixUnknownContactNames extends Command
{
    protected $signature = 'contacts:fix-names
                            {--dry-run : Preview changes without saving to database}
                            {--force   : Re-fetch names even for contacts that already have a name}
                            {--verbose_api : Show raw API responses for debugging}';

    protected $description = 'Fix contacts showing "Unknown" or phone-only names by fetching real names from GoWA (including business profiles)';

    public function handle(WhatsAppService $wa): int
    {
        $dryRun = $this->option('dry-run');
        $force  = $this->option('force');

        if ($dryRun) {
            $this->warn('DRY RUN — no changes will be saved.');
        }

        // ── Step 1: Pull the full contact list from GoWA in one call ─────────
        $this->info('Fetching contact list from GoWA (/user/my/contacts)...');
        $gowaContacts = [];

        try {
            $resp = $wa->getMyContacts();
            if ($this->option('verbose_api')) {
                $this->line('  [API] getMyContacts raw response: ' . json_encode($resp));
            }
            $list = $resp['results'] ?? $resp['data'] ?? $resp ?? [];

            foreach ((array) $list as $c) {
                // GoWA returns contacts as {id:"919xxx@s.whatsapp.net", name:"...", notify:"..."}
                $jid   = $c['id']     ?? $c['jid']    ?? $c['phone'] ?? null;
                $cName = $c['name']   ?? $c['notify'] ?? $c['push_name'] ?? null;

                if ($jid && $cName) {
                    // Normalise JID → plain phone number
                    $phone = preg_replace('/@.*$/', '', $jid);
                    $gowaContacts[$phone] = trim($cName);
                }
            }

            $this->info('  → Got ' . count($gowaContacts) . ' named contacts from GoWA.');
        } catch (\Exception $e) {
            $this->warn('  Could not fetch contact list: ' . $e->getMessage());
            $this->warn('  Will fall back to per-contact lookups.');
        }

        // ── Step 2: Find contacts to fix ──────────────────────────────────────
        $query = Contact::query();
        if (!$force) {
            // Also target contacts whose name is just their phone number
            // (the fallback stored when no name could be resolved at webhook time).
            $query->where(function ($q) {
                $q->where('name', 'Unknown')
                  ->orWhereNull('name')
                  ->orWhere('name', '')
                  ->orWhereRaw('name REGEXP "^[0-9]{7,}$"')  // purely numeric = phone stored as name
                  ->orWhereRaw('name = phone');                   // name literally equals phone column
            });
        }

        $contacts = $query->get();
        $total    = $contacts->count();

        if ($total === 0) {
            $this->info('No contacts need fixing.');
            return self::SUCCESS;
        }

        $this->info("Found {$total} contact(s) to process.");
        $fixed = 0;
        $skipped = 0;

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        foreach ($contacts as $contact) {
            $phone = $contact->getRawOriginal('phone');

            // ── Try the bulk list first ───────────────────────────────────────
            $newName = $gowaContacts[$phone] ?? null;

            // ── Fallback: call /user/info for this phone ──────────────────────
            if (!$newName) {
                try {
                    $info    = $wa->getUserInfo($phone);
                    if ($this->option('verbose_api')) {
                        $this->line("  [API] getUserInfo({$phone}): " . json_encode($info));
                    }
                    $data    = $info['results'] ?? $info['data'] ?? $info;
                    $newName = $data['name'] ?? $data['notify'] ?? $data['push_name']
                        ?? $data['pushname'] ?? $data['verified_name'] ?? $data['verifiedName'] ?? null;
                } catch (\Exception $e) {
                    $this->warn("  [ERR] getUserInfo({$phone}): " . $e->getMessage());
                }
            }

            // ── Fallback 2: getBusinessProfile for company accounts ───────────
            if (!$newName) {
                try {
                    $bizInfo = $wa->getBusinessProfile($phone);
                    if ($this->option('verbose_api')) {
                        $this->line("  [API] getBusinessProfile({$phone}): " . json_encode($bizInfo));
                    }
                    $bizData = $bizInfo['results'] ?? $bizInfo['data'] ?? $bizInfo;
                    $bizName = $bizData['verified_name'] ?? $bizData['verifiedName']
                        ?? $bizData['business_name'] ?? $bizData['businessName']
                        ?? $bizData['name'] ?? $bizData['description'] ?? null;
                    if ($bizName && trim((string) $bizName) !== '') {
                        $newName = trim((string) $bizName);
                    }
                } catch (\Exception $e) {
                    $this->warn("  [ERR] getBusinessProfile({$phone}): " . $e->getMessage());
                }
            }

            if ($newName && trim($newName) !== '') {
                $newName = trim($newName);

                if (!$dryRun) {
                    // Bypass the sanitizer accessor by updating the raw column directly
                    Contact::where('id', $contact->id)->update(['name' => $newName]);
                }

                $this->line('');
                $this->line(
                    "  ✅ {$phone}  " .
                    ($contact->getRawOriginal('name') ?: '(empty)') .
                    "  →  {$newName}" .
                    ($dryRun ? ' [DRY RUN]' : '')
                );
                $fixed++;
            } else {
                // Could not resolve — keep phone number as name so UI shows something useful
                if (!$dryRun) {
                    $currentName = $contact->getRawOriginal('name');
                    if ($currentName === 'Unknown' || empty($currentName)) {
                        Contact::where('id', $contact->id)->update(['name' => $phone]);
                    }
                }
                $skipped++;
            }

            $bar->advance();
        }

        $bar->finish();
        $this->line('');
        $this->info("Done. Fixed: {$fixed}  |  Could not resolve: {$skipped} (set to phone number)");

        if ($dryRun) {
            $this->warn('DRY RUN — run without --dry-run to apply changes.');
        }

        return self::SUCCESS;
    }
}