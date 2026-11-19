<?php

declare(strict_types=1);

namespace Tests\Feature\Chatbot;

use App\Models\ChatbotMessage;
use App\Models\FasilitasRph;
use App\Models\Kecamatan;
use App\Models\Penyakit;
use App\Models\ZonaSnapshotKecamatan;
use App\Services\Chatbot\AgentOrchestratorService;
use App\Services\Chatbot\Drivers\MultiEngineLlmDriver;
use App\Services\Chatbot\Tools\GeospatialVeterinaryTools;
use App\Services\Chatbot\Tools\GetFasilitasRphTool;
use App\Services\Chatbot\Tools\GetStatusZonasiTool;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ChatbotClinicalDomainAdaptationTest extends TestCase
{
    private Kecamatan $kecamatanCilongok;

    private Kecamatan $kecamatanAjibarang;

    private Kecamatan $kecamatanBanyumas;

    private Penyakit $penyakitPmk;

    private Penyakit $penyakitLsd;

    private Penyakit $penyakitAnthrax;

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
        $this->seedDomainDataset();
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

        Schema::create('penyakit', function ($table): void {
            $table->id();
            $table->string('kode')->unique();
            $table->string('nama');
            $table->text('deskripsi')->nullable();
            $table->timestamps();
        });

        Schema::create('zona_snapshot_kecamatan', function ($table): void {
            $table->id();
            $table->foreignId('kecamatan_id');
            $table->foreignId('penyakit_id');
            $table->integer('tahun');
            $table->smallInteger('triwulan')->default(1);
            $table->string('status_zona', 20);
            $table->integer('total_kasus_aktif')->default(0);
            $table->timestamp('waktu_kalkulasi')->nullable();
            $table->timestamps();
        });

        Schema::create('kasus_penyakit', function ($table): void {
            $table->id();
            $table->foreignId('desa_id');
            $table->foreignId('penyakit_id');
            $table->integer('tahun');
            $table->date('tanggal_kasus')->nullable();
            $table->integer('kasus_positif')->default(0);
            $table->integer('kasus_sembuh')->default(0);
            $table->integer('kasus_mati')->default(0);
            $table->integer('potong_bersyarat')->default(0);
            $table->integer('kasus_aktif')->default(0);
            $table->timestamps();
        });

        Schema::create('fasilitas_rph', function ($table): void {
            $table->id();
            $table->foreignId('kecamatan_id')->nullable();
            $table->string('nama_rph');
            $table->string('tipe_fasilitas')->default('RPH');
            $table->string('alamat_lengkap')->nullable();
            $table->string('jenis_pengelola')->nullable();
            $table->string('jenis_hewan_potong')->nullable();
            $table->integer('kapasitas_potong_ekor_hari')->default(0);
            $table->string('status_operasional')->default('Aktif');
            $table->string('nomor_kontrol_veteriner')->nullable();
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

    private function seedDomainDataset(): void
    {
        $this->kecamatanCilongok = Kecamatan::create([
            'nama_kecamatan' => 'Cilongok',
            'kode_kecamatan' => '33.02.14',
        ]);

        $this->kecamatanAjibarang = Kecamatan::create([
            'nama_kecamatan' => 'Ajibarang',
            'kode_kecamatan' => '33.02.15',
        ]);

        $this->kecamatanBanyumas = Kecamatan::create([
            'nama_kecamatan' => 'Banyumas',
            'kode_kecamatan' => '33.02.16',
        ]);

        $this->penyakitPmk = Penyakit::create([
            'kode' => 'PMK',
            'nama' => 'Penyakit Mulut dan Kuku',
            'deskripsi' => 'Foot and mouth disease',
        ]);

        $this->penyakitLsd = Penyakit::create([
            'kode' => 'LSD',
            'nama' => 'Lumpy Skin Disease',
            'deskripsi' => 'Lumpy skin disease virus',
        ]);

        $this->penyakitAnthrax = Penyakit::create([
            'kode' => 'ANTHRAX',
            'nama' => 'Anthrax / Radang Limpa',
            'deskripsi' => 'Bacillus anthracis zoonosis',
        ]);

        // Seed zonasi: Cilongok = MERAH (14 kasus), Ajibarang = KUNING (4 kasus), Banyumas = HIJAU (0 kasus)
        ZonaSnapshotKecamatan::create([
            'kecamatan_id' => $this->kecamatanCilongok->id,
            'penyakit_id' => $this->penyakitPmk->id,
            'tahun' => 2026,
            'triwulan' => 1,
            'status_zona' => 'MERAH',
            'total_kasus_aktif' => 14,
            'waktu_kalkulasi' => now(),
        ]);

        ZonaSnapshotKecamatan::create([
            'kecamatan_id' => $this->kecamatanAjibarang->id,
            'penyakit_id' => $this->penyakitPmk->id,
            'tahun' => 2026,
            'triwulan' => 1,
            'status_zona' => 'KUNING',
            'total_kasus_aktif' => 4,
            'waktu_kalkulasi' => now(),
        ]);

        ZonaSnapshotKecamatan::create([
            'kecamatan_id' => $this->kecamatanBanyumas->id,
            'penyakit_id' => $this->penyakitPmk->id,
            'tahun' => 2026,
            'triwulan' => 1,
            'status_zona' => 'HIJAU',
            'total_kasus_aktif' => 0,
            'waktu_kalkulasi' => now(),
        ]);

        // Seed 3 types of veterinary facilities
        FasilitasRph::create([
            'kecamatan_id' => $this->kecamatanBanyumas->id,
            'nama_rph' => 'RPH Banyumas (Purwokerto)',
            'tipe_fasilitas' => 'RPH',
            'alamat_lengkap' => 'Jl. Bobosan No. 12, Purwokerto',
            'kapasitas_potong_ekor_hari' => 40,
            'status_operasional' => 'Aktif',
            'nomor_kontrol_veteriner' => 'NKV-3302-RPH-001',
        ]);

        FasilitasRph::create([
            'kecamatan_id' => $this->kecamatanCilongok->id,
            'nama_rph' => 'UPT Puskeswan Cilongok',
            'tipe_fasilitas' => 'Puskeswan',
            'alamat_lengkap' => 'Jl. Raya Cilongok Km. 2',
            'kapasitas_potong_ekor_hari' => 0,
            'status_operasional' => 'Aktif',
            'nomor_kontrol_veteriner' => null,
        ]);

        FasilitasRph::create([
            'kecamatan_id' => $this->kecamatanAjibarang->id,
            'nama_rph' => 'Pasar Hewan Ajibarang',
            'tipe_fasilitas' => 'Pasar Hewan',
            'alamat_lengkap' => 'Jl. Raya Ajibarang - Wangon',
            'kapasitas_potong_ekor_hari' => 0,
            'status_operasional' => 'Aktif',
            'nomor_kontrol_veteriner' => null,
        ]);
    }

    // =========================================================================
    // 1. GetStatusZonasiTool: County-wide query breakdown & recommendation
    // =========================================================================

    public function test_get_status_zonasi_supports_county_wide_query(): void
    {
        $tool = new GetStatusZonasiTool;

        // Query with explicit 'Semua'
        $resultSemua = $tool->execute([
            'nama_kecamatan' => 'Semua',
            'penyakit' => 'PMK',
            'tahun' => 2026,
        ]);

        $this->assertSame('success', $resultSemua['status']);
        $this->assertSame('Kabupaten Banyumas (Seluruh Wilayah)', $resultSemua['wilayah']);
        $this->assertSame('PMK', $resultSemua['penyakit']);
        $this->assertSame(18, $resultSemua['total_kasus_aktif']);
        $this->assertSame(1, $resultSemua['ringkasan_zona']['merah']);
        $this->assertSame(1, $resultSemua['ringkasan_zona']['kuning']);
        $this->assertSame(1, $resultSemua['ringkasan_zona']['hijau']);
        $this->assertSame(['Cilongok'], $resultSemua['daftar_merah']);
        $this->assertSame(['Ajibarang'], $resultSemua['daftar_kuning']);
        $this->assertStringContainsString('Cilongok', $resultSemua['rekomendasi_tindakan']);
        $this->assertStringContainsString('Zona Merah', $resultSemua['rekomendasi_tindakan']);

        // Query with empty string / null defaults to county-wide
        $resultEmpty = $tool->execute([
            'nama_kecamatan' => '',
            'penyakit' => 'PMK',
        ]);
        $this->assertSame('success', $resultEmpty['status']);
        $this->assertSame('Kabupaten Banyumas (Seluruh Wilayah)', $resultEmpty['wilayah']);
        $this->assertSame(18, $resultEmpty['total_kasus_aktif']);

        // Query with county synonyms: 'Kabupaten Banyumas', 'Seluruh Wilayah', 'All'
        $resultSynonym = $tool->execute([
            'nama_kecamatan' => 'Kabupaten Banyumas',
            'penyakit' => 'PMK',
        ]);
        $this->assertSame('success', $resultSynonym['status']);
        $this->assertSame('Kabupaten Banyumas (Seluruh Wilayah)', $resultSynonym['wilayah']);

        // Verify orchestrator executeToolSafely also executes county-wide query
        $orchestrator = app(AgentOrchestratorService::class);
        $orchResult = $orchestrator->executeToolSafely('getStatusZonasi', [
            'nama_kecamatan' => 'Semua',
            'penyakit' => 'PMK',
            'tahun' => 2026,
        ]);
        $this->assertSame('success', $orchResult['status']);
        $this->assertSame('Kabupaten Banyumas (Seluruh Wilayah)', $orchResult['wilayah']);
        $this->assertSame(18, $orchResult['total_kasus_aktif']);
    }

    // =========================================================================
    // 2. GetFasilitasRphTool: Puskeswan, Pasar Hewan, RPH, and Semua filtering
    // =========================================================================

    public function test_get_fasilitas_supports_puskeswan_and_pasar_hewan_filtering(): void
    {
        $tool = new GetFasilitasRphTool;

        // 1. Puskeswan filtering
        $puskeswanResult = $tool->execute(['tipe_fasilitas' => 'Puskeswan']);
        $this->assertSame('success', $puskeswanResult['status']);
        $this->assertCount(1, $puskeswanResult['fasilitas']);
        $this->assertSame('UPT Puskeswan Cilongok', $puskeswanResult['fasilitas'][0]['nama_rph']);
        $this->assertSame('Puskeswan', $puskeswanResult['fasilitas'][0]['tipe_fasilitas']);

        // 2. Pasar Hewan filtering
        $pasarResult = $tool->execute(['tipe_fasilitas' => 'Pasar Hewan']);
        $this->assertSame('success', $pasarResult['status']);
        $this->assertCount(1, $pasarResult['fasilitas']);
        $this->assertSame('Pasar Hewan Ajibarang', $pasarResult['fasilitas'][0]['nama_rph']);
        $this->assertSame('Pasar Hewan', $pasarResult['fasilitas'][0]['tipe_fasilitas']);

        // 3. RPH filtering
        $rphResult = $tool->execute(['tipe_fasilitas' => 'RPH']);
        $this->assertSame('success', $rphResult['status']);
        $this->assertCount(1, $rphResult['fasilitas']);
        $this->assertSame('RPH Banyumas (Purwokerto)', $rphResult['fasilitas'][0]['nama_rph']);
        $this->assertSame('RPH', $rphResult['fasilitas'][0]['tipe_fasilitas']);

        // 4. Semua / All facilities
        $allResult = $tool->execute(['tipe_fasilitas' => 'Semua']);
        $this->assertSame('success', $allResult['status']);
        $this->assertCount(3, $allResult['fasilitas']);

        // 5. Default omitted filter returns RPH
        $defaultResult = $tool->execute([]);
        $this->assertSame('success', $defaultResult['status']);
        $this->assertCount(1, $defaultResult['fasilitas']);
        $this->assertSame('RPH Banyumas (Purwokerto)', $defaultResult['fasilitas'][0]['nama_rph']);
    }

    // =========================================================================
    // 3. MultiEngineLlmDriver: detectKomoditas for all 7 livestock commodities
    // =========================================================================

    public function test_detect_komoditas_accurately_resolves_all_seven_commodities(): void
    {
        $driver = new MultiEngineLlmDriver;

        // 1. Broiler / Ayam Pedaging
        $this->assertSame('Ayam Ras Pedaging', $driver->detectKomoditas('berapa populasi ayam broiler?'));
        $this->assertSame('Ayam Ras Pedaging', $driver->detectKomoditas('data ayam pedaging di banyumas'));
        $this->assertSame('Ayam Ras Pedaging', $driver->detectKomoditas('sebaran ayam potong'));

        // 2. Layer / Ayam Petelur
        $this->assertSame('Ayam Ras Petelur', $driver->detectKomoditas('populasi ayam layer'));
        $this->assertSame('Ayam Ras Petelur', $driver->detectKomoditas('ayam petelur di sumbang'));
        $this->assertSame('Ayam Ras Petelur', $driver->detectKomoditas('ternak ayam telur'));

        // 3. Kambing (ensure "kambing potong" does NOT accidentally resolve to "Sapi Potong")
        $this->assertSame('Kambing', $driver->detectKomoditas('populasi kambing'));
        $this->assertSame('Kambing', $driver->detectKomoditas('data ternak kambing potong di cilongok'));

        // 4. Kambing Perah
        $this->assertSame('Kambing Perah', $driver->detectKomoditas('populasi kambing perah'));
        $this->assertSame('Kambing Perah', $driver->detectKomoditas('ternak kambing perah etawa'));

        // 5. Domba
        $this->assertSame('Domba', $driver->detectKomoditas('berapa populasi domba di sokaraja?'));
        $this->assertSame('Domba', $driver->detectKomoditas('populasi ternak biri-biri'));

        // 6. Sapi Potong
        $this->assertSame('Sapi Potong', $driver->detectKomoditas('data sapi potong'));
        $this->assertSame('Sapi Potong', $driver->detectKomoditas('berapa ekor sapi di ajibarang?'));

        // 7. Sapi Perah
        $this->assertSame('Sapi Perah', $driver->detectKomoditas('populasi sapi perah'));
        $this->assertSame('Sapi Perah', $driver->detectKomoditas('produksi susu sapi perah baturraden'));

        // Negative check: ensure unknown query returns null
        $this->assertNull($driver->detectKomoditas('berapa jumlah ikan lele di kolam?'));
    }

    // =========================================================================
    // 4. AgentOrchestratorService: classifyTriage recognizes Anthrax emergency
    // =========================================================================

    public function test_classify_triage_recognizes_anthrax_as_critical_emergency(): void
    {
        $orchestrator = app(AgentOrchestratorService::class);

        $queries = [
            'Ada sapi mati mendadak keluar darah hitam dari hidung dan anus apakah anthrax?',
            'Ternak sapi mati mendadak darah kehitaman sukar membeku',
            'Diduga ada kasus antraks pada sapi potong di banyumas',
        ];

        foreach ($queries as $query) {
            $triage = $orchestrator->classifyTriage($query);

            $this->assertSame('DARURAT', $triage['urgency'], "Query [{$query}] should be classified as DARURAT");
            $this->assertTrue($triage['requires_disclaimer']);
            $this->assertContains('Sapi Potong', $triage['species']);
        }
    }

    // =========================================================================
    // 5. AgentOrchestratorService: classifyTriage recognizes Bloat & Scabies warning
    // =========================================================================

    public function test_classify_triage_recognizes_bloat_and_scabies_as_warning(): void
    {
        $orchestrator = app(AgentOrchestratorService::class);

        // Bloat / Timpani queries
        $bloatQueries = [
            'Sapi saya perut kiri kencang dan kembung timpani apa obatnya?',
            'Kambing mengalami bloat perut membesar kembung akut',
            'Sapi weteng mblenduk tidak bisa kentut',
        ];

        foreach ($bloatQueries as $q) {
            $triage = $orchestrator->classifyTriage($q);
            $this->assertSame('WASPADA', $triage['urgency'], "Bloat query [{$q}] must be classified as WASPADA");
            $this->assertTrue($triage['requires_disclaimer']);
        }

        // Scabies / Gudik queries
        $scabiesQueries = [
            'Kambing saya gatal-gatal berkerak bulu rontok kena gudik scabies',
            'Kulit sapi ada kerak tebal dan kudis',
        ];

        foreach ($scabiesQueries as $q) {
            $triage = $orchestrator->classifyTriage($q);
            $this->assertSame('WASPADA', $triage['urgency'], "Scabies query [{$q}] must be classified as WASPADA");
            $this->assertTrue($triage['requires_disclaimer']);
        }
    }

    // =========================================================================
    // 6. AgentOrchestratorService: classifyTriage does NOT false-flag "susu kambing" as mastitis
    // =========================================================================

    public function test_classify_triage_does_not_falsely_flag_susu_kambing_as_mastitis(): void
    {
        $orchestrator = app(AgentOrchestratorService::class);

        // Normal husbandry / dairy inquiries containing "susu kambing" without mastitis symptoms
        $innocentQueries = [
            'Bagaimana cara memerah susu kambing yang baik dan higienis?',
            'Berapa produksi susu kambing etawa per hari?',
            'Saya ingin membeli bibit ternak susu kambing',
        ];

        foreach ($innocentQueries as $query) {
            $triage = $orchestrator->classifyTriage($query);

            $this->assertSame('MONITORING', $triage['urgency'], "Innocent query [{$query}] should not trigger emergency/warning");
            $this->assertFalse($triage['requires_disclaimer']);
            $this->assertContains('Kambing', $triage['species']);
        }

        // Positive check: actual mastitis query with word boundary \bambing\b or specific clinical signs
        $mastitisQuery = 'Ambing kambing perah saya bengkak dan keluar susu berdarah';
        $mastitisTriage = $orchestrator->classifyTriage($mastitisQuery);

        $this->assertSame('WASPADA', $mastitisTriage['urgency'], 'Actual mastitis query must trigger WASPADA');
        $this->assertTrue($mastitisTriage['requires_disclaimer']);
    }

    // =========================================================================
    // 7. AgentOrchestratorService: classifyTriage recognizes Banyumasan dialect terms
    // =========================================================================

    public function test_classify_triage_recognizes_banyumasan_dialect_terms(): void
    {
        $orchestrator = app(AgentOrchestratorService::class);

        // Warning dialect terms: gering, ora gelem mangan, ora doyan mangan, sikil pincang, weteng mblenduk
        $dialectWarningCases = [
            'Sapi inyong gering ora gelem mangan kepriwe kiye?' => 'Sapi Potong',
            'Kambing gering ora doyan mangan lemes pisan' => 'Kambing',
            'Sapi sikil pincang ora bisa mlaku' => 'Sapi Potong',
            'Weteng kambing mblenduk atos nemen' => 'Kambing',
        ];

        foreach ($dialectWarningCases as $message => $expectedSpecies) {
            $triage = $orchestrator->classifyTriage($message);

            $this->assertSame('WASPADA', $triage['urgency'], "Dialect query [{$message}] must trigger WASPADA");
            $this->assertTrue($triage['requires_disclaimer']);
            $this->assertContains($expectedSpecies, $triage['species']);
        }

        // Emergency dialect terms: cangkem mlocot, ngiler parah (PMK acute)
        $dialectEmergencyQuery = 'Sapi cangkem mlocot ngiler busa parah ora gelem ngadeg';
        $emergencyTriage = $orchestrator->classifyTriage($dialectEmergencyQuery);

        $this->assertSame('DARURAT', $emergencyTriage['urgency'], 'Emergency dialect terms must trigger DARURAT');
        $this->assertTrue($emergencyTriage['requires_disclaimer']);
    }

    // =========================================================================
    // 8. MultiEngineLlmDriver: Simulation response handles bloat and anthrax safety
    // =========================================================================

    public function test_simulation_response_handles_bloat_first_aid_and_anthrax_safety(): void
    {
        $driver = new MultiEngineLlmDriver;

        // 1. Bloat / Timpani first aid guidance
        $bloatChat = $driver->generateChat([
            ['role' => 'user', 'content' => 'Sapi saya kembung weteng mblenduk bloat timpani bagaimana pertolongan pertamanya?'],
        ]);

        $bloatContent = (string) $bloatChat['content'];
        $this->assertStringContainsString('Timpani (Bloat/Kembung Rumen Akut)', $bloatContent);
        $this->assertStringContainsString('Tinggikan Posisi Kepala/Depan', $bloatContent);
        $this->assertStringContainsString('minyak', $bloatContent);
        $this->assertStringContainsString('trokarisasi', $bloatContent);
        $this->assertStringContainsString('Poskeswan', $bloatContent);

        // 2. Anthrax critical safety warning (NO DISSECTION, deep burial, lime powder)
        $anthraxChat = $driver->generateChat([
            ['role' => 'user', 'content' => 'Ada sapi mati mendadak keluar darah hitam apakah anthrax?'],
        ]);

        $anthraxContent = (string) $anthraxChat['content'];
        $this->assertStringContainsString('DARURAT (Kritis - Waspada Anthrax Zoonosis)', $anthraxContent);
        $this->assertStringContainsString('DILARANG KERAS MEMBEDAH ATAU MENYEMBELIH BANGKAI TERNAK', $anthraxContent);
        $this->assertStringContainsString('spora antraks', $anthraxContent);
        $this->assertStringContainsString('Kubur bangkai sedalam minimal 2 meter', $anthraxContent);
        $this->assertStringContainsString('kapur tohor', $anthraxContent);
        $this->assertStringContainsString('Poskeswan', $anthraxContent);
    }

    // =========================================================================
    // 9. MultiEngineLlmDriver: Simulation response handles out-of-scope gracefully
    // =========================================================================

    public function test_simulation_response_handles_out_of_scope_gracefully(): void
    {
        $driver = new MultiEngineLlmDriver;

        $outOfScopeQueries = [
            'Bagaimana cara membuat coding program python untuk pemilu dan politik?',
            'Tolong buatkan resep kue brownies kukus atau resep masakan rendang padang',
            'Siapa presiden yang memenangkan pilkada tahun ini?',
        ];

        foreach ($outOfScopeQueries as $query) {
            $chat = $driver->generateChat([
                ['role' => 'user', 'content' => $query],
            ]);

            $content = (string) $chat['content'];
            $this->assertStringContainsString('Mohon maaf, sebagai asisten resmi **Veta**', $content);
            $this->assertStringContainsString('kesehatan hewan ternak', $content);
            $this->assertStringContainsString('data geospasial zonasi penyakit', $content);
            $this->assertStringContainsString('fasilitas RPH/Puskeswan/Pasar Hewan', $content);
            $this->assertStringContainsString('Saya tidak dapat membantu menjawab pertanyaan di luar topik peternakan', $content);
        }
    }

    // =========================================================================
    // 10. MultiEngineLlmDriver: ASUH Meat education and SKKH livestock transport
    // =========================================================================

    public function test_simulation_response_handles_asuh_meat_and_skkh_procedures(): void
    {
        $driver = new MultiEngineLlmDriver;

        // ASUH meat quality and glonggongan vs celeng comparison
        $asuhChat = $driver->generateChat([
            ['role' => 'user', 'content' => 'Apa itu daging ASUH dan bagaimana ciri daging glonggongan vs celeng?'],
        ]);
        $asuhContent = (string) $asuhChat['content'];
        $this->assertStringContainsString('Edukasi Mutu Daging ASUH (Aman, Sehat, Utuh, Halal)', $asuhContent);
        $this->assertStringContainsString('Daging Glonggongan', $asuhContent);
        $this->assertStringContainsString('Daging Celeng', $asuhContent);
        $this->assertStringContainsString('Rumah Potong Hewan (RPH) Banyumas', $asuhContent);

        // SKKH livestock transport procedure
        $skkhChat = $driver->generateChat([
            ['role' => 'user', 'content' => 'Bagaimana prosedur mengurus SKKH untuk kirim sapi keluar banyumas?'],
        ]);
        $skkhContent = (string) $skkhChat['content'];
        $this->assertStringContainsString('Prosedur Pengurusan SKKH (Surat Keterangan Kesehatan Hewan)', $skkhContent);
        $this->assertStringContainsString('Ear Tag', $skkhContent);
        $this->assertStringContainsString('Pemeriksaan Fisik Klinis', $skkhContent);
        $this->assertStringContainsString('Desinfeksi Kendaraan', $skkhContent);
        $this->assertStringContainsString('Poskeswan', $skkhContent);
    }

    // =========================================================================
    // 11. End-to-end SSE chat stream adapts to regional zonasi & Banyumasan dialect
    // =========================================================================

    public function test_end_to_end_chat_stream_adapts_to_regional_zonasi_and_banyumasan_dialect(): void
    {
        // 1. Regional county-wide zonasi query via HTTP SSE stream
        $zonasiResponse = $this->postJson('/api/v1/chatbot/chat', [
            'message' => 'Bagaimana status zonasi risiko PMK di seluruh wilayah kabupaten banyumas?',
        ]);

        $zonasiResponse->assertStatus(200);
        $rawZonasi = $zonasiResponse->streamedContent();

        $this->assertStringContainsString('event: metadata', $rawZonasi);
        $this->assertStringContainsString('event: tool_start', $rawZonasi);
        $this->assertStringContainsString('getStatusZonasi', $rawZonasi);
        $this->assertStringContainsString('event: chunk', $rawZonasi);
        $this->assertStringContainsString('event: done', $rawZonasi);

        $zonasiText = $this->reconstructStreamedContent($rawZonasi);
        $this->assertStringContainsString('Rekapitulasi Status Zonasi Epidemiologi Kabupaten Banyumas', $zonasiText);
        $this->assertStringContainsString('Zona Merah', $zonasiText);
        $this->assertStringContainsString('Zona Kuning', $zonasiText);
        $this->assertStringContainsString('Zona Hijau', $zonasiText);
        $this->assertStringContainsString('SKKH', $zonasiText);

        // 2. Banyumasan dialect clinical inquiry via HTTP SSE stream
        $dialectResponse = $this->postJson('/api/v1/chatbot/chat', [
            'message' => 'Sapi inyong gering ora gelem mangan kepriwe kiye dok?',
        ]);

        $dialectResponse->assertStatus(200);
        $rawDialect = $dialectResponse->streamedContent();

        $dialectText = $this->reconstructStreamedContent($rawDialect);
        $this->assertStringContainsString('Sedulur peternak', $dialectText);
        $this->assertStringContainsString('gering, ora gelem mangan', $dialectText);
        $this->assertStringContainsString('toya anget', $dialectText);
        $this->assertStringContainsString('Poskeswan Banyumas', $dialectText);

        // Verify conversation and message persistence
        $this->assertDatabaseHas('chatbot_conversations', [
            'title' => 'Sapi inyong gering ora gelem mangan kepriwe k...',
        ]);

        $this->assertDatabaseHas('chatbot_messages', [
            'role' => 'user',
            'content' => 'Sapi inyong gering ora gelem mangan kepriwe kiye dok?',
        ]);

        $assistantMessage = ChatbotMessage::where('role', 'assistant')
            ->where('content', 'like', '%Sedulur peternak%')
            ->first();
        $this->assertNotNull($assistantMessage);
        $this->assertStringContainsString('toya anget', (string) $assistantMessage->content);
    }

    private function reconstructStreamedContent(string $rawSse): string
    {
        $streamedText = '';
        foreach (explode("\n", $rawSse) as $line) {
            if (str_starts_with($line, 'data: ')) {
                $decoded = json_decode(substr($line, 6), true);
                if (is_array($decoded) && isset($decoded['content'])) {
                    $streamedText .= $decoded['content'];
                }
            }
        }

        return $streamedText;
    }
}
