<?php

namespace App\Livewire;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppDevice;
use App\Models\WhatsappTemplate;
use App\Models\WhatsappTemplateUsage;
use App\Services\WhatsAppService;
use App\Services\WhatsAppTemplateService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

class TemplateManager extends Component
{
    use WithPagination;

    // ── List / Filter ───────────────────────────────────────────────
    public string $search         = '';
    public string $filterStatus   = '';
    public string $filterCategory = '';

    // ── Modal states ────────────────────────────────────────────────
    public bool $showBuilder            = false;
    public bool $showPreview            = false;
    public bool $showDelete             = false;
    public bool $showSendToContactsModal = false;
    public ?int $previewId              = null;
    public ?int $deleteId               = null;
    public ?int $sendTemplateId         = null;

    // ── Builder form ────────────────────────────────────────────────
    public ?int   $editingId        = null;
    public string $displayName      = '';
    public string $templateName     = '';      // snake_case, auto-generated
    public string $category         = 'UTILITY';
    public string $language         = 'en_US';

    // Header
    public string $headerType       = 'none'; // none | text | image | video | document
    public string $headerText       = '';
    public string $headerExample    = '';
    public string $headerMediaUrl   = '';

    // Body
    public string $bodyText         = '';
    public array  $bodyExamples     = [];      // sample values indexed from 0

    // Footer
    public string $footerText       = '';

    // Buttons
    public array  $buttons          = [];

    // Validation messages
    public array  $formErrors       = [];

    // ── Send to Contacts modal ──────────────────────────────────────
    public string $sendMode           = 'contacts'; // 'contacts' | 'manual'
    public string $contactSearch      = '';
    public array  $selectedContactIds = [];
    public bool   $selectAllContacts  = false;
    public string $targetDevice       = 'default';  // 'default' or specific device_id
    public string $manualPhone        = '';
    public string $manualName         = '';
    public array  $sendVariableValues = [];
    public bool   $isSending          = false;

    // ── Sync ────────────────────────────────────────────────────────
    public bool   $syncing            = false;
    public string $syncMessage        = '';

    protected WhatsAppTemplateService $templateService;

    public function boot(WhatsAppTemplateService $service): void
    {
        $this->templateService = $service;
    }

    protected function rules(): array
    {
        return [
            'displayName' => 'required|min:2|max:100',
            'category'    => 'required|in:MARKETING,UTILITY,AUTHENTICATION',
            'language'    => 'required',
            'bodyText'    => 'required|min:1|max:4096',
            'footerText'  => 'nullable|max:100',
            'headerText'  => 'nullable|max:100',
        ];
    }

    // ══════════════════════════════════════════════════════════════
    // BUILDER OPEN / CLOSE
    // ══════════════════════════════════════════════════════════════

    public function openCreate(): void
    {
        $this->resetBuilder();
        $this->showBuilder = true;
    }

    public function openEdit(int $id): void
    {
        $template = WhatsappTemplate::findOrFail($id);
        $this->ensureAdmin();

        $this->editingId     = $id;
        $this->displayName   = $template->display_name ?? '';
        $this->templateName  = $template->name;
        $this->category      = $template->category;
        $this->language      = $template->language;

        // Header
        $h = $template->header ?? [];
        $this->headerType     = $h['type']        ?? 'none';
        $this->headerText     = $h['text']        ?? '';
        $this->headerExample  = $h['example']     ?? '';
        $this->headerMediaUrl = $h['example_url'] ?? '';

        // Body
        $this->bodyText     = $template->body;
        $this->bodyExamples = array_values($template->body_examples ?? []);

        // Footer
        $this->footerText = $template->footer ?? '';

        // Buttons
        $this->buttons = $template->buttons ?? [];

        $this->showBuilder = true;
    }

    public function closeBuilder(): void
    {
        $this->showBuilder = false;
        $this->resetBuilder();
    }

    // ══════════════════════════════════════════════════════════════
    // SAVE / UPDATE
    // ══════════════════════════════════════════════════════════════

    public function saveActive(): void
    {
        $this->saveTemplate(false, WhatsappTemplate::STATUS_APPROVED);
    }

    public function saveDraft(): void
    {
        $this->saveTemplate(false, WhatsappTemplate::STATUS_DRAFT);
    }

    public function saveAndSubmit(): void
    {
        $this->saveTemplate(true, WhatsappTemplate::STATUS_PENDING);
    }

