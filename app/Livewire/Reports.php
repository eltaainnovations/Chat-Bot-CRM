<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\User;
use App\Models\Message;
use App\Models\Conversation;
use App\Models\Contact;
use App\Models\CannedReply;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Livewire\Attributes\On;

class Reports extends Component
{
    use WithPagination;

    public bool $isDeviceConnected = false;
    public ?string $activePhoneFilter = null;

    // ── Time range filter ─────────────────────────────────────────
    public string $dateRange = '7d'; // 'today', '7d', '30d', 'month', 'all'

    // ── Chat Log filters ──────────────────────────────────────────
    public string $searchDate     = '';
    public string $searchKeyword  = '';
    public string $searchAgentId  = '';
    public string $searchType     = '';

    // ── Canned Replies ────────────────────────────────────────────
    public bool   $isAddingReply  = false;
    public string $replyTitle     = '';
    public string $replyBody      = '';
    public ?int   $editingReplyId = null;

    // ── Active tab ────────────────────────────────────────────────
    public string $activeTab = 'overview';

    protected $queryString = [
        'activeTab',
        'dateRange',
        'searchDate',
        'searchKeyword',
        'searchAgentId',
        'searchType',
    ];

    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;
        $this->resetPage();
    }

    public function isWhatsAppConnected(bool $allowLiveSync = true): bool
    {
        return \App\Models\WhatsAppDevice::isAnyDeviceConnected($allowLiveSync);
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
            $this->dispatch('toast', message: 'WhatsApp device is still offline. Please connect in Settings.', type: 'warning');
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

    /* ── Export CSV ──────────────────────────────────────────────── */
    public function exportCsv(): StreamedResponse
    {
        $fileName = 'whatsapp-crm-report-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['ID', 'Date & Time', 'Sender / Contact', 'Direction', 'Type', 'Message Body', 'Status']);

            $accessibleConvIds = $this->isWhatsAppConnected()
                ? Conversation::whereNotNull('connected_phone')
                    ->whereHas('device', fn($q) => $q->where('status', 'connected'))
                    ->pluck('id')
                : collect();

            Message::with(['sender', 'conversation.contact'])
                ->when(!$this->isWhatsAppConnected() || $accessibleConvIds->isEmpty(), fn($q) => $q->whereRaw('1 = 0'))
                ->when($this->isWhatsAppConnected() && $accessibleConvIds->isNotEmpty(), fn($q) => $q->whereIn('conversation_id', $accessibleConvIds))
                ->latest()
                ->chunk(500, function ($messages) use ($handle) {
                    foreach ($messages as $msg) {
                        $direction = $msg->sender_id ? ($msg->is_internal ? 'Internal Note' : 'Outbound') : 'Inbound';
                        $senderName = $msg->sender?->name ?? ($msg->conversation?->contact?->name ?? $msg->conversation?->contact?->phone ?? 'Contact');

                        fputcsv($handle, [
                            $msg->id,
                            $msg->created_at?->format('Y-m-d H:i:s'),
                            $senderName,
                            $direction,
                            $msg->type ?? 'text',
                            $msg->body,
                            $msg->status ?? 'sent',
                        ]);
                    }
                });

            fclose($handle);
        }, $fileName, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
        ]);
    }

    /* ── Canned Reply CRUD ──────────────────────────────────────── */
    public function showAddReplyForm(): void
    {
        $this->editingReplyId = null;
        $this->replyTitle     = '';
        $this->replyBody      = '';
        $this->isAddingReply  = true;
    }

    public function editReply(int $id): void
    {
        $reply = CannedReply::findOrFail($id);
        $this->editingReplyId = $id;
        $this->replyTitle     = $reply->title;
        $this->replyBody      = $reply->body;
        $this->isAddingReply  = true;
    }

    public function saveReply(): void
    {
        $this->validate([
            'replyTitle' => 'required|string|max:255',
            'replyBody'  => 'required|string',
        ]);

        if ($this->editingReplyId) {
            CannedReply::findOrFail($this->editingReplyId)->update([
                'title' => $this->replyTitle,
                'body'  => $this->replyBody,
            ]);
        } else {
            CannedReply::create([
                'title' => $this->replyTitle,
                'body'  => $this->replyBody,
            ]);
        }

        $this->isAddingReply  = false;
        $this->editingReplyId = null;
        $this->replyTitle     = '';
        $this->replyBody      = '';
    }

    public function cancelReplyForm(): void
    {
        $this->isAddingReply  = false;
        $this->editingReplyId = null;
        $this->replyTitle     = '';
        $this->replyBody      = '';
    }

    public function deleteReply(int $id): void
    {
        CannedReply::destroy($id);
    }

    /* ── Render ─────────────────────────────────────────────────── */
    public function render()
    {
        $user    = Auth::user();
        $isAdmin = $user->hasRole('Super Admin') || $user->hasRole('Admin');

        $this->isDeviceConnected = $this->isWhatsAppConnected();

        // ── Connected Devices & Active Phone Scoping ──────────────
        $connectedDevices = \App\Models\WhatsAppDevice::where('status', 'connected')
            ->whereNotNull('phone_number')
            ->orderBy('slot_number')
            ->get();

        $connectedPhones = $connectedDevices->pluck('phone_number')
            ->map(fn($p) => trim((string)$p))
            ->filter()
            ->values()
            ->all();

        $primaryPhone  = \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE');
        $primaryStatus = \App\Models\Setting::getEncrypted('GOWA_CONNECTION_STATUS');
        if ($primaryPhone && $primaryStatus === 'connected' && !in_array($primaryPhone, $connectedPhones)) {
            $connectedPhones[] = $primaryPhone;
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

        // Exclude WhatsApp channel IDs
        $channelContactIds = Cache::remember(
            'inbox_channel_contact_ids',
            300,
            fn() => Contact::where('phone', 'like', '120363%')->pluck('id')->all()
        );
        $excludeChannels = function ($q) use ($channelContactIds) {
            if (!empty($channelContactIds)) {
                $q->whereNotIn('contact_id', $channelContactIds);
            }
        };

        // Accessible conversations for this connected device
        $accessibleConvIds = $this->isDeviceConnected
            ? Conversation::tap($excludeChannels)->tap($applyConnectedPhoneFilter)->pluck('id')
            : collect();

        // Determine date filter boundary
        $dateStart = match ($this->dateRange) {
            'today' => now()->startOfDay(),
            '7d'    => now()->subDays(6)->startOfDay(),
            '30d'   => now()->subDays(29)->startOfDay(),
            'month' => now()->startOfMonth(),
            default => null,
        };

        // ── Overview KPIs ─────────────────────────────────────────
        $totalConversations  = $this->isDeviceConnected ? Conversation::tap($excludeChannels)->tap($applyConnectedPhoneFilter)->count() : 0;
        $openConversations   = $this->isDeviceConnected ? Conversation::tap($excludeChannels)->tap($applyConnectedPhoneFilter)->where('status', 'Open')->count() : 0;
        $closedConversations = $this->isDeviceConnected ? Conversation::tap($excludeChannels)->tap($applyConnectedPhoneFilter)->where('status', 'Closed')->count() : 0;
        $totalMessages       = ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty()) ? Message::whereIn('conversation_id', $accessibleConvIds)->count() : 0;
        $totalContacts       = ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty()) ? Contact::whereHas('conversations', fn($q) => $q->tap($applyConnectedPhoneFilter))->count() : 0;

        // Filtered range metrics
        $rangeConvs = $this->isDeviceConnected
            ? Conversation::tap($excludeChannels)->tap($applyConnectedPhoneFilter)->when($dateStart, fn($q) => $q->where('created_at', '>=', $dateStart))->count()
            : 0;

        $rangeMsgs = ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty())
            ? Message::whereIn('conversation_id', $accessibleConvIds)->when($dateStart, fn($q) => $q->where('created_at', '>=', $dateStart))->count()
            : 0;

        // This week vs last week conversations
        $thisWeekConvs = $this->isDeviceConnected
            ? Conversation::tap($excludeChannels)->tap($applyConnectedPhoneFilter)->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])->count()
            : 0;
        $lastWeekConvs = $this->isDeviceConnected
            ? Conversation::tap($excludeChannels)->tap($applyConnectedPhoneFilter)->whereBetween('created_at', [now()->subWeek()->startOfWeek(), now()->subWeek()->endOfWeek()])->count()
            : 0;

        // Today's messages
        $todayMessages = ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty())
            ? Message::whereIn('conversation_id', $accessibleConvIds)->whereDate('created_at', today())->count()
            : 0;

        // Inbound vs outbound
        $inboundMessages  = ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty())
            ? Message::whereIn('conversation_id', $accessibleConvIds)->whereNull('sender_id')->count()
            : 0;
        $outboundMessages = ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty())
            ? Message::whereIn('conversation_id', $accessibleConvIds)->whereNotNull('sender_id')->where('is_internal', false)->count()
            : 0;
        $internalNotes    = ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty())
            ? Message::whereIn('conversation_id', $accessibleConvIds)->where('is_internal', true)->count()
            : 0;

        // ── 7-Day / Range Trend ──────────────────────────────────
        $numDays = match ($this->dateRange) {
            'today' => 1,
            '30d'   => 14,
            'month' => 14,
            default => 7,
        };

        $trendDays = collect(range($numDays - 1, 0))->map(function ($daysAgo) use ($excludeChannels, $applyConnectedPhoneFilter, $accessibleConvIds) {
            $date = now()->subDays($daysAgo);
            return [
                'label' => $date->format('D'),
                'date'  => $date->format('M j'),
                'count' => $this->isDeviceConnected
                    ? Conversation::tap($excludeChannels)->tap($applyConnectedPhoneFilter)->whereDate('created_at', $date->toDateString())->count()
                    : 0,
                'msgs'  => ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty())
                    ? Message::whereIn('conversation_id', $accessibleConvIds)->whereDate('created_at', $date->toDateString())->count()
                    : 0,
            ];
        });

        // ── Hourly Activity Heatmap (00 to 23) ───────────────────
        $hourlyRaw = ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty())
            ? Message::whereIn('conversation_id', $accessibleConvIds)
                ->selectRaw('HOUR(created_at) as hr, count(*) as cnt')
                ->when($dateStart, fn($q) => $q->where('created_at', '>=', $dateStart))
                ->groupBy('hr')
                ->pluck('cnt', 'hr')
                ->all()
            : [];

        $hourlyData = [];
        $peakHour = null;
        $maxHourCount = 0;
        for ($h = 0; $h < 24; $h++) {
            $c = $hourlyRaw[$h] ?? 0;
            $hourlyData[$h] = $c;
            if ($c > $maxHourCount) {
                $maxHourCount = $c;
                $peakHour = $h;
            }
        }

        // ── Message Types Distribution ───────────────────────────
        $typeCounts = ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty())
            ? Message::whereIn('conversation_id', $accessibleConvIds)
                ->selectRaw('type, count(*) as count')
                ->when($dateStart, fn($q) => $q->where('created_at', '>=', $dateStart))
                ->groupBy('type')
                ->orderByDesc('count')
                ->get()
            : collect();

        $totalTypedMsgs = $typeCounts->sum('count') ?: 1;
        $messageTypes = $typeCounts->map(function ($t) use ($totalTypedMsgs) {
            $typeName = $t->type ?: 'text';
            $meta = match ($typeName) {
                'text'     => ['label' => 'Text Messages', 'color' => '#16A34A', 'bg' => '#ECFDF3', 'icon' => 'chat'],
                'image'    => ['label' => 'Photos & Images', 'color' => '#2563EB', 'bg' => '#EFF6FF', 'icon' => 'image'],
                'video'    => ['label' => 'Videos', 'color' => '#7C3AED', 'bg' => '#F5F3FF', 'icon' => 'video'],
                'document' => ['label' => 'Documents / PDFs', 'color' => '#EA580C', 'bg' => '#FFF7ED', 'icon' => 'document'],
                'audio'    => ['label' => 'Voice & Audio', 'color' => '#059669', 'bg' => '#ECFDF5', 'icon' => 'mic'],
                'sticker'  => ['label' => 'Stickers', 'color' => '#DB2777', 'bg' => '#FDF2F8', 'icon' => 'sticker'],
                default    => ['label' => ucfirst($typeName), 'color' => '#475569', 'bg' => '#F1F5F9', 'icon' => 'chat'],
            };
            return [
                'type'       => $typeName,
                'label'      => $meta['label'],
                'count'      => $t->count,
                'percentage' => round(($t->count / $totalTypedMsgs) * 100),
                'color'      => $meta['color'],
                'bg'         => $meta['bg'],
                'icon'       => $meta['icon'],
            ];
        });

        // ── Top 5 Most Active Conversations ──────────────────────
        $topConversations = ($this->isDeviceConnected && $accessibleConvIds->isNotEmpty())
            ? Conversation::tap($excludeChannels)
                ->tap($applyConnectedPhoneFilter)
                ->with(['contact', 'assignedUsers', 'claimedBy'])
                ->withCount('messages')
                ->orderByDesc('messages_count')
                ->take(5)
                ->get()
            : collect();

        // ── Agent Performance ─────────────────────────────────────
        $agents = User::withCount([
            'messages as total_messages_count' => fn($q) => $q->where('is_internal', false)->when($this->isDeviceConnected && $accessibleConvIds->isNotEmpty(), fn($sq) => $sq->whereIn('conversation_id', $accessibleConvIds))->when(!$this->isDeviceConnected || $accessibleConvIds->isEmpty(), fn($sq) => $sq->whereRaw('1 = 0')),
            'messages as internal_notes_count'  => fn($q) => $q->where('is_internal', true)->when($this->isDeviceConnected && $accessibleConvIds->isNotEmpty(), fn($sq) => $sq->whereIn('conversation_id', $accessibleConvIds))->when(!$this->isDeviceConnected || $accessibleConvIds->isEmpty(), fn($sq) => $sq->whereRaw('1 = 0')),
        ])
        ->with(['claimedConversations' => fn($q) => $q->where('status', 'Open')->tap($applyConnectedPhoneFilter)])
        ->get()
        ->map(function ($agent) {
            $agent->open_conversations = $agent->claimedConversations->count();
            return $agent;
        })
        ->sortByDesc('total_messages_count');

        // Top 3 agents for overview leaderboard
        $topAgents = $agents->take(3);

        // ── Chat Logs (paginated) ─────────────────────────────────
        $chatLogsQuery = Message::with(['sender', 'conversation.contact'])
            ->when(!$this->isDeviceConnected || $accessibleConvIds->isEmpty(), fn($q) => $q->whereRaw('1 = 0'))
            ->when($this->isDeviceConnected && $accessibleConvIds->isNotEmpty(), fn($q) => $q->whereIn('conversation_id', $accessibleConvIds))
            ->latest();

        if ($this->searchDate) {
            $chatLogsQuery->whereDate('created_at', $this->searchDate);
        }
        if ($this->searchKeyword) {
            $chatLogsQuery->where('body', 'like', '%' . $this->searchKeyword . '%');
        }
        if ($this->searchAgentId) {
            $chatLogsQuery->where('sender_id', $this->searchAgentId);
        }
        if ($this->searchType) {
            $chatLogsQuery->where('type', $this->searchType);
        }

        $chatLogs = $chatLogsQuery->paginate(20);

        // ── Canned Replies ────────────────────────────────────────
        $cannedReplies = CannedReply::orderBy('title')->get();

        return view('livewire.reports', array_merge(compact(
            'agents', 'topAgents', 'chatLogs', 'cannedReplies', 'isAdmin',
            'totalConversations', 'openConversations', 'closedConversations',
            'totalMessages', 'totalContacts', 'thisWeekConvs', 'lastWeekConvs',
            'todayMessages', 'inboundMessages', 'outboundMessages', 'internalNotes',
            'rangeConvs', 'rangeMsgs', 'trendDays',
            'hourlyData', 'peakHour', 'maxHourCount',
            'messageTypes', 'topConversations', 'connectedDevices',
        ), ['activePhoneFilter' => $filterPhone]))->layout('layouts.whatsapp');
    }
}