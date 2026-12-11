<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Setting;
use App\Services\AiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiChatController extends Controller
{
    protected AiService $aiService;

    public function __construct(AiService $aiService)
    {
        $this->aiService = $aiService;
    }

    /**
     * Fast autocomplete endpoint invoked on debounced keystrokes.
     */
    public function autocomplete(Request $request): JsonResponse
    {
        $enabled = Setting::getEncrypted('ENABLE_AI_AUTOCOMPLETE', 'true') !== 'false';
        if (!$enabled || !AiService::isConfigured()) {
            return response()->json(['suggestion' => null]);
        }

        $draft = trim((string) $request->input('draft', ''));
        if (strlen($draft) < 1) {
            return response()->json(['suggestion' => null]);
        }

        $convId = (int) $request->input('conversation_id');
        $recentMessages = [];

        if ($convId > 0) {
            $conv = Conversation::find($convId);
            if ($conv && $conv->isAccessibleBy($request->user())) {
                $recentMessages = $this->getRecentMessages($convId);
            }
        }

        $res = $this->aiService->getAutocompleteSuggestion($draft, $recentMessages);

        return response()->json([
            'suggestion' => $res['suggestion'] ?? null,
            'full'       => $res['full'] ?? null,
        ]);
    }

    /**
     * Context-aware smart replies based on recent conversation.
     */
    public function smartReplies(Request $request): JsonResponse
    {
        $enabled = Setting::getEncrypted('ENABLE_AI_SMART_REPLIES', 'true') !== 'false';
        if (!$enabled || !AiService::isConfigured()) {
            return response()->json(['replies' => []]);
        }

        $convId = (int) $request->input('conversation_id');
        $conv = Conversation::find($convId);
        if (!$conv || !$conv->isAccessibleBy($request->user())) {
            return response()->json(['replies' => []]);
        }

        $recentMessages = $this->getRecentMessages($convId);
        if (empty($recentMessages)) {
            return response()->json(['replies' => []]);
        }

        // Cache smart replies for 3 minutes keyed by last message id
        $lastMsg = Message::where('conversation_id', $convId)->orderByDesc('id')->first();
        $cacheKey = 'ai_smart_rep_' . $convId . '_' . ($lastMsg?->id ?? 0);

        if ($request->boolean('refresh')) {
            \Illuminate\Support\Facades\Cache::forget($cacheKey);
        } else {
            $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
            if (!empty($cached) && is_array($cached)) {
                return response()->json(['replies' => $cached]);
            }
        }

        $replies = $this->aiService->generateSmartReplies($recentMessages);
        if (!empty($replies)) {
            \Illuminate\Support\Facades\Cache::put($cacheKey, $replies, 180);
            return response()->json(['replies' => $replies]);
        }

        $errorMsg = (AiService::getLastErrorType() === 'rate_limit')
            ? 'AI rate limit reached. Please wait a moment.'
            : null;

        return response()->json([
            'replies' => [],
            'error'   => $errorMsg,
        ]);
    }

    /**
     * Generate an AI message in the AI Studio tab.
     */
    public function generate(Request $request): JsonResponse
    {
        if (!AiService::isConfigured()) {
            return response()->json([
                'message' => 'AI is not configured. Please add your free Gemini or Groq API key in Settings.'
            ]);
        }

        $prompt = trim((string) $request->input('prompt', ''));
        $tone = (string) $request->input('tone', 'formal');
        $convId = (int) $request->input('conversation_id');

        $recentMessages = [];
        if ($convId > 0) {
            $conv = Conversation::find($convId);
            if ($conv && $conv->isAccessibleBy($request->user())) {
                $recentMessages = $this->getRecentMessages($convId);
            }
        }

        $result = $this->aiService->generateCustomMessage($prompt, $recentMessages, $tone);

        return response()->json(['message' => $result]);
    }

    /**
     * Helper to get formatted recent messages from a conversation.
     */
    protected function getRecentMessages(int $convId, int $limit = 6): array
    {
        return Message::where('conversation_id', $convId)
            ->where('is_internal', false)
            ->where('status', '!=', 'revoked')
            ->whereNotNull('body')
            ->where('body', '!=', '')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->map(fn($m) => [
                'role'   => $m->isOutgoing() ? 'agent' : 'customer',
                'sender' => $m->isOutgoing() ? ($m->sender?->name ?? 'You (Agent)') : ($m->group_sender_name ?: 'Customer'),
                'text'   => $m->body,
            ])
            ->values()
            ->all();
    }
}
