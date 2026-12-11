<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use App\Models\Conversation;
use App\Models\Contact;
use App\Models\Message;
use App\Services\WhatsAppService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use App\Services\MediaShareService;
use App\Events\MediaShared;
use App\Models\MediaShare;
use App\Models\Ticket;
use App\Models\Task;
use App\Models\User;
use App\Models\Setting;
use App\Models\WhatsAppDevice;

class Inbox extends Component
{
    use WithFileUploads;

    public ?int   $activeConversationId = null;
    public string $messageBody          = '';

    // Ticketing state
    public bool   $showCreateTicketModal   = false;
    public ?int   $ticketMessageId         = null;
    public string $ticketSubject           = '';
    public string $ticketDescription       = '';
    public string $ticketPriority          = 'medium'; // 'high', 'medium', 'low'
    public ?int   $ticketAssignedTo        = null;
    public string $ticketCategory          = 'Support';
    public ?string $ticketDueAt            = null;
    public string $ticketInternalNotes     = '';
    public ?int   $editingMessageId     = null;
    public string $editingMessageBody   = '';
    public bool   $internalNote         = false;

    // ── AI Assistant Properties ─────────────────────────────────────
    public bool   $isAiEnabled          = true;
    public string $activeInputTab       = 'reply'; // 'reply' | 'internal' | 'ai'
    public array  $aiSmartReplies       = [];
    public bool   $loadingSmartReplies  = false;
    public string $aiPrompt             = '';
    public string $aiGeneratedMessage   = '';
    public string $aiSelectedTone       = 'formal'; // 'formal' | 'friendly' | 'short' | 'rephrase' | 'solution'
    public bool   $isGeneratingAi       = false;
    public string $search               = '';
    public ?string $chatSearchStartDate = null;
    public ?string $chatSearchEndDate   = null;
    public string $statusFilter         = 'all';
    public ?int   $lastMessageId        = null;
    public ?int $replyingToMessageId = null;
    public int $messagesCount = 30;
    public int $conversationsCount = 20;
    public ?int $highlightMessageId = null; // message to scroll to & highlight on load
    public ?int $pinningMessageId = null;
    public string $pinDuration = '7_days';
    public ?string $filterStartDate = null;
    public ?string $filterEndDate   = null;
    public bool   $showMediaHistory    = false;
    public string $mediaHistoryFilter  = 'all';   // all|image|video|audio|document
    public bool   $showForwardModal    = false;
    public ?int   $forwardMessageId    = null;
    public ?int   $forwardToConvId     = null;
    public string $forwardSearch       = '';
    public ?int   $shareExpiryHours    = null;    // null = never, or 24/72/168

    public array $contactSuggestions = [];
    public bool $showContactSuggestions = false;

    // ── Bulk / multi-share modal ───────────────────────────────────
    public bool   $showBulkShareModal        = false;
    public array  $bulkShareMessageIds       = [];   // message IDs whose media will be shared
    public array  $bulkShareTargetIds        = [];   // conversation IDs to share INTO
    public array  $bulkShareTargetContactIds = [];   // contact IDs selected to share into
    public array  $bulkShareTargetPhones     = [];   // [phone => name] pairs to share into
    public array  $bulkShareResults          = [];   // [conv_id => 'sending'|'sent'|'failed']
    public string $forwardTab                = 'chats'; // 'chats' | 'contacts' | 'new_number'
    public string $forwardNewPhone           = '';
    public string $forwardNewName            = '';
    public ?string $forwardFromPhone         = null;    // Connected device phone used to send forwards
    // ── Assignment filter ──────────────────────────────────────────
    // 'all'        → Super Admin only: every conversation
    // 'mine'       → only conversations assigned to me
    // 'assigned'   → all assigned conversations (Super Admin view)
    // 'unassigned' → no claimed_by
    public string $assignmentFilter = 'all';
    
    // Left Sidebar View
    public string $leftSidebarView = 'chats'; // 'chats' or 'starred'

    // New Chat Form
    public bool   $showNewChatModal = false;
    public string $newContactName   = '';
    public string $newContactPhone  = '';
    public string $newChatMessage   = '';

    // WA Contact Share Modal
    public bool   $showWaShareModal  = false;
    public string $waShareMessage    = '';
    public array  $waShareResults    = [];  // [phone => 'sending'|'sent'|'failed'|'exists']
    public string $connectionStatus = '';
    public bool   $isDeviceConnected = false;
    public ?string $activePhoneFilter = null;
    public bool    $showEditAccountModal = false;
    public string  $editingAccountName   = '';
    public ?int    $editingAccountId     = null;
    public ?string $editingAccountPhone   = null;

    public function getActiveAccountProperty(): array
    {
        $targetPhone = $this->activePhoneFilter;
        $allConnectedCount = WhatsAppDevice::where('status', 'connected')->count();
        $isAllMode = ($targetPhone === 'all' || empty($targetPhone)) && $allConnectedCount > 1;

        if ($isAllMode) {
            return [
                'is_all_mode'   => true,
                'is_filtered'   => false,
                'slot_number'   => null,
                'name'          => 'All Chats',
                'phone'         => null,
                'subtitle'      => "Combined View ({$allConnectedCount} Lines)",
                'avatar_url'    => null,
                'total_devices' => $allConnectedCount,
            ];
        }

        $device = null;
        if ($targetPhone && $targetPhone !== 'all') {
            $norm = preg_replace('/\D/', '', $targetPhone);
            $device = WhatsAppDevice::whereRaw("REPLACE(REPLACE(phone_number, '+', ''), ' ', '') = ?", [$norm])->first();
        }
        if (!$device) {
            $device = WhatsAppDevice::where('status', 'connected')->orderBy('slot_number')->first();
        }

        $name   = $device?->display_name ?: (Setting::getEncrypted('GOWA_DISPLAY_NAME') ?: 'WhatsApp');
        $phone  = $device?->phone_number ?: Setting::getEncrypted('GOWA_CONNECTED_PHONE', '');

        // Strictly scope avatar: do NOT fall back to Slot 1's photo for other slots
        $avatar = $device?->avatar_url;
        if (!$avatar && $device && $device->slot_number === 1) {
            $avatarPhone = Setting::getEncrypted('GOWA_AVATAR_PHONE', '');
            if ($phone && $avatarPhone === $phone) {
                $avatar = Setting::getEncrypted('GOWA_MY_AVATAR_URL', '');
            }
        }

        // Auto-resolve avatar asynchronously in background if not yet saved on device
        if (!$avatar && $phone && $device) {
            $avLock = 'av_res_dev_' . $device->id;
            if (!\Illuminate\Support\Facades\Cache::has($avLock)) {
                \Illuminate\Support\Facades\Cache::put($avLock, true, 300);
                dispatch(function () use ($phone, $device) {
                    try {
                        $resolved = app(\App\Services\WhatsAppService::class)->resolveContactAvatar($phone);
                        if ($resolved) {
                            $device->update(['avatar_url' => $resolved]);
                        }
                    } catch (\Throwable $e) {}
                })->afterResponse();
            }
        }

        if ($avatar && str_contains($avatar, 'storage/')) {
            $avatar = '/' . ltrim(substr($avatar, strpos($avatar, 'storage/')), '/');
        }

        return [
            'is_all_mode'   => false,
            'is_filtered'   => !empty($this->activePhoneFilter) && $this->activePhoneFilter !== 'all',
            'slot_number'   => $device?->slot_number ?? 1,
            'name'          => $name,
            'phone'         => $phone,
            'subtitle'      => null,
            'avatar_url'    => $avatar,
            'total_devices' => $allConnectedCount,
        ];
    }

    public function getConnectedDevicesListProperty(): array
    {
        $devices = \App\Models\WhatsAppDevice::where('status', 'connected')
            ->whereNotNull('phone_number')
            ->orderBy('slot_number')
            ->get();

        $user = \Illuminate\Support\Facades\Auth::user();

        return $devices->map(function ($dev) use ($user) {
            $unread = (int) \App\Models\Conversation::visibleTo($user)
                ->where('connected_phone', $dev->phone_number)
                ->where('unread_count', '>', 0)
                ->sum('unread_count');

            $avatar = $dev->avatar_url;
            if ($avatar && str_contains($avatar, 'storage/')) {
                $avatar = '/' . ltrim(substr($avatar, strpos($avatar, 'storage/')), '/');
            }

            return [
                'id'           => $dev->id,
                'slot_number'  => $dev->slot_number,
                'phone_number' => $dev->phone_number,
                'display_name' => $dev->display_name ?: "Device #{$dev->slot_number}",
                'avatar_url'   => $avatar,
                'unread_count' => $unread,
            ];
        })->toArray();
    }

    public function openEditAccountModal(?string $phone = null): void
    {
        $targetPhone = $phone ?: $this->activePhoneFilter ?: Setting::getEncrypted('GOWA_CONNECTED_PHONE');
        $device = null;
        if ($targetPhone) {
            $device = \App\Models\WhatsAppDevice::where('phone_number', $targetPhone)->first();
        }
        if (!$device) {
            $device = \App\Models\WhatsAppDevice::where('status', 'connected')->orderBy('slot_number')->first();
        }

        if ($device) {
            $this->editingAccountId    = $device->id;
            $this->editingAccountPhone = $device->phone_number;
            $this->editingAccountName  = (string) ($device->display_name ?: '');
        } else {
            $this->editingAccountId    = null;
            $this->editingAccountPhone = null;
            $this->editingAccountName  = (string) Setting::getEncrypted('GOWA_DISPLAY_NAME', '');
        }

        $this->showEditAccountModal = true;
    }

    public function closeEditAccountModal(): void
    {
        $this->showEditAccountModal = false;
        $this->resetValidation('editingAccountName');
    }

    public function updateAccountName(WhatsAppService $waService): void
    {
        $this->validate([
            'editingAccountName' => 'required|string|min:1|max:100',
        ]);

        $name = trim($this->editingAccountName);

        if ($this->editingAccountId) {
            $device = \App\Models\WhatsAppDevice::find($this->editingAccountId);
            if ($device) {
                $device->update(['display_name' => $name]);

                if ($device->slot_number === 1) {
                    Setting::setEncrypted('GOWA_DISPLAY_NAME', $name);
                }

                if ($device->device_id) {
                    try {
                        $waService->forDevice($device->device_id)->setPushName($name);
                    } catch (\Throwable $e) {
                        Log::warning('GoWA setPushName error', ['error' => $e->getMessage()]);
                    }
                }
            }
        } else {
            Setting::setEncrypted('GOWA_DISPLAY_NAME', $name);
            try {
                $waService->setPushName($name);
            } catch (\Throwable $e) {}
        }

        $this->showEditAccountModal = false;
        $this->dispatch('account-name-updated', name: $name, phone: $this->editingAccountPhone);
        $this->dispatch('profile-updated', [['name' => $name]]);
        $this->dispatch('toast', type: 'success', message: "WhatsApp display name updated to '{$name}' successfully!");
    }

    public function getScopedWaService(Conversation $conversation, ?WhatsAppService $waService = null, ?string $preferredPhone = null): WhatsAppService
    {
        $wa = $waService ?? app(WhatsAppService::class);
        $phone = $preferredPhone ?: $conversation->connected_phone ?: $this->getActivePhone();
        if ($phone) {
            return $wa->forPhone($phone);
        }
        return $wa;
    }

    public function isWhatsAppConnected(bool $allowLiveSync = true): bool
    {
        if (!$allowLiveSync && $this->requestIsConnectedMemo !== null) {
            return $this->requestIsConnectedMemo;
        }

        $connected = \App\Models\WhatsAppDevice::isAnyDeviceConnected($allowLiveSync);
        if (!$allowLiveSync || $connected) {
            $this->requestIsConnectedMemo = $connected;
        }

        return $connected;
    }

    public function getActivePhone(): ?string
    {
        if ($this->activePhoneFilter && $this->activePhoneFilter !== 'all') {
            return $this->activePhoneFilter;
        }
        $primary = Setting::getEncrypted('GOWA_CONNECTED_PHONE');
        if ($primary) {
            return $primary;
        }
        return \App\Models\WhatsAppDevice::where('status', 'connected')->whereNotNull('phone_number')->value('phone_number');
    }