    private function saveTemplate(bool $submit, string $status = WhatsappTemplate::STATUS_APPROVED): void
    {
        $this->ensureAdmin();
        $this->formErrors = [];

        $this->validate();

        // Auto-generate snake_case name from display name
        $baseName = Str::slug(str_replace(' ', '_', strtolower($this->displayName)), '_');
        if (empty($baseName)) $baseName = 'template_' . time();
        if (strlen($baseName) > 500) $baseName = substr($baseName, 0, 500);

        if (!$this->editingId) {
            $name = $baseName;
            $counter = 1;
            while (WhatsappTemplate::where('name', $name)->where('language', $this->language)->exists()) {
                $name = $baseName . '_' . (++$counter);
            }
        } else {
            $name = $this->templateName ?: $baseName;
        }

        // Build header array
        $header = null;
        if ($this->headerType !== 'none') {
            $header = ['type' => $this->headerType];
            if ($this->headerType === 'text') {
                $header['text']    = $this->headerText;
                $header['example'] = $this->headerExample;
            } else {
                $header['example_url'] = $this->headerMediaUrl;
            }
        }

        // Detect variable count and ensure body_examples matches
        preg_match_all('/\{\{(\d+)\}\}/', $this->bodyText, $matches);
        $varCount = count(array_unique($matches[1] ?? []));

        // Pad or trim bodyExamples
        $examples = array_slice($this->bodyExamples, 0, $varCount);
        while (count($examples) < $varCount) {
            $examples[] = '';
        }

        $data = [
            'display_name'  => $this->displayName,
            'name'          => $name,
            'category'      => $this->category,
            'language'      => $this->language,
            'header'        => $header,
            'body'          => $this->bodyText,
            'body_examples' => $examples,
            'footer'        => $this->footerText ?: null,
            'buttons'       => $this->buttons ?: null,
            'status'        => $status,
        ];

        if ($this->editingId) {
            $template = WhatsappTemplate::findOrFail($this->editingId);
            $template->update($data);
            $this->dispatch('toast', type: 'success', message: 'Template updated successfully.');
        } else {
            $data['created_by'] = Auth::id() ?: 1;
            $template = WhatsappTemplate::create($data);
            $this->dispatch('toast', type: 'success', message: 'Ready-made template created successfully!');
        }

        if ($submit) {
            $this->submitTemplateToMeta($template);
        } else {
            $this->closeBuilder();
        }
    }

    public function toggleStatus(int $id): void
    {
        $this->ensureAdmin();
        $template = WhatsappTemplate::findOrFail($id);
        $newStatus = ($template->status === WhatsappTemplate::STATUS_APPROVED)
            ? WhatsappTemplate::STATUS_DRAFT
            : WhatsappTemplate::STATUS_APPROVED;

        $template->update(['status' => $newStatus]);
        $this->dispatch('toast', type: 'info', message: "Template is now marked as {$newStatus}.");
    }

    // ══════════════════════════════════════════════════════════════
    // SUBMIT TO META
    // ══════════════════════════════════════════════════════════════

    public function submitTemplate(int $id): void
    {
        $this->ensureAdmin();
        $template = WhatsappTemplate::findOrFail($id);

        if (!$template->canBeSubmitted()) {
            $this->dispatch('toast', type: 'error', message: 'Template cannot be submitted in its current status.');
            return;
        }

        $this->submitTemplateToMeta($template);
    }

    private function submitTemplateToMeta(WhatsappTemplate $template): void
    {
        $result = $this->templateService->submitToMeta($template);

        if ($result['success']) {
            $template->update([
                'status'           => $result['status'] ?? WhatsappTemplate::STATUS_PENDING,
                'meta_template_id' => $result['meta_id'],
                'submitted_by'     => Auth::id(),
                'submitted_at'     => now(),
            ]);

            $this->dispatch('toast', type: 'success', message: "Template '{$template->display_name}' submitted to Meta for review.");
            $this->closeBuilder();
        } else {
            $this->dispatch('toast', type: 'error', message: 'Meta API error: ' . ($result['error'] ?? 'Unknown error'));
        }
    }

    // ══════════════════════════════════════════════════════════════
    // DELETE / ARCHIVE
    // ══════════════════════════════════════════════════════════════

    public function confirmDelete(int $id): void
    {
        $this->ensureAdmin();
        $this->deleteId   = $id;
        $this->showDelete = true;
    }

    public function deleteTemplate(): void
    {
        $this->ensureAdmin();
        $template = WhatsappTemplate::findOrFail($this->deleteId);

        // Try to delete from Meta if synced
        if ($template->meta_template_id) {
            $this->templateService->deleteFromMeta($template);
        }

        $template->delete();

        $this->showDelete = false;
        $this->deleteId   = null;
        $this->dispatch('toast', type: 'success', message: 'Template deleted.');
    }

