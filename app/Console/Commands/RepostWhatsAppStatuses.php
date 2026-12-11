<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\WhatsAppStatusService;

class RepostWhatsAppStatuses extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'whatsapp:repost-statuses';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Automatically re-posts status updates after 24h expiration to keep them showing for 3 days';

    /**
     * Execute the console command.
     */
    public function handle(WhatsAppStatusService $statusService): int
    {
        $this->info('Checking status updates set to auto-repeat for 3 days...');

        $count = $statusService->repostDueStatuses();

        $this->info("Finished status repeat check. Re-posted {$count} status(es).");

        return self::SUCCESS;
    }
}
