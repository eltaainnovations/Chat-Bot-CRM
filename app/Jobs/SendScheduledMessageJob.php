<?php

namespace App\Jobs;

use App\Models\ScheduledMessage;
use App\Services\ScheduledMessageService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendScheduledMessageJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $scheduledMessageId
    ) {}

    /**
     * Execute the job.
     */
    public function handle(ScheduledMessageService $service): void
    {
        $scheduled = ScheduledMessage::find($this->scheduledMessageId);
        if (!$scheduled || $scheduled->status !== 'pending') {
            return;
        }

        // If dispatched slightly early (clock drift or fractional seconds), handle safely
        if ($scheduled->scheduled_at->isFuture()) {
            $diffSeconds = now()->diffInSeconds($scheduled->scheduled_at, false);
            if ($diffSeconds > 10) {
                // If significantly in the future, release back to queue
                $this->release((int) $diffSeconds);
                return;
            }
            if ($diffSeconds > 0) {
                sleep((int) $diffSeconds);
            }
        }

        $service->send($scheduled);
    }
}
