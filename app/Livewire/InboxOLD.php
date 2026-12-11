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

class Inbox extends Component
{
    use WithFileUploads;

    public ?int   $activeConversationId = null;
    public string $messageBody          = '';
    public ?int   $editingMessageId     = null;
    public string $editingMessageBody   = '';
    public bool   $internalNote         = false;
    public string $search               = '';
    public string $statusFilter         = 'Open';
    public ?int   $lastMessageId        = null;
    public ?int $replyingToMessageId = null;
    public int $messagesCount = 40;
    public int $conversationsCount = 20;



    public bool   $showMediaHistory    = false;
    public string $mediaHistoryFilter  = 'all';   // all|image|video|audio|document
    public bool   $showForwardModal    = false;
    public ?int   $forwardMessageId    = null;
    public ?int   $forwardToConvId     = null;
    public ?int   $shareExpiryHours    = null;    // null = never, or 24/72/168

    public array $contactSuggestions = [];
    public bool $showContactSuggestions = false;

    // ── Bulk / multi-share modal ───────────────────────────────────
    public bool  $showBulkShareModal   = false;
    public array $bulkShareMessageIds  = [];   // message IDs whose media will be shared
    public array $bulkShareTargetIds   = [];   // conversation IDs to share INTO
    public array $bulkShareResults     = [];   // [conv_id => 'sending'|'sent'|'failed']
    // ── Assignment filter ──────────────────────────────────────────
    // 'all'        → Super Admin only: every conversation
    // 'mine'       → only conversations assigned to me
    // 'assigned'   → all assigned conversations (Super Admin view)
    // 'unassigned' → no claimed_by
    public string $assignmentFilter = 'all';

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

    // Contact details sidebar
    public bool   $showContactDetails = false;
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
        // All users see all chats by default
        $this->assignmentFilter = 'all';