    // ══════════════════════════════════════════════════════════════
    // SYNC
    // ══════════════════════════════════════════════════════════════

    public function syncFromMeta(): void
    {
        $this->ensureAdmin();
        $this->syncing     = true;
        $this->syncMessage = '';

        $result = $this->templateService->syncFromMeta();

        $this->syncing = false;

        if (empty($result['errors'])) {
            $this->syncMessage = "✅ Synced {$result['synced']} templates from Meta.";
            $this->dispatch('toast', type: 'success', message: $this->syncMessage);
        } else {
            $errorStr = implode(', ', $result['errors']);
            $this->syncMessage = "⚠️ Partial sync: {$result['synced']} synced. Errors: {$errorStr}";
            $this->dispatch('toast', type: 'warning', message: $this->syncMessage);
        }
    }

    public function syncSingle(int $id): void
    {
        $this->ensureAdmin();
        $template = WhatsappTemplate::findOrFail($id);
        $result   = $this->templateService->syncSingleTemplate($template);

        if ($result['success']) {
            $msg = $result['old_status'] !== $result['new_status']
                ? "Status updated: {$result['old_status']} → {$result['new_status']}"
                : 'Status unchanged.';
            $this->dispatch('toast', type: 'info', message: $msg);
        } else {
            $this->dispatch('toast', type: 'error', message: 'Sync failed: ' . ($result['error'] ?? 'Unknown'));
        }
    }

    // ══════════════════════════════════════════════════════════════
    // PREVIEW
    // ══════════════════════════════════════════════════════════════

    public function openPreview(int $id): void
    {
        $this->previewId   = $id;
        $this->showPreview = true;
    }

    public function closePreview(): void
    {
        $this->showPreview = false;
        $this->previewId   = null;
    }

    // ══════════════════════════════════════════════════════════════
    // BUILDER HELPERS
    // ══════════════════════════════════════════════════════════════

    public function addButton(string $type): void
    {
        if (count($this->buttons) >= 3) {
            $this->dispatch('toast', type: 'warning', message: 'Maximum 3 buttons allowed.');
            return;
        }

        $base = ['type' => $type, 'text' => ''];

        $this->buttons[] = match($type) {
            'URL'          => array_merge($base, ['url' => '', 'example_url' => '']),
            'PHONE_NUMBER' => array_merge($base, ['phone_number' => '']),
            default        => $base, // QUICK_REPLY
        };
    }

    public function removeButton(int $index): void
    {
        array_splice($this->buttons, $index, 1);
    }

    public function updateBodyExampleCount(): void
    {
        preg_match_all('/\{\{(\d+)\}\}/', $this->bodyText, $matches);
        $count = count(array_unique($matches[1] ?? []));
        while (count($this->bodyExamples) < $count) $this->bodyExamples[] = '';
        $this->bodyExamples = array_slice($this->bodyExamples, 0, $count);
    }

    public function insertVariable(): void
    {
        $count = count($this->bodyExamples) + 1;
        $this->bodyText     .= "{{$count}}";
        $this->bodyExamples[] = '';
    }

    public function insertNameVariable(): void
    {
        $this->bodyText .= "{name}";
    }

    // ══════════════════════════════════════════════════════════════
    // SEND TO CONTACTS MODAL
    // ══════════════════════════════════════════════════════════════

    public function openSendModal(int $id): void
    {
        $template = WhatsappTemplate::findOrFail($id);

        $this->sendTemplateId          = $id;
        $this->selectedContactIds      = [];
        $this->selectAllContacts       = false;
        $this->contactSearch           = '';
        $this->sendMode                = 'contacts';
        $this->manualPhone             = '';
        $this->manualName              = '';
        $this->targetDevice            = 'default';
        $this->sendVariableValues      = array_fill(0, max(1, $template->getVariableCount()), '');
        $this->showSendToContactsModal = true;
    }

    public function closeSendToContactsModal(): void
    {
        $this->showSendToContactsModal = false;
        $this->sendTemplateId          = null;
        $this->selectedContactIds      = [];
        $this->selectAllContacts       = false;
        $this->isSending               = false;
    }

    public function toggleSelectAllContacts(): void
    {
        if ($this->selectAllContacts) {
            $allIds = Contact::query()
                ->when($this->contactSearch, fn($q) => $q
                    ->where('name', 'like', "%{$this->contactSearch}%")
                    ->orWhere('phone', 'like', "%{$this->contactSearch}%")
                )
                ->limit(200)
                ->pluck('id')
                ->map(fn($id) => (string)$id)
                ->toArray();
            $this->selectedContactIds = $allIds;
        } else {
            $this->selectedContactIds = [];
        }
    }

