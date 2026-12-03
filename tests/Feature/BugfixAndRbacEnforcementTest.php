<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Desa;
use App\Models\FasilitasRph;
use App\Models\KasusPenyakit;
use App\Models\KategoriProduksi;
use App\Models\Kecamatan;
use App\Models\Komoditas;
use App\Models\ParameterZonasi;
use App\Models\Penyakit;
use App\Models\Permission;
use App\Models\PopulasiTernak;
use App\Models\ProduksiTernak;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionService;
use App\Services\SystemGovernanceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class BugfixAndRbacEnforcementTest extends TestCase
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

    private function createUserWithRole(string $role): User
    {
        return User::create([
            'nama' => 'Test User '.strtoupper($role),
            'email' => 'test_'.$role.'_'.uniqid('', true).'@ternakverse.test',
            'password' => 'Password123!',
            'role' => $role,
            'aktif' => true,
        ]);
    }

    /**
     * Revoke the given permission slugs from a role inside the current DB transaction.
     *
     * @param  list<string>  $permissionSlugs
     */
    private function revokeRolePermissions(string $roleSlug, array $permissionSlugs): void
    {
        $role = Role::where('slug', $roleSlug)->firstOrFail();
        $permissionIds = Permission::whereIn('slug', $permissionSlugs)->pluck('id')->all();

        if ($permissionIds !== []) {
            DB::table('role_permissions')
                ->where('role_id', $role->id)
                ->whereIn('permission_id', $permissionIds)
                ->delete();
        }

        (new PermissionService)->clearPermissionCache();
    }

    /**
     * Grant the given permission slugs to a role inside the current DB transaction.
     *
     * @param  list<string>  $permissionSlugs
     */
    private function grantRolePermissions(string $roleSlug, array $permissionSlugs): void
    {
        $role = Role::where('slug', $roleSlug)->firstOrFail();
        $permissionIds = Permission::whereIn('slug', $permissionSlugs)->pluck('id')->all();

        foreach ($permissionIds as $permissionId) {
            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $role->id, 'permission_id' => $permissionId],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }

        (new PermissionService)->clearPermissionCache();
    }

    /**
     * BUG-2: GET /dinas/dashboard strips raw GeoJSON geometry and keeps serialized payload under 250 KB.
     */
    public function test_bug2_dinas_dashboard_strips_geojson_geometry_and_keeps_payload_under_250kb(): void
    {
        $superadmin = $this->createUserWithRole('superadmin');

        $response = $this->actingAs($superadmin)->get('/dinas/dashboard');

        $response->assertStatus(200);
        $response->assertInertia(function (Assert $page): void {
            $page->component('Dinas/Dashboard', false)
                ->has('geoChoropleth');

            $props = $page->toArray()['props'] ?? [];
            $geoChoropleth = $props['geoChoropleth'] ?? [];

            $this->assertIsArray($geoChoropleth);
            $this->assertNotEmpty($geoChoropleth, 'geoChoropleth must contain kecamatan entries.');

            foreach ($geoChoropleth as $item) {
                $this->assertArrayHasKey('geometry', $item);
                $this->assertNull($item['geometry'], 'Each geoChoropleth item must have geometry === null to avoid OOM.');
            }

            $serializedProps = json_encode($props, JSON_UNESCAPED_UNICODE);
            $this->assertIsString($serializedProps);
            $this->assertLessThan(
                250_000,
                strlen($serializedProps),
                'Serialized Inertia props payload for /dinas/dashboard must be under 250,000 bytes.'
            );
        });
    }

    /**
     * BUG-2: SystemGovernanceService::get caches missing keys (negative cache) and avoids repeated DB queries.
     */
    public function test_bug2_system_governance_get_caches_negative_lookups_without_repeated_queries(): void
    {
        $service = app(SystemGovernanceService::class);
        $missingKey = 'nonexistent.test.key.'.uniqid('', true);

        // First call populates the negative cache entry
        $firstValue = $service->get($missingKey, 'fallback');
        $this->assertSame('fallback', $firstValue);

        DB::flushQueryLog();
        DB::enableQueryLog();

        // Subsequent calls must hit cache without querying system_settings
        $secondValue = $service->get($missingKey, 'fallback');
        $thirdValue = $service->get($missingKey, 'other_fallback');

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame('fallback', $secondValue);
        $this->assertSame('other_fallback', $thirdValue);

        $settingsQueries = array_filter(
            $queries,
            static fn (array $q): bool => str_contains(strtolower((string) ($q['query'] ?? '')), 'system_settings')
        );
        $this->assertCount(0, $settingsQueries, 'Subsequent SystemGovernanceService::get calls must not query system_settings.');
    }

    /**
     * BUG-3: PUT /admin/api/kecamatan/{id}/hmt with luas_hmt_ha: 0 succeeds and persists 0.
     */
    public function test_bug3_hmt_update_allows_zero_reset(): void
    {
        $superadmin = $this->createUserWithRole('superadmin');
        $kecamatan = Kecamatan::orderBy('id')->firstOrFail();

        $response = $this->actingAs($superadmin)->putJson("/admin/api/kecamatan/{$kecamatan->id}/hmt", [
            'luas_hmt_ha' => 0,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ]);

        $this->assertSame(0.0, (float) $kecamatan->fresh()->luas_hmt_ha);
    }

    /**
     * BUG-4: Updating EWS thresholds recalculates active kasus_penyakit periods (e.g. 2026 TW3)
     * and downgrades zoning when ambang_kuning_maks is raised high.
     */
    public function test_bug4_ews_threshold_update_recalculates_active_periods_and_downgrades_zoning(): void
    {
        $superadmin = $this->createUserWithRole('superadmin');
        $desa = Desa::orderBy('id')->firstOrFail();
        $penyakit = Penyakit::orderBy('id')->firstOrFail();
        $komoditas = Komoditas::orderBy('id')->firstOrFail();

        // Ensure an active 2026 TW3 kasus_penyakit row with positive cases exists
        KasusPenyakit::updateOrCreate(
            [
                'desa_id' => $desa->id,
                'penyakit_id' => $penyakit->id,
                'komoditas_id' => $komoditas->id,
                'tahun' => 2026,
                'triwulan' => 3,
            ],
            [
                'tanggal_laporan' => '2026-08-15',
                'kasus_positif' => 25,
                'kasus_suspek' => 2,
                'kasus_sembuh' => 0,
                'kasus_mati' => 0,
                'potong_bersyarat' => 0,
            ]
        );

        $allParams = ParameterZonasi::orderBy('id')->get();
        $this->assertNotEmpty($allParams);

        $payloadParams = $allParams->map(fn (ParameterZonasi $p): array => [
            'id' => $p->id,
            'ambang_kuning_maks' => 9999,
            'ambang_merah_min' => 10000,
            'jendela_hari_aktif' => 30,
        ])->all();

        $response = $this->actingAs($superadmin)->putJson('/api/v1/internal/admin/ews/parameter', [
            'tahun' => 2026,
            'triwulan' => 3,
            'parameters' => $payloadParams,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'recalculated' => true,
            ]);

        $summary = $response->json('recalculation_summary');
        $this->assertIsArray($summary);
        $this->assertSame(2026, $summary['tahun'] ?? null);
        $this->assertSame(3, $summary['triwulan'] ?? null);
        $this->assertArrayHasKey('kecamatan_detail', $summary);
        $this->assertNotEmpty($summary['kecamatan_detail']);

        // With ambang_kuning_maks=9999 and ambang_merah_min=10000, no kecamatan should remain MERAH
        $merahDetails = array_filter(
            $summary['kecamatan_detail'],
            static fn (array $item): bool => ($item['status_zona'] ?? null) === 'MERAH'
        );
        $this->assertCount(0, $merahDetails, 'All MERAH zones must downgrade when ambang_kuning_maks is raised to 9999.');
    }

    /**
     * BUG-4 (manual endpoint): POST /api/v1/internal/admin/ews/kalkulasi-ulang recalculates active periods.
     */
    public function test_bug4_ews_manual_recalculate_endpoint_recalculates_active_periods(): void
    {
        $superadmin = $this->createUserWithRole('superadmin');

        $response = $this->actingAs($superadmin)->postJson('/api/v1/internal/admin/ews/kalkulasi-ulang');

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ])
            ->assertJsonStructure([
                'status',
                'data' => [
                    'tahun',
                    'triwulan',
                    'total_kecamatan',
                    'zonasi_rekap',
                    'kecamatan_detail',
                    'recalculated_periods',
                ],
            ]);
    }

    /**
     * BUG-5: Facility POST/PUT succeed on non-PostGIS PostgreSQL (jsonb geom_titik), and invalid lat: 999 returns 422.
     */
    public function test_bug5_facility_crud_succeeds_on_non_postgis_jsonb_and_validates_coordinates(): void
    {
        $superadmin = $this->createUserWithRole('superadmin');
        $kecamatan = Kecamatan::orderBy('id')->firstOrFail();

        // 1. Create facility
        $createResponse = $this->actingAs($superadmin)->postJson('/admin/api/facilities', [
            'kecamatan_id' => $kecamatan->id,
            'nama_rph' => 'RPH Uji Non-PostGIS '.uniqid(),
            'alamat_lengkap' => 'Jl. Pengujian No. 1, Banyumas',
            'tipe_fasilitas' => 'RPH',
            'status_operasional' => 'Aktif',
            'lat' => -7.4241,
            'lng' => 109.2302,
            'kapasitas_potong_ekor_hari' => 15,
        ]);

        $createResponse->assertStatus(201)
            ->assertJson([
                'status' => 'success',
            ]);

        $facilityId = (int) $createResponse->json('data.id');
        $this->assertGreaterThan(0, $facilityId);

        $created = FasilitasRph::findOrFail($facilityId);
        $this->assertIsArray($created->geom_titik);
        $this->assertSame('Point', $created->geom_titik['type'] ?? null);
        $this->assertEqualsWithDelta(109.2302, (float) ($created->geom_titik['coordinates'][0] ?? 0), 0.0001);
        $this->assertEqualsWithDelta(-7.4241, (float) ($created->geom_titik['coordinates'][1] ?? 0), 0.0001);

        // 2. Update facility
        $updateResponse = $this->actingAs($superadmin)->putJson("/admin/api/facilities/{$facilityId}", [
            'nama_rph' => 'RPH Uji Updated',
            'lat' => -7.4500,
            'lng' => 109.2500,
        ]);

        $updateResponse->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ]);

        $updated = $created->fresh();
        $this->assertSame('RPH Uji Updated', $updated->nama_rph);
        $this->assertEqualsWithDelta(109.2500, (float) ($updated->geom_titik['coordinates'][0] ?? 0), 0.0001);
        $this->assertEqualsWithDelta(-7.4500, (float) ($updated->geom_titik['coordinates'][1] ?? 0), 0.0001);

        // 3. Invalid latitude returns 422
        $invalidResponse = $this->actingAs($superadmin)->postJson('/admin/api/facilities', [
            'kecamatan_id' => $kecamatan->id,
            'nama_rph' => 'RPH Koordinat Invalid',
            'alamat_lengkap' => 'Jl. Invalid',
            'tipe_fasilitas' => 'RPH',
            'status_operasional' => 'Aktif',
            'lat' => 999,
            'lng' => 109.2302,
        ]);

        $invalidResponse->assertStatus(422)
            ->assertJsonValidationErrors(['lat']);
    }

    /**
     * RBAC-1: Revoking dashboard.view from admin blocks GET /dinas/dashboard and GET /api/v1/internal/analitik/data with 403.
     */
    public function test_rbac1_revoking_dashboard_view_blocks_dinas_dashboard_and_analytics_api(): void
    {
        $admin = $this->createUserWithRole('admin');
        $this->revokeRolePermissions('admin', ['dashboard.view']);

        $this->actingAs($admin)
            ->get('/dinas/dashboard')
            ->assertStatus(403);

        $this->actingAs($admin)
            ->getJson('/api/v1/internal/analitik/data')
            ->assertStatus(403);
    }

    /**
     * RBAC-3: GET /api/v1/internal/admin/produksi/options returns desa (with nama_kecamatan), komoditas, kategori_produksi.
     */
    public function test_rbac3_produksi_options_returns_desa_with_kecamatan_komoditas_and_kategori(): void
    {
        $superadmin = $this->createUserWithRole('superadmin');

        $response = $this->actingAs($superadmin)->getJson('/api/v1/internal/admin/produksi/options');

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ])
            ->assertJsonStructure([
                'status',
                'data' => [
                    'desa' => [
                        '*' => ['id', 'nama_desa', 'kecamatan_id', 'nama_kecamatan'],
                    ],
                    'komoditas' => [
                        '*' => ['id', 'kode', 'nama'],
                    ],
                    'kategori_produksi' => [
                        '*' => ['id', 'nama', 'satuan'],
                    ],
                ],
            ]);

        $this->assertNotEmpty($response->json('data.desa'));
        $this->assertNotEmpty($response->json('data.komoditas'));
        $this->assertNotEmpty($response->json('data.kategori_produksi'));
    }

    /**
     * RBAC-3: Production CRUD accepts KAMBING_PERAH with Susu (201 -> 200 -> 200).
     */
    public function test_rbac3_produksi_crud_accepts_kambing_perah_with_susu(): void
    {
        $superadmin = $this->createUserWithRole('superadmin');
        $desa = Desa::orderBy('id')->firstOrFail();

        $kambingPerah = Komoditas::firstOrCreate(
            ['kode' => 'KAMBING_PERAH'],
            ['nama' => 'Kambing Perah', 'satuan' => 'Ekor']
        );
        $kategoriSusu = KategoriProduksi::whereRaw('LOWER(nama) = ?', ['susu'])->firstOrFail();

        // Create (201)
        $createResponse = $this->actingAs($superadmin)->postJson('/api/v1/internal/admin/produksi', [
            'desa_id' => $desa->id,
            'komoditas_id' => $kambingPerah->id,
            'kategori_produksi_id' => $kategoriSusu->id,
            'tahun' => 2026,
            'triwulan' => 2,
            'jumlah_produksi' => 125.5,
        ]);

        $createResponse->assertStatus(201)
            ->assertJson([
                'status' => 'success',
            ]);

        $recordId = (int) $createResponse->json('data.id');
        $this->assertGreaterThan(0, $recordId);

        // Update (200)
        $updateResponse = $this->actingAs($superadmin)->putJson("/api/v1/internal/admin/produksi/{$recordId}", [
            'desa_id' => $desa->id,
            'komoditas_id' => $kambingPerah->id,
            'kategori_produksi_id' => $kategoriSusu->id,
            'tahun' => 2026,
            'triwulan' => 2,
            'jumlah_produksi' => 250.75,
        ]);

        $updateResponse->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ]);
        $this->assertEqualsWithDelta(250.75, (float) ProduksiTernak::findOrFail($recordId)->jumlah_produksi, 0.01);

        // Delete (200)
        $deleteResponse = $this->actingAs($superadmin)->deleteJson("/api/v1/internal/admin/produksi/{$recordId}");
        $deleteResponse->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ]);
        $this->assertNull(ProduksiTernak::find($recordId));
    }

    /**
     * RBAC-3: Revoking production.view/create returns 403, and invalid non-integer ?desa_id=abc returns 422 (not 500).
     */
    public function test_rbac3_revoking_production_permissions_blocks_access_and_invalid_query_returns_422(): void
    {
        $superadmin = $this->createUserWithRole('superadmin');

        // Invalid non-integer query param returns 422
        $this->actingAs($superadmin)
            ->getJson('/api/v1/internal/admin/produksi?desa_id=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['desa_id']);

        // Revoking production.view and production.create blocks admin with 403
        $admin = $this->createUserWithRole('admin');
        $this->revokeRolePermissions('admin', ['production.view', 'production.create']);

        $this->actingAs($admin)
            ->getJson('/api/v1/internal/admin/produksi')
            ->assertStatus(403);

        $this->actingAs($admin)
            ->getJson('/api/v1/internal/admin/produksi/options')
            ->assertStatus(403);

        $this->actingAs($admin)
            ->postJson('/api/v1/internal/admin/produksi', [])
            ->assertStatus(403);
    }

    /**
     * RBAC-4: Admin with population.update ONLY (all disease.* revoked) is blocked (403) when mutating pmk
     * via POST /admin/api/survey-quarterly, but succeeds (200) when submitting population-only fields.
     */
    public function test_rbac4_survey_quarterly_enforces_population_and_disease_permission_split(): void
    {
        $admin = $this->createUserWithRole('admin');
        $this->grantRolePermissions('admin', ['population.update']);
        $this->revokeRolePermissions('admin', [
            'disease.view',
            'disease.create',
            'disease.update',
            'disease.delete',
            'disease.export',
        ]);

        $kecamatan = Kecamatan::whereHas('desa')->orderBy('id')->firstOrFail();

        // Attempting to mutate PMK without disease.* permissions must fail with 403
        $diseaseAttempt = $this->actingAs($admin)->postJson('/admin/api/survey-quarterly', [
            'nama' => $kecamatan->nama_kecamatan,
            'kode_kec' => $kecamatan->kode_kecamatan,
            'tahun' => 2026,
            'triwulan' => 1,
            'pmk' => 7,
        ]);

        $diseaseAttempt->assertStatus(403);

        // Submitting population-only fields must succeed with 200
        $populationOnly = $this->actingAs($admin)->postJson('/admin/api/survey-quarterly', [
            'nama' => $kecamatan->nama_kecamatan,
            'kode_kec' => $kecamatan->kode_kecamatan,
            'tahun' => 2026,
            'triwulan' => 1,
            'sapi_potong' => 120,
        ]);

        $populationOnly->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ]);
    }

    /**
     * RBAC-4: POST /admin/api/survey-quarterly/reset requires population.delete or disease.delete,
     * resolves slug/kode_kec/nama, and resets only the permitted domain.
     */
    public function test_rbac4_survey_quarterly_reset_requires_delete_permission_and_resets_only_permitted_domain(): void
    {
        $admin = $this->createUserWithRole('admin');
        $kecamatan = Kecamatan::whereHas('desa')->orderBy('id')->firstOrFail();
        $desa = Desa::where('kecamatan_id', $kecamatan->id)->orderBy('id')->firstOrFail();
        $komoditas = Komoditas::orderBy('id')->firstOrFail();
        $penyakit = Penyakit::orderBy('id')->firstOrFail();

        // Seed known population and disease records for 2026 TW4
        PopulasiTernak::updateOrCreate(
            [
                'desa_id' => $desa->id,
                'komoditas_id' => $komoditas->id,
                'tahun' => 2026,
                'triwulan' => 4,
            ],
            [
                'jumlah_jantan' => 40,
                'jumlah_betina' => 60,
            ]
        );

        KasusPenyakit::updateOrCreate(
            [
                'desa_id' => $desa->id,
                'penyakit_id' => $penyakit->id,
                'komoditas_id' => $komoditas->id,
                'tahun' => 2026,
                'triwulan' => 4,
            ],
            [
                'tanggal_laporan' => '2026-11-15',
                'kasus_positif' => 9,
                'kasus_suspek' => 1,
                'kasus_sembuh' => 0,
                'kasus_mati' => 0,
                'potong_bersyarat' => 0,
            ]
        );

        // 1. Without population.delete and disease.delete -> 403
        $this->revokeRolePermissions('admin', ['population.delete', 'disease.delete']);
        $this->actingAs($admin)->postJson('/admin/api/survey-quarterly/reset', [
            'kode_kec' => $kecamatan->kode_kecamatan,
            'tahun' => 2026,
            'triwulan' => 4,
        ])->assertStatus(403);

        // 2. Grant ONLY population.delete (disease.delete stays revoked) -> resets only population
        $this->grantRolePermissions('admin', ['population.delete']);
        $slugLike = strtolower(str_replace(' ', '-', $kecamatan->nama_kecamatan));

        $resetResponse = $this->actingAs($admin)->postJson('/admin/api/survey-quarterly/reset', [
            'kecamatan_id' => $slugLike,
            'tahun' => 2026,
            'triwulan' => 4,
        ]);

        $resetResponse->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'success' => true,
                'reset_domains' => ['population'],
            ]);

        $popAfter = PopulasiTernak::where('desa_id', $desa->id)
            ->where('komoditas_id', $komoditas->id)
            ->where('tahun', 2026)
            ->where('triwulan', 4)
            ->firstOrFail();
        $this->assertSame(0, (int) $popAfter->jumlah_jantan);
        $this->assertSame(0, (int) $popAfter->jumlah_betina);

        // Disease record must remain untouched because disease.delete was revoked
        $diseaseAfter = KasusPenyakit::where('desa_id', $desa->id)
            ->where('penyakit_id', $penyakit->id)
            ->where('komoditas_id', $komoditas->id)
            ->where('tahun', 2026)
            ->where('triwulan', 4)
            ->firstOrFail();
        $this->assertSame(9, (int) $diseaseAfter->kasus_positif);
    }

    /**
     * RBAC-5: Revoking webgis.view from admin blocks GET /internal/dinas with HTTP 403.
     */
    public function test_rbac5_revoking_webgis_view_blocks_internal_dinas_portal(): void
    {
        $admin = $this->createUserWithRole('admin');
        $this->revokeRolePermissions('admin', ['webgis.view']);

        $this->actingAs($admin)
            ->get('/internal/dinas')
            ->assertStatus(403);
    }

    /**
     * RBAC-6: Admin with ews.manage_threshold ON and ews.recalculate OFF can save thresholds
     * (200 with recalculated: false, recalculation_summary: null), while kalkulasi-ulang returns 403.
     */
    public function test_rbac6_ews_recalculate_permission_is_separated_from_manage_threshold(): void
    {
        $admin = $this->createUserWithRole('admin');
        $this->grantRolePermissions('admin', ['ews.manage_threshold']);
        $this->revokeRolePermissions('admin', ['ews.recalculate']);

        $param = ParameterZonasi::orderBy('id')->firstOrFail();

        $updateResponse = $this->actingAs($admin)->putJson('/api/v1/internal/admin/ews/parameter', [
            'id' => $param->id,
            'ambang_kuning_maks' => 12,
            'ambang_merah_min' => 15,
            'jendela_hari_aktif' => 30,
        ]);

        $updateResponse->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'recalculated' => false,
                'recalculation_summary' => null,
            ]);

        $freshParam = $param->fresh();
        $this->assertSame(12, (int) $freshParam->ambang_kuning_maks);
        $this->assertSame(15, (int) $freshParam->ambang_merah_min);

        $this->actingAs($admin)
            ->postJson('/api/v1/internal/admin/ews/kalkulasi-ulang')
            ->assertStatus(403);
    }

    /**
     * GET /api/v1/internal/admin/produksi filters by kategori_produksi_id and search server-side.
     */
    public function test_produksi_index_filters_by_kategori_and_search_server_side(): void
    {
        $superadmin = $this->createUserWithRole('superadmin');

        // 1. Filter by kategori_produksi_id=1 (Daging)
        $dagingResponse = $this->actingAs($superadmin)
            ->getJson('/api/v1/internal/admin/produksi?kategori_produksi_id=1');

        $dagingResponse->assertStatus(200);
        $dagingTotal = (int) $dagingResponse->json('total');
        $dagingItems = $dagingResponse->json('data');

        $this->assertGreaterThan(0, $dagingTotal, 'Expected total > 0 for kategori_produksi_id=1 (Daging).');
        $this->assertIsArray($dagingItems);
        $this->assertNotEmpty($dagingItems);

        foreach ($dagingItems as $item) {
            $this->assertSame(1, (int) ($item['kategori_produksi_id'] ?? 0));
        }

        // 2. Filter by kategori_produksi_id=2 (Susu)
        $susuResponse = $this->actingAs($superadmin)
            ->getJson('/api/v1/internal/admin/produksi?kategori_produksi_id=2');

        $susuResponse->assertStatus(200);
        $susuTotal = (int) $susuResponse->json('total');
        $susuItems = $susuResponse->json('data');

        $this->assertGreaterThan(0, $susuTotal, 'Expected total > 0 for kategori_produksi_id=2 (Susu).');
        $this->assertIsArray($susuItems);
        $this->assertNotEmpty($susuItems);

        foreach ($susuItems as $item) {
            $this->assertSame(2, (int) ($item['kategori_produksi_id'] ?? 0));
        }

        // 3. Filter by search=sapi (case-insensitive across komoditas/desa/kecamatan/kategori)
        $searchResponse = $this->actingAs($superadmin)
            ->getJson('/api/v1/internal/admin/produksi?search=sapi');

        $searchResponse->assertStatus(200);
        $searchTotal = (int) $searchResponse->json('total');
        $searchItems = $searchResponse->json('data');

        $this->assertGreaterThan(0, $searchTotal, 'Expected total > 0 for search=sapi.');
        $this->assertIsArray($searchItems);
        $this->assertNotEmpty($searchItems);

        foreach ($searchItems as $item) {
            $haystack = mb_strtolower(implode(' ', [
                (string) ($item['komoditas']['nama'] ?? ''),
                (string) ($item['komoditas']['kode'] ?? ''),
                (string) ($item['desa']['nama_desa'] ?? ''),
                (string) ($item['desa']['kecamatan']['nama_kecamatan'] ?? ''),
                (string) ($item['kategori_produksi']['nama'] ?? ''),
            ]), 'UTF-8');

            $this->assertStringContainsString(
                'sapi',
                $haystack,
                'Every returned produksi item for search=sapi must match "sapi" in komoditas, desa, kecamatan, or kategori.'
            );
        }
    }
}
