<?php

namespace App\Livewire;

use App\Models\WhatsappTemplate;
use App\Models\WhatsappTemplateUsage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Contact;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppDevice;
use Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;

class Dashboard extends Component
{
    public bool $isDeviceConnected = false;
    public ?string $activePhoneFilter = null;

    public function isWhatsAppConnected(bool $allowLiveSync = true): bool
    {
        return WhatsAppDevice::isAnyDeviceConnected($allowLiveSync);
    }

    public function checkConnectionStatus(bool $silent = false): void
    {
        \Illuminate\Support\Facades\Cache::forget('gowa_sync_conn_status_lock');
        $this->isDeviceConnected = $this->isWhatsAppConnected(true);
        if ($this->isDeviceConnected) {
            $this->dispatch('wa-connection-changed', status: 'connected');
            $this->dispatch('toast', message: 'WhatsApp device is connected!', type: 'success');
        } elseif (!$silent) {
            $this->dispatch('wa-connection-changed', status: 'disconnected');
            $this->dispatch('toast', message: 'WhatsApp device is still disconnected. Please scan QR or reconnect in Settings.', type: 'warning');
        }
    }

    #[On('wa-connection-changed')]
    #[On('wa-disconnected')]
    #[On('wa-connected')]
    #[On('config-saved')]
    #[On('inbox-refresh')]
    public function handleConnectionStatusChanged($status = null): void
    {
        $this->isDeviceConnected = $this->isWhatsAppConnected();
    }

    #[On('filter-by-connected-phone')]
    #[On('active-phone-filter-changed')]
    public function handleFilterByConnectedPhone($phone = null): void
    {
        if (is_array($phone)) {
            $phone = $phone['phone'] ?? null;
        }
        $this->activePhoneFilter = !empty($phone) ? (string)$phone : null;
    }

    public function selectPhoneFilter(?string $phone): void
    {
        $this->activePhoneFilter = !empty($phone) ? (string)$phone : 'all';
        session(['active_connected_phone' => $this->activePhoneFilter]);
    }

    public function mount(): void
    {
        $this->isDeviceConnected = $this->isWhatsAppConnected();
        $this->activePhoneFilter = request()->query('phone') ?? session('active_connected_phone');
    }

    public function markTaskDone($id)
    {
        \Illuminate\Support\Facades\Log::info("markTaskDone called with ID: $id by User: " . Auth::id());
        $task = \App\Models\TemplateNotification::where('user_id', Auth::id())
            ->where('id', $id)
            ->where('type', 'TASK')
            ->first();
        
        if ($task) {
            \Illuminate\Support\Facades\Log::info("Task found, updating is_read to true");
            $task->update(['is_read' => true]);
            $this->js("window.Toast.success('Task marked as done!');");
        } else {
            \Illuminate\Support\Facades\Log::warning("Task NOT found for ID: $id");
        }
    }

