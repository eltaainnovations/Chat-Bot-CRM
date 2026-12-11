<?php

namespace App\Services;

use App\Models\WhatsAppStatusRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class WhatsAppStatusService
{
    public function __construct(
        protected WhatsAppService $waService
    ) {}

    /**
     * Send/broadcast a single WhatsApp status update.
     */
    public function send(WhatsAppStatusRecord $status): bool
    {
        // Atomically lock record to prevent duplicate broadcasting across queue/cron/web poll
        $affected = WhatsAppStatusRecord::where('id', $status->id)
            ->whereIn('status', ['scheduled', 'failed'])
            ->update(['status' => 'publishing']);

        if ($affected === 0) {
            // Already handled or already published
            return $status->fresh()->status === 'published';
        }

        $status->refresh();

        try {
            $response = null;

            $wa = $this->waService;
            if (!empty($status->device_id)) {
                $wa = $this->waService->forDevice($status->device_id);
            } elseif (!empty($status->connected_phone)) {
                $wa = $this->waService->forPhone($status->connected_phone);
            }

            if ($status->type === 'text') {
                $response = $wa->sendMessage('status@broadcast', $status->content);
            } else {
                $fullPath = storage_path('app/public/' . $status->content);

                if (!file_exists($fullPath)) {
                    $errMsg = "Media file not found at {$fullPath}";
                    Log::error("Failed to dispatch status #{$status->id}: {$errMsg}");
                    $status->update([
                        'status'        => 'failed',
                        'error_message' => $errMsg,
                    ]);
                    return false;
                }

                if ($status->type === 'image') {
                    $response = $wa->sendImageFile('status@broadcast', $fullPath, $status->caption ?? '');
                } elseif ($status->type === 'video') {
                    $response = $wa->sendVideoFile('status@broadcast', $fullPath, $status->caption ?? '');
                }
            }

            $errorMsg = $this->extractGowaError($response);
            if ($errorMsg) {
                Log::error("Failed to dispatch status #{$status->id}: {$errorMsg}", (array) $response);
                $status->update([
                    'status'        => 'failed',
                    'error_message' => $errorMsg,
                ]);
                return false;
            }

            $newWhatsappId = $response['messages'][0]['id']
                ?? $response['_gowa']['results']['message_id']
                ?? $response['results']['message_id']
                ?? null;

            $status->update([
                'status'           => 'published',
                'whatsapp_id'      => $newWhatsappId,
                'created_at'       => Carbon::now(),
                'last_reposted_at' => Carbon::now(),
                'error_message'    => null,
            ]);

            Log::info("Successfully published WhatsApp status #{$status->id} (WA ID: {$newWhatsappId})");
            return true;

        } catch (\Throwable $e) {
            Log::error("Exception dispatching WhatsApp status #{$status->id}: " . $e->getMessage());
            $status->update([
                'status'        => 'failed',
                'error_message' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Dispatch all due scheduled WhatsApp status updates.
     */
    public function sendDueScheduledStatuses(): int
    {
        $dueStatuses = WhatsAppStatusRecord::where('status', 'scheduled')
            ->where('scheduled_at', '<=', Carbon::now())
            ->get();

        if ($dueStatuses->isEmpty()) {
            return 0;
        }

        $count = 0;
        foreach ($dueStatuses as $status) {
            if ($this->send($status)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Re-posts status updates after 24h expiration to keep them showing for 3 days.
     */
    public function repostDueStatuses(): int
    {
        $candidates = WhatsAppStatusRecord::where('is_recurring', true)
            ->where('status', 'published')
            ->where(function ($q) {
                $q->where('last_reposted_at', '<=', Carbon::now()->subHours(24))
                  ->orWhere(function ($q2) {
                      $q2->whereNull('last_reposted_at')
                         ->where('created_at', '<=', Carbon::now()->subHours(24));
                  });
            })
            ->get();

        $count = 0;
        foreach ($candidates as $status) {
            $until = $status->recurring_until;
            if (!$until && $status->created_at) {
                $until = Carbon::parse($status->created_at)->addDays(3);
            }

            if ($status->repost_count >= 3 || ($until && Carbon::now()->greaterThanOrEqualTo($until))) {
                $status->update(['is_recurring' => false]);
                Log::info("Status #{$status->id} auto-repeat completed (ran for 3 days).");
                continue;
            }

            try {
                $response = null;

                $wa = $this->waService;
                if (!empty($status->device_id)) {
                    $wa = $this->waService->forDevice($status->device_id);
                } elseif (!empty($status->connected_phone)) {
                    $wa = $this->waService->forPhone($status->connected_phone);
                }

                if ($status->type === 'text') {
                    $response = $wa->sendMessage('status@broadcast', $status->content);
                } else {
                    $fullPath = storage_path('app/public/' . $status->content);

                    if (!file_exists($fullPath)) {
                        Log::error("Cannot re-post status #{$status->id}: Media file not found at {$fullPath}");
                        continue;
                    }

                    if ($status->type === 'image') {
                        $response = $wa->sendImageFile('status@broadcast', $fullPath, $status->caption ?? '');
                    } elseif ($status->type === 'video') {
                        $response = $wa->sendVideoFile('status@broadcast', $fullPath, $status->caption ?? '');
                    }
                }

                $errorMsg = $this->extractGowaError($response);
                if ($errorMsg) {
                    Log::error("Failed to re-post status #{$status->id}: {$errorMsg}", (array) $response);
                    continue;
                }

                $newWhatsappId = $response['messages'][0]['id']
                    ?? $response['_gowa']['results']['message_id']
                    ?? $response['results']['message_id']
                    ?? null;

                $newCount = ($status->repost_count ?? 1) + 1;
                $isStillRecurring = $newCount < 3 && (!$until || Carbon::now()->lessThan($until));

                $status->update([
                    'whatsapp_id'      => $newWhatsappId,
                    'last_reposted_at' => Carbon::now(),
                    'repost_count'     => $newCount,
                    'is_recurring'     => $isStillRecurring,
                ]);

                Log::info("Successfully re-posted status #{$status->id} (day {$newCount}/3)");
                $count++;

            } catch (\Throwable $e) {
                Log::error("Exception while re-posting status #{$status->id}: " . $e->getMessage());
            }
        }

        return $count;
    }

    /**
     * Extract a human-readable error message from a GoWA API response.
     */
    public function extractGowaError(?array $response): ?string
    {
        if ($response === null) {
            return 'No response from WhatsApp API.';
        }

        $gowa       = $response['_gowa'] ?? [];
        $httpStatus = $gowa['http_status'] ?? 200;

        if ($httpStatus >= 400) {
            $msg = $gowa['message']
                ?? $gowa['error']
                ?? (isset($gowa['errors'][0]) ? $gowa['errors'][0] : null)
                ?? ($gowa['results']['message'] ?? null)
                ?? ($gowa['results']['error']   ?? null)
                ?? null;

            if ($msg && is_string($msg)) {
                return $msg;
            }

            return "WhatsApp API returned HTTP {$httpStatus}. "
                 . "Please check your phone's WhatsApp Status Privacy settings: "
                 . "WhatsApp → Settings → Privacy → Status → 'My Contacts'.";
        }

        if (!empty($gowa['error'])) {
            return is_string($gowa['error']) ? $gowa['error'] : 'WhatsApp API error';
        }

        if (
            isset($gowa['code']) &&
            $gowa['code'] !== 'SUCCESS' &&
            $gowa['code'] !== 200 &&
            $gowa['code'] !== '200'
        ) {
            $msg = $gowa['message'] ?? $gowa['error'] ?? null;
            return $msg ? (string) $msg : "WhatsApp API error (code: {$gowa['code']})";
        }

        return null;
    }
}
