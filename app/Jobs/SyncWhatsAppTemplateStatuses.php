<?php

namespace App\Jobs;

use App\Services\WhatsAppTemplateService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Scheduled job to sync WhatsApp template statuses from Meta.
 * Dispatched every 30 minutes via routes/console.php.
 *
 * Keeps PENDING → APPROVED/REJECTED transitions automatic,
 * so admins receive notifications without visiting Meta Business Suite.
 */
class SyncWhatsAppTemplateStatuses implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $backoff = 60; // seconds between retries

    /**
     * Only run if Meta credentials are configured.
     * Prevents noise in logs on fresh installs without API keys.
     */
    public function shouldRun(): bool
    {
        $token  = \App\Models\Setting::getEncrypted('WA_ACCESS_TOKEN') ?: env('WHATSAPP_TOKEN');
        $wabaId = \App\Models\Setting::getEncrypted('WA_WABA_ID')      ?: env('WHATSAPP_WABA_ID');

        return !empty($token) && !empty($wabaId);
    }

    public function handle(WhatsAppTemplateService $service): void
    {
        if (!$this->shouldRun()) {
            Log::info('SyncWhatsAppTemplateStatuses: skipped — no Meta credentials configured');
            return;
        }

        Log::info('SyncWhatsAppTemplateStatuses: starting scheduled sync');

        $result = $service->syncFromMeta();

        if (empty($result['errors'])) {
            Log::info("SyncWhatsAppTemplateStatuses: completed — {$result['synced']} templates synced");
        } else {
            $errors = implode(', ', $result['errors']);
            Log::warning("SyncWhatsAppTemplateStatuses: partial sync — {$result['synced']} synced, errors: {$errors}");
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('SyncWhatsAppTemplateStatuses: job failed', [
            'error' => $exception->getMessage(),
        ]);
    }
}