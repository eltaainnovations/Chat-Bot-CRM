<?php

namespace App\Console\Commands;

use App\Jobs\ReconnectSyncJob;
use App\Models\Message;
use App\Models\WhatsappDisconnectLog;
use App\Services\WhatsAppService;
use Illuminate\Console\Command;

/**
 * SyncOnReconnect — CLI wrapper around ReconnectSyncJob.
 *
 * Useful for:
 *   • Manual gap recovery from the server terminal
 *   • Scheduled recovery jobs (cron)
 *   • Testing / debugging without triggering the UI
 *
 * Usage
 * ─────
 *   php artisan whatsapp:sync-on-reconnect
 *   php artisan whatsapp:sync-on-reconnect --async          # dispatch to queue
 *   php artisan whatsapp:sync-on-reconnect --log-id=42      # target specific disconnect log row
 *   php artisan whatsapp:sync-on-reconnect --force          # ignore reconnect_synced_at guard
 */
class SyncOnReconnect extends Command
{
    protected $signature = 'whatsapp:sync-on-reconnect
                            {--async     : Dispatch to queue instead of running synchronously}
                            {--log-id=   : Target a specific WhatsappDisconnectLog id}
                            {--force     : Run even if reconnect_synced_at is already set}';

    protected $description = 'Fill the message gap that accumulated while WhatsApp was disconnected';

    public function handle(): int
    {
        $logId = $this->option('log-id') ? (int) $this->option('log-id') : null;
        $async = (bool) $this->option('async');
        $force = (bool) $this->option('force');

        // Safety guard: skip if there is no pending sync work (unless --force).
        if (!$force && !$this->hasPendingWork($logId)) {
            $this->info('Nothing to sync — no pending disconnect entries found.');
            $this->line('Use --force to run anyway.');
            return self::SUCCESS;
        }

        // Show the checkpoint that will be used.
        $this->displayCheckpoint($logId);

        if ($async) {
            ReconnectSyncJob::dispatch($logId)->onQueue('default');
            $this->info('ReconnectSyncJob dispatched to queue.');
            return self::SUCCESS;
        }

        // Run synchronously (useful for manual recovery or testing).
        $this->info('Running ReconnectSyncJob synchronously …');
        $job = new ReconnectSyncJob($logId);
        $job->handle(app(WhatsAppService::class));
        $this->info('Done.');

        return self::SUCCESS;
    }

    private function hasPendingWork(?int $logId): bool
    {
        if ($logId) {
            $log = WhatsappDisconnectLog::find($logId);
            return $log && $log->last_synced_whatsapp_id !== null;
        }

        return WhatsappDisconnectLog::pendingSync()->exists()
            || Message::whereNotNull('whatsapp_id')->exists();
    }

    private function displayCheckpoint(?int $logId): void
    {
        $log = $logId
            ? WhatsappDisconnectLog::find($logId)
            : WhatsappDisconnectLog::pendingSync()->first();

        if ($log && $log->last_synced_whatsapp_id) {
            $this->line(sprintf(
                'Checkpoint → DB msg id=%d  whatsapp_id=%s  time=%s',
                $log->last_synced_message_id ?? 0,
                $log->last_synced_whatsapp_id,
                $log->last_synced_at?->toDateTimeString() ?? 'unknown'
            ));
        } else {
            $last = Message::whereNotNull('whatsapp_id')->latest('id')->first();
            if ($last) {
                $this->line(sprintf(
                    'Checkpoint (fallback) → DB msg id=%d  whatsapp_id=%s  time=%s',
                    $last->id,
                    $last->whatsapp_id,
                    $last->created_at->toDateTimeString()
                ));
            } else {
                $this->line('No checkpoint found — will import all available messages (first-connect).');
            }
        }
    }
}