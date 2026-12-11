<?php

namespace App\Jobs;

use App\Models\WhatsAppStatusRecord;
use App\Services\WhatsAppStatusService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendScheduledStatusJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $statusRecordId
    ) {}

    public function handle(WhatsAppStatusService $statusService): void
    {
        $status = WhatsAppStatusRecord::find($this->statusRecordId);
        if (!$status || $status->status !== 'scheduled') {
            return;
        }

        // If clock drift or fractional seconds caused early dispatch:
        if ($status->scheduled_at && $status->scheduled_at->isFuture()) {
            $diffSeconds = now()->diffInSeconds($status->scheduled_at, false);
            if ($diffSeconds > 10) {
                $this->release((int) $diffSeconds);
                return;
            }
            if ($diffSeconds > 0) {
                sleep((int) $diffSeconds);
            }
        }

        $statusService->send($status);
    }
}
