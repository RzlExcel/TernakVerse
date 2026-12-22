<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Desa;
use App\Models\KasusPenyakit;
use App\Models\KategoriProduksi;
use App\Models\Kecamatan;
use App\Models\Komoditas;
use App\Models\Penyakit;
use App\Models\PopulasiTernak;
use App\Models\ProduksiTernak;
use App\Models\ThematicInterval;
use App\Models\User;
use App\Services\CarryingCapacityService;
use App\Services\DinasAnalyticsService;
use App\Services\PermissionService;
use App\Services\PopulationSnapshot;
use App\Services\SystemGovernanceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class Paket1DynamicDataIntegrityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        (new PermissionService)->clearPermissionCache();
        SystemGovernanceService::resetTableCheckCache();
    }

    protected function tearDown(): void
    {
        (new PermissionService)->clearPermissionCache();
        Cache::flush();
        SystemGovernanceService::resetTableCheckCache();

        parent::tearDown();
    }

    private function createSuperadmin(): User
    {
        return User::create([
            'name' => 'Paket 1 Superadmin',
            'nama' => 'Paket 1 Superadmin',
            'email' => 'paket1.superadmin.'.uniqid('', true).'@banyumaskab.go.id',
            'password' => bcrypt('Paket1TestPass!123'),
            'role' => 'superadmin',
            'aktif' => true,
        ]);
    }

    /**
     * Scenario 1a: SystemGovernanceController::indexThematicIntervals falls back to 5 Forest Intelligence tiers per category when DB is empty.
     */
    public function test_index_thematic_intervals_returns_five_forest_intelligence_tiers_per_category_when_db_empty(): void
    {
        $superadmin = $this->createSuperadmin();

        ThematicInterval::query()->delete();
        Cache::forget('gis_thematic_intervals');

        $response = $this->actingAs($superadmin)
            ->getJson('/admin/api/governance/thematic-intervals');

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $data = $response->json('data');
        $this->assertIsArray($data);
        $this->assertCount(20, $data);

        $grouped = collect($data)->groupBy('kategori');
        $this->assertSame(['fasilitas', 'penyakit', 'populasi', 'produksi'], $grouped->keys()->sort()->values()->all());

        foreach (['populasi', 'produksi', 'penyakit', 'fasilitas'] as $kategori) {
            $tiers = $grouped->get($kategori)->sortBy('tier')->values();
            $this->assertCount(5, $tiers, "Category {$kategori} must contain 5 Forest Intelligence tiers.");
            $this->assertSame([1, 2, 3, 4, 5], $tiers->pluck('tier')->map(fn ($t) => (int) $t)->all());
            $this->assertNull($tiers->last()['max_value']);
        }

        $popTier1 = $grouped->get('populasi')->firstWhere('tier', 1);
        $popTier5 = $grouped->get('populasi')->firstWhere('tier', 5);
        $penyakitTier1 = $grouped->get('penyakit')->firstWhere('tier', 1);
        $penyakitTier5 = $grouped->get('penyakit')->firstWhere('tier', 5);

        $this->assertSame('#064B50', $popTier1['color_hex']);
        $this->assertSame('Sangat Rendah', $popTier1['label']);
        $this->assertSame('#75E6C5', $popTier5['color_hex']);
        $this->assertSame('Sangat Tinggi', $popTier5['label']);
        $this->assertSame('#20B88A', $penyakitTier1['color_hex']);
        $this->assertSame('Terkendali / Bebas', $penyakitTier1['label']);
        $this->assertSame('#DC625F', $penyakitTier5['color_hex']);
        $this->assertSame('Wabah / Bahaya', $penyakitTier5['label']);
    }

    /**
     * Scenario 1b: DinasAnalyticsService::getActiveThematicIntervals falls back when DB rows are disabled/empty
     * and merges missing categories from defaults when only populasi has active DB rows.
     */
    public function test_get_active_thematic_intervals_falls_back_when_disabled_and_merges_missing_categories(): void
    {
        $analytics = app(DinasAnalyticsService::class);

        // 1. All DB rows disabled (is_active = false) -> full 5-tier Forest Intelligence fallback
        ThematicInterval::query()->update(['is_active' => false]);
        Cache::forget('gis_thematic_intervals');

        $fallbackAll = $analytics->getActiveThematicIntervals();
        $this->assertCount(20, $fallbackAll);
        $fallbackGrouped = collect($fallbackAll)->groupBy('kategori');
        foreach (['populasi', 'produksi', 'penyakit', 'fasilitas'] as $kategori) {
            $this->assertCount(5, $fallbackGrouped->get($kategori));
        }
        $this->assertSame('#064B50', $fallbackGrouped->get('populasi')->firstWhere('tier', 1)['color_hex']);

        // 2. Only populasi has active DB rows -> custom populasi + default produksi/penyakit/fasilitas
        ThematicInterval::query()->where('kategori', 'populasi')->delete();
        $customPop = [
            ['tier' => 1, 'label' => 'Pop Custom T1', 'min_value' => 0, 'max_value' => 99, 'color_hex' => '#101010'],
            ['tier' => 2, 'label' => 'Pop Custom T2', 'min_value' => 100, 'max_value' => 299, 'color_hex' => '#202020'],
            ['tier' => 3, 'label' => 'Pop Custom T3', 'min_value' => 300, 'max_value' => 599, 'color_hex' => '#303030'],
            ['tier' => 4, 'label' => 'Pop Custom T4', 'min_value' => 600, 'max_value' => 999, 'color_hex' => '#404040'],
            ['tier' => 5, 'label' => 'Pop Custom T5', 'min_value' => 1000, 'max_value' => null, 'color_hex' => '#505050'],
        ];
        foreach ($customPop as $row) {
            ThematicInterval::create([
                'kategori' => 'populasi',
                'tier' => $row['tier'],
                'label' => $row['label'],
                'min_value' => $row['min_value'],
                'max_value' => $row['max_value'],
                'color_hex' => $row['color_hex'],
                'satuan' => 'ekor',
                'calculation_mode' => 'manual',
                'is_active' => true,
            ]);
        }

        Cache::forget('gis_thematic_intervals');
        $merged = $analytics->getActiveThematicIntervals();
        $this->assertCount(20, $merged);

        $mergedGrouped = collect($merged)->groupBy('kategori');
        $popTiers = $mergedGrouped->get('populasi')->sortBy('tier')->values();
        $this->assertSame('Pop Custom T1', $popTiers[0]['label']);
        $this->assertSame('#101010', $popTiers[0]['color_hex']);
        $this->assertSame('Pop Custom T5', $popTiers[4]['label']);
        $this->assertSame('#505050', $popTiers[4]['color_hex']);

        // Missing categories come from Forest Intelligence defaults
        foreach (['produksi', 'penyakit', 'fasilitas'] as $missingKat) {
            $this->assertCount(5, $mergedGrouped->get($missingKat));
        }
        $this->assertSame('#064B50', $mergedGrouped->get('produksi')->firstWhere('tier', 1)['color_hex']);
        $this->assertSame('#20B88A', $mergedGrouped->get('penyakit')->firstWhere('tier', 1)['color_hex']);
        $this->assertSame('#75E6C5', $mergedGrouped->get('fasilitas')->firstWhere('tier', 5)['color_hex']);

        // Single category filter returns only active populasi rows
        $onlyPop = $analytics->getActiveThematicIntervals('populasi');
        $this->assertCount(5, $onlyPop);
        $this->assertSame(['populasi'], collect($onlyPop)->pluck('kategori')->unique()->values()->all());
    }

    /**
     * Scenario 1c: DinasAnalyticsService::calculateChoroplethIntervals classifies kecamatans using active DB thematic_intervals.
     */
    public function test_calculate_choropleth_intervals_classifies_using_active_db_thematic_intervals(): void
    {
        $tahun = 2035;
        $triwulan = 1;

        PopulasiTernak::query()->where('tahun', $tahun)->where('triwulan', $triwulan)->delete();

        $sapiPotong = Komoditas::query()->where('kode', 'SAPI_POTONG')->firstOrFail();

        $kecLow = Kecamatan::query()->whereRaw('LOWER(nama_kecamatan) = ?', ['cilongok'])->firstOrFail();
        $kecMid = Kecamatan::query()->whereRaw('LOWER(nama_kecamatan) = ?', ['wangon'])->firstOrFail();
        $kecHigh = Kecamatan::query()->whereRaw('LOWER(nama_kecamatan) = ?', ['baturraden'])->firstOrFail();

        $desaMid = Desa::query()->where('kecamatan_id', $kecMid->id)->orderBy('id')->firstOrFail();
        $desaHigh = Desa::query()->where('kecamatan_id', $kecHigh->id)->orderBy('id')->firstOrFail();

        // kecLow stays at 0; kecMid = 120 (tier 2); kecHigh = 1500 (tier 5)
        PopulasiTernak::create([
            'desa_id' => $desaMid->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'jumlah_jantan' => 50,
            'jumlah_betina' => 70,
        ]);

        PopulasiTernak::create([
            'desa_id' => $desaHigh->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'jumlah_jantan' => 600,
            'jumlah_betina' => 900,
        ]);

        ThematicInterval::query()->where('kategori', 'populasi')->delete();
        $customTiers = [
            ['tier' => 1, 'label' => 'Kepadatan Sangat Jarang', 'min_value' => 0, 'max_value' => 49, 'color_hex' => '#111111'],
            ['tier' => 2, 'label' => 'Kepadatan Jarang', 'min_value' => 50, 'max_value' => 199, 'color_hex' => '#222222'],
            ['tier' => 3, 'label' => 'Kepadatan Moderat', 'min_value' => 200, 'max_value' => 499, 'color_hex' => '#333333'],
            ['tier' => 4, 'label' => 'Kepadatan Padat', 'min_value' => 500, 'max_value' => 999, 'color_hex' => '#444444'],
            ['tier' => 5, 'label' => 'Kepadatan Ekstrem', 'min_value' => 1000, 'max_value' => null, 'color_hex' => '#555555'],
        ];
        foreach ($customTiers as $tier) {
            ThematicInterval::create([
                'kategori' => 'populasi',
                'tier' => $tier['tier'],
                'label' => $tier['label'],
                'min_value' => $tier['min_value'],
                'max_value' => $tier['max_value'],
                'color_hex' => $tier['color_hex'],
                'satuan' => 'ekor',
                'calculation_mode' => 'manual',
                'is_active' => true,
            ]);
        }

        // Inactive tier 6 must be ignored
        ThematicInterval::create([
            'kategori' => 'populasi',
            'tier' => 6,
            'label' => 'Nonaktif Tier',
            'min_value' => 1000,
            'max_value' => null,
            'color_hex' => '#999999',
            'satuan' => 'ekor',
            'calculation_mode' => 'manual',
            'is_active' => false,
        ]);

        Cache::forget('gis_thematic_intervals');

        $result = app(DinasAnalyticsService::class)->calculateChoroplethIntervals($tahun, $triwulan, 'SAPI_POTONG');

        $this->assertSame([49.0, 199.0, 499.0, 999.0], $result['intervals']);
        $this->assertSame('Kepadatan Sangat Jarang', $result['legend'][1]['label']);
        $this->assertSame('#111111', $result['legend'][1]['hex']);
        $this->assertSame('Kepadatan Ekstrem', $result['legend'][5]['label']);
        $this->assertSame('#555555', $result['legend'][5]['hex']);
        $this->assertArrayNotHasKey(6, $result['legend']);

        $byKec = collect($result['data'])->keyBy('kecamatan_id');
        $this->assertSame(1, $byKec->get($kecLow->id)['class_tier']);
        $this->assertSame('#111111', $byKec->get($kecLow->id)['color_hex']);
        $this->assertSame('Kepadatan Sangat Jarang', $byKec->get($kecLow->id)['label']);

        $this->assertSame(2, $byKec->get($kecMid->id)['class_tier']);
        $this->assertSame(120, $byKec->get($kecMid->id)['nilai']);
        $this->assertSame('#222222', $byKec->get($kecMid->id)['color_hex']);
        $this->assertSame('Kepadatan Jarang', $byKec->get($kecMid->id)['label']);

        $this->assertSame(5, $byKec->get($kecHigh->id)['class_tier']);
        $this->assertSame(1500, $byKec->get($kecHigh->id)['nilai']);
        $this->assertSame('#555555', $byKec->get($kecHigh->id)['color_hex']);
        $this->assertSame('Kepadatan Ekstrem', $byKec->get($kecHigh->id)['label']);
    }

    /**
     * Scenario 2: updateConversionFactors and clearGranularCache('dinas'|'gis'|'query'|'zoning')
     * invalidate domain caches while keeping unrelated sentinel keys intact.
     */
    public function test_update_conversion_factors_and_granular_cache_clear_invalidate_domain_caches_while_preserving_sentinel(): void
    {
        $superadmin = $this->createSuperadmin();

        $domainKeys = [
            'public_peta_kualitatif_v1',
            'gis_thematic_intervals',
            'gis_geojson_banyumas',
            'gis_summary',
            'dinas_analytics_summary',
            'dinas_carrying_capacity_summary',
            'carrying_capacity_factors',
            'dinas_dashboard_payload_v2_2026_all_ALL',
            'dinas_dashboard_payload_v2_2026_1_SAPI_POTONG',
        ];
        $sentinelKey = 'unrelated_sentinel_paket1_key';

        $seedCaches = static function () use ($domainKeys, $sentinelKey): void {
            foreach ($domainKeys as $key) {
                Cache::put($key, ['seeded' => true], 300);
            }
            Cache::put($sentinelKey, ['keep' => 'intact'], 300);
        };

        // 1. updateConversionFactors invalidates domain caches without flushing sentinel
        $seedCaches();
        $convResponse = $this->actingAs($superadmin)->putJson('/admin/api/governance/conversion-factors', [
            'conversion_st_sapi' => 1.15,
            'conversion_st_kambing' => 0.18,
            'conversion_st_unggas' => 0.02,
            'hmt_multiplier' => 7.5,
        ]);

        $convResponse->assertOk()->assertJsonPath('status', 'success');

        foreach ($domainKeys as $key) {
            $this->assertFalse(Cache::has($key), "updateConversionFactors must invalidate cache key [{$key}].");
        }
        $this->assertTrue(Cache::has($sentinelKey), 'updateConversionFactors must keep unrelated sentinel cache intact.');

        // 2. clearGranularCache for each target in ['dinas', 'gis', 'query', 'zoning']
        foreach (['dinas', 'gis', 'query', 'zoning'] as $target) {
            $seedCaches();

            $clearResponse = $this->actingAs($superadmin)->postJson('/admin/api/governance/cache/clear', [
                'target' => $target,
            ]);

            $clearResponse->assertOk()->assertJsonPath('status', 'success');

            $this->assertFalse(Cache::has('public_peta_kualitatif_v1'), "Target [{$target}] must clear public_peta_kualitatif_v1.");
            $this->assertFalse(Cache::has('gis_thematic_intervals'), "Target [{$target}] must clear gis_thematic_intervals.");
            $this->assertFalse(Cache::has('dinas_dashboard_payload_v2_2026_all_ALL'), "Target [{$target}] must clear dinas_dashboard_payload_v2_2026_all_ALL.");
            $this->assertFalse(Cache::has('dinas_dashboard_payload_v2_2026_1_SAPI_POTONG'), "Target [{$target}] must clear dinas_dashboard_payload_v2_2026_1_SAPI_POTONG.");
            $this->assertTrue(Cache::has($sentinelKey), "Target [{$target}] must preserve unrelated sentinel key.");
        }

        // 3. Invalid target rejected with 422
        $this->actingAs($superadmin)
            ->postJson('/admin/api/governance/cache/clear', ['target' => 'invalid_target'])
            ->assertStatus(422);
    }

    /**
     * Scenario 3: CarryingCapacityService::getPolicyFactors reflects live settings and calculateKecamatan honors explicit luas_hmt_ha = 0.0.
     */
    public function test_carrying_capacity_service_reflects_live_policy_factors_and_honors_explicit_zero_luas_hmt_ha(): void
    {
        $superadmin = $this->createSuperadmin();
        $tahun = 2035;
        $triwulan = 1;

        $this->actingAs($superadmin)->putJson('/admin/api/governance/conversion-factors', [
            'conversion_st_sapi' => 1.35,
            'conversion_st_kambing' => 0.22,
            'conversion_st_unggas' => 0.015,
            'hmt_multiplier' => 8.5,
        ])->assertOk();

        $ccService = app(CarryingCapacityService::class);
        $factors = $ccService->getPolicyFactors();

        $this->assertSame(1.35, $factors['sapi']);
        $this->assertSame(0.22, $factors['kambing_domba']);
        $this->assertSame(0.015, $factors['unggas']);
        $this->assertSame(8.5, $factors['hmt_multiplier']);

        $kecamatan = Kecamatan::query()->whereHas('desa')->orderBy('id')->firstOrFail();
        $desa = Desa::query()->where('kecamatan_id', $kecamatan->id)->orderBy('id')->firstOrFail();

        $desaIds = Desa::query()->where('kecamatan_id', $kecamatan->id)->pluck('id')->all();
        PopulasiTernak::query()
            ->whereIn('desa_id', $desaIds)
            ->where('tahun', $tahun)
            ->where('triwulan', $triwulan)
            ->delete();

        $sapiPotong = Komoditas::query()->where('kode', 'SAPI_POTONG')->firstOrFail();
        $kambingPerah = Komoditas::query()->where('kode', 'KAMBING_PERAH')->firstOrFail();
        $ayamTelur = Komoditas::query()->where('kode', 'AYAM_TELUR')->firstOrFail();

        // 10 * 1.35 + 50 * 0.22 + 100 * 0.015 = 13.5 + 11.0 + 1.5 = 26.0 ST
        PopulasiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'jumlah_jantan' => 4,
            'jumlah_betina' => 6,
        ]);
        PopulasiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $kambingPerah->id,
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'jumlah_jantan' => 10,
            'jumlah_betina' => 40,
        ]);
        PopulasiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $ayamTelur->id,
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'jumlah_jantan' => 20,
            'jumlah_betina' => 80,
        ]);

        // Explicit luas_hmt_ha = 0.0 must yield 0.0 capacity (not 100.0 fallback)
        DB::table('kecamatan')->where('id', $kecamatan->id)->update(['luas_hmt_ha' => 0.00]);

        $zeroResult = $ccService->calculateKecamatan((int) $kecamatan->id, $tahun, $triwulan);
        $this->assertSame(0.0, $zeroResult['luas_hmt_ha']);
        $this->assertSame(0.0, $zeroResult['kapasitas_tampung_st']);
        $this->assertSame(26.0, $zeroResult['total_st']);
        $this->assertSame(0.0, $zeroResult['indeks']);
        $this->assertSame('DEFISIT', $zeroResult['status']);

        // Positive luas_hmt_ha = 10.0 uses live hmt_multiplier = 8.5 -> 85.0 ST capacity
        DB::table('kecamatan')->where('id', $kecamatan->id)->update(['luas_hmt_ha' => 10.00]);

        $positiveResult = $ccService->calculateKecamatan((int) $kecamatan->id, $tahun, $triwulan);
        $this->assertSame(10.0, $positiveResult['luas_hmt_ha']);
        $this->assertSame(85.0, $positiveResult['kapasitas_tampung_st']);
        $this->assertSame(26.0, $positiveResult['total_st']);
        $this->assertSame(3.27, $positiveResult['indeks']);
        $this->assertSame('SURPLUS', $positiveResult['status']);

        // Non-existent kecamatan falls back to 100.0 ha
        $missingResult = $ccService->calculateKecamatan(999999, $tahun, $triwulan);
        $this->assertSame(100.0, $missingResult['luas_hmt_ha']);
        $this->assertSame(850.0, $missingResult['kapasitas_tampung_st']);
    }

    /**
     * Scenario 4: DinasDashboardController::index (total_rph_aktif) and DinasAnalyticsService::getSummaryMetrics
     * count ONLY active RPH rows, excluding Puskeswan and Pasar Hewan.
     */
    public function test_dinas_dashboard_and_analytics_count_only_active_rph_facilities(): void
    {
        $superadmin = $this->createSuperadmin();
        $kecamatan = Kecamatan::query()->orderBy('id')->firstOrFail();
        $tahun = 2035;
        $triwulan = 1;

        DinasAnalyticsService::invalidateDashboardCaches($tahun);
        $analytics = app(DinasAnalyticsService::class);

        $baselineSummary = $analytics->getSummaryMetrics($tahun, $triwulan);
        $baselineRphCount = (int) $baselineSummary['kpi']['fasilitas_rph']['total_aktif'];
        $baselineRphCapacity = (int) $baselineSummary['kpi']['fasilitas_rph']['kapasitas_harian_ekor'];

        $baselineInertia = $this->actingAs($superadmin)
            ->get("/dinas/dashboard?tahun={$tahun}&triwulan={$triwulan}&komoditas=ALL");
        $baselineInertia->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dinas/Dashboard', false)
                ->where('kpiCards.total_rph_aktif', $baselineRphCount)
            );

        // Insert Puskeswan (Aktif), Pasar Hewan (Aktif), RPH (Tidak Aktif), and 1 RPH (Aktif)
        $facilitiesToCreate = [
            [
                'nama_rph' => 'Puskeswan Exclude Uji '.uniqid(),
                'tipe_fasilitas' => 'Puskeswan',
                'status_operasional' => 'Aktif',
                'kapasitas_potong_ekor_hari' => 50,
            ],
            [
                'nama_rph' => 'Pasar Hewan Exclude Uji '.uniqid(),
                'tipe_fasilitas' => 'Pasar Hewan',
                'status_operasional' => 'Aktif',
                'kapasitas_potong_ekor_hari' => 50,
            ],
            [
                'nama_rph' => 'RPH Nonaktif Exclude Uji '.uniqid(),
                'tipe_fasilitas' => 'RPH',
                'status_operasional' => 'Tidak Aktif',
                'kapasitas_potong_ekor_hari' => 40,
            ],
            [
                'nama_rph' => 'RPH Aktif Include Uji '.uniqid(),
                'tipe_fasilitas' => 'RPH',
                'status_operasional' => 'Aktif',
                'kapasitas_potong_ekor_hari' => 25,
            ],
        ];

        foreach ($facilitiesToCreate as $item) {
            $this->actingAs($superadmin)->postJson('/admin/api/facilities', [
                'kecamatan_id' => $kecamatan->id,
                'nama_rph' => $item['nama_rph'],
                'alamat_lengkap' => 'Jl. Pengujian Fasilitas No. 1, Banyumas',
                'tipe_fasilitas' => $item['tipe_fasilitas'],
                'status_operasional' => $item['status_operasional'],
                'kapasitas_potong_ekor_hari' => $item['kapasitas_potong_ekor_hari'],
                'lat' => -7.4241,
                'lng' => 109.2302,
            ])->assertCreated();
        }

        DinasAnalyticsService::invalidateDashboardCaches($tahun);

        $updatedSummary = $analytics->getSummaryMetrics($tahun, $triwulan);
        $this->assertSame($baselineRphCount + 1, (int) $updatedSummary['kpi']['fasilitas_rph']['total_aktif']);
        $this->assertSame($baselineRphCapacity + 25, (int) $updatedSummary['kpi']['fasilitas_rph']['kapasitas_harian_ekor']);

        $updatedInertia = $this->actingAs($superadmin)
            ->get("/dinas/dashboard?tahun={$tahun}&triwulan={$triwulan}&komoditas=ALL");
        $updatedInertia->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dinas/Dashboard', false)
                ->where('kpiCards.total_rph_aktif', $baselineRphCount + 1)
            );
    }

    /**
     * Scenario 5: Internal\DinasDashboardController::getPetaKabupaten (?include_desa=1) returns complete
     * species/sex population, per-species production, HMT/area/timestamp, separate facility counts,
     * metadata (with SystemGovernanceService EWS overrides, kpi_growth, surveilans_antraks), and 331 desa.
     */
    public function test_internal_peta_kabupaten_with_include_desa_returns_complete_payload_and_331_desa(): void
    {
        $superadmin = $this->createSuperadmin();
        $tahun = 2035;
        $prevTahun = 2034;
        $triwulan = 1;

        $cilongok = Kecamatan::query()->whereRaw('LOWER(nama_kecamatan) = ?', ['cilongok'])->firstOrFail();
        $desa = Desa::query()->where('kecamatan_id', $cilongok->id)->orderBy('id')->firstOrFail();
        $totalDesaCount = Desa::query()->count();
        $this->assertSame(331, $totalDesaCount);

        // Clean isolated test years across kabupaten for deterministic kpi_growth & EWS evaluation
        PopulasiTernak::query()->whereIn('tahun', [$prevTahun, $tahun])->where('triwulan', $triwulan)->delete();
        ProduksiTernak::query()->whereIn('tahun', [$prevTahun, $tahun])->where('triwulan', $triwulan)->delete();
        KasusPenyakit::query()->whereIn('tahun', [$prevTahun, $tahun])->where('triwulan', $triwulan)->delete();
        DB::table('zona_snapshot_kecamatan')->whereIn('tahun', [$prevTahun, $tahun])->where('triwulan', $triwulan)->delete();

        $baselineResp = $this->actingAs($superadmin)
            ->getJson("/api/v1/internal/peta/kabupaten?tahun={$tahun}&triwulan={$triwulan}&komoditas=ALL")
            ->assertOk();
        $baselineProps = collect($baselineResp->json('features'))->firstWhere('id', $cilongok->id)['properties'];
        $basePoskeswan = (int) $baselineProps['poskeswan'];
        $baseRph = (int) $baselineProps['rph'];
        $basePasarHewan = (int) $baselineProps['pasar_hewan'];

        // Update HMT, area, and timestamp on Cilongok
        $now = now();
        DB::table('kecamatan')->where('id', $cilongok->id)->update([
            'luas_hmt_ha' => 321.45,
            'luas_wilayah_km2' => 105.67,
            'updated_at' => $now,
        ]);

        // Add 1 Puskeswan, 1 RPH, 1 Pasar Hewan to Cilongok
        foreach (['Puskeswan', 'RPH', 'Pasar Hewan'] as $tipe) {
            $this->actingAs($superadmin)->postJson('/admin/api/facilities', [
                'kecamatan_id' => $cilongok->id,
                'nama_rph' => "{$tipe} Cilongok Uji ".uniqid(),
                'alamat_lengkap' => 'Jl. Cilongok Raya No. 10',
                'tipe_fasilitas' => $tipe,
                'status_operasional' => 'Aktif',
                'kapasitas_potong_ekor_hari' => 10,
                'lat' => -7.4100,
                'lng' => 109.1400,
            ])->assertCreated();
        }

        $komoditas = Komoditas::query()
            ->whereIn('kode', ['SAPI_POTONG', 'SAPI_PERAH', 'KAMBING', 'KAMBING_PERAH', 'DOMBA', 'AYAM_POTONG', 'AYAM_TELUR'])
            ->get()
            ->keyBy('kode');

        $dagingKat = KategoriProduksi::query()->whereRaw("LOWER(nama) = 'daging'")->firstOrFail();
        $susuKat = KategoriProduksi::query()->whereRaw("LOWER(nama) = 'susu'")->firstOrFail();
        $telurKat = KategoriProduksi::query()->whereRaw("LOWER(nama) = 'telur'")->firstOrFail();
        $pmk = Penyakit::query()->where('kode', 'PMK')->firstOrFail();

        // Seed previous year (2034 TW1) baseline for YoY kpi_growth: pop=100, prod=200.0
        PopulasiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $komoditas['SAPI_POTONG']->id,
            'tahun' => $prevTahun,
            'triwulan' => $triwulan,
            'jumlah_jantan' => 40,
            'jumlah_betina' => 60,
        ]);
        ProduksiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $komoditas['SAPI_POTONG']->id,
            'kategori_produksi_id' => $dagingKat->id,
            'tahun' => $prevTahun,
            'triwulan' => $triwulan,
            'jumlah_produksi' => 200.00,
        ]);

        // Seed target year (2035 TW1) population: SAPI_POTONG (15+25=40) + KAMBING_PERAH (12+18=30) => jantan=27, betina=43, total=70
        PopulasiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $komoditas['SAPI_POTONG']->id,
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'jumlah_jantan' => 15,
            'jumlah_betina' => 25,
        ]);
        PopulasiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $komoditas['KAMBING_PERAH']->id,
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'jumlah_jantan' => 12,
            'jumlah_betina' => 18,
        ]);

        // Seed all 8 per-species production metrics (2035 TW1)
        $productionRows = [
            ['SAPI_POTONG', $dagingKat->id, 110.25],
            ['SAPI_PERAH', $dagingKat->id, 40.50],    // daging_sapi = 150.75
            ['KAMBING', $dagingKat->id, 25.10],
            ['KAMBING_PERAH', $dagingKat->id, 14.90], // daging_kambing = 40.00
            ['DOMBA', $dagingKat->id, 33.33],         // daging_domba = 33.33
            ['AYAM_POTONG', $dagingKat->id, 80.20],
            ['AYAM_TELUR', $dagingKat->id, 19.80],    // daging_ayam = 100.00
            ['SAPI_PERAH', $susuKat->id, 555.55],     // susu_sapi = 555.55
            ['KAMBING', $susuKat->id, 20.00],
            ['KAMBING_PERAH', $susuKat->id, 35.25],   // susu_kambing = 55.25
            ['DOMBA', $susuKat->id, 12.40],           // susu_domba = 12.40
            ['AYAM_TELUR', $telurKat->id, 1250.50],   // telur_ayam = 1250.50
        ];
        foreach ($productionRows as [$kode, $katId, $jumlah]) {
            ProduksiTernak::create([
                'desa_id' => $desa->id,
                'komoditas_id' => $komoditas[$kode]->id,
                'kategori_produksi_id' => $katId,
                'tahun' => $tahun,
                'triwulan' => $triwulan,
                'jumlah_produksi' => $jumlah,
            ]);
        }

        // Override EWS thresholds & conversion factors via SystemGovernanceService
        $governance = app(SystemGovernanceService::class);
        $governance->set('policy.ews_kuning_min', 3, 'integer', $superadmin->id);
        $governance->set('policy.ews_kuning_maks', 9, 'integer', $superadmin->id);
        $governance->set('policy.ews_merah_min', 12, 'integer', $superadmin->id);
        $this->actingAs($superadmin)->putJson('/admin/api/governance/conversion-factors', [
            'conversion_st_sapi' => 1.2,
            'conversion_st_kambing' => 0.16,
            'conversion_st_unggas' => 0.012,
            'hmt_multiplier' => 7.0,
        ])->assertOk();

        // Active PMK case = 5 -> falls inside KUNING (3..9) under override (whereas default 6+ would be close/different)
        KasusPenyakit::create([
            'desa_id' => $desa->id,
            'penyakit_id' => $pmk->id,
            'komoditas_id' => $komoditas['SAPI_POTONG']->id,
            'tanggal_laporan' => '2035-02-10',
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'kasus_suspek' => 3,
            'kasus_positif' => 2,
            'kasus_sembuh' => 0,
            'kasus_mati' => 0,
            'potong_bersyarat' => 0,
        ]);

        $response = $this->actingAs($superadmin)
            ->getJson("/api/v1/internal/peta/kabupaten?include_desa=1&tahun={$tahun}&triwulan={$triwulan}&komoditas=ALL");

        $response->assertOk()
            ->assertJsonPath('type', 'FeatureCollection')
            ->assertJsonPath('metadata.total_kecamatan', 27)
            ->assertJsonPath('metadata.include_desa', true)
            ->assertJsonPath('metadata.total_desa', 331)
            ->assertJsonPath('metadata.ews_thresholds.ambang_kuning_min', 3)
            ->assertJsonPath('metadata.ews_thresholds.ambang_kuning_maks', 9)
            ->assertJsonPath('metadata.ews_thresholds.ambang_merah_min', 12)
            ->assertJsonPath('metadata.conversion_factors.sapi', 1.2)
            ->assertJsonPath('metadata.conversion_factors.hmt_multiplier', 7)
            ->assertJsonPath('metadata.surveilans_antraks', 'Bebas Antraks');

        $metadata = $response->json('metadata');
        $this->assertCount(20, $metadata['thematic_intervals']);
        $this->assertSame(-30.0, (float) $metadata['kpi_growth']['populasi']);
        $this->assertSame(998.9, (float) $metadata['kpi_growth']['produksi']);

        $features = $response->json('features');
        $this->assertCount(27, $features);

        $cilongokFeature = collect($features)->firstWhere('id', $cilongok->id);
        $this->assertNotNull($cilongokFeature);
        $props = $cilongokFeature['properties'];

        $this->assertSame(30, $props['populasi']['kambing_perah']);
        $this->assertSame(27, $props['populasi']['jantan']);
        $this->assertSame(43, $props['populasi']['betina']);
        $this->assertSame(70, $props['populasi']['total']);

        $this->assertSame(150.75, (float) $props['produksi']['daging_sapi']);
        $this->assertSame(40.0, (float) $props['produksi']['daging_kambing']);
        $this->assertSame(33.33, (float) $props['produksi']['daging_domba']);
        $this->assertSame(100.0, (float) $props['produksi']['daging_ayam']);
        $this->assertSame(555.55, (float) $props['produksi']['susu_sapi']);
        $this->assertSame(55.25, (float) $props['produksi']['susu_kambing']);
        $this->assertSame(12.4, (float) $props['produksi']['susu_domba']);
        $this->assertSame(1250.5, (float) $props['produksi']['telur_ayam']);
        $this->assertSame(324.08, (float) $props['produksi']['daging_kg']);
        $this->assertSame(623.2, (float) $props['produksi']['susu_liter']);
        $this->assertSame(1250.5, (float) $props['produksi']['telur_butir']);

        $this->assertSame(321.45, (float) $props['luas_hmt_ha']);
        $this->assertSame(105.67, (float) $props['luas_wilayah_km2']);
        $this->assertNotEmpty($props['last_updated']);
        $this->assertSame($basePoskeswan + 1, $props['poskeswan']);
        $this->assertSame($baseRph + 1, $props['rph']);
        $this->assertSame($basePasarHewan + 1, $props['pasar_hewan']);
        $this->assertSame('KUNING', $props['status_zonasi_ews']);

        $desaPayload = $response->json('desa');
        $this->assertCount(331, $desaPayload);
        $desaEntry = collect($desaPayload)->firstWhere('id', $desa->id);
        $this->assertNotNull($desaEntry);
        $this->assertSame(30, $desaEntry['populasi']['kambing_perah']);
        $this->assertSame(27, $desaEntry['populasi']['jantan']);
        $this->assertSame(43, $desaEntry['populasi']['betina']);
        $this->assertSame(70, $desaEntry['populasi']['total']);
        $this->assertSame(324.08, (float) $desaEntry['produksi']['daging_kg']);
        $this->assertSame('KUNING', $desaEntry['status_zonasi_ews']);

        // Verify surveilans_antraks turns into Waspada Antraks when active Antraks cases exist
        $antraks = Penyakit::query()->firstOrCreate(
            ['kode' => 'ANTRAKS'],
            [
                'nama' => 'Antraks',
                'nama_latin' => 'Bacillus anthracis',
                'tingkat_bahaya' => 'Sangat Tinggi',
                'fcode' => 'CA0010',
            ]
        );
        KasusPenyakit::create([
            'desa_id' => $desa->id,
            'penyakit_id' => $antraks->id,
            'komoditas_id' => $komoditas['SAPI_POTONG']->id,
            'tanggal_laporan' => '2035-02-12',
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'kasus_suspek' => 1,
            'kasus_positif' => 2,
            'kasus_sembuh' => 0,
            'kasus_mati' => 0,
            'potong_bersyarat' => 0,
        ]);

        $antraksResponse = $this->actingAs($superadmin)
            ->getJson("/api/v1/internal/peta/kabupaten?tahun={$tahun}&triwulan={$triwulan}&komoditas=ALL")
            ->assertOk();
        $antraksResponse->assertJsonPath('metadata.surveilans_antraks', 'Waspada Antraks (3 Kasus)');
    }

    /**
     * Scenario 6: GET /api/v1/public/zonasi stays <= 3 queries, and GET /api/v1/public/peta-kualitatif
     * returns qualitative-only 27 kecamatans + 331 desa with ZERO raw quantitative or PII leakage.
     */
    public function test_public_zonasi_query_budget_and_peta_kualitatif_zero_data_leakage_contract(): void
    {
        $tahun = 2035;
        $triwulan = 4;

        $cilongok = Kecamatan::query()->whereRaw('LOWER(nama_kecamatan) = ?', ['cilongok'])->firstOrFail();
        $desa = Desa::query()->where('kecamatan_id', $cilongok->id)->orderBy('id')->firstOrFail();

        PopulasiTernak::query()->where('tahun', $tahun)->delete();
        ProduksiTernak::query()->where('tahun', $tahun)->delete();
        KasusPenyakit::query()->where('tahun', $tahun)->delete();
        DB::table('zona_snapshot_kecamatan')->where('tahun', $tahun)->delete();

        $sapiPotong = Komoditas::query()->where('kode', 'SAPI_POTONG')->firstOrFail();
        $kambing = Komoditas::query()->where('kode', 'KAMBING')->firstOrFail();
        $ayamTelur = Komoditas::query()->where('kode', 'AYAM_TELUR')->firstOrFail();
        $dagingKat = KategoriProduksi::query()->whereRaw("LOWER(nama) = 'daging'")->firstOrFail();
        $pmk = Penyakit::query()->where('kode', 'PMK')->firstOrFail();

        // Seed distinctive sentinel values that must NEVER appear raw in public qualitative payload
        DB::table('kecamatan')->where('id', $cilongok->id)->update(['luas_hmt_ha' => 456.79]);

        PopulasiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'jumlah_jantan' => 3331,
            'jumlah_betina' => 4560, // total = 7891
        ]);
        PopulasiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $kambing->id,
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'jumlah_jantan' => 111,
            'jumlah_betina' => 222,
        ]);
        PopulasiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $ayamTelur->id,
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'jumlah_jantan' => 444,
            'jumlah_betina' => 555,
        ]);
        ProduksiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $sapiPotong->id,
            'kategori_produksi_id' => $dagingKat->id,
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'jumlah_produksi' => 9123.47,
        ]);
        KasusPenyakit::create([
            'desa_id' => $desa->id,
            'penyakit_id' => $pmk->id,
            'komoditas_id' => $sapiPotong->id,
            'tanggal_laporan' => '2035-11-15',
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'kasus_suspek' => 19,
            'kasus_positif' => 17,
            'kasus_sembuh' => 0,
            'kasus_mati' => 0,
            'potong_bersyarat' => 0,
        ]);

        // Seed facility with PII fields to prove zero leakage into public peta-kualitatif/zonasi
        $superadmin = $this->createSuperadmin();
        $this->actingAs($superadmin)->postJson('/admin/api/facilities', [
            'kecamatan_id' => $cilongok->id,
            'nama_rph' => 'Puskeswan PII Guard '.uniqid(),
            'alamat_lengkap' => 'Jl. Pengamanan Data Publik No. 9',
            'tipe_fasilitas' => 'Puskeswan',
            'status_operasional' => 'Aktif',
            'penanggung_jawab' => 'drh. Rahasia Leakage Test',
            'nomor_kontak' => '081299887755',
            'lat' => -7.4100,
            'lng' => 109.1400,
        ])->assertCreated();

        Cache::forget('public_peta_kualitatif_v1');

        // 1. Public /zonasi stays <= 3 SQL queries
        $governance = app(SystemGovernanceService::class);
        $governance->isIpAllowed('127.0.0.1');
        $governance->isMaintenanceActive();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $zonasiResponse = $this->getJson('/api/v1/public/zonasi');
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $zonasiResponse->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');
        $this->assertCount(27, $zonasiResponse->json('features'));
        $this->assertLessThanOrEqual(3, $queryCount, "GET /api/v1/public/zonasi used {$queryCount} queries, exceeding budget of 3.");

        // 2. Public /peta-kualitatif structural & Zero Data Leakage checks
        $kualitatifResponse = $this->getJson('/api/v1/public/peta-kualitatif');
        $kualitatifResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('metadata.mode', 'qualitative_only');

        $payload = $kualitatifResponse->json();

        // 27 kecamatans with expected qualitative fields
        $this->assertCount(27, $payload['kecamatan']);
        $requiredTierKeys = [
            'populasi', 'sapi_potong', 'sapi_perah', 'kambing', 'kambing_perah', 'domba',
            'ayam_potong', 'ayam_telur', 'ayam_petelur', 'besar', 'kecil', 'unggas',
            'produksi', 'penyakit', 'fasilitas',
        ];
        foreach ($payload['kecamatan'] as $kecItem) {
            $this->assertArrayHasKey('qualitative_tiers', $kecItem);
            $this->assertArrayHasKey('category_tiers', $kecItem);
            $this->assertContains($kecItem['carrying_capacity_status'], ['Surplus', 'Seimbang', 'Defisit']);
            $this->assertContains($kecItem['status_zonasi_ews'], ['HIJAU', 'KUNING', 'MERAH']);

            foreach ($requiredTierKeys as $tierKey) {
                $this->assertArrayHasKey($tierKey, $kecItem['qualitative_tiers']);
                $this->assertIsInt($kecItem['qualitative_tiers'][$tierKey]);
                $this->assertGreaterThanOrEqual(0, $kecItem['qualitative_tiers'][$tierKey]);
                $this->assertLessThanOrEqual(5, $kecItem['qualitative_tiers'][$tierKey]);

                $this->assertArrayHasKey($tierKey, $kecItem['category_tiers']);
                $this->assertIsString($kecItem['category_tiers'][$tierKey]);
                $this->assertNotSame('', trim($kecItem['category_tiers'][$tierKey]));

                if ($kecItem['qualitative_tiers'][$tierKey] === 0) {
                    $this->assertContains($kecItem['category_tiers'][$tierKey], ['Menunggu verifikasi', 'Belum ada data']);
                }
            }
        }

        // 331 desa items with status_zonasi_ews & heatmap_weight
        $this->assertCount(331, $payload['desa']);
        foreach ($payload['desa'] as $desaItem) {
            $this->assertContains($desaItem['status_zonasi_ews'], ['HIJAU', 'KUNING', 'MERAH']);
            $this->assertIsNumeric($desaItem['heatmap_weight']);
            $this->assertGreaterThanOrEqual(0.0, (float) $desaItem['heatmap_weight']);
            $this->assertLessThanOrEqual(1.0, (float) $desaItem['heatmap_weight']);
        }

        // Numeric ews_thresholds + qualitative ews_zone_labels
        $this->assertIsInt($payload['ews_thresholds']['ambang_kuning_min']);
        $this->assertIsInt($payload['ews_thresholds']['ambang_kuning_maks']);
        $this->assertIsInt($payload['ews_thresholds']['ambang_merah_min']);
        $this->assertIsInt($payload['ews_thresholds']['jendela_hari_aktif']);
        foreach (['HIJAU', 'KUNING', 'MERAH'] as $zone) {
            $this->assertIsString($payload['ews_zone_labels'][$zone]['label']);
            $this->assertIsString($payload['ews_zone_labels'][$zone]['rule']);
        }

        // thematic_intervals: Zero Data Leakage omits numeric bounds for populasi while retaining them for other categories
        $this->assertNotEmpty($payload['thematic_intervals']);
        foreach ($payload['thematic_intervals'] as $interval) {
            $this->assertArrayHasKey('kategori', $interval);
            $this->assertArrayHasKey('satuan', $interval);
            $this->assertIsString($interval['satuan']);

            if ($interval['kategori'] === 'populasi') {
                $this->assertArrayNotHasKey('min_value', $interval);
                $this->assertArrayNotHasKey('max_value', $interval);
            } else {
                $this->assertArrayHasKey('min_value', $interval);
                $this->assertArrayHasKey('max_value', $interval);
                $this->assertIsNumeric($interval['min_value']);
            }
        }

        // Recursive Zero Data Leakage check across ENTIRE JSON tree
        $alwaysForbiddenKeys = [
            'total_ternak',
            'total_populasi',
            'kasus_pmk',
            'kasus_lsd',
            'total_kasus',
            'kasus_aktif',
            'daging_kg',
            'susu_liter',
            'telur_butir',
            'luas_hmt_ha',
            'jumlah_total',
            'jumlah_jantan',
            'jumlah_betina',
            'email',
            'password',
            'nomor_kontak',
            'penanggung_jawab',
        ];

        $this->assertNoForbiddenKeysRecursive($payload, $alwaysForbiddenKeys, '');
        $this->assertNoForbiddenKeysRecursive($zonasiResponse->json(), array_merge($alwaysForbiddenKeys, ['sapi_potong']), '');

        // Ensure raw quantitative numbers & PII values never appear anywhere in serialized response body
        $rawBody = (string) $kualitatifResponse->getContent();
        foreach (['7891', '9123.47', '456.79', '081299887755', 'drh. Rahasia Leakage Test'] as $sensitiveValue) {
            $this->assertStringNotContainsString($sensitiveValue, $rawBody, "Sensitive raw value [{$sensitiveValue}] leaked in /api/v1/public/peta-kualitatif.");
        }
    }

    /**
     * Scenario 7: GET /api/v1/public/peta-kualitatif respects ?tahun=...&triwulan=... filters.
     */
    public function test_public_peta_kualitatif_filters_by_tahun_and_triwulan(): void
    {
        $tahun = 2035;
        $kecamatans = Kecamatan::query()->orderBy('id')->limit(2)->get();
        $this->assertCount(2, $kecamatans);

        $desaTw4 = Desa::query()->where('kecamatan_id', $kecamatans[0]->id)->orderBy('id')->firstOrFail();
        $desaTw3 = Desa::query()->where('kecamatan_id', $kecamatans[1]->id)->orderBy('id')->firstOrFail();
        $sapiPotong = Komoditas::query()->where('kode', 'SAPI_POTONG')->firstOrFail();

        PopulasiTernak::query()->where('tahun', $tahun)->delete();

        $rowTw4 = PopulasiTernak::create([
            'desa_id' => $desaTw4->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => $tahun,
            'triwulan' => 4,
            'jumlah_jantan' => 120,
            'jumlah_betina' => 80,
        ]);
        AuditLog::catat('UPDATE', 'population_reviews', $rowTw4->id, null, [
            'status' => 'desa',
            'signature' => PopulationSnapshot::signature(DB::table('populasi_ternak')->find($rowTw4->id)),
        ]);

        $rowTw3 = PopulasiTernak::create([
            'desa_id' => $desaTw3->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => $tahun,
            'triwulan' => 3,
            'jumlah_jantan' => 60,
            'jumlah_betina' => 40,
        ]);
        AuditLog::catat('UPDATE', 'population_reviews', $rowTw3->id, null, [
            'status' => 'desa',
            'signature' => PopulationSnapshot::signature(DB::table('populasi_ternak')->find($rowTw3->id)),
        ]);

        Cache::flush();

        $tw4Response = $this->getJson("/api/v1/public/peta-kualitatif?tahun={$tahun}&triwulan=4")->assertOk();
        $tw4Response->assertJsonPath('metadata.tahun', $tahun)
            ->assertJsonPath('metadata.triwulan', 4);

        $tw4ByCode = collect($tw4Response->json('kecamatan'))->keyBy('kode_kecamatan');
        $this->assertGreaterThanOrEqual(1, $tw4ByCode[$kecamatans[0]->kode_kecamatan]['qualitative_tiers']['sapi_potong']);
        $this->assertSame([4], $tw4ByCode[$kecamatans[0]->kode_kecamatan]['source_quarters']['sapi_potong']);
        $this->assertSame(0, $tw4ByCode[$kecamatans[1]->kode_kecamatan]['qualitative_tiers']['sapi_potong']);
        $this->assertSame('Belum ada data', $tw4ByCode[$kecamatans[1]->kode_kecamatan]['category_tiers']['sapi_potong']);

        $tw3Response = $this->getJson("/api/v1/public/peta-kualitatif?tahun={$tahun}&triwulan=3")->assertOk();
        $tw3Response->assertJsonPath('metadata.tahun', $tahun)
            ->assertJsonPath('metadata.triwulan', 3);

        $tw3ByCode = collect($tw3Response->json('kecamatan'))->keyBy('kode_kecamatan');
        $this->assertGreaterThanOrEqual(1, $tw3ByCode[$kecamatans[1]->kode_kecamatan]['qualitative_tiers']['sapi_potong']);
        $this->assertSame([3], $tw3ByCode[$kecamatans[1]->kode_kecamatan]['source_quarters']['sapi_potong']);
        $this->assertSame(0, $tw3ByCode[$kecamatans[0]->kode_kecamatan]['qualitative_tiers']['sapi_potong']);
        $this->assertSame('Belum ada data', $tw3ByCode[$kecamatans[0]->kode_kecamatan]['category_tiers']['sapi_potong']);
    }

    /**
     * Recursively assert forbidden keys do not leak anywhere in JSON payload,
     * and verify sapi_potong only appears inside permitted qualitative maps.
     *
     * @param  array<mixed>  $node
     * @param  list<string>  $forbiddenKeys
     */
    private function assertNoForbiddenKeysRecursive(array $node, array $forbiddenKeys, string $path): void
    {
        foreach ($node as $key => $value) {
            $currentPath = $path === '' ? (string) $key : "{$path}.{$key}";

            if (is_string($key)) {
                $this->assertNotContains(
                    $key,
                    $forbiddenKeys,
                    "Forbidden raw/PII key [{$key}] leaked at JSON path [{$currentPath}]."
                );

                if ($key === 'sapi_potong') {
                    if (str_ends_with($path, 'qualitative_tiers') || str_ends_with($path, 'category_tiers')) {
                        // Permitted qualitative tier/label maps
                    } elseif (str_ends_with($path, 'population_classes')) {
                        $this->assertIsArray($value, "Key [sapi_potong] under [population_classes] must be an array at [{$currentPath}].");
                        $unexpectedKeys = array_values(array_diff(array_keys($value), ['tier', 'label', 'color_hex']));
                        $this->assertSame(
                            [],
                            $unexpectedKeys,
                            "Unexpected keys under [{$currentPath}]: ".implode(', ', $unexpectedKeys)
                        );
                    } elseif (str_ends_with($path, 'source_quarters')) {
                        $this->assertIsArray($value, "Key [sapi_potong] under [source_quarters] must be a list of quarter integers at [{$currentPath}].");
                        foreach ($value as $quarter) {
                            $this->assertIsInt($quarter, "Quarter value at [{$currentPath}] must be an integer.");
                            $this->assertGreaterThanOrEqual(1, $quarter, "Quarter value at [{$currentPath}] must be >= 1.");
                            $this->assertLessThanOrEqual(4, $quarter, "Quarter value at [{$currentPath}] must be <= 4.");
                        }
                    } elseif (str_ends_with($path, 'multi_quarter')) {
                        $this->assertIsBool($value, "Key [sapi_potong] under [multi_quarter] must be a boolean at [{$currentPath}].");
                    } else {
                        $this->fail("Key [sapi_potong] leaked outside permitted qualitative maps at [{$currentPath}].");
                    }
                }
            }

            if (is_array($value)) {
                $this->assertNoForbiddenKeysRecursive($value, $forbiddenKeys, $currentPath);
            }
        }
    }
}
