<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Desa;
use App\Models\Kecamatan;
use App\Models\Komoditas;
use App\Models\ParameterZonasi;
use App\Models\Penyakit;
use App\Models\PopulasiTernak;
use App\Models\User;
use App\Services\DinasAnalyticsService;
use App\Services\PermissionService;
use App\Services\SystemGovernanceService;
use App\Services\ZoningEngineService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class Paket2IntegrityAndPolicyTest extends TestCase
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
            'name' => 'Paket 2 Superadmin',
            'nama' => 'Paket 2 Superadmin',
            'email' => 'paket2.superadmin.'.uniqid('', true).'@banyumaskab.go.id',
            'password' => bcrypt('Paket2TestPass!123'),
            'role' => 'superadmin',
            'aktif' => true,
        ]);
    }

    /**
     * P2-T1: ZoningEngineService::getThresholds() is the single source of truth,
     * applying SystemGovernanceService policy.ews_* overrides when unfiltered,
     * clamping invalid thresholds, and reading per-disease rows when filtered.
     */
    public function test_zoning_engine_get_thresholds_applies_policy_overrides_clamps_and_supports_per_disease_filter(): void
    {
        $superadmin = $this->createSuperadmin();
        $governance = app(SystemGovernanceService::class);
        $engine = app(ZoningEngineService::class);

        $pmk = Penyakit::query()->where('kode', 'PMK')->firstOrFail();
        ParameterZonasi::query()->updateOrCreate(
            ['penyakit_id' => $pmk->id],
            [
                'ambang_kuning_maks' => 7,
                'ambang_merah_min' => 10,
                'jendela_hari_aktif' => 21,
            ]
        );

        // Unfiltered call applies global policy.ews_* overrides and enforces monotonic clamping
        $governance->set('policy.ews_kuning_min', 4, 'integer', $superadmin->id);
        $governance->set('policy.ews_kuning_maks', 2, 'integer', $superadmin->id); // clamped up to 4
        $governance->set('policy.ews_merah_min', 3, 'integer', $superadmin->id);  // clamped up to 5

        $globalThresholds = $engine->getThresholds();
        $this->assertSame(4, $globalThresholds['ambang_kuning_min']);
        $this->assertSame(4, $globalThresholds['ambang_kuning_maks']);
        $this->assertSame(5, $globalThresholds['ambang_merah_min']);
        $this->assertGreaterThan(0, $globalThresholds['jendela_hari_aktif']);
        $this->assertSame('ALL', $globalThresholds['penyakit_kode']);

        // Filtered call by disease code reads per-disease parameter_zonasi without global override
        $pmkThresholds = $engine->getThresholds('PMK');
        $this->assertSame(1, $pmkThresholds['ambang_kuning_min']);
        $this->assertSame(7, $pmkThresholds['ambang_kuning_maks']);
        $this->assertSame(10, $pmkThresholds['ambang_merah_min']);
        $this->assertSame(21, $pmkThresholds['jendela_hari_aktif']);
        $this->assertSame('PMK', $pmkThresholds['penyakit_kode']);

        // Filtered call by disease ID matches the same per-disease thresholds
        $pmkById = $engine->getThresholds((int) $pmk->id);
        $this->assertSame($pmkThresholds, $pmkById);
    }

    /**
     * P2-T2: DinasAnalyticsService::getAvailableYears() aggregates distinct years descending
     * and invalidates cleanly via invalidateDashboardCaches().
     */
    public function test_dinas_analytics_get_available_years_returns_dynamic_descending_years_and_invalidates_cache(): void
    {
        $analytics = app(DinasAnalyticsService::class);
        $kecamatan = Kecamatan::query()->whereHas('desa')->orderBy('id')->firstOrFail();
        $desa = Desa::query()->where('kecamatan_id', $kecamatan->id)->orderBy('id')->firstOrFail();
        $sapiPotong = Komoditas::query()->where('kode', 'SAPI_POTONG')->firstOrFail();

        $futureYear = 2035;
        PopulasiTernak::query()->where('tahun', $futureYear)->delete();
        PopulasiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => $futureYear,
            'triwulan' => 1,
            'jumlah_jantan' => 10,
            'jumlah_betina' => 15,
        ]);

        DinasAnalyticsService::invalidateDashboardCaches($futureYear);
        $this->assertFalse(Cache::has(DinasAnalyticsService::CACHE_KEY_AVAILABLE_YEARS));

        $years = $analytics->getAvailableYears();
        $this->assertContains($futureYear, $years);
        $this->assertTrue(Cache::has(DinasAnalyticsService::CACHE_KEY_AVAILABLE_YEARS));

        // Verify strictly descending order with unique values
        $sorted = $years;
        rsort($sorted, SORT_NUMERIC);
        $this->assertSame(array_values(array_unique($sorted)), $years);

        // invalidateDashboardCaches clears dinas_available_years_v1
        DinasAnalyticsService::invalidateDashboardCaches();
        $this->assertFalse(Cache::has(DinasAnalyticsService::CACHE_KEY_AVAILABLE_YEARS));
    }

    /**
     * P2-T3: SystemGovernanceController::updateSecurityPolicies syncs session_timeout_minutes/force_2fa aliases
     * and CheckIpAccessAndMaintenance enforces idle session timeout via tv_last_activity_at.
     */
    public function test_security_policy_aliases_and_idle_session_timeout_enforcement(): void
    {
        $superadmin = $this->createSuperadmin();
        $governance = app(SystemGovernanceService::class);

        $updateResponse = $this->actingAs($superadmin)
            ->putJson('/admin/api/governance/security-policies', [
                'session_timeout_minutes' => 15,
                'force_2fa' => true,
            ]);

        $updateResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.session_lifetime_minutes', 15)
            ->assertJsonPath('data.session_timeout_minutes', 15)
            ->assertJsonPath('data.two_factor_required', true)
            ->assertJsonPath('data.force_2fa', true);

        $this->assertSame(15, (int) $governance->get('security.session_lifetime_minutes'));
        $this->assertSame(15, (int) $governance->get('security.session_timeout_minutes'));
        $this->assertTrue((bool) $governance->get('security.two_factor_required'));
        $this->assertTrue((bool) $governance->get('security.force_2fa'));

        // Expired idle session (20 minutes > 15 minutes timeout) returns 401 SESSION_IDLE_TIMEOUT
        $expiredResponse = $this->actingAs($superadmin)
            ->withSession(['tv_last_activity_at' => time() - (20 * 60)])
            ->getJson('/admin/api/governance/thematic-intervals');

        $expiredResponse->assertStatus(401)
            ->assertJsonPath('error_code', 'SESSION_IDLE_TIMEOUT');

        // Fresh idle session (2 minutes < 15 minutes timeout) succeeds
        $freshResponse = $this->actingAs($superadmin)
            ->withSession(['tv_last_activity_at' => time() - 120])
            ->getJson('/admin/api/governance/thematic-intervals');

        $freshResponse->assertOk()
            ->assertJsonPath('status', 'success');
    }

    /**
     * P2-T4 & P2-T5: Dinas endpoints expose available_years and ews_thresholds,
     * and KUGI view + export include all 7 commodities including KAMBING_PERAH (pop_kambingperah).
     */
    public function test_dinas_endpoints_expose_available_years_and_kugi_export_includes_kambing_perah(): void
    {
        $superadmin = $this->createSuperadmin();

        // 1. Dinas Inertia dashboard exposes availableYears
        $this->actingAs($superadmin)
            ->get('/dinas/dashboard?tahun=2026&komoditas=ALL')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dinas/Dashboard', false)
                ->has('availableYears')
            );

        // 2. Internal peta kabupaten exposes metadata.available_years & metadata.ews_thresholds
        $petaResponse = $this->actingAs($superadmin)
            ->getJson('/api/v1/internal/peta/kabupaten?tahun=2026&komoditas=ALL')
            ->assertOk();

        $availableYears = $petaResponse->json('metadata.available_years');
        $this->assertIsArray($availableYears);
        $this->assertNotEmpty($availableYears);

        $ewsThresholds = $petaResponse->json('metadata.ews_thresholds');
        $this->assertIsArray($ewsThresholds);
        $this->assertArrayHasKey('ambang_kuning_min', $ewsThresholds);
        $this->assertArrayHasKey('ambang_kuning_maks', $ewsThresholds);
        $this->assertArrayHasKey('ambang_merah_min', $ewsThresholds);

        // 3. PostgreSQL KUGI view includes pop_kambingperah column after migration
        if (DB::getDriverName() === 'pgsql') {
            $this->assertTrue(
                Schema::hasColumn('v_kugi_administrasi_ar_peternakan', 'pop_kambingperah'),
                'View v_kugi_administrasi_ar_peternakan must contain pop_kambingperah column.'
            );
        }

        // 4. KUGI GeoJSON export includes all 7 commodity properties including POP_KAMBINGPERAH
        $kugiResponse = $this->actingAs($superadmin)
            ->getJson('/api/v1/internal/admin/geospasial/ekspor-kugi')
            ->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');

        $features = $kugiResponse->json('features');
        $this->assertIsArray($features);
        $this->assertNotEmpty($features);

        $props = $features[0]['properties'] ?? [];
        foreach ([
            'POP_SAPIPOTONG',
            'POP_SAPIPERAH',
            'POP_KAMBING',
            'POP_KAMBINGPERAH',
            'POP_DOMBA',
            'POP_AYAMPOTONG',
            'POP_AYAMTELUR',
            'POP_TOTAL',
        ] as $field) {
            $this->assertArrayHasKey($field, $props, "KUGI export feature must contain {$field}.");
        }
    }

    /**
     * P2-T8 through P2-T12: Static integrity contract verification for Vue/TS admin & chatbot components.
     */
    public function test_paket2_frontend_integrity_contracts(): void
    {
        // P2-T8: Dynamic provides in useAdminPortal & consumption in AdminEwsTab / AdminMiniMapWidget
        $adminPortalComposable = file_get_contents(resource_path('js/composables/ternakverse/admin/useAdminPortal.ts'));
        $this->assertStringContainsString("provide('adminAvailableYears'", $adminPortalComposable);
        $this->assertStringContainsString("provide('adminEwsThresholds'", $adminPortalComposable);
        $this->assertStringContainsString("provide('adminEwsControls'", $adminPortalComposable);

        $ewsTab = file_get_contents(resource_path('js/components/ternakverse/admin/AdminEwsTab.vue'));
        $this->assertStringContainsString("inject<AdminEwsControls | null>('adminEwsControls'", $ewsTab);

        $miniMap = file_get_contents(resource_path('js/components/ternakverse/admin/dashboard/AdminMiniMapWidget.vue'));
        $this->assertStringContainsString("inject<Ref<AdminEwsThresholds> | AdminEwsThresholds | null>('adminEwsThresholds'", $miniMap);

        // P2-T9: AdminGovernanceTab separates 4 runtime feature flags & uses honest dynamic integration badges
        $governanceTab = file_get_contents(resource_path('js/components/ternakverse/admin/governance/AdminGovernanceTab.vue'));
        $this->assertStringContainsString('RUNTIME_FEATURE_FLAG_KEYS', $governanceTab);
        $this->assertStringContainsString("'ai_chatbot'", $governanceTab);
        $this->assertStringContainsString("'public_registration'", $governanceTab);
        $this->assertStringContainsString("'maintenance_banner'", $governanceTab);
        $this->assertStringContainsString("'dark_mode_forced'", $governanceTab);
        $this->assertStringContainsString('Flag Cadangan (Belum Terhubung ke Runtime)', $governanceTab);
        $this->assertStringContainsString('KONEKSI TERVERIFIKASI', $governanceTab);
        $this->assertStringContainsString('PROBE GAGAL', $governanceTab);
        $this->assertStringContainsString('KONFIGURASI TERSIMPAN (BELUM DIUJI)', $governanceTab);
        $this->assertStringContainsString('BELUM DIATUR', $governanceTab);
        $this->assertStringNotContainsString('WFS READY', $governanceTab);
        $this->assertStringNotContainsString('>SINKRONISASI<', $governanceTab);

        // P2-T10 & P2-T11: Dynamic adminAvailableYears injection across TopBar, Create, Data, Analytics, KPI Cards
        foreach ([
            'js/components/ternakverse/admin/AdminTopBar.vue',
            'js/components/ternakverse/admin/AdminCreateTab.vue',
            'js/components/ternakverse/admin/AdminDataTab.vue',
            'js/components/ternakverse/admin/dashboard/AdminAnalyticsRow.vue',
            'js/components/ternakverse/admin/dashboard/AdminKpiCards.vue',
        ] as $relativePath) {
            $source = file_get_contents(resource_path($relativePath));
            $this->assertStringContainsString(
                "'adminAvailableYears'",
                $source,
                "{$relativePath} must inject adminAvailableYears."
            );
            $this->assertStringContainsString(
                'inject<',
                $source,
                "{$relativePath} must use typed inject()."
            );
        }

        // P2-T12: ChatbotDrawer removes runLocalSimulation and hardcoded simulated numbers
        $chatbotDrawer = file_get_contents(resource_path('js/components/ternakverse/ChatbotDrawer.vue'));
        $this->assertStringNotContainsString('runLocalSimulation', $chatbotDrawer);
        $this->assertStringNotContainsString('38450', $chatbotDrawer);
        $this->assertStringNotContainsString('2.890', $chatbotDrawer);
        $this->assertStringNotContainsString('2.450', $chatbotDrawer);
        $this->assertStringNotContainsString('3.740', $chatbotDrawer);
        $this->assertStringNotContainsString('59.870', $chatbotDrawer);
        $this->assertStringContainsString('Coba Lagi', $chatbotDrawer);
        $this->assertStringContainsString('Hubungi CS Puskeswan', $chatbotDrawer);
    }
}
