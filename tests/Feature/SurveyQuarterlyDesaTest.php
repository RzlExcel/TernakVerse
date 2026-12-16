<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Desa;
use App\Models\KasusPenyakit;
use App\Models\Kecamatan;
use App\Models\Komoditas;
use App\Models\Penyakit;
use App\Models\Permission;
use App\Models\PopulasiTernak;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionService;
use App\Services\SystemGovernanceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SurveyQuarterlyDesaTest extends TestCase
{
    use DatabaseTransactions;

    private const TEST_YEAR = 2033;

    private const TEST_QUARTER = 2;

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
            'nama' => 'Survey Desa Test '.strtoupper($role),
            'email' => 'survey_desa_'.$role.'_'.uniqid('', true).'@ternakverse.test',
            'password' => 'Password123!',
            'role' => $role,
            'aktif' => true,
        ]);
    }

    /**
     * Replace all role permissions for a role inside the current DB transaction.
     *
     * @param  list<string>  $permissionSlugs
     */
    private function setExactRolePermissions(string $roleSlug, array $permissionSlugs): void
    {
        $role = Role::where('slug', $roleSlug)->firstOrFail();

        DB::table('role_permissions')
            ->where('role_id', $role->id)
            ->delete();

        if ($permissionSlugs !== []) {
            $permissionIds = Permission::whereIn('slug', $permissionSlugs)->pluck('id')->all();
            $this->assertCount(
                count($permissionSlugs),
                $permissionIds,
                'Every requested permission slug must exist in the permissions table.'
            );

            foreach ($permissionIds as $permissionId) {
                DB::table('role_permissions')->insert([
                    'role_id' => $role->id,
                    'permission_id' => $permissionId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        (new PermissionService)->clearPermissionCache();
    }

    /**
     * Pick a kecamatan with at least two desas, plus a distinct sibling kecamatan with at least one desa.
     *
     * @return array{kecamatan: Kecamatan, desaA: Desa, desaB: Desa, otherKecamatan: Kecamatan, otherDesa: Desa}
     */
    private function resolveFixtureLocations(): array
    {
        $kecamatan = Kecamatan::whereHas('desa', null, '>=', 2)
            ->orderBy('id')
            ->firstOrFail();

        $desas = Desa::where('kecamatan_id', $kecamatan->id)
            ->orderBy('id')
            ->take(2)
            ->get();

        $this->assertCount(2, $desas, 'Selected kecamatan must have at least two desas.');

        $otherKecamatan = Kecamatan::where('id', '!=', $kecamatan->id)
            ->whereHas('desa')
            ->orderBy('id')
            ->firstOrFail();

        $otherDesa = Desa::where('kecamatan_id', $otherKecamatan->id)
            ->orderBy('id')
            ->firstOrFail();

        return [
            'kecamatan' => $kecamatan,
            'desaA' => $desas[0],
            'desaB' => $desas[1],
            'otherKecamatan' => $otherKecamatan,
            'otherDesa' => $otherDesa,
        ];
    }

    /**
     * Remove any pre-existing survey rows for the given desa IDs and period inside the current transaction.
     *
     * @param  list<int>  $desaIds
     */
    private function clearSurveyPeriod(array $desaIds, int $tahun, int $triwulan): void
    {
        PopulasiTernak::whereIn('desa_id', $desaIds)
            ->where('tahun', $tahun)
            ->where('triwulan', $triwulan)
            ->delete();

        KasusPenyakit::whereIn('desa_id', $desaIds)
            ->where('tahun', $tahun)
            ->where('triwulan', $triwulan)
            ->delete();
    }

    public function test_get_survey_quarterly_desa_rejects_unauthenticated_and_unauthorized_users_on_both_endpoints(): void
    {
        $locations = $this->resolveFixtureLocations();
        $query = http_build_query(['kecamatan_id' => $locations['kecamatan']->id]);

        $endpoints = [
            '/admin/api/survey-quarterly/desa?'.$query,
            '/api/v1/internal/admin/survey-quarterly/desa?'.$query,
        ];

        foreach ($endpoints as $url) {
            $guestJson = $this->getJson($url);
            $this->assertContains($guestJson->getStatusCode(), [401, 302], "Guest JSON call to {$url} must be rejected.");

            $guestWeb = $this->get($url);
            $this->assertContains($guestWeb->getStatusCode(), [401, 302], "Guest call to {$url} must be rejected.");
        }

        $adminWithoutSurveyPerms = $this->createUserWithRole('admin');
        $this->setExactRolePermissions('admin', ['production.view']);

        foreach ($endpoints as $url) {
            $this->actingAs($adminWithoutSurveyPerms)
                ->getJson($url)
                ->assertStatus(403);
        }

        $staffUser = $this->createUserWithRole('staff');
        foreach ($endpoints as $url) {
            $this->actingAs($staffUser)
                ->getJson($url)
                ->assertStatus(403);
        }
    }

    public function test_get_survey_quarterly_desa_returns_population_only_for_population_update_only_admin_on_both_endpoints(): void
    {
        $locations = $this->resolveFixtureLocations();
        $kecamatan = $locations['kecamatan'];
        $desaB = $locations['desaB'];

        $kecamatan->update(['luas_hmt_ha' => 412.5]);
        $this->clearSurveyPeriod([(int) $desaB->id], self::TEST_YEAR, self::TEST_QUARTER);

        $sapiPotong = Komoditas::where('kode', 'SAPI_POTONG')->firstOrFail();
        $kambing = Komoditas::where('kode', 'KAMBING')->firstOrFail();
        $pmk = Penyakit::where('kode', 'PMK')->firstOrFail();

        PopulasiTernak::create([
            'desa_id' => $desaB->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'jumlah_jantan' => 45,
            'jumlah_betina' => 55,
        ]);

        PopulasiTernak::create([
            'desa_id' => $desaB->id,
            'komoditas_id' => $kambing->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'jumlah_jantan' => 14,
            'jumlah_betina' => 26,
        ]);

        KasusPenyakit::create([
            'desa_id' => $desaB->id,
            'penyakit_id' => $pmk->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'tanggal_laporan' => '2033-06-15',
            'kasus_positif' => 9,
            'kasus_suspek' => 2,
            'kasus_sembuh' => 1,
            'kasus_mati' => 0,
            'potong_bersyarat' => 0,
        ]);

        $admin = $this->createUserWithRole('admin');
        $this->setExactRolePermissions('admin', ['population.update']);

        $expectedOrderedNames = DB::table('desa')
            ->where('kecamatan_id', $kecamatan->id)
            ->orderBy('nama_desa')
            ->pluck('nama_desa')
            ->map(fn ($name) => (string) $name)
            ->all();

        $listOnlyQuery = http_build_query(['kecamatan_id' => $kecamatan->id]);
        $listResponse = $this->actingAs($admin)
            ->getJson('/admin/api/survey-quarterly/desa?'.$listOnlyQuery)
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.kecamatan.id', (int) $kecamatan->id)
            ->assertJsonPath('data.selected_desa', null)
            ->assertJsonPath('data.existing', null);

        $this->assertEqualsWithDelta(412.5, (float) $listResponse->json('data.kecamatan.luas_hmt_ha'), 0.0001);
        $actualNames = array_map(
            fn (array $item): string => (string) $item['nama_desa'],
            $listResponse->json('data.desa_list')
        );
        $this->assertSame($expectedOrderedNames, $actualNames);

        $detailQuery = http_build_query([
            'kecamatan_id' => $kecamatan->id,
            'desa_id' => $desaB->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ]);

        foreach (['/admin/api/survey-quarterly/desa', '/api/v1/internal/admin/survey-quarterly/desa'] as $path) {
            $detailResponse = $this->actingAs($admin)
                ->getJson($path.'?'.$detailQuery)
                ->assertStatus(200)
                ->assertJsonPath('status', 'success')
                ->assertJsonPath('data.selected_desa.id', (int) $desaB->id)
                ->assertJsonPath('data.existing.has_record', true)
                ->assertJsonPath('data.existing.has_population_record', true)
                ->assertJsonPath('data.existing.has_disease_record', null)
                ->assertJsonPath('data.existing.sapi_potong', 100)
                ->assertJsonPath('data.existing.kambing', 40)
                ->assertJsonPath('data.existing.domba', 0);

            $existing = $detailResponse->json('data.existing');
            $this->assertArrayNotHasKey('pmk', $existing);
            $this->assertArrayNotHasKey('lsd', $existing);
            $this->assertArrayNotHasKey('zona', $existing);
            $this->assertArrayNotHasKey('total_kasus_aktif', $existing);
        }
    }

    public function test_get_survey_quarterly_desa_returns_disease_only_for_disease_update_only_admin_on_both_endpoints(): void
    {
        $locations = $this->resolveFixtureLocations();
        $kecamatan = $locations['kecamatan'];
        $desaB = $locations['desaB'];

        $this->clearSurveyPeriod([(int) $desaB->id], self::TEST_YEAR, self::TEST_QUARTER);

        $sapiPotong = Komoditas::where('kode', 'SAPI_POTONG')->firstOrFail();
        $pmk = Penyakit::where('kode', 'PMK')->firstOrFail();
        $lsd = Penyakit::where('kode', 'LSD')->firstOrFail();

        PopulasiTernak::create([
            'desa_id' => $desaB->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'jumlah_jantan' => 30,
            'jumlah_betina' => 70,
        ]);

        KasusPenyakit::create([
            'desa_id' => $desaB->id,
            'penyakit_id' => $pmk->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'tanggal_laporan' => '2033-06-15',
            'kasus_positif' => 10,
            'kasus_suspek' => 3,
            'kasus_sembuh' => 2,
            'kasus_mati' => 1,
            'potong_bersyarat' => 0,
        ]);

        KasusPenyakit::create([
            'desa_id' => $desaB->id,
            'penyakit_id' => $lsd->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'tanggal_laporan' => '2033-06-15',
            'kasus_positif' => 4,
            'kasus_suspek' => 1,
            'kasus_sembuh' => 1,
            'kasus_mati' => 0,
            'potong_bersyarat' => 0,
        ]);

        $admin = $this->createUserWithRole('admin');
        $this->setExactRolePermissions('admin', ['disease.update']);

        $query = http_build_query([
            'kecamatan_id' => $kecamatan->id,
            'desa_id' => $desaB->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ]);

        foreach (['/admin/api/survey-quarterly/desa', '/api/v1/internal/admin/survey-quarterly/desa'] as $path) {
            $response = $this->actingAs($admin)
                ->getJson($path.'?'.$query)
                ->assertStatus(200)
                ->assertJsonPath('status', 'success')
                ->assertJsonPath('data.existing.has_record', true)
                ->assertJsonPath('data.existing.has_population_record', null)
                ->assertJsonPath('data.existing.has_disease_record', true)
                ->assertJsonPath('data.existing.pmk', 10)
                ->assertJsonPath('data.existing.pmk_suspek', 3)
                ->assertJsonPath('data.existing.pmk_sembuh', 2)
                ->assertJsonPath('data.existing.pmk_mati', 1)
                ->assertJsonPath('data.existing.pmk_aktif', 10)
                ->assertJsonPath('data.existing.lsd', 4)
                ->assertJsonPath('data.existing.lsd_aktif', 4)
                ->assertJsonPath('data.existing.total_kasus_aktif', 14);

            $existing = $response->json('data.existing');
            $this->assertContains($existing['zona'], ['Aman', 'Waspada', 'Bahaya']);
            $this->assertArrayNotHasKey('sapi_potong', $existing);
            $this->assertArrayNotHasKey('sapi_perah', $existing);
            $this->assertArrayNotHasKey('kambing', $existing);
            $this->assertArrayNotHasKey('domba', $existing);
            $this->assertArrayNotHasKey('ayam_broiler', $existing);
            $this->assertArrayNotHasKey('ayam_petelur', $existing);
        }
    }

    public function test_get_survey_quarterly_desa_rejects_cross_kecamatan_desa_and_missing_period(): void
    {
        $locations = $this->resolveFixtureLocations();
        $superadmin = $this->createUserWithRole('superadmin');

        $crossQuery = http_build_query([
            'kecamatan_id' => $locations['kecamatan']->id,
            'desa_id' => $locations['otherDesa']->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ]);

        $this->actingAs($superadmin)
            ->getJson('/admin/api/survey-quarterly/desa?'.$crossQuery)
            ->assertStatus(422);

        $missingBoth = http_build_query([
            'kecamatan_id' => $locations['kecamatan']->id,
            'desa_id' => $locations['desaA']->id,
        ]);
        $this->actingAs($superadmin)
            ->getJson('/admin/api/survey-quarterly/desa?'.$missingBoth)
            ->assertStatus(422);

        $missingTriwulan = http_build_query([
            'kecamatan_id' => $locations['kecamatan']->id,
            'desa_id' => $locations['desaA']->id,
            'tahun' => self::TEST_YEAR,
        ]);
        $this->actingAs($superadmin)
            ->getJson('/admin/api/survey-quarterly/desa?'.$missingTriwulan)
            ->assertStatus(422);

        $missingTahun = http_build_query([
            'kecamatan_id' => $locations['kecamatan']->id,
            'desa_id' => $locations['desaA']->id,
            'triwulan' => self::TEST_QUARTER,
        ]);
        $this->actingAs($superadmin)
            ->getJson('/admin/api/survey-quarterly/desa?'.$missingTahun)
            ->assertStatus(422);
    }

    public function test_get_survey_quarterly_desa_returns_truthful_zeros_without_fallback_and_exact_sums_when_recorded(): void
    {
        $locations = $this->resolveFixtureLocations();
        $kecamatan = $locations['kecamatan'];
        $desaA = $locations['desaA'];
        $desaB = $locations['desaB'];

        $this->clearSurveyPeriod([(int) $desaA->id, (int) $desaB->id], self::TEST_YEAR, self::TEST_QUARTER);
        $this->clearSurveyPeriod([(int) $desaB->id], self::TEST_YEAR, 1);
        $this->clearSurveyPeriod([(int) $desaB->id], self::TEST_YEAR - 1, self::TEST_QUARTER);

        $sapiPotong = Komoditas::where('kode', 'SAPI_POTONG')->firstOrFail();
        $kambing = Komoditas::where('kode', 'KAMBING')->firstOrFail();
        $pmk = Penyakit::where('kode', 'PMK')->firstOrFail();
        $lsd = Penyakit::where('kode', 'LSD')->firstOrFail();

        // Seed adjacent quarter, prior year on Desa B, and same period on sibling Desa A
        PopulasiTernak::create([
            'desa_id' => $desaB->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => 1,
            'jumlah_jantan' => 90,
            'jumlah_betina' => 110,
        ]);
        PopulasiTernak::create([
            'desa_id' => $desaB->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR - 1,
            'triwulan' => self::TEST_QUARTER,
            'jumlah_jantan' => 50,
            'jumlah_betina' => 50,
        ]);
        PopulasiTernak::create([
            'desa_id' => $desaA->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'jumlah_jantan' => 80,
            'jumlah_betina' => 120,
        ]);
        KasusPenyakit::create([
            'desa_id' => $desaB->id,
            'penyakit_id' => $pmk->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => 1,
            'tanggal_laporan' => '2033-03-15',
            'kasus_positif' => 12,
            'kasus_suspek' => 4,
            'kasus_sembuh' => 2,
            'kasus_mati' => 1,
            'potong_bersyarat' => 0,
        ]);

        $superadmin = $this->createUserWithRole('superadmin');
        $query = http_build_query([
            'kecamatan_id' => $kecamatan->id,
            'desa_id' => $desaB->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ]);

        // Unrecorded target period must return truthful zeros with no fallback
        $this->actingAs($superadmin)
            ->getJson('/admin/api/survey-quarterly/desa?'.$query)
            ->assertStatus(200)
            ->assertJsonPath('data.existing.has_record', false)
            ->assertJsonPath('data.existing.has_population_record', false)
            ->assertJsonPath('data.existing.has_disease_record', false)
            ->assertJsonPath('data.existing.sapi_potong', 0)
            ->assertJsonPath('data.existing.sapi_perah', 0)
            ->assertJsonPath('data.existing.kambing', 0)
            ->assertJsonPath('data.existing.pmk', 0)
            ->assertJsonPath('data.existing.lsd', 0)
            ->assertJsonPath('data.existing.total_kasus_aktif', 0)
            ->assertJsonPath('data.existing.zona', 'Aman');

        // Now record exact values on Desa B for (TEST_YEAR, TEST_QUARTER)
        PopulasiTernak::create([
            'desa_id' => $desaB->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'jumlah_jantan' => 35,
            'jumlah_betina' => 65,
        ]);
        PopulasiTernak::create([
            'desa_id' => $desaB->id,
            'komoditas_id' => $kambing->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'jumlah_jantan' => 12,
            'jumlah_betina' => 18,
        ]);
        KasusPenyakit::create([
            'desa_id' => $desaB->id,
            'penyakit_id' => $pmk->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'tanggal_laporan' => '2033-06-15',
            'kasus_positif' => 8,
            'kasus_suspek' => 2,
            'kasus_sembuh' => 3,
            'kasus_mati' => 1,
            'potong_bersyarat' => 0,
        ]);
        KasusPenyakit::create([
            'desa_id' => $desaB->id,
            'penyakit_id' => $lsd->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'tanggal_laporan' => '2033-06-15',
            'kasus_positif' => 5,
            'kasus_suspek' => 1,
            'kasus_sembuh' => 2,
            'kasus_mati' => 0,
            'potong_bersyarat' => 0,
        ]);

        $this->actingAs($superadmin)
            ->getJson('/admin/api/survey-quarterly/desa?'.$query)
            ->assertStatus(200)
            ->assertJsonPath('data.existing.has_record', true)
            ->assertJsonPath('data.existing.has_population_record', true)
            ->assertJsonPath('data.existing.has_disease_record', true)
            ->assertJsonPath('data.existing.sapi_potong', 100)
            ->assertJsonPath('data.existing.kambing', 30)
            ->assertJsonPath('data.existing.pmk', 8)
            ->assertJsonPath('data.existing.pmk_suspek', 2)
            ->assertJsonPath('data.existing.pmk_sembuh', 3)
            ->assertJsonPath('data.existing.pmk_mati', 1)
            ->assertJsonPath('data.existing.pmk_aktif', 6)
            ->assertJsonPath('data.existing.lsd', 5)
            ->assertJsonPath('data.existing.lsd_suspek', 1)
            ->assertJsonPath('data.existing.lsd_sembuh', 2)
            ->assertJsonPath('data.existing.lsd_mati', 0)
            ->assertJsonPath('data.existing.lsd_aktif', 4)
            ->assertJsonPath('data.existing.total_kasus_aktif', 10);
    }

    public function test_post_survey_quarterly_with_desa_id_isolates_writes_preserves_hmt_and_validates_bounds(): void
    {
        $locations = $this->resolveFixtureLocations();
        $kecamatan = $locations['kecamatan'];
        $desaA = $locations['desaA'];
        $desaB = $locations['desaB'];
        $otherDesa = $locations['otherDesa'];

        $kecamatan->update(['luas_hmt_ha' => 345.75]);
        $this->clearSurveyPeriod([(int) $desaA->id, (int) $desaB->id], self::TEST_YEAR, self::TEST_QUARTER);

        $sapiPotong = Komoditas::where('kode', 'SAPI_POTONG')->firstOrFail();
        $pmk = Penyakit::where('kode', 'PMK')->firstOrFail();

        // Seed sibling Desa A (first desa in kecamatan)
        PopulasiTernak::create([
            'desa_id' => $desaA->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'jumlah_jantan' => 111,
            'jumlah_betina' => 222,
        ]);
        KasusPenyakit::create([
            'desa_id' => $desaA->id,
            'penyakit_id' => $pmk->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'tanggal_laporan' => '2033-06-15',
            'kasus_positif' => 19,
            'kasus_suspek' => 5,
            'kasus_sembuh' => 4,
            'kasus_mati' => 1,
            'potong_bersyarat' => 0,
        ]);

        $superadmin = $this->createUserWithRole('superadmin');

        // Save targeting non-first Desa B while sending luas_hmt_ha: 0
        $saveResponse = $this->actingAs($superadmin)->postJson('/admin/api/survey-quarterly', [
            'nama' => $kecamatan->nama_kecamatan,
            'kode_kec' => $kecamatan->kode_kecamatan,
            'desa_id' => $desaB->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'sapi_potong' => 250,
            'pmk' => 11,
            'pmk_suspek' => 3,
            'pmk_sembuh' => 2,
            'pmk_mati' => 1,
            'luas_hmt_ha' => 0,
        ]);

        $saveResponse->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.kecamatan_id', (int) $kecamatan->id)
            ->assertJsonPath('data.desa_id', (int) $desaB->id)
            ->assertJsonPath('data.nama_desa', (string) $desaB->nama_desa)
            ->assertJsonPath('data.is_per_desa', true);

        // Desa B receives the writes
        $popB = PopulasiTernak::where([
            'desa_id' => $desaB->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ])->firstOrFail();
        $this->assertSame(100, (int) $popB->jumlah_jantan);
        $this->assertSame(150, (int) $popB->jumlah_betina);

        $disB = KasusPenyakit::where([
            'desa_id' => $desaB->id,
            'penyakit_id' => $pmk->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ])->firstOrFail();
        $this->assertSame(11, (int) $disB->kasus_positif);
        $this->assertSame(3, (int) $disB->kasus_suspek);
        $this->assertSame(2, (int) $disB->kasus_sembuh);
        $this->assertSame(1, (int) $disB->kasus_mati);

        // Sibling Desa A remains completely untouched
        $popA = PopulasiTernak::where([
            'desa_id' => $desaA->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ])->firstOrFail();
        $this->assertSame(111, (int) $popA->jumlah_jantan);
        $this->assertSame(222, (int) $popA->jumlah_betina);

        $disA = KasusPenyakit::where([
            'desa_id' => $desaA->id,
            'penyakit_id' => $pmk->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ])->firstOrFail();
        $this->assertSame(19, (int) $disA->kasus_positif);
        $this->assertSame(5, (int) $disA->kasus_suspek);

        // HMT guard: kecamatan.luas_hmt_ha must NOT be altered when desa_id is supplied
        $this->assertEqualsWithDelta(345.75, (float) $kecamatan->fresh()->luas_hmt_ha, 0.0001);

        // Cross-kecamatan desa_id -> 422
        $this->actingAs($superadmin)->postJson('/admin/api/survey-quarterly', [
            'nama' => $kecamatan->nama_kecamatan,
            'kode_kec' => $kecamatan->kode_kecamatan,
            'desa_id' => $otherDesa->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'sapi_potong' => 50,
        ])->assertStatus(422);

        // Input bounds guardrails: negative and int32 overflow -> 422
        $this->actingAs($superadmin)->postJson('/admin/api/survey-quarterly', [
            'nama' => $kecamatan->nama_kecamatan,
            'kode_kec' => $kecamatan->kode_kecamatan,
            'desa_id' => $desaB->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'sapi_potong' => -5,
        ])->assertStatus(422);

        $this->actingAs($superadmin)->postJson('/admin/api/survey-quarterly', [
            'nama' => $kecamatan->nama_kecamatan,
            'kode_kec' => $kecamatan->kode_kecamatan,
            'desa_id' => $desaB->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'pmk' => 2147483648,
        ])->assertStatus(422);
    }

    public function test_post_survey_quarterly_without_desa_id_enforces_hmt_update_permission_guard(): void
    {
        $locations = $this->resolveFixtureLocations();
        $kecamatan = $locations['kecamatan'];

        $kecamatan->update(['luas_hmt_ha' => 120.5]);

        // Admin with ONLY population.create (no population.update, no webgis.manage_layers) -> 403
        $createOnlyAdmin = $this->createUserWithRole('admin');
        $this->setExactRolePermissions('admin', ['population.create']);

        $this->actingAs($createOnlyAdmin)->postJson('/admin/api/survey-quarterly', [
            'nama' => $kecamatan->nama_kecamatan,
            'kode_kec' => $kecamatan->kode_kecamatan,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'luas_hmt_ha' => 999.25,
        ])->assertStatus(403);

        $this->assertEqualsWithDelta(120.5, (float) $kecamatan->fresh()->luas_hmt_ha, 0.0001);

        // Admin with population.update -> 200 and updates kecamatan.luas_hmt_ha
        $updateAdmin = $this->createUserWithRole('admin');
        $this->setExactRolePermissions('admin', ['population.update']);

        $this->actingAs($updateAdmin)->postJson('/admin/api/survey-quarterly', [
            'nama' => $kecamatan->nama_kecamatan,
            'kode_kec' => $kecamatan->kode_kecamatan,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'luas_hmt_ha' => 250.25,
        ])->assertStatus(200)
            ->assertJsonPath('data.is_per_desa', false);

        $this->assertEqualsWithDelta(250.25, (float) $kecamatan->fresh()->luas_hmt_ha, 0.0001);
    }

    public function test_post_survey_quarterly_consolidates_multi_commodity_disease_rows_for_disease_update_only_admin(): void
    {
        $locations = $this->resolveFixtureLocations();
        $kecamatan = $locations['kecamatan'];
        $desaB = $locations['desaB'];

        $this->clearSurveyPeriod([(int) $desaB->id], self::TEST_YEAR, self::TEST_QUARTER);

        $sapiPerah = Komoditas::where('kode', 'SAPI_PERAH')->firstOrFail();
        $kambing = Komoditas::where('kode', 'KAMBING')->firstOrFail();
        $pmk = Penyakit::where('kode', 'PMK')->firstOrFail();

        // Seed two non-default commodity PMK rows on Desa B (no SAPI_POTONG row)
        $rowPerah = KasusPenyakit::create([
            'desa_id' => $desaB->id,
            'penyakit_id' => $pmk->id,
            'komoditas_id' => $sapiPerah->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'tanggal_laporan' => '2033-06-15',
            'kasus_positif' => 4,
            'kasus_suspek' => 1,
            'kasus_sembuh' => 1,
            'kasus_mati' => 0,
            'potong_bersyarat' => 0,
        ]);

        $rowKambing = KasusPenyakit::create([
            'desa_id' => $desaB->id,
            'penyakit_id' => $pmk->id,
            'komoditas_id' => $kambing->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'tanggal_laporan' => '2033-06-15',
            'kasus_positif' => 2,
            'kasus_suspek' => 1,
            'kasus_sembuh' => 0,
            'kasus_mati' => 1,
            'potong_bersyarat' => 0,
        ]);

        $diseaseUpdateAdmin = $this->createUserWithRole('admin');
        $this->setExactRolePermissions('admin', ['disease.update']);

        $this->actingAs($diseaseUpdateAdmin)->postJson('/admin/api/survey-quarterly', [
            'nama' => $kecamatan->nama_kecamatan,
            'kode_kec' => $kecamatan->kode_kecamatan,
            'desa_id' => $desaB->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'pmk' => 6,
        ])->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.desa_id', (int) $desaB->id)
            ->assertJsonPath('data.is_per_desa', true);

        $rowsAfter = KasusPenyakit::where([
            'desa_id' => $desaB->id,
            'penyakit_id' => $pmk->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ])->orderBy('id')->get();

        // Must update existing row + zero extra row instead of inserting a duplicate SAPI_POTONG row
        $this->assertCount(2, $rowsAfter);
        $this->assertSame(6, (int) $rowsAfter->sum('kasus_positif'));
        $this->assertSame(6, (int) $rowPerah->fresh()->kasus_positif);
        $this->assertSame(0, (int) $rowKambing->fresh()->kasus_positif);
        $this->assertSame(0, (int) $rowKambing->fresh()->kasus_suspek);
        $this->assertSame(0, (int) $rowKambing->fresh()->kasus_sembuh);
        $this->assertSame(0, (int) $rowKambing->fresh()->kasus_mati);
        $this->assertSame(0, (int) $rowKambing->fresh()->potong_bersyarat);

        // Verify GET prefill reads back the consolidated exact sum 6
        $query = http_build_query([
            'kecamatan_id' => $kecamatan->id,
            'desa_id' => $desaB->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ]);
        $this->actingAs($diseaseUpdateAdmin)
            ->getJson('/admin/api/survey-quarterly/desa?'.$query)
            ->assertStatus(200)
            ->assertJsonPath('data.existing.pmk', 6);
    }

    public function test_post_survey_quarterly_allows_population_create_only_admin_on_fresh_desa_b_and_blocks_overwrite(): void
    {
        $locations = $this->resolveFixtureLocations();
        $kecamatan = $locations['kecamatan'];
        $desaA = $locations['desaA'];
        $desaB = $locations['desaB'];

        $this->clearSurveyPeriod([(int) $desaA->id, (int) $desaB->id], self::TEST_YEAR, self::TEST_QUARTER);

        $sapiPotong = Komoditas::where('kode', 'SAPI_POTONG')->firstOrFail();

        // Sibling Desa A already has an existing population record in the same kecamatan
        PopulasiTernak::create([
            'desa_id' => $desaA->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'jumlah_jantan' => 40,
            'jumlah_betina' => 60,
        ]);

        $createOnlyAdmin = $this->createUserWithRole('admin');
        $this->setExactRolePermissions('admin', ['population.create']);

        // Creating a fresh record on Desa B must succeed even though Desa A already has records
        $this->actingAs($createOnlyAdmin)->postJson('/admin/api/survey-quarterly', [
            'nama' => $kecamatan->nama_kecamatan,
            'kode_kec' => $kecamatan->kode_kecamatan,
            'desa_id' => $desaB->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'sapi_potong' => 80,
        ])->assertStatus(200)
            ->assertJsonPath('data.desa_id', (int) $desaB->id)
            ->assertJsonPath('data.is_per_desa', true);

        $createdB = PopulasiTernak::where([
            'desa_id' => $desaB->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ])->firstOrFail();
        $this->assertSame(80, (int) $createdB->jumlah_jantan + (int) $createdB->jumlah_betina);

        // Attempting to overwrite the now-existing record on Desa B must fail with 403
        $this->actingAs($createOnlyAdmin)->postJson('/admin/api/survey-quarterly', [
            'nama' => $kecamatan->nama_kecamatan,
            'kode_kec' => $kecamatan->kode_kecamatan,
            'desa_id' => $desaB->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'sapi_potong' => 95,
        ])->assertStatus(403);

        $afterBlockedB = $createdB->fresh();
        $this->assertSame(80, (int) $afterBlockedB->jumlah_jantan + (int) $afterBlockedB->jumlah_betina);
    }

    public function test_post_survey_quarterly_reset_with_desa_id_isolates_zeroing_and_rejects_invalid_inputs(): void
    {
        $locations = $this->resolveFixtureLocations();
        $kecamatan = $locations['kecamatan'];
        $desaA = $locations['desaA'];
        $desaB = $locations['desaB'];
        $otherDesa = $locations['otherDesa'];

        $this->clearSurveyPeriod([(int) $desaA->id, (int) $desaB->id], self::TEST_YEAR, self::TEST_QUARTER);

        $sapiPotong = Komoditas::where('kode', 'SAPI_POTONG')->firstOrFail();
        $pmk = Penyakit::where('kode', 'PMK')->firstOrFail();

        // Seed both Desa A (sibling) and Desa B (target)
        PopulasiTernak::create([
            'desa_id' => $desaA->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'jumlah_jantan' => 60,
            'jumlah_betina' => 90,
        ]);
        KasusPenyakit::create([
            'desa_id' => $desaA->id,
            'penyakit_id' => $pmk->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'tanggal_laporan' => '2033-06-15',
            'kasus_positif' => 14,
            'kasus_suspek' => 3,
            'kasus_sembuh' => 2,
            'kasus_mati' => 1,
            'potong_bersyarat' => 1,
        ]);

        PopulasiTernak::create([
            'desa_id' => $desaB->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'jumlah_jantan' => 45,
            'jumlah_betina' => 55,
        ]);
        KasusPenyakit::create([
            'desa_id' => $desaB->id,
            'penyakit_id' => $pmk->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
            'tanggal_laporan' => '2033-06-15',
            'kasus_positif' => 10,
            'kasus_suspek' => 4,
            'kasus_sembuh' => 2,
            'kasus_mati' => 1,
            'potong_bersyarat' => 1,
        ]);

        $superadmin = $this->createUserWithRole('superadmin');

        // Non-scalar kecamatan_id must return 422, not 500 (SEC-DESA-02)
        $this->actingAs($superadmin)->postJson('/admin/api/survey-quarterly/reset', [
            'kecamatan_id' => ['x'],
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ])->assertStatus(422);

        // Cross-kecamatan desa_id must return 422
        $this->actingAs($superadmin)->postJson('/admin/api/survey-quarterly/reset', [
            'kecamatan_id' => $kecamatan->id,
            'desa_id' => $otherDesa->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ])->assertStatus(422);

        // Reset targeting ONLY Desa B
        $this->actingAs($superadmin)->postJson('/admin/api/survey-quarterly/reset', [
            'kecamatan_id' => $kecamatan->id,
            'desa_id' => $desaB->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ])->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('success', true)
            ->assertJsonPath('reset_domains', ['population', 'disease'])
            ->assertJsonPath('data.kecamatan_id', (int) $kecamatan->id)
            ->assertJsonPath('data.desa_id', (int) $desaB->id)
            ->assertJsonPath('data.is_per_desa', true);

        // Desa B source columns are zeroed
        $popB = PopulasiTernak::where([
            'desa_id' => $desaB->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ])->firstOrFail();
        $this->assertSame(0, (int) $popB->jumlah_jantan);
        $this->assertSame(0, (int) $popB->jumlah_betina);

        $disB = KasusPenyakit::where([
            'desa_id' => $desaB->id,
            'penyakit_id' => $pmk->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ])->firstOrFail();
        $this->assertSame(0, (int) $disB->kasus_positif);
        $this->assertSame(0, (int) $disB->kasus_suspek);
        $this->assertSame(0, (int) $disB->kasus_sembuh);
        $this->assertSame(0, (int) $disB->kasus_mati);
        $this->assertSame(0, (int) $disB->potong_bersyarat);

        // Sibling Desa A remains intact
        $popA = PopulasiTernak::where([
            'desa_id' => $desaA->id,
            'komoditas_id' => $sapiPotong->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ])->firstOrFail();
        $this->assertSame(60, (int) $popA->jumlah_jantan);
        $this->assertSame(90, (int) $popA->jumlah_betina);

        $disA = KasusPenyakit::where([
            'desa_id' => $desaA->id,
            'penyakit_id' => $pmk->id,
            'tahun' => self::TEST_YEAR,
            'triwulan' => self::TEST_QUARTER,
        ])->firstOrFail();
        $this->assertSame(14, (int) $disA->kasus_positif);
        $this->assertSame(3, (int) $disA->kasus_suspek);
        $this->assertSame(2, (int) $disA->kasus_sembuh);
        $this->assertSame(1, (int) $disA->kasus_mati);
        $this->assertSame(1, (int) $disA->potong_bersyarat);
    }
}
