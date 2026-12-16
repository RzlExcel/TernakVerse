<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Desa;
use App\Models\KategoriProduksi;
use App\Models\Komoditas;
use App\Models\PopulasiTernak;
use App\Models\ProduksiTernak;
use App\Models\User;
use App\Services\DinasAnalyticsService;
use App\Services\ReportBuilderService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use ReflectionMethod;
use Tests\TestCase;

final class ProduksiAndTriwulanSyncTest extends TestCase
{
    use DatabaseTransactions;

    private function createSuperadmin(): User
    {
        return User::create([
            'name' => 'Superadmin Sync Test',
            'nama' => 'Superadmin Sync Test',
            'email' => 'sync.test.'.uniqid('', true).'@banyumaskab.go.id',
            'password' => bcrypt('SyncTestPassword123!'),
            'role' => 'superadmin',
            'aktif' => true,
        ]);
    }

    public function test_store_update_destroy_produksi_invalidate_dinas_dashboard_v2_caches_immediately(): void
    {
        $user = $this->createSuperadmin();
        $desa = Desa::query()->orderBy('id')->firstOrFail();
        $sapiPotong = Komoditas::query()->where('kode', 'SAPI_POTONG')->firstOrFail();
        $kambing = Komoditas::query()->where('kode', 'KAMBING')->firstOrFail();
        $daging = KategoriProduksi::query()->whereRaw("LOWER(nama) = 'daging'")->firstOrFail();

        $tahun = 2026;
        $keyAll = "dinas_dashboard_payload_v2_{$tahun}_all_ALL";
        $keySapi = "dinas_dashboard_payload_v2_{$tahun}_1_SAPI_POTONG";
        $keyKambing = "dinas_dashboard_payload_v2_{$tahun}_2_KAMBING";
        $unrelatedKey = 'unrelated_sync_test_cache_'.uniqid('', true);

        Cache::put($keyAll, ['cached' => true], 300);
        Cache::put($keySapi, ['cached' => true], 300);
        Cache::put($unrelatedKey, ['keep' => true], 300);

        // 1. storeProduksi
        $storeResponse = $this->actingAs($user)->postJson('/api/v1/internal/admin/produksi', [
            'desa_id' => $desa->id,
            'komoditas_id' => $sapiPotong->id,
            'kategori_produksi_id' => $daging->id,
            'tahun' => $tahun,
            'triwulan' => 1,
            'jumlah_produksi' => 123.45,
        ]);

        $storeResponse->assertCreated();
        $produksiId = (int) $storeResponse->json('data.id');
        $this->assertGreaterThan(0, $produksiId);

        $this->assertFalse(Cache::has($keyAll));
        $this->assertFalse(Cache::has($keySapi));
        $this->assertTrue(Cache::has($unrelatedKey));

        // 2. updateProduksi
        Cache::put($keyAll, ['cached' => true], 300);
        Cache::put($keySapi, ['cached' => true], 300);
        Cache::put($keyKambing, ['cached' => true], 300);

        $updateResponse = $this->actingAs($user)->putJson("/api/v1/internal/admin/produksi/{$produksiId}", [
            'desa_id' => $desa->id,
            'komoditas_id' => $kambing->id,
            'kategori_produksi_id' => $daging->id,
            'tahun' => $tahun,
            'triwulan' => 2,
            'jumlah_produksi' => 234.56,
        ]);

        $updateResponse->assertOk();
        $this->assertFalse(Cache::has($keyAll));
        $this->assertFalse(Cache::has($keySapi));
        $this->assertFalse(Cache::has($keyKambing));
        $this->assertTrue(Cache::has($unrelatedKey));

        // 3. destroyProduksi
        Cache::put($keyAll, ['cached' => true], 300);
        Cache::put($keyKambing, ['cached' => true], 300);

        $destroyResponse = $this->actingAs($user)->deleteJson("/api/v1/internal/admin/produksi/{$produksiId}");

        $destroyResponse->assertOk();
        $this->assertFalse(Cache::has($keyAll));
        $this->assertFalse(Cache::has($keyKambing));
        $this->assertTrue(Cache::has($unrelatedKey));

        Cache::forget($unrelatedKey);
    }

