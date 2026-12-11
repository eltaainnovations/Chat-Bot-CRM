<?php

namespace App\Livewire;

use Livewire\Component;
use App\Models\Conversation;
use App\Models\Contact;
use App\Jobs\ExportChatJob;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Carbon\Carbon;

/**
 * ExportChat Livewire Component
 *
 * Handles the Export Chat modal — selecting export scope, format, and date range,
 * then dispatching the appropriate job or direct export response.
 *
 * Usage (in inbox.blade.php or any Blade layout):
 *   @livewire('export-chat')
 *
 * Trigger from other Livewire components:
 *   $this->dispatch('openExportModal');
 *   $this->dispatch('openExportModal', conversationId: 42);
 */
class ExportChat extends Component
{
    // ── Modal visibility ──────────────────────────────────────────
    public bool $showModal = false;

    // ── Scope: 'single' | 'all' ────────────────────────────────────
    public string $exportScope = 'single';

    // ── When scope = 'single', this is pre-filled if opened from a conv ──
    public ?int $conversationId = null;

    // ── Format: 'pdf' | 'excel' | 'csv' | 'txt' ─────────────────
    public string $exportFormat = 'pdf';

    // ── Filters ───────────────────────────────────────────────────
    public string $dateFrom    = '';
    public string $dateTo      = '';
    public string $contactSearch = '';
    public ?int   $contactId   = null;

    // ── UI state ──────────────────────────────────────────────────
    public bool   $isExporting    = false;
    public bool   $exportComplete = false;
    public string $exportError    = '';
    public string $exportJobId    = '';

    // ── Contact search results (for 'all' scope contact filter) ───
    public array $contactResults = [];

    /* ─────────────────────────────────────────────────────────────
     |  Listeners
     |──────────────────────────────────────────────────────────── */
    protected function getListeners(): array
    {
        return [
            'openExportModal'  => 'openModal',
            'exportJobComplete' => 'handleJobComplete',
        ];
    }

