<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\WhatsAppStatusService;

class SendScheduledStatuses extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'whatsapp:send-scheduled-statuses';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Dispatches all due scheduled WhatsApp status updates';

    /**
     * Execute the console command.
     */
    public function handle(WhatsAppStatusService $statusService): int
    {
        $count = $statusService->sendDueScheduledStatuses();

        if ($count > 0) {
            $this->info("Successfully published {$count} scheduled status(es).");
        } else {
            $this->line('No due scheduled status(es) found.');
        }

        return self::SUCCESS;
    }
}
