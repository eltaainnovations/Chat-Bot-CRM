<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\TemplateNotification;
use App\Models\User;
use App\Models\WhatsappTemplate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppTemplateService
{
    protected string $apiUrl      = 'https://graph.facebook.com/v19.0/';
    protected ?string $accessToken;
    protected ?string $wabaId;   // WhatsApp Business Account ID

public function __construct()
{
    $this->accessToken = Setting::getEncrypted('WA_ACCESS_TOKEN')
        ?: config('services.whatsapp.token')
        ?: env('WA_ACCESS_TOKEN')
        ?: env('WHATSAPP_TOKEN');

    // Settings saves WA_ACCOUNT_ID, not WA_WABA_ID — check both
    $this->wabaId = Setting::getEncrypted('WA_WABA_ID')
        ?: Setting::getEncrypted('WA_ACCOUNT_ID')
        ?: config('services.whatsapp.waba_id')
        ?: env('WA_WABA_ID')
        ?: env('WHATSAPP_BUSINESS_ACCOUNT_ID');
}

    // ══════════════════════════════════════════════════════════════
    // CREATE / SUBMIT TO META
    // ══════════════════════════════════════════════════════════════

    /**
     * Submit a template to Meta for review.
     * Returns ['success' => bool, 'meta_id' => string|null, 'status' => string, 'error' => string|null]
     */
    public function submitToMeta(WhatsappTemplate $template): array
    {
        $this->ensureCredentials();

        $payload = [
            'name'       => $template->name,
            'category'   => $template->category,
            'language'   => $template->language,
            'components' => $template->toMetaComponents(),
        ];

        Log::channel('stack')->info('WA Template submit payload', ['payload' => $payload]);

        try {
            $response = Http::withToken($this->accessToken)
                ->post($this->apiUrl . $this->wabaId . '/message_templates', $payload);

            $data = $response->json();

            Log::channel('stack')->info('WA Template submit response', [
                'status' => $response->status(),
                'data'   => $data,
            ]);

            if ($response->successful() && !empty($data['id'])) {
                return [
                    'success'  => true,
                    'meta_id'  => $data['id'],
                    'status'   => $data['status'] ?? WhatsappTemplate::STATUS_PENDING,
                ];
            }

            $errorMsg = $data['error']['message'] ?? 'Unknown Meta API error';
            return ['success' => false, 'error' => $errorMsg, 'raw' => $data];
        } catch (\Exception $e) {
            Log::error('WA Template submit exception', ['error' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Update an existing template on Meta (body/component edit).
     */
    public function updateOnMeta(WhatsappTemplate $template): array
    {
        $this->ensureCredentials();

        if (!$template->meta_template_id) {
            return ['success' => false, 'error' => 'No Meta template ID found. Submit first.'];
        }

        try {
            $response = Http::withToken($this->accessToken)
                ->post($this->apiUrl . $template->meta_template_id, [
                    'components' => $template->toMetaComponents(),
                    'category'   => $template->category,
                ]);

            $data = $response->json();

            if ($response->successful()) {
                return ['success' => true];
            }

            return ['success' => false, 'error' => $data['error']['message'] ?? 'Update failed'];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Delete template from Meta.
     */
    public function deleteFromMeta(WhatsappTemplate $template): array
    {
        $this->ensureCredentials();

        if (!$template->meta_template_id) {
            return ['success' => true]; // nothing to delete on Meta side
        }

        try {
            $response = Http::withToken($this->accessToken)
                ->delete($this->apiUrl . $this->wabaId . '/message_templates', [
                    'name' => $template->name,
                ]);

            if ($response->successful()) {
                return ['success' => true];
            }

            $data = $response->json();
            return ['success' => false, 'error' => $data['error']['message'] ?? 'Delete failed'];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    // ══════════════════════════════════════════════════════════════
    // FETCH & SYNC FROM META
    // ══════════════════════════════════════════════════════════════

    /**
     * Fetch ALL templates from Meta and upsert into local DB.
     * Paginated — handles WABA with many templates.
     */
    public function syncFromMeta(): array
    {
        $this->ensureCredentials();

        $synced  = 0;
        $errors  = [];
        $nextUrl = $this->apiUrl . $this->wabaId
            . '/message_templates?fields=id,name,status,category,language,quality_score,components,rejected_reason&limit=100';

        try {
            while ($nextUrl) {
                $response = Http::withToken($this->accessToken)->get($nextUrl);

                if (!$response->successful()) {
                    $data     = $response->json();
                    $errors[] = $data['error']['message'] ?? 'API error during sync';
                    break;
                }

                $data      = $response->json();
                $templates = $data['data'] ?? [];

                foreach ($templates as $metaTemplate) {
                    $this->upsertFromMetaData($metaTemplate);
                    $synced++;
                }

                $nextUrl = $data['paging']['next'] ?? null;
            }
        } catch (\Exception $e) {
            Log::error('WA Template sync exception', ['error' => $e->getMessage()]);
            $errors[] = $e->getMessage();
        }

        return ['synced' => $synced, 'errors' => $errors];
    }

    /**
     * Sync a single template's status from Meta by its Meta ID.
     */
    public function syncSingleTemplate(WhatsappTemplate $template): array
    {
        $this->ensureCredentials();

        if (!$template->meta_template_id) {
            return ['success' => false, 'error' => 'No Meta ID'];
        }

        try {
            $response = Http::withToken($this->accessToken)
                ->get($this->apiUrl . $template->meta_template_id, [
                    'fields' => 'id,name,status,category,quality_score,rejected_reason',
                ]);

            if (!$response->successful()) {
                return ['success' => false, 'error' => 'API error'];
            }

            $data      = $response->json();
            $oldStatus = $template->status;
            $newStatus = strtoupper($data['status'] ?? $template->status);

            $updates = [
                'status'         => $newStatus,
                'quality_score'  => $data['quality_score']['score'] ?? $template->quality_score,
                'last_synced_at' => now(),
            ];

            if ($newStatus === WhatsappTemplate::STATUS_REJECTED) {
                $updates['rejection_reason'] = $data['rejected_reason'] ?? null;
                $updates['rejected_at']      = now();
            }

            if ($newStatus === WhatsappTemplate::STATUS_APPROVED && !$template->approved_at) {
                $updates['approved_at'] = now();
            }

            $template->update($updates);

            // Fire notification if status changed
            if ($oldStatus !== $newStatus) {
                $this->notifyAdminsOfStatusChange($template, $oldStatus, $newStatus);
            }

            return ['success' => true, 'old_status' => $oldStatus, 'new_status' => $newStatus];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    // ══════════════════════════════════════════════════════════════
    // SEND TEMPLATE MESSAGE
    // ══════════════════════════════════════════════════════════════

    /**
     * Send a template message to a recipient phone number.
     *
     * @param  WhatsappTemplate  $template
     * @param  string            $to              E.164 phone number (digits only after cleanup)
     * @param  array             $variableValues  Positional body variable values [0 => 'val1', ...]
     * @param  array             $headerValues    ['url' => 'https://...'] for media header
     * @param  array             $buttonValues    Dynamic URL suffix values per button index
     */
    public function sendTemplateMessage(
        WhatsappTemplate $template,
        string $to,
        array $variableValues = [],
        array $headerValues   = [],
        array $buttonValues   = []
    ): array {
        $phoneId = Setting::getEncrypted('WA_PHONE_ID') ?: env('WHATSAPP_PHONE_NUMBER_ID');
        $this->ensureCredentials();

        $to = preg_replace('/[^0-9]/', '', $to);

        // Build components array
        $components = [];

        // Header component (media only — text headers need no runtime parameters)
        if (!empty($template->header) && !empty($headerValues['url'])) {
            $headerType = strtoupper($template->header['type'] ?? 'TEXT');
            if ($headerType !== 'TEXT') {
                $components[] = [
                    'type'       => 'header',
                    'parameters' => [[
                        'type'              => strtolower($headerType),
                        strtolower($headerType) => ['link' => $headerValues['url']],
                    ]],
                ];
            }
        }

        // Body component with variable parameters
        if (!empty($variableValues)) {
            $bodyParams = [];
            foreach ($variableValues as $val) {
                $bodyParams[] = ['type' => 'text', 'text' => (string) $val];
            }
            $components[] = ['type' => 'body', 'parameters' => $bodyParams];
        }

        // Button dynamic URL suffix parameters
        foreach ($buttonValues as $idx => $val) {
            $components[] = [
                'type'       => 'button',
                'sub_type'   => 'url',
                'index'      => (string) $idx,
                'parameters' => [['type' => 'text', 'text' => $val]],
            ];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => $to,
            'type'              => 'template',
            'template'          => [
                'name'       => $template->name,
                'language'   => ['code' => $template->language],
                'components' => $components,
            ],
        ];

        try {
            $response = Http::withToken($this->accessToken)
                ->post($this->apiUrl . $phoneId . '/messages', $payload);

            $data = $response->json();

            Log::channel('stack')->info('WA Template message sent', [
                'template' => $template->name,
                'to'       => $to,
                'status'   => $response->status(),
            ]);

            if ($response->successful()) {
                $waId = $data['messages'][0]['id'] ?? null;
                return ['success' => true, 'wa_message_id' => $waId];
            }

            return ['success' => false, 'error' => $data['error']['message'] ?? 'Send failed'];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    // ══════════════════════════════════════════════════════════════
    // NOTIFICATIONS
    // ══════════════════════════════════════════════════════════════

    /**
     * Persist a DB notification + broadcast a real-time event to each admin.
     */
    public function notifyAdminsOfStatusChange(
        WhatsappTemplate $template,
        string $oldStatus,
        string $newStatus
    ): void {
        // Replace this:
$admins = \Spatie\Permission\Models\Role::where('name', 'Super Admin')->exists()
    ? User::role('Super Admin')->get()
    : User::where('id', '>', 0)->take(5)->get();
// With this (safe — skips roles that don't exist):
$existingRoles = \Spatie\Permission\Models\Role::whereIn('name', ['Super Admin', 'Admin'])
    ->pluck('name')
    ->toArray();

$admins = !empty($existingRoles)
    ? User::role($existingRoles)->get()
    : User::where('is_admin', true)->get(); // fallback if no roles match
        $displayName = $template->display_name ?: $template->name;

        $title = match($newStatus) {
            WhatsappTemplate::STATUS_APPROVED  => "Template Approved",
            WhatsappTemplate::STATUS_REJECTED  => "Template Rejected",
            WhatsappTemplate::STATUS_PAUSED    => "Template Paused",
            WhatsappTemplate::STATUS_DISABLED  => "Template Disabled",
            WhatsappTemplate::STATUS_PENDING   => "Template Under Review",
            default                            => "Template Status Changed",
        };

        $message = match($newStatus) {
            WhatsappTemplate::STATUS_APPROVED  => "✅ Template '{$displayName}' has been approved by Meta.",
            WhatsappTemplate::STATUS_REJECTED  => "❌ Template '{$displayName}' was rejected by Meta."
                . ($template->rejection_reason ? " Reason: {$template->rejection_reason}" : ''),
            WhatsappTemplate::STATUS_PAUSED    => "⏸ Template '{$displayName}' has been paused by Meta.",
            WhatsappTemplate::STATUS_DISABLED  => "🚫 Template '{$displayName}' has been disabled by Meta.",
            WhatsappTemplate::STATUS_PENDING   => "⏳ Template '{$displayName}' has been submitted and is under review.",
            default                            => "ℹ️ Template '{$displayName}' status changed: {$oldStatus} → {$newStatus}.",
        };

        $notifType = match($newStatus) {
            WhatsappTemplate::STATUS_APPROVED  => TemplateNotification::TYPE_APPROVED,
            WhatsappTemplate::STATUS_REJECTED  => TemplateNotification::TYPE_REJECTED,
            WhatsappTemplate::STATUS_PAUSED    => TemplateNotification::TYPE_PAUSED,
            WhatsappTemplate::STATUS_DISABLED  => TemplateNotification::TYPE_DISABLED,
            WhatsappTemplate::STATUS_PENDING   => TemplateNotification::TYPE_PENDING,
            default                            => TemplateNotification::TYPE_QUALITY_CHANGE,
        };

        foreach ($admins as $admin) {
            // 1. Persist to DB for the notification bell
            try {
                TemplateNotification::create([
                    'user_id'     => $admin->id,
                    'template_id' => $template->id,
                    'type'        => $notifType,
                    'title'       => $title,
                    'message'     => $message,
                    'old_status'  => $oldStatus,
                    'new_status'  => $newStatus,
                    'is_read'     => false,
                ]);
            } catch (\Exception $e) {
                Log::warning('Failed to persist template notification', ['error' => $e->getMessage()]);
            }

            // 2. Broadcast real-time event over private user channel
            try {
                event(new \App\Events\TemplateStatusChanged($template, $admin, $message, $newStatus));
            } catch (\Exception $e) {
                Log::warning('Failed to broadcast template status change', ['error' => $e->getMessage()]);
            }
        }
    }

    // ══════════════════════════════════════════════════════════════
    // PRIVATE HELPERS
    // ══════════════════════════════════════════════════════════════

    /**
     * Parse a single Meta API template object and upsert into local DB.
     */
    private function upsertFromMetaData(array $data): void
    {
        $name     = $data['name']     ?? null;
        $language = $data['language'] ?? 'en_US';

        if (!$name) return;

        $components = $data['components'] ?? [];
        $header     = null;
        $body       = '';
        $body_examples = null;
        $footer     = null;
        $buttons    = null;

        foreach ($components as $comp) {
            $type = strtoupper($comp['type'] ?? '');
            switch ($type) {
                case 'HEADER':
                    $format = strtolower($comp['format'] ?? 'text');
                    $header = [
                        'type' => $format,
                        'text' => WhatsappTemplate::sanitizeUtf8($comp['text'] ?? ''),
                    ];
                    if ($format === 'text') {
                        if (!empty($comp['example']['header_text'][0])) {
                            $header['example'] = WhatsappTemplate::sanitizeUtf8((string) $comp['example']['header_text'][0]);
                        }
                    } else {
                        if (!empty($comp['example']['header_handle'][0])) {
                            $header['example_url'] = WhatsappTemplate::sanitizeUtf8((string) $comp['example']['header_handle'][0]);
                        }
                    }
                    break;
                case 'BODY':
                    $body = WhatsappTemplate::sanitizeUtf8($comp['text'] ?? '');
                    if (!empty($comp['example']['body_text'][0])) {
                        $body_examples = array_map(function ($val) {
                            return WhatsappTemplate::sanitizeUtf8((string) $val);
                        }, $comp['example']['body_text'][0]);
                    }
                    break;
                case 'FOOTER':
                    $footer = WhatsappTemplate::sanitizeUtf8($comp['text'] ?? null);
                    break;
                case 'BUTTONS':
                    $buttons = array_map(function ($btn) {
                        return [
                            'type'         => strtoupper($btn['type'] ?? 'QUICK_REPLY'),
                            'text'         => WhatsappTemplate::sanitizeUtf8($btn['text'] ?? ''),
                            'url'          => $btn['url'] ?? null,
                            'phone_number' => $btn['phone_number'] ?? null,
                        ];
                    }, $comp['buttons'] ?? []);
                    break;
            }
        }

        $newStatus    = strtoupper($data['status'] ?? 'DRAFT');
        $qualityScore = $data['quality_score']['score'] ?? null;

        // Find by meta_template_id or name+language
        $template = WhatsappTemplate::where('meta_template_id', $data['id'])
            ->orWhere(fn($q) => $q->where('name', $name)->where('language', $language))
            ->first();

        $now      = now();
        $oldStatus = $template?->status;

        $attrs = [
            'meta_template_id' => $data['id'],
            'status'           => $newStatus,
            'quality_score'    => $qualityScore,
            'header'           => $header,
            'body'             => $body,
            'body_examples'    => $body_examples,
            'footer'           => $footer,
            'buttons'          => $buttons,
            'rejection_reason' => $data['rejected_reason'] ?? null,
            'last_synced_at'   => $now,
        ];

        if ($newStatus === WhatsappTemplate::STATUS_APPROVED) {
            $attrs['approved_at'] = $template?->approved_at ?? $now;
        }
        if ($newStatus === WhatsappTemplate::STATUS_REJECTED) {
            $attrs['rejected_at'] = $template?->rejected_at ?? $now;
        }

        if ($template) {
            $template->update($attrs);
        } else {
            // Create new record synced from Meta (no local creator known)
            $attrs['name']         = $name;
            $attrs['display_name'] = $name;
            $attrs['language']     = $language;
            $attrs['category']     = strtoupper($data['category'] ?? 'UTILITY');
            $attrs['created_by'] = User::role(['Super Admin'])->value('id') ?? 1;

            $template = WhatsappTemplate::create($attrs);
        }

        // Notify admins if status changed during sync
        if ($oldStatus && $oldStatus !== $newStatus) {
            $this->notifyAdminsOfStatusChange($template->fresh(), $oldStatus, $newStatus);
        }
    }

    /**
     * Throw an exception if Meta credentials are not configured.
     */
    private function ensureCredentials(): void
    {
        if (empty($this->accessToken) || empty($this->wabaId)) {
            throw new \RuntimeException(
                'WhatsApp API credentials are not configured. '
                . 'Set WA_ACCESS_TOKEN and WA_WABA_ID in Settings or .env'
            );
        }
    }
}