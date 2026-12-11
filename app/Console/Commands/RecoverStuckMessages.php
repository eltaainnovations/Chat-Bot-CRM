<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Message;

class RecoverStuckMessages extends Command
{
    protected $signature = 'messages:recover-stuck {--apply : Actually write the recovered text instead of just reporting}';
    protected $description = 'Find stuck empty text messages and recover their content from webhook logs';

    public function handle()
    {
        $apply = $this->option('apply');

        $stuck = Message::where(function ($q) {
                $q->where('body', '')->orWhereNull('body');
            })
            ->whereNull('media_url')
            ->where('type', 'text')
            ->get(['id', 'whatsapp_id', 'conversation_id', 'created_at']);

        $this->info("Found {$stuck->count()} stuck message(s). Mode: " . ($apply ? 'APPLY' : 'DRY RUN'));

        $logFiles = glob(storage_path('logs/webhook-*.log'));
        if (empty($logFiles)) {
            $this->error('No webhook log files found at storage/logs/webhook-*.log');
            return 1;
        }

        $recovered = 0;
        $notFound  = 0;
        $rows      = [];

        foreach ($stuck as $msg) {
            $foundBody = null;

            foreach ($logFiles as $logFile) {
                // Grep this log file for lines mentioning this whatsapp_id
                $cmd = 'grep -F ' . escapeshellarg($msg->whatsapp_id) . ' ' . escapeshellarg($logFile);
                $output = shell_exec($cmd);
                if (!$output) continue;

                foreach (explode("\n", trim($output)) as $line) {
                    // Pull out the JSON portion of the log line (starts at the first '{')
                    $jsonStart = strpos($line, '{');
                    if ($jsonStart === false) continue;

                    $jsonStr = substr($line, $jsonStart);
                    $data = json_decode($jsonStr, true);
                    if (!is_array($data)) continue;

                    $body = $data['payload']['body'] ?? null;
                    if (is_string($body) && trim($body) !== '') {
                        $foundBody = $body;
                        break 2; // stop scanning once we find real content
                    }
                }
            }

            if ($foundBody !== null) {
                $rows[] = [$msg->id, $msg->whatsapp_id, $msg->conversation_id, mb_strimwidth($foundBody, 0, 50, '...')];
                $recovered++;

                if ($apply) {
                    Message::where('id', $msg->id)->update(['body' => $foundBody]);
                }
            } else {
                $notFound++;
            }
        }

        $this->table(['Msg ID', 'WhatsApp ID', 'Conv ID', 'Recovered Body'], $rows);
        $this->info("Recoverable: {$recovered} | Not found in logs: {$notFound}");

        if (!$apply && $recovered > 0) {
            $this->warn('This was a DRY RUN — no changes were made. Re-run with --apply to save these.');
        }

        return 0;
    }
}