    public function test_index_produksi_returns_summary_across_all_filtered_pages_and_index_populasi_kasus_return_200(): void
    {
        $user = $this->createSuperadmin();

        $this->actingAs($user)
            ->getJson('/api/v1/internal/admin/populasi?tahun=2026&triwulan=1')
            ->assertOk();

        $this->actingAs($user)
            ->getJson('/api/v1/internal/admin/penyakit?tahun=2026&triwulan=1')
            ->assertOk();

        // Seed 30 rows in an isolated future year (2031) so pagination (> 25 rows) is exercised
        $desas = Desa::query()->orderBy('id')->limit(30)->get();
        $this->assertCount(30, $desas);

        $sapiPotong = Komoditas::query()->where('kode', 'SAPI_POTONG')->firstOrFail();
        $sapiPerah = Komoditas::query()->where('kode', 'SAPI_PERAH')->firstOrFail();
        $ayamTelur = Komoditas::query()->where('kode', 'AYAM_TELUR')->firstOrFail();

        $dagingKat = KategoriProduksi::query()->whereRaw("LOWER(nama) = 'daging'")->firstOrFail();
        $susuKat = KategoriProduksi::query()->whereRaw("LOWER(nama) = 'susu'")->firstOrFail();
        $telurKat = KategoriProduksi::query()->whereRaw("LOWER(nama) = 'telur'")->firstOrFail();

        $testYear = 2031;

        foreach ($desas as $idx => $desa) {
            if ($idx < 10) {
                ProduksiTernak::create([
                    'desa_id' => $desa->id,
                    'komoditas_id' => $sapiPotong->id,
                    'kategori_produksi_id' => $dagingKat->id,
                    'tahun' => $testYear,
                    'triwulan' => 1,
                    'jumlah_produksi' => 10.0,
                ]);
            } elseif ($idx < 20) {
                ProduksiTernak::create([
                    'desa_id' => $desa->id,
                    'komoditas_id' => $sapiPerah->id,
                    'kategori_produksi_id' => $susuKat->id,
                    'tahun' => $testYear,
                    'triwulan' => 1,
                    'jumlah_produksi' => 20.0,
                ]);
            } else {
                ProduksiTernak::create([
                    'desa_id' => $desa->id,
                    'komoditas_id' => $ayamTelur->id,
                    'kategori_produksi_id' => $telurKat->id,
                    'tahun' => $testYear,
                    'triwulan' => 2,
                    'jumlah_produksi' => 30.0,
                ]);
            }
        }

        // All 30 rows across 2 pages (per_page = 25)
        $allRes = $this->actingAs($user)
            ->getJson("/api/v1/internal/admin/produksi?tahun={$testYear}")
            ->assertOk();

        $allRes->assertJsonPath('total', 30);
        $allRes->assertJsonStructure([
            'summary' => ['daging', 'susu', 'telur', 'total_records'],
        ]);

        $summary = $allRes->json('summary');
        $this->assertSame(30, (int) $summary['total_records']);
        $this->assertEqualsWithDelta(100.0, (float) $summary['daging'], 0.01);
        $this->assertEqualsWithDelta(200.0, (float) $summary['susu'], 0.01);
        $this->assertEqualsWithDelta(300.0, (float) $summary['telur'], 0.01);

        // Filtered by triwulan=1 (10 daging + 10 susu = 20 rows)
        $tw1Res = $this->actingAs($user)
            ->getJson("/api/v1/internal/admin/produksi?tahun={$testYear}&triwulan=1")
            ->assertOk();

        $tw1Summary = $tw1Res->json('summary');
        $this->assertSame(20, (int) $tw1Summary['total_records']);
        $this->assertEqualsWithDelta(100.0, (float) $tw1Summary['daging'], 0.01);
        $this->assertEqualsWithDelta(200.0, (float) $tw1Summary['susu'], 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $tw1Summary['telur'], 0.01);

        // Filtered by komoditas_id=AYAM_TELUR (10 telur rows)
        $komRes = $this->actingAs($user)
            ->getJson("/api/v1/internal/admin/produksi?tahun={$testYear}&komoditas_id={$ayamTelur->id}")
            ->assertOk();

        $komSummary = $komRes->json('summary');
        $this->assertSame(10, (int) $komSummary['total_records']);
        $this->assertEqualsWithDelta(0.0, (float) $komSummary['daging'], 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $komSummary['susu'], 0.01);
        $this->assertEqualsWithDelta(300.0, (float) $komSummary['telur'], 0.01);
    }

