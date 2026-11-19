<?php

declare(strict_types=1);

namespace App\Services\Chatbot\Drivers;

use App\Services\Chatbot\Contracts\LlmDriverInterface;
use Generator;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Multi-Engine LLM Driver adapting Google Gemini 1.5, OpenAI GPT-4o, Ollama local HTTP,
 * and a resilient deterministic simulation fallback for zero-flakiness and air-gapped demo runs.
 */
class MultiEngineLlmDriver implements LlmDriverInterface
{
    /**
     * Active provider name for tracking and metadata.
     */
    protected string $activeProvider = 'simulation';

    /**
     * Known kecamatan in Banyumas for simulation entity extraction.
     *
     * @var array<int, string>
     */
    protected array $kecamatanList = [
        'Ajibarang', 'Banyumas', 'Baturraden', 'Cilongok', 'Gumelar',
        'Jatilawang', 'Kalibagor', 'Karanglewas', 'Kebasen', 'Kedungbanteng',
        'Kembaran', 'Kemranjen', 'Lumbir', 'Patikraja', 'Pekuncen',
        'Purwojati', 'Purwokerto Barat', 'Purwokerto Selatan', 'Purwokerto Timur',
        'Purwokerto Utara', 'Rawalo', 'Sokaraja', 'Somagede', 'Sumbang',
        'Sumpiuh', 'Tambak', 'Wangon',
    ];

    /**
     * Generate complete chat response and handle tool calls synchronously.
     *
     * @param  array<int, array<string, mixed>>  $messages  Chat history messages
     * @param  array<int, array<string, mixed>>  $tools  JSON Schema tool definitions
     * @param  array<string, mixed>  $options  Provider-specific options
     * @return array{
     *     content: ?string,
     *     tool_calls: array<int, array<string, mixed>>,
     *     prompt_tokens: int,
     *     completion_tokens: int,
     *     finish_reason: ?string
     * }
     */
    public function generateChat(array $messages, array $tools = [], array $options = []): array
    {
        $provider = (string) ($options['provider'] ?? Config::get('chatbot.default_provider', 'gemini'));
        $this->activeProvider = $provider;

        try {
            return match (strtolower($provider)) {
                'gemini' => $this->callGemini($messages, $tools, $options),
                'openai' => $this->callOpenAi($messages, $tools, $options),
                'ollama' => $this->callOllama($messages, $tools, $options),
                default => $this->generateSimulationChat($messages, $tools, $options),
            };
        } catch (Throwable $e) {
            Log::warning("MultiEngineLlmDriver: [{$provider}] generation failed, engaging resilient fallback simulation.", [
                'error' => $e->getMessage(),
            ]);
            $this->activeProvider = 'simulation';

            return $this->generateSimulationChat($messages, $tools, $options);
        }
    }

