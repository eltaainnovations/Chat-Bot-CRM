<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Jobs\SyncWhatsAppTemplateStatuses;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| WhatsApp Template Sync Schedule
|--------------------------------------------------------------------------
| Auto-sync WhatsApp template statuses from Meta every 30 minutes.
| This keeps PENDING templates updated to APPROVED/REJECTED automatically
| without needing to visit Meta Business Suite.
|
| For production, ensure your queue worker is running:
|   php artisan queue:work
|
| Or dispatch synchronously if no queue:
|   Schedule::call(fn() => app(\App\Services\WhatsAppTemplateService::class)->syncFromMeta())->everyThirtyMinutes();
*/
Schedule::job(new SyncWhatsAppTemplateStatuses)->everyThirtyMinutes()
    ->name('sync-whatsapp-templates')
    ->withoutOverlapping()
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('SyncWhatsAppTemplateStatuses scheduled job failed');
    });

/*
|--------------------------------------------------------------------------
| Dispatch Due Scheduled Messages
|--------------------------------------------------------------------------
| Checks every minute for any scheduled WhatsApp messages whose send time
| has arrived and dispatches them via WhatsAppService.
*/
Schedule::command('messages:send-scheduled')->everyMinute()
    ->name('send-scheduled-messages')
    ->withoutOverlapping();
Schedule::command('whatsapp:send-scheduled-statuses')->everyMinute()
    ->name('send-scheduled-statuses')
    ->withoutOverlapping();
Schedule::command('whatsapp:repost-statuses')->everyThirtyMinutes()->name('repost-whatsapp-statuses')->withoutOverlapping();
