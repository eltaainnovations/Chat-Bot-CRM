<?php

namespace App\Console\Commands;

use App\Models\Conversation;
use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MergeDuplicateGroups extends Command
{
    protected $signature = 'conversations:merge-duplicate-groups
                            {--dry-run : Preview duplicate groups without making database changes}';

    protected $description = 'Merge duplicate WhatsApp group conversations sharing the same group_jid and connected_phone';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $defaultPhone = Conversation::normalizeConnectedPhone(Setting::getEncrypted('GOWA_CONNECTED_PHONE'));

        $groups = Conversation::whereNotNull('group_jid')
            ->where('group_jid', '!=', '')
            ->withCount('messages')
            ->orderBy('id', 'asc')
            ->get();

        // Cluster by normalized (group_jid, connected_phone)
        $clusters = $groups->groupBy(function (Conversation $c) use ($defaultPhone) {
            $jid   = strtolower(trim((string) $c->group_jid));
            $phone = Conversation::normalizeConnectedPhone($c->connected_phone) ?? $defaultPhone ?? 'default';
            return "{$jid}|{$phone}";
        })->filter(fn ($items) => $items->count() > 1);

        if ($clusters->isEmpty()) {
            $this->info('No duplicate group conversations found.');
            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Found %d duplicate group cluster(s)%s.',
            $clusters->count(),
            $dryRun ? ' (DRY RUN — no changes will be made)' : ''
        ));

        $mergedGroups  = 0;
        $movedMessages = 0;

        foreach ($clusters as $key => $items) {
            [$jidKey, $phoneKey] = explode('|', $key, 2);

            // Pick primary: most messages first, then Open status, then oldest ID
            $sorted = $items->sort(function (Conversation $a, Conversation $b) {
                if ($a->messages_count !== $b->messages_count) {
                    return $b->messages_count <=> $a->messages_count;
                }
                $aOpen = $a->status === 'Open' ? 0 : 1;
                $bOpen = $b->status === 'Open' ? 0 : 1;
                if ($aOpen !== $bOpen) {
                    return $aOpen <=> $bOpen;
                }
                return $a->id <=> $b->id;
            })->values();

            /** @var Conversation $primary */
            $primary    = $sorted->first();
            $duplicates = $sorted->slice(1);

            $this->line(sprintf(
                '  Group "%s" (%s, phone=%s): keeping #%d (%d msgs), merging [%s]',
                $primary->group_name ?: $primary->group_jid,
                $primary->group_jid,
                $phoneKey,
                $primary->id,
                $primary->messages_count,
                $duplicates->map(fn ($d) => "#{$d->id} ({$d->messages_count} msgs)")->implode(', ')
            ));

            if ($dryRun) {
                continue;
            }

            DB::transaction(function () use ($primary, $duplicates, $phoneKey, &$mergedGroups, &$movedMessages) {
                $anyOpen      = $primary->status === 'Open';
                $anyPinned    = (bool) $primary->is_pinned;
                $anyFavourite = (bool) $primary->is_favourite;
                $totalUnread  = (int) $primary->unread_count;
                $mergedTags   = is_array($primary->tags) ? $primary->tags : [];
                $bestName     = $primary->group_name;
                $bestAvatar   = $primary->avatar_url;

                $existingWaIds = DB::table('messages')
                    ->where('conversation_id', $primary->id)
                    ->whereNotNull('whatsapp_id')
                    ->pluck('whatsapp_id')
                    ->flip()
                    ->all();

                foreach ($duplicates as $dup) {
                    $anyOpen      = $anyOpen || ($dup->status === 'Open');
                    $anyPinned    = $anyPinned || (bool) $dup->is_pinned;
                    $anyFavourite = $anyFavourite || (bool) $dup->is_favourite;
                    $totalUnread += (int) $dup->unread_count;

                    if (is_array($dup->tags)) {
                        $mergedTags = array_values(array_unique(array_merge($mergedTags, $dup->tags)));
                    }
                    if ((!$bestName || $bestName === $primary->group_jid) && $dup->group_name && $dup->group_name !== $dup->group_jid) {
                        $bestName = $dup->group_name;
                    }
                    if (!$bestAvatar && $dup->avatar_url) {
                        $bestAvatar = $dup->avatar_url;
                    }

                    // Move messages (skip duplicate whatsapp_id if already on primary)
                    $dupMessages = DB::table('messages')
                        ->where('conversation_id', $dup->id)
                        ->get(['id', 'whatsapp_id']);

                    foreach ($dupMessages as $m) {
                        if ($m->whatsapp_id && isset($existingWaIds[$m->whatsapp_id])) {
                            DB::table('messages')->where('id', $m->id)->delete();
                        } else {
                            DB::table('messages')
                                ->where('id', $m->id)
                                ->update(['conversation_id' => $primary->id]);
                            if ($m->whatsapp_id) {
                                $existingWaIds[$m->whatsapp_id] = true;
                            }
                            $movedMessages++;
                        }
                    }

                    // Merge conversation_user assignments
                    if (Schema::hasTable('conversation_user')) {
                        $assignedRows = DB::table('conversation_user')
                            ->where('conversation_id', $dup->id)
                            ->get();
                        foreach ($assignedRows as $row) {
                            DB::table('conversation_user')->insertOrIgnore([
                                'conversation_id' => $primary->id,
                                'user_id'         => $row->user_id,
                                'created_at'      => $row->created_at ?? now(),
                                'updated_at'      => $row->updated_at ?? now(),
                            ]);
                        }
                        DB::table('conversation_user')->where('conversation_id', $dup->id)->delete();
                    }

                    // Re-point child tables
                    foreach ([
                        'tickets',
                        'tasks',
                        'media_shares',
                        'scheduled_messages',
                        'template_notifications',
                        'whatsapp_template_usages',
                    ] as $table) {
                        if (Schema::hasTable($table) && Schema::hasColumn($table, 'conversation_id')) {
                            DB::table($table)
                                ->where('conversation_id', $dup->id)
                                ->update(['conversation_id' => $primary->id]);
                        }
                    }

                    // Delete duplicate conversation shell
                    DB::table('conversations')->where('id', $dup->id)->delete();
                    $mergedGroups++;
                }

                $latestMsgAt = DB::table('messages')
                    ->where('conversation_id', $primary->id)
                    ->max('created_at');

                DB::table('conversations')
                    ->where('id', $primary->id)
                    ->update([
                        'is_group'        => true,
                        'group_jid'       => trim((string) $primary->group_jid),
                        'group_name'      => $bestName,
                        'avatar_url'      => $bestAvatar,
                        'connected_phone' => $phoneKey !== 'default' ? $phoneKey : $primary->connected_phone,
                        'status'          => $anyOpen ? 'Open' : 'Closed',
                        'is_pinned'       => $anyPinned,
                        'is_favourite'    => $anyFavourite,
                        'unread_count'    => $totalUnread,
                        'tags'            => !empty($mergedTags) ? json_encode($mergedTags) : $primary->getRawOriginal('tags'),
                        'last_message_at' => $latestMsgAt ?? $primary->last_message_at,
                        'updated_at'      => now(),
                    ]);
            });
        }

        if ($dryRun) {
            $this->comment('Dry run complete. Re-run without --dry-run to apply the merge.');
        } else {
            $this->info("Done! Merged {$mergedGroups} duplicate group(s) and moved {$movedMessages} message(s).");
        }

        return self::SUCCESS;
    }
}
