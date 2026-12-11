<?php

/**
 * ─────────────────────────────────────────────────────────────────────────────
 * INBOX PATCH — Approved Template Sending from Chat
 * ─────────────────────────────────────────────────────────────────────────────
 * Add these properties and methods to app/Livewire/Inbox.php
 *
 * 1. Add these public properties to the class:
 *    public bool   $showTemplatePickerModal = false;
 *    public ?int   $templatePickerTemplateId = null;
 *    public array  $templatePickerVariables  = [];
 *    public string $templatePickerHeaderUrl  = '';
 *
 * 2. Add the methods below inside the class.
 * ─────────────────────────────────────────────────────────────────────────────
 */

// ─── NEW PROPERTIES (add to the Inbox class) ───────────────────────────────
// public bool   $showTemplatePickerModal  = false;
// public ?int   $templatePickerTemplateId = null;
// public array  $templatePickerVariables  = [];
// public string $templatePickerHeaderUrl  = '';


// ─── NEW METHODS (add inside the Inbox class) ──────────────────────────────

/**
 * Open the approved-template picker modal from within a chat.
 * Only approved templates are shown.
 */
public function openTemplatePicker(): void
{
    $this->templatePickerTemplateId = null;
    $this->templatePickerVariables  = [];
    $this->templatePickerHeaderUrl  = '';
    $this->showTemplatePickerModal  = true;
}

public function closeTemplatePicker(): void
{
    $this->showTemplatePickerModal  = false;
    $this->templatePickerTemplateId = null;
    $this->templatePickerVariables  = [];
}

/**
 * When admin selects a template from the picker, pre-fill variable slots.
 */
public function selectTemplateForChat(int $templateId): void
{
    $template = \App\Models\WhatsappTemplate::approved()->findOrFail($templateId);
    $this->templatePickerTemplateId = $templateId;
    $this->templatePickerVariables  = array_fill(0, $template->getVariableCount(), '');
}

/**
 * Send an approved template message inside the active chat conversation.
 * Tracks usage via WhatsappTemplateUsage.
 */
public function sendApprovedTemplate(): void
{
    if (!$this->templatePickerTemplateId || !$this->activeConversationId) {
        return;
    }

    $template     = \App\Models\WhatsappTemplate::approved()->findOrFail($this->templatePickerTemplateId);
    $conversation = \App\Models\Conversation::with('contact')->findOrFail($this->activeConversationId);
    $this->authorizeConversationAccess($conversation);

    $templateService = app(\App\Services\WhatsAppTemplateService::class);

    $result = $templateService->sendTemplateMessage(
        $template,
        $conversation->contact->phone,
        $this->templatePickerVariables,
        ['url' => $this->templatePickerHeaderUrl],
    );

    if ($result['success']) {
        // Build a readable preview of the message for the chat transcript
        $previewBody = $template->getPreviewBody($this->templatePickerVariables);
        $plainPreview = strip_tags(str_replace('<strong>', '', str_replace('</strong>', '', $previewBody)));

        // Save to messages table so it appears in the conversation
        \App\Models\Message::create([
            'conversation_id' => $conversation->id,
            'sender_id'       => \Illuminate\Support\Facades\Auth::id(),
            'body'            => "📋 Template: {$template->display_name}\n{$plainPreview}",
            'whatsapp_id'     => $result['wa_message_id'] ?? null,
            'status'          => 'sent',
            'type'            => 'template',
        ]);

        // Track usage
        \App\Models\WhatsappTemplateUsage::create([
            'template_id'     => $template->id,
            'user_id'         => \Illuminate\Support\Facades\Auth::id(),
            'conversation_id' => $conversation->id,
            'recipient_phone' => $conversation->contact->phone,
            'wa_message_id'   => $result['wa_message_id'] ?? null,
            'variable_values' => $this->templatePickerVariables,
            'delivery_status' => 'sent',
            'sent_at'         => now(),
        ]);

        $conversation->touch();
        $this->dispatch('scroll-to-bottom');
        $this->closeTemplatePicker();
        $this->dispatch('toast', type: 'success', message: "Template '{$template->display_name}' sent.");
    } else {
        $this->dispatch('toast', type: 'error', message: 'Failed to send template: ' . ($result['error'] ?? 'Unknown error'));
    }
}