    /**
     * Compute reply rate and average response time for a team member.
     * Cached for 3 minutes for high performance.
     */
    private function getMemberReplyStats(int $userId): array
    {
        return Cache::remember("dashboard_member_reply_stats_{$userId}", 180, function () use ($userId) {
            // 1. Total replies sent by this member
            $repliesCount = Message::where('sender_id', $userId)
                ->where('is_internal', false)
                ->count();

            // 2. Average Response Time (Reply Speed)
            // Look up recent replies by this member and find the previous customer message
            $recentReplies = Message::where('sender_id', $userId)
                ->where('is_internal', false)
                ->orderByDesc('id')
                ->take(30)
                ->get(['id', 'conversation_id', 'created_at']);

            $delays = [];
            foreach ($recentReplies as $reply) {
                $prevInbound = Message::where('conversation_id', $reply->conversation_id)
                    ->whereNull('sender_id')
                    ->where('is_internal', false)
                    ->where('created_at', '<=', $reply->created_at)
                    ->orderByDesc('created_at')
                    ->first(['created_at']);

                if ($prevInbound && $prevInbound->created_at) {
                    $diff = $reply->created_at->diffInSeconds($prevInbound->created_at);
                    // Filter realistic response times: 0s to 48 hours
                    if ($diff >= 0 && $diff <= 172800) {
                        $delays[] = $diff;
                    }
                }
            }

            $avgReplyTime = null;
            if (!empty($delays)) {
                $avgSec = (int) round(array_sum($delays) / count($delays));
                if ($avgSec < 60) {
                    $avgReplyTime = '< 1m';
                } elseif ($avgSec < 3600) {
                    $avgReplyTime = round($avgSec / 60) . 'm';
                } elseif ($avgSec < 86400) {
                    $avgReplyTime = round($avgSec / 3600, 1) . 'h';
                } else {
                    $avgReplyTime = round($avgSec / 86400, 1) . 'd';
                }
            }

            // 3. Reply Rate (%)
            // Check conversations assigned to this member (via claimed_by or assignedUsers)
            $assignedConvIds = Conversation::where('claimed_by', $userId)
                ->orWhereHas('assignedUsers', fn($q) => $q->where('users.id', $userId))
                ->pluck('id');

            $replyRate = null;
            if ($assignedConvIds->isNotEmpty()) {
                $inboundConvs = Message::whereIn('conversation_id', $assignedConvIds)
                    ->whereNull('sender_id')
                    ->where('is_internal', false)
                    ->distinct('conversation_id')
                    ->count('conversation_id');

                $repliedConvs = Message::whereIn('conversation_id', $assignedConvIds)
                    ->where('sender_id', $userId)
                    ->where('is_internal', false)
                    ->distinct('conversation_id')
                    ->count('conversation_id');

                if ($inboundConvs > 0) {
                    $replyRate = min(100, (int) round(($repliedConvs / $inboundConvs) * 100));
                } else {
                    $replyRate = 100;
                }
            } elseif ($repliesCount > 0) {
                $replyRate = 100;
            }

            return [
                'replies_count'    => $repliesCount,
                'avg_reply_time'   => $avgReplyTime,
                'reply_rate'       => $replyRate,
                'reply_rate_label' => $replyRate !== null ? "{$replyRate}%" : '—',
            ];
        });
    }