    public function test_canonical_production_totals_agree_across_services_and_controllers_for_triwulan_and_annual(): void
    {
        $user = $this->createSuperadmin();
        $analyticsService = app(DinasAnalyticsService::class);
        $reportService = app(ReportBuilderService::class);

        foreach ([null, 1, 2] as $triwulan) {
            DinasAnalyticsService::invalidateDashboardCaches(2026);

            $serviceMetrics = $analyticsService->getSummaryMetrics(2026, $triwulan);
            $expectedDaging = (float) $serviceMetrics['kpi']['produksi']['daging_kg'];
            $expectedSusu = (float) $serviceMetrics['kpi']['produksi']['susu_liter'];
            $expectedTelur = (float) $serviceMetrics['kpi']['produksi']['telur_butir'];

            // ReportBuilderService
            $kecSummary = $reportService->getKecamatanProductionSummary(2026, $triwulan);
            $this->assertEqualsWithDelta($expectedDaging, round((float) $kecSummary->sum('prod_daging'), 2), 0.05);
            $this->assertEqualsWithDelta($expectedSusu, round((float) $kecSummary->sum('prod_susu'), 2), 0.05);
            $this->assertEqualsWithDelta($expectedTelur, round((float) $kecSummary->sum('prod_telur'), 2), 0.05);

            // DinasDashboardController
            $query = ['tahun' => 2026, 'komoditas' => 'ALL'];
            if ($triwulan !== null) {
                $query['triwulan'] = $triwulan;
            }

            $this->actingAs($user)
                ->get('/dinas/dashboard?'.http_build_query($query))
                ->assertOk()
                ->assertInertia(function (Assert $page) use ($expectedDaging, $expectedSusu, $expectedTelur): void {
                    $page->component('Dinas/Dashboard', false);
                    $props = $page->toArray()['props'];
                    $kpiCards = $props['kpiCards'];

                    $this->assertEqualsWithDelta($expectedDaging, (float) $kpiCards['total_produksi_daging_kg'], 0.05);
                    $this->assertEqualsWithDelta($expectedSusu, (float) $kpiCards['total_produksi_susu_liter'], 0.05);
                    $this->assertEqualsWithDelta($expectedTelur, (float) $kpiCards['total_produksi_telur_butir'], 0.05);
                });

            // Internal/DinasDashboardController::getPetaKabupaten
            $petaRes = $this->actingAs($user)
                ->getJson('/api/v1/internal/peta/kabupaten?'.http_build_query($query))
                ->assertOk();

            $features = collect($petaRes->json('features'));
            $petaDaging = round((float) $features->sum(fn (array $f) => (float) ($f['properties']['produksi_daging_kg'] ?? 0)), 2);
            $petaSusu = round((float) $features->sum(fn (array $f) => (float) ($f['properties']['produksi_susu_liter'] ?? 0)), 2);
            $petaTelur = round((float) $features->sum(fn (array $f) => (float) ($f['properties']['produksi_telur_butir'] ?? 0)), 2);

            $this->assertEqualsWithDelta($expectedDaging, $petaDaging, 0.15);
            $this->assertEqualsWithDelta($expectedSusu, $petaSusu, 0.15);
            $this->assertEqualsWithDelta($expectedTelur, $petaTelur, 0.15);
        }
    }

