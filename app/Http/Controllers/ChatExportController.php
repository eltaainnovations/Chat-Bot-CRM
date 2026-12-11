<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Contact;
use App\Models\Message;
use App\Services\ChatExportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ChatExportController
 *
 * Handles signed-URL download requests for chat exports.
 * Called by ExportChat Livewire component for small exports (≤ 20 conversations).
 * Larger exports go through ExportChatJob + email delivery.
 *
 * Route (add to routes/web.php):
 *   Route::get('/chat/export/download', [ChatExportController::class, 'download'])
 *       ->middleware(['auth', 'signed'])
 *       ->name('chat.export.download');
 */
class ChatExportController extends Controller
{
    public function __construct(private readonly ChatExportService $exportService)
    {
    }

    /**
     * Stream the export file to the browser.
     */
    public function download(Request $request): Response|StreamedResponse
    {
        $user    = Auth::user();
        $isAdmin = $user->hasRole('Super Admin') || $user->hasRole('Admin');

        $scope          = $request->query('scope', 'single');
        $format         = $request->query('format', 'pdf');
        $conversationId = $request->query('conversation_id');
        $contactId      = $request->query('contact_id');
        $dateFrom       = $request->query('date_from');
        $dateTo         = $request->query('date_to');

        // ── Build conversation list ────────────────────────────────────
        if ($scope === 'single' && $conversationId) {
            $conversation = Conversation::with([
                    'contact',
                    'messages' => fn($q) => $q->orderBy('created_at', 'asc'),
                    'messages.sender',
                ])->find($conversationId);

            if (!$conversation || !$conversation->isAccessibleBy($user)) {
                abort(403, 'Access denied to this conversation.');
            }

            $conversations = collect([$conversation]);
        } else {
            // Eager-load messages constrained to the selected date range so only
            // messages within the period are included in the export file.
            $messagesConstraint = function ($q) use ($dateFrom, $dateTo) {
                $q->orderBy('created_at', 'asc');
                if ($dateFrom) {
                    $q->whereDate('created_at', '>=', $dateFrom);
                }
                if ($dateTo) {
                    $q->whereDate('created_at', '<=', $dateTo);
                }
            };

            $query = Conversation::with([
                'contact',
                'messages'        => $messagesConstraint,
                'messages.sender',
            ]);

            if (!$isAdmin) {
                $query->visibleTo($user);
            }

            if ($contactId) {
                $query->where('contact_id', $contactId);
            }

            // Filter conversations that HAVE at least one message in the selected
            // date range — not by when the conversation itself was created.
            // This ensures conversations started before the range but with recent
            // messages are correctly included.
            if ($dateFrom || $dateTo) {
                $query->whereHas('messages', function ($q) use ($dateFrom, $dateTo) {
                    if ($dateFrom) {
                        $q->whereDate('created_at', '>=', $dateFrom);
                    }
                    if ($dateTo) {
                        $q->whereDate('created_at', '<=', $dateTo);
                    }
                });
            }

            // No hard limit here — the Livewire component already routes anything
            // > 20 conversations to a background job. This path is only reached for
            // ≤ 20 conversations, so we fetch them all to get every message.
            $conversations = $query->get();
        }

        if ($conversations->isEmpty()) {
            abort(404, 'No conversations found matching your export criteria.');
        }

        // ── Generate file ──────────────────────────────────────────────
        $filename  = $this->buildFilename($scope, $format, $conversationId, $contactId);
        $mimeType  = $this->mimeFor($format);

        return match ($format) {
            'pdf'   => $this->exportService->streamPdf($conversations, $filename),
            'excel' => $this->exportService->streamExcel($conversations, $filename),
            'csv'   => $this->exportService->streamCsv($conversations, $filename),
            'txt'   => $this->exportService->streamTxt($conversations, $filename),
            default => abort(400, 'Unsupported export format.'),
        };
    }

    /* ─── Helpers ──────────────────────────────────────────────── */

    private function buildFilename(
        string $scope,
        string $format,
        ?string $convId,
        ?string $contactId
    ): string {
        $ts   = now()->format('Ymd_His');
        $base = $scope === 'single' ? "chat_{$convId}" : 'all_chats';

        if ($contactId && $scope !== 'single') {
            $contact = Contact::find($contactId);
            if ($contact) {
                $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $contact->name ?? $contact->phone);
                $base = "chats_{$safe}";
            }
        }

        $ext = match ($format) {
            'excel' => 'xlsx',
            default => $format,
        };

        return "{$base}_{$ts}.{$ext}";
    }

    private function mimeFor(string $format): string
    {
        return match ($format) {
            'pdf'   => 'application/pdf',
            'excel' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'csv'   => 'text/csv',
            'txt'   => 'text/plain',
            default => 'application/octet-stream',
        };
    }
public function jobDownload(Request $request): \Symfony\Component\HttpFoundation\BinaryFileResponse
{
    $path     = $request->query('path');
    $filename = $request->query('filename', basename($path));

    // Security: ensure path is within the exports directory
    if (!str_starts_with($path, 'exports/')) {
        abort(403);
    }

    if (!\Illuminate\Support\Facades\Storage::exists($path)) {
        abort(404, 'Export file not found or has expired.');
    }

    return \Illuminate\Support\Facades\Storage::download($path, $filename);
}

}