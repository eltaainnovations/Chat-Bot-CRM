<?php

namespace App\Jobs;

use App\Models\Conversation;
use App\Models\User;
use App\Services\ChatExportService;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * ExportChatJob
 *
 * Handles large bulk chat exports (> 20 conversations) in the background.
 *
 * Flow:
 *  1. ExportChat Livewire component dispatches this job via Bus::batch().
 *  2. Job queries conversations in chunks, builds the file on disk.
 *  3. Stores the file in storage/app/exports/<user_id>/<filename>.
 *  4. Sends an email to the requesting user with a signed download link.
 *  5. File auto-expires after 24 hours (handled by a scheduled command or
 *     the existing PurgeExpiredMedia pattern in the codebase).
 *
 * Queue: Use the 'exports' queue (or default) — add to config/queue.php if needed.
 *
 * Performance:
 *  - Uses chunk(50) to avoid memory exhaustion on large datasets.
 *  - Streams CSV/TXT directly; builds spreadsheet incrementally for Excel.
 *  - PDF generation for bulk exports is intentionally restricted to ≤ 200 conversations
 *    to avoid DomPDF timeout; larger PDF requests are split by the dispatcher.
 */
class ExportChatJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Max execution time: 10 minutes for very large exports.
     */
    public int $timeout = 600;

    /**
     * Retry once on transient failures.
     */
    public int $tries = 2;

    public function __construct(private readonly array $params)
    {
    }

    /* ─────────────────────────────────────────────────────────────
     |  Execute
     |──────────────────────────────────────────────────────────── */

    public function handle(ChatExportService $exportService): void
    {
        // Skip if the entire batch was cancelled
        if ($this->batch()?->cancelled()) {
            return;
        }

        $user   = User::findOrFail($this->params['user_id']);
        $format = $this->params['format'];
        $ts     = now()->format('Ymd_His');
        $ext    = $format === 'excel' ? 'xlsx' : $format;

        $dir      = "exports/{$user->id}";
        $filename = "chat_export_{$ts}.{$ext}";
        $path     = "{$dir}/{$filename}";

        Storage::makeDirectory($dir);

        Log::info('ExportChatJob: starting', [
            'user'   => $user->id,
            'format' => $format,
            'params' => $this->params,
        ]);

        // ── Build conversation query ───────────────────────────────────
        // Eager-load messages constrained to the selected date range so only
        // messages within the period are written to the export file.
        $messagesConstraint = function ($q) {
            $q->orderBy('created_at', 'asc');
            if (!empty($this->params['date_from'])) {
                $q->whereDate('created_at', '>=', $this->params['date_from']);
            }
            if (!empty($this->params['date_to'])) {
                $q->whereDate('created_at', '<=', $this->params['date_to']);
            }
        };

        $query = Conversation::with([
            'contact',
            'messages'        => $messagesConstraint,
            'messages.sender',
        ]);

        if (!$this->params['is_admin']) {
            // Re-apply visibility scope for non-admins even in background job
            $query->visibleTo($user);
        }

        if (!empty($this->params['contact_id'])) {
            $query->where('contact_id', $this->params['contact_id']);
        }

        // Filter conversations that HAVE at least one message in the selected
        // date range — not by when the conversation itself was created.
        // This ensures conversations started before the range but with recent
        // messages are correctly included.
        if (!empty($this->params['date_from']) || !empty($this->params['date_to'])) {
            $query->whereHas('messages', function ($q) {
                if (!empty($this->params['date_from'])) {
                    $q->whereDate('created_at', '>=', $this->params['date_from']);
                }
                if (!empty($this->params['date_to'])) {
                    $q->whereDate('created_at', '<=', $this->params['date_to']);
                }
            });
        }

        // ── Route to format-specific handler ─────────────────────────
        match ($format) {
            'csv'   => $this->writeCsv($exportService, $query, $path),
            'txt'   => $this->writeTxt($exportService, $query, $path),
            'excel' => $this->writeExcel($exportService, $query, $path),
            'pdf'   => $this->writePdf($exportService, $query, $path),
            default => throw new \InvalidArgumentException("Unsupported format: {$format}"),
        };

        Log::info('ExportChatJob: file written', ['path' => $path]);

        // ── Notify user ────────────────────────────────────────────────
        $downloadUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'chat.export.job-download',
            now()->addHours(24),
            ['path' => $path, 'filename' => $filename]
        );

        // Send email notification (uses Laravel's built-in mail system)
        Mail::to($user->email)->send(new \App\Mail\ChatExportReady($user, $downloadUrl, $filename));

        Log::info('ExportChatJob: complete, notification sent', ['user' => $user->id]);
    }

    /* ─────────────────────────────────────────────────────────────
     |  Format writers (chunked for memory safety)
     |──────────────────────────────────────────────────────────── */

    private function writeCsv(ChatExportService $service, $query, string $path): void
    {
        $stream = Storage::writeStream($path, '');
        $handle = Storage::readStream($path);

        // Re-open for append
        $absolutePath = Storage::path($path);
        $fp = fopen($absolutePath, 'w');

        // UTF-8 BOM
        fwrite($fp, "\xEF\xBB\xBF");

        fputcsv($fp, [
            'Conversation ID', 'Contact Name', 'Phone', 'Status',
            'Direction', 'Sender', 'Message', 'Type',
            'Media Reference', 'Is Internal Note', 'Timestamp',
        ]);

        $query->chunk(50, function ($conversations) use ($service, $fp) {
            $rows = $service->buildStructuredData($conversations);
            foreach ($rows as $conv) {
                foreach ($conv['messages'] as $msg) {
                    fputcsv($fp, [
                        $conv['id'],
                        $conv['contact']['name'],
                        $conv['contact']['phone'],
                        $conv['status'],
                        $msg['direction'],
                        $msg['sender'],
                        $msg['body'],
                        $msg['type'],
                        $msg['media_reference'] ?? '',
                        $msg['is_internal'] ? 'Yes' : 'No',
                        $msg['timestamp'],
                    ]);
                }
            }
        });

        fclose($fp);
    }

    private function writeTxt(ChatExportService $service, $query, string $path): void
    {
        $absolutePath = Storage::path($path);
        $fp = fopen($absolutePath, 'w');
        $divider = str_repeat('─', 72) . "\n";

        $query->chunk(50, function ($conversations) use ($service, $fp, $divider) {
            $data = $service->buildStructuredData($conversations);
            foreach ($data as $conv) {
                fwrite($fp, "╔" . str_repeat("═", 70) . "╗\n");
                fwrite($fp, "║  CONVERSATION #{$conv['id']}" . str_repeat(" ", max(0, 54 - strlen($conv['id']))) . "║\n");
                fwrite($fp, "╚" . str_repeat("═", 70) . "╝\n\n");
                fwrite($fp, "Contact : {$conv['contact']['name']}\n");
                fwrite($fp, "Phone   : {$conv['contact']['phone']}\n");
                fwrite($fp, "Status  : {$conv['status']}\n\n");
                fwrite($fp, $divider . "\n");

                foreach ($conv['messages'] as $msg) {
                    $prefix = $msg['direction'] === 'inbound' ? '← ' : '→ ';
                    $note   = $msg['is_internal'] ? ' [Internal Note]' : '';
                    $media  = $msg['media_reference'] ? "\n   📎 Media: {$msg['media_reference']}" : '';
                    fwrite($fp, "[{$msg['timestamp']}] {$prefix}{$msg['sender']}{$note}\n");
                    fwrite($fp, "   " . wordwrap($msg['body'], 68, "\n   ", true) . $media . "\n\n");
                }
                fwrite($fp, "\n\n");
            }
        });

        fclose($fp);
    }

    private function writeExcel(ChatExportService $service, $query, string $path): void
    {
        // Collect all conversations (memory-bounded by chunk processing)
        $allConversations = collect();
        $query->chunk(50, function ($batch) use (&$allConversations) {
            $allConversations = $allConversations->merge($batch);
        });

        // Use the service to generate the spreadsheet
        $response = $service->streamExcel($allConversations, basename($path));

        // Capture the streamed output
        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        Storage::put($path, $content);
    }

    private function writePdf(ChatExportService $service, $query, string $path): void
    {
        $allConversations = collect();
        $query->limit(200)->chunk(50, function ($batch) use (&$allConversations) {
            $allConversations = $allConversations->merge($batch);
        });

        $response = $service->streamPdf($allConversations, basename($path));
        Storage::put($path, $response->getContent());
    }

    /* ─────────────────────────────────────────────────────────────
     |  Error handling
     |──────────────────────────────────────────────────────────── */

    public function failed(\Throwable $exception): void
    {
        Log::error('ExportChatJob: failed', [
            'user'      => $this->params['user_id'] ?? 'unknown',
            'exception' => $exception->getMessage(),
        ]);

        // Optionally notify the user of failure via email here.
    }
}