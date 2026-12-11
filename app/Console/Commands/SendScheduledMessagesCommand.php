<?php

namespace App\Console\Commands;

use App\Services\ScheduledMessageService;
use Illuminate\Console\Command;

class SendScheduledMessagesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'messages:send-scheduled';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Dispatch all pending scheduled WhatsApp messages that are due';

    /**
     * Execute the console command.
     */
    public function handle(ScheduledMessageService $service): int
    {
        $count = $service->sendDueMessages();
        if ($count > 0) {
            $this->info("Successfully sent {$count} scheduled message(s).");
        } else {
            $this->line('No due scheduled messages found.');
        }

        return self::SUCCESS;
    }
}