    #[On('filter-by-connected-phone')]
    public function filterByConnectedPhone($phone = null): void
    {
        if (is_array($phone)) {
            $phone = $phone['phone'] ?? null;
        }
        $targetPhone = !empty($phone) ? (string)$phone : null;

        $connectedPhones = \App\Models\WhatsAppDevice::where('status', 'connected')
            ->whereNotNull('phone_number')
            ->pluck('phone_number')
            ->filter()
            ->values()
            ->all();

        $primaryPhone = \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE');
        if ($primaryPhone && !in_array($primaryPhone, $connectedPhones)) {
            $connectedPhones[] = $primaryPhone;
        }

        $defaultPhone = $primaryPhone ?: (!empty($connectedPhones) ? $connectedPhones[0] : null);
        if ($defaultPhone) {
            \Illuminate\Support\Facades\Cache::remember('inbox_null_phone_checked_' . md5((string) $defaultPhone), 120, function () use ($defaultPhone) {
                if (\App\Models\Conversation::whereNull('connected_phone')->exists()) {
                    \App\Models\Conversation::whereNull('connected_phone')->update(['connected_phone' => $defaultPhone]);
                }
                return true;
            });
        }

        // Validate target phone against actively connected phones (normalized)
        if ($targetPhone && $targetPhone !== 'all') {
            $normTarget = preg_replace('/\D/', '', $targetPhone);
            $matched = null;
            foreach ($connectedPhones as $cp) {
                if (preg_replace('/\D/', '', $cp) === $normTarget) {
                    $matched = $cp;
                    break;
                }
            }
            $targetPhone = $matched ?: ($connectedPhones[0] ?? null);
        }

        // If only 1 phone is connected, always enforce that single connected phone
        if (count($connectedPhones) === 1) {
            $targetPhone = $connectedPhones[0];
        }

        $this->activePhoneFilter = $targetPhone;
        $this->activeConversationId = null;
        unset($this->activeAccount);
        unset($this->connectedDevicesList);
        unset($this->conversations);

        if ($targetPhone) {
            session(['active_connected_phone' => $targetPhone]);
        } else {
            session()->forget('active_connected_phone');
        }

        $user = \Illuminate\Support\Facades\Auth::user();
        if ($user) {
            // Bump the contacts_sync_version to bust any cached conversation lists instantly
            $version = (int) \Illuminate\Support\Facades\Cache::get('contacts_sync_version_' . $user->id, 0) + 1;
            \Illuminate\Support\Facades\Cache::put('contacts_sync_version_' . $user->id, $version, 3600);

            $this->invalidateInboxStatsCache($user->id);
        }

        $this->dispatch('active-phone-filter-changed', phone: $targetPhone);

        $urlParam = (!empty($targetPhone) && $targetPhone !== 'all') ? $targetPhone : 'all';
        $this->js("
            try {
                const u = new URL(window.location.href);
                u.searchParams.set('phone', '{$urlParam}');
                window.history.replaceState({}, '', u.toString());
            } catch(e) {}
        ");
    }

    protected function invalidateInboxStatsCache(?int $userId = null): void
    {
        $uid = $userId ?: \Illuminate\Support\Facades\Auth::id();
        if (!$uid) return;
        $assignmentFilters = ['mine', 'assigned', 'unassigned', 'mentions', 'all', ''];
        $phones = array_merge(['all'], \App\Models\WhatsAppDevice::pluck('phone_number')->filter()->all());
        if ($this->activePhoneFilter) {
            $phones[] = $this->activePhoneFilter;
        }
        $phones = array_unique(array_filter($phones));
        foreach ($assignmentFilters as $__af) {
            \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $uid . '_' . $__af);
            foreach ($phones as $p) {
                \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $uid . '_' . $__af . '_p_' . $p);
            }
        }
    }

    #[On('wa-connection-changed')]
    #[On('wa-disconnected')]
    #[On('wa-connected')]
    public function handleConnectionStatusChanged($status = null): void
    {
        $this->isDeviceConnected = $this->isWhatsAppConnected();

        $connectedPhones = \App\Models\WhatsAppDevice::where('status', 'connected')
            ->whereNotNull('phone_number')
            ->pluck('phone_number')
            ->filter()
            ->values()
            ->all();

        $primaryPhone = \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE');
        if ($primaryPhone && !in_array($primaryPhone, $connectedPhones)) {
            $connectedPhones[] = $primaryPhone;
        }

        $defaultPhone = $primaryPhone ?: (!empty($connectedPhones) ? $connectedPhones[0] : null);
        if ($defaultPhone) {
            \Illuminate\Support\Facades\Cache::remember('inbox_null_phone_checked_' . md5((string) $defaultPhone), 120, function () use ($defaultPhone) {
                if (\App\Models\Conversation::whereNull('connected_phone')->exists()) {
                    \App\Models\Conversation::whereNull('connected_phone')->update(['connected_phone' => $defaultPhone]);
                }
                return true;
            });
        }

        if (count($connectedPhones) === 1) {
            $this->activePhoneFilter = $connectedPhones[0];
            session(['active_connected_phone' => $this->activePhoneFilter]);
        } elseif (!empty($connectedPhones)) {
            if ($this->activePhoneFilter && !in_array($this->activePhoneFilter, $connectedPhones) && $this->activePhoneFilter !== 'all') {
                $this->activePhoneFilter = $connectedPhones[0];
                session(['active_connected_phone' => $this->activePhoneFilter]);
            }
        } else {
            $this->activePhoneFilter = null;
            session()->forget('active_connected_phone');
            $this->activeConversationId = null;
        }

        $user = \Illuminate\Support\Facades\Auth::user();
        if ($user) {
            $version = (int) \Illuminate\Support\Facades\Cache::get('contacts_sync_version_' . $user->id, 0) + 1;
            \Illuminate\Support\Facades\Cache::put('contacts_sync_version_' . $user->id, $version, 3600);
            $this->invalidateInboxStatsCache($user->id);
        }
    }

    public function checkConnectionStatus(bool $silent = false): void
    {
        \Illuminate\Support\Facades\Cache::forget('gowa_sync_conn_status_lock');
        $this->isDeviceConnected = $this->isWhatsAppConnected(true);
        if ($this->isDeviceConnected) {
            $this->dispatch('wa-connection-changed', status: 'connected');
            $this->dispatch('toast', type: 'success', message: 'WhatsApp device is connected!');
        } elseif (!$silent) {
            $this->dispatch('wa-connection-changed', status: 'disconnected');
            $this->dispatch('toast', type: 'warning', message: 'WhatsApp device is still disconnected. Please scan QR or reconnect in Settings.');
        }
    }

    // Scheduled Messages State
    public bool   $showScheduleModal         = false;
    public string $scheduleTime              = '';
    public string $scheduleCustomBody        = '';
    public string $scheduleTimezone          = 'Asia/Kolkata';
    public ?array $scheduleDetectedContactTz = null;
    public ?int   $editingScheduledMessageId = null;
    public string $editScheduleBody          = '';
    public string $editScheduleTime          = '';
    public string $editScheduleTimezone      = 'Asia/Kolkata';

    // Contact details sidebar

    public string $tagName = '';

    // ── Attachment upload ─────────────────────────────────────────
    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $attachment     = null;
    public bool $attachmentReady = false;
    public ?string $attachmentTmpPath = null;
    public ?string $attachmentOrigName = null;
    public ?string $attachmentMime = null;
    public ?int    $attachmentSize = null;
    public bool $syncingHistory = false;

    // Template Picker State
    public bool   $showTemplatePickerModal  = false;

    /** Incremented by real-time event handlers to force a Livewire re-render */
    public int    $_refreshTick              = 0;
    public ?int   $templatePickerTemplateId = null;
    public array  $templatePickerVariables  = [];
    public string $templatePickerHeaderUrl  = '';
    public string $templateSearch           = '';
    public bool   $editingContactName   = false;
    public string $editContactFirstName = '';
    public string $editContactLastName  = '';

    public array $mentionedPhones = [];
    protected ?bool $requestIsConnectedMemo = null;

    public function loadMoreConversations(): void
    {
        $this->conversationsCount += 20;
    }

    public function toggleContactEdit(): void
    {
        $this->editingContactName = !$this->editingContactName;
        Log::info("Contact edit state toggled: " . ($this->editingContactName ? 'true' : 'false'));
    }

    // Ensure you also have the start/cancel methods from the previous code I gave you:
    public function startEditContactName(): void
    {
        $conversation = Conversation::with('contact')->find($this->activeConversationId);
        $name = $conversation?->contact?->name ?? '';

        $parts = explode(' ', trim($name), 2);
        $this->editContactFirstName = $parts[0] ?? '';
        $this->editContactLastName  = $parts[1] ?? '';

        $this->editingContactName = true;
    }

    public function cancelEditContactName(): void
    {
        $this->editingContactName = false;
        $this->editContactFirstName = '';
        $this->editContactLastName  = '';
        $this->resetErrorBag(['editContactFirstName', 'editContactLastName']);
    }


    /* ─────────────────────────────────────────────────────────────
     |  Lifecycle
     |──────────────────────────────────────────────────────────── */
    public function mount(): void
    {
        $this->isAiEnabled = \App\Models\Setting::isAiEnabled();
        $this->isDeviceConnected = $this->isWhatsAppConnected();

        // All users see all chats by default
        $this->assignmentFilter = 'all';

        $connectedPhones = \App\Models\WhatsAppDevice::where('status', 'connected')
            ->whereNotNull('phone_number')
            ->pluck('phone_number')
            ->filter()
            ->values()
            ->all();

        $primaryPhone = \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE');
        if ($primaryPhone && !in_array($primaryPhone, $connectedPhones)) {
            $connectedPhones[] = $primaryPhone;
        }

        $defaultPhone = $primaryPhone ?: (!empty($connectedPhones) ? $connectedPhones[0] : null);
        if ($defaultPhone) {
            \Illuminate\Support\Facades\Cache::remember('inbox_null_phone_checked_' . md5((string) $defaultPhone), 120, function () use ($defaultPhone) {
                if (\App\Models\Conversation::whereNull('connected_phone')->exists()) {
                    \App\Models\Conversation::whereNull('connected_phone')->update(['connected_phone' => $defaultPhone]);
                }
                return true;
            });
        }

        $phoneParam = request()->query('phone') ?? session('active_connected_phone');
        if (!empty($phoneParam) && in_array(trim($phoneParam), $connectedPhones)) {
            $this->activePhoneFilter = trim($phoneParam);
            session(['active_connected_phone' => $this->activePhoneFilter]);
        } elseif ($phoneParam === 'all' && count($connectedPhones) > 1) {
            $this->activePhoneFilter = 'all';
            session(['active_connected_phone' => 'all']);
        } elseif (count($connectedPhones) === 1) {
            $this->activePhoneFilter = $connectedPhones[0];
            session(['active_connected_phone' => $this->activePhoneFilter]);
        } elseif (count($connectedPhones) > 1) {
            $this->activePhoneFilter = 'all';
            session(['active_connected_phone' => 'all']);
        } else {
            $this->activePhoneFilter = null;
            session()->forget('active_connected_phone');
        }

        $tagParam = request()->query('tag') ?? request()->query('search');
        if (!empty($tagParam)) {
            $this->search = trim($tagParam);
        }

        $filterParam = request()->query('filter') ?? request()->query('status');
        if (!empty($filterParam)) {
            $this->statusFilter = trim($filterParam);
        }

        $conversationId = request()->query('conversation') ?? request()->query('open');
        if ($conversationId) {
            $conv = Conversation::find($conversationId);
            if ($conv && $conv->isAccessibleBy(Auth::user())) {
                $convPhoneDigits = preg_replace('/\D/', '', (string) $conv->connected_phone);
                $connectedDigits = array_map(fn($p) => preg_replace('/\D/', '', (string) $p), $connectedPhones);

                if (in_array($convPhoneDigits, $connectedDigits)) {
                    $activePhoneDigits = preg_replace('/\D/', '', (string) ($this->activePhoneFilter ?? ''));
                    if ($this->activePhoneFilter && $this->activePhoneFilter !== 'all' && $convPhoneDigits !== $activePhoneDigits) {
                        $this->activePhoneFilter = $conv->connected_phone;
                        session(['active_connected_phone' => $this->activePhoneFilter]);
                    }
                    $this->activeConversationId = (int)$conversationId;
                    $this->statusFilter = $conv->status;
                    $this->markConversationRead((int)$conversationId);
                }
                
                $msgId = request()->query('msg');
                if ($msgId) {
                    $msgId = (int)$msgId;
                    $this->highlightMessageId = $msgId;

                    // Count how many messages exist IN TOTAL for this conversation
                    // up to and including the target message.
                    // The query orders by created_at DESC and takes messagesCount,
                    // so we need: (total messages) - (position from end) + buffer
                    $totalMessages = Message::where('conversation_id', $this->activeConversationId)->count();
                    
                    // Count messages NEWER than the target (i.e., after it in time)
                    $targetMsg = Message::find($msgId);
                    if ($targetMsg) {
                        $newerCount = Message::where('conversation_id', $this->activeConversationId)
                            ->where('created_at', '>', $targetMsg->created_at)
                            ->count();
                        // We need to load enough so target is included.
                        // Query takes the LATEST messagesCount messages.
                        // Target is at position (totalMessages - newerCount) from end.
                        // So messagesCount must be >= (newerCount + 1) + some buffer.
                        $neededCount = $newerCount + 30;
                        if ($neededCount > $this->messagesCount) {
                            $this->messagesCount = $neededCount;
                        }
                    } else {
                        // Fallback: load all messages
                        $this->messagesCount = $totalMessages + 10;
                    }
                }
            }
        }
    }

    public function updatedAttachment(): void
    {
        // Only used by the voice-recording path which still uses wire:model.
        if ($this->attachment) {
            $this->attachmentReady = true;
        } else {
            $this->attachmentReady = false;
        }
    }

    /**
     * Called by the JS custom upload path after the file is fully uploaded
     * to /upload-attachment. Replaces 5 separate $wire.set() calls (each
     * triggering its own /livewire/update round-trip) with a single action.
     */
    public function setAttachmentReady(
        string $tmpPath,
        string $origName,
        string $mime,
        int    $size
    ): void {
        $this->attachmentTmpPath  = $tmpPath;
        $this->attachmentOrigName = $origName;
        $this->attachmentMime     = $mime;
        $this->attachmentSize     = $size;
        $this->attachmentReady    = true;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Real-time listeners — only fire for conversations the user
     |  is actually authorised to access.
     |──────────────────────────────────────────────────────────── */
    protected function getListeners(): array
    {
        $userId = Auth::id();
        $userInboxChannel = \App\Support\BroadcastChannel::name("user.{$userId}.inbox");

        $listeners = [
            'newMessageReceived' => 'onNewMessage',
            'wa-connection-changed' => 'handleConnectionStatusChanged',
            'wa-disconnected'       => 'handleConnectionStatusChanged',
            'wa-connected'          => 'handleConnectionStatusChanged',
            // Inbound message from client — fires for admins + assigned team members
            "echo-private:{$userInboxChannel},.message.received" => 'onPrivateInboxMessage',
            // Outbound message sent by a team member — now also broadcast to admin
            // private inbox channels so the sidebar updates without the chat being open
            "echo-private:{$userInboxChannel},.message.sent"     => 'onPrivateInboxMessage',
        ];

        if ($this->activeConversationId) {
            // Cache the access check for 30s — avoids a DB hit on every Livewire
            // round-trip (every keypress, every re-render). Access rarely changes
            // mid-session; if it does, the next full page load will correct it.
            $convId  = $this->activeConversationId;
            $cacheKey = 'conv_access_' . $userId . '_' . $convId;
            $canAccess = \Illuminate\Support\Facades\Cache::remember($cacheKey, 30, function () use ($convId) {
                $conv = Conversation::select('id', 'claimed_by', 'visibility_mode', 'is_group')
                    ->find($convId);
                return $conv && $conv->isAccessibleBy(Auth::user());
            });

            if ($canAccess) {
                $chatPresenceChannel = \App\Support\BroadcastChannel::name("chat.{$this->activeConversationId}");
                $listeners["echo-presence:{$chatPresenceChannel},.message.sent"]     = 'onNewMessage';
                $listeners["echo-presence:{$chatPresenceChannel},.media.shared"]     = 'onNewMessage';
            }
        }

        return $listeners;
    }
    public function dehydrate()
    {
        // Performance: only scan for bad UTF-8 on properties that actually contain
        // user-supplied text (messageBody, tagName, search). Scanning every property
        // on every round-trip was burning 50–200 ms per send on large payloads.
        $textProps = ['messageBody', 'tagName', 'search', 'newContactName', 'newContactPhone', 'newChatMessage'];
        foreach ($textProps as $key) {
            $value = $this->$key ?? null;
            if (is_string($value) && !mb_check_encoding($value, 'UTF-8')) {
                logger()->warning("BAD UTF-8 in Livewire property: {$key}, sanitizing.");
                $this->$key = \App\Models\WhatsappTemplate::sanitizeUtf8($value);
            }
        }
    }

    public function hydrate()
    {
        // hydrate() intentionally left lightweight — bad UTF-8 from the DB is
        // sanitized in render() before it reaches Blade, not on every hydrate.
    }

    /**
     * Fired by Echo when a new message arrives or is sent in the active chat.
     * Increments a reactive counter to force a Livewire re-render so the
     * message list updates, then scrolls to the bottom.
     */
    public function onPrivateInboxMessage($event = null): void
    {
        $incomingConvId = is_array($event) ? ($event['conversation_id'] ?? null) : null;

        if ($incomingConvId && (int) $incomingConvId === (int) $this->activeConversationId) {
            $this->onNewMessage();
            $this->markConversationRead((int) $this->activeConversationId);
        } else {
            $this->onBackgroundMessage($incomingConvId ? (int) $incomingConvId : null);
        }
    }

    public function onNewMessage(): void
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        if ($this->activeConversationId && $user) {
            \Illuminate\Support\Facades\Cache::forget(
                'msgs_' . $user->id . '_conv_' . $this->activeConversationId . '_count_' . $this->messagesCount
            );
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $this->activeConversationId);
            \Illuminate\Support\Facades\Cache::forget('active_conv_' . $this->activeConversationId . '_' . $user->id);
            $this->bustConvMetaCache($this->activeConversationId);
        }
        if ($user) {
            // Bust conv_list by incrementing the sync version globally for this user
            \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $user->id);
            $assignmentFilters = ['all', 'mine', 'assigned', 'unassigned', 'mentions'];
            $statusFilters     = ['Open', 'Closed', 'all', 'tagged', 'Unread', 'favourites', 'groups'];
            $searchHash        = md5($this->search);
            foreach ($statusFilters as $__sf) {
                foreach ($assignmentFilters as $__af) {
                    \Illuminate\Support\Facades\Cache::forget(
                        'conv_list_' . $user->id . '_' . $__sf . '_' . $__af . '_' . $searchHash . '_count_' . $this->conversationsCount
                    );
                }
            }
            foreach ($assignmentFilters as $__af) {
                \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $user->id . '_' . $__af);
            }
        }

        if ($this->activeConversationId) {
            $this->markConversationRead((int) $this->activeConversationId);
        }

        $this->_refreshTick = ($this->_refreshTick ?? 0) + 1;
        $this->dispatch('scroll-to-bottom');
    }

    /**
     * Fired by Echo when a message arrives/sends for a conversation the user is
     * NOT currently viewing. Busts the conversation list cache so the sidebar
     * immediately reflects the new message and time, without scrolling or touching
     * the currently active chat pane.
     */
    public function onBackgroundMessage(?int $conversationId = null): void
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        if ($conversationId && $user) {
            \Illuminate\Support\Facades\Cache::forget(
                'msgs_' . $user->id . '_conv_' . $conversationId . '_count_' . $this->messagesCount
            );
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $conversationId);
            \Illuminate\Support\Facades\Cache::forget('active_conv_' . $conversationId . '_' . $user->id);
        }
        if ($user) {
            // Bust conv_list by incrementing the sync version globally for this user
            \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $user->id);
            $assignmentFilters = ['all', 'mine', 'assigned', 'unassigned', 'mentions'];
            $statusFilters     = ['Open', 'Closed', 'all', 'tagged', 'Unread', 'favourites', 'groups'];
            $searchHash        = md5($this->search);
            foreach ($statusFilters as $__sf) {
                foreach ($assignmentFilters as $__af) {
                    \Illuminate\Support\Facades\Cache::forget(
                        'conv_list_' . $user->id . '_' . $__sf . '_' . $__af . '_' . $searchHash . '_count_' . $this->conversationsCount
                    );
                }
            }
            foreach ($assignmentFilters as $__af) {
                \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $user->id . '_' . $__af);
            }
        }

        $this->_refreshTick = ($this->_refreshTick ?? 0) + 1;
    }

    /**
     * Triggered by window.Livewire.dispatch('inbox-refresh') from the JS-side
     * private-channel listener and the joinChannel() Echo handlers.
     * Provides a reliable Livewire v3 re-render path that works even when the
     * presence-channel listener hasn't fired yet (e.g. on first page load).
     */
    #[On('inbox-refresh')]
    public function onInboxRefresh(): void
    {
        // Bust caches so this re-render always reads fresh data.
        $user = \Illuminate\Support\Facades\Auth::user();
        if ($this->activeConversationId && $user) {
            \Illuminate\Support\Facades\Cache::forget('msgs_' . $user->id . '_conv_' . $this->activeConversationId . '_count_' . $this->messagesCount);
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $this->activeConversationId);
            \Illuminate\Support\Facades\Cache::forget('active_conv_' . $this->activeConversationId . '_' . $user->id);
        }
        if ($user) {
            // Bust conv_list by incrementing the sync version globally for this user
            \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $user->id);
            $assignmentFilters = ['all', 'mine', 'assigned', 'unassigned', 'mentions'];
            $statusFilters     = ['Open', 'Closed', 'all', 'tagged', 'Unread', 'favourites', 'groups'];
            $searchHash        = md5($this->search);
            foreach ($statusFilters as $__sf) {
                foreach ($assignmentFilters as $__af) {
                    \Illuminate\Support\Facades\Cache::forget(
                        'conv_list_' . $user->id . '_' . $__sf . '_' . $__af . '_' . $searchHash . '_count_' . $this->conversationsCount
                    );
                }
            }
            foreach ($assignmentFilters as $__af) {
                \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $user->id . '_' . $__af);
            }
        }
        $this->_refreshTick = ($this->_refreshTick ?? 0) + 1;
    }

    /**
     * Fired by Echo when a message.status broadcast arrives (sent → delivered → read).
     * We do TWO things:
     *   1. Dispatch a lightweight browser event so JS can instantly update the
     *      SVG tick in the DOM without a round-trip (WhatsApp-like speed).
     *   2. Bump _refreshTick so Livewire eventually re-renders with authoritative
     *      server state (handles race-conditions and page-load replay).
     *
     * Event payload from MessageStatusUpdated::broadcastWith():
     *   { id, whatsapp_id, status }
     */
    public function onMessageStatusUpdated(array $event): void
    {
        // 1. Instant JS-side tick update — no round-trip
        $this->dispatch('message-status-updated', [
            'id'     => $event['id']     ?? null,
            'status' => $event['status'] ?? null,
        ]);

        // 2. Deferred server-side sync
        $this->_refreshTick = ($this->_refreshTick ?? 0) + 1;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Send text / internal note
     |──────────────────────────────────────────────────────────── */
    /**
     * sendMessage — saves message, fires broadcast, then render() updates the UI
     * in a single round-trip. The WA API call is deferred to terminating() so
     * the user never waits for the gateway response before seeing their message.
     * An optimistic bubble is injected by JS instantly (see chatApp.optimisticSend),
     * so the UX feels instantaneous even before this response arrives.
     */
    /**
     * Quick non-blocking TCP probe so offline local Reverb does not stall broadcasts.
     */
    private function isReverbReachable(): bool
    {
        if (config('broadcasting.default') !== 'reverb') {
            return true;
        }

        $host = (string) config('broadcasting.connections.reverb.options.host', '127.0.0.1');
        $port = (int) config('broadcasting.connections.reverb.options.port', 8080);

        if (!in_array($host, ['127.0.0.1', 'localhost', '0.0.0.0'], true)) {
            return true;
        }

        return (bool) \Illuminate\Support\Facades\Cache::remember("reverb_tcp_up_{$port}", 5, function () use ($port) {
            $sock = @stream_socket_client("tcp://127.0.0.1:{$port}", $errno, $errstr, 0.05);
            if ($sock) {
                @fclose($sock);
                return true;
            }
            return false;
        });
    }

    /**
     * Fast path for optimistic JS text sends (single item wrapper over batch pipeline).
     */
    #[Renderless]
    public function sendFastMessage(
        WhatsAppService $waService,
        string $body,
        ?int $quotedMessageId = null,
        ?bool $isInternal = null
    ): array {
        return $this->executeTextMessageBatch($waService, [[
            'conversationId' => $this->activeConversationId,
            'body'           => $body,
            'quotedId'       => $quotedMessageId,
            'isInternal'     => $isInternal ?? $this->internalNote,
            'mentions'       => $this->mentionedPhones,
        ]]);
    }

    /**
     * Renderless batch text / internal note sender: persists all DB records immediately
     * without triggering a 1.6MB Livewire HTML morph on every queued message, returning
     * tempId -> server id mappings so JS can keep subsequent queued bubbles visible until
     * one final settled sync renders the thread.
     */
    #[Renderless]
    public function sendFastMessageBatch(WhatsAppService $waService, array $items): array
    {
        return $this->executeTextMessageBatch($waService, $items);
    }

    /**
     * Re-renders the active Inbox view once after all queued fast sends settle.
     */
    public function syncAfterFastSend(): void
    {
        $this->dispatch('scroll-to-bottom');
    }

    /**
     * Shared ordered batch persistence & deferred WhatsApp/Reverb delivery.
     */
    private function executeTextMessageBatch(WhatsAppService $waService, array $items): array
    {
        $items = array_values(array_filter($items, fn ($i) => is_array($i)));
        if (empty($items)) {
            return ['confirmed' => [], 'failedTempIds' => []];
        }

        $this->mentionedPhones = [];
        $this->messageBody = '';
        $this->replyingToMessageId = null;

        $user = Auth::user();
        $isConnected = $this->isWhatsAppConnected(false);
        $convCache = [];
        $permCache = [];
        $rateLimiter = new \App\Services\SendRateLimiter();
        $deferredDeliveries = [];
        $touchedConvIds = [];
        $confirmed = [];
        $failedTempIds = [];
        $lastCreated = null;
        $hasWaMessage = false;

        $totalItems = count($items);
        foreach ($items as $idx => $item) {
            $tempId = isset($item['tempId']) ? (string) $item['tempId'] : null;
            $body = trim((string) ($item['body'] ?? ''));
            if ($body === '' || mb_strlen($body) > 4096) {
                if ($tempId !== null) {
                    $failedTempIds[] = $tempId;
                }
                continue;
            }

            $convId = (int) ($item['conversationId'] ?? $this->activeConversationId ?? 0);
            if ($convId <= 0) {
                if ($tempId !== null) {
                    $failedTempIds[] = $tempId;
                }
                continue;
            }

            if (!isset($convCache[$convId])) {
                $conv = Conversation::with('contact')->find($convId);
                if (!$conv) {
                    if ($tempId !== null) {
                        $failedTempIds[] = $tempId;
                    }
                    continue;
                }
                $this->authorizeConversationAccess($conv);
                $convCache[$convId] = $conv;
            }
            $conversation = $convCache[$convId];
            $scopedWa = $this->getScopedWaService($conversation, $waService);

            $isInternal = (bool) ($item['isInternal'] ?? false);
            $mentions = is_array($item['mentions'] ?? null) ? $item['mentions'] : [];

            if (!$isInternal) {
                if (!$isConnected) {
                    $this->isDeviceConnected = false;
                    $this->dispatch('toast', [
                        'message' => 'WhatsApp device is disconnected. Please connect your device in Settings to send messages.',
                        'type'    => 'error',
                    ]);
                    for ($rem = $idx; $rem < $totalItems; $rem++) {
                        $remTid = isset($items[$rem]['tempId']) ? (string) $items[$rem]['tempId'] : null;
                        if ($remTid !== null) {
                            $failedTempIds[] = $remTid;
                        }
                    }
                    break;
                }

                if (!isset($permCache[$convId])) {
                    $permCache[$convId] = $this->getGroupSendPermission($conversation);
                }
                $groupPerm = $permCache[$convId];
                if (!($groupPerm['can_send'] ?? true)) {
                    $this->addError('messageBody', $groupPerm['reason'] ?? 'Only admins can send messages in this group.');
                    if ($tempId !== null) {
                        $failedTempIds[] = $tempId;
                    }
                    continue;
                }

                if ($rateLimiter->isAtLimit()) {
                    $secs = $rateLimiter->secondsUntilReset();
                    $this->dispatch('toast', [
                        'message' => "WhatsApp Anti-Ban Protection: Team limit ({$rateLimiter->limit()} msgs/min) reached. Please wait {$secs}s before sending to protect our WhatsApp number.",
                        'type'    => 'warning',
                    ]);
                    for ($rem = $idx; $rem < $totalItems; $rem++) {
                        $remTid = isset($items[$rem]['tempId']) ? (string) $items[$rem]['tempId'] : null;
                        if ($remTid !== null) {
                            $failedTempIds[] = $remTid;
                        }
                    }
                    break;
                }
                $hasWaMessage = true;
            }

            $quotedId = !empty($item['quotedId']) ? (int) $item['quotedId'] : null;
            $quotedMessage = $quotedId ? Message::find($quotedId) : null;

            $message = Message::create([
                'conversation_id'   => $conversation->id,
                'sender_id'         => Auth::id(),
                'body'              => $body,
                'type'              => 'text',
                'is_internal'       => $isInternal,
                'status'            => $isInternal ? null : 'sending',
                'quoted_message_id' => $quotedMessage?->id,
            ]);

            if ($tempId !== null) {
                $confirmed[] = [
                    'tempId'         => $tempId,
                    'id'             => $message->id,
                    'conversationId' => $conversation->id,
                    'status'         => $message->status ?? 'sending',
                ];
            }

            $lastCreated = $message;
            $touchedConvIds[$conversation->id] = true;

            if ($message->is_internal) {
                try {
                    app(\App\Services\NotificationService::class)->notifyNewInternalNote($message);
                    $agents = \App\Models\User::where('id', '!=', auth()->id())->get(['id', 'name']);
                    foreach ($agents as $agent) {
                        if (stripos($body, '@' . $agent->name) !== false) {
                            $agent->notify(new \App\Notifications\TeamMessageNotification(
                                auth()->user()->name,
                                $body,
                                'mention'
                            ));
                            \App\Models\TemplateNotification::create([
                                'user_id'         => $agent->id,
                                'type'            => 'TASK',
                                'title'           => 'Task from ' . auth()->user()->name,
                                'message'         => $body,
                                'conversation_id' => $conversation->id,
                                'is_read'         => false,
                            ]);
                        }
                    }
                } catch (\Exception $e) {
                    Log::error('Internal note notification failed', ['error' => $e->getMessage()]);
                }
            }

            $waMessageBody = $body;
            if (!$isInternal && $conversation->is_group && !empty($mentions)) {
                $candidates = $this->getGroupMentionCandidates($scopedWa);
                if (in_array('all', $mentions, true)) {
                    $allPhones = array_column($candidates, 'phone');
                    $mentions = array_values(array_unique(array_merge($mentions, $allPhones)));
                    $mentions = array_values(array_filter($mentions, fn ($m) => $m !== 'all'));
                }
                foreach ($candidates as $c) {
                    if (in_array($c['phone'], $mentions, true)) {
                        $waMessageBody = str_ireplace('@' . $c['name'], '@' . $c['phone'], $waMessageBody);
                    }
                }
            }

            $deferredDeliveries[] = [
                'waService'    => $scopedWa,
                'conversation' => $conversation,
                'message'      => $message,
                'waBody'       => $waMessageBody,
                'quotedWaId'   => $quotedMessage?->whatsapp_id,
                'mentions'     => $mentions,
                'isInternal'   => $isInternal,
            ];
        }

        if ($hasWaMessage && $isConnected) {
            $this->internalNote = false;
        }

        if ($user && !empty($touchedConvIds)) {
            foreach (array_keys($touchedConvIds) as $cid) {
                \Illuminate\Support\Facades\Cache::forget('msgs_' . $user->id . '_conv_' . $cid . '_count_' . $this->messagesCount);
                \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $cid);
                \Illuminate\Support\Facades\Cache::forget('active_conv_' . $cid . '_' . $user->id);
            }
            \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $user->id);
        }

        if ($lastCreated) {
            $this->dispatch('scroll-to-bottom');
            $this->dispatch('message-sent', id: $lastCreated->id, conversation_id: $lastCreated->conversation_id);
        } else {
            $this->dispatch('message-sent');
        }

        if (!empty($deferredDeliveries)) {
            $canBroadcast = $this->isReverbReachable();
            app()->terminating(function () use ($deferredDeliveries, $canBroadcast) {
                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();
                }

                foreach ($deferredDeliveries as $job) {
                    /** @var Message $msg */
                    $msg = $job['message'];
                    if ($canBroadcast) {
                        try {
                            broadcast(new \App\Events\MessageSent($msg->load('sender', 'quotedMessage')))->toOthers();
                        } catch (\Exception $e) {
                            Log::error('MessageSent broadcast failed', ['error' => $e->getMessage()]);
                        }
                    }

                    if ($job['isInternal']) {
                        continue;
                    }

                    try {
                        $recipient = $this->resolveRecipient($job['conversation']);
                        $response = $job['quotedWaId']
                            ? $job['waService']->sendMessage($recipient, $job['waBody'], $job['quotedWaId'], $job['mentions'])
                            : $job['waService']->sendMessage($recipient, $job['waBody'], null, $job['mentions']);

                        $waId = $response['messages'][0]['id'] ?? null;
                        if ($waId) {
                            $sentMessage = Message::find($msg->id);
                            if ($sentMessage) {
                                $sentMessage->update(['whatsapp_id' => $waId, 'status' => 'sent']);
                                if ($canBroadcast) {
                                    try {
                                        event(new \App\Events\MessageStatusUpdated($sentMessage->fresh()));
                                    } catch (\Exception $e) {
                                        Log::error('MessageStatusUpdated broadcast failed', ['error' => $e->getMessage()]);
                                    }
                                }
                            }
                        }
                    } catch (\Exception $e) {
                        Log::error('WA sendMessage failed', ['error' => $e->getMessage(), 'conv' => $job['conversation']->id]);
                    }
                }
            });
        }

        return [
            'confirmed'     => $confirmed,
            'failedTempIds' => array_values(array_unique($failedTempIds)),
        ];
    }

    public function sendMessage(WhatsAppService $waService): void
    {
        $mentions = $this->mentionedPhones;
        $this->mentionedPhones = []; // reset for the next draft
        $this->validate([
            'messageBody'          => 'required|string|max:4096',
            'activeConversationId' => 'required|integer|exists:conversations,id',
        ]);

        $this->executeTextMessageBatch($waService, [[
            'conversationId' => $this->activeConversationId,
            'body'           => $this->messageBody,
            'quotedId'       => $this->replyingToMessageId,
            'isInternal'     => $this->internalNote,
            'mentions'       => $mentions,
        ]]);
    }

    public function getActiveConversationProperty(): ?Conversation
    {
        return $this->activeConversationId
            ? Conversation::with('contact')->find($this->activeConversationId)
            : null;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Scheduled Messages functionality
     |──────────────────────────────────────────────────────────── */
    public function openScheduleModal(?string $preset = null): void
    {
        if (!$this->isWhatsAppConnected()) {
            $this->isDeviceConnected = false;
            $this->dispatch('toast', type: 'error', message: 'WhatsApp device is disconnected. Please connect your device in Settings to schedule messages.');
            return;
        }

        $this->scheduleCustomBody = $this->messageBody;

        // Auto-detect contact country & timezone from phone
        $conv = $this->activeConversationId
            ? Conversation::with('contact')->find($this->activeConversationId)
            : null;
        $contactPhone = $conv?->contact?->phone;
        $this->scheduleDetectedContactTz = \App\Helpers\TimezoneHelper::detectTimezoneFromPhone($contactPhone);

        // Default to client's timezone if detected, otherwise system default
        $sysTz = \App\Helpers\TimezoneHelper::getSystemTimezone();
        $this->scheduleTimezone = $this->scheduleDetectedContactTz ? $this->scheduleDetectedContactTz['timezone'] : $sysTz;

        if ($preset) {
            $this->applySchedulePreset($preset);
        } else {
            // Default to current time in the selected timezone
            $this->scheduleTime = \Carbon\Carbon::now($this->scheduleTimezone)->format('Y-m-d\TH:i');
        }
        $this->showScheduleModal = true;
    }

    public function closeScheduleModal(): void
    {
        $this->showScheduleModal = false;
    }

    public function updatedScheduleTimezone($tz): void
    {
        $this->scheduleTimezone = \App\Helpers\TimezoneHelper::normalizeTimezone($tz);
        $this->scheduleTime = \Carbon\Carbon::now($this->scheduleTimezone)->format('Y-m-d\TH:i');
    }

    public function updatedEditScheduleTimezone($tz): void
    {
        $this->editScheduleTimezone = \App\Helpers\TimezoneHelper::normalizeTimezone($tz);
    }

    public function applySchedulePreset(string $preset): void
    {
        $tz = $this->scheduleTimezone ?: \App\Helpers\TimezoneHelper::getSystemTimezone();
        $baseNow = \Carbon\Carbon::now($tz);

        $dt = match ($preset) {
            'now', 'current'                     => $baseNow->copy(),
            '5m', '5_min'                        => $baseNow->copy()->addMinutes(5),
            '15m', '15_min'                      => $baseNow->copy()->addMinutes(15),
            '30m', '30_min'                      => $baseNow->copy()->addMinutes(30),
            '1h', '1_hour'                       => $baseNow->copy()->addHour(),
            '2h', '2_hours'                      => $baseNow->copy()->addHours(2),
            '3h', '3_hours'                      => $baseNow->copy()->addHours(3),
            '4h', '4_hours'                      => $baseNow->copy()->addHours(4),
            '6h', '6_hours'                      => $baseNow->copy()->addHours(6),
            '12h', '12_hours'                    => $baseNow->copy()->addHours(12),
            'tomorrow_morning', 'tomorrow_9am'   => $baseNow->copy()->addDay()->setTime(9, 0, 0),
            'tomorrow_afternoon', 'tomorrow_2pm' => $baseNow->copy()->addDay()->setTime(14, 0, 0),
            'tomorrow_evening', 'tomorrow_6pm'   => $baseNow->copy()->addDay()->setTime(18, 0, 0),
            default                              => $baseNow->copy(),
        };

        $this->scheduleTime = $dt->format('Y-m-d\TH:i');
    }

    public function submitScheduleMessage(?string $scheduledAt = null, ?string $body = null): void
    {
        if (!$this->isWhatsAppConnected()) {
            $this->isDeviceConnected = false;
            $this->dispatch('toast', type: 'error', message: 'WhatsApp device is disconnected. Please connect your device in Settings to schedule messages.');
            return;
        }

        $timeStr = $scheduledAt ?: $this->scheduleTime;
        $content = trim($body ?? ($this->scheduleCustomBody ?: $this->messageBody));

        if (empty($content)) {
            $this->dispatch('toast', type: 'error', message: 'Please enter a message to schedule.');
            return;
        }

        if (!$this->activeConversationId) {
            $this->dispatch('toast', type: 'error', message: 'No active conversation selected.');
            return;
        }

        $conversation = Conversation::find($this->activeConversationId);
        if (!$conversation) {
            $this->dispatch('toast', type: 'error', message: 'Conversation not found.');
            return;
        }
        $this->authorizeConversationAccess($conversation);

        if (!$this->internalNote && $conversation->is_group) {
            $groupPerm = $this->getGroupSendPermission($conversation);
            if (!($groupPerm['can_send'] ?? true)) {
                $this->dispatch('toast', type: 'error', message: $groupPerm['reason'] ?? 'Only admins can send messages in this group.');
                return;
            }
        }

        $selectedTz = $this->scheduleTimezone ?: \App\Helpers\TimezoneHelper::getSystemTimezone();
        try {
            $targetDt = \Carbon\Carbon::parse($timeStr, $selectedTz);
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Invalid schedule date/time format.');
            return;
        }

        $nowTz = \Carbon\Carbon::now($selectedTz);
        if ($targetDt->isPast()) {
            if ($targetDt->greaterThanOrEqualTo($nowTz->copy()->subMinutes(2))) {
                // Within grace window (user picked current time or seconds ticked during typing)
                $targetDt = $nowTz->copy()->addSeconds(5);
            } else {
                $this->dispatch('toast', type: 'error', message: 'Scheduled time must be in the future.');
                return;
            }
        }

        $sysTz = \App\Helpers\TimezoneHelper::getSystemTimezone();
        $storedDt = $targetDt->copy()->setTimezone($sysTz);

        $scheduled = \App\Models\ScheduledMessage::create([
            'conversation_id' => $conversation->id,
            'user_id'         => Auth::id(),
            'message_body'    => $content,
            'scheduled_at'    => $storedDt,
            'status'          => 'pending',
            'meta_json'       => [
                'timezone'         => $selectedTz,
                'target_time'      => $timeStr,
                'target_formatted' => $targetDt->format('D, d M Y - h:i A') . ' (' . \App\Helpers\TimezoneHelper::getGmtOffset($selectedTz) . ')',
                'system_formatted' => $storedDt->format('D, d M Y - h:i A') . ' (' . \App\Helpers\TimezoneHelper::getGmtOffset($sysTz) . ')',
            ],
        ]);

        try {
            \App\Jobs\SendScheduledMessageJob::dispatch($scheduled->id)->delay($storedDt);
        } catch (\Exception $e) {
            Log::warning('SendScheduledMessageJob dispatch failed: ' . $e->getMessage());
        }

        if ($this->messageBody === $content) {
            $this->messageBody = '';
        }
        $this->scheduleCustomBody = '';
        $this->showScheduleModal  = false;
        $this->bustConvMetaCache($conversation->id);

        $toastTime = $targetDt->format('d M, h:i A');
        if ($selectedTz !== $sysTz) {
            $toastTime .= " ({$selectedTz})";
        }
        $this->dispatch('toast', type: 'success', message: 'Message scheduled for ' . $toastTime);
    }

    public function cancelScheduledMessage(int $id): void
    {
        $scheduled = \App\Models\ScheduledMessage::where('id', $id)
            ->where('conversation_id', $this->activeConversationId)
            ->first();

        if ($scheduled) {
            $scheduled->update(['status' => 'cancelled']);
            $this->bustConvMetaCache($scheduled->conversation_id);
            $this->dispatch('toast', type: 'success', message: 'Scheduled message cancelled.');
        } else {
            $this->dispatch('toast', type: 'error', message: 'Scheduled message not found.');
        }
    }

    public function sendScheduledMessageNow(int $id): void
    {
        $scheduled = \App\Models\ScheduledMessage::where('id', $id)
            ->where('conversation_id', $this->activeConversationId)
            ->first();

        if (!$scheduled) {
            $this->dispatch('toast', type: 'error', message: 'Scheduled message not found.');
            return;
        }

        if (!$this->isWhatsAppConnected()) {
            $this->isDeviceConnected = false;
            $this->dispatch('toast', type: 'error', message: 'WhatsApp device is disconnected. Please connect your device in Settings to send messages.');
            return;
        }

        if ($scheduled->status !== 'pending') {
            $this->dispatch('toast', type: 'error', message: 'This message has already been processed.');
            return;
        }

        $service = app(\App\Services\ScheduledMessageService::class);
        $success = $service->send($scheduled);

        $this->bustConvMetaCache($scheduled->conversation_id);
        $this->_refreshTick++;

        if ($success) {
            $this->dispatch('toast', type: 'success', message: 'Scheduled message sent now!');
        } else {
            $this->dispatch('toast', type: 'error', message: 'Failed to send scheduled message: ' . ($scheduled->error_message ?? 'Unknown error'));
        }
    }

    public function startEditScheduledMessage(int $id): void
    {
        $scheduled = \App\Models\ScheduledMessage::where('id', $id)
            ->where('conversation_id', $this->activeConversationId)
            ->first();

        if ($scheduled && $scheduled->status === 'pending') {
            $this->editingScheduledMessageId = $scheduled->id;
            $this->editScheduleBody          = $scheduled->message_body;

            $metaTz = $scheduled->meta_json['timezone'] ?? null;
            $sysTz  = \App\Helpers\TimezoneHelper::getSystemTimezone();
            $this->editScheduleTimezone      = $metaTz ?: $sysTz;

            // Display in the scheduled message's chosen timezone
            $this->editScheduleTime          = $scheduled->scheduled_at->copy()->setTimezone($this->editScheduleTimezone)->format('Y-m-d\TH:i');
        }
    }

    public function cancelEditScheduledMessage(): void
    {
        $this->editingScheduledMessageId = null;
        $this->editScheduleBody          = '';
        $this->editScheduleTime          = '';
    }

    public function saveEditScheduledMessage(): void
    {
        if (!$this->editingScheduledMessageId) return;

        $content = trim($this->editScheduleBody);
        if (empty($content)) {
            $this->dispatch('toast', type: 'error', message: 'Message cannot be empty.');
            return;
        }

        $selectedTz = $this->editScheduleTimezone ?: \App\Helpers\TimezoneHelper::getSystemTimezone();
        try {
            $targetDt = \Carbon\Carbon::parse($this->editScheduleTime, $selectedTz);
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: 'Invalid schedule date/time format.');
            return;
        }

        $nowTz = \Carbon\Carbon::now($selectedTz);
        if ($targetDt->isPast()) {
            if ($targetDt->greaterThanOrEqualTo($nowTz->copy()->subMinutes(2))) {
                $targetDt = $nowTz->copy()->addSeconds(5);
            } else {
                $this->dispatch('toast', type: 'error', message: 'Scheduled time must be in the future.');
                return;
            }
        }

        $sysTz = \App\Helpers\TimezoneHelper::getSystemTimezone();
        $storedDt = $targetDt->copy()->setTimezone($sysTz);

        $scheduled = \App\Models\ScheduledMessage::where('id', $this->editingScheduledMessageId)
            ->where('conversation_id', $this->activeConversationId)
            ->first();

        if ($scheduled) {
            $meta = $scheduled->meta_json ?? [];
            $meta['timezone']         = $selectedTz;
            $meta['target_time']      = $this->editScheduleTime;
            $meta['target_formatted'] = $targetDt->format('D, d M Y - h:i A') . ' (' . \App\Helpers\TimezoneHelper::getGmtOffset($selectedTz) . ')';
            $meta['system_formatted'] = $storedDt->format('D, d M Y - h:i A') . ' (' . \App\Helpers\TimezoneHelper::getGmtOffset($sysTz) . ')';

            $scheduled->update([
                'message_body' => $content,
                'scheduled_at' => $storedDt,
                'meta_json'    => $meta,
            ]);

            try {
                \App\Jobs\SendScheduledMessageJob::dispatch($scheduled->id)->delay($storedDt);
            } catch (\Exception $e) {}

            $this->bustConvMetaCache($scheduled->conversation_id);
            $this->cancelEditScheduledMessage();

            $toastTime = $targetDt->format('d M, h:i A');
            if ($selectedTz !== $sysTz) {
                $toastTime .= " ({$selectedTz})";
            }
            $this->dispatch('toast', type: 'success', message: 'Scheduled message updated for ' . $toastTime);
        }
    }

    public function checkAndSendDueScheduledMessages(): void
    {
        if (\App\Models\ScheduledMessage::due()->exists()) {
            try {
                $count = app(\App\Services\ScheduledMessageService::class)->sendDueMessages();
                if ($count > 0 && $this->activeConversationId) {
                    $this->bustConvMetaCache($this->activeConversationId);
                }
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('checkAndSendDueScheduledMessages error: ' . $e->getMessage());
            }
        }

        if (\App\Models\WhatsAppStatusRecord::where('status', 'scheduled')->where('scheduled_at', '<=', now())->exists()) {
            try {
                app(\App\Services\WhatsAppStatusService::class)->sendDueScheduledStatuses();
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('checkAndSendDueScheduledStatuses from inbox error: ' . $e->getMessage());
            }
        }
    }

    /* ─────────────────────────────────────────────────────────────
     |  Send attachment
     |──────────────────────────────────────────────────────────── */
    //     public function sendAttachment(WhatsAppService $waService): void
    //     {
    //         if (! $this->attachment) {
    //             $this->addError('attachment', 'File upload not yet complete. Please wait a moment and try again.');
    //             return;
    //         }

    //         $this->validate([
    //             'attachment'           => 'required|file',
    //             'activeConversationId' => 'required|integer|exists:conversations,id',
    //         ]);

    //         $conversation = Conversation::with('contact')->findOrFail($this->activeConversationId);
    //         $this->authorizeConversationAccess($conversation);

    //         $file      = $this->attachment;
    //         $mime      = $file->getMimeType();
    //         $origName  = $file->getClientOriginalName();
    //         $sizeBytes = $file->getSize();
    //         $type      = $this->mimeToWaType($mime);

    //         $allowedMimes = [
    //             'image'    => ['image/jpeg', 'image/png', 'image/webp'],
    //             'video'    => ['video/mp4', 'video/3gpp', 'video/quicktime', 'video/webm', 'video/x-msvideo'],
    //             'audio'    => ['audio/aac', 'audio/mp4', 'audio/mpeg', 'audio/amr', 'audio/ogg', 'audio/ogg; codecs=opus'],
    //             'document' => [
    //                 'application/pdf',
    //                 'application/msword',
    //                 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    //                 'application/vnd.ms-excel',
    //                 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    //                 'application/vnd.ms-powerpoint',
    //                 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    //                 'text/plain',
    //                 'application/zip',
    //                 'application/x-zip-compressed',
    //             ],
    //         ];

    //         $maxSizeBytes = [
    //             'image'    => 5  * 1024 * 1024,
    //             'video'    => 16 * 1024 * 1024,
    //             'audio'    => 16 * 1024 * 1024,
    //             'document' => 100 * 1024 * 1024,
    //         ];

    //         $mimeBase = explode(';', $mime)[0];

    //         if (isset($allowedMimes[$type]) && ! in_array($mimeBase, $allowedMimes[$type])) {
    //             $this->addError('attachment', "Unsupported file format '{$mimeBase}' for type '{$type}'.");
    //             return;
    //         }

    //         if (isset($maxSizeBytes[$type]) && $sizeBytes > $maxSizeBytes[$type]) {
    //             $maxMb  = $maxSizeBytes[$type] / (1024 * 1024);
    //             $fileMb = number_format($sizeBytes / (1024 * 1024), 1);
    //             $this->addError('attachment', "File too large ({$fileMb} MB). Max {$maxMb} MB for {$type}.");
    //             return;
    //         }

    //         try {
    //             $storedPath = $file->storePublicly('whatsapp-media', 'public');
    //             if (! $storedPath) {
    //                 $this->addError('attachment', 'Failed to store the file. Please try again.');
    //                 return;
    //             }
    //         } catch (\Exception $e) {
    //             $this->addError('attachment', 'File storage error: ' . $e->getMessage());
    //             return;
    //         }

    //         $publicUrl = asset('storage/' . $storedPath);

    //         $message = Message::create([
    //             'conversation_id' => $conversation->id,
    //             'sender_id'       => Auth::id(),
    //             'body'            => $this->messageBody ?: '',
    //             'type'            => $type,
    //             'media_url'       => $storedPath,
    //             'is_internal'     => false,
    //             'meta_json'       => [
    //                 'filename'  => $origName,
    //                 'mime_type' => $mime,
    //                 'file_size' => $sizeBytes,
    //             ],
    //         ]);

    //         $conversation->touch();

    //         try {
    //             $caption  = $this->messageBody ?: '';
    //             $response = match ($type) {
    //                 'image'  => $waService->sendImage($conversation->contact->phone, $publicUrl, $caption),
    //                 'video'  => $waService->sendVideo($conversation->contact->phone, $publicUrl, $caption),
    //                 'audio'  => $waService->sendAudio($conversation->contact->phone, $publicUrl),
    //                 default  => $waService->sendDocument($conversation->contact->phone, $publicUrl, $origName, $caption),
    //             };
    //             $waId = $response['messages'][0]['id'] ?? null;
    //             if ($waId) {
    //                 $message->update(['whatsapp_id' => $waId, 'status' => 'sent']);
    //             }
    //         } catch (\Exception $e) {
    //             Log::error('WA sendAttachment failed', ['error' => $e->getMessage(), 'conv' => $conversation->id]);
    //         }

    //         $this->attachment      = null;
    //         $this->attachmentReady = false;
    //         $this->messageBody     = '';

    //         try {
    //             event(new \App\Events\MessageSent($message->load('sender')));
    //         } catch (\Exception $e) {
    //             Log::error('MessageSent broadcast failed', ['error' => $e->getMessage()]);
    //         }

    //         $this->dispatch('scroll-to-bottom');
    //         $this->dispatch('attachment-sent');
    //     }
    #[Renderless]
    public function sendAttachment(
        \App\Services\WhatsAppService $waService,
        MediaShareService             $mediaShareService
    ): void {
        if (! $this->attachmentTmpPath && ! $this->attachment) {
            $this->addError('attachment', 'File upload not yet complete. Please wait a moment and try again.');
            return;
        }

        $this->validate([
            'activeConversationId' => 'required|integer|exists:conversations,id',
        ]);

        $conversation = \App\Models\Conversation::with('contact')->findOrFail($this->activeConversationId);
        $this->authorizeConversationAccess($conversation);
        $waService = $this->getScopedWaService($conversation, $waService);

        if (!$this->isWhatsAppConnected()) {
            $this->isDeviceConnected = false;
            $this->dispatch('toast', [
                'message' => 'WhatsApp device is disconnected. Please connect your device in Settings to send files.',
                'type'    => 'error',
            ]);
            return;
        }

        $groupPerm = $this->getGroupSendPermission($conversation);
        if (!($groupPerm['can_send'] ?? true)) {
            $this->addError('attachment', $groupPerm['reason'] ?? 'Only admins can send messages in this group.');
            return;
        }

        // WhatsApp Anti-Ban Protection: Check team rate limit
        $rateLimiter = new \App\Services\SendRateLimiter();
        if ($rateLimiter->isAtLimit()) {
            $secs = $rateLimiter->secondsUntilReset();
            $this->dispatch('toast', [
                'message' => "WhatsApp Anti-Ban Protection: Team limit ({$rateLimiter->limit()} msgs/min) reached. Please wait {$secs}s before sending attachments.",
                'type'    => 'warning',
            ]);
            $this->dispatch('message-sent');
            $this->dispatch('inbox-refresh');
            return;
        }

        if ($this->attachmentTmpPath) {
            $tmpFull   = storage_path('app/' . $this->attachmentTmpPath);
            $file      = new \Illuminate\Http\UploadedFile($tmpFull, $this->attachmentOrigName, $this->attachmentMime, null, true);
            $mime      = $this->attachmentMime;
            $origName  = $this->attachmentOrigName;
            $sizeBytes = $this->attachmentSize;
        } else {
            $file      = $this->attachment;
            $mime      = $file->getMimeType();
            $origName  = $file->getClientOriginalName();
            $sizeBytes = $file->getSize();
        }

        $type = $this->mimeToWaType($mime, $origName);

        // ── Validate & store via service (deduplication, size check) ──
        try {
            $share = $mediaShareService->storeUploadedMedia(
                $file,
                $conversation,
                \Illuminate\Support\Facades\Auth::user(),
                ['expires_in_hours' => $this->shareExpiryHours, 'media_type' => $type]
            );
        } catch (\InvalidArgumentException $e) {
            $this->addError('attachment', $e->getMessage());
            return;
        } catch (\RuntimeException $e) {
            $this->addError('attachment', 'File storage error: ' . $e->getMessage());
            return;
        }

        // ── Create the conversation message immediately ────────────────
        $message = \App\Models\Message::create([
            'conversation_id' => $conversation->id,
            'sender_id'       => \Illuminate\Support\Facades\Auth::id(),
            'body'            => $this->messageBody ?: '',
            'type'            => $type,
            'media_url'       => $share->storage_path,
            'is_internal'     => false,
            'meta_json'       => [
                'filename'      => $origName,
                'mime_type'     => $mime,
                'file_size'     => $sizeBytes,
                'share_id'      => $share->id,
            ],
        ]);

        $conversation->touch();
        $mediaShareService->linkMessage($share, $message);

        // ── Broadcast immediately so the UI shows the bubble ─────────
        try {
            event(new MediaShared($share->refresh()));
            event(new \App\Events\MessageSent($message->load('sender')));
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('MediaShared broadcast failed (pre-send)', ['error' => $e->getMessage()]);
        }

        // ── Clean up state before the response is flushed ────────────
        $tmpPathForDeferred   = $this->attachmentTmpPath;
        $this->attachmentTmpPath  = null;
        $this->attachmentOrigName = null;
        $this->attachmentMime     = null;
        $this->attachmentSize     = null;
        $this->attachment         = null;
        $this->attachmentReady    = false;
        $this->messageBody        = '';

        $this->dispatch('scroll-to-bottom');
        $this->dispatch('inbox-refresh');
        $this->dispatch('attachment-sent');

        // ── Defer the actual WhatsApp API call (slow) to after the response ──
        // This is the key speed fix: the user sees the message bubble instantly.
        // The WA gateway call runs after the HTTP response is already flushed.
        $shareId     = $share->id;
        $messageId   = $message->id;
        $convId      = $conversation->id;
        $recipient   = $this->resolveRecipient($conversation);

        app()->terminating(function () use (
            $waService,
            $mediaShareService,
            $shareId,
            $messageId,
            $convId,
            $recipient,
            $type,
            $origName,
            $tmpPathForDeferred
        ) {
            try {
                $share   = \App\Models\MediaShare::find($shareId);
                $message = \App\Models\Message::find($messageId);
                if (! $share || ! $message) return;

                $localPath = \Illuminate\Support\Facades\Storage::disk('public')->path($share->storage_path);
                $caption   = $message->body ?: '';

                $response = match ($type) {
                    'image'          => $waService->sendImageFile($recipient, $localPath, $caption),
                    'video'          => $waService->sendVideoFile($recipient, $localPath, $caption),
                    'audio', 'voice' => $waService->sendAudioFile($recipient, $localPath),
                    default          => $waService->sendDocumentFile($recipient, $localPath, $origName, $caption),
                };

                $waId = $response['messages'][0]['id'] ?? null;
                if ($waId) {
                    $message->update(['whatsapp_id' => $waId, 'status' => 'sent']);
                    $share->markSent();
                    try {
                        event(new \App\Events\MessageStatusUpdated($message->fresh()));
                    } catch (\Exception $e2) {
                        \Illuminate\Support\Facades\Log::error('MessageStatusUpdated broadcast failed', ['error' => $e2->getMessage()]);
                    }
                }
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('WA sendAttachment (deferred) failed', [
                    'error' => $e->getMessage(),
                    'conv'  => $convId,
                ]);
                // Mark share failed so UI can show error state
                try {
                    $share = \App\Models\MediaShare::find($shareId);
                    if ($share) $share->markFailed($e->getMessage());
                } catch (\Exception $e2) {
                }
            } finally {
                // Always clean up the tmp file
                if ($tmpPathForDeferred) {
                    $tmpFull = storage_path('app/' . $tmpPathForDeferred);
                    if (file_exists($tmpFull)) @unlink($tmpFull);
                }
            }
        });
    }
    public function toggleMediaHistory(): void
    {
        $this->showMediaHistory = ! $this->showMediaHistory;
    }

    public function setMediaHistoryFilter(string $filter): void
    {
        $allowed = ['all', 'image', 'video', 'audio', 'document'];
        if (in_array($filter, $allowed)) {
            $this->mediaHistoryFilter = $filter;
        }
    }
    public function openForwardModal(int $messageId): void
    {
        $this->openBulkShareModal($messageId);
    }

    public function closeForwardModal(): void
    {
        $this->closeBulkShareModal();
    }

    /* ─────────────────────────────────────────────────────────────
     |  Message Deletion
     |──────────────────────────────────────────────────────────── */

    public function deleteMessageForMe(int $messageId): void
    {
        $message = Message::findOrFail($messageId);

        // Ensure user has access
        $conversation = Conversation::findOrFail($message->conversation_id);
        $this->authorizeConversationAccess($conversation);

        $waId = $message->whatsapp_id;
        $phone = $this->resolveRecipient($conversation);

        // Call API to delete for me (if we have waId and phone) in the background so it doesn't block UI
        // NOTE: defer() is a global helper (Illuminate\Foundation\helpers.php), NOT a Facade.
        // Calling it as \Illuminate\Support\Facades\defer() throws "Call to undefined function"
        // which aborts the whole request before the local delete below ever runs.
        if ($waId && $phone) {
            try {
                app(\App\Services\WhatsAppService::class)->deleteMessage($waId, $phone);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('WA deleteMessage (For Me) failed', ['error' => $e->getMessage()]);
                $this->dispatch('toast', type: 'error', message: 'Failed to delete on WhatsApp: ' . $e->getMessage());
                return;
            }
        }

        // Delete locally
        $message->delete();

        // Bust cache
        $user = \Illuminate\Support\Facades\Auth::user();
        if ($user) {
            \Illuminate\Support\Facades\Cache::forget('msgs_' . $user->id . '_conv_' . $this->activeConversationId);
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $this->activeConversationId);
        }

        $this->dispatch('inbox-refresh');
        $this->dispatch('toast', type: 'success', message: 'Message deleted for you.');
    }

    public function deleteMessageForEveryone(int $messageId): void
    {
        $message = Message::findOrFail($messageId);

        // Ensure user has access
        $conversation = Conversation::findOrFail($message->conversation_id);
        $this->authorizeConversationAccess($conversation);

        // Only allow deleting outgoing messages for everyone
        if (!$message->isOutgoing()) {
            $this->dispatch('toast', type: 'error', message: 'You can only delete your own messages for everyone.');
            return;
        }

        $waId = $message->whatsapp_id;
        $phone = $this->resolveRecipient($conversation);

        if ($waId && $phone) {
            try {
                app(\App\Services\WhatsAppService::class)->revokeMessage($waId, $phone);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('WA revokeMessage failed', ['error' => $e->getMessage()]);
                $this->dispatch('toast', type: 'error', message: 'Failed to revoke on WhatsApp: ' . $e->getMessage());
                return;
            }
        }

        // Update local message to show it as deleted
        $message->update([
            'body' => 'This message was deleted.',
            'status' => 'revoked',
            'type' => 'text',
            'media_url' => null,
        ]);

        // Bust cache
        $user = \Illuminate\Support\Facades\Auth::user();
        if ($user) {
            \Illuminate\Support\Facades\Cache::forget('msgs_' . $user->id . '_conv_' . $this->activeConversationId);
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $this->activeConversationId);
        }

        // Broadcast to other connected clients/tabs in the background — this tab already
        // has the update via its own Livewire re-render, so there's no need to make the
        // person who clicked "Delete" wait on a broadcast round-trip.
        $freshMessage = $message->fresh();
        app()->terminating(function () use ($freshMessage) {
            try {
                event(new \App\Events\MessageReceived($freshMessage));
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('MessageReceived broadcast (revoke) failed', ['error' => $e->getMessage()]);
            }
        });

        $this->dispatch('inbox-refresh');
        $this->dispatch('toast', type: 'success', message: 'Message deleted for everyone.');
    }

    /* ─────────────────────────────────────────────────────────────
     |  Bulk / Multi-Share Modal
     |──────────────────────────────────────────────────────────── */

    public function retryMediaDownload(int $messageId): void
    {
        $message = \App\Models\Message::with('conversation.contact')->find($messageId);
        if (!$message) return;

        $meta = $message->meta_json ?? [];
        $mediaPath = $meta['gowa_media_path'] ?? $message->media_id ?? null;
        $waService = app(\App\Services\WhatsAppService::class);

        if (!$mediaPath && $message->whatsapp_id) {
            $conv = $message->conversation;
            $phone = $conv?->is_group
                ? $conv->group_jid
                : ($conv?->contact?->phone ?? null);

            if ($phone) {
                $info = $waService->getMessageMediaInfo($phone, $message->whatsapp_id);
                $mediaPath = $info['url'] ?? null;
            }
        }

        if ($mediaPath) {
            $mime = $meta['mime_type'] ?? null;
            if (!$mime) {
                $pathNoQuery = parse_url($mediaPath, PHP_URL_PATH) ?? $mediaPath;
                $ext = strtolower(pathinfo($pathNoQuery, PATHINFO_EXTENSION));
                $mime = match ($ext) {
                    'jpg', 'jpeg', 'jfif', 'jpe' => 'image/jpeg',
                    'png'         => 'image/png',
                    'gif'         => 'image/gif',
                    'webp'        => 'image/webp',
                    'heic', 'heif'=> 'image/heif',
                    'mp4', 'mov'  => 'video/mp4',
                    'mp3'         => 'audio/mpeg',
                    'ogg', 'opus' => 'audio/ogg',
                    'wav'         => 'audio/wav',
                    'pdf'         => 'application/pdf',
                    default       => 'application/octet-stream',
                };
            }

            $extension = \App\Services\WhatsAppService::mimeToExtension($mime);
            $storedPath = $waService->downloadAndStoreMedia($mediaPath, $extension);

            if ($storedPath) {
                $meta['mime_type']       = $mime;
                $meta['gowa_media_path'] = $mediaPath;
                unset($meta['pending_manual_download']);

                $message->update([
                    'media_url' => $storedPath,
                    'meta_json' => $meta,
                ]);

                \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $message->conversation_id);
                $this->dispatch('toast', type: 'success', message: 'Media downloaded successfully.');
                return;
            }
        }

        $this->dispatch('toast', type: 'error', message: 'Could not download media from WhatsApp. Please try again.');
    }

    /**
     * Open the bulk-share modal pre-loaded with one or more message IDs.
     * Called from the Share button on a media bubble (single) or from
     * a multi-select action bar (multiple).
     *
     * @param  int|array  $messageIds
     */
    public function openBulkShareModal(int|array $messageIds): void
    {
        $ids = is_array($messageIds) ? $messageIds : [$messageIds];

        // Validate: each message must exist and have content or media
        $valid = \App\Models\Message::whereIn('id', $ids)
            ->where(function ($q) {
                $q->whereNotNull('media_url')
                  ->orWhere(function ($q2) {
                      $q2->whereNotNull('body')->where('body', '!=', '');
                  });
            })
            ->pluck('id')
            ->toArray();

        if (empty($valid)) {
            $this->dispatch('toast', type: 'error', message: 'No message found to forward.');
            return;
        }

        $this->bulkShareMessageIds       = $valid;
        $this->bulkShareTargetIds        = [];
        $this->bulkShareTargetContactIds = [];
        $this->bulkShareTargetPhones     = [];
        $this->bulkShareResults          = [];
        $this->forwardSearch             = '';
        $this->forwardTab                = 'chats';
        $this->forwardNewPhone           = '';
        $this->forwardNewName            = '';
        $this->forwardFromPhone          = $this->resolveForwardSendingPhone(null, null, $valid);
        $this->showBulkShareModal        = true;
    }

    public function closeBulkShareModal(): void
    {
        $this->showBulkShareModal        = false;
        $this->bulkShareMessageIds       = [];
        $this->bulkShareTargetIds        = [];
        $this->bulkShareTargetContactIds = [];
        $this->bulkShareTargetPhones     = [];
        $this->bulkShareResults          = [];
        $this->forwardSearch             = '';
        $this->forwardTab                = 'chats';
        $this->forwardNewPhone           = '';
        $this->forwardNewName            = '';
        $this->forwardFromPhone          = null;
    }

    public function setForwardFromPhone(?string $phone): void
    {
        $clean = $phone ? preg_replace('/\D/', '', $phone) : null;
        if (!$clean) {
            return;
        }
        $matched = \App\Models\WhatsAppDevice::whereRaw(
            "REPLACE(REPLACE(phone_number, '+', ''), ' ', '') = ?",
            [$clean]
        )->value('phone_number');
        $this->forwardFromPhone = $matched ?: $clean;
        // Clear chat-specific IDs when switching device so user picks chats on the selected device
        $this->bulkShareTargetIds = [];
    }

    private function resolveForwardSendingPhone(
        ?\App\Models\Conversation $sourceConv = null,
        $sourceMessages = null,
        array $messageIds = []
    ): ?string {
        if (!empty($this->forwardFromPhone)) {
            return $this->forwardFromPhone;
        }
        if ($this->activePhoneFilter && $this->activePhoneFilter !== 'all') {
            return $this->activePhoneFilter;
        }
        if ($sourceConv && !empty($sourceConv->connected_phone)) {
            return $sourceConv->connected_phone;
        }
        if ($this->activeConversationId) {
            $activeConvPhone = \App\Models\Conversation::where('id', $this->activeConversationId)->value('connected_phone');
            if (!empty($activeConvPhone)) {
                return $activeConvPhone;
            }
        }
        if ($sourceMessages && $sourceMessages->isNotEmpty()) {
            $firstSrc = $sourceMessages->first();
            $srcPhone = $firstSrc?->conversation?->connected_phone
                ?: ($firstSrc ? \App\Models\Conversation::where('id', $firstSrc->conversation_id)->value('connected_phone') : null);
            if (!empty($srcPhone)) {
                return $srcPhone;
            }
        }
        if (!empty($messageIds)) {
            $convId = \App\Models\Message::whereIn('id', $messageIds)->value('conversation_id');
            if ($convId) {
                $convPhone = \App\Models\Conversation::where('id', $convId)->value('connected_phone');
                if (!empty($convPhone)) {
                    return $convPhone;
                }
            }
        }
        return $this->getActivePhone();
    }

    public function clearAllForwardTargets(): void
    {
        $this->bulkShareTargetIds        = [];
        $this->bulkShareTargetContactIds = [];
        $this->bulkShareTargetPhones     = [];
    }

    public function openCreateTicketModal(int $messageId): void
    {
        $message = Message::with(['conversation.contact'])->find($messageId);
        if (!$message) {
            $this->dispatch('toast', type: 'error', message: 'Message not found.');
            return;
        }

        // Check if ticket already exists
        $existingTicket = Ticket::where('message_id', $messageId)->first();
        if ($existingTicket) {
            $this->dispatch('toast', type: 'info', message: "Ticket #{$existingTicket->ticket_number} already exists for this message.");
            return;
        }

        $contactName = $message->conversation?->contact?->name 
            ?? $message->group_sender_name 
            ?? $message->conversation?->contact?->phone 
            ?? 'Customer';

        $bodyPreview = mb_substr(trim(strip_tags((string)$message->body)), 0, 50);
        $this->ticketMessageId = $messageId;
        $this->ticketSubject = $bodyPreview ?: "Inquiry from {$contactName}";
        $this->ticketDescription = (string)$message->body;
        $this->ticketPriority = 'medium';
        $this->ticketCategory = 'Support';
        $this->ticketAssignedTo = auth()->id();
        $this->ticketDueAt = null;
        $this->ticketInternalNotes = '';
        $this->showCreateTicketModal = true;

        $this->dispatch('open-ticket-modal', [
            'id'     => $messageId,
            'body'   => (string)$message->body,
            'sender' => $contactName,
        ]);
    }

    public function closeCreateTicketModal(): void
    {
        $this->showCreateTicketModal = false;
        $this->ticketMessageId = null;
        $this->ticketSubject = '';
        $this->ticketDescription = '';
        $this->ticketPriority = 'medium';
        $this->ticketAssignedTo = null;
        $this->ticketCategory = 'Support';
        $this->ticketDueAt = null;
        $this->ticketInternalNotes = '';
        $this->resetErrorBag(['ticketSubject', 'ticketPriority', 'ticketCategory', 'ticketAssignedTo']);
    }

    public function createTicket(): void
    {
        $this->validate([
            'ticketSubject'       => 'required|string|max:255',
            'ticketPriority'      => 'required|in:high,medium,low',
            'ticketCategory'      => 'nullable|string|max:100',
            'ticketAssignedTo'    => 'nullable|exists:users,id',
            'ticketDueAt'         => 'nullable|date',
            'ticketInternalNotes' => 'nullable|string',
        ]);

        $message = Message::with(['conversation'])->find($this->ticketMessageId);
        if (!$message) {
            $this->dispatch('toast', type: 'error', message: 'Message could not be found.');
            return;
        }

        $authUser = auth()->user();
        $isSuperAdmin = $authUser && ($authUser->hasRole('Super Admin') || $authUser->hasRole('Admin'));

        // Strict authorization: Team members cannot assign tickets to anyone else
        $assignedToId = $this->ticketAssignedTo;
        if (!$isSuperAdmin) {
            $assignedToId = $authUser->id;
        }

        $ticketNumber = Ticket::generateTicketNumber();

        $ticket = Ticket::create([
            'ticket_number'    => $ticketNumber,
            'subject'          => $this->ticketSubject,
            'description'      => $this->ticketDescription ?: $message->body,
            'conversation_id'  => $message->conversation_id,
            'message_id'       => $message->id,
            'contact_id'       => $message->conversation?->contact_id,
            'created_by'       => auth()->id(),
            'assigned_to'      => $assignedToId,
            'priority'         => $this->ticketPriority,
            'status'           => 'open',
            'category'         => $this->ticketCategory ?: 'Support',
            'internal_notes'   => $this->ticketInternalNotes ?: null,
            'due_at'           => $this->ticketDueAt ? \Carbon\Carbon::parse($this->ticketDueAt) : null,
        ]);

        $assignedUser = null;
        if ($assignedToId) {
            $assignedUser = User::find($assignedToId);
            $conv = $message->conversation ?: Conversation::find($message->conversation_id);
            if ($conv) {
                // Attach assigned user exclusively to conversation
                $conv->assignedUsers()->sync([$assignedToId]);

                $convUpdates = [
                    'visibility_mode' => Conversation::VISIBILITY_PRIVATE,
                    'claimed_by'      => $assignedToId,
                ];
                $conv->update($convUpdates);

                // Approve any unapproved messages so assigned agent can read them
                $conv->messages()->where('is_approved_for_team', false)->update(['is_approved_for_team' => true]);
                if (!$message->is_approved_for_team) {
                    $message->update(['is_approved_for_team' => true]);
                }

                // Invalidate caches across users so other members cannot see this chat
                foreach (User::all() as $u) {
                    \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $u->id);
                    \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $u->id);
                }
                \Illuminate\Support\Facades\Cache::forget('active_conv_' . $conv->id . '_' . $assignedToId);
            }
        }

        // Bust messages cache so ticket badge appears instantly on the message
        $this->bustAllInboxCachesForCurrentUser();
        \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $message->conversation_id);
        \Illuminate\Support\Facades\Cache::forget('open_tickets_count');
        $this->_refreshTick++;

        // Notify assigned agent if assigned to another user
        if ($this->ticketAssignedTo && $this->ticketAssignedTo !== auth()->id()) {
            try {
                if ($assignedUser) {
                    \App\Models\Notification::create([
                        'user_id'         => $assignedUser->id,
                        'conversation_id' => $message->conversation_id,
                        'type'            => 'ticket_assigned',
                        'title'           => "New Ticket Assigned: #{$ticketNumber}",
                        'body'            => "You have been assigned to Ticket #{$ticketNumber} ({$this->ticketPriority} priority).",
                        'data'            => ['ticket_id' => $ticket->id, 'ticket_number' => $ticketNumber],
                        'is_read'         => false,
                    ]);
                }
            } catch (\Throwable $e) {
                // Non-fatal if notification table format differs
            }
        }

        $showNewToTeam = \App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false';
        $assigneeName = $assignedUser ? ($assignedUser->id === auth()->id() ? 'You' : $assignedUser->name) : 'Unassigned';

        if (!$showNewToTeam && $assignedUser && $assignedUser->id !== auth()->id()) {
            $successMsg = "Ticket #{$ticketNumber} generated! Chat & message routed exclusively to {$assignedUser->name}.";
        } else {
            $successMsg = "Ticket #{$ticketNumber} generated successfully!";
        }

        $this->dispatch('toast', type: 'success', message: $successMsg);
        $this->dispatch('ticket-created-confirmation', [
            'ticket_id'       => $ticket->id,
            'ticket_number'   => $ticketNumber,
            'subject'         => $ticket->subject,
            'assignee_id'     => $assignedToId,
            'assignee_name'   => $assigneeName,
            'is_private_team' => !$showNewToTeam && (bool)$assignedToId,
        ]);
        $this->closeCreateTicketModal();
    }

    public function saveTicketFromModal(array $data): void
    {
        $messageId = !empty($data['message_id']) ? (int)$data['message_id'] : null;
        $message = $messageId ? Message::with(['conversation'])->find($messageId) : null;
        
        $convId = $message?->conversation_id ?: $this->activeConversationId;
        $conv = $convId ? Conversation::with('contact')->find($convId) : null;
        if (!$conv && !$message) {
            $this->dispatch('toast', type: 'error', message: 'Conversation could not be found.');
            return;
        }

        // Check if ticket already exists for this specific message
        if ($messageId) {
            $existing = Ticket::where('message_id', $messageId)->first();
            if ($existing) {
                $this->dispatch('toast', type: 'info', message: "Ticket #{$existing->ticket_number} already exists for this message.");
                return;
            }
        }

        $authUser = auth()->user();
        $isSuperAdmin = $authUser && ($authUser->hasRole('Super Admin') || $authUser->hasRole('Admin'));

        $assignedToId = !empty($data['assigned_to']) ? (int)$data['assigned_to'] : null;
        if (!$isSuperAdmin) {
            // Strict authorization: Team members cannot assign to anyone else
            $assignedToId = $authUser->id;
        }

        $ticketNumber = Ticket::generateTicketNumber();

        $ticket = Ticket::create([
            'ticket_number'    => $ticketNumber,
            'subject'          => trim((string)($data['subject'] ?? 'Support Ticket')),
            'description'      => (string)($data['description'] ?? ($message?->body ?? 'Ticket generated for conversation')),
            'conversation_id'  => $convId,
            'message_id'       => $messageId,
            'contact_id'       => $conv?->contact_id,
            'created_by'       => auth()->id(),
            'assigned_to'      => $assignedToId,
            'priority'         => in_array($data['priority'] ?? '', ['high', 'medium', 'low'], true) ? $data['priority'] : 'medium',
            'status'           => 'open',
            'category'         => (string)($data['category'] ?? 'Support'),
            'internal_notes'   => !empty($data['internal_notes']) ? (string)$data['internal_notes'] : null,
            'due_at'           => !empty($data['due_at']) ? \Carbon\Carbon::parse($data['due_at']) : null,
        ]);

        $assignedUser = null;
        if ($assignedToId) {
            $assignedUser = User::find($assignedToId);
            $targetConv = $conv ?: ($message?->conversation ?: Conversation::find($convId));
            if ($targetConv) {
                // Attach assigned user exclusively to conversation
                $targetConv->assignedUsers()->sync([$assignedToId]);

                $convUpdates = [
                    'visibility_mode' => Conversation::VISIBILITY_PRIVATE,
                    'claimed_by'      => $assignedToId,
                ];
                $targetConv->update($convUpdates);

                // Approve any unapproved messages so assigned agent can read them
                $targetConv->messages()->where('is_approved_for_team', false)->update(['is_approved_for_team' => true]);
                if ($message && !$message->is_approved_for_team) {
                    $message->update(['is_approved_for_team' => true]);
                }

                // Invalidate caches across users so other members cannot see this chat
                foreach (User::all() as $u) {
                    \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $u->id);
                    \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $u->id);
                }
                \Illuminate\Support\Facades\Cache::forget('active_conv_' . $convId . '_' . $assignedToId);
            }
        }

        // Bust messages cache and active conversation cache so ticket badge & sidebar appear instantly
        $this->bustAllInboxCachesForCurrentUser();
        \Illuminate\Support\Facades\Cache::forget('active_conv_' . $convId . '_' . auth()->id());
        \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $convId);
        \Illuminate\Support\Facades\Cache::forget('open_tickets_count');
        $this->_refreshTick++;

        if ($ticket->assigned_to && $ticket->assigned_to !== auth()->id()) {
            try {
                if ($assignedUser) {
                    \App\Models\Notification::create([
                        'user_id'         => $assignedUser->id,
                        'conversation_id' => $convId,
                        'type'            => 'ticket_assigned',
                        'title'           => "New Ticket Assigned: #{$ticketNumber}",
                        'body'            => "You have been assigned to Ticket #{$ticketNumber} ({$ticket->priority} priority).",
                        'data'            => ['ticket_id' => $ticket->id, 'ticket_number' => $ticketNumber],
                        'is_read'         => false,
                    ]);
                }
            } catch (\Throwable $e) {}
        }

        $showNewToTeam = \App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false';
        $assigneeName = $assignedUser ? ($assignedUser->id === auth()->id() ? 'You' : $assignedUser->name) : 'Unassigned';

        if (!$showNewToTeam && $assignedUser && $assignedUser->id !== auth()->id()) {
            $successMsg = "Ticket #{$ticketNumber} generated! Chat & message routed exclusively to {$assignedUser->name}.";
        } else {
            $successMsg = "Ticket #{$ticketNumber} generated successfully!";
        }

        $this->dispatch('toast', type: 'success', message: $successMsg);
        $this->dispatch('ticket-created-confirmation', [
            'ticket_id'       => $ticket->id,
            'ticket_number'   => $ticketNumber,
            'subject'         => $ticket->subject,
            'assignee_id'     => $assignedToId,
            'assignee_name'   => $assigneeName,
            'is_private_team' => !$showNewToTeam && (bool)$assignedToId,
        ]);
    }

    /**
     * Quick 1-click toggle task completion directly from chat.
     */
    public function toggleTaskComplete(int $taskId): void
    {
        $task = Task::find($taskId);
        if (!$task) return;

        if ($task->status === 'completed') {
            $task->update([
                'status'       => 'pending',
                'completed_at' => null,
                'completed_by' => null,
            ]);
            $this->dispatch('toast', type: 'info', message: "Task marked as to-do.");
        } else {
            $task->update([
                'status'       => 'completed',
                'completed_at' => now(),
                'completed_by' => auth()->id(),
            ]);
            $this->dispatch('toast', type: 'success', message: "✓ Task '{$task->title}' marked as completed!");
        }

        if ($this->activeConversationId) {
            \Illuminate\Support\Facades\Cache::forget('active_conv_' . $this->activeConversationId . '_' . auth()->id());
        }
        \Illuminate\Support\Facades\Cache::forget('my_tasks_count_' . auth()->id());
        if ($task->assigned_to && $task->assigned_to !== auth()->id()) {
            \Illuminate\Support\Facades\Cache::forget('my_tasks_count_' . $task->assigned_to);
        }
        \Illuminate\Support\Facades\Cache::forget('overdue_tasks_count');
        $this->_refreshTick++;
    }

    /**
     * Save a new task/follow-up from the chat modal.
     */
    public function saveTaskFromModal(array $data): void
    {
        $convId = !empty($data['conversation_id']) ? (int)$data['conversation_id'] : $this->activeConversationId;
        $conv = $convId ? Conversation::with('contact')->find($convId) : null;

        $task = Task::create([
            'title'           => trim((string)($data['title'] ?? 'Follow-up Task')),
            'description'     => !empty($data['description']) ? (string)$data['description'] : null,
            'conversation_id' => $convId,
            'contact_id'      => $conv?->contact_id,
            'created_by'      => auth()->id(),
            'assigned_to'     => !empty($data['assigned_to']) ? (int)$data['assigned_to'] : auth()->id(),
            'priority'        => in_array($data['priority'] ?? '', ['urgent', 'high', 'medium', 'low'], true) ? $data['priority'] : 'medium',
            'status'          => 'pending',
            'type'            => in_array($data['type'] ?? '', ['follow_up', 'call', 'reminder', 'to_do', 'payment'], true) ? $data['type'] : 'follow_up',
            'due_at'          => !empty($data['due_at']) ? \Carbon\Carbon::parse($data['due_at']) : null,
        ]);

        if ($convId) {
            \Illuminate\Support\Facades\Cache::forget('active_conv_' . $convId . '_' . auth()->id());
        }
        \Illuminate\Support\Facades\Cache::forget('my_tasks_count_' . auth()->id());
        if ($task->assigned_to && $task->assigned_to !== auth()->id()) {
            \Illuminate\Support\Facades\Cache::forget('my_tasks_count_' . $task->assigned_to);
        }
        \Illuminate\Support\Facades\Cache::forget('overdue_tasks_count');
        $this->_refreshTick++;

        // Notify assigned agent if assigned to another user
        if ($task->assigned_to && $task->assigned_to !== auth()->id()) {
            try {
                $assignedUser = User::find($task->assigned_to);
                if ($assignedUser) {
                    \App\Models\Notification::create([
                        'user_id'         => $assignedUser->id,
                        'conversation_id' => $convId,
                        'type'            => 'task_assigned',
                        'title'           => "New Task Assigned: {$task->title}",
                        'body'            => "You have been assigned a {$task->type_label} task: \"{$task->title}\".",
                        'data'            => ['task_id' => $task->id],
                        'is_read'         => false,
                    ]);
                }
            } catch (\Throwable $e) {}
        }

        $this->dispatch('toast', type: 'success', message: "Task '{$task->title}' scheduled successfully!");
    }

    public function setForwardTab(string $tab): void
    {
        $this->forwardTab = in_array($tab, ['chats', 'contacts', 'new_number'], true) ? $tab : 'chats';
    }

    /**
     * Toggle a conversation in/out of the bulk-share target list.
     */
    public function toggleBulkShareTarget(int $convId): void
    {
        if (in_array($convId, $this->bulkShareTargetIds, true)) {
            $this->bulkShareTargetIds = array_values(
                array_filter($this->bulkShareTargetIds, fn($id) => $id !== $convId)
            );
        } else {
            $this->bulkShareTargetIds[] = $convId;
        }
    }

    /**
     * Toggle a contact in/out of forward targets.
     * Does NOT create empty Conversation in DB before sending!
     */
    public function toggleForwardContact(int $contactId): void
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        $activePhone = $this->getActivePhone();
        $existingConv = \App\Models\Conversation::where('contact_id', $contactId)
            ->where('is_group', false)
            ->when($activePhone, fn($q) => $q->where('connected_phone', $activePhone))
            ->whereHas('messages')
            ->visibleTo($user)
            ->first();

        if ($existingConv) {
            $this->toggleBulkShareTarget($existingConv->id);
            return;
        }

        if (in_array($contactId, $this->bulkShareTargetContactIds, true)) {
            $this->bulkShareTargetContactIds = array_values(
                array_filter($this->bulkShareTargetContactIds, fn($id) => $id !== $contactId)
            );
        } else {
            $this->bulkShareTargetContactIds[] = $contactId;
        }
    }

    /**
     * Add a direct phone number to forward targets.
     * Does NOT create empty Conversation in DB before sending!
     */
    public function addForwardNewNumber(): void
    {
        $rawPhone = trim($this->forwardNewPhone);
        $cleanPhone = preg_replace('/[^0-9]/', '', $rawPhone);

        if (strlen($cleanPhone) < 10 || strlen($cleanPhone) > 15) {
            $this->dispatch('toast', type: 'error', message: 'Please enter a valid phone number (10 to 15 digits).');
            return;
        }

        $user = \Illuminate\Support\Facades\Auth::user();
        $contact = \App\Models\Contact::where('phone', $cleanPhone)
            ->orWhere('phone', '+' . $cleanPhone)
            ->first();

        if ($contact) {
            $activePhone = $this->resolveForwardSendingPhone();
            $activeDigits = preg_replace('/\D/', '', (string) $activePhone);
            $existingConv = \App\Models\Conversation::where('contact_id', $contact->id)
                ->where('is_group', false)
                ->when($activeDigits, fn($q) => $q->whereRaw("REPLACE(REPLACE(connected_phone, '+', ''), ' ', '') = ?", [$activeDigits]))
                ->whereHas('messages')
                ->visibleTo($user)
                ->first();

            if ($existingConv) {
                if (!in_array($existingConv->id, $this->bulkShareTargetIds, true)) {
                    $this->bulkShareTargetIds[] = $existingConv->id;
                }
                $this->forwardNewPhone = '';
                $this->forwardNewName  = '';
                $this->forwardTab      = 'chats';
                $this->dispatch('toast', type: 'success', message: 'Chat added for ' . ($contact->name ?: $cleanPhone));
                return;
            }

            if (!in_array($contact->id, $this->bulkShareTargetContactIds, true)) {
                $this->bulkShareTargetContactIds[] = $contact->id;
            }
            $this->forwardNewPhone = '';
            $this->forwardNewName  = '';
            $this->dispatch('toast', type: 'success', message: 'Contact added: ' . ($contact->name ?: $cleanPhone));
            return;
        }

        $name = trim($this->forwardNewName);
        $this->bulkShareTargetPhones[$cleanPhone] = $name ?: ('+' . $cleanPhone);
        $this->forwardNewPhone = '';
        $this->forwardNewName  = '';
        $this->dispatch('toast', type: 'success', message: 'Recipient added: +' . $cleanPhone);
    }

    public function quickAddForwardNumber(string $phone): void
    {
        $this->forwardNewPhone = $phone;
        $this->addForwardNewNumber();
    }

    public function removeForwardPhone(string $phone): void
    {
        unset($this->bulkShareTargetPhones[$phone]);
    }
    public function updatedNewContactName($value): void
    {
        $value = trim($value);

        if ($value === '' || strlen($value) < 1) {
            $this->contactSuggestions = [];
            $this->showContactSuggestions = false;
            $this->newContactPhone = ''; // clear phone when name is cleared
            return;
        }

        $this->contactSuggestions = \App\Models\Contact::query()
            ->where('name', 'like', "%{$value}%")
            ->whereNotNull('phone')
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->orderBy('name')
            ->limit(8)
            ->get(['name', 'phone'])
            ->map(fn($c) => ['name' => $c->name, 'phone' => $c->phone])
            ->toArray();

        $this->showContactSuggestions = count($this->contactSuggestions) > 0;
    }
    public function selectContactSuggestion(string $phone, string $name): void
    {
        $this->newContactName        = $name;
        $this->newContactPhone       = preg_replace('/[^0-9]/', '', $phone);
        $this->showContactSuggestions = false;
        $this->contactSuggestions    = [];
    }

    /**
     * Send each selected media file to each selected conversation.
     *
     * Runs synchronously (small CRM payloads). For large batches a queued
     * job would be preferable, but this keeps the stack simple.
     */
    public function sendBulkShare(
        MediaShareService             $mediaShareService,
        \App\Services\WhatsAppService $waService
    ): void {
        if (empty($this->bulkShareMessageIds)) {
            $this->dispatch('toast', type: 'error', message: 'No messages selected.');
            return;
        }

        $totalTargets = count($this->bulkShareTargetIds) + count($this->bulkShareTargetContactIds) + count($this->bulkShareTargetPhones);
        if ($totalTargets === 0) {
            $this->dispatch('toast', type: 'error', message: 'Please select at least one recipient.');
            return;
        }

        if (!$this->isWhatsAppConnected()) {
            $this->isDeviceConnected = false;
            $this->dispatch('toast', type: 'error', message: 'WhatsApp device is disconnected. Please connect your device in Settings to send.');
            return;
        }

        $user         = \Illuminate\Support\Facades\Auth::user();
        $sourceConvId = $this->activeConversationId;
        $sourceConv   = null;

        // Validate access to source conversation if set
        if ($sourceConvId) {
            $sourceConv = \App\Models\Conversation::find($sourceConvId);
            if ($sourceConv && ! $sourceConv->isAccessibleBy($user)) {
                $this->dispatch('toast', type: 'error', message: 'Access denied to source conversation.');
                return;
            }
        }

        $sourceMessages = \App\Models\Message::with('conversation:id,connected_phone')
            ->whereIn('id', $this->bulkShareMessageIds)
            ->get();
        if ($sourceMessages->isEmpty()) {
            $this->dispatch('toast', type: 'error', message: 'Source messages not found.');
            return;
        }

        $activePhone = $this->resolveForwardSendingPhone($sourceConv, $sourceMessages, $this->bulkShareMessageIds);
        $activeDigits = preg_replace('/\D/', '', (string) $activePhone);

        // 1. Resolve Target Conversations
        $targetConversations = [];

        // 1a. From existing conversation IDs (if a DM was clicked while sending via a specific device, route DM to that device)
        foreach ($this->bulkShareTargetIds as $targetConvId) {
            $targetConv = \App\Models\Conversation::with('contact')->find($targetConvId);
            if ($targetConv && $targetConv->isAccessibleBy($user)) {
                if (!$targetConv->is_group && $activeDigits !== '' && $targetConv->contact_id) {
                    $targetDigits = preg_replace('/\D/', '', (string) ($targetConv->connected_phone ?? ''));
                    if ($targetDigits !== $activeDigits) {
                        $targetConv = \App\Models\Conversation::findOrCreateIndividual(
                            contactId: $targetConv->contact_id,
                            connectedPhone: $activePhone,
                            reopenIfClosed: true
                        );
                        $targetConv->load('contact');
                    }
                }
                $targetConversations[$targetConv->id] = $targetConv;
            }
        }

        // 1b. From selected contact IDs (created ONLY now)
        foreach ($this->bulkShareTargetContactIds as $contactId) {
            $contact = \App\Models\Contact::find($contactId);
            if ($contact) {
                $conv = \App\Models\Conversation::findOrCreateIndividual(
                    contactId: $contact->id,
                    connectedPhone: $activePhone,
                    reopenIfClosed: true
                );
                $conv->load('contact');
                $targetConversations[$conv->id] = $conv;
            }
        }

        // 1c. From direct phone numbers (created ONLY now)
        foreach ($this->bulkShareTargetPhones as $phone => $name) {
            $cleanPhone = preg_replace('/[^0-9]/', '', (string)$phone);
            if (strlen($cleanPhone) < 10) continue;

            $contact = \App\Models\Contact::where('phone', $cleanPhone)
                ->orWhere('phone', '+' . $cleanPhone)
                ->first();
            if (!$contact) {
                $contact = \App\Models\Contact::create([
                    'phone' => $cleanPhone,
                    'name'  => ($name && $name !== '+' . $cleanPhone) ? $name : null,
                ]);
            }
            $conv = \App\Models\Conversation::findOrCreateIndividual(
                contactId: $contact->id,
                connectedPhone: $activePhone,
                reopenIfClosed: true
            );
            $conv->load('contact');
            $targetConversations[$conv->id] = $conv;
        }

        if (empty($targetConversations)) {
            $this->dispatch('toast', type: 'error', message: 'No valid recipients could be resolved.');
            return;
        }

        $results      = [];
        $successCount = 0;
        $failCount    = 0;

        foreach ($targetConversations as $targetConvId => $targetConv) {
            $convSuccess = true;

            foreach ($sourceMessages as $sourceMessage) {
                try {
                    $recipient = $this->resolveRecipient($targetConv);

                    // Check if source message has media or is pure text
                    if (!empty($sourceMessage->media_url)) {
                        $share = $mediaShareService->forwardMedia($sourceMessage, $targetConv, $user);

                        $meta      = $sourceMessage->meta_json ?? [];
                        $origName  = $meta['filename'] ?? basename($sourceMessage->media_url);
                        $mime      = $meta['mime_type'] ?? 'application/octet-stream';
                        $type      = \App\Models\MediaShare::mediaTypeFromMime($mime);
                        $publicUrl = $share->getPublicUrl();

                        $mediaCaption = (!empty($sourceMessage->body) && !in_array($sourceMessage->body, ['↩ Shared', '↩ Forwarded', '📎 Shared media']))
                            ? (string)$sourceMessage->body
                            : null;

                        $message = \App\Models\Message::create([
                            'conversation_id' => $targetConv->id,
                            'sender_id'       => $user->id,
                            'body'            => $mediaCaption,
                            'type'            => $type,
                            'media_url'       => $share->storage_path ?? $sourceMessage->media_url,
                            'is_internal'     => false,
                            'meta_json'       => array_merge($meta, [
                                'is_forward'            => true,
                                'is_forwarded'          => true,
                                'forwarded_from_msg_id' => $sourceMessage->id,
                                'share_id'              => $share->id,
                                'bulk_shared'           => count($this->bulkShareMessageIds) > 1,
                            ]),
                        ]);

                        $targetConv->touch();
                        $mediaShareService->linkMessage($share, $message);

                        // WhatsApp delivery (native /message/{id}/forward when available, else is_forwarded fallback)
                        try {
                            $response = $this->deliverForwardedToWhatsApp(
                                waService: $waService,
                                targetConv: $targetConv,
                                sourceMessage: $sourceMessage,
                                recipient: $recipient,
                                share: $share,
                                type: $type,
                                mediaCaption: $mediaCaption,
                                publicUrl: $publicUrl
                            );

                            $waId = $response['messages'][0]['id'] ?? null;
                            if ($waId) {
                                $message->update(['whatsapp_id' => $waId, 'status' => 'sent']);
                                $share->markSent();
                            } else {
                                $convSuccess = false;
                                $share->markFailed($response['_gowa']['message'] ?? $response['_gowa']['error'] ?? 'Failed to forward media');
                            }
                        } catch (\Exception $e) {
                            \Illuminate\Support\Facades\Log::error('WA media bulk-share delivery failed', [
                                'error'       => $e->getMessage(),
                                'target_conv' => $targetConvId,
                                'message_id'  => $sourceMessage->id,
                            ]);
                            $share->markFailed($e->getMessage());
                            $convSuccess = false;
                        }

                        try {
                            event(new MediaShared($share->refresh()));
                            event(new \App\Events\MessageSent($message->load('sender')));
                        } catch (\Exception $e) {}

                    } else {
                        // Forward pure text message
                        $textBody = (string)$sourceMessage->body;
                        $message = \App\Models\Message::create([
                            'conversation_id' => $targetConv->id,
                            'sender_id'       => $user->id,
                            'body'            => $textBody,
                            'type'            => 'text',
                            'media_url'       => null,
                            'is_internal'     => false,
                            'status'          => 'sending',
                            'meta_json'       => [
                                'is_forward'            => true,
                                'is_forwarded'          => true,
                                'forwarded_from_msg_id' => $sourceMessage->id,
                            ],
                        ]);

                        $targetConv->touch();

                        try {
                            $response = $this->deliverForwardedToWhatsApp(
                                waService: $waService,
                                targetConv: $targetConv,
                                sourceMessage: $sourceMessage,
                                recipient: $recipient,
                                type: 'text',
                                textBody: $textBody
                            );
                            $waId = $response['messages'][0]['id'] ?? null;
                            if ($waId) {
                                $message->update(['whatsapp_id' => $waId, 'status' => 'sent']);
                            }
                            try {
                                event(new \App\Events\MessageSent($message->load('sender')));
                            } catch (\Exception $e) {}
                        } catch (\Exception $e) {
                            \Illuminate\Support\Facades\Log::error('WA text bulk-share delivery failed', [
                                'error'       => $e->getMessage(),
                                'target_conv' => $targetConvId,
                                'message_id'  => $sourceMessage->id,
                            ]);
                            $convSuccess = false;
                        }
                    }
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error('Bulk share failed', [
                        'error'       => $e->getMessage(),
                        'target_conv' => $targetConvId,
                    ]);
                    $convSuccess = false;
                }

                // WhatsApp Anti-Ban Protection: Stagger bulk sharing with natural human pacing
                if (count($targetConversations) > 1 || count($sourceMessages) > 1) {
                    usleep(rand(1200000, 2000000));
                }
            }

            $results[$targetConvId] = $convSuccess ? 'sent' : 'failed';
            if ($convSuccess) {
                $successCount++;
            } else {
                $failCount++;
            }
        }

        // Determine primary target conversation to redirect to (WhatsApp-style)
        $primaryTargetConvId = null;
        if ($successCount > 0) {
            foreach ($targetConversations as $tId => $tConv) {
                if (($results[$tId] ?? '') === 'sent') {
                    $primaryTargetConvId = $tId;
                    break;
                }
            }
            if (!$primaryTargetConvId && !empty($targetConversations)) {
                $primaryTargetConvId = array_key_first($targetConversations);
            }
        }

        $this->bulkShareResults = $results;

        // Clear target selections and close forward modal immediately
        $this->closeBulkShareModal();

        // Clear message caches for all affected conversations so forwarded messages render immediately
        foreach ($targetConversations as $tId => $tConv) {
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $tId);
            foreach ([30, 60, 90, 120] as $cnt) {
                \Illuminate\Support\Facades\Cache::forget('msgs_' . $user->id . '_conv_' . $tId . '_count_' . $cnt);
            }
        }

        // Clear sidebar & stats caches so newly forwarded conversation shows up immediately at the top
        $this->bustAllInboxCachesForCurrentUser();
        $this->_refreshTick++;

        $msg = $successCount > 0
            ? "Forwarded to {$successCount} recipient(s) successfully."
            : 'Forwarding failed. Please check WhatsApp connection and try again.';
        $type = $failCount === 0 ? 'success' : ($successCount > 0 ? 'warning' : 'error');

        $this->dispatch('toast', type: $type, message: $msg);
        $this->dispatch('inbox-refresh');
        $this->dispatch('bulk-share-done');

        // Immediately redirect into the conversation where the message was forwarded (WhatsApp-style)
        if ($primaryTargetConvId) {
            $this->selectConversation($primaryTargetConvId);
            $this->dispatch('chat-switched', id: $primaryTargetConvId);
            $this->dispatch('scroll-to-bottom');
        }
    }

    /**
     * Forward a media message to the selected conversation.
     */
    public function forwardMedia(
        MediaShareService             $mediaShareService,
        \App\Services\WhatsAppService $waService
    ): void {
        $this->validate([
            'forwardMessageId' => 'required|integer|exists:messages,id',
            'forwardToConvId'  => 'required|integer|exists:conversations,id',
        ]);

        $sourceMessage = \App\Models\Message::findOrFail($this->forwardMessageId);
        $targetConv    = \App\Models\Conversation::with('contact')->findOrFail($this->forwardToConvId);
        $user          = \Illuminate\Support\Facades\Auth::user();

        // Access checks
        $sourceConv = \App\Models\Conversation::findOrFail($sourceMessage->conversation_id);
        if (! $sourceConv->isAccessibleBy($user)) {
            $this->dispatch('toast', type: 'error', message: 'You do not have access to the source media.');
            return;
        }
        if (! $targetConv->isAccessibleBy($user)) {
            $this->dispatch('toast', type: 'error', message: 'You do not have access to the target conversation.');
            return;
        }

        try {
            $share = $mediaShareService->forwardMedia($sourceMessage, $targetConv, $user);
        } catch (\InvalidArgumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            return;
        }

        $meta     = $sourceMessage->meta_json ?? [];
        $origName = $meta['filename'] ?? basename($sourceMessage->media_url);
        $mime     = $meta['mime_type'] ?? 'application/octet-stream';
        $type     = \App\Models\MediaShare::mediaTypeFromMime($mime);
        $publicUrl = $share->getPublicUrl();

        $mediaCaption = (!empty($sourceMessage->body) && !in_array($sourceMessage->body, ['↩ Shared', '↩ Forwarded', '📎 Shared media']))
            ? (string)$sourceMessage->body
            : null;

        // Create the forwarded message
        $message = \App\Models\Message::create([
            'conversation_id' => $targetConv->id,
            'sender_id'       => $user->id,
            'body'            => $mediaCaption,
            'type'            => $type,
            'media_url'       => $share->storage_path ?? $sourceMessage->media_url,
            'is_internal'     => false,
            'meta_json'       => array_merge($meta, [
                'is_forward'            => true,
                'is_forwarded'          => true,
                'forwarded_from_msg_id' => $sourceMessage->id,
                'share_id'              => $share->id,
            ]),
        ]);

        $targetConv->touch();
        $mediaShareService->linkMessage($share, $message);

        // WhatsApp delivery to the forwarded conversation's contact
        try {
            $response = $this->deliverForwardedToWhatsApp(
                waService: $waService,
                targetConv: $targetConv,
                sourceMessage: $sourceMessage,
                recipient: $this->resolveRecipient($targetConv),
                share: $share,
                type: $type,
                mediaCaption: $mediaCaption,
                publicUrl: $publicUrl
            );
            $waId = $response['messages'][0]['id'] ?? null;
            if ($waId) {
                $message->update(['whatsapp_id' => $waId, 'status' => 'sent']);
                $share->markSent();
            } else {
                $share->markFailed($response['_gowa']['message'] ?? $response['_gowa']['error'] ?? 'Failed to forward media');
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('WA forward failed', ['error' => $e->getMessage()]);
            $share->markFailed($e->getMessage());
        }

        try {
            event(new MediaShared($share->refresh()));
            event(new \App\Events\MessageSent($message->load('sender')));
        } catch (\Exception $e) {
        }

        $this->closeForwardModal();
        \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $targetConv->id);
        foreach ([30, 60, 90, 120] as $cnt) {
            \Illuminate\Support\Facades\Cache::forget('msgs_' . $user->id . '_conv_' . $targetConv->id . '_count_' . $cnt);
        }
        $this->bustAllInboxCachesForCurrentUser();
        $this->_refreshTick++;

        $this->selectConversation($targetConv->id);
        $this->dispatch('chat-switched', id: $targetConv->id);
        $this->dispatch('toast', type: 'success', message: 'Media forwarded successfully.');
        $this->dispatch('scroll-to-bottom');
    }

    /**
     * Shared forward delivery helper: uses GoWA's native `/message/{id}/forward`
     * endpoint on the same WhatsApp device so WhatsApp marks the message with a
     * native Forwarded label, and falls back to `/send/*` with `is_forwarded=true`
     * when cross-device or when source has no whatsapp_id.
     */
    private function deliverForwardedToWhatsApp(
        \App\Services\WhatsAppService $waService,
        \App\Models\Conversation $targetConv,
        \App\Models\Message $sourceMessage,
        string $recipient,
        ?\App\Models\MediaShare $share = null,
        string $type = 'text',
        ?string $mediaCaption = null,
        ?string $publicUrl = null,
        string $textBody = ''
    ): array {
        $preferredPhone = $targetConv->is_group
            ? ($targetConv->connected_phone ?: $this->resolveForwardSendingPhone(null, null, [$sourceMessage->id]))
            : ($targetConv->connected_phone ?: $this->forwardFromPhone ?: $this->resolveForwardSendingPhone(null, null, [$sourceMessage->id]));

        $scopedWa = $this->getScopedWaService($targetConv, $waService, $preferredPhone);
        $sourceConvPhone = preg_replace('/\D/', '', (string) ($sourceMessage->conversation?->connected_phone ?? ''));
        $sendingPhone    = preg_replace('/\D/', '', (string) ($preferredPhone ?: $targetConv->connected_phone ?? ''));
        $sameDevice = ($sourceConvPhone !== '' && $sendingPhone !== '' && $sourceConvPhone === $sendingPhone)
            || ($sourceConvPhone === '' && $sendingPhone === '');

        if ($sameDevice && !empty($sourceMessage->whatsapp_id)) {
            try {
                $nativeResp = $scopedWa->forwardMessage($recipient, $sourceMessage->whatsapp_id);
                $httpStatus = (int) ($nativeResp['_gowa']['http_status'] ?? 200);
                if ($httpStatus >= 200 && $httpStatus < 300 && !empty($nativeResp['messages'][0]['id'])) {
                    return $nativeResp;
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Native GoWA forward failed, falling back to send with is_forwarded=true', [
                    'source_msg' => $sourceMessage->id,
                    'wa_id'      => $sourceMessage->whatsapp_id,
                    'error'      => $e->getMessage(),
                ]);
            }
        }

        if ($type === 'text') {
            return $scopedWa->sendMessage($recipient, $textBody, null, [], true);
        }

        $absPath = $share?->getAbsolutePath();
        if ($absPath && file_exists($absPath)) {
            return match ($type) {
                'image' => $scopedWa->sendImageFile($recipient, $absPath, $mediaCaption ?? '', true),
                'video' => $scopedWa->sendVideoFile($recipient, $absPath, $mediaCaption ?? '', true),
                'audio' => $scopedWa->sendAudioFile($recipient, $absPath, true),
                default => $scopedWa->sendDocumentFile($recipient, $absPath, $share?->original_filename ?? '', $mediaCaption ?? '', true),
            };
        }

        return match ($type) {
            'image' => $scopedWa->sendImage($recipient, (string) $publicUrl, $mediaCaption ?? '', true),
            'video' => $scopedWa->sendVideo($recipient, (string) $publicUrl, $mediaCaption ?? '', true),
            'audio' => $scopedWa->sendAudio($recipient, (string) $publicUrl),
            default => $scopedWa->sendDocument($recipient, (string) $publicUrl, $share?->original_filename ?? '', $mediaCaption ?? ''),
        };
    }

    /* ── Delete a share ─────────────────────────────────────────── */

    public function deleteShare(int $shareId): void
    {
        $share = \App\Models\MediaShare::findOrFail($shareId);
        $user  = \Illuminate\Support\Facades\Auth::user();

        $isOwner = $share->sender_id === $user->id;
        $isAdmin = $user->hasRole('Super Admin') || $user->hasRole('Admin');

        if (! $isOwner && ! $isAdmin) {
            $this->dispatch('toast', type: 'error', message: 'You cannot delete this media.');
            return;
        }

        $share->softDelete();
        $this->dispatch('toast', type: 'success', message: 'Media removed.');
    }

    /* ─────────────────────────────────────────────────────────────
     |  Send Location
     |──────────────────────────────────────────────────────────── */
    public function sendLocation(WhatsAppService $waService, float $lat, float $lng, string $name = '', string $address = ''): void
    {
        $this->validate(['activeConversationId' => 'required|integer|exists:conversations,id']);
        $conversation = Conversation::with('contact')->findOrFail($this->activeConversationId);
        $this->authorizeConversationAccess($conversation);

        if (!$this->isWhatsAppConnected()) {
            $this->isDeviceConnected = false;
            $this->dispatch('toast', [
                'message' => 'WhatsApp device is disconnected. Please connect your device in Settings to send location.',
                'type'    => 'error',
            ]);
            return;
        }

        $groupPerm = $this->getGroupSendPermission($conversation);
        if (!($groupPerm['can_send'] ?? true)) {
            $this->addError('messageBody', $groupPerm['reason'] ?? 'Only admins can send messages in this group.');
            return;
        }

        $body = $name ?: "📍 Location: {$lat}, {$lng}";
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id'       => Auth::id(),
            'body'            => $body,
            'type'            => 'location',
            'is_internal'     => false,
            'meta_json'       => ['latitude' => $lat, 'longitude' => $lng, 'name' => $name ?: null, 'address' => $address ?: null],
        ]);
        $conversation->touch();

        // Broadcast and flush UI immediately; defer slow WA API call.
        try {
            event(new \App\Events\MessageSent($message->load('sender')));
        } catch (\Exception $e) {
        }
        $this->dispatch('scroll-to-bottom');

        $messageId = $message->id;
        $recipient = $this->resolveRecipient($conversation);
        $waService = $this->getScopedWaService($conversation, $waService);
        app()->terminating(function () use ($waService, $recipient, $lat, $lng, $name, $address, $messageId) {
            try {
                $response = $waService->sendLocation($recipient, $lat, $lng, $name, $address);
                $waId = $response['messages'][0]['id'] ?? null;
                if ($waId) {
                    $msg = Message::find($messageId);
                    if ($msg) {
                        $msg->update(['whatsapp_id' => $waId, 'status' => 'sent']);
                        try {
                            event(new \App\Events\MessageStatusUpdated($msg->fresh()));
                        } catch (\Exception $e) {
                        }
                    }
                }
            } catch (\Exception $e) {
                Log::error('WA sendLocation failed', ['error' => $e->getMessage()]);
            }
        });
    }
    public function resetAndResyncHistory(): void
    {
        $deleted = Message::whereJsonContains('meta_json->history_sync', true)->delete();

        $this->bustAllInboxCachesForCurrentUser();
        $this->_refreshTick++;

        $this->dispatch('toast', type: 'success', message: "Cleared {$deleted} historical message(s). Now click Sync again.");
    }
    //     // Add this to your Inbox class
    public function getWhatsAppContacts(WhatsAppService $waService): void
    {
        try {
            $raw = $waService->getMyContacts();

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
                Log::warning('getWhatsAppContacts: list empty after unwrap', ['raw' => $raw]);
                $this->dispatch('toast', type: 'error', message: 'GoWA returned no contact list — check logs.');
                return;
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
                ->filter(fn($c) => $c && strlen($c['phone']) >= 10)
                ->unique('phone')
                ->values()
                ->toArray();

            if (empty($contacts)) {
                $this->dispatch('toast', type: 'error', message: 'No contacts had a valid phone number — check logs for raw shape.');
                return;
            }

            // ── Create missing contacts AND update existing ones ────────────
            // Previously this only ran applySyncedContactNames(), which UPDATES
            // rows that already exist in the contacts table but never CREATES
            // new ones. That's why only history-synced contacts (which DO use
            // firstOrCreate) ever showed up as New Chat suggestions — a WA
            // contact you'd never messaged through the CRM had no row to match
            // against and was silently dropped.
            $created = 0;
            $updated = 0;

            foreach ($contacts as $c) {
                if ($c['name'] === '') continue; // skip nameless entries — nothing useful to store

                $contact = \App\Models\Contact::firstOrNew(['phone' => $c['phone']]);
                $isNew = !$contact->exists;

                // Only overwrite name if it's missing/unnamed, so manual edits
                // inside the CRM are never clobbered by a phone-saved name.
                if ($isNew || empty($contact->name) || $contact->name === $c['phone']) {
                    $contact->name = $c['name'];
                }

                $contact->save();

                if ($isNew) $created++;
                else $updated++;
            }

            $this->bustAllInboxCachesForCurrentUser();
            \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . Auth::id());
            if ($this->activeConversationId) {
                \Illuminate\Support\Facades\Cache::forget('active_conv_' . $this->activeConversationId . '_' . Auth::id());
            }

            $this->dispatch(
                'toast',
                type: 'success',
                message: "Synced contacts: {$created} new, {$updated} updated."
            );
            $this->_refreshTick++;
        } catch (\Exception $e) {
            Log::error('WhatsApp contact sync error: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            $this->dispatch('toast', type: 'error', message: 'Sync failed: ' . $e->getMessage());
        }
    }
    private function syncContactsFromWhatsApp(WhatsAppService $waService): array
    {
        $raw = $waService->getMyContacts();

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
            Log::warning('syncContactsFromWhatsApp: list empty after unwrap', ['raw' => $raw]);
            return [0, 0];
        }

        $contacts = collect($list)
            ->map(function ($c) {
                if (!is_array($c)) return null;

                $jid = (string) ($c['jid'] ?? $c['JID'] ?? $c['Jid'] ?? $c['id'] ?? $c['ID']
                    ?? $c['phone'] ?? $c['Phone'] ?? '');

                // STRICT FILTER: Exclude @lid (WhatsApp internal device hash) and @g.us (groups)
                if (str_contains($jid, '@lid') || str_contains($jid, '@g.us')) {
                    return null;
                }
                if (!str_contains($jid, '@s.whatsapp.net') && !is_numeric($jid)) {
                    return null;
                }

                $name = $c['name'] ?? $c['Name'] ?? $c['fullName'] ?? $c['FullName']
                    ?? $c['pushname'] ?? $c['PushName'] ?? $c['Pushname']
                    ?? $c['notify'] ?? $c['Notify'] ?? $c['first_name'] ?? '';

                $phone = preg_replace('/[^0-9]/', '', preg_replace('/@.*/', '', $jid));

                // Validate real phone number (10 to 13 digits)
                if (strlen($phone) < 10 || strlen($phone) > 13) {
                    return null;
                }

                $name = trim((string) $name);
                if (empty($name)) {
                    return null;
                }

                return ['phone' => $phone, 'name' => $name];
            })
            ->filter()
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

            $contact = \App\Models\Contact::firstOrNew(['phone' => $c['phone']]);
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

            if ($isNew) $created++;
            else $updated++;
        }

        return [$created, $updated];
    }
    public function syncWhatsAppHistory(WhatsAppService $waService, int $sinceHours = 24)
    {
        $this->syncingHistory = true;

        try {
            // ── Sync contacts FIRST, before pulling chat history ────────────
            $this->stream(to: 'sync-progress', content: 'Syncing contacts…', replace: true);
            [$contactsCreated, $contactsUpdated] = $this->syncContactsFromWhatsApp($waService);

            $this->stream(to: 'sync-progress', content: 'Fetching chat list…', replace: true);

            $to   = now('Asia/Kolkata');
            $from = $to->copy()->subHours($sinceHours);

            Log::info('syncWhatsAppHistory: window', [
                'from' => $from->format('d-m-Y H:i:s'),
                'to'   => $to->format('d-m-Y H:i:s'),
            ]);

            $chats = [];
            $page  = 1;
            $pageSize = 100;
            while (true) {
                $resp = $waService->getChatList('', $page, $pageSize);
                $pageData = $resp['results']['data'] ?? [];
                if (empty($pageData)) break;
                $chats = array_merge($chats, $pageData);
                if (count($pageData) < $pageSize) break;
                $page++;
                if ($page > 20) break;
            }

            if (empty($chats)) {
                Log::warning('syncWhatsAppHistory: empty chat list');
                $this->dispatch(
                    'toast',
                    type: 'error',
                    message: "Contacts synced ({$contactsCreated} new, {$contactsUpdated} updated), but no chats found."
                );
                $this->syncingHistory = false;
                return;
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

                // Live progress — updates the loader text without waiting for the request to finish
                $this->stream(
                    to: 'sync-progress',
                    content: 'Syncing "' . ($name ?: $jid) . '" (' . ($index + 1) . "/{$totalChats})",
                    replace: true
                );

                if (str_contains($jid, '@newsletter') || $jid === 'status@broadcast') {
                    $skipped++;
                    continue;
                }

                $isGroup = str_contains($jid, '@g.us');

                $messages = $waService->getAllChatMessages($jid, 50, $from, $to);

                if (!$loggedSample && !empty($messages)) {
                    Log::info('syncWhatsAppHistory: RAW SAMPLE MESSAGE', ['sample' => $messages[0]]);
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

                Log::info('syncWhatsAppHistory: messages fetched (sorted oldest->newest)', ['jid' => $jid, 'count' => count($messages)]);

                $phone = preg_replace('/@.*$/', '', $jid);

                $activePhone = \App\Models\Conversation::normalizeConnectedPhone($this->activePhoneFilter)
                    ?? \App\Models\Conversation::normalizeConnectedPhone(Setting::getEncrypted('GOWA_CONNECTED_PHONE'));

                if ($isGroup) {
                    $conversation = \App\Models\Conversation::findOrCreateGroup(
                        groupJid: $jid,
                        connectedPhone: $activePhone,
                        groupName: $name,
                        fallbackContactId: null,
                        reopenIfClosed: false
                    );
                } else {
                    $cleanName = ($name && strcasecmp($name, 'Our WhatsApp') !== 0) ? $name : null;
                    $contact = \App\Models\Contact::firstOrCreate(
                        ['phone' => $phone],
                        ['name' => $cleanName ?: $phone]
                    );
                    if ($cleanName) {
                        $storedName = $contact->getRawOriginal('name');
                        if (empty($storedName) || $storedName === $phone || strcasecmp((string)$storedName, 'Our WhatsApp') === 0 || $storedName === 'Unknown') {
                            $contact->update(['name' => $cleanName]);
                        }
                    }
                    $conversation = \App\Models\Conversation::findOrCreateIndividual(
                        contactId: $contact->id,
                        connectedPhone: $activePhone,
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

                    Message::create([
                        'conversation_id' => $conversation->id,
                        'sender_id'       => null,
                        'body'            => $m['content'] ?? '',
                        'type'            => !empty($m['media_type']) ? $m['media_type'] : 'text',
                        'whatsapp_id'     => $waId,
                        'status'          => $fromMe ? 'sent' : 'received',
                        'is_internal'     => false,
                        'meta_json'       => $metaJson,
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

                    // Bust the message + metadata caches for this conversation so
                    // clicking it immediately shows the freshly-synced messages.
                    $uid = Auth::id();
                    for ($c = 1; $c <= 200; $c += 40) {
                        \Illuminate\Support\Facades\Cache::forget('msgs_' . $uid . '_conv_' . $conversation->id . '_count_' . $c);
                    }
                    \Illuminate\Support\Facades\Cache::forget('active_conv_' . $conversation->id . '_' . $uid);
                    \Illuminate\Support\Facades\Cache::forget('conv_access_' . $uid . '_' . $conversation->id);
                }
            }

            $this->stream(to: 'sync-progress', content: 'Finalizing…', replace: true);

            $this->bustAllInboxCachesForCurrentUser();
            \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . Auth::id());
            $this->_refreshTick++;

            $this->dispatch(
                'toast',
                type: 'success',
                message: "Contacts: {$contactsCreated} new, {$contactsUpdated} updated. " .
                    "Chats: {$convCount} synced ({$from->format('d-m-Y H:i')} → {$to->format('d-m-Y H:i')} IST), " .
                    "{$msgCount} new messages, {$skipped} skipped."
            );
        } catch (\Exception $e) {
            Log::error('syncWhatsAppHistory failed', ['error' => $e->getMessage()]);
            $this->dispatch('toast', type: 'error', message: 'Sync failed: ' . $e->getMessage());
        } finally {
            $this->syncingHistory = false;
        }
    }
    /**
     * Fetches the full WhatsApp contact list and creates/updates Contact rows.
     * Returns [created, updated] counts. Called automatically at the start of
     * syncWhatsAppHistory() so a single click handles both contacts + history —
     * no need to run "Sync WhatsApp Contacts" separately anymore.
     */
    public function saveContactName(): void
    {
        $this->validate([
            'editContactFirstName' => 'required|string|max:100',
        ]);

        $conversation = Conversation::with('contact')->findOrFail($this->activeConversationId);

        if ($conversation->contact) {
            $fullName = trim($this->editContactFirstName . ' ' . $this->editContactLastName);
            $conversation->contact->update(['name' => $fullName]);
            $this->editingContactName = false;

            // Fix for issue #3: Ensure the cache for this conversation is busted
            \Illuminate\Support\Facades\Cache::forget('active_conv_' . $this->activeConversationId . '_' . Auth::id());
            $this->_refreshTick++;
            $this->dispatch('toast', type: 'success', message: 'Name updated.');
        }
    }



    /**
     * Bust every conv_list_* / inbox_stats_* / active_conv_* cache entry for the
     * current user so a contact-name sync is reflected on the very next render,
     * instead of waiting out the normal 15–30s cache TTL.
     */
    private function bustAllInboxCachesForCurrentUser(): void
    {
        $userId = Auth::id();
        if (!$userId) {
            return;
        }

        $assignmentFilters = ['all', 'mine', 'assigned', 'unassigned', 'mentions'];
        $statusFilters     = ['Open', 'Closed', 'all', 'tagged', 'Unread', 'favourites', 'groups'];
        $searchHash        = md5($this->search);

        // Bust conv_list by incrementing the sync version globally for this user
        \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $userId);

        foreach ($assignmentFilters as $af) {
            \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $userId . '_' . $af);
        }

        if ($this->activeConversationId) {
            \Illuminate\Support\Facades\Cache::forget('active_conv_' . $this->activeConversationId . '_' . $userId);
            \Illuminate\Support\Facades\Cache::forget('conv_access_' . $userId . '_' . $this->activeConversationId);
            // Bust the messages cache for the active conversation so freshly synced messages appear immediately
            \Illuminate\Support\Facades\Cache::forget('msgs_' . $userId . '_conv_' . $this->activeConversationId . '_count_' . $this->messagesCount);
        }
    }
    /**
     * Resolve which WhatsApp number/session this sync belongs to, using the
     * real methods available on WhatsAppService: getAppStatus() (preferred,
     * hits /app/status) and getPhoneFromDevices() as a fallback (hits
     * /app/devices using the configured device_id).
     */
    protected function resolveWaIdentity(WhatsAppService $waService): array
    {
        $identity = [
            'device_id' => $waService->deviceId ?: null,
            'number'    => null,
        ];

        try {
            $status = $waService->getAppStatus();

            // GoWA's /app/status response shape varies by version — try the
            // common places the connected JID/phone could live.
            $rawNumber = $status['results']['device']
                ?? $status['results']['phone']
                ?? $status['results']['jid']
                ?? $status['device']
                ?? $status['phone']
                ?? null;

            if ($rawNumber) {
                $identity['number'] = str_contains($rawNumber, '@')
                    ? preg_replace('/@.*$/', '', $rawNumber)
                    : $rawNumber;
            }
        } catch (\Exception $e) {
            \Log::warning('resolveWaIdentity: getAppStatus failed', ['error' => $e->getMessage()]);
        }

        // Fallback: resolve via /app/devices if getAppStatus() didn't give us a number.
        if (!$identity['number'] && $identity['device_id']) {
            try {
                $phone = $waService->getPhoneFromDevices($identity['device_id']);
                $identity['number'] = $phone ?: null;
            } catch (\Exception $e) {
                \Log::warning('resolveWaIdentity: getPhoneFromDevices failed', ['error' => $e->getMessage()]);
            }
        }

        return $identity;
    }

    public function sendContactCard(WhatsAppService $waService, string $firstName, string $lastName = '', string $phone = '', string $email = ''): void
    {
        $this->validate(['activeConversationId' => 'required|integer|exists:conversations,id']);
        $conversation = Conversation::with('contact')->findOrFail($this->activeConversationId);
        $this->authorizeConversationAccess($conversation);

        if (!$this->isWhatsAppConnected()) {
            $this->isDeviceConnected = false;
            $this->dispatch('toast', [
                'message' => 'WhatsApp device is disconnected. Please connect your device in Settings to send contacts.',
                'type'    => 'error',
            ]);
            return;
        }

        $groupPerm = $this->getGroupSendPermission($conversation);
        if (!($groupPerm['can_send'] ?? true)) {
            $this->addError('messageBody', $groupPerm['reason'] ?? 'Only admins can send messages in this group.');
            return;
        }

        $fullName = trim("$firstName $lastName");
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id'       => Auth::id(),
            'body'            => $fullName,
            'type'            => 'contacts',
            'is_internal'     => false,
            'meta_json'       => [[
                'name'   => $fullName,
                'phones' => $phone  ? [['phone' => $phone,  'type' => 'CELL']] : [],
                'emails' => $email  ? [['email' => $email,  'type' => 'HOME']] : [],
            ]],
        ]);
        $conversation->touch();

        // Broadcast immediately; defer slow WA API call.
        try {
            event(new \App\Events\MessageSent($message->load('sender')));
        } catch (\Exception $e) {
        }
        $this->dispatch('scroll-to-bottom');

        $messageId = $message->id;
        $recipient = $this->resolveRecipient($conversation);
        $waService = $this->getScopedWaService($conversation, $waService);
        app()->terminating(function () use ($waService, $recipient, $firstName, $lastName, $phone, $email, $messageId) {
            try {
                $response = $waService->sendContact($recipient, $firstName, $lastName, $phone, $email);
                $waId = $response['messages'][0]['id'] ?? null;
                if ($waId) {
                    $msg = Message::find($messageId);
                    if ($msg) {
                        $msg->update(['whatsapp_id' => $waId, 'status' => 'sent']);
                        try {
                            event(new \App\Events\MessageStatusUpdated($msg->fresh()));
                        } catch (\Exception $e) {
                        }
                    }
                }
            } catch (\Exception $e) {
                Log::error('WA sendContactCard failed', ['error' => $e->getMessage()]);
            }
        });
    }

    /* ─────────────────────────────────────────────────────────────
     |  Templates
     |──────────────────────────────────────────────────────────── */
    public function sendReengagementTemplate(string $templateName = 'hello_world')
    {
        $conversation = Conversation::with('contact')->findOrFail($this->activeConversationId);
        $this->authorizeConversationAccess($conversation);

        if (!$this->isWhatsAppConnected()) {
            $this->isDeviceConnected = false;
            $this->dispatch('toast', [
                'message' => 'WhatsApp device is disconnected. Please connect your device in Settings to send templates.',
                'type'    => 'error',
            ]);
            return;
        }

        $waService = $this->getScopedWaService($conversation, app(WhatsAppService::class));
        try {
            $response = $waService->sendTemplate($this->resolveRecipient($conversation), $templateName);
            if (isset($response['messages'][0]['id'])) {
                Message::create([
                    'conversation_id' => $conversation->id,
                    'sender_id'       => Auth::id(),
                    'body'            => "📝 Sent re-engagement template ($templateName)",
                    'whatsapp_id'     => $response['messages'][0]['id'],
                    'status'          => 'sent',
                    'type'            => 'text',
                ]);
                $this->dispatch('scroll-to-bottom');
            }
        } catch (\Exception $e) {
            Log::error('Template re-engagement failed', ['error' => $e->getMessage()]);
        }
    }

    public function openTemplatePicker(): void
    {
        $this->templateSearch = '';
        $this->templatePickerTemplateId = null;
        $this->templatePickerVariables = [];
        $this->templatePickerHeaderUrl = '';
        $this->showTemplatePickerModal = true;
    }

    public function closeTemplatePicker(): void
    {
        $this->showTemplatePickerModal = false;
        $this->templatePickerTemplateId = null;
        $this->templatePickerVariables = [];
        $this->templatePickerHeaderUrl = '';
        $this->templateSearch = '';
    }

    public function selectTemplateForChat(int $templateId): void
    {
        $template = \App\Models\WhatsappTemplate::findOrFail($templateId);
        $this->templatePickerTemplateId = $templateId;

        $count = $template->getVariableCount();
        $examples = $template->body_examples ?? [];

        $conversation = \App\Models\Conversation::with('contact')->find($this->activeConversationId);
        $contactName = $conversation?->contact?->name ?: '';

        $vars = [];
        for ($i = 0; $i < $count; $i++) {
            $hint = $examples[$i] ?? '';
            // If first variable is empty or generic, prefill with contact name
            if ($i === 0 && !empty($contactName)) {
                $hint = $contactName;
            }
            $vars[] = \App\Models\WhatsappTemplate::sanitizeUtf8((string) $hint);
        }

        $this->templatePickerVariables = $vars;
        $this->templatePickerHeaderUrl = !empty($template->header) && ($template->header['type'] ?? '') === 'image'
            ? ($template->header['example_url'] ?? '')
            : '';
    }

    public function insertTemplateIntoComposer(int $templateId): void
    {
        $template = \App\Models\WhatsappTemplate::findOrFail($templateId);
        $conversation = \App\Models\Conversation::with('contact')->find($this->activeConversationId);

        $safeVars = \App\Models\WhatsappTemplate::sanitizeUtf8Array($this->templatePickerVariables);
        $text = $template->renderText($safeVars, $conversation?->contact);

        $this->messageBody = $text;
        $this->closeTemplatePicker();
        $this->dispatch('focus-message-input');
        $this->dispatch('toast', type: 'info', message: "Template inserted into composer.");
    }

    public function handleTemplateQuickReply(string $text): void
    {
        $this->messageBody = $text;
        $this->dispatch('focus-message-input');
        $this->dispatch('toast', type: 'info', message: "Quick reply '{$text}' inserted.");
    }

    public function sendApprovedTemplate(): void
    {
        if (!$this->templatePickerTemplateId || !$this->activeConversationId) {
            return;
        }

        if (!$this->isWhatsAppConnected()) {
            $this->isDeviceConnected = false;
            $this->dispatch('toast', [
                'message' => 'WhatsApp device is disconnected. Please connect your device in Settings to send templates.',
                'type'    => 'error',
            ]);
            return;
        }

        $template = \App\Models\WhatsappTemplate::findOrFail($this->templatePickerTemplateId);
        $conversation = \App\Models\Conversation::with('contact')->findOrFail($this->activeConversationId);
        $this->authorizeConversationAccess($conversation);

        $waService = app(\App\Services\WhatsAppService::class);
        $waService = $this->getScopedWaService($conversation, $waService);

        $safeVars    = \App\Models\WhatsappTemplate::sanitizeUtf8Array($this->templatePickerVariables);
        $fullBody    = $template->renderText($safeVars, $conversation->contact);
        $isImage     = !empty($template->header) && ($template->header['type'] ?? '') === 'image' && !empty($this->templatePickerHeaderUrl);

        $metaJson = [
            'template_id'  => $template->id,
            'display_name' => $template->display_name,
            'header'       => $template->header,
            'body'         => $template->body,
            'clean_body'   => $template->renderBodyOnly($safeVars, $conversation->contact),
            'footer'       => $template->footer,
            'buttons'      => $template->buttons,
            'variables'    => $safeVars,
        ];

        $message = \App\Models\Message::create([
            'conversation_id' => $conversation->id,
            'sender_id'       => \Illuminate\Support\Facades\Auth::id(),
            'body'            => $fullBody,
            'type'            => 'template',
            'media_url'       => $isImage ? $this->templatePickerHeaderUrl : null,
            'meta_json'       => $metaJson,
            'status'          => 'sending',
        ]);

        $conversation->update([
            'last_message_id' => $message->id,
            'last_message_at' => now(),
            'updated_at'      => now(),
        ]);
        try {
            event(new \App\Events\MessageSent($message->load('sender')));
        } catch (\Exception $e) {
        }

        $this->dispatch('scroll-to-bottom');
        $this->closeTemplatePicker();
        $this->dispatch('toast', type: 'success', message: "Template '{$template->display_name}' sent.");

        // Dispatch via WhatsAppService
        $messageId  = $message->id;
        $templateId = $template->id;
        $userId     = \Illuminate\Support\Facades\Auth::id();
        $recipient  = $this->resolveRecipient($conversation);
        $convId     = $conversation->id;
        $headerUrl  = $this->templatePickerHeaderUrl;

        app()->terminating(function () use ($waService, $recipient, $fullBody, $isImage, $headerUrl, $messageId, $templateId, $userId, $convId, $safeVars) {
            try {
                if ($isImage) {
                    $result = $waService->sendImage($recipient, $headerUrl, $fullBody);
                } else {
                    $result = $waService->sendMessage($recipient, $fullBody);
                }

                $waId = $result['messages'][0]['id'] ?? null;
                $msg  = \App\Models\Message::find($messageId);
                if ($msg) {
                    $msg->update([
                        'whatsapp_id' => $waId,
                        'status'      => 'sent',
                    ]);
                    \App\Models\WhatsappTemplateUsage::create([
                        'template_id'     => $templateId,
                        'user_id'         => $userId,
                        'conversation_id' => $convId,
                        'recipient_phone' => $recipient,
                        'wa_message_id'   => $waId,
                        'variable_values' => $safeVars,
                        'delivery_status' => 'sent',
                        'sent_at'         => now(),
                    ]);
                    try {
                        event(new \App\Events\MessageStatusUpdated($msg->fresh()));
                    } catch (\Exception $e) {
                    }
                }
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Template send via GoWA failed', ['error' => $e->getMessage()]);
                $msg = \App\Models\Message::find($messageId);
                if ($msg) {
                    $msg->update(['status' => 'failed']);
                }
            }
        });
    }


    /* ─────────────────────────────────────────────────────────────
     |  New Chat
     |──────────────────────────────────────────────────────────── */
    public function openNewChatModal(): void
    {
        $this->newContactName  = '';
        $this->newContactPhone = '';
        $this->newChatMessage  = '';
        $this->contactSuggestions = [];
        $this->showContactSuggestions = false;
        $this->resetErrorBag(['newContactName', 'newContactPhone', 'newChatMessage']);
        $this->showNewChatModal = true;
    }

    public function closeNewChatModal(): void
    {
        $this->showNewChatModal = false;
        $this->newContactName   = '';
        $this->newContactPhone  = '';
        $this->newChatMessage   = '';
        $this->resetErrorBag(['newContactName', 'newContactPhone', 'newChatMessage']);
    }

    public function startNewChat(WhatsAppService $waService)
    {
        $hasMessage = !empty(trim((string)$this->newChatMessage));

        if ($hasMessage && !$this->isWhatsAppConnected()) {
            $this->isDeviceConnected = false;
            $this->dispatch('toast', [
                'message' => 'WhatsApp device is disconnected. Please connect your device in Settings to send messages.',
                'type'    => 'error',
            ]);
            return;
        }

        $this->validate([
            'newContactName'  => 'required|string|max:255',
            'newContactPhone' => 'required|string|min:10|max:15',
            'newChatMessage'  => 'nullable|string|max:4096',
        ]);

        $phone = preg_replace('/[^0-9]/', '', $this->newContactPhone);
        if (str_starts_with($phone, '9191') && strlen($phone) === 14) {
            $phone = substr($phone, 2);
        }
        if (strlen($phone) === 10) {
            $phone = '91' . $phone;
        }
        $contact = Contact::updateOrCreate(['phone' => $phone], ['name' => $this->newContactName]);

        $activePhone = $this->getActivePhone();
        $conversation = Conversation::findOrCreateIndividual(
            contactId: $contact->id,
            connectedPhone: $activePhone,
            reopenIfClosed: true
        );

        if ($hasMessage) {
            try {
                $scopedWa = $this->getScopedWaService($conversation, $waService);
                $response = $scopedWa->sendMessage($phone, trim($this->newChatMessage));
                $waId = $response['messages'][0]['id'] ?? null;
                if ($waId) {
                    Message::create([
                        'conversation_id'      => $conversation->id,
                        'sender_id'            => Auth::id(),
                        'body'                 => trim($this->newChatMessage),
                        'whatsapp_id'          => $waId,
                        'status'               => 'sent',
                        'type'                 => 'text',
                        'is_internal'          => false,
                        'is_approved_for_team' => true,
                    ]);
                    $conversation->touch();
                }
            } catch (\Exception $e) {
                Log::error('Failed to send message', ['error' => $e->getMessage()]);
            }
        }

        $this->showNewChatModal = false;
        $this->newContactName   = '';
        $this->newContactPhone  = '';
        $this->newChatMessage   = '';

        if ($this->assignmentFilter === 'mine') {
            $this->assignmentFilter = 'all';
        }

        $this->selectConversation($conversation->id);
    }

    /* ─────────────────────────────────────────────────────────────
     |  WA Contact Share Modal
     |──────────────────────────────────────────────────────────── */

    public function openWaShareModal(): void
    {
        $this->showWaShareModal = true;
        $this->waShareMessage   = '';
        $this->waShareResults   = [];
    }

    public function closeWaShareModal(): void
    {
        $this->showWaShareModal = false;
        $this->waShareMessage   = '';
        $this->waShareResults   = [];
    }

    /**
     * Send a text message to one or more WA contacts by phone number.
     * Creates or reuses an open conversation for each contact.
     *
     * @param  array  $contacts  [['name'=>string,'phone'=>string], ...]
     * @param  string $message
     */
    public function sendToWaContacts(array $contacts, string $message, WhatsAppService $waService): void
    {
        $message = trim($message);
        if (empty($message) || empty($contacts)) return;

        if (!$this->isWhatsAppConnected()) {
            $this->isDeviceConnected = false;
            $this->dispatch('toast', [
                'message' => 'WhatsApp device is disconnected. Please connect your device in Settings to send messages.',
                'type'    => 'error',
            ]);
            return;
        }

        $results = [];

        foreach ($contacts as $c) {
            $rawPhone = preg_replace('/[^0-9]/', '', $c['phone'] ?? '');
            if (!$rawPhone) continue;

            try {
                $contact = Contact::updateOrCreate(
                    ['phone' => $rawPhone],
                    ['name'  => trim($c['name'] ?? $rawPhone) ?: $rawPhone]
                );

                $activePhone = $this->getActivePhone();
                $conversation = Conversation::findOrCreateIndividual(
                    contactId: $contact->id,
                    connectedPhone: $activePhone,
                    reopenIfClosed: true
                );

                $scopedWa = $this->getScopedWaService($conversation, $waService);
                $response = $scopedWa->sendMessage($rawPhone, $message);

                $waId = $response['messages'][0]['id']
                    ?? $response['results']['message_id']
                    ?? null;

                Message::create([
                    'conversation_id' => $conversation->id,
                    'sender_id'       => Auth::id(),
                    'body'            => $message,
                    'whatsapp_id'     => $waId,
                    'status'          => 'sent',
                    'type'            => 'text',
                    'is_internal'     => false,
                ]);

                $conversation->touch();
                $results[$rawPhone] = 'sent';
            } catch (\Exception $e) {
                Log::error('sendToWaContacts failed', ['phone' => $rawPhone, 'error' => $e->getMessage()]);
                $results[$rawPhone] = 'failed';
            }
        }

        $this->waShareResults = $results;

        $allSent = !empty($results) && !in_array('failed', $results, true);
        if ($allSent) {
            $this->js("setTimeout(() => \$wire.closeWaShareModal(), 2000)");
        }
    }

    /* ─────────────────────────────────────────────────────────────
     |  Conversation actions
     |──────────────────────────────────────────────────────────── */

    public function loadMoreMessages(): void
    {
        $this->messagesCount += 40;
    }

    public function searchInConversation(string $term): array
    {
        $term = trim($term);
        if (!$term || !$this->activeConversationId) {
            return [];
        }

        $conv = Conversation::find($this->activeConversationId);
        if (!$conv || !$conv->isAccessibleBy(Auth::user())) {
            return [];
        }

        return \App\Models\Message::where('conversation_id', $this->activeConversationId)
            ->where(function ($q) use ($term) {
                $q->where('body', 'like', '%' . $term . '%');
            })
            ->orderBy('created_at', 'desc')
            ->limit(40)
            ->get(['id', 'body', 'created_at', 'type', 'is_outbound'])
            ->map(fn($m) => [
                'id' => $m->id,
                'body' => \Illuminate\Support\Str::limit(strip_tags($m->body), 75),
                'date' => $m->created_at->format('d M Y, g:i A'),
                'is_outbound' => (bool)$m->is_outbound,
            ])->toArray();
    }

    public function loadMessageForSearchJump(int $msgId): void
    {
        if (!$this->activeConversationId) return;

        $target = \App\Models\Message::find($msgId);
        if (!$target || $target->conversation_id !== $this->activeConversationId) return;

        $newerCount = \App\Models\Message::where('conversation_id', $this->activeConversationId)
            ->where('created_at', '>', $target->created_at)
            ->count();

        $needed = $newerCount + 25;
        if ($needed > $this->messagesCount) {
            $this->messagesCount = $needed;
        }
    }

    public function getConversationMediaGallery(?int $convId = null, string $category = 'all', int $page = 1, int $perPage = 24): array
    {
        $conversationId = $convId ?? $this->activeConversationId;
        if (!$conversationId) {
            return [
                'items'    => [],
                'counts'   => ['all' => 0, 'image' => 0, 'video' => 0, 'audio' => 0, 'document' => 0, 'link' => 0],
                'has_more' => false,
                'page'     => $page,
                'title'    => '',
            ];
        }

        $conv = Conversation::find($conversationId);
        if (!$conv || !$conv->isAccessibleBy(Auth::user())) {
            return [
                'items'    => [],
                'counts'   => ['all' => 0, 'image' => 0, 'video' => 0, 'audio' => 0, 'document' => 0, 'link' => 0],
                'has_more' => false,
                'page'     => $page,
                'title'    => '',
            ];
        }

        $galleryConv = Conversation::find($conversationId);
        $isAssignedToUser = $galleryConv ? $galleryConv->isAssignedTo(Auth::user()) : false;

        $showNewToTeam = \App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false';
        $baseQuery = \App\Models\Message::where('conversation_id', $conversationId)
            ->when(!$showNewToTeam && !$this->isSuperAdminUser() && !$isAssignedToUser, function ($q) {
                $q->where('is_approved_for_team', true);
            });

        // 1. Calculate counts across all categories
        $mediaCounts = (clone $baseQuery)
            ->whereIn('type', ['image', 'sticker', 'video', 'audio', 'voice', 'document'])
            ->whereNotNull('media_url')
            ->where('media_url', '!=', '')
            ->selectRaw('type, count(*) as cnt')
            ->groupBy('type')
            ->pluck('cnt', 'type')
            ->toArray();

        $imageCount = ($mediaCounts['image'] ?? 0) + ($mediaCounts['sticker'] ?? 0);
        $videoCount = $mediaCounts['video'] ?? 0;
        $audioCount = ($mediaCounts['audio'] ?? 0) + ($mediaCounts['voice'] ?? 0);
        $docCount   = $mediaCounts['document'] ?? 0;

        $linkCount = (clone $baseQuery)
            ->whereNotNull('body')
            ->where(function ($q) {
                $q->where('body', 'like', '%http://%')
                  ->orWhere('body', 'like', '%https://%');
            })
            ->count();

        $allCount = $imageCount + $videoCount + $audioCount + $docCount + $linkCount;

        $counts = [
            'all'      => $allCount,
            'image'    => $imageCount,
            'video'    => $videoCount,
            'audio'    => $audioCount,
            'document' => $docCount,
            'link'     => $linkCount,
        ];

        // 2. Build category-specific query
        $query = clone $baseQuery;

        if ($category === 'image') {
            $query->whereIn('type', ['image', 'sticker'])
                  ->whereNotNull('media_url')
                  ->where('media_url', '!=', '');
        } elseif ($category === 'video') {
            $query->where('type', 'video')
                  ->whereNotNull('media_url')
                  ->where('media_url', '!=', '');
        } elseif ($category === 'audio') {
            $query->whereIn('type', ['audio', 'voice'])
                  ->whereNotNull('media_url')
                  ->where('media_url', '!=', '');
        } elseif ($category === 'document') {
            $query->where('type', 'document')
                  ->whereNotNull('media_url')
                  ->where('media_url', '!=', '');
        } elseif ($category === 'link') {
            $query->whereNotNull('body')
                  ->where(function ($q) {
                      $q->where('body', 'like', '%http://%')
                        ->orWhere('body', 'like', '%https://%');
                  });
        } else {
            // 'all'
            $query->where(function ($q) {
                $q->where(function ($mQ) {
                    $mQ->whereIn('type', ['image', 'video', 'audio', 'voice', 'document', 'sticker'])
                       ->whereNotNull('media_url')
                       ->where('media_url', '!=', '');
                })->orWhere(function ($lQ) {
                    $lQ->whereNotNull('body')
                       ->where(function ($urlQ) {
                           $urlQ->where('body', 'like', '%http://%')
                                ->orWhere('body', 'like', '%https://%');
                       });
                });
            });
        }

        $offset = max(0, ($page - 1) * $perPage);
        $rawMessages = $query->orderBy('created_at', 'desc')
            ->offset($offset)
            ->limit($perPage + 1)
            ->get();

        $hasMore = $rawMessages->count() > $perPage;
        $messages = $rawMessages->slice(0, $perPage);

        $items = [];
        $contactName = $conv->contact->masked_name ?? $conv->contact->name ?? 'Contact';

        foreach ($messages as $msg) {
            $isMedia = in_array($msg->type, ['image', 'video', 'audio', 'voice', 'document', 'sticker']) && !empty($msg->media_url);

            if ($category === 'link' || (!$isMedia && $msg->body)) {
                if (preg_match_all('/https?:\/\/[^\s]+/', $msg->body, $matches)) {
                    foreach (array_unique($matches[0]) as $linkUrl) {
                        $parsed = parse_url($linkUrl);
                        $host = $parsed['host'] ?? '';
                        $path = $parsed['path'] ?? '';
                        $displayUrl = strlen($path) > 1 ? ($host . $path) : $host;
                        if (strlen($displayUrl) > 42) {
                            $displayUrl = substr($displayUrl, 0, 39) . '…';
                        }

                        $items[] = [
                            'id'         => $msg->id . '_' . substr(md5($linkUrl), 0, 8),
                            'msg_id'     => $msg->id,
                            'category'   => 'link',
                            'type'       => 'link',
                            'url'        => $linkUrl,
                            'filename'   => $displayUrl ?: $linkUrl,
                            'caption'    => $linkUrl,
                            'date'       => $msg->created_at->format('d M Y, h:i A'),
                            'date_short' => $msg->created_at->format('d M Y'),
                            'time_ago'   => $msg->created_at->diffForHumans(),
                            'sender'     => $msg->isOutgoing() ? 'You' : ($msg->group_sender_name ?: $contactName),
                            'file_size'  => null,
                            'mime_type'  => 'link',
                        ];
                    }
                }
            } else {
                $url = $msg->getPublicMediaUrl();
                if ($url) {
                    $itemCategory = match ($msg->type) {
                        'image', 'sticker' => 'image',
                        'video'            => 'video',
                        'audio', 'voice'   => 'audio',
                        'document'         => 'document',
                        default            => 'document',
                    };

                    $meta = is_array($msg->meta_json) ? $msg->meta_json : [];
                    $fileName = $meta['filename'] ?? ($msg->media_url ? basename($msg->media_url) : 'file');
                    if ($itemCategory === 'document' && !empty($msg->body) && !str_starts_with($msg->body, 'http')) {
                        $fileName = $msg->body;
                    }

                    $fileSize = null;
                    if (!empty($meta['file_size'])) {
                        $fileSize = $this->formatBytesHelper((int)$meta['file_size']);
                    }

                    $items[] = [
                        'id'         => (string)$msg->id,
                        'msg_id'     => $msg->id,
                        'category'   => $itemCategory,
                        'type'       => $msg->type,
                        'url'        => $url,
                        'filename'   => $fileName,
                        'caption'    => in_array($msg->type, ['image', 'video']) ? ($msg->body ?? '') : '',
                        'date'       => $msg->created_at->format('d M Y, h:i A'),
                        'date_short' => $msg->created_at->format('d M Y'),
                        'time_ago'   => $msg->created_at->diffForHumans(),
                        'sender'     => $msg->isOutgoing() ? 'You' : ($msg->group_sender_name ?: $contactName),
                        'file_size'  => $fileSize,
                        'mime_type'  => $meta['mime_type'] ?? null,
                    ];
                }

                // If 'all' category and caption has a link:
                if ($category === 'all' && $msg->body && preg_match_all('/https?:\/\/[^\s]+/', $msg->body, $matches)) {
                    foreach (array_unique($matches[0]) as $linkUrl) {
                        $parsed = parse_url($linkUrl);
                        $host = $parsed['host'] ?? '';
                        $path = $parsed['path'] ?? '';
                        $displayUrl = strlen($path) > 1 ? ($host . $path) : $host;
                        if (strlen($displayUrl) > 42) {
                            $displayUrl = substr($displayUrl, 0, 39) . '…';
                        }

                        $items[] = [
                            'id'         => $msg->id . '_' . substr(md5($linkUrl), 0, 8),
                            'msg_id'     => $msg->id,
                            'category'   => 'link',
                            'type'       => 'link',
                            'url'        => $linkUrl,
                            'filename'   => $displayUrl ?: $linkUrl,
                            'caption'    => $linkUrl,
                            'date'       => $msg->created_at->format('d M Y, h:i A'),
                            'date_short' => $msg->created_at->format('d M Y'),
                            'time_ago'   => $msg->created_at->diffForHumans(),
                            'sender'     => $msg->isOutgoing() ? 'You' : ($msg->group_sender_name ?: $contactName),
                            'file_size'  => null,
                            'mime_type'  => 'link',
                        ];
                    }
                }
            }
        }

        $title = $conv->is_group
            ? ($conv->group_name ?? 'Group')
            : $contactName;

        return [
            'items'    => $items,
            'counts'   => $counts,
            'has_more' => $hasMore,
            'page'     => $page,
            'title'    => $title,
        ];
    }

    private function formatBytesHelper(int $bytes, int $precision = 1): string
    {
        if ($bytes <= 0) return '';
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $pow = floor(log($bytes) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));
        return round($bytes, $precision) . ' ' . $units[$pow];
    }

    /**
     * Count how many consecutive outbound messages were sent without a customer response.
     */
    protected function getUnansweredOutboundCount(Conversation $conversation): int
    {
        try {
            $latestInbound = Message::where('conversation_id', $conversation->id)
                ->whereNull('sender_id')
                ->where('is_internal', false)
                ->latest('id')
                ->first();

            $query = Message::where('conversation_id', $conversation->id)
                ->whereNotNull('sender_id')
                ->where('is_internal', false);

            if ($latestInbound) {
                $query->where('id', '>', $latestInbound->id);
            }

            return $query->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Determine whether the connected WhatsApp account has permission to send messages
     * in the given conversation (especially for WhatsApp announcement groups & communities).
     */
    public function getGroupSendPermission(?Conversation $conversation = null): array
    {
        if (! $this->isDeviceConnected || ! $this->isWhatsAppConnected(false)) {
            return [
                'can_send'    => false,
                'is_announce' => false,
                'is_admin'    => false,
                'is_parent'   => false,
                'reason'      => 'Device disconnected',
            ];
        }

        $conversation = $conversation ?? ($this->activeConversationId ? Conversation::find($this->activeConversationId) : null);
        if (!$conversation || !$conversation->is_group || empty($conversation->group_jid)) {
            return [
                'can_send'    => true,
                'is_announce' => false,
                'is_admin'    => false,
                'is_parent'   => false,
                'reason'      => null,
            ];
        }

        $cacheKey = 'wa_group_perm_' . $conversation->id;
        return \Illuminate\Support\Facades\Cache::remember($cacheKey, 1800, function () use ($conversation) {
            try {
                $waService = app(\App\Services\WhatsAppService::class);
                $info = $waService->getGroupInfo($conversation->group_jid);
                $res = $info['results'] ?? $info['data'] ?? $info ?? [];

                $isAnnounce = !empty($res['IsAnnounce']) || !empty($res['announce']);
                $isParent   = !empty($res['IsParent']);

                if (!$isAnnounce && !$isParent) {
                    return [
                        'can_send'    => true,
                        'is_announce' => false,
                        'is_admin'    => false,
                        'is_parent'   => false,
                        'reason'      => null,
                    ];
                }

                // Check if our connected WhatsApp phone has admin privileges
                $myPhone = $conversation->connected_phone ?: (string) \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE', '');
                $cleanMyPhone = preg_replace('/\D/', '', $myPhone);
                $isAdmin = false;

                if ($cleanMyPhone) {
                    $participants = $res['Participants'] ?? [];
                    foreach ($participants as $p) {
                        $pPhone = preg_replace('/\D/', '', $p['PhoneNumber'] ?? $p['JID'] ?? '');
                        if ($pPhone === $cleanMyPhone || ($pPhone && str_ends_with($pPhone, substr($cleanMyPhone, -10)))) {
                            if (!empty($p['IsAdmin']) || !empty($p['IsSuperAdmin']) || ($p['admin'] ?? '') === 'admin' || ($p['admin'] ?? '') === 'superadmin') {
                                $isAdmin = true;
                            }
                            break;
                        }
                    }
                }

                if ($isAdmin) {
                    return [
                        'can_send'    => true,
                        'is_announce' => true,
                        'is_admin'    => true,
                        'is_parent'   => $isParent,
                        'reason'      => null,
                    ];
                }

                return [
                    'can_send'    => false,
                    'is_announce' => true,
                    'is_admin'    => false,
                    'is_parent'   => $isParent,
                    'reason'      => $isParent ? 'Only community admins can send messages' : 'Only admins can send messages',
                ];
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('getGroupSendPermission error: ' . $e->getMessage());
                return [
                    'can_send'    => true,
                    'is_announce' => false,
                    'is_admin'    => false,
                    'is_parent'   => false,
                    'reason'      => null,
                ];
            }
        });
    }

    public function refreshGroupPermission(int $conversationId): void
    {
        \Illuminate\Support\Facades\Cache::forget('wa_group_perm_' . $conversationId);
    }

    /**
     * Select a conversation and load its messages.
     */
    public function selectConversation($id): void
    {
        $this->isDeviceConnected = $this->isWhatsAppConnected();
        if (! $this->isDeviceConnected) {
            $this->activeConversationId = null;
            return;
        }

        $conversation = Conversation::find($id);

        if (! $conversation || ! $conversation->isAccessibleBy(Auth::user())) {
            // Silently refuse — avoids leaking IDs in error messages
            $this->activeConversationId = null;
            $this->dispatch('scroll-to-bottom');
            return;
        }

        // Strictly verify that the selected conversation belongs to a connected phone
        $activePhone = $this->activePhoneFilter;
        $connectedPhones = \App\Models\WhatsAppDevice::where('status', 'connected')
            ->whereNotNull('phone_number')
            ->pluck('phone_number')
            ->filter()
            ->values()
            ->all();
        $primaryPhone = \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE');
        if ($primaryPhone && !in_array($primaryPhone, $connectedPhones)) {
            $connectedPhones[] = $primaryPhone;
        }
        $defaultPhone = $primaryPhone ?: (!empty($connectedPhones) ? $connectedPhones[0] : null);
        if (empty(trim((string) $conversation->connected_phone)) && $defaultPhone) {
            $conversation->update(['connected_phone' => $defaultPhone]);
        }

        $convPhoneDigits = preg_replace('/\D/', '', (string) $conversation->connected_phone);
        $connectedDigits = array_map(fn($p) => preg_replace('/\D/', '', (string) $p), $connectedPhones);

        if ($activePhone && $activePhone !== 'all') {
            $activePhoneDigits = preg_replace('/\D/', '', (string) $activePhone);
            if ($convPhoneDigits !== $activePhoneDigits) {
                // If this conversation belongs to another connected phone, auto-align activePhoneFilter
                if (in_array($convPhoneDigits, $connectedDigits)) {
                    $this->activePhoneFilter = $conversation->connected_phone;
                    session(['active_connected_phone' => $this->activePhoneFilter]);
                    unset($this->activeAccount);
                    unset($this->connectedDevicesList);
                    unset($this->conversations);
                } else {
                    $this->activeConversationId = null;
                    return;
                }
            }
        } elseif (!in_array($convPhoneDigits, $connectedDigits)) {
            $this->activeConversationId = null;
            return;
        }

        $this->activeConversationId = $id;
        $this->lastMessageId        = null;
        $this->messagesCount        = 30;
        $this->filterStartDate      = null;
        $this->filterEndDate        = null;
        $this->activeInputTab       = 'reply';
        $this->aiGeneratedMessage   = '';
        $this->aiPrompt             = '';
        $this->aiSmartReplies       = [];

        $isAssignedToUser = $conversation->isAssignedTo(Auth::user());
        if ($isAssignedToUser) {
            $conversation->messages()->where('is_approved_for_team', false)->update(['is_approved_for_team' => true]);
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $id);
            \Illuminate\Support\Facades\Cache::forget('conv_meta_' . $id . '_agent');
        }

        // Mark conversation read on WhatsApp (sends blue ticks to sender) and in CRM
        $this->markConversationRead((int) $id);

        defer(function () use ($conversation) {
            if ($conversation->is_group && empty($conversation->avatar_url) && $conversation->group_jid) {
                $grpLock = 'av_res_grp_' . $conversation->id;
                if (!\Illuminate\Support\Facades\Cache::has($grpLock) && !\Illuminate\Support\Facades\Cache::has('group_no_avatar_' . $conversation->group_jid)) {
                    \Illuminate\Support\Facades\Cache::put($grpLock, true, 600);
                    \App\Jobs\ResolveGroupAvatarJob::dispatch($conversation->id, $conversation->group_jid);
                }
            } elseif (!$conversation->is_group && $conversation->contact && (empty($conversation->contact->avatar_url) || str_contains($conversation->contact->avatar_url, 'pps.whatsapp.net'))) {
                $cntLock = 'av_res_cnt_' . $conversation->contact->id;
                if (!\Illuminate\Support\Facades\Cache::has($cntLock)) {
                    \Illuminate\Support\Facades\Cache::put($cntLock, true, 600);
                    \App\Jobs\ResolveContactNameJob::dispatch($conversation->contact->id, $conversation->contact->phone);
                }
            }
        });

        $this->bustConversationCache($id);

        $this->markMessagesAsViewed($id, $conversation);
        \Illuminate\Support\Facades\Cache::put('mark_viewed_' . $id . '_' . Auth::id(), true, 10);
        $this->dispatch('finish-conversation-load');
        $this->dispatch('scroll-to-bottom');
    }

    /**
     * Bust the 5-second active-conversation cache for a given conversation ID
     * and all users. Called whenever conversation metadata changes (close, claim,
     * assign, reopen) so the next render sees fresh data immediately.
     */
    private function bustConversationCache(int $convId): void
    {
        // Bust for the current user (instant effect)
        \Illuminate\Support\Facades\Cache::forget('active_conv_' . $convId . '_' . Auth::id());
        // Also bust access cache so permission changes propagate
        \Illuminate\Support\Facades\Cache::forget('conv_access_' . Auth::id() . '_' . $convId);
    }

    public function bustConvMetaCache(?int $convId = null): void
    {
        $id = $convId ?? $this->activeConversationId;
        if ($id) {
            \Illuminate\Support\Facades\Cache::forget('conv_meta_' . $id . '_admin');
            \Illuminate\Support\Facades\Cache::forget('conv_meta_' . $id . '_agent');
        }
    }

    /**
     * Bust the Open/Closed badge counts ('inbox_stats_*') and the conversation
     * row list ('conv_list_*') for the current user whenever a conversation's
     * status actually changes (close/reopen).
     *
     * Without this, the "X open" badge (cached 30s) and the row list (cached
     * 15s, keyed per filter) can fall out of sync for a few seconds after a
     * close/reopen — e.g. the badge still says "5 open" while only 4 rows are
     * shown because the row-list cache already refreshed and the stats cache
     * hasn't expired yet (or vice versa).
     */
    /**
     * Lightweight cache bust for assignment changes (claim/unclaim/assign/remove).
     * Unlike bustStatusCaches(), this does NOT sweep Open+Closed+all combos —
     * assignment doesn't change a conversation's status, so re-running the
     * heavy conversation-list query for every status bucket on every click
     * was what made assign/remove feel slow (3-10s freeze). This only forgets
     * the exact cache entries for the filter combo currently in view.
     */
    private function bustAssignmentCaches(): void
    {
        $userId = Auth::id();
        if (! $userId) {
            return;
        }

        // Bust conv_list by incrementing the sync version globally for this user
        \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $userId);
        $this->invalidateInboxStatsCache($userId);
    }

    private function bustStatusCaches(): void
    {
        $userId = Auth::id();
        if (! $userId) {
            return;
        }

        $this->invalidateInboxStatsCache($userId);

        // Bust conv_list by incrementing the sync version globally for this user
        \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $userId);
    }

    public function markMessagesAsViewed($id, ?Conversation $conversation = null): void
    {
        // Only update if the user can access this conversation.
        // If the caller already loaded & authorized the conversation
        // (e.g. selectConversation), skip the redundant lookup.
        if (! $conversation) {
            $conversation = Conversation::find($id);
            if (! $conversation || ! $conversation->isAccessibleBy(Auth::user())) {
                return;
            }
        }

        Message::where('conversation_id', $id)
            ->whereNull('sender_id')
            ->whereNull('first_viewed_by')
            ->update(['first_viewed_by' => Auth::id()]);
    }

    public function claimConversation($id): void
    {
        if (! $this->isAdminUser()) {
            return; // UI hides this button for non-admins; silently ignore any direct calls
        }

        $conversation = Conversation::findOrFail($id);
        $conversation->assignedUsers()->syncWithoutDetaching([Auth::id()]);

        $conversationUpdates = [
            'visibility_mode' => Conversation::VISIBILITY_PRIVATE,
        ];
        if (is_null($conversation->claimed_by)) {
            $conversationUpdates['claimed_by'] = Auth::id();
        }
        $conversation->update($conversationUpdates);

        // Approve unapproved messages for this claimed conversation
        $conversation->messages()->where('is_approved_for_team', false)->update(['is_approved_for_team' => true]);

        \Illuminate\Support\Facades\Cache::forget('messages_conv_' . (int)$id);
        \Illuminate\Support\Facades\Cache::forget('conv_meta_' . (int)$id . '_admin');
        \Illuminate\Support\Facades\Cache::forget('conv_meta_' . (int)$id . '_agent');

        $allUserIds = \Illuminate\Support\Facades\Cache::remember('all_user_ids_list', 60, fn() => \App\Models\User::pluck('id'));
        foreach ($allUserIds as $uId) {
            \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $uId);
            \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $uId);
        }

        \App\Jobs\SendAssignmentNotificationJob::dispatch('assigned', (int)$id, Auth::id(), Auth::id());

        $this->bustConversationCache((int)$id);
        $this->bustAssignmentCaches();
        $this->dispatch('toast', type: 'success', message: 'Chat claimed successfully.');
    }

    public function unclaimConversation(int $id): void
    {
        if (! $this->isAdminUser()) {
            return; // UI hides this button for non-admins; silently ignore any direct calls
        }

        $conversation = Conversation::findOrFail($id);
        $conversation->assignedUsers()->detach(Auth::id());

        $firstAssigned = $conversation->assignedUsers()->first();
        $conversation->update([
            'claimed_by'      => $firstAssigned ? $firstAssigned->id : null,
            'visibility_mode' => $firstAssigned ? $conversation->visibility_mode : Conversation::VISIBILITY_SHARED,
        ]);

        \App\Jobs\SendAssignmentNotificationJob::dispatch('unassigned', $id, Auth::id(), Auth::id());

        $this->bustConversationCache($id);
        $this->bustAssignmentCaches();
        $this->dispatch('toast', type: 'success', message: 'Chat unclaimed successfully.');
    }

    public function closeConversation($id): void
    {
        $conversation = Conversation::findOrFail($id);
        $this->authorizeConversationAccess($conversation);
        $conversation->update(['status' => 'Closed']);

        try {
            app(\App\Services\NotificationService::class)->notifyChatClosed($conversation, Auth::id());
        } catch (\Exception $e) {
            Log::error('Chat closed notification failed', ['error' => $e->getMessage()]);
        }

        $this->bustConversationCache((int)$id);
        $this->bustStatusCaches();
        if ($this->activeConversationId === $id) {
            $this->activeConversationId = null;
        }
    }

    public function reopenConversation($id): void
    {
        $conversation = Conversation::findOrFail($id);
        $this->authorizeConversationAccess($conversation);
        $conversation->update(['status' => 'Open']);
        $this->bustConversationCache((int)$id);
        $this->bustStatusCaches();
    }

    /**
     * Assign a conversation to a user (Admin/Super Admin only) and set visibility mode.
     */
    public function assignConversation(int $conversationId, ?int $userId, string $visibilityMode = Conversation::VISIBILITY_PRIVATE): void
    {
        if (! $this->isAdminUser()) {
            return; // UI hides this control for non-admins; silently ignore any direct calls
        }

        if ($userId) {
            $conversation = Conversation::findOrFail($conversationId);
            $conversation->assignedUsers()->syncWithoutDetaching([$userId]);

            $updates = [
                'visibility_mode' => $visibilityMode ?: Conversation::VISIBILITY_PRIVATE,
            ];
            if (is_null($conversation->claimed_by) || $conversation->claimed_by === Auth::id()) {
                $updates['claimed_by'] = $userId;
            }
            $conversation->update($updates);

            // CRITICAL: Approve any unapproved messages in this conversation so the assigned member can read them!
            $conversation->messages()->where('is_approved_for_team', false)->update(['is_approved_for_team' => true]);

            // Bust all conversation, message, and metadata caches
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $conversationId);
            \Illuminate\Support\Facades\Cache::forget('conv_meta_' . $conversationId . '_admin');
            \Illuminate\Support\Facades\Cache::forget('conv_meta_' . $conversationId . '_agent');
            \Illuminate\Support\Facades\Cache::forget('conv_access_' . $userId . '_' . $conversationId);
            \Illuminate\Support\Facades\Cache::forget('conv_access_' . Auth::id() . '_' . $conversationId);
            \Illuminate\Support\Facades\Cache::forget('active_conv_' . $conversationId . '_' . $userId);
            \Illuminate\Support\Facades\Cache::forget('active_conv_' . $conversationId . '_' . Auth::id());

            // Invalidate caches across users so lists and counters update immediately
            $allUserIds = \Illuminate\Support\Facades\Cache::remember('all_user_ids_list', 60, fn() => \App\Models\User::pluck('id'));
            foreach ($allUserIds as $uId) {
                \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $uId);
                \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $uId);
            }

            \App\Jobs\SendAssignmentNotificationJob::dispatch('assigned', $conversationId, $userId, Auth::id());

            // Defer Pusher broadcast so it does not block the Livewire HTTP request/UI response!
            $latest = $conversation->latestMessage()->first();
            if ($latest) {
                defer(function () use ($latest) {
                    try {
                        event(new \App\Events\MessageReceived($latest));
                    } catch (\Throwable $e) {}
                });
            }

            $this->bustConversationCache($conversationId);
            $this->bustAssignmentCaches();
            $this->dispatch('toast', type: 'success', message: 'User assigned successfully.');
        }
    }

    public function removeAssignedUser(int $conversationId, int $userId): void
    {
        if (! $this->isAdminUser()) {
            return;
        }

        $conversation = Conversation::findOrFail($conversationId);
        $conversation->assignedUsers()->detach($userId);

        $firstAssigned = $conversation->assignedUsers()->first();
        $conversation->update([
            'claimed_by'      => $firstAssigned ? $firstAssigned->id : null,
            'visibility_mode' => $firstAssigned ? $conversation->visibility_mode : Conversation::VISIBILITY_SHARED,
        ]);

        \Illuminate\Support\Facades\Cache::forget('conv_access_' . $userId . '_' . $conversationId);
        \Illuminate\Support\Facades\Cache::forget('active_conv_' . $conversationId . '_' . $userId);

        $allUserIds = \Illuminate\Support\Facades\Cache::remember('all_user_ids_list', 60, fn() => \App\Models\User::pluck('id'));
        foreach ($allUserIds as $uId) {
            \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $uId);
            \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $uId);
        }

        \App\Jobs\SendAssignmentNotificationJob::dispatch('unassigned', $conversationId, $userId, Auth::id());

        $this->bustConversationCache($conversationId);
        $this->bustAssignmentCaches();
        $this->dispatch('toast', type: 'success', message: 'User removed from assignment.');
    }

    /**
     * Toggle visibility mode (Admin/Super Admin only).
     */
    public function setVisibilityMode(int $conversationId, string $mode): void
    {
        if (! $this->isAdminUser()) {
            return; // UI hides this control for non-admins; silently ignore any direct calls
        }

        if (! in_array($mode, [Conversation::VISIBILITY_PRIVATE, Conversation::VISIBILITY_SHARED])) {
            throw new \InvalidArgumentException('Invalid visibility mode.');
        }

        Conversation::findOrFail($conversationId)->update(['visibility_mode' => $mode]);
        $this->bustConversationCache($conversationId);
    }

    public function setStatusFilter(string $status): void
    {
        $this->statusFilter         = $status;
        $this->search               = '';

        // If an active conversation is open, check if it fits the new status filter.
        // If not, clear activeConversationId so the UI doesn't show a mismatched chat.
        if ($this->activeConversationId) {
            $conv = Conversation::find($this->activeConversationId);
            if ($conv) {
                $matches = match($status) {
                    'all', 'All'              => true,
                    'Unread'                  => $conv->unread_count > 0,
                    'favourites', 'favorites' => (bool)$conv->is_favourite,
                    'groups'                  => (bool)$conv->is_group,
                    'Open'                    => $conv->status === 'Open',
                    'Closed'                  => $conv->status === 'Closed',
                    'tagged'                  => $conv->assignedUsers()->where('users.id', Auth::id())->exists(),
                    default                   => true,
                };
                if (!$matches) {
                    $this->activeConversationId = null;
                }
            } else {
                $this->activeConversationId = null;
            }
        }
    }

    public function setAssignmentFilter(string $filter): void
    {
        // Team members can only filter within their assigned conversations.
        // They cannot access 'all', 'assigned', or 'unassigned' — those are admin-only.
        $allowedFilters = $this->isAdminUser()
            ? ['all', 'mine', 'assigned', 'unassigned', 'mentions']
            : ['mine'];   // team members only have one meaningful filter

        if (in_array($filter, $allowedFilters)) {
            $this->assignmentFilter     = $filter;
            $this->activeConversationId = null;
        }
    }

    public function addTag($id, ?string $newTag = null, bool $isConversation = false): void
    {
        $tag = trim($newTag ?? $this->tagName);
        if (empty($tag)) {
            $this->validate(['tagName' => 'required|string|max:30']);
            $tag = trim($this->tagName);
        }
        if (empty($tag) || mb_strlen($tag) > 30) {
            return;
        }

        if ($isConversation) {
            $conversation = Conversation::find($id);
            if ($conversation) {
                $tags = is_array($conversation->tags) ? $conversation->tags : [];
                if (! in_array($tag, $tags, true)) {
                    $tags[] = $tag;
                    $conversation->update(['tags' => array_values($tags)]);
                }
                $contact = $conversation->contact ?? ($conversation->contact_id ? Contact::find($conversation->contact_id) : null);
                if ($contact) {
                    $cTags = is_array($contact->tags) ? $contact->tags : [];
                    if (! in_array($tag, $cTags, true)) {
                        $cTags[] = $tag;
                        $contact->update(['tags' => array_values($cTags)]);
                    }
                }
            }
        } else {
            $contact = Contact::find($id);
            if ($contact) {
                $tags = is_array($contact->tags) ? $contact->tags : [];
                if (! in_array($tag, $tags, true)) {
                    $tags[] = $tag;
                    $contact->update(['tags' => array_values($tags)]);
                }
                // Sync all conversations associated with this contact
                Conversation::where('contact_id', $contact->id)->get()->each(function ($conv) use ($tag) {
                    $cTags = is_array($conv->tags) ? $conv->tags : [];
                    if (! in_array($tag, $cTags, true)) {
                        $cTags[] = $tag;
                        $conv->update(['tags' => array_values($cTags)]);
                    }
                });
                if ($this->activeConversationId) {
                    $conv = Conversation::find($this->activeConversationId);
                    if ($conv) {
                        $cTags = is_array($conv->tags) ? $conv->tags : [];
                        if (! in_array($tag, $cTags, true)) {
                            $cTags[] = $tag;
                            $conv->update(['tags' => array_values($cTags)]);
                        }
                    }
                }
            } else {
                $conversation = Conversation::find($id);
                if ($conversation) {
                    $tags = is_array($conversation->tags) ? $conversation->tags : [];
                    if (! in_array($tag, $tags, true)) {
                        $tags[] = $tag;
                        $conversation->update(['tags' => array_values($tags)]);
                    }
                    $contact = $conversation->contact ?? ($conversation->contact_id ? Contact::find($conversation->contact_id) : null);
                    if ($contact) {
                        $cTags = is_array($contact->tags) ? $contact->tags : [];
                        if (! in_array($tag, $cTags, true)) {
                            $cTags[] = $tag;
                            $contact->update(['tags' => array_values($cTags)]);
                        }
                    }
                }
            }
        }
        $this->tagName = '';

        $this->bustAllInboxCachesForCurrentUser();
        $this->_refreshTick++;
    }

    public function removeTag($id, $tag, bool $isConversation = false): void
    {
        if ($isConversation) {
            $conversation = Conversation::find($id);
            if ($conversation) {
                $tags = array_values(array_filter(is_array($conversation->tags) ? $conversation->tags : [], fn($t) => $t !== $tag));
                $conversation->update(['tags' => $tags]);
                $contact = $conversation->contact ?? ($conversation->contact_id ? Contact::find($conversation->contact_id) : null);
                if ($contact) {
                    $cTags = array_values(array_filter(is_array($contact->tags) ? $contact->tags : [], fn($t) => $t !== $tag));
                    $contact->update(['tags' => $cTags]);
                }
            }
        } else {
            $contact = Contact::find($id);
            if ($contact) {
                $tags = array_values(array_filter(is_array($contact->tags) ? $contact->tags : [], fn($t) => $t !== $tag));
                $contact->update(['tags' => $tags]);
                // Sync all conversations associated with this contact
                Conversation::where('contact_id', $contact->id)->get()->each(function ($conv) use ($tag) {
                    if (is_array($conv->tags)) {
                        $cTags = array_values(array_filter($conv->tags, fn($t) => $t !== $tag));
                        $conv->update(['tags' => $cTags]);
                    }
                });
            }
            if ($this->activeConversationId) {
                $conv = Conversation::find($this->activeConversationId);
                if ($conv && is_array($conv->tags)) {
                    $cTags = array_values(array_filter($conv->tags, fn($t) => $t !== $tag));
                    $conv->update(['tags' => $cTags]);
                }
            }
        }

        $this->bustAllInboxCachesForCurrentUser();
        $this->_refreshTick++;
    }

    public function testApiConnection(WhatsAppService $waService)
    {
        $result = $waService->checkConnection();
        $this->connectionStatus = $result['success']
            ? '✅ Connected! Using Phone ID: ' . ($waService->phoneId ?: 'None')
            : '❌ Connection Failed: ' . ($result['data']['error']['message'] ?? 'Unknown Error');
    }

    /* ─────────────────────────────────────────────────────────────
     |  Private helpers
     |──────────────────────────────────────────────────────────── */

    /**
     * Abort with 403 if the current user cannot access the given conversation.
     * Used as a backend guard inside Livewire actions.
     */
    /**
     * Return the correct WhatsApp recipient string for a conversation.
     * For group conversations this is the group JID (e.g. "120363…@g.us").
     * For individual conversations this is the contact's phone number.
     *
     * @throws \RuntimeException if the recipient cannot be determined.
     */
    private function resolveRecipient(\App\Models\Conversation $conversation): string
    {
        if ($conversation->is_group) {
            $jid = $conversation->group_jid;
            if (! $jid) {
                throw new \RuntimeException(
                    "Group conversation #{$conversation->id} has no group_jid set — cannot send message."
                );
            }
            return $jid;
        }

        $phone = $conversation->contact?->phone;
        if (! $phone) {
            throw new \RuntimeException(
                "Conversation #{$conversation->id} has no contact or phone number — cannot send message."
            );
        }
        return $phone;
    }

    private function authorizeConversationAccess(Conversation $conversation): void
    {
        if (! $conversation->isAccessibleBy(Auth::user())) {
            $this->dispatch('notify-error', message: 'You do not have access to this conversation.');
            throw new \Illuminate\Auth\Access\AuthorizationException(
                'You do not have access to this conversation.'
            );
        }
    }

    /**
     * Returns true if the current user is an Admin or Super Admin.
     * Used to gate all assignment-related actions — non-admins are silently ignored
     * because the UI never renders assignment controls for them.
     */
    private function isAdminUser(): bool
    {
        $user = Auth::user();
        return $user && ($user->hasRole('Super Admin') || $user->hasRole('Admin'));
    }

    private function isSuperAdminUser(): bool
    {
        $user = Auth::user();
        return $user && $user->hasRole('Super Admin');
    }

    private function mimeToWaType(string $mime, string $origName = ''): string
    {
        $mimeLower = strtolower(explode(';', $mime)[0]);
        $origLower = strtolower($origName);

        if (
            str_starts_with($origLower, 'voice-') ||
            str_starts_with($origLower, 'recording-') ||
            str_ends_with($origLower, '.ogg') ||
            str_ends_with($origLower, '.opus') ||
            str_ends_with($origLower, '.mp3') ||
            str_ends_with($origLower, '.wav') ||
            str_ends_with($origLower, '.m4a') ||
            str_ends_with($origLower, '.aac') ||
            str_starts_with($mimeLower, 'audio/') ||
            (str_contains($mimeLower, 'webm') && (str_contains($origLower, 'voice') || str_contains($origLower, 'audio') || str_contains($origLower, 'recording')))
        ) {
            return 'audio';
        }

        if (str_starts_with($mimeLower, 'image/')) return 'image';
        if (str_starts_with($mimeLower, 'video/')) return 'video';
        if (str_starts_with($mimeLower, 'audio/')) return 'audio';

        return 'document';
    }

    /* ─────────────────────────────────────────────────────────────
     |  Render
     |──────────────────────────────────────────────────────────── */
    public function updatedChatSearchStartDate()
    {
        $this->dispatch('scroll-to-search');
    }

    public function toggleStarMessage($messageId)
    {
        $message = Message::find($messageId);
        if ($message) {
            $message->is_starred = !$message->is_starred;
            $message->save();

            $convId = $message->conversation_id;
            $userId = auth()->id() ?: \Illuminate\Support\Facades\Auth::id();

            if ($convId) {
                $this->bustConversationCache($convId);
                $this->bustConvMetaCache($convId);
                \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $convId);
                foreach ([30, 60, 90, 120] as $cnt) {
                    \Illuminate\Support\Facades\Cache::forget('msgs_' . $userId . '_conv_' . $convId . '_count_' . $cnt);
                }
                $messagesCacheKey = 'msgs_' . $userId . '_conv_' . $convId . '_count_' . $this->messagesCount;
                if ($this->filterStartDate) $messagesCacheKey .= '_start_' . $this->filterStartDate;
                if ($this->filterEndDate)   $messagesCacheKey .= '_end_' . $this->filterEndDate;
                \Illuminate\Support\Facades\Cache::forget($messagesCacheKey);
            }

            $this->bustAllInboxCachesForCurrentUser();
            $this->_refreshTick++;

            $label = $message->is_starred ? 'Message added to favourites' : 'Message removed from favourites';
            $this->dispatch('toast', type: 'success', message: $label);
            $this->dispatch('chat-list-updated');
        }
    }

    public function switchLeftSidebar($view)
    {
        $this->leftSidebarView = $view;
    }

    public function openStarredMessage(int $messageId): void
    {
        $message = \App\Models\Message::find($messageId);
        if (!$message) return;

        $convId = $message->conversation_id;
        $conversation = \App\Models\Conversation::find($convId);
        if (!$conversation) return;

        // If filtering by a specific phone and conversation belongs to another phone, align the filter
        if ($this->activePhoneFilter && $this->activePhoneFilter !== 'all' && $conversation->connected_phone !== $this->activePhoneFilter) {
            $this->activePhoneFilter = $conversation->connected_phone;
            session(['active_connected_phone' => $this->activePhoneFilter]);
        }

        if ($this->activeConversationId !== $convId) {
            $this->selectConversation($convId);
        }

        $this->loadMessageForSearchJump($messageId);
        $this->dispatch('jump-to-message', id: $messageId);
    }

    public function unstarAllMessages(): void
    {
        \App\Models\Message::where('is_starred', true)->update(['is_starred' => false]);
        $this->bustAllInboxCachesForCurrentUser();
        $this->_refreshTick++;
        $this->dispatch('toast', type: 'info', message: 'All starred messages unstarred');
        $this->dispatch('chat-list-updated');
    }

    public function render()
    {
        $this->isDeviceConnected = $this->isWhatsAppConnected(false);
        $user = Auth::user();



        // ── WhatsApp "Channel" contacts to exclude everywhere ─────
        // Previously this was a `whereDoesntHave('contact', ... LIKE '120363%')`
        // correlated NOT EXISTS subquery, run up to 3x per render. On larger
        // tables that's a very expensive pattern. Resolve it once to a small
        // list of IDs (cached briefly) and use a plain whereNotIn instead.
        $channelContactIds = \Illuminate\Support\Facades\Cache::remember(
            'inbox_channel_contact_ids',
            300,
            fn() => \App\Models\Contact::where('phone', 'like', '120363%')->pluck('id')->all()
        );
        $excludeChannels = function ($q) use ($channelContactIds) {
            if (! empty($channelContactIds)) {
                $q->whereNotIn('contact_id', $channelContactIds);
            }
        };

        $connectedPhones = \App\Models\WhatsAppDevice::where('status', 'connected')
            ->whereNotNull('phone_number')
            ->pluck('phone_number')
            ->filter()
            ->values()
            ->all();

        $primaryPhone = \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE');
        if ($primaryPhone && !in_array($primaryPhone, $connectedPhones)) {
            $connectedPhones[] = $primaryPhone;
        }

        $defaultPhone = $primaryPhone ?: (!empty($connectedPhones) ? $connectedPhones[0] : null);
        if ($defaultPhone) {
            \Illuminate\Support\Facades\Cache::remember('inbox_null_phone_checked_' . md5((string) $defaultPhone), 120, function () use ($defaultPhone) {
                if (\App\Models\Conversation::whereNull('connected_phone')->exists()) {
                    \App\Models\Conversation::whereNull('connected_phone')->update(['connected_phone' => $defaultPhone]);
                }
                return true;
            });
        }

        $filterPhone = $this->activePhoneFilter;
        if (empty($filterPhone) && count($connectedPhones) === 1) {
            $filterPhone = $connectedPhones[0];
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

        // ── Assignment scope — used by BOTH the row list and the badge
        // counts below, so "X open" always matches what's actually shown.
        $assignmentFilter = $this->assignmentFilter;
        $applyAssignmentFilter = function ($q) use ($assignmentFilter, $user) {
            match ($assignmentFilter) {
                'mine'       => $q->where(
                    fn($sub) =>
                    $sub->where('claimed_by', $user->id)
                        ->orWhereHas('assignedUsers', fn($s) => $s->where('users.id', $user->id))
                ),
                'assigned'   => $q->where(
                    fn($sub) =>
                    $sub->whereNotNull('claimed_by')
                        ->orWhereHas('assignedUsers')
                ),
                'unassigned' => $q->whereNull('claimed_by')
                    ->whereDoesntHave('assignedUsers'),
                'mentions'   => $q->whereHas('messages', fn($m) => 
                    $m->where('is_internal', true)
                      ->where('body', 'like', '%@' . $user->name . '%')
                ),
                default      => null,  // 'all' — no extra clause
            };
        };

        // ── Build conversation list with access control ──────────
        $conversationsQuery = Conversation::select([
            'id',
            'contact_id',
            'connected_phone',
            'status',
            'claimed_by',
            'unread_count',
            'visibility_mode',
            'is_group',
            'avatar_url',
            'group_jid',
            'group_name',
            'tags',
            'is_pinned',
            'is_favourite',
            'last_message_at',
            'created_at',
            'updated_at',
        ])
            ->with([
                'contact:id,name,phone,avatar_url,tags',
                'latestMessage' => function ($q) use ($user) {
                    $q->select('messages.id', 'messages.conversation_id', 'messages.body', 'messages.type', 'messages.sender_id', 'messages.is_internal', 'messages.created_at', 'messages.group_sender_name', 'messages.group_sender_phone', 'messages.meta_json', 'messages.is_approved_for_team');
                    if (!\App\Models\Conversation::isSuperAdmin($user)) {
                        $showNewToTeam = \App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false';
                        $q->where(function ($sub) use ($user, $showNewToTeam) {
                            if ($showNewToTeam) {
                                $sub->where('messages.is_approved_for_team', true);
                            }
                            $sub->orWhereExists(function ($cQ) use ($user) {
                                $cQ->select(\Illuminate\Support\Facades\DB::raw(1))
                                    ->from('conversations')
                                    ->whereColumn('conversations.id', 'messages.conversation_id')
                                    ->where(function ($assignedQ) use ($user) {
                                        $assignedQ->where('conversations.claimed_by', $user->id)
                                            ->orWhereExists(function ($auQ) use ($user) {
                                                $auQ->select(\Illuminate\Support\Facades\DB::raw(1))
                                                    ->from('conversation_user')
                                                    ->whereColumn('conversation_user.conversation_id', 'conversations.id')
                                                    ->where('conversation_user.user_id', $user->id);
                                            })
                                            ->orWhereExists(function ($tQ) use ($user) {
                                                $tQ->select(\Illuminate\Support\Facades\DB::raw(1))
                                                    ->from('tickets')
                                                    ->whereColumn('tickets.conversation_id', 'conversations.id')
                                                    ->where('tickets.assigned_to', $user->id)
                                                    ->whereIn('tickets.status', ['open', 'in_progress', 'pending']);
                                            });
                                    });
                            });
                        });
                    }
                },
                'claimedBy:id,name',
                'assignedUsers:id,name',
                'tickets' => fn($q) => $q->select('id', 'conversation_id', 'ticket_number', 'priority', 'status', 'assigned_to', 'subject')->orderByDesc('created_at'),
                'tasks'   => fn($q) => $q->select('id', 'conversation_id', 'title', 'priority', 'status', 'type', 'assigned_to', 'due_at')->orderBy('due_at')->orderByDesc('created_at'),
            ])
            ->withCount([
                'messages as unapproved_count' => function ($q) {
                    $q->where('messages.is_approved_for_team', false);
                }
            ])
            ->visibleTo($user)          // ← DB-level access scope
            ->where(function ($q) {
                $q->whereHas('messages');
                if ($this->activeConversationId) {
                    $q->orWhere('id', $this->activeConversationId);
                }
            })
            ->tap($excludeChannels)     // Exclude WhatsApp Channels
            ->tap($applyConnectedPhoneFilter) // Scope to connected phone
            ->orderByDesc('is_pinned')
            ->orderByRaw('COALESCE(conversations.last_message_at, conversations.created_at) DESC');

        // Status filter — 'tagged' shows conversations assigned to the current user
        // (via conversation_user pivot), regardless of Open/Closed status.
        if ($this->statusFilter === 'tagged') {
            $conversationsQuery->whereHas('assignedUsers', fn($q) => $q->where('users.id', $user->id));
        } elseif ($this->statusFilter === 'Unread') {
            // Filter for unread conversations, but preserve the currently active chat so opening it does not boot it out
            $conversationsQuery->where(function ($uq) {
                $uq->where('unread_count', '>', 0);
                if ($this->activeConversationId) {
                    $uq->orWhere('conversations.id', $this->activeConversationId);
                }
            });
            $conversationsQuery->tap($applyAssignmentFilter);
        } elseif ($this->statusFilter === 'favourites' || $this->statusFilter === 'favorites') {
            // Filter for favourite conversations
            $conversationsQuery->where('is_favourite', true);
            $conversationsQuery->tap($applyAssignmentFilter);
        } elseif ($this->statusFilter === 'groups') {
            // Filter for WhatsApp group conversations
            $conversationsQuery->where('is_group', true);
            $conversationsQuery->tap($applyAssignmentFilter);
        } else {
            if ($this->statusFilter !== 'all' && $this->statusFilter !== 'All') {
                $conversationsQuery->where('status', $this->statusFilter);
            }
            // Assignment filter
            $conversationsQuery->tap($applyAssignmentFilter);
        }

        // Contact / group / tag search
        if (trim($this->search) !== '') {
            $term = '%' . $this->search . '%';
            $conversationsQuery->where(function ($q) use ($term) {
                // Individual conversations: match by contact name, phone, or contact tags
                $q->whereHas(
                    'contact',
                    fn($sub) =>
                    $sub->where('name',  'like', $term)
                        ->orWhere('phone', 'like', $term)
                        ->orWhere('tags', 'like', $term)
                )
                    // Group conversations or direct tags: match by group name, JID, or conversation tags
                    ->orWhere('group_name', 'like', $term)
                    ->orWhere('group_jid',  'like', $term)
                    ->orWhere('tags', 'like', $term);
            });
        }

        // Ensure this exists at the top of your render method
        $contactsSyncVersion = \Illuminate\Support\Facades\Cache::get('contacts_sync_version_' . $user->id, 0);

        // Ensure the cache key includes the version and active connected phone
        $phoneKey = $this->activePhoneFilter ?: 'all';
        $cacheKey = 'conv_list_' . $user->id . '_' . $this->statusFilter . '_' . $this->assignmentFilter . '_' . md5($this->search) . '_p_' . $phoneKey . '_v' . $contactsSyncVersion . '_count_' . $this->conversationsCount;

        $conversations = \Illuminate\Support\Facades\Cache::remember($cacheKey, 15, function () use ($conversationsQuery) {
            $convs = $conversationsQuery->limit($this->conversationsCount)->get();
            // Auto-resolve missing avatars and group names for displayed conversations in background
            foreach ($convs as $c) {
                if ($c->is_group && (empty($c->avatar_url) || \App\Models\Conversation::isPlaceholderGroupName($c->group_name, $c->group_jid)) && $c->group_jid) {
                    $grpLock = 'av_res_grp_' . $c->id;
                    if (!\Illuminate\Support\Facades\Cache::has($grpLock)) {
                        \Illuminate\Support\Facades\Cache::put($grpLock, true, 300);
                        \App\Jobs\ResolveGroupAvatarJob::dispatch($c->id, $c->group_jid);
                    }
                } elseif (!$c->is_group && $c->contact && (empty($c->contact->avatar_url) || str_contains($c->contact->avatar_url, 'pps.whatsapp.net'))) {
                    $cntLock = 'av_res_cnt_' . $c->contact->id;
                    if (!\Illuminate\Support\Facades\Cache::has($cntLock)) {
                        \Illuminate\Support\Facades\Cache::put($cntLock, true, 600);
                        \App\Jobs\ResolveContactNameJob::dispatch($c->contact->id, $c->contact->phone);
                    }
                }
            }
            return $convs;
        });

        // ── Active conversation (access-controlled) ───────────────
        $activeConversation = null;
        $messages           = collect();

        // If no conversation is active and device is disconnected, preview the first
        // available conversation so the background inbox displays a realistic, faded chat interface.
        $targetConvId = $this->activeConversationId;
        if (! $targetConvId && ! $this->isDeviceConnected && $conversations->isNotEmpty()) {
            $targetConvId = $conversations->first()->id;
        }

        if ($targetConvId) {
            // Cache the active conversation for 5s — it's loaded on every render()
            // triggered by polls, real-time events, and message sends. Conversation
            // metadata (contact name, assigned user, visibility) rarely changes
            // mid-session; 5s staleness is imperceptible.
            $convCacheKey       = 'active_conv_' . $targetConvId . '_' . $user->id;
            $activeConversation = \Illuminate\Support\Facades\Cache::remember($convCacheKey, 5, function () use ($targetConvId) {
                return Conversation::select([
                    'id',
                    'contact_id',
                    'connected_phone',
                    'status',
                    'claimed_by',
                    'unread_count',
                    'visibility_mode',
                    'is_group',
                    'avatar_url',
                    'group_jid',
                    'group_name',
                    'tags',
                    'is_pinned',
            'is_favourite',
                    'created_at',
                    'updated_at',
                ])
                    ->with([
                        'contact:id,name,phone,avatar_url,tags',
                        'claimedBy:id,name',
                        'assignedUsers:id,name',
                        'tickets' => fn($q) => $q->with('assignedUser:id,name')->orderByDesc('created_at'),
                        'tasks'   => fn($q) => $q->with('assignedUser:id,name')->orderBy('due_at', 'asc')->orderByDesc('created_at'),
                    ])
                    ->find($targetConvId);
            });

            // Guard: silently clear if the user lost access or phone mismatch.
            $isAccessible = $activeConversation && $activeConversation->isAccessibleBy($user);

            if ($activeConversation) {
                if (empty($connectedPhones)) {
                    $isAccessible = false;
                } else {
                    $activeConvDigits = preg_replace('/\D/', '', (string)$activeConversation->connected_phone);
                    $filterPhoneDigits = preg_replace('/\D/', '', (string)$filterPhone);
                    $connectedPhoneDigits = array_map(fn($p) => preg_replace('/\D/', '', (string)$p), $connectedPhones);

                    $phoneMatches = ($filterPhone && $filterPhone !== 'all')
                        ? ($activeConvDigits === $filterPhoneDigits)
                        : in_array($activeConvDigits, $connectedPhoneDigits);
                    if (!$phoneMatches) {
                        $isAccessible = false;
                    }
                }
            }

            if (! $isAccessible) {
                \Illuminate\Support\Facades\Cache::forget($convCacheKey);
                if ($this->activeConversationId == $targetConvId) {
                    $this->activeConversationId = null;
                }
                $activeConversation         = null;
            } else {
                if ($this->isDeviceConnected && $this->activeConversationId) {
                    // Run as a queued job so it doesn't block the chat from rendering
                    \Illuminate\Support\Facades\Cache::remember('mark_viewed_' . $this->activeConversationId . '_' . Auth::id(), 10, function () use ($activeConversation) {
                        $this->markMessagesAsViewed($this->activeConversationId, $activeConversation);
                        return true;
                    });
                }

                // Guard: future dates are invalid for chat message history filtering
                $todayDate = now()->toDateString();
                if ($this->filterStartDate && $this->filterStartDate > $todayDate) {
                    $this->filterStartDate = null;
                }
                if ($this->filterEndDate && $this->filterEndDate > $todayDate) {
                    $this->filterEndDate = $todayDate;
                }

                if ($this->filterStartDate) {
                    $firstFiltered = Message::where('conversation_id', $targetConvId)
                        ->where('created_at', '>=', $this->filterStartDate . ' 00:00:00')
                        ->orderBy('created_at')
                        ->orderBy('id')
                        ->first(['id']);

                    if ($firstFiltered) {
                        $countFromTarget = Message::where('conversation_id', $targetConvId)
                            ->where('id', '>=', $firstFiltered->id)
                            ->count();
                        if ($this->messagesCount < $countFromTarget + 20) {
                            $this->messagesCount = max($this->messagesCount, $countFromTarget + 20);
                        }
                    }
                }

                $isAssignedToUser = $activeConversation ? $activeConversation->isAssignedTo($user) : false;
                if ($isAssignedToUser) {
                    Message::where('conversation_id', $targetConvId)
                        ->where('is_approved_for_team', false)
                        ->update(['is_approved_for_team' => true]);
                }

                // If any placeholder messages were previously set, clean them back to empty (cached per conv)
                if ($activeConversation && !$activeConversation->is_group) {
                    \Illuminate\Support\Facades\Cache::remember('inbox_legacy_clean_' . $targetConvId, 300, function () use ($targetConvId) {
                        $hasPlaceholders = Message::where('conversation_id', $targetConvId)
                            ->where('body', 'like', '📋 [%')
                            ->exists();

                        if ($hasPlaceholders) {
                            Message::where('conversation_id', $targetConvId)
                                ->where('body', 'like', '📋 [%')
                                ->update([
                                    'body' => '',
                                    'type' => 'text',
                                ]);
                            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $targetConvId);
                        }
                        return true;
                    });
                }

                // Per-user cache key: avoids sharing messages between different users
                // who may have different visibility and to prevent cross-user staleness.
                $showNewMessagesToTeam = \App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false';

                if ($this->chatSearchStartDate) {
                    $countAfterDate = Message::where('conversation_id', $targetConvId)
                        ->when(!$showNewMessagesToTeam && !$this->isSuperAdminUser() && !$isAssignedToUser, function ($q) {
                            $q->where('is_approved_for_team', true);
                        })
                        ->where('created_at', '>=', $this->chatSearchStartDate . ' 00:00:00')
                        ->count();
                    if ($countAfterDate > $this->messagesCount) {
                        $this->messagesCount = $countAfterDate + 10;
                    }
                }

                $messagesCacheKey = 'msgs_' . Auth::id() . '_conv_' . $targetConvId . '_count_' . $this->messagesCount;
                if ($this->filterStartDate) $messagesCacheKey .= '_start_' . $this->filterStartDate;
                if ($this->filterEndDate)   $messagesCacheKey .= '_end_' . $this->filterEndDate;

                $messages = \Illuminate\Support\Facades\Cache::remember(
                    $messagesCacheKey,
                    1,
                   fn() => Message::with([
                        'sender:id,name,deleted_at',
                        'sender.roles:id,name',
                        'firstViewedBy:id,name,deleted_at',
                        'quotedMessage:id,conversation_id,type,body,sender_id,group_sender_name',
                        'quotedMessage.sender:id,name,deleted_at',
                        'ticket',
                    ])
                        ->select([
                            'id',
                            'conversation_id',
                            'sender_id',
                            'body',
                            'type',
                            'is_internal',
                            'whatsapp_id',
                            'media_id',
                            'media_url',
                            'meta_json',
                            'status',
                            'first_viewed_by',
                            'created_at',
                            'group_sender_phone',
                            'group_sender_name',
                            'quoted_message_id',   // ← the missing column
                            'is_pinned',
                            'is_approved_for_team',
                            'is_starred',
                        ])
                        ->where('conversation_id', $targetConvId)
                        ->when(!$showNewMessagesToTeam && !$this->isSuperAdminUser() && !$isAssignedToUser, function ($q) {
                            $q->where('is_approved_for_team', true);
                        })
                        ->orderByDesc('created_at')
                        ->orderByDesc('id')
                        ->take($this->messagesCount)
                        ->get()
                        ->reverse()
                        ->values()
                );
            }

            if ($this->isDeviceConnected) {
                $currentLastId = $messages->last()?->id;
                if ($currentLastId !== $this->lastMessageId) {
                    if ($this->chatSearchStartDate) {
                        $this->dispatch('scroll-to-search');
                    } elseif ($this->highlightMessageId) {
                        // Don't scroll to bottom — let the frontend scroll to the highlighted message
                        $this->dispatch('scroll-to-message', id: $this->highlightMessageId);
                        $this->highlightMessageId = null; // consume it — only scroll once
                    } else {
                        $this->dispatch('scroll-to-bottom');
                    }
                    $this->lastMessageId = $currentLastId;
                }
            }
        }

        // ── Stats scoped by visibility ────────────────────────────
        // Cached briefly — these are just badge counts, a few seconds of
        // staleness is imperceptible but saves 2 COUNT queries on every click.
        $phoneKey = $this->activePhoneFilter ?: 'all';
        $statsCacheKey = 'inbox_stats_' . $user->id . '_' . $this->assignmentFilter . '_p_' . $phoneKey . '_v' . $contactsSyncVersion;
        // 30s is fine — badge counts (Open/Closed tabs) don't need sub-second freshness.
        // Inside render() in Inbox.php
        $stats = \Illuminate\Support\Facades\Cache::remember($statsCacheKey, 30, function () use ($user, $excludeChannels, $applyAssignmentFilter, $applyConnectedPhoneFilter) {
            return [
                'all'        => Conversation::visibleTo($user)->whereHas('messages')->tap($excludeChannels)->tap($applyConnectedPhoneFilter)->tap($applyAssignmentFilter)->count(),
                'open'       => Conversation::visibleTo($user)->whereHas('messages')->tap($excludeChannels)->tap($applyConnectedPhoneFilter)->tap($applyAssignmentFilter)->where('status', 'Open')->count(),
                'unread'     => Conversation::visibleTo($user)->whereHas('messages')->tap($excludeChannels)->tap($applyConnectedPhoneFilter)->tap($applyAssignmentFilter)->where('unread_count', '>', 0)->count(),
                'favourites' => Conversation::visibleTo($user)->whereHas('messages')->tap($excludeChannels)->tap($applyConnectedPhoneFilter)->tap($applyAssignmentFilter)->where('is_favourite', true)->count(),
                'groups'     => Conversation::visibleTo($user)->whereHas('messages')->tap($excludeChannels)->tap($applyConnectedPhoneFilter)->tap($applyAssignmentFilter)->where('is_group', true)->count(),
                'closed'     => Conversation::visibleTo($user)->whereHas('messages')->tap($excludeChannels)->tap($applyConnectedPhoneFilter)->tap($applyAssignmentFilter)->where('status', 'Closed')->count(),
                'tagged'     => Conversation::visibleTo($user)->whereHas('messages')->tap($excludeChannels)->tap($applyConnectedPhoneFilter)->whereHas('assignedUsers', fn($q) => $q->where('users.id', $user->id))->count(),
            ];
        });

        // Load agents list for everyone — admins use it to tag/assign, team members see who is tagged
        $isAdmin = $this->isAdminUser();
        $agents  = \Illuminate\Support\Facades\Cache::remember('inbox_agents_list', 60, fn() => \App\Models\User::whereDoesntHave('roles', fn($q) => $q->where('name', 'Super Admin'))->get());

        // ── Sanitize all user-supplied text before rendering ─────────
        $clean = fn(?string $s): string => $s === null ? '' : (mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'UTF-8'));

        foreach ($messages as $msg) {
            $msg->setAttribute('body', $clean($msg->getRawOriginal('body')));
            // Sanitize group sender fields
            $msg->setAttribute('group_sender_name',  $clean($msg->getRawOriginal('group_sender_name')));
            $msg->setAttribute('group_sender_phone', $clean($msg->getRawOriginal('group_sender_phone')));
        }

        foreach ($conversations as $conv) {
            if ($conv->contact) {
                $conv->contact->setAttribute('name',  $clean($conv->contact->getRawOriginal('name')));
                $conv->contact->setAttribute('phone', $clean($conv->contact->getRawOriginal('phone')));
            }
            if ($conv->latestMessage) {
                $conv->latestMessage->setAttribute('body', $clean($conv->latestMessage->getRawOriginal('body')));
                // FIX: sanitize group sender fields but preserve null so blade null-checks work correctly.
                // $clean() converts null → '' (empty string) which breaks @elseif($conv->latestMessage->group_sender_name)
                $rawSenderName  = $conv->latestMessage->getRawOriginal('group_sender_name');
                $rawSenderPhone = $conv->latestMessage->getRawOriginal('group_sender_phone');
                if ($rawSenderName !== null) {
                    $conv->latestMessage->setAttribute('group_sender_name', $clean($rawSenderName) ?: null);
                }
                if ($rawSenderPhone !== null) {
                    $conv->latestMessage->setAttribute('group_sender_phone', $clean($rawSenderPhone) ?: null);
                }
            }
            // Sanitize group fields (preserve null so blade null/empty checks work)
            $rawGrpName = $conv->getRawOriginal('group_name');
            if ($rawGrpName !== null) {
                $conv->setAttribute('group_name', $clean($rawGrpName) ?: null);
            }
        }

        if ($activeConversation?->contact) {
            $activeConversation->contact->setAttribute('name',  $clean($activeConversation->contact->getRawOriginal('name')));
            $activeConversation->contact->setAttribute('phone', $clean($activeConversation->contact->getRawOriginal('phone')));
        }
        if ($activeConversation) {
            $rawActGrp = $activeConversation->getRawOriginal('group_name');
            if ($rawActGrp !== null) {
                $activeConversation->setAttribute('group_name', $clean($rawActGrp) ?: null);
            }
        }

        $mediaShares = collect();
        $mediaShareCounts = [];

        if ($activeConversation && $this->showMediaHistory) {
            $mediaShareService = app(MediaShareService::class);
            $filterType = $this->mediaHistoryFilter !== 'all' ? $this->mediaHistoryFilter : null;
            $mediaShares = $mediaShareService->getSharesForConversation($activeConversation, $filterType, 30);
            // Counts per type for the filter tabs
            foreach (['image', 'video', 'audio', 'document'] as $t) {
                $mediaShareCounts[$t] = \App\Models\MediaShare::where('conversation_id', $activeConversation->id)
                    ->where('media_type', $t)->where('is_deleted', false)->count();
            }
        }

        // Also pass accessible conversations for the forward-to selector.
        // Use a SEPARATE query (no status/search/assignment filters) so the modal
        // always shows all conversations the user can access, not just the currently
        // filtered subset visible in the sidebar.
        // Only run this (extra) query when the forward modal is actually open —
        // it was previously running on every single render (e.g. when just
        // toggling the profile sidebar or internal-note flag).
        $isForwardOrShareOpen = $this->showBulkShareModal || $this->showForwardModal;

        $forwardPhoneFilter = $this->forwardFromPhone
            ?: (($this->activePhoneFilter && $this->activePhoneFilter !== 'all') ? $this->activePhoneFilter : null);
        $forwardPhoneDigits = $forwardPhoneFilter ? preg_replace('/\D/', '', (string) $forwardPhoneFilter) : null;

        $forwardableConversations = $isForwardOrShareOpen
            ? Conversation::with(['contact'])
            ->whereHas('messages')
            ->visibleTo($user)
            ->when($forwardPhoneDigits, function ($q) use ($forwardPhoneDigits) {
                $q->whereRaw("REPLACE(REPLACE(connected_phone, '+', ''), ' ', '') = ?", [$forwardPhoneDigits]);
            }, fn($q) => $q->tap($applyConnectedPhoneFilter))
            ->where('id', '!=', $this->activeConversationId ?? 0)
            ->when($this->forwardSearch, function($q) {
                $term = '%' . $this->forwardSearch . '%';
                $q->where(function($sq) use ($term) {
                    $sq->whereHas('contact', function($q2) use ($term) {
                        $q2->where('name', 'like', $term)
                           ->orWhere('phone', 'like', $term);
                    })
                    ->orWhere('group_name', 'like', $term)
                    ->orWhere('group_jid', 'like', $term);
                });
            })
            ->orderByRaw('COALESCE(conversations.last_message_at, conversations.created_at) DESC')
            ->limit(30)
            ->get()
            : collect();

        $forwardableContacts = $isForwardOrShareOpen
            ? \App\Models\Contact::query()
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->where('phone', 'not like', '120363%')
            ->when($this->forwardSearch, function($q) {
                $term = '%' . $this->forwardSearch . '%';
                $q->where(function($sq) use ($term) {
                    $sq->where('name', 'like', $term)
                       ->orWhere('phone', 'like', $term);
                });
            })
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name', 'phone', 'avatar_url'])
            : collect();

        $selectedContactIds = array_values(array_unique(array_merge(
            $this->bulkShareTargetContactIds,
            Conversation::whereIn('id', $this->bulkShareTargetIds)->pluck('contact_id')->filter()->all()
        )));

        // Preload source message previews for the bulk-share modal
        $bulkShareSourceMessages = collect();
        if ($this->showBulkShareModal && ! empty($this->bulkShareMessageIds)) {
            $bulkShareSourceMessages = \App\Models\Message::whereIn('id', $this->bulkShareMessageIds)->get();
        }

        $groupSendPermission = $this->getGroupSendPermission($activeConversation);
        if (!($groupSendPermission['can_send'] ?? true) && $this->activeInputTab === 'ai') {
            $this->activeInputTab = 'reply';
        }

        $recentMediaMsgs       = collect();
        $totalMediaCount       = 0;
        $linkMessages          = collect();
        $totalLinkCount        = 0;
        $scheduledMessages     = collect();
        $pendingScheduledCount = 0;
        $chatStarredMessages   = collect();
        $chatStarredCount      = 0;

        if ($activeConversation) {
            $isAssignedToUser = $activeConversation->isAssignedTo($user);
            $showNewToTeam = \App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false';
            $convMetaKey = 'conv_meta_' . $activeConversation->id . '_' . ($isAdmin ? 'admin' : ($isAssignedToUser ? 'assigned_' . $user->id : 'agent')) . '_v' . $contactsSyncVersion;
            $convMeta = \Illuminate\Support\Facades\Cache::remember($convMetaKey, 300, function () use ($activeConversation, $isAdmin, $isAssignedToUser, $showNewToTeam) {
                $recentMedia = \App\Models\Message::where('conversation_id', $activeConversation->id)
                    ->whereIn('type', ['image', 'video', 'document'])
                    ->whereNotNull('media_url')
                    ->where('media_url', '!=', '')
                    ->when(!$showNewToTeam && !$isAdmin && !$isAssignedToUser, fn($q) => $q->where('is_approved_for_team', true))
                    ->latest('id')
                    ->take(6)
                    ->get(['id', 'conversation_id', 'type', 'media_url', 'body', 'created_at']);

                $totalMedia = \App\Models\Message::where('conversation_id', $activeConversation->id)
                    ->whereIn('type', ['image', 'video', 'document', 'audio', 'voice'])
                    ->whereNotNull('media_url')
                    ->where('media_url', '!=', '')
                    ->when(!$showNewToTeam && !$isAdmin && !$isAssignedToUser, fn($q) => $q->where('is_approved_for_team', true))
                    ->count();

                // Ultra-fast link inspection using direct SQL filter
                $linkMsgs = \App\Models\Message::where('conversation_id', $activeConversation->id)
                    ->when(!$isAdmin && !$isAssignedToUser, fn($q) => $q->where('is_approved_for_team', true))
                    ->where(function ($q) {
                        $q->where('body', 'like', '%http://%')
                          ->orWhere('body', 'like', '%https://%');
                    })
                    ->latest('id')
                    ->take(4)
                    ->get(['id', 'conversation_id', 'body', 'created_at']);

                $totalLinks = $linkMsgs->count();

                return [
                    'recentMediaMsgs' => $recentMedia,
                    'totalMediaCount' => $totalMedia,
                    'linkMessages'    => $linkMsgs,
                    'totalLinkCount'  => $totalLinks,
                ];
            });

            $recentMediaMsgs = $convMeta['recentMediaMsgs'];
            $totalMediaCount = $convMeta['totalMediaCount'];
            $linkMessages    = $convMeta['linkMessages'];
            $totalLinkCount  = $convMeta['totalLinkCount'];

            // Scheduled messages: Cached briefly (15s) for snappy chat switching
            $scheduledMessages = \Illuminate\Support\Facades\Cache::remember(
                'conv_sched_' . $activeConversation->id,
                15,
                fn() => \App\Models\ScheduledMessage::where('conversation_id', $activeConversation->id)
                    ->pending()
                    ->orderBy('scheduled_at', 'asc')
                    ->with('user:id,name')
                    ->get()
            );
            $pendingScheduledCount = $scheduledMessages->count();

            // Starred messages for this specific conversation: Cached briefly (15s) for snappy switching
            $chatStarredMessages = \Illuminate\Support\Facades\Cache::remember(
                'conv_starred_' . $activeConversation->id,
                15,
                fn() => \App\Models\Message::where('conversation_id', $activeConversation->id)
                    ->where('is_starred', true)
                    ->with(['sender:id,name'])
                    ->orderBy('created_at', 'desc')
                    ->get()
            );
            $chatStarredCount = $chatStarredMessages->count();
        }

        $starredMessages = collect();
        if ($this->leftSidebarView === 'starred') {
            $starredMessages = \App\Models\Message::where('is_starred', true)
                ->whereHas('conversation', function($cq) use ($applyConnectedPhoneFilter) {
                    $applyConnectedPhoneFilter($cq);
                })
                ->with(['conversation.contact', 'sender:id,name', 'quotedMessage.sender:id,name'])
                ->when(!$isAdmin, function($q) use ($user) {
                    $q->where(function($sub) use ($user) {
                        $sub->whereHas('conversation', function($cq) use ($user) {
                            $cq->whereHas('assignedUsers', function($uq) use ($user) {
                                $uq->where('users.id', $user->id);
                            });
                        })->orWhere('is_approved_for_team', true);
                    });
                })
                ->orderByDesc('created_at')
                ->take(150)
                ->get();
        }

        $allUsers = \Illuminate\Support\Facades\Cache::remember('inbox_all_users_list', 120, fn() => \App\Models\User::orderBy('name')->get());
        $showNewMessagesToTeam = \App\Models\Setting::getEncrypted('SHOW_NEW_MESSAGES_TO_TEAM') !== 'false';

        return view('livewire.inbox', compact(
            'conversations',
            'activeConversation',
            'messages',
            'stats',
            'agents',
            'allUsers',
            'showNewMessagesToTeam',
            'isAdmin',
            'mediaShares',
            'mediaShareCounts',
            'forwardableConversations',
            'forwardableContacts',
            'selectedContactIds',
            'bulkShareSourceMessages',
            'groupSendPermission',
            'recentMediaMsgs',
            'totalMediaCount',
            'linkMessages',
            'totalLinkCount',
            'scheduledMessages',
            'pendingScheduledCount',
            'chatStarredMessages',
            'chatStarredCount',
            'starredMessages'
        ))->layout('layouts.whatsapp');
    }
    public function fixHistoricalMessageAlignment(): void
    {
        // Only affects rows imported by history sync: sender_id IS NULL (no CRM
        // agent sent it) AND status='sent' (meaning fromMe=true on WhatsApp).
        // Real CRM-sent messages always have a non-null sender_id, so this
        // can't accidentally touch them.
        $affected = Message::whereNull('sender_id')
            ->where('status', 'sent')
            ->get();

        $updated = 0;
        foreach ($affected as $msg) {
            $meta = $msg->meta_json ?? [];
            if (empty($meta['from_phone'])) {
                $meta['from_phone'] = true;
                $msg->update(['meta_json' => $meta]);
                $updated++;
            }
        }

        $this->bustAllInboxCachesForCurrentUser();
        $this->_refreshTick++;

        $this->dispatch('toast', type: 'success', message: "Fixed alignment on {$updated} historical message(s).");
    }
    /* ═══════════════════════════════════════════════════════════════════
     |  MESSAGE MANAGEMENT — delete, revoke, react, mark-read
     ╚═══════════════════════════════════════════════════════════════════ */

    public function approveMessage($messageId)
    {
        if (!$this->isAdminUser()) return;

        $message = Message::find($messageId);
        if ($message) {
            $message->update(['is_approved_for_team' => true]);
            
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $message->conversation_id);
            $this->dispatch('toast', type: 'success', message: 'Message approved and is now visible to the team.');
        }
    }

    /**
     * Delete a sent message from your own device view.
     */
    public function deleteMessage(int $messageId, WhatsAppService $waService): void
    {
        $message = Message::findOrFail($messageId);
        $conv    = Conversation::with('contact')->findOrFail($message->conversation_id);
        $this->authorizeConversationAccess($conv);
        $waService = $this->getScopedWaService($conv, $waService);

        if ($message->whatsapp_id) {
            try {
                $waService->deleteMessage($message->whatsapp_id, $this->resolveRecipient($conv));
            } catch (\Exception $e) {
                Log::error('GoWA deleteMessage failed', ['error' => $e->getMessage()]);
            }
        }

        $message->update(['body' => '[Message deleted]', 'meta_json' => array_merge($message->meta_json ?? [], ['deleted' => true])]);
        $this->dispatch('toast', type: 'success', message: 'Message deleted.');
        $this->_refreshTick++;
    }

    /**
     * Revoke (unsend) a message for everyone.
     */
    public function revokeMessage(int $messageId, WhatsAppService $waService): void
    {
        $message = Message::findOrFail($messageId);
        $conv    = Conversation::with('contact')->findOrFail($message->conversation_id);
        $this->authorizeConversationAccess($conv);
        $waService = $this->getScopedWaService($conv, $waService);

        if ($message->whatsapp_id) {
            try {
                $waService->revokeMessage($message->whatsapp_id, $this->resolveRecipient($conv));
            } catch (\Exception $e) {
                Log::error('GoWA revokeMessage failed', ['error' => $e->getMessage()]);
                $this->dispatch('toast', type: 'error', message: 'Revoke failed: ' . $e->getMessage());
                return;
            }
        }

        $message->update(['body' => '[Message revoked]', 'meta_json' => array_merge($message->meta_json ?? [], ['revoked' => true])]);
        $this->dispatch('toast', type: 'success', message: 'Message revoked for everyone.');
        $this->_refreshTick++;
    }

    /**
     * React to a message with an emoji.
     * @param  string  $emoji  e.g. '👍' — pass '' to remove reaction
     */
    public function reactToMessage(int $messageId, string $emoji, WhatsAppService $waService): void
    {
        $message = Message::findOrFail($messageId);
        $conv    = Conversation::with('contact')->findOrFail($message->conversation_id);
        $this->authorizeConversationAccess($conv);
        $waService = $this->getScopedWaService($conv, $waService);

        if (!$message->whatsapp_id) {
            $this->dispatch('toast', type: 'error', message: 'Cannot react — message has no WhatsApp ID.');
            return;
        }

        try {
            $waService->reactToMessage($message->whatsapp_id, $this->resolveRecipient($conv), $emoji);
            // Store our own reaction locally
            $meta = $message->meta_json ?? [];
            $reactions = $meta['reactions'] ?? [];
            if ($emoji) {
                $reactions['me'] = $emoji;
            } else {
                unset($reactions['me']);
            }
            $meta['reactions'] = $reactions;
            $message->update(['meta_json' => $meta]);
            $this->_refreshTick++;
        } catch (\Exception $e) {
            Log::error('GoWA reactToMessage failed', ['error' => $e->getMessage()]);
            $this->dispatch('toast', type: 'error', message: 'Reaction failed.');
        }
    }

    /**
     * Mark all unread messages in a conversation as read.
     * This sends blue ticks back to the customer on WhatsApp and resets unread count.
     */
    public function markConversationRead(int $convId, ?WhatsAppService $waService = null): void
    {
        $conv = Conversation::with('contact')->find($convId);
        if (! $conv) return;

        if (! $conv->isAccessibleBy(Auth::user())) {
            return;
        }

        // Scope to conversation's connected phone device
        $scopedWa = $this->getScopedWaService($conv, $waService);

        $unread = Message::where('conversation_id', $convId)
            ->whereNull('sender_id')           // inbound only
            ->whereNotNull('whatsapp_id')
            ->where('status', '!=', 'read')
            ->latest('id')
            ->take(20)
            ->get();

        $recipient = '';
        try {
            $recipient = $this->resolveRecipient($conv);
        } catch (\Throwable $e) {
            $recipient = $conv->contact?->phone ?? '';
        }

        if ($unread->isNotEmpty()) {
            // Update messages in database immediately (0ms blocking for the user)
            Message::where('conversation_id', $convId)
                ->whereNull('sender_id')
                ->where('status', '!=', 'read')
                ->update([
                    'status'  => 'read',
                    'read_at' => now(),
                ]);

            // Dispatch GoWA markRead call asynchronously for the latest message
            // In WhatsApp, sending a read receipt for the latest unread message marks the thread as read,
            // avoiding a loop of up to 20 sequential blocking HTTP calls from freezing chat transitions.
            $unreadItems = $unread->map(fn($m) => [
                'whatsapp_id' => $m->whatsapp_id,
                'type'        => $m->type
            ])->all();

            $latestUnread = end($unreadItems);
            defer(function () use ($scopedWa, $latestUnread, $recipient) {
                if ($latestUnread && !empty($latestUnread['whatsapp_id'])) {
                    try {
                        $scopedWa->markMessageRead($latestUnread['whatsapp_id'], $recipient);
                        if (in_array($latestUnread['type'], ['audio', 'voice', 'ptt'])) {
                            $scopedWa->markMessagePlayed($latestUnread['whatsapp_id'], $recipient);
                        }
                    } catch (\Throwable $e) {
                        Log::error('GoWA async markRead failed', ['error' => $e->getMessage()]);
                    }
                }
            });
        }

        $conv->markRead();

        $userId = Auth::id();
        if ($userId) {
            foreach (['all', 'mine', 'assigned', 'unassigned', 'mentions'] as $af) {
                \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $userId . '_' . $af);
            }
        }
        $this->dispatch('conversation-read')->to(\App\Livewire\GlobalChatBadge::class);
    }

    /* ═══════════════════════════════════════════════════════════════════
     |  EXTRA SEND TYPES — poll, location, contact card
     ╚═══════════════════════════════════════════════════════════════════ */

    /** @var string */
    public string $pollQuestion = '';
    /** @var string  comma-separated options */
    public string $pollOptions  = '';
    public bool   $showPollModal = false;

    public string $locationLat     = '';
    public string $locationLng     = '';
    public string $locationName    = '';
    public bool   $showLocationModal = false;

    public string $contactCardName  = '';
    public string $contactCardPhone = '';
    public bool   $showContactModal = false;

    // Typing indicator state (received from GoWA chat.presence webhook)
    public bool   $isCustomerTyping = false;

    public function openPollModal(): void
    {
        $this->showPollModal    = true;
    }
    public function closePollModal(): void
    {
        $this->showPollModal    = false;
        $this->pollQuestion = '';
        $this->pollOptions = '';
    }

    public function openLocationModal(): void
    {
        $this->showLocationModal = true;
    }
    public function closeLocationModal(): void
    {
        $this->showLocationModal = false;
        $this->locationLat = '';
        $this->locationLng = '';
        $this->locationName = '';
    }

    public function openContactModal(): void
    {
        $this->showContactModal = true;
    }
    public function closeContactModal(): void
    {
        $this->showContactModal = false;
        $this->contactCardName = '';
        $this->contactCardPhone = '';
    }

    /**
     * Send a poll to the active conversation.
     */
    public function sendPoll(WhatsAppService $waService): void
    {
        $this->validate([
            'pollQuestion'         => 'required|string|max:255',
            'pollOptions'          => 'required|string',
            'activeConversationId' => 'required|integer|exists:conversations,id',
        ]);

        $options = array_values(array_filter(array_map('trim', explode(',', $this->pollOptions))));
        if (count($options) < 2) {
            $this->addError('pollOptions', 'Enter at least 2 options separated by commas.');
            return;
        }

        $conv = Conversation::with('contact')->findOrFail($this->activeConversationId);
        $this->authorizeConversationAccess($conv);

        if (!$this->isWhatsAppConnected()) {
            $this->isDeviceConnected = false;
            $this->dispatch('toast', [
                'message' => 'WhatsApp device is disconnected. Please connect your device in Settings to send polls.',
                'type'    => 'error',
            ]);
            return;
        }

        $groupPerm = $this->getGroupSendPermission($conv);
        if (!($groupPerm['can_send'] ?? true)) {
            $this->addError('pollQuestion', $groupPerm['reason'] ?? 'Only admins can send messages in this group.');
            return;
        }

        $message = Message::create([
            'conversation_id' => $conv->id,
            'sender_id'       => \Illuminate\Support\Facades\Auth::id(),
            'body'            => "📊 Poll: {$this->pollQuestion}",
            'type'            => 'poll',
            'is_internal'     => false,
            'meta_json'       => ['question' => $this->pollQuestion, 'options' => $options],
        ]);

        $this->showPollModal = false;
        $this->pollQuestion = '';
        $this->pollOptions = '';
        $conv->touch();

        // Broadcast immediately; defer slow WA API call.
        try {
            event(new \App\Events\MessageSent($message->load('sender')));
        } catch (\Exception $e) {
        }
        $this->dispatch('scroll-to-bottom');

        $messageId = $message->id;
        $recipient = $this->resolveRecipient($conv);
        $pollQuestion = $this->pollQuestion; // already cleared above, capture from $message meta
        app()->terminating(function () use ($waService, $recipient, $message, $options, $messageId) {
            try {
                $resp = $waService->sendPoll($recipient, $message->meta_json['question'] ?? '', $options);
                $waId = $resp['messages'][0]['id'] ?? null;
                if ($waId) {
                    $msg = Message::find($messageId);
                    if ($msg) {
                        $msg->update(['whatsapp_id' => $waId, 'status' => 'sent']);
                        try {
                            event(new \App\Events\MessageStatusUpdated($msg->fresh()));
                        } catch (\Exception $e) {
                        }
                    }
                }
            } catch (\Exception $e) {
                Log::error('GoWA sendPoll failed', ['error' => $e->getMessage()]);
            }
        });
    }

    /**
     * Cast or toggle a vote on a poll message directly from the CRM interface.
     */
    public function votePoll(int $messageId, string $optionName): void
    {
        $message = Message::findOrFail($messageId);
        $this->authorizeConversationAccess($message->conversation);

        if ($message->type !== 'poll') {
            return;
        }

        $meta = $message->meta_json ?? [];
        $rawOptions = $meta['options'] ?? [];
        $allowMultiple = !empty($meta['allow_multiple']);
        $voters = $meta['voters'] ?? [];

        // Normalize options array
        $options = [];
        foreach ($rawOptions as $optItem) {
            if (is_string($optItem)) {
                $options[] = ['name' => $optItem, 'votes' => 0];
            } else {
                $options[] = [
                    'name'  => $optItem['name'] ?? $optItem['optionName'] ?? '',
                    'votes' => (int) ($optItem['votes'] ?? 0),
                ];
            }
        }

        $user = Auth::user();
        $userId = 'user_' . ($user ? $user->id : 1);
        $userName = $user ? $user->name : 'Super Admin';

        $currentSelected = $voters[$userId]['selected'] ?? [];

        if (in_array($optionName, $currentSelected)) {
            // Toggle off
            $currentSelected = array_values(array_diff($currentSelected, [$optionName]));
        } else {
            // Toggle on
            if ($allowMultiple) {
                $currentSelected[] = $optionName;
            } else {
                $currentSelected = [$optionName];
            }
        }

        if (empty($currentSelected)) {
            unset($voters[$userId]);
        } else {
            $voters[$userId] = [
                'name'     => $userName,
                'selected' => array_values($currentSelected),
                'time'     => now()->toIso8601String(),
            ];
        }

        // Recalculate votes for all options
        foreach ($options as &$opt) {
            $cnt = 0;
            foreach ($voters as $v) {
                if (in_array($opt['name'] ?? '', $v['selected'] ?? [])) {
                    $cnt++;
                }
            }
            $opt['votes'] = $cnt;
        }
        unset($opt);

        $meta['options']     = $options;
        $meta['voters']      = $voters;
        $meta['total_votes'] = array_sum(array_column($options, 'votes'));

        $message->update(['meta_json' => $meta]);

        // Clear cache and touch conversation
        try {
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $message->conversation_id);
            $this->bustAdminConvListCaches();
            event(new \App\Events\MessageStatusUpdated($message->fresh()));
        } catch (\Throwable $e) {}

        $this->dispatch('toast', type: 'success', message: 'Poll vote updated');
    }

    /**
     * Create an interactive poll message from the UI modal.
     */
    public function createPollMessage(string $question, array $options, bool $multiAnswer = false, ?WhatsAppService $waService = null): void
    {
        $question = trim($question);
        $options = array_values(array_filter(array_map('trim', $options)));

        if (empty($question) || count($options) < 2) {
            $this->dispatch('toast', type: 'error', message: 'Please provide a question and at least 2 options.');
            return;
        }

        $conv = Conversation::with('contact')->findOrFail($this->activeConversationId);
        $this->authorizeConversationAccess($conv);

        $groupPerm = $this->getGroupSendPermission($conv);
        if (!($groupPerm['can_send'] ?? true)) {
            $this->dispatch('toast', type: 'error', message: $groupPerm['reason'] ?? 'Only admins can send messages in this group.');
            return;
        }

        $formattedOptions = array_map(fn($o) => ['name' => $o, 'votes' => 0], $options);

        $message = Message::create([
            'conversation_id' => $conv->id,
            'sender_id'       => \Illuminate\Support\Facades\Auth::id(),
            'body'            => "📊 Poll: {$question}",
            'type'            => 'poll',
            'is_internal'     => false,
            'meta_json'       => [
                'question'       => $question,
                'options'        => $formattedOptions,
                'voters'         => [],
                'total_votes'    => 0,
                'allow_multiple' => $multiAnswer,
            ],
        ]);

        $conv->touch();

        try {
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $conv->id);
            $this->bustAdminConvListCaches();
            event(new \App\Events\MessageSent($message->load('sender')));
        } catch (\Exception $e) {}

        $this->dispatch('scroll-to-bottom');

        $messageId = $message->id;
        $recipient = $this->resolveRecipient($conv);
        $wa = $waService ?? app(WhatsAppService::class);

        app()->terminating(function () use ($wa, $recipient, $question, $options, $multiAnswer, $messageId) {
            try {
                $resp = $wa->sendPoll($recipient, $question, $options, $multiAnswer);
                $waId = $resp['messages'][0]['id'] ?? null;
                if ($waId) {
                    $msg = Message::find($messageId);
                    if ($msg) {
                        $meta = $msg->meta_json ?? [];
                        $meta['poll_id'] = $waId;
                        $msg->update([
                            'whatsapp_id' => $waId,
                            'status'      => 'sent',
                            'meta_json'   => $meta,
                        ]);
                        try {
                            event(new \App\Events\MessageStatusUpdated($msg->fresh()));
                        } catch (\Exception $e) {}
                    }
                }
            } catch (\Exception $e) {
                Log::error('GoWA sendPoll failed', ['error' => $e->getMessage()]);
            }
        });

        $this->dispatch('toast', type: 'success', message: 'Poll created successfully!');
    }

    /**
     * Send a location pin to the active conversation.
     */
    // public function sendLocation(WhatsAppService $waService): void
    // {
    //     $this->validate([
    //         'locationLat'          => 'required|numeric',
    //         'locationLng'          => 'required|numeric',
    //         'activeConversationId' => 'required|integer|exists:conversations,id',
    //     ]);

    //     $conv = Conversation::with('contact')->findOrFail($this->activeConversationId);
    //     $this->authorizeConversationAccess($conv);

    //     $lat = (float) $this->locationLat;
    //     $lng = (float) $this->locationLng;

    //     $message = Message::create([
    //         'conversation_id' => $conv->id,
    //         'sender_id'       => \Illuminate\Support\Facades\Auth::id(),
    //         'body'            => $this->locationName ?: "📍 Location ({$lat}, {$lng})",
    //         'type'            => 'location',
    //         'is_internal'     => false,
    //         'meta_json'       => ['latitude' => $lat, 'longitude' => $lng, 'name' => $this->locationName],
    //     ]);

    //     try {
    //         $resp = $waService->sendLocation($conv->contact->phone, $lat, $lng, $this->locationName);
    //         $waId = $resp['messages'][0]['id'] ?? null;
    //         if ($waId) $message->update(['whatsapp_id' => $waId, 'status' => 'sent']);
    //     } catch (\Exception $e) {
    //         Log::error('GoWA sendLocation failed', ['error' => $e->getMessage()]);
    //     }

    //     $this->showLocationModal = false; $this->locationLat = ''; $this->locationLng = ''; $this->locationName = '';
    //     $conv->touch();
    //     try { event(new \App\Events\MessageSent($message->load('sender'))); } catch (\Exception $e) {}
    //     $this->dispatch('scroll-to-bottom');
    // }

    /**
     * Send a contact card to the active conversation.
     */
    // public function sendContactCard(WhatsAppService $waService): void
    // {
    //     $this->validate([
    //         'contactCardName'      => 'required|string|max:100',
    //         'contactCardPhone'     => 'required|string|max:20',
    //         'activeConversationId' => 'required|integer|exists:conversations,id',
    //     ]);

    //     $conv = Conversation::with('contact')->findOrFail($this->activeConversationId);
    //     $this->authorizeConversationAccess($conv);

    //     $message = Message::create([
    //         'conversation_id' => $conv->id,
    //         'sender_id'       => \Illuminate\Support\Facades\Auth::id(),
    //         'body'            => "👤 Contact: {$this->contactCardName}",
    //         'type'            => 'contacts',
    //         'is_internal'     => false,
    //         'meta_json'       => [['name' => $this->contactCardName, 'phones' => [$this->contactCardPhone], 'emails' => []]],
    //     ]);

    //     try {
    //         $resp = $waService->sendContact($conv->contact->phone, $this->contactCardName, '', $this->contactCardPhone);
    //         $waId = $resp['messages'][0]['id'] ?? null;
    //         if ($waId) $message->update(['whatsapp_id' => $waId, 'status' => 'sent']);
    //     } catch (\Exception $e) {
    //         Log::error('GoWA sendContactCard failed', ['error' => $e->getMessage()]);
    //     }

    //     $this->showContactModal = false; $this->contactCardName = ''; $this->contactCardPhone = '';
    //     $conv->touch();
    //     try { event(new \App\Events\MessageSent($message->load('sender'))); } catch (\Exception $e) {}
    //     $this->dispatch('scroll-to-bottom');
    // }

    public function onTypingIndicator(array $event): void
    {
        if (($event['conversation_id'] ?? null) === $this->activeConversationId) {
            $this->isCustomerTyping = $event['is_typing'] ?? false;
        }
    }
    // In app/Livewire/Inbox.php or similar chat component

    public function mountMessage($messageId)
    {
        $message = Message::findOrFail($messageId);

        // Mark message as viewed by current user if they own it
        if ($message->isOutgoing() && auth()->id() === $message->sender_id) {
            if (!$message->first_viewed_by) {
                $message->update(['first_viewed_by' => auth()->id()]);
            }
        }
    }

    /* ─────────────────────────────────────────────────────────────
     |  Edit Message
     |──────────────────────────────────────────────────────────── */

    public function startEditMessage(int $messageId): void
    {
        $message = Message::find($messageId);
        if (! $message) return;

        $user = \Illuminate\Support\Facades\Auth::user();

        if ($message->type !== 'text' || empty($message->whatsapp_id) || $message->isIncoming()) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Only sent text messages can be edited.']);
            return;
        }

        // WhatsApp allows editing only within 15 minutes of sending
        if ($message->created_at && $message->created_at->diffInMinutes(now()) > 15) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Messages can only be edited within 15 minutes of sending.']);
            return;
        }

        $isOwner     = $message->sender_id === $user->id;
        $isSuperAdmin = $user->hasRole('Super Admin');

        if (! $isOwner && ! $isSuperAdmin) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'You can only edit your own messages.']);
            return;
        }

        $this->editingMessageId   = $messageId;
        $this->editingMessageBody = $message->body;
        $this->dispatch('edit-message-started');
    }

    public function cancelEditMessage(): void
    {
        $this->editingMessageId   = null;
        $this->editingMessageBody = '';
    }

    public function saveEditMessage(\App\Services\WhatsAppService $waService): void
    {
        $this->validate(['editingMessageBody' => 'required|string|max:4096']);

        if (! $this->editingMessageId) return;

        $message = Message::find($this->editingMessageId);
        if (! $message) {
            $this->cancelEditMessage();
            return;
        }

        if ($message->type !== 'text' || empty($message->whatsapp_id) || $message->isIncoming()) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'This message cannot be edited.']);
            $this->cancelEditMessage();
            return;
        }

        // WhatsApp allows editing only within 15 minutes of sending
        if ($message->created_at && $message->created_at->diffInMinutes(now()) > 15) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Messages can only be edited within 15 minutes of sending.']);
            $this->cancelEditMessage();
            return;
        }

        $user        = \Illuminate\Support\Facades\Auth::user();
        $isOwner     = $message->sender_id === $user->id;
        $isSuperAdmin = $user->hasRole('Super Admin');

        if (! $isOwner && ! $isSuperAdmin) {
            $this->dispatch('notify', ['type' => 'error', 'message' => 'Permission denied.']);
            $this->cancelEditMessage();
            return;
        }

        $newBody      = trim($this->editingMessageBody);
        $conversation = $message->conversation()->with('contact')->first();
        if ($conversation) {
            $waService = $this->getScopedWaService($conversation, $waService);
        }
        $waSuccess    = false;

        try {
            $recipient = $conversation->is_group
                ? $conversation->group_jid
                : $conversation->contact->phone;
            $waResult  = $waService->updateMessage($message->whatsapp_id, $recipient, $newBody);

            // A 4xx/5xx HTTP response does NOT throw an exception in Laravel's HTTP
            // client, so we must check the actual result, not just rely on no
            // exception being thrown (that was the original bug: it always set
            // $waSuccess = true as long as the request didn't error out at the
            // network level, even when GoWA rejected the edit).
            $waSuccess = (bool) ($waResult['_http_ok'] ?? false);

            if (! $waSuccess) {
                \Illuminate\Support\Facades\Log::error('saveEditMessage WA rejected edit', [
                    'id' => $message->id,
                    'response' => $waResult,
                ]);
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('saveEditMessage WA failed', [
                'id' => $message->id,
                'error' => $e->getMessage(),
            ]);
        }

        if (! $waSuccess) {
            // WhatsApp rejected (or we couldn't confirm) the edit — do NOT change the
            // stored body, otherwise the CRM shows "edited" while the recipient's
            // phone still shows the original text, which is confusing/misleading.
            $this->cancelEditMessage();
            $this->dispatch('notify', [
                'type'    => 'error',
                'message' => 'WhatsApp rejected the edit (message may be too old, or not editable). Nothing was changed.',
            ]);
            return;
        }

        $message->update([
            'body'      => $newBody,
            'meta_json' => array_merge($message->meta_json ?? [], [
                'edited'         => true,
                'edited_at'      => now()->toISOString(),
                'edited_by'      => $user->id,
                'edited_by_name' => $user->name,
                'original_body'  => $message->getRawOriginal('body'),
            ]),
        ]);

        // Bust conversation and message caches
        $this->bustConvMetaCache($message->conversation_id);
        \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $message->conversation_id);
        if ($user) {
            \Illuminate\Support\Facades\Cache::forget(
                'msgs_' . $user->id . '_conv_' . $message->conversation_id . '_count_' . $this->messagesCount
            );
            \Illuminate\Support\Facades\Cache::forget('active_conv_' . $message->conversation_id . '_' . $user->id);
        }

        try {
            event(new \App\Events\MessageSent($message->load('sender')));
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::warning('MessageSent broadcast after edit failed', ['id' => $message->id]);
        }

        // Send notifications to admins and team members
        try {
            app(\App\Services\NotificationService::class)->notifyMessageEdited($message, $user->id);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('notifyMessageEdited failed', ['error' => $e->getMessage()]);
        }

        $this->cancelEditMessage();
        $this->dispatch('notify', [
            'type'    => 'success',
            'message' => 'Message updated successfully.',
        ]);
        $this->dispatch('toast', type: 'success', message: 'Message updated successfully.');
    }
    public array $attachmentQueue = []; // [['tmpPath'=>, 'origName'=>, 'mime'=>, 'size'=>], ...]

    public function addToAttachmentQueue(string $path, string $name, string $mime, int $size): void
    {
        $this->attachmentQueue[] = [
            'tmpPath'  => $path,
            'origName' => $name,
            'mime'     => $mime,
            'size'     => $size,
        ];
    }

    public function clearAttachmentQueue(): void
    {
        $this->attachmentQueue = [];
    }

    public function removeFromAttachmentQueue(string $path): void
    {
        $this->attachmentQueue = array_values(array_filter(
            $this->attachmentQueue,
            fn ($item) => ($item['tmpPath'] ?? '') !== $path
        ));
    }
    public function startReply(int $messageId): void
    {
        $message = \App\Models\Message::find($messageId);
        if (!$message) return;

        $this->authorizeConversationAccess($message->conversation);

        $this->replyingToMessageId = $messageId;
        $this->dispatch('focus-message-input'); // so Alpine focuses the textarea
    }

    public function cancelReply(): void
    {
        $this->replyingToMessageId = null;
    }

    public function getReplyingToMessageProperty()
    {
        return $this->replyingToMessageId
            ? \App\Models\Message::find($this->replyingToMessageId)
            : null;
    }
    public function sendAttachmentQueue(
        \App\Services\WhatsAppService $waService,
        MediaShareService             $mediaShareService
    ): void {
        if (empty($this->attachmentQueue)) {
            $this->addError('attachment', 'No files ready to send.');
            return;
        }

        $this->validate([
            'activeConversationId' => 'required|integer|exists:conversations,id',
        ]);

        $conversation = \App\Models\Conversation::with('contact')->findOrFail($this->activeConversationId);
        $this->authorizeConversationAccess($conversation);

        if (!$this->isWhatsAppConnected()) {
            $this->isDeviceConnected = false;
            $this->dispatch('toast', [
                'message' => 'WhatsApp device is disconnected. Please connect your device in Settings to send files.',
                'type'    => 'error',
            ]);
            return;
        }

        $groupPerm = $this->getGroupSendPermission($conversation);
        if (!($groupPerm['can_send'] ?? true)) {
            $this->addError('attachment', $groupPerm['reason'] ?? 'Only admins can send messages in this group.');
            return;
        }

        // WhatsApp Anti-Ban Protection: Check team rate limit
        $rateLimiter = new \App\Services\SendRateLimiter();
        if ($rateLimiter->isAtLimit()) {
            $secs = $rateLimiter->secondsUntilReset();
            $this->dispatch('toast', [
                'message' => "WhatsApp Anti-Ban Protection: Team limit ({$rateLimiter->limit()} msgs/min) reached. Please wait {$secs}s before sending attachments.",
                'type'    => 'warning',
            ]);
            $this->dispatch('message-sent');
            $this->dispatch('inbox-refresh');
            return;
        }

        $recipient = $this->resolveRecipient($conversation);

        $queue = $this->attachmentQueue;
        $this->attachmentQueue = []; // clear early so a failed loop doesn't resend

        $deferredJobs = [];

        foreach ($queue as $index => $item) {
            $tmpFull   = storage_path('app/' . $item['tmpPath']);
            $file      = new \Illuminate\Http\UploadedFile($tmpFull, $item['origName'], $item['mime'], null, true);
            $mime      = $item['mime'];
            $origName  = $item['origName'];
            $sizeBytes = $item['size'];
            $type      = $this->mimeToWaType($mime, $origName);

            try {
                $share = $mediaShareService->storeUploadedMedia(
                    $file,
                    $conversation,
                    \Illuminate\Support\Facades\Auth::user(),
                    ['expires_in_hours' => $this->shareExpiryHours, 'media_type' => $type]
                );
            } catch (\InvalidArgumentException | \RuntimeException $e) {
                $this->addError('attachment', "{$origName}: " . $e->getMessage());
                continue; // skip this file, keep sending the rest
            }

            $caption = $index === 0 ? ($this->messageBody ?: '') : '';

            $message = \App\Models\Message::create([
                'conversation_id' => $conversation->id,
                'sender_id'       => \Illuminate\Support\Facades\Auth::id(),
                'body'            => $caption,
                'type'            => $type,
                'media_url'       => $share->storage_path,
                'is_internal'     => false,
                'meta_json'       => [
                    'filename'  => $origName,
                    'mime_type' => $mime,
                    'file_size' => $sizeBytes,
                    'share_id'  => $share->id,
                ],
            ]);

            $conversation->touch();
            $mediaShareService->linkMessage($share, $message);

            try {
                event(new MediaShared($share->refresh()));
                event(new \App\Events\MessageSent($message->load('sender')));
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('MediaShared broadcast failed (batch)', ['error' => $e->getMessage()]);
            }

            // Queue up the deferred WhatsApp send for after the response —
            // same pattern as the single-file sendAttachment() method.
            $deferredJobs[] = [
                'shareId'   => $share->id,
                'messageId' => $message->id,
                'type'      => $type,
                'origName'  => $origName,
                'caption'   => $caption,
                'tmpPath'   => $item['tmpPath'],
            ];
        }

        $this->messageBody = '';
        $this->dispatch('scroll-to-bottom');
        $this->dispatch('inbox-refresh');
        $this->dispatch('attachment-sent');

        // ── Defer the actual WhatsApp API calls (slow) to after the response ──
        // Each file is sent sequentially so WhatsApp receives them in the
        // same order they were queued.
        $convId = $conversation->id;
        app()->terminating(function () use ($waService, $mediaShareService, $deferredJobs, $convId, $recipient) {
            foreach ($deferredJobs as $job) {
                try {
                    $share   = \App\Models\MediaShare::find($job['shareId']);
                    $message = \App\Models\Message::find($job['messageId']);
                    if (! $share || ! $message) continue;

                    $localPath = \Illuminate\Support\Facades\Storage::disk('public')->path($share->storage_path);

                    $response = match ($job['type']) {
                        'image'          => $waService->sendImageFile($recipient, $localPath, $job['caption']),
                        'video'          => $waService->sendVideoFile($recipient, $localPath, $job['caption']),
                        'audio', 'voice' => $waService->sendAudioFile($recipient, $localPath),
                        default          => $waService->sendDocumentFile($recipient, $localPath, $job['origName'], $job['caption']),
                    };

                    $waId = $response['messages'][0]['id'] ?? null;
                    if ($waId) {
                        $message->update(['whatsapp_id' => $waId, 'status' => 'sent']);
                        $share->markSent();
                        try {
                            event(new \App\Events\MessageStatusUpdated($message->fresh()));
                        } catch (\Exception $e2) {
                            \Illuminate\Support\Facades\Log::error('MessageStatusUpdated broadcast failed', ['error' => $e2->getMessage()]);
                        }
                    }
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error('WA sendAttachmentQueue (deferred) failed', [
                        'error' => $e->getMessage(),
                        'conv'  => $convId,
                        'file'  => $job['origName'] ?? null,
                    ]);
                    try {
                        $share = \App\Models\MediaShare::find($job['shareId']);
                        if ($share) $share->markFailed($e->getMessage());
                    } catch (\Exception $e2) {
                    }
                } finally {
                    if (!empty($job['tmpPath'])) {
                        $tmpFull = storage_path('app/' . $job['tmpPath']);
                        if (file_exists($tmpFull)) @unlink($tmpFull);
                    }
                }
            }
        });
    }
    public function deleteConversation(int $conversationId)
    {
        $conversation = \App\Models\Conversation::find($conversationId);
        if (!$conversation) {
            return;
        }

        if ($this->activeConversationId === $conversationId) {
            $this->activeConversationId = null;
        }

        // Clean up conversation dependencies
        $conversation->messages()->delete();
        $conversation->assignedUsers()->detach();
        if (method_exists($conversation, 'tickets')) {
            $conversation->tickets()->delete();
        }
        if (method_exists($conversation, 'tasks')) {
            $conversation->tasks()->delete();
        }
        \App\Models\ScheduledMessage::where('conversation_id', $conversationId)->delete();

        $conversation->delete();

        // Bust conversation list and stats caches immediately
        $user = \Illuminate\Support\Facades\Auth::user();
        if ($user) {
            $version = (int) \Illuminate\Support\Facades\Cache::get('contacts_sync_version_' . $user->id, 0) + 1;
            \Illuminate\Support\Facades\Cache::put('contacts_sync_version_' . $user->id, $version, 3600);
            $this->invalidateInboxStatsCache($user->id);
            $this->bustAllInboxCachesForCurrentUser();
        }

        $this->bustConversationCache($conversationId);
        $this->bustConvMetaCache($conversationId);

        $this->dispatch('chat-deleted', id: $conversationId);
        $this->dispatch('chat-list-updated');
        $this->dispatch('toast', type: 'success', message: 'Chat deleted.');
    }

    public function clearConversation(int $conversationId)
    {
        $conversation = \App\Models\Conversation::find($conversationId);
        if (!$conversation) {
            return;
        }

        $conversation->messages()->delete();

        $user = \Illuminate\Support\Facades\Auth::user();
        if ($user) {
            $version = (int) \Illuminate\Support\Facades\Cache::get('contacts_sync_version_' . $user->id, 0) + 1;
            \Illuminate\Support\Facades\Cache::put('contacts_sync_version_' . $user->id, $version, 3600);
            \Illuminate\Support\Facades\Cache::forget('msgs_' . $user->id . '_conv_' . $conversationId . '_count_' . $this->messagesCount);
            $this->invalidateInboxStatsCache($user->id);
            $this->bustAllInboxCachesForCurrentUser();
        }

        $this->bustConversationCache($conversationId);
        $this->bustConvMetaCache($conversationId);

        $this->dispatch('chat-cleared', id: $conversationId);
        $this->dispatch('toast', type: 'success', message: 'Chat messages cleared.');
    }

    public function pinConversation(int $conversationId)
    {
        $conversation = \App\Models\Conversation::findOrFail($conversationId);
        $conversation->update(['pinned_at' => $conversation->pinned_at ? null : now()]);
    }

    public function toggleMuteConversation(int $conversationId)
    {
        $conversation = \App\Models\Conversation::findOrFail($conversationId);
        $conversation->update(['muted_at' => $conversation->muted_at ? null : now()]);
    }

    public function markConversationUnread(int $conversationId)
    {
        $conversation = \App\Models\Conversation::findOrFail($conversationId);
        $conversation->timestamps = false;
        $conversation->update(['unread_count' => 1]);
        $conversation->timestamps = true;
    }

    public function archiveConversation(int $conversationId)
    {
        \App\Models\Conversation::findOrFail($conversationId)->update(['archived_at' => now()]);
    }
    public function pollConversations()
    {
        // only re-fetch $this->conversations / $stats, do NOT touch messages/activeConversation
        $this->conversations = $this->getConversationsProperty(); // or however you're computing it
    }
    public function togglePinConversation(int $conversationId): void
    {
        $conv = \App\Models\Conversation::find($conversationId);
        if (!$conv) {
            return;
        }

        $newPinned = !$conv->is_pinned;
        $conv->update(['is_pinned' => $newPinned]);

        $userId = auth()->id() ?: \Illuminate\Support\Facades\Auth::id();
        if ($userId) {
            \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $userId);
            $this->invalidateInboxStatsCache($userId);
            $this->bustAllInboxCachesForCurrentUser();
            \Illuminate\Support\Facades\Cache::forget('active_conv_' . $conversationId . '_' . $userId);
        }

        $this->bustConversationCache($conversationId);
        $this->bustConvMetaCache($conversationId);

        $label = $newPinned ? 'Chat pinned to top' : 'Chat unpinned';
        $this->dispatch('chat-list-updated');
        $this->dispatch('toast', type: 'success', message: $label);
    }

    public function toggleFavouriteConversation(int $conversationId): void
    {
        $conv = \App\Models\Conversation::find($conversationId);
        if (!$conv) {
            return;
        }

        $newFavourite = !$conv->is_favourite;
        $conv->update(['is_favourite' => $newFavourite]);

        $userId = auth()->id() ?: \Illuminate\Support\Facades\Auth::id();
        if ($userId) {
            \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $userId);
            $this->invalidateInboxStatsCache($userId);
            $this->bustAllInboxCachesForCurrentUser();
            \Illuminate\Support\Facades\Cache::forget('active_conv_' . $conversationId . '_' . $userId);
        }

        $this->bustConversationCache($conversationId);
        $this->bustConvMetaCache($conversationId);

        $label = $newFavourite ? 'Chat added to favourites' : 'Chat removed from favourites';
        $this->dispatch('chat-list-updated');
        $this->dispatch('toast', type: 'success', message: $label);
    }

    public function openPinModal(int $messageId)
    {
        $this->pinningMessageId = $messageId;
        $this->pinDuration = '7_days';
        $this->dispatch('open-pin-modal');
    }

    public function confirmPinMessage()
    {
        if (!$this->pinningMessageId) return;

        $message = \App\Models\Message::find($this->pinningMessageId);
        if ($message && !$message->is_pinned) {
            $pinnedUntil = match ($this->pinDuration) {
                '24_hours' => now()->addHours(24),
                '7_days' => now()->addDays(7),
                '30_days' => now()->addDays(30),
                default => now()->addDays(7),
            };

            $message->update([
                'is_pinned' => true,
                'pinned_until' => $pinnedUntil,
            ]);

            // Add an internal system message
            \App\Models\Message::create([
                'conversation_id' => $message->conversation_id,
                'sender_id' => auth()->id(),
                'type' => 'system',
                'body' => 'You pinned a message',
                'is_internal' => false,
            ]);

            // Notify via WA if applicable
            // (Note: The GoWA API does not natively support broadcasting a 'pin message' 
            // system event. To avoid sending an artificial text string to the receiver 
            // that doesn't look like WhatsApp Web, we only apply the pin locally.)
            if ($message->conversation) {
                // Future integration: When GoWA adds `/message/pin` endpoint, call it here.
            }

            if ($this->activeConversationId == $message->conversation_id) {
                $messagesCacheKey = 'msgs_' . auth()->id() . '_conv_' . $this->activeConversationId . '_count_' . $this->messagesCount;
                \Illuminate\Support\Facades\Cache::forget($messagesCacheKey);
                $this->dispatch('chat-list-updated');
            }
        }
        
        $this->pinningMessageId = null;
        $this->dispatch('close-pin-modal');
    }

    public function togglePinMessage(int $messageId)
    {
        $message = \App\Models\Message::find($messageId);
        if ($message) {
            if ($message->is_pinned) {
                $message->update([
                    'is_pinned' => false,
                    'pinned_until' => null,
                ]);
                if ($this->activeConversationId == $message->conversation_id) {
                    $messagesCacheKey = 'msgs_' . auth()->id() . '_conv_' . $this->activeConversationId . '_count_' . $this->messagesCount;
                    \Illuminate\Support\Facades\Cache::forget($messagesCacheKey);
                    $this->dispatch('chat-list-updated');
                }
            } else {
                $this->openPinModal($messageId);
            }
        }
    }

    public function toggleReaction(int $messageId, string $emoji): void
    {
        $message = \App\Models\Message::find($messageId);
        if (!$message) {
            return;
        }

        $conversation = $message->conversation;
        if (!$conversation) {
            Log::error('toggleReaction: message has no conversation', ['message_id' => $messageId]);
            $this->dispatch('toast', type: 'error', message: 'Reaction failed — conversation not found.');
            return;
        }

        $meta = $message->meta_json ?? [];
        $reactions = $meta['reactions'] ?? [];

        // UNIFIED KEY: same WhatsApp account reacts whether triggered from
        // the CRM or from the linked phone directly — both must write here,
        // otherwise the phone's webhook echo creates a duplicate chip.
        $key = 'business_self';
        $emojiToSend = '';

        if (($reactions[$key] ?? null) === $emoji) {
            unset($reactions[$key]);
        } else {
            $reactions[$key] = $emoji;
            $emojiToSend = $emoji;
        }

        $meta['reactions'] = $reactions;
        $message->update(['meta_json' => $meta]);

        \Illuminate\Support\Facades\Cache::forget('msgs_' . auth()->id() . '_conv_' . $conversation->id . '_count_' . $this->messagesCount);
        \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $conversation->id);
        $this->_refreshTick++;

        try {
            broadcast(new \App\Events\MessageStatusUpdated($message))->toOthers();
        } catch (\Throwable $e) {
            Log::error('toggleReaction: broadcast failed', ['error' => $e->getMessage()]);
        }

        if ($message->whatsapp_id) {
            try {
                $waService = $this->getScopedWaService($conversation, app(\App\Services\WhatsAppService::class));
                $recipient = $conversation->is_group
                    ? $conversation->group_jid
                    : ($conversation->contact->phone ?? null);

                if ($recipient) {
                    $waService->reactToMessage($message->whatsapp_id, $recipient, $emojiToSend);
                } else {
                    Log::warning('toggleReaction: no recipient resolved', ['message_id' => $messageId]);
                }
            } catch (\Throwable $e) {
                Log::error('GoWA toggleReaction failed', ['error' => $e->getMessage()]);
            }
        } else {
            Log::warning('toggleReaction: message has no whatsapp_id, skipping WA push', ['message_id' => $messageId]);
        }
    }
    /**
 * @-mention candidates for the active group. Cached 30s since it's a live
 * GOWA API call — the dropdown only triggers this once per open, not per keystroke.
 */
    public function getGroupMentionCandidates(WhatsAppService $waService): array
    {
        $conversation = \App\Models\Conversation::find($this->activeConversationId);
        if (!$conversation || !$conversation->is_group || !$conversation->group_jid) {
            return [];
        }

        $groupJid = $conversation->group_jid;

        return \Illuminate\Support\Facades\Cache::remember(
            'mention-candidates:v2:' . $groupJid,
            30,
            function () use ($waService, $groupJid) {
                $candidates = [];
                try {
                    $participants = $waService->getGroupParticipants($groupJid) ?? [];
                    foreach ($participants as $p) {
                        $phone = preg_replace('/@.*$/', '', $p['PhoneNumber'] ?? '');
                        if ($phone === '') continue;

                        $displayName = $p['DisplayName'] ?? null;
                        $contact = \App\Models\Contact::where('phone', $phone)->first(['name', 'avatar_url']);
                        $name = $contact?->name ?: ($displayName ?: ('+' . $phone));
                        $avatar = $contact?->avatar_url ?: null;

                        $candidates[] = [
                            'phone' => $phone,
                            'name' => $name,
                            'avatar' => $avatar,
                        ];
                    }
                    usort($candidates, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error('fetchMentions error: ' . $e->getMessage());
                }
                return $candidates;
            }
        );
    }

    public function getInternalMentionCandidates(): array
    {
        $users = \App\Models\User::whereDoesntHave('roles', fn($q) => $q->where('name', 'Super Admin'))
                                 ->where('id', '!=', auth()->id())
                                 ->get();
        
        $candidates = $users->map(function($u) {
            return [
                'name' => $u->name,
                'phone' => $u->phone ?? 'Team Member',
                'avatar' => $u->avatar_url ?? null,
            ];
        })->toArray();

        usort($candidates, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        
        return $candidates;
    }

    // ─────────────────────────────────────────────────────────────────
    //  AI Assistant & Smart Suggestions Methods
    // ─────────────────────────────────────────────────────────────────

    public function loadAiSmartReplies(?int $convId = null): void
    {
        $targetId = $convId ?: $this->activeConversationId;
        if (!$targetId || Setting::getEncrypted('ENABLE_AI_SMART_REPLIES', 'true') === 'false') {
            $this->aiSmartReplies = [];
            return;
        }

        if (!\App\Services\AiService::isConfigured()) {
            $this->aiSmartReplies = [];
            return;
        }

        $recent = Message::where('conversation_id', $targetId)
            ->where('is_internal', false)
            ->where('status', '!=', 'revoked')
            ->whereNotNull('body')
            ->where('body', '!=', '')
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->reverse()
            ->map(fn($m) => [
                'role'   => $m->isOutgoing() ? 'agent' : 'customer',
                'sender' => $m->isOutgoing() ? ($m->sender?->name ?? 'You (Agent)') : ($m->group_sender_name ?: 'Customer'),
                'text'   => $m->body,
            ])
            ->values()
            ->all();

        if (empty($recent)) {
            $this->aiSmartReplies = [];
            return;
        }

        $lastMsg = Message::where('conversation_id', $targetId)->orderByDesc('id')->first();
        $cacheKey = 'ai_smart_rep_' . $targetId . '_' . ($lastMsg?->id ?? 0);

        $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if (!empty($cached) && is_array($cached)) {
            $this->aiSmartReplies = $cached;
            return;
        }

        $replies = app(\App\Services\AiService::class)->generateSmartReplies($recent);
        if (!empty($replies)) {
            \Illuminate\Support\Facades\Cache::put($cacheKey, $replies, 180);
            $this->aiSmartReplies = $replies;
        } else {
            $this->aiSmartReplies = [];
        }
    }

    private function isActiveGroupRestricted(): ?string
    {
        if (!$this->activeConversationId) {
            return null;
        }
        $conv = Conversation::with('contact')->find($this->activeConversationId);
        if (!$conv) {
            return null;
        }
        $perm = $this->getGroupSendPermission($conv);
        if (!($perm['can_send'] ?? true)) {
            return $perm['reason'] ?? 'Only admins can send messages in this group.';
        }
        return null;
    }

    public function useSmartReply(string $text): void
    {
        if ($reason = $this->isActiveGroupRestricted()) {
            $this->dispatch('toast', type: 'error', message: $reason);
            return;
        }
        $this->messageBody = $text;
        $this->activeInputTab = 'reply';
        $this->internalNote = false;
        $this->dispatch('fill-chat-input', text: $text);
    }

    public function generateAiMessage(): void
    {
        if (!\App\Models\Setting::isAiEnabled()) {
            $this->activeInputTab = 'reply';
            $this->dispatch('toast', type: 'error', message: 'AI features are disabled by administrator in database settings.');
            return;
        }

        if ($reason = $this->isActiveGroupRestricted()) {
            $this->activeInputTab = 'reply';
            $this->dispatch('toast', type: 'error', message: $reason);
            return;
        }

        if (empty(trim($this->aiPrompt))) {
            $this->dispatch('toast', type: 'error', message: 'Please enter a prompt or instruction for the AI.');
            return;
        }

        $this->isGeneratingAi = true;

        try {
            $recent = [];
            if ($this->activeConversationId) {
                $recent = Message::where('conversation_id', $this->activeConversationId)
                    ->where('is_internal', false)
                    ->where('status', '!=', 'revoked')
                    ->whereNotNull('body')
                    ->where('body', '!=', '')
                    ->orderByDesc('id')
                    ->limit(6)
                    ->get()
                    ->reverse()
                    ->map(fn($m) => [
                        'role'   => $m->isOutgoing() ? 'agent' : 'customer',
                        'sender' => $m->isOutgoing() ? ($m->sender?->name ?? 'You (Agent)') : ($m->group_sender_name ?: 'Customer'),
                        'text'   => $m->body,
                    ])
                    ->values()
                    ->all();
            }

            $aiService = app(\App\Services\AiService::class);
            $this->aiGeneratedMessage = $aiService->generateCustomMessage($this->aiPrompt, $recent, $this->aiSelectedTone);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('generateAiMessage error: ' . $e->getMessage());
            $this->aiGeneratedMessage = 'Failed to generate message: ' . $e->getMessage();
        } finally {
            $this->isGeneratingAi = false;
        }
    }

    public function insertAiGeneratedToChat(): void
    {
        if ($reason = $this->isActiveGroupRestricted()) {
            $this->activeInputTab = 'reply';
            $this->dispatch('toast', type: 'error', message: $reason);
            return;
        }
        if (empty(trim($this->aiGeneratedMessage))) return;

        $this->messageBody = $this->aiGeneratedMessage;
        $this->activeInputTab = 'reply';
        $this->internalNote = false;
        $this->dispatch('fill-chat-input', text: $this->aiGeneratedMessage);
        $this->dispatch('set-input-tab', tab: 'reply');
        $this->dispatch('toast', type: 'success', message: 'Inserted into chat box!');
    }

    public function applyAiTone(string $tone): void
    {
        $this->aiSelectedTone = $tone;
        if (!empty(trim($this->aiPrompt))) {
            $this->generateAiMessage();
        }
    }

    public function clearAiGenerated(): void
    {
        $this->aiGeneratedMessage = '';
        $this->aiPrompt = '';
    }
}
