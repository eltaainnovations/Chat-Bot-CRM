<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\WithFileUploads;
use App\Services\WhatsAppService;
use App\Models\WhatsAppStatusRecord;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;

#[Layout('layouts.whatsapp')]
class WhatsAppStatus extends Component
{
    use WithFileUploads;

    public bool   $isDeviceConnected = false;

    public string $statusType = 'text'; // text, image, video
    public string $textContent = '';
    public string $textBgColor = '#00A884';
    public $mediaFile = null;
    public string $caption = '';
    public bool $isRecurring = false;

    // Line / Device selector
    public string $targetLine = 'all'; // 'all' or phone_number / device_id

    // Scheduling properties
    public bool $isScheduled = false;
    public string $scheduledAt = '';

    // Filters & Search
    public string $search = '';
    public string $filterType = 'active'; // active (default 24h), all, three_days, scheduled, text, image, video, recurring

    // Single Story viewer modal
    public ?int $viewingStatusId = null;

    // 3-Day Story viewer playlist modal
    public bool $showThreeDayModal = false;
    public array $threeDayStories = [];
    public int $threeDayCurrentIndex = 0;

    public function isWhatsAppConnected(bool $allowLiveSync = true): bool
    {
        return \App\Models\WhatsAppDevice::isAnyDeviceConnected($allowLiveSync);
    }

    public function isAdminUser(): bool
    {
        $user = auth()->user();
        return $user && ($user->hasRole('Super Admin') || $user->hasRole('Admin'));
    }