    public function render()
    {
        $user    = Auth::user();
        $isAdmin = $user?->hasRole(['Super Admin', 'Admin']);

        $this->isDeviceConnected = $this->isWhatsAppConnected();

        // ── Connected Devices & Active Phone Scoping ──────────────
        $connectedDevices = WhatsAppDevice::where('status', 'connected')
            ->whereNotNull('phone_number')
            ->orderBy('slot_number')
            ->get();

        $connectedPhones = $connectedDevices->pluck('phone_number')
            ->map(fn($p) => trim((string)$p))
            ->filter()
            ->values()
            ->all();

        $primaryPhone  = Setting::getEncrypted('GOWA_CONNECTED_PHONE');
        $primaryStatus = Setting::getEncrypted('GOWA_CONNECTION_STATUS');
        if ($primaryPhone && $primaryStatus === 'connected' && !in_array($primaryPhone, $connectedPhones)) {
            $connectedPhones[] = $primaryPhone;
        }

        if (empty($connectedPhones) && $this->isDeviceConnected) {
            if ($primaryPhone) {
                $connectedPhones[] = $primaryPhone;
            }
        }

        if (empty($connectedPhones)) {
            $this->isDeviceConnected = false;
        }

        $filterPhone = $this->activePhoneFilter ?: session('active_connected_phone');
        if ($filterPhone && $filterPhone !== 'all' && !in_array($filterPhone, $connectedPhones)) {
            $filterPhone = null;
        }
        if (!$filterPhone) {
            $filterPhone = count($connectedPhones) > 1 ? 'all' : ($connectedPhones[0] ?? null);
        }

        $applyConnectedPhoneFilter = function ($q) use ($filterPhone, $connectedPhones) {
            if ($filterPhone && $filterPhone !== 'all') {
                $q->where('connected_phone', $filterPhone);
            } elseif (!empty($connectedPhones)) {
                $q->whereIn('connected_phone', $connectedPhones);
            } else {
                $q->whereRaw('1 = 0');
            }
        };

        // Template stats
        $templateStats = [
            'total'    => WhatsappTemplate::count(),
            'approved' => WhatsappTemplate::where('status', 'APPROVED')->count(),
            'pending'  => WhatsappTemplate::where('status', 'PENDING')->count(),
            'rejected' => WhatsappTemplate::where('status', 'REJECTED')->count(),
            'draft'    => WhatsappTemplate::where('status', 'DRAFT')->count(),
        ];

        // Recent template usages
        $recentUsages = WhatsappTemplateUsage::with(['template', 'user'])
            ->latest('sent_at')
            ->limit(5)
            ->get();

        // Most used templates
        $topTemplates = WhatsappTemplate::withCount('usages')
            ->where('status', 'APPROVED')
            ->orderByDesc('usages_count')
            ->limit(5)
            ->get();

        // ── WhatsApp "Channel" contacts to exclude everywhere ─────
        $channelContactIds = Cache::remember(
            'inbox_channel_contact_ids',
            300,
            fn() => Contact::where('phone', 'like', '120363%')->pluck('id')->all()
        );
        $excludeChannels = function ($q) use ($channelContactIds) {
            if (! empty($channelContactIds)) {
                $q->whereNotIn('contact_id', $channelContactIds);
            }
        };

        // Conversation stats — scoped to what this user can see and connected device
        $conversationStats = [
            'total'  => $this->isDeviceConnected ? Conversation::visibleTo($user)->tap($excludeChannels)->tap($applyConnectedPhoneFilter)->count() : 0,
            'open'   => $this->isDeviceConnected ? Conversation::visibleTo($user)->tap($excludeChannels)->tap($applyConnectedPhoneFilter)->where('status', 'Open')->count() : 0,
            'closed' => $this->isDeviceConnected ? Conversation::visibleTo($user)->tap($excludeChannels)->tap($applyConnectedPhoneFilter)->where('status', 'Closed')->count() : 0,
        ];

        // Messages in last 7 days (scoped to accessible conversations of connected device)
        $accessibleConvIds = $this->isDeviceConnected
            ? Conversation::visibleTo($user)->tap($excludeChannels)->tap($applyConnectedPhoneFilter)->pluck('id')
            : collect();

        $messagesThisWeek  = ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty())
            ? Message::whereIn('conversation_id', $accessibleConvIds)->where('created_at', '>=', now()->subDays(7))->count()
            : 0;

        // ── WhatsApp connection info (admin) ──────────────────────
        $waConnection = null;
        $avatarUrl = null;
        if ($isAdmin) {
            $activeDevice = null;
            if ($filterPhone && $filterPhone !== 'all') {
                $activeDevice = $connectedDevices->firstWhere('phone_number', $filterPhone);
            }
            if (!$activeDevice) {
                $activeDevice = $connectedDevices->first();
            }

            $status      = $this->isDeviceConnected ? 'connected' : 'disconnected';
            $phone       = $activeDevice?->phone_number ?? ($this->isDeviceConnected ? Setting::getEncrypted('GOWA_CONNECTED_PHONE', '') : '');
            $name        = $activeDevice?->display_name ?? ($this->isDeviceConnected ? Setting::getEncrypted('GOWA_DISPLAY_NAME', '') : '');
            $deviceId    = $activeDevice?->device_id ?? Setting::getEncrypted('GOWA_DEVICE_ID', '');
            $avatarUrl   = $activeDevice?->avatar_url ?? ($this->isDeviceConnected ? Setting::getEncrypted('GOWA_MY_AVATAR_URL', '') : '');

            if (!$this->isDeviceConnected || !$phone) {
                $avatarUrl = null;
            }
            if ($avatarUrl) {
                if (str_contains($avatarUrl, '/storage/')) {
                    $avatarUrl = asset(substr($avatarUrl, strpos($avatarUrl, 'storage/')));
                } elseif (request()->isSecure() && !str_contains($avatarUrl, 'localhost') && !str_contains($avatarUrl, '127.0.0.1')) {
                    $avatarUrl = str_replace('http://', 'https://', $avatarUrl);
                }
            }
            $isUuid = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', trim($name ?? ''));
            if ($isUuid) {
                $name = 'Prince';
            }
            $displayPhone = Contact::formatPhone($phone ?: null);
            $waConnection = [
                'status'     => $this->isDeviceConnected ? 'connected' : ($deviceId ? 'waiting' : 'disconnected'),
                'phone'      => $displayPhone,
                'device_id'  => $deviceId ?: null,
                'name'       => $name ?: null,
                'avatar_url' => $avatarUrl ?: null,
            ];
        }

