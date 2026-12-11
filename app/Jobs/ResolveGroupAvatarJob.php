<?php

namespace App\Jobs;

use App\Models\Conversation;
use App\Services\WhatsAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * ResolveGroupAvatarJob
 *
 * Fetches and permanently caches group and community avatars in the background
 * via GoWA's /user/avatar?phone={group_jid} endpoint.
 */
class ResolveGroupAvatarJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 10;
    public int $timeout = 60;

    public function __construct(
        private readonly int $conversationId,
        private readonly string $groupJid
    ) {}

    public function handle(WhatsAppService $waService): void
    {
        $conversation = Conversation::find($this->conversationId);
        if (!$conversation || !$conversation->is_group) {
            return;
        }

        if (!empty($conversation->connected_phone)) {
            $waService = $waService->forPhone($conversation->connected_phone);
        }

        $needsName = Conversation::isPlaceholderGroupName($conversation->group_name, $this->groupJid);

        if (\Illuminate\Support\Facades\Cache::has('group_no_avatar_' . $this->groupJid) && !$needsName) {
            return;
        }

        // 1. Fetch group or community avatar if missing or needs refresh
        if (empty($conversation->avatar_url) || str_contains($conversation->avatar_url, 'pps.whatsapp.net')) {
            try {
                $avatarUrl = $waService->resolveGroupOrCommunityAvatar($this->groupJid);
                if ($avatarUrl) {
                    $conversation->avatar_url = $avatarUrl;
                    $conversation->save();

                    Log::channel('webhook')->info('ResolveGroupAvatarJob: avatar stored', [
                        'conversation_id' => $this->conversationId,
                        'group_jid'       => $this->groupJid,
                        'avatar_url'      => $conversation->avatar_url,
                    ]);
                } else {
                    // Group has no avatar on WhatsApp — remember for 24h
                    \Illuminate\Support\Facades\Cache::put('group_no_avatar_' . $this->groupJid, true, 86400);
                }
            } catch (\Throwable $e) {
                Log::channel('webhook')->debug('ResolveGroupAvatarJob: failed to fetch avatar', [
                    'group_jid' => $this->groupJid,
                    'error'     => $e->getMessage(),
                ]);
                \Illuminate\Support\Facades\Cache::put('group_no_avatar_' . $this->groupJid, true, 3600);
            }
        }

        // 2. Fetch group subject/name if missing or still a placeholder
        if ($needsName) {
            try {
                $info = $waService->getGroupInfo($this->groupJid);
                $entry = $info['results'] ?? $info['data'] ?? $info;
                $name = $entry['Name'] ?? $entry['subject'] ?? $entry['name'] ?? $entry['title'] ?? null;
                if ($name && !Conversation::isPlaceholderGroupName((string)$name, $this->groupJid)) {
                    $conversation->group_name = trim((string)$name);
                    $conversation->save();
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }
    }
}