    #[On('wa-connection-changed')]
    #[On('wa-disconnected')]
    #[On('wa-connected')]
    public function handleConnectionStatusChanged($status = null): void
    {
        $this->isDeviceConnected = $this->isWhatsAppConnected();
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

    protected function ensureDeviceColumnsExist(): void
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::hasColumn('whatsapp_status_records', 'device_id')) {
                \Illuminate\Support\Facades\Schema::table('whatsapp_status_records', function ($table) {
                    $table->string('device_id')->nullable()->after('whatsapp_id')->index();
                    $table->string('connected_phone')->nullable()->after('device_id')->index();
                });
            }
        } catch (\Throwable $e) {}
    }

    public function selectTargetLine(string $line): void
    {
        $this->targetLine = $line;
    }

    public function getTargetDevices(): \Illuminate\Support\Collection
    {
        $all = \App\Models\WhatsAppDevice::where('status', 'connected')->orderBy('slot_number')->get();

        if ($all->isEmpty()) {
            return collect();
        }

        if ($this->targetLine === 'all') {
            return $all;
        }

        $filtered = $all->filter(function ($dev) {
            return (string)$dev->phone_number === (string)$this->targetLine
                || (string)$dev->device_id === (string)$this->targetLine
                || (string)$dev->slot_number === (string)$this->targetLine;
        });

        if ($filtered->isNotEmpty()) {
            return $filtered->values();
        }

        return collect([$all->first()]);
    }

    public function mount(): void
    {
        $this->ensureDeviceColumnsExist();
        $this->isDeviceConnected = $this->isWhatsAppConnected();
        // Default scheduled time to 1 hour from now
        $this->scheduledAt = now()->addHour()->format('Y-m-d\TH:i');

        // Select the first connected line by default (matching the UI screenshot), or 'all' if none
        $firstDev = \App\Models\WhatsAppDevice::where('status', 'connected')->orderBy('slot_number')->first();
        $this->targetLine = $firstDev ? ($firstDev->phone_number ?: $firstDev->device_id) : 'all';

        // Check and dispatch any due scheduled statuses
        $this->checkDueScheduledStatuses();
    }

    public function setStatusType(string $type): void
    {
        $this->statusType = in_array($type, ['text', 'image', 'video'], true) ? $type : 'text';
        $this->resetValidation();
    }

    public function setBgColor(string $color): void
    {
        $this->textBgColor = $color;
    }

    public function setFilter(string $filter): void
    {
        $this->filterType = $filter;
    }

    public function toggleSchedule(): void
    {
        $this->isScheduled = !$this->isScheduled;
        if ($this->isScheduled && empty($this->scheduledAt)) {
            $this->scheduledAt = now()->addHour()->format('Y-m-d\TH:i');
        }
    }

    public function setSchedulePreset(string $preset): void
    {
        $now = now();
        switch ($preset) {
            case '+1h':
                $this->scheduledAt = $now->copy()->addHour()->format('Y-m-d\TH:i');
                break;
            case 'tonight':
                $target = $now->copy()->setHour(20)->setMinute(0)->setSecond(0);
                if ($target->isPast()) {
                    $target->addDay();
                }
                $this->scheduledAt = $target->format('Y-m-d\TH:i');
                break;
            case 'tomorrow_morning':
                $this->scheduledAt = $now->copy()->addDay()->setHour(9)->setMinute(0)->setSecond(0)->format('Y-m-d\TH:i');
                break;
            case 'tomorrow_evening':
                $this->scheduledAt = $now->copy()->addDay()->setHour(18)->setMinute(0)->setSecond(0)->format('Y-m-d\TH:i');
                break;
            default:
                $this->scheduledAt = $now->copy()->addHour()->format('Y-m-d\TH:i');
                break;
        }
        $this->isScheduled = true;
    }

    public function openViewer(int $id): void
    {
        $this->viewingStatusId = $id;
    }

    public function closeViewer(): void
    {
        $this->viewingStatusId = null;
    }

    /**
     * Load all stories published in the last 3 days and launch the story slideshow.
     */
    public function openThreeDayStories(): void
    {
        $records = WhatsAppStatusRecord::with('user')
            ->where('status', 'published')
            ->where('created_at', '>=', now()->subDays(3))
            ->orderBy('created_at', 'asc')
            ->get();

        if ($records->isEmpty()) {
            $this->dispatch('toast', message: 'No status stories found in the last 3 days.', type: 'info');
            return;
        }

        $this->threeDayStories = $records->map(function ($s) {
            return [
                'id'           => $s->id,
                'type'         => $s->type,
                'content'      => $s->content,
                'media_url'    => $s->type !== 'text' ? Storage::url($s->content) : null,
                'caption'      => $s->caption,
                'user_name'    => $s->user_id === auth()->id() ? 'You' : ($s->user->name ?? 'Team Member'),
                'user_initial' => strtoupper(substr($s->user?->name ?? 'A', 0, 1)),
                'created_at'   => $s->created_at->format('M d, h:i A'),
                'created_ago'  => $s->created_at->diffForHumans(),
                'is_active'    => $s->created_at->diffInHours(now()) < 24,
            ];
        })->values()->toArray();

        $this->threeDayCurrentIndex = 0;
        $this->showThreeDayModal    = true;
    }

    public function closeThreeDayStories(): void
    {
        $this->showThreeDayModal    = false;
        $this->threeDayStories      = [];
        $this->threeDayCurrentIndex = 0;
    }

    public function uploadStatus()
    {
        if (! $this->isDeviceConnected || ! $this->isWhatsAppConnected()) {
            $this->dispatch('toast', message: 'WhatsApp device is disconnected. Please connect in Settings to publish status updates.', type: 'error');
            return;
        }

        $validationRules = [
            'statusType'  => 'required|in:text,image,video',
            'textContent' => 'required_if:statusType,text|max:1000',
            'isRecurring' => 'boolean',
            'isScheduled' => 'boolean',
            'caption'     => 'nullable|string|max:500',
            'mediaFile'   => [
                'nullable',
                'required_if:statusType,image,video',
                'file',
                'max:25600', // 25MB max
                function ($attribute, $value, $fail) {
                    if ($this->statusType === 'video' && $value) {
                        $ext = strtolower($value->getClientOriginalExtension());
                        if (!in_array($ext, ['mp4', 'mkv', 'avi', 'mov', 'webm'])) {
                            $fail('The WhatsApp engine requires MP4, MKV, AVI, MOV, or WebM video format.');
                        }
                    }
                }
            ],
        ];

        if ($this->isScheduled) {
            $validationRules['scheduledAt'] = 'required|date';
        }

        $this->validate($validationRules);

        // Validate future date if scheduled (allow 1 min grace for browser/server seconds offset)
        if ($this->isScheduled) {
            $parsedSchedule = Carbon::parse($this->scheduledAt);
            if ($parsedSchedule->isBefore(now()->subMinute())) {
                $this->addError('scheduledAt', 'Scheduled time must be in the future.');
                return;
            }
        }

        $targetDevices = $this->getTargetDevices();
        if ($targetDevices->isEmpty()) {
            $this->dispatch('toast', message: 'No connected WhatsApp line found. Please connect in Settings.', type: 'error');
            return;
        }

        // ── Case A: Save as Scheduled Status ────────────────────────────────
        if ($this->isScheduled) {
            try {
                $scheduleDate = Carbon::parse($this->scheduledAt);
                $mediaPath = ($this->statusType === 'text') ? null : $this->mediaFile->store('status_media', 'public');
                $statusService = app(\App\Services\WhatsAppStatusService::class);
                $scheduledCount = 0;

                foreach ($targetDevices as $dev) {
                    $recordData = [
                        'whatsapp_id'      => null,
                        'device_id'        => $dev->device_id,
                        'connected_phone'  => $dev->phone_number,
                        'type'             => $this->statusType,
                        'content'          => ($this->statusType === 'text') ? $this->textContent : $mediaPath,
                        'caption'          => ($this->statusType === 'text') ? ($this->textBgColor ?: '#00A884') : $this->caption,
                        'user_id'          => auth()->id(),
                        'is_recurring'     => $this->isRecurring,
                        'recurring_days'   => 3,
                        'recurring_until'  => $this->isRecurring ? $scheduleDate->copy()->addDays(3) : null,
                        'repost_count'     => 1,
                        'status'           => 'scheduled',
                        'scheduled_at'     => $scheduleDate,
                        'last_reposted_at' => null,
                    ];

                    $record = WhatsAppStatusRecord::create($recordData);

                    // If scheduled time is right now or already due, send immediately
                    if ($scheduleDate->lessThanOrEqualTo(now()->addSeconds(5))) {
                        $statusService->send($record);
                    } else {
                        // Dispatch delayed queue job to queue worker
                        \App\Jobs\SendScheduledStatusJob::dispatch($record->id)->delay($scheduleDate);
                    }
                    $scheduledCount++;
                }

                $firstDevName = $targetDevices->first()->display_name ?: ('Slot #' . $targetDevices->first()->slot_number);
                $lineLabel = ($this->targetLine === 'all' && $scheduledCount > 1) ? "all {$scheduledCount} lines" : $firstDevName;

                $this->dispatch('toast', message: "Status scheduled on {$lineLabel} for " . $scheduleDate->format('M d, Y h:i A') . "!", type: 'success');

                // Reset composer
                $this->reset(['textContent', 'mediaFile', 'caption', 'isRecurring', 'isScheduled']);
                $this->scheduledAt = now()->addHour()->format('Y-m-d\TH:i');
                $this->textBgColor = '#00A884';

            } catch (\Exception $e) {
                $this->dispatch('toast', message: 'Failed to schedule status: ' . $e->getMessage(), type: 'error');
            }

            return;
        }

        // ── Case B: Immediate Broadcast ────────────────────────────────────
        try {
            $mediaPath = ($this->statusType === 'text') ? null : $this->mediaFile->store('status_media', 'public');
            $fullPath  = $mediaPath ? storage_path('app/public/' . $mediaPath) : null;
            $successCount = 0;
            $lastError = null;

            foreach ($targetDevices as $dev) {
                $waService = app(WhatsAppService::class)->forDevice($dev->device_id);
                $response  = null;

                try {
                    if ($this->statusType === 'text') {
                        $response = $waService->sendMessage('status@broadcast', $this->textContent);
                    } elseif ($this->statusType === 'image') {
                        $response = $waService->sendImageFile('status@broadcast', $fullPath, $this->caption);
                    } elseif ($this->statusType === 'video') {
                        $response = $waService->sendVideoFile('status@broadcast', $fullPath, $this->caption);
                    }

                    $errorMsg = $this->extractGowaError($response);
                    if ($errorMsg) {
                        throw new \Exception($errorMsg);
                    }

                    $newWhatsappId = $response['messages'][0]['id']
                        ?? $response['_gowa']['results']['message_id']
                        ?? null;

                    WhatsAppStatusRecord::create([
                        'whatsapp_id'      => $newWhatsappId,
                        'device_id'        => $dev->device_id,
                        'connected_phone'  => $dev->phone_number,
                        'type'             => $this->statusType,
                        'content'          => ($this->statusType === 'text') ? $this->textContent : $mediaPath,
                        'caption'          => ($this->statusType === 'text') ? ($this->textBgColor ?: '#00A884') : $this->caption,
                        'user_id'          => auth()->id(),
                        'is_recurring'     => $this->isRecurring,
                        'recurring_days'   => 3,
                        'recurring_until'  => $this->isRecurring ? now()->addDays(3) : null,
                        'repost_count'     => 1,
                        'status'           => 'published',
                        'last_reposted_at' => now(),
                    ]);

                    $successCount++;
                } catch (\Throwable $devEx) {
                    $lastError = $devEx->getMessage();
                    \Illuminate\Support\Facades\Log::error("Failed to broadcast status to line #{$dev->slot_number} ({$dev->device_id}): " . $devEx->getMessage());
                }
            }

            if ($successCount > 0) {
                $firstDevName = $targetDevices->first()->display_name ?: ('Slot #' . $targetDevices->first()->slot_number);
                $lineLabel = ($this->targetLine === 'all' && $successCount > 1) ? "all {$successCount} lines" : $firstDevName;

                $this->dispatch('toast', message: "Status broadcasted to WhatsApp on {$lineLabel} successfully!", type: 'success');

                // Reset fields
                $this->reset(['textContent', 'mediaFile', 'caption', 'isRecurring', 'isScheduled']);
                $this->scheduledAt = now()->addHour()->format('Y-m-d\TH:i');
                $this->textBgColor = '#00A884';
            } else {
                throw new \Exception($lastError ?: 'Failed to upload status.');
            }

        } catch (\Exception $e) {
            $this->dispatch('toast', message: 'Failed to upload status: ' . $e->getMessage(), type: 'error');
        }
    }

    /**
     * Dispatch a scheduled status immediately without waiting for its scheduled time.
     */
    public function sendScheduledNow(int $id)
    {
        $status        = WhatsAppStatusRecord::findOrFail($id);
        $statusService = app(\App\Services\WhatsAppStatusService::class);

        if ($statusService->send($status)) {
            $this->dispatch('toast', message: 'Scheduled status broadcasted to WhatsApp now!', type: 'success');
        } else {
            $err = $status->fresh()->error_message ?: 'Failed to dispatch scheduled status.';
            $this->dispatch('toast', message: $err, type: 'error');
        }
    }

    /**
     * Automatically poll and dispatch any due scheduled WhatsApp status updates.
     */
    public function checkDueScheduledStatuses(): void
    {
        if (WhatsAppStatusRecord::where('status', 'scheduled')->where('scheduled_at', '<=', now())->exists()) {
            try {
                $count = app(\App\Services\WhatsAppStatusService::class)->sendDueScheduledStatuses();
                if ($count > 0) {
                    $this->dispatch('toast', message: "{$count} scheduled status(es) published to WhatsApp!", type: 'success');
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('checkDueScheduledStatuses error: ' . $e->getMessage());
            }
        }
    }

    /**
     * Extract a human-readable error message from a GoWA API response.
     */
    private function extractGowaError(?array $response): ?string
    {
        if ($response === null) {
            return 'No response from WhatsApp API.';
        }

        $gowa       = $response['_gowa'] ?? [];
        $httpStatus = $gowa['http_status'] ?? 200;

        if ($httpStatus >= 400) {
            $msg = $gowa['message']
                ?? $gowa['error']
                ?? (isset($gowa['errors'][0]) ? $gowa['errors'][0] : null)
                ?? ($gowa['results']['message'] ?? null)
                ?? ($gowa['results']['error']   ?? null)
                ?? null;

            if ($msg && is_string($msg)) {
                return $msg;
            }

            return "WhatsApp API returned HTTP {$httpStatus}. "
                 . "Please check your phone's WhatsApp Status Privacy settings: "
                 . "WhatsApp → Settings → Privacy → Status → select 'My Contacts'.";
        }

        if (!empty($gowa['error'])) {
            return is_string($gowa['error']) ? $gowa['error'] : 'WhatsApp API error';
        }

        if (
            isset($gowa['code']) &&
            $gowa['code'] !== 'SUCCESS' &&
            $gowa['code'] !== 200 &&
            $gowa['code'] !== '200'
        ) {
            $msg = $gowa['message'] ?? $gowa['error'] ?? null;
            return $msg ? (string) $msg : "WhatsApp API error (code: {$gowa['code']})";
        }

        return null;
    }

    public function repostStatus(int $id)
    {
        $status = WhatsAppStatusRecord::findOrFail($id);
        $wa = app(WhatsAppService::class);
        if (!empty($status->device_id)) {
            $wa = $wa->forDevice($status->device_id);
        } elseif (!empty($status->connected_phone)) {
            $wa = $wa->forPhone($status->connected_phone);
        }

        try {
            if ($status->type === 'text') {
                $response = $wa->sendMessage('status@broadcast', $status->content);
            } else {
                $fullPath = storage_path('app/public/' . $status->content);
                if (!file_exists($fullPath)) {
                    throw new \Exception('Media file not found in storage');
                }
                if ($status->type === 'image') {
                    $response = $wa->sendImageFile('status@broadcast', $fullPath, $status->caption ?? '');
                } else {
                    $response = $wa->sendVideoFile('status@broadcast', $fullPath, $status->caption ?? '');
                }
            }

            $errorMsg = $this->extractGowaError($response);
            if ($errorMsg) {
                throw new \Exception($errorMsg);
            }

            $newWhatsappId = $response['messages'][0]['id']
                ?? $response['_gowa']['results']['message_id']
                ?? $status->whatsapp_id;

            $status->update([
                'status'           => 'published',
                'whatsapp_id'      => $newWhatsappId,
                'last_reposted_at' => now(),
                'created_at'       => now(),
            ]);

            $this->dispatch('toast', message: 'Status reposted to WhatsApp broadcast!', type: 'success');
        } catch (\Exception $e) {
            $this->dispatch('toast', message: 'Failed to repost status: ' . $e->getMessage(), type: 'error');
        }
    }

    public function toggleRecurring(int $id)
    {
        $status = WhatsAppStatusRecord::findOrFail($id);
        $newVal = !$status->is_recurring;
        $status->update([
            'is_recurring'     => $newVal,
            'recurring_days'   => 3,
            'recurring_until'  => $newVal ? now()->addDays(3) : null,
            'repost_count'     => $newVal ? max(1, $status->repost_count ?? 1) : 1,
        ]);
        $this->dispatch('toast', message: $newVal ? 'Auto-repeat for 3 days enabled (keeps status live for 3 days)' : 'Auto-repeat disabled', type: 'info');
    }

    public function deleteStatus(int $id)
    {
        $status = WhatsAppStatusRecord::findOrFail($id);

        try {
            if ($status->whatsapp_id) {
                $wa = app(WhatsAppService::class);
                if (!empty($status->device_id)) {
                    $wa = $wa->forDevice($status->device_id);
                } elseif (!empty($status->connected_phone)) {
                    $wa = $wa->forPhone($status->connected_phone);
                }
                $wa->revokeMessage($status->whatsapp_id, 'status@broadcast');
            }
            if ($status->type !== 'text' && $status->content) {
                @unlink(storage_path('app/public/' . $status->content));
            }
            $status->delete();

            if ($this->viewingStatusId === $id) {
                $this->viewingStatusId = null;
            }

            $this->dispatch('toast', message: 'Status deleted successfully', type: 'success');
        } catch (\Exception $e) {
            $this->dispatch('toast', message: 'Failed to delete status: ' . $e->getMessage(), type: 'error');
        }
    }

    public function render()
    {
        // Check and dispatch any due scheduled statuses on each render/poll
        $this->checkDueScheduledStatuses();

        $query = WhatsAppStatusRecord::with(['user', 'device']);

        // Order: Scheduled items by scheduled_at asc (soonest first), Published by latest
        if ($this->filterType === 'scheduled') {
            $query->where('status', 'scheduled')->orderBy('scheduled_at', 'asc');
        } else {
            $query->latest();
        }

        // Search
        if (!empty($this->search)) {
            $s = trim($this->search);
            $query->where(function ($q) use ($s) {
                $q->where('content', 'like', "%{$s}%")
                  ->orWhere('caption', 'like', "%{$s}%");
            });
        }

        // Filter
        if ($this->filterType === 'scheduled') {
            $query->where('status', 'scheduled');
        } elseif ($this->filterType === 'active') {
            $query->where('status', 'published')->where('created_at', '>=', now()->subHours(24));
        } elseif ($this->filterType === 'three_days') {
            $query->where('status', 'published')->where('created_at', '>=', now()->subDays(3));
        } elseif ($this->filterType === 'recurring') {
            $query->where('is_recurring', true);
        } elseif (in_array($this->filterType, ['text', 'image', 'video'], true)) {
            $query->where('type', $this->filterType);
        }

        $statuses = $query->paginate(24);

        // Stats summary
        $stats = [
            'total'      => WhatsAppStatusRecord::count(),
            'active'     => WhatsAppStatusRecord::where('status', 'published')->where('created_at', '>=', now()->subHours(24))->count(),
            'three_days' => WhatsAppStatusRecord::where('status', 'published')->where('created_at', '>=', now()->subDays(3))->count(),
            'scheduled'  => WhatsAppStatusRecord::where('status', 'scheduled')->count(),
            'recurring'  => WhatsAppStatusRecord::where('is_recurring', true)->count(),
            'media'      => WhatsAppStatusRecord::whereIn('type', ['image', 'video'])->count(),
        ];

        $viewingStatus = $this->viewingStatusId ? WhatsAppStatusRecord::with('user')->find($this->viewingStatusId) : null;
        $connectedDevices = \App\Models\WhatsAppDevice::where('status', 'connected')->orderBy('slot_number')->get();
        $this->isDeviceConnected = $this->isWhatsAppConnected();
        $isAdmin = $this->isAdminUser();

        return view('livewire.whatsapp-status', [
            'statuses'         => $statuses,
            'stats'            => $stats,
            'viewingStatus'    => $viewingStatus,
            'isAdmin'          => $isAdmin,
            'connectedDevices' => $connectedDevices,
            'targetLine'       => $this->targetLine,
        ]);
    }
}