        // ── Team members list (admin only) ────────────────────────
        $teamMembers = null;
        if ($isAdmin) {
            $teamMembers = User::with('roles')
                ->where('id', '!=', $user->id)
                ->orderByDesc('last_active_at')
                ->orderBy('name')
                ->get()
                ->map(function ($member) {
                    $words = preg_split('/\s+/u', trim($member->name), -1, PREG_SPLIT_NO_EMPTY);
                    $mInitials = '';
                    foreach (array_slice($words, 0, 2) as $w) {
                        $char = mb_substr($w, 0, 1, 'UTF-8');
                        if (preg_match('/[\p{L}\p{N}]/u', $char)) {
                            $mInitials .= mb_strtoupper($char, 'UTF-8');
                        }
                    }
                    if ($mInitials === '') {
                        $mInitials = mb_strtoupper(mb_substr($member->name, 0, 1, 'UTF-8'));
                    }

                    $replyStats = $this->getMemberReplyStats($member->id);

                    return [
                        'id'               => $member->id,
                        'name'             => $member->name,
                        'email'            => $member->email,
                        'role'             => $member->roles->first()->name ?? 'Team Member',
                        'initials'         => $mInitials,
                        'is_blocked'       => $member->is_blocked ?? false,
                        'last_active_at'   => $member->last_active_at,
                        'reply_rate'       => $replyStats['reply_rate'],
                        'reply_rate_label' => $replyStats['reply_rate_label'],
                        'avg_reply_time'   => $replyStats['avg_reply_time'],
                        'replies_count'    => $replyStats['replies_count'],
                    ];
                });
        }