        $conversationId = request()->query('conversation');
        if ($conversationId) {
            $conv = Conversation::find($conversationId);
            if ($conv && $conv->isAccessibleBy(Auth::user())) {
                $this->activeConversationId = (int)$conversationId;
                $this->statusFilter = $conv->status;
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

        $listeners = [
            'newMessageReceived' => 'onNewMessage',
            // Inbound message from client — fires for admins + assigned team members
            // "echo-private:user.{$userId}.inbox,.message.received" => 'onNewMessage', // cache-busting re-render
            // Outbound message sent by a team member — now also broadcast to admin
            // private inbox channels so the sidebar updates without the chat being open
            "echo-private:user.{$userId}.inbox,.message.sent"     => 'onNewMessage', // cache-busting re-render
            // Status update — bust cache and re-render so tick reflects new status even outside the chat.
            // "echo-private:user.{$userId}.inbox,.message.status"   => 'onMessageStatusUpdated',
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
                // $listeners["echo-presence:chat.{$this->activeConversationId},.message.received"] = 'onNewMessage';
                $listeners["echo-presence:chat.{$this->activeConversationId},.message.sent"]     = 'onNewMessage';
                $listeners["echo-presence:chat.{$this->activeConversationId},.media.shared"]     = 'onNewMessage';
                // $listeners["echo-presence:chat.{$this->activeConversationId},.message.status"]   = 'onMessageStatusUpdated';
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
    public function onNewMessage(): void
    {
        // Bust the message + conversation caches so the re-render always
        // fetches fresh data from the DB instead of serving a stale cache entry.
        $user = \Illuminate\Support\Facades\Auth::user();
        if ($this->activeConversationId && $user) {
            // Bust current user's message cache
            \Illuminate\Support\Facades\Cache::forget('msgs_' . $user->id . '_conv_' . $this->activeConversationId);
            // Also bust the shared conversation-level cache used by the webhook
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $this->activeConversationId);
            // Bust active conversation cache so updated_at / unread_count refresh
            \Illuminate\Support\Facades\Cache::forget('active_conv_' . $this->activeConversationId . '_' . $user->id);
        }
        if ($user) {
            // Bust conv_list for ALL status + assignment combos — a new message may
            // create a new conversation under a different filter than the current view.
            $assignmentFilters = ['all', 'mine', 'assigned', 'unassigned'];
            $statusFilters     = ['Open', 'Closed', 'all', 'tagged'];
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

        // Incrementing a public property forces Livewire 3 to re-render the component.
        $this->_refreshTick = ($this->_refreshTick ?? 0) + 1;
        $this->dispatch('scroll-to-bottom');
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
            \Illuminate\Support\Facades\Cache::forget('msgs_' . $user->id . '_conv_' . $this->activeConversationId);
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $this->activeConversationId);
            \Illuminate\Support\Facades\Cache::forget('active_conv_' . $this->activeConversationId . '_' . $user->id);
        }
        if ($user) {
            // Bust all conv_list combinations so new conversations appear regardless
            // of which status/assignment filter the user currently has active.
            $assignmentFilters = ['all', 'mine', 'assigned', 'unassigned'];
            $statusFilters     = ['Open', 'Closed', 'all', 'tagged'];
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
    public function sendMessage(WhatsAppService $waService): void
{
    Log::info('sendMessage called', ['internalNote' => $this->internalNote]);
    $this->validate([
        'messageBody'          => 'required|string|max:4096',
        'activeConversationId' => 'required|integer|exists:conversations,id',
    ]);

    $conversation = Conversation::with('contact')->findOrFail($this->activeConversationId);
    $this->authorizeConversationAccess($conversation);

    $quotedMessageId = $this->replyingToMessageId;
    $quotedMessage    = $quotedMessageId ? Message::find($quotedMessageId) : null;

    $message = Message::create([
        'conversation_id'    => $conversation->id,
        'sender_id'          => Auth::id(),
        'body'               => $this->messageBody,
        'type'               => 'text',
        'is_internal'        => $this->internalNote,
        'status'             => $this->internalNote ? null : 'sending',
        'quoted_message_id'  => $quotedMessage?->id,
    ]);

    $conversation->touch();

    $isInternal  = $this->internalNote;
    $messageBody = $this->messageBody;
    $quotedWaId  = $quotedMessage?->whatsapp_id; // needed for WA reply-context below

    $this->messageBody          = '';
    $this->internalNote         = false;
    $this->replyingToMessageId  = null; // ← clears the "stuck" banner immediately

    try {
        event(new \App\Events\MessageSent($message->load('sender', 'quotedMessage')));
    } catch (\Exception $e) {
        Log::error('MessageSent broadcast failed', ['error' => $e->getMessage()]);
    }

    if ($message->is_internal) {
        try {
            app(\App\Services\NotificationService::class)->notifyNewInternalNote($message);
        } catch (\Exception $e) {
            Log::error('Internal note notification failed', ['error' => $e->getMessage()]);
        }
    }

    $this->dispatch('scroll-to-bottom');

    $user = \Illuminate\Support\Facades\Auth::user();
    if ($user) {
        \Illuminate\Support\Facades\Cache::forget('msgs_' . $user->id . '_conv_' . $this->activeConversationId);
        $ck = 'conv_list_' . $user->id . '_' . $this->statusFilter . '_' . $this->assignmentFilter . '_' . md5($this->search) . '_count_' . $this->conversationsCount;
        \Illuminate\Support\Facades\Cache::forget($ck);
        foreach (['all', 'mine', 'assigned', 'unassigned'] as $__af) {
            \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $user->id . '_' . $__af);
        }
    }

    if (! $isInternal) {
        $messageId = $message->id;

        app()->terminating(function () use ($waService, $conversation, $messageBody, $messageId, $quotedWaId) {
            try {
                // Pass the quoted WA message id as context, if your WhatsAppService
                // supports it (see note below) — this makes it thread as an actual
                // WhatsApp reply on the recipient's phone, not just in your CRM.
                $response = $quotedWaId
                    ? $waService->sendMessage($this->resolveRecipient($conversation), $messageBody, $quotedWaId)
                    : $waService->sendMessage($this->resolveRecipient($conversation), $messageBody);

                $waId = $response['messages'][0]['id'] ?? null;
                if ($waId) {
                    $sentMessage = Message::find($messageId);
                    if ($sentMessage) {
                        $sentMessage->update(['whatsapp_id' => $waId, 'status' => 'sent']);
                        try {
                            event(new \App\Events\MessageStatusUpdated($sentMessage->fresh()));
                        } catch (\Exception $e) {
                            Log::error('MessageStatusUpdated broadcast failed', ['error' => $e->getMessage()]);
                        }
                    }
                }
            } catch (\Exception $e) {
                Log::error('WA sendMessage failed', ['error' => $e->getMessage(), 'conv' => $conversation->id]);
            }
        });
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

        $type = $this->mimeToWaType($mime);

        // ── Validate & store via service (deduplication, size check) ──
        try {
            $share = $mediaShareService->storeUploadedMedia(
                $file,
                $conversation,
                \Illuminate\Support\Facades\Auth::user(),
                ['expires_in_hours' => $this->shareExpiryHours]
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
                    'image'   => $waService->sendImageFile($recipient, $localPath, $caption),
                    'video'   => $waService->sendVideoFile($recipient, $localPath, $caption),
                    'audio'   => $waService->sendAudioFile($recipient, $localPath),
                    default   => $waService->sendDocumentFile($recipient, $localPath, $origName, $caption),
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
        $message = \App\Models\Message::findOrFail($messageId);

        if (! $message->media_url) {
            $this->dispatch('toast', type: 'error', message: 'This message has no media to forward.');
            return;
        }

        $this->forwardMessageId = $messageId;
        $this->forwardToConvId  = null;
        $this->showForwardModal = true;
    }

    public function closeForwardModal(): void
    {
        $this->showForwardModal = false;
        $this->forwardMessageId = null;
        $this->forwardToConvId  = null;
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

        // Validate: each message must exist and have media
        $valid = \App\Models\Message::whereIn('id', $ids)
            ->whereNotNull('media_url')
            ->pluck('id')
            ->toArray();

        if (empty($valid)) {
            $this->dispatch('toast', type: 'error', message: 'No media found in the selected message(s).');
            return;
        }

        $this->bulkShareMessageIds = $valid;
        $this->bulkShareTargetIds  = [];
        $this->bulkShareResults    = [];
        $this->showBulkShareModal  = true;
    }

    public function closeBulkShareModal(): void
    {
        $this->showBulkShareModal  = false;
        $this->bulkShareMessageIds = [];
        $this->bulkShareTargetIds  = [];
        $this->bulkShareResults    = [];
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
            $this->dispatch('toast', type: 'error', message: 'No media selected.');
            return;
        }

        if (empty($this->bulkShareTargetIds)) {
            $this->dispatch('toast', type: 'error', message: 'Please select at least one conversation.');
            return;
        }

        $user         = \Illuminate\Support\Facades\Auth::user();
        $sourceConvId = $this->activeConversationId;

        // Validate access to source conversation
        if ($sourceConvId) {
            $sourceConv = \App\Models\Conversation::findOrFail($sourceConvId);
            if (! $sourceConv->isAccessibleBy($user)) {
                $this->dispatch('toast', type: 'error', message: 'Access denied to source conversation.');
                return;
            }
        }

        $sourceMessages = \App\Models\Message::whereIn('id', $this->bulkShareMessageIds)
            ->whereNotNull('media_url')
            ->get();

        $results      = [];
        $successCount = 0;
        $failCount    = 0;

        foreach ($this->bulkShareTargetIds as $targetConvId) {
            $targetConv = \App\Models\Conversation::with('contact')->find($targetConvId);

            if (! $targetConv || ! $targetConv->isAccessibleBy($user)) {
                $results[$targetConvId] = 'failed';
                $failCount++;
                continue;
            }

            $convSuccess = true;

            foreach ($sourceMessages as $sourceMessage) {
                try {
                    // Re-use forwardMedia to deduplicate disk storage
                    $share = $mediaShareService->forwardMedia($sourceMessage, $targetConv, $user);

                    $meta      = $sourceMessage->meta_json ?? [];
                    $origName  = $meta['filename'] ?? basename($sourceMessage->media_url);
                    $mime      = $meta['mime_type'] ?? 'application/octet-stream';
                    $type      = \App\Models\MediaShare::mediaTypeFromMime($mime);
                    $publicUrl = $share->getPublicUrl();

                    $message = \App\Models\Message::create([
                        'conversation_id' => $targetConv->id,
                        'sender_id'       => $user->id,
                        'body'            => count($this->bulkShareMessageIds) > 1 ? '📎 Shared media' : '↩ Shared',
                        'type'            => $type,
                        'media_url'       => $share->storage_path ?? $sourceMessage->media_url,
                        'is_internal'     => false,
                        'meta_json'       => array_merge($meta, [
                            'is_forward'  => true,
                            'share_id'    => $share->id,
                            'bulk_shared' => count($this->bulkShareMessageIds) > 1,
                        ]),
                    ]);

                    $targetConv->touch();
                    $mediaShareService->linkMessage($share, $message);

                    // WhatsApp delivery
                    try {
                        $response = match ($type) {
                            'image'   => $waService->sendImageFile($this->resolveRecipient($targetConv), $share->getAbsolutePath()),
                            'video'   => $waService->sendVideoFile($this->resolveRecipient($targetConv), $share->getAbsolutePath(), ''),
                            'audio'   => $waService->sendAudioFile($this->resolveRecipient($targetConv), $share->getAbsolutePath()),
                            default   => $waService->sendDocumentFile($this->resolveRecipient($targetConv), $share->getAbsolutePath(), $share->original_filename ?? ''),
                        };
                        $waId = $response['messages'][0]['id'] ?? null;
                        if ($waId) {
                            $message->update(['whatsapp_id' => $waId, 'status' => 'sent']);
                            $share->markSent();
                        }
                    } catch (\Exception $e) {
                        \Illuminate\Support\Facades\Log::error('WA bulk-share delivery failed', [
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
                    } catch (\Exception $e) {
                    }
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error('Bulk share failed', [
                        'error'      => $e->getMessage(),
                        'target_conv' => $targetConvId,
                    ]);
                    $convSuccess = false;
                }
            }

            $results[$targetConvId] = $convSuccess ? 'sent' : 'failed';
            if ($convSuccess) $successCount++;
            else $failCount++;
        }

        $this->bulkShareResults = $results;

        $msg = $successCount > 0
            ? "Shared to {$successCount} conversation(s) successfully."
            : 'All shares failed. Please try again.';
        $type = $failCount === 0 ? 'success' : ($successCount > 0 ? 'warning' : 'error');

        $this->dispatch('toast', type: $type, message: $msg);

        // Keep modal open briefly so user can see the status ticks, then auto-close
        $this->dispatch('bulk-share-done');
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

        // Create the forwarded message
        $message = \App\Models\Message::create([
            'conversation_id' => $targetConv->id,
            'sender_id'       => $user->id,
            'body'            => '↩ Forwarded',
            'type'            => $type,
            'media_url'       => $share->storage_path ?? $sourceMessage->media_url,
            'is_internal'     => false,
            'meta_json'       => array_merge($meta, ['is_forward' => true, 'share_id' => $share->id]),
        ]);

        $targetConv->touch();
        $mediaShareService->linkMessage($share, $message);

        // WhatsApp delivery to the forwarded conversation's contact
        try {
            $response = match ($type) {
                'image'   => $waService->sendImageFile($this->resolveRecipient($targetConv), $share->getAbsolutePath()),
                'video'   => $waService->sendVideoFile($this->resolveRecipient($targetConv), $share->getAbsolutePath(), ''),
                'audio'   => $waService->sendAudioFile($this->resolveRecipient($targetConv), $share->getAbsolutePath()),
                default   => $waService->sendDocumentFile($this->resolveRecipient($targetConv), $share->getAbsolutePath(), $share->original_filename ?? ''),
            };
            $waId = $response['messages'][0]['id'] ?? null;
            if ($waId) {
                $message->update(['whatsapp_id' => $waId, 'status' => 'sent']);
                $share->markSent();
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
        $this->dispatch('toast', type: 'success', message: 'Media forwarded successfully.');
        $this->dispatch('scroll-to-bottom');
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
        return [0, 0];
    }

    $created = 0;
    $updated = 0;

    foreach ($contacts as $c) {
        if ($c['name'] === '') continue;

        $contact = \App\Models\Contact::firstOrNew(['phone' => $c['phone']]);
        $isNew = !$contact->exists;

        if ($isNew || empty($contact->name) || $contact->name === $c['phone']) {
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

            if ($isGroup) {
                $conversation = \App\Models\Conversation::firstOrCreate(
                    ['group_jid' => $jid],
                    ['contact_id' => null, 'is_group' => true, 'group_name' => $name, 'status' => 'Open']
                );
            } else {
                // Contact may already exist with a correct synced name from
                // syncContactsFromWhatsApp() above — only fall back to the
                // chat-list name if the contact is genuinely new.
                $contact = \App\Models\Contact::firstOrCreate(
                    ['phone' => $phone],
                    ['name' => $name ?: $phone]
                );
                if ($name && (empty($contact->name) || $contact->name === $phone)) {
                    $contact->update(['name' => $name]);
                }
                $conversation = \App\Models\Conversation::firstOrCreate(
                    ['contact_id' => $contact->id],
                    ['status' => 'Open']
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

        $assignmentFilters = ['all', 'mine', 'assigned', 'unassigned'];
        $statusFilters     = ['Open', 'Closed', 'all', 'tagged', 'Unread'];
        $searchHash        = md5($this->search);

        // Bust conv_list for all version numbers (0 to current+1)
        $currentVersion = \Illuminate\Support\Facades\Cache::get('contacts_sync_version_' . $userId, 0);
        foreach ($statusFilters as $sf) {
            foreach ($assignmentFilters as $af) {
                // Bust both un-versioned and versioned keys
                for ($v = 0; $v <= $currentVersion + 1; $v++) {
                    \Illuminate\Support\Facades\Cache::forget(
                        'conv_list_' . $userId . '_' . $sf . '_' . $af . '_' . $searchHash . '_v' . $v
                    );
                }
            }
        }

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

        $waService = app(WhatsAppService::class);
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
        $template = \App\Models\WhatsappTemplate::approved()->findOrFail($templateId);
        $this->templatePickerTemplateId = $templateId;

        $count = $template->getVariableCount();
        $examples = $template->body_examples ?? [];

        $vars = [];
        for ($i = 0; $i < $count; $i++) {
            $hint = $examples[$i] ?? '';
            $vars[] = \App\Models\WhatsappTemplate::sanitizeUtf8((string) $hint);
        }

        $this->templatePickerVariables = $vars;
        $this->templatePickerHeaderUrl = '';
    }

    public function sendApprovedTemplate(): void
    {
        if (!$this->templatePickerTemplateId || !$this->activeConversationId) {
            return;
        }

        $template = \App\Models\WhatsappTemplate::approved()->findOrFail($this->templatePickerTemplateId);
        $conversation = \App\Models\Conversation::with('contact')->findOrFail($this->activeConversationId);
        $this->authorizeConversationAccess($conversation);

        $templateService = app(\App\Services\WhatsAppTemplateService::class);

        // Create an optimistic "sending" message so UI responds instantly.
        $safeVars    = \App\Models\WhatsappTemplate::sanitizeUtf8Array($this->templatePickerVariables);
        $previewBody = $template->getPreviewBody($safeVars);
        $plainPreview = strip_tags(str_replace(['<strong>', '</strong>'], '', $previewBody));

        $message = \App\Models\Message::create([
            'conversation_id' => $conversation->id,
            'sender_id'       => \Illuminate\Support\Facades\Auth::id(),
            'body'            => "📋 Template: {$template->display_name}\n{$plainPreview}",
            'status'          => 'sending',
            'type'            => 'template',
        ]);

        $conversation->touch();
        try {
            event(new \App\Events\MessageSent($message->load('sender')));
        } catch (\Exception $e) {
        }

        $this->dispatch('scroll-to-bottom');
        $this->closeTemplatePicker();
        $this->dispatch('toast', type: 'success', message: "Template '{$template->display_name}' sent.");

        // Defer slow WA API call until after response is flushed.
        $messageId  = $message->id;
        $templateId = $template->id;
        $userId     = \Illuminate\Support\Facades\Auth::id();
        $recipient  = $this->resolveRecipient($conversation);
        $convId     = $conversation->id;
        $variables  = $this->templatePickerVariables;
        $headerUrl  = $this->templatePickerHeaderUrl;
        app()->terminating(function () use ($templateService, $template, $recipient, $variables, $headerUrl, $messageId, $templateId, $userId, $convId) {
            $result = $templateService->sendTemplateMessage($template, $recipient, $variables, ['url' => $headerUrl]);
            $msg = \App\Models\Message::find($messageId);
            if ($msg) {
                if ($result['success']) {
                    $msg->update(['whatsapp_id' => $result['wa_message_id'] ?? null, 'status' => 'sent']);
                    \App\Models\WhatsappTemplateUsage::create([
                        'template_id'    => $templateId,
                        'user_id'        => $userId,
                        'conversation_id' => $convId,
                        'recipient_phone' => $recipient,
                        'wa_message_id'  => $result['wa_message_id'] ?? null,
                        'variable_values' => $variables,
                        'delivery_status' => 'sent',
                        'sent_at'        => now(),
                    ]);
                } else {
                    $msg->update(['status' => 'failed']);
                }
                try {
                    event(new \App\Events\MessageStatusUpdated($msg->fresh()));
                } catch (\Exception $e) {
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
        $this->validate([
            'newContactName'  => 'required|string|max:255',
            'newContactPhone' => 'required|string|min:10|max:15',
            'newChatMessage'  => 'required|string|max:4096',
        ]);

        $phone   = preg_replace('/[^0-9]/', '', $this->newContactPhone);
        $contact = Contact::updateOrCreate(['phone' => $phone], ['name' => $this->newContactName]);

        $conversation = Conversation::where('contact_id', $contact->id)->where('status', 'Open')->first()
            ?? Conversation::create([
                'contact_id'      => $contact->id,
                'status'          => 'Open',
                'claimed_by'      => Auth::id(),
                'visibility_mode' => Conversation::VISIBILITY_PRIVATE,
            ]);

        try {
            $response = $waService->sendMessage($phone, $this->newChatMessage);
            $waId = $response['messages'][0]['id'] ?? null;
            if ($waId) {
                Message::create([
                    'conversation_id' => $conversation->id,
                    'sender_id'       => Auth::id(),
                    'body'            => $this->newChatMessage,
                    'whatsapp_id'     => $waId,
                    'status'          => 'sent',
                    'type'            => 'text',
                    'is_internal'     => false,
                ]);
                $conversation->touch();
            }
        } catch (\Exception $e) {
            Log::error('Failed to send message', ['error' => $e->getMessage()]);
        }

        $this->showNewChatModal = false;
        $this->newContactName   = '';
        $this->newContactPhone  = '';
        $this->newChatMessage   = '';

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

        $results = [];

        foreach ($contacts as $c) {
            $rawPhone = preg_replace('/[^0-9]/', '', $c['phone'] ?? '');
            if (!$rawPhone) continue;

            try {
                $contact = Contact::updateOrCreate(
                    ['phone' => $rawPhone],
                    ['name'  => trim($c['name'] ?? $rawPhone) ?: $rawPhone]
                );

                $conversation = Conversation::where('contact_id', $contact->id)
                    ->where('status', 'Open')
                    ->first()
                    ?? Conversation::create([
                        'contact_id'      => $contact->id,
                        'status'          => 'Open',
                        'claimed_by'      => Auth::id(),
                        'visibility_mode' => Conversation::VISIBILITY_PRIVATE,
                    ]);

                $response = $waService->sendMessage($rawPhone, $message);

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

    /**
     * Select a conversation and load its messages.
     */
    public function selectConversation($id): void
    {
        $conversation = Conversation::find($id);

        if (! $conversation || ! $conversation->isAccessibleBy(Auth::user())) {
            // Silently refuse — avoids leaking IDs in error messages
            $this->activeConversationId = null;
            $this->dispatch('scroll-to-bottom');
            return;
        }

        $this->activeConversationId = $id;
        $this->lastMessageId        = null;
        $this->messagesCount        = 40;

        $conversation->markRead();
        $this->markMessagesAsViewed($id, $conversation);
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

        \Illuminate\Support\Facades\Cache::forget(
            'conv_list_' . $userId . '_' . $this->statusFilter . '_' . $this->assignmentFilter . '_' . md5($this->search)
        );
        \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $userId . '_' . $this->assignmentFilter);
    }

    private function bustStatusCaches(): void
    {
        $userId = Auth::id();
        if (! $userId) {
            return;
        }

        foreach (['all', 'mine', 'assigned', 'unassigned'] as $__af) {
            \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $userId . '_' . $__af);
        }

        // Bust the row-list cache for both Open and Closed tabs (the
        // conversation just moved between them) across the assignment
        // filter/search combo currently in use.
        foreach (['Open', 'Closed', 'all', 'tagged', 'Unread'] as $status) {
            $cacheKey = 'conv_list_' . $userId . '_' . $status . '_' . $this->assignmentFilter . '_' . md5($this->search);
            \Illuminate\Support\Facades\Cache::forget($cacheKey);
        }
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

        if (is_null($conversation->claimed_by)) {
            $conversation->update(['claimed_by' => Auth::id()]);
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
            'claimed_by' => $firstAssigned ? $firstAssigned->id : null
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

            if (is_null($conversation->claimed_by)) {
                $conversation->update(['claimed_by' => $userId]);
            }

            \App\Jobs\SendAssignmentNotificationJob::dispatch('assigned', $conversationId, $userId, Auth::id());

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
            'claimed_by' => $firstAssigned ? $firstAssigned->id : null
        ]);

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
        $this->activeConversationId = null;
        $this->search               = '';
    }

    public function setAssignmentFilter(string $filter): void
    {
        // Team members can only filter within their assigned conversations.
        // They cannot access 'all', 'assigned', or 'unassigned' — those are admin-only.
        $allowedFilters = $this->isAdminUser()
            ? ['all', 'mine', 'assigned', 'unassigned']
            : ['mine'];   // team members only have one meaningful filter

        if (in_array($filter, $allowedFilters)) {
            $this->assignmentFilter     = $filter;
            $this->activeConversationId = null;
        }
    }

    public function addTag($contactId): void
    {
        $this->validate(['tagName' => 'required|string|max:20']);
        $contact = Contact::findOrFail($contactId);
        $tags    = $contact->tags ?? [];
        if (! in_array($this->tagName, $tags)) {
            $tags[] = $this->tagName;
            $contact->update(['tags' => $tags]);
        }
        $this->tagName = '';
    }

    public function removeTag($contactId, $tag): void
    {
        $contact = Contact::findOrFail($contactId);
        $tags    = array_values(array_filter($contact->tags ?? [], fn($t) => $t !== $tag));
        $contact->update(['tags' => $tags]);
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

    private function mimeToWaType(string $mime): string
    {
        if (str_starts_with($mime, 'image/')) return 'image';
        if (str_starts_with($mime, 'video/')) return 'video';
        if (str_starts_with($mime, 'audio/')) return 'audio';
        return 'document';
    }

    /* ─────────────────────────────────────────────────────────────
     |  Render
     |──────────────────────────────────────────────────────────── */
    public function render()
    {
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
                default      => null,  // 'all' — no extra clause
            };
        };

        // ── Build conversation list with access control ──────────
        $conversationsQuery = Conversation::select([
            'id',
            'contact_id',
            'status',
            'claimed_by',
            'unread_count',
            'visibility_mode',
            'is_group',
            'group_jid',
            'group_name',
            'updated_at',
        ])
            ->with([
                'contact:id,name,phone,avatar_url',
                'latestMessage:messages.id,messages.conversation_id,body,type,sender_id,is_internal,created_at,group_sender_name,group_sender_phone,meta_json',                'claimedBy:id,name',
                'assignedUsers:id,name',
            ])
            ->visibleTo($user)          // ← DB-level access scope
            ->tap($excludeChannels)     // Exclude WhatsApp Channels
            ->orderByDesc('updated_at');

        // Status filter — 'tagged' shows conversations assigned to the current user
        // (via conversation_user pivot), regardless of Open/Closed status.
        if ($this->statusFilter === 'tagged') {
            $conversationsQuery->whereHas('assignedUsers', fn($q) => $q->where('users.id', $user->id));
        } elseif ($this->statusFilter === 'Unread') {
            // Filter for unread conversations
            $conversationsQuery->where('unread_count', '>', 0);
        } else {
            if ($this->statusFilter !== 'all') {
                $conversationsQuery->where('status', $this->statusFilter);
            }
            // Assignment filter
            $conversationsQuery->tap($applyAssignmentFilter);
        }

        // Contact / group search
        if (trim($this->search) !== '') {
            $term = '%' . $this->search . '%';
            $conversationsQuery->where(function ($q) use ($term) {
                // Individual conversations: match by contact name or phone
                $q->whereHas(
                    'contact',
                    fn($sub) =>
                    $sub->where('name',  'like', $term)
                        ->orWhere('phone', 'like', $term)
                )
                    // Group conversations: match by group name or JID
                    ->orWhere('group_name', 'like', $term)
                    ->orWhere('group_jid',  'like', $term);
            });
        }

        // Ensure this exists at the top of your render method
        $contactsSyncVersion = \Illuminate\Support\Facades\Cache::get('contacts_sync_version_' . $user->id, 0);

        // Ensure the cache key includes the version
        $cacheKey = 'conv_list_' . $user->id . '_' . $this->statusFilter . '_' . $this->assignmentFilter . '_' . md5($this->search) . '_v' . $contactsSyncVersion . '_count_' . $this->conversationsCount;

        $conversations = \Illuminate\Support\Facades\Cache::remember($cacheKey, 15, fn() => $conversationsQuery->limit($this->conversationsCount)->get());

        // ── Active conversation (access-controlled) ───────────────
        $activeConversation = null;
        $messages           = collect();

        if ($this->activeConversationId) {
            // Cache the active conversation for 5s — it's loaded on every render()
            // triggered by polls, real-time events, and message sends. Conversation
            // metadata (contact name, assigned user, visibility) rarely changes
            // mid-session; 5s staleness is imperceptible.
            $convCacheKey       = 'active_conv_' . $this->activeConversationId . '_' . $user->id;
            $activeConversation = \Illuminate\Support\Facades\Cache::remember($convCacheKey, 5, function () {
                return Conversation::select([
                    'id',
                    'contact_id',
                    'status',
                    'claimed_by',
                    'unread_count',
                    'visibility_mode',
                    'is_group',
                    'group_jid',
                    'group_name',
                    'created_at',
                    'updated_at',
                ])
                    ->with(
                        'contact:id,name,phone,avatar_url,tags',
                        'claimedBy:id,name',
                        'assignedUsers:id,name'
                    )
                    ->find($this->activeConversationId);
            });

            // Guard: silently clear if the user lost access (e.g. reassigned).
            // Reuse the 30s cached access result from getListeners() to avoid
            // a duplicate DB query on every render().
            $accessCacheKey   = 'conv_access_' . $user->id . '_' . $this->activeConversationId;
            $isAccessible     = \Illuminate\Support\Facades\Cache::remember($accessCacheKey, 30, function () use ($activeConversation, $user) {
                return $activeConversation && $activeConversation->isAccessibleBy($user);
            });
            if (! $isAccessible) {
                \Illuminate\Support\Facades\Cache::forget($accessCacheKey);
                \Illuminate\Support\Facades\Cache::forget($convCacheKey);
                $this->activeConversationId = null;
                $activeConversation         = null;
            } else {
                // Run as a queued job so it doesn't block the chat from rendering
                \Illuminate\Support\Facades\Cache::remember('mark_viewed_' . $this->activeConversationId . '_' . Auth::id(), 10, function () use ($activeConversation) {
                    $this->markMessagesAsViewed($this->activeConversationId, $activeConversation);
                    return true;
                });

                // Per-user cache key: avoids sharing messages between different users
                // who may have different visibility and to prevent cross-user staleness.
                $messagesCacheKey = 'msgs_' . Auth::id() . '_conv_' . $this->activeConversationId . '_count_' . $this->messagesCount;

                $messages = \Illuminate\Support\Facades\Cache::remember(
    $messagesCacheKey,
    1,
    fn() => Message::with([
            'sender:id,name',
            'firstViewedBy:id,name',
            'quotedMessage:id,conversation_id,type,body,sender_id,group_sender_name',
            'quotedMessage.sender:id,name',
        ])
        ->select([
            'id',
            'conversation_id',
            'sender_id',
            'body',
            'type',
            'is_internal',
            'whatsapp_id',
            'media_url',
            'meta_json',
            'status',
            'first_viewed_by',
            'created_at',
            'group_sender_phone',
            'group_sender_name',
            'quoted_message_id',   // ← the missing column
        ])
        ->where('conversation_id', $this->activeConversationId)
        ->orderByDesc('created_at')
        ->orderByDesc('id')
        ->take($this->messagesCount)
        ->get()
        ->reverse()
        ->values()
);
            }

            $currentLastId = $messages->last()?->id;
            if ($currentLastId !== $this->lastMessageId) {
                $this->dispatch('scroll-to-bottom');
                $this->lastMessageId = $currentLastId;
            }
        }

        // ── Stats scoped by visibility ────────────────────────────
        // Cached briefly — these are just badge counts, a few seconds of
        // staleness is imperceptible but saves 2 COUNT queries on every click.
        $statsCacheKey = 'inbox_stats_' . $user->id . '_' . $this->assignmentFilter;
        // 30s is fine — badge counts (Open/Closed tabs) don't need sub-second freshness.
        // Inside render() in Inbox.php
        $stats = \Illuminate\Support\Facades\Cache::remember($statsCacheKey, 30, function () use ($user, $excludeChannels, $applyAssignmentFilter) {
            return [
                'open'   => Conversation::visibleTo($user)->tap($excludeChannels)->tap($applyAssignmentFilter)->where('status', 'Open')->count(),
                'unread' => Conversation::visibleTo($user)->tap($excludeChannels)->tap($applyAssignmentFilter)->where('unread_count', '>', 0)->count(),
                'closed' => Conversation::visibleTo($user)->tap($excludeChannels)->tap($applyAssignmentFilter)->where('status', 'Closed')->count(),
                'tagged' => Conversation::visibleTo($user)->tap($excludeChannels)->whereHas('assignedUsers', fn($q) => $q->where('users.id', $user->id))->count(),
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
            // Sanitize group fields
            $conv->setAttribute('group_name', $clean($conv->getRawOriginal('group_name')));
        }

        if ($activeConversation?->contact) {
            $activeConversation->contact->setAttribute('name',  $clean($activeConversation->contact->getRawOriginal('name')));
            $activeConversation->contact->setAttribute('phone', $clean($activeConversation->contact->getRawOriginal('phone')));
        }
        if ($activeConversation) {
            $activeConversation->setAttribute('group_name', $clean($activeConversation->getRawOriginal('group_name')));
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
        $forwardableConversations = $this->showForwardModal
            ? Conversation::with(['contact'])
            ->visibleTo($user)
            ->where('id', '!=', $this->activeConversationId ?? 0)
            ->orderByDesc('updated_at')
            ->get()
            : collect();


        // Preload source message previews for the bulk-share modal
        $bulkShareSourceMessages = collect();
        if ($this->showBulkShareModal && ! empty($this->bulkShareMessageIds)) {
            $bulkShareSourceMessages = \App\Models\Message::whereIn('id', $this->bulkShareMessageIds)
                ->whereNotNull('media_url')
                ->get();
        }

        return view('livewire.inbox', compact(
            'conversations',
            'activeConversation',
            'messages',
            'stats',
            'agents',
            'isAdmin',
            'mediaShares',
            'mediaShareCounts',
            'forwardableConversations',
            'bulkShareSourceMessages'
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

    /**
     * Delete a sent message from your own device view.
     */
    public function deleteMessage(int $messageId, WhatsAppService $waService): void
    {
        $message = Message::findOrFail($messageId);
        $conv    = Conversation::with('contact')->findOrFail($message->conversation_id);
        $this->authorizeConversationAccess($conv);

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
     * This sends blue ticks back to the customer.
     */
    public function markConversationRead(int $convId, WhatsAppService $waService): void
    {
        $conv = Conversation::with('contact')->findOrFail($convId);
        $this->authorizeConversationAccess($conv);

        $unread = Message::where('conversation_id', $convId)
            ->whereNull('sender_id')           // inbound only
            ->whereNotNull('whatsapp_id')
            ->where('status', '!=', 'read')
            ->get();

        foreach ($unread as $msg) {
            try {
                $waService->markMessageRead($msg->whatsapp_id, $this->resolveRecipient($conv));
                $msg->update(['status' => 'read']);
            } catch (\Exception $e) {
                Log::error('GoWA markRead failed', ['error' => $e->getMessage(), 'msg' => $msg->id]);
            }
        }

        $conv->update(['unread_count' => 0]);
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

        try {
            event(new \App\Events\MessageSent($message->load('sender')));
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::warning('MessageSent broadcast after edit failed', ['id' => $message->id]);
        }

        $this->cancelEditMessage();
        $this->dispatch('notify', [
            'type'    => 'success',
            'message' => 'Message updated.',
        ]);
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
        $type      = $this->mimeToWaType($mime);

        try {
            $share = $mediaShareService->storeUploadedMedia(
                $file,
                $conversation,
                \Illuminate\Support\Facades\Auth::user(),
                ['expires_in_hours' => $this->shareExpiryHours]
            );
        } catch (\InvalidArgumentException|\RuntimeException $e) {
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
                    'image'   => $waService->sendImageFile($recipient, $localPath, $job['caption']),
                    'video'   => $waService->sendVideoFile($recipient, $localPath, $job['caption']),
                    'audio'   => $waService->sendAudioFile($recipient, $localPath),
                    default   => $waService->sendDocumentFile($recipient, $localPath, $job['origName'], $job['caption']),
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
    $conversation = \App\Models\Conversation::findOrFail($conversationId);
    // Optional: authorize, e.g. $this->authorize('delete', $conversation);

    if ($this->activeConversationId === $conversationId) {
        $this->activeConversationId = null;
        $this->activeConversation = null;
    }

    $conversation->delete(); // swap for $conversation->update(['deleted_at' => now()]) if you soft-delete/archive instead

    session()->flash('message', 'Chat deleted.');
}

public function clearConversation(int $conversationId)
{
    $conversation = \App\Models\Conversation::findOrFail($conversationId);
    $conversation->messages()->delete();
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
    \App\Models\Conversation::findOrFail($conversationId)->update(['unread_count' => 1]);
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
}