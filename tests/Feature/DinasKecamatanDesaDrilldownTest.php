<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Desa;
use App\Models\KasusPenyakit;
use App\Models\KategoriProduksi;
use App\Models\Kecamatan;
use App\Models\Komoditas;
use App\Models\Penyakit;
use App\Models\Permission;
use App\Models\PopulasiTernak;
use App\Models\ProduksiTernak;
use App\Models\Role;
use App\Models\User;
use App\Services\ZoningEngineService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class DinasKecamatanDesaDrilldownTest extends TestCase
{
    use DatabaseTransactions;

    private function createUserWithRole(string $role): User
    {
        return User::create([
            'name' => 'Drilldown Test '.$role,
            'nama' => 'Drilldown Test '.$role,
            'email' => 'drilldown.'.$role.'.'.uniqid('', true).'@banyumaskab.go.id',
            'password' => bcrypt('DrilldownTest123!'),
            'role' => $role,
            'aktif' => true,
        ]);
    }

    public function test_resolves_kecamatan_by_id_kode_canonical_slug_and_aliases_and_returns_404_for_unknown(): void
    {
        $user = $this->createUserWithRole('superadmin');

        $cilongok = Kecamatan::query()
            ->whereRaw('LOWER(nama_kecamatan) = ?', ['cilongok'])
            ->firstOrFail();

        $pwtSelatan = Kecamatan::query()
            ->whereRaw('LOWER(nama_kecamatan) = ?', ['purwokerto selatan'])
            ->firstOrFail();

        $banyumas = Kecamatan::query()
            ->whereRaw('LOWER(nama_kecamatan) = ?', ['banyumas'])
            ->firstOrFail();

        $kodeCilongok = (string) $cilongok->kode_kecamatan;

        $identifiers = [
            [(string) $cilongok->id, $cilongok->id, $cilongok->nama_kecamatan],
            [$kodeCilongok, $cilongok->id, $cilongok->nama_kecamatan],
            ['33.02.17', null, null],
            ['cilongok', $cilongok->id, $cilongok->nama_kecamatan],
            ['pwt_selatan', $pwtSelatan->id, $pwtSelatan->nama_kecamatan],
            ['banyumas_kec', $banyumas->id, $banyumas->nama_kecamatan],
        ];

        foreach ($identifiers as [$identifier, $expectedId, $expectedName]) {
            $response = $this->actingAs($user)
                ->getJson("/api/v1/internal/peta/kecamatan/{$identifier}");

            $response->assertOk()
                ->assertJsonStructure([
                    'metadata' => ['tahun', 'triwulan', 'kecamatan_id', 'kode_kecamatan', 'nama_kecamatan'],
                    'kecamatan' => ['type', 'id', 'geometry', 'properties'],
                    'balai_desa' => ['type', 'features'],
                    'fasilitas_rph' => ['type', 'features'],
                ]);

            if ($expectedId !== null) {
                $response->assertJsonPath('metadata.kecamatan_id', $expectedId);
                $response->assertJsonPath('metadata.nama_kecamatan', $expectedName);
            }
        }

        $notFoundResponse = $this->actingAs($user)
            ->getJson('/api/v1/internal/peta/kecamatan/unknown_kecamatan');

        $notFoundResponse->assertNotFound();
    }

    public function test_validates_tahun_and_triwulan_query_parameters(): void
    {
        $user = $this->createUserWithRole('superadmin');

        $invalidTahunPayloads = [
            ['tahun' => ['2025']],
            ['tahun' => '2019'],
            ['tahun' => '2036'],
            ['tahun' => 'not_a_year'],
        ];

        foreach ($invalidTahunPayloads as $query) {
            $response = $this->actingAs($user)
                ->getJson('/api/v1/internal/peta/kecamatan/cilongok?'.http_build_query($query));

            $response->assertStatus(422)
                ->assertJsonPath('status', 'error')
                ->assertJsonStructure(['errors' => ['tahun']]);
        }

        $invalidTriwulanPayloads = [
            ['triwulan' => ['1']],
            ['triwulan' => '0'],
            ['triwulan' => '5'],
            ['triwulan' => 'tw1'],
        ];

        foreach ($invalidTriwulanPayloads as $query) {
            $response = $this->actingAs($user)
                ->getJson('/api/v1/internal/peta/kecamatan/cilongok?'.http_build_query($query));

            $response->assertStatus(422)
                ->assertJsonPath('status', 'error')
                ->assertJsonStructure(['errors' => ['triwulan']]);
        }
    }

    public function test_returns_accurate_live_per_desa_metrics_and_ews_status_across_period_filters(): void
    {
        $user = $this->createUserWithRole('superadmin');

        $cilongok = Kecamatan::query()
            ->whereRaw('LOWER(nama_kecamatan) = ?', ['cilongok'])
            ->firstOrFail();

        $desa = Desa::query()
            ->where('kecamatan_id', $cilongok->id)
            ->orderBy('id')
            ->firstOrFail();

        $komoditasMap = Komoditas::query()
            ->whereIn('kode', [
                'SAPI_POTONG',
                'SAPI_PERAH',
                'KAMBING',
                'KAMBING_PERAH',
                'DOMBA',
                'AYAM_POTONG',
                'AYAM_TELUR',
            ])
            ->get()
            ->keyBy('kode');

        $dagingKat = KategoriProduksi::query()->whereRaw("LOWER(nama) = 'daging'")->firstOrFail();
        $susuKat = KategoriProduksi::query()->whereRaw("LOWER(nama) = 'susu'")->firstOrFail();
        $telurKat = KategoriProduksi::query()->whereRaw("LOWER(nama) = 'telur'")->firstOrFail();

        $pmk = Penyakit::query()->where('kode', 'PMK')->firstOrFail();
        $lsd = Penyakit::query()->where('kode', 'LSD')->firstOrFail();

        $tahunTarget = 2034;
        $tahunPrev = 2033;

        // Clear any leftover rows in test years for deterministic assertions
        PopulasiTernak::query()->where('desa_id', $desa->id)->whereIn('tahun', [$tahunTarget, $tahunPrev])->delete();
        ProduksiTernak::query()->where('desa_id', $desa->id)->whereIn('tahun', [$tahunTarget, $tahunPrev])->delete();
        KasusPenyakit::query()->where('desa_id', $desa->id)->whereIn('tahun', [$tahunTarget, $tahunPrev])->delete();

        // Capture baseline for tahun=all before inserting test rows
        $baselineAllResponse = $this->actingAs($user)
            ->getJson('/api/v1/internal/peta/kecamatan/cilongok?tahun=all');
        $baselineAllResponse->assertOk();
        $baselineDesaFeature = collect($baselineAllResponse->json('balai_desa.features'))
            ->firstWhere('id', $desa->id);
        $this->assertNotNull($baselineDesaFeature);
        $baselineTotalPop = (int) ($baselineDesaFeature['properties']['total_populasi'] ?? 0);
        $baselineTotalKasus = (int) ($baselineDesaFeature['properties']['kesehatan_hewan']['total_kasus'] ?? 0);

        // Insert all 7 commodities for 2034 TW1
        $tw1Pop = [
            'SAPI_POTONG' => [10, 15],   // 25
            'SAPI_PERAH' => [5, 20],     // 25
            'KAMBING' => [12, 18],       // 30
            'KAMBING_PERAH' => [3, 7],   // 10
            'DOMBA' => [8, 12],          // 20
            'AYAM_POTONG' => [100, 200], // 300
            'AYAM_TELUR' => [50, 150],   // 200
        ];

        foreach ($tw1Pop as $kode => [$jantan, $betina]) {
            PopulasiTernak::create([
                'desa_id' => $desa->id,
                'komoditas_id' => $komoditasMap[$kode]->id,
                'tahun' => $tahunTarget,
                'triwulan' => 1,
                'jumlah_jantan' => $jantan,
                'jumlah_betina' => $betina,
            ]);
        }

        // Insert TW2 2034 and TW1 2033 population for period filter verification
        PopulasiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $komoditasMap['SAPI_POTONG']->id,
            'tahun' => $tahunTarget,
            'triwulan' => 2,
            'jumlah_jantan' => 40,
            'jumlah_betina' => 60,
        ]);

        PopulasiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $komoditasMap['KAMBING']->id,
            'tahun' => $tahunPrev,
            'triwulan' => 1,
            'jumlah_jantan' => 20,
            'jumlah_betina' => 30,
        ]);

        // Insert canonical production for 2034 TW1
        ProduksiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $komoditasMap['SAPI_POTONG']->id,
            'kategori_produksi_id' => $dagingKat->id,
            'tahun' => $tahunTarget,
            'triwulan' => 1,
            'jumlah_produksi' => 125.456,
        ]);

        ProduksiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $komoditasMap['SAPI_PERAH']->id,
            'kategori_produksi_id' => $susuKat->id,
            'tahun' => $tahunTarget,
            'triwulan' => 1,
            'jumlah_produksi' => 450.25,
        ]);

        ProduksiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $komoditasMap['AYAM_TELUR']->id,
            'kategori_produksi_id' => $telurKat->id,
            'tahun' => $tahunTarget,
            'triwulan' => 1,
            'jumlah_produksi' => 980.0,
        ]);

        // Insert disease cases for 2034 TW1 exceeding merah threshold
        $thresholds = app(ZoningEngineService::class)->getThresholds();
        $merahMin = $thresholds['ambang_merah_min'];
        $pmkPositif = max(4, $merahMin);
        $pmkSuspek = $pmkPositif + 1;
        $lsdPositif = 2;
        $lsdSuspek = $lsdPositif;

        KasusPenyakit::create([
            'desa_id' => $desa->id,
            'penyakit_id' => $pmk->id,
            'komoditas_id' => $komoditasMap['SAPI_POTONG']->id,
            'tanggal_laporan' => '2034-02-15',
            'tahun' => $tahunTarget,
            'triwulan' => 1,
            'kasus_suspek' => $pmkSuspek,
            'kasus_positif' => $pmkPositif,
            'kasus_sembuh' => 0,
            'kasus_mati' => 0,
            'potong_bersyarat' => 0,
        ]);

        KasusPenyakit::create([
            'desa_id' => $desa->id,
            'penyakit_id' => $lsd->id,
            'komoditas_id' => $komoditasMap['SAPI_POTONG']->id,
            'tanggal_laporan' => '2034-02-20',
            'tahun' => $tahunTarget,
            'triwulan' => 1,
            'kasus_suspek' => $lsdSuspek,
            'kasus_positif' => $lsdPositif,
            'kasus_sembuh' => 1,
            'kasus_mati' => 0,
            'potong_bersyarat' => 0,
        ]);

        // 1. Specific tahun & triwulan=1
        $tw1Response = $this->actingAs($user)
            ->getJson("/api/v1/internal/peta/kecamatan/{$cilongok->id}?tahun={$tahunTarget}&triwulan=1");

        $tw1Response->assertOk()
            ->assertJsonPath('metadata.tahun', $tahunTarget)
            ->assertJsonPath('metadata.triwulan', 1)
            ->assertJsonPath('balai_desa.type', 'FeatureCollection');

        $tw1Feature = collect($tw1Response->json('balai_desa.features'))->firstWhere('id', $desa->id);
        $this->assertNotNull($tw1Feature);
        $props = $tw1Feature['properties'];

        $this->assertSame([
            'sapi_potong' => 25,
            'sapi_perah' => 25,
            'kambing' => 30,
            'kambing_perah' => 10,
            'domba' => 20,
            'ayam_potong' => 300,
            'ayam_telur' => 200,
            'total' => 610,
        ], $props['populasi']);
        $this->assertSame(610, $props['total_populasi']);

        $this->assertEquals([
            'daging_kg' => 125.46,
            'susu_liter' => 450.25,
            'telur_butir' => 980.0,
        ], $props['produksi']);

        $expectedTotalKasus = $pmkPositif + $lsdPositif;
        $expectedKasusAktif = ($pmkSuspek + $pmkPositif) + ($lsdSuspek + $lsdPositif - 1);

        $this->assertSame($pmkPositif, $props['kesehatan_hewan']['kasus_pmk']);
        $this->assertSame($lsdPositif, $props['kesehatan_hewan']['kasus_lsd']);
        $this->assertSame($expectedTotalKasus, $props['kesehatan_hewan']['total_kasus']);
        $this->assertSame($expectedKasusAktif, $props['kesehatan_hewan']['kasus_aktif']);
        $this->assertSame($tahunTarget, $props['kesehatan_hewan']['kasus_tahun']);
        $this->assertSame($expectedKasusAktif, $props['total_kasus_aktif']);
        $this->assertSame('MERAH', $props['status_zonasi_ews']);

        // 2. Specific tahun without triwulan (aggregates TW1 + TW2 = 610 + 100 = 710)
        $yearResponse = $this->actingAs($user)
            ->getJson("/api/v1/internal/peta/kecamatan/cilongok?tahun={$tahunTarget}");

        $yearResponse->assertOk()
            ->assertJsonPath('metadata.tahun', $tahunTarget)
            ->assertJsonPath('metadata.triwulan', null);

        $yearFeature = collect($yearResponse->json('balai_desa.features'))->firstWhere('id', $desa->id);
        $this->assertSame(710, $yearFeature['properties']['total_populasi']);
        $this->assertSame(125, $yearFeature['properties']['populasi']['sapi_potong']);

        // 3. tahun=all includes 2033 + 2034 additions on top of baseline
        $allResponse = $this->actingAs($user)
            ->getJson('/api/v1/internal/peta/kecamatan/cilongok?tahun=all');

        $allResponse->assertOk()
            ->assertJsonPath('metadata.tahun', 'all');

        $allFeature = collect($allResponse->json('balai_desa.features'))->firstWhere('id', $desa->id);
        $this->assertSame($baselineTotalPop + 760, $allFeature['properties']['total_populasi']);
        $this->assertSame($baselineTotalKasus + $expectedTotalKasus, $allFeature['properties']['kesehatan_hewan']['total_kasus']);
    }

    public function test_enforces_rbac_and_masks_kesehatan_hewan_and_produksi_when_permissions_missing(): void
    {
        // Unauthenticated -> 401
        $unauthResponse = $this->getJson('/api/v1/internal/peta/kecamatan/cilongok');
        $unauthResponse->assertUnauthorized();

        // Publik role -> 403
        $publikUser = $this->createUserWithRole('publik');
        $publikResponse = $this->actingAs($publikUser)
            ->getJson('/api/v1/internal/peta/kecamatan/cilongok');
        $publikResponse->assertForbidden();

        // Admin role without disease.view and production.view -> 200 with masked sections
        $adminRole = Role::query()->where('slug', 'admin')->firstOrFail();
        $allowedPermissionIds = Permission::query()
            ->whereIn('slug', ['webgis.view', 'population.view', 'ews.view', 'dashboard.view'])
            ->pluck('id')
            ->all();

        $adminRole->permissions()->sync($allowedPermissionIds);
        Cache::forget('rbac_role_permissions_admin');

        $adminUser = $this->createUserWithRole('admin');
        $maskedResponse = $this->actingAs($adminUser)
            ->getJson('/api/v1/internal/peta/kecamatan/cilongok');

        $maskedResponse->assertOk();
        $features = $maskedResponse->json('balai_desa.features');
        $this->assertNotEmpty($features);

        $firstProps = $features[0]['properties'];
        $this->assertNotNull($firstProps['populasi']);
        $this->assertNotNull($firstProps['total_populasi']);
        $this->assertNotNull($firstProps['status_zonasi_ews']);
        $this->assertNull($firstProps['produksi']);
        $this->assertNull($firstProps['kesehatan_hewan']);
        $this->assertNull($firstProps['total_kasus_aktif']);
    }
}