    public function sendTemplateToContacts(WhatsAppService $waService): void
    {
        if (!$this->sendTemplateId) return;

        $template = WhatsappTemplate::findOrFail($this->sendTemplateId);

        $contactsToSend = [];
        if ($this->sendMode === 'manual') {
            $cleanPhone = preg_replace('/[^0-9]/', '', $this->manualPhone);
            if (empty($cleanPhone) || strlen($cleanPhone) < 8) {
                $this->dispatch('toast', type: 'error', message: 'Please enter a valid phone number with country code.');
                return;
            }
            $contact = Contact::firstOrCreate(
                ['phone' => $cleanPhone],
                ['name' => $this->manualName ?: 'Customer ' . substr($cleanPhone, -4)]
            );
            $contactsToSend = collect([$contact]);
        } else {
            if (empty($this->selectedContactIds)) {
                $this->dispatch('toast', type: 'warning', message: 'Please select at least one contact to send to.');
                return;
            }
            $contactsToSend = Contact::whereIn('id', $this->selectedContactIds)->get();
        }

        if ($contactsToSend->isEmpty()) {
            $this->dispatch('toast', type: 'warning', message: 'No valid contacts selected.');
            return;
        }

        // Apply device scope if selected
        if ($this->targetDevice !== 'default' && !empty($this->targetDevice)) {
            $waService = $waService->forDevice($this->targetDevice);
        }

        // Determine connected phone for conversation visibility in Inbox
        $dev = null;
        if ($this->targetDevice !== 'default' && !empty($this->targetDevice)) {
            $dev = WhatsAppDevice::where('device_id', $this->targetDevice)->first();
        }
        if (!$dev) {
            $dev = WhatsAppDevice::where('status', 'connected')->orderBy('slot_number')->first();
        }
        $connectedPhone = $dev?->phone_number ?: \App\Models\Setting::getEncrypted('GOWA_CONNECTED_PHONE');
        if (empty($connectedPhone)) {
            $connectedPhone = WhatsAppDevice::whereNotNull('phone_number')->value('phone_number');
        }

        $sentCount   = 0;
        $failedCount = 0;
        $authId      = Auth::id() ?: 1;

        foreach ($contactsToSend as $contact) {
            try {
                // Find or create conversation with connected_phone & status 'Open' (shared & unassigned)
                $conversation = Conversation::findOrCreateIndividual(
                    contactId: $contact->id,
                    connectedPhone: $connectedPhone,
                    reopenIfClosed: true
                );

                $conversation->update([
                    'status'          => 'Open',
                    'last_message_at' => now(),
                    'updated_at'      => now(),
                ]);

                $renderedBody = $template->renderText($this->sendVariableValues, $contact);

                $waId = null;
                $hasHeaderImage = !empty($template->header) && ($template->header['type'] ?? '') === 'image' && !empty($template->header['example_url']);

                if ($hasHeaderImage) {
                    $res  = $waService->sendImage($contact->phone, $template->header['example_url'], $renderedBody);
                    $waId = $res['messages'][0]['id'] ?? null;
                } else {
                    $res  = $waService->sendMessage($contact->phone, $renderedBody);
                    $waId = $res['messages'][0]['id'] ?? null;
                }

                $metaJson = [
                    'template_id'  => $template->id,
                    'display_name' => $template->display_name,
                    'header'       => $template->header,
                    'body'         => $template->body,
                    'clean_body'   => $template->renderBodyOnly($this->sendVariableValues, $contact),
                    'footer'       => $template->footer,
                    'buttons'      => $template->buttons,
                    'variables'    => $this->sendVariableValues,
                ];

                $msg = Message::create([
                    'conversation_id' => $conversation->id,
                    'sender_id'       => $authId,
                    'body'            => $renderedBody,
                    'type'            => 'template',
                    'media_url'       => $hasHeaderImage ? ($template->header['example_url'] ?? null) : null,
                    'meta_json'       => $metaJson,
                    'status'          => 'sent',
                    'whatsapp_id'     => $waId,
                ]);

                $conversation->update([
                    'last_message_id' => $msg->id,
                    'last_message_at' => now(),
                    'updated_at'      => now(),
                ]);

                try {
                    event(new \App\Events\MessageSent($msg->load('sender')));
                } catch (\Exception $e) {}

                WhatsappTemplateUsage::create([
                    'template_id'     => $template->id,
                    'user_id'         => $authId,
                    'conversation_id' => $conversation->id,
                    'recipient_phone' => $contact->phone,
                    'wa_message_id'   => $waId,
                    'variable_values' => $this->sendVariableValues,
                    'delivery_status' => 'sent',
                    'sent_at'         => now(),
                ]);

                $sentCount++;
            } catch (\Exception $e) {
                Log::error("Template send to {$contact->phone} failed: " . $e->getMessage());
                $failedCount++;
            }
        }

        // Auto-heal any orphaned conversations
        if (!empty($connectedPhone)) {
            Conversation::whereNull('connected_phone')->update(['connected_phone' => $connectedPhone]);
        }

        // Invalidate all inbox conversation caches
        \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $authId);
        \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $authId . '_all');
        \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $authId . '_mine');

        if ($sentCount > 0) {
            $msg = "Template '{$template->display_name}' sent to {$sentCount} contact" . ($sentCount > 1 ? 's' : '') . "!";
            if ($failedCount > 0) $msg .= " ({$failedCount} failed)";
            $this->dispatch('toast', type: 'success', message: $msg);
        } else {
            $this->dispatch('toast', type: 'error', message: 'Failed to send template messages. Please check device connection.');
        }

        $this->closeSendToContactsModal();
    }

    // ══════════════════════════════════════════════════════════════
    // RENDER
    // ══════════════════════════════════════════════════════════════

    public function render()
    {
        $templates = WhatsappTemplate::query()
            ->when($this->search, fn($q) => $q
                ->where('display_name', 'like', "%{$this->search}%")
                ->orWhere('name', 'like', "%{$this->search}%")
                ->orWhere('body', 'like', "%{$this->search}%")
            )
            ->when($this->filterStatus,   fn($q) => $q->where('status', $this->filterStatus))
            ->when($this->filterCategory, fn($q) => $q->where('category', $this->filterCategory))
            ->withCount('usages')
            ->latest()
            ->paginate(12);

        $previewTemplate = $this->previewId
            ? WhatsappTemplate::with('creator')->findOrFail($this->previewId)
            : null;

        $deleteTemplate = $this->deleteId
            ? WhatsappTemplate::find($this->deleteId)
            : null;

        $sendTemplate = $this->sendTemplateId
            ? WhatsappTemplate::find($this->sendTemplateId)
            : null;

        $stats = [
            'total'    => WhatsappTemplate::count(),
            'approved' => WhatsappTemplate::where('status', WhatsappTemplate::STATUS_APPROVED)->count(),
            'draft'    => WhatsappTemplate::where('status', WhatsappTemplate::STATUS_DRAFT)->count(),
            'pending'  => WhatsappTemplate::where('status', WhatsappTemplate::STATUS_PENDING)->count(),
            'rejected' => WhatsappTemplate::where('status', WhatsappTemplate::STATUS_REJECTED)->count(),
        ];

        // Contacts for send modal
        $contacts = Contact::query()
            ->when($this->contactSearch, fn($q) => $q
                ->where('name', 'like', "%{$this->contactSearch}%")
                ->orWhere('phone', 'like', "%{$this->contactSearch}%")
            )
            ->orderBy('name')
            ->limit(100)
            ->get();

        $connectedDevices = WhatsAppDevice::where('status', 'connected')->orderBy('slot_number')->get();

        return view('livewire.template-manager', [
            'templates'        => $templates,
            'previewTemplate'  => $previewTemplate,
            'deleteTemplate'   => $deleteTemplate,
            'sendTemplate'     => $sendTemplate,
            'stats'            => $stats,
            'isAdmin'          => true, // All team members have full access to manage ready templates
            'contacts'         => $contacts,
            'connectedDevices' => $connectedDevices,
        ])->layout('layouts.whatsapp');
    }

    // ══════════════════════════════════════════════════════════════
    // PRIVATE
    // ══════════════════════════════════════════════════════════════

    private function resetBuilder(): void
    {
        $this->editingId        = null;
        $this->displayName      = '';
        $this->templateName     = '';
        $this->category         = 'UTILITY';
        $this->language         = 'en_US';
        $this->headerType       = 'none';
        $this->headerText       = '';
        $this->headerExample    = '';
        $this->headerMediaUrl   = '';
        $this->bodyText         = '';
        $this->bodyExamples     = [];
        $this->footerText       = '';
        $this->buttons          = [];
        $this->formErrors       = [];
        $this->resetValidation();
    }

    private function ensureAdmin(): void
    {
        if (!Auth::check()) {
            abort(401, 'Please log in to manage templates.');
        }
    }
}