    /* ─────────────────────────────────────────────────────────────
     |  Open / Close
     |──────────────────────────────────────────────────────────── */
    public function openModal(
        mixed $conversationId = null,
        ?string $name = null,
        ?string $phone = null,
        ?string $status = null
    ): void
    {
        // Alpine's $dispatch passes payload as an associative array:
        // $dispatch('openExportModal', { conversationId: 19 }) → ['conversationId' => 19]
        // Livewire's $this->dispatch() passes the value directly as an int.
        // Handle both forms.
        if (is_array($conversationId)) {
            $conversationId = $conversationId['conversationId'] ?? null;
        }
        $conversationId = $conversationId ? (int) $conversationId : null;
        $this->reset([
            'exportScope', 'exportFormat', 'dateFrom', 'dateTo',
            'contactSearch', 'contactId', 'isExporting', 'exportComplete',
            'exportError', 'exportJobId', 'contactResults',
        ]);

        $this->exportFormat = 'pdf';
        $this->exportScope  = 'single';

        if ($conversationId) {
            $conv = Conversation::find($conversationId);
            if ($conv && $conv->isAccessibleBy(Auth::user())) {
                $this->conversationId = $conversationId;
                $this->exportScope    = 'single';
            }
        } else {
            $this->conversationId = null;
            // Default to 'all' when opened without a specific conversation
            $this->exportScope = 'all';
        }

        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    /* ─────────────────────────────────────────────────────────────
     |  Contact typeahead search (used when scope = all)
     |──────────────────────────────────────────────────────────── */
    public function updatedContactSearch(string $value): void
    {
        if (strlen($value) < 2) {
            $this->contactResults = [];
            return;
        }

        $this->contactResults = Contact::query()
            ->where(function ($q) use ($value) {
                $q->where('name', 'like', "%{$value}%")
                  ->orWhere('phone', 'like', "%{$value}%");
            })
            ->limit(8)
            ->get(['id', 'name', 'phone'])
            ->toArray();
    }

    public function selectContact(int $id, string $name): void
    {
        $this->contactId      = $id;
        $this->contactSearch  = $name;
        $this->contactResults = [];
    }

    public function clearContact(): void
    {
        $this->contactId      = null;
        $this->contactSearch  = '';
        $this->contactResults = [];
    }

    /* ─────────────────────────────────────────────────────────────
     |  Validation rules
     |──────────────────────────────────────────────────────────── */
    protected function rules(): array
    {
        return [
            'exportScope'  => 'required|in:single,all',
            'exportFormat' => 'required|in:pdf,excel',
            'dateFrom'     => 'nullable|date',
            'dateTo'       => 'nullable|date|after_or_equal:dateFrom',
        ];
    }

    /* ─────────────────────────────────────────────────────────────
     |  Trigger Export
     |──────────────────────────────────────────────────────────── */
    public function triggerExport(?string $scope = null, ?string $format = null, ?int $conversationId = null): void
    {
        if ($scope && in_array($scope, ['single', 'all'], true)) {
            $this->exportScope = $scope;
        }
        if ($format && in_array($format, ['pdf', 'excel'], true)) {
            $this->exportFormat = $format;
        }
        if ($conversationId && $this->exportScope === 'single') {
            $conv = Conversation::find($conversationId);
            if ($conv && $conv->isAccessibleBy(Auth::user())) {
                $this->conversationId = $conversationId;
            }
        }

        $this->validate();

        $this->exportError    = '';
        $this->exportComplete = false;
        $this->isExporting    = true;

        $user   = Auth::user();
        $isAdmin = $user->hasRole('Super Admin') || $user->hasRole('Admin');

        // Build query constraints
        $params = [
            'scope'           => $this->exportScope,
            'format'          => $this->exportFormat,
            'conversation_id' => $this->exportScope === 'single' ? $this->conversationId : null,
            'contact_id'      => $this->contactId,
            'date_from'       => $this->dateFrom ?: null,
            'date_to'         => $this->dateTo   ?: null,
            'user_id'         => $user->id,
            'is_admin'        => $isAdmin,
        ];

        // Count how many conversations will be exported
        $count = $this->estimateConversationCount($params, $isAdmin);

        // For large exports (> 20 conversations), dispatch a background job
        // and notify via email / notification when done.
        if ($count > 20 && $this->exportScope === 'all') {
            $job = new ExportChatJob($params);
            $batch = Bus::batch([$job])
                ->name('chat-export-' . $user->id . '-' . now()->timestamp)
                ->dispatch();

            $this->exportJobId    = $batch->id;
            $this->isExporting    = false;
            $this->exportComplete = true;

            // Let the UI show the "queued" state
            $this->dispatch('exportQueued', jobId: $batch->id);
            return;
        }

        // For small exports, stream directly via a signed download URL
        $token = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'chat.export.download',
            now()->addMinutes(5),
            $params
        );

        $this->isExporting    = false;
        $this->exportComplete = true;

        // Fire a real browser window event so Alpine's x-on:trigger-download.window
        // handler can hear it. Livewire's $this->dispatch() fires a Livewire event,
        // NOT a native DOM event — Alpine .window listeners can't hear those.
        // After 1.5 s smoothly close the modal via Alpine transition.
        $this->js("
            window.dispatchEvent(new CustomEvent('trigger-download', { detail: { url: " . json_encode($token) . " } }));
            setTimeout(() => {
                window.dispatchEvent(new CustomEvent('close-export-modal'));
                \$wire.closeModal();
            }, 1500);
        "); 
    }

    /* ─────────────────────────────────────────────────────────────
     |  Estimate how many conversations match the current filters
     |──────────────────────────────────────────────────────────── */
    private function estimateConversationCount(array $params, bool $isAdmin): int
    {
        $query = Conversation::query();

        if (!$isAdmin) {
            $query->visibleTo(Auth::user());
        }

        if ($params['scope'] === 'single' && $params['conversation_id']) {
            return 1;
        }

        if ($params['contact_id']) {
            $query->where('contact_id', $params['contact_id']);
        }

        // Count conversations that HAVE at least one message in the selected
        // date range — mirrors the actual export query logic so the threshold
        // calculation for queuing vs. direct download is accurate.
        if ($params['date_from'] || $params['date_to']) {
            $dateFrom = $params['date_from'];
            $dateTo   = $params['date_to'];
            $query->whereHas('messages', function ($q) use ($dateFrom, $dateTo) {
                if ($dateFrom) {
                    $q->whereDate('created_at', '>=', $dateFrom);
                }
                if ($dateTo) {
                    $q->whereDate('created_at', '<=', $dateTo);
                }
            });
        }

        return $query->count();
    }

    /* ─────────────────────────────────────────────────────────────
     |  Render
     |──────────────────────────────────────────────────────────── */
    public function render()
    {
        $activeConversation = null;
        if ($this->conversationId) {
            $activeConversation = Conversation::with('contact')->find($this->conversationId);
        }

        return view('livewire.export-chat', compact('activeConversation'));
    }
}