        // ── Team-member personal stats ────────────────────────────
        $memberStats = null;
        if (! $isAdmin) {
            if ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty()) {
                $assignedConvIds = Conversation::where(function ($q) use ($user) {
                        $q->where('claimed_by', $user->id)
                          ->orWhereHas('assignedUsers', fn ($s) => $s->where('users.id', $user->id));
                    })
                    ->tap($applyConnectedPhoneFilter)
                    ->pluck('id');

                $taggedCount = Conversation::visibleTo($user)
                    ->tap($excludeChannels)
                    ->tap($applyConnectedPhoneFilter)
                    ->whereHas('assignedUsers', fn ($q) => $q->where('users.id', $user->id))
                    ->count();

                $memberStats = [
                    'assigned_total'    => $assignedConvIds->count(),
                    'assigned_open'     => Conversation::whereIn('id', $assignedConvIds)->where('status', 'Open')->count(),
                    'assigned_closed'   => Conversation::whereIn('id', $assignedConvIds)->where('status', 'Closed')->count(),
                    'my_messages_total' => Message::where('sender_id', $user->id)->whereIn('conversation_id', $accessibleConvIds)->count(),
                    'my_messages_7d'    => Message::where('sender_id', $user->id)->whereIn('conversation_id', $accessibleConvIds)->where('created_at', '>=', now()->subDays(7))->count(),
                    'tagged_total'      => $taggedCount,
                ];
            } else {
                $memberStats = [
                    'assigned_total'    => 0,
                    'assigned_open'     => 0,
                    'assigned_closed'   => 0,
                    'my_messages_total' => 0,
                    'my_messages_7d'    => 0,
                    'tagged_total'      => 0,
                ];
            }
        }

        // ── Current user initials for avatar ─────────────────────
        // If WA display name contains alphanumeric letters, use them; otherwise use user name (e.g. "Super Admin" -> "SA")
        $initialsSource = $user->name;
        if ($isAdmin && $waConnection && $waConnection['status'] === 'connected') {
            $cleanWaName = preg_replace('/[^\p{L}\p{N}\s]/u', '', $waConnection['name'] ?? '');
            if (trim($cleanWaName) !== '') {
                $initialsSource = trim($cleanWaName);
            }
        }

        $words = preg_split('/\s+/u', trim($initialsSource), -1, PREG_SPLIT_NO_EMPTY);
        $userInitials = '';
        foreach (array_slice($words, 0, 2) as $w) {
            $char = mb_substr($w, 0, 1, 'UTF-8');
            if (preg_match('/[\p{L}\p{N}]/u', $char)) {
                $userInitials .= mb_strtoupper($char, 'UTF-8');
            }
        }
        if ($userInitials === '') {
            $userInitials = mb_strtoupper(mb_substr($user->name, 0, 2, 'UTF-8'));
        }

        // ── 7-Day Message Traffic Chart ───────────────────────────
        $start7d = now()->subDays(6)->startOfDay();
        $chartData = [];
        for ($i = 6; $i >= 0; $i--) {
            $dObj = now()->subDays($i);
            $chartData[$dObj->format('Y-m-d')] = [
                'day'      => $dObj->format('D'),
                'date'     => $dObj->format('M j'),
                'inbound'  => 0,
                'outbound' => 0,
                'total'    => 0,
            ];
        }

        if ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty()) {
            $weekMsgs = Message::where('created_at', '>=', $start7d)
                ->whereIn('conversation_id', $accessibleConvIds)
                ->get(['created_at', 'sender_id']);

            foreach ($weekMsgs as $m) {
                $d = $m->created_at->format('Y-m-d');
                if (isset($chartData[$d])) {
                    if ($m->sender_id === null) {
                        $chartData[$d]['inbound']++;
                    } else {
                        $chartData[$d]['outbound']++;
                    }
                    $chartData[$d]['total']++;
                }
            }
        }

        $trafficList = array_values($chartData);
        $maxTraffic  = max(1, max(array_column($trafficList, 'total')));
        $totalTraffic = array_sum(array_column($trafficList, 'total'));
        $peakTrafficDay = collect($trafficList)->sortByDesc('total')->first();

        // ── Recent Active Conversations ───────────────────────────
        $recentChats = ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty())
            ? Conversation::visibleTo($user)
                ->tap($excludeChannels)
                ->tap($applyConnectedPhoneFilter)
                ->with(['contact', 'messages' => fn($q) => $q->latest()->limit(1)])
                ->orderByDesc('last_message_at')
                ->take(6)
                ->get()
                ->map(function ($c) {
                    $msg  = $c->messages->first();
                    $name = $c->is_group ? ($c->group_name ?: 'Group') : ($c->contact?->name ?: Contact::formatPhone($c->contact?->phone) ?: 'Contact');
                    if (!$c->is_group && $name !== 'Contact') {
                        $name = Contact::formatPhone($name) ?? $name;
                    }
                    return [
                        'id'           => $c->id,
                        'name'         => $name,
                        'is_group'     => (bool) $c->is_group,
                        'avatar'       => $c->avatar_url,
                        'status'       => $c->status,
                        'unread'       => $c->unread_count,
                        'last_message' => $msg?->body ? \Illuminate\Support\Str::limit($msg->body, 65) : '',
                        'last_type'    => $msg?->type ?? 'text',
                        'time'         => $c->last_message_at ? \Carbon\Carbon::parse($c->last_message_at)->diffForHumans(short: true) : '',
                        'tags'         => array_slice($c->all_tags, 0, 3),
                    ];
                })
            : collect();

        // ── Lead & Chat Tags Pipeline Breakdown ─────────────────────────
        $tagCounts = [];
        $countedContactIds = [];
        $totalTaggedEntities = 0;

        if ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty()) {
            $conversations = Conversation::visibleTo($user)
                ->tap($excludeChannels)
                ->tap($applyConnectedPhoneFilter)
                ->with('contact:id,tags')
                ->get(['id', 'contact_id', 'is_group', 'tags']);

            foreach ($conversations as $conv) {
                $tags = $conv->all_tags;
                if (!empty($tags)) {
                    $totalTaggedEntities++;
                    if ($conv->contact_id) {
                        $countedContactIds[] = (int) $conv->contact_id;
                    }
                    foreach ($tags as $t) {
                        $t = trim($t);
                        if ($t !== '') {
                            $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
                        }
                    }
                }
            }

            // Standalone contacts belonging to accessible conversations
            $standaloneContactsQuery = Contact::whereNotNull('tags')
                ->whereHas('conversations', fn($q) => $q->tap($applyConnectedPhoneFilter));
            if (!empty($countedContactIds)) {
                $standaloneContactsQuery->whereNotIn('id', array_unique($countedContactIds));
            }
            foreach ($standaloneContactsQuery->pluck('tags') as $tList) {
                if (is_array($tList) && !empty($tList)) {
                    $uniqueList = array_values(array_unique(array_filter($tList, fn($x) => trim($x) !== '')));
                    if (!empty($uniqueList)) {
                        $totalTaggedEntities++;
                        foreach ($uniqueList as $t) {
                            $t = trim($t);
                            $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
                        }
                    }
                }
            }
            arsort($tagCounts);
        }

        $totalContacts = ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty())
            ? Contact::whereHas('conversations', fn($q) => $q->tap($applyConnectedPhoneFilter))->count()
            : 0;

        // ── Media Type Distribution ──────────────────────────────
        $mediaCounts = ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty())
            ? Message::whereIn('conversation_id', $accessibleConvIds)
                ->select('type', DB::raw('count(*) as count'))
                ->groupBy('type')
                ->pluck('count', 'type')
                ->toArray()
            : [];
        $totalAllMsgs = max(1, array_sum($mediaCounts));

        // ── Pending Tasks (Mentions) ──────────────────────────────
        $pendingTasks = ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty())
            ? \App\Models\TemplateNotification::with(['conversation.contact'])
                ->where('user_id', $user->id)
                ->where('type', 'TASK')
                ->where('is_read', false)
                ->whereHas('conversation', fn($cq) => $cq->tap($applyConnectedPhoneFilter))
                ->latest()
                ->get()
            : collect();

        return view('livewire.dashboard', [
            'isAdmin'             => $isAdmin,
            'connectedDevices'    => $connectedDevices,
            'activePhoneFilter'   => $filterPhone,
            'pendingTasks'        => $pendingTasks,
            'templateStats'       => $templateStats,
            'recentUsages'        => $recentUsages,
            'topTemplates'        => $topTemplates,
            'conversationStats'   => $conversationStats,
            'messagesThisWeek'    => $messagesThisWeek,
            'memberStats'         => $memberStats,
            'waConnection'        => $waConnection,
            'teamMembers'         => $teamMembers,
            'userInitials'        => $userInitials,
            'avatarUrl'           => $avatarUrl,
            'trafficList'         => $trafficList,
            'maxTraffic'          => $maxTraffic,
            'totalTraffic'        => $totalTraffic,
            'peakTrafficDay'      => $peakTrafficDay,
            'recentChats'         => $recentChats,
            'tagCounts'           => $tagCounts,
            'totalContacts'       => $totalContacts,
            'totalTaggedEntities' => $totalTaggedEntities,
            'mediaCounts'         => $mediaCounts,
            'totalAllMsgs'        => $totalAllMsgs,
        ])->layout('layouts.whatsapp');
    }
}