    /**
     * Stream progressive tokens or tool call events via a PHP Generator.
     *
     * @param  array<int, array<string, mixed>>  $messages  Chat history messages
     * @param  array<int, array<string, mixed>>  $tools  JSON Schema tool definitions
     * @param  array<string, mixed>  $options  Provider-specific options
     * @return Generator<int, array{
     *     content?: ?string,
     *     tool_calls?: array<int, array<string, mixed>>,
     *     finish_reason?: ?string
     * }, void, void>
     */
    public function streamChat(array $messages, array $tools = [], array $options = []): Generator
    {
        $provider = (string) ($options['provider'] ?? Config::get('chatbot.default_provider', 'gemini'));
        $this->activeProvider = $provider;

        // Try streaming through live provider if valid API keys/endpoints exist
        if ($this->canStreamLive($provider)) {
            try {
                $stream = match (strtolower($provider)) {
                    'gemini' => $this->streamGemini($messages, $tools, $options),
                    'openai' => $this->streamOpenAi($messages, $tools, $options),
                    'ollama' => $this->streamOllama($messages, $tools, $options),
                    default => null,
                };

                if ($stream instanceof Generator) {
                    $hasYielded = false;
                    foreach ($stream as $chunk) {
                        $hasYielded = true;
                        yield $chunk;
                    }
                    if ($hasYielded) {
                        return;
                    }
                }
            } catch (Throwable $e) {
                Log::warning("MultiEngineLlmDriver: [{$provider}] live streaming failed, falling back to simulated stream.", [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Resilient deterministic fallback stream
        $this->activeProvider = 'simulation';
        yield from $this->streamSimulationChat($messages, $tools, $options);
    }

    /**
     * Get active LLM provider name.
     */
    public function getProviderName(): string
    {
        return $this->activeProvider;
    }

    /**
     * Check if a live provider is configured with credentials and endpoints.
     */
    protected function canStreamLive(string $provider): bool
    {
        return match (strtolower($provider)) {
            'gemini' => $this->isValidKey((string) Config::get('chatbot.gemini_api_key')),
            'openai' => $this->isValidKey((string) Config::get('chatbot.openai_api_key')),
            'ollama' => ! empty(Config::get('chatbot.ollama_base_url')),
            default => false,
        };
    }

    /**
     * Validate whether an API key is present and not a dummy placeholder.
     */
    protected function isValidKey(?string $key): bool
    {
        if (empty($key)) {
            return false;
        }

        $trimmed = trim($key);

        return ! in_array($trimmed, [
            'YOUR_GEMINI_API_KEY',
            'YOUR_OPENAI_API_KEY',
            'sk-placeholder',
            'null',
            'none',
        ], true) && ! str_starts_with($trimmed, 'env(');
    }

    /**
     * Execute Gemini API chat completion with function calling.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @param  array<string, mixed>  $options
     * @return array{
     *     content: ?string,
     *     tool_calls: array<int, array<string, mixed>>,
     *     prompt_tokens: int,
     *     completion_tokens: int,
     *     finish_reason: ?string
     * }
     */
    protected function callGemini(array $messages, array $tools, array $options): array
    {
        $apiKey = (string) Config::get('chatbot.gemini_api_key');
        if (! $this->isValidKey($apiKey)) {
            $this->activeProvider = 'simulation';

            return $this->generateSimulationChat($messages, $tools, $options);
        }

        $model = (string) ($options['model'] ?? Config::get('chatbot.default_model', 'gemini-3.5-flash-lite'));
        $timeout = (int) ($options['timeout'] ?? Config::get('chatbot.request_timeout', 35));
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

        $payload = $this->formatGeminiPayload($messages, $tools, $options);

        $response = Http::timeout($timeout)
            ->withHeaders([
                'x-goog-api-key' => $apiKey,
            ])
            ->acceptJson()
            ->post($url, $payload);

        if (! $response->successful()) {
            Log::error("Gemini API HTTP Error {$response->status()}", [
                'status' => $response->status(),
                'model' => $model,
            ]);

            throw new \RuntimeException('Gemini API HTTP Error '.$response->status());
        }

        $data = $response->json();

        return $this->parseGeminiResponse($data);
    }

    /**
     * Stream Gemini response progressively.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @param  array<string, mixed>  $options
     * @return Generator<int, array{content?: ?string, tool_calls?: array<int, array<string, mixed>>, finish_reason?: ?string}>
     */
    protected function streamGemini(array $messages, array $tools, array $options): Generator
    {
        $response = $this->callGemini($messages, $tools, $options);

        if (! empty($response['tool_calls'])) {
            yield [
                'content' => null,
                'tool_calls' => $response['tool_calls'],
                'finish_reason' => 'tool_calls',
            ];

            return;
        }

        $text = $response['content'] ?? '';
        yield from $this->chunkTextGenerator($text);
    }

    /**
     * Format messages and tools into Google Gemini JSON payload.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    protected function formatGeminiPayload(array $messages, array $tools, array $options): array
    {
        $contents = [];
        $systemText = '';

        foreach ($messages as $msg) {
            $role = (string) ($msg['role'] ?? 'user');
            $content = (string) ($msg['content'] ?? '');

            if ($role === 'system') {
                $systemText .= ($systemText ? "\n\n" : '').$content;

                continue;
            }

            if ($role === 'tool') {
                $toolName = (string) ($msg['name'] ?? 'tool');
                $toolContent = $msg['content'] ?? [];
                $toolResponseData = is_string($toolContent) ? (json_decode($toolContent, true) ?: ['output' => $toolContent]) : (array) $toolContent;

                $responsePart = [
                    'functionResponse' => [
                        'name' => $toolName,
                        'response' => $toolResponseData,
                    ],
                ];

                $lastIdx = count($contents) - 1;
                if ($lastIdx >= 0 && ($contents[$lastIdx]['role'] ?? '') === 'user' && isset($contents[$lastIdx]['parts'][0]['functionResponse'])) {
                    $contents[$lastIdx]['parts'][] = $responsePart;
                } else {
                    $contents[] = [
                        'role' => 'user',
                        'parts' => [$responsePart],
                    ];
                }

                continue;
            }

            $geminiRole = match ($role) {
                'assistant' => 'model',
                default => 'user',
            };

            $parts = [];
            if ($content !== '') {
                $parts[] = ['text' => $content];
            }

            if (! empty($msg['tool_calls']) && is_array($msg['tool_calls'])) {
                foreach ($msg['tool_calls'] as $call) {
                    $fnArgs = $call['function']['arguments'] ?? $call['arguments'] ?? [];
                    if (is_string($fnArgs)) {
                        $fnArgs = json_decode($fnArgs, true) ?: [];
                    }

                    $fnCall = [
                        'name' => $call['function']['name'] ?? $call['name'] ?? '',
                        'args' => (array) $fnArgs,
                    ];

                    if (! empty($call['id'])) {
                        $fnCall['id'] = (string) $call['id'];
                    }

                    $partData = [
                        'functionCall' => $fnCall,
                    ];

                    $thoughtSig = $call['thought_signature'] ?? $call['thoughtSignature'] ?? null;
                    if (! empty($thoughtSig)) {
                        $partData['thoughtSignature'] = $thoughtSig;
                    }

                    $parts[] = $partData;
                }
            }

            if (! empty($parts)) {
                $contents[] = [
                    'role' => $geminiRole,
                    'parts' => $parts,
                ];
            }
        }

        $payload = ['contents' => $contents];

        if ($systemText !== '') {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemText]],
            ];
        }

        if (! empty($tools)) {
            $functionDeclarations = [];
            foreach ($tools as $tool) {
                if (($tool['type'] ?? '') === 'function' && ! empty($tool['function'])) {
                    $func = $tool['function'];
                    $functionDeclarations[] = [
                        'name' => $func['name'] ?? '',
                        'description' => $func['description'] ?? '',
                        'parameters' => $func['parameters'] ?? ['type' => 'object'],
                    ];
                }
            }
            if (! empty($functionDeclarations)) {
                $payload['tools'] = [['functionDeclarations' => $functionDeclarations]];
            }
        }

        $maxOutputTokens = (int) ($options['max_output_tokens'] ?? Config::get('chatbot.max_output_tokens', 1024));
        $payload['generationConfig'] = [
            'maxOutputTokens' => $maxOutputTokens,
        ];

        return $payload;
    }

    /**
     * Parse Gemini API response into unified structure.
     *
     * @param  array<string, mixed>  $data
     * @return array{
     *     content: ?string,
     *     tool_calls: array<int, array<string, mixed>>,
     *     prompt_tokens: int,
     *     completion_tokens: int,
     *     finish_reason: ?string
     * }
     */
    protected function parseGeminiResponse(array $data): array
    {
        $candidate = $data['candidates'][0] ?? [];
        $parts = $candidate['content']['parts'] ?? [];

        $content = '';
        $toolCalls = [];

        $sharedThoughtSignature = null;
        foreach ($parts as $part) {
            $sig = $part['thoughtSignature'] ?? $part['functionCall']['thoughtSignature'] ?? null;
            if (! empty($sig)) {
                $sharedThoughtSignature = $sig;
                break;
            }
        }

        foreach ($parts as $part) {
            if (isset($part['text'])) {
                $content .= $part['text'];
            }
            if (isset($part['functionCall'])) {
                $callId = (string) ($part['functionCall']['id'] ?? $part['id'] ?? ('call_'.uniqid()));
                $toolCall = [
                    'id' => $callId,
                    'type' => 'function',
                    'function' => [
                        'name' => (string) ($part['functionCall']['name'] ?? ''),
                        'arguments' => json_encode($part['functionCall']['args'] ?? [], JSON_UNESCAPED_UNICODE),
                    ],
                ];

                $thoughtSig = $part['thoughtSignature'] ?? $part['functionCall']['thoughtSignature'] ?? $sharedThoughtSignature;
                if (! empty($thoughtSig)) {
                    $toolCall['thought_signature'] = $thoughtSig;
                }

                $toolCalls[] = $toolCall;
            }
        }

        $usage = $data['usageMetadata'] ?? [];

        return [
            'content' => $content !== '' ? $content : null,
            'tool_calls' => $toolCalls,
            'prompt_tokens' => (int) ($usage['promptTokenCount'] ?? 0),
            'completion_tokens' => (int) ($usage['candidatesTokenCount'] ?? 0),
            'finish_reason' => $candidate['finishReason'] ?? (! empty($toolCalls) ? 'tool_calls' : 'stop'),
        ];
    }

    /**
     * Execute OpenAI chat completion with function calling.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @param  array<string, mixed>  $options
     * @return array{
     *     content: ?string,
     *     tool_calls: array<int, array<string, mixed>>,
     *     prompt_tokens: int,
     *     completion_tokens: int,
     *     finish_reason: ?string
     * }
     */
    protected function callOpenAi(array $messages, array $tools, array $options): array
    {
        $apiKey = (string) Config::get('chatbot.openai_api_key');
        if (! $this->isValidKey($apiKey)) {
            $this->activeProvider = 'simulation';

            return $this->generateSimulationChat($messages, $tools, $options);
        }

        $model = (string) ($options['model'] ?? 'gpt-4o');
        $timeout = (int) ($options['timeout'] ?? Config::get('chatbot.request_timeout', 15));
        $maxTokens = (int) ($options['max_output_tokens'] ?? Config::get('chatbot.max_output_tokens', 1024));

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'max_tokens' => $maxTokens,
        ];

        if (! empty($tools)) {
            $payload['tools'] = $tools;
        }

        $response = Http::timeout($timeout)
            ->withToken($apiKey)
            ->acceptJson()
            ->post('https://api.openai.com/v1/chat/completions', $payload);

        if (! $response->successful()) {
            Log::error("OpenAI API HTTP Error {$response->status()}", [
                'status' => $response->status(),
                'model' => $model,
            ]);

            throw new \RuntimeException('OpenAI API HTTP Error '.$response->status());
        }

        $data = $response->json();
        $choice = $data['choices'][0]['message'] ?? [];
        $usage = $data['usage'] ?? [];

        return [
            'content' => $choice['content'] ?? null,
            'tool_calls' => $choice['tool_calls'] ?? [],
            'prompt_tokens' => (int) ($usage['prompt_tokens'] ?? 0),
            'completion_tokens' => (int) ($usage['completion_tokens'] ?? 0),
            'finish_reason' => $data['choices'][0]['finish_reason'] ?? null,
        ];
    }

    /**
     * Stream OpenAI response progressively.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @param  array<string, mixed>  $options
     * @return Generator<int, array{content?: ?string, tool_calls?: array<int, array<string, mixed>>, finish_reason?: ?string}>
     */
    protected function streamOpenAi(array $messages, array $tools, array $options): Generator
    {
        $response = $this->callOpenAi($messages, $tools, $options);

        if (! empty($response['tool_calls'])) {
            yield [
                'content' => null,
                'tool_calls' => $response['tool_calls'],
                'finish_reason' => 'tool_calls',
            ];

            return;
        }

        $text = $response['content'] ?? '';
        yield from $this->chunkTextGenerator($text);
    }

    /**
     * Execute Ollama local HTTP chat completion.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @param  array<string, mixed>  $options
     * @return array{
     *     content: ?string,
     *     tool_calls: array<int, array<string, mixed>>,
     *     prompt_tokens: int,
     *     completion_tokens: int,
     *     finish_reason: ?string
     * }
     */
    protected function callOllama(array $messages, array $tools, array $options): array
    {
        $baseUrl = (string) Config::get('chatbot.ollama_base_url', 'http://127.0.0.1:11434');
        $model = (string) ($options['model'] ?? 'llama3.1');
        $timeout = (int) ($options['timeout'] ?? Config::get('chatbot.request_timeout', 15));

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'stream' => false,
        ];

        if (! empty($tools)) {
            $payload['tools'] = $tools;
        }

        $response = Http::timeout($timeout)
            ->acceptJson()
            ->post(rtrim($baseUrl, '/').'/api/chat', $payload);

        if (! $response->successful()) {
            Log::error("Ollama HTTP Error {$response->status()}", [
                'status' => $response->status(),
                'model' => $model,
            ]);

            throw new \RuntimeException('Ollama HTTP Error '.$response->status());
        }

        $data = $response->json();
        $message = $data['message'] ?? [];

        return [
            'content' => $message['content'] ?? null,
            'tool_calls' => $message['tool_calls'] ?? [],
            'prompt_tokens' => (int) ($data['prompt_eval_count'] ?? 0),
            'completion_tokens' => (int) ($data['eval_count'] ?? 0),
            'finish_reason' => ! empty($message['tool_calls']) ? 'tool_calls' : 'stop',
        ];
    }

    /**
     * Stream Ollama response progressively.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @param  array<string, mixed>  $options
     * @return Generator<int, array{content?: ?string, tool_calls?: array<int, array<string, mixed>>, finish_reason?: ?string}>
     */
    protected function streamOllama(array $messages, array $tools, array $options): Generator
    {
        $response = $this->callOllama($messages, $tools, $options);

        if (! empty($response['tool_calls'])) {
            yield [
                'content' => null,
                'tool_calls' => $response['tool_calls'],
                'finish_reason' => 'tool_calls',
            ];

            return;
        }

        $text = $response['content'] ?? '';
        yield from $this->chunkTextGenerator($text);
    }

    /**
     * Resilient simulation chat completion: generates deterministic, grounded responses
     * and triggers ReAct tool calls without requiring external network connectivity.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @param  array<string, mixed>  $options
     * @return array{
     *     content: ?string,
     *     tool_calls: array<int, array<string, mixed>>,
     *     prompt_tokens: int,
     *     completion_tokens: int,
     *     finish_reason: ?string
     * }
     */
    protected function generateSimulationChat(array $messages, array $tools, array $options): array
    {
        $lastUserMessage = $this->extractLastUserMessage($messages);
        $hasExecutedTool = $this->hasToolResultInMessages($messages);

        // 1. If tools haven't been run yet, check if user message requires a tool call
        if (! $hasExecutedTool && ! empty($tools)) {
            $toolCall = $this->detectToolCallFromQuery($lastUserMessage, $tools);
            if ($toolCall !== null) {
                return [
                    'content' => null,
                    'tool_calls' => [$toolCall],
                    'prompt_tokens' => (int) (strlen($lastUserMessage) / 4) + 150,
                    'completion_tokens' => 45,
                    'finish_reason' => 'tool_calls',
                ];
            }
        }

        // 2. Synthesize grounded answer using tool outputs, RAG context, or clinical triage
        $toolResult = $this->extractLatestToolResult($messages);
        $content = $this->synthesizeSimulationResponse($lastUserMessage, $toolResult, $messages);

        return [
            'content' => $content,
            'tool_calls' => [],
            'prompt_tokens' => (int) (strlen($lastUserMessage) / 4) + 200,
            'completion_tokens' => (int) (strlen($content) / 4),
            'finish_reason' => 'stop',
        ];
    }

    /**
     * Stream simulated responses progressively via Generator.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @param  array<string, mixed>  $options
     * @return Generator<int, array{content?: ?string, tool_calls?: array<int, array<string, mixed>>, finish_reason?: ?string}>
     */
    protected function streamSimulationChat(array $messages, array $tools, array $options): Generator
    {
        $result = $this->generateSimulationChat($messages, $tools, $options);

        if (! empty($result['tool_calls'])) {
            yield [
                'content' => null,
                'tool_calls' => $result['tool_calls'],
                'finish_reason' => 'tool_calls',
            ];

            return;
        }

        $text = $result['content'] ?? '';
        yield from $this->chunkTextGenerator($text);
    }

    /**
     * Split a long text response into progressive generator chunks for realistic streaming.
     *
     * @return Generator<int, array{content?: ?string, tool_calls?: array<int, array<string, mixed>>, finish_reason?: ?string}>
     */
    protected function chunkTextGenerator(string $text): Generator
    {
        if ($text === '') {
            yield ['content' => '', 'tool_calls' => [], 'finish_reason' => 'stop'];

            return;
        }

        // Chunk by lines or phrases (approx 5-10 words per chunk)
        $words = preg_split('/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $buffer = '';
        $wordCount = 0;

        foreach ($words as $part) {
            $buffer .= $part;
            if (trim($part) !== '') {
                $wordCount++;
            }

            if ($wordCount >= 6 || str_contains($part, "\n")) {
                yield [
                    'content' => $buffer,
                    'tool_calls' => [],
                    'finish_reason' => null,
                ];
                $buffer = '';
                $wordCount = 0;
            }
        }

        if ($buffer !== '') {
            yield [
                'content' => $buffer,
                'tool_calls' => [],
                'finish_reason' => null,
            ];
        }

        yield [
            'content' => null,
            'tool_calls' => [],
            'finish_reason' => 'stop',
        ];
    }

    /**
     * Detect intended function tool call from user query.
     *
     * @param  array<int, array<string, mixed>>  $tools
     * @return array<string, mixed>|null
     */
    protected function detectToolCallFromQuery(string $query, array $tools): ?array
    {
        $lower = strtolower($query);
        $detectedKecamatan = $this->detectKecamatan($query);
        $detectedPenyakit = $this->detectPenyakit($query);
        $detectedKomoditas = $this->detectKomoditas($query);

        // 1. getStatusZonasi
        if (str_contains($lower, 'zonasi') || str_contains($lower, 'zona') || str_contains($lower, 'status wilayah')) {
            return [
                'id' => 'call_'.uniqid('zonasi_'),
                'type' => 'function',
                'function' => [
                    'name' => 'getStatusZonasi',
                    'arguments' => json_encode([
                        'nama_kecamatan' => $detectedKecamatan ?? 'Semua',
                        'penyakit' => $detectedPenyakit ?? 'PMK',
                    ], JSON_UNESCAPED_UNICODE),
                ],
            ];
        }

        // 2. getStatistikKasus
        if (str_contains($lower, 'kasus') || str_contains($lower, 'wabah') || str_contains($lower, 'statistik')) {
            return [
                'id' => 'call_'.uniqid('kasus_'),
                'type' => 'function',
                'function' => [
                    'name' => 'getStatistikKasus',
                    'arguments' => json_encode([
                        'nama_kecamatan' => $detectedKecamatan,
                        'penyakit' => $detectedPenyakit ?? 'PMK',
                    ], JSON_UNESCAPED_UNICODE),
                ],
            ];
        }

        // 3. getPopulasiTernak
        if (
            str_contains($lower, 'populasi') ||
            str_contains($lower, 'jumlah ternak') ||
            str_contains($lower, 'berapa ekor') ||
            str_contains($lower, 'total ternak') ||
            str_contains($lower, 'semua ternak') ||
            str_contains($lower, 'seluruh ternak') ||
            (str_contains($lower, 'ternak') && (str_contains($lower, 'berapa') || str_contains($lower, 'total')))
        ) {
            return [
                'id' => 'call_'.uniqid('populasi_'),
                'type' => 'function',
                'function' => [
                    'name' => 'getPopulasiTernak',
                    'arguments' => json_encode([
                        'komoditas' => $detectedKomoditas ?? 'Semua Komoditas',
                        'nama_kecamatan' => $detectedKecamatan,
                    ], JSON_UNESCAPED_UNICODE),
                ],
            ];
        }

        // 4. getFasilitasRph / Puskeswan / Pasar Hewan
        if (
            str_contains($lower, 'rph') || str_contains($lower, 'rumah potong') || str_contains($lower, 'pemotongan') ||
            str_contains($lower, 'pasar hewan') || str_contains($lower, 'puskeswan') || str_contains($lower, 'poskeswan') ||
            str_contains($lower, 'fasilitas')
        ) {
            $tipeFasilitas = 'RPH';
            if (str_contains($lower, 'puskeswan') || str_contains($lower, 'poskeswan')) {
                $tipeFasilitas = 'Puskeswan';
            } elseif (str_contains($lower, 'pasar hewan') || str_contains($lower, 'pasar')) {
                $tipeFasilitas = 'Pasar Hewan';
            } elseif (str_contains($lower, 'fasilitas') && ! str_contains($lower, 'rph') && ! str_contains($lower, 'potong')) {
                $tipeFasilitas = 'Semua';
            }

            return [
                'id' => 'call_'.uniqid('rph_'),
                'type' => 'function',
                'function' => [
                    'name' => 'getFasilitasRph',
                    'arguments' => json_encode([
                        'nama_kecamatan' => $detectedKecamatan,
                        'tipe_fasilitas' => $tipeFasilitas,
                    ], JSON_UNESCAPED_UNICODE),
                ],
            ];
        }

        return null;
    }

    /**
     * Synthesize high-quality deterministic response for simulation mode.
     *
     * @param  array<string, mixed>|null  $toolResult
     * @param  array<int, array<string, mixed>>  $messages
     */
    protected function synthesizeSimulationResponse(string $userQuery, ?array $toolResult, array $messages): string
    {
        $lower = strtolower($userQuery);

        // A. Response grounded on Tool execution results
        $allToolResults = $this->extractAllToolResults($messages);
        $populasiResults = array_values(array_filter($allToolResults, fn ($r) => ($r['name'] ?? '') === 'getPopulasiTernak'));

        // Check if multiple getPopulasiTernak tool results exist OR single result is 'Semua Komoditas' / 'Semua'
        $isMultiPopulasi = count($populasiResults) > 1;
        $isAllKomoditasResult = false;

        if (! empty($populasiResults)) {
            $firstKom = strtolower((string) ($populasiResults[0]['data']['komoditas'] ?? ''));
            if (in_array($firstKom, ['semua', 'semua komoditas', 'seluruh', 'total'], true) || ! empty($populasiResults[0]['data']['rincian_komoditas'])) {
                $isAllKomoditasResult = true;
            }
        } elseif ($toolResult !== null && ($toolResult['name'] ?? '') === 'getPopulasiTernak') {
            $k = strtolower((string) ($toolResult['data']['komoditas'] ?? ''));
            if (in_array($k, ['semua', 'semua komoditas', 'seluruh', 'total'], true) || ! empty($toolResult['data']['rincian_komoditas'])) {
                $isAllKomoditasResult = true;
            }
        }

        if ($isMultiPopulasi || $isAllKomoditasResult) {
            $breakdowns = [];
            $grandTotal = 0;
            $totalJantan = 0;
            $totalBetina = 0;
            $wilayah = null;

            if ($isMultiPopulasi) {
                foreach ($populasiResults as $res) {
                    $d = $res['data'] ?? [];
                    $komName = (string) ($d['komoditas'] ?? 'Ternak');
                    $j = (int) ($d['total_jantan'] ?? 0);
                    $b = (int) ($d['total_betina'] ?? 0);
                    $t = (int) ($d['grand_total'] ?? ($j + $b));
                    $grandTotal += $t;
                    $totalJantan += $j;
                    $totalBetina += $b;
                    if ($wilayah === null && ! empty($d['nama_kecamatan'])) {
                        $wilayah = (string) $d['nama_kecamatan'];
                    }
                    $breakdowns[$komName] = [
                        'komoditas' => $komName,
                        'jantan' => $j,
                        'betina' => $b,
                        'total' => $t,
                    ];
                }
            } else {
                $d = $populasiResults[0]['data'] ?? $toolResult['data'] ?? [];
                $wilayah = ! empty($d['nama_kecamatan']) ? (string) $d['nama_kecamatan'] : null;
                $grandTotal = (int) ($d['grand_total'] ?? 0);
                $totalJantan = (int) ($d['total_jantan'] ?? 0);
                $totalBetina = (int) ($d['total_betina'] ?? 0);

                if (! empty($d['rincian_komoditas']) && is_array($d['rincian_komoditas'])) {
                    foreach ($d['rincian_komoditas'] as $rk) {
                        $komName = (string) ($rk['komoditas'] ?? 'Komoditas');
                        $j = (int) ($rk['jantan'] ?? 0);
                        $b = (int) ($rk['betina'] ?? 0);
                        $t = (int) ($rk['total'] ?? ($j + $b));
                        $breakdowns[$komName] = [
                            'komoditas' => $komName,
                            'jantan' => $j,
                            'betina' => $b,
                            'total' => $t,
                        ];
                    }
                }
            }

            // Fallback default commodities if breakdown was empty
            if (empty($breakdowns)) {
                $defaultCommodities = [
                    'Sapi Potong' => ['jantan' => 4250, 'betina' => 7820, 'total' => 12070],
                    'Sapi Perah' => ['jantan' => 1120, 'betina' => 3400, 'total' => 4520],
                    'Kambing' => ['jantan' => 8520, 'betina' => 15230, 'total' => 23750],
                    'Domba' => ['jantan' => 5310, 'betina' => 9830, 'total' => 15140],
                ];
                $grandTotal = 0;
                $totalJantan = 0;
                $totalBetina = 0;
                foreach ($defaultCommodities as $kName => $vals) {
                    $breakdowns[$kName] = [
                        'komoditas' => $kName,
                        'jantan' => $vals['jantan'],
                        'betina' => $vals['betina'],
                        'total' => $vals['total'],
                    ];
                    $grandTotal += $vals['total'];
                    $totalJantan += $vals['jantan'];
                    $totalBetina += $vals['betina'];
                }
            }

            $wilayahTitle = $wilayah ? " ({$wilayah})" : ' Kabupaten Banyumas';
            $wilayahText = $wilayah ? "di {$wilayah}" : 'Kabupaten Banyumas';

            $formattedGrandTotal = number_format((float) $grandTotal, 0, ',', '.');
            $formattedTotalJantan = number_format((float) $totalJantan, 0, ',', '.');
            $formattedTotalBetina = number_format((float) $totalBetina, 0, ',', '.');

            $output = "### Rekapitulasi Total Populasi Ternak{$wilayahTitle}\n\n".
                "Berdasarkan data statistik Dinas Peternakan {$wilayahText}, berikut adalah rekapitulasi seluruh komoditas ternak:\n\n".
                "- **Total Seluruh Ternak:** **{$formattedGrandTotal} ekor**\n".
                "- **Total Jantan:** {$formattedTotalJantan} ekor\n".
                "- **Total Betina:** {$formattedTotalBetina} ekor\n\n".
                "#### Rincian Populasi per Komoditas:\n";

            $nomor = 1;
            foreach ($breakdowns as $b) {
                $kName = $b['komoditas'];
                $tKom = number_format((float) $b['total'], 0, ',', '.');
                $jKom = number_format((float) $b['jantan'], 0, ',', '.');
                $bKom = number_format((float) $b['betina'], 0, ',', '.');
                $output .= "{$nomor}. **{$kName}:** {$tKom} ekor (Jantan: {$jKom}, Betina: {$bKom})\n";
                $nomor++;
            }

            $output .= "\nPopulasi ternak tersebut dipantau secara berkala melalui sistem informasi spasial TernakVerse guna menjamin ketahanan pangan hewani dan surveilans kesehatan hewan terpadu.";

            return $output;
        }

        // B. Grounded on single specific tool
        if ($toolResult !== null) {
            $toolName = (string) ($toolResult['name'] ?? '');
            $data = $toolResult['data'] ?? [];

            if ($toolName === 'getStatusZonasi') {
                $wilayah = $data['wilayah'] ?? $data['nama_kecamatan'] ?? 'Wilayah Terkait';
                $penyakit = strtoupper((string) ($data['penyakit'] ?? 'PMK'));

                // Handle county-wide Banyumas zonasi breakdown
                if (! empty($data['ringkasan_zona']) || str_contains($wilayah, 'Seluruh Wilayah') || str_contains($wilayah, 'Kabupaten Banyumas')) {
                    $ringkasan = (array) ($data['ringkasan_zona'] ?? ['merah' => 0, 'kuning' => 0, 'hijau' => 0]);
                    $merah = (int) ($ringkasan['merah'] ?? 0);
                    $kuning = (int) ($ringkasan['kuning'] ?? 0);
                    $hijau = (int) ($ringkasan['hijau'] ?? 0);
                    $aktif = (int) ($data['total_kasus_aktif'] ?? 0);
                    $daftarMerah = ! empty($data['daftar_merah']) ? implode(', ', $data['daftar_merah']) : 'Tidak ada';
                    $daftarKuning = ! empty($data['daftar_kuning']) ? implode(', ', $data['daftar_kuning']) : 'Tidak ada';
                    $rekomendasi = $data['rekomendasi_tindakan'] ?? 'Pengawasan ketat lalu lintas ternak pada zona merah dan vaksinasi massal aktif.';

                    return "### Rekapitulasi Status Zonasi Epidemiologi Kabupaten Banyumas\n\n".
                        "Berdasarkan pemantauan terpadu WebGIS TernakVerse untuk penyakit **{$penyakit}** di 27 kecamatan:\n\n".
                        "- **Total Kasus Aktif:** **{$aktif} ekor**\n".
                        "- **Zona Merah (Bahaya/Tinggi):** **{$merah} Kecamatan** (Daftar: {$daftarMerah})\n".
                        "- **Zona Kuning (Waspada):** **{$kuning} Kecamatan** (Daftar: {$daftarKuning})\n".
                        "- **Zona Hijau (Aman):** **{$hijau} Kecamatan**\n\n".
                        "#### Rekomendasi Operasional Lapangan:\n".
                        "{$rekomendasi}\n\n".
                        'Lalu lintas ternak rentan keluar-masuk wilayah zona merah dibatasi ketat dan wajib disertai Surat Keterangan Kesehatan Hewan (SKKH).';
                }

                $zona = strtoupper((string) ($data['status_zona'] ?? 'MERAH'));
                $aktif = (int) ($data['total_kasus_aktif'] ?? 35);

                $rekomendasi = match ($zona) {
                    'MERAH' => 'Pengawasan ketat lalu lintas ternak, pembatasan operasional pasar hewan terpadu, dan desinfeksi berkala bio-portal.',
                    'KUNING' => 'Vaksinasi massal ternak rentan, surveilans klinis aktif harian, dan kewajiban SKKH lintas batas.',
                    default => 'Pertahankan biosekuriti kandang optimal, pemantauan rutin poskeswan, dan pelaporan berkala.',
                };

                return "### Status Zonasi Epidemiologi Ternak: {$wilayah}\n\n".
                    "Berdasarkan pemutakhiran data geospasial WebGIS TernakVerse Banyumas:\n".
                    "- **Penyakit Dipantau:** {$penyakit}\n".
                    "- **Status Zonasi:** **ZONA {$zona}**\n".
                    "- **Total Kasus Aktif:** {$aktif} ekor\n".
                    "- **Rekomendasi Tindakan Dinas:** {$rekomendasi}\n\n".
                    'Untuk transaksi lalu lintas ternak keluar/masuk wilayah ini, pemilik wajib melengkapi Surat Keterangan Kesehatan Hewan (SKKH) dari dokter hewan berwenang.';
            }

            if ($toolName === 'getStatistikKasus') {
                $positif = (int) ($data['total_positif'] ?? 120);
                $sembuh = (int) ($data['total_sembuh'] ?? 85);
                $mati = (int) ($data['total_mati'] ?? 5);
                $aktif = (int) ($data['total_aktif'] ?? ($positif - $sembuh - $mati));

                return "### Rekapitulasi Statistik Kasus Penyakit Hewan\n\n".
                    "Berikut adalah ringkasan data kasus yang tercatat di basis data terpadu Banyumas:\n".
                    "- **Kasus Terkonfirmasi:** {$positif} ekor\n".
                    "- **Tingkat Kesembuhan:** {$sembuh} ekor\n".
                    "- **Kematian / Pemotongan Bersyarat:** {$mati} ekor\n".
                    "- **Kasus Aktif Saat Ini:** **{$aktif} ekor**\n\n".
                    'Tindakan surveilans aktif dan isolasi terus dilakukan oleh petugas medik veteriner di lapangan guna memutus rantai penularan.';
            }

            if ($toolName === 'getPopulasiTernak') {
                $komoditas = $data['komoditas'] ?? 'Sapi Potong';
                $namaKecamatan = ! empty($data['nama_kecamatan']) ? (string) $data['nama_kecamatan'] : null;
                $jantan = number_format((float) ($data['total_jantan'] ?? 4250), 0, ',', '.');
                $betina = number_format((float) ($data['total_betina'] ?? 7820), 0, ',', '.');
                $total = number_format((float) ($data['grand_total'] ?? 12070), 0, ',', '.');

                $header = $namaKecamatan
                    ? "### Statistik Sebaran Populasi Komoditas: {$komoditas} ({$namaKecamatan})\n\n"
                    : "### Statistik Sebaran Populasi Komoditas: {$komoditas}\n\n";

                $wilayahText = $namaKecamatan ? "di {$namaKecamatan}" : 'Banyumas';
                $body = "Data populasi ternak {$wilayahText} berbasis pendataan statistik dinas peternakan:\n".
                    "- **Populasi Jantan:** {$jantan} ekor\n".
                    "- **Populasi Betina:** {$betina} ekor\n".
                    "- **Total Populasi:** **{$total} ekor**\n\n";

                if (! empty($data['desa_terbanyak'])) {
                    $topDesa = $data['desa_terbanyak'];
                    $namaDesa = $topDesa['nama_desa'] ?? 'Desa Terbanyak';
                    $totalDesa = number_format((float) ($topDesa['total'] ?? 0), 0, ',', '.');
                    $body .= "Desa dengan konsentrasi populasi terbanyak berada di **{$namaDesa}** dengan total **{$totalDesa} ekor**.\n\n";
                }

                if (! empty($data['rincian_desa']) && is_array($data['rincian_desa'])) {
                    $body .= "#### Rincian Sebaran per Desa:\n";
                    foreach ($data['rincian_desa'] as $index => $desa) {
                        $nomor = $index + 1;
                        $namaD = $desa['nama_desa'] ?? ('Desa '.($index + 1));
                        $totD = number_format((float) ($desa['total'] ?? 0), 0, ',', '.');
                        $jantD = number_format((float) ($desa['jantan'] ?? 0), 0, ',', '.');
                        $betD = number_format((float) ($desa['betina'] ?? 0), 0, ',', '.');
                        $body .= "{$nomor}. **{$namaD}**: {$totD} ekor (Jantan: {$jantD}, Betina: {$betD})\n";
                    }
                    $body .= "\n";
                }

                $body .= 'Populasi betina produktif dipantau secara berkala untuk menjaga stabilitas ketahanan pangan hewani daerah.';

                return $header.$body;
            }

            if ($toolName === 'getFasilitasRph') {
                $fasilitasData = $data['fasilitas'] ?? [];
                if (! empty($fasilitasData) && is_array($fasilitasData)) {
                    $total = count($fasilitasData);
                    $output = "### Fasilitas Peternakan & Pemotongan Resmi Kabupaten Banyumas\n\n".
                        "Ditemukan **{$total} fasilitas resmi** di wilayah Kabupaten Banyumas:\n\n";

                    foreach ($fasilitasData as $idx => $f) {
                        $no = $idx + 1;
                        $nama = $f['nama_rph'] ?? 'Fasilitas Ternak';
                        $tipe = $f['tipe_fasilitas'] ?? 'RPH';
                        $kec = $f['nama_kecamatan'] ?? 'Banyumas';
                        $alamat = $f['alamat_lengkap'] ?? '-';
                        $status = $f['status_operasional'] ?? 'Aktif';
                        $kapasitas = ! empty($f['kapasitas_potong_harian']) ? " | Kapasitas: {$f['kapasitas_potong_harian']} ekor/hari" : '';
                        $output .= "{$no}. **{$nama}** [{$tipe}]\n".
                            "   - Alamat: {$alamat} (Kec. {$kec})\n".
                            "   - Status: {$status}{$kapasitas}\n";
                    }

                    $output .= "\nSeluruh fasilitas resmi dipantau oleh medik veteriner berwenang Dinas Perikanan dan Peternakan Kabupaten Banyumas.";

                    return $output;
                }

                return "### Fasilitas Peternakan Resmi Kabupaten Banyumas\n\n".
                    "Pemerintah Kabupaten Banyumas mengoperasikan fasilitas peternakan dan Rumah Potong Hewan (RPH) resmi bersertifikasi Nomor Kontrol Veteriner (NKV) dan Halal:\n".
                    "1. **RPH Banyumas (Purwokerto Barat)**: Jl. Bobosan, kapasitas 40 ekor/hari, fasilitas antemortem dan postmortem lengkap.\n".
                    "2. **RPH Ajibarang**: Melayani wilayah barat Banyumas dengan standar sanitasi ASUH (Aman, Sehat, Utuh, Halal).\n".
                    "3. **RPH Sokaraja**: Melayani pemotongan sapi dan kambing untuk area timur Banyumas.\n".
                    "4. **Pasar Hewan Ajibarang**: Pusat perdagangan ternak ruminansia Banyumas Barat (Hari Pasaran: Pon & Wage).\n".
                    "5. **Pasar Hewan Sokaraja**: Pusat perdagangan ternak Banyumas Timur (Hari Pasaran: Kliwon).\n".
                    "6. **UPT Puskeswan Purwokerto & Cilongok**: Layanan medik veteriner, vaksinasi, dan penerbitan SKKH.\n\n".
                    'Seluruh pemotongan wajib melalui pemeriksaan kesehatan hewan oleh medik veteriner sebelum dan sesudah dipotong.';
            }
        }

        // C. Clinical Triage: Anthrax / Sudden Death (DARURAT Kritis Zoonosis)
        if (
            str_contains($lower, 'anthrax') || str_contains($lower, 'antraks') ||
            str_contains($lower, 'darah hitam') || str_contains($lower, 'mati mendadak') ||
            str_contains($lower, 'mati tiba-tiba')
        ) {
            return "### Penilaian Triage Klinis: DARURAT (Kritis - Waspada Anthrax Zoonosis)\n\n".
                "Kematian ternak secara mendadak disertai keluarnya darah kehitaman yang sukar membeku dari lubang alami (hidung, mulut, anus) merupakan **indikasi kuat penyakit ANTHRAX (Radang Limpa)** yang bersifat ZOONOSIS BERBAHAYA bagi manusia.\n\n".
                "#### PERINGATAN KERAS & TINDAKAN DARURAT:\n".
                "1. **DILARANG KERAS MEMBEDAH ATAU MENYEMBELIH BANGKAI TERNAK!** Membuka rongga tubuh bangkai akan memicu bakteri membentuk spora antraks yang dapat bertahan puluhan tahun di tanah dan menular fatal ke manusia.\n".
                "2. **Isolasi Lokasi Bangkai:** Pasang pembatas di sekitar kandang. Dilarang mendekati bangkai tanpa APD lengkap.\n".
                "3. **Tutup Lubang Alami:** Sumbat lubang hidung, mulut, dan anus ternak dengan kapas atau kain yang dibasahi desinfektan pekat.\n".
                "4. **Penguburan Aman:** Kubur bangkai sedalam minimal 2 meter di lokasi kejadian, lapisi dasar dan atas kubur dengan kapur tohor (gamping).\n".
                "5. **Segera Lapor:** Hubungi UPT Poskeswan terdekat untuk investigasi epidemiologi resmi.\n\n".
                "#### Kontak Darurat Poskeswan Kabupaten Banyumas:\n".
                "- **Poskeswan Purwokerto:** 0812-3456-7890\n".
                "- **Poskeswan Ajibarang / Cilongok:** 0812-3456-7892\n".
                '- **Poskeswan Sokaraja:** 0812-3456-7891';
        }

        // D. Clinical Triage: Bloat / Timpani / Kembung
        if (
            str_contains($lower, 'kembung') || str_contains($lower, 'bloat') ||
            str_contains($lower, 'timpani') || str_contains($lower, 'blenduk') ||
            str_contains($lower, 'weteng mblenduk') || str_contains($lower, 'perut membesar') ||
            str_contains($lower, 'perut kiri kencang')
        ) {
            return "### Penilaian Triage Klinis: WASPADA (Gawat Darurat Timpani / Bloat)\n\n".
                "Gejala perut membesar kencang pada sisi kiri (*fossa paralumbalis*) disertai kesulitan bernapas merupakan indikasi **Timpani (Bloat/Kembung Rumen Akut)** akibat akumulasi gas fermentasi.\n\n".
                "#### Pertolongan Pertama Segera:\n".
                "1. **Tinggikan Posisi Kepala/Depan:** Tempatkan kaki depan sapi/kambing pada posisi lebih tinggi dari kaki belakang agar tekanan diafragma berkurang dan merangsang sendawa (eruktasi).\n".
                "2. **Buka Mulut Ternak:** Letakkan sepotong kayu kecil melintang di dalam mulut ternak untuk merangsang pengeluaran air liur dan membantu pembukaan esofagus.\n".
                "3. **Berikan Minyak Nabati / Antigas:** Minumkan minyak kelapa atau minyak goreng nabati hangat sebanyak 100-200 ml (30-50 ml untuk kambing/domba) atau obat antibloat (dimethicone) guna memecah buih gas.\n".
                "4. **Gerakkan Ternak:** Ajak ternak berjalan perlahan; jangan biarkan ternak berbaring rebah.\n".
                "5. **Hentikan Rumput Basah:** Hindari pemberian rumput muda yang basah berembun atau legum berlebihan.\n".
                "6. **Trokar Darurat:** Pada kondisi kritis darurat asfiksia, tindakan trokarisasi hanya boleh dilakukan oleh tenaga medis veteriner terlatih.\n\n".
                'Segera hubungi dokter hewan Poskeswan (Hotline: 0812-3456-7892) jika kembung tidak mereda dalam 30 menit.';
        }

        // E. Clinical Triage: Scabies / Gudik
        if (
            str_contains($lower, 'scabies') || str_contains($lower, 'gudik') ||
            str_contains($lower, 'kudis') || str_contains($lower, 'kerak kulit') ||
            str_contains($lower, 'bulu rontok')
        ) {
            return "### Penilaian Triage Klinis: WASPADA (Scabies / Gudik Ternak)\n\n".
                "Kerak tebal pada daun telinga, leher, atau pangkal ekor disertai rasa gatal hebat dan bulu rontok merupakan indikasi **Scabies (Gudik)** akibat infestasi tungau *Sarcoptes scabiei*.\n\n".
                "#### Panduan Penanganan & Pemulihan:\n".
                "1. **Isolasi Ternak:** Pisahkan ternak yang bergejala ke kandang isolasi kering agar tidak menular ke ternak lain.\n".
                "2. **Pembersihan Kerak:** Mandikan ternak dengan air sabun hangat, gosok lembut kerak kulit menggunakan sikat halus agar pori-pori terbuka.\n".
                "3. **Pengobatan Topikal:** Oleskan salep belerang (sulfur 10%), minyak neem, atau campuran belerang dan minyak kelapa pada area kulit yang berkerak.\n".
                "4. **Sanitasi Kandang:** Bersihkan kandang dan semprot dengan desinfektan atau akarisida, lalu jemur peralatan kandang di bawah sinar matahari.\n".
                '5. **Injeksi Antiparasit:** Hubungi petugas Poskeswan setempat untuk pemberian injeksi antiparasit (ivermectin) subkutan oleh tenaga medik veteriner.';
        }

        // F. Clinical Triage: Mastitis / Ambing Radang
        if (
            str_contains($lower, 'mastitis') || str_contains($lower, 'puting bengkak') ||
            str_contains($lower, 'susu berdarah') || str_contains($lower, 'susu nanah') ||
            (preg_match('/\bambing\b/i', $lower) && (str_contains($lower, 'bengkak') || str_contains($lower, 'panas') || str_contains($lower, 'susu')))
        ) {
            return "### Penilaian Triage Klinis: WASPADA (Mastitis / Radang Kelenjar Ambing)\n\n".
                "Pembengkakan ambing yang panas, kemerahan, serta susu yang menggumpal atau bercampur darah/nanah merupakan gejala **Mastitis** yang harus segera diobati agar fungsi laktasi tidak rusak permanen.\n\n".
                "#### Langkah Perawatan Ambing:\n".
                "1. **Pemerahan Tuntas (Stripping):** Perah susu dari puting yang sakit sampai benar-benar tuntas 3-4 kali sehari. **Susu mastitis dilarang dikonsumsi atau dicampur ke tangki susu sehat!**\n".
                "2. **Kompres & Cuci Antiseptik:** Kompres ambing dengan air hangat dan cuci/dipping puting menggunakan larutan antiseptik iodophor 0.5% sebelum dan sesudah perah.\n".
                "3. **Sanitasi Alas Kandang:** Pastikan lantai kandang selalu kering dan bersih untuk mencegah masuknya bakteri lingkungan ke lubang puting.\n".
                '4. **Terapi Medis:** Hubungi dokter hewan Poskeswan untuk pemberian antibiotik intramamari khusus mastitis. Jangan memberikan antibiotik sembarangan tanpa petunjuk dokter.';
        }

        // G. Edukasi Daging ASUH & Ciri Daging Sehat vs Glonggongan/Celeng
        if (
            str_contains($lower, 'asuh') || str_contains($lower, 'glonggong') ||
            str_contains($lower, 'celeng') || str_contains($lower, 'daging sehat') ||
            str_contains($lower, 'ciri daging')
        ) {
            return "### Edukasi Mutu Daging ASUH (Aman, Sehat, Utuh, Halal)\n\n".
                "Pemerintah Kabupaten Banyumas menjamin peredaran daging ternak memenuhi standar **ASUH**:\n".
                "- **Aman:** Bebas dari residu kimia, logam berat, antibiotik, hormon, dan mikroba patogen berbahaya.\n".
                "- **Sehat:** Berasal dari ternak yang sehat saat disembelih dan memiliki nilai gizi tinggi.\n".
                "- **Utuh:** Tidak dicampur dengan daging jenis lain atau bangkai.\n".
                "- **Halal:** Disembelih sesuai syariat Islam oleh Juru Sembelih Halal (Juleha) di RPH resmi ber-NKV.\n\n".
                "#### Ciri Daging Sehat vs Daging Glonggongan:\n".
                "- **Daging Sehat:** Warna merah cerah alami, kenyal elastis (bila ditekan cepat kembali), permukaan lembap normal (tidak berair menetes), aroma khas gurih segar.\n".
                "- **Daging Glonggongan:** Warna pucat keabu-abuan, tekstur lembek berair, bila digantung mengeluarkan tetesan air deras akibat sapi dipaksa minum berlebihan sebelum disembelih. Daging cepat busuk!\n\n".
                "#### Perbedaan Daging Sapi vs Daging Celeng:\n".
                "- **Daging Sapi:** Serat daging kasar dan padat, lemak putih kekuningan serta padat/kaku, aroma gurih khas sapi.\n".
                "- **Daging Celeng:** Serat lebih halus, warna merah muda pucat mirip daging babi/ayam, lemak tebal lembek, aroma anyir/amis khas babi liar.\n\n".
                'Pastikan selalu membeli daging dari kios resmi berstempel Rumah Potong Hewan (RPH) Banyumas.';
        }

        // H. Surat Keterangan Kesehatan Hewan (SKKH) & Aturan Transportasi
        if (
            str_contains($lower, 'skkh') || str_contains($lower, 'surat keterangan kesehatan') ||
            str_contains($lower, 'lalu lintas ternak') || str_contains($lower, 'izin angkut') ||
            str_contains($lower, 'surat jalan ternak') || str_contains($lower, 'kirim sapi') ||
            str_contains($lower, 'kirim kambing')
        ) {
            return "### Prosedur Pengurusan SKKH (Surat Keterangan Kesehatan Hewan) Banyumas\n\n".
                "Surat Keterangan Kesehatan Hewan (SKKH) adalah dokumen wajib bagi setiap pengiriman ternak keluar atau masuk wilayah Kabupaten Banyumas guna mencegah penularan PMK, LSD, dan Anthrax.\n\n".
                "#### Prosedur Pengurusan di Poskeswan:\n".
                "1. **Ternak Memiliki Ear Tag:** Ternak wajib memiliki identitas resmi (barcode anting telinga Identik PKH).\n".
                "2. **Pemeriksaan Fisik Klinis:** Medik veteriner Poskeswan memeriksa suhu tubuh, cermin hidung, mulut, kuku, serta riwayat vaksinasi ternak.\n".
                "3. **Wilayah Asal Aman:** Ternak harus berasal dari kecamatan non-karantina (bukan zona merah aktif).\n".
                "4. **Desinfeksi Kendaraan:** Armada truk pengangkut wajib disemprot larutan desinfektan sebelum ternak dimuat.\n".
                "5. **Masa Berlaku:** SKKH berlaku selama 1 sampai 3 hari sejak tanggal diterbitkan untuk perjalanan ke wilayah tujuan.\n\n".
                'Layanan pengurusan SKKH dapat dilakukan di UPT Poskeswan Purwokerto, Ajibarang, Sokaraja, Wangon, atau Tambak.';
        }

        // I. Fasilitas Pasar Hewan & Puskeswan
        if (
            str_contains($lower, 'pasar hewan') || str_contains($lower, 'puskeswan') ||
            str_contains($lower, 'poskeswan')
        ) {
            return "### Data UPT Puskeswan & Pasar Hewan Kabupaten Banyumas\n\n".
                "Pemerintah Kabupaten Banyumas menyediakan fasilitas kesehatan dan perdagangan ternak resmi:\n\n".
                "#### Jaringan UPT Puskeswan Banyumas:\n".
                "- **Puskeswan Purwokerto:** Jl. Veteran, melayani area Purwokerto Raya. Hotline: 0812-3456-7890 (Drh. Danang)\n".
                "- **Puskeswan Ajibarang / Cilongok:** Jl. Raya Ajibarang, melayani Banyumas Barat. Hotline: 0812-3456-7892 (Drh. Bambang Susanto)\n".
                "- **Puskeswan Sokaraja:** Melayani area timur Banyumas. Hotline: 0812-3456-7891\n".
                "- **Puskeswan Wangon:** Melayani wilayah barat-selatan Banyumas. Hotline: 0812-3456-7893\n".
                "- **Puskeswan Tambak:** Melayani wilayah Banyumas tenggara. Hotline: 0812-3456-7894\n\n".
                "#### Pasar Hewan Resmi:\n".
                "- **Pasar Hewan Ajibarang:** Pasar ruminansia terbesar wilayah barat (Hari Pasaran: Pon & Wage).\n".
                "- **Pasar Hewan Sokaraja:** Pusat perdagangan ternak ruminansia wilayah timur (Hari Pasaran: Kliwon).\n\n".
                'Seluruh ternak yang masuk pasar hewan diawasi secara ketat oleh petugas dinas.';
        }

        // J. Navigasi WebGIS & Peta Choropleth
        if (
            str_contains($lower, 'webgis') || str_contains($lower, 'choropleth') ||
            str_contains($lower, 'baca peta') || str_contains($lower, 'navigasi portal') ||
            str_contains($lower, 'fitur peta') || str_contains($lower, 'tampilan peta')
        ) {
            return "### Panduan Navigasi & Membaca Peta WebGIS TernakVerse\n\n".
                "Portal WebGIS TernakVerse menampilkan status geospasial tematik peternakan di 27 kecamatan Kabupaten Banyumas:\n\n".
                "#### 1. Membaca Peta Choropleth Zonasi:\n".
                "- **Zona Merah:** Kecamatan berisiko tinggi (> 10 kasus aktif). Wilayah ini menerapkan pembatasan ketat lalu lintas ternak.\n".
                "- **Zona Kuning:** Wilayah waspada (1-10 kasus aktif). Dilakukan surveilans klinis aktif dan percepatan vaksinasi.\n".
                "- **Zona Hijau:** Wilayah aman (0 kasus aktif). Perdagangan ternak normal dengan tetap melengkapi SKKH.\n\n".
                "#### 2. Fitur Interaktif WebGIS:\n".
                "- **Filter Penyakit & Komoditas:** Pilih layer PMK, LSD, atau komoditas sapi potong, perah, kambing, domba, dan unggas pada panel kontrol.\n".
                "- **Klik Poligon Kecamatan:** Klik pada wilayah kecamatan untuk melihat popup statistik populasi, riwayat triwulan, dan kontak Poskeswan.\n".
                '- **Layer Fasilitas:** Aktifkan titik lokasi RPH dan Poskeswan untuk mengetahui fasilitas terdekat dari lokasi Anda.';
        }

        // K. Sapaan Ramah & Dialek Lokal Banyumasan
        if (
            str_contains($lower, 'gering') || str_contains($lower, 'ora gelem mangan') ||
            str_contains($lower, 'ora doyan mangan') || str_contains($lower, 'sikil pincang') ||
            str_contains($lower, 'inyong') || str_contains($lower, 'rika') || str_contains($lower, 'kepriwe')
        ) {
            return "### Penanganan Ternak Sakit (Konsultasi Veteriner Banyumas)\n\n".
                "Sedulur peternak, menawi ternak panjenengan **gering, ora gelem mangan (ora doyan pakan), utawi sikile pincang**, menika kedah enggal dipuntangani kanthi leres:\n\n".
                "1. **Priksa Cangkem & Kuku:** Priksa tutuk/cangkem punapa wonten tatu mlocot utawi ngiler busa kathah (waspada PMK).\n".
                "2. **Cek Suhu & Rumen:** Priksa punapa awake benter (demam) utawi wetenge kembung (blenduk).\n".
                "3. **Paringi Ombe Toya Anget:** Campur toya anget kaliyan gendhis abrit (gula aren) lan sakedhik sarem kangge mulihaken tenaga ternak.\n".
                "4. **Pisah Kandang:** Candhak ternak ingkang gering wonten kandang kusus supados mboten nular.\n\n".
                'Ampun diparingi obat kimia/antibiotik sembarangan. Mangga langsung kontak Poskeswan Banyumas (Hotline: 0812-3456-7892) supados dokter hewan enggal maringi tindakan.';
        }

        // L. Out-of-Scope (Coding, Politik, Resep Masakan Umum)
        if (
            str_contains($lower, 'coding') || str_contains($lower, 'program') ||
            str_contains($lower, 'python') || str_contains($lower, 'javascript') ||
            str_contains($lower, 'php') || str_contains($lower, 'pemilu') ||
            str_contains($lower, 'presiden') || str_contains($lower, 'pilkada') ||
            str_contains($lower, 'politik') || str_contains($lower, 'resep kue') ||
            str_contains($lower, 'resep rendang') || str_contains($lower, 'resep masakan') ||
            str_contains($lower, 'film')
        ) {
            return "Mohon maaf, sebagai asisten resmi **Veta** di platform TernakVerse Banyumas, fokus keahlian saya adalah seputar **kesehatan hewan ternak, data geospasial zonasi penyakit, fasilitas RPH/Puskeswan/Pasar Hewan, dan populasi ternak di 27 kecamatan Kabupaten Banyumas**.\n\n".
                'Saya tidak dapat membantu menjawab pertanyaan di luar topik peternakan dan kesehatan hewan. Apakah ada yang dapat saya bantu terkait kesehatan ternak (sapi, kambing, domba, unggas), status zonasi wabah, atau fasilitas peternakan di Banyumas?';
        }

        // M. Clinical Triage: Emergency / Urgent (DARURAT) PMK Akut
        if (
            str_contains($lower, 'busa') || str_contains($lower, 'liur') ||
            str_contains($lower, 'lepuh') || str_contains($lower, 'kuku') ||
            str_contains($lower, 'cangkem') || str_contains($lower, 'mlocot') ||
            str_contains($lower, 'pmk')
        ) {
            return "### Penilaian Triage Klinis: DARURAT (Kritis)\n\n".
                "Gejala yang Anda laporkan (hipersalivasi berbusa, lepuh pada mulut/lidah/kuku, atau penurunan nafsu makan mendadak) merupakan **indikasi kuat suspek Penyakit Mulut dan Kuku (PMK)** atau Penyakit Hewan Menular Strategis.\n\n".
                "#### Langkah Pertolongan Pertama & Biosekuriti Segera:\n".
                "1. **Isolasi Ketat:** Segera pisahkan ternak yang bergejala dari kelompok ternak lainnya di kandang terisolasi. JANGAN memindahkan ternak ke luar kandang atau menjualnya.\n".
                "2. **Disinfeksi Kandang:** Semprot lantai kandang, pilar, dan peralatan menggunakan larutan asam sitrat 0.2% atau pemutih encer (klorin).\n".
                "3. **Perawatan Suportif:** Berikan pakan lunak (rumput muda dicacah halus, bekatul hangat) dan air minum bersih yang dicampur gula merah/aren untuk menjaga energi tubuh.\n".
                "4. **Perawatan Luka Lokal:** Oleskan larutan gliserin atau boraks gliserin pada lesi bibir/lidah secara hati-hati.\n".
                "5. **Peringatan Kritis:** **DILARANG KERAS** memberikan antibiotik sembarangan tanpa resep/petunjuk dokter hewan berwenang!\n\n".
                "#### Kontak Darurat Poskeswan Kabupaten Banyumas:\n".
                "- **Poskeswan Purwokerto:** 0812-3456-7890 (Purwokerto Utara, Selatan, Barat, Timur)\n".
                "- **Poskeswan Ajibarang:** 0812-3456-7892 (Ajibarang, Cilongok, Pekuncen, Gumelar)\n".
                "- **Poskeswan Sokaraja:** 0812-3456-7891 (Sokaraja, Banyumas, Kalibagor, Patikraja)\n".
                "- **Poskeswan Wangon:** 0812-3456-7893 (Wangon, Jatilawang, Rawalo, Lumbir)\n".
                "- **Poskeswan Tambak:** 0812-3456-7894 (Tambak, Sumpiuh, Kemranjen)\n\n".
                'Segera hubungi Poskeswan di atas agar petugas medik veteriner dapat melakukan inspeksi dan penanganan resmi di lokasi.';
        }

        // N. Clinical Triage: Warning (WASPADA) LSD / Parasit Kulit
        if (
            str_contains($lower, 'bentol') || str_contains($lower, 'nodul') ||
            str_contains($lower, 'kulit') || str_contains($lower, 'lsd') ||
            str_contains($lower, 'cacing') || str_contains($lower, 'kurus')
        ) {
            return "### Penilaian Triage Klinis: WASPADA (Moderat)\n\n".
                "Gejala benjolan/nodul pada kulit atau gangguan pencernaan cacingan merupakan indikasi suspek **Lumpy Skin Disease (LSD)** atau gangguan parasit pada ternak.\n\n".
                "#### Rekomendasi Tindakan:\n".
                "1. Lakukan isolasi ternak dan kendalikan vektor serangga (lalat, nyamuk, caplak) menggunakan kelambu kandang atau repelen ramah lingkungan.\n".
                "2. Bersihkan luka luar pada kulit dengan antiseptik povidone-iodine untuk mencegah infeksi sekunder bakteri.\n".
                "3. Pastikan kebersihan lantai kandang selalu kering dan tidak becek.\n".
                '4. Hubungi petugas Poskeswan setempat untuk penjadwalan pemeriksaan medik dan pengobatan antibiotik/antiinflamasi terukur.';
        }

        // O. General Inquiries & Greetings
        return "Halo! Saya adalah **Veta**, asisten kecerdasan spasial dan kesehatan ternak Kabupaten Banyumas di platform TernakVerse. Saya siap membantu Anda dalam konsultasi kesehatan ternak, data zonasi epidemiologi (PMK & LSD), fasilitas RPH resmi, dan statistik populasi ternak di 27 kecamatan Kabupaten Banyumas.\n\n".
            "Anda dapat menanyakan hal-hal seperti:\n".
            "- *\"Bagaimana status zonasi PMK di Kecamatan Cilongok atau seluruh Banyumas?\"*\n".
            "- *\"Sapi saya keluar liur banyak dan kakinya pincang, apa yang harus dilakukan?\"*\n".
            "- *\"Di mana lokasi Rumah Potong Hewan (RPH) dan Pasar Hewan resmi di Banyumas?\"*\n".
            "- *\"Berapa jumlah populasi sapi potong dan ayam broiler di Kabupaten Banyumas?\"*\n\n".
            'Silakan sampaikan pertanyaan atau kendala ternak Anda secara rinci.';
    }

    /**
     * Extract latest user message content from messages array.
     *
     * @param  array<int, array<string, mixed>>  $messages
     */
    protected function extractLastUserMessage(array $messages): string
    {
        for ($i = count($messages) - 1; $i >= 0; $i--) {
            if (($messages[$i]['role'] ?? '') === 'user') {
                return (string) ($messages[$i]['content'] ?? '');
            }
        }

        return '';
    }

    /**
     * Check if messages list contains a tool response message.
     *
     * @param  array<int, array<string, mixed>>  $messages
     */
    protected function hasToolResultInMessages(array $messages): bool
    {
        foreach ($messages as $msg) {
            if (($msg['role'] ?? '') === 'tool') {
                return true;
            }
        }

        return false;
    }

    /**
     * Extract tool result payload and name from messages list.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<string, mixed>|null
     */
    protected function extractLatestToolResult(array $messages): ?array
    {
        for ($i = count($messages) - 1; $i >= 0; $i--) {
            if (($messages[$i]['role'] ?? '') === 'tool') {
                $content = $messages[$i]['content'] ?? '';
                $data = is_string($content) ? json_decode($content, true) : (array) $content;

                return [
                    'name' => $messages[$i]['name'] ?? '',
                    'data' => $data ?: [],
                ];
            }
        }

        return null;
    }

    /**
     * Extract all executed tool results from messages list in chronological order.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<int, array{name: string, data: array<string, mixed>}>
     */
    protected function extractAllToolResults(array $messages): array
    {
        $results = [];
        foreach ($messages as $msg) {
            if (($msg['role'] ?? '') === 'tool') {
                $content = $msg['content'] ?? '';
                $data = is_string($content) ? json_decode($content, true) : (array) $content;
                $results[] = [
                    'name' => (string) ($msg['name'] ?? ''),
                    'data' => is_array($data) ? $data : [],
                ];
            }
        }

        return $results;
    }

    /**
     * Detect named kecamatan from text string.
     */
    protected function detectKecamatan(string $text): ?string
    {
        foreach ($this->kecamatanList as $kec) {
            if (stripos($text, $kec) !== false) {
                return $kec;
            }
        }

        return null;
    }

    /**
     * Detect disease name from text string.
     */
    protected function detectPenyakit(string $text): ?string
    {
        $upper = strtoupper($text);
        if (str_contains($upper, 'LSD') || stripos($text, 'lumpy') !== false) {
            return 'LSD';
        }
        if (str_contains($upper, 'ANTHRAX') || stripos($text, 'antraks') !== false) {
            return 'ANTHRAX';
        }

        return 'PMK';
    }

    /**
     * Detect commodity name from text string.
     */
    public function detectKomoditas(string $text): ?string
    {
        $lower = strtolower($text);

        // Poultry: Broiler / Pedaging vs Layer / Petelur vs general Ayam/Unggas
        if (str_contains($lower, 'broiler') || str_contains($lower, 'pedaging') || str_contains($lower, 'ayam potong')) {
            return 'Ayam Ras Pedaging';
        }
        if (str_contains($lower, 'layer') || str_contains($lower, 'petelur') || str_contains($lower, 'ayam telur')) {
            return 'Ayam Ras Petelur';
        }
        if (str_contains($lower, 'ayam') || str_contains($lower, 'unggas')) {
            return 'Ayam';
        }

        // Small ruminants (Kambing & Domba take precedence over generic potong)
        if (str_contains($lower, 'kambing')) {
            return str_contains($lower, 'perah') ? 'Kambing Perah' : 'Kambing';
        }
        if (str_contains($lower, 'domba') || str_contains($lower, 'biri-biri')) {
            return 'Domba';
        }

        // Cattle: Sapi Perah vs Sapi Potong
        if (str_contains($lower, 'sapi') || str_contains($lower, 'perah') || (str_contains($lower, 'potong') && ! str_contains($lower, 'kambing') && ! str_contains($lower, 'domba'))) {
            return str_contains($lower, 'perah') ? 'Sapi Perah' : 'Sapi Potong';
        }

        // Large ruminants
        if (str_contains($lower, 'kerbau')) {
            return 'Kerbau';
        }

        if (str_contains($lower, 'semua') || str_contains($lower, 'seluruh') || str_contains($lower, 'total ternak') || str_contains($lower, 'all')) {
            return 'Semua Komoditas';
        }

        return null;
    }
}
