<?php

declare(strict_types=1);

namespace Tests\Feature\Chatbot;

use App\Models\ChatbotMessage;
use App\Models\Kecamatan;
use App\Models\Komoditas;
use App\Services\Chatbot\AgentOrchestratorService;
use App\Services\Chatbot\Drivers\MultiEngineLlmDriver;
use App\Services\Chatbot\Tools\GeospatialVeterinaryTools;
use App\Services\Chatbot\Tools\GetPopulasiTernakTool;
use App\Services\Chatbot\VectorSearchService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionMethod;
use Tests\TestCase;

final class ChatbotMultiCommodityAggregationTest extends TestCase
{
    private Kecamatan $kecamatanBanyumas;

    private Kecamatan $kecamatanCilongok;

    private int $desaPernasidiId;

    private int $desaPanusupanId;

    /**
     * @var array<string, Komoditas>
     */
    private array $commodities = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Ensure GeospatialVeterinaryTools file is loaded so its nested tool classes are available
        class_exists(GeospatialVeterinaryTools::class);

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        Config::set('chatbot.default_provider', 'simulation');
        DB::purge();

        $this->createSchema();
        $this->seedLivestockDataset();
    }

    private function createSchema(): void
    {
        Schema::create('users', function ($table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('role')->default('peternak');
            $table->boolean('aktif')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('chatbot_conversations', function ($table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable();
            $table->string('session_token', 80)->index();
            $table->string('title')->default('Percakapan Baru');
            $table->timestamp('last_active_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('chatbot_messages', function ($table): void {
            $table->id();
            $table->uuid('conversation_id');
            $table->string('role', 20);
            $table->text('content')->nullable();
            $table->json('tool_calls')->nullable();
            $table->string('tool_call_id', 100)->nullable();
            $table->string('name', 100)->nullable();
            $table->json('citations')->nullable();
            $table->integer('prompt_tokens')->default(0);
            $table->integer('completion_tokens')->default(0);
            $table->integer('latency_ms')->default(0);
            $table->smallInteger('feedback_rating')->default(0);
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('kecamatan', function ($table): void {
            $table->id();
            $table->string('nama_kecamatan');
            $table->string('kode_kecamatan')->nullable();
            $table->timestamps();
        });

        Schema::create('desa', function ($table): void {
            $table->id();
            $table->foreignId('kecamatan_id');
            $table->string('nama_desa');
            $table->string('kode_desa')->nullable();
            $table->timestamps();
        });

        Schema::create('komoditas', function ($table): void {
            $table->id();
            $table->string('kode')->nullable();
            $table->string('nama');
            $table->string('kategori')->nullable();
            $table->string('kelompok')->nullable();
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });

        Schema::create('populasi_ternak', function ($table): void {
            $table->id();
            $table->foreignId('desa_id');
            $table->foreignId('komoditas_id');
            $table->integer('tahun');
            $table->smallInteger('triwulan')->default(1);
            $table->integer('jumlah_jantan')->default(0);
            $table->integer('jumlah_betina')->default(0);
            $table->integer('jumlah_total')->default(0);
            $table->timestamps();
        });
    }

    private function seedLivestockDataset(): void
    {
        $this->kecamatanBanyumas = Kecamatan::create([
            'nama_kecamatan' => 'Banyumas',
            'kode_kecamatan' => '33.02.16',
        ]);

        $this->kecamatanCilongok = Kecamatan::create([
            'nama_kecamatan' => 'Cilongok',
            'kode_kecamatan' => '33.02.14',
        ]);

        $this->desaPernasidiId = (int) DB::table('desa')->insertGetId([
            'kecamatan_id' => $this->kecamatanBanyumas->id,
            'nama_desa' => 'Pernasidi',
            'kode_desa' => '33.02.16.2001',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->desaPanusupanId = (int) DB::table('desa')->insertGetId([
            'kecamatan_id' => $this->kecamatanBanyumas->id,
            'nama_desa' => 'Panusupan',
            'kode_desa' => '33.02.16.2002',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Seed exactly 7 official livestock commodities of Banyumas
        $commodityDefinitions = [
            'SAPI_POTONG' => ['nama' => 'Sapi Potong', 'kelompok' => 'Ternak Besar'],
            'SAPI_PERAH' => ['nama' => 'Sapi Perah', 'kelompok' => 'Ternak Besar'],
            'KAMBING' => ['nama' => 'Kambing', 'kelompok' => 'Ternak Kecil'],
            'KAMBING_PERAH' => ['nama' => 'Kambing Perah', 'kelompok' => 'Ternak Kecil'],
            'DOMBA' => ['nama' => 'Domba', 'kelompok' => 'Ternak Kecil'],
            'AYAM_POTONG' => ['nama' => 'Ayam Ras Pedaging / Broiler', 'kelompok' => 'Unggas'],
            'AYAM_TELUR' => ['nama' => 'Ayam Ras Petelur / Layer', 'kelompok' => 'Unggas'],
        ];

        foreach ($commodityDefinitions as $code => $meta) {
            $this->commodities[$code] = Komoditas::create([
                'kode' => $code,
                'nama' => $meta['nama'],
                'kelompok' => $meta['kelompok'],
                'aktif' => true,
            ]);
        }

        // Seed 2026 data:
        // Sapi Potong: 100 jantan, 200 betina, total 300
        // Sapi Perah: 50 jantan, 150 betina, total 200
        // Kambing: 400 jantan, 600 betina, total 1000
        // Kambing Perah: 80 jantan, 120 betina, total 200
        // Domba: 250 jantan, 350 betina, total 600
        // Ayam Broiler: 1000 jantan, 4000 betina, total 5000
        // Ayam Layer: 500 jantan, 2500 betina, total 3000
        // Subtotal 2026: 2380 jantan, 7920 betina, grand_total 10300
        $data2026 = [
            'SAPI_POTONG' => [100, 200, 300],
            'SAPI_PERAH' => [50, 150, 200],
            'KAMBING' => [400, 600, 1000],
            'KAMBING_PERAH' => [80, 120, 200],
            'DOMBA' => [250, 350, 600],
            'AYAM_POTONG' => [1000, 4000, 5000],
            'AYAM_TELUR' => [500, 2500, 3000],
        ];

        foreach ($data2026 as $code => [$jantan, $betina, $total]) {
            DB::table('populasi_ternak')->insert([
                'desa_id' => $this->desaPernasidiId,
                'komoditas_id' => $this->commodities[$code]->id,
                'tahun' => 2026,
                'triwulan' => 1,
                'jumlah_jantan' => $jantan,
                'jumlah_betina' => $betina,
                'jumlah_total' => $total,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Seed 2025 past data (700 total across 2 commodities):
        // Sapi Potong: 100 jantan, 200 betina, total 300
        // Domba: 150 jantan, 250 betina, total 400
        // Total all years: 10,300 + 700 = 11,000
        DB::table('populasi_ternak')->insert([
            'desa_id' => $this->desaPanusupanId,
            'komoditas_id' => $this->commodities['SAPI_POTONG']->id,
            'tahun' => 2025,
            'triwulan' => 4,
            'jumlah_jantan' => 100,
            'jumlah_betina' => 200,
            'jumlah_total' => 300,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('populasi_ternak')->insert([
            'desa_id' => $this->desaPanusupanId,
            'komoditas_id' => $this->commodities['DOMBA']->id,
            'tahun' => 2025,
            'triwulan' => 4,
            'jumlah_jantan' => 150,
            'jumlah_betina' => 250,
            'jumlah_total' => 400,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // =========================================================================
    // 1. GetPopulasiTernakTool tests
    // =========================================================================

    /**
     * GetPopulasiTernakTool returns all 7 commodities when komoditas is 'Semua'.
     */
    public function test_get_populasi_ternak_tool_returns_all_commodities_when_komoditas_is_semua(): void
    {
        $tool = new GetPopulasiTernakTool;
        $result = $tool->execute([
            'komoditas' => 'Semua',
            'tahun' => 2026,
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertSame('Semua Komoditas', $result['komoditas']);
        $this->assertSame(10300, $result['grand_total']);
        $this->assertSame(2380, $result['total_jantan']);
        $this->assertSame(7920, $result['total_betina']);

        $this->assertArrayHasKey('rincian_komoditas', $result);
        $this->assertIsArray($result['rincian_komoditas']);
        $this->assertCount(7, $result['rincian_komoditas']);

        $returnedCommodityNames = array_column($result['rincian_komoditas'], 'komoditas');
        $expectedCommodityNames = [
            'Sapi Potong',
            'Sapi Perah',
            'Kambing',
            'Kambing Perah',
            'Domba',
            'Ayam Ras Pedaging / Broiler',
            'Ayam Ras Petelur / Layer',
        ];

        foreach ($expectedCommodityNames as $expectedName) {
            $this->assertContains($expectedName, $returnedCommodityNames);
        }

        // Assert sum of individual breakdown matches grand total
        $sumOfBreakdowns = array_sum(array_column($result['rincian_komoditas'], 'total'));
        $this->assertSame(10300, $sumOfBreakdowns);
    }

    /**
     * GetPopulasiTernakTool returns all commodities when komoditas is 'Semua Komoditas'.
     */
    public function test_get_populasi_ternak_tool_returns_all_commodities_when_komoditas_is_semua_komoditas(): void
    {
        $result = GeospatialVeterinaryTools::getPopulasiTernak([
            'komoditas' => 'Semua Komoditas',
            'tahun' => 2026,
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertSame('Semua Komoditas', $result['komoditas']);
        $this->assertSame(10300, $result['grand_total']);
        $this->assertCount(7, $result['rincian_komoditas']);
    }

    /**
     * GetPopulasiTernakTool supports synonyms ('all', 'total', 'seluruh', empty string).
     */
    public function test_get_populasi_ternak_tool_supports_multi_commodity_synonyms(): void
    {
        $tool = new GetPopulasiTernakTool;
        $synonyms = ['all', 'total', 'seluruh', ''];

        foreach ($synonyms as $synonym) {
            $result = $tool->execute([
                'komoditas' => $synonym,
                'tahun' => 2026,
            ]);

            $this->assertSame('success', $result['status'], "Failed for synonym: '{$synonym}'");
            $this->assertSame('Semua Komoditas', $result['komoditas'], "Failed for synonym: '{$synonym}'");
            $this->assertSame(10300, $result['grand_total'], "Failed for synonym: '{$synonym}'");
            $this->assertArrayHasKey('rincian_komoditas', $result, "Failed for synonym: '{$synonym}'");
            $this->assertCount(7, $result['rincian_komoditas'], "Failed for synonym: '{$synonym}'");
        }
    }

    /**
     * GetPopulasiTernakTool does NOT return multi-commodity breakdown when querying single commodity.
     */
    public function test_get_populasi_ternak_tool_queries_single_commodity_without_all_breakdown(): void
    {
        $result = GeospatialVeterinaryTools::getPopulasiTernak([
            'komoditas' => 'Domba',
            'tahun' => 2026,
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertSame('Domba', $result['komoditas']);
        $this->assertSame(600, $result['grand_total']);
        $this->assertSame(250, $result['total_jantan']);
        $this->assertSame(350, $result['total_betina']);
        $this->assertArrayNotHasKey('rincian_komoditas', $result);
    }

    // =========================================================================
    // 2. AgentOrchestratorService::executeGetPopulasiTernak tests
    // =========================================================================

    /**
     * AgentOrchestratorService aggregates across all years when tahun is omitted.
     */
    public function test_orchestrator_execute_get_populasi_ternak_aggregates_all_years_when_tahun_omitted(): void
    {
        $orchestrator = app(AgentOrchestratorService::class);
        $method = new ReflectionMethod(AgentOrchestratorService::class, 'executeGetPopulasiTernak');
        $method->setAccessible(true);

        $result = $method->invoke($orchestrator, [
            'komoditas' => 'Semua Komoditas',
        ]);

        $this->assertSame('success', $result['status']);
        // 10,300 from 2026 + 700 from 2025 = 11,000
        $this->assertSame(11000, $result['grand_total']);
        $this->assertArrayHasKey('rincian_komoditas', $result);
        $this->assertCount(7, $result['rincian_komoditas']);
    }

    /**
     * AgentOrchestratorService filters strictly by specified tahun.
     */
    public function test_orchestrator_execute_get_populasi_ternak_filters_strictly_by_specified_tahun(): void
    {
        $orchestrator = app(AgentOrchestratorService::class);
        $method = new ReflectionMethod(AgentOrchestratorService::class, 'executeGetPopulasiTernak');
        $method->setAccessible(true);

        // Filter 2026: excludes the 700 from 2025
        $result2026 = $method->invoke($orchestrator, [
            'komoditas' => 'Semua Komoditas',
            'tahun' => 2026,
        ]);
        $this->assertSame(10300, $result2026['grand_total']);

        // Filter 2025: only the 700 from 2025
        $result2025 = $method->invoke($orchestrator, [
            'komoditas' => 'Semua Komoditas',
            'tahun' => 2025,
        ]);
        $this->assertSame(700, $result2025['grand_total']);
    }

    /**
     * AgentOrchestratorService::executeToolSafely normalizes 'semua' to 'Semua Komoditas'.
     */
    public function test_orchestrator_execute_tool_safely_normalizes_komoditas_and_aggregates(): void
    {
        $orchestrator = app(AgentOrchestratorService::class);

        $result = $orchestrator->executeToolSafely('getPopulasiTernak', [
            'komoditas' => 'semua',
            'tahun' => 2026,
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertSame('Semua Komoditas', $result['komoditas']);
        $this->assertSame(10300, $result['grand_total']);
        $this->assertArrayHasKey('rincian_komoditas', $result);
        $this->assertCount(7, $result['rincian_komoditas']);
    }

    // =========================================================================
    // 3. Parallel tool call recording in ReAct loop tests
    // =========================================================================

    /**
     * ReAct loop records parallel tool calls in ONE assistant message with array of calls,
     * followed by individual tool result messages.
     */
    public function test_react_loop_records_parallel_tool_calls_in_single_assistant_message(): void
    {
        $capturedMessagesHistory = [];

        $mockDriver = $this->createMock(MultiEngineLlmDriver::class);
        $mockDriver->method('getProviderName')->willReturn('mock-llm');

        // Iteration 0: LLM requests 2 parallel tool calls (Sapi Potong & Domba)
        // Iteration 1: LLM sees assistant message + tool results, returns final text
        $mockDriver->expects($this->exactly(2))
            ->method('generateChat')
            ->willReturnCallback(function (array $messages) use (&$capturedMessagesHistory): array {
                $capturedMessagesHistory[] = $messages;

                if (count($capturedMessagesHistory) === 1) {
                    return [
                        'content' => null,
                        'tool_calls' => [
                            [
                                'id' => 'call_sapi_potong_101',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'getPopulasiTernak',
                                    'arguments' => json_encode(['komoditas' => 'Sapi Potong', 'tahun' => 2026]),
                                ],
                            ],
                            [
                                'id' => 'call_domba_102',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'getPopulasiTernak',
                                    'arguments' => json_encode(['komoditas' => 'Domba', 'tahun' => 2026]),
                                ],
                            ],
                        ],
                        'prompt_tokens' => 45,
                        'completion_tokens' => 30,
                    ];
                }

                return [
                    'content' => 'Populasi Sapi Potong adalah 300 ekor dan Domba adalah 600 ekor di Banyumas.',
                    'tool_calls' => [],
                    'prompt_tokens' => 120,
                    'completion_tokens' => 25,
                ];
            });

        $vectorSearch = app(VectorSearchService::class);
        $orchestrator = new AgentOrchestratorService($vectorSearch, $mockDriver);

        $stream = $orchestrator->handleChatStream('Berapa perbandingan populasi sapi potong dan domba?');

        $events = [];
        foreach ($stream as $event) {
            $events[] = $event;
        }

        // Verify that in iteration 1, the messages array contains:
        // - Exactly ONE assistant message containing both tool_calls
        // - Followed by TWO distinct tool messages matching call IDs
        $this->assertCount(2, $capturedMessagesHistory, 'Expected 2 iterations in ReAct loop');
        $iteration1Messages = $capturedMessagesHistory[1];

        $assistantMessages = array_values(array_filter($iteration1Messages, fn ($m) => ($m['role'] ?? '') === 'assistant'));
        $this->assertCount(1, $assistantMessages, 'ReAct loop must record exactly ONE assistant message for parallel calls');

        $assistantToolCalls = $assistantMessages[0]['tool_calls'] ?? [];
        $this->assertCount(2, $assistantToolCalls, 'Assistant message must contain both parallel tool calls');
        $this->assertSame('call_sapi_potong_101', $assistantToolCalls[0]['id']);
        $this->assertSame('call_domba_102', $assistantToolCalls[1]['id']);

        $toolMessages = array_values(array_filter($iteration1Messages, fn ($m) => ($m['role'] ?? '') === 'tool'));
        $this->assertCount(2, $toolMessages, 'ReAct loop must feed back both tool results');
        $this->assertSame('call_sapi_potong_101', $toolMessages[0]['tool_call_id']);
        $this->assertSame('call_domba_102', $toolMessages[1]['tool_call_id']);

        // Verify streamed tool events
        $eventTypes = array_column($events, 'event');
        $this->assertContains('tool_start', $eventTypes);
        $this->assertContains('tool_end', $eventTypes);
        $this->assertContains('chunk', $eventTypes);
        $this->assertContains('done', $eventTypes);
    }

    // =========================================================================
    // 4. Gemini payload thoughtSignature & tool grouping tests
    // =========================================================================

    /**
     * MultiEngineLlmDriver::parseGeminiResponse propagates thoughtSignature across all parallel tool calls.
     */
    public function test_gemini_driver_parse_response_propagates_thought_signature_to_all_parallel_calls(): void
    {
        $driver = new MultiEngineLlmDriver;
        $method = new ReflectionMethod(MultiEngineLlmDriver::class, 'parseGeminiResponse');
        $method->setAccessible(true);

        $geminiApiResponse = [
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'thoughtSignature' => 'sig_shared_gemini_token_abc789',
                                'functionCall' => [
                                    'name' => 'getPopulasiTernak',
                                    'args' => ['komoditas' => 'Sapi Potong'],
                                    'id' => 'call_1',
                                ],
                            ],
                            [
                                // Second tool call has NO explicit thoughtSignature on its own part
                                'functionCall' => [
                                    'name' => 'getPopulasiTernak',
                                    'args' => ['komoditas' => 'Domba'],
                                    'id' => 'call_2',
                                ],
                            ],
                        ],
                    ],
                    'finishReason' => 'STOP',
                ],
            ],
            'usageMetadata' => [
                'promptTokenCount' => 60,
                'candidatesTokenCount' => 40,
            ],
        ];

        $parsed = $method->invoke($driver, $geminiApiResponse);

        $this->assertCount(2, $parsed['tool_calls']);
        $this->assertSame('sig_shared_gemini_token_abc789', $parsed['tool_calls'][0]['thought_signature'] ?? null);
        $this->assertSame('sig_shared_gemini_token_abc789', $parsed['tool_calls'][1]['thought_signature'] ?? null,
            'parseGeminiResponse must propagate shared thoughtSignature to all parallel tool calls');
    }

    /**
     * MultiEngineLlmDriver::formatGeminiPayload preserves thoughtSignature in formatted function calls.
     */
    public function test_gemini_driver_format_payload_preserves_thought_signature(): void
    {
        $driver = new MultiEngineLlmDriver;
        $method = new ReflectionMethod(MultiEngineLlmDriver::class, 'formatGeminiPayload');
        $method->setAccessible(true);

        $messages = [
            [
                'role' => 'user',
                'content' => 'Berapa populasi ternak Banyumas?',
            ],
            [
                'role' => 'assistant',
                'content' => null,
                'tool_calls' => [
                    [
                        'id' => 'call_1',
                        'thought_signature' => 'sig_test_xyz',
                        'function' => [
                            'name' => 'getPopulasiTernak',
                            'arguments' => ['komoditas' => 'Semua Komoditas'],
                        ],
                    ],
                ],
            ],
        ];

        $payload = $method->invoke($driver, $messages, [], []);

        $contents = $payload['contents'] ?? [];
        $this->assertCount(2, $contents);

        $modelTurn = $contents[1];
        $this->assertSame('model', $modelTurn['role']);
        $this->assertNotEmpty($modelTurn['parts']);
        $this->assertSame('sig_test_xyz', $modelTurn['parts'][0]['thoughtSignature'] ?? null);
    }

    /**
     * MultiEngineLlmDriver::formatGeminiPayload merges consecutive tool responses into a single user turn.
     */
    public function test_gemini_driver_format_payload_merges_consecutive_tool_responses(): void
    {
        $driver = new MultiEngineLlmDriver;
        $method = new ReflectionMethod(MultiEngineLlmDriver::class, 'formatGeminiPayload');
        $method->setAccessible(true);

        $messages = [
            [
                'role' => 'user',
                'content' => 'Bandingkan sapi dan domba',
            ],
            [
                'role' => 'assistant',
                'content' => null,
                'tool_calls' => [
                    ['id' => 'c1', 'function' => ['name' => 'getPopulasiTernak', 'arguments' => []]],
                    ['id' => 'c2', 'function' => ['name' => 'getPopulasiTernak', 'arguments' => []]],
                ],
            ],
            [
                'role' => 'tool',
                'name' => 'getPopulasiTernak',
                'tool_call_id' => 'c1',
                'content' => json_encode(['status' => 'success', 'grand_total' => 300]),
            ],
            [
                'role' => 'tool',
                'name' => 'getPopulasiTernak',
                'tool_call_id' => 'c2',
                'content' => json_encode(['status' => 'success', 'grand_total' => 600]),
            ],
        ];

        $payload = $method->invoke($driver, $messages, [], []);

        $contents = $payload['contents'] ?? [];
        // Expected contents structure:
        // index 0: user message
        // index 1: model tool calls
        // index 2: MERGED user turn with BOTH function responses
        $this->assertCount(3, $contents, 'Consecutive tool responses must be merged into 1 user turn in Gemini payload');

        $toolTurn = $contents[2];
        $this->assertSame('user', $toolTurn['role']);
        $this->assertCount(2, $toolTurn['parts'], 'Merged turn must contain parts for both function responses');
        $this->assertArrayHasKey('functionResponse', $toolTurn['parts'][0]);
        $this->assertArrayHasKey('functionResponse', $toolTurn['parts'][1]);
    }

    // =========================================================================
    // 5. End-to-end chat stream for "total semua ternak di kabupaten banyumas ada berapa?"
    // =========================================================================

    /**
     * POST /api/v1/chatbot/chat for query "total semua ternak di kabupaten banyumas ada berapa?"
     * returns all commodities and the total sum, not just Domba.
     */
    public function test_e2e_chat_stream_returns_all_commodities_and_total_sum(): void
    {
        $response = $this->postJson('/api/v1/chatbot/chat', [
            'message' => 'total semua ternak di kabupaten banyumas ada berapa?',
        ]);

        $response->assertStatus(200);
        $rawContent = $response->streamedContent();

        // 1. Verify SSE protocol events structure
        $this->assertStringContainsString('event: metadata', $rawContent);
        $this->assertStringContainsString('event: tool_start', $rawContent);
        $this->assertStringContainsString('getPopulasiTernak', $rawContent);
        $this->assertStringContainsString('event: tool_end', $rawContent);
        $this->assertStringContainsString('event: chunk', $rawContent);
        $this->assertStringContainsString('event: done', $rawContent);

        // 2. Reconstruct streamed text across chunk events
        $streamedText = '';
        foreach (explode("\n", $rawContent) as $line) {
            if (str_starts_with($line, 'data: ')) {
                $decoded = json_decode(substr($line, 6), true);
                if (is_array($decoded) && isset($decoded['content'])) {
                    $streamedText .= $decoded['content'];
                }
            }
        }

        // 3. Verify grand total is in the output (11.000 across all years in Kecamatan Banyumas)
        $this->assertStringContainsString('Rekapitulasi Total Populasi Ternak', $streamedText);
        $this->assertStringContainsString('11.000 ekor', $streamedText);

        // 4. Verify ALL 7 commodities are present in the response
        $this->assertStringContainsString('Sapi Potong', $streamedText);
        $this->assertStringContainsString('Sapi Perah', $streamedText);
        $this->assertStringContainsString('Kambing', $streamedText);
        $this->assertStringContainsString('Kambing Perah', $streamedText);
        $this->assertStringContainsString('Domba', $streamedText);
        $this->assertStringContainsString('Ayam Ras Pedaging / Broiler', $streamedText);
        $this->assertStringContainsString('Ayam Ras Petelur / Layer', $streamedText);

        // 5. NEGATIVE CHECK: Ensure response is NOT restricted solely to Domba
        $this->assertStringNotContainsString('hanya terdapat data Domba', $streamedText);

        // 6. Verify conversation and assistant message persistence in database
        $this->assertDatabaseHas('chatbot_conversations', [
            'title' => Str::limit('total semua ternak di kabupaten banyumas ada berapa?', 45, '...'),
        ]);

        $this->assertDatabaseHas('chatbot_messages', [
            'role' => 'user',
            'content' => 'total semua ternak di kabupaten banyumas ada berapa?',
        ]);

        $assistantMessage = ChatbotMessage::where('role', 'assistant')->first();
        $this->assertNotNull($assistantMessage);
        $this->assertStringContainsString('11.000', $assistantMessage->content);
        $this->assertStringContainsString('Sapi Potong', $assistantMessage->content);
        $this->assertStringContainsString('Domba', $assistantMessage->content);
    }
}
