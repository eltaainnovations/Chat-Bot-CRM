<?php

namespace App\Console\Commands;

use App\Models\Conversation;
use App\Services\WhatsAppService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Sync group names from GoWA for all group conversations that
 * have a null or missing group_name.
 *
 * Run:         php artisan whatsapp:sync-group-names
 * Re-sync all: php artisan whatsapp:sync-group-names --all
 * Debug raw:   php artisan whatsapp:sync-group-names --all --debug
 */
class SyncGroupNames extends Command
{
    protected $signature = 'whatsapp:sync-group-names
                            {--all   : Re-sync ALL groups, not just unnamed ones}
                            {--debug : Dump raw GoWA API responses to find the correct field names}';

    protected $description = 'Fetch group names from GoWA and update conversations that are missing them';

    public function handle(WhatsAppService $waService): int
    {
        $debug = (bool) $this->option('debug');

        $query = Conversation::where('is_group', true);

        if (! $this->option('all')) {
            $query->where(function ($q) {
                $q->whereNull('group_name')->orWhere('group_name', '');
            });
        }

        $conversations = $query->get();

        if ($conversations->isEmpty()) {
            $this->info('No group conversations need a name update.');
            return self::SUCCESS;
        }

        // ── Step 1: try the bulk /group list ─────────────────────────────
        $this->info('Fetching group list from GoWA…');
        $byJid = collect();

        try {
            $raw = $waService->listGroups();

            if ($debug) {
                $this->line('');
                $this->line('=== RAW /group response ===');
                $this->line(json_encode($raw, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                $this->line('===========================');
                $this->line('');
            }

            // GoWA wraps the list in various keys depending on version
            $groups = $raw['results'] ?? $raw['data'] ?? $raw['groups'] ?? (isset($raw[0]) ? $raw : []);

            $this->info('GoWA returned ' . count($groups) . ' group(s) in the list.');

            if ($debug && count($groups) > 0) {
                $this->line('First group item keys: ' . implode(', ', array_keys((array)$groups[0])));
                $this->line('First group item: ' . json_encode($groups[0], JSON_UNESCAPED_UNICODE));
            }

            // Index by bare JID number (strip @g.us/@s.whatsapp.net suffix)
            $byJid = collect($groups)->keyBy(function ($g) {
                $jid = $g['id'] ?? $g['jid'] ?? $g['group_id'] ?? $g['ID'] ?? '';
                return preg_replace('/@.*$/', '', (string) $jid);
            });

        } catch (\Throwable $e) {
            $this->warn('Bulk group list failed: ' . $e->getMessage());
        }

        // ── Step 2: per-conversation match + fallback ─────────────────────
        $updated = 0;
        $rows    = [];

        foreach ($conversations as $conv) {
            $jid     = $conv->group_jid ?? '';
            $bareJid = preg_replace('/@.*$/', '', $jid);
            $entry   = $byJid->get($bareJid);
            $name    = null;

            // Try to extract name from the list entry
            if ($entry) {
                $name = $entry['subject'] ?? $entry['name'] ?? $entry['title']
                     ?? $entry['Subject'] ?? $entry['Name'] ?? null;
            }

            // Fallback: call /group/info individually
            if (! $name) {
                try {
                    $info = $waService->getGroupInfo($jid);

                    if ($debug) {
                        $this->line("getGroupInfo({$jid}): " . json_encode($info, JSON_UNESCAPED_UNICODE));
                    }

                    // Unwrap results/data wrapper if present
                    $block = $info['results'] ?? $info['data'] ?? $info;
                    $name  = $block['subject'] ?? $block['name'] ?? $block['title']
                          ?? $block['Subject'] ?? $block['Name']  ?? null;

                    // Some GoWA versions nest deeper: results.data or results.group
                    if (! $name && is_array($block)) {
                        foreach ($block as $v) {
                            if (is_array($v)) {
                                $name = $v['subject'] ?? $v['name'] ?? $v['title'] ?? null;
                                if ($name) break;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('SyncGroupNames: getGroupInfo failed', [
                        'jid'   => $jid,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $rows[] = [
                $conv->id,
                $jid,
                $conv->group_name ?? '(null)',
                $name             ?? '(not found)',
                ($name && $name !== $conv->group_name) ? '✓' : '-',
            ];

            if ($name && $name !== $conv->group_name) {
                $conv->update(['group_name' => $name]);
                Cache::forget('gowa_group_name_' . md5($jid));
                $updated++;
            }
        }

        // ── Step 3: report ────────────────────────────────────────────────
        $this->newLine();
        $this->table(
            ['Conv ID', 'Group JID', 'Old Name', 'New Name', 'Updated'],
            $rows
        );
        $this->newLine();
        $this->info("Done — {$updated} group name(s) updated out of {$conversations->count()} checked.");

        if ($updated === 0 && ! $debug) {
            $this->line('');
            $this->comment('Tip: run with --debug to see the raw GoWA API response and find the correct field name.');
        }

        return self::SUCCESS;
    }
}