    public function test_komoditas_filter_is_case_insensitive_and_annual_growth_rate_compares_against_previous_year(): void
    {
        $user = $this->createSuperadmin();
        DinasAnalyticsService::invalidateDashboardCaches(2026, ['SAPI_POTONG', 'sapi_potong']);

        $lowerProps = null;
        $this->actingAs($user)
            ->get('/dinas/dashboard?tahun=2026&komoditas=sapi_potong')
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$lowerProps): void {
                $lowerProps = $page->toArray()['props'];
            });

        $upperProps = null;
        $this->actingAs($user)
            ->get('/dinas/dashboard?tahun=2026&komoditas=SAPI_POTONG')
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$upperProps): void {
                $upperProps = $page->toArray()['props'];
            });

        $this->assertSame('SAPI_POTONG', $lowerProps['filterState']['komoditas']);
        $this->assertSame($upperProps['kpiCards']['total_populasi_ternak'], $lowerProps['kpiCards']['total_populasi_ternak']);
        $this->assertSame($upperProps['kpiCards']['total_produksi_daging_kg'], $lowerProps['kpiCards']['total_produksi_daging_kg']);

        $petaLower = $this->actingAs($user)
            ->getJson('/api/v1/internal/peta/kabupaten?tahun=2026&komoditas=sapi_potong')
            ->assertOk()
            ->json('features');
        $petaUpper = $this->actingAs($user)
            ->getJson('/api/v1/internal/peta/kabupaten?tahun=2026&komoditas=SAPI_POTONG')
            ->assertOk()
            ->json('features');

        $this->assertSame(
            collect($petaUpper)->sum(fn (array $f) => (int) ($f['properties']['total_populasi'] ?? 0)),
            collect($petaLower)->sum(fn (array $f) => (int) ($f['properties']['total_populasi'] ?? 0))
        );

        // Verify calculateGrowthRate($tahun, null) compares against $tahun - 1
        $desa = Desa::query()->orderBy('id')->firstOrFail();
        $sapiPotong = Komoditas::query()->where('kode', 'SAPI_POTONG')->firstOrFail();
        $daging = KategoriProduksi::query()->whereRaw("LOWER(nama) = 'daging'")->firstOrFail();

        PopulasiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => 2030,
            'triwulan' => 1,
            'jumlah_jantan' => 50,
            'jumlah_betina' => 50,
            'jumlah_total' => 100,
        ]);
        ProduksiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $sapiPotong->id,
            'kategori_produksi_id' => $daging->id,
            'tahun' => 2030,
            'triwulan' => 1,
            'jumlah_produksi' => 200.0,
        ]);

        $analyticsService = app(DinasAnalyticsService::class);
        $method = new ReflectionMethod(DinasAnalyticsService::class, 'calculateGrowthRate');
        $method->setAccessible(true);

        // Current 2031: pop 150 (+50.0% vs 100), prod 250.0 (+25.0% vs 200.0)
        $growth = $method->invoke($analyticsService, 2031, null, 150, 250.0);

        $this->assertSame(50.0, $growth['populasi']);
        $this->assertSame(25.0, $growth['produksi']);
    }

    public function test_dinas_dashboard_normalizes_invalid_and_array_query_params_without_500(): void
    {
        $user = $this->createSuperadmin();

        $this->actingAs($user)
            ->get('/dinas/dashboard?tahun=2026&triwulan=foo')
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $page->component('Dinas/Dashboard', false);
                $this->assertNull($page->toArray()['props']['filterState']['triwulan']);
            });

        $this->actingAs($user)
            ->get('/dinas/dashboard?tahun=2026&triwulan[]=1')
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $page->component('Dinas/Dashboard', false);
                $this->assertNull($page->toArray()['props']['filterState']['triwulan']);
            });

        $this->actingAs($user)
            ->get('/dinas/dashboard?tahun[]=2026&komoditas[]=SAPI_POTONG')
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $page->component('Dinas/Dashboard', false);
                $this->assertSame('ALL', $page->toArray()['props']['filterState']['komoditas']);
            });
    }
}
