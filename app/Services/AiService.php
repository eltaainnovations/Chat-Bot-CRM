<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

/**
 * AiService — Handles all AI integrations (Groq & Google Gemini).
 *
 * Key design decisions:
 * - Dynamic model discovery: queries each provider's /models endpoint once per hour
 *   so the system automatically adapts when models are added, renamed, or retired.
 * - On 404/model_decommissioned errors, the cached model is immediately busted so the
 *   next request discovers a fresh working model rather than retrying a dead one for an hour.
 * - Every public method is fully independent; partial failures are logged but never throw.
 */
class AiService
{
    protected static ?string $lastErrorType = null;

    public static function getLastErrorType(): ?string
    {
        return self::$lastErrorType;
    }

    public static function resetLastErrorType(): void
    {
        self::$lastErrorType = null;
    }

    /**
     * Resolves host IP via system IPv4 DNS (bypassing broken macOS link-local IPv6 DNS resolver)
     * and caches for 5 minutes.
     */
    public static function resolveHost(string $host): string
    {
        return Cache::remember('dns_v4_' . $host, 300, function () use ($host) {
            $ip = @gethostbyname($host);
            return ($ip && $ip !== $host && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) ? $ip : $host;
        });
    }

    /**
     * Build cURL options with pre-resolved IP to guarantee sub-second DNS without IPv6 timeouts.
     */
    public static function curlOptionsForHost(string $host, int $port = 443): array
    {
        $options = [
            'curl' => [
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            ],
        ];

        $ip = self::resolveHost($host);
        if ($ip && $ip !== $host) {
            $options['curl'][CURLOPT_RESOLVE] = ["{$host}:{$port}:{$ip}"];
        }

        return $options;
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  Config helpers
    // ─────────────────────────────────────────────────────────────────────────

    public static function getGeminiApiKey(): ?string
    {
        try {
            return Setting::getEncrypted('GEMINI_API_KEY') ?: env('GEMINI_API_KEY') ?: null;
        } catch (\Throwable) {
            return env('GEMINI_API_KEY') ?: null;
        }
    }

    public static function getGroqApiKey(): ?string
    {
        try {
            return Setting::getEncrypted('GROQ_API_KEY') ?: env('GROQ_API_KEY') ?: null;
        } catch (\Throwable) {
            return env('GROQ_API_KEY') ?: null;
        }
    }

    public static function getBusinessContext(): string
    {
        $default = 'You are an intelligent, courteous WhatsApp customer support assistant. Keep replies concise, polite, clear, and professional. Never invent facts.';
        try {
            return Setting::getEncrypted('AI_BUSINESS_CONTEXT') ?: env('AI_BUSINESS_CONTEXT', $default);
        } catch (\Throwable) {
            return env('AI_BUSINESS_CONTEXT', $default);
        }
    }

    public static function isConfigured(): bool
    {
        if (!Setting::isAiEnabled()) {
            return false;
        }

        return !empty(self::getGeminiApiKey()) || !empty(self::getGroqApiKey());
    }

    public static function isEnabled(): bool
    {
        return Setting::isAiEnabled();
    }

    public static function getProvider(): string
    {
        try {
            return Setting::getEncrypted('AI_PROVIDER', 'auto') ?: 'auto';
        } catch (\Throwable) {
            return env('AI_PROVIDER', 'auto') ?: 'auto';
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  Quota & Usage Tracking
    // ─────────────────────────────────────────────────────────────────────────

    public static function recordGeminiRequest(): void
    {
        $key = 'ai_gemini_requests_' . date('Y-m-d');
        if (!Cache::has($key)) {
            Cache::put($key, 1, now()->endOfDay());
        } else {
            Cache::increment($key);
        }
    }

    public static function recordGroqTokens(?int $remaining): void
    {
        if ($remaining !== null && $remaining >= 0) {
            Cache::put('ai_groq_remaining_tokens', $remaining, now()->addDay());
        }
    }

    public static function getGeminiUsageText(): string
    {
        $key   = 'ai_gemini_requests_' . date('Y-m-d');
        $used  = (int) Cache::get($key, 0);
        $total = 1500;
        $rem   = max(0, $total - $used);
        $pct   = $total > 0 ? (int) round(($rem / $total) * 100) : 100;

        return "{$used} / " . number_format($total) . " requests today ({$pct}% remaining)";
    }

    public static function getGroqRemainingTokensText(): string
    {
        $tokens = Cache::get('ai_groq_remaining_tokens');
        if ($tokens !== null && is_numeric($tokens)) {
            return number_format((int) $tokens) . ' tokens remaining';
        }

        return '8,000 tokens / min';
    }

    public static function refreshGroqTokens(): ?int
    {
        $apiKey = self::getGroqApiKey();
        if (empty($apiKey)) return null;

        try {
            $service = app(self::class);
            $model   = $service->getActiveGroqModel();
            if (!$model) return null;

            $response = Http::timeout(5)
                ->connectTimeout(3)
                ->withOptions(self::curlOptionsForHost('api.groq.com'))
                ->retry(1, 150, throw: false)
                ->withHeaders(['Authorization' => "Bearer {$apiKey}", 'Content-Type' => 'application/json'])
                ->post('https://api.groq.com/openai/v1/chat/completions', [
                    'model'      => $model,
                    'messages'   => [['role' => 'user', 'content' => 'hi']],
                    'max_tokens' => 1,
                ]);

            if ($response) {
                $rem = $response->header('x-ratelimit-remaining-tokens')
                    ?? $response->header('X-Ratelimit-Remaining-Tokens');

                if ($rem !== null && is_numeric($rem)) {
                    $count = (int) $rem;
                    Cache::put('ai_groq_remaining_tokens', $count, now()->addDay());
                    return $count;
                }
            }
        } catch (\Throwable $e) {
            Log::debug('AiService: refreshGroqTokens ping failed: ' . $e->getMessage());
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  Dynamic model discovery (auto-heals when providers retire models)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Returns the best available Gemini model for this API key.
     * Queries the ListModels endpoint and caches the result for 1 hour.
     */
    public function getActiveGeminiModel(): string
    {
        $apiKey = self::getGeminiApiKey();
        if (empty($apiKey)) return 'gemini-flash-lite-latest';

        $cacheKey = 'ai_gemini_model_' . substr(md5($apiKey), 0, 8);
        $cached   = Cache::get($cacheKey);
        if (!empty($cached)) return $cached;

        try {
            $response = Http::timeout(6)
                ->connectTimeout(3)
                ->withOptions(self::curlOptionsForHost('generativelanguage.googleapis.com'))
                ->retry(1, 150, throw: false)
                ->get("https://generativelanguage.googleapis.com/v1beta/models?key=" . urlencode($apiKey));

            if ($response && $response->successful()) {
                $models  = $response->json('models') ?? [];
                $names   = array_map(fn($m) => str_replace('models/', '', $m['name'] ?? ''), $models);

                // Order of preference — verified ultra-fast working models first
                $prefer = [
                    'gemini-flash-lite-latest',
                    'gemini-3.5-flash-lite',
                    'gemini-3-flash-preview',
                    'gemini-3.1-pro-preview',
                    'gemini-flash-latest',
                ];
                foreach ($prefer as $p) {
                    if (in_array($p, $names, true)) {
                        Log::info("AiService: selected Gemini model '{$p}' for this key.");
                        Cache::put($cacheKey, $p, 3600);
                        return $p;
                    }
                }

                // Last resort: pick any model that supports generateContent
                foreach ($models as $m) {
                    if (in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true)) {
                        $name = str_replace('models/', '', $m['name']);
                        Log::info("AiService: fallback Gemini model '{$name}'.");
                        Cache::put($cacheKey, $name, 3600);
                        return $name;
                    }
                }
            } else {
                Log::warning('AiService: Gemini ListModels failed: ' . ($response ? $response->status() : 'no response'));
            }
        } catch (\Throwable $e) {
            Log::warning('AiService: Gemini ListModels exception: ' . $e->getMessage());
        }

        return 'gemini-flash-lite-latest'; // verified fast fallback
    }

    /**
     * Returns the best available Groq chat model for this API key.
     * Queries the /models endpoint and caches for 1 hour.
     */
    public function getActiveGroqModel(): ?string
    {
        $apiKey = self::getGroqApiKey();
        if (empty($apiKey)) return null;

        $cacheKey = 'ai_groq_model_' . substr(md5($apiKey), 0, 8);
        $cached   = Cache::get($cacheKey);
        if (!empty($cached)) return $cached;

        try {
            $response = Http::timeout(6)
                ->connectTimeout(3)
                ->withOptions(self::curlOptionsForHost('api.groq.com'))
                ->retry(1, 150, throw: false)
                ->withHeaders(['Authorization' => "Bearer {$apiKey}"])
                ->get('https://api.groq.com/openai/v1/models');

            if ($response && $response->successful()) {
                $ids = array_column($response->json('data') ?? [], 'id');
                Log::info('AiService: Groq models on account: ' . implode(', ', $ids));

                // Known good conversational models in preference order (verified active)
                $prefer = [
                    'openai/gpt-oss-20b',
                    'qwen/qwen3.8-27b',
                    'openai/gpt-oss-120b',
                    'llama-3.3-70b-versatile',
                    'llama-3.1-8b-instant',
                    'allam-2-7b',
                ];
                foreach ($prefer as $p) {
                    if (in_array($p, $ids, true)) {
                        Log::info("AiService: selected Groq model '{$p}'.");
                        Cache::put($cacheKey, $p, 3600);
                        return $p;
                    }
                }

                // Skip audio/guard/embedding models and pick the first chat model
                $skip = ['whisper', 'guard', 'orpheus', 'safeguard', 'embed', 'tts'];
                foreach ($ids as $id) {
                    $lower = strtolower($id);
                    $bad   = false;
                    foreach ($skip as $s) {
                        if (str_contains($lower, $s)) { $bad = true; break; }
                    }
                    if (!$bad) {
                        Log::info("AiService: fallback Groq model '{$id}'.");
                        Cache::put($cacheKey, $id, 3600);
                        return $id;
                    }
                }
            } else {
                Log::warning('AiService: Groq ListModels failed: ' . ($response ? $response->status() : 'no response'));
            }
        } catch (\Throwable $e) {
            Log::warning('AiService: Groq ListModels exception: ' . $e->getMessage());
        }

        return 'openai/gpt-oss-20b';
    }

    /**
     * Flush the cached active model for a provider so the next call re-discovers.
     * Called automatically when a model returns 404/400.
     */
    protected function bustModelCache(string $provider): void
    {
        $apiKey = $provider === 'gemini' ? self::getGeminiApiKey() : self::getGroqApiKey();
        if (!$apiKey) return;
        $prefix = $provider === 'gemini' ? 'ai_gemini_model_' : 'ai_groq_model_';
        Cache::forget($prefix . substr(md5($apiKey), 0, 8));
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  Low-level API callers
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Call the Google Gemini generateContent API.
     */
    protected function callGemini(string $prompt, float $temperature = 0.5, int $maxTokens = 500): ?string
    {
        $apiKey = self::getGeminiApiKey();
        if (empty($apiKey)) return null;

        $model = $this->getActiveGeminiModel();

        try {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($apiKey);

            $response = Http::timeout(8)
                ->connectTimeout(3)
                ->withOptions(self::curlOptionsForHost('generativelanguage.googleapis.com'))
                ->retry(1, 150, throw: false)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post($url, [
                    'contents'         => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                    'generationConfig' => ['temperature' => $temperature, 'maxOutputTokens' => $maxTokens],
                ]);

            if ($response && $response->successful()) {
                self::recordGeminiRequest();
                $text = $response->json('candidates.0.content.parts.0.text');
                return !empty($text) ? trim($text) : null;
            }

            if ($response) {
                $status = $response->status();
                if ($status === 429) {
                    self::$lastErrorType = 'rate_limit';
                    Log::warning("AiService: Gemini ({$model}) Rate limit reached (HTTP 429)");
                } else {
                    Log::warning("AiService: Gemini ({$model}) {$status}: " . substr($response->body(), 0, 300));
                }
                if (in_array($status, [400, 404], true)) {
                    $this->bustModelCache('gemini');
                }
            }
        } catch (\Throwable $e) {
            Log::error("AiService: Gemini ({$model}) exception: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Call the Groq Chat Completions API.
     */
    protected function callGroq(array $messages, float $temperature = 0.4, int $maxTokens = 300, ?string $model = null): ?string
    {
        $apiKey = self::getGroqApiKey();
        if (empty($apiKey)) return null;

        $model ??= $this->getActiveGroqModel();
        if (empty($model)) return null;

        try {
            $response = Http::timeout(6)
                ->connectTimeout(3)
                ->withOptions(self::curlOptionsForHost('api.groq.com'))
                ->retry(1, 150, throw: false)
                ->withHeaders(['Authorization' => "Bearer {$apiKey}", 'Content-Type' => 'application/json'])
                ->post('https://api.groq.com/openai/v1/chat/completions', [
                    'model'       => $model,
                    'messages'    => $messages,
                    'temperature' => $temperature,
                    'max_tokens'  => $maxTokens,
                ]);

            if ($response) {
                $rem = $response->header('x-ratelimit-remaining-tokens')
                    ?? $response->header('X-Ratelimit-Remaining-Tokens');
                if ($rem !== null && is_numeric($rem)) {
                    self::recordGroqTokens((int) $rem);
                }

                if ($response->successful()) {
                    $content = $response->json('choices.0.message.content');
                    return !empty($content) ? $content : null;
                }

                $status = $response->status();
                if ($status === 429) {
                    self::$lastErrorType = 'rate_limit';
                    Log::warning("AiService: Groq ({$model}) Rate limit reached (HTTP 429)");
                } else {
                    Log::warning("AiService: Groq ({$model}) {$status}: " . substr($response->body(), 0, 300));
                }

                if (in_array($status, [400, 404], true)) {
                    $this->bustModelCache('groq');
                }
            }
        } catch (\Throwable $e) {
            Log::error("AiService: Groq ({$model}) exception: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Try providers in the user-configured order (auto → Groq first, else Gemini first).
     * Returns the first non-empty response or null.
     */
    protected function callAny(array $groqMessages, string $geminiPrompt, float $temperature, int $maxTokens): ?string
    {
        self::$lastErrorType = null;
        $provider = self::getProvider();

        $tryGroq = function () use ($groqMessages, $temperature, $maxTokens): ?string {
            return !empty(self::getGroqApiKey())
                ? $this->callGroq($groqMessages, $temperature, $maxTokens)
                : null;
        };

        $tryGemini = function () use ($geminiPrompt, $temperature, $maxTokens): ?string {
            return !empty(self::getGeminiApiKey())
                ? $this->callGemini($geminiPrompt, $temperature, $maxTokens)
                : null;
        };

        if ($provider === 'gemini') {
            return $tryGemini() ?? $tryGroq();
        }

        // 'groq' or 'auto' — Groq first (faster & free-tier friendly)
        return $tryGroq() ?? $tryGemini();
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  Public AI features
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Generate 4 smart reply suggestions based on recent conversation history.
     *
     * @param array<array{role: string, sender: string, text: string}> $recentMessages
     */
    public function generateSmartReplies(array $recentMessages, ?string $businessContext = null): array
    {
        if (empty($recentMessages) || !self::isConfigured()) {
            return [];
        }

        $contextText = $this->formatConversationHistory($recentMessages);
        $bizContext  = $businessContext ?: self::getBusinessContext();

        $prompt = <<<PROMPT
{$bizContext}

Below is the recent WhatsApp conversation between our Agent and a Customer:
---
{$contextText}
---

TASK: You are assisting our AGENT in replying to the CUSTOMER.
Analyze the conversation — especially the LATEST message from the Customer — and generate 4 distinct, natural, ready-to-send reply options for the AGENT.

Rules:
- Understand roles: "Agent" = our support team, "Customer" = the person we are helping.
- Correctly interpret who has the problem/question and who is helping. Do NOT invert roles.
- If the customer is wishing luck, greeting, or saying thanks/goodbye: reply with warmth and appropriate sign-off.
- If the customer is asking for help: provide clear, helpful answers or next steps.
- NEVER invent or hallucinate unrelated links, ticket numbers, registration forms, or facts not in the conversation.
- Do NOT include any emojis. Use clean, professional, and natural text only.
- Match the language/dialect used (English, Hindi, Hinglish, etc.).
- Each reply: 1-2 short sentences, natural WhatsApp style (not formal email).

Output FORMAT — return ONLY a valid JSON array of exactly 4 strings, nothing else:
["Option1 text", "Option2 text", "Option3 text", "Option4 text"]
PROMPT;

        $response = $this->callAny(
            [['role' => 'system', 'content' => $bizContext], ['role' => 'user', 'content' => $prompt]],
            $prompt,
            0.4,
            500
        );

        return $response ? $this->extractJsonArray($response) : [];
    }

    /**
     * Generate a single polished WhatsApp message from the agent's rough instruction.
     *
     * @param string $instruction   What the agent wants to say (rough or detailed)
     * @param array  $recentMessages Last few messages for context
     * @param string $tone          'formal' | 'friendly' | 'short' | 'rephrase' | 'solution'
     */
    public function generateCustomMessage(string $instruction, array $recentMessages = [], string $tone = 'formal'): string
    {
        if (!self::isConfigured()) {
            return 'AI is not configured yet. Please add your free Gemini or Groq API key in Settings.';
        }

        if (empty(trim($instruction))) {
            return 'Please describe what you want the AI to draft.';
        }

        $bizContext  = self::getBusinessContext();
        $historyText = !empty($recentMessages)
            ? $this->formatConversationHistory($recentMessages)
            : '(No recent messages)';

        $toneInstruction = match ($tone) {
            'friendly' => 'Tone: Warm, cheerful, genuine, and approachable. Clean text, no emojis.',
            'short'    => 'Tone: Ultra concise — 1 to 2 short sentences max. No filler, no pleasantries, no emojis.',
            'rephrase' => 'Tone: Polish & Grammar. Fix typos and grammar; keep the exact meaning in fluent, natural WhatsApp phrasing without emojis.',
            'solution' => 'Tone: Problem Solver. Directly address and resolve the customer\'s issue with calm, clear, actionable steps without emojis.',
            default    => 'Tone: Polite, courteous, and professional business support without emojis.',
        };

        $prompt = <<<PROMPT
{$bizContext}

Recent WhatsApp Conversation (for context only):
---
{$historyText}
---

Agent's Goal / Instruction:
"{$instruction}"

{$toneInstruction}

TASK: You are writing the EXACT WhatsApp message the AGENT should send to the CUSTOMER.

Critical rules:
1. Write from the AGENT's point of view to the CUSTOMER — never invert roles.
2. Address the customer's real situation based on the conversation and instruction.
3. Sound like a real helpful human on WhatsApp — NOT an email (no "Dear Customer", no "Sincerely").
4. Match the language of the instruction (English, Hinglish, Hindi, etc.).
5. Do NOT invent order numbers, links, tickets, or promises not stated in the instruction.
6. Do NOT include any emojis. Write clean, natural, professional text only.
7. OUTPUT ONLY the final ready-to-send message. No prefixes like "Here is the reply:", no quotes.
PROMPT;

        $result = $this->callAny(
            [['role' => 'system', 'content' => $bizContext], ['role' => 'user', 'content' => $prompt]],
            $prompt,
            0.5,
            600
        );

        if (!empty($result)) {
            return $this->cleanCustomMessage($result);
        }

        if (self::$lastErrorType === 'rate_limit') {
            return 'AI rate limit reached. Please wait a moment and try again.';
        }

        return 'Could not generate message. Please verify your API key and try again.';
    }

    /**
     * Ghost-text autocomplete: predicts how to finish the sentence the agent is typing.
     * Uses Groq exclusively for latency; falls back to Gemini only if Groq is unavailable.
     *
     * @return array{full: string, suggestion: string}|null
     */
    public function getAutocompleteSuggestion(string $currentDraft, array $recentMessages = []): ?array
    {
        $draft = trim($currentDraft);
        if (strlen($draft) < 2 || !self::isConfigured()) {
            return null;
        }

        // Find the most recent customer message for context
        $lastCustomerMsg = '';
        foreach (array_reverse($recentMessages) as $m) {
            if (($m['role'] ?? '') === 'customer' && !empty($m['text'])) {
                $lastCustomerMsg = $m['text'];
                break;
            }
        }

        $cacheKey = 'ai_ac_' . md5($lastCustomerMsg . '|' . strtolower($draft));
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        $contextPart  = $lastCustomerMsg ? "Customer recently said: \"{$lastCustomerMsg}\"\n" : '';
        $systemPrompt = 'You are an instant WhatsApp reply autocomplete engine. '
            . 'Complete the agent\'s sentence naturally in 4-10 extra words based on context. '
            . 'Output the FULL completed sentence starting with the agent draft. '
            . 'No quotes, no markdown, no explanations, nothing else.';
        $userPrompt = "{$contextPart}Agent is typing: \"{$draft}\"\nComplete the sentence:";

        // Autocomplete uses Groq only (sub-250ms); Gemini is too slow for keystroke-level latency
        $raw = null;
        if (!empty(self::getGroqApiKey())) {
            $raw = $this->callGroq(
                [['role' => 'system', 'content' => $systemPrompt], ['role' => 'user', 'content' => $userPrompt]],
                0.2,
                35
            );
        }
        // Gemini fallback for autocomplete (slower but acceptable if Groq fails)
        if (empty($raw) && !empty(self::getGeminiApiKey())) {
            $raw = $this->callGemini("{$systemPrompt}\n\n{$userPrompt}", 0.2, 35);
        }

        $result = null;
        if (!empty($raw)) {
            $full = trim($raw, " \t\n\r\0\x0B\"'`");
            if (!empty($full)) {
                if (stripos($full, $draft) === 0) {
                    $remaining = substr($full, strlen($draft));
                } else {
                    $remaining = $full;
                    $full      = $draft . (str_starts_with($remaining, ' ') ? '' : ' ') . $remaining;
                }
                if (!empty(trim($remaining))) {
                    $result = ['full' => $full, 'suggestion' => $remaining];
                }
            }
        }

        Cache::put($cacheKey, $result, 60);
        return $result;
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  Helpers
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Format conversation messages into labelled text for the AI prompt.
     * Always uses the last 6 messages so the prompt stays lean.
     */
    protected function formatConversationHistory(array $messages): string
    {
        $lines = [];
        foreach (array_slice($messages, -6) as $msg) {
            $text = trim($msg['text'] ?? '');
            if (empty($text)) continue;

            $label  = ($msg['role'] ?? '') === 'customer'
                ? 'Customer'
                : 'Agent (' . ($msg['sender'] ?? 'Support') . ')';
            $lines[] = "{$label}: {$text}";
        }
        return implode("\n", $lines);
    }

    /**
     * Strip AI preambles, markdown code fences, and surrounding quotes from a generated message.
     */
    protected function cleanCustomMessage(string $raw): string
    {
        $text = trim($raw);

        // Remove ```text ``` or ```markdown ``` fences
        $text = preg_replace('/^```(?:text|markdown)?\s*([\s\S]*?)\s*```$/i', '$1', $text);
        $text = trim($text);

        // Remove common meta-prefixes
        $text = preg_replace(
            '/^(?:(?:Here(?:\'s| is)(?: the| a| your)?)(?:\s+(?:drafted|suggested|custom|reply|generated))?(?:\s+message)?:?\s*|Draft:?\s*|Response:?\s*|Output:?\s*)/i',
            '',
            $text
        );
        $text = trim($text);

        // Strip surrounding quotes
        if (strlen($text) >= 2) {
            $first = $text[0];
            $last  = $text[-1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $text = trim(substr($text, 1, -1));
            }
        }

        return self::stripEmojis($text);
    }

    /**
     * Strip emojis from AI output to keep text clean and professional.
     */
    public static function stripEmojis(string $text): string
    {
        $clean = @preg_replace('/[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{1F700}-\x{1F77F}\x{1F780}-\x{1F7FF}\x{1F800}-\x{1F8FF}\x{1F900}-\x{1F9FF}\x{1FA00}-\x{1FA6F}\x{1FA70}-\x{1FAFF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}]/u', '', $text);
        return trim((string) preg_replace('/\s{2,}/', ' ', $clean ?? $text));
    }

    /**
     * Robustly extract a JSON array of strings from AI output.
     * Handles markdown fences, partial JSON, numbered lists, and bullet lists.
     */
    protected function extractJsonArray(string $raw): array
    {
        // 1. Strip markdown code fences
        $clean = preg_replace('/```(?:json)?\s*([\s\S]*?)\s*```/i', '$1', trim($raw));

        // 2. Direct JSON decode
        $decoded = json_decode($clean, true);
        if (is_array($decoded) && count($decoded) >= 2) {
            return $this->sanitizeStringArray($decoded);
        }

        // 3. Extract the first [...] block
        $open  = strpos($raw, '[');
        $close = strrpos($raw, ']');
        if ($open !== false && $close !== false && $close > $open) {
            $decoded = json_decode(substr($raw, $open, $close - $open + 1), true);
            if (is_array($decoded) && count($decoded) >= 2) {
                return $this->sanitizeStringArray($decoded);
            }
        }

        // 4. Extract all quoted strings from raw output
        if (preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $raw, $matches)) {
            $strings = array_map('stripslashes', $matches[1]);
            $filtered = array_values(array_filter(
                $strings,
                fn($s) => strlen(trim($s)) > 8 && !preg_match('/^Option\s*\d/i', $s)
            ));
            if (count($filtered) >= 2) {
                return array_slice($filtered, 0, 4);
            }
        }

        // 5. Line-based fallback for numbered/bulleted lists
        $items = [];
        foreach (explode("\n", $raw) as $line) {
            $line = trim(preg_replace('/^[\d\.\-\*\•\)]+\s*/', '', trim($line)), " \t\n\r\0\x0B\"'[],");
            if (strlen($line) > 8 && !str_starts_with($line, '[') && !str_starts_with($line, '{')) {
                $items[] = $line;
                if (count($items) === 4) break;
            }
        }

        return $items;
    }

    /**
     * Filter and trim a decoded JSON array to exactly 4 clean strings.
     */
    protected function sanitizeStringArray(array $decoded): array
    {
        $strings = array_values(array_filter(
            array_map(fn($v) => is_string($v) ? self::stripEmojis(trim($v)) : '', $decoded),
            fn($s) => strlen($s) > 3
        ));
        return array_slice($strings, 0, 4);
    }
}
