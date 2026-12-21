<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Desa;
use App\Models\Kecamatan;
use App\Models\Komoditas;
use App\Models\Penyakit;
use App\Models\PopulasiTernak;
use App\Models\User;
use App\Services\PermissionService;
use App\Services\SystemGovernanceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class AuditLogRemediationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        (new PermissionService)->clearPermissionCache();
        SystemGovernanceService::resetTableCheckCache();
        app(SystemGovernanceService::class)->setMaintenance(false);
    }

    protected function tearDown(): void
    {
        app(SystemGovernanceService::class)->setMaintenance(false);
        (new PermissionService)->clearPermissionCache();
        Cache::flush();
        SystemGovernanceService::resetTableCheckCache();

        parent::tearDown();
    }

    private function createSuperadmin(array $overrides = []): User
    {
        return $this->createUserWithRole('superadmin', $overrides);
    }

    private function createUserWithRole(string $role, array $overrides = []): User
    {
        $unique = str_replace('.', '', uniqid('', true));

        return User::create(array_merge([
            'name' => ucfirst($role).' Audit '.$unique,
            'nama' => ucfirst($role).' Audit '.$unique,
            'email' => 'audit_'.$role.'_'.$unique.'@ternakverse.test',
            'password' => 'Password123!',
            'role' => $role,
            'aktif' => true,
        ], $overrides));
    }

    public function test_survey_quarterly_store_and_reset_record_non_null_old_values_in_audit_logs(): void
    {
        $superadmin = $this->createSuperadmin();
        $kecamatan = Kecamatan::whereHas('desa')->orderBy('id')->firstOrFail();
        $desa = Desa::where('kecamatan_id', $kecamatan->id)->orderBy('id')->firstOrFail();
        $sapiPotong = Komoditas::where('kode', 'SAPI_POTONG')->firstOrFail();
        Penyakit::where('kode', 'PMK')->firstOrFail();

        $tahun = 2034;
        $triwulan = 3;

        PopulasiTernak::updateOrCreate(
            [
                'desa_id' => $desa->id,
                'komoditas_id' => $sapiPotong->id,
                'tahun' => $tahun,
                'triwulan' => $triwulan,
            ],
            [
                'jumlah_jantan' => 12,
                'jumlah_betina' => 18,
            ]
        );

        $storeResponse = $this->actingAs($superadmin)
            ->postJson('/admin/api/survey-quarterly', [
                'nama' => $kecamatan->nama_kecamatan,
                'kode_kec' => $kecamatan->kode_kecamatan,
                'desa_id' => $desa->id,
                'tahun' => $tahun,
                'triwulan' => $triwulan,
                'sapi_potong' => 50,
                'pmk' => 2,
            ]);

        $storeResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $storeLog = AuditLog::where('user_id', $superadmin->id)
            ->where('action', 'UPDATE')
            ->where('table_name', 'populasi_ternak')
            ->where('record_id', $kecamatan->id)
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($storeLog);
        $this->assertIsArray($storeLog->old_values);
        $this->assertNotEmpty($storeLog->old_values);
        $this->assertSame((int) $kecamatan->id, $storeLog->old_values['kecamatan_id']);
        $this->assertSame((int) $desa->id, $storeLog->old_values['desa_id']);
        $this->assertSame($tahun, $storeLog->old_values['tahun']);
        $this->assertSame($triwulan, $storeLog->old_values['triwulan']);
        $this->assertArrayHasKey('populasi', $storeLog->old_values);
        $this->assertNotEmpty($storeLog->old_values['populasi']);

        $resetResponse = $this->actingAs($superadmin)
            ->postJson('/admin/api/survey-quarterly/reset', [
                'kecamatan_id' => $kecamatan->id,
                'desa_id' => $desa->id,
                'tahun' => $tahun,
                'triwulan' => $triwulan,
            ]);

        $resetResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $resetLog = AuditLog::where('user_id', $superadmin->id)
            ->where('action', 'DELETE')
            ->where('table_name', 'populasi_ternak')
            ->where('record_id', $kecamatan->id)
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($resetLog);
        $this->assertIsArray($resetLog->old_values);
        $this->assertNotEmpty($resetLog->old_values);
        $this->assertSame((int) $kecamatan->id, $resetLog->old_values['kecamatan_id']);
        $this->assertSame((int) $desa->id, $resetLog->old_values['desa_id']);
        $this->assertArrayHasKey('populasi', $resetLog->old_values);
        $this->assertNotEmpty($resetLog->old_values['populasi']);
    }

    public function test_governance_index_audit_logs_returns_meta_including_when_empty(): void
    {
        $superadmin = $this->createSuperadmin();
        $missingToken = 'NO_SUCH_AUDIT_TOKEN_'.uniqid('', true);

        $emptyResponse = $this->actingAs($superadmin)
            ->getJson('/admin/api/governance/audit-logs?search='.urlencode($missingToken));

        $emptyResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(0, 'data')
            ->assertJsonStructure([
                'status',
                'data',
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonPath('meta.total', 0);

        AuditLog::create([
            'user_id' => $superadmin->id,
            'action' => 'GOV_META_TEST',
            'table_name' => 'system_settings',
            'record_id' => 1,
            'ip_address' => '10.10.10.1',
            'created_at' => now(),
        ]);

        $populatedResponse = $this->actingAs($superadmin)
            ->getJson('/admin/api/governance/audit-logs?action=GOV_META_TEST&per_page=10');

        $populatedResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.last_page', 1);
    }

    public function test_governance_index_audit_logs_searches_fields_case_insensitively_and_escapes_wildcards(): void
    {
        $unique = str_replace('.', '', uniqid('', true));
        $superadmin = $this->createSuperadmin([
            'nama' => 'Drh. Siti_Audit '.$unique,
            'email' => 'siti_'.$unique.'@ternakverse.test',
        ]);

        $otherUser = $this->createSuperadmin([
            'nama' => 'Plain User '.$unique,
            'email' => 'plain_'.$unique.'@ternakverse.test',
        ]);

        $literalLog = AuditLog::create([
            'user_id' => $superadmin->id,
            'action' => 'PCT_100%_ACT_'.$unique,
            'table_name' => 'tbl_special_'.$unique,
            'record_id' => 10,
            'ip_address' => '192.168.77.88',
            'created_at' => now(),
        ]);

        $decoyLog = AuditLog::create([
            'user_id' => $otherUser->id,
            'action' => 'PCTX100XACTX'.$unique,
            'table_name' => 'tblxspecialx'.$unique,
            'record_id' => 11,
            'ip_address' => '10.20.30.40',
            'created_at' => now(),
        ]);

        // Search by literal % and _ (must not match decoyLog)
        $resLiteral = $this->actingAs($superadmin)
            ->getJson('/admin/api/governance/audit-logs?search='.urlencode('pct_100%_act_'.$unique));
        $resLiteral->assertOk();
        $idsLiteral = collect($resLiteral->json('data'))->pluck('id')->all();
        $this->assertContains($literalLog->id, $idsLiteral);
        $this->assertNotContains($decoyLog->id, $idsLiteral);

        // Search by table_name case-insensitively
        $resTable = $this->actingAs($superadmin)
            ->getJson('/admin/api/governance/audit-logs?search='.urlencode('TBL_SPECIAL_'.$unique));
        $resTable->assertOk();
        $this->assertSame([$literalLog->id], collect($resTable->json('data'))->pluck('id')->all());

        // Search by ip_address
        $resIp = $this->actingAs($superadmin)
            ->getJson('/admin/api/governance/audit-logs?search=192.168.77.88');
        $resIp->assertOk();
        $this->assertContains($literalLog->id, collect($resIp->json('data'))->pluck('id')->all());

        // Search by related user nama (case-insensitive)
        $resNama = $this->actingAs($superadmin)
            ->getJson('/admin/api/governance/audit-logs?search='.urlencode('siti_audit '.$unique));
        $resNama->assertOk();
        $this->assertSame([$literalLog->id], collect($resNama->json('data'))->pluck('id')->all());

        // Search by related user email (case-insensitive)
        $resEmail = $this->actingAs($superadmin)
            ->getJson('/admin/api/governance/audit-logs?search='.urlencode('SITI_'.$unique.'@TERNAKVERSE.TEST'));
        $resEmail->assertOk();
        $this->assertSame([$literalLog->id], collect($resEmail->json('data'))->pluck('id')->all());
    }

    public function test_governance_index_audit_logs_returns_422_on_invalid_validation_and_500_without_trace_on_throwable(): void
    {
        $superadmin = $this->createSuperadmin();

        $this->actingAs($superadmin)
            ->getJson('/admin/api/governance/audit-logs?search[]=invalid')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['search']);

        $this->actingAs($superadmin)
            ->getJson('/admin/api/governance/audit-logs?user_id=not-an-integer')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['user_id']);

        Schema::partialMock()
            ->shouldReceive('hasTable')
            ->with('audit_logs')
            ->once()
            ->andThrow(new \RuntimeException('Simulated DB failure: secret_dsn=postgres://leak_trace'));

        $errorResponse = $this->actingAs($superadmin)
            ->getJson('/admin/api/governance/audit-logs');

        $errorResponse->assertStatus(500)
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Gagal memuat data audit logs.',
            ]);

        $rawContent = (string) $errorResponse->getContent();
        $this->assertStringNotContainsString('RuntimeException', $rawContent);
        $this->assertStringNotContainsString('secret_dsn', $rawContent);
        $this->assertStringNotContainsString('trace', $rawContent);
    }

    public function test_admin_audit_log_index_filters_by_search_action_wildcards_module_and_rejects_excess_wildcards(): void
    {
        $superadmin = $this->createSuperadmin();
        $unique = strtoupper(str_replace('.', '', uniqid('', true)));

        $configLog = AuditLog::create([
            'user_id' => $superadmin->id,
            'action' => 'CONFIG_CHANGE_'.$unique,
            'table_name' => 'system_settings',
            'record_id' => 101,
            'ip_address' => '127.0.0.10',
            'created_at' => now(),
        ]);

        $loginLog = AuditLog::create([
            'user_id' => $superadmin->id,
            'action' => 'LOGIN_SUCCESS_'.$unique,
            'table_name' => 'users',
            'record_id' => $superadmin->id,
            'ip_address' => '127.0.0.11',
            'created_at' => now(),
        ]);

        // Exact action + module filter + Inertia props check
        $this->withoutVite()
            ->actingAs($superadmin)
            ->get('/admin/audit-logs?action='.urlencode('CONFIG_CHANGE_'.$unique).'&module=system_settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/AuditLogs', false)
                ->where('filters.action', 'CONFIG_CHANGE_'.$unique)
                ->where('filters.module', 'system_settings')
                ->where('filters.search', '')
                ->has('logs.data', 1)
                ->where('logs.data.0.id', $configLog->id)
            );

        // Prefix wildcard CONFIG_*
        $this->withoutVite()
            ->actingAs($superadmin)
            ->get('/admin/audit-logs?action=CONFIG_*&search='.urlencode($unique))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/AuditLogs', false)
                ->has('logs.data', 1)
                ->where('logs.data.0.id', $configLog->id)
            );

        // Prefix wildcard LOGIN*
        $this->withoutVite()
            ->actingAs($superadmin)
            ->get('/admin/audit-logs?action=LOGIN*&search='.urlencode($unique))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/AuditLogs', false)
                ->has('logs.data', 1)
                ->where('logs.data.0.id', $loginLog->id)
            );

        // Reject >2 wildcards with 422
        $this->actingAs($superadmin)
            ->getJson('/admin/audit-logs?action=CONFIG*A*B*C')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['action']);
    }

    public function test_admin_audit_log_index_paginates_at_most_30_per_page_with_page_urls_and_filters(): void
    {
        $superadmin = $this->createSuperadmin();
        $unique = strtoupper(str_replace('.', '', uniqid('', true)));

        for ($i = 1; $i <= 35; $i++) {
            AuditLog::create([
                'user_id' => $superadmin->id,
                'action' => 'PAGINATE_'.$unique,
                'table_name' => 'populasi_ternak',
                'record_id' => $i,
                'ip_address' => '127.0.0.1',
                'created_at' => now()->subSeconds(40 - $i),
            ]);
        }

        // Page 1
        $this->withoutVite()
            ->actingAs($superadmin)
            ->get('/admin/audit-logs?action='.urlencode('PAGINATE_'.$unique))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/AuditLogs', false)
                ->has('logs.data', 30)
                ->where('logs.current_page', 1)
                ->where('logs.last_page', 2)
                ->where('logs.per_page', 30)
                ->where('logs.total', 35)
                ->where('logs.prev_page_url', null)
                ->where('logs.next_page_url', fn ($url) => is_string($url) && str_contains($url, 'page=2'))
                ->where('filters.action', 'PAGINATE_'.$unique)
            );

        // Page 2
        $this->withoutVite()
            ->actingAs($superadmin)
            ->get('/admin/audit-logs?action='.urlencode('PAGINATE_'.$unique).'&page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/AuditLogs', false)
                ->has('logs.data', 5)
                ->where('logs.current_page', 2)
                ->where('logs.prev_page_url', fn ($url) => is_string($url) && str_contains($url, 'page=1'))
                ->where('logs.next_page_url', null)
            );
    }

    public function test_internal_admin_audit_logs_clamps_per_page_and_returns_lightweight_projection(): void
    {
        $superadmin = $this->createSuperadmin();
        $unique = strtoupper(str_replace('.', '', uniqid('', true)));

        for ($i = 1; $i <= 3; $i++) {
            AuditLog::create([
                'user_id' => $superadmin->id,
                'action' => 'LIGHTWEIGHT_'.$unique.'_'.$i,
                'table_name' => 'system_settings',
                'record_id' => $i,
                'old_values' => ['secret_old' => 'heavy_payload_'.$i],
                'new_values' => ['secret_new' => 'heavy_payload_'.$i],
                'ip_address' => '127.0.0.1',
                'user_agent' => 'TernakVerseTestAgent/1.0',
                'created_at' => now(),
            ]);
        }

        // ?per_page=10 returns per_page: 10 and <= 10 items + lightweight projection
        $res10 = $this->actingAs($superadmin)
            ->getJson('/api/v1/internal/admin/audit-logs?per_page=10');

        $res10->assertOk()
            ->assertJsonPath('per_page', 10);

        $rows = $res10->json('data');
        $this->assertIsArray($rows);
        $this->assertNotEmpty($rows);
        $this->assertLessThanOrEqual(10, count($rows));

        $firstRow = $rows[0];
        foreach (['id', 'user_id', 'action', 'table_name', 'record_id', 'created_at', 'user'] as $expectedKey) {
            $this->assertArrayHasKey($expectedKey, $firstRow);
        }
        $this->assertIsArray($firstRow['user']);
        foreach (['id', 'nama', 'email'] as $userKey) {
            $this->assertArrayHasKey($userKey, $firstRow['user']);
        }
        foreach (['old_values', 'new_values', 'user_agent'] as $omittedKey) {
            $this->assertArrayNotHasKey($omittedKey, $firstRow);
        }

        // Clamping & invalid per_page fallback
        $this->actingAs($superadmin)
            ->getJson('/api/v1/internal/admin/audit-logs?per_page=0')
            ->assertOk()
            ->assertJsonPath('per_page', 1);

        $this->actingAs($superadmin)
            ->getJson('/api/v1/internal/admin/audit-logs?per_page=999')
            ->assertOk()
            ->assertJsonPath('per_page', 100);

        $this->actingAs($superadmin)
            ->getJson('/api/v1/internal/admin/audit-logs?per_page[]=10')
            ->assertOk()
            ->assertJsonPath('per_page', 50);

        $this->actingAs($superadmin)
            ->getJson('/api/v1/internal/admin/audit-logs?per_page=abc')
            ->assertOk()
            ->assertJsonPath('per_page', 50);
    }

    public function test_internal_admin_audit_logs_forbids_non_superadmin_roles(): void
    {
        $admin = $this->createUserWithRole('admin');
        $staff = $this->createUserWithRole('staff');

        $this->actingAs($admin)
            ->getJson('/api/v1/internal/admin/audit-logs')
            ->assertStatus(403);

        $this->actingAs($staff)
            ->getJson('/api/v1/internal/admin/audit-logs')
            ->assertStatus(403);
    }

    public function test_paket_b_and_c_source_contracts_are_satisfied(): void
    {
        // AdminPortal.vue: < 500 lines, KeepAlive :max="4", AdminCreateTab outside KeepAlive
        $adminPortalPath = base_path('resources/js/Pages/Internal/AdminPortal.vue');
        $adminPortalLines = file($adminPortalPath, FILE_IGNORE_NEW_LINES);
        $this->assertIsArray($adminPortalLines);
        $this->assertLessThan(500, count($adminPortalLines));

        $adminPortal = file_get_contents($adminPortalPath);
        $this->assertIsString($adminPortal);
        $this->assertStringContainsString('<KeepAlive', $adminPortal);
        $this->assertStringContainsString(':max="4"', $adminPortal);
        $this->assertStringContainsString('<AdminCreateTab', $adminPortal);

        $createTabPos = strpos($adminPortal, '<AdminCreateTab');
        $keepAlivePos = strpos($adminPortal, '<KeepAlive');
        $keepAliveEndPos = strpos($adminPortal, '</KeepAlive>');
        $this->assertIsInt($createTabPos);
        $this->assertIsInt($keepAlivePos);
        $this->assertIsInt($keepAliveEndPos);
        $this->assertTrue(
            $createTabPos < $keepAlivePos || $createTabPos > $keepAliveEndPos,
            'AdminCreateTab must be rendered outside KeepAlive.'
        );

        // LeafletWebGisMap.vue: no deep: true, uses requestAnimationFrame and invalidateSize()
        $leafletMap = file_get_contents(base_path('resources/js/components/ternakverse/LeafletWebGisMap.vue'));
        $this->assertIsString($leafletMap);
        $this->assertDoesNotMatchRegularExpression('/\bdeep\s*:\s*true\b/', $leafletMap);
        $this->assertStringContainsString('requestAnimationFrame', $leafletMap);
        $this->assertStringContainsString('invalidateSize()', $leafletMap);

        // useAdminGovernance.ts: defines loadedSubTabs and loadSubTab
        $governanceComposable = file_get_contents(base_path('resources/js/composables/ternakverse/admin/useAdminGovernance.ts'));
        $this->assertIsString($governanceComposable);
        $this->assertStringContainsString('loadedSubTabs', $governanceComposable);
        $this->assertStringContainsString('loadSubTab', $governanceComposable);

        // AdminSidebarNav.vue: master_data in SA badge checks and Riwayat Aktivitas label
        $sidebarNav = file_get_contents(base_path('resources/js/components/ternakverse/admin/AdminSidebarNav.vue'));
        $this->assertIsString($sidebarNav);
        $this->assertStringContainsString("item.id === 'master_data'", $sidebarNav);
        $this->assertStringContainsString('Riwayat Aktivitas', $sidebarNav);
    }

    public function test_use_admin_portal_defaults_dashboard_map_fetch_to_all_while_initializing_survey_triwulan_dynamically(): void
    {
        $composablePath = base_path('resources/js/composables/ternakverse/admin/useAdminPortal.ts');
        $source = file_get_contents($composablePath);
        $this->assertIsString($source);

        // Dashboard map triwulan defaults to 'all' while survey creation initializes dynamically to the current quarter
        $this->assertMatchesRegularExpression(
            "/const\s+dashboardTriwulan\s*=\s*ref<[^>]+>\('all'\);/",
            $source,
            'dashboardTriwulan must default to "all" for dashboard map fetches.'
        );
        $this->assertMatchesRegularExpression(
            '/const\s+selectedTriwulan\s*=\s*ref<string>\(`TW\$\{Math\.floor\(new\s+Date\(\)\.getMonth\(\)\s*\/\s*3\)\s*\+\s*1\}`\);/',
            $source,
            'selectedTriwulan must initialize dynamically to the current quarter (TW${Math.floor(new Date().getMonth() / 3) + 1}) for survey creation.'
        );

        // fetchKecamatanByYear defaults to dashboardTriwulan.value and omits triwulan param for 'all'
        $this->assertStringContainsString(
            'triwulan: string | number = dashboardTriwulan.value',
            $source
        );
        $this->assertStringContainsString(
            "trimmedTriwulan !== '' && trimmedTriwulan !== 'all' && trimmedTriwulan !== 'semua'",
            $source
        );

        // Mounted and reactive map fetches use dashboardTriwulan; survey form creation uses selectedTriwulan
        $this->assertStringContainsString(
            'watch([activeYearFilter, dashboardTriwulan, dataVersion]',
            $source
        );
        $this->assertStringContainsString(
            'fetchKecamatanByYear(activeYearFilter.value, dashboardTriwulan.value)',
            $source
        );
        $this->assertStringContainsString(
            'triwulan: parseTriwulanNumber(selectedTriwulan.value)',
            $source
        );
        $this->assertStringContainsString(
            'dashboardTriwulan,',
            $source
        );
    }
}
